<?php
// Benutzerverwaltung als Explorer (Rollen | Konten | Datenblatt, ?rolle= ?sel=); ?neu legt einen Benutzer an, ?id=… bearbeitet oder löscht ihn (Fenster).
// Das eigene Konto lässt sich hier nicht ändern, damit sich niemand selbst aussperrt.
// Passwörter vergibt der Admin nicht: ein neuer Benutzer bekommt eine Einladung, ein bestehender einen Link zum Zurücksetzen,
// beides per E-Mail (logic/passwortlinks.php).
// Gerätekonten (?neu&geraet, Migration 0018): Name, Rolle, 6-stellige PIN, Leerlauf bis zur PIN-Abfrage; statt E-Mail ein Einrichtungslink
// (admin/geraet.php?k=…, mit QR-Code im Datenblatt). Rollen mit „Benutzer und Rollen“ oder „MCP-Zugang“ sind für Gerätekonten nicht wählbar.
require __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../passwortlinks.php';
require_once __DIR__ . '/../../qr.php';
$user = auth_require('../login.php', 'benutzer');
$roles = roles();
$db = db();
$error = null;
pwlink_expire();
$invites = pwlink_invites();

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$editing = null;
if ($id !== null) {
    $q = $db->prepare('SELECT id, email, name, role_id, device_key, idle_minutes FROM users WHERE id = ?');
    $q->execute([$id]);
    $editing = $q->fetch() ?: null;
    if ($editing === null || $editing['id'] === $user['id']) { header('Location: benutzer.php', true, 303); exit; }
}
$mode = $editing ? 'edit' : (isset($_GET['neu']) ? 'new' : 'list');
$device = $editing ? !empty($editing['device_key']) : isset($_GET['geraet']);
// Für Gerätekonten wählbar: Rollen ohne Benutzer/Rollen und MCP (auch nicht nur lesend)
$deviceRoles = array_intersect_key($roles, array_flip(array_map('intval', $db->query("SELECT id FROM roles WHERE NOT FIND_IN_SET('benutzer', permissions) AND NOT FIND_IN_SET('benutzer', read_permissions)
    AND NOT FIND_IN_SET('mcp', permissions) AND NOT FIND_IN_SET('mcp', read_permissions)")->fetchAll(PDO::FETCH_COLUMN))));
$label = fn(array $u) => !empty($u['device_key']) ? $u['name'] : $u['email'];
$siteUrl = (require __DIR__ . '/../../config.php')['url'] ?: ((($_SERVER['HTTPS'] ?? 'off') !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']);
$deviceLink = fn(string $key) => "$siteUrl/admin/geraet.php?k=$key";
$canWrite = auth_can_write('benutzer');
// Wer „Benutzer und Rollen“ nur lesen darf, sieht Konten und Rollen, ändert nichts
if ($mode !== 'list' && !$canWrite) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode !== 'list') {
    $role = (int) ($_POST['role'] ?? 0);
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $name = trim((string) ($_POST['name'] ?? ''));
    $delete = isset($_POST['delete']);
    $pin = preg_replace('/\s/', '', (string) ($_POST['pin'] ?? ''));
    $idle = auth_device_idle($_POST['idle'] ?? null);
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($delete && $mode === 'edit') {
        $db->prepare('DELETE FROM users WHERE id = ?')->execute([$editing['id']]);
        $done = "{$label($editing)} ist gelöscht.";
    }
    elseif ($device) {
        if (!isset($deviceRoles[$role])) $error = 'Bitte eine Rolle wählen (ohne „Benutzer und Rollen“ und „MCP-Zugang“).';
        elseif ($name === '') $error = 'Bitte einen Namen eingeben, z. B. „iPad HLF“.';
        elseif (($mode === 'new' || $pin !== '') && ($weak = auth_pin_problem($pin))) $error = $weak;
        elseif ($mode === 'new') {
            // Platzhalter-Adresse und ein Passwort, das niemand kennt: anmelden geht nur per PIN über den Einrichtungslink
            $db->prepare('INSERT INTO users (email, name, password_hash, role_id, device_key, pin_hash, idle_minutes) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute(['geraet-' . bin2hex(random_bytes(6)) . '@geraete.invalid', $name, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $role,
                    bin2hex(random_bytes(16)), password_hash($pin, PASSWORD_DEFAULT), $idle]);
            $selId = (int) $db->lastInsertId();
            $done = "Gerätekonto „{$name}“ ist angelegt. Den Einrichtungslink im Datenblatt auf dem Gerät öffnen.";
        } else {
            $db->prepare('UPDATE users SET role_id = ?, name = ?, idle_minutes = ? WHERE id = ?')->execute([$role, $name, $idle, $editing['id']]);
            if ($pin !== '') $db->prepare('UPDATE users SET pin_hash = ? WHERE id = ?')->execute([password_hash($pin, PASSWORD_DEFAULT), $editing['id']]);
            // Neuer Link: alte Links und installierte Apps gelten nicht mehr, angemeldete Geräte fliegen raus
            if (!empty($_POST['new_link'])) $db->prepare('UPDATE users SET device_key = ? WHERE id = ?')->execute([bin2hex(random_bytes(16)), $editing['id']]);
            if (!empty($_POST['forget']) || !empty($_POST['new_link']) || $pin !== '') auth_end_sessions((int) $editing['id']);
            $selId = (int) $editing['id'];
            $done = "{$name} ist gespeichert." . (!empty($_POST['new_link']) ? ' Neuer Einrichtungslink im Datenblatt; der alte gilt nicht mehr.' : '');
        }
    }
    // Wartet das Konto noch auf seine Einladung, geht die Einladung neu raus (wieder volle Frist), sonst ein Link zum Zurücksetzen
    elseif (isset($_POST['send_link']) && $mode === 'edit') {
        $invite = isset($invites[$editing['id']]);
        [$url, $sent] = pwlink_send($editing['id'], $editing['email'], $editing['name'], $invite ? 'einladung' : 'reset');
        $what = $invite ? 'Die Einladung' : 'Der Link zum Zurücksetzen';
        $valid = $invite ? PWLINK_INVITE_DAYS . ' Tage' : PWLINK_RESET_HOURS . ' Stunden';
        $selId = (int) $editing['id'];
        $done = $sent ? "$what ist an {$editing['email']} verschickt (gilt $valid)." : "Die E-Mail ließ sich nicht senden. $what zum Weitergeben (gilt $valid): $url";
    }
    elseif ($mode === 'new' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Bitte eine gültige E-Mail-Adresse eingeben.';
    elseif (!isset($roles[$role])) $error = 'Bitte eine Rolle auswählen.';
    elseif ($name === '') $error = 'Bitte den Namen eingeben (er steht auf den Prüfprotokollen).';
    elseif ($mode === 'new') {
        try {
            $db->prepare("INSERT INTO users (email, name, password_hash, role_id) VALUES (?, ?, '', ?)")->execute([$email, $name, $role]);
            $selId = (int) $db->lastInsertId();
            [$url, $sent] = pwlink_send($selId, $email, $name, 'einladung');
            $done = $sent ? "$email ist angelegt und per E-Mail eingeladen (der Link gilt " . PWLINK_INVITE_DAYS . ' Tage).'
                : "$email ist angelegt, aber die E-Mail ließ sich nicht senden. Link zum Weitergeben (gilt " . PWLINK_INVITE_DAYS . " Tage): $url";
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $error = 'Diese E-Mail-Adresse hat schon ein Konto.';
        }
    } else {
        $db->prepare('UPDATE users SET role_id = ?, name = ? WHERE id = ?')->execute([$role, $name, $editing['id']]);
        if (!empty($_POST['forget'])) auth_end_sessions((int) $editing['id']);
        // Handy verloren: ohne App kommt der zweite Faktor wieder per E-Mail
        if (!empty($_POST['reset_2fa'])) $db->prepare('UPDATE users SET totp_secret = NULL, totp_last = 0 WHERE id = ?')->execute([$editing['id']]);
        $selId = (int) $editing['id'];
        $done = "{$editing['email']} ist gespeichert.";
    }
    // Nach dem Speichern zurück zur Liste, damit ein Neuladen nichts doppelt abschickt
    if (isset($done)) fw_audit($delete ? 'benutzer-geloescht' : (isset($_POST['send_link']) ? 'benutzer-link' : ($mode === 'new' ? 'benutzer-angelegt' : 'benutzer-geaendert')), 'benutzer', $delete ? (int) $editing['id'] : ($selId ?? null));
    if (isset($done)) { $_SESSION['flash'] = $done; header('Location: benutzer.php' . (!empty($selId) ? "?sel=$selId" : ''), true, 303); exit; }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = ['list' => 'Benutzer', 'new' => $device ? 'Neues Gerätekonto' : 'Neuer Benutzer', 'edit' => $device ? 'Gerätekonto bearbeiten' : 'Benutzer bearbeiten'][$mode];
$bare = $mode === 'list'; // die Liste ist ein Explorer (fw_explorer), Anlegen und Bearbeiten sind Fenster
require __DIR__ . '/../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($mode === 'list'):
// Explorer: links die Rollen, in der Mitte die Konten, rechts das gewählte (?rolle=…, ?sel=…)
$rows = $db->query("SELECT u.id, u.email, u.name, u.role_id, u.last_login, u.totp_secret, u.device_key, u.idle_minutes, (SELECT COUNT(*) FROM passkeys k WHERE k.user_id = u.id) AS passkeys,
    (SELECT p.id FROM mb_people p WHERE p.user_id = u.id) AS person_id, (SELECT CONCAT(p.last_name, ', ', p.first_name) FROM mb_people p WHERE p.user_id = u.id) AS person
    FROM users u ORDER BY u.name, u.email")->fetchAll();
$roleFilter = isset($roles[(int) ($_GET['rolle'] ?? 0)]) ? (int) $_GET['rolle'] : null;
$sel = array_values(array_filter($rows, fn($u) => $u['id'] === (int) ($_GET['sel'] ?? 0)))[0] ?? null;
$shown = array_filter($rows, fn($u) => $roleFilter === null || $u['role_id'] === $roleFilter);
$perRole = array_count_values(array_column($rows, 'role_id'));
$keep = $roleFilter ? "rolle=$roleFilter&" : '';
$tools = $canWrite ? [['plus', 'Neuer Benutzer', '?neu'], ['devices', 'Neues Gerätekonto', '?neu&geraet']] : [];
$detail = null;
if ($sel) {
    $self = $sel['id'] === $user['id'];
    if ($self) $tools[] = ['account', 'Mein Konto', 'konto.php'];
    elseif ($canWrite) $tools[] = ['edit', 'Bearbeiten', "?id={$sel['id']}", false, true];
    $kept = auth_kept_devices($sel['id']);
    if ($sel['device_key']) $detail = ['title' => $sel['name'], 'back' => 'benutzer.php' . ($roleFilter ? "?rolle=$roleFilter" : ''), 'html' => '<dl><dt>Art</dt><dd>Gerätekonto, Anmeldung mit PIN</dd>'
        . '<dt>Rolle</dt><dd>' . $h($roles[$sel['role_id']] ?? '–') . '</dd><dt>PIN erneut</dt><dd>nach ' . ($m = auth_device_idle($sel['idle_minutes'])) . ($m === 1 ? ' Minute' : ' Minuten') . ' ohne Bedienung</dd>'
        . '<dt>Zuletzt angemeldet</dt><dd>' . ($sel['last_login'] ? date('d.m.Y, H:i', strtotime($sel['last_login'])) : 'noch nie') . '</dd></dl>'
        . (!$canWrite ? '<p class="muted">Den Einrichtungslink sieht nur, wer Benutzer und Rollen schreiben darf.</p>' : '<h2>Einrichtungslink</h2><p class="note">Auf dem Gerät öffnen (QR-Code scannen) und „Zum Home-Bildschirm“ wählen: die App startet dann immer mit diesem Konto, man gibt nur noch die PIN ein. Den Link nicht weitergeben – mit ihm und der PIN ist man angemeldet.</p>'
        . '<p class="device-link"><input readonly value="' . $h($deviceLink($sel['device_key'])) . '" aria-label="Einrichtungslink"></p><div class="qrbox device-qr">' . qr_svg($deviceLink($sel['device_key']), 'QR-Code: Einrichtungslink ' . $sel['name']) . '</div>')]; // Link = ein Faktor: nur mit Schreibrecht
    else $detail = ['title' => $sel['name'] ?: $sel['email'], 'back' => 'benutzer.php' . ($roleFilter ? "?rolle=$roleFilter" : ''), 'html' => ($self ? '<p class="hint">Dein eigenes Konto: Passwort, App und Passkeys unter „Mein Konto“. Rolle und Löschen hier nicht, damit du dich nicht aussperrst.</p>' : '')
        . '<dl><dt>E-Mail</dt><dd>' . $h($sel['email']) . '</dd><dt>Rolle</dt><dd>' . $h($roles[$sel['role_id']] ?? '–') . '</dd>'
        . (isset($invites[$sel['id']]) ? '<dt>Einladung</dt><dd>offen, Passwort noch nicht gesetzt. Läuft ab am ' . date('d.m.Y, H:i', strtotime($invites[$sel['id']])) . ', dann wird das Konto gelöscht.</dd>'
            : '<dt>Zuletzt angemeldet</dt><dd>' . ($sel['last_login'] ? date('d.m.Y, H:i', strtotime($sel['last_login'])) : 'noch nie') . '</dd>')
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
    'list' => ['label' => 'Benutzer', 'title' => $roleFilter ? $roles[$roleFilter] : 'Alle Benutzer', 'items' => array_values(array_map(fn($u) => [$u['name'] ?: $u['email'], "benutzer.php?{$keep}sel={$u['id']}", $u['device_key'] ? 'devices' : 'account',
        'sub' => $u['id'] === $user['id'] ? 'du' : ($u['device_key'] ? 'Gerätekonto' : $u['email']), 'meta' => isset($invites[$u['id']]) ? 'eingeladen' : ($u['last_login'] ? date('d.m.Y', strtotime($u['last_login'])) : 'noch nie'),
        'selected' => $sel && $sel['id'] === $u['id']], $shown)), 'empty' => 'Kein Konto mit dieser Rolle.'],
    'detail' => $detail,
    'detailEmpty' => 'Benutzer wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php elseif ($device): ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php $selected = (int) ($_POST['role'] ?? $editing['role_id'] ?? 0) ?>
<form class="form" method="post">
  <?= $token ?>
  <label>Name<input name="name" autocomplete="off" required maxlength="120" value="<?= $h((string) ($_POST['name'] ?? $editing['name'] ?? '')) ?>" placeholder="z. B. iPad HLF"></label>
  <label>Rolle<select name="role" required>
    <option value="">Rolle wählen</option>
<?php foreach ($deviceRoles as $rid => $rname): ?>    <option value="<?= $rid ?>"<?= $rid === $selected ? ' selected' : '' ?>><?= $h($rname) ?></option>
<?php endforeach ?>
  </select><small>Rollen mit „Benutzer und Rollen“ oder „MCP-Zugang“ stehen hier nicht: per PIN wird niemand Admin.</small></label>
  <label><?= $mode === 'new' ? 'PIN' : 'Neue PIN <small>(leer = bleibt)</small>' ?><input name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="new-password"<?= $mode === 'new' ? ' required' : '' ?>><small>6 Ziffern, keine Reihen wie 123456 oder gleichen Ziffern.</small></label>
  <label>PIN erneut abfragen nach <small>(Minuten ohne Bedienung)</small><input name="idle" type="number" min="1" max="<?= intdiv(AUTH_IDLE, 60) ?>" value="<?= (int) ($_POST['idle'] ?? $editing['idle_minutes'] ?? AUTH_DEVICE_IDLE) ?>"></label>
<?php if ($mode === 'edit'): ?>
  <label class="check"><input type="checkbox" name="new_link" value="1"> Neuen Einrichtungslink erzeugen (der alte und damit eingerichtete Geräte gelten nicht mehr, z. B. wenn ein Tablet verloren ging)</label>
  <label class="check"><input type="checkbox" name="forget" value="1"> Auf allen Geräten abmelden (PIN wird dort wieder abgefragt)</label>
<?php else: ?>
  <p class="hint">Nach dem Anlegen steht im Datenblatt der Einrichtungslink mit QR-Code: auf dem Gerät öffnen und „Zum Home-Bildschirm“ wählen.</p>
<?php endif ?>
  <p class="actions"><button type="submit" class="cta"><?= $mode === 'new' ? 'Anlegen' : 'Speichern' ?></button><a href="benutzer.php">Abbrechen</a></p>
</form>
<?php if ($mode === 'edit'): ?>
<form class="delete" method="post" data-confirm="Gerätekonto „<?= $h($editing['name']) ?>“ löschen?"><?= $token ?><button type="submit" name="delete" class="ghost">Gerätekonto löschen</button></form>
<?php endif ?>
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
<?php if ($mode === 'new'): ?>
  <p class="hint">Der neue Benutzer bekommt eine E-Mail mit einem Link und setzt sein Passwort selbst. Der Link gilt <?= PWLINK_INVITE_DAYS ?> Tage; wird er bis dahin nicht genutzt, wird das Konto wieder gelöscht.</p>
<?php else: ?>
<?php if (isset($invites[$editing['id']])): ?>
  <p><button type="submit" form="pwlink" name="send_link" value="1" class="ghost">Einladung neu senden</button><br><small class="muted">Die Einladung ist offen bis <?= date('d.m.Y', strtotime($invites[$editing['id']])) ?>; der neue Link gilt wieder <?= PWLINK_INVITE_DAYS ?> Tage.</small></p>
<?php else: ?>
  <p><button type="submit" form="pwlink" name="send_link" value="1" class="ghost">E-Mail zum Passwort zurücksetzen senden</button><br><small class="muted">Der Benutzer bekommt einen Link (gilt <?= PWLINK_RESET_HOURS ?> Stunden) und setzt sein Passwort selbst. Das bisherige gilt bis dahin weiter.</small></p>
<?php endif ?>
  <label class="check"><input type="checkbox" name="reset_2fa" value="1"> Authenticator-App zurücksetzen (Code kommt dann per E-Mail)</label>
<?php $n = auth_kept_devices($editing['id']) ?>
  <label class="check"><input type="checkbox" name="forget" value="1"> Auf allen Geräten abmelden (<?= $n ? ($n === 1 ? 'auch ein Gerät' : "auch $n Geräte") . ' mit „angemeldet bleiben“; ' : '' ?>passiert beim Setzen eines neuen Passworts von selbst)</label>
<?php endif ?>
  <p class="actions"><button type="submit" class="cta"><?= $mode === 'new' ? 'Anlegen' : 'Speichern' ?></button><a href="benutzer.php">Abbrechen</a></p>
</form>
<?php if ($mode === 'edit'): ?>
<form id="pwlink" method="post"><?= $token ?></form>
<form class="delete" method="post" data-confirm="<?= $h($editing['email']) ?> wirklich löschen?">
  <?= $token ?><button type="submit" name="delete" class="ghost">Benutzer löschen</button>
</form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../footer.php'; ?>
