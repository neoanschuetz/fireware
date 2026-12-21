<?php
// Ein Kartenobjekt anlegen oder bearbeiten, als Fenster. ?neu (aus der Karte mit &lat=…&lng=…): erst die Art wählen, dann das Formular
// mit den Feldern dieser Art (&art=…). Linien und Flächen zeichnet man danach in der Karte. ?id=…: bearbeiten, Foto, Dokumente
// (PDF/Bild, z. B. Feuerwehrplan; km_file_upload), löschen.
// Ohne Fenster per POST (logic/karte.js, Antwort JSON): action=move (Punkt gezogen), action=geom (Linie/Fläche gezeichnet). Schreiben „Karte“.
require __DIR__ . '/../../../karte.php';
$user = auth_require('../../login.php', 'karte');
km_require_write();
$db = db();
$kinds = km_kinds();
$objects = km_objects();
$entry = isset($_GET['id']) ? ($objects[(int) $_GET['id']] ?? null) : null;
if (isset($_GET['id']) && !$entry) { http_response_code(404); exit('Dieses Objekt gibt es nicht (mehr).'); }
$kind = $kinds[(int) ($_POST['kind_id'] ?? $_GET['art'] ?? $entry['kind_id'] ?? 0)] ?? null;
if ($entry && $kind && $kind['geometry'] !== $kinds[$entry['kind_id']]['geometry']) $kind = $kinds[$entry['kind_id']]; // Art nur gleicher Geometrie
$error = null;
$back = $entry ? 'index.php?id=' . $entry['id'] : 'index.php';
$json = function (int $code, array $out): never { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($out)); };
// Objekte, auf die ein Verweis-Feld zeigen darf (Arten nach Namen)
$targets = fn(array $f) => array_filter($objects, fn($o) => in_array(mb_strtolower($kinds[$o['kind_id']]['name']), array_map('mb_strtolower', $f['ref']), true) && $o['id'] !== ($entry['id'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';
    if (in_array($action, ['move', 'geom'], true)) {
        if (!auth_token_ok() || !$entry) $json(422, ['error' => 'Das ging nicht. Bitte die Seite neu laden.']);
        $g = $kinds[$entry['kind_id']]['geometry'];
        $geom = $action === 'move' ? km_geom([km_num($_POST['lat'] ?? ''), km_num($_POST['lng'] ?? '')], 'point') : km_geom((string) ($_POST['geom'] ?? ''), $g);
        if ($geom === null || ($action === 'move') !== ($g === 'point')) $json(422, ['error' => 'Die Lage ließ sich nicht speichern.']);
        $c = km_center($geom, $g);
        $db->prepare('UPDATE map_objects SET geom = ?, lat = ?, lng = ? WHERE id = ?')->execute([$geom ? json_encode($geom) : null, $c[0] ?? null, $c[1] ?? null, $entry['id']]);
        if ($action === 'geom') $_SESSION['flash'] = $geom ? 'Gespeichert.' : 'Gespeichert, aber noch ohne Verlauf.';
        $json(200, ['ok' => true]);
    }
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($action === 'delete' && $entry) {
        if ($entry['photo']) @unlink((string) gw_photo_path($entry['photo']));
        km_file_delete($entry['id']);
        $db->prepare('DELETE FROM map_objects WHERE id = ?')->execute([$entry['id']]);
        km_go('index.php', "„{$entry['label']}“ ist gelöscht.");
    } elseif (!$kind) $error = 'Bitte die Art wählen.';
    else {
        $vals = [];
        // Formularfelder heißen nach dem Feldschlüssel (hex), so passen sie auch nach einem Wechsel der Art zum gleich benannten Feld
        foreach ($kind['def'] as $f) {
            $raw = trim(km_str(is_array($_POST['f'] ?? null) ? ($_POST['f'][bin2hex($f['key'])] ?? '') : ''));
            if ($raw === '') continue;
            $v = match ($f['type']) {
                'zahl' => km_num($raw),
                'datum' => km_date($raw),
                'auswahl' => in_array($raw, $f['options'], true) ? $raw : null,
                'janein' => $raw === '1',
                'verweis' => isset($targets($f)[(int) $raw]) ? (int) $raw : null,
                default => mb_substr($raw, 0, 300),
            };
            if ($v === null) { $error = "„{$f['label']}“: bitte " . (['zahl' => 'eine Zahl eintragen (z. B. 4,5)', 'datum' => 'ein Datum eintragen'][$f['type']] ?? 'neu wählen') . '.'; break; }
            $vals[$f['key']] = $v;
        }
        $geom = $entry['geom'] ?? null;
        if ($kind['geometry'] === 'point') {
            $geom = km_geom([km_num($_POST['lat'] ?? ''), km_num($_POST['lng'] ?? '')], 'point');
            if (!$error && !$geom) $error = 'Bitte die Lage angeben: in die Karte tippen oder Breite und Länge eintragen.';
        }
        if (!$error) {
            $c = km_center($geom ?: null, $kind['geometry']);
            $f = ['kind_id' => $kind['id'], 'name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80), 'geom' => $geom ? json_encode($geom) : null,
                'lat' => $c[0] ?? null, 'lng' => $c[1] ?? null, 'vals' => $vals ? json_encode($vals, JSON_UNESCAPED_UNICODE) : null, 'note' => trim((string) ($_POST['note'] ?? ''))];
            if ($entry) $db->prepare('UPDATE map_objects SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $entry['id']]);
            else $db->prepare('INSERT INTO map_objects (' . implode(', ', array_keys($f)) . ', created_by) VALUES (' . str_repeat('?, ', count($f)) . '?)')->execute([...array_values($f), $user['id']]);
            $id = $entry['id'] ?? (int) $db->lastInsertId();
            $photoError = gw_save_photo($_FILES['photo'] ?? [], "karte-$id");
            if (($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && !$photoError) $db->prepare('UPDATE map_objects SET photo = ? WHERE id = ?')->execute(["karte-$id", $id]);
            elseif (!empty($_POST['photo_remove']) && $entry && $entry['photo']) {
                @unlink((string) gw_photo_path($entry['photo']));
                $db->prepare('UPDATE map_objects SET photo = NULL WHERE id = ?')->execute([$id]);
            }
            if ($entry && is_array($_POST['file_remove'] ?? null)) km_file_delete($id, array_map('intval', $_POST['file_remove']));
            $fileErrors = km_file_upload($id, $_FILES['files'] ?? [], $user['id']);
            $msg = ($entry ? 'Gespeichert.' : 'Angelegt.') . ($photoError ? " Foto: $photoError" : '') . ($fileErrors ? ' Dokumente: ' . implode(' ', $fileErrors) : '');
            km_go('index.php?id=' . $id . (!$entry && $kind['geometry'] !== 'point' ? '&zeichnen=1' : ''), $msg . (!$entry && $kind['geometry'] !== 'point' ? ' Jetzt in die Karte zeichnen.' : ''));
        }
    }
    http_response_code(422);
}
$title = $entry ? 'Objekt bearbeiten' : ($kind ? 'Neu: ' . $kind['name'] : 'Neues Objekt');
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$coords = array_filter(['lat' => $_GET['lat'] ?? null, 'lng' => $_GET['lng'] ?? null], fn($v) => $v !== null);
$layers = km_layers();
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if (!$entry && !$kind): // Schritt 1: Art wählen ?>
<?php if (!$kinds): ?>
<p>Noch keine Arten. Zuerst eine Ebene und darin eine Art anlegen, z. B. Ebene „Wasser“ mit der Art „Unterflurhydrant“.</p>
<p class="actions"><a class="cta" href="ebene.php?neu" data-dialog><?= icon('folder-plus') ?>Neue Ebene</a></p>
<?php else: ?>
<p class="muted">Was ist hier?<?= $coords ? '' : ' Punkte setzt man am einfachsten durch Tippen in die Karte.' ?></p>
<?php foreach ($layers as $l): $lk = array_filter($kinds, fn($k) => $k['layer_id'] === $l['id'] && (!$coords || $k['geometry'] === 'point')); if (!$lk) continue ?>
<h3 class="map-pick-head"><?= $h($l['name']) ?></h3>
<ul class="map-pick">
<?php foreach ($lk as $k): ?>  <li><a href="objekt.php?<?= $h(http_build_query(['neu' => '', 'art' => $k['id']] + $coords)) ?>"><i class="map-chip <?= $k['geometry'] ?>" style="--c:<?= $h($k['color']) ?>"><?= $k['geometry'] === 'point' ? $h($k['short']) : '' ?></i><?= $h($k['name']) ?><?= $k['geometry'] !== 'point' ? ' <small>(' . KM_GEOMS[$k['geometry']] . ', danach zeichnen)</small>' : '' ?></a></li>
<?php endforeach ?>
</ul>
<?php endforeach ?>
<?php endif ?>
<?php else: // Schritt 2: Formular ?>
<form class="form wide" method="post" enctype="multipart/form-data"><?= $token ?><input type="hidden" name="action" value="save">
<?php if ($entry): $same = array_filter($kinds, fn($k) => $k['geometry'] === $kind['geometry']) ?>
  <label>Art<select name="kind_id">
<?php foreach ($same as $k): ?>    <option value="<?= $k['id'] ?>"<?= $k['id'] === $kind['id'] ? ' selected' : '' ?>><?= $h($layers[$k['layer_id']]['name'] . ' › ' . $k['name']) ?></option>
<?php endforeach ?>
  </select><small>Nach dem Wechsel und Speichern zeigt das Formular die Felder der neuen Art; gleich benannte Felder behalten ihren Wert.</small></label>
<?php else: ?>  <input type="hidden" name="kind_id" value="<?= $kind['id'] ?>">
  <p class="muted"><i class="map-chip <?= $kind['geometry'] ?>" style="--c:<?= $h($kind['color']) ?>"><?= $kind['geometry'] === 'point' ? $h($kind['short']) : '' ?></i> <?= $h($layers[$kind['layer_id']]['name'] . ' › ' . $kind['name']) ?> · <a href="objekt.php?<?= $h(http_build_query(['neu' => ''] + $coords)) ?>">andere Art</a></p>
<?php endif ?>
  <label>Name oder Nummer <small>(freiwillig)</small><input name="name" maxlength="80" value="<?= $h((string) ($_POST['name'] ?? $entry['name'] ?? '')) ?>" placeholder="z. B. H 12, Gerätehaus Mariakirchen"></label>
<?php if ($kind['geometry'] === 'point'): $g = $entry['geom'] ?? null ?>
  <div class="pair"><label>Breite<input name="lat" inputmode="decimal" required value="<?= $h((string) ($_POST['lat'] ?? $g[0] ?? $coords['lat'] ?? '')) ?>" placeholder="48.5355"></label>
    <label>Länge<input name="lng" inputmode="decimal" required value="<?= $h((string) ($_POST['lng'] ?? $g[1] ?? $coords['lng'] ?? '')) ?>" placeholder="12.8640"></label></div>
<?php endif ?>
<?php foreach ($kind['def'] as $f): $i = bin2hex($f['key']);
    $cur = $_SERVER['REQUEST_METHOD'] === 'POST' ? km_str(is_array($_POST['f'] ?? null) ? ($_POST['f'][$i] ?? '') : '') : (isset($entry['vals'][$f['key']]) ? $entry['vals'][$f['key']] : '');
    $label = $h($f['label']) . ($f['unit'] !== '' ? ' <small>(' . $h($f['unit']) . ')</small>' : ''); ?>
<?php if ($f['type'] === 'auswahl'): ?>  <label><?= $label ?><select name="f[<?= $i ?>]"><option value="">–</option><?php foreach ($f['options'] as $opt): ?><option<?= (string) $cur === $opt ? ' selected' : '' ?>><?= $h($opt) ?></option><?php endforeach ?></select></label>
<?php elseif ($f['type'] === 'janein'): $cur = is_bool($cur) ? ($cur ? '1' : '0') : (string) $cur ?>  <label><?= $label ?><select name="f[<?= $i ?>]"><option value="">–</option><option value="1"<?= $cur === '1' ? ' selected' : '' ?>>Ja</option><option value="0"<?= $cur === '0' ? ' selected' : '' ?>>Nein</option></select></label>
<?php elseif ($f['type'] === 'verweis'): ?>  <label><?= $label ?><select name="f[<?= $i ?>]"><option value="">–</option><?php foreach ($targets($f) as $o): ?><option value="<?= $o['id'] ?>"<?= (string) $cur === (string) $o['id'] ? ' selected' : '' ?>><?= $h($o['label']) ?></option><?php endforeach ?></select></label>
<?php elseif ($f['type'] === 'datum'): ?>  <label><?= $label ?><input type="date" name="f[<?= $i ?>]" value="<?= $h((string) $cur) ?>"></label>
<?php elseif ($f['type'] === 'zahl'): ?>  <label><?= $label ?><input name="f[<?= $i ?>]" inputmode="decimal" value="<?= $h(is_float($cur) || is_int($cur) ? str_replace('.', ',', (string) $cur) : (string) $cur) ?>"></label>
<?php else: ?>  <label><?= $label ?><input name="f[<?= $i ?>]" maxlength="300" value="<?= $h((string) $cur) ?>"></label>
<?php endif ?>
<?php endforeach ?>
  <label>Hinweis<textarea name="note" rows="2" placeholder="z. B. Zufahrt nur von Norden, Schlüssel im Depot"><?= $h((string) ($_POST['note'] ?? $entry['note'] ?? '')) ?></textarea></label>
  <label>Foto <small>(freiwillig, z. B. um einen Unterflurhydranten im Schnee zu finden)</small><input type="file" name="photo" accept="image/*"></label>
<?php if ($entry && $entry['photo'] && gw_photo_path($entry['photo'])): ?>  <label class="check"><input type="checkbox" name="photo_remove" value="1"> Vorhandenes Foto entfernen</label>
<?php endif ?>
  <label>Dokumente <small>(freiwillig, PDF oder Bild, z. B. Feuerwehrplan; im Einsatz auch ohne Netz verfügbar, wenn vorher gespeichert)</small><input type="file" name="files[]" multiple accept=".pdf,application/pdf,image/jpeg,image/png,image/webp"></label>
<?php foreach ($entry ? (km_files()[$entry['id']] ?? []) : [] as $f): ?>  <label class="check"><input type="checkbox" name="file_remove[]" value="<?= $f['id'] ?>"> „<?= $h($f['file_name']) ?>“ (<?= km_size($f['size']) ?>) entfernen</label>
<?php endforeach ?>
  <p class="actions"><button type="submit" class="cta"><?= $entry ? 'Speichern' : 'Anlegen' ?></button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php if ($entry): ?>
<form class="delete" method="post" data-confirm="„<?= $h($entry['label']) ?>“ löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Objekt löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
