// Start von FIREWARE (pages/admin/index.php): App installieren
// Android/Chrome: eigener Installationsdialog. iPhone: kann das nur über das Teilen-Menü, daher die Anleitung.
{
  const button = document.getElementById('install'), standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  let prompt = null;
  addEventListener('beforeinstallprompt', e => { e.preventDefault(); prompt = e; if (!standalone) button.hidden = false; });
  if (ios && !standalone) button.hidden = false;
  button.addEventListener('click', async () => {
    if (prompt) { prompt.prompt(); await prompt.userChoice; prompt = null; button.hidden = true; }
    else document.getElementById('install-ios').hidden = false;
  });
}
