<?php
// QR-Etiketten als PDF für Papier-Etikettenbögen (A4). Blanko auf Vorrat (zufällige Codes; beim ersten Scannen
// öffnet sich die Maske für ein neues Gerät) oder für vorhandene Geräte und Standorte.
// ?pdf&geraete=1,2 / ?pdf&orte=3 / ?pdf&ort=3 (alle Geräte darin) / ?pdf&frei (alle freien Codes); &bogen=…&ab=…
require __DIR__ . '/../../../geraete.php';
require __DIR__ . '/../../../pdf.php';
$user = gw_page('geraete');
gw_need_write(); // Etiketten drucken ist ein Werkzeug der Inventur: nur mit Schreibrecht
$db = db();

// Bogenformate: Spalten, Zeilen, Etikettenbreite und -höhe, Rand oben und links (mm); mit true am Ende das kleine Etikett:
// nur QR-Code (15 × 15 mm) und darunter die ID; ein zweites true druckt graue Schnittlinien (ganzseitiges Etikettenpapier zum Ausschneiden).
// Das erste Format ist voreingestellt.
const SHEETS = [
    '5x13' => ['5 × 13 klein, nur QR und ID (38 × 21,2 mm, z. B. Zweckform 3666)', 5, 13, 38, 21.2, 10.7, 10, true],
    '11x14' => ['11 × 14 Raster zum Ausschneiden, nur QR und ID (154 je Seite, Etikettenpapier A4 ganzseitig)', 11, 14, 18, 20.5, 5, 6, true, true],
    '3x8' => ['3 × 8 (70 × 37 mm, z. B. Zweckform 3475)', 3, 8, 70, 37, 0.5, 0],
    '2x7' => ['2 × 7 (105 × 42,3 mm, z. B. Zweckform 3652)', 2, 7, 105, 42.3, 0.4, 0],
    '4x10' => ['4 × 10 (48,5 × 25,4 mm, z. B. Zweckform 3657)', 4, 10, 48.5, 25.4, 21.5, 8],
];

// Ein Etikett: QR links, rechts Name und Code – oder klein: QR 15 mm mittig, darunter nur die ID (Code)
function labels(array $labels, string $sheet, int $skip): never {
    [, $cols, $rows, $w, $hh, $top, $left, $mini, $cut] = (SHEETS[$sheet] ?? SHEETS[array_key_first(SHEETS)]) + [7 => false, 8 => false];
    $pdf = new Pdf();
    $per = $cols * $rows;
    $all = array_merge(array_fill(0, max(0, min($skip, $per - 1)), null), $labels);
    foreach ($all as $i => $l) {
        if ($i % $per === 0) {
            $pdf->addPage();
            // Schnittlinien: hellgrau und dünn, auf dem Etikett kaum zu sehen
            if ($cut) {
                for ($c = 0; $c <= $cols; $c++) $pdf->line($left + $c * $w, $top, $left + $c * $w, $top + $rows * $hh, .1, .75);
                for ($r = 0; $r <= $rows; $r++) $pdf->line($left, $top + $r * $hh, $left + $cols * $w, $top + $r * $hh, .1, .75);
            }
        }
        if ($l === null) continue;
        $x = $left + ($i % $cols) * $w;
        $y = $top + intdiv($i % $per, $cols) * $hh;
        if ($mini) {
            $q = 15;
            $qy = $y + max(1, ($hh - $q - 3.3) / 2); // QR und ID zusammen mittig in der Höhe
            $pdf->qr($x + ($w - $q) / 2, $qy, $q, gw_code_url($l['code']));
            $pdf->text($x + $w / 2, $qy + $q + 3, $l['code'], 8, true, 'c');
            continue;
        }
        $pad = min(3, $hh * .08);
        $q = $hh - 2 * $pad;
        $pdf->qr($x + $pad, $y + $pad, $q, gw_code_url($l['code']));
        $tx = $x + $pad * 2 + $q;
        $tw = $w - ($tx - $x) - $pad;
        $small = $hh < 30;
        $pdf->text($tx, $y + $pad + 3, 'FF Mariakirchen', $small ? 5.5 : 6.5, true, 'l', .35);
        $name = $l['name'] ?? 'Neues Gerät';
        $size = $small ? 7 : 9;
        // Höchstens zwei Zeilen Name, sonst gekürzt
        $words = explode(' ', $name); $lines = ['', ''];
        foreach ($words as $word) {
            $k = $lines[0] === '' || $pdf->width($lines[0] . ' ' . $word, $size, true) <= $tw && $lines[1] === '' ? 0 : 1;
            $lines[$k] = trim($lines[$k] . ' ' . $word);
        }
        while ($lines[1] !== '' && $pdf->width($lines[1], $size, true) > $tw) $lines[1] = mb_substr($lines[1], 0, -2) . '…';
        $ly = $y + $pad + ($small ? 7 : 9);
        foreach (array_filter($lines, 'strlen') as $line) { $pdf->text($tx, $ly, $line, $size, true); $ly += $size * .42; }
        $pdf->text($tx, $y + $hh - $pad - 0.5, $l['code'], $small ? 7 : 8.5, false, 'l', .2);
        if (!empty($l['where'])) $pdf->text($tx, $y + $hh - $pad - ($small ? 3.3 : 4.3), mb_strimwidth($l['where'], 0, 34, '…'), $small ? 5 : 6, false, 'l', .4);
    }
    $pdf->output('etiketten.pdf');
    exit;
}

$sheet = (string) ($_REQUEST['bogen'] ?? array_key_first(SHEETS));
$skip = (int) ($_REQUEST['ab'] ?? 1) - 1;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Blanko auf Vorrat: volle Bögen
    $n = max(1, min(400, (int) ($_POST['anzahl'] ?? 24)));
    $codes = [];
    for ($i = 0; $i < $n; $i++) $codes[] = ['code' => gw_new_code()];
    labels($codes, $sheet, $skip);
}
if (isset($_GET['pdf'])) {
    $ids = fn($k) => array_filter(array_map('intval', explode(',', (string) ($_GET[$k] ?? ''))));
    $labels = [];
    $items = $ids('geraete');
    // ort=alle: alle Geräte, auch ohne Standort
    if (isset($_GET['ort'])) $items = array_merge($items, $db->query("SELECT id FROM gw_items WHERE status <> 'ausgemustert'"
        . ($_GET['ort'] === 'alle' ? '' : ' AND location_id IN (' . implode(',', gw_subtree((int) $_GET['ort'])) . ')') . ' ORDER BY location_id, name')->fetchAll(PDO::FETCH_COLUMN));
    $code = fn(string $target, int $id) => gw_code($target, $id) ?? gw_assign_code($target, $id); // fehlende Codes vergeben (Seite nur mit Schreibrecht)
    foreach ($items as $iid) {
        $i = gw_item((int) $iid);
        if ($i && ($c = $code('item', $i['id']))) $labels[] = ['code' => $c, 'name' => $i['name'], 'where' => gw_location_path($i['location_id'])];
    }
    foreach (($_GET['orte'] ?? '') === 'alle' ? gw_subtree(null) : $ids('orte') as $lid) {
        if (!isset(gw_locations()[$lid]) || !($c = $code('location', $lid))) continue;
        $labels[] = ['code' => $c, 'name' => gw_locations()[$lid]['name'], 'where' => gw_location_path(gw_locations()[$lid]['parent_id'])];
    }
    if (isset($_GET['frei'])) foreach ($db->query('SELECT code FROM gw_codes WHERE target IS NULL ORDER BY created_at, code')->fetchAll(PDO::FETCH_COLUMN) as $c) $labels[] = ['code' => $c];
    // ersetzen: alle n.i.O.-Etiketten (Etiketten tauschen, etikett.php), mit ihrem bisherigen Code
    if (isset($_GET['ersetzen'])) foreach (gw_labels_to_replace() as $l) $labels[] = ['code' => $l['code'], 'name' => $l['name'], 'where' => gw_location_path($l['place'])];
    if ($labels) labels($labels, $sheet, $skip);
    gw_flash('Dafür gibt es keine Etiketten.');
}

$free = (int) $db->query('SELECT COUNT(*) FROM gw_codes WHERE target IS NULL')->fetchColumn();
$flash = gw_flash();
$title = 'QR-Etiketten';
require __DIR__ . '/../../../admin.php';
$sheetSelect = function (string $sel) use ($h) {
    $out = '<select name="bogen" aria-label="Etikettenbogen">';
    foreach (SHEETS as $k => $s) $out .= '<option value="' . $k . '"' . ($k === $sel ? ' selected' : '') . '>' . $h($s[0]) . '</option>';
    return $out . '</select>';
};
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<p>Gedruckt wird auf Papier-Etikettenbögen A4, im Druckdialog mit „Tatsächliche Größe“ (100 %), nicht „An Seite anpassen“.</p>
<?php if (gw_full(true)): ?>
<h2>Blanko auf Vorrat</h2>
<p>Jedes Etikett bekommt einen neuen, zufälligen Code. Wird ein freier Code gescannt, öffnet sich direkt die Maske für ein neues Gerät.</p>
<form class="form wide" method="post" target="_blank"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <label>Bogen<?= $sheetSelect($sheet) ?></label>
  <label>Anzahl Etiketten<input type="number" name="anzahl" min="1" max="400" value="24"></label>
  <label>Erstes freies Etikett auf dem Bogen<input type="number" name="ab" min="1" max="154" value="1"><small>Für angebrochene Bögen: die schon benutzten werden übersprungen.</small></label>
  <p><button type="submit" class="cta"><?= icon('print') ?>Codes erzeugen und PDF öffnen</button></p>
</form>
<?php endif ?>
<?php if ($free): ?><p><?= $free ?> Vorrats-Codes sind noch frei. <a href="?pdf&amp;frei" target="_blank">Alle freien noch einmal drucken</a></p><?php endif ?>

<h2>Für vorhandene Geräte und Standorte</h2>
<form class="inline-form" target="_blank"><input type="hidden" name="pdf">
  <select name="ort" aria-label="Geräte an welchem Standort" required><option value="">Geräte an einem Standort …</option><option value="alle">Alle Geräte, alle Standorte</option><?= gw_location_options(null) ?></select>
  <?= $sheetSelect($sheet) ?><button type="submit" class="ghost">PDF öffnen</button>
</form>
<form class="inline-form" target="_blank" id="places"><input type="hidden" name="pdf"><input type="hidden" name="orte">
  <select multiple size="6" aria-label="Standorte" id="place-list"><option value="alle">Alle Standorte</option><?= gw_location_options(null) ?></select>
  <?= $sheetSelect($sheet) ?><button type="submit" class="ghost">Etiketten der gewählten Standorte</button>
</form>
<p class="muted">Einzelne Etiketten gibt es auch direkt auf der Seite jedes Geräts und Standorts.</p>
<script src="<?= $base ?>logic/etiketten.js?v=<?= @filemtime(__DIR__ . '/../../../etiketten.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/../../../footer.php'; ?>
