<?php
// Eine Prüfung als Bericht. Neu: ?vorlage=… prüft die Geräte, für die die Vorlage gilt (fällige zuerst), &geraet=… nur dieses Gerät,
// &ort=… einen Standort samt Beladung. ?id=… zeigt den Bericht, &bearbeiten setzt einen Bericht „In Arbeit“ fort, &korrektur korrigiert
// einen fertigen. Im Bericht stehen nur die Geräte, die geprüft wurden („nicht geprüft“ fällt beim Abschließen weg); weitere vorhandene
// Geräte lassen sich hinzufügen (Suche, Code, Kamera: ?suche=… liefert sie als JSON). Ältere Protokolle eines einzelnen Geräts
// (item_id) bleiben lesbar und korrigierbar. Ein Gerät, das nicht dazugehört, lässt sich wie ein Prüfpunkt
// auf „entfällt“ setzen; ein Prüfpunkt mit Hinweis (*Soll 8 mm*) hat ein Feld für den Ist-Wert.
// Ablauf: In Arbeit (zwischengespeichert) > Abschließen durch den Prüfer (= der Angemeldete; dann gelten Fälligkeiten und Mängel)
// > Freigabe durch den Freigeber (gesperrt). Ändern danach nur als Korrektur: neue Version derselben Nummer mit Vermerk.
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$error = null;
$people = gw_users_with('geraete');

// ---------- Geräte suchen (Knopf „Gerät hinzufügen“, logic/geraetepruefung.js) ----------
if (isset($_GET['suche'])) {
    gw_need_write();
    header('Content-Type: application/json; charset=utf-8');
    $term = trim((string) $_GET['suche']);
    $q = $db->prepare("SELECT i.id, i.name, i.serial, i.location_id FROM gw_items i JOIN gw_codes k ON k.target = 'item' AND k.target_id = i.id WHERE k.code = ? AND i.status <> 'ausgemustert'");
    $q->execute([gw_normalize_code($term)]);
    $rows = $q->fetchAll();
    if (!$rows && mb_strlen($term) >= 2) {
        $q = $db->prepare("SELECT i.id, i.name, i.serial, i.location_id FROM gw_items i WHERE i.status <> 'ausgemustert' AND CONCAT_WS(' ', i.name, i.serial, i.manufacturer) LIKE ? ORDER BY i.name LIMIT 12");
        $q->execute(['%' . addcslashes($term, '%_\\') . '%']);
        $rows = $q->fetchAll();
    }
    exit(json_encode(array_map(fn($i) => gw_item_row($i), $rows), JSON_UNESCAPED_UNICODE));
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$insp = null;
if ($id) {
    $q = $db->prepare('SELECT * FROM gw_inspections WHERE id = ?');
    $q->execute([$id]);
    $insp = $q->fetch() ?: null;
    if (!$insp) { http_response_code(404); exit('Diese Prüfung gibt es nicht.'); }
    $insp['points'] = json_decode($insp['points'], true);
}
$tplId = $insp ? $insp['template_id'] : (int) ($_GET['vorlage'] ?? 0);
$template = null;
if ($tplId) {
    $q = $db->prepare('SELECT * FROM gw_templates WHERE id = ?');
    $q->execute([$tplId]);
    $template = $q->fetch() ?: null;
}
if (!$insp && !$template) { http_response_code(404); exit('Diese Prüfvorlage gibt es nicht.'); }
// Was geprüft wird: ein Standort samt Beladung, ein früheres Einzelgerät, sonst Geräte (Bericht)
$placeId = $insp ? $insp['location_id'] : (isset($_GET['ort']) ? (int) $_GET['ort'] : null);
$place = $placeId !== null ? gw_locations()[$placeId] ?? null : null;
if ($placeId !== null && !$place) { http_response_code(404); exit('Diesen Standort gibt es nicht.'); }
$single = $insp && $insp['item_id'] ? gw_item((int) $insp['item_id']) : null;
$kind = $place ? 'place' : ($single ? 'single' : 'items');
$subjectName = $place ? gw_location_path($place['id']) : ($single ? $single['name'] : ($insp['template_name'] ?? $template['name']));
$subjectLink = $place ? gw_explore($place['id']) : ($single ? 'geraet.php?id=' . $single['id'] : 'faellig.php');

$q = $db->prepare('SELECT id, version, status FROM gw_inspections WHERE number = ? AND version > ? ORDER BY version DESC LIMIT 1');
$q->execute([$insp['number'] ?? '', $insp['version'] ?? 0]);
$newer = $insp ? $q->fetch() : null;
$mode = !$insp ? 'new' : (isset($_GET['bearbeiten']) && $insp['status'] === 'entwurf' ? 'edit' : (isset($_GET['korrektur']) && $insp['status'] === 'freigegeben' && !$newer ? 'correct' : 'view'));
// Ansehen genügt Lesen; anlegen, bearbeiten, korrigieren, freigeben, löschen nur mit Schreiben
$write = gw_full(true);
if ($mode !== 'view') gw_need_write();

// ---------- Die Zeilen des Berichts ----------
// Prüfpunkte der Vorlage (bewertet wie ein Gerät: in Ordnung, nicht in Ordnung, entfällt), dann die Geräte: beim Standort seine
// Beladung, sonst die Geräte des Berichts nach Fach. Ältere Berichte führen die Punkte bei Geräten nur als Hinweis (info).
if ($insp) $basePoints = $insp['points'];
elseif ($kind === 'place') $basePoints = [...gw_points($template['points']), ...gw_load_points($place['id'])];
else {
    $ids = isset($_GET['geraet']) ? [(int) $_GET['geraet']]
        : array_map('intval', array_column(array_filter(gw_due(), fn($d) => (int) $d['template_id'] === (int) $template['id'] && $d['item_id'] !== null), 'item_id'));
    $q = $db->prepare("SELECT id, name, serial, location_id FROM gw_items WHERE id = ? AND status <> 'ausgemustert'");
    $rows = [];
    foreach ($ids as $iid) { $q->execute([$iid]); if ($i = $q->fetch()) $rows[] = $i; }
    $tplPoints = gw_points($template['points']);
    $basePoints = [...$tplPoints, ...($tplPoints ? [['text' => 'Geräte', 'head' => 1]] : []), ...gw_group_items($rows)];
}
// Hinzugefügte Geräte (add[]): vorhandene, aktive, noch nicht im Bericht
$have = array_column(array_filter($basePoints, fn($p) => isset($p['item_id'])), 'item_id');
$added = [];
$q = $db->prepare("SELECT id, name, serial, location_id FROM gw_items WHERE id = ? AND status <> 'ausgemustert'");
foreach (array_unique(array_map('intval', (array) ($_POST['add'] ?? []))) as $iid) {
    if (in_array($iid, $have, true)) continue;
    $q->execute([$iid]);
    if ($i = $q->fetch()) { $added[] = gw_item_row($i); $have[] = $iid; }
}
if ($added) $basePoints = [...$basePoints, ...(in_array('Hinzugefügt', array_column(array_filter($basePoints, fn($p) => isset($p['head'])), 'text'), true) ? [] : [['text' => 'Hinzugefügt', 'head' => 2]]), ...$added];
// Die nach Position bewerteten Prüfpunkte dürfen sich zwischen Laden und Speichern nicht verschieben (Vorlage geändert); Geräte zählen
// nach id, Überschriften (Fächer, „Hinzugefügt“) spielen keine Rolle
$sigOf = fn(array $pts) => substr(sha1(json_encode(array_map(fn($i) => [$i, $pts[$i]['text']],
    array_keys(array_filter($pts, fn($p) => !isset($p['head']) && empty($p['info']) && !isset($p['item_id'])))))), 0, 16);
$pointsSig = $sigOf($basePoints);

// Formular einlesen: Punkte nach Position (state[i], Ist-Wert ist[i]), Geräte nach id (dev[id]); „nicht geprüft“ = leer
function read_points(array $points): array {
    $out = [];
    foreach ($points as $i => $p) {
        if (isset($p['head']) || !empty($p['info'])) { $out[] = array_intersect_key($p, ['text' => 1, 'head' => 1, 'hint' => 1, 'info' => 1]); continue; }
        $dev = isset($p['item_id']);
        $state = $dev ? (string) ($_POST['dev'][$p['item_id']] ?? '') : (string) ($_POST['state'][$i] ?? '');
        $note = $dev ? ($_POST['devnote'][$p['item_id']] ?? '') : ($_POST['note'][$i] ?? '');
        $actual = !$dev && isset($p['hint']) ? mb_substr(trim((string) ($_POST['ist'][$i] ?? '')), 0, 60) : '';
        $out[] = array_intersect_key($p, ['text' => 1, 'hint' => 1, 'item_id' => 1])
            + ['state' => in_array($state, ['ok', 'nok', 'na'], true) ? $state : '', 'note' => mb_substr(trim((string) $note), 0, 300)] + ($actual !== '' ? ['actual' => $actual] : []);
    }
    return $out;
}

// Beim Abschließen: nicht geprüfte Geräte und leere Überschriften fallen weg
function finished_points(array $points): array {
    $points = array_values(array_filter($points, fn($p) => !isset($p['item_id']) || $p['state'] !== ''));
    $out = [];
    foreach ($points as $i => $p) {
        if (isset($p['head'])) {
            // Überschrift nur, wenn bis zur nächsten gleich hohen oder höheren etwas folgt
            $has = false;
            for ($j = $i + 1; $j < count($points) && !(isset($points[$j]['head']) && $points[$j]['head'] <= $p['head']); $j++) if (!isset($points[$j]['head'])) { $has = true; break; }
            if (!$has) continue;
        }
        $out[] = $p;
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (in_array($action, ['draft', 'finish'], true) && in_array($mode, ['new', 'edit', 'correct'], true)) {
        $points = read_points($basePoints);
        $date = (string) ($_POST['performed_on'] ?? '');
        $approver = (int) ($_POST['approver'] ?? 0);
        $rated = array_filter($points, fn($p) => ($p['state'] ?? '') !== '');
        $openPoints = array_filter($points, fn($p) => array_key_exists('state', $p) && !isset($p['item_id']) && $p['state'] === '');
        $correction = $mode === 'correct' ? trim((string) ($_POST['correction_note'] ?? '')) : null;
        if (($_POST['sig'] ?? '') !== $pointsSig) {
            $error = 'Die Prüfvorlage hat sich inzwischen geändert. Bitte die Prüfpunkte noch einmal bewerten.';
            unset($_POST['state'], $_POST['note'], $_POST['ist']); // gehörten zu anderen Punkten; die Geräte bleiben (nach id)
        }
        elseif (!fw_date($date) || $date > date('Y-m-d')) $error = 'Bitte ein gültiges Prüfdatum eingeben (nicht in der Zukunft).';
        elseif (!isset($people[$approver]) || $approver === $user['id']) $error = 'Bitte einen Freigeber wählen (eine andere Person als du).';
        elseif (!isset($people[$user['id']])) $error = 'Prüfer kann nur sein, wer volles Recht auf die Inventur hat.';
        elseif ($action === 'finish' && $openPoints) $error = 'Bitte jeden Prüfpunkt bewerten (in Ordnung, nicht in Ordnung oder entfällt).';
        elseif ($action === 'finish' && $kind === 'items' && !array_filter($rated, fn($p) => isset($p['item_id']) && $p['state'] !== 'na')) $error = 'Es ist noch kein Gerät geprüft: bitte mindestens ein Gerät bewerten. Ein ganzes Fahrzeug prüfst du über „Prüfen“ › Fahrzeug.';
        elseif ($action === 'finish' && !$rated && $kind !== 'single') $error = 'Es ist noch nichts geprüft: bitte mindestens ein Gerät bewerten.';
        elseif ($kind === 'single' && !isset(GW_RESULTS[$_POST['result'] ?? ''])) $error = 'Bitte das Ergebnis wählen.';
        elseif ($kind === 'single' && $_POST['result'] === 'bestanden' && in_array('nok', array_column($points, 'state'), true)) $error = 'Ein Prüfpunkt ist nicht in Ordnung: das Ergebnis kann nicht „bestanden“ sein.';
        elseif ($correction === '') $error = 'Bitte vermerken, was korrigiert wird und warum.';
        else {
            $finish = $action === 'finish';
            if ($finish) $points = finished_points($points);
            $result = $kind === 'single' ? $_POST['result'] : (in_array('nok', array_column($points, 'state'), true) ? 'mangel' : 'bestanden');
            $json = json_encode($points, JSON_UNESCAPED_UNICODE);
            $by = mb_substr(trim((string) ($_POST['performed_by'] ?? '')), 0, 160);
            $notes = trim((string) ($_POST['notes'] ?? ''));
            $db->beginTransaction();
            if ($mode === 'edit') {
                $q = $db->prepare("UPDATE gw_inspections SET performed_on = ?, performed_by = ?, result = ?, points = ?, notes = ?, inspector_id = ?, approver_id = ?,
                    status = ?, inspector_confirmed_at = IF(? = 'geprueft', NOW(), NULL) WHERE id = ? AND status = 'entwurf'");
                $q->execute([$date, $by, $result, $json, $notes, $user['id'], $approver, $finish ? 'geprueft' : 'entwurf', $finish ? 'geprueft' : 'entwurf', $id]);
                $still = $db->prepare("SELECT status FROM gw_inspections WHERE id = ? FOR UPDATE");
                $still->execute([$id]);
                if (!$q->rowCount() && $still->fetchColumn() !== ($finish ? 'geprueft' : 'entwurf')) { $db->rollBack(); gw_redirect("pruefung.php?id=$id", 'Der Bericht ist inzwischen abgeschlossen worden. Bitte den aktuellen Stand ansehen.'); }
                [$saved, $number, $version] = [$id, $insp['number'], $insp['version']];
            } else {
                if ($mode === 'new') {
                    // Prüfnummer: P-Jahr-laufende Nummer
                    $year = date('Y');
                    $q = $db->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(number, 8) AS UNSIGNED)), 0) + 1 FROM gw_inspections WHERE number LIKE ? FOR UPDATE');
                    $q->execute(["P-$year-%"]);
                    [$number, $version] = [sprintf('P-%s-%04d', $year, $q->fetchColumn()), 1];
                } else [$number, $version] = [$insp['number'], $insp['version'] + 1];
                $db->prepare('INSERT INTO gw_inspections (number, version, item_id, location_id, template_id, template_name, performed_on, performed_by, result, points, notes,
                    correction_note, status, inspector_id, approver_id, inspector_confirmed_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$number, $version, $single['id'] ?? null, $place['id'] ?? null, $template['id'] ?? null, $insp['template_name'] ?? $template['name'], $date, $by, $result, $json,
                        $notes, $correction, $finish ? 'geprueft' : 'entwurf', $user['id'], $approver, $finish ? date('Y-m-d H:i:s') : null, $user['id']]);
                $saved = (int) $db->lastInsertId();
            }
            if ($finish) {
                // Fälligkeiten ab dem Prüfdatum. Gilt die Vorlage für ein geprüftes Gerät bzw. den Standort noch nicht, gilt sie ab jetzt
                // (nicht bei einer Korrektur: eine inzwischen abgewählte Vorlage käme sonst mit alter Fälligkeit zurück)
                $next = $template ? date('Y-m-d', strtotime("$date +{$template['interval_months']} months")) : null;
                $first = $version === 1;
                $devices = array_values(array_filter($points, fn($p) => isset($p['item_id']) && in_array($p['state'], ['ok', 'nok'], true) && gw_item((int) $p['item_id'])));
                if ($next && $kind === 'place') {
                    if ($first) db()->prepare('INSERT IGNORE INTO gw_template_targets (template_id, location_id) VALUES (?, ?)')->execute([$template['id'], $place['id']]);
                    gw_set_due('location', $place['id'], $template['id'], $next, $first);
                } elseif ($next && $kind === 'items') {
                    $has = $db->prepare('SELECT 1 FROM gw_item_templates WHERE item_id = ? AND template_id = ?');
                    foreach ($devices as $d) {
                        $has->execute([$d['item_id'], $template['id']]);
                        if ($first && !$has->fetchColumn()) $db->prepare('INSERT IGNORE INTO gw_template_targets (template_id, item_id) VALUES (?, ?)')->execute([$template['id'], $d['item_id']]);
                        gw_set_due('item', $d['item_id'], $template['id'], $next, $first);
                    }
                } elseif ($next && $kind === 'single') gw_set_due('item', $single['id'], $template['id'], $next, false);
                // Welche Geräte im Bericht stehen (für „Protokolle“ am Gerät und die Ausgabe)
                $db->prepare('DELETE FROM gw_inspection_items WHERE inspection_id = ?')->execute([$saved]);
                $ii = $db->prepare('INSERT IGNORE INTO gw_inspection_items (inspection_id, item_id, state) VALUES (?, ?, ?)');
                foreach ($devices as $d) $ii->execute([$saved, $d['item_id'], $d['state']]);
                if ($kind === 'single' && gw_item($single['id'])) $ii->execute([$saved, $single['id'], $result === 'bestanden' ? 'ok' : 'nok']);
                // Mängel: jedes Gerät mit „nicht in Ordnung“ (beim Einzelgerät: ein Prüfpunkt n.i.O.). Nach Zurückgeben und erneutem
                // Abschließen oder bei einer Korrektur wird der offene Mangel dieser Prüfung aktualisiert statt doppelt angelegt
                $find = $db->prepare('SELECT id FROM gw_defects WHERE item_id = ? AND resolved_at IS NULL AND text LIKE ? ORDER BY id DESC LIMIT 1');
                // „nicht bestanden“ (nur frühere Einzelprotokolle) macht das Gerät nicht einsatzbereit
                $bad = $kind === 'single' ? ($result === 'bestanden' ? [] : [['item_id' => $single['id'], 'note' => $notes, 'unready' => $result === 'nicht_bestanden' ? 1 : 0]]) : array_filter($devices, fn($d) => $d['state'] === 'nok');
                foreach ($bad as $d) {
                    if ((gw_item((int) $d['item_id'])['status'] ?? 'ausgemustert') === 'ausgemustert') continue;
                    $text = "Prüfung $number ({$subjectName}): nicht in Ordnung" . ($d['note'] !== '' ? "\n{$d['note']}" : '');
                    $find->execute([$d['item_id'], 'Prüfung ' . addcslashes($number, '%_\\') . ' (%']);
                    if ($open = $find->fetchColumn()) $db->prepare('UPDATE gw_defects SET text = ?, unready = ? WHERE id = ?')->execute([$text, $d['unready'] ?? 0, $open]);
                    else $db->prepare('INSERT INTO gw_defects (item_id, reported_by, text, unready) VALUES (?, ?, ?, ?)')->execute([$d['item_id'], $user['id'], $text, $d['unready'] ?? 0]);
                    gw_refresh_status((int) $d['item_id']);
                }
            }
            $db->commit();
            if (!$finish) gw_redirect("pruefung.php?id=$saved&bearbeiten", 'Zwischengespeichert. Du kannst jederzeit weitermachen.');
            $count = count(array_filter($points, fn($p) => isset($p['item_id'])));
            send_mail([$people[$approver]['email']], "FIREWARE Inventur: Prüfung $number freigeben", gw_user_name($user) . " hat die Prüfung $number ($subjectName"
                . ($count ? ", $count Geräte" : '') . ') abgeschlossen. Bitte ansehen und freigeben:' . "\n\n" . gw_url("pruefung.php?id=$saved"));
            gw_redirect("pruefung.php?id=$saved", "Abgeschlossen. Die Freigabe durch " . gw_user_name($people[$approver]) . ' fehlt noch.');
        }
    } elseif ($insp && $action === 'approve' && $insp['status'] === 'geprueft' && $insp['approver_id'] === $user['id']) {
        // Statuswechsel nur aus dem erwarteten Stand (in SQL geprüft): zwei gleichzeitige Klicks können das Vier-Augen-Prinzip nicht verschränken
        $q = $db->prepare("UPDATE gw_inspections SET status = 'freigegeben', approved_at = NOW() WHERE id = ? AND status = 'geprueft' AND approver_id = ? AND inspector_id <> approver_id");
        $q->execute([$id, $user['id']]);
        if (!$q->rowCount()) gw_redirect("pruefung.php?id=$id", 'Die Prüfung ist inzwischen geändert worden. Bitte den aktuellen Stand ansehen.');
        gw_redirect("pruefung.php?id=$id", 'Freigegeben. Der Bericht ist jetzt fertig und gesperrt; bitte ausdrucken und unterschreiben.');
    } elseif ($insp && $action === 'return' && $insp['status'] === 'geprueft' && $insp['approver_id'] === $user['id']) {
        $q = $db->prepare("UPDATE gw_inspections SET status = 'entwurf', inspector_confirmed_at = NULL WHERE id = ? AND status = 'geprueft'");
        $q->execute([$id]);
        if (!$q->rowCount()) gw_redirect("pruefung.php?id=$id", 'Die Prüfung ist inzwischen geändert worden. Bitte den aktuellen Stand ansehen.');
        $inspector = $people[$insp['inspector_id']] ?? null;
        $why = trim((string) ($_POST['why'] ?? ''));
        if ($inspector) send_mail([$inspector['email']], "FIREWARE Inventur: Prüfung {$insp['number']} zurückgegeben", gw_user_name($user) . " hat die Prüfung {$insp['number']} zurückgegeben" . ($why !== '' ? ":\n\n$why" : '.') . "\n\n" . gw_url("pruefung.php?id=$id&bearbeiten"));
        gw_redirect("pruefung.php?id=$id", 'Zurück an den Prüfer.');
    } elseif ($insp && $action === 'delete' && $insp['status'] === 'entwurf') {
        $db->prepare("DELETE FROM gw_inspections WHERE id = ? AND status = 'entwurf'")->execute([$id]);
        gw_redirect($subjectLink, 'Der Bericht in Arbeit ist gelöscht.');
    }
    if (!$error) $error = 'Das geht in diesem Schritt nicht (mehr). Bitte die Seite neu laden.';
    http_response_code(422);
}

$flash = gw_flash();
$title = ['new' => $insp['template_name'] ?? $template['name'] ?? 'Prüfen', 'edit' => $insp['template_name'] ?? $template['name'] ?? 'Prüfen', 'correct' => 'Korrektur: ' . ($insp['template_name'] ?? ''), 'view' => $insp ? 'Prüfung ' . $insp['number'] . ($insp['version'] > 1 ? ' v' . $insp['version'] : '') : ''][$mode];
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$states = ['ok' => 'in Ordnung', 'nok' => 'nicht in Ordnung', 'na' => 'entfällt'];
$svg = ['ok' => '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>', 'nok' => '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>',
    'na' => '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/></svg>'];
// Eine Zeile der Checkliste: Name mit Hinweis, bei Prüfpunkten mit Hinweis ein Feld „Ist“, Knöpfe ✓ ✗ – („entfällt“), Bemerkung (sichtbar
// bei Mangel oder wenn schon etwas drinsteht). Geräte zählen nach id (dev[…], mit unsichtbarem „nicht geprüft“), Prüfpunkte nach Position (state[…]).
// Mit $p = null die Vorlage für hinzugefügte Geräte (logic/geraetepruefung.js).
$row = function (?array $p, ?int $i = null) use ($h, $states, $svg): string {
    $dev = $p === null || isset($p['item_id']);
    $key = $dev ? ($p ? (int) $p['item_id'] : '__ID__') : $i;
    $name = $dev ? "dev[$key]" : "state[$key]";
    $state = $p ? (string) ($dev ? ($_POST['dev'][$key] ?? $p['state'] ?? '') : ($_POST['state'][$key] ?? $p['state'] ?? '')) : '';
    $note = $p ? (string) ($dev ? ($_POST['devnote'][$key] ?? $p['note'] ?? '') : ($_POST['note'][$key] ?? $p['note'] ?? '')) : '';
    $actual = !$dev && isset($p['hint']) ? (string) ($_POST['ist'][$key] ?? $p['actual'] ?? '') : null;
    $id = ($dev ? 'g' : 'p') . $key;
    $out = '<div class="ck-row" data-row' . ($dev ? ' data-dev="' . $key . '"' : '') . '><p class="ck-name" id="' . $id . '"><b>' . ($p ? $h($p['text']) : '__NAME__') . '</b>'
        . ($p ? (isset($p['hint']) ? '<small>' . $h($p['hint']) . '</small>' : '') : '<small>__HINT__</small>') . '</p>'
        . ($actual !== null ? '<label class="ck-ist"><span>Ist</span><input name="ist[' . $key . ']" maxlength="60" value="' . $h($actual) . '" aria-describedby="' . $id . '"></label>' : '')
        . '<span class="ck-seg" role="radiogroup" aria-labelledby="' . $id . '">'
        . ($dev ? '<input type="radio" name="' . $name . '" value=""' . ($state === '' ? ' checked' : '') . ' class="ck-none" aria-label="nicht geprüft">' : '');
    foreach (['ok', 'nok', 'na'] as $k) $out .= '<label class="ck-' . $k . '" title="' . $states[$k] . '"><input type="radio" name="' . $name . '" value="' . $k . '"' . ($state === $k ? ' checked' : '') . '>' . $svg[$k] . '<span>' . $states[$k] . '</span></label>';
    return $out . '</span><input class="ck-note' . ($note !== '' ? ' filled' : '') . '" name="' . ($dev ? "devnote[$key]" : "note[$key]") . '" maxlength="300" placeholder="Was ist nicht in Ordnung?" aria-label="Bemerkung" value="' . $h($note) . '">'
        . (!$p ? '<input type="hidden" name="add[]" value="__ID__">' : '') . '</div>';
};
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if ($mode === 'view'): ?><p class="lead"><?= $kind === 'items' ? '' : '<a href="' . $h($subjectLink) . '">' . $h($subjectName) . '</a> · ' ?><?= $h($insp['template_name'] ?? $template['name']) ?></p><?php endif ?>
<?php if ($mode !== 'view'): ?>
<?php
$points = $basePoints;
$external = (bool) ($template['is_external'] ?? false);
$approverDefault = array_key_first(array_filter($people, fn($p) => in_array($p['role_id'], gw_settings()['approver_roles'], true) && $p['id'] !== $user['id']))
    ?? array_key_first(array_filter($people, fn($p) => $p['id'] !== $user['id'])) ?? 0;
$val = fn($k, $d) => $_POST[$k] ?? $insp[$k] ?? $d;
$info = array_filter($points, fn($p) => !empty($p['info']));
$devCount = count(array_filter($points, fn($p) => isset($p['item_id'])));
$rateable = array_filter($points, fn($p) => empty($p['info']) && !isset($p['head']));
$doneCount = count(array_filter($rateable, fn($p) => ($p['state'] ?? '') !== ''));
$badCount = count(array_filter($rateable, fn($p) => ($p['state'] ?? '') === 'nok'));
?>
<p class="lead ck-crumb"><?= $kind === 'items' ? '' : '<a href="' . $h($subjectLink) . '">' . $h($subjectName) . '</a> · ' ?><?= $template ? 'alle ' . (int) $template['interval_months'] . ' Monate' : '' ?><?= $external ? ' · extern: ' . $h($template['external_body'] ?: 'geeignete Stelle') : '' ?></p>
<?php if ($mode === 'correct'): ?><p>Der fertige Bericht bleibt unverändert. Die Korrektur wird Version <?= $insp['version'] + 1 ?> und muss wieder abgeschlossen und freigegeben werden.</p><?php endif ?>
<form class="form report ck" method="post" data-search="pruefung.php?suche="><?= $token ?><input type="hidden" name="sig" value="<?= $pointsSig ?>">
<?php foreach ($added as $a): ?>  <input type="hidden" name="add[]" value="<?= $a['item_id'] ?>">
<?php endforeach ?>
  <div class="ck-top">
    <p class="ck-count"><b data-done><?= $doneCount ?></b> von <span data-total><?= count($rateable) ?></span> geprüft<span class="ck-bad"<?= $badCount ? '' : ' hidden' ?>> · <b data-bad><?= $badCount ?></b> Mangel</span></p>
    <span class="ck-filter" role="group" aria-label="Anzeigen"><button type="button" data-filter="all" aria-pressed="true">Alle</button><button type="button" data-filter="open" aria-pressed="false">Offen</button><button type="button" data-filter="nok" aria-pressed="false">Mängel</button></span>
    <div class="ck-bar"><i data-bar style="width:<?= $rateable ? round(100 * $doneCount / count($rateable)) : 0 ?>%"></i></div>
  </div>
  <div class="ck-tools">
      <button type="button" class="ghost" data-all-ok><?= icon('check') ?>Alle offenen in Ordnung</button>
<?php if ($kind !== 'single'): ?>      <span class="add-device"><input type="search" placeholder="Gerät hinzufügen: Name, Seriennr. oder Code" aria-label="Gerät hinzufügen" autocomplete="off" data-add-input>
        <button type="button" class="ghost" data-add-scan title="Mit der Kamera scannen"><?= icon('scan') ?></button></span>
<?php endif ?>
    <div class="scanner" data-scanner hidden></div>
    <ul class="rows add-results" data-add-results hidden></ul>
  </div>
<?php if ($mode === 'correct'): ?>  <label>Vermerk zur Korrektur<textarea name="correction_note" rows="2" required><?= $h((string) ($_POST['correction_note'] ?? '')) ?></textarea></label>
<?php endif ?>
<?php if ($info): ?>
  <details class="ck-what"><summary>Was wird geprüft</summary><ul>
<?php foreach ($info as $p): ?>    <?= isset($p['head']) ? '<li class="head">' . $h($p['text']) . '</li>' : '<li>' . $h($p['text']) . (isset($p['hint']) ? ' <small>' . $h($p['hint']) . '</small>' : '') . '</li>' ?>

<?php endforeach ?>
  </ul></details>
<?php endif ?>
  <div class="ck-list">
<?php foreach ($points as $i => $p): if (!empty($p['info'])) continue ?>
    <?= isset($p['head']) ? '<p class="ck-group' . ($p['head'] === 1 ? ' main' : '') . '">' . $h($p['text']) . '</p>' : $row($p, $i) ?>

<?php endforeach ?>
<?php if ($kind === 'items' && !$devCount): ?>    <p class="muted" data-no-devices>Noch kein Gerät: oben eines hinzufügen.</p><?php endif ?>
    <div data-added></div>
    <template data-row><?= $row(null) ?></template>
  </div>
  <section class="ck-end"><h2>Abschluss</h2>
    <div class="pair"><label>Prüfdatum<input type="date" name="performed_on" required max="<?= date('Y-m-d') ?>" value="<?= $h($val('performed_on', date('Y-m-d'))) ?>"></label>
      <label><?= $external ? 'Geprüft von (Stelle, Name)' : 'Geprüft von' ?><input name="performed_by" maxlength="160" value="<?= $h($val('performed_by', $external ? ($template['external_body'] ?? '') : gw_user_name($user))) ?>"></label></div>
<?php if ($kind === 'single'): ?>    <label>Ergebnis<select name="result" required><option value="">wählen</option>
<?php foreach (GW_RESULTS as $k => $label): ?>      <option value="<?= $k ?>"<?= $val('result', '') === $k ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach ?>    </select></label>
<?php endif ?>
    <label>Freigeber (gibt zum Schluss frei)<select name="approver" required><option value="">wählen</option>
<?php foreach ($people as $p): if ($p['id'] === $user['id']) continue ?>      <option value="<?= $p['id'] ?>"<?= (int) ($_POST['approver'] ?? $insp['approver_id'] ?? $approverDefault) === $p['id'] ? ' selected' : '' ?>><?= $h(gw_user_name($p)) ?></option>
<?php endforeach ?>
    </select><small>Prüfer bist du (<?= $h(gw_user_name($user)) ?>).</small></label>
    <label>Bemerkungen zum Bericht<textarea name="notes" rows="2"><?= $h($val('notes', '')) ?></textarea></label>
    <p class="muted">Im Bericht stehen nur die bewerteten Geräte (nicht geprüfte fallen weg). Abschließen schickt ihn zur Freigabe; Fälligkeiten und Mängel gelten ab dann.
      <a href="<?= $h($insp ? "pruefung.php?id=$id" : $subjectLink) ?>">Abbrechen</a></p>
  </section>
  <div class="ck-dock">
    <button type="submit" name="action" value="draft" class="ghost" formnovalidate>Zwischenspeichern</button>
    <button type="submit" name="action" value="finish" class="cta"><?= icon('check') ?>Abschließen</button></div>
</form>
<script src="../../logic/scanner.js"></script>
<script src="<?= $base ?>logic/geraetepruefung.js?v=<?= @filemtime(__DIR__ . '/../../../geraetepruefung.js') ?: 1 ?>"></script>
<?php else: ?>
<?php
$inspector = $people[$insp['inspector_id']] ?? null;
$approver = $people[$insp['approver_id']] ?? null;
$info = array_filter($insp['points'], fn($p) => !empty($p['info']));
$devs = array_filter($insp['points'], fn($p) => isset($p['item_id']));
$badDevs = count(array_filter($devs, fn($p) => $p['state'] === 'nok'));
?>
<?php if ($newer): ?><p class="error">Diese Version ist überholt: <a href="pruefung.php?id=<?= $newer['id'] ?>">Version <?= $newer['version'] ?></a> korrigiert sie.</p><?php endif ?>
<?php if ($insp['correction_note']): ?><p class="extern">Korrektur von Version <?= $insp['version'] - 1 ?>: <?= nl2br($h($insp['correction_note'])) ?></p><?php endif ?>
<ol class="steps">
  <li class="<?= $insp['status'] !== 'entwurf' ? 'past' : 'now' ?>">Prüfer: <?= $h(gw_user_name($inspector)) ?><br><small><?= $insp['inspector_confirmed_at'] ? 'abgeschlossen ' . gw_date($insp['inspector_confirmed_at'], true) : 'in Arbeit' ?></small></li>
  <li class="<?= $insp['status'] === 'freigegeben' ? 'past' : ($insp['status'] === 'geprueft' ? 'now' : '') ?>">Freigeber: <?= $h(gw_user_name($approver)) ?><br><small><?= $insp['approved_at'] ? 'freigegeben ' . gw_date($insp['approved_at'], true) : 'noch nicht freigegeben' ?></small></li>
</ol>
<dl class="data">
  <dt>Prüfdatum</dt><dd><?= gw_date($insp['performed_on']) ?></dd>
  <dt>Geprüft von</dt><dd><?= $h($insp['performed_by'] ?: '–') ?></dd>
<?php if ($devs): ?>  <dt>Geräte</dt><dd><?= count($devs) ?><?= $badDevs ? ", davon $badDevs nicht in Ordnung" : '' ?></dd>
<?php endif ?>
  <dt>Ergebnis</dt><dd><?= GW_RESULTS[$insp['result']] ?></dd>
  <dt>Stand</dt><dd><?= GW_STEPS[$insp['status']] ?></dd>
<?php if ($insp['notes'] !== ''): ?>  <dt>Bemerkungen</dt><dd class="note"><?= nl2br($h($insp['notes'])) ?></dd>
<?php endif ?>
</dl>
<?php if ($info): ?><h2>Was wurde geprüft</h2><ul class="mini">
<?php foreach ($info as $p): ?>  <?= isset($p['head']) ? '<li class="head"><strong>' . $h($p['text']) . '</strong></li>' : '<li><span>' . $h($p['text']) . '</span>' . (isset($p['hint']) ? '<small>' . $h($p['hint']) . '</small>' : '') . '</li>' ?>

<?php endforeach ?></ul><?php endif ?>
<table class="users">
  <thead><tr><th><?= $devs && $kind === 'items' ? 'Gerät' : 'Prüfpunkt' ?></th><th>Befund</th><th>Bemerkung</th></tr></thead>
  <tbody>
<?php foreach ($insp['points'] as $p): if (!empty($p['info'])) continue ?>
<?php if (isset($p['head'])): ?>    <tr class="head"><td colspan="3"><?= $h($p['text']) ?></td></tr>
<?php else: ?>    <tr><td><?= isset($p['item_id']) ? '<a href="geraet.php?id=' . (int) $p['item_id'] . '">' . $h($p['text']) . '</a>' : $h($p['text']) ?><?php if (isset($p['hint'])): ?><br><small><?= $h($p['hint']) ?></small><?php endif ?></td>
      <td><?= $p['state'] === 'nok' ? '<span class="status defekt">' . $states['nok'] . '</span>' : ($p['state'] === '' ? 'nicht geprüft' : $states[$p['state']]) ?><?= isset($p['actual']) ? '<br><small>Ist ' . $h($p['actual']) . '</small>' : '' ?></td><td><?= $h($p['note']) ?></td></tr>
<?php endif ?>
<?php endforeach ?>
  </tbody>
</table>
<p class="actions">
<?php if ($write && $insp['status'] === 'entwurf'): ?>  <a class="cta" href="?id=<?= $id ?>&amp;bearbeiten"><?= icon('edit') ?>Weiter prüfen</a>
<?php endif ?>
  <a class="ghost" href="protokoll.php?id=<?= $id ?>" target="_blank"><?= icon('print') ?>Bericht (PDF)</a>
</p>
<?php if ($write && $insp['status'] === 'geprueft' && $insp['approver_id'] === $user['id']): ?>
<form method="post" class="confirm"><?= $token ?>
  <p>Mit der Freigabe ist der Bericht fertig und gesperrt. Änderungen gehen danach nur noch als Korrektur.</p>
  <p class="actions"><button type="submit" name="action" value="approve" class="cta">Freigeben</button></p>
  <details class="tiny"><summary>Zurück an den Prüfer</summary><input name="why" maxlength="500" placeholder="Was ist zu ändern?" aria-label="Was ist zu ändern?"> <button type="submit" name="action" value="return" class="link">Zurückgeben</button></details>
</form>
<?php elseif ($insp['status'] === 'geprueft'): ?>
<p class="muted">Wartet auf die Freigabe durch <?= $h(gw_user_name($approver)) ?>.</p>
<?php endif ?>
<?php if ($write && ($insp['status'] === 'entwurf' || ($insp['status'] === 'freigegeben' && !$newer))): ?>
<details class="tiny more"><summary>Weitere Aktionen</summary>
<?php if ($insp['status'] === 'entwurf'): ?>  <form method="post" class="delete" data-confirm="Bericht in Arbeit löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Löschen</button></form>
<?php else: ?>  <p><a href="?id=<?= $id ?>&amp;korrektur">Korrektur anlegen</a> (neue Version mit Vermerk)</p>
<?php endif ?>
</details>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
