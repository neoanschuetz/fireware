<?php
// Eine öffentliche Übung auf eigener Seite (für Suchmaschinen): /jugendfeuerwehr/uebungen/<id>-<titel>.php führt per .htaccess
// bzw. router.php hierher (?id=…). Stimmt der Titel in der Adresse nicht mehr, geht es dauerhaft zur richtigen Adresse.
require __DIR__ . '/../../../jugendfeuerwehr.php';
$exercise = null;
try { $exercise = jf_exercises(false)[(int) ($_GET['id'] ?? 0)] ?? null; } catch (Throwable) {}
if (!$exercise) { $errorPage = true; require __DIR__ . '/../../404.php'; exit; }
$slug = jf_slug($exercise);
if (($_GET['slug'] ?? $slug) !== $slug) { header('Location: ' . $slug, true, 301); exit; }
$title = $exercise['title'] . ' – Übung für die Jugendfeuerwehr';
$summary = trim(preg_replace('~\s+~', ' ', $exercise['description']));
$description = mb_strimwidth($summary !== '' ? $summary : "Übung „{$exercise['title']}“ für die Jugendfeuerwehr zum Nachmachen: Unterlagen kostenlos zum Herunterladen.", 0, 155, '…');
$canonical = rtrim((string) ((require __DIR__ . '/../../../config.php')['url'] ?? ''), '/');
$canonical = ($canonical ?: (((($_SERVER['HTTPS'] ?? 'off') !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'))) . '/jugendfeuerwehr/uebungen/' . $slug;
$jsonld = [[
    '@context' => 'https://schema.org', '@type' => 'LearningResource', 'name' => $exercise['title'], 'description' => $summary ?: $description,
    'learningResourceType' => 'Übung', 'educationalLevel' => 'Jugendfeuerwehr', 'audience' => ['@type' => 'Audience', 'audienceType' => 'Jugendwarte und Jugendfeuerwehren'],
    'inLanguage' => 'de', 'isAccessibleForFree' => true, 'url' => $canonical, 'dateModified' => date('c', strtotime($exercise['updated_at'])),
    'about' => array_values(array_filter(['Jugendfeuerwehr', 'Feuerwehrübung', $exercise['category']])),
    'publisher' => ['@type' => 'Organization', 'name' => 'Freiwillige Feuerwehr Mariakirchen'],
]];
require __DIR__ . '/../../../header.php';
?>
<?php if ($exercise['category'] !== ''): ?><p class="lead"><?= $h($exercise['category']) ?></p><?php endif ?>
<?php if ($exercise['description'] !== ''): ?><p><?= nl2br($h($exercise['description'])) ?></p><?php endif ?>
<?php if ($exercise['files']): ?>
<h2>Unterlagen zum Herunterladen</h2>
<ul class="files">
<?php foreach ($exercise['files'] as $f): ?>
  <li><a href="datei.php?id=<?= $f['id'] ?>"><?= $h(pathinfo($f['name'], PATHINFO_FILENAME)) ?></a><small><?= $h(strtoupper(pathinfo($f['name'], PATHINFO_EXTENSION))) ?>, <?= jf_size((int) $f['size']) ?></small></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<p>Diese Übung stellt die Freiwillige Feuerwehr Mariakirchen anderen Jugendfeuerwehren kostenlos zur Verfügung. Gern weitergeben und anpassen.</p>
<p><a class="more" href="./">Alle Übungen für die Jugendfeuerwehr</a></p>
<?php require __DIR__ . '/../../../footer.php'; ?>
