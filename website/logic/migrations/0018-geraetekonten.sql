-- Gerätekonten (z. B. ein iPad im Fahrzeug): normale Benutzerkonten mit Rolle und Rechten, die sich statt mit E-Mail, Passwort und
-- zweitem Faktor mit einer 6-stelligen PIN anmelden – aber nur über ihren Einrichtungslink (admin/geraet.php?k=device_key), der das
-- Konto vorauswählt; Schlüssel und PIN zusammen sind die zwei Faktoren. pin_hash wie ein Passwort-Hash; idle_minutes: nach so vielen
-- Minuten ohne Bedienung fragt das Gerät die PIN erneut. email ist bei Gerätekonten ein Platzhalter (…@geraete.invalid, bekommt keine Mail).
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'device_key') = 0,
    'ALTER TABLE users ADD COLUMN device_key CHAR(32) NULL, ADD COLUMN pin_hash VARCHAR(255) NULL, ADD COLUMN idle_minutes SMALLINT UNSIGNED NULL, ADD UNIQUE KEY users_device_key (device_key)',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0018-geraetekonten');
