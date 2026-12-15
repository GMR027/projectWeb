/* Landing pública de ProjectWeb · servicios de administración de obra. Sin dependencias. */
(function () {
    'use strict';

    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var IVA = 0.16;

    function mxn(n) {
        return '$' + Math.round(n).toLocaleString('es-MX');
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[<>&"]/g, function (c) {
            return ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;' })[c];
        });
    }

    // ---------- aparición suave ----------
    (function () {
        var els = Array.prototype.slice.call(document.querySelectorAll('.lp-rev'));
        if (!els.length) return;
        if (!('IntersectionObserver' in window) || reduce) {
            els.forEach(function (e) { e.classList.add('in'); });
            return;
        }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('in');
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0.1, rootMargin: '0px 0px -30px 0px' });
        els.forEach(function (e) { io.observe(e); });
    })();

    // ---------- menú móvil ----------
    (function () {
        var chk = document.getElementById('lp-menu');
        if (!chk) return;
        document.querySelectorAll('.lp-links a').forEach(function (a) {
            a.addEventListener('click', function () { chk.checked = false; });
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') chk.checked = false;
        });
    })();

    // ---------- cotizador de servicios ----------
    (function () {
        var root = document.getElementById('cotizador');
        var sel = document.getElementById('lp-cot-nivel');
        if (!root || !sel) return;

        var chks = Array.prototype.slice.call(document.querySelectorAll('input.lp-mod-chk[data-modulo]'));
        var waNumero = (root.dataset.waNumero || '').replace(/\D+/g, '');
        var waLink = document.getElementById('lp-cot-wa');
        var contactoBtn = document.getElementById('lp-cot-contacto');
        var aviso = document.getElementById('lp-cot-aviso');
        var avisoTxt = document.getElementById('lp-cot-aviso-txt');
        var aplicarBtn = document.getElementById('lp-cot-aplicar');
        var incluidosEl = document.getElementById('lp-cot-incluidos');
        var extraEl = document.getElementById('lp-cot-extra');
        var baseNombre = document.getElementById('lp-cot-base-nombre');
        var basePrecio = document.getElementById('lp-cot-base-precio');
        var subtotalEl = document.getElementById('lp-cot-subtotal');
        var ivaEl = document.getElementById('lp-cot-iva');
        var totalEl = document.getElementById('lp-cot-total');

        var modulos = {};
        chks.forEach(function (chk) {
            var card = chk.closest ? chk.closest('.lp-mod-card') : null;
            modulos[chk.dataset.modulo] = {
                clave: chk.dataset.modulo,
                nombre: chk.dataset.nombre || chk.dataset.modulo,
                precio: parseInt(chk.dataset.precio, 10) || 0,
                chk: chk,
                card: card
            };
        });

        var candidato = null;

        function opcionPorValor(valor) {
            for (var i = 0; i < sel.options.length; i++) {
                if (sel.options[i].value === valor) return sel.options[i];
            }
            return null;
        }
        function opcionActual() { return sel.options[sel.selectedIndex]; }
        function incluidosDe(op) {
            return (op.dataset.modulos || '').split(',').filter(function (x) { return x && modulos[x]; });
        }
        function seleccionados() {
            return chks.filter(function (c) { return c.checked; }).map(function (c) { return c.dataset.modulo; });
        }

        function sincronizarModulos(conservarExtras) {
            var op = opcionActual();
            if (!op) return;
            var incl = incluidosDe(op);
            chks.forEach(function (chk) {
                var k = chk.dataset.modulo;
                var m = modulos[k];
                var dentro = incl.indexOf(k) !== -1;
                if (m.card) m.card.classList.toggle('incl', dentro);
                if (dentro) {
                    chk.checked = true;
                    chk.disabled = true;
                } else {
                    chk.disabled = false;
                    if (!conservarExtras) chk.checked = false;
                }
            });
            calcular();
        }

        function calcular() {
            var op = opcionActual();
            if (!op) return;
            var key = sel.value;
            var base = parseInt(op.dataset.precio, 10) || 0;
            var incl = incluidosDe(op);
            var marcados = seleccionados();
            var extras = marcados.filter(function (k) { return incl.indexOf(k) === -1; });
            var extraTotal = extras.reduce(function (sum, k) { return sum + (modulos[k] ? modulos[k].precio : 0); }, 0);
            var total = base + extraTotal;
            var iva = Math.round(total * IVA);
            var totalIva = total + iva;
            var desde = op.dataset.desde === '1';

            if (baseNombre) baseNombre.textContent = op.dataset.nombre || '';
            if (basePrecio) basePrecio.textContent = (desde ? 'desde ' : '') + mxn(base);
            if (subtotalEl) subtotalEl.innerHTML = (desde ? '<span class="lp-cot-desde">desde </span>' : '') + esc(mxn(total)) + ' <small>MXN</small>';
            if (ivaEl) ivaEl.innerHTML = esc(mxn(iva)) + ' <small>MXN</small>';
            if (totalEl) totalEl.innerHTML = (desde ? '<span class="lp-cot-desde">desde </span>' : '') + esc(mxn(totalIva)) + ' <small>MXN</small>';

            // chips de módulos incluidos
            if (incluidosEl) {
                incluidosEl.innerHTML = '';
                if (!incl.length) {
                    var none = document.createElement('span');
                    none.className = 'lp-chip lp-chip-none';
                    none.textContent = 'Sin módulos incluidos';
                    incluidosEl.appendChild(none);
                } else {
                    incl.forEach(function (k) {
                        var m = modulos[k];
                        if (!m) return;
                        var chip = document.createElement('span');
                        chip.className = 'lp-chip';
                        var ic = document.createElement('i');
                        ic.className = 'fa-solid fa-check';
                        chip.appendChild(ic);
                        chip.appendChild(document.createTextNode(' ' + m.nombre));
                        incluidosEl.appendChild(chip);
                    });
                }
            }

            // filas de módulos adicionales elegidos
            if (extraEl) {
                extraEl.innerHTML = '';
                if (extras.length) {
                    extras.forEach(function (k) {
                        var m = modulos[k];
                        if (!m) return;
                        var row = document.createElement('div');
                        row.className = 'lp-quote-extra-row';
                        var nom = document.createElement('span');
                        nom.textContent = '+ ' + m.nombre;
                        var pre = document.createElement('b');
                        pre.textContent = '+' + mxn(m.precio) + '/mes';
                        row.appendChild(nom);
                        row.appendChild(pre);
                        extraEl.appendChild(row);
                    });
                    extraEl.hidden = false;
                } else {
                    extraEl.hidden = true;
                }
            }

            // mejor alternativa de paquete (Nivel 2 o Nivel 3)
            candidato = null;
            if (key !== 'n4') {
                var mejor = null;
                ['n2', 'n3'].forEach(function (candKey) {
                    var candOp = opcionPorValor(candKey);
                    if (!candOp) return;
                    var candIncl = incluidosDe(candOp);
                    var candPrecio = parseInt(candOp.dataset.precio, 10) || 0;
                    var faltantes = marcados.filter(function (k) { return candIncl.indexOf(k) === -1; });
                    var costo = candPrecio + faltantes.reduce(function (sum, k) { return sum + (modulos[k] ? modulos[k].precio : 0); }, 0);
                    if (costo < total && (!mejor || costo < mejor.costo)) {
                        mejor = { clave: candKey, costo: costo, ahorro: total - costo, nombre: candOp.dataset.nombre || candKey };
                    }
                });
                candidato = mejor;
            }

            if (aviso && avisoTxt && aplicarBtn) {
                if (candidato) {
                    var nivelCorto = (candidato.nombre.split(' · ')[0] || candidato.nombre);
                    avisoTxt.innerHTML = 'Con <strong>' + esc(candidato.nombre) + '</strong> pagas <strong>' + esc(mxn(candidato.costo)) + ' + IVA</strong> al mes y ahorras ' + esc(mxn(candidato.ahorro)) + '.';
                    aplicarBtn.textContent = 'Aplicar ' + nivelCorto;
                    aviso.hidden = false;
                } else {
                    aviso.hidden = true;
                }
            }

            // enlace de WhatsApp con el resumen actualizado
            if (waLink && waNumero) {
                waLink.href = 'https://wa.me/' + waNumero + '?text=' + encodeURIComponent(resumen(key, op, incl, extras, total, iva, totalIva, desde));
            }
        }

        function resumen(key, op, incl, extras, total, iva, totalIva, desde) {
            var nombre = op.dataset.nombre || '';
            var partes = [nombre];
            if (extras.length) {
                partes.push('módulos ' + extras.map(function (k) { return modulos[k] ? modulos[k].nombre : k; }).join(', '));
            }
            var txt = 'Configuración: ' + partes.join(' + ') + '. ';
            txt += (desde ? 'Desde ' : '') + mxn(total) + ' MXN/mes + IVA (16%) ' + mxn(iva) + ' = ' + mxn(totalIva) + ' MXN con IVA. Facturación incluida.';
            if (key === 'n4') txt += ' Incluye 3 obras: Nivel 3 en la principal + Nivel 1 en dos adicionales.';
            return txt;
        }

        function planContacto(key, op, extras) {
            if (key === 'n4') return op.dataset.plan || 'Nivel 4 · Portafolio';
            if (extras.length) return 'Módulos adicionales / a medida';
            return op.dataset.plan || '';
        }

        function aplicarAlFormulario() {
            var op = opcionActual();
            if (!op) return;
            var key = sel.value;
            var incl = incluidosDe(op);
            var extras = seleccionados().filter(function (k) { return incl.indexOf(k) === -1; });
            var base = parseInt(op.dataset.precio, 10) || 0;
            var total = base + extras.reduce(function (sum, k) { return sum + (modulos[k] ? modulos[k].precio : 0); }, 0);
            var iva = Math.round(total * IVA);
            var plan = planContacto(key, op, extras);
            var selPlan = document.getElementById('lp-plan');
            if (selPlan) {
                var existe = Array.prototype.some.call(selPlan.options, function (o) { return o.value === plan; });
                if (existe) selPlan.value = plan;
            }
            var msg = document.getElementById('lp-mensaje');
            if (msg) {
                if (!msg.value.trim() || msg.dataset.auto === '1') {
                    msg.value = resumen(key, op, incl, extras, total, iva, total + iva, op.dataset.desde === '1');
                    msg.dataset.auto = '1';
                }
            }
        }

        sel.addEventListener('change', function () {
            sincronizarModulos(false);
        });
        chks.forEach(function (chk) {
            chk.addEventListener('change', calcular);
        });
        if (aplicarBtn) {
            aplicarBtn.addEventListener('click', function () {
                if (!candidato) return;
                sel.value = candidato.clave;
                sincronizarModulos(true);
            });
        }
        if (contactoBtn) {
            contactoBtn.addEventListener('click', aplicarAlFormulario);
        }
        document.querySelectorAll('[data-cot-nivel]').forEach(function (a) {
            a.addEventListener('click', function () {
                var key = a.dataset.cotNivel;
                if (opcionPorValor(key)) {
                    sel.value = key;
                    sincronizarModulos(false);
                }
            });
        });

        // Permite abrir la landing con ?nivel=n2 preseleccionado.
        try {
            var q = new URLSearchParams(window.location.search);
            var pre = q.get('nivel');
            if (pre && opcionPorValor(pre)) sel.value = pre;
        } catch (_) {}
        sincronizarModulos(false);
    })();

    // ---------- formulario de contacto ----------
    (function () {
        var f = document.getElementById('lp-form');
        if (!f) return;
        var t0 = Date.now();
        var err = document.getElementById('lp-err');
        var btn = document.getElementById('lp-send');
        var selPlan = document.getElementById('lp-plan');
        var msg = document.getElementById('lp-mensaje');

        if (msg) {
            msg.addEventListener('input', function () { msg.dataset.auto = '0'; });
        }

        document.querySelectorAll('[data-plan]').forEach(function (a) {
            a.addEventListener('click', function () {
                if (!selPlan || !a.dataset.plan) return;
                var existe = Array.prototype.some.call(selPlan.options, function (o) { return o.value === a.dataset.plan; });
                if (existe) selPlan.value = a.dataset.plan;
            });
        });

        if (selPlan) {
            try {
                var q = new URLSearchParams(window.location.search);
                var pre = q.get('plan') || '';
                if (!pre && q.get('interes') === 'servicio') pre = 'Nivel 1 · Control de Programa';
                if (pre && Array.prototype.some.call(selPlan.options, function (o) { return o.value === pre; })) {
                    selPlan.value = pre;
                }
            } catch (_) {}
        }

        f.addEventListener('submit', function (e) {
            e.preventDefault();
            if (err) err.hidden = true;
            var t = document.getElementById('lp-t');
            if (t) t.value = String(t0);
            if (!f.checkValidity()) { f.reportValidity(); return; }
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Enviando…';
            }
            fetch('/contacto', { method: 'POST', body: new FormData(f), headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.success) {
                        f.hidden = true;
                        var ok = document.getElementById('lp-ok');
                        if (ok) ok.hidden = false;
                        return;
                    }
                    if (err) {
                        err.innerHTML = (d.errores || ['No se pudo enviar. Intenta de nuevo.']).map(function (x) {
                            return '<div>' + esc(x) + '</div>';
                        }).join('');
                        err.hidden = false;
                    }
                })
                .catch(function () {
                    if (err) { err.textContent = 'No se pudo enviar. Revisa tu conexión e intenta de nuevo.'; err.hidden = false; }
                })
                .finally(function () {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Solicitar propuesta';
                    }
                });
        });

        try {
            if (new URLSearchParams(window.location.search).get('contacto') === 'ok') {
                f.hidden = true;
                var ok = document.getElementById('lp-ok');
                if (ok) ok.hidden = false;
            }
        } catch (_) {}
    })();
})();
