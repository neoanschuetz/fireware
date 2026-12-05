// Kassenprüfung (pages/admin/kasse/pruefung.php): Zählprotokoll
// Zählprotokoll: Summe aus Stückelung, Vergleich mit dem Soll
document.querySelectorAll('.denoms').forEach(box => {
  const out = box.querySelector('.sum strong'), soll = +box.dataset.soll;
  const eur = c => (c / 100).toLocaleString('de-DE', {style: 'currency', currency: 'EUR'});
  const upd = () => {
    const c = [...box.querySelectorAll('input')].reduce((s, i) => s + (+i.dataset.d) * (parseInt(i.value) || 0), 0);
    out.textContent = eur(c) + (c === soll ? ' · stimmt' : ' · Differenz ' + eur(c - soll));
    out.className = c === soll ? '' : 'ks-warn';
  };
  box.addEventListener('input', upd);
  upd();
});
