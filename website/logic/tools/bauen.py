"""Baut die PHP-Website als eine einzige Datei vorschau/index.html neben diesem Skript: alle Seiten, Schriften, Bilder und das Video
stecken in der Datei, sie läuft ohne Server und lässt sich weitergeben. Das Spiel und der Verwaltungsbereich sind nicht enthalten.
Aufruf nach Änderungen an der Website: python3 logic/tools/bauen.py   (braucht php im PATH)"""
import base64, html as htmllib, mimetypes, pathlib, posixpath, re, subprocess, time, urllib.error, urllib.request

HERE, OUT, PORT = pathlib.Path(__file__).resolve().parents[2], pathlib.Path(__file__).resolve().parent / 'vorschau/index.html', 8799  # HERE: der Ordner der Website

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args): return None
def fetch(path):
    try:
        with urllib.request.build_opener(NoRedirect).open(f'http://127.0.0.1:{PORT}/{path}') as r: return r.read().decode()
    except urllib.error.URLError: return None
def is_page(href): return not re.match(r'[a-z]+:|#', href) and re.search(r'(/|\.php)(#.*)?$', href)
def resolve(page, href):
    target = posixpath.normpath(posixpath.join(posixpath.dirname(page), href.split('#')[0]))
    return '' if target == '.' else target + ('/' if href.split('#')[0].endswith('/') else '')
def slug(path): return re.sub(r'[^a-z0-9]+', '-', path.lower().removesuffix('.php')).strip('-') or 'start'
def data(path):
    kind = {'.woff2': 'font/woff2'}.get(path.suffix) or mimetypes.guess_type(path.name)[0]
    return f'data:{kind};base64,' + base64.b64encode(path.read_bytes()).decode()

server = subprocess.Popen(['php', '-S', f'127.0.0.1:{PORT}', '-t', str(HERE), str(HERE / 'logic/router.php')], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
try:
    for _ in range(80):
        time.sleep(0.1)
        if fetch('') is not None: break
    pages, queue = {}, ['']
    while queue:
        path = queue.pop()
        if path in pages or path.startswith(('spiel', 'admin', 'login')): continue
        page = fetch(path)
        if page is None: continue
        pages[path] = page
        queue += [resolve(path, h) for h in re.findall(r'href="([^"]+)"', page) if is_page(h)]
finally:
    server.terminate()

media, templates = {}, []
for name in ('loop.mp4', 'loop-day.mp4', 'poster.jpg', 'poster-day.jpg'): media['assets/video/' + name] = data(HERE / 'assets/video' / name)
def image(page, tag):
    """Aus src/srcset wird ein Verweis in die Bildtabelle: das große Bild für das Hauptbild, sonst das kleine."""
    src = re.search(r'src="([^"]+)"', tag).group(1)
    if '62vw' in tag: src = re.search(r', (\S+) \d+w"', tag).group(1)
    key = resolve(page, src)
    media.setdefault(key, data(HERE / key))
    return re.sub(r' (?:src|srcset|sizes)="[^"]*"', '', tag).replace('<img', f'<img data-src="{key}"', 1)
for path, page in sorted(pages.items()):
    body = re.search(r'<body>(.*)</body>', page, re.S).group(1)
    body = re.sub(r'<script>.*?</script>\n?', '', body, flags=re.S).replace(' poster="assets/video/poster.jpg"', '')
    body = re.sub(r'href="([^"]+)"', lambda m: f'href="#{slug(resolve(path, m.group(1)))}"' if is_page(m.group(1)) else m.group(0), body)
    body = re.sub(r'<img [^>]*>', lambda m: image(path, m.group(0)), body)
    body = body.replace('<a href="#login">Anmelden</a>', '')  # Anmelden geht nur auf dem Server
    # Links auf Dateien (große Bilder, Übungsunterlagen) gibt es in der Einzeldatei nicht: das <a> bleibt fürs Layout, aber ohne Ziel
    body = re.sub(r'<a href="(?!#|https?:|mailto:)[^"]*">', '<a>', body)
    if path.endswith('uebungen/'):
        body = body.replace('<p>Übungsszenarien zum Selbermachen für Jugendwarte.</p>', '<p>Übungsszenarien zum Selbermachen für Jugendwarte.</p>\n<p class="todo">In dieser Vorschau sind die Dateien nicht enthalten.</p>')
    title = htmllib.escape(htmllib.unescape(re.search(r'<title>(.*?)</title>', page).group(1)), quote=True)
    templates.append(f'<template data-page="{slug(path)}" data-title="{title}">{body}</template>')

css = re.sub(r'url\((fonts/[^)]+)\)', lambda m: f'url({data(HERE / "design" / m.group(1))})', (HERE / 'design/style.css').read_text())
script = re.search(r'<script>\n(// Tag oder Nacht.*?)</script>', pages[''], re.S).group(1)
old = "if (!video.src.endsWith(src)) { video.poster = 'assets/video/' + (day ? 'poster-day.jpg' : 'poster.jpg'); video.src = src; }"
assert old in script
script = script.replace(old, "if (video.dataset.src !== src) { video.poster = MEDIA['assets/video/' + (day ? 'poster-day.jpg' : 'poster.jpg')]; video.src = MEDIA[src]; video.dataset.src = src; }")
media_js = '{\n' + ',\n'.join(f'{k!r}: {v!r}' for k, v in media.items()) + '\n}'
OUT.parent.mkdir(parents=True, exist_ok=True)
OUT.write_text(f'''<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Feuerwehr Mariakirchen</title>
<!-- Vorschau der Website in einer Datei: alle Seiten, Schriften, Bilder und das Video stecken hier drin, es wird nichts nachgeladen.
     Erzeugt aus der PHP-Website; Änderungen bitte dort machen, nicht hier. -->
<style>
{css}</style>
<script>
// Bilder und Videos der Seiten
const MEDIA = {media_js};
{script}</script>
</head>
<body>
<div id="app"></div>
{chr(10).join(templates)}
<script>
// Jede Seite der Website liegt oben als Vorlage; die Raute in der Adresse sagt, welche gezeigt wird
const app = document.getElementById('app'), pages = Object.fromEntries([...document.querySelectorAll('template[data-page]')].map(t => [t.dataset.page, t]));
function show() {{
  const page = pages[location.hash.slice(1)] || pages.start;
  app.replaceChildren(page.content.cloneNode(true));
  app.querySelectorAll('img[data-src]').forEach(img => img.src = MEDIA[img.dataset.src]);
  document.title = page.dataset.title;
  applyTheme();
  scrollTo(0, 0);
}}
addEventListener('hashchange', show);
show();
</script>
</body>
</html>
''')
print(f'{len(pages)} Seiten: ' + ', '.join(slug(p) for p in sorted(pages)))
print(f'{len(media)} Bilder/Videos, Datei {OUT.stat().st_size / 1e6:.1f} MB: {OUT}')
