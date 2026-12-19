<?php
// QR-Code scannen: öffnet das Gerät oder den Standort (über c.php). Ohne Kamera lässt sich der Code abtippen (eingeklappt, damit
// sich auf dem Handy nicht die Tastatur über das Kamerabild legt; geht die Kamera nicht, klappt scan.js es auf).
// Die Kamera des Handys geht auch ohne diese Seite: der Code enthält die Adresse, die normale Kamera-App öffnet sie.
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
// ?mangel: zum Mangel melden – der Code führt dann gleich ins Formular (c.php); ?pruefen: zur Prüfung (durchfuehren.php)
$defect = isset($_GET['mangel']);
$check = !$defect && isset($_GET['pruefen']) && gw_full(true);
$title = $defect ? 'Mangel: Gerät scannen' : ($check ? 'Prüfung: Gerät oder Standort scannen' : 'Scannen');
require __DIR__ . '/../../../admin.php';
?>
<?php if ($defect): ?><p>QR-Code am Gerät scannen. Danach beschreibst du, was nicht passt. <a href="maengel.php?allgemein">Ohne Gerät melden</a></p><?php endif ?>
<div class="scanner big" id="scanner"<?= $defect ? ' data-mangel' : ($check ? ' data-pruefen' : '') ?>></div>
<p class="muted" id="note" aria-live="polite">Kamera wird gestartet …</p>
<details class="unfold" id="manual">
<summary>Code abtippen</summary>
<form class="inline-form" action="c.php"><?php if ($defect): ?><input type="hidden" name="mangel" value="1"><?php elseif ($check): ?><input type="hidden" name="pruefen" value="1"><?php endif ?>
  <input name="c" required maxlength="60" placeholder="Code abtippen, z. B. K7Q2M9XW" aria-label="Code" autocapitalize="characters" autocomplete="off">
  <button type="submit" class="ghost">Öffnen</button>
</form>
</details>
<script src="../../logic/scanner.js"></script>
<script src="<?= $base ?>logic/scan.js?v=<?= @filemtime(__DIR__ . '/../../../scan.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/../../../footer.php'; ?>
