// Selector de materiales del paquete de submittal: buscador, filtros por
// especialidad y estado, acciones masivas y panel de seleccionados.
(() => {
    'use strict';
    const raiz = document.getElementById('sp-mat');
    if (!raiz) return;

    const $ = (sel, r = raiz) => r.querySelector(sel);
    const $$ = (sel, r = raiz) => Array.from(r.querySelectorAll(sel));
    const norm = (t) => String(t ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const buscar = $('#sp-mat-q');
    const estado = $('#sp-mat-estado');
    const lista = $('#sp-mat-lista');
    const sin = $('#sp-mat-sin');
    const resultado = $('#sp-mat-resultado');
    const chips = $$('.sp-mat-chip', raiz);
    const selLista = $('#sp-mat-sel-lista');
    const selVacio = $('#sp-mat-sel-vacio');
    const selCuenta = $('#sp-mat-sel-cuenta');
    const quitarTodos = $('#sp-mat-quitar-todos');
    const aviso = $('#sp-mat-aviso');
    const avisoTxt = $('#sp-mat-aviso-txt');
    const btnLimpiarBusca = $('[data-sp-limpiar-busca]', raiz);
    const tarjetas = $$('.sp-mat-card', raiz);

    tarjetas.forEach((c) => {
        c._texto = norm(c.dataset.buscar || '');
        c._input = c.querySelector('input[type="checkbox"]');
    });

    let espActual = '';
    let filtroEstado = 'todos';

    const seleccionadas = () => tarjetas.filter((c) => c._input.checked);
    const claves = (q) => norm(q).split(/\s+/).filter(Boolean);

    const pintarSeleccionados = () => {
        const sel = seleccionadas();
        if (selCuenta) selCuenta.textContent = sel.length;
        if (quitarTodos) quitarTodos.hidden = sel.length === 0;
        if (selLista) {
            selLista.innerHTML = sel.map((c) => {
                const noAp = c.dataset.noAp === '1';
                const ref = (c.dataset.referencia || '').trim() || 'Sin referencia';
                return '<div class="sp-mat-sel-item' + (noAp ? ' no-aprobado' : '') + '">' +
                    '<div class="sp-mat-sel-txt"><strong>' + esc(c.dataset.nombre) + '</strong><span class="mono">' + esc(ref) + '</span></div>' +
                    (noAp ? '<span class="sp-mat-sel-alerta" title="Material no aprobado por la normativa"><i class="fa-solid fa-triangle-exclamation"></i></span>' : '') +
                    '<button type="button" class="sp-mat-sel-x" data-sp-quitar="' + esc(c.dataset.id) + '" aria-label="Quitar ' + esc(c.dataset.nombre) + '" title="Quitar"><i class="fa-solid fa-xmark"></i></button>' +
                    '</div>';
            }).join('');
        }
        if (selVacio) selVacio.hidden = sel.length > 0;

        if (aviso) {
            const malos = sel.filter((c) => c.dataset.noAp === '1');
            aviso.hidden = malos.length === 0;
            if (malos.length && avisoTxt) {
                const nombres = malos.slice(0, 3).map((c) => c.dataset.nombre);
                const extra = malos.length > 3 ? '…' : '';
                avisoTxt.innerHTML = 'El paquete incluye <b>' + malos.length + '</b> material' + (malos.length === 1 ? '' : 'es') +
                    ' marcado' + (malos.length === 1 ? '' : 's') + ' como <b>NO APROBADO</b>' +
                    (nombres.length ? ': ' + esc(nombres.join(', ')) + extra : '') + '. Confirma para continuar con el envío.';
            }
        }
    };

    const coincide = (c, tokens) => {
        if (espActual && c.dataset.esp !== espActual) return false;
        if (filtroEstado === 'seleccionados' && !c._input.checked) return false;
        if (filtroEstado === 'pendientes' && c._input.checked) return false;
        if (filtroEstado === 'no_aprobados' && c.dataset.noAp !== '1') return false;
        if (tokens.length && !tokens.every((t) => c._texto.includes(t))) return false;
        return true;
    };

    const pintar = () => {
        const tokens = claves(buscar ? buscar.value : '');
        let visibles = 0;
        tarjetas.forEach((c) => {
            const ok = coincide(c, tokens);
            c.hidden = !ok;
            if (ok) visibles++;
        });
        if (sin) sin.hidden = visibles > 0;
        if (lista) lista.hidden = visibles === 0;
        if (resultado) {
            const total = tarjetas.length;
            resultado.textContent = visibles === total
                ? total + (total === 1 ? ' material' : ' materiales')
                : 'Mostrando ' + visibles + ' de ' + total + ' materiales';
        }
        if (btnLimpiarBusca) btnLimpiarBusca.hidden = !buscar || buscar.value.trim() === '';
    };

    const refrescar = () => {
        tarjetas.forEach((c) => c.classList.toggle('marcado', c._input.checked));
        if (filtroEstado === 'seleccionados' || filtroEstado === 'pendientes') pintar();
        pintarSeleccionados();
    };

    const quitar = (id) => {
        const c = tarjetas.find((x) => x.dataset.id === String(id));
        if (!c) return;
        c._input.checked = false;
        refrescar();
    };

    const limpiarFiltros = () => {
        if (buscar) buscar.value = '';
        if (estado) { estado.value = 'todos'; filtroEstado = 'todos'; }
        espActual = '';
        chips.forEach((x, i) => {
            const on = i === 0;
            x.classList.toggle('activo', on);
            x.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        pintar();
    };

    if (selLista) {
        selLista.addEventListener('click', (e) => {
            const b = e.target.closest('[data-sp-quitar]');
            if (!b) return;
            quitar(b.dataset.spQuitar);
        });
    }

    tarjetas.forEach((c) => c._input.addEventListener('change', refrescar));

    if (buscar) {
        buscar.addEventListener('input', pintar);
        buscar.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && buscar.value) {
                e.preventDefault();
                e.stopPropagation();
                buscar.value = '';
                pintar();
            }
        });
    }
    if (btnLimpiarBusca) {
        btnLimpiarBusca.addEventListener('click', () => {
            if (buscar) { buscar.value = ''; buscar.focus(); }
            pintar();
        });
    }
    if (estado) {
        estado.addEventListener('change', () => {
            filtroEstado = estado.value;
            pintar();
        });
    }
    chips.forEach((ch) => ch.addEventListener('click', () => {
        espActual = ch.dataset.spEsp || '';
        chips.forEach((x) => {
            const on = x === ch;
            x.classList.toggle('activo', on);
            x.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        pintar();
    }));

    $$('[data-sp-accion]', raiz).forEach((b) => b.addEventListener('click', () => {
        const accion = b.dataset.spAccion;
        if (accion === 'todos' || accion === 'ninguno') {
            const marcar = accion === 'todos';
            tarjetas.forEach((c) => { if (!c.hidden) c._input.checked = marcar; });
            refrescar();
        } else if (accion === 'quitar-todos') {
            tarjetas.forEach((c) => { c._input.checked = false; });
            refrescar();
        }
    }));
    $$('[data-sp-limpiar]', raiz).forEach((b) => b.addEventListener('click', limpiarFiltros));

    refrescar();
    pintar();
})();
