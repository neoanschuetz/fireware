<?php
// Termine als Explorer (fw_explorer in admin.php): eine Liste aller Termine, links als Filter der Zeitraum (alle, kommende,
// vergangene) und die Art (Feuerwehr, Jugendfeuerwehr, Verein), beide kombinierbar. Kommende stehen oben (der nächste zuerst),
// darunter die vergangenen (der letzte zuerst). ?zeit=kommend|vergangen, ?art=…, ?id=…; ?vergangen (alte Links) = ?zeit=vergangen.
// Anlegen und Bearbeiten als Fenster (termin.php). Öffentliche stehen auch auf der Website.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../termine.php';
$user = auth_require('../../login.php', 'termine');
$zeit = isset($_GET['vergangen']) ? 'vergangen' : (in_array($_GET['zeit'] ?? '', ['kommend', 'vergangen'], true) ? $_GET['zeit'] : null);
$kind = isset(TM_KINDS[$_GET['art'] ?? '']) ? $_GET['art'] : null;
$upcoming = tm_list(true);
$before = tm_list(false);
$today = date('Y-m-d');
$byTime = fn(?string $z) => $z === 'kommend' ? $upcoming : ($z === 'vergangen' ? $before : array_merge($upcoming, $before));
$ofKind = fn(array $rows, ?string $k) => array_values(array_filter($rows, fn($d) => !$k || $d['kind'] === $k));
$list = $ofKind($byTime($zeit), $kind);
$sel = null;
if (isset($_GET['id'])) foreach (array_merge($upcoming, $before) as $d) if ((int) $d['id'] === (int) $_GET['id']) $sel = $d;
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = $sel ? $sel['title'] : 'Termine';
$bare = true;
require __DIR__ . '/../../../admin.php';

$days = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
$url = fn(array $p) => 'index.php' . (($q = http_build_query(array_filter($p, fn($v) => $v !== null))) ? "?$q" : '');
$keep = fn(array $p) => $url($p + ['zeit' => $zeit, 'art' => $kind]);
// Zeitraum und Art als zwei Filtergruppen; die Zahlen gelten jeweils mit dem anderen Filter. Die gewählte Art nochmals antippen hebt sie auf.
$filters = [];
foreach (['' => ['Alle', 'calendar'], 'kommend' => ['Kommende', 'clock'], 'vergangen' => ['Vergangene', 'archive']] as $z => [$label, $icon])
    $filters[] = [$label, $url(['zeit' => $z ?: null, 'art' => $kind]), $icon, 'count' => count($ofKind($byTime($z ?: null), $kind)), 'current' => $zeit === ($z ?: null)];
$first = true;
foreach (TM_KINDS as $k => $label) {
    $filters[] = [$label, $url(['zeit' => $zeit, 'art' => $kind === $k ? null : $k]), 'folder', 'count' => count($ofKind($byTime($zeit), $k)), 'current' => $kind === $k, 'sep' => $first];
    $first = false;
}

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
if (!$user['device']) $tools[] = ['calendar', 'Kalender abonnieren', '../konto.php#kalender']; // Gerätekonten haben kein Mein Konto
$tools[] = ['website', 'Auf der Website', $kind === 'verein' ? '../../verein/veranstaltungen.php' : '../../feuerwehr/termine.php', true];
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Filter', 'items' => $filters],
    'list' => ['label' => 'Termine', 'title' => implode(' · ', array_filter([['kommend' => 'Kommende Termine', 'vergangen' => 'Vergangene Termine'][$zeit ?? ''] ?? 'Termine', $kind ? TM_KINDS[$kind] : ''])),
        'back' => $keep(['baum' => '']),
        'items' => array_map(fn($d) => [$d['title'], $keep(['id' => $d['id']]), 'calendar',
            'sub' => implode(' · ', array_filter([$d['place'], $kind ? '' : TM_KINDS[$d['kind']], ($r = $for($d)) ? "für $r" : ''])),
            'meta' => date('d.m.Y', strtotime($d['date'])) . ($d['time'] ? ' ' . substr($d['time'], 0, 5) : '') . ($d['is_public'] ? '' : ' · intern'),
            'class' => $d['date'] < $today ? 'past' : '', 'selected' => $sel && (int) $sel['id'] === (int) $d['id']], $list),
        'empty' => ['kommend' => 'Keine kommenden Termine.', 'vergangen' => 'Keine vergangenen Termine.'][$zeit ?? ''] ?? 'Keine Termine.'],
    'detail' => $detail,
    'detailEmpty' => 'Termin wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
