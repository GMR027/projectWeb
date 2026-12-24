# Estilos de las gráficas de Curvas

Las gráficas de `/curvas/ver`, `/curvas/s` y `/curvas/maestra` comparten un motor de presentación con cinco estilos visuales. El estilo **Clásico** es el valor por defecto de toda curva existente y reproduce el diseño original (web y exportaciones); los demás son mejoras opcionales que no cambian datos, cálculos ni endpoints.

## Estilos

| Estilo | Aspecto |
|---|---|
| `clasico` | Diseño original: barras grises, línea planeada roja, línea real punteada oscura y línea HOY azul. |
| `ejecutivo` | Barras redondeadas, áreas con degradado, trazos suaves y colores del tema del proyecto. |
| `tecnico` | Cuadrícula marcada, trazos rectos, cifras monoespaciadas y etiquetas de valores. |
| `alto-contraste` | Trazos y puntos más gruesos con colores de máxima legibilidad. |
| `compacto` | Versión ligera con tipografía y controles reducidos, pensada para pantallas pequeñas. |

El catálogo vive en `Classes\CurvasEstilo` y se replica en `public/vendor/curvas-graficas.js`.

## Persistencia

- `curvas.estilo_grafica` guarda el estilo de cada curva de productividad (se elige en el formulario de crear/editar).
- `proyectos.curva_s_estilo` y `proyectos.curva_maestra_estilo` guardan el estilo de la Curva S y de la Gráfica maestra.
- El selector de la barra de herramientas guarda al instante con `POST /api/curvas/estilo` (`proyecto`, `tipo=curva|curva_s|maestra`, `id` y `estilo`); requiere permiso de gestión del proyecto.
- Migración idempotente: `database/migracion_curvas_estilo.sql` (las columnas también están en `database/schema.sql`).

## Web

- `views/curvas/_grafica.php`: tarjeta común con cabecera, selector de estilo, KPIs, botón PNG, pantalla completa, leyenda y tooltip.
- `public/vendor/curvas-graficas.js`: construye los datasets/opciones de Chart.js, plugins propios (`curvasHoy` y `curvasEtiquetas`), tooltip HTML, leyenda en chips (agrupa plan+real por curva en la maestra) y descarga PNG.
- `src/scss/paginas/_curvas.scss`: estilos nuevos aislados con prefijo `.curvas-*`; la vista `curvas` está registrada en `css_paginas_de_vista()`.
- Los estilos nuevos leen las variables del tema (`--primary`, `--secondary`, `--text`, etc.) y se repintan al cambiar entre tema claro/oscuro. El estilo clásico conserva los colores fijos originales.

## Exportaciones

- `GraficaGd::curva()` y `GraficaGd::maestra()` aceptan `$estilo = 'clasico'`; los estilos nuevos cambian paleta, rejilla, grosores, marcadores y la línea HOY. El estilo clásico mantiene los mismos colores y trazos de siempre.
- `CurvaPdfExporter::armar()` pasa el estilo de la curva (o el del proyecto para la maestra), así que PDF, XLSX/ODS y «Exportar todo» lo respetan automáticamente.
- El estilo no se elige en el POST de exportación: manda el guardado en la curva o en el proyecto.

## Pruebas

- `php tests/run.php`: catálogo de estilos, migración, mapeo CSS, uso del motor compartido y generación de PNG con estilos distintos.
- `tests/integracion.php`: columnas y guardado de estilos en curva y proyecto.
- QA manual recomendada: estilo clásico idéntico, tema claro/oscuro, paletas de proyecto, anchos 320/360/390 px, edición de reales en `/curvas/ver` y exportación PDF/ODS.
