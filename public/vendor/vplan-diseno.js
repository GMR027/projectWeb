/* Vplan · modo diseño: mueve y redimensiona los bloques de la lámina, gestiona capas y guías, inserta bloques/tablas/recovery,
   cambia el tamaño de la hoja y guarda.
   Datos que espera en window.VP_DISENO: { lamina, proyecto, volver, bloques, partidas, presets, tamano, tablas, tipos, guias, catalogo, recovery, etiquetasRecovery } */
(function () {
    'use strict';
    const D = window.VP_DISENO;
    const sheet = document.getElementById('vp-sheet');
    const panel = document.getElementById('vp-dis-campos');
    if (!D || !sheet || !panel) return;

    const $ = id => document.getElementById(id);
    const { esc, post, guardado, guarda, masCercano, renombrarEnLinea, listaOrdenable } = window.KitEdicion;
    const num = (v, d) => { const n = parseFloat(String(v).replace(',', '.')); return isFinite(n) ? n : d; };
    const redond = (v, d = 3) => Math.round(v * Math.pow(10, d)) / Math.pow(10, d);
    const ICONOS = { titulo: 'fa-heading', logo: 'fa-copyright', plano: 'fa-map', tareas: 'fa-list-check', tabla: 'fa-table', simbologia: 'fa-icons', imagen: 'fa-shapes', cajetin: 'fa-table-list', estampa: 'fa-wand-magic-sparkles', qr: 'fa-qrcode', schedule: 'fa-chart-gantt', supervisor: 'fa-user-tie', fecha: 'fa-calendar-day', texto: 'fa-font' };
    const UNICOS = ['schedule'];   // solo uno por lámina
    const SIN_COPIA = ['plano', 'schedule', 'tabla'];   // no se duplican: cada plano tiene su propia imagen y su dibujo
    const MAX_PLANOS = 12;
    const shell = $('vp-shell');

    let bloques = D.bloques.map(b => ({ ...b, config: { ...(b.config || {}) }, clave: String(b.id) }));
    let guias = (D.guias || []).map(g => ({ id: String(g.id), eje: g.eje, pos: +g.pos, visible: g.visible !== false, bloqueada: !!g.bloqueada, nombre: g.nombre || '' }));
    let tamano = { ...D.tamano };
    let seleccion = null;      // bloque; null si hay varios elegidos
    let grupo = [];            // todos los elegidos (con uno solo, también está aquí)
    let sumando = false;       // «Elegir varios»: cada toque suma o quita (para pantallas táctiles)
    let guiaSel = null;        // guía
    let sucio = false;
    let nuevoN = 0;
    const opts = { rejilla: true, iman: true, guias: true, reglas: !(window.GestosLienzo && GestosLienzo.esTactil()) };
    try { Object.assign(opts, JSON.parse(guardado('vp-dis-opts', '{}'))); } catch (_) { /* valores por defecto */ }

    const marcarSucio = () => { sucio = true; $('vp-dis-guardar').classList.add('vp-pendiente'); $('vp-dis-msg').textContent = 'Cambios sin guardar'; };
    // Aviso antes de perder el diseño sin guardar (al cerrar la pestaña o navegar a otra página)
    window.addEventListener('beforeunload', e => { if (!sucio) return; e.preventDefault(); e.returnValue = ''; });

    const porClave = k => bloques.find(b => b.clave === k);
    const elDe = b => sheet.querySelector('.vp-blk[data-clave="' + b.clave + '"]');
    const mm = () => ({ w: tamano.ancho_mm, h: tamano.alto_mm });
    const aCm = (pct, eje) => redond(pct / 100 * (eje === 'x' ? mm().w : mm().h) / 10, 2);
    const dePct = (cm, eje) => cm * 10 / (eje === 'x' ? mm().w : mm().h) * 100;
    const nombreDe = b => (b.config.nombre || '').trim() || D.tipos[b.tipo] || b.tipo;
    const normalizarZ = () => { bloques.sort((a, b) => a.z - b.z).forEach((b, i) => { b.z = i; }); };
    normalizarZ();

    // ---- Preparar los bloques que ya están en la página (una capa encima para moverlos sin tocar sus campos) ----
    const asegurarCapa = (b, el) => {
        el.dataset.clave = b.clave;
        el.querySelectorAll(':scope > .vp-ov').forEach(x => x.remove());
        const ov = document.createElement('div');
        ov.className = 'vp-ov';
        ov.innerHTML = '<span class="vp-ov-etq">' + esc(nombreDe(b)) + '</span>' + ['n', 's', 'e', 'w', 'ne', 'nw', 'se', 'sw'].map(h => '<i class="vp-h vp-h-' + h + '" data-h="' + h + '"></i>').join('');
        el.appendChild(ov);
        el.classList.toggle('vp-bloq', !!b.config.bloqueado);
    };
    sheet.querySelectorAll('.vp-blk').forEach(el => { const b = bloques.find(x => x.clave === el.dataset.id); if (b) asegurarCapa(b, el); });

    // ---- Techo de la letra: al cambiar el tamaño de un bloque (o de la hoja) el servidor recalcula la
    // misma letra que usarán la vista y el PDF, para ver en el modo diseño el tamaño real sin guardar ----
    let escalaReloj = null, escalaFirma = '';
    const firmasEscala = () => tamano.ancho_mm + 'x' + tamano.alto_mm + '|' +
        bloques.filter(b => b.tipo === 'tareas' || b.tipo === 'tabla').map(b => b.clave + ':' + b.w + 'x' + b.h).join(',');
    const pedirEscala = () => {
        const firma = firmasEscala();
        if (firma === escalaFirma) return;
        clearTimeout(escalaReloj);
        escalaReloj = setTimeout(async () => {
            const rel = bloques.filter(b => b.tipo === 'tareas' || b.tipo === 'tabla');
            escalaFirma = firma;
            if (!rel.length) return;
            try {
                const fd = new FormData();
                fd.append('lamina', D.lamina);
                fd.append('ancho', tamano.ancho_mm);
                fd.append('alto', tamano.alto_mm);
                fd.append('bloques', JSON.stringify(rel.map(b => ({ clave: b.clave, tipo: b.tipo, x: b.x, y: b.y, w: b.w, h: b.h, config: b.config }))));
                const r = await (await fetch('/api/vplan/diseno/escala', { method: 'POST', body: fd })).json();
                if (!r.success || !r.escala) return;
                rel.forEach(b => {
                    const max = r.escala[b.clave];
                    const el = elDe(b);
                    const tab = el && el.querySelector(':scope > .vp-tab');
                    if (!max || !tab) return;
                    tab.style.setProperty('--vp-max', max);
                    if (window.vplanAjustar) window.vplanAjustar(el);
                });
            } catch (e) { /* sin conexión: el tamaño real se verá al guardar */ }
        }, 300);
    };

    const aplicar = b => {
        const el = elDe(b);
        if (!el) return;
        el.style.left = b.x + '%'; el.style.top = b.y + '%'; el.style.width = b.w + '%'; el.style.height = b.h + '%'; el.style.zIndex = b.z;
        if (window.vplanAjustar) window.vplanAjustar(el);
        pedirEscala();
    };
    const aplicarTodos = () => bloques.forEach(aplicar);

    // ---- Imán: guías visibles, bordes/centro de la hoja y de los otros bloques ----
    let bloqueArrastre = null;
    const candidatos = eje => {
        if (!opts.iman) return [];
        const c = [0, 50, 100].map(p => ({ pos: p }));
        if (opts.guias) guias.filter(g => g.visible && g.eje === (eje === 'x' ? 'v' : 'h')).forEach(g => c.push({ pos: g.pos, guia: g }));
        bloques.forEach(b => {
            if (b === bloqueArrastre || (bloqueArrastre && grupo.includes(bloqueArrastre) && grupo.includes(b)) || b.config.oculto) return;
            const a = eje === 'x' ? b.x : b.y, d = eje === 'x' ? b.w : b.h;
            [a, a + d / 2, a + d].forEach(pos => c.push({ pos: pos, bloque: b }));
        });
        return c;
    };
    /** El valor (de los que se mueven) que más cerca queda de un candidato dentro del umbral: { d, ref } */
    const imantar = (valores, eje, umbral) => {
        let mejor = null;
        const cand = candidatos(eje);
        valores.forEach(v => {
            const m = masCercano(v, cand, umbral);
            if (m && (!mejor || Math.abs(m.d) < Math.abs(mejor.d))) mejor = { d: m.d, ref: m.ref };
        });
        return mejor;
    };
    const resaltarGuias = lista => sheet.querySelectorAll('.vp-guia').forEach(el => el.classList.toggle('vp-guia-iman', lista.some(g => g && g.id === el.dataset.id)));
    // Línea temporal de alineación con otro bloque (guía inteligente); no se guarda ni se imprime.
    const limpiarSmart = () => { const c = sheet.querySelector('.vp-smart-capa'); if (c) c.replaceChildren(); };
    const marcarSmart = (s, eje) => {
        if (!s || !s.ref || !s.ref.bloque) return;
        let capa = sheet.querySelector('.vp-smart-capa');
        if (!capa) { capa = document.createElement('div'); capa.className = 'vp-smart-capa'; sheet.appendChild(capa); }
        const l = document.createElement('div');
        l.className = 'vp-smart ' + (eje === 'x' ? 'vp-smart-v' : 'vp-smart-h');
        if (eje === 'x') l.style.left = s.ref.pos + '%'; else l.style.top = s.ref.pos + '%';
        capa.appendChild(l);
    };
    const rejilla = v => opts.rejilla ? Math.round(v / 0.5) * 0.5 : v;

    // ---- Arrastrar y redimensionar bloques ----
    sheet.addEventListener('pointerdown', e => {
        const ov = e.target.closest('.vp-ov');
        if (!ov || e.button !== 0) return;
        const el = ov.parentElement, b = porClave(el.dataset.clave);
        if (!b) return;
        e.preventDefault();
        const asa = e.target.dataset.h || '';
        if (!asa && (e.shiftKey || e.ctrlKey || e.metaKey || sumando)) { alternar(b); return; }
        if (!asa && grupo.length > 1 && grupo.includes(b)) { arrastrarGrupo(b, ov, e); return; }
        seleccionar(b, true);
        if (b.config.bloqueado) return;
        bloqueArrastre = b;
        const r = sheet.getBoundingClientRect();
        const ini = { x: b.x, y: b.y, w: b.w, h: b.h, px: e.clientX, py: e.clientY };
        const ux = 6 / r.width * 100, uy = 6 / r.height * 100;   // 6 px de imán
        ov.setPointerCapture(e.pointerId);
        const mover = ev => {
            const dx = (ev.clientX - ini.px) / r.width * 100, dy = (ev.clientY - ini.py) / r.height * 100;
            let { x, y, w, h } = ini;
            const tocadas = [];
            limpiarSmart();
            if (!asa) {
                x = ini.x + dx; y = ini.y + dy;
                const sx = imantar([x, x + w / 2, x + w], 'x', ux), sy = imantar([y, y + h / 2, y + h], 'y', uy);
                if (sx) { x += sx.d; tocadas.push(sx.ref.guia); marcarSmart(sx, 'x'); } else x = rejilla(x);
                if (sy) { y += sy.d; tocadas.push(sy.ref.guia); marcarSmart(sy, 'y'); } else y = rejilla(y);
            } else {
                if (asa.includes('e')) { w = ini.w + dx; const s = imantar([x + w], 'x', ux); if (s) { w += s.d; tocadas.push(s.ref.guia); marcarSmart(s, 'x'); } else w = rejilla(w); }
                if (asa.includes('s')) { h = ini.h + dy; const s = imantar([y + h], 'y', uy); if (s) { h += s.d; tocadas.push(s.ref.guia); marcarSmart(s, 'y'); } else h = rejilla(h); }
                if (asa.includes('w')) {
                    x = ini.x + dx; const s = imantar([x], 'x', ux); if (s) { x += s.d; tocadas.push(s.ref.guia); marcarSmart(s, 'x'); } else x = rejilla(x);
                    w = ini.x + ini.w - x;
                }
                if (asa.includes('n')) {
                    y = ini.y + dy; const s = imantar([y], 'y', uy); if (s) { y += s.d; tocadas.push(s.ref.guia); marcarSmart(s, 'y'); } else y = rejilla(y);
                    h = ini.y + ini.h - y;
                }
                if (w < 1) { if (asa.includes('w')) x = ini.x + ini.w - 1; w = 1; }
                if (h < 0.5) { if (asa.includes('n')) y = ini.y + ini.h - 0.5; h = 0.5; }
            }
            x = Math.max(0, Math.min(100 - w, x)); y = Math.max(0, Math.min(100 - h, y));
            Object.assign(b, { x: redond(x), y: redond(y), w: redond(w), h: redond(h) });
            aplicar(b); llenarPosicion(b); marcarSucio(); resaltarGuias(tocadas);
        };
        const fin = () => { ov.removeEventListener('pointermove', mover); ov.removeEventListener('pointerup', fin); ov.removeEventListener('pointercancel', fin); resaltarGuias([]); limpiarSmart(); bloqueArrastre = null; };
        ov.addEventListener('pointermove', mover); ov.addEventListener('pointerup', fin); ov.addEventListener('pointercancel', fin);
    });
    // Mueve juntos los bloques elegidos (los bloqueados se quedan); un clic sin arrastrar deja elegido solo ese
    function arrastrarGrupo(b, ov, e) {
        const mov = grupo.filter(x => !x.config.bloqueado), ini = mov.map(x => ({ x: x.x, y: x.y })), c = cajaDe(mov), r = sheet.getBoundingClientRect();
        let movido = false;
        bloqueArrastre = b;
        ov.setPointerCapture(e.pointerId);
        const mover = ev => {
            if (!mov.length || (!movido && Math.hypot(ev.clientX - e.clientX, ev.clientY - e.clientY) < 4)) return;
            movido = true;
            limpiarSmart();
            const tocadas = [], ux = 6 / r.width * 100, uy = 6 / r.height * 100;
            let x = c.x + (ev.clientX - e.clientX) / r.width * 100, y = c.y + (ev.clientY - e.clientY) / r.height * 100;
            const sx = imantar([x, x + c.w / 2, x + c.w], 'x', ux), sy = imantar([y, y + c.h / 2, y + c.h], 'y', uy);
            if (sx) { x += sx.d; tocadas.push(sx.ref.guia); marcarSmart(sx, 'x'); } else x = rejilla(x);
            if (sy) { y += sy.d; tocadas.push(sy.ref.guia); marcarSmart(sy, 'y'); } else y = rejilla(y);
            const dx = Math.max(0, Math.min(100 - c.w, x)) - c.x, dy = Math.max(0, Math.min(100 - c.h, y)) - c.y;
            mov.forEach((m, i) => { m.x = redond(ini[i].x + dx); m.y = redond(ini[i].y + dy); aplicar(m); });
            marcarSucio(); resaltarGuias(tocadas);
        };
        const fin = () => {
            ['pointermove', 'pointerup', 'pointercancel'].forEach((t, i) => ov.removeEventListener(t, i ? fin : mover));
            resaltarGuias([]); limpiarSmart(); bloqueArrastre = null;
            if (!movido) seleccionar(b, true);
        };
        ov.addEventListener('pointermove', mover); ov.addEventListener('pointerup', fin); ov.addEventListener('pointercancel', fin);
    }
    // Clic en la hoja vacía: suelta la selección. Con ratón, arrastrar dibuja un recuadro y elige lo que quede dentro
    sheet.addEventListener('pointerdown', e => {
        if (e.target !== sheet || e.button !== 0) return;
        const previos = e.shiftKey || e.ctrlKey || e.metaKey || sumando ? grupo.slice() : [];
        if (!previos.length) { seleccionar(null); seleccionarGuia(null); }
        if (e.pointerType === 'touch' || !sheet.classList.contains('vp-diseno')) return;
        const r = sheet.getBoundingClientRect(), px = ev => Math.max(0, Math.min(100, (ev.clientX - r.left) / r.width * 100)), py = ev => Math.max(0, Math.min(100, (ev.clientY - r.top) / r.height * 100));
        const x0 = px(e), y0 = py(e);
        let marco = null, caja = null;
        const mover = ev => {
            if (!marco) {
                if (Math.hypot(ev.clientX - e.clientX, ev.clientY - e.clientY) < 5) return;
                marco = document.createElement('div'); marco.className = 'vp-marco-sel'; sheet.appendChild(marco);
            }
            const x = px(ev), y = py(ev);
            caja = { x: Math.min(x, x0), y: Math.min(y, y0), w: Math.abs(x - x0), h: Math.abs(y - y0) };
            Object.assign(marco.style, { left: caja.x + '%', top: caja.y + '%', width: caja.w + '%', height: caja.h + '%' });
        };
        const fin = () => {
            document.removeEventListener('pointermove', mover); document.removeEventListener('pointerup', fin); document.removeEventListener('pointercancel', fin);
            if (!marco) return;
            marco.remove();
            const c = caja, dentro = bloques.filter(b => !b.config.oculto && b.x >= c.x && b.y >= c.y && b.x + b.w <= c.x + c.w && b.y + b.h <= c.y + c.h);
            elegirVarios([...new Set([...previos, ...dentro])]);
        };
        document.addEventListener('pointermove', mover); document.addEventListener('pointerup', fin); document.addEventListener('pointercancel', fin);
    });

    document.addEventListener('keydown', e => {
        if (document.body.dataset.modoLienzo && document.body.dataset.modoLienzo !== 'acomodar') return;
        if (/^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement || {}).tagName || '')) return;
        const paso = e.shiftKey ? 1 : 0.2;
        const mueve = { ArrowLeft: [-paso, 0], ArrowRight: [paso, 0], ArrowUp: [0, -paso], ArrowDown: [0, paso] }[e.key];
        const b = seleccion, g = guiaSel, ctrl = (e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey, letra = ctrl ? e.key.toLowerCase() : '';
        if (letra === 'a') { e.preventDefault(); elegirVarios(bloques.filter(x => !x.config.oculto)); return; }
        if (letra === 'c' && grupo.length && !String(getSelection())) { e.preventDefault(); copiar(); return; }
        if (letra === 'v' && leerClip()) { e.preventDefault(); pegar(); return; }
        if (letra === 'd' && grupo.length) { e.preventDefault(); duplicarElegidos(); return; }
        if (e.key === 'Escape' && (grupo.length > 1 || sumando)) { ponerSumando(false); seleccionar(null); return; }
        if (grupo.length > 1 && mueve) {
            e.preventDefault();
            const mov = grupo.filter(x => !x.config.bloqueado);
            if (!mov.length) return;
            const c = cajaDe(mov), dx = Math.max(-c.x, Math.min(100 - c.x - c.w, mueve[0])), dy = Math.max(-c.y, Math.min(100 - c.y - c.h, mueve[1]));
            mov.forEach(m => { m.x = redond(m.x + dx); m.y = redond(m.y + dy); aplicar(m); });
            marcarSucio();
        } else if (b && !b.config.bloqueado && mueve) {
            e.preventDefault();
            b.x = redond(Math.max(0, Math.min(100 - b.w, b.x + mueve[0]))); b.y = redond(Math.max(0, Math.min(100 - b.h, b.y + mueve[1])));
            aplicar(b); llenarPosicion(b); marcarSucio();
        } else if (g && !g.bloqueada && mueve) {
            e.preventDefault();
            g.pos = redond(Math.max(0, Math.min(100, g.pos + (g.eje === 'v' ? mueve[0] : mueve[1]))));
            posicionarGuia(g); llenarGuia(); pintarGuiasLista(); marcarSucio();
        } else if ((e.ctrlKey || e.metaKey) && (e.key === ']' || e.key === '[')) {
            if (b) { e.preventDefault(); mover(b, e.key === ']' ? 1 : -1); }
        } else if (e.key === 'Delete') {
            if (grupo.length > 1) { e.preventDefault(); quitarVarios(); } else if (b) { e.preventDefault(); quitar(b); } else if (g) { e.preventDefault(); quitarGuia(g); }
        }
    });

    // ================== Guías ==================
    const nuevoIdGuia = () => 'g' + Date.now().toString(36) + Math.random().toString(36).slice(2, 5);
    const nombreGuia = g => g.nombre || ('Guía ' + (g.eje === 'v' ? 'vertical ' : 'horizontal ') + (guias.filter(x => x.eje === g.eje).indexOf(g) + 1));
    const elGuia = g => sheet.querySelector('.vp-guia[data-id="' + g.id + '"]');
    function posicionarGuia(g) {
        const el = elGuia(g);
        if (!el) return;
        if (g.eje === 'v') el.style.left = g.pos + '%'; else el.style.top = g.pos + '%';
    }
    function claseGuia(g) {
        return 'vp-guia vp-guia-' + g.eje + (g.bloqueada ? ' vp-guia-bloq' : '') + (g === guiaSel ? ' vp-guia-sel' : '');
    }
    function pintarGuias() {
        sheet.querySelectorAll('.vp-guia').forEach(x => x.remove());
        if (!opts.guias) return;
        guias.filter(g => g.visible).forEach(g => {
            const el = document.createElement('div');
            el.className = claseGuia(g);
            el.dataset.id = g.id;
            el.title = nombreGuia(g) + ' · ' + cmDeGuia(g) + ' cm';
            sheet.appendChild(el);
            posicionarGuia(g);
        });
    }
    const cmDeGuia = g => redond(g.pos / 100 * (g.eje === 'v' ? mm().w : mm().h) / 10, 2);
    const guiaDeCm = (cm, eje) => redond(cm * 10 / (eje === 'v' ? mm().w : mm().h) * 100);

    sheet.addEventListener('pointerdown', e => {
        const el = e.target.closest('.vp-guia');
        if (!el || e.button !== 0) return;
        const g = guias.find(x => x.id === el.dataset.id);
        if (!g) return;
        e.preventDefault();
        seleccionarGuia(g, true);
        if (g.bloqueada) return;
        const r = sheet.getBoundingClientRect();
        el.setPointerCapture(e.pointerId);
        const mover = ev => {
            const v = g.eje === 'v' ? (ev.clientX - r.left) / r.width * 100 : (ev.clientY - r.top) / r.height * 100;
            g.pos = redond(rejilla(v));
            el.classList.toggle('vp-guia-fuera', g.pos < 0 || g.pos > 100);
            posicionarGuia(g); llenarGuia(); pintarGuiasLista(); marcarSucio();
        };
        const fin = () => {
            el.removeEventListener('pointermove', mover); el.removeEventListener('pointerup', fin); el.removeEventListener('pointercancel', fin);
            if (g.pos < 0 || g.pos > 100) quitarGuia(g);   // soltada fuera de la hoja: se descarta, como en Inkscape
        };
        el.addEventListener('pointermove', mover); el.addEventListener('pointerup', fin); el.addEventListener('pointercancel', fin);
    });

    function quitarGuia(g) {
        guias = guias.filter(x => x !== g);
        if (guiaSel === g) guiaSel = null;
        pintarGuias(); seleccionarGuia(guiaSel); pintarGuiasLista(); marcarSucio();
    }
    function agregarGuia(eje, pos) {
        const g = { id: nuevoIdGuia(), eje, pos: redond(pos), visible: true, bloqueada: false, nombre: '' };
        guias.push(g);
        opts.guias = true; sincronizarToggles();
        pintarGuias(); pintarGuiasLista(); marcarSucio();
        return g;
    }
    $('vp-guia-nueva-v').addEventListener('click', () => seleccionarGuia(agregarGuia('v', 50)));
    $('vp-guia-nueva-h').addEventListener('click', () => seleccionarGuia(agregarGuia('h', 50)));
    $('vp-guias-ojo').addEventListener('click', () => {
        const alguna = guias.some(g => g.visible);
        guias.forEach(g => { g.visible = !alguna; });
        pintarGuias(); pintarGuiasLista(); marcarSucio();
    });
    $('vp-guias-borrar').addEventListener('click', async () => {
        if (!guias.length) return;
        const ok = await window.confirmarModal({ titulo: '¿Quitar todas las guías?', mensaje: 'Se aplica al guardar el diseño. Los bloques no cambian.', aceptar: 'Sí, quitar', iconoBoton: 'fa-trash-can' });
        if (!ok) return;
        guias = []; guiaSel = null;
        pintarGuias(); seleccionarGuia(null); pintarGuiasLista(); marcarSucio();
    });

    // ---- Reglas: ticks en cm y creación de guías arrastrando desde ellas ----
    const rx = $('vp-regla-x'), ry = $('vp-regla-y');
    function dibujarReglas() {
        if (!opts.reglas) return;
        const r = sheet.getBoundingClientRect();
        if (!r.width) return;
        const dpr = window.devicePixelRatio || 1;
        const color = getComputedStyle(rx).color;
        [[rx, true], [ry, false]].forEach(([cv, horiz]) => {
            // El lienzo mide lo que su celda; los ticks se desplazan con la hoja (zoom y paneo)
            const cr = cv.getBoundingClientRect();
            const largo = horiz ? r.width : r.height, grosor = 24, visible = Math.max(1, horiz ? cr.width : cr.height);
            cv.width = Math.round((horiz ? visible : grosor) * dpr); cv.height = Math.round((horiz ? grosor : visible) * dpr);
            const c = cv.getContext('2d');
            c.setTransform(dpr, 0, 0, dpr, 0, 0);
            c.clearRect(0, 0, cv.width, cv.height);
            c.translate(horiz ? r.left - cr.left : 0, horiz ? 0 : r.top - cr.top);
            c.strokeStyle = color; c.fillStyle = color; c.font = '10px Inter, sans-serif'; c.lineWidth = 1;
            const totalMm = horiz ? mm().w : mm().h, pxMm = largo / totalMm;
            const cmPx = pxMm * 10;
            const cada = cmPx >= 26 ? 1 : cmPx >= 13 ? 2 : cmPx >= 6 ? 5 : 10;   // cm entre números
            c.beginPath();
            for (let cm = 0; cm * 10 <= totalMm + 0.01; cm++) {
                const p = Math.round(cm * cmPx) + 0.5;
                const mayor = cm % cada === 0;
                if (cmPx >= 40) for (let k = 1; k < 10; k++) {   // milímetros
                    const pm = Math.round(cm * cmPx + k * pxMm) + 0.5;
                    if ((cm * 10 + k) > totalMm) break;
                    const t = k === 5 ? 8 : 4;
                    if (horiz) { c.moveTo(pm, grosor); c.lineTo(pm, grosor - t); } else { c.moveTo(grosor, pm); c.lineTo(grosor - t, pm); }
                }
                if (!mayor) continue;
                if (horiz) { c.moveTo(p, grosor); c.lineTo(p, 8); c.fillText(String(cm), p + 3, 10); }
                else { c.moveTo(grosor, p); c.lineTo(8, p); c.save(); c.translate(10, p + 3); c.rotate(-Math.PI / 2); c.textAlign = 'right'; c.fillText(String(cm), 0, 0); c.restore(); }
            }
            c.stroke();
        });
    }
    [rx, ry].forEach(regla => regla.addEventListener('pointerdown', e => {
        if (e.button !== 0) return;
        e.preventDefault();
        const eje = regla === rx ? 'h' : 'v';   // la regla de arriba da guías horizontales; la de la izquierda, verticales
        const r = sheet.getBoundingClientRect();
        let g = null;
        regla.setPointerCapture(e.pointerId);
        const valor = ev => eje === 'v' ? (ev.clientX - r.left) / r.width * 100 : (ev.clientY - r.top) / r.height * 100;
        const mover = ev => {
            const v = valor(ev);
            if (!g && v >= 0 && v <= 100) { g = agregarGuia(eje, rejilla(v)); seleccionarGuia(g, true); }
            if (g) { g.pos = redond(rejilla(v)); posicionarGuia(g); llenarGuia(); pintarGuiasLista(); }
        };
        const fin = ev => {
            regla.removeEventListener('pointermove', mover); regla.removeEventListener('pointerup', fin); regla.removeEventListener('pointercancel', fin);
            if (g && (g.pos < 0 || g.pos > 100)) quitarGuia(g);
        };
        regla.addEventListener('pointermove', mover); regla.addEventListener('pointerup', fin); regla.addEventListener('pointercancel', fin);
    }));
    if (window.ResizeObserver) new ResizeObserver(() => dibujarReglas()).observe(sheet);
    { const h = sheet.closest('.vp-hoja'); let rafR = 0; if (h) h.addEventListener('scroll', () => { if (!rafR) rafR = requestAnimationFrame(() => { rafR = 0; dibujarReglas(); }); }, { passive: true }); }
    window.addEventListener('resize', dibujarReglas);

    // ---- Ayudas de dibujo (rejilla, imán, guías, reglas) ----
    function sincronizarToggles() {
        document.querySelectorAll('.vp-tgl').forEach(t => t.setAttribute('aria-pressed', opts[t.dataset.opt] ? 'true' : 'false'));
        shell.classList.toggle('vp-sin-reglas', !opts.reglas);
        guarda('vp-dis-opts', JSON.stringify(opts));
    }
    document.querySelectorAll('.vp-tgl').forEach(t => t.addEventListener('click', () => {
        opts[t.dataset.opt] = !opts[t.dataset.opt];
        sincronizarToggles();
        if (t.dataset.opt === 'guias') pintarGuias();
        if (t.dataset.opt === 'reglas') requestAnimationFrame(dibujarReglas);
    }));
    sincronizarToggles();

    // ---- Panel: ocultarlo deja la hoja en todo el ancho (se recuerda) ----
    const wrapDis = document.querySelector('.vp-dis-wrap'), panelLado = $('vp-dis-panel'), btnPanel = $('vp-dis-panel-abrir');
    // En pantallas táctiles el panel va en una hoja inferior: se abre al elegir un bloque y se cierra
    // con su asa o su botón. Así las propiedades no quedan debajo de la lámina, fuera de la vista.
    const usarHoja = !!(window.HojaInferior && window.GestosLienzo && GestosLienzo.esTactil()
        && window.matchMedia('(max-width: 80rem)').matches);
    let hojaPanel = null;
    if (usarHoja && panelLado) {
        hojaPanel = HojaInferior.crear('vp-dis');
        panelLado.classList.add('en-hoja');
        hojaPanel.cuerpo.appendChild(panelLado);
        panelLado.hidden = false;
        panelLado.querySelector('.pn-cab-acc')?.setAttribute('hidden', '');
        if (wrapDis) wrapDis.classList.add('vp-dis-hoja');
    }
    function panelVisible(v) {
        if (!panelLado) return;
        if (usarHoja && hojaPanel) {
            if (btnPanel) btnPanel.hidden = false;   // pestaña flotante para reabrirlo sin seleccionar nada
            if (wrapDis) wrapDis.classList.remove('vp-dis-fuera');
            v ? hojaPanel.abrir({ posicion: 'media', enfocar: false, modal: false }) : hojaPanel.cerrar();
            requestAnimationFrame(dibujarReglas);
            return;
        }
        panelLado.hidden = !v;
        if (btnPanel) btnPanel.hidden = v;
        if (wrapDis) wrapDis.classList.toggle('vp-dis-fuera', !v);
        guarda('vp-dis-panel', v ? '1' : '0');
        requestAnimationFrame(dibujarReglas);
    }
    const panelCerrado = () => usarHoja ? (!hojaPanel || !hojaPanel.estaAbierta()) : !!(panelLado && panelLado.hidden);
    const btnOcultar = $('vp-dis-panel-tgl');
    if (btnOcultar) btnOcultar.addEventListener('click', () => panelVisible(false));
    if (btnPanel) btnPanel.addEventListener('click', () => panelVisible(true));
    panelVisible(usarHoja ? false : guardado('vp-dis-panel', '1') !== '0');

    // ---- Divisor del panel (escritorio): se arrastra y se recuerda ----
    function iniciarSplit() {
        if (!wrapDis || usarHoja) return;
        if (!window.matchMedia('(min-width: 80.0625rem) and (pointer: fine)').matches) return;
        const h = document.createElement('div');
        h.className = 'vp-dis-split no-print';
        h.tabIndex = 0;
        h.setAttribute('role', 'separator');
        h.setAttribute('aria-orientation', 'vertical');
        h.setAttribute('aria-label', 'Ancho del panel de diseño');
        h.title = 'Arrastra para cambiar el ancho del panel (flechas para ajustarlo)';
        wrapDis.appendChild(h);
        const rem = () => parseFloat(getComputedStyle(document.documentElement).fontSize) || 11.2;
        let ancho = parseInt(guardado('vp-panel-w', '36'), 10);
        if (!isFinite(ancho)) ancho = 36;
        const poner = v => {
            ancho = Math.max(28, Math.min(60, Math.round(v * 10) / 10));
            wrapDis.style.setProperty('--vp-panel-w', ancho + 'rem');
            guarda('vp-panel-w', String(ancho));
            if (window.vplanZoom) window.vplanZoom.refrescar();
            requestAnimationFrame(dibujarReglas);
        };
        poner(ancho);
        h.addEventListener('pointerdown', e => {
            if (e.button !== 0) return;
            e.preventDefault();
            h.setPointerCapture(e.pointerId);
            const r = wrapDis.getBoundingClientRect();
            const mover = ev => poner((r.right - ev.clientX) / rem());
            const fin = () => { h.removeEventListener('pointermove', mover); h.removeEventListener('pointerup', fin); h.removeEventListener('pointercancel', fin); };
            h.addEventListener('pointermove', mover); h.addEventListener('pointerup', fin); h.addEventListener('pointercancel', fin);
        });
        h.addEventListener('keydown', e => {
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            e.preventDefault();
            poner(ancho + (e.key === 'ArrowLeft' ? 2 : -2));
        });
    }
    iniciarSplit();

    // Alto del bloque pegajoso (cabecera + pestañas): se mide y se publica en --pn-cab-alto para que
    // la barra de búsqueda de «Insertar» se detenga justo debajo y nunca se monte sobre las pestañas.
    const bloqueCab = document.querySelector('.pn-cab-bloque');
    if (bloqueCab && panelLado) {
        const medir = () => { const h = Math.round(bloqueCab.getBoundingClientRect().height); if (h > 0) panelLado.style.setProperty('--pn-cab-alto', h + 'px'); };
        medir();
        if (window.ResizeObserver) new ResizeObserver(medir).observe(bloqueCab); else window.addEventListener('resize', medir);
    }

    // ---- Panel con pestañas ----
    let pestana = guardado('vp-dis-ptab', 'props');
    function irAPestana(p) {
        pestana = p;
        document.querySelectorAll('[data-ptab]').forEach(t => { t.classList.toggle('activo', t.dataset.ptab === p); t.setAttribute('aria-selected', t.dataset.ptab === p ? 'true' : 'false'); });
        document.querySelectorAll('[data-pan]').forEach(s => { s.hidden = s.dataset.pan !== p; });
        guarda('vp-dis-ptab', p);
    }
    document.querySelectorAll('[data-ptab]').forEach(t => t.addEventListener('click', () => irAPestana(t.dataset.ptab)));
    if (!['props', 'capas', 'insertar', 'hoja'].includes(pestana)) pestana = 'props';
    irAPestana(pestana);

    // ================== Capas ==================
    const resumen = b => {
        const c = b.config || {};
        if (['titulo', 'supervisor', 'fecha', 'texto'].includes(b.tipo)) return (c.texto || '').split('\n')[0] || 'automático';
        if (b.tipo === 'tareas') return (c.titulo || '') || ((c.fuentes || []).map(f => (D.partidas.find(p => p.id === f.partida) || {}).codigo).filter(Boolean).join(', ') || 'sin partidas');
        if (b.tipo === 'tabla') return ((D.tablas || {})[c.tabla_id] || {}).titulo || '';
        if (b.tipo === 'logo') return c.cual === 'empresa' ? 'empresa' : 'contratista';
        return '';
    };
    const ib = (acc, icono, titulo, extra = '') => '<button type="button" class="vp-ib vp-ib-sm' + extra + '" data-acc="' + acc + '" title="' + esc(titulo) + '" aria-label="' + esc(titulo) + '"><i class="fa-solid ' + icono + '"></i></button>';

    function pintarCapas() {
        const ul = $('vp-dis-capas');
        const orden = bloques.slice().sort((a, b) => b.z - a.z);
        $('vp-cont-capas').textContent = bloques.length + guias.length ? String(bloques.length + guias.length) : '';
        ul.innerHTML = orden.map((b, i) => {
            const oc = !!b.config.oculto, bl = !!b.config.bloqueado;
            return '<li class="vp-capa' + (grupo.includes(b) ? ' vp-capa-sel' : '') + (oc ? ' vp-capa-oculta' : '') + (bl ? ' vp-capa-bloq' : '') + '" data-clave="' + esc(b.clave) + '" draggable="true">' +
                '<span class="vp-capa-grip" title="Arrastra para cambiar el orden"><i class="fa-solid fa-grip-vertical"></i></span>' +
                '<i class="fa-solid ' + (ICONOS[b.tipo] || 'fa-square') + ' vp-capa-ico"></i>' +
                '<button type="button" class="vp-capa-nombre" data-acc="sel" title="Clic: seleccionar · doble clic: renombrar">' + esc(nombreDe(b)) + ' <small>' + esc(b.config.nombre ? D.tipos[b.tipo] : resumen(b)) + '</small></button>' +
                ib('ojo', oc ? 'fa-eye-slash' : 'fa-eye', oc ? 'Mostrar' : 'Ocultar', oc ? ' vp-ib-on' : '') +
                ib('cand', bl ? 'fa-lock' : 'fa-lock-open', bl ? 'Desbloquear' : 'Bloquear', bl ? ' vp-ib-on' : '') +
                (i > 0 ? ib('sube', 'fa-chevron-up', 'Subir (más al frente)') : '<span class="vp-ib-hueco"></span>') +
                (i < orden.length - 1 ? ib('baja', 'fa-chevron-down', 'Bajar (más al fondo)') : '<span class="vp-ib-hueco"></span>') +
                '</li>';
        }).join('');
        actualizarInsertar();
    }
    function pintarGuiasLista() {
        const ul = $('vp-dis-guias');
        $('vp-guias-vacio').hidden = guias.length > 0;
        $('vp-cont-capas').textContent = bloques.length + guias.length ? String(bloques.length + guias.length) : '';
        const foco = document.activeElement && document.activeElement.classList.contains('vp-guia-in') ? document.activeElement.closest('li').dataset.gid : null;
        if (foco) return;   // no pisar el campo que se está escribiendo
        ul.innerHTML = guias.map(g =>
            '<li class="vp-capa vp-capa-guia' + (g === guiaSel ? ' vp-capa-sel' : '') + (!g.visible ? ' vp-capa-oculta' : '') + (g.bloqueada ? ' vp-capa-bloq' : '') + '" data-gid="' + esc(g.id) + '">' +
            '<i class="fa-solid ' + (g.eje === 'v' ? 'fa-grip-lines-vertical' : 'fa-grip-lines') + ' vp-capa-ico"></i>' +
            '<button type="button" class="vp-capa-nombre" data-acc="gsel" title="Clic: seleccionar · doble clic: renombrar">' + esc(nombreGuia(g)) + '</button>' +
            '<input type="number" class="vp-guia-in" step="0.1" value="' + cmDeGuia(g) + '" title="Posición en cm" aria-label="Posición de la guía en cm"' + (g.bloqueada ? ' disabled' : '') + '>' +
            ib('gojo', g.visible ? 'fa-eye' : 'fa-eye-slash', g.visible ? 'Ocultar' : 'Mostrar', g.visible ? '' : ' vp-ib-on') +
            ib('gcand', g.bloqueada ? 'fa-lock' : 'fa-lock-open', g.bloqueada ? 'Desbloquear' : 'Bloquear', g.bloqueada ? ' vp-ib-on' : '') +
            ib('gdel', 'fa-trash-can', 'Quitar guía', ' vp-ib-peligro') + '</li>').join('');
    }

    const mover = (b, delta) => {   // delta > 0: más al frente
        const orden = bloques.slice().sort((a, c) => a.z - c.z);
        const i = orden.indexOf(b), j = Math.max(0, Math.min(orden.length - 1, i + delta));
        if (j === i) return;
        orden.splice(i, 1); orden.splice(j, 0, b);
        orden.forEach((x, k) => { x.z = k; });
        bloques = orden; aplicarTodos(); pintarCapas(); marcarSucio();
    };
    // Renombrar con doble clic
    function renombrar(boton, actual, aplicarNombre) {
        renombrarEnLinea(boton, { valor: actual, max: 60, clase: 'vp-capa-renombrar', alTerminar: (ok, v) => { if (ok) aplicarNombre(v); pintarCapas(); pintarGuiasLista(); } });
    }
    $('vp-dis-capas').addEventListener('dblclick', e => {
        const n = e.target.closest('.vp-capa-nombre'), li = e.target.closest('.vp-capa');
        const b = li && porClave(li.dataset.clave);
        if (!n || !b) return;
        renombrar(n, b.config.nombre || '', v => {
            if (v) b.config.nombre = v; else delete b.config.nombre;
            const et = elDe(b) && elDe(b).querySelector('.vp-ov-etq'); if (et) et.textContent = nombreDe(b);
            if (seleccion === b) pintarCampos(b);
            marcarSucio();
        });
    });
    $('vp-dis-capas').addEventListener('click', e => {
        const li = e.target.closest('.vp-capa'), btn = e.target.closest('[data-acc]');
        if (!li || !btn) return;
        const b = porClave(li.dataset.clave);
        if (!b) return;
        switch (btn.dataset.acc) {
            case 'ojo': poneOculto(b, !b.config.oculto); break;
            case 'cand': poneBloqueado(b, !b.config.bloqueado); break;
            case 'sube': mover(b, 1); break;
            case 'baja': mover(b, -1); break;
            default: e.shiftKey || e.ctrlKey || e.metaKey || sumando ? alternar(b) : seleccionar(b);
        }
    });
    // Arrastrar capas para reordenar
    listaOrdenable($('vp-dis-capas'), {
        item: '.vp-capa', clave: li => li.dataset.clave,
        claseArrastrando: 'vp-arrastrando', claseArriba: 'vp-drop-arriba', claseAbajo: 'vp-drop-abajo',
        alSoltar: (claveOrigen, claveDestino, arriba) => {
            const origen = porClave(claveOrigen), destino = porClave(claveDestino);
            if (!origen || !destino || destino === origen) return;
            const lista = bloques.slice().sort((a, c) => c.z - a.z).filter(x => x !== origen);   // de frente a fondo
            lista.splice(lista.indexOf(destino) + (arriba ? 0 : 1), 0, origen);
            lista.forEach((x, k) => { x.z = lista.length - 1 - k; });
            bloques = lista.slice().reverse(); aplicarTodos(); pintarCapas(); marcarSucio();
        },
    });
    // Lista de guías
    $('vp-dis-guias').addEventListener('dblclick', e => {
        const n = e.target.closest('.vp-capa-nombre'), li = e.target.closest('.vp-capa');
        const g = li && guias.find(x => x.id === li.dataset.gid);
        if (n && g) renombrar(n, g.nombre, v => { g.nombre = v; marcarSucio(); });
    });
    $('vp-dis-guias').addEventListener('click', e => {
        const li = e.target.closest('.vp-capa'), btn = e.target.closest('[data-acc]');
        const g = li && guias.find(x => x.id === li.dataset.gid);
        if (!g || !btn) return;
        switch (btn.dataset.acc) {
            case 'gojo': g.visible = !g.visible; pintarGuias(); pintarGuiasLista(); marcarSucio(); break;
            case 'gcand': g.bloqueada = !g.bloqueada; pintarGuias(); pintarGuiasLista(); marcarSucio(); break;
            case 'gdel': quitarGuia(g); break;
            default: seleccionarGuia(g);
        }
    });
    $('vp-dis-guias').addEventListener('input', e => {
        const i = e.target.closest('.vp-guia-in'), li = e.target.closest('.vp-capa');
        const g = i && guias.find(x => x.id === li.dataset.gid);
        if (!g) return;
        g.pos = guiaDeCm(num(i.value, 0), g.eje);
        posicionarGuia(g); marcarSucio();
        if (guiaSel === g) llenarGuia();
    });
    $('vp-dis-guias').addEventListener('change', () => pintarGuiasLista());

    function poneOculto(b, v) {
        if (v) b.config.oculto = true; else delete b.config.oculto;
        const el = elDe(b); if (el) el.classList.toggle('vp-b-oculto', !!v);
        if (seleccion === b) { $('vp-c-oculto').checked = !!v; pintarCtx(); }
        marcarSucio(); pintarCapas();
    }
    function poneBloqueado(b, v) {
        if (v) b.config.bloqueado = true; else delete b.config.bloqueado;
        const el = elDe(b); if (el) el.classList.toggle('vp-bloq', !!v);
        if (seleccion === b) { $('vp-c-bloqueado').checked = !!v; bloquearPosicion(b); pintarCtx(); }
        marcarSucio(); pintarCapas();
    }
    $('vp-c-oculto').addEventListener('change', e => { if (seleccion) poneOculto(seleccion, e.target.checked); });
    $('vp-c-bloqueado').addEventListener('change', e => { if (seleccion) poneBloqueado(seleccion, e.target.checked); });

    // ---- Barra contextual del bloque: las acciones de siempre, a un toque y sin abrir el panel ----
    // (Figma/Canva): aparece al seleccionar y funciona igual con ratón que con dedo. Se oculta sola
    // cuando no hay bloque elegido o cuando hay una guía.
    const ctx = document.createElement('div');
    ctx.className = 'vp-ctx no-print';
    ctx.hidden = true;
    ctx.innerHTML = [
        ['frente', 'fa-arrow-up-from-bracket', 'Al frente'],
        ['fondo', 'fa-arrow-down-short-wide', 'Al fondo'],
        ['varios', 'fa-object-group', 'Elegir varios'],
        ['copiar', 'fa-copy', 'Copiar'],
        ['duplicar', 'fa-clone', 'Duplicar'],
        ['oculto', 'fa-eye', 'Ocultar'],
        ['bloqueo', 'fa-lock-open', 'Bloquear'],
        ['quitar', 'fa-trash-can', 'Quitar'],
    ].map(([k, ic, t]) => '<button type="button" data-ctx="' + k + '" title="' + t + '" aria-label="' + t + '"><i class="fa-solid ' + ic + '"></i><span>' + t + '</span></button>').join('');
    if (window.CapaSuperior) CapaSuperior.adoptar(ctx); else document.body.appendChild(ctx);

    function pintarCtx() {
        const b = seleccion, varios = grupo.length > 1;
        ctx.hidden = (!b && !varios) || !!guiaSel;
        document.body.classList.toggle('vp-con-ctx', !ctx.hidden);   // los flotantes del borde inferior se apartan
        ctx.querySelector('[data-ctx="varios"]').setAttribute('aria-pressed', sumando ? 'true' : 'false');
        ['frente', 'fondo', 'oculto', 'bloqueo'].forEach(k => { ctx.querySelector('[data-ctx="' + k + '"]').hidden = varios; });
        if (varios) ctx.querySelector('[data-ctx="duplicar"]').hidden = false;
        if (!b) return;
        const oc = ctx.querySelector('[data-ctx="oculto"]'), bl = ctx.querySelector('[data-ctx="bloqueo"]');
        oc.querySelector('i').className = 'fa-solid ' + (b.config.oculto ? 'fa-eye-slash' : 'fa-eye');
        oc.setAttribute('aria-pressed', b.config.oculto ? 'true' : 'false');
        bl.querySelector('i').className = 'fa-solid ' + (b.config.bloqueado ? 'fa-lock' : 'fa-lock-open');
        bl.setAttribute('aria-pressed', b.config.bloqueado ? 'true' : 'false');
        ctx.querySelector('[data-ctx="duplicar"]').hidden = SIN_COPIA.includes(b.tipo);
    }
    ctx.addEventListener('click', e => {
        const btn = e.target.closest('[data-ctx]'), b = seleccion;
        if (!btn) return;
        if (btn.dataset.ctx === 'varios') return ponerSumando(!sumando);
        if (btn.dataset.ctx === 'copiar') return copiar();
        if (grupo.length > 1) return btn.dataset.ctx === 'duplicar' ? duplicarElegidos() : btn.dataset.ctx === 'quitar' ? quitarVarios() : undefined;
        if (!b) return;
        if (btn.dataset.ctx === 'frente') mover(b, bloques.length);
        else if (btn.dataset.ctx === 'fondo') mover(b, -bloques.length);
        else if (btn.dataset.ctx === 'duplicar') $('vp-dis-duplicar').click();
        else if (btn.dataset.ctx === 'oculto') poneOculto(b, !b.config.oculto);
        else if (btn.dataset.ctx === 'bloqueo') poneBloqueado(b, !b.config.bloqueado);
        else if (btn.dataset.ctx === 'quitar') $('vp-dis-quitar').click();
    });

    // ---- Selección y propiedades ----
    function seleccionar(b, desdeLienzo) {
        if (b && panelLado && panelCerrado()) panelVisible(true);   // al elegir un bloque se abre el panel
        seleccion = b;
        grupo = b ? [b] : [];
        if (b) guiaSel = null;
        $('vp-dis-varios').hidden = true;
        pintarPegar();
        sheet.querySelectorAll('.vp-blk.vp-sel').forEach(x => x.classList.remove('vp-sel'));
        sheet.querySelectorAll('.vp-guia-sel').forEach(x => x.classList.remove('vp-guia-sel'));
        const cuerpo = $('vp-dis-cuerpo'), vacio = $('vp-dis-vacio');
        cuerpo.hidden = !b; vacio.hidden = !!b || !!guiaSel;
        $('vp-dis-guia-cuerpo').hidden = !guiaSel;
        pintarCapas(); pintarGuiasLista();
        if (!b) { pintarCtx(); return; }
        if (desdeLienzo && (pestana === 'insertar' || pestana === 'hoja')) irAPestana('props');
        $('vp-c-oculto').checked = !!b.config.oculto;
        $('vp-c-bloqueado').checked = !!b.config.bloqueado;
        const el = elDe(b);
        if (el) el.classList.add('vp-sel');
        $('vp-dis-tipo').textContent = nombreDe(b);
        $('vp-dis-tipo2').textContent = D.tipos[b.tipo] || b.tipo;
        $('vp-dis-ico').className = 'fa-solid ' + (ICONOS[b.tipo] || 'fa-square');
        $('vp-dis-duplicar').hidden = SIN_COPIA.includes(b.tipo);
        llenarPosicion(b); bloquearPosicion(b);
        pintarCampos(b);
        pintarCtx();
    }
    function seleccionarGuia(g, desdeLienzo) {
        if (g && panelLado && panelCerrado()) panelVisible(true);
        guiaSel = g;
        if (g) { seleccion = null; grupo = []; $('vp-dis-varios').hidden = true; }
        sheet.querySelectorAll('.vp-blk.vp-sel').forEach(x => x.classList.remove('vp-sel'));
        sheet.querySelectorAll('.vp-guia-sel').forEach(x => x.classList.remove('vp-guia-sel'));
        $('vp-dis-cuerpo').hidden = true;
        $('vp-dis-guia-cuerpo').hidden = !g;
        $('vp-dis-vacio').hidden = !!g || !!seleccion;
        if (g) {
            const el = elGuia(g); if (el) el.classList.add('vp-guia-sel');
            if (desdeLienzo && (pestana === 'insertar' || pestana === 'hoja')) irAPestana('props');
            $('vp-guia-tipo').textContent = g.eje === 'v' ? 'vertical' : 'horizontal';
            $('vp-guia-desde').textContent = g.eje === 'v' ? 'el borde izquierdo' : 'el borde superior';
            llenarGuia();
        }
        pintarCapas(); pintarGuiasLista();
        pintarCtx();
    }
    function llenarGuia() {
        if (!guiaSel) return;
        const i = $('vp-guia-pos');
        if (document.activeElement !== i) i.value = cmDeGuia(guiaSel);
        i.disabled = guiaSel.bloqueada;
    }
    $('vp-guia-pos').addEventListener('input', e => { const g = guiaSel; if (!g) return; g.pos = guiaDeCm(num(e.target.value, 0), g.eje); posicionarGuia(g); pintarGuiasLista(); marcarSucio(); });
    $('vp-guia-quitar').addEventListener('click', () => { if (guiaSel) quitarGuia(guiaSel); });

    function llenarPosicion(b) {
        if (seleccion !== b) return;
        [['x', aCm(b.x, 'x')], ['y', aCm(b.y, 'y')], ['w', aCm(b.w, 'x')], ['h', aCm(b.h, 'y')]].forEach(([k, v]) => {
            const i = $('vp-pos-' + k);
            if (document.activeElement !== i) i.value = v;
        });
    }
    const bloquearPosicion = b => ['x', 'y', 'w', 'h'].forEach(k => { $('vp-pos-' + k).disabled = !!b.config.bloqueado; });
    ['x', 'y', 'w', 'h'].forEach(k => $('vp-pos-' + k).addEventListener('input', e => {
        const b = seleccion; if (!b || b.config.bloqueado) return;
        const v = dePct(num(e.target.value, 0), k === 'x' || k === 'w' ? 'x' : 'y');
        b[k] = redond(Math.max(k === 'w' ? 1 : k === 'h' ? 0.5 : 0, Math.min(100, v)));
        if (b.x + b.w > 100) b.x = redond(100 - b.w);
        if (b.y + b.h > 100) b.y = redond(100 - b.h);
        aplicar(b); marcarSucio();
    }));
    $('vp-dis-frente').addEventListener('click', () => { if (seleccion) mover(seleccion, bloques.length); });
    $('vp-dis-fondo').addEventListener('click', () => { if (seleccion) mover(seleccion, -bloques.length); });
    $('vp-dis-quitar').addEventListener('click', () => { if (seleccion) quitar(seleccion); });
    $('vp-dis-duplicar').addEventListener('click', () => {
        const b = seleccion;
        if (!b) return;
        const copia = crearBloque(b.tipo, { ...b.config, nombre: b.config.nombre ? b.config.nombre + ' (copia)' : undefined }, Math.min(b.x + 2, 100 - b.w), Math.min(b.y + 2, 100 - b.h), b.w, b.h);
        if (!copia.config.nombre) delete copia.config.nombre;
        seleccionar(copia);
    });

    // ---- Varios bloques: elegir, alinear, distribuir y portapapeles ----
    const cajaDe = l => { const x = Math.min(...l.map(b => b.x)), y = Math.min(...l.map(b => b.y)); return { x, y, w: Math.max(...l.map(b => b.x + b.w)) - x, h: Math.max(...l.map(b => b.y + b.h)) - y }; };
    const avisar = txt => { const m = $('vp-dis-msg'); m.textContent = txt; setTimeout(() => { if (m.textContent === txt) m.textContent = sucio ? 'Cambios sin guardar' : ''; }, 4000); };
    function ponerSumando(v) { sumando = v; pintarCtx(); if (v) avisar('Toca los bloques que quieras sumar'); }
    function elegirVarios(lista) {
        if (lista.length < 2) return seleccionar(lista[0] || null, true);
        if (panelLado && panelCerrado() && !usarHoja) panelVisible(true);
        seleccionar(null);
        guiaSel = null; grupo = lista;
        lista.forEach(b => { const el = elDe(b); if (el) el.classList.add('vp-sel'); });
        $('vp-dis-vacio').hidden = true; $('vp-dis-guia-cuerpo').hidden = true; $('vp-dis-varios').hidden = false;
        $('vp-varios-n').textContent = String(lista.length);
        document.querySelectorAll('[data-dist]').forEach(b => { b.disabled = lista.filter(x => !x.config.bloqueado).length < 3; });
        if (pestana === 'insertar' || pestana === 'hoja') irAPestana('props');
        pintarCapas(); pintarCtx();
    }
    const alternar = b => elegirVarios(grupo.includes(b) ? grupo.filter(x => x !== b) : [...grupo, b]);
    function acomodarVarios(modo) {
        const mov = grupo.filter(b => !b.config.bloqueado);
        if (!mov.length) return avisar('Todos están bloqueados');
        // Si hay un bloque bloqueado, los demás se alinean con él: es el que no se puede mover
        const fijos = grupo.filter(b => b.config.bloqueado), c = cajaDe(fijos.length ? fijos : mov);
        const poner = {
            izq: b => { b.x = c.x; }, cx: b => { b.x = c.x + (c.w - b.w) / 2; }, der: b => { b.x = c.x + c.w - b.w; },
            sup: b => { b.y = c.y; }, cy: b => { b.y = c.y + (c.h - b.h) / 2; }, inf: b => { b.y = c.y + c.h - b.h; },
            ancho: b => { b.w = (fijos[0] || mov[0]).w; }, alto: b => { b.h = (fijos[0] || mov[0]).h; },
        }[modo];
        if (poner) mov.forEach(poner);
        else {   // distribuir: el mismo espacio entre todos, sin mover los de los extremos
            const [p, l] = modo === 'dh' ? ['x', 'w'] : ['y', 'h'], o = mov.slice().sort((a, b) => a[p] - b[p]), u = o[o.length - 1];
            if (o.length < 3) return;
            const hueco = (Math.max(...o.map(b => b[p] + b[l])) - o[0][p] - o.reduce((t, b) => t + b[l], 0)) / (o.length - 1);
            let pos = o[0][p];
            o.forEach(b => { if (b !== o[0] && (b !== u || hueco < 0)) b[p] = pos; pos += b[l] + hueco; });
        }
        mov.forEach(b => { b.x = redond(Math.max(0, Math.min(100 - b.w, b.x))); b.y = redond(Math.max(0, Math.min(100 - b.h, b.y))); b.w = redond(b.w); b.h = redond(b.h); aplicar(b); });
        marcarSucio();
    }
    $('vp-dis-varios').addEventListener('click', e => {
        const b = e.target.closest('button'); if (!b) return;
        if (b.dataset.alin || b.dataset.dist) acomodarVarios(b.dataset.alin || b.dataset.dist);
        else if (b.dataset.v === 'copiar') copiar();
        else if (b.dataset.v === 'duplicar') duplicarElegidos();
        else if (b.dataset.v === 'quitar') quitarVarios();
    });
    async function quitarVarios() {
        const lista = grupo.slice();
        if (!(await window.confirmarModal({ titulo: '¿Quitar ' + lista.length + ' bloques?', mensaje: 'Se quitan de esta lámina; las tablas siguen en el catálogo. Se aplica al guardar el diseño.', aceptar: 'Sí, quitar', iconoBoton: 'fa-trash-can' }))) return;
        lista.forEach(b => { const el = elDe(b); if (el) el.remove(); });
        bloques = bloques.filter(b => !lista.includes(b));
        normalizarZ(); seleccionar(null); marcarSucio(); pintarCapas();
    }

    // Portapapeles del proyecto: sirve entre láminas y entre pestañas. Se guarda la referencia, no el contenido
    const LLAVE_CLIP = 'vp-portapapeles-' + D.proyecto;
    const leerClip = () => { try { const c = JSON.parse(guardado(LLAVE_CLIP, 'null')); return c && Array.isArray(c.bloques) && c.bloques.length ? c : null; } catch (_) { return null; } };
    const esMateriales = b => b.tipo === 'tabla' && ((D.tablas || {})[b.config.tabla_id] || {}).tipo === 'materiales';
    function copiar() {
        const van = grupo.filter(b => b.tipo !== 'plano' && !esMateriales(b)).sort((a, b) => a.z - b.z);
        if (!van.length) return avisar('El plano y la tabla de materiales son de cada lámina: no se copian');
        guarda(LLAVE_CLIP, JSON.stringify({ lamina: D.lamina, bloques: van.map(b => ({ tipo: b.tipo, x: b.x, y: b.y, w: b.w, h: b.h, config: b.config, titulo: b.tipo === 'tabla' ? ((D.tablas || {})[b.config.tabla_id] || {}).titulo : undefined })) }));
        pintarPegar();
        avisar((van.length === 1 ? '1 bloque copiado' : van.length + ' bloques copiados') + (van.length < grupo.length ? ' (sin planos ni tabla de materiales)' : '') + '. Pega aquí o en otra lámina del proyecto');
    }
    function poner(lista, desp) {
        const nuevos = [], fuera = [];
        lista.forEach(o => {
            if (bloques.length >= 80) { fuera.push(o); return; }
            if (!D.tipos[o.tipo] || o.tipo === 'plano' || (UNICOS.includes(o.tipo) && bloques.some(b => b.tipo === o.tipo))) { fuera.push(o); return; }
            const config = JSON.parse(JSON.stringify(o.config || {}));
            delete config.bloqueado;
            if (o.tipo === 'tabla') {
                if (!config.tabla_id) { fuera.push(o); return; }
                config.copiar = 1;   // al guardar, el servidor crea una copia independiente
                if (!config.nombre && o.titulo) config.nombre = String(o.titulo).slice(0, 60);
            }
            const w = Math.max(1, Math.min(100, +o.w || 10)), h = Math.max(.5, Math.min(100, +o.h || 5));
            const b = crearBloque(o.tipo, config, Math.max(0, Math.min(100 - w, (+o.x || 0) + desp)), Math.max(0, Math.min(100 - h, (+o.y || 0) + desp)), w, h);
            if (config.oculto) { const el = elDe(b); if (el) el.classList.add('vp-b-oculto'); }
            nuevos.push(b);
        });
        if (nuevos.length) elegirVarios(nuevos);
        if (fuera.length) avisar(fuera.length + ' no se pegaron: ya estaban en la lámina o no caben más');
        return nuevos;
    }
    function pegar() {
        const c = leerClip();
        if (!c) return;
        const misma = +c.lamina === +D.lamina;
        poner(c.bloques, misma ? 2 : 0);
        if (misma) { c.bloques.forEach(b => { b.x = +b.x + 2; b.y = +b.y + 2; }); guarda(LLAVE_CLIP, JSON.stringify(c)); }   // otro pegado no queda encima
    }
    function duplicarElegidos() {
        const van = grupo.filter(b => !SIN_COPIA.includes(b.tipo));
        if (!van.length) return avisar('Este tipo de bloque no se duplica');
        poner(van.sort((a, b) => a.z - b.z), 2);
    }
    function pintarPegar() {
        const c = leerClip(), b = $('vp-dis-pegar');
        b.hidden = !c;
        if (c) b.querySelector('span').textContent = c.bloques.length === 1 ? 'Pegar bloque copiado' : 'Pegar ' + c.bloques.length + ' bloques copiados';
    }
    $('vp-dis-pegar').addEventListener('click', pegar);
    window.addEventListener('storage', e => { if (e.key === LLAVE_CLIP) pintarPegar(); });

    async function quitar(b) {
        const aviso = b.tipo === 'tabla' ? 'Se quita la tabla de esta lámina (sigue en el catálogo).' : 'Se quita este bloque de la lámina.';
        const ok = await window.confirmarModal({ titulo: '¿Quitar «' + nombreDe(b) + '»?', mensaje: aviso + ' Se aplica al guardar el diseño.', aceptar: 'Sí, quitar', iconoBoton: 'fa-trash-can' });
        if (!ok) return;
        const el = elDe(b); if (el) el.remove();
        bloques = bloques.filter(x => x !== b);
        normalizarZ();
        seleccionar(null); marcarSucio(); pintarCapas();
    }

    // ---- Campos según el tipo ----
    const campo = (id, etiqueta, html) => '<div class="campo"><label for="' + id + '">' + etiqueta + '</label>' + html + '</div>';
    const opciones = (lista, actual) => lista.map(([v, t]) => '<option value="' + esc(v) + '"' + (v === actual ? ' selected' : '') + '>' + esc(t) + '</option>').join('');
    const ALIN = [['izquierda', 'Izquierda'], ['centro', 'Centro'], ['derecha', 'Derecha']];

    function pintarCampos(b) {
        const c = b.config;
        let h = campo('vp-c-nombre', 'Nombre de la capa', '<input type="text" id="vp-c-nombre" maxlength="60" value="' + esc(c.nombre || '') + '" placeholder="' + esc(D.tipos[b.tipo] || b.tipo) + '">');
        if (['titulo', 'supervisor', 'fecha', 'texto'].includes(b.tipo)) {
            const auto = { titulo: 'Automático: proyecto y título de la lámina', supervisor: 'Automático: el supervisor de la lámina', fecha: 'Automático: UPDATED con la fecha de hoy', texto: '' }[b.tipo];
            const def = { titulo: 'izquierda', supervisor: 'izquierda', fecha: 'derecha', texto: 'izquierda' };
            h += campo('vp-c-texto', 'Texto', '<textarea id="vp-c-texto" rows="3" placeholder="' + esc(auto) + '">' + esc(c.texto || '') + '</textarea>');
            h += '<div class="vp-dis-fila">' + campo('vp-c-tamano', 'Letra (pt)', '<input type="number" id="vp-c-tamano" min="3" max="120" step="0.5" value="' + esc(c.tamano || '') + '" placeholder="auto">') +
                campo('vp-c-alinear', 'Alineación', '<select id="vp-c-alinear"><option value="">' + (b.tipo === 'titulo' ? 'Centro' : 'Por defecto') + '</option>' + opciones(ALIN, c.alinear || '') + '</select>') + '</div>';
            h += '<div class="vp-dis-fila"><label class="text-sm"><input type="checkbox" id="vp-c-negrita"' + (c.negrita ? ' checked' : '') + '> Negrita</label>' +
                '<label class="text-sm">Color <input type="color" id="vp-c-color" value="' + esc(c.color || '#000000') + '"></label><button type="button" class="btn btn-sm btn-ghost" id="vp-c-color-auto">Auto</button></div>';
        } else if (b.tipo === 'logo') {
            h += campo('vp-c-cual', 'Logo', '<select id="vp-c-cual">' + opciones([['contratista', 'Del contratista'], ['empresa', 'De la empresa']], c.cual || 'contratista') + '</select>');
            h += campo('vp-c-alinear', 'Alineación', '<select id="vp-c-alinear">' + opciones(ALIN, c.alinear || (c.cual === 'empresa' ? 'derecha' : 'izquierda')) + '</select>');
        } else if (b.tipo === 'tareas') {
            h += campo('vp-c-titulo', 'Título de la tabla', '<input type="text" id="vp-c-titulo" maxlength="200" value="' + esc(c.titulo || '') + '" placeholder="Automático: nombre de las partidas">');
            h += '<div class="vp-dis-fila">' + campo('vp-c-seq', 'Numeración (SEQ)', '<select id="vp-c-seq">' + opciones([['continuo', 'Continua 1..n'], ['partida', 'La de cada partida, con subtítulos']], c.seq || 'continuo') + '</select>') +
                '<div class="campo"><label for="vp-c-color">Color de la tabla</label><input type="color" id="vp-c-color" value="' + esc(c.color || colorAutoTareas(c)) + '"> ' +
                '<button type="button" class="btn btn-sm btn-ghost" id="vp-c-color-auto" title="Vuelve a usar el color que tiene la partida en el programa de obra"' + (c.color ? '' : ' disabled') + '><i class="fa-solid fa-link"></i> Reconectar con el programa</button>' +
                '<small id="vp-c-color-estado" class="text-muted" style="display:block">' + estadoColorTareas(c) + '</small></div></div>';
            h += '<div class="campo"><label class="text-sm"><input type="checkbox" id="vp-c-sub"' + (c.subactividades ? ' checked' : '') + '> Incluir subactividades</label><p class="text-sm text-muted">Agrega debajo de cada actividad sus subactividades, con su propio inicio, fin, avance y restricciones. Se ve al guardar el diseño.</p></div>';
            h += '<div class="campo"><label>Partidas y actividades</label><p class="text-sm text-muted">Marca las partidas completas o solo algunas actividades. Se ve al guardar el diseño.</p><div id="vp-fuentes" class="vp-fuentes"></div></div>';
            const f = c.filtro || {}, est = f.estados || [], chk = (id, on, txt) => '<label class="text-sm"><input type="checkbox" data-f="' + id + '"' + (on ? ' checked' : '') + '> ' + txt + '</label>';
            h += campo('vp-c-rec', 'Columnas de recovery', '<select id="vp-c-rec">' + opciones([['', 'Las de la lámina (' + D.recovery.n + ')'], ...Array.from({ length: D.recovery.max + 1 }, (_, i) => [String(i), i ? String(i) : 'Ninguna'])], c.recovery == null ? '' : String(c.recovery)) + '</select>');
            h += '<details class="campo vp-filtro" id="vp-filtro"' + (Object.keys(f).length ? ' open' : '') + '><summary><i class="fa-solid fa-filter" aria-hidden="true"></i> Mostrar solo…</summary><p class="text-sm text-muted">La tabla muestra las tareas elegidas que cumplan todo lo marcado. El dibujo del plano no cambia. En el PDF el periodo se cuenta desde la fecha de emisión.</p>' +
                '<div class="vp-filtro-est">' + [['no_iniciada', 'No iniciadas'], ['en_proceso', 'En proceso'], ['completada', 'Completadas']].map(x => chk('e:' + x[0], est.includes(x[0]), x[1])).join('') + '</div>' +
                '<div class="vp-dis-fila">' + campo('vp-f-periodo', 'Periodo', '<select id="vp-f-periodo" data-f="periodo">' + opciones([['', 'Cualquier fecha'], ['semana', 'Esta semana'], ['proxima', 'La próxima semana'], ['semanas', 'Las próximas semanas'], ['mes', 'Este mes']], f.periodo || '') + '</select>') +
                campo('vp-f-semanas', 'Semanas', '<input type="number" id="vp-f-semanas" data-f="semanas" min="1" max="12" value="' + (f.semanas || 3) + '"' + (f.periodo === 'semanas' ? '' : ' disabled') + '>') + '</div>' +
                chk('atrasadas', f.atrasadas, 'Sumar lo atrasado sin terminar').replace('<input', '<input' + (f.periodo ? '' : ' disabled')) + chk('restriccion', f.restriccion, 'Con restricción activa') + chk('critica', f.critica, 'En ruta crítica') +
                campo('vp-f-resp', 'Responsable contiene', '<input type="text" id="vp-f-resp" data-f="responsable" maxlength="80" value="' + esc(f.responsable || '') + '">') + '</details>';
            h += '<div class="campo"><label>Columnas</label><p class="text-sm text-muted">Mueve las columnas de izquierda a derecha o agrega columnas de texto propias (se capturan en la lámina). Se ve al guardar el diseño.</p><ul id="vp-cols" class="vp-capas-lista"></ul>' +
                '<button type="button" class="btn btn-sm btn-primary" id="vp-col-mas"><i class="fa-solid fa-plus"></i> Agregar columna de texto</button> <select id="vp-col-prog" class="vp-sel-prog" aria-label="Agregar campo del programa"></select><p class="text-sm text-muted" id="vp-col-nota" hidden></p></div>';
        } else if (b.tipo === 'tabla') {
            const t = (D.tablas || {})[(c.tabla_id || 0)] || {};
            h += '<p class="text-sm">Tabla: <strong>' + esc(t.titulo || '') + '</strong></p><p class="text-sm"><a href="/vplan/tablas/editar?proyecto=' + D.proyecto + '&id=' + (c.tabla_id || 0) + '">Editar sus datos</a></p>' +
                '<p class="text-sm text-muted">El tamaño de la letra se ajusta solo al espacio del bloque.</p>';
            if (t.materiales) {
                const m = t.materiales, oc = m.ocultas.map(x => x.toLowerCase()), chk = (k, v, on, txt) => '<label class="text-sm"><input type="checkbox" data-mat="' + k + '" value="' + esc(v) + '"' + (on ? ' checked' : '') + '> ' + esc(txt) + '</label>';
                h += '<div class="campo vp-mat-cfg" id="vp-mat-cfg">' + chk('numerar', '1', m.numerar, 'Numerar las marcas en el plano (M-01, M-02…)') + chk('medidas', '1', m.medidas, 'Mostrar longitud y área según la escala') +
                    '<fieldset><legend class="text-sm">Columnas visibles en la lámina</legend>' + m.columnas.map(x => chk('col', x, !oc.includes(x.toLowerCase()), x)).join('') + '</fieldset></div>';
            }
        } else if (b.tipo === 'imagen') {
            h += '<p class="text-sm text-muted">' + (c.ref ? '<i class="fa-solid fa-link"></i> Vinculada a su simbología o símbolo: si lo editas, esta imagen se actualiza sola al abrir la lámina. ' : 'Copia de un símbolo o simbología. ') + 'Se ajusta al bloque sin deformarse; cambia el tamaño arrastrando las esquinas.</p>' +
                campo('vp-c-alinear', 'Alineación', '<select id="vp-c-alinear">' + opciones(ALIN, c.alinear || 'centro') + '</select>');
        } else if (b.tipo === 'qr') {
            h += campo('vp-c-texto', 'Texto debajo', '<input type="text" id="vp-c-texto" maxlength="60" value="' + esc(c.texto || '') + '" placeholder="Automático: revisión y «Verifica si es la vigente»"' + (c.sin_texto ? ' disabled' : '') + '>') +
                '<div class="campo"><label class="text-sm"><input type="checkbox" id="vp-c-sintexto"' + (c.sin_texto ? ' checked' : '') + '> Solo el código, sin texto</label></div>' +
                '<p class="text-sm text-muted">Al escanearlo se abre esta lámina (hay que tener cuenta y acceso) y avisa si la hoja impresa ya no es la vigente. Para que se lea bien, déjalo de 2.5 cm o más.</p>';
        } else if (b.tipo === 'cajetin') {
            const cjs = (D.biblioteca && D.biblioteca.cajetines) || [];
            h += campo('vp-c-cajetin', 'Cajetín', '<select id="vp-c-cajetin">' + opciones(cjs.map(x => [String(x.id), x.nombre]), String(c.cajetin_id || 0)) + '</select>');
            h += campo('vp-c-tamano', 'Letra (pt)', '<input type="number" id="vp-c-tamano" min="3" max="60" step="0.5" value="' + esc(c.tamano || '') + '" placeholder="auto">');
            h += '<p class="text-sm text-muted">Los datos ({proyecto}, {titulo}, {fecha}…) se llenan solos. Edita las filas en <a href="/simbolos?proyecto=' + D.proyecto + '#cajetines" target="_blank" rel="noopener">Símbolos › Cajetines</a>.</p>';
        } else if (b.tipo === 'estampa') {
            const ests = (D.biblioteca && D.biblioteca.estampas) || [];
            const acts = [['0', '— Ninguna —']];
            D.partidas.forEach(p => p.actividades.forEach(a => acts.push([String(a.id), p.codigo + '.' + a.seq + ' · ' + a.nombre])));
            h += campo('vp-c-estampa', 'Estampa', '<select id="vp-c-estampa"><option value="0">— Elegir —</option>' + opciones(ests.map(x => [String(x.id), x.nombre]), String(c.estampa_id || 0)) + '</select>');
            h += campo('vp-c-efm', 'Fecha de las etiquetas de fecha', '<select id="vp-c-efm">' + opciones([['hoy', 'La de hoy (se actualiza sola)'], ['fija', 'Una fecha fija']], c.fecha_modo || 'hoy') + '</select>');
            if (c.fecha_modo === 'fija') h += campo('vp-c-efecha', 'Fecha', '<input type="date" id="vp-c-efecha" value="' + esc(c.fecha || '') + '">');
            h += campo('vp-c-eact', 'Actividad (para las etiquetas «de la actividad»)', '<select id="vp-c-eact">' + opciones(acts, String(c.actividad_id || 0)) + '</select>');
            const est = ests.find(x => +x.id === +(c.estampa_id || 0));
            const atrs = (est && Array.isArray(est.atributos)) ? est.atributos : [];
            if (atrs.length) {
                h += '<div class="vp-est-atrs"><p class="text-sm text-muted">Atributos editables (vacío = valor por defecto de la estampa):</p>';
                atrs.forEach(a => {
                    const tipo = a.tipo === 'numero' ? 'number' : (a.tipo === 'fecha' ? 'date' : 'text');
                    const valor = (c.estampa_atributos && c.estampa_atributos[a.clave] != null) ? c.estampa_atributos[a.clave] : '';
                    const etqTipo = a.tipo === 'numero' ? 'Número' : (a.tipo === 'fecha' ? 'Fecha' : 'Texto');
                    const ph = a.valor !== '' && a.valor != null ? 'Por defecto: ' + a.valor : 'Valor para este bloque…';
                    h += campo('vp-c-eatr-' + esc(a.clave), esc(a.nombre || a.clave) + ' <small class="text-muted">(' + etqTipo + ')</small>',
                        '<input type="' + tipo + '" id="vp-c-eatr-' + esc(a.clave) + '" data-est-atr="' + esc(a.clave) + '"' + (tipo === 'number' ? ' step="any"' : '') + ' value="' + esc(valor) + '" placeholder="' + esc(ph) + '">');
                });
                h += '</div>';
            } else if (est) {
                h += '<p class="text-sm text-muted">Esta estampa no tiene atributos editables propios. Puedes crearlos en <a href="/simbolos?proyecto=' + D.proyecto + '&editar=' + (c.estampa_id || 0) + '#estampas" target="_blank" rel="noopener">Símbolos › Estampas inteligentes</a>.</p>';
            }
            h += '<p class="text-sm text-muted">El contenido se llena solo con los datos del proyecto y se actualiza cada vez que abres la lámina. Cambia las etiquetas en <a href="/simbolos?proyecto=' + D.proyecto + '&editar=' + (c.estampa_id || 0) + '#estampas" target="_blank" rel="noopener">Símbolos › Estampas inteligentes</a>.</p>';
        } else if (b.tipo === 'plano') {
            h += '<p class="text-sm text-muted">La imagen se ajusta al bloque sin deformarse. Lo dibujado se cambia en «Dibujar».</p>' +
                (c.adicional ? '<p class="text-sm text-muted">Guarda el diseño para poder subir su imagen.</p>'
                    : '<button type="button" class="btn btn-sm btn-ghost" data-plano-cambiar data-plano="' + (c.plano_id || 0) + '"><i class="fa-regular fa-image"></i> Cambiar la imagen…</button>');
        } else {
            h += '<p class="text-sm text-muted">La imagen se ajusta al bloque sin deformarse. Se cambia en «Editar lámina».</p>';
        }
        // La paleta de colores de la plataforma (selector-color.js) también en los campos nuevos de este panel
        document.querySelectorAll('.ve-paleta').forEach(p => { if (p._dueno && !p._dueno.isConnected) p.remove(); else p.hidden = true; });
        panel.innerHTML = h;
        enlazarCampos(b);
        if (window.VPColor) window.VPColor.iniciar(panel);
        $('vp-c-nombre').addEventListener('input', e => {
            const v = e.target.value.trim();
            if (v) c.nombre = v; else delete c.nombre;
            const et = elDe(b) && elDe(b).querySelector('.vp-ov-etq'); if (et) et.textContent = nombreDe(b);
            $('vp-dis-tipo').textContent = nombreDe(b);
            marcarSucio(); pintarCapas();
        });
        if (b.tipo === 'tareas') { pintarFuentes(b); pintarColumnas(b); }
    }

    function enlazarCampos(b) {
        const c = b.config;
        const g = id => document.getElementById(id);
        const vivo = () => {   // vista previa de textos y letra sin recargar
            if (b.tipo === 'tareas') colorTareasUI(b);
            const el = elDe(b), t = el && el.querySelector('.vp-txt');
            if (!t) return;
            if ((c.texto || '').trim()) t.innerHTML = '<div>' + (c.texto).split('\n').map(l => '<div>' + esc(l) + '</div>').join('') + '</div>';
            if (c.tamano) t.style.fontSize = (c.tamano / 1224.57 * 100) + 'cqw';
            t.style.fontWeight = c.negrita ? '700' : (b.tipo === 'titulo' ? '700' : '');
            if (c.color) t.style.color = c.color;
            const al = c.alinear || { titulo: 'centro', fecha: 'derecha' }[b.tipo] || 'izquierda';
            t.style.justifyContent = { izquierda: 'flex-start', centro: 'center', derecha: 'flex-end' }[al];
            t.style.textAlign = al === 'centro' ? 'center' : al === 'derecha' ? 'right' : 'left';
        };
        const ligar = (id, evento, fn) => { const i = g(id); if (i) i.addEventListener(evento, e => { fn(e.target); marcarSucio(); vivo(); }); };
        ligar('vp-c-texto', 'input', i => c.texto = i.value);
        ligar('vp-c-tamano', 'input', i => { c.tamano = num(i.value, 0) || 0; });
        ligar('vp-c-alinear', 'change', i => { if (i.value) c.alinear = i.value; else delete c.alinear; });
        ligar('vp-c-negrita', 'change', i => c.negrita = i.checked);
        ligar('vp-c-cual', 'change', i => { c.cual = i.value; });
        ligar('vp-c-sintexto', 'change', i => { c.sin_texto = i.checked; g('vp-c-texto').disabled = i.checked; });
        ligar('vp-c-cajetin', 'change', i => { c.cajetin_id = +i.value || 0; });
        ligar('vp-c-estampa', 'change', i => { c.estampa_id = +i.value || 0; delete c.estampa_atributos; cargarEstampa(b); pintarCampos(b); });
        ligar('vp-c-efm', 'change', i => { c.fecha_modo = i.value; if (i.value !== 'fija') c.fecha = ''; cargarEstampa(b); pintarCampos(b); });
        ligar('vp-c-efecha', 'change', i => { c.fecha = i.value; cargarEstampa(b); });
        ligar('vp-c-eact', 'change', i => { c.actividad_id = +i.value || 0; cargarEstampa(b); });
        panel.querySelectorAll('[data-est-atr]').forEach(inp => {
            const ev = inp.type === 'date' || inp.tagName === 'SELECT' ? 'change' : 'input';
            inp.addEventListener(ev, () => {
                const k = inp.dataset.estAtr, v = inp.value.trim();
                if (v === '') {
                    if (c.estampa_atributos) { delete c.estampa_atributos[k]; if (!Object.keys(c.estampa_atributos).length) delete c.estampa_atributos; }
                } else {
                    (c.estampa_atributos = c.estampa_atributos || {})[k] = inp.type === 'number' ? inp.value : v;
                }
                marcarSucio(); cargarEstampa(b);
            });
        });
        ligar('vp-c-titulo', 'input', i => c.titulo = i.value);
        ligar('vp-c-seq', 'change', i => c.seq = i.value);
        ligar('vp-c-rec', 'change', i => { if (i.value === '') delete c.recovery; else c.recovery = +i.value; });
        const mat = g('vp-mat-cfg');
        if (mat) mat.addEventListener('change', async () => {
            const v = k => [...mat.querySelectorAll('[data-mat="' + k + '"]')], d = new URLSearchParams({ proyecto: D.proyecto, lamina: D.lamina, tabla: c.tabla_id });
            if (v('numerar')[0].checked) d.set('numerar', 1);
            if (v('medidas')[0].checked) d.set('medidas', 1);
            v('col').filter(x => !x.checked).forEach(x => d.append('ocultas[]', x.value));
            await conServidor(d, '/api/vplan/materiales/config', 'No se pudo guardar: deja al menos una columna visible');
            const b2 = bloques.find(x => x.tipo === 'tabla' && x.config.tabla_id === c.tabla_id);
            if (b2) seleccionar(b2, true);
        });
        ligar('vp-c-sub', 'change', i => c.subactividades = i.checked);
        ligar('vp-c-color', 'input', i => c.color = i.value);
        const auto = g('vp-c-color-auto');
        if (auto) auto.addEventListener('click', () => { c.color = ''; marcarSucio(); if (b.tipo === 'tareas') colorTareasUI(b); if (b.tipo !== 'tareas') { const t = elDe(b).querySelector('.vp-txt'); if (t) t.style.color = ''; } });
    }

    // Color de una tabla de tareas: propio (independiente) o conectado al color de la partida en el programa de obra
    function colorAutoTareas(c) {
        const f = (c.fuentes || [])[0], p = f && (D.partidas || []).find(x => x.id === f.partida);
        return p && /^#[0-9a-f]{6}$/i.test(p.color || '') ? p.color : '#5b82b4';
    }
    function estadoColorTareas(c) { return c.color ? 'Color propio: ya no cambia con el programa de obra.' : 'Conectado al color de la partida en el programa de obra.'; }
    function colorTareasUI(b) {
        const c = b.config, col = c.color || colorAutoTareas(c);
        const inp = document.getElementById('vp-c-color'), btn = document.getElementById('vp-c-color-auto'), est = document.getElementById('vp-c-color-estado');
        if (inp && !c.color) inp.value = col;
        if (btn) btn.disabled = !c.color;
        if (est) est.textContent = estadoColorTareas(c);
        const tab = elDe(b) && elDe(b).querySelector('.vp-programa');
        if (tab) {   // vista previa sin recargar
            const n = parseInt(col.slice(1), 16), lum = (0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)) / 255;
            tab.style.setProperty('--vp-c', col); tab.style.setProperty('--vp-t', lum > 0.6 ? '#000000' : '#ffffff');
        }
    }

    // Columnas de un bloque de tareas: orden horizontal y columnas de texto propias
    const COLS_BASE = [['seq', '# SEQ'], ['tarea', 'TASK'], ['inicio', 'START'], ['fin', 'FINISH'], ['rec', 'RECOVERY (según la lámina)'], ['pct', '%'], ['restr', 'CONSTRAINS']];
    // Campos del programa de obra (Diseñar programa): se agregan a voluntad; el título es el que el usuario les puso
    const COLS_PROG = () => Object.entries(D.programaCols || {});
    function ordenColumnas(c) {
        const ids = (c.columnas || []).map(x => 'x:' + x.id), validos = COLS_BASE.map(x => x[0]).concat(COLS_PROG().map(x => x[0]), ids);
        const o = (c.orden || []).filter((t, i, a) => validos.includes(t) && a.indexOf(t) === i);
        COLS_BASE.forEach((x, i) => { if (!o.includes(x[0])) o.splice(Math.min(i, o.length), 0, x[0]); });
        ids.forEach(t => { if (!o.includes(t)) o.push(t); });
        return o;
    }
    function pintarColumnas(b) {
        const c = b.config, ul = document.getElementById('vp-cols');
        if (!ul) return;
        const orden = c.orden = ordenColumnas(c);
        ul.innerHTML = orden.map((t, i) => {
            const prog = COLS_PROG().find(x => x[0] === t);
            const base = COLS_BASE.find(x => x[0] === t) || (prog ? [t, prog[1] + ' (programa)'] : null), col = base ? null : (c.columnas || []).find(x => 'x:' + x.id === t);
            return '<li class="vp-capa" data-t="' + esc(t) + '"><span class="vp-capa-nombre">' + (base ? esc(base[1]) : '<input type="text" class="vp-col-tit" maxlength="40" placeholder="Título de la columna" value="' + esc(col.titulo) + '">') + '</span>' +
                '<button type="button" class="vp-ib" data-m="-1" title="Mover a la izquierda"' + (i === 0 ? ' disabled' : '') + '><i class="fa-solid fa-arrow-left"></i></button>' +
                '<button type="button" class="vp-ib" data-m="1" title="Mover a la derecha"' + (i === orden.length - 1 ? ' disabled' : '') + '><i class="fa-solid fa-arrow-right"></i></button>' +
                (!base || prog ? '<button type="button" class="vp-ib" data-q="1" title="Quitar la columna"><i class="fa-solid fa-trash-can"></i></button>' : '') + '</li>';
        }).join('');
        ul.querySelectorAll('li').forEach(li => {
            const t = li.dataset.t;
            li.querySelectorAll('[data-m]').forEach(bt => bt.addEventListener('click', () => {
                const i = c.orden.indexOf(t), j = i + (+bt.dataset.m);
                if (j < 0 || j >= c.orden.length) return;
                [c.orden[i], c.orden[j]] = [c.orden[j], c.orden[i]]; marcarSucio(); pintarColumnas(b);
            }));
            const tit = li.querySelector('.vp-col-tit');
            if (tit) tit.addEventListener('input', () => { c.columnas.find(x => 'x:' + x.id === t).titulo = tit.value; marcarSucio(); });
            const q = li.querySelector('[data-q]');
            if (q) q.addEventListener('click', () => {
                c.columnas = (c.columnas || []).filter(x => 'x:' + x.id !== t); c.orden = c.orden.filter(x => x !== t);
                if (!c.columnas.length) delete c.columnas;
                marcarSucio(); pintarColumnas(b);
            });
        });
        document.getElementById('vp-col-mas').disabled = (c.columnas || []).length >= 6;
        const sel = document.getElementById('vp-col-prog');
        if (sel) {
            const faltan = COLS_PROG().filter(x => !orden.includes(x[0]));
            sel.innerHTML = '<option value="">+ Agregar campo del programa…</option>' + faltan.map(x => '<option value="' + esc(x[0]) + '">' + esc(x[1]) + '</option>').join('');
            sel.disabled = !faltan.length;
        }
        // Línea base y ruta crítica salen vacías si el proyecto no las tiene: se dice aquí, no al imprimir
        const nota = document.getElementById('vp-col-nota'), hay = D.programaFuentes || {}, tiene = ks => orden.some(t => ks.includes(t)), av = [];
        if (tiene(['lb_inicio', 'lb_fin', 'variacion'])) av.push(hay.linea_base ? 'Se compara con la línea base «' + hay.linea_base + '».' : 'Este proyecto aún no tiene línea base: esas columnas saldrán vacías.');
        if ((tiene(['critica', 'holgura']) || (c.filtro || {}).critica) && !hay.dependencias) av.push('La ruta crítica necesita dependencias entre actividades (Dependencias de obra).');
        if (nota) { nota.textContent = av.join(' '); nota.hidden = !av.length; }
    }
    /** Lee el panel «Mostrar solo…» y lo deja en la configuración del bloque (sin claves vacías) */
    document.addEventListener('change', e => {
        const caja = e.target.closest && e.target.closest('#vp-filtro');
        if (!caja || !seleccion) return;
        const v = k => caja.querySelector('[data-f="' + k + '"]'), f = {}, per = v('periodo').value;
        const est = ['no_iniciada', 'en_proceso', 'completada'].filter(k => v('e:' + k).checked);
        if (est.length && est.length < 3) f.estados = est;
        if (per) { f.periodo = per; if (per === 'semanas') f.semanas = Math.max(1, Math.min(12, +v('semanas').value || 3)); if (v('atrasadas').checked) f.atrasadas = true; }
        ['restriccion', 'critica'].forEach(k => { if (v(k).checked) f[k] = true; });
        if (v('responsable').value.trim()) f.responsable = v('responsable').value.trim();
        v('semanas').disabled = per !== 'semanas'; v('atrasadas').disabled = !per;
        if (Object.keys(f).length) seleccion.config.filtro = f; else delete seleccion.config.filtro;
        marcarSucio(); pintarColumnas(seleccion);
    });
    document.addEventListener('change', e => {
        const sel = e.target.closest && e.target.closest('#vp-col-prog');
        if (!sel || !sel.value || !seleccion) return;
        const c = seleccion.config;
        c.orden = ordenColumnas(c);
        if (!c.orden.includes(sel.value)) c.orden.push(sel.value);
        marcarSucio(); pintarColumnas(seleccion);
    });
    document.addEventListener('click', e => {
        const bt = e.target.closest && e.target.closest('#vp-col-mas');
        if (!bt || !seleccion) return;
        const c = seleccion.config;
        if ((c.columnas || []).length >= 6) return;
        const id = Math.random().toString(36).slice(2, 8);
        (c.columnas = c.columnas || []).push({ id, titulo: 'COLUMNA' });
        (c.orden = ordenColumnas(c)); marcarSucio(); pintarColumnas(seleccion);
    });

    // Partidas y actividades de un bloque de tareas
    function pintarFuentes(b) {
        const caja = document.getElementById('vp-fuentes');
        const fuentes = b.config.fuentes || [];
        const estado = id => { const f = fuentes.find(x => x.partida === id); return f ? (f.actividades ? new Set(f.actividades) : 'todas') : null; };
        caja.innerHTML = D.partidas.map(p => {
            const st = estado(p.id);
            const marcadas = st === 'todas' ? p.actividades.length : (st ? st.size : 0);
            return '<details class="vp-fuente" data-partida="' + p.id + '"' + (st ? ' open' : '') + '><summary><label><input type="checkbox" class="vp-fp" data-partida="' + p.id + '"' + (marcadas === p.actividades.length && marcadas ? ' checked' : '') + '> <b>' + esc(p.codigo) + '</b> ' + esc(p.nombre) + ' <small class="text-muted">(' + p.actividades.length + ')</small></label></summary>' +
                p.actividades.map(a => '<label class="vp-acts-item"><input type="checkbox" class="vp-fa" data-partida="' + p.id + '" value="' + a.id + '"' + (st === 'todas' || (st && st.has(a.id)) ? ' checked' : '') + '> <b>' + a.seq + '.</b> ' + esc(a.nombre) + (a.subs ? ' <small class="text-muted">(+' + a.subs + ' subactividad' + (a.subs === 1 ? '' : 'es') + ')</small>' : '') + '</label>').join('') + '</details>';
        }).join('');
        caja.querySelectorAll('.vp-fp').forEach(i => { const marc = caja.querySelectorAll('.vp-fa[data-partida="' + i.dataset.partida + '"]:checked').length, tot = caja.querySelectorAll('.vp-fa[data-partida="' + i.dataset.partida + '"]').length; i.indeterminate = marc > 0 && marc < tot; });
        const leer = () => {
            const out = [];
            D.partidas.forEach(p => {
                const todas = [...caja.querySelectorAll('.vp-fa[data-partida="' + p.id + '"]')], marc = todas.filter(x => x.checked).map(x => +x.value);
                if (marc.length) out.push({ partida: p.id, actividades: marc.length === todas.length ? null : marc });
                const pc = caja.querySelector('.vp-fp[data-partida="' + p.id + '"]');
                pc.checked = marc.length === todas.length && marc.length > 0; pc.indeterminate = marc.length > 0 && marc.length < todas.length;
            });
            b.config.fuentes = out; marcarSucio(); colorTareasUI(b);   // si el color sigue conectado al programa, cambia con la primera partida
        };
        caja.addEventListener('change', e => {
            if (e.target.classList.contains('vp-fp')) caja.querySelectorAll('.vp-fa[data-partida="' + e.target.dataset.partida + '"]').forEach(x => x.checked = e.target.checked);
            leer();
        });
    }

    /** Pide al servidor el dibujo de la estampa con datos reales y lo pone dentro del bloque (sin tocar la capa de edición) */
    async function cargarEstampa(b) {
        const el = elDe(b); if (!el) return;
        const c = b.config;
        if (!c.estampa_id) { el.querySelectorAll(':scope > :not(.vp-ov)').forEach(x => x.remove()); el.insertAdjacentHTML('afterbegin', '<p class="vp-vacio-blk">Elige una estampa</p>'); return; }
        try {
            const d = await post('/api/estampas/vista', { proyecto: D.proyecto, id: c.estampa_id, lamina: D.lamina, modo: 'cq', actividad: c.actividad_id || 0, corte: c.fecha_modo === 'fija' ? (c.fecha || '') : '', atributos: JSON.stringify(c.estampa_atributos || {}) });
            el.querySelectorAll(':scope > :not(.vp-ov)').forEach(x => x.remove());
            el.insertAdjacentHTML('afterbegin', d.success ? d.html : '<p class="vp-vacio-blk">' + esc(d.error || 'Estampa no disponible') + '</p>');
        } catch (e) { /* sin conexión: se verá al guardar */ }
    }

    // ================== Insertar ==================
    const DIMS = { titulo: [30, 8], logo: [14, 8], plano: [46, 60], tareas: [47, 40], simbologia: [27, 16], schedule: [16, 16], supervisor: [30, 3], fecha: [30, 3], texto: [30, 6], imagen: [10, 10], cajetin: [26, 16], estampa: [26, 16], qr: [8, 14] };

    /** Crea un bloque nuevo (aún sin guardar) y su capa en la hoja */
    function crearBloque(tipo, config, x, y, w, h) {
        const dims = DIMS[tipo] || [20, 8];
        w = w || dims[0]; h = h || dims[1];
        const b = { id: null, clave: 'n' + (++nuevoN), tipo, x: redond(x == null ? (100 - w) / 2 : x), y: redond(y == null ? (100 - h) / 2 : y), w, h, z: bloques.length,
            config: config || (tipo === 'tareas' ? { fuentes: [], seq: 'continuo' } : tipo === 'logo' ? { cual: 'contratista' } : {}) };
        bloques.push(b);
        const el = document.createElement('div');
        el.className = 'vp-blk vp-b-' + tipo + ' vp-b-nuevo';
        el.dataset.tipo = tipo;
        el.innerHTML = '<p class="vp-vacio-blk">' + esc(D.tipos[tipo]) + '<br><small>Guarda el diseño para ver su contenido</small></p>';
        sheet.appendChild(el);
        asegurarCapa(b, el); aplicar(b); marcarSucio(); pintarCapas();
        return b;
    }
    function agregarBloque(tipo, pos) {
        if (UNICOS.includes(tipo) && bloques.some(b => b.tipo === tipo)) { window.avisoModal('Bloque repetido', 'Esta lámina ya tiene un bloque de ese tipo.'); return; }
        // El primer bloque de plano muestra el principal de la lámina; los siguientes, uno adicional con su propio dibujo
        const planos = tipo === 'plano' ? bloques.filter(b => b.tipo === 'plano') : [];
        if (planos.length && !D.variosPlanos) { window.avisoModal('Bloque repetido', 'Esta lámina ya tiene un bloque de ese tipo.'); return; }
        if (planos.length >= MAX_PLANOS) { window.avisoModal('Demasiados planos', 'Una lámina puede tener hasta ' + MAX_PLANOS + ' planos.'); return; }
        const b = crearBloque(tipo, planos.some(x => !x.config.plano_id && !x.config.adicional) ? { adicional: true } : null);
        centrarEn(b, pos);
        seleccionar(b, true);
        anotarReciente({ t: 'tipo', v: tipo });
    }
    /** Si el bloque se soltó en un punto de la hoja, lo deja centrado ahí */
    const centrarEn = (b, pos) => {
        if (!pos) return;
        b.x = redond(Math.max(0, Math.min(100 - b.w, pos.cx - b.w / 2)));
        b.y = redond(Math.max(0, Math.min(100 - b.h, pos.cy - b.h / 2)));
        aplicar(b); llenarPosicion(b);
    };
    // Fichas de bloques: icono + nombre + para qué sirve. Se pulsa (centro) o se arrastra a la hoja.
    const AYUDAS = { titulo: 'Proyecto y lámina', logo: 'Contratista o empresa', plano: 'Imagen o PDF; puede haber varios', tareas: 'Tabla del programa', schedule: 'Calendario del proyecto', supervisor: 'El supervisor', fecha: 'La de hoy', texto: 'Nota o leyenda', qr: 'Avisa si la hoja impresa ya no es la vigente' };
    function actualizarInsertar() {
        const caja = $('vp-ins-bloques'); if (!caja) return;
        const q = buscaIns();
        const tipos = Object.keys(D.tipos).filter(t => !['tabla', 'imagen', 'cajetin', 'estampa', 'simbologia'].includes(t));
        const visibles = tipos.filter(t => !q || ((D.tipos[t] || '') + ' ' + (AYUDAS[t] || '')).toLowerCase().includes(q));
        cuenta.bloques = visibles.length;
        caja.innerHTML = visibles.map(t => {
            const usado = UNICOS.includes(t) && bloques.some(b => b.tipo === t);
            return '<button type="button" class="pn-ficha" data-tipo="' + t + '"' + (usado ? ' disabled title="Ya está en la lámina"' : '') + '>' +
                '<i class="fa-solid ' + (ICONOS[t] || 'fa-square') + '"></i><b>' + esc(D.tipos[t]) + '</b><small>' + esc(AYUDAS[t] || '') + '</small></button>';
        }).join('') || '<p class="text-sm text-muted">Ningún bloque coincide.</p>';
    }

    // ================== Buscador, categorías y recientes ==================
    const INS = { cat: guardado('vp-dis-inscat', 'bloques') };
    const cuenta = { bloques: 0, simbolos: 0, cajetines: 0, estampas: 0, tablas: 0 };
    const buscaIns = () => { const i = $('vp-ins-todo'); return i ? i.value.trim().toLowerCase() : ''; };
    /** Sección visible: con texto de búsqueda se ven todas las que tengan coincidencias; sin texto, la categoría elegida */
    const CAT_INS = { 'tablas-sf': 'tablas' };   // las hojas de SheetFlow comparten la categoría «Tablas»
    function pintarVisibilidad() {
        const q = buscaIns();
        let total = 0;
        document.querySelectorAll('[data-ins]').forEach(s => {
            const c = s.dataset.ins;
            if (c === 'recientes') { s.hidden = !!q || !recientes.length; return; }
            const cat = CAT_INS[c] || c;
            const v = q ? cuenta[c] > 0 : (INS.cat === 'todo' || INS.cat === cat);
            s.hidden = !v;
            if (v) total += cuenta[c] || 0;
        });
        const nada = $('vp-ins-nada'); if (nada) nada.hidden = !(q && total === 0);
        document.querySelectorAll('[data-cat]').forEach(b => {
            const a = b.dataset.cat === INS.cat;
            b.classList.toggle('activo', a); b.setAttribute('aria-pressed', a ? 'true' : 'false');
        });
    }
    document.querySelectorAll('[data-cat]').forEach(b => b.addEventListener('click', () => {
        INS.cat = b.dataset.cat; guarda('vp-dis-inscat', INS.cat); pintarVisibilidad();
    }));

    // Recientes: lo último insertado, a un clic
    let recientes = [];
    try { const v = JSON.parse(guardado('vp-dis-recientes', '[]')); if (Array.isArray(v)) recientes = v; } catch (_) { recientes = []; }
    const claveRec = r => r.t + ':' + (r.v || r.id || r.src || '');
    const nomBib = (lista, id) => { const x = (lista || []).find(y => (+y.id || 0) === (+id || 0)); return x ? x.nombre : '—'; };
    function anotarReciente(r) {
        recientes = [r, ...recientes.filter(x => claveRec(x) !== claveRec(r))].slice(0, 8);
        guarda('vp-dis-recientes', JSON.stringify(recientes));
        pintarRecientes(); pintarVisibilidad();
    }
    function pintarRecientes() {
        const caja = $('vp-ins-recientes'); if (!caja) return;
        caja.innerHTML = recientes.map(r => {
            if (r.t === 'tipo' && D.tipos[r.v]) return '<button type="button" class="pn-ficha" data-tipo="' + esc(r.v) + '"><i class="fa-solid ' + (ICONOS[r.v] || 'fa-square') + '"></i><b>' + esc(D.tipos[r.v]) + '</b><small>bloque</small></button>';
            if (r.t === 'sim') return '<button type="button" class="vp-sim" data-src="' + esc(r.src) + '" data-nombre="' + esc(r.nombre) + '"' + (r.ref ? ' data-ref="' + esc(r.ref) + '" data-v="' + esc(r.refv || '') + '"' : '') + ' title="' + esc(r.nombre) + '"><img src="' + esc(r.src) + '" alt="" loading="lazy"><span>' + esc(r.nombre) + '</span></button>';
            if (r.t === 'caj') return '<button type="button" class="pn-ficha" data-cajetin="' + (+r.id) + '"><i class="fa-solid fa-table-list"></i><b>' + esc(nomBib((BIB.cajetines || []), r.id)) + '</b><small>cajetín</small></button>';
            if (r.t === 'est') return '<button type="button" class="pn-ficha" data-estampa="' + (+r.id) + '"><i class="fa-solid fa-wand-magic-sparkles"></i><b>' + esc(nomBib((BIB.estampas || []), r.id)) + '</b><small>estampa</small></button>';
            return '';
        }).join('');
    }

    /** Inserta lo que representa un elemento de Insertar (bloque, símbolo, cajetín o estampa); `pos` = punto de la hoja en % */
    function insertarDesdeElemento(el, pos) {
        if (el.dataset.tipo) { agregarBloque(el.dataset.tipo, pos); return; }
        if (el.dataset.estampa) {
            const x = (BIB.estampas || []).find(y => +y.id === +el.dataset.estampa); if (!x) return;
            const blk = crearBloque('estampa', { estampa_id: +x.id, fecha_modo: 'hoy' }, null, null, Math.min(100, x.w || 26), Math.min(100, x.h || 16));
            centrarEn(blk, pos); seleccionar(blk, true); cargarEstampa(blk);
            anotarReciente({ t: 'est', id: +x.id }); return;
        }
        if (el.dataset.cajetin) {
            const id = +el.dataset.cajetin || 0, c = (BIB.cajetines || []).find(x => (+x.id || 0) === id) || {};
            const banda = c.orientacion === 'banda', n = (c.filas || []).length || 4;
            const w = banda ? Math.min(90, Math.max(30, n * 12)) : Math.min(60, Math.max(15, +c.ancho || 26));
            const h = banda ? 6 : Math.min(40, Math.max(6, n * 3.2));
            const blk = crearBloque('cajetin', { cajetin_id: id }, null, null, w, h);
            centrarEn(blk, pos); seleccionar(blk, true);
            anotarReciente({ t: 'caj', id }); return;
        }
        if (el.dataset.src) insertarImagen(el.dataset.src, el.dataset.nombre, el.dataset.ref, el.dataset.v, pos);
    }

    // Un solo clic para todo lo insertable (fichas, símbolos, cajetines, estampas y recientes)
    let arrastroEn = 0;   // para no confundir el clic de después de un arrastre con una inserción
    const recienArrastro = () => Date.now() - arrastroEn < 400;
    const panIns = document.querySelector('[data-pan="insertar"]');
    if (panIns) panIns.addEventListener('click', e => {
        if (recienArrastro()) return;
        const el = e.target.closest('[data-tipo], .vp-sim, [data-cajetin], [data-estampa]');
        if (!el || el.disabled) return;
        insertarDesdeElemento(el, null);
    });

    // Símbolos, simbologías del proyecto y cajetines: se insertan como copia propia (imagen) o como tabla con variables
    const BIB = D.biblioteca || { simbolos: [], graficos: [], cajetines: [], estampas: [] };
    function pintarBiblioteca() {
        const lista = $('vp-sim-lista'); if (!lista) return;
        const q = buscaIns();
        const grupos = {};
        (BIB.simbolos || []).filter(x => !q || (x.nombre + ' ' + x.cat).toLowerCase().includes(q)).forEach(x => { (grupos[x.cat] = grupos[x.cat] || []).push(x); });
        const gr = (BIB.graficos || []).filter(x => !q || x.nombre.toLowerCase().includes(q));
        const sims = gr.filter(x => x.tipo === 'simbologia'), otros = gr.filter(x => x.tipo !== 'simbologia');
        const g0 = {};
        if (sims.length) g0['Simbologías del proyecto'] = sims;
        if (otros.length) g0['Gráficos del proyecto'] = otros;
        Object.keys(grupos).forEach(k => { g0[k] = grupos[k]; });
        Object.keys(grupos).forEach(k => { delete grupos[k]; });
        Object.assign(grupos, g0);
        const btnTodas = $('vp-sim-todas'); if (btnTodas) btnTodas.hidden = !(BIB.graficos || []).some(x => x.tipo === 'simbologia');
        lista.innerHTML = Object.keys(grupos).map(cat => '<h5 class="vp-ins-grupo">' + esc(cat) + '</h5><div class="vp-sim-grid">' + grupos[cat].map(x =>
            '<button type="button" class="vp-sim" data-src="' + esc(x.src) + '" data-nombre="' + esc(x.nombre) + '"' + (x.ref ? ' data-ref="' + esc(x.ref) + '" data-v="' + esc(x.v || '') + '"' : '') + ' title="' + esc(x.nombre) + (x.ref ? ' (vinculada: se actualiza sola)' : '') + '"><img src="' + esc(x.src) + '" alt="" loading="lazy"><span>' + esc(x.nombre) + '</span></button>').join('') + '</div>').join('')
            || '<p class="text-sm text-muted">' + (q ? 'Ningún símbolo coincide.' : 'Sin símbolos.') + '</p>';
        cuenta.simbolos = lista.querySelectorAll('.vp-sim').length;

        const ests = (BIB.estampas || []).filter(x => !q || String(x.nombre).toLowerCase().includes(q));
        const est = $('vp-sim-estampas');
        if (est) est.innerHTML = ests.map(x => '<button type="button" class="pn-ficha" data-estampa="' + (+x.id) + '" title="Estampa inteligente: se actualiza sola con los datos del proyecto"><i class="fa-solid fa-wand-magic-sparkles"></i><b>' + esc(x.nombre) + '</b><small>se llena sola</small></button>').join('')
            || '<p class="text-sm text-muted">' + (q ? 'Ninguna estampa coincide.' : 'Aún no hay estampas. Créalas en <a href="/simbolos?proyecto=' + D.proyecto + '#estampas" target="_blank" rel="noopener">Símbolos › Estampas inteligentes</a>.') + '</p>';
        cuenta.estampas = ests.length;

        const cajs = (BIB.cajetines || []).filter(c => !q || String(c.nombre).toLowerCase().includes(q));
        $('vp-sim-cajetines').innerHTML = cajs.map(c =>
            '<button type="button" class="pn-ficha" data-cajetin="' + (+c.id || 0) + '" title="' + esc(c.orientacion === 'banda' ? 'Banda' : 'Tabla de dos columnas') + '"><i class="fa-solid fa-table-list"></i><b>' + esc(c.nombre) + '</b><small>' + (c.orientacion === 'banda' ? 'banda' : 'cajetín') + '</small></button>').join('')
            || '<p class="text-sm text-muted">' + (q ? 'Ningún cajetín coincide.' : 'Aún no hay cajetines.') + '</p>';
        cuenta.cajetines = cajs.length;
    }
    const rasterizar = url => window.KitEdicion.rasterizar(url, 1024);
    async function insertarImagen(src, nombre, ref, refv, pos) {
        const est = $('vp-sim-estado'); est.textContent = 'Insertando…';
        try {
            const blob = await rasterizar(src);
            const fd = new FormData(); fd.append('lamina', D.lamina); fd.append('imagen', new File([blob], 'simbolo.png', { type: blob.type || 'image/png' }));
            const d = await (await fetch('/api/vplan/imagen', { method: 'POST', body: fd })).json();
            if (!d.success) throw new Error(d.error || 'no se pudo subir');
            const dim = await new Promise(ok => { const i = new Image(); i.onload = () => ok([i.naturalWidth || 1, i.naturalHeight || 1]); i.onerror = () => ok([1, 1]); i.src = d.src; });
            const ancho = Math.min(20, 12), hojaR = (tamano.ancho_mm || 1) / (tamano.alto_mm || 1);
            let w = ancho, h = redond(w * hojaR * dim[1] / dim[0]);
            if (h > 40) { h = 40; w = redond(h / hojaR * dim[0] / dim[1]); }
            const b = crearBloque('imagen', Object.assign({ archivo: d.src.split('/').pop(), nombre }, ref ? { ref, refv: refv || '' } : {}), null, null, w, h);
            const el = elDe(b); if (el) el.innerHTML = '<div class="vp-img" style="justify-content:center"><img src="' + esc(d.src) + '" alt=""></div>';
            centrarEn(b, pos);
            seleccionar(b, true);
            anotarReciente({ t: 'sim', src: String(src), nombre: String(nombre || ''), ref: ref || '', refv: refv || '' });
            est.textContent = '';
        } catch (e) { est.textContent = 'No se pudo insertar: ' + (e.message || 'error'); }
    }
    if ($('vp-sim-lista')) {
        pintarBiblioteca();
        $('vp-sim-todas').addEventListener('click', async () => {
            for (const x of (BIB.graficos || []).filter(x => x.tipo === 'simbologia')) await insertarImagen(x.src, x.nombre, x.ref, x.v);
        });
    }

    // Tablas: todas las del catálogo (de todos los tipos) y las hojas de SheetFlow
    const catalogo = D.catalogo || [];
    function pintarTablas() {
        const q = buscaIns();
        const lista = catalogo.map((t, i) => ({ t, i })).filter(({ t }) => !q || (t.nombre + ' ' + t.titulo + ' ' + t.tipoNombre).toLowerCase().includes(q));
        const fila = ({ t, i }) =>
            '<div class="vp-ins-tabla' + (t.enLamina ? ' vp-ya' : '') + '" data-i="' + i + '"><div class="vp-ins-tabla-txt"><b>' + esc(t.nombre) + '</b><small>' + t.filas + ' renglón(es)</small></div>' +
            (t.sheetflow ? '<span class="vp-chip vp-chip-sf" title="Enlazada a una hoja de SheetFlow: sus datos se actualizan solos">SheetFlow</span>' : '') +
            (t.enLamina ? '<span class="vp-chip" title="Ya está en esta lámina">En la lámina</span>' : '<button type="button" class="btn btn-sm btn-primary" data-acc="ins"><i class="fa-solid fa-plus"></i> Insertar</button>') +
            (t.id ? '<button type="button" class="vp-ib vp-ib-sm" data-acc="copia" title="Insertar una copia independiente (sus cambios no afectan a las demás láminas)" aria-label="Insertar copia"><i class="fa-regular fa-copy"></i></button>' : '') +
            '</div>';
        // Las tablas del Vplan (las del catálogo del proyecto, incluidas las enlazadas a SheetFlow)…
        const propias = lista.filter(({ t }) => !t.sheetflow || t.id > 0);
        // …y las hojas de SheetFlow que aún no están en el Vplan (al insertarlas se crean y quedan enlazadas)
        const hojaSf = lista.filter(({ t }) => t.sheetflow && !t.id);
        cuenta.tablas = propias.length;
        cuenta['tablas-sf'] = hojaSf.length;
        const caja = $('vp-ins-tablas');
        if (!propias.length) {
            caja.innerHTML = '<p class="text-sm text-muted">' + (q ? 'Ninguna tabla coincide.' : 'Aún no hay tablas en el Vplan. Crea la primera arriba.') + '</p>';
        } else {
            const grupos = {};
            propias.forEach(x => { (grupos[x.t.tipoNombre] = grupos[x.t.tipoNombre] || []).push(x); });
            caja.innerHTML = Object.keys(grupos).map(g =>
                '<h5 class="vp-ins-grupo">' + esc(g) + ' <small>(' + grupos[g].length + ')</small></h5>' + grupos[g].map(fila).join('')).join('');
        }
        const cajaSf = $('vp-ins-tablas-sf');
        if (cajaSf) cajaSf.innerHTML = hojaSf.length ? hojaSf.map(fila).join('')
            : '<p class="text-sm text-muted">' + (q ? 'Ninguna hoja coincide.'
                : catalogo.some(t => t.sheetflow) ? 'Todas las hojas de SheetFlow del proyecto ya están en el Vplan.'
                    : 'Este proyecto no tiene hojas de SheetFlow.') + '</p>';
    }
    // Un solo buscador para todas las categorías
    const insTodo = $('vp-ins-todo');
    if (insTodo) insTodo.addEventListener('input', () => { actualizarInsertar(); pintarBiblioteca(); pintarTablas(); pintarVisibilidad(); });
    // Insertar una tabla del catálogo (o una hoja de SheetFlow) en la lámina
    const insertarTabla = async e => {
        if (recienArrastro()) return;
        const btn = e.target.closest('[data-acc]'), fila = e.target.closest('.vp-ins-tabla');
        if (!btn || !fila) return;
        const t = catalogo[+fila.dataset.i];
        if (!t) return;
        const datos = { proyecto: D.proyecto, lamina: D.lamina, accion: 'agregar', ajax: 1 };
        if (t.id) datos.tabla_id = t.id; else datos.sheetflow_id = t.sheetflow_id;
        if (btn.dataset.acc === 'copia') datos.copia = 1;
        await conServidor(datos, '/vplan/lamina/tabla', 'No se pudo insertar la tabla');
    };
    [$('vp-ins-tablas'), $('vp-ins-tablas-sf')].forEach(c => c && c.addEventListener('click', insertarTabla));

    // Recovery: tantas columnas como se necesiten
    function pintarRecovery() {
        const n = D.recovery.n;
        $('vp-ins-recovery').innerHTML = n
            ? Array.from({ length: n }, (_, i) => '<li class="vp-capa"><i class="fa-solid fa-rotate-left vp-capa-ico"></i><span class="vp-capa-nombre">' + esc(D.etiquetasRecovery[i]) + ' <small>inicio · fin</small></span></li>').join('')
            : '<li class="text-sm text-muted">Sin columnas de recovery.</li>';
        $('vp-rec-mas').disabled = n >= D.recovery.max;
        $('vp-rec-menos').disabled = n <= 0;
    }
    $('vp-rec-mas').addEventListener('click', () => conServidor({ proyecto: D.proyecto, lamina: D.lamina, accion: 'agregar', ajax: 1 }, '/vplan/lamina/recovery', 'No se pudo agregar el recovery'));
    $('vp-rec-menos').addEventListener('click', async () => {
        const ok = await window.confirmarModal({ titulo: '¿Quitar «' + D.etiquetasRecovery[D.recovery.n - 1] + '»?', mensaje: 'Se oculta la última columna de recovery; las fechas capturadas se conservan.', aceptar: 'Sí, quitar', iconoBoton: 'fa-trash-can' });
        if (ok) conServidor({ proyecto: D.proyecto, lamina: D.lamina, accion: 'quitar', ajax: 1 }, '/vplan/lamina/recovery', 'No se pudo quitar el recovery');
    });

    /** Guarda el diseño pendiente, hace el cambio en el servidor y refresca la hoja sin recargar
     *  (las tablas y columnas se dibujan en el servidor) */
    async function conServidor(datos, url, errorMsg) {
        const msg = $('vp-dis-msg');
        document.querySelectorAll('#vp-ins-tablas button, #vp-rec-mas, #vp-rec-menos').forEach(b => { b.disabled = true; });
        try {
            if (sucio && !(await guardarDiseno())) throw new Error('guardar');
            const d = await post(url, datos);
            if (!d.success) throw new Error('servidor');
            const h = await post('/api/vplan/hoja', { proyecto: D.proyecto, id: D.lamina });
            if (!h.success) throw new Error('hoja');
            reemplazarHoja(h);
            msg.textContent = '';
        } catch (_) {
            if (!msg.textContent || msg.textContent === 'Guardando…') msg.textContent = errorMsg;
            pintarTablas(); pintarRecovery();
        }
    }

    // ---- Arrastrar desde Insertar hasta la hoja (ratón/lápiz; en táctil se inserta con el clic) ----
    const dimsDe = el => {
        if (el.dataset.tipo) return DIMS[el.dataset.tipo] || [20, 8];
        if (el.dataset.estampa) { const x = (BIB.estampas || []).find(y => +y.id === +el.dataset.estampa) || {}; return [Math.min(100, x.w || 26), Math.min(100, x.h || 16)]; }
        if (el.dataset.cajetin) return [26, 16];
        return [12, 16];   // símbolo: aproximado hasta conocer su proporción real
    };
    document.addEventListener('pointerdown', e => {
        if (e.button !== 0 || e.pointerType === 'touch' || !panIns) return;
        const o = e.target.closest && e.target.closest('[data-tipo], .vp-sim, [data-cajetin], [data-estampa]');
        if (!o || o.disabled || !o.closest('[data-pan="insertar"]')) return;
        const ini = { x: e.clientX, y: e.clientY };
        const dims = dimsDe(o);
        let activo = false, fantasma = null, marco = null, pos = null;
        const mover = ev => {
            if (!activo) {
                if (Math.hypot(ev.clientX - ini.x, ev.clientY - ini.y) < 6) return;
                activo = true;
                document.body.classList.add('vp-arrastrando');
                fantasma = document.createElement('div');
                fantasma.className = 'vp-ins-fantasma';
                const ico = o.querySelector('i'), txt = o.querySelector('b, span');
                fantasma.innerHTML = (ico ? ico.outerHTML : '') + '<span>' + esc(txt && txt.textContent ? txt.textContent : 'Elemento') + '</span>';
                if (window.CapaSuperior) CapaSuperior.adoptar(fantasma); else document.body.appendChild(fantasma);
                marco = document.createElement('div');
                marco.className = 'vp-ins-drop';
                sheet.appendChild(marco);
            }
            fantasma.style.transform = 'translate(' + (ev.clientX + 14) + 'px,' + (ev.clientY + 10) + 'px)';
            const r = sheet.getBoundingClientRect();
            const dentro = ev.clientX >= r.left && ev.clientX <= r.right && ev.clientY >= r.top && ev.clientY <= r.bottom;
            marco.hidden = !dentro;
            if (!dentro) { pos = null; return; }
            const w = dims[0], h = dims[1];
            const ux = 6 / r.width * 100, uy = 6 / r.height * 100;
            let x = (ev.clientX - r.left) / r.width * 100 - w / 2, y = (ev.clientY - r.top) / r.height * 100 - h / 2;
            const sx = imantar([x, x + w / 2, x + w], 'x', ux), sy = imantar([y, y + h / 2, y + h], 'y', uy);
            if (sx) x += sx.d; else x = rejilla(x);
            if (sy) y += sy.d; else y = rejilla(y);
            x = Math.max(0, Math.min(100 - w, x)); y = Math.max(0, Math.min(100 - h, y));
            pos = { cx: redond(x + w / 2), cy: redond(y + h / 2) };
            marco.style.left = redond(x) + '%'; marco.style.top = redond(y) + '%';
            marco.style.width = w + '%'; marco.style.height = h + '%';
        };
        const fin = ev => {
            document.removeEventListener('pointermove', mover);
            document.removeEventListener('pointerup', fin);
            document.removeEventListener('pointercancel', fin);
            document.body.classList.remove('vp-arrastrando');
            if (fantasma) fantasma.remove();
            if (marco) marco.remove();
            if (!activo) return;
            arrastroEn = Date.now();
            if (ev.cancelable) ev.preventDefault();
            const destino = pos; pos = null;
            if (destino) insertarDesdeElemento(o, destino);
        };
        document.addEventListener('pointermove', mover);
        document.addEventListener('pointerup', fin);
        document.addEventListener('pointercancel', fin);
    });

    // ---- Tamaño de la hoja ----
    const selPreset = document.getElementById('vp-dis-preset'), selOri = document.getElementById('vp-dis-orientacion'), custom = document.getElementById('vp-dis-custom');
    const leerTamano = () => {
        const preset = selPreset.value, ori = selOri.value;
        let w, h;
        if (D.presets[preset]) { [w, h] = D.presets[preset].slice(1); if (ori === 'vertical') [w, h] = [h, w]; }
        else {
            const u = { mm: 1, cm: 10, in: 25.4 }[document.getElementById('vp-dis-unidad').value] || 1;
            w = num(document.getElementById('vp-dis-ancho').value, 0) * u; h = num(document.getElementById('vp-dis-alto').value, 0) * u;
        }
        return { preset, w: Math.max(100, Math.min(1500, Math.round(w))), h: Math.max(100, Math.min(1500, Math.round(h))) };
    };
    const cambioTamano = () => {
        custom.hidden = selPreset.value !== 'personalizado';
        selOri.disabled = selPreset.value === 'personalizado';
        const t = leerTamano();
        if (!(t.w > 0 && t.h > 0)) return;
        tamano = { preset: t.preset, ancho_mm: t.w, alto_mm: t.h };
        sheet.style.aspectRatio = t.w + ' / ' + t.h;
        sheet.style.setProperty('--vp-ratio', t.w / t.h);
        document.getElementById('vp-dis-medidas').textContent = t.w + ' × ' + t.h + ' mm';
        if (seleccion) llenarPosicion(seleccion);
        pintarPresets();
        marcarSucio();
        pedirEscala();   // la hoja más alta o más ancha cambia el hueco de cada tabla
    };
    [selPreset, selOri, document.getElementById('vp-dis-ancho'), document.getElementById('vp-dis-alto'), document.getElementById('vp-dis-unidad')].forEach(i => i.addEventListener('change', cambioTamano));
    custom.hidden = selPreset.value !== 'personalizado';
    selOri.disabled = selPreset.value === 'personalizado';

    // Tarjetas de tamaño y orientación: reflejan lo que manda el <select> oculto
    function pintarPresets() {
        const vert = selOri.value === 'vertical';
        document.querySelectorAll('#vp-dis-presets [data-preset]').forEach(b => {
            const a = b.dataset.preset === selPreset.value;
            b.classList.toggle('activo', a); b.setAttribute('aria-pressed', a ? 'true' : 'false');
        });
        document.querySelectorAll('#vp-dis-presets [data-w]').forEach(f => {
            const w = +f.dataset.w, h = +f.dataset.h, i = f.querySelector('i');
            if (i) i.style.setProperty('--ar', String(vert ? h / w : w / h));
            const s = f.querySelector('small');
            if (s) s.textContent = (vert ? h : w) + ' × ' + (vert ? w : h) + ' mm';
        });
        document.querySelectorAll('[data-ori]').forEach(b => {
            const a = b.dataset.ori === selOri.value;
            b.classList.toggle('activo', a); b.setAttribute('aria-pressed', a ? 'true' : 'false'); b.disabled = selOri.disabled;
        });
    }
    document.querySelectorAll('#vp-dis-presets [data-preset]').forEach(b => b.addEventListener('click', () => {
        selPreset.value = b.dataset.preset; selPreset.dispatchEvent(new Event('change'));
    }));
    document.querySelectorAll('[data-ori]').forEach(b => b.addEventListener('click', () => {
        if (selOri.disabled) return;
        selOri.value = b.dataset.ori; selOri.dispatchEvent(new Event('change'));
    }));
    pintarPresets();


    // ================== Guardar ==================
    /**
     * La hoja al día desde el servidor, sin recargar la página: reemplaza el contenido de #vp-sheet,
     * reconstruye el modelo (bloques con sus ids reales, catálogo, recovery) y vuelve a montar las capas
     * del modo diseño. El historial se reinicia: guardar es una frontera (igual que con la recarga de antes).
     */
    function reemplazarHoja(d) {
        if (!d || !d.html) return;
        const t = document.createElement('template');
        t.innerHTML = d.html.trim();
        const nueva = t.content.querySelector('#vp-sheet');
        if (!nueva) return;
        if (Array.isArray(d.bloques)) bloques = d.bloques.map(b => ({ ...b, config: { ...(b.config || {}) }, clave: String(b.id) }));
        if (d.version !== undefined) D.version = d.version;
        if (d.recovery) { D.recovery.n = d.recovery.n; }
        if (d.catalogo) { D.catalogo.length = 0; d.catalogo.forEach(x => D.catalogo.push(x)); }
        if (d.tablas) { Object.keys(D.tablas).forEach(k => delete D.tablas[k]); Object.assign(D.tablas, d.tablas); }
        const enDiseno = sheet.classList.contains('vp-diseno');
        Array.from(nueva.attributes).forEach(a => { if (a.name !== 'class') sheet.setAttribute(a.name, a.value); });
        sheet.innerHTML = nueva.innerHTML;
        sheet.classList.toggle('vp-diseno', enDiseno);
        normalizarZ();
        sheet.querySelectorAll('.vp-blk').forEach(el => { const b = bloques.find(x => x.clave === el.dataset.id); if (b) asegurarCapa(b, el); });
        aplicarTodos(); pintarGuias(); pintarGuiasLista(); seleccionar(null); pintarCapas(); pintarTablas(); pintarRecovery();
        hist.reinicia();
        escalaFirma = '';
        if (window.vplanAjustar) window.vplanAjustar();
        document.dispatchEvent(new CustomEvent('vp:hoja'));
    }
    async function guardarDiseno() {
        const btn = $('vp-dis-guardar'), msg = $('vp-dis-msg');
        btn.disabled = true; msg.textContent = 'Guardando…';
        const t = leerTamano();
        const diseno = {
            tamano: { preset: t.preset, orientacion: selOri.value, ancho: t.w, alto: t.h, unidad: 'mm' },
            bloques: bloques.slice().sort((a, b) => a.z - b.z).map(b => ({ id: b.id, clave: b.clave, tipo: b.tipo, x: b.x, y: b.y, w: b.w, h: b.h, config: b.config })),
            guias: guias.map(g => ({ id: g.id, eje: g.eje, pos: g.pos, visible: g.visible, bloqueada: g.bloqueada, nombre: g.nombre })),
        };
        try {
            const cuerpo = { lamina: D.lamina, diseno: JSON.stringify(diseno), html: 1, version: D.version || '' };
            let d = await post('/api/vplan/diseno', cuerpo);
            if (!d.success && d.conflicto) {   // otra sesión guardó el diseño mientras estaba abierto aquí
                const ok = await window.confirmarModal({ titulo: 'El diseño cambió en otra sesión', mensaje: d.error + ' Si sigues, tu acomodo reemplaza al guardado. Si cancelas, recarga la página para ver el otro (tus cambios de aquí no se guardan).', aceptar: 'Reemplazar con el mío', iconoBoton: 'fa-floppy-disk' });
                if (!ok) { msg.textContent = 'Sin guardar: el diseño cambió en otra sesión'; btn.disabled = false; return false; }
                d = await post('/api/vplan/diseno', { ...cuerpo, forzar: 1 });
            }
            if (!d.success) { msg.textContent = d.error || 'No se pudo guardar'; btn.disabled = false; return false; }
            sucio = false; btn.classList.remove('vp-pendiente'); btn.disabled = false;
            reemplazarHoja(d);
            msg.textContent = 'Guardado ✓';
            setTimeout(() => { if (msg.textContent === 'Guardado ✓') msg.textContent = ''; }, 2500);
            return true;
        } catch (_) { msg.textContent = 'Error de conexión'; btn.disabled = false; return false; }
    }
    $('vp-dis-guardar').addEventListener('click', guardarDiseno);
    // Al cambiar de modo (Ver/Dibujar) con cambios pendientes, Acomodar guarda solo; si el guardado
    // falla, el usuario se queda en Acomodar con el mensaje de error a la vista.
    if (window.LienzoModos && window.LienzoModos.guardia) window.LienzoModos.guardia('acomodar', async () => {
        if (!sucio) return true;
        return await guardarDiseno();
    });
    // ---- Deshacer / rehacer (Ctrl+Z, Ctrl+Y o Ctrl+Mayús+Z): foto de bloques y guías tras cada cambio ----
    const hist = window.KitEdicion.historial({
        foto: () => { const b = JSON.stringify(bloques), g = JSON.stringify(guias); return { k: b + '|' + g, b, g, els: Object.fromEntries(bloques.map(x => [x.clave, elDe(x)])) }; },
        aplica: f => {
            bloques = JSON.parse(f.b); guias = JSON.parse(f.g);
            const claves = new Set(bloques.map(x => x.clave));
            sheet.querySelectorAll('.vp-blk').forEach(el => { if (!claves.has(el.dataset.clave)) el.remove(); });
            bloques.forEach(x => {
                let el = elDe(x);
                if (!el && f.els[x.clave]) { el = f.els[x.clave]; sheet.appendChild(el); }
                if (el) { asegurarCapa(x, el); el.classList.toggle('vp-b-oculto', !!x.config.oculto); }
            });
            aplicarTodos(); pintarGuias(); pintarGuiasLista(); seleccionar(null); pintarCapas(); marcarSucio();
        },
    });
    // Botones de deshacer/rehacer en la barra (el atajo sigue siendo Ctrl+Z / Ctrl+Y)
    let refHist = 0;
    const pintarHist = () => {
        const d = $('vp-dis-deshacer'), r = $('vp-dis-rehacer');
        if (d) d.disabled = !hist.hayPasado();
        if (r) r.disabled = !hist.hayFuturo();
    };
    const programarHist = () => { hist.programar(); clearTimeout(refHist); refHist = setTimeout(pintarHist, 450); };
    ['input', 'change', 'click', 'pointerup', 'keyup'].forEach(t => document.addEventListener(t, programarHist));
    if ($('vp-dis-deshacer')) $('vp-dis-deshacer').addEventListener('click', () => { hist.deshacer(); pintarHist(); });
    if ($('vp-dis-rehacer')) $('vp-dis-rehacer').addEventListener('click', () => { hist.rehacer(); pintarHist(); });
    pintarHist();
    window.KitEdicion.atajos({
        deshacer: hist.deshacer, rehacer: hist.rehacer,
        activo: () => !document.body.dataset.modoLienzo || document.body.dataset.modoLienzo === 'acomodar',
        antes: (e, k) => { if (k !== 's') return false; e.preventDefault(); $('vp-dis-guardar').click(); return true; },
    });
    // Ayuda de la barra: atajos y trucos del modo diseño
    // Ayuda de la barra: tarjetas por tema con los atajos (antes era un muro de texto de 90 palabras)
    if ($('vp-dis-ayuda')) $('vp-dis-ayuda').addEventListener('click', () => window.avisoModal('Acomodar bloques · trucos y atajos',
        '<div class="guia-tarjetas">' +
        [[
            'fa-up-down-left-right', 'Mover y redimensionar',
            'Arrastra el bloque para moverlo y sus esquinas para cambiarle el tamaño. Las <kbd>flechas</kbd> lo afinan (<kbd>Mayús</kbd> = más rápido) y <kbd>Supr</kbd> lo quita.'
        ], [
            'fa-object-group', 'Varios a la vez',
            '<kbd>Mayús</kbd>+clic suma bloques y arrastrar en la hoja vacía los encierra. Se mueven, alinean y copian juntos: <kbd>Ctrl</kbd>+<kbd>C</kbd> y <kbd>Ctrl</kbd>+<kbd>V</kbd> también sirven en otra lámina del proyecto.'
        ], [
            'fa-magnifying-glass-plus', 'Zoom y paneo',
            'La <kbd>rueda</kbd> del ratón acerca o aleja hacia el cursor; mantén presionado el <kbd>botón central</kbd> y arrastra para moverte por la hoja. Las reglas siguen al zoom.'
        ], [
            'fa-plus', 'Insertar cosas',
            'En el panel «Insertar»: un clic pone el bloque en el centro de la hoja y arrastrándolo lo dejas donde quieras. <kbd>/</kbd> abre el buscador.'
        ], [
            'fa-ruler-combined', 'Guías, imán y reglas',
            'Arrastra desde las reglas para crear guías. Con el imán activo los bloques se pegan a las guías y a los bordes y centros de la hoja.'
        ], [
            'fa-floppy-disk', 'Guardar y deshacer',
            '<kbd>Ctrl</kbd>+<kbd>S</kbd> guarda el diseño, <kbd>Ctrl</kbd>+<kbd>Z</kbd> deshace y <kbd>Ctrl</kbd>+<kbd>Y</kbd> rehace. El botón «Guía rápida» de la barra recorre la herramienta paso a paso.'
        ]].map(t => '<div class="guia-tarjeta"><i class="fa-solid ' + t[0] + '"></i><b>' + t[1] + '</b><small>' + t[2] + '</small></div>').join('') +
        '</div>', true));
    // Atajo «/»: buscar en Insertar
    document.addEventListener('keydown', e => {
        if (e.key !== '/' || pestana !== 'insertar' || e.ctrlKey || e.metaKey || e.altKey) return;
        const t = ((document.activeElement || {}).tagName || '');
        if (/^(INPUT|TEXTAREA|SELECT)$/.test(t)) return;
        const i = $('vp-ins-todo'); if (!i) return;
        e.preventDefault(); i.focus(); i.select();
    });
    // Al salir con cambios sin guardar: modal de la aplicación (el aviso del navegador queda solo para cerrar la pestaña o recargar)
    window.KitEdicion.avisoSalir({
        sucio: () => sucio, guardar: guardarDiseno, limpiar: () => { sucio = false; },
        titulo: '¿Salir sin guardar el diseño?', mensaje: 'Hiciste cambios en el diseño de la lámina que aún no se guardan.',
    });

    pintarGuias(); pintarCapas(); pintarGuiasLista(); actualizarInsertar(); pintarTablas(); pintarRecovery(); pintarRecientes(); pintarVisibilidad();
    seleccionar(null);
    requestAnimationFrame(dibujarReglas);

    // ---- «Probar en una lámina» (Símbolos › Estampas): llega ?insertar=estampa:ID, se inserta sola ----
    // Reusa el clic de la ficha del panel Insertar: así el bloque se coloca, se selecciona y queda sucio
    (function () {
        const p = new URLSearchParams(location.search).get('insertar') || '';
        if (!p.startsWith('estampa:')) return;
        const id = p.slice(8);
        history.replaceState(null, '', location.pathname + '?proyecto=' + D.proyecto + '&id=' + D.lamina + '&modo=acomodar');
        irAPestana('insertar');
        const ficha = document.querySelector('[data-estampa="' + (+id) + '"]');
        if (ficha) { ficha.click(); $('vp-dis-msg').textContent = 'Estampa insertada: colócala y guarda el diseño'; }
        else window.avisoModal('Estampa no encontrada', 'Esa estampa ya no está en la biblioteca. Selecciona otra desde el panel «Insertar».');
    })();

    // ---- API para el cambio de modo sin recargar (Ver · Acomodar · Dibujar) ----
    // El panel y las reglas se miden cuando están visibles; al entrar en «Acomodar» se redibujan.
    window.__vpDiseno = {
        activar: function () {
            requestAnimationFrame(function () {
                try { dibujarReglas(); } catch (_) { /* canvas aún oculto */ }
                try { pedirEscala(); } catch (_) { /* sin cambios de tamaño */ }
                pintarGuias(); pintarCapas();
            });
        },
        guardar: guardarDiseno,
        reemplazarHoja: reemplazarHoja,   // la actualización en vivo refresca la hoja con el modelo del modo diseño
        sucio: () => sucio,
    };
})();
