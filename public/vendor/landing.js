// Landing: menú móvil, modelo que se construye, comparador plano/modelo, hechos de obra y recorrido por pestañas, y formulario de contacto. Sin dependencias.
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

    // ---------- portada: el programa mueve el modelo ----------
    // Los fotogramas se piden después de cargar la página; hasta entonces (y sin JS) queda la imagen de «hoy».
    (function () {
        var obra = $('lp-obra'), rango = $('lp-tiempo');
        if (!obra || !rango) return;
        var N = 20, HOY = 60, SEMANAS = 58;
        var fases = [[19, 'Zapatas, dados y losa de cimentación.'], [35, 'Columnas y armaduras, eje por eje.'], [57, 'Cubierta y muros prefabricados.'],
            [66, 'Se monta el muro cortina y avanza la ductería.'], [73, 'Equipos de azotea y patio en su lugar.'], [94, 'Piso técnico y racks en la sala blanca.'], [101, 'Obra terminada, lista para pruebas y entrega.']];
        var img = obra.querySelector('.lp-4d img'), lienzo = obra.querySelector('canvas'), ctx = lienzo.getContext('2d'), aviso = obra.querySelector('.lp-aviso');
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
            aviso.style.opacity = v >= 57 && v < 66 ? 1 : 0;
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
        // Entrada: se desarma y se construye hasta hoy, una sola vez y solo si la portada está a la vista
        var ahorro = navigator.connection && navigator.connection.saveData;
        if (ahorro) return;
        window.addEventListener('load', function () {
            window.setTimeout(function () {
                cargar().then(function () {
                    if (!calma && !tocado && window.scrollY < 200) animar([[HOY, 0, 900], [0, HOY, 5200]]);
                }).catch(function () {});
            }, 600);
        });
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
        document.querySelectorAll('.lp-informe, .lp-efectos').forEach(function (n) { ob.observe(n); });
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
