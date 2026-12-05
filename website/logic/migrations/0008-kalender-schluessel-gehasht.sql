-- Kalender-Abo: der geheime Schlüssel steht nur noch als SHA-256-Hash in der Datenbank (wie Passwort-Links und MCP-Schlüssel).
-- Bestehende Schlüssel werden umgerechnet, vorhandene Abos gelten also weiter; anzeigen lässt sich ein Link nur direkt nach dem Erzeugen.
SET @old := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tm_feeds' AND COLUMN_NAME = 'token');
SET @new := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tm_feeds' AND COLUMN_NAME = 'token_hash');

SET @sql := IF(@old = 1 AND @new = 0, 'ALTER TABLE tm_feeds ADD COLUMN token_hash CHAR(64) NULL AFTER user_id', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := IF(@old = 1, 'UPDATE tm_feeds SET token_hash = SHA2(token, 256)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := IF(@old = 1, 'ALTER TABLE tm_feeds DROP COLUMN token, MODIFY token_hash CHAR(64) NOT NULL, ADD UNIQUE KEY tm_feeds_token (token_hash)', 'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0008-kalender-schluessel-gehasht');
