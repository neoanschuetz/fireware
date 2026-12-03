<?php
$title = 'Übungen und Termine';
require __DIR__ . '/../../header.php';
// Die öffentlichen kommenden Termine der Feuerwehr und Jugend aus FIREWARE › Termine (logic/termine.php), der nächste zuerst
require_once __DIR__ . '/../../termine.php';
$dates = tm_public(['feuerwehr', 'jugend']);
?>
<?php if ($dates): ?>
<ul class="log">
<?php foreach ($dates as $d): ?>
  <li><time datetime="<?= $h($d['date']) ?>"><?= day($d['date'], true) ?></time><div><?= $d['kind'] === 'jugend' ? 'Jugendfeuerwehr: ' : '' ?><strong><?= $h($d['title']) ?></strong><?= empty($d['time']) ? '' : ', ' . substr($d['time'], 0, 5) . ' Uhr' ?><?= $d['place'] === '' ? '' : ', ' . $h($d['place']) ?><?= $d['note'] === '' ? '' : '<p>' . $h($d['note']) . '</p>' ?></div></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Aktuell stehen keine Übungen oder Termine an.</p>
<?php endif ?>
<p>Feste und Feiern des Vereins stehen unter <a href="../verein/veranstaltungen.php">Veranstaltungen</a>.</p>
<p><a href="webcal://<?= $h($_SERVER['HTTP_HOST'] ?? 'ff-mariakirchen.de') ?>/kalender.ics">Termine im eigenen Kalender abonnieren</a> – die öffentlichen Termine erscheinen dann von selbst im Handy-Kalender. Mitglieder finden ihren persönlichen Link mit den internen Terminen in FIREWARE unter Mein Konto.</p>
<?php require __DIR__ . '/../../footer.php'; ?>
