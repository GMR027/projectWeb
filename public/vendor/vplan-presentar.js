// Vplan: láminas a pantalla completa, una tras otra (flechas, clic en los lados, deslizar), con zoom.
// `VplanPresentar(D, pedirHoja)` sirve también a las láminas guardadas sin conexión; desde la lámina se piden al servidor.
(function () {
    const Z = [1, 1.5, 2, 3, 4, 6];
    let D = null, traer = null, cache = new Map(), i = 0, z = 1, caja = null, hoja = null, lienzo = null, turno = 0, x0 = null, previo = null;

    const pedir = id => {
        const g = cache.get(id);
        if (g && Date.now() - g.t < 60000) return g.p;
        const p = traer(id);
        cache.set(id, { t: Date.now(), p });
        p.catch(() => cache.delete(id));
        return p;
    };
    // La hoja se dibuja siempre a 1200 px o más y se escala: hay medidas mínimas (rombos, bordes) que no caben en un celular
    function medir(ajustar) {
        const s = lienzo && lienzo.firstElementChild;
        if (!s) return;
        const k = +s.dataset.ancho / +s.dataset.alto, w = Math.min(hoja.clientWidth, hoja.clientHeight * k), W = Math.max(w, 1200);
        lienzo.style.width = w * z + 'px'; lienzo.style.height = w / k * z + 'px';
        s.style.minWidth = '0'; s.style.width = W + 'px'; s.style.transform = 'scale(' + w * z / W + ')';
        hoja.classList.toggle('vp-pre-zoom', z > 1);
        caja.querySelector('[data-pre="menos"]').disabled = z <= Z[0];
        caja.querySelector('[data-pre="mas"]').disabled = z >= Z[Z.length - 1];
        if (ajustar && window.vplanAjustarEn) window.vplanAjustarEn(s);
    }
    /** Cambia el zoom dejando quieto el punto (cx, cy) de la pantalla */
    function acercar(n, cx, cy) {
        const r = lienzo.getBoundingClientRect(), h = hoja.getBoundingClientRect();
        if (cx == null) { cx = h.left + h.width / 2; cy = h.top + h.height / 2; }
        const px = (cx - r.left) / r.width, py = (cy - r.top) / r.height;
        z = Math.max(Z[0], Math.min(Z[Z.length - 1], n));
        medir();
        const b = lienzo.getBoundingClientRect();
        hoja.scrollLeft += b.left + px * b.width - cx;
        hoja.scrollTop += b.top + py * b.height - cy;
    }
    const paso = d => acercar(d > 0 ? Z.find(x => x > z + .01) || z : [...Z].reverse().find(x => x < z - .01) || z);
    async function mostrar(n) {
        i = Math.max(0, Math.min(D.laminas.length - 1, n));
        const mio = ++turno, l = D.laminas[i];
        caja.querySelector('.vp-pre-num').textContent = (i + 1) + ' / ' + D.laminas.length;
        caja.querySelector('.vp-pre-tit').textContent = l.titulo;
        caja.querySelector('[data-pre="ant"]').disabled = i === 0;
        caja.querySelector('[data-pre="sig"]').disabled = i === D.laminas.length - 1;
        hoja.setAttribute('aria-busy', 'true');
        let d;
        try { d = await pedir(l.id); } catch (e) {
            if (mio === turno && caja) { const p = document.createElement('p'); p.className = 'vp-pre-error'; p.textContent = D.error; lienzo.replaceChildren(p); lienzo.removeAttribute('style'); hoja.removeAttribute('aria-busy'); }
            return;
        }
        if (mio !== turno || !caja) return;
        const t = document.createElement('template');
        t.innerHTML = d.html;
        const s = t.content.querySelector('.vp-sheet');
        s.removeAttribute('id');   // la página ya tiene la suya
        s.querySelectorAll('[id]').forEach(e => { if (!e.closest('svg')) e.removeAttribute('id'); });
        s.dataset.ancho = d.tamano.ancho_mm; s.dataset.alto = d.tamano.alto_mm;
        z = 1;
        lienzo.replaceChildren(s);
        hoja.removeAttribute('aria-busy');
        medir(true);
        if (D.laminas[i + 1]) pedir(D.laminas[i + 1].id).catch(() => {});
    }
    const teclas = e => {
        const av = { ArrowRight: 1, ArrowDown: 1, PageDown: 1, ' ': 1, ArrowLeft: -1, ArrowUp: -1, PageUp: -1 }[e.key];
        if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); cerrar(); return; }
        if (e.key === 'Tab' || ((e.key === ' ' || e.key === 'Enter') && e.target.closest && e.target.closest('button'))) return;
        e.stopImmediatePropagation();   // los atajos de la lámina de abajo no deben responder
        if (z > 1 && e.key.startsWith('Arrow')) { hoja.scrollBy({ left: { ArrowRight: 90, ArrowLeft: -90 }[e.key] || 0, top: { ArrowDown: 90, ArrowUp: -90 }[e.key] || 0 }); e.preventDefault(); return; }
        if (av) { e.preventDefault(); mostrar(i + av); } else if (e.key === 'Home') mostrar(0); else if (e.key === 'End') mostrar(D.laminas.length - 1);
        else if (!e.ctrlKey && !e.metaKey && (e.key === '+' || e.key === '-')) paso(e.key === '+' ? 1 : -1); else if (e.key === '0') acercar(1);
    };
    const pantalla = () => { if (caja && !document.fullscreenElement) cerrar(); };
    const alMedir = () => medir();
    function abrir(datos, fuente) {
        if (caja) return;
        D = datos; traer = fuente; cache = new Map(); z = 1;
        previo = document.activeElement;
        const bt = (k, ico) => '<button type="button" data-pre="' + k + '"><i class="fa-solid ' + ico + '"></i></button>';
        caja = document.createElement('div');
        caja.className = 'vp-pre'; caja.setAttribute('role', 'dialog'); caja.setAttribute('aria-modal', 'true'); caja.setAttribute('aria-label', D.nombre);
        caja.innerHTML = '<div class="vp-pre-hoja"><div class="vp-pre-lienzo"></div></div><div class="vp-pre-barra">' + bt('ant', 'fa-chevron-left') + '<span class="vp-pre-num mono" aria-live="polite"></span>' + bt('sig', 'fa-chevron-right') +
            '<strong class="vp-pre-tit"></strong>' + bt('menos', 'fa-magnifying-glass-minus') + bt('mas', 'fa-magnifying-glass-plus') + bt('cerrar', 'fa-xmark') + '</div>';
        caja.querySelectorAll('[data-pre]').forEach(b => { b.setAttribute('aria-label', D[b.dataset.pre]); b.title = D[b.dataset.pre]; });
        document.body.append(caja);
        document.body.classList.add('vp-sin-scroll');
        hoja = caja.querySelector('.vp-pre-hoja'); lienzo = hoja.firstElementChild;
        let toque = false, pellizco = false;
        caja.addEventListener('click', e => {
            const b = e.target.closest('[data-pre]');
            if (b) return ({ cerrar, ant: () => mostrar(i - 1), sig: () => mostrar(i + 1), menos: () => paso(-1), mas: () => paso(1) })[b.dataset.pre]();
            if (e.target.closest('.vp-pre-barra')) return;
            e.preventDefault();   // un enlace del plano no debe sacar de la presentación
            if (z > 1 || toque) return;   // con el dedo se pasa deslizando: el toque queda libre para el doble toque
            const x = e.clientX / innerWidth;
            if (x < .2) mostrar(i - 1); else if (x > .8) mostrar(i + 1);
        });
        caja.addEventListener('pointerdown', e => { toque = e.pointerType === 'touch'; x0 = toque && e.isPrimary && z === 1 ? e.clientX : null; pellizco = !e.isPrimary; });
        caja.addEventListener('pointerup', e => { if (x0 !== null && !pellizco && e.isPrimary && Math.abs(e.clientX - x0) > 60) mostrar(i + (e.clientX < x0 ? 1 : -1)); if (e.isPrimary) x0 = null; });
        if (window.GestosLienzo) window.GestosLienzo.montar(hoja, { zoomActual: () => z, min: 1, max: 6, alMover: g => acercar(g.z, g.cx, g.cy), alDobleToque: (x, y) => acercar(z > 1 ? 1 : 2.5, x, y) });
        window.addEventListener('keydown', teclas, true);
        window.addEventListener('resize', alMedir);
        if (caja.requestFullscreen) caja.requestFullscreen().then(() => document.addEventListener('fullscreenchange', pantalla), () => {});   // sin pantalla completa (iPhone) ocupa la ventana
        caja.querySelector('[data-pre="sig"]').focus();
        mostrar(Math.max(0, D.laminas.findIndex(l => l.id === D.actual)));
    }
    function cerrar() {
        if (!caja) return;
        document.removeEventListener('fullscreenchange', pantalla);
        window.removeEventListener('keydown', teclas, true);
        window.removeEventListener('resize', alMedir);
        if (document.fullscreenElement) document.exitFullscreen().catch(() => {});
        caja.remove(); caja = hoja = lienzo = null; turno++;
        document.body.classList.remove('vp-sin-scroll');
        if (previo && previo.focus) previo.focus();
    }
    window.VplanPresentar = abrir;

    const boton = document.getElementById('vp-presentar');
    if (boton) boton.addEventListener('click', () => {
        const d = JSON.parse(boton.dataset.presentar);
        abrir(d, id => fetch('/api/vplan/hoja?' + new URLSearchParams({ proyecto: d.proyecto, id, lectura: 1 })).then(r => r.json()).then(x => { if (!x.success) throw new Error(x.error); return x; }));
    });
})();
