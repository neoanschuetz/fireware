// Code scannen (pages/admin/geraete/scan.php)
{
  const note = document.getElementById('note');
  const manual = document.getElementById('manual');
  manual.addEventListener('toggle', () => { if (manual.open && manual.dataset.auto === undefined) manual.querySelector('[name=c]').focus(); });
  startScanner(document.getElementById('scanner'), text => {
    const m = text.match(/[?&]c=([A-Za-z0-9]+)/) || text.match(/^([A-Za-z0-9]{6,12})$/);
    if (!m) { note.textContent = 'Das ist kein Code der Inventur: ' + text.slice(0, 80); return; }
    note.textContent = 'Erkannt: ' + m[1].toUpperCase();
    const mode = document.getElementById('scanner').dataset;
    location.href = 'c.php?c=' + encodeURIComponent(m[1].toUpperCase()) + ('mangel' in mode ? '&mangel=1' : 'pruefen' in mode ? '&pruefen=1' : '');
  }, '../../logic/vendor/jsqr/jsQR.js')
    .then(() => { note.textContent = 'Code ins Bild halten.'; })
    .catch(e => {
      note.textContent = !window.isSecureContext ? 'Die Kamera geht nur über HTTPS. Den Code bitte abtippen.'
        : e.name === 'NotAllowedError' ? 'Kein Zugriff auf die Kamera. Bitte in den Einstellungen des Browsers erlauben oder den Code abtippen.'
        : 'Die Kamera ließ sich nicht öffnen. Den Code bitte abtippen.';
      document.getElementById('scanner').hidden = true;
      manual.dataset.auto = '';
      manual.open = true;
    });
}
