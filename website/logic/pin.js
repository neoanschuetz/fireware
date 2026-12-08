// PIN-Anmeldung eines Gerätekontos (pages/admin/geraet.php): Ziffernblock zum Antippen statt Tastatur, Punkte statt Feld,
// bei 6 Ziffern wird abgeschickt. Ohne JavaScript bleibt das normale Eingabefeld.
{
  const form = document.querySelector('[data-pin]');
  if (form) {
    const field = form.querySelector('[data-pin-field]'), dots = [...form.querySelectorAll('[data-pin-dots] i')];
    form.querySelector('[data-pin-pad]').hidden = false;
    form.querySelector('[data-pin-dots]').hidden = false;
    form.classList.add('pad');
    field.value = '';
    field.readOnly = true; // keine Bildschirmtastatur über dem Ziffernblock; Tasten einer echten Tastatur gehen weiter (keydown unten)
    field.blur();
    const show = () => dots.forEach((d, i) => d.classList.toggle('on', i < field.value.length));
    const type = digit => {
      if (field.value.length >= 6) return;
      field.value += digit;
      show();
      if (field.value.length === 6) setTimeout(() => form.requestSubmit(), 120);
    };
    form.addEventListener('click', e => {
      const b = e.target.closest('button[type=button]');
      if (!b) return;
      if (b.dataset.digit) type(b.dataset.digit);
      else if (b.hasAttribute('data-back')) { field.value = field.value.slice(0, -1); show(); }
      else if (b.hasAttribute('data-clear')) { field.value = ''; show(); }
    });
    addEventListener('keydown', e => {
      if (/^\d$/.test(e.key)) { e.preventDefault(); type(e.key); }
      else if (e.key === 'Backspace') { e.preventDefault(); field.value = field.value.slice(0, -1); show(); }
    });
  }
}
