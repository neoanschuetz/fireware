<?php
// Importe (logic/import.php) als Explorer: links die Stapel nach Zustand, in der Mitte die Stapel bzw. die Zeilen des gewählten,
// rechts Stapel oder Zeile. Stapel kommen über den MCP-Zugang (pages/mcp.php) oder als Datei (?neu: CSV/Excel im Format des Exports).
// Übernehmen, Verwerfen, Zurücknehmen und Neu prüfen fragen in einem Fenster nach (?id=…&tun=…). ?vorlage=… / ?export=… liefern die CSV.
// Sehen und übernehmen darf jeder die eigenen Stapel der Bereiche, für die er das Recht hat, fremde nur mit allen Rechten des Bereichs (im_can_batch).
require __DIR__ . '/../../../auth.php';
require __DIR__ . '/../../../import.php';
$user = auth_require('../../login.php');
$mine = array_filter(im_areas(), fn($k) => im_can($k, $user), ARRAY_FILTER_USE_KEY);
if (!$mine) auth_deny();
$db = db();
if ($_SERVER['REQUEST_METHOD'] === 'GET') im_expire_rows();

foreach (['vorlage', 'export'] as $kind) {
    if (!isset($_GET[$kind])) continue;
    $area = (string) $_GET[$kind];
    if (!isset($mine[$area])) { http_response_code(404); exit('Diesen Bereich gibt es nicht.'); }
    im_send_csv($area, $user, $kind === 'export' ? im_export_rows($area, $user) : [], ($kind === 'export' ? "export-$area-" . date('Y-m-d') : "vorlage-$area") . '.csv');
}

$batch = isset($_GET['id']) ? im_batch((int) $_GET['id']) : null;
if ($batch && !im_can_batch($batch, $user)) $batch = null;
$batchId = $batch ? (int) $batch['id'] : 0;
$error = null;
$go = function (string $flash, string $to) {
    $_SESSION['flash'] = $flash;
    header("Location: $to", true, 303);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string) ($_POST['action'] ?? '');
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($do === 'upload') {
        $area = (string) ($_POST['area'] ?? '');
        $file = $_FILES['file'] ?? null;
        if (!isset($mine[$area])) $error = 'Bitte den Bereich wählen.';
        elseif (!$file || $file['error'] !== UPLOAD_ERR_OK) $error = 'Bitte eine Datei wählen (CSV oder Excel).';
        elseif (!preg_match('/\.(csv|txt|xlsx)$/i', $file['name'])) $error = 'Nur CSV- oder Excel-Dateien (.xlsx). Ältere .xls bitte in Excel als .xlsx oder CSV speichern.';
        else {
            try {
                $rows = im_read_file($file['tmp_name'], $file['name']);
                $made = im_create($area, trim((string) ($_POST['title'] ?? '')) ?: pathinfo($file['name'], PATHINFO_FILENAME), $file['name'], $rows, $user);
                $go(count($rows) . ' Zeilen sind als Stapel angelegt. Bitte prüfen und dann übernehmen.', "index.php?id={$made['id']}");
            } catch (InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
    } elseif ($batch && $do === 'row') {
        $row = (int) ($_POST['row'] ?? 0);
        $error = im_set_action($row, $batchId, (string) ($_POST['choice'] ?? ''));
        if (!$error) $go('Gespeichert.', "index.php?id=$batchId&zeile=$row");
    } elseif ($batch && $do === 'recheck') {
        im_recheck($batchId, $user);
        $go('Neu geprüft.', "index.php?id=$batchId");
    } elseif ($batch && $do === 'apply') {
        try {
            [$done, $skipped] = im_apply($batchId, $user);
            $go("Übernommen: $done Zeilen" . ($skipped ? ", $skipped übersprungen." : '.'), "index.php?id=$batchId");
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Import ' . $batchId . ': ' . $e);
            $error = 'Beim Übernehmen ging etwas schief, es ist nichts übernommen: ' . $e->getMessage();
        }
    } elseif ($batch && $do === 'discard') {
        $error = im_discard($batchId, $user);
        if (!$error) $go('Der Stapel ist verworfen.', "index.php?id=$batchId");
    } elseif ($batch && $do === 'undo') {
        $problems = im_undo($batchId, $user);
        if (!$problems) $go('Der Stapel ist zurückgenommen.', "index.php?id=$batchId");
        $error = 'Zurücknehmen geht nicht, es ist nichts geändert: ' . implode(' ', array_slice($problems, 0, 8)) . (count($problems) > 8 ? ' …' : '');
    }
    if ($error) http_response_code(422);
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$areaName = fn(string $a) => isset(im_areas()[$a]) ? im_areas()[$a]['group'] . ': ' . im_areas()[$a]['name'] : $a;

// Datei hochladen (Fenster)
if (isset($_GET['neu'])) {
    $title = 'Datei importieren';
    require __DIR__ . '/../../../admin.php';
    $pick = (string) ($_POST['area'] ?? $_GET['bereich'] ?? '');
    if ($error) echo '<p class="error" role="alert">' . $h($error) . '</p>';
    echo '<form class="form" method="post" enctype="multipart/form-data" action="index.php?neu"><input type="hidden" name="token" value="' . $h(auth_token()) . '"><input type="hidden" name="action" value="upload">'
        . '<label>Bereich<select name="area" required><option value="">Bitte wählen</option>';
    foreach ($mine as $k => $a) echo '<option value="' . $h($k) . '"' . ($pick === $k ? ' selected' : '') . '>' . $h($a['group'] . ': ' . $a['name']) . '</option>';
    echo '</select></label>'
        . '<label>Datei<input type="file" name="file" accept=".csv,.txt,.xlsx" required><small>CSV oder Excel (.xlsx, erstes Tabellenblatt). Erste Zeile = Spaltenköpfe wie im Export.</small></label>'
        . '<label>Titel<input name="title" maxlength="160" value="' . $h($_POST['title'] ?? '') . '" placeholder="z. B. Mitgliederliste 2019"><small>Leer = Dateiname.</small></label>'
        . '<p><button type="submit" class="cta">Als Stapel anlegen</button></p>'
        . '<p class="muted">Noch nichts wird übernommen: Der Stapel lässt sich erst ansehen und dann übernehmen.</p></form>'
        . '<h2>Format</h2><p class="muted">Spalten und Schreibweise wie im Export: Datum TT.MM.JJJJ, Auswahlwerte als Text, ja/nein.</p>'
        . '<p class="muted">Zugeordnet wird über die Spalte <strong>ID</strong>: Zeilen mit ID ändern genau diesen Datensatz (leere Zellen ändern nichts), Zeilen ohne ID werden neu angelegt. '
        . 'Also: exportieren, in Excel ändern oder Zeilen ohne ID anfügen, wieder einlesen. Fehlt die Spalte ID ganz (alte Listen), wird wie bisher über Namen zugeordnet.</p>'
        . '<p class="muted">Leere Vorlage oder vorhandene Daten:</p><ul class="mini">';
    foreach ($mine as $k => $a) echo '<li><span>' . $h($a['group'] . ': ' . $a['name']) . '</span><span><a href="index.php?vorlage=' . $h($k) . '">Vorlage</a> · <a href="index.php?export=' . $h($k) . '">Export</a></span></li>';
    echo '</ul>';
    require __DIR__ . '/../../../footer.php';
    exit;
}

// Nachfrage vor Übernehmen, Verwerfen, Zurücknehmen, Neu prüfen (Fenster)
$asks = [
    'uebernehmen' => ['offen', 'apply', 'Stapel übernehmen', 'Übernehmen'],
    'verwerfen' => ['offen', 'discard', 'Stapel verwerfen', 'Verwerfen'],
    'pruefen' => ['offen', 'recheck', 'Neu prüfen', 'Neu prüfen'],
    'zuruecknehmen' => ['uebernommen', 'undo', 'Stapel zurücknehmen', 'Zurücknehmen'],
];
$ask = $batch ? ($asks[$_GET['tun'] ?? ''] ?? null) : null;
if ($ask && $batch['status'] === $ask[0]) {
    $title = $ask[2];
    require __DIR__ . '/../../../admin.php';
    $q = $db->prepare('SELECT action, COUNT(*) FROM im_rows WHERE batch_id = ? AND state <> \'fehler\' GROUP BY action');
    $q->execute([$batchId]);
    $act = array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR));
    $text = match ($ask[1]) {
        'apply' => 'In „' . $batch['title'] . '“ werden ' . (($act['neu'] ?? 0) ? ($act['neu'] . ' Datensätze neu angelegt') : 'keine Datensätze neu angelegt')
            . (($act['ergaenzen'] ?? 0) ? ' und ' . $act['ergaenzen'] . ' vorhandene ergänzt' : '') . '. Zeilen mit Fehler und übersprungene bleiben draußen. Danach lässt sich der Stapel zurücknehmen, solange an den neuen Datensätzen nichts hängt.',
        'discard' => 'Der Stapel „' . $batch['title'] . '“ wird nicht übernommen. Er bleibt zum Nachsehen in der Liste.',
        'recheck' => 'Alle Zeilen werden gegen den heutigen Stand geprüft, z. B. nachdem die Personen eines anderen Stapels übernommen sind. Eigene Entscheidungen bleiben, solange sie noch gehen.',
        'undo' => 'Alles, was „' . $batch['title'] . '“ angelegt hat, wird gelöscht, ergänzte Felder bekommen ihren alten Wert. Das geht nur, wenn seitdem nichts darauf aufbaut; sonst ändert sich nichts.',
    };
    echo '<form class="form" method="post" action="index.php?id=' . $batchId . '"><input type="hidden" name="token" value="' . $h(auth_token()) . '">'
        . '<p>' . $h($text) . '</p><p class="actions"><button type="submit" name="action" value="' . $ask[1] . '" class="cta">' . $h($ask[3]) . '</button>'
        . '<a href="index.php?id=' . $batchId . '">Abbrechen</a></p></form>';
    require __DIR__ . '/../../../footer.php';
    exit;
}

// Stapel für den Baum
$areaKeys = array_keys($mine);
$q = $db->prepare('SELECT b.id, b.area, b.title, b.source, b.status, b.created_at, b.created_by, (SELECT COUNT(*) FROM im_rows r WHERE r.batch_id = b.id) AS n
    FROM im_batches b WHERE b.area IN (' . implode(',', array_fill(0, count($areaKeys), '?')) . ') ORDER BY b.id DESC LIMIT 500');
$q->execute($areaKeys);
$batches = array_values(array_filter($q->fetchAll(), fn($b) => im_can_batch($b, $user)));
$status = $batch['status'] ?? (isset(IM_STATUS[$_GET['zustand'] ?? '']) ? $_GET['zustand'] : 'offen');
$shown = array_values(array_filter($batches, fn($b) => $b['status'] === $status));
$rowSel = null;
$rows = $batch ? im_rows($batchId) : [];
foreach ($rows as $r) if ((int) $r['id'] === (int) ($_GET['zeile'] ?? 0)) $rowSel = $r;

$title = $rowSel ? "Zeile {$rowSel['nr']}" : ($batch ? $batch['title'] : 'Importe');
$bare = true;
require __DIR__ . '/../../../admin.php';

// Kurzbezeichnung einer Zeile aus den Werten der Datei
$cols = $batch ? im_columns($batch['area']) : [];
$fieldDefs = $batch ? im_areas()[$batch['area']]['fields'] : [];
$val = function (array $data) use ($cols, $fieldDefs): array {
    $out = [];
    foreach ($data as $k => $x) {
        $key = $cols[im_norm((string) $k)] ?? null;
        if ($key === null || !is_scalar($x)) continue;
        // Datum und Uhrzeit wie im Export zeigen (Excel liefert sie als Zahl)
        $f = $fieldDefs[$key];
        $out[$key] = in_array($f[1], ['date', 'time'], true) && ($n = im_value($f, $x, $problem)) !== null && !$problem ? im_format($f, $n) : trim((string) $x);
    }
    return $out;
};
$label = function (array $d, string $area): string {
    $g = fn($k) => $d[$k] ?? '';
    $s = match ($area) {
        'personen' => trim($g('nachname') . ', ' . $g('vorname'), ', '),
        'akte' => trim($g('vorname') . ' ' . $g('nachname')) . ' · ' . trim($g('art') . ' ' . $g('bezeichnung')),
        'standorte' => $g('pfad'),
        'geraete' => $g('name'),
        'pruefungen' => $g('geraet') . ' · ' . $g('vorlage') . ' ' . $g('datum'),
        'maengel' => $g('geraet') . ' · ' . mb_substr($g('beschreibung'), 0, 60),
        'einsaetze' => $g('datum') . ' ' . $g('stichwort'),
        'fahrten' => $g('fahrzeug') . ' ' . $g('datum') . ' · ' . $g('km_start') . '–' . $g('km_ende') . ' km',
        'termine' => $g('datum') . ' ' . $g('titel'),
        default => '',
    };
    return trim($s, ' ·') ?: '(leer)';
};
$dots = ['ok' => 'ok', 'warnung' => 'mangel', 'dublette' => 'ausgemustert', 'fehler' => 'defekt'];

$tools = [['plus', 'Datei importieren', 'index.php?neu']];
if ($batch && $batch['status'] === 'offen') {
    $tools[] = ['check', 'Übernehmen', "index.php?id=$batchId&tun=uebernehmen", false, true];
    $tools[] = ['search', 'Neu prüfen', "index.php?id=$batchId&tun=pruefen", false, true];
    $tools[] = ['archive', 'Verwerfen', "index.php?id=$batchId&tun=verwerfen", false, true];
} elseif ($batch && $batch['status'] === 'uebernommen') {
    $tools[] = ['back', 'Zurücknehmen', "index.php?id=$batchId&tun=zuruecknehmen", false, true];
}
$tools[] = ['account', 'MCP-Zugang', '../konto.php'];

$detail = null;
if ($rowSel) {
    $area = $batch['area'];
    $fields = im_areas()[$area]['fields'];
    $open = $batch['status'] === 'offen';
    $check = $open ? im_check_row($area, $rowSel['data'], $user, im_has_id($area, array_column($rows, 'data'))) : null;
    $msgs = $check['m'] ?? $rowSel['messages'];
    $html = $msgs ? '<ul class="mini">' . implode('', array_map(fn($m) => '<li class="' . ($m[0] === 'fehler' ? 'error' : ($m[0] === 'warnung' ? 'hint' : 'muted')) . '"><span>'
        . $h(ucfirst($m[0]) . ': ' . $m[1]) . '</span></li>', $msgs)) . '</ul>' : '';
    // Vorhandener Datensatz, wenn er sich ergänzen lässt: zum Vergleich daneben
    $match = $check['match'] ?? $rowSel['match_id'];
    $existing = null;
    if ($match && !empty(im_areas()[$area]['merge'])) $existing = im_export_rows($area, $area === 'fahrten' ? im_driver_user() : $user, (int) $match)[0] ?? null;
    $given = $val($rowSel['data']);
    $html .= '<h2>Werte</h2><dl>';
    foreach ($fields as $k => $f) {
        $shownVal = $check ? im_format($f, $check['v'][$k]) : ($given[$k] ?? '');
        $old = $existing && array_key_exists($k, $existing) && $k !== 'id' ? im_format($f, $existing[$k]) : null;
        if ($shownVal === '') continue; // leere Zellen ändern beim Ergänzen nichts
        $html .= '<dt>' . $h($f[0]) . '</dt><dd>' . ($shownVal !== '' ? nl2br($h($shownVal)) : '<span class="muted">–</span>')
            . ($old !== null && $old !== $shownVal ? '<br><small class="muted">vorhanden: ' . $h($old !== '' ? $old : '–') . '</small>' : '') . '</dd>';
    }
    $html .= '</dl>';
    if ($match) $html .= '<p class="muted">' . (!empty($check['strict']) ? 'Über die ID zugeordnet' : 'Schon vorhanden in FIREWARE') . ($existing ? '; „ergänzen“ übernimmt die Werte aus der Datei, wo sie abweichen (leere Zellen ändern nichts).' : '.') . '</p>';
    if ($open) {
        $state = $check['state'];
        $choices = ['ueberspringen' => IM_ACTIONS['ueberspringen']];
        if ($state !== 'fehler') $choices = ['neu' => $match ? 'Trotzdem neu anlegen' : IM_ACTIONS['neu']] + $choices;
        if ($state !== 'fehler' && $existing) $choices = ['ergaenzen' => IM_ACTIONS['ergaenzen']] + $choices;
        $html .= '<h2>Beim Übernehmen</h2><form class="form" method="post" action="index.php?id=' . $batchId . '"><input type="hidden" name="token" value="' . $h(auth_token()) . '">'
            . '<input type="hidden" name="action" value="row"><input type="hidden" name="row" value="' . (int) $rowSel['id'] . '">';
        foreach ($choices as $k => $t) $html .= '<label class="check"><input type="radio" name="choice" value="' . $k . '"' . ($rowSel['action'] === $k ? ' checked' : '') . '> ' . $h($t) . '</label>';
        $html .= '<p><button type="submit" class="cta">Speichern</button></p></form>';
    } elseif ($rowSel['log']) {
        $made = array_count_values(array_map(fn($op) => (IM_LABELS[$op['t']] ?? null) . (!empty($op['neu']) ? ' angelegt' : (isset($op['weg']) ? ' entfernt' : ' ergänzt')), array_filter($rowSel['log'], fn($op) => isset(IM_LABELS[$op['t']]))));
        $html .= '<h2>Übernommen</h2><p>' . $h(implode(', ', array_map(fn($k, $n) => $n > 1 ? "$n× $k" : $k, array_keys($made), $made)) ?: 'nichts geändert') . '</p>';
    } else {
        $html .= '<p class="muted">' . $h($batch['status'] === 'uebernommen' ? 'Nicht übernommen (' . IM_ACTIONS[$rowSel['action']] . ').' : IM_STATUS[$batch['status']] . '.') . '</p>';
    }
    $detail = ['title' => "Zeile {$rowSel['nr']}: " . $label($given, $area), 'back' => "index.php?id=$batchId", 'html' => $html];
} elseif ($batch) {
    $counts = im_counts($batchId);
    $acts = array_count_values(array_column($rows, 'action'));
    $html = '<dl><dt>Bereich</dt><dd>' . $h($areaName($batch['area'])) . '</dd>'
        . '<dt>Quelle</dt><dd>' . $h($batch['source'] ?: '–') . '</dd>'
        . '<dt>Angelegt</dt><dd>' . date('d.m.Y, H:i', strtotime($batch['created_at'])) . ($batch['creator'] || $batch['creator_email'] ? ' von ' . $h($batch['creator'] ?: $batch['creator_email']) : '') . '</dd>'
        . '<dt>Zustand</dt><dd>' . $h(IM_STATUS[$batch['status']]) . ($batch['done_at'] ? ' am ' . date('d.m.Y, H:i', strtotime($batch['done_at'])) . ($batch['doer'] ? ' von ' . $h($batch['doer']) : '') : '') . '</dd>'
        . '<dt>Zeilen</dt><dd>' . count($rows) . ': ' . $h(implode(', ', array_filter(array_map(fn($k) => $counts[$k] ? $counts[$k] . ' ' . IM_STATES[$k] : '', array_keys(IM_STATES))))) . '</dd>';
    if ($batch['status'] === 'offen') $html .= '<dt>Übernehmen</dt><dd>' . $h(implode(', ', array_map(fn($k) => ($acts[$k] ?? 0) . ' ' . IM_ACTIONS[$k], array_keys(IM_ACTIONS)))) . '</dd>';
    $html .= '</dl>';
    if ($batch['status'] === 'offen') $html .= '<p class="muted">Zeile anklicken: ansehen und entscheiden, ob sie neu angelegt, ein vorhandener Datensatz ergänzt oder sie übersprungen wird. Übernehmen über die Werkzeugleiste.</p>';
    $detail = ['title' => $batch['title'], 'back' => "index.php?zustand={$batch['status']}", 'html' => $html];
}

$tree = [];
foreach (IM_STATUS as $k => $t) {
    $of = array_values(array_filter($batches, fn($b) => $b['status'] === $k));
    $tree[] = [$t, "index.php?zustand=$k", ['offen' => 'inventory', 'uebernommen' => 'check', 'verworfen' => 'archive', 'rueckgaengig' => 'back'][$k], 'count' => count($of),
        'current' => !$batch && $status === $k,
        'children' => $k === 'offen' || $k === $status ? array_map(fn($b) => [$b['title'], "index.php?id={$b['id']}", 'text', 'count' => $b['n'], 'current' => $batchId === (int) $b['id']], array_slice($of, 0, 50)) : []];
}

if ($batch) {
    $list = ['label' => 'Zeilen', 'title' => $batch['title'], 'back' => "index.php?zustand={$batch['status']}", 'empty' => 'Keine Zeilen.',
        'items' => array_map(function ($r) use ($batch, $batchId, $val, $label, $dots, $rowSel) {
            $m = $r['messages'];
            usort($m, fn($a, $b) => array_search($a[0], ['fehler', 'warnung', 'hinweis']) <=> array_search($b[0], ['fehler', 'warnung', 'hinweis']));
            return [$label($val($r['data']), $batch['area']), "index.php?id=$batchId&zeile={$r['id']}", 'dot' => $dots[$r['state']], 'dotTitle' => IM_STATES[$r['state']],
                'sub' => $m ? $m[0][1] : '', 'meta' => "Z. {$r['nr']} · " . ($r['log'] ? 'übernommen' : IM_ACTIONS[$r['action']]),
                'selected' => $rowSel && (int) $rowSel['id'] === (int) $r['id']];
        }, $rows)];
} else {
    $list = ['label' => 'Stapel', 'title' => IM_STATUS[$status], 'empty' => $status === 'offen' ? 'Kein offener Stapel. Neue kommen über „Datei importieren“ oder den MCP-Zugang (Claude).' : 'Keine Stapel.',
        'items' => array_map(fn($b) => [$b['title'], "index.php?id={$b['id']}", 'text', 'sub' => $areaName($b['area']) . ($b['source'] ? ' · ' . $b['source'] : ''),
            'meta' => date('d.m.Y', strtotime($b['created_at'])) . " · {$b['n']} Zeilen"], $shown)];
}
?>
<main class="page explorer-page">
<?= $topNav ?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?= fw_explorer([
    'tools' => $tools,
    'flash' => $flash,
    'tree' => ['label' => 'Stapel', 'items' => $tree],
    'list' => $list,
    'detail' => $detail,
    'detailEmpty' => $batch ? 'Zeile wählen.' : 'Stapel wählen.',
    'pane' => $detail ? 'detail' : (isset($_GET['baum']) ? 'tree' : 'list'),
]) ?>
</main>
<?php require __DIR__ . '/../../../footer.php'; ?>
