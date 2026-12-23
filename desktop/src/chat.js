'use strict';
const { json } = require('./api');
const ordenes = require('./ordenes');
const prov = require('./providers');
// Asistente del proyecto. Un mensaje puede ser una orden (ver ordenes.js: se prepara y el usuario confirma), un informe o una pregunta.
// En las preguntas la IA no escribe consultas libres: elige entre consultas predefinidas de solo lectura del servidor, el servidor las
// ejecuta y la IA redacta la respuesta con esos datos. Sin conexión de IA se muestran los datos de las consultas que sugiere el servidor.
const { analizarLote } = require('./programador');

const MAX_DATOS = 7000;
const MSG_SOLO_LECTURA = 'Este chat solo consulta datos, no los modifica: el servidor todavía no acepta órdenes. Para cambiar algo usa las herramientas de IA o edítalo directamente en Project Web.';
const MSG_SIN_CAMBIOS = 'No se cambió nada: esta respuesta solo consulta datos. Para cambiar algo pídelo como orden (por ejemplo «pon la 3.2 al 80 %») y confírmalo.';

/** ¿Pide la pregunta hacer un cambio? (verbo de acción al inicio, con o sin «puedes…»). Se decide sin el modelo para que nunca invente que lo hizo */
function pideCambio(q) {
  const t = String(q).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
  const verbos = 'borr|elimin|quit|cre|agreg|anad|cambi|modific|mueve|mover|mueva|aprueb|aprob|acept|rechaz|marc|actualiz|edit|renombr|reprogram|adelant|atras|pon|sub|baj|guard|ejecut|aplic|revert|deshac|deshag';
  // «Borra la 3.2» (imperativo al inicio) o «puedes cambiar…», «quiero que apruebes…» (con prefijo cortés: cualquier forma del verbo)
  return new RegExp('^(por favor[, ]*)?(((puedes|podrias|podria|me puedes|quiero que|necesito que|quisiera que|hazme|haz que)\\s+(' + verbos + ')\\w*)|((borra|elimina|quita|crea|agrega|anade|cambia|modifica|mueve|aprueba|acepta|rechaza|marca|actualiza|edita|renombra|reprograma|adelanta|atrasa|pon|sube|baja|guarda|ejecuta|aplica|revierte|deshaz)\\b))').test(t);
}
/** Si el modelo afirma haber hecho algo, se advierte: no pudo hacerlo */
function afirmaAccion(r) {
  return /\b(he|hemos|ya|se ha|se han|fue|fueron|quedo|quedaron)\s+(eliminad|borrad|creado|creada|modificad|actualizad|cambiad|movid|agregad|aprobad|aceptad|renombrad|reprogramad|guardad)/i.test(String(r).normalize('NFD').replace(/[\u0300-\u036f]/g, ''));
}

function promptPlan(catalogo, pregunta) {
  const lineas = Object.entries(catalogo).map(([n, c]) => `- ${n}: ${c.descripcion}${c.parametros.length ? ' Parámetros: ' + c.parametros.join(', ') + '.' : ''}`);
  return 'Eres el asistente de un proyecto de construcción. Para responder la pregunta del usuario elige hasta 3 de estas consultas de SOLO LECTURA (usa exactamente esos nombres) y sus parámetros.\n\n'
    + lineas.join('\n') + '\n\nPregunta: "' + pregunta + '"\n\nSi la pregunta pide CAMBIAR datos (crear, borrar, mover, aprobar), devuelve consultas vacías y modificar=true.\n'
    + 'Devuelve SOLO un JSON: {"consultas":[{"nombre":"actividades","params":{"estado":"atrasadas"}}],"modificar":false}';
}

function promptRespuesta(pregunta, historial, datos, conTabla) {
  const previo = (historial || []).slice(-4).map(m => (m.rol === 'usuario' ? 'Usuario: ' : 'Asistente: ') + String(m.texto).slice(0, 400)).join('\n');
  return 'Eres el asistente de un proyecto de construcción. Responde en español, claro y breve, usando SOLO los datos de abajo; si faltan datos para responder, dilo y sugiere qué consultar. No inventes cifras ni nombres. Cita códigos de actividad y fechas tal como aparecen. En esta respuesta solo consultas: nunca digas que creaste, borraste, cambiaste o aprobaste algo.\n\n'
    + (previo ? '## CONVERSACIÓN PREVIA\n' + previo + '\n\n' : '') + '## DATOS DEL PROYECTO\n' + String(datos).slice(0, MAX_DATOS) + '\n\n## PREGUNTA\n' + pregunta
    + '\n\n' + (conTabla ? 'El usuario YA VE esos datos en una tabla: no los listes ni repitas fechas una por una. Contesta directamente la pregunta en 1 a 3 frases, con las cifras tal como aparecen; si son varios registros empieza por cuántos son en total. No digas cuál es más urgente ni recomiendes nada que los datos no digan, y no llames «código» a un número que no lo sea. ' : 'Empieza por la conclusión; si son muchos registros nombra los 5 más importantes y di cuántos hay. ') + PLANO;
}

const PLANO = 'Devuelve SOLO el texto de la respuesta, sin JSON ni títulos (puede usar saltos de línea y viñetas con guion).';

/** Preguntas de seguimiento según lo consultado: son fijas para no gastar tiempo del modelo en redactarlas */
const SEGUIR = {
  resumen: ['¿Qué actividades están atrasadas?', '¿Qué está detenido?'], actividades: ['¿Qué está detenido?', '¿Qué materiales llegan tarde?'], actividad: ['¿Qué está detenido?'],
  materiales: ['¿Qué materiales faltan por comprar?', 'Submittals pendientes'], bloqueos: ['Restricciones activas', 'Pendientes de punch abiertos'], punch: ['Punch vencidos', '¿Qué está detenido?'],
  rfi: ['RFI vencidos', '¿Qué está detenido?'], salud: ['¿Qué está detenido?', '¿Qué actividades están atrasadas?'], restricciones: ['¿Qué está detenido?'], submittals: ['¿Qué materiales llegan tarde?'],
};
function seguimiento(nombres, pregunta) {
  const q = String(pregunta).toLowerCase();
  return [...new Set([...nombres.flatMap(n => SEGUIR[n] || []), '¿Qué sigue esta semana?', 'Resumen del proyecto'])].filter(x => x.toLowerCase() !== q).slice(0, 3);
}
const SALUDO = /^(hola|buen[oa]s? (d[ií]as|tardes|noches)|buenas|gracias|muchas gracias|ok|listo)\b[\s,.!¡]*(buen[oa]s? (d[ií]as|tardes|noches)|gracias)?[\s.!]*$/i;

/**
 * @param pagina ruta abierta en Project Web («esta actividad» sale de ahí)
 * @param alDatos fn({texto, resultados}) en cuanto hay datos, antes de redactar
 * @param alTexto fn(texto acumulado) mientras el modelo escribe
 * @returns {{tipo:'respuesta'|'orden'|'informe'|'deshacer', respuesta?, consultas?, sinIA?, sugerencias?, orden?, herramienta?, params?, abrir?}}
 */
async function responder({ servidor, sesion, proyectoId, pregunta, historial, conexion, clave, pagina = '', alAvanzar, alDatos, alTexto }) {
  const q = String(pregunta || '').trim().slice(0, 600);
  if (!q) throw new Error('Escribe una pregunta.');
  if (!(proyectoId > 0)) throw new Error('Abre un proyecto en Project Web para preguntar sobre él.');
  const decir = (respuesta, mas = {}) => ({ tipo: 'respuesta', respuesta, consultas: [], sinIA: false, sugerencias: [], ...mas });
  if (SALUDO.test(q)) return decir('Dime qué necesitas: puedo consultar el proyecto o preparar cambios para que los confirmes.', { sugerencias: seguimiento([], q) });

  // 1. ¿Es una orden o un informe?
  const o = await ordenes.interpretar({ servidor, sesion, proyectoId, texto: q, pagina, conexion, clave, alAvanzar, opciones: alTexto ? { alEsperar: () => alAvanzar?.('En espera del modelo local') } : {} });
  if (o.tipo === 'orden' || o.tipo === 'informe' || o.tipo === 'deshacer') return { consultas: [], sinIA: false, sugerencias: [], ...o };
  if (o.tipo === 'fuera') return decir(o.mensaje, { abrir: o.abrir || '' });
  if (o.tipo === 'sin-ia' && pideCambio(q)) return decir('Para entender esa orden hace falta una conexión de IA. Sin ella entiendo órdenes directas, por ejemplo «pon la 3.2 al 80 %» o «recorre la 4.1 tres días».');
  if (o.tipo === 'sin-soporte' && pideCambio(q)) return decir(MSG_SOLO_LECTURA, { sugerencias: ['¿Qué hay pendiente en el análisis inteligente?', 'Resumen del proyecto'] });

  // 2. Pregunta: si las palabras clave bastan no se le pide un plan al modelo
  alAvanzar?.('Consultando el proyecto…');
  const cat = await json(await sesion(servidor + '/api/ia/consultas', { credentials: 'include' }), 'No se pudo conectar con Project Web');
  const consultar = async campos => json(await sesion(servidor + '/api/ia/consulta', { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': cat.csrf }, body: new URLSearchParams({ proyecto: String(proyectoId), pregunta: q, _csrf: cat.csrf, ...campos }).toString() }), 'No se pudo consultar el proyecto');
  let datos = null;
  if (conexion) {
    datos = await consultar({ consultas: '[]', solo_claras: '1' });
    if (!datos.claras) datos = null;   // no se entendió completa (o el servidor es anterior): que planee el modelo
  }
  if (!datos) {
    let plan = [], modificar = false;
    if (conexion) {
      alAvanzar?.('Eligiendo qué consultar…');
      try {
        const j = await analizarLote(conexion, clave, promptPlan(cat.consultas, q), null);
        modificar = !!j.modificar;
        plan = (Array.isArray(j.consultas) ? j.consultas : []).filter(c => c && typeof c.nombre === 'string' && cat.consultas[c.nombre]).slice(0, 3).map(c => ({ nombre: c.nombre, params: c.params && typeof c.params === 'object' ? c.params : {} }));
      } catch { /* si el modelo falla se usan las consultas por palabras clave */ }
      if (modificar && !plan.length && o.tipo === 'sin-soporte') return decir(MSG_SOLO_LECTURA, { sugerencias: ['¿Qué hay pendiente en el análisis inteligente?', 'Resumen del proyecto'] });
      alAvanzar?.('Consultando el proyecto…');
    }
    // el servidor completa el plan del modelo con las consultas que sugieren las palabras clave (un modelo pequeño a veces elige mal)
    datos = await consultar({ consultas: JSON.stringify(plan), completar: '1' });
  }
  const nombres = datos.resultados.map(r => r.nombre);
  const listo = { consultas: nombres, sugerencias: seguimiento(nombres, q) };
  if (!conexion) return decir(datos.texto, { ...listo, sinIA: true, sugerencias: [] });
  alDatos?.({ texto: datos.texto, resultados: datos.resultados });
  alAvanzar?.('Redactando la respuesta…');
  try {
    const respuesta = limpiar(await prov.chat(conexion, clave, [{ role: 'user', content: promptRespuesta(q, historial, datos.texto, !!alDatos) }], { maxTokens: alDatos ? 350 : 900, alTexto: alTexto && (t => alTexto(limpiar(t))) }));
    if (!respuesta) throw new Error('vacía');
    return decir((afirmaAccion(respuesta) ? '⚠ ' + MSG_SIN_CAMBIOS + '\n\n' : '') + respuesta.slice(0, 4000), listo);
  } catch (x) {
    if (/cancel|abort/i.test(String(x?.message))) throw x;
    return decir('No pude redactar la respuesta con el modelo; estos son los datos consultados:\n\n' + datos.texto, { ...listo, sinIA: true, sugerencias: [] });
  }
}

/** El modelo a veces envuelve el texto en un JSON o usa negritas de Markdown que el chat no pinta */
function limpiar(t) {
  let s = String(t || '').trim();
  const m = /^(?:```(?:json)?\s*)?\{\s*"respuesta"\s*:\s*"((?:[^"\\]|\\.)*)/.exec(s);
  if (m) s = m[1].replace(/\\n/g, '\n').replace(/\\"/g, '"').replace(/\\\\/g, '\\');
  return s.replace(/\*\*(.+?)\*\*/g, '$1').replace(/^#+\s*/gm, '').trim();
}

module.exports = { responder, promptPlan, promptRespuesta, pideCambio, afirmaAccion, seguimiento, limpiar };
