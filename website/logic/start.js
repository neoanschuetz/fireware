// Startseite (pages/index.php): Schriftzug im Fenster, Video bei reduzierter Bewegung anhalten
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
