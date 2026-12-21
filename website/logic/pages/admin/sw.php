<?php
// Service Worker der App. Seiten und Dateien kommen immer vom Server (Daten sollen aktuell sein); ohne Netz zeigt er eine verständliche
// Meldung statt der Fehlerseite des Browsers. Android verlangt ihn fürs Installieren.
// Ausnahme Karte, zwei Caches:
//   „fw-offline“: die Einsatzkarte, vorab gespeichert mit „Für ohne Netz speichern“ (logic/ohnenetz.js): Einsatzansicht, ihre Dateien,
//                 Fotos und Dokumente der Objekte und Kacheln rund um die Objekte.
//   „fw-karte“:   was die Einsatzansicht beim Setzen des Einsatzorts mitnimmt (logic/karte.js): Kacheln rundherum und die Seite.
// Kacheln, Fotos und Dokumente der Karte (Adresse ändert sich mit dem Inhalt) kommen zuerst aus dem Cache. Seiten wie immer vom Server;
// liegt eine Kopie im Cache, wartet er höchstens 6 Sekunden (schwaches Netz an der Einsatzstelle) und nimmt sonst die Kopie.
// Ohne Netz und ohne Kopie: die Meldung „Kein Netz“, mit Link zur gespeicherten Einsatzkarte, wenn es sie gibt.
// Abrufe aus Skripten (ohnenetz.js beim Aktualisieren) gehen immer zum Server.
header('Content-Type: text/javascript');
header('Cache-Control: no-cache');
?>
const MAP = new URL('karte/index.php?einsatz=', self.registration.scope).href;
const offline = async () => {
  const map = await caches.open('fw-offline').then(c => c.match(MAP, {ignoreVary: true})).catch(() => null);
  return new Response(`<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Kein Netz</title><body style="margin:0;padding:2rem;font:1.1rem/1.5 system-ui,sans-serif;background:#191e28;color:#fff">
<h1 style="font-size:1.6rem">Kein Netz</h1><p>FIREWARE braucht für diese Seite eine Verbindung zum Server.${map ? ' Die Einsatzkarte ist auf diesem Gerät gespeichert und geht auch so.' : ' Bitte später noch einmal versuchen.'}</p>
${map ? `<p><a href="${MAP}" style="display:inline-block;padding:.6em 1.2em;background:#a72920;color:#fff;text-decoration:none">Einsatzkarte öffnen</a></p>` : ''}
<p><a href="" style="display:inline-block;padding:.6em 1.2em;${map ? 'border:1px solid #fff;color:#fff' : 'background:#a72920;color:#fff'};text-decoration:none">Neu laden</a></p>`, {headers: {'Content-Type': 'text/html; charset=utf-8'}});
};
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
const fromCache = req => caches.open('fw-offline').then(c => c.match(req, {ignoreVary: true})).then(hit => hit || caches.open('fw-karte').then(c => c.match(req, {ignoreVary: true})));
// Inhalt fest an der Adresse: Kachel, Foto (…&v=Zeitpunkt), Dokument (neue Datei = neue ID)
const fixed = url => url.startsWith('https://tile.openstreetmap.org/') || /\/karte\/(datei\.php\?id=\d+$|foto\.php\?id=\d+&v=\d+$)/.test(url);
const wait = (ms, value) => new Promise(r => setTimeout(() => r(value), ms));
self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const script = req.mode !== 'navigate' && req.destination === '';
  if (fixed(req.url) && !script) {
    e.respondWith(fromCache(req).catch(() => null).then(hit => hit || fetch(req)));
    return;
  }
  if (req.mode === 'navigate') {
    e.respondWith((async () => {
      const copy = await fromCache(req).catch(() => null);
      const net = fetch(req);
      if (!copy) return net.catch(offline);
      return Promise.race([net.catch(() => copy), wait(6000, copy)]);
    })());
    return;
  }
  if (new URL(req.url).origin === location.origin) e.respondWith(fetch(req).catch(() => fromCache(req).then(hit => hit || Response.error())));
});
