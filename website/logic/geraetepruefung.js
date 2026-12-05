// Geräteprüfung (pages/admin/geraete/pruefung.php)
// „Alle offenen Punkte in Ordnung“: füllt nur Punkte ohne Auswahl, schon gewählte bleiben
document.querySelector('[data-all-ok]')?.addEventListener('click', () => {
  for (const p of document.querySelectorAll('.point')) if (!p.querySelector('input:checked')) p.querySelector('input[value=ok]').checked = true;
  document.querySelector('.points').dispatchEvent(new Event('change'));
});
// Ergebnis vorschlagen: alles in Ordnung = bestanden, sonst mit Mängeln (nicht bestanden wählt man selbst)
document.querySelector('.points')?.addEventListener('change', () => {
  const states = [...document.querySelectorAll('.point')].map(p => p.querySelector('input:checked')?.value);
  const result = document.querySelector('[name=result]');
  if (states.every(Boolean) && result.value !== 'nicht_bestanden') result.value = states.includes('nok') ? 'mangel' : 'bestanden';
});
