<?php
// Sicherung der Datenbank in reinem PHP (Webspace ohne Shell und ohne mysqldump): alle Tabellen mit Aufbau und Daten als
// SQL in logic/data/backups/<Zeit>-<Anlass>.sql.gz (von außen nicht abrufbar, beim Ausrollen nie überschrieben).
// Aufgerufen vor jedem Ausrollen (pages/deploy.php). Wiederherstellen: Datei entpacken und in phpMyAdmin importieren.
// Aufbewahrt: höchstens 10 und höchstens 30 Tage (die neueste bleibt immer).

const BACKUP_DAYS = 30;

function db_backup(PDO $db, string $label = 'sicherung', int $keep = 10): string {
    @set_time_limit(300);
    $dir = __DIR__ . '/data/backups';
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException('Kann logic/data/backups nicht anlegen');
    $file = $dir . '/' . date('Y-m-d-His') . '-' . (preg_replace('/[^a-z0-9.-]/i', '', $label) ?: 'sicherung') . '.sql.gz';
    // Pdo\Mysql gibt es erst ab PHP 8.4, ab 8.5 ist die alte Konstante veraltet
    $buffered = class_exists(Pdo\Mysql::class) ? Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
    $gz = gzopen("$file.tmp", 'wb6');
    if (!$gz) throw new RuntimeException('Kann Sicherungsdatei nicht schreiben');
    try {
        $w = fn(string $s) => gzwrite($gz, $s) !== false || throw new RuntimeException('Schreiben fehlgeschlagen');
        $w("-- FIREWARE Sicherung " . date('Y-m-d H:i:s') . " ($label)\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
        // Eine Momentaufnahme über alle Tabellen (InnoDB), ohne Sperren und ohne Recht RELOAD; Zeilen ungepuffert (wenig Speicher)
        $db->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        $db->setAttribute($buffered, false);
        foreach ($tables as [$table]) {
            $q = $db->query("SHOW CREATE TABLE `$table`");
            $create = $q->fetch(PDO::FETCH_NUM)[1];
            $q->closeCursor();
            $w("DROP TABLE IF EXISTS `$table`;\n$create;\n");
            $rows = $db->query("SELECT * FROM `$table`", PDO::FETCH_NUM);
            $batch = [];
            foreach ($rows as $row) {
                $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $db->quote((string) $v), $row)) . ')';
                if (count($batch) === 200) { $w("INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; }
            }
            if ($batch) $w("INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n");
            $w("\n");
        }
        $db->setAttribute($buffered, true);
        $db->exec('COMMIT');
        $w("SET FOREIGN_KEY_CHECKS = 1;\n");
    } catch (Throwable $e) {
        $db->setAttribute($buffered, true);
        if ($db->inTransaction()) $db->rollBack();
        gzclose($gz);
        @unlink("$file.tmp");
        throw $e;
    }
    gzclose($gz);
    rename("$file.tmp", $file);
    // Nur die letzten $keep behalten und keine älter als BACKUP_DAYS (gelöschte Personen sollen nicht ewig in Sicherungen stehen);
    // die eben geschriebene bleibt immer
    $all = glob("$dir/*.sql.gz");
    rsort($all);
    foreach (array_slice($all, 1) as $i => $old) if ($i + 1 >= $keep || filemtime($old) < time() - BACKUP_DAYS * 86400) unlink($old);
    return $file;
}
