// Textseite bearbeiten (pages/admin/inhalte/seite.php): Bild hochladen oder aus der Galerie einfügen
// Bild einfügen (mit Recht Galerie): hochladen (galerie/index.php, Antwort JSON) oder vorhandenes wählen; die Zeile ![Beschreibung](name) kommt an den Cursor
{
  const area = document.querySelector('.md-write textarea'), box = document.querySelector('.md-images');
  const [file, alt] = box.querySelectorAll('.md-upload input'), send = box.querySelector('.md-upload button'), err = box.querySelector('.error'); // Hochladen nur mit Schreibrecht auf die Galerie
  const insert = (name, text) => {
    const at = area.selectionStart, before = area.value.slice(0, at), after = area.value.slice(area.selectionEnd);
    const line = (before && !before.endsWith('\n\n') ? (before.endsWith('\n') ? '\n' : '\n\n') : '') + `![${text}](${name})` + (after.startsWith('\n\n') ? '' : '\n\n');
    area.value = before + line + after;
    area.focus();
    area.selectionStart = area.selectionEnd = (before + line).length;
  };
  const thumb = (name, text, src) => {
    const li = document.createElement('li'), b = Object.assign(document.createElement('button'), {type: 'button', title: text});
    b.dataset.name = name; b.dataset.alt = text;
    b.append(Object.assign(document.createElement('img'), {src, alt: ''}));
    li.append(b); box.querySelector('.md-thumbs').prepend(li);
  };
  box.querySelector('.md-thumbs').addEventListener('click', e => {
    const b = e.target.closest('button[data-name]');
    if (b) insert(b.dataset.name, b.dataset.alt);
  });
  if (send) send.addEventListener('click', async () => {
    err.hidden = true;
    if (!file.files[0] || !alt.value.trim()) { err.textContent = 'Bitte ein Bild wählen und beschreiben, was darauf zu sehen ist.'; err.hidden = false; return; }
    const data = new FormData();
    data.append('file', file.files[0]); data.append('alt', alt.value.trim()); data.append('json', '1');
    data.append('token', document.querySelector('.md-editor [name=token]').value);
    send.disabled = true; send.textContent = 'Lädt hoch …';
    try {
      const r = await fetch('../galerie/index.php', {method: 'POST', body: data});
      const j = await r.json();
      if (!r.ok) throw new Error(j.error || 'Das ging nicht.');
      insert(j.name, j.alt); thumb(j.name, j.alt, j.thumb);
      file.value = ''; alt.value = '';
    } catch (e) { err.textContent = e.message; err.hidden = false; }
    send.disabled = false; send.textContent = 'Hochladen und einfügen';
  });
}
