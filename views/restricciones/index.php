<?php
/** @var \Model\Proyecto $proyecto @var string $tab @var array $filtros @var array $filas @var array $datos
 *  @var array $resumen @var array $recordatorios @var array $tipos @var array $responsables
 *  @var bool $puedeEditar @var bool $puedeEliminar @var string $ok */
require_once __DIR__ . '/../templates/herramientas-proyecto.php';
$pid = (int)$proyecto->id;
$u = fn(array $extra = []) => '/restricciones?' . http_build_query(['proyecto' => $pid, 'tab' => $tab] + $filtros + $extra);
$qActual = ['proyecto' => $pid, 'tab' => $tab] + array_filter($filtros, fn($v) => $v !== '' && $v !== 0);
if (!empty($lineaId)) $qActual['lb'] = (int)$lineaId;
$export = fn() => '/restricciones/exportar?' . http_build_query($qActual + ['formato' => 'pdf']);
$msgs = ['eliminada' => 'Restricción eliminada. Se guardó en el historial y se quitaron sus anexos y avisos.'];
$estados = ['' => 'Todos', 'activa' => 'Activas', 'vencida' => 'Vencidas', 'resuelta' => 'Resueltas', 'eliminada' => 'Eliminadas'];
?>
<div class="page-header restr-hero">
    <div>
        <span class="adm-eyebrow">Planeación</span>
        <h2><i class="fa-solid fa-triangle-exclamation"></i> Restricciones</h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · control de restricciones de obra, recordatorios e historial permanente</p>
        <div class="restr-hero-meta">
            <span><i class="fa-solid fa-ban"></i> <b><?php echo (int)$resumen['activas']; ?></b> activas</span>
            <span class="<?php echo $resumen['vencidas'] ? 'restr-alerta' : ''; ?>"><i class="fa-solid fa-clock"></i> <b><?php echo (int)$resumen['vencidas']; ?></b> vencidas</span>
            <span><i class="fa-solid fa-bell"></i> <b><?php echo (int)$resumen['recordatorios']; ?></b> recordatorios hoy</span>
            <span><i class="fa-solid fa-clock-rotate-left"></i> <b><?php echo (int)$resumen['eliminadas']; ?></b> en historial</span>
        </div>
    </div>
    <div class="restr-hero-acciones">
        <?php if ($puedeEditar): ?>
            <a href="/programa?proyecto=<?php echo $pid; ?>" class="btn btn-primary btn-sm" title="Elige una actividad en el Programa y usa «Agregar restricción»"><i class="fa-solid fa-plus"></i> Crear desde Programa</a>
        <?php endif; ?>
        <a href="<?php echo s($export()); ?>" class="btn btn-ghost btn-sm"><i class="fa-regular fa-file-pdf"></i> Exportar PDF</a>
    </div>
</div>

<?php if (isset($msgs[$ok])): ?><div class="alerta alerta-exito" role="status"><?php echo s($msgs[$ok]); ?></div><?php endif; ?>
<?php if (texto_param($_GET['creado'] ?? '') === 'restriccion'): ?><div class="alerta alerta-exito" role="status">Restricción creada correctamente.</div><?php endif; ?>

<nav class="restr-tabs" aria-label="Vistas de restricciones">
    <?php foreach (['tablero' => ['fa-chart-pie', 'Tablero'], 'lista' => ['fa-list-check', 'Lista'], 'historial' => ['fa-clock-rotate-left', 'Historial'], 'reporte' => ['fa-chart-line', 'Reporte de impacto']] as $k => [$ic, $lbl]): ?>
        <a href="<?php echo s('/restricciones?' . http_build_query(['proyecto' => $pid, 'tab' => $k])); ?>" class="restr-tab<?php echo $tab === $k ? ' activa' : ''; ?>"><i class="fa-solid <?php echo $ic; ?>"></i> <?php echo s($lbl); ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'tablero'): ?>
    <div class="restr-kpis">
        <div class="restr-kpi"><span class="restr-kpi-ico"><i class="fa-solid fa-ban"></i></span><small>Activas</small><strong><?php echo (int)$resumen['activas']; ?></strong><span><?php echo (int)$resumen['vencidas']; ?> vencida(s)</span></div>
        <div class="restr-kpi <?php echo $resumen['vencidas'] ? 'restr-kpi-alerta' : ''; ?>"><span class="restr-kpi-ico"><i class="fa-solid fa-clock"></i></span><small>Vencidas</small><strong><?php echo (int)$resumen['vencidas']; ?></strong><span>fuera de fecha límite</span></div>
        <div class="restr-kpi"><span class="restr-kpi-ico"><i class="fa-solid fa-bell"></i></span><small>Recordatorios</small><strong><?php echo (int)$resumen['recordatorios']; ?></strong><span>hoy o vencidos</span></div>
        <div class="restr-kpi"><span class="restr-kpi-ico"><i class="fa-solid fa-circle-check"></i></span><small>Resueltas</small><strong><?php echo (int)$resumen['resueltas']; ?></strong><span><?php echo (int)$resumen['proximas']; ?> próximas a vencer</span></div>
        <div class="restr-kpi"><span class="restr-kpi-ico"><i class="fa-solid fa-clock-rotate-left"></i></span><small>Eliminadas</small><strong><?php echo (int)$resumen['eliminadas']; ?></strong><span>guardadas en historial</span></div>
    </div>

    <div class="restr-tablero-grid">
        <section class="card restr-panel">
            <h3><i class="fa-solid fa-chart-simple"></i> Restricciones por tipo</h3>
            <?php if (empty($resumen['por_tipo'])): ?><p class="text-muted">No hay restricciones activas.</p><?php else: ?>
                <ul class="restr-barras">
                    <?php $maxT = max($resumen['por_tipo']); foreach ($resumen['por_tipo'] as $nom => $n): ?>
                        <li><span><?php echo s($nom); ?></span><div class="restr-barra"><i style="width:<?php echo round($n / max(1, $maxT) * 100); ?>%"></i></div><b><?php echo (int)$n; ?></b></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="card restr-panel">
            <h3><i class="fa-solid fa-user-check"></i> Por responsable</h3>
            <?php if (empty($resumen['por_responsable'])): ?><p class="text-muted">Sin restricciones activas asignadas.</p><?php else: ?>
                <ul class="restr-barras">
                    <?php $maxR = max($resumen['por_responsable']); foreach ($resumen['por_responsable'] as $nom => $n): ?>
                        <li><span><?php echo s($nom); ?></span><div class="restr-barra"><i style="width:<?php echo round($n / max(1, $maxR) * 100); ?>%"></i></div><b><?php echo (int)$n; ?></b></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="card restr-panel">
            <h3><i class="fa-solid fa-bell"></i> Recordatorios de hoy y vencidos <b class="restr-chip"><?php echo (int)$recordatorios['total']; ?></b></h3>
            <?php if (empty($recordatorios['items'])): ?><p class="text-muted">Sin recordatorios pendientes.</p><?php else: ?>
                <ul class="restr-recordatorios">
                    <?php foreach (array_slice($recordatorios['items'], 0, 8) as $it): ?>
                        <li><a href="<?php echo s($it['url']); ?>"><i class="fa-solid fa-triangle-exclamation"></i><span><strong><?php echo s($it['titulo']); ?></strong><small><?php echo s($it['sub']); ?></small></span><em class="restr-chip <?php echo $it['chip'] === 'vencida' ? 'restr-chip-rojo' : 'restr-chip-amarillo'; ?>"><?php echo s($it['chip']); ?></em></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <section class="card restr-panel">
        <h3><i class="fa-solid fa-list"></i> Restricciones activas y recientes</h3>
        <?php if (empty($filas)): ?><p class="text-muted">Todavía no hay restricciones activas. Créalas desde el Programa de obra o desde Lookahead.</p><?php else: ?>
            <div class="tabla-wrapper"><table class="tabla">
                <thead><tr><th>Estado</th><th>Tipo</th><th>Actividad</th><th>Descripción</th><th>Responsable</th><th>Límite</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($filas as $f): $rObj = new \Model\Restriccion($f); $desc = \Classes\Restricciones::descripcionCompleta($rObj); ?>
                    <tr>
                        <td><span class="restr-estado restr-estado-<?php echo s($f['vencida'] ? 'vencida' : $f['estado']); ?>"><?php echo s(\Classes\Restricciones::etiquetaEstado($f)); ?></span></td>
                        <td><span class="badge" style="background:<?php echo s(($f['tipo_color'] ?? '#64748b') . '22'); ?>;color:<?php echo s($f['tipo_color'] ?? '#64748b'); ?>"><?php echo s($f['tipo_nombre'] ?? ''); ?></span></td>
                        <td><small class="mono text-muted"><?php echo s($f['act_codigo'] ?? ''); ?></small><br><?php echo s($f['act_nombre'] ?? ''); ?></td>
                        <td><?php echo s(\Classes\Restricciones::corto($desc, 150)); ?></td>
                        <td><?php echo s(\Classes\Restricciones::nombreResponsable($rObj) ?: '—'); ?></td>
                        <td class="mono"><?php echo s(formatear_fecha($f['fecha_limite'] ?? '')); ?><?php if (!empty($f['vencida'])): ?><br><small class="text-danger">vencida</small><?php endif; ?></td>
                        <td class="acciones"><a class="btn btn-xs btn-secondary" href="/restricciones/ver?proyecto=<?php echo $pid; ?>&id=<?php echo (int)$f['id']; ?>">Ver</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <p><a href="<?php echo s('/restricciones?' . http_build_query(['proyecto' => $pid, 'tab' => 'lista'])); ?>">Ver todas las restricciones →</a></p>
        <?php endif; ?>
    </section>
<?php else: ?>
    <div class="suite-panel restr-barra-filtros">
        <form method="get" action="/restricciones" class="restr-filtros">
            <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
            <input type="hidden" name="tab" value="<?php echo s($tab); ?>">
            <label class="restr-busca"><i class="fa-solid fa-magnifying-glass"></i><input type="search" name="q" value="<?php echo s($filtros['q']); ?>" placeholder="Buscar código, descripción, actividad o tipo…" aria-label="Buscar restricciones"></label>
            <select name="tipo" aria-label="Tipo de restricción">
                <option value="">Todos los tipos</option>
                <?php foreach ($tipos as $t): ?><option value="<?php echo (int)$t->id; ?>"<?php echo (int)$filtros['tipo'] === (int)$t->id ? ' selected' : ''; ?>><?php echo s($t->nombre); ?></option><?php endforeach; ?>
            </select>
            <select name="estado" aria-label="Estado">
                <?php foreach ($estados as $k => $lbl): ?><option value="<?php echo s($k); ?>"<?php echo $filtros['estado'] === $k ? ' selected' : ''; ?>><?php echo s($lbl); ?></option><?php endforeach; ?>
            </select>
            <?php if ($tab !== 'historial'): ?>
            <select name="responsable" aria-label="Responsable">
                <option value="">Todos los responsables</option>
                <?php foreach ($responsables as $resp): ?><option value="<?php echo (int)$resp['id']; ?>"<?php echo (int)$filtros['responsable'] === (int)$resp['id'] ? ' selected' : ''; ?>><?php echo s($resp['nombre']); ?></option><?php endforeach; ?>
            </select>
            <?php endif; ?>
            <?php if (!empty($reporte) && !empty($reporte['resumen']['lineas'])): ?>
            <select name="lb" aria-label="Línea base de referencia">
                <?php foreach ($reporte['resumen']['lineas'] as $lb): ?>
                    <option value="<?php echo (int)$lb->id; ?>"<?php echo (int)($lineaId ?: ($reporte['referencia']['linea']->id ?? 0)) === (int)$lb->id ? ' selected' : ''; ?>><?php echo s('Línea base: ' . $lb->nombre . ($lb->creado ? ' (' . formatear_fecha(substr((string)$lb->creado, 0, 10)) . ')' : '')); ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Filtrar</button>
            <?php if (array_filter($filtros)): ?><a class="btn btn-ghost btn-sm" href="<?php echo s('/restricciones?' . http_build_query(['proyecto' => $pid, 'tab' => $tab])); ?>">Limpiar</a><?php endif; ?>
        </form>
    </div>

    <?php if ($tab === 'reporte' && !empty($reporte)): $rr = $reporte['resumen']; $ref = $reporte['referencia']; $lineaR = $ref['linea'] ?? null; $proyR = $rr['proyecto'] ?? []; $porAct = \Classes\Restricciones::porActividadReporte($filas); ?>
        <div class="restr-kpis">
            <div class="restr-kpi"><span class="restr-kpi-ico"><i class="fa-solid fa-stopwatch"></i></span><small>Tiempo promedio de resolución</small><strong><?php echo $rr['tiempo_promedio'] !== null ? s(number_format((float)$rr['tiempo_promedio'], 2)) . ' d' : '—'; ?></strong><span><?php echo (int)$rr['resueltas_con_tiempo']; ?> resuelta(s) con tiempo<?php echo $rr['tiempo_max'] !== null ? ' · máx. ' . s(number_format((float)$rr['tiempo_max'], 2)) . ' d' : ''; ?></span></div>
            <div class="restr-kpi <?php echo $rr['tarde_n'] ? 'restr-kpi-alerta' : ''; ?>"><span class="restr-kpi-ico"><i class="fa-solid fa-clock"></i></span><small>Atraso acumulado</small><strong><?php echo (int)$rr['atraso_total']; ?> d</strong><span><?php echo (int)$rr['tarde_n']; ?> tarde · <?php echo (int)$rr['a_tiempo_n']; ?> a tiempo</span></div>
            <div class="restr-kpi"><span class="restr-kpi-ico"><i class="fa-solid fa-diagram-project"></i></span><small>Actividades con desfase</small><strong><?php echo (int)$rr['actividades_desfasadas']; ?></strong><span><?php echo (int)$rr['actividades_con_restriccion']; ?> actividad(es) con restricción<?php echo $rr['desfase_max'] !== null ? ' · máx. ' . s(($rr['desfase_max'] > 0 ? '+' : '') . (int)$rr['desfase_max']) . ' d' : ''; ?></span></div>
            <div class="restr-kpi <?php echo (($proyR['desfase_dias'] ?? 0) > 0) ? 'restr-kpi-alerta' : ''; ?>"><span class="restr-kpi-ico"><i class="fa-solid fa-calendar-day"></i></span><small>Desfase general del programa</small><strong><?php echo $proyR['desfase_dias'] === null ? '—' : s(($proyR['desfase_dias'] > 0 ? '+' : '') . (int)$proyR['desfase_dias'] . ' d'); ?></strong><span>Fin actual <?php echo s(formatear_fecha($proyR['fin_actual'] ?? '') ?: '—'); ?> · Original <?php echo s(formatear_fecha($proyR['fin_original'] ?? '') ?: '—'); ?></span></div>
        </div>

        <div class="alerta <?php echo $lineaR ? 'alerta-info' : 'alerta-error'; ?>">
            <?php if ($lineaR): ?>
                <strong>Línea base de referencia:</strong> <?php echo s($lineaR->nombre); ?><?php echo !empty($lineaR->creado) ? ' · capturada el ' . s(formatear_fecha(substr((string)$lineaR->creado, 0, 10))) : ''; ?>.
                Los días de desfase comparan el fin actual de cada actividad contra la fecha original de esa línea base (días calendario).
            <?php else: ?>
                <strong>Sin línea base registrada.</strong> El tiempo de resolución, atraso y responsables sí se calculan; para conocer cuánto se desfasó cada actividad crea una línea base en <a href="/lineas-base?proyecto=<?php echo $pid; ?>">Líneas base</a>.
            <?php endif; ?>
        </div>

        <div class="restr-tablero-grid">
            <section class="card restr-panel">
                <h3><i class="fa-solid fa-user-check"></i> Responsables</h3>
                <?php if (empty($rr['por_responsable'])): ?><p class="text-muted">Sin datos.</p><?php else: ?>
                <div class="tabla-wrapper"><table class="tabla"><thead><tr><th>Responsable</th><th class="num">N.º</th><th class="num">Resueltas</th><th class="num">Tiempo prom.</th><th class="num">Tarde</th><th class="num">Atraso</th></tr></thead><tbody>
                    <?php foreach ($rr['por_responsable'] as $nom => $g): ?>
                        <tr><td><?php echo s($nom); ?></td><td class="num"><?php echo (int)$g['n']; ?></td><td class="num"><?php echo (int)$g['resueltas']; ?></td><td class="num mono"><?php echo $g['tiempo_promedio'] !== null ? s(number_format((float)$g['tiempo_promedio'], 2)) . ' d' : '—'; ?></td><td class="num"><?php echo (int)$g['tarde_n']; ?></td><td class="num mono"><?php echo (int)$g['atraso_total']; ?> d</td></tr>
                    <?php endforeach; ?>
                </tbody></table></div>
                <?php endif; ?>
            </section>
            <section class="card restr-panel">
                <h3><i class="fa-solid fa-tags"></i> Tipos / motivos</h3>
                <?php if (empty($rr['por_tipo'])): ?><p class="text-muted">Sin datos.</p><?php else: ?>
                <div class="tabla-wrapper"><table class="tabla"><thead><tr><th>Tipo</th><th class="num">N.º</th><th class="num">Resueltas</th><th class="num">Tiempo prom.</th><th class="num">Tarde</th><th class="num">Atraso</th></tr></thead><tbody>
                    <?php foreach ($rr['por_tipo'] as $nom => $g): ?>
                        <tr><td><?php echo s($nom); ?></td><td class="num"><?php echo (int)$g['n']; ?></td><td class="num"><?php echo (int)$g['resueltas']; ?></td><td class="num mono"><?php echo $g['tiempo_promedio'] !== null ? s(number_format((float)$g['tiempo_promedio'], 2)) . ' d' : '—'; ?></td><td class="num"><?php echo (int)$g['tarde_n']; ?></td><td class="num mono"><?php echo (int)$g['atraso_total']; ?> d</td></tr>
                    <?php endforeach; ?>
                </tbody></table></div>
                <?php endif; ?>
            </section>
        </div>

        <section class="card restr-panel">
            <h3><i class="fa-solid fa-diagram-project"></i> Impacto en la terminación de actividades</h3>
            <p class="text-muted text-sm">Desfase = fin actual menos fin original de la línea base. Positivo significa que la actividad terminó más tarde de lo originalmente programado.</p>
            <?php if (empty($porAct)): ?><p class="text-muted">Sin actividades en el reporte.</p><?php else: ?>
            <div class="tabla-wrapper"><table class="tabla restr-tabla">
                <thead><tr><th>Actividad / subactividad</th><th class="num">Restric.</th><th class="num">Activas</th><th class="num">Resueltas</th><th class="num">Eliminadas</th><th>Fin actual</th><th>Fin original</th><th>Desfase</th><th class="num">Atraso acum.</th><th class="num">Tiempo prom.</th></tr></thead>
                <tbody>
                <?php foreach ($porAct as $a): ?>
                    <tr>
                        <td><strong><?php echo s($a['entidad']); ?></strong></td>
                        <td class="num"><?php echo (int)$a['restricciones']; ?></td>
                        <td class="num"><?php echo (int)$a['activas']; ?></td>
                        <td class="num"><?php echo (int)$a['resueltas']; ?></td>
                        <td class="num"><?php echo (int)$a['eliminadas']; ?></td>
                        <td class="mono"><?php echo s(formatear_fecha($a['fin_actual'] ?? '') ?: '—'); ?></td>
                        <td class="mono"><?php echo s(formatear_fecha($a['fin_original'] ?? '') ?: '—'); ?></td>
                        <td class="mono"><?php echo s($a['desfase_texto']); ?></td>
                        <td class="num mono"><?php echo (int)$a['atraso_total']; ?> d</td>
                        <td class="num mono"><?php echo $a['tiempo_promedio'] !== null ? s(number_format((float)$a['tiempo_promedio'], 2)) . ' d' : '—'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </section>

        <div class="card restr-lista-card">
            <div class="restr-lista-cab">
                <h3><i class="fa-solid fa-list"></i> Detalle del reporte de restricciones <span class="restr-chip"><?php echo count($filas); ?></span></h3>
                <p class="text-muted text-sm">Tiempo de resolución, atraso contra la fecha límite, responsables y efecto en la fecha de término de la actividad.</p>
            </div>
            <?php if (empty($filas)): ?>
                <p class="text-muted">No hay restricciones con esos filtros.</p>
            <?php else: ?>
            <div class="tabla-wrapper"><table class="tabla restr-tabla">
                <thead><tr>
                    <th>Estado</th><th>Tipo</th><th>Actividad / subactividad</th><th>Motivo</th><th>Responsable(s)</th>
                    <th>Resolvió / eliminó</th><th>Límite</th><th>Tiempo resolución</th><th>Atraso</th>
                    <th>Fin actual</th><th>Fin original</th><th>Desfase</th><th></th>
                </tr></thead>
                <tbody>
                <?php foreach ($filas as $f): $esElim = !empty($f['es_eliminada']) || !empty($f['eliminada']);
                    if ($esElim && !empty($f['shadow_id'])) $verUrl = '/restricciones/ver?' . http_build_query(['proyecto' => $pid, 'historial' => (int)$f['shadow_id']]);
                    elseif ($esElim && isset($f['id']) && is_string($f['id']) && str_starts_with($f['id'], 'h')) $verUrl = '/restricciones/ver?' . http_build_query(['proyecto' => $pid, 'historial' => (int)substr($f['id'], 1)]);
                    else $verUrl = '/restricciones/ver?' . http_build_query(['proyecto' => $pid, 'id' => (int)($f['id'] ?? 0)]);
                    $actNom = trim((string)($f['actividad_reporte'] ?? ''));
                    if (!empty($f['subactividad_reporte'])) $actNom = trim($actNom . ' · ' . $f['subactividad_reporte']);
                    $resolvio = trim((string)($f['resuelta_por_ref'] ?? ''));
                    if (!empty($f['eliminada_por_ref'])) $resolvio = trim($resolvio . ($resolvio !== '' ? ' / ' : '') . 'Eliminó: ' . $f['eliminada_por_ref']);
                    ?>
                    <tr class="<?php echo $esElim ? 'restr-fila-eliminada' : ''; ?>">
                        <td><span class="restr-estado restr-estado-<?php echo $esElim ? 'eliminada' : s($f['vencida'] ? 'vencida' : $f['estado']); ?>"><?php echo s($esElim ? 'Eliminada' : \Classes\Restricciones::etiquetaEstado($f)); ?></span></td>
                        <td><span class="badge" style="background:<?php echo s(($f['tipo_color'] ?: '#64748b') . '22'); ?>;color:<?php echo s($f['tipo_color'] ?: '#64748b'); ?>"><?php echo s($f['tipo_nombre'] ?? ''); ?></span></td>
                        <td><?php echo s($actNom ?: '—'); ?></td>
                        <td><?php echo s(\Classes\Restricciones::corto((string)($f['motivo_reporte'] ?? $f['descripcion'] ?? ''), 160)); ?></td>
                        <td><?php echo s(($f['responsable_reporte'] ?? '') ?: '—'); ?><?php if (!empty($f['depende_de_reporte'])): ?><br><small class="text-muted">Depende de: <?php echo s(ucfirst((string)$f['depende_de_reporte'])); ?></small><?php endif; ?></td>
                        <td><?php echo s($resolvio ?: '—'); ?></td>
                        <td class="mono"><?php echo s(formatear_fecha($f['fecha_limite'] ?? ($f['fecha'] ?? '')) ?: '—'); ?></td>
                        <td class="mono"><?php echo s(($f['tiempo_resolucion'] ?? '—') . (($f['tiempo_estado'] ?? '') === 'abierta' ? ' (abierta)' : '')); ?></td>
                        <td><?php echo s($f['atraso_texto'] ?? '—'); ?></td>
                        <td class="mono"><?php echo s(formatear_fecha($f['fin_actividad_actual'] ?? '') ?: '—'); ?></td>
                        <td class="mono"><?php echo s(formatear_fecha($f['fin_actividad_original'] ?? '') ?: '—'); ?></td>
                        <td class="mono"><?php echo s($f['desfase_actividad_texto'] ?? '—'); ?></td>
                        <td class="acciones"><a class="btn btn-xs btn-secondary" href="<?php echo s($verUrl); ?>"><i class="fa-solid fa-eye"></i> Ver</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </div>
    <?php else: ?>
    <div class="card restr-lista-card">
        <div class="restr-lista-cab">
            <h3><?php echo $tab === 'historial' ? 'Historial de restricciones' : 'Lista de restricciones'; ?> <span class="restr-chip"><?php echo count($filas); ?></span></h3>
            <p class="text-muted text-sm"><?php echo $tab === 'historial' ? 'Aquí quedan las resueltas y las eliminadas, con su línea de tiempo. Las eliminadas ya no tienen anexos ni avisos.' : 'Las restricciones activas y resueltas del proyecto. Usa los filtros para encontrar una.'; ?></p>
        </div>
        <?php if (empty($filas)): ?>
            <p class="text-muted">No hay restricciones con esos filtros.</p>
        <?php else: ?>
        <div class="tabla-wrapper"><table class="tabla restr-tabla">
            <thead><tr>
                <th>Estado</th><th>Tipo</th><th>Actividad</th><th>Descripción</th><th class="hide-m">Responsable</th>
                <th>Límite / recordatorio</th><th class="hide-m">Adjuntos</th><th>Acciones</th>
            </tr></thead>
            <tbody>
            <?php foreach ($filas as $f):
                $esElim = !empty($f['eliminada']);
                if ($esElim) {
                    $desc = (string)($f['descripcion'] ?? '');
                    $verUrl = '/restricciones/ver?' . http_build_query(['proyecto' => $pid, 'historial' => (int)$f['shadow_id']]);
                } else {
                    $rObj = new \Model\Restriccion($f);
                    $desc = \Classes\Restricciones::descripcionCompleta($rObj);
                    $verUrl = '/restricciones/ver?' . http_build_query(['proyecto' => $pid, 'id' => (int)$f['id']]);
                }
                ?>
                <tr class="<?php echo $esElim ? 'restr-fila-eliminada' : ''; ?>">
                    <td><span class="restr-estado restr-estado-<?php echo $esElim ? 'eliminada' : s($f['vencida'] ? 'vencida' : $f['estado']); ?>"><?php echo s(\Classes\Restricciones::etiquetaEstado($f)); ?></span>
                        <?php if ($esElim): ?><br><small class="text-muted"><?php echo s(formatear_fecha($f['eliminada_en'] ?? '', 'd/m/Y H:i')); ?><?php echo !empty($f['eliminada_por']) ? ' · ' . s($f['eliminada_por']) : ''; ?></small><?php endif; ?>
                    </td>
                    <td><span class="badge" style="background:<?php echo s(($f['tipo_color'] ?: '#64748b') . '22'); ?>;color:<?php echo s($f['tipo_color'] ?: '#64748b'); ?>"><?php echo s($f['tipo_nombre'] ?? ''); ?></span></td>
                    <td><small class="mono text-muted"><?php echo s($f['act_codigo'] ?? ''); ?></small><br><?php echo s($f['act_nombre'] ?? ''); ?></td>
                    <td><strong><?php echo s($f['codigo'] ?: 'Sin código'); ?></strong><br><span><?php echo s(\Classes\Restricciones::corto($desc, 180)); ?></span></td>
                    <td class="hide-m"><?php echo s($esElim ? ($f['responsable'] ?: '—') : (\Classes\Restricciones::nombreResponsable($rObj) ?: '—')); ?></td>
                    <td class="mono"><?php if (!empty($f['fecha_limite'])): ?><span title="Fecha límite"><?php echo s(formatear_fecha($f['fecha_limite'])); ?></span><br><?php endif; ?>
                        <?php if (!empty($f['proximo_recordatorio'])): ?><small class="text-muted">🔔 <?php echo s(formatear_fecha($f['proximo_recordatorio'])); ?></small><?php elseif (!$esElim && !empty($f['recordatorios_n'])): ?><small class="text-muted">🔔 <?php echo (int)$f['recordatorios_n']; ?> programado(s)</small><?php elseif ($esElim): ?><small class="text-muted">sin avisos</small><?php endif; ?>
                    </td>
                    <td class="hide-m"><?php if (!$esElim): ?><i class="fa-solid fa-paperclip"></i> <?php echo (int)($f['archivos_n'] ?? 0); ?><?php else: ?><span class="text-muted" title="Los anexos se eliminan al borrar la restricción">—</span><?php endif; ?></td>
                    <td class="acciones">
                        <a class="btn btn-xs btn-secondary" href="<?php echo s($verUrl); ?>" title="Ver ficha y línea de tiempo"><i class="fa-solid fa-eye"></i> Ver</a>
                        <?php if (!$esElim && $puedeEditar): ?>
                            <a class="btn btn-xs btn-ghost" href="<?php echo s('/programa/restricciones/editar?' . http_build_query(['id' => (int)$f['id'], 'volver' => 'restricciones'])); ?>" title="Editar"><i class="fa-solid fa-pen"></i></a>
                        <?php endif; ?>
                        <?php if (!$esElim && $puedeEliminar): ?>
                            <form class="inline" method="POST" action="/programa/restricciones/eliminar" data-confirm="<?php echo s('¿Eliminar restricción?|Se quitarán sus avisos y anexos propios. El registro quedará en el historial permanente.'); ?>">
                                <input type="hidden" name="id" value="<?php echo (int)$f['id']; ?>">
                                <input type="hidden" name="volver" value="restricciones">
                                <button type="submit" class="btn btn-xs btn-danger" title="Eliminar restricción"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>
