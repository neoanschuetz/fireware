<?php
// Anmeldung in zwei Schritten: Passwort, dann Code (Authenticator-App oder E-Mail). Oder direkt per Passkey.
require __DIR__ . '/../auth.php';
$error = null;
$done = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $step = $_POST['step'] ?? 'password';
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($step === 'mail') $done = auth_send_code() ? 'Ein neuer Code ist unterwegs.' : 'Die E-Mail ließ sich nicht senden.';
    elseif ($step === 'code') $error = auth_second((string) ($_POST['code'] ?? ''), ($_POST['by'] ?? '') === 'mail');
    elseif ($step === 'cancel') unset($_SESSION['pending']);
    else {
        $error = auth_login(trim((string) ($_POST['email'] ?? '')), (string) ($_POST['password'] ?? ''), !empty($_POST['keep']));
    }
    if (auth_user() !== null) { header('Location: ' . auth_next('admin/'), true, 303); exit; }
    if ($error) http_response_code(401);
} elseif (auth_user() !== null) {
    header('Location: ' . auth_next('admin/'), true, 303);
    exit;
}
$pending = auth_pending();
// Mit eingerichteter App gilt deren Code; per Knopf kann man sich stattdessen einen per E-Mail schicken lassen
$byMail = $pending && (!$pending['totp_secret'] || isset($_SESSION['mailcode']));
$title = 'Anmelden';
require __DIR__ . '/../header.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($done): ?><p class="done" role="status"><?= $h($done) ?></p><?php endif ?>
<?php if ($pending): ?>
<form class="form" method="post">
  <?= $token ?><input type="hidden" name="step" value="code"><input type="hidden" name="by" value="<?= $byMail ? 'mail' : 'app' ?>">
  <p><?= $byMail ? 'Wir haben dir einen Code an <strong>' . $h($pending['email']) . '</strong> geschickt.' : 'Bitte den Code aus deiner Authenticator-App eingeben.' ?></p>
  <label>Code<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
  <p><button type="submit" class="cta">Bestätigen</button></p>
</form>
<form class="actions" method="post">
  <?= $token ?>
  <button type="submit" name="step" value="mail" class="link"><?= $byMail ? 'Code noch einmal schicken' : 'Stattdessen Code per E-Mail' ?></button>
  <button type="submit" name="step" value="cancel" class="link">Abbrechen</button>
</form>
<?php else: ?>
<form class="form" method="post">
  <?= $token ?>
  <label>E-Mail<input name="email" type="email" autocomplete="username webauthn" required value="<?= $h((string) ($_POST['email'] ?? '')) ?>"></label>
  <label>Passwort<input name="password" type="password" autocomplete="current-password" required></label>
  <label class="check"><input type="checkbox" name="keep" value="1" id="keep"<?= !empty($_POST['keep']) ? ' checked' : '' ?>> <?= AUTH_KEEP_DAYS ?> Tage angemeldet bleiben <span class="muted">(nur auf eigenen Geräten)</span></label>
  <p class="actions"><button type="submit" class="cta">Weiter</button><button type="button" class="ghost" id="passkey" hidden>Mit Passkey anmelden</button></p>
  <p class="error" role="alert" id="passkey-error" hidden></p>
  <p><a href="passwort-vergessen.php">Passwort vergessen?</a></p>
</form>
<script src="logic/passkey.js"></script>
<script>
// Passkey-Anmeldung nur zeigen, wo der Browser sie kann (HTTPS oder localhost)
const pk = document.getElementById('passkey'), pkError = document.getElementById('passkey-error');
if (window.PublicKeyCredential) pk.hidden = false;
pk.addEventListener('click', async () => {
  pkError.hidden = true;
  try {
    location.href = (await passkeyLogin('passkey.php', <?= json_encode(auth_token()) ?>, {keep: document.getElementById('keep').checked})).next;
  } catch (e) {
    if (passkeyCancelled(e)) return;
    pkError.textContent = e.message;
    pkError.hidden = false;
  }
});
</script>
<?php endif ?>
<?php require __DIR__ . '/../footer.php'; ?>
