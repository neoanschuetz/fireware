<?php
// Das eigene Konto: Passwort ändern, Authenticator-App für den zweiten Faktor einrichten, Passkeys verwalten.
// Ohne App kommt der Code für den zweiten Schritt per E-Mail; ein Passkey ersetzt Passwort und Code.
require __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../qr.php';
$user = auth_require('../login.php');
$db = db();
$q = $db->prepare('SELECT password_hash, totp_secret FROM users WHERE id = ?');
$q->execute([$user['id']]);
$me = $q->fetch();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $done = null;
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($action === 'password') {
        $new = (string) ($_POST['new'] ?? '');
        if (!password_verify((string) ($_POST['current'] ?? ''), $me['password_hash'])) $error = 'Das bisherige Passwort stimmt nicht.';
        elseif ($new !== ($_POST['repeat'] ?? '')) $error = 'Die beiden neuen Passwörter sind nicht gleich.';
        elseif ($weak = auth_password_problem($new, $user['email'])) $error = $weak;
        else {
            $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            $done = 'Das Passwort ist geändert.';
        }
    } elseif ($action === 'totp') {
        $secret = (string) ($_SESSION['totp_setup'] ?? '');
        $step = $secret ? totp_verify($secret, preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''))) : null;
        if ($step === null) $error = 'Der Code stimmt nicht. Bitte den aktuellen Code aus der App eingeben.';
        else {
            $db->prepare('UPDATE users SET totp_secret = ?, totp_last = ? WHERE id = ?')->execute([$secret, $step, $user['id']]);
            unset($_SESSION['totp_setup']);
            $done = 'Die Authenticator-App ist eingerichtet. Ab jetzt gilt bei der Anmeldung ihr Code.';
        }
    } elseif ($action === 'totp-off') {
        $db->prepare('UPDATE users SET totp_secret = NULL, totp_last = 0 WHERE id = ?')->execute([$user['id']]);
        $done = 'Die Authenticator-App ist entfernt. Der Code kommt jetzt wieder per E-Mail.';
    } elseif ($action === 'passkey-delete') {
        $db->prepare('DELETE FROM passkeys WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['id'] ?? 0), $user['id']]);
        $done = 'Der Passkey ist entfernt.';
    }
    if ($done) { $_SESSION['flash'] = $done; header('Location: konto.php', true, 303); exit; }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
if (!$me['totp_secret']) $_SESSION['totp_setup'] ??= totp_new_secret();
$q = $db->prepare('SELECT id, label, created_at, last_used FROM passkeys WHERE user_id = ? ORDER BY created_at');
$q->execute([$user['id']]);
$passkeys = $q->fetchAll();
$title = 'Mein Konto';
require __DIR__ . '/../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<dl class="data">
  <dt>Name</dt><dd><?= $h($user['name'] ?: '–') ?></dd>
  <dt>E-Mail</dt><dd><?= $h($user['email']) ?></dd>
  <dt>Funktion</dt><dd><?= $h($user['role']) ?></dd>
</dl>

<h2>Zweiter Faktor</h2>
<p>Nach dem Passwort fragt die Anmeldung immer einen Code ab. <?= $me['totp_secret'] ? 'Er kommt aus deiner Authenticator-App.' : 'Er kommt per E-Mail, außer du richtest hier eine Authenticator-App ein.' ?></p>
<?php if ($me['totp_secret']): ?>
<form method="post" onsubmit="return confirm('Authenticator-App wirklich entfernen? Der Code kommt dann per E-Mail.')">
  <?= $token ?><button type="submit" name="action" value="totp-off" class="ghost">Authenticator-App entfernen</button>
</form>
<?php else: ?>
<?php $uri = 'otpauth://totp/' . rawurlencode('FF Mariakirchen:' . $user['email']) . '?secret=' . $_SESSION['totp_setup'] . '&issuer=' . rawurlencode('FF Mariakirchen') ?>
<details class="setup"<?= $error && ($_POST['action'] ?? '') === 'totp' ? ' open' : '' ?>>
  <summary>Authenticator-App einrichten</summary>
  <p>In der App (z. B. Google Authenticator, Microsoft Authenticator, 2FAS) ein Konto hinzufügen und diesen Code scannen:</p>
  <div class="qrbox"><?= qr_svg($uri, 'QR-Code für die Authenticator-App') ?></div>
  <p class="muted">Oder den Schlüssel abtippen: <code><?= $h(implode(' ', str_split($_SESSION['totp_setup'], 4))) ?></code></p>
  <form class="form" method="post">
    <?= $token ?><input type="hidden" name="action" value="totp">
    <label>Code aus der App<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required></label>
    <p><button type="submit" class="cta">Einrichten</button></p>
  </form>
</details>
<?php endif ?>

<h2>Passkeys</h2>
<p>Mit einem Passkey meldest du dich ohne Passwort und Code an: Das Handy oder der Rechner fragt Fingerabdruck, Gesicht oder PIN ab. Freiwillig.</p>
<?php if ($passkeys): ?>
<ul class="rows">
<?php foreach ($passkeys as $p): ?>
  <li><span><strong><?= $h($p['label']) ?></strong><br><small class="muted">eingerichtet <?= date('d.m.Y', strtotime($p['created_at'])) ?><?= $p['last_used'] ? ', zuletzt benutzt ' . date('d.m.Y', strtotime($p['last_used'])) : '' ?></small></span>
    <form method="post" onsubmit="return confirm('Passkey entfernen?')"><?= $token ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><button type="submit" name="action" value="passkey-delete" class="link">Entfernen</button></form></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<form class="form" id="passkey-form" hidden>
  <label>Name des Geräts<input name="label" required maxlength="80" placeholder="z. B. Handy, Laptop"></label>
  <p><button type="submit" class="cta">Passkey einrichten</button></p>
  <p class="error" role="alert" hidden></p>
</form>
<p class="muted" id="passkey-none" hidden>Dieser Browser kann keine Passkeys, oder die Seite läuft nicht über HTTPS.</p>

<h2>Passwort ändern</h2>
<form class="form" method="post">
  <?= $token ?><input type="hidden" name="action" value="password">
  <input type="email" name="email" value="<?= $h($user['email']) ?>" autocomplete="username" hidden>
  <label>Bisheriges Passwort<input name="current" type="password" autocomplete="current-password" required></label>
  <label>Neues Passwort<input name="new" type="password" autocomplete="new-password" minlength="12" required><small>Mindestens 12 Zeichen, drei Arten gemischt (Klein-, Großbuchstaben, Ziffern, Sonderzeichen) oder 16 Zeichen und mehr.</small></label>
  <label>Neues Passwort noch einmal<input name="repeat" type="password" autocomplete="new-password" required></label>
  <p><button type="submit" class="cta">Passwort ändern</button></p>
</form>
<script src="../logic/passkey.js"></script>
<script>
{
  const form = document.getElementById('passkey-form'), err = form.querySelector('.error');
  if (window.PublicKeyCredential && isSecureContext) form.hidden = false; else document.getElementById('passkey-none').hidden = false;
  form.addEventListener('submit', async e => {
    e.preventDefault();
    err.hidden = true;
    try {
      await passkeyCreate('../passkey.php', <?= json_encode(auth_token()) ?>, form.label.value);
      location.reload();
    } catch (e) {
      if (passkeyCancelled(e)) return;
      err.textContent = e.message;
      err.hidden = false;
    }
  });
}
</script>
<?php require __DIR__ . '/../../footer.php'; ?>
