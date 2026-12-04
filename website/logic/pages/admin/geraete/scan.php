<?php
// QR-Code scannen: öffnet das Gerät oder den Standort (über c.php). Ohne Kamera lässt sich der Code abtippen.
// Die Kamera des Handys geht auch ohne diese Seite: der Code enthält die Adresse, die normale Kamera-App öffnet sie.
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
// ?mangel: zum Mangel melden – der Code führt dann gleich ins Formular (c.php)
$defect = isset($_GET['mangel']);
$title = $defect ? 'Mangel: Gerät scannen' : 'Scannen';
require __DIR__ . '/../../../admin.php';
?>
<?php if ($defect): ?><p>QR-Code am Gerät scannen. Danach beschreibst du, was nicht passt. <a href="maengel.php?allgemein">Ohne Gerät melden</a></p><?php endif ?>
<div class="scanner big" id="scanner"></div>
<p class="muted" id="note" aria-live="polite">Kamera wird gestartet …</p>
<form class="inline-form" action="c.php"><?php if ($defect): ?><input type="hidden" name="mangel" value="1"><?php endif ?>
  <input name="c" required maxlength="60" placeholder="Code abtippen, z. B. K7Q2M9XW" aria-label="Code" autocapitalize="characters" autocomplete="off">
  <button type="submit" class="ghost">Öffnen</button>
</form>
<script src="../../logic/scanner.js"></script>
<script>
{
  const note = document.getElementById('note');
  startScanner(document.getElementById('scanner'), text => {
    const m = text.match(/[?&]c=([A-Za-z0-9]+)/) || text.match(/^([A-Za-z0-9]{6,12})$/);
    if (!m) { note.textContent = 'Das ist kein Code der Inventur: ' + text.slice(0, 80); return; }
    note.textContent = 'Erkannt: ' + m[1].toUpperCase();
    location.href = 'c.php?c=' + encodeURIComponent(m[1].toUpperCase())<?= $defect ? " + '&mangel=1'" : '' ?>;
  }, '../../logic/vendor/jsqr/jsQR.js')
    .then(() => { note.textContent = 'Code ins Bild halten.'; })
    .catch(e => {
      note.textContent = !window.isSecureContext ? 'Die Kamera geht nur über HTTPS. Den Code bitte abtippen.'
        : e.name === 'NotAllowedError' ? 'Kein Zugriff auf die Kamera. Bitte in den Einstellungen des Browsers erlauben oder den Code abtippen.'
        : 'Die Kamera ließ sich nicht öffnen. Den Code bitte abtippen.';
      document.getElementById('scanner').hidden = true;
    });
}
</script>
<?php require __DIR__ . '/../../../footer.php'; ?>
