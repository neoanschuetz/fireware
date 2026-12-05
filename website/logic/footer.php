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
</body>
</html>
