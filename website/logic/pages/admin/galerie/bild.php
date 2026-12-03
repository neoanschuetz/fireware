<?php
// Ein Bild der Galerie, als Fenster (?name=…): Beschreibung und Bildquelle ändern, sehen wo es verwendet wird, löschen.
// Löschen nimmt es auch bei Fahrzeugen und Einsätzen heraus; steht es in einer Textseite, geht Löschen erst, wenn es dort raus ist.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../galerie.php';
$user = auth_require('../../login.php', 'galerie');
if (!auth_can_write('galerie')) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$image = gl_image((string) ($_GET['name'] ?? ''));
if (!$image || !access_allowed('album', (int) $image['album_id'])) { http_response_code(404); exit('Dieses Bild gibt es nicht.'); }
$albums = gl_my_albums();
$used = gl_used($image['name']);
$inText = array_filter($used, fn($u) => str_starts_with($u, 'Textseite'));
$error = null;
$go = function (string $flash, string $to = 'index.php') {
    $_SESSION['flash'] = $flash;
    header("Location: $to", true, 303);
    exit;
};
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete') {
        if ($inText) $error = 'Das Bild steht noch in einer Textseite. Erst dort entfernen.';
        else { gl_delete($image['name']); $go('Das Bild ist gelöscht.'); }
    } else {
        $into = isset($albums[(int) ($_POST['album'] ?? 0)]) ? (int) $_POST['album'] : (int) $image['album_id'];
        db()->prepare('UPDATE gl_images SET alt = ?, credit = ?, album_id = ? WHERE name = ?')->execute([mb_substr(trim((string) ($_POST['alt'] ?? '')), 0, 255), mb_substr(trim((string) ($_POST['credit'] ?? '')), 0, 120), $into, $image['name']]);
        $go('Gespeichert.', 'index.php?bild=' . urlencode($image['name']));
    }
    http_response_code(422);
}
$title = 'Bild';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<img class="preview" src="../../assets/galerie/<?= $h($image['name']) ?>-klein.jpg" alt="">
<p class="muted"><?= $image['width'] ?> × <?= $image['height'] ?> px · <a href="../../assets/galerie/<?= $h($image['name']) ?>.jpg" target="_blank">groß öffnen</a> · im Text: <code>![<?= $h($image['alt']) ?>](<?= $h($image['name']) ?>)</code></p>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <label>Beschreibung<input name="alt" maxlength="255" value="<?= $h($image['alt']) ?>"></label>
  <label>Bildquelle<input name="credit" maxlength="120" value="<?= $h($image['credit']) ?>"><small>Steht im Impressum unter Bildnachweis.</small></label>
  <label>Album<select name="album"><?php foreach ($albums as $a): ?><option value="<?= $a['id'] ?>"<?= (int) $a['id'] === (int) $image['album_id'] ? ' selected' : '' ?>><?= $h($a['name']) ?></option><?php endforeach ?></select></label>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="index.php">Abbrechen</a></p>
</form>
<p><?= $used ? 'Verwendet: ' . $h(implode(', ', $used)) . '.' : 'Wird nirgends verwendet.' ?></p>
<?php if (!$inText): ?><form class="delete" method="post" onsubmit="return confirm('<?= $used ? 'Bild löschen? Es verschwindet auch bei: ' . $h(implode(', ', $used)) : 'Bild löschen?' ?>')"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Bild löschen</button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
