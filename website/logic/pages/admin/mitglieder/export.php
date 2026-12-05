<?php
// Die Liste aus der Kartei (gleicher Filter, gleiche Suche) als CSV für Excel, nur mit den Feldern, die der Angemeldete sehen darf
require __DIR__ . '/../../../mitglieder.php';
mb_page('../../login.php');
$filters = mb_filters();
$filter = isset($filters[$_GET['f'] ?? '']) ? $_GET['f'] : 'alle';
$q = trim((string) ($_GET['q'] ?? ''));
$sql = 'SELECT p.* FROM mb_people p WHERE ' . mb_scope() . ' AND ' . ($q !== '' ? '1' : mb_filter_sql($filter));
$args = [];
if ($q !== '') {
    $sql .= " AND CONCAT_WS(' ', p.first_name, p.last_name, p.city, p.street, p.email, p.phone, p.mobile) LIKE ?";
    $args[] = '%' . addcslashes($q, '%_\\') . '%';
}
$stmt = db()->prepare($sql . ' ORDER BY p.last_name, p.first_name');
$stmt->execute($args);
$cols = ['Nachname' => 'last_name', 'Vorname' => 'first_name', 'Geburtsdatum' => 'birth_date', 'Straße' => 'street', 'PLZ' => 'zip', 'Ort' => 'city',
    'Telefon' => 'phone', 'Mobil' => 'mobile', 'E-Mail' => 'email'];
if (mb_club()) $cols += ['Mitgliedschaft' => 'club_kind', 'Eintritt Verein' => 'club_since', 'Austritt Verein' => 'club_until'];
if (mb_service() || mb_youth()) $cols += ['Abteilung' => 'division', 'Im Dienst seit' => 'service_since', 'Ausgeschieden' => 'service_until'];
if (mb_service()) { $cols += ['Dienstgrad' => 'rank', 'Führerschein' => 'licence']; $ranks = mb_ranks(); }
fw_audit('export-csv', fw_audit_page());
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="mitglieder-' . $filter . '-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // damit Excel die Umlaute richtig liest
fputcsv($out, array_keys($cols), ';', '"', '');
foreach ($stmt as $p) {
    fputcsv($out, array_map(fn($c) => fw_csv_cell(match (true) {
        $c === 'rank' => $ranks[$p['id']] ?? '',
        $c === 'club_kind' => MB_CLUB[$p[$c]] ?? '',
        $c === 'division' => MB_DIVISIONS[$p[$c]] ?? '',
        str_ends_with($c, '_date') || str_ends_with($c, '_since') || str_ends_with($c, '_until') => $p[$c] ? mb_date($p[$c]) : '',
        default => $p[$c],
    }), $cols), ';', '"', '');
}
