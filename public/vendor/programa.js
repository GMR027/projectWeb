/* Programa de obra — interacciones de la vista (sin frameworks) */
(function () {
    'use strict';

    const PRG = window.PRG || {};
    const $ = (sel, ctx) => (ctx || document).querySelector(sel);
    const $$ = (sel, ctx) => Array.from((ctx || document).querySelectorAll(sel));
    const hoyISO = () => {
        const d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    };
    const sumarDias = (fecha, dias) => {
        if (!fecha) return '';
        const d = new Date(fecha + 'T12:00:00');
        d.setDate(d.getDate() + dias);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    };
    const diferenciaDias = (a, b) => {
        if (!a || !b) return 0;
        return Math.round((new Date(b + 'T12:00:00') - new Date(a + 'T12:00:00')) / 86400000) + 1;
    };
    const guardarFlash = (texto) => {
        try { sessionStorage.setItem('prg-toast', texto); } catch (e) {}
    };
    const leerFlash = () => {
        try {
            const t = sessionStorage.getItem('prg-toast');
            if (t) sessionStorage.removeItem('prg-toast');
            return t;
        } catch (e) { return ''; }
    };
    const toast = (texto, tono) => {
        if (!texto) return;
        const el = document.createElement('div');
        el.className = 'prg-toast' + (tono === 'error' ? ' prg-toast-error' : '');
        el.setAttribute('role', 'status');
        el.innerHTML = '<i class="fa-solid ' + (tono === 'error' ? 'fa-triangle-exclamation' : 'fa-circle-check') + '"></i><span></span>';
        el.querySelector('span').textContent = texto;
        document.body.appendChild(el);
        requestAnimationFrame(() => el.classList.add('visible'));
        setTimeout(() => {
            el.classList.remove('visible');
            setTimeout(() => el.remove(), 250);
        }, 2800);
    };
    window.prgToast = toast;

    // ============ CONTEXTO: VOLVER A LA MISMA FILA, CAMPO Y POSICIÓN ============
    const contexto = (function () {
        const CLAVE = 'po_prg_ctx_' + (PRG.proyecto || '0');
        const VIGENCIA = 10 * 60 * 1000;
        const esMovil = () => !!(window.matchMedia && window.matchMedia('(max-width: 48rem)').matches);
        const urlActual = () => location.pathname + location.search + location.hash;
        const urlCon = (foco, cambio) => {
            const u = new URL(location.href);
            if (foco) u.searchParams.set('foco', foco); else u.searchParams.delete('foco');
            if (cambio) u.searchParams.set('cambio', cambio); else u.searchParams.delete('cambio');
            u.searchParams.delete('editado');
            u.searchParams.delete('creado');
            u.searchParams.delete('eliminado');
            return u.pathname + u.search + u.hash;
        };
        const guardar = (datos = {}) => {
            const tabla = document.querySelector('.prg-tabla-scroll');
            const gantt = document.getElementById('prg-gantt-scroll');
            const d = {
                proyecto: Number(PRG.proyecto || 0),
                ts: Date.now(),
                path: location.pathname,
                scrollY: window.scrollY || window.pageYOffset || 0,
                tablaTop: tabla ? tabla.scrollTop : 0,
                tablaLeft: tabla ? tabla.scrollLeft : 0,
                ganttTop: gantt ? gantt.scrollTop : 0,
                ganttLeft: gantt ? gantt.scrollLeft : 0,
                foco: '',
                campo: null,
                ...datos
            };
            try { sessionStorage.setItem(CLAVE, JSON.stringify(d)); } catch (e) {}
            return d;
        };
        const recargar = (datos = {}) => {
            const d = guardar(datos);
            if (d.flash) guardarFlash(d.flash);
            let destino = urlCon(d.foco, datos.cambio || '');
            // El respaldo también aplica el cambio de vista que pedía el destino (sub=1…).
            if (datos.params) {
                const u = new URL(destino, location.origin);
                Object.entries(datos.params).forEach(([k, v]) => { if (v === null || v === '') u.searchParams.delete(k); else u.searchParams.set(k, v); });
                destino = u.pathname + u.search + u.hash;
            }
            if (destino === urlActual()) location.reload();
            else location.href = destino;
        };
        // Conserva los parámetros de la página (q, vista, filtros, sub…) y aplica
        // los del destino del modal (proyecto, foco, editado/creado).
        const fusionar = (destino) => {
            try {
                const u = new URL(destino, location.origin);
                const q = new URLSearchParams(location.search);
                ['foco', 'cambio', 'editado', 'creado', 'eliminado', 'nueva', 'modal'].forEach((k) => q.delete(k));
                u.searchParams.forEach((v, k) => q.set(k, v));
                return u.pathname + (q.toString() ? '?' + q.toString() : '') + (u.hash || '');
            } catch (e) { return destino; }
        };
        const selectorCampo = (campo) => {
            if (!campo || !campo.tipo) return '';
            const id = Number(campo.id || 0);
            if (!id) return '';
            if (campo.sub) {
                if (campo.tipo === 'progreso') return '.input-progreso-sub[data-subactividad-id="' + id + '"]';
                if (campo.tipo === 'prioridad') return '.prg-prio-select[data-subactividad-id="' + id + '"]';
                return '.input-fecha-sub[data-subactividad-id="' + id + '"][data-tipo="' + campo.tipo + '"]';
            }
            switch (campo.tipo) {
                case 'duracion': return '.input-duracion[data-actividad-id="' + id + '"]';
                case 'prioridad': return '.prg-prio-select[data-actividad-id="' + id + '"]';
                case 'inicio':
                case 'fin': return '.input-fecha[data-actividad-id="' + id + '"][data-tipo="' + campo.tipo + '"]:not([data-subactividad-id])';
                case 'progreso': return '.input-progreso[data-actividad-id="' + id + '"]:not([data-subactividad-id])';
                case 'campo': return '.prg-campo[data-actividad-id="' + id + '"][data-campo="' + String(campo.k || '') + '"]';
                case 'dep': return '.prg-dep[data-actividad-id="' + id + '"][data-lado="' + String(campo.lado || '') + '"]';
            }
            return '';
        };
        const enfocar = (campo) => {
            if (!campo || esMovil()) return;
            const el = document.querySelector(selectorCampo(campo));
            if (!el || el.disabled || el.offsetParent === null) return;
            try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
            if (el.tagName === 'INPUT' && ['number', 'text', 'search'].includes(el.type)) {
                try { el.select(); } catch (e) {}
            }
        };
        const marcar = (foco) => {
            if (!foco) return null;
            const fila = document.getElementById('fila-' + foco);
            if (fila) fila.classList.add('fila-foco');
            $$('[data-nodo="' + foco + '"], [data-fila="' + foco + '"]').forEach((el) => el.classList.add('prg-gantt-foco'));
            return fila;
        };
        const irAFila = (foco, suave) => {
            if (!foco) return false;
            const fila = document.getElementById('fila-' + foco);
            if (fila) {
                if (fila.dataset.partidaId && typeof window.prgExpandirPartida === 'function') window.prgExpandirPartida(fila.dataset.partidaId);
                const wrap = fila.closest('.prg-tabla-scroll');
                if (wrap) {
                    const r = fila.getBoundingClientRect();
                    const w = wrap.getBoundingClientRect();
                    if (r.top < w.top || r.bottom > w.bottom) {
                        if (wrap.scrollHeight > wrap.clientHeight + 4) {
                            wrap.scrollTo({ top: wrap.scrollTop + (r.top - w.top) - (w.height - r.height) / 2, behavior: suave ? 'smooth' : 'auto' });
                        } else {
                            fila.scrollIntoView({ block: 'center', behavior: suave ? 'smooth' : 'auto' });
                        }
                    }
                }
                fila.classList.add('fila-foco');
                return true;
            }
            const gantt = document.getElementById('prg-gantt-scroll');
            const barra = gantt ? gantt.querySelector('.prg-gantt-barra[data-nodo="' + foco + '"]') : null;
            if (gantt && barra) {
                gantt.scrollTo({
                    left: Math.max(0, barra.offsetLeft - gantt.clientWidth / 2 + barra.offsetWidth / 2),
                    top: Math.max(0, barra.offsetTop - gantt.clientHeight / 2 + barra.offsetHeight / 2),
                    behavior: suave ? 'smooth' : 'auto'
                });
                marcar(foco);
                return true;
            }
            return false;
        };
        const restaurarScroll = (d) => {
            if (typeof d.scrollY === 'number') window.scrollTo(0, d.scrollY);
            const tabla = document.querySelector('.prg-tabla-scroll');
            if (tabla) {
                if (typeof d.tablaTop === 'number') tabla.scrollTop = d.tablaTop;
                if (typeof d.tablaLeft === 'number') tabla.scrollLeft = d.tablaLeft;
            }
            const gantt = document.getElementById('prg-gantt-scroll');
            if (gantt) {
                if (typeof d.ganttTop === 'number') gantt.scrollTop = d.ganttTop;
                if (typeof d.ganttLeft === 'number') gantt.scrollLeft = d.ganttLeft;
            }
        };
        const restaurar = () => {
            let d = null;
            let habia = false;
            try {
                const raw = sessionStorage.getItem(CLAVE);
                if (raw) { d = JSON.parse(raw); sessionStorage.removeItem(CLAVE); habia = !!d; }
            } catch (e) { d = null; }
            const q = new URLSearchParams(location.search);
            const focoUrl = (q.get('foco') || '').trim();
            if (d && (Number(d.proyecto) !== Number(PRG.proyecto || 0) || d.path !== location.pathname || Date.now() - Number(d.ts || 0) > VIGENCIA)) {
                d = null;
                habia = false;
            }
            const foco = /^[asp]\d+$/.test(focoUrl) ? focoUrl : (d && /^[asp]\d+$/.test(d.foco || '') ? d.foco : '');
            if (!foco && !d) return;
            if (!d) d = {};
            const arrancar = () => {
                const fila = document.getElementById('fila-' + foco);
                if (fila && fila.dataset.partidaId && typeof window.prgExpandirPartida === 'function') {
                    window.prgExpandirPartida(fila.dataset.partidaId);
                }
                restaurarScroll(d);
                marcar(foco);
                if (d.campo) enfocar(d.campo);
                if (foco && !fila && !habia) {
                    // Vista Gantt sin memoria de scroll: centrar la barra resaltada.
                    if (document.querySelector('.prg-gantt-barra[data-nodo="' + foco + '"]')) irAFila(foco, false);
                } else if (foco && !habia) {
                    // Llegada directa con ?foco=… sin memoria de scroll: ir a la fila.
                    irAFila(foco, true);
                }
            };
            requestAnimationFrame(() => requestAnimationFrame(arrancar));
            if (q.has('foco') || q.has('cambio')) {
                q.delete('foco');
                q.delete('cambio');
                const u = new URL(location.href);
                u.search = q.toString();
                history.replaceState(null, '', u);
            }
        };
        return { guardar, recargar, fusionar, restaurar, irAFila, marcar, enfocar };
    })();
    window.prgContexto = contexto;

    // Acciones de la barra «Estás en…». Delegadas: la barra se reemplaza al refrescar.
    document.addEventListener('click', (e) => {
        const ir = e.target.closest('[data-prg-contexto-ir]');
        if (ir) {
            const barra = ir.closest('#prg-contexto');
            const foco = barra ? barra.dataset.foco : '';
            if (foco) contexto.irAFila(foco, true);
            return;
        }
        const cerrar = e.target.closest('[data-prg-contexto-cerrar]');
        if (!cerrar) return;
        const barra = cerrar.closest('#prg-contexto');
        if (barra) barra.remove();
        $$('.fila-foco').forEach((el) => el.classList.remove('fila-foco'));
        $$('.prg-gantt-foco').forEach((el) => el.classList.remove('prg-gantt-foco'));
    });

    contexto.restaurar();

    // ============ REFRESCO SIN RECARGAR (FRAGMENTOS DEL SERVIDOR) ============
    // Sustituye hero, barra, filas de la tabla y rejilla del Gantt con el HTML que
    // devuelve /api/programa/estado, conservando scroll, foco y filtros. Si algo
    // falla, cae al comportamiento anterior (recarga con memoria de posición).
    let refrescoSeq = 0;
    const prgRefrescar = (opts = {}) => {
        const seq = ++refrescoSeq;
        // Se mide al momento de sustituir el DOM, no al lanzar la petición: si el
        // usuario se desplaza mientras llega la respuesta, no se le devuelve atrás.
        const capturarScroll = () => {
            const d = { y: window.scrollY || window.pageYOffset || 0, tabla: null, gantt: null };
            const tabla = document.querySelector('.prg-tabla-scroll');
            if (tabla) d.tabla = { top: tabla.scrollTop, left: tabla.scrollLeft };
            const gantt = document.getElementById('prg-gantt-scroll');
            if (gantt) d.gantt = { top: gantt.scrollTop, left: gantt.scrollLeft };
            return d;
        };

        const q = new URLSearchParams(location.search);
        ['foco', 'cambio', 'editado', 'creado', 'eliminado', 'nueva', 'modal'].forEach((k) => q.delete(k));
        if (PRG.proyecto) q.set('proyecto', PRG.proyecto);
        // Parámetros de visualización que traía el destino del modal (p. ej. sub=1).
        if (opts.params) Object.entries(opts.params).forEach(([k, v]) => { if (v === null || v === '') q.delete(k); else q.set(k, v); });
        if (opts.foco) q.set('foco', opts.foco);
        if (opts.cambio) q.set('cambio', opts.cambio);
        const url = '/api/programa/estado' + (q.toString() ? '?' + q.toString() : '');

        return fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
            .then((r) => r.json().then((j) => ({ ok: r.ok, j })))
            .then(({ ok, j }) => {
                if (seq !== refrescoSeq) return;
                if (!ok || !j || !j.success) throw new Error((j && j.error) || 'No se pudo actualizar la vista');
                const doc = new DOMParser().parseFromString(
                    (j.html.hero || '') + (j.html.barra || '') + (j.html.tabla || '') + (j.html.gantt || ''),
                    'text/html'
                );
                const scroll = capturarScroll();
                // Estado de la barra que el usuario pudo dejar a medias (búsqueda escrita
                // sin aplicar y panel de filtros abierto): se conserva al reemplazarla.
                const filtrosViejos = document.querySelector('.prg-filtros-detalles');
                const filtrosAbiertos = !!(filtrosViejos && filtrosViejos.open);
                const buscaVieja = document.getElementById('prg-q');
                const buscaValor = buscaVieja ? buscaVieja.value : null;

                // Hero y barra (incluye «Estás en…»)
                const heroNuevo = doc.querySelector('#prg-hero');
                const hero = document.getElementById('prg-hero');
                if (hero && heroNuevo) hero.innerHTML = heroNuevo.innerHTML;
                const barraNueva = doc.querySelector('#prg-barra');
                const barra = document.getElementById('prg-barra');
                if (barra && barraNueva) barra.innerHTML = barraNueva.innerHTML;
                const filtrosNuevos = document.querySelector('.prg-filtros-detalles');
                if (filtrosNuevos && filtrosAbiertos) filtrosNuevos.open = true;
                const buscaNueva = document.getElementById('prg-q');
                if (buscaNueva && buscaValor !== null && buscaNueva.value !== buscaValor) buscaNueva.value = buscaValor;

                // Tabla: se conserva <table> (y sus listeners) y se cambian sus filas
                const tbodyNuevo = doc.querySelector('#prg-tabla tbody');
                const tbody = document.querySelector('#prg-tabla tbody');
                if (tbody && tbodyNuevo) tbody.innerHTML = tbodyNuevo.innerHTML;
                if (j.huella) {
                    const tHuella = document.getElementById('prg-tabla');
                    if (tHuella && tHuella.hasAttribute('data-huella')) tHuella.dataset.huella = j.huella;
                }
                const resumenNuevo = doc.querySelector('#prg-tabla-resumen');
                const resumen = document.getElementById('prg-tabla-resumen');
                if (resumen && resumenNuevo) resumen.innerHTML = resumenNuevo.innerHTML;
                const masNuevo = doc.querySelector('#prg-mas');
                const mas = document.getElementById('prg-mas');
                if (masNuevo && mas) mas.replaceWith(masNuevo);
                else if (masNuevo && !mas) {
                    const card = document.querySelector('.prg-tabla-card');
                    if (card) card.insertAdjacentElement('afterend', masNuevo);
                } else if (!masNuevo && mas) mas.remove();

                // Gantt: rejilla nueva sobre el mismo elemento (conserva sus listeners)
                const gridNuevo = doc.querySelector('#prg-gantt-grid');
                const grid = document.getElementById('prg-gantt-grid');
                if (grid && gridNuevo) {
                    grid.innerHTML = gridNuevo.innerHTML;
                    grid.setAttribute('style', gridNuevo.getAttribute('style') || '');
                    grid.dataset.hoy = gridNuevo.dataset.hoy || '';
                }

                if (window.PRG) {
                    window.PRG.depFlechas = j.depFlechas || [];
                    window.PRG.hoyCol = j.hoyCol || 0;
                }
                if (typeof window.prgAplicarColapso === 'function') window.prgAplicarColapso();
                if (typeof window.prgSeleccionRefrescar === 'function') window.prgSeleccionRefrescar();
                if (typeof window.prgGanttRefrescar === 'function') window.prgGanttRefrescar();

                // Scroll y foco
                window.scrollTo(0, scroll.y);
                const tablaAhora = document.querySelector('.prg-tabla-scroll');
                if (tablaAhora && scroll.tabla) { tablaAhora.scrollTop = scroll.tabla.top; tablaAhora.scrollLeft = scroll.tabla.left; }
                const ganttAhora = document.getElementById('prg-gantt-scroll');
                if (ganttAhora && scroll.gantt) { ganttAhora.scrollTop = scroll.gantt.top; ganttAhora.scrollLeft = scroll.gantt.left; }
                if (opts.foco) contexto.irAFila(opts.foco, false);
                if (opts.campo) contexto.enfocar(opts.campo);

                // La URL vuelve a quedar limpia (sin foco/cambio de la petición)
                const u = new URL(location.href);
                ['foco', 'cambio', 'editado', 'creado', 'eliminado', 'nueva', 'modal'].forEach((k) => u.searchParams.delete(k));
                if (opts.params) Object.entries(opts.params).forEach(([k, v]) => { if (v === null || v === '') u.searchParams.delete(k); else u.searchParams.set(k, v); });
                history.replaceState(null, '', u);

                if (opts.flash) toast(opts.flash);
            })
            .catch((err) => {
                if (seq !== refrescoSeq) return;
                // Respaldo: recarga normal con memoria de fila y scroll.
                contexto.recargar(opts);
            });
    };
    window.prgRefrescar = prgRefrescar;

    // ============ COLAPSAR PARTIDAS ============
    (function () {
        const tabla = document.getElementById('prg-tabla');
        if (!tabla) return;
        const clave = 'po_prg_colapsadas_' + (PRG.proyecto || '');
        let colapsadas = new Set();
        try {
            const raw = localStorage.getItem(clave);
            if (raw) colapsadas = new Set(JSON.parse(raw).map(String));
        } catch (e) {}
        const persistir = () => {
            try { localStorage.setItem(clave, JSON.stringify(Array.from(colapsadas))); } catch (e) {}
        };
        const filasDePartida = (tr) => {
            const out = [];
            let n = tr.nextElementSibling;
            while (n && !n.classList.contains('prg-partida')) {
                // También las subactividades (clase propia) para que se oculten con su partida.
                if (n.matches('.prg-actividad, .prg-subactividad, .fila-rapida')) out.push(n);
                n = n.nextElementSibling;
            }
            return out;
        };
        const aplicar = () => {
            $$('.prg-partida', tabla).forEach((tr) => {
                const id = String(tr.dataset.partidaId || '');
                const cerrada = colapsadas.has(id);
                tr.classList.toggle('prg-colapsada', cerrada);
                const btn = $('.prg-partida-toggle', tr);
                if (btn) {
                    btn.setAttribute('aria-expanded', cerrada ? 'false' : 'true');
                    const icono = $('i', btn);
                    if (icono) icono.className = 'fa-solid ' + (cerrada ? 'fa-chevron-right' : 'fa-chevron-down');
                }
                filasDePartida(tr).forEach((fila) => { fila.hidden = cerrada; });
            });
            const btnTodo = document.getElementById('prg-colapsar');
            if (btnTodo) {
                const ids = $$('.prg-partida', tabla).map((tr) => String(tr.dataset.partidaId || '')).filter(Boolean);
                const todas = ids.length > 0 && ids.every((id) => colapsadas.has(id));
                btnTodo.innerHTML = '<i class="fa-solid ' + (todas ? 'fa-angles-down' : 'fa-angles-up') + '"></i> ' + (todas ? 'Expandir' : 'Contraer');
                btnTodo.setAttribute('aria-pressed', todas ? 'true' : 'false');
            }
        };
        // El refresco por fragmentos vuelve a aplicar el estado guardado.
        window.prgAplicarColapso = aplicar;
        // El contexto puede necesitar mostrar una fila dentro de una partida colapsada.
        window.prgExpandirPartida = (id) => {
            const key = String(id || '');
            if (!key) return false;
            if (colapsadas.delete(key)) { persistir(); aplicar(); }
            return true;
        };
        tabla.addEventListener('click', (e) => {
            const btn = e.target.closest('.prg-partida-toggle');
            if (!btn) return;
            const id = String(btn.dataset.partidaToggle || '');
            if (!id) return;
            if (colapsadas.has(id)) colapsadas.delete(id); else colapsadas.add(id);
            persistir();
            aplicar();
        });
        const btnTodo = document.getElementById('prg-colapsar');
        if (btnTodo) {
            btnTodo.addEventListener('click', () => {
                const ids = $$('.prg-partida', tabla).map((tr) => String(tr.dataset.partidaId || '')).filter(Boolean);
                const total = ids.length;
                if (total && total === colapsadas.size) colapsadas.clear();
                else ids.forEach((id) => colapsadas.add(id));
                persistir();
                aplicar();
            });
        }
        aplicar();
    })();

    // ============ ARRASTRAR PARA REORDENAR Y RENUMERAR ============
    (function () {
        const tabla = document.getElementById('prg-tabla');
        if (!tabla) return;
        const tbody = tabla.tBodies[0] || tabla.querySelector('tbody');
        if (!tbody) return;
        const proyecto = tabla.dataset.proyecto || (PRG.proyecto || '');
        if (!proyecto) return;

        const tipoFila = (tr) => tr.classList.contains('prg-partida') ? 'p' : (tr.classList.contains('prg-subactividad') ? 's' : (tr.classList.contains('prg-actividad') ? 'a' : ''));
        const idFila = (tr, tipo) => Number(tipo === 'p' ? tr.dataset.partidaId : (tipo === 's' ? tr.dataset.subactividadId : tr.dataset.actividadId)) || 0;
        const esMarcador = (tr) => !!(tr && tr.classList.contains && tr.classList.contains('prg-marcador'));

        const bloquePartida = (tr) => {
            const out = [tr];
            let n = tr.nextElementSibling;
            while (n && !n.classList.contains('prg-partida')) {
                if (!esMarcador(n)) out.push(n);
                n = n.nextElementSibling;
            }
            return out;
        };
        const bloqueActividad = (tr) => {
            const out = [tr];
            const aid = String(tr.dataset.actividadId || '');
            let n = tr.nextElementSibling;
            while (n) {
                if (esMarcador(n)) { n = n.nextElementSibling; continue; }
                if (!n.classList.contains('prg-subactividad') || String(n.dataset.padreId || '') !== aid) break;
                out.push(n);
                n = n.nextElementSibling;
            }
            return out;
        };
        const partidaDeFila = (tr) => {
            if (!tr) return null;
            if (tr.classList.contains('prg-partida')) return tr;
            const pid = tr.dataset ? (tr.dataset.partidaId || '') : '';
            if (pid) {
                const p = tabla.querySelector('.prg-partida[data-partida-id="' + pid + '"]');
                if (p) return p;
            }
            let n = tr.previousElementSibling;
            while (n && !n.classList.contains('prg-partida')) n = n.previousElementSibling;
            return n || null;
        };

        const celdasCod = (key) => Array.from(tabla.querySelectorAll('[data-cod="' + key + '"]'));
        const ponerCod = (key, valor) => celdasCod(key).forEach((el) => { if (el.textContent !== valor) el.textContent = valor; });
        const codDe = (key) => { const el = tabla.querySelector('[data-cod="' + key + '"]'); return el ? el.textContent.trim() : ''; };
        const aplicarCodigos = (mapa) => { if (!mapa) return; Object.keys(mapa).forEach((k) => ponerCod(k, String(mapa[k]))); };

        const firma = () => Array.from(tabla.querySelectorAll('tbody tr'))
            .filter((tr) => !esMarcador(tr))
            .map((tr) => {
                const t = tipoFila(tr);
                if (!t) return tr.classList.contains('fila-rapida') ? 'q' + (tr.dataset.partidaId || '') : '';
                if (t === 'p') return 'p' + (tr.dataset.partidaId || '');
                if (t === 'a') return 'a' + (tr.dataset.actividadId || '') + '@' + (tr.dataset.partidaId || '');
                return 's' + (tr.dataset.subactividadId || '') + '@' + (tr.dataset.padreId || '');
            }).join('|');

        const renumerarActividadesEnPartida = (pTr, prefijo) => {
            const bloque = bloquePartida(pTr);
            let j = 0, kSub = 0;
            bloque.slice(1).forEach((tr) => {
                if (tr.classList.contains('prg-actividad')) {
                    j++;
                    kSub = 0;
                    ponerCod('a' + String(tr.dataset.actividadId || ''), prefijo + '.' + j);
                } else if (tr.classList.contains('prg-subactividad')) {
                    kSub++;
                    ponerCod('s' + String(tr.dataset.subactividadId || ''), prefijo + '.' + j + '.' + kSub);
                }
            });
        };
        const renumerarPrograma = () => {
            const partidas = Array.from(tabla.querySelectorAll('.prg-partida'));
            partidas.forEach((pTr, i) => {
                ponerCod('p' + String(pTr.dataset.partidaId || ''), (i + 1) + '.0');
                renumerarActividadesEnPartida(pTr, String(i + 1));
            });
        };
        const renumerarPartidaPorCodigo = (pid) => {
            const pTr = tabla.querySelector('.prg-partida[data-partida-id="' + pid + '"]');
            if (!pTr) return;
            const idx = Array.from(tabla.querySelectorAll('.prg-partida')).indexOf(pTr);
            const pre = (codDe('p' + pid) || '').replace(/\.0+$/, '') || String(idx + 1);
            renumerarActividadesEnPartida(pTr, pre);
        };
        const renumerarSubsDeActividad = (actividadId) => {
            const aTr = tabla.querySelector('.prg-actividad[data-actividad-id="' + actividadId + '"]');
            if (!aTr) return;
            const codA = codDe('a' + actividadId) || '';
            if (!codA) return;
            let k = 0, n = aTr.nextElementSibling;
            while (n) {
                if (esMarcador(n)) { n = n.nextElementSibling; continue; }
                if (!n.classList.contains('prg-subactividad') || String(n.dataset.padreId || '') !== String(actividadId)) break;
                k++;
                ponerCod('s' + String(n.dataset.subactividadId || ''), codA + '.' + k);
                n = n.nextElementSibling;
            }
        };
        const insertarBloque = (bloque, anchor) => {
            if (anchor && bloque.indexOf(anchor) !== -1) {
                anchor = bloque[bloque.length - 1].nextElementSibling;
                if (bloque.indexOf(anchor) !== -1) anchor = null;
            }
            const frag = document.createDocumentFragment();
            bloque.forEach((tr) => frag.appendChild(tr));
            tbody.insertBefore(frag, anchor || null);
        };

        let origen = null;
        let destino = null;
        let destinoKey = '';
        let guardando = false;
        let toastOrden = null;
        let timerToast = null;
        let marcador = null;
        let cancelado = false;
        let scrollRaf = 0;
        let ultimoPuntero = { x: 0, y: 0 };
        let expandTimer = null;
        let expandirPara = '';

        const columnasTabla = Math.max(1, (tabla.querySelector('thead tr') && tabla.querySelector('thead tr').children.length) || 1);

        const limpiarResalte = () => {
            tbody.querySelectorAll('.prg-soltar-dentro').forEach((tr) => tr.classList.remove('prg-soltar-dentro'));
        };
        const quitarMarcador = () => {
            if (marcador && marcador.parentNode) marcador.parentNode.removeChild(marcador);
        };
        const asegurarMarcador = () => {
            if (marcador) return marcador;
            marcador = document.createElement('tr');
            marcador.className = 'prg-marcador';
            marcador.setAttribute('aria-hidden', 'true');
            const td = document.createElement('td');
            td.colSpan = columnasTabla;
            const caja = document.createElement('div');
            caja.className = 'prg-marcador-caja';
            const icono = document.createElement('i');
            icono.className = 'fa-solid fa-arrow-down';
            icono.setAttribute('aria-hidden', 'true');
            const texto = document.createElement('span');
            caja.appendChild(icono);
            caja.appendChild(texto);
            td.appendChild(caja);
            marcador.appendChild(td);
            return marcador;
        };
        const textoDestino = (o, d) => {
            if (o.tipo === 'p') {
                const c = codDe('p' + d.id) || 'la partida';
                return (d.posicion === 'antes' ? 'Soltar partida aquí · antes de ' : 'Soltar partida aquí · después de ') + c;
            }
            if (o.tipo === 'a') {
                if (d.tipo === 'p') return 'Soltar actividad aquí · al final de la partida ' + (codDe('p' + d.id) || '');
                const c = codDe('a' + d.id) || 'la actividad';
                return (d.posicion === 'antes' ? 'Soltar actividad aquí · antes de ' : 'Soltar actividad aquí · después de ') + c;
            }
            if (d.tipo === 'a') return 'Soltar subactividad aquí · al final de la actividad ' + (codDe('a' + d.id) || '');
            const c = codDe('s' + d.id) || 'la subactividad';
            return (d.posicion === 'antes' ? 'Soltar subactividad aquí · antes de ' : 'Soltar subactividad aquí · después de ') + c;
        };
        const aplicarResalte = (o, d) => {
            limpiarResalte();
            if (!d) return;
            if (d.tipo === 'p' && d.posicion === 'dentro' && d.row) d.row.classList.add('prg-soltar-dentro');
            else if (o.tipo === 's' && d.tipo === 'a' && d.row) d.row.classList.add('prg-soltar-dentro');
        };

        // Antes de insertar un bloque (o el marcador) en el DOM: dónde va según el destino lógico.
        const calcularAncla = (o, d) => {
            if (d.tipo === 'p') {
                const pRow = d.row;
                if (d.posicion === 'antes') return pRow;
                const blk = bloquePartida(pRow);
                const quick = blk.find((tr) => tr.classList.contains('fila-rapida') && String(tr.dataset.partidaId || '') === String(d.id));
                if (d.posicion === 'dentro') {
                    if (quick) return quick;
                    return blk[blk.length - 1].nextElementSibling;
                }
                return blk[blk.length - 1].nextElementSibling;
            }
            if (d.tipo === 'a') {
                const aRow = d.row;
                if (d.posicion === 'antes') return aRow;
                if (d.posicion === 'despues') {
                    const blk = bloqueActividad(aRow);
                    return blk[blk.length - 1].nextElementSibling;
                }
                // dentro: al final de las subactividades de la actividad (para subactividades)
                let anchor = aRow.nextElementSibling;
                while (anchor) {
                    if (esMarcador(anchor)) { anchor = anchor.nextElementSibling; continue; }
                    if (!anchor.classList.contains('prg-subactividad') || String(anchor.dataset.padreId || '') !== String(d.id)) break;
                    anchor = anchor.nextElementSibling;
                }
                return anchor;
            }
            if (d.tipo === 's') return d.posicion === 'antes' ? d.row : d.row.nextElementSibling;
            return null;
        };

        const ponerMarcador = (o, d) => {
            const m = asegurarMarcador();
            m.className = 'prg-marcador' + (o.tipo === 'p' ? ' prg-marcador--partida' : (o.tipo === 'a' ? ' prg-marcador--act' : ' prg-marcador--sub'));
            const txt = m.querySelector('.prg-marcador-caja span');
            if (txt) txt.textContent = textoDestino(o, d);
            if (m.parentNode) m.parentNode.removeChild(m);
            const anchor = calcularAncla(o, d);
            tbody.insertBefore(m, anchor && anchor.parentNode === tbody ? anchor : null);
        };

        const cancelarExpandir = () => {
            if (expandTimer) { clearTimeout(expandTimer); expandTimer = null; }
            expandirPara = '';
        };
        const programarExpandir = (pid) => {
            const key = String(pid);
            if (expandTimer && expandirPara === key) return;
            cancelarExpandir();
            expandirPara = key;
            expandTimer = setTimeout(() => {
                expandTimer = null;
                if (!origen || expandirPara !== key) return;
                expandirPara = '';
                const pRow = tabla.querySelector('.prg-partida[data-partida-id="' + key + '"]');
                if (pRow && pRow.classList.contains('prg-colapsada') && typeof window.prgExpandirPartida === 'function') {
                    window.prgExpandirPartida(key);
                    if (typeof window.prgAplicarColapso === 'function') window.prgAplicarColapso();
                    if (origen && !cancelado) procesarPuntero(ultimoPuntero.x, ultimoPuntero.y);
                }
            }, 450);
        };

        // Traduce la fila bajo el cursor en un destino válido {tipo, id, posicion, row}
        const calcularDestino = (o, tr, x, y) => {
            const tt = tipoFila(tr);
            if (o.tipo === 'p') {
                const pRow = partidaDeFila(tr);
                if (!pRow) return null;
                const pid = idFila(pRow, 'p');
                if (pid === o.id) return null;
                let pos = 'despues';
                if (tr === pRow) {
                    const r = pRow.getBoundingClientRect();
                    pos = y < r.top + r.height / 2 ? 'antes' : 'despues';
                }
                return { tipo: 'p', id: pid, posicion: pos, row: pRow };
            }
            if (o.tipo === 'a') {
                if (tr.classList.contains('fila-rapida')) {
                    const pRow = partidaDeFila(tr);
                    if (!pRow) return null;
                    return { tipo: 'p', id: idFila(pRow, 'p'), posicion: 'dentro', row: pRow };
                }
                if (tt === 'p') return { tipo: 'p', id: idFila(tr, 'p'), posicion: 'dentro', row: tr };
                let actRow = null;
                if (tt === 'a') actRow = tr;
                else if (tt === 's') actRow = tabla.querySelector('.prg-actividad[data-actividad-id="' + String(tr.dataset.padreId || '') + '"]');
                if (!actRow) return null;
                if (o.bloque.indexOf(actRow) !== -1) return null;
                const blk = bloqueActividad(actRow);
                const top = actRow.getBoundingClientRect().top;
                const bottom = blk[blk.length - 1].getBoundingClientRect().bottom;
                const pos = y < top + (bottom - top) / 2 ? 'antes' : 'despues';
                return { tipo: 'a', id: idFila(actRow, 'a'), posicion: pos, row: actRow };
            }
            // Subactividad: solo dentro de su actividad
            const padreId = String(o.row.dataset.padreId || '');
            if (tt === 's') {
                if (String(tr.dataset.padreId || '') !== padreId) return null;
                if (tr === o.row) return null;
                const r = tr.getBoundingClientRect();
                return { tipo: 's', id: idFila(tr, 's'), posicion: y < r.top + r.height / 2 ? 'antes' : 'despues', row: tr };
            }
            if (tt === 'a') {
                if (String(tr.dataset.actividadId || '') !== padreId) return null;
                return { tipo: 'a', id: Number(padreId), posicion: 'dentro', row: tr };
            }
            return null;
        };

        const procesarPuntero = (x, y) => {
            if (!origen || guardando || cancelado) return null;
            ultimoPuntero.x = x;
            ultimoPuntero.y = y;
            // Si el cursor está dentro del hueco del marcador, conservar el destino actual (evita parpadeo)
            if (marcador && marcador.parentNode === tbody) {
                const mr = marcador.getBoundingClientRect();
                if (y >= mr.top && y <= mr.bottom) return destino;
            }
            const el = document.elementFromPoint(x, y);
            if (!el || !el.closest) return destino;
            const tr = el.closest('tr');
            if (!tr || !tbody.contains(tr) || esMarcador(tr)) return destino;
            // Sobre el propio bloque arrastrado: conservar el último destino visible
            if (origen.bloque.indexOf(tr) !== -1) return destino;

            const nuevo = calcularDestino(origen, tr, x, y);
            if (!nuevo) {
                quitarMarcador();
                limpiarResalte();
                cancelarExpandir();
                destino = null;
                destinoKey = '';
                return null;
            }
            if (origen.tipo === 'a' && nuevo.tipo === 'p') {
                const pRow = nuevo.row;
                if (pRow && pRow.classList.contains('prg-colapsada')) programarExpandir(nuevo.id);
                else cancelarExpandir();
            } else cancelarExpandir();

            const key = nuevo.tipo + ':' + nuevo.id + ':' + nuevo.posicion;
            if (key === destinoKey && marcador && marcador.parentNode === tbody) {
                destino = nuevo;
                aplicarResalte(origen, nuevo);
                return destino;
            }
            quitarMarcador();
            destino = nuevo;
            destinoKey = key;
            ponerMarcador(origen, nuevo);
            aplicarResalte(origen, nuevo);
            return destino;
        };

        const bucleScroll = () => {
            if (!origen) { scrollRaf = 0; return; }
            const x = ultimoPuntero.x, y = ultimoPuntero.y;
            let movido = false;
            const edge = 92;
            const sc = tabla.closest('.prg-tabla-scroll');
            if (sc && !cancelado) {
                const r = sc.getBoundingClientRect();
                if (x >= r.left && x <= r.right && y >= r.top && y <= r.bottom) {
                    const maxTop = sc.scrollHeight - sc.clientHeight;
                    if (maxTop > 0) {
                        let t = 0;
                        if (y < r.top + edge) t = -Math.min(1, (r.top + edge - y) / edge);
                        else if (y > r.bottom - edge) t = Math.min(1, (y - (r.bottom - edge)) / edge);
                        if (t !== 0) {
                            const paso = Math.sign(t) * Math.ceil(18 * t * t);
                            const antes = sc.scrollTop;
                            sc.scrollTop = Math.max(0, Math.min(maxTop, antes + paso));
                            if (sc.scrollTop !== antes) movido = true;
                            else if ((t < 0 && window.scrollY > 0) || (t > 0 && window.scrollY + window.innerHeight < document.documentElement.scrollHeight - 1)) {
                                window.scrollBy(0, Math.sign(t) * Math.ceil(14 * Math.abs(t)));
                                movido = true;
                            }
                        }
                    }
                }
            }
            if (!movido && !cancelado) {
                const vh = window.innerHeight || document.documentElement.clientHeight;
                let t = 0;
                if (y < edge && window.scrollY > 0) t = -Math.min(1, (edge - y) / edge);
                else if (y > vh - edge && window.scrollY + vh < document.documentElement.scrollHeight - 1) t = Math.min(1, (y - (vh - edge)) / edge);
                if (t !== 0) {
                    window.scrollBy(0, Math.sign(t) * Math.ceil(14 * Math.abs(t)));
                    movido = true;
                }
            }
            if (movido) procesarPuntero(x, y);
            scrollRaf = requestAnimationFrame(bucleScroll);
        };

        const limpiarArrastre = () => {
            if (origen) origen.bloque.forEach((tr) => tr.classList.remove('prg-arrastrando'));
            if (scrollRaf) { cancelAnimationFrame(scrollRaf); scrollRaf = 0; }
            cancelarExpandir();
            quitarMarcador();
            limpiarResalte();
            origen = null;
            destino = null;
            destinoKey = '';
            cancelado = false;
            tabla.classList.remove('prg-reordenando');
            document.body.classList.remove('prg-arrastrando-nodo');
        };

        const refrescarGantt = () => {
            const grid = document.getElementById('prg-gantt-grid');
            if (!grid) return;
            const q = new URLSearchParams(location.search);
            ['foco', 'cambio', 'editado', 'creado', 'eliminado', 'nueva', 'modal'].forEach((k) => q.delete(k));
            q.set('proyecto', proyecto);
            q.set('solo', 'gantt');
            fetch('/api/programa/estado?' + q.toString(), { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
                .then((r) => r.json())
                .then((j) => {
                    if (!j || !j.success || !j.html || !j.html.gantt) return;
                    const doc = new DOMParser().parseFromString(j.html.gantt, 'text/html');
                    const gridNuevo = doc.querySelector('#prg-gantt-grid');
                    if (!gridNuevo) return;
                    grid.innerHTML = gridNuevo.innerHTML;
                    grid.setAttribute('style', gridNuevo.getAttribute('style') || '');
                    grid.dataset.hoy = gridNuevo.dataset.hoy || '';
                    if (window.PRG) { window.PRG.depFlechas = j.depFlechas || []; window.PRG.hoyCol = j.hoyCol || 0; }
                    if (typeof window.prgGanttRefrescar === 'function') window.prgGanttRefrescar();
                })
                .catch(() => {});
        };

        const mostrarToastOrden = (deshacerId) => {
            if (toastOrden) { toastOrden.remove(); toastOrden = null; }
            if (timerToast) { clearTimeout(timerToast); timerToast = null; }
            const puede = !!(PRG && PRG.puedeDeshacer);
            const el = document.createElement('div');
            el.className = 'prg-toast prg-toast-orden';
            el.setAttribute('role', 'status');
            el.innerHTML = '<i class="fa-solid fa-circle-check"></i><span></span>';
            el.querySelector('span').textContent = 'Orden y numeración actualizados';
            if (puede && deshacerId) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'prg-toast-btn';
                btn.textContent = 'Deshacer';
                btn.addEventListener('click', () => {
                    if (guardando) return;
                    btn.disabled = true;
                    guardando = true;
                    fetch('/programa/ordenar/deshacer', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: new URLSearchParams({ proyecto: proyecto, id: String(deshacerId) }) })
                        .then((r) => r.json().then((j) => ({ ok: r.ok, j })))
                        .then(({ ok, j }) => {
                            if (ok && j && j.success) {
                                if (toastOrden) { toastOrden.remove(); toastOrden = null; }
                                toast('Orden deshecho');
                                prgRefrescar();
                            } else toast((j && j.error) || 'No se pudo deshacer', 'error');
                        })
                        .catch(() => toast('Error de conexión al deshacer', 'error'))
                        .finally(() => { guardando = false; });
                });
                el.appendChild(btn);
            }
            document.body.appendChild(el);
            requestAnimationFrame(() => el.classList.add('visible'));
            toastOrden = el;
            timerToast = setTimeout(() => {
                if (toastOrden === el) {
                    el.classList.remove('visible');
                    setTimeout(() => el.remove(), 250);
                    toastOrden = null;
                }
            }, puede && deshacerId ? 7000 : 2800);
        };

        const guardarMovimiento = (o, d) => {
            const payload = {
                proyecto: proyecto,
                huella: tabla.dataset.huella || '',
                tipo: o.tipo,
                id: o.id,
                destino_tipo: d.tipo,
                destino_id: d.id,
                posicion: d.posicion
            };
            guardando = true;
            tabla.classList.add('prg-guardando-orden');
            fetch('/api/programa/mover-nodo', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
                body: new URLSearchParams(payload)
            })
                .then((r) => r.json().then((j) => ({ ok: r.ok, j })))
                .then(({ ok, j }) => {
                    if (!ok || !j || !j.success) {
                        toast((j && j.error) || 'No se pudo reordenar', 'error');
                        prgRefrescar();
                        return;
                    }
                    if (j.huella) tabla.dataset.huella = j.huella;
                    aplicarCodigos(j.codigos || {});
                    refrescarGantt();
                    mostrarToastOrden(j.deshacer_id);
                })
                .catch(() => { toast('Error de conexión al reordenar', 'error'); prgRefrescar(); })
                .finally(() => { guardando = false; tabla.classList.remove('prg-guardando-orden'); });
        };

        const ejecutarMovimiento = (o, d) => {
            if (guardando) return;
            const antes = firma();
            const anchor = calcularAncla(o, d);
            const srcPid = o.tipo === 'a' ? Number(o.row.dataset.partidaId) : 0;
            const destPRow = d.tipo === 'p' ? d.row : (d.row ? partidaDeFila(d.row) : null);
            const destPid = destPRow ? idFila(destPRow, 'p') : 0;
            const destColapsada = o.tipo === 'a' && d.tipo === 'p' && destPRow ? destPRow.classList.contains('prg-colapsada') : false;

            if (o.tipo === 'a') {
                o.bloque.forEach((tr) => { if (tr.dataset.partidaId !== undefined) tr.dataset.partidaId = String(destPid); });
            }
            insertarBloque(o.bloque, anchor);
            if (destColapsada && destPid && typeof window.prgExpandirPartida === 'function') window.prgExpandirPartida(destPid);
            if (typeof window.prgAplicarColapso === 'function') window.prgAplicarColapso();
            if (antes === firma()) return;

            if (o.tipo === 'p') {
                renumerarPrograma();
            } else if (o.tipo === 'a') {
                renumerarPartidaPorCodigo(srcPid);
                if (destPid && destPid !== srcPid) renumerarPartidaPorCodigo(destPid);
            } else if (o.tipo === 's') {
                renumerarSubsDeActividad(String(o.row.dataset.padreId || ''));
            }
            guardarMovimiento(o, d);
        };

        tabla.addEventListener('dragstart', (e) => {
            if (guardando || !tabla.dataset.huella || !e.target.closest) return;
            const asa = e.target.closest('.prg-asa');
            if (!asa || !tabla.contains(asa)) return;
            const row = asa.closest('tr');
            const tipo = row ? tipoFila(row) : '';
            const id = row ? idFila(row, tipo) : 0;
            if (!tipo || !id) { e.preventDefault(); return; }
            const bloque = tipo === 'p' ? bloquePartida(row) : (tipo === 'a' ? bloqueActividad(row) : [row]);
            origen = { tipo, id, row, bloque };
            destino = null;
            destinoKey = '';
            cancelado = false;
            ultimoPuntero.x = e.clientX || 0;
            ultimoPuntero.y = e.clientY || 0;
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', tipo + ':' + id); } catch (err) {}
            bloque.forEach((tr) => tr.classList.add('prg-arrastrando'));
            tabla.classList.add('prg-reordenando');
            document.body.classList.add('prg-arrastrando-nodo');
            if (!scrollRaf) scrollRaf = requestAnimationFrame(bucleScroll);
        });

        tabla.addEventListener('dragover', (e) => {
            if (!origen) return;
            // No permitir soltar sobre el encabezado pegajoso
            if (e.target.closest && e.target.closest('thead')) return;
            if (!e.target.closest || !e.target.closest('#prg-tabla')) return;
            e.preventDefault();
            try { e.dataTransfer.dropEffect = 'move'; } catch (err) {}
            procesarPuntero(e.clientX, e.clientY);
        });

        tabla.addEventListener('drop', (e) => {
            if (!origen) return;
            e.preventDefault();
            const o = origen, d = destino, cancel = cancelado;
            limpiarArrastre();
            if (!d || cancel || guardando) return;
            ejecutarMovimiento(o, d);
        });

        tabla.addEventListener('dragend', () => { limpiarArrastre(); });

        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape' || !origen) return;
            cancelado = true;
            quitarMarcador();
            limpiarResalte();
            destino = null;
            destinoKey = '';
        });

        // Alternativa con teclado: Alt+↑ / Alt+↓ sobre el asa mueve un lugar (mismo endpoint)
        tabla.addEventListener('keydown', (e) => {
            if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
            const asa = e.target.closest && e.target.closest('.prg-asa');
            if (!asa) return;
            const row = asa.closest('tr');
            const tipo = row ? tipoFila(row) : '';
            const id = row ? idFila(row, tipo) : 0;
            if (!tipo || !id || guardando || !tabla.dataset.huella) return;
            e.preventDefault();
            let vecino = null, d = null;
            if (tipo === 'p') {
                vecino = e.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;
                while (vecino && !vecino.classList.contains('prg-partida')) vecino = e.key === 'ArrowUp' ? vecino.previousElementSibling : vecino.nextElementSibling;
                if (vecino) d = { tipo: 'p', id: idFila(vecino, 'p'), posicion: e.key === 'ArrowUp' ? 'antes' : 'despues', row: vecino };
            } else if (tipo === 'a') {
                vecino = e.key === 'ArrowUp' ? row.previousElementSibling : (bloqueActividad(row).slice(-1)[0]).nextElementSibling;
                while (vecino && tipoFila(vecino) !== 'a') vecino = e.key === 'ArrowUp' ? vecino.previousElementSibling : vecino.nextElementSibling;
                if (vecino && String(vecino.dataset.partidaId) === String(row.dataset.partidaId)) d = { tipo: 'a', id: idFila(vecino, 'a'), posicion: e.key === 'ArrowUp' ? 'antes' : 'despues', row: vecino };
            } else {
                const pid = String(row.dataset.padreId || '');
                vecino = e.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;
                while (vecino && (tipoFila(vecino) !== 's' || String(vecino.dataset.padreId || '') !== pid)) vecino = e.key === 'ArrowUp' ? vecino.previousElementSibling : vecino.nextElementSibling;
                if (vecino) d = { tipo: 's', id: idFila(vecino, 's'), posicion: e.key === 'ArrowUp' ? 'antes' : 'despues', row: vecino };
            }
            if (!d) return;
            const bloque = tipo === 'p' ? bloquePartida(row) : (tipo === 'a' ? bloqueActividad(row) : [row]);
            ejecutarMovimiento({ tipo, id, row, bloque }, d);
        });
    })();

    // ============ MODAL DE ACTIVIDAD / PARTIDA / SUBACTIVIDAD ============
    (function () {
        const modal = document.getElementById('prg-modal-actividad');
        const frame = document.getElementById('prg-modal-frame');
        if (!modal || !frame) return;
        const titulo = document.getElementById('prg-modal-titulo');
        const cargando = document.getElementById('prg-modal-cargando');
        const completo = document.getElementById('prg-modal-completo');
        const card = modal.querySelector('.prg-modal-card');
        let focoPrevio = null;

        // «Ventana completa» maximiza el modal; ya no abre otra pestaña del navegador.
        const pintarCompleto = (activo) => {
            if (!completo) return;
            const etiqueta = activo
                ? (completo.dataset.normal || 'Tamaño normal')
                : (completo.dataset.completa || 'Ventana completa');
            completo.setAttribute('aria-pressed', activo ? 'true' : 'false');
            completo.title = etiqueta;
            completo.innerHTML = '<i class="fa-solid ' + (activo ? 'fa-compress' : 'fa-expand') + '" aria-hidden="true"></i> <span class="hide-m"></span>';
            const texto = completo.querySelector('.hide-m');
            if (texto) texto.textContent = etiqueta;
        };
        if (completo) completo.addEventListener('click', () => {
            if (!card) return;
            const activo = card.classList.toggle('prg-modal-card--max');
            modal.classList.toggle('prg-modal-actividad--max', activo);
            pintarCompleto(activo);
        });

        const cerrar = () => {
            modal.classList.remove('abierto');
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('prg-modal-abierto');
            if (card) card.classList.remove('prg-modal-card--max');
            modal.classList.remove('prg-modal-actividad--max');
            pintarCompleto(false);
            frame.src = 'about:blank';
            if (focoPrevio && document.contains(focoPrevio)) focoPrevio.focus();
            focoPrevio = null;
        };
        const abrir = (url, texto) => {
            if (!url) return;
            if (titulo) titulo.textContent = texto || 'Actividad';
            if (cargando) cargando.hidden = false;
            frame.hidden = true;
            frame.src = url;
            modal.classList.add('abierto');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('prg-modal-abierto');
            focoPrevio = document.activeElement;
            setTimeout(() => { const x = document.getElementById('prg-modal-cerrar'); if (x) x.focus(); }, 60);
        };
        window.prgAbrirModal = abrir;

        frame.addEventListener('load', () => {
            if (frame.src === 'about:blank') return;
            if (cargando) cargando.hidden = true;
            frame.hidden = false;
        });

        // Enlaces con data-modal-url (alta/edición de actividad, partida o subactividad)
        document.addEventListener('click', (e) => {
            const a = e.target.closest('[data-modal-url]');
            if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
            e.preventDefault();
            abrir(a.dataset.modalUrl, a.dataset.modalTitulo);
        });

        // Barras del Gantt clicables
        const grid = document.getElementById('prg-gantt-grid');
        if (grid) {
            const activar = (ev) => {
                const b = ev.target.closest('.prg-gantt-barra[data-editar-url]');
                if (!b) return;
                ev.preventDefault();
                abrir(b.dataset.editarUrl, b.dataset.modalTitulo);
            };
            grid.addEventListener('click', activar);
            grid.addEventListener('keydown', (ev) => {
                if (ev.key !== 'Enter' && ev.key !== ' ') return;
                const b = ev.target.closest('.prg-gantt-barra[data-editar-url]');
                if (!b) return;
                ev.preventDefault();
                abrir(b.dataset.editarUrl, b.dataset.modalTitulo);
            });
        }

        const cerrarBtn = document.getElementById('prg-modal-cerrar');
        if (cerrarBtn) cerrarBtn.addEventListener('click', cerrar);
        modal.addEventListener('click', (e) => { if (e.target === modal) cerrar(); });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal.classList.contains('abierto')) { e.preventDefault(); cerrar(); }
            if (e.key === 'Tab' && modal.classList.contains('abierto')) {
                const focos = $$('button, [href], input, select, textarea, iframe, [tabindex]:not([tabindex="-1"])', modal)
                    .filter((el) => !el.disabled && el.offsetParent !== null);
                if (!focos.length) return;
                const primero = focos[0], ultimo = focos[focos.length - 1];
                if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
                else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
            }
        });

        // El formulario del iframe avisa al guardar. Si trae destino, se navega a la fila focada.
        window.addEventListener('message', (e) => {
            if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data) return;
            if (e.data.tipo === 'cerrar-modal') { cerrar(); return; }
            if (e.data.tipo === 'seccion-guardada') {
                // Conceptos, restricciones o subactividades cambiaron: refresca la tabla
                // y el Gantt detrás del modal sin cerrarlo.
                prgRefrescar({ flash: 'Guardado' });
                return;
            }
            if (!String(e.data.tipo || '').endsWith('guardada')) return;
            let destino = typeof e.data.destino === 'string' ? e.data.destino : '';
            cerrar();
            if (!destino) { contexto.recargar({}); return; }
            let foco = '';
            let cambio = 'guardada';
            let params = null;
            try {
                const u = new URL(destino, location.origin);
                foco = u.searchParams.get('foco') || '';
                if (e.data.tipo === 'subactividad-guardada') cambio = 'subactividad';
                else if (e.data.tipo === 'partida-guardada') cambio = 'partida';
                else if (u.searchParams.get('creado') === 'actividad') cambio = 'creada';
                // Una subactividad nueva pide sub=1 para que se vea al refrescar.
                if (u.searchParams.has('sub')) params = { sub: u.searchParams.get('sub') };
            } catch (err) {}
            // Refresca tabla y Gantt sin recargar; si falla, prgRefrescar recarga con memoria.
            prgRefrescar({ foco, cambio, params, flash: 'Guardado' });
        });
    })();

    // ============ MODAL DE FECHAS ============
    (function () {
        const modal = document.getElementById('modal-fechas');
        if (!modal) return;
        const ini = document.getElementById('mf-inicio');
        const fin = document.getElementById('mf-fin');
        const err = document.getElementById('mf-error');
        const actividad = document.getElementById('mf-actividad');
        const duracion = document.getElementById('mf-duracion');
        const nota = document.getElementById('mf-nota');
        const btnGuardar = document.getElementById('mf-guardar');
        if (!ini || !fin) return;
        let actual = null;
        let focoPrevio = null;

        const abrir = (btn) => {
            actual = btn.dataset;
            if (actividad) actividad.textContent = (btn.dataset.codigo ? btn.dataset.codigo + ' · ' : '') + (btn.dataset.nombre || '');
            ini.value = btn.dataset.inicio || '';
            fin.value = btn.dataset.fin || '';
            if (err) { err.hidden = true; err.textContent = ''; }
            const bloqueado = btn.dataset.bloqueaFin === '1';
            fin.disabled = bloqueado;
            if (nota) {
                nota.hidden = !bloqueado;
                nota.textContent = bloqueado ? 'El fin se calcula de sus subactividades.' : '';
            }
            pintar();
            focoPrevio = document.activeElement;
            modal.classList.add('abierto');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('prg-modal-abierto');
            setTimeout(() => ini.focus(), 80);
        };
        const cerrar = () => {
            modal.classList.remove('abierto');
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('prg-modal-abierto');
            if (focoPrevio && document.contains(focoPrevio)) focoPrevio.focus();
            focoPrevio = null;
        };
        let seqDuracion = 0;
        const pintar = () => {
            if (!duracion) return;
            const d = diferenciaDias(ini.value, fin.value);
            duracion.innerHTML = '<i class="fa-solid fa-clock" aria-hidden="true"></i> ' + (d > 0 ? d + ' día' + (d === 1 ? '' : 's') + ' calendario' : '—');
            if (err && !err.hidden && d > 0) { err.hidden = true; }
            if (d <= 0) return;
            const seq = ++seqDuracion;
            const qs = new URLSearchParams({ proyecto: PRG.proyecto, inicio: ini.value, fin: fin.value });
            fetch('/api/calendario/duracion?' + qs.toString(), { credentials: 'same-origin' })
                .then((r) => r.json())
                .then((j) => {
                    if (seq !== seqDuracion || !j || !j.success) return;
                    const n = Number(j.dias);
                    const texto = (Math.round(n * 10) / 10).toLocaleString('es-MX');
                    duracion.innerHTML = '<i class="fa-solid fa-clock" aria-hidden="true"></i> ' + texto + ' día' + (n === 1 ? '' : 's') + ' hábil' + (n === 1 ? '' : 'es');
                })
                .catch(() => {});
        };

        // Delegado: las filas nuevas del refresco también traen sus botones de fechas.
        document.addEventListener('click', (e) => {
            const b = e.target.closest('.btn-fechas');
            if (b) abrir(b);
        });
        document.getElementById('mf-cancelar')?.addEventListener('click', cerrar);
        document.getElementById('mf-cerrar')?.addEventListener('click', cerrar);
        modal.addEventListener('click', (e) => { if (e.target === modal) cerrar(); });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal.classList.contains('abierto')) { e.preventDefault(); cerrar(); }
        });
        ini.addEventListener('change', () => {
            if (!fin.disabled && ini.value) {
                const d = Math.max(1, diferenciaDias(actual?.inicio || ini.value, actual?.fin || fin.value));
                fin.value = sumarDias(ini.value, d - 1);
            }
            pintar();
        });
        fin.addEventListener('change', pintar);

        $$('[data-fecha-rapida]', modal).forEach((b) => b.addEventListener('click', () => {
            const modo = b.dataset.fechaRapida;
            const dur = Math.max(1, diferenciaDias(ini.value, fin.value) || 1);
            if (modo === 'hoy') {
                ini.value = hoyISO();
                if (!fin.disabled) fin.value = sumarDias(ini.value, dur - 1);
            } else {
                const dias = modo === 'semana' ? 7 : 1;
                ini.value = sumarDias(ini.value || hoyISO(), dias);
                if (!fin.disabled) fin.value = sumarDias(fin.value || ini.value, dias);
            }
            pintar();
        }));

        const enviar = async (tipo, fecha) => {
            const fd = new FormData();
            fd.append('actividad_id', actual.id);
            fd.append('tipo', tipo);
            fd.append('fecha', fecha);
            const r = await fetch('/api/actividad/actualizar-fecha', { method: 'POST', body: fd });
            return r.json();
        };
        const textoGuardar = btnGuardar ? btnGuardar.innerHTML : '';
        if (btnGuardar) btnGuardar.addEventListener('click', async () => {
            if (!actual) return;
            if (err) { err.hidden = true; err.textContent = ''; }
            if (!ini.value || !fin.value || fin.value < ini.value) {
                if (err) { err.textContent = 'La fecha de fin no puede ser anterior a la de inicio.'; err.hidden = false; }
                return;
            }
            btnGuardar.disabled = true;
            btnGuardar.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Guardando…';
            try {
                let movidas = 0;
                if (ini.value !== actual.inicio) {
                    const d = await enviar('inicio', ini.value);
                    if (!d.success) throw new Error(d.error || 'No se pudo guardar');
                    movidas += Number(d.dependientes_movidas || 0);
                }
                if (!fin.disabled && fin.value !== actual.fin) {
                    const d2 = await enviar('fin', fin.value);
                    if (!d2.success) throw new Error(d2.error || 'No se pudo guardar');
                    movidas += Number(d2.dependientes_movidas || 0);
                }
                cerrar();
                prgRefrescar({
                    foco: 'a' + actual.id,
                    cambio: 'fechas',
                    campo: { tipo: 'inicio', id: Number(actual.id), sub: false },
                    flash: 'Fechas actualizadas' + (movidas > 0 ? ' · ' + movidas + ' actividad(es) dependiente(s) movida(s)' : '')
                });
            } catch (e) {
                if (err) { err.textContent = e.message || 'No se pudo guardar'; err.hidden = false; }
            } finally {
                btnGuardar.disabled = false;
                btnGuardar.innerHTML = textoGuardar;
            }
        });
    })();

    // ============ SELECCIÓN MÚLTIPLE ============
    // Delegada y con consulta viva: las filas se reemplazan al refrescar sin recargar.
    (function () {
        const form = document.getElementById('form-seleccion');
        if (!form) return;
        const filas = () => $$('#prg-tabla .sel-fila');
        const todo = document.getElementById('sel-todo');
        const cuenta = document.getElementById('sel-n');
        const campos = document.getElementById('sel-campos');
        const marcadas = () => filas().filter((c) => c.checked);
        const refrescar = () => {
            const todas = filas();
            const m = marcadas();
            if (cuenta) cuenta.textContent = m.length;
            form.hidden = m.length === 0;
            if (todo) {
                todo.checked = m.length > 0 && m.length === todas.length;
                todo.indeterminate = m.length > 0 && m.length < todas.length;
            }
            todas.forEach((c) => { const tr = c.closest('tr'); if (tr) tr.classList.toggle('fila-seleccionada', c.checked); });
        };
        document.addEventListener('change', (e) => {
            if (e.target.matches('#prg-tabla .sel-fila')) { refrescar(); return; }
            if (e.target.id === 'sel-todo') {
                filas().forEach((c) => { c.checked = e.target.checked; });
                refrescar();
            }
        });
        document.addEventListener('click', (e) => {
            if (!e.target.closest('#sel-limpiar')) return;
            filas().forEach((c) => { c.checked = false; });
            refrescar();
        });
        window.prgSeleccionRefrescar = refrescar;
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const m = marcadas();
            const np = m.filter((c) => c.value[0] === 'p').length;
            const na = m.length - np;
            const partes = [];
            if (np) partes.push(np + (np === 1 ? ' partida (con todas sus actividades)' : ' partidas (con todas sus actividades)'));
            if (na) partes.push(na + (na === 1 ? ' actividad' : ' actividades'));
            const ok = await window.confirmarModal({ titulo: '¿Eliminar selección?', mensaje: 'Se eliminarán ' + partes.join(' y ') + ' y sus restricciones asociadas. Esta acción no se puede deshacer.' });
            if (!ok) return;
            if (campos) {
                campos.innerHTML = '';
                m.forEach((c) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'sel[]'; i.value = c.value; campos.appendChild(i); });
            }
            form.submit();
        });
        refrescar();
    })();

    // ============ ALTA RÁPIDA SIN RECARGAR ============
    // El formulario sigue siendo un POST normal (sin JS); aquí se intercepta para
    // crear la actividad por AJAX y refrescar solo las filas y el Gantt.
    document.addEventListener('submit', (e) => {
        const form = e.target.closest('.prg-rapida-form');
        if (!form) return;
        e.preventDefault();
        if (form.dataset.guardando === '1') return;
        const btn = form.querySelector('button[type="submit"]');
        form.dataset.guardando = '1';
        if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
        fetch('/api/programa/actividad/rapida', {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        })
            .then((r) => r.json().then((j) => ({ ok: r.ok, j })))
            .then(({ ok, j }) => {
                if (!ok || !j || !j.success) throw new Error((j && j.error) || 'No se pudo crear la actividad');
                form.reset();
                const details = form.closest('details');
                if (details) details.open = false;
                prgRefrescar({ foco: 'a' + j.id, cambio: 'creada', flash: 'Actividad creada' })
                    .finally(() => { if (window.PWProgreso) window.PWProgreso.terminar(); });
            })
            .catch((err) => toast(err.message || 'No se pudo crear la actividad', 'error'))
            .finally(() => {
                // submit también dispara la barra global de progreso: se cierra aquí.
                if (window.PWProgreso) window.PWProgreso.terminar();
                form.dataset.guardando = '0';
                if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); }
            });
    });

    // ============ RENOMBRAR Y REORDENAR COLUMNAS ============
    (function () {
        const tabla = document.querySelector('.tabla-programa');
        if (!tabla) return;
        const proyecto = tabla.dataset.proyecto;
        const dlg = document.getElementById('prg-dlg-columna');
        const nom = document.getElementById('prg-col-nombre');
        const post = (url, datos) => fetch(url, { method: 'POST', body: new URLSearchParams(datos) }).then(async (r) => ({ ok: r.ok, d: await r.json().catch(() => ({})) }));
        if (!dlg || !nom) return;
        let colActual = null;
        tabla.querySelectorAll('thead th[data-col]').forEach((th) => th.addEventListener('dblclick', () => {
            colActual = th.dataset.col;
            nom.value = th.textContent.replace(/\s+/g, ' ').trim();
            dlg.showModal();
            nom.select();
        }));
        document.getElementById('prg-col-cerrar')?.addEventListener('click', () => dlg.close());
        document.getElementById('prg-col-cancelar')?.addEventListener('click', () => dlg.close());
        document.getElementById('prg-form-columna')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const { ok, d } = await post('/api/programa/columna', { proyecto, k: colActual, n: nom.value });
            dlg.close();
            if (ok && d.success) contexto.recargar({ flash: 'Columna renombrada' });
            else toast(d.error || 'No se pudo renombrar la columna', 'error');
        });

        let arrastrada = null;
        tabla.querySelectorAll('thead th[data-col][draggable]').forEach((th) => {
            th.addEventListener('dragstart', (e) => { arrastrada = th; e.dataTransfer.effectAllowed = 'move'; th.classList.add('prg-arrastrando'); });
            th.addEventListener('dragend', () => { th.classList.remove('prg-arrastrando'); tabla.querySelectorAll('th.prg-destino').forEach((x) => x.classList.remove('prg-destino')); });
            th.addEventListener('dragover', (e) => { if (arrastrada && arrastrada !== th) { e.preventDefault(); th.classList.add('prg-destino'); } });
            th.addEventListener('dragleave', () => th.classList.remove('prg-destino'));
            th.addEventListener('drop', async (e) => {
                e.preventDefault();
                if (!arrastrada || arrastrada === th) return;
                const orden = [...tabla.querySelectorAll('thead th[data-col]')].map((x) => x.dataset.col).filter((k) => k !== arrastrada.dataset.col);
                orden.splice(orden.indexOf(th.dataset.col), 0, arrastrada.dataset.col);
                const { ok } = await post('/api/programa/orden', { proyecto, orden: orden.join(',') });
                if (ok) contexto.recargar({ flash: 'Orden de columnas guardado' });
                else toast('No se pudo guardar el orden', 'error');
            });
        });
    })();

    // ============ CAMPOS NUEVOS Y DEPENDENCIAS EN LÍNEA ============
    (function () {
        const tabla = document.querySelector('.tabla-programa');
        if (!tabla) return;
        const post = (url, datos) => fetch(url, { method: 'POST', body: new URLSearchParams(datos) }).then(async (r) => ({ ok: r.ok, d: await r.json().catch(() => ({})) }));
        const marcar = (el, ok, msg) => { el.classList.toggle('msr-error', !ok); el.title = ok ? '' : (msg || 'No se pudo guardar'); };
        tabla.addEventListener('change', async (e) => {
            const rec = e.target.closest('.prg-rec-campo');
            if (rec) {
                const id = Number(rec.dataset.actividadId || 0);
                const codigo = rec.dataset.codigo || '';
                const activo = rec.checked ? 1 : 0;
                const label = rec.closest('.prg-rec-switch');
                rec.disabled = true;
                let ok = false, d = {};
                try {
                    ({ ok, d } = await post('/api/programa/recorrido', { actividad_id: rec.dataset.actividadId, activo: String(activo) }));
                } catch (err) {
                    d = { error: 'Error de conexión. Intenta de nuevo.' };
                }
                rec.disabled = false;
                if (!(ok && d.success)) {
                    rec.checked = !rec.checked;
                    toast(d.error || 'No se pudo guardar el monitoreo automático', 'error');
                    return;
                }
                if (label) label.title = codigo + ' · ' + (activo ? (rec.dataset.tituloOn || '') : (rec.dataset.tituloOff || ''));
                if ((d.movidas || 0) > 0) {
                    contexto.recargar({ foco: 'a' + id, flash: 'Monitoreo automático aplicado: fechas actualizadas' });
                } else {
                    prgRefrescar({ flash: d.mensaje || (activo ? 'Monitoreo automático activado' : 'Monitoreo automático desactivado') });
                }
                return;
            }
            const inp = e.target.closest('.prg-campo');
            if (inp) {
                if (inp.dataset.campo === 'prioridad') {
                    const subId = inp.dataset.subactividadId || '';
                    const id = Number(subId || inp.dataset.actividadId || 0);
                    const datos = subId
                        ? { subactividad_id: subId, prioridad: inp.value }
                        : { actividad_id: inp.dataset.actividadId, campo: 'prioridad', valor: inp.value };
                    inp.disabled = true;
                    let ok = false, d = {};
                    try {
                        ({ ok, d } = await post(subId ? '/api/subactividad/actualizar-prioridad' : '/api/programa/campo', datos));
                    } catch (e) {
                        d = { error: 'Error de conexión. Intenta de nuevo.' };
                    }
                    inp.disabled = false;
                    marcar(inp, ok && d.success, d.error);
                    if (ok && d.success) {
                        prgRefrescar({
                            foco: (subId ? 's' : 'a') + id,
                            cambio: 'prioridad',
                            campo: { tipo: 'prioridad', id, sub: !!subId },
                            flash: 'Prioridad actualizada'
                        });
                    } else {
                        inp.value = inp.dataset.previo || inp.value;
                        toast(d.error || 'No se pudo guardar la prioridad', 'error');
                    }
                    return;
                }
                const { ok, d } = await post('/api/programa/campo', { actividad_id: inp.dataset.actividadId, campo: inp.dataset.campo, valor: inp.value });
                marcar(inp, ok && d.success, d.error);
                if (ok && d.success) {
                    if (inp.dataset.campo === 'libre_numero') {
                        prgRefrescar({
                            foco: 'a' + inp.dataset.actividadId,
                            cambio: 'campo',
                            campo: { tipo: 'campo', id: Number(inp.dataset.actividadId), k: inp.dataset.campo },
                            flash: 'Campo actualizado'
                        });
                    } else toast('Campo actualizado');
                } else toast(d.error || 'No se pudo guardar el campo', 'error');
                return;
            }
            const sel = e.target.closest('.prg-dep');
            if (sel) {
                const { ok, d } = await post('/api/programa/dependencia', { actividad_id: sel.dataset.actividadId, lado: sel.dataset.lado, valor: sel.value });
                marcar(sel, ok && d.success, d.error);
                const ctxDep = {
                    foco: 'a' + sel.dataset.actividadId,
                    cambio: 'dependencia',
                    campo: { tipo: 'dep', id: Number(sel.dataset.actividadId), lado: sel.dataset.lado },
                    flash: 'Dependencia guardada'
                };
                if (ok && d.success) prgRefrescar(ctxDep);
                else { if (d.error) await window.avisoModal('No se pudo guardar la dependencia', d.error); prgRefrescar(ctxDep); }
            }
        });
    })();

    // ============ GANTT: FLECHAS, HOY Y LÍNEA DE TIEMPO ============
    (function () {
        const grid = document.getElementById('prg-gantt-grid');
        if (!grid) return;
        const scroll = document.getElementById('prg-gantt-scroll');
        const chk = document.getElementById('gantt-dep-toggle');
        const relaciones = () => (window.PRG && Array.isArray(window.PRG.depFlechas)) ? window.PRG.depFlechas : [];
        const NS = 'http://www.w3.org/2000/svg';
        let svg = null;

        const caja = (id) => {
            const el = grid.querySelector('.gantt-barra[data-nodo="' + id + '"]');
            if (!el) return null;
            const g = grid.getBoundingClientRect();
            const r = el.getBoundingClientRect();
            return { l: r.left - g.left, r: r.right - g.left, y: r.top - g.top + r.height / 2 };
        };
        const dibujar = () => {
            const rels = relaciones();
            if (!rels.length) {
                if (svg && svg.isConnected) svg.innerHTML = '';
                return;
            }
            // El refresco reemplaza las celdas: el SVG anterior queda desconectado.
            if (svg && !svg.isConnected) svg = null;
            if (!svg) { svg = document.createElementNS(NS, 'svg'); svg.setAttribute('class', 'gantt-deps prg-gantt-deps'); grid.appendChild(svg); }
            svg.innerHTML = '';
            if (chk && !chk.checked) return;
            svg.setAttribute('width', grid.scrollWidth);
            svg.setAttribute('height', grid.scrollHeight);
            let out = '';
            rels.forEach((r) => {
                const A = caja(r.pred), B = caja(r.suc);
                if (!A || !B) return;
                const salidaFin = r.tipo === 'FS' || r.tipo === 'FF';
                const entraInicio = r.tipo === 'FS' || r.tipo === 'SS';
                const x1 = salidaFin ? A.r : A.l;
                const x2 = entraInicio ? B.l : B.r;
                const d1 = salidaFin ? 1 : -1;
                const d2 = entraInicio ? 1 : -1;
                const ym = A.y < B.y ? A.y + (B.y - A.y) / 2 : A.y - (A.y - B.y) / 2;
                const pts = [[x1, A.y], [x1 + d1 * 7, A.y], [x1 + d1 * 7, ym], [x2 - d2 * 7, ym], [x2 - d2 * 7, B.y], [x2, B.y]];
                const cls = (r.critica ? ' crit' : '') + (r.conflicto ? ' conf' : '');
                out += '<path class="gantt-dep' + cls + '" d="M' + pts.map((p) => p.join(',')).join(' L') + '"/><path class="gantt-dep-punta' + cls + '" d="M' + x2 + ',' + B.y + ' l' + (-d2 * 6) + ',-3.5 l0,7 z"/>';
            });
            svg.innerHTML = out;
        };

        const dibujarHoy = () => {
            const col = Number((window.PRG && window.PRG.hoyCol) || 0);
            if (!col) return;
            const celda = grid.querySelector('.prg-semana-cab.semana-hoy');
            if (!celda) return;
            let linea = grid.querySelector('.prg-gantt-hoy-linea');
            if (!linea) { linea = document.createElement('div'); linea.className = 'prg-gantt-hoy-linea'; grid.appendChild(linea); }
            linea.style.left = (celda.offsetLeft + celda.offsetWidth / 2) + 'px';
            linea.style.height = grid.scrollHeight + 'px';
        };

        const refrescar = () => { dibujar(); dibujarHoy(); };
        window.prgGanttRefrescar = refrescar;
        if (chk) chk.addEventListener('change', dibujar);
        window.addEventListener('resize', refrescar);
        if (window.ResizeObserver) new ResizeObserver(refrescar).observe(grid);
        requestAnimationFrame(refrescar);
        window.addEventListener('load', refrescar);

        const btnHoy = document.getElementById('prg-gantt-hoy');
        if (btnHoy && scroll) {
            btnHoy.addEventListener('click', () => {
                const celda = grid.querySelector('.prg-semana-cab.semana-hoy');
                if (!celda) return;
                scroll.scrollTo({ left: Math.max(0, celda.offsetLeft - scroll.clientWidth / 2 + celda.offsetWidth / 2), behavior: 'smooth' });
            });
        }
    })();

    // ============ MENSAJES DE GUARDADO ============
    const flash = leerFlash();
    if (flash) setTimeout(() => toast(flash), 180);

    window.addEventListener('resize', () => {
        const barra = document.querySelector('.prg-filtros-detalles[open]');
        if (barra && window.innerWidth <= 768) barra.removeAttribute('open');
    }, { passive: true });
})();
