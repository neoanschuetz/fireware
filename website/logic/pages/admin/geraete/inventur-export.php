<?php
// Export einer Inventur (?id=…): ?format=pdf Inventurprotokoll zum Ablegen und Unterschreiben (Fehlt, unerwartet gefunden, vorhanden),
// ?format=csv dieselbe Liste für Excel. Bei einer laufenden Inventur als Zwischenstand gekennzeichnet. Recht „Inventur“ (geraete).
require __DIR__ . '/../../../geraete.php';
require __DIR__ . '/../../../pdf.php';
$user = gw_page('geraete');
$db = db();
$q = $db->prepare("SELECT v.*, COALESCE(NULLIF(u.name, ''), u.email) AS who FROM gw_inventories v LEFT JOIN users u ON u.id = v.started_by WHERE v.id = ?");
$q->execute([(int) ($_GET['id'] ?? 0)]);
$inv = $q->fetch();
if (!$inv) { http_response_code(404); exit('Diese Inventur gibt es nicht.'); }
$q = $db->prepare("SELECT x.expected, x.found, i.name, i.serial, i.location_id, c.name AS category, k.code
    FROM gw_inventory_items x JOIN gw_items i ON i.id = x.item_id LEFT JOIN gw_categories c ON c.id = i.category_id
    LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id WHERE x.inventory_id = ? ORDER BY i.location_id, i.name");
$q->execute([$inv['id']]);
$rows = $q->fetchAll();
$state = fn(array $r) => !$r['expected'] ? 'unerwartet' : ($r['found'] ? 'vorhanden' : ($inv['finished_at'] ? 'fehlt' : 'noch offen'));
$where = gw_location_path($inv['location_id']) ?: 'Alle Standorte';
$file = 'Inventur-' . date('Y-m-d', strtotime($inv['started_at'])) . '-' . trim(preg_replace('~[^A-Za-z0-9]+~', '-', strtr($where, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss', '›' => '-'])), '-');

if (($_GET['format'] ?? 'pdf') === 'csv') {
    fw_audit('export-csv', fw_audit_page(), isset($_GET['id']) ? (int) $_GET['id'] : null);
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$file.csv\"");
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // damit Excel die Umlaute richtig liest
    fputcsv($out, ['Ergebnis', 'Gerät', 'Code', 'Seriennummer', 'Kategorie', 'Standort laut App', 'Inventur', 'Begonnen', 'Abgeschlossen'], ';', '"', '');
    foreach ($rows as $r) fputcsv($out, [$state($r), $r['name'], $r['code'] ?? '', $r['serial'], $r['category'] ?? '', gw_location_path($r['location_id']) ?: 'ohne Standort',
        $where, gw_date($inv['started_at'], true), $inv['finished_at'] ? gw_date($inv['finished_at'], true) : 'läuft noch'], ';', '"', '');
    exit;
}

$pdf = new Pdf();
$pdf->addPage();
$l = 20; $w = 170;
$room = function (float $y, float $need) use ($pdf): float {
    if ($y + $need <= 268) return $y;
    $pdf->addPage();
    return 22;
};
// Text auf eine Spaltenbreite kürzen
$fit = function (string $s, float $width, float $size, bool $bold = false) use ($pdf): string {
    while ($s !== '' && $pdf->width($s, $size, $bold) > $width) $s = rtrim(mb_substr($s, 0, -2)) . '…';
    return $s;
};
$pdf->logo($l, 14, 50);
$pdf->text($l + $w, 20.5, 'Inventurprotokoll', 11, true, 'r');
$pdf->text($l + $w, 25.6, 'Inventur ' . $inv['id'] . ($inv['finished_at'] ? '' : ' · Zwischenstand'), 9, false, 'r', .35);
$y = $pdf->paragraph($l, 42, $w, $where, 17, true, 1.2) + 3;
$count = ['vorhanden' => 0, 'fehlt' => 0, 'noch offen' => 0, 'unerwartet' => 0];
foreach ($rows as $r) $count[$state($r)]++;
$soll = count(array_filter($rows, fn($r) => $r['expected']));
foreach (['Begonnen' => gw_date($inv['started_at'], true) . ($inv['who'] ? ' von ' . $inv['who'] : ''),
    'Abgeschlossen' => $inv['finished_at'] ? gw_date($inv['finished_at'], true) : 'läuft noch (Zwischenstand vom ' . date('d.m.Y, H:i') . ')',
    'Ergebnis' => "$soll erwartet · {$count['vorhanden']} vorhanden · " . ($inv['finished_at'] ? "{$count['fehlt']} fehlen" : "{$count['noch offen']} noch offen") . " · {$count['unerwartet']} unerwartet"] as $label => $value) {
    $pdf->text($l, $y, $label, 9, false, 'l', .4);
    $y = max($y + 5.5, $pdf->paragraph($l + 32, $y, $w - 32, $value, 10.5) - 1);
}

// Abschnitte: was fehlt (oder noch offen ist), was unerwartet da war, was vorhanden ist
$cols = [[$l, 'Gerät', 82], [$l + 85, 'Code', 20], [$l + 107, 'Standort laut App', 63]];
foreach ([[$inv['finished_at'] ? 'fehlt' : 'noch offen', $inv['finished_at'] ? 'Fehlt' : 'Noch nicht gefunden'], ['unerwartet', 'Unerwartet gefunden'], ['vorhanden', 'Vorhanden']] as [$key, $heading]) {
    $list = array_filter($rows, fn($r) => $state($r) === $key);
    if (!$list) continue;
    $y = $room($y + 6, 18);
    $pdf->text($l, $y, $heading . ' (' . count($list) . ')', 11, true);
    $y += 5.5;
    foreach ($cols as [$x, $label]) $pdf->text($x, $y, $label, 8, false, 'l', .45);
    $pdf->line($l, $y + 1.5, $l + $w, $y + 1.5, .2, .6);
    $y += 5.5;
    foreach ($list as $r) {
        $y = $room($y, 5.5);
        $pdf->text($l, $y, $fit($r['name'] . ($r['serial'] !== '' ? " ({$r['serial']})" : ''), 82, 9.5), 9.5);
        $pdf->text($l + 85, $y, $r['code'] ?? '–', 9, false, 'l', .3);
        $pdf->text($l + 107, $y, $fit(gw_location_path($r['location_id']) ?: 'ohne Standort', 63, 9), 9, false, 'l', .3);
        $y += 5.2;
    }
}

// Unterschriften
$y = $room(max($y + 14, 232), 26);
$pdf->line($l, $y + 14, $l + 78, $y + 14, .3);
$pdf->text($l, $y + 18.5, 'Durchgeführt (Datum, Unterschrift)', 8, false, 'l', .45);
$pdf->line($l + 92, $y + 14, $l + $w, $y + 14, .3);
$pdf->text($l + 92, $y + 18.5, 'Geprüft (Datum, Unterschrift)', 8, false, 'l', .45);
$pdf->line($l, 278, $l + $w, 278, .2, .7);
$pdf->text($l, 282, 'Freiwillige Feuerwehr Mariakirchen · Inventur ' . $inv['id'] . ' · ' . $where . ' · erstellt am ' . date('d.m.Y, H:i') . ' Uhr', 7, false, 'l', .4);
$pdf->output("$file.pdf");
