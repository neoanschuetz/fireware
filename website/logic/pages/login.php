<?php
// Anmeldung in zwei Schritten: Passwort, dann Code (Authenticator-App oder E-Mail). Oder direkt per Passkey.
require __DIR__ . '/../auth.php';
$error = null;
$done = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $step = $_POST['step'] ?? 'password';
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($step === 'mail') {
        if (auth_pending()['totp_secret'] ?? null) $error = 'Mit eingerichteter Authenticator-App gilt nur deren Code.';
        else $done = auth_send_code() ? 'Ein neuer Code ist unterwegs.' : 'Die E-Mail ließ sich nicht senden.';
    }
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
} elseif (!isset($_GET['konto']) && !auth_pending() && auth_device(is_string($_COOKIE[AUTH_DEVICE_COOKIE] ?? null) ? $_COOKIE[AUTH_DEVICE_COOKIE] : null)) {
    // Gerät mit Gerätekonto (Cookie aus admin/geraet.php): gleich zur PIN; ?konto zeigt die normale Anmeldung
    header('Location: admin/geraet.php' . (isset($_GET['abgemeldet']) ? '?abgemeldet' : ''), true, 303);
    exit;
}
$pending = auth_pending();
// Mit eingerichteter App gilt deren Code; per Knopf kann man sich stattdessen einen per E-Mail schicken lassen
$byMail = $pending && !$pending['totp_secret']; // mit App nur deren Code (auth_send_code)
$title = 'Anmelden';
require __DIR__ . '/../header.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($done): ?><p class="done" role="status"><?= $h($done) ?></p><?php endif ?>
<?php if ($pending): ?>
<?php if (isset($_GET['neu']) && !$error && !$done && !$byMail): ?><p class="done" role="status">Dein neues Passwort ist gesetzt. Zum Anmelden fehlt noch der Code aus deiner Authenticator-App.</p><?php endif ?>
<form class="form" method="post">
  <?= $token ?><input type="hidden" name="step" value="code"><input type="hidden" name="by" value="<?= $byMail ? 'mail' : 'app' ?>">
  <p><?= $byMail ? 'Wir haben dir einen Code an <strong>' . $h($pending['email']) . '</strong> geschickt.' : 'Bitte den Code aus deiner Authenticator-App eingeben.' ?></p>
  <label>Code<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
  <p><button type="submit" class="cta">Bestätigen</button></p>
</form>
<form class="actions" method="post">
  <?= $token ?>
<?php if ($byMail): ?>  <button type="submit" name="step" value="mail" class="link">Code noch einmal schicken</button>
<?php endif ?>
  <button type="submit" name="step" value="cancel" class="link">Abbrechen</button>
</form>
<?php if (!$byMail): ?><p class="muted">Handy mit der App verloren? Der Admin kann die Authenticator-App unter Admin › Benutzer zurücksetzen; danach kommt der Code per E-Mail.</p><?php endif ?>
<?php else: ?>
<form class="form" method="post">
  <?= $token ?>
  <label>E-Mail<input name="email" type="email" autocomplete="username webauthn" required value="<?= $h((string) ($_POST['email'] ?? '')) ?>"></label>
  <label>Passwort<input name="password" type="password" autocomplete="current-password" required></label>
  <label class="check"><input type="checkbox" name="keep" value="1" id="keep"<?= !empty($_POST['keep']) ? ' checked' : '' ?>> <?= AUTH_KEEP_DAYS ?> Tage angemeldet bleiben <span class="muted">(nur auf eigenen Geräten)</span></label>
  <p class="actions"><button type="submit" class="cta">Weiter</button><button type="button" class="ghost" id="passkey" data-token="<?= $h(auth_token()) ?>" hidden>Mit Passkey anmelden</button></p>
  <p class="error" role="alert" id="passkey-error" hidden></p>
  <p><a href="passwort-vergessen.php">Passwort vergessen?</a></p>
</form>
<script src="logic/passkey.js"></script>
<script src="<?= $base ?>logic/anmelden.js?v=<?= @filemtime(__DIR__ . '/../anmelden.js') ?: 1 ?>"></script>
<?php endif ?>
<?php require __DIR__ . '/../footer.php'; ?>
