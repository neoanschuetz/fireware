<?php
// Auswahllisten der Dienstakte als Explorer: links die Kataloge (Lehrgänge, Dienstgrade, Ehrungen, Leistungsprüfungsstufen),
// in der Mitte die Einträge (Reihenfolge = Sortierzahl), rechts der gewählte zum Bearbeiten. ?art=…, ?sel=…; ?neu&art=… als Fenster.
// Gelöschte Einträge bleiben in den Akten als leerer Verweis stehen; deshalb wird ein benutzter Eintrag nicht gelöscht.
require __DIR__ . '/../../../mitglieder.php';
$user = mb_page('../../login.php');
if (!mb_service()) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
$write = mb_service_write();
if (!$write && ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['neu']))) mb_deny_write();
$db = db();
$error = null;
$kind = isset(MB_CATALOGS[$_GET['art'] ?? '']) ? $_GET['art'] : array_key_first(MB_CATALOGS);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kind = isset(MB_CATALOGS[$_POST['kind'] ?? '']) ? $_POST['kind'] : $kind;
    $id = (int) ($_POST['id'] ?? 0);
    $f = [mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120), mb_substr(trim((string) ($_POST['short'] ?? '')), 0, 20), (int) ($_POST['sort'] ?? 0)];
    $to = null;
    try {
        switch ($_POST['action'] ?? '') {
            case 'add':
                if ($f[0] === '') { $error = 'Bitte einen Namen eingeben.'; break; }
                $db->prepare('INSERT INTO mb_catalog (kind, name, short, sort) VALUES (?, ?, ?, ?)')->execute([$kind, ...$f]);
                $to = (int) $db->lastInsertId();
                $_SESSION['flash'] = "„{$f[0]}“ ist angelegt.";
                break;
            case 'save':
                if ($f[0] === '') { $error = 'Bitte einen Namen eingeben.'; break; }
                $db->prepare('UPDATE mb_catalog SET name = ?, short = ?, sort = ? WHERE id = ?')->execute([...$f, $id]);
                $to = $id;
                $_SESSION['flash'] = 'Gespeichert.';
                break;
            case 'delete':
                $q = $db->prepare('SELECT COUNT(*) FROM mb_entries WHERE catalog_id = ?');
                $q->execute([$id]);
                if ($q->fetchColumn() > 0) $error = 'Dieser Eintrag steht schon in Akten und bleibt deshalb.';
                else { $db->prepare('DELETE FROM mb_catalog WHERE id = ?')->execute([$id]); $_SESSION['flash'] = 'Gelöscht.'; }
                break;
        }
    } catch (PDOException $e) {
        if ($e->errorInfo[1] !== 1062) throw $e;
        $error = 'Diesen Namen gibt es schon.';
    }
    if (!$error) { header("Location: kataloge.php?art=$kind" . ($to ? "&sel=$to" : ''), true, 303); exit; }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$adding = isset($_GET['neu']) || (($_POST['action'] ?? '') === 'add' && $error);
$title = $adding ? 'Neu: ' . MB_CATALOGS[$kind] : 'Kataloge';
$bare = !$adding;
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';

// Neuer Eintrag (Fenster)
if ($adding): ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form" method="post"><?= $token ?><input type="hidden" name="action" value="add"><input type="hidden" name="kind" value="<?= $h($kind) ?>">
  <label>Name<input name="name" required maxlength="120" value="<?= $h((string) ($_POST['name'] ?? '')) ?>" autofocus></label>
<?php if ($kind === 'rank'): ?>  <label>Kürzel<input name="short" maxlength="20" value="<?= $h((string) ($_POST['short'] ?? '')) ?>"><small>Steht in der Liste neben dem Namen.</small></label>
<?php endif ?>
  <label>Reihenfolge<input name="sort" type="number" value="<?= $h((string) ($_POST['sort'] ?? count(mb_catalog($kind)) + 1)) ?>"></label>
  <p class="actions"><button type="submit" class="cta">Anlegen</button><a href="kataloge.php?art=<?= $h($kind) ?>">Abbrechen</a></p>
</form>
<?php require __DIR__ . '/../../../footer.php'; exit; endif;

$used = array_map('intval', $db->query('SELECT catalog_id, COUNT(*) FROM mb_entries WHERE catalog_id IS NOT NULL GROUP BY catalog_id')->fetchAll(PDO::FETCH_KEY_PAIR));
$entries = mb_catalog($kind);
$counts = array_count_values(array_column(mb_catalog(), 'kind'));
$sel = array_values(array_filter($entries, fn($c) => (int) $c['id'] === (int) ($_GET['sel'] ?? $_POST['id'] ?? 0)))[0] ?? null;
$tools = $write ? [['plus', 'Neuer Eintrag', "kataloge.php?neu&art=$kind", false, true]] : [];
$detail = null;
if ($sel) {
    $n = $used[$sel['id']] ?? 0;
    $detail = ['title' => $sel['name'], 'back' => "kataloge.php?art=$kind", 'html' => ($error ? '<p class="error" role="alert">' . $h($error) . '</p>' : '')
        . (!$write ? '<dl><dt>Name</dt><dd>' . $h($sel['name']) . '</dd>' . ($kind === 'rank' ? '<dt>Kürzel</dt><dd>' . $h($sel['short'] ?: '–') . '</dd>' : '') . '<dt>Reihenfolge</dt><dd>' . (int) $sel['sort'] . '</dd></dl>' : '')
        . (!$write ? '' : '<form class="form" method="post">' . $token . '<input type="hidden" name="kind" value="' . $h($kind) . '"><input type="hidden" name="id" value="' . $sel['id'] . '">'
        . '<label>Name<input name="name" required maxlength="120" value="' . $h($sel['name']) . '"></label>'
        . ($kind === 'rank' ? '<label>Kürzel<input name="short" maxlength="20" value="' . $h($sel['short']) . '"></label>' : '')
        . '<label>Reihenfolge<input name="sort" type="number" value="' . (int) $sel['sort'] . '"></label>'
        . '<p class="actions"><button type="submit" name="action" value="save" class="cta">Speichern</button>'
        . ($n ? '' : '<button type="submit" name="action" value="delete" class="ghost" formnovalidate onclick="return confirm(\'Eintrag löschen?\')">Löschen</button>') . '</p></form>')
        . '<p class="muted">' . ($n ? "In $n Akteneintr" . ($n === 1 ? 'ag' : 'ägen') . ' verwendet, deshalb nicht löschbar.' : 'Noch in keiner Akte verwendet.') . '</p>'];
}
?>
<main class="page explorer-page">
<?= $topNav ?>
<?php if ($error && !$sel): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Kataloge', 'items' => array_map(fn($k, $label) => [$label, "kataloge.php?art=$k", 'folder', 'count' => $counts[$k] ?? 0, 'current' => $k === $kind], array_keys(MB_CATALOGS), MB_CATALOGS)],
    'list' => ['label' => 'Einträge', 'title' => MB_CATALOGS[$kind], 'items' => array_map(fn($c) => [$c['name'], "kataloge.php?art=$kind&sel={$c['id']}", null,
        'sub' => (string) $c['short'], 'meta' => ($used[$c['id']] ?? 0) ? ($used[$c['id']] . '× vergeben') : '', 'selected' => $sel && (int) $sel['id'] === (int) $c['id']], $entries),
        'empty' => 'Noch keine Einträge.'],
    'detail' => $detail,
    'detailEmpty' => $write ? 'Eintrag wählen, um ihn zu bearbeiten.' : 'Eintrag wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
