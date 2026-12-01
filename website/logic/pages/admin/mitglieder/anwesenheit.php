<?php
// Anwesenheitsliste für eine Übung oder einen Einsatz als PDF zum Ausdrucken, aus der Kartei: alle Mitglieder der Gruppe
// auf genau einer A4-Seite. Je mehr Namen, desto mehr Spalten und desto niedriger die Zeilen; was frei bleibt, sind Leerzeilen für Gäste.
// Je Person ein Kästchen für jedes Fahrzeug im Dienst (logic/vehicles.php), zum Ankreuzen, womit sie ausgerückt ist.
// ?gruppe=jugend|aktiv|gemeinsam. Den aktiven Dienst druckt nur, wer das Recht 'personal' hat; der Jugendwart bekommt die Jugend.
require __DIR__ . '/../../../mitglieder.php';
require __DIR__ . '/../../../pdf.php';
mb_page('../../login.php');

const GROUPS = ['jugend' => ['Jugendfeuerwehr', ['jugend']], 'aktiv' => ['Aktiver Dienst', ['aktiv']], 'gemeinsam' => ['Aktiver Dienst und Jugendfeuerwehr', ['aktiv', 'jugend']]];
const L = 15, R = 195, TOP = 50, BOTTOM = 284, HEAD = 6, GAP = 5, BLANKS = 5, MAX_ROW = 8.5;
// Kleinste Zeilenhöhe (mm) je Spaltenzahl, bei der sich noch unterschreiben lässt; reicht keine, werden es vier Spalten
const MIN_ROW = [1 => 5.6, 2 => 4.8, 3 => 4.4];

$allowed = mb_service() ? GROUPS : (auth_can('uebungen') ? ['jugend' => GROUPS['jugend']] : []);
$group = $_GET['gruppe'] ?? array_key_last($allowed);
if (!is_string($group) || !isset($allowed[$group])) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
[$groupName, $divisions] = GROUPS[$group];

$vehicles = array_column(array_filter(require __DIR__ . '/../../../vehicles.php', fn($v) => !$v['retired']), 'short');
$stmt = db()->prepare('SELECT p.id, p.first_name, p.last_name FROM mb_people p WHERE p.division = ? AND ' . mb_scope() . ' ORDER BY p.last_name, p.first_name');
// Gemeinsam: je Gruppe eine Überschrift, am Ende eine für die Leerzeilen
$heads = count($divisions) > 1 ? count($divisions) + 1 : 0;
$rows = [];
$count = 0;
foreach ($divisions as $division) {
    $stmt->execute([$division]);
    if ($heads) $rows[] = ['head', MB_DIVISIONS[$division]];
    foreach ($stmt->fetchAll() as $p) $rows[] = ['person', mb_name($p, true), ++$count];
}
if ($heads) $rows[] = ['head', 'Weitere'];

// Raster: so wenige Spalten wie möglich, die Zeilen so hoch wie möglich, die Seite immer voll.
// Platz für die Leerzeilen und je Überschrift eine Zeile Luft (siehe unten) ist eingerechnet.
$space = BOTTOM - TOP - HEAD;
$need = count($rows) + BLANKS + $heads;
$cols = 4;
foreach (MIN_ROW as $n => $min) if ($n * floor($space / $min) >= $need) { $cols = $n; break; }
$perCol = max((int) ceil($need / $cols), (int) floor($space / MAX_ROW));
$rowH = $space / $perCol;
$cells = [];
foreach ($rows as $row) {
    // Eine Überschrift steht nie allein am Fuß einer Spalte
    if ($row[0] === 'head' && count($cells) % $perCol === $perCol - 1) $cells[] = ['blank'];
    $cells[] = $row;
}
$cells = array_pad($cells, $cols * $perCol, ['blank']);

$colW = (R - L - GAP * ($cols - 1)) / $cols;
$wNo = $cols === 1 ? 9 : 6.5;
// Je Fahrzeug eine schmale Spalte mit Kästchen
$wCheck = [1 => 15, 2 => 10, 3 => 7.5][$cols] ?? 6;
$wCars = count($vehicles) * $wCheck;
$wName = ($colW - $wNo - $wCars) * ([1 => .47, 2 => .58][$cols] ?? .62);
$box = min(3.4, $rowH - 1.8);

$pdf = new Pdf();
$pdf->addPage();
// Größte Schrift bis $size, mit der der Text in eine Zelle der Breite $w passt
$fit = function (string $s, float $w, float $size, bool $bold = false) use ($pdf): float {
    while ($size > 5 && $pdf->width($s, $size, $bold) > $w - 2.5) $size -= .25;
    return $size;
};
// Text in eine Zelle schreiben; passt er auch mit der kleinsten Schrift nicht, wird er gekürzt
$put = function (float $x, float $y, float $w, string $s, float $size, bool $bold = false) use ($pdf, $fit): void {
    $size = $fit($s, $w, $size, $bold);
    for ($cut = $s; $pdf->width($s, $size, $bold) > $w - 2.5 && $cut !== ''; $s = rtrim($cut, ' ,-') . '.') $cut = mb_substr($cut, 0, -1);
    $pdf->text($x + 1.5, $y, $s, $size, $bold);
};
// Eine Schriftgröße für alle Namen: die, mit der auch der längste passt. Ein einzelner sehr langer Name
// zieht die anderen aber höchstens um ein Fünftel herunter, darunter schrumpft nur er selbst (bei vier Spalten ist ohnehin alles klein).
$size = min(10.5, $rowH * 1.8);
$floor = $cols < 4 ? $size * .8 : 5;
foreach ($rows as $row) if ($row[0] === 'person') $size = max($floor, min($size, $fit($row[1], $wName, $size)));

$pdf->text(L, 15, 'Freiwillige Feuerwehr Mariakirchen', 9.5, true, 'l', .3);
$pdf->text(L, 24.5, 'Anwesenheitsliste', 19, true);
$pdf->text(L + $pdf->width('Anwesenheitsliste', 19, true) + 4, 24.5, $groupName, 12, false, 'l', .3);
foreach (['Übung' => 53, 'Einsatz' => 26] as $label => $fromRight) {
    $pdf->rect(R - $fromRight, 11, 4, 4);
    $pdf->text(R - $fromRight + 5.5, 14.5, $label, 11);
}
foreach ([[35, 'Datum', L, 12, 48], [35, 'Beginn', L + 52, 13, 33], [35, 'Ende', L + 89, 10, 30], [35, 'Leitung', L + 123, 14, R - L - 123], [44, 'Thema / Einsatzart', L, 31, R - L]] as [$y, $label, $x, $indent, $w]) {
    $pdf->text($x, $y, $label, 9, false, 'l', .35);
    $pdf->line($x + $indent, $y + .8, $x + $w, $y + .8, .2);
}

for ($c = 0; $c < $cols; $c++) {
    $x = L + $c * ($colW + GAP);
    $pdf->rect($x, TOP, $colW, HEAD, .9, null);
    foreach (array_unique([$wNo, $wNo + $wName, $wNo + $wName + $wCars]) as $e) $pdf->line($x + $e, TOP, $x + $e, BOTTOM, .15, .55);
    for ($r = 0; $r < $perCol; $r++) $pdf->line($x, TOP + HEAD + $r * $rowH, $x + $colW, TOP + HEAD + $r * $rowH, .15, .55);
    $put($x, TOP + 4.1, $wNo, 'Nr.', 8, true);
    $put($x + $wNo, TOP + 4.1, $wName, 'Name', 8, true);
    foreach ($vehicles as $i => $v) $pdf->text($x + $wNo + $wName + ($i + .5) * $wCheck, TOP + 4.1, $v, $fit($v, $wCheck + 1.5, 8, true), true, 'c');
    $put($x + $wNo + $wName + $wCars, TOP + 4.1, $colW - $wNo - $wName - $wCars, $cols < 4 ? 'Unterschrift' : 'Unt.', 8, true);
    foreach (array_slice($cells, $c * $perCol, $perCol) as $r => $cell) {
        $y = TOP + HEAD + $r * $rowH;
        $base = $y + $rowH / 2 + $size * .127;
        if ($cell[0] === 'head') {
            $pdf->rect($x, $y, $colW, $rowH, .8, .55, .15);
            $put($x, $base, $colW, $cell[1], $size, true);
            continue;
        }
        if ($cell[0] === 'person') {
            $pdf->text($x + $wNo - 1.5, $base, (string) $cell[2], max(5.5, $size - 2), false, 'r', .35);
            $put($x + $wNo, $base, $wName, $cell[1], $size);
        }
        // Kästchen auch in den Leerzeilen
        foreach ($vehicles as $i => $v) $pdf->rect($x + $wNo + $wName + ($i + .5) * $wCheck - $box / 2, $y + ($rowH - $box) / 2, $box, $box, null, 0, .2);
    }
    $pdf->rect($x, TOP, $colW, BOTTOM - TOP, null, 0, .25);
}
$pdf->text(L, 289.5, 'Freiwillige Feuerwehr Mariakirchen · Stand ' . date('d.m.Y') . ' · ' . $count . ($count === 1 ? ' Person' : ' Personen'), 7.5, false, 'l', .35);
$pdf->output("anwesenheitsliste-$group.pdf");
