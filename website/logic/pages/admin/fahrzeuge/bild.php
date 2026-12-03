<?php
// Ein Bild eines Fahrzeugs, als Fenster (?fahrzeug=…&bild=…): als Titelbild nach vorne oder vom Fahrzeug nehmen.
// Das Bild selbst (Beschreibung, Bildquelle, Löschen) gehört der Galerie. Recht „Fahrzeuge“.
require __DIR__ . '/../../../fahrzeuge.php';
require __DIR__ . '/../../../geraete.php';
$user = fz_page('../../login.php');
if (!fz_manage()) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
$vehicle = fz_vehicle((int) ($_GET['fahrzeug'] ?? 0));
$images = $vehicle ? fz_images($vehicle['id']) : [];
$image = array_values(array_filter($images, fn($i) => $i['name'] === ($_GET['bild'] ?? '')))[0] ?? null;
if (!$image) { http_response_code(404); exit('Dieses Bild gehört nicht zu diesem Fahrzeug.'); }
$back = "index.php?id={$vehicle['id']}&tab=website";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = db();
    if (($_POST['action'] ?? '') === 'front') {
        $db->prepare('UPDATE fz_images SET sort = (SELECT m FROM (SELECT MIN(sort) - 1 AS m FROM fz_images WHERE vehicle_id = ?) x) WHERE vehicle_id = ? AND image = ?')->execute([$vehicle['id'], $vehicle['id'], $image['name']]);
        gw_redirect($back, 'Das ist jetzt das Titelbild.');
    }
    if (($_POST['action'] ?? '') === 'remove') {
        $db->prepare('DELETE FROM fz_images WHERE vehicle_id = ? AND image = ?')->execute([$vehicle['id'], $image['name']]);
        gw_redirect($back, 'Das Bild ist nicht mehr beim Fahrzeug (in der Galerie bleibt es).');
    }
}
$title = "Bild von {$vehicle['short']}";
require __DIR__ . '/../../../admin.php';
$first = $images[0]['name'] === $image['name'];
?>
<img class="preview" src="../../assets/galerie/<?= $h($image['name']) ?>-klein.jpg" alt="">
<p><?= $h($image['alt'] ?: 'ohne Beschreibung') ?><?= $image['credit'] !== '' ? ' <span class="muted">· Foto: ' . $h($image['credit']) . '</span>' : '' ?></p>
<form method="post" class="actions"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
<?php if (!$first): ?>  <button type="submit" name="action" value="front" class="cta">Als Titelbild</button>
<?php endif ?>
  <button type="submit" name="action" value="remove" class="ghost">Vom Fahrzeug nehmen</button>
</form>
<?php if (auth_can('galerie')): ?><p class="muted">Beschreibung und Bildquelle ändern: <a href="../galerie/index.php">Galerie</a>.</p><?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
