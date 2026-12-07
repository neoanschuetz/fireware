<?php
// Sortierspiel spielen (logic/sortierspiel.php, logic/sortierspiel.js), öffentlich. Die 3D-Fahrzeugkunde MTW liegt nur für
// Angemeldete unter admin/spiel/mtw.php. ?code=… öffnet ein Spiel mit Code, auch ohne Anmeldung;
// ?eigenes spielt die eigenen Einstellungen eines Angemeldeten (gesetzt unter FIREWARE › Sortierspiel). Ohne beides: Code eingeben.
// Die Inventur abgeschaltet (Admin › Bereiche): kein Spiel.
require_once __DIR__ . '/../../sortierspiel.php';
$title = 'Sortierspiel';
$error = null;
$game = null;
$me = auth_user();
if (!fw_area_on('inventur')) $error = 'Das Sortierspiel ist zurzeit abgeschaltet.';
elseif (isset($_GET['code']) && trim((string) $_GET['code']) !== '') {
    $found = sp_game((string) $_GET['code']);
    if ($found) $game = ['name' => $found['name'], 'places' => sp_places($found['places']), 'rounds' => (int) $found['rounds']];
    else { $error = 'Diesen Spielcode gibt es nicht. Bitte noch einmal abtippen.'; http_response_code(404); }
} elseif (isset($_GET['eigenes'])) {
    if (!$me) { header('Location: ../login.php', true, 303); $_SESSION['back'] = $_SERVER['REQUEST_URI']; exit; }
    $own = $_SESSION['sp_custom'] ?? null;
    if ($own) $game = ['name' => 'Eigenes Spiel', 'places' => sp_places(implode(',', $own['places'])), 'rounds' => (int) $own['rounds']];
    else $error = 'Noch keine eigenen Einstellungen: unter FIREWARE › Sortierspiel Standorte wählen.';
}
$content = $game ? sp_content($game['places']) : null;
if ($game && count($content['items']) < 2) { $error = 'In diesem Spiel gibt es (inzwischen) zu wenig zu raten.'; $game = null; }
$description = 'Sortierspiel der Feuerwehr Mariakirchen: Wo liegt welches Gerät?';
require __DIR__ . '/../../header.php';
?>
<?php if ($error): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif ?>
<?php if ($game): ?>
<div class="sp" data-game="<?= $h(json_encode(['rounds' => $game['rounds']] + $content, JSON_UNESCAPED_UNICODE)) ?>">
  <div class="sp-start">
    <h2><?= $h($game['name']) ?></h2>
    <p>Wir nennen dir ein Gerät, du tippst das Fach an, in dem es liegt. <?= $game['rounds'] ?> Runden.</p>
    <p class="muted"><?= $h(implode(', ', array_unique(array_column($content['slots'], 'place')))) ?> · <?= count($content['slots']) ?> Fächer</p>
    <p class="actions"><button type="button" class="cta" data-go>Los geht’s</button></p>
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
    <ul class="sp-review" data-review></ul>
    <p class="actions"><button type="button" class="cta" data-go>Noch eine Runde</button></p>
  </div>
</div>
<script src="<?= $base ?>logic/sortierspiel.js?v=<?= @filemtime(__DIR__ . '/../../sortierspiel.js') ?: 1 ?>" defer></script>
<?php else: ?>
<form class="form sp-enter" method="get">
  <label>Spielcode<input name="code" required maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="z. B. K7M2QX" value="<?= $h((string) ($_GET['code'] ?? '')) ?>"></label>
  <p class="actions"><button type="submit" class="cta">Spielen</button></p>
</form>
<p class="muted"><?= $me ? 'Spiele anlegen oder mit eigenen Standorten spielen: <a href="../admin/spiel/">FIREWARE › Sortierspiel</a>.' : 'Den Code bekommst du von deiner Feuerwehr. Mitglieder legen Spiele nach <a href="../login.php">Anmeldung</a> selbst an.' ?></p>
<?php endif ?>
<?php require __DIR__ . '/../../footer.php'; ?>
