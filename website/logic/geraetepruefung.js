// Prüfen (pages/admin/geraete/pruefung.php): Checkliste mit Zähler, Filter, „Alle offenen in Ordnung“ und Gerät hinzufügen
{
  const form = document.querySelector('form.report');
  const rows = () => [...form.querySelectorAll('.ck-list .ck-row')];
  const stateOf = r => r.querySelector('input[type=radio]:checked')?.value ?? '';
  let filter = 'all';
  // Zähler, Balken und Filter nach jedem Klick
  function update() {
    const all = rows(), done = all.filter(r => stateOf(r) !== '').length, bad = all.filter(r => stateOf(r) === 'nok').length;
    form.querySelector('[data-done]').textContent = done;
    form.querySelector('[data-total]').textContent = all.length;
    form.querySelector('[data-bad]').textContent = bad;
    form.querySelector('.ck-bad').hidden = !bad;
    form.querySelector('[data-bar]').style.width = all.length ? (100 * done / all.length) + '%' : '0';
    for (const r of all) r.hidden = filter === 'open' ? stateOf(r) !== '' : filter === 'nok' ? stateOf(r) !== 'nok' : false;
  }
  form?.addEventListener('change', e => { if (e.target.matches('.ck-seg input')) update(); });
  // Ein zweiter Tipp auf den gewählten Knopf hebt die Bewertung wieder auf („nicht geprüft“)
  form?.addEventListener('click', e => {
    const label = e.target.closest('.ck-seg label');
    if (!label || e.target.matches('input')) return; // der Klick aufs Feld, den der Browser nach dem Klick aufs Label nachschiebt
    const input = label.querySelector('input');
    if (!input.checked) return;
    e.preventDefault();
    const none = label.closest('.ck-seg').querySelector('.ck-none');
    if (none) none.checked = true; else input.checked = false;
    update();
  });
  form?.querySelectorAll('[data-filter]').forEach(b => b.addEventListener('click', () => {
    filter = b.dataset.filter;
    form.querySelectorAll('[data-filter]').forEach(x => x.setAttribute('aria-pressed', x === b));
    update();
  }));
  // „Alle offenen in Ordnung“: nur, was noch nicht bewertet ist
  form?.querySelector('[data-all-ok]')?.addEventListener('click', () => {
    for (const r of rows()) if (stateOf(r) === '') r.querySelector('input[value=ok]').checked = true;
    update();
  });

  // Gerät hinzufügen: vorhandene Geräte suchen (Name, Seriennummer) oder per Code/Kamera; die Zeile kommt unten dazu
  const input = form?.querySelector('[data-add-input]'), results = form?.querySelector('[data-add-results]');
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
  const find = async term => { try { const r = await fetch(form.dataset.search + encodeURIComponent(term)); return r.ok ? await r.json() : []; } catch { return []; } };
  const say = text => { input.value = ''; input.placeholder = text; };
  function add(row) {
    const there = form.querySelector(`[data-dev="${row.item_id}"]`);
    if (there) { there.hidden = false; there.scrollIntoView({block: 'center'}); there.classList.add('flash'); setTimeout(() => there.classList.remove('flash'), 1200); return; }
    const html = form.querySelector('template[data-row]').innerHTML.replaceAll('__ID__', String(+row.item_id)).replace('__NAME__', () => esc(row.text)).replace('__HINT__', () => esc(row.hint));
    const box = form.querySelector('[data-added]');
    if (!box.querySelector('.ck-group')) box.insertAdjacentHTML('beforeend', '<p class="ck-group">Hinzugefügt</p>');
    box.insertAdjacentHTML('beforeend', html);
    form.querySelector('[data-no-devices]')?.remove();
    const added = box.lastElementChild;
    added.querySelector('input[value=ok]').checked = true;
    update();
    added.scrollIntoView({block: 'center'});
  }
  function show(found) {
    results.hidden = !found.length;
    results.innerHTML = found.map((r, i) => `<li><button type="button" class="link" data-pick="${i}">${esc(r.text)}</button><small>${esc(r.hint)}</small></li>`).join('');
    results.onclick = e => { const b = e.target.closest('[data-pick]'); if (b) { add(found[+b.dataset.pick]); results.hidden = true; input.value = ''; } };
  }
  let timer = null;
  input?.addEventListener('input', () => {
    clearTimeout(timer);
    const term = input.value.trim();
    if (term.length < 2) { results.hidden = true; return; }
    timer = setTimeout(async () => show(await find(term)), 250);
  });
  input?.addEventListener('keydown', async e => {
    if (e.key !== 'Enter') return;
    e.preventDefault(); // nicht das Formular abschicken
    const found = await find(input.value.trim());
    if (found.length === 1) { add(found[0]); input.value = ''; results.hidden = true; } else if (found.length) show(found); else say('Nichts gefunden');
  });
  let stop = null;
  form?.querySelector('[data-add-scan]')?.addEventListener('click', async () => {
    const box = form.querySelector('[data-scanner]');
    if (stop) { stop(); stop = null; box.hidden = true; return; }
    box.hidden = false;
    try {
      stop = await startScanner(box, async text => {
        const m = text.match(/[?&]c=([A-Za-z0-9]+)/) || text.trim().match(/^([A-Za-z0-9]{6,12})$/);
        if (!m) return;
        const found = await find(m[1]);
        if (found.length === 1) add(found[0]); else say('Kein Gerät zu diesem Code');
      }, '../../logic/vendor/jsqr/jsQR.js');
    } catch { box.hidden = true; input.placeholder = window.isSecureContext ? 'Kamera ließ sich nicht öffnen – Code abtippen' : 'Kamera nur über HTTPS – Code abtippen'; }
  });
}
