// Mein Konto (pages/admin/konto.php): Passkey einrichten
{
  const form = document.getElementById('passkey-form'), err = form.querySelector('.error');
  if (window.PublicKeyCredential && isSecureContext) form.hidden = false; else document.getElementById('passkey-none').hidden = false;
  form.addEventListener('submit', async e => {
    e.preventDefault();
    err.hidden = true;
    try {
      await passkeyCreate('../passkey.php', form.dataset.token, form.label.value, {confirm: form.confirm.value});
      location.reload();
    } catch (e) {
      if (passkeyCancelled(e)) return;
      err.textContent = e.message;
      err.hidden = false;
    }
  });
}
