<?php
$esNuevo = !$msr->id;
$volver = $esNuevo
    ? '/msr?proyecto=' . s($proyecto->id)
    : '/msr/ver?proyecto=' . s($proyecto->id) . '&id=' . s($msr->id);
$pv = $vistaPrevia;
$tituloPagina = $esNuevo ? 'Nuevo MSR' : 'Ajustes del reporte';
$tinta = function ($hex) {
    $h = ltrim((string)$hex, '#');
    if (strlen($h) !== 6) return '#ffffff';
    $l = (0.299 * hexdec(substr($h, 0, 2)) + 0.587 * hexdec(substr($h, 2, 2)) + 0.114 * hexdec(substr($h, 4, 2))) / 255;
    return $l > 0.62 ? '#111111' : '#ffffff';
};
?>
<div class="page-header msr-aj-cabecera">
    <div>
        <span class="msr-aj-eyebrow">MSR · MATERIAL STATUS REPORT</span>
        <h2><i class="fa-solid fa-sliders"></i> <?php echo s($tituloPagina); ?></h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · configura cómo se ve y se agrupa tu reporte de materiales.</p>
        <div class="herr-meta">
            <span class="herr-chip"><i class="fa-solid fa-table-columns"></i><b id="msr-cuenta-columnas"><?php echo count($pv['columnas']); ?></b> columnas</span>
            <span class="herr-chip herr-chip-suave"><i class="fa-solid fa-layer-group"></i><b id="msr-cuenta-partidas"><?php echo count($pv['partidas']); ?></b> partidas</span>
            <span class="herr-chip herr-chip-suave"><i class="fa-solid fa-cubes"></i><b id="msr-cuenta-materiales"><?php echo (int)$pv['totalMateriales']; ?></b> materiales</span>
        </div>
    </div>
    <div class="la-controles msr-aj-cabecera-acciones">
        <a href="<?php echo $volver; ?>" class="btn btn-ghost">Cancelar</a>
        <button type="submit" form="msr-form" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Guardar cambios</button>
    </div>
</div>

<?php if (!empty($alertas['error'])): ?>
<div class="msr-aj-alertas" role="alert">
    <?php foreach ($alertas['error'] as $e): ?><p><i class="fa-solid fa-triangle-exclamation"></i> <?php echo s($e); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<form method="POST" action="/msr/<?php echo $esNuevo ? 'crear' : 'editar'; ?>" class="formulario msr-ajustes-form" id="msr-form">
    <input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>">
    <input type="hidden" name="modo" value="personalizado">
    <?php if (!$esNuevo): ?><input type="hidden" name="id" value="<?php echo s($msr->id); ?>"><?php endif; ?>

    <div class="msr-ajustes-grid">
        <div class="msr-ajustes-main">
            <section class="msr-aj-card" id="msr-datos">
                <header class="msr-aj-card-cab">
                    <span class="msr-aj-card-icono"><i class="fa-solid fa-file-lines" aria-hidden="true"></i></span>
                    <div><h3>Datos del reporte</h3><p>El nombre, la descripción y el encabezado identifican el MSR en la lista y en el PDF.</p></div>
                </header>
                <div class="msr-aj-card-cuerpo">
                    <div class="form-grid">
                        <div class="campo"><label for="nombre">Nombre *</label><input type="text" id="nombre" name="nombre" maxlength="150" value="<?php echo s($msr->nombre); ?>" required></div>
                        <div class="campo"><label for="descripcion">Descripción</label><input type="text" id="descripcion" name="descripcion" maxlength="500" value="<?php echo s($msr->descripcion); ?>"></div>
                        <?php if (Model\Msr::tieneEncabezado()): ?>
                        <div class="campo campo-full"><label for="encabezado_id">Encabezado del reporte</label>
                            <select id="encabezado_id" name="encabezado_id">
                                <option value="0" <?php echo !(int)$msr->encabezado_id ? 'selected' : ''; ?>>Encabezado de siempre (sin estampa)<?php echo !$encabezados ? ' · aún no hay estampas de lienzo: crea una en Estampas inteligentes' : ''; ?></option>
                                <?php foreach ($encabezados as $enc): ?><option value="<?php echo (int)$enc->id; ?>" <?php echo (int)$msr->encabezado_id === (int)$enc->id ? 'selected' : ''; ?>><?php echo s($enc->nombre); ?></option><?php endforeach; ?>
                            </select>
                            <small class="text-muted">Es un cajetín hecho con estampas inteligentes (logos, título, fecha, cliente, proyecto, job, localización…). Créalo o edítalo en <a href="/simbolos?proyecto=<?php echo s($proyecto->id); ?>#estampas">Símbolos › Estampas inteligentes</a> con la plantilla «Encabezado de MSR».</small>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="msr-aj-card" id="msr-columnas">
                <header class="msr-aj-card-cab msr-aj-card-cab-cols">
                    <span class="msr-aj-card-icono"><i class="fa-solid fa-table-columns" aria-hidden="true"></i></span>
                    <div><h3>Columnas del reporte</h3><p>Define el orden, las etiquetas y los grupos de la tabla del MSR. Arrastra o usa las flechas para mover.</p></div>
                    <div class="msr-aj-cols-toolbar">
                        <label class="msr-aj-busca-col">
                            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                            <input type="search" id="msr-cols-buscar" placeholder="Buscar columna…" autocomplete="off" aria-label="Buscar columna">
                        </label>
                        <span class="msr-aj-cols-cuenta" id="msr-cols-cuenta"><?php
                            $nColsActivas = count(array_filter($columnasForm, fn($c) => !empty($c['activa'])));
                            $nColsTotal = count($columnasForm);
                            echo $nColsActivas . ' visibles · ' . max(0, $nColsTotal - $nColsActivas) . ' ocultas';
                        ?></span>
                        <button type="button" id="add-col-texto" class="btn btn-ghost btn-sm"><i class="fa-solid fa-plus"></i> Agregar columna de texto</button>
                    </div>
                </header>
                <div class="msr-aj-card-cuerpo">
                    <div class="msr-aj-grupos-barra" id="msr-grupos-barra"><span class="text-muted text-sm">Cargando grupos…</span></div>
                    <div class="msr-aj-grupos-cab">
                        <div>
                            <strong>Grupos de columnas</strong>
                            <small class="text-muted">Las columnas contiguas con el mismo grupo comparten la barra superior. Usa ↑/↓ para cambiar el orden del grupo completo.</small>
                        </div>
                        <div class="msr-aj-grupos" id="msr-grupos-lista"></div>
                    </div>
                    <div class="msr-aj-cols-tabla">
                        <div class="msr-aj-cols-cab" aria-hidden="true">
                            <span></span><span></span><span>Columna</span><span>Nombre en el reporte</span><span>Grupo</span><span>Origen</span><span>Color</span><span>Orden</span><span></span>
                        </div>
                        <ul id="cols-lista" class="msr-cols msr-aj-cols">
                            <li class="msr-aj-cols-vacio">Cargando columnas…</li>
                        </ul>
                    </div>
                    <div class="msr-aj-cols-pie">
                        <button type="button" id="msr-cols-filtro" class="btn btn-ghost btn-sm"><i class="fa-regular fa-eye" aria-hidden="true"></i> Mostrar solo visibles</button>
                        <span class="text-muted text-sm">El orden y los grupos se guardan con «Guardar cambios».</span>
                    </div>
                    <datalist id="grupos-lista"></datalist>
                </div>
            </section>

            <section class="msr-aj-card" id="msr-partidas">
                <header class="msr-aj-card-cab">
                    <span class="msr-aj-card-icono"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span>
                    <div><h3>Partidas</h3><p>Agrupa los materiales por sección. Un material que ya viene de un submittal se mueve a la partida, no se duplica.</p></div>
                </header>
                <div class="msr-aj-card-cuerpo">
                    <div class="msr-aj-partidas-cab">
                        <span class="text-muted text-sm"><b id="msr-aj-partidas-n"><?php echo count($pv['partidas']); ?></b> partida(s) · <b id="msr-aj-materiales-n"><?php echo (int)$pv['totalMateriales']; ?></b> material(es)</span>
                        <span class="msr-aj-aviso" id="msr-aj-aviso" role="status" aria-live="polite"></span>
                    </div>
                    <div id="partidas" class="msr-aj-partidas"></div>
                    <button type="button" id="add-partida" class="btn btn-ghost btn-sm msr-aj-add"><i class="fa-solid fa-plus"></i> Agregar partida</button>
                </div>
            </section>
        </div>

        <aside class="msr-aj-preview" aria-label="Vista previa del reporte">
            <div class="msr-aj-preview-card">
                <header class="msr-aj-preview-cab">
                    <div><span class="msr-aj-eyebrow">Vista previa</span><h3 id="pv-titulo"><?php echo s($msr->nombre ?: 'MSR · ' . $proyecto->nombre); ?></h3></div>
                    <span class="msr-aj-preview-chip"><i class="fa-solid fa-eye" aria-hidden="true"></i> Así se verá</span>
                </header>
                <div class="msr-aj-pv-tabla">
                    <div class="msr-aj-pv-grupos" id="pv-grupos">
                        <?php if ($pv['grupos']): ?>
                            <?php foreach ($pv['grupos'] as $g): ?>
                                <span class="msr-aj-pv-grupo" style="background:<?php echo s($g['c']); ?>;color:<?php echo $tinta($g['c']); ?>"><?php echo s($g['n']); ?></span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <?php foreach ($pv['columnas'] as $c): ?><span class="msr-aj-pv-grupo"><?php echo s($c['n']); ?></span><?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="msr-aj-pv-cols" id="pv-cols">
                        <?php foreach ($pv['columnas'] as $c): ?>
                            <span class="msr-aj-pv-col" style="background:<?php echo s($c['c']); ?>;color:<?php echo $tinta($c['c']); ?>"><?php echo s($c['n']); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="msr-aj-pv-partidas" id="pv-partidas">
                        <?php foreach ($pv['partidas'] as $p): ?>
                            <div class="msr-aj-pv-seccion" style="--msr-aj-color:<?php echo s($p['color'] ?: '#3f3f3f'); ?>"><span><?php echo s($p['titulo']); ?></span><small><?php echo (int)$p['materiales']; ?> materiales</small></div>
                        <?php endforeach; ?>
                        <?php if (!$pv['partidas']): ?><p class="text-muted text-sm">Todavía no hay partidas.</p><?php endif; ?>
                    </div>
                    <div class="msr-aj-pv-muestra" id="pv-muestra">
                        <?php foreach ($pv['muestra'] as $m): ?>
                            <div class="msr-aj-pv-fila">
                                <span class="msr-aj-pv-desc" title="<?php echo s($m['nombre']); ?>"><?php echo s($m['nombre']); ?></span>
                                <span class="msr-aj-pv-sub"><?php echo s($m['sub'] ?? ''); ?></span>
                                <span class="msr-aj-pv-st">P</span>
                                <span class="msr-aj-pv-dias">—</span>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$pv['muestra']): ?><p class="text-muted text-sm">Marca materiales en una partida para verlos aquí.</p><?php endif; ?>
                    </div>
                </div>
                <div class="msr-aj-kpis">
                    <div><b id="pv-k-columnas"><?php echo count($pv['columnas']); ?></b><span>columnas</span></div>
                    <div><b id="pv-k-partidas"><?php echo count($pv['partidas']); ?></b><span>partidas</span></div>
                    <div><b id="pv-k-materiales"><?php echo (int)$pv['totalMateriales']; ?></b><span>materiales</span></div>
                </div>
                <p class="msr-aj-preview-nota"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> Se actualiza mientras editas. El PDF y el Excel conservan este orden.</p>
            </div>
        </aside>
    </div>

    <div class="msr-aj-pie">
        <span class="msr-aj-estado" id="msr-aj-estado">Los cambios se guardan al pulsar Guardar cambios.</span>
        <div class="msr-aj-pie-acciones">
            <a href="<?php echo $volver; ?>" class="btn btn-ghost btn-sm">Cancelar</a>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Guardar cambios</button>
        </div>
    </div>
</form>

<script>
(function () {
    const catalogo = <?php echo json_encode($catalogo, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    const iniciales = <?php echo json_encode($partidas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    const columnas = <?php echo json_encode($columnasForm, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    const catalogoMap = {};
    catalogo.forEach(m => { catalogoMap[String(m.id)] = m; });

    const cont = document.getElementById('partidas');
    const lista = document.getElementById('cols-lista');
    const gruposLista = document.getElementById('msr-grupos-lista');
    const estado = document.getElementById('msr-aj-estado');
    const aviso = document.getElementById('msr-aj-aviso');
    let n = 0;
    let sucio = false;
    let avisoTimer = null;

    const el = (tag, attrs = {}, hijos = []) => {
        const e = document.createElement(tag);
        Object.entries(attrs).forEach(([k, v]) => {
            if (k === 'text') e.textContent = v;
            else if (k === 'html') e.innerHTML = v;
            else if (v === true) e.setAttribute(k, '');
            else if (v === false || v === null || v === undefined) e.removeAttribute(k);
            else e.setAttribute(k, v);
        });
        hijos.forEach(h => e.append(h));
        return e;
    };
    const num = v => Number.parseInt(v, 10) || 0;
    const marcarSucio = () => {
        if (sucio) return;
        sucio = true;
        if (estado) estado.textContent = 'Cambios sin guardar';
        if (estado) estado.classList.add('is-dirty');
    };
    const avisar = (texto) => {
        if (!aviso) return;
        aviso.textContent = texto;
        clearTimeout(avisoTimer);
        avisoTimer = setTimeout(() => { aviso.textContent = ''; }, 3200);
    };
    const liso = v => (v || '').toString().trim().toLowerCase();
    const buscarCols = document.getElementById('msr-cols-buscar');
    let soloVisibles = false;
    const aplicarFiltroColumnas = () => {
        const q = liso(buscarCols?.value || '');
        [...lista.children].forEach(li => {
            const on = li.querySelector('.col-on');
            if (!on) return;
            const coincide = !q || liso(li.dataset.texto || '').includes(q);
            li.style.display = ((!soloVisibles || on.checked) && coincide) ? '' : 'none';
        });
    };

    // ---------- Partidas ----------
    const agregarPartida = (p = { id: 0, titulo: '', materiales: [], color: '', orden: 0 }, abrirInicial = false) => {
        const i = n++;
        const key = 'p' + i;
        const marcados = new Set((p.materiales || []).map(num));
        const bloque = el('section', { class: 'msr-aj-partida', 'data-key': key });
        const cab = el('div', { class: 'msr-aj-partida-cab' });
        const asa = el('span', { class: 'msr-aj-asa', draggable: 'true', title: 'Arrastra para reordenar', text: '⠿' });
        const orden = el('span', { class: 'msr-aj-orden', text: '01' });
        const idIn = el('input', { type: 'hidden', name: `partidas[${i}][id]`, value: p.id || 0 });
        const ordenIn = el('input', { type: 'hidden', name: `partidas[${i}][orden]`, value: p.orden || 0, 'data-rol': 'orden' });
        const titulo = el('input', { type: 'text', name: `partidas[${i}][titulo]`, maxlength: '150', placeholder: 'Título de la partida (ej. Material de instalación)', value: p.titulo || '', class: 'msr-aj-titulo', 'data-rol': 'titulo', 'aria-label': 'Título de la partida' });
        const cuenta = el('span', { class: 'msr-aj-cuenta', 'data-rol': 'cuenta' });
        const color = el('input', { type: 'color', name: `partidas[${i}][color]`, value: p.color || '#1e3a5f', title: 'Color de la barra', class: 'msr-aj-color', 'data-rol': 'color', 'aria-label': 'Color de la partida' });
        const sinColor = el('input', { type: 'hidden', name: `partidas[${i}][color]`, value: '', 'data-rol': 'sin-color' });
        const usarColor = el('input', { type: 'checkbox', class: 'msr-aj-color-on', 'data-rol': 'usar-color', 'aria-label': 'Usar color propio en la partida', checked: !!p.color });
        const etiquetaColor = el('label', { class: 'msr-aj-color-lbl', title: 'Si no lo marcas se usa el color de siempre' }, [usarColor, document.createTextNode(' Color')]);
        const subir = el('button', { type: 'button', class: 'msr-aj-btn', title: 'Subir partida', 'aria-label': 'Subir partida', 'data-dir': '-1' });
        subir.append(el('i', { class: 'fa-solid fa-arrow-up', 'aria-hidden': 'true' }));
        const bajar = el('button', { type: 'button', class: 'msr-aj-btn', title: 'Bajar partida', 'aria-label': 'Bajar partida', 'data-dir': '1' });
        bajar.append(el('i', { class: 'fa-solid fa-arrow-down', 'aria-hidden': 'true' }));
        const plegar = el('button', { type: 'button', class: 'msr-aj-btn', title: 'Contraer o abrir partida', 'aria-label': 'Contraer o abrir partida', 'data-plegar': '1' });
        plegar.append(el('i', { class: 'fa-solid fa-chevron-down', 'aria-hidden': 'true' }));
        const quitar = el('button', { type: 'button', class: 'msr-aj-btn msr-aj-btn-peligro', title: 'Quitar partida', 'aria-label': 'Quitar partida' });
        quitar.append(el('i', { class: 'fa-solid fa-xmark', 'aria-hidden': 'true' }));

        const setColor = () => {
            color.disabled = !usarColor.checked;
            sinColor.disabled = usarColor.checked;
            bloque.style.setProperty('--msr-aj-color', usarColor.checked ? (color.value || '#1e3a5f') : '#3f3f3f');
        };
        usarColor.addEventListener('change', () => { setColor(); marcarSucio(); renderPreview(); });
        color.addEventListener('input', () => { setColor(); marcarSucio(); renderPreview(); });

        cab.append(asa, orden, idIn, ordenIn, titulo, cuenta, etiquetaColor, color, sinColor, subir, bajar, plegar, quitar);

        const cuerpo = el('div', { class: 'msr-aj-partida-cuerpo' });
        const buscar = el('input', { type: 'search', placeholder: 'Filtrar materiales en esta partida…', class: 'msr-aj-busca', autocomplete: 'off', 'aria-label': 'Filtrar materiales en esta partida' });
        const buscaWrap = el('div', { class: 'msr-aj-busca-wrap' }, [el('i', { class: 'fa-solid fa-magnifying-glass', 'aria-hidden': 'true' }), buscar]);
        const listaMats = el('div', { class: 'msr-aj-mats' });
        const items = [...catalogo].sort((a, b) => marcados.has(num(b.id)) - marcados.has(num(a.id))).map(m => {
            const cb = el('input', { type: 'checkbox', name: `partidas[${i}][materiales][]`, value: m.id });
            cb.checked = marcados.has(num(m.id));
            const foto = m.img
                ? el('img', { class: 'msr-aj-thumb', src: '/uploads/materiales/' + m.img, alt: '', loading: 'lazy' })
                : el('span', { class: 'msr-aj-thumb msr-aj-thumb-vacio' }, [el('i', { class: 'fa-regular fa-image', 'aria-hidden': 'true' })]);
            const txt = el('span', { class: 'msr-aj-mat-txt' }, [
                el('b', { text: m.nombre }),
                el('small', { text: [m.ref, m.esp].filter(Boolean).join(' · ') })
            ]);
            const lbl = el('label', { class: 'msr-aj-mat', title: m.nombre + (m.ref ? ' · ' + m.ref : '') }, [cb, foto, txt]);
            if (m.sub) lbl.append(el('span', { class: 'msr-aj-sub', title: 'Ya viene del submittal ' + m.sub, text: m.sub }));
            lbl.dataset.texto = liso(m.nombre + ' ' + m.ref + ' ' + m.esp + ' ' + (m.sub || ''));
            lbl.dataset.material = m.id;
            return lbl;
        });
        if (!catalogo.length) listaMats.append(el('p', { class: 'text-muted text-sm', text: 'El catálogo de materiales está vacío.' }));
        items.forEach(l => listaMats.append(l));
        cuerpo.append(buscaWrap, listaMats);
        bloque.append(cab, cuerpo);

        const actualizarCuenta = () => {
            const c = bloque.querySelectorAll('input[type="checkbox"][name*="[materiales]"]:checked').length;
            cuenta.textContent = c + (c === 1 ? ' material' : ' materiales');
            return c;
        };
        const plegarBloque = (si) => {
            bloque.classList.toggle('is-open', si);
            plegar.querySelector('i').className = si ? 'fa-solid fa-chevron-up' : 'fa-solid fa-chevron-down';
        };
        // Solo el primer bloque (o el primero con materiales) se abre por comodidad
        plegarBloque(!!abrirInicial);

        buscar.addEventListener('input', () => {
            const q = liso(buscar.value);
            items.forEach(l => { l.style.display = !q || l.dataset.texto.includes(q) ? '' : 'none'; });
        });
        listaMats.addEventListener('change', e => {
            const cb = e.target.closest('input[type="checkbox"]');
            if (!cb) return;
            if (cb.checked) {
                const otros = [...cont.querySelectorAll('input[type="checkbox"]:checked')].filter(x => x !== cb && x.value === cb.value);
                if (otros.length) {
                    const primero = otros[0].closest('.msr-aj-partida');
                    const titulo = primero.querySelector('[data-rol="titulo"]').value.trim() || 'otra partida';
                    otros.forEach(x => {
                        x.checked = false;
                        x.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                    avisar('Material movido de «' + titulo + '» a esta partida.');
                }
            }
            actualizarCuenta(); renderPreview(); renderCuentas(); marcarSucio();
        });
        titulo.addEventListener('input', () => { marcarSucio(); renderPreview(); });
        subir.addEventListener('click', () => moverPartida(bloque, -1));
        bajar.addEventListener('click', () => moverPartida(bloque, 1));
        plegar.addEventListener('click', () => { plegarBloque(!bloque.classList.contains('is-open')); });
        quitar.addEventListener('click', () => {
            const c = actualizarCuenta();
            if (c && !confirm('¿Quitar esta partida? Los materiales seguirán en el MSR y podrás volver a agruparlos.')) return;
            bloque.remove(); renumerarPartidas(); renderPreview(); renderCuentas(); marcarSucio();
        });
        asa.addEventListener('dragstart', e => {
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', key);
            bloque.classList.add('arrastrando');
        });
        asa.addEventListener('dragend', () => bloque.classList.remove('arrastrando'));

        setColor();
        actualizarCuenta();
        cont.append(bloque);
        return bloque;
    };

    const moverPartida = (bloque, dir) => {
        const vecino = dir < 0 ? bloque.previousElementSibling : bloque.nextElementSibling;
        if (!vecino) return;
        if (dir < 0) vecino.before(bloque); else vecino.after(bloque);
        renumerarPartidas(); renderPreview(); marcarSucio();
    };
    const renumerarPartidas = () => {
        [...cont.children].forEach((b, idx) => {
            const o = b.querySelector('[data-rol="orden"]');
            if (o) o.value = idx;
            const etq = b.querySelector('.msr-aj-orden');
            if (etq) etq.textContent = String(idx + 1).padStart(2, '0');
        });
        renderCuentas();
    };

    cont.addEventListener('dragover', e => {
        if ([...cont.children].some(b => b.classList.contains('arrastrando'))) e.preventDefault();
    });
    cont.addEventListener('drop', e => {
        const key = e.dataTransfer.getData('text/plain');
        const origen = key ? cont.querySelector('[data-key="' + key + '"]') : null;
        const destino = e.target.closest('.msr-aj-partida');
        if (!origen || !destino || origen === destino) return;
        e.preventDefault();
        const r = destino.getBoundingClientRect();
        if (e.clientY < r.top + r.height / 2) destino.before(origen); else destino.after(origen);
        origen.classList.remove('arrastrando');
        renumerarPartidas(); renderPreview(); marcarSucio();
    });

    // ---------- Columnas ----------
    const fila = c => {
        const li = el('li', { class: 'msr-aj-col', draggable: 'true' });
        li.dataset.base = c.generico || 'Columna';
        li.dataset.color = c.color || '#1e3a5f';
        const asa = el('span', { class: 'msr-aj-asa', draggable: 'true', title: 'Arrastra para mover', text: '⠿' });
        const on = el('input', { type: 'checkbox', class: 'col-on', 'aria-label': 'Mostrar columna ' + (c.generico || c.k) }); on.checked = !!c.activa;
        const k = el('input', { type: 'hidden', 'data-f': 'k', class: 'col-k', value: c.k });
        const generico = el('span', { class: 'msr-aj-col-generico', text: c.generico || 'Columna', title: c.generico || 'Columna' });
        const nIn = el('input', { type: 'text', 'data-f': 'n', class: 'col-etiqueta', maxlength: '60', placeholder: c.generico || 'Columna', value: c.n || '', 'aria-label': 'Nombre de la columna', title: 'Nombre de la columna (vacío = ' + (c.generico || 'genérico') + ')' });
        const gr = el('input', { type: 'text', 'data-f': 'g', class: 'col-grupo', list: 'grupos-lista', maxlength: '60', placeholder: 'Grupo (barra superior)', value: c.g || '', 'aria-label': 'Grupo de la columna', title: 'Grupo: las columnas contiguas con el mismo grupo se unen bajo una barra con su nombre. Vacío = sin barra' });
        const grupo = el('span', { class: 'msr-aj-col-grupo', style: '--g:' + (c.c || c.color || '#1e3a5f') }, [
            el('span', { class: 'msr-aj-col-grupo-dot', 'aria-hidden': 'true' }),
            gr
        ]);
        const o = c.origen || ['texto', 'Texto'];
        const insignia = el('span', { class: 'msr-origen msr-origen-' + o[0], title: o[0] === 'dato' ? 'Dato vinculado a otra herramienta (' + o[1] + '): se llena solo' : o[0] === 'calculo' ? 'Se calcula automáticamente' : 'Columna de texto: la escribes tú', text: o[0] === 'dato' ? '🔗 ' + o[1] : o[0] === 'calculo' ? 'ƒ Cálculo' : '✎ Texto' });
        const col = el('input', { type: 'color', 'data-f': 'c', class: 'col-color', value: c.c || c.color || '#1e3a5f', 'data-sin-paleta': '', 'aria-label': 'Color de la columna', title: 'Color del encabezado' });
        const sube = el('button', { type: 'button', class: 'msr-aj-btn', title: 'Mover antes', 'aria-label': 'Mover columna antes' }); sube.append(el('i', { class: 'fa-solid fa-arrow-up', 'aria-hidden': 'true' }));
        const baja = el('button', { type: 'button', class: 'msr-aj-btn', title: 'Mover después', 'aria-label': 'Mover columna después' }); baja.append(el('i', { class: 'fa-solid fa-arrow-down', 'aria-hidden': 'true' }));
        const orden = el('span', { class: 'msr-aj-col-orden' }, [sube, baja]);
        let quitar;
        if (c.texto) {
            quitar = el('button', { type: 'button', class: 'msr-aj-btn msr-aj-btn-peligro', title: 'Quitar columna de texto', 'aria-label': 'Quitar columna de texto' });
            quitar.append(el('i', { class: 'fa-solid fa-xmark', 'aria-hidden': 'true' }));
            quitar.addEventListener('click', () => { li.remove(); renumerar(); listaGrupos(); renderGrupos(); renderPreview(); marcarSucio(); });
        } else {
            quitar = el('span', { class: 'msr-aj-col-sin-accion', 'aria-hidden': 'true' });
        }
        const ayuda = el('span', { class: 'msr-aj-col-ayuda', text: c.ayuda || 'Columna del reporte.' });
        [asa, on, k, generico, nIn, grupo, insignia, col, orden, quitar, ayuda].forEach(h => li.append(h));

        const actualizarTexto = () => {
            li.dataset.texto = liso([c.generico, c.n, nIn.value, gr.value, c.ayuda, o[1]].filter(Boolean).join(' '));
        };
        actualizarTexto();

        on.addEventListener('change', () => { renumerar(); renderGrupos(); renderPreview(); marcarSucio(); });
        nIn.addEventListener('input', () => { actualizarTexto(); renderPreview(); marcarSucio(); });
        gr.addEventListener('change', () => {
            const g = gr.value.trim();
            if (g) {   // al elegir un grupo, la columna se junta con las de ese grupo
                const otras = [...lista.children].filter(x => x !== li && x.querySelector('.col-grupo').value.trim() === g);
                if (otras.length) otras[otras.length - 1].after(li);
            }
            actualizarTexto(); renumerar(); listaGrupos(); renderGrupos(); renderPreview(); marcarSucio();
        });
        col.addEventListener('input', () => {
            li.dataset.color = col.value;
            grupo.style.setProperty('--g', col.value || '#1e3a5f');
            renderGrupos(); renderPreview(); marcarSucio();
        });
        sube.addEventListener('click', () => { if (li.previousElementSibling) li.previousElementSibling.before(li); renumerar(); listaGrupos(); renderGrupos(); renderPreview(); marcarSucio(); });
        baja.addEventListener('click', () => { if (li.nextElementSibling) li.nextElementSibling.after(li); renumerar(); listaGrupos(); renderGrupos(); renderPreview(); marcarSucio(); });
        li.addEventListener('dragstart', e => { li.classList.add('arrastrando'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', c.k); });
        li.addEventListener('dragend', () => { li.classList.remove('arrastrando'); renumerar(); listaGrupos(); renderGrupos(); renderPreview(); marcarSucio(); });
        return li;
    };

    const renumerar = () => {
        [...lista.children].forEach((li, i) => {
            const on = li.querySelector('.col-on');
            if (!on) return;
            li.querySelectorAll('[data-f]').forEach(inp => {
                inp.name = `columnas[${i}][${inp.dataset.f}]`;
                inp.disabled = !on.checked;
            });
        });
        renderCuentas();
        aplicarFiltroColumnas();
    };
    const listaGrupos = () => {
        const nombres = [...new Set([...lista.querySelectorAll('.col-grupo')].map(i => i.value.trim()).filter(Boolean))];
        const dl = document.getElementById('grupos-lista');
        if (dl) dl.replaceChildren(...nombres.map(nombre => { const o = document.createElement('option'); o.value = nombre; return o; }));
    };
    const renderGrupos = () => {
        const cols = [...lista.children].filter(li => li.querySelector('.col-on')?.checked);
        const bloques = [];
        cols.forEach(li => {
            const g = li.querySelector('.col-grupo').value.trim();
            const c = li.querySelector('.col-color').value || '#1e3a5f';
            const nombre = li.querySelector('.msr-aj-col-generico')?.textContent || 'Columna';
            if (!g) {
                bloques.push({ n: '', nombre, span: 1, c, sinGrupo: true });
                return;
            }
            const ult = bloques[bloques.length - 1];
            if (ult && !ult.sinGrupo && ult.n === g) { ult.span++; return; }
            bloques.push({ n: g, nombre: g, span: 1, c, sinGrupo: false });
        });

        const barra = document.getElementById('msr-grupos-barra');
        if (barra) {
            barra.replaceChildren();
            if (!bloques.length) {
                barra.append(el('span', { class: 'text-muted text-sm', text: 'Sin columnas visibles.' }));
            } else {
                let gIndex = 0;
                bloques.forEach(b => {
                    if (!b.sinGrupo) gIndex++;
                    const bloque = el('div', { class: 'msr-aj-grupo-bloque' + (b.sinGrupo ? ' is-sin-grupo' : ''), style: '--g:' + b.c }, [
                        el('span', { class: 'msr-aj-grupo-bloque-dot', 'aria-hidden': 'true' }),
                        el('span', { class: 'msr-aj-grupo-bloque-nombre', text: b.sinGrupo ? b.nombre : b.n }),
                        el('small', { text: b.span + (b.span === 1 ? ' columna' : ' columnas') })
                    ]);
                    if (!b.sinGrupo) bloque.append(el('span', { class: 'msr-aj-grupo-bloque-cod', text: 'G-' + String(gIndex).padStart(2, '0') }));
                    barra.append(bloque);
                });
            }
        }

        if (!gruposLista) return;
        const porNombre = new Map();
        bloques.filter(b => !b.sinGrupo).forEach(b => {
            if (!porNombre.has(b.n)) porNombre.set(b.n, { n: b.n, span: 0, c: b.c });
            porNombre.get(b.n).span += b.span;
        });
        gruposLista.replaceChildren();
        if (!porNombre.size) {
            gruposLista.append(el('span', { class: 'text-muted text-sm', text: 'Sin grupos: todas las columnas van en una sola barra.' }));
            return;
        }
        [...porNombre.values()].forEach(g => {
            const chip = el('span', { class: 'msr-aj-grupo-chip' }, [
                el('span', { class: 'msr-aj-grupo-color', style: 'background:' + g.c }),
                el('span', { class: 'msr-aj-grupo-nombre', text: g.n }),
                el('small', { text: g.span + ' col.' })
            ]);
            const up = el('button', { type: 'button', class: 'msr-aj-btn msr-aj-btn-mini', title: 'Subir grupo', 'aria-label': 'Subir grupo ' + g.n, 'data-grupo': g.n, 'data-dir': '-1' });
            up.append(el('i', { class: 'fa-solid fa-arrow-up', 'aria-hidden': 'true' }));
            const down = el('button', { type: 'button', class: 'msr-aj-btn msr-aj-btn-mini', title: 'Bajar grupo', 'aria-label': 'Bajar grupo ' + g.n, 'data-grupo': g.n, 'data-dir': '1' });
            down.append(el('i', { class: 'fa-solid fa-arrow-down', 'aria-hidden': 'true' }));
            chip.append(up, down);
            gruposLista.append(chip);
        });
    };
    const moverGrupo = (nombre, dir) => {
        const lis = [...lista.children];
        const grupos = [];
        lis.forEach(li => {
            const g = li.querySelector('.col-grupo').value.trim();
            if (g && !grupos.includes(g)) grupos.push(g);
        });
        const i = grupos.indexOf(nombre);
        const j = i + dir;
        if (i < 0 || j < 0 || j >= grupos.length) return;
        const bloque = lis.filter(li => li.querySelector('.col-grupo').value.trim() === nombre);
        const objetivo = lis.filter(li => li.querySelector('.col-grupo').value.trim() === grupos[j]);
        if (!bloque.length || !objetivo.length) return;
        if (dir < 0) {
            const ref = objetivo[0];
            bloque.forEach(li => ref.before(li));
        } else {
            const ref = objetivo[objetivo.length - 1].nextSibling;
            bloque.forEach(li => lista.insertBefore(li, ref));
        }
        renumerar(); listaGrupos(); renderGrupos(); renderPreview(); marcarSucio();
    };
    gruposLista?.addEventListener('click', e => {
        const b = e.target.closest('button[data-grupo]');
        if (!b) return;
        moverGrupo(b.dataset.grupo, num(b.dataset.dir));
    });

    lista.addEventListener('dragover', e => {
        const mov = lista.querySelector('.arrastrando');
        if (!mov) return;
        e.preventDefault();
        const sig = [...lista.children].filter(x => x !== mov).find(x => e.clientY < x.getBoundingClientRect().top + x.offsetHeight / 2);
        if (sig) sig.before(mov); else lista.append(mov);
    });
    lista.addEventListener('dragend', () => { renumerar(); listaGrupos(); renderGrupos(); renderPreview(); marcarSucio(); });

    document.getElementById('add-col-texto')?.addEventListener('click', () => {
        const usados = [...lista.querySelectorAll('.col-k')].map(i => i.value);
        let max = 0;
        usados.forEach(k => { const m = /^txt_(\d+)$/.exec(k); if (m) max = Math.max(max, +m[1]); });
        const li = fila({ k: 'txt_' + (max + 1), n: '', c: '', generico: 'Texto', color: '#6b7280', activa: true, texto: true, origen: ['texto', 'Texto'] });
        lista.append(li); renumerar(); listaGrupos(); renderGrupos(); renderPreview(); marcarSucio();
        li.querySelector('.col-etiqueta')?.focus();
    });

    // ---------- Vista previa ----------
    const renderPreview = () => {
        const cols = [...lista.children].filter(li => li.querySelector('.col-on')?.checked).map(li => ({
            k: li.querySelector('.col-k').value,
            n: (li.querySelector('.col-etiqueta').value.trim() || li.dataset.base || 'Columna'),
            g: li.querySelector('.col-grupo').value.trim(),
            c: li.querySelector('.col-color').value || li.dataset.color || '#1e3a5f'
        }));
        const pvGrupos = document.getElementById('pv-grupos');
        const pvCols = document.getElementById('pv-cols');
        const pvPartidas = document.getElementById('pv-partidas');
        const pvMuestra = document.getElementById('pv-muestra');
        const pvTitulo = document.getElementById('pv-titulo');
        if (pvTitulo) pvTitulo.textContent = document.getElementById('nombre')?.value.trim() || 'MSR';
        if (pvGrupos) {
            pvGrupos.replaceChildren();
            const grupos = [];
            cols.forEach(c => {
                if (!c.g) return;
                const ult = grupos[grupos.length - 1];
                if (ult && ult.n === c.g) ult.span++;
                else grupos.push({ n: c.g, span: 1, c: c.c });
            });
            if (grupos.length) {
                grupos.forEach(g => pvGrupos.append(el('span', { class: 'msr-aj-pv-grupo', style: 'background:' + g.c + ';color:' + tinta(g.c), text: g.n })));
            } else {
                cols.slice(0, 6).forEach(c => pvGrupos.append(el('span', { class: 'msr-aj-pv-grupo', text: c.n })));
            }
        }
        if (pvCols) {
            pvCols.replaceChildren();
            cols.forEach(c => pvCols.append(el('span', { class: 'msr-aj-pv-col', style: 'background:' + c.c + ';color:' + tinta(c.c), text: c.n })));
        }
        const bloques = [...cont.children];
        const ids = [];
        if (pvPartidas) {
            pvPartidas.replaceChildren();
            bloques.forEach(b => {
                const titulo = b.querySelector('[data-rol="titulo"]').value.trim() || 'Partida sin título';
                const usar = b.querySelector('[data-rol="usar-color"]')?.checked;
                const color = usar ? (b.querySelector('[data-rol="color"]').value || '#3f3f3f') : '#3f3f3f';
                const seleccion = [...b.querySelectorAll('input[type="checkbox"][name*="[materiales]"]:checked')].map(x => x.value);
                seleccion.forEach(id => ids.push(id));
                pvPartidas.append(el('div', { class: 'msr-aj-pv-seccion', style: '--msr-aj-color:' + color }, [
                    el('span', { text: titulo }), el('small', { text: seleccion.length + ' materiales' })
                ]));
            });
            if (!bloques.length) pvPartidas.append(el('p', { class: 'text-muted text-sm', text: 'Todavía no hay partidas.' }));
        }
        if (pvMuestra) {
            pvMuestra.replaceChildren();
            const muestra = [];
            ids.forEach(id => { if (catalogoMap[id] && !muestra.some(m => m.id === catalogoMap[id].id)) muestra.push(catalogoMap[id]); });
            if (!muestra.length) pvMuestra.append(el('p', { class: 'text-muted text-sm', text: 'Marca materiales en una partida para verlos aquí.' }));
            else muestra.slice(0, 4).forEach(m => pvMuestra.append(el('div', { class: 'msr-aj-pv-fila' }, [
                el('span', { class: 'msr-aj-pv-desc', title: m.nombre, text: m.nombre }),
                el('span', { class: 'msr-aj-pv-sub', text: m.sub || '—' }),
                el('span', { class: 'msr-aj-pv-st', text: 'P' }),
                el('span', { class: 'msr-aj-pv-dias', text: '—' })
            ])));
        }
        const kCols = document.getElementById('pv-k-columnas');
        const kParts = document.getElementById('pv-k-partidas');
        const kMats = document.getElementById('pv-k-materiales');
        if (kCols) kCols.textContent = cols.length;
        if (kParts) kParts.textContent = bloques.length;
        if (kMats) kMats.textContent = new Set(ids).size;
        renderCuentas();
    };
    const renderCuentas = () => {
        const filasCols = [...lista.children].filter(li => li.querySelector('.col-on'));
        const cols = filasCols.filter(li => li.querySelector('.col-on').checked).length;
        const mats = new Set([...cont.querySelectorAll('input[type="checkbox"][name*="[materiales]"]:checked')].map(x => x.value)).size;
        const cCols = document.getElementById('msr-cuenta-columnas');
        const cParts = document.getElementById('msr-cuenta-partidas');
        const cMats = document.getElementById('msr-cuenta-materiales');
        const nParts = document.getElementById('msr-aj-partidas-n');
        const nMats = document.getElementById('msr-aj-materiales-n');
        const cCuenta = document.getElementById('msr-cols-cuenta');
        if (cCols) cCols.textContent = cols;
        if (cParts) cParts.textContent = cont.children.length;
        if (cMats) cMats.textContent = mats;
        if (nParts) nParts.textContent = cont.children.length;
        if (nMats) nMats.textContent = mats;
        if (cCuenta) {
            const ocultas = Math.max(0, filasCols.length - cols);
            cCuenta.textContent = (cols === 1 ? '1 visible' : cols + ' visibles') + ' · ' + (ocultas === 1 ? '1 oculta' : ocultas + ' ocultas');
        }
    };
    const actualizarFiltroBoton = () => {
        const b = document.getElementById('msr-cols-filtro');
        if (!b) return;
        b.classList.toggle('is-on', soloVisibles);
        b.innerHTML = soloVisibles
            ? '<i class="fa-regular fa-eye-slash" aria-hidden="true"></i> Mostrar todas'
            : '<i class="fa-regular fa-eye" aria-hidden="true"></i> Mostrar solo visibles';
    };
    const tinta = hex => {
        const h = (hex || '').replace('#', '');
        if (h.length !== 6) return '#fff';
        const l = (0.299 * parseInt(h.slice(0, 2), 16) + 0.587 * parseInt(h.slice(2, 4), 16) + 0.114 * parseInt(h.slice(4, 6), 16)) / 255;
        return l > 0.62 ? '#111' : '#fff';
    };

    // ---------- Inicialización ----------
    lista.replaceChildren();
    columnas.forEach(c => lista.append(fila(c)));
    renumerar();
    listaGrupos();
    renderGrupos();
    buscarCols?.addEventListener('input', aplicarFiltroColumnas);
    document.getElementById('msr-cols-filtro')?.addEventListener('click', () => {
        soloVisibles = !soloVisibles;
        actualizarFiltroBoton();
        aplicarFiltroColumnas();
    });
    actualizarFiltroBoton();
    aplicarFiltroColumnas();

    if (iniciales.length) {
        let abierto = false;
        iniciales.forEach((p, idx) => {
            const conMateriales = (p.materiales || []).length > 0;
            const abrir = !abierto && (conMateriales || idx === 0);
            if (abrir) abierto = true;
            agregarPartida(p, abrir);
        });
    } else agregarPartida({}, true);
    renumerarPartidas();
    renderPreview();

    document.getElementById('add-partida')?.addEventListener('click', () => {
        const b = agregarPartida({}, true);
        b.querySelector('[data-rol="titulo"]')?.focus();
        renumerarPartidas(); renderPreview(); marcarSucio();
    });

    document.getElementById('nombre')?.addEventListener('input', renderPreview);
    document.getElementById('msr-form')?.addEventListener('input', marcarSucio);
    document.getElementById('msr-form')?.addEventListener('change', marcarSucio);
    document.getElementById('msr-form')?.addEventListener('submit', () => {
        if (estado) { estado.textContent = 'Guardando…'; estado.classList.remove('is-dirty'); }
    });
})();
</script>
