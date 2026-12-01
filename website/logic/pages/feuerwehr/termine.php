<?php
$title = 'Übungen und Termine';
require __DIR__ . '/../../header.php';
// Die Termine stehen in logic/termine.php; hier nur die kommenden, der nächste zuerst
$dates = array_filter(require __DIR__ . '/../../termine.php', fn($d) => $d['date'] >= date('Y-m-d'));
usort($dates, fn($a, $b) => strcmp($a['date'] . ($a['time'] ?? ''), $b['date'] . ($b['time'] ?? '')));
?>
<?php if ($dates): ?>
<ul class="log">
<?php foreach ($dates as $d): ?>
  <li><time datetime="<?= $h($d['date']) ?>"><?= day($d['date'], true) ?></time><div><strong><?= $h($d['title']) ?></strong><?= empty($d['time']) ? '' : ', ' . $h($d['time']) . ' Uhr' ?><?= empty($d['place']) ? '' : ', ' . $h($d['place']) ?></div></li>
<?php endforeach ?>
</ul>
<?php else: ?>
<p>Aktuell stehen keine Übungen oder Termine an.</p>
<?php endif ?>
<p>Feste und Feiern des Vereins stehen unter <a href="../verein/veranstaltungen.php">Veranstaltungen</a>.</p>
<?php require __DIR__ . '/../../footer.php'; ?>
