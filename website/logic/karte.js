// Karte (pages/admin/karte/index.php, Leaflet aus logic/vendor/leaflet/, Kacheln von OpenStreetMap). Daten in data-map: layers, kinds
// {id: {name, layer, geometry, short, color, dashed, def}}, objects {id, kind, label, geom, lat, lng, vals, show (Werte als Text), href,
// photo (Adresse oder null), files [{title, url, type, size}] (Dokumente, z. B. Feuerwehrplan)},
// visible (IDs der gewählten Gruppe), filters {name, kinds, cond, radius, max, fields, auto}, selected, draw, write, einsatz, incident, add, back, token,
// home {lat, lng, zoom, set} (Startpunkt, Admin › Einstellungen).
// Objekt antippen wählt es; einen gewählten Punkt verschiebt man mit Schreibrecht durch Ziehen (objekt.php action=move). In die Karte tippen
// bietet „Neues Objekt hier“ an (Fenster über dialog.js). Der Ausschnitt bleibt für die Sitzung gemerkt.
// Zeichnen (Linie/Fläche): Tippen setzt Punkte in den aktuellen Strang bzw. Umriss, „Neuer …“ beginnt den nächsten; ein Tipp auf einen Punkt,
// ein Objekt oder eine Linie setzt genau dort an. Angedockte Punkte sind dasselbe Objekt und wandern beim Ziehen gemeinsam. Langer Druck
// oder Rechtsklick löscht einen Punkt. „Speichern“ schickt die Koordinaten an objekt.php (action=geom).
// Einsatzansicht: Einsatzort aus Einsatz, Antippen, Standort oder Adresssuche (Nominatim). Gespeichert im Browser (localStorage), dazu die
// Karte rundherum im Cache (Service Worker sw.php liefert sie ohne Netz). Die gewählten Filter laufen ab dem Einsatzort, nach denselben
// Regeln wie km_match() in logic/karte.php, und zeigen die nächsten Treffer mit Luftlinie. Die ganze Karte mit Fotos und Dokumenten
// lädt man dort vorab für ohne Netz ins Gerät: logic/ohnenetz.js.
{
  const el = document.querySelector('[data-map]');
  if (el && window.L) {
    const d = JSON.parse(el.dataset.map);
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
    const fix = n => +(+n).toFixed(6);
    const byId = new Map(d.objects.map(o => [o.id, o]));
    const layerName = new Map(d.layers.map(l => [l.id, l.name]));
    const kindOf = o => d.kinds[o.kind];
    const map = L.map(el);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(map);
    map.attributionControl.setPrefix(false);

    const say = text => {
      let box = el.querySelector('.map-say');
      if (!box) { box = Object.assign(document.createElement('p'), {className: 'map-say'}); box.setAttribute('role', 'status'); el.append(box); }
      box.textContent = text;
      clearTimeout(say.t);
      say.t = setTimeout(() => box.remove(), 5000);
    };
    const post = async (url, data) => {
      const body = new FormData();
      for (const [k, v] of Object.entries({token: d.token, ...data})) body.append(k, v);
      const r = await fetch(url, {method: 'POST', body});
      // Abgelaufene Sitzung: der Server leitet zur Anmeldung um, das ist kein Erfolg
      if (r.redirected) throw new Error('Sitzung abgelaufen: bitte in einem neuen Tab anmelden und dann noch einmal speichern.');
      const out = await r.json().catch(() => ({}));
      if (!r.ok || out.ok !== true) throw new Error(out.error || 'Das ging nicht.');
      return out;
    };
    const chip = k => `<i class="map-chip ${k.geometry}" style="--c:${esc(k.color)}">${k.geometry === 'point' ? esc(k.short) : ''}</i>`;
    const navLink = (lat, lng) => `https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`;

    // ---------- Entfernungen (m): Punkt, nächster Punkt einer Linie, 0 innerhalb einer Fläche ----------
    const RAD = Math.PI / 180;
    const hav = (a, b) => {
      const h = Math.sin((b[0] - a[0]) * RAD / 2) ** 2 + Math.cos(a[0] * RAD) * Math.cos(b[0] * RAD) * Math.sin((b[1] - a[1]) * RAD / 2) ** 2;
      return 2 * 6371000 * Math.asin(Math.min(1, Math.sqrt(h)));
    };
    const segDist = (p, a, b) => {
      const k = Math.cos(p[0] * RAD), ax = (a[1] - p[1]) * k, ay = a[0] - p[0], bx = (b[1] - p[1]) * k, by = b[0] - p[0], dx = bx - ax, dy = by - ay;
      const t = Math.max(0, Math.min(1, -(ax * dx + ay * dy) / ((dx * dx + dy * dy) || 1)));
      return Math.hypot(ax + t * dx, ay + t * dy) * 111320;
    };
    const inside = (p, ring) => {
      let hit = false;
      for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
        const [yi, xi] = ring[i], [yj, xj] = ring[j];
        if ((yi > p[0]) !== (yj > p[0]) && p[1] < (xj - xi) * (p[0] - yi) / (yj - yi) + xi) hit = !hit;
      }
      return hit;
    };
    const dist = (o, p) => {
      const g = o.geom, geo = kindOf(o).geometry;
      if (!g || (Array.isArray(g) && !g.length)) return Infinity;
      if (geo === 'point') return hav(p, g);
      if (geo === 'area' && g.some(r => inside(p, r))) return 0;
      let best = Infinity;
      for (const s of g) {
        const pts = geo === 'area' ? [...s, s[0]] : s;
        for (let i = 1; i < pts.length; i++) best = Math.min(best, segDist(p, pts[i - 1], pts[i]));
      }
      return best;
    };

    // ---------- Bedingungen der Filter (wie km_match) ----------
    const iso = t => `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}-${String(t.getDate()).padStart(2, '0')}`;
    const age = v => {
      const m = /^(\d+)\s*(tag|tage|tagen|woche|wochen|monat|monate|monaten|jahr|jahre|jahren)$/i.exec(String(v).trim());
      if (!m) return null;
      const t = new Date(), n = +m[1], u = m[2][0].toLowerCase();
      if (u === 't') t.setDate(t.getDate() - n); else if (u === 'w') t.setDate(t.getDate() - 7 * n); else if (u === 'm') t.setMonth(t.getMonth() - n); else t.setFullYear(t.getFullYear() - n);
      return iso(t);
    };
    // Zahl und Datum so streng wie km_num()/km_date(): keine 0x…, keine Exponenten, nur echte Kalendertage
    const num = v => { const s = String(v).trim().replace(/ /g, ''); return /^-?\d+(?:[.,]\d+)?$/.test(s) ? +s.replace(',', '.') : null; };
    const day = v => {
      v = String(v).trim();
      let m = /^(\d{1,2})\.(\d{1,2})\.(\d{4})$/.exec(v), y, mo, dd;
      if (m) [y, mo, dd] = [+m[3], +m[2], +m[1]];
      else if ((m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v))) [y, mo, dd] = [+m[1], +m[2], +m[3]];
      else return null;
      const t = new Date(y, mo - 1, dd);
      return t.getFullYear() === y && t.getMonth() === mo - 1 && t.getDate() === dd ? iso(t) : null;
    };
    const get = (o, key) => {
      const k = kindOf(o);
      if (key === 'name') return [o.label, {type: 'text'}];
      if (key === 'art') return [k.name, {type: 'text'}];
      if (key === 'ebene') return [layerName.get(k.layer), {type: 'text'}];
      if (key === 'hinweis') return [o.show.hinweis, {type: 'text'}];
      const f = k.def.find(x => x.key === key);
      return f ? [o.vals[key] ?? null, f] : [null, null];
    };
    const cmp = (type, v, want) => {
      if (type === 'zahl') { const w = num(want), n = typeof v === 'number' ? v : num(v); return w === null || n === null ? null : Math.sign(n - w); }
      if (type === 'datum') { const w = day(want); return w === null ? null : (v < w ? -1 : v > w ? 1 : 0); }
      if (type === 'janein') return (v ? 'ja' : 'nein') === want.trim().toLowerCase() ? 0 : null;
      if (type === 'verweis') v = byId.get(+v)?.label ?? '';
      return String(v).trim().toLowerCase() === want.trim().toLowerCase() ? 0 : null;
    };
    const matches = (o, conds) => conds.every(c => {
      const [v, f] = get(o, c.field), empty = v === null || v === undefined || v === '', type = f?.type ?? 'text';
      switch (c.op) {
        case 'leer': return empty;
        case 'nichtleer': return !empty;
        case 'aelter': return type === 'datum' && (empty || v < age(c.value));
        case 'juenger': return type === 'datum' && !empty && v >= age(c.value);
        case 'enthaelt': return !empty && String(o.show[c.field] ?? v).toLowerCase().includes(c.value.toLowerCase());
        case '=': return !empty && cmp(type, v, c.value) === 0;
        case '!=': return empty || cmp(type, v, c.value) !== 0;
        default: {
          const r = empty ? null : cmp(type, v, c.value);
          return r !== null && ({'>=': r >= 0, '<=': r <= 0, '>': r > 0, '<': r < 0})[c.op];
        }
      }
    });

    // Einsatzansicht: Objekt-Infos als Popup aus den Daten der Seite, mit Foto und Dokumenten – geht auch ohne Netz, wenn die Karte
    // dafür gespeichert ist (logic/ohnenetz.js). Das Datenblatt (eigene Seite) gibt es nur mit Netz.
    const showInfo = (o, ll) => {
      const k = kindOf(o), c = k.geometry === 'point' ? o.geom : [o.lat, o.lng];
      const rows = k.def.map(f => o.show[f.key] ? `<dt>${esc(f.label)}</dt><dd>${esc(o.show[f.key])}</dd>` : '').join('');
      const links = [c[0] !== null && navigator.onLine ? `<a href="${esc(navLink(c[0], c[1]))}" target="_blank" rel="noopener">Navi</a>` : '', navigator.onLine ? `<a href="${esc(o.href)}">Datenblatt</a>` : ''].filter(Boolean);
      L.popup({maxWidth: 280}).setLatLng(ll ?? c).setContent(`<div class="map-info"><b>${chip(k)} ${esc(o.label)}</b><small>${esc(k.name)}</small>`
        + `${o.photo ? `<a href="${esc(o.photo)}"><img class="map-info-photo" src="${esc(o.photo)}" alt="Foto: ${esc(o.label)}"></a>` : ''}${rows ? `<dl>${rows}</dl>` : ''}`
        + `${o.show.hinweis ? `<p>${esc(o.show.hinweis)}</p>` : ''}`
        + `${o.files?.length ? `<ul class="map-info-files">${o.files.map(f => `<li><a href="${esc(f.url)}">${esc(f.title)}</a> <small>${esc(f.type)} · ${esc(f.size)}</small></li>`).join('')}</ul>` : ''}`
        + `${links.length ? `<p>${links.join(' · ')}</p>` : ''}</div>`).openOn(map);
    };

    // ---------- Objekte zeichnen ----------
    const shown = new Set(d.einsatz ? d.objects.map(o => o.id) : d.visible);
    const drawn = new Map(); // id → Leaflet-Layer
    let snap = null; // im Zeichenmodus: Punkt übernehmen
    const icon = (o, extra = '') => L.divIcon({className: ['map-marker', o.id === d.selected && 'selected', extra].filter(Boolean).join(' '),
      html: `<span style="--c:${esc(kindOf(o).color)}">${esc(kindOf(o).short)}</span>`, iconSize: [30, 30], iconAnchor: [15, 15]});
    const vecStyle = (o, dim = false) => {
      const k = kindOf(o), on = o.id === d.selected;
      return {color: k.color, weight: on ? 6 : (k.geometry === 'area' ? 2 : 4), opacity: dim ? .3 : .9, dashArray: k.dashed ? '8 6' : null,
        fillColor: k.color, fillOpacity: k.geometry === 'area' ? (dim ? .05 : .18) : 0};
    };
    for (const o of d.objects) {
      if (!shown.has(o.id) || !o.geom || o.id === d.draw) continue;
      const k = kindOf(o);
      let layer;
      if (k.geometry === 'point') {
        const own = o.id === d.selected;
        layer = L.marker(o.geom, {icon: icon(o), title: `${o.label} – ${k.name}`, alt: o.label, draggable: d.write && own && !d.draw && !d.einsatz, zIndexOffset: own ? 1000 : 0, riseOnHover: true});
        if (own) layer.on('dragend', async () => {
          const ll = layer.getLatLng();
          try { await post(`objekt.php?id=${o.id}`, {action: 'move', lat: fix(ll.lat), lng: fix(ll.lng)}); say('Verschoben.'); }
          catch (err) { layer.setLatLng(o.geom); say(err.message); }
        });
      } else {
        if (!o.geom.length) continue;
        layer = (k.geometry === 'line' ? L.polyline : L.polygon)(o.geom, vecStyle(o)).bindTooltip(esc(o.label), {sticky: true}); // Leaflet setzt Tooltips als HTML
      }
      layer.on('click', e => {
        L.DomEvent.stop(e);
        if (snap) snap(k.geometry === 'point' ? layer.getLatLng() : e.latlng);
        else if (d.einsatz) showInfo(o, k.geometry === 'point' ? layer.getLatLng() : e.latlng);
        else location.href = o.href;
      });
      drawn.set(o.id, layer.addTo(map));
    }

    // ---------- Ausschnitt ----------
    const KEY = 'fw-karte-view';
    let saved = null;
    try { saved = JSON.parse(sessionStorage.getItem(KEY)); } catch {}
    const boundsOf = list => L.latLngBounds(list.flatMap(o => !o.geom ? [] : kindOf(o).geometry === 'point' ? [o.geom] : o.geom.flat()));
    const sel = byId.get(d.selected);
    const visible = d.objects.filter(o => shown.has(o.id)), all = !d.visible.length || d.visible.length === d.objects.length;
    if (sel?.geom && kindOf(sel).geometry === 'point') map.setView(sel.geom, Math.max(saved?.z ?? 17, 17));
    else if (sel && boundsOf([sel]).isValid()) map.fitBounds(boundsOf([sel]), {padding: [30, 30], maxZoom: 18});
    else if (sel && sel.lat === null && saved) map.setView([saved.lat, saved.lng], saved.z);
    else if (saved && (d.einsatz || all)) map.setView([saved.lat, saved.lng], saved.z);
    else if (d.home.set && (d.einsatz || all)) map.setView([d.home.lat, d.home.lng], d.home.zoom); // Startpunkt aus Admin › Einstellungen
    else if (boundsOf(visible).isValid()) map.fitBounds(boundsOf(visible), {padding: [30, 30], maxZoom: 17});
    else map.setView([d.home.lat, d.home.lng], d.home.zoom);
    map.on('moveend', () => { const c = map.getCenter(); try { sessionStorage.setItem(KEY, JSON.stringify({lat: c.lat, lng: c.lng, z: map.getZoom()})); } catch {} });

    const addLink = ll => `<a href="${esc(`${d.add}&lat=${fix(ll.lat)}&lng=${fix(ll.lng)}`)}">Neues Objekt hier</a>`;
    if (d.write && !d.draw && !d.einsatz) map.on('click', e => L.popup().setLatLng(e.latlng).setContent(addLink(e.latlng)).openOn(map));

    // ---------- Mein Standort ----------
    let me = null, onLocate = null;
    const locate = () => {
      if (!navigator.geolocation) { say('Dieses Gerät kann seinen Standort nicht bestimmen.'); return; }
      say('Standort wird bestimmt …');
      navigator.geolocation.getCurrentPosition(pos => {
        const ll = L.latLng(pos.coords.latitude, pos.coords.longitude);
        me?.remove();
        me = L.layerGroup([L.circle(ll, {radius: pos.coords.accuracy, weight: 1, color: '#1f6fd1', fillOpacity: .1, interactive: false}),
          L.circleMarker(ll, {radius: 8, color: '#fff', weight: 3, fillColor: '#1f6fd1', fillOpacity: 1, interactive: false})]).addTo(map);
        say(`Standort auf ca. ${Math.round(pos.coords.accuracy)} m genau.`);
        if (onLocate) onLocate(ll);
        else if (snap) snap(ll);
        else { map.setView(ll, 18); if (d.write) L.popup().setLatLng(ll).setContent(addLink(ll)).openOn(map); }
      }, err => say(err.code === 1 ? 'Standort nicht freigegeben: bitte im Browser erlauben.' : 'Der Standort ließ sich nicht bestimmen.'), {enableHighAccuracy: true, timeout: 15000});
    };
    document.addEventListener('click', e => {
      if (!e.target.closest('a[href="#standort"], [data-here]')) return;
      e.preventDefault();
      if (el.offsetParent === null) location.href = d.back + '#standort'; else locate();
    });

    // ---------- Einsatzansicht ----------
    if (d.einsatz) {
      const panel = document.querySelector('[data-einsatz]');
      const store = {
        get(k) { try { return JSON.parse(localStorage.getItem(k)); } catch { return null; } },
        set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch {} },
      };
      let ort = store.get('fw-einsatz');
      const inc = d.incident;
      if (inc) ort = inc.lat !== null ? {lat: inc.lat, lng: inc.lng, label: inc.label, incident: inc.id} : (ort?.incident === inc.id ? ort : null);
      let active = store.get('fw-einsatz-filter') ?? d.filters.filter(f => f.auto).map(f => f.id);
      active = active.filter(id => d.filters.some(f => f.id === id));
      panel.innerHTML = `<h2>Einsatzort</h2><p class="map-ort" data-ort></p>
        <form class="map-search" data-search><input type="search" name="q" placeholder="Adresse suchen" aria-label="Adresse suchen" value="${esc(inc && inc.lat === null ? inc.place : '')}"><button type="submit" class="ghost">Suchen</button></form>
        <ul class="map-hits" data-hits></ul>
        <p class="actions"><button type="button" class="ghost" data-here>Mein Standort</button><button type="button" class="ghost" data-clear>Einsatzort löschen</button></p>
        <p class="muted map-note">Oder in die Karte tippen. ${inc?.save ? 'Die Lage wird am Einsatz gespeichert.' : ''}</p><p class="muted map-note" data-cache></p>
        <h2>Filter</h2>${d.filters.length ? '<div class="map-filters">' + d.filters.map(f => `<label class="check"><input type="checkbox" value="${f.id}"${active.includes(f.id) ? ' checked' : ''}> ${esc(f.name)}</label>`).join('') + '</div>'
          : `<p class="muted">Noch keine Filter. ${d.write ? 'Links unter „Filter“ anlegen, z. B. „Nächste Löschwasserstellen“.' : ''}</p>`}
        <div data-results></div>`;
      const $ = s => panel.querySelector(s);
      let ortLayer = null;
      const results = () => {
        ortLayer?.remove();
        const box = $('[data-results]');
        $('[data-clear]').hidden = !ort;
        $('[data-ort]').textContent = ort ? `${ort.label} (${fix(ort.lat)}, ${fix(ort.lng)})` : 'Noch nicht gesetzt.';
        const hits = new Set();
        const parts = [];
        const p = ort ? [ort.lat, ort.lng] : null;
        const layers = p ? [L.marker(p, {icon: L.divIcon({className: 'map-ort-marker', html: '<span></span>', iconSize: [34, 34], iconAnchor: [17, 34]}), title: 'Einsatzort', zIndexOffset: 2000})] : [];
        for (const f of d.filters.filter(f => active.includes(f.id))) {
          let list = d.objects.filter(o => f.kinds.includes(o.kind) && matches(o, f.cond));
          if (p) {
            list = list.map(o => ({o, m: dist(o, p)})).filter(x => x.m !== Infinity && (!f.radius || x.m <= f.radius)).sort((a, b) => a.m - b.m).slice(0, f.max || (f.radius ? 500 : 10));
            if (f.radius) layers.push(L.circle(p, {radius: f.radius, color: '#a72920', weight: 1, dashArray: '4 4', fill: false, interactive: false}));
          } else list = [];
          list.forEach(x => hits.add(x.o.id));
          parts.push(`<section class="map-result"><h3>${esc(f.name)} <small>${p ? list.length + (f.radius ? ` im Umkreis von ${f.radius} m` : '') : ''}</small></h3>`
            + (!p ? '<p class="muted">Erst den Einsatzort setzen.</p>' : !list.length ? '<p class="muted">Nichts gefunden.</p>' : '<ol>' + list.map(({o, m}) => {
              const extra = f.fields.map(k => o.show[k]).filter(Boolean).join(' · ');
              const c = kindOf(o).geometry === 'point' ? o.geom : [o.lat, o.lng];
              return `<li><a href="${esc(o.href)}" data-obj="${o.id}">${chip(kindOf(o))} ${esc(o.label)}</a><span class="map-dist">${m < 1 ? 'hier' : `${Math.round(m)} m · ${Math.ceil(m / 20)} B`}</span>`
                + `${extra ? `<small>${esc(extra)}</small>` : `<small>${esc(kindOf(o).name)}</small>`}${c[0] !== null ? `<a class="map-nav" href="${esc(navLink(c[0], c[1]))}" target="_blank" rel="noopener">Navi</a>` : ''}</li>`;
            }).join('') + '</ol>') + '</section>');
        }
        box.innerHTML = parts.join('');
        ortLayer = L.layerGroup(layers).addTo(map);
        // Treffer hervorheben, Rest blass (nur wenn ein Einsatzort gesetzt ist und Filter laufen)
        const dimRest = p && active.length;
        for (const [id, layer] of drawn) {
          const o = byId.get(id), on = hits.has(id), dim = dimRest && !on;
          if (kindOf(o).geometry === 'point') layer.setIcon(icon(o, on ? 'hit' : dim ? 'dim' : ''));
          else layer.setStyle(vecStyle(o, dim));
        }
      };
      // Kacheln rund um den Einsatzort in den Cache (fw-karte, siehe sw.php), dazu diese Seite und ihre Dateien. Nur fehlerfreie Antworten
      // zählen; die alten Kacheln fliegen erst raus, wenn neue da sind (ohne Netz bleibt die zuletzt gespeicherte Karte)
      const cache = async ll => {
        if (!('caches' in window)) return;
        try {
          const c = await caches.open('fw-karte');
          const urls = [];
          for (let z = 14; z <= 18; z++) {
            const r = z === 18 ? 300 : 600, dLat = r / 111320, dLng = r / (111320 * Math.cos(ll.lat * RAD)), n = 2 ** z;
            const tx = lng => Math.floor((lng + 180) / 360 * n), ty = lat => Math.floor((1 - Math.log(Math.tan(lat * RAD) + 1 / Math.cos(lat * RAD)) / Math.PI) / 2 * n);
            for (let x = tx(ll.lng - dLng); x <= tx(ll.lng + dLng); x++) for (let y = ty(ll.lat + dLat); y <= ty(ll.lat - dLat); y++) urls.push(`https://tile.openstreetmap.org/${z}/${x}/${y}.png`);
          }
          $('[data-cache]').textContent = `Karte rundherum wird für ohne Netz gespeichert (${urls.length} Kacheln) …`;
          const got = [];
          for (let i = 0; i < urls.length; i += 6) got.push(...await Promise.all(urls.slice(i, i + 6).map(u => fetch(u, {mode: 'cors'}).then(r => r.ok ? [u, r] : null).catch(() => null))));
          const fresh = got.filter(Boolean);
          if (!fresh.length) { $('[data-cache]').textContent = 'Kein Netz: die zuletzt gespeicherte Karte bleibt, der Einsatzort ist im Browser gemerkt.'; return; }
          const keep = new Set(urls);
          for (const req of await c.keys()) if (req.url.startsWith('https://tile.openstreetmap.org/') && !keep.has(req.url)) await c.delete(req);
          await Promise.all(fresh.map(([u, r]) => c.put(u, r)));
          const own = [location.href, ...[...document.querySelectorAll('script[src], link[rel=stylesheet][href]')].map(e => e.src || e.href)].filter(u => u.startsWith(location.origin));
          await Promise.all(own.map(u => fetch(u, {credentials: 'same-origin'}).then(r => r.ok && !r.redirected && c.put(u, r)).catch(() => {})));
          $('[data-cache]').textContent = `Karte rundherum für ohne Netz gespeichert (${fresh.length}${fresh.length < urls.length ? ` von ${urls.length}` : ''} Kacheln). Auch nach Neuladen bleibt der Einsatzort.`;
        } catch { $('[data-cache]').textContent = ''; }
      };
      const setOrt = async (ll, label) => {
        ort = {lat: fix(ll.lat), lng: fix(ll.lng), label, incident: inc?.id ?? null};
        store.set('fw-einsatz', ort);
        map.closePopup();
        map.setView([ort.lat, ort.lng], Math.max(map.getZoom(), 17));
        results();
        if (inc?.save) post('ort.php', {einsatz: inc.id, lat: ort.lat, lng: ort.lng}).then(() => say('Lage am Einsatz gespeichert.')).catch(err => say(err.message));
        cache(ll);
      };
      onLocate = ll => setOrt(ll, 'Mein Standort');
      map.on('click', e => {
        if (snap) return;
        const div = document.createElement('div');
        div.innerHTML = '<button type="button" class="map-set">Einsatzort hier</button>';
        div.firstChild.addEventListener('click', () => setOrt(e.latlng, inc ? inc.label : 'In der Karte gesetzt'));
        L.popup().setLatLng(e.latlng).setContent(div).openOn(map);
      });
      $('[data-clear]').addEventListener('click', () => {
        if (!confirm('Einsatzort löschen?')) return;
        ort = null;
        store.set('fw-einsatz', null);
        if (inc?.save) post('ort.php', {einsatz: inc.id, lat: '', lng: ''}).catch(() => {});
        results();
      });
      // Ergebnis antippen: in der Karte zeigen statt Seitenwechsel (geht auch ohne Netz)
      $('[data-results]').addEventListener('click', e => {
        const a = e.target.closest('[data-obj]');
        if (!a) return;
        e.preventDefault();
        const o = byId.get(+a.dataset.obj), c = kindOf(o).geometry === 'point' ? o.geom : [o.lat, o.lng];
        map.setView(c, Math.max(map.getZoom(), 17));
        showInfo(o, c);
        el.scrollIntoView({block: 'nearest', behavior: 'smooth'});
      });
      panel.querySelector('.map-filters')?.addEventListener('change', () => {
        active = [...panel.querySelectorAll('.map-filters input:checked')].map(i => +i.value);
        store.set('fw-einsatz-filter', active);
        results();
      });
      // Adresssuche über Nominatim (OpenStreetMap), bevorzugt im aktuellen Kartenausschnitt; höchstens eine Anfrage je Abschicken
      $('[data-search]').addEventListener('submit', async e => {
        e.preventDefault();
        const q = e.target.q.value.trim(), list = $('[data-hits]');
        if (!q) return;
        list.innerHTML = '<li class="muted">Suche …</li>';
        const b = map.getBounds().pad(2);
        try {
          const r = await fetch(`https://nominatim.openstreetmap.org/search?${new URLSearchParams({q, format: 'jsonv2', limit: 5, countrycodes: 'de', 'accept-language': 'de',
            viewbox: [b.getWest(), b.getNorth(), b.getEast(), b.getSouth()].map(n => n.toFixed(4)).join(',')})}`);
          const found = await r.json();
          list.innerHTML = found.length ? found.map((h, i) => `<li><button type="button" class="link" data-hit="${i}">${esc(h.display_name)}</button></li>`).join('') : '<li class="muted">Nichts gefunden. In die Karte tippen geht immer.</li>';
          list.querySelectorAll('[data-hit]').forEach(btn => btn.addEventListener('click', () => {
            const h = found[+btn.dataset.hit];
            list.innerHTML = '';
            setOrt(L.latLng(+h.lat, +h.lon), h.display_name.split(',').slice(0, 2).join(','));
          }));
        } catch { list.innerHTML = '<li class="muted">Suche gerade nicht möglich (kein Netz?). In die Karte tippen geht immer.</li>'; }
      });
      if (ort) map.setView([ort.lat, ort.lng], 17);
      results();
    }

    if (location.hash === '#standort') { history.replaceState(null, '', location.pathname + location.search); locate(); }

    // ---------- Zeichnen ----------
    const target = byId.get(d.draw);
    if (target) {
      const k = kindOf(target), area = k.geometry === 'area';
      const pool = new Map();
      const pt = ([lat, lng]) => { const key = `${lat},${lng}`; if (!pool.has(key)) pool.set(key, L.latLng(lat, lng)); return pool.get(key); };
      const segs = (target.geom ?? []).map(s => s.map(pt));
      let cur = null, changed = false;
      const layer = L.layerGroup().addTo(map);
      const ui = L.DomUtil.create('div', 'map-draw');
      ui.innerHTML = `<p data-info></p><button type="button" data-new>${area ? 'Neuer Umriss' : 'Neuer Strang'}</button><button type="button" data-undo>Rückgängig</button>`
        + '<button type="button" class="cta" data-save>Speichern</button><button type="button" data-cancel>Abbrechen</button>';
      L.DomEvent.disableClickPropagation(ui);
      new (L.Control.extend({onAdd: () => ui}))({position: 'topright'}).addTo(map);
      const $ = s => ui.querySelector(s);
      const style = i => ({color: k.color, weight: area ? 3 : 5, opacity: .9, fillColor: k.color, fillOpacity: area ? .2 : 0, dashArray: i === cur ? '8 6' : (k.dashed ? '8 6' : null), interactive: false});
      const redraw = () => {
        layer.clearLayers();
        const shapes = segs.map((s, i) => (area && s.length > 2 ? L.polygon : L.polyline)(s, style(i)).addTo(layer));
        const seen = new Set();
        segs.forEach((s, si) => s.forEach((ll, pi) => {
          if (seen.has(ll)) return;
          seen.add(ll);
          const v = L.marker(ll, {draggable: true, icon: L.divIcon({className: 'map-vertex' + (si === cur && pi === s.length - 1 ? ' last' : ''), iconSize: [16, 16]})}).addTo(layer);
          v.on('drag', e => { ll.lat = e.latlng.lat; ll.lng = e.latlng.lng; shapes.forEach((sh, i) => sh.setLatLngs(segs[i])); });
          v.on('dragend', () => { changed = true; redraw(); });
          v.on('click', e => { L.DomEvent.stop(e); add(ll); });
          v.on('contextmenu', e => {
            L.DomEvent.stop(e);
            segs.forEach(seg => { for (let i = seg.indexOf(ll); i !== -1; i = seg.indexOf(ll)) seg.splice(i, 1); });
            for (let i = segs.length - 1; i >= 0; i--) if (!segs[i].length) { segs.splice(i, 1); if (cur !== null && cur >= i) cur = cur === i ? null : cur - 1; }
            changed = true;
            redraw();
          });
        }));
        const n = segs.reduce((a, s) => a + s.length, 0);
        $('[data-info]').textContent = cur === null ? (n ? `Tippen beginnt ${area ? 'einen neuen Umriss' : 'einen neuen Strang'}.` : 'Tippen setzt den ersten Punkt.') : `${area ? 'Umriss' : 'Strang'} ${cur + 1}: weiter tippen.`;
        $('[data-undo]').disabled = !n;
      };
      const add = ll => {
        if (cur === null) { segs.push([]); cur = segs.length - 1; }
        if (segs[cur].at(-1) !== ll) segs[cur].push(ll);
        changed = true;
        redraw();
      };
      snap = ll => add(L.latLng(ll.lat, ll.lng));
      map.on('click', e => add(L.latLng(e.latlng.lat, e.latlng.lng)));
      $('[data-new]').addEventListener('click', () => { cur = null; redraw(); });
      $('[data-undo]').addEventListener('click', () => {
        const i = cur ?? segs.length - 1;
        segs[i]?.pop();
        if (segs[i] && !segs[i].length) { segs.splice(i, 1); cur = null; }
        changed = true;
        redraw();
      });
      $('[data-cancel]').addEventListener('click', () => { if (!changed || confirm('Änderungen verwerfen?')) location.href = target.href; });
      $('[data-save]').addEventListener('click', async () => {
        $('[data-save]').disabled = true;
        try {
          await post(`objekt.php?id=${target.id}`, {action: 'geom', geom: JSON.stringify(segs.map(s => s.map(ll => [fix(ll.lat), fix(ll.lng)])))});
          location.href = target.href;
        } catch (err) { say(err.message); $('[data-save]').disabled = false; }
      });
      if (segs.length) map.fitBounds(L.latLngBounds(segs.flat()), {padding: [40, 40], maxZoom: 18});
      redraw();
    }
  }
}
