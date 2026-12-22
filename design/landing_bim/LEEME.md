# Modelo del centro de datos (landing y Vplan del demo)

Genera los renders propios de la landing y los planos de `database/demo_planos/`. No se carga en la web: solo se usan las imágenes.

- `modelo.js`: geometría. Cada pieza lleva `t` (0–1), el momento en que se monta.
- `escena.js`: `render({w,h,cam,T,capas,clip,modo})`, con sol, sombras, cortes y modo línea.
- `lamina.js`: ejes, cotas, niveles y rótulos. `vplan.js`: láminas y zonas de avance.
- `fotogramas.mjs`: cámara y los 21 pasos de la portada.

Para regenerar: `npm i three@0.170` y copia los planos `h1.jpg`…`h5.jpg` del teatro (enlaces en `docs/web-extras.md`) en esta carpeta, sírvela en `127.0.0.1:8123` y ejecuta `S=/ruta/temporal node planos.mjs`. `navegador.mjs` usa el Chromium de Playwright instalado. `node_modules` no se sube.
