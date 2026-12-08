<?php
// Stammtisch als Explorer (fw_explorer): links Kommende, Wirt fehlt, Vergangene; in der Mitte die Termine, rechts der gewählte mit
// seinen Wirten. Lesen genügt zum Ansehen und um sich selbst ein- oder auszutragen (selbst.php); Termine anlegen und ändern
// (termin.php) und Wirte für andere eintragen (wirt.php) nur mit Schreiben. ?gruppe=kommend|offen|vergangen, ?id=…
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../stammtisch.php';
$user = auth_require('../../login.php', 'stammtisch');
st_reminders(); // einmal am Tag, falls kein Cron läuft
$write = auth_can_write('stammtisch');
$upcoming = st_dates('kommend');
$groups = [
    'kommend' => ['Kommende', 'calendar', $upcoming],
    'offen' => ['Wirt fehlt', 'alert', array_values(array_filter($upcoming, fn($d) => !$d['cancelled'] && !$d['hosts']))],
    'vergangen' => ['Vergangene', 'archive', st_dates('vergangen')],
];
$group = isset($groups[$_GET['gruppe'] ?? '']) ? $_GET['gruppe'] : 'kommend';
$sel = null;
foreach (array_merge($upcoming, $groups['vergangen'][2]) as $d) if ((int) $d['id'] === (int) ($_GET['id'] ?? 0)) $sel = $d;
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = $sel ? 'Stammtisch ' . date('d.m.Y', strtotime($sel['date'])) : 'Stammtisch';
$bare = true;
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$url = fn(array $p = []) => 'index.php?' . http_build_query($p + ['gruppe' => $group]);

$tools = $write ? [['plus', 'Neuer Termin', 'termin.php?neu']] : [];
$detail = null;
if ($sel) {
    $future = $sel['date'] >= date('Y-m-d');
    $mine = in_array($user['id'], array_column($sel['hosts'], 'user_id'), true);
    if ($write) {
        $tools[] = ['edit', 'Bearbeiten', "termin.php?id={$sel['id']}", false, true];
        if (!$sel['cancelled']) $tools[] = ['account', 'Wirt eintragen', "wirt.php?termin={$sel['id']}", false, true];
    }
    $remove = function (array $host) use ($sel, $token, $write, $user, $h): string {
        if ($host['user_id'] === $user['id']) return '<form method="post" action="selbst.php" class="inline-form">' . $token . '<input type="hidden" name="termin" value="' . $sel['id'] . '">'
            . '<button type="submit" name="action" value="remove" class="link">austragen</button></form>';
        if (!$write) return '';
        return '<form method="post" action="wirt.php?termin=' . $sel['id'] . '" class="inline-form" data-confirm="' . $h($host['name']) . ' als Wirt austragen?">' . $token
            . '<input type="hidden" name="host" value="' . $host['id'] . '"><button type="submit" name="action" value="remove" class="link">austragen</button></form>';
    };
    $html = ($sel['cancelled'] ? '<p class="error">Abgesagt.</p>' : '')
        . '<dl><dt>Ort</dt><dd>' . $h($sel['place'] ?: '–') . '</dd></dl>'
        . '<h2>Wirt' . (count($sel['hosts']) > 1 ? 'e' : '') . '</h2>'
        . ($sel['hosts'] ? '<ul class="mini">' . implode('', array_map(fn($x) => '<li><span>' . $h($x['name']) . ($x['kind'] === 'name' ? ' <small class="muted">(Gast)</small>' : '')
            . '</span>' . ($future ? $remove($x) : '') . '</li>', $sel['hosts'])) . '</ul>' : '<p class="muted">' . ($sel['cancelled'] ? 'Keiner.' : 'Noch keiner eingetragen.') . '</p>')
        . ($future && !$sel['cancelled'] && !$mine ? '<form method="post" action="selbst.php">' . $token . '<input type="hidden" name="termin" value="' . $sel['id'] . '">'
            . '<p class="actions"><button type="submit" name="action" value="add" class="cta">' . icon('check') . 'Ich übernehme</button></p></form>' : '')
        . ($sel['note'] !== '' ? '<h2>Hinweis</h2><p class="note">' . nl2br($h($sel['note'])) . '</p>' : '');
    $detail = ['title' => st_label($sel), 'back' => $url(), 'html' => $html];
}
if (!$user['device']) $tools[] = ['calendar', 'Kalender abonnieren', '../konto.php#kalender']; // Gerätekonten haben kein Mein Konto
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Gruppen', 'items' => array_map(fn($k) => [$groups[$k][0], "index.php?gruppe=$k", $groups[$k][1], 'count' => count($groups[$k][2]), 'current' => $k === $group], array_keys($groups))],
    'list' => ['label' => 'Termine', 'title' => $groups[$group][0],
        'items' => array_map(fn($d) => [st_label($d), $url(['id' => $d['id']]), 'beer',
            'sub' => implode(' · ', array_filter([$d['place'], $d['cancelled'] ? 'abgesagt' : ($d['hosts'] ? 'Wirt: ' . st_host_names($d) : 'Wirt fehlt')])),
            'dot' => !$d['cancelled'] && !$d['hosts'] && $group !== 'vergangen' ? 'mangel' : '', 'dotTitle' => 'Wirt fehlt',
            'class' => $d['cancelled'] ? 'past' : '', 'selected' => $sel && (int) $sel['id'] === (int) $d['id']], $groups[$group][2]),
        'empty' => ['kommend' => 'Keine kommenden Termine.' . ($write ? ' Mit „Neuer Termin“ lässt sich auch eine Serie anlegen, z. B. alle 2 Wochen.' : ''),
            'offen' => 'Alle kommenden Stammtische haben einen Wirt.', 'vergangen' => 'Noch keine vergangenen Termine.'][$group]],
    'detail' => $detail,
    'detailEmpty' => 'Termin wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
