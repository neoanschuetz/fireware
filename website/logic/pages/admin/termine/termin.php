<?php
// Einen Termin anlegen (?neu) oder bearbeiten (?id=…), als Fenster. Recht „Termine“.
// Beim Anlegen lässt er sich wiederholen (wöchentlich, 14-tägig, monatlich bis zu einem Datum): das legt einzelne Termine an,
// die sich danach einzeln ändern oder löschen lassen. „Für“ bindet ihn an Rollen: Dann steht er nur in deren Kalender-Abo.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../termine.php';
$user = auth_require('../../login.php', 'termine');
if (!auth_can_write('termine')) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$db = db();
$entry = null;
if (isset($_GET['id'])) {
    $q = $db->prepare('SELECT * FROM tm_dates WHERE id = ?');
    $q->execute([(int) $_GET['id']]);
    $entry = $q->fetch() ?: null;
    if (!$entry) { http_response_code(404); exit('Diesen Termin gibt es nicht.'); }
}
$error = null;
$go = function (string $flash, string $to = 'index.php') {
    $_SESSION['flash'] = $flash;
    header("Location: $to", true, 303);
    exit;
};
$back = $entry && $entry['date'] < date('Y-m-d') ? 'index.php?vergangen' : 'index.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete' && $entry) {
        $db->prepare('DELETE FROM tm_dates WHERE id = ?')->execute([$entry['id']]);
        tm_roles_save((int) $entry['id'], []);
        $go("{$entry['title']} ist gelöscht.", $back);
    } else {
        $date = fn(string $k) => fw_date($_POST[$k] ?? null) ?? '';
        $f = [
            'date' => $date('date'),
            'time' => fw_time($_POST['time'] ?? null),
            'title' => mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 160),
            'place' => mb_substr(trim((string) ($_POST['place'] ?? '')), 0, 120),
            'note' => trim((string) ($_POST['note'] ?? '')),
            'kind' => isset(TM_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'feuerwehr',
            'is_public' => ($_POST['public'] ?? '') === '1' ? 1 : 0,
        ];
        $forRoles = array_values(array_intersect(array_map('intval', (array) ($_POST['roles'] ?? [])), array_keys(roles())));
        $repeat = !$entry && isset(TM_REPEAT[$_POST['repeat'] ?? '']) ? $_POST['repeat'] : '';
        $until = $date('until');
        if ($f['date'] === '') $error = 'Bitte das Datum eingeben.';
        elseif ($f['title'] === '') $error = 'Bitte eintragen, was stattfindet.';
        elseif ($repeat !== '' && ($until === '' || $until <= $f['date'])) $error = 'Zum Wiederholen bitte ein Enddatum nach dem ersten Termin eingeben.';
        elseif ($repeat !== '' && $until > date('Y-m-d', strtotime($f['date'] . ' +2 years'))) $error = 'Wiederholen geht höchstens zwei Jahre im Voraus.';
        elseif ($entry) {
            $db->prepare('UPDATE tm_dates SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $entry['id']]);
            tm_roles_save((int) $entry['id'], $forRoles);
            $go("{$f['title']} ist gespeichert.", $f['date'] < date('Y-m-d') ? 'index.php?vergangen' : 'index.php');
        } else {
            // Immer vom ersten Termin aus rechnen. Monatlich bleibt der Tag, in kürzeren Monaten wird es der letzte (31.01. → 28.02. → 31.03.).
            $dates = [$f['date']];
            [$y, $m, $d] = array_map('intval', explode('-', $f['date']));
            for ($n = 1; $repeat !== '' && $n < 200; $n++) {
                [$step, $unit] = explode(' ', $repeat);
                if ($unit === 'month') {
                    $first = mktime(0, 0, 0, $m + $n, 1, $y);
                    $next = date('Y-m-', $first) . sprintf('%02d', min($d, (int) date('t', $first)));
                } else {
                    $next = date('Y-m-d', strtotime("{$f['date']} +" . ($step * $n) . ' weeks'));
                }
                if ($next > $until) break;
                $dates[] = $next;
            }
            $q = $db->prepare('INSERT INTO tm_dates (date, time, title, place, note, kind, is_public, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($dates as $d) {
                $q->execute([$d, ...array_slice(array_values($f), 1), $user['id']]);
                tm_roles_save((int) $db->lastInsertId(), $forRoles);
            }
            $go(count($dates) > 1 ? count($dates) . " Termine „{$f['title']}“ angelegt." : "{$f['title']} ist angelegt.");
        }
    }
    http_response_code(422);
}

$title = $entry ? 'Termin' : 'Neuer Termin';
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, $default = '') => $_POST[$k] ?? $entry[$k] ?? $default;
$public = (int) ($_POST['public'] ?? $entry['is_public'] ?? 0);
$titles = $db->query('SELECT title FROM tm_dates GROUP BY title ORDER BY COUNT(*) DESC, title LIMIT 40')->fetchAll(PDO::FETCH_COLUMN);
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$chosen = $_SERVER['REQUEST_METHOD'] === 'POST' ? array_map('intval', (array) ($_POST['roles'] ?? [])) : ($entry ? tm_role_map()[(int) $entry['id']] ?? [] : []);
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <label>Was<input name="title" required maxlength="160" list="titles" value="<?= $h($v('title')) ?>" placeholder="z. B. Monatsübung, Jahreshauptversammlung"<?= $entry ? '' : ' autofocus' ?>></label>
  <datalist id="titles"><?php foreach ($titles as $t): ?><option value="<?= $h($t) ?>"><?php endforeach ?></datalist>
  <div class="pair"><label>Datum<input name="date" type="date" required value="<?= $h($v('date')) ?>"></label>
    <label>Uhrzeit<input name="time" type="time" value="<?= $h(substr((string) $v('time'), 0, 5)) ?>"></label></div>
  <div class="pair"><label>Ort<input name="place" maxlength="120" value="<?= $h($v('place')) ?>" placeholder="z. B. Gerätehaus"></label>
    <label>Art<select name="kind"><?php foreach (TM_KINDS as $k => $label): ?><option value="<?= $k ?>"<?= $k === $v('kind', 'feuerwehr') ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></label></div>
<?php if (!$entry): ?>
  <div class="pair"><label>Wiederholen<select name="repeat"><?php foreach (TM_REPEAT as $k => $label): ?><option value="<?= $k ?>"<?= $k === ($_POST['repeat'] ?? '') ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></label>
    <label>bis<input name="until" type="date" value="<?= $h((string) ($_POST['until'] ?? '')) ?>" title="Legt einzelne Termine an, die sich danach einzeln ändern lassen"></label></div>
<?php endif ?>
  <label>Hinweis<textarea name="note" rows="2" placeholder="Freiwillig, z. B. Thema oder was mitzubringen ist"><?= $h($v('note')) ?></textarea></label>
  <fieldset><legend>Sichtbar</legend>
    <label class="check"><input type="radio" name="public" value="1"<?= $public ? ' checked' : '' ?>> Öffentlich – auch auf der Website</label>
    <label class="check"><input type="radio" name="public" value="0"<?= $public ? '' : ' checked' ?>> Intern – nur in FIREWARE und im Kalender-Abo</label>
    <small class="muted">Öffentliche Termine stehen auf der Website: dort keine Personennamen in Titel, Ort oder Hinweis.</small>
  </fieldset>
  <fieldset class="roles"><legend>Für</legend>
<?php foreach (roles() as $rid => $rname): ?>    <label class="check"><input type="checkbox" name="roles[]" value="<?= $rid ?>"<?= in_array($rid, $chosen, true) ? ' checked' : '' ?>> <?= $h($rname) ?></label>
<?php endforeach ?>
    <small>Steht im Kalender-Abo (Mein Konto) nur bei diesen Rollen. Keine angekreuzt = bei allen. Die Website zeigt öffentliche Termine trotzdem.</small>
  </fieldset>
  <p class="actions"><button type="submit" class="cta"><?= $entry ? 'Speichern' : 'Anlegen' ?></button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php if ($entry): ?>
<form class="delete" method="post" data-confirm="Termin löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Termin löschen</button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
