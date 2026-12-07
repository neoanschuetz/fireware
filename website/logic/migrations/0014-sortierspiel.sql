-- Sortierspiel (logic/sortierspiel.php): ein Gerät aus der Inventur wird genannt, man tippt das Fach an, in dem es liegt.
-- Angemeldete legen Spiele an (pages/admin/spiel/): Name, Standorte (jeweils samt allem darunter) und Zahl der Runden; der Spielcode
-- (code) öffnet das Spiel öffentlich ohne Anmeldung (pages/spiel/?code=…). places: Standort-IDs, durch Komma getrennt.
CREATE TABLE IF NOT EXISTS sp_games (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code       CHAR(6) NOT NULL,
    name       VARCHAR(80) NOT NULL,
    places     VARCHAR(1000) NOT NULL,
    rounds     TINYINT UNSIGNED NOT NULL DEFAULT 10,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY sp_games_code (code),
    CONSTRAINT sp_games_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0014-sortierspiel');
