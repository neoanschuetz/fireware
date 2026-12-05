<?php
// Lokale Vorschau: php -S 127.0.0.1:8017 -t website website/logic/router.php
// Macht, was auf dem Webserver die .htaccess macht: jede Adresse führt zur gleichnamigen Seite in pages/;
// design/, assets/ und die Skripte in logic/ werden direkt ausgeliefert.
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$pages = __DIR__ . '/pages';
$notFound = function () use ($pages): void {
    $_SERVER['SCRIPT_FILENAME'] = $pages . '/404.php'; // wie ErrorDocument in der .htaccess
    require $pages . '/404.php';
};
// Nur Aufrufe über localhost oder eine IP-Adresse (Schutz gegen DNS-Rebinding: eine fremde Website könnte sonst über ihren
// Namen den lokalen Server auslesen); keine Pfade mit .., . oder //
$host = preg_replace('~:\d+$~', '', strtolower($_SERVER['HTTP_HOST'] ?? ''));
if ($host !== 'localhost' && !filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) { http_response_code(403); exit('Nur über localhost oder eine IP-Adresse.'); }
if (preg_match('~(^|/)\.\.?(/|$)|//~', $path)) { $notFound(); return; }
// Statische Dateien nur aus den freigegebenen Ordnern, geprüft am aufgelösten Pfad
$static = '~^/(design/|assets/(?!originale/)|logic/([a-z]+\.js$|vendor/(?!phpmailer/))|robots\.txt$)~';
if (preg_match($static, $path)) {
    $root = dirname(__DIR__);
    $real = realpath($root . $path);
    if ($real !== false && str_starts_with($real, "$root/") && preg_match($static, substr($real, strlen($root)))) return false;
    $notFound();
    return;
}

// Fahrzeugseiten stehen nicht als Datei da: /fahrzeuge/<slug>.php ist pages/fahrzeuge/fahrzeug.php (wie in der .htaccess)
if (preg_match('~^/fahrzeuge/([a-z0-9-]+)\.php$~', $path, $m) && !is_file($pages . $path)) { $_GET['id'] = $m[1]; $path = '/fahrzeuge/fahrzeug.php'; }
if (preg_match('~^/jugendfeuerwehr/uebungen/(\d+)-([a-z0-9-]+)\.php$~', $path, $m)) { $_GET['id'] = $m[1]; $_GET['slug'] = "$m[1]-$m[2].php"; $path = '/jugendfeuerwehr/uebungen/uebung.php'; }
if ($path === '/sitemap.xml') $path = '/sitemap.php';
if ($path === '/kalender.ics') $path = '/kalender.php';
$file = realpath($pages . $path);
if ($file !== false && is_dir($file)) {
    if (!str_ends_with($path, '/')) { header('Location: ' . $path . '/', true, 301); return; }
    $file = realpath($file . '/index.php');
}
// Nur Seiten aus pages/, auch wenn die Adresse mit ../ herausführen will
if ($file === false || !str_starts_with($file, $pages . '/') || !str_ends_with($file, '.php')) {
    $notFound();
    return;
}
$_SERVER['SCRIPT_FILENAME'] = $file; // daran erkennt header.php, welche Seite läuft
chdir(dirname($file));
require $file;
