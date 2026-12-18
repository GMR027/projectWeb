# Rediseño — Dependencias de materiales

La herramienta `/materiales/dependencias` funciona, pero costaba ver **qué material está
relacionado con cuál**: el tablero mezclaba cadenas distintas en las mismas columnas, las líneas
no decían el requisito ni el retraso y las tarjetas solo mostraban contadores. El rediseño se apoya
en Google Stitch y se implementó con las variables del tema de la aplicación, sin pegar el HTML
de Stitch.

## Diseño en Stitch

- **Proyecto**: `ProjectWeb · Materiales y compras` (`projects/10983077689359558577`).
- **Design system**: `Vanguard CivilTech` (`assets/08e5d71b701d41929b84bb24f111783d`).
- Pantallas (escritorio 1440 y móvil 390):
  - Mapa de cadenas por carriles: `e4b31b1b11b849bba3a4fc6a40b49310` → `design/materiales/dependencias/escritorio/`
  - Enfoque en una cadena: `c1ce4c9787564033a284e5c910d82b3e` → `design/materiales/dependencias/ruta/`
  - Modal Conectar materiales: `f6a19bffe64b46eab4ee66bdcb3de9b4` → `design/materiales/dependencias/modal/`
  - Cadenas en móvil: `dc66cabcf6a84190abb55ae8e686f474` → `design/materiales/dependencias/movil/`

Cada carpeta conserva `screen.png`, `code.html` y `stitch.json`. El HTML de Stitch es solo
referencia visual; la implementación vive en las vistas PHP, el JS y el SCSS de la herramienta y
respeta la paleta de cada proyecto, tema claro/oscuro y los tokens (`--primary`, `--surface`,
`--success`, `--warning`, `--danger`, etc.).

## Qué cambió

### Mapa de cadenas por carriles

- Cada **componente conectado** se dibuja como un **carril independiente** (`Cadena 1`, `Cadena 2`…)
  con su resumen (`Caja + Base → Cámara bullet`), especialidades y contadores de bloqueados/llegan
  justo. Los materiales **sin conexiones** van a una sección aparte, plegable (se abre sola si el
  filtro solo deja materiales sin conectar).
- Dentro del carril, los materiales se colocan por niveles (`Nivel 1`, `Nivel 2`…) de izquierda a
  derecha. Las líneas solo conectan tarjetas del mismo carril, así que dejan de cruzarse entre
  cadenas.
- Las líneas llevan **flecha y etiqueta** con el requisito y el retraso (`Entregado`, `Instalado +2 d`),
  se colorean según el estado del material dependiente y muestran un tooltip con el texto completo
  (`Base → Cámara bullet · Instalado · +2 días hábiles · nota`). Clic en una etiqueta o línea
  selecciona el material dependiente.
- Las tarjetas muestran el estado con texto (no solo color), compra, entrega, fecha disponible y
  **los nombres** de lo que necesitan antes y de lo que los necesita después.
- Al pasar el cursor por una tarjeta se resalta **toda su cadena** y se atenúa el resto; la
  cadena seleccionada queda resaltada con un fondo tenue en su carril.
- Barra de foco: **Aislar cadena** deja solo un carril en pantalla (`Ver todas las cadenas` para
  volver). También se puede aislar desde la cabecera de cada carril.
- Cabecera compacta: modo segmentado con una línea de descripción, KPIs en franja y barra de filtros
  con «Limpiar». Los KPIs de relaciones y materiales bloqueados funcionan como filtros; los de
  actividades abren la vista previa de reprogramación para quien puede editar.

### Panel «Ruta del material»

- Bloque visual **Necesita antes → Este material → Lo necesitan después** con chips clicables por
  material relacionado.
- Fechas claras: disponible desde, se necesita el (con «N días tarde» si llega después) e instalado.
- Las secciones se llaman **Necesita antes** y **Lo necesitan después** y explican la relación:
  «Debe estar instalado +2 d antes de usar este material» / «Necesita este material entregado en
  obra». Se conserva quitar requisito, agregar prerrequisito y editar material.
- En móvil el panel se abre como **hoja inferior** con fondo; se cierra con la X, el fondo o `Esc`.

### Lista

- Las columnas «Necesita antes» y «Lo necesitan después» muestran chips con los **nombres** de los
  materiales (dos y `+N`), con estado y tooltip de la regla. Clic en un chip selecciona ese material.

### Conectar materiales

- El botón activa el modo paso a paso con una **franja de instrucciones** (`Paso 1`: elige el
  prerrequisito; `Paso 2`: elige el material que lo necesita; el origen se resalta).
- El modal muestra la dirección («Este material necesita antes a…»), búsqueda, selección múltiple,
  requisito/retraso por fila, una **frase de vista previa** por relación y desactiva los candidatos
  que crearían un **ciclo** antes de guardar.
- Al cambiar de modo o cancelar con `Esc` se limpia el paso actual.

### Móvil (≤ 48rem)

- El mapa se convierte en **cadenas verticales** apiladas por pasos, con conectores que dicen qué
  material necesita antes a cuál y con qué requisito/retraso. Sin scroll horizontal de página.
- Las tarjetas abren la hoja inferior de la ruta del material. La vista Lista conserva su scroll
  interno de tabla.

## Archivos

| Archivo | Cambio |
|---|---|
| `views/materiales/dependencias.php` | Cabecera compacta, modo segmentado, KPIs, barra, lienzo con carriles/etiquetas/vacío, sección sin conexiones, panel y modal ajustados |
| `public/vendor/dependencias-materiales.js` | Cadenas y niveles por componente, mapa de líneas + etiquetas, foco/aislar, tarjetas con nombres, panel de ruta, lista con chips, modo conectar por pasos, modal con vista previa y detección de ciclos, vista móvil y hoja inferior |
| `src/scss/paginas/_dependencias-materiales.scss` | Rediseño completo con tokens del tema, líneas/etiquetas, panel, modales y responsive; conserva `.mat-rol`, toast y `body.modal-abierto` |
| `design/materiales/dependencias/*`, `design/materiales/README.md` | Referencias de Stitch |
| `docs/dependencias-materiales.md`, `docs/rediseno-dependencias-materiales.md` | Documentación de pantalla y del rediseño |
| `views/manual/_secciones.php` | Manual de la herramienta actualizado |

No hay cambios de esquema, rutas ni respuestas de API: todo sale de `DependenciasMateriales::datos()`.

## Pruebas

```bash
npx gulp
php tests/run.php
```

Probar con proyecto con varias cadenas y materiales sueltos, sin relaciones (onboarding y
«Conectar el primero»), modos apagado/informativo/automático, usuario solo lectura, conectar varios
y quitar, ciclo detectado, reprogramar/deshacer, sugerencias, filtros y KPIs accionables, tema
claro/oscuro y anchos 320/360/390/768/1440 px sin desbordes de página.
