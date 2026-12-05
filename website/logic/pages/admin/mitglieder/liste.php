<?php
// Kartei als Explorer wie die Inventur: links Filter, in der Mitte die Personen, rechts die Akte mit ihren Teilen (Reiter).
// Welche Personen, Filter und Teile jemand sieht, hängt an seinen Rechten (logic/mitglieder.php). Auf dem Handy eine Spalte.
// ?f=… Filter, ?q=… Suche, ?id=… Person, ?tab=stamm|verein|dienst
require __DIR__ . '/../../../mitglieder.php';
require_once __DIR__ . '/../../../dokumente.php';
$user = mb_page('../../login.php');
mb_reminders();
$db = db();
$filters = mb_filters();
$filter = isset($filters[$_GET['f'] ?? '']) ? $_GET['f'] : 'alle';
$q = trim((string) ($_GET['q'] ?? ''));
$person = isset($_GET['id']) ? mb_person((int) $_GET['id']) : null;
$tabs = mb_tabs($person);
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'stamm';

$sql = 'SELECT p.* FROM mb_people p WHERE ' . mb_scope() . ' AND ' . ($q !== '' ? '1' : mb_filter_sql($filter));
$args = [];
if ($q !== '') {
    $sql .= " AND CONCAT_WS(' ', p.first_name, p.last_name, p.city, p.street, p.email, p.phone, p.mobile) LIKE ?";
    $args[] = '%' . addcslashes($q, '%_\\') . '%';
}
$stmt = $db->prepare($sql . ' ORDER BY p.last_name, p.first_name');
$stmt->execute($args);
$people = $stmt->fetchAll();
$counts = [];
foreach ($filters as $k => $f) $counts[$k] = (int) $db->query('SELECT COUNT(*) FROM mb_people p WHERE ' . mb_scope() . ' AND ' . mb_filter_sql($k))->fetchColumn();
$ranks = mb_service() ? mb_ranks() : [];
$flags = mb_service() ? mb_resp_flags() : [];
$link = fn(array $extra) => 'liste.php?' . http_build_query(array_filter($extra + ['f' => $filter === 'alle' ? null : $filter, 'q' => $q !== '' ? $q : null], fn($v) => $v !== null));

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = $person ? mb_name($person) : 'Mitglieder';
$bare = true;
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$pane = $person ? 'detail' : (isset($_GET['f']) || $q !== '' || isset($_GET['inhalt']) ? 'list' : 'tree');
if (isset($_GET['baum'])) $pane = 'tree';

// Anlegen und Bearbeiten nur mit Schreibrecht auf den jeweiligen Teil der Akte (mb_tab_write)
$tools = mb_tab_write('neu') ? [['plus', 'Neue Person', 'person.php?neu']] : [];
if ($person && $tab !== 'dokumente' && mb_tab_write($tab, $person)) $tools[] = ['edit', 'Bearbeiten', "person.php?id={$person['id']}&teil=$tab"];
if ($person && auth_can_write(['personal', 'mitglieder'])) $tools[] = ['shield', 'Datenauskunft', "auskunft.php?id={$person['id']}", true];
$tools[] = ['print', 'Export', 'export.php?' . http_build_query(['f' => $filter, 'q' => $q]), true];
$respLabels = ['soon' => 'Atemschutz läuft bald ab', 'overdue' => 'Atemschutz abgelaufen', 'unfit' => 'Atemschutz: nicht geeignet'];
?>
<main class="page explorer-page">
<?= $topNav ?>
<div class="toolbar" role="toolbar" aria-label="Werkzeuge">
<?php foreach ($tools as $t): [$icon, $label, $href] = $t ?>
  <a href="<?= $h($href) ?>"<?= !empty($t[3]) ? ' target="_blank"' : '' ?> title="<?= $h($label) ?>"><?= icon($icon) ?><span><?= $h($label) ?></span></a>
<?php endforeach ?>
  <form class="find" action="liste.php" role="search"><?= icon('search') ?><input name="q" type="search" value="<?= $h($q) ?>" placeholder="Person suchen" aria-label="Person suchen"></form>
</div>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<div class="explorer" data-pane="<?= $pane ?>">

<nav class="pane tree-pane" aria-label="Filter">
  <ul>
<?php foreach ($filters as $k => [$label]): ?>
    <li<?= $k === 'ehemalig' ? ' class="sep"' : '' ?>><a href="liste.php?f=<?= $k ?>"<?= $q === '' && $k === $filter ? ' aria-current="page"' : '' ?>><?= icon($k === 'ehemalig' ? 'archive' : 'account') ?><span><?= $h($label) ?></span><small><?= $counts[$k] ?></small></a></li>
<?php endforeach ?>
  </ul>
</nav>

<section class="pane list-pane" aria-label="Personen">
  <header class="pane-head">
    <a class="back" href="liste.php?baum"><?= icon('back') ?><span>Filter</span></a>
    <h1><?= $h($q !== '' ? "Suche „{$q}“" : $filters[$filter][0]) ?></h1>
  </header>
  <ul class="entries">
<?php foreach ($people as $p): ?>
    <li<?= $person && $person['id'] === $p['id'] ? ' class="selected"' : '' ?>><a href="<?= $h($link(['id' => $p['id'], 'tab' => $tab !== 'stamm' ? $tab : null])) ?>">
<?php if (isset($flags[$p['id']])): ?>      <i class="dot <?= $flags[$p['id']] === 'soon' ? 'mangel' : 'defekt' ?>" role="img" aria-label="<?= $respLabels[$flags[$p['id']]] ?>" title="<?= $respLabels[$flags[$p['id']]] ?>"></i>
<?php endif ?>
      <span><?= $h(mb_name($p, true)) ?><?= $q !== '' || $filter === 'alle' || $filter === 'ehemalig' ? ' <small>' . $h(implode(', ', array_filter([MB_DIVISIONS[$p['division']] ?? '', mb_club() ? MB_CLUB[$p['club_kind']] ?? '' : '']))) . '</small>' : '' ?></span><small><?= $h($ranks[$p['id']] ?? '') ?></small></a></li>
<?php endforeach ?>
  </ul>
<?php if (!$people): ?><p class="muted empty"><?= $q !== '' ? 'Niemand gefunden.' : 'Hier ist noch niemand.' ?></p><?php endif ?>
</section>

<section class="pane detail-pane" aria-label="Akte">
<?php if ($person): ?>
  <header class="pane-head">
    <a class="back" href="<?= $h($link(['inhalt' => ''])) ?>"><?= icon('back') ?><span>Liste</span></a>
    <h1><?= $h(mb_name($person)) ?></h1>
  </header>
  <nav class="tabs" aria-label="Teile der Akte">
<?php foreach ($tabs as $k => $label): ?>    <a href="<?= $h($link(['id' => $person['id'], 'tab' => $k])) ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= $h($label) ?></a>
<?php endforeach ?>
  </nav>
  <div class="sheet">
<?php
$canTab = fn(string $kind) => mb_tab_write(MB_KINDS[$kind][1], $person);
$add = fn(string $kind) => $canTab($kind) ? '<a class="add" data-dialog href="eintrag.php?person=' . $person['id'] . '&amp;art=' . $kind . '">' . icon('plus') . 'Hinzufügen</a>' : '';
$entryList = function (array $list, string $kind) use ($h, $person, $canTab) {
    if (!$list) return '<p class="muted">Noch nichts eingetragen.</p>';
    $out = '<ul class="mini">';
    foreach ($list as $i => $e) {
        if ($i === 3) $out .= '</ul><details class="older"><summary>' . (count($list) - 3) . ' ältere</summary><ul class="mini">';
        $when = $e['date_from'] ? mb_date($e['date_from']) . ($e['date_to'] && !in_array($kind, MB_RESPIRATORY, true) ? ' – ' . mb_date($e['date_to']) : '') : '';
        $label = $h(mb_entry_label($e) ?: MB_KINDS[$kind][0]);
        $out .= '<li>' . ($canTab($kind) ? '<a href="eintrag.php?id=' . $e['id'] . '">' . $label . '</a>' : '<span>' . $label . '</span>') . '<span>' . $when
            . ($e['place'] !== '' ? ' · ' . $h($e['place']) : '') . ($e['files'] ? ' · ' . $e['files'] . ' Nachweis' . ($e['files'] > 1 ? 'e' : '') : '') . '</span></li>';
    }
    return $out . '</ul>' . (count($list) > 3 ? '</details>' : '');
};
?>
<?php if ($tab === 'stamm'): ?>
    <dl>
      <dt>Geboren</dt><dd><?= mb_date($person['birth_date']) ?><?= $person['birth_date'] ? ' (' . mb_years($person['birth_date']) . ')' : '' ?></dd>
      <dt>Anschrift</dt><dd><?= $person['street'] !== '' || $person['city'] !== '' ? $h($person['street']) . '<br>' . $h(trim("{$person['zip']} {$person['city']}")) : '–' ?></dd>
<?php if ($person['phone'] !== ''): ?>      <dt>Telefon</dt><dd><a href="tel:<?= $h(preg_replace('~[^+\d]~', '', $person['phone'])) ?>"><?= $h($person['phone']) ?></a></dd>
<?php endif ?>
<?php if ($person['mobile'] !== ''): ?>      <dt>Mobil</dt><dd><a href="tel:<?= $h(preg_replace('~[^+\d]~', '', $person['mobile'])) ?>"><?= $h($person['mobile']) ?></a></dd>
<?php endif ?>
<?php if ($person['email'] !== ''): ?>      <dt>E-Mail</dt><dd><a href="mailto:<?= $h($person['email']) ?>"><?= $h($person['email']) ?></a></dd>
<?php endif ?>
<?php if ($person['user_id']): $acc = $db->query('SELECT email FROM users WHERE id = ' . (int) $person['user_id'])->fetchColumn() ?>      <dt>Konto</dt><dd><?= $h((string) $acc) ?></dd>
<?php endif ?>
      <dt>Zugehörigkeit</dt><dd><?= $h(implode(', ', array_filter([isset($tabs['dienst']) || mb_service() ? MB_DIVISIONS[$person['division']] ?? '' : '', mb_club() ? MB_CLUB[$person['club_kind']] ?? '' : ''])) ?: '–') ?></dd>
    </dl>
<?php if ($person['notes'] !== ''): ?>    <p class="note"><?= nl2br($h($person['notes'])) ?></p>
<?php endif ?>
<?php elseif ($tab === 'verein'): $entries = mb_entries($person['id'], 'verein') ?>
    <dl>
      <dt>Mitglied</dt><dd><?= $h(MB_CLUB[$person['club_kind']] ?? 'nein') ?></dd>
      <dt>Eingetreten</dt><dd><?= mb_date($person['club_since']) ?><?= $person['club_since'] && !$person['club_until'] ? ' (' . mb_years($person['club_since']) . ' Jahre)' : '' ?></dd>
<?php if ($person['club_until']): ?>      <dt>Ausgetreten</dt><dd><?= mb_date($person['club_until']) ?></dd>
<?php endif ?>
    </dl>
<?php foreach (['club_office', 'club_honor'] as $kind): ?>
    <h2><?= MB_KINDS[$kind][3] ?> <?= $add($kind) ?></h2>
    <?= $entryList($entries[$kind] ?? [], $kind) ?>
<?php endforeach ?>
<?php elseif ($tab === 'dokumente'): require_once __DIR__ . '/../../../dokumente.php' ?>
<?php $open = doc_required($person['id']); $docs = doc_person_docs($person['id']) ?>
    <h2>Offen<?php if (doc_can_sign()): ?> <a class="add" data-dialog href="../dokumente/unterschreiben.php?person=<?= $person['id'] ?>"><?= icon('plus') ?>Unterschreiben</a><?php endif ?></h2>
<?php if ($open): ?>
    <ul class="mini">
<?php foreach ($open as $r): ?>      <li class="<?= $r['state'] === 'soon' ? '' : 'overdue' ?>"><span><?= $h($r['template']['name']) ?></span><span><?= $h(doc_state_label($r)) ?> <a data-dialog href="../dokumente/unterschreiben.php?person=<?= $person['id'] ?>&amp;vorlage=<?= $r['template']['id'] ?>">unterschreiben</a></span></li>
<?php endforeach ?>
    </ul>
<?php else: ?>    <p class="muted">Nichts offen.</p>
<?php endif ?>
    <h2>Dokumente<?php if (dc_can_edit('person', $person['id'])): ?> <a class="add" data-dialog href="../dokumente/bearbeiten.php?neu&amp;person=<?= $person['id'] ?>&amp;zurueck=akte"><?= icon('plus') ?>Hochladen</a><?php endif ?></h2>
    <?= dc_mini($docs, '../') ?>
<?php else: $entries = mb_entries($person['id'], 'dienst') ?>
    <dl>
      <dt>Abteilung</dt><dd><?= $h(MB_DIVISIONS[$person['division']] ?? '–') ?></dd>
      <dt>Dienstgrad</dt><dd><?= $h(isset($entries['rank']) ? $entries['rank'][0]['catalog'] : '–') ?></dd>
      <dt>Im Dienst seit</dt><dd><?= mb_date($person['service_since']) ?><?= $person['service_since'] && !$person['service_until'] ? ' (' . mb_years($person['service_since']) . ' Jahre)' : '' ?></dd>
<?php if ($person['service_until']): ?>      <dt>Ausgeschieden</dt><dd><?= mb_date($person['service_until']) ?></dd>
<?php endif ?>
<?php if ($person['licence'] !== ''): ?>      <dt>Führerschein</dt><dd><?= $h($person['licence']) ?></dd>
<?php endif ?>
<?php $sizes = array_filter(['Jacke' => $person['size_jacket'], 'Hose' => $person['size_trousers'], 'Stiefel' => $person['size_boots'], 'Handschuhe' => $person['size_gloves'], 'Helm' => $person['size_helmet']]) ?>
<?php if ($sizes): ?>      <dt>Größen</dt><dd><?= $h(implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($sizes), $sizes))) ?></dd>
<?php endif ?>
    </dl>
<?php if ($person['division'] === 'aktiv'): ?>
    <h2>Atemschutz</h2>
    <ul class="mini">
<?php foreach (MB_RESPIRATORY as $kind): $e = $entries[$kind][0] ?? null ?>
      <li class="<?= $e && in_array(mb_resp_state($e), ['overdue', 'unfit'], true) ? 'overdue' : '' ?>"><?= $e && $canTab($kind) ? '<a href="eintrag.php?id=' . $e['id'] . '">' . MB_KINDS[$kind][0] . '</a>' : '<span>' . MB_KINDS[$kind][0] . '</span>' ?>
        <span><?= $e ? $h(mb_resp_label($e)) : '–' ?><?php if ($canTab($kind)): ?> <a data-dialog href="eintrag.php?person=<?= $person['id'] ?>&amp;art=<?= $kind ?>">neu</a><?php endif ?></span></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
<?php foreach (['rank', 'function', 'course', 'test', 'honor', 'driver'] as $kind): ?>
    <h2><?= MB_KINDS[$kind][3] ?> <?= $add($kind) ?></h2>
    <?= $entryList($entries[$kind] ?? [], $kind) ?>
<?php endforeach ?>
<?php if (mb_service()): ?>
<?php
$held = $db->prepare("SELECT i.id, i.name, i.location_id, k.code FROM gw_items i LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id WHERE i.holder_id = ? AND i.status <> 'ausgemustert' ORDER BY i.name");
$held->execute([$person['id']]);
$held = $held->fetchAll();
?>
    <h2>Ausrüstung<?php if (in_array($person['division'], ['aktiv', 'jugend'], true) && doc_can_issue()): ?> <a class="add" data-dialog href="../dokumente/ausgabe.php?person=<?= $person['id'] ?>&amp;zurueck=akte"><?= icon('plus') ?>Ausgeben</a><?php endif ?></h2>
<?php if ($held): ?>
    <ul class="mini">
<?php foreach ($held as $i): ?>      <li><a href="../geraete/liste.php?geraet=<?= $i['id'] ?>"><?= $h($i['name']) ?></a><span><?= $h($i['code'] ?? '') ?>
        <?php if (doc_can_issue()): ?><a data-dialog href="../dokumente/rueckgabe.php?geraet=<?= $i['id'] ?>&amp;zurueck=akte">zurück</a><?php endif ?></span></li>
<?php endforeach ?>
    </ul>
<?php else: ?>    <p class="muted">Kein Gerät aus der Inventur zugewiesen.</p>
<?php endif ?>
<?php endif ?>
<?php endif ?>
  </div>
<?php else: ?>
  <p class="muted empty">Person wählen, um ihre Akte zu sehen.</p>
<?php endif ?>
</section>
</div>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
