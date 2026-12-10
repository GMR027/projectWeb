# Piezas compartidas (reestructuración 2026-10)

Antes de agregar código nuevo, revisa si ya existe aquí. Cada pieza reemplazó copias que vivían en varios controladores, clases o editores.

## PHP

| Pieza | Para qué | Reemplazó |
|---|---|---|
| `json_respuesta($datos, $codigo)` (`includes/funciones.php`) | Responde JSON y termina | 29 `json()` privados en controladores |
| `marca_subactividad($visible = true)` (`includes/funciones.php`) | Marca de subactividad: flecha SVG incrustada que se ve igual en pantalla y en los PDF (Dompdf/Helvetica no tiene `↳`); con `false` no imprime nada | `↳` e iconos Font Awesome repetidos en Programa, Lookahead, Vplan, Calendario, Last Planner, Cambios, Líneas base e importación |
| `proyecto_api('admin'\|'gestionar'\|'ver')` | Proyecto de una API o 403 en JSON | `proyectoApi()` de 10 controladores (ya no queda ninguno privado) |
| `Classes\Pdf::generar/preparar/guardar` | Único lugar donde se arma Dompdf (fuente por defecto DejaVu Sans; el resto de opciones las pasa quien llama) | 18 `new Dompdf` |
| `Classes\ShellTools` | `disponible()`, `ejecutar()` (con tiempo y tamaño máximos), `correr()`, `unirPdf()`, `libreOffice()`, `pdfATexto()` | 5 revisiones de «¿está instalado?» y 6 `proc_open` |
| `Classes\AccesoDb` (trait) | `db()`, `filas()`, `esc()`, `corto()` para clases estáticas | copias privadas en 28 clases |
| `Archivo::guardarArchivoSubido/carpetaCreada/nombreGuardado/reemplazarContenido` | Guardar un archivo en la carpeta del proyecto | 3 flujos de guardado en el Archivo |
| `Classes\MarcasLienzo` | Validar marcas y PNG que llegan del editor y subir imágenes (Vplan «Editar marcas» y Editor) | `guardarMarcas`/`subirImagen` duplicados |
| `Classes\NotasApi` | Crear, editar y borrar notas de una lámina (Vplan) o de un gráfico (View360) | `VplanNotaController` y `View360Controller::nota*` |
| `enviar_descarga($datos, $mime, $nombre, $inline)` (`includes/funciones.php`) | Cabeceras de descarga de un archivo que ya está en memoria | bloques repetidos en Redactor, SheetFlow, Seguridad, Informes IA, Punch, Centro de IA y Programador |
| `Classes\HallazgosIA` + `Controllers\HallazgosIAController` | Corridas, listado, conteos y aceptar → aplicar / rechazar / reabrir → revertir (con Auditoria) de las herramientas con hallazgos. Cada hija pone tablas y textos en constantes (`TABLA_*`, `HERRAMIENTA`, `TXT_*`) y sus hooks (`esperadoDe`, `paramsValidos`, `ejecutarAccion`, `restaurarAccion`, `enriquecer`) | `Inconsistencias` y `AnalisisMateriales` (clases y controladores) |
| `TablaDeDocumento::deHoja()` | Lector de hojas de cálculo (csv, xls, xlsx, ods) | `Sheetflow::importar` tenía su copia |
| `Classes\Catalogo` + `/directorio` | Departamentos, categorías (Archivo, Punch, Evidencias) y su renombrado en todas las herramientas; ver `docs/directorio.md` | listas de departamento copiadas en Redactor, SheetFlow, Bitácora, Minutas y Personal |
| `pestanas_herramienta($grupo, $activa, $proyecto)` (`views/templates/herramientas-proyecto.php`) | Pestañas de las herramientas que comparten una entrada del menú | — |
| `Classes\Color` | Normaliza hex, calcula contraste WCAG (`tinta`, `ink`), oscurece y mezcla. Base de los colores de estado y de las exportaciones | matemática de color repetida en `TemaProyecto`, `Vplan` y `Sheetflow` |
| `Classes\ColoresEstado` | Paleta por proyecto de **avance** (`completada`, `en_proceso`, `no_iniciada`, `restriccion`; `atrasada` = restricción) y **salud** (`ok`, `aviso`, `critico`). Genera `--estado-*`/`--salud-*` (base, tinta sobre relleno e ink sobre superficie clara/oscura) | colores fijos dispersos en Lookahead, Programa, Línea de tiempo, Last Planner y exportaciones |
| `Classes\EstadoActividad` | Etiqueta, icono, clase y badge de un estado; conserva `status-*` para no romper vistas ni JS | arrays y `match` duplicados en Programa y la ficha de actividad |
| `src/scss/componentes/_avance.scss` | `.estado-badge`, `.estado-punto`, `.estado-barra` y modificadores; `Ajustes → Colores de avance` los previsualiza | — |

Notas:
- Una entrada del menú que agrupa herramientas lleva `['/otra-ruta']` como sexto elemento en `herramientas_proyecto()`; se ve si el visitante puede usar cualquiera de sus rutas.
- `Classes\Pdf` no cambia la fuente de quien no la fijaba: los que dependían del valor por defecto de Dompdf pasan `'defaultFont' => 'serif'`.

## JavaScript (`public/vendor/`)

| Archivo | Para qué |
|---|---|
| `kit-edicion.js` → `window.KitEdicion` | `historial({foto, aplica})` (deshacer/rehacer por fotos: `foto()` devuelve `{k, ...}`), `atajos({deshacer, rehacer, activo, antes})` (Ctrl+Z/Y/Mayús+Z), `avisoSalir({sucio, guardar, limpiar})`, `rasterizar(url, maxLado)`, `masCercano(valor, candidatos, umbral, ultimoGana)` (imán a guías), `renombrarEnLinea(elemento, {valor, max, clase, alTerminar})` (renombrar una fila con doble clic), `listaOrdenable(raiz, {item, clave, claseArrastrando, claseArriba, claseAbajo, alSoltar})` (reordenar filas arrastrando), y utilidades `esc`, `post`, `debounce`, `guardado/guarda` (localStorage). Cárgalo **antes** del motor (`vplan-diseno.js`, `vplan-editor.js`, `estampas-editor.js`). |
| `anotaciones.js` → `window.Anotaciones` | Motor de formas: dibujo, selección, tiradores, movimiento, escala, medidas, áreas, polígonos, volúmenes, imágenes y firmas. Cada herramienta pasa `{base, k, mPorPx, imagenes}` y conserva su propio estado. | Código de anotaciones de `comparador.js` (extraído a la pieza compartida) |
| `desktop/src/api.js` | `json()`, `pagina()`, `leer()` y `enviar()` (POST de formulario con CSRF) para hablar con Project Web con la sesión del admin | 9 copias de `json()` |
| `desktop/src/lotes.js` → `porLotes({rutaApi, textos, registrar, resultadoSiVacio, ...})` | Recorrido común de las herramientas de IA por lotes (`/contexto` → modelo → `/resultado`). Lo usan `inconsistencias.js`, `analisis-materiales.js` y `materiales-inteligentes.js` | 3 runners clonados |
| `notas.js` → `window.Notas.iniciar({campo, id, puedeEditar, notas, urlGuardar, urlEliminar})` | Lista de notas y modal; el modal sale de `views/templates/_notas-modal.php`. |
| `gestos-lienzo.js` → `window.GestosLienzo` | `montar(elemento, {zoomActual, min, max, excepto, alInicio, alMover, alFin, alDobleToque})`: pellizco, arrastre con dos dedos y doble toque para los lienzos que usan zoom de CSS (`vplan-zoom.js`), un stage de Konva (`vplan-editor.js`), la hoja del Redactor y la cuadrícula de SheetFlow. Un solo dedo no se intercepta; los controles (`input`, `button`, `a`…) tampoco. `esTactil()` centraliza `(pointer: coarse)`. |
| `hoja-inferior.js` → `window.HojaInferior` | `crear(id)` devuelve una hoja inferior reutilizable (`abrir({titulo, html\|nodo, acciones, posicion, alCerrar})`, `cerrar()`), con arrastre entre peek/media/completa, foco atrapado y `Esc`. Estilos en `componentes/_hoja-inferior.scss`. |
| `cinta-scroll.js` | Cinta de herramientas de una sola fila: oculta la barra de desplazamiento nativa (que agrandaba la cinta al cambiar de pestaña), desplaza en horizontal con la rueda del ratón y pone las clases `.cinta-desborda`, `.cinta-ini` y `.cinta-fin` para los degradados de `componentes/_tabs.scss`. | Redactor y SheetFlow |
| `capa-superior.js` → `window.CapaSuperior` | `actual()` devuelve `document.fullscreenElement` o `body`; `adoptar(nodo)` marca el flotante con `data-capa-flotante` y lo cuelga de la capa actual, y un `fullscreenchange` lo reubica. Sin él, en «Ampliar» (pantalla completa) las paletas, menús contextuales, hojas inferiores y docks que viven en `body` no se pintan. Lo usan `selector-color.js`, `hoja-inferior.js`, `vplan-editor.js`, `vplan-diseno.js`, el visor de Vplan y `confirmarModal` (`src/js/app.js`, para que el aviso de confirmación se vea en el modo enfoque del Redactor). |

El editor Konva (`vplan-editor.js`) conserva su propio historial por *commits* (`state.past/future`) porque cada lámina del Editor guarda el suyo.

**Lo que NO se comparte entre los motores, a propósito:** guías, reglas, zoom y panel de capas. El Konva trabaja en píxeles del dibujo con escala y desplazamiento propios (guías `{pos px, locked}`), el modo diseño en porcentaje de la hoja con zoom de CSS (guías `{pos %, bloqueada, nombre}`) y las estampas con zoom de CSS y scroll. Compartirlos exigiría adaptadores del tamaño del código que se quitaría, y los datos guardados tienen formatos distintos. Solo desaparecerían copias si los motores se funden (estampas dentro del Konva).

## SCSS (`src/scss/componentes/`)

Estilos que comparten varias herramientas (antes, copias en `src/scss/paginas/`). `app.scss` los carga **antes** de `paginas/`, así que cada herramienta puede ajustarlos encima. La excepción es `paginas/_ventanas.scss`, que se carga **al final** de cada vista porque afina los diálogos propios.

| Pieza | Clases | Para qué | Quién la usa |
|---|---|---|---|
| `_tabs.scss` | `.pestanas` (alias `.vp-pestanas`, `.ve-pestanas`, `.rd-pestanas`, `.sf-pestanas`) | Barra de pestañas de página; la activa se marca con `.activo`/`.activa` o `aria-selected` | Vplan, Editor de marcas, Redactor, SheetFlow |
| `_normativa-form.scss` | `.normativa-seccion`, `.norm-lista`, `.norm-vinculo`, `.norm-filas`, `.norm-fila`, `.norm-acciones` | Sección «Normativa y especificaciones» de los formularios: vínculos, propuestas, filas manuales y diseño móvil | Ficha de actividad, ficha de material y página de Normativa |
| `_workspace.scss` | `.page-header`, `.programa-header`, `.card`, `.card-titulo`, `.pestanas`, `.btn-primary`, `.herr-meta`/`.herr-chip` (+ acentos de cada herramienta) | Capa visual del «espacio de trabajo»: cabecera con icono y halo, superficies, pestañas y barras. Se activa con `body[data-vista]`, así que la usan **todas las herramientas** (las cabeceras de formulario, sin icono en el `h2`, quedan ligeras). Nació en Vplan, Editor, SheetFlow, Anotador y Archivo | Todas las herramientas de la app |
| `_paneles.scss` | `.pn-cab`, `.pn-cab-ico`, `.pn-cab-txt`, `.pn-cab-acc` | Cabecera de panel lateral (icono + título + acciones) | Vplan (modo diseño), Editor de marcas, Redactor («Páginas» y «Panel») |
| | `.pn-tabs` (alias `.ve-tabs`, `.rd-tabs`), `.pn-cont` | Pestañas del panel: píldoras de 2×2 con contador | ídem |
| | `.pn-busca` | Buscador con lupa (envuelve `input[type=search]` o `type=text`) | Vplan, Editor de marcas, Símbolos |
| | `.pn-chips`, `.pn-chip` (alias `.sim-chip`) | Filtros de categoría en píldora | Vplan, Símbolos |
| | `.pn-grid`, `.pn-ficha` | Rejilla de elementos insertables (icono + nombre + para qué sirve); la ficha se pulsa o se arrastra | Vplan |
| | `.pn-secc`, `.pn-tit` (alias `.vp-cap-tit`), `.pn-vacio` | Sección plegable (`[hidden]`), título de sección y estado vacío | Vplan |
| | `.pn-abrir` (`data-etq` = rótulo vertical) | Pestaña lateral que reabre un panel oculto | Vplan y Editor de marcas |
| `_hoja-inferior.scss` | `.hi`, `.hi-fondo`, `.hi-caja`, `.hi-asa`, `.hi-cab`, `.hi-cuerpo`, `.hi-acc` | Hoja inferior compartida (arrastre peek/media/completa, foco atrapado); combina con `.pn-*` dentro | Vplan y editor de marcas (paneles táctiles y ficha de tarea) |
| `paginas/_ventanas.scss` | `.ventana-cab`, `.ventana-icono`, `.ventana-cab-txt`, `.ventana-eyebrow`, `.ventana-cuerpo`, `.ventana-pie`, `.ventana-x`; refina `.modal-overlay`/`.modal-card` y todos los `dialog` | Capa común de ventanas: cabeceras, cuerpos con scroll, pies de acciones, foco, animación, fondo difuminado y hoja inferior en móvil. Se carga **al final** de cada vista (`css_paginas_de_vista()` añade `ventanas`), para poder afinar los diálogos propios de cada herramienta sin romperlos | Toda la app |

**Patrón de panel ocultable** (Vplan y Editor de marcas): la cabecera lleva un botón que esconde el panel, agrega una clase a la retícula (`vp-dis-fuera` en `.vp-dis-wrap` / `ve-sin-lateral` en `.ve-area`), muestra `.pn-abrir` y guarda la decisión en `localStorage` (`vp-dis-panel` / `ve-panel`); al elegir un elemento en la hoja el panel se reabre solo (`seleccionar()` en `vplan-diseno.js`).

**Panel con cabecera y pestañas pegajosas** (Vplan): cabecera + pestañas van dentro de `.pn-cab-bloque`, que es lo pegajoso; su **alto se mide con JS** y se publica en la variable `--pn-cab-alto` del panel, para que lo que va debajo (p. ej. la barra de búsqueda de «Insertar», `top: var(--pn-cab-alto)`) se detenga justo debajo y nunca se monte encima. **Las pestañas no llevan alto fijo**: si ocupan dos filas, la caja crece (con altura fija la segunda fila se salía y se montaba sobre el contenido).

`public/vendor/selector-color.js` → `window.VPColor.iniciar(raiz?)`: la **paleta de colores de la plataforma** para todos los `input[type=color]` (básicos, maestra Pantone, mis colores, gotero). Los paneles que se re-dibujan la llaman con su raíz (p. ej. `VPColor.iniciar(document.getElementById('vp-dis-campos'))`); los listeners globales se registran una sola vez.

## Espacio de trabajo de láminas (`Vplan` y `Editor`)

- **`views/lienzo/_cabecera.php`** (`$lz`): cabecera común de un lienzo — icono, título, subtítulo, chips (`herr-chip`) y acciones. Admite `titulo_html` (título con marcado, p. ej. el nombre editable del Editor) y acciones `['tipo' => 'html']` para formularios/botones propios. La usan `vplan/ver`, `graficos/ver` y `graficos/abrir`.
- **`public/vendor/lienzo-modos.js`** (`window.LienzoModos`): cambia **Ver · Acomodar · Dibujar** sin recargar. Los botones llevan `data-lz-modo`, los contenedores `data-lz-panel="ver acomodar"` (varios modos separados por espacio) y el `<body>` recibe `data-modo-lienzo`. Emite `vp:modo` para que cada motor re-mida su lienzo; `data-lz-url` actualiza la URL con `history.replaceState`. El servidor pinta el modo inicial (enlaces `?modo=` y sin JS siguen funcionando).
- **Regla de los motores:** los atajos globales del modo diseño y del editor Konva solo responden en su modo (`data-modo-lienzo`). Así los dos motores conviven en la misma página sin pisarse el `Ctrl+Z`, `Supr` ni las flechas. Las capas `.vp-ov` del modo diseño se ocultan fuera de `.vp-diseno`.
- **Rebanada «Planos y láminas»:** `pestanas_herramienta('planos', …)` reúne Vplan · Tablas adicionales · Gráficos · Símbolos en una sola barra (`views/vplan/_tabs.php`); el Editor y Símbolos la usan como cabecera cruzada.

## Estado vacío ilustrado y tour de guía rápida (2026-10-25)

- **`glosario($termino)`** (`includes/funciones.php`): el vocabulario interno (lámina, bloque, cajetín, estampa, simbología, recovery, SheetFlow, partida…) se define UNA vez y cualquier vista lo reusa con burbuja de ayuda y botón a su sección del manual. Compañero de `atributos_ayuda()`.
- **`estado_vacio()`** (`includes/funciones.php`, estilos `.estado-vacio` en `componentes/_estados.scss`): icono + título + texto + hasta dos acciones (y `$extra` para HTML propio, `$clase` para la variante `estado-vacio-sm`). Sustituye al «Aún no hay…» en gris; con `$puedeEditar` se le pasa la acción de crear. Lo usan Vplan (lista, gestor, tablas, hoja sin bloques), Editor y Símbolos. En la misma hoja están `.guia-tarjetas` (tarjetas de ayuda dentro de un modal).
- **`public/vendor/tour.js`** → `window.Tour`: guía paso a paso con spotlight. `Tour.registrar(id, { auto, pasos: [{ sel, titulo, texto, icono, alEntrar }] })`; se dispara solo la primera vez por usuario y herramienta (`localStorage «tour-<id>»`), con el botón `[data-tour="id"]` («Guía rápida») o con `?tour=1`. Un paso sin `sel` sale centrado; `alEntrar` abre pestañas/paneles antes de destacarlos. Estilos en `componentes/_tour.scss`. Registrados: `vplan-diseno` (ver.php), `editor-canvas` (lienzo, Vplan y Editor), `simbolos`, `redactor-lista`/`redactor-editor` y `sheetflow-lista`/`sheetflow-editor`.
- **Asistentes de creación** (`componentes/_asistentes.scss`): `.pasos` + `.paso-tab` (barra 1·2·3) y `.tamano-cards` + `.tamano-card` (tarjetas de tamaño con la proporción dibujada que sincronizan un `<select>` oculto). Los usan «Nueva lámina de Vplan» (3 pasos) y «Nuevo gráfico» del Editor.

## Pendiente de la reestructuración
- Guías, reglas, zoom y panel de capas siguen separados en los motores (ver arriba el porqué). El imán, el renombrado en línea y el reordenado ya son compartidos.
- Fusionar el editor de estampas dentro del Konva (hoy son pestañas hermanas bajo «Editor»).
- Base común para las acciones de `RedactorController` y `SheetflowController` (crear, abrir, duplicar, eliminar); hoy solo comparten `enviar_descarga()`.
- Un solo validador de SVG: `SvgSeguro::limpiar` *limpia* (símbolos) y `EscanerArchivos::svgSeguro` *rechaza* (Archivo). Unificarlos cambiaría qué SVG se aceptan.
- Los demás flujos de IA (Programador, Ensamblador, Ordenar) siguen con su propio aceptar/revertir; `CentroIA::aceptar/rechazar` solo despacha Inconsistencias y Análisis de materiales.
- Subidas de imágenes sueltas (`guardar_imagen_subida`, `Imagenes::*`, View360 `panorama`, materiales…) y las 5 formas de miniatura/base64 para PDF.
- Revisado y descartado: las tres consultas de «restricciones activas» (Lookahead, Planificador, Programador) devuelven datos distintos, no son un duplicado; Comparador y Líneas base, Plantillas y RedactorPlantillas, Ensamblador (IA) y Unir documentos (PDF) son herramientas distintas con nombres parecidos.
