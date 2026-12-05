<?php
// Etiketten tauschen: QR-Etikett eines Geräts oder Standorts als lesbar (i.O.) oder abgenutzt (n.i.O.) markieren (POST code, ok, zurueck)
// und die Liste aller n.i.O.-Etiketten, gesammelt neu zu drucken. Getauscht wird mit demselben Code (ID bleibt), danach wieder i.O.
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
gw_need_write(); // ein Werkzeug: ohne Schreibrecht gibt es hier nichts zu tun
$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gw_need_write();
    $code = gw_normalize_code((string) ($_POST['code'] ?? ''));
    $q = $db->prepare('SELECT target, target_id FROM gw_codes WHERE code = ? AND target IS NOT NULL');
    $q->execute([$code]);
    $what = $q->fetch();
    // Zurück nur innerhalb der Inventur
    $back = (string) ($_POST['zurueck'] ?? '');
    if (!preg_match('~^(liste|etikett)\.php(\?[\w=&%.-]*)?$~', $back)) $back = 'etikett.php';
    if (!$what) gw_redirect($back, 'Diesen Code gibt es nicht.');
    $ok = ($_POST['ok'] ?? '') === '1';
    gw_label_set($code, $ok);
    gw_redirect($back, $ok ? "Etikett $code ist wieder i.O." : "Etikett $code ist n.i.O. und steht unter „Etiketten tauschen“.");
}

$list = gw_labels_to_replace();
$write = gw_full(true);
$flash = gw_flash();
$title = 'Etiketten tauschen';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$sheets = ['5x13' => '65 je Bogen (38 × 21,2 mm)', '11x14' => '154 je Seite zum Ausschneiden'];
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<p>Etiketten, deren QR-Code sich nicht mehr lesen lässt (n.i.O.). Neu gedruckt wird mit derselben ID: ausdrucken, über das alte kleben
  und hier „Neues Etikett klebt“ antippen. Markieren lässt sich ein Etikett auf der Seite des Geräts oder Standorts.</p>
<?php if (!$list): ?>
<p class="muted">Alle Etiketten sind i.O.</p>
<?php else: ?>
<form class="inline-form" action="codes.php" target="_blank"><input type="hidden" name="pdf"><input type="hidden" name="ersetzen">
  <select name="bogen" aria-label="Etikettenbogen"><?php foreach ($sheets as $k => $label): ?><option value="<?= $k ?>"><?= $h($label) ?></option><?php endforeach ?></select>
  <button type="submit" class="cta"><?= icon('print') ?>Alle <?= count($list) ?> drucken</button>
</form>
<ul class="rows">
<?php foreach ($list as $l): $link = $l['target'] === 'item' ? gw_explore($l['place'], (int) $l['target_id']) : gw_explore((int) $l['target_id']) ?>
  <li><span><a href="<?= $h($link) ?>"><strong><?= $h($l['name']) ?></strong></a> <span class="muted"><?= $l['target'] === 'location' ? 'Standort' : $h(gw_location_path($l['place']) ?: '') ?></span><br>
    <small><?= $h($l['code']) ?> · n.i.O. seit <?= gw_date($l['reported_at']) ?></small></span>
    <span><a href="codes.php?pdf&amp;<?= $l['target'] === 'item' ? 'geraete' : 'orte' ?>=<?= (int) $l['target_id'] ?>" target="_blank">drucken</a>
<?php if ($write): ?>
      <form method="post" class="inline"><?= $token ?><input type="hidden" name="code" value="<?= $h($l['code']) ?>"><input type="hidden" name="ok" value="1"><input type="hidden" name="zurueck" value="etikett.php">
        <button type="submit" class="link">Neues Etikett klebt</button></form>
<?php endif ?>
    </span></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
