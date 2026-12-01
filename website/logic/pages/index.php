<?php require __DIR__ . '/../header.php'; ?>
<video poster="assets/video/poster.jpg" autoplay muted loop playsinline aria-hidden="true"></video>
<script>applyTheme()</script>
<div class="veil"></div>
<main>
  <section class="hero" id="start">
    <?= $topNav ?>
    <div class="title">
      <h1 class="lettering">Freiwillige<br>Feuerwehr<br>Mariakirchen</h1>
      <p>Seit 1876 im Dienst der Gemeinschaft.</p>
      <a class="cta" href="fahrzeuge/">Unsere Fahrzeuge</a>
    </div>
  </section>

  <!-- Nur eine kurze Vorstellung; alles Weitere steht auf den Unterseiten und im Menü -->
  <section class="about">
    <p>Wir sind die Freiwillige Feuerwehr von Mariakirchen im niederbayerischen Kollbachtal. Bei uns rücken Ehrenamtliche aus, wenn es brennt oder jemand technische Hilfe braucht. Als Verein sind wir fest im Dorfleben verankert.</p>
  </section>
</main>
<?php require __DIR__ . '/../footer.php'; ?>
