<?php
// Übungen für Jugendwarte: die öffentlichen aus FIREWARE (Jugendfeuerwehr › Übungen), nach Rubrik
require __DIR__ . '/../../../jugendfeuerwehr.php';
$title = 'Übungen';
require __DIR__ . '/../../../header.php';
try { $groups = jf_by_category(jf_exercises(false)); } catch (Throwable) { $groups = null; }
?>
<p>Übungen zum Selbermachen für Jugendwarte: Beschreibung, Alarmfax, Einsatzbildschirm und was sonst dazugehört.</p>
<?php if ($groups === null): ?><p class="todo">Die Übungen sind gerade nicht erreichbar.</p>
<?php elseif (!$groups): ?><p class="todo">Noch sind keine Übungen eingestellt.</p>
<?php endif ?>
<?php foreach ($groups ?? [] as $category => $list): ?>
<?php if ($category !== '' || count($groups) > 1): ?><h2><?= $h($category !== '' ? $category : 'Weitere') ?></h2><?php endif ?>
<?php foreach ($list as $e): ?>
<h3><?= $h($e['title']) ?></h3>
<?php if ($e['description'] !== ''): ?><p><?= nl2br($h($e['description'])) ?></p><?php endif ?>
<?php if ($e['files']): ?>
<ul class="files">
<?php foreach ($e['files'] as $f): ?>
  <li><a href="datei.php?id=<?= $f['id'] ?>"><?= $h(pathinfo($f['name'], PATHINFO_FILENAME)) ?></a><small><?= $h(strtoupper(pathinfo($f['name'], PATHINFO_EXTENSION))) ?>, <?= jf_size((int) $f['size']) ?></small></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php endforeach ?>
<?php endforeach ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
