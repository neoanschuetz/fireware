<?php
// Auswahllisten der Dienstakte: Lehrgänge, Dienstgrade, Ehrungen, Leistungsprüfungsstufen. Reihenfolge = Sortierzahl.
// Gelöschte Einträge bleiben in den Akten als leerer Verweis stehen; deshalb wird ein benutzter Eintrag nicht gelöscht.
require __DIR__ . '/../../../mitglieder.php';
$user = mb_page('../../login.php');
if (!mb_service()) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
$db = db();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kind = isset(MB_CATALOGS[$_POST['kind'] ?? '']) ? $_POST['kind'] : null;
    $id = (int) ($_POST['id'] ?? 0);
    $f = [mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120), mb_substr(trim((string) ($_POST['short'] ?? '')), 0, 20), (int) ($_POST['sort'] ?? 0)];
    try {
        switch ($_POST['action'] ?? '') {
            case 'add':
                if ($kind && $f[0] !== '') $db->prepare('INSERT INTO mb_catalog (kind, name, short, sort) VALUES (?, ?, ?, ?)')->execute([$kind, ...$f]);
                break;
            case 'save':
                if ($f[0] !== '') $db->prepare('UPDATE mb_catalog SET name = ?, short = ?, sort = ? WHERE id = ?')->execute([...$f, $id]);
                break;
            case 'delete':
                $q = $db->prepare('SELECT COUNT(*) FROM mb_entries WHERE catalog_id = ?');
                $q->execute([$id]);
                if ($q->fetchColumn() > 0) $error = 'Dieser Eintrag steht schon in Akten und bleibt deshalb.';
                else $db->prepare('DELETE FROM mb_catalog WHERE id = ?')->execute([$id]);
                break;
        }
    } catch (PDOException $e) {
        if ($e->errorInfo[1] !== 1062) throw $e;
        $error = 'Diesen Namen gibt es schon.';
    }
    if (!$error) { header('Location: kataloge.php' . ($kind ? "#$kind" : ''), true, 303); exit; }
    http_response_code(422);
}

$title = 'Kataloge';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$used = $db->query('SELECT catalog_id, COUNT(*) FROM mb_entries WHERE catalog_id IS NOT NULL GROUP BY catalog_id')->fetchAll(PDO::FETCH_KEY_PAIR);
$byKind = [];
foreach (mb_catalog() as $c) $byKind[$c["kind"]][] = $c;
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<p>Die Auswahllisten in der Dienstakte. Kürzel braucht es nur bei Dienstgraden (steht in der Liste neben dem Namen).</p>
<?php foreach (MB_CATALOGS as $kind => $name): ?>
<h2 id="<?= $kind ?>"><?= $h($name) ?></h2>
<ul class="rows">
<?php foreach ($byKind[$kind] ?? [] as $c): ?>
  <li><form method="post" class="inline-form"><?= $token ?><input type="hidden" name="id" value="<?= $c['id'] ?>"><input type="hidden" name="kind" value="<?= $kind ?>">
    <input name="sort" type="number" value="<?= $c['sort'] ?>" class="num" aria-label="Reihenfolge">
    <input name="name" value="<?= $h($c['name']) ?>" required maxlength="120" aria-label="Name">
<?php if ($kind === 'rank'): ?>    <input name="short" value="<?= $h($c['short']) ?>" maxlength="20" class="num" aria-label="Kürzel">
<?php endif ?>
    <button type="submit" name="action" value="save" class="link">Speichern</button>
<?php if (empty($used[$c['id']])): ?>    <button type="submit" name="action" value="delete" class="link" onclick="return confirm('<?= $h($c['name']) ?> löschen?')">Löschen</button>
<?php else: ?>    <small class="muted"><?= $used[$c['id']] ?>× vergeben</small>
<?php endif ?>
  </form></li>
<?php endforeach ?>
</ul>
<form method="post" class="inline-form"><?= $token ?><input type="hidden" name="action" value="add"><input type="hidden" name="kind" value="<?= $kind ?>">
  <input name="sort" type="number" value="<?= count($byKind[$kind] ?? []) + 1 ?>" class="num" aria-label="Reihenfolge">
  <input name="name" required maxlength="120" placeholder="Neu" aria-label="Neuer Eintrag">
<?php if ($kind === 'rank'): ?>  <input name="short" maxlength="20" class="num" placeholder="Kürzel" aria-label="Kürzel">
<?php endif ?>
  <button type="submit" class="ghost">Anlegen</button></form>
<?php endforeach ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
