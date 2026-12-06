<?php
// Kalender-Abo der Termine (logic/termine.php): /kalender.ics = die öffentlichen, /kalender.ics?k=<Link aus Mein Konto> = auch die internen
// für alle und für die Rolle des Kontos. Kalender-Apps rufen das regelmäßig ab. Nur Datenbank, ohne Sitzung.
require __DIR__ . '/../termine.php';
require __DIR__ . '/../stammtisch.php';
$k = $_GET['k'] ?? null;
try {
    $user = is_string($k) ? tm_feed_user($k) : null;
    if ($k !== null && !$user) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("Diesen Abo-Link gibt es nicht (mehr). Den aktuellen gibt es in FIREWARE unter Mein Konto.\n"); }
    $dates = tm_feed_dates($user ? (int) $user['role_id'] : null);
    // Stammtisch für Konten, deren Rolle ihn sehen darf (intern, mit Wirt in der Beschreibung)
    if ($user && st_role_can((int) $user['role_id'])) {
        $dates = array_merge($dates, st_feed_dates(TM_FEED_PAST_DAYS));
        usort($dates, fn($a, $b) => [$a['date'], (string) $a['time']] <=> [$b['date'], (string) $b['time']]);
    }
} catch (Throwable) {
    http_response_code(503);
    exit;
}
$host = parse_url((require __DIR__ . '/../config.php')['url'] ?: 'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST) ?: 'localhost';
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="ff-mariakirchen.ics"');
header('X-Robots-Tag: noindex');
header('Cache-Control: ' . ($user ? 'private, ' : '') . 'max-age=900');
echo tm_ics($dates, $user ? 'FF Mariakirchen' : 'FF Mariakirchen (öffentlich)', $host);
