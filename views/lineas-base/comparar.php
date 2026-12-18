<?php
$pid = s($proyecto->id);
$esHoy = $contra === null;
$nombreDer = $contra ? (string)$contra->nombre : 'Programa actual (hoy)';
$r = $cmp['resumen'] ?? null;
$filas = ($cmp && $soloCambios) ? array_values(array_filter($cmp['filas'], fn($f) => $f['estado'] !== 'igual')) : ($cmp['filas'] ?? []);
$signo = fn(int $n) => ($n > 0 ? '+' : '') . $n;
// Escala del Gantt: de la primera a la última fecha (A o B)
$fechas = [];
foreach ($filas as $f) foreach (['base_inicio', 'base_fin', 'inicio', 'fin'] as $k) if ($f[$k]) $fechas[] = $f[$k];
$min = $fechas ? min($fechas) : date('Y-m-d');
$max = $fechas ? max($fechas) : date('Y-m-d');
$total = max(1, (int)((strtotime($max) - strtotime($min)) / 86400) + 1);
$pos = fn(string $d) => round((strtotime($d) - strtotime($min)) / 86400 / $total * 100, 3);
$ancho = fn(string $a, string $b) => max(0.6, round(((strtotime($b) - strtotime($a)) / 86400 + 1) / $total * 100, 3));
$causas = ['oc' => 'Orden de cambio', 'material' => 'Material en riesgo', 'sin_justificar' => 'Sin justificar'];
$cambiosRuta = $r ? count($r['criticas_entran']) + count($r['criticas_salen']) : 0;
$cambiosMat = count($materiales);
$nFilas = count($filas);
$nContrato = $cmp ? count($cmp['contrato'] ?? []) : 0;
$etqEstado = ['igual' => 'Sin cambios', 'movida' => 'Movida', 'nueva' => $esHoy ? 'Nueva' : 'Nueva en B', 'eliminada' => $esHoy ? 'Eliminada' : 'Solo en A'];
$swap = ($cmp && $contra) ? '/lineas-base/comparar?proyecto=' . $pid . '&a=' . (int)$contra->id . '&b=' . (int)$linea->id . ($soloCambios ? '' : '&todas=1') : null;
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-timeline"></i> <?php echo s($linea->nombre); ?> <small class="text-muted">vs <?php echo s($nombreDer); ?></small></h2>
        <p class="text-muted">
            <strong>A:</strong> guardada el <?php echo formatear_fecha(substr((string)$linea->creado, 0, 10)); ?> · <?php echo (int)$linea->total_actividades; ?> actividades<?php if (!empty($linea->total_subactividades)): ?> · <?php echo (int)$linea->total_subactividades; ?> subactividades<?php endif; ?>
            <?php if ($contra): ?>
                · <strong>B:</strong> guardada el <?php echo formatear_fecha(substr((string)$contra->creado, 0, 10)); ?> · <?php echo (int)$contra->total_actividades; ?> actividades
            <?php else: ?>
                · <strong>B:</strong> programa actual en vivo
            <?php endif; ?>
        </p>
    </div>
    <div class="lb-acciones">
        <?php if (puede_descargar() && $cmp): ?>
        <form method="GET" action="/lineas-base/exportar" class="lb-export">
            <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
            <input type="hidden" name="a" value="<?php echo (int)$linea->id; ?>">
            <input type="hidden" name="b" value="<?php echo $contra ? (int)$contra->id : 'hoy'; ?>">
            <?php if (!$soloCambios): ?><input type="hidden" name="todas" value="1"><?php endif; ?>
            <select name="formato" aria-label="Formato de exportación de la comparación">
                <option value="pdf">PDF</option>
                <option value="xlsx">Excel (.xlsx)</option>
                <option value="ods">LibreOffice (.ods)</option>
            </select>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-file-export"></i> Exportar comparación</button>
        </form>
        <?php endif; ?>
        <a href="/lineas-base?proyecto=<?php echo $pid; ?>" class="btn btn-ghost">← Líneas base</a>
    </div>
</div>

<?php if ($lineas): ?>
<div class="suite-panel lb-comparador">
    <div class="suite-panel-cab">
        <div>
            <h3><i class="fa-solid fa-code-compare"></i> Cambiar comparación</h3>
            <p class="text-muted text-sm">Elige el programa de origen (A) y el de destino (B): una línea base guardada o el programa actual.</p>
        </div>
    </div>
    <div class="suite-panel-cuerpo">
        <form method="GET" action="/lineas-base/comparar" class="lb-cmp-form">
            <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
            <?php if (!$soloCambios): ?><input type="hidden" name="todas" value="1"><?php endif; ?>
            <div class="campo">
                <label for="cmp-a">Desde (A)</label>
                <select id="cmp-a" name="a">
                    <?php foreach (array_reverse($lineas) as $l): ?>
                        <option value="<?php echo (int)$l->id; ?>"<?php echo (int)$l->id === (int)$linea->id ? ' selected' : ''; ?>><?php echo s($l->nombre); ?><?php echo !empty($l->activa) ? ' · activa' : ''; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="campo">
                <label for="cmp-b">Hasta (B)</label>
                <select id="cmp-b" name="b">
                    <option value="hoy"<?php echo $contra === null ? ' selected' : ''; ?>>Programa actual (hoy)</option>
                    <?php foreach ($lineas as $l): ?>
                        <option value="<?php echo (int)$l->id; ?>"<?php echo $contra && (int)$l->id === (int)$contra->id ? ' selected' : ''; ?>><?php echo s($l->nombre); ?><?php echo !empty($l->activa) ? ' · activa' : ''; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-code-compare"></i> Comparar</button>
            <?php if ($swap): ?><a href="<?php echo s($swap); ?>" class="btn btn-ghost"><i class="fa-solid fa-arrows-rotate"></i> Intercambiar A ↔ B</a><?php endif; ?>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($errorExport)): ?>
    <div class="alerta alerta-error" role="alert"><?php echo s($errorExport); ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alerta alerta-error" role="alert"><?php echo s($error); ?></div>
<?php elseif ($cmp && $r): ?>

<div class="suite-kpis" id="sec-resumen">
    <div class="suite-kpi <?php echo $r['d_fin'] > 0 ? 'is-warning' : 'is-success'; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-flag-checkered" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Fecha de término</small><strong><?php echo $signo((int)$r['d_fin']); ?> d</strong><span><?php echo $r['fin_base'] ? formatear_fecha($r['fin_base']) : '—'; ?> → <?php echo $r['fin_actual'] ? formatear_fecha($r['fin_actual']) : '—'; ?> en días hábiles</span></span>
    </div>
    <div class="suite-kpi is-info">
        <span class="suite-kpi-icono"><i class="fa-solid fa-arrows-up-down" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Nodos movidos</small><strong><?php echo (int)$r['movida']; ?></strong><span><?php echo (int)$r['nueva']; ?> nueva(s) · <?php echo (int)$r['eliminada']; ?> eliminada(s)<?php if (!empty($r['total_subactividades'])): ?> · con subactividades<?php endif; ?></span></span>
    </div>
    <?php if ($esHoy): ?>
    <div class="suite-kpi">
        <span class="suite-kpi-icono"><i class="fa-solid fa-file-signature" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Justificadas</small><strong><?php echo (int)$r['oc'] + (int)$r['material']; ?></strong><span><?php echo (int)$r['oc']; ?> por orden de cambio · <?php echo (int)$r['material']; ?> por material</span></span>
    </div>
    <div class="suite-kpi <?php echo $r['sin_justificar'] ? 'is-danger' : 'is-success'; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Sin justificar</small><strong><?php echo (int)$r['sin_justificar']; ?></strong><span>cambios sin orden de cambio</span></span>
    </div>
    <?php else: ?>
    <div class="suite-kpi is-info">
        <span class="suite-kpi-icono"><i class="fa-solid fa-route" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Ruta crítica</small><strong><?php echo $cambiosRuta; ?></strong><span><?php echo count($r['criticas_entran']); ?> entra(n) · <?php echo count($r['criticas_salen']); ?> sale(n)</span></span>
    </div>
    <div class="suite-kpi <?php echo $cambiosMat ? 'is-warning' : 'is-success'; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Materiales con cambios</small><strong><?php echo $cambiosMat; ?></strong><span>fechas o cantidades distintas</span></span>
    </div>
    <?php endif; ?>
</div>

<nav class="lb-indice" aria-label="Secciones del reporte">
    <a href="#sec-resumen"><span>01</span> Resumen</a>
    <a href="#sec-contrato"><span>02</span> Contrato</a>
    <a href="#sec-ruta"><span>03</span> Ruta crítica</a>
    <a href="#sec-gantt"><span>04</span> Gantt</a>
    <a href="#sec-detalle"><span>05</span> Actividades</a>
    <a href="#sec-materiales"><span>06</span> Materiales</a>
</nav>

<div class="suite-panel" id="sec-contrato">
    <div class="suite-panel-cab">
        <div>
            <h3><span class="lb-sec-num">02</span> <i class="fa-solid fa-file-contract"></i> Contra el contrato <span class="suite-chip"><?php echo $nContrato; ?> fecha(s)</span></h3>
            <p class="text-muted text-sm">Fechas contractuales tomadas de los documentos (Ensamblador). Un desfase positivo significa que el programa queda después de la fecha del contrato.</p>
        </div>
    </div>
    <div class="suite-panel-cuerpo">
    <?php if (!$nContrato): ?>
        <p class="text-muted">Sin fechas contractuales registradas para este proyecto.</p>
    <?php else: ?>
    <div class="tabla-wrapper"><table class="tabla">
        <thead><tr><th>Fecha contractual</th><th>Contrato</th><th><?php echo s('A · ' . $linea->nombre); ?></th><th><?php echo s('B · ' . $nombreDer); ?></th><th>Penalización</th></tr></thead>
        <tbody>
        <?php foreach ($cmp['contrato'] as $c):
            $celda = fn(?string $f, ?int $d) => $f ? formatear_fecha($f) . ' <small class="' . ($d > 0 ? 'cb-tag cb-tag-critica' : 'text-muted') . '">' . ($d > 0 ? '+' : '') . $d . ' d</small>' : '—';
        ?>
            <tr>
                <td><?php echo s($c['nombre']); ?><?php echo $c['actividad'] ? ' <small class="text-muted">(' . s($c['actividad']) . ')</small>' : ''; ?></td>
                <td><?php echo formatear_fecha($c['fecha']); ?></td>
                <td><?php echo $celda($c['base'], $c['d_base']); ?></td>
                <td><?php echo $celda($c['actual'], $c['d_actual']); ?></td>
                <td><?php echo $c['penalizacion'] !== '' ? s($c['penalizacion']) : '—'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    </div>
</div>

<div class="suite-panel" id="sec-ruta">
    <div class="suite-panel-cab">
        <div>
            <h3><span class="lb-sec-num">03</span> <i class="fa-solid fa-route"></i> Ruta crítica <span class="suite-chip"><?php echo $cambiosRuta; ?> cambio(s)</span></h3>
            <p class="text-muted text-sm">Actividades que entran o salen de la ruta crítica entre A y B.</p>
        </div>
    </div>
    <div class="suite-panel-cuerpo">
    <?php if (!$cambiosRuta): ?>
        <p class="text-muted"><?php echo $r['hay_ruta_critica'] ? 'Sin cambios en la ruta crítica entre A y B.' : 'La ruta crítica no se compara porque las dependencias de obra están apagadas o sin relaciones.'; ?></p>
    <?php else: ?>
    <div class="lb-ruta-cols">
        <div>
            <h4><span class="cb-tag cb-tag-critica">Entra</span> A la ruta crítica (<?php echo count($r['criticas_entran']); ?>)</h4>
            <?php if ($r['criticas_entran']): ?><ul class="cb-ul"><?php foreach ($r['criticas_entran'] as $f): ?><li><span class="mono"><?php echo s($f['codigo']); ?></span> <?php echo s($f['nombre']); ?></li><?php endforeach; ?></ul><?php else: ?><p class="text-muted">Ninguna</p><?php endif; ?>
        </div>
        <div>
            <h4><span class="cb-tag cb-tag-ok">Sale</span> De la ruta crítica (<?php echo count($r['criticas_salen']); ?>)</h4>
            <?php if ($r['criticas_salen']): ?><ul class="cb-ul"><?php foreach ($r['criticas_salen'] as $f): ?><li><span class="mono"><?php echo s($f['codigo']); ?></span> <?php echo s($f['nombre']); ?></li><?php endforeach; ?></ul><?php else: ?><p class="text-muted">Ninguna</p><?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    </div>
</div>

<div class="suite-panel" id="sec-gantt">
    <div class="suite-panel-cab cb-panel-cab">
        <h3><span class="lb-sec-num">04</span> <i class="fa-solid fa-chart-gantt"></i> Programa comparado (Gantt) <span class="suite-chip"><?php echo $nFilas; ?> fila(s)</span></h3>
        <a href="/lineas-base/comparar?proyecto=<?php echo $pid; ?>&a=<?php echo (int)$linea->id; ?>&b=<?php echo $contra ? (int)$contra->id : 'hoy'; ?><?php echo $soloCambios ? '&todas=1' : ''; ?>" class="btn btn-sm btn-ghost"><?php echo $soloCambios ? 'Mostrar todas las actividades' : 'Mostrar solo las que cambiaron'; ?></a>
    </div>
    <p class="cb-leyenda"><span class="cb-lg cb-lg-base"></span> <?php echo s($linea->nombre); ?> (A) <span class="cb-lg cb-lg-act"></span> <?php echo s($contra ? $contra->nombre . ' (B)' : 'Programa actual'); ?> <span class="cb-lg cb-lg-crit"></span> en ruta crítica</p>
    <div class="suite-panel-cuerpo">
    <?php if (empty($filas)): ?>
        <?php echo estado_vacio('fa-circle-check', 'El programa de destino es igual a ' . $linea->nombre, 'No hay fechas movidas, actividades nuevas ni eliminadas con los filtros actuales.', null, null, '', 'estado-vacio-sm'); ?>
    <?php else: ?>
    <div class="cb-gantt" style="--dias: <?php echo $total; ?>">
        <div class="cb-gantt-eje"><span><?php echo formatear_fecha($min); ?></span><span><?php echo formatear_fecha($max); ?></span></div>
        <?php foreach ($filas as $f): $etqNueva = $esHoy ? 'Nueva' : 'Nueva en B'; $etqElim = $esHoy ? 'Eliminada' : 'Solo en A'; ?>
        <div class="cb-gantt-fila cb-e-<?php echo s($f['estado']); ?><?php echo ($f['tipo'] ?? '') === 'subactividad' ? ' cb-sub' : ''; ?>">
            <div class="cb-gantt-etq" title="<?php echo s($f['partida']); ?>">
                <?php echo marca_subactividad(($f['tipo'] ?? '') === 'subactividad'); ?><span class="mono"><?php echo s($f['codigo']); ?></span> <?php echo s($f['nombre']); ?>
                <small>
                    <?php if ($f['estado'] === 'movida'): ?>
                        inicio <?php echo $signo($f['d_inicio']); ?> d · fin <?php echo $signo($f['d_fin']); ?> d<?php echo $f['d_dur'] ? ' · duración ' . $signo($f['d_dur']) . ' d' : ''; ?>
                    <?php else: echo $f['estado'] === 'nueva' ? $etqNueva : ($f['estado'] === 'eliminada' ? $etqElim : 'Sin cambios'); endif; ?>
                    <?php if ($f['causa']): ?> · <span class="cb-tag cb-tag-<?php echo $f['causa'] === 'sin_justificar' ? 'critica' : 'ok'; ?>"><?php echo s($causas[$f['causa']] ?? $f['causa']); ?><?php echo $f['detalle'] && $f['causa'] === 'oc' ? ' ' . s($f['detalle']) : ''; ?></span><?php endif; ?>
                </small>
            </div>
            <div class="cb-gantt-pista">
                <?php if ($f['base_inicio']): ?><span class="cb-barra cb-barra-base" style="left:<?php echo $pos($f['base_inicio']); ?>%;width:<?php echo $ancho($f['base_inicio'], $f['base_fin']); ?>%"></span><?php endif; ?>
                <?php if ($f['inicio']): ?><span class="cb-barra cb-barra-act<?php echo $f['critica_ahora'] ? ' cb-barra-crit' : ''; ?>" style="left:<?php echo $pos($f['inicio']); ?>%;width:<?php echo $ancho($f['inicio'], $f['fin']); ?>%"></span><?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    </div>
</div>

<div class="suite-panel" id="sec-detalle">
    <div class="suite-panel-cab">
        <div>
            <h3><span class="lb-sec-num">05</span> <i class="fa-solid fa-table-list"></i> Detalle de actividades <span class="suite-chip"><?php echo $nFilas; ?> fila(s)</span></h3>
            <p class="text-muted text-sm">Fechas de origen y destino, desviaciones en días hábiles, estado y causa de cada actividad y subactividad.</p>
        </div>
    </div>
    <div class="suite-panel-cuerpo">
    <?php if (empty($filas)): ?>
        <p class="text-muted">Sin actividades para mostrar con los filtros actuales.</p>
    <?php else: ?>
    <div class="tabla-wrapper"><table class="tabla lb-tabla-detalle">
        <thead>
            <tr>
                <th rowspan="2">Código</th>
                <th rowspan="2">Actividad / partida</th>
                <th colspan="2" class="num">A · <?php echo s($linea->nombre); ?></th>
                <th colspan="2" class="num">B · <?php echo s($nombreDer); ?></th>
                <th colspan="3" class="num">Desviación (días hábiles)</th>
                <th rowspan="2">Estado</th>
                <th rowspan="2">Causa</th>
            </tr>
            <tr>
                <th class="num">Inicio</th><th class="num">Fin</th>
                <th class="num">Inicio</th><th class="num">Fin</th>
                <th class="num">Δ inicio</th><th class="num">Δ fin</th><th class="num">Δ dur.</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($filas as $f): ?>
            <tr>
                <td class="mono"><?php echo s($f['codigo']); ?></td>
                <td><?php echo marca_subactividad(($f['tipo'] ?? '') === 'subactividad'); ?><strong><?php echo s($f['nombre']); ?></strong><br><small class="text-muted"><?php echo s($f['partida']); ?></small></td>
                <td class="mono"><?php echo $f['base_inicio'] ? formatear_fecha($f['base_inicio']) : '—'; ?></td>
                <td class="mono"><?php echo $f['base_fin'] ? formatear_fecha($f['base_fin']) : '—'; ?></td>
                <td class="mono"><?php echo $f['inicio'] ? formatear_fecha($f['inicio']) : '—'; ?></td>
                <td class="mono"><?php echo $f['fin'] ? formatear_fecha($f['fin']) : '—'; ?></td>
                <td class="mono num"><?php echo $f['estado'] === 'movida' ? $signo((int)$f['d_inicio']) : '—'; ?></td>
                <td class="mono num"><?php echo $f['estado'] === 'movida' ? $signo((int)$f['d_fin']) : '—'; ?></td>
                <td class="mono num"><?php echo $f['estado'] === 'movida' && (int)$f['d_dur'] !== 0 ? $signo((int)$f['d_dur']) : '—'; ?></td>
                <td><span class="cb-tag <?php echo ['movida' => 'cb-tag-alta', 'nueva' => 'cb-tag-ok', 'eliminada' => 'cb-tag-critica'][$f['estado']] ?? ''; ?>"><?php echo s($etqEstado[$f['estado']] ?? $f['estado']); ?></span></td>
                <td><?php echo $f['causa'] ? s(($causas[$f['causa']] ?? $f['causa']) . ($f['detalle'] ? ' ' . $f['detalle'] : '')) : '—'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    </div>
</div>

<div class="suite-panel" id="sec-materiales">
    <div class="suite-panel-cab">
        <div>
            <h3><span class="lb-sec-num">06</span> <i class="fa-solid fa-boxes-stacked"></i> Materiales <span class="suite-chip"><?php echo $cambiosMat; ?> cambio(s)</span></h3>
            <p class="text-muted text-sm">Materiales cuyas fechas de compra o entrega, o su cantidad, cambiaron entre A y B.</p>
        </div>
    </div>
    <div class="suite-panel-cuerpo">
    <?php if (!$materiales): ?>
        <p class="text-muted">Sin cambios en fechas o cantidades de materiales entre el programa A y el programa B.</p>
    <?php else: ?>
    <div class="tabla-wrapper"><table class="tabla">
        <thead><tr><th>Material</th><th>Compra (<?php echo $esHoy ? 'base → hoy' : 'A → B'; ?>)</th><th>Entrega (<?php echo $esHoy ? 'base → hoy' : 'A → B'; ?>)</th><th class="hide-m">Cantidad</th></tr></thead>
        <tbody>
        <?php foreach ($materiales as $m): $fmat = fn($d) => $d ? formatear_fecha($d) : '—'; ?>
            <tr><td><?php echo s($m['nombre']); ?></td><td class="mono"><?php echo $fmat($m['base_compra']) . ' → ' . $fmat($m['compra']); ?></td><td class="mono"><?php echo $fmat($m['base_entrega']) . ' → ' . $fmat($m['entrega']); ?></td>
                <td class="mono hide-m"><?php echo $m['base_cantidad'] !== null ? s(rtrim(rtrim((string)$m['base_cantidad'], '0'), '.')) : '—'; ?> → <?php echo $m['cantidad'] !== null ? s(rtrim(rtrim((string)$m['cantidad'], '0'), '.')) : '—'; ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    </div>
</div>

<?php endif; ?>
