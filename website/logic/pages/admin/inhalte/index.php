<?php
// Textseiten als Explorer (fw_explorer in admin.php): links die Bereiche der Website, in der Mitte die Textseiten mit Stand,
// rechts die gewählte mit gerenderter Vorschau. Bearbeitet wird auf der eigenen Seite seite.php (Markdown, kein Fenster).
// ?bereich=…, ?seite=… Seiten und Standardtexte: CT_PAGES in logic/inhalte.php.
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../inhalte.php';
$user = auth_require('../../login.php', 'inhalte');
$saved = [];
foreach (db()->query("SELECT p.page, p.updated_at, COALESCE(NULLIF(u.name, ''), u.email) AS who FROM ct_pages p LEFT JOIN users u ON u.id = p.updated_by") as $r) $saved[$r['page']] = $r;
// Bereich aus dem Pfad: wie das Menü der Website
$areaOf = fn(string $page) => match (true) {
    $page === 'index.php' => 'start',
    str_starts_with($page, 'feuerwehr/'), str_starts_with($page, 'jugendfeuerwehr/') => 'feuerwehr',
    str_starts_with($page, 'verein/') => 'verein',
    default => 'kontakt',
};
$areas = ['start' => 'Startseite', 'feuerwehr' => 'Feuerwehr', 'verein' => 'Verein', 'kontakt' => 'Kontakt und Rechtliches'];
$area = isset($areas[$_GET['bereich'] ?? '']) ? $_GET['bereich'] : null;
$sel = isset(CT_PAGES[$_GET['seite'] ?? '']) ? $_GET['seite'] : null;
if ($sel && !$area) $area = $areaOf($sel);
$pagesIn = array_filter(CT_PAGES, fn($p) => !$area || $areaOf($p) === $area, ARRAY_FILTER_USE_KEY);
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$title = $sel ? CT_PAGES[$sel][0] : 'Textseiten';
$bare = true;
require __DIR__ . '/../../../admin.php';

$state = fn(string $page) => isset($saved[$page]) ? 'geändert ' . date('d.m.Y', strtotime($saved[$page]['updated_at'])) . ($saved[$page]['who'] ? ' von ' . $saved[$page]['who'] : '') : 'Standardtext';
$url = fn(string $page) => preg_replace('~index\.php$~', '', $page);
$keep = fn(array $p) => 'index.php?' . http_build_query(array_filter($p + ['bereich' => $area], fn($v) => $v !== null));
$tree = [['Alle', 'index.php', 'text', 'count' => count(CT_PAGES), 'current' => !$area]];
foreach ($areas as $k => $label) $tree[] = [$label, "index.php?bereich=$k", 'folder', 'count' => count(array_filter(array_keys(CT_PAGES), fn($p) => $areaOf($p) === $k)), 'current' => $area === $k];

$tools = [];
$detail = null;
if ($sel) {
    if (auth_can_write('inhalte')) $tools[] = ['edit', 'Bearbeiten', 'seite.php?seite=' . urlencode($sel)];
    $tools[] = ['website', 'Auf der Website', '../../' . $url($sel), true];
    // Platzhalter nur benennen, die echten Daten setzt die Website ein
    $slots = array_map(fn($text) => fn() => '<p class="slot">' . $h("Hier stehen $text.") . '</p>', CT_PAGES[$sel][2]);
    $detail = ['title' => CT_PAGES[$sel][0], 'back' => $keep([]), 'html' => '<dl><dt>Stand</dt><dd>' . $h($state($sel)) . '</dd><dt>Adresse</dt><dd><a href="../../' . $h($url($sel)) . '" target="_blank">/'
        . $h($url($sel)) . '</a></dd></dl><h2>Vorschau</h2><div class="md-preview">' . ct_render(ct_text($sel), $slots, '../../') . '</div>'];
}
?>
<main class="page explorer-page">
<?= $topNav ?>
<?= fw_explorer([
    'tools' => $tools ?: [['website', 'Website ansehen', '../../', true]],
    'flash' => $flash,
    'tree' => ['label' => 'Bereiche', 'items' => $tree],
    'list' => ['label' => 'Textseiten', 'title' => $area ? $areas[$area] : 'Alle Textseiten', 'back' => $keep(['baum' => '']),
        'items' => array_map(fn($p) => [CT_PAGES[$p][0], $keep(['seite' => $p]), 'text', 'meta' => $state($p), 'dot' => isset($saved[$p]) ? 'ok' : '',
            'dotTitle' => 'geändert', 'selected' => $sel === $p], array_keys($pagesIn))],
    'detail' => $detail,
    'detailEmpty' => 'Textseite wählen.',
    'pane' => $sel ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
