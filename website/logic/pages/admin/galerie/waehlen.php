<?php
// Bilder für ein Fahrzeug (?fahrzeug=…) oder einen Einsatz (?einsatz=…) wählen, als Fenster: Bilder der Galerie ankreuzen
// und/oder ein neues hochladen (landet in der Galerie und gleich dabei). Braucht „Galerie“ und das Recht der Anwendung.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../galerie.php';
$user = auth_require('../../login.php', 'galerie');
$for = isset($_GET['fahrzeug']) ? ['fz_images', 'vehicle_id', (int) $_GET['fahrzeug'], 'fahrzeuge', "../fahrzeuge/index.php?id=%d&tab=website"]
    : ['ez_images', 'incident_id', (int) ($_GET['einsatz'] ?? 0), 'einsaetze', '../einsaetze/index.php'];
[$table, $key, $id, $right, $back] = $for;
if (!auth_can_write('galerie') || !auth_can_write($right)) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$target = $table === 'fz_images' ? db()->query("SELECT short AS label FROM fz_vehicles WHERE id = $id")->fetch() : db()->query("SELECT CONCAT(DATE_FORMAT(date, '%d.%m.%Y'), ' ', keyword) AS label FROM ez_incidents WHERE id = $id")->fetch();
if (!$target) { http_response_code(404); exit('Nicht gefunden.'); }
$back = sprintf($back, $id);
$have = array_column(gl_attached($table, $key, $id), 'name');
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $names = array_values(array_intersect(array_diff((array) ($_POST['images'] ?? []), $have), array_keys(gl_my_images())));
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    else {
        if (($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $alt = trim((string) ($_POST['alt'] ?? ''));
            if ($alt === '') $error = 'Bitte beim neuen Bild beschreiben, was darauf zu sehen ist.';
            else {
                $into = isset(gl_my_albums()[(int) ($_POST['album'] ?? 0)]) ? (int) $_POST['album'] : (int) array_key_first(gl_my_albums());
                [$name, $error] = gl_add($_FILES['file'], $alt, (string) ($_POST['credit'] ?? ''), $user['id'], $into);
                if ($name) $names[] = $name;
            }
        }
        if (!$error) {
            $n = gl_attach($table, $key, $id, $names);
            $_SESSION['flash'] = $n ? ($n === 1 ? 'Ein Bild' : "$n Bilder") . ' hinzugefügt.' : 'Nichts geändert.';
            header("Location: $back", true, 303);
            exit;
        }
    }
    http_response_code(422);
}
$title = "Bilder für {$target['label']}";
require __DIR__ . '/../../../admin.php';
$chosen = (array) ($_POST['images'] ?? []);
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post" enctype="multipart/form-data"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <fieldset><legend>Aus der Galerie</legend>
<?php $free = array_diff_key(gl_my_images(), array_flip($have)) ?>
<?php if ($free): ?>
    <ul class="pick">
<?php foreach ($free as $img): ?>      <li><label><input type="checkbox" name="images[]" value="<?= $h($img['name']) ?>"<?= in_array($img['name'], $chosen, true) ? ' checked' : '' ?>><img src="../../assets/galerie/<?= $h($img['name']) ?>-klein.jpg" alt="" loading="lazy"><span><?= $h($img['alt'] ?: $img['name']) ?></span></label></li>
<?php endforeach ?>
    </ul>
<?php else: ?>    <p class="muted">Alle Bilder der Galerie sind schon dabei.</p>
<?php endif ?>
  </fieldset>
  <fieldset><legend>Oder neu hochladen</legend>
    <label>Bild<input name="file" type="file" accept="image/jpeg,image/png,image/webp"></label>
    <label>Beschreibung<input name="alt" maxlength="255" value="<?= $h((string) ($_POST['alt'] ?? '')) ?>"></label>
    <label>Bildquelle<input name="credit" maxlength="120" value="<?= $h((string) ($_POST['credit'] ?? '')) ?>" placeholder="z. B. Feuerwehr Mariakirchen"></label>
    <label>Album<select name="album"><?php foreach (gl_my_albums() as $a): ?><option value="<?= $a['id'] ?>"<?= (int) $a['id'] === (int) ($_POST['album'] ?? ($table === 'fz_images' ? 2 : 1)) ? ' selected' : '' ?>><?= $h($a['name']) ?></option><?php endforeach ?></select></label>
  </fieldset>
  <p class="actions"><button type="submit" class="cta">Hinzufügen</button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php require __DIR__ . '/../../../footer.php'; ?>
