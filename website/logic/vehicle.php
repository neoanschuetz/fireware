<?php
// Eine Fahrzeugseite. pages/fahrzeuge/fahrzeug.php setzt vorher $id, den slug aus vehicles.php
// (/fahrzeuge/<slug>.php führt per .htaccess bzw. router.php dorthin).
$vehicle = (require __DIR__ . '/vehicles.php')[$id] ?? null;
if (!$vehicle || !$vehicle['public']) {
    http_response_code(404);
    $title = 'Nicht gefunden';
    require __DIR__ . '/header.php';
    echo '<p>Dieses Fahrzeug gibt es hier nicht. <a class="more" href="./">Alle Fahrzeuge</a></p>';
    require __DIR__ . '/footer.php';
    return;
}
$title = $vehicle['short'];
$description = trim("{$vehicle['short']} der Freiwilligen Feuerwehr Mariakirchen: {$vehicle['kind']}. {$vehicle['text']}");
if ($vehicle['images']) { require_once __DIR__ . '/galerie.php'; $ogImage = gl_url(array_key_first($vehicle['images']), ''); }
$outline = $vehicle['retired'];
require __DIR__ . '/header.php';
$n = 0;
?>
<div class="vehicle">
  <div class="facts">
    <p class="lead"><?= $h($vehicle['kind']) ?></p>
    <dl class="data">
<?php if ($vehicle['callsign']): ?>
      <dt>Kennung</dt><dd><?= $h($vehicle['callsign']) ?></dd>
<?php endif ?>
      <dt>Fahrzeug</dt><dd><?= $h($vehicle['name']) ?></dd>
    </dl>
    <p><?= $h($vehicle['text']) ?></p>
    <p><a class="more" href="./">Alle Fahrzeuge</a></p>
  </div>
<?php if ($vehicle['images']): ?>
  <div class="shots">
<?php foreach ($vehicle['images'] as $name => $alt): ?>
    <a href="<?= $h(gl_url($name, $base)) ?>"><?= photo($base, $name, $alt, $n ? '(max-width:820px) 100vw, 31vw' : '(max-width:820px) 100vw, 62vw', $n++ > 0) ?></a>
<?php endforeach ?>
    <p class="credit"><?= $n > 1 ? 'Fotos' : 'Foto' ?>: <?= $h(implode(', ', $vehicle['credit'])) ?></p>
  </div>
<?php endif ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
