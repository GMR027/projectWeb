<?php

require_once __DIR__ . '/../includes/app.php';

use MVC\Router;
use Controllers\AuthController;
use Controllers\SesionController;
use Controllers\AndroidController;
use Controllers\AsistenteController;
use Controllers\OrganizacionController;
use Controllers\BuscarController;
use Controllers\CarpetaController;
use Controllers\EstampaController;
use Controllers\HistorialCambiosController;
use Controllers\ComparadorController;
use Controllers\AnotadorController;
use Controllers\TraductorController;
use Controllers\EscritorioApiController;
use Controllers\EnsambladorController;
use Controllers\EnsambleController;
use Controllers\RestriccionesController;
use Controllers\AnalisisMaterialesController;
use Controllers\CentroIAController;
use Controllers\AppIAController;
use Controllers\ConsultasIAController;
use Controllers\DecisionesController;
use Controllers\OrdenesIAController;
use Controllers\InconsistenciasController;
use Controllers\PlantillasController;
use Controllers\PunchController;
use Controllers\SeguridadController;
use Controllers\MapaAvanceController;
use Controllers\NormativaController;
use Controllers\InformesIAController;
use Controllers\ProgramadorController;
use Controllers\DashboardController;
use Controllers\LandingController;
use Controllers\ContactoController;
use Controllers\SoporteController;
use Controllers\BandejaController;
use Controllers\ProyectoController;
use Controllers\RevisionController;
use Controllers\ProgramaController;
use Controllers\AjustesController;
use Controllers\SistemaController;
use Controllers\CalendarioController;
use Controllers\LookaheadController;
use Controllers\MaterialController;
use Controllers\MaterialDependenciasController;
use Controllers\MaterialesInteligentesController;
use Controllers\EspecialidadController;
use Controllers\DirectorioController;
use Controllers\AccionesController;
use Controllers\SeguimientoController;
use Controllers\PlanificadorController;
use Controllers\SubmittalController;
use Controllers\CambioController;
use Controllers\LineaBaseController;
use Controllers\MsrController;
use Controllers\CurvaController;
use Controllers\LastPlannerController;
use Controllers\VplanController;
use Controllers\VplanMaterialesController;
use Controllers\VplanTablaController;
use Controllers\VplanNotaController;
use Controllers\VplanLoteController;
use Controllers\EditorController;
use Controllers\SimboloController;
use Controllers\RedactorController;
use Controllers\SheetflowController;
use Controllers\IdiomaController;
use Controllers\DependenciasController;
use Controllers\RecorridoController;
use Controllers\LineatiempoController;
use Controllers\EvidenciaController;
use Controllers\ReporteController;
use Controllers\BitacoraController;
use Controllers\View360Controller;
use Controllers\ManualController;
use Controllers\NovedadesController;
use Controllers\ArchivoController;
use Controllers\VisorController;
use Controllers\MinutaController;
use Controllers\CostosController;
use Controllers\ConceptosController;
use Controllers\EstimacionesController;
use Controllers\AlmacenController;
use Controllers\SubcontratoController;
use Controllers\TransmittalController;
use Controllers\BalanceController;
use Controllers\PortafolioController;
use Controllers\RecursosController;
use Controllers\RfiController;
use Controllers\CalidadController;
use Controllers\RiesgoController;
use Controllers\EquipoController;
use Controllers\ContratosController;
use Controllers\CierreController;
use Controllers\CompartirController;
use Controllers\EnlaceClienteController;
use Controllers\PersonalizacionController;
use Controllers\DatosObraController;

// Fotos y planos de los proyectos: se entregan solo con permiso (antes eran archivos estáticos).
// Apache reescribe /uploads/… aquí; el servidor de desarrollo usa public/router.php.
if (str_starts_with(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/uploads/')) {
    \Classes\Media::atender();
}

$router = new Router();

// ========== AUTH ==========
$router->get('/login', [AuthController::class, 'login']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);   // cerrar sesión cambia estado: solo por POST
$router->get('/acceso-app', [AuthController::class, 'accesoApp']);   // puente de sesión app Android → web (código de un solo uso)
$router->get('/cuenta/sesiones', [SesionController::class, 'index']);
$router->post('/cuenta/sesiones/cerrar', [SesionController::class, 'cerrar']);
$router->post('/cuenta/sesiones/cerrar-otras', [SesionController::class, 'cerrarOtras']);
$router->get('/usuarios', [AuthController::class, 'listar']);
$router->get('/usuarios/crear', [AuthController::class, 'crear']);
$router->post('/usuarios/crear', [AuthController::class, 'crear']);
$router->get('/usuarios/editar', [AuthController::class, 'editar']);
$router->post('/usuarios/editar', [AuthController::class, 'editar']);
$router->post('/usuarios/eliminar', [AuthController::class, 'eliminar']);
$router->get('/organizaciones', [OrganizacionController::class, 'index']);
$router->get('/organizaciones/crear', [OrganizacionController::class, 'crear']);
$router->post('/organizaciones/crear', [OrganizacionController::class, 'crear']);
$router->get('/organizaciones/ver', [OrganizacionController::class, 'ver']);
$router->get('/organizaciones/editar', [OrganizacionController::class, 'editar']);
$router->post('/organizaciones/editar', [OrganizacionController::class, 'editar']);
$router->post('/organizaciones/estado', [OrganizacionController::class, 'estado']);
$router->post('/organizaciones/plan', [OrganizacionController::class, 'plan']);
$router->post('/organizaciones/archivar', [OrganizacionController::class, 'archivar']);
$router->post('/organizaciones/desarchivar', [OrganizacionController::class, 'desarchivar']);
$router->post('/organizaciones/eliminar', [OrganizacionController::class, 'eliminar']);
$router->post('/organizaciones/quitar-miembro', [OrganizacionController::class, 'quitarMiembro']);
$router->post('/organizaciones/transferir', [OrganizacionController::class, 'transferir']);
$router->post('/organizaciones/recalcular', [OrganizacionController::class, 'recalcular']);
$router->get('/cuenta/password', [AuthController::class, 'cambiarPasswordForm']);
$router->post('/cuenta/password', [AuthController::class, 'cambiarPassword']);

// ========== DASHBOARD ==========
$router->get('/', [LandingController::class, 'index']);
$router->get('/inicio', [LandingController::class, 'inicio']);
$router->get('/demo', [LandingController::class, 'demo']);
$router->post('/contacto', [ContactoController::class, 'enviar']);
$router->get('/terminos', [LandingController::class, 'terminos']);
$router->get('/servicios', [LandingController::class, 'servicios']);

// ========== SOPORTE (cliente) y BANDEJA DE ENTRADA (admin) ==========
$router->get('/soporte', [SoporteController::class, 'index']);
$router->post('/soporte/crear', [SoporteController::class, 'crear']);
$router->get('/soporte/editar', [SoporteController::class, 'editar']);
$router->post('/soporte/editar', [SoporteController::class, 'editar']);
$router->post('/soporte/eliminar', [SoporteController::class, 'eliminar']);
$router->post('/api/soporte/vistas', [SoporteController::class, 'vistas']);
$router->get('/bandeja', [BandejaController::class, 'index']);
$router->get('/bandeja/ver', [BandejaController::class, 'ver']);
$router->post('/bandeja/accion', [BandejaController::class, 'accion']);
$router->post('/api/bandeja/leer', [BandejaController::class, 'leer']);
$router->post('/api/bandeja/respuesta/guardar', [BandejaController::class, 'respuestaGuardar']);
$router->post('/api/bandeja/respuesta/eliminar', [BandejaController::class, 'respuestaEliminar']);
$router->get('/manual', [ManualController::class, 'index']);
$router->get('/manual/curso', [ManualController::class, 'curso']);
$router->get('/novedades', [NovedadesController::class, 'index']);
$router->post('/novedades/vistas', [NovedadesController::class, 'vistas']);
$router->get('/dashboard', [DashboardController::class, 'index']);
$router->post('/dashboard/banner-android', [DashboardController::class, 'ocultarBannerAndroid']);
$router->post('/inicio/guardar', [DashboardController::class, 'guardarInicio']);
$router->post('/inicio/proyecto-notificaciones', [DashboardController::class, 'notificacionesProyecto']);

// ========== PROYECTOS ==========
$router->get('/proyectos', [ProyectoController::class, 'listar']);
$router->get('/portafolio', [PortafolioController::class, 'index']);
$router->get('/portafolio/exportar', [PortafolioController::class, 'exportar']);
$router->get('/proyectos/crear', [ProyectoController::class, 'crear']);
$router->post('/proyectos/crear', [ProyectoController::class, 'crear']);
$router->get('/proyectos/editar', [ProyectoController::class, 'editar']);
$router->post('/proyectos/editar', [ProyectoController::class, 'editar']);
$router->get('/proyectos/ver', [ProyectoController::class, 'ver']);
$router->post('/proyectos/eliminar', [ProyectoController::class, 'eliminar']);
$router->post('/proyectos/archivar', [ProyectoController::class, 'archivar']);
$router->post('/proyectos/desarchivar', [ProyectoController::class, 'desarchivar']);

// ========== PROGRAMA DE OBRA ==========
$router->get('/buscar', [BuscarController::class, 'index']);
$router->get('/programa', [ProgramaController::class, 'index']);
$router->get('/dependencias', [DependenciasController::class, 'index']);
$router->get('/api/dependencias/datos', [DependenciasController::class, 'datos']);
$router->post('/api/dependencias/guardar', [DependenciasController::class, 'guardar']);
$router->post('/api/dependencias/eliminar', [DependenciasController::class, 'eliminar']);
$router->post('/api/dependencias/fijar', [DependenciasController::class, 'fijar']);
$router->post('/api/dependencias/modo', [DependenciasController::class, 'modo']);
$router->post('/api/dependencias/previa', [DependenciasController::class, 'previa']);
$router->post('/api/dependencias/aplicar', [DependenciasController::class, 'aplicar']);
$router->post('/api/dependencias/deshacer', [DependenciasController::class, 'deshacer']);
$router->post('/recorrido/deshacer', [RecorridoController::class, 'deshacer']);
// Línea de tiempo activa (Gantt diario del mes, barras arrastrables)
$router->get('/lineatiempo', [LineatiempoController::class, 'index']);
$router->get('/lineatiempo/exportar', [LineatiempoController::class, 'exportar']);
$router->get('/lineatiempo/historial/exportar', [LineatiempoController::class, 'exportarHistorial']);
$router->post('/api/lineatiempo/fechas', [LineatiempoController::class, 'fechas']);
$router->post('/api/lineatiempo/resolver', [LineatiempoController::class, 'resolver']);
$router->post('/api/lineatiempo/monitoreo', [LineatiempoController::class, 'monitoreo']);
$router->get('/api/lineatiempo/historial', [LineatiempoController::class, 'historial']);
$router->get('/programa/importar', [ProgramaController::class, 'importar']);
$router->post('/programa/importar', [ProgramaController::class, 'importar']);
$router->post('/programa/importar/confirmar', [ProgramaController::class, 'confirmarImportacion']);
$router->post('/programa/importar/cancelar', [ProgramaController::class, 'cancelarImportacion']);
$router->get('/programa/importar/p6', [ProgramaController::class, 'importarP6']);
$router->post('/programa/importar/p6', [ProgramaController::class, 'importarP6']);
$router->post('/programa/importar/p6/confirmar', [ProgramaController::class, 'confirmarImportacionP6']);
$router->post('/programa/importar/p6/cancelar', [ProgramaController::class, 'cancelarImportacionP6']);
$router->post('/api/actividad/actualizar-fecha', [ProgramaController::class, 'actualizarFechaAjax']);
$router->post('/api/actividad/actualizar-duracion', [ProgramaController::class, 'actualizarDuracionAjax']);
$router->get('/api/calendario/duracion', [ProgramaController::class, 'duracionCalendarioAjax']);
$router->post('/api/actividad/actualizar-progreso', [ProgramaController::class, 'actualizarProgresoAjax']);
$router->post('/api/subactividad/actualizar-fecha', [ProgramaController::class, 'actualizarFechaSubactividadAjax']);
$router->post('/api/subactividad/actualizar-progreso', [ProgramaController::class, 'actualizarProgresoSubactividadAjax']);
$router->post('/api/subactividad/actualizar-prioridad', [ProgramaController::class, 'actualizarPrioridadSubactividadAjax']);
$router->get('/programa/diseno', [ProgramaController::class, 'diseno']);
$router->post('/programa/diseno', [ProgramaController::class, 'diseno']);
$router->post('/api/programa/campo', [ProgramaController::class, 'campoAjax']);
$router->post('/api/programa/recorrido', [ProgramaController::class, 'recorridoAjax']);
$router->post('/api/programa/dependencia', [ProgramaController::class, 'dependenciaAjax']);
$router->post('/api/programa/columna', [ProgramaController::class, 'columnaAjax']);
$router->post('/api/programa/orden', [ProgramaController::class, 'ordenAjax']);
$router->post('/api/programa/mover-nodo', [ProgramaController::class, 'moverNodoAjax']);
// Refresco del Programa sin recargar: fragmentos HTML y alta rápida por AJAX
$router->get('/api/programa/estado', [ProgramaController::class, 'estadoAjax']);
$router->post('/api/programa/actividad/rapida', [ProgramaController::class, 'actividadRapidaAjax']);
// Partidas
$router->get('/programa/ordenar', [ProgramaController::class, 'ordenar']);
$router->post('/programa/ordenar', [ProgramaController::class, 'guardarOrden']);
$router->get('/programa/ordenar/detalle', [ProgramaController::class, 'detalleOrden']);
$router->post('/programa/ordenar/deshacer', [ProgramaController::class, 'deshacerOrden']);
$router->get('/programa/partidas/crear', [ProgramaController::class, 'crearPartida']);
$router->post('/programa/partidas/crear', [ProgramaController::class, 'crearPartida']);
$router->get('/programa/partidas/editar', [ProgramaController::class, 'editarPartida']);
$router->post('/programa/partidas/editar', [ProgramaController::class, 'editarPartida']);
$router->post('/programa/partidas/eliminar', [ProgramaController::class, 'eliminarPartida']);
$router->get('/programa/partidas/cerrar', [ProgramaController::class, 'cerrarPartida']);
$router->post('/programa/partidas/cerrar', [ProgramaController::class, 'cerrarPartida']);
$router->post('/programa/partidas/reabrir', [ProgramaController::class, 'reabrirPartida']);
$router->post('/programa/eliminar-varias', [ProgramaController::class, 'eliminarVarias']);
// Actividades
$router->get('/programa/actividades/crear', [ProgramaController::class, 'crearActividad']);
$router->post('/programa/actividades/crear', [ProgramaController::class, 'crearActividad']);
$router->get('/programa/actividades/editar', [ProgramaController::class, 'editarActividad']);
$router->post('/programa/actividades/editar', [ProgramaController::class, 'editarActividad']);
$router->post('/programa/actividades/cantidad', [ProgramaController::class, 'guardarCantidad']);
$router->post('/programa/actividades/eliminar', [ProgramaController::class, 'eliminarActividad']);
$router->post('/programa/actividades/rapida', [ProgramaController::class, 'actividadRapida']);
$router->post('/programa/actividades/mover', [ProgramaController::class, 'moverActividad']);
// Subactividades (solo se gestionan desde la edición de la actividad)
$router->get('/programa/subactividades/crear', [ProgramaController::class, 'crearSubactividadForm']);
$router->get('/programa/subactividades/editar', [ProgramaController::class, 'editarSubactividadForm']);
$router->post('/programa/subactividades/guardar', [ProgramaController::class, 'guardarSubactividad']);
$router->post('/programa/subactividades/crear', [ProgramaController::class, 'crearSubactividad']);
$router->post('/programa/subactividades/editar', [ProgramaController::class, 'editarSubactividad']);
$router->post('/programa/subactividades/eliminar', [ProgramaController::class, 'eliminarSubactividad']);
$router->post('/programa/subactividades/sheetflow', [ProgramaController::class, 'crearTablaSubactividades']);
$router->post('/programa/subactividades/sheetflow/quitar', [ProgramaController::class, 'quitarTablaSubactividades']);
// Restricciones
$router->get('/programa/restricciones/crear', [ProgramaController::class, 'crearRestriccion']);
$router->post('/programa/restricciones/crear', [ProgramaController::class, 'crearRestriccion']);
$router->get('/programa/restricciones/editar', [ProgramaController::class, 'editarRestriccion']);
$router->post('/programa/restricciones/editar', [ProgramaController::class, 'editarRestriccion']);
$router->post('/programa/restricciones/eliminar', [ProgramaController::class, 'eliminarRestriccion']);
$router->post('/programa/restricciones/resolver', [ProgramaController::class, 'resolverRestriccion']);

// Herramienta Restricciones (Planeación): tablero, lista, historial y reportes
$router->get('/restricciones', [RestriccionesController::class, 'index']);
$router->get('/restricciones/ver', [RestriccionesController::class, 'ver']);
$router->get('/restricciones/archivo', [RestriccionesController::class, 'archivo']);
$router->post('/restricciones/recordatorio/posponer', [RestriccionesController::class, 'posponer']);
$router->get('/restricciones/exportar', [RestriccionesController::class, 'exportar']);
$router->post('/api/restricciones/clima', [RestriccionesController::class, 'apiClima']);

// ========== LOOKAHEAD 4WLA ==========
$router->get('/lookahead', [LookaheadController::class, 'index']);
$router->post('/api/actividad/pta', [LookaheadController::class, 'togglePta']);
$router->post('/api/lookahead/config', [LookaheadController::class, 'guardarConfig']);
$router->post('/api/lookahead/limitacion', [LookaheadController::class, 'guardarLimitacion']);
$router->post('/api/lookahead/columnas', [LookaheadController::class, 'ordenColumnas']);

// ========== MATERIALES / SUBMITTALS / MSR ==========
$router->get('/materiales', [MaterialController::class, 'index']);
$router->get('/materiales/exportar', [MaterialController::class, 'exportar']);
$router->get('/materiales/crear', [MaterialController::class, 'crear']);
$router->post('/materiales/crear', [MaterialController::class, 'crear']);
$router->get('/materiales/editar', [MaterialController::class, 'editar']);
$router->post('/materiales/editar', [MaterialController::class, 'editar']);
$router->post('/materiales/eliminar', [MaterialController::class, 'eliminar']);
$router->get('/materiales/ficha', [MaterialController::class, 'ficha']);

// Dependencias de materiales (muchos a muchos): qué material requiere que otros estén disponibles
$router->get('/materiales/dependencias', [MaterialDependenciasController::class, 'index']);
$router->get('/materiales/dependencias/exportar', [MaterialDependenciasController::class, 'exportar']);
$router->get('/api/materiales/dependencias/datos', [MaterialDependenciasController::class, 'datos']);
$router->post('/api/materiales/dependencias/guardar', [MaterialDependenciasController::class, 'guardar']);
$router->post('/api/materiales/dependencias/guardar-varios', [MaterialDependenciasController::class, 'guardarVarios']);
$router->post('/api/materiales/dependencias/eliminar', [MaterialDependenciasController::class, 'eliminar']);
$router->post('/api/materiales/dependencias/modo', [MaterialDependenciasController::class, 'modo']);
$router->post('/api/materiales/dependencias/titulo', [MaterialDependenciasController::class, 'titulo']);
$router->post('/api/materiales/dependencias/previa', [MaterialDependenciasController::class, 'previa']);
$router->post('/api/materiales/dependencias/aplicar', [MaterialDependenciasController::class, 'aplicar']);
$router->post('/api/materiales/dependencias/deshacer', [MaterialDependenciasController::class, 'deshacer']);
$router->get('/api/materiales/dependencias/sugerencias', [MaterialDependenciasController::class, 'sugerencias']);
$router->post('/api/materiales/dependencias/aplicar-sugerencias', [MaterialDependenciasController::class, 'aplicarSugerencias']);
$router->get('/planificador', [PlanificadorController::class, 'index']);
$router->get('/acciones', [AccionesController::class, 'index']);
$router->get('/api/acciones', [AccionesController::class, 'fragmento']);
// Seguimiento de pendientes (vencidos, responsables, posposición e historial)
$router->get('/seguimiento', [SeguimientoController::class, 'index']);
$router->post('/seguimiento/accion', [SeguimientoController::class, 'accion']);
$router->post('/api/seguimiento/accion', [SeguimientoController::class, 'accion']);
// Historial de cambios del proyecto (sección Administración): lo ven admin, cliente y visitante habilitado
$router->get('/historial', [HistorialCambiosController::class, 'index']);
$router->get('/historial/exportar', [HistorialCambiosController::class, 'exportar']);
$router->post('/api/historial/aceptar', [HistorialCambiosController::class, 'aceptar']);
$router->post('/api/historial/cancelar', [HistorialCambiosController::class, 'cancelar']);
$router->get('/directorio', [DirectorioController::class, 'index']);
$router->post('/directorio/departamento', [DirectorioController::class, 'departamentoGuardar']);
$router->post('/directorio/departamento/eliminar', [DirectorioController::class, 'departamentoEliminar']);
$router->post('/directorio/categoria', [DirectorioController::class, 'categoriaGuardar']);
$router->post('/directorio/categoria/eliminar', [DirectorioController::class, 'categoriaEliminar']);
$router->get('/especialidades', [EspecialidadController::class, 'index']);
$router->post('/especialidades/guardar', [EspecialidadController::class, 'guardar']);
$router->post('/especialidades/eliminar', [EspecialidadController::class, 'eliminar']);
$router->get('/submittals', [SubmittalController::class, 'index']);
$router->get('/submittals/ver', [SubmittalController::class, 'ver']);
$router->get('/submittals/crear', [SubmittalController::class, 'crear']);
$router->post('/submittals/crear', [SubmittalController::class, 'crear']);
$router->get('/submittals/editar', [SubmittalController::class, 'editar']);
$router->post('/submittals/editar', [SubmittalController::class, 'editar']);
$router->post('/api/materiales/estado', [MaterialController::class, 'estado']);
$router->post('/api/submittals/estatus', [SubmittalController::class, 'estatus']);
$router->post('/submittals/tabla-materiales', [SubmittalController::class, 'tablaMateriales']);
$router->post('/submittals/eliminar', [SubmittalController::class, 'eliminar']);

// ========== ÓRDENES DE CAMBIO Y LÍNEAS BASE ==========
$router->get('/cambios', [CambioController::class, 'index']);
$router->get('/cambios/ver', [CambioController::class, 'ver']);
$router->get('/cambios/crear', [CambioController::class, 'crear']);
$router->post('/cambios/crear', [CambioController::class, 'crear']);
$router->get('/cambios/editar', [CambioController::class, 'editar']);
$router->post('/cambios/editar', [CambioController::class, 'editar']);
$router->post('/cambios/eliminar', [CambioController::class, 'eliminar']);
$router->post('/cambios/partida', [CambioController::class, 'guardarPartida']);
$router->post('/cambios/partida/eliminar', [CambioController::class, 'eliminarPartida']);
$router->get('/cambios/cruce', [CambioController::class, 'cruce']);
$router->post('/api/cambios/estado', [CambioController::class, 'estadoOrden']);
$router->post('/api/cambios/partida-estado', [CambioController::class, 'estadoPartida']);
$router->get('/lineas-base', [LineaBaseController::class, 'index']);
$router->post('/lineas-base/capturar', [LineaBaseController::class, 'capturar']);
$router->post('/lineas-base/activar', [LineaBaseController::class, 'activar']);
$router->post('/lineas-base/eliminar', [LineaBaseController::class, 'eliminar']);
$router->get('/lineas-base/comparar', [LineaBaseController::class, 'comparar']);
$router->get('/lineas-base/exportar', [LineaBaseController::class, 'exportar']);
$router->get('/msr', [MsrController::class, 'index']);
$router->get('/msr/ver', [MsrController::class, 'ver']);
$router->get('/msr/crear', [MsrController::class, 'crear']);
$router->post('/msr/crear', [MsrController::class, 'crear']);
$router->get('/msr/editar', [MsrController::class, 'editar']);
$router->post('/msr/editar', [MsrController::class, 'editar']);
$router->post('/msr/eliminar', [MsrController::class, 'eliminar']);
$router->post('/msr/umbral', [MsrController::class, 'umbral']);
$router->get('/msr/importar', [MsrController::class, 'importar']);
$router->post('/msr/importar', [MsrController::class, 'importar']);
$router->post('/msr/importar/confirmar', [MsrController::class, 'confirmarImportacion']);
$router->post('/msr/importar/cancelar', [MsrController::class, 'cancelarImportacion']);
$router->post('/api/msr/status', [MsrController::class, 'status']);
$router->post('/api/msr/campo', [MsrController::class, 'campo']);
$router->post('/api/msr/orden', [MsrController::class, 'orden']);
$router->post('/api/msr/columna', [MsrController::class, 'columna']);
$router->post('/api/msr/mover', [MsrController::class, 'mover']);
$router->post('/api/msr/partida', [MsrController::class, 'partida']);

// ========== VPLAN ==========
$router->get('/vplan', [VplanController::class, 'index']);
$router->get('/vplan/paquete', [VplanController::class, 'paquete']);
$router->post('/vplan/paquete/crear', [VplanController::class, 'paqueteCrear']);
$router->post('/vplan/paquete/renombrar', [VplanController::class, 'paqueteRenombrar']);
$router->post('/vplan/paquete/eliminar', [VplanController::class, 'paqueteEliminar']);
$router->post('/vplan/paquete/grupo-visible', [VplanController::class, 'paqueteGrupoVisible']);
$router->post('/api/vplan/lamina/ajustar', [VplanController::class, 'ajustarLamina']);
$router->post('/vplan/lamina/mover', [VplanController::class, 'moverLamina']);
$router->post('/vplan/lamina/duplicar', [VplanController::class, 'duplicarLamina']);
$router->get('/vplan/crear', [VplanController::class, 'crear']);
$router->post('/vplan/crear', [VplanController::class, 'crear']);
$router->get('/vplan/editar', [VplanController::class, 'editar']);
$router->post('/vplan/editar', [VplanController::class, 'editar']);
$router->post('/vplan/eliminar', [VplanController::class, 'eliminar']);
$router->post('/vplan/papelera', [VplanController::class, 'papelera']);
$router->get('/vplan/ver', [VplanController::class, 'ver']);
$router->get('/vplan/qr', [VplanController::class, 'qr']);
$router->get('/vplan/sin-conexion', [VplanController::class, 'sinConexion']);
$router->get('/api/vplan/sin-conexion', [VplanController::class, 'datosSinConexion']);
$router->post('/vplan/lamina/tabla', [VplanController::class, 'tablaLamina']);
$router->post('/api/vplan/recovery', [VplanController::class, 'recovery']);
$router->post('/api/vplan/columna-texto', [VplanController::class, 'textoColumna']);
$router->post('/vplan/lamina/recovery', [VplanController::class, 'recoveryCols']);
$router->post('/api/vplan/imagen', [VplanController::class, 'subirImagen']);
$router->get('/vplan/editor', [VplanController::class, 'editor']);
$router->post('/api/vplan/tablas-version', [VplanController::class, 'versionTablas']);
$router->post('/api/vplan/desactualizadas', [VplanController::class, 'desactualizadas']);
$router->post('/api/vplan/marcas', [VplanController::class, 'guardarMarcas']);
$router->post('/api/vplan/materiales/crear', [VplanMaterialesController::class, 'crear']);
$router->post('/api/vplan/materiales/sincronizar', [VplanMaterialesController::class, 'sincronizar']);
$router->post('/api/vplan/materiales/datos', [VplanMaterialesController::class, 'datos']);
$router->post('/api/vplan/materiales/imagenes', [VplanMaterialesController::class, 'imagenes']);
$router->post('/api/vplan/materiales/desvincular', [VplanMaterialesController::class, 'desvincular']);
$router->post('/api/vplan/materiales/vincular', [VplanMaterialesController::class, 'vincular']);
$router->post('/api/vplan/diseno', [VplanController::class, 'guardarDiseno']);
$router->get('/api/vplan/hoja', [VplanController::class, 'hojaParcial']);
$router->post('/api/vplan/hoja', [VplanController::class, 'hojaParcial']);
$router->post('/api/vplan/plano', [VplanController::class, 'subirPlano']);
$router->get('/api/vplan/archivos', [VplanController::class, 'archivosPlano']);
$router->get('/api/vplan/revisiones', [VplanController::class, 'revisiones']);
$router->post('/api/vplan/revision', [VplanController::class, 'revision']);
$router->post('/api/vplan/punto', [VplanController::class, 'punto']);
$router->post('/api/vplan/revision/eliminar', [VplanController::class, 'revisionEliminar']);
$router->get('/vplan/revision/pdf', [VplanController::class, 'revisionPdf']);
$router->post('/api/vplan/diseno/escala', [VplanController::class, 'escalaBloque']);
$router->post('/vplan/diseno/restablecer', [VplanController::class, 'restablecerDiseno']);
$router->post('/api/vplan/fila', [VplanTablaController::class, 'apiFila']);
$router->post('/api/vplan/nota/guardar', [VplanNotaController::class, 'guardar']);
$router->post('/api/vplan/nota/eliminar', [VplanNotaController::class, 'eliminar']);
$router->post('/api/vplan/nota/estado', [VplanNotaController::class, 'estado']);
$router->post('/api/vplan/plantilla', [VplanLoteController::class, 'plantilla']);
$router->post('/vplan/lote', [VplanLoteController::class, 'crear']);
$router->post('/vplan/aplicar-diseno', [VplanLoteController::class, 'aplicar']);
$router->get('/vplan/materiales', [VplanMaterialesController::class, 'consolidado']);
$router->post('/api/vplan/materiales/config', [VplanMaterialesController::class, 'configurar']);
$router->get('/vplan/tablas', [VplanTablaController::class, 'index']);
$router->get('/vplan/tablas/crear', [VplanTablaController::class, 'crear']);
$router->post('/vplan/tablas/crear', [VplanTablaController::class, 'crear']);
$router->get('/vplan/tablas/editar', [VplanTablaController::class, 'editar']);
$router->post('/vplan/tablas/editar', [VplanTablaController::class, 'editar']);
$router->get('/vplan/tablas/documento', [VplanTablaController::class, 'documento']);
$router->post('/api/vplan/documento/leer', [VplanTablaController::class, 'apiDocumentoLeer']);
$router->post('/api/vplan/documento/texto', [VplanTablaController::class, 'apiDocumentoTexto']);
$router->post('/api/vplan/documento/crear', [VplanTablaController::class, 'apiDocumentoCrear']);
$router->post('/vplan/tablas/convertir-punch', [VplanTablaController::class, 'convertirPunch']);
$router->post('/vplan/tablas/a-sheetflow', [VplanTablaController::class, 'aSheetflow']);
$router->post('/vplan/tablas/duplicar', [VplanTablaController::class, 'duplicar']);
$router->post('/vplan/tablas/eliminar', [VplanTablaController::class, 'eliminar']);

// ========== LAST PLANNER ==========
$router->get('/lastplanner', [LastPlannerController::class, 'index']);
$router->post('/lastplanner/plantilla', [LastPlannerController::class, 'plantilla']);

// ========== REPORTE DIARIO Y PERSONAL ==========
$router->get('/reportes', [ReporteController::class, 'index']);
$router->get('/reportes/ver', [ReporteController::class, 'ver']);
$router->get('/reportes/parte', [ReporteController::class, 'parte']);
$router->post('/reportes/parte', [ReporteController::class, 'guardarParte']);
$router->post('/reportes/parte/cerrar', [ReporteController::class, 'cerrarParte']);
$router->post('/reportes/parte/reabrir', [ReporteController::class, 'reabrirParte']);
$router->get('/reportes/parte/pdf', [ReporteController::class, 'partePdf']);
$router->get('/reportes/crear', [ReporteController::class, 'crear']);
$router->post('/reportes/crear', [ReporteController::class, 'crear']);
$router->get('/reportes/editar', [ReporteController::class, 'editar']);
$router->post('/reportes/editar', [ReporteController::class, 'editar']);
$router->post('/reportes/eliminar', [ReporteController::class, 'eliminar']);
$router->post('/reportes/avance', [ReporteController::class, 'avance']);
$router->get('/reportes/personal', [ReporteController::class, 'personal']);
$router->get('/reportes/personal/crear', [ReporteController::class, 'personalCrear']);
$router->post('/reportes/personal/crear', [ReporteController::class, 'personalCrear']);
$router->get('/reportes/personal/editar', [ReporteController::class, 'personalEditar']);
$router->post('/reportes/personal/editar', [ReporteController::class, 'personalEditar']);
$router->post('/reportes/personal/eliminar', [ReporteController::class, 'personalEliminar']);

// ========== BITÁCORA DE OBRA ==========
$router->get('/bitacora', [BitacoraController::class, 'index']);
$router->get('/bitacora/crear', [BitacoraController::class, 'crear']);
$router->post('/bitacora/crear', [BitacoraController::class, 'crear']);
$router->get('/bitacora/editar', [BitacoraController::class, 'editar']);
$router->post('/bitacora/editar', [BitacoraController::class, 'editar']);
$router->post('/bitacora/eliminar', [BitacoraController::class, 'eliminar']);
$router->get('/bitacora/departamentos', [BitacoraController::class, 'departamentos']);
$router->get('/bitacora/departamentos/crear', [BitacoraController::class, 'departamentoCrear']);
$router->post('/bitacora/departamentos/crear', [BitacoraController::class, 'departamentoCrear']);
$router->get('/bitacora/departamentos/editar', [BitacoraController::class, 'departamentoEditar']);
$router->post('/bitacora/departamentos/editar', [BitacoraController::class, 'departamentoEditar']);
$router->post('/bitacora/departamentos/eliminar', [BitacoraController::class, 'departamentoEliminar']);

// ========== MINUTAS ==========
$router->get('/datos-obra', [DatosObraController::class, 'index']);
$router->post('/carpetas/renombrar', [CarpetaController::class, 'renombrar']);
$router->post('/carpetas/mover', [CarpetaController::class, 'mover']);
// Fase 3: costos, recursos, RFI y enlaces de solo lectura
$router->get('/costos', [CostosController::class, 'index']);
$router->post('/costos/presupuesto', [CostosController::class, 'presupuesto']);
$router->post('/costos/cargos', [ConceptosController::class, 'cargos']);
$router->post('/costos/recalcular', [CostosController::class, 'recalcular']);

// Catálogo de conceptos (presupuesto por conceptos ligados a partidas y actividades)
$router->get('/conceptos', [ConceptosController::class, 'index']);
$router->post('/conceptos/guardar', [ConceptosController::class, 'guardar']);
$router->post('/conceptos/eliminar', [ConceptosController::class, 'eliminar']);
$router->post('/conceptos/asignar', [ConceptosController::class, 'asignar']);
$router->post('/conceptos/desasignar', [ConceptosController::class, 'desasignar']);
$router->post('/conceptos/crear-rapido', [ConceptosController::class, 'crearRapido']);
$router->post('/conceptos/repartir', [ConceptosController::class, 'repartir']);
$router->post('/conceptos/actividad', [ConceptosController::class, 'crearActividad']);
$router->get('/conceptos/importar', [ConceptosController::class, 'importar']);
$router->post('/conceptos/importar', [ConceptosController::class, 'importar']);
$router->post('/conceptos/importar/aplicar', [ConceptosController::class, 'aplicarImportacion']);
$router->get('/conceptos/exportar', [ConceptosController::class, 'exportar']);
$router->post('/costos/flujo/concepto', [CostosController::class, 'conceptoFlujo']);
$router->post('/costos/flujo/concepto/eliminar', [CostosController::class, 'eliminarConceptoFlujo']);
$router->post('/costos/compromiso', [CostosController::class, 'compromiso']);
$router->post('/costos/compromiso/aplicar', [CostosController::class, 'aplicarFactura']);
$router->post('/costos/compromiso/cerrar', [CostosController::class, 'cerrarCompromiso']);
$router->post('/costos/compromiso/eliminar', [CostosController::class, 'eliminarCompromiso']);
$router->post('/estimaciones/contrato', [EstimacionesController::class, 'contrato']);
$router->post('/estimaciones/guardar', [EstimacionesController::class, 'guardar']);
$router->post('/estimaciones/eliminar', [EstimacionesController::class, 'eliminar']);
$router->get('/estimaciones/pdf', [EstimacionesController::class, 'pdf']);
// Almacén
$router->get('/almacen', [AlmacenController::class, 'index']);
$router->post('/almacen/orden', [AlmacenController::class, 'orden']);
$router->post('/almacen/recibir', [AlmacenController::class, 'recibir']);
$router->post('/almacen/salida', [AlmacenController::class, 'salida']);
$router->post('/almacen/ajuste', [AlmacenController::class, 'ajuste']);
// Subcontratos
$router->get('/subcontratos', [SubcontratoController::class, 'index']);
$router->post('/subcontratos/guardar', [SubcontratoController::class, 'guardar']);
$router->post('/subcontratos/documento', [SubcontratoController::class, 'documento']);
$router->post('/subcontratos/estimacion', [SubcontratoController::class, 'estimacion']);
$router->get('/subcontratos/pdf', [SubcontratoController::class, 'pdf']);
// Envíos de documentos y acuses
$router->get('/transmittals', [TransmittalController::class, 'index']);
$router->post('/transmittals/guardar', [TransmittalController::class, 'guardar']);
$router->get('/transmittals/pdf', [TransmittalController::class, 'pdf']);
$router->get('/transmittals/acuse', [TransmittalController::class, 'acusePublico']);
$router->post('/transmittals/acuse', [TransmittalController::class, 'acusePublico']);
// Línea de balance
$router->get('/balance', [BalanceController::class, 'index']);
$router->post('/balance/tipo', [BalanceController::class, 'tipo']);
$router->post('/balance/tipo/editar', [BalanceController::class, 'tipoEditar']);
$router->post('/balance/tipo/eliminar', [BalanceController::class, 'tipoEliminar']);
$router->post('/balance/frente', [BalanceController::class, 'frente']);
$router->post('/balance/frente/eliminar', [BalanceController::class, 'frenteEliminar']);
$router->post('/balance/generar', [BalanceController::class, 'generar']);
$router->post('/costos/movimiento', [CostosController::class, 'movimiento']);
$router->post('/costos/eliminar', [CostosController::class, 'eliminar']);
$router->get('/recursos', [RecursosController::class, 'index']);
$router->post('/recursos/guardar', [RecursosController::class, 'guardar']);
$router->post('/recursos/eliminar', [RecursosController::class, 'eliminar']);
$router->post('/recursos/asignar', [RecursosController::class, 'asignar']);
$router->post('/recursos/quitar', [RecursosController::class, 'quitar']);
$router->post('/recursos/nivelar', [RecursosController::class, 'nivelar']);
$router->get('/rfi', [RfiController::class, 'index']);
$router->get('/rfi/pdf', [RfiController::class, 'pdf']);
$router->post('/rfi/guardar', [RfiController::class, 'guardar']);
$router->post('/rfi/estado', [RfiController::class, 'estado']);
$router->post('/rfi/eliminar', [RfiController::class, 'eliminar']);

// Calidad e inspecciones (ITP)
$router->get('/calidad', [CalidadController::class, 'index']);
$router->post('/calidad/guardar', [CalidadController::class, 'guardar']);
$router->post('/calidad/punto', [CalidadController::class, 'punto']);
$router->post('/calidad/punto/agregar', [CalidadController::class, 'puntoAgregar']);
$router->post('/calidad/liberar', [CalidadController::class, 'liberar']);
$router->post('/calidad/liberar/revocar', [CalidadController::class, 'revocar']);
$router->post('/calidad/eliminar', [CalidadController::class, 'eliminar']);
$router->post('/calidad/ensayo', [CalidadController::class, 'ensayo']);
$router->post('/calidad/ensayo/eliminar', [CalidadController::class, 'ensayoEliminar']);
$router->post('/calidad/nc', [CalidadController::class, 'ncGuardar']);
$router->post('/calidad/nc/accion', [CalidadController::class, 'ncAccion']);
$router->post('/calidad/nc/cerrar', [CalidadController::class, 'ncCerrar']);
$router->post('/calidad/nc/costo', [CalidadController::class, 'ncCosto']);
$router->get('/calidad/expediente/pdf', [CalidadController::class, 'expedientePdf']);
$router->post('/calidad/expediente/cerrar', [CalidadController::class, 'expedienteCerrar']);
$router->post('/calidad/expediente/reabrir', [CalidadController::class, 'expedienteReabrir']);
// Registro de riesgos
$router->get('/riesgos', [RiesgoController::class, 'index']);
$router->post('/riesgos/guardar', [RiesgoController::class, 'guardar']);
$router->post('/riesgos/eliminar', [RiesgoController::class, 'eliminar']);
$router->post('/riesgos/materializar', [RiesgoController::class, 'materializar']);
$router->get('/riesgos/pdf', [RiesgoController::class, 'pdf']);
// Equipo y maquinaria
$router->get('/equipo', [EquipoController::class, 'index']);
$router->post('/equipo/guardar', [EquipoController::class, 'guardar']);
$router->post('/equipo/api/guardar', [EquipoController::class, 'apiGuardar']);
$router->post('/equipo/horas', [EquipoController::class, 'horas']);
$router->post('/equipo/horas/eliminar', [EquipoController::class, 'eliminarHoras']);
$router->post('/equipo/eliminar', [EquipoController::class, 'eliminar']);
// Contratos, fianzas y seguros
$router->get('/contratos', [ContratosController::class, 'index']);
$router->post('/contratos/guardar', [ContratosController::class, 'guardar']);
$router->post('/contratos/eliminar', [ContratosController::class, 'eliminar']);
// Cierre de obra
$router->get('/cierre', [CierreController::class, 'index']);
$router->post('/cierre/config', [CierreController::class, 'config']);
$router->post('/cierre/item', [CierreController::class, 'guardarItem']);
$router->post('/cierre/item/eliminar', [CierreController::class, 'eliminarItem']);
$router->post('/cierre/sugeridos', [CierreController::class, 'sugeridos']);
$router->get('/cierre/pdf', [CierreController::class, 'pdf']);
$router->get('/compartir', [CompartirController::class, 'index']);
$router->post('/compartir/crear', [CompartirController::class, 'crear']);
$router->post('/compartir/revocar', [CompartirController::class, 'revocar']);
// Fase 4: personalización
$router->get('/lista/diseno', [PersonalizacionController::class, 'diseno']);
$router->post('/lista/diseno', [PersonalizacionController::class, 'diseno']);
$router->get('/plantillas-proyecto', [Controllers\PlantillasProyectoController::class, 'index']);
$router->post('/plantillas-proyecto/guardar', [Controllers\PlantillasProyectoController::class, 'guardar']);
$router->post('/plantillas-proyecto/desde-tipo-obra', [Controllers\PlantillasProyectoController::class, 'desdeTipoObra']);
$router->post('/plantillas-proyecto/procesar', [Controllers\PlantillasProyectoController::class, 'procesar']);
$router->post('/plantillas-proyecto/guardar-borrador', [Controllers\PlantillasProyectoController::class, 'guardarBorrador']);
$router->post('/plantillas-proyecto/aplicar', [Controllers\PlantillasProyectoController::class, 'aplicar']);
$router->post('/plantillas-proyecto/eliminar', [Controllers\PlantillasProyectoController::class, 'eliminar']);
$router->get('/marca', [Controllers\MarcaController::class, 'index']);
$router->post('/marca/guardar', [Controllers\MarcaController::class, 'guardar']);
$router->get('/integraciones', [Controllers\IntegracionesController::class, 'index']);
$router->post('/integraciones/token/crear', [Controllers\IntegracionesController::class, 'crearToken']);
$router->post('/integraciones/token/revocar', [Controllers\IntegracionesController::class, 'revocarToken']);
$router->post('/integraciones/telegram/conectar', [Controllers\IntegracionesController::class, 'telegramConectar']);
$router->post('/integraciones/telegram/desconectar', [Controllers\IntegracionesController::class, 'telegramDesconectar']);
$router->post('/integraciones/telegram/grupo', [Controllers\IntegracionesController::class, 'telegramGrupo']);
$router->post('/integraciones/telegram/mi-chat', [Controllers\IntegracionesController::class, 'telegramMiChat']);
$router->post('/integraciones/telegram/destino', [Controllers\IntegracionesController::class, 'telegramDestino']);
$router->post('/integraciones/telegram/webhook', [Controllers\IntegracionesController::class, 'telegramRegistrar']);
$router->post('/integraciones/telegram/token', [Controllers\IntegracionesController::class, 'telegramGuardar']);
$router->post('/integraciones/telegram/token/quitar', [Controllers\IntegracionesController::class, 'telegramQuitar']);
$router->post('/integraciones/clima', [Controllers\IntegracionesController::class, 'climaAuto']);
$router->post('/integraciones/resumen', [Controllers\IntegracionesController::class, 'resumenObra']);
$router->get('/campos', [PersonalizacionController::class, 'campos']);
$router->post('/campos/guardar', [PersonalizacionController::class, 'guardarCampo']);
$router->post('/campos/eliminar', [PersonalizacionController::class, 'eliminarCampo']);
$router->post('/campos/sincronizar', [PersonalizacionController::class, 'sincronizarCampos']);
$router->post('/api/campos/valor', [PersonalizacionController::class, 'guardarValor']);
$router->get('/cliente', [EnlaceClienteController::class, 'ver']);
$router->get('/cliente/lamina', [EnlaceClienteController::class, 'lamina']);
$router->get('/calendario/ics', [EnlaceClienteController::class, 'ics']);

$router->get('/minutas', [MinutaController::class, 'index']);
$router->get('/minutas/ver', [MinutaController::class, 'ver']);
$router->get('/minutas/pdf', [MinutaController::class, 'pdf']);
$router->get('/minutas/crear', [MinutaController::class, 'crear']);
$router->post('/minutas/crear', [MinutaController::class, 'crear']);
$router->get('/minutas/editar', [MinutaController::class, 'editar']);
$router->post('/minutas/editar', [MinutaController::class, 'editar']);
$router->post('/minutas/eliminar', [MinutaController::class, 'eliminar']);
$router->get('/minutas/contratista', [MinutaController::class, 'contratista']);
$router->get('/minutas/contratista/crear', [MinutaController::class, 'contratistaCrear']);
$router->post('/minutas/contratista/crear', [MinutaController::class, 'contratistaCrear']);
$router->get('/minutas/contratista/editar', [MinutaController::class, 'contratistaEditar']);
$router->post('/minutas/contratista/editar', [MinutaController::class, 'contratistaEditar']);
$router->post('/minutas/contratista/eliminar', [MinutaController::class, 'contratistaEliminar']);

// ========== ARCHIVO ==========
$router->get('/archivos', [ArchivoController::class, 'index']);
$router->get('/archivos/crear', [ArchivoController::class, 'crear']);
$router->post('/archivos/crear', [ArchivoController::class, 'crear']);
$router->get('/archivos/lote', [ArchivoController::class, 'lote']);
$router->post('/archivos/lote', [ArchivoController::class, 'lote']);
$router->get('/archivos/editar', [ArchivoController::class, 'editar']);
$router->post('/archivos/editar', [ArchivoController::class, 'editar']);
$router->post('/archivos/eliminar', [ArchivoController::class, 'eliminar']);
$router->post('/archivos/mover', [ArchivoController::class, 'mover']);
$router->post('/archivos/carpetas/guardar', [ArchivoController::class, 'carpetaGuardar']);
$router->post('/archivos/carpetas/eliminar', [ArchivoController::class, 'carpetaEliminar']);
$router->get('/archivos/descargar', [ArchivoController::class, 'descargar']);
$router->get('/archivos/ver', [ArchivoController::class, 'ver']);
$router->get('/archivos/miniatura', [ArchivoController::class, 'miniatura']);
$router->post('/archivos/miniatura/actualizar', [ArchivoController::class, 'miniaturaActualizar']);
$router->get('/archivos/categorias', [ArchivoController::class, 'categorias']);
$router->get('/archivos/categorias/crear', [ArchivoController::class, 'categoriaCrear']);
$router->post('/archivos/categorias/crear', [ArchivoController::class, 'categoriaCrear']);
$router->get('/archivos/categorias/editar', [ArchivoController::class, 'categoriaEditar']);
$router->post('/archivos/categorias/editar', [ArchivoController::class, 'categoriaEditar']);
$router->post('/archivos/categorias/eliminar', [ArchivoController::class, 'categoriaEliminar']);

// ========== VISOR DE ARCHIVOS ==========
$router->get('/visor', [VisorController::class, 'index']);

// ========== CURVAS DE PRODUCTIVIDAD ==========
$router->get('/curvas', [CurvaController::class, 'index']);
$router->get('/curvas/crear', [CurvaController::class, 'crear']);
$router->post('/curvas/crear', [CurvaController::class, 'crear']);
$router->get('/curvas/editar', [CurvaController::class, 'editar']);
$router->post('/curvas/editar', [CurvaController::class, 'editar']);
$router->post('/curvas/eliminar', [CurvaController::class, 'eliminar']);
$router->get('/curvas/ver', [CurvaController::class, 'ver']);
$router->get('/curvas/s', [CurvaController::class, 'curvaS']);
$router->post('/curvas/s/manual', [CurvaController::class, 'guardarCurvaSManual']);
$router->get('/curvas/maestra', [CurvaController::class, 'maestra']);
$router->post('/api/curvas/real', [CurvaController::class, 'guardarReal']);
$router->post('/api/curvas/estilo', [CurvaController::class, 'guardarEstilo']);

// ========== CALENDARIO ==========
$router->get('/calendario', [CalendarioController::class, 'index']);
// Editor de gráficos
$router->get('/graficos', [EditorController::class, 'index']);
$router->get('/graficos/categorias', [EditorController::class, 'categorias']);
$router->get('/graficos/categorias/crear', [EditorController::class, 'categoriaCrear']);
$router->post('/graficos/categorias/crear', [EditorController::class, 'categoriaCrear']);
$router->get('/graficos/categorias/editar', [EditorController::class, 'categoriaEditar']);
$router->post('/graficos/categorias/editar', [EditorController::class, 'categoriaEditar']);
$router->post('/graficos/categorias/eliminar', [EditorController::class, 'categoriaEliminar']);
$router->get('/graficos/crear', [EditorController::class, 'crear']);
$router->post('/graficos/crear', [EditorController::class, 'crear']);
$router->get('/graficos/abrir', [EditorController::class, 'abrir']);
$router->get('/graficos/ver', [EditorController::class, 'ver']);
$router->get('/graficos/descargar', [EditorController::class, 'descargar']);
$router->post('/graficos/duplicar', [EditorController::class, 'duplicar']);
$router->post('/graficos/eliminar', [EditorController::class, 'eliminar']);
$router->post('/graficos/tipo', [EditorController::class, 'cambiarTipo']);
$router->post('/graficos/simbologia-estandar', [EditorController::class, 'simbologiaEstandar']);
$router->post('/api/graficos/renombrar', [EditorController::class, 'renombrar']);
$router->post('/api/graficos/punch', [EditorController::class, 'datosPunch']);
$router->post('/api/graficos/marcas', [EditorController::class, 'guardarMarcas']);
$router->post('/api/graficos/imagen', [EditorController::class, 'subirImagen']);
$router->post('/api/graficos/pdf', [EditorController::class, 'pdf']);
$router->post('/api/graficos/odp', [EditorController::class, 'odp']);
$router->post('/api/graficos/lamina', [EditorController::class, 'lamina']);
$router->get('/graficos/fondo', [EditorController::class, 'fondo']);
$router->post('/graficos/fondo', [EditorController::class, 'fondo']);
$router->post('/idioma', [IdiomaController::class, 'cambiar']);
$router->get('/evidencias', [EvidenciaController::class, 'index']);
$router->post('/evidencias/subir', [EvidenciaController::class, 'subir']);
$router->post('/evidencias/eliminar', [EvidenciaController::class, 'eliminar']);
// Redactor (documentos de texto)
$router->get('/redactor', [RedactorController::class, 'index']);
$router->get('/redactor/crear', [RedactorController::class, 'crear']);
$router->post('/redactor/crear', [RedactorController::class, 'crear']);
$router->get('/redactor/abrir', [RedactorController::class, 'abrir']);
$router->get('/redactor/ver', [RedactorController::class, 'ver']);
$router->get('/redactor/descargar', [RedactorController::class, 'descargar']);
$router->post('/redactor/duplicar', [RedactorController::class, 'duplicar']);
$router->post('/redactor/eliminar', [RedactorController::class, 'eliminar']);
$router->post('/api/redactor/guardar', [RedactorController::class, 'guardar']);
$router->post('/api/redactor/imagen', [RedactorController::class, 'imagen']);
$router->post('/api/redactor/palabra', [RedactorController::class, 'palabra']);
$router->post('/api/redactor/firma', [RedactorController::class, 'firma']);
$router->post('/api/redactor/firma/borrar', [RedactorController::class, 'firmaBorrar']);
$router->post('/api/redactor/sellar', [RedactorController::class, 'sellar']);
$router->post('/api/redactor/plantilla', [RedactorController::class, 'plantilla']);
$router->post('/api/redactor/versiones', [RedactorController::class, 'versiones']);
$router->post('/api/redactor/version', [RedactorController::class, 'version']);
$router->post('/api/redactor/programa', [RedactorController::class, 'programa']);
$router->post('/api/redactor/hoja', [RedactorController::class, 'hoja']);
$router->post('/api/redactor/exportar-seleccion', [RedactorController::class, 'exportarSeleccion']);
$router->post('/redactor/plantilla/eliminar', [RedactorController::class, 'eliminarPlantilla']);

// SheetFlow (tablas reutilizables en Vplan, Editor y Redactor)
$router->get('/sheetflow', [SheetflowController::class, 'index']);
$router->get('/sheetflow/crear', [SheetflowController::class, 'crear']);
$router->post('/sheetflow/crear', [SheetflowController::class, 'crear']);
$router->get('/sheetflow/abrir', [SheetflowController::class, 'abrir']);
$router->get('/sheetflow/ver', [SheetflowController::class, 'ver']);
$router->get('/sheetflow/descargar', [SheetflowController::class, 'descargar']);
$router->post('/sheetflow/duplicar', [SheetflowController::class, 'duplicar']);
$router->post('/sheetflow/eliminar', [SheetflowController::class, 'eliminar']);
$router->post('/sheetflow/a-vplan', [SheetflowController::class, 'aVplan']);
$router->post('/api/sheetflow/guardar', [SheetflowController::class, 'guardar']);
$router->post('/api/sheetflow/versiones', [SheetflowController::class, 'versiones']);
$router->post('/api/sheetflow/restaurar', [SheetflowController::class, 'restaurar']);
$router->post('/api/sheetflow/version', [SheetflowController::class, 'version']);
$router->post('/api/sheetflow/datos', [SheetflowController::class, 'datos']);
$router->post('/api/sheetflow/imagen', [SheetflowController::class, 'imagen']);

$router->get('/simbolos', [SimboloController::class, 'index']);
$router->post('/simbolos/guardar', [SimboloController::class, 'guardar']);
$router->post('/simbolos/eliminar', [SimboloController::class, 'eliminar']);
$router->post('/simbolos/cajetin', [SimboloController::class, 'guardarCajetin']);
$router->post('/simbolos/cajetin/eliminar', [SimboloController::class, 'eliminarCajetin']);
$router->post('/simbolos/estampa', [EstampaController::class, 'guardar']);
$router->post('/simbolos/estampa/eliminar', [EstampaController::class, 'eliminar']);
$router->post('/simbolos/estampa/duplicar', [EstampaController::class, 'duplicar']);
$router->post('/simbolos/estampa/plantilla', [EstampaController::class, 'plantilla']);
$router->post('/api/estampas/imagen', [EstampaController::class, 'imagen']);
$router->post('/api/estampas/vista', [EstampaController::class, 'vista']);
$router->post('/api/estampas/textos', [EstampaController::class, 'textos']);
$router->get('/simbolos/exportar', [SimboloController::class, 'exportar']);

// View360
$router->get('/inconsistencias', [InconsistenciasController::class, 'index']);
$router->get('/api/inconsistencias/contexto', [InconsistenciasController::class, 'contexto']);
$router->post('/api/inconsistencias/resultado', [InconsistenciasController::class, 'resultado']);
$router->post('/inconsistencias/revisar', [InconsistenciasController::class, 'revisar']);
$router->post('/inconsistencias/vigilar', [InconsistenciasController::class, 'vigilar']);
$router->post('/api/inconsistencias/vigilancia', [InconsistenciasController::class, 'vigilancia']);
$router->post('/inconsistencias/guardar', [InconsistenciasController::class, 'guardarAnalisis']);
$router->post('/inconsistencias/eliminar', [InconsistenciasController::class, 'eliminarAnalisis']);
$router->post('/inconsistencias/aceptar', [InconsistenciasController::class, 'aceptar']);
$router->post('/inconsistencias/rechazar', [InconsistenciasController::class, 'rechazar']);
$router->post('/inconsistencias/reabrir', [InconsistenciasController::class, 'reabrir']);
$router->post('/inconsistencias/corregir', [InconsistenciasController::class, 'corregir']);
$router->get('/inconsistencias/editor', [InconsistenciasController::class, 'editor']);
$router->post('/inconsistencias/impacto', [InconsistenciasController::class, 'impacto']);
$router->post('/inconsistencias/calcular-fin', [InconsistenciasController::class, 'calcularFin']);
$router->post('/inconsistencias/grupo', [InconsistenciasController::class, 'grupo']);
$router->get('/inconsistencias/exportar', [InconsistenciasController::class, 'exportar']);
$router->get('/api/ia/consultas', [ConsultasIAController::class, 'catalogo']);
$router->post('/api/ia/consulta', [ConsultasIAController::class, 'ejecutar']);
$router->post('/api/ia/orden/contexto', [OrdenesIAController::class, 'contexto']);
$router->post('/api/ia/orden/preparar', [OrdenesIAController::class, 'preparar']);
$router->post('/api/ia/orden/confirmar', [OrdenesIAController::class, 'confirmar']);
$router->post('/api/ia/orden/deshacer', [OrdenesIAController::class, 'deshacer']);
$router->get('/api/ia/ordenes', [OrdenesIAController::class, 'recientes']);
$router->get('/api/ia/decisiones', [DecisionesController::class, 'lista']);
$router->post('/api/ia/decisiones/ensayar', [DecisionesController::class, 'ensayar']);
$router->post('/api/ia/decisiones/resolver', [DecisionesController::class, 'resolver']);
$router->post('/api/ia/decisiones/deshacer', [DecisionesController::class, 'deshacer']);
$router->post('/api/ia/ronda/iniciar', [DecisionesController::class, 'iniciarRonda']);
$router->post('/api/ia/ronda/cerrar', [DecisionesController::class, 'cerrarRonda']);
$router->get('/api/ia/herramientas', [InformesIAController::class, 'herramientas']);
$router->get('/api/ia/centro', [AppIAController::class, 'centro']);
$router->get('/api/ia/analisis', [AppIAController::class, 'analisis']);
$router->get('/api/ia/pendientes', [AppIAController::class, 'pendientes']);
$router->get('/api/ia/auditoria', [AppIAController::class, 'auditoria']);
$router->post('/api/ia/biblioteca', [AppIAController::class, 'biblioteca']);
$router->post('/api/ia/contexto', [InformesIAController::class, 'contexto']);
$router->post('/api/ia/resultado', [InformesIAController::class, 'resultado']);
$router->get('/api/ia/dias-sin-reporte', [InformesIAController::class, 'diasSinReporte']);
$router->get('/api/ia/informe', [InformesIAController::class, 'informe']);
$router->post('/api/ia/informe-resolver', [InformesIAController::class, 'resolver']);
$router->post('/api/ia/grabacion', [InformesIAController::class, 'grabacion']);
$router->get('/api/ia/evidencia', [InformesIAController::class, 'evidencia']);
$router->get('/api/duracion-sugerida', [InformesIAController::class, 'duracionSugerida']);
$router->get('/grabaciones', [InformesIAController::class, 'grabaciones']);
$router->get('/grabaciones/audio', [InformesIAController::class, 'audio']);
$router->post('/grabaciones/eliminar', [InformesIAController::class, 'eliminarGrabacion']);
$router->get('/informes-ia', [InformesIAController::class, 'index']);
$router->post('/informes-ia/generar', [InformesIAController::class, 'generar']);
$router->get('/informes-ia/ver', [InformesIAController::class, 'ver']);
$router->get('/informes-ia/pdf', [InformesIAController::class, 'pdf']);
$router->post('/informes-ia/estado', [InformesIAController::class, 'estado']);
$router->post('/informes-ia/eliminar', [InformesIAController::class, 'eliminar']);
$router->post('/informes-ia/aplicar', [InformesIAController::class, 'aplicar']);
$router->get('/revisiones', [RevisionController::class, 'index']);
$router->post('/api/revisiones/marcar', [RevisionController::class, 'marcar']);
$router->get('/api/revisiones/resumen', [RevisionController::class, 'resumen']);
$router->get('/normativa', [NormativaController::class, 'index']);
$router->post('/normativa/subir', [NormativaController::class, 'subir']);
$router->get('/normativa/documento', [NormativaController::class, 'documento']);
$router->get('/normativa/ver', [NormativaController::class, 'ver']);
$router->get('/normativa/pdf', [NormativaController::class, 'pdf']);
$router->post('/normativa/reindexar', [NormativaController::class, 'reindexar']);
$router->post('/normativa/eliminar', [NormativaController::class, 'eliminar']);
$router->get('/normativa/vinculos', [NormativaController::class, 'vinculos']);
$router->get('/normativa/por-elemento', [NormativaController::class, 'porElemento']);
$router->post('/normativa/resolver', [NormativaController::class, 'resolver']);
$router->post('/normativa/quitar', [NormativaController::class, 'quitar']);
$router->post('/normativa/agregar', [NormativaController::class, 'agregar']);
$router->post('/normativa/sugerir', [NormativaController::class, 'sugerir']);
$router->get('/mapa-avance', [MapaAvanceController::class, 'index']);
$router->post('/mapa-avance/ajustes', [MapaAvanceController::class, 'ajustes']);
$router->post('/mapa-avance/mapear', [MapaAvanceController::class, 'mapear']);
$router->post('/mapa-avance/calcular', [MapaAvanceController::class, 'calcular']);
$router->get('/seguridad', [SeguridadController::class, 'index']);
$router->post('/seguridad/permiso', [SeguridadController::class, 'crear']);
$router->post('/seguridad/tipo', [SeguridadController::class, 'crearTipo']);
$router->post('/seguridad/tipo/eliminar', [SeguridadController::class, 'eliminarTipo']);
$router->post('/seguridad/permiso/estado', [SeguridadController::class, 'estado']);
$router->post('/seguridad/medidas', [SeguridadController::class, 'medidas']);
$router->post('/seguridad/permiso/eliminar', [SeguridadController::class, 'eliminar']);
$router->get('/seguridad/permiso/pdf', [SeguridadController::class, 'pdf']);
$router->post('/seguridad/incidente', [SeguridadController::class, 'incidente']);
$router->post('/seguridad/incidente/cerrar', [SeguridadController::class, 'cerrarIncidente']);
$router->post('/seguridad/ats', [SeguridadController::class, 'atsGuardar']);
$router->post('/seguridad/ats/firma', [SeguridadController::class, 'atsFirma']);
$router->post('/seguridad/incidente/accion', [SeguridadController::class, 'incidenteAccion']);
$router->get('/punch', [PunchController::class, 'index']);
$router->get('/punch/ver', [PunchController::class, 'ver']);
$router->post('/punch/guardar', [PunchController::class, 'guardar']);
$router->post('/punch/estado', [PunchController::class, 'estado']);
$router->post('/punch/eliminar', [PunchController::class, 'eliminar']);
$router->post('/punch/categoria', [PunchController::class, 'categoriaGuardar']);
$router->post('/punch/categoria/eliminar', [PunchController::class, 'categoriaEliminar']);
$router->post('/punch/categorias/sugeridas', [PunchController::class, 'categoriasSugeridas']);
$router->get('/punch/inspeccion', [PunchController::class, 'inspeccion']);
$router->post('/punch/inspeccion', [PunchController::class, 'inspeccionar']);
$router->get('/punch/pdf', [PunchController::class, 'pdf']);
$router->get('/plantillas', [PlantillasController::class, 'index']);
$router->post('/plantillas/elegir', [PlantillasController::class, 'elegir']);
$router->post('/plantillas/aplicar', [PlantillasController::class, 'aplicar']);
$router->get('/propuestas-ia', [CentroIAController::class, 'bandeja']);
$router->post('/propuestas-ia/aceptar', [CentroIAController::class, 'aceptar']);
$router->post('/propuestas-ia/rechazar', [CentroIAController::class, 'rechazar']);
$router->post('/propuestas-ia/reabrir', [CentroIAController::class, 'reabrir']);
$router->post('/propuestas-ia/impacto', [CentroIAController::class, 'impacto']);
$router->post('/propuestas-ia/revisar', [CentroIAController::class, 'revisarReglas']);
$router->post('/propuestas-ia/aceptar-lote', [CentroIAController::class, 'aceptarLote']);
$router->post('/propuestas-ia/riesgo', [CentroIAController::class, 'guardarRiesgo']);
$router->get('/resumen-ia', [CentroIAController::class, 'resumen']);
$router->post('/resumen-ia/vigilancia', [CentroIAController::class, 'vigilancia']);
$router->get('/uso-ia', [CentroIAController::class, 'uso']);
$router->get('/calidad-ia', [CentroIAController::class, 'calidad']);
$router->post('/api/ia/uso', [CentroIAController::class, 'registrarUso']);
$router->post('/historial-cambios/revertir', [CentroIAController::class, 'revertirTanda']);
$router->get('/historial-cambios', [CentroIAController::class, 'historial']);
$router->get('/historial-cambios/exportar', [CentroIAController::class, 'exportarHistorial']);
$router->get('/biblioteca-ia', [CentroIAController::class, 'biblioteca']);
$router->post('/biblioteca-ia/guardar', [CentroIAController::class, 'guardarAnalisis']);
$router->post('/biblioteca-ia/eliminar', [CentroIAController::class, 'eliminarAnalisis']);
$router->get('/api/materiales-inteligentes/estado', [MaterialesInteligentesController::class, 'estado']);
$router->post('/api/materiales-inteligentes/activar', [MaterialesInteligentesController::class, 'activar']);
$router->get('/api/materiales-inteligentes/contexto', [MaterialesInteligentesController::class, 'contexto']);
$router->post('/api/materiales-inteligentes/resultado', [MaterialesInteligentesController::class, 'resultado']);
$router->get('/analisis-materiales', [AnalisisMaterialesController::class, 'index']);
$router->get('/api/analisis-materiales/contexto', [AnalisisMaterialesController::class, 'contexto']);
$router->post('/api/analisis-materiales/resultado', [AnalisisMaterialesController::class, 'resultado']);
$router->post('/analisis-materiales/revisar', [AnalisisMaterialesController::class, 'revisar']);
$router->post('/analisis-materiales/inteligentes', [AnalisisMaterialesController::class, 'inteligentes']);
$router->post('/analisis-materiales/guardar', [AnalisisMaterialesController::class, 'guardarAnalisis']);
$router->post('/analisis-materiales/eliminar', [AnalisisMaterialesController::class, 'eliminarAnalisis']);
$router->post('/analisis-materiales/aceptar', [AnalisisMaterialesController::class, 'aceptar']);
$router->post('/analisis-materiales/rechazar', [AnalisisMaterialesController::class, 'rechazar']);
$router->post('/analisis-materiales/reabrir', [AnalisisMaterialesController::class, 'reabrir']);
$router->post('/analisis-materiales/corregir', [AnalisisMaterialesController::class, 'corregir']);
$router->get('/analisis-materiales/editor', [AnalisisMaterialesController::class, 'editor']);
$router->post('/analisis-materiales/grupo', [AnalisisMaterialesController::class, 'grupo']);
$router->get('/analisis-materiales/exportar', [AnalisisMaterialesController::class, 'exportar']);
$router->get('/api/ensamblador/estado', [EnsambladorController::class, 'estado']);
$router->post('/api/ensamblador/subir', [EnsambladorController::class, 'subir']);
$router->post('/api/ensamblador/quitar', [EnsambladorController::class, 'quitar']);
$router->post('/api/ensamblador/contexto', [EnsambladorController::class, 'contexto']);
$router->post('/api/ensamblador/resultado', [EnsambladorController::class, 'resultado']);
$router->get('/api/ensamblador/propuesta', [EnsambladorController::class, 'propuesta']);
$router->post('/api/ensamblador/aplicar', [EnsambladorController::class, 'aplicar']);
$router->post('/api/ensamblador/revertir', [EnsambladorController::class, 'revertir']);
$router->post('/api/ensamblador/rechazar', [EnsambladorController::class, 'rechazar']);
$router->post('/api/ensamblador/plantilla', [EnsambladorController::class, 'guardarPlantilla']);
$router->get('/api/ordenar-ia/propuesta', [EnsambladorController::class, 'ordenarPropuesta']);
$router->post('/api/ordenar-ia/aplicar', [EnsambladorController::class, 'ordenarAplicar']);
$router->post('/api/ordenar-ia/rechazar', [EnsambladorController::class, 'ordenarRechazar']);
$router->post('/api/ordenar-ia/deshacer', [EnsambladorController::class, 'ordenarDeshacer']);
$router->get('/programador', [ProgramadorController::class, 'index']);
$router->get('/api/programador/proyectos', [ProgramadorController::class, 'proyectos']);
$router->get('/api/programador/contexto', [ProgramadorController::class, 'contexto']);
$router->post('/api/programador/integracion', [ProgramadorController::class, 'integracion']);
$router->post('/api/programador/revision', [ProgramadorController::class, 'revision']);
$router->post('/api/programador/propuesta', [ProgramadorController::class, 'propuesta']);
$router->post('/programador/guardar', [ProgramadorController::class, 'guardar']);
$router->post('/programador/aceptar', [ProgramadorController::class, 'aceptar']);
$router->post('/programador/deshacer', [ProgramadorController::class, 'deshacer']);
$router->post('/programador/seguimiento', [ProgramadorController::class, 'seguimiento']);
$router->get('/programador/exportar', [ProgramadorController::class, 'exportar']);
$router->post('/programador/eliminar', [ProgramadorController::class, 'eliminar']);
// Ensamblador de documentos (PDF que une Redactor y Archivo y se mantiene al día)
$router->get('/ensamblador-documentos', [EnsambleController::class, 'index']);
$router->get('/ensamblador-documentos/crear', [EnsambleController::class, 'formulario']);
$router->post('/ensamblador-documentos/crear', [EnsambleController::class, 'formulario']);
$router->get('/ensamblador-documentos/editar', [EnsambleController::class, 'formulario']);
$router->post('/ensamblador-documentos/editar', [EnsambleController::class, 'formulario']);
$router->post('/ensamblador-documentos/subir-pdf', [EnsambleController::class, 'subirPdf']);
$router->post('/ensamblador-documentos/eliminar', [EnsambleController::class, 'eliminar']);
$router->post('/ensamblador-documentos/archivo', [EnsambleController::class, 'guardarEnArchivo']);
$router->get('/ensamblador-documentos/descargar', [EnsambleController::class, 'descargar']);
$router->get('/comparador', [ComparadorController::class, 'index']);
$router->get('/comparador/publico', [ComparadorController::class, 'publico']);
$router->get('/comparador/publico/fuente', [ComparadorController::class, 'publicoFuente']);
$router->get('/comparador/fuente', [ComparadorController::class, 'fuente']);
$router->post('/comparador/compartir', [ComparadorController::class, 'compartir']);
$router->post('/comparador/telegram', [ComparadorController::class, 'telegram']);
$router->get('/comparador/versiones', [ComparadorController::class, 'versiones']);
$router->post('/comparador/restaurar', [ComparadorController::class, 'restaurar']);
$router->get('/comparador/archivo', [ComparadorController::class, 'archivo']);
$router->get('/comparador/guardado/archivo', [ComparadorController::class, 'archivoGuardado']);
$router->get('/comparador/miniatura', [ComparadorController::class, 'miniatura']);
$router->post('/comparador/guardar', [ComparadorController::class, 'guardar']);
$router->post('/comparador/eliminar', [ComparadorController::class, 'eliminar']);
$router->post('/comparador/duplicar', [ComparadorController::class, 'duplicar']);
$router->get('/anotador', [AnotadorController::class, 'index']);
$router->get('/anotador/fuente', [AnotadorController::class, 'fuente']);
$router->get('/anotador/miniatura', [AnotadorController::class, 'miniatura']);
$router->post('/anotador/guardar', [AnotadorController::class, 'guardar']);
$router->post('/anotador/eliminar', [AnotadorController::class, 'eliminar']);
$router->post('/anotador/duplicar', [AnotadorController::class, 'duplicar']);
$router->get('/anotador/versiones', [AnotadorController::class, 'versiones']);
$router->post('/anotador/restaurar', [AnotadorController::class, 'restaurar']);
$router->get('/anotador/imagen', [AnotadorController::class, 'imagenVer']);
$router->post('/anotador/imagen', [AnotadorController::class, 'imagen']);
$router->get('/anotador/firmas', [AnotadorController::class, 'firmas']);
$router->get('/anotador/firma-ver', [AnotadorController::class, 'firmaVer']);
$router->post('/anotador/firma', [AnotadorController::class, 'firma']);
$router->post('/anotador/firmar', [AnotadorController::class, 'firmar']);
$router->post('/anotador/reabrir', [AnotadorController::class, 'reabrir']);
$router->get('/anotador/simbolos', [AnotadorController::class, 'simbolos']);
$router->get('/anotador/estampas', [AnotadorController::class, 'estampas']);
$router->get('/anotador/estampa', [AnotadorController::class, 'estampa']);
$router->get('/traductor', [TraductorController::class, 'index']);
$router->post('/api/traductor/texto', [TraductorController::class, 'texto']);
$router->post('/api/traductor/lista', [TraductorController::class, 'lista']);
$router->post('/api/traductor/documento', [TraductorController::class, 'documento']);
$router->post('/api/traductor/exportar', [TraductorController::class, 'exportar']);
$router->get('/view360', [View360Controller::class, 'index']);
$router->get('/view360/ver', [View360Controller::class, 'ver']);
$router->get('/view360/crear', [View360Controller::class, 'crear']);
$router->post('/view360/crear', [View360Controller::class, 'crear']);
$router->get('/view360/editar', [View360Controller::class, 'editar']);
$router->post('/view360/editar', [View360Controller::class, 'editar']);
$router->post('/api/view360/nota/guardar', [View360Controller::class, 'notaGuardar']);
$router->post('/api/view360/nota/eliminar', [View360Controller::class, 'notaEliminar']);
$router->post('/api/view360/panorama', [View360Controller::class, 'panorama']);
$router->post('/view360/eliminar', [View360Controller::class, 'eliminar']);
$router->post('/api/simbolos/importar', [SimboloController::class, 'importar']);


// ========== AJUSTES Y EXPORTACIÓN ==========
$router->get('/asistente', [AsistenteController::class, 'index']);
$router->post('/asistente/borrador/aplicar', [AsistenteController::class, 'aplicar']);
$router->post('/asistente/borrador/rechazar', [AsistenteController::class, 'rechazar']);
$router->post('/asistente/eliminar', [AsistenteController::class, 'eliminar']);
$router->get('/sistema', [SistemaController::class, 'ajustes']);
$router->post('/sistema/sesiones/cerrar', [SesionController::class, 'adminCerrar']);
$router->post('/sistema/android/subir', [AndroidController::class, 'subir']);
$router->post('/sistema/android/eliminar', [AndroidController::class, 'eliminar']);
$router->get('/api/android/version', [AndroidController::class, 'version']);
$router->get('/api/android/descargar', [AndroidController::class, 'descargar']);
$router->post('/sistema/respaldo/crear', [SistemaController::class, 'respaldoCrear']);
$router->post('/sistema/respaldo/programar', [SistemaController::class, 'respaldoProgramar']);
$router->get('/sistema/respaldo/descargar', [SistemaController::class, 'respaldoDescargar']);
$router->post('/sistema/herramienta', [SistemaController::class, 'herramientaGuardar']);
$router->post('/sistema/herramienta/eliminar', [SistemaController::class, 'herramientaEliminar']);
$router->post('/sistema/instalador/subir', [SistemaController::class, 'instaladorSubir']);
$router->post('/sistema/instalador/eliminar', [SistemaController::class, 'instaladorEliminar']);
$router->get('/api/escritorio/version', [EscritorioApiController::class, 'version']);
$router->get('/api/escritorio/descargar', [EscritorioApiController::class, 'descargar']);
$router->get('/sistema/instalador', [SistemaController::class, 'instalador']);
$router->post('/sistema/respaldo/eliminar', [SistemaController::class, 'respaldoEliminar']);
$router->post('/sistema/respaldo/restaurar', [SistemaController::class, 'respaldoRestaurar']);
$router->get('/ajustes', [AjustesController::class, 'index']);
$router->post('/ajustes/jornada', [AjustesController::class, 'guardarJornada']);
$router->post('/ajustes/calendario', [AjustesController::class, 'calendarioGuardar']);
$router->post('/ajustes/calendario/jornada', [AjustesController::class, 'calendarioJornada']);
$router->post('/ajustes/calendario/festivo', [AjustesController::class, 'calendarioFestivo']);
$router->post('/ajustes/calendario/festivo/eliminar', [AjustesController::class, 'calendarioFestivoEliminar']);
$router->post('/ajustes/registros', [AjustesController::class, 'guardarRegistros']);
$router->post('/ajustes/tema', [AjustesController::class, 'guardarTema']);
$router->post('/ajustes/colores-avance', [AjustesController::class, 'guardarColoresAvance']);
$router->post('/ajustes/subactividades', [AjustesController::class, 'guardarSubactividades']);
$router->post('/ajustes/festivo/agregar', [AjustesController::class, 'agregarFestivo']);
$router->post('/ajustes/almacenamiento', [AjustesController::class, 'guardarAlmacenamiento']);
$router->post('/ajustes/accesos', [AjustesController::class, 'guardarAccesos']);
$router->post('/ajustes/festivo/eliminar', [AjustesController::class, 'eliminarFestivo']);
$router->post('/ajustes/respaldo/crear', [AjustesController::class, 'respaldoCrear']);
$router->post('/ajustes/respaldo/restaurar', [AjustesController::class, 'respaldoRestaurar']);
$router->post('/ajustes/respaldo/eliminar', [AjustesController::class, 'respaldoEliminar']);
$router->post('/ajustes/respaldo/automatico', [AjustesController::class, 'respaldoAutomatico']);
$router->get('/ajustes/respaldo/descargar', [AjustesController::class, 'respaldoDescargar']);
$router->get('/api/empezar/estado', [Controllers\EmpezarController::class, 'estado']);
$router->post('/api/empezar/festivo', [Controllers\EmpezarController::class, 'festivo']);
$router->post('/api/empezar/partida', [Controllers\EmpezarController::class, 'partida']);
$router->post('/api/empezar/persona', [Controllers\EmpezarController::class, 'persona']);
$router->post('/api/empezar/material', [Controllers\EmpezarController::class, 'material']);
$router->post('/api/empezar/contrato', [Controllers\EmpezarController::class, 'contrato']);
$router->post('/api/empezar/documento', [Controllers\EmpezarController::class, 'documento']);
$router->get('/exportar', [AjustesController::class, 'exportarIndex']);
$router->post('/exportar/generar', [AjustesController::class, 'exportar']);
$router->post('/exportar/todo', [AjustesController::class, 'exportarTodo']);

// API de la app Android (Fase 1): token de dispositivo, sin cookie ni CSRF
if (\Classes\AppApi::esDeLaApi()) \Classes\AppApi::despachar();
// API REST (Fase 5.1): con token, sin sesión ni CSRF; atiende la petición completa
if (\Classes\ApiRest::esDeLaApi()) \Classes\ApiRest::despachar();
// Bot de Telegram: Telegram llama aquí (secreto en cabecera, sin sesión ni CSRF)
if (\Classes\Telegram::esWebhook()) \Classes\Telegram::atender();

csrf_verificar();   // todo POST necesita el código de la sesión

// Sesiones y dispositivos: si el usuario cerró esta sesión desde Ajustes, se corta aquí.
$rutaSesion = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (is_auth() && $rutaSesion !== '/logout' && !\Classes\Sesiones::tocar()) {
    $quiereJson = str_starts_with($rutaSesion, '/api/') || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    $_SESSION = [];
    session_destroy();
    if ($quiereJson) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'codigo' => 'sesion_revocada', 'error' => 'La sesión se cerró desde otro dispositivo. Vuelve a iniciar sesión.'], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: /login?sesion=cerrada');
    }
    exit;
}

// Contraseña inicial o temporal: no se puede usar la plataforma hasta cambiarla.
if (is_auth() && debe_cambiar_password()) {
    $rutaPw = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (!in_array($rutaPw, ['/cuenta/password', '/logout', '/idioma'], true)) {
        if (str_starts_with($rutaPw, '/api/')) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Debes cambiar la contraseña inicial antes de continuar']);
        } else {
            header('Location: /cuenta/password?obligatorio=1');
        }
        exit;
    }
}

// El demo no se indexa en buscadores y es de solo lectura: ninguna escritura sale de esa cuenta
// (defensa central, no depende de que cada controlador se acuerde).
if (is_auth() && es_demo()) {
    header('X-Robots-Tag: noindex, nofollow');
}
if (is_auth() && es_demo() && !in_array(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), ['GET', 'HEAD', 'OPTIONS'], true)) {
    $rutaDemo = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (!in_array($rutaDemo, ['/logout', '/login', '/idioma', '/contacto'], true)) {
        if (str_starts_with($rutaDemo, '/api/')) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'El demo es de solo lectura']);
        } else {
            header('Location: /proyectos?error=' . urlencode('El demo es de solo lectura'));
        }
        exit;
    }
}

// Organización en solo lectura (trial vencido, suspendida, cancelada o fin de plan + gracia):
// se permite consultar, exportar y eliminar; se bloquean altas, ediciones y subidas.
if (is_auth() && !is_admin() && org_solo_lectura()) {
    $metodoOrg = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($metodoOrg, ['GET', 'HEAD', 'OPTIONS'], true)) {
        $rutaOrg = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $permitidasOrg = ['/logout', '/login', '/idioma', '/contacto', '/cuenta/password'];
        if (!in_array($rutaOrg, $permitidasOrg, true) && !str_contains($rutaOrg, '/eliminar')) {
            if (str_starts_with($rutaOrg, '/api/')) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Tu organización está en solo lectura. Reactiva el plan para hacer cambios.']);
            } else {
                header('Location: /proyectos?error=' . urlencode('Tu organización está en solo lectura. Reactiva el plan para hacer cambios.'));
            }
            exit;
        }
    }
}

// Funciones que dependen del plan (IA y marca): se validan en el servidor, no solo en el menú.
if (is_auth() && !is_admin() && ($orgPlan = organizacion_actual())) {
    $rutaPlan = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $prefijosIA = ['/propuestas-ia', '/resumen-ia', '/uso-ia', '/calidad-ia', '/api/ia', '/biblioteca-ia', '/informes-ia', '/programador', '/api/programador'];
    $tocaIA = false;
    foreach ($prefijosIA as $pref) {
        if (str_starts_with($rutaPlan, $pref)) { $tocaIA = true; break; }
    }
    $sinIA = $tocaIA && !$orgPlan->permite('ia');
    $sinMarca = str_starts_with($rutaPlan, '/marca') && !$orgPlan->permite('marca');
    $sinAPI = str_starts_with($rutaPlan, '/integraciones') && !$orgPlan->permite('api');
    if ($sinIA || $sinMarca || $sinAPI) {
        $msgPlan = $sinIA ? 'El plan de tu organización no incluye las herramientas de IA.'
            : ($sinMarca ? 'El plan de tu organización no incluye la marca del cliente.'
            : 'El plan de tu organización no incluye integraciones ni API. Amplía el plan para usarlas.');
        if (str_starts_with($rutaPlan, '/api/')) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $msgPlan]);
        } else {
            header('Location: /proyectos?error=' . urlencode($msgPlan));
        }
        exit;
    }
}

// Borrar es solo del dueño (y del admin): el colaborador puede crear y editar, pero no eliminar.
if (is_auth() && es_colaborador() && es_ruta_de_borrado($_SERVER['REQUEST_URI'] ?? '/')) {
    if (str_starts_with(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '', '/api/')) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Solo el dueño del proyecto puede eliminar']);
    } else {
        header('Location: /proyectos?error=' . urlencode('Solo el dueño del proyecto puede eliminar'));
    }
    exit;
}
// Un visitante solo entra a las herramientas que se le permitieron (también por enlace directo o API)
if (is_auth() && is_visitante() && !herramienta_permitida(herramienta_de_ruta($_SERVER['REQUEST_URI'] ?? '/'))) {
    if (str_starts_with(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '', '/api/')) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'No tienes acceso a esta herramienta']);
    } else {
        header('Location: /proyectos?error=' . urlencode('No tienes acceso a esa herramienta'));
    }
    exit;
}
// Clima automático sin cron: pasada la hora, la primera visita de un ADMIN lo dispara al terminar su petición
// (en clúster lo hace el CronJob telegram-clima; esto es la red local sin clúster — solo admin, no cualquier sesión)
if (is_admin() && \Classes\ClimaAuto::pendiente()) {
    register_shutdown_function(function () {
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        try { \Classes\ClimaAuto::ejecutarSiToca(); } catch (\Throwable $e) { error_log('Clima automático: ' . $e->getMessage()); }
    });
}
// Resumen de la obra sin cron: igual que el clima, pero solo si entra un admin pasada la hora
if (is_admin() && \Classes\ResumenObra::pendiente()) {
    register_shutdown_function(function () {
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        try { \Classes\ResumenObra::ejecutarSiToca(); } catch (\Throwable $e) { error_log('Resumen de obra: ' . $e->getMessage()); }
    });
}
// Seguimiento de pendientes sin cron: pasada la hora, la primera visita de un admin lo sincroniza al terminar
if (is_admin() && \Classes\Seguimiento::pendiente()) {
    register_shutdown_function(function () {
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        try { \Classes\Seguimiento::ejecutarSiToca(); } catch (\Throwable $e) { error_log('Seguimiento programado: ' . $e->getMessage()); }
    });
}
// Recordatorios de restricciones sin cron: igual que el clima, solo si entra un admin pasada la hora
if (is_admin() && \Classes\RestriccionesAvisos::pendiente()) {
    register_shutdown_function(function () {
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        try { \Classes\RestriccionesAvisos::ejecutarSiToca(); } catch (\Throwable $e) { error_log('Recordatorios de restricciones: ' . $e->getMessage()); }
    });
}
// Respaldo diario sin cron: si el admin entra después de la hora programada y falta el de hoy, se hace al terminar la petición
if (is_auth() && is_admin() && \Classes\Respaldo::pendiente()) {
    register_shutdown_function(function () {
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        try { \Classes\Respaldo::ejecutarSiToca(); } catch (\Throwable $e) { error_log('Respaldo programado: ' . $e->getMessage()); }
    });
}
// Respaldo nocturno de cada proyecto (23:30): lo dispara la primera petición de cualquier usuario después de esa hora si no hay cron
if (is_auth() && \Classes\RespaldoProyecto::pendiente()) {
    register_shutdown_function(function () {
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        try { \Classes\RespaldoProyecto::ejecutarSiToca(); } catch (\Throwable $e) { error_log('Respaldo de proyectos: ' . $e->getMessage()); }
    });
}
// Recorrido automático de actividades vencidas sin iniciar: se ejecuta antes de pintar la página
// del proyecto para que las fechas y el aviso ya salgan al día, una sola vez al día por proyecto.
if (is_auth() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $rutaRec = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $pidRec = filter_var($_GET['proyecto'] ?? 0, FILTER_VALIDATE_INT);
    if ($pidRec && !str_starts_with($rutaRec, '/api/') && !isset($_GET['recorrido'])) {
        try { \Classes\RecorridoAutomatico::ejecutarSiToca((int)$pidRec, false, 'web'); } catch (\Throwable $e) { error_log('Recorrido automático web: ' . $e->getMessage()); }
    }
}
$router->comprobarRutas();
