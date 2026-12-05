<?php
// Lernvideos der Jugendfeuerwehr als Links (YouTube, Mediathek, …) als Explorer (Rubriken | Videos | Datenblatt, ?rubrik= ?sicht= ?sel=);
// ?neu legt einen an, ?id=… bearbeitet oder löscht ihn (Fenster).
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
$canWrite = auth_can_write('uebungen');
// Anlegen, Bearbeiten, Löschen nur mit Schreiben; Lesen sieht die Liste
if ($mode !== 'list' && !$canWrite) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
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
            'title' => mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 160),
            'url' => trim((string) ($_POST['url'] ?? '')),
            'category' => mb_substr(trim((string) ($_POST['category'] ?? '')), 0, 80),
            'description' => trim((string) ($_POST['description'] ?? '')),
            'is_public' => ($_POST['public'] ?? '') === '1' ? 1 : 0,
        ];
        if ($f['url'] !== '' && !preg_match('~^https?://~i', $f['url'])) $f['url'] = "https://{$f['url']}";
        if ($f['title'] === '') $error = 'Bitte einen Titel eingeben.';
        elseif (!filter_var($f['url'], FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $f['url'])) $error = 'Bitte einen gültigen Link eingeben (https://…).';
        else {
            if ($mode === 'new') { $db->prepare('INSERT INTO jf_videos (title, url, category, description, is_public) VALUES (?, ?, ?, ?, ?)')->execute(array_values($f)); $id = (int) $db->lastInsertId(); }
            else $db->prepare('UPDATE jf_videos SET title = ?, url = ?, category = ?, description = ?, is_public = ? WHERE id = ?')->execute([...array_values($f), $id]);
            $_SESSION['flash'] = "{$f['title']} ist gespeichert.";
            header("Location: videos.php?sel=$id", true, 303);
            exit;
        }
    }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = ['list' => 'Videos', 'new' => 'Neues Video', 'edit' => 'Video'][$mode];
$bare = $mode === 'list'; // die Liste ist ein Explorer (fw_explorer), Anlegen und Bearbeiten sind Fenster
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($mode === 'list'):
$rows = jf_videos(true);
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
$tools = $canWrite ? [['plus', 'Neues Video', '?neu']] : [];
$detail = null;
if ($sel) {
    if ($canWrite) $tools[] = ['edit', 'Bearbeiten', "?id={$sel['id']}", false, true];
    $tools[] = ['website', 'Video öffnen', $sel['url'], true];
    $detail = ['title' => $sel['title'], 'back' => 'videos.php' . ($jfKeep ? '?' . rtrim($jfKeep, '&') : ''), 'html' => '<dl><dt>Link</dt><dd><a href="' . $h($sel['url']) . '" target="_blank" rel="noopener noreferrer">' . $h(jf_host($sel['url'])) . '</a></dd>'
        . '<dt>Rubrik</dt><dd>' . $h($sel['category'] ?: '–') . '</dd>'
        . '<dt>Sichtbar</dt><dd>' . ($sel['is_public'] ? 'öffentlich, auch auf der <a href="../../jugendfeuerwehr/videos/" target="_blank">Website</a>' : 'intern, nur in FIREWARE') . '</dd></dl>'
        . ($sel['description'] !== '' ? '<p class="note">' . nl2br($h($sel['description'])) . '</p>' : '')];
}
$tools[] = ['website', 'Auf der Website', '../../jugendfeuerwehr/videos/', true];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Rubriken', 'items' => $jfTree($rows, 'videos.php', $jfCat, $jfVis)],
    'list' => ['label' => 'Videos', 'title' => $jfCat !== null ? ($jfCat ?: 'Ohne Rubrik') : ($jfVis === null ? 'Alle Videos' : ($jfVis ? 'Öffentlich' : 'Intern')),
        'items' => array_map(fn($r) => [$r['title'], "videos.php?{$jfKeep}sel={$r['id']}", 'sub' => $r['category'], 'meta' => jf_host($r['url']) . ($r['is_public'] ? '' : ' · intern'),
            'selected' => $sel && $sel['id'] === $r['id']], $shown),
        'empty' => $rows ? 'Hier ist kein Video.' : 'Noch keine Videos. Ein Eintrag ist ein Titel mit Link, z. B. zu einem Lehrvideo auf YouTube.'],
    'detail' => $detail,
    'detailEmpty' => 'Video wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php else: ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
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
<form class="delete" method="post" data-confirm="Video löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Video löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
