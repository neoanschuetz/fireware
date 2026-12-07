<?php
// „Prüfen“ als Fenster (dialog.js), zwei Wege in den Bericht (pruefung.php):
// - erst die Prüfvorlage (Liste unten): eine Vorlage für Geräte öffnet den Bericht mit allen ihren Geräten (fällige zuerst), eine für
//   Fahrzeuge bzw. Standorte den Bericht dieses Standorts samt Beladung;
// - erst was geprüft wird (Gerät oder Standort: suchen, Code abtippen, über scan.php?pruefen scannen), dann die Vorlage; oben die
//   schon geltenden mit Fälligkeit, darunter alle weiteren (die gilt ab dem Abschließen).
// ?q=… sucht, ?c=CODE, ?geraet=…, ?ort=…, ?vorlage=… (Vorlage, die noch für nichts gilt: Fahrzeug wählen oder Geräte hinzufügen)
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
$all = $db->query('SELECT * FROM gw_templates ORDER BY name')->fetchAll();
$tpl = null;
foreach ($all as $t) if (!$item && !$place && (int) $t['id'] === (int) ($_GET['vorlage'] ?? 0)) $tpl = $t;

// Zum gewählten Gerät bzw. Standort: die schon geltenden Vorlagen (mit Fälligkeit) und alle weiteren
$assigned = $others = [];
if ($item || $place) {
    $assigned = $item ? gw_due(null, $item['id']) : gw_due(null, null, $place);
    $others = array_values(array_filter($all, fn($t) => !in_array($t['id'], array_column($assigned, 'template_id'), true)));
}

// Suche: Geräte (Name, Hersteller, Seriennummer, Code) und Standorte (Name)
$foundItems = $foundPlaces = [];
if ($search !== '' && !$item && !$place) {
    $q = $db->prepare("SELECT i.id, i.name, i.location_id, i.serial FROM gw_items i LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id
        WHERE i.status <> 'ausgemustert' AND CONCAT_WS(' ', i.name, i.manufacturer, i.serial, k.code) LIKE ? ORDER BY i.name LIMIT 20");
    $q->execute(['%' . addcslashes($search, '%_\\') . '%']);
    $foundItems = $q->fetchAll();
    $foundPlaces = array_slice(array_filter($locs, fn($l) => mb_stripos($l['name'], $search) !== false), 0, 10, true);
}
// Für die Liste der Vorlagen: Fälligkeiten je Vorlage (Geräte und Standorte) und Fahrzeuge der Inventur
$due = !$item && !$place ? gw_due() : [];
$ofTpl = fn(int $id) => array_values(array_filter($due, fn($d) => (int) $d['template_id'] === $id));
$vehiclePlaces = array_filter(array_map('intval', $db->query('SELECT location_id FROM fz_vehicles WHERE location_id IS NOT NULL AND archived = 0 ORDER BY sort, short')->fetchAll(PDO::FETCH_COLUMN)), fn($l) => isset($locs[$l]));

$title = 'Prüfen';
require __DIR__ . '/../../../admin.php';
// Absolute Adressen: das Fenster lässt sich von jeder Seite aus öffnen (Menü), relative Links zeigten dann ins falsche Verzeichnis
$to = fn(string $page) => $h(gw_url($page));
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($item || $place): ?>
<p class="lead"><?= $item ? 'Gerät' : 'Standort' ?>: <strong><?= $h($item ? $item['name'] : gw_location_path($place)) ?></strong><?= $item && $item['location_id'] ? ' <small class="muted">' . $h(gw_location_path($item['location_id'])) . '</small>' : '' ?>
  · <a data-dialog href="<?= $to('durchfuehren.php') ?>">ändern</a></p>
<?php if ($place): ?><p class="muted">Geprüft wird der Standort samt Beladung: jedes Gerät darin einzeln, nach Fächern.</p><?php endif ?>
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
  </select><?php if ($others): ?><small>Eine weitere Vorlage gilt ab dem Abschließen auch für <?= $item ? 'dieses Gerät' : 'diesen Standort' ?>, mit Frist.</small><?php endif ?></label>
  <p class="actions"><button type="submit" class="cta"><?= icon('check') ?>Prüfen</button><a href="<?= $to('faellig.php') ?>">Abbrechen</a></p>
</form>
<?php else: ?>
<p>Es gibt noch keine Prüfvorlage. <a href="<?= $to('vorlagen.php?anlegen') ?>">Prüfvorlage anlegen</a>.</p>
<?php endif ?>
<?php elseif ($tpl): ?>
<p class="lead">Prüfung: <strong><?= $h($tpl['name']) ?></strong> · <a data-dialog href="<?= $to('durchfuehren.php') ?>">ändern</a></p>
<p class="muted">Diese Vorlage gilt noch für nichts. Ab dem Abschließen gilt sie für das, was geprüft wurde.</p>
<?php if ($vehiclePlaces): ?>
<h2>Ein Fahrzeug samt Beladung</h2>
<ul class="rows">
<?php foreach ($vehiclePlaces as $lid): ?>  <li><a href="<?= $to("pruefung.php?ort=$lid&vorlage={$tpl['id']}") ?>"><?= $h(gw_location_path($lid)) ?></a></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<h2>Geräte</h2>
<p><a class="ghost" href="<?= $to("pruefung.php?vorlage={$tpl['id']}") ?>"><?= icon('check') ?>Bericht beginnen und Geräte hinzufügen</a></p>
<?php else: ?>
<form class="form" method="get">
  <label>Was wird geprüft?<input name="q" type="search" value="<?= $h($search) ?>" required maxlength="80" autofocus autocomplete="off" placeholder="Gerät, Seriennummer, Standort oder Code"></label>
  <p class="actions"><button type="submit" class="cta"><?= icon('search') ?>Suchen</button><a href="<?= $to('faellig.php') ?>">Abbrechen</a></p>
</form>
<p><a class="ghost" href="<?= $to('scan.php?pruefen') ?>"><?= icon('scan') ?>Code mit der Kamera scannen</a></p>
<?php if ($search !== ''): ?>
<?php if ($foundPlaces || $foundItems): ?>
<ul class="rows">
<?php foreach ($foundPlaces as $lid => $l): ?>  <li><a data-dialog href="<?= $to("durchfuehren.php?ort=$lid") ?>"><?= $h($l['name']) ?></a><small>Standort<?= $l['parent_id'] ? ' in ' . $h(gw_location_path($l['parent_id'])) : '' ?></small></li>
<?php endforeach ?>
<?php foreach ($foundItems as $i): ?>  <li><a data-dialog href="<?= $to("durchfuehren.php?geraet={$i['id']}") ?>"><?= $h($i['name']) ?></a><small><?= $h(implode(' · ', array_filter([$i['serial'] !== '' ? 'Seriennr. ' . $i['serial'] : '', gw_location_path($i['location_id'])]))) ?></small></li>
<?php endforeach ?>
</ul>
<?php else: ?><p class="muted">Nichts gefunden.</p><?php endif ?>
<?php elseif ($all): ?>
<?php
// Je Vorlage: ihre Standorte (je ein Eintrag) und, wenn sie für Geräte gilt, ein Eintrag für den Bericht über alle ihre Geräte
$placeRows = $deviceRows = $nothing = [];
foreach ($all as $t) {
    $rows = $ofTpl((int) $t['id']);
    $places = array_filter($rows, fn($r) => $r['place_id'] !== null);
    $devices = array_filter($rows, fn($r) => $r['item_id'] !== null);
    foreach ($places as $r) $placeRows[] = [$t, $r];
    if ($devices) $deviceRows[] = [$t, count($devices), count(array_filter($devices, fn($r) => gw_due_state($r['next_due']) !== 'ok'))];
    if (!$rows) $nothing[] = $t;
}
?>
<?php if ($placeRows): ?>
<h2>Fahrzeuge und Standorte</h2>
<ul class="rows">
<?php foreach ($placeRows as [$t, $r]): ?>  <li><a href="<?= $to("pruefung.php?ort={$r['place_id']}&vorlage={$t['id']}") ?>"><?= $h($t['name']) ?></a><small><?= $h($r['item'] . ' · ' . gw_due_label($r['next_due'])) ?></small></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if ($deviceRows): ?>
<h2>Geräte</h2>
<ul class="rows">
<?php foreach ($deviceRows as [$t, $n, $open]): ?>  <li><a href="<?= $to("pruefung.php?vorlage={$t['id']}") ?>"><?= $h($t['name']) ?></a><small><?= $n ?> Gerät<?= $n === 1 ? '' : 'e' ?><?= $open ? " · $open fällig" : '' ?><?= $t['is_external'] ? ' · extern' : '' ?></small></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if ($nothing): ?>
<h2>Gilt noch für nichts</h2>
<ul class="rows">
<?php foreach ($nothing as $t): ?>  <li><a data-dialog href="<?= $to("durchfuehren.php?vorlage={$t['id']}") ?>"><?= $h($t['name']) ?></a><small>Fahrzeug wählen oder Geräte hinzufügen</small></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php else: ?>
<p class="muted">Noch keine Prüfvorlagen. <a href="<?= $to('vorlagen.php?anlegen') ?>">Prüfvorlage anlegen</a>.</p>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
