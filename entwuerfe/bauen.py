"""Erzeugt die Designentwürfe: je Variante (a, b, c) eine Startseite und die Mitglieder-Kartei aus FIREWARE.
Aufruf: python3 entwuerfe/bauen.py  – schreibt die HTML-Dateien neben dieses Skript. Daten sind erfunden."""
from pathlib import Path

HERE = Path(__file__).parent
FONTS = '../website/design/fonts/'
PHOTO = '../website/assets/fahrzeuge/tsf-w/front-geschlossen-720.jpg'
BIG = '../website/assets/fahrzeuge/tsf-w/front-geschlossen.jpg'

VARIANTS = {
    'a': ('Schlicht hell', 'Weiß, dünne Kopfzeile, Rot nur als Markierung.'),
    'b': ('Rote Leiste', 'Kopfzeile in Feuerwehrrot, Inhalt ruhig weiß.'),
    'c': ('Dunkel kompakt', 'Die bisherige Nachtfarbe, dicht gesetzt.'),
}

BASE = f"""
@font-face{{font-family:Barlow;src:url({FONTS}barlow-400.woff2) format("woff2");font-weight:400}}
@font-face{{font-family:Barlow;src:url({FONTS}barlow-600.woff2) format("woff2");font-weight:600}}
@font-face{{font-family:"Barlow Condensed";src:url({FONTS}barlow-condensed-700.woff2) format("woff2");font-weight:700}}
*{{box-sizing:border-box}}
body{{margin:0;font:400 15px/1.5 Barlow,system-ui,sans-serif;background:var(--bg);color:var(--fg)}}
a{{color:inherit;text-underline-offset:.18em}}
h1,h2,h3,p{{margin:0}}
.cond{{font-family:"Barlow Condensed",sans-serif;font-weight:700;text-transform:uppercase;letter-spacing:.01em;line-height:1}}
.wrap{{max-width:1180px;margin:0 auto;padding:0 24px}}
/* Kopfzeile: dieselbe auf Website und in FIREWARE */
.top{{background:var(--bar);color:var(--bar-fg);border-bottom:1px solid var(--line)}}
.top .wrap{{display:flex;align-items:center;gap:22px;height:var(--bar-h)}}
.brand{{display:flex;align-items:baseline;gap:8px;text-decoration:none;margin-right:10px}}
.brand b{{font-size:20px}}
.brand small{{font-size:12px;opacity:.7;letter-spacing:.04em}}
.nav{{display:flex;gap:18px;height:100%}}
.nav a{{display:flex;align-items:center;gap:4px;text-decoration:none;font-weight:600;font-size:14px;border-bottom:2px solid transparent;margin-bottom:-1px}}
.nav a.has::after{{content:"";border:4px solid transparent;border-top-color:currentColor;border-bottom:0;margin-left:3px;opacity:.7}}
.nav a.on{{border-bottom-color:var(--mark)}}
.right{{margin-left:auto;display:flex;align-items:center;gap:14px;font-size:13px}}
.avatar{{display:grid;place-items:center;width:26px;height:26px;border-radius:50%;background:var(--red);color:#fff;font-weight:600;font-size:12px}}
.moon{{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;opacity:.85}}
footer{{border-top:1px solid var(--line);font-size:13px;color:var(--muted)}}
footer .wrap{{display:flex;flex-wrap:wrap;gap:6px 22px;padding:14px 24px}}
footer .wrap span:first-child{{margin-right:auto}}
:root{{--red:#a72920;--blue:#191e28}}
"""

CSS = {
    'a': """
:root{--bg:#fff;--fg:#191e28;--muted:#6b7280;--line:#e3e5e8;--bar:#fff;--bar-fg:#191e28;--bar-h:48px;--mark:var(--red);--soft:#f5f6f7;--sel:#191e28;--sel-fg:#fff}
.brand b{color:var(--red)}
.hero{display:grid;grid-template-columns:1fr 1fr;gap:40px;align-items:center;padding:44px 0 40px}
.hero h1{font-size:46px;margin-bottom:14px}
.hero p{font-size:17px;max-width:30em;margin-bottom:20px}
.hero img{width:100%;display:block;aspect-ratio:3/2;object-fit:cover}
.btn{display:inline-block;padding:9px 16px;border:2px solid var(--fg);font-weight:600;text-decoration:none;font-size:14px}
.facts{display:flex;gap:36px;padding:16px 0;border-top:1px solid var(--line);font-size:14px}
.facts b{display:block;font-size:22px;font-family:"Barlow Condensed";color:var(--red)}
""",
    'b': """
:root{--bg:#fff;--fg:#191e28;--muted:#6b7280;--line:#e3e5e8;--bar:var(--red);--bar-fg:#fff;--bar-h:46px;--mark:#fff;--soft:#f6f4f3;--sel:var(--red);--sel-fg:#fff}
.top{border-bottom:0}
.top .avatar{background:#fff;color:var(--red)}
.strip{position:relative;height:300px;background:#222 url(%BIG%) center 62%/cover}
.strip::after{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(0,0,0,.65),rgba(0,0,0,0) 65%)}
.strip .wrap{position:relative;z-index:1;height:100%;display:flex;flex-direction:column;justify-content:flex-end;padding-bottom:26px;color:#fff}
.strip h1{font-size:44px}
.strip p{font-size:16px;margin-top:6px;opacity:.9}
.intro{display:grid;grid-template-columns:2fr 1fr;gap:40px;padding:28px 24px 34px}
.intro p{font-size:17px;max-width:34em}
.intro dl{margin:0;display:grid;grid-template-columns:auto 1fr;gap:4px 14px;font-size:14px;align-content:start}
.intro dt{color:var(--muted)}
.intro dd{margin:0;font-weight:600}
""",
    'c': """
:root{--bg:#191e28;--fg:#e8eaee;--muted:#9aa1ad;--line:#2c3340;--bar:#11151c;--bar-fg:#e8eaee;--bar-h:44px;--mark:var(--red);--soft:#202632;--sel:var(--red);--sel-fg:#fff}
body{font-size:14px}
.brand b{letter-spacing:.02em}
.hero{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);gap:36px;align-items:end;padding:40px 0 30px;border-bottom:1px solid var(--line)}
.hero h1{font-size:40px;margin-bottom:10px}
.hero h1 span{color:var(--red)}
.hero p{font-size:16px;max-width:32em;color:#c9ced6}
.hero img{width:100%;display:block;aspect-ratio:16/9;object-fit:cover;filter:saturate(.9)}
.links{display:flex;gap:24px;padding:14px 0;font-size:13px;color:var(--muted)}
.links a{color:var(--fg);font-weight:600}
""",
}

ADMIN = """
.page-head{display:flex;align-items:center;gap:16px;padding:14px 0 10px}
.page-head h1{font-size:%H1%;margin-right:8px}
.tools{display:flex;gap:2px;font-size:13px;font-weight:600}
.tools a{padding:5px 9px;text-decoration:none;border:1px solid transparent}
.tools a:hover{border-color:var(--line)}
.find{margin-left:auto;border:1px solid var(--line);padding:5px 9px;font-size:13px;color:var(--muted);width:220px;background:var(--bg)}
.explorer{display:grid;grid-template-columns:190px minmax(0,1fr) 360px;border:1px solid var(--line);height:calc(100vh - %OFF%px);min-height:460px;font-size:13.5px;margin-bottom:16px}
.pane{overflow:auto;min-width:0}
.pane+.pane{border-left:1px solid var(--line)}
.filters a{display:flex;justify-content:space-between;padding:5px 12px;text-decoration:none}
.filters a.on{background:var(--sel);color:var(--sel-fg)}
.filters small{opacity:.6}
.filters .sep{border-top:1px solid var(--line);margin-top:4px;padding-top:9px}
.list table{width:100%;border-collapse:collapse}
.list th{position:sticky;top:0;background:var(--bg);text-align:left;font-size:11.5px;color:var(--muted);font-weight:600;padding:6px 10px;border-bottom:1px solid var(--line)}
.list td{padding:4px 10px;border-bottom:1px solid var(--line);white-space:nowrap}
.list tr.on td{background:var(--sel);color:var(--sel-fg)}
.list td.dim{color:var(--muted)}
.list tr.on td,.list tr.on td.dim{color:var(--sel-fg)}
.dot{display:inline-block;width:7px;height:7px;border-radius:50%;margin-right:6px;vertical-align:1px}
.dot.r{background:#d9443a}.dot.y{background:#e0a100}
.sheet{padding:10px 14px}
.sheet h2{font-size:17px;margin-bottom:6px}
.tabs{display:flex;gap:14px;border-bottom:1px solid var(--line);margin:0 -14px 10px;padding:0 14px;font-size:13px;font-weight:600}
.tabs a{padding:5px 0;text-decoration:none;border-bottom:2px solid transparent;margin-bottom:-1px}
.tabs a.on{border-bottom-color:var(--red)}
.kv{display:grid;grid-template-columns:96px 1fr;gap:2px 10px;margin:0 0 10px}
.kv dt{color:var(--muted)}.kv dd{margin:0;font-weight:600}
.sheet h3{display:flex;justify-content:space-between;font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);margin:12px 0 4px}
.sheet h3 a{text-transform:none;letter-spacing:0;font-weight:600;color:var(--fg)}
.mini{list-style:none;margin:0;padding:0}
.mini li{display:flex;justify-content:space-between;gap:10px;padding:3px 0;border-bottom:1px solid var(--line)}
.mini li span:last-child{color:var(--muted);white-space:nowrap}
.mini li.bad span:last-child{color:#d9443a;font-weight:600}
"""

PEOPLE = [('Aigner, Leon', 'Jugend', '', ''), ('Bauer, Karla', 'Aktiv', 'HFM', 'r'), ('Berger, Hanna', 'Kinder', '', ''), ('Brandl, Thomas', 'Aktiv', 'OLM', ''),
          ('Eder, Lukas', 'Aktiv', 'OFM', 'r'), ('Fischer, Daniel', 'Aktiv', 'HFM', ''), ('Gruber, Michael', 'Aktiv', 'LM', ''), ('Hofbauer, Mia', 'Jugend', '', ''),
          ('Hofer, Andreas', 'Aktiv', 'HLM', ''), ('Huber, Konrad', 'Aktiv', 'HBM', ''), ('Kraus, Tobias', 'Aktiv', 'HFM', 'r'), ('Lang, Julia', 'Aktiv', 'LM', ''),
          ('Lechner, Simon', 'Aktiv', 'OFM', ''), ('Maier, Stefan', 'Aktiv', 'OBM', 'y'), ('Mayer, Lea', 'Aktiv', 'FM', ''), ('Moser, Luis', 'Kinder', '', ''),
          ('Pichler, Johannes', 'Aktiv', 'FM', ''), ('Reiter, Anna', 'Aktiv', 'OFM', 'y'), ('Schuster, Florian', 'Aktiv', 'LM', ''), ('Steiner, Emma', 'Jugend', '', ''),
          ('Wagner, Georg', 'Aktiv', 'HLM', ''), ('Weber, Martin', 'Aktiv', 'OLM', ''), ('Winkler, Sebastian', 'Aktiv', 'HFM', ''), ('Zeller, Paul', 'Jugend', '', '')]


def top(admin, v):
    nav = ['Inventur', 'Jugendfeuerwehr', 'Mitglieder', 'Dokumente', 'Admin'] if admin else ['Einsätze', 'Feuerwehr', 'Technik', 'Verein', 'Bürgerinfo', 'Kontakt']
    links = ''.join(f'<a href="#" class="{"has" if admin or n in ("Feuerwehr", "Technik", "Verein") else ""}{" on" if n == "Mitglieder" else ""}">{n}</a>' for n in nav)
    right = '<svg class="moon" viewBox="0 0 24 24"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg><span class="avatar">K</span><span>kommandant@example.com</span>' if admin else '<svg class="moon" viewBox="0 0 24 24"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>'
    sub = '<small>FIREWARE</small>' if admin else ''
    return f'<header class="top"><div class="wrap"><a class="brand" href="#"><b class="cond">FF Mariakirchen</b>{sub}</a><nav class="nav">{links}</nav><div class="right">{right}</div></div></header>'


def footer():
    return ('<footer><div class="wrap"><span>Feuerwehr Mariakirchen · Kreuzstraße 1 · 94424 Mariakirchen</span>'
            '<a href="#">info@ff-mariakirchen.de</a><a href="#">Instagram</a><a href="#">Impressum</a><a href="#">Datenschutz</a><a href="#">Anmelden</a></div></footer>')


INTRO = 'Wir sind die Freiwillige Feuerwehr von Mariakirchen im niederbayerischen Kollbachtal. Bei uns rücken Ehrenamtliche aus, wenn es brennt oder jemand technische Hilfe braucht. Als Verein sind wir fest im Dorfleben verankert.'


def start(v):
    if v == 'a':
        body = (f'<main class="wrap"><section class="hero"><div><h1 class="cond">Freiwillige Feuerwehr<br>Mariakirchen</h1><p>{INTRO}</p>'
                f'<a class="btn" href="#">Unsere Fahrzeuge</a></div><img src="{PHOTO}" alt=""></section>'
                '<div class="facts"><span><b>1876</b>gegründet</span><span><b>Notruf 112</b>rund um die Uhr</span><span><b>Kollbachtal</b>Landkreis Rottal-Inn</span></div></main>')
    elif v == 'b':
        body = (f'<div class="strip"><div class="wrap"><h1 class="cond">Freiwillige Feuerwehr Mariakirchen</h1><p>Seit 1876 im Dienst der Gemeinschaft.</p></div></div>'
                f'<main class="wrap intro"><p>{INTRO}</p><dl><dt>Notruf</dt><dd>112</dd><dt>Gerätehaus</dt><dd>Kreuzstraße 1</dd><dt>Gegründet</dt><dd>1876</dd></dl></main>')
    else:
        body = (f'<main class="wrap"><section class="hero"><div><h1 class="cond">Freiwillige Feuerwehr<br><span>Mariakirchen</span></h1><p>{INTRO}</p></div>'
                f'<img src="{PHOTO}" alt=""></section><div class="links"><span>Seit 1876 im Dienst der Gemeinschaft</span><a href="#">Unsere Fahrzeuge</a><a href="#">Mitmachen</a></div></main>')
    return page(f'Variante {v.upper()} – Startseite', CSS[v].replace('%PHOTO%', PHOTO).replace('%BIG%', BIG), top(False, v) + body + footer())


def kartei(v):
    rows = ''.join(f'<tr class="{"on" if n == "Huber, Konrad" else ""}"><td>{"<i class=\"dot " + f + "\"></i>" if f else ""}{n}</td><td class="dim">{d}</td><td class="dim">{r}</td></tr>' for n, d, r, f in PEOPLE)
    filters = ''.join(f'<a href="#" class="{"on" if i == 0 else ""}{" sep" if lbl == "Ehemalige" else ""}"><span>{lbl}</span><small>{c}</small></a>'
                      for i, (lbl, c) in enumerate([('Alle', 33), ('Aktive', 18), ('Jugend', 5), ('Kinder', 2), ('Vereinsmitglieder', 27), ('Fördernde', 5), ('Ehrenmitglieder', 2), ('Ehemalige', 1)]))
    sheet = ('<div class="sheet"><h2>Konrad Huber</h2><nav class="tabs"><a href="#">Stammdaten</a><a href="#">Verein</a><a href="#" class="on">Dienst</a><a href="#">Dokumente</a></nav>'
             '<dl class="kv"><dt>Abteilung</dt><dd>Aktiver Dienst</dd><dt>Dienstgrad</dt><dd>Hauptbrandmeister</dd><dt>Im Dienst seit</dt><dd>21.11.1992 (34 Jahre)</dd><dt>Führerschein</dt><dd>B, BE, C</dd></dl>'
             '<h3>Atemschutz</h3><ul class="mini"><li><span>G 26.3</span><span>gültig bis 30.11.2027</span></li><li><span>Belastungsübung</span><span>gültig bis 02.09.2027</span></li><li class="bad"><span>Unterweisung</span><span>fehlt</span></li></ul>'
             '<h3>Lehrgänge <a href="#">+ Hinzufügen</a></h3><ul class="mini"><li><span>Leiter einer Feuerwehr</span><span>1999 · SFS Geretsried</span></li><li><span>Zugführer</span><span>1998 · SFS Geretsried</span></li><li><span>Gruppenführer</span><span>1997 · SFS Würzburg</span></li><li><span>9 ältere</span><span></span></li></ul>'
             '<h3>Ausrüstung <a href="#">+ Ausgeben</a></h3><ul class="mini"><li><span>Funkmeldeempfänger Nr. 1</span><span>XPJA2E2C</span></li><li><span>Schlüssel Gerätehaus Nr. 1</span><span>K7MX2QPA</span></li></ul></div>')
    h1 = {'a': '22px', 'b': '22px', 'c': '20px'}[v]
    off = {'a': 136, 'b': 134, 'c': 128}[v]
    body = (top(True, v) + '<main class="wrap"><div class="page-head"><h1 class="cond">Mitglieder</h1><nav class="tools"><a href="#">+ Neue Person</a><a href="#">Bearbeiten</a><a href="#">Export</a></nav>'
            f'<span class="find">Person suchen …</span></div><div class="explorer"><nav class="pane filters">{filters}</nav>'
            f'<div class="pane list"><table><thead><tr><th>Name</th><th>Abteilung</th><th>DG</th></tr></thead><tbody>{rows}</tbody></table></div><div class="pane">{sheet}</div></div></main>')
    return page(f'Variante {v.upper()} – FIREWARE Kartei', CSS[v].replace('%PHOTO%', PHOTO).replace('%BIG%', BIG) + ADMIN.replace('%H1%', h1).replace('%OFF%', str(off)), body)


def page(title, css, body):
    return f'<!doctype html>\n<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{title}</title><style>{BASE}{css}</style></head><body>{body}</body></html>\n'


def overview():
    items = ''.join(f'<li><b>Variante {v.upper()} – {name}</b> <span>{text}</span> <a href="{v}-start.html">Startseite</a> · <a href="{v}-kartei.html">FIREWARE Kartei</a></li>' for v, (name, text) in VARIANTS.items())
    return page('Designentwürfe', ':root{--bg:#fff;--fg:#191e28;--line:#e3e5e8}li{margin:8px 0}span{color:#6b7280}',
                f'<main class="wrap" style="padding:30px 24px"><h1 class="cond" style="font-size:30px;margin-bottom:12px">Designentwürfe FF Mariakirchen</h1><ul>{items}</ul></main>')


for v in VARIANTS:
    (HERE / f'{v}-start.html').write_text(start(v))
    (HERE / f'{v}-kartei.html').write_text(kartei(v))
(HERE / 'index.html').write_text(overview())
print('geschrieben:', sorted(p.name for p in HERE.glob('*.html')))
