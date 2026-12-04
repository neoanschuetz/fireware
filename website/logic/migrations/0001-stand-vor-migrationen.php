<?php
// Zieht Datenbanken nach, die älter sind als der Grundstand in tools/schema.sql: was die App vor den Migrationen beim ersten
// Gebrauch selbst angelegt hat (Mängel ohne Gerät, n.i.O.-Etiketten, eingereichte Rechnungen, Regeln, Kassenprüfung).
// Auf einer neuen Datenbank aus schema.sql ist alles schon da; dann ändert sich nichts.
return function (PDO $db): void {
    if (!$db->query("SHOW COLUMNS FROM gw_defects LIKE 'location_id'")->fetch())
        $db->exec('ALTER TABLE gw_defects MODIFY item_id INT UNSIGNED NULL, ADD COLUMN location_id INT UNSIGNED NULL AFTER item_id');
    $db->exec("CREATE TABLE IF NOT EXISTS gw_label_issues (
        code         CHAR(8) PRIMARY KEY,
        reported_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        reported_by  INT UNSIGNED NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS ks_receipts (
        id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id     INT UNSIGNED NOT NULL,
        date        DATE NOT NULL,
        amount      BIGINT NOT NULL,
        text        VARCHAR(255) NOT NULL DEFAULT '',
        refund      TINYINT(1) NOT NULL DEFAULT 1,
        file_name   VARCHAR(200) NOT NULL,
        disk_name   CHAR(32) NOT NULL,
        size        INT UNSIGNED NOT NULL DEFAULT 0,
        status      ENUM('eingereicht', 'gebucht', 'abgelehnt') NOT NULL DEFAULT 'eingereicht',
        booking_id  INT UNSIGNED NULL,
        note        VARCHAR(500) NOT NULL DEFAULT '',
        created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        handled_by  INT UNSIGNED NULL,
        handled_at  DATETIME NULL,
        KEY ks_receipts_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS ks_rules (
        id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        field       ENUM('beides', 'gegenseite', 'text') NOT NULL DEFAULT 'beides',
        pattern     VARCHAR(120) NOT NULL,
        direction   ENUM('', 'in', 'out') NOT NULL DEFAULT '',
        category_id INT UNSIGNED NOT NULL,
        person_id   INT UNSIGNED NULL,
        sort        SMALLINT NOT NULL DEFAULT 0,
        created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS ks_audit_checks (
        booking_id INT UNSIGNED PRIMARY KEY,
        user_id    INT UNSIGNED NOT NULL,
        note       VARCHAR(255) NOT NULL DEFAULT '',
        checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS ks_audits (
        year     SMALLINT UNSIGNED NOT NULL,
        user_id  INT UNSIGNED NOT NULL,
        balances TEXT NOT NULL,
        result   TEXT NOT NULL,
        done_at  DATETIME NULL,
        PRIMARY KEY (year, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
