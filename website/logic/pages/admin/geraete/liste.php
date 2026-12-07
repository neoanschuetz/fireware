<?php
// Explorer für Geräte und Standorte, wie ein Dateimanager: links der Baum der Standorte, in der Mitte der Inhalt des gewählten
// Standorts (Standorte darin, Geräte; mit Foto auch als eingezeichnete Bereiche darauf), rechts das Datenblatt des gewählten Geräts.
// Die Werkzeugleiste oben bezieht sich auf das Gewählte. Auf dem Handy ist immer nur eine Spalte zu sehen.
// ?ort=… Standort (alle = alle Geräte als Liste), ?geraet=… Gerät, ?q=… Suche (auch Wortteile), ?status=…, ?archiv (ausgemustert),
// ?ansicht=3d 3D-Modell statt Foto, ?zeige=… Standort, dessen Bereich bzw. Markierung hervorgehoben ist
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
// Auf dem Foto bzw. im 3D-Modell hervorgehoben: der Bereich bzw. die Markierung, in der das gewählte Gerät (oder ?zeige=…) liegt
$itemPath = [];
for ($p = $item['location_id'] ?? (isset($_GET['zeige']) ? (int) $_GET['zeige'] : null); $p !== null && isset($locs[$p]); $p = $locs[$p]['parent_id']) $itemPath[] = $p;
// Foto und/oder 3D-Modell des Standorts; haben beide, schaltet ?ansicht=3d um
$hasPhoto = !$flat && $place && $locs[$place]['photo'] && gw_photo_path($locs[$place]['photo']);
$hasModel = !$flat && $place && gw_glb_path($locs[$place]['model']);
$view = $hasModel && (!$hasPhoto || ($_GET['ansicht'] ?? '') === '3d') ? '3d' : ($hasPhoto ? 'foto' : null);
$viewUrl = fn(string $v) => '?' . http_build_query(array_merge($_GET, ['ansicht' => $v === '3d' ? '3d' : null]));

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
$labelHint = fn(string $code, string $print) => $write && isset(gw_labels_bad()[$code])
    ? '<p class="hint soon">Etikett nicht lesbar: <a href="' . $print . '" target="_blank">neues Etikett drucken</a> (gleiche ID), über das alte kleben, dann auf i.O. setzen.</p>' : '';
if ($item && $item['status'] !== 'ausgemustert') {
    if (auth_can_write('maengel')) $tools[] = ['alert', 'Mangel melden', 'maengel.php?geraet=' . $item['id']];
    if ($write) {
        $due = gw_due(null, $item['id']);
        if ($due) $tools[] = ['check', $due[0]['is_external'] ? 'Ergebnis eintragen' : 'Prüfen', "pruefung.php?geraet={$item['id']}&vorlage={$due[0]['template_id']}"];
        $tools[] = ['file-pen', $due ? 'Andere Prüfung …' : 'Prüfen', "durchfuehren.php?geraet={$item['id']}", false, true];
        $tools[] = $item['holder_id'] ? ['back', 'Rücknahme', "../dokumente/rueckgabe.php?geraet={$item['id']}", false, true] : ['account', 'Ausgeben', "../dokumente/ausgabe.php?geraet={$item['id']}", false, true];
        $tools[] = ['edit', 'Bearbeiten', "geraet.php?id={$item['id']}&bearbeiten"];
    }
    if ($write) $tools[] = ['print', 'Etikett', "codes.php?pdf&geraete={$item['id']}", true];
} elseif ($full && !$flat) {
    if ($write) {
        $tools[] = ['plus', 'Neues Gerät', 'geraet.php?neu' . ($place ? "&ort=$place" : '')];
        $tools[] = ['folder-plus', 'Neuer Standort', 'orte.php?neu' . ($place ? "&parent=$place" : '')];
    }
    if ($place) {
        if ($write) $tools[] = ['file-pen', 'Prüfen', "durchfuehren.php?ort=$place", false, true];
        if ($write) $tools[] = ['edit', 'Bearbeiten', "orte.php?id=$place&bearbeiten"];
        if ($write && $view === 'foto' && gw_children($place)) $tools[] = ['shape', 'Auf Foto einzeichnen', '#arrange'];
        if ($write && $view === '3d' && gw_marker_places($place)) $tools[] = ['pin', 'Markierungen setzen', '#markers'];
        if ($write) $tools[] = ['print', 'Etiketten', "codes.php?pdf&ort=$place&orte=$place", true];
        if ($write) $tools[] = ['inventory', 'Inventur', "inventur.php?neu&ort=$place"];
    } else {
        if ($write) $tools[] = ['print', 'Etiketten', 'codes.php?pdf&ort=alle', true];
        if ($write) $tools[] = ['inventory', 'Inventur', 'inventur.php?neu'];
    }
}
// Liegt das Gerät bzw. der Standort in einem hochgeladenen 3D-Modell: dort zeigen (die Markierung leuchtet).
// Sonst, im Fahrzeug mit eingebautem Modell (modell.php): dort zeigen (das Fach blinkt)
$home = $item ? gw_model_home($item['location_id']) : (!$flat && $place && !$hasModel ? gw_model_home($place, false) : null);
if ($item && $item['status'] !== 'ausgemustert' && $home && !($home === $place && $view === '3d')) $tools[] = ['package', '3D-Modell', gw_explore($home, $item['id']) . '&ansicht=3d'];
elseif ($item && !$home && $item['status'] !== 'ausgemustert' && gw_model($item['location_id'])) $tools[] = ['package', '3D-Modell', "modell.php?geraet={$item['id']}"];
elseif (!$item && $home) $tools[] = ['package', '3D-Modell', gw_explore($home) . "&ansicht=3d&zeige=$place"];
elseif (!$item && !$flat && $place && !$hasModel && gw_model($place)) $tools[] = ['package', '3D-Modell', "modell.php?ort=$place"];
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
  <a href="<?= $h($href) ?>"<?= str_starts_with($href, '#') ? ' id="' . substr($href, 1) . '"' : '' ?><?= !empty($t[3]) ? ' target="_blank"' : '' ?><?= !empty($t[4]) ? ' data-dialog' : '' ?> title="<?= $h($label) ?>"><?= icon($icon) ?><span><?= $h($label) ?></span></a>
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
<?php if ($hasPhoto && $hasModel): ?>
  <nav class="views" aria-label="Ansicht"><a href="<?= $h($viewUrl('foto')) ?>"<?= $view === 'foto' ? ' aria-current="page"' : '' ?>><?= icon('image') ?>Foto</a><a href="<?= $h($viewUrl('3d')) ?>"<?= $view === '3d' ? ' aria-current="page"' : '' ?>><?= icon('package') ?>3D</a></nav>
<?php endif ?>
<?php if ($view === '3d'): $markerPlaces = gw_marker_places($place) ?>
  <div class="stage"><p class="stage-note">3D-Modell wird geladen …</p><div class="pins"></div></div>
<?php if ($write && $markerPlaces): ?>
  <div class="area-editor marker-editor" hidden>
    <p class="hint"></p>
    <div class="area-places">
<?php foreach ($markerPlaces as $cid => $path): ?>
      <button type="button" data-id="<?= $cid ?>" aria-pressed="false"><?= $h($path) ?></button>
<?php endforeach ?>
    </div>
    <p class="actions">
      <button type="button" class="ghost" data-do="remove">Markierung entfernen</button>
      <button type="button" class="link" data-do="cancel">Abbrechen</button>
    </p>
  </div>
<?php endif ?>
<?php $vendor = gw_root_rel() . 'logic/vendor/' ?>
  <script type="application/json" id="stage-data"><?= json_encode([
      'src' => "modell-datei.php?ort=$place&v=" . filemtime(gw_glb_path($locs[$place]['model'])),
      'draco' => $vendor . 'libs/draco/gltf/',
      'save' => "orte.php?id=$place",
      'token' => auth_token(),
      'places' => array_values(array_map(fn($cid, $path) => ['id' => $cid, 'name' => $path, 'count' => $count($cid), 'href' => gw_explore($cid),
          'marker' => gw_marker($locs[$cid]['marker']), 'hit' => in_array($cid, $itemPath, true)], array_keys($markerPlaces), $markerPlaces)),
  ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
  <?= fw_importmap() ?>
  <script type="module" src="<?= $h(gw_root_rel()) ?>logic/szene.js?v=<?= filemtime(__DIR__ . '/../../../szene.js') ?>"></script>
<?php endif ?>
<?php if ($view === 'foto'): ?>
  <div class="board" data-place="<?= $place ?>">
    <img src="foto.php?ort=<?= $place ?>&amp;v=<?= filemtime(gw_photo_path($locs[$place]['photo'])) ?>" alt="Foto von <?= $h($locs[$place]['name']) ?>">
<?php $areas = array_filter(array_map(fn($c) => gw_area($c['area']), gw_children($place))) ?>
    <svg class="areas" viewBox="0 0 100 100" preserveAspectRatio="none">
<?php foreach ($areas as $cid => $area): if (count($area) === 1) continue ?>
      <a class="area<?= in_array($cid, $itemPath, true) ? ' hit' : '' ?>" data-id="<?= $cid ?>" href="<?= gw_explore($cid) ?>" aria-label="<?= $h($locs[$cid]['name']) ?>"><polygon points="<?= implode(' ', array_map(fn($pt) => implode(',', $pt), $area)) ?>"/></a>
<?php endforeach ?>
    </svg>
<?php foreach ($areas as $cid => $area): [$cx, $cy] = gw_area_center($area) ?>
<?php if (count($area) === 1): ?>
    <a class="pin<?= in_array($cid, $itemPath, true) ? ' hit' : '' ?>" data-id="<?= $cid ?>" href="<?= gw_explore($cid) ?>" style="left:<?= $cx ?>%;top:<?= $cy ?>%"><b><?= $h($locs[$cid]['name']) ?></b><small><?= $count($cid) ?></small></a>
<?php else: ?>
    <span class="area-label" data-id="<?= $cid ?>" style="left:<?= round($cx, 2) ?>%;top:<?= round($cy, 2) ?>%"><b><?= $h($locs[$cid]['name']) ?></b><small><?= $count($cid) ?></small></span>
<?php endif ?>
<?php endforeach ?>
  </div>
<?php if ($write && gw_children($place)): ?>
  <div class="area-editor" hidden>
    <p class="hint"></p>
    <div class="area-places">
<?php foreach (gw_children($place) as $c): ?>
      <button type="button" data-id="<?= $c['id'] ?>" aria-pressed="false"><?= $h($c['name']) ?></button>
<?php endforeach ?>
    </div>
    <p class="modes" role="group" aria-label="Art"><button type="button" data-mode="area" aria-pressed="true"><?= icon('shape') ?>Bereich</button><button type="button" data-mode="point" aria-pressed="false"><?= icon('pin') ?>Punkt</button></p>
    <p class="actions">
      <button type="button" class="cta" data-do="finish">Bereich schließen</button>
      <button type="button" class="ghost" data-do="redraw">Neu zeichnen</button>
      <button type="button" class="ghost" data-do="remove">Entfernen</button>
      <button type="button" class="link" data-do="cancel">Abbrechen</button>
    </p>
  </div>
  <script type="application/json" id="area-data"><?= json_encode(array_values(array_map(fn($c) => ['id' => $c['id'], 'name' => $c['name'], 'area' => gw_area($c['area'])], gw_children($place))), JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif ?>
<?php endif ?>
  <ul class="entries">
<?php if (!$flat): foreach (gw_children($place) as $c): ?>
    <li><a href="<?= gw_explore($c['id']) ?>"><?= icon('folder') ?><span><?= $h($c['name']) ?><?= $c['description'] !== '' ? ' <small>' . $h($c['description']) . '</small>' : '' ?></span><small><?= $count($c['id']) ?> Geräte</small></a></li>
<?php endforeach; endif ?>
<?php foreach ($items as $i): ?>
    <li<?= $item && $item['id'] === $i['id'] ? ' class="selected"' : '' ?>><a href="<?= $h(gw_explore($flat ? null : $place, $i['id']) . ($flat ? '&' . http_build_query(array_filter(['q' => $q, 'status' => $status, 'ort' => $everything ? 'alle' : null])) . ($archive ? '&archiv' : '') : '')) ?>">
      <i class="dot <?= $i['status'] ?>" role="img" aria-label="<?= GW_STATUS[$i['status']] ?>" title="<?= GW_STATUS[$i['status']] ?>"></i><span><?= $h($i['name']) ?><?= $flat ? ' <small>' . $h(gw_location_path($i['location_id']) ?: 'ohne Standort') . '</small>' : '' ?></span><small><?= $h($i['code'] ?? '') ?></small></a></li>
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
// Berichte, in denen das Gerät steht (mit seinem Befund dort), auch frühere Einzelprotokolle
$q2 = $db->prepare("SELECT p.id, p.number, p.version, p.template_name, p.performed_on, IF(p.item_id IS NOT NULL, p.result, IF(x.state = 'nok', 'mangel', 'bestanden')) AS result FROM gw_inspection_items x
    JOIN gw_inspections p ON p.id = x.inspection_id WHERE x.item_id = ? ORDER BY p.performed_on DESC, p.id DESC LIMIT 5");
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
      <dt>Gerätetyp</dt><dd><?= $h($item['category'] ?? '–') ?></dd>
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
<?php
$checks = $full ? gw_due(null, null, $place) : [];
$q2 = $db->prepare('SELECT id, number, version, template_name, performed_on, result FROM gw_inspections WHERE location_id = ? ORDER BY performed_on DESC, id DESC LIMIT 5');
$q2->execute([$place]);
$protocols = $full ? $q2->fetchAll() : [];
?>
<?php if ($checks || $protocols): ?>
    <h2>Prüfungen</h2>
<?php if ($checks): ?>
    <ul class="mini">
<?php foreach ($checks as $c): ?>      <li class="<?= gw_due_state($c['next_due']) ?>"><span><?= $h($c['template']) ?></span><span><?= $h(gw_due_label($c['next_due'])) ?><?php if ($write): ?> <a href="pruefung.php?ort=<?= $place ?>&amp;vorlage=<?= $c['template_id'] ?>"><?= $c['is_external'] ? 'eintragen' : 'prüfen' ?></a><?php endif ?></span></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
<?php if ($protocols): ?>
    <ul class="mini">
<?php foreach ($protocols as $p): ?>      <li><a href="pruefung.php?id=<?= $p['id'] ?>"><?= $h($p['number']) ?><?= $p['version'] > 1 ? ' v' . $p['version'] : '' ?></a><span><?= gw_date($p['performed_on']) ?> · <?= GW_RESULTS[$p['result']] ?></span></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
<?php endif ?>
  </div>
<?php else: ?>
  <p class="muted empty">Gerät wählen, um sein Datenblatt zu sehen.</p>
<?php endif ?>
</section>
</div>
<?php if ($write && $view === 'foto' && gw_children($place)): ?>
<form id="layout-form" method="post" action="orte.php?id=<?= $place ?>" hidden><?= $token ?><input type="hidden" name="action" value="layout"><input type="hidden" name="layout"></form>
<script src="<?= $base ?>logic/geraeteliste.js?v=<?= @filemtime(__DIR__ . '/../../../geraeteliste.js') ?: 1 ?>"></script>
<?php endif ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
