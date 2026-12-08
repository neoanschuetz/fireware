<?php
// Service Worker der App. Er hält selbst nichts zwischen (Daten sollen immer aktuell sein), zeigt aber ohne Netz
// eine verständliche Meldung statt der Fehlerseite des Browsers. Android verlangt ihn fürs Installieren.
// Ausnahme Karte: die Einsatzansicht (logic/karte.js) legt Kacheln rund um den Einsatzort, ihre Seite und deren Dateien im Cache
// „fw-karte“ ab. Kacheln kommen dann zuerst aus dem Cache; Seiten und Dateien wie immer vom Server, ohne Netz aus dem Cache.
header('Content-Type: text/javascript');
header('Cache-Control: no-cache');
?>
const OFFLINE = `<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Kein Netz</title><body style="margin:0;padding:2rem;font:1.1rem/1.5 system-ui,sans-serif;background:#191e28;color:#fff">
<h1 style="font-size:1.6rem">Kein Netz</h1><p>FIREWARE braucht eine Verbindung zum Server. Bitte später noch einmal versuchen.</p>
<p><a href="" style="display:inline-block;padding:.6em 1.2em;background:#a72920;color:#fff;text-decoration:none">Neu laden</a></p>`;
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
const fromCache = req => caches.open('fw-karte').then(c => c.match(req));
self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET') return;
  if (req.url.startsWith('https://tile.openstreetmap.org/')) {
    e.respondWith(fromCache(req).then(hit => hit || fetch(req)));
    return;
  }
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => fromCache(req).then(hit => hit || new Response(OFFLINE, {headers: {'Content-Type': 'text/html; charset=utf-8'}}))));
    return;
  }
  if (new URL(req.url).origin === location.origin) e.respondWith(fetch(req).catch(() => fromCache(req).then(hit => hit || Response.error())));
});
