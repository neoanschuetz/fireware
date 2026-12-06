<?php
// Einen Stammtisch anlegen (?neu) oder ändern (?id=…), als Fenster. Recht „Stammtisch“ mit Schreiben.
// Beim Anlegen lässt er sich wiederholen (jede Woche, alle 2 oder 4 Wochen, monatlich bis zu einem Datum): das legt einzelne Termine an,
// die sich danach einzeln verschieben, absagen oder löschen lassen. Abgesagte bleiben sichtbar, ohne Erinnerung und ohne Kalender-Abo.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../stammtisch.php';
$user = auth_require('../../login.php', 'stammtisch');
if (!auth_can_write('stammtisch')) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
$db = db();
$entry = isset($_GET['id']) ? st_date((int) $_GET['id']) : null;
if (isset($_GET['id']) && !$entry) { http_response_code(404); exit('Diesen Termin gibt es nicht.'); }
$error = null;
$go = function (string $flash, string $to) {
    $_SESSION['flash'] = $flash;
    header("Location: $to", true, 303);
    exit;
};
$back = $entry ? 'index.php?id=' . $entry['id'] : 'index.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (($_POST['action'] ?? '') === 'delete' && $entry) {
        $db->prepare('DELETE FROM st_dates WHERE id = ?')->execute([$entry['id']]);
        $go('Der Stammtisch am ' . st_label($entry, false) . ' ist gelöscht.', 'index.php');
    } else {
        $f = [
            'date' => fw_date($_POST['date'] ?? null) ?? '',
            'time' => fw_time($_POST['time'] ?? null),
            'place' => mb_substr(trim((string) ($_POST['place'] ?? '')), 0, 120),
            'note' => trim((string) ($_POST['note'] ?? '')),
        ];
        $repeat = !$entry && isset(ST_REPEAT[$_POST['repeat'] ?? '']) ? (string) $_POST['repeat'] : '';
        $until = fw_date($_POST['until'] ?? null) ?? '';
        if ($f['date'] === '') $error = 'Bitte das Datum eingeben.';
        elseif ($repeat !== '' && ($until === '' || $until <= $f['date'])) $error = 'Zum Wiederholen bitte ein Enddatum nach dem ersten Termin eingeben.';
        elseif ($repeat !== '' && $until > date('Y-m-d', strtotime($f['date'] . ' +2 years'))) $error = 'Wiederholen geht höchstens zwei Jahre im Voraus.';
        elseif ($entry) {
            $f['cancelled'] = ($_POST['cancelled'] ?? '') === '1' ? 1 : 0;
            // Verschoben oder wieder angesetzt: „Wirt fehlt“ darf erneut gemeldet werden
            $f['reminded'] = $f['date'] === $entry['date'] && $f['cancelled'] >= $entry['cancelled'] ? $entry['reminded'] : null;
            $db->prepare('UPDATE st_dates SET date = ?, time = ?, place = ?, note = ?, cancelled = ?, reminded = ? WHERE id = ?')->execute([...array_values($f), $entry['id']]);
            $go('Der Stammtisch am ' . st_label($f, false) . ($f['cancelled'] ? ' ist abgesagt.' : ' ist gespeichert.'), $back);
        } else {
            // Immer vom ersten Termin aus rechnen. Monatlich bleibt der Tag, in kürzeren Monaten wird es der letzte (31.01. → 28.02. → 31.03.).
            $dates = [$f['date']];
            [$y, $m, $d] = array_map('intval', explode('-', $f['date']));
            for ($n = 1; $repeat !== '' && $n < 200; $n++) {
                if ($repeat === 'month') {
                    $first = mktime(0, 0, 0, $m + $n, 1, $y);
                    $next = date('Y-m-', $first) . sprintf('%02d', min($d, (int) date('t', $first)));
                } else $next = date('Y-m-d', strtotime("{$f['date']} +" . ((int) $repeat * $n) . ' weeks'));
                if ($next > $until) break;
                $dates[] = $next;
            }
            $q = $db->prepare('INSERT INTO st_dates (date, time, place, note, created_by) VALUES (?, ?, ?, ?, ?)');
            foreach ($dates as $day) $q->execute([$day, $f['time'], $f['place'], $f['note'], $user['id']]);
            $go(count($dates) > 1 ? count($dates) . ' Stammtische angelegt, vom ' . st_label(['date' => $dates[0], 'time' => null], false) . ' bis ' . st_label(['date' => end($dates), 'time' => null], false) . '.'
                : 'Der Stammtisch am ' . st_label($f, false) . ' ist angelegt.', 'index.php');
        }
    }
    http_response_code(422);
}

$title = $entry ? 'Stammtisch' : 'Neuer Stammtisch';
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, $default = '') => $_POST[$k] ?? $entry[$k] ?? $default;
// Ort und Uhrzeit wie beim letzten Termin vorschlagen
$last = $entry ? null : $db->query('SELECT time, place FROM st_dates ORDER BY date DESC LIMIT 1')->fetch();
$places = $db->query("SELECT place FROM st_dates WHERE place <> '' GROUP BY place ORDER BY COUNT(*) DESC LIMIT 20")->fetchAll(PDO::FETCH_COLUMN);
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <div class="pair"><label>Datum<input name="date" type="date" required value="<?= $h($v('date')) ?>"<?= $entry ? '' : ' autofocus' ?>></label>
    <label>Uhrzeit<input name="time" type="time" value="<?= $h(substr((string) $v('time', $last['time'] ?? ''), 0, 5)) ?>"></label></div>
  <label>Ort<input name="place" maxlength="120" list="places" value="<?= $h($v('place', $last['place'] ?? '')) ?>" placeholder="z. B. Gasthaus zur Post"></label>
  <datalist id="places"><?php foreach ($places as $p): ?><option value="<?= $h($p) ?>"><?php endforeach ?></datalist>
<?php if (!$entry): ?>
  <div class="pair"><label>Wiederholen<select name="repeat"><?php foreach (ST_REPEAT as $k => $label): ?><option value="<?= $k ?>"<?= (string) $k === (string) ($_POST['repeat'] ?? '') ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></label>
    <label>bis<input name="until" type="date" value="<?= $h((string) ($_POST['until'] ?? '')) ?>"></label></div>
  <small class="muted">Eine Serie legt einzelne Termine an; jeder lässt sich danach verschieben, absagen oder löschen.</small>
<?php else: ?>
  <label class="check"><input type="checkbox" name="cancelled" value="1"<?= $v('cancelled', 0) ? ' checked' : '' ?>> Abgesagt (bleibt sichtbar, keine Erinnerung)</label>
<?php endif ?>
  <label>Hinweis<textarea name="note" rows="2" placeholder="Freiwillig, z. B. Anlass"><?= $h($v('note')) ?></textarea></label>
  <p class="actions"><button type="submit" class="cta"><?= $entry ? 'Speichern' : 'Anlegen' ?></button><a href="<?= $h($back) ?>">Abbrechen</a></p>
</form>
<?php if ($entry): ?>
<form class="delete" method="post" data-confirm="Stammtisch löschen? Die eingetragenen Wirte fallen mit weg."><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Termin löschen</button></form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
