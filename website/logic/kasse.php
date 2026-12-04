<?php
// Kasse des Vereins (Verwaltung › Kasse, pages/admin/kasse/): Kassenbuch mit Konten und Kategorien, Belege als Dokumente
// (documents.booking_id), Mitgliedsbeiträge je Jahr, SEPA-Lastschrift (pain.008), Kontoauszug einlesen (CSV), Jahresabschluss.
// Recht 'kasse': Lesen = ansehen und exportieren (z. B. Kassenprüfer), Schreiben = alles andere. Beträge immer in Cent.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mitglieder.php';
date_default_timezone_set('Europe/Berlin');

const KS_FEE_CATEGORY = 1;
const KS_FIXED_CATEGORIES = [1];
const KS_SPHERES = ['ideell' => 'Ideeller Bereich', 'vermoegen' => 'Vermögensverwaltung', 'zweck' => 'Zweckbetrieb', 'wirtschaft' => 'Wirtschaftlicher Geschäftsbetrieb'];
const KS_KINDS = ['bank' => 'Bankkonto', 'bar' => 'Barkasse'];
const KS_METHODS = ['lastschrift' => 'Lastschrift', 'ueberweisung' => 'Überweisung', 'bar' => 'Bar'];
const KS_FEE_STATUS = ['offen' => 'Offen', 'bezahlt' => 'Bezahlt', 'erlassen' => 'Erlassen'];
const KS_MEMBER_SQL = "p.club_kind <> '' AND p.club_until IS NULL";
const KS_IMPORT_MAX = 1000;

function ks_page(string $login): array {
    $user = auth_require($login, 'kasse');
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_token_ok()) {
        http_response_code(400);
        exit('Die Seite war zu lange offen. Bitte zurückgehen, neu laden und noch einmal versuchen.');
    }
    return $user;
}
function ks_write(): bool { return auth_can_write('kasse'); }
function ks_need_write(): void {
    if (!ks_write()) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
}
function ks_flash(): ?string {
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}
function ks_redirect(string $to, ?string $flash = null): never {
    if ($flash !== null) $_SESSION['flash'] = $flash;
    header('Location: ' . $to, true, 303);
    exit;
}

// ---------- Einstellungen (gw_settings, Präfix ks_) ----------

function ks_settings(): array {
    static $s;
    if ($s) return $s;
    $s = ['ks_fee_aktiv' => 1500, 'ks_fee_foerdernd' => 1500, 'ks_fee_ehren' => 0, 'ks_creditor_name' => 'Freiwillige Feuerwehr Mariakirchen e. V.',
        'ks_creditor_id' => '', 'ks_creditor_account' => 0, 'ks_closed' => [], 'ks_fee_text' => 'Mitgliedsbeitrag {jahr} Freiwillige Feuerwehr Mariakirchen'];
    foreach (db()->query("SELECT name, value FROM gw_settings WHERE name LIKE 'ks\\_%'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
        if (array_key_exists($k, $s)) $s[$k] = is_array($s[$k]) ? array_map('intval', array_filter(explode(',', $v), 'strlen')) : (is_int($s[$k]) ? (int) $v : $v);
    }
    return $s;
}

function ks_setting_save(string $name, int|string|array $value): void {
    db()->prepare('INSERT INTO gw_settings (name, value) VALUES (?, ?) AS n ON DUPLICATE KEY UPDATE value = n.value')
        ->execute([$name, is_array($value) ? implode(',', $value) : (string) $value]);
}

// ---------- Beträge, IBAN ----------

function ks_eur(int $cents, bool $sign = false): string {
    $s = number_format(abs($cents) / 100, 2, ',', '.') . ' €';
    return ($cents < 0 ? '−' : ($sign && $cents > 0 ? '+' : '')) . $s;
}

// „1.234,56“, „1234.56“, „-12,5“, „12 €“ → Cent; null, wenn es keine Zahl ist
function ks_parse_amount(string|int|float $raw): ?int {
    if (is_int($raw) || is_float($raw)) return (int) round($raw * 100);
    $s = str_replace(['−', '–', "\u{a0}", ' ', '€', 'EUR'], ['-', '-', '', '', '', ''], trim($raw));
    if ($s === '') return null;
    $neg = false;
    if (str_starts_with($s, '-')) { $neg = true; $s = substr($s, 1); }
    elseif (str_starts_with($s, '+')) $s = substr($s, 1);
    elseif (str_ends_with($s, '-')) { $neg = true; $s = substr($s, 0, -1); }
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $s) || preg_match('/^\d+(,\d{1,2})?$/', $s)) $s = str_replace(['.', ','], ['', '.'], $s);
    elseif (preg_match('/^\d{1,3}(,\d{3})+\.\d{1,2}$/', $s)) $s = str_replace(',', '', $s); // englisch nur mit Dezimalpunkt, „12,345“ bleibt ungültig
    elseif (!preg_match('/^\d+(\.\d{1,2})?$/', $s)) return null;
    $c = (int) round((float) $s * 100);
    return $neg ? -$c : $c;
}

function ks_iban_norm(string $iban): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $iban)); }

function ks_iban_ok(string $iban): bool {
    $iban = ks_iban_norm($iban);
    if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) return false;
    if (str_starts_with($iban, 'DE') && strlen($iban) !== 22) return false;
    $num = '';
    foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $ch) $num .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
    $mod = 0;
    foreach (str_split($num, 7) as $part) $mod = (int) ((string) $mod . $part) % 97;
    return $mod === 1;
}

function ks_iban_format(string $iban): string { return trim(chunk_split(ks_iban_norm($iban), 4, ' ')); }

function ks_bic_ok(string $bic): bool { return (bool) preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', strtoupper($bic)); }

// Gläubiger-Identifikationsnummer, z. B. DE98ZZZ09999999999: Prüfziffer wie bei der IBAN, die Geschäftsbereichskennung (ZZZ) zählt nicht mit
function ks_creditor_id_ok(string $id): bool {
    $id = ks_iban_norm($id);
    if (!preg_match('/^([A-Z]{2})(\d{2})[A-Z0-9]{3}([A-Z0-9]{1,28})$/', $id, $m)) return false;
    if ($m[1] === 'DE' && strlen($id) !== 18) return false;
    $num = '';
    foreach (str_split($m[3] . $m[1] . $m[2]) as $ch) $num .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
    $mod = 0;
    foreach (str_split($num, 7) as $part) $mod = (int) ((string) $mod . $part) % 97;
    return $mod === 1;
}

// Zeichen, die SEPA erlaubt (Latin-Teilmenge); Umlaute werden umschrieben
function ks_sepa_text(string $s, int $max): string {
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss', '&' => '+']);
    $s = preg_replace("~[^A-Za-z0-9/?:().,'+ -]~", '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: '');
    return mb_substr(trim(preg_replace('/ +/', ' ', $s)), 0, $max);
}

// ---------- Konten, Kategorien, Jahre ----------

function ks_accounts(bool $withArchived = false): array {
    return array_column(db()->query('SELECT * FROM ks_accounts' . ($withArchived ? '' : ' WHERE archived = 0') . ' ORDER BY archived, sort, name')->fetchAll(), null, 'id');
}

function ks_categories(): array {
    static $all;
    return $all ??= array_column(db()->query('SELECT * FROM ks_categories ORDER BY sort, name')->fetchAll(), null, 'id');
}

// Bestand eines Kontos am Ende des Tages $until (ohne Angabe: heute und alles Spätere)
function ks_balance(array $account, ?string $until = null): int {
    $q = db()->prepare('SELECT COALESCE(SUM(amount), 0) FROM ks_bookings WHERE account_id = ?' . ($until ? ' AND date <= ?' : ''));
    $q->execute($until ? [$account['id'], $until] : [$account['id']]);
    return (int) $account['start_balance'] + ($until && $until < $account['start_date'] ? 0 : (int) $q->fetchColumn());
}

function ks_years(): array {
    $years = array_map('intval', db()->query('SELECT DISTINCT YEAR(date) FROM ks_bookings UNION SELECT DISTINCT YEAR(start_date) FROM ks_accounts UNION SELECT DISTINCT year FROM ks_fees')->fetchAll(PDO::FETCH_COLUMN));
    $years[] = (int) date('Y');
    $years = array_unique($years);
    rsort($years);
    return $years;
}

function ks_closed(int $year): bool { return in_array($year, ks_settings()['ks_closed'], true); }

// ---------- Buchungen ----------

const KS_SELECT = "SELECT b.*, a.name AS account, a.kind AS account_kind, c.name AS category, CONCAT(p.first_name, ' ', p.last_name) AS person,
    (SELECT COUNT(*) FROM documents d WHERE d.booking_id = b.id) AS receipts,
    (SELECT a2.name FROM ks_bookings b2 JOIN ks_accounts a2 ON a2.id = b2.account_id WHERE b2.transfer_id = b.transfer_id AND b2.id <> b.id LIMIT 1) AS other_account
    FROM ks_bookings b JOIN ks_accounts a ON a.id = b.account_id LEFT JOIN ks_categories c ON c.id = b.category_id LEFT JOIN mb_people p ON p.id = b.person_id";

function ks_booking(int $id): ?array {
    $q = db()->prepare(KS_SELECT . ' WHERE b.id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

// $f: year, account, category, receipt ('ohne'), q (Suche)
function ks_bookings(array $f): array {
    $where = ['YEAR(b.date) = ?'];
    $args = [$f['year']];
    if (!empty($f['account'])) { $where[] = 'b.account_id = ?'; $args[] = $f['account']; }
    if (!empty($f['category'])) { $where[] = 'b.category_id = ?'; $args[] = $f['category']; }
    if (($f['receipt'] ?? '') === 'ohne') $where[] = 'b.transfer_id IS NULL AND NOT EXISTS (SELECT 1 FROM documents d WHERE d.booking_id = b.id)';
    if (($f['q'] ?? '') !== '') {
        $where[] = "(b.text LIKE ? OR b.counterparty LIKE ? OR CONCAT(p.first_name, ' ', p.last_name) LIKE ? OR CAST(b.nr AS CHAR) = ?)";
        array_push($args, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%", ltrim(preg_replace('/^\d{4}-/', '', $f['q']), '0'));
    }
    $q = db()->prepare(KS_SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY b.date DESC, b.nr DESC');
    $q->execute($args);
    return $q->fetchAll();
}

function ks_nr(array $b): string { return substr($b['date'], 0, 4) . '-' . str_pad((string) $b['nr'], 3, '0', STR_PAD_LEFT); }

function ks_booking_label(array $b): string {
    if ($b['transfer_id']) return 'Umbuchung ' . ($b['amount'] < 0 ? 'an ' : 'von ') . ($b['other_account'] ?? '?');
    return $b['counterparty'] !== '' ? $b['counterparty'] : ($b['text'] !== '' ? $b['text'] : ($b['category'] ?? 'Buchung'));
}

// Warum sich eine Buchung an diesem Tag auf diesem Konto nicht anlegen/ändern lässt, oder null
function ks_date_problem(array $account, string $date): ?string {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) return 'Bitte ein gültiges Datum eingeben.';
    if ($date < $account['start_date']) return "Das Konto {$account['name']} beginnt am " . mb_date($account['start_date']) . '; davor gibt es keine Buchungen.';
    if (ks_closed((int) substr($date, 0, 4))) return 'Das Jahr ' . substr($date, 0, 4) . ' ist abgeschlossen.';
    return null;
}

// Legt eine Buchung an (mit nächster Belegnummer des Jahres) und gibt die id zurück. Läuft in der Transaktion des Aufrufers, falls eine offen ist.
// $f: account_id, date, amount, category_id, text, counterparty, person_id, transfer_id, import_ref
function ks_book(array $f): int {
    $db = db();
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT COALESCE(MAX(nr), 0) + 1 FROM ks_bookings WHERE date BETWEEN ? AND ? FOR UPDATE');
        $year = substr($f['date'], 0, 4);
        $q->execute(["$year-01-01", "$year-12-31"]);
        $f['nr'] = (int) $q->fetchColumn();
        $f += ['created_by' => auth_user()['id'] ?? null];
        $db->prepare('INSERT INTO ks_bookings (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
        $id = (int) $db->lastInsertId();
        ks_link_fee($id);
        if ($own) $db->commit();
        return $id;
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        throw $e;
    }
}

// Ändert eine Buchung; wechselt das Jahr, bekommt sie die nächste Belegnummer des neuen Jahres
function ks_update(array $old, array $f): void {
    $db = db();
    if (substr($f['date'], 0, 4) !== substr($old['date'], 0, 4)) {
        $q = $db->prepare('SELECT COALESCE(MAX(nr), 0) + 1 FROM ks_bookings WHERE YEAR(date) = ?');
        $q->execute([(int) substr($f['date'], 0, 4)]);
        $f['nr'] = (int) $q->fetchColumn();
    }
    $db->prepare('UPDATE ks_bookings SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $old['id']]);
    // Beitrag war mit dieser Buchung bezahlt, passt aber nicht mehr (andere Person/Kategorie): wieder offen
    $db->prepare("UPDATE ks_fees fe JOIN ks_bookings b ON b.id = fe.booking_id SET fe.status = 'offen', fe.paid_on = NULL, fe.booking_id = NULL
        WHERE b.id = ? AND fe.run_id IS NULL AND (b.category_id <> ? OR b.category_id IS NULL OR b.person_id IS NULL OR b.person_id <> fe.person_id)")->execute([$old['id'], KS_FEE_CATEGORY]);
    ks_link_fee($old['id']);
}

function ks_delete(array $b): void {
    $db = db();
    $db->beginTransaction();
    $ids = $b['transfer_id'] ? array_map('intval', $db->query('SELECT id FROM ks_bookings WHERE transfer_id = ' . (int) $b['transfer_id'])->fetchAll(PDO::FETCH_COLUMN)) : [(int) $b['id']];
    $in = implode(',', $ids);
    $db->exec("UPDATE ks_fees SET status = 'offen', paid_on = NULL, booking_id = NULL, run_id = NULL WHERE booking_id IN ($in)");
    $db->exec("DELETE FROM ks_bookings WHERE id IN ($in)");
    $db->commit();
}

// Eine Einnahme „Mitgliedsbeiträge“ mit Person bezahlt deren offenen Beitrag mit genau diesem Betrag (zuerst den des Buchungsjahres)
function ks_link_fee(int $bookingId): void {
    $db = db();
    $b = $db->query('SELECT * FROM ks_bookings WHERE id = ' . $bookingId)->fetch();
    if (!$b || (int) $b['category_id'] !== KS_FEE_CATEGORY || !$b['person_id'] || $b['amount'] <= 0) return;
    if ($db->query('SELECT 1 FROM ks_fees WHERE booking_id = ' . $bookingId)->fetchColumn()) return;
    $q = $db->prepare("SELECT id FROM ks_fees WHERE person_id = ? AND status = 'offen' AND amount = ? ORDER BY year = ? DESC, year LIMIT 1");
    $q->execute([$b['person_id'], $b['amount'], (int) substr($b['date'], 0, 4)]);
    if ($fee = $q->fetchColumn()) $db->prepare("UPDATE ks_fees SET status = 'bezahlt', paid_on = ?, booking_id = ? WHERE id = ?")->execute([$b['date'], $bookingId, $fee]);
}

// Umbuchung (z. B. Bargeld zur Bank): zwei Zeilen, verbunden über transfer_id
function ks_transfer(array $from, array $to, string $date, int $amount, string $text): int {
    $db = db();
    $db->beginTransaction();
    $first = ks_book(['account_id' => $from['id'], 'date' => $date, 'amount' => -$amount, 'text' => $text]);
    $db->prepare('UPDATE ks_bookings SET transfer_id = ? WHERE id = ?')->execute([$first, $first]);
    ks_book(['account_id' => $to['id'], 'date' => $date, 'amount' => $amount, 'text' => $text, 'transfer_id' => $first]);
    $db->commit();
    return $first;
}

// ---------- Mitgliedsbeiträge ----------

function ks_member(int $person): array {
    $q = db()->prepare('SELECT * FROM ks_members WHERE person_id = ?');
    $q->execute([$person]);
    return $q->fetch() ?: ['person_id' => $person, 'method' => 'ueberweisung', 'holder' => '', 'iban' => '', 'bic' => '', 'mandate_ref' => '', 'mandate_date' => null,
        'first_used' => null, 'fee' => null, 'note' => '', 'new' => true];
}

// Jahresbeitrag einer Person: eigener Betrag oder der Satz ihrer Mitgliedsart
function ks_fee_amount(array $p): int {
    if (isset($p['fee']) && $p['fee'] !== null) return (int) $p['fee'];
    return (int) (ks_settings()['ks_fee_' . $p['club_kind']] ?? 0);
}

// Mandatsreferenz-Vorschlag, eindeutig je Person
function ks_mandate_ref(int $person): string { return 'FFM-M' . str_pad((string) $person, 5, '0', STR_PAD_LEFT); }

// Beitragslauf: für alle, die im Jahr Mitglied sind (eingetreten bis Jahresende, nicht ausgetreten) und noch keinen Beitrag
// für das Jahr haben, einen offenen Beitrag anlegen. Beitrag 0 (z. B. Ehrenmitglied) = keiner. Gibt [Anzahl, Summe] zurück.
function ks_fee_run(int $year, bool $dry = false): array {
    $q = db()->prepare("SELECT p.id, p.club_kind, m.fee FROM mb_people p LEFT JOIN ks_members m ON m.person_id = p.id
        WHERE p.club_kind <> '' AND (p.club_since IS NULL OR p.club_since <= ?) AND (p.club_until IS NULL OR p.club_until >= ?)
        AND NOT EXISTS (SELECT 1 FROM ks_fees f WHERE f.person_id = p.id AND f.year = ?)");
    $q->execute(["$year-12-31", "$year-01-01", $year]);
    $ins = db()->prepare('INSERT INTO ks_fees (person_id, year, amount) VALUES (?, ?, ?)');
    $n = 0; $sum = 0;
    foreach ($q->fetchAll() as $p) {
        $amount = ks_fee_amount($p);
        if ($amount <= 0) continue;
        if (!$dry) $ins->execute([$p['id'], $year, $amount]);
        $n++; $sum += $amount;
    }
    return [$n, $sum];
}

function ks_fee(int $id): ?array {
    $q = db()->prepare("SELECT f.*, p.first_name, p.last_name, p.club_kind FROM ks_fees f JOIN mb_people p ON p.id = f.person_id WHERE f.id = ?");
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

// Beitrag bar oder per Überweisung bezahlt: Buchung „Mitgliedsbeiträge“ anlegen, die den Beitrag bezahlt
function ks_fee_pay(array $fee, array $account, string $date): int {
    return ks_book(['account_id' => $account['id'], 'date' => $date, 'amount' => (int) $fee['amount'], 'category_id' => KS_FEE_CATEGORY,
        'text' => "Mitgliedsbeitrag {$fee['year']}", 'counterparty' => mb_name($fee), 'person_id' => $fee['person_id']]);
}

// Rücklastschrift: Beitrag wieder offen, Gegenbuchung auf dem Konto der Lastschrift (Bankgebühren bucht man selbst dazu)
function ks_fee_return(array $fee, string $date): void {
    $db = db();
    $account = $db->query('SELECT b.account_id FROM ks_bookings b WHERE b.id = ' . (int) $fee['booking_id'])->fetchColumn();
    $db->beginTransaction();
    if ($account) ks_book(['account_id' => (int) $account, 'date' => $date, 'amount' => -(int) $fee['amount'], 'category_id' => KS_FEE_CATEGORY,
        'text' => "Rücklastschrift Mitgliedsbeitrag {$fee['year']}", 'counterparty' => mb_name($fee), 'person_id' => $fee['person_id']]);
    $db->prepare("UPDATE ks_fees SET status = 'offen', paid_on = NULL, booking_id = NULL, run_id = NULL, note = TRIM(CONCAT(note, ' Rücklastschrift ', ?)) WHERE id = ?")
        ->execute([mb_date($date), $fee['id']]);
    $db->commit();
}

// ---------- SEPA-Lastschrift ----------

// Offene Beiträge des Jahres mit Lastschrift: ['ok' => [...], 'skip' => [[Zeile, Grund], ...]]
function ks_sepa_candidates(int $year): array {
    $q = db()->prepare("SELECT f.*, p.first_name, p.last_name, m.method, m.holder, m.iban, m.bic, m.mandate_ref, m.mandate_date, m.first_used
        FROM ks_fees f JOIN mb_people p ON p.id = f.person_id LEFT JOIN ks_members m ON m.person_id = f.person_id
        WHERE f.year = ? AND f.status = 'offen' AND m.method = 'lastschrift' ORDER BY p.last_name, p.first_name");
    $q->execute([$year]);
    $out = ['ok' => [], 'skip' => []];
    foreach ($q->fetchAll() as $r) {
        $why = !ks_iban_ok($r['iban']) ? 'IBAN fehlt oder ist falsch' : ($r['mandate_ref'] === '' || !$r['mandate_date'] ? 'Mandat (Referenz und Datum) fehlt' : null);
        if ($why) $out['skip'][] = [$r, $why]; else $out['ok'][] = $r;
    }
    return $out;
}

// Was für eine Lastschrift in den Einstellungen fehlt, oder []
function ks_sepa_missing(): array {
    $s = ks_settings();
    $acc = ks_accounts()[$s['ks_creditor_account']] ?? null;
    $out = [];
    if (!ks_creditor_id_ok($s['ks_creditor_id'])) $out[] = 'Gläubiger-Identifikationsnummer';
    if (!$acc || !ks_iban_ok($acc['iban'])) $out[] = 'Konto mit gültiger IBAN für den Einzug';
    if (trim($s['ks_creditor_name']) === '') $out[] = 'Name des Zahlungsempfängers';
    return $out;
}

// Die Datei für die Bank: pain.008.001.08 (SEPA-Basislastschrift CORE), je Sequenz (Erst-/Folgelastschrift) ein Block
function ks_sepa_xml(array $rows, string $collect, string $msgId, int $year): string {
    $s = ks_settings();
    $acc = ks_accounts()[$s['ks_creditor_account']];
    $x = new XMLWriter();
    $x->openMemory();
    $x->setIndent(true);
    $x->startDocument('1.0', 'UTF-8');
    $x->startElement('Document');
    $x->writeAttribute('xmlns', 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.08');
    $x->startElement('CstmrDrctDbtInitn');
    $sum = fn(array $r) => number_format(array_sum(array_column($r, 'amount')) / 100, 2, '.', '');
    $x->startElement('GrpHdr');
    $x->writeElement('MsgId', $msgId);
    $x->writeElement('CreDtTm', date('Y-m-d\TH:i:s'));
    $x->writeElement('NbOfTxs', (string) count($rows));
    $x->writeElement('CtrlSum', $sum($rows));
    $x->startElement('InitgPty'); $x->writeElement('Nm', ks_sepa_text($s['ks_creditor_name'], 70)); $x->endElement();
    $x->endElement();
    $groups = [];
    foreach ($rows as $r) $groups[$r['first_used'] ? 'RCUR' : 'FRST'][] = $r;
    $agent = function (string $bic) use ($x) {
        $x->startElement('FinInstnId');
        if (ks_bic_ok($bic)) $x->writeElement('BICFI', strtoupper($bic));
        else { $x->startElement('Othr'); $x->writeElement('Id', 'NOTPROVIDED'); $x->endElement(); }
        $x->endElement();
    };
    foreach ($groups as $seq => $list) {
        $x->startElement('PmtInf');
        $x->writeElement('PmtInfId', "$msgId-$seq");
        $x->writeElement('PmtMtd', 'DD');
        $x->writeElement('BtchBookg', 'true');
        $x->writeElement('NbOfTxs', (string) count($list));
        $x->writeElement('CtrlSum', $sum($list));
        $x->startElement('PmtTpInf');
        $x->startElement('SvcLvl'); $x->writeElement('Cd', 'SEPA'); $x->endElement();
        $x->startElement('LclInstrm'); $x->writeElement('Cd', 'CORE'); $x->endElement();
        $x->writeElement('SeqTp', $seq);
        $x->endElement();
        $x->writeElement('ReqdColltnDt', $collect);
        $x->startElement('Cdtr'); $x->writeElement('Nm', ks_sepa_text($s['ks_creditor_name'], 70)); $x->endElement();
        $x->startElement('CdtrAcct'); $x->startElement('Id'); $x->writeElement('IBAN', ks_iban_norm($acc['iban'])); $x->endElement(); $x->endElement();
        $x->startElement('CdtrAgt'); $agent($acc['bic']); $x->endElement();
        $x->writeElement('ChrgBr', 'SLEV');
        $x->startElement('CdtrSchmeId'); $x->startElement('Id'); $x->startElement('PrvtId'); $x->startElement('Othr');
        $x->writeElement('Id', ks_iban_norm($s['ks_creditor_id']));
        $x->startElement('SchmeNm'); $x->writeElement('Prtry', 'SEPA'); $x->endElement();
        $x->endElement(); $x->endElement(); $x->endElement(); $x->endElement();
        foreach ($list as $r) {
            $x->startElement('DrctDbtTxInf');
            $x->startElement('PmtId'); $x->writeElement('EndToEndId', ks_sepa_text("FFM-{$year}-{$r['id']}", 35)); $x->endElement();
            $x->startElement('InstdAmt'); $x->writeAttribute('Ccy', 'EUR'); $x->text(number_format($r['amount'] / 100, 2, '.', '')); $x->endElement();
            $x->startElement('DrctDbtTx'); $x->startElement('MndtRltdInf');
            $x->writeElement('MndtId', ks_sepa_text($r['mandate_ref'], 35));
            $x->writeElement('DtOfSgntr', $r['mandate_date']);
            $x->endElement(); $x->endElement();
            $x->startElement('DbtrAgt'); $agent($r['bic']); $x->endElement();
            $x->startElement('Dbtr'); $x->writeElement('Nm', ks_sepa_text($r['holder'] !== '' ? $r['holder'] : mb_name($r), 70)); $x->endElement();
            $x->startElement('DbtrAcct'); $x->startElement('Id'); $x->writeElement('IBAN', ks_iban_norm($r['iban'])); $x->endElement(); $x->endElement();
            $x->startElement('RmtInf'); $x->writeElement('Ustrd', ks_sepa_text(str_replace('{jahr}', (string) $year, $s['ks_fee_text']), 140)); $x->endElement();
            $x->endElement();
        }
        $x->endElement();
    }
    $x->endElement();
    $x->endElement();
    $x->endDocument();
    return $x->outputMemory();
}

// Lauf anlegen: Datei speichern, Beiträge als bezahlt (Lastschrift) markieren, eine Sammelbuchung auf dem Einzugskonto
function ks_sepa_run(int $year, string $collect, array $rows): int {
    $db = db();
    $s = ks_settings();
    $msgId = 'FFM-' . date('YmdHis') . '-' . bin2hex(random_bytes(2));
    $xml = ks_sepa_xml($rows, $collect, $msgId, $year);
    $total = array_sum(array_column($rows, 'amount'));
    $db->beginTransaction();
    $booking = ks_book(['account_id' => $s['ks_creditor_account'], 'date' => $collect, 'amount' => $total, 'category_id' => KS_FEE_CATEGORY,
        'text' => "SEPA-Lastschrift Mitgliedsbeiträge $year (" . count($rows) . ')', 'counterparty' => 'Sammellastschrift']);
    $db->prepare('INSERT INTO ks_sepa_runs (msg_id, year, collect_date, count, total, xml, booking_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$msgId, $year, $collect, count($rows), $total, $xml, $booking, auth_user()['id'] ?? null]);
    $run = (int) $db->lastInsertId();
    $fee = $db->prepare("UPDATE ks_fees SET status = 'bezahlt', paid_on = ?, booking_id = ?, run_id = ? WHERE id = ? AND status = 'offen'");
    $first = $db->prepare('UPDATE ks_members SET first_used = ? WHERE person_id = ? AND first_used IS NULL');
    foreach ($rows as $r) { $fee->execute([$collect, $booking, $run, $r['id']]); $first->execute([$collect, $r['person_id']]); }
    $db->commit();
    return $run;
}

// Frühester Einzugstermin: nächster Bankarbeitstag (TARGET2: ohne Wochenende, Neujahr, Karfreitag, Ostermontag, 1. Mai, 25./26.12.) nach morgen
function ks_collect_min(): string {
    $d = strtotime('tomorrow');
    do {
        $d = strtotime('+1 day', $d);
        $y = (int) date('Y', $d);
        $easter = ks_easter($y);
        $closed = [date('Y-m-d', mktime(0, 0, 0, 1, 1, $y)), date('Y-m-d', $easter - 2 * 86400), date('Y-m-d', $easter + 86400),
            "$y-05-01", "$y-12-25", "$y-12-26"];
    } while (date('N', $d) >= 6 || in_array(date('Y-m-d', $d), $closed, true));
    return date('Y-m-d', $d);
}
function ks_easter(int $y): int {
    $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100; $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $month = intdiv($h + $l - 7 * $m + 114, 31); $day = (($h + $l - 7 * $m + 114) % 31) + 1;
    return mktime(12, 0, 0, $month, $day, $y);
}

// ---------- Kontoauszug (CSV aus dem Online-Banking) ----------

// Spalten der gängigen Banken (Sparkasse CSV-CAMT, Volks- und Raiffeisenbanken, DKB, ING, Postbank …), kleingeschrieben ohne Sonderzeichen
const KS_CSV_COLUMNS = [
    'date' => ['buchungstag', 'buchungsdatum', 'datum', 'buchung', 'valutadatum', 'valuta', 'wertstellung'],
    'amount' => ['betrag', 'betrageur', 'umsatz', 'umsatzineur', 'betragineur', 'betragc', 'amount'],
    'debit' => ['soll', 'ausgang', 'belastung'],
    'credit' => ['haben', 'eingang', 'gutschrift'],
    'sign' => ['sollhaben', 'sh'],
    'counterparty' => ['beguenstigterzahlungspflichtiger', 'namezahlungsbeteiligter', 'zahlungsempfaengerin', 'zahlungsempfaenger', 'auftraggeberbeguenstigter',
        'auftraggeberempfaenger', 'empfaengerauftraggeber', 'zahlungspflichtigerin', 'beguenstigter', 'auftraggeber', 'empfaenger', 'name', 'gegenkonto'],
    'iban' => ['kontonummeriban', 'ibanzahlungsbeteiligter', 'iban', 'ibanauftraggeber', 'kontonummer'],
    'text' => ['verwendungszweck', 'vwz'],
    'kind' => ['buchungstext', 'umsatzart', 'vorgang', 'buchungsart'],
];

function ks_csv_key(?string $s): string {
    $s = mb_strtolower(trim((string) $s));
    return preg_replace('/[^a-z0-9]/', '', strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', '*' => '']));
}

// Liest die Datei, sucht die Kopfzeile (manche Banken schreiben Kontodaten davor) und gibt die Umsätze einheitlich zurück:
// [['date', 'amount', 'counterparty', 'iban', 'text'], ...] oder einen Fehlertext
function ks_csv_parse(string $path): array|string {
    $text = (string) file_get_contents($path);
    if (str_starts_with($text, "\xEF\xBB\xBF")) $text = substr($text, 3);
    elseif (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    $text = str_replace("\r\n", "\n", $text);
    $lines = explode("\n", $text);
    foreach ($lines as $i => $line) {
        $sep = substr_count($line, ';') >= max(1, substr_count($line, ',')) ? ';' : (substr_count($line, "\t") > 1 ? "\t" : ',');
        $head = str_getcsv($line, $sep, '"', '');
        $map = [];
        foreach (KS_CSV_COLUMNS as $field => $names) {
            foreach ($names as $name) {
                foreach ($head as $col => $h) if (!isset($map[$field]) && !in_array($col, $map, true) && ks_csv_key($h) === $name) $map[$field] = $col;
            }
        }
        // Zweiter Durchgang: Spalte beginnt mit einem bekannten Namen („Betrag (EUR)“, „Verwendungszweck 1“)
        foreach (KS_CSV_COLUMNS as $field => $names) {
            if (isset($map[$field])) continue;
            foreach ($names as $name) foreach ($head as $col => $h) if (!isset($map[$field]) && !in_array($col, $map, true) && strlen($name) > 3 && str_starts_with(ks_csv_key($h), $name)) $map[$field] = $col;
        }
        if (isset($map['date']) && (isset($map['amount']) || isset($map['debit'], $map['credit']))) break;
        $map = null;
        if ($i > 30) break;
    }
    if (empty($map)) return 'In der Datei steht keine Kopfzeile mit Buchungstag und Betrag. Bitte den Export „CSV“ (bei der Sparkasse „CSV-CAMT“) aus dem Online-Banking nehmen.';
    $textCols = array_keys(array_filter($head, fn($h) => str_starts_with(ks_csv_key($h), 'verwendungszweck')));
    $rows = [];
    $f = fopen('php://memory', 'r+');
    fwrite($f, implode("\n", array_slice($lines, $i + 1)));
    rewind($f);
    $nr = $i + 1;
    while (($l = fgetcsv($f, null, $sep, '"', '')) !== false) {
        $nr++;
        if (count(array_filter($l, fn($c) => trim((string) $c) !== '')) < 2) continue;
        $date = ks_csv_date((string) ($l[$map['date']] ?? ''));
        if (isset($map['amount'])) {
            $amount = ks_parse_amount((string) ($l[$map['amount']] ?? ''));
            if ($amount !== null && isset($map['sign']) && strtoupper(trim((string) ($l[$map['sign']] ?? ''))) === 'S') $amount = -abs($amount);
        } else {
            $debit = ks_parse_amount((string) ($l[$map['debit']] ?? '')) ?? 0;
            $credit = ks_parse_amount((string) ($l[$map['credit']] ?? '')) ?? 0;
            $amount = abs($credit) - abs($debit);
        }
        if (!$date || $amount === null) continue; // Summen- oder Fußzeilen
        $purpose = $textCols ? implode(' ', array_map(fn($c) => trim((string) ($l[$c] ?? '')), $textCols)) : '';
        if ($purpose === '' && isset($map['text'])) $purpose = (string) ($l[$map['text']] ?? '');
        $kind = isset($map['kind']) ? trim((string) ($l[$map['kind']] ?? '')) : '';
        $rows[] = [
            'line' => $nr, 'date' => $date, 'amount' => $amount,
            'counterparty' => mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($l[$map['counterparty'] ?? -1] ?? ''))), 0, 160),
            'iban' => ks_iban_norm((string) ($l[$map['iban'] ?? -1] ?? '')),
            'text' => mb_substr(trim(preg_replace('/\s+/', ' ', $purpose !== '' ? $purpose : $kind)), 0, 255),
        ];
        if (count($rows) > KS_IMPORT_MAX) return 'Mehr als ' . KS_IMPORT_MAX . ' Umsätze: bitte einen kürzeren Zeitraum exportieren.';
    }
    fclose($f);
    return $rows ?: 'In der Datei stehen keine Umsätze.';
}

function ks_csv_date(string $s): ?string {
    $s = trim($s);
    if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2}|\d{4})$/', $s, $m)) {
        $y = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
        return checkdate((int) $m[2], (int) $m[1], $y) ? sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]) : null;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]-$m[2]-$m[3]" : null;
    return null;
}

// Vorschläge und Dubletten für eingelesene Umsätze eines Kontos. Je Zeile: ref (Fingerabdruck), state (neu|vorhanden|aehnlich|gesperrt),
// person_id, category_id (aus IBAN/Name der Mitglieder, offenen Beiträgen und früheren Buchungen derselben Gegenseite)
function ks_csv_prepare(array $account, array $rows): array {
    $db = db();
    $seen = [];
    $byIban = $db->query("SELECT iban, person_id FROM ks_members WHERE iban <> ''")->fetchAll(PDO::FETCH_KEY_PAIR);
    $people = $db->query("SELECT p.id, p.first_name, p.last_name FROM mb_people p WHERE " . KS_MEMBER_SQL)->fetchAll();
    $exists = $db->prepare('SELECT 1 FROM ks_bookings WHERE account_id = ? AND import_ref = ?');
    $similar = $db->prepare('SELECT 1 FROM ks_bookings WHERE account_id = ? AND date = ? AND amount = ? AND import_ref IS NULL');
    $learned = $db->prepare("SELECT category_id, person_id FROM ks_bookings WHERE counterparty = ? AND counterparty <> '' AND category_id IS NOT NULL ORDER BY date DESC LIMIT 1");
    $openFee = $db->prepare("SELECT 1 FROM ks_fees WHERE person_id = ? AND status = 'offen' AND amount = ?");
    foreach ($rows as &$r) {
        $key = implode('|', [$r['date'], $r['amount'], $r['counterparty'], $r['iban'], $r['text']]);
        $seen[$key] = ($seen[$key] ?? 0) + 1;
        $r['ref'] = sha1($account['id'] . '|' . $key . '|' . $seen[$key]);
        $exists->execute([$account['id'], $r['ref']]);
        $similar->execute([$account['id'], $r['date'], $r['amount']]);
        $r['state'] = $exists->fetchColumn() ? 'vorhanden' : (ks_date_problem($account, $r['date']) ? 'gesperrt' : ($similar->fetchColumn() ? 'aehnlich' : 'neu'));
        $r['problem'] = $r['state'] === 'gesperrt' ? ks_date_problem($account, $r['date']) : null;
        $r['person_id'] = $byIban[$r['iban']] ?? null;
        if (!$r['person_id'] && $r['counterparty'] !== '') {
            $hits = array_filter($people, fn($p) => mb_stripos($r['counterparty'], $p['last_name']) !== false && mb_stripos($r['counterparty'], $p['first_name']) !== false);
            if (count($hits) === 1) $r['person_id'] = (int) current($hits)['id'];
        }
        $r['category_id'] = null;
        if ($r['person_id'] && $r['amount'] > 0) {
            $openFee->execute([$r['person_id'], $r['amount']]);
            if ($openFee->fetchColumn()) $r['category_id'] = KS_FEE_CATEGORY;
        }
        if (!$r['category_id'] && $rule = ks_rule_match($r)) { $r['category_id'] = (int) $rule['category_id']; $r['person_id'] ??= $rule['person_id'] ? (int) $rule['person_id'] : null; $r['rule'] = $rule['pattern']; } // eigene Regeln vor den gelernten
        if (!$r['category_id']) {
            $learned->execute([$r['counterparty']]);
            if ($l = $learned->fetch()) { $r['category_id'] = (int) $l['category_id']; $r['person_id'] ??= $l['person_id'] ? (int) $l['person_id'] : null; }
        }
    }
    return $rows;
}

// ---------- Jahresabschluss ----------

// ['accounts' => [[Konto, Anfang, Einnahmen, Ausgaben, Ende], ...], 'categories' => [Bereich => [[Name, Einnahmen, Ausgaben], ...]], Summen]
function ks_summary(int $year): array {
    $db = db();
    $from = "$year-01-01"; $to = "$year-12-31";
    $out = ['accounts' => [], 'spheres' => [], 'in' => 0, 'out' => 0, 'start' => 0, 'end' => 0, 'transfers' => 0, 'count' => 0];
    foreach (ks_accounts(true) as $a) {
        if ($a['start_date'] > $to) continue;
        $start = ks_balance($a, date('Y-m-d', strtotime("$from -1 day")));
        $q = $db->prepare('SELECT COALESCE(SUM(CASE WHEN amount > 0 THEN amount END), 0), COALESCE(SUM(CASE WHEN amount < 0 THEN amount END), 0) FROM ks_bookings WHERE account_id = ? AND date BETWEEN ? AND ?');
        $q->execute([$a['id'], $from, $to]);
        [$in, $outA] = array_map('intval', $q->fetch(PDO::FETCH_NUM));
        if ($a['archived'] && !$in && !$outA && !$start) continue;
        $out['accounts'][] = ['name' => $a['name'], 'kind' => $a['kind'], 'start' => $start, 'in' => $in, 'out' => $outA, 'end' => $start + $in + $outA];
        $out['start'] += $start; $out['end'] += $start + $in + $outA;
    }
    $q = $db->prepare('SELECT c.id, c.name, c.sphere, COALESCE(SUM(CASE WHEN b.amount > 0 THEN b.amount END), 0) AS income, COALESCE(SUM(CASE WHEN b.amount < 0 THEN b.amount END), 0) AS expense, COUNT(*) AS n
        FROM ks_bookings b LEFT JOIN ks_categories c ON c.id = b.category_id WHERE b.date BETWEEN ? AND ? AND b.transfer_id IS NULL GROUP BY c.id, c.name, c.sphere ORDER BY c.sort, c.name');
    $q->execute([$from, $to]);
    foreach ($q->fetchAll() as $r) {
        $sphere = $r['sphere'] ?? 'ohne';
        $out['spheres'][$sphere][] = ['name' => $r['name'] ?? 'Ohne Kategorie', 'in' => (int) $r['income'], 'out' => (int) $r['expense']];
        $out['in'] += (int) $r['income']; $out['out'] += (int) $r['expense']; $out['count'] += (int) $r['n'];
    }
    return $out;
}

// ---------- Eingereichte Rechnungen (kasse/einreichen.php für alle, kasse/eingereicht.php für den Kassier) ----------
// Ein Mitglied reicht eine Rechnung ein (Foto/Datei, Betrag, Datum, wofür); der Kassier bucht sie (der Beleg hängt dann an der Buchung)
// oder lehnt sie mit Begründung ab. Die Datei liegt bei den Dokumenten (dc_store); die Tabelle legt die App selbst an.
const KS_RECEIPT_STATUS = ['eingereicht' => 'Eingereicht', 'gebucht' => 'Gebucht', 'abgelehnt' => 'Abgelehnt'];

function ks_receipts_table(): void {
    static $done = false;
    if ($done) return;
    db()->exec("CREATE TABLE IF NOT EXISTS ks_receipts (
        id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id     INT UNSIGNED NOT NULL,
        date        DATE NOT NULL,
        amount      BIGINT NOT NULL,
        text        VARCHAR(255) NOT NULL DEFAULT '',
        refund      TINYINT(1) NOT NULL DEFAULT 1,
        file_name   VARCHAR(200) NOT NULL,
        disk_name   CHAR(32) NOT NULL,
        size        INT UNSIGNED NOT NULL DEFAULT 0,
        status      ENUM('eingereicht', 'gebucht', 'abgelehnt') NOT NULL DEFAULT 'eingereicht',
        booking_id  INT UNSIGNED NULL,
        note        VARCHAR(500) NOT NULL DEFAULT '',
        created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        handled_by  INT UNSIGNED NULL,
        handled_at  DATETIME NULL,
        KEY ks_receipts_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

function ks_receipt(int $id): ?array {
    ks_receipts_table();
    $q = db()->prepare('SELECT r.*, u.name AS user_name, u.email FROM ks_receipts r LEFT JOIN users u ON u.id = r.user_id WHERE r.id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function ks_receipts_open(): int {
    ks_receipts_table();
    return (int) db()->query("SELECT COUNT(*) FROM ks_receipts WHERE status = 'eingereicht'")->fetchColumn();
}

// E-Mail an alle, die die Kasse führen (Schreibrecht „Kasse“)
function ks_mail_treasurers(string $subject, string $body): void {
    $to = db()->query("SELECT u.email FROM users u JOIN roles r ON r.id = u.role_id WHERE FIND_IN_SET('kasse', r.permissions)")->fetchAll(PDO::FETCH_COLUMN);
    if ($to) send_mail($to, $subject, $body);
}

// ---------- Regeln für Kontoauszüge (kasse/regeln.php) ----------
// „Enthält die Gegenseite/der Text …, dann Kategorie … (und Mitglied …)“. Greifen beim Einlesen (ks_csv_prepare) nach den erkannten
// Beiträgen und vor den gelernten Vorschlägen; die erste passende (nach Reihenfolge) zählt. Die Tabelle legt die App selbst an.
const KS_RULE_FIELDS = ['beides' => 'Gegenseite oder Text', 'gegenseite' => 'Gegenseite', 'text' => 'Verwendungszweck'];

function ks_rules(): array {
    static $rules = null;
    if ($rules !== null) return $rules;
    db()->exec("CREATE TABLE IF NOT EXISTS ks_rules (
        id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        field       ENUM('beides', 'gegenseite', 'text') NOT NULL DEFAULT 'beides',
        pattern     VARCHAR(120) NOT NULL,
        direction   ENUM('', 'in', 'out') NOT NULL DEFAULT '',
        category_id INT UNSIGNED NOT NULL,
        person_id   INT UNSIGNED NULL,
        sort        SMALLINT NOT NULL DEFAULT 0,
        created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    return $rules = db()->query('SELECT * FROM ks_rules ORDER BY sort, id')->fetchAll();
}

// Die erste Regel, die auf einen Umsatz passt (counterparty, text, amount in Cent), oder null
function ks_rule_match(array $row): ?array {
    foreach (ks_rules() as $r) {
        if ($r['direction'] === 'in' && $row['amount'] <= 0 || $r['direction'] === 'out' && $row['amount'] >= 0) continue;
        $hay = match ($r['field']) { 'gegenseite' => $row['counterparty'], 'text' => $row['text'], default => $row['counterparty'] . ' ' . $row['text'] };
        if ($r['pattern'] !== '' && mb_stripos((string) $hay, $r['pattern']) !== false) return $r;
    }
    return null;
}

// ---------- Kassenprüfung (kasse/pruefung.php) ----------
// Prüfer ist, wer die Kasse nur lesen darf (Rolle „Kassenprüfer“), oder der Admin – nie der Kassier selbst.
// ks_audit_checks: abgehakte Stichproben (je Buchung), ks_audits: je Jahr und Prüfer festgestellte Bestände, Bemerkung, Abschluss.
function ks_auditor(): bool { return (auth_can('kasse') && !auth_can_write('kasse')) || auth_can_write('benutzer'); }

function ks_audit_tables(): void {
    static $done = false;
    if ($done) return;
    db()->exec("CREATE TABLE IF NOT EXISTS ks_audit_checks (
        booking_id INT UNSIGNED PRIMARY KEY,
        user_id    INT UNSIGNED NOT NULL,
        note       VARCHAR(255) NOT NULL DEFAULT '',
        checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS ks_audits (
        year     SMALLINT UNSIGNED NOT NULL,
        user_id  INT UNSIGNED NOT NULL,
        balances TEXT NOT NULL,
        result   TEXT NOT NULL,
        done_at  DATETIME NULL,
        PRIMARY KEY (year, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}
