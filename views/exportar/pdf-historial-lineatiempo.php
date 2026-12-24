<?php
// Reporte PDF del historial de cambios de la Línea de tiempo.
// Lo usa Classes\Exportadores\HistorialLineatiempoPdfExporter.
// Variables: $proyecto, $datos (estado, capturas, filtros, eventos, total_eventos, resumen, comparacion, generado, fecha_emision)
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$fd = fn($f) => ($f && $f !== '0000-00-00') ? date('d/m/Y', strtotime((string)$f)) : '—';
$fh = fn($f) => $f ? date('d/m/Y H:i', strtotime((string)$f)) : '—';
$signed = fn($n) => ((int)$n > 0 ? '+' : '') . (int)$n;
$efecto = function (int $desp, int $dur): string {
    $p = [];
    if ($desp !== 0) $p[] = (($desp > 0) ? '+' : '') . $desp . ' d inicio';
    if ($dur !== 0) $p[] = (($dur > 0) ? '+' : '') . $dur . ' d duración';
    return $p ? implode(' · ', $p) : '—';
};
$resumen = $datos['resumen'];
$estado = $datos['estado'];
$comparacion = $datos['comparacion'];
$eventos = $datos['eventos'];
$filtros = $datos['filtros'];

$filtrosTxt = [];
if (!empty($filtros['captura_id'])) {
    $capSel = $comparacion['captura']['id'] ?? (int)$filtros['captura_id'];
    $filtrosTxt[] = 'Captura #' . $capSel;
}
if (!empty($filtros['motivo']) && \Classes\MonitoreoLineatiempo::motivoValido((string)$filtros['motivo'])) {
    $filtrosTxt[] = 'Motivo: ' . \Classes\MonitoreoLineatiempo::etiquetaMotivo((string)$filtros['motivo']);
}
if (!empty($filtros['usuario_id'])) {
    $nomU = '';
    foreach ($resumen['usuarios'] as $u) {
        if ((int)($u['usuario_id'] ?? 0) === (int)$filtros['usuario_id']) { $nomU = $u['nombre']; break; }
    }
    $filtrosTxt[] = 'Usuario: ' . ($nomU !== '' ? $nomU : '#' . (int)$filtros['usuario_id']);
}
if (!empty($filtros['desde'])) $filtrosTxt[] = 'Desde ' . $fd($filtros['desde']);
if (!empty($filtros['hasta'])) $filtrosTxt[] = 'Hasta ' . $fd($filtros['hasta']);
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><style>
    @page { margin: 24px 26px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.4px; color: #1f2937; }
    h1 { margin: 0 0 2px; color: #0f172a; font-size: 16px; }
    h2 { margin: 13px 0 5px; padding-bottom: 2px; border-bottom: 1.5px solid #f97316; color: #0f172a; font-size: 11px; }
    .sub { margin-bottom: 7px; color: #475569; font-size: 8px; line-height: 1.45; }
    .sub b { color: #0f172a; }
    .kpis { width: 100%; margin: 6px 0 8px; border-collapse: collapse; }
    .kpis td { padding: 5px 7px; border: 1px solid #cbd5e1; background: #f8fafc; text-align: center; }
    .kpis strong { display: block; color: #0f172a; font-size: 13px; }
    .kpis span { color: #64748b; font-size: 7.5px; }
    table.t { width: 100%; margin: 3px 0 7px; border-collapse: collapse; }
    table.t th, table.t td { padding: 3px 5px; border: 1px solid #cbd5e1; vertical-align: top; }
    table.t th { background: #1e293b; color: #fff; font-size: 7.4px; text-align: left; }
    table.t tr:nth-child(even) td { background: #f8fafc; }
    table.t thead { display: table-header-group; }
    table.t tr { page-break-inside: avoid; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 7.4px; }
    .muted { color: #64748b; }
    .nowrap { white-space: nowrap; }
    .right { text-align: right; }
    .center { text-align: center; }
    .motivo { display: inline-block; padding: 1px 5px; border-radius: 99px; border: 1px solid #cbd5e1; background: #f1f5f9; font-size: 7px; font-weight: bold; }
    .m-propio { background: #fff7ed; border-color: #fdba74; color: #9a3412; }
    .m-cliente { background: #eff6ff; border-color: #93c5fd; color: #1e40af; }
    .m-restriccion { background: #fefce8; border-color: #fde047; color: #854d0e; }
    .m-vencida { background: #fef2f2; border-color: #fca5a5; color: #991b1b; }
    .m-otro { background: #ecfeff; border-color: #67e8f9; color: #155e75; }
    .m-sin_motivo { background: #f1f5f9; border-style: dashed; color: #475569; }
    .aviso { padding: 7px 9px; border: 1px dashed #cbd5e1; border-radius: 5px; background: #f8fafc; color: #475569; font-size: 8px; }
    .evento-afect { margin-top: 7px; padding: 5px 7px; border: 1px solid #e2e8f0; border-left: 3px solid #f97316; border-radius: 4px; background: #fff; page-break-inside: avoid; }
    .evento-afect .cab { margin-bottom: 3px; color: #0f172a; font-size: 8px; font-weight: bold; }
    .evento-afect .cab small { color: #64748b; font-weight: normal; }
    .pie { margin-top: 11px; color: #64748b; font-size: 7.2px; text-align: center; }
</style></head>
<body>
<h1>Historial de la Línea de tiempo</h1>
<div class="sub">
    <strong><?php echo $e($proyecto->nombre); ?></strong>
    <?php echo $proyecto->codigo ? ' · ' . $e($proyecto->codigo) : ''; ?>
    <?php echo $proyecto->empresa ? ' · ' . $e($proyecto->empresa) : ''; ?>
    · Generado el <?php echo $e($datos['generado']); ?>
    · Emisión: <?php echo $e($fd($datos['fecha_emision'])); ?><?php echo $e(etiqueta_corte_exportacion()); ?>
    <?php if ($filtrosTxt): ?><br><b>Filtros:</b> <?php echo $e(implode(' · ', $filtrosTxt)); ?><?php endif; ?>
    <br><b>Grabación:</b> <?php echo $estado['activo'] ? 'activa' : 'en pausa'; ?>
    <?php if (!empty($estado['iniciado_en'])): ?> · desde <?php echo $e($fh($estado['iniciado_en'])); ?><?php endif; ?>
    <?php if (!empty($estado['iniciado_por'])): ?> · por <?php echo $e($estado['iniciado_por']); ?><?php endif; ?>
    · capturas: <?php echo count($datos['capturas']); ?>
</div>

<table class="kpis">
    <tr>
        <td><strong><?php echo (int)$resumen['total_eventos']; ?></strong><span>cambios registrados</span></td>
        <td><strong><?php echo (int)$resumen['nodos_afectados']; ?></strong><span>actividades / subactividades afectadas</span></td>
        <td><strong><?php echo $e($signed($resumen['dias_movidos'])); ?></strong><span>días de inicio movidos (neto)</span></td>
        <td><strong><?php echo $e($signed($resumen['cambio_duracion'])); ?></strong><span>días de duración (neto)</span></td>
        <td><strong><?php echo (int)$resumen['total_afectados']; ?></strong><span>movimientos en cascada</span></td>
    </tr>
</table>

<h2>Resumen por motivo</h2>
<table class="t">
    <thead><tr><th style="width:54%">Motivo</th><th class="right" style="width:12%">Cambios</th><th class="right" style="width:14%">% del total</th><th class="right" style="width:20%">Días movidos (neto)</th></tr></thead>
    <tbody>
    <?php foreach ($resumen['por_motivo'] as $pm): ?>
        <tr>
            <td><span class="motivo m-<?php echo $e($pm['clave']); ?>"><?php echo $e($pm['titulo']); ?></span></td>
            <td class="right"><?php echo (int)$pm['total']; ?></td>
            <td class="right"><?php echo number_format((float)$pm['porcentaje'], 1); ?>%</td>
            <td class="right"><?php echo $pm['total'] ? $e($signed($pm['dias'])) : '—'; ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<?php if (!empty($resumen['top_actividades'])): ?>
<h2>Actividades con más cambios</h2>
<table class="t">
    <thead><tr><th style="width:12%">Código</th><th style="width:38%">Actividad</th><th style="width:28%">Partida</th><th class="right" style="width:10%">Cambios</th><th class="right" style="width:12%">Días movidos</th></tr></thead>
    <tbody>
    <?php foreach ($resumen['top_actividades'] as $a): ?>
        <tr>
            <td class="mono"><?php echo $e($a['codigo']); ?></td>
            <td><?php echo $e($a['nombre']); ?><?php if ($a['nodo_tipo'] === 'subactividad'): ?> <span class="muted">(subactividad)</span><?php endif; ?></td>
            <td><?php echo $e($a['partida']); ?></td>
            <td class="right"><?php echo (int)$a['cambios']; ?></td>
            <td class="right"><?php echo $a['dias'] !== 0 ? $e($signed($a['dias'])) : '—'; ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<?php if (!empty($resumen['usuarios'])): ?>
<h2>Usuarios que registraron cambios</h2>
<table class="t">
    <thead><tr><th style="width:70%">Usuario</th><th class="right" style="width:30%">Cambios registrados</th></tr></thead>
    <tbody>
    <?php foreach ($resumen['usuarios'] as $u): ?>
        <tr><td><?php echo $e($u['nombre']); ?></td><td class="right"><?php echo (int)$u['cambios']; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<h2>Captura inicial vs. fechas actuales</h2>
<?php if (!empty($comparacion['captura'])):
    $cap = $comparacion['captura']; ?>
    <div class="sub">
        Captura #<?php echo (int)$cap['id']; ?> del <?php echo $e($fh($cap['creado'])); ?> por <?php echo $e($cap['usuario_nombre']); ?>
        · <?php echo (int)($cap['resumen']['actividades'] ?? 0); ?> actividades y <?php echo (int)($cap['resumen']['subactividades'] ?? 0); ?> subactividades
        · comparada contra las fechas actuales del proyecto
        · <?php echo (int)$comparacion['total']; ?> diferencia(s)
    </div>
    <?php if (!empty($comparacion['filas'])): ?>
        <table class="t">
            <thead><tr><th style="width:9%">Código</th><th style="width:24%">Actividad</th><th style="width:15%">Partida</th>
                <th style="width:10%">Inicio captura</th><th style="width:10%">Fin captura</th>
                <th style="width:10%">Inicio actual</th><th style="width:10%">Fin actual</th>
                <th style="width:12%">Efecto</th></tr></thead>
            <tbody>
            <?php foreach ($comparacion['filas'] as $f): ?>
                <tr>
                    <td class="mono"><?php echo $e($f['codigo']); ?></td>
                    <td><?php echo $e($f['nombre']); ?></td>
                    <td><?php echo $e($f['partida']); ?></td>
                    <td class="nowrap"><?php echo $fd($f['fecha_inicio_antes']); ?></td>
                    <td class="nowrap"><?php echo $fd($f['fecha_fin_antes']); ?></td>
                    <td class="nowrap"><?php echo $fd($f['fecha_inicio_despues']); ?></td>
                    <td class="nowrap"><?php echo $fd($f['fecha_fin_despues']); ?></td>
                    <td><?php echo $e($f['situacion'] === 'fechas' ? $efecto((int)$f['desplazamiento_dias'], (int)$f['cambio_duracion_dias']) : $f['situacion_titulo']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <div class="aviso">Sin diferencias de fechas entre la captura y las fechas actuales del proyecto.</div>
    <?php endif; ?>
<?php else: ?>
    <div class="aviso">No hay capturas registradas. Activa «Grabar historial» en la Línea de tiempo para guardar una captura inicial.</div>
<?php endif; ?>

<h2>Cronología de cambios</h2>
<?php if ($eventos): ?>
    <table class="t">
        <thead><tr>
            <th style="width:9%">Fecha y hora</th>
            <th style="width:10%">Usuario</th>
            <th style="width:20%">Actividad</th>
            <th style="width:12%">Partida</th>
            <th style="width:11%">Antes</th>
            <th style="width:11%">Después</th>
            <th style="width:10%">Efecto</th>
            <th style="width:9%">Motivo</th>
            <th style="width:8%">Nota</th>
        </tr></thead>
        <tbody>
        <?php foreach ($eventos as $ev): ?>
            <tr>
                <td class="nowrap mono"><?php echo $e($fh($ev['creado'])); ?></td>
                <td><?php echo $e($ev['usuario_nombre']); ?></td>
                <td><span class="mono"><?php echo $e($ev['codigo']); ?></span> <?php echo $e($ev['nombre']); ?><?php if ($ev['nodo_tipo'] === 'subactividad'): ?><br><small class="muted">Subactividad</small><?php endif; ?></td>
                <td><?php echo $e($ev['partida']); ?></td>
                <td class="nowrap"><?php echo $fd($ev['fecha_inicio_antes']); ?><br><?php echo $fd($ev['fecha_fin_antes']); ?></td>
                <td class="nowrap"><?php echo $fd($ev['fecha_inicio_despues']); ?><br><?php echo $fd($ev['fecha_fin_despues']); ?></td>
                <td><?php echo $e($efecto((int)$ev['desplazamiento_dias'], (int)$ev['cambio_duracion_dias'])); ?><?php if ((int)$ev['afectados_total'] > 1): ?><br><small class="muted">+<?php echo (int)$ev['afectados_total'] - 1; ?> afectada(s)</small><?php endif; ?></td>
                <td><span class="motivo m-<?php echo $e($ev['motivo']); ?>"><?php echo $e($ev['motivo_titulo']); ?></span></td>
                <td><?php echo $ev['nota'] !== '' ? $e($ev['nota']) : '—'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <div class="aviso">No hay cambios registrados con los filtros elegidos.</div>
<?php endif; ?>

<?php
$conCascada = array_values(array_filter($eventos, fn($ev) => count($ev['afectados'] ?? []) > 1));
if ($conCascada): ?>
<h2>Anexo · impacto en cascada</h2>
<?php foreach ($conCascada as $ev): ?>
    <div class="evento-afect">
        <div class="cab">
            #<?php echo (int)$ev['id']; ?> · <?php echo $e($fh($ev['creado'])); ?> · <?php echo $e($ev['usuario_nombre']); ?>
            · <span class="mono"><?php echo $e($ev['codigo']); ?></span> <?php echo $e($ev['nombre']); ?>
            · <span class="motivo m-<?php echo $e($ev['motivo']); ?>"><?php echo $e($ev['motivo_titulo']); ?></span>
            <small>(<?php echo count($ev['afectados']); ?> nodos afectados)</small>
        </div>
        <table class="t" style="margin:0">
            <thead><tr><th style="width:18%">Rol</th><th style="width:28%">Nodo</th><th style="width:18%">Antes</th><th style="width:18%">Después</th><th style="width:18%">Efecto</th></tr></thead>
            <tbody>
            <?php foreach ($ev['afectados'] as $af): ?>
                <tr>
                    <td><?php echo $e($af['rol_titulo']); ?></td>
                    <td><span class="mono"><?php echo $e($af['codigo']); ?></span> <?php echo $e($af['nombre']); ?></td>
                    <td class="nowrap"><?php echo $fd($af['fecha_inicio_antes']); ?> → <?php echo $fd($af['fecha_fin_antes']); ?></td>
                    <td class="nowrap"><?php echo $fd($af['fecha_inicio_despues']); ?> → <?php echo $fd($af['fecha_fin_despues']); ?></td>
                    <td><?php echo $e($efecto((int)$af['desplazamiento_dias'], (int)$af['cambio_duracion_dias'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endforeach; ?>
<?php endif; ?>

<div class="pie">Generado por Project Web · Historial de la Línea de tiempo · <?php echo $e($datos['generado']); ?></div>
</body>
</html>
