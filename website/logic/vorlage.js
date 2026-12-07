// Prüfvorlage bearbeiten (pages/admin/geraete/vorlagen.php): Vorschau der Prüfpunkte beim Tippen, nach denselben Regeln wie gw_points()
{
  const area = document.querySelector('[data-points]'), list = document.querySelector('[data-preview]');
  const esc = s => s.replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
  const render = () => {
    const out = [];
    for (let line of area.value.split(/\r?\n/)) {
      line = line.trim();
      if (!line) continue;
      const head = line.match(/^#+\s+(.+)$/);
      if (head) { out.push(`<li class="head"><strong>${esc(head[1].replaceAll('**', '').trim())}</strong></li>`); continue; }
      if (/^(?:[-*+]|\d+[.)])(?:\s*\[[ xX]\])?$/.test(line)) continue;
      line = line.replace(/^(?:[-*+]|\d+[.)])\s+(?:\[[ xX]\]\s+)?/, '');
      let hint = '';
      const m = line.match(/^(.*?\S)\s*(?:\*([^*]+)\*|_([^_]+)_)$/);
      if (m) { line = m[1]; hint = m[2] ?? m[3]; }
      else if (line.includes('|')) { const cells = line.split('|').map(c => c.trim()); line = cells.shift(); hint = cells.filter(c => c && !/^(?:n\.?\s*)?i\.?\s*o\.?(?:\s*\/\s*(?:n\.?\s*)?i\.?\s*o\.?)?$/i.test(c)).join(' · '); }
      line = line.replaceAll('**', '').trim();
      if (line) out.push(`<li><span>${esc(line)}</span>${hint.trim() ? `<small>${esc(hint.trim())}</small>` : ''}</li>`);
    }
    list.innerHTML = out.join('') || '<li class="muted">Noch keine Prüfpunkte.</li>';
  };
  area?.addEventListener('input', render);
}
