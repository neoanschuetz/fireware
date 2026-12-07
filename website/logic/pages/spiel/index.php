<?php
// Sortierspiel spielen (logic/sortierspiel.php, logic/sortierspiel.js), öffentlich. Die 3D-Fahrzeugkunde MTW liegt nur für
// Angemeldete unter admin/spiel/mtw.php. ?code=… öffnet ein Spiel mit Code, auch ohne Anmeldung;
// ?eigenes spielt die eigenen Einstellungen eines Angemeldeten mit Recht „Sortierspiel“ (gesetzt unter FIREWARE › Sortierspiel). Ohne beides: Code eingeben.
// Ein deaktiviertes Spiel (sp_games.active = 0) lässt sich nicht spielen, auch nicht eintragen.
// Die Inventur abgeschaltet (Admin › Bereiche): kein Spiel.
require_once __DIR__ . '/../../sortierspiel.php';
$title = 'Sortierspiel';
$error = null;
$game = null;
$me = auth_user();
if (!fw_area_on('inventur')) $error = 'Das Sortierspiel ist zurzeit abgeschaltet.';
elseif (isset($_GET['code']) && trim((string) $_GET['code']) !== '') {
    $found = sp_game((string) $_GET['code']);
    if ($found && $found['active']) $game = ['name' => $found['name'], 'places' => sp_places($found['places']), 'key' => $found['code']];
    elseif ($found) { $error = 'Dieses Spiel ist zurzeit deaktiviert.'; http_response_code(404); }
    else { $error = 'Diesen Spielcode gibt es nicht. Bitte noch einmal abtippen.'; http_response_code(404); }
} elseif (isset($_GET['eigenes'])) {
    if (!$me) { header('Location: ../login.php', true, 303); $_SESSION['back'] = $_SERVER['REQUEST_URI']; exit; }
    $own = $_SESSION['sp_custom'] ?? null;
    if (!auth_can('spiel')) $error = 'Für eigene Spiele fehlt das Recht „Sortierspiel“. Mit einem Spielcode geht es trotzdem.';
    elseif ($own) $game = ['name' => 'Eigenes Spiel', 'places' => sp_places(implode(',', $own['places'])), 'key' => 'eigenes-' . implode('-', $own['places'])];
    else $error = 'Noch keine eigenen Einstellungen: unter FIREWARE › Sortierspiel Standorte wählen.';
}
// Fotos der Standorte über foto.php, nur mit demselben Code bzw. eigenen Einstellungen
$content = $game ? sp_content($game['places'], 'foto.php?' . (isset($found) ? 'code=' . rawurlencode($found['code']) : 'eigenes') . '&') : null;
if ($game && count($content['items']) < 2) { $error = 'In diesem Spiel gibt es (inzwischen) zu wenig zu raten.'; $game = null; }
// Eintragen in die Rangliste (nur Spiele mit Code; logic/sortierspiel.js schickt es am Ende per fetch): Punkte höchstens so viele,
// wie das Spiel Geräte hat, Zeit 1 s bis 24 h und mindestens 1 s je Punkt (gegen gebastelte Einträge). Antwort: die neue Rangliste
$ranked = $game && isset($found);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $name = sp_score_name((string) ($_POST['name'] ?? ''));
    if (!$ranked) { http_response_code(404); exit(json_encode(['error' => $error ?? 'Für dieses Spiel gibt es keine Rangliste.'])); }
    if ($name === '') { http_response_code(422); exit(json_encode(['error' => 'Bitte einen Namen eingeben.'])); }
    $points = max(0, min(count($content['items']), (int) ($_POST['points'] ?? 0)));
    sp_add_score((int) $found['id'], $name, $points, max(1, $points, min(86400, (int) ($_POST['seconds'] ?? 0))));
    exit(json_encode(['list' => sp_ranking((int) $found['id']), 'me' => $name], JSON_UNESCAPED_UNICODE));
}
$description = 'Sortierspiel der Feuerwehr Mariakirchen: Wo liegt welches Gerät?';
require __DIR__ . '/../../header.php';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($game): ?>
<div class="sp" data-game="<?= $h(json_encode(['key' => $game['key'], 'ranking' => $ranked ? sp_ranking((int) $found['id']) : null] + $content, JSON_UNESCAPED_UNICODE)) ?>">
  <div class="sp-start">
    <h2><?= $h($game['name']) ?></h2>
    <p>Wir nennen dir nacheinander alle <?= count($content['items']) ?> Geräte, du tippst dich jeweils von oben bis zu dem Fach, in dem es liegt. Dein Stand bleibt in diesem Browser gespeichert: du kannst jederzeit aufhören und später weitermachen.</p>
    <p class="muted"><?= $h(implode(', ', array_column(array_filter($content['nodes'], fn($n) => $n['parent'] === null), 'name'))) ?> · <?= $content['slots'] ?> Fächer</p>
    <p class="sp-saved" data-saved hidden></p>
    <p class="actions"><button type="button" class="cta" data-resume hidden>Weitermachen</button><button type="button" class="cta" data-go>Los geht’s</button></p>
<?php if ($ranked): ?>    <section class="sp-rank" data-ranking hidden><h3>Rangliste</h3><ol></ol></section>
<?php endif ?>
  </div>
  <div class="sp-play" hidden>
    <div class="sp-head">
      <p class="sp-task"><span>Wo liegt</span> <strong data-item></strong><span>?</span></p>
      <p class="sp-stats"><span data-round></span> · <span data-score></span></p>
    </div>
    <p class="sp-say" aria-live="polite" data-say></p>
    <div class="sp-slots" data-slots></div>
    <p class="actions"><button type="button" class="cta" data-next hidden>Weiter</button></p>
  </div>
  <div class="sp-end" hidden>
    <h2>Geschafft!</h2>
    <p class="sp-result" data-result></p>
<?php if ($ranked): ?>    <form class="form sp-join" data-join>
      <label>In die Rangliste eintragen <small>(freiwillig, ohne Konto; derselbe Name sammelt weiter)</small><input name="name" maxlength="40" autocomplete="nickname" placeholder="Dein Name oder Spitzname" required></label>
      <p class="actions"><button type="submit" class="cta">Eintragen</button></p>
      <p class="error" data-join-error hidden></p>
    </form>
    <section class="sp-rank" data-ranking hidden><h3>Rangliste</h3><ol></ol></section>
<?php endif ?>
    <ul class="sp-review" data-review></ul>
    <p class="actions"><button type="button" class="cta" data-go>Noch einmal von vorn</button></p>
  </div>
</div>
<script src="<?= $base ?>logic/sortierspiel.js?v=<?= @filemtime(__DIR__ . '/../../sortierspiel.js') ?: 1 ?>" defer></script>
<?php else: ?>
<form class="form sp-enter" method="get">
  <label>Spielcode<input name="code" required maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="z. B. K7M2QX" value="<?= $h((string) ($_GET['code'] ?? '')) ?>"></label>
  <p class="actions"><button type="submit" class="cta">Spielen</button></p>
</form>
<p class="muted"><?= $me && auth_can('spiel') ? (auth_can_write('spiel') ? 'Spiele anlegen oder mit eigenen Standorten spielen' : 'Mit eigenen Standorten spielen') . ': <a href="../admin/spiel/">FIREWARE › Sortierspiel</a>.' : ($me ? 'Den Code bekommst du von deiner Feuerwehr.' : 'Den Code bekommst du von deiner Feuerwehr. Mitglieder legen Spiele nach <a href="../login.php">Anmeldung</a> selbst an.') ?></p>
<?php endif ?>
<?php require __DIR__ . '/../../footer.php'; ?>
