"""Convierte las capturas de laminas.mjs en lamina-<nombre>-{900,1600,2800}.webp. Uso: python3 laminas.py /ruta/con/png"""
import glob, os, sys
from concurrent.futures import ProcessPoolExecutor
from PIL import Image
SALIDA = os.path.join(os.path.dirname(os.path.abspath(__file__)), '../../public/build/img/landing/')
def convertir(f):
    im = Image.open(f).convert('RGB'); n = os.path.basename(f)[:-4]; r = []
    for w, q in ((900, 78), (1600, 80), (2800, 72)):
        p = f'{SALIDA}lamina-{n}-{w}.webp'
        im.resize((w, round(w * 1034 / 1600)), Image.LANCZOS).save(p, quality=q, method=5); r.append(os.path.getsize(p) // 1024)
    return n, r
if __name__ == '__main__':
    with ProcessPoolExecutor(4) as ex:
        for x in ex.map(convertir, sorted(glob.glob(sys.argv[1] + '/*.png'))): print(*x)
