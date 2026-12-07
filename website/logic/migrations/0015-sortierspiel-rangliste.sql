-- Sortierspiel: gespielt werden immer alle Geräte (der Stand bleibt im Browser), die Zahl der Runden je Spiel entfällt.
-- Rangliste je Spiel mit Code (sp_scores): wer ein Spiel beendet, kann sich mit einem Namen eintragen (ohne Konto). Ein Name, der in
-- diesem Spiel schon steht (Groß-/Kleinschreibung egal), sammelt weiter: Punkte und Zeit (Sekunden) werden addiert, plays zählt mit.
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sp_games' AND COLUMN_NAME = 'rounds') > 0,
    'ALTER TABLE sp_games DROP COLUMN rounds',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS sp_scores (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    game_id    INT UNSIGNED NOT NULL,
    name       VARCHAR(40) NOT NULL,
    points     INT UNSIGNED NOT NULL DEFAULT 0,
    seconds    INT UNSIGNED NOT NULL DEFAULT 0,
    plays      INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY sp_scores_name (game_id, name),
    KEY sp_scores_rank (game_id, points, seconds),
    CONSTRAINT sp_scores_game FOREIGN KEY (game_id) REFERENCES sp_games (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0015-sortierspiel-rangliste');
