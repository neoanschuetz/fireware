// Sortierspiel (pages/spiel/index.php): ein Gerät wird genannt, man tippt sich von oben bis zu seinem Fach. Die Daten kommen aus
// data-game (logic/sortierspiel.php, sp_content): nodes = Standorte {id, name, desc, parent, slot, area, photo}, items = Gerätenamen
// {name, in: [Fach-IDs]}, key. Jede Frage beginnt ganz oben (bei einem gewählten Standort bei seinen Unterpunkten, sonst bei den
// Standorten); hat ein Standort ein Foto, liegen seine Unterpunkte als Bereiche darauf. Wer in einen falschen Zweig tippt, liegt falsch.
// Gespielt werden alle Geräte in zufälliger Reihenfolge; der Stand liegt nach jeder Antwort im Browser (localStorage, je Spiel),
// so geht es nach Neuladen oder später weiter. Fehlt der Speicher (privates Fenster), läuft das Spiel ohne.
// Spielzeit zählt nur, solange eine Frage offen ist (je Frage höchstens 5 Minuten). Bei Spielen mit Code (game.ranking) kann man sich am
// Ende mit einem Namen in die Rangliste eintragen (POST an die Seite selbst, pages/spiel/index.php).
{
  const box = document.querySelector('[data-game]');
  const game = JSON.parse(box.dataset.game);
  const $ = sel => box.querySelector(sel);
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);

  const nodes = new Map(game.nodes.map(n => [n.id, n]));
  const kids = id => game.nodes.filter(n => n.parent === id);
  const roots = kids(null), TOP = roots.length === 1 ? roots[0].id : null;
  const path = id => { const out = []; for (let n = nodes.get(id); n; n = nodes.get(n.parent)) out.unshift(n); return out; };
  // Weg zum Fach, wie ihn der Spieler sieht (ohne den einen gewählten Standort, der ohnehin oben steht)
  const label = id => path(id).filter(n => n.id !== TOP).map(n => n.name).join(' › ') || nodes.get(id).name;
  const under = (id, slot) => path(slot).some(n => n.id === id);
  // Schwerpunkt eines Bereichs (wie gw_area_center): dort steht die Beschriftung
  const center = pts => {
    let a = 0, cx = 0, cy = 0;
    pts.forEach(([x0, y0], i) => { const [x1, y1] = pts[(i + 1) % pts.length], f = x0 * y1 - x1 * y0; a += f; cx += (x0 + x1) * f; cy += (y0 + y1) * f; });
    return Math.abs(a) < 1e-6 ? [pts.reduce((s, p) => s + p[0], 0) / pts.length, pts.reduce((s, p) => s + p[1], 0) / pts.length] : [cx / (3 * a), cy / (3 * a)];
  };
  const INFO = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>'; // Lucide „info“
  // Eine Ebene zeigen: Weg bis hier, Foto mit Bereichen (falls vorhanden), darunter alle Unterpunkte als Knöpfe (mit ihrem Foto);
  // liegen hier selbst Geräte und gibt es Unterpunkte, auch „direkt in …“
  function render(level) {
    const here = level === null ? null : nodes.get(level), list = kids(level);
    const crumbs = level === TOP ? '' : path(level).filter(n => n.id !== TOP).map(n => esc(n.name)).join(' › ');
    let html = `<p class="sp-path">${crumbs ? `<b>${crumbs}</b> › …` : esc(TOP !== null ? nodes.get(TOP).name : 'Wo fängst du an?')}</p>`;
    const onPhoto = list.filter(c => c.area);
    if (here?.photo) {
      html += `<div class="sp-board"><img src="${esc(here.photo)}" alt="Foto: ${esc(here.name)}"><svg class="areas" viewBox="0 0 100 100" preserveAspectRatio="none">`
        + onPhoto.filter(c => c.area.length > 1).map(c => `<a href="#" data-pick="${c.id}" aria-label="${esc(c.name)}"><polygon points="${c.area.map(p => p.join(',')).join(' ')}"/></a>`).join('') + '</svg>'
        + onPhoto.map(c => { const [x, y] = center(c.area); return c.area.length === 1
          ? `<button type="button" class="sp-pin" data-pick="${c.id}" style="left:${x}%;top:${y}%">${esc(c.name)}</button>`
          : `<span class="area-label" style="left:${x}%;top:${y}%"><b>${esc(c.name)}</b></span>`; }).join('') + '</div>';
    }
    // Je Unterpunkt eine Karte: Knopf mit Foto und Name, bei einer Beschreibung daneben ein (i), das sie im Fenster zeigt (info)
    const card = (c, inner, direct = false) => `<div class="sp-opt"><button type="button" data-pick="${c.id}"${direct ? ' data-direct' : ''}>${inner}</button>`
      + (c.desc && !direct ? `<button type="button" class="sp-i" data-info="${c.id}" aria-haspopup="dialog" aria-label="Beschreibung von ${esc(c.name)}">${INFO}</button>` : '') + '</div>';
    html += '<div class="sp-options">' + list.map(c => card(c, `${c.photo ? `<img src="${esc(c.photo)}" alt="" loading="lazy">` : ''}<span>${esc(c.name)}</span>`)).join('')
      + (here?.slot && list.length ? card(here, `<span>Direkt in „${esc(here.name)}“</span>`, true) : '') + '</div>';
    $('[data-slots]').innerHTML = html;
  }

  // Beschreibung eines Standorts im Fenster: Name, Foto (falls vorhanden), Text. Schließen mit ×, Esc oder Klick daneben
  const dialog = document.createElement('dialog');
  dialog.className = 'modal sp-info';
  dialog.innerHTML = '<header><h2></h2><button type="button" class="close" aria-label="Schließen">×</button></header><div class="content"></div>';
  document.body.append(dialog);
  dialog.querySelector('.close').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
  function showInfo(id) {
    const n = nodes.get(id);
    dialog.querySelector('h2').textContent = n.name;
    dialog.querySelector('.content').innerHTML = (n.photo ? `<img src="${esc(n.photo)}" alt="Foto: ${esc(n.name)}">` : '') + `<p>${esc(n.desc)}</p>`;
    dialog.showModal();
  }

  const KEY = 'sortierspiel:' + game.key, byName = new Map(game.items.map(i => [i.name, i]));
  const store = {
    get() { try { return JSON.parse(localStorage.getItem(KEY)); } catch { return null; } },
    set(v) { try { localStorage.setItem(KEY, JSON.stringify(v)); } catch {} },
    drop() { try { localStorage.removeItem(KEY); } catch {} },
  };
  const shuffle = a => { for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [a[i], a[j]] = [a[j], a[i]]; } return a; };
  // Stand: Reihenfolge (Namen), wie weit, wie viele richtig, die falschen [Name, [Fächer]], Spielzeit in ms
  let st = null, answered = false, timer = null, shown = 0;
  const clock = s => (s >= 3600 ? `${Math.floor(s / 3600)}:${String(Math.floor(s % 3600 / 60)).padStart(2, '0')}` : `${Math.floor(s / 60)}`) + ':' + String(s % 60).padStart(2, '0');
  const seconds = () => Math.max(1, Math.round((st.ms || 0) / 1000));
  // Ein gespeicherter Stand passt sich an die Inventur an: verschwundene Geräte fallen weg, neue kommen hinten dazu
  function restore() {
    const v = store.get();
    if (!v || !Array.isArray(v.order) || !Number.isInteger(v.pos) || !Array.isArray(v.wrong)) return null;
    const done = v.order.slice(0, v.pos).filter(n => byName.has(n)), rest = v.order.slice(v.pos).filter(n => byName.has(n));
    const fresh = shuffle(game.items.map(i => i.name).filter(n => !v.order.includes(n)));
    const out = {order: [...done, ...rest, ...fresh], pos: done.length, score: Math.min(+v.score || 0, done.length), wrong: v.wrong.filter(w => byName.has(w[0])), ms: Math.max(0, +v.ms || 0)};
    return out.pos > 0 && out.pos < out.order.length ? out : null;
  }
  const show = part => ['.sp-start', '.sp-play', '.sp-end'].forEach(s => $(s).hidden = s !== part);
  function begin(saved) {
    st = saved || {order: shuffle(game.items.map(i => i.name)), pos: 0, score: 0, wrong: [], ms: 0};
    store.set(st);
    show('.sp-play');
    ask();
  }
  function ask() {
    clearTimeout(timer);
    if (st.pos >= st.order.length) return end();
    answered = false;
    shown = performance.now();
    render(TOP);
    $('[data-item]').textContent = st.order[st.pos];
    $('[data-round]').textContent = `Gerät ${st.pos + 1} von ${st.order.length}`;
    $('[data-score]').textContent = `${st.score} richtig`;
    $('[data-say]').textContent = '';
    $('[data-next]').hidden = true;
    $('.sp-head').scrollIntoView({block: 'nearest'});
  }
  // Ein Tipp: richtiger Zweig mit weiteren Unterpunkten → eine Ebene tiefer; Fach erreicht → richtig; falscher Zweig → falsch
  function pick(el) {
    if (answered) return;
    const item = byName.get(st.order[st.pos]), id = +el.dataset.pick, direct = el.hasAttribute('data-direct');
    const fits = (oid, d) => d ? item.in.includes(oid) : item.in.some(t => under(oid, t));
    const ok = fits(id, direct);
    if (ok && !direct && kids(id).length) return render(id);
    answered = true;
    st.ms = (st.ms || 0) + Math.min(performance.now() - shown, 300000);
    for (const x of $('[data-slots]').querySelectorAll('[data-pick]')) {
      x.setAttribute('aria-disabled', 'true');
      if (fits(+x.dataset.pick, x.hasAttribute('data-direct'))) x.classList.add('right');
    }
    st.pos++;
    if (ok) {
      st.score++;
      $('[data-say]').textContent = 'Richtig!';
      timer = setTimeout(ask, 900);
    } else {
      $('[data-slots]').querySelectorAll(`[data-pick="${id}"]${direct ? '[data-direct]' : ':not([data-direct])'}`).forEach(x => x.classList.add('wrong'));
      const where = item.in.map(label);
      st.wrong.push([item.name, where]);
      $('[data-say]').textContent = `Leider nein. ${item.name} liegt ${where.length > 1 ? 'zum Beispiel ' : ''}in ${where[0]}.`;
      $('[data-next]').hidden = false;
      $('[data-next]').focus();
    }
    store.set(st); // gleich gespeichert: wer jetzt die Seite schließt, macht beim nächsten Gerät weiter
    $('[data-score]').textContent = `${st.score} richtig`;
  }
  function end() {
    store.drop();
    show('.sp-end');
    const n = st.order.length;
    $('[data-result]').textContent = `${st.score} von ${n} richtig in ${clock(seconds())}` + (st.score === n ? ' – alles gewusst!' : '.');
    const join = $('[data-join]');
    if (join) {
      join.hidden = false;
      join.querySelector('button').disabled = false;
      $('[data-join-error]').hidden = true;
      try { join.elements.name.value = localStorage.getItem('sortierspiel:name') || ''; } catch {}
      join.dataset.points = st.score;
      join.dataset.seconds = seconds();
    }
    $('[data-review]').innerHTML = st.wrong.map(([name, w]) => `<li><b>${esc(name)}</b><small>${esc(w.join(', '))}</small></li>`).join('');
  }
  // Rangliste (Start und Ende): Rang, Name, Punkte, Zeit; der eigene Eintrag hervorgehoben
  function ranking(list, me = '') {
    for (const sec of box.querySelectorAll('[data-ranking]')) {
      sec.hidden = !list?.length;
      sec.querySelector('ol').innerHTML = (list || []).map(r => `<li${me && r.name.toLocaleLowerCase('de') === me.toLocaleLowerCase('de') ? ' class="me"' : ''}><b>${esc(r.name)}</b>`
        + `<span>${r.points} Punkt${r.points === 1 ? '' : 'e'} · ${clock(r.seconds)}${r.plays > 1 ? ` · ${r.plays} Spiele` : ''}</span></li>`).join('');
    }
  }
  ranking(game.ranking);
  $('[data-join]')?.addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.currentTarget, err = $('[data-join-error]'), body = new FormData();
    body.set('name', form.elements.name.value);
    body.set('points', form.dataset.points);
    body.set('seconds', form.dataset.seconds);
    form.querySelector('button').disabled = true;
    try {
      const res = await fetch(location.href, {method: 'POST', body}), data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Das hat nicht geklappt.');
      try { localStorage.setItem('sortierspiel:name', data.me); } catch {}
      form.hidden = true;
      ranking(data.list, data.me);
    } catch (x) {
      Object.assign(err, {hidden: false, textContent: x instanceof TypeError || x instanceof SyntaxError || !x.message ? 'Das hat nicht geklappt. Bitte noch einmal.' : x.message});
      form.querySelector('button').disabled = false;
    }
  });
  // Start: gibt es einen angefangenen Stand, geht es dort weiter; „Neu beginnen“ verwirft ihn
  const saved = restore();
  if (saved) {
    Object.assign($('[data-saved]'), {hidden: false, textContent: `Angefangen: ${saved.pos} von ${saved.order.length} Geräten, ${saved.score} richtig.`});
    $('[data-resume]').hidden = false;
    $('.sp-start [data-go]').textContent = 'Neu beginnen';
    $('.sp-start [data-go]').className = 'ghost';
  }
  $('[data-resume]').addEventListener('click', () => begin(restore()));
  $('[data-slots]').addEventListener('click', e => {
    const info = e.target.closest('[data-info]');
    if (info) { showInfo(+info.dataset.info); return; }
    const b = e.target.closest('[data-pick]');
    if (b) { e.preventDefault(); pick(b); }
  });
  $('[data-next]').addEventListener('click', ask);
  box.querySelectorAll('[data-go]').forEach(b => b.addEventListener('click', () => begin(null)));
}
