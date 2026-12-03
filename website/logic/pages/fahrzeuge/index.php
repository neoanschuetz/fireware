<?php
$title = 'Fahrzeuge';
require __DIR__ . '/../../header.php';
?>
<?php fleet($vehicles, $base, false); ?>
<?php $old = count(array_filter($vehicles, fn($v) => $v['retired'])) ?>
<?php if ($old): ?>
<h2><?= $old > 1 ? 'Historische Fahrzeuge' : 'Historisches Fahrzeug' ?></h2>
<?php fleet($vehicles, $base, true); ?>
<?php endif ?>
<p class="credit">Fotos: <?= $h(implode(', ', array_unique(array_filter(array_column(array_column($vehicles, 'credit'), 0))))) ?></p>
<?php require __DIR__ . '/../../footer.php'; ?>
