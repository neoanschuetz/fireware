<?php
// Seitenkopf von FIREWARE, dem Verwaltungsbereich: dieselbe Kopfzeile wie auf der Website, nur mit eigenem Inhalt.
// Die Seite hat vorher auth.php eingebunden, $user = auth_require(...) und $title gesetzt.
// FIREWARE lässt sich als App auf den Home-Bildschirm legen (manifest.php, sw.php) und startet in der Auswahl der Anwendungen.
// Kopfzeile: je Anwendung, die der Angemeldete nutzen darf, ein Menü mit ihren Unterpunkten (apps.php), Gruppen
// klappen seitlich auf; mit nur einem Unterpunkt ein einfacher Link. Der Name links führt zum Start.
function fw_prefix(array $pages): array {
    $out = [];
    foreach ($pages as $path => $entry) $out["admin/$path"] = is_array($entry) ? [$entry[0], fw_prefix($entry[1])] + $entry : $entry;
    return $out;
}
function fw_paths(array $pages): array {
    $all = [];
    foreach ($pages as $path => $entry) $all = array_merge($all, [$path], is_array($entry) ? fw_paths($entry[1]) : []);
    return $all;
}
$inAdmin = ltrim(str_replace('\\', '/', substr(realpath($_SERVER['SCRIPT_FILENAME']), strlen(realpath(__DIR__ . '/pages/admin')))), '/');
$nav = [];
$fwApps = array_filter(require __DIR__ . '/apps.php', fn($a) => auth_can($a['can']));
foreach ($fwApps as $fwApp) $nav[$fwApp['name']] = fw_prefix($fwApp['pages']());
// Seite ohne eigenen Unterpunkt: dem zugeordneten, falls man den sehen darf, sonst dem ersten der Anwendung, in deren Ordner sie liegt
$navPaths = fw_paths(array_merge(...array_values($nav)));
if (!in_array("admin/$inAdmin", $navPaths, true)) foreach ($fwApps as $fwApp) {
    if (!isset($fwApp['href']) || !str_starts_with($inAdmin, $fwApp['href'])) continue;
    $to = 'admin/' . ($fwApp['navAs'][$inAdmin] ?? '');
    $navAs = in_array($to, $navPaths, true) ? $to : array_key_first($nav[$fwApp['name']]);
}
$brand = ['href' => 'admin/', 'sub' => 'FIREWARE'];
$account = $user;
$app = str_repeat('../', substr_count($inAdmin, '/'));
$head = '<link rel="manifest" href="' . $app . 'manifest.php"><meta name="theme-color" content="#191e28">'
    . '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">'
    . '<meta name="apple-mobile-web-app-title" content="FIREWARE"><link rel="apple-touch-icon" href="' . $app . '../assets/app/icon-180.png">'
    . '<script src="' . $app . '../logic/dialog.js" defer></script><script src="' . $app . '../logic/dokumente.js" defer></script>'
    . '<script>if ("serviceWorker" in navigator) navigator.serviceWorker.register("' . $app . 'sw.php").catch(() => {});</script>';
require __DIR__ . '/header.php';
