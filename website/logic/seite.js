// Jede Seite (logic/header.php, im <head>, nicht verzögert): Tag/Nacht, Menüs der Kopfzeile, Reiter.
// Liegt als Datei statt inline, damit die Content-Security-Policy keine Inline-Skripte erlauben muss.
// Tag oder Nacht: die eigene Wahl aus dem Umschalter gilt, sonst die Hell/Dunkel-Einstellung des Geräts
const light = matchMedia('(prefers-color-scheme: light)');
let choice;
try { choice = localStorage.theme; } catch {} // Speicher kann im Browser gesperrt sein
function applyTheme() {
  document.documentElement.classList.toggle('day', (choice || (light.matches ? 'day' : 'night')) === 'day');
}
applyTheme(); // sofort, damit die Seite nicht erst dunkel aufblitzt
// Nach dem Abmelden (pages/admin/abmelden.php → login.php?abgemeldet): Offline-Karte und gemerkten Einsatzort der Karte löschen
// (logic/karte.js), damit auf einem geteilten Gerät niemand die Kartendaten des Vorgängers ohne Netz öffnen kann
if (new URLSearchParams(location.search).has('abgemeldet')) {
  try { ['fw-einsatz', 'fw-einsatz-filter'].forEach(k => localStorage.removeItem(k)); } catch {}
  if ('caches' in window) caches.delete('fw-karte').catch(() => {});
}
light.addEventListener('change', applyTheme);
addEventListener('click', e => {
  if (!e.target.closest('.theme')) return;
  choice = document.documentElement.classList.contains('day') ? 'night' : 'day';
  try { localStorage.theme = choice; } catch {}
  applyTheme();
});
// Menüs der Kopfzeile: Klick öffnet und schließt, es ist immer nur eines offen.
// Klick daneben, Escape oder Weitertabben schließt; mit der Maus öffnen sie sich schon beim Überfahren (style.css)
const closeMenus = except => document.querySelectorAll('.menu>[aria-expanded=true]').forEach(b => b === except || b.setAttribute('aria-expanded', 'false'));
addEventListener('click', e => {
  const button = e.target.closest('.menu>button');
  closeMenus(button);
  if (button) button.setAttribute('aria-expanded', button.getAttribute('aria-expanded') !== 'true');
});
addEventListener('mouseover', e => { const menu = e.target.closest('.menu'); if (menu) closeMenus(menu.firstElementChild); });
addEventListener('focusout', e => { const menu = e.target.closest('.menu'); if (menu && e.relatedTarget && !menu.contains(e.relatedTarget)) closeMenus(); });
// Auf dem Handy klappt der Burger-Knopf das ganze Menü auf; ein Tipp daneben schließt es
addEventListener('click', e => {
  const burger = document.querySelector('.burger');
  if (e.target.closest('.burger')) {
    const open = burger.getAttribute('aria-expanded') !== 'true';
    burger.setAttribute('aria-expanded', open);
    // Die Bereiche klappen auf dem Handy einzeln auf (style.css); offen ist der, in dem die aktuelle Seite liegt
    if (open) document.querySelectorAll('.menu:not(.account)>button[aria-current]').forEach(b => b.setAttribute('aria-expanded', 'true'));
  }
  else if (!e.target.closest('.items')) burger.setAttribute('aria-expanded', 'false');
});
// Reiter, die nicht in die Zeile passen: der gewählte steht sichtbar da, ein weicher Rand zeigt, dass es daneben weitergeht
addEventListener('DOMContentLoaded', () => document.querySelectorAll('.tabs').forEach(t => {
  const update = () => { t.classList.toggle('more-l', t.scrollLeft > 2); t.classList.toggle('more-r', t.scrollLeft + t.clientWidth < t.scrollWidth - 2); };
  const cur = t.querySelector('[aria-current]');
  if (cur && t.scrollWidth > t.clientWidth) { const c = cur.getBoundingClientRect(), r = t.getBoundingClientRect(); t.scrollLeft += c.left - r.left - (r.width - c.width) / 2; }
  update();
  t.addEventListener('scroll', update, { passive: true });
  addEventListener('resize', update);
}));
addEventListener('keydown', e => {
  const open = e.key === 'Escape' && document.querySelector('.top [aria-expanded=true]');
  if (open) { closeMenus(); open.setAttribute('aria-expanded', 'false'); open.focus(); }
});
// Zurück-Knopf in der Kopfzeile (logic/header.php, nur in FIREWARE außer dem Start): nur in der installierten App, die keine
// Browserleiste mit Zurück hat; ohne Verlauf zur Startseite
addEventListener('DOMContentLoaded', () => {
  const back = document.querySelector('.app-back');
  if (back && (matchMedia('(display-mode: standalone)').matches || matchMedia('(display-mode: fullscreen)').matches || navigator.standalone)) {
    back.hidden = false;
    document.body.classList.add('app');
    back.addEventListener('click', () => {
      if (history.length > 1 && document.referrer.startsWith(location.origin)) history.back();
      else location.href = back.dataset.start;
    });
  }
});
// FIREWARE als App: Service Worker anmelden (logic/admin.php setzt <meta name="fw-sw">)
const swMeta = document.querySelector('meta[name="fw-sw"]');
if (swMeta && 'serviceWorker' in navigator) navigator.serviceWorker.register(swMeta.content).catch(() => {});
