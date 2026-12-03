<?php
// Sitemap für Suchmaschinen (/sitemap.xml führt per .htaccess bzw. router.php hierher): alle öffentlichen Seiten, die Fahrzeugseiten
// und jede öffentliche Übung der Jugendfeuerwehr, jeweils mit dem letzten Änderungsdatum, wo es eines gibt.
require_once __DIR__ . '/../jugendfeuerwehr.php';
require_once __DIR__ . '/../inhalte.php';
$site = rtrim((string) ((require __DIR__ . '/../config.php')['url'] ?? ''), '/')
    ?: (((($_SERVER['HTTPS'] ?? 'off') !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
$urls = array_fill_keys(['', 'feuerwehr/einsaetze.php', 'feuerwehr/termine.php', 'fahrzeuge/', 'jugendfeuerwehr/uebungen/', 'jugendfeuerwehr/videos/', 'verein/veranstaltungen.php'], null);
try {
    $changed = db()->query('SELECT page, updated_at FROM ct_pages')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (CT_PAGES as $page => $x) $urls[preg_replace('~index\.php$~', '', $page)] = $changed[$page] ?? null;
    foreach (require __DIR__ . '/../vehicles.php' as $slug => $v) if ($v['public']) $urls["fahrzeuge/$slug.php"] = null;
    foreach (jf_exercises(false) as $e) $urls['jugendfeuerwehr/uebungen/' . jf_slug($e)] = $e['updated_at'];
} catch (Throwable) {
    // ohne Datenbank nur die festen Seiten
}
if ((require __DIR__ . '/../config.php')['noindex']) $urls = []; // Test-Domain: nichts anbieten
header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach ($urls as $path => $modified) {
    echo '  <url><loc>', htmlspecialchars("$site/$path", ENT_XML1), '</loc>', $modified ? '<lastmod>' . date('Y-m-d', strtotime($modified)) . '</lastmod>' : '', "</url>\n";
}
echo "</urlset>\n";
