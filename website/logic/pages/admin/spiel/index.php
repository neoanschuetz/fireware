<?php
// Sortierspiel einrichten (logic/sortierspiel.php): jeder Angemeldete legt Spiele mit Code an (Name, Standorte) oder spielt
// gleich mit eigenen Einstellungen (in der Sitzung, pages/spiel/?eigenes). Mit dem Code spielt jeder ohne Anmeldung.
// Löschen darf, wer das Spiel angelegt hat, und wer die Inventur pflegt. ?id=… zeigt Code, Link und QR-Code eines Spiels.
require __DIR__ . '/../../../sortierspiel.php';
$user = auth_require('../../login.php');
$db = db();
$error = null;
$tree = sp_place_tree();
$canDelete = fn(array $g) => (int) $g['created_by'] === $user['id'] || auth_can_write('geraete');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $places = array_values(array_intersect(array_map('intval', (array) ($_POST['places'] ?? [])), array_column($tree, 0)));
    $name = trim((string) ($_POST['name'] ?? ''));
    if (!auth_token_ok()) $error = 'Die Seite war zu lange offen. Bitte noch einmal versuchen.';
    elseif ($action === 'delete') {
        $q = $db->prepare('SELECT * FROM sp_games WHERE id = ?');
        $q->execute([(int) ($_POST['id'] ?? 0)]);
        $g = $q->fetch();
        if (!$g || !$canDelete($g)) $error = 'Dieses Spiel darfst du nicht löschen.';
        else {
            $db->prepare('DELETE FROM sp_games WHERE id = ?')->execute([$g['id']]);
            gw_redirect('index.php', "Spiel „{$g['name']}“ gelöscht. Sein Code {$g['code']} gilt nicht mehr.");
        }
    } elseif (in_array($action, ['score_delete', 'scores_clear'], true)) {
        // Rangliste pflegen (unpassende Namen entfernen, neu anfangen): wie Löschen des Spiels
        $q = $db->prepare('SELECT * FROM sp_games WHERE id = ?');
        $q->execute([(int) ($_POST['id'] ?? 0)]);
        $g = $q->fetch();
        if (!$g || !$canDelete($g)) $error = 'Die Rangliste dieses Spiels darfst du nicht ändern.';
        else {
            if ($action === 'scores_clear') $db->prepare('DELETE FROM sp_scores WHERE game_id = ?')->execute([$g['id']]);
            else $db->prepare('DELETE FROM sp_scores WHERE id = ? AND game_id = ?')->execute([(int) ($_POST['score'] ?? 0), $g['id']]);
            gw_redirect("index.php?id={$g['id']}#rangliste", $action === 'scores_clear' ? 'Rangliste geleert.' : 'Eintrag entfernt.');
        }
    } elseif (!in_array($action, ['create', 'play'], true)) $error = 'Unbekannte Aktion.';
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
        gw_redirect('index.php?id=' . $db->lastInsertId(), "Spiel angelegt. Der Code ist $code.");
    }
    http_response_code(422);
}

$games = $db->query('SELECT g.*, u.name AS creator, u.email AS creator_email FROM sp_games g LEFT JOIN users u ON u.id = g.created_by ORDER BY g.created_at DESC, g.id DESC')->fetchAll();
$sel = null;
foreach ($games as $g) if ((int) $g['id'] === (int) ($_GET['id'] ?? 0)) $sel = $g;
$placeNames = fn(string $list) => implode(', ', array_map('gw_location_path', sp_places($list)));
$flash = gw_flash();
$title = 'Sortierspiel';
require __DIR__ . '/../../../admin.php';
$token = '<input type="hidden" name="token" value="' . $h(auth_token()) . '">';
$picked = array_map('intval', (array) ($_POST['places'] ?? []));
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($flash): ?><p class="done" role="status"><?= $h($flash) ?></p><?php endif ?>
<p class="lead">Ein Gerät wird genannt, man tippt sich vom Fahrzeug bis zu seinem Fach. Mit dem Spielcode spielt jeder mit, auch ohne Anmeldung.</p>
<p class="muted">Im Spiel erscheinen die Fotos der Standorte mit ihren Bereichen, wie im Explorer der Inventur.</p>
<p class="muted">Außerdem, nur hier in FIREWARE: <a href="mtw.php">Fahrzeugkunde MTW in 3D</a> (Geräte im Modell finden), auch <a href="mtw-foto.php">mit Originalfoto</a>.</p>
<?php if ($sel): $url = sp_url($sel['code']) ?>
<section class="sp-share">
  <div><h2><?= $h($sel['name']) ?></h2>
    <p class="sp-code" aria-label="Spielcode"><?= $h($sel['code']) ?></p>
    <p><?= $h($placeNames($sel['places'])) ?> · <?= count(sp_content(sp_places($sel['places']))['items']) ?> Geräte</p>
    <p><a href="<?= $h($url) ?>"><?= $h($url) ?></a></p>
    <p class="actions"><a class="cta" href="../../spiel/?code=<?= $h($sel['code']) ?>"><?= icon('check') ?>Spielen</a><a href="index.php">Schließen</a></p></div>
  <div class="qrbox"><?= qr_svg($url, 'QR-Code zum Spiel ' . $sel['name']) ?></div>
<?php $rank = sp_ranking((int) $sel['id'], 100) ?>
  <div class="sp-rank" id="rangliste"><h3>Rangliste</h3>
<?php if ($rank): ?>    <ol>
<?php foreach ($rank as $r): ?>      <li><b><?= $h($r['name']) ?></b><span><?= $r['points'] ?> Punkte · <?= sp_duration($r['seconds']) ?><?= $r['plays'] > 1 ? " · {$r['plays']} Spiele" : '' ?></span>
<?php if ($canDelete($sel)): ?>        <form method="post" class="inline-form" data-confirm="„<?= $h($r['name']) ?>“ aus der Rangliste entfernen?"><?= $token ?><input type="hidden" name="id" value="<?= $sel['id'] ?>"><input type="hidden" name="score" value="<?= $r['id'] ?>"><button type="submit" name="action" value="score_delete" class="link">entfernen</button></form>
<?php endif ?>      </li>
<?php endforeach ?>    </ol>
<?php if ($canDelete($sel)): ?>    <form method="post" data-confirm="Die ganze Rangliste von „<?= $h($sel['name']) ?>“ leeren?"><?= $token ?><input type="hidden" name="id" value="<?= $sel['id'] ?>"><p><button type="submit" name="action" value="scores_clear" class="link">Rangliste leeren</button></p></form>
<?php endif ?>
<?php else: ?>    <p class="muted">Noch niemand eingetragen.</p>
<?php endif ?>  </div>
</section>
<?php endif ?>
<h2>Spiele mit Code</h2>
<?php if ($games): ?>
<ul class="rows sp-games">
<?php foreach ($games as $g): ?>  <li><a href="index.php?id=<?= $g['id'] ?>"><b><?= $h($g['code']) ?></b> <?= $h($g['name']) ?></a><small><?= $h($placeNames($g['places'])) ?> · <?= $h($g['creator'] ?: $g['creator_email'] ?: 'gelöschter Benutzer') ?></small>
<?php if ($canDelete($g)): ?>    <form method="post" class="inline-form" data-confirm="Spiel „<?= $h($g['name']) ?>“ löschen? Der Code <?= $h($g['code']) ?> gilt dann nicht mehr."><?= $token ?><input type="hidden" name="id" value="<?= $g['id'] ?>"><button type="submit" name="action" value="delete" class="link">löschen</button></form>
<?php endif ?>  </li>
<?php endforeach ?>
</ul>
<?php else: ?><p class="muted">Noch keine. Unten eins anlegen.</p><?php endif ?>

<h2>Neues Spiel</h2>
<form class="form" method="post"><?= $token ?>
  <fieldset class="pick" data-pick><legend>Standorte <small>(jeweils samt allem darunter)</small> <span data-pick-count></span></legend>
    <input type="search" placeholder="Standort filtern" aria-label="Standorte filtern" data-pick-filter>
    <div class="pick-list">
<?php foreach ($tree as [$lid, $lname, $depth, $n]): ?>      <label style="--d:<?= $depth ?>"><input type="checkbox" name="places[]" value="<?= $lid ?>"<?= in_array($lid, $picked, true) ? ' checked' : '' ?>><span><?= $h($lname) ?></span><small><?= $n ?> Gerät<?= $n === 1 ? '' : 'e' ?></small></label>
<?php endforeach ?>
    </div>
  </fieldset>
  <label>Name <small>(nur für ein Spiel mit Code)</small><input name="name" maxlength="80" value="<?= $h((string) ($_POST['name'] ?? '')) ?>" placeholder="z. B. TSF-W Beladung"></label>
  <p class="actions"><button type="submit" name="action" value="create" class="cta"><?= icon('plus') ?>Spiel mit Code anlegen</button>
    <button type="submit" name="action" value="play" class="ghost"><?= icon('check') ?>Gleich selbst spielen</button></p>
</form>
<script src="<?= $base ?>logic/vorlage.js?v=<?= @filemtime(__DIR__ . '/../../../vorlage.js') ?: 1 ?>"></script>
<?php require __DIR__ . '/../../../footer.php'; ?>
