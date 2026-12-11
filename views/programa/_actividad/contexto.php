<?php
/**
 * Contexto compartido de la ficha de actividad (página completa y modal).
 *
 * Espera, en alta y edición:
 *   $proyecto, $partidas, $actividad, $alertas, $calendarios, $frentes,
 *   $catalogo, $seleccion, $roles, $gestionarMateriales, $sugeridas (alta).
 * En edición, además:
 *   $partida, $subactividades, $hojaSubactividades, $subEstado, $subError,
 *   $conceptosActividad, $conceptosCatalogo, $conceptoResumen, $fechasSugeridas.
 */
$alertas = $alertas ?? [];
$calendarios = $calendarios ?? [];
$frentes = $frentes ?? [];
$catalogo = $catalogo ?? [];
$seleccion = $seleccion ?? [];
$roles = $roles ?? [];
$gestionarMateriales = $gestionarMateriales ?? false;

$esEdicion = !empty($actividad->id);
$camposCp = \Classes\CamposPersonalizados::deProyecto((int)$proyecto->id, 'actividad');
$valoresCp = $esEdicion ? \Classes\CamposPersonalizados::valoresDe((int)$proyecto->id, 'actividad', (int)$actividad->id) : [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cp']) && is_array($_POST['cp'])) {
    foreach ($_POST['cp'] as $__idCp => $__valorCp) if (is_string($__valorCp)) $valoresCp[(int)$__idCp] = $__valorCp;
}
$modo = $esEdicion ? 'editar' : 'crear';
$esModal = es_modal();
$esAdmin = is_admin();
$puedeEditar = puede_gestionar_proyecto($proyecto);
// Volver al Programa conservando filtros, búsqueda y vista (si el enlace lo trae).
$volverSolicitado = volver_programa_valido($_GET['volver'] ?? ($_POST['volver'] ?? ($volver ?? '')), (int)$proyecto->id);
$volverPrograma = $volverSolicitado !== ''
    ? $volverSolicitado
    : '/programa?proyecto=' . (int)$proyecto->id . ($esEdicion ? '&foco=a' . (int)$actividad->id : '');

$subactividades = $subactividades ?? [];
$hojaSubactividades = $hojaSubactividades ?? null;
$subEstado = $subEstado ?? '';
$subError = $subError ?? '';
$subCount = count($subactividades);
$tieneSubactividades = $subCount > 0;

$conceptosActividad = $conceptosActividad ?? [];
$conceptosCatalogo = $conceptosCatalogo ?? [];
$conceptoResumen = $conceptoResumen ?? ['conceptos' => 0, 'suma' => 0.0, 'programado' => 0.0, 'pendiente' => 0.0, 'actividades' => 0];
$conceptosCount = count($conceptosActividad);
$conceptosImporte = 0.0;
foreach ($conceptosActividad as $__concepto) {
    $conceptosImporte += (float)($__concepto['importe'] ?? 0);
}
$puedeConceptos = $esEdicion && puede_gestionar_conceptos($proyecto);

$restricciones = $esEdicion ? array_values(array_filter($actividad->getRestricciones(), fn($r) => empty($r->subactividad_id))) : [];
$restriccionesTotal = count($restricciones);
$restriccionesActivas = 0;
foreach ($restricciones as $__restriccion) {
    if (($__restriccion->estado ?? '') === 'activa') $restriccionesActivas++;
}

$materialesCount = (!empty($gestionarMateriales) && empty($actividad->sin_material)) ? count($seleccion) : 0;

$normativaVinculos = [];
$normativaDocs = [];
if ($esAdmin) {
    $normativaDocs = \Classes\Normativa::listar((int)$proyecto->id);
    if ($esEdicion) {
        $normativaVinculos = \Classes\Normativa::deEntidad((int)$proyecto->id, 'actividad', (int)$actividad->id);
    }
}
$normativaCount = count($normativaVinculos);

$partida = $partida ?? null;
if (!$partida && !empty($actividad->partida_id)) {
    $partida = \Model\Partida::find((int)$actividad->partida_id);
}

$estadoAct = \Classes\EstadoActividad::opcion($actividad->status ?? 'no_iniciada');

$finTexto = '—';
if ($esEdicion) {
    $finTexto = $actividad->esHito() ? formatear_fecha($actividad->fecha_inicio) : formatear_fecha($actividad->fecha_fin);
    if ($finTexto === '') $finTexto = '—';
}

$abrirAvanzado = false;
foreach (['restriccion_tipo', 'restriccion_fecha', 'restriccion_motivo', 'orden', 'icono'] as $__campo) {
    if (!empty($alertas['error_campo'][$__campo])) $abrirAvanzado = true;
}
if (!$abrirAvanzado && $esEdicion) {
    if (($actividad->restriccion_tipo ?? 'ninguna') !== 'ninguna'
        || !empty($actividad->restriccion_fecha)
        || !empty($actividad->restriccion_motivo)
        || !empty($actividad->icono)) {
        $abrirAvanzado = true;
    }
}

$abrirConceptos = isset($_GET['concepto_ok']) || isset($_GET['concepto_error']) || isset($_GET['cant']) || isset($_GET['cant_error']);
$abrirRestricciones = !empty($_GET['restriccion']);
$abrirSubactividades = $tieneSubactividades || $subEstado !== '' || $subError !== '';

$foco = '';
if ($abrirConceptos) $foco = 'conceptos';
elseif ($abrirRestricciones) $foco = 'restricciones';
elseif ($subEstado !== '' || $subError !== '') $foco = 'subactividades';

$tabParam = is_string($_GET['tab'] ?? null) ? (string)$_GET['tab'] : '';
$tabsValidas = ['general', 'materiales', 'conceptos', 'restricciones', 'subactividades', 'normativa'];
$tabInicial = in_array($tabParam, $tabsValidas, true) ? $tabParam : 'general';
// Las secciones de recursos y control solo existen cuando la actividad ya se guardó.
if (!$esEdicion && in_array($tabInicial, ['conceptos', 'restricciones', 'subactividades'], true)) $tabInicial = 'general';
if ($tabParam === '' && in_array($foco, ['conceptos', 'restricciones', 'subactividades'], true)) $tabInicial = $foco;
if (!$esAdmin && $tabInicial === 'normativa') $tabInicial = 'general';
if (!empty($alertas['error_campo'])) $tabInicial = 'general';

$actDatos = [
    'modo' => $modo,
    'esModal' => $esModal,
    'proyecto' => (int)$proyecto->id,
    'actividad' => (int)($actividad->id ?? 0),
    'sugeridas' => $esEdicion ? [] : ($sugeridas ?? []),
    'tabInicial' => $tabInicial,
    'foco' => $foco,
    'errorCampos' => array_keys($alertas['error_campo'] ?? []),
];
?>
