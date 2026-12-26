<?php
// Variables: $proyecto, $paquete, $laminas, $grupos, $puedeEditar
$tab = 'laminas';
$q = 'proyecto=' . (int)$proyecto->id;
// Láminas agrupadas por su grupo (disciplina, nivel…), conservando el orden; las sin grupo van primero
$porGrupo = [];
$ordenGlobal = [];
foreach ($laminas as $i => $l) {
    $porGrupo[trim((string)$l->grupo)][] = $l;
    $ordenGlobal[(int)$l->id] = $i + 1;   // orden real de la Galería y del PDF
}
uksort($porGrupo, fn($a, $b) => ($a === '' ? -1 : ($b === '' ? 1 : 0)));
$nOcultas = count(array_filter($laminas, fn($l) => !(int)$l->visible));
?>
<div class="vplan-paquete-page">
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-sheet-plastic"></i> <?php echo s($paquete->nombre); ?></h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · <?php echo count($laminas); ?> lámina(s)</p>
        <div class="herr-meta">
            <span class="herr-chip"><i class="fa-solid fa-layer-group"></i> <b><?php echo count($laminas); ?></b> láminas</span>
            <span class="herr-chip"><i class="fa-solid fa-folder-tree"></i> <b><?php echo count($porGrupo); ?></b> grupos</span>
            <?php if ($nOcultas): ?><span class="herr-chip" style="border-color:var(--warning);color:var(--warning-ink)"><i class="fa-solid fa-eye-slash"></i> <b><?php echo $nOcultas; ?></b> ocultas</span><?php endif; ?>
        </div>
    </div>
    <div class="la-controles">
        <a href="/vplan?<?php echo $q; ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> Vplans</a>
        <?php if ($laminas): ?><a href="/vplan/materiales?<?php echo $q; ?>&id=<?php echo s($paquete->id); ?>" class="btn btn-ghost"><i class="fa-solid fa-ruler-combined"></i> <?php echo s(t('Materiales')); ?></a><?php endif; ?>
        <?php if (puede_descargar()): ?><a href="/exportar?<?php echo $q; ?>&vplan=<?php echo s($paquete->id); ?>" class="btn btn-ghost"><i class="fa-solid fa-file-pdf"></i> Exportar PDF</a><?php endif; ?>
        <?php if (array_filter($laminas, fn($l) => (int)$l->visible)): ?><span id="vp-local" data-proyecto="<?php echo (int)$proyecto->id; ?>" data-id="<?php echo (int)$paquete->id; ?>" data-textos="<?php echo s(json_encode([
            'guardar' => t('Guardar para usar sin conexión'), 'actualizar' => t('Actualizar la copia sin conexión'), 'guardado' => t('Guardado en este equipo el'), 'ver' => t('Ver guardadas'), 'quitar' => t('Quitar'), 'bajando' => t('Guardando…'),
            'faltan' => t('{n} imágenes no se pudieron guardar'), 'espacio' => t('No hay espacio suficiente en este equipo.'), 'error' => t('No se pudo guardar. Revisa la conexión y vuelve a intentarlo.')], JSON_UNESCAPED_UNICODE)); ?>"><button type="button" class="btn btn-ghost" title="<?php echo s(t('Guarda las láminas visibles en este equipo, solo para consulta')); ?>"><i class="fa-solid fa-cloud-arrow-down"></i> <span><?php echo s(t('Guardar para usar sin conexión')); ?></span></button></span><?php endif; ?>
        <span class="vp-seg" role="group" aria-label="Vista de la lista">
            <button type="button" class="btn btn-sm btn-ghost" id="vp-vista-galeria" title="Tarjetas con miniatura"><i class="fa-solid fa-table-cells-large"></i> <span class="hide-m">Galería</span></button>
            <button type="button" class="btn btn-sm btn-ghost" id="vp-vista-tabla" title="Lista detallada con orden y grupos"><i class="fa-solid fa-table-list"></i> <span class="hide-m">Lista</span></button>
        </span>
        <?php if ($puedeEditar): ?>
        <a href="/vplan/crear?<?php echo $q; ?>&paquete=<?php echo s($paquete->id); ?>" class="btn btn-primary"<?php echo glosario('lamina'); ?>>+ Nueva lámina</a><?php endif; ?>
    </div>
</div>
<p class="vp-local" id="vp-local-estado" role="status" hidden></p>
<?php include __DIR__ . '/_tabs.php'; ?>
<?php if ($puedeEditar) include __DIR__ . '/_lote.php'; ?>

<?php if (!$laminas): ?>
    <div class="card"><?php echo estado_vacio('fa-layer-group', 'Este Vplan aún no tiene láminas', 'Cada lámina lleva su plano, sus tablas, su título y su simbología: una por área es lo normal.', $puedeEditar ? ['texto' => '+ Nueva lámina', 'url' => '/vplan/crear?' . $q . '&paquete=' . s($paquete->id), 'icono' => 'fa-plus'] : null, $puedeEditar ? ['texto' => 'Guía de 1 minuto', 'url' => '/manual?proyecto=' . (int)$proyecto->id . '#vplan', 'icono' => 'fa-circle-play'] : null); ?></div>
<?php else: ?>
<?php if ($puedeEditar): ?><p class="text-sm text-muted vp-ayuda vp-ayuda-lista">Usa el ojo para mostrar u ocultar una lámina (lo oculto no se ve ni se exporta, pero se conserva). «Grupo» las reúne por disciplina, nivel o lo que prefieras. El <strong>#</strong> es el orden por grupos: primero el grupo y luego la posición dentro de él; también lo sigue el PDF. Mover o arrastrar una lámina la mantiene dentro de su grupo, y al cambiar de grupo pasa al final del grupo nuevo.</p><?php endif; ?>
<datalist id="vp-grupos"><?php foreach ($grupos as $g): ?><option value="<?php echo s($g); ?>"><?php endforeach; ?></datalist>
<div id="vp-lista">
<?php foreach ($porGrupo as $g => $lista): ?>
<div class="card vp-grupo">
    <?php if ($g !== '' || count($porGrupo) > 1): ?>
    <div class="vp-grupo-cab">
        <h3><?php echo $g === '' ? 'Sin grupo' : s($g); ?> <small class="text-muted">(<?php echo count($lista); ?>)</small></h3>
        <?php if ($puedeEditar && $g !== ''): ?>
        <form method="POST" action="/vplan/paquete/grupo-visible" style="display:inline-flex;gap:.4rem">
            <input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>"><input type="hidden" name="id" value="<?php echo s($paquete->id); ?>"><input type="hidden" name="grupo" value="<?php echo s($g); ?>">
            <button type="submit" name="visible" value="1" class="btn btn-sm btn-ghost" title="Mostrar todas las del grupo"><i class="fa-solid fa-eye"></i> Mostrar grupo</button>
            <button type="submit" name="visible" value="0" class="btn btn-sm btn-ghost" title="Ocultar todas las del grupo"><i class="fa-solid fa-eye-slash"></i> Ocultar grupo</button>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <table class="tabla vp-paginas">
        <tbody>
        <?php foreach ($lista as $l): $img = $l->marcas_png ?: $l->plano; $oculta = !(int)$l->visible; ?>
            <tr class="<?php echo $oculta ? 'vp-oculta' : ''; ?>" data-lamina="<?php echo s($l->id); ?>">
                <?php if ($puedeEditar): ?>
                <td class="vp-ojo-celda"><button type="button" class="vp-ojo btn btn-sm btn-ghost" data-lamina="<?php echo s($l->id); ?>" aria-pressed="<?php echo $oculta ? 'false' : 'true'; ?>" title="<?php echo $oculta ? 'Oculta: pulsa para mostrar' : 'Visible: pulsa para ocultar'; ?>"><i class="fa-solid <?php echo $oculta ? 'fa-eye-slash' : 'fa-eye'; ?>"></i></button></td>
                <?php endif; ?>
                <td class="vp-mini-celda"><?php if ($img): ?><img class="vp-mini" src="/uploads/vplan/<?php echo s($img); ?>" alt=""><?php endif; ?></td>
                <td>
                    <a class="nombre-archivo" href="/vplan/ver?<?php echo $q; ?>&id=<?php echo s($l->id); ?>"><span class="mono text-muted" title="Orden de la Galería y de la exportación">#<?php echo (int)$ordenGlobal[(int)$l->id]; ?></span> <?php echo archivo_icono_html('png', 'Lámina del Vplan'); ?> <?php echo s($l->titulo); ?></a>
                    <div class="text-sm text-muted"><?php echo (int)$l->ancho_mm; ?> × <?php echo (int)$l->alto_mm; ?> mm<?php echo $l->supervisor ? ' · ' . s($l->supervisor) : ''; ?><?php echo $oculta ? ' · <strong>oculta</strong>' : ''; ?></div>
                </td>
                <?php if ($puedeEditar): ?>
                <td class="hide-m vp-grupo-celda"><input type="text" class="vp-grupo-in" list="vp-grupos" value="<?php echo s($l->grupo); ?>" placeholder="Grupo" maxlength="100" aria-label="Grupo de <?php echo s($l->titulo); ?>" data-lamina="<?php echo s($l->id); ?>"></td>
                <?php endif; ?>
                <td class="acciones">
                    <div class="vp-acc">
                        <a href="/vplan/ver?<?php echo $q; ?>&id=<?php echo s($l->id); ?>" class="btn btn-sm btn-primary"><i class="fa-regular fa-eye"></i> Abrir</a>
                    <?php if ($puedeEditar): ?>
                        <span class="vp-seg" role="group" aria-label="Orden">
                        <?php foreach ([['subir', 'fa-arrow-up', 'Subir'], ['bajar', 'fa-arrow-down', 'Bajar']] as [$dir, $ico, $tt]): ?>
                            <form method="POST" action="/vplan/lamina/mover"><input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>"><input type="hidden" name="id" value="<?php echo s($l->id); ?>"><input type="hidden" name="dir" value="<?php echo $dir; ?>"><button type="submit" class="vp-ib" title="<?php echo $tt; ?>" aria-label="<?php echo $tt; ?>"><i class="fa-solid <?php echo $ico; ?>"></i></button></form>
                        <?php endforeach; ?>
                        </span>
                        <details class="gr-gal-menu">
                            <summary class="vp-ib" title="Más acciones (editar datos, duplicar, eliminar)" aria-label="Más acciones"><i class="fa-solid fa-ellipsis-vertical"></i></summary>
                            <div class="gr-gal-menu-in">
                                <a href="/vplan/editar?<?php echo $q; ?>&id=<?php echo s($l->id); ?>"><i class="fa-solid fa-pen"></i> Editar datos de la lámina</a>
                                <form method="POST" action="/vplan/lamina/duplicar" title="Copia el diseño, las tablas y la simbología; el plano se sube aparte"><input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>"><input type="hidden" name="id" value="<?php echo s($l->id); ?>"><button type="submit"><i class="fa-regular fa-copy"></i> Duplicar</button></form>
                                <form method="POST" action="/vplan/eliminar" data-confirm="¿Eliminar lámina?|Pasa a la papelera del Vplan con su plano y sus marcas. Puedes restaurarla durante 30 días.|Sí, eliminar">
                                    <input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>"><input type="hidden" name="id" value="<?php echo s($l->id); ?>">
                                    <button type="submit" class="peligro"><i class="fa-solid fa-trash-can"></i> Eliminar</button>
                                </form>
                            </div>
                        </details>
                    <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endforeach; ?>
</div><!-- /vp-grupos-contenedor -->
<?php endif; ?>

<?php // ---- Galería: tarjetas con miniatura; las láminas se reordenan arrastrando (API /api/vplan/lamina/ajustar) ---- ?>
<div class="vp-galeria<?php echo $puedeEditar ? '' : ' vp-galeria-lectura'; ?>" id="vp-galeria"<?php echo $laminas ? ' hidden' : ''; ?>>
    <?php foreach ($laminas as $l): $img = $l->marcas_png ?: $l->plano; $oculta = !(int)$l->visible; $g = trim((string)$l->grupo); ?>
    <article class="vp-gal-card<?php echo $oculta ? ' vp-oculta' : ''; ?>" data-lamina="<?php echo s($l->id); ?>"<?php echo $puedeEditar ? ' draggable="true"' : ''; ?>>
        <a class="vp-gal-img" href="/vplan/ver?<?php echo $q; ?>&id=<?php echo s($l->id); ?>" aria-label="Abrir <?php echo s($l->titulo); ?>">
            <?php if ($img): ?><img src="/uploads/vplan/<?php echo s($img); ?>" alt="" loading="lazy"><?php else: ?><i class="fa-regular fa-image"></i><?php endif; ?>
            <?php if ($oculta): ?><span class="vp-gal-oculta"><i class="fa-solid fa-eye-slash"></i> <?php echo s(t('Oculta')); ?></span><?php endif; ?>
        </a>
        <div class="vp-gal-cuerpo">
            <a class="vp-gal-titulo" href="/vplan/ver?<?php echo $q; ?>&id=<?php echo s($l->id); ?>"><?php echo s($l->titulo); ?></a>
            <div class="text-sm text-muted"><?php echo (int)$l->ancho_mm; ?> × <?php echo (int)$l->alto_mm; ?> mm<?php echo $g !== '' ? ' · ' . s($g) : ''; ?></div>
            <?php if ($puedeEditar): ?>
            <div class="vp-gal-acc">
                <i class="fa-solid fa-grip-vertical vp-gal-asa" title="Arrastra para reordenar" aria-hidden="true"></i>
                <a href="/vplan/ver?<?php echo $q; ?>&id=<?php echo s($l->id); ?>" class="btn btn-sm btn-primary"><i class="fa-regular fa-eye"></i> <?php echo s(t('Abrir')); ?></a>
                <a href="/vplan/editar?<?php echo $q; ?>&id=<?php echo s($l->id); ?>" class="vp-ib" title="Editar lámina (título, imágenes, supervisor)"><i class="fa-solid fa-pen"></i></a>
                <form class="inline" method="POST" action="/vplan/lamina/duplicar" title="Copia el diseño, las tablas y la simbología"><input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>"><input type="hidden" name="id" value="<?php echo s($l->id); ?>"><button type="submit" class="vp-ib" aria-label="Duplicar"><i class="fa-regular fa-copy"></i></button></form>
                <form method="POST" action="/vplan/eliminar" data-confirm="¿Eliminar lámina?|Pasa a la papelera del Vplan con su plano y sus marcas. Puedes restaurarla durante 30 días.|Sí, eliminar"><input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>"><input type="hidden" name="id" value="<?php echo s($l->id); ?>"><button type="submit" class="vp-ib vp-ib-peligro" aria-label="Eliminar"><i class="fa-solid fa-trash-can"></i></button></form>
            </div>
            <?php endif; ?>
        </div>
    </article>
    <?php endforeach; ?>
    <p class="text-muted text-sm" id="vp-gal-estado" aria-live="polite"></p>
</div>
<script>
(function () {
    // ---- Vista Galería / Lista (se recuerda) ----
    const lista = document.getElementById('vp-lista'), galeria = document.getElementById('vp-galeria'),
        bG = document.getElementById('vp-vista-galeria'), bT = document.getElementById('vp-vista-tabla');
    if (!galeria || !bG || !bT) return;
    const ver = k => {
        galeria.hidden = k !== 'galeria';
        if (lista) lista.hidden = k === 'galeria';
        bG.classList.toggle('btn-primary', k === 'galeria'); bG.classList.toggle('activo', k === 'galeria');
        bT.classList.toggle('btn-primary', k !== 'galeria'); bT.classList.toggle('activo', k !== 'galeria');
        try { localStorage.setItem('vp-paq-vista', k); } catch (e) { /* sin almacenamiento */ }
    };
    bG.addEventListener('click', () => ver('galeria'));
    bT.addEventListener('click', () => ver('lista'));
    let inicial = 'galeria'; try { inicial = localStorage.getItem('vp-paq-vista') || 'galeria'; } catch (e) { /* idem */ }
    ver(inicial);

    // ---- Reordenar arrastrando: se guarda al soltar (API /api/vplan/lamina/ajustar con «orden») ----
    let arrastrada = null;
    galeria.addEventListener('dragstart', e => {
        const c = e.target.closest('.vp-gal-card'); if (!c) return;
        arrastrada = c; c.classList.add('vp-gal-arrastrando');
        try { e.dataTransfer.setData('text/plain', c.dataset.lamina); } catch (_) { /* viejos navegadores */ }
    });
    galeria.addEventListener('dragend', () => {
        galeria.querySelectorAll('.vp-gal-card').forEach(c => c.classList.remove('vp-gal-arrastrando', 'vp-gal-encima'));
        arrastrada = null;
    });
    galeria.addEventListener('dragover', e => {
        const sobre = e.target.closest('.vp-gal-card');
        if (!arrastrada || !sobre || sobre === arrastrada) return;
        e.preventDefault();
        galeria.querySelectorAll('.vp-gal-card').forEach(c => c.classList.remove('vp-gal-encima'));
        const r = sobre.getBoundingClientRect();
        const antes = e.clientY < r.top + r.height / 2;
        sobre.parentNode.insertBefore(arrastrada, antes ? sobre : sobre.nextSibling);
        sobre.classList.add('vp-gal-encima');
    });
    galeria.addEventListener('drop', async e => {
        e.preventDefault();
        if (!arrastrada) return;
        const orden = [...galeria.querySelectorAll('.vp-gal-card')].findIndex(c => c === arrastrada);
        const estado = document.getElementById('vp-gal-estado');
        if (estado) estado.textContent = 'Guardando el orden…';
        try {
            const d = await fetch('/api/vplan/lamina/ajustar', { method: 'POST', body: new URLSearchParams({ lamina: arrastrada.dataset.lamina, orden }) }).then(r => r.json());
            if (estado) estado.textContent = d.success ? 'Orden guardado ✓' : 'No se pudo guardar el orden';
            if (!d.success) {
                location.reload();
            } else if (d.orden) {
                // El servidor limita el destino al grupo: si lo movimos fuera, devolvemos la tarjeta a su sitio.
                const actual = [...galeria.querySelectorAll('.vp-gal-card')].findIndex(c => c === arrastrada);
                const destino = Math.max(0, (parseInt(d.orden, 10) || 1) - 1);
                if (actual !== destino) {
                    const ref = galeria.querySelectorAll('.vp-gal-card')[destino] || null;
                    galeria.insertBefore(arrastrada, ref);
                }
            }
        } catch (_) { if (estado) estado.textContent = 'No se pudo guardar el orden'; }
        arrastrada = null;
    });
})();
</script>

<?php if ($puedeEditar): ?>
<form method="POST" action="/vplan/paquete/renombrar" class="card vp-nuevo-paquete">
    <input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>"><input type="hidden" name="id" value="<?php echo s($paquete->id); ?>">
    <label for="vp-pq-nombre" class="text-sm">Nombre de este Vplan:</label>
    <input type="text" id="vp-pq-nombre" name="nombre" value="<?php echo s($paquete->nombre); ?>" maxlength="200" required>
    <button type="submit" class="btn btn-ghost btn-sm">Renombrar</button>
</form>
<script>
(function () {
    const post = (datos) => fetch('/api/vplan/lamina/ajustar', { method: 'POST', body: new URLSearchParams(datos) }).then(r => r.json());
    document.addEventListener('click', async e => {
        const b = e.target.closest('.vp-ojo');
        if (!b) return;
        const fila = b.closest('tr'), oculta = !fila.classList.contains('vp-oculta');
        b.disabled = true;
        try {
            const d = await post({ lamina: b.dataset.lamina, visible: oculta ? 0 : 1 });
            if (d.success) {
                fila.classList.toggle('vp-oculta', !d.visible);
                b.setAttribute('aria-pressed', d.visible ? 'true' : 'false');
                b.title = d.visible ? 'Visible: pulsa para ocultar' : 'Oculta: pulsa para mostrar';
                b.querySelector('i').className = 'fa-solid ' + (d.visible ? 'fa-eye' : 'fa-eye-slash');
            }
        } finally { b.disabled = false; }
    });
    document.addEventListener('change', async e => {
        const i = e.target.closest('.vp-grupo-in');
        if (!i) return;
        i.classList.remove('msr-error');
        try {
            const d = await post({ lamina: i.dataset.lamina, grupo: i.value });
            if (!d.success) {
                i.classList.add('msr-error');
            } else if (i.defaultValue !== d.grupo) {
                location.reload();   // cambió de grupo: se muestra al final del grupo nuevo
            } else {
                i.value = d.grupo;
            }
        } catch (_) { i.classList.add('msr-error'); }
    });
})();
</script>
<?php endif; ?>
</div>
<script src="/vendor/vplan-offline.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/vplan-offline.js'); ?>"></script>
