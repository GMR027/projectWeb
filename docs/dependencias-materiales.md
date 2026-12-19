# Dependencias de materiales

_Se lee solo al tocar `classes/DependenciasMateriales.php`, `/materiales/dependencias` o el Programador._

## Qué resuelve

Un material puede necesitar que **otros materiales** estén disponibles antes de usarse o instalarse.
La relación es **muchos a muchos**: un material puede requerir varios y ser requerido por varios.

Ejemplos:

```
Caja ─┐
Base ─┼──► Cámara bullet
Cámara┘

Soportería → Cable
Muro → Pintura
```

Se combina con `actividad_materiales`:

- `actividad_materiales` = qué materiales necesita cada actividad y su **rol** (`instala` o `consume`).
- `material_dependencias` = qué material requiere que otros estén **entregados** o **instalados**.

## Modelo

- `proyectos.modo_dependencias_materiales`: `apagado | informativo | automatico`.
- `material_dependencias`: `proyecto_id`, `predecesor_id`, `sucesor_id`, `requisito`
  (`entrega | instalacion`), `retraso` (días hábiles) y `nota`.
- `material_dependencias_cambios`: foto de fechas para **deshacer** una reprogramación.
- `actividad_materiales.rol`: `instala` (por defecto) o `consume`.
- Migración: `database/migracion_dependencias_materiales.sql`. En el clúster,
  `database/aplicar_migraciones_cluster.sh` agrega las columnas con `col` y aplica
  `database/migracion_dependencias_materiales_tablas.sql` (solo tablas, idempotente).

## Cálculo

`DependenciasMateriales::calcular()` es puro y tiene pruebas en `tests/run.php`:

```
disponibilidad(material, entrega) =
    max(entrega propia, disponibilidad(prerrequisito, su requisito) + retraso)

disponibilidad(material, instalación) =
    max(instalación propia, disponibilidad(material, entrega))
```

- La **instalación** de un material es la primera actividad que lo instala (`MIN(fecha_fin)` con
  `rol = instala`); si no hay ninguna que lo instale, se usa la primera que lo consume y, si tampoco,
  su entrega.
- Si la **misma actividad** instala el material prerrequisito y el dependiente, el enlace de
  instalación no se puede resolver dentro de ella: la actividad se marca como bloqueada y se pide
  cambiar el requisito a «entregado» o separar la instalación.
- Si un prerrequisito no tiene fecha, el material queda **bloqueado** y no se inventa una fecha.
- Una actividad puede empezar cuando **todos** sus materiales tienen disponibilidad. El piso es el
  máximo de ellos; si alguno está bloqueado, la actividad se reporta como bloqueada.
- Los ciclos se detectan con Kahn/DFS y se rechazan al guardar.

## Pantalla

`/materiales/dependencias` (permiso heredado de `/materiales`, pestaña dentro del Catálogo). El
rediseño con referencias de Stitch se detalla en `docs/rediseno-dependencias-materiales.md`.

- Modos apagado/informativo/automático en un control segmentado con su descripción.
- KPIs en franja: relaciones y materiales bloqueados filtran la vista; actividades bloqueadas y
  atrasadas abren la vista previa de reprogramación (editores); días de atraso.
- Vista **Cadenas**: un **carril por cadena** (componente conectado), niveles dentro del carril,
  líneas SVG ortogonales con flecha y etiqueta de requisito/retraso, tarjetas con los nombres de lo
  que necesitan y de lo que los necesita, resaltado de la cadena completa al pasar el cursor y
  **Aislar cadena**. El mapa tiene ventana con **zoom y paneo** como el Editor: rueda/pellizco
  hacia el cursor, arrastre del fondo, `Espacio` + arrastrar o botón central, doble toque y
  controles «− / % / + / Ajustar».
- **Claridad en mapas densos:** las tarjetas se ordenan por sus vecinos (baricentro) para reducir
  cruces; en cadenas grandes se reparten en **columnas equilibradas** moviendo los materiales con
  holgura hacia la derecha (respetando siempre el orden de dependencias) para aprovechar el ancho
  disponible. La densidad **Automática** elige **Cómodo**, **Compacto** o **Nodos** según la
  cantidad de materiales: Nodos oculta foto y metadatos secundarios, achica columnas y pasillos y
  deja nombre, estado, fecha y **grados de conexión** (`← N` necesita antes / `N →` lo necesitan),
  conservando la **miniatura de la foto** del material para identificarlo; el panel «Ruta del
  material» muestra también miniaturas en los chips «Necesita antes» / «Después» y en «Este
  material», además de la cabecera y el listado de relaciones. **Ancho** ajusta el
  mapa al ancho de la ventana (llenando el espacio horizontal y permitiendo desplazarse en
  vertical) y **Todo** encuadra el mapa completo.
- **Líneas legibles:** las relaciones salen de puertos (punto de color en la tarjeta origen)
  distribuidos, usan corredores por pasillo y un corredor superior para las que saltan columnas;
  las rutas largas **reutilizan pistas** si no comparten pasillo, así el corredor superior crece
  solo lo necesario. Los contornos se dibujan en una capa separada de los trazos para que ningún
  borde tape otra relación; línea continua para requisito entregado y discontinua para instalado.
  En reposo las líneas son tenues para que destaquen las tarjetas; al pasar el cursor por una
  relación o seleccionar un material, sus conexiones se dibujan **encima del resto** en una capa
  activa con trazo animado que marca la dirección, puertos más visibles y el resto se atenúa. Cada
  relación conserva un **color propio**, mientras que el estado del material (Disponible, Llega
  tarde, Bloqueado, etc.) se muestra dentro de la tarjeta. Las etiquetas tienen modo **Automático
  / Todas / Al foco / Ocultas** y anticolisión.
- **Ocultar materiales (select «Ocultar»):** con un material seleccionado permite ocultar del mapa
  los materiales **fuera del foco** (según el modo de Foco), los **dependientes** del material
  (hacia adelante) o los **no seleccionados y dependientes** (`Solo material y dependencias`, deja
  visible el material y todos sus prerrequisitos). Las tarjetas, columnas vacías, carriles vacíos,
  líneas y etiquetas se recalculan para la nueva red visible y la vista se reencuadra; la opción se
  recuerda en `localStorage` (`md-ocultar`). En «Solo material y dependencias» los materiales
  visibles no se atenúan por el foco para poder leer toda la red.
- **Foco y densidad:** al seleccionar o pasar el cursor por un material se puede enfocar su
  **vecindario directo**, la **ruta completa**, solo lo que necesita, solo lo que depende de él o
  toda la cadena; las tarjetas tienen modo **Cómodo / Compacto / Nodos**. El material seleccionado
  se destaca más y las cadenas y materiales no conectados se atenúan. Los materiales sin relaciones
  van en una sección plegable aparte. En móvil las cadenas se muestran en pasos verticales
  (también con botón para aislar).
- **Exportar PDF** (cabecera; visible si `puede_descargar()`, bloqueado en demo): `GET
  /materiales/dependencias/exportar` genera un reporte tabloide horizontal con portada/KPIs e
  índice de **materiales finales (punto B)**. Por cada red de materiales finales (hojas del grafo
  que comparten exactamente los mismos prerrequisitos) dibuja una hoja de trazabilidad: los
  prerrequisitos a la izquierda y el/los materiales finales a la derecha, con flechas de
  prerrequisito→dependiente, la **ruta principal más larga resaltada en naranja**, nodos de la
  ruta con fondo tenue y el objetivo con borde naranja. Al pie de la hoja se lee la ruta principal
  completa (`A → B → … → punto B`); los objetivos que comparten red se agrupan en la misma hoja.
  Cierra con anexos de materiales sin conexiones y tabla de relaciones (prerrequisito, dependiente,
  requisito, retraso y nota). Respeta filtros (`q`, `esp`, `estado`, `solo`) y cadena aislada
  (`aislar_material`); nombre con `generar_nombre_archivo()` y marca del proyecto.
  Los nodos del mapa, el índice y los materiales sin conexiones muestran la **foto del material**
  (miniatura JPEG en base64 con caché) para identificarlos visualmente. Las hojas siguen el estilo
  del mapa web: tarjetas redondeadas con fondo y borde por estado, foto, referencia, grados
  `← N` / `N →`, píldora de estado con punto, fecha y **halo en el material objetivo**; cada
  relación usa su **color propio** con línea discontinua, contorno blanco, punto de origen, flecha
  y **etiqueta tipo píldora** (`Entregado` / `Instalado` y retraso) colocada con anticolisión
  (en redes densas se priorizan ruta principal y conexiones directas al objetivo; el anexo lista
  todas).
  Implementación: `Classes\Exportadores\DependenciasMaterialesPdfExporter` +
  `views/exportar/pdf-dependencias-materiales.php`; `DependenciasMateriales::mapa()` /
  `estadoMaterial()` en servidor y pruebas puras en `tests/run.php`.
- **Exportar solo el material seleccionado**: el botón **Exportar PDF** es un menú con dos
  opciones: reporte completo o **solo el material seleccionado + sus dependencias**
  (`enfocar_material=<id>`). El mapa envía una instantánea compacta de su **vista actual**
  (`vista_mapa`: columnas visibles, orden de tarjetas, `ocultar` y `foco_modo`), de modo que el PDF
  reproduce exactamente la pantalla: mismas columnas/etiquetas (`Columna N` o `Nivel N`), mismos
  materiales visibles, el material seleccionado con doble borde y halo y sus conexiones visibles
  (incluidos los dependientes visibles, como el NVR). Si se llama sin instantánea (por ejemplo
  desde un enlace antiguo), exporta el material con todos sus prerrequisitos. Las hojas de la
  vista actual muestran «Vista actual del mapa · Material seleccionado» y su foco/ocultar.
- **Título de cadena**: en cada carril y en la barra «Cadena seleccionada/aislada» hay un botón
  para **poner o editar un título** (solo editores). Se guarda en
  `material_dependencia_cadenas` (`database/migracion_dependencias_cadenas.sql`) con clave
  `sha1` de los ids ordenados de la cadena; se muestra en el mapa, en el panel de cadena y en el
  reporte PDF (portada y cabecera de la hoja). Si la composición de la cadena cambia, el título
  deja de aplicar y vuelve el resumen automático. `POST /api/materiales/dependencias/titulo`.
- **Centro de Exportación**: formato `dependencias` (`/exportar`), tarjeta propia con filtros de
  especialidad, estado, búsqueda y «solo con relaciones», y opción en **Exportar todo** dentro de
  `07_Dependencias/`.
- Vista **Lista**: columnas «Necesita antes» y «Lo necesitan después» con chips clicables de nombres.
- Panel **Ruta del material**: bloque Antes → Este material → Después con chips, fechas
  (disponible desde, se necesita el con «N días tarde», instalado), secciones Necesita antes / Lo
  necesitan después con la regla explicada, quitar requisito, actividades que lo usan. En móvil es
  una hoja inferior.
- Modal de conexión con **selección múltiple** de prerrequisitos, requisito/retraso por cada uno,
  vista previa en frase y bloqueo de candidatos que crearían un ciclo. Modo conectar por pasos en
  el tablero.
- **Revisar y reprogramar** (vista previa, aplicar, deshacer).
- **Sugerir actividades**: relaciones nuevas entre actividades existentes y actividades nuevas para
  materiales que participan en una cadena y todavía no tienen actividad. Las cadenas de materiales
  nuevos se crean en orden topológico y cada actividad espera a sus prerrequisitos. Nada se guarda
  sin aceptar.

Archivos: `views/materiales/dependencias.php`, `public/vendor/dependencias-materiales.js`,
`src/scss/paginas/_dependencias-materiales.scss`, `controllers/MaterialDependenciasController.php`.

## Integraciones

- **Programador IA** (`classes/Programador.php`): agrega `disp` y `req` a cada material, usa la
  disponibilidad efectiva como piso de fecha y genera obstáculos de material.
- **Cruce de materiales** (`classes/CruceMateriales.php`): estado `bloqueado_requisito`.
- **Inconsistencias**: reglas `mat_requisito_sin_fecha` y `mat_requisito_tarde`.
- **Salud** y **Acciones rápidas**: actividades bloqueadas o atrasadas por materiales.
- **Propagación automática** tras cambiar fechas de actividades o marcar/desmarcar una entrega.
- **Plantillas de proyecto**: copia `material_dependencias` y el rol de `actividad_materiales`.
- **Respaldo**: la tabla se descubre sola por su FK a `proyectos`.

## Permisos

La ruta vive bajo `/materiales`, así que el visitante la ve si tiene habilitado el Catálogo de
materiales. Editar exige `puede_gestionar_proyecto()`.

## Subactividades (2026-11-13)
- `subactividad_materiales` guarda los materiales propios de cada subactividad (independientes de los de su actividad).
- La fecha de instalación del MSR es la más temprana entre actividades y subactividades; el cruce materiales-cronograma incluye las subactividades con su propio `sin_material`.
- `DependenciasMateriales::actividadesPorMaterial()` mezcla ambos nodos (la fila de una subactividad conserva el id de su actividad padre para las sugerencias).
