<?php
// Einen Standort anlegen (?neu&parent=…) oder bearbeiten (?id=…&bearbeiten): Name, Beschreibung, Lage im Baum, Foto, löschen.
// Angezeigt wird ein Standort im Explorer (liste.php); ein Aufruf ohne neu/bearbeiten leitet dorthin.
// Nimmt außerdem die Bereiche der Standorte darin auf dem Foto entgegen (action=layout, aus dem Explorer).
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
$db = db();
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$loc = $id ? (gw_locations()[$id] ?? null) : null;
if ($id && !$loc) { http_response_code(404); exit('Diesen Standort gibt es nicht.'); }
$new = !$loc;
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['neu']) && !isset($_GET['bearbeiten'])) {
    // frühere Adresse: orte.php?id=…
    header('Location: ' . gw_explore($id, isset($_GET['geraet']) ? (int) $_GET['geraet'] : null), true, 301);
    exit;
}
if (!gw_full()) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
gw_need_write(); // Standorte anlegen/ändern nur mit Schreiben
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';
    $name = trim((string) ($_POST['name'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $parent = (int) ($_POST['parent'] ?? 0) ?: null;
    if ($loc && $action === 'layout') {
        // {Standort-id: [[x, y], …] oder null}; null = Bereich entfernt
        $q = $db->prepare('UPDATE gw_locations SET area = ?, x = NULL, y = NULL, w = NULL, h = NULL WHERE id = ? AND parent_id = ?');
        foreach (json_decode((string) ($_POST['layout'] ?? ''), true) ?: [] as $cid => $area) {
            $area = gw_area($area);
            $q->execute([$area ? json_encode($area) : null, (int) $cid, $id]);
        }
        exit(json_encode(['ok' => true]));
    } elseif ($action === 'save') {
        if ($name === '') $error = 'Bitte einen Namen eingeben.';
        elseif ($loc && $parent !== null && in_array($parent, gw_subtree($id), true)) $error = 'Ein Standort kann nicht in sich selbst liegen.';
        elseif ($parent !== null && !isset(gw_locations()[$parent])) $error = 'Den übergeordneten Standort gibt es nicht.';
        else {
            if ($new) {
                $q = $db->prepare('SELECT COALESCE(MAX(sort), 0) + 1 FROM gw_locations WHERE parent_id <=> ?');
                $q->execute([$parent]);
                $db->prepare('INSERT INTO gw_locations (parent_id, name, description, sort) VALUES (?, ?, ?, ?)')->execute([$parent, $name, $description, (int) $q->fetchColumn()]);
                $id = (int) $db->lastInsertId();
                gw_assign_code('location', $id);
            } else {
                // area zuerst: der Bereich gilt nur auf dem Foto des bisherigen übergeordneten Standorts
                $db->prepare('UPDATE gw_locations SET area = IF(parent_id <=> ?, area, NULL), name = ?, description = ?, parent_id = ?, sort = ? WHERE id = ?')
                    ->execute([$parent, $name, $description, $parent, (int) ($_POST['sort'] ?? 0), $id]);
            }
            $error = gw_save_photo($_FILES['photo'] ?? [], "ort-$id");
            if (!$error) {
                if (($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) $db->prepare('UPDATE gw_locations SET photo = ? WHERE id = ?')->execute(["ort-$id", $id]);
                gw_redirect(gw_explore($id), $new ? "$name ist angelegt." : 'Gespeichert.');
            }
        }
    } elseif ($loc && $action === 'photo-remove') {
        if ($loc['photo']) @unlink((string) gw_photo_path($loc['photo']));
        $db->prepare('UPDATE gw_locations SET photo = NULL WHERE id = ?')->execute([$id]);
        gw_redirect("orte.php?id=$id&bearbeiten", 'Das Foto ist entfernt.');
    } elseif ($loc && $action === 'delete') {
        $q = $db->prepare('SELECT (SELECT COUNT(*) FROM gw_locations WHERE parent_id = ?) + (SELECT COUNT(*) FROM gw_items WHERE location_id = ?)');
        $q->execute([$id, $id]);
        if ($q->fetchColumn() > 0) $error = 'Hier liegen noch Standorte oder Geräte. Bitte zuerst verschieben oder löschen.';
        else {
            if ($loc['photo']) @unlink((string) gw_photo_path($loc['photo']));
            $db->prepare("DELETE FROM gw_codes WHERE target = 'location' AND target_id = ?")->execute([$id]);
            $db->prepare('DELETE FROM gw_locations WHERE id = ?')->execute([$id]);
            gw_redirect(gw_explore($loc['parent_id']), "{$loc['name']} ist gelöscht.");
        }
    }
    http_response_code(422);
}

$flash = gw_flash();
$title = $new ? 'Neuer Standort' : $loc['name'];
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$v = fn($k, $d = '') => $_POST[$k] ?? $loc[$k] ?? $d;
$parentNow = (int) ($_POST['parent'] ?? ($loc ? $loc['parent_id'] : ($_GET['parent'] ?? 0))) ?: null;
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<form class="form" method="post" enctype="multipart/form-data"><?= $token ?><input type="hidden" name="action" value="save">
  <label>Name<input name="name" required maxlength="120" value="<?= $h($v('name')) ?>" placeholder="z. B. TSF-W, Lager, Regal 1, G3"<?= $new ? ' autofocus' : '' ?>></label>
  <label>Beschreibung<input name="description" maxlength="80" value="<?= $h($v('description')) ?>" placeholder="frei, z. B. Fahrzeug, Regal, Fach"></label>
  <label>Liegt in<select name="parent"><option value="">(oberste Ebene)</option><?= gw_location_options($parentNow, null, 0, $id) ?></select></label>
<?php if (!$new): ?>
  <label>Reihenfolge<input name="sort" type="number" value="<?= (int) $v('sort', 0) ?>"><small>Kleinere Zahlen stehen weiter vorne.</small></label>
<?php endif ?>
  <label>Foto<input type="file" name="photo" accept="image/*"><small>Die Standorte darin lassen sich im Explorer als Bereiche auf dem Foto einzeichnen, z. B. Räume auf einem Grundriss.</small></label>
  <p class="actions"><button type="submit" class="cta"><?= $new ? 'Anlegen' : 'Speichern' ?></button><a href="<?= $h(gw_explore($new ? $parentNow : $id)) ?>">Abbrechen</a></p>
</form>
<?php if (!$new): ?>
<?php if ($loc['photo'] && gw_photo_path($loc['photo'])): ?>
<form method="post" class="inline-form"><?= $token ?><img class="thumb" src="foto.php?ort=<?= $id ?>" alt="Foto von <?= $h($loc['name']) ?>"><button type="submit" name="action" value="photo-remove" class="link">Foto entfernen</button></form>
<?php endif ?>
<form class="delete" method="post" onsubmit="return confirm('<?= $h($loc['name']) ?> löschen?')"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Standort löschen</button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
