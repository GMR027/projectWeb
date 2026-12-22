"""Convierte las capturas de capturas.mjs en los archivos de la landing. Uso: python3 capturas.py /ruta/temporal"""
import sys, pathlib
from PIL import Image
S = pathlib.Path(sys.argv[1]); D = pathlib.Path(__file__).resolve().parents[2] / 'public/build/img/landing'
ANCHOS = {'lineatiempo': (1920, 1200, 760)}
for v in ('programa', 'lineatiempo', 'vplan', 'lookahead', 'msr', 'curvas'):
    im = Image.open(S / f'{v}.png').convert('RGB')
    for w in ANCHOS.get(v, (1600, 960)):
        im.resize((w, round(im.height * w / im.width)), Image.LANCZOS).save(D / f'pw-{v}-{w}.webp', quality=82, method=6)
    im.resize((1200, round(im.height * 1200 / im.width)), Image.LANCZOS).save(D / f'pw-{v}.jpg', quality=80, optimize=True, progressive=True)
    print(v, im.size)
