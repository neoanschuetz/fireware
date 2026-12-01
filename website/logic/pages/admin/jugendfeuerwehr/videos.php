<?php
// Lernvideos der Jugendfeuerwehr als Links (YouTube, Mediathek, …): Liste; ?neu legt einen an, ?id=… bearbeitet oder löscht ihn.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../jugendfeuerwehr.php';
$user = auth_require('../../login.php', 'uebungen');
$db = db();
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$video = null;
if ($id) {
    $q = $db->prepare('SELECT * FROM jf_videos WHERE id = ?');
    $q->execute([$id]);
    $video = $q->fetch() ?: null;
    if (!$video) { http_response_code(404); exit('Dieses Video gibt es nicht.'); }
}
$mode = $video ? 'edit' : (isset($_GET['neu']) ? 'new' : 'list');
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete' && $video) {
        $db->prepare('DELETE FROM jf_videos WHERE id = ?')->execute([$id]);
        $_SESSION['flash'] = "{$video['title']} ist gelöscht.";
        header('Location: videos.php', true, 303);
        exit;
    } elseif ($mode !== 'list') {
        $f = [
            'title' => trim((string) ($_POST['title'] ?? '')),
            'url' => trim((string) ($_POST['url'] ?? '')),
            'category' => trim((string) ($_POST['category'] ?? '')),
            'description' => trim((string) ($_POST['description'] ?? '')),
            'is_public' => ($_POST['public'] ?? '') === '1' ? 1 : 0,
        ];
        if ($f['url'] !== '' && !preg_match('~^https?://~i', $f['url'])) $f['url'] = "https://{$f['url']}";
        if ($f['title'] === '') $error = 'Bitte einen Titel eingeben.';
        elseif (!filter_var($f['url'], FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $f['url'])) $error = 'Bitte einen gültigen Link eingeben (https://…).';
        else {
            if ($mode === 'new') $db->prepare('INSERT INTO jf_videos (title, url, category, description, is_public) VALUES (?, ?, ?, ?, ?)')->execute(array_values($f));
            else $db->prepare('UPDATE jf_videos SET title = ?, url = ?, category = ?, description = ?, is_public = ? WHERE id = ?')->execute([...array_values($f), $id]);
            $_SESSION['flash'] = "{$f['title']} ist gespeichert.";
            header('Location: videos.php', true, 303);
            exit;
        }
    }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = ['list' => 'Videos', 'new' => 'Neues Video', 'edit' => 'Video'][$mode];
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($mode === 'list'): ?>
<?php $list = jf_videos(true) ?>
<p>Lernvideos und Links. Öffentliche stehen auch auf der Website unter <a href="../../jugendfeuerwehr/videos/">Jugendfeuerwehr › Videos</a>.</p>
<p><a class="cta" href="?neu">Neues Video</a></p>
<?php if ($list): ?>
<table class="users">
  <thead><tr><th>Video</th><th>Rubrik</th><th>Quelle</th><th>Sichtbar</th></tr></thead>
  <tbody>
<?php foreach ($list as $vid): ?>
    <tr><td><a href="?id=<?= $vid['id'] ?>"><?= $h($vid['title']) ?></a></td><td><?= $h($vid['category']) ?></td>
      <td><a href="<?= $h($vid['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $h(jf_host($vid['url'])) ?></a></td>
      <td><span class="status<?= $vid['is_public'] ? '' : ' intern' ?>"><?= JF_VISIBILITY[$vid['is_public']] ?></span></td></tr>
<?php endforeach ?>
  </tbody>
</table>
<?php else: ?><p class="muted">Noch keine Videos. Ein Eintrag ist ein Titel mit Link, z. B. zu einem Lehrvideo auf YouTube.</p><?php endif ?>
<?php else: ?>
<?php
$v = fn($k) => $_POST[$k] ?? $video[$k] ?? '';
$public = (int) ($_POST['public'] ?? $video['is_public'] ?? 0);
$categories = $db->query("SELECT DISTINCT category FROM jf_videos WHERE category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <label>Titel<input name="title" required maxlength="160" value="<?= $h($v('title')) ?>" placeholder="z. B. Knoten und Stiche"></label>
  <label>Link<input name="url" inputmode="url" autocomplete="url" required maxlength="500" value="<?= $h($v('url')) ?>" placeholder="https://www.youtube.com/watch?v=…"></label>
  <label>Rubrik<input name="category" maxlength="80" list="categories" value="<?= $h($v('category')) ?>" placeholder="frei lassen oder z. B. Gerätekunde"></label>
  <datalist id="categories"><?php foreach ($categories as $c): ?><option value="<?= $h($c) ?>"><?php endforeach ?></datalist>
  <label>Beschreibung<textarea name="description" rows="3" placeholder="Wofür das Video gut ist"><?= $h($v('description')) ?></textarea></label>
  <fieldset><legend>Sichtbar</legend>
    <label class="check"><input type="radio" name="public" value="0"<?= $public ? '' : ' checked' ?>> Intern – nur hier in FIREWARE</label>
    <label class="check"><input type="radio" name="public" value="1"<?= $public ? ' checked' : '' ?>> Öffentlich – auch auf der Website</label>
  </fieldset>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="videos.php">Abbrechen</a></p>
</form>
<?php if ($video): ?>
<form class="delete" method="post" onsubmit="return confirm('Video löschen?')"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Video löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
