// Sammelprüfung (pages/admin/geraete/sammelpruefung.php)
{
  const KEY = 'fw-sammelpruefung', list = document.getElementById('list'), note = document.getElementById('note'), sel = document.getElementById('template');
  const ALL = JSON.parse(sel.dataset.all || '[]'); // alle Gerätevorlagen [{id, name, external}]
  let items = []; // [{id, name, code, where, status, templates:[{id,name,due,state,external}]}]
  let chosen = null; // von Hand gewählte Vorlage; sonst gilt der Vorschlag
  try { items = JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch {}
  if (new URLSearchParams(location.search).has('fertig')) items = []; // nach dem Speichern beginnt eine neue Liste
  // Aus „Prüfung durchführen“: mit diesen Geräten und dieser Vorlage beginnen
  if (list.dataset.start) { items = JSON.parse(list.dataset.start); if (+list.dataset.chosen) chosen = +list.dataset.chosen; }
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
  const DUE = {overdue: 'überfällig', soon: 'bald fällig', never: 'noch nie geprüft', ok: ''};
  function render() {
    try { sessionStorage.setItem(KEY, JSON.stringify(items)); } catch {}
    // Prüfungen, die mindestens eins der Geräte hat; vorgewählt die, die die meisten haben (bei Gleichstand die fälligste).
    // Darunter alle weiteren Gerätevorlagen: die hat keins der Geräte, sie wird beim Prüfen allen zugeordnet.
    const count = new Map();
    for (const it of items) for (const t of it.templates) { const c = count.get(t.id) || {t, n: 0, due: false}; c.n++; c.due ||= t.state !== 'ok'; count.set(t.id, c); }
    const opts = [...count.values()].sort((a, b) => b.n - a.n || b.due - a.due || a.t.name.localeCompare(b.t.name));
    const more = ALL.filter(t => !count.has(t.id));
    const option = (t, text) => `<option value="${t.id}">${esc(t.name)}${t.external ? ' (extern)' : ''} – ${text}</option>`;
    // Ohne zugeordnete Vorlage wird nichts vorgewählt: eine weitere wählt man bewusst
    sel.innerHTML = (opts.length ? '' : '<option value="">Prüfung wählen</option>') + (opts.length ? `<optgroup label="Für diese Geräte">${opts.map(o => option(o.t, `${o.n} von ${items.length}`)).join('')}</optgroup>` : '')
      + (more.length ? `<optgroup label="Weitere Vorlagen">${more.map(t => option(t, 'neu für alle')).join('')}</optgroup>` : '');
    if (chosen && sel.querySelector(`option[value="${chosen}"]`)) sel.value = chosen;
    const tid = +sel.value, extra = tid > 0 && !count.has(tid);
    document.getElementById('template-note').hidden = !extra || !items.length;
    let n = 0;
    // Geräte mit der gewählten Prüfung oben, übersprungene darunter
    const order = items.map((it, i) => [it, i]).sort(([a], [b]) => !a.templates.some(t => t.id === tid) - !b.templates.some(t => t.id === tid));
    list.innerHTML = order.map(([it, i]) => {
      const t = it.templates.find(t => t.id === tid) ?? (extra ? {state: 'ok'} : null), ok = !!t;
      if (ok) n++;
      return `<li class="${ok ? '' : 'skip'}"><span><strong>${esc(it.name)}</strong>${it.status !== 'ok' ? ' <em class="bad">' + (it.status === 'defekt' ? 'nicht einsatzbereit' : 'mit Mangel') + '</em>' : ''}<br><small>${esc(it.code || '')} · ${esc(it.where || '')}${ok ? (DUE[t.state] ? ' · ' + DUE[t.state] : '') : ' · hat diese Prüfung nicht, wird übersprungen'}</small></span>`
        + `<span>${ok ? `<input type="hidden" name="items[]" value="${it.id}"><a href="pruefung.php?geraet=${it.id}&amp;vorlage=${tid}" target="_blank">einzeln</a> ` : ''}<button type="button" class="link" data-del="${i}">entfernen</button></span></li>`;
    }).join('');
    document.getElementById('empty').hidden = items.length > 0;
    document.getElementById('what').hidden = !items.length || !(opts.length || more.length);
    document.querySelector('#go span').textContent = n === 1 ? '1 Gerät als i.O. prüfen' : `${n} Geräte als i.O. prüfen`;
    document.getElementById('go').disabled = !n;
  }
  async function add(raw) {
    const m = raw.match(/[?&]c=([A-Za-z0-9]+)/) || raw.trim().match(/^([A-Za-z0-9]{6,12})$/);
    if (!m) { note.textContent = 'Das ist kein Code der Inventur.'; return; }
    const r = await (await fetch('sammelpruefung.php?info=' + encodeURIComponent(m[1]))).json();
    if (r.error) { note.textContent = r.error; return; }
    let added = 0;
    for (const it of r.items) if (!items.some(x => x.id === it.id)) { items.push(it); added++; }
    note.textContent = r.place ? `${r.place}: ${added} Geräte dazu` + (r.items.length > added ? ` (${r.items.length - added} waren schon drin)` : '') + '.'
      : added ? `Dazu: ${r.items[0].name}.` : `${r.items[0]?.name ?? 'Gerät'} ist schon in der Liste.`;
    render();
  }
  sel.addEventListener('change', () => { chosen = sel.value ? +sel.value : null; render(); });
  list.addEventListener('click', e => { const b = e.target.closest('[data-del]'); if (b) { items.splice(+b.dataset.del, 1); render(); } });
  document.getElementById('clear').addEventListener('click', () => { if (confirm('Liste leeren?')) { items = []; render(); } });
  document.getElementById('manual').addEventListener('submit', e => { e.preventDefault(); const f = document.getElementById('code'); add(f.value); f.value = ''; });
  document.getElementById('bulk').addEventListener('submit', e => {
    const n = list.querySelectorAll('input[name="items[]"]').length;
    if (!confirm(`${n} Geräte mit „${sel.selectedOptions[0].text.replace(/ – .*/, '')}“ als in Ordnung prüfen? Alle Prüfpunkte werden „in Ordnung“.`)) e.preventDefault();
  });
  let stop = null;
  document.getElementById('cam').addEventListener('click', async () => {
    const box = document.getElementById('scanner');
    if (stop) { stop(); stop = null; box.hidden = true; return; }
    box.hidden = false; note.textContent = 'Kamera wird gestartet …';
    try { stop = await startScanner(box, add, '../../logic/vendor/jsqr/jsQR.js'); note.textContent = 'Codes nacheinander ins Bild halten.'; }
    catch (e) { box.hidden = true; note.textContent = !window.isSecureContext ? 'Die Kamera geht nur über HTTPS. Den Code bitte abtippen.' : 'Die Kamera ließ sich nicht öffnen. Den Code bitte abtippen.'; }
  });
  render();
}
