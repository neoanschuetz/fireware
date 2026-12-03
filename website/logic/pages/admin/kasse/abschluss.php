<?php
// Jahresabschluss: ?jahr=…&pdf = Kassenbericht als PDF (Konten mit Anfangs-/Endbestand, Einnahmen und Ausgaben je Kategorie nach
// steuerlichem Bereich, Mitgliedsbeiträge, Unterschriften Kassier und Kassenprüfer, als Anlage das Kassenbuch des Jahres).
// ?jahr=… ohne pdf = Fenster zum Abschließen (danach keine Änderungen mehr in dem Jahr) bzw. Wieder-Öffnen (nur der Admin).
require __DIR__ . '/../../../kasse.php';
require __DIR__ . '/../../../pdf.php';
$user = ks_page('../../login.php');
$db = db();
$year = max(2000, min(2100, (int) ($_GET['jahr'] ?? date('Y'))));
$closed = ks_closed($year);

if (!isset($_GET['pdf'])) {
    ks_need_write();
    $canReopen = auth_can_write('benutzer');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $list = ks_settings()['ks_closed'];
        if (($_POST['action'] ?? '') === 'close' && !$closed) {
            ks_setting_save('ks_closed', array_values(array_unique([...$list, $year])));
            ks_redirect("index.php?jahr=$year", "Das Jahr $year ist abgeschlossen.");
        }
        if (($_POST['action'] ?? '') === 'reopen' && $closed && $canReopen) {
            ks_setting_save('ks_closed', array_values(array_diff($list, [$year])));
            ks_redirect("index.php?jahr=$year", "Das Jahr $year ist wieder offen.");
        }
        http_response_code(422);
    }
    $sum = ks_summary($year);
    $q = $db->prepare('SELECT COUNT(*) FROM ks_bookings b WHERE YEAR(b.date) = ? AND b.transfer_id IS NULL AND NOT EXISTS (SELECT 1 FROM documents d WHERE d.booking_id = b.id)');
    $q->execute([$year]);
    $noReceipt = (int) $q->fetchColumn();
    $title = $closed ? "Jahr $year abgeschlossen" : "Jahr $year abschließen";
    require __DIR__ . '/../../../admin.php';
    $token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
    ?>
<ul class="mini">
  <li><span>Bestand 1. Januar</span><span><?= ks_eur($sum['start']) ?></span></li>
  <li><span>Einnahmen</span><span><?= ks_eur($sum['in']) ?></span></li>
  <li><span>Ausgaben</span><span><?= ks_eur($sum['out']) ?></span></li>
  <li><span>Bestand 31. Dezember</span><span><strong><?= ks_eur($sum['end']) ?></strong></span></li>
  <li<?= $noReceipt ? ' class="overdue"' : '' ?>><span>Buchungen ohne Beleg</span><span><?= $noReceipt ?></span></li>
</ul>
<?php if ($closed): ?>
<p>Das Jahr ist abgeschlossen: Buchungen, Konten-Anfangsbestände und Beitragszahlungen mit Datum in <?= $year ?> lassen sich nicht mehr ändern.</p>
<?php if ($canReopen): ?><form method="post"><?= $token ?><button type="submit" name="action" value="reopen" class="ghost" onclick="return confirm('Jahr <?= $year ?> wieder öffnen? Danach lässt es sich wieder ändern.')">Wieder öffnen</button></form>
<?php else: ?><p class="muted">Wieder öffnen kann nur der Admin.</p><?php endif ?>
<?php else: ?>
<p>Erst abschließen, wenn die Kassenprüfer geprüft haben und der Kassenbericht <a href="abschluss.php?jahr=<?= $year ?>&amp;pdf" target="_blank">(PDF)</a> stimmt. Danach lässt sich in <?= $year ?> nichts mehr ändern<?= $year >= (int) date('Y') ? ' – auch keine Buchung mehr hinzufügen, das Jahr läuft noch' : '' ?>.</p>
<form method="post"><?= $token ?><p class="actions"><button type="submit" name="action" value="close" class="cta" onclick="return confirm('Jahr <?= $year ?> abschließen?')">Abschließen</button><a href="index.php?jahr=<?= $year ?>">Abbrechen</a></p></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php';
    exit;
}

$sum = ks_summary($year);
$fees = [];
$q = $db->prepare('SELECT status, COUNT(*), COALESCE(SUM(amount), 0) FROM ks_fees WHERE year = ? GROUP BY status');
$q->execute([$year]);
foreach ($q->fetchAll(PDO::FETCH_NUM) as [$st, $n, $total]) $fees[$st] = [(int) $n, (int) $total];
$q = $db->prepare('SELECT b.*, a.name AS account, c.name AS category, (SELECT COUNT(*) FROM documents d WHERE d.booking_id = b.id) AS receipts
    FROM ks_bookings b JOIN ks_accounts a ON a.id = b.account_id LEFT JOIN ks_categories c ON c.id = b.category_id WHERE YEAR(b.date) = ? ORDER BY b.date, b.nr');
$q->execute([$year]);
$bookings = $q->fetchAll();
$eur = fn(int $c, bool $sign = false) => str_replace("\u{2212}", "-", ks_eur($c, $sign)); // das Minuszeichen kennt die PDF-Schrift (Windows-1252) nicht

$pdf = new Pdf();
$pdf->addPage();
$l = 20; $w = 170;
$page = 1;
$foot = function () use ($pdf, $l, $w, $year, &$page, $closed) {
    $pdf->line($l, 280, $l + $w, 280, .2, .7);
    $pdf->text($l, 284, "Freiwillige Feuerwehr Mariakirchen · Kassenbericht $year · " . ($closed ? 'Jahr abgeschlossen' : 'Jahr nicht abgeschlossen (Stand ' . date('d.m.Y') . ')') . ' · erstellt am ' . date('d.m.Y, H:i') . ' Uhr', 7, false, 'l', .4);
    $pdf->text($l + $w, 284, "Seite $page", 7, false, 'r', .4);
};
$room = function (float $y, float $need) use ($pdf, $foot, &$page): float {
    if ($y + $need <= 268) return $y;
    $foot();
    $pdf->addPage();
    $page++;
    return 22;
};
$pdf->logo($l, 14, 50);
$pdf->text($l + $w, 20.5, "Kassenbericht $year", 11, true, 'r');
$pdf->text($l + $w, 25.6, '1. Januar bis 31. Dezember ' . $year, 9, false, 'r', .35);
$y = 44;
if (!$closed) { $pdf->text($l, $y, 'Vorläufig: das Jahr ist noch nicht abgeschlossen.', 9, true, 'l', .35); $y += 7; }

// Konten
$pdf->text($l, $y, 'Kassen- und Bankbestände', 12, true);
$y += 6.5;
$cols = [[$l, 'Konto', 'l'], [$l + 92, 'Bestand 1.1.', 'r'], [$l + 117, 'Einnahmen', 'r'], [$l + 143, 'Ausgaben', 'r'], [$l + $w, 'Bestand 31.12.', 'r']];
foreach ($cols as [$x, $label, $al]) $pdf->text($x, $y, $label, 8, false, $al, .45);
$pdf->line($l, $y + 1.5, $l + $w, $y + 1.5, .2, .6);
$y += 6;
foreach ($sum['accounts'] as $a) {
    $pdf->text($l, $y, $a['name'], 10);
    $pdf->text($l + 92, $y, $eur($a['start']), 10, false, 'r');
    $pdf->text($l + 117, $y, $eur($a['in']), 10, false, 'r');
    $pdf->text($l + 143, $y, $eur($a['out']), 10, false, 'r');
    $pdf->text($l + $w, $y, $eur($a['end']), 10, false, 'r');
    $y += 5.6;
}
$pdf->line($l, $y - 3.6, $l + $w, $y - 3.6, .2, .6);
$pdf->text($l, $y, 'Zusammen', 10, true);
$pdf->text($l + 92, $y, $eur($sum['start']), 10, true, 'r');
$pdf->text($l + $w, $y, $eur($sum['end']), 10, true, 'r');
$y += 5;
$pdf->text($l, $y, 'Einnahmen und Ausgaben je Konto einschließlich Umbuchungen zwischen den Konten.', 7.5, false, 'l', .45);

// Bereiche und Kategorien
$y = $room($y + 10, 30);
$pdf->text($l, $y, 'Einnahmen und Ausgaben', 12, true);
$y += 6.5;
$cols = [[$l, 'Kategorie', 'l'], [$l + 117, 'Einnahmen', 'r'], [$l + 143, 'Ausgaben', 'r'], [$l + $w, 'Ergebnis', 'r']];
$heads = function (float $y) use ($pdf, $cols, $l, $w) {
    foreach ($cols as [$x, $label, $al]) $pdf->text($x, $y, $label, 8, false, $al, .45);
    $pdf->line($l, $y + 1.5, $l + $w, $y + 1.5, .2, .6);
};
$heads($y);
$y += 6;
foreach (array_merge(KS_SPHERES, ['ohne' => 'Ohne Kategorie']) as $sk => $sname) {
    if (empty($sum['spheres'][$sk])) continue;
    $y = $room($y, 14);
    $pdf->text($l, $y, $sname, 9.5, true);
    $y += 5.2;
    $in = 0; $out = 0;
    foreach ($sum['spheres'][$sk] as $c) {
        $y = $room($y, 6);
        $pdf->text($l + 4, $y, $c['name'], 9.5);
        $pdf->text($l + 117, $y, $c['in'] ? $eur($c['in']) : '', 9.5, false, 'r');
        $pdf->text($l + 143, $y, $c['out'] ? $eur($c['out']) : '', 9.5, false, 'r');
        $pdf->text($l + $w, $y, $eur($c['in'] + $c['out']), 9.5, false, 'r');
        $in += $c['in']; $out += $c['out'];
        $y += 5;
    }
    $pdf->line($l + 100, $y - 3.4, $l + $w, $y - 3.4, .15, .75);
    $pdf->text($l + 4, $y, "Summe $sname", 9, false, 'l', .35);
    $pdf->text($l + 117, $y, $eur($in), 9, true, 'r');
    $pdf->text($l + 143, $y, $eur($out), 9, true, 'r');
    $pdf->text($l + $w, $y, $eur($in + $out), 9, true, 'r');
    $y += 7;
}
$y = $room($y, 10);
$pdf->line($l, $y - 4, $l + $w, $y - 4, .3);
$pdf->text($l, $y, 'Gesamt', 10.5, true);
$pdf->text($l + 117, $y, $eur($sum['in']), 10.5, true, 'r');
$pdf->text($l + 143, $y, $eur($sum['out']), 10.5, true, 'r');
$pdf->text($l + $w, $y, $eur($sum['in'] + $sum['out']), 10.5, true, 'r');
$y += 5;
if ($sum['start'] + $sum['in'] + $sum['out'] !== $sum['end']) {
    $pdf->text($l, $y, 'Achtung: Anfangsbestand + Ergebnis ergibt nicht den Endbestand (Umbuchungen prüfen, ein Konto begann im Jahr).', 8, true, 'l', .2);
    $y += 5;
}

// Beiträge
if ($fees) {
    $y = $room($y + 6, 14);
    $pdf->text($l, $y, "Mitgliedsbeiträge $year", 10.5, true);
    $y += 5.4;
    $parts = ['Soll ' . $eur(array_sum(array_column($fees, 1))) . ' (' . array_sum(array_column($fees, 0)) . ')'];
    foreach (KS_FEE_STATUS as $st => $label) if (isset($fees[$st])) $parts[] = mb_strtolower($label) . ' ' . $eur($fees[$st][1]) . " ({$fees[$st][0]})";
    $pdf->text($l, $y, implode(' · ', $parts), 9.5);
    $y += 3;
}

// Unterschriften, auf Seite 1, wenn sie noch passen
$y = $room(max($y + 10, 226), 42);
$noReceipt = count(array_filter($bookings, fn($b) => !$b['transfer_id'] && !$b['receipts']));
$pdf->text($l, $y, count($bookings) . " Buchungen im Kassenbuch (Anlage)" . ($noReceipt ? ", davon $noReceipt ohne abgelegten Beleg" : ', alle mit Beleg oder Umbuchung') . '.', 9, false, 'l', .3);
$y += 5.5;
$pdf->paragraph($l, $y, $w, 'Die Kasse wurde geprüft. Die Buchungen stimmen mit den Belegen und den Kontoauszügen überein; die Bestände wurden festgestellt.', 9);
$y += 16;
foreach ([[$l, 'Ort, Datum'], [$l + 92, 'Kassier/in']] as [$x, $label]) { $pdf->line($x, $y, $x + 78, $y, .3); $pdf->text($x, $y + 4.5, $label, 8, false, 'l', .45); }
$y += 15;
foreach ([[$l, 'Kassenprüfer/in'], [$l + 92, 'Kassenprüfer/in']] as [$x, $label]) { $pdf->line($x, $y, $x + 78, $y, .3); $pdf->text($x, $y + 4.5, $label, 8, false, 'l', .45); }
$foot();

// Anlage: Kassenbuch
$pdf->addPage();
$page++;
$y = 22;
$pdf->text($l, $y, "Kassenbuch $year", 12, true);
$y += 7;
$cols = [[$l, 'Beleg', 'l'], [$l + 17, 'Datum', 'l'], [$l + 35, 'Konto', 'l'], [$l + 62, 'Kategorie / Gegenseite / Text', 'l'], [$l + $w, 'Betrag', 'r']];
$bookHead = function (float $y) use ($pdf, $cols, $l, $w) {
    foreach ($cols as [$x, $label, $al]) $pdf->text($x, $y, $label, 7.5, false, $al, .45);
    $pdf->line($l, $y + 1.5, $l + $w, $y + 1.5, .2, .6);
};
$bookHead($y);
$y += 5.5;
$cut = function (string $s, float $width, float $size) use ($pdf) {
    while ($s !== '' && $pdf->width($s, $size) > $width) $s = rtrim(mb_substr($s, 0, -2)) . '…';
    return $s;
};
foreach ($bookings as $b) {
    if ($y > 268) { $foot(); $pdf->addPage(); $page++; $y = 22; $bookHead($y); $y += 5.5; }
    $pdf->text($l, $y, ks_nr($b) . ($b['transfer_id'] || $b['receipts'] ? '' : ' *'), 8);
    $pdf->text($l + 17, $y, date('d.m.Y', strtotime($b['date'])), 8);
    $pdf->text($l + 35, $y, $cut($b['account'], 25, 8), 8);
    $line = implode(' · ', array_filter([$b['transfer_id'] ? 'Umbuchung' : ($b['category'] ?? 'ohne Kategorie'), $b['counterparty'], $b['text']]));
    $pdf->text($l + 62, $y, $cut($line, 82, 8), 8);
    $pdf->text($l + $w, $y, $eur((int) $b["amount"], true), 8, false, "r");
    $y += 4.3;
}
if (!$bookings) $pdf->text($l, $y, 'Keine Buchungen.', 9, false, 'l', .45);
elseif ($noReceipt) { $y += 2; $pdf->text($l, min($y, 272), '* ohne abgelegten Beleg', 7, false, 'l', .45); }
$foot();
$pdf->output("Kassenbericht-$year.pdf");
