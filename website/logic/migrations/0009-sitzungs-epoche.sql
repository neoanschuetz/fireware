-- Sitzungs-Epoche: zählt bei neuem Passwort, Zurücksetzen und „überall abmelden“ hoch (auth_end_sessions in logic/auth.php).
-- Jede Sitzung merkt sich den Stand bei der Anmeldung; passt er nicht mehr, ist sie abgemeldet – auch auf anderen Geräten.
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'session_epoch') = 0,
    'ALTER TABLE users ADD COLUMN session_epoch INT UNSIGNED NOT NULL DEFAULT 0',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0009-sitzungs-epoche');
