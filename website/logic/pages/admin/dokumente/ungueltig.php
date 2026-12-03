<?php
// Ein unterschriebenes Dokument für ungültig erklären (z. B. falsche Person, falsches Gerät). Es bleibt mit Grund in der Ablage.
require __DIR__ . '/../../../dokumente.php';
$user = auth_require('../../login.php', 'dokumente');
if (!doc_manage(true)) { http_response_code(403); exit('Dafür fehlt das Recht zum Schreiben (nur Lesen).'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !auth_token_ok()) { http_response_code(400); exit('Die Seite war zu lange offen. Bitte neu laden.'); }
$doc = doc_get((int) ($_GET['id'] ?? 0));
if (!$doc || $doc['source'] !== 'signed' || $doc['voided_at'] || !doc_visible($doc)) { http_response_code(404); exit('Dieses Dokument gibt es nicht oder es ist schon ungültig.'); }
$reason = mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 255);
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($reason === '') $error = 'Bitte einen Grund angeben.';
    else {
        db()->prepare('UPDATE documents SET voided_at = NOW(), void_reason = ? WHERE id = ?')->execute([$reason, $doc['id']]);
        $_SESSION['flash'] = "{$doc['number']} ist für ungültig erklärt.";
        header('Location: index.php?doc=' . $doc['id'], true, 303);
        exit;
    }
    http_response_code(422);
}
$title = 'Für ungültig erklären';
require __DIR__ . '/../../../admin.php';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form" method="post"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <p><strong><?= $h($doc['number']) ?></strong> · <?= $h($doc['title']) ?> · <?= $h($doc['signer_name']) ?>, <?= mb_date($doc['signed_at']) ?></p>
  <p class="muted">Das Dokument bleibt in der Ablage, durchgestrichen und mit Grund. Ein Pflichtdokument gilt danach wieder als offen.</p>
  <label>Grund<input name="reason" required maxlength="255" value="<?= $h($reason) ?>" placeholder="z. B. falsche Person ausgewählt"></label>
  <p class="actions"><button type="submit" class="cta">Für ungültig erklären</button><a href="index.php?doc=<?= $doc['id'] ?>">Abbrechen</a></p>
</form>
<?php require __DIR__ . '/../../../footer.php'; ?>
