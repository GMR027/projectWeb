// Vplan sin conexión: guarda en este equipo las láminas visibles de un Vplan (hoja, imágenes y la página que las muestra).
// Es una copia de solo lectura: caduca a los 15 días y se borra al cerrar sesión (src/js/offline.js) o al perder el acceso.
(function () {
    const CACHE = 'pwvplan-1', PAGINA = '/vplan/sin-conexion', DATOS = PAGINA + '/datos/';
    const soportado = () => !!(window.caches && 'serviceWorker' in navigator && window.isSecureContext);
    const api = (proyecto, id, extra) => fetch('/api/vplan/sin-conexion?' + new URLSearchParams({ proyecto, id, ...extra }), { headers: { Accept: 'application/json' } });
    const abrir = () => caches.open(CACHE);

    async function lista() {
        if (!soportado() || !(await caches.has(CACHE))) return [];
        const c = await abrir(), out = [];
        for (const r of await c.keys()) {
            if (!new URL(r.url).pathname.startsWith(DATOS)) continue;
            const d = await (await c.match(r)).json().catch(() => null);
            if (!d || Date.parse(d.caduca) < Date.now()) { await c.delete(r); continue; }
            out.push(d);
        }
        return out.sort((a, b) => (a.proyecto + a.vplan).localeCompare(b.proyecto + b.vplan));
    }
    /** Quita las imágenes que ya no usa ninguna copia; sin copias, se borra todo */
    async function podar() {
        const l = await lista();
        if (!l.length) return caches.delete(CACHE);
        const sirve = new Set([PAGINA, ...l.map(d => DATOS + d.id), ...l.flatMap(d => d.archivos)]), c = await abrir();
        for (const r of await c.keys()) { const u = new URL(r.url); if (!sirve.has(u.pathname + u.search)) await c.delete(r); }
    }
    async function borrar(id) { if (soportado() && await caches.has(CACHE)) { await (await abrir()).delete(DATOS + id); await podar(); } }

    /** La página que muestra las copias y todo lo que carga: estilos, letras y scripts */
    async function piezas(c) {
        const r = await fetch(PAGINA, { cache: 'no-store' });
        if (!r.ok || r.redirected) throw new Error('sesion');
        const html = await r.clone().text(), doc = new DOMParser().parseFromString(html, 'text/html');
        const urls = [...doc.querySelectorAll('link[rel=stylesheet],link[rel=icon],script[src]')].map(x => x.getAttribute('href') || x.getAttribute('src'));
        const letras = [];
        for (const u of urls.filter(x => /\.css(\?|$)/.test(x))) {
            const t = await (await fetch(u)).text();
            for (const m of t.matchAll(/url\(["']?([^"')]+\.woff2[^"')]*)["']?\)/g)) { const f = new URL(m[1], new URL(u, location.href)); letras.push(f.pathname + f.search); }
        }
        await c.put(PAGINA, r);
        return [...urls, ...letras];
    }

    async function guardar(proyecto, id, avance) {
        const r = await api(proyecto, id), d = await r.json().catch(() => ({}));
        if (!r.ok || !d.success) { if (r.status === 404) await borrar(id); throw new Error(d.error || 'sesion'); }
        const c = await abrir();
        const base = await piezas(c), todos = [...new Set([...base, ...d.imagenes])];
        let hechos = 0, faltan = 0;
        const cola = todos.slice(), trabajar = async () => {
            for (let u; (u = cola.shift());) {
                try {
                    const x = await fetch(u);
                    if (x.ok && !x.redirected) await c.put(u, x); else faltan++;
                } catch (e) { if (e && e.name === 'QuotaExceededError') throw e; faltan++; }
                if (avance) avance(++hechos, todos.length);
            }
        };
        try { await Promise.all([trabajar(), trabajar(), trabajar(), trabajar()]); } catch (e) { await podar(); throw e; }
        if (!navigator.onLine) { await podar(); throw new Error('red'); }
        // Los datos van al final: si algo se interrumpe no queda una copia a medias
        const dato = { ...d, archivos: todos, faltan };
        await c.put(DATOS + id, new Response(JSON.stringify(dato), { headers: { 'Content-Type': 'application/json' } }));
        await podar();
        await navigator.serviceWorker.register('/sw-vplan.js', { scope: PAGINA });
        if (navigator.storage && navigator.storage.persist) navigator.storage.persist().catch(() => {});
        return dato;
    }

    /** Con red: borra las copias de otro usuario, de una sesión cerrada desde fuera o de un Vplan al que ya no hay acceso */
    async function revisar() {
        if (!navigator.onLine) return;
        for (const d of await lista()) {
            try {
                const r = await api(d.proyecto_id, d.id, { acceso: 1 }), x = await r.json();
                if (x.codigo === 'sesion_revocada') return void await caches.delete(CACHE);
                if (r.status === 404 || (x.success && x.usuario !== d.usuario)) await borrar(d.id);
            } catch (e) { return; }   // sin red de verdad, o la sesión caducó: la copia se conserva
        }
    }
    window.VplanLocal = { soportado, lista, guardar, borrar, revisar };

    // Botón de la página del Vplan
    const caja = document.getElementById('vp-local');
    if (!caja) return;
    if (!soportado()) { caja.hidden = true; return; }
    const T = JSON.parse(caja.dataset.textos), id = +caja.dataset.id, bt = caja.querySelector('button'), est = document.getElementById('vp-local-estado');
    const pintar = async () => {
        const d = (await lista()).find(x => x.id === id);
        bt.querySelector('span').textContent = d ? T.actualizar : T.guardar;
        est.hidden = !d;
        if (d) est.innerHTML = '<i class="fa-solid fa-circle-check"></i> ' + T.guardado + ' ' + new Date(d.fecha).toLocaleString(document.documentElement.lang || 'es', { dateStyle: 'medium', timeStyle: 'short' }) +
            (d.faltan ? ' · ' + T.faltan.replace('{n}', d.faltan) : '') + ' · <a href="' + PAGINA + '">' + T.ver + '</a> · <button type="button" class="enlace-boton" data-quitar>' + T.quitar + '</button>';
    };
    bt.addEventListener('click', async () => {
        bt.disabled = true; est.hidden = false;
        try { await guardar(+caja.dataset.proyecto, id, (a, b) => { est.textContent = T.bajando + ' ' + a + ' / ' + b; }); await pintar(); } catch (e) {
            est.textContent = e.name === 'QuotaExceededError' ? T.espacio : (['sesion', 'red'].includes(e.message) || e instanceof TypeError ? T.error : e.message);
        } finally { bt.disabled = false; }
    });
    est.addEventListener('click', async e => { if (e.target.closest('[data-quitar]')) { await borrar(id); await pintar(); } });
    revisar().then(pintar, pintar);
})();
