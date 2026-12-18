<?php
$puedeGestionar = puede_gestionar_proyecto($proyecto);
$meses = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$mes = (int)date('n', strtotime($mesActual . '-01'));
$anio = date('Y', strtotime($mesActual . '-01'));
$mesAnterior = date('Y-m', strtotime($mesActual . '-01 -1 month'));
$mesSiguiente = date('Y-m', strtotime($mesActual . '-01 +1 month'));
$mesHoy = date('Y-m');

$primerDia = new DateTime($mesActual . '-01');
$ultimoDia = clone $primerDia;
$ultimoDia->modify('last day of this month');
$diasEnMes = (int)$ultimoDia->format('d');
$primerDiaSemana = (int)$primerDia->format('N');

$actividadesPorDia = [];
foreach ($actividades as $item) {
    foreach ($item['dias_en_mes'] as $dia) $actividadesPorDia[$dia][] = $item;
}
$festivosMap = [];
foreach ($festivos as $f) $festivosMap[$f->fecha] = $f;

$diasHabiles = 0;
$nFestivosMes = 0;
for ($dia = 1; $dia <= $diasEnMes; $dia++) {
    $fecha = $mesActual . '-' . str_pad($dia, 2, '0', STR_PAD_LEFT);
    if ($calendario->esHabil($fecha)) $diasHabiles++;
    if (isset($festivosMap[$fecha])) $nFestivosMes++;
}
$nActividades = count(array_filter($actividades, fn($i) => ($i['tipo'] ?? '') === 'actividad'));
$nSubactividades = count($actividades) - $nActividades;
$nCompletadas = count(array_filter($actividades, fn($i) => $i['actividad']->status === 'completada'));

$diasSemana = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
$mesesMin = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$estadosTexto = ['no_iniciada' => 'No iniciada', 'en_proceso' => 'En proceso', 'completada' => 'Completada'];

$diasDatos = [];
for ($dia = 1; $dia <= $diasEnMes; $dia++) {
    $fecha = $mesActual . '-' . str_pad($dia, 2, '0', STR_PAD_LEFT);
    $festivo = $festivosMap[$fecha] ?? null;
    $diasDatos[$fecha] = [
        'etiqueta' => $diasSemana[(int)date('N', strtotime($fecha))] . ', ' . $dia . ' de ' . $mesesMin[$mes] . ' de ' . $anio,
        'festivo' => $festivo ? (string)($festivo->motivo ?: 'Día festivo') : null,
        'habil' => $calendario->esHabil($fecha),
        'factor' => $calendario->getFactor($fecha),
        'hoy' => $fecha === date('Y-m-d'),
        'items' => [],
    ];
}
foreach ($actividadesPorDia as $dia => $items) {
    $fecha = $mesActual . '-' . str_pad((int)$dia, 2, '0', STR_PAD_LEFT);
    if (!isset($diasDatos[$fecha])) continue;
    foreach ($items as $item) {
        $esSub = ($item['tipo'] ?? '') === 'subactividad';
        $act = $item['actividad'];
        $diasDatos[$fecha]['items'][] = [
            'tipo' => $esSub ? 'subactividad' : 'actividad',
            'id' => (int)$act->id,
            'codigo' => (string)$act->codigo,
            'nombre' => (string)$act->nombre,
            'partida' => (string)($item['partida']->nombre ?? ''),
            'padre' => $esSub && isset($item['padre']) ? (string)$item['padre']->nombre : '',
            'progreso' => (int)$act->progreso,
            'status' => (string)$act->status,
            'status_label' => $estadosTexto[$act->status] ?? ucfirst(str_replace('_', ' ', (string)$act->status)),
            'fecha_inicio' => (string)$act->fecha_inicio,
            'fecha_fin' => (string)$act->fecha_fin,
            'editar' => $esSub
                ? '/programa/subactividades/editar?id=' . (int)$act->id . '&volver=programa'
                : '/programa/actividades/editar?id=' . (int)$act->id,
        ];
    }
}
$calDiaDatos = [
    'dias' => $diasDatos,
    'puede_editar' => (bool)$puedeGestionar,
    'marca_sub' => marca_subactividad(true),
];
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-calendar-days"></i> Calendario del Proyecto</h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · <?php echo s($proyecto->codigo); ?> · <?php echo $meses[$mes]; ?> <?php echo $anio; ?></p>
        <div class="herr-meta">
            <span class="herr-chip"><i class="fa-solid fa-briefcase"></i><b><?php echo $diasHabiles; ?></b> días hábiles</span>
            <span class="herr-chip<?php echo $nFestivosMes ? '' : ' herr-chip-suave'; ?>"><i class="fa-solid fa-ban"></i><b><?php echo $nFestivosMes; ?></b> festivo<?php echo $nFestivosMes === 1 ? '' : 's'; ?></span>
            <span class="herr-chip herr-chip-suave"><i class="fa-solid fa-list-check"></i><b><?php echo $nActividades; ?></b> actividades<?php echo $nSubactividades ? ' · ' . $nSubactividades . ' sub' : ''; ?></span>
        </div>
    </div>
    <div class="la-controles">
        <?php if ($puedeGestionar && !is_visitante()): ?><a href="/compartir?proyecto=<?php echo s($proyecto->id); ?>#calendario" class="btn btn-ghost" title="Suscribe tu celular al calendario del proyecto (.ics)"><i class="fa-solid fa-calendar-plus"></i> Suscribir (.ics)</a><?php endif; ?>
        <a href="/ajustes?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-ghost"><i class="fa-solid fa-gear"></i> Ajustes</a>
        <a href="/programa?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> Programa</a>
    </div>
</div>

<div class="suite-kpis">
    <div class="suite-kpi">
        <span class="suite-kpi-icono"><i class="fa-solid fa-briefcase" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Días hábiles</small><strong><?php echo $diasHabiles; ?></strong><span>en <?php echo $meses[$mes]; ?> según la jornada del proyecto</span></span>
    </div>
    <div class="suite-kpi is-info">
        <span class="suite-kpi-icono"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Actividades del mes</small><strong><?php echo $nActividades; ?></strong><span><?php echo $nSubactividades; ?> subactividad<?php echo $nSubactividades === 1 ? '' : 'es'; ?> incluidas</span></span>
    </div>
    <div class="suite-kpi <?php echo $nCompletadas === $nActividades && $nActividades ? 'is-success' : ''; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Completadas</small><strong><?php echo $nCompletadas; ?></strong><span>de <?php echo $nActividades; ?> actividad<?php echo $nActividades === 1 ? '' : 'es'; ?></span></span>
    </div>
    <div class="suite-kpi <?php echo $nFestivosMes ? 'is-warning' : ''; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-ban" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Festivos</small><strong><?php echo $nFestivosMes; ?></strong><span>días no laborables en el mes</span></span>
    </div>
</div>

<div class="cal-toolbar">
    <div class="cal-toolbar-mes"><i class="fa-regular fa-calendar"></i> <?php echo $meses[$mes]; ?> <small><?php echo $anio; ?></small></div>
    <div class="cal-toolbar-grupo">
        <form method="get" action="/calendario" class="m-0">
            <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>">
            <input type="hidden" name="mes" value="<?php echo s($mesActual); ?>">
            <input type="hidden" name="sub" value="0">
            <label class="campo-check"><input type="checkbox" name="sub" value="1"<?php echo !empty($mostrarSub) ? ' checked' : ''; ?> onchange="this.form.submit()"> Subactividades</label>
        </form>
        <a href="/calendario?proyecto=<?php echo s($proyecto->id); ?>&mes=<?php echo s($mesAnterior); ?>" class="btn btn-sm btn-ghost" aria-label="Mes anterior"><i class="fa-solid fa-chevron-left"></i> Anterior</a>
        <?php if ($mesActual !== $mesHoy): ?><a href="/calendario?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-sm btn-secondary">Hoy</a><?php endif; ?>
        <a href="/calendario?proyecto=<?php echo s($proyecto->id); ?>&mes=<?php echo s($mesSiguiente); ?>" class="btn btn-sm btn-ghost" aria-label="Mes siguiente">Siguiente <i class="fa-solid fa-chevron-right"></i></a>
        <?php if ($puedeGestionar): ?>
            <button type="button" class="btn btn-sm btn-primary" id="cal-crear-actividad" data-url="/programa/actividades/crear?proyecto=<?php echo s($proyecto->id); ?>&modal=1"><i class="fa-solid fa-plus"></i> Crear actividad</button>
        <?php endif; ?>
    </div>
</div>

<div class="suite-panel">
    <div class="cal-panel-cab">
        <h3><i class="fa-regular fa-calendar"></i> <?php echo $meses[$mes]; ?> <?php echo $anio; ?></h3>
        <div class="cal-leyenda">
            <span class="is-no"><i></i> No iniciada</span>
            <span class="is-proceso"><i></i> En proceso</span>
            <span class="is-hecha"><i></i> Completada</span>
            <span class="is-festivo"><i></i> Festivo</span>
        </div>
    </div>
    <div class="suite-panel-cuerpo">
    <div class="calendario-mes">
        <div class="calendario-grid">
            <div class="calendario-dia-header">Lun</div>
            <div class="calendario-dia-header">Mar</div>
            <div class="calendario-dia-header">Mié</div>
            <div class="calendario-dia-header">Jue</div>
            <div class="calendario-dia-header">Vie</div>
            <div class="calendario-dia-header">Sáb</div>
            <div class="calendario-dia-header">Dom</div>

            <?php
            for ($i = 1; $i < $primerDiaSemana; $i++) {
                echo '<div class="calendario-dia calendario-dia-vacio"></div>';
            }

            for ($dia = 1; $dia <= $diasEnMes; $dia++) {
                $fechaActual = $mesActual . '-' . str_pad($dia, 2, '0', STR_PAD_LEFT);
                $esHoy = $fechaActual === date('Y-m-d');
                $esFestivo = isset($festivosMap[$fechaActual]);
                $esHabil = $calendario->esHabil($fechaActual);
                $tieneActividades = isset($actividadesPorDia[$dia]);
                $etiquetaDia = $diasDatos[$fechaActual]['etiqueta'];

                $clases = ['calendario-dia'];
                if ($esHoy) $clases[] = 'calendario-dia-hoy';
                if ($esFestivo) $clases[] = 'calendario-dia-festivo';
                if (!$esHabil) $clases[] = 'calendario-dia-inhabil';
                if ($tieneActividades) $clases[] = 'calendario-dia-con-actividades';
                ?>
                <div class="<?php echo implode(' ', $clases); ?>" data-cal-dia="<?php echo s($fechaActual); ?>">
                    <button type="button" class="dia-numero" data-cal-dia-abrir="<?php echo s($fechaActual); ?>" aria-label="Ver actividades del día <?php echo s($etiquetaDia); ?>" title="Ver actividades del día"><?php echo $dia; ?></button>
                    <?php if ($esFestivo): ?>
                        <div class="dia-badge" title="<?php echo s($festivosMap[$fechaActual]->motivo); ?>">
                            <i class="fa-solid fa-ban"></i> <?php echo s(substr($festivosMap[$fechaActual]->motivo, 0, 15)); ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($tieneActividades): ?>
                        <div class="dia-actividades">
                            <?php foreach (array_slice($actividadesPorDia[$dia], 0, 2) as $item): $esSub = ($item['tipo'] ?? '') === 'subactividad'; ?>
                                <a href="<?php echo $esSub ? '/programa/subactividades/editar?id=' . (int)$item['actividad']->id . '&volver=programa' : '/programa/actividades/editar?id=' . (int)$item['actividad']->id; ?>"
                                   <?php echo $puedeGestionar && !$esSub ? 'data-editar-actividad="' . (int)$item['actividad']->id . '"' : ''; ?>
                                   class="dia-actividad status-<?php echo s($item['actividad']->status); ?><?php echo $esSub ? ' dia-actividad-sub' : ''; ?>"
                                   title="<?php echo s($item['actividad']->codigo . ': ' . $item['actividad']->nombre . ' (' . $item['actividad']->progreso . '%)'); ?>">
                                    <div class="dia-actividad-codigo"><?php echo s($item['actividad']->codigo); ?></div>
                                    <div class="dia-actividad-nombre"><?php echo marca_subactividad($esSub); ?><?php echo s($item['actividad']->nombre); ?></div>
                                    <div class="dia-actividad-progreso"><?php echo s($item['actividad']->progreso); ?>%</div>
                                </a>
                            <?php endforeach; ?>
                            <?php if (count($actividadesPorDia[$dia]) > 2): ?>
                                <div class="dia-actividad-mas">+<?php echo count($actividadesPorDia[$dia]) - 2; ?> más</div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php
            }
            ?>
        </div>
    </div>
    </div>
</div>

<?php if (!empty($actividades)): ?>
<div class="suite-panel">
    <div class="cal-tabla-cab">
        <h4><i class="fa-solid fa-list-check"></i> Actividades y subactividades del mes <span class="suite-chip is-primary"><?php echo count($actividades); ?></span></h4>
        <span class="text-muted text-sm">Haz clic en una actividad para editarla en una ventana.</span>
    </div>
    <div class="suite-panel-cuerpo">
        <div class="tabla-wrapper">
            <table class="tabla">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Nombre</th>
                        <th class="hide-m">Partida</th>
                        <th class="hide-m">Progreso</th>
                        <th>Status</th>
                        <th class="hide-m">Días en este mes</th>
                        <?php if (puede_gestionar_proyecto($proyecto)): ?><th>Acciones</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($actividades as $item): $esSub = ($item['tipo'] ?? '') === 'subactividad'; ?>
                        <tr class="<?php echo $esSub ? 'cal-fila-sub' : ''; ?>">
                            <td class="mono"><?php echo s($item['actividad']->codigo); ?></td>
                            <td><?php echo marca_subactividad($esSub); ?><?php echo s($item['actividad']->nombre); ?></td>
                            <td class="text-sm text-muted hide-m"><?php echo s($item['partida']->nombre); ?></td>
                            <td class="mono hide-m"><?php echo s($item['actividad']->progreso); ?>%</td>
                            <td>
                                <span class="badge-status status-<?php echo s($item['actividad']->status); ?>">
                                    <?php echo s(ucfirst(str_replace('_', ' ', $item['actividad']->status))); ?>
                                </span>
                            </td>
                            <td class="mono hide-m"><?php echo s(implode(', ', $item['dias_en_mes'])); ?></td>
                            <?php if (puede_gestionar_proyecto($proyecto)): ?>
                                <td>
                                    <?php if ($esSub): ?>
                                        <a href="/programa/subactividades/editar?id=<?php echo s($item['actividad']->id); ?>&volver=programa" class="btn btn-xs btn-ghost"><i class="fa-solid fa-pen"></i> Editar</a>
                                    <?php else: ?>
                                        <a href="/programa/actividades/editar?id=<?php echo s($item['actividad']->id); ?>" data-editar-actividad="<?php echo (int)$item['actividad']->id; ?>" class="btn btn-xs btn-ghost"><i class="fa-solid fa-pen"></i> Editar</a>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php else: ?>
<div class="suite-panel">
    <?php echo estado_vacio('fa-calendar-xmark', 'Sin actividades este mes', 'No hay actividades programadas en este mes. Cambia de mes o crea una actividad para verla aquí.', $puedeGestionar ? ['texto' => 'Crear actividad', 'url' => '#', 'icono' => 'fa-plus'] : null); ?>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var b = document.querySelector('.suite-panel .estado-vacio .btn-primary');
    if (b && b.getAttribute('href') === '#') { b.addEventListener('click', function (e) { e.preventDefault(); var c = document.getElementById('cal-crear-actividad'); if (c) c.click(); }); }
});
</script>
<?php endif; ?>

<div class="modal-overlay" id="cal-dia-modal" aria-hidden="true">
    <div class="modal-card ventana-modal cal-dia-card" role="dialog" aria-modal="true" aria-labelledby="cal-dia-titulo">
        <div class="ventana-cab cal-dia-cab">
            <span class="ventana-icono" aria-hidden="true"><i class="fa-solid fa-calendar-day"></i></span>
            <div class="ventana-cab-txt">
                <span class="ventana-eyebrow">Calendario</span>
                <h3 id="cal-dia-titulo">Actividades del día</h3>
                <p id="cal-dia-sub"></p>
            </div>
            <button type="button" class="ventana-x" id="cal-dia-cerrar" aria-label="Cerrar" title="Cerrar"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="ventana-cuerpo cal-dia-cuerpo" id="cal-dia-cuerpo"></div>
        <div class="ventana-pie">
            <button type="button" class="btn btn-ghost" id="cal-dia-cerrar-pie">Cerrar</button>
        </div>
    </div>
</div>

<?php if ($puedeGestionar): ?>
<div class="modal-overlay" id="cal-modal" aria-hidden="true">
    <div class="modal-card cal-modal-card" role="dialog" aria-modal="true" aria-labelledby="cal-modal-titulo">
        <div class="cal-modal-cab ventana-cab">
            <span class="ventana-icono" aria-hidden="true"><i class="fa-solid fa-calendar-plus"></i></span>
            <div class="ventana-cab-txt">
                <span class="ventana-eyebrow">Calendario</span>
                <h3 id="cal-modal-titulo">Actividad</h3>
                <p>Captura o ajusta la actividad sin salir del calendario.</p>
            </div>
            <button type="button" class="ventana-x" id="cal-modal-cerrar" aria-label="Cerrar"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <p class="text-muted text-sm" id="cal-modal-cargando">Cargando…</p>
        <iframe id="cal-modal-frame" title="Formulario de actividad"></iframe>
    </div>
</div>
<?php endif; ?>

<script>
window.CAL_DIA_DATOS = <?php echo json_encode($calDiaDatos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script>
(function () {
    const datos = window.CAL_DIA_DATOS || { dias: {}, puede_editar: false, marca_sub: '' };
    const grid = document.querySelector('.calendario-grid');
    const diaModal = document.getElementById('cal-dia-modal');
    const diaCuerpo = document.getElementById('cal-dia-cuerpo');
    const diaTitulo = document.getElementById('cal-dia-titulo');
    const diaSub = document.getElementById('cal-dia-sub');
    const diaCerrar = document.getElementById('cal-dia-cerrar');
    const diaCerrarPie = document.getElementById('cal-dia-cerrar-pie');
    let focoDia = null;

    const editModal = document.getElementById('cal-modal');
    const frame = document.getElementById('cal-modal-frame');
    const editTitulo = document.getElementById('cal-modal-titulo');
    const editCargando = document.getElementById('cal-modal-cargando');
    const editCerrar = document.getElementById('cal-modal-cerrar');

    const plural = (n, singular, pluralTxt) => n + ' ' + (n === 1 ? singular : pluralTxt);
    const el = (tag, clase, texto) => {
        const nodo = document.createElement(tag);
        if (clase) nodo.className = clase;
        if (texto !== undefined && texto !== null) nodo.textContent = String(texto);
        return nodo;
    };
    const icono = (nombre) => {
        const i = document.createElement('i');
        i.className = 'fa-solid ' + nombre;
        i.setAttribute('aria-hidden', 'true');
        return i;
    };
    const fechaCorta = (ymd) => {
        const p = String(ymd || '').split('-');
        return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : String(ymd || '');
    };
    const estadoClase = (status) => ['no_iniciada', 'en_proceso', 'completada'].includes(status) ? status : 'no_iniciada';

    const cerrarDia = (restaurarFoco = true) => {
        if (!diaModal || !diaModal.classList.contains('abierto')) return;
        diaModal.classList.remove('abierto');
        diaModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('cal-dia-modal-abierto');
        if (restaurarFoco && focoDia && typeof focoDia.focus === 'function') focoDia.focus();
    };

    const chipDia = (texto, clase, iconoNombre) => {
        const chip = el('span', 'cal-dia-chip ' + clase);
        if (iconoNombre) chip.append(icono(iconoNombre));
        chip.append(document.createTextNode(texto));
        return chip;
    };

    const abrirDia = (fecha) => {
        const dia = datos.dias && datos.dias[fecha];
        if (!dia || !diaModal || !diaCuerpo) return;
        const items = Array.isArray(dia.items) ? dia.items : [];
        const nActs = items.filter(x => x.tipo === 'actividad').length;
        const nSubs = items.length - nActs;
        const resumen = items.length
            ? [nActs ? plural(nActs, 'actividad', 'actividades') : '', nSubs ? plural(nSubs, 'subactividad', 'subactividades') : ''].filter(Boolean).join(' · ')
            : 'Sin actividades programadas';

        focoDia = document.activeElement;
        if (diaTitulo) diaTitulo.textContent = dia.etiqueta || 'Actividades del día';
        if (diaSub) diaSub.textContent = resumen;

        diaCuerpo.replaceChildren();

        const chips = el('div', 'cal-dia-chips');
        if (dia.hoy) chips.append(chipDia('Hoy', 'is-hoy', 'fa-calendar-day'));
        if (dia.festivo) {
            chips.append(chipDia('Festivo: ' + dia.festivo, 'is-festivo', 'fa-ban'));
        } else if (dia.habil) {
            const factor = Math.round((Number(dia.factor) || 0) * 100);
            chips.append(chipDia(factor !== 100 ? 'Día hábil · jornada ' + factor + ' %' : 'Día hábil', 'is-habil', 'fa-briefcase'));
        } else {
            chips.append(chipDia('No laborable', 'is-inhabil', 'fa-ban'));
        }
        diaCuerpo.append(chips);

        if (!items.length) {
            const vacio = el('div', 'cal-dia-vacio');
            vacio.append(icono('fa-calendar-xmark'));
            vacio.append(el('strong', '', 'Sin actividades programadas'));
            vacio.append(el('span', '', 'No hay actividades ni subactividades para este día.'));
            diaCuerpo.append(vacio);
        } else {
            const lista = el('div', 'cal-dia-lista');
            items.forEach(item => {
                const esSub = item.tipo === 'subactividad';
                const estado = estadoClase(item.status);
                const tarjeta = el('article', 'cal-dia-item status-' + estado + (esSub ? ' is-sub' : ''));

                const cab = el('div', 'cal-dia-item-cab');
                cab.append(el('span', 'cal-dia-codigo', item.codigo || ''));
                const acciones = el('div', 'cal-dia-item-acciones');
                acciones.append(el('span', 'badge-status status-' + estado, item.status_label || item.status || ''));
                if (datos.puede_editar && item.editar) {
                    const enlace = el('a', 'btn btn-xs btn-ghost');
                    enlace.setAttribute('href', item.editar);
                    if (!esSub) enlace.setAttribute('data-editar-actividad', String(item.id));
                    enlace.append(icono('fa-pen'));
                    enlace.append(document.createTextNode(' Editar'));
                    acciones.append(enlace);
                }
                cab.append(acciones);
                tarjeta.append(cab);

                const nombre = el('div', 'cal-dia-nombre');
                if (esSub && datos.marca_sub) {
                    const marca = document.createElement('template');
                    marca.innerHTML = datos.marca_sub;
                    nombre.append(marca.content.cloneNode(true));
                }
                nombre.append(document.createTextNode(item.nombre || ''));
                tarjeta.append(nombre);

                const meta = el('div', 'cal-dia-meta');
                if (item.partida) {
                    const sp = el('span');
                    sp.append(icono('fa-layer-group'));
                    sp.append(document.createTextNode(item.partida));
                    meta.append(sp);
                }
                if (item.padre) {
                    const sp = el('span');
                    sp.append(icono('fa-diagram-project'));
                    sp.append(document.createTextNode('Subactividad de ' + item.padre));
                    meta.append(sp);
                }
                const rango = item.fecha_inicio === item.fecha_fin
                    ? fechaCorta(item.fecha_inicio)
                    : 'Del ' + fechaCorta(item.fecha_inicio) + ' al ' + fechaCorta(item.fecha_fin);
                const spFechas = el('span');
                spFechas.append(icono('fa-calendar-days'));
                spFechas.append(document.createTextNode(rango));
                meta.append(spFechas);
                tarjeta.append(meta);

                const progreso = Math.max(0, Math.min(100, Number(item.progreso) || 0));
                const prog = el('div', 'cal-dia-progreso');
                const barra = el('span', 'cal-dia-barra');
                const fill = el('span', 'cal-dia-barra-fill');
                fill.style.width = progreso + '%';
                barra.append(fill);
                prog.append(barra);
                prog.append(el('b', '', progreso + '%'));
                tarjeta.append(prog);

                lista.append(tarjeta);
            });
            diaCuerpo.append(lista);
        }

        diaModal.classList.add('abierto');
        diaModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('cal-dia-modal-abierto');
        if (diaCerrar) diaCerrar.focus();
    };

    if (grid) {
        grid.addEventListener('click', e => {
            if (e.target.closest('a')) return;
            const btnDia = e.target.closest('[data-cal-dia-abrir]');
            if (btnDia) {
                e.preventDefault();
                abrirDia(btnDia.dataset.calDiaAbrir);
                return;
            }
            if (e.target.closest('button')) return;
            const celda = e.target.closest('[data-cal-dia]');
            if (celda) abrirDia(celda.dataset.calDia);
        });
    }

    if (diaModal) {
        if (diaCerrar) diaCerrar.addEventListener('click', () => cerrarDia());
        if (diaCerrarPie) diaCerrarPie.addEventListener('click', () => cerrarDia());
        diaModal.addEventListener('click', e => { if (e.target === diaModal) cerrarDia(); });
    }

    // Modal de edición de actividad (solo existe si el usuario puede gestionar)
    const abrirEdicion = (url, texto) => {
        if (!editModal || !frame) return;
        if (editTitulo) editTitulo.textContent = texto;
        if (editCargando) editCargando.hidden = false;
        frame.hidden = true;
        frame.src = url;
        editModal.classList.add('abierto');
        editModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('cal-modal-abierto');
    };
    const cerrarEdicion = () => {
        if (!editModal || !frame) return;
        editModal.classList.remove('abierto');
        editModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('cal-modal-abierto');
        frame.src = 'about:blank';
    };

    if (frame) {
        frame.addEventListener('load', () => {
            if (frame.src !== 'about:blank') {
                if (editCargando) editCargando.hidden = true;
                frame.hidden = false;
            }
        });
    }

    const btnCrear = document.getElementById('cal-crear-actividad');
    if (btnCrear && editModal) {
        btnCrear.addEventListener('click', e => abrirEdicion(e.currentTarget.dataset.url, 'Nueva Actividad'));
    }

    // Clic en una actividad (del calendario, la lista o la modal del día): se edita en el modal; con Ctrl/clic central sigue abriendo la página completa
    document.addEventListener('click', e => {
        const a = e.target.closest('[data-editar-actividad]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        if (!editModal) return;
        e.preventDefault();
        cerrarDia(false);
        abrirEdicion('/programa/actividades/editar?id=' + encodeURIComponent(a.dataset.editarActividad) + '&modal=1', 'Editar Actividad');
    });

    if (editCerrar) editCerrar.addEventListener('click', cerrarEdicion);
    if (editModal) editModal.addEventListener('click', e => { if (e.target === editModal) cerrarEdicion(); });

    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        if (editModal && editModal.classList.contains('abierto')) {
            cerrarEdicion();
        } else if (diaModal && diaModal.classList.contains('abierto')) {
            cerrarDia();
        }
    });

    // El formulario avisa al guardar: se recarga el calendario en el mismo mes
    window.addEventListener('message', e => {
        if (!frame || e.origin !== location.origin || e.source !== frame.contentWindow || !e.data || e.data.tipo !== 'actividad-guardada') return;
        location.reload();
    });
})();
</script>
