<?php
// Wissensspiel Fahrzeugkunde: ein Gerät wird genannt und muss im 3D-Modell gefunden werden. Nur für Angemeldete (FIREWARE).
// Mit $photos (siehe mtw-foto.php) stecken die Geräte in Originalfotos statt im Modell.
// Das Modell und die Geräte entstehen in logic/spiel.js; three.js liegt in logic/vendor/, damit keine Anfrage an fremde Server geht.
require_once __DIR__ . '/../../../auth.php';
$user = auth_require('../../login.php');
$title = 'Fahrzeugkunde';
$bare = true;
require __DIR__ . '/../../../admin.php'; // samt db.php für fw_importmap()
?>
<link rel="stylesheet" href="<?= $base ?>design/spiel.css">
<main class="game"<?= isset($photos) ? ' data-photos="' . $h(json_encode($photos)) . '"' : '' ?>>
  <?= $topNav ?>
  <canvas aria-label="3D-Modell des Mannschaftstransportwagens"></canvas>
  <div class="photo" hidden>
    <div class="scroll"><div class="shot"><img alt="Blick ins geöffnete Fahrzeug"><svg></svg></div></div>
    <p class="credit"></p>
  </div>
  <div class="hud" hidden>
    <div>
      <p class="task"><span>Finde im MTW</span><strong class="lettering"></strong></p>
      <p class="say" aria-live="polite"></p>
    </div>
    <div class="bar">
      <p class="stats"></p>
      <div class="buttons">
        <button type="button" class="ghost" data-back>Zurück zum Fahrzeug</button>
        <button type="button" class="ghost" data-hint>Zeig es mir</button>
      </div>
    </div>
  </div>
  <div class="dialog" data-start>
    <div>
      <h1 class="lettering">Fahrzeugkunde MTW</h1>
      <p>Wir nennen dir ein Gerät, du suchst es im Fahrzeug und klickst es an.</p>
      <p>Ziehen dreht das Fahrzeug, ein Klick auf eine Tür <?= isset($photos) ? 'zeigt das Foto dahinter' : 'öffnet sie' ?>.</p>
      <p><button type="button" class="cta" data-go>Los geht’s</button></p>
    </div>
  </div>
  <div class="dialog" data-end hidden>
    <div>
      <h2 class="lettering">Geschafft!</h2>
      <p data-result></p>
      <p><button type="button" class="cta" data-go>Noch eine Runde</button></p>
    </div>
  </div>
  <p class="nogl" hidden>Dein Browser kann die 3D-Ansicht leider nicht darstellen.</p>
</main>
<?= fw_importmap() ?>
<script type="module" src="<?= $base ?>logic/spiel.js"></script>
<?php require __DIR__ . '/../../../footer.php'; ?>
