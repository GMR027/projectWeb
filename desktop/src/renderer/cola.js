'use strict';
// «Resolver pendientes» de Análisis inteligente: lo seguro se aplica por grupo, lo demás se decide una por una con su impacto
// ya calculado y el teclado (A aceptar, R rechazar, → siguiente), y lo que solo informa queda aparte. Nada se aplica sin que el admin lo pida.
const Cola = (() => {
  const POR_ENVIO = 60;   // la app recorta cada campo a 2000 caracteres: los lotes grandes van en varios envíos

  /** Separa los pendientes: {seguras: [{clave, texto, items}], revisar: [...], observaciones: [...]} (llegan ya ordenados por gravedad) */
  function repartir(items) {
    const grupos = new Map(), revisar = [], observaciones = [];
    for (const it of items) {
      if (it.cola === 'observacion') observaciones.push(it);
      else if (it.cola !== 'segura') revisar.push(it);
      else {
        const clave = it.herramienta + ':' + it.accion;
        if (!grupos.has(clave)) grupos.set(clave, { clave, texto: it.accion_texto || it.categoria || it.titulo, items: [] });
        grupos.get(clave).items.push(it);
      }
    }
    return { seguras: [...grupos.values()].sort((a, b) => b.items.length - a.items.length), revisar, observaciones };
  }
  const id = it => it.herramienta + ':' + it.id;
  const enPartes = lista => Array.from({ length: Math.ceil(lista.length / POR_ENVIO) }, (_, i) => lista.slice(i * POR_ENVIO, (i + 1) * POR_ENVIO));

  let teclas = null;   // solo escucha el teclado la cola que está en pantalla

  function montar(cont, { pid, api, el, boton, err, SEV, abrirWeb, alCambiar }) {
    let partes = null, motivos = {}, pos = 0, resueltas = 0, ultima = null, ocupado = false, pidiendoMotivo = false, turno = 0, gen = 0;
    const impactos = new Map();
    const msg = el('p', '', 'msg'); msg.setAttribute('aria-live', 'polite');
    const avisar = (t, ok = true) => { msg.textContent = t; msg.classList.toggle('mal', !ok); };
    const barra = el('div', null, 'fila'), seguras = el('div', null, 'cola-seguras'), ficha = el('div', null, 'cola-ficha'), obs = el('details', null, 'cola-obs');

    // ---- revisar ----
    const todo = el('input'); todo.type = 'checkbox';
    const etTodo = el('label', null, 'campo-check'); etTodo.append(todo, document.createTextNode(' Analizar todo, también lo que no cambió'));
    let conIA = false, paroIA = false;
    const revisar = boton('Revisar ahora', async () => {
      avisar('Comprobando programa y materiales con las reglas del sistema…');
      try { const r = await api('POST', '/propuestas-ia/revisar', { proyecto: pid }); await cargar(); const n = partes.revisar.length + partes.seguras.reduce((a, g) => a + g.items.length, 0); avisar((r.nuevos ? r.nuevos + ' hallazgo(s) nuevo(s)' : 'Sin hallazgos nuevos') + ' · ' + (n ? n + ' por resolver' : 'nada por resolver') + '. No se cambió ningún dato.'); alCambiar(); } catch (x) { avisar('✘ ' + err(x), false); }
    }, false);
    revisar.title = 'Comprueba fechas, avances, materiales y submittals con las reglas del sistema. No usa IA y tarda unos segundos.';
    const btnIA = el('button', 'Revisar también con IA', 'sec'); btnIA.type = 'button';
    btnIA.addEventListener('click', async () => {
      if (conIA) { paroIA = true; avisar('Cancelando…'); pw.cancelarInconsistencias(); pw.cancelarMateriales(); return; }
      conIA = true; paroIA = false; btnIA.textContent = 'Cancelar'; revisar.disabled = true;
      const t0 = Date.now(); let iguales = 0, total = 0, fallidos = 0;
      const quien = pasoIA; pasoIA = p => { if (conIA && !paroIA) avisar(p.texto); };
      try {
        const c = await pw.config(), conexion = c.activa || (c.proveedores[0] || {}).id;
        if (!conexion) throw new Error('No hay conexión de IA guardada (Ajustes → Configuración de IA).');
        for (const f of [pw.analizarInconsistencias, pw.analizarMateriales]) {
          if (paroIA) throw new Error('Análisis cancelado.');
          const s = (await f(pid, conexion, todo.checked)).resumen;
          iguales += s.sin_cambios || 0; total += s.paquetes || 0; fallidos += (s.fallidos || []).length;
        }
        const seg = Math.round((Date.now() - t0) / 1000);
        avisar('Listo en ' + (seg >= 60 ? Math.floor(seg / 60) + ' min ' + seg % 60 + ' s' : seg + ' s') + '. ' + (iguales ? iguales + ' de ' + total + ' paquetes no cambiaron y se reutilizó su último análisis. ' : '')
          + (fallidos ? fallidos + ' paquete(s) no se pudieron analizar; se intentarán la próxima vez.' : 'No se cambió ningún dato.'), !fallidos);
      } catch (x) { avisar('✘ ' + err(x), false); }
      pasoIA = quien; conIA = false; btnIA.textContent = 'Revisar también con IA'; revisar.disabled = false;
      await cargar(); alCambiar();
    });
    barra.append(revisar, btnIA, etTodo);

    // ---- lo seguro, por grupo ----
    const pintarSeguras = () => {
      const n = partes.seguras.reduce((a, g) => a + g.items.length, 0);
      const lista = el('div', null, 'cola-grupos');
      seguras.replaceChildren(el('h4', 'Se pueden aplicar juntas (' + n + ')'), lista);
      if (!n) { seguras.append(el('p', 'Nada por ahora. Aquí aparecen las correcciones que no mueven fechas, relaciones ni avance.', 'nota')); return; }
      for (const g of partes.seguras) {
        const f = el('div', null, 'cola-grupo'), det = el('details'), ul = el('ul');
        for (const it of g.items.slice(0, 100)) { const li = el('li', it.titulo); if (it.solucion) li.append(el('small', it.solucion)); ul.append(li); }
        if (g.items.length > 100) ul.append(el('li', 'y ' + (g.items.length - 100) + ' más'));
        det.append(el('summary', g.texto), ul);
        f.append(det, boton('Aplicar ' + g.items.length, async () => {
          if (ocupado) return;
          ocupado = true;
          let ok = 0; const fallos = [];
          try {
            for (const p of enPartes(g.items)) { const r = await api('POST', '/propuestas-ia/aceptar-lote', { proyecto: pid, ids: p.map(id).join(',') }); ok += r.aplicadas; fallos.push(...r.fallos); }
            avisar(ok + ' aplicada(s) de «' + g.texto + '»' + (fallos.length ? '. ' + fallos.length + ' no se pudieron: ' + fallos[0].motivo : '. Cada una se puede revertir desde la auditoría.'), !fallos.length);
          } catch (x) { avisar('✘ ' + err(x), false); }
          ocupado = false; await cargar(); alCambiar();
        }, false));
        lista.append(f);
      }
    };

    // ---- una por una ----
    const pedirImpacto = it => {
      const k = id(it);
      if (!impactos.has(k)) impactos.set(k, api('POST', '/propuestas-ia/impacto', { proyecto: pid, herramienta: it.herramienta, id: it.id }).catch(x => ({ ok: true, mensaje: 'No se pudo calcular el impacto: ' + err(x), cambios: [], impacto: '' })));
      return impactos.get(k);
    };
    const actual = () => partes?.revisar[pos];
    const mover = n => { const t = partes.revisar.length; if (!t) return; pos = (pos + n + t) % t; pidiendoMotivo = false; pintarFicha(); };
    const quitar = (it, texto) => { ultima = { it, texto }; resueltas++; partes.revisar = partes.revisar.filter(x => x !== it); if (pos >= partes.revisar.length) pos = 0; impactos.clear(); gen++; pidiendoMotivo = false; };
    const resolver = async (it, ruta, extra, texto) => {
      if (ocupado || !it) return;
      ocupado = true; ficha.classList.add('ocupada');
      try { const r = await api('POST', ruta, { proyecto: pid, herramienta: it.herramienta, id: it.id, ...extra }); quitar(it, texto); avisar('✔ ' + (r.mensaje || texto)); alCambiar(); } catch (x) { avisar('✘ ' + err(x), false); }
      ocupado = false; ficha.classList.remove('ocupada'); pintarFicha();
    };
    const aceptar = () => { const it = actual(); if (!it?.resoluble) return; if (ficha.dataset.lista === '1') return resolver(it, '/propuestas-ia/aceptar', {}, 'Aceptada'); avisar(ficha.querySelector('.cola-impacto.mal') ? 'Esta no se puede aplicar: recházala o corrígela en Project Web.' : 'Espera a que se calcule qué cambiaría.', false); };
    const rechazar = motivo => resolver(actual(), '/propuestas-ia/rechazar', { motivo }, 'Rechazada');
    const pedirMotivo = () => { if (actual()?.resoluble) { pidiendoMotivo = !pidiendoMotivo; pintarFicha(); } };
    const deshacer = async () => {
      if (!ultima || ocupado) return;
      ocupado = true;
      const { it } = ultima;
      try { const r = await api('POST', '/propuestas-ia/reabrir', { proyecto: pid, herramienta: it.herramienta, id: it.id }); ultima = null; resueltas = Math.max(0, resueltas - 1); await cargar(); pos = Math.max(0, partes.revisar.findIndex(x => id(x) === id(it))); pintarFicha(); avisar('↩ ' + r.mensaje); alCambiar(); } catch (x) { avisar('✘ ' + err(x), false); }
      ocupado = false;
    };

    function pintarFicha() {
      const it = actual(), n = partes.revisar.length, mio = ++turno, cab = el('div', null, 'fila cola-cab');
      ficha.dataset.lista = '0';
      cab.append(el('h4', 'Una por una (' + n + ')'));
      if (resueltas) cab.append(el('small', resueltas + ' resuelta(s) en esta visita'));
      if (ultima) { const b = boton('Deshacer la última', deshacer); b.title = ultima.texto + ': ' + ultima.it.titulo; cab.append(b); }
      if (!it) { ficha.replaceChildren(cab, el('p', resueltas ? '✔ Terminaste con los pendientes que piden tu decisión.' : 'No hay pendientes que pidan tu decisión.', 'nota')); return; }
      const c = el('article', null, 'cola-carta sev-' + it.severidad);
      c.append(el('small', (pos + 1) + ' de ' + n + ' · ' + (SEV[it.severidad] || it.severidad) + ' · ' + it.categoria + ' · ' + (it.origen === 'ia' ? 'propuesto por la IA' : 'regla del sistema')), el('strong', it.titulo));
      if (it.descripcion) c.append(el('p', it.descripcion));
      if (it.solucion) { const p = el('p'); p.append(el('b', 'Al aceptar: '), document.createTextNode(it.solucion)); c.append(p); }
      const imp = el('div', 'Calculando qué cambiaría…', 'cola-impacto'); c.append(imp);
      const acc = el('div', null, 'fila');
      const tecla = (b, k) => { b.append(el('kbd', k)); b.setAttribute('aria-keyshortcuts', k === '→' ? 'ArrowRight' : k); return b; };
      const bA = tecla(boton('Aceptar', aceptar, false), 'A'); bA.disabled = true;
      if (it.resoluble) acc.append(bA, tecla(boton('Rechazar', async () => pedirMotivo()), 'R'));
      else acc.append(boton('Abrir propuesta', async () => abrirWeb(it.url, '/programador'), false));
      if (n > 1) acc.append(tecla(boton('Siguiente', async () => mover(1)), '→'));
      if (it.resoluble) acc.append(boton('Ver en Project Web', async () => abrirWeb(it.url, it.url.split('?')[0])));
      c.append(acc);
      if (pidiendoMotivo) {
        const m = el('div', null, 'cola-motivos'); m.append(el('span', '¿Por qué la rechazas? No se volverá a proponer.'));
        Object.entries(motivos).forEach(([k, t], i) => m.append(tecla(boton(t, () => rechazar(k)), String(i + 1))));
        c.append(m);
      }
      ficha.replaceChildren(cab, c);
      if (!it.resoluble) { imp.textContent = 'Se acepta partida por partida en la pantalla del Programador.'; return; }
      pedirImpacto(it).then(r => {
        if (mio !== turno) return;   // ya se pasó a otra
        imp.replaceChildren(); imp.classList.toggle('mal', !r.ok);
        if (r.mensaje) imp.append(el('p', r.mensaje));
        if (r.cambios.length) { const ul = el('ul'); for (const x of r.cambios) { const li = el('li', x.campo + ': '); if (x.antes) li.append(el('s', x.antes), document.createTextNode(' → ')); li.append(el('b', x.despues || 'vacío')); ul.append(li); } imp.append(ul); }
        if (r.impacto) imp.append(el('p', r.impacto + '.'));
        else if (r.ok && r.cambios.length) imp.append(el('p', 'No mueve otras actividades.'));
        else if (r.ok && !r.mensaje) imp.append(el('p', 'No mueve otras actividades ni el fin de obra.'));
        bA.disabled = !r.ok; ficha.dataset.lista = r.ok ? '1' : '0';
        const sig = partes.revisar[(pos + 1) % n], g = gen;
        if (n > 1 && sig.resoluble) setTimeout(() => { if (g === gen && mio === turno) pedirImpacto(sig); }, 150);
      });
    }

    // ---- observaciones ----
    const pintarObs = () => {
      const l = partes.observaciones; obs.hidden = !l.length;
      obs.replaceChildren(el('summary', 'Observaciones que solo informan (' + l.length + ')'), ...l.slice(0, 100).map(it => {
        const d = el('div', null, 'cola-grupo'), t = el('div'); t.append(el('strong', it.titulo), el('small', it.solucion || it.descripcion));
        d.append(t, boton('Descartar', async () => { try { await api('POST', '/propuestas-ia/rechazar', { proyecto: pid, herramienta: it.herramienta, id: it.id, motivo: 'no_aplica' }); partes.observaciones = partes.observaciones.filter(x => x !== it); pintarObs(); alCambiar(); } catch (x) { avisar('✘ ' + err(x), false); } })); return d;
      }));
      if (l.length > 100) obs.append(el('p', 'Se muestran 100 de ' + l.length + '.', 'nota'));
    };

    async function cargar() {
      const g = ++gen, r = await api('GET', '/api/ia/pendientes', { proyecto: pid });
      if (g !== gen) return;   // llegó otra carga o se resolvió algo mientras tanto
      const k = actual() ? id(actual()) : null;
      motivos = r.motivos || {}; partes = repartir(r.items); impactos.clear();
      pos = Math.max(0, partes.revisar.findIndex(x => id(x) === k));
      pintarSeguras(); pintarFicha(); pintarObs();
    }

    if (teclas) document.removeEventListener('keydown', teclas);
    teclas = e => {
      if (!cont.isConnected || !cont.offsetParent || !partes || e.ctrlKey || e.metaKey || e.altKey || e.repeat) return;
      if (e.target.closest?.('input, textarea, select, [contenteditable], dialog') || document.querySelector('.dlg-fondo:not([hidden])')) return;
      const k = e.key.toLowerCase(), m = Object.keys(motivos)[Number(k) - 1];
      if (k === 'escape' && pidiendoMotivo) pedirMotivo();
      else if (pidiendoMotivo && m) rechazar(m);
      else if (k === 'a' && !pidiendoMotivo) aceptar();
      else if (k === 'r') pedirMotivo();
      else if (k === 'arrowright') mover(1);
      else if (k === 'arrowleft') mover(-1);
      else return;
      e.preventDefault(); ficha.scrollIntoView({ block: 'nearest' });
    };
    document.addEventListener('keydown', teclas);
    cont.replaceChildren(el('h3', 'Resolver pendientes'), barra, msg, seguras, ficha, obs);
    const recargar = () => cargar().catch(x => avisar('✘ ' + err(x), false));
    recargar();
    return { recargar };
  }

  // Los avances de los dos análisis llegan por un solo canal: se muestran donde se pidieron
  let pasoIA = () => {};
  if (typeof pw !== 'undefined') { pw.alAvanceInconsistencias(p => pasoIA(p)); pw.alAvanceMateriales(p => pasoIA(p)); }

  return { montar, repartir, enPartes };
})();
if (typeof module !== 'undefined') module.exports = Cola;
