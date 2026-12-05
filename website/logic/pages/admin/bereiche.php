<?php
// Bereiche von FIREWARE an- und abschalten (FW_AREAS in logic/auth.php). Abgeschaltet: fehlt in Menü und Start, die Seiten sind
// für alle gesperrt, die Rechte des Bereichs gelten nicht, Erinnerungen ruhen. Die Daten bleiben erhalten; einschalten stellt alles wieder her.
// Nur für den Admin (Recht „Benutzer und Rollen“); diese Seite selbst gehört zu keinem Bereich und bleibt immer erreichbar.
require __DIR__ . '/../../auth.php';
$user = auth_require('../login.php', 'benutzer');
$canWrite = auth_can_write('benutzer');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_token_ok()) { http_response_code(400); exit('Die Seite war zu lange offen. Bitte neu laden und noch einmal versuchen.'); }
    $on = array_intersect((array) ($_POST['on'] ?? []), array_keys(FW_AREAS));
    $off = array_values(array_diff(array_keys(FW_AREAS), $on));
    fw_areas_save($off);
    $_SESSION['flash'] = $off ? 'Gespeichert. Abgeschaltet: ' . implode(', ', array_map(fn($a) => FW_AREAS[$a][0], $off)) . '.' : 'Gespeichert. Alle Bereiche sind an.';
    header('Location: bereiche.php', true, 303);
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$off = fw_areas_off();
$title = 'Bereiche';
require __DIR__ . '/../../admin.php';
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<p>Hier schaltest du ganze Bereiche von FIREWARE an oder ab. Ein abgeschalteter Bereich verschwindet für alle aus Menü und Start,
  seine Seiten sind gesperrt und seine Erinnerungen ruhen. Die Daten bleiben gespeichert: wieder einschalten, und alles ist wie vorher.
  Die öffentliche Website ändert sich dadurch nicht.</p>
<form method="post"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <ul class="items-list area-toggles">
<?php foreach (FW_AREAS as $key => [$name, $text]): $isOn = !in_array($key, $off, true) ?>
    <li><label><input type="checkbox" name="on[]" value="<?= $key ?>"<?= $isOn ? ' checked' : '' ?><?= $canWrite ? '' : ' disabled' ?>>
      <span><strong><?= $h($name) ?></strong><small><?= $h($text) ?></small></span>
      <span class="pill <?= $isOn ? 'ok' : '' ?>"><?= $isOn ? 'an' : 'aus' ?></span></label></li>
<?php endforeach ?>
  </ul>
<?php if ($canWrite): ?>
  <div class="save-bar"><button type="submit" class="cta"><?= icon('check') ?>Speichern</button><span>Gilt sofort für alle Konten.</span></div>
<?php else: ?>
  <p class="muted">Ändern kann, wer bei „Benutzer und Rollen“ schreiben darf.</p>
<?php endif ?>
</form>
<?php require __DIR__ . '/../../footer.php'; ?>
