<?php
// Eine Kategorie der Kasse anlegen (?neu) oder ändern (?id=…), als Fenster: Name, steuerlicher Bereich, Reihenfolge.
// Löschen nur ohne Buchungen; „Mitgliedsbeiträge“ (1) bleibt immer.
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
ks_need_write();
$db = db();
$cat = isset($_GET['id']) ? (ks_categories()[(int) $_GET['id']] ?? null) : null;
if (isset($_GET['id']) && !$cat) { http_response_code(404); exit('Diese Kategorie gibt es nicht.'); }
$used = $cat ? (int) $db->query('SELECT COUNT(*) FROM ks_bookings WHERE category_id = ' . (int) $cat['id'])->fetchColumn() : 0;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'delete' && $cat) {
        if ($used || in_array((int) $cat['id'], KS_FIXED_CATEGORIES, true)) $error = 'Diese Kategorie lässt sich nicht löschen.';
        else {
            $db->prepare('DELETE FROM ks_categories WHERE id = ?')->execute([$cat['id']]);
            ks_redirect('einrichtung.php?bereich=kategorien', "Kategorie {$cat['name']} gelöscht.");
        }
    } else {
        $f = ['name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80), 'sphere' => isset(KS_SPHERES[$_POST['sphere'] ?? '']) ? $_POST['sphere'] : 'ideell',
            'sort' => max(-999, min(999, (int) ($_POST['sort'] ?? 50)))];
        if ($f['name'] === '') $error = 'Bitte einen Namen eingeben.';
        else {
            try {
                if ($cat) $db->prepare('UPDATE ks_categories SET name = ?, sphere = ?, sort = ? WHERE id = ?')->execute([...array_values($f), $cat['id']]);
                else $db->prepare('INSERT INTO ks_categories (name, sphere, sort) VALUES (?, ?, ?)')->execute(array_values($f));
                ks_redirect('einrichtung.php?bereich=kategorien&kategorie=' . ($cat['id'] ?? $db->lastInsertId()), 'Kategorie gespeichert.');
            } catch (PDOException $e) {
                if ($e->errorInfo[1] !== 1062) throw $e;
                $error = 'Diese Kategorie gibt es schon.';
            }
        }
    }
    http_response_code(422);
}

$title = $cat ? 'Kategorie ' . $cat['name'] : 'Neue Kategorie';
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, $default = '') => $_POST[$k] ?? $cat[$k] ?? $default;
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <label>Name<input name="name" required maxlength="80" value="<?= $h($v('name')) ?>" placeholder="z. B. Florianstag, Jugendfeuerwehr"<?= $cat ? '' : ' autofocus' ?>></label>
  <div class="pair"><label>Bereich<select name="sphere"><?php foreach (KS_SPHERES as $k => $label): ?><option value="<?= $k ?>"<?= $v('sphere', 'ideell') === $k ? ' selected' : '' ?>><?= $h($label) ?></option><?php endforeach ?></select>
      <small>Feste mit Verkauf: wirtschaftlicher Geschäftsbetrieb. Im Zweifel mit dem Steuerberater klären.</small></label>
    <label>Reihenfolge<input name="sort" type="number" min="-999" max="999" value="<?= (int) $v('sort', 50) ?>"></label></div>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="einrichtung.php?bereich=kategorien">Abbrechen</a></p>
</form>
<?php if ($cat && !$used && !in_array((int) $cat['id'], KS_FIXED_CATEGORIES, true)): ?>
<form class="delete" method="post" onsubmit="return confirm('Kategorie löschen?')"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Kategorie löschen</button></form>
<?php elseif ($cat && $used): ?><p class="muted"><?= $used ?> Buchungen in dieser Kategorie; löschen geht daher nicht.</p><?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
