<?php
// Prüfvorlagen und Kategorien. Eine Vorlage mit Kategorie gilt automatisch für alle Geräte dieser Kategorie;
// einzelnen Geräten lässt sie sich auch von Hand zuordnen (auf der Seite des Geräts).
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$tpl = null;
if ($id) {
    $q = $db->prepare('SELECT * FROM gw_templates WHERE id = ?');
    $q->execute([$id]);
    $tpl = $q->fetch() ?: null;
    if (!$tpl) { http_response_code(404); exit('Diese Vorlage gibt es nicht.'); }
}
$mode = $tpl ? 'edit' : (isset($_GET['neu']) ? 'new' : 'list');
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save' && $mode !== 'list') {
        $f = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'category_id' => (int) ($_POST['category'] ?? 0) ?: null,
            'interval_months' => (int) ($_POST['interval'] ?? 0),
            'external' => empty($_POST['external']) ? 0 : 1,
            'external_body' => trim((string) ($_POST['external_body'] ?? '')),
            'points' => trim(implode("\n", array_filter(array_map('trim', preg_split('/\R/', (string) ($_POST['points'] ?? ''))), 'strlen'))),
        ];
        if ($f['name'] === '') $error = 'Bitte einen Namen eingeben.';
        elseif ($f['interval_months'] < 1 || $f['interval_months'] > 120) $error = 'Die Frist muss zwischen 1 und 120 Monaten liegen.';
        elseif ($f['external'] && $f['external_body'] === '') $error = 'Bitte angeben, wer diese Prüfung durchführen darf.';
        else {
            if ($mode === 'new') {
                $db->prepare('INSERT INTO gw_templates (name, category_id, interval_months, is_external, external_body, points) VALUES (?, ?, ?, ?, ?, ?)')->execute(array_values($f));
                $id = (int) $db->lastInsertId();
            } else {
                $db->prepare('UPDATE gw_templates SET name = ?, category_id = ?, interval_months = ?, is_external = ?, external_body = ?, points = ? WHERE id = ?')->execute([...array_values($f), $id]);
            }
            $db->prepare("INSERT IGNORE INTO gw_item_templates (item_id, template_id) SELECT id, ? FROM gw_items WHERE category_id = ? AND status <> 'ausgemustert'")->execute([$id, $f['category_id']]);
            gw_redirect('vorlagen.php', "Die Vorlage {$f['name']} ist gespeichert.");
        }
    } elseif ($action === 'delete' && $tpl) {
        $db->prepare('DELETE FROM gw_templates WHERE id = ?')->execute([$id]);
        gw_redirect('vorlagen.php', "Die Vorlage {$tpl['name']} ist gelöscht. Ihre Protokolle bleiben erhalten.");
    } elseif ($action === 'category-add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name !== '') $db->prepare('INSERT IGNORE INTO gw_categories (name) VALUES (?)')->execute([$name]);
        gw_redirect('vorlagen.php#kategorien');
    } elseif ($action === 'category-rename') {
        $name = trim((string) ($_POST['name'] ?? ''));
        try {
            if ($name !== '') $db->prepare('UPDATE gw_categories SET name = ? WHERE id = ?')->execute([$name, (int) ($_POST['id'] ?? 0)]);
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            gw_redirect('vorlagen.php#kategorien', 'Diese Kategorie gibt es schon.');
        }
        gw_redirect('vorlagen.php#kategorien');
    } elseif ($action === 'category-delete') {
        $db->prepare('DELETE FROM gw_categories WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        gw_redirect('vorlagen.php#kategorien', 'Die Kategorie ist gelöscht; ihre Geräte haben jetzt keine.');
    }
    http_response_code(422);
}

$flash = gw_flash();
$title = ['list' => 'Prüfvorlagen', 'new' => 'Neue Prüfvorlage', 'edit' => 'Prüfvorlage'][$mode];
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$categories = gw_categories();
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($mode === 'list'): ?>
<?php $list = $db->query('SELECT t.*, c.name AS category, (SELECT COUNT(*) FROM gw_item_templates x WHERE x.template_id = t.id) AS n FROM gw_templates t LEFT JOIN gw_categories c ON c.id = t.category_id ORDER BY t.name')->fetchAll() ?>
<p><a class="cta" href="?neu">Neue Vorlage</a></p>
<?php if ($list): ?>
<table class="users">
  <thead><tr><th>Vorlage</th><th>Frist</th><th>Gilt für</th></tr></thead>
  <tbody>
<?php foreach ($list as $t): ?>
    <tr><td><a href="?id=<?= $t['id'] ?>"><?= $h($t['name']) ?></a><?php if ($t['is_external']): ?><br><small class="extern">extern: <?= $h($t['external_body']) ?></small><?php endif ?></td>
      <td><?= $t['interval_months'] ?> Monate</td><td><?= $h($t['category'] ?? 'einzelne Geräte') ?> <span class="muted">(<?= $t['n'] ?>)</span></td></tr>
<?php endforeach ?>
  </tbody>
</table>
<?php else: ?><p class="muted">Noch keine Vorlagen. Beispiel: „Sichtprüfung Schläuche“, Kategorie Schläuche, 12 Monate, Prüfpunkte je Zeile.</p><?php endif ?>

<h2 id="kategorien">Kategorien</h2>
<ul class="rows">
<?php foreach ($categories as $cid => $cname): ?>
  <li><form method="post" class="inline-form"><?= $token ?><input type="hidden" name="id" value="<?= $cid ?>">
    <input name="name" value="<?= $h($cname) ?>" required maxlength="80" aria-label="Name der Kategorie">
    <button type="submit" name="action" value="category-rename" class="link">Umbenennen</button>
    <button type="submit" name="action" value="category-delete" class="link" onclick="return confirm('Kategorie <?= $h($cname) ?> löschen?')">Löschen</button></form></li>
<?php endforeach ?>
</ul>
<form method="post" class="inline-form"><?= $token ?><input type="hidden" name="action" value="category-add">
  <input name="name" required maxlength="80" placeholder="Neue Kategorie, z. B. Atemschutz" aria-label="Neue Kategorie"><button type="submit" class="ghost">Anlegen</button></form>
<?php else: ?>
<?php $v = fn($k, $d = '') => $_POST[$k] ?? $tpl[$k] ?? $d ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <label>Name<input name="name" required maxlength="120" value="<?= $h($v('name')) ?>" placeholder="z. B. Jahresprüfung Leitern"></label>
  <label>Gilt automatisch für Kategorie<select name="category"><option value="">keine (nur von Hand zugeordnet)</option>
<?php foreach ($categories as $cid => $cname): ?>    <option value="<?= $cid ?>"<?= (int) ($_POST['category'] ?? $tpl['category_id'] ?? 0) === $cid ? ' selected' : '' ?>><?= $h($cname) ?></option>
<?php endforeach ?>
  </select></label>
  <label>Frist in Monaten<input name="interval" type="number" min="1" max="120" required value="<?= $h((string) $v('interval_months', $_POST['interval'] ?? 12)) ?>"></label>
  <label class="check"><input type="checkbox" name="external" value="1"<?= ($_POST['external'] ?? $tpl['is_external'] ?? 0) ? ' checked' : '' ?>> Darf der Gerätewart nicht selbst prüfen (z. B. elektrisch, druckführend)</label>
  <label>Wer prüft dann?<input name="external_body" maxlength="120" value="<?= $h($v('external_body')) ?>" placeholder="z. B. Elektrofachkraft, Atemschutzwerkstatt, Hersteller"></label>
  <label>Prüfpunkte<textarea name="points" rows="8" placeholder="Ein Prüfpunkt je Zeile"><?= $h($v('points')) ?></textarea><small>Ein Prüfpunkt je Zeile. Jeder wird bei der Prüfung mit „in Ordnung“, „nicht in Ordnung“ oder „entfällt“ bewertet.</small></label>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="vorlagen.php">Abbrechen</a></p>
</form>
<?php if ($tpl): ?>
<form class="delete" method="post" onsubmit="return confirm('Vorlage löschen? Fälligkeiten dazu verschwinden, Protokolle bleiben.')"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Vorlage löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
