<?php
// Das eigene Konto: Passwort ändern, Authenticator-App für den zweiten Faktor einrichten, Passkeys verwalten, Termine abonnieren.
// Ohne App kommt der Code für den zweiten Schritt per E-Mail; ein Passkey ersetzt Passwort und Code.
require __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../qr.php';
require_once __DIR__ . '/../../termine.php';
$user = auth_require('../login.php');
if ($user['device']) { http_response_code(403); exit('Ein Gerätekonto hat kein eigenes Konto zum Einstellen. Name, Rolle und PIN ändert der Admin unter Admin › Benutzer.'); }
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
            auth_end_sessions($user['id'], true); // wer das alte Passwort kannte, fliegt überall sonst raus
            $done = 'Das Passwort ist geändert. Alle anderen Geräte sind abgemeldet.';
        }
    } elseif ($action === 'totp') {
        $secret = (string) ($_SESSION['totp_setup'] ?? '');
        $step = $secret ? totp_verify($secret, preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''))) : null;
        if ($step === null) $error = 'Der Code stimmt nicht. Bitte den aktuellen Code aus der App eingeben.';
        else {
            $db->prepare('UPDATE users SET totp_secret = ?, totp_last = ? WHERE id = ?')->execute([fw_seal($secret), $step, $user['id']]);
            unset($_SESSION['totp_setup']);
            $done = 'Die Authenticator-App ist eingerichtet. Ab jetzt gilt bei der Anmeldung ihr Code.';
        }
    } elseif (in_array($action, ['totp-off', 'mcp-new'], true) && ($error = auth_confirm($user, (string) ($_POST['confirm'] ?? '')))) {
        // heikle Änderung ohne richtiges Passwort: $error ist gesetzt
    } elseif ($action === 'totp-off') {
        $db->prepare('UPDATE users SET totp_secret = NULL, totp_last = 0 WHERE id = ?')->execute([$user['id']]);
        $done = 'Die Authenticator-App ist entfernt. Der Code kommt jetzt wieder per E-Mail.';
    } elseif ($action === 'keep-off') {
        auth_end_sessions($user['id'], true);
        $done = 'Alle anderen Geräte sind abgemeldet.';
    } elseif ($action === 'passkey-delete') {
        $db->prepare('DELETE FROM passkeys WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['id'] ?? 0), $user['id']]);
        $done = 'Der Passkey ist entfernt.';
    } elseif ($action === 'cal-new') {
        $had = tm_feed_info($user['id']) !== null;
        $_SESSION['cal_new'] = tm_feed_token($user['id']);
        $done = $had ? 'Neuer Abo-Link erzeugt. Der alte zeigt nichts mehr – in den Kalendern neu abonnieren.' : 'Abo-Link erzeugt.';
    } elseif ($action === 'mcp-new' && !auth_can_write('mcp')) {
        $error = 'Deiner Rolle fehlt das Recht „MCP-Zugang“.';
    } elseif ($action === 'mcp-new') {
        $label = mb_substr(trim((string) ($_POST['label'] ?? '')), 0, 80);
        if ($label === '') $error = 'Bitte einen Namen für den Schlüssel eingeben.';
        else {
            $key = 'fw_' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $db->prepare('INSERT INTO api_tokens (user_id, label, token_hash) VALUES (?, ?, ?)')->execute([$user['id'], $label, hash('sha256', $key)]);
            $_SESSION['mcp_new'] = $key; // nur einmal zu sehen, gespeichert ist nur der Hash
            $done = 'Der Schlüssel ist angelegt. Bitte jetzt kopieren: er wird nicht noch einmal angezeigt.';
        }
    } elseif ($action === 'mcp-delete') {
        $db->prepare('DELETE FROM api_tokens WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['id'] ?? 0), $user['id']]);
        $done = 'Der Schlüssel ist gelöscht. Wer ihn benutzt hat, kommt damit nicht mehr hinein.';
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
// MCP-Schlüssel verfallen nach 12 Monaten ohne Benutzung (pages/mcp.php, MCP_KEY_MONTHS): hier wegräumen
$db->prepare('DELETE FROM api_tokens WHERE user_id = ? AND COALESCE(last_used, created_at) < NOW() - INTERVAL 12 MONTH')->execute([$user['id']]);
$q = $db->prepare('SELECT id, label, created_at, last_used FROM api_tokens WHERE user_id = ? ORDER BY created_at');
$q->execute([$user['id']]);
$mcpKeys = $q->fetchAll();
$mcpNew = $_SESSION['mcp_new'] ?? null;
unset($_SESSION['mcp_new']);
$siteUrl = (require __DIR__ . '/../../config.php')['url'] ?: ((($_SERVER['HTTPS'] ?? 'off') !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']);
$mcpUrl = rtrim($siteUrl, '/') . '/mcp.php';
// Der Abo-Link steht nur als Hash in der Datenbank: zu sehen ist er nur direkt nach dem Erzeugen
$calNew = $_SESSION['cal_new'] ?? null;
unset($_SESSION['cal_new']);
$calInfo = tm_feed_info($user['id']);
$calUrl = $calNew ? rtrim($siteUrl, '/') . '/kalender.ics?k=' . $calNew : '';
$title = 'Mein Konto';
require __DIR__ . '/../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$kept = auth_kept_devices($user['id']);
$keptHere = isset($_SESSION['kept']);
$mcpOn = auth_can_write('mcp');
$webcal = preg_replace('~^https?://~', 'webcal://', $calUrl);
$words = preg_split('/\s+/', trim((string) $user['name'])) ?: [];
$initials = $user['name'] ? mb_strtoupper(mb_substr($words[0], 0, 1) . (count($words) > 1 ? mb_substr(end($words), 0, 1) : '')) : mb_strtoupper(mb_substr($user['email'], 0, 1));
// Bereiche der Seite: Anker, Icon, Titel, Zustand [Text, ok|warn|''] für die Leiste links
$sections = [
    'faktor' => ['shield', 'Zweiter Faktor', !auth_two_factor() ? ['im Test aus', 'warn'] : ($me['totp_secret'] ? ['App', 'ok'] : ['E-Mail', ''])],
    'passkeys' => ['key', 'Passkeys', $passkeys ? [count($passkeys) . ' eingerichtet', 'ok'] : ['keiner', '']],
    'kalender' => ['calendar', 'Termine abonnieren', null],
    'geraete' => ['devices', 'Angemeldet bleiben', [$kept ? ($kept === 1 ? '1 Gerät' : "$kept Geräte") : 'keins', '']],
];
if ($mcpOn || $mcpKeys) $sections['mcp'] = ['plug', 'MCP-Zugang', [$mcpKeys ? count($mcpKeys) . ' Schlüssel' : 'keiner', '']];
$sections['passwort'] = ['lock', 'Passwort ändern', null];
$state = fn(?array $s) => $s ? '<span class="pill ' . $s[1] . '">' . $h($s[0]) . '</span>' : '';
$head = fn(string $id, string $text) => '<header>' . icon($sections[$id][0]) . '<h2' . ($id === 'kalender' ? ' id="kalender"' : '') . '>' . $h($sections[$id][1]) . '</h2>'
    . $state($sections[$id][2]) . '<p>' . $text . '</p></header>';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<div class="settings">
<aside class="settings-side">
  <div class="profile">
    <span class="avatar" aria-hidden="true"><?= $h($initials) ?></span>
    <div>
      <strong><?= $h($user['name'] ?: $user['email']) ?></strong>
      <span><?= $h($user['email']) ?></span>
      <span class="pill"><?= $h($user['role']) ?></span>
    </div>
  </div>
  <nav class="settings-nav" aria-label="Bereiche">
<?php foreach ($sections as $id => [$ic, $label, $st]): ?>
    <a href="#<?= $id ?>"><?= icon($ic) ?><span><?= $h($label) ?></span><?= $st ? '<i class="dot ' . $st[1] . '" role="img" aria-label="' . $h($st[0]) . '" title="' . $h($st[0]) . '"></i>' : '' ?></a>
<?php endforeach ?>
  </nav>
</aside>

<div class="panels">
<section class="panel" id="faktor">
  <?= $head('faktor', 'Nach dem Passwort fragt die Anmeldung immer einen Code ab. ' . ($me['totp_secret'] ? 'Er kommt aus deiner Authenticator-App.' : 'Er kommt per E-Mail, außer du richtest eine Authenticator-App ein.')) ?>
  <div class="panel-body">
<?php if ($me['totp_secret']): ?>
    <div class="status-line"><?= icon('check') ?><span>Authenticator-App ist eingerichtet.</span>
      <form class="inline-pair" method="post" data-confirm="Authenticator-App wirklich entfernen? Der Code kommt dann per E-Mail."><?= $token ?><input name="confirm" type="password" autocomplete="current-password" placeholder="Dein Passwort" aria-label="Zur Bestätigung dein Passwort" required><button type="submit" name="action" value="totp-off" class="ghost">Entfernen</button></form></div>
<?php else: ?>
<?php $uri = 'otpauth://totp/' . rawurlencode('FF Mariakirchen:' . $user['email']) . '?secret=' . $_SESSION['totp_setup'] . '&issuer=' . rawurlencode('FF Mariakirchen') ?>
    <details class="unfold"<?= $error && ($_POST['action'] ?? '') === 'totp' ? ' open' : '' ?>>
      <summary><?= icon('plus') ?>Authenticator-App einrichten</summary>
      <div class="with-qr">
        <div class="qrbox"><?= qr_svg($uri, 'QR-Code für die Authenticator-App') ?></div>
        <ol class="steps">
          <li>In der App (z. B. Google Authenticator, Microsoft Authenticator, 2FAS) ein Konto hinzufügen.</li>
          <li>Den Code scannen oder den Schlüssel abtippen:<br><code><?= $h(implode(' ', str_split($_SESSION['totp_setup'], 4))) ?></code></li>
          <li>Den Code aus der App eingeben:
            <form class="inline-pair" method="post"><?= $token ?><input type="hidden" name="action" value="totp">
              <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required aria-label="Code aus der App" placeholder="123 456">
              <button type="submit" class="cta">Einrichten</button></form></li>
        </ol>
      </div>
    </details>
<?php endif ?>
  </div>
</section>

<section class="panel" id="passkeys">
  <?= $head('passkeys', 'Anmelden ohne Passwort und Code: Handy oder Rechner fragen Fingerabdruck, Gesicht oder PIN ab. Freiwillig.') ?>
  <div class="panel-body">
<?php if ($passkeys): ?>
    <ul class="items-list">
<?php foreach ($passkeys as $p): ?>
      <li><?= icon('key') ?><span><strong><?= $h($p['label']) ?></strong><small>eingerichtet <?= date('d.m.Y', strtotime($p['created_at'])) ?><?= $p['last_used'] ? ' · zuletzt benutzt ' . date('d.m.Y', strtotime($p['last_used'])) : '' ?></small></span>
        <form method="post" data-confirm="Passkey entfernen?"><?= $token ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><button type="submit" name="action" value="passkey-delete" class="icon-btn" title="Entfernen" aria-label="Passkey <?= $h($p['label']) ?> entfernen"><?= icon('trash') ?></button></form></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
    <form class="inline-pair" id="passkey-form" data-token="<?= $h(auth_token()) ?>" hidden>
      <input name="label" required maxlength="80" placeholder="Name des Geräts, z. B. Handy" aria-label="Name des Geräts">
      <input name="confirm" type="password" autocomplete="current-password" placeholder="Dein Passwort" aria-label="Zur Bestätigung dein Passwort" required>
      <button type="submit" class="cta"><?= icon('plus') ?>Passkey einrichten</button>
      <p class="error" role="alert" hidden></p>
    </form>
    <p class="muted" id="passkey-none" hidden>Dieser Browser kann keine Passkeys, oder die Seite läuft nicht über HTTPS.</p>
  </div>
</section>

<section class="panel" id="kalender-panel">
  <?= $head('kalender', 'Die Termine stehen in deinem Kalender (Handy, Outlook, Google) und bleiben von selbst aktuell: öffentliche, interne und die für „' . $h($user['role']) . '“. Der Link ist persönlich, bitte nicht weitergeben.') ?>
  <div class="panel-body">
<?php if (!$calNew): ?>
    <p class="muted"><?= $calInfo ? 'Dein Abo-Link besteht seit ' . date('d.m.Y', strtotime($calInfo['created_at'])) . ($calInfo['last_used'] ? ', zuletzt abgerufen am ' . date('d.m.Y', strtotime($calInfo['last_used'])) : ', noch nie abgerufen')
      . '. Aus Sicherheitsgründen lässt er sich nicht noch einmal anzeigen: für ein weiteres Gerät einen neuen erzeugen und auf allen Geräten neu abonnieren.' : 'Noch kein Abo-Link.' ?></p>
    <div class="actions-row">
      <form method="post"<?= $calInfo ? ' data-confirm="Neuen Link erzeugen? Der alte zeigt danach nichts mehr."' : '' ?>><?= $token ?><button type="submit" name="action" value="cal-new" class="<?= $calInfo ? 'ghost' : 'cta' ?>"><?= $calInfo ? 'Neuen Link erzeugen' : 'Abo-Link erzeugen' ?></button></form>
    </div>
<?php else: ?>
    <p class="done" role="status">Dein Abo-Link. Jetzt kopieren oder abonnieren: er wird nur dieses eine Mal angezeigt.</p>
    <div class="copy-field"><input type="text" readonly value="<?= $h($calUrl) ?>" data-select aria-label="Abo-Link">
      <button type="button" class="ghost" data-copy><?= icon('copy') ?><span>Kopieren</span></button></div>
    <div class="actions-row">
      <a class="cta" href="<?= $h($webcal) ?>"><?= icon('calendar') ?>Im Kalender abonnieren</a>
    </div>
    <details class="unfold" open>
      <summary>Mit dem Handy scannen oder von Hand einrichten</summary>
      <div class="with-qr">
        <div class="qrbox"><?= qr_svg($webcal, 'QR-Code für das Kalender-Abo') ?></div>
        <ul class="steps">
          <li><strong>iPhone/Mac:</strong> Code scannen oder auf „Im Kalender abonnieren“ tippen.</li>
          <li><strong>Google Kalender:</strong> am Rechner unter calendar.google.com › Weitere Kalender › Per URL den Link oben einfügen, dann erscheint er auch auf dem Android-Handy.</li>
          <li><strong>Outlook:</strong> Kalender hinzufügen › Aus dem Internet abonnieren.</li>
        </ul>
      </div>
    </details>
<?php endif ?>
  </div>
</section>

<section class="panel" id="geraete">
  <?= $head('geraete', ($kept ? ($kept === 1 ? 'Ein Gerät bleibt' : "$kept Geräte bleiben") . ' bis zu ' . AUTH_KEEP_DAYS . ' Tage angemeldet' . ($keptHere ? ', auch dieses.' : '.') : 'Kein Gerät bleibt angemeldet.')
      . ' Einschalten lässt es sich beim Anmelden mit dem Haken „' . AUTH_KEEP_DAYS . ' Tage angemeldet bleiben“. Ohne den Haken endet die Anmeldung nach '
      . intdiv(AUTH_IDLE, 3600) . ' Stunden ohne Aufruf, spätestens nach ' . intdiv(AUTH_MAX, 3600) . ' Stunden.') ?>
  <div class="panel-body">
    <form method="post" data-confirm="Alle anderen Geräte abmelden?"><?= $token ?><button type="submit" name="action" value="keep-off" class="ghost"><?= icon('logout') ?>Alle anderen Geräte abmelden</button></form>
  </div>
</section>

<?php if (isset($sections['mcp'])): ?>
<section class="panel" id="mcp">
  <?= $head('mcp', 'Damit kann Claude (Claude Code oder Claude Desktop) Altdaten aus Excel-Listen deines Rechners als Import-Stapel anlegen, mit deinen Rechten. In die echten Daten kommt erst etwas, wenn jemand den Stapel unter Admin › Importe übernimmt. Ein Schlüssel verfällt nach 12 Monaten ohne Benutzung.') ?>
  <div class="panel-body">
<?php if (!$mcpOn): ?>    <p class="hint">Deiner Rolle fehlt das Recht „MCP-Zugang“: Die Schlüssel unten gelten nicht mehr. Löschen geht weiter.</p>
<?php endif ?>
<?php if ($mcpNew): ?>
    <div class="reveal">
      <p><strong>Neuer Schlüssel</strong> – nur jetzt sichtbar:</p>
      <div class="copy-field"><input type="text" readonly value="<?= $h($mcpNew) ?>" data-select aria-label="Neuer Schlüssel"><button type="button" class="ghost" data-copy><?= icon('copy') ?><span>Kopieren</span></button></div>
      <p class="muted">Claude Code, im Terminal:</p>
      <pre class="code">claude mcp add --transport http fireware <?= $h($mcpUrl) ?> --header "Authorization: Bearer <?= $h($mcpNew) ?>"</pre>
      <p class="muted">Claude Desktop: Einstellungen › Entwickler › Konfiguration bearbeiten, unter „mcpServers“:</p>
      <pre class="code">"fireware": {"command": "npx", "args": ["-y", "mcp-remote", "<?= $h($mcpUrl) ?>", "--header", "Authorization: Bearer <?= $h($mcpNew) ?>"]}</pre>
    </div>
<?php endif ?>
<?php if ($mcpKeys): ?>
    <ul class="items-list">
<?php foreach ($mcpKeys as $k): ?>
      <li><?= icon('plug') ?><span><strong><?= $h($k['label']) ?></strong><small>angelegt <?= date('d.m.Y', strtotime($k['created_at'])) ?><?= $k['last_used'] ? ' · zuletzt benutzt ' . date('d.m.Y, H:i', strtotime($k['last_used'])) : ' · noch nie benutzt' ?></small></span>
        <form method="post" data-confirm="Schlüssel löschen? Claude kommt damit nicht mehr hinein."><?= $token ?><input type="hidden" name="id" value="<?= $k['id'] ?>"><button type="submit" name="action" value="mcp-delete" class="icon-btn" title="Löschen" aria-label="Schlüssel <?= $h($k['label']) ?> löschen"><?= icon('trash') ?></button></form></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
<?php if ($mcpOn): ?>
    <form class="inline-pair" method="post"><?= $token ?><input type="hidden" name="action" value="mcp-new">
      <input name="label" required maxlength="80" placeholder="Neuer Schlüssel für, z. B. Laptop" aria-label="Neuer Schlüssel für">
      <input name="confirm" type="password" autocomplete="current-password" placeholder="Dein Passwort" aria-label="Zur Bestätigung dein Passwort" required>
      <button type="submit" class="cta"><?= icon('plus') ?>Schlüssel anlegen</button></form>
<?php endif ?>
  </div>
</section>
<?php endif ?>

<section class="panel" id="passwort">
  <?= $head('passwort', 'Mindestens 12 Zeichen, drei Arten gemischt (Klein-, Großbuchstaben, Ziffern, Sonderzeichen) oder 16 Zeichen und mehr. Danach sind alle anderen Geräte abgemeldet.') ?>
  <div class="panel-body">
    <form class="form" method="post">
      <?= $token ?><input type="hidden" name="action" value="password">
      <input type="email" name="email" value="<?= $h($user['email']) ?>" autocomplete="username" hidden>
      <label>Bisheriges Passwort<input name="current" type="password" autocomplete="current-password" required></label>
      <div class="pair">
        <label>Neues Passwort<input name="new" type="password" autocomplete="new-password" minlength="12" required></label>
        <label>Noch einmal<input name="repeat" type="password" autocomplete="new-password" required></label>
      </div>
      <p><button type="submit" class="cta">Passwort ändern</button></p>
    </form>
  </div>
</section>
</div>
</div>
<script src="../logic/passkey.js"></script>
<script src="../logic/settings.js"></script>
<script src="<?= $base ?>logic/konto.js?v=<?= @filemtime(__DIR__ . '/../../konto.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/../../footer.php'; ?>
