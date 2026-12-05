-- Zugriffsprotokoll ohne Klardaten (fw_audit in logic/db.php): Anmeldungen, Exporte, Änderungen an Personen, Benutzern und Rollen.
-- target: Art oder Seite (z. B. person, mitglieder/export.php), target_id: Nummer des Objekts. Einträge älter als 12 Monate fallen weg.
CREATE TABLE IF NOT EXISTS audit_log (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    user_id    INT UNSIGNED NULL,
    action     VARCHAR(40) NOT NULL,
    target     VARCHAR(60) NOT NULL DEFAULT '',
    target_id  INT UNSIGNED NULL,
    KEY audit_log_time (created_at),
    CONSTRAINT audit_log_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0007-zugriffsprotokoll');
