<?php // Variables: $proyecto, $filtros, $lista, $analisis, $contratistas, $actividades, $puede, $mensaje
use Classes\Punch;
$pid = (int)$proyecto->id;
$fmt = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '—';
$sevCls = ['critica' => 'critica', 'alta' => 'alta', 'media' => 'media', 'baja' => 'baja'];
// Precarga desde otra herramienta (por ejemplo, una anotación del Comparador)
$q = fn($k, $max) => mb_substr(trim(is_string($_GET[$k] ?? null) ? $_GET[$k] : ''), 0, $max);
$pre = [
    'titulo' => $q('titulo', 200),
    'ubicacion' => $q('ubicacion', 200),
    'descripcion' => $q('descripcion', 3000),
];
$desdeComparador = ($_GET['desde'] ?? '') === 'comparador';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-screwdriver-wrench"></i> <?php echo s(t('Punch list')); ?></h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · pendientes de calidad con fecha de emisión, responsable, fecha límite y fotos antes/después. Haz una inspección con lista de verificación y cada falla se vuelve un pendiente.</p>
        <div class="herr-meta">
            <span class="herr-chip"><i class="fa-solid fa-screwdriver-wrench"></i><b><?php echo (int)$analisis['pendientes']; ?></b> pendientes</span>
            <span class="herr-chip<?php echo $analisis['vencidos'] ? '' : ' herr-chip-suave'; ?>"><i class="fa-solid fa-calendar-xmark"></i><b><?php echo (int)$analisis['vencidos']; ?></b> vencidos</span>
            <span class="herr-chip herr-chip-suave"><i class="fa-solid fa-circle-check"></i><b><?php echo (int)$analisis['cerrados']; ?></b> cerrados</span>
        </div>
    </div>
    <div class="inc-acciones">
        <?php if ($puede): ?><a class="btn btn-primary" href="/punch/inspeccion?proyecto=<?php echo $pid; ?>"><i class="fa-solid fa-list-check"></i> Nueva inspección</a><?php endif; ?>
        <a class="btn btn-ghost" href="/punch/pdf?proyecto=<?php echo $pid; ?>"><i class="fa-solid fa-file-pdf"></i> PDF</a>
        <?php if (is_admin()): ?><a class="btn btn-ghost" href="/informes-ia?proyecto=<?php echo $pid; ?>"><i class="fa-solid fa-file-lines"></i> Informes de IA</a><?php endif; ?>
    </div>
</div>
<?php if (!empty($mensaje)): ?><div class="alerta <?php echo $mensaje['ok'] ? 'alerta-exito' : 'alerta-error'; ?>"><?php echo s($mensaje['texto']); ?></div><?php endif; ?>

<div class="suite-kpis">
    <div class="suite-kpi <?php echo $analisis['pendientes'] ? 'is-warning' : 'is-success'; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Pendientes</small><strong><?php echo (int)$analisis['pendientes']; ?></strong><span>de <?php echo (int)$analisis['total']; ?> en total</span></span>
    </div>
    <div class="suite-kpi <?php echo $analisis['vencidos'] ? 'is-danger' : ''; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-calendar-xmark" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Vencidos</small><strong><?php echo (int)$analisis['vencidos']; ?></strong><span>con la fecha límite pasada</span></span>
    </div>
    <div class="suite-kpi is-success">
        <span class="suite-kpi-icono"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Cerrados</small><strong><?php echo (int)$analisis['cerrados']; ?></strong><span>verificados y cerrados</span></span>
    </div>
    <div class="suite-kpi">
        <span class="suite-kpi-icono"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Antigüedad media</small><strong><?php echo $analisis['edad'] !== null ? $analisis['edad'] . ' d' : '—'; ?></strong><span>de los pendientes abiertos</span></span>
    </div>
</div>

<?php if ($analisis['total']): ?>
<details class="suite-details">
    <summary><span><i class="fa-solid fa-chart-pie"></i> Dónde se repiten los pendientes</span><small class="text-muted">para atacar la causa, no el síntoma</small></summary>
    <div class="inf-gen" style="margin-top:1rem">
        <?php foreach (['categorias' => 'Por categoría', 'contratistas' => 'Por contratista', 'ubicaciones' => 'Por ubicación'] as $k => $tit): ?>
            <div><h4><?php echo $tit; ?></h4><table class="prg-tabla"><thead><tr><th></th><th class="num">Total</th><th class="num">Pendientes</th><th class="num">Graves</th></tr></thead><tbody>
                <?php foreach ($analisis[$k] as $r): ?><tr><td><?php echo s($r['clave']); ?></td><td class="num"><?php echo (int)$r['n']; ?></td><td class="num"><?php echo (int)$r['pendientes']; ?></td><td class="num"><?php echo (int)$r['graves']; ?></td></tr><?php endforeach; ?></tbody></table></div>
        <?php endforeach; ?>
    </div>
</details>
<?php endif; ?>

<?php if ($puede): ?>
<details class="suite-details" id="categorias-punch"><summary><span><i class="fa-solid fa-tags"></i> Categorías</span><small class="text-muted">crea, renombra o elimina las categorías</small></summary>
    <?php $catsUso = \Classes\Catalogo::categoriasConUso((int)$pid, 'punch'); ?>
    <ul class="hist-lista" style="margin-top:1rem">
        <?php foreach ($catsUso as $nom => $inf): ?>
            <li style="display:flex;gap:.6rem;align-items:center;flex-wrap:wrap">
                <form class="m-0" method="post" action="/punch/categoria" style="display:flex; gap:.4rem"><input type="hidden" name="proyecto" value="<?php echo $pid; ?>"><input type="hidden" name="anterior" value="<?php echo s($nom); ?>">
                    <input type="text" name="nombre" value="<?php echo s($nom); ?>" maxlength="60" required><button class="btn btn-sm btn-ghost" type="submit">Renombrar</button></form>
                <small class="text-muted"><?php echo (int)$inf['usos']; ?> pendiente(s)</small>
                <form method="post" action="/punch/categoria/eliminar" data-confirmar="<?php echo s($inf['usos'] ? '¿Eliminar «' . $nom . '»? Los ' . $inf['usos'] . ' pendiente(s) que la usan quedarán sin categoría.' : '¿Eliminar la categoría «' . $nom . '»?'); ?>" style="margin:0"><input type="hidden" name="proyecto" value="<?php echo $pid; ?>"><input type="hidden" name="nombre" value="<?php echo s($nom); ?>"><button class="btn btn-sm btn-ghost" type="submit"><i class="fa-solid fa-trash"></i></button></form>
            </li>
        <?php endforeach; ?>
        <?php if (!$catsUso): ?><li class="text-muted">Aún no hay categorías. Crea la primera o carga las de las plantillas de inspección.</li><?php endif; ?>
    </ul>
    <form method="post" action="/punch/categoria" class="inc-filtros" style="margin-top:1rem"><input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
        <label>Nueva categoría <input type="text" name="nombre" maxlength="60" required></label>
        <button class="btn btn-primary" type="submit">Crear categoría</button></form>
    <form method="post" action="/punch/categorias/sugeridas" style="margin-top:.8rem"><input type="hidden" name="proyecto" value="<?php echo $pid; ?>"><button class="btn btn-sm btn-ghost" type="submit">Cargar las categorías de las plantillas de inspección</button></form>
</details>
<details class="suite-details" id="registrar-punch"><summary><span><i class="fa-solid fa-plus"></i> Registrar un pendiente</span><small class="text-muted">con foto «antes» y responsable</small></summary>
    <form method="post" action="/punch/guardar" enctype="multipart/form-data" class="inc-filtros" style="margin-top:1rem"<?php echo $desdeComparador ? ' id="punch-desde-comparador"' : ''; ?>><input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
        <?php if ($desdeComparador): ?><p class="text-sm text-muted full m-0"><i class="fa-solid fa-code-compare"></i> Precargado desde una anotación del Comparador. Revisa y completa los datos antes de guardar.</p><?php endif; ?>
        <label class="flex-2">Pendiente <input type="text" name="titulo" required maxlength="200" value="<?php echo s($pre['titulo']); ?>"></label>
        <label>Ubicación <input type="text" name="ubicacion" maxlength="200" value="<?php echo s($pre['ubicacion']); ?>"></label>
        <label>Categoría <input type="text" name="categoria" maxlength="60" list="cats"><datalist id="cats"><?php foreach (Punch::categoriasDeProyecto((int)$pid) as $c): ?><option value="<?php echo s($c); ?>"><?php endforeach; ?></datalist></label>
        <label>Severidad <select name="severidad"><?php foreach (Punch::SEVERIDADES as $k => $n): ?><option value="<?php echo $k; ?>"<?php echo $k === 'media' ? ' selected' : ''; ?>><?php echo s($n); ?></option><?php endforeach; ?></select></label>
        <label>Responsable <input type="text" name="responsable" maxlength="150"></label>
        <label>Contratista <input type="text" name="contratista" maxlength="150" list="ctr"><datalist id="ctr"><?php foreach ($contratistas as $c): ?><option value="<?php echo s($c); ?>"><?php endforeach; ?></datalist></label>
        <label>Fecha de emisión <input type="date" name="fecha_emision" value="<?php echo date('Y-m-d'); ?>"></label>
        <label>Fecha límite <input type="date" name="fecha_limite"></label>
        <label>Actividad <select name="actividad_id"><option value="0">(ninguna)</option><?php echo opciones_actividades($actividades, null, 45); ?></select></label>
        <label class="full">Descripción <textarea name="descripcion" rows="2" maxlength="3000"><?php echo s($pre['descripcion']); ?></textarea></label>
        <?php if (!empty($cp['campos'])): ?>
            <?php $cpCampos = $cp['campos']; $cpValores = []; $cpPrefijo = 'cp'; $cpModo = 'label'; include __DIR__ . '/../templates/campos-form.php'; ?>
        <?php endif; ?>
        <label>Foto «antes» <input type="file" name="foto_antes" accept="image/*"></label>
        <button class="btn btn-primary" type="submit">Registrar</button></form></details>
<?php endif; ?>

<form method="get" action="/punch" class="suite-toolbar"><input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
    <label>Estado <select name="estado" onchange="this.form.submit()"><option value="pendientes"<?php echo $filtros['estado'] === 'pendientes' ? ' selected' : ''; ?>>Pendientes</option><option value="">Todos</option><?php foreach (Punch::ESTADOS as $k => $n): ?><option value="<?php echo $k; ?>"<?php echo $filtros['estado'] === $k ? ' selected' : ''; ?>><?php echo s($n); ?></option><?php endforeach; ?></select></label>
    <label>Severidad <select name="severidad" onchange="this.form.submit()"><option value="">Todas</option><?php foreach (Punch::SEVERIDADES as $k => $n): ?><option value="<?php echo $k; ?>"<?php echo $filtros['severidad'] === $k ? ' selected' : ''; ?>><?php echo s($n); ?></option><?php endforeach; ?></select></label>
    <label>Contratista <select name="contratista" onchange="this.form.submit()"><option value="">Todos</option><?php foreach ($contratistas as $c): ?><option<?php echo $filtros['contratista'] === $c ? ' selected' : ''; ?>><?php echo s($c); ?></option><?php endforeach; ?></select></label>
    <label class="flex-1">Buscar <input type="search" name="q" value="<?php echo s($filtros['q']); ?>" placeholder="Título o ubicación"></label><button class="btn btn-ghost" type="submit">Filtrar</button>
    <?php if ($filtros['contratista'] !== ''): ?><a class="btn btn-sm btn-ghost" href="/punch/pdf?proyecto=<?php echo $pid; ?>&contratista=<?php echo urlencode($filtros['contratista']); ?>">PDF de <?php echo s($filtros['contratista']); ?></a><?php endif; ?></form>

<?php $herramienta = 'punch'; $puedeDisenar = $puede; include __DIR__ . '/../listas/_barra.php'; ?>
<?php if (!$lista): ?><div class="suite-panel"><?php echo estado_vacio('fa-screwdriver-wrench', 'Sin pendientes con estos filtros', 'Registra uno arriba o haz una inspección con lista de verificación.', $puede ? ['texto' => 'Registrar pendiente', 'url' => '#registrar-punch', 'icono' => 'fa-plus'] : null); ?></div>
<?php else: $grupoActual = null; $dis = $diseno['por']; ?><div class="suite-panel"><div class="suite-panel-cab"><div><h3><i class="fa-solid fa-list"></i> Pendientes <span class="suite-chip"><?php echo count($lista); ?></span></h3><p class="text-muted text-sm">Ordenados por severidad y fecha límite.</p></div></div><div class="suite-panel-cuerpo"><ul class="inc-lista" <?php echo $cp['agrupar'] ? '' : pag_attr($proyecto); ?>><?php foreach ($lista as $x): ?>
    <?php if ($cp['agrupar'] && $grupoActual !== $cp['grupo'][(int)$x['id']]): $grupoActual = $cp['grupo'][(int)$x['id']]; ?><li class="cp-grupo-li"><strong><?php echo s($grupoActual); ?></strong></li><?php endif; ?>
    <li class="card inc-item sev-<?php echo $sevCls[$x['severidad']]; ?><?php echo in_array($x['estado'], ['cerrado', 'rechazado'], true) ? ' est-aceptada' : ''; ?>">
        <div class="inc-cab">
            <?php foreach ($diseno['cols'] as $c): switch ($c['k']): case 'severidad': ?><span class="prg-sev" title="<?php echo s($c['n']); ?>"><?php echo s(Punch::SEVERIDADES[$x['severidad']]); ?></span>
            <?php break; case 'titulo': ?><a href="/punch/ver?proyecto=<?php echo $pid; ?>&id=<?php echo (int)$x['id']; ?>"><strong><?php echo s($x['titulo']); ?></strong></a>
            <?php endswitch; endforeach; ?>
            <small class="text-muted"><?php
                $partes = [];
                $etq = fn($c, $v) => $c['propio'] ? s($c['n']) . ': ' . $v : $v;
                foreach ($diseno['cols'] as $c) {
                    switch ($c['k']) {
                        case 'estado': $partes[] = $etq($c, s(Punch::ESTADOS[$x['estado']])); break;
                        case 'categoria': if ($x['categoria']) $partes[] = $etq($c, s($x['categoria'])); break;
                        case 'ubicacion': if ($x['ubicacion']) $partes[] = $etq($c, s($x['ubicacion'])); break;
                        case 'responsable': if ($x['responsable'] || $x['contratista']) $partes[] = $etq($c, s($x['responsable'] ?: $x['contratista'])); break;
                        case 'emision': $partes[] = ($c['propio'] ? s($c['n']) : 'emitido') . ' ' . s($fmt($x['fecha_emision'])); break;
                        case 'limite': $partes[] = ($c['propio'] ? s($c['n']) : 'límite') . ' ' . s($fmt($x['fecha_limite'])) . ($x['vencido'] ? ' <b class="prg-peor">VENCIDO</b>' : ''); break;
                    }
                }
                echo implode(' · ', $partes);
            ?></small>
            <?php foreach ($diseno['cols'] as $c): if (!$c['campo']) continue; $estCp = \Classes\CamposPersonalizados::estiloTitulo($c['campo']); ?>
                <label class="cp-chip text-sm"><span class="text-muted<?php echo $estCp !== '' ? ' cp-titulo-color' : ''; ?>"<?php echo $estCp; ?>><?php echo s($c['n']); ?></span> <?php echo \Classes\CamposPersonalizados::control($c['campo'], (int)$x['id'], $cp['valores'][(int)$x['id']][$c['campo']['id']] ?? '', $puede); ?></label>
            <?php endforeach; ?>
        </div>
        <?php if ($puede && in_array($x['estado'], ['abierto', 'en_proceso', 'corregido'], true)): ?><div class="inc-botones">
            <?php foreach (['abierto' => [['en_proceso', 'Empezar']], 'en_proceso' => [['corregido', 'Marcar corregido']], 'corregido' => [['cerrado', 'Verificado: cerrar'], ['abierto', 'Reabrir']]][$x['estado']] as [$e, $n]): ?>
                <form class="inline" method="post" action="/punch/estado"><input type="hidden" name="proyecto" value="<?php echo $pid; ?>"><input type="hidden" name="id" value="<?php echo (int)$x['id']; ?>"><input type="hidden" name="estado" value="<?php echo $e; ?>"><button class="btn btn-sm <?php echo $e === 'cerrado' ? 'btn-primary' : 'btn-ghost'; ?>" type="submit"><?php echo $n; ?></button></form>
            <?php endforeach; ?></div><?php endif; ?>
    </li><?php endforeach; ?></ul></div></div><?php endif; ?>

<?php if ($puede): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var b = document.querySelector('.suite-panel .estado-vacio .btn-primary');
    var d = document.getElementById('registrar-punch');
    if (b && d) b.addEventListener('click', function (e) { e.preventDefault(); d.open = true; d.scrollIntoView({ behavior: 'smooth', block: 'center' }); });
});
</script>
<?php endif; ?>
