/* Dependencias de materiales: mapa de cadenas por carriles, ruta del material, reprogramación y sugerencias. */
(function () {
  'use strict';
  const D = window.DEPMAT;
  let datos = D.datos;
  const S = {
    sel: null, vista: 'cadenas', q: '', esp: '', estado: '', solo: false,
    conectar: false, origen: null,
    aislar: false, aislarKey: null, verSin: false, resetScroll: false,
    modalSuc: null, modalSel: new Map(),
    sug: null, sugTab: 'rel', relSel: new Set(), actSel: new Set(),
    previa: null,
    esMovil: window.matchMedia('(max-width: 48rem)').matches,
  };
  // Vista del mapa: translate (x, y) y escala (k). «modo: auto» reencuadra al redimensionar;
  // «manual» conserva lo que el usuario movió o acercó (como en el Editor).
  const VISTA = { k: 1, x: 0, y: 0, modo: 'auto' };
  const ZMIN = 0.05, ZMAX = 8;
  let MAT = new Map();
  let CAD = { comps: [], porId: new Map(), sueltos: [], relDe: new Map(), relA: new Map() };

  const $ = id => document.getElementById(id);
  const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = s => s ? s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(2, 4) : '—';
  const mat = id => MAT.get(Number(id));
  const relDe = id => CAD.relDe.get(Number(id)) || [];
  const relA = id => CAD.relA.get(Number(id)) || [];
  const esEditor = !!D.puedeEditar;
  const reqTxt = r => D.requisitos[r.requisito] || r.requisito;
  const reqShort = r => r.requisito === 'instalacion' ? 'Instalado' : 'Entregado';

  // ---------- comunicación ----------
  async function api(ruta, cuerpo = {}) {
    const fd = new FormData(); fd.append('proyecto', D.proyecto);
    Object.entries(cuerpo).forEach(([k, v]) => fd.append(k, typeof v === 'object' ? JSON.stringify(v) : v));
    try {
      const r = await fetch('/api/materiales/dependencias/' + ruta, { method: 'POST', body: fd, credentials: 'same-origin' });
      const d = await r.json();
      if (!d.success) { toast(d.error || 'No se pudo completar', 'error'); if (d.datos) { fijarDatos(d.datos); pintar(); } return null; }
      if (d.datos) fijarDatos(d.datos);
      return d;
    } catch (e) { toast('Error de conexión', 'error'); return null; }
  }
  async function apiGet(ruta) {
    try {
      const r = await fetch('/api/materiales/dependencias/' + ruta + '?proyecto=' + D.proyecto, { credentials: 'same-origin' });
      const d = await r.json();
      return d.success ? d : null;
    } catch (e) { return null; }
  }
  let tToast = null;
  function toast(txt, tipo = 'ok') {
    let el = $('md-toast');
    if (!el) { el = document.createElement('div'); el.id = 'md-toast'; el.className = 'md-toast'; el.setAttribute('role', 'status'); document.body.append(el); }
    el.className = 'md-toast md-toast-' + tipo;
    el.innerHTML = '<i class="fa-solid ' + (tipo === 'error' ? 'fa-circle-exclamation' : tipo === 'warn' ? 'fa-triangle-exclamation' : 'fa-circle-check') + '"></i> ' + esc(txt);
    el.classList.add('visible');
    clearTimeout(tToast); tToast = setTimeout(() => el.classList.remove('visible'), 4800);
  }

  // ---------- datos y cadenas ----------
  function fijarDatos(d) {
    if (d) datos = d;
    MAT = new Map(datos.materiales.map(m => [Number(m.id), m]));
    analizar();
    S.resetScroll = true;
  }

  function analizar() {
    const rels = datos.relaciones || [];
    const adj = new Map(), rDe = new Map(), rA = new Map();
    datos.materiales.forEach(m => { const id = Number(m.id); adj.set(id, new Set()); rDe.set(id, []); rA.set(id, []); });
    rels.forEach(r => {
      if (!adj.has(r.pred) || !adj.has(r.suc)) return;
      adj.get(r.pred).add(r.suc); adj.get(r.suc).add(r.pred);
      rDe.get(r.suc).push(r); rA.get(r.pred).push(r);
    });
    const visto = new Set(), comps = [], porId = new Map(), sueltos = [];
    datos.materiales.forEach(m0 => {
      const id0 = Number(m0.id);
      if (visto.has(id0)) return;
      visto.add(id0);
      const pila = [id0], ids = [];
      while (pila.length) {
        const x = pila.pop(); ids.push(x);
        adj.get(x).forEach(y => { if (!visto.has(y)) { visto.add(y); pila.push(y); } });
      }
      if (ids.length === 1) {
        const solo = mat(ids[0]);
        if (solo && !solo.requiere && !solo.requerido_por) { sueltos.push(solo); return; }
      }
      const set = new Set(ids);
      const relsComp = rels.filter(r => set.has(r.pred) && set.has(r.suc));
      const niv = new Map(ids.map(id => [id, 0]));
      for (let k = 0; k < ids.length; k++) {
        let cambio = false;
        relsComp.forEach(r => {
          const v = (niv.get(r.pred) || 0) + 1;
          if (v > (niv.get(r.suc) || 0) && v <= ids.length) { niv.set(r.suc, v); cambio = true; }
        });
        if (!cambio) break;
      }
      const mats = ids.map(id => mat(id)).filter(Boolean);
      const porNivel = new Map();
      mats.forEach(m => { const n = niv.get(m.id) || 0; if (!porNivel.has(n)) porNivel.set(n, []); porNivel.get(n).push(m); });
      const niveles = [...porNivel.keys()].sort((a, b) => a - b).map(n => ({
        nivel: n,
        materiales: porNivel.get(n).slice().sort((a, b) => a.nombre.localeCompare(b.nombre)),
      }));
      const roots = (porNivel.get(0) || []).slice().sort((a, b) => a.nombre.localeCompare(b.nombre));
      const maxN = niveles.length ? niveles[niveles.length - 1].nivel : 0;
      const leaves = (porNivel.get(maxN) || []).slice().sort((a, b) => a.nombre.localeCompare(b.nombre));
      const orden = [];
      niveles.forEach(nv => nv.materiales.forEach(m => orden.push(m)));
      const lineales = niveles.every(nv => nv.materiales.length === 1);
      let resumen = '';
      if (lineales && orden.length <= 5) {
        resumen = orden.map(m => m.nombre).join(' → ');
      } else {
        const nombres = arr => arr.slice(0, 2).map(m => m.nombre).join(' + ') + (arr.length > 2 ? ' +' + (arr.length - 2) : '');
        resumen = (roots.length ? nombres(roots) : '') + (roots.length ? ' → ' : '') + nombres(leaves);
      }
      const esps = [...new Set(mats.map(m => m.especialidad).filter(Boolean))];
      const sub = esps.slice(0, 3).join(' · ') + (esps.length > 3 ? ' +' + (esps.length - 3) : '');
      const comp = { key: 'c' + comps.length, ids: set, materiales: mats, niveles, rels: relsComp, roots, leaves, orden, resumen, sub, porNivel };
      comps.push(comp);
      ids.forEach(id => porId.set(id, comp));
    });
    comps.sort((a, b) => (b.ids.size - a.ids.size) || a.resumen.localeCompare(b.resumen));
    comps.forEach((c, i) => { c.n = i + 1; });
    sueltos.sort((a, b) => a.nombre.localeCompare(b.nombre));
    CAD = { comps, porId, sueltos, relDe: rDe, relA: rA };
    // Si la cadena aislada ya no existe tras un refresco, se vuelve a todas.
    if (S.aislar && (!S.aislarKey || !CAD.comps.some(c => c.key === S.aislarKey))) {
      S.aislar = false; S.aislarKey = null;
    }
  }

  // ---------- estado visual ----------
  function estado(m) {
    if (m.entrega_real) return { k: 'listo', t: 'En sitio' };
    if (!m.requiere && !m.requerido_por && !m.actividades.length) return { k: 'sinreq', t: 'Sin requisitos' };
    if (m.bloqueado) return { k: 'bloqueado', t: 'Bloqueado' };
    if (m.disponible && m.necesidad && m.disponible > m.necesidad) return { k: 'justo', t: 'Llega tarde' };
    if (m.disponible) return { k: 'listo', t: 'Disponible' };
    return { k: 'bloqueado', t: 'Sin fecha' };
  }
  const filtrando = () => S.q.trim() !== '' || S.esp !== '' || S.estado !== '';
  const tieneFiltro = () => filtrando() || S.solo;
  function COINCIDE(m) {
    const q = S.q.trim().toLowerCase();
    if (S.esp && m.especialidad !== S.esp) return false;
    if (q && !((m.nombre || '') + ' ' + (m.referencia || '') + ' ' + (m.especialidad || '')).toLowerCase().includes(q)) return false;
    if (S.estado) {
      const e = estado(m).k;
      const val = e === 'sinreq' ? 'sinrequisitos' : e;
      if (val !== S.estado) return false;
    }
    return true;
  }
  function compsVisibles() {
    let comps = CAD.comps;
    if (S.aislar && S.aislarKey) {
      const c = CAD.comps.find(x => x.key === S.aislarKey);
      comps = c ? [c] : [];
      if (filtrando()) comps = comps.filter(c2 => c2.materiales.some(COINCIDE));
      return comps;
    }
    if (filtrando()) comps = comps.filter(c => c.materiales.some(COINCIDE));
    return comps;
  }
  function sueltosVisibles() {
    if (S.solo || S.aislar) return [];
    return filtrando() ? CAD.sueltos.filter(COINCIDE) : CAD.sueltos;
  }

  const foto = m => m.imagen
    ? '<img class="md-thumb" src="/uploads/materiales/' + esc(m.imagen) + '" alt="" loading="lazy">'
    : '<span class="md-thumb md-thumb-vacio"><i class="fa-regular fa-image"></i></span>';
  const pillCompra = m => '<span class="md-pill ' + (m.compra === 'comprado' ? 'ok' : 'warn') + '">' + (m.compra === 'comprado' ? 'Comprado' : 'Sin comprar') + '</span>';
  const pillEntrega = m => m.entrega_real
    ? '<span class="md-pill ok" title="Entregado en sitio"><i class="fa-solid fa-truck-ramp-box"></i> ' + fmt(m.entrega_real) + '</span>'
    : (m.entrega_prog ? '<span class="md-pill" title="Entrega programada"><i class="fa-regular fa-calendar"></i> ' + fmt(m.entrega_prog) + '</span>' : '<span class="md-pill danger">Sin entrega</span>');

  // ---------- pintura general ----------
  function pintar() {
    pintarModos();
    pintarKpis();
    pintarFiltros();
    pintarBotones();
    pintarAviso();
    pintarBannerConectar();
    if (S.vista === 'lista') pintarLista(); else pintarTablero();
    pintarPanel();
  }

  function pintarModos() {
    document.querySelectorAll('.md-modo').forEach(b => { const on = b.dataset.modo === datos.modo; b.classList.toggle('activo', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
    const act = document.querySelector('.md-modo.activo');
    const desc = $('md-modo-desc');
    if (desc) { const sp = desc.querySelector('span'); if (sp) sp.textContent = act ? (act.dataset.desc || '') : ''; }
  }

  function pintarKpis() {
    const r = datos.resumen;
    const k = (ic, t, v, c = '', accion = '', activo = false, title = '') => {
      const tag = accion ? 'button' : 'div';
      const attrs = accion ? ` type="button" data-kpi="${accion}" title="${esc(title || t)}"` : '';
      return '<' + tag + ' class="md-kpi ' + c + (accion ? ' md-kpi-accion' : '') + (activo ? ' activo' : '') + '"' + attrs + '>' +
        '<i class="fa-solid ' + ic + '"></i><div><span>' + esc(t) + '</span><strong>' + esc(v) + '</strong></div></' + tag + '>';
    };
    const problemas = r.actividades_atrasadas + r.actividades_bloqueadas;
    const accRepro = esEditor && problemas > 0 ? 'reprogramar' : '';
    $('md-kpis').innerHTML =
      k('fa-diagram-project', 'Relaciones', r.relaciones, '', 'solo', S.solo, S.solo ? 'Quitar filtro: solo con relaciones' : 'Filtrar: solo materiales con relaciones') +
      k('fa-link-slash', 'Materiales bloqueados', r.materiales_bloqueados, r.materiales_bloqueados ? 'bad' : '', 'bloqueado', S.estado === 'bloqueado', S.estado === 'bloqueado' ? 'Quitar filtro de bloqueados' : 'Filtrar materiales bloqueados') +
      k('fa-triangle-exclamation', 'Actividades bloqueadas', r.actividades_bloqueadas, r.actividades_bloqueadas ? 'bad' : '', accRepro, false, 'Ver actividades bloqueadas y su reprogramación') +
      k('fa-clock', 'Actividades atrasadas', r.actividades_atrasadas, r.actividades_atrasadas ? 'warn' : '', accRepro, false, 'Ver actividades atrasadas y su reprogramación') +
      k('fa-calendar-plus', 'Días de atraso', r.dias, r.dias ? 'warn' : '');
  }

  function pintarFiltros() {
    const esp = [...new Set(datos.materiales.map(m => m.especialidad).filter(Boolean))].sort((a, b) => a.localeCompare(b));
    const sel = $('md-esp');
    sel.innerHTML = '<option value="">Todas las especialidades</option>' + esp.map(e => '<option value="' + esc(e) + '"' + (S.esp === e ? ' selected' : '') + '>' + esc(e) + '</option>').join('');
    if ($('md-estado').value !== S.estado) $('md-estado').value = S.estado;
    if ($('md-solo').checked !== S.solo) $('md-solo').checked = S.solo;
    if ($('md-buscar').value !== S.q) $('md-buscar').value = S.q;
    const lim = $('md-limpiar'); if (lim) lim.hidden = !tieneFiltro();
  }

  function pintarBotones() {
    const rep = $('md-reprogramar'), des = $('md-deshacer'), con = $('md-conectar');
    if (rep) {
      const problemas = datos.resumen.actividades_atrasadas + datos.resumen.actividades_bloqueadas;
      rep.hidden = !(esEditor && problemas > 0);
      let badge = rep.querySelector('.md-btn-num');
      if (problemas > 0) {
        if (!badge) { badge = document.createElement('span'); badge.className = 'md-btn-num'; rep.append(badge); }
        badge.textContent = problemas;
      } else if (badge) badge.remove();
    }
    if (des) des.hidden = !(esEditor && datos.ultimaAplicacion);
    if (con) {
      con.classList.toggle('activo', S.conectar);
      con.innerHTML = S.conectar ? '<i class="fa-solid fa-xmark"></i> Cancelar conexión' : '<i class="fa-solid fa-link"></i> Conectar materiales';
    }
  }

  function pintarBannerConectar() {
    const el = $('md-conectar-banner');
    if (!el) return;
    if (!S.conectar || S.vista !== 'cadenas') { el.hidden = true; el.innerHTML = ''; return; }
    el.hidden = false;
    const origen = S.origen ? mat(S.origen) : null;
    el.innerHTML = '<div class="md-conectar-paso"><span class="md-paso-n">' + (origen ? '2' : '1') + '</span><div>' +
      '<strong>' + (origen ? 'Ahora elige el material que lo necesita' : 'Elige el material que debe estar primero') + '</strong>' +
      '<small>' + (origen ? 'Pulsa el material que requiere a «' + esc(origen.nombre) + '».' : 'Es el prerrequisito: el que debe estar entregado o instalado antes de usar otro.') + '</small>' +
      '</div></div>' +
      '<button type="button" class="btn btn-ghost btn-sm" data-cancelar-conectar><i class="fa-solid fa-xmark"></i> Cancelar</button>';
  }

  function pintarAviso() {
    const el = $('md-aviso'), r = datos.resumen;
    let txt = '', tipo = 'info', fijo = false;
    if (datos.ciclo && datos.ciclo.length) {
      txt = 'Hay un ciclo entre materiales: ' + datos.ciclo.map(id => esc((mat(id) || {}).nombre || id)).join(', ') + '. Quita una relación para poder calcular.';
      tipo = 'error'; fijo = true;
    } else if (datos.modo === 'apagado' && r.relaciones > 0) {
      txt = 'Modo apagado: las relaciones se guardan y se ven, pero no se reprograma. Cambia a «Automático» para que las actividades sigan la disponibilidad de sus materiales.';
    } else if (datos.modo === 'automatico' && r.actividades_atrasadas > 0) {
      txt = '<strong>' + r.actividades_atrasadas + '</strong> actividad(es) deben moverse para respetar la disponibilidad de sus materiales. Usa «Revisar y reprogramar».';
      tipo = 'warn'; fijo = true;
    } else if (datos.modo === 'informativo' && (r.actividades_atrasadas > 0 || r.actividades_bloqueadas > 0)) {
      txt = 'En modo informativo no se mueven fechas: revisa las actividades marcadas y corrígelas desde el Programa.';
      tipo = 'warn'; fijo = true;
    } else if (r.relaciones === 0 && datos.materiales.length > 0) {
      txt = (r.actividades_atrasadas || r.actividades_bloqueadas)
        ? 'Aún no hay relaciones entre materiales. Las actividades marcadas esperan la entrega de sus propios materiales; conecta materiales para sumar los prerrequisitos.'
        : 'Aún no hay relaciones. Conecta el material que debe estar primero con el que lo necesita.';
    }
    el.hidden = !txt; el.className = 'md-aviso md-aviso-' + tipo; el.innerHTML = txt || '';
    el.dataset.fijo = fijo ? '1' : '0';
  }

  // ---------- tablero ----------
  function pintarTablero() {
    const $tab = $('md-tablero'), $vacio = $('md-vacio'), scroll = $('md-scroll'), sin = $('md-sinconex');
    $tab.hidden = false; $('md-lista').hidden = true;
    $('md-svg').innerHTML = ''; $('md-etiquetas').innerHTML = ''; $('md-carriles').innerHTML = ''; $('md-movil').innerHTML = '';

    if (!datos.materiales.length) { mostrarVacio('sinmateriales', $vacio); scroll.hidden = true; sin.hidden = true; $('md-foco').hidden = true; $('md-tablero-sub').textContent = ''; return; }
    if (datos.relaciones.length === 0 && !tieneFiltro() && !S.conectar) { mostrarVacio('onboarding', $vacio); scroll.hidden = true; sin.hidden = true; $('md-foco').hidden = true; $('md-tablero-sub').textContent = ''; return; }

    const comps = compsVisibles();
    const sueltos = sueltosVisibles();
    if (!comps.length && !sueltos.length) { mostrarVacio('sinresultados', $vacio); scroll.hidden = true; sin.hidden = true; $('md-foco').hidden = true; $('md-tablero-sub').textContent = ''; return; }
    $vacio.hidden = true;
    scroll.hidden = comps.length === 0;
    sin.hidden = sueltos.length === 0;

    const reencuadrar = S.resetScroll || VISTA.modo === 'auto';
    S.resetScroll = false;
    if (comps.length) {
      if (S.esMovil) { $('md-lienzo').hidden = true; $('md-movil').hidden = false; pintarMovil(comps); }
      else { $('md-lienzo').hidden = false; $('md-movil').hidden = true; pintarLienzo(comps); }
    } else {
      $('md-lienzo').hidden = true; $('md-movil').hidden = true;
    }
    pintarSinConex(sueltos, comps.length);
    pintarFoco();
    aplicarFocoMapa();

    const nrel = comps.reduce((a, c) => a + c.rels.length, 0);
    if (!comps.length) $('md-tablero-sub').textContent = sueltos.length + (sueltos.length === 1 ? ' material sin conexiones' : ' materiales sin conexiones');
    else $('md-tablero-sub').textContent = comps.length + (comps.length === 1 ? ' cadena' : ' cadenas') + ' · ' + nrel + (nrel === 1 ? ' relación' : ' relaciones');

    if (comps.length && !S.esMovil) {
      requestAnimationFrame(() => {
        if (scroll.hidden || $('md-lienzo').hidden) return;
        if (reencuadrar) ajustarVista(); else aplicarVista();
        lineas();
      });
    }
  }

  function mostrarVacio(tipo, $vacio) {
    const h = $vacio.querySelector('h3'), p = $vacio.querySelector('p');
    const bCon = $('md-vacio-conectar'), bLim = $('md-vacio-limpiar');
    if (tipo === 'sinmateriales') {
      h.textContent = 'Aún no hay materiales';
      p.innerHTML = 'Agrega materiales al catálogo para conectarlos entre sí.';
      if (bCon) bCon.hidden = true; if (bLim) bLim.hidden = true;
    } else if (tipo === 'sinresultados') {
      h.textContent = 'Sin resultados';
      p.innerHTML = 'No hay materiales que coincidan con los filtros.';
      if (bCon) bCon.hidden = true; if (bLim) bLim.hidden = !tieneFiltro();
    } else {
      h.textContent = 'Conecta tus materiales';
      p.innerHTML = 'Empieza con el material que debe estar primero (por ejemplo, <strong>soportería</strong> o <strong>muro</strong>) y conéctalo con el que lo necesita (<strong>cable</strong> o <strong>pintura</strong>).';
      if (bCon) bCon.hidden = !esEditor; if (bLim) bLim.hidden = true;
    }
    $vacio.hidden = false;
  }

  function pintarLienzo(comps) {
    const cont = $('md-carriles');
    cont.innerHTML = '';
    const compSel = S.sel ? CAD.porId.get(Number(S.sel)) : null;
    comps.forEach(c => {
      const lane = document.createElement('section');
      lane.className = 'md-carril' + (compSel && compSel.key === c.key ? ' en-cadena' : ''); lane.dataset.cadena = c.key;
      const total = c.materiales.length;
      const nBloq = c.materiales.filter(m => estado(m).k === 'bloqueado').length;
      const nJusto = c.materiales.filter(m => estado(m).k === 'justo').length;
      const cab = document.createElement('div'); cab.className = 'md-carril-cab';
      const aislada = S.aislar && S.aislarKey === c.key;
      cab.innerHTML = '<div class="md-carril-tit"><span class="md-carril-eyebrow">Cadena ' + c.n + '</span><strong>' + esc(c.resumen) + '</strong>' +
        (c.sub ? '<span class="md-carril-sub" title="' + esc(c.sub) + '">' + esc(c.sub) + '</span>' : '') + '</div>' +
        '<div class="md-carril-meta"><span class="md-carril-cuenta">' + total + (total === 1 ? ' material' : ' materiales') + '</span>' +
        (nBloq ? '<span class="md-pill danger"><i class="fa-solid fa-lock"></i> ' + nBloq + ' bloqueado' + (nBloq === 1 ? '' : 's') + '</span>' : '') +
        (nJusto ? '<span class="md-pill warn"><i class="fa-solid fa-clock"></i> ' + nJusto + ' llega' + (nJusto === 1 ? '' : 'n') + ' justo</span>' : '') +
        (!aislada ? '<button type="button" class="btn btn-ghost btn-sm md-carril-aislar" data-aislar="' + c.key + '" title="Ver solo esta cadena"><i class="fa-solid fa-filter"></i> Aislar</button>' : '') +
        '</div>';
      lane.append(cab);
      const pista = document.createElement('div'); pista.className = 'md-carril-pista';
      c.niveles.forEach((nv, idx) => {
        const col = document.createElement('div'); col.className = 'md-nivel'; col.dataset.nivel = nv.nivel;
        col.innerHTML = '<div class="md-nivel-cab"><span>Nivel ' + (idx + 1) + '</span>' + (nv.materiales.length > 1 ? '<b>' + nv.materiales.length + '</b>' : '') + '</div><div class="md-nivel-cuerpo"></div>';
        const cuerpo = col.querySelector('.md-nivel-cuerpo');
        nv.materiales.forEach(m => cuerpo.append(tarjeta(m)));
        pista.append(col);
      });
      lane.append(pista);
      cont.append(lane);
    });
  }

  function tarjeta(m, opts = {}) {
    const e = estado(m);
    const mini = !!opts.mini, movil = !!opts.movil;
    const reqs = relDe(m.id), deps = relA(m.id);
    const el = document.createElement('div');
    el.className = 'md-card' + (mini ? ' md-card-mini' : '') + (movil ? ' md-card-movil' : '') +
      (m.id === S.sel ? ' sel' : '') + (m.id === S.origen ? ' origen' : '') + ' est-' + e.k +
      ((filtrando() && !COINCIDE(m)) ? ' no-coincide' : '');
    el.dataset.id = m.id;
    el.tabIndex = 0;
    el.setAttribute('role', 'button');
    el.setAttribute('aria-label', m.nombre + ' · ' + e.t + (reqs.length ? ' · necesita antes a ' + reqs.length + ' material(es)' : '') + (deps.length ? ' · lo necesitan ' + deps.length + ' material(es)' : ''));

    const nombresRel = (rels, tipo) => rels.map(r => (mat(tipo === 'pred' ? r.pred : r.suc) || {}).nombre).filter(Boolean);
    const lineaRel = (rels, tipo) => {
      if (!rels.length) return '';
      const todos = nombresRel(rels, tipo);
      const vis = todos.slice(0, 2).join(', ') + (todos.length > 2 ? ' +' + (todos.length - 2) : '');
      const dir = tipo === 'pred' ? 'necesita' : 'despues';
      const rot = tipo === 'pred' ? 'Necesita:' : 'Lo necesitan:';
      return '<div class="md-card-rel-linea ' + dir + '" title="' + esc((tipo === 'pred' ? 'Necesita antes: ' : 'Lo necesitan después: ') + todos.join(', ')) + '">' +
        '<i class="fa-solid ' + (tipo === 'pred' ? 'fa-arrow-left-long' : 'fa-arrow-right-long') + '"></i>' +
        '<span class="md-card-rel-rot">' + rot + '</span><span class="md-card-rel-nom">' + esc(vis) + '</span></div>';
    };
    const estadoPill = '<span class="md-estado-pill ' + e.k + '"><i class="md-dot ' + e.k + '"></i>' + esc(e.t) + '</span>';

    let html = '<div class="md-card-top">' + foto(m) + '<div class="md-card-txt"><strong title="' + esc(m.nombre) + '">' + esc(m.nombre) + '</strong><small>' + esc(m.referencia || m.especialidad || 'Sin especialidad') + '</small></div></div>' +
      '<div class="md-card-pills">' + estadoPill + pillCompra(m) + (!mini ? pillEntrega(m) : '') + '</div>';
    if (!mini && !movil) {
      const lReq = lineaRel(reqs, 'pred'), lDep = lineaRel(deps, 'succ');
      if (lReq || lDep) html += '<div class="md-card-rel">' + lReq + lDep + '</div>';
    }
    html += '<div class="md-card-meta">' +
      '<span class="md-mini' + (m.disponible ? '' : ' sin-fecha') + '"><i class="fa-regular fa-calendar"></i> ' + (m.disponible ? 'Disponible ' + fmt(m.disponible) : 'Sin fecha') + '</span>' +
      '<span class="md-mini"><i class="fa-solid fa-list-check"></i> ' + m.actividades.length + ' act.</span>' +
      (m.instalado ? '<span class="md-mini"><i class="fa-solid fa-screwdriver-wrench"></i> ' + fmt(m.instalado) + '</span>' : '') +
      '</div>';
    if (m.bloqueado && m.motivos && m.motivos.length) {
      html += '<div class="md-card-alerta" title="' + esc(m.motivos.join(' · ')) + '"><i class="fa-solid fa-triangle-exclamation"></i> ' + esc(m.motivos[0]) + '</div>';
    }
    el.innerHTML = html;
    el.addEventListener('click', ev => { ev.stopPropagation(); clicMaterial(m.id); });
    el.addEventListener('keydown', ev => { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); ev.stopPropagation(); clicMaterial(m.id); } });
    el.addEventListener('mouseenter', () => resaltar(m.id, true));
    el.addEventListener('mouseleave', () => resaltar(m.id, false));
    el.addEventListener('focus', () => resaltar(m.id, true));
    el.addEventListener('blur', () => resaltar(m.id, false));
    return el;
  }

  function clicMaterial(id) {
    id = Number(id);
    if (S.conectar) {
      if (!S.origen) { S.origen = id; pintar(); toast('Paso 2: elige el material que lo necesita'); return; }
      if (S.origen === id) { S.origen = null; pintar(); toast('Elegiste el mismo material como prerrequisito; elige otro', 'warn'); return; }
      const pred = S.origen;
      S.conectar = false; S.origen = null;
      abrirConectar(id, pred);
      return;
    }
    seleccionar(id);
  }

  function seleccionar(id) {
    S.sel = Number(id);
    if (S.conectar) { S.conectar = false; S.origen = null; }
    pintar();
    enfocarSeleccion();
  }
  function enfocarSeleccion() {
    if (S.vista !== 'cadenas' || S.esMovil || !S.sel) return;
    requestAnimationFrame(() => {
      const card = document.querySelector('#md-carriles .md-card[data-id="' + S.sel + '"]');
      const sc = $('md-scroll'), lienzo = $('md-lienzo');
      if (!card || !sc || sc.hidden || !lienzo || lienzo.hidden) return;
      const sr = sc.getBoundingClientRect(), r = card.getBoundingClientRect();
      const margen = 28;
      let dx = 0, dy = 0;
      if (r.left < sr.left + margen) dx = sr.left + margen - r.left;
      else if (r.right > sr.right - margen) dx = sr.right - margen - r.right;
      if (r.top < sr.top + margen) dy = sr.top + margen - r.top;
      else if (r.bottom > sr.bottom - margen) dy = sr.bottom - margen - r.bottom;
      if (dx || dy) {
        VISTA.x += dx; VISTA.y += dy; VISTA.modo = 'manual';
        aplicarVista();
      }
    });
  }

  // ---------- líneas y etiquetas del tablero ----------
  let tLineas = null;
  function lineas() {
    clearTimeout(tLineas);
    tLineas = setTimeout(dibujarLineas, 30);
  }
  function dibujarLineas() {
    if (S.esMovil || !$('md-lienzo') || $('md-lienzo').hidden) return;
    const lienzo = $('md-lienzo'), svg = $('md-svg'), etqs = $('md-etiquetas'), carriles = $('md-carriles');
    if (!carriles || !svg || !etqs) return;
    const zoom = VISTA.k || 1;
    const w = Math.max(carriles.scrollWidth, lienzo.offsetWidth, 10), h = Math.max(carriles.scrollHeight, lienzo.offsetHeight, 10);
    svg.setAttribute('width', w); svg.setAttribute('height', h); svg.setAttribute('viewBox', '0 0 ' + w + ' ' + h);
    const base = lienzo.getBoundingClientRect();
    const pos = new Map();
    document.querySelectorAll('#md-carriles .md-card').forEach(c => {
      const r = c.getBoundingClientRect();
      pos.set(Number(c.dataset.id), {
        x1: (r.right - base.left) / zoom, y1: (r.top - base.top + r.height / 2) / zoom,
        x2: (r.left - base.left) / zoom, y2: (r.top - base.top + r.height / 2) / zoom,
      });
    });
    const compSel = S.sel ? CAD.porId.get(Number(S.sel)) : null;
    let s = '<defs>' +
      '<marker id="md-flecha-listo" markerWidth="6" markerHeight="6" refX="5.4" refY="3" orient="auto" markerUnits="strokeWidth"><path d="M0,0 L6,3 L0,6 Z" fill="var(--success)"/></marker>' +
      '<marker id="md-flecha-justo" markerWidth="6" markerHeight="6" refX="5.4" refY="3" orient="auto" markerUnits="strokeWidth"><path d="M0,0 L6,3 L0,6 Z" fill="var(--warning)"/></marker>' +
      '<marker id="md-flecha-bloqueado" markerWidth="6" markerHeight="6" refX="5.4" refY="3" orient="auto" markerUnits="strokeWidth"><path d="M0,0 L6,3 L0,6 Z" fill="var(--danger)"/></marker>' +
      '<marker id="md-flecha-neutro" markerWidth="6" markerHeight="6" refX="5.4" refY="3" orient="auto" markerUnits="strokeWidth"><path d="M0,0 L6,3 L0,6 Z" fill="var(--text-dim)"/></marker>' +
      '</defs>';
    let etqHtml = '';
    datos.relaciones.forEach(r => {
      const a = pos.get(Number(r.pred)), b = pos.get(Number(r.suc));
      if (!a || !b) return;
      const m = mat(r.suc);
      const k = m ? estado(m).k : 'neutro';
      const color = k === 'listo' ? 'listo' : k === 'justo' ? 'justo' : k === 'bloqueado' ? 'bloqueado' : 'neutro';
      const x1 = a.x1, y1 = a.y1, x2 = b.x2 - 5, y2 = b.y2;
      const dx = Math.max(34, Math.abs(x2 - x1) * 0.45);
      const d = 'M' + x1 + ',' + y1 + ' C' + (x1 + dx) + ',' + y1 + ' ' + (x2 - dx) + ',' + y2 + ' ' + x2 + ',' + y2;
      const comp = CAD.porId.get(Number(r.pred));
      const enCadena = !!(compSel && comp && comp.key === compSel.key);
      s += '<path class="md-linea ' + color + (enCadena ? ' en-cadena' : '') + '" data-pred="' + r.pred + '" data-suc="' + r.suc + '" d="' + d + '" marker-end="url(#md-flecha-' + color + ')"/>';
      s += '<path class="md-linea-hit" data-pred="' + r.pred + '" data-suc="' + r.suc + '" d="' + d + '"/>';
      const mx = (a.x1 + x2) / 2, my = (y1 + y2) / 2;
      const txt = reqShort(r) + (r.retraso ? ' +' + r.retraso + ' d' : '');
      const predN = (mat(r.pred) || {}).nombre || '';
      const sucN = (mat(r.suc) || {}).nombre || '';
      const full = predN + ' → ' + sucN + ' · ' + reqTxt(r) + (r.retraso ? ' · +' + r.retraso + ' día' + (r.retraso === 1 ? '' : 's') + ' hábil' + (r.retraso === 1 ? '' : 'es') : '') + (r.nota ? ' · ' + r.nota : '');
      etqHtml += '<button type="button" class="md-etq-rel ' + color + (enCadena ? ' en-cadena' : '') + '" data-pred="' + r.pred + '" data-suc="' + r.suc + '" style="left:' + mx.toFixed(1) + 'px;top:' + my.toFixed(1) + 'px" title="' + esc(full) + '" aria-label="' + esc(full) + '">' + esc(txt) + '</button>';
    });
    svg.innerHTML = s;
    etqs.innerHTML = etqHtml;
    svg.querySelectorAll('.md-linea-hit').forEach(p => {
      const pr = Number(p.dataset.pred), su = Number(p.dataset.suc);
      p.addEventListener('mouseenter', () => resaltarRel(pr, su, true));
      p.addEventListener('mouseleave', () => resaltarRel(pr, su, false));
      p.addEventListener('click', () => seleccionar(su));
    });
    etqs.querySelectorAll('.md-etq-rel').forEach(b => {
      const pr = Number(b.dataset.pred), su = Number(b.dataset.suc);
      b.addEventListener('mouseenter', () => resaltarRel(pr, su, true));
      b.addEventListener('mouseleave', () => resaltarRel(pr, su, false));
      b.addEventListener('focus', () => resaltarRel(pr, su, true));
      b.addEventListener('blur', () => resaltarRel(pr, su, false));
      b.addEventListener('click', ev => { ev.stopPropagation(); seleccionar(su); });
    });
    aplicarFocoMapa();
  }
  function resaltarRel(pred, suc, on) {
    const sel = '[data-pred="' + pred + '"][data-suc="' + suc + '"]';
    document.querySelectorAll('#md-svg .md-linea' + sel + ', #md-svg .md-linea-hit' + sel + ', #md-etiquetas .md-etq-rel' + sel).forEach(el => el.classList.toggle('rel-hl', on));
    document.querySelectorAll('#md-carriles .md-card[data-id="' + pred + '"], #md-carriles .md-card[data-id="' + suc + '"]').forEach(el => el.classList.toggle('rel-fin', on));
  }
  function resaltar(id, on) {
    const comp = CAD.porId.get(Number(id));
    document.querySelectorAll('#md-carriles .md-card').forEach(c => {
      const cid = Number(c.dataset.id);
      const en = comp ? !!(CAD.porId.get(cid) && CAD.porId.get(cid).key === comp.key) : cid === Number(id);
      c.classList.toggle('hl', on && en);
      c.classList.toggle('dim', on && !en);
    });
    document.querySelectorAll('#md-svg .md-linea, #md-etiquetas .md-etq-rel').forEach(l => {
      const c = CAD.porId.get(Number(l.dataset.pred));
      const en = !!(comp && c && c.key === comp.key);
      l.classList.toggle('hl', on && en);
      l.classList.toggle('dim', on && !en);
    });
  }

  // ---------- foco por selección (persistente) + hover ----------
  // La selección atenúa lo que no pertenece a su cadena y destaca el material elegido y sus
  // relaciones directas. El hover (resaltar/resaltarRel) es temporal y no borra estos estados.
  function aplicarFocoMapa() {
    const selId = S.sel ? Number(S.sel) : null;
    const compSel = selId ? CAD.porId.get(selId) : null;
    const vecinos = new Set();
    if (selId) {
      relDe(selId).forEach(r => vecinos.add(Number(r.pred)));
      relA(selId).forEach(r => vecinos.add(Number(r.suc)));
    }
    document.querySelectorAll('#md-carriles .md-card, #md-movil .md-card, #md-sinconex-grid .md-card').forEach(c => {
      const id = Number(c.dataset.id);
      const esSel = selId === id;
      const comp = CAD.porId.get(id);
      const enComp = !!(compSel && comp && comp.key === compSel.key);
      c.classList.toggle('sel-foco', esSel);
      c.classList.toggle('sel-vecino', !esSel && enComp && vecinos.has(id));
      c.classList.toggle('sel-apagado', !!selId && !esSel && !enComp);
    });
    document.querySelectorAll('#md-svg .md-linea, #md-etiquetas .md-etq-rel').forEach(l => {
      const pr = Number(l.dataset.pred), su = Number(l.dataset.suc);
      const comp = CAD.porId.get(pr);
      const enComp = !!(compSel && comp && comp.key === compSel.key);
      l.classList.toggle('sel-rel', !!selId && (pr === selId || su === selId));
      l.classList.toggle('sel-apagado', !!selId && !enComp);
    });
  }

  // ---------- zoom y paneo del mapa (como el Editor) ----------
  let espacio = false, arrastre = null, bloqueaClic = false, gestoBase = null;
  const mapaVisible = () => {
    const sc = $('md-scroll'), lz = $('md-lienzo');
    return !!(S.vista === 'cadenas' && !S.esMovil && sc && lz && !sc.hidden && !lz.hidden);
  };
  function aplicarVista() {
    const lienzo = $('md-lienzo'); if (!lienzo) return;
    VISTA.k = Math.max(ZMIN, Math.min(ZMAX, VISTA.k || 1));
    lienzo.style.transform = 'translate(' + VISTA.x.toFixed(2) + 'px,' + VISTA.y.toFixed(2) + 'px) scale(' + VISTA.k.toFixed(4) + ')';
    const lbl = $('md-zoom-val');
    if (lbl) lbl.textContent = Math.round(VISTA.k * 100) + ' %';
  }
  function medidasMapa() {
    const sc = $('md-scroll'), lienzo = $('md-lienzo');
    if (!sc || !lienzo) return null;
    const W = Math.max(lienzo.offsetWidth, 10), H = Math.max(lienzo.offsetHeight, 10);
    const vw = sc.clientWidth, vh = sc.clientHeight;
    if (!W || !H || !vw || !vh) return null;
    return { sc, lienzo, W, H, vw, vh };
  }
  function kAjuste(m) {
    m = m || medidasMapa(); if (!m) return 1;
    const margen = 16;
    return Math.max(ZMIN, Math.min(1, (m.vw - margen * 2) / m.W, (m.vh - margen * 2) / m.H));
  }
  function ajustarVista() {
    const m = medidasMapa(); if (!m) return;
    const k = kAjuste(m);
    VISTA.k = k;
    VISTA.x = (m.vw - m.W * k) / 2;
    VISTA.y = (m.vh - m.H * k) / 2;
    VISTA.modo = 'auto';
    aplicarVista();
  }
  function zoomEn(cx, cy, k) {
    const sc = $('md-scroll'); if (!sc) return;
    const k0 = VISTA.k, k1 = Math.max(ZMIN, Math.min(ZMAX, k));
    if (Math.abs(k1 - k0) < 1e-4) return;
    const r = sc.getBoundingClientRect();
    const px = cx - r.left, py = cy - r.top;
    VISTA.x = px - (px - VISTA.x) * (k1 / k0);
    VISTA.y = py - (py - VISTA.y) * (k1 / k0);
    VISTA.k = k1; VISTA.modo = 'manual';
    aplicarVista();
  }
  function zoomCentro(k) {
    const sc = $('md-scroll'); if (!sc) return;
    const r = sc.getBoundingClientRect();
    zoomEn(r.left + r.width / 2, r.top + r.height / 2, k);
  }
  function dobleToque(cx, cy) {
    const kf = kAjuste();
    if (VISTA.k > kf * 1.25) { ajustarVista(); return; }
    zoomEn(cx, cy, Math.min(ZMAX, Math.max(VISTA.k * 2, 1)));
  }
  function okArrastre(ev) {
    if (ev.button === 1) return true;
    if (ev.button !== 0) return false;
    if (espacio) return true;
    if (ev.pointerType === 'touch' && !ev.isPrimary) return false;
    const t = ev.target;
    return !(t && t.closest && t.closest('.md-card, button, a, input, select, textarea, .md-etq-rel, .md-linea-hit'));
  }
  function iniciarMapa() {
    const sc = $('md-scroll'); if (!sc) return;
    const btnMenos = $('md-zoom-menos'), btnMas = $('md-zoom-mas'), btnFit = $('md-zoom-fit');
    if (btnMenos) btnMenos.addEventListener('click', () => zoomCentro(VISTA.k / 1.15));
    if (btnMas) btnMas.addEventListener('click', () => zoomCentro(VISTA.k * 1.15));
    if (btnFit) btnFit.addEventListener('click', ajustarVista);

    sc.addEventListener('wheel', ev => {
      if (!mapaVisible()) return;
      ev.preventDefault();
      const px = ev.deltaMode === 1 ? ev.deltaY * 16 : ev.deltaMode === 2 ? ev.deltaY * 400 : ev.deltaY;
      const f = Math.exp(-Math.max(-300, Math.min(300, px)) * (ev.ctrlKey ? 0.01 : 0.0018));
      zoomEn(ev.clientX, ev.clientY, VISTA.k * f);
    }, { passive: false });

    sc.addEventListener('auxclick', ev => { if (ev.button === 1 && mapaVisible()) ev.preventDefault(); });
    sc.addEventListener('pointerdown', ev => {
      if (!mapaVisible() || !okArrastre(ev)) return;
      if (espacio || ev.button === 1) ev.preventDefault();
      arrastre = { id: ev.pointerId, x: ev.clientX, y: ev.clientY, movido: false, bloquea: espacio || ev.button === 1 };
      try { sc.setPointerCapture(ev.pointerId); } catch (_) { }
    }, { passive: false });
    sc.addEventListener('pointermove', ev => {
      if (!arrastre || ev.pointerId !== arrastre.id) return;
      const dx = ev.clientX - arrastre.x, dy = ev.clientY - arrastre.y;
      if (!arrastre.movido) {
        if (Math.abs(dx) + Math.abs(dy) < 4) return;
        arrastre.movido = true;
        document.body.classList.add('md-paneando');
      }
      arrastre.x = ev.clientX; arrastre.y = ev.clientY;
      VISTA.x += dx; VISTA.y += dy; VISTA.modo = 'manual';
      aplicarVista();
    });
    const finArrastre = ev => {
      if (!arrastre || (ev && ev.pointerId !== arrastre.id)) return;
      const movido = arrastre.movido, bloquea = arrastre.bloquea;
      try { sc.releasePointerCapture(arrastre.id); } catch (_) { }
      arrastre = null;
      document.body.classList.remove('md-paneando');
      if (movido || bloquea) {
        bloqueaClic = true;
        setTimeout(() => { bloqueaClic = false; }, 70);
      }
    };
    sc.addEventListener('pointerup', finArrastre);
    sc.addEventListener('pointercancel', finArrastre);

    // Clic en el fondo vacío: quita la selección. Si el clic viene de un paneo, se ignora.
    sc.addEventListener('click', ev => {
      if (bloqueaClic) { ev.stopPropagation(); ev.preventDefault(); return; }
      const t = ev.target;
      if (t && t.closest && t.closest('.md-card, button, a, input, select, textarea, .md-etq-rel, .md-linea-hit')) return;
      if (S.sel) { S.sel = null; pintar(); }
    }, true);

    // Gestos táctiles: pellizco, dos dedos y doble toque, con el punto bajo los dedos fijo.
    if (window.GestosLienzo) {
      window.GestosLienzo.montar(sc, {
        zoomActual: () => VISTA.k, min: ZMIN, max: ZMAX,
        alInicio: ({ cx, cy }) => {
          arrastre = null;
          document.body.classList.remove('md-paneando');
          const r = sc.getBoundingClientRect();
          gestoBase = { k0: VISTA.k, x0: VISTA.x, y0: VISTA.y, cx0: cx, cy0: cy, r: r };
        },
        alMover: ({ z, cx, cy }) => {
          if (!gestoBase) return;
          const gb = gestoBase, r = gb.r;
          const px = gb.cx0 - r.left, py = gb.cy0 - r.top;
          const docX = (px - gb.x0) / gb.k0, docY = (py - gb.y0) / gb.k0;
          VISTA.k = Math.max(ZMIN, Math.min(ZMAX, z));
          VISTA.x = (cx - r.left) - docX * VISTA.k;
          VISTA.y = (cy - r.top) - docY * VISTA.k;
          VISTA.modo = 'manual';
          aplicarVista();
        },
        alFin: () => { gestoBase = null; },
        alDobleToque: (cx, cy) => { if (mapaVisible()) dobleToque(cx, cy); },
      });
    }

    document.addEventListener('keydown', ev => {
      if (ev.code !== 'Space' || ev.repeat) return;
      const ae = document.activeElement;
      if (ae && ae.closest && ae.closest('input, textarea, select, button, a, [contenteditable="true"]')) return;
      if (document.querySelector('.modal-overlay.abierto') || !mapaVisible()) return;
      ev.preventDefault();
      espacio = true;
      document.body.classList.add('md-espacio');
    });
    document.addEventListener('keyup', ev => {
      if (ev.code !== 'Space') return;
      espacio = false;
      document.body.classList.remove('md-espacio');
    });
    window.addEventListener('blur', () => {
      espacio = false; arrastre = null;
      document.body.classList.remove('md-espacio', 'md-paneando');
    });
  }

  // ---------- vista móvil (cadenas verticales) ----------
  function pintarMovil(comps) {
    const cont = $('md-movil');
    cont.innerHTML = '';
    comps.forEach(c => {
      const sec = document.createElement('section');
      sec.className = 'md-movil-cadena'; sec.dataset.cadena = c.key;
      const aislada = S.aislar && S.aislarKey === c.key;
      let html = '<div class="md-movil-cab"><div><span class="md-carril-eyebrow">Cadena ' + c.n + '</span><strong>' + esc(c.resumen) + '</strong>' +
        (c.sub ? '<small class="text-muted">' + esc(c.sub) + '</small>' : '') + '</div><div class="md-movil-cab-acc"><span class="md-movil-cuenta">' + c.materiales.length + '</span>' +
        (!aislada ? '<button type="button" class="md-movil-aislar" data-aislar="' + c.key + '" title="Ver solo esta cadena" aria-label="Aislar cadena"><i class="fa-solid fa-filter"></i></button>' : '') +
        '</div></div>';
      c.niveles.forEach((nv, idx) => {
        const sucIds = new Set(nv.materiales.map(m => m.id));
        const relsNivel = c.rels.filter(r => sucIds.has(r.suc));
        if (idx > 0 && relsNivel.length) {
          html += '<div class="md-movil-conectores">';
          nv.materiales.forEach(m => {
            const rs = relsNivel.filter(r => r.suc === m.id);
            if (!rs.length) return;
            html += '<div class="md-movil-conector"><span class="md-movil-conector-tit"><i class="fa-solid fa-arrow-down-long"></i> Para <b>' + esc(m.nombre) + '</b></span><div class="md-movil-rels">' +
              rs.map(r => {
                const o = mat(r.pred); if (!o) return '';
                const eo = estado(o);
                const label = reqShort(r) + (r.retraso ? ' +' + r.retraso + ' d' : '');
                return '<button type="button" class="md-movil-rel ' + eo.k + '" data-ir="' + o.id + '" title="Ver ' + esc(o.nombre) + '"><span class="md-dot ' + eo.k + '"></span><span><b>' + esc(o.nombre) + '</b><small>' + esc(label) + '</small></span></button>';
              }).join('') + '</div></div>';
          });
          html += '</div>';
        }
        html += '<div class="md-movil-nivel"><div class="md-movil-paso">Paso ' + (idx + 1) + '</div><div class="md-movil-cards" data-nivel="' + nv.nivel + '"></div></div>';
      });
      sec.innerHTML = html;
      c.niveles.forEach(nv => {
        const contNv = sec.querySelector('.md-movil-cards[data-nivel="' + nv.nivel + '"]');
        if (contNv) nv.materiales.forEach(m => contNv.append(tarjeta(m, { movil: true })));
      });
      cont.append(sec);
    });
  }

  // ---------- sin conexiones ----------
  function pintarSinConex(sueltos, compsCount) {
    const sec = $('md-sinconex'), grid = $('md-sinconex-grid'), btn = $('md-sinconex-toggle');
    if (!sueltos.length) { sec.hidden = true; grid.innerHTML = ''; return; }
    sec.hidden = false;
    $('md-sinconex-n').textContent = sueltos.length;
    grid.innerHTML = '';
    sueltos.forEach(m => grid.append(tarjeta(m, { mini: true })));
    const abierto = S.verSin || (filtrando() && compsCount === 0) || (S.conectar && !datos.relaciones.length);
    grid.hidden = !abierto;
    btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
    sec.classList.toggle('abierto', abierto);
  }

  // ---------- barra de foco de cadena ----------
  function pintarFoco() {
    const el = $('md-foco');
    if (S.vista !== 'cadenas') { el.hidden = true; el.innerHTML = ''; return; }
    const compAislada = S.aislar ? CAD.comps.find(c => c.key === S.aislarKey) : null;
    const compSel = S.sel ? CAD.porId.get(Number(S.sel)) : null;
    if (compAislada) {
      el.hidden = false;
      el.innerHTML = '<div class="md-foco-txt"><span class="md-carril-eyebrow">Cadena aislada</span><strong><i class="fa-solid fa-filter"></i> ' + esc(compAislada.resumen) + '</strong></div>' +
        '<button type="button" class="btn btn-ghost btn-sm" data-foco="todas"><i class="fa-solid fa-diagram-project"></i> Ver todas las cadenas</button>';
    } else if (!S.esMovil && compSel && compSel.ids.size > 1) {
      el.hidden = false;
      el.innerHTML = '<div class="md-foco-txt"><span class="md-carril-eyebrow">Cadena seleccionada</span><strong>' + esc(compSel.resumen) + '</strong></div>' +
        '<button type="button" class="btn btn-ghost btn-sm" data-foco="aislar" data-cadena="' + compSel.key + '"><i class="fa-solid fa-filter"></i> Aislar cadena</button>';
    } else { el.hidden = true; el.innerHTML = ''; }
  }
  function aislarCadena(key) {
    if (!key || !CAD.comps.some(c => c.key === key)) return;
    S.aislar = true; S.aislarKey = key; S.verSin = false; S.resetScroll = true;
    const compSel = S.sel ? CAD.porId.get(Number(S.sel)) : null;
    if (S.sel && (!compSel || compSel.key !== key)) S.sel = null;
    pintar();
  }
  function salirDeAislar() {
    if (!S.aislar && !S.aislarKey) return;
    S.aislar = false; S.aislarKey = null; S.resetScroll = true;
    pintar();
  }

  // ---------- lista ----------
  function pintarLista() {
    $('md-tablero').hidden = true; $('md-lista').hidden = false;
    pintarFoco();
    const lista = datos.materiales.filter(m => COINCIDE(m) && (!S.solo || m.requiere || m.requerido_por));
    const cuerpo = $('md-lista-cuerpo');
    if (!lista.length) {
      cuerpo.innerHTML = '<tr><td colspan="9"><div class="md-lista-vacio"><i class="fa-solid fa-magnifying-glass"></i><p class="text-muted">No hay materiales que coincidan con los filtros.</p>' +
        (tieneFiltro() ? '<button type="button" class="btn btn-ghost btn-sm" data-limpiar-filtros><i class="fa-solid fa-filter-circle-xmark"></i> Limpiar filtros</button>' : '') + '</div></td></tr>';
      const bl = cuerpo.querySelector('[data-limpiar-filtros]'); if (bl) bl.addEventListener('click', limpiarFiltros);
      return;
    }
    const relChips = (rels, tipo) => {
      if (!rels.length) return '<span class="text-muted">—</span>';
      const max = 2;
      const items = rels.slice(0, max).map(r => {
        const otro = mat(tipo === 'pred' ? r.pred : r.suc); if (!otro) return '';
        const eo = estado(otro);
        const req = (D.requisitos[r.requisito] || r.requisito).toLowerCase();
        const extra = r.retraso ? ' · +' + r.retraso + ' d' : '';
        const title = tipo === 'pred'
          ? otro.nombre + ' debe estar ' + req + extra + ' antes'
          : otro.nombre + ' necesita este material ' + req + extra;
        return '<button type="button" class="md-relchip ' + eo.k + '" data-ir="' + otro.id + '" title="' + esc(title) + '"><i class="md-dot ' + eo.k + '"></i>' + esc(otro.nombre) + '</button>';
      }).join('');
      const mas = rels.length > max ? '<span class="md-relchip-mas" title="' + esc(rels.slice(max).map(r => (mat(tipo === 'pred' ? r.pred : r.suc) || {}).nombre || '').join(', ')) + '">+' + (rels.length - max) + '</span>' : '';
      return '<div class="md-relchips">' + items + mas + '</div>';
    };
    cuerpo.innerHTML = lista.map(m => {
      const e = estado(m);
      return '<tr data-id="' + m.id + '" class="' + (m.id === S.sel ? 'sel' : '') + '">' +
        '<td><div class="md-lista-mat">' + foto(m) + '<span><strong>' + esc(m.nombre) + '</strong><small>' + esc(m.referencia || '') + '</small></span></div></td>' +
        '<td class="hide-m">' + esc(m.especialidad || '—') + '</td>' +
        '<td class="hide-m">' + pillCompra(m) + '</td>' +
        '<td class="hide-m">' + pillEntrega(m) + '</td>' +
        '<td>' + relChips(relDe(m.id), 'pred') + '</td>' +
        '<td>' + relChips(relA(m.id), 'succ') + '</td>' +
        '<td>' + (m.disponible ? fmt(m.disponible) : '<span class="text-muted">—</span>') + '</td>' +
        '<td class="hide-m">' + (m.necesidad ? fmt(m.necesidad) : '—') + '</td>' +
        '<td><span class="md-estado ' + e.k + '"><i class="md-dot ' + e.k + '"></i> ' + esc(e.t) + '</span></td>' +
        '</tr>';
    }).join('');
    cuerpo.querySelectorAll('tr[data-id]').forEach(tr => tr.addEventListener('click', ev => {
      const ir = ev.target.closest('[data-ir]');
      if (ir) { ev.stopPropagation(); seleccionar(Number(ir.dataset.ir)); return; }
      seleccionar(Number(tr.dataset.id));
    }));
  }

  // ---------- panel de ruta ----------
  function pintarPanel() {
    const p = $('md-panel'), velo = $('md-panel-velo');
    const abrirHoja = !!(S.esMovil && S.sel && mat(S.sel));
    if (velo) velo.hidden = !abrirHoja;
    document.body.classList.toggle('md-hoja-abierta', abrirHoja);
    if (!S.sel || !mat(S.sel)) {
      p.className = 'suite-panel md-panel vacio';
      p.innerHTML = '<div class="md-panel-vacio"><span class="md-panel-vacio-ico"><i class="fa-solid fa-route"></i></span><h3>Ruta del material</h3>' +
        '<p class="text-muted">Elige un material en el mapa para ver qué necesita antes, qué materiales dependen de él y qué actividades lo usan.</p></div>';
      return;
    }
    p.className = 'suite-panel md-panel';
    const m = mat(S.sel), e = estado(m), reqs = relDe(m.id), deps = relA(m.id);
    const bloqueo = m.bloqueado
      ? '<div class="md-panel-alerta"><i class="fa-solid fa-triangle-exclamation"></i><div><strong>No se puede programar todavía</strong><span>' + esc(m.motivos.join(' · ') || 'Sin fecha de entrega') + '</span></div></div>'
      : '';
    const filaRel = (r, tipo) => {
      const otro = mat(tipo === 'req' ? r.pred : r.suc);
      if (!otro) return '';
      const eo = estado(otro);
      const req = (D.requisitos[r.requisito] || r.requisito).toLowerCase();
      const ret = r.retraso ? ' · +' + r.retraso + ' d' : '';
      const sub = tipo === 'req'
        ? 'Debe estar ' + req + ret + ' antes de usar este material'
        : 'Necesita este material ' + req + ret;
      return '<div class="md-rel-item">' +
        '<button type="button" class="md-rel" data-ir="' + otro.id + '" title="Ver ' + esc(otro.nombre) + ' en el mapa">' + foto(otro) +
        '<span class="md-rel-txt"><strong>' + esc(otro.nombre) + '</strong><small>' + esc(sub) + '</small>' + (r.nota ? '<em class="md-rel-nota">' + esc(r.nota) + '</em>' : '') + '</span>' +
        '<span class="md-rel-fin"><i class="md-dot ' + eo.k + '" title="' + esc(eo.t) + '"></i></span></button>' +
        (tipo === 'req' && esEditor ? '<button type="button" class="md-rel-quitar" data-quitar="' + r.id + '" title="Quitar prerrequisito" aria-label="Quitar prerrequisito ' + esc(otro.nombre) + '"><i class="fa-solid fa-xmark"></i></button>' : '') +
        '</div>';
    };
    const chipRuta = (r, tipo) => {
      const otro = mat(tipo === 'req' ? r.pred : r.suc); if (!otro) return '';
      const eo = estado(otro);
      return '<button type="button" class="md-ruta-chip ' + eo.k + '" data-ir="' + otro.id + '" title="' + esc(otro.nombre + ' · ' + eo.t) + '"><i class="md-dot ' + eo.k + '"></i><span>' + esc(otro.nombre) + '</span></button>';
    };
    const rutaHtml = '<div class="md-ruta" aria-label="Ruta de dependencias de ' + esc(m.nombre) + '">' +
      '<div class="md-ruta-fila"><span class="md-ruta-rot">Necesita antes</span><div class="md-ruta-chips">' + (reqs.length ? reqs.map(r => chipRuta(r, 'req')).join('') : '<span class="md-ruta-vacio">Ninguno</span>') + '</div></div>' +
      '<div class="md-ruta-conector"><i class="fa-solid fa-arrow-down-long"></i></div>' +
      '<div class="md-ruta-este"><i class="fa-solid fa-cube"></i><div><span>Este material</span><strong>' + esc(m.nombre) + '</strong></div></div>' +
      '<div class="md-ruta-conector"><i class="fa-solid fa-arrow-down-long"></i><span>Lo necesitan después</span></div>' +
      '<div class="md-ruta-fila"><span class="md-ruta-rot">Después</span><div class="md-ruta-chips">' + (deps.length ? deps.map(r => chipRuta(r, 'dep')).join('') : '<span class="md-ruta-vacio">Ninguno</span>') + '</div></div>' +
      '</div>';
    const acts = m.actividades.length
      ? m.actividades.map(a => '<div class="md-act"><span class="md-act-cod">' + esc(a.codigo) + '</span><div><strong>' + esc(a.nombre) + '</strong><small>' + esc(a.partida) + ' · ' + fmt(a.inicio) + ' → ' + fmt(a.fin) + '</small></div><span class="md-pill ' + (a.rol === 'instala' ? 'ok' : '') + '">' + esc(D.roles[a.rol] || a.rol) + '</span></div>').join('')
      : '<p class="text-muted text-sm">Este material no está ligado a ninguna actividad. Usa «Sugerir actividades» para proponer una.</p>';
    const fecha = (t, v, k, extra = '') => '<div class="md-fecha ' + k + '"><span>' + esc(t) + '</span><strong>' + (v ? fmt(v) : '—') + '</strong>' + extra + '</div>';
    let diasTarde = 0;
    if (!m.entrega_real && m.disponible && m.necesidad && m.disponible > m.necesidad) diasTarde = Math.max(1, Math.round((Date.parse(m.disponible) - Date.parse(m.necesidad)) / 86400000));
    const avisoTarde = diasTarde ? '<em class="md-fecha-tarde">' + diasTarde + ' día' + (diasTarde === 1 ? '' : 's') + ' tarde</em>' : '';

    p.innerHTML =
      '<div class="md-panel-cab">' + foto(m) + '<div><span class="md-carril-eyebrow">Ruta del material</span><h3>' + esc(m.nombre) + '</h3><small>' + esc(m.referencia || 'Sin referencia') + ' · ' + esc(m.especialidad || 'Sin especialidad') + '</small></div><button type="button" class="btn btn-ghost btn-sm md-panel-cerrar" id="md-panel-cerrar" aria-label="Cerrar panel"><i class="fa-solid fa-xmark"></i></button></div>' +
      '<div class="md-panel-estado"><span class="md-estado ' + e.k + '"><i class="md-dot ' + e.k + '"></i> ' + esc(e.t) + '</span>' + pillCompra(m) + pillEntrega(m) + '</div>' +
      bloqueo +
      rutaHtml +
      '<div class="md-fechas">' + fecha('Disponible desde', m.disponible, diasTarde ? 'justo' : e.k) + fecha('Se necesita el', m.necesidad, '', avisoTarde) + fecha('Instalado', m.instalado, '') + '</div>' +
      (esEditor ? '<div class="md-panel-acciones"><button type="button" class="btn btn-sm btn-primary" id="md-panel-agregar"><i class="fa-solid fa-link"></i> Agregar prerrequisito</button><a class="btn btn-sm btn-ghost" href="/materiales/editar?proyecto=' + D.proyecto + '&id=' + m.id + '"><i class="fa-solid fa-pen"></i> Editar material</a></div>' : '') +
      '<div class="md-seccion"><div class="md-seccion-cab"><h4><i class="fa-solid fa-arrow-down-long"></i> Necesita antes <span>' + reqs.length + '</span></h4></div>' +
        (reqs.length ? '<div class="md-rel-lista">' + reqs.map(r => filaRel(r, 'req')).join('') + '</div>' : '<p class="text-muted text-sm">No requiere otros materiales. Es el primero de su cadena.</p>') + '</div>' +
      '<div class="md-seccion"><div class="md-seccion-cab"><h4><i class="fa-solid fa-arrow-up-long"></i> Lo necesitan después <span>' + deps.length + '</span></h4></div>' +
        (deps.length ? '<div class="md-rel-lista">' + deps.map(r => filaRel(r, 'dep')).join('') + '</div>' : '<p class="text-muted text-sm">Ningún material depende de este todavía.</p>') + '</div>' +
      '<div class="md-seccion"><div class="md-seccion-cab"><h4><i class="fa-solid fa-list-check"></i> Actividades que lo usan <span>' + m.actividades.length + '</span></h4></div><div class="md-acts">' + acts + '</div></div>';

    const cerrar = p.querySelector('#md-panel-cerrar');
    if (cerrar) cerrar.addEventListener('click', () => { S.sel = null; pintar(); });
    const ag = p.querySelector('#md-panel-agregar');
    if (ag) ag.addEventListener('click', () => abrirConectar(m.id, null));
    p.querySelectorAll('[data-ir]').forEach(b => b.addEventListener('click', ev => {
      ev.stopPropagation();
      seleccionar(Number(b.dataset.ir));
    }));
    p.querySelectorAll('[data-quitar]').forEach(x => {
      x.addEventListener('click', async ev => {
        ev.stopPropagation();
        if (!await window.confirmarModal({ titulo: '¿Quitar este requisito?', mensaje: 'La dependencia se elimina del material.', aceptar: 'Quitar', icono: 'fa-link-slash' })) return;
        const d = await api('eliminar', { id: x.dataset.quitar });
        if (d) { toast('Requisito eliminado'); pintar(); }
      });
    });
  }

  // ---------- conectar ----------
  function abrirConectar(sucId, predInicial) {
    if (!esEditor) return;
    S.modalSuc = sucId;
    S.modalSel = new Map();
    if (predInicial) S.modalSel.set(Number(predInicial), { requisito: 'entrega', retraso: 0 });
    const m = mat(sucId);
    const $suc = $('md-mc-suc');
    if ($suc) $suc.innerHTML = foto(m) + '<div class="md-mc-suc-txt"><span class="md-carril-eyebrow">Este material necesita antes a</span><strong>' + esc(m.nombre) + '</strong><small>' + esc(m.referencia || m.especialidad || '') + '</small></div>';
    if ($('md-mc-buscar')) $('md-mc-buscar').value = '';
    const tst = $('md-toast'); if (tst) tst.classList.remove('visible');
    pintarModalLista();
    pintarModalSel();
    abrirModal('md-modal-conectar');
    setTimeout(() => { const b = $('md-mc-buscar'); if (b) b.focus(); }, 80);
  }

  function creariaCiclo(suc, pred) {
    const visto = new Set([Number(suc)]), pila = [Number(suc)];
    while (pila.length) {
      const x = pila.pop();
      if (x === Number(pred)) return true;
      relA(x).forEach(r => { const y = Number(r.suc); if (!visto.has(y)) { visto.add(y); pila.push(y); } });
    }
    return false;
  }

  function pintarModalLista() {
    const inp = $('md-mc-buscar'); if (!inp) return;
    const q = inp.value.trim().toLowerCase();
    const suc = S.modalSuc;
    const existentes = new Map(relDe(suc).map(r => [Number(r.pred), r]));
    const ciclos = new Set();
    datos.materiales.forEach(m => { if (m.id !== suc && !existentes.has(m.id) && creariaCiclo(suc, m.id)) ciclos.add(m.id); });
    const lista = datos.materiales.filter(m => m.id !== suc && !S.modalSel.has(m.id) && (!q || ((m.nombre || '') + ' ' + (m.referencia || '') + ' ' + (m.especialidad || '')).toLowerCase().includes(q)));
    $('md-mc-lista').innerHTML = lista.length
      ? lista.map(m => {
          const e = estado(m), ya = existentes.has(m.id), ciclo = ciclos.has(m.id);
          return '<button type="button" class="md-mc-item' + (ciclo ? ' md-mc-ciclo' : '') + '" data-add="' + m.id + '"' + (ciclo ? ' disabled' : '') + ' title="' + (ciclo ? 'Crearía un ciclo de dependencias' : ya ? 'Ya conectado · pulsa para editar requisito o retraso' : 'Agregar como prerrequisito') + '">' + foto(m) +
            '<span class="md-mc-txt"><strong>' + esc(m.nombre) + '</strong><small>' + esc(m.especialidad || m.referencia || '') + '</small></span>' +
            '<span class="md-dot ' + e.k + '" title="' + esc(e.t) + '"></span>' + (ciclo ? '<span class="md-pill danger">Ciclo</span>' : ya ? '<span class="md-pill">Ya conectado</span>' : '<i class="fa-solid fa-plus"></i>') + '</button>';
        }).join('')
      : '<p class="text-muted text-sm">No hay materiales que coincidan.</p>';
    $('md-mc-lista').querySelectorAll('[data-add]').forEach(b => b.addEventListener('click', () => {
      const id = Number(b.dataset.add);
      if (creariaCiclo(S.modalSuc, id)) { toast('Esa relación crearía un ciclo', 'warn'); return; }
      const rel = relDe(S.modalSuc).find(r => Number(r.pred) === id);
      S.modalSel.set(id, { requisito: rel ? rel.requisito : 'entrega', retraso: rel ? Number(rel.retraso || 0) : 0 });
      pintarModalLista(); pintarModalSel();
    }));
  }

  function reglaRel(m, v, suc) {
    const req = (D.requisitos[v.requisito] || v.requisito).toLowerCase();
    const dias = Number(v.retraso || 0);
    return m.nombre + ' debe estar ' + req + (dias > 0 ? ' y sumar ' + dias + ' día' + (dias === 1 ? '' : 's') + ' de retraso' : '') + ' antes de usar ' + (suc ? suc.nombre : 'este material');
  }

  function pintarModalSel() {
    const sel = [...S.modalSel.entries()];
    const btn = $('md-mc-guardar');
    if (!sel.length) {
      $('md-mc-sel').innerHTML = '<p class="text-muted text-sm">Aún no has elegido ningún material. Puedes marcar varios.</p>';
      if (btn) btn.disabled = true;
      return;
    }
    if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-link"></i> Conectar (' + sel.length + ')'; }
    const suc = mat(S.modalSuc);
    $('md-mc-sel').innerHTML = '<h4>Seleccionados <span>' + sel.length + '</span></h4>' + sel.map(([id, v]) => {
      const m = mat(id);
      if (!m) return '';
      return '<div class="md-mc-fila" data-fila="' + id + '">' + foto(m) + '<strong>' + esc(m.nombre) + '</strong>' +
        '<label>Requisito <select data-req="' + id + '">' + Object.entries(D.requisitos).map(([k, t]) => '<option value="' + k + '"' + (v.requisito === k ? ' selected' : '') + '>' + esc(t) + '</option>').join('') + '</select></label>' +
        '<label>Días de retraso <input type="number" min="0" max="365" value="' + Number(v.retraso || 0) + '" data-ret="' + id + '"></label>' +
        '<button type="button" class="btn btn-ghost btn-sm" data-quitar-sel="' + id + '" aria-label="Quitar de la selección"><i class="fa-solid fa-xmark"></i></button>' +
        '<small class="md-mc-regla" data-regla="' + id + '">' + esc(reglaRel(m, v, suc)) + '</small></div>';
    }).join('');
    $('md-mc-sel').querySelectorAll('[data-req]').forEach(s => s.addEventListener('change', () => {
      const id = Number(s.dataset.req), v = S.modalSel.get(id); if (!v) return;
      v.requisito = s.value;
      const rl = $('md-mc-sel').querySelector('[data-regla="' + id + '"]'); const m = mat(id);
      if (rl && m) rl.textContent = reglaRel(m, v, mat(S.modalSuc));
    }));
    $('md-mc-sel').querySelectorAll('[data-ret]').forEach(i => i.addEventListener('change', () => {
      const id = Number(i.dataset.ret), v = S.modalSel.get(id); if (!v) return;
      v.retraso = Math.max(0, Math.min(365, Number(i.value) || 0));
      i.value = v.retraso;
      const rl = $('md-mc-sel').querySelector('[data-regla="' + id + '"]'); const m = mat(id);
      if (rl && m) rl.textContent = reglaRel(m, v, mat(S.modalSuc));
    }));
    $('md-mc-sel').querySelectorAll('[data-quitar-sel]').forEach(b => b.addEventListener('click', () => {
      S.modalSel.delete(Number(b.dataset.quitarSel)); pintarModalLista(); pintarModalSel();
    }));
  }

  async function guardarConexion() {
    const items = [...S.modalSel.entries()].map(([pred, v]) => ({ pred, requisito: v.requisito, retraso: Number(v.retraso) || 0 }));
    if (!items.length) return;
    const btn = $('md-mc-guardar'); btn.disabled = true;
    const d = await api('guardar-varios', { suc: S.modalSuc, items });
    btn.disabled = false;
    if (d) {
      cerrarModal('md-modal-conectar');
      toast(d.errores && d.errores.length ? (d.guardadas + ' guardada(s); ' + d.errores.join(' · ')) : d.guardadas + ' relación(es) guardada(s)', d.errores && d.errores.length ? 'warn' : 'ok');
      S.sel = S.modalSuc; S.aislar = false; S.aislarKey = null;
      pintar(); enfocarSeleccion();
    }
  }

  // ---------- modos y filtros ----------
  async function cambiarModo(modo) {
    if (!esEditor) return;
    const d = await api('modo', { modo });
    if (d) { toast('Modo: ' + modo); pintar(); }
  }
  function limpiarFiltros() {
    S.q = ''; S.esp = ''; S.estado = ''; S.solo = false; S.verSin = false; S.aislar = false; S.aislarKey = null; S.resetScroll = true;
    pintar();
  }
  function cancelarConectar() {
    S.conectar = false; S.origen = null; pintar();
  }

  // ---------- reprogramación ----------
  async function abrirPrevia() {
    const d = await api('previa');
    if (!d) return;
    S.previa = d;
    const c = d.cambios || [], b = d.bloqueadas || [];
    let html = '';
    if (c.length) {
      html += '<h4><i class="fa-solid fa-calendar-check"></i> Se moverían ' + c.length + ' actividad(es)</h4><div class="tabla-wrapper" style="max-height:34vh;overflow:auto"><table class="tabla"><thead><tr><th>Actividad</th><th>Inicio actual</th><th>Nuevo inicio</th><th>Fin nuevo</th><th class="num">Días</th><th class="hide-m">Motivo</th></tr></thead><tbody>' +
        c.map(x => '<tr><td><strong>' + esc(x.codigo) + '</strong> ' + esc(x.nombre) + '</td><td>' + fmt(x.inicio) + '</td><td><strong>' + fmt(x.nuevoInicio) + '</strong></td><td>' + fmt(x.nuevoFin) + '</td><td class="num">+' + x.dias + '</td><td class="hide-m text-sm">' + esc((x.motivos || []).join(' · ')) + '</td></tr>').join('') + '</tbody></table></div>';
    } else {
      html += '<p class="text-muted"><i class="fa-solid fa-circle-check"></i> Ninguna actividad necesita moverse por materiales.</p>';
    }
    if (b.length) {
      html += '<h4 class="md-mp-sub"><i class="fa-solid fa-triangle-exclamation"></i> ' + b.length + ' actividad(es) bloqueada(s) sin fecha</h4><div class="md-mp-bloq">' +
        b.map(x => '<div><strong>' + esc(x.codigo) + ' ' + esc(x.nombre) + '</strong><small>' + esc((x.motivos || []).join(' · ')) + '</small></div>').join('') + '</div>';
    }
    if (datos.modo !== 'automatico' && c.length) html += '<p class="md-nota"><i class="fa-solid fa-circle-info"></i> El modo actual es <strong>' + esc(datos.modo) + '</strong>. Para aplicar los cambios, cambia a «Automático».</p>';
    $('md-mp-cuerpo').innerHTML = html;
    $('md-mp-txt').textContent = c.length ? 'Revisa el antes y el después. Nada cambia hasta que apliques.' : 'Vista previa del efecto de las dependencias de materiales.';
    const ap = $('md-mp-aplicar');
    if (ap) ap.disabled = !(datos.modo === 'automatico' && c.length > 0);
    abrirModal('md-modal-previa');
  }
  async function aplicarPrevia() {
    const d = await api('aplicar');
    if (!d) return;
    cerrarModal('md-modal-previa');
    toast(d.movidas + ' actividad(es) reprogramada(s)');
    pintar();
  }
  async function deshacer() {
    if (!await window.confirmarModal({ titulo: '¿Restaurar las fechas?', mensaje: 'Se devuelven las fechas anteriores a la última reprogramación.', aceptar: 'Restaurar', icono: 'fa-clock-rotate-left' })) return;
    const d = await api('deshacer');
    if (d) { toast(d.restauradas + ' actividad(es) restaurada(s)'); pintar(); }
  }

  // ---------- sugerencias ----------
  async function abrirSugerencias() {
    $('md-ms-cuerpo').innerHTML = '<p class="text-muted">Calculando sugerencias…</p>';
    abrirModal('md-modal-sugerencias');
    const d = await apiGet('sugerencias');
    if (!d) { $('md-ms-cuerpo').innerHTML = '<p class="text-muted">No se pudieron calcular las sugerencias.</p>'; return; }
    S.sug = d.sugerencias;
    S.relSel = new Set(S.sug.relaciones.map((_, i) => i));
    S.actSel = new Set();
    $('md-ms-nrel').textContent = S.sug.relaciones.length;
    $('md-ms-nact').textContent = S.sug.actividades.length;
    pintarSugerencias();
  }
  function pintarSugerencias() {
    const sb = S.sug;
    if (!sb) return;
    const tab = S.sugTab;
    const todos = tab === 'rel' ? (sb.relaciones.length > 0 && S.relSel.size === sb.relaciones.length) : (sb.actividades.length > 0 && S.actSel.size === sb.actividades.length);
    const selector = '<label class="md-sug-todos"><input type="checkbox" id="md-ms-todos"' + (todos ? ' checked' : '') + '> Seleccionar todas</label>';
    $('md-ms-cuerpo').innerHTML = tab === 'rel' ? (sb.relaciones.length
      ? selector + '<p class="text-muted text-sm">Relaciones entre actividades que ya existen. Se crearían como <strong>Fin → inicio</strong> en Dependencias de obra.</p><div class="md-sug-lista">' +
        sb.relaciones.map((r, i) => '<label class="md-sug"><input type="checkbox" data-rel="' + i + '"' + (S.relSel.has(i) ? ' checked' : '') + '><span class="md-sug-txt"><strong>' + esc(r.pred_codigo + ' · ' + r.pred_nombre) + '</strong><i class="fa-solid fa-arrow-right"></i><strong>' + esc(r.suc_codigo + ' · ' + r.suc_nombre) + '</strong><small>' + esc(r.motivo) + '</small></span></label>').join('') + '</div>'
      : '<p class="text-muted"><i class="fa-solid fa-circle-check"></i> ' + (datos.relaciones.length ? 'No hay relaciones nuevas que sugerir entre actividades existentes.' : 'Primero conecta materiales en el tablero; con las cadenas se pueden sugerir relaciones.') + '</p>')
      : (sb.actividades.length
        ? selector + '<p class="text-muted text-sm">Actividades para materiales de las cadenas que todavía no tienen ninguna. Marca las que quieras crear y edita el nombre, la partida, la duración o la fecha.</p><div class="md-sug-lista">' +
          sb.actividades.map((a, i) => '<div class="md-sug md-sug-act"><input type="checkbox" data-act="' + i + '"' + (S.actSel.has(i) ? ' checked' : '') + '>' +
            '<div class="md-sug-txt"><div class="md-sug-campos"><label>Nombre <input type="text" data-campo="nombre" data-i="' + i + '" value="' + esc(a.nombre) + '"></label>' +
            '<label>Partida <select data-campo="partida_id" data-i="' + i + '">' + sb.partidas.map(p => '<option value="' + p.id + '"' + (Number(a.partida_id) === Number(p.id) ? ' selected' : '') + '>' + esc(p.codigo + ' · ' + p.nombre) + '</option>').join('') + '</select></label>' +
            '<label>Duración <input type="number" min="1" max="365" data-campo="duracion_dias" data-i="' + i + '" value="' + Number(a.duracion_dias || 1) + '"></label>' +
            '<label>Inicio <input type="date" data-campo="fecha_inicio" data-i="' + i + '" value="' + esc(a.fecha_inicio || '') + '"></label></div>' +
            '<small>' + esc(a.material + ' · ' + (a.motivo || '')) +
              (a.pred_ids && a.pred_ids.length ? ' · después de ' + a.pred_ids.map(id => esc((datos.actividades.find(x => x.id === id) || {}).codigo || ('#' + id))).join(', ') : (a.pred_materiales && a.pred_materiales.length ? ' · después de ' + a.pred_materiales.length + ' material(es) prerrequisito' : '')) +
              (a.sucesoras_ids && a.sucesoras_ids.length ? ' · antes de ' + a.sucesoras_ids.map(id => esc((datos.actividades.find(x => x.id === id) || {}).codigo || ('#' + id))).join(', ') : '') +
            '</small></div></div>').join('') + '</div>'
        : '<p class="text-muted"><i class="fa-solid fa-circle-check"></i> ' + (datos.relaciones.length ? 'Todos los materiales que participan en las cadenas ya tienen actividad.' : 'Primero conecta materiales en el tablero; con las cadenas se pueden sugerir actividades.') + '</p>');
    const todosChk = $('md-ms-todos');
    if (todosChk) todosChk.addEventListener('change', () => {
      const arr = tab === 'rel' ? sb.relaciones : sb.actividades;
      const set = tab === 'rel' ? S.relSel : S.actSel;
      set.clear();
      if (todosChk.checked) arr.forEach((_, i) => set.add(i));
      pintarSugerencias();
    });
    const sincronizarTodos = () => {
      if (!todosChk) return;
      const arr = tab === 'rel' ? sb.relaciones : sb.actividades;
      const set = tab === 'rel' ? S.relSel : S.actSel;
      todosChk.checked = arr.length > 0 && set.size === arr.length;
    };
    $('md-ms-cuerpo').querySelectorAll('[data-rel]').forEach(cb => cb.addEventListener('change', () => {
      const i = Number(cb.dataset.rel); cb.checked ? S.relSel.add(i) : S.relSel.delete(i); sincronizarTodos();
    }));
    $('md-ms-cuerpo').querySelectorAll('[data-act]').forEach(cb => cb.addEventListener('change', () => {
      const i = Number(cb.dataset.act); cb.checked ? S.actSel.add(i) : S.actSel.delete(i); sincronizarTodos();
    }));
    $('md-ms-cuerpo').querySelectorAll('[data-campo]').forEach(inp => {
      const ev = inp.tagName === 'SELECT' ? 'change' : 'input';
      inp.addEventListener(ev, () => {
        const a = S.sug.actividades[Number(inp.dataset.i)];
        if (!a) return;
        a[inp.dataset.campo] = inp.dataset.campo === 'duracion_dias' ? Math.max(1, Number(inp.value) || 1) : inp.value;
      });
    });
  }
  async function aplicarSugerencias() {
    const rel = [...S.relSel].map(i => S.sug.relaciones[i]).map(r => ({ pred: r.pred, suc: r.suc }));
    const act = [...S.actSel].map(i => S.sug.actividades[i]).map(a => ({
      material_id: a.material_id, partida_id: Number(a.partida_id), nombre: a.nombre, duracion_dias: Number(a.duracion_dias) || 1,
      fecha_inicio: a.fecha_inicio || null, pred_ids: a.pred_ids || [], pred_materiales: a.pred_materiales || [], sucesoras_ids: a.sucesoras_ids || [],
    }));
    if (!rel.length && !act.length) { toast('No hay nada seleccionado', 'warn'); return; }
    const btn = $('md-ms-aplicar'); btn.disabled = true;
    const d = await api('aplicar-sugerencias', { relaciones: rel, actividades: act });
    btn.disabled = false;
    if (d) {
      cerrarModal('md-modal-sugerencias');
      toast(d.actividades + ' actividad(es) y ' + d.relaciones + ' relación(es) creadas' + (d.errores && d.errores.length ? ' · ' + d.errores.join(' · ') : ''), d.errores && d.errores.length ? 'warn' : 'ok');
      pintar();
    }
  }

  // ---------- modales ----------
  function abrirModal(id) { const el = $(id); if (!el) return; el.classList.add('abierto'); el.setAttribute('aria-hidden', 'false'); document.body.classList.add('modal-abierto'); }
  function cerrarModal(id) { const el = $(id); if (!el) return; el.classList.remove('abierto'); el.setAttribute('aria-hidden', 'true'); if (!document.querySelector('.modal-overlay.abierto')) document.body.classList.remove('modal-abierto'); }

  // ---------- eventos ----------
  document.addEventListener('click', ev => {
    const cerrar = ev.target.closest('[data-cerrar]');
    if (cerrar) { cerrarModal(cerrar.dataset.cerrar); return; }
    if (ev.target.classList.contains('modal-overlay')) cerrarModal(ev.target.id);
  });
  document.addEventListener('keydown', ev => {
    if (ev.key === 'Escape') {
      const abierto = document.querySelector('.modal-overlay.abierto');
      if (abierto) { cerrarModal(abierto.id); return; }
      if (S.conectar) { cancelarConectar(); return; }
      if (S.sel) { S.sel = null; pintar(); return; }
      if (S.aislar) { salirDeAislar(); return; }
    }
  });
  document.querySelectorAll('.md-modo').forEach(b => b.addEventListener('click', () => cambiarModo(b.dataset.modo)));
  document.querySelectorAll('.md-vista').forEach(b => b.addEventListener('click', () => {
    S.vista = b.dataset.vista;
    if (S.vista === 'lista' && S.conectar) { S.conectar = false; S.origen = null; }
    if (S.esMovil && S.vista === 'lista') { S.sel = null; S.aislar = false; S.aislarKey = null; }
    document.querySelectorAll('.md-vista').forEach(x => { x.classList.toggle('activa', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
    S.resetScroll = true;
    pintar();
  }));
  const buscar = $('md-buscar');
  if (buscar) buscar.addEventListener('input', () => { S.q = buscar.value; pintar(); });
  $('md-esp').addEventListener('change', () => { S.esp = $('md-esp').value; S.verSin = false; pintar(); });
  $('md-estado').addEventListener('change', () => { S.estado = $('md-estado').value; S.verSin = false; pintar(); });
  $('md-solo').addEventListener('change', () => { S.solo = $('md-solo').checked; pintar(); });
  const limpiar = $('md-limpiar'); if (limpiar) limpiar.addEventListener('click', limpiarFiltros);
  const vlimpiar = $('md-vacio-limpiar'); if (vlimpiar) vlimpiar.addEventListener('click', limpiarFiltros);
  const kpis = $('md-kpis'); if (kpis) kpis.addEventListener('click', ev => {
    const b = ev.target.closest('[data-kpi]'); if (!b) return;
    const k = b.dataset.kpi;
    if (k === 'solo') { S.solo = !S.solo; pintar(); }
    else if (k === 'bloqueado') { S.estado = S.estado === 'bloqueado' ? '' : 'bloqueado'; S.verSin = false; pintar(); }
    else if (k === 'reprogramar') { abrirPrevia(); }
  });
  const foco = $('md-foco'); if (foco) foco.addEventListener('click', ev => {
    const b = ev.target.closest('[data-foco]'); if (!b) return;
    if (b.dataset.foco === 'todas') salirDeAislar();
    else if (b.dataset.foco === 'aislar') aislarCadena(b.dataset.cadena);
  });
  const tablero = $('md-tablero'); if (tablero) tablero.addEventListener('click', ev => {
    const b = ev.target.closest('[data-aislar]');
    if (b) { aislarCadena(b.dataset.aislar); return; }
    if (ev.target.closest('[data-cancelar-conectar]')) { cancelarConectar(); }
  });
  const movil = $('md-movil'); if (movil) movil.addEventListener('click', ev => {
    const ir = ev.target.closest('[data-ir]');
    if (ir) { ev.stopPropagation(); seleccionar(Number(ir.dataset.ir)); }
  });
  const sinBtn = $('md-sinconex-toggle'); if (sinBtn) sinBtn.addEventListener('click', () => {
    const abierto = !$('md-sinconex-grid').hidden;
    S.verSin = !abierto;
    pintar();
  });
  const velo = $('md-panel-velo'); if (velo) velo.addEventListener('click', () => { S.sel = null; pintar(); });
  const conectar = $('md-conectar');
  if (conectar) conectar.addEventListener('click', () => {
    if (S.conectar) { cancelarConectar(); toast('Modo conectar cancelado'); return; }
    if (S.vista !== 'cadenas') {
      S.vista = 'cadenas';
      document.querySelectorAll('.md-vista').forEach(x => { const on = x.dataset.vista === 'cadenas'; x.classList.toggle('activa', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
    }
    S.conectar = true; S.origen = null; S.sel = null; S.aislar = false; S.aislarKey = null; S.resetScroll = true;
    toast('Paso 1: pulsa el material que debe estar primero');
    pintar();
  });
  const vc = $('md-vacio-conectar'); if (vc) vc.addEventListener('click', () => { S.conectar = true; S.origen = null; pintar(); toast('Paso 1: pulsa el material que debe estar primero'); });
  const mcBuscar = $('md-mc-buscar'); if (mcBuscar) mcBuscar.addEventListener('input', pintarModalLista);
  const mcGuardar = $('md-mc-guardar'); if (mcGuardar) mcGuardar.addEventListener('click', guardarConexion);
  const rep = $('md-reprogramar'); if (rep) rep.addEventListener('click', abrirPrevia);
  const des = $('md-deshacer'); if (des) des.addEventListener('click', deshacer);
  const ap = $('md-mp-aplicar'); if (ap) ap.addEventListener('click', aplicarPrevia);
  const sug = $('md-sugerir'); if (sug) sug.addEventListener('click', abrirSugerencias);
  document.querySelectorAll('.md-ms-tab').forEach(b => b.addEventListener('click', () => {
    S.sugTab = b.dataset.tab; document.querySelectorAll('.md-ms-tab').forEach(x => x.classList.toggle('activa', x === b)); pintarSugerencias();
  }));
  const msa = $('md-ms-aplicar'); if (msa) msa.addEventListener('click', aplicarSugerencias);
  let tResize = null;
  window.addEventListener('resize', () => {
    clearTimeout(tResize);
    tResize = setTimeout(() => {
      if (mapaVisible() && VISTA.modo === 'auto') ajustarVista();
      lineas();
    }, 80);
  });
  window.addEventListener('load', () => { if (mapaVisible() && VISTA.modo === 'auto') ajustarVista(); lineas(); });
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => {
    if (mapaVisible() && VISTA.modo === 'auto') ajustarVista();
    lineas();
  });
  const mq = window.matchMedia('(max-width: 48rem)');
  const alCambiarMq = e => {
    S.esMovil = e.matches;
    S.resetScroll = true;
    pintar();
  };
  if (mq.addEventListener) mq.addEventListener('change', alCambiarMq); else if (mq.addListener) mq.addListener(alCambiarMq);

  // arranque
  iniciarMapa();
  fijarDatos(datos);
  pintar();
})();
