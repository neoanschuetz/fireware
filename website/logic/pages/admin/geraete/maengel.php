<?php
// Mängel: ?geraet=… meldet einen Mangel an einem Gerät (dürfen alle Kameraden), ohne Parameter die Liste zum Bearbeiten.
// Eine Meldung setzt das Gerät auf "Mangel gemeldet" oder "nicht einsatzbereit" und benachrichtigt die eingestellten Funktionen.
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
$db = db();
$full = gw_full();
$itemId = isset($_GET['geraet']) ? (int) $_GET['geraet'] : null;
$item = $itemId ? gw_item($itemId) : null;
if ($itemId && (!$item || $item['status'] === 'ausgemustert')) { http_response_code(404); exit('Dieses Gerät gibt es nicht (mehr).'); }
if (!$item && !$full) { http_response_code(403); exit('Dafür fehlt die Berechtigung.'); }
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($item && $action === 'report') {
        $text = trim((string) ($_POST['text'] ?? ''));
        $unready = !empty($_POST['unready']) ? 1 : 0;
        if ($text === '') $error = 'Bitte kurz beschreiben, was nicht passt.';
        else {
            $db->prepare('INSERT INTO gw_defects (item_id, reported_by, text, unready) VALUES (?, ?, ?, ?)')->execute([$itemId, $user['id'], $text, $unready]);
            $did = (int) $db->lastInsertId();
            $photoError = gw_save_photo($_FILES['photo'] ?? [], "mangel-$did");
            if (!$photoError && gw_photo_path("mangel-$did")) $db->prepare('UPDATE gw_defects SET photo = ? WHERE id = ?')->execute(["mangel-$did", $did]);
            gw_refresh_status($itemId);
            gw_mail(gw_settings()['defect_roles'], ($unready ? 'NICHT EINSATZBEREIT: ' : 'Mangel: ') . $item['name'],
                gw_user_name($user) . " meldet einen Mangel.\n\nGerät: {$item['name']}\nOrt: " . (gw_location_path($item['location_id']) ?: '–')
                . "\nEinsatzbereit: " . ($unready ? 'NEIN' : 'ja') . "\n\n$text\n\n" . gw_url("geraet.php?id=$itemId"));
            gw_redirect("geraet.php?id=$itemId", 'Danke, der Mangel ist gemeldet.' . ($photoError ? " Das Foto fehlt: $photoError" : ''));
        }
    } elseif ($full && in_array($action, ['resolve', 'unready', 'ready'], true)) {
        $q = $db->prepare('SELECT item_id FROM gw_defects WHERE id = ? AND resolved_at IS NULL');
        $q->execute([(int) ($_POST['id'] ?? 0)]);
        $defectItem = $q->fetchColumn();
        if ($defectItem) {
            if ($action === 'resolve') $db->prepare('UPDATE gw_defects SET resolved_at = NOW(), resolved_by = ?, resolution = ? WHERE id = ?')->execute([$user['id'], trim((string) ($_POST['resolution'] ?? '')), (int) $_POST['id']]);
            else $db->prepare('UPDATE gw_defects SET unready = ? WHERE id = ?')->execute([$action === 'unready' ? 1 : 0, (int) $_POST['id']]);
            gw_refresh_status((int) $defectItem);
        }
        gw_redirect('maengel.php', $action === 'resolve' ? 'Als behoben markiert.' : 'Gespeichert.');
    }
    http_response_code(422);
}

$flash = gw_flash();
$title = $item ? 'Mangel melden' : 'Mängel';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($item): ?>
<p class="lead"><?= $h($item['name']) ?></p>
<p class="muted"><?= $h(gw_location_path($item['location_id']) ?: 'ohne Standort') ?></p>
<form class="form" method="post" enctype="multipart/form-data"><?= $token ?><input type="hidden" name="action" value="report">
  <label>Was ist los?<textarea name="text" rows="4" required placeholder="z. B. Kupplung undicht, Schlauch hat ein Loch, fehlt im Fach"><?= $h((string) ($_POST['text'] ?? '')) ?></textarea></label>
  <label class="check"><input type="checkbox" name="unready" value="1"<?= !empty($_POST['unready']) ? ' checked' : '' ?>> Gerät ist nicht einsatzbereit</label>
  <label><?= icon('camera') ?>Foto (freiwillig)<input type="file" name="photo" accept="image/*" capture="environment"></label>
  <p class="actions"><button type="submit" class="cta">Mangel melden</button><a href="geraet.php?id=<?= $itemId ?>">Abbrechen</a></p>
</form>
<?php else: ?>
<?php
$open = $db->query('SELECT d.*, i.name AS item, i.location_id, u.name AS reporter, u.email FROM gw_defects d JOIN gw_items i ON i.id = d.item_id LEFT JOIN users u ON u.id = d.reported_by
    WHERE d.resolved_at IS NULL ORDER BY d.unready DESC, d.created_at')->fetchAll();
$done = $db->query('SELECT d.*, i.name AS item, u.name AS resolver FROM gw_defects d JOIN gw_items i ON i.id = d.item_id LEFT JOIN users u ON u.id = d.resolved_by
    WHERE d.resolved_at IS NOT NULL ORDER BY d.resolved_at DESC LIMIT 30')->fetchAll();
?>
<?php if (!$open): ?><p>Keine offenen Mängel.</p><?php endif ?>
<?php foreach ($open as $d): ?>
<article class="defect" id="m<?= $d['id'] ?>">
  <h3><a href="geraet.php?id=<?= $d['item_id'] ?>"><?= $h($d['item']) ?></a> <?= $d['unready'] ? gw_status_badge('defekt') : gw_status_badge('mangel') ?></h3>
  <p><?= nl2br($h($d['text'])) ?></p>
  <p class="muted"><?= gw_date($d['created_at'], true) ?>, <?= $h($d['reporter'] ?: ($d['email'] ?? 'gelöschter Benutzer')) ?> · <?= $h(gw_location_path($d['location_id']) ?: 'ohne Standort') ?></p>
<?php if ($d['photo']): ?>  <a href="foto.php?mangel=<?= $d['id'] ?>"><img class="thumb" src="foto.php?mangel=<?= $d['id'] ?>" alt="Foto zum Mangel" loading="lazy"></a>
<?php endif ?>
  <form class="inline-form" method="post"><?= $token ?><input type="hidden" name="id" value="<?= $d['id'] ?>">
    <input name="resolution" maxlength="500" placeholder="Was wurde gemacht?" aria-label="Was wurde gemacht?">
    <button type="submit" name="action" value="resolve" class="cta">Behoben</button>
    <button type="submit" name="action" value="<?= $d['unready'] ? 'ready' : 'unready' ?>" class="link"><?= $d['unready'] ? 'Doch einsatzbereit' : 'Nicht einsatzbereit' ?></button>
  </form>
</article>
<?php endforeach ?>
<?php if ($done): ?>
<h2>Zuletzt behoben</h2>
<ul class="rows">
<?php foreach ($done as $d): ?>  <li><span><a href="geraet.php?id=<?= $d['item_id'] ?>"><?= $h($d['item']) ?></a>: <?= $h(mb_strimwidth($d['text'], 0, 80, '…')) ?></span><span class="muted"><?= gw_date($d['resolved_at']) ?><?= $d['resolution'] ? ' · ' . $h($d['resolution']) : '' ?></span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
