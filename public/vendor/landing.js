// Landing: menú móvil, video de portada, galería de láminas, modelo que se construye (sección BIM), comparador plano/modelo, hechos de obra y recorrido por pestañas, y formulario de contacto. Sin dependencias.
(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };

    // ---------- menú móvil ----------
    var burger = $('lp-burger'), links = $('lp-links');
    if (burger && links) {
        var menu = function (abrir) {
            links.classList.toggle('abierto', abrir);
            burger.setAttribute('aria-expanded', String(abrir));
            burger.setAttribute('aria-label', abrir ? 'Cerrar menú' : 'Abrir menú');
        };
        burger.addEventListener('click', function () { menu(!links.classList.contains('abierto')); });
        links.addEventListener('click', function (e) { if (e.target.closest('a')) menu(false); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && links.classList.contains('abierto')) { menu(false); burger.focus(); }
        });
    }

    // ---------- portada: barra sólida al bajar y video de fondo ----------
    // El video se pide después de cargar la página y nunca con ahorro de datos o movimiento reducido: queda la foto.
    (function () {
        var portada = $('lp-portada'), nav = $('top'), video = $('lp-video'), boton = $('lp-pausa'), wa = document.querySelector('.lp-wa');
        if (!portada || !video) return;
        var calma = window.matchMedia('(prefers-reduced-motion: reduce)').matches, ahorro = navigator.connection && navigator.connection.saveData;
        var pausado = calma || !!ahorro, visible = true;
        function barra() { nav.classList.toggle('fija', window.scrollY > 40); }
        window.addEventListener('scroll', barra, { passive: true });
        barra();
        function aplicar() {
            if (pausado || !visible) video.pause();
            else { var p = video.play(); if (p) p.catch(function () {}); }   // si el navegador no deja reproducir, se queda la foto
            boton.setAttribute('aria-label', pausado ? 'Reproducir el video de fondo' : 'Pausar el video de fondo');
            boton.firstElementChild.className = 'fa-solid ' + (pausado ? 'fa-play' : 'fa-pause');
        }
        video.addEventListener('playing', function () { video.classList.add('va'); });
        boton.addEventListener('click', function () { pausado = !pausado; aplicar(); });
        boton.hidden = false;
        if (document.readyState === 'complete') aplicar(); else window.addEventListener('load', aplicar);
        if (!('IntersectionObserver' in window)) return;
        new IntersectionObserver(function (es) { visible = es[es.length - 1].isIntersecting; if (document.readyState === 'complete') aplicar(); }).observe(portada);
        // El botón de WhatsApp no estorba en la portada ni en el contacto, que ya tiene el suyo
        if (wa) {
            var tapan = new Set(), o = new IntersectionObserver(function (es) {
                es.forEach(function (e) { if (e.isIntersecting) tapan.add(e.target); else tapan.delete(e.target); });
                wa.classList.toggle('fuera', tapan.size > 0);
            });
            o.observe(portada); o.observe($('contacto'));
        }
    })();

    // ---------- modelado BIM: el programa mueve el modelo ----------
    // Los fotogramas se piden al acercarse a la sección; hasta entonces (y sin JS) queda la imagen de «hoy».
    (function () {
        var obra = $('lp-obra'), rango = $('lp-tiempo');
        if (!obra || !rango) return;
        var N = 20, HOY = 60, SEMANAS = 58;
        var fases = [[19, 'Zapatas, dados y losa de cimentación.'], [35, 'Columnas y armaduras, eje por eje.'], [57, 'Cubierta y muros prefabricados.'],
            [66, 'Se monta el muro cortina y avanza la ductería.'], [73, 'Equipos de azotea y patio en su lugar.'], [94, 'Piso técnico y racks en la sala blanca.'], [101, 'Obra terminada, lista para pruebas y entrega.']];
        var img = obra.querySelector('.lp-4d img'), lienzo = obra.querySelector('canvas'), ctx = lienzo.getContext('2d');
        var play = $('lp-play'), calma = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var cuadros = [], listo = false, cuadro = 0, tocado = false, p = HOY;

        function pintar(v) {
            p = v;
            var semana = Math.max(1, Math.round(v / 100 * SEMANAS)), texto = fases.filter(function (f) { return v < f[0]; })[0][1];
            obra.style.setProperty('--p', v);
            rango.value = Math.round(v);
            rango.setAttribute('aria-valuetext', 'Semana ' + semana + ' de ' + SEMANAS + '. ' + texto);
            $('lp-sem').textContent = 'Semana ' + semana + ' de ' + SEMANAS;
            if ($('lp-fase').textContent !== texto) $('lp-fase').textContent = texto;
            if (!listo) return;
            var f = v / 100 * N, a = Math.floor(f), mezcla = f - a;
            ctx.globalAlpha = 1;
            ctx.drawImage(cuadros[a], 0, 0, lienzo.width, lienzo.height);
            if (mezcla > 0.02 && a < N) { ctx.globalAlpha = mezcla; ctx.drawImage(cuadros[a + 1], 0, 0, lienzo.width, lienzo.height); }
        }
        // Tramos [desde, hasta, ms]; se cancela en cuanto alguien toca el control
        function animar(tramos) {
            window.cancelAnimationFrame(cuadro);
            var i = 0, t0 = null;
            cuadro = window.requestAnimationFrame(function paso(t) {
                if (t0 === null) t0 = t;
                var tr = tramos[i], k = Math.min(1, (t - t0) / tr[2]);
                pintar(tr[0] + (tr[1] - tr[0]) * k);
                if (k === 1) { i++; t0 = null; }
                if (i < tramos.length) cuadro = window.requestAnimationFrame(paso);
            });
        }
        var pendiente = null;
        function cargar() {
            if (pendiente) return pendiente;
            var ancho = window.innerWidth * Math.min(window.devicePixelRatio || 1, 2) > 1100 ? 1600 : 900;
            lienzo.width = ancho; lienzo.height = Math.round(ancho * 0.525);
            var lista = [];
            for (var i = 0; i <= N; i++) {
                lista.push(new Promise(function (bien, mal) {
                    var im = new Image();
                    im.onload = function () { bien(im); };
                    im.onerror = mal;
                    im.src = '/build/img/landing/obra4d-' + ('0' + i).slice(-2) + '-' + ancho + '.webp';
                }));
            }
            pendiente = Promise.all(lista).then(function (r) {
                cuadros = r; listo = true;
                pintar(p);
                lienzo.hidden = false; img.style.visibility = 'hidden';
            });
            pendiente.catch(function () { pendiente = null; });   // sin red queda la imagen fija y se reintenta al usar el control
            return pendiente;
        }
        rango.hidden = false; play.hidden = false;
        rango.addEventListener('input', function () { tocado = true; window.cancelAnimationFrame(cuadro); pintar(+rango.value); cargar(); });
        play.addEventListener('click', function () { tocado = true; cargar().then(function () { animar([[0, 100, 9000]]); }); });
        // Al llegar a la sección se construye hasta hoy, una sola vez
        var ahorro = navigator.connection && navigator.connection.saveData;
        if (ahorro || !('IntersectionObserver' in window)) return;
        var cerca = new IntersectionObserver(function (es) {
            if (!es[es.length - 1].isIntersecting) return;
            cerca.disconnect();
            cargar().catch(function () {});
        }, { rootMargin: '900px 0px' });
        cerca.observe(obra);
        if (calma) return;
        var vista = new IntersectionObserver(function (es) {
            if (!es[es.length - 1].isIntersecting) return;
            vista.disconnect();
            cargar().then(function () { if (!tocado) animar([[0, HOY, 5200]]); }).catch(function () {});
        }, { threshold: 0.45 });
        vista.observe(obra.querySelector('.lp-4d'));
    })();

    // ---------- galería de láminas: visor con ampliación, teclado, arrastre y deslizamiento ----------
    (function () {
        var visor = $('lp-visor'), lista = $('lp-hojas'), todas = $('lp-lam-todas');
        if (!visor || !lista || !visor.showModal) return;   // sin <dialog>, cada lámina abre su imagen
        var enlaces = Array.prototype.slice.call(lista.querySelectorAll('a')), hoja = $('lp-visor-hoja'), img = hoja.querySelector('img'), zoom = $('lp-visor-zoom'), tira = $('lp-visor-tira');
        var actual = 0, ampliada = false, minis = [], conRaton = false;

        function poner(src) {
            hoja.classList.add('cargando');
            var im = new Image(), de = actual;
            im.onload = function () { if (de !== actual) return; img.src = src; hoja.classList.remove('cargando'); };
            im.onerror = function () { if (de === actual) hoja.classList.remove('cargando'); };
            im.src = src;
        }
        // fx, fy: punto de la lámina (0 a 1) que debe quedar al centro al ampliar
        function ampliar(si, fx, fy) {
            ampliada = si;
            hoja.classList.toggle('zoom', si);
            zoom.setAttribute('aria-pressed', String(si));
            zoom.querySelector('i').className = 'fa-solid fa-magnifying-glass-' + (si ? 'minus' : 'plus');
            zoom.querySelector('span').textContent = si ? 'Ajustar' : 'Ampliar';
            zoom.setAttribute('aria-label', si ? 'Ajustar a la pantalla' : 'Ampliar la lámina');
            if (si) { hoja.tabIndex = 0; hoja.setAttribute('role', 'region'); hoja.setAttribute('aria-label', 'Lámina ampliada: muévela con las flechas o arrastrando'); }
            else { ['tabindex', 'role', 'aria-label'].forEach(function (a) { hoja.removeAttribute(a); }); }
            if (!si) { img.style.width = ''; return; }
            var w = Math.max(1100, Math.min(2800, hoja.clientWidth * 1.9)), h = w * 1034 / 1600;
            img.style.width = w + 'px';
            hoja.scrollLeft = w * (fx === undefined ? 0.3 : fx) - hoja.clientWidth / 2;
            hoja.scrollTop = h * (fy === undefined ? 0.35 : fy) - hoja.clientHeight / 2;
            poner(enlaces[actual].dataset.grande);
            hoja.focus({ preventScroll: true });
        }
        function ir(i) {
            actual = (i + enlaces.length) % enlaces.length;
            var a = enlaces[actual], mini = a.querySelector('img');
            if (ampliada) ampliar(false);
            img.src = mini.src;      // la miniatura cubre la espera
            img.alt = mini.alt;
            poner(a.href);
            $('lp-visor-t').textContent = a.querySelector('strong').textContent;
            $('lp-visor-obra').textContent = a.dataset.obra;
            $('lp-visor-n').textContent = (actual + 1) + ' de ' + enlaces.length;
            $('lp-visor-txt').textContent = a.dataset.texto;
            minis.forEach(function (m, n) { m.setAttribute('aria-current', String(n === actual)); });
            var m = minis[actual];
            tira.scrollLeft = m.offsetLeft - tira.offsetLeft - (tira.clientWidth - m.offsetWidth) / 2;
            [1, -1].forEach(function (d) { new Image().src = enlaces[(actual + d + enlaces.length) % enlaces.length].href; });
        }
        // El pie del abanico nombra la lámina señalada; al salir vuelve a la del centro
        var pie = $('lp-hojas-pie'), centro = Math.floor(lista.querySelectorAll('li:not(.lp-mas)').length / 2);
        function nombrar(i) {
            pie.querySelector('strong').textContent = enlaces[i].querySelector('strong').textContent;
            pie.querySelector('span').textContent = enlaces[i].dataset.texto;
        }
        enlaces.forEach(function (a, i) {
            a.parentNode.addEventListener('mouseenter', function () { nombrar(i); });
            a.addEventListener('focus', function () { nombrar(i); });
            a.addEventListener('blur', function () { nombrar(centro); });
        });
        lista.addEventListener('mouseleave', function () { nombrar(centro); });
        function abrir(i) {
            if (!minis.length) enlaces.forEach(function (a, n) {
                var b = document.createElement('button'), m = document.createElement('img');
                b.type = 'button'; b.setAttribute('aria-label', a.querySelector('strong').textContent);
                m.src = a.querySelector('img').src; m.alt = ''; m.width = 900; m.height = 582;
                b.appendChild(m); tira.appendChild(b); minis.push(b);
                b.addEventListener('click', function () { ir(n); });
            });
            visor.showModal();
            ir(i);
        }
        enlaces.forEach(function (a, i) {
            a.addEventListener('click', function (e) {
                if (e.ctrlKey || e.metaKey || e.shiftKey) return;   // abrir en otra pestaña sigue funcionando
                e.preventDefault();
                conRaton = e.detail > 0;
                abrir(i);
            });
        });
        todas.hidden = false;
        todas.addEventListener('click', function () { abrir(0); });
        $('lp-visor-ant').addEventListener('click', function () { ir(actual - 1); });
        $('lp-visor-sig').addEventListener('click', function () { ir(actual + 1); });
        $('lp-visor-cerrar').addEventListener('click', function () { visor.close(); });
        zoom.addEventListener('click', function () { ampliar(!ampliada); });
        visor.addEventListener('close', function () {
            if (ampliada) ampliar(false);
            // El foco vuelve a la lámina; si se abrió con el ratón se suelta para que baje al abanico
            if (conRaton && lista.contains(document.activeElement)) document.activeElement.blur();
            conRaton = false;
        });
        visor.addEventListener('keydown', function (e) {
            if (ampliada || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;   // ampliada, las flechas la recorren
            e.preventDefault();
            ir(actual + (e.key === 'ArrowRight' ? 1 : -1));
        });
        // Un toque amplía o ajusta; arrastrar mueve la lámina (ratón) o cambia de lámina (dedo)
        var ini = null;
        hoja.addEventListener('pointerdown', function (e) {
            if (e.button) return;
            ini = { x: e.clientX, y: e.clientY, l: hoja.scrollLeft, t: hoja.scrollTop, movio: false, raton: e.pointerType === 'mouse' };
            if (ampliada && ini.raton) { hoja.setPointerCapture(e.pointerId); hoja.classList.add('arrastra'); }
        });
        hoja.addEventListener('pointermove', function (e) {
            if (!ini) return;
            if (Math.abs(e.clientX - ini.x) + Math.abs(e.clientY - ini.y) > 8) ini.movio = true;
            if (ampliada && ini.raton) { hoja.scrollLeft = ini.l - (e.clientX - ini.x); hoja.scrollTop = ini.t - (e.clientY - ini.y); }
        });
        hoja.addEventListener('pointerup', function (e) {
            hoja.classList.remove('arrastra');
            if (!ini) return;
            var dx = e.clientX - ini.x, dy = e.clientY - ini.y, movio = ini.movio, raton = ini.raton;
            ini = null;
            if (movio) { if (!ampliada && !raton && Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) ir(actual + (dx < 0 ? 1 : -1)); return; }
            var c = img.getBoundingClientRect(), fx = (e.clientX - c.left) / c.width, fy = (e.clientY - c.top) / c.height;
            if (fx < 0 || fx > 1 || fy < 0 || fy > 1) { if (!ampliada) visor.close(); return; }   // clic fuera de la lámina
            ampliar(!ampliada, fx, fy);
        });
        hoja.addEventListener('pointercancel', function () { ini = null; hoja.classList.remove('arrastra'); });
    })();

    // ---------- comparador plano / modelo ----------
    document.querySelectorAll('.lp-comp').forEach(function (c) {
        var r = c.querySelector('input');
        r.hidden = false;
        r.addEventListener('input', function () { c.style.setProperty('--x', r.value); });
    });

    // ---------- gráficos que se animan al aparecer (sin JS se ven terminados) ----------
    if ('IntersectionObserver' in window) {
        document.documentElement.classList.add('lp-js');
        var ob = new IntersectionObserver(function (es) {
            es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); ob.unobserve(e.target); } });
        }, { threshold: 0.15 });
        document.querySelectorAll('.lp-informe, .lp-efectos, .lp-hojas').forEach(function (n) { ob.observe(n); });
    }

    // ---------- recorrido (patrón ARIA de pestañas: flechas, Inicio y Fin) ----------
    document.querySelectorAll('[role=tablist]').forEach(function (barra) {
        var tabs = Array.prototype.slice.call(barra.querySelectorAll('[role=tab]'));
        function activar(tab, enfocar) {
            tabs.forEach(function (t) {
                var activa = t === tab;
                t.setAttribute('aria-selected', String(activa));
                t.tabIndex = activa ? 0 : -1;
                $(t.getAttribute('aria-controls')).hidden = !activa;
            });
            // solo se desplaza la barra, nunca la página
            barra.scrollLeft = tab.offsetLeft - barra.offsetLeft - (barra.clientWidth - tab.offsetWidth) / 2;
            if (enfocar) tab.focus({ preventScroll: true });
        }
        tabs.forEach(function (tab, i) {
            tab.addEventListener('click', function () { activar(tab); });
            tab.addEventListener('keydown', function (e) {
                var n = { ArrowRight: i + 1, ArrowDown: i + 1, ArrowLeft: i - 1, ArrowUp: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
                if (n === undefined) return;
                e.preventDefault();
                activar(tabs[(n + tabs.length) % tabs.length], true);
            });
        });
    });

    // ---------- formulario ----------
    var f = $('lp-form');
    if (!f) return;
    var inicio = Date.now(), err = $('lp-err'), btn = $('lp-send'), sel = $('lp-plan'), ok = $('lp-ok');

    function elegir(valor) {
        if (sel && valor && Array.prototype.some.call(sel.options, function (o) { return o.value === valor; })) sel.value = valor;
    }
    document.querySelectorAll('[data-interes]').forEach(function (a) {
        a.addEventListener('click', function () { elegir(a.dataset.interes); });
    });
    function exito() { f.hidden = true; ok.hidden = false; ok.focus({ preventScroll: true }); }
    function fallo(lista) { err.textContent = lista.join(' '); err.hidden = false; }

    var estado = new URLSearchParams(window.location.search).get('contacto');
    if (estado === 'ok') exito();
    if (estado === 'error') fallo(['No pudimos enviar tu mensaje. Revisa los datos e intenta de nuevo.']);

    f.addEventListener('submit', function (e) {
        e.preventDefault();
        err.hidden = true;
        if (!f.checkValidity()) { f.reportValidity(); return; }
        $('lp-t').value = String(inicio);
        btn.disabled = true;
        btn.textContent = 'Enviando…';
        fetch('/contacto', { method: 'POST', body: new FormData(f), headers: { Accept: 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.success) exito();
                else fallo(d.errores && d.errores.length ? d.errores : ['No se pudo enviar. Intenta de nuevo.']);
            })
            .catch(function () { fallo(['No se pudo enviar. Revisa tu conexión e intenta de nuevo.']); })
            .finally(function () { btn.disabled = false; btn.textContent = 'Solicitar propuesta'; });
    });
})();
