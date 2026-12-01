<?php
$title = 'Fahrzeuge';
require __DIR__ . '/../../header.php';
?>
<?php fleet($vehicles, $base, false); ?>
<h2>Historisches Fahrzeug</h2>
<?php fleet($vehicles, $base, true); ?>
<p class="credit">Fotos: <?= $h(implode(', ', array_unique(array_column(array_column($vehicles, 'credit'), 0)))) ?></p>
<?php require __DIR__ . '/../../footer.php'; ?>
