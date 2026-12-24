/* Gráficas de Curvas de productividad y Curva S.
 * Motor compartido por /curvas/ver, /curvas/s y /curvas/maestra.
 * El estilo «clasico» reproduce la gráfica original (Chart.js sin cambios de
 * aspecto); los demás estilos son mejoras visuales opcionales.
 */
(function () {
    'use strict';
    if (window.CurvasGraficas) return;

    const ESTILOS = ['clasico', 'ejecutivo', 'tecnico', 'alto-contraste', 'compacto'];
    const NOMBRES = {
        clasico: 'Clásico',
        ejecutivo: 'Ejecutivo',
        tecnico: 'Técnico',
        'alto-contraste': 'Alto contraste',
        compacto: 'Compacto',
    };
    const BORDE_CLASICO = 'rgba(128,128,128,.3)';
    const PALETA_CLASICA = ['#ff5a1f', '#00b4d8', '#16a34a', '#a855f7', '#eab308', '#ec4899', '#0ea5e9', '#84cc16', '#f43f5e', '#14b8a6'];
    const nf0 = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });

    function norm(estilo) {
        const e = String(estilo || 'clasico');
        return ESTILOS.indexOf(e) >= 0 ? e : 'clasico';
    }

    function esMovil() {
        return window.matchMedia('(max-width: 64rem)').matches;
    }

    function tema() {
        const st = getComputedStyle(document.documentElement);
        const v = (n, d) => (st.getPropertyValue(n) || '').trim() || d;
        const light = document.documentElement.getAttribute('data-theme') === 'light';
        return {
            light: light,
            text: v('--text', '#888'),
            muted: v('--text-muted', '#94a3b8'),
            surface: v('--surface', light ? '#ffffff' : '#1e293b'),
            border: v('--border', light ? '#e2e8f0' : '#334155'),
            primary: v('--primary', '#f97316'),
            onPrimary: v('--on-primary', light ? '#ffffff' : '#0f172a'),
            secondary: v('--secondary', '#0ea5e9'),
            success: v('--success', '#10b981'),
            warning: v('--warning', '#f59e0b'),
            danger: v('--danger', '#ef4444'),
        };
    }

    function rgba(color, alpha) {
        const c = String(color || '').trim();
        if (c.charAt(0) === '#') {
            let h = c.slice(1);
            if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
            if (h.length >= 6) {
                const r = parseInt(h.slice(0, 2), 16), g = parseInt(h.slice(2, 4), 16), b = parseInt(h.slice(4, 6), 16);
                if (!isNaN(r) && !isNaN(g) && !isNaN(b)) return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
            }
        }
        const m = c.match(/^rgba?\(([^)]+)\)$/i);
        if (m) {
            const p = m[1].split(',').map(x => parseFloat(x));
            if (p.length >= 3) return 'rgba(' + p[0] + ',' + p[1] + ',' + p[2] + ',' + alpha + ')';
        }
        return c;
    }

    function degradado(color, arriba, abajo) {
        return function (context) {
            const chart = context.chart;
            const area = chart.chartArea;
            if (!area) return rgba(color, arriba);
            const g = chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
            g.addColorStop(0, rgba(color, arriba));
            g.addColorStop(1, rgba(color, abajo));
            return g;
        };
    }

    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function formatearValor(v, tipo, dataset) {
        if (v === null || v === undefined || Number.isNaN(Number(v))) return '—';
        if (tipo === 's') return Number(v).toFixed(1) + ' %';
        if (tipo === 'maestra' || (dataset && dataset.pwPorcentaje)) return Number(v).toFixed(1) + ' %';
        return nf0.format(Number(v));
    }

    function redondeado(ctx, x, y, w, h, r) {
        const rr = Math.min(r, w / 2, h / 2);
        ctx.beginPath();
        ctx.moveTo(x + rr, y);
        ctx.lineTo(x + w - rr, y);
        ctx.quadraticCurveTo(x + w, y, x + w, y + rr);
        ctx.lineTo(x + w, y + h - rr);
        ctx.quadraticCurveTo(x + w, y + h, x + w - rr, y + h);
        ctx.lineTo(x + rr, y + h);
        ctx.quadraticCurveTo(x, y + h, x, y + h - rr);
        ctx.lineTo(x, y + rr);
        ctx.quadraticCurveTo(x, y, x + rr, y);
        ctx.closePath();
    }

    // ── Plugins ────────────────────────────────────────────────────────────

    const pluginHoy = {
        id: 'curvasHoy',
        afterDatasetsDraw(chart) {
            const o = chart.options.plugins && chart.options.plugins.curvasHoy;
            if (!o || o.indice === null || o.indice === undefined) return;
            const area = chart.chartArea;
            const x = chart.scales && chart.scales.x;
            if (!area || !x) return;
            const px = x.getPixelForValue(o.indice);
            if (px < area.left || px > area.right) return;
            const ctx = chart.ctx;
            ctx.save();
            if (o.estilo === 'clasico') {
                // Aspecto original de la línea «HOY»
                ctx.strokeStyle = '#0070C0';
                ctx.lineWidth = 2.5;
                ctx.setLineDash([8, 5]);
                ctx.beginPath(); ctx.moveTo(px, area.top); ctx.lineTo(px, area.bottom); ctx.stroke();
                ctx.setLineDash([]);
                ctx.fillStyle = '#0070C0';
                ctx.font = 'bold 12px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(o.texto || '', px, area.top - 6);
                ctx.restore();
                return;
            }
            ctx.strokeStyle = o.color;
            ctx.lineWidth = o.grosor || 1.6;
            ctx.setLineDash(o.guion || [5, 4]);
            ctx.beginPath(); ctx.moveTo(px, area.top); ctx.lineTo(px, area.bottom); ctx.stroke();
            ctx.setLineDash([]);
            const texto = o.texto || '';
            ctx.font = o.fuente || "700 11px 'Inter', system-ui, sans-serif";
            const w = ctx.measureText(texto).width + 14;
            const h = 20;
            let x0 = px - w / 2;
            x0 = Math.max(area.left + 4, Math.min(area.right - w - 4, x0));
            const y0 = area.top + 4;
            redondeado(ctx, x0, y0, w, h, 6);
            ctx.fillStyle = o.color;
            ctx.fill();
            ctx.fillStyle = o.tinta || '#ffffff';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(texto, x0 + w / 2, y0 + h / 2 + 0.5);
            ctx.restore();
        },
    };

    const pluginEtiquetas = {
        id: 'curvasEtiquetas',
        afterDatasetsDraw(chart) {
            const o = chart.options.plugins && chart.options.plugins.curvasEtiquetas;
            if (!o || !o.activo) return;
            const area = chart.chartArea;
            if (!area) return;
            const ctx = chart.ctx;
            const ds = chart.data.datasets;
            ctx.save();
            ctx.font = o.fuente || "600 10px 'Inter', system-ui, sans-serif";
            ctx.textAlign = 'center';
            ctx.textBaseline = 'bottom';
            const metas = chart.getSortedVisibleDatasetMetas();
            for (const meta of metas) {
                const dataset = ds[meta.index];
                if (!dataset) continue;
                if (meta.type === 'bar') {
                    if (o.barras === false || !meta.data || meta.data.length > 18) continue;
                    meta.data.forEach((el, i) => {
                        const v = dataset.data[i];
                        if (v === null || v === undefined || Number(v) === 0) return;
                        const txt = o.formato(v);
                        const xpx = el.x;
                        const ypx = el.y - 3;
                        if (xpx < area.left || xpx > area.right || ypx < area.top) return;
                        ctx.lineWidth = 3;
                        ctx.strokeStyle = o.fondo || '#fff';
                        ctx.strokeText(txt, xpx, ypx);
                        ctx.fillStyle = o.color || '#333';
                        ctx.fillText(txt, xpx, ypx);
                    });
                } else if (meta.type === 'line' && o.lineas !== false) {
                    let last = -1;
                    for (let i = dataset.data.length - 1; i >= 0; i--) {
                        if (dataset.data[i] !== null && dataset.data[i] !== undefined) { last = i; break; }
                    }
                    if (last < 0) continue;
                    const el = meta.data[last];
                    if (!el) continue;
                    const txt = o.formato(dataset.data[last]);
                    const xpx = Math.min(el.x, area.right - 22);
                    let ypx = el.y - 9;
                    if (ypx < area.top + 9) ypx = el.y + 17;
                    ctx.lineWidth = 3;
                    ctx.strokeStyle = o.fondo || '#fff';
                    ctx.strokeText(txt, xpx, ypx);
                    ctx.fillStyle = o.color || '#333';
                    ctx.fillText(txt, xpx, ypx);
                }
            }
            ctx.restore();
        },
    };

    // ── Tooltip HTML (§ solo estilos nuevos) ───────────────────────────────

    function crearTooltipExterno(estado) {
        return function (context) {
            const chart = context.chart;
            const tooltip = context.tooltip;
            const lienzo = chart.canvas.parentElement;
            if (!lienzo) return;
            let el = lienzo.querySelector('.curvas-tooltip');
            if (!el) {
                el = document.createElement('div');
                el.className = 'curvas-tooltip';
                el.hidden = true;
                lienzo.appendChild(el);
            }
            if (!tooltip || !tooltip.opacity || !tooltip.dataPoints || !tooltip.dataPoints.length) {
                el.classList.remove('is-visible');
                el.hidden = true;
                return;
            }
            const titulo = tooltip.title && tooltip.title.length ? tooltip.title[0] : '';
            let html = titulo ? '<div class="curvas-tooltip-titulo">' + esc(titulo) + '</div>' : '';
            html += '<div class="curvas-tooltip-filas">';
            tooltip.dataPoints.forEach(dp => {
                const color = (dp.dataset && dp.dataset.pwColor) || '#888';
                const val = dp.formattedValue !== undefined ? dp.formattedValue : formatearValor(dp.raw, estado.tipo, dp.dataset);
                html += '<div class="curvas-tooltip-fila">'
                    + '<span class="curvas-tooltip-punto" style="--c:' + esc(color) + '"></span>'
                    + '<span class="curvas-tooltip-nombre">' + esc(dp.dataset && dp.dataset.label) + '</span>'
                    + '<span class="curvas-tooltip-valor">' + esc(val) + '</span>'
                    + '</div>';
            });
            html += '</div>';
            if (estado.tipo === 's') {
                const porIdx = {};
                tooltip.dataPoints.forEach(dp => { porIdx[dp.datasetIndex] = dp; });
                if (porIdx[0] && porIdx[1] && typeof porIdx[0].raw === 'number' && typeof porIdx[1].raw === 'number') {
                    const delta = porIdx[1].raw - porIdx[0].raw;
                    const signo = delta > 0 ? '+' : '';
                    html += '<div class="curvas-tooltip-pie ' + (delta < 0 ? 'es-mal' : 'es-bien') + '">Desvío: '
                        + signo + delta.toFixed(1) + ' pp</div>';
                }
            }
            el.innerHTML = html;
            el.hidden = false;
            el.classList.add('is-visible');
            const w = lienzo.clientWidth, h = lienzo.clientHeight;
            const tw = el.offsetWidth, th = el.offsetHeight;
            let x = tooltip.caretX + 14;
            let y = tooltip.caretY - th - 12;
            if (x + tw > w - 6) x = tooltip.caretX - tw - 14;
            if (x < 6) x = 6;
            if (y < 6) y = tooltip.caretY + 16;
            if (y + th > h - 6) y = Math.max(6, h - th - 6);
            el.style.left = Math.round(x) + 'px';
            el.style.top = Math.round(y) + 'px';
        };
    }

    // ── Construcción de datasets y opciones ────────────────────────────────

    function datosIniciales(tipo, cfg) {
        if (tipo === 'curva') {
            return {
                planeado: (cfg.planeado || []).slice(),
                actual: (cfg.actual || []).slice(),
                planeadoAcum: (cfg.planeadoAcum || []).slice(),
                actualAcum: (cfg.actualAcum || []).slice(),
            };
        }
        if (tipo === 's') {
            return { plan: (cfg.plan || []).slice(), real: (cfg.real || []).slice() };
        }
        return {
            series: (cfg.series || []).map(s => ({
                nombre: s.nombre,
                planeado: (s.planeado || []).slice(),
                real: (s.real || []).slice(),
            })),
        };
    }

    function altoContraste(T) {
        return T.light
            ? { a: '#0033cc', b: '#cc0000', ink: '#000000', barP: '#9ca3af', barA: '#cc0000', grid: 'rgba(0,0,0,.32)', paleta: ['#0033cc', '#cc0000', '#007a33', '#6d28d9', '#b45309', '#000000', '#0e7490', '#9d174d'] }
            : { a: '#ffd166', b: '#4cc9f0', ink: '#ffffff', barP: 'rgba(255,255,255,.38)', barA: '#4cc9f0', grid: 'rgba(255,255,255,.32)', paleta: ['#ffd166', '#4cc9f0', '#7cf29c', '#f472b6', '#c084fc', '#ffffff', '#fb923c', '#2dd4bf'] };
    }

    function fuenteChart(estilo) {
        if (estilo === 'clasico') return undefined;
        if (estilo === 'tecnico') return "'Fira Code', 'Inter', monospace";
        return "'Inter', system-ui, sans-serif";
    }

    function construirCurva(estado, T) {
        const st = estado.estilo;
        const d = estado.datos;
        const cfg = estado.cfg;
        const u = cfg.unidad || '';
        const movil = esMovil();
        const comun = { yAxisID: 'y', order: 3 };
        const comunLinea = { yAxisID: 'y2' };

        if (st === 'clasico') {
            const datasets = [
                Object.assign({ type: 'bar', label: 'Planned ' + u, data: d.planeado, backgroundColor: 'rgba(160,160,160,.45)', borderColor: T.text, borderWidth: 1, order: 3, yAxisID: 'y', pwColor: 'rgba(160,160,160,.85)', pwForma: 'barra' }, comun),
                Object.assign({ type: 'bar', label: 'Actual ' + u, data: d.actual, backgroundColor: 'rgba(60,60,60,.75)', borderColor: T.text, borderWidth: 1, order: 3, yAxisID: 'y', pwColor: 'rgba(60,60,60,.9)', pwForma: 'barra' }, comun),
                Object.assign({ type: 'line', label: 'Planned Cumulative ' + u, data: d.planeadoAcum, borderColor: '#ff0000', backgroundColor: '#ff0000', pointStyle: 'triangle', pointRadius: 6, borderWidth: 3, order: 1, pwColor: '#ff0000', pwForma: 'linea' }, comunLinea),
                Object.assign({ type: 'line', label: 'Actual Cumulative ' + u, data: d.actualAcum, borderColor: T.text, backgroundColor: T.text, pointStyle: 'circle', pointRadius: 5, borderWidth: 3, borderDash: [12, 6], spanGaps: false, order: 2, pwColor: T.text, pwForma: 'linea' }, comunLinea),
            ];
            // «comun»/«comunLinea» solo aportan el eje; el resto ya se fijó arriba
            datasets[0].order = 3; datasets[1].order = 3; datasets[2].order = 1; datasets[3].order = 2;
            const options = {
                responsive: true,
                maintainAspectRatio: !movil,
                color: T.text,
                plugins: {
                    title: { display: true, text: (cfg.nombre || '').toUpperCase(), color: T.text, font: { size: movil ? 14 : 20, weight: 'bold' } },
                    legend: { position: 'bottom', labels: { boxWidth: movil ? 12 : 40, font: { size: movil ? 11 : 12 }, color: T.text } },
                    curvasHoy: { indice: cfg.hoy, texto: cfg.hoyTexto || '', estilo: 'clasico' },
                    curvasEtiquetas: { activo: false },
                },
                scales: {
                    x: {
                        ticks: { maxRotation: 90, minRotation: movil ? 60 : 0, font: { size: movil ? 10 : 12 }, color: T.text },
                        grid: { color: BORDE_CLASICO }, border: { color: BORDE_CLASICO },
                    },
                    y: {
                        beginAtZero: true, position: 'left',
                        title: { display: true, text: u, color: T.text, font: { weight: 'bold' } },
                        ticks: { color: T.text }, grid: { color: BORDE_CLASICO }, border: { color: BORDE_CLASICO },
                    },
                    y2: {
                        beginAtZero: true, position: 'right',
                        grid: { drawOnChartArea: false }, border: { color: BORDE_CLASICO },
                        ticks: { color: T.text },
                        title: { display: true, text: 'Cumulative', color: T.text, font: { weight: 'bold' } },
                    },
                },
            };
            return { datasets: [trimDataset(datasets[0]), trimDataset(datasets[1]), trimDataset(datasets[2]), trimDataset(datasets[3])], options: options };
        }

        // ── Estilos nuevos ──
        const hc = altoContraste(T);
        const esTec = st === 'tecnico';
        const esHC = st === 'alto-contraste';
        const esComp = st === 'compacto';
        const esEjec = st === 'ejecutivo';
        const acento = T.primary, segundo = T.secondary;
        const planBar = esHC ? hc.barP : rgba(T.muted, 0.34);
        const planBarBorde = esHC ? hc.ink : rgba(T.muted, 0.5);
        const realBar = esHC ? hc.barA : (esTec ? rgba(acento, 0.78) : T.primary);
        const realBarBorde = esHC ? hc.ink : acento;
        const planLinea = esHC ? hc.a : segundo;
        const realLinea = esHC ? hc.b : acento;
        const ancho = esHC ? 4.5 : (esTec ? 2.5 : (esComp ? 2.4 : 3));
        const punto = esHC ? 5 : (esTec ? 3 : 0);
        const puntoHover = esHC ? 7 : (esComp ? 4 : 5);
        const tension = (esEjec || esComp) ? (esComp ? 0.25 : 0.35) : 0;
        const relleno = esEjec;
        const radioBarra = esHC || esTec ? 0 : (esComp ? 3 : 6);
        const gridY = esHC ? hc.grid : rgba(T.muted, esTec ? 0.28 : (esComp ? 0.1 : 0.15));
        const borde = esHC ? rgba(hc.ink, 0.45) : rgba(T.muted, 0.35);
        const grillaX = esTec || esHC;

        const datasets = [
            Object.assign({
                type: 'bar', label: 'Planned ' + u, data: d.planeado,
                backgroundColor: planBar, borderColor: planBarBorde, borderWidth: esHC ? 2 : (esTec ? 1.5 : 0),
                borderRadius: radioBarra, borderSkipped: false, maxBarThickness: esComp ? 20 : 28,
                categoryPercentage: 0.78, barPercentage: 0.72,
                pwColor: typeof planBar === 'string' ? planBar : T.muted, pwForma: 'barra',
            }, comun),
            Object.assign({
                type: 'bar', label: 'Actual ' + u, data: d.actual,
                backgroundColor: esEjec || esComp ? degradado(acento, 0.92, 0.55) : realBar,
                borderColor: realBarBorde, borderWidth: esHC ? 2 : (esTec ? 1.5 : 0),
                borderRadius: radioBarra, borderSkipped: false, maxBarThickness: esComp ? 20 : 28,
                categoryPercentage: 0.78, barPercentage: 0.72,
                pwColor: realBar, pwForma: 'barra',
            }, comun),
            Object.assign({
                type: 'line', label: 'Planned Cumulative ' + u, data: d.planeadoAcum,
                borderColor: planLinea, backgroundColor: relleno ? degradado(planLinea, 0.2, 0.01) : planLinea,
                fill: relleno ? 'origin' : false, tension: tension,
                pointStyle: 'triangle', pointRadius: punto, pointHoverRadius: puntoHover,
                pointBackgroundColor: planLinea, pointBorderColor: planLinea, borderWidth: ancho,
                pwColor: planLinea, pwForma: 'linea',
            }, comunLinea),
            Object.assign({
                type: 'line', label: 'Actual Cumulative ' + u, data: d.actualAcum,
                borderColor: realLinea, backgroundColor: relleno ? degradado(realLinea, 0.22, 0.01) : realLinea,
                fill: relleno ? 'origin' : false, tension: tension,
                pointStyle: 'circle', pointRadius: punto, pointHoverRadius: puntoHover,
                pointBackgroundColor: realLinea, pointBorderColor: realLinea, borderWidth: ancho,
                borderDash: [esTec ? 8 : 10, esTec ? 4 : 5], spanGaps: false,
                pwColor: realLinea, pwForma: 'linea',
            }, comunLinea),
        ];

        const familia = fuenteChart(st);
        const tamTicks = esComp ? 9 : (esHC ? 12 : 10);
        const options = {
            responsive: true,
            maintainAspectRatio: !movil,
            color: T.text,
            font: { family: familia },
            interaction: { mode: 'index', intersect: false },
            layout: { padding: { top: 4, right: 4 } },
            plugins: {
                title: {
                    display: true, text: (cfg.nombre || '').toUpperCase(), color: T.text,
                    font: { family: "'Inter', system-ui, sans-serif", size: esComp ? 14 : (esHC ? 19 : 16), weight: esHC ? '800' : '700' },
                    padding: { top: 2, bottom: 10 },
                },
                legend: { display: false },
                tooltip: {
                    enabled: false, external: crearTooltipExterno(estado),
                    callbacks: { label: c => (c.dataset.label || '') + ': ' + formatearValor(c.parsed.y, 'curva', c.dataset) },
                },
                curvasHoy: {
                    indice: cfg.hoy, texto: cfg.hoyTexto || '', estilo: st,
                    color: esHC ? hc.a : acento, tinta: esHC ? (T.light ? '#ffffff' : '#0f172a') : T.onPrimary,
                    grosor: esHC ? 2.4 : 1.6, guion: esHC ? [9, 5] : [5, 4],
                    fuente: esHC ? "800 12px 'Inter', system-ui, sans-serif" : "700 11px 'Inter', system-ui, sans-serif",
                },
                curvasEtiquetas: {
                    activo: esTec || esHC,
                    barras: esTec,
                    lineas: esTec || esHC,
                    formato: v => formatearValor(v, 'curva'),
                    color: T.text, fondo: T.surface,
                    fuente: esTec ? "600 9px 'Fira Code', monospace" : "700 10px 'Inter', system-ui, sans-serif",
                },
            },
            scales: {
                x: {
                    ticks: { color: T.muted, font: { family: familia, size: tamTicks }, maxRotation: 90, minRotation: movil ? 60 : 0, autoSkip: true, maxTicksLimit: esComp ? 12 : (esHC ? 16 : undefined) },
                    grid: { display: grillaX, color: gridY }, border: { color: borde },
                },
                y: {
                    beginAtZero: true, position: 'left',
                    title: { display: !esComp, text: u, color: T.muted, font: { family: "'Inter', system-ui, sans-serif", size: 11, weight: '600' } },
                    ticks: { color: T.muted, font: { family: familia, size: tamTicks } },
                    grid: { color: gridY, drawTicks: false }, border: { color: borde },
                },
                y2: {
                    beginAtZero: true, position: 'right',
                    grid: { drawOnChartArea: false }, border: { color: borde },
                    ticks: { color: T.muted, font: { family: familia, size: tamTicks } },
                    title: { display: !esComp, text: 'Cumulative', color: T.muted, font: { family: "'Inter', system-ui, sans-serif", size: 11, weight: '600' } },
                },
            },
        };
        return { datasets: datasets, options: options };
    }

    function trimDataset(ds) {
        // Elimina claves internas que no aplican tras Object.assign (por claridad)
        return ds;
    }

    function construirS(estado, T) {
        const st = estado.estilo;
        const d = estado.datos;
        const cfg = estado.cfg;
        const movil = esMovil();
        const etiquetas = cfg.labels || [];

        if (st === 'clasico') {
            const datasets = [
                { label: 'Programado', data: d.plan, borderColor: '#00b4d8', backgroundColor: '#00b4d8', borderWidth: 3, pointRadius: 0, tension: 0.3, pwColor: '#00b4d8', pwForma: 'linea' },
                { label: 'Real', data: d.real, borderColor: '#ff5a1f', backgroundColor: '#ff5a1f', borderWidth: 3, borderDash: [10, 6], pointRadius: 3, spanGaps: false, tension: 0.3, pwColor: '#ff5a1f', pwForma: 'linea' },
            ];
            const options = {
                responsive: true,
                color: T.text,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    tooltip: { callbacks: { label: c => c.dataset.label + ': ' + (c.parsed.y === null ? '—' : c.parsed.y.toFixed(1) + ' %') } },
                    curvasEtiquetas: { activo: false },
                },
                scales: {
                    y: {
                        min: 0, max: 100, ticks: { callback: v => v + ' %', color: T.text },
                        grid: { color: BORDE_CLASICO }, border: { color: BORDE_CLASICO },
                    },
                    x: {
                        title: { display: true, text: 'Fin de semana', color: T.text },
                        ticks: { color: T.text }, grid: { color: BORDE_CLASICO }, border: { color: BORDE_CLASICO },
                    },
                },
            };
            return { datasets: datasets, options: options };
        }

        const hc = altoContraste(T);
        const esTec = st === 'tecnico';
        const esHC = st === 'alto-contraste';
        const esComp = st === 'compacto';
        const esEjec = st === 'ejecutivo';
        const plan = esHC ? hc.a : T.secondary;
        const real = esHC ? hc.b : T.primary;
        const ancho = esHC ? 4.5 : (esTec ? 2.5 : (esComp ? 2.4 : 3));
        const punto = esHC ? 5 : (esTec ? 3 : 0);
        const puntoHover = esHC ? 7 : (esComp ? 4 : 5);
        const tension = (esEjec || esComp) ? (esComp ? 0.25 : 0.35) : 0;
        const relleno = esEjec;
        const gridY = esHC ? hc.grid : rgba(T.muted, esTec ? 0.28 : (esComp ? 0.1 : 0.15));
        const borde = esHC ? rgba(hc.ink, 0.45) : rgba(T.muted, 0.35);
        const grillaX = esTec || esHC;
        const familia = fuenteChart(st);
        const tamTicks = esComp ? 9 : (esHC ? 12 : 10);

        const datasets = [
            {
                label: 'Programado', data: d.plan, borderColor: plan,
                backgroundColor: relleno ? degradado(plan, 0.16, 0.01) : plan,
                fill: relleno ? 'origin' : false, borderWidth: ancho, tension: tension,
                pointRadius: punto, pointHoverRadius: puntoHover, pointStyle: 'triangle',
                pointBackgroundColor: plan, pointBorderColor: plan, pwColor: plan, pwForma: 'linea',
            },
            {
                label: 'Real', data: d.real, borderColor: real,
                backgroundColor: relleno ? degradado(real, 0.2, 0.01) : real,
                fill: relleno ? 'origin' : false, borderWidth: ancho, tension: tension,
                borderDash: [esTec ? 8 : 10, esTec ? 4 : 5], pointRadius: punto, pointHoverRadius: puntoHover,
                pointStyle: 'circle', pointBackgroundColor: real, pointBorderColor: real,
                spanGaps: false, pwColor: real, pwForma: 'linea',
            },
        ];
        const options = {
            responsive: true,
            maintainAspectRatio: !movil,
            color: T.text,
            font: { family: familia },
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    enabled: false, external: crearTooltipExterno(estado),
                    callbacks: { label: c => (c.dataset.label || '') + ': ' + formatearValor(c.parsed.y, 's', c.dataset) },
                },
                curvasEtiquetas: {
                    activo: esTec || esHC,
                    barras: false, lineas: true,
                    formato: v => formatearValor(v, 's'),
                    color: T.text, fondo: T.surface,
                    fuente: esTec ? "600 9px 'Fira Code', monospace" : "700 10px 'Inter', system-ui, sans-serif",
                },
            },
            scales: {
                y: {
                    min: 0, max: 100,
                    ticks: { callback: v => v + ' %', color: T.muted, font: { family: familia, size: tamTicks } },
                    grid: { color: gridY, drawTicks: false }, border: { color: borde },
                },
                x: {
                    title: { display: !esComp, text: 'Fin de semana', color: T.muted, font: { family: "'Inter', system-ui, sans-serif", size: 11, weight: '600' } },
                    ticks: { color: T.muted, font: { family: familia, size: tamTicks }, autoSkip: true, maxTicksLimit: esComp ? 10 : (esHC ? 16 : undefined) },
                    grid: { display: grillaX, color: gridY }, border: { color: borde },
                },
            },
        };
        return { datasets: datasets, options: options };
    }

    function construirMaestra(estado, T) {
        const st = estado.estilo;
        const d = estado.datos;
        const cfg = estado.cfg;
        const movil = esMovil();
        const labels = cfg.labels || [];

        if (st === 'clasico') {
            const datasets = [];
            d.series.forEach((s, i) => {
                const color = PALETA_CLASICA[i % PALETA_CLASICA.length];
                datasets.push({ label: s.nombre + ' (plan)', data: s.planeado, borderColor: color, backgroundColor: color, borderWidth: 3, pointRadius: 0, tension: 0.25, pwColor: color, pwForma: 'linea' });
                datasets.push({ label: s.nombre + ' (real)', data: s.real, borderColor: color, backgroundColor: color, borderWidth: 3, borderDash: [10, 6], pointRadius: 3, spanGaps: false, tension: 0.25, pwColor: color, pwForma: 'linea' });
            });
            const options = {
                responsive: true, color: T.text,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    title: { display: true, text: 'GRÁFICA MAESTRA', color: T.text, font: { size: 20, weight: 'bold' } },
                    legend: { position: 'bottom', labels: { color: T.text } },
                    curvasHoy: { indice: cfg.hoy, texto: cfg.hoyTexto || '', estilo: 'clasico' },
                    curvasEtiquetas: { activo: false },
                },
                scales: {
                    y: {
                        min: 0, max: 100,
                        title: { display: true, text: 'Avance acumulado (%)', color: T.text, font: { weight: 'bold' } },
                        ticks: { color: T.text }, grid: { color: BORDE_CLASICO }, border: { color: BORDE_CLASICO },
                    },
                    x: {
                        ticks: { maxTicksLimit: 20, color: T.text },
                        grid: { color: BORDE_CLASICO }, border: { color: BORDE_CLASICO },
                    },
                },
            };
            return { datasets: datasets, options: options };
        }

        const hc = altoContraste(T);
        const esTec = st === 'tecnico';
        const esHC = st === 'alto-contraste';
        const esComp = st === 'compacto';
        const esEjec = st === 'ejecutivo';
        const paleta = esHC ? hc.paleta : [T.primary, T.secondary, T.success, T.warning, T.danger, '#a855f7', '#14b8a6', '#ec4899', '#84cc16', '#f43f5e'];
        const ancho = esHC ? 4 : (esTec ? 2.2 : (esComp ? 2.3 : 2.8));
        const puntoReal = esHC ? 4 : (esTec ? 3 : (esComp ? 0 : 2));
        const puntoHover = esHC ? 6 : 5;
        const tension = (esEjec || esComp) ? (esComp ? 0.22 : 0.3) : 0;
        const gridY = esHC ? hc.grid : rgba(T.muted, esTec ? 0.28 : (esComp ? 0.1 : 0.15));
        const borde = esHC ? rgba(hc.ink, 0.45) : rgba(T.muted, 0.35);
        const grillaX = esTec || esHC;
        const familia = fuenteChart(st);
        const tamTicks = esComp ? 9 : (esHC ? 12 : 10);

        const datasets = [];
        d.series.forEach((s, i) => {
            const color = paleta[i % paleta.length];
            datasets.push({
                label: s.nombre + ' (plan)', data: s.planeado, borderColor: color,
                backgroundColor: color, borderWidth: ancho, tension: tension,
                pointRadius: esTec || esHC ? (esHC ? 3 : 2) : 0, pointHoverRadius: puntoHover,
                pointStyle: 'triangle', pointBackgroundColor: color, pointBorderColor: color,
                pwColor: color, pwForma: 'linea',
            });
            datasets.push({
                label: s.nombre + ' (real)', data: s.real, borderColor: color,
                backgroundColor: color, borderWidth: ancho, tension: tension,
                borderDash: [esTec ? 7 : 9, esTec ? 4 : 5], pointRadius: puntoReal, pointHoverRadius: puntoHover,
                pointStyle: 'circle', pointBackgroundColor: color, pointBorderColor: color,
                spanGaps: false, pwColor: color, pwForma: 'linea',
            });
        });
        const options = {
            responsive: true,
            maintainAspectRatio: !movil,
            color: T.text,
            font: { family: familia },
            interaction: { mode: 'index', intersect: false },
            plugins: {
                title: {
                    display: true, text: cfg.titulo || 'GRÁFICA MAESTRA', color: T.text,
                    font: { family: "'Inter', system-ui, sans-serif", size: esComp ? 14 : (esHC ? 19 : 16), weight: esHC ? '800' : '700' },
                    padding: { top: 2, bottom: 10 },
                },
                legend: { display: false },
                tooltip: {
                    enabled: false, external: crearTooltipExterno(estado),
                    callbacks: { label: c => (c.dataset.label || '') + ': ' + formatearValor(c.parsed.y, 'maestra', c.dataset) },
                },
                curvasHoy: {
                    indice: cfg.hoy, texto: cfg.hoyTexto || '', estilo: st,
                    color: esHC ? hc.a : T.primary, tinta: esHC ? (T.light ? '#ffffff' : '#0f172a') : T.onPrimary,
                    grosor: esHC ? 2.4 : 1.6, guion: esHC ? [9, 5] : [5, 4],
                    fuente: esHC ? "800 12px 'Inter', system-ui, sans-serif" : "700 11px 'Inter', system-ui, sans-serif",
                },
                curvasEtiquetas: {
                    activo: esTec,
                    barras: false, lineas: esTec,
                    formato: v => formatearValor(v, 'maestra'),
                    color: T.text, fondo: T.surface,
                    fuente: "600 9px 'Fira Code', monospace",
                },
            },
            scales: {
                y: {
                    min: 0, max: 100,
                    title: { display: !esComp, text: 'Avance acumulado (%)', color: T.muted, font: { family: "'Inter', system-ui, sans-serif", size: 11, weight: '600' } },
                    ticks: { color: T.muted, font: { family: familia, size: tamTicks } },
                    grid: { color: gridY, drawTicks: false }, border: { color: borde },
                },
                x: {
                    ticks: { maxTicksLimit: esComp ? 12 : 20, color: T.muted, font: { family: familia, size: tamTicks } },
                    grid: { display: grillaX, color: gridY }, border: { color: borde },
                },
            },
        };
        return { datasets: datasets, options: options };
    }

    // ── Leyenda HTML para estilos nuevos ──────────────────────────────────

    function gruposLeyenda(estado) {
        const ds = estado.chart ? estado.chart.data.datasets : [];
        if (estado.tipo === 'maestra' && estado.cfg.agruparLeyenda !== false) {
            const grupos = [];
            const series = estado.datos.series || [];
            for (let i = 0; i < series.length; i++) {
                const planIdx = i * 2, realIdx = i * 2 + 1;
                if (!ds[planIdx]) continue;
                grupos.push({
                    label: series[i].nombre,
                    indices: [planIdx, realIdx].filter(k => ds[k]),
                    color: ds[planIdx].pwColor || '#888',
                    forma: 'linea',
                });
            }
            return grupos;
        }
        return ds.map((d, i) => ({
            label: d.label || ('Serie ' + (i + 1)),
            indices: [i],
            color: d.pwColor || '#888',
            forma: d.pwForma || 'linea',
        }));
    }

    function pintarLeyenda(estado) {
        const chart = estado.chart;
        if (!chart) return;
        const card = estado.card;
        const cont = estado.leyendaEl || (card && card.querySelector('[data-curvas-leyenda]'));
        if (!cont) return;
        if (estado.estilo === 'clasico') {
            cont.hidden = true;
            cont.innerHTML = '';
            return;
        }
        cont.hidden = false;
        const grupos = gruposLeyenda(estado);
        cont.innerHTML = '';
        grupos.forEach(g => {
            const visible = g.indices.some(i => chart.isDatasetVisible(i));
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'curvas-chip' + (visible ? '' : ' is-off');
            btn.setAttribute('aria-pressed', visible ? 'true' : 'false');
            btn.title = visible ? 'Ocultar en la gráfica' : 'Mostrar en la gráfica';
            btn.dataset.indices = g.indices.join(',');
            btn.innerHTML = '<span class="curvas-chip-muestra' + (g.forma === 'barra' ? ' es-barra' : ' es-linea') + '" style="--c:' + esc(g.color) + '"></span>'
                + '<span class="curvas-chip-texto">' + esc(g.label) + '</span>';
            btn.addEventListener('click', () => {
                const indices = g.indices;
                const actualmenteVisible = indices.some(i => chart.isDatasetVisible(i));
                indices.forEach(i => {
                    chart.setDatasetVisibility(i, !actualmenteVisible);
                    if (actualmenteVisible) estado.ocultos.add(i);
                    else estado.ocultos.delete(i);
                });
                chart.update();
                pintarLeyenda(estado);
            });
            cont.appendChild(btn);
        });
    }

    // ── Ciclo de vida ──────────────────────────────────────────────────────

    function pintar(estado) {
        const T = tema();
        const cfg = estado.cfg;
        if (estado.card) estado.card.dataset.estilo = estado.estilo;
        if (cfg.labels === undefined) cfg.labels = [];
        const construido = estado.tipo === 'curva' ? construirCurva(estado, T)
            : (estado.tipo === 's' ? construirS(estado, T) : construirMaestra(estado, T));
        construido.datasets.forEach((ds, i) => {
            if (estado.ocultos.has(i)) ds.hidden = true;
        });
        if (estado.chart) {
            try { estado.chart.destroy(); } catch (_) {}
            estado.chart = null;
        }
        estado.chart = new Chart(estado.canvas, {
            type: estado.tipo === 'curva' ? 'bar' : 'line',
            data: { labels: cfg.labels || [], datasets: construido.datasets },
            options: construido.options,
            plugins: [pluginHoy, pluginEtiquetas],
        });
        pintarLeyenda(estado);
    }

    function nombreArchivo(nombre) {
        const base = String(nombre || 'grafica').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-zA-Z0-9._-]+/g, '-').replace(/^-+|-+$/g, '').toLowerCase();
        return base || 'grafica';
    }

    function exportarPng(estado, nombre) {
        const chart = estado.chart;
        if (!chart) return;
        const T = tema();
        const src = chart.canvas;
        const out = document.createElement('canvas');
        out.width = src.width;
        out.height = src.height;
        const ctx = out.getContext('2d');
        if (!ctx) return;
        ctx.fillStyle = T.surface || '#ffffff';
        ctx.fillRect(0, 0, out.width, out.height);
        ctx.drawImage(src, 0, 0);
        const hacer = blob => {
            if (!blob) return;
            const a = document.createElement('a');
            const url = URL.createObjectURL(blob);
            a.href = url;
            a.download = nombreArchivo(nombre) + '-' + estado.estilo + '.png';
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        };
        if (out.toBlob) out.toBlob(hacer, 'image/png');
    }

    function crear(tipo, canvas, config) {
        if (!canvas || !window.Chart) return null;
        const cfg = Object.assign({}, config || {});
        const card = canvas.closest ? canvas.closest('[data-curvas-card]') : null;
        const estiloInicial = norm(cfg.estilo || (card && card.dataset.estilo) || 'clasico');
        // Mismos valores por defecto que usaban los scripts originales de Curvas
        if (window.Chart && window.Chart.defaults) {
            window.Chart.defaults.color = tema().text;
            window.Chart.defaults.borderColor = BORDE_CLASICO;
        }
        const estado = {
            tipo: ['curva', 's', 'maestra'].indexOf(tipo) >= 0 ? tipo : 'curva',
            canvas: canvas,
            card: card,
            cfg: cfg,
            estilo: estiloInicial,
            datos: datosIniciales(tipo, cfg),
            ocultos: new Set(),
            chart: null,
            leyendaEl: card ? card.querySelector('[data-curvas-leyenda]') : null,
            temaTimer: null,
        };
        pintar(estado);

        if (window.MutationObserver) {
            const obs = new MutationObserver(() => {
                if (estado.estilo === 'clasico') return;
                clearTimeout(estado.temaTimer);
                estado.temaTimer = setTimeout(() => pintar(estado), 60);
            });
            obs.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme', 'class', 'data-paleta'] });
        }

        const ctrl = {
            get chart() { return estado.chart; },
            get tipo() { return estado.tipo; },
            get estilo() { return estado.estilo; },
            get estado() { return estado; },
            aplicarEstilo(nuevo) {
                const e = norm(nuevo);
                if (e === estado.estilo) return;
                estado.estilo = e;
                pintar(estado);
                if (estado.card) {
                    const sel = estado.card.querySelector('[data-curvas-estilo]');
                    if (sel && sel.value !== e) sel.value = e;
                }
            },
            actualizarDatos(parcial) {
                parcial = parcial || {};
                if (estado.tipo === 'curva') {
                    ['planeado', 'actual', 'planeadoAcum', 'actualAcum'].forEach(k => {
                        if (Array.isArray(parcial[k])) estado.datos[k] = parcial[k].slice();
                    });
                } else if (estado.tipo === 's') {
                    ['plan', 'real'].forEach(k => {
                        if (Array.isArray(parcial[k])) estado.datos[k] = parcial[k].slice();
                    });
                } else if (Array.isArray(parcial.series)) {
                    estado.datos.series = parcial.series.map(s => ({
                        nombre: s.nombre,
                        planeado: (s.planeado || []).slice(),
                        real: (s.real || []).slice(),
                    }));
                }
                pintar(estado);
            },
            exportarPng(nombre) {
                exportarPng(estado, nombre || cfg.nombre || 'grafica');
            },
            refrescar() { pintar(estado); },
        };
        return ctrl;
    }

    function montarBarra(card, ctrl, opciones) {
        opciones = Object.assign({ guardar: true, url: '/api/curvas/estilo', nombre: 'grafica' }, opciones || {});
        if (!card || !ctrl) return;
        const estado = ctrl.estado;
        const sel = card.querySelector('[data-curvas-estilo]');
        const estadoEl = card.querySelector('[data-curvas-estado]');
        let timerEstado = null;
        const avisar = (msg, error) => {
            if (!estadoEl) return;
            estadoEl.textContent = msg || '';
            estadoEl.classList.toggle('is-error', !!error);
            clearTimeout(timerEstado);
            if (msg) timerEstado = setTimeout(() => { estadoEl.textContent = ''; estadoEl.classList.remove('is-error'); }, 3200);
        };

        if (sel) {
            sel.value = estado.estilo;
            sel.addEventListener('change', async () => {
                const previo = estado.estilo;
                const nuevo = norm(sel.value);
                if (nuevo === previo) return;
                ctrl.aplicarEstilo(nuevo);
                if (!opciones.guardar) { avisar('Estilo aplicado.', false); return; }
                sel.disabled = true;
                try {
                    const r = await fetch(opciones.url, {
                        method: 'POST',
                        body: new URLSearchParams({
                            proyecto: card.dataset.proyecto || '',
                            tipo: card.dataset.tipo || '',
                            id: card.dataset.curva || '',
                            estilo: nuevo,
                        }),
                    });
                    let d = null;
                    try { d = await r.json(); } catch (_) {}
                    if (!r.ok || !d || !d.success) throw new Error((d && d.error) || 'No se pudo guardar el estilo');
                    avisar('Estilo guardado: ' + (NOMBRES[nuevo] || nuevo) + '.', false);
                } catch (e) {
                    ctrl.aplicarEstilo(previo);
                    sel.value = previo;
                    avisar(e.message || 'No se pudo guardar el estilo', true);
                } finally {
                    sel.disabled = false;
                }
            });
        }

        const btnPng = card.querySelector('[data-curvas-png]');
        if (btnPng) {
            btnPng.addEventListener('click', () => {
                ctrl.exportarPng(opciones.nombre || estado.cfg.nombre || 'grafica');
                avisar('Imagen PNG descargada.', false);
            });
        }

        const btnPantalla = card.querySelector('[data-curvas-pantalla]');
        if (btnPantalla) {
            const txt = btnPantalla.querySelector('.curvas-btn-txt');
            const icono = btnPantalla.querySelector('i');
            const cambiar = () => {
                const activa = card.classList.toggle('is-pantalla-completa');
                if (icono) icono.className = 'fa-solid ' + (activa ? 'fa-compress' : 'fa-expand');
                if (txt) txt.textContent = activa ? 'Salir' : 'Pantalla completa';
                btnPantalla.setAttribute('aria-pressed', activa ? 'true' : 'false');
                setTimeout(() => { if (ctrl.chart) ctrl.chart.resize(); }, 80);
            };
            btnPantalla.addEventListener('click', cambiar);
            document.addEventListener('keydown', e => {
                if (e.key === 'Escape' && card.classList.contains('is-pantalla-completa')) cambiar();
            });
        }
    }

    window.CurvasGraficas = {
        ESTILOS: ESTILOS,
        NOMBRES: NOMBRES,
        norm: norm,
        crear: crear,
        montarBarra: montarBarra,
        exportarPng: exportarPng,
    };
})();
