<?php
// Benutzerverwaltung als Explorer (Rollen | Konten | Datenblatt, ?rolle= ?sel=); ?neu legt einen Benutzer an, ?id=… bearbeitet oder löscht ihn (Fenster).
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
$canWrite = auth_can_write('benutzer');
// Wer „Benutzer und Rollen“ nur lesen darf, sieht Konten und Rollen, ändert nichts
if ($mode !== 'list' && !$canWrite) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }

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
            $selId = (int) $db->lastInsertId();
            $done = "$email ist angelegt.";
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $error = 'Diese E-Mail-Adresse hat schon ein Konto.';
        }
    } else {
        $db->prepare('UPDATE users SET role_id = ?, name = ? WHERE id = ?')->execute([$role, $name, $editing['id']]);
        if ($password !== '') $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $editing['id']]);
        // Neues Passwort oder ausdrücklich gewünscht: auf allen Geräten abmelden, die angemeldet bleiben sollten
        if ($password !== '' || !empty($_POST['forget'])) auth_forget_user($editing['id']);
        // Handy verloren: ohne App kommt der zweite Faktor wieder per E-Mail
        if (!empty($_POST['reset_2fa'])) $db->prepare('UPDATE users SET totp_secret = NULL, totp_last = 0 WHERE id = ?')->execute([$editing['id']]);
        $selId = (int) $editing['id'];
        $done = "{$editing['email']} ist gespeichert.";
    }
    // Nach dem Speichern zurück zur Liste, damit ein Neuladen nichts doppelt abschickt
    if (isset($done)) { $_SESSION['flash'] = $done; header('Location: benutzer.php' . (!empty($selId) ? "?sel=$selId" : ''), true, 303); exit; }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = ['list' => 'Benutzer', 'new' => 'Neuer Benutzer', 'edit' => 'Benutzer bearbeiten'][$mode];
$bare = $mode === 'list'; // die Liste ist ein Explorer (fw_explorer), Anlegen und Bearbeiten sind Fenster
require __DIR__ . '/../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($mode === 'list'):
// Explorer: links die Rollen, in der Mitte die Konten, rechts das gewählte (?rolle=…, ?sel=…)
$rows = $db->query("SELECT u.id, u.email, u.name, u.role_id, u.last_login, u.totp_secret, (SELECT COUNT(*) FROM passkeys k WHERE k.user_id = u.id) AS passkeys,
    (SELECT p.id FROM mb_people p WHERE p.user_id = u.id) AS person_id, (SELECT CONCAT(p.last_name, ', ', p.first_name) FROM mb_people p WHERE p.user_id = u.id) AS person
    FROM users u ORDER BY u.name, u.email")->fetchAll();
$roleFilter = isset($roles[(int) ($_GET['rolle'] ?? 0)]) ? (int) $_GET['rolle'] : null;
$sel = array_values(array_filter($rows, fn($u) => $u['id'] === (int) ($_GET['sel'] ?? 0)))[0] ?? null;
$shown = array_filter($rows, fn($u) => $roleFilter === null || $u['role_id'] === $roleFilter);
$perRole = array_count_values(array_column($rows, 'role_id'));
$keep = $roleFilter ? "rolle=$roleFilter&" : '';
$tools = $canWrite ? [['plus', 'Neuer Benutzer', '?neu']] : [];
$detail = null;
if ($sel) {
    $self = $sel['id'] === $user['id'];
    if ($self) $tools[] = ['account', 'Mein Konto', 'konto.php'];
    elseif ($canWrite) $tools[] = ['edit', 'Bearbeiten', "?id={$sel['id']}", false, true];
    $kept = auth_kept_devices($sel['id']);
    $detail = ['title' => $sel['name'] ?: $sel['email'], 'back' => 'benutzer.php' . ($roleFilter ? "?rolle=$roleFilter" : ''), 'html' => ($self ? '<p class="hint">Dein eigenes Konto: Passwort, App und Passkeys unter „Mein Konto“. Rolle und Löschen hier nicht, damit du dich nicht aussperrst.</p>' : '')
        . '<dl><dt>E-Mail</dt><dd>' . $h($sel['email']) . '</dd><dt>Rolle</dt><dd>' . $h($roles[$sel['role_id']] ?? '–') . '</dd>'
        . '<dt>Zuletzt angemeldet</dt><dd>' . ($sel['last_login'] ? date('d.m.Y, H:i', strtotime($sel['last_login'])) : 'noch nie') . '</dd>'
        . '<dt>Zweiter Faktor</dt><dd>' . ($sel['totp_secret'] ? 'Authenticator-App' : 'Code per E-Mail') . '</dd>'
        . '<dt>Passkeys</dt><dd>' . ($sel['passkeys'] ?: 'keine') . '</dd>'
        . '<dt>Angemeldet bleiben</dt><dd>' . ($kept ? ($kept === 1 ? 'auf einem Gerät' : "auf $kept Geräten") : 'nein') . '</dd>'
        . '<dt>Person</dt><dd>' . ($sel['person_id'] ? '<a href="mitglieder/liste.php?id=' . $sel['person_id'] . '">' . $h($sel['person']) . '</a>' : '<span class="muted">nicht verknüpft</span>') . '</dd></dl>'];
}
$tools[] = ['account', 'Rollen', 'rollen.php'];
$tree = [['Alle', 'benutzer.php', 'users', 'count' => count($rows), 'current' => $roleFilter === null]];
foreach ($roles as $rid => $rname) $tree[] = [$rname, "benutzer.php?rolle=$rid", 'account', 'count' => $perRole[$rid] ?? 0, 'current' => $roleFilter === $rid];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Rollen', 'items' => $tree],
    'list' => ['label' => 'Benutzer', 'title' => $roleFilter ? $roles[$roleFilter] : 'Alle Benutzer', 'items' => array_values(array_map(fn($u) => [$u['name'] ?: $u['email'], "benutzer.php?{$keep}sel={$u['id']}", 'account',
        'sub' => $u['id'] === $user['id'] ? 'du' : $u['email'], 'meta' => $u['last_login'] ? date('d.m.Y', strtotime($u['last_login'])) : 'noch nie',
        'selected' => $sel && $sel['id'] === $u['id']], $shown)), 'empty' => 'Kein Konto mit dieser Rolle.'],
    'detail' => $detail,
    'detailEmpty' => 'Benutzer wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php else: ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php $selected = (int) ($_POST['role'] ?? $editing['role_id'] ?? (array_search('Kamerad', $roles, true) ?: 0)) // neues Konto: meist ein Kamerad ?>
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
<?php if ($n = auth_kept_devices($editing['id'])): ?>  <label class="check"><input type="checkbox" name="forget" value="1"> Auf allen Geräten abmelden (<?= $n === 1 ? 'ein Gerät bleibt' : "$n Geräte bleiben" ?> angemeldet; passiert bei neuem Passwort von selbst)</label>
<?php endif ?>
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
