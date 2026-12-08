// Konto und Einstellungen: Kopieren-Knöpfe neben Link-Feldern und die Leiste links, die den Bereich im Blick hervorhebt
document.querySelectorAll('[data-copy]').forEach(btn => btn.addEventListener('click', async () => {
  const field = btn.parentElement.querySelector('input'), label = btn.querySelector('span'), text = label.textContent;
  try { await navigator.clipboard.writeText(field.value); } catch { field.select(); document.execCommand('copy'); }
  label.textContent = 'Kopiert';
  setTimeout(() => { label.textContent = text; }, 1600);
}));

{
  const links = [...document.querySelectorAll('.settings-nav a[href^="#"]')];
  const target = a => document.getElementById(a.hash.slice(1))?.closest('.panel');
  const panels = links.map(target);
  const mark = () => {
    let current = links[0];
    panels.forEach((p, i) => { if (p && p.getBoundingClientRect().top < 160) current = links[i]; });
    if (innerHeight + scrollY >= document.documentElement.scrollHeight - 4) current = links[links.length - 1];
    links.forEach(a => a.toggleAttribute('aria-current', a === current));
  };
  if (links.length) { addEventListener('scroll', mark, {passive: true}); mark(); }
}

// Startpunkt der Karte (Einstellungen › Karte): Marker ziehen oder in die Karte tippen setzt Breite/Länge, Zoomen den Zoom;
// eingetippte Koordinaten verschieben den Marker. Gespeichert wird mit dem Formular.
{
  const el = document.querySelector('[data-home-map]');
  if (el && window.L) {
    const lat = document.querySelector('[data-home-lat]'), lng = document.querySelector('[data-home-lng]'), zoom = document.querySelector('[data-home-zoom]');
    const num = v => { const s = String(v).trim().replace(/ /g, ''); return /^-?\d+(?:[.,]\d+)?$/.test(s) ? +s.replace(',', '.') : null; };
    const start = [num(lat.value) ?? 48.5355, num(lng.value) ?? 12.864];
    const map = L.map(el).setView(start, +zoom.value || 15);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(map);
    map.attributionControl.setPrefix(false);
    const marker = L.marker(start, {draggable: true, icon: L.divIcon({className: 'map-ort-marker', html: '<span></span>', iconSize: [34, 34], iconAnchor: [17, 34]}), title: 'Startpunkt'}).addTo(map);
    const put = ll => { marker.setLatLng(ll); lat.value = ll.lat.toFixed(6); lng.value = ll.lng.toFixed(6); };
    marker.on('dragend', () => put(marker.getLatLng()));
    map.on('click', e => put(e.latlng));
    map.on('zoomend', () => { zoom.value = map.getZoom(); });
    const typed = () => { const a = num(lat.value), b = num(lng.value); if (a !== null && b !== null && Math.abs(a) <= 90 && Math.abs(b) <= 180) { marker.setLatLng([a, b]); map.panTo([a, b]); } };
    lat.addEventListener('change', typed);
    lng.addEventListener('change', typed);
  }
}

