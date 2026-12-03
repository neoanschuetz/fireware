"""Vier deutlich verschiedene, interaktive Startseiten mit der neuen Kopfzeile und dem Einsatzvideo.
Aufruf: python3 entwuerfe/website.py – schreibt w1.html … w4.html neben dieses Skript und ergänzt index.html.
Tag/Nacht wie auf der echten Seite: Systemeinstellung, Knopf oben rechts, jedes Video wechselt mit."""
from pathlib import Path

HERE = Path(__file__).parent
FONTS = '../website/design/fonts/'
VIDEO = '../website/assets/video/'
TSF = '../website/assets/fahrzeuge/tsf-w/front-geschlossen-720.jpg'
MTW = '../website/assets/fahrzeuge/mtw/front-720.jpg'

VARIANTS = {
    'w1': ('Scheinwerfer', 'Video verschwommen, ein Lichtkegel folgt Maus oder Finger und zeigt es scharf; ohne Bewegung wandert er von selbst.'),
    'w2': ('Scroll-Geschichte', 'Beim Scrollen wird das Video scharf und zoomt heran, drei kurze Aussagen, Jahreszähler bis 150.'),
    'w3': ('Alarmmonitor', 'Wie ein Bildschirm im Gerätehaus: Video im Rahmen, laufende Uhr, Notruf, Fahrzeuge mit Vorschau, Lauftext.'),
    'w4': ('Schrift-Fenster', 'Das Video läuft nur durch die Buchstaben von FEUERWEHR; Maus verschiebt die Schrift, Klick öffnet den Blick.'),
}

INTRO = ('Wir sind die Freiwillige Feuerwehr von Mariakirchen im niederbayerischen Kollbachtal. Bei uns rücken Ehrenamtliche aus, '
         'wenn es brennt oder jemand technische Hilfe braucht. Als Verein sind wir fest im Dorfleben verankert.')

BASE = f"""
@font-face{{font-family:Barlow;src:url({FONTS}barlow-400.woff2) format("woff2");font-weight:400}}
@font-face{{font-family:Barlow;src:url({FONTS}barlow-600.woff2) format("woff2");font-weight:600}}
@font-face{{font-family:"Barlow Condensed";src:url({FONTS}barlow-condensed-700.woff2) format("woff2");font-weight:700}}
:root{{--red:#a72920;--bg:#fff;--fg:#191e28;--muted:#6b7280;--line:#e3e5e8;--bar:#fff;--bar-fg:#191e28;--brand:var(--red)}}
.dark{{--bg:#191e28;--fg:#e8eaee;--muted:#9aa1ad;--line:#2c3340;--bar:#11151c;--bar-fg:#e8eaee;--brand:#e8eaee}}
*{{box-sizing:border-box}}
html,body{{margin:0;background:var(--bg);color:var(--fg)}}
body{{font:400 15px/1.5 Barlow,system-ui,sans-serif;display:flex;flex-direction:column;min-height:100svh}}
a{{color:inherit;text-underline-offset:.18em}}
h1,h2,p{{margin:0}}
.cond{{font-family:"Barlow Condensed",sans-serif;font-weight:700;text-transform:uppercase;line-height:.92}}
.wrap{{max-width:1180px;margin:0 auto;padding:0 24px;width:100%}}
.top{{position:sticky;top:0;z-index:20;background:var(--bar);color:var(--bar-fg);border-bottom:1px solid var(--line)}}
.top .wrap{{display:flex;align-items:center;gap:22px;height:48px}}
.brand{{text-decoration:none;margin-right:10px}}
.brand b{{font-size:20px;color:var(--brand)}}
.nav{{display:flex;gap:18px;height:100%}}
.nav a{{display:flex;align-items:center;text-decoration:none;font-weight:600;font-size:14px}}
.nav a.has::after{{content:"";border:4px solid transparent;border-top-color:currentColor;border-bottom:0;margin-left:6px;opacity:.7}}
.theme{{margin-left:auto;background:none;border:0;color:inherit;cursor:pointer;padding:4px}}
.theme svg{{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;display:block}}
.theme .sun,.dark .theme .moon{{display:none}}.dark .theme .sun{{display:block}}
footer{{position:relative;z-index:5;border-top:1px solid var(--line);font-size:13px;color:var(--muted);background:var(--bg)}}
footer .wrap{{display:flex;flex-wrap:wrap;gap:6px 22px;padding:14px 24px}}
footer .wrap span:first-child{{margin-right:auto}}
video{{display:block;width:100%;height:100%;object-fit:cover;object-position:72.3% 50%}}
.cta{{display:inline-block;padding:9px 16px;background:var(--red);color:#fff;font-weight:600;font-size:14px;text-decoration:none;border:0;cursor:pointer;font-family:inherit}}
.cta:hover{{background:#bf3328}}
@media (prefers-reduced-motion:reduce){{*{{animation:none!important;transition:none!important}}}}
"""

# ---------- 1 Scheinwerfer ----------
CSS1 = """
.stage{position:relative;flex:1;min-height:520px;overflow:hidden;background:#000;cursor:none;touch-action:pan-y}
.stage video{position:absolute;inset:0}
.stage .blur{filter:blur(16px) brightness(.75);transform:scale(1.1)}
.stage .sharp{-webkit-mask-image:radial-gradient(circle var(--r,170px) at var(--x,70%) var(--y,50%),#000 55%,transparent 100%);mask-image:radial-gradient(circle var(--r,170px) at var(--x,70%) var(--y,50%),#000 55%,transparent 100%)}
.ring{position:absolute;left:var(--x,70%);top:var(--y,50%);width:calc(var(--r,170px)*2);height:calc(var(--r,170px)*2);margin:calc(var(--r,170px)*-1) 0 0 calc(var(--r,170px)*-1);border-radius:50%;box-shadow:0 0 0 1px rgba(255,255,255,.25),0 0 60px 10px rgba(255,240,200,.12);pointer-events:none}
.stage .wrap{position:absolute;left:0;right:0;bottom:0;z-index:2;padding-bottom:34px;pointer-events:none}
.card{max-width:520px;color:#fff;pointer-events:auto;cursor:auto}
.card h1{font-size:54px;text-shadow:0 2px 18px rgba(0,0,0,.5)}
.card p{margin:12px 0 18px;font-size:16px;text-shadow:0 1px 10px rgba(0,0,0,.6)}
.hint{display:inline-flex;align-items:center;gap:8px;margin-left:14px;font-size:13px;opacity:.85}
.hint i{width:10px;height:10px;border-radius:50%;background:#ffd76a;box-shadow:0 0 10px #ffd76a;animation:pulse 1.6s infinite}
@keyframes pulse{50%{opacity:.3}}
"""
BODY1 = f"""<main class="stage" id="stage"><video class="blur" autoplay muted loop playsinline aria-hidden="true"></video><video class="sharp" autoplay muted loop playsinline aria-hidden="true"></video><span class="ring"></span>
<div class="wrap"><div class="card"><h1 class="cond">Freiwillige Feuerwehr Mariakirchen</h1><p>{INTRO}</p><a class="cta" href="#">Unsere Fahrzeuge</a><span class="hint"><i></i>Maus bewegen – der Scheinwerfer zeigt den Einsatz</span></div></div></main>"""
JS1 = """
const stage = document.getElementById('stage'), [blur, sharp] = stage.querySelectorAll('video');
let manual = 0, t = 0;
function at(x, y) { stage.style.setProperty('--x', x + 'px'); stage.style.setProperty('--y', y + 'px'); }
stage.addEventListener('pointermove', e => { const r = stage.getBoundingClientRect(); at(e.clientX - r.left, e.clientY - r.top); manual = performance.now(); });
stage.addEventListener('pointerdown', () => stage.style.setProperty('--r', '230px'));
addEventListener('pointerup', () => stage.style.setProperty('--r', '170px'));
// Ohne Bewegung wandert der Kegel langsam über die Einsatzstelle
(function wander() {
  if (performance.now() - manual > 2500) {
    t += 0.006;
    const r = stage.getBoundingClientRect();
    at(r.width * (0.66 + 0.18 * Math.sin(t * 1.3)), r.height * (0.5 + 0.25 * Math.sin(t * 2.1)));
  }
  if (Math.abs(sharp.currentTime - blur.currentTime) > 0.15) sharp.currentTime = blur.currentTime;
  requestAnimationFrame(wander);
})();
"""

# ---------- 2 Scroll-Geschichte ----------
CSS2 = """
.story{position:relative;height:520vh}
.screen{position:sticky;top:48px;height:calc(100svh - 48px);overflow:hidden;background:#000}
.screen video{position:absolute;inset:0;filter:blur(calc(var(--b,18) * 1px)) brightness(var(--l,.6));transform:scale(var(--s,1.2));transition:filter .1s linear}
.shade{position:absolute;inset:0;background:linear-gradient(0deg,rgba(0,0,0,.55),rgba(0,0,0,0) 55%)}
.step{position:absolute;left:0;right:0;bottom:12%;opacity:0;transform:translateY(30px);transition:opacity .5s,transform .5s;color:#fff;pointer-events:none}
.step.on{opacity:1;transform:none;pointer-events:auto}
.step .big{font-size:clamp(70px,12vw,170px)}
.step .big span{color:var(--red)}
.step p{max-width:34em;font-size:19px;margin-top:10px;text-shadow:0 1px 12px rgba(0,0,0,.6)}
.step.last p{font-size:17px;margin-bottom:18px}
.dots{position:absolute;right:24px;top:50%;transform:translateY(-50%);display:grid;gap:12px;z-index:3}
.dots button{width:12px;height:12px;border-radius:50%;border:2px solid #fff;background:transparent;padding:0;cursor:pointer;opacity:.7}
.dots button.on{background:#fff;opacity:1}
.bar{position:absolute;left:0;bottom:0;height:3px;background:var(--red);width:calc(var(--p,0) * 100%)}
.scrollhint{position:absolute;left:50%;bottom:22px;transform:translateX(-50%);color:#fff;font-size:12px;letter-spacing:.12em;text-transform:uppercase;opacity:calc(1 - var(--p,0) * 8)}
"""
BODY2 = f"""<main class="story" id="story"><div class="screen"><video autoplay muted loop playsinline aria-hidden="true"></video><div class="shade"></div>
<div class="step" data-at="0"><div class="wrap"><h1 class="big cond">Freiwillige<br>Feuerwehr<br><span>Mariakirchen</span></h1></div></div>
<div class="step" data-at="1"><div class="wrap"><p class="big cond"><span>112</span></p><p>Wenn es brennt, wenn ein Unfall passiert, wenn Wasser im Keller steht: Wir rücken aus.</p></div></div>
<div class="step" data-at="2"><div class="wrap"><p class="big cond">Ehren&shy;amtlich</p><p>Alle bei uns machen das in ihrer Freizeit – Tag und Nacht, das ganze Jahr.</p></div></div>
<div class="step" data-at="3"><div class="wrap"><p class="big cond"><span id="years">0</span> Jahre</p><p>Seit 1876 im Dienst der Gemeinschaft im Kollbachtal.</p></div></div>
<div class="step last" data-at="4"><div class="wrap"><p>{INTRO}</p><a class="cta" href="#">Unsere Fahrzeuge</a></div></div>
<nav class="dots" aria-label="Abschnitte"></nav><span class="scrollhint">scrollen</span><span class="bar"></span></div></main>"""
JS2 = """
const story = document.getElementById('story'), screen = story.querySelector('.screen'), steps = [...story.querySelectorAll('.step')];
const dots = story.querySelector('.dots'), years = document.getElementById('years'), age = new Date().getFullYear() - 1876;
steps.forEach((s, i) => { const b = document.createElement('button'); b.ariaLabel = 'Abschnitt ' + (i + 1); b.onclick = () => scrollTo({top: story.offsetTop + (story.offsetHeight - innerHeight) * i / (steps.length - 1), behavior: 'smooth'}); dots.append(b); });
let counted = false;
function update() {
  const p = Math.min(1, Math.max(0, (scrollY - story.offsetTop + 48) / (story.offsetHeight - innerHeight)));
  screen.style.setProperty('--p', p);
  screen.style.setProperty('--b', (18 * (1 - Math.min(1, p * 1.4))).toFixed(1));
  screen.style.setProperty('--s', (1.2 - p * .2).toFixed(3));
  screen.style.setProperty('--l', (.6 + p * .3).toFixed(2));
  const i = Math.min(steps.length - 1, Math.round(p * (steps.length - 1)));
  steps.forEach((s, k) => s.classList.toggle('on', k === i));
  [...dots.children].forEach((d, k) => d.classList.toggle('on', k === i));
  if (i === 3 && !counted) { counted = true; let n = 0; const tick = () => { n = Math.min(age, n + Math.ceil((age - n) / 9)); years.textContent = n; if (n < age) setTimeout(tick, 35); }; tick(); }
}
addEventListener('scroll', update, {passive: true}); addEventListener('resize', update); update();
"""

# ---------- 3 Alarmmonitor ----------
CSS3 = """
.monitor{flex:1;display:grid;grid-template-columns:minmax(0,1.7fr) minmax(300px,1fr);grid-template-rows:auto 1fr auto;gap:14px;padding:18px 24px;max-width:1400px;width:100%;margin:0 auto}
.dark .monitor{--panel:#11151c}.monitor{--panel:#f3f4f6}
.screen{grid-row:1/3;position:relative;min-height:440px;background:#000;overflow:hidden;border:1px solid var(--line)}
.screen video{position:absolute;inset:0;filter:blur(6px) saturate(1.1);transform:scale(1.04)}
.screen img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:0;transition:opacity .35s}
.screen img.on{opacity:1}
.screen .label{position:absolute;left:14px;top:12px;display:flex;gap:8px;align-items:center;color:#fff;font-size:12px;letter-spacing:.12em;text-transform:uppercase;text-shadow:0 1px 6px #000}
.screen .label i{width:9px;height:9px;border-radius:50%;background:#3b82f6;box-shadow:0 0 10px #3b82f6;animation:blue 1.1s infinite}
@keyframes blue{0%,40%{opacity:1}50%,90%{opacity:.15}}
.screen h1{position:absolute;left:18px;bottom:16px;color:#fff;font-size:46px;text-shadow:0 2px 16px rgba(0,0,0,.6)}
.panel{background:var(--panel);border:1px solid var(--line);padding:16px 18px}
.clock{display:flex;justify-content:space-between;align-items:baseline}
.clock b{font-family:"Barlow Condensed";font-size:64px;line-height:1;letter-spacing:.02em}
.clock span{color:var(--muted);font-size:13px;text-align:right}
.emergency{display:flex;align-items:center;gap:16px;margin-top:12px;padding-top:12px;border-top:1px solid var(--line)}
.emergency b{font-family:"Barlow Condensed";font-size:52px;line-height:1;color:var(--red)}
.emergency span{font-size:13px;color:var(--muted)}
.fleet h2{font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:var(--muted);margin-bottom:6px}
.fleet a[data-show]{display:flex;justify-content:space-between;align-items:baseline;padding:9px 0;border-bottom:1px solid var(--line);text-decoration:none}
.fleet a[data-show] b{font-family:"Barlow Condensed";font-size:30px;line-height:1}
.fleet a[data-show] span{font-size:13px;color:var(--muted)}
.fleet a[data-show]:hover b,.fleet a[data-show]:focus b{color:var(--red)}
.about p{font-size:14.5px;margin-bottom:12px}
.ticker{grid-column:1/-1;overflow:hidden;white-space:nowrap;background:var(--red);color:#fff;font-weight:600;font-size:13px;letter-spacing:.06em;text-transform:uppercase}
.ticker span{display:inline-block;padding:7px 0;animation:run 40s linear infinite}
@keyframes run{from{transform:translateX(0)}to{transform:translateX(-50%)}}
"""
TICK = ' · '.join(['Freiwillige Feuerwehr Mariakirchen', 'Notruf 112', 'Seit 1876 im Dienst der Gemeinschaft', 'Gerätehaus Kreuzstraße 1', 'Mitmachen? Komm zum Übungsabend', 'Kollbachtal, Landkreis Rottal-Inn'])
BODY3 = f"""<main class="monitor"><div class="screen"><video autoplay muted loop playsinline aria-hidden="true"></video><img src="{TSF}" alt="" data-for="tsf"><img src="{MTW}" alt="" data-for="mtw">
<span class="label"><i></i>Mariakirchen</span><h1 class="cond">Freiwillige Feuerwehr<br>Mariakirchen</h1></div>
<div class="panel"><div class="clock"><b id="clock">--:--</b><span id="date"></span></div><div class="emergency"><b>112</b><span>Notruf für Feuerwehr und Rettungsdienst – rund um die Uhr</span></div></div>
<div class="panel fleet"><h2>Fahrzeuge</h2><a href="#" data-show="tsf"><b>TSF-W</b><span>Florian Mariakirchen 46/1</span></a><a href="#" data-show="mtw"><b>MTW</b><span>Florian Mariakirchen 14/1</span></a>
<div class="about" style="margin-top:14px"><p>{INTRO}</p><a class="cta" href="#">Unsere Fahrzeuge</a></div></div>
<div class="ticker"><span>{TICK} · {TICK} · </span></div></main>"""
JS3 = """
const clock = document.getElementById('clock'), date = document.getElementById('date');
(function tick() {
  const d = new Date();
  clock.textContent = d.toLocaleTimeString('de-DE', {hour: '2-digit', minute: '2-digit', second: '2-digit'});
  date.innerHTML = d.toLocaleDateString('de-DE', {weekday: 'long'}) + '<br>' + d.toLocaleDateString('de-DE');
  setTimeout(tick, 1000 - d.getMilliseconds());
})();
document.querySelectorAll('[data-show]').forEach(a => {
  const img = document.querySelector('img[data-for=' + a.dataset.show + ']');
  ['pointerenter', 'focus'].forEach(ev => a.addEventListener(ev, () => img.classList.add('on')));
  ['pointerleave', 'blur'].forEach(ev => a.addEventListener(ev, () => img.classList.remove('on')));
});
"""

# ---------- 4 Schrift-Fenster ----------
CSS4 = """
.window{position:relative;flex:1;min-height:520px;overflow:hidden;background:#000;cursor:pointer}
.window video{position:absolute;inset:0;transform:scale(1.05)}
/* Tags: weiße Fläche, schwarze Schrift, screen = die Schrift wird zum Fenster. Nachts umgekehrt mit multiply. */
.cover{position:absolute;inset:-10%;display:grid;place-items:center;background:#fff;mix-blend-mode:screen;transition:opacity .8s,transform 1.2s cubic-bezier(.7,0,.2,1)}
.dark .cover{background:#000;mix-blend-mode:multiply}
.cover b{font-family:"Barlow Condensed";font-weight:700;font-size:23vw;line-height:.8;letter-spacing:-.01em;color:#000;transform:translate(var(--dx,0),var(--dy,0));transition:transform .25s ease-out}
.dark .cover b{color:#fff}
.window.open .cover{opacity:0;transform:scale(3)}
.under{position:absolute;left:0;right:0;bottom:0;z-index:2;background:var(--bg);border-top:1px solid var(--line)}
.under .wrap{display:flex;align-items:center;gap:30px;padding-top:16px;padding-bottom:16px}
.under h1{font-size:30px;flex:none}
.under h1 span{color:var(--red)}
.under p{font-size:14.5px;color:var(--muted);max-width:44em}
.under .cta{flex:none;margin-left:auto}
.toggle{position:absolute;right:24px;top:18px;z-index:3;padding:6px 12px;border:1px solid rgba(255,255,255,.6);background:rgba(0,0,0,.35);color:#fff;font:600 12px Barlow;letter-spacing:.1em;text-transform:uppercase;cursor:pointer}
"""
BODY4 = f"""<main class="window" id="window"><video autoplay muted loop playsinline aria-hidden="true"></video><div class="cover" aria-hidden="true"><b>FEUERWEHR</b></div>
<button class="toggle" type="button">Ganzes Bild</button>
<div class="under"><div class="wrap"><h1 class="cond">Mariakirchen <span>seit 1876</span></h1><p>{INTRO}</p><a class="cta" href="#">Unsere Fahrzeuge</a></div></div></main>"""
JS4 = """
const win = document.getElementById('window'), word = win.querySelector('.cover b'), btn = win.querySelector('.toggle');
win.addEventListener('pointermove', e => {
  const r = win.getBoundingClientRect();
  word.style.setProperty('--dx', ((e.clientX - r.left) / r.width - .5) * -40 + 'px');
  word.style.setProperty('--dy', ((e.clientY - r.top) / r.height - .5) * -24 + 'px');
});
function flip(e) { if (e.target.closest('.under')) return; win.classList.toggle('open'); btn.textContent = win.classList.contains('open') ? 'Schrift zeigen' : 'Ganzes Bild'; }
win.addEventListener('click', flip);
"""

NAV = ''.join(f'<a href="#"{" class=\"has\"" if n in ("Feuerwehr", "Technik", "Verein") else ""}>{n}</a>' for n in ['Einsätze', 'Feuerwehr', 'Technik', 'Verein', 'Bürgerinfo', 'Kontakt'])
TOP = ('<header class="top"><div class="wrap"><a class="brand" href="#"><b class="cond">FF Mariakirchen</b></a><nav class="nav">' + NAV + '</nav>'
       '<button class="theme" type="button" aria-label="Tag/Nacht"><svg class="moon" viewBox="0 0 24 24"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>'
       '<svg class="sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg></button></div></header>')
FOOT = ('<footer><div class="wrap"><span>Feuerwehr Mariakirchen · Kreuzstraße 1 · 94424 Mariakirchen</span><a href="#">info@ff-mariakirchen.de</a>'
        '<a href="#">Instagram</a><a href="#">Impressum</a><a href="#">Datenschutz</a><a href="#">Anmelden</a></div></footer>')
THEME = f"""
const light = matchMedia('(prefers-color-scheme: light)');
let dark = !light.matches;
function applyTheme() {{
  document.documentElement.classList.toggle('dark', dark);
  const file = dark ? 'loop.mp4' : 'loop-day.mp4';
  document.querySelectorAll('video').forEach(v => {{ if (!v.src.endsWith(file)) {{ v.poster = '{VIDEO}' + (dark ? 'poster.jpg' : 'poster-day.jpg'); v.src = '{VIDEO}' + file; }} }});
}}
applyTheme();
document.querySelector('.theme').onclick = () => {{ dark = !dark; applyTheme(); }};
"""

PARTS = {'w1': (CSS1, BODY1, JS1), 'w2': (CSS2, BODY2, JS2), 'w3': (CSS3, BODY3, JS3), 'w4': (CSS4, BODY4, JS4)}
for old in HERE.glob('w*.html'):
    if old.stem not in PARTS: old.unlink()
for v, (css, body, js) in PARTS.items():
    name = VARIANTS[v][0]
    html = (f'<!doctype html>\n<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            f'<title>Website {v[1]} – {name}</title><style>{BASE}{css}</style></head><body>{TOP}{body}{FOOT}<script>{THEME}{js}</script></body></html>\n')
    (HERE / f'{v}.html').write_text(html)

index = HERE / 'index.html'
items = ''.join(f'<li><b>Website {v[1]} – {name}</b> <span>{text}</span> <a href="{v}.html">ansehen</a></li>' for v, (name, text) in VARIANTS.items())
block = f'<h2 class="cond" style="font-size:22px;margin:26px 0 6px">Öffentliche Website (neue Kopfzeile, mit Video, interaktiv)</h2><ul>{items}</ul>'
text = index.read_text()
start, end = '<!-- website -->', '<!-- /website -->'
if start in text: text = text[:text.index(start)] + text[text.index(end) + len(end):]
index.write_text(text.replace('</ul></main>', f'</ul>{start}{block}{end}</main>', 1))
print('geschrieben:', ', '.join(f'{v}.html' for v in PARTS))
