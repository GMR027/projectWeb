/* Navegador de láminas del Vplan: plegado, búsqueda, vista miniaturas/lista y vista previa ampliada. */
(function () {
    'use strict';

    const nav = document.getElementById('vp-nav');
    if (!nav) return;
    const shell = document.getElementById('vp-shell');
    const abrir = document.getElementById('vp-nav-abrir');
    const lista = nav.querySelector('.vp-nav-lista');
    const buscar = document.getElementById('vp-nav-buscar');
    const bVista = document.getElementById('vp-nav-vista');
    const prev = document.getElementById('vp-nav-prev');
    const prevMini = document.getElementById('vp-nav-prev-mini');
    const prevNombre = document.getElementById('vp-nav-prev-nombre');
    const prevMeta = document.getElementById('vp-nav-prev-meta');
    const fino = window.matchMedia('(hover: hover) and (pointer: fine)');

    function ocultarPreview() {
        if (!prev) return;
        prev.hidden = true;
        if (prevMini) prevMini.innerHTML = '';
    }

    // ---- Plegar / mostrar el panel ----
    function poner(oculto) {
        if (!shell) return;
        shell.classList.toggle('vp-nav-oculta', oculto);
        if (abrir) abrir.hidden = !oculto;
        document.querySelectorAll('[data-vp-nav-toggle]').forEach(b => b.setAttribute('aria-pressed', oculto ? 'false' : 'true'));
        try { localStorage.setItem('vp-nav-oculta', oculto ? '1' : '0'); } catch (_) { /* sin almacenamiento */ }
        if (oculto) ocultarPreview();
    }

    let ini = null;
    try { ini = localStorage.getItem('vp-nav-oculta'); } catch (_) { /* idem */ }
    poner(ini === null ? nav.dataset.navInicial === '1' : ini === '1');

    const cerrar = document.getElementById('vp-nav-cerrar');
    if (cerrar) cerrar.addEventListener('click', () => poner(true));
    if (abrir) abrir.addEventListener('click', () => poner(false));
    document.querySelectorAll('[data-vp-nav-toggle]').forEach(b => b.addEventListener('click', () => {
        if (shell) poner(!shell.classList.contains('vp-nav-oculta'));
    }));

    // ---- Vista miniaturas (2 columnas) o lista ----
    function pintarVista(v) {
        const grid = v !== 'lista';
        nav.classList.toggle('vp-nav-grid', grid);
        if (bVista) {
            const i = bVista.querySelector('i');
            if (i) i.className = grid ? 'fa-solid fa-list' : 'fa-solid fa-table-cells-large';
            const txt = grid ? 'Cambiar a vista de lista' : 'Cambiar a vista de miniaturas';
            bVista.title = txt;
            bVista.setAttribute('aria-label', txt);
        }
        try { localStorage.setItem('vp-nav-vista', grid ? 'grid' : 'lista'); } catch (_) { /* idem */ }
    }

    let vista = null;
    try { vista = localStorage.getItem('vp-nav-vista'); } catch (_) { /* idem */ }
    pintarVista(vista === 'lista' ? 'lista' : 'grid');
    if (bVista) bVista.addEventListener('click', () => {
        pintarVista(nav.classList.contains('vp-nav-grid') ? 'lista' : 'grid');
        ocultarPreview();
    });

    // ---- Buscar: oculta láminas y los grupos que se quedan sin resultados ----
    if (buscar) buscar.addEventListener('input', () => {
        const t = buscar.value.trim().toLowerCase();
        ocultarPreview();
        nav.querySelectorAll('.vp-nav-item').forEach(a => {
            a.hidden = t !== '' && !(a.dataset.titulo || '').includes(t);
        });
        nav.querySelectorAll('.vp-nav-grupo').forEach(h => {
            if (!t) { h.hidden = false; return; }
            let el = h.nextElementSibling, hay = false;
            while (el && !el.classList.contains('vp-nav-grupo')) {
                if (el.classList.contains('vp-nav-item') && !el.hidden) { hay = true; break; }
                el = el.nextElementSibling;
            }
            h.hidden = !hay;
        });
    });

    // ---- La lámina activa se ve dentro de la lista sin arrastrar la página entera ----
    const act = nav.querySelector('.vp-nav-item.activa');
    if (act && lista) {
        const a = act.getBoundingClientRect(), l = lista.getBoundingClientRect();
        if (a.top < l.top || a.bottom > l.bottom) lista.scrollTop += a.top - l.top - 8;
    }

    // ---- La otra lámina se abre en el modo en el que se está AHORA ----
    nav.querySelectorAll('.vp-nav-item').forEach(a => a.addEventListener('click', () => {
        const m = (window.LienzoModos && window.LienzoModos.actual()) || '';
        if (!m) return;
        try {
            const u = new URL(a.href, location.origin);
            u.searchParams.delete('diseno');
            if (m === 'ver') u.searchParams.delete('modo'); else u.searchParams.set('modo', m);
            a.href = u.pathname + '?' + u.searchParams.toString();
        } catch (_) { /* URL rara: se deja como está */ }
    }));

    // ---- Vista previa ampliada (solo ratón/lápiz; en táctil no molesta) ----
    function mostrarPreview(item) {
        if (!prev || !prevMini || !fino.matches || item.hidden) return;
        const mini = item.querySelector('.vp-nav-mini') || item.querySelector('.vp-mh');
        if (!mini) return;

        const clon = mini.cloneNode(true);
        clon.querySelectorAll('img').forEach(img => { img.loading = 'eager'; });
        prevMini.replaceChildren(clon);
        if (prevNombre) prevNombre.textContent = item.dataset.nombre || '';
        if (prevMeta) prevMeta.textContent = item.dataset.meta || '';

        // El ancho se adapta a la proporción de la hoja para que una lámina vertical no se salga de la pantalla.
        const ar = parseFloat(item.dataset.ar || '') || 1.5;
        const altoMax = Math.max(180, window.innerHeight - 150);
        const anchoMini = Math.min(340, altoMax * ar);
        prev.style.width = Math.max(220, Math.round(anchoMini) + 20) + 'px';
        prev.hidden = false;

        const r = item.getBoundingClientRect();
        const n = nav.getBoundingClientRect();
        const pw = prev.offsetWidth, ph = prev.offsetHeight;
        let left = n.right + 12;
        let top = r.top;

        if (left + pw > window.innerWidth - 12) {
            // Panel a todo el ancho (tablet): la vista previa se abre bajo la tarjeta, dentro de la pantalla.
            left = Math.max(12, Math.min(window.innerWidth - pw - 12, r.left));
            top = r.bottom + 8;
        }
        top = Math.max(12, Math.min(top, window.innerHeight - ph - 12));
        prev.style.left = left + 'px';
        prev.style.top = top + 'px';
    }

    if (fino.matches) {
        nav.querySelectorAll('.vp-nav-item').forEach(item => {
            item.addEventListener('pointerenter', () => mostrarPreview(item));
            item.addEventListener('pointerleave', ocultarPreview);
            item.addEventListener('focus', () => mostrarPreview(item));
            item.addEventListener('blur', ocultarPreview);
        });
    }
    document.addEventListener('scroll', ocultarPreview, true);
    window.addEventListener('resize', ocultarPreview);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') ocultarPreview(); });
})();
