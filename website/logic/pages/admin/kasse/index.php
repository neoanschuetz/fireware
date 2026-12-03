<?php
// Das Kassenbuch als Explorer: links Jahre, darunter Konten (Bestand), „Ohne Beleg“ und Kategorien; in der Mitte die Buchungen,
// rechts die gewählte mit Belegen (Dokumente) und bezahltem Beitrag. ?jahr=, ?konto=, ?kategorie=, ?beleg=ohne, ?q=, ?id=.
// Buchen, Umbuchen und Belege als Fenster (buchung.php), Jahresabschluss als PDF (abschluss.php), Export als CSV (export.php).
require __DIR__ . '/../../../kasse.php';
require __DIR__ . '/../../../dokumente.php';
$user = ks_page('../../login.php');
$db = db();
$accounts = ks_accounts(true);
$cats = ks_categories();
$years = ks_years();
$sel = isset($_GET['id']) ? ks_booking((int) $_GET['id']) : null;
$year = in_array((int) ($_GET['jahr'] ?? 0), $years, true) ? (int) $_GET['jahr'] : ($sel ? (int) substr($sel['date'], 0, 4) : (int) date('Y'));
$filter = ['year' => $year, 'account' => isset($accounts[(int) ($_GET['konto'] ?? 0)]) ? (int) $_GET['konto'] : null,
    'category' => isset($cats[(int) ($_GET['kategorie'] ?? 0)]) ? (int) $_GET['kategorie'] : null,
    'receipt' => ($_GET['beleg'] ?? '') === 'ohne' ? 'ohne' : '', 'q' => trim((string) ($_GET['q'] ?? ''))];
$list = ks_bookings($filter);
$link = fn(array $p = []) => 'index.php?' . http_build_query(array_filter($p + ['jahr' => $year, 'konto' => $filter['account'], 'kategorie' => $filter['category'],
    'beleg' => $filter['receipt'] ?: null, 'q' => $filter['q'] !== '' ? $filter['q'] : null], fn($v) => $v !== null && $v !== ''));
$counts = array_map('intval', $db->query('SELECT YEAR(date), COUNT(*) FROM ks_bookings GROUP BY YEAR(date)')->fetchAll(PDO::FETCH_KEY_PAIR));
$q = $db->prepare('SELECT category_id, COUNT(*) FROM ks_bookings WHERE YEAR(date) = ? AND category_id IS NOT NULL GROUP BY category_id');
$q->execute([$year]);
$catCounts = array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR));
$q = $db->prepare('SELECT COUNT(*) FROM ks_bookings b WHERE YEAR(b.date) = ? AND b.transfer_id IS NULL AND NOT EXISTS (SELECT 1 FROM documents d WHERE d.booking_id = b.id)');
$q->execute([$year]);
$noReceipt = (int) $q->fetchColumn();
$flash = ks_flash();
$title = $sel ? 'Beleg ' . ks_nr($sel) : 'Kassenbuch';
$bare = true;
require __DIR__ . '/../../../admin.php';

$write = ks_write();
$closed = ks_closed($year);
$yearEnd = $year < (int) date('Y') ? "$year-12-31" : null;
$tools = [];
if ($write && $accounts) {
    $tools[] = ['plus', 'Neue Buchung', 'buchung.php?neu' . ($filter['account'] ? "&konto={$filter['account']}" : '')];
    if (count(array_filter($accounts, fn($a) => !$a['archived'])) > 1) $tools[] = ['swap', 'Umbuchung', 'buchung.php?neu&umbuchung'];
    $tools[] = ['upload', 'Kontoauszug einlesen', 'kontoauszug.php'];
}
$detail = null;
if ($sel) {
    $id = (int) $sel['id'];
    $selClosed = ks_closed((int) substr($sel['date'], 0, 4));
    if ($write && !$selClosed) $tools[] = ['edit', 'Bearbeiten', "buchung.php?id=$id", false, true];
    if (dc_can_edit('buchung', $id) && !$sel['transfer_id']) $tools[] = ['plus', 'Beleg', "../dokumente/bearbeiten.php?neu&buchung=$id&zurueck=buchung", false, true];
    $fee = $db->query('SELECT f.*, r.collect_date FROM ks_fees f LEFT JOIN ks_sepa_runs r ON r.id = f.run_id WHERE f.booking_id = ' . $id . ' ORDER BY f.year')->fetchAll();
    $html = '<p class="ks-big ' . ($sel['amount'] < 0 ? 'out' : 'in') . '">' . ks_eur((int) $sel['amount'], true) . '</p>'
        . '<dl><dt>Beleg-Nr.</dt><dd>' . ks_nr($sel) . '</dd><dt>Datum</dt><dd>' . mb_date($sel['date']) . '</dd>'
        . '<dt>Konto</dt><dd>' . $h($sel['account']) . '</dd>'
        . ($sel['transfer_id'] ? '<dt>Umbuchung</dt><dd>' . ($sel['amount'] < 0 ? 'an ' : 'von ') . $h($sel['other_account'] ?? '?') . '</dd>'
            : '<dt>Kategorie</dt><dd>' . $h($sel['category'] ?? '– ohne –') . ($sel['category_id'] ? ' <small class="muted">' . $h(KS_SPHERES[$cats[$sel['category_id']]['sphere']] ?? '') . '</small>' : '') . '</dd>')
        . ($sel['counterparty'] !== '' ? '<dt>' . ($sel['amount'] < 0 ? 'Empfänger' : 'Von') . '</dt><dd>' . $h($sel['counterparty']) . '</dd>' : '')
        . ($sel['person_id'] ? '<dt>Mitglied</dt><dd><a href="beitraege.php?person=' . (int) $sel['person_id'] . '">' . $h($sel['person']) . '</a></dd>' : '')
        . ($sel['text'] !== '' ? '<dt>Text</dt><dd>' . $h($sel['text']) . '</dd>' : '')
        . ($sel['import_ref'] ? '<dt>Herkunft</dt><dd>aus Kontoauszug eingelesen</dd>' : '')
        . ($selClosed ? '<dt>Jahr</dt><dd>abgeschlossen, nicht mehr änderbar</dd>' : '') . '</dl>';
    if ($fee) {
        $html .= '<h2>Mitgliedsbeiträge</h2><ul class="mini">' . implode('', array_map(fn($f) => '<li><span>' . $h($f['year']) . ($f['run_id'] ? ' · Lastschrift' : '') . '</span><span>'
            . ks_eur((int) $f['amount']) . '</span></li>', $fee)) . '</ul>';
        if (count($fee) > 1 || $fee[0]['run_id']) {
            $q = $db->prepare("SELECT CONCAT(p.last_name, ', ', p.first_name) AS name, f.amount FROM ks_fees f JOIN mb_people p ON p.id = f.person_id WHERE f.booking_id = ? ORDER BY p.last_name, p.first_name");
            $q->execute([$id]);
            $paid = $q->fetchAll();
            $html .= '<details class="older"><summary>' . count($paid) . ' Beiträge in dieser Buchung</summary><ul class="mini">'
                . implode('', array_map(fn($p) => '<li><span>' . $h($p['name']) . '</span><span>' . ks_eur((int) $p['amount']) . '</span></li>', $paid)) . '</ul></details>';
        }
    }
    if (!$sel['transfer_id']) $html .= '<h2>Belege</h2>' . dc_mini(dc_list('d.booking_id = ?', [$id]), '../');
    $html .= '<p class="muted">Erfasst ' . date('d.m.Y, H:i', strtotime($sel['created_at'])) . ' Uhr</p>';
    $detail = ['title' => ks_booking_label($sel), 'back' => $link(), 'html' => $html];
}
$tools[] = ['print', 'Jahresabschluss (PDF)', "abschluss.php?jahr=$year&pdf", true];
$tools[] = ['install', 'Export (CSV)', "export.php?jahr=$year"];
if ($write) $tools[] = ['lock', $closed ? "Jahr $year abgeschlossen" : "Jahr $year abschließen", "abschluss.php?jahr=$year", false, true];

// Baum: Jahre; im gewählten Jahr Konten mit Bestand (Jahresende bzw. heute), „Ohne Beleg“, Kategorien
$children = [];
foreach ($accounts as $a) {
    if ($a['start_date'] > "$year-12-31" || ($a['archived'] && !$db->query("SELECT 1 FROM ks_bookings WHERE account_id = {$a['id']} AND YEAR(date) = $year LIMIT 1")->fetchColumn())) continue;
    $children[] = [$a['name'], $link(['konto' => $a['id'], 'kategorie' => null, 'beleg' => null, 'q' => null]), $a['kind'] === 'bar' ? 'wallet' : 'bank',
        'count' => ks_eur(ks_balance($a, $yearEnd)), 'current' => $filter['account'] === (int) $a['id'] && !$filter['category']];
}
$children[] = ['Ohne Beleg', $link(['beleg' => 'ohne', 'konto' => null, 'kategorie' => null, 'q' => null]), 'alert', 'count' => $noReceipt, 'current' => $filter['receipt'] === 'ohne', 'sep' => true];
$first = true;
foreach ($cats as $c) {
    if (empty($catCounts[$c['id']])) continue;
    $children[] = [$c['name'], $link(['kategorie' => $c['id'], 'konto' => null, 'beleg' => null, 'q' => null]), 'folder', 'count' => $catCounts[$c['id']],
        'current' => $filter['category'] === (int) $c['id'], 'sep' => $first];
    $first = false;
}
$treeItems = [];
foreach ($years as $y) $treeItems[] = [(string) $y . (ks_closed($y) ? ' (abgeschlossen)' : ''), "index.php?jahr=$y", 'calendar', 'count' => $counts[$y] ?? 0,
    'current' => $y === $year && !$filter['account'] && !$filter['category'] && !$filter['receipt'] && $filter['q'] === '', 'children' => $y === $year ? $children : []];

$heading = $filter['q'] !== '' ? "Suche „{$filter['q']}“" : ($filter['account'] ? $accounts[$filter['account']]['name'] : ($filter['category'] ? $cats[$filter['category']]['name'] : ($filter['receipt'] ? 'Ohne Beleg' : 'Alle Buchungen'))) . " $year";
$sum = array_sum(array_map(fn($b) => (int) $b['amount'], $filter['account'] ? $list : array_filter($list, fn($b) => !$b['transfer_id'])));
?>
<main class="page explorer-page">
<?= $topNav ?>
<?php if (!$accounts): ?>
<p class="hint">Noch kein Konto angelegt. <?= $write ? '<a href="einrichtung.php">Unter „Konten und Einstellungen“ die Barkasse und das Bankkonto mit Anfangsbestand anlegen.</a>' : 'Das macht, wer in der Kasse schreiben darf.' ?></p>
<?php endif ?>
<?= fw_explorer([
    'tools' => $tools,
    'search' => ['action' => 'index.php', 'value' => $filter['q'], 'placeholder' => 'Buchung suchen', 'keep' => ['jahr' => $year]],
    'flash' => $flash,
    'tree' => ['label' => 'Jahre und Konten', 'items' => $treeItems],
    'list' => ['label' => 'Buchungen', 'title' => $heading . ($list ? ' · ' . ks_eur($sum, true) : ''), 'back' => $link(['baum' => 1]),
        'items' => array_map(fn($b) => [ks_booking_label($b), $link(['id' => $b['id']]), $b['transfer_id'] ? 'swap' : null,
            'sub' => implode(' · ', array_filter([$b['transfer_id'] ? null : ($b['category'] ?? 'ohne Kategorie'), $filter['account'] ? null : $b['account'], $b['transfer_id'] || $b['receipts'] ? null : 'ohne Beleg'])),
            'meta' => date('d.m.', strtotime($b['date'])) . '  ' . ks_eur((int) $b['amount'], true), 'class' => $b['amount'] < 0 ? 'ks-out' : 'ks-in',
            'selected' => $sel && (int) $sel['id'] === (int) $b['id']], $list),
        'empty' => $filter['q'] !== '' ? 'Nichts gefunden.' : 'Keine Buchungen.'],
    'detail' => $detail,
    'detailEmpty' => 'Buchung wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
