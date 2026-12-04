<?php
// „Passwort vergessen“ von der Anmeldung: schickt einen Link zum Zurücksetzen (logic/passwortlinks.php).
// Jede Anfrage zählt wie ein Fehlversuch beim Anmelden (AUTH_TRIES je Gerät), damit niemand damit Postfächer flutet.
require __DIR__ . '/../auth.php';
require_once __DIR__ . '/../passwortlinks.php';
$error = null;
$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    $db = db();
    $db->prepare('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL ? MINUTE')->execute([AUTH_LOCK]);
    $q = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_hash = ?');
    $q->execute([$ip]);
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($q->fetchColumn() >= AUTH_TRIES) $error = 'Zu viele Versuche. Bitte in einer Viertelstunde noch einmal versuchen.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Bitte eine gültige E-Mail-Adresse eingeben.';
    else {
        $db->prepare('INSERT INTO login_attempts (ip_hash) VALUES (?)')->execute([$ip]);
        pwlink_expire();
        pwlink_request($email);
        $done = true;
    }
    if ($error) http_response_code(422);
}
$title = 'Passwort vergessen';
require __DIR__ . '/../header.php';
?>
<?php if ($done): ?>
<p class="done" role="status">Wenn es zu dieser Adresse ein Konto gibt, ist jetzt eine E-Mail mit einem Link unterwegs. Er gilt <?= PWLINK_RESET_HOURS ?> Stunden. Bitte auch im Spam-Ordner nachsehen.</p>
<p><a href="login.php">Zur Anmeldung</a></p>
<?php else: ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form" method="post">
  <input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <p>Gib die E-Mail-Adresse deines Kontos ein. Du bekommst einen Link, mit dem du ein neues Passwort setzt.</p>
  <label>E-Mail<input name="email" type="email" autocomplete="username" required autofocus value="<?= $h((string) ($_POST['email'] ?? '')) ?>"></label>
  <p class="actions"><button type="submit" class="cta">Link schicken</button><a href="login.php">Abbrechen</a></p>
</form>
<?php endif ?>
<?php require __DIR__ . '/../footer.php'; ?>
