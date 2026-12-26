/* Notas de una lámina de Vplan o de un gráfico de View360: lista, modal para crear/editar y borrado.
   window.Notas.iniciar({ campo: 'lamina' | 'grafico', id, puedeEditar, notas, urlGuardar, urlEliminar, urlEstado }).
   Con urlEstado (Vplan) las notas llevan estado, responsable, fecha límite y punto en el plano. El modal viene de views/templates/_notas-modal.php */
(function () {
    'use strict';
    const esc = t => String(t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const post = (url, datos) => fetch(url, { method: 'POST', body: new URLSearchParams(datos) }).then(r => r.json());

    function iniciar({ campo, id, puedeEditar, notas, urlGuardar, urlEliminar, urlEstado }) {
        const lista = document.getElementById('vp-notas-lista'), vacio = document.getElementById('vp-notas-vacio');
        const ETQ = { pendiente: 'Pendiente', resuelta: 'Resuelta' };
        const seguimiento = n => !urlEstado || !n.estado ? '' : '<div class="vp-nota-datos">' +
            (ETQ[n.estado] ? '<span class="vp-nota-chip vp-nota-' + (n.vencida ? 'vencida' : n.estado) + '">' + (n.vencida ? 'Vencida' : ETQ[n.estado]) + '</span>' : '') +
            (n.limite_txt ? '<span><i class="fa-regular fa-calendar-check"></i> ' + esc(n.limite_txt) + '</span>' : '') +
            (n.responsable ? '<span><i class="fa-solid fa-user"></i> ' + esc(n.responsable) + '</span>' : '') +
            (n.autor ? '<span>Escrita por ' + esc(n.autor) + '</span>' : '') +
            (n.punto ? '<button type="button" class="vp-nota-ir" data-nota="ir"><i class="fa-solid fa-location-dot"></i> Ver en el plano</button>' : '') + '</div>';
        // Los pines viven sobre la hoja, que se vuelve a dibujar cuando cambian los datos: se ponen otra vez en «vp:hoja»
        const pines = () => {
            if (!urlEstado) return;
            document.querySelectorAll('.vp-nota-pin').forEach(p => p.remove());
            notas.forEach((n, i) => {
                const plano = n.punto && n.estado !== 'resuelta' && document.querySelector('#vp-sheet .vp-plano-ajuste[data-plano="' + n.punto.plano + '"]');
                if (!plano) return;
                const p = document.createElement('button');
                p.type = 'button'; p.className = 'vp-nota-pin no-print' + (n.vencida ? ' vp-nota-vencida' : ''); p.dataset.id = n.id;
                p.style.left = n.punto.x * 100 + '%'; p.style.top = n.punto.y * 100 + '%';
                p.title = n.descripcion.slice(0, 160); p.setAttribute('aria-label', 'Nota: ' + n.descripcion.slice(0, 80));
                p.innerHTML = '<i class="fa-solid fa-note-sticky"></i>';
                plano.appendChild(p);
            });
        };
        const enfocar = (el, clase) => { if (!el) return; el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' }); el.classList.add(clase); setTimeout(() => el.classList.remove(clase), 2600); };
        const irANota = n => enfocar(lista.querySelector('.vp-nota[data-id="' + n + '"]'), 'vp-nota-foco');
        if (urlEstado) {
            document.addEventListener('vp:hoja', pines);
            document.addEventListener('click', e => { const p = e.target.closest && e.target.closest('.vp-nota-pin'); if (p) { e.stopPropagation(); irANota(p.dataset.id); } });
            lista.addEventListener('click', e => {
                if (!e.target.closest('[data-nota="ir"]')) return;
                const pin = document.querySelector('.vp-nota-pin[data-id="' + e.target.closest('.vp-nota').dataset.id + '"]');
                if (pin) enfocar(pin, 'vp-nota-foco'); else window.avisoModal('No está a la vista', 'La nota ya se resolvió o la lámina ya no muestra ese plano.');
            });
        }
        const pintar = () => {
            vacio.hidden = notas.length > 0;
            lista.innerHTML = notas.map(n =>
                '<li class="vp-nota" data-id="' + n.id + '">' +
                '<div class="vp-nota-cab"><span class="vp-nota-fecha-txt"><i class="fa-regular fa-calendar"></i> ' + esc(n.fecha) + '</span>' +
                (puedeEditar ? '<span class="vp-nota-acc">' + (urlEstado && ETQ[n.estado] ? '<button type="button" class="btn btn-sm btn-ghost" data-nota="estado"><i class="fa-solid ' + (n.estado === 'resuelta' ? 'fa-rotate-left"></i> Reabrir' : 'fa-check"></i> Resolver') + '</button>' : '') + '<button type="button" class="btn btn-sm btn-ghost" data-nota="editar"><i class="fa-solid fa-pen"></i> Editar</button>' +
                    '<button type="button" class="btn btn-sm btn-danger" data-nota="borrar"><i class="fa-solid fa-trash-can"></i> Borrar</button></span>' : '') +
                '</div><p class="vp-nota-texto">' + esc(n.descripcion) + '</p>' + seguimiento(n) + '</li>'
            ).join('');
            pines();
        };
        pintar();
        const pedida = urlEstado && new URLSearchParams(location.search).get('nota');   // desde Seguimiento
        if (pedida) setTimeout(() => irANota(parseInt(pedida, 10) || 0), 400);
        if (!puedeEditar) return;

        const modal = document.getElementById('vp-nota-modal'), form = document.getElementById('vp-nota-form');
        const area = document.getElementById('vp-nota-descripcion'), err = document.getElementById('vp-nota-error');
        const btnGuardar = document.getElementById('vp-nota-guardar');
        const g = k => document.getElementById('vp-nota-' + k), conSeg = !!(urlEstado && g('estado'));
        let editando = null, punto = null;
        const mostrar = v => { modal.classList.toggle('abierto', v); modal.setAttribute('aria-hidden', v ? 'false' : 'true'); };
        const pintarPunto = () => { g('punto').querySelector('span').textContent = punto ? 'Cambiar el lugar en el plano' : 'Señalar en el plano'; g('sin-punto').hidden = !punto; };
        if (conSeg) {
            g('punto').hidden = !window.VplanPunto && !document.querySelector('#vp-sheet .vp-plano-ajuste');
            // La ficha se esconde mientras se toca el plano y vuelve con lo que ya estaba escrito
            g('punto').addEventListener('click', () => { if (!window.VplanPunto) return; mostrar(false); window.VplanPunto.elegir((plano, x, y) => { punto = { plano, x, y }; pintarPunto(); }, () => mostrar(true)); });
            g('sin-punto').addEventListener('click', () => { punto = null; pintarPunto(); });
            g('limite').addEventListener('change', () => { if (g('limite').value && g('estado').value === 'nota') g('estado').value = 'pendiente'; });
        }
        const abrirModal = nota => {
            editando = nota || null;
            if (conSeg) { g('estado').value = nota ? nota.estado : 'nota'; g('resp').value = nota ? nota.responsable : ''; g('limite').value = nota ? nota.limite : ''; punto = nota ? nota.punto : null; pintarPunto(); }
            document.getElementById('vp-nota-titulo').textContent = nota ? 'Editar nota' : 'Crear nota';
            const hoy = new Date(), p = n => String(n).padStart(2, '0');
            document.getElementById('vp-nota-fecha').textContent = nota ? nota.fecha : p(hoy.getDate()) + '/' + p(hoy.getMonth() + 1) + '/' + hoy.getFullYear();
            document.getElementById('vp-nota-auto').hidden = !!nota;
            area.value = nota ? nota.descripcion : '';
            err.hidden = true;
            mostrar(true);
            area.focus();
        };
        const cerrarModal = () => { mostrar(false); editando = null; };
        document.getElementById('vp-nota-nueva').addEventListener('click', () => abrirModal());
        document.getElementById('vp-nota-cancelar').addEventListener('click', cerrarModal);
        modal.addEventListener('click', e => { if (e.target === modal) cerrarModal(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal.classList.contains('abierto')) cerrarModal(); });

        form.addEventListener('submit', async e => {
            e.preventDefault();
            if (!area.value.trim()) { err.textContent = 'La descripción es obligatoria'; err.hidden = false; return; }
            btnGuardar.disabled = true;
            try {
                const datos = { [campo]: id, descripcion: area.value };
                if (editando) datos.id = editando.id;
                if (conSeg) Object.assign(datos, { estado: g('estado').value, responsable: g('resp').value, fecha_limite: g('limite').value }, punto ? { plano_id: punto.plano, punto_x: punto.x, punto_y: punto.y } : {});
                const d = await post(urlGuardar, datos);
                if (!d.success) { err.textContent = d.error || 'No se pudo guardar'; err.hidden = false; return; }
                if (editando) notas[notas.findIndex(n => n.id === editando.id)] = d.nota; else notas.unshift(d.nota);
                pintar(); cerrarModal();
            } catch (_) { err.textContent = 'Error de conexión'; err.hidden = false; }
            finally { btnGuardar.disabled = false; }
        });

        lista.addEventListener('click', async e => {
            const b = e.target.closest('[data-nota]');
            if (!b) return;
            const nota = notas.find(n => n.id === +b.closest('.vp-nota').dataset.id);
            if (!nota) return;
            if (b.dataset.nota === 'ir') return;
            if (b.dataset.nota === 'editar') return abrirModal(nota);
            if (b.dataset.nota === 'estado') {
                b.disabled = true;
                const r = await post(urlEstado, { [campo]: id, id: nota.id, estado: nota.estado === 'resuelta' ? 'pendiente' : 'resuelta' }).catch(() => ({}));
                b.disabled = false;
                if (r.success) { notas[notas.indexOf(nota)] = r.nota; pintar(); } else window.avisoModal('No se pudo guardar', r.error || 'Revisa la conexión e inténtalo otra vez.');
                return;
            }
            const ok = await window.confirmarModal({ titulo: '¿Borrar esta nota?', mensaje: 'Esta acción no se puede deshacer.', aceptar: 'Sí, borrar', iconoBoton: 'fa-trash-can' });
            if (!ok) return;
            const d = await post(urlEliminar, { [campo]: id, id: nota.id });
            if (d.success) { notas.splice(notas.indexOf(nota), 1); pintar(); }
        });
    }

    window.Notas = { iniciar };
})();
