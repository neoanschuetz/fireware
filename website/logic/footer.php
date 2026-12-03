<?php if (isset($title) && empty($bare)): ?>
  </div>
</main>
<?php endif ?>
<footer>
  <address>Feuerwehr Mariakirchen<br>Kreuzstraße 1<br>94424 Mariakirchen</address>
  <div>
    <p class="links"><a href="mailto:info@ff-mariakirchen.de">info@ff-mariakirchen.de</a><a href="https://www.instagram.com/feuerwehr.mariakirchen" rel="noopener noreferrer">Instagram</a><a href="<?= $base ?>impressum.php">Impressum</a><a href="<?= $base ?>datenschutz.php">Datenschutz</a><?= isset($account) ? "" : "<a href=\"{$base}login.php\">Anmelden</a>" ?></p>
    <p class="copy">&copy; Feuerwehr Mariakirchen. Alle Rechte vorbehalten.</p>
  </div>
</footer>
<?php if (isset($account) && ($inAdmin ?? '') !== '' && ($inAdmin ?? '') !== 'index.php'): ?>
<?php /* Zurück-Knopf unten links: nur in der installierten App (ohne Browserleiste gibt es dort kein Zurück); ohne Verlauf zur Startseite */ ?>
<button type="button" class="app-back" hidden title="Zurück" aria-label="Zurück" data-start="<?= $base ?>admin/"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></button>
<script>
{
  const back = document.querySelector('.app-back');
  if (matchMedia('(display-mode: standalone)').matches || navigator.standalone) {
    back.hidden = false;
    document.body.classList.add('app');
    back.addEventListener('click', () => {
      if (history.length > 1 && document.referrer.startsWith(location.origin)) history.back();
      else location.href = back.dataset.start;
    });
  }
}
</script>
<?php endif ?>
</body>
</html>
