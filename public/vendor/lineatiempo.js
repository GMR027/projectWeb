/* Línea de tiempo activa: Gantt diario de todos los meses del proyecto, con navegación por meses
   y barras arrastrables. Mover el cuerpo de la barra cambia inicio y fin juntos; las flechas ◀ ▶
   de los extremos cambian solo el inicio o solo el fin. La rueda del ratón sobre el diagrama
   amplía o reduce (anclada en el día del cursor). Al soltar se ajusta al día hábil más cercano
   y se guarda al instante (sin recargar) en /api/lineatiempo/fechas. */
(function () {
  'use strict';
  const LT = window.LT;
  if (!LT || !document.getElementById('lt-canvas')) return;
  const $ = id => document.getElementById(id);
  const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const dn = s => Math.round(Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10)) / 864e5);
  const fecha = n => new Date(n * 864e5).toISOString().slice(0, 10);
  const fmt = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) : '—';
  const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
  const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
  const DOW = ['', 'L', 'M', 'M', 'J', 'V', 'S', 'D'];
  const HEAD = 62, GRP = 28, ROW = 44;   // HEAD = banda de mes (22) + celdas de día (40)
  const PPD_MIN = 8, PPD_MAX = 120;
  let ppd = 30;
  const d0 = dn(LT.inicio), len = LT.dias.length;
  const idxDe = s => dn(s) - d0;
  const esHabil = i => !!(LT.dias[i] && LT.dias[i].habil);
  const act = id => LT.actividades.find(a => String(a.id) === String(id));
  const partidas = new Map(LT.partidas.map(p => [p.id, p]));
  let mesesIdx = [];   // [{i0, i1, etiqueta}] de la última pintada

  // ---------- historial de cambios (monitoreo) ----------
  let monitoreo = Object.assign({ disponible: false, activo: false, total_eventos: 0, capturas: 0 }, LT.monitoreo || {});
  const hist = { abierto: false, pagina: 1, paginas: 1, filtros: { motivo: '', usuario_id: '', desde: '', hasta: '', q: '' }, cargando: false, pendiente: false };
  let guardandoMov = false;
  const fmtFechaHora = s => {
    s = String(s || '');
    return s.length >= 16 ? s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(0, 4) + ' ' + s.slice(11, 16) : s;
  };
  const nuevoUuid = () => (window.crypto && crypto.randomUUID)
    ? crypto.randomUUID()
    : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
      const r = (Math.random() * 16) | 0, v = c === 'x' ? r : ((r & 0x3) | 0x8);
      return v.toString(16);
    });
  const deltaTxt = (desp, dur) => {
    const p = [];
    if (Number(desp)) p.push((Number(desp) > 0 ? '+' : '') + Number(desp) + ' d inicio');
    if (Number(dur)) p.push((Number(dur) > 0 ? '+' : '') + Number(dur) + ' d duración');
    return p.join(' · ');
  };
  function bloquearScroll() {
    const modal = $('lt-motivo-modal');
    document.body.classList.toggle('lt-modal-abierto', hist.abierto || !!(modal && modal.classList.contains('abierto')));
  }

  /** Índice de día hábil más cercano (por delante si hay empate) */
  function snap(i) {
    if (esHabil(i)) return i;
    for (let dif = 1; dif < len; dif++) {
      if (esHabil(i + dif)) return i + dif;
      if (esHabil(i - dif)) return i - dif;
    }
    return clamp(i, 0, len - 1);
  }

  /** Columnas [inicio, fin] de una actividad, recortadas al rango visible */
  function barraI(a) {
    let i0 = Math.max(0, idxDe(a.fecha_inicio)), i1 = Math.min(len - 1, idxDe(a.fecha_fin));
    if (i1 < i0) i1 = i0;
    return [i0, i1];
  }

  /** Meses consecutivos del rango: [{i0, i1, etiqueta}] */
  function agruparMeses() {
    const out = [];
    let i = 0;
    while (i < len) {
      const d = LT.dias[i];
      let j = i;
      while (j + 1 < len && LT.dias[j + 1].mes === d.mes && LT.dias[j + 1].anio === d.anio) j++;
      const anioPrev = i > 0 ? LT.dias[i - 1].anio : null;
      const etiqueta = MESES[d.mes - 1] + ((d.mes === 1 || i === 0 || anioPrev !== d.anio) ? ' ' + d.anio : '');
      out.push({ i0: i, i1: j, etiqueta });
      i = j + 1;
    }
    return out;
  }

  // ---------- avisos ----------
  let tAviso = null;
  function aviso(txt, tipo = 'ok') {
    const el = $('lt-aviso'); el.hidden = !txt; el.className = 'lt-aviso lt-aviso-' + tipo; el.innerHTML = txt;
    clearTimeout(tAviso); if (txt) tAviso = setTimeout(() => { el.hidden = true; }, 6000);
  }

  // ---------- pintado ----------
  /** Color de texto legible sobre el color de la partida: gana el de mayor contraste. */
  function rgbDe(hex) {
    const h = String(hex || '').replace('#', '');
    const n = h.length === 3 ? h.split('').map(c => c + c).join('') : h;
    if (!/^[0-9a-f]{6}$/i.test(n)) return [59, 130, 246];
    return [parseInt(n.slice(0, 2), 16), parseInt(n.slice(2, 4), 16), parseInt(n.slice(4, 6), 16)];
  }
  function lumDe(rgb) {
    const lin = v => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
    return 0.2126 * lin(rgb[0]) + 0.7152 * lin(rgb[1]) + 0.0722 * lin(rgb[2]);
  }
  function contraste(a, b) {
    const A = lumDe(a), B = lumDe(b);
    return (Math.max(A, B) + 0.05) / (Math.min(A, B) + 0.05);
  }
  /**
   * Fondo + tinta de la barra. Si ni el blanco ni la tinta oscura llegan a 4.5:1
   * (tonos medios como el índigo), el fondo se oscurece o aclara un poco hasta lograrlo.
   */
  function coloresBarra(hex) {
    const blanco = [255, 255, 255], oscuro = [15, 23, 42];
    let rgb = rgbDe(hex);
    const tinta = contraste(rgb, blanco) >= contraste(rgb, oscuro) ? blanco : oscuro;
    const hacia = tinta === blanco ? 0 : 255;   // blanco → fondo más oscuro; oscuro → fondo más claro
    for (let i = 0; i < 8 && contraste(rgb, tinta) < 4.6; i++) {
      rgb = rgb.map(v => Math.round(v + (hacia - v) * 0.08));
    }
    return {
      fondo: 'rgb(' + rgb.join(',') + ')',
      tinta: tinta === blanco ? '#ffffff' : '#0f172a',
      clara: tinta === oscuro,
    };
  }

  function barra(a, top, alto) {
    const p = partidas.get(a.partida_id) || {};
    const esSub = a.tipo === 'subactividad';
    const col = coloresBarra(p.color || '#3b82f6');
    const tinta = col.tinta;
    const [i0, i1] = barraI(a);
    const cls = 'lt-barra st-' + esc(a.status) + (esSub ? ' lt-sub' : '') + (a.hito ? ' lt-hito' : '') + (col.clara ? ' lt-barra-clara' : '') + (a.fecha_inicio < LT.inicio ? ' corta-ini' : '') + (a.fecha_fin > LT.fin ? ' corta-fin' : '');
    const titulo = (esSub ? 'Subactividad · ' : '') + a.codigo + ' — ' + a.nombre + ' | ' + fmt(a.fecha_inicio) + ' → ' + fmt(a.fecha_fin) + ' | ' + a.progreso + '%';
    const x0 = i0 * ppd, ancho = (i1 - i0 + 1) * ppd, x1 = x0 + ancho;
    const centro = LT.iconos ? alto - 15 : alto / 2;   // centro vertical de la barra (normal vs. fila con iconos)
    const manos = (LT.puedeEditar && !a.hito) ? '<span class="lt-mano lt-mano-l" title="Cambiar el inicio">◀</span>' + (a.con_sub ? '' : '<span class="lt-mano lt-mano-r" title="Cambiar el fin">▶</span>') : '';
    // El número de la actividad con sus días de duración, centrado en la barra (los hitos solo muestran el rombo)
    const texto = a.hito ? '' : '<span class="lt-barra-texto mono">' + esc(a.codigo) + ' (' + (Number(a.duracion_dias) || 0) + ' d)</span>';
    // Chips a la derecha de la barra, fuera de ella y legibles: estado (✕ roja = no iniciada, reloj amarillo =
    // en proceso, paloma verde = completada) y, a continuación, la restricción en rojo (si no cabe al borde, se meten)
    const estTam = 24, restTam = 26, holg = 5;
    const bloq = estTam + (a.restriccion ? holg + restTam : 0);
    let xDer = x1 + holg;
    if (xDer + bloq > LT.dias.length * ppd) xDer = Math.max(x0 + 2, LT.dias.length * ppd - bloq - holg);
    const estTit = a.status === 'completada' ? 'Completada' : a.status === 'en_proceso' ? 'En proceso' : 'No iniciada';
    const estSvg = a.status === 'completada'
      ? '<svg viewBox="0 0 16 16"><path d="M3 8.5l3.5 3.5L13 5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>'
      : a.status === 'en_proceso'
        ? '<svg viewBox="0 0 16 16"><circle cx="8" cy="8" r="5.8" fill="none" stroke="currentColor" stroke-width="2"/><path d="M8 4.4V8l2.6 1.7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>'
        : '<svg viewBox="0 0 16 16"><path d="M4.5 4.5l7 7m0-7l-7 7" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg>';
    const chipEst = '<span class="lt-chip-est st-' + esc(a.status) + '" title="' + estTit + '" style="left:' + xDer + 'px;top:' + (centro - estTam / 2) + 'px">' + estSvg + '</span>';
    const chipRest = a.restriccion
      ? '<span class="lt-chip-restr" data-id="' + a.id + '" style="left:' + (xDer + estTam + holg) + 'px;top:' + (centro - restTam / 2) + 'px"><svg viewBox="0 0 16 16"><path d="M8 2.4 14.6 13.6H1.4z" fill="#fff"/><rect x="7.2" y="6" width="1.6" height="4.4" rx=".8" fill="#ef4444"/><circle cx="8" cy="12.2" r="1" fill="#ef4444"/></svg></span>'
      : '';
    // Icono (casilla «Icono de actividad»): disco circular centrado sobre la barra
    const icono = (LT.iconos && a.icono)
      ? '<img class="lt-icono" src="' + esc(a.icono) + '" alt="" draggable="false" style="left:' + (x0 + ancho / 2 - 24) + 'px" onerror="this.remove()">'
      : '';
    return '<div class="lt-fila' + (esSub ? ' lt-fila-sub' : '') + '" style="top:' + top + 'px;height:' + alto + 'px">' +
      '<div class="' + cls + '" data-id="' + esc(String(a.id)) + '" style="left:' + x0 + 'px;width:' + ancho + 'px;background:' + col.fondo + ';color:' + tinta + '" title="' + esc(titulo) + '">' +
      '<span class="lt-barra-fill" style="width:' + (a.progreso || 0) + '%"></span>' + manos + texto + '</div>' + chipEst + chipRest + icono + '</div>';
  }

  function pintar() {
    if (pop && !pop.hidden) popOcultar();   // la burbuja de restricción no sobrevive a un repintado
    const sc = $('lt-scroll'), sl = sc.scrollLeft, st = sc.scrollTop;
    $('lt-canvas').style.width = (len * ppd + 20) + 'px';
    $('lt-canvas').classList.toggle('lt-ppd-chico', ppd < 22);
    $('lt-canvas').classList.toggle('lt-iconos', !!LT.iconos);

    if (!LT.actividades.length) {
      $('lt-labels').innerHTML = '<div class="lt-lab-cab" style="height:' + HEAD + 'px">Actividad / partida</div>';
      $('lt-canvas').style.height = (HEAD + 80) + 'px';
      $('lt-canvas').innerHTML = '<div class="lt-vacio">No hay actividades que cumplan los filtros. Cambia la partida, el estado o quita «Solo con restricción».</div>';
      mesesIdx = [];
      return;
    }

    // Eje: banda de meses + celdas de día; fondo con días no hábiles y línea de hoy
    mesesIdx = agruparMeses();
    let bandas = '';
    mesesIdx.forEach(m => {
      bandas += '<div class="lt-eje-mes" style="left:' + (m.i0 * ppd) + 'px;width:' + ((m.i1 - m.i0 + 1) * ppd) + 'px" title="' + esc(m.etiqueta) + '">' + esc(m.etiqueta) + '</div>';
    });
    let eje = '', fondo = '';
    LT.dias.forEach((d, i) => {
      const x = i * ppd;
      eje += '<div class="lt-eje-dia' + (d.habil ? '' : ' nohabil') + '" style="left:' + x + 'px;width:' + ppd + 'px" title="' + esc(d.fecha) + '"><b>' + d.nro + '</b><span>' + DOW[d.dow] + '</span></div>';
      if (!d.habil) fondo += '<div class="lt-nohabil" style="left:' + x + 'px;width:' + ppd + 'px"></div>';
    });
    const hoyIdx = idxDe(LT.hoy);
    if (hoyIdx >= 0 && hoyIdx < len) fondo += '<div class="lt-hoy" style="left:' + (hoyIdx * ppd + Math.round(ppd / 2)) + 'px"></div>';

    // Etiquetas + filas (agrupadas por partida); con icono la fila de actividad crece para que el disco quepa sobre la barra
    const filaAlto = LT.iconos ? 82 : ROW;   // el icono mide 48 px: la fila crece para que quepa sobre la barra
    const filaAltoSub = LT.iconos ? 70 : Math.max(36, ROW - 10);
    let labels = '<div class="lt-lab-cab" style="height:' + HEAD + 'px">Actividad / partida</div>', filas = '', y = HEAD;
    LT.partidas.forEach(p => {
      const acts = LT.actividades.filter(a => a.partida_id === p.id && a.tipo !== 'subactividad');
      const subsPartida = LT.actividades.filter(s => s.partida_id === p.id && s.tipo === 'subactividad');
      if (!acts.length && !subsPartida.length) return;
      labels += '<div class="lt-lab-grp" style="height:' + GRP + 'px"><i class="lt-chip" style="background:' + esc(p.color || '#3b82f6') + '"></i><span>' + esc(p.codigo) + ' · ' + esc(p.nombre) + '</span>' +
        (p.restricciones ? ' <span class="lt-warn" title="' + p.restricciones + ' actividad(es) con restricción">⚠</span>' : '') + '</div>';
      filas += '<div class="lt-grp" style="top:' + y + 'px;height:' + GRP + 'px"><i class="lt-chip" style="background:' + esc(p.color || '#3b82f6') + '"></i>' + esc(p.codigo) + ' · ' + esc(p.nombre) + '</div>';
      y += GRP;
      acts.forEach(a => {
        labels += '<div class="lt-lab" style="height:' + filaAlto + 'px" title="' + esc(a.codigo + ' — ' + a.nombre) + '"><span class="lt-lab-cod"><b>' + esc(a.codigo) + '</b><span class="lt-lab-dur">' + (Number(a.duracion_dias) || 0) + ' d</span></span><span class="lt-lab-nom">' + esc(a.nombre) +
          (a.restriccion ? ' <span class="lt-warn" title="' + esc((a.restriccion.texto || []).join(' | ')) + '">⚠</span>' : '') + '</span></div>';
        filas += barra(a, y, filaAlto);
        y += filaAlto;
        // Subactividades visibles de esta actividad, debajo y con sangría
        subsPartida.filter(s => s.actividad_id === a.id).forEach(s => {
          labels += '<div class="lt-lab lt-lab-sub" style="height:' + filaAltoSub + 'px" title="' + esc(s.codigo + ' — ' + s.nombre) + '"><span class="lt-lab-cod"><b>' + esc(s.codigo) + '</b><span class="lt-lab-dur">' + (Number(s.duracion_dias) || 0) + ' d</span></span><span class="lt-lab-nom">' + esc(s.nombre) +
            (s.restriccion ? ' <span class="lt-warn" title="' + esc((s.restriccion.texto || []).join(' | ')) + '">⚠</span>' : '') + '</span></div>';
          filas += barra(s, y, filaAltoSub);
          y += filaAltoSub;
        });
      });
      // Si el filtro ocultó a la actividad pero dejó visible una subactividad, se pinta igual (su código da el contexto)
      subsPartida.filter(s => !acts.some(a => a.id === s.actividad_id)).forEach(s => {
        labels += '<div class="lt-lab lt-lab-sub" style="height:' + filaAltoSub + 'px" title="' + esc(s.codigo + ' — ' + s.nombre) + '"><span class="lt-lab-cod"><b>' + esc(s.codigo) + '</b><span class="lt-lab-dur">' + (Number(s.duracion_dias) || 0) + ' d</span></span><span class="lt-lab-nom">' + esc(s.nombre) + '</span></div>';
        filas += barra(s, y, filaAltoSub);
        y += filaAltoSub;
      });
    });

    $('lt-labels').innerHTML = labels;
    // La altura explícita del lienzo (las filas son absolutas) es lo que permite que
    // la banda de fechas (.lt-eje) y la cabecera de etiquetas queden fijas al desplazar.
    $('lt-canvas').style.height = Math.max(y, HEAD) + 'px';
    $('lt-canvas').innerHTML = '<div class="lt-eje">' + bandas + eje + '</div>' + fondo + filas;
    sc.scrollLeft = sl; sc.scrollTop = st;
    actualizarNav();
  }

  // ---------- guardar ----------
  async function enviarFechas(a, ini, fin, extra, accionId) {
    const fd = new FormData();
    fd.append('proyecto', LT.proyecto);
    const id = String(a.id);
    if (id.startsWith('s')) fd.append('subactividad_id', id.slice(1));
    else fd.append('actividad_id', a.id);
    fd.append('fecha_inicio', ini); fd.append('fecha_fin', fin);
    // La Línea de tiempo siempre se identifica: si la grabación está activa en el servidor
    // (aunque esta pestaña aún no lo sepa) el guardado pide el motivo en lugar de saltarse el historial.
    fd.append('origen', 'lineatiempo');
    if (accionId) fd.append('accion_id', accionId);
    if (extra) {
      fd.append('motivo', extra.motivo || '');
      if (extra.nota) fd.append('nota', extra.nota);
    }
    try {
      const r = await fetch('/api/lineatiempo/fechas', { method: 'POST', body: fd, credentials: 'same-origin' });
      let d = null;
      try { d = await r.json(); } catch (_) { }
      return { status: r.status, data: d };
    } catch (_) {
      return { status: 0, data: null };
    }
  }

  function aplicarRespuestaGuardado(d, a) {
    a.fecha_inicio = d.fecha_inicio; a.fecha_fin = d.fecha_fin; a.duracion_dias = d.duracion_dias;
    // Una subactividad mueve el envolvente del padre; un padre con hijas las desplaza a todas (se actualizan abajo).
    if (a.tipo === 'subactividad' && d.actividad_fecha_inicio) {
      const padre = LT.actividades.find(x => x.tipo !== 'subactividad' && x.id === a.actividad_id);
      if (padre) { padre.fecha_inicio = d.actividad_fecha_inicio; padre.fecha_fin = d.actividad_fecha_fin; }
    }
    // Actividad con subactividades: el servidor devuelve las hijas ya desplazadas; se
    // actualizan en el mismo diagrama sin recargar (se conserva el desplazamiento).
    if (Array.isArray(d.subactividades)) {
      d.subactividades.forEach(s => {
        const hija = LT.actividades.find(x => String(x.id) === String(s.id));
        if (!hija) return;
        hija.fecha_inicio = s.fecha_inicio;
        hija.fecha_fin = s.fecha_fin;
        hija.duracion_dias = s.duracion_dias;
      });
    }
    // Todos los nodos que cambiaron en el servidor (la movida, sus hijas y las dependientes
    // recorridas en modo automático): se actualizan en el mismo diagrama sin recargar.
    if (Array.isArray(d.cambios)) {
      d.cambios.forEach(c => {
        const nodo = LT.actividades.find(x => String(x.id) === String(c.id));
        if (!nodo) return;
        nodo.fecha_inicio = c.fecha_inicio;
        nodo.fecha_fin = c.fecha_fin;
        nodo.duracion_dias = c.duracion_dias;
      });
    }
    if (d.monitoreo) {
      monitoreo = Object.assign({}, monitoreo, d.monitoreo);
      actualizarMonitoreoUI();
    }
    if (hist.abierto) recargarHistorial();
  }

  async function guardarMovimiento(a, ini, fin, orig) {
    guardandoMov = true;
    const mov = { a, ini, fin, orig, uuid: nuevoUuid() };
    a.fecha_inicio = ini; a.fecha_fin = fin;   // optimista: se pinta ya en su lugar
    pintar();
    try {
      let extra = null;
      if (monitoreo.activo) {
        const r = await pedirMotivo(mov);
        extra = { motivo: r.motivo, nota: r.nota || '' };
      }
      let res = await enviarFechas(a, ini, fin, extra, mov.uuid);
      // El servidor puede tener la grabación activa aunque esta pestaña aún no lo sepa
      if (res.status === 428 && res.data && res.data.requiere_motivo) {
        if (res.data.monitoreo) {
          monitoreo = Object.assign({}, monitoreo, res.data.monitoreo);
          actualizarMonitoreoUI();
        }
        const r = await pedirMotivo(mov);
        extra = { motivo: r.motivo, nota: r.nota || '' };
        res = await enviarFechas(a, ini, fin, extra, mov.uuid);
      }
      if (!res.data || !res.data.success) {
        a.fecha_inicio = orig.ini; a.fecha_fin = orig.fin;
        pintar();
        aviso(esc((res.data && res.data.error) || 'No se pudo guardar el cambio'), 'error');
        return;
      }
      aplicarRespuestaGuardado(res.data, a);
      if (res.data.dependientes_movidas > 0) {
        aviso('<strong>' + (res.data.dependientes_movidas | 0) + '</strong> actividad(es) dependiente(s) se reprogramaron con este movimiento (dependencias en modo automático).', 'ok');
      }
      pintar();
    } finally {
      guardandoMov = false;
    }
  }

  // ---------- arrastre y redimensionado ----------
  let drag = null, panear = null, tip = null;
  function tooltip() {
    if (!tip) { tip = document.createElement('div'); tip.className = 'lt-tooltip'; document.body.appendChild(tip); }
    return tip;
  }
  const ocultarTooltip = () => { if (tip) { tip.remove(); tip = null; } };

  const canvas = $('lt-canvas');
  canvas.addEventListener('pointerdown', e => {
    // Botón central (rueda) presionado: paneo del diagrama (funciona también en solo lectura)
    if (e.button === 1) {
      e.preventDefault();
      const sc = $('lt-scroll');
      panear = { x0: e.clientX, y0: e.clientY, sl: sc.scrollLeft, st: sc.scrollTop };
      canvas.classList.add('lt-paneo');
      try { canvas.setPointerCapture(e.pointerId); } catch (err) { }
      return;
    }
    if (!LT.puedeEditar || guardandoMov) return;
    const barraEl = e.target.closest('.lt-barra');
    if (!barraEl) return;
    const a = act(barraEl.dataset.id);
    if (!a || !a.fecha_inicio || !a.fecha_fin) return;
    // Un hito no se redimensiona: solo se mueve completo
    const modo = a.hito ? 'mover' : e.target.classList.contains('lt-mano-l') ? 'ini' : e.target.classList.contains('lt-mano-r') ? 'fin' : 'mover';
    const [i0, i1] = barraI(a);
    drag = { a, barra: barraEl, modo, x0: e.clientX, i0orig: i0, i1orig: i1, ini: a.fecha_inicio, fin: a.fecha_fin, movido: false, ni0: i0, ni1: i1 };
    barraEl.classList.add('lt-arrastre');
    try { barraEl.setPointerCapture(e.pointerId); } catch (err) { }
    e.preventDefault();
  });

  canvas.addEventListener('pointermove', e => {
    if (panear) {   // paneo con el botón central: mover el área visible sin cambiar el zoom
      const sc = $('lt-scroll');
      sc.scrollLeft = panear.sl - (e.clientX - panear.x0);
      sc.scrollTop = panear.st - (e.clientY - panear.y0);
      return;
    }
    if (!drag) return;
    const d = Math.round((e.clientX - drag.x0) / ppd);
    if (d !== 0) drag.movido = true;
    const span = drag.i1orig - drag.i0orig;
    let i0 = drag.i0orig, i1 = drag.i1orig;
    if (drag.modo === 'mover') {           // mover la barra entera conservando su largo
      i0 = clamp(snap(clamp(drag.i0orig + d, 0, len - 1 - span)), 0, len - 1 - span);
      i1 = i0 + span;
    } else if (drag.modo === 'ini') {      // flecha izquierda: cambiar solo el inicio
      i0 = clamp(snap(clamp(drag.i0orig + d, 0, drag.i1orig)), 0, drag.i1orig);
    } else {                               // flecha derecha: cambiar solo el fin
      i1 = clamp(snap(clamp(drag.i1orig + d, drag.i0orig, len - 1)), drag.i0orig, len - 1);
    }
    drag.ni0 = i0; drag.ni1 = i1;
    drag.barra.classList.toggle('lt-cambio', i0 !== drag.i0orig || i1 !== drag.i1orig);
    drag.barra.style.left = (i0 * ppd) + 'px';
    drag.barra.style.width = ((i1 - i0 + 1) * ppd) + 'px';
    const t = tooltip();
    t.textContent = fmt(fecha(d0 + i0)) + ' → ' + fmt(fecha(d0 + i1));
    t.style.left = e.clientX + 'px';
    t.style.top = (e.clientY + 18) + 'px';
  });

  function terminarDrag() {
    if (!drag) return;
    const d = drag; drag = null;
    d.barra.classList.remove('lt-arrastre', 'lt-cambio');
    ocultarTooltip();
    if (!d.movido || (d.ni0 === d.i0orig && d.ni1 === d.i1orig)) { pintar(); return; }   // nada que guardar: se restaura
    const ini = fecha(d0 + d.ni0), fin = fecha(d0 + d.ni1);
    guardarMovimiento(d.a, ini, fin, { ini: d.ini, fin: d.fin });
  }
  function terminarPan() {
    if (!panear) return;
    panear = null;
    canvas.classList.remove('lt-paneo');
  }
  canvas.addEventListener('pointerup', e => { terminarPan(); terminarDrag(); });
  canvas.addEventListener('pointercancel', e => { terminarPan(); terminarDrag(); });
  // El botón central no debe disparar el modo "desplazamiento automático" del navegador
  canvas.addEventListener('mousedown', e => { if (e.button === 1) e.preventDefault(); });
  canvas.addEventListener('auxclick', e => { if (e.button === 1) e.preventDefault(); });

  // ---------- zoom con la rueda del ratón (anclado en el día bajo el cursor) ----------
  canvas.addEventListener('wheel', e => {
    if (e.deltaX !== 0 && e.deltaY === 0) return;   // desplazamiento lateral normal (trackpad)
    e.preventDefault();
    const sc = $('lt-scroll'), labelsW = $('lt-labels').offsetWidth;
    const px = e.clientX - sc.getBoundingClientRect().left;   // cursor dentro del área visible
    const dia = (sc.scrollLeft + px - labelsW) / ppd;        // día bajo el cursor
    const nuevo = clamp(Math.round(ppd * (e.deltaY < 0 ? 1.14 : 1 / 1.14) * 10) / 10, PPD_MIN, PPD_MAX);
    if (nuevo === ppd) return;
    ppd = nuevo;
    pintar();
    sc.scrollLeft = Math.max(0, labelsW + dia * ppd - px);    // el mismo día queda bajo el cursor
  }, { passive: false });

  // ---------- navegación entre meses (sin recargar) ----------
  function mesDe(i) {
    for (let k = 0; k < mesesIdx.length; k++) if (i >= mesesIdx[k].i0 && i <= mesesIdx[k].i1) return k;
    return i < 0 ? 0 : Math.max(0, mesesIdx.length - 1);
  }
  function actualizarNav() {
    if (!mesesIdx.length) return;
    const k = mesDe(clamp(Math.round($('lt-scroll').scrollLeft / ppd), 0, len - 1));
    $('lt-prev').disabled = k <= 0;
    $('lt-next').disabled = k >= mesesIdx.length - 1;
    const h = idxDe(LT.hoy);
    $('lt-hoy').disabled = h < 0 || h >= len;
  }
  function irAMes(paso) {
    if (!mesesIdx.length) return;
    const k = mesDe(clamp(Math.round($('lt-scroll').scrollLeft / ppd), 0, len - 1));
    const destino = mesesIdx[clamp(k + paso, 0, mesesIdx.length - 1)];
    $('lt-scroll').scrollTo({ left: Math.max(0, destino.i0 * ppd), behavior: 'smooth' });
    setTimeout(actualizarNav, 420);
  }
  $('lt-prev').addEventListener('click', () => irAMes(-1));
  $('lt-next').addEventListener('click', () => irAMes(1));
  $('lt-hoy').addEventListener('click', () => {
    const h = idxDe(LT.hoy);
    if (h < 0 || h >= len) return;
    $('lt-scroll').scrollTo({ left: Math.max(0, (h - 3) * ppd), behavior: 'smooth' });
    setTimeout(actualizarNav, 420);
  });
  $('lt-scroll').addEventListener('scroll', actualizarNav, { passive: true });

  // ---------- burbuja de la restricción (flotante y con retardo, igual que las burbujas de ayuda) ----------
  let pop = null, popT = 0, popOc = 0, popChip = null, popAct = null;
  function popOcultar() {
    clearTimeout(popT); clearTimeout(popOc);
    if (pop) pop.hidden = true;
    if (popChip) { popChip.removeAttribute('aria-describedby'); popChip = null; }
    popAct = null;
  }
  function popOcultarPronto() { clearTimeout(popOc); popOc = setTimeout(popOcultar, 150); }   // gracia para llegar a la burbuja
  function popMostrar(chip) {
    const a = act(chip.dataset.id);
    if (!a || !a.restriccion || !document.body.contains(chip)) return;
    if (!pop) {
      pop = document.createElement('div');
      pop.className = 'burbuja-ayuda lt-restr-pop';
      pop.id = 'lt-restr-pop';
      pop.setAttribute('role', 'tooltip');
      pop.hidden = true;
      pop.addEventListener('mouseenter', () => clearTimeout(popOc));
      pop.addEventListener('mouseleave', popOcultarPronto);
      document.body.appendChild(pop);
    }
    const items = (a.restriccion.items || []);
    pop.innerHTML = items.length
      ? items.map(it => {
          const cab = esc([it.tipo, it.codigo].filter(Boolean).join(' · '));
          const btn = (LT.puedeEditar && it.id)
            ? '<button type="button" class="lt-pop-btn" data-res="' + (it.id | 0) + '"><i class="fa-solid fa-check"></i> Resolver</button>'
            : '';
          return '<div class="lt-pop-item">' + (cab ? '<span class="lt-pop-cab">' + cab + '</span>' : '') + '<p>' + esc(it.descripcion) + '</p>' + btn + '</div>';
        }).join('')
      : '<p>' + esc((a.restriccion.texto || []).join(' · ')) + '</p>';
    popAct = a; popChip = chip;
    pop.hidden = false;
    chip.setAttribute('aria-describedby', pop.id);
    // Cerca del chip: debajo si cabe; si no, arriba; siempre dentro de la ventana
    const r = chip.getBoundingClientRect(), w = pop.offsetWidth, h = pop.offsetHeight, m = 8;
    let x = clamp(r.left, m, Math.max(m, innerWidth - w - m));
    let y = r.bottom + m;
    if (y + h > innerHeight - m) y = r.top - h - m;
    pop.style.left = x + 'px';
    pop.style.top = Math.max(m, y) + 'px';
  }
  function popProgramar(chip) {
    clearTimeout(popT); clearTimeout(popOc);
    if (popChip === chip && pop && !pop.hidden) return;
    popT = setTimeout(() => popMostrar(chip), 650);
  }
  async function resolverRest(id) {
    const a = popAct;
    if (!a) return;
    if (!await window.confirmarModal({ titulo: '¿Resolver la restricción?', mensaje: 'Se marcará como resuelta en el programa y en la línea de tiempo.', aceptar: 'Resolver', icono: 'fa-circle-check', tono: 'info' })) return;
    const fd = new FormData();
    fd.append('proyecto', LT.proyecto); fd.append('id', id);
    fetch('/api/lineatiempo/resolver', { method: 'POST', body: fd })
      .then(r => r.json())
      .then(d => {
        if (!d.success) { aviso(d.error || 'No se pudo resolver la restricción', 'error'); return; }
        const quedan = ((a.restriccion && a.restriccion.items) || []).filter(x => x.id !== +id);
        if (quedan.length) {
          a.restriccion.items = quedan;
        } else {
          a.restriccion = null;
          const p = partidas.get(a.partida_id);
          if (p && +p.restricciones > 0) p.restricciones = +p.restricciones - 1;
          LT.conRestriccion = Math.max(0, (+LT.conRestriccion || 1) - 1);
          const cN = $('lt-cont-restr-n');
          if (cN) {
            cN.textContent = LT.conRestriccion;
            if (!LT.conRestriccion && $('lt-cont-restr')) $('lt-cont-restr').hidden = true;
          }
          if (LT.soloRestriccion) {   // con el filtro «Solo con restricción» activo, la actividad ya no corresponde
            LT.actividades = LT.actividades.filter(x => x.id !== a.id);
            LT.total = Math.max(0, (+LT.total || 1) - 1);
            const cT = $('lt-cont-total');
            if (cT) cT.textContent = LT.total;
          }
        }
        popOcultar();
        aviso('Restricción resuelta.', 'ok');
        pintar();
      })
      .catch(() => aviso('Error de conexión: la restricción no se pudo resolver.', 'error'));
  }

  // Retardo al pasar el cursor sobre la ⚠ (los chips de estado no capturan el puntero)
  document.addEventListener('mouseover', e => {
    if (e.pointerType === 'touch') return;
    const chip = e.target instanceof Element ? e.target.closest('.lt-chip-restr') : null;
    if (chip) popProgramar(chip);
  });
  document.addEventListener('mouseout', e => {
    const chip = e.target instanceof Element ? e.target.closest('.lt-chip-restr') : null;
    if (!chip || (e.relatedTarget && chip.contains(e.relatedTarget))) return;
    if (pop && e.relatedTarget instanceof Node && pop.contains(e.relatedTarget)) return;
    clearTimeout(popT);
    popOcultarPronto();
  });
  document.addEventListener('click', e => {
    const b = e.target instanceof Element ? e.target.closest('.lt-pop-btn') : null;
    if (b) { resolverRest(+b.dataset.res); return; }
    const sobre = e.target instanceof Element && (e.target.closest('.lt-restr-pop') || e.target.closest('.lt-chip-restr'));
    if (pop && !pop.hidden && !sobre) popOcultar();
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') popOcultar(); });
  addEventListener('scroll', () => { if (pop && !pop.hidden) popOcultar(); }, true);
  addEventListener('resize', () => { if (pop && !pop.hidden) popOcultar(); });

  // ---------- monitoreo: interruptor, modal de motivo y panel de historial ----------
  function actualizarMonitoreoUI() {
    const btn = $('lt-mon-btn'), txt = $('lt-mon-txt');
    if (btn) {
      btn.classList.toggle('is-on', !!monitoreo.activo);
      btn.setAttribute('aria-pressed', monitoreo.activo ? 'true' : 'false');
      if (txt) txt.textContent = monitoreo.activo ? 'Grabando cambios' : 'Grabar historial';
    }
    const n = $('lt-hist-n');
    if (n) {
      const tot = Number(monitoreo.total_eventos) || 0;
      n.textContent = tot;
      n.hidden = tot <= 0;
    }
    const est = $('lt-hist-estado');
    if (est) {
      const caps = Number(monitoreo.capturas) || 0;
      let texto = monitoreo.activo ? 'Grabando cambios' : (caps ? 'Grabación en pausa' : 'Sin grabación');
      if (monitoreo.activo && monitoreo.captura_resumen) {
        texto += ' · ' + (Number(monitoreo.captura_resumen.actividades) || 0) + ' act. / ' + (Number(monitoreo.captura_resumen.subactividades) || 0) + ' sub.';
      }
      est.textContent = texto;
    }
  }

  let movModal = null, resolverMotivo = null, guardandoMotivo = false;
  const modalMotivo = $('lt-motivo-modal');
  function motivoSeleccionado() {
    if (!modalMotivo) return '';
    const r = modalMotivo.querySelector('input[name="lt-motivo"]:checked');
    return r ? r.value : '';
  }
  function actualizarEtiquetaNota() {
    const lbl = $('lt-motivo-nota-lbl'), nota = $('lt-motivo-nota');
    if (!lbl || !nota) return;
    const esOtro = motivoSeleccionado() === 'otro';
    lbl.textContent = esOtro ? 'Describe el motivo (obligatorio)' : 'Detalle (opcional)';
    nota.placeholder = esOtro ? 'Escribe por qué se movió la actividad…' : 'Agrega una nota para el historial…';
  }
  function abrirModalMotivo(mov) {
    if (!modalMotivo) return Promise.resolve({ motivo: 'sin_motivo', nota: '' });
    return new Promise(resolve => {
      resolverMotivo = resolve;
      movModal = mov;
      guardandoMotivo = false;
      const a = mov.a;
      const actEl = $('lt-motivo-act'), fechasEl = $('lt-motivo-fechas');
      if (actEl) {
        const padre = a.tipo === 'subactividad' ? LT.actividades.find(x => x.tipo !== 'subactividad' && x.id === a.actividad_id) : null;
        actEl.innerHTML = '<b>' + esc(a.codigo) + '</b> ' + esc(a.nombre)
          + (a.tipo === 'subactividad' ? ' <span class="lt-motivo-tag">Subactividad' + (padre ? ' de ' + esc(padre.codigo) : '') + '</span>' : '');
      }
      if (fechasEl) fechasEl.textContent = 'Antes: ' + fmt(mov.orig.ini) + ' → ' + fmt(mov.orig.fin) + '  ·  Ahora: ' + fmt(mov.ini) + ' → ' + fmt(mov.fin);
      modalMotivo.querySelectorAll('input[name="lt-motivo"]').forEach(r => { r.checked = false; r.disabled = false; });
      const nota = $('lt-motivo-nota');
      if (nota) { nota.value = ''; nota.disabled = false; }
      actualizarEtiquetaNota();
      const err = $('lt-motivo-error');
      if (err) { err.hidden = true; err.textContent = ''; }
      ['lt-motivo-ok', 'lt-motivo-sin', 'lt-motivo-x'].forEach(id => { const b = $(id); if (b) b.disabled = false; });
      modalMotivo.classList.add('abierto');
      modalMotivo.setAttribute('aria-hidden', 'false');
      bloquearScroll();
      const primero = modalMotivo.querySelector('input[name="lt-motivo"]');
      if (primero) setTimeout(() => { try { primero.focus(); } catch (_) { } }, 30);
    });
  }
  function cerrarModalMotivo(res) {
    if (!modalMotivo) return;
    modalMotivo.classList.remove('abierto');
    modalMotivo.setAttribute('aria-hidden', 'true');
    movModal = null;
    bloquearScroll();
    const r = resolverMotivo; resolverMotivo = null;
    if (r) r(res || { motivo: 'sin_motivo', nota: '' });
  }
  function pedirMotivo(mov) {
    if (!modalMotivo) return Promise.resolve({ motivo: 'sin_motivo', nota: '' });
    return abrirModalMotivo(mov);
  }

  const btnMon = $('lt-mon-btn');
  if (btnMon) {
    btnMon.addEventListener('click', async () => {
      if (btnMon.disabled) return;
      btnMon.disabled = true;
      const activar = !monitoreo.activo;
      const fd = new FormData();
      fd.append('proyecto', LT.proyecto);
      fd.append('activo', activar ? '1' : '0');
      fd.append('filtros', JSON.stringify(LT.filtros || {}));
      try {
        const r = await fetch('/api/lineatiempo/monitoreo', { method: 'POST', body: fd, credentials: 'same-origin' });
        const d = await r.json();
        if (!d || !d.success) {
          aviso(esc((d && d.error) || 'No se pudo cambiar la grabación del historial.'), 'error');
          return;
        }
        monitoreo = Object.assign({}, monitoreo, d.estado || {});
        actualizarMonitoreoUI();
        aviso(esc(d.mensaje || (monitoreo.activo ? 'Grabación activada.' : 'Grabación en pausa.')), 'ok');
        if (hist.abierto) recargarHistorial();
      } catch (_) {
        aviso('Error de conexión: no se pudo cambiar la grabación del historial.', 'error');
      } finally {
        btnMon.disabled = false;
      }
    });
  }

  if (modalMotivo) {
    modalMotivo.addEventListener('change', e => {
      if (e.target && e.target.name === 'lt-motivo') {
        actualizarEtiquetaNota();
        const err = $('lt-motivo-error');
        if (err) { err.hidden = true; err.textContent = ''; }
      }
    });
    const ok = $('lt-motivo-ok');
    if (ok) ok.addEventListener('click', () => {
      if (guardandoMotivo) return;
      const motivo = motivoSeleccionado();
      const notaEl = $('lt-motivo-nota');
      const nota = notaEl ? notaEl.value.trim() : '';
      const err = $('lt-motivo-error');
      const mostrarError = txt => { if (err) { err.textContent = txt; err.hidden = false; } };
      if (!motivo) { mostrarError('Elige un motivo o pulsa «Guardar sin motivo».'); return; }
      if (motivo === 'otro' && !nota) { mostrarError('Describe el motivo del cambio.'); if (notaEl) notaEl.focus(); return; }
      if (nota.length > 500) { mostrarError('La nota no puede superar 500 caracteres.'); return; }
      guardandoMotivo = true;
      cerrarModalMotivo({ motivo, nota });
    });
    const sin = $('lt-motivo-sin');
    if (sin) sin.addEventListener('click', () => {
      if (guardandoMotivo) return;
      guardandoMotivo = true;
      cerrarModalMotivo({ motivo: 'sin_motivo', nota: '' });
    });
    const x = $('lt-motivo-x');
    if (x) x.addEventListener('click', () => {
      if (guardandoMotivo) return;
      guardandoMotivo = true;
      cerrarModalMotivo({ motivo: 'sin_motivo', nota: '' });
    });
  }

  // ---------- panel de historial ----------
  const panelHist = $('lt-hist-panel'), overlayHist = $('lt-hist-overlay');
  function actualizarEnlaceExport() {
    const a = $('lt-hist-export');
    if (!a) return;
    const params = new URLSearchParams({ proyecto: String(LT.proyecto) });
    ['motivo', 'usuario_id', 'desde', 'hasta'].forEach(k => {
      const v = hist.filtros[k];
      if (v !== '' && v != null) params.set(k, v);
    });
    a.href = '/lineatiempo/historial/exportar?' + params.toString();
  }
  function abrirHistorial() {
    if (!panelHist) return;
    hist.abierto = true;
    panelHist.classList.add('abierto');
    panelHist.setAttribute('aria-hidden', 'false');
    if (overlayHist) overlayHist.hidden = false;
    bloquearScroll();
    hist.pagina = 1;
    cargarHistorial(false);
  }
  function cerrarHistorial() {
    if (!panelHist) return;
    hist.abierto = false;
    panelHist.classList.remove('abierto');
    panelHist.setAttribute('aria-hidden', 'true');
    if (overlayHist) overlayHist.hidden = true;
    bloquearScroll();
  }
  function recargarHistorial() {
    if (!hist.abierto) return;
    if (hist.cargando) { hist.pendiente = true; return; }
    hist.pagina = 1;
    cargarHistorial(false);
  }
  function renderResumenHistorial(res) {
    const cont = $('lt-hist-resumen');
    if (!cont) return;
    const pm = Array.isArray(res.por_motivo) ? res.por_motivo : [];
    let html = '<button type="button" class="pn-chip' + (hist.filtros.motivo === '' ? ' activo' : '') + '" data-motivo-hist="">Todos <span>' + (Number(res.total_eventos) || 0) + '</span></button>';
    pm.forEach(m => {
      const total = Number(m.total) || 0;
      if (!total) return;
      html += '<button type="button" class="pn-chip' + (hist.filtros.motivo === m.clave ? ' activo' : '') + '" data-motivo-hist="' + esc(m.clave) + '" data-motivo="' + esc(m.clave) + '">'
        + esc(m.titulo) + ' <span>' + total + '</span></button>';
    });
    cont.innerHTML = html;
    cont.querySelectorAll('[data-motivo-hist]').forEach(b => b.addEventListener('click', () => {
      const m = b.dataset.motivoHist || '';
      hist.filtros.motivo = (m === '' || hist.filtros.motivo === m) ? '' : m;
      const sel = $('lt-hist-motivo');
      if (sel) sel.value = hist.filtros.motivo;
      recargarHistorial();
    }));
  }
  function eventoCard(ev) {
    const iniA = fmt(ev.fecha_inicio_antes), finA = fmt(ev.fecha_fin_antes);
    const iniD = fmt(ev.fecha_inicio_despues), finD = fmt(ev.fecha_fin_despues);
    const dTxt = deltaTxt(ev.desplazamiento_dias, ev.cambio_duracion_dias);
    const afectados = Array.isArray(ev.afectados) ? ev.afectados : [];
    let afHtml = '';
    if (afectados.length > 1) {
      afHtml = '<details class="lt-hist-afect"><summary><i class="fa-solid fa-diagram-project"></i> Afectó a ' + afectados.length + ' nodos</summary><ul>'
        + afectados.map(af => {
          const subDelta = deltaTxt(af.desplazamiento_dias, af.cambio_duracion_dias);
          return '<li><span class="lt-hist-af-rol">' + esc(af.rol_titulo || af.rol) + '</span> '
            + '<b class="mono">' + esc(af.codigo) + '</b> ' + esc(af.nombre)
            + '<span class="lt-hist-af-fechas mono">' + fmt(af.fecha_inicio_antes) + ' → ' + fmt(af.fecha_fin_antes)
            + '  ⇒  ' + fmt(af.fecha_inicio_despues) + ' → ' + fmt(af.fecha_fin_despues) + '</span>'
            + (subDelta ? '<span class="lt-hist-af-delta">' + esc(subDelta) + '</span>' : '') + '</li>';
        }).join('') + '</ul></details>';
    }
    return '<article class="lt-hist-ev" data-motivo="' + esc(ev.motivo) + '">'
      + '<header class="lt-hist-ev-cab">'
      + '<span class="lt-hist-motivo" data-motivo="' + esc(ev.motivo) + '">' + esc(ev.motivo_titulo || ev.motivo) + '</span>'
      + '<time class="lt-hist-fecha mono"><i class="fa-regular fa-clock"></i> ' + esc(fmtFechaHora(ev.creado)) + '</time>'
      + '<span class="lt-hist-user"><i class="fa-regular fa-user"></i> ' + esc(ev.usuario_nombre || 'Sistema') + '</span>'
      + '</header>'
      + '<div class="lt-hist-ev-nodo"><b class="mono">' + esc(ev.codigo) + '</b> ' + esc(ev.nombre)
      + (ev.nodo_tipo === 'subactividad' ? ' <span class="lt-motivo-tag">Subactividad</span>' : '')
      + (ev.partida ? ' <span class="lt-hist-partida">· ' + esc(ev.partida) + '</span>' : '') + '</div>'
      + '<div class="lt-hist-ev-cambio"><span class="lt-hist-antes mono">' + iniA + ' → ' + finA + '</span>'
      + '<i class="fa-solid fa-arrow-right-long" aria-hidden="true"></i>'
      + '<span class="lt-hist-despues mono">' + iniD + ' → ' + finD + '</span>'
      + (dTxt ? '<span class="lt-hist-delta">' + esc(dTxt) + '</span>' : '') + '</div>'
      + (ev.nota ? '<p class="lt-hist-nota"><i class="fa-solid fa-quote-left" aria-hidden="true"></i> ' + esc(ev.nota) + '</p>' : '')
      + afHtml + '</article>';
  }
  function renderEventosHistorial(eventos, append) {
    const lista = $('lt-hist-lista');
    if (!lista) return;
    if (!eventos.length) {
      if (append) return;
      lista.innerHTML = '<div class="pn-vacio"><i class="fa-solid fa-clock-rotate-left"></i><b>Aún no hay cambios registrados</b><p>Activa «Grabar historial» y mueve una actividad o subactividad para registrar el primer motivo.</p></div>';
      return;
    }
    const html = eventos.map(eventoCard).join('');
    if (append) lista.insertAdjacentHTML('beforeend', html);
    else lista.innerHTML = html;
  }
  async function cargarHistorial(append) {
    if (!panelHist || hist.cargando) return;
    if (append && hist.pagina >= hist.paginas) return;
    const pagina = append ? hist.pagina + 1 : 1;
    hist.cargando = true;
    const params = new URLSearchParams({ proyecto: String(LT.proyecto), pagina: String(pagina) });
    ['motivo', 'usuario_id', 'desde', 'hasta', 'q'].forEach(k => {
      const v = hist.filtros[k];
      if (v !== '' && v != null) params.set(k, v);
    });
    const lista = $('lt-hist-lista'), mas = $('lt-hist-mas');
    if (!append && lista) lista.innerHTML = '<div class="lt-hist-cargando"><i class="fa-solid fa-spinner fa-spin"></i> Cargando historial…</div>';
    try {
      const r = await fetch('/api/lineatiempo/historial?' + params.toString(), { credentials: 'same-origin' });
      const d = await r.json();
      if (!d || !d.success) {
        if (lista) lista.innerHTML = '<div class="pn-vacio"><i class="fa-solid fa-triangle-exclamation"></i><b>No se pudo cargar el historial</b><p>' + esc((d && d.error) || 'Revisa la conexión e inténtalo de nuevo.') + '</p></div>';
        if (mas) mas.hidden = true;
        return;
      }
      if (d.monitoreo) {
        monitoreo = Object.assign({}, monitoreo, d.monitoreo);
        actualizarMonitoreoUI();
      }
      hist.pagina = Number(d.pagina) || pagina;
      hist.paginas = Number(d.paginas) || 1;
      renderResumenHistorial(d.resumen || {});
      renderEventosHistorial(d.eventos || [], append);
      if (mas) mas.hidden = hist.pagina >= hist.paginas;
      actualizarEnlaceExport();
      const selU = $('lt-hist-usuario');
      if (selU && Array.isArray(d.usuarios)) {
        const actuales = new Set(Array.from(selU.options).map(o => o.value));
        d.usuarios.forEach(u => {
          if (actuales.has(String(u.id))) return;
          const op = document.createElement('option');
          op.value = String(u.id);
          op.textContent = u.nombre || ('Usuario #' + u.id);
          selU.appendChild(op);
        });
      }
    } catch (_) {
      if (lista) lista.innerHTML = '<div class="pn-vacio"><i class="fa-solid fa-plug-circle-xmark"></i><b>Sin conexión</b><p>No se pudo consultar el historial. Inténtalo de nuevo.</p></div>';
    } finally {
      hist.cargando = false;
      if (hist.pendiente && hist.abierto) {
        hist.pendiente = false;
        hist.pagina = 1;
        cargarHistorial(false);
      }
    }
  }
  function leerFiltrosHistorial() {
    hist.filtros = {
      motivo: ($('lt-hist-motivo') && $('lt-hist-motivo').value) || '',
      usuario_id: ($('lt-hist-usuario') && $('lt-hist-usuario').value) || '',
      desde: ($('lt-hist-desde') && $('lt-hist-desde').value) || '',
      hasta: ($('lt-hist-hasta') && $('lt-hist-hasta').value) || '',
      q: ($('lt-hist-q') && $('lt-hist-q').value.trim()) || '',
    };
  }
  const btnHist = $('lt-hist-btn');
  if (btnHist) btnHist.addEventListener('click', abrirHistorial);
  const histCerrar = $('lt-hist-cerrar');
  if (histCerrar) histCerrar.addEventListener('click', cerrarHistorial);
  if (overlayHist) overlayHist.addEventListener('click', cerrarHistorial);
  const histMas = $('lt-hist-mas');
  if (histMas) histMas.addEventListener('click', () => cargarHistorial(true));
  ['lt-hist-motivo', 'lt-hist-usuario', 'lt-hist-desde', 'lt-hist-hasta'].forEach(id => {
    const el = $(id);
    if (el) el.addEventListener('change', () => { leerFiltrosHistorial(); recargarHistorial(); });
  });
  const histQ = $('lt-hist-q');
  let tHistQ = null;
  if (histQ) histQ.addEventListener('input', () => {
    clearTimeout(tHistQ);
    tHistQ = setTimeout(() => { leerFiltrosHistorial(); recargarHistorial(); }, 320);
  });
  const histLimpiar = $('lt-hist-limpiar');
  if (histLimpiar) histLimpiar.addEventListener('click', () => {
    ['lt-hist-q', 'lt-hist-motivo', 'lt-hist-usuario', 'lt-hist-desde', 'lt-hist-hasta'].forEach(id => { const el = $(id); if (el) el.value = ''; });
    hist.filtros = { motivo: '', usuario_id: '', desde: '', hasta: '', q: '' };
    recargarHistorial();
  });

  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    if (modalMotivo && modalMotivo.classList.contains('abierto')) {
      e.preventDefault();
      if (!guardandoMotivo) {
        guardandoMotivo = true;
        cerrarModalMotivo({ motivo: 'sin_motivo', nota: '' });
      }
      return;
    }
    if (hist.abierto) { e.preventDefault(); cerrarHistorial(); }
  });

  // ---------- inicio ----------
  actualizarMonitoreoUI();
  pintar();
  let iInicial = 0, anclado = false;
  if (LT.mesAncla) {
    const i = LT.dias.findIndex(d => d.fecha >= LT.mesAncla + '-01');
    if (i >= 0) { iInicial = i; anclado = true; }
  }
  if (!anclado) {
    // Ancla del servidor: hoy si está dentro del proyecto, o el borde del proyecto más
    // cercano. Si no llega (caché de una versión anterior), se usa hoy como antes.
    const ref = idxDe(LT.ancla || LT.hoy);
    if (ref >= len) iInicial = Math.max(0, len - 1 - 3);
    else if (ref >= 0) iInicial = Math.max(0, ref - 3);
  }
  $('lt-scroll').scrollLeft = iInicial * ppd;
  actualizarNav();
})();
