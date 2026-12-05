// QR-Etiketten (pages/admin/geraete/codes.php): gewählte Standorte
document.getElementById('places').addEventListener('submit', e => {
  const picked = [...document.getElementById('place-list').selectedOptions].map(o => o.value);
  e.target.orte.value = picked.includes('alle') ? 'alle' : picked.join(',');
});
