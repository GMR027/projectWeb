# Personalización (Fase 4)

Migraciones: `database/migracion_personalizacion.sql` (tablas) y `database/migracion_personalizacion_columnas.sql` (columnas de `proyectos` y `usuarios`). Ambas están en `schema.sql` y en `aplicar_migraciones_cluster.sh`.

| # | Qué | Dónde |
|---|---|---|
| 4.1 | Diseño de columnas de Lookahead, Punch, Submittals, Bitácora y Reporte diario | `classes/ListaDiseno.php`, `views/listas/diseno.php`, `views/listas/_barra.php`, ruta `/lista/diseno` |
| 4.2 | Campos personalizados (filtro y agrupación) | `classes/CamposPersonalizados.php`, `views/campos/index.php`, `/campos`, `/api/campos/valor`, `src/js/campos.js` |
| 4.3 | Plantillas de proyecto completas | `classes/PlantillaProyecto.php`, `PlantillasProyectoController`, `/plantillas-proyecto`, select en `proyectos/crear` |
| 4.4 | Marca del cliente en los PDF | `classes/Marca.php`, `MarcaController`, `/marca`, opción `'marca' => $proyecto` de `Pdf::generar/preparar` |
| 4.5 | Inicio personalizable por usuario | `classes/InicioUsuario.php`, `DashboardController`, `views/dashboard/index.php`, `usuarios.inicio_json` |
Controlador de 4.1 y 4.2: `controllers/PersonalizacionController.php`.

## 4.1 Diseño de listas
- `ListaDiseno::HERRAMIENTAS` es el catálogo: `herramienta => [título, entidad de campos, ruta, ¿ordenable?, obligatorias, clave => [nombre, ¿se ve en móvil?]]`. Se guarda en `disenos_lista(proyecto_id, herramienta, columnas_json [{k,n}])`; sin fila = clásico + los campos personalizados de la herramienta (antes de «acciones»). Al crear o editar un campo, `CamposPersonalizados::guardar()` lo agrega al diseño guardado si faltaba; `sincronizarDisenos()` (botón «Aplicar a las listas» de `/campos` y `bin/reparar_campos.php`) repara los campos anteriores. Los campos personalizados se ven también en móvil.
- Las vistas hacen `foreach ($diseno['cols'] as $c) switch ($c['k'])` y un `default:` que pinta el campo personalizado con `CamposPersonalizados::celda()`. **Para agregar una columna a una lista:** súmala al catálogo y a su `switch`.
- Lookahead: la rejilla de semanas/días tiene encabezado propio y es fija; en `columnas_json` la marca `ListaDiseno::LOOKAHEAD_REJILLA` (`__rejilla`) indica dónde va. ID, Actividad, Limitaciones y los campos personalizados de actividad (`cp_<id>`) se ordenan alrededor (antes o después), en «Diseñar lookahead» o arrastrando los encabezados de la tabla (`POST /api/lookahead/columnas`). `% Comp` y `PTA` se muestran/ocultan/renombran pero siguen fijas dentro de la rejilla. `ListaDiseno::lookaheadPartes()` separa los bloques y lo usan la vista, `views/exportar/pdf-lookahead.php` y `LookaheadSheetExporter`. Un diseño guardado antiguo sin marca recibe la rejilla después de Actividad. Punch pinta cada pendiente como tarjeta: el diseño elige y ordena los datos de la línea.
- El programa conserva su propio diseño (`ProgramaColumnas`, `/programa/diseno`); admite claves `cp_<id>` además de las suyas.

## 4.2 Campos personalizados
- `campos_personalizados(proyecto_id, entidad actividad|punch|submittal|bitacora|reporte, nombre, tipo texto|numero|fecha|lista, opciones, color, orden)` y `campos_valores(campo_id, registro_id, valor)`. Máx. 12 por herramienta. Los valores huérfanos (registro borrado) no estorban: solo se leen por registro. `color` es el color del **título del campo** (encabezado), `#rrggbb` o vacío; migración `database/migracion_campos_color.sql`.
- En un diseño la columna es `cp_<id>`. Al borrar un campo se quita de todos los diseños (`ListaDiseno::quitarClave`).
- Filtro por URL: `cp[<id>]=valor` (`__vacio` = sin valor); agrupar: `agrupar=<id>`. `CamposPersonalizados::aplicar()` devuelve los registros filtrados y ordenados por grupo; al agrupar se desactiva el paginador (`pag_attr`). El programa y el Lookahead solo filtran (`coincide()`).
- Editar en la celda: `.cp-input` → POST `/api/campos/valor` (`proyecto_api('gestionar')`, comprueba que el registro sea del proyecto).
- Color del título del campo: `campos_personalizados.color` (`#rrggbb` normalizado con `Color::normalizar()`, vacío = sin color). Se elige en `/campos` con el selector de color de la paleta (`selector-color.js`) junto al nombre/tipo y la casilla «Sin color», y también en la ventana **Diseñar** de la lista (`/lista/diseno?herramienta=…`: `PersonalizacionController::diseno()` guarda `colores[campo_id]`/`sin_color[campo_id]` con `CamposPersonalizados::fijarColor()`). `CamposPersonalizados::estiloTitulo()` devuelve `style="background-color:#hex;color:<Color::tinta()>"` para pintar el fondo del encabezado: se aplica al `<th>` de la columna del campo en Programa, Lookahead, Submittals, Bitácora y Reporte diario, al título del chip en Punch, y a los encabezados de Programa y Lookahead en PDF/Excel/ODS. Sin color, el encabezado conserva el estilo de la tabla.
- En las fichas: los formularios de actividad, punch (alta rápida y detalle), submittal, bitácora y parte diario pintan los campos con `CamposPersonalizados::controlForm()` (`views/templates/campos-form.php`) con `name="cp[<id>]"`. Se validan con `normalizarValor()`/`desdePost()` y se guardan con `escribirValores()` después de crear el registro. El parte diario además los muestra en el detalle y en su PDF.
- `RespaldoProyecto` los respalda solos (llaves foráneas).

## 4.3 Plantillas de proyecto
- No confundir con `Classes\Plantillas` (tipo de obra). Se guardan en `plantillas_proyecto.datos` (JSON, versión 1) con `usuario_id`; `compartida = 1` (solo la pone el admin) las muestra a todo el que crea proyectos.
- Entra: configuración del proyecto (`CAMPOS_PROYECTO`), jornada, partidas, actividades (fechas como **días desde el inicio del proyecto**; el fin se recalcula con la jornada del proyecto nuevo; avance 0 / no iniciada / PTA 0), dependencias, campos personalizados y diseños (las claves `cp_` se reasignan), categorías y catálogos, tipos de permiso, estampas, config del Lookahead, tipo de obra y materiales (sin compras, fechas ni archivos).
- No entra: avance, reportes, bitácora, minutas, fotos, archivos, costos, RFI, restricciones, festivos (son de fechas concretas), submittals, MSR, líneas base.
- `aplicar()` solo a un proyecto **vacío** (sin partidas), en una transacción. Se usa al crear (`plantilla_id`) y desde `/plantillas-proyecto?proyecto=`.
- **Crear una plantilla sin proyecto de origen** (`/plantillas-proyecto`):
  - `PlantillaProyecto::desdeTipoObra($clave)` arma partidas, actividades y dependencias FS desde `Plantillas::CATALOGO`; las actividades van sin fecha y `aplicar()` las encadena con el calendario del proyecto nuevo (`encadenar: true`).
  - `Plantillas::detectarTexto($texto)` puntúa el texto de un documento con las mismas pistas de `identificar()`. El controlador `procesar()` extrae el texto (`Ensamblador::extraer`) y propone la plantilla del tipo detectado.
  - La vista muestra un **borrador editable** (nombre, duración, quitar actividades) guardado en `$_SESSION['pp_borrador']`; `guardarDatos()` valida y guarda (máx. 200 partidas / 2000 actividades).
  - La plantilla guarda `meta.fuente` (`tipo_obra` o `documento`) y `resumen_json.fuente` para mostrarlo en la lista.
- **Con IA (solo app de escritorio, admin):** el Ensamblador tiene el modo `plantilla`. Pide partidas, duraciones y materiales; el servidor encadena las actividades como dependencias FS (`secuencial`) y el escritorio ofrece **Guardar como plantilla** (`POST /api/ensamblador/plantilla`). No se piden fechas ni dependencias absolutas a la IA.
- `resumen_json` no necesita migración: las claves nuevas (`fuente`) son opcionales.

## 4.4 Marca
- `proyectos.marca_activa/nombre/logo/color/color2` y `marca_alcance_json` (migración `database/migracion_marca_alcance.sql`). `Pdf::preparar` recibe `'marca' => Proyecto` + `'marca_herramienta' => clave` y llama a `Marca::aplicar()` (banda con logo + CSS de títulos y `th`) o `Marca::aplicarSello()` para diseños propios. `Marca::aplicarHoja()` pinta pestaña, propiedades y encabezado/pie con logo en libros PhpSpreadsheet (`.xlsx/.ods`) sin mover filas ni tocar datos/fórmulas.
- **Alcance (`/marca`):** se eligen formatos (`pdf`, `hoja`) y herramientas (catálogo `Marca::HERRAMIENTAS` agrupado en `Marca::GRUPOS`). `marca_alcance_json` guarda las selecciones; `NULL` equivale al comportamiento histórico (solo PDF en las herramientas que ya lo usaban). `Marca::para()/permitida()` validan herramienta+formato, y todos los exportadores deben pasar `marca_herramienta`.
- Lo piden: Pdf (programa), Lookahead, Last Planner, Curva, MSR, Submittal, Minuta, Reportes, Bitácora, Punch, Informes, Seguridad, Riesgos, Subcontratos, Envíos, Calidad, Estimaciones, Presupuesto, Línea base, Línea de tiempo, Hallazgos, Materiales, Portafolio, Cierre, Historial, Programador y Auditoría. Los diseños propios (Vplan, Editor, Redactor, SheetFlow, Anotador) usan sello discreto. Los `.xlsx/.ods` lo aplican en todos sus exportadores y SheetFlow. Redactor DOCX/ODT, XML/POD y CSV no llevan marca.
- El logo se sube con `guardar_imagen_subida('marca_logo', 'logos')`; el respaldo del proyecto lo recoge por el nombre del archivo.

## 4.5 Inicio
- `usuarios.inicio_json = {bloques:[{k,on}], proyectos_n}`. Bloques en `InicioUsuario::BLOQUES`; sin configuración = resumen + proyectos. Para un bloque nuevo: constante + `case` en `views/dashboard/index.php` (+ datos en `InicioUsuario::datos()` si necesita consultas).

## Pruebas
Con copia de BD (AGENTS.md, punto 8) y `php tests/run.php` para las piezas sin BD.
