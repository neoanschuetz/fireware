<?php
// Eine Art der Karte anlegen (?neu, &ebene=… vorgewählt) oder bearbeiten und löschen (?id=…), als Fenster. Schreiben „Karte“.
// Ebene, Name, Geometrie (Punkt, Linie, Fläche; fest, sobald es Objekte gibt), Kürzel und Farbe des Markers bzw. Farbe und Strichart,
// Felder als Text (km_fields): je Zeile „Name: Typ …“. Umbenannte oder entfernte Felder: die gespeicherten Werte bleiben im Objekt liegen.
require __DIR__ . '/../../../karte.php';
$user = auth_require('../../login.php', 'karte');
km_require_write();
$db = db();
$layers = km_layers();
$entry = isset($_GET['id']) ? (km_kinds()[(int) $_GET['id']] ?? null) : null;
if (isset($_GET['id']) && !$entry) { http_response_code(404); exit('Diese Art gibt es nicht.'); }
$used = $entry ? (int) $db->query('SELECT COUNT(*) FROM map_objects WHERE kind_id = ' . $entry['id'])->fetchColumn() : 0;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = [
        'layer_id' => isset($layers[(int) ($_POST['layer_id'] ?? 0)]) ? (int) $_POST['layer_id'] : null,
        'name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 60),
        'geometry' => $used ? $entry['geometry'] : (isset(KM_GEOMS[km_str($_POST['geometry'] ?? '')]) ? km_str($_POST['geometry']) : 'point'),
        'short' => mb_substr(trim((string) ($_POST['short'] ?? '')), 0, 3),
        'color' => isset(KM_COLORS[km_str($_POST['color'] ?? '')]) ? km_str($_POST['color']) : array_key_first(KM_COLORS),
        'dashed' => ($_POST['dashed'] ?? '') === '1' ? 1 : 0,
        'fields' => trim(str_replace("\r", '', (string) ($_POST['fields'] ?? ''))),
    ];
    $parsed = km_fields($f['fields']);
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete' && $entry) {
        if ($used) $error = "Diese Art haben noch $used Objekte. Erst diese löschen oder einer anderen Art geben.";
        else {
            $db->prepare('DELETE FROM map_kinds WHERE id = ?')->execute([$entry['id']]);
            km_go('index.php?gruppe=ebene-' . $entry['layer_id'], "Die Art „{$entry['name']}“ ist gelöscht.");
        }
    } elseif (!$f['layer_id']) $error = 'Bitte die Ebene wählen.';
    elseif ($f['name'] === '') $error = 'Bitte einen Namen eingeben, z. B. „Unterflurhydrant“.';
    elseif ($f['geometry'] === 'point' && $f['short'] === '') $error = 'Bitte ein Kürzel für den Marker eingeben, z. B. „U“.';
    elseif ($parsed['errors']) $error = 'Felder: ' . implode(' ', $parsed['errors']);
    else {
        try {
            if ($entry) $db->prepare('UPDATE map_kinds SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $entry['id']]);
            else $db->prepare('INSERT INTO map_kinds (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
            km_go('index.php?gruppe=art-' . ($entry['id'] ?? $db->lastInsertId()), $entry ? 'Gespeichert.' : "Die Art „{$f['name']}“ ist angelegt.");
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $error = 'Eine Art mit diesem Namen gibt es in der Ebene schon.';
        }
    }
    http_response_code(422);
}
$title = $entry ? 'Art bearbeiten' : 'Neue Art';
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, $default = '') => $_POST[$k] ?? $entry[$k] ?? $default;
$geometry = $used ? $entry['geometry'] : $v('geometry', 'point');
$color = $v('color', array_key_first(KM_COLORS));
$names = array_column(km_kinds(), 'name');
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if (!$layers): ?>
<p>Zuerst eine Ebene anlegen, z. B. „Wasser“.</p>
<p class="actions"><a class="cta" href="ebene.php?neu" data-dialog><?= icon('folder-plus') ?>Neue Ebene</a></p>
<?php else: ?>
<form class="form wide map-kind-form" method="post"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <div class="pair"><label>Ebene<select name="layer_id">
<?php foreach ($layers as $l): ?>      <option value="<?= $l['id'] ?>"<?= (int) $v('layer_id', $_GET['ebene'] ?? 0) === $l['id'] ? ' selected' : '' ?>><?= $h($l['name']) ?></option>
<?php endforeach ?>
    </select></label>
    <label>Name<input name="name" required maxlength="60" value="<?= $h((string) $v('name')) ?>" placeholder="z. B. Unterflurhydrant"></label></div>
  <fieldset><legend>Geometrie</legend>
<?php foreach (KM_GEOMS as $k => $label): ?>    <label class="check"><input type="radio" name="geometry" value="<?= $k ?>"<?= $k === $geometry ? ' checked' : '' ?><?= $used && $k !== $geometry ? ' disabled' : '' ?>> <?= $label ?></label>
<?php endforeach ?>
<?php if ($used): ?>    <small>Fest, weil es schon Objekte dieser Art gibt.</small>
<?php endif ?>
  </fieldset>
  <div class="pair"><label class="map-only-point">Kürzel im Marker<input name="short" maxlength="3" value="<?= $h((string) $v('short')) ?>" placeholder="z. B. U"></label>
    <label class="check map-no-point"><input type="checkbox" name="dashed" value="1"<?= $v('dashed') ? ' checked' : '' ?>> gestrichelt</label></div>
  <fieldset class="map-colors"><legend>Farbe</legend>
<?php foreach (KM_COLORS as $hex => $label): ?>    <label title="<?= $label ?>"><input type="radio" name="color" value="<?= $hex ?>"<?= $hex === $color ? ' checked' : '' ?> aria-label="<?= $label ?>"><i style="--c:<?= $hex ?>"></i></label>
<?php endforeach ?>
  </fieldset>
  <label>Felder <small>(je Zeile „Name: Typ“)</small><textarea name="fields" rows="7" spellcheck="false" placeholder="Ruhedruck: Zahl bar&#10;Fließdruck: Zahl bar&#10;Nennweite: Zahl DN&#10;Zustand: Auswahl In Ordnung, Mangel, Außer Betrieb&#10;Zuletzt geprüft: Datum&#10;Leitung: Verweis Wasserleitung"><?= $h((string) $v('fields')) ?></textarea></label>
  <details class="map-help"><summary>Welche Typen gibt es?</summary>
    <ul>
      <li><b>Text</b>, z. B. „Zufahrt: Text“</li>
      <li><b>Zahl</b> mit Einheit, z. B. „Inhalt: Zahl m³“</li>
      <li><b>Auswahl</b> mit Möglichkeiten, z. B. „Zustand: Auswahl In Ordnung, Mangel, Außer Betrieb“</li>
      <li><b>Datum</b>, z. B. „Zuletzt geprüft: Datum“</li>
      <li><b>Ja/Nein</b>, z. B. „Frostfrei: Ja/Nein“</li>
      <li><b>Verweis</b> auf Objekte einer anderen Art, z. B. „Leitung: Verweis Wasserleitung“<?= $names ? ' (Arten: ' . $h(implode(', ', $names)) . ')' : '' ?></li>
    </ul>
    <p>Gleich benannte Felder verschiedener Arten gehören zusammen: ein Filter „Ruhedruck ≥ 3“ gilt dann für Unter- und Überflurhydranten.</p>
  </details>
  <p class="actions"><button type="submit" class="cta"><?= $entry ? 'Speichern' : 'Anlegen' ?></button><a href="index.php">Abbrechen</a></p>
</form>
<?php if ($entry): ?>
<?php if ($used): ?><p class="muted"><?= $used === 1 ? 'Ein Objekt hat' : "$used Objekte haben" ?> diese Art, daher nicht löschbar.</p>
<?php else: ?><form class="delete" method="post" data-confirm="Art „<?= $h($entry['name']) ?>“ löschen?"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>"><button type="submit" name="action" value="delete" class="ghost">Art löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
