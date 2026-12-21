// Einsatzkarte für ohne Netz (pages/admin/karte/index.php?einsatz, nach logic/karte.js): „Für ohne Netz speichern“ lädt vorab ins Gerät
// (Cache „fw-offline“, ausgeliefert vom Service Worker sw.php):
//   – die Einsatzansicht selbst (index.php?einsatz=) mit allen Objekten, Filtern, Feldern und Hinweisen (stehen in der Seite) und ihren Dateien
//     (Skripte, Stile, Schriften),
//   – Fotos und Dokumente der Objekte (foto.php, datei.php),
//   – Kartenkacheln: genau rund um jedes Objekt (300 m, Zoom 15–18, bei Linien und Flächen entlang des Verlaufs) und eine grobe Übersicht über
//     das ganze Gebiet (Zoom 10–14). Mehr nicht: die Kachelserver von OpenStreetMap erlauben kein Herunterladen ganzer Gebiete. Darum auch
//     höchstens zwei Anfragen gleichzeitig, und beim Aktualisieren kommen Kacheln nur neu, wenn sie älter als 30 Tage sind.
// Was nicht mehr dazugehört (gelöschte Objekte, Dokumente), fliegt beim Aktualisieren raus. Stand und Umfang stehen im Browser (localStorage
// „fw-offline“). Abmelden löscht alles (logic/seite.js). Ohne Netz öffnet die App die gespeicherte Einsatzansicht über die Meldung „Kein Netz“.
{
  const el = document.querySelector('[data-map]'), panel = document.querySelector('[data-einsatz]');
  if (el && panel) {
    const d = JSON.parse(el.dataset.map);
    const CACHE = 'fw-offline', KEY = 'fw-offline', TILES = 'https://tile.openstreetmap.org/';
    const RADIUS = 300, DETAIL = [15, 18], OVERVIEW = [10, 14], MAX_AGE = 30 * 864e5, STALE = 14 * 864e5, KB_PER_TILE = 20;
    const page = new URL('index.php?einsatz=', location.href).href;
    const abs = u => new URL(u, page).href;
    const store = {
      get() { try { return JSON.parse(localStorage.getItem(KEY)); } catch { return null; } },
      set(v) { try { localStorage.setItem(KEY, JSON.stringify(v)); } catch {} },
      drop() { try { localStorage.removeItem(KEY); } catch {} },
    };
    const n = x => x.toLocaleString('de-DE');
    const pl = (x, one, many) => `${n(x)} ${x === 1 ? one : many}`;
    const when = t => new Date(t).toLocaleString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'});

    // ---------- Kacheln ----------
    const RAD = Math.PI / 180;
    const tileX = (lng, z) => Math.floor((lng + 180) / 360 * 2 ** z);
    const tileY = (lat, z) => Math.floor((1 - Math.log(Math.tan(lat * RAD) + 1 / Math.cos(lat * RAD)) / Math.PI) / 2 * 2 ** z);
    const box = (set, s, w, nn, e, [z0, z1]) => {
      for (let z = z0; z <= z1; z++) for (let x = tileX(w, z); x <= tileX(e, z); x++) for (let y = tileY(nn, z); y <= tileY(s, z); y++) set.add(`${TILES}${z}/${x}/${y}.png`);
    };
    const around = (set, [lat, lng], r, zoom) => {
      const dLat = r / 111320, dLng = r / (111320 * Math.cos(lat * RAD));
      box(set, lat - dLat, lng - dLng, lat + dLat, lng + dLng, zoom);
    };
    // Punkte eines Objekts; Linien und Flächen alle 150 m entlang des Verlaufs, damit lange Leitungen keine Lücken haben
    const points = o => {
      const g = o.geom, geo = d.kinds[o.kind]?.geometry;
      if (!g || (Array.isArray(g) && !g.length)) return [];
      if (geo === 'point') return [g];
      const out = [];
      for (const s of g) {
        const pts = geo === 'area' ? [...s, s[0]] : s;
        pts.forEach((p, i) => {
          out.push(p);
          if (!i) return;
          const a = pts[i - 1], m = Math.hypot((p[0] - a[0]) * 111320, (p[1] - a[1]) * 111320 * Math.cos(p[0] * RAD)), steps = Math.floor(m / 150);
          for (let k = 1; k <= steps; k++) out.push([a[0] + (p[0] - a[0]) * k / (steps + 1), a[1] + (p[1] - a[1]) * k / (steps + 1)]);
        });
      }
      return out;
    };
    const tiles = () => {
      const set = new Set(), all = d.objects.flatMap(points);
      if (!all.length) {
        if (d.home.set) around(set, [d.home.lat, d.home.lng], 1500, [12, 16]);
        return [...set];
      }
      for (const p of all) around(set, p, RADIUS, DETAIL);
      // Übersicht über alle Objekte mit 1,5 km Rand; bei sehr großem Gebiet ohne die feinste Stufe
      const lats = all.map(p => p[0]), lngs = all.map(p => p[1]), pad = 1500 / 111320, mid = (Math.min(...lats) + Math.max(...lats)) / 2;
      const b = [Math.min(...lats) - pad, Math.min(...lngs) - pad / Math.cos(mid * RAD), Math.max(...lats) + pad, Math.max(...lngs) + pad / Math.cos(mid * RAD)];
      for (let top = OVERVIEW[1]; top >= OVERVIEW[0]; top--) {
        const over = new Set();
        box(over, ...b, [OVERVIEW[0], top]);
        if (over.size <= 600 || top === OVERVIEW[0]) { over.forEach(t => set.add(t)); break; }
      }
      return [...set];
    };

    // ---------- Was gehört dazu ----------
    const assets = () => [...new Set([
      ...[...document.querySelectorAll('script[src], link[rel=stylesheet][href], link[rel=icon][href], link[rel=manifest][href]')].map(e => e.src || e.href),
      ...performance.getEntriesByType('resource').map(r => r.name).filter(u => /\.(js|css|woff2?|ttf|otf|svg|png|ico)(\?|$)/.test(new URL(u).pathname + '?')),
    ])].filter(u => u.startsWith(location.origin) && !/\/(sw|ping|manifest)\.php/.test(u));
    const media = () => [...new Set(d.objects.flatMap(o => [o.photo, ...(o.files ?? []).map(f => f.url)]).filter(Boolean).map(abs))];

    // ---------- Oberfläche ----------
    const box$ = document.createElement('section');
    box$.className = 'map-offline';
    box$.id = 'ohne-netz';
    box$.innerHTML = '<h2>Ohne Netz</h2><p class="map-note" data-state></p><progress hidden max="1" value="0"></progress>'
      + '<p class="actions"><button type="button" class="cta" data-load></button><button type="button" class="ghost" data-drop hidden>Vom Gerät löschen</button></p>'
      + '<p class="muted map-note" data-plan></p>';
    panel.append(box$); // im Einsatz zählt zuerst der Einsatzort; ohne Netz steht oben nur ein Hinweis
    const hint = Object.assign(document.createElement('p'), {className: 'map-note map-offline-hint'});
    panel.prepend(hint);
    const $ = s => box$.querySelector(s);
    const docCount = d.objects.reduce((a, o) => a + (o.files?.length ?? 0), 0), photoCount = d.objects.filter(o => o.photo).length;
    const show = () => {
      const st = store.get();
      const old = st && Date.now() - st.at > STALE;
      hint.hidden = navigator.onLine;
      hint.innerHTML = st ? `<strong>Kein Netz:</strong> Karte, Fotos und Dokumente vom ${when(st.at)} aus dem Speicher.` : '<strong>Kein Netz.</strong>';
      $('[data-state]').innerHTML = !('caches' in window) ? 'Dieser Browser kann nichts für ohne Netz speichern.'
        : st ? `Gespeichert am ${when(st.at)}: ${pl(st.objects, 'Objekt', 'Objekte')}, ${pl(st.docs, 'Dokument', 'Dokumente')}, ${pl(st.photos, 'Foto', 'Fotos')}, ${pl(st.tiles, 'Kartenkachel', 'Kartenkacheln')}`
          + `${st.failed ? ` (${n(st.failed)} fehlen)` : ''}.${old ? ' <strong>Älter als 14 Tage: bitte aktualisieren.</strong>' : ''}`
        : 'Noch nicht gespeichert. Vor dem Einsatz mit Netz speichern; dann geht die Einsatzansicht mit Fotos und Dokumenten auch im Funkloch.';
      $('[data-load]').textContent = st ? 'Aktualisieren' : 'Für ohne Netz speichern';
      $('[data-load]').hidden = !('caches' in window);
      $('[data-drop]').hidden = !st;
      const t = tiles().length;
      $('[data-plan]').textContent = `Umfang: ${pl(d.objects.length, 'Objekt', 'Objekte')}, ${pl(docCount, 'Dokument', 'Dokumente')}, ${pl(photoCount, 'Foto', 'Fotos')}, ${pl(t, 'Kartenkachel', 'Kartenkacheln')} (genau ${RADIUS} m um jedes Objekt, sonst grob), zusammen ca. ${n(Math.ceil(t * KB_PER_TILE / 1024 + 5))} MB plus Dokumente.`;
    };
    if (location.hash === '#ohne-netz') box$.scrollIntoView({block: 'start'});
    addEventListener('online', show);
    addEventListener('offline', show);
    show();

    // Mehrere Abrufe nebeneinander, höchstens `width` gleichzeitig
    const pool = async (list, width, job, tick) => {
      let i = 0;
      await Promise.all(Array.from({length: Math.min(width, list.length)}, async () => { while (i < list.length) { await job(list[i++]); tick(); } }));
    };

    $('[data-load]').addEventListener('click', async () => {
      if (!navigator.onLine) { $('[data-state]').textContent = 'Kein Netz: Speichern geht nur mit Verbindung.'; return; }
      const btn = $('[data-load]'), bar = $('progress'), state = $('[data-state]');
      btn.disabled = $('[data-drop]').disabled = true;
      navigator.storage?.persist?.().catch(() => {}); // sonst darf der Browser den Speicher bei Platzmangel leeren
      try {
        const c = await caches.open(CACHE);
        const own = [page, ...assets()], files = media(), tileList = tiles(), keep = new Set([...own, ...files, ...tileList]);
        let done = 0, failed = 0;
        const total = own.length + files.length + tileList.length;
        bar.hidden = false;
        bar.max = total;
        const tick = () => { bar.value = ++done; state.textContent = `Wird gespeichert … ${n(done)} von ${n(total)}`; };
        const get = async (u, opt) => { const r = await fetch(u, opt); if (!r.ok || r.redirected) throw new Error(); return r; };
        // Seite zuerst: ohne sie nützt der Rest nichts (abgelaufene Sitzung leitet zur Anmeldung um)
        try { await c.put(page, await get(page, {credentials: 'same-origin', cache: 'no-cache'})); }
        catch { throw Object.assign(new Error(), {say: 'Die Einsatzansicht ließ sich nicht laden. Ist die Anmeldung abgelaufen? Seite neu laden und noch einmal versuchen.'}); }
        tick();
        await pool(own.slice(1), 4, async u => { try { await c.put(u, await get(u, {credentials: 'same-origin', cache: 'no-cache'})); } catch { failed++; } }, tick);
        // Fotos und Dokumente ändern sich unter derselben Adresse nicht (neue Datei = neue Adresse): nur Fehlendes holen
        await pool(files, 3, async u => { if (await c.match(u, {ignoreVary: true})) return; try { await c.put(u, await get(u, {credentials: 'same-origin'})); } catch { failed++; } }, tick);
        await pool(tileList, 2, async u => {
          const hit = await c.match(u, {ignoreVary: true});
          if (hit && Date.now() - +(hit.headers.get('X-Fw-Saved') || 0) < MAX_AGE) return;
          try {
            const r = await get(u, {mode: 'cors'});
            await c.put(u, new Response(await r.blob(), {headers: {'Content-Type': r.headers.get('Content-Type') || 'image/png', 'X-Fw-Saved': String(Date.now())}}));
          } catch { if (!hit) failed++; }
        }, tick);
        for (const req of await c.keys()) if (!keep.has(req.url)) await c.delete(req);
        store.set({at: Date.now(), objects: d.objects.length, docs: docCount, photos: photoCount, tiles: tileList.length, failed});
        show();
        const est = await navigator.storage?.estimate?.().catch(() => null);
        if (failed) state.textContent += ' Einige Teile fehlen (Netz zu schwach?): bitte später noch einmal „Aktualisieren“.';
        if (est?.usage) state.textContent += ` Belegt im Gerät: ca. ${n(Math.max(1, Math.round(est.usage / 1048576)))} MB.`;
      } catch (err) {
        state.textContent = err.say || 'Das Speichern ist abgebrochen (Speicher im Gerät voll?). Bitte noch einmal versuchen.';
      }
      bar.hidden = true;
      btn.disabled = $('[data-drop]').disabled = false;
    });

    $('[data-drop]').addEventListener('click', async () => {
      if (!confirm('Die gespeicherte Einsatzkarte mit Fotos und Dokumenten von diesem Gerät löschen?')) return;
      await caches.delete(CACHE).catch(() => {});
      store.drop();
      show();
    });
  }
}
