// Inventur durchführen (pages/admin/geraete/inventur.php)
{
  const sheet = document.getElementById('sheet'), note = document.getElementById('note'), list = document.getElementById('checklist');
  const post = data => { const f = new FormData(); f.append('token', sheet.token.value); for (const k in data) f.append(k, data[k]); return fetch(location.href, {method: 'POST', body: f}); };
  // Jeder Haken wird sofort gespeichert, damit nichts verloren geht, wenn das Handy die Seite neu lädt
  list.addEventListener('change', e => post({action: 'toggle', item: e.target.value, found: e.target.checked ? 1 : ''}));
  let stop = null;
  document.getElementById('scan').addEventListener('click', async () => {
    const box = document.getElementById('scanner');
    if (stop) { stop(); stop = null; box.hidden = true; return; }
    box.hidden = false;
    try {
      stop = await startScanner(box, async text => {
        const r = await (await post({action: 'scan', code: text})).json();
        if (r.error) { note.textContent = r.error; return; }
        let box = list.querySelector(`input[value="${r.id}"]`);
        if (!box) {
          const li = document.createElement('li');
          li.className = 'extra';
          li.innerHTML = `<label><input type="checkbox" name="found[]" value="${r.id}"> </label><small class="muted"></small>`;
          li.querySelector('label').append(r.name);
          li.querySelector('small').textContent = 'unerwartet, eigentlich: ' + r.where;
          list.prepend(li);
          box = li.querySelector('input');
        }
        box.checked = true;
        box.closest('li').classList.remove('flash'); void box.offsetWidth; box.closest('li').classList.add('flash');
        note.textContent = (r.expected ? '✓ ' : 'Unerwartet: ') + r.name;
      }, '../../logic/vendor/jsqr/jsQR.js');
    } catch (e) { box.hidden = true; note.textContent = 'Die Kamera ließ sich nicht öffnen. Bitte abhaken.'; }
  });
}
