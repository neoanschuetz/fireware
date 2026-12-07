<?php
// MCP-Zugang zu FIREWARE (Model Context Protocol, Transport „Streamable HTTP“ ohne Streams: jede Anfrage ein POST mit JSON-RPC,
// die Antwort als JSON). Darüber liest Claude Code/Desktop beim Benutzer Altdaten (Excel …) und legt Import-Stapel an (logic/import.php);
// übernommen wird nur in FIREWARE (Admin ▸ Importe). Anmeldung mit „Authorization: Bearer <Schlüssel>“ (Konto ▸ MCP-Zugang), ohne Sitzung.
// Claude Code: claude mcp add --transport http fireware https://<adresse>/mcp.php --header "Authorization: Bearer <Schlüssel>"
require __DIR__ . '/../import.php';
require_once __DIR__ . '/../bereiche.php';
const MCP_KEY_MONTHS = 12;

ini_set('display_errors', '0'); // Warnungen ins Log, nicht in die JSON-Antwort
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
const MCP_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

function mcp_out(int $status, ?array $body = null): never {
    http_response_code($status);
    if ($body !== null) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); mcp_out(405); }
// Webseiten fremder Adressen dürfen hier nichts abschicken (Schutz gegen DNS-Rebinding, verlangt die MCP-Spezifikation)
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) mcp_out(403);

// Apache reicht den Kopf je nach PHP-Anbindung nur über die Umleitung in der .htaccess durch (REDIRECT_…)
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$user = null;
if (preg_match('/^Bearer\s+([A-Za-z0-9_-]{20,})$/', $auth, $m)) {
    // Schlüssel verfallen nach MCP_KEY_MONTHS Monaten ohne Benutzung
    $q = db()->prepare('SELECT t.id AS token_id, u.id, u.email, u.name, r.permissions FROM api_tokens t JOIN users u ON u.id = t.user_id JOIN roles r ON r.id = u.role_id
        WHERE t.token_hash = ? AND COALESCE(t.last_used, t.created_at) > NOW() - INTERVAL ' . MCP_KEY_MONTHS . ' MONTH');
    $q->execute([hash('sha256', $m[1])]);
    $user = $q->fetch() ?: null;
}
if (!$user) {
    header('WWW-Authenticate: Bearer realm="FIREWARE"');
    mcp_out(401, ['error' => 'Schlüssel fehlt oder ist ungültig. Anlegen in FIREWARE unter Konto › MCP-Zugang.']);
}
// Wie im Browser (auth_user): dazu die Rechte für alle Angemeldeten, Rechte abgeschalteter Bereiche (Admin › Bereiche) gelten nicht
$user['permissions'] = array_values(array_diff(array_merge($user['permissions'] === '' ? [] : explode(',', $user['permissions']), fw_all_rights()['write']), fw_rights_off()));
// Der Schlüssel gilt nur, solange die Rolle das Recht „MCP-Zugang“ (Schreiben) hat
if (!in_array('mcp', $user['permissions'], true)) mcp_out(403, ['error' => 'Deiner Rolle fehlt das Recht „MCP-Zugang“. Der Admin vergibt es unter Admin › Rollen.']);
db()->prepare('UPDATE api_tokens SET last_used = NOW() WHERE id = ?')->execute([$user['token_id']]);

$base = ((require __DIR__ . '/../config.php')['url'] ?: ((($_SERVER['HTTPS'] ?? 'off') !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']));
$link = fn(int $id) => "$base/admin/importe/?id=$id";

$rowsSchema = ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true],
    'description' => 'Je Excel-Zeile ein Objekt: Schlüssel = Feldschlüssel aus „bereiche“, Wert = Zellinhalt wie in der Datei. _zeile = Zeilennummer in der Datei (für Rückfragen).'];
$areaSchema = ['type' => 'string', 'enum' => array_keys(im_areas()), 'description' => 'Bereich, siehe Werkzeug „bereiche“'];
$tools = [
    ['name' => 'bereiche', 'title' => 'Import-Bereiche und Felder',
        'description' => 'Ohne Angabe: welche Bereiche du importieren darfst. Mit bereich: die Felder (Pflicht, Typ, erlaubte Werte) und was es in FIREWARE schon gibt (Fahrzeuge, Standorte, Kategorien, Prüfvorlagen, Katalog, Personen), damit sich Spalten und Werte zuordnen lassen.',
        'inputSchema' => ['type' => 'object', 'properties' => ['bereich' => $areaSchema]], 'annotations' => ['readOnlyHint' => true]],
    ['name' => 'pruefen', 'title' => 'Zeilen probeweise prüfen',
        'description' => 'Probelauf ohne zu speichern: je Zeile Fehler, Hinweise und ob der Datensatz schon vorhanden ist. Vor stapel_anlegen aufrufen und Fehler mit dem Benutzer klären.',
        'inputSchema' => ['type' => 'object', 'properties' => ['bereich' => $areaSchema, 'zeilen' => $rowsSchema], 'required' => ['bereich', 'zeilen']], 'annotations' => ['readOnlyHint' => true]],
    ['name' => 'stapel_anlegen', 'title' => 'Import-Stapel anlegen',
        'description' => 'Legt die Zeilen als Import-Stapel an. In die echten Daten kommt noch nichts: ein Mensch prüft den Stapel in FIREWARE (Admin › Importe) und übernimmt ihn dort. Gibt den Link zurück.',
        'inputSchema' => ['type' => 'object', 'properties' => ['bereich' => $areaSchema, 'zeilen' => $rowsSchema,
            'titel' => ['type' => 'string', 'description' => 'Kurz, was das ist, z. B. „Mitgliederliste Verein 2019“'],
            'quelle' => ['type' => 'string', 'description' => 'Dateiname und Tabellenblatt']], 'required' => ['bereich', 'zeilen', 'titel']]],
    ['name' => 'stapel', 'title' => 'Import-Stapel ansehen',
        'description' => 'Mit id: Zustand eines Stapels (offen, übernommen, verworfen, zurückgenommen) und Zählung. Ohne id: die letzten Stapel.',
        'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]], 'annotations' => ['readOnlyHint' => true]],
];

$instructions = 'FIREWARE ist die Verwaltung der Freiwilligen Feuerwehr Mariakirchen. Dieser Zugang importiert Altdaten (Excel, CSV …), die beim Benutzer liegen. '
    . 'Datenschutz geht vor: die Dateien enthalten Personendaten, lies ihre Inhalte möglichst NICHT selbst. So vorgehen: '
    . '1. „bereiche“ aufrufen, dann „bereiche“ mit dem passenden Bereich (Felder, Pflicht, erlaubte Werte). '
    . '2. Von der Datei nur den Aufbau ansehen (Tabellenblätter, Kopfzeile, Spaltentypen), mit einem kleinen Skript, das keine Zellinhalte ausgibt. '
    . '3. Ein Umwandlungsskript schreiben (z. B. Python mit openpyxl), das die Datei beim Benutzer liest, je Zeile ein Objekt mit den Feldschlüsseln bildet '
    . '(_zeile = Zeilennummer; Werte so, wie sie in der Datei stehen, nichts erfinden; eine Excel-Zeile kann mehrere Einträge ergeben, z. B. je Lehrgang eine Zeile im Bereich „akte“) '
    . 'und die Zeilen selbst per HTTP-POST an ' . $base . '/mcp.php schickt: JSON-RPC {"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"pruefen","arguments":{"bereich":…,"zeilen":[…]}}}, '
    . 'Kopf „Authorization: Bearer <Schlüssel>“ (den Schlüssel gibt der Benutzer als Umgebungsvariable FIREWARE_SCHLUESSEL, nie in die Datei schreiben), höchstens ' . IM_MAX_ROWS . ' Zeilen je Aufruf. '
    . 'Das Skript gibt nur Zählung, Zeilennummern und Meldungen aus, keine Inhalte. Das Skript dem Benutzer zeigen, bevor es läuft; erst „pruefen“, Fehler klären, dann „stapel_anlegen“. '
    . '4. Nur wenn das nicht geht und der Benutzer ausdrücklich zustimmt: die Datei selbst lesen und „pruefen“/„stapel_anlegen“ direkt aufrufen. '
    . '5. Dem Benutzer den Link zum Stapel geben: übernommen wird nur in FIREWARE. '
    . 'Nicht über diesen Zugang: Kinder und Jugendliche (Abteilung Kinder/Jugend oder unter 18) und G 26 (Gesundheitsdaten). Solche Zeilen weglassen; '
    . 'die liest der Benutzer über den Datei-Import in FIREWARE ein (Admin › Importe). '
    . 'Reihenfolge: Personen vor Akte, Geräte vor Prüfungen und Mängeln, Einsätze vor Fahrten (der Folgebereich findet die Datensätze erst, wenn der vorige Stapel übernommen ist).';

// Zusammenfassung eines Probelaufs: Zählung und nur die Zeilen, zu denen es etwas zu sagen gibt
function mcp_report(array $check): array {
    $counts = array_fill_keys(array_keys(IM_STATES), 0);
    $rows = [];
    foreach ($check['rows'] as $r) {
        $counts[$r['state']]++;
        if ($r['m'] || $r['match']) $rows[] = array_filter(['zeile' => $r['nr'], 'zustand' => IM_STATES[$r['state']],
            'meldungen' => array_map(fn($x) => "$x[0]: $x[1]", $r['m']), 'vorhanden_id' => $r['match']]);
    }
    $out = ['zeilen' => count($check['rows']), 'zaehlung' => array_combine(array_map(fn($k) => IM_STATES[$k], array_keys($counts)), $counts)];
    if ($check['unknown']) $out['nicht_uebernommene_spalten'] = $check['unknown'];
    if ($rows) $out['auffaellige_zeilen'] = array_slice($rows, 0, 300);
    if (count($rows) > 300) $out['hinweis'] = 'Nur die ersten 300 auffälligen Zeilen gezeigt.';
    return $out;
}

function mcp_call(string $name, array $a, array $user, callable $link): array {
    $area = (string) ($a['bereich'] ?? '');
    $needArea = function () use ($area, $user) {
        if (!isset(im_areas()[$area])) throw new InvalidArgumentException("Unbekannter Bereich „{$area}“. Erlaubt: " . implode(', ', array_keys(im_areas())));
        if (!im_can($area, $user)) throw new InvalidArgumentException("Für den Bereich „{$area}“ fehlt dir das Recht.");
    };
    $mcpBlocked = function (array $r) use ($area, $user) {
        if ($nr = im_mcp_blocked($area, $r, $user)) throw new InvalidArgumentException('Zeile ' . implode(', ', array_slice($nr, 0, 50)) . (count($nr) > 50 ? ' …' : '')
            . ': Kinder und Jugendliche sowie G 26 (Gesundheitsdaten) nicht über MCP. Diese Zeilen weglassen; der Benutzer liest sie über den Datei-Import in FIREWARE ein (Admin › Importe).');
    };
    $rows = fn() => is_array($a['zeilen'] ?? null) ? array_values($a['zeilen']) : throw new InvalidArgumentException('zeilen fehlt (Liste von Objekten).');
    switch ($name) {
        case 'bereiche':
            if ($area === '') {
                $mine = array_filter(im_areas(), fn($k) => im_can($k, $user), ARRAY_FILTER_USE_KEY);
                $out = ['bereiche' => array_map(fn($k) => ['bereich' => $k, 'name' => $mine[$k]['name'], 'gruppe' => $mine[$k]['group'], 'beschreibung' => $mine[$k]['text']], array_keys($mine))];
                if ($other = array_keys(array_diff_key(im_areas(), $mine))) $out['ohne_recht'] = $other;
                return $out;
            }
            $needArea();
            return im_describe($area) + ['vorhanden' => im_lookups($area, $user)];
        case 'pruefen':
            $needArea();
            $r = $rows();
            if (count($r) > IM_MAX_ROWS) throw new InvalidArgumentException('Höchstens ' . IM_MAX_ROWS . ' Zeilen auf einmal.');
            $mcpBlocked($r);
            return mcp_report(im_check_rows($area, $r, $user));
        case 'stapel_anlegen':
            $needArea();
            $mcpBlocked($rows());
            $made = im_create($area, (string) ($a['titel'] ?? ''), (string) ($a['quelle'] ?? ''), $rows(), $user);
            return ['id' => $made['id'], 'link' => $link($made['id']), 'hinweis' => 'Angelegt, noch nicht übernommen. Übernehmen in FIREWARE unter dem Link.'] + mcp_report($made['check']);
        case 'stapel':
            if (isset($a['id'])) {
                $b = im_batch((int) $a['id']);
                if (!$b || !im_can_batch($b, $user)) throw new InvalidArgumentException('Diesen Stapel gibt es nicht (oder er gehört zu einem Bereich ohne dein Recht).');
                return ['id' => (int) $b['id'], 'bereich' => $b['area'], 'titel' => $b['title'], 'quelle' => $b['source'], 'zustand' => IM_STATUS[$b['status']],
                    'angelegt' => $b['created_at'], 'erledigt' => $b['done_at'], 'link' => $link((int) $b['id']),
                    'zaehlung' => array_combine(array_map(fn($k) => IM_STATES[$k], array_keys(IM_STATES)), array_values(im_counts((int) $b['id'])))];
            }
            $areas = array_keys(array_filter(im_areas(), fn($k) => im_can($k, $user), ARRAY_FILTER_USE_KEY));
            if (!$areas) return ['stapel' => []];
            $q = db()->prepare('SELECT id, area, title, status, created_at, created_by FROM im_batches WHERE area IN (' . implode(',', array_fill(0, count($areas), '?')) . ') ORDER BY id DESC LIMIT 200');
            $q->execute($areas);
            $list = array_slice(array_filter($q->fetchAll(), fn($b) => im_can_batch($b, $user)), 0, 20);
            return ['stapel' => array_map(fn($b) => ['id' => (int) $b['id'], 'bereich' => $b['area'], 'titel' => $b['title'], 'zustand' => IM_STATUS[$b['status']], 'angelegt' => $b['created_at']], array_values($list))];
    }
    throw new BadFunctionCallException("Unbekanntes Werkzeug „{$name}“.");
}

function mcp_handle(array $msg, array $user, array $tools, string $instructions, callable $link): ?array {
    $id = $msg['id'] ?? null;
    $method = (string) ($msg['method'] ?? '');
    if (!array_key_exists('id', $msg)) return null; // Benachrichtigung (z. B. notifications/initialized): keine Antwort
    $ok = fn(array $result) => ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    $p = is_array($msg['params'] ?? null) ? $msg['params'] : [];
    switch ($method) {
        case 'initialize':
            $want = (string) ($p['protocolVersion'] ?? '');
            return $ok(['protocolVersion' => in_array($want, MCP_VERSIONS, true) ? $want : MCP_VERSIONS[0], 'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'fireware', 'title' => 'FIREWARE FF Mariakirchen', 'version' => '1.0'], 'instructions' => $instructions]);
        case 'ping': return $ok([]);
        case 'tools/list': return $ok(['tools' => $tools]);
        case 'tools/call':
            $name = (string) ($p['name'] ?? '');
            if (!in_array($name, array_column($tools, 'name'), true)) return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32602, 'message' => "Unbekanntes Werkzeug „{$name}“"]];
            try {
                $result = mcp_call($name, is_array($p['arguments'] ?? null) ? $p['arguments'] : [], $user, $link);
                return $ok(['content' => [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]], 'isError' => false]);
            } catch (InvalidArgumentException | BadFunctionCallException $e) {
                return $ok(['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true]);
            } catch (Throwable $e) {
                error_log('MCP ' . $name . ': ' . $e);
                return $ok(['content' => [['type' => 'text', 'text' => 'Interner Fehler in FIREWARE. Bitte später noch einmal versuchen.']], 'isError' => true]);
            }
    }
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => "Unbekannte Methode „{$method}“"]];
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) mcp_out(400, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Kein gültiges JSON']]);
$batch = array_is_list($body);
$answers = array_values(array_filter(array_map(fn($m) => is_array($m) ? mcp_handle($m, $user, $tools, $instructions, $link) : null, $batch ? $body : [$body])));
if (!$answers) mcp_out(202);
mcp_out(200, $batch ? $answers : $answers[0]);
