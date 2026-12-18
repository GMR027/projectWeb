<?php
/** Comparación de líneas base en PDF (segmentado por secciones). Lo usa Classes\Exportadores\LineaBasePdfExporter. */
$r = $cmp['resumen'];
$signo = fn(int $n) => ($n > 0 ? '+' : '') . $n;
$fmt = fn(?string $f) => $f ? formatear_fecha($f) : '—';
$causas = ['oc' => 'Orden de cambio', 'material' => 'Material en riesgo', 'sin_justificar' => 'Sin justificar'];
$etqEstado = ['igual' => 'Sin cambios', 'movida' => 'Movida', 'nueva' => $esHoy ? 'Nueva' : 'Nueva en B', 'eliminada' => $esHoy ? 'Eliminada' : 'Solo en A'];
// Escala del Gantt del PDF
$fechas = [];
foreach ($filas as $f) foreach (['base_inicio', 'base_fin', 'inicio', 'fin'] as $k) if (!empty($f[$k])) $fechas[] = $f[$k];
$min = $fechas ? min($fechas) : date('Y-m-d');
$max = $fechas ? max($fechas) : date('Y-m-d');
$total = max(1, (int)((strtotime($max) - strtotime($min)) / 86400) + 1);
$pos = fn(string $d) => round((strtotime($d) - strtotime($min)) / 86400 / $total * 100, 2);
$ancho = fn(string $a, string $b) => max(0.8, round(((strtotime($b) - strtotime($a)) / 86400 + 1) / $total * 100, 2));
$cambiosRuta = count($r['criticas_entran']) + count($r['criticas_salen']);
$hayContrato = !empty($cmp['contrato']);
$nContrato = $hayContrato ? count($cmp['contrato']) : 0;
$nCrit = $cambiosRuta;
$nAct = count($filas);
$nMat = count($materiales);
$seccionesIndice = [
    ['01', 'Contra el contrato', $nContrato ? $nContrato . ' fecha(s) contractual(es)' : 'Sin fechas contractuales'],
    ['02', 'Ruta crítica', $nCrit ? $nCrit . ' cambio(s): ' . count($r['criticas_entran']) . ' entra(n) · ' . count($r['criticas_salen']) . ' sale(n)' : 'Sin cambios en la ruta crítica'],
    ['03', 'Programa comparado (Gantt)', $nAct . ' fila(s) · ' . ($soloCambios ? 'solo cambios' : 'todas las actividades')],
    ['04', 'Detalle de actividades', $nAct . ' fila(s) con fechas, desviaciones y estado'],
    ['05', 'Materiales', $nMat ? $nMat . ' material(es) con cambios' : 'Sin cambios en materiales'],
];
$pieTexto = $proyecto->nombre . ' · Comparación de líneas base · ' . $generado . etiqueta_corte_exportacion();
?>
<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><style>
    @page { margin: 26px 26px 38px 26px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.6px; color: #1f2937; }
    h1 { font-size: 17px; margin: 0 0 2px; color: #ffffff; letter-spacing: .2px; }
    h2 { font-size: 10px; margin: 0; color: #0f172a; }
    h3 { font-size: 9px; margin: 0 0 3px; color: #0f172a; }
    .sub { color: #475569; font-size: 7.4px; margin-bottom: 7px; line-height: 1.4; }
    .portada { page-break-after: always; }
    .portada-banda { background: #0f172a; color: #ffffff; padding: 13px 15px 12px; margin-bottom: 9px; }
    .portada-banda .kicker { font-size: 6.4px; letter-spacing: 1.2px; color: #94a3b8; text-transform: uppercase; margin-bottom: 3px; }
    .portada-banda .proy { font-size: 8.4px; color: #e2e8f0; margin-top: 3px; }
    .meta { width: 100%; border-collapse: collapse; margin-bottom: 9px; }
    .meta td { border: 1px solid #cbd5e1; padding: 3px 5px; font-size: 7px; }
    .meta td.k { background: #f1f5f9; color: #475569; font-weight: bold; width: 13%; white-space: nowrap; }
    .ab-cards { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 10px; }
    .ab-cards td { vertical-align: top; }
    .ab-card { border: 1px solid #cbd5e1; border-left: 3px solid #64748b; padding: 7px 9px; background: #f8fafc; width: 46%; }
    .ab-card.b { border-left-color: #0284c7; background: #f0f9ff; }
    .ab-etq { display: block; font-size: 6.2px; font-weight: bold; letter-spacing: .8px; color: #64748b; text-transform: uppercase; margin-bottom: 2px; }
    .ab-card strong { display: block; font-size: 10px; color: #0f172a; margin-bottom: 2px; }
    .ab-card small { display: block; color: #475569; font-size: 6.8px; }
    .ab-flecha { width: 4%; text-align: center; font-size: 15px; color: #64748b; padding-top: 14px; }
    .portada-sub { font-size: 10px; margin: 10px 0 5px; padding-bottom: 2px; border-bottom: 1.4px solid #f97316; color: #0f172a; }
    .kpis { width: 100%; border-collapse: collapse; margin: 5px 0 8px; }
    .kpis td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: center; background: #f8fafc; width: 25%; }
    .kpis strong { display: block; font-size: 12px; color: #0f172a; }
    .kpis small { display: block; color: #64748b; font-size: 6.8px; margin-top: 1px; }
    table.t { width: 100%; border-collapse: collapse; margin: 3px 0 7px; }
    table.t th, table.t td { border: 1px solid #cbd5e1; padding: 2.5px 4px; vertical-align: top; }
    table.t th { background: #1e293b; color: #fff; font-size: 6.8px; text-align: left; }
    table.t th.c { text-align: center; }
    table.t thead { display: table-header-group; }
    table.t tr { page-break-inside: avoid; }
    table.t tbody tr:nth-child(even) td { background: #f8fafc; }
    .indice td { font-size: 7.2px; }
    .indice .num { font-family: 'DejaVu Sans Mono', monospace; font-weight: bold; color: #f97316; width: 7%; }
    .indice .sec { font-weight: bold; color: #0f172a; width: 26%; }
    .nota-portada { margin-top: 10px; padding: 6px 8px; border: 1px dashed #cbd5e1; background: #f8fafc; color: #475569; font-size: 6.8px; line-height: 1.45; }
    .seccion { margin-top: 7px; }
    .seccion-nueva { page-break-before: always; margin-top: 0; }
    .seccion-cab { border-bottom: 1.4px solid #f97316; padding-bottom: 4px; margin-bottom: 6px; page-break-after: avoid; }
    .sec-num { display: inline-block; width: 18px; height: 18px; line-height: 18px; text-align: center; border-radius: 9px; background: #f97316; color: #ffffff; font-size: 7.5px; font-weight: bold; vertical-align: middle; margin-right: 5px; }
    .sec-tit { display: inline-block; vertical-align: middle; width: 80%; }
    .sec-tit p { margin: 1px 0 0; color: #64748b; font-size: 6.9px; }
    .sec-chip { display: inline-block; float: right; margin-top: 2px; padding: 1.5px 5px; border: 1px solid #cbd5e1; border-radius: 7px; background: #f1f5f9; color: #475569; font-size: 6.4px; font-weight: bold; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 6.8px; }
    .muted { color: #64748b; }
    .num { text-align: right; white-space: nowrap; }
    .tag { display: inline-block; padding: 1px 4px; border-radius: 6px; font-size: 6.3px; font-weight: bold; }
    .tag-ok { background: #dcfce7; color: #166534; }
    .tag-crit { background: #fee2e2; color: #991b1b; }
    .tag-info { background: #e0f2fe; color: #075985; }
    .gantt-tabla { width: 100%; border-collapse: collapse; }
    .gantt-tabla td { border-top: 1px solid #e2e8f0; padding: 2px 3px; vertical-align: middle; }
    .gantt-eje td { border-top: 0; border-bottom: 1px solid #cbd5e1; padding-bottom: 2px; font-size: 6.4px; color: #64748b; font-family: 'DejaVu Sans Mono', monospace; }
    .gantt-eje .eje-fechas { width: 100%; border-collapse: collapse; }
    .gantt-eje .eje-fechas td { border: 0; padding: 0; }
    .gantt-eje .der { text-align: right; }
    .gantt-etq { width: 33%; font-size: 6.8px; }
    .gantt-etq small { color: #64748b; font-size: 6.2px; }
    .gantt-pista { width: 67%; }
    .pista { position: relative; height: 13px; background: #f8fafc; border: 0.5px solid #cbd5e1; }
    .barra-base { position: absolute; top: 2px; height: 4px; background: #94a3b8; }
    .barra-act { position: absolute; top: 7px; height: 5px; background: #0284c7; }
    .barra-crit { background: #dc2626; }
    .leyenda { font-size: 6.8px; color: #475569; margin: 2px 0 5px; }
    .caja-muestra { display: inline-block; width: 12px; height: 5px; vertical-align: middle; margin: 0 2px 0 6px; }
    .crit-grid { width: 100%; border-collapse: collapse; }
    .crit-grid > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 6px 0 0; }
    .crit-grid > tbody > tr > td + td { padding: 0 0 0 6px; }
    .crit-caja { border: 1px solid #e2e8f0; border-radius: 4px; padding: 5px 7px; background: #f8fafc; min-height: 22px; }
    .crit-caja h3 { font-size: 8px; margin-bottom: 3px; }
    .crit-caja ul { margin: 0; padding-left: 12px; }
    .crit-caja li { margin: 1.5px 0; font-size: 6.9px; }
    .vacio { color: #64748b; padding: 7px 8px; border: 1px dashed #cbd5e1; background: #f8fafc; font-size: 7px; border-radius: 4px; }
    .estado-pill { display: inline-block; padding: 1px 5px; border-radius: 7px; font-size: 6.2px; font-weight: bold; }
    .est-movida { background: #fef3c7; color: #92400e; }
    .est-nueva { background: #dcfce7; color: #166534; }
    .est-eliminada { background: #fee2e2; color: #991b1b; }
    .est-igual { background: #f1f5f9; color: #64748b; }
</style></head>
<body>

<!-- ================= PORTADA / RESUMEN ================= -->
<div class="portada">
    <div class="portada-banda">
        <div class="kicker">ProjectWeb · Programación de obra</div>
        <h1>Comparación de líneas base</h1>
        <div class="proy"><?php echo s($proyecto->nombre); ?><?php echo $proyecto->codigo ? ' · ' . s($proyecto->codigo) : ''; ?></div>
    </div>

    <table class="meta">
        <tr>
            <td class="k">Generado</td><td><?php echo s($generado); ?></td>
            <td class="k">Corte</td><td><?php echo corte_exportacion_visible() ? s(date('d/m/Y', strtotime(fecha_referencia_exportacion()))) : '—'; ?></td>
            <td class="k">Filtro</td><td><?php echo $soloCambios ? 'Solo actividades con cambios' : 'Todas las actividades'; ?></td>
        </tr>
    </table>

    <table class="ab-cards">
        <tr>
            <td class="ab-card">
                <span class="ab-etq">A · Origen</span>
                <strong><?php echo s($linea->nombre); ?></strong>
                <small>Guardada el <?php echo s($fmt(substr((string)$linea->creado, 0, 10))); ?> · <?php echo (int)$linea->total_actividades; ?> actividades<?php if (!empty($linea->total_subactividades)): ?> · <?php echo (int)$linea->total_subactividades; ?> subactividades<?php endif; ?></small>
            </td>
            <td class="ab-flecha">→</td>
            <td class="ab-card b">
                <span class="ab-etq">B · Destino</span>
                <strong><?php echo s($nombreDer); ?></strong>
                <small><?php if ($contra): ?>Guardada el <?php echo s($fmt(substr((string)$contra->creado, 0, 10))); ?> · <?php echo (int)$contra->total_actividades; ?> actividades<?php else: ?>Programa actual en vivo<?php endif; ?></small>
            </td>
        </tr>
    </table>

    <h2 class="portada-sub">Resumen ejecutivo</h2>
    <table class="kpis">
        <tr>
            <td><strong><?php echo $signo((int)$r['d_fin']); ?> d</strong>Fecha de término<small><?php echo s($fmt($r['fin_base'])); ?> → <?php echo s($fmt($r['fin_actual'])); ?> (días hábiles)</small></td>
            <td><strong><?php echo (int)$r['movida']; ?></strong>Nodos movidos<small><?php echo (int)$r['nueva']; ?> nueva(s) · <?php echo (int)$r['eliminada']; ?> eliminada(s)</small></td>
            <?php if ($esHoy): ?>
            <td><strong><?php echo (int)$r['oc'] + (int)$r['material']; ?></strong>Justificadas<small><?php echo (int)$r['oc']; ?> por orden de cambio · <?php echo (int)$r['material']; ?> por material</small></td>
            <td><strong><?php echo (int)$r['sin_justificar']; ?></strong>Sin justificar<small>cambios sin orden de cambio</small></td>
            <?php else: ?>
            <td><strong><?php echo $cambiosRuta; ?></strong>Cambios en ruta crítica<small><?php echo count($r['criticas_entran']); ?> entra(n) · <?php echo count($r['criticas_salen']); ?> sale(n)</small></td>
            <td><strong><?php echo $nMat; ?></strong>Materiales con cambios<small>fechas o cantidades distintas</small></td>
            <?php endif; ?>
        </tr>
    </table>

    <h2 class="portada-sub">Contenido del reporte</h2>
    <table class="t indice">
        <thead><tr><th style="width:7%">N°</th><th style="width:28%">Sección</th><th>Contenido</th></tr></thead>
        <tbody>
        <?php foreach ($seccionesIndice as [$num, $titulo, $detalle]): ?>
            <tr><td class="num mono"><?php echo s($num); ?></td><td class="sec"><?php echo s($titulo); ?></td><td><?php echo s($detalle); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="nota-portada">
        <strong>Cómo leer este reporte:</strong> cada sección corresponde a un bloque de la comparación entre el programa A y el programa B.
        En el Gantt, la barra gris representa A y la barra azul representa B; en rojo se marca la ruta crítica actual.
        Los desfases se expresan en días hábiles del calendario del proyecto; un valor positivo indica que la actividad de B queda después de A.
        <?php if ($esHoy): ?>Las causas «Orden de cambio» y «Material en riesgo» justifican las desviaciones contra el programa actual.<?php else: ?>Al comparar dos líneas base no se calculan justificaciones de órdenes de cambio ni materiales.<?php endif; ?>
    </div>
</div>

<!-- ================= 01 CONTRATO ================= -->
<div class="seccion">
    <div class="seccion-cab">
        <span class="sec-num">01</span>
        <div class="sec-tit"><h2>Contra el contrato</h2><p>Fechas contractuales tomadas de los documentos (Ensamblador). Un desfase positivo significa que el programa queda después de la fecha del contrato.</p></div>
        <span class="sec-chip"><?php echo $nContrato; ?> fecha(s)</span>
    </div>
    <?php if (!$hayContrato): ?>
        <div class="vacio">Sin fechas contractuales registradas para este proyecto.</div>
    <?php else: ?>
    <table class="t">
        <thead><tr><th>Fecha contractual</th><th>Contrato</th><th>A · <?php echo s($linea->nombre); ?></th><th>B · <?php echo s($nombreDer); ?></th><th>Penalización</th></tr></thead>
        <tbody>
        <?php foreach ($cmp['contrato'] as $c):
            $celda = fn(?string $f, ?int $d) => $f ? s($fmt($f)) . ($d !== null && $d > 0 ? ' <span class="tag tag-crit">+' . (int)$d . ' d</span>' : ($d !== null ? ' <span class="muted">' . (int)$d . ' d</span>' : '')) : '—';
        ?>
            <tr>
                <td><?php echo s($c['nombre']); ?><?php echo $c['actividad'] ? ' <span class="muted">(' . s($c['actividad']) . ')</span>' : ''; ?></td>
                <td class="mono"><?php echo s($fmt($c['fecha'])); ?></td>
                <td class="mono"><?php echo $celda($c['base'], $c['d_base']); ?></td>
                <td class="mono"><?php echo $celda($c['actual'], $c['d_actual']); ?></td>
                <td><?php echo $c['penalizacion'] !== '' ? s($c['penalizacion']) : '—'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<!-- ================= 02 RUTA CRÍTICA ================= -->
<div class="seccion">
    <div class="seccion-cab">
        <span class="sec-num">02</span>
        <div class="sec-tit"><h2>Ruta crítica</h2><p>Actividades que entran o salen de la ruta crítica entre el programa A y el programa B.</p></div>
        <span class="sec-chip"><?php echo $nCrit; ?> cambio(s)</span>
    </div>
    <?php if (!$nCrit): ?>
        <div class="vacio"><?php echo $r['hay_ruta_critica'] ? 'Sin cambios en la ruta crítica entre A y B.' : 'La ruta crítica no se compara porque las dependencias de obra están apagadas o sin relaciones.'; ?></div>
    <?php else: ?>
    <table class="crit-grid"><tr>
        <td><div class="crit-caja"><h3><span class="tag tag-crit">Entra</span> A la ruta crítica (<?php echo count($r['criticas_entran']); ?>)</h3>
            <?php if ($r['criticas_entran']): ?><ul><?php foreach ($r['criticas_entran'] as $f): ?><li><span class="mono"><?php echo s($f['codigo']); ?></span> <?php echo s($f['nombre']); ?></li><?php endforeach; ?></ul><?php else: ?><span class="muted">Ninguna</span><?php endif; ?>
        </div></td>
        <td><div class="crit-caja"><h3><span class="tag tag-ok">Sale</span> De la ruta crítica (<?php echo count($r['criticas_salen']); ?>)</h3>
            <?php if ($r['criticas_salen']): ?><ul><?php foreach ($r['criticas_salen'] as $f): ?><li><span class="mono"><?php echo s($f['codigo']); ?></span> <?php echo s($f['nombre']); ?></li><?php endforeach; ?></ul><?php else: ?><span class="muted">Ninguna</span><?php endif; ?>
        </div></td>
    </tr></table>
    <?php endif; ?>
</div>

<!-- ================= 03 PROGRAMA COMPARADO (GANTT) ================= -->
<div class="seccion seccion-nueva">
    <div class="seccion-cab">
        <span class="sec-num">03</span>
        <div class="sec-tit"><h2>Programa comparado (Gantt)</h2><p>Barras de fechas de A contra B. Cada fila indica el estado y, si cambió, el desfase de inicio y fin.</p></div>
        <span class="sec-chip"><?php echo $nAct; ?> fila(s)</span>
    </div>
    <?php if (!$filas): ?>
        <div class="vacio">El programa de destino es igual a <?php echo s($linea->nombre); ?>; no hay cambios con los filtros actuales.</div>
    <?php else: ?>
    <div class="leyenda"><span class="caja-muestra" style="background:#94a3b8"></span><?php echo s($linea->nombre); ?> (A) <span class="caja-muestra" style="background:#0284c7"></span><?php echo s($contra ? $contra->nombre . ' (B)' : 'Programa actual'); ?> <span class="caja-muestra" style="background:#dc2626"></span>ruta crítica</div>
    <table class="gantt-tabla">
        <tr class="gantt-eje">
            <td></td>
            <td><table class="eje-fechas"><tr><td><?php echo s($fmt($min)); ?></td><td class="der"><?php echo s($fmt($max)); ?></td></tr></table></td>
        </tr>
        <?php foreach ($filas as $f): ?>
        <tr>
            <td class="gantt-etq">
                <?php echo marca_subactividad(($f['tipo'] ?? '') === 'subactividad'); ?><span class="mono"><?php echo s($f['codigo']); ?></span> <?php echo s($f['nombre']); ?><br>
                <small><?php echo s($etqEstado[$f['estado']] ?? $f['estado']); ?><?php if ($f['estado'] === 'movida'): ?> · inicio <?php echo $signo((int)$f['d_inicio']); ?> d · fin <?php echo $signo((int)$f['d_fin']); ?> d<?php endif; ?></small>
            </td>
            <td class="gantt-pista">
                <div class="pista">
                    <?php if ($f['base_inicio']): ?><div class="barra-base" style="left:<?php echo $pos($f['base_inicio']); ?>%;width:<?php echo $ancho($f['base_inicio'], $f['base_fin']); ?>%"></div><?php endif; ?>
                    <?php if ($f['inicio']): ?><div class="barra-act<?php echo $f['critica_ahora'] ? ' barra-crit' : ''; ?>" style="left:<?php echo $pos($f['inicio']); ?>%;width:<?php echo $ancho($f['inicio'], $f['fin']); ?>%"></div><?php endif; ?>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</div>

<!-- ================= 04 DETALLE DE ACTIVIDADES ================= -->
<div class="seccion seccion-nueva">
    <div class="seccion-cab">
        <span class="sec-num">04</span>
        <div class="sec-tit"><h2>Detalle de actividades</h2><p>Fechas de origen y destino, desviaciones en días hábiles, estado y causa de cada actividad y subactividad.</p></div>
        <span class="sec-chip"><?php echo $nAct; ?> fila(s)</span>
    </div>
    <?php if (!$filas): ?>
        <div class="vacio">Sin actividades para mostrar con los filtros actuales.</div>
    <?php else: ?>
    <table class="t">
        <thead>
            <tr>
                <th rowspan="2" style="width:8%">Código</th>
                <th rowspan="2" style="width:23%">Actividad / partida</th>
                <th colspan="2" class="c">A · <?php echo s($linea->nombre); ?></th>
                <th colspan="2" class="c">B · <?php echo s($nombreDer); ?></th>
                <th colspan="3" class="c">Desviación (días hábiles)</th>
                <th rowspan="2" style="width:9%">Estado</th>
                <th rowspan="2" style="width:8%">Causa</th>
            </tr>
            <tr>
                <th style="width:8%">Inicio</th><th style="width:8%">Fin</th>
                <th style="width:8%">Inicio</th><th style="width:8%">Fin</th>
                <th style="width:6%">Δ inicio</th><th style="width:6%">Δ fin</th><th style="width:6%">Δ dur.</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($filas as $f): ?>
            <tr>
                <td class="mono"><?php echo s($f['codigo']); ?></td>
                <td><?php echo marca_subactividad(($f['tipo'] ?? '') === 'subactividad'); ?><strong><?php echo s($f['nombre']); ?></strong><br><span class="muted"><?php echo s($f['partida']); ?></span></td>
                <td class="mono"><?php echo s($fmt($f['base_inicio'])); ?></td>
                <td class="mono"><?php echo s($fmt($f['base_fin'])); ?></td>
                <td class="mono"><?php echo s($fmt($f['inicio'])); ?></td>
                <td class="mono"><?php echo s($fmt($f['fin'])); ?></td>
                <td class="num mono"><?php echo $f['estado'] === 'movida' ? $signo((int)$f['d_inicio']) : '—'; ?></td>
                <td class="num mono"><?php echo $f['estado'] === 'movida' ? $signo((int)$f['d_fin']) : '—'; ?></td>
                <td class="num mono"><?php echo $f['estado'] === 'movida' && (int)$f['d_dur'] !== 0 ? $signo((int)$f['d_dur']) : '—'; ?></td>
                <td><span class="estado-pill est-<?php echo s($f['estado']); ?>"><?php echo s($etqEstado[$f['estado']] ?? $f['estado']); ?></span></td>
                <td><?php echo $f['causa'] ? s(($causas[$f['causa']] ?? $f['causa']) . ($f['detalle'] ? ' ' . $f['detalle'] : '')) : '—'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<!-- ================= 05 MATERIALES ================= -->
<div class="seccion seccion-nueva">
    <div class="seccion-cab">
        <span class="sec-num">05</span>
        <div class="sec-tit"><h2>Materiales</h2><p>Materiales cuyas fechas de compra o entrega, o su cantidad, cambiaron entre A y B.</p></div>
        <span class="sec-chip"><?php echo $nMat; ?> cambio(s)</span>
    </div>
    <?php if (!$materiales): ?>
        <div class="vacio">Sin cambios en fechas o cantidades de materiales entre el programa A y el programa B.</div>
    <?php else: ?>
    <table class="t">
        <thead><tr><th>Material</th><th>Compra A</th><th>Compra B</th><th>Entrega A</th><th>Entrega B</th><th>Cantidad A</th><th>Cantidad B</th></tr></thead>
        <tbody>
        <?php foreach ($materiales as $m): ?>
            <tr>
                <td><?php echo s($m['nombre']); ?></td>
                <td class="mono"><?php echo s($fmt($m['base_compra'])); ?></td>
                <td class="mono"><?php echo s($fmt($m['compra'])); ?></td>
                <td class="mono"><?php echo s($fmt($m['base_entrega'])); ?></td>
                <td class="mono"><?php echo s($fmt($m['entrega'])); ?></td>
                <td class="num mono"><?php echo $m['base_cantidad'] !== null ? s(rtrim(rtrim((string)$m['base_cantidad'], '0'), '.')) : '—'; ?></td>
                <td class="num mono"><?php echo $m['cantidad'] !== null ? s(rtrim(rtrim((string)$m['cantidad'], '0'), '.')) : '—'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<script type="text/php">
if (isset($pdf)) {
    $font = $fontMetrics->get_font("DejaVu Sans", "normal");
    $texto = <?php echo json_encode($pieTexto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> . " · Página {PAGE_NUM} de {PAGE_COUNT}";
    $ancho = $fontMetrics->get_text_width($texto, $font, 6.5);
    $pdf->page_text(($pdf->get_width() - $ancho) / 2, $pdf->get_height() - 18, $texto, $font, 6.5, [0.39, 0.45, 0.55]);
}
</script>
</body>
</html>
