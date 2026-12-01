<?php
// Übungen der Jugendfeuerwehr: Liste; ?neu legt eine an, ?id=… bearbeitet sie (Dateien dazu, Sichtbarkeit) oder löscht sie.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../jugendfeuerwehr.php';
$user = auth_require('../../login.php', 'uebungen');
$db = db();
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$ex = null;
if ($id) {
    $ex = jf_exercises(true)[$id] ?? null;
    if (!$ex) { http_response_code(404); exit('Diese Übung gibt es nicht.'); }
}
$mode = $ex ? 'edit' : (isset($_GET['neu']) ? 'new' : 'list');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $errors[] = 'Die Dateien sind zusammen zu groß. Bitte weniger auf einmal hochladen.';
    elseif (!auth_token_ok()) $errors[] = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete' && $ex) {
        jf_delete_files($ex['files']);
        $db->prepare('DELETE FROM jf_exercises WHERE id = ?')->execute([$id]);
        $_SESSION['flash'] = "Die Übung {$ex['title']} ist gelöscht.";
        header('Location: ./', true, 303);
        exit;
    } elseif ($mode !== 'list') {
        $f = [
            'title' => trim((string) ($_POST['title'] ?? '')),
            'category' => trim((string) ($_POST['category'] ?? '')),
            'description' => trim((string) ($_POST['description'] ?? '')),
            'is_public' => ($_POST['public'] ?? '') === '1' ? 1 : 0,
        ];
        if ($f['title'] === '') $errors[] = 'Bitte einen Titel eingeben.';
        else {
            if ($mode === 'new') {
                $db->prepare('INSERT INTO jf_exercises (title, category, description, is_public) VALUES (?, ?, ?, ?)')->execute(array_values($f));
                $id = (int) $db->lastInsertId();
            } else {
                $db->prepare('UPDATE jf_exercises SET title = ?, category = ?, description = ?, is_public = ? WHERE id = ?')->execute([...array_values($f), $id]);
                $remove = array_map('intval', (array) ($_POST['remove'] ?? []));
                jf_delete_files(array_filter($ex['files'], fn($file) => in_array($file['id'], $remove, true)));
            }
            $errors = jf_add_uploads($id, $_FILES['files'] ?? []);
            $_SESSION['flash'] = "Die Übung {$f['title']} ist gespeichert." . ($errors ? ' ' . implode(' ', $errors) : '');
            header('Location: ' . ($errors ? "?id=$id" : './'), true, 303);
            exit;
        }
    }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = ['list' => 'Übungen', 'new' => 'Neue Übung', 'edit' => 'Übung'][$mode];
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php foreach ($errors as $e): ?><p class="error" role="alert"><?= $h($e) ?></p><?php endforeach ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($mode === 'list'): ?>
<?php $list = jf_exercises(true) ?>
<p>Übungen zum Weitergeben an andere Jugendwarte. Öffentliche stehen auch auf der Website unter <a href="../../jugendfeuerwehr/uebungen/">Jugendfeuerwehr › Übungen</a>.</p>
<p><a class="cta" href="?neu">Neue Übung</a></p>
<?php if ($list): ?>
<table class="users">
  <thead><tr><th>Übung</th><th>Rubrik</th><th>Dateien</th><th>Sichtbar</th></tr></thead>
  <tbody>
<?php foreach ($list as $e): ?>
    <tr><td><a href="?id=<?= $e['id'] ?>"><?= $h($e['title']) ?></a></td><td><?= $h($e['category']) ?></td><td><?= count($e['files']) ?></td>
      <td><span class="status<?= $e['is_public'] ? '' : ' intern' ?>"><?= JF_VISIBILITY[$e['is_public']] ?></span></td></tr>
<?php endforeach ?>
  </tbody>
</table>
<?php else: ?><p class="muted">Noch keine Übungen. Eine Übung hat einen Titel und Dateien, z. B. Übungsbeschreibung, Alarmfax und Einsatzbildschirm.</p><?php endif ?>
<?php else: ?>
<?php
$v = fn($k) => $_POST[$k] ?? $ex[$k] ?? '';
$public = (int) ($_POST['public'] ?? $ex['is_public'] ?? 0);
$categories = $db->query("SELECT DISTINCT category FROM jf_exercises WHERE category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
?>
<form class="form wide" method="post" enctype="multipart/form-data"><?= $token ?><input type="hidden" name="action" value="save">
  <label>Titel<input name="title" required maxlength="160" value="<?= $h($v('title')) ?>" placeholder="z. B. THL 1 – VU PKW, Person unter Schock"></label>
  <label>Rubrik<input name="category" maxlength="80" list="categories" value="<?= $h($v('category')) ?>" placeholder="frei lassen oder z. B. Technische Hilfe"></label>
  <datalist id="categories"><?php foreach ($categories as $c): ?><option value="<?= $h($c) ?>"><?php endforeach ?></datalist>
  <label>Beschreibung<textarea name="description" rows="4" placeholder="Worum es geht, Dauer, Material"><?= $h($v('description')) ?></textarea></label>
  <fieldset><legend>Sichtbar</legend>
    <label class="check"><input type="radio" name="public" value="0"<?= $public ? '' : ' checked' ?>> Intern – nur hier in FIREWARE</label>
    <label class="check"><input type="radio" name="public" value="1"<?= $public ? ' checked' : '' ?>> Öffentlich – auch auf der Website</label>
  </fieldset>
<?php if ($ex && $ex['files']): ?>
  <fieldset><legend>Dateien</legend>
    <ul class="rows">
<?php foreach ($ex['files'] as $file): ?>
      <li><a href="datei.php?id=<?= $file['id'] ?>"><?= $h($file['name']) ?></a><label class="check"><small><?= jf_size((int) $file['size']) ?></small><input type="checkbox" name="remove[]" value="<?= $file['id'] ?>"> entfernen</label></li>
<?php endforeach ?>
    </ul>
  </fieldset>
<?php endif ?>
  <label><?= $ex && $ex['files'] ? 'Weitere Dateien' : 'Dateien' ?><input type="file" name="files[]" multiple accept="<?= $h(implode(',', array_map(fn($e) => ".$e", array_keys(JF_TYPES)))) ?>">
    <small>Mehrere auf einmal möglich, höchstens <?= $h(preg_replace('~^(\d+)\s*([KMG])~i', '$1 $2B', ini_get('upload_max_filesize'))) ?> je Datei. PDF, Word, Excel, PowerPoint, Bilder, Videos, ZIP.</small></label>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="./">Abbrechen</a></p>
</form>
<?php if ($ex): ?>
<form class="delete" method="post" onsubmit="return confirm('Übung mit allen Dateien löschen?')"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Übung löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
