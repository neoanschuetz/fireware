<?php
// Ein Konto der Kasse anlegen (?neu) oder ändern (?id=…), als Fenster: Name, Bank oder bar, IBAN/BIC, Beginn mit Anfangsbestand, archiviert.
// Löschen nur ohne Buchungen; sonst archivieren (bleibt im Jahresabschluss früherer Jahre).
require __DIR__ . '/../../../kasse.php';
$user = ks_page('../../login.php');
ks_need_write();
$db = db();
$acc = isset($_GET['id']) ? (ks_accounts(true)[(int) $_GET['id']] ?? null) : null;
if (isset($_GET['id']) && !$acc) { http_response_code(404); exit('Dieses Konto gibt es nicht.'); }
$used = $acc ? (int) $db->query('SELECT COUNT(*) FROM ks_bookings WHERE account_id = ' . (int) $acc['id'])->fetchColumn() : 0;
$first = $acc ? $db->query('SELECT MIN(date) FROM ks_bookings WHERE account_id = ' . (int) $acc['id'])->fetchColumn() : null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'delete' && $acc) {
        if ($used) $error = 'Das Konto hat Buchungen; bitte archivieren statt löschen.';
        elseif ($y = ks_closed_since($acc['start_date'])) $error = "Das Konto steckt im abgeschlossenen Jahr $y; bitte archivieren statt löschen.";
        else {
            $db->prepare('DELETE FROM ks_accounts WHERE id = ?')->execute([$acc['id']]);
            ks_redirect('einrichtung.php?bereich=konten', "Konto {$acc['name']} gelöscht.");
        }
    } else {
        $f = [
            'name' => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80),
            'kind' => isset(KS_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'bank',
            'iban' => ks_iban_norm((string) ($_POST['iban'] ?? '')),
            'bic' => strtoupper(preg_replace('/\s/', '', (string) ($_POST['bic'] ?? ''))),
            'start_date' => (string) ($_POST['start_date'] ?? ''),
            'start_balance' => ks_parse_amount((string) ($_POST['start_balance'] ?? '0')),
            'archived' => isset($_POST['archived']) ? 1 : 0,
        ];
        if ($f['kind'] === 'bar') { $f['iban'] = ''; $f['bic'] = ''; }
        if ($f['name'] === '') $error = 'Bitte einen Namen eingeben, z. B. „Girokonto Raiffeisenbank“ oder „Barkasse“.';
        elseif ($f['iban'] !== '' && !ks_iban_ok($f['iban'])) $error = 'Die IBAN stimmt nicht.';
        elseif ($f['bic'] !== '' && !ks_bic_ok($f['bic'])) $error = 'Die BIC stimmt nicht.';
        elseif (!ks_csv_date($f['start_date'])) $error = 'Bitte den Tag eingeben, ab dem das Konto geführt wird.';
        elseif ($first && $f['start_date'] > $first) $error = 'Es gibt schon Buchungen ab ' . mb_date($first) . '; der Beginn muss davor liegen.';
        elseif ($f['start_balance'] === null) $error = 'Bitte den Anfangsbestand als Betrag eingeben (z. B. 1.234,56; ein Minus für einen Dispo).';
        elseif (!$acc && ($y = ks_closed_since($f['start_date']))) $error = "Ein neues Konto muss nach dem abgeschlossenen Jahr $y beginnen.";
        elseif ($acc && ks_closed((int) substr(min($acc['start_date'], $f['start_date']), 0, 4)) && ($f['start_date'] !== $acc['start_date'] || $f['start_balance'] !== (int) $acc['start_balance'])) $error = 'Beginn und Anfangsbestand liegen in einem abgeschlossenen Jahr.';
        else {
            try {
                if ($acc) $db->prepare('UPDATE ks_accounts SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?')->execute([...array_values($f), $acc['id']]);
                else $db->prepare('INSERT INTO ks_accounts (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
                ks_redirect('einrichtung.php?bereich=konten&konto=' . ($acc['id'] ?? $db->lastInsertId()), 'Konto gespeichert.');
            } catch (PDOException $e) {
                if ($e->errorInfo[1] !== 1062) throw $e;
                $error = 'Ein Konto mit diesem Namen gibt es schon.';
            }
        }
    }
    http_response_code(422);
}

$title = $acc ? 'Konto ' . $acc['name'] : 'Neues Konto';
require __DIR__ . '/../../../admin.php';
$v = fn(string $k, $default = '') => $_POST[$k] ?? $acc[$k] ?? $default;
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$kind = $v('kind', 'bank');
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form wide" method="post"><?= $token ?><input type="hidden" name="action" value="save">
  <div class="pair"><label>Name<input name="name" required maxlength="80" value="<?= $h($v('name')) ?>" placeholder="z. B. Girokonto, Barkasse"<?= $acc ? '' : ' autofocus' ?>></label>
    <label>Art<select name="kind"><?php foreach (KS_KINDS as $k => $label): ?><option value="<?= $k ?>"<?= $kind === $k ? ' selected' : '' ?>><?= $h($label) ?></option><?php endforeach ?></select></label></div>
  <div class="pair"><label>IBAN<input name="iban" maxlength="42" value="<?= $h($v('iban') !== '' ? ks_iban_format($v('iban')) : '') ?>" placeholder="nur beim Bankkonto"></label>
    <label>BIC<input name="bic" maxlength="11" value="<?= $h($v('bic')) ?>" placeholder="für die Lastschrift-Datei, sonst leer"></label></div>
  <div class="pair"><label>Geführt ab<input name="start_date" type="date" required value="<?= $h($v('start_date', date('Y') . '-01-01')) ?>"></label>
    <label>Anfangsbestand in €<input name="start_balance" inputmode="decimal" value="<?= $h(isset($_POST['start_balance']) ? $_POST['start_balance'] : number_format((int) ($acc['start_balance'] ?? 0) / 100, 2, ',', '')) ?>"><small>Bestand zu Beginn dieses Tages.</small></label></div>
<?php if ($acc): ?>  <label class="check"><input type="checkbox" name="archived" value="1"<?= $v('archived') ? ' checked' : '' ?>> Archiviert (aufgelöst; keine neuen Buchungen, bleibt im Jahresabschluss)</label>
<?php endif ?>
  <p class="actions"><button type="submit" class="cta">Speichern</button><a href="einrichtung.php?bereich=konten">Abbrechen</a></p>
</form>
<?php if ($acc && !$used): ?>
<form class="delete" method="post" data-confirm="Konto löschen?"><?= $token ?><button type="submit" name="action" value="delete" class="ghost">Konto löschen</button></form>
<?php elseif ($acc): ?><p class="muted"><?= $used ?> Buchungen; löschen geht nicht, archivieren schon.</p><?php endif ?>
<?php require __DIR__ . '/../../../footer.php'; ?>
