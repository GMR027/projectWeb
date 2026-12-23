'use strict';
const net = require('net');
// Qué puede hacer bien cada conexión de IA y qué herramientas habilita. Todo es heurístico y se calcula sin llamar al modelo.
const NIVELES = ['basico', 'medio', 'grande'];
const ETIQUETA_NIVEL = { basico: 'modelo pequeño', medio: 'modelo mediano', grande: 'modelo grande o en la nube' };
const VISION = /llava|vision|minicpm-v|moondream|bakllava|gemma-?3|qwen[\d.]*-?vl|\bvl\b|-vl|pixtral|gpt-4o|gpt-4\.1|gpt-5|o4|claude|gemini/i;

/** Tamaño del modelo en miles de millones de parámetros según su nombre (llama3.1:8b → 8), o null */
function parametrosB(modelo) {
  const m = /(\d+(?:\.\d+)?)\s*b\b/i.exec(String(modelo || ''));
  return m ? parseFloat(m[1]) : null;
}

/** ¿La dirección es de este equipo o de la red privada? */
function urlPrivada(url) {
  let h; try { h = new URL(url).hostname.replace(/^\[|\]$/g, '').toLowerCase(); } catch { return false; }
  if (net.isIPv6(h)) return h === '::1' || /^f[cd]|^fe80/.test(h);
  if (net.isIPv4(h)) { const [a, b] = h.split('.').map(Number); return a === 127 || a === 10 || (a === 192 && b === 168) || (a === 172 && b >= 16 && b <= 31); }
  return h === 'localhost' || h.endsWith('.localhost') || h.endsWith('.local') || h.endsWith('.lan') || !h.includes('.');
}

/** ¿Los datos se quedan en este equipo o en la red local? (los modelos «-cloud» de Ollama se ejecutan en sus servidores) */
function esLocal(conexion) {
  const c = conexion || {};
  if (c.tipo === 'ollama') return urlPrivada(c.url || 'http://localhost:11434') && !/[:-]cloud$/i.test(String(c.modelo || ''));
  return c.tipo === 'openai' && urlPrivada(c.url);
}

/** Tamaño y visión que informa Ollama de un modelo (entrada de /api/tags) */
function detalle(m) {
  const t = /^([\d.]+)\s*([MB])$/i.exec(String(m?.details?.parameter_size || ''));
  return { parametros: t ? parseFloat(t[1]) / (t[2].toUpperCase() === 'M' ? 1000 : 1) : null, vision: Array.isArray(m?.capabilities) ? m.capabilities.includes('vision') : null };
}

/**
 * @param conexion {tipo, modelo, url, nombre}
 * @param real     lo que informa Ollama del modelo (detalle()); sin eso se deduce del nombre
 * @returns {{nivel: 'basico'|'medio'|'grande', vision: boolean, local: boolean, nube: boolean, parametros: number|null}}
 */
function perfil(conexion, real = null) {
  const c = conexion || {};
  const tipo = c.tipo || '';
  const b = real?.parametros ?? parametrosB(c.modelo);
  const vision = real?.vision ?? VISION.test(String(c.modelo || ''));
  // Agentes de línea de comandos (Claude Code, opencode) y APIs de proveedores: modelos grandes en la nube.
  // Claude Code sí puede leer imágenes (las deja en una carpeta temporal y las abre con Read); opencode no.
  if (tipo === 'claude-code') return { nivel: 'grande', vision: true, local: false, nube: true, parametros: null };
  if (tipo === 'opencode') return { nivel: 'grande', vision: false, local: false, nube: true, parametros: null };
  if (tipo === 'anthropic' || ((tipo === 'openai' || tipo === 'opencode-api') && !urlPrivada(c.url))) return { nivel: 'grande', vision: VISION.test(String(c.modelo || (tipo === 'anthropic' ? 'claude' : ''))), local: false, nube: true, parametros: b };
  // Ollama o una API compatible apuntando a esta red: el tamaño sale del nombre del modelo
  let nivel = 'basico';
  if (b !== null) nivel = b >= 35 ? 'grande' : b >= 12 ? 'medio' : 'basico';
  const local = esLocal(c);
  return { nivel, vision, local, nube: !local, parametros: b };
}

const rango = n => NIVELES.indexOf(n);

/**
 * Evalúa una herramienta con el perfil de la conexión.
 * `requiere`: {minimo, recomendado, vision}. minimo = por debajo no se habilita; recomendado = por debajo funciona con límites.
 * @returns {{estado: 'ok'|'limitado'|'bloqueado', texto: string}}
 */
function evaluar(requiere, p) {
  const r = { minimo: 'basico', recomendado: 'basico', vision: false, ...(requiere || {}) };
  // Sin conexión no se bloquea nada: cada herramienta ya avisa que primero hay que guardar una
  if (!p) return { estado: 'limitado', texto: 'Aún no hay una conexión de IA: guarda una en «Ajustes → Configuración de IA».' };
  if (r.vision && !p.vision) return { estado: 'bloqueado', texto: 'Requiere un modelo con visión (por ejemplo llava o qwen-vl en Ollama, o una API/suscripción con imágenes).' };
  if (rango(p.nivel) < rango(r.minimo)) return { estado: 'bloqueado', texto: 'Requiere ' + ETIQUETA_NIVEL[r.minimo] + ' o mayor (tu conexión es ' + ETIQUETA_NIVEL[p.nivel] + '). Usa un modelo más potente, una API o tu suscripción.' };
  if (rango(p.nivel) < rango(r.recomendado)) return { estado: 'limitado', texto: 'Funciona, pero rinde mejor con ' + ETIQUETA_NIVEL[r.recomendado] + ' o mayor. Con tu conexión el análisis será más corto o menos fino.' };
  return { estado: 'ok', texto: 'Funciona bien con tu conexión actual.' };
}

module.exports = { parametrosB, perfil, esLocal, detalle, evaluar, NIVELES, ETIQUETA_NIVEL };
