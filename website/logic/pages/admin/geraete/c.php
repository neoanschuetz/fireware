<?php
// Ziel jedes QR-Codes: führt zum Gerät oder Standort. Ein freier oder noch unbekannter Code öffnet die Maske für ein neues Gerät.
require __DIR__ . '/../../../geraete.php';
$user = gw_page();
$code = gw_normalize_code((string) ($_GET['c'] ?? ''));
$q = db()->prepare('SELECT target, target_id FROM gw_codes WHERE code = ?');
$q->execute([$code]);
$hit = $q->fetch();
// Aus „Mangel melden“ (scan.php?mangel): Gerät → gleich das Formular, Standort-Etikett → allgemeiner Mangel an diesem Ort
if (isset($_GET['mangel']) && $hit && $hit['target'] === 'item') gw_redirect('maengel.php?geraet=' . $hit['target_id']);
if (isset($_GET['mangel']) && $hit && $hit['target'] === 'location') gw_redirect('maengel.php?allgemein&ort=' . $hit['target_id']);
// Aus „Prüfung durchführen“ (scan.php?pruefen): weiter zur Wahl der Prüfung
if (isset($_GET['pruefen']) && $hit && $hit['target'] && gw_full(true)) gw_redirect('durchfuehren.php?c=' . $code);
if ($hit && $hit['target'] === 'item') gw_redirect('geraet.php?id=' . $hit['target_id']);
if ($hit && $hit['target'] === 'location') gw_redirect(gw_explore((int) $hit['target_id']));
$free = $hit || gw_code_valid($code);
if ($free && gw_full(true)) gw_redirect('geraet.php?neu&code=' . $code);
http_response_code($free ? 200 : 404);
$title = $free ? 'Freier Code' : 'Unbekannter Code';
require __DIR__ . '/../../../admin.php';
?>
<p><?= $free ? 'Der Code <strong>' . $h($code) . '</strong> gehört noch zu keinem Gerät. Ein neues Gerät kann der Gerätewart damit anlegen.'
    : 'Den Code <strong>' . $h($code ?: '(leer)') . '</strong> gibt es in der Inventur nicht.' ?></p>
<p><a class="cta" href="scan.php">Weiter scannen</a></p>
<?php require __DIR__ . '/../../../footer.php'; ?>
