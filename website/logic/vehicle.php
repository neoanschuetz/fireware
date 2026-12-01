<?php
// Eine Fahrzeugseite. Die Datei in pages/fahrzeuge/ setzt vorher nur $id, den Schlüssel aus vehicles.php.
$vehicle = (require __DIR__ . '/vehicles.php')[$id];
$title = $vehicle['short'];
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
<?php foreach ($vehicle['images'] as $slug => $alt): ?>
    <a href="<?= $base ?>assets/fahrzeuge/<?= $id ?>/<?= $slug ?>.jpg"><?= photo($base, $id, $slug, $alt, $n ? '(max-width:820px) 100vw, 31vw' : '(max-width:820px) 100vw, 62vw', $n++ > 0) ?></a>
<?php endforeach ?>
    <p class="credit"><?= $n > 1 ? 'Fotos' : 'Foto' ?>: <?= $h(implode(', ', $vehicle['credit'])) ?></p>
  </div>
<?php endif ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
