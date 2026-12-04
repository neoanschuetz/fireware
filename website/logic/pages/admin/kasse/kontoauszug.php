<?php
// Kontoauszug einlesen: CSV-Export des Online-Bankings hochladen, Konto wählen; die Umsätze erscheinen mit Vorschlägen
// (Mitglied über IBAN/Name, Kategorie über offene Beiträge und frühere Buchungen derselben Gegenseite). Schon eingelesene
// Zeilen erkennt der Fingerabdruck (import_ref), von Hand erfasste mit gleichem Tag und Betrag sind „ähnlich“ und nicht vorgewählt.
// Übernehmen legt je gewählter Zeile eine Buchung an. Zwischenstand in der Sitzung.
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
ks_need_write();
$db = db();
$accounts = array_filter(ks_accounts(), fn($a) => $a['kind'] === 'bank');
$cats = ks_categories();
$people = $db->query("SELECT p.id, CONCAT(p.last_name, ', ', p.first_name) FROM mb_people p WHERE p.club_kind <> '' ORDER BY p.last_name, p.first_name")->fetchAll(PDO::FETCH_KEY_PAIR);
$pending = $_SESSION['ks_import'] ?? null;
if ($pending && !isset($accounts[$pending['account']])) $pending = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'read') {
        $bankAcc = $accounts[(int) ($_POST['account'] ?? 0)] ?? null;
        $file = $_FILES['file'] ?? ['error' => UPLOAD_ERR_NO_FILE];
        if (!$bankAcc) $error = 'Bitte das Bankkonto wählen.';
        elseif ($file['error'] !== UPLOAD_ERR_OK) $error = $file['error'] === UPLOAD_ERR_NO_FILE ? 'Bitte die CSV-Datei auswählen.' : 'Die Datei ist zu groß oder kam nicht vollständig an.';
        elseif (!preg_match('/\.(csv|txt)$/i', (string) $file['name'])) $error = 'Bitte die Umsätze als CSV exportieren (keine PDF, kein Excel).';
        else {
            $rows = ks_csv_parse($file['tmp_name']);
            if (is_string($rows)) $error = $rows;
            else {
                $_SESSION['ks_import'] = ['account' => (int) $bankAcc['id'], 'file' => mb_substr(basename((string) $file['name']), 0, 120), 'rows' => ks_csv_prepare($bankAcc, $rows)];
                ks_redirect('kontoauszug.php');
            }
        }
    } elseif ($action === 'discard') {
        unset($_SESSION['ks_import']);
        ks_redirect('kontoauszug.php', 'Verworfen.');
    } elseif ($action === 'apply' && $pending) {
        $bankAcc = $accounts[$pending['account']];
        $rows = ks_csv_prepare($bankAcc, $pending['rows']); // frisch prüfen: inzwischen könnte jemand anderes dieselbe Datei eingelesen haben
        $pick = array_map('intval', (array) ($_POST['pick'] ?? []));
        $made = 0;
        $missingCat = 0;
        $db->beginTransaction();
        foreach ($rows as $i => $r) {
            if (!in_array($i, $pick, true) || in_array($r['state'], ['vorhanden', 'gesperrt'], true)) continue;
            $cat = (int) ($_POST['cat'][$i] ?? 0);
            if (!isset($cats[$cat])) { $missingCat++; continue; }
            $pid = (int) ($_POST['person'][$i] ?? 0);
            ks_book(['account_id' => $bankAcc['id'], 'date' => $r['date'], 'amount' => $r['amount'], 'category_id' => $cat, 'text' => $r['text'],
                'counterparty' => $r['counterparty'], 'person_id' => isset($people[$pid]) ? $pid : null, 'import_ref' => $r['ref']]);
            $made++;
        }
        if ($missingCat) {
            $db->rollBack();
            $error = "Bei $missingCat gewählten Zeilen fehlt die Kategorie. Nichts übernommen.";
        } else {
            $db->commit();
            unset($_SESSION['ks_import']);
            ks_redirect('index.php?konto=' . $bankAcc['id'] . '&jahr=' . substr(max(array_column($rows, 'date')), 0, 4), "$made Buchungen aus „{$pending['file']}“ übernommen. Belege dazu im Kassenbuch ablegen.");
        }
    }
    http_response_code(422);
}

$title = 'Kontoauszug einlesen';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$states = ['neu' => 'neu', 'aehnlich' => 'schon von Hand gebucht?', 'vorhanden' => 'schon eingelesen', 'gesperrt' => 'geht nicht'];
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash = ks_flash()): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<?php if (!$accounts): ?>
<p>Es gibt noch kein Bankkonto. <a href="einrichtung.php">Unter „Konten und Einstellungen“ anlegen.</a></p>
<?php elseif (!$pending): ?>
<form class="form wide" method="post" enctype="multipart/form-data"><?= $token ?><input type="hidden" name="action" value="read">
  <label>Bankkonto<select name="account"><?php foreach ($accounts as $a): ?><option value="<?= $a['id'] ?>"><?= $h($a['name']) ?><?= $a['iban'] !== '' ? ' · ' . $h(ks_iban_format($a['iban'])) : '' ?></option><?php endforeach ?></select></label>
  <label>Umsätze als CSV<input type="file" name="file" required accept=".csv,.txt,text/csv">
    <small>Im Online-Banking die Umsätze des Zeitraums als CSV exportieren (Sparkasse: „CSV-CAMT“, Volksbank: „CSV“). Doppelt eingelesene Umsätze werden erkannt, ein Zeitraum darf sich also überschneiden.
      Kategorien schlagen <a href="regeln.php">eigene Regeln</a> vor (z. B. „Telekom“ → Kontoführung), sonst frühere Buchungen derselben Gegenseite.</small></label>
  <p class="actions"><button type="submit" class="cta"><?= icon('upload') ?>Einlesen</button><a href="index.php">Abbrechen</a></p>
</form>
<?php else:
    $bankAcc = $accounts[$pending['account']];
    $rows = $pending['rows'];
    $count = array_count_values(array_column($rows, 'state')); ?>
<p><strong><?= $h($pending['file']) ?></strong> für <strong><?= $h($bankAcc['name']) ?></strong>: <?= count($rows) ?> Umsätze
  (<?= implode(', ', array_map(fn($k, $n) => "$n " . $states[$k], array_keys($count), $count)) ?>). Vorgewählt sind die neuen; Kategorie und Mitglied sind Vorschläge.</p>
<form method="post" class="ks-import"><?= $token ?>
<div class="wide-table"><table class="log-table">
  <thead><tr><th><input type="checkbox" checked aria-label="Alle" onclick="for (const c of this.closest('table').querySelectorAll('tbody input[type=checkbox]:not(:disabled)')) c.checked = this.checked"></th>
    <th>Datum</th><th>Gegenseite / Verwendungszweck</th><th class="num">Betrag</th><th>Kategorie</th><th>Mitglied</th></tr></thead>
  <tbody>
<?php foreach ($rows as $i => $r): $off = in_array($r['state'], ['vorhanden', 'gesperrt'], true) ?>
    <tr class="ks-<?= $r['state'] ?>">
      <td><input type="checkbox" name="pick[]" value="<?= $i ?>"<?= $r['state'] === 'neu' && !isset($_POST['pick']) || in_array($i, array_map('intval', (array) ($_POST['pick'] ?? [])), true) && !$off ? ' checked' : '' ?><?= $off ? ' disabled' : '' ?>></td>
      <td><?= mb_date($r['date']) ?><?php if ($r['state'] !== 'neu'): ?><br><small class="muted" title="<?= $h($r['problem'] ?? '') ?>"><?= $h($states[$r['state']]) ?></small><?php endif ?></td>
      <td><strong><?= $h($r['counterparty'] !== '' ? $r['counterparty'] : '–') ?></strong><br><small><?= $h($r['text']) ?></small></td>
      <td class="num <?= $r['amount'] < 0 ? 'ks-out' : 'ks-in' ?>"><?= ks_eur($r['amount'], true) ?></td>
      <td><select name="cat[<?= $i ?>]"<?= $off ? ' disabled' : '' ?>><option value="">–</option>
<?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>"<?= (int) ($_POST['cat'][$i] ?? $r['category_id']) === (int) $c['id'] ? ' selected' : '' ?>><?= $h($c['name']) ?></option><?php endforeach ?></select>
        <?php if (!empty($r['rule'])): ?><br><small class="muted">Regel „<?= $h($r['rule']) ?>“</small><?php endif ?></td>
      <td><select name="person[<?= $i ?>]"<?= $off ? ' disabled' : '' ?>><option value="">–</option>
<?php foreach ($people as $pid => $pname): ?><option value="<?= $pid ?>"<?= (int) ($_POST['person'][$i] ?? $r['person_id']) === (int) $pid ? ' selected' : '' ?>><?= $h($pname) ?></option><?php endforeach ?></select></td>
    </tr>
<?php endforeach ?>
  </tbody>
</table></div>
  <p class="muted">Umbuchungen zwischen eigenen Konten (z. B. Bareinzahlung) hier abwählen und im Kassenbuch als Umbuchung erfassen, sonst zählen sie doppelt. Die Sammelbuchung einer SEPA-Lastschrift ist schon gebucht und erscheint als „schon von Hand gebucht?“.</p>
  <p class="actions"><button type="submit" name="action" value="apply" class="cta">Gewählte übernehmen</button>
    <button type="submit" name="action" value="discard" class="ghost" formnovalidate>Verwerfen</button></p>
</form>
<?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
