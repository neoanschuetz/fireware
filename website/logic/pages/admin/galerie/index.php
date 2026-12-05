<?php
// Galerie als Explorer (fw_explorer in admin.php): links Alle und die Alben (🔒 = an Rollen gebunden), in der Mitte die Bilder,
// rechts das gewählte mit Vorschau, Album, Bildquelle, wo es verwendet wird und der Markdown-Zeile. ?album=…, ?bild=…
// ?neu lädt ein Bild hoch (Fenster); der Markdown-Editor lädt per fetch hoch (json=1, Antwort JSON). Bearbeiten/Löschen: bild.php,
// Alben anlegen und an Rollen binden: album.php (beides Fenster). Man sieht nur Alben, die für die eigene Rolle frei sind. Recht „Galerie“.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../galerie.php';
$user = auth_require('../../login.php', 'galerie');
$json = !empty($_POST['json']);
$mode = isset($_GET['neu']) || $json ? 'new' : 'list';
$write = auth_can_write('galerie');
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !$json) gl_sync();
if ($mode === 'new' && !$write) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$albums = gl_my_albums();
$album = isset($albums[(int) ($_GET['album'] ?? 0)]) ? (int) $_GET['album'] : null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $alt = trim((string) ($_POST['alt'] ?? ''));
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte neu laden.';
    elseif ($alt === '') $error = 'Bitte beschreiben, was auf dem Bild zu sehen ist (für Bildschirmleser und Suchmaschinen).';
    else {
        $into = (int) ($_POST['album'] ?? 1);
        if (!isset($albums[$into])) $into = (int) array_key_first($albums);
        [$name, $error] = gl_add($_FILES['file'] ?? [], $alt, (string) ($_POST['credit'] ?? ''), $user['id'], $into);
        if ($name && $json) { header('Content-Type: application/json'); exit(json_encode(['name' => $name, 'alt' => $alt, 'thumb' => gl_url($name, '../../', true)])); }
        if ($name) { $_SESSION['flash'] = 'Das Bild ist hochgeladen.'; header('Location: index.php?album=' . $into . '&bild=' . $name, true, 303); exit; }
    }
    if ($json) { http_response_code(422); header('Content-Type: application/json'); exit(json_encode(['error' => $error])); }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$sel = isset($_GET['bild']) ? (gl_my_images()[(string) $_GET['bild']] ?? null) : null;
if ($sel && !$album && isset($_GET['album'])) $album = (int) $sel['album_id'];
$title = $mode === 'new' ? 'Bild hochladen' : ($sel ? ($sel['alt'] ?: $sel['name']) : 'Galerie');
$bare = $mode === 'list';
require __DIR__ . '/../../../admin.php';
?>
<?php if ($mode === 'list'):
    $shown = gl_my_images($album);
    $keep = fn(array $p) => 'index.php?' . http_build_query(array_filter($p + ['album' => $album], fn($v) => $v !== null));
    $tree = [['Alle Bilder', 'index.php', 'image', 'count' => count(gl_my_images()), 'current' => !$album]];
    foreach ($albums as $a) {
        $locked = access_roles('album', (int) $a['id']);
        $tree[] = [$a['name'] . ($locked ? ' 🔒' : ''), 'index.php?album=' . $a['id'], 'folder', 'count' => count(gl_my_images((int) $a['id'])), 'current' => $album === (int) $a['id']];
    }
    $tools = $write ? [['plus', 'Bild hochladen', '?neu' . ($album ? "&album=$album" : '')], ['folder-plus', 'Neues Album', 'album.php?neu', false, true]] : [];
    if ($album && $write) $tools[] = ['edit', 'Album bearbeiten', "album.php?id=$album", false, true];
    $detail = null;
    if ($sel) {
        if ($write) $tools[] = ['edit', 'Bild bearbeiten', 'bild.php?name=' . $sel['name'], false, true];
        $tools[] = ['website', 'Groß öffnen', gl_url($sel['name'], '../../'), true];
        $used = gl_used($sel['name']);
        $locked = access_roles('album', (int) $sel['album_id']);
        $detail = ['title' => $sel['alt'] ?: $sel['name'], 'back' => $keep([]), 'html' =>
            '<img class="preview" src="' . $h(gl_url($sel['name'], '../../', true)) . '" alt="">'
            . '<dl><dt>Beschreibung</dt><dd>' . $h($sel['alt'] ?: '–') . '</dd>'
            . '<dt>Bildquelle</dt><dd>' . $h($sel['credit'] ?: '–') . '</dd>'
            . '<dt>Album</dt><dd>' . $h(gl_albums()[$sel['album_id']]['name'] ?? '–') . ($locked ? ' <small class="muted">sichtbar für ' . $h(implode(', ', array_intersect_key(roles(), array_flip($locked)))) . '</small>' : '') . '</dd>'
            . '<dt>Größe</dt><dd>' . $sel['width'] . ' × ' . $sel['height'] . ' px</dd>'
            . '<dt>Hochgeladen</dt><dd>' . date('d.m.Y', strtotime($sel['uploaded_at'])) . '</dd></dl>'
            . '<h2>Verwendet</h2>' . ($used ? '<ul class="mini">' . implode('', array_map(fn($u) => '<li><span>' . $h($u) . '</span></li>', $used)) . '</ul>' : '<p class="muted">Nirgends.</p>')
            . '<h2>In Textseiten einfügen</h2><p><code>![' . $h($sel['alt']) . '](' . $h($sel['name']) . ')</code></p>'];
    }
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Alben', 'items' => $tree],
    'list' => ['label' => 'Bilder', 'title' => $album ? $albums[$album]['name'] : 'Alle Bilder', 'back' => $keep(['baum' => '']),
        'items' => array_map(fn($i) => [$i['alt'] ?: $i['name'], $keep(['bild' => $i['name']]),
            'html' => '<img class="thumb" src="' . $h(gl_url($i['name'], '../../', true)) . '" alt="" loading="lazy">' . $h($i['alt'] ?: $i['name']),
            'sub' => $i['credit'] !== '' ? 'Foto: ' . $i['credit'] : '', 'meta' => $album ? '' : ($albums[$i['album_id']]['name'] ?? ''),
            'selected' => $sel && $sel['name'] === $i['name']], array_values($shown)),
        'empty' => 'Noch keine Bilder.'],
    'detail' => $detail,
    'detailEmpty' => 'Bild wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php else: ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post" enctype="multipart/form-data"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <label>Bild<input name="file" type="file" accept="image/jpeg,image/png,image/webp" required><small>JPEG, PNG oder WebP. Wird verkleinert (1600 und 800 px breit), Ortsangaben im Bild werden entfernt.</small></label>
  <label>Beschreibung<input name="alt" required maxlength="255" value="<?= $h((string) ($_POST['alt'] ?? '')) ?>" placeholder="z. B. Die Mannschaft vor dem Gerätehaus"></label>
  <label>Bildquelle<input name="credit" maxlength="120" value="<?= $h((string) ($_POST['credit'] ?? '')) ?>" placeholder="z. B. Feuerwehr Mariakirchen"><small>Steht im Impressum unter Bildnachweis.</small></label>
  <label>Album<select name="album"><?php foreach ($albums as $a): ?><option value="<?= $a['id'] ?>"<?= (int) $a['id'] === (int) ($_POST['album'] ?? $_GET['album'] ?? 1) ? ' selected' : '' ?>><?= $h($a['name']) ?></option><?php endforeach ?></select></label>
  <p class="actions"><button type="submit" class="cta">Hochladen</button><a href="index.php">Abbrechen</a></p>
</form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
