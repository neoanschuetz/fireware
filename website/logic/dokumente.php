<?php
// Dokumente: eine Ablage für alles (Tabelle documents). Ein Dokument ist hochgeladen (eine Datei, z. B. Fahrzeugschein, Nachweis)
// oder am Bildschirm unterschrieben (Ausgabe/Rückgabe von Geräten, Erklärungen, Einverständnis der Erziehungsberechtigten; Vorlagen
// doc_templates mit Platzhaltern, danach unveränderlich, das PDF entsteht bei jedem Abruf). Jedes gehört zu höchstens einem:
// Person (auch als Nachweis zu einem Akteneintrag), Fahrzeug, Gerät, Einsatz, Buchung der Kasse (Beleg) – oder ist allgemein. Kategorien (dc_categories)
// regeln über role_access (kind 'dokumentart'), welche Rollen sie sehen; ohne Eintrag gilt, wer das Zugehörige sehen darf.
require_once __DIR__ . '/geraete.php';
require_once __DIR__ . '/mitglieder.php';
require_once __DIR__ . '/pdf.php';

const DC_SIGNED_CATEGORY = ['issue' => 2, 'return' => 2, 'declaration' => 3, 'guardian' => 3];
const DC_PROOF = 4;           // Kategorie der Nachweise aus der Akte
const DC_FIXED = [1, 2, 3, 4]; // braucht die Software, lassen sich nicht löschen
const DC_TARGETS = ['allgemein' => 'Allgemein', 'person' => 'Personen', 'fahrzeug' => 'Fahrzeuge', 'geraet' => 'Geräte', 'einsatz' => 'Einsätze', 'buchung' => 'Kasse'];
// Was sich hochladen lässt: Endung => Medientyp (Bilder und PDF öffnen im Browser, der Rest lädt herunter)
const DC_TYPES = [
    'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
    'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'odt' => 'application/vnd.oasis.opendocument.text', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet', 'txt' => 'text/plain',
];
const DOC_KINDS = ['issue' => 'Ausgabe', 'return' => 'Rückgabe', 'declaration' => 'Erklärung', 'guardian' => 'Erziehungsberechtigte'];
const DOC_TARGETS = ['alle' => 'Alle Personen', 'aktiv' => 'Aktiver Dienst', 'jugend' => 'Jugend und Kinder', 'verein' => 'Vereinsmitglieder'];
const DOC_TARGET_SQL = [
    'alle' => MB_CURRENT, 'aktiv' => "p.division = 'aktiv'", 'jugend' => "p.division IN ('kinder', 'jugend')",
    'verein' => "p.club_kind <> '' AND p.club_until IS NULL",
];
const DOC_CONDITIONS = ['ok' => 'in Ordnung', 'beschaedigt' => 'beschädigt', 'verloren' => 'verloren'];
const DOC_PLACEHOLDERS = [
    'name' => 'Vor- und Nachname', 'vorname' => 'Vorname', 'nachname' => 'Nachname', 'geburtsdatum' => 'Geburtsdatum', 'anschrift' => 'Anschrift',
    'geraet' => 'Gerät', 'seriennummer' => 'Seriennummer', 'code' => 'Code des Etiketts', 'kategorie' => 'Kategorie des Geräts',
    'datum' => 'heutiges Datum', 'ausgebender' => 'wer ausgibt / annimmt', 'zustand' => 'Zustand bei Rückgabe',
    'erziehungsberechtigter' => 'Name der/des Erziehungsberechtigten', 'feuerwehr' => 'Freiwilligen Feuerwehr Mariakirchen',
];
const DOC_SOON_DAYS = 30;

// Alle Dokumente sehen mit Lesen, Vorlagen/Kategorien pflegen und überall ablegen mit Schreiben (doc_manage(true))
function doc_manage(bool $write = false): bool { return $write ? auth_can_write('dokumente') : auth_can('dokumente'); }
function doc_items(): bool { return auth_can(['personal', 'geraete', 'dokumente']); }
// Unterschriften einholen (Erklärungen) braucht Schreiben auf Dokumente oder die Kartei; Ausgabe/Rückgabe Schreiben auf Personal oder Inventur
function doc_can_sign(): bool { return auth_can_write(['dokumente', 'personal', 'mitglieder', 'jugend']); }
function doc_can_issue(): bool { return auth_can_write(['personal', 'geraete']); }

// ---------- Vorlagen ----------

function doc_template(int $id): ?array {
    $q = db()->prepare('SELECT * FROM doc_templates WHERE id = ?');
    $q->execute([$id]);
    $t = $q->fetch() ?: null;
    if ($t) {
        $q = db()->prepare('SELECT category_id FROM doc_template_categories WHERE template_id = ?');
        $q->execute([$id]);
        $t['categories'] = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    }
    return $t;
}

function doc_templates(array $kinds, bool $activeOnly = true): array {
    $q = db()->prepare('SELECT * FROM doc_templates WHERE kind IN (' . implode(',', array_fill(0, count($kinds), '?')) . ')' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY name');
    $q->execute($kinds);
    return array_column($q->fetchAll(), null, 'id');
}

// Vorschlag für Ausgabe/Rückgabe: die Vorlage der Kategorie; bei der Rückgabe sonst eine ohne Kategorie (gilt für alle)
function doc_suggest(string $kind, ?int $category): ?int {
    $q = db()->prepare('SELECT t.id FROM doc_templates t JOIN doc_template_categories c ON c.template_id = t.id WHERE t.kind = ? AND t.active = 1 AND c.category_id = ? ORDER BY t.name LIMIT 1');
    $q->execute([$kind, (int) $category]);
    if ($id = $q->fetchColumn()) return (int) $id;
    if ($kind !== 'return') return null;
    $q = db()->prepare('SELECT id FROM doc_templates t WHERE kind = ? AND active = 1 AND NOT EXISTS (SELECT 1 FROM doc_template_categories c WHERE c.template_id = t.id) ORDER BY name LIMIT 1');
    $q->execute([$kind]);
    return ($id = $q->fetchColumn()) ? (int) $id : null;
}

// Werte der Platzhalter für eine Person, optional ein Gerät (gw_items mit category, code) und Zusätzliches
// Anschrift und Geburtsdatum nur für Personen, die der Angemeldete in der Kartei sieht (der Gerätewart gibt aus, ohne die Kartei zu sehen);
// ohne Angemeldeten (Werkzeuge auf der Kommandozeile) alles
function doc_vars(array $person, ?array $item = null, array $extra = []): array {
    $user = auth_user();
    if ($user && isset($person['id']) && !mb_person((int) $person['id'])) $person = array_diff_key($person, array_flip(['birth_date', 'street', 'zip', 'city']));
    return array_merge([
        'name' => "{$person['first_name']} {$person['last_name']}", 'vorname' => $person['first_name'], 'nachname' => $person['last_name'],
        'geburtsdatum' => mb_date($person['birth_date'] ?? null),
        'anschrift' => trim(($person['street'] ?? '') . ', ' . trim(($person['zip'] ?? '') . ' ' . ($person['city'] ?? '')), ', ') ?: '–',
        'geraet' => $item['name'] ?? '–', 'seriennummer' => ($item['serial'] ?? '') !== '' ? $item['serial'] : '–',
        'code' => $item['code'] ?? '–', 'kategorie' => $item['category'] ?? '–',
        'datum' => date('d.m.Y'), 'ausgebender' => $user ? ($user['name'] !== '' ? $user['name'] : $user['email']) : '–',
        'zustand' => '–', 'erziehungsberechtigter' => '…', 'feuerwehr' => DOC_PLACEHOLDERS['feuerwehr'],
    ], $extra);
}

function doc_fill(string $text, array $vars): string {
    return strtr($text, array_combine(array_map(fn($k) => '{' . $k . '}', array_keys($vars)), array_values($vars)));
}

// Beispielwerte für die Vorschau im Vorlagen-Editor
function doc_sample(): array {
    return doc_vars(['first_name' => 'Max', 'last_name' => 'Muster', 'birth_date' => '1990-05-17', 'street' => 'Kreuzstraße 1', 'zip' => '94424', 'city' => 'Mariakirchen'],
        ['name' => 'Funkmeldeempfänger Nr. 7', 'serial' => 'SW-48213', 'code' => 'K7MX2QPA', 'category' => 'Melder'],
        ['zustand' => 'beschädigt – Clip abgebrochen', 'erziehungsberechtigter' => 'Erika Muster']);
}

// ---------- Unterschriften ----------
// Striche als [[[x, y], …], …], Koordinaten 0..1 im Feld (Seitenverhältnis 3:1). Gibt die geprüfte, gerundete Fassung zurück oder null.
function doc_signature(?string $json): ?string {
    if ($json === null || strlen($json) > 200000) return null;
    $strokes = json_decode($json, true);
    if (!is_array($strokes) || count($strokes) > 300) return null;
    $out = [];
    $total = 0;
    foreach ($strokes as $stroke) {
        if (!is_array($stroke)) return null;
        $points = [];
        foreach ($stroke as $pt) {
            if (!is_array($pt) || count($pt) !== 2 || !is_numeric($pt[0]) || !is_numeric($pt[1])) return null;
            $points[] = [round(max(0, min(1, (float) $pt[0])), 4), round(max(0, min(1, (float) $pt[1])), 4)];
        }
        if ($points) { $out[] = $points; $total += count($points); }
    }
    return $total >= 8 ? json_encode($out) : null;
}

// ---------- Dokumente ----------

function doc_number(): string {
    $year = date('Y');
    $q = db()->prepare('SELECT MAX(CAST(SUBSTRING(number, 8) AS UNSIGNED)) FROM documents WHERE number LIKE ?');
    $q->execute(["D-$year-%"]);
    return sprintf('D-%s-%04d', $year, (int) $q->fetchColumn() + 1);
}

// Fügt eine Zeile mit neuer Nummer ein (bei gleichzeitig vergebener Nummer noch einmal)
function dc_insert(array $row): int {
    if (isset($row['title'])) $row['title'] = mb_substr((string) $row['title'], 0, 160); // Spaltenbreite; Titel aus Belegnummer + Text können länger werden
    for ($try = 0; ; $try++) {
        $row['number'] = doc_number();
        if (($row['source'] ?? '') === 'signed') $row['checksum'] = doc_checksum($row);
        try {
            db()->prepare('INSERT INTO documents (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
            return (int) db()->lastInsertId();
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062 || $try > 3) throw $e;
        }
    }
}

// Legt ein unterschriebenes Dokument an. $f: template (Zeile), person_id, item_id, body, data, signer_name, signature, second_name, second_signature
// (signed_at nur für Testdaten)
function doc_create(array $f): int {
    $kind = $f['template']['kind'] ?? $f['kind'];
    return dc_insert([
        'number' => '', 'source' => 'signed', 'category_id' => DC_SIGNED_CATEGORY[$kind], 'template_id' => $f['template']['id'] ?? null,
        'template_version' => $f['template']['version'] ?? 0, 'kind' => $kind, 'person_id' => $f['person_id'], 'item_id' => $f['item_id'] ?? null,
        'title' => $f['template']['title'] ?? $f['title'], 'body' => $f['body'], 'data' => json_encode($f['data'] ?? [], JSON_UNESCAPED_UNICODE),
        'signer_name' => $f['signer_name'], 'signature' => $f['signature'], 'second_name' => $f['second_name'] ?? null,
        'second_signature' => $f['second_signature'] ?? null, 'user_id' => auth_user()['id'] ?? null, 'signed_at' => $f['signed_at'] ?? date('Y-m-d H:i:s'),
    ]);
}

function doc_checksum(array $d): string {
    return hash('sha256', json_encode([$d['number'], $d['title'], $d['body'], json_decode((string) $d['data'], true), $d['signer_name'], $d['signature'],
        $d['second_name'], $d['second_signature'], date('Y-m-d H:i:s', strtotime($d['signed_at']))], JSON_UNESCAPED_UNICODE));
}

// Ein Dokument mit allem, was die Ablage zeigt: Kategorie, wem es gehört, wer es erfasst hat
const DC_SELECT = "SELECT d.*, c.name AS category, CONCAT(p.last_name, ', ', p.first_name) AS person, v.short AS vehicle, i.name AS item,
    CONCAT(DATE_FORMAT(e.date, '%d.%m.%Y'), ' ', e.keyword) AS incident, u.name AS user_name, u.email AS user_email,
    CONCAT('Beleg ', YEAR(kb.date), '-', LPAD(kb.nr, 3, '0'), ' ', COALESCE(NULLIF(kb.counterparty, ''), kb.text)) AS booking
    FROM documents d JOIN dc_categories c ON c.id = d.category_id LEFT JOIN mb_people p ON p.id = d.person_id LEFT JOIN fz_vehicles v ON v.id = d.vehicle_id
    LEFT JOIN gw_items i ON i.id = d.item_id LEFT JOIN ez_incidents e ON e.id = d.incident_id LEFT JOIN users u ON u.id = d.user_id
    LEFT JOIN ks_bookings kb ON kb.id = d.booking_id";

function doc_get(int $id): ?array {
    $q = db()->prepare(DC_SELECT . ' WHERE d.id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

// Alle Dokumente, die der Angemeldete sehen darf; $where/$args grenzen ein (z. B. 'd.vehicle_id = ?')
function dc_list(string $where = '1', array $args = []): array {
    $q = db()->prepare(DC_SELECT . " WHERE $where ORDER BY COALESCE(d.signed_at, d.created_at) DESC, d.id DESC");
    $q->execute($args);
    return array_values(array_filter($q->fetchAll(), 'doc_visible'));
}


// Wem ein Dokument gehört: ['person', 12] … oder ['allgemein', 0]
function dc_target(array $d): array {
    foreach (['person_id' => 'person', 'vehicle_id' => 'fahrzeug', 'item_id' => 'geraet', 'incident_id' => 'einsatz', 'booking_id' => 'buchung'] as $col => $type) if ($d[$col]) return [$type, (int) $d[$col]];
    return ['allgemein', 0];
}

function dc_target_label(array $d): string {
    return match (dc_target($d)[0]) {
        'person' => (string) $d['person'], 'fahrzeug' => (string) $d['vehicle'], 'geraet' => (string) $d['item'], 'einsatz' => (string) $d['incident'], 'buchung' => (string) $d['booking'], default => 'Allgemein',
    };
}

// Sehen: die Kategorie muss für die eigene Rolle frei sein. Belege nur mit Kasse und Dokumente einer Person nur, wem die Kartei
// sie zeigt (Verein und Dienst bleiben getrennt), auch mit dem Recht „Dokumente“; Nachweise zu einem Akte-Eintrag (z. B. G 26) nur,
// wer diesen Teil der Akte sieht. Ausgabe/Rückgabe außerdem, wer Geräte ausgibt. Alles andere mit „Dokumente“, sonst wer das
// Zugehörige pflegt oder sehen darf: Fahrzeuge, Inventur, Einsätze („Mängel melden“ allein reicht nicht für Fahrzeugschein, Verträge …).
function doc_visible(array $d): bool {
    if (!access_allowed('dokumentart', (int) $d['category_id'])) return false;
    $type = dc_target($d)[0];
    if ($type === 'buchung') return auth_can('kasse');
    if (in_array($d['kind'], ['issue', 'return'], true) && auth_can(['personal', 'geraete'])) return true;
    if ($type === 'person') {
        $person = mb_person((int) $d['person_id']);
        if (!$person) return false;
        if (empty($d['entry_id'])) return true;
        $q = db()->prepare('SELECT kind FROM mb_entries WHERE id = ?');
        $q->execute([$d['entry_id']]);
        return isset(mb_tabs($person)[MB_KINDS[$q->fetchColumn()][1] ?? 'dienst']);
    }
    if (doc_manage()) return true;
    return match ($type) {
        'fahrzeug' => auth_can(['fahrzeuge', 'einsaetze']),
        'geraet' => auth_can('geraete'),
        'einsatz' => auth_can('einsaetze'),
        default => false,
    };
}

// Hochladen, ändern, löschen: wer das Zugehörige pflegt, mit „Dokumente“ außerdem überall außer bei Belegen (nur Kasse)
// und bei Personen, die die Kartei nicht zeigt
function dc_can_edit(string $type, int $id = 0): bool {
    if ($type === 'buchung') return auth_can_write('kasse') && !dc_booking_closed($id);
    if ($type === 'person') return $id && mb_person($id) !== null && auth_can_write(['personal', 'mitglieder', 'dokumente']);
    if (doc_manage(true)) return true;
    return match ($type) {
        'fahrzeug' => auth_can_write('fahrzeuge'),
        'geraet' => auth_can_write('geraete'),
        'einsatz' => auth_can_write('einsaetze'),
        default => false,
    };
}

// Belege einer Buchung im abgeschlossenen Jahr bleiben, wie sie sind (Jahresabschluss der Kasse)
function dc_booking_closed(int $id): bool {
    require_once __DIR__ . '/kasse.php';
    $q = db()->prepare('SELECT YEAR(date) FROM ks_bookings WHERE id = ?');
    $q->execute([$id]);
    $year = $q->fetchColumn();
    return $year !== false && ks_closed((int) $year);
}

function dc_categories(): array {
    static $all;
    return $all ??= array_column(db()->query('SELECT * FROM dc_categories ORDER BY sort, name')->fetchAll(), null, 'id');
}

function dc_my_categories(): array {
    return array_filter(dc_categories(), fn($c) => access_allowed('dokumentart', (int) $c['id']));
}

// ---------- Dateien ----------

function dc_dir(): string { return __DIR__ . '/data/dokumente'; }

function dc_size(int $bytes): string {
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
}

// Speichert eine hochgeladene Datei; gibt [disk_name, Name, Größe] oder einen Fehlertext zurück
function dc_store(string $tmp, string $name, bool $uploaded = true): array|string {
    $name = trim(class_exists('Normalizer') ? (Normalizer::normalize(basename($name)) ?: basename($name)) : basename($name));
    if (!isset(DC_TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))])) return "„{$name}“: diese Dateiart geht nicht (PDF, Bild, Word, Excel, Text).";
    if (!is_dir(dc_dir())) mkdir(dc_dir(), 0770, true);
    $disk = bin2hex(random_bytes(16));
    if (!($uploaded ? move_uploaded_file($tmp, dc_dir() . "/$disk") : copy($tmp, dc_dir() . "/$disk"))) return "„{$name}“ ließ sich nicht speichern.";
    return [$disk, mb_substr($name, 0, 200), filesize(dc_dir() . "/$disk")];
}

// Lädt eine Datei als neues Dokument hoch. $f: title, category_id, person_id/entry_id/vehicle_id/item_id/incident_id/booking_id, valid_until, note
function dc_upload(array $file, array $f): int|string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return 'Bitte eine Datei auswählen.';
    if ($file['error'] !== UPLOAD_ERR_OK) return 'Die Datei ist zu groß oder kam nicht vollständig an.';
    $stored = dc_store($file['tmp_name'], $file['name'], $f['uploaded'] ?? true);
    if (is_string($stored)) return $stored;
    [$disk, $name, $size] = $stored;
    unset($f['uploaded']);
    $f['title'] = trim((string) ($f['title'] ?? '')) !== '' ? $f['title'] : pathinfo($name, PATHINFO_FILENAME);
    return dc_insert(['number' => '', 'source' => 'upload', 'file_name' => $name, 'disk_name' => $disk, 'size' => $size, 'user_id' => auth_user()['id'] ?? null] + $f);
}

function dc_delete(array $d): void {
    db()->prepare('DELETE FROM documents WHERE id = ?')->execute([$d['id']]);
    if ($d['disk_name']) @unlink(dc_dir() . '/' . basename($d['disk_name']));
}

// Gültigkeit: '' ok, 'soon' läuft bald ab, 'expired' abgelaufen
function dc_valid_state(?string $until): string {
    if (!$until) return '';
    if ($until < date('Y-m-d')) return 'expired';
    return $until <= date('Y-m-d', strtotime('+' . doc_settings()['doc_valid_days'] . ' days')) ? 'soon' : '';
}

// Kurze Liste für Akte, Fahrzeug, Gerät, Einsatz; $base: Weg zu pages/admin/
function dc_mini(array $docs, string $base): string {
    if (!$docs) return '<p class="muted">Keine Dokumente.</p>';
    $out = '<ul class="mini">';
    foreach ($docs as $d) {
        $state = dc_valid_state($d['valid_until']);
        $open = $d['source'] === 'signed' ? "{$base}dokumente/pdf.php?id={$d['id']}" : "{$base}dokumente/datei.php?id={$d['id']}";
        $out .= '<li class="' . ($d['voided_at'] ? 'void' : ($state === 'expired' ? 'overdue' : '')) . '"><a href="' . $open . '" target="_blank">' . htmlspecialchars($d['title']) . '</a><span>'
            . htmlspecialchars($d['category']) . ' · ' . mb_date($d['signed_at'] ?? $d['created_at']) . ($d['valid_until'] ? ' · gültig bis ' . mb_date($d['valid_until']) : '')
            . ' · <a href="' . $base . 'dokumente/index.php?doc=' . $d['id'] . '">Ablage</a></span></li>';
    }
    return $out . '</ul>';
}

function doc_person_docs(int $person): array { return dc_list('d.person_id = ?', [$person]); }

// Pflichtdokumente (Erklärungen, Erziehungsberechtigte), die fehlen, abgelaufen sind oder bald ablaufen.
// [['person' => …, 'template' => …, 'state' => missing|expired|soon, 'last' => Datum|null, 'due' => Datum|null], …]
function doc_required(?int $person = null, bool $all = false): array {
    $out = [];
    foreach (doc_templates(['declaration', 'guardian']) as $t) {
        $sql = 'SELECT p.*, MAX(d.signed_at) AS last FROM mb_people p LEFT JOIN documents d ON d.person_id = p.id AND d.template_id = ? AND d.voided_at IS NULL
            WHERE ' . DOC_TARGET_SQL[$t['kind'] === 'guardian' ? 'jugend' : $t['target']] . ' AND ' . ($all ? '1' : mb_scope()) . ($person ? ' AND p.id = ?' : '') . ' GROUP BY p.id ORDER BY p.last_name, p.first_name';
        $q = db()->prepare($sql);
        $q->execute($person ? [$t['id'], $person] : [$t['id']]);
        foreach ($q->fetchAll() as $p) {
            $due = $p['last'] && $t['renew_months'] ? date('Y-m-d', strtotime($p['last'] . " +{$t['renew_months']} months")) : null;
            $state = !$p['last'] ? 'missing' : ($due === null ? null : ($due < date('Y-m-d') ? 'expired' : ($due <= date('Y-m-d', strtotime('+' . DOC_SOON_DAYS . ' days')) ? 'soon' : null)));
            if ($state) $out[] = ['person' => $p, 'template' => $t, 'state' => $state, 'last' => $p['last'], 'due' => $due];
        }
    }
    return $out;
}

function doc_state_label(array $r): string {
    return match ($r['state']) {
        'missing' => 'fehlt',
        'expired' => 'abgelaufen seit ' . mb_date($r['due']),
        default => 'läuft ab am ' . mb_date($r['due']),
    };
}

// ---------- PDF ----------

function doc_pdf(array $d): never {
    $pdf = new Pdf();
    $pdf->addPage();
    $l = 20; $w = 170;
    $pdf->logo($l, 14, 50);
    $pdf->text($l + $w, 25.6, $d['number'], 9, false, 'r', .35);
    $y = $pdf->paragraph($l, 40, $w, (string) $d['title'], 16, true, 1.2) + 4;
    $y = $pdf->paragraph($l, $y, $w, (string) ($d['body'] ?? ''), 10.5, false, 1.45) + 3;
    $data = json_decode($d['data'], true) ?: [];
    if ($data) {
        $pdf->line($l, $y - 3, $l + $w, $y - 3, .2, .7);
        foreach ($data as $label => $value) {
            $pdf->text($l, $y + 2, $label, 9, false, 'l', .4);
            $y = max($y + 6, $pdf->paragraph($l + 38, $y + 2, $w - 38, (string) $value, 10) - 2);
        }
        $y += 2;
    }
    $y = max($y + 6, 150);
    $pdf->text($l, $y, 'Mariakirchen, ' . date('d.m.Y, H:i', strtotime($d['signed_at'])) . ' Uhr', 10);
    $y += 6;
    $box = function (float $x, float $y, ?string $json, string $name, string $role) use ($pdf) {
        $bw = 78; $bh = 26;
        foreach (json_decode((string) $json, true) ?: [] as $stroke) $pdf->polyline(array_map(fn($p) => [$x + $p[0] * $bw, $y + $p[1] * $bh], $stroke), .45);
        $pdf->line($x, $y + $bh, $x + $bw, $y + $bh, .3);
        $pdf->text($x, $y + $bh + 4.5, $name, 9.5);
        $pdf->text($x, $y + $bh + 8.5, $role, 7.5, false, 'l', .45);
    };
    $roles = ['issue' => 'Empfänger/in', 'return' => 'Rückgeber/in', 'declaration' => 'Unterschrift', 'guardian' => 'Erziehungsberechtigte/r'];
    $box($l, $y, $d['signature'], $d['signer_name'], $roles[$d['kind']]);
    if ($d['second_signature']) $box($l + 92, $y, $d['second_signature'], (string) $d['second_name'], 'Annehmende/r');
    $by = $d['user_name'] ?? '' ?: ($d['user_email'] ?? '');
    $pdf->line($l, 278, $l + $w, 278, .2, .7);
    $pdf->text($l, 282, "Dokument {$d['number']} · unterschrieben am " . date('d.m.Y \u\m H:i:s', strtotime($d['signed_at'])) . ' · Vorlage Version ' . $d['template_version'] . ($by !== '' ? " · erfasst von $by" : ''), 7, false, 'l', .4);
    $pdf->text($l, 286, 'Prüfsumme (SHA-256): ' . $d['checksum'] . (doc_checksum($d) === $d['checksum'] ? '' : '  – STIMMT NICHT ÜBEREIN'), 7, false, 'l', .4);
    if ($d['voided_at']) {
        $pdf->watermark('UNGÜLTIG');
        $pdf->text($l, 274, 'Für ungültig erklärt am ' . mb_date($d['voided_at']) . ': ' . $d['void_reason'], 8.5, true);
    }
    $pdf->output($d['number'] . '.pdf');
    exit;
}

// ---------- Erinnerung (eingestellt unter Admin › Einstellungen) ----------

function doc_settings(): array {
    static $s;
    if ($s) return $s;
    $s = ['doc_month_roles' => [1], 'doc_last_month' => '', 'doc_valid_days' => 30, 'doc_valid_roles' => [1], 'doc_last_run' => ''];
    foreach (db()->query("SELECT name, value FROM gw_settings WHERE name LIKE 'doc\\_%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
        if (array_key_exists($k, $s)) $s[$k] = is_array($s[$k]) ? array_map('intval', array_filter(explode(',', $v), 'strlen')) : (is_int($s[$k]) ? (int) $v : $v);
    }
    return $s;
}

function doc_mail(array $roles, string $subject, string $body): int {
    if (!$roles) return 0;
    $q = db()->prepare('SELECT email FROM users WHERE role_id IN (' . implode(',', array_fill(0, count($roles), '?')) . ')');
    $q->execute(array_values($roles));
    $to = $q->fetchAll(PDO::FETCH_COLUMN);
    $url = rtrim((string) (gw_config()['url'] ?? ''), '/');
    return $to && send_mail($to, "FIREWARE Dokumente: $subject", $body . ($url !== '' ? "\n\nAblage: $url/admin/dokumente/" : '')) ? count($to) : 0;
}

// Einmal am Tag: Dokumente, deren Gültigkeit bald endet (je Ablaufdatum einmal). Einmal im Monat: fehlende und ablaufende Pflicht-Unterschriften.
function doc_reminders(bool $force = false): int {
    $s = doc_settings();
    $sent = 0;
    if ($force || $s['doc_last_run'] !== date('Y-m-d')) {
        mb_setting_save('doc_last_run', date('Y-m-d'));
        $q = db()->prepare(DC_SELECT . ' WHERE d.voided_at IS NULL AND d.valid_until IS NOT NULL AND d.valid_until <= ? AND (d.reminded IS NULL OR d.reminded <> d.valid_until)');
        $q->execute([date('Y-m-d', strtotime("+{$s['doc_valid_days']} days"))]);
        if (($due = $q->fetchAll()) && $s['doc_valid_roles']) {
            // Nur die Anzahl, keine Namen (E-Mail ist unterwegs nicht sicher); welche, zeigt die Ablage
            $sent += doc_mail($s['doc_valid_roles'], count($due) === 1 ? 'ein Dokument läuft ab' : count($due) . ' Dokumente laufen ab',
                (count($due) === 1 ? 'Ein Dokument läuft' : count($due) . ' Dokumente laufen') . ' bald ab oder ist abgelaufen. Welche, steht in FIREWARE in der Ablage.');
            $u = db()->prepare('UPDATE documents SET reminded = valid_until WHERE id = ?');
            foreach ($due as $d) $u->execute([$d['id']]);
        }
    }
    if ($force || $s['doc_last_month'] !== date('Y-m')) {
        mb_setting_save('doc_last_month', date('Y-m'));
        $open = doc_required(null, true);
        if ($open && $s['doc_month_roles']) {
            $sent += doc_mail($s['doc_month_roles'], count($open) . ' Unterschriften fehlen oder laufen ab',
                count($open) . ' Unterschriften fehlen oder müssen erneuert werden. Bei wem, steht in FIREWARE in der Ablage.');
        }
    }
    return $sent;
}
