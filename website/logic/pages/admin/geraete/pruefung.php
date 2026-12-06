<?php
// Eine Prüfung mit Protokoll. ?geraet=…&vorlage=… bzw. ?ort=…&vorlage=… (Standort samt Beladung) legt eine an, ?id=… zeigt sie,
// &bearbeiten ändert den Entwurf. Die Vorlage muss dem Gerät bzw. Standort noch nicht zugeordnet sein: das geschieht beim Bestätigen.
// Ablauf: Entwurf > der Prüfer bestätigt (dann steht die nächste Fälligkeit fest) > der Freigeber gibt frei (dann gesperrt).
// Eine freigegebene Prüfung ändert man nur über eine Korrektur: neue Version derselben Nummer mit Vermerk.
require __DIR__ . '/../../../geraete.php';
$user = gw_page('geraete');
$db = db();
$error = null;
$people = gw_users_with('geraete');

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$insp = null;
if ($id) {
    $q = $db->prepare('SELECT * FROM gw_inspections WHERE id = ?');
    $q->execute([$id]);
    $insp = $q->fetch() ?: null;
    if (!$insp) { http_response_code(404); exit('Diese Prüfung gibt es nicht.'); }
    $insp['points'] = json_decode($insp['points'], true);
}
// Geprüft wird ein Gerät ($item) oder ein Standort samt Beladung ($place)
$placeId = $insp ? $insp['location_id'] : (isset($_GET['ort']) ? (int) $_GET['ort'] : null);
$place = $placeId !== null ? gw_locations()[$placeId] ?? null : null;
$item = $placeId === null ? gw_item($insp['item_id'] ?? (int) ($_GET['geraet'] ?? 0)) : null;
if (!$item && !$place) { http_response_code(404); exit('Dieses Gerät oder diesen Standort gibt es nicht.'); }
$target = $place ? 'location' : 'item';
$subjectId = $place ? $place['id'] : $item['id'];
$subjectName = $place ? gw_location_path($place['id']) : $item['name'];
$subjectLink = $place ? gw_explore($place['id']) : 'geraet.php?id=' . $item['id'];
$template = null;
if (!$insp) {
    $q = $db->prepare('SELECT * FROM gw_templates WHERE id = ?');
    $q->execute([(int) ($_GET['vorlage'] ?? 0)]);
    $template = $q->fetch() ?: null;
    if (!$template) { http_response_code(404); exit('Diese Prüfvorlage gibt es nicht.'); }
    if ($template['target'] !== $target) { http_response_code(404); exit($place ? 'Diese Prüfvorlage ist für Geräte, nicht für Standorte.' : 'Diese Prüfvorlage ist für Standorte, nicht für einzelne Geräte.'); }
} elseif ($insp['template_id']) {
    $q = $db->prepare('SELECT * FROM gw_templates WHERE id = ?');
    $q->execute([$insp['template_id']]);
    $template = $q->fetch() ?: null;
}
$q = $db->prepare('SELECT id, version, status FROM gw_inspections WHERE number = ? AND version > ? ORDER BY version DESC LIMIT 1');
$q->execute([$insp['number'] ?? '', $insp['version'] ?? 0]);
$newer = $insp ? $q->fetch() : null;
$mode = !$insp ? 'new' : (isset($_GET['bearbeiten']) && $insp['status'] === 'entwurf' ? 'edit' : (isset($_GET['korrektur']) && $insp['status'] === 'freigegeben' && !$newer ? 'correct' : 'view'));
// Ansehen genügt Lesen; anlegen, bearbeiten, korrigieren, bestätigen, freigeben, löschen nur mit Schreiben
$write = gw_full(true);
if ($mode !== 'view') gw_need_write();

// Formular einlesen und prüfen; gibt die Felder zurück oder setzt $error
function read_form(array $people, ?array $template, array $points, bool $correction, ?string &$error): ?array {
    $f = [
        'performed_on' => (string) ($_POST['performed_on'] ?? ''),
        'performed_by' => mb_substr(trim((string) ($_POST['performed_by'] ?? '')), 0, 160),
        'result' => (string) ($_POST['result'] ?? ''),
        'notes' => trim((string) ($_POST['notes'] ?? '')),
        'inspector_id' => (int) ($_POST['inspector'] ?? 0),
        'approver_id' => (int) ($_POST['approver'] ?? 0),
    ];
    $out = [];
    foreach ($points as $i => $p) {
        if (isset($p['head'])) { $out[] = ['text' => $p['text'], 'head' => $p['head']]; continue; }
        $state = $_POST['state'][$i] ?? '';
        $out[] = array_intersect_key($p, ['text' => 1, 'hint' => 1, 'item_id' => 1])
            + ['state' => in_array($state, ['ok', 'nok', 'na'], true) ? $state : '', 'note' => mb_substr(trim((string) ($_POST['note'][$i] ?? '')), 0, 300)];
    }
    $f['points'] = $out;
    $f['correction_note'] = $correction ? trim((string) ($_POST['correction_note'] ?? '')) : null;
    if (!fw_date($f['performed_on']) || $f['performed_on'] > date('Y-m-d')) $error = 'Bitte ein gültiges Prüfdatum eingeben (nicht in der Zukunft).';
    elseif (in_array('', array_column($out, 'state'), true)) $error = 'Bitte jeden Prüfpunkt bewerten (in Ordnung, nicht in Ordnung oder entfällt).';
    elseif (!isset(GW_RESULTS[$f['result']])) $error = 'Bitte das Ergebnis wählen.';
    elseif ($f['result'] === 'bestanden' && in_array('nok', array_column($out, 'state'), true)) $error = 'Ein Prüfpunkt ist nicht in Ordnung: das Ergebnis kann nicht „bestanden“ sein.';
    elseif (!isset($people[$f['inspector_id']], $people[$f['approver_id']])) $error = 'Bitte Prüfer und Freigeber auswählen.';
    elseif ($f['inspector_id'] === $f['approver_id']) $error = 'Prüfer und Freigeber müssen zwei verschiedene Personen sein.';
    elseif ($correction && $f['correction_note'] === '') $error = 'Bitte vermerken, was korrigiert wird und warum.';
    return $error ? null : $f;
}

// Prüfpunkte einer neuen Prüfung: die der Vorlage, bei einem Standort dazu die Beladung (Stand jetzt; im Protokoll bleibt sie so)
$basePoints = $insp ? $insp['points'] : [...gw_points($template['points']), ...($place ? gw_load_points($place['id']) : [])];
$pointsSig = substr(sha1(json_encode($basePoints)), 0, 16);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save' && in_array($mode, ['new', 'edit', 'correct'], true)) {
        $f = ($_POST['sig'] ?? '') === $pointsSig ? read_form($people, $template, $basePoints, $mode === 'correct', $error) : null;
        if (!$f && !$error) {
            $error = 'Die Prüfpunkte haben sich inzwischen geändert (z. B. die Beladung). Bitte die Punkte noch einmal bewerten.';
            unset($_POST['state'], $_POST['note']); // gehörten zu anderen Punkten
        }
        if ($f) {
            $json = json_encode($f['points'], JSON_UNESCAPED_UNICODE);
            if ($mode === 'edit') {
                $db->prepare('UPDATE gw_inspections SET performed_on = ?, performed_by = ?, result = ?, points = ?, notes = ?, inspector_id = ?, approver_id = ? WHERE id = ? AND status = \'entwurf\'')
                    ->execute([$f['performed_on'], $f['performed_by'], $f['result'], $json, $f['notes'], $f['inspector_id'], $f['approver_id'], $id]);
                gw_redirect("pruefung.php?id=$id", 'Der Entwurf ist gespeichert.');
            }
            $db->beginTransaction();
            if ($mode === 'new') {
                // Prüfnummer: P-Jahr-laufende Nummer
                $year = date('Y');
                $q = $db->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(number, 8) AS UNSIGNED)), 0) + 1 FROM gw_inspections WHERE number LIKE ? FOR UPDATE');
                $q->execute(["P-$year-%"]);
                $number = sprintf('P-%s-%04d', $year, $q->fetchColumn());
                $version = 1;
            } else { $number = $insp['number']; $version = $insp['version'] + 1; }
            $db->prepare('INSERT INTO gw_inspections (number, version, item_id, location_id, template_id, template_name, performed_on, performed_by, result, points, notes, correction_note, inspector_id, approver_id, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$number, $version, $item['id'] ?? null, $place['id'] ?? null, $template['id'] ?? null, $insp['template_name'] ?? $template['name'], $f['performed_on'], $f['performed_by'], $f['result'], $json, $f['notes'],
                    $f['correction_note'], $f['inspector_id'], $f['approver_id'], $user['id']]);
            $new = (int) $db->lastInsertId();
            $db->commit();
            gw_redirect("pruefung.php?id=$new", $mode === 'new' ? "Prüfung $number ist als Entwurf angelegt." : "Korrektur $number v$version ist angelegt.");
        }
    } elseif ($insp && $action === 'confirm' && $insp['status'] === 'entwurf' && $insp['inspector_id'] === $user['id']) {
        // Statuswechsel nur aus dem erwarteten Stand (in SQL geprüft): zwei gleichzeitige Klicks können das Vier-Augen-Prinzip nicht verschränken
        $db->beginTransaction();
        $q = $db->prepare("UPDATE gw_inspections SET status = 'geprueft', inspector_confirmed_at = NOW() WHERE id = ? AND status = 'entwurf' AND inspector_id = ? AND inspector_id <> approver_id");
        $q->execute([$id, $user['id']]);
        if (!$q->rowCount()) { $db->rollBack(); gw_redirect("pruefung.php?id=$id", 'Die Prüfung ist inzwischen geändert worden. Bitte den aktuellen Stand ansehen.'); }
        // Nächste Fälligkeit ab dem Prüfdatum; war die Vorlage noch nicht zugeordnet, ist sie es jetzt (nicht bei einer Korrektur:
        // eine inzwischen abgewählte Vorlage käme sonst mit alter Fälligkeit zurück)
        if ($template && $template['target'] === $target) gw_set_due($target, $subjectId, $template['id'], date('Y-m-d', strtotime($insp['performed_on'] . ' +' . $template['interval_months'] . ' months')), $insp['version'] === 1);
        if ($place) {
            // Standortprüfung: jedes Gerät der Beladung mit „nicht in Ordnung“ bekommt einen Mangel (nach Zurückgeben und erneutem
            // Bestätigen oder bei einer Korrektur wird der offene Mangel dieser Prüfung aktualisiert statt doppelt angelegt)
            $find = $db->prepare("SELECT id FROM gw_defects WHERE item_id = ? AND resolved_at IS NULL AND text LIKE ? ORDER BY id DESC LIMIT 1");
            foreach ($insp['points'] as $p) {
                if (($p['state'] ?? '') !== 'nok' || empty($p['item_id']) || (gw_item((int) $p['item_id'])['status'] ?? 'ausgemustert') === 'ausgemustert') continue;
                $text = "Prüfung {$insp['number']} ({$insp['template_name']}, $subjectName): nicht in Ordnung" . ($p['note'] !== '' ? "\n{$p['note']}" : '');
                $find->execute([$p['item_id'], 'Prüfung ' . addcslashes($insp['number'], '%_\\') . ' (%']);
                if ($open = $find->fetchColumn()) $db->prepare('UPDATE gw_defects SET text = ? WHERE id = ?')->execute([$text, $open]);
                else $db->prepare('INSERT INTO gw_defects (item_id, reported_by, text, unready) VALUES (?, ?, ?, 0)')->execute([$p['item_id'], $user['id'], $text]);
                gw_refresh_status((int) $p['item_id']);
            }
        } elseif ($insp['result'] !== 'bestanden') {
            $text = "Prüfung {$insp['number']} ({$insp['template_name']}): " . GW_RESULTS[$insp['result']] . ($insp['notes'] !== '' ? "\n{$insp['notes']}" : '');
            // Nach Zurückgeben und erneutem Bestätigen (oder bei einer Korrektur) gibt es den offenen Mangel dieser Prüfung schon: aktualisieren statt doppelt
            $q = $db->prepare("SELECT id FROM gw_defects WHERE item_id = ? AND resolved_at IS NULL AND text LIKE ? ORDER BY id DESC LIMIT 1");
            $q->execute([$item['id'], 'Prüfung ' . addcslashes($insp['number'], '%_\\') . ' (%']);
            if ($open = $q->fetchColumn()) $db->prepare('UPDATE gw_defects SET text = ?, unready = ? WHERE id = ?')->execute([$text, $insp['result'] === 'nicht_bestanden' ? 1 : 0, $open]);
            else $db->prepare('INSERT INTO gw_defects (item_id, reported_by, text, unready) VALUES (?, ?, ?, ?)')
                ->execute([$item['id'], $user['id'], $text, $insp['result'] === 'nicht_bestanden' ? 1 : 0]);
            gw_refresh_status($item['id']);
        }
        $db->commit();
        $approver = $people[$insp['approver_id']] ?? null;
        if ($approver) send_mail([$approver['email']], "FIREWARE Inventur: Prüfung {$insp['number']} freigeben", gw_user_name($user) . " hat die Prüfung {$insp['number']} ($subjectName, {$insp['template_name']}) bestätigt. Bitte prüfen und freigeben:\n\n" . gw_url("pruefung.php?id=$id"));
        gw_redirect("pruefung.php?id=$id", 'Bestätigt. Jetzt fehlt noch die Freigabe.');
    } elseif ($insp && $action === 'approve' && $insp['status'] === 'geprueft' && $insp['approver_id'] === $user['id']) {
        $q = $db->prepare("UPDATE gw_inspections SET status = 'freigegeben', approved_at = NOW() WHERE id = ? AND status = 'geprueft' AND approver_id = ? AND inspector_id <> approver_id");
        $q->execute([$id, $user['id']]);
        if (!$q->rowCount()) gw_redirect("pruefung.php?id=$id", 'Die Prüfung ist inzwischen geändert worden. Bitte den aktuellen Stand ansehen.');
        gw_redirect("pruefung.php?id=$id", 'Freigegeben. Das Protokoll ist jetzt gesperrt; bitte ausdrucken und unterschreiben.');
    } elseif ($insp && $action === 'return' && $insp['status'] === 'geprueft' && $insp['approver_id'] === $user['id']) {
        $q = $db->prepare("UPDATE gw_inspections SET status = 'entwurf', inspector_confirmed_at = NULL WHERE id = ? AND status = 'geprueft'");
        $q->execute([$id]);
        if (!$q->rowCount()) gw_redirect("pruefung.php?id=$id", 'Die Prüfung ist inzwischen geändert worden. Bitte den aktuellen Stand ansehen.');
        $inspector = $people[$insp['inspector_id']] ?? null;
        $why = trim((string) ($_POST['why'] ?? ''));
        if ($inspector) send_mail([$inspector['email']], "FIREWARE Inventur: Prüfung {$insp['number']} zurückgegeben", gw_user_name($user) . " hat die Prüfung {$insp['number']} zurückgegeben" . ($why !== '' ? ":\n\n$why" : '.') . "\n\n" . gw_url("pruefung.php?id=$id"));
        gw_redirect("pruefung.php?id=$id", 'Zurück an den Prüfer.');
    } elseif ($insp && $action === 'delete' && $insp['status'] === 'entwurf') {
        $db->prepare("DELETE FROM gw_inspections WHERE id = ? AND status = 'entwurf'")->execute([$id]);
        gw_redirect($subjectLink, 'Der Entwurf ist gelöscht.');
    }
    if (!$error) $error = 'Das geht in diesem Schritt nicht (mehr). Bitte die Seite neu laden.';
    http_response_code(422);
}

$flash = gw_flash();
$title = ['new' => 'Neue Prüfung', 'edit' => 'Prüfung bearbeiten', 'correct' => 'Korrektur', 'view' => $insp ? $insp['number'] . ($insp['version'] > 1 ? ' v' . $insp['version'] : '') : ''][$mode];
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$states = ['ok' => 'in Ordnung', 'nok' => 'nicht in Ordnung', 'na' => 'entfällt'];
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<p class="lead"><a href="<?= $h($subjectLink) ?>"><?= $h($subjectName) ?></a> · <?= $h($insp['template_name'] ?? $template['name']) ?></p>
<?php if ($mode !== 'view'): ?>
<?php
$points = $basePoints;
$loadCount = count(array_filter($points, fn($p) => isset($p['item_id'])));
$external = (bool) ($template['is_external'] ?? false);
$approverDefault = array_key_first(array_filter($people, fn($p) => in_array($p['role_id'], gw_settings()['approver_roles'], true) && $p['id'] !== $user['id'])) ?? 0;
$val = fn($k, $d) => $_POST[$k] ?? $insp[$k] ?? $d;
?>
<?php if ($external): ?><p class="extern">Diese Prüfung darf der Gerätewart nicht selbst durchführen: <?= $h($template['external_body'] ?: 'geeignete Stelle') ?>. Hier wird ihr Ergebnis eingetragen.</p><?php endif ?>
<?php if ($mode === 'correct'): ?><p>Die freigegebene Version bleibt unverändert. Die Korrektur wird Version <?= $insp['version'] + 1 ?> und muss wieder bestätigt und freigegeben werden.</p><?php endif ?>
<?php if ($place && $mode === 'new'): ?><p>Die Beladung kommt aus der Inventur: <?= $loadCount ?> Gerät<?= $loadCount === 1 ? '' : 'e' ?> in <?= $h($subjectName) ?>, jedes einzeln. Geräte mit „nicht in Ordnung“ bekommen beim Bestätigen einen Mangel.</p><?php endif ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save"><input type="hidden" name="sig" value="<?= $pointsSig ?>">
<?php if ($mode === 'correct'): ?>  <label>Vermerk zur Korrektur<textarea name="correction_note" rows="2" required><?= $h((string) ($_POST['correction_note'] ?? '')) ?></textarea></label>
<?php endif ?>
  <label>Prüfdatum<input type="date" name="performed_on" required max="<?= date('Y-m-d') ?>" value="<?= $h($val('performed_on', date('Y-m-d'))) ?>"></label>
  <label><?= $external ? 'Geprüft von (Stelle, Name)' : 'Geprüft von' ?><input name="performed_by" maxlength="160" value="<?= $h($val('performed_by', $external ? ($template['external_body'] ?? '') : gw_user_name($user))) ?>"></label>
  <fieldset class="points"><legend>Prüfpunkte</legend>
<?php if (count(array_filter($points, fn($p) => !isset($p['head']))) > 1): ?>    <p><button type="button" class="ghost" data-all-ok><?= icon('check') ?>Alle offenen Punkte in Ordnung</button></p>
<?php endif ?>
<?php foreach ($points as $i => $p): $state = $_POST['state'][$i] ?? $p['state'] ?? '' ?>
<?php if (isset($p['head'])): ?>    <?= $p['head'] === 1 ? '<h3>' . $h($p['text']) . '</h3>' : '<h4>' . $h($p['text']) . '</h4>' ?>

<?php continue; endif ?>
    <div class="point">
      <p id="punkt-<?= $i ?>"><?= $h($p['text']) ?><?php if (isset($p['hint'])): ?><small><?= $h($p['hint']) ?></small><?php endif ?></p>
      <div class="choice" role="radiogroup" aria-labelledby="punkt-<?= $i ?>">
<?php foreach ($states as $k => $label): ?>        <label><input type="radio" name="state[<?= $i ?>]" value="<?= $k ?>"<?= $state === $k ? ' checked' : '' ?> required> <?= $label ?></label>
<?php endforeach ?>
      </div>
      <input name="note[<?= $i ?>]" maxlength="300" placeholder="Bemerkung" aria-label="Bemerkung zu <?= $h($p['text']) ?>" value="<?= $h((string) ($_POST['note'][$i] ?? $p['note'] ?? '')) ?>">
    </div>
<?php endforeach ?>
<?php if (!$points): ?>    <p class="muted">Die Vorlage hat keine Prüfpunkte.</p><?php endif ?>
  </fieldset>
  <label>Ergebnis<select name="result" required><option value="">wählen</option>
<?php foreach (GW_RESULTS as $k => $label): ?>    <option value="<?= $k ?>"<?= $val('result', '') === $k ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach ?>
  </select></label>
  <label>Bemerkungen<textarea name="notes" rows="3"><?= $h($val('notes', '')) ?></textarea></label>
  <label>Prüfer (bestätigt zuerst)<select name="inspector" required>
<?php foreach ($people as $p): ?>    <option value="<?= $p['id'] ?>"<?= (int) ($_POST['inspector'] ?? $insp['inspector_id'] ?? $user['id']) === $p['id'] ? ' selected' : '' ?>><?= $h(gw_user_name($p)) ?></option>
<?php endforeach ?>
  </select></label>
  <label>Freigeber (gibt zum Schluss frei)<select name="approver" required><option value="">wählen</option>
<?php foreach ($people as $p): ?>    <option value="<?= $p['id'] ?>"<?= (int) ($_POST['approver'] ?? $insp['approver_id'] ?? $approverDefault) === $p['id'] ? ' selected' : '' ?>><?= $h(gw_user_name($p)) ?></option>
<?php endforeach ?>
  </select></label>
  <p class="actions"><button type="submit" class="cta"><?= $mode === 'edit' ? 'Speichern' : 'Als Entwurf anlegen' ?></button><a href="<?= $h($insp ? "pruefung.php?id=$id" : $subjectLink) ?>">Abbrechen</a></p>
</form>
<script src="<?= $base ?>logic/geraetepruefung.js?v=<?= @filemtime(__DIR__ . '/../../../geraetepruefung.js') ?: 1 ?>"></script>
<?php else: ?>
<?php $inspector = $people[$insp['inspector_id']] ?? null; $approver = $people[$insp['approver_id']] ?? null ?>
<?php if ($newer): ?><p class="error">Diese Version ist überholt: <a href="pruefung.php?id=<?= $newer['id'] ?>">Version <?= $newer['version'] ?></a> korrigiert sie.</p><?php endif ?>
<?php if ($insp['correction_note']): ?><p class="extern">Korrektur von Version <?= $insp['version'] - 1 ?>: <?= nl2br($h($insp['correction_note'])) ?></p><?php endif ?>
<ol class="steps">
  <li class="<?= $insp['status'] !== 'entwurf' ? 'past' : 'now' ?>">Prüfer: <?= $h(gw_user_name($inspector)) ?><br><small><?= $insp['inspector_confirmed_at'] ? 'bestätigt ' . gw_date($insp['inspector_confirmed_at'], true) : 'noch nicht bestätigt' ?></small></li>
  <li class="<?= $insp['status'] === 'freigegeben' ? 'past' : ($insp['status'] === 'geprueft' ? 'now' : '') ?>">Freigeber: <?= $h(gw_user_name($approver)) ?><br><small><?= $insp['approved_at'] ? 'freigegeben ' . gw_date($insp['approved_at'], true) : 'noch nicht freigegeben' ?></small></li>
</ol>
<dl class="data">
  <dt>Prüfdatum</dt><dd><?= gw_date($insp['performed_on']) ?></dd>
  <dt>Geprüft von</dt><dd><?= $h($insp['performed_by'] ?: '–') ?></dd>
  <dt>Ergebnis</dt><dd><?= GW_RESULTS[$insp['result']] ?></dd>
  <dt>Stand</dt><dd><?= GW_STEPS[$insp['status']] ?></dd>
<?php if ($insp['notes'] !== ''): ?>  <dt>Bemerkungen</dt><dd class="note"><?= nl2br($h($insp['notes'])) ?></dd>
<?php endif ?>
</dl>
<table class="users">
  <thead><tr><th>Prüfpunkt</th><th>Befund</th><th>Bemerkung</th></tr></thead>
  <tbody>
<?php foreach ($insp['points'] as $p): ?>
<?php if (isset($p['head'])): ?>    <tr class="head"><td colspan="3"><?= $h($p['text']) ?></td></tr>
<?php else: ?>    <tr><td><?= $h($p['text']) ?><?php if (isset($p['hint'])): ?><br><small><?= $h($p['hint']) ?></small><?php endif ?></td><td><?= $p['state'] === 'nok' ? '<span class="status defekt">' . $states['nok'] . '</span>' : $states[$p['state']] ?></td><td><?= $h($p['note']) ?></td></tr>
<?php endif ?>
<?php endforeach ?>
  </tbody>
</table>
<p class="actions">
  <a class="ghost" href="protokoll.php?id=<?= $id ?>" target="_blank"><?= icon('print') ?>Protokoll (PDF)</a>
<?php if ($write && $insp['status'] === 'entwurf'): ?>  <a href="?id=<?= $id ?>&amp;bearbeiten">Bearbeiten</a>
<?php elseif ($write && $insp['status'] === 'freigegeben' && !$newer): ?>  <a href="?id=<?= $id ?>&amp;korrektur">Korrektur anlegen</a>
<?php endif ?>
</p>
<?php if ($write && $insp['status'] === 'entwurf' && $insp['inspector_id'] === $user['id']): ?>
<form method="post" class="confirm"><?= $token ?>
  <p>Mit der Bestätigung erklärst du als Prüfer, dass die Prüfung so durchgeführt wurde. Danach steht die nächste Fälligkeit fest<?= $place ? (($n = count(array_filter($insp['points'], fn($p) => ($p['state'] ?? '') === 'nok' && !empty($p['item_id'])))) ? ", und $n Gerät" . ($n > 1 ? 'e bekommen' : ' bekommt') . ' einen Mangel eingetragen' : '')
    : ($insp['result'] !== 'bestanden' ? ', und das Gerät bekommt einen Mangel eingetragen' : '') ?>.</p>
  <button type="submit" name="action" value="confirm" class="cta">Als Prüfer bestätigen</button>
</form>
<?php elseif ($write && $insp['status'] === 'geprueft' && $insp['approver_id'] === $user['id']): ?>
<form method="post" class="confirm"><?= $token ?>
  <p>Mit der Freigabe wird das Protokoll gesperrt. Änderungen gehen danach nur noch als Korrektur.</p>
  <p class="actions"><button type="submit" name="action" value="approve" class="cta">Freigeben</button></p>
  <details class="tiny"><summary>Zurück an den Prüfer</summary><input name="why" maxlength="500" placeholder="Was ist zu ändern?" aria-label="Was ist zu ändern?"> <button type="submit" name="action" value="return" class="link">Zurückgeben</button></details>
</form>
<?php elseif ($insp['status'] !== 'freigegeben'): ?>
<p class="muted">Wartet auf <?= $h(gw_user_name($insp['status'] === 'entwurf' ? $inspector : $approver)) ?>.</p>
<?php endif ?>
<?php if ($write && $insp['status'] === 'entwurf'): ?>
<form method="post" class="delete" data-confirm="Entwurf löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Entwurf löschen</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
