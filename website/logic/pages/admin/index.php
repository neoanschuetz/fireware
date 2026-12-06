<?php
// Start von FIREWARE: die Anwendungen, die der Angemeldete nutzen darf (logic/apps.php)
require __DIR__ . '/../../auth.php';
$user = auth_require('../login.php');
$apps = array_filter(require __DIR__ . '/../../apps.php', fn($a) => auth_can($a['can']) && $a['pages']()); // ohne sichtbare Unterpunkte keine Kachel
// Für alle gleich oben: Rechnung einreichen (an den Kassier), Mangel melden (an den Gerätewart) und Fahrt eintragen, sofern die Bereiche an sind
$quick = [];
if (fw_area_on('kasse')) $quick[] = ['kasse/einreichen.php', 'camera', 'Rechnung einreichen', 'Foto machen, Betrag eintragen – an den Kassier'];
if (fw_area_on('inventur') && auth_can_write('maengel')) $quick[] = ['geraete/maengel.php?melden', 'alert', 'Mangel melden', 'Gerät mit QR-Code oder allgemein – an den Gerätewart'];
if (fw_area_on('fahrzeuge') && auth_can_write(['fahrzeuge', 'maengel', 'einsaetze'])) $quick[] = ['fahrzeuge/fahrt.php?neu', 'route', 'Fahrt eintragen', 'Fahrtenbuch: Fahrzeug, Anlass, km-Stand'];
$waiting = 0;
if (fw_area_on('kasse') && auth_can('kasse')) { require_once __DIR__ . '/../../kasse.php'; $waiting = ks_receipts_open(); }
$title = 'Start';
require __DIR__ . '/../../admin.php';
?>
<?php if ($quick): ?>
<ul class="big-choice">
<?php foreach ($quick as [$href, $ic, $label, $sub]): ?>  <li><a href="<?= $h($href) ?>"><?= icon($ic) ?><span><strong><?= $h($label) ?></strong><small><?= $h($sub) ?></small></span></a></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if ($waiting): ?><p class="hint"><a href="kasse/eingereicht.php"><?= $waiting ?> eingereichte Rechnung<?= $waiting > 1 ? 'en warten' : ' wartet' ?> auf die Buchung</a></p><?php endif ?>
<ul class="apps">
<?php foreach ($apps as $a): ?>
  <li><a href="<?= $h($a['href'] ?? preg_replace('~index\.php$~', '', array_key_first($a['pages']()))) ?>"><?= icon($a['icon'] ?? 'folder') ?><span class="lettering"><?= $h($a['name']) ?></span><span><?= $h($a['text']) ?></span></a></li>
<?php endforeach ?>
</ul>
<?php if (!$apps): ?><p>Für deine Rolle ist noch keine Anwendung freigeschaltet.</p><?php endif ?>
<p class="quick"><button type="button" class="ghost" id="install" hidden><?= icon('install') ?>App installieren</button></p>
<div class="install-ios" id="install-ios" hidden>
  <p><strong>Auf dem iPhone installieren:</strong> unten in Safari auf <em>Teilen</em> tippen (Quadrat mit Pfeil nach oben), dann <em>Zum Home-Bildschirm</em>. Danach startet FIREWARE mit eigenem Symbol im Vollbild.</p>
</div>
<script src="<?= $base ?>logic/installieren.js?v=<?= @filemtime(__DIR__ . '/../../installieren.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/../../footer.php'; ?>
