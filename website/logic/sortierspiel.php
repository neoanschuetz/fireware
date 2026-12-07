<?php
// Sortierspiel: ein Gerät aus der Inventur wird genannt, man tippt das Fach an, in dem es liegt (pages/spiel/index.php,
// logic/sortierspiel.js). Gespielt wird mit einem Spielcode (sp_games, angelegt unter pages/admin/spiel/) oder, angemeldet, mit
// eigenen Einstellungen. Ein „Fach“ ist jeder Standort unter den gewählten, in dem selbst Geräte liegen.
require_once __DIR__ . '/geraete.php';

const SP_CODE_CHARS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // ohne 0/O, 1/I/L: lässt sich vorlesen und abtippen

function sp_new_code(): string {
    $q = db()->prepare('SELECT 1 FROM sp_games WHERE code = ?');
    do {
        $code = '';
        for ($i = 0; $i < 6; $i++) $code .= SP_CODE_CHARS[random_int(0, strlen(SP_CODE_CHARS) - 1)];
        $q->execute([$code]);
    } while ($q->fetchColumn());
    return $code;
}

// Abgetippter Code: Kleinbuchstaben, Leerzeichen und Bindestriche sind egal
function sp_normalize_code(string $code): string {
    return strtoupper(preg_replace('/[\s-]+/', '', $code));
}

function sp_game(string $code): ?array {
    $q = db()->prepare('SELECT * FROM sp_games WHERE code = ?');
    $q->execute([sp_normalize_code($code)]);
    return $q->fetch() ?: null;
}

function sp_places(string $list): array {
    return array_values(array_filter(array_unique(array_map('intval', explode(',', $list))), fn($id) => isset(gw_locations()[$id])));
}

// Der Inhalt eines Spiels. nodes: die Standorte von den gewählten bis hinunter zu den Fächern, in der Reihenfolge des Standortbaums,
// je {id, name, desc (Beschreibung oder null), parent (null = ganz oben), slot (hier liegen selbst Geräte), area (Lage auf dem Foto des übergeordneten, gw_area),
// photo (Adresse des Fotos ab $photoBase oder null)}; Standorte ohne Fach darunter fehlen. items: je Gerätename die Fächer, in denen
// er liegt. Geräte gleichen Namens („Atemschutzmaske Nr. 1“, „Nr. 2“ …) sind eine Frage; jedes ihrer Fächer gilt.
// Ein gewählter Standort unter einem anderen gewählten zählt nur einmal.
function sp_content(array $placeIds, string $photoBase = ''): array {
    $all = gw_locations();
    $roots = array_values(array_filter($placeIds, function ($id) use ($all, $placeIds) {
        for ($p = $all[$id]['parent_id']; $p !== null; $p = $all[$p]['parent_id'] ?? null) if (in_array($p, $placeIds, true)) return false;
        return true;
    }));
    $q = db()->prepare("SELECT name FROM gw_items WHERE location_id = ? AND status <> 'ausgemustert'");
    $nodes = $keep = $questions = [];
    $walk = function (int $id, ?int $parent) use (&$walk, &$nodes, &$keep, &$questions, $q, $all, $photoBase): bool {
        $q->execute([$id]);
        $names = $q->fetchAll(PDO::FETCH_COLUMN);
        $file = $all[$id]['photo'] ? gw_photo_path($all[$id]['photo']) : null;
        $nodes[] = ['id' => $id, 'name' => $all[$id]['name'], 'desc' => trim((string) $all[$id]['description']) ?: null, 'parent' => $parent, 'slot' => (bool) $names,
            'area' => $parent !== null ? gw_area($all[$id]['area']) : null, 'photo' => $file ? $photoBase . "ort=$id&v=" . filemtime($file) : null];
        foreach ($names as $n) $questions[trim(preg_replace('/\s+Nr\.?\s*\d+$/u', '', $n))][$id] = true;
        $has = (bool) $names;
        foreach (gw_children($id) as $c) $has = $walk((int) $c['id'], $id) || $has;
        if ($has) $keep[$id] = true;
        return $has;
    };
    foreach ($roots as $r) $walk($r, null);
    $nodes = array_values(array_filter($nodes, fn($n) => isset($keep[$n['id']])));
    $slots = count(array_filter($nodes, fn($n) => $n['slot']));
    // Liegt ein Gerät in jedem Fach, gibt es nichts zu raten
    $questions = array_filter($questions, fn($in) => count($in) < $slots);
    ksort($questions, SORT_NATURAL | SORT_FLAG_CASE);
    return ['nodes' => $nodes, 'slots' => $slots, 'items' => array_map(fn($k, $in) => ['name' => $k, 'in' => array_keys($in)], array_keys($questions), $questions)];
}

// Darf das Foto dieses Standorts im Spiel gezeigt werden? Nur Standorte unter den gewählten (pages/spiel/foto.php)
function sp_place_in(int $place, array $placeIds): bool {
    foreach ($placeIds as $p) if (in_array($place, gw_subtree($p), true)) return true;
    return false;
}

// Standortbaum zum Auswählen (wie bei den Prüfvorlagen): [id, Name, Tiefe, Zahl der Geräte darin und darunter]
function sp_place_tree(): array {
    $count = [];
    foreach (db()->query("SELECT location_id, COUNT(*) FROM gw_items WHERE status <> 'ausgemustert' AND location_id IS NOT NULL GROUP BY location_id")->fetchAll(PDO::FETCH_KEY_PAIR) as $l => $n) {
        for ($p = (int) $l; $p !== null && isset(gw_locations()[$p]); $p = gw_locations()[$p]['parent_id']) $count[$p] = ($count[$p] ?? 0) + $n;
    }
    $out = [];
    $walk = function (?int $parent, int $depth) use (&$walk, &$out, $count) {
        foreach (gw_children($parent) as $l) { $out[] = [(int) $l['id'], $l['name'], $depth, $count[$l['id']] ?? 0]; $walk((int) $l['id'], $depth + 1); }
    };
    $walk(null, 0);
    return $out;
}

// Öffentliche Adresse eines Spiels (für Link und QR-Code)
function sp_url(string $code): string {
    return substr(gw_url(''), 0, -strlen('admin/geraete/')) . 'spiel/?code=' . $code;
}

// ---------- Rangliste je Spiel mit Code (sp_scores) ----------
// Der Name, wie er eingetragen wird: Leerraum zusammengefasst, ohne Steuerzeichen, höchstens 40 Zeichen; leer = ungültig
function sp_score_name(string $name): string {
    return mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/[\p{C}]/u', '', $name))), 0, 40);
}

// Eintragen: ein Name, der schon steht (Vergleich ohne Groß-/Kleinschreibung über die Sortierung der Spalte), sammelt weiter
function sp_add_score(int $gameId, string $name, int $points, int $seconds): void {
    db()->prepare('INSERT INTO sp_scores (game_id, name, points, seconds, plays) VALUES (?, ?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE points = points + VALUES(points), seconds = seconds + VALUES(seconds), plays = plays + 1, updated_at = NOW()')
        ->execute([$gameId, $name, $points, $seconds]);
}

// Die Rangliste: meiste Punkte zuerst, bei Gleichstand die kürzere Zeit
function sp_ranking(int $gameId, int $limit = 20): array {
    $q = db()->prepare('SELECT id, name, points, seconds, plays FROM sp_scores WHERE game_id = ? ORDER BY points DESC, seconds ASC, created_at ASC LIMIT ' . max(1, $limit));
    $q->execute([$gameId]);
    return array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'points' => (int) $r['points'], 'seconds' => (int) $r['seconds'], 'plays' => (int) $r['plays']], $q->fetchAll());
}

// 754 Sekunden → „12:34“, ab einer Stunde „1:02:34“
function sp_duration(int $s): string {
    return $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
}
