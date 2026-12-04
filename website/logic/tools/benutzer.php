<?php
// Legt auf der Kommandozeile einen Benutzer an oder setzt sein Passwort und seine Rolle neu, z. B. den ersten Admin:
//   php logic/tools/benutzer.php kommandant@example.de          (fragt Passwort und Rolle ab)
// Das Passwort wird verdeckt eingegeben oder, ohne Terminal, aus der ersten Zeile der Eingabe gelesen.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';

$email = mb_strtolower(trim($argv[1] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) exit("Aufruf: php logic/tools/benutzer.php <e-mail>\n");
$tty = stream_isatty(STDIN);
$ask = function (string $prompt, bool $hidden = false) use ($tty): string {
    if ($tty) echo $prompt;
    if ($hidden && $tty) shell_exec('stty -echo');
    $line = rtrim((string) fgets(STDIN), "\r\n");
    if ($hidden && $tty) { shell_exec('stty echo'); echo "\n"; }
    return $line;
};

$roles = db()->query('SELECT id, name FROM roles ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$name = trim($ask('Name: '));
$password = $ask('Passwort (mindestens 12 Zeichen, drei Arten gemischt): ', true);
if ($weak = auth_password_problem($password, $email)) exit("$weak\n");
if ($tty && $ask('Noch einmal: ', true) !== $password) exit("Die Passwörter stimmen nicht überein.\n");
if ($tty) foreach ($roles as $id => $name) echo "  $id  $name\n";
$role = (int) $ask('Rolle (Nummer, leer = 1 Admin): ') ?: 1;
if (!isset($roles[$role])) exit("Diese Rolle gibt es nicht.\n");

db()->prepare('INSERT INTO users (email, name, password_hash, role_id) VALUES (?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE name = IF(VALUES(name) = \'\', name, VALUES(name)), password_hash = VALUES(password_hash), role_id = VALUES(role_id)')
    ->execute([$email, $name, password_hash($password, PASSWORD_DEFAULT), $role]);
echo "$email: {$roles[$role]}, Passwort gesetzt.\n";
