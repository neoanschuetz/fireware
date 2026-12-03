<?php require_once __DIR__ . '/../inhalte.php'; $description = ct_description('index.php') ?: null; require __DIR__ . '/../header.php'; // alles unter dem Schriftzug: Markdown aus FIREWARE › Inhalte ?>
<?php /* Startseite: das Wort FEUERWEHR als Fenster, durch das das Einsatzvideo (immer die Nachtfassung, verschwommen) läuft, darunter in derselben Breite „Mariakirchen · seit 1876“. Darunter groß der Text aus FIREWARE › Inhalte. */ ?>
<div class="home-bar"><?= $topNav ?></div>
<main class="home">
  <section class="window" id="window">
    <video poster="assets/video/poster.jpg" src="assets/video/loop.mp4" autoplay muted loop playsinline aria-hidden="true"></video>
    <div class="cover" aria-hidden="true"><div class="words"><b>Feuerwehr</b><span>Mariakirchen · seit 1876</span></div></div>
    <div class="glow" aria-hidden="true"><div class="words"><b>Feuerwehr</b><span>Mariakirchen · seit 1876</span></div></div>
  </section>
  <section class="intro">
    <h1 class="hidden">Freiwillige Feuerwehr Mariakirchen</h1>
    <?= ct_page('index.php') ?>
  </section>
</main>
<script>
{
  const win = document.getElementById('window'), word = win.querySelector('.words');
  // Die Zeile unter dem Wort genau so breit wie FEUERWEHR: Buchstabenabstand ausrechnen
  const line = word.querySelector('span'), lines = win.querySelectorAll('.words span');
  function spread() {
    lines.forEach(l => { l.style.letterSpacing = '0px'; });
    const gap = Math.max(0, (word.querySelector('b').getBoundingClientRect().width - line.getBoundingClientRect().width) / (line.textContent.length - 1));
    lines.forEach(l => { l.style.letterSpacing = gap + 'px'; l.style.marginRight = -gap + 'px'; });
  }
  document.fonts.ready.then(spread);
  addEventListener('resize', spread);
  // Wer im System "Bewegung reduzieren" gesetzt hat, bekommt nur das Standbild
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) win.querySelector('video').pause();
}
</script>
<?php require __DIR__ . '/../footer.php'; ?>
