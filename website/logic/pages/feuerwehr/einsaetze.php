<?php
$title = 'Einsätze';
require __DIR__ . '/../../header.php';
// Die Einsätze stehen in logic/einsaetze.php; hier nach Jahren, der neueste zuerst
$calls = require __DIR__ . '/../../einsaetze.php';
usort($calls, fn($a, $b) => strcmp($b['date'], $a['date']));
$years = [];
foreach ($calls as $call) $years[substr($call['date'], 0, 4)][] = $call;
?>
<?php if (!$calls): ?>
<p class="todo">Noch sind keine Einsätze eingetragen.</p>
<?php endif ?>
<?php foreach ($years as $year => $list): ?>
<h2><?= $year ?></h2>
<ul class="log">
<?php foreach ($list as $call): ?>
  <li><time datetime="<?= $h($call['date']) ?>"><?= day($call['date']) ?></time><div><strong><?= $h($call['keyword']) ?></strong><?= empty($call['place']) ? '' : ', ' . $h($call['place']) ?><?= empty($call['text']) ? '' : '<p>' . $h($call['text']) . '</p>' ?></div></li>
<?php endforeach ?>
</ul>
<?php endforeach ?>
<?php require __DIR__ . '/../../footer.php'; ?>
