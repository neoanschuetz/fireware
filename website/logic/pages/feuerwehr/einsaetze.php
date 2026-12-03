<?php
$title = 'Einsätze';
require __DIR__ . '/../../header.php';
// Die öffentlichen Einsätze aus FIREWARE › Einsätze (logic/einsaetze.php), nach Jahren, der neueste zuerst
require_once __DIR__ . '/../../einsaetze.php';
try { $calls = ez_list(false); } catch (Throwable) { $calls = []; }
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
  <li><time datetime="<?= $h($call['date']) ?>"><?= day($call['date']) ?></time><div><strong><?= $h($call['keyword']) ?></strong><?= empty($call['place']) ? '' : ', ' . $h($call['place']) ?><?= empty($call['text']) ? '' : '<p>' . $h($call['text']) . '</p>' ?><?php if ($pics = ez_images((int) $call['id'])): ?><p class="call-pics"><?php foreach ($pics as $img): ?><a href="<?= $base ?>assets/galerie/<?= $h($img['name']) ?>.jpg"><?= gl_img($img, $base, '10rem') ?></a><?php endforeach ?></p><?php endif ?></div></li>
<?php endforeach ?>
</ul>
<?php endforeach ?>
<?php require __DIR__ . '/../../footer.php'; ?>
