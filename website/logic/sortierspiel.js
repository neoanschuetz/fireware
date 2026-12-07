// Sortierspiel (pages/spiel/index.php): ein Gerät wird genannt, man tippt sein Fach an. Die Daten kommen aus data-game
// (logic/sortierspiel.php, sp_content): slots = Fächer {id, place, group, name}, items = Gerätenamen {name, in: [Fach-IDs]}, rounds.
{
  const box = document.querySelector('[data-game]');
  const game = JSON.parse(box.dataset.game);
  const $ = sel => box.querySelector(sel);
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);

  // Fächer einmal aufbauen: je Standort (bei mehreren) eine Überschrift, je Seite/Bereich eine Zeile Knöpfe
  const places = [...new Set(game.slots.map(s => s.place))];
  $('[data-slots]').innerHTML = places.map(p => {
    const mine = game.slots.filter(s => s.place === p), groups = [...new Set(mine.map(s => s.group))];
    return `<section>${places.length > 1 ? `<h3>${esc(p)}</h3>` : ''}${groups.map(g => `<div class="sp-group">${g ? `<p>${esc(g)}</p>` : ''}<div>`
      + mine.filter(s => s.group === g).map(s => `<button type="button" data-slot="${s.id}">${esc(s.name)}</button>`).join('') + '</div></div>').join('')}</section>`;
  }).join('');
  const buttons = [...box.querySelectorAll('[data-slot]')];
  const label = s => [places.length > 1 ? s.place : '', s.group, s.name].filter(Boolean).join(' › ');

  let queue = [], round = 0, score = 0, wrong = [], answered = false, timer = null;
  const show = part => ['.sp-start', '.sp-play', '.sp-end'].forEach(s => $(s).hidden = s !== part);
  function start() {
    queue = [...game.items];
    for (let i = queue.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [queue[i], queue[j]] = [queue[j], queue[i]]; }
    queue = queue.slice(0, game.rounds);
    round = score = 0;
    wrong = [];
    show('.sp-play');
    ask();
  }
  function ask() {
    clearTimeout(timer);
    if (round >= queue.length) return end();
    answered = false;
    for (const b of buttons) { b.className = ''; b.disabled = false; }
    $('[data-item]').textContent = queue[round].name;
    $('[data-round]').textContent = `Runde ${round + 1} von ${queue.length}`;
    $('[data-score]').textContent = `${score} richtig`;
    $('[data-say]').textContent = '';
    $('[data-next]').hidden = true;
    $('.sp-head').scrollIntoView({block: 'nearest'});
  }
  function pick(b) {
    if (answered) return;
    answered = true;
    const item = queue[round], id = +b.dataset.slot, ok = item.in.includes(id);
    for (const x of buttons) { x.disabled = true; if (item.in.includes(+x.dataset.slot)) x.className = 'right'; }
    if (ok) {
      score++;
      $('[data-say]').textContent = 'Richtig!';
      timer = setTimeout(() => { round++; ask(); }, 900);
    } else {
      b.className = 'wrong';
      const where = game.slots.filter(s => item.in.includes(s.id)).map(label);
      wrong.push([item.name, where]);
      $('[data-say]').textContent = `Leider nein. ${item.name} liegt ${where.length > 1 ? 'zum Beispiel ' : ''}in ${where[0]}.`;
      $('[data-next]').hidden = false;
      $('[data-next]').focus();
    }
    $('[data-score]').textContent = `${score} richtig`;
  }
  function end() {
    show('.sp-end');
    $('[data-result]').textContent = `${score} von ${queue.length} richtig` + (score === queue.length ? ' – alles gewusst!' : '.');
    $('[data-review]').innerHTML = wrong.map(([n, w]) => `<li><b>${esc(n)}</b><small>${esc(w.join(', '))}</small></li>`).join('');
  }
  $('[data-slots]').addEventListener('click', e => { const b = e.target.closest('[data-slot]'); if (b) pick(b); });
  $('[data-next]').addEventListener('click', () => { round++; ask(); });
  box.querySelectorAll('[data-go]').forEach(b => b.addEventListener('click', start));
}
