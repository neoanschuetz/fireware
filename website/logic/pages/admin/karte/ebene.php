<?php
// Eine Ebene der Karte anlegen (?neu) oder bearbeiten und löschen (?id=…), als Fenster: Name, Reihenfolge, sichtbar für (Rollen, role_access 'ebene').
// Löschen nur, wenn sie keine Arten mehr hat. Schreiben „Karte“.
require __DIR__ . '/../../../karte.php';
$user = auth_require('../../login.php', 'karte');
km_require_write();
$db = db();
$entry = isset($_GET['id']) ? (km_layers()[(int) $_GET['id']] ?? null) : null;
if (isset($_GET['id']) && !$entry) { http_response_code(404); exit('Diese Ebene gibt es nicht.'); }
$used = $entry ? (int) $db->query('SELECT COUNT(*) FROM map_kinds WHERE layer_id = ' . $entry['id'])->fetchColumn() : 0;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 60);
    $sort = max(-999, min(999, (int) ($_POST['sort'] ?? 0)));
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete' && $entry) {
        if ($used) $error = 'Die Ebene hat noch Arten. Erst diese löschen oder in eine andere Ebene verschieben.';
        else {
            $db->prepare('DELETE FROM map_layers WHERE id = ?')->execute([$entry['id']]);
            access_delete('ebene', $entry['id']);
            km_go('index.php', "Die Ebene „{$entry['name']}“ ist gelöscht.");
        }
    } elseif ($name === '') $error = 'Bitte einen Namen eingeben, z. B. „Wasser“ oder „Gefahren“.';
    else {
        try {
            if ($entry) $db->prepare('UPDATE map_layers SET name = ?, sort = ? WHERE id = ?')->execute([$name, $sort, $entry['id']]);
            else $db->prepare('INSERT INTO map_layers (name, sort) VALUES (?, ?)')->execute([$name, $sort]);
            $id = $entry['id'] ?? (int) $db->lastInsertId();
            access_save('ebene', $id, (array) ($_POST['roles'] ?? []));
            km_go("index.php?gruppe=ebene-$id", $entry ? 'Gespeichert.' : "Die Ebene „{$name}“ ist angelegt. Jetzt darin eine Art anlegen.");
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $error = 'Eine Ebene mit diesem Namen gibt es schon.';
        }
    }
    http_response_code(422);
}
$title = $entry ? 'Ebene bearbeiten' : 'Neue Ebene';
require __DIR__ . '/../../../admin.php';
$chosen = $_SERVER['REQUEST_METHOD'] === 'POST' ? array_map('intval', (array) ($_POST['roles'] ?? [])) : ($entry ? access_roles('ebene', $entry['id']) : []);
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form" method="post"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <div class="pair"><label>Name<input name="name" required maxlength="60" value="<?= $h((string) ($_POST['name'] ?? $entry['name'] ?? '')) ?>" placeholder="z. B. Wasser"></label>
    <label>Reihenfolge <small>(kleine Zahl = weiter oben)</small><input name="sort" type="number" min="-999" max="999" value="<?= $h((string) ($_POST['sort'] ?? $entry['sort'] ?? 0)) ?>"></label></div>
  <fieldset class="roles"><legend>Sichtbar für</legend>
<?php foreach (roles() as $rid => $rname): ?>    <label class="check"><input type="checkbox" name="roles[]" value="<?= $rid ?>"<?= in_array($rid, $chosen, true) ? ' checked' : '' ?>> <?= $h($rname) ?></label>
<?php endforeach ?>
    <small>Keine angekreuzt = alle mit Recht „Karte“. Sonst nur diese Rollen (z. B. Schlüsseldepots nur für Führungskräfte); der Admin sieht immer alles.</small>
  </fieldset>
  <p class="actions"><button type="submit" class="cta"><?= $entry ? 'Speichern' : 'Anlegen' ?></button><a href="index.php">Abbrechen</a></p>
</form>
<?php if ($entry): ?>
<?php if ($used): ?><p class="muted">Die Ebene hat <?= $used === 1 ? 'eine Art' : "$used Arten" ?>, daher nicht löschbar.</p>
<?php else: ?><form class="delete" method="post" data-confirm="Ebene „<?= $h($entry['name']) ?>“ löschen?"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>"><button type="submit" name="action" value="delete" class="ghost">Ebene löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
