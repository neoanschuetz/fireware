# Erzeugt logic/logo-pdf.php: das Logo aus header.php (SVG-Schriftzug) als PDF-Pfad für Pdf::logo().
# Einheiten wie der viewBox des SVG, y nach oben (negativ). Nach einer Änderung des Logos neu laufen lassen:
#   pip install fonttools brotli && python3 logic/tools/logo-pdf.py
import os
from fontTools.ttLib import TTFont
from fontTools.pens.basePen import BasePen
from fontTools.pens.transformPen import TransformPen
here = os.path.dirname(os.path.abspath(__file__))
f = TTFont(os.path.join(here, '../../design/fonts/barlow-condensed-700.woff2')); gs = f.getGlyphSet(); cmap = f.getBestCmap(); upm = f['head'].unitsPerEm; hmtx = f['hmtx']
n = lambda v: ('%.1f' % v).rstrip('0').rstrip('.')
class P(BasePen):
    def __init__(s, gs): super().__init__(gs); s.o = []
    def _moveTo(s, p): s.o.append(f'{n(p[0])} {n(p[1])} m')
    def _lineTo(s, p): s.o.append(f'{n(p[0])} {n(p[1])} l')
    def _curveToOne(s, a, b, c): s.o.append(' '.join(f'{n(x)} {n(y)}' for x, y in (a, b, c)) + ' c')
    def _closePath(s): s.o.append('h')
pen = P(gs)
def line(text, x, base, size, length, glyphs):
    names = [cmap[ord(ch)] for ch in text]
    adv = [hmtx[g][0] * size / upm for g in names]
    total = sum(adv)
    sx, gap = (length / total, 0) if glyphs else (1, (length - total) / (len(text) - 1))
    for g, a in zip(names, adv):
        k = size / upm
        gs[g].draw(TransformPen(pen, (k * sx, 0, 0, k, x, -base)))
        x += a * sx + gap
line('FEUERWEHR', 0, 70, 100, 425, True)
line('MARIAKIRCHEN · SEIT 1876', 1, 100, 30, 423, False)
with open(os.path.join(here, '../logo-pdf.php'), 'w') as out:
    out.write("<?php\n// Erzeugt von tools/logo-pdf.py, nicht von Hand ändern\nreturn '" + ' '.join(pen.o) + " f';\n")
