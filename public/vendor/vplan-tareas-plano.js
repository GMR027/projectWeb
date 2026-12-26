/* Vplan, modo «Ver»: enlaza el plano con las tablas de tareas y registra punch, RFI, restricciones o fotos desde un punto.
 *
 * - Señalar un renglón enciende las marcas ligadas a esa tarea; tocar una marca enciende sus renglones.
 * - «Reportar» pide un punto del plano y abre la ficha (POST /api/vplan/punto).
 * Todo por delegación: la hoja se vuelve a dibujar cuando cambian los datos.
 */
(function () {
    'use strict';
    const enVer = () => (document.body.dataset.modoLienzo || 'ver') === 'ver';
    const hoja = () => document.getElementById('vp-sheet');
    const FILA = 'tr[data-actividad], tr[data-subactividad]';
    let fijo = null;   // nodos encendidos con un clic: siguen así hasta tocar otra cosa

    const nodosDeFila = tr => {
        if (tr.dataset.subactividad) return ['s' + tr.dataset.subactividad];
        const id = tr.dataset.actividad, sh = hoja();
        return ['a' + id].concat([...sh.querySelectorAll('tr[data-padre="' + id + '"]')].map(x => 's' + x.dataset.subactividad));
    };
    const zonasDe = nodos => [...hoja().querySelectorAll('.vp-zona')].filter(z => z.dataset.nodos.split(' ').some(n => nodos.includes(n)));
    /** La marca de una subactividad puede estar ligada solo a su actividad */
    const zonasDeFila = tr => { const z = zonasDe(nodosDeFila(tr)); return z.length || !tr.dataset.padre ? z : zonasDe(['a' + tr.dataset.padre]); };
    const filasDe = nodos => [...hoja().querySelectorAll(FILA)].filter(tr => nodos.includes(tr.dataset.subactividad ? 's' + tr.dataset.subactividad : 'a' + tr.dataset.actividad));

    function pintar(zonas, filas) {
        const sh = hoja(); if (!sh) return;
        sh.querySelectorAll('.vp-zona-on').forEach(z => z.classList.remove('vp-zona-on'));
        sh.querySelectorAll('.vp-fila-plano').forEach(t => t.classList.remove('vp-fila-plano'));
        zonas.forEach(z => z.classList.add('vp-zona-on'));
        filas.forEach(t => t.classList.add('vp-fila-plano'));
    }
    const deNodos = n => { const f = filasDe(n), z = zonasDe(n); pintar(z, z.length ? f : []); return { f, z }; };
    const restaurar = () => { if (!hoja()) return; if (fijo) deNodos(fijo); else pintar([], []); };

    document.addEventListener('pointerover', e => {
        if (e.pointerType === 'touch' || !enVer() || !e.target.closest) return;
        const sh = hoja(), tr = e.target.closest('#vp-sheet tr'), z = e.target.closest('.vp-zona');
        if (!sh) return;
        if (tr && tr.matches(FILA)) { const zs = zonasDeFila(tr); if (zs.length) return pintar(zs, [tr]); }
        if (z) return void deNodos(z.dataset.nodos.split(' '));
        if (sh.querySelector('.vp-zona-on, .vp-fila-plano')) restaurar();
    });
    document.addEventListener('click', e => {
        if (!enVer() || !e.target.closest || eligiendo || !hoja()) return;
        const z = e.target.closest('.vp-zona'), tr = e.target.closest('#vp-sheet tr');
        if (z) {
            fijo = z.dataset.nodos.split(' ');
            const { f } = deNodos(fijo);
            if (f[0]) f[0].scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
            return;
        }
        if (tr && tr.matches(FILA)) {
            const zs = zonasDeFila(tr);
            fijo = zs.length ? nodosDeFila(tr) : null;
            return zs.length ? pintar(zs, [tr]) : restaurar();
        }
        if (fijo && !e.target.closest('.hi')) { fijo = null; restaurar(); }
    });
    document.addEventListener('vp:hoja', restaurar);
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !eligiendo && fijo) { fijo = null; restaurar(); } });

    const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const opcs = (l, sel) => l.map(x => '<option value="' + esc(x[0]) + '"' + (String(x[0]) === String(sel) ? ' selected' : '') + '>' + esc(x[1]) + '</option>').join('');

    // ================== Elegir un punto del plano ==================
    let eligiendo = null, aviso = null;   // eligiendo: { ok(plano, x, y, actividad), fin() }
    function terminar(cancelado) {
        const p = eligiendo;
        eligiendo = null;
        document.body.classList.remove('vp-eligiendo-punto');
        if (p) p.fin(cancelado === true);
        if (aviso) { aviso.remove(); aviso = null; }
    }
    /** Pide tocar un lugar de cualquiera de los planos. `fin(cancelado)` se llama siempre, antes de `ok` */
    async function elegir(ok, fin) {
        if (eligiendo) return terminar(true);
        if (!enVer() && window.LienzoModos && (await window.LienzoModos.ir('ver')) === false) { fin(true); return; }
        const plano = document.querySelector('#vp-sheet .vp-plano-ajuste');
        if (!plano) { if (window.avisoModal) window.avisoModal('Falta el plano', 'Esta lámina no muestra ningún plano donde señalar.'); fin(true); return; }
        eligiendo = { ok, fin };
        document.body.classList.add('vp-eligiendo-punto');
        aviso = document.createElement('div');
        aviso.className = 'vp-punto-aviso no-print'; aviso.setAttribute('role', 'status');
        aviso.innerHTML = '<span>Toca el lugar en el plano</span><button type="button">Cancelar</button>';
        aviso.querySelector('button').addEventListener('click', () => terminar(true));
        if (window.CapaSuperior) window.CapaSuperior.adoptar(aviso); else document.body.appendChild(aviso);
        const r = plano.getBoundingClientRect();
        if (r.bottom < 0 || r.top > innerHeight) plano.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    window.VplanPunto = { elegir };
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && eligiendo) terminar(true); });
    document.addEventListener('click', e => {
        if (!eligiendo || !e.target.closest) return;
        const p = e.target.closest('.vp-plano-ajuste');
        if (!p) return;
        e.preventDefault(); e.stopImmediatePropagation();
        const r = p.getBoundingClientRect(), x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
        // Si el punto cae sobre una marca ligada a una actividad, esa actividad se propone
        document.body.classList.remove('vp-eligiendo-punto');
        const bajo = document.elementsFromPoint(e.clientX, e.clientY).map(el => el.closest && el.closest('.vp-zona')).find(Boolean);
        const act = bajo ? (bajo.dataset.nodos.split(' ').find(n => n[0] === 'a') || '').slice(1) : '';
        const { ok } = eligiendo;
        terminar();
        ok(+p.dataset.plano || 0, x, y, act);
    }, true);

    // ================== Reportar desde un punto ==================
    const C = window.VP_PUNTO, boton = document.getElementById('vp-punto-btn');
    if (!C || !boton) return;
    boton.addEventListener('click', () => {
        if (!eligiendo) boton.setAttribute('aria-pressed', 'true');
        elegir(ficha, () => boton.setAttribute('aria-pressed', 'false'));
    });

    function ficha(plano, x, y, act) {
        const f = document.createElement('form');
        f.className = 'vp-punto-form'; f.noValidate = true;
        f.innerHTML = '<div class="vp-punto-tipos" role="group" aria-label="Qué registrar">' + C.tipos.map(t => '<button type="button" data-t="' + t[0] + '" aria-pressed="false"><i class="fa-solid ' + t[2] + '" aria-hidden="true"></i>' + esc(t[1]) + '</button>').join('') + '</div>' +
            '<label data-de="restriccion">Tipo de restricción<select name="tipo_id">' + opcs(C.restricciones) + '</select></label>' +
            '<label><span data-ttl></span><input type="text" name="texto" maxlength="200" autocomplete="off"></label>' +
            '<label data-de="punch rfi restriccion">Detalle (opcional)<textarea name="detalle" rows="2" maxlength="2000"></textarea></label>' +
            '<label><span data-act></span><select name="actividad_id"><option value="">— Sin actividad —</option>' + (C.actividades.length ? '<optgroup label="En esta lámina">' + opcs(C.actividades, act) + '</optgroup>' : '') + (C.otras.length ? '<optgroup label="Otras del proyecto">' + opcs(C.otras, act) + '</optgroup>' : '') + '</select></label>' +
            '<label data-de="punch evidencia">Foto<input type="file" name="foto" accept="image/*"></label>' +
            '<div class="vp-punto-fila" data-de="punch rfi restriccion"><label data-de="punch rfi"><span data-sev></span><select name="severidad">' + opcs(Object.entries(C.severidades), 'media') + '</select></label>' +
            '<label data-de="punch rfi restriccion">Fecha límite<input type="date" name="fecha_limite"></label></div>' +
            '<label data-de="punch rfi restriccion">Responsable<input type="text" name="responsable" maxlength="150" autocomplete="off"></label>' +
            '<p class="text-sm text-muted" data-de="restriccion">Las de material, contrato, clima y similares piden más datos: regístralas en Restricciones.</p>' +
            '<p class="vp-punto-error" role="alert" hidden></p><button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Guardar</button>';
        let tipo = '';
        const err = f.querySelector('.vp-punto-error'), enviar = f.querySelector('[type=submit]');
        const elegir = t => {
            tipo = t;
            f.querySelectorAll('[data-t]').forEach(b => b.setAttribute('aria-pressed', b.dataset.t === t ? 'true' : 'false'));
            f.querySelectorAll('[data-de]').forEach(el => { el.hidden = !el.dataset.de.split(' ').includes(t); });
            f.querySelector('[data-ttl]').textContent = { punch: '¿Qué falta corregir?', rfi: 'Asunto', restriccion: '¿Qué detiene el trabajo?', evidencia: 'Descripción (opcional)' }[t];
            f.querySelector('[data-act]').textContent = t === 'restriccion' || t === 'evidencia' ? 'Actividad' : 'Actividad (opcional)';
            f.querySelector('[data-sev]').textContent = t === 'rfi' ? 'Prioridad' : 'Severidad';
            err.hidden = true;
        };
        f.querySelectorAll('[data-t]').forEach(b => b.addEventListener('click', () => elegir(b.dataset.t)));
        elegir(C.tipos[0][0]);
        const caja = window.HojaInferior.crear('vp-punto');
        f.addEventListener('submit', async e => {
            e.preventDefault();
            if (enviar.disabled) return;   // un doble toque no registra dos veces
            const fd = new FormData(f);
            [['proyecto', C.proyecto], ['id', C.lamina], ['plano', plano], ['x', x], ['y', y], ['tipo', tipo]].forEach(([k, v]) => fd.set(k, v));
            if (f.querySelector('[data-de="punch evidencia"]').hidden) fd.delete('foto');
            enviar.disabled = true; err.hidden = true;
            let d;
            try { d = await (await fetch('/api/vplan/punto', { method: 'POST', body: fd })).json(); }
            catch (_) { d = { error: 'No se pudo confirmar el guardado. Revisa la conexión y mira si ya aparece en el plano antes de repetir.' }; }
            enviar.disabled = false;
            if (!d.success) { err.textContent = d.error || 'No se pudo guardar.'; err.hidden = false; return; }
            // El editor de marcas ya está cargado en la página: recibe la marca para no guardar encima un dibujo sin ella
            if (d.marca && window.__vplan && window.__vplan.agregarExterna && plano === C.planoEditor) window.__vplan.agregarExterna(d.marca, d.vivo, d.version);
            caja.cerrar();
            if (window.TABLAS_VIVO) await window.TABLAS_VIVO.refrescar();
            if (d.aviso && window.avisoModal) window.avisoModal('Se guardó', d.aviso);
        });
        caja.abrir({ titulo: 'Reportar en el plano', nodo: f, posicion: 'completa' });
    }
})();
