-- Anmeldesperre auch je Konto: Fehlversuche bei Passwort und Code zählen zusätzlich je E-Mail (nur als Hash).
-- Eine erfolgreiche Anmeldung löscht nur die Fehlversuche des eigenen Kontos, nicht die anderer von derselben IP.
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'login_attempts' AND COLUMN_NAME = 'account_hash') = 0,
    'ALTER TABLE login_attempts ADD COLUMN account_hash CHAR(64) NULL AFTER ip_hash, ADD INDEX (account_hash, attempted_at)',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0004-anmeldesperre-je-konto');
