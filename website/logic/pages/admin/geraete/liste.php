<?php
// Explorer für Geräte und Standorte, wie ein Dateimanager: links der Baum der Standorte, in der Mitte der Inhalt des gewählten
// Standorts (Standorte darin, Geräte; mit Foto auch als Kästen darauf), rechts das Datenblatt des gewählten Geräts.
// Die Werkzeugleiste oben bezieht sich auf das Gewählte. Auf dem Handy ist immer nur eine Spalte zu sehen.
// ?ort=… Standort (alle = alle Geräte als Liste), ?geraet=… Gerät, ?q=… Suche (auch Wortteile), ?status=…, ?archiv (ausgemustert)
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
$db = db();
$full = gw_full();
$locs = gw_locations();
$q = trim((string) ($_GET['q'] ?? ''));
$status = isset(GW_STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '';
$archive = isset($_GET['archiv']);
$item = isset($_GET['geraet']) ? gw_item((int) $_GET['geraet']) : null;
$everything = ($_GET['ort'] ?? '') === 'alle';
$place = isset($locs[(int) ($_GET['ort'] ?? 0)]) ? (int) $_GET['ort'] : null;
if ($item && !isset($_GET['ort']) && $q === '' && !$archive && !$status) $place = $item['location_id'];
// Flache Liste statt Ordneransicht: Suche, Filter, Archiv, „alle“
$flat = $q !== '' || $status !== '' || $archive || $everything;

$sql = "SELECT i.id, i.name, i.status, i.location_id, i.serial, c.name AS category, k.code FROM gw_items i
    LEFT JOIN gw_categories c ON c.id = i.category_id LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id WHERE "
    . ($archive ? "i.status = 'ausgemustert'" : "i.status <> 'ausgemustert'");
$args = [];
if ($q !== '') {
    $sql .= ' AND CONCAT_WS(\' \', i.name, i.manufacturer, i.serial, i.notes, c.name, k.code) LIKE ?';
    $args[] = '%' . addcslashes($q, '%_\\') . '%';
}
if ($status !== '') { $sql .= ' AND i.status = ?'; $args[] = $status; }
if (!$flat) $sql .= $place === null ? ' AND i.location_id IS NULL' : ' AND i.location_id = ' . $place;
$stmt = $db->prepare($sql . ' ORDER BY i.name');
$stmt->execute($args);
$items = $stmt->fetchAll();

// Geräte je Standort, mit allem darunter
$direct = $db->query("SELECT location_id, COUNT(*) FROM gw_items WHERE status <> 'ausgemustert' AND location_id IS NOT NULL GROUP BY location_id")->fetchAll(PDO::FETCH_KEY_PAIR);
$count = function (int $id) use (&$count, $direct): int {
    $n = (int) ($direct[$id] ?? 0);
    foreach (gw_children($id) as $c) $n += $count($c['id']);
    return $n;
};
// Der Weg zum gewählten Standort: diese Zweige sind im Baum offen
$open = [];
for ($p = $place; $p !== null && isset($locs[$p]); $p = $locs[$p]['parent_id']) $open[] = $p;
// Auf dem Foto hervorgehoben: der Kasten, in dem das gewählte Gerät liegt
$itemPath = [];
for ($p = $item['location_id'] ?? null; $p !== null && isset($locs[$p]); $p = $locs[$p]['parent_id']) $itemPath[] = $p;

$flash = gw_flash();
$title = $item ? $item['name'] : ($place ? $locs[$place]['name'] : 'Geräte');
$bare = true;
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$pane = $item ? 'detail' : ($place !== null || $flat || isset($_GET['inhalt']) ? 'list' : 'tree');
if (isset($_GET['baum'])) $pane = 'tree';

function tree(?int $parent, array $open, ?int $place, callable $count): string {
    $out = '';
    foreach (gw_children($parent) as $c) {
        $kids = gw_children($c['id']);
        $out .= '<li' . (in_array($c['id'], $open, true) ? ' class="open"' : '') . '><a href="' . gw_explore($c['id']) . '"' . ($c['id'] === $place ? ' aria-current="page"' : '') . '>'
            . icon('folder') . '<span>' . htmlspecialchars($c['name']) . '</span><small>' . $count($c['id']) . '</small></a>'
            . ($kids && in_array($c['id'], $open, true) ? '<ul>' . tree($c['id'], $open, $place, $count) . '</ul>' : '') . '</li>';
    }
    return $out;
}

// Werkzeugleiste: [Icon, Text, Ziel] je nach Auswahl. Ansehen und Etiketten drucken mit Lesen; ändern, prüfen, ausgeben,
// Inventur starten nur mit Schreiben (gw_full(true)); Mangel melden mit Schreiben auf „Mängel melden“.
$tools = [];
$write = gw_full(true);
// Etikett i.O. / n.i.O. (etikett.php): mit Schreibrecht zwei Knöpfe, sonst nur der Zustand
$labelState = function (string $code) use ($h, $token, $write): string {
    $bad = isset(gw_labels_bad()[$code]);
    if (!$write) return $bad ? '<span class="pill warn">n.i.O.</span>' : '<span class="pill ok">i.O.</span>';
    $btn = fn(string $ok, string $label, bool $on) => '<button type="submit" name="ok" value="' . $ok . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . $label . '</button>';
    return '<form method="post" action="etikett.php" class="label-state">' . $token . '<input type="hidden" name="code" value="' . $h($code) . '">'
        . '<input type="hidden" name="zurueck" value="' . $h('liste.php?' . ($_SERVER['QUERY_STRING'] ?? '')) . '">' . $btn('1', 'i.O.', !$bad) . $btn('0', 'n.i.O.', $bad) . '</form>';
};
$labelHint = fn(string $code, string $print) => isset(gw_labels_bad()[$code])
    ? '<p class="hint soon">Etikett nicht lesbar: <a href="' . $print . '" target="_blank">neues Etikett drucken</a> (gleiche ID), über das alte kleben, dann auf i.O. setzen.</p>' : '';
if ($item && $item['status'] !== 'ausgemustert') {
    if (auth_can_write('maengel')) $tools[] = ['alert', 'Mangel melden', 'maengel.php?geraet=' . $item['id']];
    if ($write) {
        $due = gw_due(null, $item['id']);
        if ($due) $tools[] = ['check', $due[0]['is_external'] ? 'Ergebnis eintragen' : 'Prüfen', "pruefung.php?geraet={$item['id']}&vorlage={$due[0]['template_id']}"];
        $tools[] = $item['holder_id'] ? ['back', 'Rücknahme', "../dokumente/rueckgabe.php?geraet={$item['id']}", false, true] : ['account', 'Ausgeben', "../dokumente/ausgabe.php?geraet={$item['id']}", false, true];
        $tools[] = ['edit', 'Bearbeiten', "geraet.php?id={$item['id']}&bearbeiten"];
    }
    if ($full) $tools[] = ['print', 'Etikett', "codes.php?pdf&geraete={$item['id']}", true];
} elseif ($full && !$flat) {
    if ($write) {
        $tools[] = ['plus', 'Neues Gerät', 'geraet.php?neu' . ($place ? "&ort=$place" : '')];
        $tools[] = ['folder-plus', 'Neuer Standort', 'orte.php?neu' . ($place ? "&parent=$place" : '')];
    }
    if ($place) {
        if ($write) $tools[] = ['edit', 'Bearbeiten', "orte.php?id=$place&bearbeiten"];
        if ($write && $locs[$place]['photo'] && gw_children($place)) $tools[] = ['move', 'Kästen anordnen', '#arrange'];
        $tools[] = ['print', 'Etiketten', "codes.php?pdf&ort=$place&orte=$place", true];
        if ($write) $tools[] = ['inventory', 'Inventur', "inventur.php?neu&ort=$place"];
    } else {
        $tools[] = ['print', 'Etiketten', 'codes.php?pdf&ort=alle', true];
        if ($write) $tools[] = ['inventory', 'Inventur', 'inventur.php?neu'];
    }
}
// Liegt das Gerät bzw. der Standort in einem Fahrzeug mit 3D-Modell: dort zeigen (das Fach blinkt)
if ($item && $item['status'] !== 'ausgemustert' && gw_model($item['location_id'])) $tools[] = ['package', '3D-Modell', "modell.php?geraet={$item['id']}"];
elseif (!$item && !$flat && $place && gw_model($place)) $tools[] = ['package', '3D-Modell', "modell.php?ort=$place"];
// Standort eines Fahrzeugs (QR-Code im Fahrzeug): von hier direkt ins Fahrtenbuch und zum Fahrzeug
if ($place && !$item) {
    $vehicleOf = db()->prepare('SELECT id FROM fz_vehicles WHERE location_id = ? AND archived = 0');
    $vehicleOf->execute([$place]);
    if (fw_area_on('fahrzeuge') && $vid = $vehicleOf->fetchColumn()) {
        if (auth_can_write(['fahrzeuge', 'maengel', 'einsaetze'])) $tools[] = ['route', 'Fahrt eintragen', "../fahrzeuge/fahrt.php?neu&fahrzeug=$vid"];
        $tools[] = ['truck', 'Fahrzeug', "../fahrzeuge/index.php?id=$vid"];
    }
}
?>
<main class="page explorer-page">
<?= $topNav ?>
<div class="toolbar" role="toolbar" aria-label="Werkzeuge">
<?php foreach ($tools as $t): [$icon, $label, $href] = $t ?>
  <a href="<?= $h($href) ?>"<?= $href === '#arrange' ? ' id="arrange"' : '' ?><?= !empty($t[3]) ? ' target="_blank"' : '' ?><?= !empty($t[4]) ? ' data-dialog' : '' ?> title="<?= $h($label) ?>"><?= icon($icon) ?><span><?= $h($label) ?></span></a>
<?php endforeach ?>
  <form class="find" action="liste.php" role="search"><?= icon('search') ?><input name="q" type="search" value="<?= $h($q) ?>" placeholder="Gerät suchen" aria-label="Gerät suchen"></form>
  <a href="scan.php" title="Scannen"><?= icon('scan') ?><span>Scannen</span></a>
</div>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<div class="explorer" data-pane="<?= $pane ?>">

<nav class="pane tree-pane" aria-label="Standorte">
  <ul>
    <li><a href="liste.php?ort=alle"<?= $everything ? ' aria-current="page"' : '' ?>><?= icon('inventory') ?><span>Alle Geräte</span><small><?= array_sum($direct) + (int) $db->query("SELECT COUNT(*) FROM gw_items WHERE status <> 'ausgemustert' AND location_id IS NULL")->fetchColumn() ?></small></a></li>
    <?= tree(null, $open, $flat ? null : $place, $count) ?>
    <li class="sep"><a href="liste.php?archiv"<?= $archive ? ' aria-current="page"' : '' ?>><?= icon('archive') ?><span>Archiv</span></a></li>
  </ul>
</nav>

<section class="pane list-pane" aria-label="Inhalt">
  <header class="pane-head">
    <a class="back" href="<?= $h(gw_explore($place) . (str_contains(gw_explore($place), '?') ? '&' : '?') . 'baum') ?>"><?= icon('back') ?><span>Standorte</span></a>
    <h1><?php if ($flat): ?><?= $h($q !== '' ? "Suche „{$q}“" : ($archive ? 'Archiv' : ($status ? GW_STATUS[$status] : 'Alle Geräte'))) ?>
<?php elseif ($place): ?><?php foreach (array_reverse($open) as $i => $p): ?><?= $i ? ' › ' : '' ?><a href="<?= gw_explore($p) ?>"><?= $h($locs[$p]['name']) ?></a><?php endforeach ?>
<?php else: ?>Standorte<?php endif ?></h1>
  </header>
<?php if (!$flat && $place && $locs[$place]['photo'] && gw_photo_path($locs[$place]['photo'])): ?>
  <div class="board" data-place="<?= $place ?>">
    <img src="foto.php?ort=<?= $place ?>&amp;v=<?= filemtime(gw_photo_path($locs[$place]['photo'])) ?>" alt="Foto von <?= $h($locs[$place]['name']) ?>">
<?php foreach (gw_boxes($place) as $cid => [$x, $y, $w, $hh]): ?>
    <a class="box<?= in_array($cid, $itemPath, true) ? ' hit' : '' ?>" data-id="<?= $cid ?>" href="<?= gw_explore($cid) ?>" style="left:<?= $x ?>%;top:<?= $y ?>%;width:<?= $w ?>%;height:<?= $hh ?>%"><b><?= $h($locs[$cid]['name']) ?></b><small><?= $count($cid) ?></small><i class="grip"></i></a>
<?php endforeach ?>
  </div>
<?php endif ?>
  <ul class="entries">
<?php if (!$flat): foreach (gw_children($place) as $c): ?>
    <li><a href="<?= gw_explore($c['id']) ?>"><?= icon('folder') ?><span><?= $h($c['name']) ?><?= $c['description'] !== '' ? ' <small>' . $h($c['description']) . '</small>' : '' ?></span><small><?= $count($c['id']) ?> Geräte</small></a></li>
<?php endforeach; endif ?>
<?php foreach ($items as $i): ?>
    <li<?= $item && $item['id'] === $i['id'] ? ' class="selected"' : '' ?>><a href="<?= $h(gw_explore($flat ? null : $place, $i['id']) . ($flat ? '&' . http_build_query(array_filter(['q' => $q, 'status' => $status, 'ort' => $everything ? 'alle' : null])) . ($archive ? '&archiv' : '') : '')) ?>">
      <i class="dot <?= $i['status'] ?>" title="<?= GW_STATUS[$i['status']] ?>"></i><span><?= $h($i['name']) ?><?= $flat ? ' <small>' . $h(gw_location_path($i['location_id']) ?: 'ohne Standort') . '</small>' : '' ?></span><small><?= $h($i['code'] ?? '') ?></small></a></li>
<?php endforeach ?>
  </ul>
<?php if (!$items && ($flat || !gw_children($place))): ?><p class="muted empty"><?= $flat ? 'Nichts gefunden.' : 'Hier liegt noch nichts.' ?></p><?php endif ?>
</section>

<section class="pane detail-pane" aria-label="Datenblatt">
<?php if ($item): ?>
<?php
$code = gw_code('item', $item['id']);
$q2 = $db->prepare('SELECT id, text, created_at, unready FROM gw_defects WHERE item_id = ? AND resolved_at IS NULL ORDER BY created_at DESC');
$q2->execute([$item['id']]);
$defects = $q2->fetchAll();
$q2 = $db->prepare('SELECT id, number, version, template_name, performed_on, result FROM gw_inspections WHERE item_id = ? ORDER BY performed_on DESC, id DESC LIMIT 5');
$q2->execute([$item['id']]);
$protocols = $q2->fetchAll();
$q2 = $db->prepare('SELECT id, name FROM gw_items WHERE predecessor_id = ?');
$q2->execute([$item['id']]);
$successor = $q2->fetch();
$predecessor = $item['predecessor_id'] ? gw_item($item['predecessor_id']) : null;
?>
  <header class="pane-head">
    <a class="back" href="liste.php?<?= $h(http_build_query(['geraet' => null, 'inhalt' => ''] + ($flat ? [] : ['ort' => $place]) + $_GET)) ?>"><?= icon('back') ?><span><?= $h($place ? $locs[$place]['name'] : 'Zurück') ?></span></a>
    <h1><?= $h($item['name']) ?></h1>
  </header>
  <div class="sheet">
    <p><?= gw_status_badge($item['status']) ?></p>
    <dl>
      <dt>Standort</dt><dd><?= $item['location_id'] ? '<a href="' . gw_explore($item['location_id'], $item['id']) . '">' . $h(gw_location_path($item['location_id'])) . '</a>' : '–' ?></dd>
      <dt>Kategorie</dt><dd><?= $h($item['category'] ?? '–') ?></dd>
<?php if ($item['holder_id']): $holder = $db->query('SELECT first_name, last_name FROM mb_people WHERE id = ' . (int) $item['holder_id'])->fetch() ?>      <dt>Ausgegeben an</dt><dd><?= auth_can('personal') ? '<a href="../mitglieder/liste.php?id=' . $item['holder_id'] . '&amp;tab=dienst">' . $h("{$holder['first_name']} {$holder['last_name']}") . '</a>' : $h("{$holder['first_name']} {$holder['last_name']}") ?></dd>
<?php endif ?>
<?php if ($item['manufacturer'] !== ''): ?>      <dt>Hersteller</dt><dd><?= $h($item['manufacturer']) ?></dd>
<?php endif ?>
<?php if ($item['serial'] !== ''): ?>      <dt>Seriennr.</dt><dd><?= $h($item['serial']) ?></dd>
<?php endif ?>
      <dt>Code</dt><dd><?= $h($code ?? '–') ?></dd>
<?php if ($code): ?>      <dt>Etikett</dt><dd><?= $labelState($code) ?></dd>
<?php endif ?>
<?php if ($item['ils']): $ilsCase = ils_open_case((int) $item['id'], null) ?>      <dt>ILS</dt><dd>alarmierungsrelevant<?= $ilsCase ? ' · <a href="ils.php?id=' . $ilsCase['id'] . '">' . ILS_STATES[ils_state($ilsCase)] . '</a>' : '' ?></dd>
<?php endif ?>
<?php if ($predecessor): ?>      <dt>Ersetzt</dt><dd><a href="<?= gw_explore(null, $predecessor['id']) ?>&amp;archiv"><?= $h($predecessor['name']) ?></a></dd>
<?php endif ?>
<?php if ($successor): ?>      <dt>Ersetzt durch</dt><dd><a href="<?= gw_explore(null, $successor['id']) ?>"><?= $h($successor['name']) ?></a></dd>
<?php endif ?>
<?php if ($item['retired_at']): ?>      <dt>Ausgemustert</dt><dd><?= gw_date($item['retired_at']) ?></dd>
<?php endif ?>
    </dl>
<?php if ($item['notes'] !== ''): ?>    <p class="note"><?= nl2br($h($item['notes'])) ?></p>
<?php endif ?>
<?php if ($code): ?>    <?= $labelHint($code, "codes.php?pdf&amp;geraete={$item['id']}") ?><div class="qr-small"><?= qr_svg(gw_code_url($code), 'QR-Code von ' . $item['name']) ?></div>
<?php endif ?>
<?php if ($full): $checks = gw_due(null, $item['id']) ?>
    <h2>Prüfungen</h2>
<?php if ($checks): ?>
    <ul class="mini">
<?php foreach ($checks as $c): ?>      <li class="<?= gw_due_state($c['next_due']) ?>"><span><?= $h($c['template']) ?></span><span><?= $h(gw_due_label($c['next_due'])) ?><?php if ($write && $item['status'] !== 'ausgemustert'): ?> <a href="pruefung.php?geraet=<?= $item['id'] ?>&amp;vorlage=<?= $c['template_id'] ?>"><?= $c['is_external'] ? 'eintragen' : 'prüfen' ?></a><?php endif ?></span></li>
<?php endforeach ?>
    </ul>
<?php else: ?>    <p class="muted">Keine Prüfung zugeordnet.</p>
<?php endif ?>
<?php if ($protocols): ?>
    <ul class="mini">
<?php foreach ($protocols as $p): ?>      <li><a href="pruefung.php?id=<?= $p['id'] ?>"><?= $h($p['number']) ?><?= $p['version'] > 1 ? ' v' . $p['version'] : '' ?></a><span><?= gw_date($p['performed_on']) ?> · <?= GW_RESULTS[$p['result']] ?></span></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
<?php endif ?>
    <h2>Mängel</h2>
<?php if ($defects): ?>
    <ul class="mini">
<?php foreach ($defects as $d): ?>      <li><span><?= $h(mb_strimwidth($d['text'], 0, 80, '…')) ?></span><span><?= gw_date($d['created_at']) ?><?= $write ? ' <a href="maengel.php?id=' . $d['id'] . '">erledigen</a>' : '' ?></span></li>
<?php endforeach ?>
    </ul>
<?php else: ?>    <p class="muted">Kein offener Mangel.</p>
<?php endif ?>
<?php require_once __DIR__ . '/../../../dokumente.php'; $itemDocs = dc_list('d.item_id = ?', [$item['id']]) ?>
    <h2>Dokumente<?php if (dc_can_edit('geraet', $item['id'])): ?> <a class="add" data-dialog href="../dokumente/bearbeiten.php?neu&amp;geraet=<?= $item['id'] ?>&amp;zurueck=geraet"><?= icon('plus') ?>Hochladen</a><?php endif ?></h2>
    <?= dc_mini($itemDocs, '../') ?>
  </div>
<?php elseif ($place && !$flat): $code = gw_code('location', $place) ?>
  <header class="pane-head"><h1><?= $h($locs[$place]['name']) ?></h1></header>
  <div class="sheet">
    <dl>
<?php if ($locs[$place]['description'] !== ''): ?>      <dt>Beschreibung</dt><dd><?= $h($locs[$place]['description']) ?></dd>
<?php endif ?>
      <dt>Liegt in</dt><dd><?= $locs[$place]['parent_id'] ? '<a href="' . gw_explore($locs[$place]['parent_id']) . '">' . $h(gw_location_path($locs[$place]['parent_id'])) . '</a>' : '–' ?></dd>
      <dt>Geräte</dt><dd><?= $count($place) ?><?= $count($place) !== (int) ($direct[$place] ?? 0) ? ', davon ' . (int) ($direct[$place] ?? 0) . ' direkt hier' : '' ?></dd>
      <dt>Code</dt><dd><?= $h($code ?? '–') ?></dd>
<?php if ($code): ?>      <dt>Etikett</dt><dd><?= $labelState($code) ?></dd>
<?php endif ?>
    </dl>
<?php if ($code): ?>    <?= $labelHint($code, "codes.php?pdf&amp;orte=$place") ?><div class="qr-small"><?= qr_svg(gw_code_url($code), 'QR-Code von ' . $locs[$place]['name']) ?></div>
<?php endif ?>
  </div>
<?php else: ?>
  <p class="muted empty">Gerät wählen, um sein Datenblatt zu sehen.</p>
<?php endif ?>
</section>
</div>
<?php if ($full && $place && $locs[$place]['photo']): ?>
<form id="layout-form" method="post" action="orte.php?id=<?= $place ?>" hidden><?= $token ?><input type="hidden" name="action" value="layout"><input type="hidden" name="layout"></form>
<script>
// Kästen anordnen: ziehen verschiebt, die Ecke unten rechts ändert die Größe; gespeichert in Prozent des Fotos
{
  const button = document.getElementById('arrange'), board = document.querySelector('.board'), changed = {};
  let arranging = false, drag = null;
  button?.addEventListener('click', async e => {
    e.preventDefault();
    arranging = !arranging;
    board.classList.toggle('arranging', arranging);
    button.querySelector('span').textContent = arranging ? 'Anordnung speichern' : 'Kästen anordnen';
    if (arranging || !Object.keys(changed).length) return;
    const form = document.getElementById('layout-form');
    form.layout.value = JSON.stringify(changed);
    const r = await fetch(form.getAttribute('action'), {method: 'POST', body: new FormData(form)});
    button.title = r.ok ? 'Gespeichert' : 'Speichern hat nicht geklappt';
  });
  board?.addEventListener('click', e => { if (arranging && e.target.closest('.box')) e.preventDefault(); });
  board?.addEventListener('pointerdown', e => {
    const box = e.target.closest('.box');
    if (!arranging || !box) return;
    e.preventDefault();
    const r = board.getBoundingClientRect();
    drag = {box, resize: e.target.classList.contains('grip'), x: e.clientX, y: e.clientY, r,
      start: ['left', 'top', 'width', 'height'].map(k => parseFloat(box.style[k]))};
    board.setPointerCapture(e.pointerId);
  });
  board?.addEventListener('pointermove', e => {
    if (!drag) return;
    const dx = (e.clientX - drag.x) / drag.r.width * 100, dy = (e.clientY - drag.y) / drag.r.height * 100;
    let [x, y, w, h] = drag.start;
    if (drag.resize) { w = Math.max(5, w + dx); h = Math.max(5, h + dy); } else { x += dx; y += dy; }
    x = Math.max(0, Math.min(100 - w, x)); y = Math.max(0, Math.min(100 - h, y));
    Object.assign(drag.box.style, {left: x + '%', top: y + '%', width: w + '%', height: h + '%'});
    changed[drag.box.dataset.id] = [x, y, w, h];
  });
  board?.addEventListener('pointerup', () => { drag = null; });
}
</script>
<?php endif ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
