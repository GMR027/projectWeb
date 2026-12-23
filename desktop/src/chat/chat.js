'use strict';
const $ = s => document.querySelector(s);
const historial = [];
let abierto = false, ocupado = false, grande = false, proyectoId = 0, viva = null;
const RAPIDAS = ['¿Qué actividades están atrasadas?', '¿Qué está detenido?', '¿Qué materiales llegan tarde?', 'Resumen del proyecto'];
const EJEMPLOS = ['pon la 3.2 al 80 %', 'recorre la 4.1 tres días', 'marca como comprado el cemento'];

/** Elemento con clase, texto e hijos (todo con textContent: nada del servidor se interpreta como HTML) */
function el(tag, clase, texto, ...hijos) {
  const e = document.createElement(tag); if (clase) e.className = clase; if (texto != null) e.textContent = texto; e.append(...hijos.filter(Boolean)); return e;
}
function boton(texto, clase, alClic) { const b = el('button', clase, texto); b.type = 'button'; b.addEventListener('click', alClic); return b; }
const errorDe = x => String(x.message || x).replace(/^Error invoking remote method '[^']+': (Error: )?/, '');
const alFinal = () => { const m = $('#mensajes'); m.scrollTop = m.scrollHeight; };

function burbuja(rol, texto, nota, clase) {
  const m = el('div', 'msg ' + rol + (clase ? ' ' + clase : ''), texto);
  if (nota) m.append(el('small', '', nota));
  $('#mensajes').append(m); alFinal(); return m;
}
function sugerencias(lista, escribir) {
  $('#sugerencias').replaceChildren(...lista.map(t => boton(t, '', () => { if (escribir) { $('#texto').value = t; $('#texto').focus(); } else preguntar(t); })));
}
/** Datos consultados en tablas plegables: aparecen antes de que el modelo termine de escribir */
function tablas(resultados) {
  const d = el('details', 'datos', null, el('summary', '', 'Datos: ' + resultados.map(r => r.titulo).join(' · ')));
  for (const r of resultados) {
    d.append(el('div', 'tabla', null, el('table', '', null,
      el('thead', '', null, el('tr', '', null, ...r.columnas.map(c => el('th', '', c)))),
      el('tbody', '', null, ...r.filas.map(f => el('tr', '', null, ...f.map(c => { const m = /^(\d{4})-(\d\d)-(\d\d)$/.exec(c); return el('td', m || /^\S{1,8}$/.test(c) ? 'corta' : '', m ? `${m[3]}/${m[2]}/${m[1].slice(2)}` : c); })))))));
    if (r.nota) d.append(el('small', '', r.nota));
  }
  return d;
}

// ---- Tarjeta de una orden ----
const VISTA = { recargada: '', otra: '', edicion: ' La página abierta tiene algo sin guardar: recárgala cuando termines para ver el cambio.' };

function tarjeta(orden, pid) {
  const t = el('section', 'orden'); t.setAttribute('aria-label', 'Cambios preparados');
  const listos = orden.pasos.filter(p => p.estado === 'lista');
  t.append(el('strong', 'orden-tit', listos.length ? (listos.length === 1 ? 'Preparé 1 cambio' : 'Preparé ' + listos.length + ' cambios') + '. Nada se aplica hasta que confirmes.' : orden.pasos.some(p => p.opciones) ? 'Falta que elijas a cuál te refieres.' : 'No se puede aplicar así.'));
  const casillas = new Map(), filas = new Map();
  const contar = () => { const n = [...casillas.values()].filter(c => c.checked).length; aplicar.disabled = !n; aplicar.textContent = n > 1 ? 'Aplicar ' + n : 'Aplicar'; };
  for (const p of orden.pasos) {
    const fila = el('div', 'paso ' + p.estado), cab = el('label', 'paso-cab');
    if (p.estado === 'lista') { const c = el('input'); c.type = 'checkbox'; c.checked = p.marcado; c.addEventListener('change', contar); casillas.set(p.n, c); cab.append(c); }
    cab.append(el('span', '', p.titulo)); fila.append(cab);
    for (const c of p.cambios) fila.append(el('div', 'cambio', null, el('span', 'campo', c.campo), c.antes ? el('span', 'antes', c.antes) : null, c.antes ? el('span', 'flecha', '→') : null, el('span', 'despues', c.despues || '—')));
    if (p.impacto) fila.append(el('div', 'impacto', p.impacto));
    if (p.mensaje) fila.append(el('div', 'motivo', p.mensaje));
    for (const a of p.avisos) fila.append(el('div', 'aviso', '⚠ ' + a));
    if (p.opciones) fila.append(el('div', 'opciones', null, ...p.opciones.lista.map(o => boton(o.etiqueta, 'opcion', () => elegir(p, o.id)))));
    if (p.abrir && p.estado !== 'lista') fila.append(boton('Abrir en Project Web', 'enlace', () => window.chat.ir(p.abrir)));
    filas.set(p.n, fila); t.append(fila);
  }
  if (orden.impacto) t.append(el('div', 'impacto total', (listos.length > 1 ? 'Con todos los pasos: ' : '') + orden.impacto));
  for (const a of orden.avisos) t.append(el('div', 'aviso', '⚠ ' + a));
  const estado = el('div', 'orden-estado'); estado.setAttribute('role', 'status');
  const aplicar = boton('Aplicar', 'principal', confirmar), descartar = boton('Descartar', '', () => { cerrar('Descartada: no se cambió nada.'); });
  const pie = el('div', 'orden-pie', null, ...(listos.length ? [aplicar, descartar] : []));
  t.append(estado, pie); if (listos.length) contar();

  function congelar(si) { for (const x of t.querySelectorAll('button, input')) x.disabled = si; if (!si && listos.length) contar(); }
  function cerrar(texto) { congelar(true); pie.remove(); t.classList.add('cerrada'); estado.textContent = texto; }
  async function elegir(p, id) {
    congelar(true); estado.textContent = 'Calculando los cambios…';
    const elecciones = structuredClone(orden.elecciones || {});
    (elecciones[p.intencion] ||= {})[p.opciones.clave] = id;
    try {
      const r = await window.chat.preparar(pid, { texto: orden.texto, pagina: orden.pagina, intenciones: orden.intenciones, ia: !orden.sin_ia, modelo: orden.modelo, elecciones });
      const nueva = tarjeta({ ...r.orden, elecciones }, pid); t.replaceWith(nueva); nueva.scrollIntoView({ block: 'nearest' }); nueva.querySelector('.principal')?.focus();
    } catch (x) { congelar(false); estado.textContent = errorDe(x); }
  }
  async function confirmar() {
    const pasos = [...casillas].filter(([, c]) => c.checked).map(([n]) => n);
    congelar(true); estado.textContent = 'Aplicando…';
    try {
      const r = await window.chat.confirmar(pid, orden.id, pasos);
      t.classList.add('aplicada'); descartar.remove(); aplicar.remove();
      for (const x of r.pasos) { const f = filas.get(x.n); if (!f) continue; f.classList.add(x.ok ? 'hecho' : 'fallo'); if (!x.ok) f.append(el('div', 'motivo', x.mensaje)); }
      for (const [n, c] of casillas) if (!pasos.includes(n)) filas.get(n).classList.add('omitido'), c.remove();
      estado.textContent = r.mensaje + (VISTA[r.vista] || '');
      pie.append(botonDeshacer(pid, orden.id, estado, () => t.classList.replace('aplicada', 'deshecha'))); historial.push({ rol: 'asistente', texto: r.mensaje });
    } catch (x) { congelar(false); estado.textContent = errorDe(x); }
    alFinal();
  }
  return t;
}
function botonDeshacer(pid, id, estado, alTerminar) {
  const b = boton('Deshacer', '', async () => {
    b.disabled = true; estado.textContent = 'Deshaciendo…';
    try { const r = await window.chat.deshacer(pid, id); estado.textContent = r.mensaje + (VISTA[r.vista] || ''); b.remove(); alTerminar?.(); }
    catch (x) { estado.textContent = errorDe(x); b.disabled = false; }
  });
  return b;
}
const fechaHora = t => { const d = new Date(String(t || '').replace(' ', 'T')); return isNaN(d) ? '' : d.toLocaleString('es-MX', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); };
/** Órdenes ya aplicadas del proyecto; con soloUltima, la que se puede deshacer */
async function mostrarOrdenes(pid, soloUltima) {
  const todas = await window.chat.recientes(pid);
  if (!todas) return burbuja('asistente', 'Este servidor todavía no guarda órdenes.');
  const lista = soloUltima ? todas.filter(o => o.estado === 'aplicada').slice(0, 1) : todas;
  if (!lista.length) return burbuja('asistente', soloUltima ? 'No hay ninguna orden aplicada que deshacer.' : 'Todavía no has aplicado órdenes en este proyecto.');
  const t = el('section', 'orden', null, el('strong', 'orden-tit', soloUltima ? '¿Deshago esta orden?' : 'Órdenes recientes'));
  for (const o of lista) {
    const estado = el('div', 'orden-estado', o.estado === 'deshecha' ? 'Deshecha' : ''); estado.setAttribute('role', 'status');
    t.append(el('div', 'paso', null, el('div', 'paso-cab', '«' + o.texto + '»'), ...o.pasos.slice(0, 8).map(x => el('div', 'cambio', x)), o.pasos.length > 8 ? el('div', 'cambio', 'y ' + (o.pasos.length - 8) + ' más') : null,
      el('small', '', [o.aplicada_por, fechaHora(o.aplicada_en)].filter(Boolean).join(' · ')), estado, o.estado === 'aplicada' ? botonDeshacer(pid, o.id, estado) : null));
  }
  $('#mensajes').append(t); alFinal();
}
async function informe(r) {
  const m = burbuja('asistente', 'Preparando el informe…', '', 'pensando');
  try {
    const i = await window.chat.informe(r.proyectoId, r.herramienta, r.params);
    m.remove(); const b = burbuja('asistente', 'Listo: ' + i.titulo + (i.con_ia ? '' : ' (armado sin IA)'));
    if (i.url) b.append(boton('Abrir el informe', 'enlace', () => window.chat.ir(i.url)));
  } catch (x) { m.remove(); throw x; }
}

async function abrir(v) {
  abierto = v; $('#panel').hidden = !v; $('#fab').hidden = v;
  await window.chat.abrir(v);
  if (v) {
    const c = await window.chat.contexto();
    const o0 = el('option', '', 'Elige un proyecto…'); o0.value = '';
    $('#proyecto').replaceChildren(o0, ...c.proyectos.map(p => { const o = el('option', '', p.texto); o.value = p.id; return o; }));
    proyectoId = c.proyectoId && c.proyectos.some(p => p.id === c.proyectoId) ? c.proyectoId : 0;
    $('#proyecto').value = proyectoId || '';
    $('#conexion').textContent = c.conexion ? 'IA: ' + c.conexion + ' · los cambios se aplican solo cuando los confirmas' : 'Sin conexión de IA: entiendo órdenes directas y muestro los datos sin redactar';
    if (!$('#mensajes').children.length) {
      burbuja('asistente', 'Pregúntame sobre el proyecto o dime qué cambiar. Preparo los cambios, los revisas y tú confirmas.\n\nPor ejemplo: «' + EJEMPLOS.join('», «') + '».'); sugerencias(RAPIDAS);
    }
    $('#texto').focus();
  }
}
async function preguntar(texto) {
  const t = String(texto || '').trim();
  if (!t || ocupado) return;
  ocupado = true; $('#enviar').disabled = true; $('#texto').value = ''; sugerencias([]);
  for (const d of document.querySelectorAll('.datos[open]')) d.open = false;
  burbuja('usuario', t); historial.push({ rol: 'usuario', texto: t });
  const espera = burbuja('asistente', 'Pensando…', '', 'pensando');
  viva = { espera, datos: null, texto: null };
  const quitar = () => { espera.remove(); viva?.texto?.remove(); viva = null; };
  try {
    const r = await window.chat.enviar(t, historial.slice(0, -1));
    const datos = viva.datos; quitar();
    if (r.tipo === 'orden') {
      $('#mensajes').append(tarjeta(r.orden, r.proyectoId)); alFinal();
      historial.push({ rol: 'asistente', texto: 'Preparé: ' + r.orden.pasos.map(p => p.titulo).join('; ') });
    } else if (r.tipo === 'deshacer') await mostrarOrdenes(r.proyectoId, true);
    else if (r.tipo === 'informe') await informe(r);
    else {
      const b = burbuja('asistente', r.respuesta, r.sinIA ? 'Datos sin redactar con IA' : '');
      if (r.abrir) b.append(boton('Abrir en Project Web', 'enlace', () => window.chat.ir(r.abrir)));
      if (datos) { datos.open = true; $('#mensajes').append(datos); alFinal(); }
      historial.push({ rol: 'asistente', texto: r.respuesta });
    }
    sugerencias(r.sugerencias || []); alFinal();
  } catch (x) { quitar(); burbuja('asistente', errorDe(x), '', 'error'); }
  ocupado = false; $('#enviar').disabled = false; if (!$('#mensajes').contains(document.activeElement)) $('#texto').focus();
}
window.chat.alAvance(t => { const e = document.querySelector('.msg.pensando'); if (e) e.textContent = t.replace(/[.…]+$/, '') + '…'; });
window.chat.alDatos(d => { if (!viva || !d.resultados?.length) return; viva.datos = tablas(d.resultados); viva.datos.open = true; viva.espera.before(viva.datos); alFinal(); });
window.chat.alTexto(t => {
  if (!viva || !t) return;
  if (!viva.texto) { viva.texto = el('div', 'msg asistente vivo'); viva.espera.before(viva.texto); viva.espera.hidden = true; }
  viva.texto.textContent = t; alFinal();
});
const limpiar = () => { if (ocupado) return; historial.length = 0; $('#mensajes').replaceChildren(); abrir(true); };
$('#fab').addEventListener('click', () => abrir(true));
$('#cerrar').addEventListener('click', () => abrir(false));
$('#limpiar').addEventListener('click', limpiar);
$('#ampliar').addEventListener('click', () => { grande = !grande; window.chat.tamano(grande); const b = $('#ampliar'), t = grande ? 'Reducir' : 'Ampliar'; b.textContent = t; b.title = t + ' el panel'; });
$('#ordenes').addEventListener('click', async () => { if (ocupado) return; if (!proyectoId) return burbuja('asistente', 'Elige arriba un proyecto.'); try { await mostrarOrdenes(proyectoId); } catch (x) { burbuja('asistente', errorDe(x), '', 'error'); } });
$('#proyecto').addEventListener('change', async e => { if (ocupado) { e.target.value = proyectoId || ''; return; } await window.chat.proyecto(e.target.value); limpiar(); });
$('#forma').addEventListener('submit', e => { e.preventDefault(); preguntar($('#texto').value); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && abierto) abrir(false); });
