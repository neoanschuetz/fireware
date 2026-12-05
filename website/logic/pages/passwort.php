<?php
// Link aus der E-Mail (logic/passwortlinks.php): Einladung oder Zurücksetzen. Der Benutzer setzt sein Passwort und ist danach angemeldet.
// Der Link beweist den Zugriff auf die E-Mail-Adresse, ersetzt also den Code per E-Mail. Ist eine Authenticator-App eingerichtet,
// fragt die Anmeldung danach deren Code ab (sonst reichte ein übernommenes Postfach).
require __DIR__ . '/../auth.php';
require_once __DIR__ . '/../passwortlinks.php';
header('Referrer-Policy: no-referrer'); // der Schlüssel steht in der Adresse
pwlink_expire();
$link = pwlink_user((string) ($_GET['k'] ?? ''));
$invite = $link && $link['purpose'] === 'einladung';
$error = null;

if ($link && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $new = (string) ($_POST['new'] ?? '');
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($new !== ($_POST['repeat'] ?? '')) $error = 'Die beiden Passwörter sind nicht gleich.';
    elseif ($weak = auth_password_problem($new, $link['email'])) $error = $weak;
    else {
        $db = db();
        $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $link['id']]);
        $db->prepare('DELETE FROM password_links WHERE user_id = ?')->execute([$link['id']]);
        auth_end_sessions((int) $link['id']); // wer das alte Passwort kannte, fliegt überall raus
        $q = $db->prepare('SELECT totp_secret FROM users WHERE id = ?');
        $q->execute([$link['id']]);
        if (auth_two_factor() && fw_unseal($q->fetchColumn() ?: null) !== null) {
            auth_begin_second((int) $link['id'], false);
            header('Location: login.php?neu', true, 303);
            exit;
        }
        $_SESSION['keep_wanted'] = false;
        auth_start((int) $link['id']);
        $_SESSION['flash'] = $invite ? 'Willkommen! Dein Passwort ist gesetzt. Hier kannst du noch eine Authenticator-App oder einen Passkey einrichten.'
            : 'Dein neues Passwort ist gesetzt. Andere Geräte, die angemeldet bleiben sollten, sind abgemeldet.';
        header('Location: admin/konto.php', true, 303);
        exit;
    }
    http_response_code(422);
}
if (!$link) http_response_code(404);
$title = !$link ? 'Link ungültig' : ($invite ? 'Passwort setzen' : 'Neues Passwort');
require __DIR__ . '/../header.php';
?>
<?php if (!$link): ?>
<p class="error" role="alert">Dieser Link gilt nicht (mehr). Jeder Link funktioniert nur einmal; Einladungen gelten <?= PWLINK_INVITE_DAYS ?> Tage, Links zum Zurücksetzen <?= PWLINK_RESET_HOURS ?> Stunden.</p>
<p class="actions"><a href="passwort-vergessen.php">Neuen Link anfordern</a><a href="login.php">Zur Anmeldung</a></p>
<?php else: ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form" method="post">
  <input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <p><?= $invite ? 'Hallo ' . $h($link['name'] ?: $link['email']) . ', bitte wähle ein Passwort für' : 'Bitte wähle ein neues Passwort für' ?> <strong><?= $h($link['email']) ?></strong>. Der Link gilt bis <?= date('d.m.Y, H:i', strtotime($link['expires_at'])) ?> Uhr.</p>
  <input type="email" name="email" autocomplete="username" value="<?= $h($link['email']) ?>" hidden>
  <label><?= $invite ? 'Passwort' : 'Neues Passwort' ?><input name="new" type="password" autocomplete="new-password" minlength="12" required autofocus><small>Mindestens 12 Zeichen, drei Arten gemischt (oder 16 Zeichen und mehr).</small></label>
  <label>Passwort wiederholen<input name="repeat" type="password" autocomplete="new-password" minlength="12" required></label>
  <p class="actions"><button type="submit" class="cta">Passwort setzen</button></p>
</form>
<?php endif ?>
<?php require __DIR__ . '/../footer.php'; ?>
