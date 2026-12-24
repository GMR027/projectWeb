<?php // Variables: $proyecto, $lt, $puedeEditar, $partidasSel, $filtros, $motivosModal, $motivosTodos, $usuariosLt
$estados = ['pendientes' => 'No iniciadas y en proceso', 'todas' => 'Todas', 'completadas' => 'Solo completadas'];
$monDisp = !empty($lt['monitoreo']['disponible']);
$monActivo = !empty($lt['monitoreo']['activo']);
$monEventos = (int)($lt['monitoreo']['total_eventos'] ?? 0);
$motivosModal = $motivosModal ?? [];
$motivosTodos = $motivosTodos ?? [];
$usuariosLt = $usuariosLt ?? [];
// Filtros actuales como consulta, para que la exportación lleve exactamente lo que se ve
$qLT = http_build_query(array_filter([
    'proyecto' => (int)$proyecto->id,
    'partida' => $filtros['partida'] ?: null,
    'estado' => $filtros['estado'],
    'restriccion' => $filtros['restriccion'] ? 1 : null,
    'icono' => $filtros['icono'] ? 1 : null,
    'sub' => !empty($filtros['sub']) ? 1 : 0,
], fn($v) => $v !== null && $v !== ''));
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-chart-gantt"></i> <?php echo s(t('Línea de tiempo activa')); ?></h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · <?php echo $puedeEditar
            ? s(t('Agrupado por partida: arrastra las barras para reprogramar y usa la rueda del ratón para ampliar o reducir.'))
            : s(t('Vista de solo lectura.')); ?></p>
    </div>
    <div class="lt-header-acciones">
        <?php if ($monDisp): ?>
            <div class="lt-monitoreo" id="lt-monitoreo">
                <?php if ($puedeEditar): ?>
                    <button type="button" class="btn btn-sm btn-ghost lt-mon-btn<?php echo $monActivo ? ' is-on' : ''; ?>" id="lt-mon-btn" aria-pressed="<?php echo $monActivo ? 'true' : 'false'; ?>" title="<?php echo s(t('Graba un historial de los cambios de fechas de esta línea de tiempo: guarda una captura inicial y pide el motivo cada vez que mueves una actividad.')); ?>" data-manual="/manual#lineatiempo">
                        <i class="fa-solid fa-circle-dot" aria-hidden="true"></i> <span id="lt-mon-txt"><?php echo s($monActivo ? t('Grabando cambios') : t('Grabar historial')); ?></span>
                    </button>
                <?php endif; ?>
                <button type="button" class="btn btn-sm btn-ghost lt-hist-btn" id="lt-hist-btn" title="<?php echo s(t('Consultar el historial de cambios de la Línea de tiempo')); ?>">
                    <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> <?php echo s(t('Historial')); ?>
                    <span class="lt-hist-n" id="lt-hist-n"<?php echo $monEventos > 0 ? '' : ' hidden'; ?>><?php echo $monEventos; ?></span>
                </button>
            </div>
        <?php endif; ?>
        <?php if (puede_descargar()): ?>
            <details class="gr-descargar" data-ayuda="<?php echo s(t('Descarga la vista actual (con estos filtros) como PDF en una sola hoja del tamaño que haga falta, o como tabla .ods editable.')); ?>" data-manual="/manual#lineatiempo">
                <summary class="btn btn-ghost"><i class="fa-solid fa-file-export"></i> <?php echo s(t('Exportar')); ?></summary>
                <div class="gr-descargar-menu">
                    <a href="/lineatiempo/exportar?<?php echo s($qLT); ?>&formato=pdf"><i class="fa-regular fa-file-pdf"></i> <?php echo s(t('PDF (una sola hoja)')); ?></a>
                    <a href="/lineatiempo/exportar?<?php echo s($qLT); ?>&formato=ods"><i class="fa-solid fa-table"></i> <?php echo s(t('LibreOffice Calc (.ods)')); ?></a>
                    <?php if ($monDisp): ?><a href="/lineatiempo/historial/exportar?proyecto=<?php echo (int)$proyecto->id; ?>"><i class="fa-solid fa-clock-rotate-left"></i> <?php echo s(t('Historial de cambios (PDF)')); ?></a><?php endif; ?>
                </div>
            </details>
        <?php endif; ?>
        <a href="/programa?proyecto=<?php echo (int)$proyecto->id; ?>" class="btn btn-ghost">← <?php echo s(t('Programa')); ?></a>
    </div>
</div>

<?php include __DIR__ . '/../templates/recorrido-aviso.php'; ?>
<?php if (!empty($_GET['error'])): ?><div class="alerta alerta-error" role="alert"><?php echo s($_GET['error']); ?></div><?php endif; ?>

<div class="suite-kpis">
    <div class="suite-kpi">
        <span class="suite-kpi-icono"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small><?php echo s(t('Actividades')); ?></small><strong><?php echo (int)$lt['total']; ?></strong><span><?php echo !empty($lt['totalSub']) ? (int)$lt['totalSub'] . ' subactividades' : 'en la línea de tiempo'; ?></span></span>
    </div>
    <div class="suite-kpi <?php echo $lt['conRestriccion'] ? 'is-warning' : ''; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small><?php echo s(t('Con restricción')); ?></small><strong><?php echo (int)$lt['conRestriccion']; ?></strong><span>cuellos de botella activos</span></span>
    </div>
    <div class="suite-kpi is-info">
        <span class="suite-kpi-icono"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small><?php echo s(t('Partidas')); ?></small><strong><?php echo count($partidasSel); ?></strong><span>agrupadas por color</span></span>
    </div>
    <div class="suite-kpi">
        <span class="suite-kpi-icono"><i class="fa-regular fa-calendar" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small><?php echo s(t('Horizonte')); ?></small><strong><?php echo s(fecha_corta_es($proyecto->fecha_inicio)); ?></strong><span>a <?php echo s(fecha_corta_es($proyecto->fecha_fin)); ?></span></span>
    </div>
</div>

<form class="card lt-filtros suite-toolbar" method="get" action="/lineatiempo">
    <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>">
    <label><?php echo s(t('Partida')); ?> <select name="partida" onchange="this.form.submit()">
        <option value=""><?php echo s(t('Todas')); ?></option>
        <?php foreach ($partidasSel as $pid => $nombre): ?>
            <option value="<?php echo (int)$pid; ?>"<?php echo $filtros['partida'] === $pid ? ' selected' : ''; ?>><?php echo s($nombre); ?></option>
        <?php endforeach; ?>
    </select></label>
    <label><?php echo s(t('Estado')); ?> <select name="estado" onchange="this.form.submit()">
        <?php foreach ($estados as $k => $texto): ?>
            <option value="<?php echo $k; ?>"<?php echo $filtros['estado'] === $k ? ' selected' : ''; ?>><?php echo s(t($texto)); ?></option>
        <?php endforeach; ?>
    </select></label>
    <label class="campo-check"><input type="checkbox" name="restriccion" value="1"<?php echo $filtros['restriccion'] ? ' checked' : ''; ?> onchange="this.form.submit()"> <?php echo s(t('Solo con restricción')); ?></label>
    <label class="campo-check"><input type="checkbox" name="icono" value="1"<?php echo !empty($filtros['icono']) ? ' checked' : ''; ?> onchange="this.form.submit()"> <?php echo s(t('Icono de actividad')); ?></label>
    <input type="hidden" name="sub" value="0">
    <label class="campo-check"><input type="checkbox" name="sub" value="1"<?php echo !empty($filtros['sub']) ? ' checked' : ''; ?> onchange="this.form.submit()"> <?php echo s(t('Mostrar subactividades')); ?></label>
    <span class="lt-nav" role="group" aria-label="<?php echo s(t('Navegar por meses')); ?>">
        <button type="button" class="btn btn-sm btn-ghost" id="lt-prev" title="<?php echo s(t('Mes anterior')); ?>" aria-label="<?php echo s(t('Mes anterior')); ?>"><i class="fa-solid fa-chevron-left"></i></button>
        <button type="button" class="btn btn-sm btn-ghost" id="lt-hoy" title="<?php echo s(t('Hoy')); ?>" aria-label="<?php echo s(t('Hoy')); ?>"><i class="fa-solid fa-location-crosshairs"></i></button>
        <button type="button" class="btn btn-sm btn-ghost" id="lt-next" title="<?php echo s(t('Mes siguiente')); ?>" aria-label="<?php echo s(t('Mes siguiente')); ?>"><i class="fa-solid fa-chevron-right"></i></button>
    </span>
    <span class="lt-contador" aria-live="polite"><strong id="lt-cont-total"><?php echo (int)$lt['total']; ?></strong> <?php echo s(t('actividades')); ?><?php if (!empty($lt['totalSub'])): ?> · <strong><?php echo (int)$lt['totalSub']; ?></strong> <?php echo s(t('subactividades')); ?><?php endif; ?><span id="lt-cont-restr"<?php echo $lt['conRestriccion'] ? '' : ' hidden'; ?>> · <strong id="lt-cont-restr-n"><?php echo (int)$lt['conRestriccion']; ?></strong> <?php echo s(t('con restricción')); ?></span></span>
</form>

<div id="lt-aviso" class="lt-aviso" hidden aria-live="polite"></div>

<?php if ($monDisp): ?>
<div class="lt-hist-overlay" id="lt-hist-overlay" hidden></div>
<aside class="lt-hist-panel" id="lt-hist-panel" aria-hidden="true" aria-labelledby="lt-hist-titulo">
    <header class="pn-cab lt-hist-cab">
        <span class="pn-cab-ico"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span>
        <div class="pn-cab-txt">
            <b id="lt-hist-titulo"><?php echo s(t('Historial de la Línea de tiempo')); ?></b>
            <small id="lt-hist-estado"><?php echo $monActivo ? s(t('Grabando cambios')) : s(t('Grabación en pausa')); ?></small>
        </div>
        <div class="pn-cab-acc">
            <?php if (puede_descargar()): ?>
                <a class="btn btn-sm btn-ghost" id="lt-hist-export" href="/lineatiempo/historial/exportar?proyecto=<?php echo (int)$proyecto->id; ?>" title="<?php echo s(t('Exportar el historial filtrado a PDF')); ?>"><i class="fa-regular fa-file-pdf"></i> PDF</a>
            <?php endif; ?>
            <button type="button" class="btn btn-sm btn-ghost" id="lt-hist-cerrar" aria-label="<?php echo s(t('Cerrar historial')); ?>"><i class="fa-solid fa-xmark"></i></button>
        </div>
    </header>
    <div class="lt-hist-cuerpo">
        <div class="pn-chips lt-hist-resumen" id="lt-hist-resumen" aria-label="<?php echo s(t('Resumen por motivo')); ?>"></div>
        <div class="lt-hist-filtros">
            <label class="pn-busca lt-hist-busca"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" id="lt-hist-q" placeholder="<?php echo s(t('Buscar actividad o código…')); ?>" aria-label="<?php echo s(t('Buscar actividad o código')); ?>" autocomplete="off"></label>
            <select id="lt-hist-motivo" aria-label="<?php echo s(t('Motivo')); ?>">
                <option value=""><?php echo s(t('Todos los motivos')); ?></option>
                <?php foreach ($motivosTodos as $clave => $m): ?><option value="<?php echo s($clave); ?>"><?php echo s(t($m['titulo'])); ?></option><?php endforeach; ?>
            </select>
            <select id="lt-hist-usuario" aria-label="<?php echo s(t('Usuario')); ?>">
                <option value=""><?php echo s(t('Todos los usuarios')); ?></option>
                <?php foreach ($usuariosLt as $u): ?><option value="<?php echo (int)$u['id']; ?>"><?php echo s($u['nombre']); ?></option><?php endforeach; ?>
            </select>
            <label class="lt-hist-fecha"><?php echo s(t('Desde')); ?> <input type="date" id="lt-hist-desde"></label>
            <label class="lt-hist-fecha"><?php echo s(t('Hasta')); ?> <input type="date" id="lt-hist-hasta"></label>
            <button type="button" class="btn btn-sm btn-ghost" id="lt-hist-limpiar"><i class="fa-solid fa-filter-circle-xmark"></i> <?php echo s(t('Limpiar')); ?></button>
        </div>
        <div class="lt-hist-lista" id="lt-hist-lista" aria-live="polite"></div>
        <div class="lt-hist-pie"><button type="button" class="btn btn-sm btn-primary" id="lt-hist-mas" hidden><i class="fa-solid fa-angles-down"></i> <?php echo s(t('Cargar más')); ?></button></div>
    </div>
</aside>
<?php endif; ?>

<?php if ($monDisp && $puedeEditar): ?>
<div class="modal-overlay lt-motivo-overlay" id="lt-motivo-modal" aria-hidden="true">
    <div class="modal-card ventana-modal lt-motivo-card" role="dialog" aria-modal="true" aria-labelledby="lt-motivo-titulo" aria-describedby="lt-motivo-fechas">
        <header class="ventana-cab">
            <span class="modal-icono ventana-icono" aria-hidden="true"><i class="fa-solid fa-clock-rotate-left"></i></span>
            <div class="ventana-cab-txt">
                <span class="ventana-eyebrow"><?php echo s(t('Historial de la Línea de tiempo')); ?></span>
                <h3 class="modal-titulo" id="lt-motivo-titulo"><?php echo s(t('¿Por qué se movió esta actividad?')); ?></h3>
            </div>
            <button type="button" class="lt-motivo-x" id="lt-motivo-x" title="<?php echo s(t('Cerrar y guardar sin motivo')); ?>" aria-label="<?php echo s(t('Cerrar y guardar sin motivo')); ?>"><i class="fa-solid fa-xmark"></i></button>
        </header>
        <div class="ventana-cuerpo">
            <p class="lt-motivo-act" id="lt-motivo-act"></p>
            <p class="lt-motivo-fechas mono" id="lt-motivo-fechas"></p>
            <div class="lt-motivo-opciones" role="radiogroup" aria-label="<?php echo s(t('Motivo del cambio')); ?>">
                <?php foreach ($motivosModal as $clave => $m): ?>
                    <label class="lt-motivo-op">
                        <input type="radio" name="lt-motivo" value="<?php echo s($clave); ?>">
                        <span><b><?php echo s(t($m['titulo'])); ?></b><small><?php echo s(t($m['desc'])); ?></small></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <label class="lt-motivo-nota" for="lt-motivo-nota">
                <span id="lt-motivo-nota-lbl"><?php echo s(t('Detalle (opcional)')); ?></span>
                <textarea id="lt-motivo-nota" rows="2" maxlength="500" placeholder="<?php echo s(t('Agrega una nota para el historial…')); ?>"></textarea>
            </label>
            <p class="modal-error" id="lt-motivo-error" role="alert" hidden></p>
            <p class="lt-motivo-aviso"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <?php echo s(t('Si cierras esta ventana, el cambio se guarda como «Sin motivo».')); ?></p>
        </div>
        <div class="modal-acciones ventana-pie">
            <button type="button" class="btn btn-ghost" id="lt-motivo-sin"><i class="fa-solid fa-forward"></i> <?php echo s(t('Guardar sin motivo')); ?></button>
            <button type="button" class="btn btn-primary" id="lt-motivo-ok"><i class="fa-solid fa-check"></i> <?php echo s(t('Guardar motivo')); ?></button>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card lt-lienzo">
    <div class="lt-lienzo-cab">
        <div>
            <h3><i class="fa-solid fa-chart-gantt"></i> <?php echo s(t('Cronograma diario')); ?></h3>
            <p class="text-muted text-sm"><?php echo s(t('Barras por día con estado, avance y restricciones.')); ?></p>
        </div>
        <span class="suite-chip is-primary"><i class="fa-solid fa-calendar-day"></i> <?php echo (int)$lt['total']; ?> actividades</span>
    </div>
    <div class="lt-leyenda">
        <span><i class="lt-sw" style="background:#3b82f6"></i> <?php echo s(t('Color de su partida')); ?></span>
        <span><i class="lt-sw lt-sw-nohab"></i> <?php echo s(t('Día no hábil (jornada o festivo)')); ?></span>
        <span><i class="lt-sw lt-sw-hoy"></i> <?php echo s(t('Hoy')); ?></span>
        <span><i class="lt-chip-est lt-ley-ico st-no_iniciada"><svg viewBox="0 0 16 16"><path d="M4.5 4.5l7 7m0-7l-7 7" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg></i><i class="lt-chip-est lt-ley-ico st-en_proceso"><svg viewBox="0 0 16 16"><circle cx="8" cy="8" r="5.8" fill="none" stroke="currentColor" stroke-width="2"/><path d="M8 4.4V8l2.6 1.7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></i><i class="lt-chip-est lt-ley-ico st-completada"><svg viewBox="0 0 16 16"><path d="M3 8.5l3.5 3.5L13 5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></i><?php echo s(t('Estado: no iniciada · en proceso · completada')); ?></span>
        <span><i class="lt-chip-restr lt-ley-ico"><svg viewBox="0 0 16 16"><path d="M8 2.4 14.6 13.6H1.4z" fill="#fff"/><rect x="7.2" y="6" width="1.6" height="4.4" rx=".8" fill="#ef4444"/><circle cx="8" cy="12.2" r="1" fill="#ef4444"/></svg></i><?php echo s(t('Con restricción')); ?></span>
        <span>◆ <?php echo s(t('Hito (solo se mueve completo)')); ?></span>
    </div>
    <div class="lt-scroll" id="lt-scroll" tabindex="0" role="region" aria-label="Línea de tiempo: usa las flechas o la rueda para recorrer las fechas"><div class="lt-labels" id="lt-labels"></div><div class="lt-canvas" id="lt-canvas"></div></div>
</div>

<p class="text-muted text-sm lt-ayuda"><?php echo $puedeEditar
    ? s(t('Arrastra el cuerpo de una barra para cambiar inicio y fin juntos; arrastra las flechas ◀ ▶ de sus extremos para cambiar solo el inicio o solo el fin. Usa la rueda del ratón sobre el diagrama para ampliar o reducir, mantenla presionada (botón central) para arrastrar el diagrama y ‹ › para cambiar de mes. Al soltar, la fecha se ajusta al día hábil más cercano y se guarda sin recargar. Si las dependencias están en modo automático, las actividades sucesoras se recorren solas. La casilla «Icono de actividad» muestra la imagen de cada actividad en forma circular sobre su barra. Con «Grabar historial» activo se guarda una captura inicial y cada movimiento pide el motivo; el botón «Historial» muestra los cambios registrados.'))
    : s(t('Los cambios de fechas se hacen en el Programa; aquí solo se consulta. Con el botón «Historial» puedes ver los cambios registrados.')); ?></p>

<script>window.LT = <?php echo json_encode($lt, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>; window.LT.puedeEditar = <?php echo $puedeEditar ? 'true' : 'false'; ?>; window.LT.soloRestriccion = <?php echo !empty($filtros['restriccion']) ? 'true' : 'false'; ?>;</script>
<script src="/vendor/lineatiempo.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/lineatiempo.js'); ?>"></script>
