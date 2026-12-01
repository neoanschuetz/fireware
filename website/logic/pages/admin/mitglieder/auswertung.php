<?php
// Auswertungen je nach Rechten: Atemschutz-Fristen, Altersgrenzen, Jubiläen und runde Geburtstage.
// Dieselben Listen gehen als Erinnerung per Mail raus (mb_reminders, eingestellt unter Admin › Einstellungen).
require __DIR__ . '/../../../mitglieder.php';
$user = mb_page('../../login.php');
$title = 'Auswertungen';
require __DIR__ . '/../../../admin.php';
$today = date('Y-m-d');
$year = (int) date('Y');
$monthEnd = date('Y-m-t', strtotime('first day of next month'));
$person = fn(array $p) => '<a href="liste.php?id=' . $p['id'] . '">' . $h(mb_name($p, true)) . '</a>';
$rows = function (array $list, callable $right) use ($person) {
    if (!$list) return '<p class="muted">Niemand.</p>';
    $out = '<ul class="rows">';
    foreach ($list as $r) $out .= '<li' . (($r['date'] ?? '9') < date('Y-m-d') ? ' class="past"' : '') . '>' . $person($r['person']) . '<span>' . $right($r) . '</span></li>';
    return $out . '</ul>';
};
?>
<?php if (mb_service()): ?>
<?php
$names = array_column(db()->query('SELECT * FROM mb_people')->fetchAll(), null, 'id');
$resp = array_filter(mb_respiratory(), fn($e) => mb_resp_state($e) !== 'ok');
?>
<h2>Atemschutz</h2>
<p class="muted">Abgelaufen, nicht geeignet oder in den nächsten <?= mb_settings()['mb_resp_days'] ?> Tagen fällig.</p>
<?php if ($resp): ?>
<ul class="rows due">
<?php foreach ($resp as $e): ?>  <li class="<?= mb_resp_state($e) === 'soon' ? 'soon' : 'overdue' ?>"><?= $person($names[$e['person_id']]) ?><span><?= MB_KINDS[$e['kind']][0] ?>: <?= $h(mb_resp_label($e)) ?></span></li>
<?php endforeach ?>
</ul>
<?php else: ?><p class="muted">Alles gültig.</p><?php endif ?>
<?php endif ?>
<?php if (mb_service() || auth_can('uebungen')): ?>
<h2>Altersgrenzen</h2>
<p class="muted">Übertritte und Altersgrenze in den nächsten zwölf Monaten, bereits erreichte bis ein Jahr zurück.</p>
<?= $rows(mb_age_limits($today, date('Y-m-d', strtotime('+12 months'))), fn($r) => $h("wird {$r['years']} am " . mb_date($r['date']) . " · {$r['what']}")) ?>
<?php endif ?>
<?php if (mb_service()): ?>
<h2>Dienstjubiläen</h2>
<p class="muted">25 und 40 Jahre aktiver Dienst <?= $year ?> und <?= $year + 1 ?> (Staatliches Feuerwehr-Ehrenzeichen).</p>
<?= $rows(mb_anniversaries('service_since', [25, 40], "$year-01-01", ($year + 1) . '-12-31'), fn($r) => $h("{$r['years']} Jahre am " . mb_date($r['date']))) ?>
<?php endif ?>
<?php if (mb_club()): ?>
<h2>Vereinsjubiläen</h2>
<p class="muted">25, 40, 50, 60 und 70 Jahre Mitglied <?= $year ?> und <?= $year + 1 ?>.</p>
<?= $rows(mb_anniversaries('club_since', [25, 40, 50, 60, 70], "$year-01-01", ($year + 1) . '-12-31'), fn($r) => $h("{$r['years']} Jahre am " . mb_date($r['date']))) ?>
<h2>Runde Geburtstage</h2>
<p class="muted">50, 60, 65, 70, 75 und ab 80 jedes Jahr, in diesem und im nächsten Monat.</p>
<?= $rows(mb_birthdays(date('Y-m-01'), $monthEnd), fn($r) => $h("{$r['years']} am " . mb_date($r['date']))) ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
