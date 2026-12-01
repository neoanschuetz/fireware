<?php
// Lernvideos: die öffentlichen Links aus FIREWARE (Jugendfeuerwehr › Videos), nach Rubrik
require __DIR__ . '/../../../jugendfeuerwehr.php';
$title = 'Videos';
require __DIR__ . '/../../../header.php';
try { $groups = jf_by_category(jf_videos(false)); } catch (Throwable) { $groups = null; }
?>
<p>Lernvideos und Links für die Ausbildung in der Jugendfeuerwehr.</p>
<?php if ($groups === null): ?><p class="todo">Die Videos sind gerade nicht erreichbar.</p>
<?php elseif (!$groups): ?><p class="todo">Noch sind keine Videos eingestellt.</p>
<?php endif ?>
<?php foreach ($groups ?? [] as $category => $list): ?>
<?php if ($category !== '' || count($groups) > 1): ?><h2><?= $h($category !== '' ? $category : 'Weitere') ?></h2><?php endif ?>
<ul class="files">
<?php foreach ($list as $v): ?>
  <li><span><a href="<?= $h($v['url']) ?>" rel="noopener noreferrer"><?= $h($v['title']) ?></a><?php if ($v['description'] !== ''): ?><br><?= nl2br($h($v['description'])) ?><?php endif ?></span><small><?= $h(jf_host($v['url'])) ?></small></li>
<?php endforeach ?>
</ul>
<?php endforeach ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
