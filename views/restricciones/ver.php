<?php
/** @var \Model\Proyecto $proyecto @var bool $esHistorial @var ?\Model\Restriccion $restriccion @var ?\Model\RestriccionHistorial $historial
 *  @var string $clave @var array $eventos @var array $archivos @var array $recordatorios @var array $climas
 *  @var array $actividad @var bool $puedeEditar @var bool $puedeEliminar @var string $ok */
$pid = (int)$proyecto->id;
$okMsgs = ['creada' => 'Restricción creada.', 'editada' => 'Restricción actualizada.', 'resuelta' => 'Restricción resuelta; se cancelaron sus recordatorios.', 'pospuesto' => 'Recordatorio pospuesto un día.']; 
if ($esHistorial) {
    $f = [
        'tipo_nombre' => $historial->tipo_nombre, 'tipo_clave' => $historial->tipo_clave, 'estado' => $historial->estado,
        'codigo' => $historial->codigo, 'descripcion' => $historial->descripcion, 'fecha' => $historial->fecha,
        'fecha_limite' => $historial->fecha_limite, 'responsable' => $historial->responsable,
        'nota_resolucion' => $historial->nota_resolucion, 'resuelta_en' => $historial->resuelta_en, 'resuelta_por' => $historial->resuelta_por,
    ];
    $actCod = $historial->actividad_codigo;
    $actNom = $historial->actividad_nombre;
    $d = $datosHist ?: [];
} else {
    $r = $restriccion;
    $f = [
        'tipo_nombre' => (string)($r->getTipo()?->nombre ?? ''), 'tipo_clave' => $clave, 'estado' => $r->estado,
        'codigo' => $r->codigo, 'descripcion' => $r->descripcion, 'fecha' => $r->fecha, 'fecha_limite' => $r->fecha_limite,
        'responsable' => $responsableNombre ?? '', 'nota_resolucion' => $r->nota_resolucion,
        'resuelta_en' => $r->resuelta_en, 'resuelta_por' => $r->resuelta_por,
    ];
    $actCod = (string)($actividad['codigo'] ?? '');
    $actNom = (string)($actividad['nombre'] ?? '');
    $d = [];
    foreach (['responsable_texto','contrato_numero','contrato_motivo','depende_de','fecha_recordatorio','fecha_aviso','fecha_emision','fecha_respuesta_esperada','fecha_resolucion','clima_lugar','clima_lat','clima_lon','clima_resumen'] as $k) $d[$k] = $r->$k ?? '';
    $d['material_nombre'] = $materialNombre ?? ''; $d['equipo_nombre'] = $equipoNombre ?? '';
    $d['contrato_nombre'] = $contratoNombre ?? ''; $d['rfi_nombre'] = $rfiNombre ?? ''; $d['submittal_nombre'] = $submittalNombre ?? '';
    $d['material_id'] = $r->material_id ?? ''; $d['equipo_id'] = $r->equipo_id ?? ''; $d['contrato_id'] = $r->contrato_id ?? '';
    $d['rfi_id'] = $r->rfi_id ?? ''; $d['submittal_id'] = $r->submittal_id ?? '';
}
$tipoColor = $esHistorial ? '#64748b' : (string)($restriccion->getTipo()?->color ?? '#64748b');
$tipoClave = $f['tipo_clave'];
$iconosEv = ['creada' => 'fa-plus', 'editada' => 'fa-pen', 'resuelta' => 'fa-flag-checkered', 'reabierta' => 'fa-rotate-left', 'eliminada' => 'fa-trash', 'recordatorio' => 'fa-bell', 'adjunto' => 'fa-paperclip', 'clima' => 'fa-cloud-sun'];
$urlVolver = $esHistorial ? '/restricciones?' . http_build_query(['proyecto' => $pid, 'tab' => 'historial']) : '/restricciones?' . http_build_query(['proyecto' => $pid, 'tab' => 'lista']);
?>
<div class="page-header restr-detalle-cab">
    <div>
        <span class="adm-eyebrow"><a href="<?php echo s($urlVolver); ?>">← Restricciones</a></span>
        <h2><span class="badge" style="background:<?php echo s($tipoColor . '22'); ?>;color:<?php echo s($tipoColor); ?>"><?php echo s($f['tipo_nombre']); ?></span> <?php echo s($f['codigo'] ?: 'Restricción #' . ($esHistorial ? $historial->restriccion_id : (int)$r->id)); ?></h2>
        <p class="text-muted"><?php echo s(trim($actCod . ' · ' . $actNom)); ?><?php if ($esHistorial): ?> · Eliminada el <?php echo s(formatear_fecha($historial->eliminada_en, 'd/m/Y H:i')); ?><?php endif; ?></p>
    </div>
    <?php if (!$esHistorial && $puedeEditar): ?>
    <div class="restr-detalle-acciones">
        <a href="<?php echo s('/programa/restricciones/editar?' . http_build_query(['id' => (int)$r->id, 'volver' => 'restricciones'])); ?>" class="btn btn-secondary btn-sm"><i class="fa-solid fa-pen"></i> Editar</a>
        <?php if (in_array((string)$f['estado'], ['activa', 'cancelada'], true)): ?>
            <form method="POST" action="/programa/restricciones/resolver" class="restr-resolver-form">
                <input type="hidden" name="id" value="<?php echo (int)$r->id; ?>">
                <input type="hidden" name="volver" value="restricciones">
                <input type="text" name="nota_resolucion" maxlength="2000" placeholder="Nota de resolución (opcional)" aria-label="Nota de resolución">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-circle-check"></i> Resolver</button>
            </form>
        <?php endif; ?>
        <?php if ($puedeEliminar): ?>
            <form method="POST" action="/programa/restricciones/eliminar" data-confirm="<?php echo s('¿Eliminar restricción?|Se quitarán sus avisos y anexos propios. El registro quedará en el historial permanente.'); ?>">
                <input type="hidden" name="id" value="<?php echo (int)$r->id; ?>">
                <input type="hidden" name="volver" value="restricciones">
                <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i> Eliminar</button>
            </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($esHistorial): ?>
    <div class="alerta alerta-info">
        <strong>Restricción eliminada.</strong> Se conserva el historial con sus datos, línea de tiempo y nombres de anexos/recordatorios. Los anexos y avisos pendientes se eliminaron al borrarla.
    </div>
<?php elseif (($f['estado'] ?? '') === 'resuelta'): ?>
    <div class="alerta alerta-exito">Restricción resuelta<?php echo $f['resuelta_en'] ? ' el ' . s(formatear_fecha($f['resuelta_en'], 'd/m/Y H:i')) : ''; ?><?php echo $f['resuelta_por'] ? ' por ' . s($f['resuelta_por']) : ''; ?>. Se conservan sus anexos y su historial.</div>
<?php endif; ?>
<?php if (isset($okMsgs[$ok])): ?><div class="alerta alerta-exito" role="status"><?php echo s($okMsgs[$ok]); ?></div><?php endif; ?>

<?php $m = $metricas ?? []; $ref = $referencia ?? []; ?>
<?php if ($m): ?>
<section class="card restr-panel restr-metricas">
    <h3><i class="fa-solid fa-stopwatch"></i> Tiempo de resolución e impacto en la actividad</h3>
    <div class="restr-metricas-grid">
        <div class="restr-metrica">
            <small>Tiempo de resolución</small>
            <strong class="mono"><?php echo s((string)($m['tiempo_resolucion'] ?? '—')); ?><?php echo ($m['tiempo_estado'] ?? '') === 'abierta' ? ' (abierta)' : ''; ?></strong>
            <span><?php echo !empty($m['creado_ref']) ? 'Desde ' . s(formatear_fecha($m['creado_ref'], 'd/m/Y H:i')) : 'Sin fecha de registro'; ?><?php if (!empty($m['resuelta_en_ref'])): ?> · Resuelta <?php echo s(formatear_fecha($m['resuelta_en_ref'], 'd/m/Y H:i')); ?><?php elseif (!empty($m['eliminada_en_ref'])): ?> · Eliminada <?php echo s(formatear_fecha($m['eliminada_en_ref'], 'd/m/Y H:i')); ?><?php endif; ?></span>
        </div>
        <div class="restr-metrica">
            <small>Atraso contra fecha límite</small>
            <strong><?php echo s((string)($m['atraso_texto'] ?? '—')); ?></strong>
            <span>Límite: <?php echo s(formatear_fecha($m['fecha_limite'] ?? ($m['fecha'] ?? '')) ?: '—'); ?><?php echo !empty($m['depende_de_reporte']) ? ' · Depende de: ' . s(ucfirst((string)$m['depende_de_reporte'])) : ''; ?></span>
        </div>
        <div class="restr-metrica">
            <small>Responsables</small>
            <strong><?php echo s(($m['responsable_reporte'] ?? '') ?: 'Sin asignar'); ?></strong>
            <span><?php if (!empty($m['resuelta_por_ref'])): ?>Resolvió: <?php echo s($m['resuelta_por_ref']); ?><?php endif; ?><?php if (!empty($m['eliminada_por_ref'])): ?> · Eliminó: <?php echo s($m['eliminada_por_ref']); ?><?php endif; ?><?php if (empty($m['resuelta_por_ref']) && empty($m['eliminada_por_ref'])): ?>Sin cierre registrado<?php endif; ?></span>
        </div>
        <div class="restr-metrica">
            <small>Impacto en la terminación</small>
            <strong class="mono"><?php echo s((string)($m['desfase_actividad_texto'] ?? '—')); ?></strong>
            <span><?php echo s(trim((string)($m['actividad_reporte'] ?? '') . (!empty($m['subactividad_reporte']) ? ' · ' . $m['subactividad_reporte'] : '')) ?: 'Sin actividad'); ?> · Fin actual <?php echo s(formatear_fecha($m['fin_actividad_actual'] ?? '') ?: '—'); ?> · Original <?php echo s(formatear_fecha($m['fin_actividad_original'] ?? '') ?: '—'); ?></span>
        </div>
        <div class="restr-metrica">
            <small>Desfase general del programa</small>
            <strong class="mono"><?php echo isset($m['desfase_proyecto_dias']) && $m['desfase_proyecto_dias'] !== null ? s((($m['desfase_proyecto_dias'] > 0 ? '+' : '') . (int)$m['desfase_proyecto_dias'] . ' d')) : '—'; ?></strong>
            <span><?php if (!empty($ref['linea'])): ?>Línea base: <?php echo s($ref['linea']->nombre ?? ''); ?> · Fin actual <?php echo s(formatear_fecha($ref['fin_actual'] ?? '') ?: '—'); ?> · Original <?php echo s(formatear_fecha($ref['fin_original'] ?? '') ?: '—'); ?><?php else: ?>Sin línea base registrada para comparar el fin original.<?php endif; ?></span>
        </div>
    </div>
</section>
<?php endif; ?>

<div class="restr-detalle-grid">
    <section class="card restr-panel">
        <h3><i class="fa-solid fa-circle-info"></i> Datos de la restricción</h3>
        <dl class="restr-dl">
            <dt>Estado</dt><dd><span class="restr-estado restr-estado-<?php echo s($f['estado']); ?>"><?php echo s(ucfirst((string)$f['estado'])); ?></span></dd>
            <dt>Descripción</dt><dd><?php echo nl2br(s((string)$f['descripcion'])); ?></dd>
            <?php if (!empty($d['responsable_texto']) || !empty($f['responsable'])): ?><dt>Responsable</dt><dd><?php echo s($f['responsable'] ?: $d['responsable_texto']); ?></dd><?php endif; ?>
            <dt>Fecha de la restricción</dt><dd class="mono"><?php echo s(formatear_fecha($f['fecha'] ?? '') ?: '—'); ?></dd>
            <dt>Fecha límite</dt><dd class="mono"><?php echo s(formatear_fecha($f['fecha_limite'] ?? '') ?: '—'); ?></dd>
            <?php if ($tipoClave === 'clima' || !empty($d['clima_lugar'])): ?>
                <dt>Ubicación del clima</dt><dd><?php echo s($d['clima_lugar'] ?: '—'); ?><?php if (!empty($d['clima_lat']) && !empty($d['clima_lon'])): ?><br><small class="mono text-muted"><?php echo s($d['clima_lat'] . ', ' . $d['clima_lon']); ?></small><?php endif; ?></dd>
                <?php if (!empty($d['clima_resumen'])): ?><dt>Resumen de clima</dt><dd><?php echo s($d['clima_resumen']); ?></dd><?php endif; ?>
            <?php endif; ?>
            <?php if ($tipoClave === 'contrato'): ?>
                <dt>Contrato</dt><dd><?php echo s($d['contrato_numero'] ?: ($d['contrato_nombre'] ?: '—')); ?></dd>
                <?php if (!empty($d['contrato_motivo'])): ?><dt>Motivo</dt><dd><?php echo s($d['contrato_motivo']); ?></dd><?php endif; ?>
            <?php endif; ?>
            <?php if (in_array($tipoClave, ['contrato', 'acceso'], true) && !empty($d['depende_de'])): ?><dt>Depende de</dt><dd><?php echo s(ucfirst((string)$d['depende_de'])); ?></dd><?php endif; ?>
            <?php if ($tipoClave === 'ingenieria' && !empty($d['fecha_aviso'])): ?><dt>Fecha de aviso</dt><dd class="mono"><?php echo s(formatear_fecha($d['fecha_aviso'])); ?></dd><?php endif; ?>
            <?php if ($tipoClave === 'rfi'): ?>
                <?php if (!empty($d['rfi_nombre'])): ?><dt>RFI vinculado</dt><dd><?php echo s($d['rfi_nombre']); ?></dd><?php endif; ?>
                <dt>Emisión del RFI</dt><dd class="mono"><?php echo s(formatear_fecha($d['fecha_emision'] ?? '') ?: '—'); ?></dd>
                <dt>Respuesta esperada</dt><dd class="mono"><?php echo s(formatear_fecha($d['fecha_respuesta_esperada'] ?? '') ?: '—'); ?></dd>
            <?php endif; ?>
            <?php if ($tipoClave === 'material' && !empty($d['material_nombre'])): ?><dt>Material</dt><dd><?php echo s($d['material_nombre']); ?><?php if (!$esHistorial): ?> · <a href="/materiales?proyecto=<?php echo $pid; ?>">Catálogo</a> · <a href="/materiales/dependencias?proyecto=<?php echo $pid; ?>">Dependencias</a><?php endif; ?></dd><?php endif; ?>
            <?php if ($tipoClave === 'equipo' && !empty($d['equipo_nombre'])): ?><dt>Equipo</dt><dd><?php echo s($d['equipo_nombre']); ?><?php if (!$esHistorial): ?> · <a href="/equipo?proyecto=<?php echo $pid; ?>">Equipo</a><?php endif; ?></dd><?php endif; ?>
            <?php if ($tipoClave === 'mano_obra' && !empty($d['fecha_resolucion'])): ?><dt>Respuesta esperada</dt><dd class="mono"><?php echo s(formatear_fecha($d['fecha_resolucion'])); ?></dd><?php endif; ?>
            <?php if ($tipoClave === 'submittal' && !empty($d['submittal_nombre'])): ?><dt>Submittal</dt><dd><?php echo s($d['submittal_nombre']); ?><?php if (!$esHistorial): ?> · <a href="/submittals?proyecto=<?php echo $pid; ?>">Submittals</a><?php endif; ?></dd><?php endif; ?>
            <?php if (!empty($f['nota_resolucion'])): ?><dt>Nota de resolución</dt><dd><?php echo nl2br(s($f['nota_resolucion'])); ?></dd><?php endif; ?>
            <?php if ($esHistorial): ?>
                <dt>Eliminada</dt><dd><?php echo s(formatear_fecha($historial->eliminada_en, 'd/m/Y H:i')); ?><?php echo $historial->eliminada_por ? ' · ' . s($historial->eliminada_por) : ''; ?></dd>
            <?php endif; ?>
        </dl>
    </section>

    <section class="card restr-panel">
        <h3><i class="fa-solid fa-bell"></i> Recordatorios</h3>
        <?php if (empty($recordatorios)): ?><p class="text-muted">Sin recordatorios programados.</p><?php else: ?>
            <ul class="restr-simple-lista">
                <?php foreach ($recordatorios as $rr): $esObj = is_object($rr); ?>
                    <li>
                        <i class="fa-solid fa-bell"></i>
                        <span>
                            <strong class="mono"><?php echo s(formatear_fecha($esObj ? $rr->fecha : ($rr['fecha'] ?? ''))); ?></strong>
                            <?php if ($esObj && $rr->origen === 'tipo'): ?><em class="restr-chip">Automático</em><?php endif; ?>
                            <?php if (($esObj ? $rr->enviado : ($rr['enviado'] ?? 0))): ?><em class="restr-chip restr-chip-verde">Procesado</em><?php endif; ?>
                            <br><small class="text-muted"><?php echo s($esObj ? $rr->mensaje : ($rr['mensaje'] ?? '')); ?></small>
                            <?php if (!$esHistorial && $esObj && ($r->estado ?? '') === 'activa' && $puedeEditar): ?>
                                <form method="POST" action="/restricciones/recordatorio/posponer" class="restr-posponer">
                                    <input type="hidden" name="id" value="<?php echo (int)$rr->id; ?>">
                                    <input type="hidden" name="dias" value="1">
                                    <button type="submit" class="btn btn-xs btn-ghost" title="Posponer este recordatorio un día"><i class="fa-solid fa-clock-rotate-left"></i> Posponer 1 día</button>
                                </form>
                            <?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card restr-panel">
        <h3><i class="fa-solid fa-paperclip"></i> Documentos anexos</h3>
        <?php if (empty($archivos)): ?><p class="text-muted">Sin documentos anexos.</p><?php else: ?>
            <ul class="restr-archivos-actuales">
                <?php foreach ($archivos as $a): $esObj = is_object($a); ?>
                    <li>
                        <i class="fa-solid <?php echo ($esObj ? $a->origen : ($a['origen'] ?? '')) === 'archivo' ? 'fa-folder-open' : 'fa-file'; ?>"></i>
                        <?php if ($esHistorial): ?>
                            <span><?php echo s($esObj ? ($a->nombre_original ?: $a->nombre) : ($a['nombre_original'] ?? $a['nombre'] ?? '')); ?></span>
                            <small class="text-muted">eliminado</small>
                        <?php else: ?>
                            <a href="/restricciones/archivo?id=<?php echo (int)$a->id; ?>" target="_blank" rel="noopener"><?php echo s($a->nombre_original ?: $a->nombre); ?></a>
                            <small class="text-muted"><?php echo $a->origen === 'archivo' ? 'Enlazado desde Archivo' : $a->tamanoLegible(); ?></small>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($esHistorial): ?><p class="text-muted text-sm">Los archivos se eliminaron al borrar la restricción; solo queda su registro histórico.</p><?php endif; ?>
        <?php endif; ?>
    </section>

    <?php if ($tipoClave === 'clima' && !empty($climas)): ?>
    <section class="card restr-panel restr-panel-ancho">
        <h3><i class="fa-solid fa-cloud-sun-rain"></i> Registro diario del clima (24 h)</h3>
        <div class="tabla-wrapper"><table class="tabla">
            <thead><tr><th>Fecha</th><th>Lugar</th><th class="num">Lluvia</th><th class="num">Viento máx.</th><th class="num">T° máx/mín</th><th>Condición</th></tr></thead>
            <tbody>
            <?php foreach ($climas as $c): $esObj = is_object($c);
                $cf = $esObj ? $c->fecha : ($c['fecha'] ?? ''); $cl = $esObj ? $c->lugar : ($c['lugar'] ?? '');
                $cp = $esObj ? $c->precip_mm : ($c['precip_mm'] ?? 0); $cv = $esObj ? $c->viento_kmh : ($c['viento_kmh'] ?? 0);
                $ct1 = $esObj ? $c->tmax : ($c['tmax'] ?? null); $ct2 = $esObj ? $c->tmin : ($c['tmin'] ?? null);
                $cc = $esObj ? $c->condicion : ($c['condicion'] ?? ''); ?>
                <tr><td class="mono"><?php echo s(formatear_fecha($cf)); ?></td><td><?php echo s($cl); ?></td>
                    <td class="num"><?php echo s(rtrim(rtrim(number_format((float)$cp, 1, '.', ''), '0'), '.')); ?> mm</td>
                    <td class="num"><?php echo s(round((float)$cv)); ?> km/h</td>
                    <td class="num"><?php echo $ct1 !== null && $ct1 !== '' ? s(round((float)$ct1) . '° / ' . round((float)$ct2) . '°') : '—'; ?></td>
                    <td><?php echo $cc ? '<span class="restr-chip restr-chip-rojo">' . s($cc) . '</span>' : '—'; ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php endif; ?>

    <section class="card restr-panel restr-panel-ancho">
        <h3><i class="fa-solid fa-timeline"></i> Línea de tiempo</h3>
        <?php if (empty($eventos)): ?><p class="text-muted">Sin eventos registrados.</p><?php else: ?>
            <ol class="restr-timeline">
                <?php foreach ($eventos as $ev): $esObj = is_object($ev);
                    $tipoEv = $esObj ? ($ev->tipo ?? '') : ($ev['tipo'] ?? '');
                    $descEv = $esObj ? ($ev->descripcion ?? '') : ($ev['descripcion'] ?? '');
                    $usrEv = $esObj ? ($ev->usuario_nombre ?? '') : ($ev['usuario_nombre'] ?? '');
                    $fecEv = $esObj ? ($ev->creado ?? '') : ($ev['creado'] ?? ''); ?>
                    <li class="restr-tl-item restr-tl-<?php echo s($tipoEv); ?>">
                        <span class="restr-tl-ico"><i class="fa-solid <?php echo s($iconosEv[$tipoEv] ?? 'fa-circle'); ?>"></i></span>
                        <div><strong><?php echo s($descEv); ?></strong><small><?php echo s(formatear_fecha($fecEv, 'd/m/Y H:i')); ?><?php echo $usrEv ? ' · ' . s($usrEv) : ''; ?></small></div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</div>
