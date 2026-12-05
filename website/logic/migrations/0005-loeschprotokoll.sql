-- Löschprotokoll der Mitgliederkartei, ohne Klardaten: wer wann welche Person (nur die Nummer) gelöscht oder anonymisiert hat.
-- anonymisiert: die Person hatte Kassendaten (Beiträge, Buchungen), die aufbewahrt werden müssen; nur Name und Akte sind weg.
CREATE TABLE IF NOT EXISTS mb_deletions (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    person_id  INT UNSIGNED NOT NULL,
    mode       ENUM('geloescht', 'anonymisiert') NOT NULL,
    user_id    INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT mb_deletions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0005-loeschprotokoll');
