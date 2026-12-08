<?php
// Zugriffsprotokoll (audit_log, fw_audit in logic/db.php): Anmeldungen, Exporte, Änderungen an Personen, Benutzern und Rollen,
// ohne Klardaten, 12 Monate. Nur für den Admin (Schreiben auf „Benutzer und Rollen“). ?benutzer=… und ?aktion=… filtern.
require __DIR__ . '/../../auth.php';
$user = auth_require('../login.php', 'benutzer');
if (!auth_can_write('benutzer')) auth_deny();
$db = db();
$labels = ['anmeldung' => 'Anmeldung', 'export-pdf' => 'PDF erzeugt', 'export-csv' => 'CSV exportiert', 'export-sepa' => 'SEPA-Datei geladen',
    'dokument-abruf' => 'Dokument geöffnet', 'person-angelegt' => 'Person angelegt', 'person-geaendert' => 'Person geändert',
    'person-geloescht' => 'Person gelöscht', 'person-anonymisiert' => 'Person anonymisiert', 'akte-geaendert' => 'Akte geändert',
    'benutzer-angelegt' => 'Benutzer angelegt', 'benutzer-geaendert' => 'Benutzer geändert', 'benutzer-geloescht' => 'Benutzer gelöscht',
    'benutzer-link' => 'Passwort-Link verschickt', 'rolle-angelegt' => 'Rolle angelegt', 'rolle-geaendert' => 'Rolle geändert', 'rolle-geloescht' => 'Rolle gelöscht', 'rechte-alle-geaendert' => 'Rechte für alle geändert', 'pin-falsch' => 'PIN falsch (Gerätekonto)'];
$who = (int) ($_GET['benutzer'] ?? 0);
$what = isset($labels[$_GET['aktion'] ?? '']) ? $_GET['aktion'] : '';
$users = $db->query('SELECT id, name, email FROM users ORDER BY name')->fetchAll(PDO::FETCH_UNIQUE);
try {
    $where = array_filter([$who ? 'l.user_id = ' . $who : null, $what ? 'l.action = ' . $db->quote($what) : null]);
    $rows = $db->query('SELECT l.* FROM audit_log l' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY l.id DESC LIMIT 500')->fetchAll();
} catch (PDOException) {
    $rows = null;
}
$title = 'Protokoll';
require __DIR__ . '/../../admin.php';
?>
<p>Wer wann angemeldet war, etwas exportiert oder Personen, Benutzer und Rollen geändert hat. Ohne Inhalte, nur die Nummer
  des Objekts. Einträge bleiben 12 Monate.</p>
<?php if ($rows === null): ?>
<p class="error" role="alert">Das Protokoll fehlt noch in der Datenbank (Migration 0007-zugriffsprotokoll.sql einspielen).</p>
<?php else: ?>
<form class="form wide" method="get">
  <div class="pair"><label>Benutzer<select name="benutzer"><option value="">alle</option><?php foreach ($users as $id => $u): ?><option value="<?= $id ?>"<?= $id === $who ? ' selected' : '' ?>><?= $h($u['name']) ?></option><?php endforeach ?></select></label>
  <label>Aktion<select name="aktion"><option value="">alle</option><?php foreach ($labels as $k => $l): ?><option value="<?= $k ?>"<?= $k === $what ? ' selected' : '' ?>><?= $h($l) ?></option><?php endforeach ?></select></label></div>
  <p class="actions"><button type="submit" class="cta">Anzeigen</button></p>
</form>
<?php if (!$rows): ?><p class="muted">Keine Einträge.</p><?php else: ?>
<div class="wide-table"><table class="log-table">
  <tr><th>Zeit</th><th>Benutzer</th><th>Aktion</th><th>Was</th><th class="num">Nr.</th></tr>
<?php foreach ($rows as $r): ?>
  <tr><td><?= date('d.m.Y H:i', strtotime($r['created_at'])) ?></td><td><?= $h($users[$r['user_id']]['name'] ?? ($r['user_id'] ? 'gelöscht' : '–')) ?></td>
    <td><?= $h($labels[$r['action']] ?? $r['action']) ?></td><td><?= $h($r['target']) ?></td><td class="num"><?= $r['target_id'] ?? '' ?></td></tr>
<?php endforeach ?>
</table></div>
<?php if (count($rows) === 500): ?><p class="muted">Die neuesten 500 Einträge. Zum Eingrenzen oben filtern.</p><?php endif ?>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../footer.php'; ?>
