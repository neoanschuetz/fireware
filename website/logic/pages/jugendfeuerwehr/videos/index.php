<?php
// Lernvideos: die öffentlichen Links aus FIREWARE (Jugendfeuerwehr › Videos), nach Rubrik
require __DIR__ . '/../../../jugendfeuerwehr.php';
$title = 'Lernvideos für die Jugendfeuerwehr';
$description = 'Lernvideos und Links für die Ausbildung in der Jugendfeuerwehr: Gerätekunde, Knoten, Erste Hilfe und mehr – zusammengestellt von der Jugendfeuerwehr Mariakirchen.';
require __DIR__ . '/../../../header.php';
try { $groups = jf_by_category(jf_videos(false)); } catch (Throwable) { $groups = null; }
?>
<p>Lernvideos und Links für die Ausbildung in der Jugendfeuerwehr, ausgewählt von unseren Jugendwarten. Passend dazu gibt es fertige <a href="../uebungen/">Übungen für die Jugendfeuerwehr</a> zum Herunterladen.</p>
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
