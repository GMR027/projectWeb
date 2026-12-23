'use strict';
const { json } = require('./api');
const { analizarLote } = require('./programador');
// Órdenes del asistente: el servidor dice si el mensaje es una orden, la entiende sin IA cuando es directa y, si no, entrega qué preguntarle al
// modelo. El modelo solo clasifica; el servidor identifica los registros, ensaya los pasos y los aplica cuando el usuario confirma.

function cliente({ servidor, sesion, proyectoId }) {
  let csrf = '';
  const pedir = async (ruta, campos) => {
    if (!csrf) csrf = (await json(await sesion(servidor + '/api/ia/consultas', { credentials: 'include' }), 'No se pudo conectar con Project Web')).csrf;
    const r = await sesion(servidor + ruta, { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': csrf }, body: new URLSearchParams({ proyecto: String(proyectoId), ...campos, _csrf: csrf }).toString() });
    return r;
  };
  return { pedir };
}

/** ¿El servidor aún no tiene las órdenes? (versión anterior o migración pendiente): el chat sigue solo en modo consulta */
const sinRutas = r => r.status === 404 || r.status === 405 || r.status === 503;

/**
 * @returns {{tipo:'pregunta'|'sin-soporte'|'informe'|'fuera'|'deshacer'|'orden'|'sin-ia', orden?:object}}
 */
async function interpretar({ servidor, sesion, proyectoId, texto, pagina = '', conexion, clave, alAvanzar, opciones = {} }) {
  const { pedir } = cliente({ servidor, sesion, proyectoId });
  const r = await pedir('/api/ia/orden/contexto', { texto, pagina });
  if (sinRutas(r)) return { tipo: 'sin-soporte' };
  const c = await json(r, 'No se pudo preparar la orden');
  if (c.tipo === 'ia') {
    if (!conexion) return { tipo: 'sin-ia' };
    alAvanzar?.('Entendiendo la orden…');
    const j = await analizarLote(conexion, clave, c.prompt, null, null, { ...opciones, json: c.esquema });
    const pasos = Array.isArray(j.pasos) ? j.pasos : [];
    if (!pasos.length && j.es_pregunta) return { tipo: 'pregunta' };
    if (!pasos.length) return { tipo: 'fuera', mensaje: String(j.no_puedo || '').trim() || 'No entendí qué cambiar. Dilo con el código de la actividad o el nombre del material.', abrir: '' };
    alAvanzar?.('Calculando los cambios…');
    return preparar({ servidor, sesion, proyectoId, texto, pagina, intenciones: pasos, ia: true, modelo: conexion.modelo || conexion.nombre || '' });
  }
  if (c.tipo === 'orden') { alAvanzar?.('Calculando los cambios…'); return preparar({ servidor, sesion, proyectoId, texto, pagina, intenciones: c.intenciones, ia: false }); }
  return c;
}

/** Ensaya los pasos en el servidor sin cambiar datos. `elecciones` = {intención: {clave: id}} cuando el usuario ya eligió entre opciones */
async function preparar({ servidor, sesion, proyectoId, texto, pagina = '', intenciones, ia, modelo = '', elecciones = {} }) {
  const { pedir } = cliente({ servidor, sesion, proyectoId });
  const j = await json(await pedir('/api/ia/orden/preparar', { texto, pagina, intenciones: JSON.stringify(intenciones), ia: ia ? '1' : '', modelo, elecciones: JSON.stringify(elecciones) }), 'No se pudo preparar la orden');
  return { tipo: 'orden', orden: { ...j.orden, modelo, pagina } };
}

async function confirmar({ servidor, sesion, proyectoId, orden, pasos }) {
  return json(await cliente({ servidor, sesion, proyectoId }).pedir('/api/ia/orden/confirmar', { orden: String(orden), pasos: JSON.stringify(pasos) }), 'No se pudo aplicar la orden');
}

async function deshacer({ servidor, sesion, proyectoId, orden = 0 }) {
  return json(await cliente({ servidor, sesion, proyectoId }).pedir('/api/ia/orden/deshacer', { orden: String(orden) }), 'No se pudo deshacer');
}

async function recientes({ servidor, sesion, proyectoId }) {
  const r = await sesion(servidor + '/api/ia/ordenes?proyecto=' + encodeURIComponent(proyectoId), { credentials: 'include' });
  return sinRutas(r) ? null : (await json(r, 'No se pudieron leer las órdenes')).ordenes;
}

module.exports = { interpretar, preparar, confirmar, deshacer, recientes };
