// Anmeldeseite (pages/login.php): Passkey-Anmeldung
// Passkey-Anmeldung nur zeigen, wo der Browser sie kann (HTTPS oder localhost)
const pk = document.getElementById('passkey'), pkError = document.getElementById('passkey-error');
if (window.PublicKeyCredential) pk.hidden = false;
pk.addEventListener('click', async () => {
  pkError.hidden = true;
  try {
    location.href = (await passkeyLogin('passkey.php', pk.dataset.token, {keep: document.getElementById('keep').checked})).next;
  } catch (e) {
    if (passkeyCancelled(e)) return;
    pkError.textContent = e.message;
    pkError.hidden = false;
  }
});
