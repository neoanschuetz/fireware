<?php
// Termine als Explorer (fw_explorer in admin.php): links Kommende und Vergangene, darunter je Art (Feuerwehr, Jugendfeuerwehr,
// Verein) als Filter; in der Mitte die Termine (kommende: der nächste zuerst, vergangene: der letzte zuerst), rechts der gewählte.
// ?vergangen, ?art=…, ?id=…; Anlegen und Bearbeiten als Fenster (termin.php). Öffentliche stehen auch auf der Website.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../termine.php';
$user = auth_require('../../login.php', 'termine');
$past = isset($_GET['vergangen']);
$kind = isset(TM_KINDS[$_GET['art'] ?? '']) ? $_GET['art'] : null;
$upcoming = tm_list(true);
$before = tm_list(false);
$list = array_values(array_filter($past ? $before : $upcoming, fn($d) => !$kind || $d['kind'] === $kind));
$sel = null;
if (isset($_GET['id'])) foreach (array_merge($upcoming, $before) as $d) if ((int) $d['id'] === (int) $_GET['id']) $sel = $d;
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = $sel ? $sel['title'] : ($past ? 'Vergangene Termine' : 'Termine');
$bare = true;
require __DIR__ . '/../../../admin.php';

$days = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
$keep = fn(array $p) => 'index.php?' . http_build_query(array_filter($p + ['vergangen' => $past ? '' : null, 'art' => $kind], fn($v) => $v !== null));
$branch = function (bool $isPast, array $rows) use ($past, $kind) {
    $base = $isPast ? 'index.php?vergangen' : 'index.php';
    $children = [];
    foreach (TM_KINDS as $k => $label) {
        $n = count(array_filter($rows, fn($d) => $d['kind'] === $k));
        if ($n) $children[] = [$label, $base . ($isPast ? '&' : '?') . "art=$k", 'folder', 'count' => $n, 'current' => $past === $isPast && $kind === $k];
    }
    return [$isPast ? 'Vergangene' : 'Kommende', $base, $isPast ? 'archive' : 'calendar', 'count' => count($rows), 'current' => $past === $isPast && !$kind,
        'children' => $past === $isPast ? $children : []];
};

$roleMap = tm_role_map();
$roleNames = roles();
$for = fn(array $d) => ($r = $roleMap[(int) $d['id']] ?? []) ? implode(', ', array_intersect_key($roleNames, array_flip($r))) : '';
$write = auth_can_write('termine');
$tools = $write ? [['plus', 'Neuer Termin', 'termin.php?neu']] : [];
$detail = null;
if ($sel) {
    if ($write) $tools[] = ['edit', 'Bearbeiten', "termin.php?id={$sel['id']}", false, true];
    $html = '<dl><dt>Datum</dt><dd>' . $days[(int) date('w', strtotime($sel['date']))] . ', ' . date('d.m.Y', strtotime($sel['date'])) . '</dd>'
        . '<dt>Uhrzeit</dt><dd>' . ($sel['time'] ? substr($sel['time'], 0, 5) . ' Uhr' : '–') . '</dd>'
        . '<dt>Ort</dt><dd>' . $h($sel['place'] ?: '–') . '</dd>'
        . '<dt>Art</dt><dd>' . TM_KINDS[$sel['kind']] . '</dd>'
        . '<dt>Sichtbar</dt><dd>' . ($sel['is_public'] ? 'öffentlich, auf der Website' : 'intern, FIREWARE und Kalender-Abo') . '</dd>'
        . '<dt>Für</dt><dd>' . $h($for($sel) ?: 'alle') . '</dd></dl>';
    $html .= $sel['note'] !== '' ? '<h2>Hinweis</h2><p class="note">' . nl2br($h($sel['note'])) . '</p>' : '';
    $detail = ['title' => $sel['title'], 'back' => $keep([]), 'html' => $html];
}
$tools[] = ['calendar', 'Kalender abonnieren', '../konto.php#kalender'];
$tools[] = ['website', 'Auf der Website', $kind === 'verein' ? '../../verein/veranstaltungen.php' : '../../feuerwehr/termine.php', true];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Termine', 'items' => [$branch(false, $upcoming), $branch(true, $before)]],
    'list' => ['label' => 'Termine', 'title' => ($past ? 'Vergangene' : 'Kommende') . ($kind ? ' · ' . TM_KINDS[$kind] : ''), 'back' => $keep(['baum' => '']),
        'items' => array_map(fn($d) => [$d['title'], $keep(['id' => $d['id']]), 'calendar',
            'sub' => implode(' · ', array_filter([$d['place'], $kind ? '' : TM_KINDS[$d['kind']], ($r = $for($d)) ? "für $r" : ''])),
            'meta' => date('d.m.Y', strtotime($d['date'])) . ($d['time'] ? ' ' . substr($d['time'], 0, 5) : '') . ($d['is_public'] ? '' : ' · intern'),
            'selected' => $sel && (int) $sel['id'] === (int) $d['id']], $list),
        'empty' => $past ? 'Keine vergangenen Termine.' : 'Keine kommenden Termine.'],
    'detail' => $detail,
    'detailEmpty' => 'Termin wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
