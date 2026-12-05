-- Authenticator-Schlüssel werden mit SECRET_KEY (logic/.env) verschlüsselt gespeichert; verschlüsselt sind sie länger als 64 Zeichen.
SET @sql := IF(
    (SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'totp_secret') < 255,
    'ALTER TABLE users MODIFY totp_secret VARCHAR(255) NULL',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0006-totp-verschluesselt');
