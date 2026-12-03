// Konto und Einstellungen: Kopieren-Knöpfe neben Link-Feldern und die Leiste links, die den Bereich im Blick hervorhebt
document.querySelectorAll('[data-copy]').forEach(btn => btn.addEventListener('click', async () => {
  const field = btn.parentElement.querySelector('input'), label = btn.querySelector('span'), text = label.textContent;
  try { await navigator.clipboard.writeText(field.value); } catch { field.select(); document.execCommand('copy'); }
  label.textContent = 'Kopiert';
  setTimeout(() => { label.textContent = text; }, 1600);
}));

{
  const links = [...document.querySelectorAll('.settings-nav a[href^="#"]')];
  const target = a => document.getElementById(a.hash.slice(1))?.closest('.panel');
  const panels = links.map(target);
  const mark = () => {
    let current = links[0];
    panels.forEach((p, i) => { if (p && p.getBoundingClientRect().top < 160) current = links[i]; });
    if (innerHeight + scrollY >= document.documentElement.scrollHeight - 4) current = links[links.length - 1];
    links.forEach(a => a.toggleAttribute('aria-current', a === current));
  };
  if (links.length) { addEventListener('scroll', mark, {passive: true}); mark(); }
}
