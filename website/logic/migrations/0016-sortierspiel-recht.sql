-- Neues Recht „Sortierspiel“ (spiel, am Ende des SET, damit die gespeicherten Werte gleich bleiben): Lesen = Spiele und Ranglisten sehen,
-- mit eigenen Standorten spielen; Schreiben = Spiele mit Code anlegen, deaktivieren, löschen, Ranglisten pflegen. Bisher durfte jeder
-- Angemeldete alles davon. Vorbelegt: Schreiben für jede Rolle, die die Inventur schreiben darf, und Lesen für „Alle Angemeldeten“
-- (gw_settings all_read_permissions, Admin › Rollen): sehen und spielen dürfen weiter alle.
-- sp_games.active: ein deaktiviertes Spiel lässt sich mit seinem Code nicht mehr spielen, Rangliste und Code bleiben.
SET @done := (SELECT COUNT(*) FROM schema_migrations WHERE name = '0016-sortierspiel-recht');
SET @sql := IF(
    (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'permissions') NOT LIKE '%''spiel''%',
    'ALTER TABLE roles
        MODIFY permissions      SET(''benutzer'', ''einsaetze'', ''termine'', ''inhalte'', ''uebungen'', ''fahrzeuge'', ''kasse'', ''geraete'', ''maengel'', ''mitglieder'', ''personal'', ''dokumente'', ''galerie'', ''mcp'', ''jugend'', ''stammtisch'', ''spiel'') NOT NULL DEFAULT '''',
        MODIFY read_permissions SET(''benutzer'', ''einsaetze'', ''termine'', ''inhalte'', ''uebungen'', ''fahrzeuge'', ''kasse'', ''geraete'', ''maengel'', ''mitglieder'', ''personal'', ''dokumente'', ''galerie'', ''mcp'', ''jugend'', ''stammtisch'', ''spiel'') NOT NULL DEFAULT ''''',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE roles SET permissions = CONCAT(permissions, ',spiel') WHERE @done = 0 AND FIND_IN_SET('geraete', permissions) AND NOT FIND_IN_SET('spiel', permissions);
INSERT INTO gw_settings (name, value) SELECT 'all_read_permissions', 'spiel' FROM DUAL WHERE @done = 0
    ON DUPLICATE KEY UPDATE value = IF(FIND_IN_SET('spiel', gw_settings.value), gw_settings.value, CONCAT_WS(',', NULLIF(gw_settings.value, ''), 'spiel'));

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sp_games' AND COLUMN_NAME = 'active') = 0,
    'ALTER TABLE sp_games ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1 AFTER places',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0016-sortierspiel-recht');
