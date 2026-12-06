<?php
// „Prüfung durchführen“ als Fenster (dialog.js): erst wählen, was geprüft wird (Gerät oder Standort samt Beladung: suchen, Code
// abtippen, über scan.php?pruefen scannen oder ein Fahrzeug antippen), dann die Vorlage; weiter geht es im Protokoll (pruefung.php).
// Oben stehen die schon zugeordneten Vorlagen mit Fälligkeit, darunter alle weiteren passenden: die wird beim Bestätigen zugeordnet.
// ?q=… sucht, ?c=CODE, ?geraet=…, ?ort=…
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
    $q = $db->prepare("SELECT i.id, i.name, i.location_id, i.serial FROM gw_items i LEFT JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id
        WHERE i.status <> 'ausgemustert' AND CONCAT_WS(' ', i.name, i.manufacturer, i.serial, k.code) LIKE ? ORDER BY i.name LIMIT 20");
    $q->execute(['%' . addcslashes($search, '%_\\') . '%']);
    $foundItems = $q->fetchAll();
    $foundPlaces = array_slice(array_filter($locs, fn($l) => mb_stripos($l['name'], $search) !== false), 0, 10, true);
}
// Schnellwahl: Fahrzeuge der Inventur und Standorte mit eigener Prüfung
$quick = [];
if (!$item && !$place) {
    foreach ($db->query('SELECT location_id FROM fz_vehicles WHERE location_id IS NOT NULL AND archived = 0 ORDER BY sort, short')->fetchAll(PDO::FETCH_COLUMN) as $l) $quick[(int) $l] = true;
    foreach ($db->query('SELECT DISTINCT location_id FROM gw_location_templates')->fetchAll(PDO::FETCH_COLUMN) as $l) $quick[(int) $l] = true;
    $quick = array_filter(array_keys($quick), fn($l) => isset($locs[$l]));
}

$title = 'Prüfung durchführen';
require __DIR__ . '/../../../admin.php';
// Absolute Adressen: das Fenster lässt sich von jeder Seite aus öffnen (Menü), relative Links zeigten dann ins falsche Verzeichnis
$to = fn(string $page) => $h(gw_url($page));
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
<?php elseif ($quick): ?>
<h2>Fahrzeuge und Standorte</h2>
<ul class="rows">
<?php foreach ($quick as $lid): ?>  <li><a data-dialog href="<?= $to("durchfuehren.php?ort=$lid") ?>"><?= $h(gw_location_path($lid)) ?></a><small><?= $h(implode(', ', array_column(gw_due(null, null, $lid), 'template')) ?: 'noch keine Prüfung') ?></small></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
