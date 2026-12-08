<?php
// Prüfbericht als PDF zum Ausdrucken und Unterschreiben (rechtlich gilt das unterschriebene Papier): ein Gerät (frühere Protokolle),
// ein Standort samt Beladung oder ein Bericht über viele Geräte (je Gerät eine Zeile, oben „Was wurde geprüft“).
// Der QR-Code führt zur Prüfung in der App (nur mit Anmeldung); die wichtigsten Angaben stehen zusätzlich im Klartext.
// Vor der Freigabe steht quer ENTWURF darüber.
require __DIR__ . '/../../../geraete.php';
require __DIR__ . '/../../../pdf.php';
$user = gw_page('geraete');
$db = db();
$q = $db->prepare('SELECT p.*, t.interval_months FROM gw_inspections p LEFT JOIN gw_templates t ON t.id = p.template_id WHERE p.id = ?');
$q->execute([(int) ($_GET['id'] ?? 0)]);
$insp = $q->fetch();
if (!$insp) { http_response_code(404); exit('Diese Prüfung gibt es nicht.'); }
$item = $insp['item_id'] ? gw_item($insp['item_id']) : null;
$place = $insp['location_id'];
$vehicle = null;
if ($place) {
    $q = $db->prepare('SELECT plate, chassis, hu_due FROM fz_vehicles WHERE location_id = ?');
    $q->execute([$place]);
    $vehicle = $q->fetch() ?: null;
}
$people = array_column($db->query('SELECT id, name, email FROM users')->fetchAll(), null, 'id');
$inspector = gw_user_name($people[$insp['inspector_id']] ?? null);
$approver = gw_user_name($people[$insp['approver_id']] ?? null);
$states = ['ok' => 'in Ordnung', 'nok' => 'NICHT in Ordnung', 'na' => 'entfällt'];
$number = $insp['number'] . ($insp['version'] > 1 ? ' v' . $insp['version'] : '');
$points = json_decode($insp['points'], true);
$devices = array_filter($points, fn($p) => isset($p['item_id']));

$pdf = new Pdf();
$L = 20; $R = 190;
$footer = function () use ($pdf, $L, $R, $number) {
    $pdf->line($L, 282, $R, 282, .2, .6);
    $pdf->text($L, 287, "Prüfbericht $number · Freiwillige Feuerwehr Mariakirchen · gedruckt " . date('d.m.Y, H:i'), 7.5, false, 'l', .35);
    $pdf->text($R, 287, 'Rechtlich gilt das unterschriebene Papier.', 7.5, false, 'r', .35);
};
$newPage = function () use ($pdf, $insp, $footer) {
    $pdf->addPage();
    if ($insp['status'] !== 'freigegeben') $pdf->watermark('ENTWURF');
    $footer();
};
$newPage();
$pdf->text($L, 20, 'Freiwillige Feuerwehr Mariakirchen', 10, true, 'l', .3);
$pdf->text($L, 31, 'Prüfbericht', 22, true);
$pdf->text($L, 40, 'Prüfnummer ' . $number, 13, true);
$pdf->qr(162, 10, 28, gw_url('pruefung.php?id=' . $insp['id']));
$pdf->text(176, 42, 'In der App ansehen (mit Login)', 6.5, false, 'c', .35);

$y = 54;
$rows = $item ? [
    'Gerät' => $item['name'],
    'Code' => gw_code('item', $item['id']) ?? '–',
    'Gerätetyp' => $item['category'] ?? '–',
    'Hersteller' => $item['manufacturer'] ?: '–',
    'Seriennummer' => $item['serial'] ?: '–',
    'Standort' => gw_location_path($item['location_id']) ?: '–',
] : ($place ? ['Standort' => gw_location_path($place) ?: '–'] : []) + ($vehicle ? [
    'Kennzeichen' => $vehicle['plate'] ?: '–',
    'Fahrgestell' => $vehicle['chassis'] ?: '–',
    'Hauptuntersuchung' => $vehicle['hu_due'] ? 'fällig ' . gw_date($vehicle['hu_due']) : '–',
] : []);
$rows += [
    'Prüfung' => $insp['template_name'],
    'Prüfdatum' => gw_date($insp['performed_on']),
    'Geprüft von' => $insp['performed_by'] ?: '–',
    'Ergebnis' => GW_RESULTS[$insp['result']],
];
if ($devices && !$item) $rows['Geräte'] = count($devices) . (($bad = count(array_filter($devices, fn($p) => $p['state'] === 'nok'))) ? ", davon $bad nicht in Ordnung" : '');
if ($insp['interval_months']) $rows['Nächste Prüfung'] = gw_date(date('Y-m-d', strtotime($insp['performed_on'] . ' +' . $insp['interval_months'] . ' months')));
foreach ($rows as $k => $v) {
    $pdf->text($L, $y, $k, 9.5, false, 'l', .35);
    $y = max($y + 5.6, $pdf->paragraph($L + 36, $y, $R - $L - 36, $v, 10.5, in_array($k, ['Ergebnis', 'Gerät', 'Standort'], true), 1.25) - 4.4 + 5.6);
}
if ($insp['correction_note']) {
    $y += 2;
    $pdf->text($L, $y, 'Korrektur von Version ' . ($insp['version'] - 1) . ':', 9.5, true);
    $y = $pdf->paragraph($L, $y + 5, $R - $L, $insp['correction_note'], 9.5) + 1;
}

// Was wurde geprüft (Prüfpunkte der Vorlage bei einem Bericht über Geräte)
$info = array_filter($points, fn($p) => !empty($p['info']));
if ($info) {
    $y += 3;
    $pdf->text($L, $y, 'Was wurde geprüft', 9.5, true);
    $y += 5;
    foreach ($info as $p) {
        if ($y > 240) { $newPage(); $y = 25; }
        $y = $pdf->paragraph($L + (isset($p['head']) ? 0 : 3), $y, $R - $L - 3, (isset($p['head']) ? '' : '– ') . $p['text'] . (isset($p['hint']) ? ' · ' . $p['hint'] : ''), 9, isset($p['head']), 1.2) + 0.6;
    }
}

// Prüfpunkte bzw. Geräte als Tabelle, bei Bedarf auf weiteren Seiten
$y += 4;
$cols = [$L, $L + 88, $L + 120];
$head = function () use ($pdf, &$y, $cols, $L, $R, $info) {
    $pdf->rect($L, $y - 4.5, $R - $L, 7, .92, null);
    foreach ([$info ? 'Gerät' : 'Prüfpunkt', 'Befund', 'Bemerkung'] as $i => $t) $pdf->text($cols[$i] + 1.5, $y, $t, 9, true);
    $y += 6.5;
};
$head();
foreach ($points as $p) {
    if (!empty($p['info'])) continue;
    if (isset($p['head'])) {
        if ($y > 222) { $newPage(); $y = 25; $head(); } // Überschrift nicht allein unten auf der Seite
        $y += $p['head'] === 1 ? 2.5 : 1;
        $pdf->text($cols[0] + 1.5, $y, $p['text'], $p['head'] === 1 ? 10.5 : 9.5, true);
        $y += 5.5;
        continue;
    }
    if (isset($p['hint'])) $p['text'] .= ' · ' . $p['hint'];
    $lines = max(isset($p['actual']) ? 2 : 1, (int) ceil($pdf->width($p['text'], 9.5) / 84), (int) ceil($pdf->width($p['note'], 9) / ($R - $cols[2] - 3)));
    if ($y + $lines * 4.4 > 240) { $newPage(); $y = 25; $head(); }
    $top = $y;
    $end = max($pdf->paragraph($cols[0] + 1.5, $y, 84, $p['text'], 9.5, false, 1.25), $pdf->paragraph($cols[2] + 1.5, $y, $R - $cols[2] - 3, $p['note'], 9, false, 1.25));
    $pdf->text($cols[1] + 1.5, $top, $states[$p['state']] ?? '', 9.5, $p['state'] === 'nok');
    if (isset($p['actual'])) $end = max($end, $pdf->paragraph($cols[1] + 1.5, $top + 4.4, $cols[2] - $cols[1] - 3, 'Ist ' . $p['actual'], 9, false, 1.25));
    $y = $end + 1;
    $pdf->line($L, $y - 3.4, $R, $y - 3.4, .15, .7);
    $y += 1.2;
}
if ($insp['notes'] !== '') {
    if ($y > 225) { $newPage(); $y = 25; }
    $y += 3;
    $pdf->text($L, $y, 'Bemerkungen', 9.5, true);
    $y = $pdf->paragraph($L, $y + 5, $R - $L, $insp['notes'], 9.5);
}

// Bestätigungen in der App und Felder für die Unterschriften
if ($y > 222) { $newPage(); $y = 25; }
$y = max($y + 6, 222);
$pdf->text($L, $y, 'In der App bestätigt', 9.5, true);
$pdf->text($L, $y + 5, 'Prüfer: ' . $inspector . ($insp['inspector_confirmed_at'] ? ', am ' . gw_date($insp['inspector_confirmed_at'], true) : ' – noch nicht bestätigt'), 9);
$pdf->text($L, $y + 9.5, 'Freigabe: ' . $approver . ($insp['approved_at'] ? ', am ' . gw_date($insp['approved_at'], true) : ' – noch nicht freigegeben'), 9);
$y += 30;
foreach ([[$L, "Prüfer: $inspector"], [110, "Freigeber: $approver"]] as [$x, $who]) {
    $pdf->line($x, $y, $x + 80, $y, .3);
    $pdf->text($x, $y + 4.5, 'Datum, Unterschrift', 8, false, 'l', .35);
    $pdf->text($x, $y + 9, $who, 9);
}
$pdf->output(preg_replace('/[^A-Za-z0-9-]/', '_', $number) . '.pdf');
