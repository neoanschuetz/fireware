<?php
// Mitgliedsbeiträge als Explorer: links die Jahre mit Offen/Bezahlt/Erlassen und den Lastschrift-Läufen, in der Mitte die Beiträge,
// rechts das Mitglied mit Zahlungsdaten (IBAN, Mandat) und allen Beiträgen. ?jahr=, ?status=offen|bezahlt|erlassen, ?laeufe, ?lauf=, ?person=, ?q=.
// Beiträge anlegen und bezahlen (beitrag.php), Zahlungsdaten (zahlung.php), SEPA-Lastschrift (lastschrift.php), offene als CSV (export.php).
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
$db = db();
$years = ks_years();
$year = in_array((int) ($_GET['jahr'] ?? 0), $years, true) ? (int) $_GET['jahr'] : (int) date('Y');
$status = isset(KS_FEE_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : null;
$runsView = isset($_GET['laeufe']) || isset($_GET['lauf']);
$search = trim((string) ($_GET['q'] ?? ''));
$personId = (int) ($_GET['person'] ?? 0);
$person = $personId ? mb_person($personId) : null;
if ($personId && !$person) {
    // Ohne Recht auf die Kartei sieht die Kasse ihre Mitglieder trotzdem (nur Name und Mitgliedschaft)
    $q = $db->prepare('SELECT * FROM mb_people WHERE id = ?');
    $q->execute([$personId]);
    $person = $q->fetch() ?: null;
}

$q = $db->prepare('SELECT status, COUNT(*), COALESCE(SUM(amount), 0) FROM ks_fees WHERE year = ? GROUP BY status');
$q->execute([$year]);
$stats = [];
foreach ($q->fetchAll(PDO::FETCH_NUM) as [$st, $n, $sum]) $stats[$st] = [(int) $n, (int) $sum];
$where = ['f.year = ?'];
$args = [$year];
if ($status) { $where[] = 'f.status = ?'; $args[] = $status; }
if ($search !== '') { $where[] = "CONCAT(p.first_name, ' ', p.last_name, ' ', p.last_name) LIKE ?"; $args[] = "%$search%"; }
$q = $db->prepare("SELECT f.*, p.first_name, p.last_name, p.club_kind, m.method, m.iban, m.mandate_ref, m.mandate_date FROM ks_fees f JOIN mb_people p ON p.id = f.person_id
    LEFT JOIN ks_members m ON m.person_id = f.person_id WHERE " . implode(' AND ', $where) . ' ORDER BY p.last_name, p.first_name');
$q->execute($args);
$fees = $q->fetchAll();
$q = $db->prepare('SELECT r.*, u.name AS user_name FROM ks_sepa_runs r LEFT JOIN users u ON u.id = r.created_by WHERE r.year = ? ORDER BY r.created_at DESC');
$q->execute([$year]);
$runs = $q->fetchAll();
$run = isset($_GET['lauf']) ? (array_values(array_filter($runs, fn($r) => (int) $r['id'] === (int) $_GET['lauf']))[0] ?? null) : null;
[$missingCount] = ks_fee_run($year, true);
$flash = ks_flash();
$title = $person ? mb_name($person) : 'Mitgliedsbeiträge';
$bare = true;
require __DIR__ . '/../../../admin.php';

$write = ks_write();
$link = fn(array $p = []) => 'beitraege.php?' . http_build_query(array_filter($p + ['jahr' => $year, 'status' => $status, 'q' => $search !== '' ? $search : null], fn($v) => $v !== null && $v !== ''));
$tools = [];
if ($write && $missingCount) $tools[] = ['plus', "Beiträge $year anlegen ($missingCount)", "beitrag.php?anlegen=$year", false, true];
if ($write) $tools[] = ['bank', 'SEPA-Lastschrift', "lastschrift.php?jahr=$year", false, true];
if ($write) $tools[] = ['install', 'Offene (CSV)', "export.php?beitraege=$year&status=offen"];
$detail = null;
$feeLabel = fn(array $f) => KS_FEE_STATUS[$f['status']] . ($f['status'] === 'bezahlt' && $f['paid_on'] ? ' am ' . mb_date($f['paid_on']) . ($f['run_id'] ? ' (Lastschrift)' : '') : '');

if ($person) {
    $m = ks_member($personId);
    if ($write) $tools[] = ['edit', 'Zahlungsdaten', "zahlung.php?person=$personId", false, true];
    $q = $db->prepare('SELECT f.*, b.nr, b.date AS booking_date FROM ks_fees f LEFT JOIN ks_bookings b ON b.id = f.booking_id WHERE f.person_id = ? ORDER BY f.year DESC');
    $q->execute([$personId]);
    $history = $q->fetchAll();
    $feeNow = array_values(array_filter($history, fn($f) => (int) $f['year'] === $year))[0] ?? null;
    if ($write && $feeNow) $tools[] = ['check', $feeNow['status'] === 'offen' ? 'Bezahlt / erlassen' : 'Beitrag ' . $year, "beitrag.php?id={$feeNow['id']}", false, true];
    $amount = ks_fee_amount(['fee' => $m['fee'], 'club_kind' => $person['club_kind']]);
    $mandateOk = $m['method'] !== 'lastschrift' || (ks_iban_ok($m['iban']) && $m['mandate_ref'] !== '' && $m['mandate_date']);
    $html = '<dl><dt>Mitglied</dt><dd>' . $h(MB_CLUB[$person['club_kind']] ?? 'kein Vereinsmitglied') . ($person['club_until'] ? ' (ausgetreten ' . mb_date($person['club_until']) . ')' : '') . '</dd>'
        . ($person['club_since'] ? '<dt>Eingetreten</dt><dd>' . mb_date($person['club_since']) . '</dd>' : '')
        . '<dt>Jahresbeitrag</dt><dd>' . ks_eur($amount) . ($m['fee'] !== null ? ' (eigener Betrag)' : ' (Satz der Mitgliedsart)') . '</dd>'
        . '<dt>Zahlt per</dt><dd>' . $h(KS_METHODS[$m['method']]) . '</dd>';
    if ($m['method'] === 'lastschrift' || $m['iban'] !== '') {
        $html .= '<dt>IBAN</dt><dd>' . ($m['iban'] !== '' ? $h(ks_iban_show($m['iban'])) . (ks_iban_ok($m['iban']) ? '' : ' <strong class="ks-warn">ungültig</strong>') : '–') . '</dd>'
            . ($m['holder'] !== '' ? '<dt>Kontoinhaber</dt><dd>' . $h($m['holder']) . '</dd>' : '')
            . '<dt>Mandat</dt><dd>' . ($m['mandate_ref'] !== '' ? $h($m['mandate_ref']) . ($m['mandate_date'] ? ' vom ' . mb_date($m['mandate_date']) : '') : '–')
            . ($m['first_used'] ? '<br><small class="muted">erste Lastschrift ' . mb_date($m['first_used']) . '</small>' : '') . '</dd>';
    }
    if ($m['note'] !== '') $html .= '<dt>Notiz</dt><dd>' . $h($m['note']) . '</dd>';
    $html .= '</dl>';
    if (!$mandateOk) $html .= '<p class="hint overdue">Für die Lastschrift fehlt ' . (!ks_iban_ok($m['iban']) ? 'eine gültige IBAN' : 'das Mandat (Referenz und Datum der Unterschrift)') . '.</p>';
    $html .= '<h2>Beiträge</h2>' . ($history ? '<table class="log-table"><tr><th>Jahr</th><th class="num">Betrag</th><th>Stand</th></tr>' . implode('', array_map(fn($f) => '<tr><td>' . ($write
            ? '<a data-dialog href="beitrag.php?id=' . $f['id'] . '">' . $f['year'] . '</a>' : $f['year']) . '</td><td class="num">' . ks_eur((int) $f['amount']) . '</td><td>'
        . $h($feeLabel($f)) . ($f['booking_id'] ? ' · <a href="index.php?id=' . $f['booking_id'] . '">Buchung</a>' : '') . ($f['note'] !== '' ? '<br><small class="muted">' . $h($f['note']) . '</small>' : '') . '</td></tr>', $history)) . '</table>'
        : '<p class="muted">Noch keine Beiträge.</p>');
    if (auth_can(MB_ANY)) $html .= '<p><a class="more" href="../mitglieder/liste.php?id=' . $personId . '">Akte in der Kartei</a></p>';
    $detail = ['title' => mb_name($person), 'back' => $link(), 'html' => $html];
} elseif ($run) {
    $q = $db->prepare("SELECT f.amount, CONCAT(p.last_name, ', ', p.first_name) AS name, f.person_id, f.status FROM ks_fees f JOIN mb_people p ON p.id = f.person_id WHERE f.run_id = ? ORDER BY p.last_name, p.first_name");
    $q->execute([$run['id']]);
    $members = $q->fetchAll();
    if ($write) $tools[] = ['install', 'SEPA-Datei', "lastschrift.php?lauf={$run['id']}&xml"];
    $html = '<dl><dt>Einzug am</dt><dd>' . mb_date($run['collect_date']) . '</dd><dt>Lastschriften</dt><dd>' . (int) $run['count'] . '</dd><dt>Summe</dt><dd>' . ks_eur((int) $run['total']) . '</dd>'
        . '<dt>Erzeugt</dt><dd>' . date('d.m.Y, H:i', strtotime($run['created_at'])) . ' Uhr' . ($run['user_name'] ? ', ' . $h($run['user_name']) : '') . '</dd>'
        . '<dt>Buchung</dt><dd>' . ($run['booking_id'] ? '<a href="index.php?id=' . $run['booking_id'] . '">Sammelbuchung</a>' : 'gelöscht') . '</dd></dl>'
        . '<p class="muted">Die Datei im Online-Banking unter „SEPA-Lastschrift“ bzw. „Datei hochladen“ einreichen. Geht eine Lastschrift zurück: beim Mitglied den Beitrag öffnen › Rücklastschrift.</p>'
        . '<h2>Mitglieder (' . count($members) . ')</h2><ul class="mini">' . implode('', array_map(fn($r) => '<li><a href="' . $link(['person' => $r['person_id']]) . '">' . $h($r['name']) . '</a><span>'
        . ks_eur((int) $r['amount']) . '</span></li>', $members)) . '</ul>';
    $detail = ['title' => 'Lastschrift ' . mb_date($run['collect_date']), 'back' => $link(['laeufe' => 1]), 'html' => $html];
}
if ($write) $tools[] = ['settings', 'Beitragssätze', 'einrichtung.php?bereich=beitraege'];

$children = [];
foreach (KS_FEE_STATUS as $st => $label) $children[] = [$label, "beitraege.php?jahr=$year&status=$st", $st === 'offen' ? 'clock' : ($st === 'bezahlt' ? 'check' : 'archive'),
    'count' => ($stats[$st][0] ?? 0) . ' · ' . ks_eur($stats[$st][1] ?? 0), 'current' => $status === $st && !$runsView && $search === ''];
$children[] = ['Lastschrift-Läufe', "beitraege.php?jahr=$year&laeufe", 'bank', 'count' => count($runs), 'current' => $runsView && !$run, 'sep' => true];
$treeItems = array_map(fn($y) => [(string) $y, "beitraege.php?jahr=$y", 'calendar', 'current' => $y === $year && !$status && !$runsView && $search === '', 'children' => $y === $year ? $children : []], $years);

if ($runsView) {
    $listTitle = "Lastschrift-Läufe $year";
    $items = array_map(fn($r) => ['Einzug ' . mb_date($r['collect_date']), "beitraege.php?jahr=$year&lauf={$r['id']}", 'bank', 'sub' => $r['count'] . ' Lastschriften',
        'meta' => ks_eur((int) $r['total']), 'selected' => $run && (int) $run['id'] === (int) $r['id']], $runs);
    $empty = 'Noch keine Lastschrift in diesem Jahr.';
} else {
    $total = array_sum(array_map(fn($f) => (int) $f['amount'], $fees));
    $listTitle = ($search !== '' ? "Suche „{$search}“ " : ($status ? KS_FEE_STATUS[$status] . ' ' : 'Beiträge ')) . $year . ($fees ? ' · ' . count($fees) . ' · ' . ks_eur($total) : '');
    $items = array_map(fn($f) => [mb_name($f, true), $link(['person' => $f['person_id']]), null,
        'sub' => implode(' · ', array_filter([MB_CLUB[$f['club_kind']] ?? 'ausgetreten', KS_METHODS[$f['method'] ?? 'ueberweisung'],
            ($f['method'] ?? '') === 'lastschrift' && (!ks_iban_ok((string) $f['iban']) || $f['mandate_ref'] === '' || !$f['mandate_date']) ? 'Mandat unvollständig' : null])),
        'meta' => ks_eur((int) $f['amount']) . ' · ' . KS_FEE_STATUS[$f['status']], 'dot' => ['offen' => 'mangel', 'bezahlt' => 'ok', 'erlassen' => 'ausgemustert'][$f['status']],
        'dotTitle' => $feeLabel($f), 'selected' => $personId === (int) $f['person_id']], $fees);
    $empty = $stats ? 'Keine Beiträge in dieser Auswahl.' : "Für $year sind noch keine Beiträge angelegt." . ($write && $missingCount ? ' Werkzeugleiste › „Beiträge anlegen“.' : '');
}
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'search' => ['action' => 'beitraege.php', 'value' => $search, 'placeholder' => 'Mitglied suchen', 'keep' => ['jahr' => $year]],
    'flash' => $flash,
    'tree' => ['label' => 'Jahre', 'items' => $treeItems],
    'list' => ['label' => 'Beiträge', 'title' => $listTitle, 'back' => $link(['baum' => 1]), 'items' => $items, 'empty' => $empty],
    'detail' => $detail,
    'detailEmpty' => 'Mitglied wählen.',
    'pane' => $detail ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
