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
// Was steht an: die nächsten Termine (wie im eigenen Kalender-Abo) und der nächste Stammtisch mit seinem Wirt
$next = [];
if (fw_area_on('termine')) {
    require_once __DIR__ . '/../../termine.php';
    foreach (tm_next((int) $user['role_id']) as $d) $next[] = ['date' => $d['date'], 'time' => $d['time'], 'title' => $d['title'], 'place' => $d['place'],
        'href' => auth_can('termine') ? 'termine/index.php?id=' . $d['id'] : null];
}
$stammtisch = null;
if (fw_area_on('stammtisch') && auth_can('stammtisch')) {
    require_once __DIR__ . '/../../stammtisch.php';
    foreach (st_dates('kommend') as $d) if (!$d['cancelled']) { $stammtisch = $d; break; }
    if ($stammtisch) $next[] = ['date' => $stammtisch['date'], 'time' => $stammtisch['time'], 'title' => 'Stammtisch', 'place' => $stammtisch['place'],
        'href' => 'stammtisch/index.php?id=' . $stammtisch['id'], 'stammtisch' => $stammtisch];
}
usort($next, fn($a, $b) => [$a['date'], (string) $a['time']] <=> [$b['date'], (string) $b['time']]);
$waiting = 0;
if (fw_area_on('kasse') && auth_can('kasse')) { require_once __DIR__ . '/../../kasse.php'; $waiting = ks_receipts_open(); }
$flash = $_SESSION['flash'] ?? null; // z. B. nach „Ich übernehme“
unset($_SESSION['flash']);
$title = 'Start';
require __DIR__ . '/../../admin.php';
?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($quick): ?>
<ul class="big-choice">
<?php foreach ($quick as [$href, $ic, $label, $sub]): ?>  <li><a href="<?= $h($href) ?>"><?= icon($ic) ?><span><strong><?= $h($label) ?></strong><small><?= $h($sub) ?></small></span></a></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php if ($next): $token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">' ?>
<section class="upcoming">
  <h2>Was steht an</h2>
  <ul class="rows">
<?php foreach ($next as $n): $st = $n['stammtisch'] ?? null; $mine = $st && in_array($user['id'], array_column($st['hosts'], 'user_id'), true) ?>
    <li><span><time datetime="<?= $h($n['date']) ?>"><?= ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int) date('w', strtotime($n['date']))] ?>, <?= date('d.m.', strtotime($n['date'])) ?><?= $n['time'] ? ' ' . substr($n['time'], 0, 5) : '' ?></time>
      <?= $n['href'] ? '<a href="' . $h($n['href']) . '">' . $h($n['title']) . '</a>' : '<strong>' . $h($n['title']) . '</strong>' ?><?= $n['place'] !== '' ? ' <small>' . $h($n['place']) . '</small>' : '' ?></span>
<?php if ($st): ?>      <span><?= $mine ? 'Du bist Wirt' : ($st['hosts'] ? 'Wirt: ' . $h(st_host_names($st)) : '<em class="bad">Wirt fehlt</em>') ?>
<?php if (!$mine && !$st['hosts']): ?>        <form method="post" action="stammtisch/selbst.php" class="inline-form"><?= $token ?><input type="hidden" name="termin" value="<?= $st['id'] ?>"><input type="hidden" name="zurueck" value="start"><button type="submit" name="action" value="add" class="ghost"><?= icon('check') ?>Ich übernehme</button></form>
<?php endif ?>      </span>
<?php endif ?>
    </li>
<?php endforeach ?>
  </ul>
</section>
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
