<?php
// Neues Sortierspiel (?neu, als Fenster über index.php): Standorte wählen (jeweils samt allem darunter), dann mit Namen als Spiel mit Code
// anlegen (Schreiben „Sortierspiel“) oder gleich selbst spielen (Lesen genügt; die Auswahl liegt in der Sitzung, pages/spiel/?eigenes).
require __DIR__ . '/../../../sortierspiel.php';
$user = auth_require('../../login.php');
if (!auth_can('spiel')) auth_deny();
$write = auth_can_write('spiel');
$db = db();
$error = null;
$tree = sp_place_tree();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $places = array_values(array_intersect(array_map('intval', (array) ($_POST['places'] ?? [])), array_column($tree, 0)));
    $name = trim((string) ($_POST['name'] ?? ''));
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif (!in_array($action, ['create', 'play'], true)) $error = 'Unbekannte Aktion.';
    elseif ($action === 'create' && !$write) $error = 'Dafür fehlt das Recht zum Schreiben.';
    elseif (!$places) $error = 'Bitte mindestens einen Standort wählen.';
    elseif (count(sp_content($places)['items']) < 2) $error = 'In diesen Standorten gibt es zu wenig zu raten: bitte Standorte mit Fächern und mehreren Geräten wählen.';
    elseif ($action === 'play') {
        $_SESSION['sp_custom'] = ['places' => $places];
        gw_redirect('../../spiel/?eigenes');
    } elseif ($name === '') $error = 'Bitte dem Spiel einen Namen geben, z. B. „TSF-W Beladung“.';
    else {
        $code = sp_new_code();
        $db->prepare('INSERT INTO sp_games (code, name, places, created_by) VALUES (?, ?, ?, ?)')
            ->execute([$code, mb_substr($name, 0, 80), implode(',', $places), $user['id']]);
        gw_redirect('index.php?gruppe=aktiv&id=' . $db->lastInsertId(), "Spiel angelegt. Der Code ist $code.");
    }
    http_response_code(422);
}

$title = $write ? 'Neues Sortierspiel' : 'Selbst spielen';
require __DIR__ . '/../../../admin.php';
$picked = array_map('intval', (array) ($_POST['places'] ?? []));
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<form class="form" method="post"><input type="hidden" name="token" value="<?= $h(auth_token()) ?>">
  <fieldset class="pick" data-pick><legend>Standorte <small>(jeweils samt allem darunter)</small> <span data-pick-count></span></legend>
    <input type="search" placeholder="Standort filtern" aria-label="Standorte filtern" data-pick-filter>
    <div class="pick-list">
<?php foreach ($tree as [$lid, $lname, $depth, $n]): ?>      <label style="--d:<?= $depth ?>"><input type="checkbox" name="places[]" value="<?= $lid ?>"<?= in_array($lid, $picked, true) ? ' checked' : '' ?>><span><?= $h($lname) ?></span><small><?= $n ?> Gerät<?= $n === 1 ? '' : 'e' ?></small></label>
<?php endforeach ?>
    </div>
  </fieldset>
<?php if ($write): ?>  <label>Name <small>(für ein Spiel mit Code)</small><input name="name" maxlength="80" value="<?= $h((string) ($_POST['name'] ?? '')) ?>" placeholder="z. B. TSF-W Beladung"></label>
<?php endif ?>
  <p class="actions"><?php if ($write): ?><button type="submit" name="action" value="create" class="cta"><?= icon('plus') ?>Spiel mit Code anlegen</button>
    <?php endif ?><button type="submit" name="action" value="play" class="<?= $write ? 'ghost' : 'cta' ?>"><?= icon('check') ?>Gleich selbst spielen</button><a href="index.php">Abbrechen</a></p>
</form>
<?php require __DIR__ . '/../../../footer.php'; ?>
