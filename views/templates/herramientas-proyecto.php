<?php
/**
 * Qué hace cada herramienta (texto de la burbuja de ayuda) y sección del manual donde se explica: ruta => [descripción, id de sección].
 * Las burbujas las dibuja src/js/ayuda.js a partir de los atributos data-ayuda y data-manual.
 */
function ayudas_herramientas(): array
{
    return [
        '/programa' => ['Tabla WBS con partidas y actividades, y su Gantt por semanas. Aquí se captura el avance y se calculan las fechas con el calendario del proyecto.', 'programa'],
        '/restricciones' => ['Control de restricciones de obra: tablero de activas y vencidas, lista con filtros, historial permanente (resueltas y eliminadas), recordatorios y reportes.', 'restricciones'],
        '/planificador' => ['Acomoda las actividades en el tiempo y simula escenarios antes de cambiar el programa.', 'planificador'],
        '/dependencias' => ['Relaciones entre actividades (FS, SS, FF, SF) con holguras y ruta crítica.', 'dependencias'],
        '/lineatiempo' => ['Gantt diario de todos los meses del proyecto, agrupado por partida y con lo que se está ejecutando a la vista: arrastra las barras para reprogramar, la rueda del ratón amplía o reduce y su botón central permite arrastrar el diagrama; se guarda al instante. Con «Grabar historial» guarda una captura inicial y registra cada movimiento con su motivo y su impacto; el botón Historial consulta la bitácora.', 'lineatiempo'],
        '/balance' => ['Línea de balance por frentes y oficios: takt, cruces entre oficios y generación de actividades repetidas por piso o tramo.', 'balance'],
        '/lookahead' => ['Vista de las próximas semanas para liberar restricciones y comprometer el trabajo. Incluye el Planificador en su segunda pestaña.', 'lookahead'],
        '/vplan' => ['Láminas libres de planeación visual: bloques, tablas, notas y programa en una hoja lista para imprimir.', 'vplan'],
        '/lastplanner' => ['Planeación semanal con post-its por actividad y medición de cumplimiento (PPC).', 'lastplanner'],
        '/recursos' => ['Personas y cuadrillas asignadas a las actividades, con su carga por semana y alerta de sobrecarga.', 'recursos'],
        '/plantillas-proyecto' => ['Guarda este proyecto como plantilla o carga una en un proyecto vacío.', 'personalizacion'],
        '/marca' => ['Logo y colores del cliente en la cabecera de los PDF de reportes.', 'personalizacion'],
        '/integraciones' => ['Telegram (avisos, avance y fotos desde el celular), clima automático, y tokens de la API REST y webhooks para conectar el proyecto con otras herramientas.', 'integraciones'],
        '/campos' => ['Tus propios datos por proyecto (Nivel, Frente, Torre…): columnas, filtros y agrupación en las listas.', 'personalizacion'],
        '/rfi' => ['Solicitudes de información: quién debe contestar, para cuándo y qué actividad bloquean mientras estén abiertas.', 'rfi'],
        '/costos' => ['Presupuesto por partida, costo real, estimaciones y valor ganado (CPI/SPI), ligados a la Curva S y a las órdenes de cambio.', 'costos'],
        '/conceptos' => ['Catálogo de conceptos del presupuesto: clave, descripción, unidad, cantidad y precio unitario; se reparten entre las actividades del programa.', 'costos'],
        '/compartir' => ['Enlaces de solo lectura sin crear usuario: una página temporal para el cliente y la suscripción de calendario .ics para el celular.', 'compartir'],
        '/calendario' => ['Calendario del proyecto: actividades por día, jornada semanal y festivos.', 'calendario'],
        '/reportes' => ['Parte diario de campo: personal y horas, equipo, materiales, avance, tiempos muertos, seguridad, fotos y firma en una sola pantalla; funciona en el celular y sin conexión.', 'reportes'],
        '/bitacora' => ['Registro cronológico de eventos, acuerdos y compromisos de la obra.', 'bitacora'],
        '/minutas' => ['Minutas de reunión con asistentes, acuerdos y responsables.', 'minutas'],
        '/evidencias' => ['Fotos de avance ligadas a cada actividad.', 'evidencias'],
        '/curvas' => ['Curvas de productividad: rendimiento real contra lo planeado por actividad.', 'curvas'],
        '/seguridad' => ['Permisos de trabajo, pláticas e inspecciones de seguridad.', 'seguridad'],
        '/punch' => ['Lista de pendientes y detalles por corregir antes de entregar la obra. Se puede insertar como tabla en Vplan, Redactor y Editor, eligiendo qué ver.', 'punch'],
        '/calidad' => ['Planes de inspección y pruebas por actividad, con sus puntos, resultados y no conformidades.', 'calidad'],
        '/riesgos' => ['Registro de riesgos de la obra: probabilidad, impacto, responsable, plan de acción y fecha compromiso; el riesgo alto marca la actividad «En riesgo».', 'riesgos'],
        '/equipo' => ['Horas, costo y mantenimiento de la maquinaria y el equipo de la obra.', 'equipo'],
        '/contratos' => ['Contratos, fianzas, seguros y licencias con sus fechas de vencimiento y aviso previo.', 'contratos'],
        '/subcontratos' => ['Subcontratos con alcance, monto, retención, anticipo, documentos obligatorios y estimaciones. Sin documentos vigentes no se autoriza el pago.', 'subcontratos'],
        '/cierre' => ['Lista de entrega-recepción: as-builts, garantías, manuales, pendientes y acta en PDF.', 'cierre'],
        '/mapa-avance' => ['Plano o gráfico coloreado según el avance de cada zona.', 'tipo-obra'],
        '/visor' => ['Mira los archivos del Archivo del proyecto (PDF, imágenes, hojas de cálculo…) sin salir de esta ventana.', 'visor'],
        '/msr' => ['Reporte de materiales (MSR): pedidos, fechas de requerimiento y estado de entrega.', 'msr'],
        '/cambios' => ['Órdenes de cambio: instalar, retirar o reubicar, con su efecto en el programa.', 'cambios'],
        '/lineas-base' => ['Fotos del programa para comparar lo planeado contra lo real.', 'lineas-base'],
        '/submittals' => ['Paquetes de submittals con sus materiales para aprobación.', 'submittals'],
        '/materiales' => ['Catálogo de materiales del proyecto con referencia, especialidad y cantidades.', 'materiales'],
        '/almacen' => ['Existencias, órdenes de compra con materiales, recepciones parciales y salidas a las actividades.', 'almacen'],
        '/materiales/dependencias' => ['Conecta qué material necesita que otros estén entregados o instalados antes de usarse. Un material puede requerir varios y sirve para programar o sugerir actividades.', 'dependencias-materiales'],
        '/plantillas' => ['Plantillas de partidas y actividades según el tipo de obra.', 'tipo-obra'],
        '/archivos' => ['Archivero del proyecto: planos, documentos y revisiones, con revisión antivirus. La pestaña «Visor» muestra los archivos sin salir de la ventana.', 'archivos'],
        '/datos-obra' => ['Fechas contractuales, responsables, cantidades y contactos de la obra.', 'datos-obra'],
        '/graficos' => ['Editor de gráficos y planos: dibuja, anota y enlaza zonas. La biblioteca de símbolos, estampas y cajetines está en su pestaña «Símbolos».', 'editor'],
        '/redactor' => ['Procesador de texto del proyecto: documentos con tablas e imágenes, exportables a DOCX, ODT y PDF.', 'redactor'],
        '/sheetflow' => ['Tablas con fórmulas; importa y exporta XLSX, CSV y PDF.', 'sheetflow'],
        '/simbolos' => ['Biblioteca de símbolos para usar en el Editor y el Vplan.', 'simbolos'],
        '/view360' => ['Gráficos interactivos con zonas que abren vistas 360 de la obra.', 'view360'],
        '/comparador' => ['Compara dos documentos del proyecto (Archivo, láminas de Vplan, gráficos del Editor, documentos del Redactor) o externos con deslizador, fundido o diferencias con tolerancia; agrega globos, textos, flechas, medidas con escala y nubes, revisa con hilos y punch/RFI, analiza páginas, guarda versiones y comparte un enlace de solo lectura.', 'comparador'],
        '/anotador' => ['Anota planos y documentos PDF sobre el propio documento: globos, textos, resaltados, formas, polígonos con áreas y volúmenes, imágenes, estampas inteligentes y firmas. Exporta el PDF anotado y finaliza la firma.', 'anotador'],
        '/ensamblador-documentos' => ['Une en un solo PDF documentos del Redactor y PDF del Archivo; el PDF se actualiza solo cuando cambian las fuentes.', 'ensamblador-documentos'],
        '/traductor' => ['Traduce español ↔ inglés un texto o un documento completo (PDF, Word, Excel, PowerPoint…).', 'traductor'],
        '/normativa' => ['Normas y especificaciones en PDF, ligadas a materiales y actividades.', 'normativa'],
        '/normativa/por-elemento' => ['Qué normativa aplica a cada material y actividad, con documento, sección y página.', 'normativa'],
        '/programador' => ['La IA propone partidas y actividades a partir de lo que describes; tú decides qué aceptar.', 'programador-ia'],
        '/inconsistencias' => ['Revisión de datos con IA: busca lo que no cuadra en el programa y en los materiales (pestañas Inconsistencias y Análisis de materiales) y propone correcciones.', 'inconsistencias'],
        '/analisis-materiales' => ['Analiza los materiales del proyecto con IA y sugiere ajustes.', 'analisis-materiales'],
        '/propuestas-ia' => ['Centro de IA: propuestas pendientes, informes, voz, chat y herramientas inteligentes.', 'centro-ia'],
        '/revisiones' => ['Estado de revisión (✅ ⚠ ❌) por herramienta del proyecto.', 'revisiones'],
        '/historial' => ['Todos los cambios hechos en el proyecto, con su fecha, qué cambió y en qué herramienta: ahí se aceptan o se cancelan.', 'historial'],
        '/directorio' => ['Un solo lugar para el personal, los departamentos, las categorías y las especialidades; las demás herramientas los ofrecen en sus listas.', 'directorio'],
        '/especialidades' => ['Etiquetas de especialidad (eléctrica, plomería…) para clasificar materiales.', 'materiales'],
        '/informes-ia' => ['Informes generados por la IA, listos para revisar y aplicar.', 'centro-ia'],
        '/grabaciones' => ['Grabaciones de reuniones y sus transcripciones.', 'centro-ia'],
        '/historial-cambios' => ['Historial de lo que la IA cambió y opción de deshacerlo.', 'centro-ia'],
        '/biblioteca-ia' => ['Biblioteca de consultas y resultados guardados de la IA.', 'centro-ia'],
        '/acciones' => ['Pendientes del proyecto reunidos en un solo lugar.', 'acciones'],
        '/seguimiento' => ['Pendientes y vencidos de la obra con responsable, posposición e historial: actividades atrasadas, restricciones, materiales con fechas vencidas, submittals, punch, RFI y cambios.', 'seguimiento'],
        '/proyectos/ver' => ['Semáforo con atrasos, restricciones, submittals, punch, cambios y permisos del proyecto, y el avance general. Cada indicador lleva a la herramienta donde se resuelve.', 'inicio'],
        '/ajustes' => ['Jornada semanal, festivos y configuración del proyecto.', 'ajustes'],
        '/exportar' => ['Exporta el programa a PDF, XML (MS Project) y otros formatos.', 'exportar'],
        '/proyectos' => ['Lista de los proyectos a los que tienes acceso.', 'inicio'],
        '/dashboard' => ['Inicio: resumen de los proyectos a los que tienes acceso y lo que necesita tu atención.', 'inicio'],
    ];
}

/**
 * Herramientas del proyecto agrupadas por categoría: fuente única del menú lateral y de la barra de iconos.
 * Devuelve [categoría => [ ['url','icon','label','match','key', 'tambien'?], ... ]] ya filtrado por rol y permisos.
 */
function herramientas_proyecto($proyecto): array
{
    if (!$proyecto) return [];
    $id = (int)$proyecto->id;
    $gestiona = puede_gestionar_proyecto($proyecto);
    $admin = is_admin();
    $orgPlanH = organizacion_actual();
    $permiteMarca = !$orgPlanH || $orgPlanH->permite('marca');
    $permiteAPI = !$orgPlanH || $orgPlanH->permite('api');
    // [categoría, ruta, icono, etiqueta, visible, extras]
    $defs = [
        ['Planeación', '/programa', 'fa-list-check', 'Programa'],
        ['Planeación', '/dependencias', 'fa-diagram-project', 'Dependencias de obra'],
        ['Planeación', '/lineatiempo', 'fa-chart-gantt', 'Línea de tiempo activa'],
        ['Planeación', '/balance', 'fa-chart-column', 'Línea de balance'],
        ['Planeación', '/lookahead', 'fa-binoculars', 'Lookahead', true, ['/planificador']],
        ['Planeación', '/restricciones', 'fa-ban', 'Restricciones'],
        ['Planeación', '/vplan', 'fa-sheet-plastic', 'Vplan'],
        ['Planeación', '/lastplanner', 'fa-note-sticky', 'Last Planner'],
        ['Planeación', '/calendario', 'fa-calendar-days', 'Calendario'],
        ['Planeación', '/lineas-base', 'fa-timeline', 'Líneas base'],
        ['Planeación', '/plantillas', 'fa-layer-group', 'Tipo de obra'],
        ['Campo y ejecución', '/reportes', 'fa-clipboard-list', 'Reporte diario'],
        ['Campo y ejecución', '/bitacora', 'fa-book', 'Bitácora de obra'],
        ['Campo y ejecución', '/minutas', 'fa-handshake', 'Minutas'],
        ['Campo y ejecución', '/evidencias', 'fa-camera-retro', 'Evidencias'],
        ['Campo y ejecución', '/curvas', 'fa-chart-line', 'Curvas de productividad'],
        ['Campo y ejecución', '/seguridad', 'fa-helmet-safety', 'Seguridad y permisos'],
        ['Campo y ejecución', '/punch', 'fa-screwdriver-wrench', 'Punch list'],
        ['Campo y ejecución', '/calidad', 'fa-clipboard-check', 'Calidad e inspecciones'],
        ['Campo y ejecución', '/rfi', 'fa-circle-question', 'RFI'],
        ['Campo y ejecución', '/mapa-avance', 'fa-map-location-dot', 'Mapa de avance'],
        ['Materiales y compras', '/msr', 'fa-truck-ramp-box', 'MSR · Materiales'],
        ['Materiales y compras', '/submittals', 'fa-boxes-packing', 'Submittals', $gestiona],
        ['Materiales y compras', '/materiales', 'fa-cubes', 'Catálogo de materiales', $gestiona],
        ['Materiales y compras', '/almacen', 'fa-warehouse', 'Almacén'],
        ['Materiales y compras', '/materiales/dependencias', 'fa-link', 'Dependencias de materiales', $gestiona],
        ['Documentos y diseño', '/archivos', 'fa-folder-open', 'Archivo', true, ['/visor']],
        ['Documentos y diseño', '/graficos', 'fa-pen-ruler', 'Editor', true, ['/simbolos']],
        ['Documentos y diseño', '/redactor', 'fa-file-pen', 'Redactor'],
        ['Documentos y diseño', '/sheetflow', 'fa-table-cells', 'SheetFlow'],
        ['Documentos y diseño', '/view360', 'fa-street-view', 'View360'],
        ['Documentos y diseño', '/ensamblador-documentos', 'fa-object-group', 'Unir documentos (PDF)'],
        ['Documentos y diseño', '/comparador', 'fa-code-compare', 'Comparador de documentos'],
        ['Documentos y diseño', '/anotador', 'fa-pen-nib', 'Anotador'],
        ['Documentos y diseño', '/traductor', 'fa-language', 'Traductor'],
        ['Documentos y diseño', '/normativa', 'fa-scale-balanced', 'Normativa y especificaciones', $admin],
        ['Inteligencia artificial', '/programador', 'fa-wand-magic-sparkles', 'Programador de actividades', $admin],
        ['Inteligencia artificial', '/inconsistencias', 'fa-magnifying-glass-chart', 'Revisión de datos', $admin, ['/analisis-materiales']],
        ['Inteligencia artificial', '/propuestas-ia', 'fa-robot', 'Centro de IA', $admin, ['/informes-ia', '/grabaciones', '/historial-cambios', '/biblioteca-ia']],
        ['Inteligencia artificial', '/revisiones', 'fa-traffic-light', 'Revisiones', $admin],
        ['Administración', '/directorio', 'fa-address-book', 'Directorio', $gestiona && !is_visitante(), ['/especialidades']],
        ['Administración', '/contratos', 'fa-file-signature', 'Contratos y fianzas', $gestiona],
        ['Administración', '/subcontratos', 'fa-user-tie', 'Subcontratos', $gestiona],
        ['Administración', '/cierre', 'fa-flag-checkered', 'Cierre de obra', $gestiona],
        ['Administración', '/costos', 'fa-sack-dollar', 'Costos y presupuesto', $gestiona],
        ['Administración', '/conceptos', 'fa-rectangle-list', 'Catálogo de conceptos', $gestiona],
        ['Administración', '/cambios', 'fa-file-circle-exclamation', 'Órdenes de cambio'],
        ['Administración', '/riesgos', 'fa-triangle-exclamation', 'Riesgos'],
        ['Administración', '/recursos', 'fa-people-group', 'Recursos y cuadrillas'],
        ['Administración', '/equipo', 'fa-truck', 'Equipo y maquinaria'],
        ['Administración', '/datos-obra', 'fa-file-contract', 'Datos de obra'],
        ['Administración', '/historial', 'fa-clock-rotate-left', 'Historial de cambios', true],
        ['Administración', '/acciones', 'fa-bolt', 'Acciones rápidas', $admin],
        ['Administración', '/seguimiento', 'fa-inbox', 'Seguimiento', true],
        ['Proyecto', '/proyectos/ver', 'fa-heart-pulse', 'Salud del proyecto', !es_demo()],
        ['Proyecto', '/campos', 'fa-tags', 'Campos personalizados', $gestiona && !is_visitante()],
        ['Proyecto', '/plantillas-proyecto', 'fa-copy', 'Plantillas de proyecto', $gestiona && !is_visitante()],
        ['Proyecto', '/marca', 'fa-palette', 'Marca del cliente', $gestiona && !is_visitante() && $permiteMarca],
        ['Proyecto', '/integraciones', 'fa-plug', 'Integraciones (API, webhooks y Telegram)', $gestiona && !is_visitante() && $permiteAPI],
        ['Proyecto', '/compartir', 'fa-share-nodes', 'Compartir en solo lectura', $gestiona && !is_visitante()],
        ['Proyecto', '/ajustes', 'fa-gear', 'Ajustes de proyecto', !is_visitante()],
        ['Proyecto', '/exportar', 'fa-file-export', 'Exportar', !is_visitante() || (function_exists('es_colaborador') && es_colaborador())],
    ];
    $ayudas = ayudas_herramientas();
    // Etiqueta corta para la barra compacta: el nombre completo sigue en el menú y en la ayuda.
    $cortos = [
        '/programa' => 'Programa', '/dependencias' => 'Dependencias', '/lineatiempo' => 'Línea tiempo',
        '/balance' => 'Balance', '/lookahead' => 'Lookahead', '/restricciones' => 'Restricciones', '/vplan' => 'Vplan', '/lastplanner' => 'Last Planner',
        '/calendario' => 'Calendario', '/lineas-base' => 'L. base', '/plantillas' => 'Tipo obra',
        '/reportes' => 'Reporte', '/bitacora' => 'Bitácora', '/minutas' => 'Minutas', '/evidencias' => 'Evidencias',
        '/curvas' => 'Curvas', '/seguridad' => 'Seguridad', '/punch' => 'Punch', '/calidad' => 'Calidad', '/rfi' => 'RFI',
        '/mapa-avance' => 'Mapa', '/msr' => 'MSR', '/submittals' => 'Submittals', '/materiales' => 'Materiales',
        '/almacen' => 'Almacén', '/materiales/dependencias' => 'Deps. mat.', '/archivos' => 'Archivo',
        '/graficos' => 'Editor', '/redactor' => 'Redactor', '/sheetflow' => 'SheetFlow', '/view360' => 'View360',
        '/ensamblador-documentos' => 'Unir PDF', '/comparador' => 'Comparador', '/anotador' => 'Anotador',
        '/traductor' => 'Traductor', '/normativa' => 'Normativa', '/programador' => 'Programador',
        '/inconsistencias' => 'Revisión', '/propuestas-ia' => 'Centro IA', '/revisiones' => 'Revisiones',
        '/directorio' => 'Directorio', '/contratos' => 'Contratos', '/subcontratos' => 'Subcontratos',
        '/cierre' => 'Cierre', '/costos' => 'Costos', '/conceptos' => 'Conceptos', '/cambios' => 'Cambios',
        '/riesgos' => 'Riesgos', '/recursos' => 'Recursos', '/equipo' => 'Equipo', '/datos-obra' => 'Datos obra',
        '/historial' => 'Historial', '/acciones' => 'Acciones', '/seguimiento' => 'Seguimiento', '/proyectos/ver' => 'Salud', '/campos' => 'Campos',
        '/plantillas-proyecto' => 'Plantillas', '/marca' => 'Marca', '/integraciones' => 'Integraciones',
        '/compartir' => 'Compartir', '/ajustes' => 'Ajustes', '/exportar' => 'Exportar',
    ];
    static $nombreLookahead = [];   // nombre propio del Lookahead por proyecto (Ajustes del Lookahead)
    $nombreLookahead[$id] ??= \Model\LookaheadConfig::deProyecto($id)->nombre;
    $grupos = [];
    foreach ($defs as $d) {
        [$cat, $ruta, $icono, $etiqueta] = $d;
        if ($ruta === '/lookahead' && $nombreLookahead[$id] !== '') $etiqueta = $nombreLookahead[$id];
        $visible = $d[4] ?? true;
        $tambien = $d[5] ?? [];
        // Una entrada que agrupa herramientas hermanas se ve si el visitante puede usar cualquiera; lleva a la primera que tenga permitida
        $permitidas = array_values(array_filter(array_merge([$ruta], $tambien), fn($r) => herramienta_permitida(herramienta_de_ruta($r))));
        if ($visible === false || !$permitidas) continue;
        $destino = $permitidas[0];
        $corto = $ruta === '/lookahead' ? ($nombreLookahead[$id] !== '' ? $nombreLookahead[$id] : 'Lookahead') : ($cortos[$ruta] ?? $etiqueta);
        $grupos[$cat][] = ['url' => "$destino?proyecto=$id", 'icon' => $icono, 'label' => $etiqueta, 'corto' => $corto, 'match' => $ruta, 'key' => ltrim($ruta, '/'), 'tambien' => $tambien, 'ayuda' => $ayudas[$ruta][0] ?? '', 'manual' => $ayudas[$ruta][1] ?? ''];
    }
    return $grupos;
}

/**
 * Pestañas que agrupan herramientas hermanas (comparten una sola entrada del menú). Se dibuja arriba de la página.
 * $grupo: lookahead | archivo | revision | editor. $activa: ruta de la pestaña actual. Solo muestra las que el usuario puede usar.
 */
function pestanas_herramienta(string $grupo, string $activa, $proyecto): void
{
    $grupos = [
        'lookahead' => ['fa-binoculars', 'Lookahead y planificador', [['/lookahead', 'fa-binoculars', 'Lookahead'], ['/planificador', 'fa-diagram-next', 'Planificador']]],
        'archivo' => ['fa-folder-open', 'Documentos', [['/archivos', 'fa-folder-open', 'Archivo'], ['/visor', 'fa-eye', 'Visor'], ['/transmittals', 'fa-paper-plane', 'Envíos']]],
        'revision' => ['fa-magnifying-glass-chart', 'Revisión de datos (IA)', [['/inconsistencias', 'fa-magnifying-glass-chart', 'Inconsistencias'], ['/analisis-materiales', 'fa-boxes-stacked', 'Análisis de materiales']]],
        'planos' => ['fa-sheet-plastic', 'Planos y láminas', [['/vplan', 'fa-sheet-plastic', 'Láminas (Vplan)'], ['/vplan/tablas', 'fa-table', 'Tablas adicionales'], ['/graficos', 'fa-pen-ruler', 'Editor'], ['/simbolos', 'fa-shapes', 'Símbolos']]],
        'materiales' => ['fa-cubes', 'Materiales', [['/materiales', 'fa-cubes', 'Catálogo'], ['/materiales/dependencias', 'fa-link', 'Dependencias de materiales']]],
    ];
    if (!isset($grupos[$grupo]) || !$proyecto) return;
    [$icono, $titulo, $tabs] = $grupos[$grupo];
    $tabs = array_values(array_filter($tabs, fn($t) => herramienta_permitida(herramienta_de_ruta($t[0]))));
    if (count($tabs) < 2) return;
    echo '<nav class="centro-ia-tabs no-print" aria-label="' . s($titulo) . '"><span class="centro-ia-tabs__titulo"><i class="fa-solid ' . $icono . '"></i> ' . s(t($titulo)) . '</span>';
    foreach ($tabs as [$ruta, $ic, $nombre]) {
        $activaEsta = $ruta === $activa;
        echo '<a href="' . s($ruta . '?proyecto=' . (int)$proyecto->id) . '" class="centro-ia-tabs__tab' . ($activaEsta ? ' activa' : '') . '"' . ($activaEsta ? ' aria-current="page"' : '') . '><i class="fa-solid ' . $ic . '"></i> ' . s(t($nombre)) . '</a>';
    }
    echo '</nav>';
}
