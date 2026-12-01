"""Nimmt eine nahtlose Runde von scene.html als loop.mp4 + poster.jpg in assets/video/ auf,
mit `python3 record.py day` die Tag-Variante als loop-day.mp4 + poster-day.jpg.

Braucht: playwright (mit installiertem Chrome), pillow, numpy und ffmpeg
(im PATH oder ueber das Paket imageio-ffmpeg). Aufruf: python3 record.py
"""
import base64
import io
import pathlib
import shutil
import subprocess
import sys

import numpy as np
from PIL import Image
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
OUT = HERE.parents[1] / 'assets/video'
DAY = sys.argv[1:] == ['day']
SUFFIX = '-day' if DAY else ''
T, FPS, W, H = 63, 24, 640, 360  # T muss zu `const LOOP` in scene.html passen
FFMPEG = shutil.which('ffmpeg') or __import__('imageio_ffmpeg').get_ffmpeg_exe()
# Leichter Vor-Blur entfernt das Rauschen des Feuer-Shaders; die Seite legt ohnehin 15px Blur darueber
BLUR = 'gblur=sigma=2'


def small(png):
    return np.asarray(Image.open(io.BytesIO(png)).convert('RGB').resize((64, 36), Image.BOX), dtype=float)


with sync_playwright() as p:
    browser = p.chromium.launch(channel='chrome', headless=True, args=['--use-angle=metal', '--enable-gpu', '--ignore-gpu-blocklist'])
    page = browser.new_page(viewport={'width': W, 'height': H})
    page.on('pageerror', lambda e: print('PAGEERROR', e))
    page.goto((HERE / 'scene.html').as_uri() + '?record' + ('&day' if DAY else ''))
    page.wait_for_function('window.sceneReady === true', timeout=30000)

    enc = subprocess.Popen(
        [FFMPEG, '-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', str(FPS), '-c:v', 'png', '-i', '-',
         '-vf', BLUR, '-c:v', 'libx264', '-preset', 'slow', '-crf', '26', '-pix_fmt', 'yuv420p',
         '-movflags', '+faststart', '-an', str(OUT / f'loop{SUFFIX}.mp4')],
        stdin=subprocess.PIPE)
    n = T * FPS
    keep = {}
    for i in range(n):
        png = base64.b64decode(page.evaluate('t => window.renderFrame(t)', i / FPS).split(',', 1)[1])
        enc.stdin.write(png)
        if i in (0, 1, n - 1):
            keep[i] = png
        if i % 120 == 0:
            print(f'frame {i}/{n}')
    enc.stdin.close()
    assert enc.wait() == 0, 'ffmpeg failed'
    browser.close()

subprocess.run([FFMPEG, '-y', '-loglevel', 'error', '-f', 'image2pipe', '-c:v', 'png', '-i', '-', '-vf', BLUR,
                '-q:v', '4', str(OUT / f'poster{SUFFIX}.jpg')], input=keep[0], check=True)

assert Image.open(io.BytesIO(keep[0])).size == (W, H)
step = np.abs(small(keep[1]) - small(keep[0])).mean()
seam = np.abs(small(keep[0]) - small(keep[n - 1])).mean()
print(f'frame-to-frame diff {step:.3f}, loop seam diff {seam:.3f}')
assert seam < 3 * step + 0.5, 'loop is not seamless: last frame does not lead into the first'
print('ok', (OUT / f'loop{SUFFIX}.mp4').stat().st_size // 1024, 'KB')
