/* Dependencias de obra: diagrama de barras interactivo (SVG) con relaciones, ruta crítica y panel de edición. */
(function () {
  'use strict';
  const D = window.DEP;
  let datos = D.datos;
  const S = { sel: null, selDep: null, enlazar: false, origen: null, ppd: 5, partida: '', solo: false, q: '' };
  const $ = id => document.getElementById(id);
  const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const dn = s => Math.round(Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)) / 864e5);
  const fmt = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(2, 4) : '—';
  const TIPOS = { FS: 'Fin → inicio', SS: 'Inicio → inicio', FF: 'Fin → fin', SF: 'Inicio → fin' };
  const ROW = 30, GRP = 24, HEAD = 46;
  const esMovil = () => window.matchMedia('(max-width: 64rem)').matches;
  // La columna de nombres se adapta al ancho: en un teléfono 300 px se comían casi todo el diagrama
  const medidaLbl = () => {
    const w = window.innerWidth || 1200;
    return w <= 480 ? Math.max(104, Math.round(w * 0.32)) : w <= 1024 ? 180 : 300;
  };
  let LBL = medidaLbl();
  let autoVista = true;   // mientras el usuario no toque el zoom, la vista se reajusta al girar el teléfono
  const act = id => datos.actividades.find(a => String(a.id) === String(id));
  /** Mantiene el eje de fechas fijo arriba sincronizado con el desplazamiento horizontal del diagrama */
  const sincronizarEje = () => {
    const sc = $('dep-scroll'), ev = $('dep-eje-view');
    if (!sc || !ev) return;
    // El ancho útil del cuerpo excluye la barra de desplazamiento vertical;
    // se descuenta también en el encabezado para que las fechas queden alineadas.
    const barra = sc.offsetWidth - sc.clientWidth;
    ev.style.marginRight = barra > 0 ? barra + 'px' : '';
    ev.scrollLeft = sc.scrollLeft;
  };
  const sumarDias = (iso, n) => new Date(Date.parse(iso + 'T00:00:00Z') + n * 864e5).toISOString().slice(0, 10);
  // En la flecha solo se muestra la espera positiva; los ajustes negativos para traslapes
  // se conservan internamente y se explican en el panel de la relación.
  const etiquetaRel = r => r.tipo + (Number(r.retraso) > 0 ? '+' + r.retraso : '');
  /** Todos los nodos conectados (directa o indirectamente) con el seleccionado, en ambos sentidos */
  const cadenaDe = id => {
    const set = new Set();
    if (id == null) return set;
    set.add(String(id));
    let cambio = true;
    while (cambio) {
      cambio = false;
      datos.relaciones.forEach(r => {
        if (set.has(String(r.pred)) && !set.has(String(r.suc))) { set.add(String(r.suc)); cambio = true; }
        if (set.has(String(r.suc)) && !set.has(String(r.pred))) { set.add(String(r.pred)); cambio = true; }
      });
    }
    return set;
  };

  // ---------- comunicación con el servidor ----------
  async function api(ruta, cuerpo = {}) {
    const fd = new FormData(); fd.append('proyecto', D.proyecto);
    Object.entries(cuerpo).forEach(([k, v]) => fd.append(k, v));
    try {
      const r = await fetch('/api/dependencias/' + ruta, { method: 'POST', body: fd });
      const d = await r.json();
      if (!d.success) { aviso(d.error || 'No se pudo completar', 'error'); if (d.datos) { datos = d.datos; pintar(); } return null; }
      if (d.datos) { datos = d.datos; }
      return d;
    } catch (e) { aviso('Error de conexión', 'error'); return null; }
  }
  let tAviso = null;
  let avisoManual = false;   // un mensaje de acción (instrucción, éxito o error) no lo pisa el repintado
  function pintarAviso(txt, tipo) {
    const el = $('dep-aviso');
    if (!txt) { el.hidden = true; return; }
    el.hidden = false; el.className = 'dep-aviso dep-aviso-' + tipo; el.innerHTML = txt;
  }
  function aviso(txt, tipo = 'ok', fijo = false) {
    clearTimeout(tAviso);
    avisoManual = !!txt;
    pintarAviso(txt, tipo);
    if (txt && !fijo) tAviso = setTimeout(() => { avisoManual = false; pintarAvisoFijo(); }, 6000);
  }
  function limpiarAviso() {
    clearTimeout(tAviso);
    avisoManual = false;
  }
  function pintarAvisoFijo() {
    if (avisoManual) return;   // respeta el mensaje de la última acción
    const r = datos.resumen;
    if (datos.ciclo) pintarAviso('Hay un ciclo entre estas actividades: ' + datos.ciclo.map(id => esc((act(id) || {}).codigo)).join(', ') + '. Quita una de las relaciones para poder calcular.', 'error');
    else if (datos.modo === 'automatico' && r.pendientes > 0) pintarAviso('<strong>' + r.pendientes + '</strong> actividad(es) se pueden recorrer para respetar sus relaciones. Usa «Revisar y reprogramar».', 'info');
    else if (datos.modo === 'apagado' && r.relaciones > 0) pintarAviso('El modo está apagado: tus relaciones se guardan pero no se calcula la ruta crítica. Activa «Informativo» para verla.', 'info');
    else pintarAviso('', 'info');
  }

  // ---------- encabezado: modos y resumen ----------
  function pintarEncabezado() {
    document.querySelectorAll('.dep-modo').forEach(b => { const on = b.dataset.modo === datos.modo; b.classList.toggle('activo', on); b.setAttribute('aria-checked', on); });
    const r = datos.resumen, dif = r.finProgramado && r.finCalculado ? dn(r.finCalculado) - dn(r.finProgramado) : null;
    $('dep-resumen').innerHTML =
      chip('Relaciones', r.relaciones) + chip('En ruta crítica', datos.modo === 'apagado' ? '—' : r.criticas, r.criticas ? 'crit' : '') +
      chip(datos.modo === 'apagado' ? 'Fin del programa' : 'Fin actual (actividades enlazadas)', fmt(r.finProgramado)) + chip('Fin calculado', r.finCalculado ? fmt(r.finCalculado) + (dif ? ' (' + (dif > 0 ? '+' : '') + dif + ' d)' : '') : '—', dif > 0 ? 'warn' : '');
    const rep = $('dep-reprogramar'), des = $('dep-deshacer');
    if (rep) { rep.hidden = !(datos.modo === 'automatico' && r.pendientes > 0); }
    if (des) { des.hidden = !(datos.modo === 'automatico' && datos.ultimaAplicacion); }
    pintarAvisoFijo();
  }
  const chip = (t, v, c = '') => '<div class="dep-chip ' + c + '"><span>' + esc(t) + '</span><strong>' + esc(v) + '</strong></div>';

  // ---------- filtros ----------
  function filtradas() {
    const q = S.q.trim().toLowerCase();
    return datos.actividades.filter(a => (!S.partida || String(a.partida_id) === S.partida) && (!S.solo || a.enRed || datos.relaciones.some(r => r.pred === a.id || r.suc === a.id) || a.id === S.sel) && (!q || (a.codigo + ' ' + a.nombre).toLowerCase().includes(q)));
  }
  function pintarPartidas() {
    const sel = $('dep-partida'), vistas = new Map();
    datos.actividades.forEach(a => vistas.set(String(a.partida_id), a.partida));
    sel.innerHTML = '<option value="">Todas</option>' + [...vistas].map(([id, n]) => '<option value="' + id + '"' + (S.partida === id ? ' selected' : '') + '>' + esc(n) + '</option>').join('');
  }

  // ---------- diagrama ----------
  function pintar() {
    pintarEncabezado();
    LBL = medidaLbl();
    $('dep-zoom-pct').textContent = Math.round(S.ppd / PPD_BASE * 100) + '%';
    const lista = filtradas();
    const filas = []; let ult = null;
    const acts = lista.filter(a => a.tipo !== 'subactividad');
    const subs = lista.filter(a => a.tipo === 'subactividad');
    acts.forEach(a => {
      if (a.partida_id !== ult) { filas.push({ g: a.partida }); ult = a.partida_id; }
      filas.push({ a });
      subs.filter(s => s.padre === a.id).forEach(s => filas.push({ a: s, sub: true }));
    });
    // Si el filtro ocultó a la actividad pero dejó una subactividad visible, se pinta igual (su código da el contexto)
    subs.filter(s => !acts.some(a => a.id === s.padre)).forEach(s => {
      if (s.partida_id !== ult) { filas.push({ g: s.partida }); ult = s.partida_id; }
      filas.push({ a: s, sub: true });
    });
    let y = 0; const pos = {};
    filas.forEach(f => { f.y = y; y += f.g ? GRP : ROW; if (f.a) pos[f.a.id] = f; });
    const alto = y + 10;
    const fechas = lista.flatMap(a => [a.inicio, a.fin, a.es, a.ef].filter(Boolean));
    const ejeSvg = $('dep-eje-svg'), cabEje = $('dep-eje-cab');
    if (!fechas.length) {
      $('dep-labels').innerHTML = '';
      $('dep-svg').innerHTML = ''; $('dep-svg').setAttribute('width', 10); $('dep-svg').setAttribute('height', 10);
      if (ejeSvg) { ejeSvg.innerHTML = ''; ejeSvg.setAttribute('width', 10); ejeSvg.setAttribute('height', HEAD); }
      pintarPanel(); pintarLista(); sincronizarEje(); return;
    }
    const d0 = Math.min(...fechas.map(dn)) - 7, d1 = Math.max(...fechas.map(dn)) + 10, ppd = S.ppd, ancho = (d1 - d0 + 1) * ppd + 20;
    const X = s => (dn(s) - d0) * ppd, hoy = new Date().toISOString().slice(0, 10);

    const cadena = cadenaDe(S.sel);
    $('dep-labels').style.width = LBL + 'px';
    if (cabEje) cabEje.style.width = LBL + 'px';
    $('dep-labels').innerHTML = filas.map(f => f.g
      ? '<div class="dep-lab-grp" style="height:' + GRP + 'px">' + esc(f.g) + '</div>'
      : '<div class="dep-lab' + (f.sub ? ' dep-lab-sub' : '') + (f.a.id === S.sel ? ' sel' : '') + (cadena.has(String(f.a.id)) && f.a.id !== S.sel ? ' encadenada' : '') + (f.a.id === S.origen ? ' origen' : '') + '" style="height:' + ROW + 'px" data-id="' + f.a.id + '" title="' + esc(f.a.codigo + ' · ' + f.a.nombre) + '"><b>' + esc(f.a.codigo) + '</b> ' + esc(f.a.nombre) + (f.a.critica ? ' <i class="dep-pt crit"></i>' : '') + '</div>').join('');

    let s = '', eje = '';
    // rejilla en el cuerpo y textos de fechas en el encabezado fijo
    const meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    for (let d = d0; d <= d1; d++) {
      const dt = new Date(d * 864e5), x = (d - d0) * ppd;
      if (dt.getUTCDay() === 1) {
        s += '<line class="dep-grid" x1="' + x + '" y1="0" x2="' + x + '" y2="' + alto + '"/>';
        if (ppd >= 4) eje += '<text class="dep-eje" x="' + (x + 2) + '" y="' + (HEAD - 2) + '">' + dt.getUTCDate() + '</text>';
      }
      if (dt.getUTCDate() === 1) {
        s += '<line class="dep-grid dep-mes" x1="' + x + '" y1="0" x2="' + x + '" y2="' + alto + '"/>';
        eje += '<text class="dep-eje dep-eje-mes" x="' + (x + 3) + '" y="14">' + meses[dt.getUTCMonth()] + ' ' + String(dt.getUTCFullYear()).slice(2) + '</text>';
      }
    }
    if (hoy >= '2000') {
      s += '<line class="dep-hoy" x1="' + X(hoy) + '" y1="0" x2="' + X(hoy) + '" y2="' + alto + '"/>';
      eje += '<line class="dep-hoy" x1="' + X(hoy) + '" y1="0" x2="' + X(hoy) + '" y2="' + HEAD + '"/>';
    }
    if (ejeSvg) { ejeSvg.setAttribute('width', ancho); ejeSvg.setAttribute('height', HEAD); ejeSvg.innerHTML = eje; }
    filas.forEach(f => { if (f.g) s += '<rect class="dep-fgrp" x="0" y="' + f.y + '" width="' + ancho + '" height="' + GRP + '"/>'; });

    // flechas (se acumulan y se pintan al final, encima de las barras)
    let flechas = '';
    datos.relaciones.forEach(r => {
      const p = pos[r.pred], q = pos[r.suc]; if (!p || !q) return;
      const A = p.a, B = q.a, y1 = p.y + ROW / 2, y2 = q.y + ROW / 2;
      const salidaFin = r.tipo === 'FS' || r.tipo === 'FF', entraInicio = r.tipo === 'FS' || r.tipo === 'SS';
      const x1 = salidaFin ? X(A.fin) + ppd : X(A.inicio), x2 = entraInicio ? X(B.inicio) : X(B.fin) + ppd;
      const d1_ = salidaFin ? 1 : -1, d2_ = entraInicio ? 1 : -1, ym = y1 < y2 ? y1 + ROW / 2 : y1 - ROW / 2;
      const stub = 11;
      const pts = [[x1, y1], [x1 + d1_ * stub, y1], [x1 + d1_ * stub, ym], [x2 - d2_ * stub, ym], [x2 - d2_ * stub, y2], [x2, y2]];
      const crit = A.critica && B.critica && datos.modo !== 'apagado';
      const relSel = S.sel != null && cadena.has(String(r.pred)) && cadena.has(String(r.suc));
      const cls = 'dep-flecha' + (crit ? ' crit' : '') + (relSel ? ' rel' : '') + (r.id === S.selDep ? ' sel' : '') + (datos.modo === 'apagado' ? ' apag' : '');
      const pc = 'dep-punta' + (crit ? ' crit' : '') + (relSel ? ' rel' : '') + (r.id === S.selDep ? ' sel' : '') + (datos.modo === 'apagado' ? ' apag' : '');
      const xtxt = (pts[1][0] + pts[3][0]) / 2;
      flechas += '<path class="' + cls + '" data-dep="' + r.id + '" d="M' + pts.map(p_ => p_.join(',')).join(' L') + '"/>' +
        '<path class="dep-hit" data-dep="' + r.id + '" d="M' + pts.map(p_ => p_.join(',')).join(' L') + '"/>' +
        '<path class="' + pc + '" d="M' + x2 + ',' + y2 + ' l' + (-d2_ * 8) + ',-4.5 l0,9 z"/>' +
        '<text class="dep-flecha-txt' + (crit ? ' crit' : '') + '" x="' + xtxt + '" y="' + (ym - 4) + '">' + esc(etiquetaRel(r)) + '</text>';
    });

    // barras
    lista.forEach(a => {
      const f = pos[a.id], x1 = X(a.inicio), x2 = X(a.fin) + ppd, y_ = f.y + 6, h = ROW - 12;
      const color = a.critica && datos.modo !== 'apagado' ? '#dc2626' : (a.color || '#3b82f6');
      const cls = 'dep-barra-g' + (a.tipo === 'subactividad' ? ' dep-barra-sub' : '') + (a.id === S.sel ? ' sel' : '') + (cadena.has(String(a.id)) && a.id !== S.sel ? ' encadenada' : '') + (a.id === S.origen ? ' origen' : '');
      s += '<g class="' + cls + '" data-id="' + a.id + '">';
      if (datos.modo !== 'apagado' && a.es && a.es !== a.inicio) s += '<rect class="dep-fantasma" x="' + X(a.es) + '" y="' + (y_ - 2) + '" width="' + Math.max(ppd, (dn(a.ef) - dn(a.es) + 1) * ppd) + '" height="' + (h + 4) + '" rx="3"/>';
      if (a.hito) s += '<path class="dep-hito" d="M' + x1 + ',' + (y_ - 1) + ' l' + (h / 2 + 1) + ',' + (h / 2 + 1) + ' l' + (-(h / 2 + 1)) + ',' + (h / 2 + 1) + ' l' + (-(h / 2 + 1)) + ',' + (-(h / 2 + 1)) + ' z" fill="' + color + '"/>';
      else {
        s += '<rect class="dep-barra" x="' + x1 + '" y="' + y_ + '" width="' + Math.max(3, x2 - x1) + '" height="' + h + '" rx="3" fill="' + color + '"/>';
        if (a.progreso > 0) s += '<rect class="dep-prog" x="' + x1 + '" y="' + (y_ + h - 4) + '" width="' + Math.max(0, (x2 - x1) * a.progreso / 100) + '" height="4" rx="2"/>';
        if (D.puedeEditar) s += '<circle class="dep-asa" cx="' + x2 + '" cy="' + (y_ + h / 2) + '" r="5.5" data-id="' + a.id + '"/>';
      }
      if (a.fija) s += '<text class="dep-pin" x="' + (x1 - 4) + '" y="' + (y_ + h - 2) + '" text-anchor="end">📌</text>';
      s += '</g>';
    });
    // Las flechas van encima de las barras para que la relación siempre se lea (antes quedaban tapadas)
    s += flechas;
    s += '<line id="dep-arrastre" class="dep-arrastre" x1="0" y1="0" x2="0" y2="0" hidden/>';
    const svg = $('dep-svg'); svg.setAttribute('width', ancho); svg.setAttribute('height', alto); svg.innerHTML = s;
    pintarPanel();
    pintarLista();
    sincronizarEje();
  }

  // ---------- lista de relaciones (predecesora → sucesora · tipo · estado) ----------
  function pintarLista() {
    const cont = $('dep-lista'); if (!cont) return;
    if (!datos.relaciones.length) {
      cont.innerHTML = '<p class="text-muted text-sm">Todavía no hay relaciones guardadas. Crea una con el botón «Enlazar» o arrastrando el círculo del final de una barra hasta otra barra.</p>';
      return;
    }
    const filas = datos.relaciones.map(r => {
      const A = act(r.pred), B = act(r.suc); if (!A || !B) return '';
      const crit = A.critica && B.critica && datos.modo !== 'apagado';
      const est = [];
      if (crit) est.push('<span class="dep-et crit">Ruta crítica</span>');
      if (!est.length) est.push('<span class="text-muted text-sm">OK</span>');
      return '<tr class="dep-lista-fila' + (r.id === S.selDep ? ' sel' : '') + '" data-dep="' + esc(r.id) + '">' +
        '<td><b>' + esc(A.codigo) + '</b> ' + esc(A.nombre) + '</td>' +
        '<td class="dep-lista-flecha"><i class="fa-solid fa-arrow-right"></i></td>' +
        '<td><b>' + esc(B.codigo) + '</b> ' + esc(B.nombre) + '</td>' +
        '<td><span class="mono">' + esc(etiquetaRel(r)) + '</span></td>' +
        '<td><div class="dep-lista-personas">' + est.join('') + '</div></td></tr>';
    }).join('');
    cont.innerHTML = '<h4><i class="fa-solid fa-diagram-project"></i> Relaciones (' + datos.relaciones.length + ')</h4>' +
      '<div class="tabla-wrapper"><table class="tabla"><thead><tr><th>Predecesora (debe cumplirse antes)</th><th></th><th>Sucesora (depende de la anterior)</th><th>Tipo</th><th>Estado</th></tr></thead><tbody>' + filas + '</tbody></table></div>';
  }

  // ---------- mover fechas de una actividad/subactividad (misma API de la Línea de tiempo) ----------
  async function moverNodo(id, ini, fin) {
    const fd = new FormData();
    fd.append('proyecto', D.proyecto);
    const sid = String(id);
    if (sid[0] === 's') fd.append('subactividad_id', sid.slice(1));
    else fd.append('actividad_id', sid);
    fd.append('fecha_inicio', ini); fd.append('fecha_fin', fin);
    try {
      const r = await fetch('/api/lineatiempo/fechas', { method: 'POST', body: fd, credentials: 'same-origin' });
      const d = await r.json();
      if (!d || !d.success) { aviso((d && d.error) || 'No se pudo mover la actividad', 'error'); pintar(); return null; }
      const q = await fetch('/api/dependencias/datos?proyecto=' + encodeURIComponent(D.proyecto), { credentials: 'same-origin' });
      const j = await q.json();
      if (j && j.success && j.datos) datos = j.datos;
      aviso('Fechas guardadas' + (d.dependientes_movidas > 0
        ? ': <strong>' + d.dependientes_movidas + '</strong> actividad(es) dependiente(s) se recorrieron.'
        : '.'), 'ok');
      pintar(); pintarPartidas();
      return d;
    } catch (_) {
      aviso('Error de conexión', 'error');
      pintar();
      return null;
    }
  }

  // ---------- zoom ----------
  const PPD_MIN = 0.4, PPD_MAX = 40, PPD_BASE = 5;
  function zoom(nuevo, ancla) {   // ancla: px dentro del visor que deben quedar fijos (por defecto, el centro)
    autoVista = false; LBL = medidaLbl();
    const sc = $('dep-scroll'), vis = sc.clientWidth - LBL, ref = ancla == null ? LBL + vis / 2 : ancla;
    const dia = (sc.scrollLeft + ref - LBL) / S.ppd;       // día (relativo al origen) bajo el ancla
    S.ppd = Math.min(PPD_MAX, Math.max(PPD_MIN, nuevo)); pintar();
    sc.scrollLeft = Math.max(0, dia * S.ppd - (ref - LBL));
    sincronizarEje();
  }
  function ajustar() {
    autoVista = false; LBL = medidaLbl();
    const lista = filtradas(), fechas = lista.flatMap(a => [a.inicio, a.fin, a.es, a.ef].filter(Boolean)); if (!fechas.length) return;
    const dias = Math.max(...fechas.map(dn)) - Math.min(...fechas.map(dn)) + 18, vis = $('dep-scroll').clientWidth - LBL - 30;
    S.ppd = Math.min(PPD_MAX, Math.max(PPD_MIN, vis / dias)); pintar(); $('dep-scroll').scrollLeft = 0;
    sincronizarEje();
  }
  // En el teléfono el diagrama se abre legible (nunca por debajo de ~3 px/día, ~80 días visibles)
  // y centrado en hoy, en vez de mostrar el primer día con las etiquetas ocupando media pantalla.
  function vistaInicial() {
    if (!esMovil()) { pintar(); return; }
    const lista = filtradas(), fechas = lista.flatMap(a => [a.inicio, a.fin, a.es, a.ef].filter(Boolean));
    if (!fechas.length) { pintar(); return; }
    const sc = $('dep-scroll'); LBL = medidaLbl();
    const dias = fechas.map(dn), d0 = Math.min(...dias) - 7;
    const vis = Math.max(80, sc.clientWidth - LBL - 20), rango = Math.max(...dias) - Math.min(...dias) + 18;
    S.ppd = Math.max(3, Math.min(PPD_BASE, vis / rango));
    pintar();
    const hoy = dn(new Date().toISOString().slice(0, 10)), centro = hoy >= Math.min(...dias) && hoy <= Math.max(...dias) ? hoy : Math.min(...dias);
    sc.scrollLeft = Math.max(0, (centro - d0) * S.ppd - vis * 0.25);
    sincronizarEje();
  }

  // ---------- selección y enlace ----------
  function avisoEnlazar() {
    aviso('Modo enlazar: haz clic en la actividad predecesora y luego en la sucesora (Esc para salir).', 'info', true);
  }
  function elegir(id) {
    if (S.enlazar && D.puedeEditar) {
      if (S.origen == null) {
        S.origen = id; pintar();
        aviso('Predecesora: <strong>' + esc(act(id).codigo) + '</strong>. Ahora haz clic en la actividad sucesora (Esc cancela).', 'info', true);
        return;
      }
      if (S.origen === id) { S.origen = null; pintar(); avisoEnlazar(); return; }
      const o = S.origen; S.origen = null; crear(o, id); return;
    }
    S.sel = id; S.selDep = null; pintar();
    const fila = document.querySelector('.dep-lab[data-id="' + id + '"]'); if (fila) fila.scrollIntoView({ block: 'nearest' });
    // En el teléfono el panel queda debajo del diagrama: sin esto el toque parece no hacer nada
    if (esMovil()) setTimeout(() => $('dep-panel').scrollIntoView({ behavior: 'smooth', block: 'nearest' }), 60);
  }
  async function crear(pred, suc, tipo = 'FS', retraso = 0) {
    const d = await api('guardar', { pred, suc, tipo, retraso }); if (!d) { pintar(); return; }
    S.sel = suc; const r = datos.relaciones.find(x => x.pred === pred && x.suc === suc); S.selDep = r ? r.id : null;
    aviso('Relación creada: <strong>' + esc(act(pred).codigo) + '</strong> → <strong>' + esc(act(suc).codigo) + '</strong>. Ajusta el tipo y el retraso en el panel.', 'ok');
    pintar(); pintarPartidas();
  }
  function alternarEnlazar(v) {
    S.enlazar = v === undefined ? !S.enlazar : v; S.origen = null;
    $('dep-enlazar') && $('dep-enlazar').classList.toggle('activo', S.enlazar);
    $('dep-scroll').classList.toggle('enlazando', S.enlazar);
    limpiarAviso();
    pintar();
    if (S.enlazar) avisoEnlazar();
  }

  // ---------- panel de la actividad ----------
  function filaRel(r, lado) {   // lado: 'pred' (esta es sucesora) o 'suc'
    const otra = act(lado === 'pred' ? r.pred : r.suc); if (!otra) return '';
    return '<div class="dep-rel' + (r.id === S.selDep ? ' sel' : '') + '" data-dep="' + r.id + '">' +
      '<a href="#" class="dep-ir" data-id="' + otra.id + '"><b>' + esc(otra.codigo) + '</b> ' + esc(otra.nombre) + '</a>' +
      '<div class="dep-rel-ctl"><select data-campo="tipo" aria-label="Tipo de relación"' + (D.puedeEditar ? '' : ' disabled') + '>' + Object.entries(TIPOS).map(([k, v]) => '<option value="' + k + '"' + (r.tipo === k ? ' selected' : '') + '>' + k + ' · ' + v + '</option>').join('') + '</select>' +
      '<label title="Días hábiles de espera (negativo = la sucesora empieza antes de que termine la predecesora, conservando el traslape actual)"><input type="number" data-campo="retraso" value="' + r.retraso + '" min="-365" max="365"' + (D.puedeEditar ? '' : ' disabled') + '> d</label>' +
      (D.puedeEditar ? '<button type="button" class="btn btn-sm btn-ghost dep-del" title="Quitar la relación" aria-label="Quitar"><i class="fa-solid fa-xmark"></i></button>' : '') + '</div></div>';
  }
  function pintarPanel() {
    const p = $('dep-panel'), a = S.sel != null ? act(S.sel) : null;
    if (!a) { p.innerHTML = '<div class="dep-vacio"><i class="fa-solid fa-arrow-pointer"></i><strong>Elige una actividad</strong><p>Haz clic en una barra para ver y editar sus predecesoras y sucesoras.</p></div>'; return; }
    const preds = datos.relaciones.filter(r => r.suc === a.id), sucs = datos.relaciones.filter(r => r.pred === a.id);
    const opciones = quitar => '<option value="">— Elegir actividad —</option>' + datos.actividades.filter(x => x.id !== a.id && !quitar.includes(x.id)).map(x => '<option value="' + x.id + '">' + esc(x.codigo + ' · ' + x.nombre) + '</option>').join('');
    const calc = datos.modo === 'apagado' ? '' :
      '<p class="dep-datos">' + (a.holgura != null ? 'Holgura: <strong>' + a.holgura + ' día(s) hábil(es)</strong>' : 'Sin relaciones: no entra al cálculo') + (a.critica ? ' · <span class="dep-et crit" title="Holgura 0 o negativa: forma parte de la ruta crítica; no es un error">Ruta crítica</span>' : '') +
      (a.es && a.es !== a.inicio ? '<br>Fecha calculada: <strong>' + fmt(a.es) + ' – ' + fmt(a.ef) + '</strong> (+' + a.empuje + ' d)' : '') + '</p>' +
      (a.holgura != null && a.holgura < 0
        ? '<p class="dep-holgura-neg" role="status"><i class="fa-solid fa-triangle-exclamation"></i> Holgura negativa: las fechas no alcanzan para la duración con el calendario del proyecto. Revisa la duración o la fecha fin en el Programa; la relación no es el problema.</p>'
        : '');
    const finFijo = a.hito || a.con_sub > 0;
    const fechasForm = D.puedeEditar
      ? '<div class="dep-fechas">' +
        '<label>Inicio<input type="date" id="dep-ini" value="' + esc(a.inicio) + '"></label>' +
        '<label>Fin<input type="date" id="dep-fin" value="' + esc(a.fin) + '"' + (finFijo ? ' disabled title="' + (a.hito ? 'Un hito solo tiene fecha de inicio' : 'El fin se calcula de las subactividades') + '"' : '') + '></label>' +
        '<button type="button" class="btn btn-sm btn-primary" id="dep-guardar-fechas"><i class="fa-solid fa-floppy-disk"></i> Guardar fechas</button>' +
        (a.con_sub > 0 ? '<small class="text-muted text-sm">Al mover el inicio se desplazan sus subactividades; arrastra la barra o cambia el inicio.</small>' : '') +
        '</div>'
      : '';
    p.innerHTML = '<h3>' + esc(a.codigo) + ' · ' + esc(a.nombre) + '</h3><p class="text-muted text-sm">' + (a.tipo === 'subactividad' ? 'Subactividad de ' + esc((act(a.padre) || {}).codigo || '') + ' · ' : '') + esc(a.partida) + '</p>' +
      '<p class="dep-datos mono">' + fmt(a.inicio) + ' – ' + fmt(a.fin) + ' · ' + (a.hito ? 'hito' : a.dur + ' día(s)') + ' · ' + a.progreso + ' %</p>' + calc + fechasForm +
      (D.puedeEditar ? '<label class="campo-check" title="El modo automático no mueve esta actividad; solo se avisa si choca con sus predecesoras"><input type="checkbox" id="dep-fija"' + (a.fija ? ' checked' : '') + '> 📌 Fecha fija</label>' : '') +
      '<h4>Predecesoras <small class="text-muted">(deben cumplirse antes)</small></h4>' + (preds.map(r => filaRel(r, 'pred')).join('') || '<p class="text-muted text-sm">Ninguna.</p>') +
      (D.puedeEditar ? '<div class="dep-agregar"><select id="dep-add-pred">' + opciones(preds.map(r => r.pred)) + '</select><button type="button" class="btn btn-sm btn-primary" id="dep-add-pred-b">Agregar</button></div>' : '') +
      '<h4>Sucesoras <small class="text-muted">(dependen de esta)</small></h4>' + (sucs.map(r => filaRel(r, 'suc')).join('') || '<p class="text-muted text-sm">Ninguna.</p>') +
      (D.puedeEditar ? '<div class="dep-agregar"><select id="dep-add-suc">' + opciones(sucs.map(r => r.suc)) + '</select><button type="button" class="btn btn-sm btn-primary" id="dep-add-suc-b">Agregar</button></div>' : '');
  }

  // ---------- eventos ----------
  function enlazar() {
    document.querySelectorAll('.dep-modo').forEach(b => b.addEventListener('click', async () => {
      if (b.dataset.modo === datos.modo) return;
      if (b.dataset.modo === 'automatico' && !(await window.confirmarModal({ titulo: '¿Activar el modo automático?', mensaje: 'Podrá reprogramar actividades para respetar las relaciones. Siempre verás una vista previa antes de aplicar y podrás deshacer la última reprogramación.', aceptar: 'Activar', iconoBoton: 'fa-wand-magic-sparkles', tipo: 'aviso' }))) return;
      const d = await api('modo', { modo: b.dataset.modo }); if (d) { pintar(); aviso('Modo «' + b.querySelector('strong').textContent + '» activado.', 'ok'); }
    }));
    $('dep-partida').addEventListener('change', e => { S.partida = e.target.value; pintar(); });
    $('dep-solo').addEventListener('change', e => { S.solo = e.target.checked; pintar(); });
    $('dep-buscar').addEventListener('input', e => { S.q = e.target.value; pintar(); });
    $('dep-mas').addEventListener('click', () => zoom(S.ppd * 1.25));
    $('dep-menos').addEventListener('click', () => zoom(S.ppd / 1.25));
    $('dep-ajustar').addEventListener('click', ajustar);
    $('dep-scroll').addEventListener('wheel', e => {
      if (!e.ctrlKey && !e.metaKey) return;
      e.preventDefault(); const r = $('dep-scroll').getBoundingClientRect();
      zoom(S.ppd * (e.deltaY < 0 ? 1.15 : 1 / 1.15), e.clientX - r.left);
    }, { passive: false });
    // paneo: mantener presionada la rueda (botón central) y arrastrar
    const sc = $('dep-scroll'); let pan = null;
    sc.addEventListener('scroll', sincronizarEje, { passive: true });
    sc.addEventListener('mousedown', e => {
      if (e.button !== 1) return;
      e.preventDefault(); pan = { x: e.clientX, y: e.clientY, l: sc.scrollLeft, t: sc.scrollTop }; sc.classList.add('paneando');
    });
    window.addEventListener('mousemove', e => { if (pan) { sc.scrollLeft = pan.l - (e.clientX - pan.x); sc.scrollTop = pan.t - (e.clientY - pan.y); } });
    window.addEventListener('mouseup', e => { if (pan && e.button === 1) { pan = null; sc.classList.remove('paneando'); } });
    sc.addEventListener('auxclick', e => { if (e.button === 1) e.preventDefault(); });

    // Dos dedos: zoom del diagrama (el desplazamiento de un dedo ya lo hace el navegador)
    let pinza = null, pinzaRaf = null;
    sc.addEventListener('touchstart', e => {
      if (e.touches.length !== 2) return;
      const [a, b] = e.touches;
      pinza = { d: Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY), ppd: S.ppd, x: (a.clientX + b.clientX) / 2 };
    }, { passive: true });
    sc.addEventListener('touchmove', e => {
      if (!pinza || !pinza.d || e.touches.length !== 2) return;
      e.preventDefault();
      const [a, b] = e.touches, r = sc.getBoundingClientRect();
      const nuevo = pinza.ppd * (Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY) / pinza.d), ancla = pinza.x - r.left;
      if (pinzaRaf) return;   // un repintado por cuadro: el diagrama se rehace entero
      pinzaRaf = requestAnimationFrame(() => { pinzaRaf = null; zoom(nuevo, ancla); });
    }, { passive: false });
    sc.addEventListener('touchend', () => { pinza = null; }, { passive: true });
    sc.addEventListener('touchcancel', () => { pinza = null; }, { passive: true });

    // Girar el teléfono: se recalcula la columna de nombres y, si no se tocó el zoom, la vista
    let tResize = null;
    window.addEventListener('resize', () => {
      clearTimeout(tResize);
      tResize = setTimeout(() => { if (autoVista) vistaInicial(); else pintar(); }, 150);
    });

    if ($('dep-enlazar')) $('dep-enlazar').addEventListener('click', () => alternarEnlazar());
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && (S.enlazar || S.origen != null)) alternarEnlazar(false); });

    // Ver las relaciones como lista además del diagrama
    const btnLista = $('dep-ver-lista'), cajaLista = $('dep-lista');
    const pintarBotonLista = () => {
      if (!btnLista || !cajaLista) return;
      const on = !cajaLista.hidden;
      btnLista.setAttribute('aria-pressed', on ? 'true' : 'false');
      btnLista.innerHTML = on
        ? '<i class="fa-solid fa-diagram-project"></i> Ver diagrama'
        : '<i class="fa-solid fa-list"></i> Lista de relaciones';
    };
    if (btnLista && cajaLista) {
      btnLista.addEventListener('click', () => {
        cajaLista.hidden = !cajaLista.hidden;
        pintarBotonLista();
        if (!cajaLista.hidden) cajaLista.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      });
      pintarBotonLista();
      cajaLista.addEventListener('click', e => {
        const tr = e.target.closest('[data-dep]'); if (!tr) return;
        const r = datos.relaciones.find(x => String(x.id) === String(tr.dataset.dep)); if (!r) return;
        S.sel = r.suc; S.selDep = r.id; pintar();
      });
    }

    // clic en etiquetas y barras; arrastre desde el asa para enlazar o de la barra para mover fechas
    $('dep-labels').addEventListener('click', e => { const f = e.target.closest('.dep-lab'); if (f) elegir(f.dataset.id); });
    const svg = $('dep-svg');
    let arrastrando = null, moviendo = null, ultimoMov = 0;
    svg.addEventListener('click', e => {
      if (arrastrando) return;
      if (Date.now() - ultimoMov < 220) { e.preventDefault(); e.stopPropagation(); return; }
      const fl = e.target.closest('[data-dep]'); if (fl) { const r = datos.relaciones.find(x => String(x.id) === String(fl.dataset.dep)); if (r) { S.sel = r.suc; S.selDep = r.id; pintar(); } return; }
      const g = e.target.closest('.dep-barra-g'); if (g) elegir(g.dataset.id);
    });
    svg.addEventListener('mousedown', e => {
      if (e.button !== 0) return;
      const asa = e.target.closest('.dep-asa');
      if (asa && D.puedeEditar) {
        e.preventDefault(); arrastrando = { id: asa.dataset.id, x: +asa.getAttribute('cx'), y: +asa.getAttribute('cy') };
        const ln = $('dep-arrastre'); ln.hidden = false; ln.setAttribute('x1', arrastrando.x); ln.setAttribute('y1', arrastrando.y); ln.setAttribute('x2', arrastrando.x); ln.setAttribute('y2', arrastrando.y);
        return;
      }
      if (!D.puedeEditar || S.enlazar) return;
      const g = e.target.closest('.dep-barra-g'); if (!g) return;
      const a = act(g.dataset.id); if (!a) return;
      moviendo = { id: g.dataset.id, a, g, x0: e.clientX, movido: false, dx: 0 };
      e.preventDefault();
    });
    window.addEventListener('mousemove', e => {
      if (arrastrando) {
        const r = svg.getBoundingClientRect(), ln = $('dep-arrastre');
        ln.setAttribute('x2', e.clientX - r.left); ln.setAttribute('y2', e.clientY - r.top);
        return;
      }
      if (!moviendo) return;
      const dx = e.clientX - moviendo.x0;
      if (!moviendo.movido && Math.abs(dx) < 4) return;
      moviendo.movido = true; moviendo.dx = dx;
      svg.classList.add('dep-moviendo');
      moviendo.g.setAttribute('transform', 'translate(' + dx + ',0)');
    });
    window.addEventListener('mouseup', e => {
      if (arrastrando) {
        const o = arrastrando.id; const ln = $('dep-arrastre'); if (ln) ln.hidden = true;
        const el = document.elementFromPoint(e.clientX, e.clientY), g = el && el.closest && el.closest('.dep-barra-g, .dep-lab');
        arrastrando = null; setTimeout(() => { /* evita el clic posterior */ }, 0);
        const dest = g ? g.dataset.id : null;
        if (dest && dest !== o) crear(o, dest);
        return;
      }
      if (!moviendo) return;
      const m = moviendo; moviendo = null; svg.classList.remove('dep-moviendo');
      if (!m.movido) { m.g.removeAttribute('transform'); return; }
      ultimoMov = Date.now();
      const dias = Math.round(m.dx / S.ppd);
      if (!dias) { m.g.removeAttribute('transform'); return; }
      moverNodo(m.id, sumarDias(m.a.inicio, dias), sumarDias(m.a.fin, dias));
    });

    // panel
    const p = $('dep-panel');
    p.addEventListener('click', async e => {
      const ir = e.target.closest('.dep-ir'); if (ir) { e.preventDefault(); S.sel = ir.dataset.id; S.selDep = null; pintar(); return; }
      const del = e.target.closest('.dep-del'); if (del) { const id = del.closest('.dep-rel').dataset.dep; if (await api('eliminar', { id })) { S.selDep = null; pintar(); pintarPartidas(); aviso('Relación eliminada.', 'ok'); } return; }
      if (e.target.closest('#dep-guardar-fechas')) {
        const a = S.sel != null ? act(S.sel) : null; if (!a) return;
        const ini = $('dep-ini') ? $('dep-ini').value : '';
        const finEl = $('dep-fin');
        const fin = (finEl && !finEl.disabled) ? finEl.value : (a.hito ? ini : a.fin);
        if (!ini || !fin || fin < ini) { aviso('La fecha de fin no puede ser anterior a la de inicio.', 'warn'); return; }
        if (ini === a.inicio && ((finEl && finEl.disabled) || fin === a.fin)) { aviso('Las fechas no cambiaron.', 'info'); return; }
        moverNodo(a.id, ini, fin);
        return;
      }
      if (e.target.id === 'dep-add-pred-b') {
        const v = $('dep-add-pred').value;
        if (!v) { aviso('Elige la actividad predecesora en la lista antes de pulsar Agregar.', 'warn'); return; }
        crear(v, S.sel);
      }
      if (e.target.id === 'dep-add-suc-b') {
        const v = $('dep-add-suc').value;
        if (!v) { aviso('Elige la actividad sucesora en la lista antes de pulsar Agregar.', 'warn'); return; }
        crear(S.sel, v);
      }
      const rel = e.target.closest('.dep-rel'); if (rel && !e.target.closest('select,input,button,a')) { S.selDep = rel.dataset.dep; pintar(); }
    });
    p.addEventListener('change', async e => {
      if (e.target.id === 'dep-fija') { if (await api('fijar', { actividad_id: S.sel, fija: e.target.checked ? 1 : 0 })) pintar(); return; }
      const rel = e.target.closest('.dep-rel'); if (!rel) return;
      const r = datos.relaciones.find(x => String(x.id) === String(rel.dataset.dep)); if (!r) return;
      const tipo = rel.querySelector('[data-campo=tipo]').value, retraso = parseInt(rel.querySelector('[data-campo=retraso]').value, 10) || 0;
      S.selDep = r.id; if (await api('guardar', { pred: r.pred, suc: r.suc, tipo, retraso })) pintar();
    });

    // reprogramación
    if ($('dep-reprogramar')) $('dep-reprogramar').addEventListener('click', abrirPrevia);
    if ($('dep-deshacer')) $('dep-deshacer').addEventListener('click', async () => {
      if (!(await window.confirmarModal({ titulo: '¿Deshacer la última reprogramación?', mensaje: 'Las actividades que se movieron vuelven a sus fechas anteriores.', aceptar: 'Deshacer', iconoBoton: 'fa-rotate-left' }))) return;
      const d = await api('deshacer'); if (d) { aviso('Se restauraron ' + d.restauradas + ' actividad(es).', 'ok'); pintar(); }
    });
    const modal = $('dep-modal'); const cerrar = () => { modal.classList.remove('abierto'); modal.setAttribute('aria-hidden', 'true'); };
    $('dep-modal-no').addEventListener('click', cerrar); modal.addEventListener('click', e => { if (e.target === modal) cerrar(); });
    $('dep-modal-si').addEventListener('click', async () => {
      $('dep-modal-si').disabled = true; const d = await api('aplicar'); $('dep-modal-si').disabled = false; cerrar();
      if (d) { aviso('Se reprogramaron <strong>' + d.movidas + '</strong> actividad(es). Puedes deshacerlo con el botón «Deshacer la última reprogramación».', 'ok'); pintar(); }
    });
  }
  async function abrirPrevia() {
    const d = await api('previa'); if (!d) return;
    if (!d.cambios.length) { aviso('No hay nada que reprogramar.', 'ok'); return; }
    $('dep-modal-txt').textContent = 'Esto moverá ' + d.cambios.length + ' actividad(es) hacia adelante para respetar sus predecesoras. Las que tienen 📌 fecha fija no se tocan. Puedes deshacerlo después.';
    $('dep-modal-filas').innerHTML = d.cambios.map(c => '<tr><td><b>' + esc(c.codigo) + '</b> ' + esc(c.nombre) + '</td><td class="mono">' + fmt(c.inicio) + ' → <strong>' + fmt(c.nuevoInicio) + '</strong></td><td class="mono">' + fmt(c.fin) + ' → <strong>' + fmt(c.nuevoFin) + '</strong></td><td class="mono num">+' + c.dias + '</td></tr>').join('');
    const m = $('dep-modal'); m.classList.add('abierto'); m.setAttribute('aria-hidden', 'false');
  }

  pintarPartidas(); enlazar(); vistaInicial();
  window.__dep = { S, get datos() { return datos; }, pintar, crear, abrirPrevia };
})();
