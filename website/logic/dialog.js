// Hinzufügen öffnet in FIREWARE immer ein Fenster über der Seite statt einer neuen Seite: jeder Link mit ?neu in der Adresse
// und jeder mit data-dialog. Das Fenster lädt die Formularseite und zeigt ihren Inhalt (nur [data-dialog-part], falls die Seite
// so etwas markiert). Abschicken bleibt im Fenster; leitet der Server danach weiter, lädt die Zielseite ganz.
// Ohne JavaScript bleibt alles beim Alten: der Link führt auf die Formularseite.
{
  const dialog = document.createElement('dialog');
  dialog.className = 'modal';
  dialog.innerHTML = '<header><h2></h2><button type="button" class="close" aria-label="Schließen">×</button></header><div class="content"></div>';
  document.body.append(dialog);
  const title = dialog.querySelector('h2'), body = dialog.querySelector('.content');
  let url = null;

  const opens = a => a.hasAttribute('data-dialog') || (a.target === '' && a.origin === location.origin && new URL(a.href).searchParams.has('neu'));

  async function show(response) {
    const html = await response.text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const content = doc.querySelector('main .content');
    if (!content) {
      if (response.ok) { location.href = response.url; return; }
      title.textContent = 'Fehler';
      body.replaceChildren(Object.assign(document.createElement('p'), {className: 'error', textContent: doc.body.textContent.trim() || 'Das ging nicht.'}));
      return;
    }
    const parts = content.querySelectorAll('[data-dialog-part]');
    title.textContent = doc.querySelector('main h1')?.textContent ?? '';
    body.replaceChildren(...(parts.length ? parts : content.childNodes));
    url = response.url;
    if (!dialog.open) dialog.showModal();
    document.dispatchEvent(new Event('fw-dialog')); // für Skripte, die Inhalte im Fenster einrichten (pick.js)
    (body.querySelector('.error, [autofocus]') ?? body.querySelector('input:not([type=hidden]), select, textarea'))?.focus();
  }

  async function request(target, init = {}) {
    dialog.classList.add('busy');
    try {
      const response = await fetch(target, {...init, headers: {'X-Dialog': '1'}});
      if (init.method === 'POST' && response.redirected) { location.href = response.url; return; }
      await show(response);
    } catch {
      location.href = target;
    } finally {
      dialog.classList.remove('busy');
    }
  }

  addEventListener('click', e => {
    const a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (dialog.contains(a) && a.closest('.actions')) { e.preventDefault(); dialog.close(); return; } // „Abbrechen“
    if (!opens(a)) return;
    e.preventDefault();
    request(a.href);
  });

  dialog.addEventListener('submit', e => {
    const form = e.target;
    if (e.defaultPrevented || form.getAttribute('target')) return;
    e.preventDefault();
    const data = new FormData(form);
    if (e.submitter?.name) data.append(e.submitter.name, e.submitter.value);
    const target = new URL(form.getAttribute('action') ?? url, url);
    // GET bleibt im Fenster (z. B. erst Person wählen, dann unterschreiben)
    if ((form.getAttribute('method') ?? 'get').toLowerCase() !== 'post') {
      target.search = new URLSearchParams(data).toString();
      request(target);
      return;
    }
    request(target, {method: 'POST', body: data});
  });

  dialog.querySelector('.close').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); }); // Klick neben das Fenster
  dialog.addEventListener('close', () => body.replaceChildren());
}

// Rückfrage vor dem Abschicken: data-confirm am Formular oder am Knopf. Der Text steht als Attribut, nicht in Inline-JavaScript,
// damit Namen mit Hochkomma ihn nicht aufbrechen. Läuft vor dem Fenster (capture), Abbrechen verhindert auch dessen Abschicken.
document.addEventListener('submit', e => {
  const text = e.submitter?.dataset.confirm ?? e.target.dataset.confirm;
  if (text && !confirm(text)) e.preventDefault();
}, true);

// Ohne Inline-JavaScript (die CSP erlaubt keins): data-select markiert den Inhalt beim Fokus (Links und Schlüssel zum Kopieren),
// data-check-all im Tabellenkopf hakt alle aktiven Kästchen der Tabelle mit an oder ab
document.addEventListener('focusin', e => { if (e.target.matches?.('[data-select]')) e.target.select(); });
document.addEventListener('click', e => {
  const all = e.target.closest?.('input[data-check-all]');
  if (all) for (const c of all.closest('table').querySelectorAll('tbody input[type=checkbox]:not(:disabled)')) c.checked = all.checked;
});
