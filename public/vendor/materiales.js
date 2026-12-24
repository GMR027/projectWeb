/* Catálogo de materiales — modal rápida, vista previa y especificaciones */
(function () {
    'use strict';

    const $ = (sel, ctx) => (ctx || document).querySelector(sel);
    const $$ = (sel, ctx) => Array.from((ctx || document).querySelectorAll(sel));

    // ============ MODAL DE ALTA RÁPIDA ============
    (function () {
        const modal = document.getElementById('mat-modal-crear');
        const frame = document.getElementById('mat-modal-frame');
        if (!modal || !frame) return;
        const cargando = document.getElementById('mat-modal-cargando');
        let focoPrevio = null;

        const abrir = (url) => {
            if (!url) return;
            focoPrevio = document.activeElement;
            if (cargando) cargando.hidden = false;
            frame.hidden = true;
            frame.src = url;
            modal.classList.add('abierto');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('mat-modal-abierto');
            setTimeout(() => { const x = document.getElementById('mat-modal-cerrar'); if (x) x.focus(); }, 60);
        };
        const cerrar = () => {
            modal.classList.remove('abierto');
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('mat-modal-abierto');
            frame.src = 'about:blank';
            if (focoPrevio && document.contains(focoPrevio)) focoPrevio.focus();
            focoPrevio = null;
        };

        document.addEventListener('click', (e) => {
            const a = e.target.closest('[data-material-modal-url]');
            if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
            e.preventDefault();
            abrir(a.dataset.materialModalUrl);
        });
        document.getElementById('mat-modal-cerrar')?.addEventListener('click', cerrar);
        modal.addEventListener('click', (e) => { if (e.target === modal) cerrar(); });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal.classList.contains('abierto')) { e.preventDefault(); cerrar(); }
            if (e.key === 'Tab' && modal.classList.contains('abierto')) {
                const focos = $$('button, [href], iframe, [tabindex]:not([tabindex="-1"])', modal)
                    .filter((el) => !el.disabled && el.offsetParent !== null);
                if (!focos.length) return;
                const primero = focos[0], ultimo = focos[focos.length - 1];
                if (e.shiftKey && document.activeElement === primero) { e.preventDefault(); ultimo.focus(); }
                else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus(); }
            }
        });

        frame.addEventListener('load', () => {
            if (frame.src === 'about:blank') return;
            if (cargando) cargando.hidden = true;
            frame.hidden = false;
        });

        window.addEventListener('message', (e) => {
            if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data) return;
            if (e.data.tipo === 'cerrar-modal') { cerrar(); return; }
            if (e.data.tipo !== 'material-guardado') return;
            const destino = typeof e.data.destino === 'string' ? e.data.destino : '';
            if (destino) location.href = destino;
            else location.reload();
        });
    })();

    // ============ VISTA PREVIA Y CHECKLIST ============
    (function () {
        const form = document.querySelector('[data-mat-form]');
        if (!form) return;
        const q = (sel) => document.querySelector(sel);
        const val = (id) => {
            const el = document.getElementById(id);
            return el ? String(el.value || '').trim() : '';
        };
        const fecha = (iso) => {
            if (!iso) return '—';
            const p = iso.split('-');
            return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : iso;
        };
        const dinero = (n) => {
            const v = Number(n);
            if (!Number.isFinite(v) || v <= 0) return '—';
            return '$' + v.toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
        const textoSelect = (id) => {
            const el = document.getElementById(id);
            if (!el) return '';
            return el.options[el.selectedIndex]?.textContent?.trim() || '';
        };
        const marcar = (sel, valor) => {
            const el = q(sel);
            if (el && !el.matches('input, select, textarea')) el.textContent = valor || '—';
        };

        let imagenUrl = '';
        const actualizarImagen = () => {
            const img = q('[data-mat-preview-img]');
            const vacio = q('[data-mat-preview-vacio]');
            if (!img || !vacio) return;
            if (document.querySelector('input[name="quitar_imagen"]')?.checked) {
                img.hidden = true;
                vacio.hidden = false;
                return;
            }
            if (imagenUrl) {
                img.src = imagenUrl;
                img.hidden = false;
                vacio.hidden = true;
            } else if (img.dataset.inicial) {
                img.src = img.dataset.inicial;
                img.hidden = false;
                vacio.hidden = true;
            } else {
                img.removeAttribute('src');
                img.hidden = true;
                vacio.hidden = false;
            }
        };

        const actualizar = () => {
            actualizarImagen();
            const partes = ['nombre_base', 'marca', 'modelo', 'valor_extra'].map(val).filter(Boolean);
            const nombre = partes.join(' ');
            $$('[data-mat-nombre-previo]').forEach((el) => { el.textContent = nombre || '—'; });
            marcar('[data-mat-preview-nombre]', nombre || 'Nombre del material');

            const esp = textoSelect('especialidad') || 'Sin especialidad';
            marcar('[data-mat-preview-especialidad]', esp);
            const chipEsp = q('[data-mat-chip-especialidad] span');
            if (chipEsp) chipEsp.textContent = esp;
            q('[data-mat-chip-especialidad]')?.classList.toggle('is-warning', !val('especialidad'));
            q('[data-mat-preview-especialidad]')?.classList.toggle('is-warning', !val('especialidad'));

            const compra = textoSelect('compra') || 'Pendiente';
            marcar('[data-mat-preview-compra]', compra);
            const chipCompra = q('[data-mat-chip-compra] span');
            if (chipCompra) chipCompra.textContent = compra;
            const chipCompraBox = q('[data-mat-chip-compra]');
            if (chipCompraBox) {
                chipCompraBox.classList.toggle('is-success', val('compra') === 'comprado');
                chipCompraBox.classList.toggle('is-warning', val('compra') !== 'comprado');
            }
            const prevCompra = q('.mat-preview [data-mat-preview-compra]');
            if (prevCompra) {
                prevCompra.classList.toggle('is-success', val('compra') === 'comprado');
                prevCompra.classList.toggle('is-warning', val('compra') !== 'comprado');
            }
            marcar('[data-mat-preview-cantidad]', val('cantidad'));
            marcar('[data-mat-preview-unidad]', val('unidad'));
            marcar('[data-mat-preview-costo]', dinero(val('costo_unitario')));
            marcar('[data-mat-preview-fecha-compra]', fecha(val('fecha_compra_prog')));
            marcar('[data-mat-preview-fecha-entrega]', fecha(val('fecha_entrega_prog')));
            marcar('[data-mat-preview-fecha-real]', fecha(val('fecha_entrega_real')));

            const checks = {
                nombre: val('nombre_base') !== '',
                especialidad: val('especialidad') !== '',
                inventario: val('cantidad') !== '' && val('unidad') !== '',
                imagen: !document.querySelector('input[name="quitar_imagen"]')?.checked
                    && (!!document.getElementById('imagen')?.files?.length || q('[data-mat-check="imagen"]')?.dataset.matCheckInicial === '1'),
                ficha: !document.querySelector('input[name="quitar_ficha"]')?.checked
                    && (!!document.getElementById('ficha_tecnica')?.files?.length || q('[data-mat-check="ficha"]')?.dataset.matCheckInicial === '1')
            };
            let hechos = 0;
            Object.entries(checks).forEach(([k, ok]) => {
                const li = q('[data-mat-check="' + k + '"]');
                if (li) li.classList.toggle('is-ok', !!ok);
                if (ok) hechos++;
            });
            const num = q('[data-mat-check-num]');
            const barra = q('[data-mat-check-barra]');
            if (num) num.textContent = hechos + '/5';
            if (barra) barra.style.width = (hechos / 5 * 100) + '%';
        };

        form.addEventListener('input', actualizar);
        form.addEventListener('change', (e) => {
            if (e.target && e.target.id === 'imagen' && e.target.files && e.target.files[0]) {
                if (imagenUrl) URL.revokeObjectURL(imagenUrl);
                imagenUrl = URL.createObjectURL(e.target.files[0]);
                actualizarImagen();
            }
            actualizar();
        });
        const dirty = q('[data-mat-dirty]');
        if (dirty) {
            const mostrar = () => { dirty.hidden = false; };
            form.addEventListener('input', mostrar);
            form.addEventListener('change', mostrar);
        }
        actualizar();
    })();

    // ============ ESPECIFICACIONES: AGREGAR Y QUITAR FILAS ============
    (function () {
        const tpl = document.getElementById('mat-atributo-plantilla');
        const cuerpo = document.querySelector('[data-mat-atributos-cuerpo]');
        const agregar = document.getElementById('mat-atributo-agregar');
        if (!tpl || !cuerpo || !agregar) return;
        agregar.addEventListener('click', () => {
            cuerpo.appendChild(tpl.content.cloneNode(true));
            const filas = cuerpo.querySelectorAll('[data-mat-atributo]');
            filas[filas.length - 1]?.querySelector('input, select')?.focus();
        });
        document.addEventListener('click', (e) => {
            const b = e.target.closest('[data-mat-quitar-atributo]');
            if (!b) return;
            e.preventDefault();
            b.closest('[data-mat-atributo]')?.remove();
        });
    })();
})();
