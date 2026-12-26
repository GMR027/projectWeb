<?php // Ventana de revisiones de la lámina (Rev. A, B…). Variables: $proyecto, $lamina, $puedeEditar. Lógica: Classes\VplanRevisiones ?>
<dialog id="vp-rev" class="vp-elegir vp-rev" aria-labelledby="vp-rev-tit">
    <header><h3 id="vp-rev-tit"><?php echo s(t('Revisiones')); ?></h3><button type="button" class="vp-el-x" data-x aria-label="<?php echo s(t('Cerrar')); ?>"><i class="fa-solid fa-xmark"></i></button></header>
    <?php if ($puedeEditar): ?>
    <form id="vp-rev-form">
        <p class="text-sm text-muted"><?php echo s(t('Al emitir se guarda el diseño y el dibujo de hoy, y se conserva el PDF tal como se entrega.')); ?></p>
        <div class="vp-rev-campos">
            <label><?php echo s(t('Código')); ?> <input type="text" name="codigo" maxlength="20" required></label>
            <label><?php echo s(t('Motivo')); ?> <input type="text" name="motivo" maxlength="300" placeholder="<?php echo s(t('Ej.: Emitido para construcción')); ?>"></label>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-stamp"></i> <?php echo s(t('Emitir revisión')); ?></button>
        </div>
    </form>
    <?php endif; ?>
    <p class="vp-el-error" role="alert" hidden></p>
    <ul class="vp-rev-lista" aria-live="polite"></ul>
</dialog>
<script>
(function () {
    const d = document.getElementById('vp-rev'), btn = document.getElementById('vp-rev-btn');
    if (!d || !btn) return;
    const base = { proyecto: '<?php echo (int)$proyecto->id; ?>', id: '<?php echo (int)$lamina->id; ?>' };
    const edita = <?php echo $puedeEditar ? 'true' : 'false'; ?>, borra = <?php echo puede_borrar_contenido($proyecto) ? 'true' : 'false'; ?>, baja = <?php echo puede_descargar() ? 'true' : 'false'; ?>;
    const T = <?php echo json_encode(['vigente' => t('Vigente'), 'cambios' => t('Con cambios después de la revisión'), 'copia' => t('Copia automática'), 'restaurar' => t('Restaurar'), 'eliminar' => t('Eliminar'), 'vacio' => t('Aún no hay revisiones emitidas.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;
    const ul = d.querySelector('.vp-rev-lista'), err = d.querySelector('.vp-el-error'), form = document.getElementById('vp-rev-form');
    const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const error = m => { err.textContent = m || ''; err.hidden = !m; };
    const pedir = async (url, datos) => {
        try { return await (await fetch(url, datos ? { method: 'POST', body: new URLSearchParams({ ...base, ...datos }) } : undefined)).json(); }
        catch (_) { return { success: false, error: 'No hay conexión con el servidor' }; }
    };
    const pintar = lista => {
        ul.innerHTML = lista.map(r => '<li class="' + (r.tipo === 'respaldo' ? 'vp-rev-copia' : '') + '"><div class="vp-rev-txt"><b>' + (r.tipo === 'emitida' ? 'Rev. ' : '') + esc(r.codigo) + '</b>' +
            (r.vigente ? ' <span class="vp-rev-chip">' + esc(T.vigente) + '</span>' : '') + (r.cambios ? ' <span class="vp-rev-chip vp-rev-chip-av">' + esc(T.cambios) + '</span>' : '') + (r.tipo === 'respaldo' ? ' <span class="vp-rev-chip">' + esc(T.copia) + '</span>' : '') +
            '<small>' + esc([r.fecha, r.autor].filter(Boolean).join(' · ')) + '</small>' + (r.motivo && r.tipo === 'emitida' ? '<p>' + esc(r.motivo) + '</p>' : '') + '</div><div class="vp-rev-acc">' +
            (r.pdf && baja ? '<a class="btn btn-sm btn-ghost" target="_blank" rel="noopener" href="/vplan/revision/pdf?proyecto=' + base.proyecto + '&id=' + base.id + '&revision=' + r.id + '"><i class="fa-solid fa-file-pdf"></i> PDF</a>' : '') +
            (edita ? '<button type="button" class="btn btn-sm btn-ghost" data-restaurar="' + r.id + '" data-codigo="' + esc(r.codigo) + '"><i class="fa-solid fa-rotate-left"></i> ' + esc(T.restaurar) + '</button>' : '') +
            (borra ? '<button type="button" class="btn btn-sm btn-ghost" data-eliminar="' + r.id + '" data-codigo="' + esc(r.codigo) + '" title="' + esc(T.eliminar) + '" aria-label="' + esc(T.eliminar + ' ' + r.codigo) + '"><i class="fa-solid fa-trash-can"></i></button>' : '') +
            '</div></li>').join('') || '<li class="text-muted">' + esc(T.vacio) + '</li>';
    };
    const cargar = async () => {
        const r = await pedir('/api/vplan/revisiones?' + new URLSearchParams(base));
        if (!r.success) return error(r.error);
        pintar(r.revisiones);
        if (form && !form.codigo.value) form.codigo.value = r.siguiente;
    };
    // Lo pendiente de guardar entra en la revisión: se pasa a Ver, que guarda lo del modo abierto
    btn.addEventListener('click', async () => {
        if (edita && window.LienzoModos && window.LienzoModos.actual() !== 'ver' && !(await window.LienzoModos.ir('ver'))) return;
        error(''); d.showModal(); cargar();
    });
    d.addEventListener('click', e => { if (e.target === d || e.target.closest('[data-x]')) d.close(); });
    if (form) form.addEventListener('submit', async e => {
        e.preventDefault(); error('');
        const b = form.querySelector('[type=submit]'); b.disabled = true;
        const r = await pedir('/api/vplan/revision', { accion: 'emitir', codigo: form.codigo.value, motivo: form.motivo.value });
        b.disabled = false;
        if (!r.success) return error(r.error);
        location.reload();
    });
    ul.addEventListener('click', async e => {
        const b = e.target.closest('[data-restaurar],[data-eliminar]'); if (!b) return;
        const rest = !!b.dataset.restaurar;
        d.close();   // la confirmación debe quedar encima
        const ok = await window.confirmarModal(rest
            ? { titulo: 'Restaurar «' + b.dataset.codigo + '»', mensaje: 'La lámina vuelve al diseño y al dibujo de esa revisión. Lo que tiene ahora se guarda antes como copia automática. Las tareas, sus fechas y el contenido de las tablas no cambian.', aceptar: T.restaurar }
            : { titulo: 'Eliminar «' + b.dataset.codigo + '»', mensaje: 'Se borra la revisión con su PDF. No se puede deshacer.', aceptar: T.eliminar });
        if (!ok) { d.showModal(); return; }
        const r = await pedir(rest ? '/api/vplan/revision' : '/api/vplan/revision/eliminar', { accion: 'restaurar', revision: b.dataset.restaurar || b.dataset.eliminar });
        if (!r.success) { d.showModal(); return error(r.error); }
        if (!rest) { d.showModal(); return pintar(r.revisiones); }
        if (r.omitidas && window.avisoModal) await window.avisoModal('Revisión restaurada', 'Faltan ' + r.omitidas + ' tabla(s) que ya no existen en el proyecto. Su contenido sigue en el PDF de la revisión.');
        location.href = '/vplan/ver?proyecto=' + base.proyecto + '&id=' + base.id;
    });
})();
</script>
