<?php
// Ein Einsatz als PDF-Einsatzbericht (?id=…): Kopf mit laufender Nummer im Jahr, Stichwort, Datum, Alarmzeit, Ort,
// die Fahrzeuge mit ihren Fahrten aus dem Fahrtenbuch (Fahrer, km), der Bericht und eine Zeile zum Unterschreiben. Recht „Einsätze“.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../einsaetze.php';
require __DIR__ . '/../../../pdf.php';
$user = auth_require('../../login.php', 'einsaetze');
$e = ez_get((int) ($_GET['id'] ?? 0));
if (!$e) { http_response_code(404); exit('Diesen Einsatz gibt es nicht.'); }
$db = db();

// Laufende Nummer im Jahr: nach Datum und Uhrzeit gezählt
$q = $db->prepare('SELECT COUNT(*) FROM ez_incidents WHERE YEAR(date) = YEAR(?) AND (date < ? OR (date = ? AND (COALESCE(time, "00:00") < COALESCE(?, "00:00") OR (COALESCE(time, "00:00") = COALESCE(?, "00:00") AND id <= ?))))');
$q->execute([$e['date'], $e['date'], $e['date'], $e['time'], $e['time'], $e['id']]);
$number = $q->fetchColumn() . '/' . substr($e['date'], 0, 4);

$vehicles = $e['vehicle_ids'] ? $db->query('SELECT id, short, kind, callsign FROM fz_vehicles WHERE id IN (' . implode(',', $e['vehicle_ids']) . ') ORDER BY sort, short')->fetchAll() : [];
$q = $db->prepare("SELECT t.*, CONCAT(p.first_name, ' ', p.last_name) AS driver FROM fz_trips t LEFT JOIN mb_people p ON p.id = t.driver_id WHERE t.incident_id = ? ORDER BY t.vehicle_id, t.km_start");
$q->execute([$e['id']]);
$trips = [];
foreach ($q->fetchAll() as $t) $trips[$t['vehicle_id']][] = $t;
$by = $e['created_by'] ? $db->query("SELECT COALESCE(NULLIF(name, ''), email) FROM users WHERE id = " . (int) $e['created_by'])->fetchColumn() : null;
$km = fn(int $n) => number_format($n, 0, ',', '.');

$pdf = new Pdf();
$pdf->addPage();
$l = 20; $w = 170;
// Neue Seite, wenn der Platz bis zum Fuß nicht reicht
$room = function (float $y, float $need) use ($pdf): float {
    if ($y + $need <= 262) return $y;
    $pdf->addPage();
    return 22;
};
$pdf->logo($l, 14, 50);
$pdf->text($l + $w, 20.5, 'Einsatzbericht', 11, true, 'r');
$pdf->text($l + $w, 25.6, "Einsatz $number", 9, false, 'r', .35);
$y = $pdf->paragraph($l, 42, $w, $e['keyword'], 17, true, 1.2) + 3;

$rows = ['Datum' => date('d.m.Y', strtotime($e['date'])) . ' (' . ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'][(int) date('w', strtotime($e['date']))] . ')',
    'Alarm' => $e['time'] ? substr($e['time'], 0, 5) . ' Uhr' : '–',
    'Einsatzort' => $e['place'] !== '' ? $e['place'] : '–',
    'Fahrzeuge' => $vehicles ? implode(', ', array_column($vehicles, 'short')) : '–'];
foreach ($rows as $label => $value) {
    $pdf->text($l, $y, $label, 9, false, 'l', .4);
    $y = max($y + 5.5, $pdf->paragraph($l + 32, $y, $w - 32, $value, 10.5) - 1);
}

if ($vehicles) {
    $y = $room($y + 5, 20);
    $pdf->text($l, $y, 'Fahrzeuge und Fahrten', 11, true);
    $y += 6;
    // Spalten: Fahrzeug | Fahrer | km-Stand | km
    $cols = [[$l, 'Fahrzeug'], [$l + 52, 'Fahrer'], [$l + 112, 'km-Stand'], [$l + $w, 'km']];
    foreach ($cols as $i => [$x, $label]) $pdf->text($x, $y, $label, 8, false, $i === 3 ? 'r' : 'l', .45);
    $pdf->line($l, $y + 1.5, $l + $w, $y + 1.5, .2, .6);
    $y += 6;
    $total = 0;
    foreach ($vehicles as $v) {
        $list = $trips[$v['id']] ?? [null];
        foreach ($list as $i => $t) {
            $y = $room($y, 8);
            if ($i === 0) {
                $pdf->text($l, $y, $v['short'], 10, true);
                if ($v['callsign'] !== '') $pdf->text($l, $y + 3.8, $v['callsign'], 7.5, false, 'l', .45);
            }
            if ($t) {
                $pdf->text($l + 52, $y, $t['driver'] ?? '–', 10);
                $pdf->text($l + 112, $y, $km($t['km_start']) . ' – ' . $km($t['km_end']), 10);
                $pdf->text($l + $w, $y, $km($t['km_end'] - $t['km_start']), 10, false, 'r');
                $total += $t['km_end'] - $t['km_start'];
            } else {
                $pdf->text($l + 52, $y, 'keine Fahrt im Fahrtenbuch eingetragen', 9, false, 'l', .45);
            }
            $y += $i === 0 && $v['callsign'] !== '' ? 8 : 6;
        }
        $pdf->line($l, $y - 3.5, $l + $w, $y - 3.5, .15, .8);
    }
    if ($total) { $pdf->text($l + $w, $y + 1, 'zusammen ' . $km($total) . ' km', 9, false, 'r', .35); $y += 5; }
}

$y = $room($y + 6, 16);
$pdf->text($l, $y, 'Bericht', 11, true);
$y += 6;
// Zeile für Zeile, damit ein langer Bericht sauber auf der nächsten Seite weiterläuft
foreach (preg_split('/\R/', trim($e['text']) !== '' ? trim($e['text']) : '–') as $para) {
    foreach ($pdf->lines($para, $w, 10.5) as $line) {
        $y = $room($y, 5.4);
        $pdf->text($l, $y, $line, 10.5);
        $y += 10.5 * 1.45 * 25.4 / 72;
    }
}

// Bilder aus der Galerie, zwei nebeneinander (die kleine Fassung reicht für den Druck in dieser Größe)
if ($images = ez_images($e['id'])) {
    $y = $room($y + 6, 60);
    $pdf->text($l, $y, 'Bilder', 11, true);
    $y += 4;
    $col = ($w - 6) / 2;
    foreach (array_chunk($images, 2) as $pair) {
        $rowH = max(array_map(fn($img) => $col * $img['height'] / $img['width'], $pair));
        $rowH = min($rowH, 110);
        $y = $room($y, $rowH + 8);
        foreach ($pair as $i => $img) {
            $path = gl_dir() . '/' . $img['name'] . '-klein.jpg';
            $imgW = min($col, $rowH * $img['width'] / $img['height']);
            $pdf->image($l + $i * ($col + 6), $y, $imgW, $path);
            $caption = $img['alt'] . ($img['credit'] !== '' ? ' (Foto: ' . $img['credit'] . ')' : '');
            // Unterschrift auf Spaltenbreite kürzen, damit sie nicht in die Nachbarspalte läuft
            while ($caption !== '' && $pdf->width($caption, 7.5) > $col) $caption = rtrim(mb_substr($caption, 0, -2)) . '…';
            if ($caption !== '') $pdf->text($l + $i * ($col + 6), $y + $rowH + 3.5, $caption, 7.5, false, 'l', .45);
        }
        $y += $rowH + 8;
    }
}

// Unterschrift, wenn sie noch auf diese Seite passt, sonst auf eine neue
$y = $room(max($y + 14, 225), 26);
$pdf->line($l, $y + 14, $l + 78, $y + 14, .3);
$pdf->text($l, $y + 18.5, 'Einsatzleiter/in', 8, false, 'l', .45);
$pdf->line($l + 92, $y + 14, $l + $w, $y + 14, .3);
$pdf->text($l + 92, $y + 18.5, 'Kommandant/in', 8, false, 'l', .45);

$pdf->line($l, 278, $l + $w, 278, .2, .7);
$pdf->text($l, 282, "Freiwillige Feuerwehr Mariakirchen · Einsatz $number · " . ($e['is_public'] ? 'auf der Website veröffentlicht' : 'intern')
    . ($by ? " · erfasst von $by" : '') . ' · erstellt am ' . date('d.m.Y, H:i') . ' Uhr', 7, false, 'l', .4);
$pdf->output('Einsatzbericht-' . str_replace('/', '-', $number) . '-' . trim(preg_replace('~[^A-Za-z0-9]+~', '-', strtr($e['keyword'], ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss'])), '-') . '.pdf');
