-- 3D-Modell je Standort (model = Dateiname in logic/data/modelle/, wie photo) und die Markierung eines Standorts im
-- Modell des nächsten übergeordneten Standorts mit Modell (marker = JSON [x, y, z] in Koordinaten des Modells).
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gw_locations' AND COLUMN_NAME = 'model') = 0,
    'ALTER TABLE gw_locations ADD COLUMN model VARCHAR(80) NULL AFTER photo',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gw_locations' AND COLUMN_NAME = 'marker') = 0,
    'ALTER TABLE gw_locations ADD COLUMN marker VARCHAR(120) NULL AFTER area',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0003-3d-modelle');
