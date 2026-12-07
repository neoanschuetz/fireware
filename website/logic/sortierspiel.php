<?php
// Sortierspiel: ein Gerät aus der Inventur wird genannt, man tippt das Fach an, in dem es liegt (pages/spiel/index.php,
// logic/sortierspiel.js). Gespielt wird mit einem Spielcode (sp_games, angelegt unter pages/admin/spiel/) oder, angemeldet, mit
// eigenen Einstellungen. Ein „Fach“ ist jeder Standort unter den gewählten, in dem selbst Geräte liegen.
require_once __DIR__ . '/geraete.php';

const SP_ROUNDS = [5, 10, 15, 20, 30];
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

// Der Inhalt eines Spiels: die Fächer (nach Standort und Seite gruppiert, in der Reihenfolge des Standortbaums) und je Gerätename die
// Fächer, in denen er liegt. Geräte gleichen Namens („Atemschutzmaske Nr. 1“, „Nr. 2“ …) sind eine Frage; jedes ihrer Fächer gilt.
// Ein gewählter Standort unter einem anderen gewählten zählt nur einmal.
function sp_content(array $placeIds): array {
    $all = gw_locations();
    $roots = array_values(array_filter($placeIds, function ($id) use ($all, $placeIds) {
        for ($p = $all[$id]['parent_id']; $p !== null; $p = $all[$p]['parent_id'] ?? null) if (in_array($p, $placeIds, true)) return false;
        return true;
    }));
    $q = db()->prepare("SELECT name FROM gw_items WHERE location_id = ? AND status <> 'ausgemustert'");
    $slots = $questions = [];
    $walk = function (int $id, int $root, array $rel) use (&$walk, &$slots, &$questions, $q, $all) {
        $q->execute([$id]);
        if ($names = $q->fetchAll(PDO::FETCH_COLUMN)) {
            $slots[] = ['id' => $id, 'place' => $all[$root]['name'], 'group' => implode(' › ', array_slice($rel, 0, -1)), 'name' => $rel ? end($rel) : $all[$id]['name']];
            foreach ($names as $n) {
                $key = trim(preg_replace('/\s+Nr\.?\s*\d+$/u', '', $n));
                $questions[$key][$id] = true;
            }
        }
        foreach (gw_children($id) as $c) $walk((int) $c['id'], $root, [...$rel, $c['name']]);
    };
    foreach ($roots as $r) $walk($r, $r, []);
    // Liegt ein Gerät in jedem Fach, gibt es nichts zu raten
    $questions = array_filter($questions, fn($in) => count($in) < count($slots));
    ksort($questions, SORT_NATURAL | SORT_FLAG_CASE);
    return ['slots' => $slots, 'items' => array_map(fn($k, $in) => ['name' => $k, 'in' => array_keys($in)], array_keys($questions), $questions)];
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
