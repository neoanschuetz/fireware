<?php
// Die Einsätze: gepflegt in FIREWARE (Anwendung Einsätze, pages/admin/einsaetze/), die öffentlichen stehen auf der Website
// unter Feuerwehr › Einsätze. Jeder Einsatz kann Fahrzeuge haben (ez_incident_vehicles); Fahrten im Fahrtenbuch verweisen darauf.
// Nur Datenbank, ohne Anmeldung: die Website bindet das auch ein.
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/galerie.php';

const EZ_VISIBILITY = [0 => 'Intern', 1 => 'Öffentlich'];

// Neueste zuerst; $all = auch interne, $vehicle = nur mit diesem Fahrzeug. 'vehicles' = Kürzel, mit Komma getrennt.
function ez_list(bool $all, ?int $vehicle = null, ?int $year = null): array {
    $where = [];
    $args = [];
    if (!$all) $where[] = 'e.is_public = 1';
    if ($vehicle) { $where[] = 'e.id IN (SELECT incident_id FROM ez_incident_vehicles WHERE vehicle_id = ?)'; $args[] = $vehicle; }
    if ($year) { $where[] = 'YEAR(e.date) = ?'; $args[] = $year; }
    $q = db()->prepare("SELECT e.*, GROUP_CONCAT(v.short ORDER BY v.sort SEPARATOR ', ') AS vehicles FROM ez_incidents e
        LEFT JOIN ez_incident_vehicles iv ON iv.incident_id = e.id LEFT JOIN fz_vehicles v ON v.id = iv.vehicle_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' GROUP BY e.id ORDER BY e.date DESC, e.time DESC, e.id DESC');
    $q->execute($args);
    return $q->fetchAll();
}

function ez_get(int $id): ?array {
    $q = db()->prepare('SELECT * FROM ez_incidents WHERE id = ?');
    $q->execute([$id]);
    $e = $q->fetch() ?: null;
    if ($e) $e['vehicle_ids'] = array_map('intval', db()->query('SELECT vehicle_id FROM ez_incident_vehicles WHERE incident_id = ' . (int) $id)->fetchAll(PDO::FETCH_COLUMN));
    return $e;
}

function ez_years(): array {
    return array_map('intval', db()->query('SELECT DISTINCT YEAR(date) FROM ez_incidents ORDER BY 1 DESC')->fetchAll(PDO::FETCH_COLUMN));
}

function ez_label(array $e): string {
    return date('d.m.Y', strtotime($e['date'])) . ' · ' . $e['keyword'] . ($e['place'] !== '' ? ", {$e['place']}" : '');
}

// Die Bilder eines Einsatzes aus der Galerie (ez_images), in ihrer Reihenfolge
function ez_images(int $id): array { return gl_attached('ez_images', 'incident_id', $id); }
