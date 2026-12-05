-- Standorte als frei gezeichnete Bereiche (Vielecke) auf dem Foto des übergeordneten Standorts:
-- area = JSON [[x, y], …] in Prozent des Fotos. Bisherige Kästen (x, y, w, h) werden zu Rechtecken übernommen;
-- die alten Spalten bleiben stehen, bis keine ältere Version sie mehr braucht.
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gw_locations' AND COLUMN_NAME = 'area') = 0,
    'ALTER TABLE gw_locations ADD COLUMN area TEXT NULL AFTER h',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE gw_locations
   SET area = CONCAT('[[', x, ',', y, '],[', x + w, ',', y, '],[', x + w, ',', y + h, '],[', x, ',', y + h, ']]')
 WHERE area IS NULL AND x IS NOT NULL AND y IS NOT NULL AND w IS NOT NULL AND h IS NOT NULL;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0002-bereiche-auf-fotos');
