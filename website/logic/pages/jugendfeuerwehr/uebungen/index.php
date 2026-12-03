<?php
// Übungen für Jugendwarte: die öffentlichen aus FIREWARE (Jugendfeuerwehr › Übungen), nach Rubrik
require __DIR__ . '/../../../jugendfeuerwehr.php';
$title = 'Übungen für die Jugendfeuerwehr';
$description = 'Jugendfeuerwehr-Übungen zum Nachmachen: fertige Übungsszenarien mit Übungsbeschreibung, Alarmfax und Einsatzbildschirm – kostenlos für Jugendwarte zum Herunterladen.';
try { $groups = jf_by_category(jf_exercises(false)); } catch (Throwable) { $groups = null; }
// Für Suchmaschinen: die Übungen als Liste von Lernmaterial
$jsonld = $groups ? [['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Übungen für die Jugendfeuerwehr',
    'itemListElement' => array_values(array_map(fn($e, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $e['title'], 'url' => jf_slug($e)],
        $all = array_merge(...array_values($groups)), array_keys($all)))]] : [];
require __DIR__ . '/../../../header.php';
?>
<p class="lead">Übungsideen für die Jugendfeuerwehr – fertig ausgearbeitet und kostenlos.</p>
<p>Hier stellen wir unsere Übungen für andere Jugendfeuerwehren bereit: Übungsbeschreibung, Alarmfax, Einsatzbildschirm und was sonst zu einer realistischen Jugendfeuerwehr-Übung gehört. Einfach herunterladen, anpassen und mit der eigenen Gruppe üben.</p>
<?php if ($groups === null): ?><p class="todo">Die Übungen sind gerade nicht erreichbar.</p>
<?php elseif (!$groups): ?><p class="todo">Noch sind keine Übungen eingestellt.</p>
<?php endif ?>
<?php foreach ($groups ?? [] as $category => $list): ?>
<?php if ($category !== '' || count($groups) > 1): ?><h2><?= $h($category !== '' ? $category : 'Weitere') ?></h2><?php endif ?>
<?php foreach ($list as $e): ?>
<h3><a href="<?= $h(jf_slug($e)) ?>"><?= $h($e['title']) ?></a></h3>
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
