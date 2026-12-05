<?php
// Kategorien der Ablage als Explorer ohne Baum (fw_explorer in admin.php): links die Kategorien, rechts die gewählte (?wahl=…).
// ?neu legt eine an, ?id=… ändert sie (Name, Reihenfolge, welche Rollen sie sehen) oder löscht sie, beides als Fenster. Rollen über die allgemeine Zugriffstabelle role_access (kind 'dokumentart'); keine angekreuzt = alle,
// die das Zugehörige sehen dürfen. Die ersten vier braucht die Software. Recht „Dokumente“ (alle mit dem Recht dürfen das).
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php', 'dokumente');
$db = db();
$cat = isset($_GET['id']) ? (dc_categories()[(int) $_GET['id']] ?? null) : null;
if (isset($_GET['id']) && (!$cat || !access_allowed('dokumentart', (int) $cat['id']))) { http_response_code(404); exit('Diese Kategorie gibt es nicht.'); }
$mode = $cat ? 'edit' : (isset($_GET['neu']) ? 'new' : 'list');
if ($mode !== 'list' && !doc_manage(true)) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$count = $cat ? (int) $db->query('SELECT COUNT(*) FROM documents WHERE category_id = ' . (int) $cat['id'])->fetchColumn() : 0;
$error = null;
$go = function (string $flash, string $to = 'kategorien.php') {
    $_SESSION['flash'] = $flash;
    header("Location: $to", true, 303);
    exit;
};
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode !== 'list') {
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80);
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete' && $cat) {
        if ($count || in_array((int) $cat['id'], DC_FIXED, true)) $error = 'Diese Kategorie bleibt (sie hat Dokumente oder die Software braucht sie).';
        else { $db->prepare('DELETE FROM dc_categories WHERE id = ?')->execute([$cat['id']]); access_delete('dokumentart', (int) $cat['id']); $go("„{$cat['name']}“ ist gelöscht."); }
    } elseif ($name === '') $error = 'Bitte einen Namen eingeben.';
    else {
        try {
            $sort = (int) ($_POST['sort'] ?? 0);
            if ($cat) { $db->prepare('UPDATE dc_categories SET name = ?, sort = ? WHERE id = ?')->execute([$name, $sort, $cat['id']]); $id = (int) $cat['id']; }
            else { $db->prepare('INSERT INTO dc_categories (name, sort) VALUES (?, ?)')->execute([$name, $sort]); $id = (int) $db->lastInsertId(); }
            // Wer eine Kategorie sieht, ändern nur der Admin (sonst könnte z. B. eine Rolle „Beleg“ dem Kassier wegnehmen); neue legt jeder mit Rollen an
            if (!$cat || auth_can_write('benutzer')) access_save('dokumentart', $id, (array) ($_POST['roles'] ?? []));
            $go("„{$name}“ ist gespeichert.", "kategorien.php?wahl=$id");
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $error = 'Diese Kategorie gibt es schon.';
        }
    }
    http_response_code(422);
}
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = ['list' => 'Kategorien', 'new' => 'Neue Kategorie', 'edit' => 'Kategorie'][$mode];
$bare = $mode === 'list';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$roles = roles();
?>
<?php if ($mode === 'list'):
    $used = $db->query('SELECT category_id, COUNT(*) FROM documents GROUP BY category_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $cats = dc_my_categories();
    $sel = $cats[(int) ($_GET['wahl'] ?? 0)] ?? null;
    $who = fn(array $c) => ($r = access_roles('dokumentart', (int) $c['id'])) ? implode(', ', array_intersect_key($roles, array_flip($r))) : 'alle, die das Zugehörige sehen';
    $tools = doc_manage(true) ? [['plus', 'Neue Kategorie', '?neu']] : [];
    $detail = null;
    if ($sel) {
        if (doc_manage(true)) $tools[] = ['edit', 'Bearbeiten', "?id={$sel['id']}", false, true];
        $tools[] = ['folder', 'Ihre Dokumente', 'index.php?q=' . urlencode($sel['name'])];
        $detail = ['title' => $sel['name'], 'back' => 'kategorien.php', 'html' => '<dl><dt>Sichtbar für</dt><dd>' . $h($who($sel)) . '</dd>'
            . '<dt>Dokumente</dt><dd>' . (int) ($used[$sel['id']] ?? 0) . '</dd><dt>Reihenfolge</dt><dd>' . (int) $sel['sort'] . '</dd></dl>'
            . (in_array((int) $sel['id'], DC_FIXED, true) ? '<p class="muted">Diese Kategorie braucht die Software (Unterschriften, Nachweise); umbenennen geht, löschen nicht.</p>' : '')];
    }
    $tools[] = ['back', 'Zur Ablage', 'index.php'];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'list' => ['label' => 'Kategorien', 'title' => 'Kategorien', 'items' => array_map(fn($c) => [$c['name'], 'kategorien.php?wahl=' . $c['id'], 'folder',
        'sub' => access_roles('dokumentart', (int) $c['id']) ? '🔒 ' . $who($c) : '', 'meta' => (string) ($used[$c['id']] ?? ''),
        'selected' => $sel && (int) $sel['id'] === (int) $c['id']], array_values($cats))],
    'detail' => $detail,
    'detailEmpty' => 'Kategorie wählen.',
]) ?>
</main>
<?php else: ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php $chosen = $_SERVER['REQUEST_METHOD'] === 'POST' ? array_map('intval', (array) ($_POST['roles'] ?? [])) : ($cat ? access_roles('dokumentart', (int) $cat['id']) : []) ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <div class="pair"><label>Name<input name="name" required maxlength="80" value="<?= $h((string) ($_POST['name'] ?? $cat['name'] ?? '')) ?>" placeholder="z. B. Lehrgangsunterlagen"<?= $cat ? '' : ' autofocus' ?>></label>
    <label>Reihenfolge<input name="sort" type="number" value="<?= $h((string) ($_POST['sort'] ?? $cat['sort'] ?? 50)) ?>"></label></div>
  <fieldset class="roles"><legend>Sichtbar für</legend>
<?php $rolesLocked = $cat && !auth_can_write('benutzer') ?>
<?php foreach ($roles as $rid => $rname): ?>    <label class="check"><input type="checkbox" name="roles[]" value="<?= $rid ?>"<?= in_array($rid, $chosen, true) ? ' checked' : '' ?><?= $rolesLocked ? ' disabled' : '' ?>> <?= $h($rname) ?></label>
<?php endforeach ?>
    <small>Keine angekreuzt = alle, die das Zugehörige sehen dürfen (Person, Fahrzeug, Gerät, Einsatz) und alle mit dem Recht „Dokumente“.<?= $rolesLocked ? ' Ändern kann das nur der Admin.' : (auth_can_write('benutzer') ? '' : ' Deine eigene Rolle bleibt immer dabei.') ?></small>
  </fieldset>
  <p class="actions"><button type="submit" class="cta"><?= $cat ? 'Speichern' : 'Anlegen' ?></button><a href="kategorien.php">Abbrechen</a></p>
</form>
<?php if ($cat && !$count && !in_array((int) $cat['id'], DC_FIXED, true)): ?>
<form class="delete" method="post" data-confirm="Kategorie löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Kategorie löschen</button></form>
<?php elseif ($cat): ?><p class="muted"><?= $count ? "$count Dokument" . ($count === 1 ? '' : 'e') . ' in dieser Kategorie.' : 'Diese Kategorie braucht die Software.' ?></p>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
