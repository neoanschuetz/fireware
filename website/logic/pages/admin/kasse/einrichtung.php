<?php
// Einrichtung der Kasse als Explorer: links die Bereiche Konten, Kategorien, Beitragssätze, Lastschrift; in der Mitte die Einträge,
// rechts das Datenblatt. ?bereich=konten|kategorien|beitraege|sepa, ?konto=…, ?kategorie=…
// Ändern als Fenster: konto.php, kategorie.php, vorgaben.php (Beitragssätze, Lastschrift). Ansehen mit Lesen, ändern mit Schreiben.
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
$db = db();
$set = ks_settings();
$accounts = ks_accounts(true);
$cats = ks_categories();
$area = in_array($_GET['bereich'] ?? '', ['konten', 'kategorien', 'beitraege', 'sepa'], true) ? $_GET['bereich']
    : (isset($_GET['kategorie']) ? 'kategorien' : 'konten');
$selAcc = $accounts[(int) ($_GET['konto'] ?? 0)] ?? null;
$selCat = $cats[(int) ($_GET['kategorie'] ?? 0)] ?? null;
$catUse = array_map('intval', $db->query('SELECT category_id, COUNT(*) FROM ks_bookings WHERE category_id IS NOT NULL GROUP BY category_id')->fetchAll(PDO::FETCH_KEY_PAIR));
$missing = ks_sepa_missing();
$flash = ks_flash();
$title = 'Kasse: Konten und Einstellungen';
$bare = true;
require __DIR__ . '/../../../admin.php';

$write = ks_write();
$tools = [];
$detail = null;
$dl = fn(array $rows) => '<dl>' . implode('', array_map(fn($k, $v) => '<dt>' . $h($k) . '</dt><dd>' . $v . '</dd>', array_keys($rows), $rows)) . '</dl>';

if ($area === 'konten') {
    if ($write) $tools[] = ['plus', 'Neues Konto', 'konto.php?neu'];
    $items = array_map(fn($a) => [$a['name'], "einrichtung.php?bereich=konten&konto={$a['id']}", $a['kind'] === 'bar' ? 'wallet' : 'bank',
        'sub' => $a['archived'] ? 'archiviert' : ($a['iban'] !== '' ? substr(ks_iban_format($a['iban']), 0, 9) . ' …' : KS_KINDS[$a['kind']]),
        'meta' => ks_eur(ks_balance($a)), 'class' => $a['archived'] ? 'void' : '', 'selected' => $selAcc && (int) $selAcc['id'] === (int) $a['id']], $accounts);
    if ($selAcc) {
        if ($write) $tools[] = ['edit', 'Bearbeiten', "konto.php?id={$selAcc['id']}", false, true];
        $n = (int) $db->query('SELECT COUNT(*) FROM ks_bookings WHERE account_id = ' . (int) $selAcc['id'])->fetchColumn();
        $detail = ['title' => $selAcc['name'], 'back' => 'einrichtung.php?bereich=konten', 'html' => '<p class="ks-big">' . ks_eur(ks_balance($selAcc)) . '</p>' . $dl(array_filter([
            'Art' => $h(KS_KINDS[$selAcc['kind']]) . ($selAcc['archived'] ? ' (archiviert)' : ''),
            'IBAN' => $selAcc['iban'] !== '' ? $h(ks_iban_format($selAcc['iban'])) : null,
            'BIC' => $selAcc['bic'] !== '' ? $h($selAcc['bic']) : null,
            'Geführt ab' => mb_date($selAcc['start_date']),
            'Anfangsbestand' => ks_eur((int) $selAcc['start_balance']),
            'Buchungen' => $n . ' · <a href="index.php?konto=' . $selAcc['id'] . '">im Kassenbuch</a>',
            'Lastschrift' => (int) $set['ks_creditor_account'] === (int) $selAcc['id'] ? 'Beiträge werden hierhin eingezogen' : null,
        ]))];
    }
    $listTitle = 'Konten';
    $empty = 'Noch kein Konto. Die Barkasse und das Bankkonto mit Anfangsbestand anlegen.';
} elseif ($area === 'kategorien') {
    if ($write) $tools[] = ['plus', 'Neue Kategorie', 'kategorie.php?neu'];
    $items = array_map(fn($c) => [$c['name'], "einrichtung.php?bereich=kategorien&kategorie={$c['id']}", 'folder', 'sub' => KS_SPHERES[$c['sphere']],
        'meta' => (string) ($catUse[$c['id']] ?? 0), 'selected' => $selCat && (int) $selCat['id'] === (int) $c['id']], $cats);
    if ($selCat) {
        if ($write) $tools[] = ['edit', 'Bearbeiten', "kategorie.php?id={$selCat['id']}", false, true];
        $q = $db->prepare('SELECT COALESCE(SUM(CASE WHEN amount > 0 THEN amount END), 0), COALESCE(SUM(CASE WHEN amount < 0 THEN amount END), 0) FROM ks_bookings WHERE category_id = ? AND YEAR(date) = ?');
        $q->execute([$selCat['id'], (int) date('Y')]);
        [$in, $out] = array_map('intval', $q->fetch(PDO::FETCH_NUM));
        $detail = ['title' => $selCat['name'], 'back' => 'einrichtung.php?bereich=kategorien', 'html' => $dl([
            'Bereich' => $h(KS_SPHERES[$selCat['sphere']]),
            'Buchungen' => ($catUse[$selCat['id']] ?? 0) . ' · <a href="index.php?kategorie=' . $selCat['id'] . '">im Kassenbuch</a>',
            'Einnahmen ' . date('Y') => ks_eur($in),
            'Ausgaben ' . date('Y') => ks_eur($out),
        ]) . (in_array((int) $selCat['id'], KS_FIXED_CATEGORIES, true) ? '<p class="muted">Braucht die Kasse für die Beiträge; umbenennen geht, löschen nicht.</p>' : '')];
    }
    $listTitle = 'Kategorien';
    $empty = 'Keine Kategorien.';
} elseif ($area === 'beitraege') {
    if ($write) $tools[] = ['edit', 'Bearbeiten', 'vorgaben.php?teil=beitraege', false, true];
    $items = array_map(fn($k, $label) => [$label, 'einrichtung.php?bereich=beitraege', 'users', 'meta' => ks_eur((int) $set["ks_fee_$k"]) . ' / Jahr'], array_keys(MB_CLUB), MB_CLUB);
    $detail = ['title' => 'Beitragssätze', 'back' => 'einrichtung.php?bereich=beitraege', 'html' => $dl(array_combine(MB_CLUB, array_map(fn($k) => ks_eur((int) $set["ks_fee_$k"]), array_keys(MB_CLUB)))
        + ['Verwendungszweck' => $h(str_replace('{jahr}', date('Y'), $set['ks_fee_text']))])
        . '<p class="muted">Gilt für Beiträge, die danach angelegt werden. Ein eigener Betrag in den Zahlungsdaten des Mitglieds geht vor; 0 € = beitragsfrei.</p>'];
    $listTitle = 'Beitragssätze';
    $empty = '';
} else {
    if ($write) $tools[] = ['edit', 'Bearbeiten', 'vorgaben.php?teil=sepa', false, true];
    $acc = $accounts[(int) $set['ks_creditor_account']] ?? null;
    $cidOk = ks_creditor_id_ok($set['ks_creditor_id']);
    $items = [
        ['Zahlungsempfänger', 'einrichtung.php?bereich=sepa', 'account', 'meta' => $set['ks_creditor_name'] !== '' ? $set['ks_creditor_name'] : 'fehlt', 'dot' => $set['ks_creditor_name'] !== '' ? 'ok' : 'mangel'],
        ['Gläubiger-ID', 'einrichtung.php?bereich=sepa', 'key', 'meta' => $set['ks_creditor_id'] !== '' ? $set['ks_creditor_id'] : 'fehlt', 'dot' => $cidOk ? 'ok' : 'mangel'],
        ['Einzug auf', 'einrichtung.php?bereich=sepa', 'bank', 'meta' => $acc['name'] ?? 'fehlt', 'dot' => $acc && ks_iban_ok($acc['iban']) ? 'ok' : 'mangel'],
    ];
    $detail = ['title' => 'SEPA-Lastschrift', 'back' => 'einrichtung.php?bereich=sepa', 'html' => ($missing ? '<p class="hint overdue">Fehlt noch: ' . $h(implode(', ', $missing)) . '.</p>' : '<p class="hint">Bereit für die Lastschrift.</p>')
        . $dl(['Zahlungsempfänger' => $h($set['ks_creditor_name'] ?: '–'), 'Gläubiger-ID' => $h($set['ks_creditor_id'] ?: '–') . ($set['ks_creditor_id'] !== '' && !$cidOk ? ' <strong class="ks-warn">Prüfziffer falsch</strong>' : ''),
            'Einzug auf' => $acc ? $h($acc['name']) . ($acc['iban'] !== '' ? '<br><small class="muted">' . $h(ks_iban_format($acc['iban'])) . '</small>' : ' <strong class="ks-warn">ohne IBAN</strong>') : '–'])
        . '<p class="muted">Die Gläubiger-ID vergibt die Deutsche Bundesbank (online, kostenlos); die Bank muss das Lastschriftverfahren für das Konto freischalten.</p>'];
    $listTitle = 'SEPA-Lastschrift';
    $empty = '';
}

$treeItems = [
    ['Konten', 'einrichtung.php?bereich=konten', 'bank', 'count' => count(array_filter($accounts, fn($a) => !$a['archived'])), 'current' => $area === 'konten'],
    ['Kategorien', 'einrichtung.php?bereich=kategorien', 'folder', 'count' => count($cats), 'current' => $area === 'kategorien'],
    ['Beitragssätze', 'einrichtung.php?bereich=beitraege', 'users', 'count' => ks_eur((int) $set['ks_fee_aktiv']), 'current' => $area === 'beitraege'],
    ['SEPA-Lastschrift', 'einrichtung.php?bereich=sepa', 'send', 'count' => $missing ? 'unvollständig' : 'bereit', 'current' => $area === 'sepa'],
];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Einstellungen', 'items' => $treeItems],
    'list' => ['label' => $listTitle, 'title' => $listTitle, 'back' => 'einrichtung.php?baum', 'items' => $items, 'empty' => $empty],
    'detail' => $detail,
    'detailEmpty' => $area === 'konten' ? 'Konto wählen.' : 'Kategorie wählen.',
    'pane' => isset($_GET['baum']) ? 'tree' : ($selAcc || $selCat || (in_array($area, ['beitraege', 'sepa'], true) && isset($_GET['bereich'])) ? 'detail' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
