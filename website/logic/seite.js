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
// Nach dem Abmelden (pages/admin/abmelden.php → login.php?abgemeldet): Offline-Karte (logic/karte.js, logic/ohnenetz.js) mit Fotos und
// Dokumenten und den gemerkten Einsatzort löschen, damit auf einem geteilten Gerät niemand die Kartendaten des Vorgängers ohne Netz öffnen kann
if (new URLSearchParams(location.search).has('abgemeldet')) {
  try { ['fw-einsatz', 'fw-einsatz-filter', 'fw-offline'].forEach(k => localStorage.removeItem(k)); } catch {}
  if ('caches' in window) ['fw-karte', 'fw-offline'].forEach(n => caches.delete(n).catch(() => {}));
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

// Gerätekonto (logic/admin.php setzt <meta name="fw-lock">): nach so vielen Sekunden ohne Bedienung zurück zur PIN (admin/geraet.php).
// Bedienen ohne Seitenwechsel (Karte, Formulare) meldet an ping.php (höchstens jede Minute, bei kurzem Leerlauf jedes Drittel davon), damit der Server die Sitzung nicht vorher beendet.
// Ohne Netz (z. B. Einsatzkarte aus dem Cache) legt sich stattdessen ein Ziffernblock über die Seite. Die PIN prüft dann das Gerät selbst gegen
// den Prüfwert aus der Anmeldung (data-pin: Runden.Salz.PBKDF2-SHA256, auth_pin_login); nach PIN_TRIES falschen PINs ohne Netz geht das erst wieder
// mit Netz (Zähler im Browser). Hängt die Verbindung (Funkloch), gilt nach 8 Sekunden „ohne Netz“. Der Zeitpunkt der Sperre bleibt im Browser:
// eine danach ohne Netz geöffnete, gespeicherte Seite (älter als die Sperre) ist gleich verdeckt.
{
  const lock = document.querySelector('meta[name="fw-lock"]');
  if (lock) {
    const idle = +lock.content * 1000, KEY = 'fw-locked', every = Math.min(60000, idle / 3);
    const lockedAt = () => { try { return +localStorage.getItem(KEY) || 0; } catch { return 0; } };
    const PIN_TRIES = 5, TRIES = 'fw-pin-tries';
    const tries = () => { try { return +localStorage.getItem(TRIES) || 0; } catch { return 0; } };
    const setTries = v => { try { v ? localStorage.setItem(TRIES, String(v)) : localStorage.removeItem(TRIES); } catch {} };
    const setLocked = v => { try { v ? localStorage.setItem(KEY, String(Math.floor(Date.now() / 1000))) : localStorage.removeItem(KEY); } catch {} };
    let timer, pinged = Date.now(), cover = null, last = Date.now();
    const overlay = () => {
      if (cover) return;
      if (!document.body) { document.addEventListener('DOMContentLoaded', overlay, {once: true}); return; } // seite.js läuft im <head>
      cover = document.createElement('div');
      cover.className = 'fw-lock';
      cover.setAttribute('role', 'dialog');
      cover.setAttribute('aria-modal', 'true');
      cover.innerHTML = '<div class="fw-lock-box"><h2>Gesperrt</h2><p data-msg>PIN eingeben</p><div class="pin-dots" aria-hidden="true">' + '<i></i>'.repeat(6) + '</div>'
        + '<div class="pin-pad">' + [1, 2, 3, 4, 5, 6, 7, 8, 9].map(n => `<button type="button" data-digit="${n}">${n}</button>`).join('')
        + '<button type="button" data-clear aria-label="Alles löschen">C</button><button type="button" data-digit="0">0</button><button type="button" data-back aria-label="Letzte Ziffer löschen">⌫</button></div></div>';
      document.body.append(cover);
      let pin = '';
      const msg = cover.querySelector('[data-msg]'), dots = [...cover.querySelectorAll('.pin-dots i')];
      const show = () => dots.forEach((d, i) => d.classList.toggle('on', i < pin.length));
      // Ohne Netz: PIN gegen den Prüfwert. true/false, null = nicht prüfbar (kein Prüfwert, Browser ohne WebCrypto)
      const offlineMatch = async () => {
        const [rounds, salt, hash] = (lock.dataset.pin || '').split('.');
        if (!hash || !window.crypto?.subtle) return null;
        const bytes = b => Uint8Array.from(atob(b), c => c.charCodeAt(0));
        const key = await crypto.subtle.importKey('raw', new TextEncoder().encode(pin), 'PBKDF2', false, ['deriveBits']);
        const got = new Uint8Array(await crypto.subtle.deriveBits({name: 'PBKDF2', hash: 'SHA-256', salt: bytes(salt), iterations: +rounds}, key, 256)), want = bytes(hash);
        return got.length === want.length && got.every((b, i) => b === want[i]);
      };
      const unlockOffline = async () => {
        if (tries() >= PIN_TRIES) return 'Zu viele falsche PINs ohne Netz: entsperren geht erst wieder mit Netz.';
        const ok = await offlineMatch().catch(() => null);
        if (ok === null) return 'Kein Netz: die PIN wird geprüft, sobald wieder Netz da ist.';
        if (!ok) {
          setTries(tries() + 1);
          return tries() >= PIN_TRIES ? 'Die PIN stimmt nicht. Zu viele falsche PINs ohne Netz: entsperren geht erst wieder mit Netz.'
            : `Die PIN stimmt nicht (ohne Netz geprüft, noch ${PIN_TRIES - tries() === 1 ? 'ein Versuch' : `${PIN_TRIES - tries()} Versuche`}).`;
        }
        setTries(0);
        setLocked(false);
        cover.remove();
        cover = null;
        arm();
        return true;
      };
      // PIN wie auf geraet.php prüfen: frisches Formular holen (Token), abschicken; landet man wieder auf geraet.php, war sie falsch.
      // Ohne Netz oder wenn der Server nicht antwortet: auf dem Gerät prüfen
      const check = async () => {
        msg.textContent = 'Wird geprüft …';
        let offline = !navigator.onLine;
        if (!offline) try {
          const signal = AbortSignal.timeout?.(8000);
          const page = await fetch(lock.dataset.lock + '?sperre', {credentials: 'same-origin', signal});
          const token = new DOMParser().parseFromString(await page.text(), 'text/html').querySelector('[data-pin] [name=token]')?.value;
          if (!token) throw new Error();
          const r = await fetch(lock.dataset.lock + '?sperre', {method: 'POST', credentials: 'same-origin', body: new URLSearchParams({token, pin}), signal});
          if (new URL(r.url).pathname.endsWith('/geraet.php')) {
            msg.textContent = new DOMParser().parseFromString(await r.text(), 'text/html').querySelector('.error')?.textContent || 'Die PIN stimmt nicht.';
          } else { setTries(0); setLocked(false); location.reload(); return; }
        } catch { offline = true; }
        if (offline) {
          const out = await unlockOffline();
          if (out === true) return;
          msg.textContent = out;
        }
        pin = '';
        show();
      };
      cover.addEventListener('click', e => {
        const b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.digit && pin.length < 6) { pin += b.dataset.digit; show(); if (pin.length === 6) check(); }
        else if (b.hasAttribute('data-back')) { pin = pin.slice(0, -1); show(); }
        else if (b.hasAttribute('data-clear')) { pin = ''; show(); }
      });
    };
    const lockNow = () => {
      setLocked(true);
      if (navigator.onLine) location.href = lock.dataset.lock; else overlay();
    };
    const arm = () => { last = Date.now(); clearTimeout(timer); timer = setTimeout(lockNow, idle + 1500); };
    // Nach Standby laufen Timer nicht weiter: beim Aufwachen nach der Uhr prüfen
    document.addEventListener('visibilitychange', () => { if (!document.hidden && !cover && Date.now() - last > idle) lockNow(); });
    const active = () => {
      if (cover) return;
      arm();
      if (Date.now() - pinged > every) {
        pinged = Date.now();
        fetch(lock.dataset.ping, {credentials: 'same-origin'}).then(r => { if (r.status === 401) lockNow(); }).catch(() => {});
      }
    };
    // Seite älter als die letzte Sperre (aus dem Cache): sofort verdeckt; frisch nach PIN-Anmeldung: Sperre vergessen
    if (lockedAt() && +lock.dataset.started < lockedAt()) overlay(); else { setLocked(false); arm(); }
    ['pointerdown', 'keydown', 'wheel', 'touchstart'].forEach(t => addEventListener(t, active, {passive: true}));
  }
}
