<?php use Classes\CurvaProductividad as CP; $esNueva = !$curva->id; $seleccion = array_map('intval', $seleccion ?? []); $selSet = array_flip($seleccion); ?>
<div class="page-header">
    <h2><?php echo $esNueva ? 'Nueva curva de productividad' : 'Editar curva'; ?></h2>
    <a href="/curvas?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-ghost">← Volver</a>
</div>
<div class="card">
    <form method="POST" action="/curvas/<?php echo $esNueva ? 'crear' : 'editar'; ?>" class="formulario">
        <input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>">
        <?php if (!$esNueva): ?><input type="hidden" name="id" value="<?php echo s($curva->id); ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="campo"><label for="nombre">Nombre de la curva *</label><input type="text" id="nombre" name="nombre" value="<?php echo s($curva->nombre); ?>" required placeholder="Ej: Instalación de tubería"></div>
            <div class="campo campo-full">
                <label for="curva-material-buscar">Material a medir</label>
                <div class="curva-mat-selector">
                    <div class="accesos-barra curva-mat-barra">
                        <div class="curva-mat-busca">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            <input type="search" id="curva-material-buscar" class="accesos-buscar" placeholder="Buscar material por nombre, referencia o especialidad…" autocomplete="off"<?php echo empty($materiales) ? ' disabled' : ''; ?>>
                        </div>
                        <span class="curva-mat-contador" id="curva-material-contador" aria-live="polite"></span>
                        <button type="button" class="btn btn-sm btn-ghost curva-mat-limpiar" id="curva-material-limpiar" hidden><i class="fa-solid fa-xmark" aria-hidden="true"></i> Quitar selección</button>
                    </div>
                    <?php if (empty($materiales)): ?>
                        <p class="text-muted text-sm">El catálogo de materiales está vacío. <a href="/materiales?proyecto=<?php echo s($proyecto->id); ?>">Agrega materiales al catálogo</a> para poder vincularlos a la curva.</p>
                    <?php else: ?>
                        <div class="accesos-lista curva-mat-lista" id="curva-material-lista" role="group" aria-label="Materiales a medir">
                            <?php foreach ($materiales as $m): $marcado = isset($selSet[(int)$m->id]); $sub = trim(implode(' · ', array_filter([$m->referencia, $m->especialidad]))); ?>
                                <label class="acceso-item curva-mat-item<?php echo $marcado ? ' is-sel' : ''; ?>" data-texto="<?php echo s(mb_strtolower(trim($m->nombre . ' ' . $m->referencia . ' ' . $m->especialidad))); ?>">
                                    <input type="checkbox" name="materiales[]" value="<?php echo (int)$m->id; ?>"<?php echo $marcado ? ' checked' : ''; ?>>
                                    <?php if ($m->imagen): ?>
                                        <img class="mat-thumb curva-mat-thumb" src="/uploads/materiales/<?php echo s($m->imagen); ?>" alt="" loading="lazy" decoding="async">
                                    <?php else: ?>
                                        <span class="mat-thumb mat-thumb-vacio curva-mat-thumb" aria-hidden="true"><i class="fa-regular fa-image"></i></span>
                                    <?php endif; ?>
                                    <span class="curva-mat-txt">
                                        <strong title="<?php echo s($m->nombre); ?>"><?php echo s($m->nombre); ?></strong>
                                        <?php if ($sub !== ''): ?><small class="text-muted" title="<?php echo s($sub); ?>"><?php echo s($sub); ?></small><?php endif; ?>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                            <p class="curva-mat-vacio text-muted text-sm" id="curva-material-vacio" hidden>Ningún material coincide con la búsqueda.</p>
                        </div>
                    <?php endif; ?>
                </div>
                <small class="text-muted">Opcional. Puedes marcar uno o varios materiales del catálogo; se mostrarán con su imagen en la lista de curvas.</small>
            </div>
            <div class="campo"><label for="cantidad">Cantidad *</label><input type="number" id="cantidad" name="cantidad" min="1" step="1" value="<?php echo s($curva->cantidad ?: ''); ?>" required></div>
            <div class="campo"><label for="unidad">Unidad</label><input type="text" id="unidad" name="unidad" value="<?php echo s($curva->unidad); ?>" maxlength="20" placeholder="m, pza, kg…"></div>
            <div class="campo"><label for="fecha_inicio">Fecha inicio *</label><input type="date" id="fecha_inicio" name="fecha_inicio" value="<?php echo s($curva->fecha_inicio); ?>" required></div>
            <div class="campo"><label for="fecha_fin">Fecha fin *</label><input type="date" id="fecha_fin" name="fecha_fin" value="<?php echo s($curva->fecha_fin); ?>" required></div>
            <div class="campo">
                <label for="tipo_curva">Tipo de curva</label>
                <select id="tipo_curva" name="tipo_curva">
                    <?php foreach (CP::TIPOS as $k => $t): ?><option value="<?php echo $k; ?>" <?php echo $curva->tipo_curva === $k ? 'selected' : ''; ?>><?php echo s($t); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="campo">
                <?php $estActual = \Classes\CurvasEstilo::norm($curva->estilo_grafica ?? 'clasico'); ?>
                <label for="estilo_grafica">Estilo de la gráfica</label>
                <select id="estilo_grafica" name="estilo_grafica">
                    <?php foreach (\Classes\CurvasEstilo::ESTILOS as $ek => $ee): ?><option value="<?php echo s($ek); ?>" data-desc="<?php echo s($ee['descripcion']); ?>" <?php echo $estActual === $ek ? 'selected' : ''; ?>><?php echo s($ee['nombre']); ?></option><?php endforeach; ?>
                </select>
                <small class="text-muted" id="estilo-grafica-ayuda"><?php echo s(\Classes\CurvasEstilo::ESTILOS[$estActual]['descripcion']); ?> Se aplica a la vista y a las exportaciones PDF, XLSX y ODS.</small>
            </div>
        </div>
        <p class="text-muted text-sm">Por defecto se usan las fechas del programa de obra (<?php echo formatear_fecha($proyecto->fecha_inicio); ?> → <?php echo formatear_fecha($proyecto->fecha_fin); ?>). Las semanas se recalculan solas al cambiar las fechas; el planeado siempre suma la cantidad total.</p>
        <p class="text-muted text-sm" id="semanas-info"></p>
        <button type="submit" class="btn btn-primary">Guardar curva</button>
    </form>
</div>
<script>
(function () {
    const es = document.getElementById('estilo_grafica'), ea = document.getElementById('estilo-grafica-ayuda');
    if (es && ea) {
        const pintar = () => { const o = es.options[es.selectedIndex]; if (o && o.dataset.desc) ea.textContent = o.dataset.desc + ' Se aplica a la vista y a las exportaciones PDF, XLSX y ODS.'; };
        es.addEventListener('change', pintar);
    }
})();
(function () {
    const i = document.getElementById('fecha_inicio'), f = document.getElementById('fecha_fin'), t = document.getElementById('semanas-info');
    const calc = () => {
        if (!i.value || !f.value) return t.textContent = '';
        const d = Math.round((new Date(f.value) - new Date(i.value)) / 864e5) + 1;
        t.textContent = d < 1 ? 'La fecha fin es anterior al inicio.' : 'Semanas de cálculo: ' + Math.max(1, Math.min(90, Math.ceil(d / 7)));
    };
    i.addEventListener('change', calc); f.addEventListener('change', calc); calc();
})();
(function () {
    const lista = document.getElementById('curva-material-lista');
    if (!lista) return;
    const buscar = document.getElementById('curva-material-buscar');
    const contador = document.getElementById('curva-material-contador');
    const limpiar = document.getElementById('curva-material-limpiar');
    const vacio = document.getElementById('curva-material-vacio');
    const items = [...lista.querySelectorAll('.curva-mat-item')];
    const normalizar = txt => (txt || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    const actualizar = () => {
        let n = 0;
        items.forEach(it => {
            const cb = it.querySelector('input[type="checkbox"]');
            it.classList.toggle('is-sel', cb.checked);
            if (cb.checked) n++;
        });
        if (contador) {
            contador.textContent = n + (n === 1 ? ' seleccionado' : ' seleccionados');
            contador.classList.toggle('is-activa', n > 0);
        }
        if (limpiar) limpiar.hidden = n === 0;
    };
    const filtrar = () => {
        const q = normalizar(buscar ? buscar.value.trim() : '');
        let visibles = 0;
        items.forEach(it => {
            const coincide = !q || normalizar(it.dataset.texto).includes(q);
            it.hidden = !coincide;
            if (coincide) visibles++;
        });
        if (vacio) vacio.hidden = visibles > 0;
    };
    lista.addEventListener('change', e => {
        if (e.target.matches('input[type="checkbox"]')) actualizar();
    });
    if (buscar) buscar.addEventListener('input', filtrar);
    if (limpiar) limpiar.addEventListener('click', () => {
        items.forEach(it => { it.querySelector('input[type="checkbox"]').checked = false; });
        actualizar();
        if (buscar) { buscar.value = ''; filtrar(); buscar.focus(); }
    });
    actualizar();
})();
</script>
