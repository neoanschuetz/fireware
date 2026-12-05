<?php
// Ein Album anlegen (?neu) oder bearbeiten (?id=…), als Fenster: Name und welche Rollen es sehen (keine angekreuzt = alle mit dem
// Recht Galerie). Gespeichert über die allgemeine Zugriffstabelle role_access (kind 'album'). Löschen nur, wenn es leer ist.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../galerie.php';
$user = auth_require('../../login.php', 'galerie');
if (!auth_can_write('galerie')) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$album = isset($_GET['id']) ? (gl_albums()[(int) $_GET['id']] ?? null) : null;
if (isset($_GET['id']) && (!$album || !access_allowed('album', (int) $album['id']))) { http_response_code(404); exit('Dieses Album gibt es nicht.'); }
$count = $album ? (int) db()->query('SELECT COUNT(*) FROM gl_images WHERE album_id = ' . (int) $album['id'])->fetchColumn() : 0;
$roles = roles();
$error = null;
$go = function (string $flash, string $to = 'index.php') {
    $_SESSION['flash'] = $flash;
    header("Location: $to", true, 303);
    exit;
};
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80);
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete' && $album) {
        if ($count || (int) $album['id'] === 1) $error = 'Nur ein leeres Album lässt sich löschen (und „Allgemein“ bleibt immer).';
        else { db()->prepare('DELETE FROM gl_albums WHERE id = ?')->execute([$album['id']]); access_delete('album', (int) $album['id']); $go("Album „{$album['name']}“ ist gelöscht."); }
    } elseif ($name === '') $error = 'Bitte einen Namen eingeben.';
    else {
        try {
            if ($album) { db()->prepare('UPDATE gl_albums SET name = ? WHERE id = ?')->execute([$name, $album['id']]); $id = (int) $album['id']; }
            else { db()->prepare('INSERT INTO gl_albums (name, sort) VALUES (?, (SELECT s FROM (SELECT COALESCE(MAX(sort), 0) + 1 AS s FROM gl_albums) x))')->execute([$name]); $id = (int) db()->lastInsertId(); }
            access_save('album', $id, (array) ($_POST['roles'] ?? []));
            gl_sync($id);
            $go("Album „{$name}“ ist gespeichert.", "index.php?album=$id");
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $error = 'Ein Album mit diesem Namen gibt es schon.';
        }
    }
    http_response_code(422);
}
$title = $album ? 'Album bearbeiten' : 'Neues Album';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$chosen = $_SERVER['REQUEST_METHOD'] === 'POST' ? array_map('intval', (array) ($_POST['roles'] ?? [])) : ($album ? access_roles('album', (int) $album['id']) : []);
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <label>Name<input name="name" required maxlength="80" value="<?= $h((string) ($_POST['name'] ?? $album['name'] ?? '')) ?>" placeholder="z. B. Jugendfeuerwehr, Übungen 2026"<?= $album ? '' : ' autofocus' ?>></label>
  <fieldset class="roles"><legend>Sichtbar für</legend>
<?php foreach ($roles as $rid => $rname): ?>    <label class="check"><input type="checkbox" name="roles[]" value="<?= $rid ?>"<?= in_array($rid, $chosen, true) ? ' checked' : '' ?>> <?= $h($rname) ?></label>
<?php endforeach ?>
    <small>Keine angekreuzt = alle mit dem Recht „Galerie“. <?= auth_can_write('benutzer') ? '' : 'Deine eigene Rolle bleibt immer dabei. ' ?> Auf der Website verwendete Bilder sind trotzdem öffentlich.</small>
  </fieldset>
  <p class="actions"><button type="submit" class="cta"><?= $album ? 'Speichern' : 'Anlegen' ?></button><a href="index.php">Abbrechen</a></p>
</form>
<?php if ($album && !$count && (int) $album['id'] !== 1): ?>
<form class="delete" method="post" data-confirm="Album löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Album löschen</button></form>
<?php elseif ($album): ?><p class="muted"><?= $count ?> Bild<?= $count === 1 ? '' : 'er' ?> in diesem Album<?= (int) $album['id'] === 1 ? '; „Allgemein“ bleibt immer.' : '; löschen geht, wenn es leer ist.' ?></p>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
