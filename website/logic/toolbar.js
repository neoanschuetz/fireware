// Werkzeugleiste der Explorer (Inventur, Mitglieder, Fahrzeuge): schwebt unten über der Seite und lässt sich einklappen.
// Eingeklappt oder offen gilt für alle Seiten und bleibt in diesem Browser gespeichert; ohne Speicher ist sie offen.
{
  const bar = document.querySelector('.toolbar');
  if (bar) {
    // Seiten mit eigener Leiste: Aktionen wie bei fw_toolbar() in .tools fassen, damit sie auf dem Handy in einer Zeile wischbar sind
    const loose = [...bar.children].filter(el => el.tagName === 'A');
    if (loose.length && !bar.querySelector(':scope>.tools')) {
      const tools = document.createElement('div');
      tools.className = 'tools';
      loose[0].before(tools);
      tools.append(...loose);
    }
    const fold = document.createElement('button');
    fold.type = 'button';
    fold.className = 'fold';
    fold.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
    const set = closed => {
      bar.classList.toggle('closed', closed);
      fold.setAttribute('aria-expanded', String(!closed));
      fold.title = closed ? 'Werkzeuge zeigen' : 'Werkzeuge einklappen';
      fold.setAttribute('aria-label', fold.title);
    };
    let closed = false;
    try { closed = localStorage.getItem('fw-toolbar') === 'zu'; } catch {}
    set(closed);
    fold.addEventListener('click', () => {
      set(!bar.classList.contains('closed'));
      try { localStorage.setItem('fw-toolbar', bar.classList.contains('closed') ? 'zu' : 'auf'); } catch {}
    });
    bar.append(fold);
    // Höhe der Leiste für style.css: auf dem Handy bekommt die Seite unten so viel Luft, dass nichts unter der Leiste verschwindet
    const height = () => { if (bar.offsetHeight) document.body.style.setProperty('--toolbar-h', bar.offsetHeight + 'px'); };
    height();
    if (window.ResizeObserver) new ResizeObserver(height).observe(bar);
    fold.addEventListener('click', height);
  }
}
