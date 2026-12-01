<?php
// Service Worker der App. Er hält nichts zwischen (Daten sollen immer aktuell sein), zeigt aber ohne Netz
// eine verständliche Meldung statt der Fehlerseite des Browsers. Android verlangt ihn fürs Installieren.
header('Content-Type: text/javascript');
header('Cache-Control: no-cache');
?>
const OFFLINE = `<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Kein Netz</title><body style="margin:0;padding:2rem;font:1.1rem/1.5 system-ui,sans-serif;background:#191e28;color:#fff">
<h1 style="font-size:1.6rem">Kein Netz</h1><p>FIREWARE braucht eine Verbindung zum Server. Bitte später noch einmal versuchen.</p>
<p><button onclick="location.reload()" style="font:inherit;padding:.6em 1.2em;background:#a72920;color:#fff;border:0">Neu laden</button></p>`;
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', e => {
  if (e.request.mode !== 'navigate') return;
  e.respondWith(fetch(e.request).catch(() => new Response(OFFLINE, {headers: {'Content-Type': 'text/html; charset=utf-8'}})));
});
