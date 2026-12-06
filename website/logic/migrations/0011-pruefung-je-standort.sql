-- Prüfungen je Standort (z. B. Jahresprüfung eines Fahrzeugs samt Beladung). Eine Vorlage gilt entweder für Geräte (target 'item',
-- wie bisher: über die Kategorie oder von Hand) oder für Standorte ('location', Zuordnung und Fälligkeit in gw_location_templates).
-- Ein Prüfprotokoll gehört dann zu einem Gerät (item_id) oder zu einem Standort (location_id), nie zu beiden.
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gw_templates' AND COLUMN_NAME = 'target') = 0,
    'ALTER TABLE gw_templates ADD COLUMN target ENUM(''item'', ''location'') NOT NULL DEFAULT ''item'' AFTER name',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS gw_location_templates (
    location_id INT UNSIGNED NOT NULL,
    template_id INT UNSIGNED NOT NULL,
    next_due    DATE NULL,
    reminded    DATE NULL,
    PRIMARY KEY (location_id, template_id),
    CONSTRAINT gw_lt_location FOREIGN KEY (location_id) REFERENCES gw_locations (id) ON DELETE CASCADE,
    CONSTRAINT gw_lt_template FOREIGN KEY (template_id) REFERENCES gw_templates (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE gw_inspections MODIFY item_id INT UNSIGNED NULL;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gw_inspections' AND COLUMN_NAME = 'location_id') = 0,
    'ALTER TABLE gw_inspections ADD COLUMN location_id INT UNSIGNED NULL AFTER item_id,
        ADD CONSTRAINT gw_insp_location FOREIGN KEY (location_id) REFERENCES gw_locations (id)',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0011-pruefung-je-standort');
