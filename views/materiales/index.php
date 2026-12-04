<?php
$nMateriales = count($materiales);
$nEntregados = count(array_filter($materiales, fn($m) => $m->entregado()));
$nComprados = count(array_filter($materiales, fn($m) => $m->compra === 'comprado'));
$nSinEsp = count(array_filter($materiales, fn($m) => trim((string)$m->especialidad) === ''));
$qExp = http_build_query(array_filter([
    'proyecto' => (int)$proyecto->id, 'q' => $q, 'especialidad' => $fEsp, 'entrega' => $fEntrega, 'compra' => $fCompra,
], fn($v) => $v !== '' && $v !== null));
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-cubes"></i> Catálogo de materiales</h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · la base de los submittals, el MSR y el almacén.</p>
        <div class="herr-meta">
            <span class="herr-chip"><i class="fa-solid fa-cubes"></i><b><?php echo $nMateriales; ?></b> materiales</span>
            <span class="herr-chip herr-chip-suave"><i class="fa-solid fa-truck-ramp-box"></i><b><?php echo $nEntregados; ?></b> entregados</span>
            <span class="herr-chip herr-chip-suave"><i class="fa-solid fa-tags"></i><b><?php echo count($especialidades); ?></b> especialidades</span>
        </div>
    </div>
    <div class="la-controles">
        <a href="/materiales/dependencias?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-ghost"><i class="fa-solid fa-link"></i> Dependencias</a>
        <a href="/especialidades?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-ghost"><i class="fa-solid fa-tags"></i> Especialidades</a>
        <?php if (puede_descargar() || is_admin()): ?>
        <details class="gr-descargar" data-ayuda="Descarga el catálogo con los filtros actuales, agrupado por especialidad, con imagen, referencia, material, status de compra y fechas. PDF para imprimir o .ods para editarlo en LibreOffice." data-manual="/manual#materiales">
            <summary class="btn btn-ghost"><i class="fa-solid fa-file-export"></i> Exportar</summary>
            <div class="gr-descargar-menu">
                <a href="/materiales/exportar?<?php echo s($qExp); ?>&formato=pdf"><i class="fa-regular fa-file-pdf"></i> PDF (A4 horizontal)</a>
                <a href="/materiales/exportar?<?php echo s($qExp); ?>&formato=ods"><i class="fa-solid fa-table"></i> LibreOffice Calc (.ods)</a>
            </div>
        </details>
        <?php endif; ?>
        <a href="/materiales/crear?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-primary" data-material-modal-url="/materiales/crear?proyecto=<?php echo s($proyecto->id); ?>&amp;modal=1" data-material-modal-titulo="Nuevo material"><i class="fa-solid fa-plus"></i> Nuevo material</a>
    </div>
</div>

<div class="suite-kpis">
    <div class="suite-kpi">
        <span class="suite-kpi-icono"><i class="fa-solid fa-cubes" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Materiales</small><strong><?php echo $nMateriales; ?></strong><span>en el catálogo del proyecto</span></span>
    </div>
    <div class="suite-kpi is-info">
        <span class="suite-kpi-icono"><i class="fa-solid fa-cart-shopping" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Comprados</small><strong><?php echo $nComprados; ?></strong><span>de <?php echo $nMateriales; ?> con compra registrada</span></span>
    </div>
    <div class="suite-kpi is-success">
        <span class="suite-kpi-icono"><i class="fa-solid fa-truck-ramp-box" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Entregados</small><strong><?php echo $nEntregados; ?></strong><span>con fecha de entrega real</span></span>
    </div>
    <div class="suite-kpi <?php echo $nSinEsp ? 'is-warning' : ''; ?>">
        <span class="suite-kpi-icono"><i class="fa-solid fa-tags" aria-hidden="true"></i></span>
        <span class="suite-kpi-txt"><small>Sin especialidad</small><strong><?php echo $nSinEsp; ?></strong><span>por clasificar en el catálogo</span></span>
    </div>
</div>

<?php if (!empty($_GET['error'])): ?><div class="alerta alerta-error" role="alert"><?php echo s((string)$_GET['error']); ?></div><?php endif; ?>


<?php require_once __DIR__ . '/../templates/herramientas-proyecto.php'; pestanas_herramienta('materiales', '/materiales', $proyecto); ?>
<form method="GET" class="suite-toolbar">
    <input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>">
    <label class="suite-busca"><i class="fa-solid fa-magnifying-glass"></i>
        <input type="search" name="q" value="<?php echo s($q); ?>" placeholder="Buscar material, referencia…" data-filtra=".main-content table.tabla" autocomplete="off">
    </label>
    <label><i class="fa-solid fa-tags"></i>
        <select name="especialidad" aria-label="Filtrar por especialidad" onchange="this.form.submit()">
            <option value="">Todas las especialidades</option>
            <option value="__sin"<?php echo $fEsp === '__sin' ? ' selected' : ''; ?>>Sin especialidad</option>
            <?php foreach ($especialidades as $e): ?><option value="<?php echo s($e); ?>"<?php echo $fEsp === $e ? ' selected' : ''; ?>><?php echo s($e); ?></option><?php endforeach; ?>
        </select>
    </label>
    <label><i class="fa-solid fa-truck-ramp-box"></i>
        <select name="entrega" aria-label="Filtrar por estatus de entrega" onchange="this.form.submit()">
            <option value="">Toda entrega</option>
            <option value="pendiente"<?php echo $fEntrega === 'pendiente' ? ' selected' : ''; ?>>Entrega pendiente</option>
            <option value="entregado"<?php echo $fEntrega === 'entregado' ? ' selected' : ''; ?>>Entregado</option>
        </select>
    </label>
    <label><i class="fa-solid fa-cart-shopping"></i>
        <select name="compra" aria-label="Filtrar por compra" onchange="this.form.submit()">
            <option value="">Toda compra</option>
            <?php foreach (\Model\Material::COMPRA as $k => $etq): ?><option value="<?php echo $k; ?>"<?php echo $fCompra === $k ? ' selected' : ''; ?>><?php echo $etq; ?></option><?php endforeach; ?>
        </select>
    </label>
    <?php if ($q !== '' || $fEsp !== '' || $fEntrega !== '' || $fCompra !== ''): ?><a href="/materiales?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-sm btn-ghost">Limpiar</a><?php endif; ?>
</form>
<?php
$verif = is_admin() ? ($verificaciones ?? []) : [];   // Materiales inteligentes: solo el administrador ve el resultado de la IA
$inteligentes = is_admin() && ($inteligentes ?? false);
$malos = array_filter($materiales, fn($m) => ($v = $verif[(int)$m->id] ?? null) && $v['estado'] === 'no_aprobado' && \Classes\MaterialesInteligentes::vigente($v, $m));
?>
<?php if ($malos): ?>
    <div class="norma-aviso" role="alert">
        <strong><i class="fa-solid fa-triangle-exclamation"></i> <?php echo count($malos); ?> material(es) no cumplen las normativas y especificaciones del proyecto</strong>
        <ul><?php foreach ($malos as $m): ?><li><?php echo s($m->nombre); ?> — <?php echo s($verif[(int)$m->id]['resumen']); ?></li><?php endforeach; ?></ul>
        <small class="text-muted">No los incluyas en un submittal hasta corregirlos o confirmar con quien lleva la normativa.</small>
    </div>
<?php endif; ?>
<?php if ($inteligentes ?? false): ?><p class="text-muted text-sm"><i class="fa-solid fa-wand-magic-sparkles"></i> Materiales inteligentes activo: cada material nuevo o modificado se verifica contra las normativas y especificaciones del proyecto desde la app de escritorio.</p><?php endif; ?>
<div class="suite-panel">
    <div class="suite-panel-cab"><div><h3><i class="fa-solid fa-list"></i> Materiales <span class="suite-chip"><?php echo $nMateriales; ?></span></h3><p class="text-muted text-sm">Compra y entrega se cambian desde la misma tabla.</p></div></div>
    <div class="suite-panel-cuerpo">
    <?php if (empty($materiales)): ?>
        <?php $__filtra = $q !== '' || $fEsp !== '' || $fEntrega !== '' || $fCompra !== '';
        echo estado_vacio('fa-boxes-stacked', $__filtra ? 'Ningún material coincide con los filtros' : 'Aún no hay materiales',
            $__filtra ? 'Prueba con otra especialidad, entrega o compra.' : 'Agrega uno a mano o impórtalos desde el MSR.',
            null, null, '', 'estado-vacio-sm'); ?>
    <?php else: ?>
        <div class="tabla-wrapper"><table class="tabla tabla-materiales" <?php echo pag_attr($proyecto); ?> data-proyecto="<?php echo s($proyecto->id); ?>">
            <thead>
                <tr><?php if (is_admin()): ?><th class="hide-m">Revisión</th><?php endif; ?><th class="hide-m">Imagen</th><th class="hide-m">Referencia</th><th class="col-mat">Material</th><th class="hide-m">Especialidad</th><?php if ($inteligentes || $verif): ?><th class="hide-m">Normativa</th><?php endif; ?><th>Compra</th><th class="hide-m">Entrega</th><th class="hide-m">Web</th><th class="hide-m">Ficha</th><th class="hide-m">Certificado calidad</th><th class="hide-m">Acciones</th></tr>
            </thead>
            <tbody>
            <?php $revs = $revisiones ?? []; $puedeRev = puede_revisar($proyecto); foreach ($materiales as $m): ?>
                <tr>
                    <?php if (is_admin()): ?><td class="hide-m"><?php echo \Classes\Revisiones::chip('material', (string)$m->id, \Classes\Revisiones::estado($revs[(string)$m->id] ?? null, \Classes\Revisiones::huellaMaterial((array)$m)), $puedeRev, $m->nombre); ?></td><?php endif; ?>
                    <td class="hide-m"><?php if ($m->imagen): ?><img class="mat-thumb" src="/uploads/materiales/<?php echo s($m->imagen); ?>" alt="" loading="lazy" decoding="async"><?php else: ?><span class="mat-thumb mat-thumb-vacio"><i class="fa-regular fa-image"></i></span><?php endif; ?></td>
                    <td class="mono hide-m"><?php echo s($m->referencia); ?></td>
                    <td class="col-mat"><?php echo s($m->nombre); ?></td>
                    <td class="hide-m"><?php echo s($m->especialidad); ?></td>
                    <?php if ($inteligentes || $verif): ?><td class="hide-m"><?php $v = $verif[(int)$m->id] ?? null; echo \Classes\MaterialesInteligentes::badge($v, \Classes\MaterialesInteligentes::vigente($v, $m), $inteligentes); ?></td><?php endif; ?>
                    <td>
                        <div class="toggle-estatus" role="group" aria-label="Compra" data-id="<?php echo s($m->id); ?>">
                            <?php foreach (\Model\Material::COMPRA as $k => $etq): ?>
                                <button type="button" class="te-op te-<?php echo $k; ?><?php echo $m->compra === $k ? ' activo' : ''; ?>" data-campo="compra" data-valor="<?php echo $k; ?>"><?php echo $etq; ?></button>
                            <?php endforeach; ?>
                        </div>
                    </td>
                    <td class="hide-m">
                        <button type="button" class="btn btn-sm btn-ghost btn-entregado<?php echo $m->entregado() ? ' activo' : ''; ?>" data-id="<?php echo s($m->id); ?>" title="<?php echo $m->entregado() ? 'Entregado el ' . s(formatear_fecha($m->fecha_entrega_real)) . ' · clic para desmarcar' : 'Clic para marcar como entregado (hoy)'; ?>">
                            <i class="fa-solid fa-truck-ramp-box"></i> Entregado<?php echo $m->entregado() ? ' · ' . s(formatear_fecha($m->fecha_entrega_real)) : ''; ?>
                        </button>
                    </td>
                    <td class="hide-m"><?php if ($m->link_web): ?><a href="<?php echo s($m->link_web); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo s($m->link_web); ?>"><i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endif; ?></td>
                    <td class="hide-m"><?php if ($m->ficha_tecnica): ?><a href="/materiales/ficha?id=<?php echo s($m->id); ?>" target="_blank" title="<?php echo s($m->ficha_tecnica); ?>"><i class="fa-solid fa-file-pdf"></i></a><?php endif; ?></td>
                    <td class="hide-m"><?php echo s($m->certificado_calidad); ?></td>
                    <td class="acciones hide-m">
                        <a href="/materiales/editar?proyecto=<?php echo s($proyecto->id); ?>&id=<?php echo s($m->id); ?>" class="btn btn-sm btn-ghost">Editar</a>
                        <form class="inline" method="POST" action="/materiales/eliminar" data-confirm="¿Eliminar material?|Se quitará también de los submittals y del MSR.">
                            <input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>">
                            <input type="hidden" name="id" value="<?php echo s($m->id); ?>">
                            <button type="submit" class="btn btn-sm btn-danger" title="Quitar" aria-label="Quitar"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
    </div>
</div>
<script>
(() => {
    const proyecto = new URLSearchParams(location.search).get('proyecto') || '';
    const post = datos => fetch('/api/materiales/estado', { method: 'POST', body: new URLSearchParams({ proyecto, ...datos }) }).then(r => r.json());
    document.addEventListener('click', async e => {
        const op = e.target.closest('.toggle-estatus .te-op');
        if (op && !op.classList.contains('activo')) {
            const g = op.closest('.toggle-estatus');
            try {
                const d = await post({ id: g.dataset.id, campo: 'compra', valor: op.dataset.valor });
                if (d.success) g.querySelectorAll('.te-op').forEach(x => x.classList.toggle('activo', x === op));
            } catch (_) {}
            return;
        }
        const b = e.target.closest('.btn-entregado');
        if (!b) return;
        try {
            const d = await post({ id: b.dataset.id, campo: 'entregado', valor: b.classList.contains('activo') ? '0' : '1' });
            if (!d.success) return;
            b.classList.toggle('activo', d.entregado);
            const f = d.fecha_entrega_real ? d.fecha_entrega_real.split('-').reverse().join('/') : '';
            b.innerHTML = '<i class="fa-solid fa-truck-ramp-box"></i> Entregado' + (d.entregado ? ' · ' + f : '');
        } catch (_) {}
    });
})();
</script>

<div class="modal-overlay mat-modal-overlay" id="mat-modal-crear" aria-hidden="true">
    <div class="modal-card ventana-modal mat-modal-card" role="dialog" aria-modal="true" aria-labelledby="mat-modal-titulo">
        <div class="ventana-cab">
            <span class="ventana-icono" aria-hidden="true"><i class="fa-solid fa-cubes"></i></span>
            <div class="ventana-cab-txt">
                <span class="ventana-eyebrow">Catálogo de materiales</span>
                <h3 id="mat-modal-titulo">Nuevo material</h3>
                <p><?php echo s($proyecto->nombre); ?> · captura rápida; después puedes completar documentos y normativa.</p>
            </div>
            <a href="/materiales/crear?proyecto=<?php echo s($proyecto->id); ?>" target="_blank" rel="noopener" class="btn btn-ghost btn-sm mat-modal-completo">
                <i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i> <span class="hide-m">Abrir ficha completa</span>
            </a>
            <button type="button" class="ventana-x" id="mat-modal-cerrar" aria-label="Cerrar" title="Cerrar"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="mat-modal-cargando" id="mat-modal-cargando"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Cargando…</div>
        <iframe id="mat-modal-frame" title="Formulario de material"></iframe>
    </div>
</div>
<script src="/vendor/materiales.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/materiales.js'); ?>"></script>
