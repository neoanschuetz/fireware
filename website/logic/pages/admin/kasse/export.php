<?php
// CSV für Excel (Semikolon, deutsche Zahlen): ?jahr=… das Kassenbuch des Jahres, ?beitraege=…[&status=offen] die Beiträge
// eines Jahres mit Kontaktdaten (z. B. zum Erinnern). Kassenbuch: Lesen genügt; Beiträge mit Kontaktdaten nur mit Schreibrecht.
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
$db = db();
$num = fn(int $c) => number_format($c / 100, 2, ',', '');
$send = function (string $file, array $head, array $rows) {
    fw_audit('export-csv', fw_audit_page() . (isset($_GET['beitraege']) ? ' beitraege' : ''));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $head, ';', '"', '');
    foreach ($rows as $r) fputcsv($out, array_map('fw_csv_cell', $r), ';', '"', '');
    exit;
};

if (isset($_GET['beitraege'])) {
    ks_need_write();
    $year = (int) $_GET['beitraege'];
    $status = isset(KS_FEE_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : null;
    $q = $db->prepare('SELECT f.*, p.first_name, p.last_name, p.street, p.zip, p.city, p.email, p.phone, p.mobile, p.club_kind, m.method FROM ks_fees f
        JOIN mb_people p ON p.id = f.person_id LEFT JOIN ks_members m ON m.person_id = f.person_id WHERE f.year = ?' . ($status ? ' AND f.status = ?' : '') . ' ORDER BY p.last_name, p.first_name');
    $q->execute($status ? [$year, $status] : [$year]);
    $send("Beitraege-$year" . ($status ? "-$status" : '') . '.csv', ['Nachname', 'Vorname', 'Mitgliedsart', 'Jahr', 'Betrag', 'Stand', 'Bezahlt am', 'Zahlweise', 'Straße', 'PLZ', 'Ort', 'E-Mail', 'Telefon', 'Mobil', 'Notiz'],
        array_map(fn($f) => [$f['last_name'], $f['first_name'], MB_CLUB[$f['club_kind']] ?? '', $f['year'], $num((int) $f['amount']), KS_FEE_STATUS[$f['status']],
            $f['paid_on'] ? date('d.m.Y', strtotime($f['paid_on'])) : '', KS_METHODS[$f['method'] ?? 'ueberweisung'], $f['street'], $f['zip'], $f['city'], $f['email'], $f['phone'], $f['mobile'], $f['note']], $q->fetchAll()));
}

$year = (int) ($_GET['jahr'] ?? date('Y'));
$q = $db->prepare("SELECT b.*, a.name AS account, c.name AS category, c.sphere, CONCAT(p.first_name, ' ', p.last_name) AS person,
    (SELECT GROUP_CONCAT(d.number SEPARATOR ', ') FROM documents d WHERE d.booking_id = b.id) AS receipts
    FROM ks_bookings b JOIN ks_accounts a ON a.id = b.account_id LEFT JOIN ks_categories c ON c.id = b.category_id LEFT JOIN mb_people p ON p.id = b.person_id
    WHERE YEAR(b.date) = ? ORDER BY b.date, b.nr");
$q->execute([$year]);
$send("Kassenbuch-$year.csv", ['Beleg-Nr.', 'Datum', 'Konto', 'Einnahme', 'Ausgabe', 'Kategorie', 'Bereich', 'Gegenseite', 'Text', 'Mitglied', 'Belege (Dokument-Nr.)'],
    array_map(fn($b) => [ks_nr($b), date('d.m.Y', strtotime($b['date'])), $b['account'], $b['amount'] > 0 ? $num((int) $b['amount']) : '', $b['amount'] < 0 ? $num(-(int) $b['amount']) : '',
        $b['transfer_id'] ? 'Umbuchung' : ($b['category'] ?? ''), $b['sphere'] ? KS_SPHERES[$b['sphere']] : '', $b['counterparty'], $b['text'], $b['person'] ?? '', $b['receipts'] ?? ''], $q->fetchAll()));
