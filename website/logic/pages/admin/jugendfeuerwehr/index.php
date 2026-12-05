<?php
// Übungen der Jugendfeuerwehr als Explorer (Rubriken | Übungen | Datenblatt, ?rubrik= ?sicht= ?sel=); ?neu legt eine an,
// ?id=… bearbeitet sie (Dateien dazu, Sichtbarkeit) oder löscht sie (Fenster).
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
$canWrite = auth_can_write('uebungen');
// Anlegen, Bearbeiten, Löschen nur mit Schreiben; Lesen sieht die Liste
if ($mode !== 'list' && !$canWrite) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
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
            'title' => mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 160),
            'category' => mb_substr(trim((string) ($_POST['category'] ?? '')), 0, 80),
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
            header('Location: ' . ($errors ? "?id=$id" : "./?sel=$id"), true, 303);
            exit;
        }
    }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = ['list' => 'Übungen', 'new' => 'Neue Übung', 'edit' => 'Übung'][$mode];
$bare = $mode === 'list'; // die Liste ist ein Explorer (fw_explorer), Anlegen und Bearbeiten sind Fenster
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($mode === 'list'):
$rows = array_values(jf_exercises(true));
// Baum: Alle, je Rubrik (ohne Rubrik zuletzt), dann Öffentlich/Intern. ?rubrik=… (leer = ohne Rubrik), ?sicht=0|1
$jfTree = function (array $rows, string $page, ?string $cat, ?int $vis): array {
    $cats = [];
    foreach ($rows as $r) $cats[$r['category']] = ($cats[$r['category']] ?? 0) + 1;
    uksort($cats, fn($a, $b) => ($a === '') <=> ($b === '') ?: strcasecmp($a, $b));
    $items = [['Alle', $page, 'folder', 'count' => count($rows), 'current' => $cat === null && $vis === null]];
    foreach ($cats as $c => $n) $items[] = [$c !== '' ? $c : 'Ohne Rubrik', $page . '?rubrik=' . rawurlencode($c), 'folder', 'count' => $n, 'current' => $cat === $c];
    $pub = count(array_filter($rows, fn($r) => $r['is_public']));
    $items[] = ['Öffentlich', "$page?sicht=1", 'website', 'count' => $pub, 'current' => $vis === 1, 'sep' => true];
    $items[] = ['Intern', "$page?sicht=0", 'archive', 'count' => count($rows) - $pub, 'current' => $vis === 0];
    return $items;
};
$jfCat = isset($_GET['rubrik']) ? (string) $_GET['rubrik'] : null;
$jfVis = isset($_GET['sicht']) ? (int) $_GET['sicht'] : null;
$jfKeep = $jfCat !== null ? 'rubrik=' . rawurlencode($jfCat) . '&' : ($jfVis !== null ? "sicht=$jfVis&" : '');
$shown = array_values(array_filter($rows, fn($r) => ($jfCat === null || $r['category'] === $jfCat) && ($jfVis === null || (int) $r['is_public'] === $jfVis)));
$sel = array_values(array_filter($rows, fn($r) => (int) $r['id'] === (int) ($_GET['sel'] ?? 0)))[0] ?? null;
$tools = $canWrite ? [['plus', 'Neue Übung', '?neu']] : [];
$detail = null;
if ($sel) {
    if ($canWrite) $tools[] = ['edit', 'Bearbeiten', "?id={$sel['id']}", false, true];
    $detail = ['title' => $sel['title'], 'back' => './' . ($jfKeep ? '?' . rtrim($jfKeep, '&') : ''), 'html' => '<dl><dt>Rubrik</dt><dd>' . $h($sel['category'] ?: '–') . '</dd>'
        . '<dt>Sichtbar</dt><dd>' . ($sel['is_public'] ? 'öffentlich, auch auf der <a href="../../jugendfeuerwehr/uebungen/" target="_blank">Website</a>' : 'intern, nur in FIREWARE') . '</dd></dl>'
        . ($sel['description'] !== '' ? '<p class="note">' . nl2br($h($sel['description'])) . '</p>' : '')
        . '<h2>Dateien</h2>' . ($sel['files'] ? '<ul class="mini">' . implode('', array_map(fn($f) => '<li><a href="datei.php?id=' . $f['id'] . '">' . $h($f['name']) . '</a><span>' . jf_size((int) $f['size']) . '</span></li>', $sel['files'])) . '</ul>' : '<p class="muted">Keine Dateien.</p>')];
}
$tools[] = ['website', 'Auf der Website', '../../jugendfeuerwehr/uebungen/', true];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?php foreach ($errors as $e): ?><p class="error" role="alert"><?= $h($e) ?></p><?php endforeach ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Rubriken', 'items' => $jfTree($rows, './', $jfCat, $jfVis)],
    'list' => ['label' => 'Übungen', 'title' => $jfCat !== null ? ($jfCat ?: 'Ohne Rubrik') : ($jfVis === null ? 'Alle Übungen' : ($jfVis ? 'Öffentlich' : 'Intern')),
        'items' => array_map(fn($r) => [$r['title'], "./?{$jfKeep}sel={$r['id']}", 'sub' => $r['category'], 'meta' => count($r['files']) . ' Datei' . (count($r['files']) === 1 ? '' : 'en') . ($r['is_public'] ? '' : ' · intern'),
            'selected' => $sel && $sel['id'] === $r['id']], $shown),
        'empty' => $rows ? 'Hier ist keine Übung.' : 'Noch keine Übungen. Eine Übung hat einen Titel und Dateien, z. B. Übungsbeschreibung, Alarmfax und Einsatzbildschirm.'],
    'detail' => $detail,
    'detailEmpty' => 'Übung wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php else: ?>
<?php foreach ($errors as $e): ?><p class="error" role="alert"><?= $h($e) ?></p><?php endforeach ?>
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
<form class="delete" method="post" data-confirm="Übung mit allen Dateien löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Übung löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
