// Explorer der Inventur (pages/admin/geraete/liste.php)
// Auf Foto einzeichnen: je Standort darin ein Vieleck oder ein Punkt auf dem Foto, in Prozent des Fotos (Punkt = eine Ecke).
// Neuer Bereich: Ecken nacheinander antippen, schließen über die erste Ecke; neuer Punkt: einmal antippen. Bestehender: Ecken ziehen,
// die Punkte auf den Kanten fügen eine Ecke ein, doppelt tippen löscht eine, die Fläche bzw. den Punkt ziehen verschiebt alles.
{
  const button = document.getElementById('arrange'), board = document.querySelector('.board'), panel = document.querySelector('.area-editor');
  const data = document.getElementById('area-data');
  if (button && board && panel && data) {
    const NS = 'http://www.w3.org/2000/svg', svg = board.querySelector('svg.areas'), hint = panel.querySelector('.hint');
    const places = JSON.parse(data.textContent), changed = {};
    let editing = false, sel = null, drawing = null, drag = null, cursor = null, lastTap = {i: -1, t: 0}, mode = 'area';
    const place = () => places.find(p => p.id === sel);
    const round = n => Math.round(Math.min(100, Math.max(0, n)) * 100) / 100;
    const at = e => { const r = board.getBoundingClientRect(); return [round((e.clientX - r.left) / r.width * 100), round((e.clientY - r.top) / r.height * 100)]; };
    const points = list => list.map(p => p.join(',')).join(' ');
    const center = list => {
      let a = 0, x = 0, y = 0;
      list.forEach(([x0, y0], i) => { const [x1, y1] = list[(i + 1) % list.length], f = x0 * y1 - x1 * y0; a += f; x += (x0 + x1) * f; y += (y0 + y1) * f; });
      return Math.abs(a) < 1e-6 ? [list.reduce((s, p) => s + p[0], 0) / list.length, list.reduce((s, p) => s + p[1], 0) / list.length] : [x / (3 * a), y / (3 * a)];
    };
    const handle = ([x, y], kind, i) => {
      const el = document.createElement('span');
      el.className = 'handle ' + kind;
      el.dataset.i = i;
      el.style.left = x + '%'; el.style.top = y + '%';
      board.append(el);
    };

    const render = () => {
      for (const p of places) {
        let a = svg.querySelector(`a[data-id="${p.id}"]`), label = board.querySelector(`.area-label[data-id="${p.id}"]`), pin = board.querySelector(`.pin[data-id="${p.id}"]`);
        const area = p.id === sel && drawing ? null : p.area, single = area?.length === 1;
        if (!area || single) { a?.remove(); label?.remove(); }
        if (!single) pin?.remove();
        if (!area) continue;
        if (single) {
          if (!pin) {
            pin = document.createElement('a');
            pin.className = 'pin';
            pin.dataset.id = p.id;
            pin.href = 'liste.php?ort=' + p.id;
            pin.append(document.createElement('b'));
            pin.firstChild.textContent = p.name;
            board.append(pin);
          }
          pin.style.left = area[0][0] + '%'; pin.style.top = area[0][1] + '%';
          pin.classList.toggle('selected', editing && p.id === sel);
          continue;
        }
        if (!a) {
          a = document.createElementNS(NS, 'a');
          a.setAttribute('class', 'area');
          a.setAttribute('href', 'liste.php?ort=' + p.id);
          a.dataset.id = p.id;
          a.append(document.createElementNS(NS, 'polygon'));
          svg.append(a);
        }
        if (!label) {
          label = document.createElement('span');
          label.className = 'area-label';
          label.dataset.id = p.id;
          label.append(document.createElement('b'));
          label.firstChild.textContent = p.name;
          board.append(label);
        }
        a.firstChild.setAttribute('points', points(area));
        a.classList.toggle('selected', editing && p.id === sel);
        const [x, y] = center(area);
        label.style.left = x + '%'; label.style.top = y + '%';
      }
      board.querySelectorAll('.handle').forEach(el => el.remove());
      let draft = svg.querySelector('.draft');
      if (drawing) {
        if (!draft) { draft = document.createElementNS(NS, 'polyline'); draft.setAttribute('class', 'draft'); svg.append(draft); }
        draft.setAttribute('points', points(cursor ? [...drawing, cursor] : drawing));
        drawing.forEach((p, i) => handle(p, i === 0 && drawing.length >= 3 ? 'vertex first' : 'vertex', i));
      } else {
        draft?.remove();
        const area = editing && place()?.area;
        if (area) area.forEach((p, i) => {
          const q = area[(i + 1) % area.length];
          handle(p, 'vertex', i);
          if (area.length > 1) handle([(p[0] + q[0]) / 2, (p[1] + q[1]) / 2], 'mid', i);
        });
      }
      panel.querySelectorAll('.area-places button').forEach(b => {
        const p = places.find(p => p.id === +b.dataset.id);
        b.setAttribute('aria-pressed', String(p.id === sel));
        b.classList.toggle('set', !!p.area);
      });
      const name = place()?.name;
      hint.textContent = !sel ? 'Standort wählen, dann als Bereich (Ecken nacheinander antippen) oder als Punkt auf dem Foto einzeichnen.'
        : drawing && mode === 'point' ? `Die Stelle antippen, an der „${name}“ liegt.`
        : drawing ? `Ecken von „${name}“ nacheinander antippen. Zum Schließen die erste Ecke antippen.`
        : place().area.length === 1 ? `„${name}“: den Punkt ziehen, um ihn zu versetzen.`
        : `„${name}“: Ecken ziehen, die kleinen Punkte auf den Kanten fügen eine Ecke ein, doppelt tippen löscht eine. Die Fläche ziehen verschiebt den Bereich.`;
      panel.querySelector('.modes').hidden = !drawing;
      panel.querySelectorAll('[data-mode]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.mode === mode)));
      panel.querySelector('[data-do="finish"]').hidden = !drawing || mode === 'point';
      panel.querySelector('[data-do="finish"]').disabled = !drawing || drawing.length < 3;
      panel.querySelector('[data-do="redraw"]').hidden = !sel || !!drawing || !place().area;
      panel.querySelector('[data-do="remove"]').hidden = !sel || !!drawing || !place().area;
    };
    const touch = p => { changed[p.id] = p.area; };
    const select = id => { sel = id; drawing = place().area ? null : []; cursor = null; render(); };
    const finish = () => {
      if (!drawing || (drawing.length < 3 && !(mode === 'point' && drawing.length === 1))) return;
      const p = place();
      p.area = drawing; drawing = null; cursor = null;
      touch(p); render();
    };

    button.addEventListener('click', async e => {
      e.preventDefault();
      if (!editing) {
        editing = true;
        board.classList.add('editing');
        panel.hidden = false;
        button.querySelector('span').textContent = 'Bereiche speichern';
        return render();
      }
      if (drawing && drawing.length >= 3) finish();
      if (!Object.keys(changed).length) return location.reload();
      const form = document.getElementById('layout-form');
      form.layout.value = JSON.stringify(changed);
      const r = await fetch(form.getAttribute('action'), {method: 'POST', body: new FormData(form)}).catch(() => null);
      if (r?.ok) { for (const k in changed) delete changed[k]; location.reload(); }
      else hint.textContent = 'Speichern hat nicht geklappt. Bitte noch einmal versuchen.';
    });
    panel.addEventListener('click', e => {
      const b = e.target.closest('button');
      if (!b) return;
      if (b.dataset.id) return select(+b.dataset.id);
      if (b.dataset.mode) { mode = b.dataset.mode; if (drawing) drawing = []; cursor = null; return render(); }
      const p = place();
      if (b.dataset.do === 'finish') finish();
      if (b.dataset.do === 'redraw') { drawing = []; render(); }
      if (b.dataset.do === 'remove') { p.area = null; touch(p); sel = null; drawing = null; render(); }
      if (b.dataset.do === 'cancel') { for (const k in changed) delete changed[k]; location.reload(); }
    });
    board.addEventListener('click', e => { if (editing) e.preventDefault(); });
    board.addEventListener('pointerdown', e => {
      if (!editing) return;
      e.preventDefault();
      const h = e.target.closest('.handle'), a = e.target.closest('a.area, a.pin'), pos = at(e);
      if (drawing && mode === 'point') { drawing = [pos]; return finish(); }
      if (drawing) {
        if (h && +h.dataset.i === 0 && drawing.length >= 3) return finish();
        drawing.push(pos);
        return render();
      }
      const area = place()?.area;
      if (h && h.classList.contains('mid')) { area.splice(+h.dataset.i + 1, 0, pos); drag = {i: +h.dataset.i + 1}; touch(place()); }
      else if (h) {
        const i = +h.dataset.i;
        if (lastTap.i === i && e.timeStamp - lastTap.t < 400 && area.length > 3) {
          area.splice(i, 1); touch(place()); lastTap = {i: -1, t: 0};
          return render();
        }
        lastTap = {i, t: e.timeStamp};
        drag = {i};
      } else if (a && +a.dataset.id === sel) drag = {from: pos, start: area.map(p => [...p])};
      else if (a) return select(+a.dataset.id);
      else return;
      board.setPointerCapture(e.pointerId);
      render();
    });
    board.addEventListener('pointermove', e => {
      if (drawing && editing && mode === 'area') { cursor = at(e); return render(); }
      if (!drag) return;
      const p = place(), pos = at(e);
      if (drag.from) {
        const xs = drag.start.map(q => q[0]), ys = drag.start.map(q => q[1]);
        const dx = Math.max(-Math.min(...xs), Math.min(100 - Math.max(...xs), pos[0] - drag.from[0]));
        const dy = Math.max(-Math.min(...ys), Math.min(100 - Math.max(...ys), pos[1] - drag.from[1]));
        p.area = drag.start.map(([x, y]) => [round(x + dx), round(y + dy)]);
      } else p.area[drag.i] = pos;
      touch(p);
      render();
    });
    board.addEventListener('pointerup', () => { drag = null; });
    board.addEventListener('pointerleave', () => { if (drawing) { cursor = null; render(); } });
    document.addEventListener('keydown', e => {
      if (!editing) return;
      if (e.key === 'Enter' && drawing) { e.preventDefault(); finish(); }
      if (e.key === 'Escape' && drawing) { drawing = place().area ? null : []; cursor = null; render(); }
    });
    addEventListener('beforeunload', e => { if (Object.keys(changed).length) e.preventDefault(); });
  }
}
