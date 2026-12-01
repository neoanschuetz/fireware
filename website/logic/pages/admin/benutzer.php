<?php
// Benutzerverwaltung: eine Liste; ?neu legt einen Benutzer an, ?id=… bearbeitet oder löscht ihn.
// Das eigene Konto lässt sich hier nicht ändern, damit sich niemand selbst aussperrt.
require __DIR__ . '/../../auth.php';
$user = auth_require('../login.php', 'benutzer');
$roles = roles();
$db = db();
$error = null;

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$editing = null;
if ($id !== null) {
    $q = $db->prepare('SELECT id, email, name, role_id FROM users WHERE id = ?');
    $q->execute([$id]);
    $editing = $q->fetch() ?: null;
    if ($editing === null || $editing['id'] === $user['id']) { header('Location: benutzer.php', true, 303); exit; }
}
$mode = $editing ? 'edit' : (isset($_GET['neu']) ? 'new' : 'list');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode !== 'list') {
    $role = (int) ($_POST['role'] ?? 0);
    $password = (string) ($_POST['password'] ?? '');
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $name = trim((string) ($_POST['name'] ?? ''));
    $weak = $password === '' && $mode === 'edit' ? null : auth_password_problem($password, $mode === 'new' ? $email : $editing['email']);
    $delete = isset($_POST['delete']);
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($delete && $mode === 'edit') {
        $db->prepare('DELETE FROM users WHERE id = ?')->execute([$editing['id']]);
        $done = "{$editing['email']} ist gelöscht.";
    }
    elseif ($mode === 'new' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Bitte eine gültige E-Mail-Adresse eingeben.';
    elseif (!isset($roles[$role])) $error = 'Bitte eine Rolle auswählen.';
    elseif ($name === '') $error = 'Bitte den Namen eingeben (er steht auf den Prüfprotokollen).';
    elseif ($weak !== null) $error = $weak;
    elseif ($mode === 'new') {
        try {
            $db->prepare('INSERT INTO users (email, name, password_hash, role_id) VALUES (?, ?, ?, ?)')->execute([$email, $name, password_hash($password, PASSWORD_DEFAULT), $role]);
            $done = "$email ist angelegt.";
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $error = 'Diese E-Mail-Adresse hat schon ein Konto.';
        }
    } else {
        $db->prepare('UPDATE users SET role_id = ?, name = ? WHERE id = ?')->execute([$role, $name, $editing['id']]);
        if ($password !== '') $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $editing['id']]);
        // Handy verloren: ohne App kommt der zweite Faktor wieder per E-Mail
        if (!empty($_POST['reset_2fa'])) $db->prepare('UPDATE users SET totp_secret = NULL, totp_last = 0 WHERE id = ?')->execute([$editing['id']]);
        $done = "{$editing['email']} ist gespeichert.";
    }
    // Nach dem Speichern zurück zur Liste, damit ein Neuladen nichts doppelt abschickt
    if (isset($done)) { $_SESSION['flash'] = $done; header('Location: benutzer.php', true, 303); exit; }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = ['list' => 'Benutzer', 'new' => 'Neuer Benutzer', 'edit' => 'Benutzer bearbeiten'][$mode];
require __DIR__ . '/../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($mode === 'list'): ?>
<?php $users = $db->query('SELECT id, email, name, role_id, last_login FROM users ORDER BY name, email')->fetchAll() ?>
<p><a class="cta" href="?neu">Neuer Benutzer</a></p>
<table class="users">
  <thead><tr><th>Name</th><th>Rolle</th><th>Zuletzt angemeldet</th></tr></thead>
  <tbody>
<?php foreach ($users as $u): ?>
    <tr>
      <td><?php if ($u['id'] === $user['id']): ?><?= $h($u['name'] ?: $u['email']) ?> <span class="muted">(du)</span><?php else: ?><a href="?id=<?= $u['id'] ?>"><?= $h($u['name'] ?: $u['email']) ?></a><?php endif ?><br><small class="muted"><?= $h($u['email']) ?></small></td>
      <td><?= $h($roles[$u['role_id']]) ?></td>
      <td class="muted"><?= $u['last_login'] ? $h(date('d.m.Y, H:i', strtotime($u['last_login']))) : 'noch nie' ?></td>
    </tr>
<?php endforeach ?>
  </tbody>
</table>
<?php else: ?>
<?php $selected = (int) ($_POST['role'] ?? $editing['role_id'] ?? 0) ?>
<form class="form" method="post">
  <?= $token ?>
<?php if ($mode === 'new'): ?>
  <label>E-Mail<input name="email" type="email" autocomplete="off" required value="<?= $h((string) ($_POST['email'] ?? '')) ?>"></label>
<?php else: ?>
  <p><strong><?= $h($editing['email']) ?></strong></p>
<?php endif ?>
  <label>Name<input name="name" autocomplete="off" required value="<?= $h((string) ($_POST['name'] ?? $editing['name'] ?? '')) ?>"></label>
  <label>Rolle<select name="role" required>
<?php if (!$selected): ?>    <option value="">Rolle wählen</option>
<?php endif ?>
<?php foreach ($roles as $rid => $name): ?>    <option value="<?= $rid ?>"<?= $rid === $selected ? ' selected' : '' ?>><?= $h($name) ?></option>
<?php endforeach ?>
  </select></label>
  <label><?= $mode === 'new' ? 'Passwort' : 'Neues Passwort' ?><input name="password" type="password" autocomplete="new-password" minlength="12"<?= $mode === 'new' ? ' required' : '' ?>><small>Mindestens 12 Zeichen, drei Arten gemischt (oder 16 Zeichen und mehr).<?= $mode === 'edit' ? ' Leer lassen, um es nicht zu ändern.' : '' ?></small></label>
<?php if ($mode === 'edit'): ?>  <label class="check"><input type="checkbox" name="reset_2fa" value="1"> Authenticator-App zurücksetzen (Code kommt dann per E-Mail)</label>
<?php endif ?>
  <p class="actions"><button type="submit" class="cta"><?= $mode === 'new' ? 'Anlegen' : 'Speichern' ?></button><a href="benutzer.php">Abbrechen</a></p>
</form>
<?php if ($mode === 'edit'): ?>
<form class="delete" method="post" onsubmit="return confirm('<?= $h($editing['email']) ?> wirklich löschen?')">
  <?= $token ?><button type="submit" name="delete" class="ghost">Benutzer löschen</button>
</form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../footer.php'; ?>
