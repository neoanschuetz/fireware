<?php
// Rollen und ihre Rechte als Explorer (Rollen | Datenblatt, ?sel=…); ?neu legt eine Rolle an, ?id=… bearbeitet oder löscht sie (beides als Fenster).
// Ganz oben „Alle Angemeldeten“ (?sel=alle, bearbeiten ?alle): Rechte, die jedes Konto zusätzlich zu seiner Rolle hat (fw_all_rights in bereiche.php),
// ohne Benutzer und Rollen und ohne MCP-Zugang.
// Gegen Aussperren: die eigene Rolle behält das Recht „Benutzer und Rollen“, eine Rolle mit Konten lässt sich nicht löschen.
// Rollen-Nummern werden nie wiederverwendet, sonst erbte eine neue Rolle die Erinnerungs-Empfänger einer gelöschten (Admin ▸ Einstellungen).
require __DIR__ . '/../../auth.php';
$user = auth_require('../login.php', 'benutzer');
$db = db();
$error = null;

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$editing = null;
if ($id !== null) {
    $q = $db->prepare('SELECT id, name, permissions, read_permissions FROM roles WHERE id = ?');
    $q->execute([$id]);
    $editing = $q->fetch() ?: null;
    if ($editing === null) { header('Location: rollen.php', true, 303); exit; }
}
$mode = $editing ? 'edit' : (isset($_GET['neu']) ? 'new' : (isset($_GET['alle']) ? 'all' : 'list'));
$rightsFor = $mode === 'all' ? array_diff_key(AUTH_RIGHTS, array_flip(FW_ALL_NOT)) : AUTH_RIGHTS;
$canWrite = auth_can_write('benutzer');
if ($mode !== 'list' && !$canWrite) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$count = fn(int $rid) => (int) $db->query("SELECT COUNT(*) FROM users WHERE role_id = $rid")->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode !== 'list') {
    $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 60);
    // Je Recht: '' (keins), 'read' (lesen) oder 'write' (lesen und schreiben)
    $levels = array_intersect_key((array) ($_POST['rights'] ?? []), $rightsFor);
    $rights = array_keys(array_filter($levels, fn($l) => $l === 'write'));
    $reads = array_keys(array_filter($levels, fn($l) => $l === 'read'));
    $own = $editing && $editing['id'] === $user['role_id'];
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($mode === 'all') {
        fw_all_rights_save($rights, $reads);
        $selId = 'alle';
        $done = 'Die Rechte für alle Angemeldeten sind gespeichert.';
    }
    elseif (isset($_POST['delete']) && $mode === 'edit') {
        if ($own || $count($editing['id'])) $error = 'Diese Rolle haben noch Konten. Erst den Konten eine andere Rolle geben.';
        else {
            $db->prepare('DELETE FROM roles WHERE id = ?')->execute([$editing['id']]);
            $done = "„{$editing['name']}“ ist gelöscht.";
        }
    }
    elseif ($name === '') $error = 'Bitte einen Namen eingeben.';
    elseif ($own && !in_array('benutzer', $rights, true)) $error = 'Deine eigene Rolle braucht „Benutzer und Rollen“ zum Schreiben, sonst sperrst du dich aus.';
    else {
        try {
            if ($mode === 'new') {
                $next = max((int) $db->query('SELECT MAX(id) FROM roles')->fetchColumn(), (int) $db->query("SELECT value FROM gw_settings WHERE name = 'role_last_id'")->fetchColumn()) + 1;
                if ($next > 255) throw new RuntimeException('Keine Rollen-Nummer mehr frei.');
                $db->prepare('INSERT INTO roles (id, name, permissions, read_permissions) VALUES (?, ?, ?, ?)')->execute([$next, $name, implode(',', $rights), implode(',', $reads)]);
                $db->prepare("INSERT INTO gw_settings (name, value) VALUES ('role_last_id', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([$next]);
                $selId = $next;
                $done = "„{$name}“ ist angelegt.";
            } else {
                $db->prepare('UPDATE roles SET name = ?, permissions = ?, read_permissions = ? WHERE id = ?')->execute([$name, implode(',', $rights), implode(',', $reads), $editing['id']]);
                $selId = (int) $editing['id'];
                $done = "„{$name}“ ist gespeichert.";
            }
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) throw $e;
            $error = 'Eine Rolle mit diesem Namen gibt es schon.';
        }
    }
    if (isset($done)) fw_audit($mode === 'all' ? 'rechte-alle-geaendert' : (isset($_POST['delete']) ? 'rolle-geloescht' : ($mode === 'new' ? 'rolle-angelegt' : 'rolle-geaendert')), 'rolle',
        $mode === 'all' ? null : (isset($_POST['delete']) ? (int) $editing['id'] : ($selId ?? null)));
    if (isset($done)) { $_SESSION['flash'] = $done; header('Location: rollen.php' . (!empty($selId) ? "?sel=$selId" : ''), true, 303); exit; }
    http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = ['list' => 'Rollen', 'new' => 'Neue Rolle', 'edit' => 'Rolle bearbeiten', 'all' => 'Rechte für alle Angemeldeten'][$mode];
$bare = $mode === 'list'; // die Liste ist ein Explorer (fw_explorer), Anlegen und Bearbeiten sind Fenster
require __DIR__ . '/../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($mode === 'list'):
// Explorer in zwei Spalten: die Rollen, rechts die gewählte mit ihren Rechten und Konten (?sel=…)
$list = $db->query('SELECT r.id, r.name, r.permissions, r.read_permissions, COUNT(u.id) AS users FROM roles r LEFT JOIN users u ON u.role_id = r.id GROUP BY r.id ORDER BY r.id')->fetchAll();
$sel = array_values(array_filter($list, fn($r) => $r['id'] === (int) ($_GET['sel'] ?? 0)))[0] ?? null;
$selAll = ($_GET['sel'] ?? '') === 'alle';
$all = fw_all_rights();
$tools = $canWrite ? [['plus', 'Neue Rolle', '?neu']] : [];
$detail = null;
if ($selAll) {
    if ($canWrite) $tools[] = ['edit', 'Bearbeiten', '?alle', false, true];
    $rightsHtml = '<ul class="mini">';
    foreach (array_diff_key(AUTH_RIGHTS, array_flip(FW_ALL_NOT)) as $key => [$label]) {
        $lvl = in_array($key, $all['write'], true) ? 'Schreiben' : (in_array($key, $all['read'], true) ? 'Lesen' : '');
        $rightsHtml .= '<li' . ($lvl ? '' : ' class="muted"') . '><span>' . $h($label) . '</span><span>' . ($lvl ?: '–') . '</span></li>';
    }
    $detail = ['title' => 'Alle Angemeldeten', 'back' => 'rollen.php', 'html' => '<p class="hint">Diese Rechte hat jedes Konto zusätzlich zu den Rechten seiner Rolle. Benutzer und Rollen sowie MCP-Zugang gibt es hier nicht.</p>'
        . '<h2>Rechte</h2>' . $rightsHtml . '</ul>'];
} elseif ($sel) {
    if ($canWrite) $tools[] = ['edit', 'Bearbeiten', "?id={$sel['id']}", false, true];
    $have = $sel['permissions'] === '' ? [] : explode(',', $sel['permissions']);
    $readOnly = $sel['read_permissions'] === '' ? [] : explode(',', $sel['read_permissions']);
    $q = $db->prepare('SELECT id, name, email FROM users WHERE role_id = ? ORDER BY name, email');
    $q->execute([$sel['id']]);
    $accounts = $q->fetchAll();
    $rightsHtml = '<ul class="mini">';
    foreach (AUTH_RIGHTS as $key => [$label, $text]) {
        $lvl = in_array($key, $have, true) ? 'Schreiben' : (in_array($key, $readOnly, true) ? 'Lesen' : '');
        // Mehr über „Alle Angemeldeten“: wirkt trotzdem, also dazuschreiben
        $forAll = in_array($key, $all['write'], true) ? 'Schreiben' : (in_array($key, $all['read'], true) && $lvl === '' ? 'Lesen' : '');
        if ($forAll === $lvl) $forAll = '';
        $rightsHtml .= '<li' . ($lvl || $forAll ? '' : ' class="muted"') . '><span>' . $h($label) . '</span><span>' . ($forAll ? "$forAll (alle)" : ($lvl ?: '–')) . '</span></li>';
    }
    $rightsHtml .= '</ul>';
    $detail = ['title' => $sel['name'], 'back' => 'rollen.php', 'html' => ($sel['id'] === $user['role_id'] ? '<p class="hint">Deine eigene Rolle: „Benutzer und Rollen“ lässt sich hier nicht abwählen.</p>' : '')
        . '<h2>Rechte</h2>' . $rightsHtml
        . '<h2>Konten</h2>' . ($accounts ? '<ul class="mini">' . implode('', array_map(fn($a) => '<li><a href="benutzer.php?rolle=' . $sel['id'] . '&amp;sel=' . $a['id'] . '">' . $h($a['name'] ?: $a['email']) . '</a><span>' . $h($a['email']) . '</span></li>', $accounts)) . '</ul>' : '<p class="muted">Kein Konto hat diese Rolle.</p>')];
}
$tools[] = ['account', 'Benutzer', 'benutzer.php'];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'list' => ['label' => 'Rollen', 'title' => 'Rollen', 'items' => array_merge([['Alle Angemeldeten', 'rollen.php?sel=alle', 'users',
        'meta' => ($n = count($all['write']) + count($all['read'])) ? $n . ($n === 1 ? ' Recht' : ' Rechte') : '', 'selected' => $selAll]],
        array_map(fn($r) => [$r['name'], "rollen.php?sel={$r['id']}", 'account',
        'sub' => $r['id'] === $user['role_id'] ? 'deine' : '', 'meta' => $r['users'] ? $r['users'] . ($r['users'] === 1 ? ' Konto' : ' Konten') : '',
        'selected' => $sel && $sel['id'] === $r['id']], $list))],
    'detail' => $detail,
    'detailEmpty' => 'Rolle wählen, um Rechte und Konten zu sehen. Rechte gelten sofort, auch für Angemeldete.',
]) ?>
</main>
<?php else: ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php
$levelOf = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') $levelOf = (array) ($_POST['rights'] ?? []);
elseif ($mode === 'all') {
    foreach (fw_all_rights()['read'] as $k) $levelOf[$k] = 'read';
    foreach (fw_all_rights()['write'] as $k) $levelOf[$k] = 'write';
}
elseif ($editing) {
    foreach ($editing['read_permissions'] === '' ? [] : explode(',', $editing['read_permissions']) as $k) $levelOf[$k] = 'read';
    foreach ($editing['permissions'] === '' ? [] : explode(',', $editing['permissions']) as $k) $levelOf[$k] = 'write';
}
?>
<form class="form" method="post">
  <?= $token ?>
<?php if ($mode === 'all'): ?>  <p class="hint">Jedes Konto hat diese Rechte zusätzlich zu den Rechten seiner Rolle.</p>
<?php else: ?>  <label>Name<input name="name" required maxlength="60" autocomplete="off" value="<?= $h((string) ($_POST['name'] ?? $editing['name'] ?? '')) ?>"></label>
<?php endif ?>
  <fieldset class="levels"><legend>Rechte <small>Lesen = ansehen und exportieren, Schreiben = auch anlegen, ändern, löschen</small></legend>
    <div class="levels-head" aria-hidden="true"><span></span><span>–</span><span>Lesen</span><span>Schreiben</span></div>
<?php foreach ($rightsFor as $key => [$label, $text]): $l = $levelOf[$key] ?? '' ?>
    <div class="level-row" role="radiogroup" aria-label="<?= $h($label) ?>"><span><?= $h($label) ?><small><?= $h($text) ?></small></span>
<?php foreach (['' => 'kein Recht', 'read' => 'Lesen', 'write' => 'Schreiben'] as $v => $vl): ?>      <label><input type="radio" name="rights[<?= $key ?>]" value="<?= $v ?>"<?= $l === $v ? ' checked' : '' ?> aria-label="<?= $vl ?>"></label>
<?php endforeach ?>
    </div>
<?php endforeach ?>
  </fieldset>
  <p class="actions"><button type="submit" class="cta"><?= $mode === 'new' ? 'Anlegen' : 'Speichern' ?></button><a href="rollen.php<?= $mode === 'all' ? '?sel=alle' : '' ?>">Abbrechen</a>
<?php if ($mode === 'edit'): $n = $count($editing['id']); ?>
<?php if ($n): ?>    <small class="muted"><?= $n === 1 ? 'Ein Konto hat' : "$n Konten haben" ?> diese Rolle, daher nicht löschbar.</small>
<?php else: ?>    <button type="submit" name="delete" value="1" class="ghost" formnovalidate data-confirm="Rolle „<?= $h($editing['name']) ?>“ wirklich löschen?">Löschen</button>
<?php endif ?>
<?php endif ?>
  </p>
</form>
<?php endif ?>
<?php require __DIR__ . '/../../footer.php'; ?>
