<?php
/** RFI. Variables: $proyecto, $disponible, $filtro, $lista, $resumen, $puedeEditar, $editar, $actividades, $revs, $puedeRev, $abrirForm, $numero, $error, $ok */
use Classes\Rfi;
use Classes\Revisiones;

$pid = (int)$proyecto->id;
$url = fn(array $q = []) => '/rfi?' . http_build_query(['proyecto' => $pid] + $q);
$e = $editar;
// Precarga desde el Comparador (una anotación puede abrir un RFI)
$q = fn($k, $max) => mb_substr(trim(is_string($_GET[$k] ?? null) ? $_GET[$k] : ''), 0, $max);
$pre = [
    'asunto' => $q('asunto', 200),
    'pregunta' => $q('pregunta', 5000),
];
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-circle-question"></i> RFI · Solicitudes de información</h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · quién debe responder, para cuándo y qué actividad detiene.</p>
        <div class="herr-meta">
            <span class="herr-chip"><i class="fa-solid fa-circle-question"></i><b><?php echo (int)$resumen['abierto']; ?></b> abiertos</span>
            <span class="herr-chip<?php echo $resumen['vencidos'] ? '' : ' herr-chip-suave'; ?>"><i class="fa-solid fa-calendar-xmark"></i><b><?php echo (int)$resumen['vencidos']; ?></b> vencidos</span>
            <span class="herr-chip<?php echo $resumen['bloqueando'] ? '' : ' herr-chip-suave'; ?>"><i class="fa-solid fa-lock"></i><b><?php echo (int)$resumen['bloqueando']; ?></b> bloqueando</span>
        </div>
    </div>
    <?php if ($puedeEditar && $disponible): ?><a href="<?php echo s($url(['nuevo' => 1])); ?>" class="btn btn-primary">+ Nuevo RFI</a><?php endif; ?>
</div>

<?php if (!$disponible): ?>
    <div class="card"><p>Falta aplicar la migración <code>database/migracion_fase3.sql</code> para usar los RFI.</p></div>
<?php return; endif; ?>

<?php if ($error !== ''): ?><div class="alerta alerta-error"><?php echo s($error); ?></div><?php elseif ($ok !== ''): ?><div class="alerta alerta-exito">Guardado.</div><?php endif; ?>

<div class="suite-kpis">
    <div class="suite-kpi <?php echo $resumen['abierto'] ? 'is-warning' : 'is-success'; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-circle-question" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Abiertos</small><strong><?php echo (int)$resumen['abierto']; ?></strong><span><?php echo (int)$resumen['respondido']; ?> respondido(s) · <?php echo (int)$resumen['cerrado']; ?> cerrado(s)</span></span>
    </div>
    <div class="suite-kpi <?php echo $resumen['vencidos'] ? 'is-danger' : ''; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Vencidos</small><strong><?php echo (int)$resumen['vencidos']; ?></strong><span>abiertos con la fecha límite pasada</span></span>
    </div>
    <div class="suite-kpi <?php echo $resumen['bloqueando'] ? 'is-danger' : ''; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-lock" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Bloqueando actividades</small><strong><?php echo (int)$resumen['bloqueando']; ?></strong><span>abiertos sobre actividades sin terminar</span></span>
    </div>
    <div class="suite-kpi is-info">
        <span class="suite-kpi-icono"><i class="fa-solid fa-reply" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Respondidos</small><strong><?php echo (int)$resumen['respondido']; ?></strong><span>de <?php echo (int)$resumen['total']; ?> solicitudes</span></span>
    </div>
</div>

<?php if ($puedeEditar && $abrirForm): ?>
<form method="POST" action="/rfi/guardar" class="suite-panel suite-form co-form" style="padding:1.2rem 1.4rem">
    <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
    <input type="hidden" name="id" value="<?php echo $e ? (int)$e['id'] : 0; ?>">
    <h3><?php echo $e ? 'Editar ' . s($e['numero']) : 'Nuevo RFI'; ?></h3>
    <div class="co-campos">
        <?php if (!$e): ?><label>Número<input type="text" name="numero" maxlength="30" value="<?php echo s($numero); ?>"></label><?php endif; ?>
        <label class="co-ancho">Asunto<input type="text" name="asunto" maxlength="200" value="<?php echo s($e['asunto'] ?? $pre['asunto']); ?>" required></label>
        <label>Responsable de contestar<input type="text" name="responsable" maxlength="150" value="<?php echo s($e['responsable'] ?? ''); ?>" placeholder="Arquitecto, supervisor, cliente…"></label>
        <label>Fecha<input type="date" name="fecha" value="<?php echo s($e['fecha'] ?? date('Y-m-d')); ?>"></label>
        <label>Fecha límite<input type="date" name="fecha_limite" value="<?php echo s($e['fecha_limite'] ?? ''); ?>"></label>
        <label>Prioridad<select name="prioridad"><?php foreach (Rfi::PRIORIDADES as $k => $etq): ?><option value="<?php echo $k; ?>"<?php echo ($e['prioridad'] ?? 'media') === $k ? ' selected' : ''; ?>><?php echo $etq; ?></option><?php endforeach; ?></select></label>
        <label>Estado<select name="estado"><?php foreach (Rfi::ESTADOS as $k => $etq): ?><option value="<?php echo $k; ?>"<?php echo ($e['estado'] ?? 'abierto') === $k ? ' selected' : ''; ?>><?php echo $etq; ?></option><?php endforeach; ?></select></label>
        <label class="co-ancho">Actividad que bloquea<select name="actividad_id"><option value="0">— Ninguna —</option><?php echo opciones_actividades($actividades, $e['actividad_id'] ?? null); ?></select></label>
        <label class="co-ancho">Pregunta<textarea name="pregunta" rows="3" maxlength="5000"><?php echo s($e['pregunta'] ?? $pre['pregunta']); ?></textarea></label>
        <label class="co-ancho">Respuesta<textarea name="respuesta" rows="3" maxlength="5000"><?php echo s($e['respuesta'] ?? ''); ?></textarea></label>
        <div class="co-ancho">
            <label for="laminas">Láminas del Editor <span class="text-muted">(opcional)</span></label>
            <small class="text-muted">Láminas creadas en <a href="/graficos?proyecto=<?php echo $pid; ?>">/graficos</a>. Se incluyen debajo del RFI en el PDF exportado. Usa Ctrl/Cmd + clic para elegir varias.</small>
            <?php if (!$laminasDisponibles): ?>
                <p class="text-muted">No hay láminas en los gráficos de este proyecto. <a href="/graficos/crear?proyecto=<?php echo $pid; ?>">Crear un gráfico</a>.</p>
            <?php else: ?>
                <?php $laminasMarcadas = array_map('intval', $laminasMarcadas ?? []); ?>
                <?php if ($categoriasLamina): ?>
                    <div class="campo" style="max-width:36rem">
                        <label for="lamina-categoria">Filtrar por categoría</label>
                        <select id="lamina-categoria">
                            <option value="">Todas las categorías</option>
                            <?php foreach ($categoriasLamina as $c): ?>
                                <option value="<?php echo s($c->id); ?>"><?php echo s($c->nombre); ?></option>
                            <?php endforeach; ?>
                            <option value="0">Sin categoría</option>
                        </select>
                    </div>
                <?php endif; ?>
                <select id="laminas" name="laminas[]" multiple size="10" style="width:100%;max-width:70rem">
                    <?php foreach ($laminasDisponibles as $l): ?>
                        <option value="<?php echo s($l->id); ?>" data-categoria="<?php echo s($l->categoria_id ?: '0'); ?>"<?php echo in_array((int)$l->id, $laminasMarcadas, true) ? ' selected' : ''; ?>>
                            <?php echo s($l->grafico_nombre . ' · ' . $l->titulo((int)$l->orden)); ?><?php echo $l->categoria_nombre ? ' · ' . s($l->categoria_nombre) : ''; ?><?php echo !$l->marcas_png ? ' (sin imagen guardada)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small id="laminas-resumen" class="text-muted"></small>
            <?php endif; ?>
        </div>
    </div>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Guardar</button>
    <a href="<?php echo s($url()); ?>" class="btn btn-ghost">Cancelar</a>
</form>
<?php endif; ?>

<div class="cb-filtros">
    <a href="<?php echo s($url()); ?>" class="cb-chip<?php echo $filtro === '' ? ' activo' : ''; ?>">Todos <b><?php echo (int)$resumen['total']; ?></b></a>
    <?php foreach (Rfi::ESTADOS as $k => $etq): ?><a href="<?php echo s($url(['estado' => $k])); ?>" class="cb-chip<?php echo $filtro === $k ? ' activo' : ''; ?>"><?php echo $etq; ?> <b><?php echo (int)$resumen[$k]; ?></b></a><?php endforeach; ?>
    <a href="<?php echo s($url(['estado' => 'vencidos'])); ?>" class="cb-chip<?php echo $filtro === 'vencidos' ? ' activo' : ''; ?>">Vencidos <b><?php echo (int)$resumen['vencidos']; ?></b></a>
</div>
<div class="suite-panel">
    <div class="suite-panel-cab"><div><h3><i class="fa-solid fa-list"></i> Solicitudes <span class="suite-chip"><?php echo count($lista); ?></span></h3><p class="text-muted text-sm">Cada RFI indica responsable, fecha límite y la actividad que detiene.</p></div></div>
    <div class="suite-panel-cuerpo">
    <?php if (!$lista): ?><?php echo estado_vacio('fa-circle-question',
        $filtro !== '' ? 'Ningún RFI coincide con el filtro' : 'Aún no hay RFI',
        $filtro !== '' ? 'Prueba con otro estado o quita el filtro.' : 'Registra las dudas y consultas de la obra; el RFI bloquea la actividad hasta que se responde.',
        $filtro !== '' || !$puedeEditar || !$disponible ? null : ['texto' => 'Nuevo RFI', 'url' => $url(['nuevo' => 1]), 'icono' => 'fa-plus'],
        null, '', 'estado-vacio-sm'); ?><?php else: ?>
    <div class="tabla-wrapper"><table class="tabla" data-rev-tabla data-proyecto="<?php echo $pid; ?>" <?php echo pag_attr($proyecto); ?>>
        <thead><tr><?php if (is_admin()): ?><th title="Revisión del RFI">Rev.</th><?php endif; ?><th>RFI</th><th class="hide-m">Responsable</th><th>Fecha límite</th><th class="hide-m">Bloquea</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($lista as $r): ?>
            <tr>
                <?php if (is_admin()): ?><td><?php echo Revisiones::chip('rfi', (string)$r['id'], Revisiones::estado($revs[(string)$r['id']] ?? null, Revisiones::huellaRfi($r)), $puedeRev, $r['numero']); ?></td><?php endif; ?>
                <td>
                    <span class="mono"><?php echo s($r['numero']); ?></span> <span class="cb-tag cb-tag-<?php echo s($r['prioridad']); ?>"><?php echo s(Rfi::PRIORIDADES[$r['prioridad']]); ?></span><br>
                    <strong><?php echo s($r['asunto']); ?></strong>
                    <?php if (!empty($restrRfi[(int)$r['id']])): ?><br><?php echo \Classes\Restricciones::insigniaVinculo($restrRfi[(int)$r['id']]); ?><?php endif; ?>
                    <?php if (trim((string)$r['pregunta']) !== ''): ?><br><small class="text-muted"><?php echo s(mb_strimwidth($r['pregunta'], 0, 160, '…')); ?></small><?php endif; ?>
                    <?php if (trim((string)$r['respuesta']) !== ''): ?><br><small><i class="fa-solid fa-reply"></i> <?php echo s(mb_strimwidth($r['respuesta'], 0, 160, '…')); ?></small><?php endif; ?>
                    <?php if ((int)($r['laminas_n'] ?? 0)): ?><br><small class="text-muted"><i class="fa-solid fa-pen-ruler"></i> <?php echo (int)$r['laminas_n']; ?> lámina(s) adjunta(s)</small><?php endif; ?>
                </td>
                <td class="hide-m"><?php echo s($r['responsable']); ?></td>
                <td class="mono"><?php echo $r['fecha_limite'] ? formatear_fecha($r['fecha_limite']) : '—'; ?><?php if ($r['vencido']): ?> <span class="cb-tag cb-tag-critica"><?php echo (int)$r['dias_retraso']; ?> d vencido</span><?php endif; ?></td>
                <td class="hide-m"><?php echo $r['actividad_id'] ? '<a href="/programa/actividades/editar?proyecto=' . $pid . '&id=' . (int)$r['actividad_id'] . '">' . s($r['act_codigo'] . ' ' . mb_strimwidth($r['act_nombre'], 0, 40, '…')) . '</a>' . ($r['estado'] === 'abierto' && (int)$r['act_progreso'] < 100 ? ' <span class="cb-tag cb-tag-alta">bloqueada</span>' : '') : '<span class="text-muted">—</span>'; ?></td>
                <td>
                    <?php if ($puedeEditar): ?>
                    <form method="POST" action="/rfi/estado" class="co-estado">
                        <input type="hidden" name="proyecto" value="<?php echo $pid; ?>"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                        <select name="estado" onchange="this.form.submit()" aria-label="Estado de <?php echo s($r['numero']); ?>"><?php foreach (Rfi::ESTADOS as $k => $etq): ?><option value="<?php echo $k; ?>"<?php echo $r['estado'] === $k ? ' selected' : ''; ?>><?php echo $etq; ?></option><?php endforeach; ?></select>
                    </form>
                    <?php else: ?><span class="cb-tag"><?php echo s(Rfi::ESTADOS[$r['estado']]); ?></span><?php endif; ?>
                </td>
                <td class="acciones">
                    <?php if (puede_descargar()): ?><a href="/rfi/pdf?proyecto=<?php echo $pid; ?>&id=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-ghost" title="PDF del RFI con sus láminas"><i class="fa-solid fa-file-pdf"></i> PDF</a><?php endif; ?>
                    <?php if ($puedeEditar): ?>
                        <a href="<?php echo s($url(['editar' => $r['id']])); ?>" class="btn btn-sm btn-ghost">Editar</a>
                        <form class="inline" method="POST" action="/rfi/eliminar" data-confirm="¿Eliminar este RFI?|Se borra también su revisión.">
                            <input type="hidden" name="proyecto" value="<?php echo $pid; ?>"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"><button type="submit" class="btn btn-sm btn-danger" title="Quitar" aria-label="Quitar"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    </div>
</div>
<?php if (!empty($laminasDisponibles)): ?>
<script>
(function () {
    const sel = document.getElementById('laminas');
    if (!sel) return;
    const filtro = document.getElementById('lamina-categoria');
    const resumen = document.getElementById('laminas-resumen');
    const opciones = Array.from(sel.options).map(o => ({ value: o.value, texto: o.textContent.replace(/\s+/g, ' ').trim(), categoria: o.dataset.categoria || '0' }));
    let seleccion = new Set(Array.from(sel.selectedOptions).map(o => o.value));

    const actualizarResumen = () => {
        const n = sel.selectedOptions.length;
        if (resumen) resumen.textContent = n ? n + ' lámina(s) seleccionada(s)' : 'Ninguna lámina seleccionada';
    };
    const pintar = () => {
        const cat = filtro ? filtro.value : '';
        sel.innerHTML = '';
        opciones.forEach(d => {
            // Las ya elegidas siguen visibles aunque el filtro sea de otra categoría
            if (cat && d.categoria !== cat && !seleccion.has(d.value)) return;
            const o = document.createElement('option');
            o.value = d.value;
            o.textContent = d.texto;
            o.dataset.categoria = d.categoria;
            o.selected = seleccion.has(d.value);
            sel.appendChild(o);
        });
        actualizarResumen();
    };
    sel.addEventListener('change', () => {
        seleccion = new Set(Array.from(sel.selectedOptions).map(o => o.value));
        actualizarResumen();
    });
    if (filtro) filtro.addEventListener('change', pintar);
    actualizarResumen();
})();
</script>
<?php endif; ?>
