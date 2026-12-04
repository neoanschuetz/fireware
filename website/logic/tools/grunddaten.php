<?php
// Baut das Starterskript grunddaten.sql neben website/ (nicht in Git) für eine neue Datenbank, auch auf dem Server: erst ALLE
// Tabellen der gewählten Datenbank löschen, dann den Grundstand tools/schema.sql einspielen, dann den ersten Admin anlegen.
// Die Migrationen (logic/migrations/) spielt die Website beim ersten Aufruf selbst ein.
//   php logic/tools/grunddaten.php
// Der Admin (E-Mail, Passwort-Hash) wird aus der bisherigen grunddaten.sql übernommen; gibt es keine, entsteht ein Zufallspasswort,
// das einmal ausgegeben wird.
if (PHP_SAPI !== 'cli') exit;
$target = dirname(__DIR__, 3) . '/grunddaten.sql';
$schema = file_get_contents(__DIR__ . '/schema.sql');

$admin = null;
if (is_file($target)) foreach (file($target) as $line) if (str_starts_with($line, 'INSERT IGNORE INTO users')) $admin = rtrim($line);
if (!$admin) {
    $chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $pw = '';
    for ($i = 0; $i < 18; $i++) $pw .= $chars[random_int(0, strlen($chars) - 1)] . ($i % 6 === 5 && $i < 17 ? '-' : '');
    $admin = "INSERT IGNORE INTO users (email, name, password_hash, role_id) VALUES ('info@ff-mariakirchen.de', 'Administrator', '" . password_hash($pw, PASSWORD_DEFAULT) . "', 1);";
    echo "Neuer erster Admin: info@ff-mariakirchen.de / $pw (nach der ersten Anmeldung ändern)\n";
}

$out = <<<SQL
-- Starterskript für FIREWARE: in phpMyAdmin die Datenbank von FIREWARE auswählen, dann Importieren → diese Datei.
-- ACHTUNG: löscht zuerst ALLE Tabellen dieser Datenbank mit allen Daten und legt dann alles neu an. Nur in die Datenbank
-- von FIREWARE einspielen, nie in eine, die noch etwas anderes enthält (z. B. die alte Website).
-- Angelegt werden alle Tabellen, Rollen, Mustertexte, Dokumentkategorien, Alben, die drei Fahrzeuge mit Bildern
-- (Dateien in assets/galerie/) und der erste Admin. NICHT in Git (enthält den Passwort-Hash des ersten Admins).
-- Gebaut mit: php logic/tools/grunddaten.php. Danach die Website einmal aufrufen: sie spielt die Migrationen (logic/migrations/) ein;
-- dafür braucht ihr Datenbank-Benutzer CREATE, ALTER, INDEX und REFERENCES.

-- 1. Alles löschen, was in dieser Datenbank liegt (auch Tabellen älterer Fassungen)
SET FOREIGN_KEY_CHECKS = 0;
SET SESSION group_concat_max_len = 1000000;
SET @fw_tables = (SELECT GROUP_CONCAT(CONCAT('`', table_name, '`')) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE');
SET @fw_drop = IFNULL(CONCAT('DROP TABLE IF EXISTS ', @fw_tables), 'DO 0');
PREPARE fw_stmt FROM @fw_drop;
EXECUTE fw_stmt;
DEALLOCATE PREPARE fw_stmt;
SET FOREIGN_KEY_CHECKS = 1;

-- 2. Alles neu anlegen
$schema

-- 3. Erster Admin (Rolle 1 = Admin). Passwort nach der ersten Anmeldung unter „Mein Konto“ ändern.
$admin

SQL;
file_put_contents($target, $out);
echo "Geschrieben: $target (" . substr_count($schema, 'CREATE TABLE') . " Tabellen)\n";
