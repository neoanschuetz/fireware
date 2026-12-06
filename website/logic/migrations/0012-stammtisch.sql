-- Stammtisch (Anwendung pages/admin/stammtisch/, logic/stammtisch.php): Termine mit einem oder mehreren Wirten. Ein Wirt ist eine Person
-- aus der Kartei, ein Benutzerkonto (wer sich selbst einträgt) oder ein fremder Name. Wird die Person oder das Konto gelöscht, fällt der
-- Eintrag mit weg (kein Name bleibt zurück). reminded: an diesem Tag wurde „Wirt fehlt“ gemeldet; ein neuer Wirt setzt es zurück.
-- Neues Recht „Stammtisch“ (stammtisch, am Ende des SET, damit die gespeicherten Werte gleich bleiben): Lesen = sehen und sich selbst
-- eintragen, Schreiben = verwalten. Vorbelegt bekommt es nur, wer Benutzer und Rollen schreiben darf (Admin), mit Schreiben.
SET @done := (SELECT COUNT(*) FROM schema_migrations WHERE name = '0012-stammtisch');
SET @sql := IF(
    (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'permissions') NOT LIKE '%''stammtisch''%',
    'ALTER TABLE roles
        MODIFY permissions      SET(''benutzer'', ''einsaetze'', ''termine'', ''inhalte'', ''uebungen'', ''fahrzeuge'', ''kasse'', ''geraete'', ''maengel'', ''mitglieder'', ''personal'', ''dokumente'', ''galerie'', ''mcp'', ''jugend'', ''stammtisch'') NOT NULL DEFAULT '''',
        MODIFY read_permissions SET(''benutzer'', ''einsaetze'', ''termine'', ''inhalte'', ''uebungen'', ''fahrzeuge'', ''kasse'', ''geraete'', ''maengel'', ''mitglieder'', ''personal'', ''dokumente'', ''galerie'', ''mcp'', ''jugend'', ''stammtisch'') NOT NULL DEFAULT ''''',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE roles SET permissions = CONCAT(permissions, ',stammtisch') WHERE @done = 0 AND FIND_IN_SET('benutzer', permissions) AND NOT FIND_IN_SET('stammtisch', permissions);

CREATE TABLE IF NOT EXISTS st_dates (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    date       DATE NOT NULL,
    time       TIME NULL,
    place      VARCHAR(120) NOT NULL DEFAULT '',
    note       TEXT NOT NULL,
    cancelled  TINYINT(1) NOT NULL DEFAULT 0,
    reminded   DATE NULL,
    created_by INT UNSIGNED NULL,
    KEY st_dates_date (date),
    CONSTRAINT st_dates_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS st_hosts (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    date_id    INT UNSIGNED NOT NULL,
    person_id  INT UNSIGNED NULL,
    user_id    INT UNSIGNED NULL,
    name       VARCHAR(120) NOT NULL DEFAULT '',
    UNIQUE KEY st_hosts_date_person (date_id, person_id),
    UNIQUE KEY st_hosts_date_user (date_id, user_id),
    CONSTRAINT st_hosts_date FOREIGN KEY (date_id) REFERENCES st_dates (id) ON DELETE CASCADE,
    CONSTRAINT st_hosts_person FOREIGN KEY (person_id) REFERENCES mb_people (id) ON DELETE CASCADE,
    CONSTRAINT st_hosts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0012-stammtisch');
