# ProjectWeb · Símbolos — pantallas de Stitch

Referencia visual generada en Google Stitch con el sistema **Vanguard CivilTech**
(`assets/08e5d71b701d41929b84bb24f111783d`).

- Proyecto: `projects/10306822723480938384` (**ProjectWeb · Símbolos y estampas**)
- Implementación: `views/simbolos/index.php` y `src/scss/paginas/_simbolos.scss`
  (con las variables del tema, sin pegar el HTML de Stitch ni usar Tailwind/CDN).

| Carpeta | Pantalla | Screen ID |
|---|---|---|
| `estampas/` | Símbolos · Estampas inteligentes (1440) | `e3c08736521241bfb8b8acdb99b35c3e` |
| `proyecto/` | Símbolos · Del proyecto (1440) | `ed273e6e88df481493082c5c41e34668` |

Cada carpeta incluye `screen.png`, `code.html` y `stitch.json`.

## Decisiones del rediseño

- Hero compacto con eyebrow, título, proyecto y acciones (importar, exportar, guía y Editor).
- Cuatro KPIs: símbolos propios, materiales del catálogo, predeterminados y estampas.
- Pestañas en píldora con contador, desplazables horizontalmente en pantallas chicas.
- Barra de búsqueda y categorías en tarjeta, con chips «Todas» y filtro activo en naranja.
- Tarjetas de símbolos con miniatura sobre fondo claro, badge de uso y acciones al pie.
- **Estampas inteligentes:** primero van **Mis estampas** (las guardadas en el proyecto, en
  tarjetas sólidas). Las **Plantillas de ejemplo** viven aparte, en un panel plegable con borde
  punteado, etiqueta «Ejemplo» en cada tarjeta y botón «Usar plantilla»; se abren por defecto
  solo cuando el proyecto aún no tiene estampas. Así no se confunden con las estampas propias.
- En **Simbologías**, las plantillas estándar se agrupan aparte («O empieza con una plantilla»)
  para distinguirlas de «Nueva simbología».
- Formularios de alta y edición de cajetines integrados en el lenguaje de paneles.
- Responsive: KPIs en 2 columnas, pestañas y chips con scroll horizontal, tarjetas a una columna.
