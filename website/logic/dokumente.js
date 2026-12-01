// Dokumente (logic/dokumente.php) im Browser. Alles hängt am Dokument selbst (Ereignisse delegiert), damit es auch in Fenstern
// funktioniert, die dialog.js erst nachträglich einsetzt.
// - .sign: Unterschriftenfeld (Finger, Stift, Maus). Die Striche gehen als JSON (Koordinaten 0..1) in das versteckte Feld daneben.
// - select[data-doc-select]: zeigt den Text der gewählten Vorlage (.doc-text[data-for]); ohne Vorlage sind [data-needs-doc] aus.
// - button[data-insert]: setzt einen Platzhalter an der Schreibmarke ins Textfeld der Vorlage.
{
  const strokes = new WeakMap();

  function fit(canvas) {
    const ratio = devicePixelRatio || 1, w = Math.round(canvas.clientWidth * ratio), h = Math.round(canvas.clientHeight * ratio);
    if (canvas.width !== w || canvas.height !== h) { canvas.width = w; canvas.height = h; draw(canvas); }
  }

  function draw(canvas) {
    const ctx = canvas.getContext('2d');
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.lineWidth = 2.2 * (devicePixelRatio || 1);
    ctx.lineCap = ctx.lineJoin = 'round';
    ctx.strokeStyle = '#111';
    for (const s of strokes.get(canvas) ?? []) {
      ctx.beginPath();
      s.forEach(([x, y], i) => ctx[i ? 'lineTo' : 'moveTo'](x * canvas.width, y * canvas.height));
      if (s.length === 1) ctx.lineTo(s[0][0] * canvas.width + 1, s[0][1] * canvas.height);
      ctx.stroke();
    }
  }

  function save(canvas) {
    const field = canvas.closest('.sign').querySelector('input[type=hidden]');
    const list = strokes.get(canvas) ?? [];
    field.value = list.length ? JSON.stringify(list.map(s => s.map(([x, y]) => [+x.toFixed(4), +y.toFixed(4)]))) : '';
    canvas.closest('.sign').classList.toggle('signed', list.length > 0);
  }

  let active = null;
  addEventListener('pointerdown', e => {
    const canvas = e.target.closest('.sign canvas');
    if (!canvas) return;
    e.preventDefault();
    fit(canvas);
    canvas.setPointerCapture(e.pointerId);
    const r = canvas.getBoundingClientRect();
    const list = strokes.get(canvas) ?? [];
    list.push([[(e.clientX - r.left) / r.width, (e.clientY - r.top) / r.height]]);
    strokes.set(canvas, list);
    active = {canvas, r};
    draw(canvas);
  });
  addEventListener('pointermove', e => {
    if (!active) return;
    const {canvas, r} = active, list = strokes.get(canvas);
    for (const ev of e.getCoalescedEvents?.() ?? [e]) list.at(-1).push([Math.min(1, Math.max(0, (ev.clientX - r.left) / r.width)), Math.min(1, Math.max(0, (ev.clientY - r.top) / r.height))]);
    draw(canvas);
  });
  const end = () => { if (active) { save(active.canvas); active = null; } };
  addEventListener('pointerup', end);
  addEventListener('pointercancel', end);

  addEventListener('click', e => {
    const clear = e.target.closest('.sign [data-clear]');
    if (clear) {
      const canvas = clear.closest('.sign').querySelector('canvas');
      strokes.set(canvas, []);
      draw(canvas);
      save(canvas);
    }
    const insert = e.target.closest('button[data-insert]');
    if (insert) {
      const area = insert.closest('form').querySelector('textarea[name=body]');
      const at = area.selectionStart ?? area.value.length;
      area.setRangeText(insert.dataset.insert, at, area.selectionEnd ?? at, 'end');
      area.focus();
    }
  });

  // Ohne Unterschrift nicht abschicken (der Server prüft es ohnehin)
  addEventListener('submit', e => {
    const missing = [...e.target.querySelectorAll('.sign')].find(s => !s.closest('[data-needs-doc][hidden]') && !s.querySelector('input[type=hidden]').value);
    if (!missing) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    missing.classList.add('wanted');
    missing.scrollIntoView({block: 'center', behavior: 'smooth'});
  }, true);

  function choose(select) {
    const form = select.closest('form');
    form.querySelectorAll('.doc-text[data-for]').forEach(t => { t.hidden = t.dataset.for !== select.value; });
    form.querySelectorAll('[data-needs-doc]').forEach(box => {
      box.hidden = select.value === '';
      box.querySelectorAll('input, select, textarea, button').forEach(el => { el.disabled = select.value === ''; });
    });
  }
  addEventListener('change', e => { if (e.target.matches('select[data-doc-select]')) choose(e.target); });
  // Beim Einsetzen eines Fensters den Ausgangszustand herstellen
  new MutationObserver(() => document.querySelectorAll('select[data-doc-select]:not([data-ready])').forEach(s => { s.dataset.ready = ''; choose(s); }))
    .observe(document.documentElement, {childList: true, subtree: true});
  document.querySelectorAll('select[data-doc-select]').forEach(s => { s.dataset.ready = ''; choose(s); });
}
