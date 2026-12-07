-- Prüfungen als Bericht. „Gilt für“ einer Prüfvorlage ist eine Liste (gw_template_targets): Gerätetypen (Kategorien), einzelne Geräte
-- und Standorte (z. B. Fahrzeuge samt Beladung), beliebig gemischt. Die Fälligkeiten bleiben je Gerät bzw. Standort in
-- gw_item_templates / gw_location_templates und werden aus dieser Liste abgeglichen (logic/geraete.php, gw_sync_template).
-- Ein Bericht prüft viele Geräte auf einmal; welche Geräte er enthält und mit welchem Befund, steht in gw_inspection_items
-- (das Protokoll selbst bleibt in gw_inspections.points). gw_templates.category_id und .target werden nicht mehr benutzt.
CREATE TABLE IF NOT EXISTS gw_template_targets (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    template_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NULL,
    item_id     INT UNSIGNED NULL,
    location_id INT UNSIGNED NULL,
    UNIQUE KEY gw_tt_category (template_id, category_id),
    UNIQUE KEY gw_tt_item (template_id, item_id),
    UNIQUE KEY gw_tt_location (template_id, location_id),
    CONSTRAINT gw_tt_template FOREIGN KEY (template_id) REFERENCES gw_templates (id) ON DELETE CASCADE,
    CONSTRAINT gw_tt_category_fk FOREIGN KEY (category_id) REFERENCES gw_categories (id) ON DELETE CASCADE,
    CONSTRAINT gw_tt_item_fk FOREIGN KEY (item_id) REFERENCES gw_items (id) ON DELETE CASCADE,
    CONSTRAINT gw_tt_location_fk FOREIGN KEY (location_id) REFERENCES gw_locations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gw_inspection_items (
    inspection_id INT UNSIGNED NOT NULL,
    item_id       INT UNSIGNED NOT NULL,
    state         ENUM('ok', 'nok') NOT NULL,
    PRIMARY KEY (inspection_id, item_id),
    KEY gw_ii_item (item_id),
    CONSTRAINT gw_ii_inspection FOREIGN KEY (inspection_id) REFERENCES gw_inspections (id) ON DELETE CASCADE,
    CONSTRAINT gw_ii_item_fk FOREIGN KEY (item_id) REFERENCES gw_items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bisherige Zuordnungen übernehmen: Kategorie der Vorlage, Standorte, und Geräte, denen die Vorlage von Hand (nicht über ihre
-- Kategorie) zugeordnet ist
SET @done := (SELECT COUNT(*) FROM schema_migrations WHERE name = '0013-pruefung-als-bericht');
INSERT IGNORE INTO gw_template_targets (template_id, category_id) SELECT id, category_id FROM gw_templates WHERE @done = 0 AND category_id IS NOT NULL;
INSERT IGNORE INTO gw_template_targets (template_id, location_id) SELECT template_id, location_id FROM gw_location_templates WHERE @done = 0;
INSERT IGNORE INTO gw_template_targets (template_id, item_id)
    SELECT it.template_id, it.item_id FROM gw_item_templates it JOIN gw_items i ON i.id = it.item_id JOIN gw_templates t ON t.id = it.template_id
    WHERE @done = 0 AND NOT (t.category_id <=> i.category_id AND t.category_id IS NOT NULL);

-- Bisherige Einzelprotokolle: das Gerät mit seinem Ergebnis
INSERT IGNORE INTO gw_inspection_items (inspection_id, item_id, state)
    SELECT id, item_id, IF(result = 'bestanden', 'ok', 'nok') FROM gw_inspections WHERE @done = 0 AND item_id IS NOT NULL;

INSERT IGNORE INTO schema_migrations (name) VALUES ('0013-pruefung-als-bericht');
