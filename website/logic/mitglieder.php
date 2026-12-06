<?php
// Gemeinsame Logik der Anwendung Mitglieder (pages/admin/mitglieder/): Kartei, Rechte je Akte-Teil, Auswertungen, Erinnerungen.
// Rechte: 'mitglieder' = Stammdaten + Verein, 'personal' = Stammdaten + Dienst, 'jugend' (Jugendwart) = nur Kinder und Jugend.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mail.php';
date_default_timezone_set('Europe/Berlin');

const MB_ANY = ['mitglieder', 'personal', 'jugend'];
const MB_DIVISIONS = ['kinder' => 'Kinderfeuerwehr', 'jugend' => 'Jugendfeuerwehr', 'aktiv' => 'Aktiver Dienst', 'ehemalig' => 'Ehemalig'];
const MB_CLUB = ['aktiv' => 'Aktives Mitglied', 'foerdernd' => 'Förderndes Mitglied', 'ehren' => 'Ehrenmitglied'];
// Art eines Eintrags => [Bezeichnung, Teil der Akte, Katalog oder null, Mehrzahl]
const MB_KINDS = [
    'club_office' => ['Vereinsamt', 'verein', null, 'Vereinsämter'],
    'club_honor' => ['Vereinsehrung', 'verein', null, 'Vereinsehrungen'],
    'g26' => ['Eignungsuntersuchung G 26.3', 'dienst', null, 'Eignungsuntersuchungen'],
    'load_test' => ['Belastungsübung', 'dienst', null, 'Belastungsübungen'],
    'drill' => ['Unterweisung Atemschutz', 'dienst', null, 'Unterweisungen'],
    'rank' => ['Dienstgrad', 'dienst', 'rank', 'Dienstgrade'],
    'function' => ['Funktion', 'dienst', null, 'Funktionen'],
    'course' => ['Lehrgang', 'dienst', 'course', 'Lehrgänge'],
    'test' => ['Leistungsprüfung', 'dienst', 'test_level', 'Leistungsprüfungen'],
    'honor' => ['Ehrung', 'dienst', 'honor', 'Ehrungen'],
    'driver' => ['Fahrerunterweisung', 'dienst', null, 'Fahrerunterweisungen'],
];
const MB_RESPIRATORY = ['g26', 'load_test', 'drill'];
const MB_CATALOGS = ['course' => 'Lehrgänge', 'rank' => 'Dienstgrade', 'honor' => 'Ehrungen', 'test_level' => 'Leistungsprüfungsstufen'];
// Vorschläge für freie Texte je Art
const MB_SUGGEST = [
    'club_office' => ['1. Vorstand', '2. Vorstand', 'Kassier', 'Schriftführer', 'Beisitzer', 'Kassenprüfer', 'Fahnenträger'],
    'club_honor' => ['25 Jahre Mitglied', '40 Jahre Mitglied', '50 Jahre Mitglied', '60 Jahre Mitglied', 'Ehrenmitglied'],
    'function' => ['Kommandant', 'Stellv. Kommandant', 'Gruppenführer', 'Maschinist', 'Atemschutzgerätewart', 'Gerätewart', 'Jugendwart', 'Kinderfeuerwehrwart'],
    'test' => ['Die Gruppe im Löscheinsatz', 'Technische Hilfeleistung', 'Jugendleistungsprüfung', 'Wissenstest'],
];
const MB_FILTERS = [
    'alle' => ['Alle', null], 'aktiv' => ['Aktive', 'dienst'], 'jugend' => ['Jugend', 'jugend'], 'kinder' => ['Kinder', 'jugend'],
    'verein' => ['Vereinsmitglieder', 'verein'], 'foerdernd' => ['Fördernde', 'verein'], 'ehren' => ['Ehrenmitglieder', 'verein'], 'ehemalig' => ['Ehemalige', null],
];
const MB_CURRENT = "(p.division IN ('kinder', 'jugend', 'aktiv') OR (p.club_kind <> '' AND p.club_until IS NULL))";
const MB_FILTER_SQL = [
    'aktiv' => "p.division = 'aktiv'", 'jugend' => "p.division = 'jugend'", 'kinder' => "p.division = 'kinder'",
    'verein' => "p.club_kind <> '' AND p.club_until IS NULL", 'foerdernd' => "p.club_kind = 'foerdernd' AND p.club_until IS NULL",
    'ehren' => "p.club_kind = 'ehren' AND p.club_until IS NULL",
];

// Für jede Seite der App: Anmeldung, eines der Rechte, Schutz gegen fremde Formulare
function mb_page(string $login): array {
    $user = auth_require($login);
    if (!auth_can(MB_ANY)) auth_deny();
    auth_require_write(MB_ANY);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_token_ok()) {
        http_response_code(400);
        exit('Die Seite war zu lange offen. Bitte zurückgehen, neu laden und noch einmal versuchen.');
    }
    return $user;
}

// Der Cronjob hat keinen Angemeldeten und sieht alles
function mb_system(?bool $on = null): bool {
    static $system = false;
    return $on === null ? $system : $system = $on;
}
function mb_club(): bool { return mb_system() || auth_can('mitglieder'); }
function mb_service(): bool { return mb_system() || auth_can('personal'); }
// Ändern: Vereinsteil braucht Schreiben auf „mitglieder“, Dienstteil auf „personal“, Jugendwart auf „jugend“
function mb_club_write(): bool { return mb_system() || auth_can_write('mitglieder'); }
function mb_service_write(): bool { return mb_system() || auth_can_write('personal'); }
function mb_youth_write(): bool { return mb_youth() && auth_can_write('jugend'); }
// Darf man diesen Teil der Akte (stamm|verein|dienst, 'neu' = Person anlegen) ändern? Jugend (Kinder, Jugend) auch mit Schreiben auf „jugend“
function mb_tab_write(string $tab, ?array $person = null): bool {
    $youth = auth_can_write('jugend') && (!$person || in_array($person['division'] ?? '', ['kinder', 'jugend'], true));
    return match ($tab) {
        'verein' => mb_club_write(),
        'dienst' => mb_service_write() || $youth,
        default => mb_club_write() || mb_service_write() || $youth,
    };
}
// Löschen (oder Anonymisieren) trifft die ganze Akte: nur mit Schreibrecht auf jeden Teil, in dem die Person Daten hat.
// Nur mit „Mitglieder: Jugend“ löscht man niemanden (Jugendliche wechseln in den aktiven Dienst oder treten aus).
function mb_can_delete(array $p): bool {
    if (!mb_club_write() && !mb_service_write()) return false;
    if ($p['club_kind'] !== '' && !mb_club_write()) return false;
    if (mb_service_write()) return true;
    // Einträge des Dienstteils (Lehrgänge, G 26 …) gehören zum Dienst; Vereinsämter und -ehrungen darf der Vorstand mit löschen
    $kinds = array_keys(array_filter(MB_KINDS, fn($k) => $k[1] === 'dienst'));
    $q = db()->prepare('SELECT COUNT(*) FROM mb_entries WHERE person_id = ? AND kind IN (' . implode(',', array_fill(0, count($kinds), '?')) . ')');
    $q->execute([$p['id'], ...$kinds]);
    $youth = in_array($p['division'], ['kinder', 'jugend'], true) && auth_can_write('jugend');
    return ($p['division'] === '' && !$q->fetchColumn()) || $youth;
}
function mb_deny_write(): never { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
function mb_youth(): bool { return !mb_club() && !mb_service() && auth_can('jugend'); }

// Welche Personen der Angemeldete überhaupt sieht (SQL-Bedingung auf mb_people p)
function mb_scope(): string {
    if (mb_club() && mb_service()) return '1';
    $or = [];
    if (mb_club()) $or[] = "p.club_kind <> ''";
    if (mb_service()) $or[] = "p.division <> ''";
    if (auth_can('jugend')) $or[] = "p.division IN ('kinder', 'jugend')";
    return $or ? '(' . implode(' OR ', $or) . ')' : '0';
}

// Wer „aktuell“ ist, hängt an dem, was man sieht: für den Kommandanten zählt nur der Dienst, für den Vorstand nur der Verein
function mb_current(): string {
    if (mb_club() && (mb_service() || auth_can('jugend'))) return MB_CURRENT;
    return mb_club() ? "(p.club_kind <> '' AND p.club_until IS NULL)" : "p.division IN ('kinder', 'jugend', 'aktiv')";
}

function mb_filter_sql(string $filter): string {
    return match ($filter) { 'alle' => mb_current(), 'ehemalig' => 'NOT ' . mb_current(), default => MB_FILTER_SQL[$filter] };
}

// Die Filter links, die zu den Rechten passen
function mb_filters(): array {
    return array_filter(MB_FILTERS, fn($f) => match ($f[1]) {
        null => true, 'verein' => mb_club(), 'dienst' => mb_service(), 'jugend' => mb_service() || auth_can('jugend'),
    });
}

function mb_person(int $id): ?array {
    $q = db()->prepare('SELECT p.* FROM mb_people p WHERE p.id = ? AND ' . mb_scope());
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

// Die Teile der Akte, die der Angemeldete bei dieser Person sehen und bearbeiten darf
function mb_tabs(?array $person): array {
    $tabs = ['stamm' => 'Stammdaten'];
    if (mb_club()) $tabs['verein'] = 'Verein';
    if (mb_service() || (auth_can('jugend') && in_array($person['division'] ?? '', ['kinder', 'jugend'], true))) $tabs['dienst'] = 'Dienst';
    if ($person) $tabs['dokumente'] = 'Dokumente';
    return $tabs;
}

function mb_name(array $p, bool $lastFirst = false): string {
    return $lastFirst ? "{$p['last_name']}, {$p['first_name']}" : "{$p['first_name']} {$p['last_name']}";
}

function mb_date(?string $d): string {
    return $d ? date('d.m.Y', strtotime($d)) : '–';
}

// Volle Jahre von $date bis $at (heute)
function mb_years(?string $date, ?string $at = null): ?int {
    return $date ? (new DateTime($date))->diff(new DateTime($at ?? 'today'))->y : null;
}

function mb_catalog(?string $kind = null): array {
    $q = db()->prepare('SELECT * FROM mb_catalog' . ($kind ? ' WHERE kind = ?' : '') . ' ORDER BY kind, sort, name');
    $q->execute($kind ? [$kind] : []);
    return array_column($q->fetchAll(), null, 'id');
}

// Einträge einer Person, neueste zuerst; mit $tab nur die dieses Teils der Akte
function mb_entries(int $person, ?string $tab = null): array {
    $q = db()->prepare('SELECT e.*, c.name AS catalog, c.short, (SELECT COUNT(*) FROM documents f WHERE f.entry_id = e.id) AS files
        FROM mb_entries e LEFT JOIN mb_catalog c ON c.id = e.catalog_id WHERE e.person_id = ? ORDER BY e.date_from IS NULL, e.date_from DESC, e.id DESC');
    $q->execute([$person]);
    $out = [];
    foreach ($q->fetchAll() as $e) if ($tab === null || MB_KINDS[$e['kind']][1] === $tab) $out[$e['kind']][] = $e;
    return $out;
}

function mb_entry_label(array $e): string {
    return trim(implode(' – ', array_filter([$e['catalog'] ?? '', $e['text']])));
}

// Aktueller Dienstgrad je Person [id => Kürzel]
function mb_ranks(): array {
    return db()->query("SELECT e.person_id, c.short FROM mb_entries e JOIN mb_catalog c ON c.id = e.catalog_id WHERE e.kind = 'rank'
        AND NOT EXISTS (SELECT 1 FROM mb_entries x WHERE x.person_id = e.person_id AND x.kind = 'rank' AND (x.date_from > e.date_from OR (x.date_from = e.date_from AND x.id > e.id)))")
        ->fetchAll(PDO::FETCH_KEY_PAIR);
}

// ---------- Atemschutz ----------
// Gilt jeweils der jüngste Eintrag je Art. Zustand: ok, soon, overdue, unfit

function mb_respiratory(?int $person = null): array {
    $sql = "SELECT e.* FROM mb_entries e JOIN mb_people p ON p.id = e.person_id WHERE e.kind IN ('g26', 'load_test', 'drill') AND p.division = 'aktiv'
        AND NOT EXISTS (SELECT 1 FROM mb_entries x WHERE x.person_id = e.person_id AND x.kind = e.kind AND (x.date_from > e.date_from OR (x.date_from = e.date_from AND x.id > e.id)))";
    $q = db()->prepare($sql . ($person ? ' AND e.person_id = ?' : '') . ' ORDER BY e.date_to');
    $q->execute($person ? [$person] : []);
    return $q->fetchAll();
}

function mb_resp_state(array $e): string {
    if ($e['fit'] === 0) return 'unfit';
    if (!$e['date_to']) return 'ok';
    if ($e['date_to'] < date('Y-m-d')) return 'overdue';
    return $e['date_to'] <= date('Y-m-d', strtotime('+' . mb_settings()['mb_resp_days'] . ' days')) ? 'soon' : 'ok';
}

function mb_resp_label(array $e): string {
    return match (mb_resp_state($e)) {
        'unfit' => 'nicht geeignet',
        'overdue' => 'abgelaufen seit ' . mb_date($e['date_to']),
        'soon' => 'läuft ab am ' . mb_date($e['date_to']),
        default => $e['date_to'] ? 'gültig bis ' . mb_date($e['date_to']) : 'am ' . mb_date($e['date_from']),
    };
}

// Schlechtester Atemschutz-Zustand je Person [id => soon|overdue|unfit], für den Punkt in der Liste
function mb_resp_flags(): array {
    $rank = ['ok' => 0, 'soon' => 1, 'overdue' => 2, 'unfit' => 3];
    $out = [];
    foreach (mb_respiratory() as $e) {
        $s = mb_resp_state($e);
        if ($s !== 'ok' && $rank[$s] > $rank[$out[$e['person_id']] ?? 'ok']) $out[$e['person_id']] = $s;
    }
    return $out;
}

// ---------- Nachweise ----------

// Nachweise zu Akteneinträgen sind Dokumente der Ablage (Kategorie Nachweis, logic/dokumente.php) mit person_id und entry_id
function mb_add_files(int $entry, array $files): array {
    require_once __DIR__ . '/dokumente.php';
    $person = (int) db()->query('SELECT person_id FROM mb_entries WHERE id = ' . $entry)->fetchColumn();
    $errors = [];
    foreach ((array) ($files['name'] ?? []) as $i => $name) {
        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $r = dc_upload(['name' => $name, 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i]], ['category_id' => DC_PROOF, 'person_id' => $person, 'entry_id' => $entry]);
        if (is_string($r)) $errors[] = $r;
    }
    return $errors;
}

function mb_files(int $entry): array {
    $q = db()->prepare('SELECT id, file_name AS name, disk_name, size FROM documents WHERE entry_id = ? ORDER BY file_name');
    $q->execute([$entry]);
    return $q->fetchAll();
}

function mb_delete_files(array $files): void {
    require_once __DIR__ . '/dokumente.php';
    foreach ($files as $f) dc_delete($f);
}

// Person mit allen Einträgen und Nachweisen löschen. Hat sie Kassendaten (Beiträge, Buchungen), müssen die 10 Jahre bleiben:
// dann wird sie anonymisiert („Ehemaliges Mitglied #id“), Stammdaten, Akte, Dokumente und Bankdaten fallen weg; Buchungen und
// SEPA-Läufe bleiben unverändert (Aufbewahrungspflicht). Protokoll ohne Klardaten in mb_deletions. Gibt 'geloescht' oder 'anonymisiert'.
function mb_delete_person(int $id): string {
    require_once __DIR__ . '/dokumente.php';
    $db = db();
    $q = $db->prepare('SELECT EXISTS (SELECT 1 FROM ks_fees WHERE person_id = ?) OR EXISTS (SELECT 1 FROM ks_bookings WHERE person_id = ?)');
    $q->execute([$id, $id]);
    $keep = (bool) $q->fetchColumn();
    // Hochgeladene Dateien (die Zeilen fallen mit, die Dateien nicht von selbst); Belege einer Buchung bleiben
    $q = $db->prepare('SELECT id, disk_name FROM documents WHERE person_id = ? AND disk_name IS NOT NULL' . ($keep ? ' AND booking_id IS NULL' : ''));
    $q->execute([$id]);
    $files = $q->fetchAll();
    $db->beginTransaction();
    try {
        if ($keep) {
            $db->prepare('DELETE FROM documents WHERE person_id = ? AND booking_id IS NULL')->execute([$id]);
            $db->prepare('DELETE FROM mb_entries WHERE person_id = ?')->execute([$id]);
            $db->prepare('UPDATE gw_items SET holder_id = NULL WHERE holder_id = ?')->execute([$id]);
            $db->prepare('UPDATE fz_trips SET driver_id = NULL WHERE driver_id = ?')->execute([$id]);
            $db->prepare('DELETE FROM st_hosts WHERE person_id = ?')->execute([$id]); // Stammtisch: Wirt-Einträge fallen weg wie beim Löschen
            $db->prepare("UPDATE ks_members SET holder = '', iban = '', bic = '', note = '', method = IF(method = 'lastschrift', 'ueberweisung', method) WHERE person_id = ?")->execute([$id]);
            $db->prepare("UPDATE mb_people SET first_name = 'Ehemaliges Mitglied', last_name = CONCAT('#', id), birth_date = NULL, street = '', zip = '',
                city = '', phone = '', mobile = '', email = '', notes = '', user_id = NULL, licence = '', size_jacket = '', size_trousers = '',
                size_boots = '', size_gloves = '', size_helmet = '', club_until = IF(club_kind <> '', COALESCE(club_until, CURDATE()), club_until),
                service_until = IF(division <> '', COALESCE(service_until, CURDATE()), service_until), division = IF(division = '', '', 'ehemalig')
                WHERE id = ?")->execute([$id]);
        } else $db->prepare('DELETE FROM mb_people WHERE id = ?')->execute([$id]);
        $db->prepare('INSERT INTO mb_deletions (person_id, mode, user_id) VALUES (?, ?, ?)')->execute([$id, $keep ? 'anonymisiert' : 'geloescht', auth_user()['id'] ?? null]);
        fw_audit($keep ? 'person-anonymisiert' : 'person-geloescht', 'person', $id);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    foreach ($files as $f) @unlink(dc_dir() . '/' . basename($f['disk_name']));
    return $keep ? 'anonymisiert' : 'geloescht';
}

// ---------- Auswertungen ----------

// Runde Geburtstage im Zeitraum (50, 60, 65, 70, 75, ab 80 jedes Jahr), nur aktuelle Personen
function mb_birthdays(string $from, string $to): array {
    $out = [];
    foreach (db()->query('SELECT p.* FROM mb_people p WHERE p.birth_date IS NOT NULL AND ' . MB_CURRENT . ' AND ' . mb_scope()) as $p) {
        foreach (range((int) substr($from, 0, 4), (int) substr($to, 0, 4)) as $year) {
            $day = $year . substr($p['birth_date'], 4);
            $age = $year - (int) substr($p['birth_date'], 0, 4);
            if ($day >= $from && $day <= $to && (in_array($age, [50, 60, 65, 70, 75], true) || $age >= 80)) $out[] = ['person' => $p, 'date' => $day, 'years' => $age];
        }
    }
    usort($out, fn($a, $b) => $a['date'] <=> $b['date']);
    return $out;
}

// Jubiläen im Zeitraum: $field = club_since (Verein) oder service_since (Dienst)
function mb_anniversaries(string $field, array $years, string $from, string $to): array {
    $cond = $field === 'club_since' ? "p.club_kind <> '' AND p.club_until IS NULL" : "p.division = 'aktiv'";
    $out = [];
    foreach (db()->query("SELECT p.* FROM mb_people p WHERE p.$field IS NOT NULL AND $cond AND " . mb_scope()) as $p) {
        foreach (range((int) substr($from, 0, 4), (int) substr($to, 0, 4)) as $year) {
            $n = $year - (int) substr($p[$field], 0, 4);
            $day = $year . substr($p[$field], 4);
            if (in_array($n, $years, true) && $day >= $from && $day <= $to) $out[] = ['person' => $p, 'date' => $day, 'years' => $n];
        }
    }
    usort($out, fn($a, $b) => $a['date'] <=> $b['date']);
    return $out;
}

// Altersgrenzen im Zeitraum: Kinder werden 12, Jugend wird 18, Aktive werden 65
function mb_age_limits(string $from, string $to): array {
    $limits = ['kinder' => [12, 'Übertritt in die Jugendfeuerwehr'], 'jugend' => [18, 'Übertritt in den aktiven Dienst'], 'aktiv' => [65, 'Altersgrenze aktiver Dienst']];
    $out = [];
    foreach (db()->query("SELECT p.* FROM mb_people p WHERE p.birth_date IS NOT NULL AND p.division IN ('kinder', 'jugend', 'aktiv') AND " . mb_scope()) as $p) {
        if (!mb_service() && $p['division'] === 'aktiv') continue;
        [$age, $what] = $limits[$p['division']];
        $day = date('Y-m-d', strtotime($p['birth_date'] . " +$age years"));
        if ($day <= $to && $day >= date('Y-m-d', strtotime($from . ' -1 year'))) $out[] = ['person' => $p, 'date' => $day, 'years' => $age, 'what' => $what];
    }
    usort($out, fn($a, $b) => $a['date'] <=> $b['date']);
    return $out;
}

// ---------- Einstellungen und Erinnerungen (eingestellt vom Admin unter Admin › Einstellungen) ----------
// Gespeichert in gw_settings; Empfänger sind Rollen, keine gewählt = diese Erinnerung ist aus

function mb_settings(): array {
    static $s;
    if ($s) return $s;
    $s = ['mb_resp_days' => 30, 'mb_resp_roles' => [2, 3], 'mb_month_club_roles' => [4], 'mb_month_service_roles' => [2], 'mb_last_run' => '', 'mb_last_month' => ''];
    foreach (db()->query("SELECT name, value FROM gw_settings WHERE name LIKE 'mb\\_%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
        if (array_key_exists($k, $s)) $s[$k] = is_array($s[$k]) ? array_map('intval', array_filter(explode(',', $v), 'strlen')) : (is_int($s[$k]) ? (int) $v : $v);
    }
    return $s;
}

function mb_setting_save(string $name, int|string|array $value): void {
    db()->prepare('INSERT INTO gw_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
        ->execute([$name, is_array($value) ? implode(',', $value) : (string) $value]);
}

function mb_mail(array $roles, string $subject, string $body): int {
    if (!$roles) return 0;
    $q = db()->prepare('SELECT email FROM users WHERE role_id IN (' . implode(',', array_fill(0, count($roles), '?')) . ')');
    $q->execute(array_values($roles));
    $to = $q->fetchAll(PDO::FETCH_COLUMN);
    $url = rtrim((string) ((is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [])['url'] ?? ''), '/');
    return $to && send_mail($to, 'FIREWARE Mitglieder: ' . $subject, $body . ($url !== '' ? "\n\nKartei: $url/admin/mitglieder/" : '')) ? count($to) : 0;
}

// Einmal am Tag: ablaufende Atemschutz-Fristen (je Frist nur einmal). Einmal im Monat: Überblick über den Folgemonat.
// Die Mails nennen nur die Anzahl, keine Namen oder Eignungen (E-Mail ist unterwegs nicht sicher); die Liste steht in der Kartei.
// Läuft per Cron (logic/tools/erinnerungen.php) und zur Sicherheit beim Öffnen der Kartei. Gibt die Zahl der Empfänger zurück.
function mb_reminders(bool $force = false): int {
    if (!fw_area_on('mitglieder')) return 0; // Bereich abgeschaltet (Admin › Bereiche)
    $s = mb_settings();
    if (!$force && $s['mb_last_run'] === date('Y-m-d')) return 0;
    mb_setting_save('mb_last_run', date('Y-m-d'));
    $was = mb_system();
    mb_system(true);
    $sent = 0;
    $limit = date('Y-m-d', strtotime("+{$s['mb_resp_days']} days"));
    $due = array_filter(mb_respiratory(), fn($e) => $e['date_to'] && $e['date_to'] <= $limit && $e['reminded'] !== $e['date_to']);
    if ($due && $s['mb_resp_roles']) {
        $n = count($due);
        $sent += mb_mail($s['mb_resp_roles'], 'Atemschutz-Fristen', ($n === 1 ? 'Eine Atemschutz-Frist läuft' : "$n Atemschutz-Fristen laufen") . ' bald ab oder ist abgelaufen. Welche, steht in FIREWARE (Kartei › Auswertungen › Atemschutz-Fristen).');
        $q = db()->prepare('UPDATE mb_entries SET reminded = date_to WHERE id = ?');
        foreach ($due as $e) $q->execute([$e['id']]);
    }
    if ($force || $s['mb_last_month'] !== date('Y-m')) {
        mb_setting_save('mb_last_month', date('Y-m'));
        $from = date('Y-m-01', strtotime('first day of next month'));
        $to = date('Y-m-t', strtotime($from));
        $month = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][(int) substr($from, 5, 2)];
        $line = fn($r, $text) => '- ' . mb_date($r['date']) . ' ' . mb_name($r['person']) . ": $text";
        $club = array_merge(
            array_map(fn($r) => $line($r, "{$r['years']}. Geburtstag"), mb_birthdays($from, $to)),
            array_map(fn($r) => $line($r, "{$r['years']} Jahre im Verein"), mb_anniversaries('club_since', [25, 40, 50, 60, 70], $from, $to)));
        $service = array_merge(
            array_map(fn($r) => $line($r, "{$r['years']} Jahre im Feuerwehrdienst (Ehrenzeichen)"), mb_anniversaries('service_since', [25, 40], $from, $to)),
            array_map(fn($r) => $line($r, "wird {$r['years']}, {$r['what']}"), array_filter(mb_age_limits($from, $to), fn($r) => $r['date'] >= $from)));
        if ($club) $sent += mb_mail($s['mb_month_club_roles'], "Geburtstage und Jubiläen im $month", "Im $month gibt es " . count($club) . ' runde Geburtstage und Vereinsjubiläen. Wer, steht in FIREWARE (Kartei › Auswertungen).');
        if ($service) $sent += mb_mail($s['mb_month_service_roles'], "Dienstjubiläen und Altersgrenzen im $month", "Im $month gibt es " . count($service) . ' Dienstjubiläen und Altersgrenzen. Wer, steht in FIREWARE (Kartei › Auswertungen).');
    }
    mb_system($was);
    return $sent;
}
