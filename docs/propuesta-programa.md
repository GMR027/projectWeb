# Propuesta de rediseño — Programa de obra

Rediseño de la página `/programa` y de sus ventanas modales. La propuesta visual se generó en
Google Stitch (proyecto **ProjectWeb · Programa de Obra V2**, `projects/3585367008641246780`)
y se implementó con las variables del tema de la aplicación, sin pegar el HTML de Stitch.

## Objetivo

Convertir la página en un **centro de control de obra**: que el avance, los riesgos, las
restricciones y los días restantes se lean de un vistazo, que la tabla WBS sea cómoda con
muchas actividades y que el Gantt y los formularios no obliguen a salir de la página.

## Decisiones de diseño

- **Hero compacto** con proyecto, chips de contexto, avance ponderado, fechas y CTA principal.
- **KPIs accionables**: actividades, en riesgo, restricciones activas, días hábiles restantes
  y bloqueos de punch/calidad. Cada tarjeta lleva al filtro o a la herramienta correspondiente.
- **Barra de mando fija**: búsqueda por código/nombre/responsable, chips de estatus, filtros
  avanzados con chips removibles y selector **Tabla · Gantt · Ambos**.
- **Tabla WBS jerárquica**: partidas colapsables, filas compactas, edición en línea de fechas y
  avance, acciones agrupadas, fila rápida «Agregar actividad» desplegable y columna de acciones
  fija a la derecha.
- **Cronograma semanal** con banda de meses, semana actual resaltada, etiquetas fijas, línea de
  «Hoy», barras clicables, dependencias y scroll propio. Ya no se oculta en móvil.
- **Móvil**: hero y KPIs en dos columnas, tabla compacta tipo tarjeta, acciones táctiles y
  modales de fechas en hoja inferior.
- **Modales**: alta/edición de actividad, partida y subactividad dentro de `/programa` con
  iframe y cierre por `postMessage`. El modal de actividad reúne las seis pestañas de la ficha
  completa (General, Materiales, Conceptos, Restricciones, Subactividades y Normativa), con las
  acciones de cada sección dentro del mismo iframe y un botón **Ventana completa** que maximiza
  el diálogo sin abrir otra pestaña; modal de fechas con duración en días hábiles y atajos;
  renombrar columna y confirmaciones con el lenguaje visual del resto de la app.
- **Accesibilidad**: foco visible, `aria-label` en acciones de icono, `prefers-reduced-motion`,
  contraste con las variables del tema y cierre con `Escape`.
- **Sin cambios de esquema**: los KPIs se calculan con las filas que ya prepara el Gantt.

## Archivos principales

| Archivo | Cambio |
|---|---|
| `classes/ProgramaResumen.php` | Nuevo: conteos, meses del Gantt y días hábiles restantes (funciones puras) |
| `classes/ProgramaFilas.php` | Búsqueda libre por código, nombre y responsable |
| `controllers/ProgramaController.php` | Resumen, `q`, `vista`, duración en días hábiles y guardado modal |
| `views/programa/index.php` + `_hero`, `_barra`, `_tabla`, `_gantt`, `_modales`, `_scripts` | Vista dividida en parciales |
| `views/programa/crear-actividad.php`, `editar-actividad.php`, `crear-partida.php`, `editar-partida.php`, `subactividad.php` | Formularios con secciones, pie fijo y modo modal |
| `views/layout-modal.php`, `views/layout.php` | Cierre de modales desde el iframe |
| `public/vendor/programa.js` | Búsqueda, vistas, colapso, modales, Gantt y avisos |
| `src/scss/paginas/_programa.scss` | Lenguaje visual completo del programa |
| `src/scss/componentes/_divisor.scss` | Formularios a pantalla completa dentro del modal |
| `tests/run.php` | Pruebas de búsqueda, resumen y meses |

## Cómo probar

```bash
npx gulp
cd public && php -S localhost:8000 router.php
php tests/run.php
php bin/idioma_cobertura.php
```

Abrir un proyecto con partidas y actividades, probar los filtros, la búsqueda, el cambio de
vista, contraer partidas, editar fechas/avance en línea, abrir una actividad en modal, el modal
de fechas en móvil y el tema claro/oscuro.

## Fase 2: suite de planeación

El mismo lenguaje visual se extendió a **Dependencias**, **Línea de tiempo activa**, **Línea de
balance (takt)** y **Vplan**, incluyendo sus ventanas, paneles y formularios.

- **Capa compartida** `src/scss/componentes/_suite.scss` (importada en `app-base.scss` y
  `app.scss`): hero compacto, KPIs, barra de herramientas, paneles, leyendas, estados vacíos,
  formularios y pestañas. Se activa con `body[data-vista^="dependencias|lineatiempo|balance|vplan"]`,
  porque las vistas agregan su sufijo (`dependencias-index`, `vplan-ver`…).
- **Dependencias** (`src/scss/paginas/_dependencias.scss`): modos como tarjetas compactas,
  KPIs, barra fija, diagrama e inspector con estado vacío, y modal de reprogramación.
- **Línea de tiempo** (`src/scss/paginas/_lineatiempo.scss`): KPIs, filtros compactos, leyenda
  en píldoras y etiquetas de dos líneas (código + duración / nombre) sin cambiar el motor de
  arrastre ni las llamadas a `/api/lineatiempo/fechas`.
- **Balance** (bloque `.balance-page` al final de `src/scss/paginas/_fase3.scss`): configuración
  en tarjetas, diagrama con leyenda por oficio, generador y tabla de cruces con desfase. La
  rejilla se adapta sola cuando el visitante solo ve una tarjeta.
- **Vplan** (bloque al final de `src/scss/paginas/_vplan.scss`): hub con guía/resumen, tarjetas
  de Vplan, galería de láminas en cuadrícula plana (el grupo ya se lee en cada tarjeta), espacio
  de trabajo con modos Ver · Acomodar · Dibujar, panel de diseño, materiales y formularios.
- **Sin cambios de rutas, permisos, selectores ni esquema.** La galería de Vplan sigue siendo
  la vista inicial y el reordenamiento por arrastre guarda el orden con la API existente.

Para revisar: `npx gulp`, abrir cada herramienta con un proyecto con datos y alternar tema
claro/oscuro, móvil, los modos de Vplan y los modales de Dependencias/notas/materiales.

## Fase 3: herramientas de campo y seguimiento

La misma capa visual se aplicó a **Calendario**, **Líneas base**, **Tipo de obra** (`/plantillas`),
**Reporte diario**, **Bitácora**, **Minutas**, **Evidencias**, **Seguridad**, **Punch list**,
**Calidad**, **RFI** y **Mapa de avance**.

- **Capa compartida** `src/scss/componentes/_suite.scss`: se amplió la lista de `body[data-vista^=…]`
  y se sumaron pestañas de herramienta (`.centro-ia-tabs`), chips de filtro (`.cb-chip`) y secciones
  plegables (`.suite-details`). El hero, los KPIs, paneles, leyendas, estados vacíos y formularios
  siguen saliendo de la misma hoja.
- **Hoja de página** `src/scss/paginas/_campo.scss` (se carga con `css_paginas_de_vista()` en las
  vistas mapeadas): rejilla del calendario, tarjetas de líneas base, ranking de tipo de obra,
  línea de tiempo de evidencias, tarjetas de permisos y punch, y detalles de mapa de avance.
- **Calendario**: KPIs de días hábiles, actividades y festivos; barra de mes con navegación y
  «Crear actividad»; panel del mes con leyenda de estados; tabla del mes y estado vacío.
- **Líneas base**: KPIs de fotos, actividades y fin programado; formulario de captura en panel;
  lista de líneas base y comparación con KPIs de desfase y Gantt base vs actual.
- **Tipo de obra**: identificación automática con barras de coincidencia, catálogo de tipos,
  secuencia de etapas, submittals, materiales críticos y base de partidas.
- **Reportes, bitácora, minutas y evidencias**: hero con contexto, KPIs, filtros en barra,
  paneles de lista y línea de tiempo de fotos con tarjetas legibles.
- **Seguridad, punch y calidad**: KPIs de riesgo con semáforo, pestañas, formularios plegables,
  tarjetas de permisos/pendientes y paneles de detenidas, liberaciones, ensayos y expedientes.
- **RFI y mapa de avance**: KPIs de vencidos y bloqueos, filtros por estado, paneles de solicitudes,
  capas por lámina y comparación planos vs programa.

**Sin cambios de rutas, permisos, selectores ni esquema.** Las vistas conservan sus formularios,
IDs, APIs y comportamiento; el cambio es de marcado y estilos. Para revisar: `npx gulp`, abrir cada
herramienta con un proyecto con datos y probar escritorio/móvil y tema claro/oscuro.


## Fase 4: Materiales y compras · Documentos y diseño

La misma capa visual se aplicó a **Materiales y compras** (MSR, Submittals, Catálogo de materiales,
Almacén, Dependencias de materiales) y a **Documentos y diseño** (Archivo, Visor, Editor, Redactor,
SheetFlow, View360, Ensamblador de documentos, Comparador, Anotador, Traductor, Normativa y sus
pantallas de detalle).

- **Capa compartida** `src/scss/componentes/_suite.scss`: se amplió la lista de `body[data-vista^=…]`
  a las 16 herramientas, se añadieron buscadores fluidos (`.suite-busca`) y estilos comunes para
  **ventanas modales con formulario** (`form.modal-card`) y diálogos nativos (`dialog.rd-dialogo`).
- **Hoja de página** `src/scss/paginas/_documentos.scss` (se carga con `css_paginas_de_vista()`):
  barra y resumen del MSR, tablas de Submittals y materiales, badges del Almacén, archivero y visor,
  grupos de documentos, galería del Editor, View360, listas del Ensamblador, paneles del Traductor
  y de Normativa, y detalles del Comparador/Anotador.
- **MSR**: hero con conteo de renglones, en revisión, aprobados y alertas; barra de filtros y
  acciones; tabla del reporte intacta (se sigue imprimiendo igual); lista de MSR con KPIs y panel.
- **Submittals**: KPIs por estatus, panel de paquetes con cambio de estatus en línea, ficha del
  paquete con materiales y láminas, y formulario en dos secciones.
- **Catálogo de materiales**: KPIs de compra y entrega, barra de búsqueda y filtros, tabla legible
  y formulario con secciones de datos, logística y normativa.
- **Almacén**: KPIs de existencias, mínimo, órdenes y valor; pestañas compartidas; formularios de
  salida, ajuste, recepción y orden dentro de paneles.
- **Dependencias de materiales**: hero con relaciones y bloqueos; el tablero, la lista, el panel y
  los modales conservan su comportamiento y ganan el lenguaje visual común.
- **Archivo y Visor**: KPIs de archivos, carpetas, categorías y pendientes; archivero con paneles
  y modales de carpeta alineados a la izquierda, y visor con barra de filtros a ancho completo.
- **Editor, Redactor y SheetFlow**: galería con KPIs y chips, listas por departamento como paneles,
  asistentes de creación y visores de documento/tabla con cabecera consistente.
- **View360 y Ensamblador**: KPIs de recorridos, documentos y ensambles; paneles de lista y
  formularios; el Ensamblador mejora el ancho de la columna de documentos y el ajuste de acciones.
- **Comparador y Anotador**: hero con conteo de comparaciones/anotaciones; paneles de fuentes,
  guardados y documentos; las herramientas de dibujo y los diálogos mantienen su comportamiento.
- **Traductor y Normativa**: paneles de traducción, KPIs de documentos/cláusulas/vínculos,
  carga de archivos, búsqueda unificada, resultados y tablas dentro de paneles.

**Sin cambios de rutas, permisos, selectores, APIs ni esquema.** Se conservan las interacciones
(estatus de submittals, filtros del MSR, pestañas del Almacén, modales de carpetas, guardado del
Comparador y Anotador). Para revisar: `npx gulp`, abrir cada herramienta con un proyecto con datos
y probar escritorio/móvil y tema claro/oscuro.


## Ventanas y diálogos: capa común

Se añadió `src/scss/paginas/_ventanas.scss`, cargada **al final** de cada vista porque
`css_paginas_de_vista()` agrega `ventanas` a todas las herramientas. Así puede afinar los
diálogos propios de cada página sin pelearse con sus estilos.

- **Estructura reutilizable**: `.ventana-cab` (icono, eyebrow, título, descripción y cierre),
  `.ventana-cuerpo` con scroll y `.ventana-pie` para acciones. Se usa en la confirmación global,
  el modal de dato, Archivo (carpetas), MSR (columna/partida), Calendario, notas de Vplan/View360
  y el asistente Por dónde empezar.
- **Modales superpuestos**: fondo con degradado y desenfoque, borde/radio/sombra comunes,
  cabeceras a sangre en `.bj-card`, animación de entrada y scroll interno controlado.
- **Diálogos nativos**: `margin:auto` (el reset global lo anulaba y algunos aparecían pegados
  arriba a la izquierda), `max-height`, borde/radio/sombra, `::backdrop` común, cabeceras con
  icono en chip, foco visible y pie de acciones con separador. Se conservan los tamaños y
  posiciones propios de Programa, Calendario, Comparador, Anotador, Redactor y Editor.
- **Móvil**: modales y diálogos se convierten en hoja inferior (ancho completo, esquinas
  superiores redondeadas, máximo 92 dvh), con las acciones apiladas y el contenido desplazable.
- **Formularios embebidos (`?modal=1`)**: `body.body-modal` gana ancho máximo y padding común
  para que el iframe de Programa/Calendario use mejor el alto disponible.
- **Cierre**: los botones `.ventana-x` y `[data-cerrar-dialogo]` cierran su `dialog` mediante un
  listener delegado en `src/js/app.js`.

**Sin cambios de rutas ni APIs.** Se conservan todos los `id`, `name` y selectores que usan los
JavaScript de cada herramienta.

## Ficha de actividad: alta y edición

La ficha de actividad se reorganizó para que la información se encuentre por grupos y no por una lista larga de secciones. La propuesta visual se generó en Google Stitch dentro del proyecto **ProjectWeb · Programa de Obra V2** (`projects/3585367008641246780`):

- **ProjectWeb · Editar Actividad ACT-03.02**: ficha completa de escritorio.
- **ProjectWeb · Modal Editar Actividad ACT-03.02**: edición rápida con pestañas.
- **ProjectWeb · Ficha de Actividad Móvil (ACT-03.02)**: versión móvil.

Se usó el sistema **Vanguard CivilTech** y se adaptó al tema de ProjectWeb: no se pega el HTML de Stitch ni se agregan campos que no existan en la base.

### Estructura

- **Página completa**: cabecera con identidad y acciones, resumen fijo (avance, inicio, fin, duración y restricciones activas), índice lateral agrupado y tarjetas.
  - **Edición**: Identificación · Programación y avance.
  - **Recursos**: Materiales · Conceptos.
  - **Control**: Restricciones de obra · Subactividades.
  - **Documentos**: Normativa y especificaciones.
- **Modal**: franja de contexto, pestañas **General · Materiales · Normativa** (Normativa solo administrador), cuerpo con scroll propio y pie fijo. Los conceptos, restricciones y subactividades no se editan aquí: se muestran como resumen con enlace a la ficha completa.
- **Alta**: la ficha completa muestra solo las secciones disponibles antes de guardar y, al crear, se queda en la ficha con el aviso «Actividad creada». La modal de alta sigue volviendo al Programa.
- **Nomenclatura**: el campo de la actividad se llama **Límite de fechas** para no confundirlo con las **Restricciones de obra** (RFI, material, permiso, etc.).
- **Secciones plegables**: conceptos, restricciones, subactividades y normativa se pliegan para no alargar la ficha; el índice y los contadores indican qué hay dentro. Subactividades se abre si la actividad ya tiene.

### Archivos

| Archivo | Cambio |
|---|---|
| `views/programa/crear-actividad.php`, `editar-actividad.php` | Vistas del alta/edición, completas y en modal |
| `views/programa/_actividad/*` | Parciales de contexto, cabecera, índice, campos generales, materiales, conceptos, restricciones, subactividades, normativa, pie y datos del JS |
| `views/programa/_materiales-actividad.php` | Título opcional y contadores sincronizados en índice, tarjeta y pestaña |
| `views/normativa/_seccion.php` | Título opcional, asociación al formulario principal y filas manuales fuera del formulario |
| `views/layout-modal.php` | Clase `body-modal-actividad` y altura completa del iframe |
| `src/scss/paginas/_actividad.scss` | Lenguaje visual de la ficha, índice, tarjetas, campos, pestañas y responsive |
| `src/js/actividad.js` | Pestañas, índice, scrollspy, hito, fin calculado, progreso, errores y cambios sin guardar |
| `controllers/ProgramaController.php` | Alta completa redirige a la ficha; restricciones vuelven a la ficha tras crear, resolver o eliminar |
| `tests/run.php` | Las comprobaciones de la vista leen también los parciales |

No hay cambios de esquema, rutas, permisos ni nombres de campos. El guardado, los endpoints de conceptos, materiales, restricciones y subactividades siguen siendo los mismos.

### Cómo probar

```bash
npx gulp
php tests/run.php
php bin/idioma_cobertura.php
cd public && php -S localhost:8000 router.php
```

Abrir una actividad desde el Programa y desde el Calendario; probar la modal, la página completa, el alta, los errores de validación, el código duplicado, materiales, conceptos, restricciones, subactividades, normativa, tema claro/oscuro, 320/360/390 px y el modo de menú `panel`.

## Contexto: no perder la fila ni la posición

Las actualizaciones del Programa (fechas, duración, avance, subactividades, dependencias, campos, alta rápida y modal de actividad/partida/subactividad) **ya no recargan la página**: guardan por AJAX y piden los fragmentos nuevos a `GET /api/programa/estado`, que reutiliza los mismos parciales y cálculos que la vista completa (hero, barra, tabla y Gantt). El JS reemplaza solo esas piezas, conserva el scroll de la página/tabla/Gantt y vuelve a aplicar el foco y el estado de partidas colapsadas. Si el refresco falla, cae al comportamiento anterior con recarga y memoria de posición.

- `public/vendor/programa.js` expone `window.prgRefrescar({foco, cambio, campo, flash})`; guarda el scroll, sustituye `#prg-hero`, `#prg-barra`, el `<tbody>` de `#prg-tabla` y la rejilla `#prg-gantt-grid`, actualiza `PRG.depFlechas`/`PRG.hoyCol`, redibuja dependencias y línea de «Hoy» y limpia `foco`/`cambio` de la URL con `history.replaceState`.
- El alta rápida (`/programa/actividades/rapida`) conserva el POST normal para quien no tiene JS y añade `POST /api/programa/actividad/rapida` con la misma validación (`guardarActividadRapida()`); después del alta se refrescan las filas sin navegar.
- La modal ya avisaba al padre con `postMessage` y un `destino` con `foco`; ahora el padre llama a `prgRefrescar()` en vez de navegar. La tabla y los formularios siguen funcionando sin JavaScript.
- La edición en línea de `src/js/app.js` usa delegación de eventos (`change` en `document`) para que las filas nuevas sigan editables, y la selección múltiple, el colapso de partidas, los botones de fechas y la barra **Estás en** también se delegan.
- Como respaldo, `public/vendor/programa.js` mantiene la memoria en `sessionStorage` de la fila (`aID`/`sID`), el campo activo y el scroll; se usa solo si hay que recargar. La memoria caduca a los 10 minutos.
- `views/programa/_contexto.php` pinta la barra **Estás en** debajo de los filtros con la partida, la actividad, el cambio realizado y las acciones **Ver fila**, **Abrir** y **Cerrar**. Si los filtros actuales ocultan la fila, avisa y ofrece **Mostrar**, que limpia búsqueda/filtros, activa la tabla y amplía el tramo si hace falta.
- Los formularios de actividad conservan un `volver` validado (`volver_programa_valido()`) con la URL filtrada de origen. Al guardar desde la ficha completa se regresa a esa URL con `foco` y `editado` (`programa_url_con_foco()`); la modal fusiona su destino con la URL actual para no perder `q`, `vista`, `sub`, filtros ni campos personalizados.
- Los enlaces de edición de la tabla y del Gantt llevan el `volver` actual; los de la ficha usan el mismo parámetro para Volver, Cancelar y Ver en Gantt.

No hay cambios de esquema. Las pruebas estáticas de `tests/run.php` cubren los helpers, la barra, el guardado de contexto y el `volver` de la ficha.

## Prioridad editable en la tabla

La columna **Prioridad** ya no es solo una insignia: en escritorio se convierte en un
selector compacto con las cuatro prioridades (`baja`, `media`, `alta`, `critica`) para
actividades y subactividades. El cambio se guarda por AJAX, pasa por el historial de cambios
y recarga con el mismo contexto de fila, scroll y foco descrito arriba.

- Actividades: `POST /api/programa/campo` (`campo=prioridad`).
- Subactividades: `POST /api/subactividad/actualizar-prioridad`.
- Validación central: `ProgramaColumnas::guardarCampo()` y
  `Actividad::PRIORIDADES`; `Subactividad::guardar()` registra el cambio de la hija.
- La columna se marca como tipo **Opción** en `ProgramaColumnas::COLUMNAS` para que
  «Diseñar programa» la describa correctamente.
