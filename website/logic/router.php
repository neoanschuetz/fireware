<?php
// Lokale Vorschau: php -S 127.0.0.1:8017 -t website website/logic/router.php
// Macht, was auf dem Webserver die .htaccess macht: jede Adresse führt zur gleichnamigen Seite in pages/;
// design/, assets/ und die Skripte in logic/ werden direkt ausgeliefert.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('~^/(design/|assets/(?!originale/)|logic/([a-z]+\.js$|vendor/(?!phpmailer/))|(robots\.txt|sitemap\.xml)$)~', $path)) return false;

$pages = __DIR__ . '/pages';
$file = realpath($pages . $path);
if ($file !== false && is_dir($file)) {
    if (!str_ends_with($path, '/')) { header('Location: ' . $path . '/', true, 301); return; }
    $file = realpath($file . '/index.php');
}
// Nur Seiten aus pages/, auch wenn die Adresse mit ../ herausführen will
if ($file === false || !str_starts_with($file, $pages . '/') || !str_ends_with($file, '.php')) {
    http_response_code(404);
    echo 'Nicht gefunden';
    return;
}
$_SERVER['SCRIPT_FILENAME'] = $file; // daran erkennt header.php, welche Seite läuft
chdir(dirname($file));
require $file;
