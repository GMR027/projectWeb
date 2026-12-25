'use strict';
// «Decidir»: un botón hace la ronda (reglas + IA en lo que cambió), lo simple se aplica por grupo y lo demás se resuelve actividad por actividad,
// con el impacto conjunto de lo marcado a la vista y el teclado: A aceptar, R rechazar, P posponer, → siguiente, 1-9 marcar.
// Nada de esta pantalla se aplica sin un clic; lo único que se aplica solo es lo que el admin puso en «Automático», al terminar una ronda.
const Cola = (() => {
  const POR_ENVIO = 60;   // la app recorta cada campo a 2000 caracteres: los lotes grandes van en varios envíos
  const ref = it => it.herramienta + ':' + it.id;
  const enPartes = lista => Array.from({ length: Math.ceil(lista.length / POR_ENVIO) }, (_, i) => lista.slice(i * POR_ENVIO, (i + 1) * POR_ENVIO));

  /** Lo simple, junto por tipo de cambio: [{clave, texto, items}] del grupo más grande al más chico */
  function agrupar(items) {
    const grupos = new Map();
    for (const it of items) {
      const clave = it.herramienta + ':' + it.accion;
      if (!grupos.has(clave)) grupos.set(clave, { clave, texto: it.accion_texto || it.categoria || it.titulo, items: [] });
      grupos.get(clave).items.push(it);
    }
    return [...grupos.values()].sort((a, b) => b.items.length - a.items.length);
  }
  /** Propuestas marcadas de entrada: nunca las que chocan entre sí ni las que afirman algo de obra (lo decide el servidor) */
  const deEntrada = caso => new Set(caso.propuestas.filter(x => x.marcada).map(ref));
  /** Marca o desmarca una; de las que cambian el mismo dato solo puede quedar una */
  function alternar(caso, marcadas, r) {
    const s = new Set(marcadas), it = caso.propuestas.find(x => ref(x) === r);
    if (!it) return s;
    if (s.has(r)) { s.delete(r); return s; }
    if (it.choque) for (const x of caso.propuestas) if (x.choque === it.choque) s.delete(ref(x));
    return s.add(r);
  }
  /** Casos que toca ver: según el filtro y sin los que se pospusieron hasta hoy o después */
  function visibles(casos, filtro, pospuestos, hoy) {
    return casos.filter(c => !((pospuestos[c.clave] || '') >= hoy) && (filtro === 'ia' ? c.propuestas.length : filtro === 'obra' ? c.obra.length : true));
  }

  let teclas = null;   // solo escucha el teclado la lista que está en pantalla
  // La ronda sigue aunque se cambie de pestaña: su avance se pinta donde se esté viendo
  const enRonda = { pid: null, texto: '', hecho: 0, total: 1, pintar: () => {}, lista: () => {} };
  if (typeof pw !== 'undefined') pw.alAvanceRonda(p => { Object.assign(enRonda, { texto: p.texto, hecho: p.hecho, total: p.total }); enRonda.pintar(); if (p.lista) enRonda.lista(); });

  function montar(cont, { pid, api, el, boton, err, SEV, abrirWeb, abrirSeccion, alCambiar }) {
    let d = null, casos = [], pos = 0, resueltos = 0, ultima = null, ocupado = false, panel = '', turno = 0, gen = 0, filtro = 'todo', marcadas = new Set(), espera = null;
    const impactos = new Map(), hoy = () => new Date().toLocaleDateString('en-CA');
    const LLAVE = 'pw-casos-pospuestos';
    const leerPosp = () => { try { return (JSON.parse(localStorage.getItem(LLAVE)) || {})[pid] || {}; } catch { return {}; } };
    const guardarPosp = m => { let t = {}; try { t = JSON.parse(localStorage.getItem(LLAVE)) || {}; } catch { /* dañado: se empieza de nuevo */ } t[pid] = Object.fromEntries(Object.entries(m).filter(([, f]) => f >= hoy())); localStorage.setItem(LLAVE, JSON.stringify(t)); };
    const fecha = f => f ? f.split('-').reverse().join('/') : '—';
    const msg = el('p', '', 'msg'); msg.setAttribute('aria-live', 'polite');
    const avisar = (t, ok = true) => { msg.textContent = t; msg.classList.toggle('mal', !ok); };
    const barra = el('div', null, 'cola-ronda'), seguras = el('div', null, 'cola-seguras'), ficha = el('div', null, 'cola-ficha'), pie = el('div', null, 'cola-pie');
    const plural = (n, uno, varios) => n + ' ' + (n === 1 ? uno : varios);

    // ---- ronda ----
    const casilla = (texto, ayuda) => { const i = el('input'), l = el('label', null, 'campo-check'); i.type = 'checkbox'; l.title = ayuda; l.append(i, document.createTextNode(' ' + texto)); return [i, l]; };
    const [chTodo, lbTodo] = casilla('Analizar todo, también lo que no cambió', 'Vuelve a mandar al modelo los paquetes que ya analizó con los mismos datos.');
    const [chProg, lbProg] = casilla('Incluir el Programador (tarda más)', 'Prepara además una propuesta de programa, que se acepta partida por partida en su pantalla.');
    const btnRonda = el('button', 'Hacer ronda'), avance = el('div', null, 'cola-avance'), prog = el('progress'), txtAvance = el('small'), ultimaRonda = el('div', null, 'fila cola-ultima'), opciones = el('details', null, 'cola-op');
    btnRonda.type = 'button'; avance.append(prog, txtAvance); txtAvance.setAttribute('aria-live', 'polite');
    const op = el('div'); op.append(lbTodo, lbProg, boton('Elegir qué se aplica solo', async () => abrirWeb('/propuestas-ia?proyecto=' + pid + '#riesgo', '/propuestas-ia')));
    opciones.append(el('summary', 'Opciones'), op);
    const fila = el('div', null, 'fila'); fila.append(btnRonda, opciones);
    barra.append(fila, avance, ultimaRonda);
    const pintarRonda = () => {
      const si = enRonda.pid !== null, mia = enRonda.pid === pid;
      btnRonda.textContent = si ? (mia ? 'Cancelar ronda' : 'Ronda en curso en otro proyecto') : 'Hacer ronda'; btnRonda.className = si ? 'sec' : ''; btnRonda.disabled = si && !mia;
      btnRonda.title = si ? '' : 'Pasa las reglas, limpia lo que ya no aplica y manda a la IA solo lo que cambió. Puedes seguir decidiendo mientras tanto.';
      avance.hidden = !mia; prog.max = enRonda.total; prog.value = enRonda.hecho; txtAvance.textContent = enRonda.texto;
      ultimaRonda.replaceChildren(); ultimaRonda.hidden = mia || !d?.ronda;
      if (!ultimaRonda.hidden) {
        const r = d.ronda;
        ultimaRonda.append(el('small', (r.cancelada ? 'Última ronda (cancelada) · ' : 'Última ronda · ') + new Date(r.fecha.replace(' ', 'T')).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' }) + ' · ' + r.texto + (r.avisos.length ? ' · no se pudo: ' + r.avisos[0] + (r.avisos.length > 1 ? ' y ' + (r.avisos.length - 1) + ' más' : '') : '')));
        if (r.deshacer) ultimaRonda.append(boton('Deshacer lo automático (' + r.automaticas + ')', async () => { try { const x = await api('POST', '/api/ia/ronda/cerrar', { proyecto: pid, ronda: r.id, deshacer: 1 }); await cargar(); avisar('↩ ' + x.mensaje); alCambiar(); } catch (x) { avisar('✘ ' + err(x), false); } }));
      }
    };
    btnRonda.addEventListener('click', async () => {
      if (enRonda.pid !== null) { enRonda.texto = 'Cancelando…'; pintarRonda(); pw.cancelarRonda(); return; }
      Object.assign(enRonda, { pid, texto: 'Empezando…', hecho: 0, total: 1 }); avisar(''); pintarRonda();
      let final = '', bien = true;
      try {
        const r = await pw.ronda(pid, { todo: chTodo.checked, programador: chProg.checked }), t = r.segundos >= 60 ? Math.floor(r.segundos / 60) + ' min ' + r.segundos % 60 + ' s' : r.segundos + ' s';
        final = (r.cancelada ? 'Ronda cancelada: se conservó lo encontrado. ' : 'Ronda lista en ' + t + ': ') + r.texto + '.' + (r.iguales ? ' ' + r.iguales + ' de ' + r.paquetes + ' paquetes no cambiaron y se reutilizó su análisis.' : '')
          + (r.sinIA ? ' Sin conexión de IA solo se pasaron las reglas (Ajustes → Configuración de IA).' : '') + (r.avisos.length ? ' No se pudo: ' + r.avisos.join('; ') : '');
        bien = !r.avisos.length;
        try { if (!document.hasFocus() && window.Notification && Notification.permission === 'granted') new Notification('Ronda de IA', { body: r.texto }); } catch { /* sin notificaciones */ }
      } catch (x) { final = '✘ ' + err(x); bien = false; }
      enRonda.pid = null; enRonda.pintar();
      await recargar(); avisar(final, bien); alCambiar();
    });

    // ---- lo simple, por grupo ----
    const pintarSeguras = () => {
      const grupos = agrupar(d.seguras), n = d.seguras.length, lista = el('div', null, 'cola-grupos');
      seguras.hidden = !n;
      seguras.replaceChildren(el('h4', 'Se pueden aplicar juntas (' + n + ')'), lista);
      for (const g of grupos) {
        const f = el('div', null, 'cola-grupo'), det = el('details'), ul = el('ul');
        for (const it of g.items.slice(0, 100)) { const li = el('li', it.titulo); if (it.solucion) li.append(el('small', it.solucion)); ul.append(li); }
        if (g.items.length > 100) ul.append(el('li', 'y ' + (g.items.length - 100) + ' más'));
        det.append(el('summary', g.texto), ul);
        f.append(det, boton('Aplicar ' + g.items.length, async () => {
          if (ocupado) return;
          ocupado = true;
          let ok = 0; const fallos = [];
          try {
            for (const p of enPartes(g.items)) { const r = await api('POST', '/propuestas-ia/aceptar-lote', { proyecto: pid, ids: p.map(ref).join(',') }); ok += r.aplicadas; fallos.push(...r.fallos); }
            avisar(ok + ' aplicada(s) de «' + g.texto + '»' + (fallos.length ? '. ' + fallos.length + ' no se pudieron: ' + fallos[0].motivo : '. Cada una se puede revertir desde la auditoría.'), !fallos.length);
          } catch (x) { avisar('✘ ' + err(x), false); }
          ocupado = false; await recargar(); alCambiar();
        }, false));
        lista.append(f);
      }
    };

    // ---- caso por caso ----
    const actual = () => casos[pos];
    const refsDe = s => [...s].sort().join(',');
    const pedirImpacto = refs => {
      if (!impactos.has(refs)) impactos.set(refs, api('POST', '/api/ia/decisiones/ensayar', { proyecto: pid, refs }).catch(x => ({ ok: false, mensaje: 'No se pudo calcular el impacto: ' + err(x), cambios: [], impacto: '' })));
      return impactos.get(refs);
    };
    const ir = n => { const t = casos.length; if (!t) return; pos = (n + t) % t; panel = ''; marcadas = deEntrada(actual()); pintarFicha(); };
    const filtrar = (clave = null) => {
      casos = visibles(d.casos, filtro, leerPosp(), hoy());
      const i = clave ? casos.findIndex(c => c.clave === clave) : -1;
      pos = i >= 0 ? i : Math.min(pos, Math.max(0, casos.length - 1));
      panel = ''; marcadas = actual() ? deEntrada(actual()) : new Set();
      pintarFicha();
    };
    /** Una acción sobre el caso abierto: si algo queda por decidir en él se sigue viendo; si no, entra el siguiente */
    const hacer = async (fn, cuenta = true) => {
      const c = actual(); if (ocupado || !c) return;
      ocupado = true; ficha.classList.add('ocupada'); clearTimeout(espera);
      try { const t = await fn(c); if (cuenta) resueltos++; impactos.clear(); await cargar(); avisar(t); alCambiar(); } catch (x) { avisar('✘ ' + err(x), false); }
      ocupado = false; ficha.classList.remove('ocupada');
    };
    const aceptar = () => {
      if (!marcadas.size) return avisar(actual()?.propuestas.length ? 'Marca qué propuestas aceptas (teclas 1 a 9).' : 'Este caso se resuelve en su módulo: ábrelo o pospónlo.', false);
      if (ficha.dataset.lista !== '1') return avisar(ficha.querySelector('.cola-impacto.mal') ? 'Lo marcado no se puede aplicar junto: mira el motivo y desmarca algo.' : 'Espera a que se calcule qué cambiaría.', false);
      const refs = refsDe(marcadas);
      return hacer(async c => { const r = await api('POST', '/api/ia/decisiones/resolver', { proyecto: pid, refs, titulo: c.titulo.slice(0, 200) }); ultima = { titulo: c.titulo, clave: c.clave, texto: 'Aceptada', orden: r.orden || '', refs: r.orden ? '' : refs }; return '✔ ' + r.mensaje; });
    };
    const rechazar = motivo => { const refs = refsDe(marcadas); return hacer(async c => { const r = await api('POST', '/api/ia/decisiones/resolver', { proyecto: pid, accion: 'rechazar', refs, motivo }); ultima = { titulo: c.titulo, clave: c.clave, texto: 'Rechazada', orden: '', refs }; return '✔ ' + r.mensaje; }); };
    const posponer = dias => hacer(async c => {
      for (const o of c.obra) if (o.accionable) await api('POST', '/api/seguimiento/accion', { proyecto: pid, clave: o.clave, accion: 'pospender', dias });
      const f = new Date(); f.setDate(f.getDate() + dias); guardarPosp({ ...leerPosp(), [c.clave]: f.toLocaleDateString('en-CA') });
      return 'Pospuesto ' + plural(dias, 'día', 'días') + ': ' + c.titulo;
    }, false);
    const abrirPanel = p => {
      const c = actual(); if (!c) return;
      if (p === 'motivo' && !marcadas.size) return avisar(c.propuestas.length ? 'Marca qué propuestas rechazas (teclas 1 a 9).' : 'Aquí no hay propuestas que rechazar.', false);
      panel = panel === p ? '' : p; pintarFicha();
    };
    const deshacer = async () => {
      if (!ultima || ocupado) return;
      ocupado = true;
      const u = ultima;
      try { const r = await api('POST', '/api/ia/decisiones/deshacer', { proyecto: pid, orden: u.orden, refs: u.refs }); ultima = null; resueltos = Math.max(0, resueltos - 1); impactos.clear(); await cargar(u.clave); avisar('↩ ' + r.mensaje); alCambiar(); } catch (x) { avisar('✘ ' + err(x), false); }
      ocupado = false;
    };
    const deObra = (o, accion, extra = {}) => hacer(async () => (await api('POST', '/api/seguimiento/accion', { proyecto: pid, clave: o.clave, accion, ...extra })).mensaje, false);
    const tecla = (b, k) => { b.append(el('kbd', k)); b.setAttribute('aria-keyshortcuts', k === '→' ? 'ArrowRight' : k); return b; };

    function pintarFicha() {
      const c = actual(), n = casos.length, cab = el('div', null, 'fila cola-cab'), posp = Object.values(leerPosp()).filter(f => f >= hoy()).length;
      turno++; clearTimeout(espera); ficha.dataset.lista = '0';
      cab.append(el('h4', 'Caso por caso (' + n + ')'));
      if (d.casos.length) {
        const s = el('select'); s.setAttribute('aria-label', 'Qué casos ver');
        for (const [k, t] of [['todo', 'Todos'], ['ia', 'Con propuestas de IA'], ['obra', 'Con pendientes de obra']]) { const o = el('option', t); o.value = k; s.append(o); }
        s.value = filtro; s.addEventListener('change', () => { filtro = s.value; pos = 0; filtrar(); }); cab.append(s);
      }
      if (resueltos) cab.append(el('small', plural(resueltos, 'resuelto', 'resueltos') + ' en esta visita'));
      if (posp) cab.append(boton('Ver ' + plural(posp, 'pospuesto', 'pospuestos'), async () => { guardarPosp({}); filtrar(c?.clave); }));
      if (ultima) { const b = boton('Deshacer la última', deshacer); b.title = ultima.texto + ': ' + ultima.titulo; cab.append(b); }
      if (!c) { ficha.replaceChildren(cab, el('p', d.casos.length ? 'Nada con este filtro.' : resueltos ? '✔ Terminaste: no queda nada por decidir.' : 'No hay nada por decidir. Haz una ronda para revisar el proyecto.', 'nota')); return; }

      const k = el('article', null, 'cola-carta sev-' + c.severidad);
      k.append(el('small', (pos + 1) + ' de ' + n + ' · ' + (SEV[c.severidad] || c.severidad) + ' · ' + (c.tipo === 'actividad' ? 'Partida ' + c.partida : c.tipo === 'material' ? 'Material' : 'Sin actividad ni material')), el('strong', c.titulo));
      if (c.tipo === 'actividad') {
        const f = el('div', null, 'cola-datos'), b = el('div', null, 'barra-prog'), i = el('i'); i.style.width = c.progreso + '%'; b.append(i, el('span', c.progreso + ' %'));
        f.append(el('span', fecha(c.inicio) + ' → ' + fecha(c.fin)), b); k.append(f);
      }
      if (c.razones.length) k.append(el('p', 'Por qué va aquí: ' + c.razones.join(' · ') + '.', 'cola-razon'));

      // Propuestas: las que cambian el mismo dato van juntas y se elige una
      let num = 0;
      const linea = it => {
        const r = ref(it), l = el('label', null, 'cola-prop'), i = el('input'), t = el('span'); i.type = 'checkbox'; i.checked = marcadas.has(r); num++;
        i.addEventListener('change', () => { marcadas = alternar(c, marcadas, r); pintarFicha(); });
        t.append(el('b', it.solucion || it.accion_texto), el('small', it.titulo + ' · ' + it.accion_texto.toLowerCase() + ' · ' + (it.origen === 'ia' ? 'propuesto por la IA' : 'regla del sistema')));
        if (it.descripcion && it.descripcion !== it.titulo) t.append(el('small', it.descripcion));
        l.append(i, t); if (num <= 9) l.append(el('kbd', String(num))); l.dataset.ref = r;
        return l;
      };
      if (c.propuestas.length) {
        const caja = el('div', null, 'cola-props'), vistos = new Set();
        for (const it of c.propuestas) {
          if (!it.choque) { caja.append(linea(it)); continue; }
          if (vistos.has(it.choque)) continue;
          vistos.add(it.choque);
          const g = el('fieldset'); g.append(el('legend', 'Elige una: cambian el mismo dato'), ...c.propuestas.filter(x => x.choque === it.choque).map(linea)); caja.append(g);
        }
        k.append(caja);
      }
      const imp = el('div', null, 'cola-impacto');
      if (c.propuestas.length) k.append(imp);
      for (const o of c.obra) {
        const f = el('div', null, 'cola-obra'), t = el('div'), a = el('div', null, 'fila'); t.append(el('b', o.tipo_texto + ': ' + o.titulo), el('small', o.detalle + (o.responsable ? ' · ' + o.responsable : '')));
        if (o.accionable && !o.en_atencion) a.append(boton('Tomar', () => deObra(o, 'tomar')));
        a.append(boton('Abrir', async () => abrirWeb(o.url, o.url.split(/[?#]/)[0]))); f.append(t, a); k.append(f);
      }
      if (c.observaciones.length) { const o = el('details', null, 'cola-ctx'), ul = el('ul'); for (const x of c.observaciones) { const li = el('li', x.titulo); li.append(el('small', x.solucion || x.descripcion)); ul.append(li); } o.append(el('summary', 'Para tener en cuenta (' + c.observaciones.length + ')'), ul); k.append(o); }

      const acc = el('div', null, 'fila'), bA = tecla(boton(marcadas.size > 1 ? 'Aceptar ' + marcadas.size : 'Aceptar', aceptar, false), 'A'); bA.disabled = true;
      if (c.propuestas.length) acc.append(bA, tecla(boton('Rechazar', async () => abrirPanel('motivo')), 'R'));
      acc.append(tecla(boton('Posponer', async () => abrirPanel('posponer')), 'P'));
      if (n > 1) acc.append(tecla(boton('Siguiente', async () => ir(pos + 1)), '→'));
      if (c.tipo === 'actividad') acc.append(boton('Ver actividad', async () => abrirWeb('/programa/actividades/editar?id=' + c.id, '/programa')));
      else if (c.tipo === 'material') acc.append(boton('Ver material', async () => abrirWeb('/materiales/editar?proyecto=' + pid + '&id=' + c.id, '/materiales')));
      k.append(acc);
      if (panel) {
        const m = el('div', null, 'cola-motivos'), ops = panel === 'motivo' ? Object.entries(d.motivos).map(([v, t]) => [t, () => rechazar(v)]) : [1, 3, 7].map(v => [plural(v, 'día', 'días'), () => posponer(v)]);
        m.append(el('span', panel === 'motivo' ? '¿Por qué ' + (marcadas.size === 1 ? 'la rechazas? No se volverá' : 'las rechazas? No se volverán') + ' a proponer.' : '¿Cuánto? ' + (c.obra.length ? 'Sus pendientes de obra también se posponen en Seguimiento.' : 'Solo se oculta aquí; no cambia el proyecto.')));
        ops.forEach(([t, fn], i) => m.append(tecla(boton(t, fn), String(i + 1)))); k.append(m);
      }
      ficha.replaceChildren(cab, k);
      if (c.propuestas.length) calcular(imp, bA);
    }

    function calcular(imp, bA) {
      const mio = turno, g = gen, refs = refsDe(marcadas);
      if (!refs) { imp.textContent = 'Marca lo que quieres aceptar para ver qué cambiaría.'; return; }
      imp.textContent = 'Calculando qué cambiaría…';
      // Una pausa breve: al marcar varias seguidas solo se ensaya la última combinación
      espera = setTimeout(() => pedirImpacto(refs).then(r => {
        if (mio !== turno) return;
        imp.replaceChildren(); imp.classList.toggle('mal', !r.ok);
        if (r.mensaje) imp.append(el('p', r.mensaje));
        if (r.cambios.length) { const ul = el('ul'); for (const x of r.cambios) { const li = el('li', x.campo + ': '); if (x.antes) li.append(el('s', x.antes), document.createTextNode(' → ')); li.append(el('b', x.despues || 'vacío')); ul.append(li); } imp.append(ul); }
        if (r.impacto) imp.append(el('p', r.impacto + '.'));
        else if (r.ok) imp.append(el('p', 'No mueve otras actividades ni el fin de obra.'));
        bA.disabled = !r.ok; ficha.dataset.lista = r.ok ? '1' : '0';
        const sig = casos[(pos + 1) % casos.length], rs = sig && casos.length > 1 ? refsDe(deEntrada(sig)) : '';
        if (rs) setTimeout(() => { if (g === gen && mio === turno) pedirImpacto(rs); }, 150);
      }), impactos.has(refs) ? 0 : 180);
    }

    // ---- lo que se abre en su pantalla y lo que solo informa ----
    const pintarPie = () => {
      pie.replaceChildren();
      if (d.externas.length) {
        const x = el('details', null, 'cola-obs'); x.append(el('summary', 'Se revisan en su propia pantalla (' + d.externas.length + ')'), ...d.externas.map(e => {
          const f = el('div', null, 'cola-grupo'), t = el('div'); t.append(el('strong', e.titulo), el('small', e.detalle));
          f.append(t, boton('Abrir', async () => e.seccion ? abrirSeccion(e.seccion) : abrirWeb(e.url, e.url.split('?')[0]))); return f;
        })); pie.append(x);
      }
      const l = d.observaciones; if (!l.length) return;
      const obs = el('details', null, 'cola-obs');
      obs.append(el('summary', 'Observaciones que solo informan (' + l.length + ')'), ...l.slice(0, 100).map(it => {
        const f = el('div', null, 'cola-grupo'), t = el('div'); t.append(el('strong', it.titulo), el('small', it.solucion || it.descripcion));
        f.append(t, boton('Descartar', async () => { try { await api('POST', '/propuestas-ia/rechazar', { proyecto: pid, herramienta: it.herramienta, id: it.id, motivo: 'no_aplica' }); f.remove(); alCambiar(); } catch (x) { avisar('✘ ' + err(x), false); } })); return f;
      }));
      if (l.length > 100) obs.append(el('p', 'Se muestran 100 de ' + l.length + '.', 'nota'));
      pie.append(obs);
    };

    async function cargar(clave = null) {
      const g = ++gen, r = await api('GET', '/api/ia/decisiones', { proyecto: pid });
      if (g !== gen) return;   // llegó otra carga mientras tanto
      const previo = clave || actual()?.clave, abierto = !clave && actual() && !ocupado ? marcadas : null;
      d = r; impactos.clear();
      pintarRonda(); pintarSeguras(); filtrar(previo); pintarPie();
      // Si la lista se refrescó sola (ronda), lo que ya habías marcado en el caso abierto se conserva
      if (abierto && actual()?.clave === previo) { const hay = new Set(actual().propuestas.map(ref)), m = new Set([...abierto].filter(x => hay.has(x))); if (refsDe(m) !== refsDe(marcadas)) { marcadas = m; pintarFicha(); } }
    }

    if (teclas) document.removeEventListener('keydown', teclas);
    teclas = e => {
      if (!cont.isConnected || !cont.offsetParent || !d || e.ctrlKey || e.metaKey || e.altKey || e.repeat) return;
      if (e.target.closest?.('input:not([type=checkbox]), textarea, select, [contenteditable], dialog') || document.querySelector('.dlg-fondo:not([hidden])')) return;
      const k = e.key.toLowerCase(), n = Number(k);
      if (k === 'escape' && panel) abrirPanel(panel);
      else if (panel && n >= 1) ficha.querySelectorAll('.cola-motivos button')[n - 1]?.click();
      else if (n >= 1) { const l = ficha.querySelectorAll('.cola-prop')[n - 1]; if (!l) return; marcadas = alternar(actual(), marcadas, l.dataset.ref); pintarFicha(); }
      else if (k === 'a' && !panel) aceptar();
      else if (k === 'r') abrirPanel('motivo');
      else if (k === 'p') abrirPanel('posponer');
      else if (k === 'arrowright') ir(pos + 1);
      else if (k === 'arrowleft') ir(pos - 1);
      else return;
      e.preventDefault(); ficha.scrollIntoView({ block: 'nearest' });
    };
    document.addEventListener('keydown', teclas);
    // Con un servidor sin actualizar la app no puede armar los casos: se dice qué hacer y «Por tema» sigue sirviendo
    const recargar = () => cargar().catch(x => { const t = err(x), viejo = /\(404\)/.test(t); if (viejo) barra.hidden = true; avisar(viejo ? 'Este servidor de Project Web todavía no incluye Decisiones: actualízalo para usar la ronda y los casos. Mientras tanto usa «Por tema».' : '✘ ' + t, false); });
    enRonda.pintar = pintarRonda; enRonda.lista = recargar;
    cont.replaceChildren(barra, msg, seguras, ficha, pie);
    pintarRonda(); recargar();
    return { recargar };
  }

  return { montar, agrupar, enPartes, alternar, deEntrada, visibles };
})();
if (typeof module !== 'undefined') module.exports = Cola;
