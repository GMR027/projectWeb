'use strict';
const { json } = require('./api');
// Programador de actividades: manda al modelo los lotes que arma Project Web y devuelve sus respuestas ya como JSON
const prov = require('./providers');

const OPCIONES = { timeout: 15 * 60 * 1000, maxTokens: 8192 };

/** Extrae el objeto JSON de la respuesta de un modelo (con o sin ```json ... ```); null si no hay uno válido */
function extraerJson(texto) {
  const t = String(texto || '').trim();
  try { const j = JSON.parse(t); if (j && typeof j === 'object' && !Array.isArray(j)) return j; } catch { /* sigue */ }
  const i = t.indexOf('{'), f = t.lastIndexOf('}');
  if (i < 0 || f <= i) return null;
  try { const j = JSON.parse(t.slice(i, f + 1)); return j && typeof j === 'object' && !Array.isArray(j) ? j : null; } catch { return null; }
}

/**
 * Envía un lote; si la respuesta no es JSON se reintenta una vez pidiendo solo el JSON.
 * @param extra {json: esquema de la respuesta (por defecto cualquier JSON), alTexto, alEsperar}
 */
async function analizarLote(p, clave, prompt, alToken, imagenes, extra = {}) {
  const mensajes = [{ role: 'user', content: prompt }];
  const opciones = { ...OPCIONES, json: true, ...extra, ...(alToken ? { alAvanzar: alToken } : {}), ...(imagenes?.length ? { imagenes } : {}) };
  let texto = await prov.chat(p, clave, mensajes, opciones);
  let j = extraerJson(texto);
  if (!j) {
    texto = await prov.chat(p, clave, [...mensajes, { role: 'assistant', content: String(texto).slice(0, 4000) }, { role: 'user', content: 'Tu respuesta no fue un JSON válido. Responde de nuevo SOLO con el JSON del formato pedido, sin texto adicional ni bloques de código.' }], { ...opciones, json: true });
    j = extraerJson(texto);
  }
  if (!j) throw new Error('El modelo no devolvió un JSON válido (revisa que el modelo siga instrucciones; los muy pequeños suelen fallar).');
  return j;
}

/**
 * @param sesion  fetch con la sesión web del admin (session.fetch de la vista de Project Web)
 * @param alAvanzar fn({texto, hecho, total})
 * @param cancelado fn() → true si el usuario canceló
 */
async function ejecutar({ servidor, sesion, proyectoId, conexion, clave, alAvanzar, cancelado }) {
  alAvanzar({ texto: 'Leyendo el programa, materiales, submittals y bitácora…', hecho: 0, total: 1 });
  const ctx = await json(await sesion(servidor + '/api/programador/contexto?proyecto=' + encodeURIComponent(proyectoId), { credentials: 'include' }), 'No se pudo leer el proyecto');
  if (!ctx.lotes.length) throw new Error('No hay actividades por analizar: todas están iniciadas, terminadas o son hitos.');
  const respuestas = [], fallidos = [], total = ctx.lotes.length + 1;
  for (let i = 0; i < ctx.lotes.length; i++) {
    if (cancelado()) throw new Error('Análisis cancelado.');
    const lote = ctx.lotes[i], base = 'Analizando ' + lote.titulo, inicio = Date.now();
    alAvanzar({ texto: base + '…', hecho: i, total });
    try {
      respuestas.push(await analizarLote(conexion, clave, lote.prompt, a => {
        const min = Math.floor((Date.now() - inicio) / 60000);
        alAvanzar({ texto: base + (a.fase === 'leyendo' ? ' · leyendo' : ' · escribiendo: ' + a.tokens + ' fragmentos') + (min ? ' · ' + min + ' min' : '') + '…', hecho: i, total });
      }, undefined, lote.esquema ? { json: lote.esquema } : {}));
    } catch (x) {
      if (/cancelado/i.test(x.message)) throw x;
      fallidos.push(base + ': ' + x.message);   // las fechas las calcula Project Web: sin la IA solo falta la explicación
    }
  }
  alAvanzar({ texto: 'Calculando el programa propuesto con el calendario…', hecho: total - 1, total });
  const cuerpo = new URLSearchParams({ proyecto: String(proyectoId), datos: JSON.stringify({ modelo: conexion.nombre + (conexion.modelo ? ' · ' + conexion.modelo : ''), respuestas }), _csrf: ctx.csrf });
  const r = await json(await sesion(servidor + '/api/programador/propuesta', { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': ctx.csrf }, body: cuerpo.toString() }), 'No se pudo guardar la propuesta');
  return { id: r.id, resumen: r.resumen, proyecto: ctx.proyecto, fallidos };
}

module.exports = { extraerJson, analizarLote, ejecutar };
