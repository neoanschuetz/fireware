// Auswahllisten ([data-pick]: Standorte, einzelne Geräte): Filter beim Tippen, Zahl der gewählten in der Überschrift.
// Über das Dokument verteilt, damit es auch im Fenster (dialog.js) wirkt, das keine Seitenskripte ausführt.
{
  const count = pick => {
    const out = pick.querySelector('[data-pick-count]');
    if (!out) return;
    const n = pick.querySelectorAll('.pick-list input:checked').length;
    out.textContent = n ? `· ${n} gewählt` : '';
  };
  const all = () => document.querySelectorAll('[data-pick]').forEach(count);
  document.addEventListener('input', e => {
    const filter = e.target.closest('[data-pick-filter]');
    if (!filter) return;
    const term = filter.value.trim().toLowerCase();
    for (const l of filter.closest('[data-pick]').querySelectorAll('.pick-list label')) l.hidden = term !== '' && !l.textContent.toLowerCase().includes(term);
  });
  document.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.closest('[data-pick-filter]')) e.preventDefault(); });
  document.addEventListener('change', e => { const pick = e.target.closest('[data-pick]'); if (pick) count(pick); });
  document.addEventListener('fw-dialog', all);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', all); else all();
}
