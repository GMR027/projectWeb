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
  cada relación con su propio color para distinguirla y el estado del material indicado dentro de su
  tarjeta; muestran un tooltip con el texto completo
  (`Base → Cámara bullet · Instalado · +2 días hábiles · nota`). Clic en una etiqueta o línea
  selecciona el material dependiente.
- **Lectura de relaciones densas:** trazos tenues en reposo, puertos de origen, capas separadas de
  contornos/trazos y corredor superior con pistas reutilizadas solo cuando no se solapan. La
  relación bajo el cursor o las conexiones del material seleccionado se clonan en una **capa
  activa** encima del mapa con trazo animado direccional y atenúan el resto; así se puede seguir
  una ruta entre decenas de cruces.
- Las tarjetas muestran el estado con texto (no solo color), compra, entrega, fecha disponible y
  **los nombres** de lo que necesitan antes y de lo que los necesita después. En densidad Nodos
  (automática en cadenas de más de 30 materiales) se muestran como nodos compactos con nombre,
  estado, fecha y grados `← N` / `N →`, y las columnas y pasillos se estrechan para encuadrar la
  cadena completa con buena legibilidad.
- Al pasar el cursor por una tarjeta se resalta su vecindario/ruta y se atenúa el resto; la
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

### Exportar PDF y Centro de Exportación

- Botón **Exportar PDF** en la cabecera (solo con permiso de descarga). Enlaza a
  `/materiales/dependencias/exportar` con los filtros activos (`q`, `esp`, `estado`, `solo`) y la
  cadena aislada (por id de material) para exportar exactamente lo que se ve; sin filtros exporta
  todos los materiales.
- **Estilo visual del PDF**: replica la estética del mapa web — tarjetas redondeadas con foto,
  nombre, referencia, estado con punto, fecha y grados `← N` / `N →`; fondo/borde tintado según
  estado (verde disponible, ámbar llega tarde, rojo bloqueado, gris sin requisitos); objetivo con
  doble borde/halo; conectores discontinuos con color propio por relación, contorno blanco, puerto,
  flecha y etiqueta tipo píldora; ruta principal más gruesa; leyenda y anexo con punto de color.
- El PDF es tabloide horizontal y está orientado a **trazabilidad de punto A a punto B**: portada
  con KPIs, leyenda e índice de materiales finales (hojas del grafo, punto B) con su nivel, tamaño
  de red, relaciones, entradas directas y pasos de la ruta principal. Por cada red de materiales
  finales que comparten prerrequisitos se dibuja una hoja con los antecesores en columnas por
  nivel, el/los objetivos en la columna de nivel más alto con borde naranja, flechas
  prerrequisito→dependiente (gris para entregado, ámbar discontinuo para instalado), nodos de la
  ruta principal con fondo tenue y **ruta principal más larga en naranja**; al pie se escribe la
  secuencia completa `A → B → … → objetivo` (o la ruta común y el conjunto de objetivos cuando la
  red es compartida). Los nodos, el índice de materiales finales y los materiales sin conexiones
  muestran la foto de cada material (miniatura optimizada en caché) para identificarlos. Cierra con
  anexos de materiales sin conexiones y tabla de relaciones. Si una red no cabe en una lámina se
  indica y el anexo conserva las relaciones.
- El select **Ocultar** del tablero permite esconder materiales alrededor del seleccionado:
  `Fuera del foco`, `Dependientes` (los que dependen de él) o `Solo material y dependencias`
  (oculta los no seleccionados y dependientes, dejando el material y todos sus prerrequisitos).
  Al ocultar se recalculan columnas, carriles, líneas y etiquetas, y se reencuadra el mapa.
- El menú **Exportar PDF** permite el reporte completo o **solo el material seleccionado junto con
  sus dependencias**. En el segundo caso el navegador envía una instantánea de la vista actual
  (`vista_mapa`) con las columnas, el orden y los materiales visibles según filtros, **Ocultar** y
  **Foco**, de modo que el PDF coincide con la pantalla (incluidos los dependientes visibles); el
  material seleccionado se resalta con halo y las etiquetas/conectores conservan su color.
- Cada cadena se puede **titular** desde el carril o la barra de cadena seleccionada; el título se
  guarda por proyecto (clave de composición de la cadena) y aparece en el mapa, en la barra de
  selección y en el PDF (portada y cabecera de hoja).
- El Centro de Exportación incluye una tarjeta **Dependencias de materiales** (formato
  `dependencias`, filtros de especialidad/estado/búsqueda/solo con relaciones) y la opción en
  **Exportar todo** (`07_Dependencias/`).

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
