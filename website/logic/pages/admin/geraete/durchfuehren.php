<?php
// „Prüfung durchführen“ als Fenster (dialog.js), zwei Wege ins Protokoll (pruefung.php):
// - erst was geprüft wird (Gerät oder Standort: suchen, Code abtippen, über scan.php?pruefen scannen), dann die Vorlage; oben die schon
//   zugeordneten mit Fälligkeit, darunter alle weiteren passenden (die wird beim Bestätigen zugeordnet);
// - erst die Prüfvorlage (Liste unten): eine Standortprüfung führt direkt zum Fahrzeug, eine Geräteprüfung zu ihren Geräten, die
//   fälligen zuerst, mit Sammelprüfung für die fälligen.
// ?q=… sucht (mit &vorlage=… gleich für diese Vorlage), ?c=CODE, ?geraet=…, ?ort=…, ?vorlage=…
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
gw_need_write();
$db = db();
$locs = gw_locations();
$error = null;
$search = trim((string) ($_GET['q'] ?? ''));

// Ein abgetippter oder gescannter Code führt direkt zum Gerät bzw. Standort
$code = isset($_GET['c']) ? gw_normalize_code((string) $_GET['c']) : ($search !== '' && preg_match('/^[A-Za-z0-9]{6,12}$/', $search) ? gw_normalize_code($search) : null);
$itemId = isset($_GET['geraet']) ? (int) $_GET['geraet'] : null;
$placeId = isset($_GET['ort']) ? (int) $_GET['ort'] : null;
if ($code !== null) {
    $q = $db->prepare('SELECT target, target_id FROM gw_codes WHERE code = ?');
    $q->execute([$code]);
    $hit = $q->fetch();
    if ($hit && $hit['target'] === 'item') $itemId = (int) $hit['target_id'];
    elseif ($hit && $hit['target'] === 'location') $placeId = (int) $hit['target_id'];
    elseif (isset($_GET['c'])) $error = "Der Code $code gehört zu keinem Gerät und keinem Standort.";
}
$item = $itemId ? gw_item($itemId) : null;
if ($item && $item['status'] === 'ausgemustert') { $error = "{$item['name']} ist ausgemustert."; $item = null; }
$place = !$item && $placeId && isset($locs[$placeId]) ? $placeId : null;
$tpl = null;
if (isset($_GET['vorlage']) && !$item && !$place) {
    $q = $db->prepare('SELECT * FROM gw_templates WHERE id = ?');
    $q->execute([(int) $_GET['vorlage']]);
    $tpl = $q->fetch() ?: null;
}

// Zum gewählten Gerät bzw. Standort: zugeordnete Vorlagen (mit Fälligkeit) und alle weiteren passenden
$assigned = $others = [];
if ($item || $place) {
    $assigned = $item ? gw_due(null, $item['id']) : gw_due(null, null, $place);
    $q = $db->prepare('SELECT id, name, interval_months, is_external FROM gw_templates WHERE target = ? ORDER BY name');
    $q->execute([$item ? 'item' : 'location']);
    $others = array_values(array_filter($q->fetchAll(), fn($t) => !in_array($t['id'], array_column($assigned, 'template_id'), true)));
}

// Suche: Geräte (Name, Hersteller, Seriennummer, Code) und Standorte (Name)
$foundItems = $foundPlaces = [];
if ($search !== '' && !$item && !$place) {
    // Mit gewählter Vorlage nur das, wofür sie gilt: Geräte bzw. Standorte
    $q = $db->prepare("SELECT i.id, i.name, i.location_id, i.serial FROM gw_items i LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id
        WHERE i.status <> 'ausgemustert' AND CONCAT_WS(' ', i.name, i.manufacturer, i.serial, k.code) LIKE ? ORDER BY i.name LIMIT 20");
    $q->execute(['%' . addcslashes($search, '%_\\') . '%']);
    $foundItems = ($tpl['target'] ?? 'item') === 'item' ? $q->fetchAll() : [];
    $foundPlaces = ($tpl['target'] ?? 'location') === 'location' ? array_slice(array_filter($locs, fn($l) => mb_stripos($l['name'], $search) !== false), 0, 10, true) : [];
}
// Prüfvorlagen mit ihren Fälligkeiten (Liste unten bzw. die gewählte Vorlage)
$due = !$item && !$place ? gw_due() : [];
$templates = !$item && !$place && !$tpl && $search === '' ? $db->query('SELECT * FROM gw_templates ORDER BY name')->fetchAll() : [];
$ofTpl = fn(int $id) => array_values(array_filter($due, fn($d) => (int) $d['template_id'] === $id));
// Fahrzeuge der Inventur: für Standortvorlagen, die noch keinem oder einem weiteren Standort gelten
$vehiclePlaces = array_filter(array_map('intval', $db->query('SELECT location_id FROM fz_vehicles WHERE location_id IS NOT NULL AND archived = 0 ORDER BY sort, short')->fetchAll(PDO::FETCH_COLUMN)), fn($l) => isset($locs[$l]));

$title = 'Prüfung durchführen';
require __DIR__ . '/../../../admin.php';
// Absolute Adressen: das Fenster lässt sich von jeder Seite aus öffnen (Menü), relative Links zeigten dann ins falsche Verzeichnis
$to = fn(string $page) => $h(gw_url($page));
// Suchtreffer; mit gewählter Vorlage führen sie gleich ins Protokoll
$results = function () use ($foundPlaces, $foundItems, $tpl, $to, $h) { ?>
<?php if ($foundPlaces || $foundItems): ?>
<ul class="rows">
<?php foreach ($foundPlaces as $lid => $l): ?>  <li><a<?= $tpl ? '' : ' data-dialog' ?> href="<?= $to($tpl ? "pruefung.php?ort=$lid&vorlage={$tpl['id']}" : "durchfuehren.php?ort=$lid") ?>"><?= $h($l['name']) ?></a><small>Standort<?= $l['parent_id'] ? ' in ' . $h(gw_location_path($l['parent_id'])) : '' ?></small></li>
<?php endforeach ?>
<?php foreach ($foundItems as $i): ?>  <li><a<?= $tpl ? '' : ' data-dialog' ?> href="<?= $to($tpl ? "pruefung.php?geraet={$i['id']}&vorlage={$tpl['id']}" : "durchfuehren.php?geraet={$i['id']}") ?>"><?= $h($i['name']) ?></a><small><?= $h(implode(' · ', array_filter([$i['serial'] !== '' ? 'Seriennr. ' . $i['serial'] : '', gw_location_path($i['location_id'])]))) ?></small></li>
<?php endforeach ?>
</ul>
<?php else: ?><p class="muted">Nichts gefunden.</p><?php endif ?>
<?php };
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($item || $place): ?>
<p class="lead"><?= $item ? 'Gerät' : 'Standort' ?>: <strong><?= $h($item ? $item['name'] : gw_location_path($place)) ?></strong><?= $item && $item['location_id'] ? ' <small class="muted">' . $h(gw_location_path($item['location_id'])) . '</small>' : '' ?>
  · <a data-dialog href="<?= $to('durchfuehren.php') ?>">ändern</a></p>
<?php if ($place): ?><p class="muted">Bei einer Standortprüfung kommt die Beladung dazu: jedes Gerät darin einzeln, nach Fächern.</p><?php endif ?>
<?php if ($assigned || $others): ?>
<form class="form" method="get" action="<?= $to('pruefung.php') ?>" target="_self">
  <input type="hidden" name="<?= $item ? 'geraet' : 'ort' ?>" value="<?= $item ? $item['id'] : $place ?>">
  <label>Prüfung<select name="vorlage" required autofocus>
<?php if ($assigned): ?>    <optgroup label="<?= $item ? 'Für dieses Gerät' : 'Für diesen Standort' ?>">
<?php foreach ($assigned as $c): ?>      <option value="<?= $c['template_id'] ?>"><?= $h($c['template'] . ($c['is_external'] ? ' (extern)' : '') . ' – ' . gw_due_label($c['next_due'])) ?></option>
<?php endforeach ?>    </optgroup>
<?php endif ?>
<?php if ($others): ?>    <optgroup label="Weitere Vorlagen">
<?php foreach ($others as $t): ?>      <option value="<?= $t['id'] ?>"><?= $h($t['name'] . ($t['is_external'] ? ' (extern)' : '') . ' – alle ' . $t['interval_months'] . ' Monate') ?></option>
<?php endforeach ?>    </optgroup>
<?php endif ?>
  </select><?php if ($others): ?><small>Eine weitere Vorlage gilt ab dem Bestätigen der Prüfung für <?= $item ? 'dieses Gerät' : 'diesen Standort' ?>, mit Frist.</small><?php endif ?></label>
  <p class="actions"><button type="submit" class="cta"><?= icon('check') ?>Prüfung beginnen</button><a href="<?= $to('faellig.php') ?>">Abbrechen</a></p>
</form>
<?php else: ?>
<p>Es gibt noch keine Prüfvorlage für <?= $item ? 'Geräte' : 'Standorte' ?>. <a href="<?= $to('vorlagen.php') ?>">Prüfvorlagen</a>: neue anlegen<?= $place ? ' mit „Geprüft wird: ein Standort samt Beladung“' : '' ?>.</p>
<?php endif ?>
<?php elseif ($tpl): $rows = $ofTpl((int) $tpl['id']); $forPlace = $tpl['target'] === 'location' ?>
<p class="lead">Prüfung: <strong><?= $h($tpl['name']) ?></strong><?= $tpl['is_external'] ? ' <small class="muted">extern: ' . $h($tpl['external_body']) . '</small>' : '' ?> · <a data-dialog href="<?= $to('durchfuehren.php') ?>">ändern</a></p>
<?php if ($forPlace): $others = array_diff($vehiclePlaces, array_column($rows, 'place_id')) ?>
<?php if ($rows): ?>
<ul class="rows">
<?php foreach ($rows as $r): ?>  <li><a href="<?= $to("pruefung.php?ort={$r['place_id']}&vorlage={$tpl['id']}") ?>"><?= $h($r['item']) ?></a><small><?= $h(gw_due_label($r['next_due'])) ?></small></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if ($others): ?>
<h2><?= $rows ? 'Anderes Fahrzeug' : 'Welches Fahrzeug?' ?></h2>
<ul class="rows">
<?php foreach ($others as $lid): ?>  <li><a href="<?= $to("pruefung.php?ort=$lid&vorlage={$tpl['id']}") ?>"><?= $h(gw_location_path($lid)) ?></a><small>gilt ab dem Bestätigen auch hier</small></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php else: $open = array_values(array_filter($rows, fn($r) => gw_due_state($r['next_due']) !== 'ok')) ?>
<form class="form" method="get"><input type="hidden" name="vorlage" value="<?= $tpl['id'] ?>">
  <label>Gerät suchen<input name="q" type="search" value="<?= $h($search) ?>" maxlength="80" autocomplete="off" placeholder="Name, Seriennummer oder Code"></label>
  <p class="actions"><button type="submit" class="ghost"><?= icon('search') ?>Suchen</button></p>
</form>
<?php if ($search !== '') $results() ?>
<?php if ($rows): ?>
<?php if (count($open ?: $rows) > 1): ?><p><a class="ghost" href="<?= $to('sammelpruefung.php?vorlage=' . $tpl['id'] . '&geraete=' . implode(',', array_column($open ?: $rows, 'item_id'))) ?>"><?= icon('check') ?>Sammelprüfung: <?= $open ? 'die ' . count($open) . ' fälligen' : 'alle ' . count($rows) ?> Geräte</a></p><?php endif ?>
<ul class="rows">
<?php foreach ($rows as $r): ?>  <li><span><strong><?= $h($r['item']) ?></strong><br><small><?= $h(gw_location_path($r['location_id']) ?: 'ohne Standort') ?></small></span><span><small><?= $h(gw_due_label($r['next_due'])) ?></small> <a href="<?= $to("pruefung.php?geraet={$r['item_id']}&vorlage={$tpl['id']}") ?>"><?= $tpl['is_external'] ? 'eintragen' : 'prüfen' ?></a></span></li>
<?php endforeach ?>
</ul>
<?php else: ?><p class="muted">Diese Prüfung gilt noch für kein Gerät. Gerät suchen; die Prüfung gilt dann ab dem Bestätigen auch für dieses Gerät.</p><?php endif ?>
<?php endif ?>
<?php else: ?>
<form class="form" method="get">
  <label>Was wird geprüft?<input name="q" type="search" value="<?= $h($search) ?>" required maxlength="80" autofocus autocomplete="off" placeholder="Gerät, Seriennummer, Standort oder Code"></label>
  <p class="actions"><button type="submit" class="cta"><?= icon('search') ?>Suchen</button><a href="<?= $to('faellig.php') ?>">Abbrechen</a></p>
</form>
<p><a class="ghost" href="<?= $to('scan.php?pruefen') ?>"><?= icon('scan') ?>Code mit der Kamera scannen</a></p>
<?php if ($search !== ''): ?>
<?php $results() ?>
<?php elseif ($templates): ?>
<?php $placeTpl = array_filter($templates, fn($t) => $t['target'] === 'location'); $itemTpl = array_filter($templates, fn($t) => $t['target'] === 'item') ?>
<?php if ($placeTpl): ?>
<h2>Fahrzeuge und Standorte</h2>
<ul class="rows">
<?php foreach ($placeTpl as $t): $rows = $ofTpl((int) $t['id']) ?>
<?php foreach ($rows as $r): ?>  <li><a href="<?= $to("pruefung.php?ort={$r['place_id']}&vorlage={$t['id']}") ?>"><?= $h($t['name']) ?></a><small><?= $h($r['item'] . ' · ' . gw_due_label($r['next_due'])) ?></small></li>
<?php endforeach ?>
<?php if (!$rows): ?>  <li><a data-dialog href="<?= $to("durchfuehren.php?vorlage={$t['id']}") ?>"><?= $h($t['name']) ?></a><small>noch keinem Fahrzeug zugeordnet</small></li>
<?php endif ?>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if ($itemTpl): ?>
<h2>Geräte</h2>
<ul class="rows">
<?php foreach ($itemTpl as $t): $rows = $ofTpl((int) $t['id']); $open = count(array_filter($rows, fn($r) => gw_due_state($r['next_due']) !== 'ok')) ?>
  <li><a data-dialog href="<?= $to("durchfuehren.php?vorlage={$t['id']}") ?>"><?= $h($t['name']) ?></a><small><?= $rows ? count($rows) . ' Gerät' . (count($rows) === 1 ? '' : 'e') . ($open ? " · $open fällig" : '') : 'noch keinem Gerät zugeordnet' ?><?= $t['is_external'] ? ' · extern' : '' ?></small></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php else: ?>
<p class="muted">Noch keine Prüfvorlagen. <a href="<?= $to('vorlagen.php') ?>">Prüfvorlagen</a>: neue anlegen.</p>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
