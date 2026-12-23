'use strict';
// Conexión con modelos: Ollama (local), APIs compatibles con OpenAI, API de Anthropic y agentes CLI (Claude Code, opencode)
const { execFile, spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const httpNodo = require('http');
const https = require('https');
const { Readable } = require('stream');
const { AsyncLocalStorage } = require('async_hooks');
const capacidad = require('./capacidad');
const { crearCola } = require('./tareas');

const TIPOS = {
  ollama: { etiqueta: 'Ollama (local)', url: 'http://localhost:11434', clave: false },
  openai: { etiqueta: 'API compatible con OpenAI', url: 'https://api.openai.com/v1', clave: true },
  anthropic: { etiqueta: 'API de Anthropic', url: 'https://api.anthropic.com', clave: true },
  'claude-code': { etiqueta: 'Claude Code (CLI, tu suscripción)', bin: 'claude', args: (c, texto) => ['-p', texto], imagenes: true },
  'opencode-api': { etiqueta: 'opencode Zen (API key)', url: 'https://opencode.ai/zen/v1', clave: true },
  // el modelo va SIEMPRE en --model: sin él, opencode usa su modelo por defecto (capa gratuita, con límite de uso)
  opencode: { etiqueta: 'opencode (CLI)', bin: 'opencode', modelo: true, args: (c, texto) => ['run', ...(c?.modelo ? ['--model', c.modelo] : []), texto] },
};
const esOpenAI = t => t === 'openai' || t === 'opencode-api';   // opencode Zen habla el protocolo de OpenAI
const TIMEOUT_MS = 120000;
const MAX_RESPUESTA = 16 * 1024 * 1024;   // tope de texto para no llenar la memoria con una respuesta descontrolada
// opencode aprueba por defecto cualquier escritura o comando: en la carpeta temporal de la consulta se le quitan esos permisos
const CFG_OPENCODE = JSON.stringify({ permission: { edit: 'deny', shell: 'deny', webfetch: 'deny' } }, null, 1);
const escribirCfgOpencode = carpeta => fs.writeFileSync(path.join(carpeta, 'opencode.json'), CFG_OPENCODE);

// Uso de la suscripción de Claude Code: % de las ventanas de 5 h / 7 días (las informa el propio CLI) y tokens gastados hoy desde esta app
let usoArchivo = null;
let usoCli = { ventanas: {}, actualizado: 0, hoy: { fecha: '', entrada: 0, salida: 0, cache: 0, costo: 0, llamadas: 0 } };
function usoConfigurar(ruta) { usoArchivo = ruta; try { usoCli = { ...usoCli, ...JSON.parse(fs.readFileSync(ruta, 'utf8')) }; } catch { /* sin datos previos */ } }
const usoGuardar = () => { if (usoArchivo) fs.writeFile(usoArchivo, JSON.stringify(usoCli), () => {}); };
const diaActual = () => new Date().toLocaleDateString('sv');
function usoVentanas(info) {
  const w = info?.unifiedWindows || (info?.rateLimitType ? { [info.rateLimitType]: { utilization: info.utilization, resetsAt: info.resetsAt } } : null);
  if (!w) return;
  for (const [k, v] of Object.entries(w)) if (typeof v?.utilization === 'number') usoCli.ventanas[k] = { utilization: v.utilization, resetsAt: v.resetsAt };
  usoCli.actualizado = Date.now(); usoGuardar();
}
function usoResultado(r) {
  const u = r?.usage; if (!u) return;
  if (usoCli.hoy.fecha !== diaActual()) usoCli.hoy = { fecha: diaActual(), entrada: 0, salida: 0, cache: 0, costo: 0, llamadas: 0 };
  const h = usoCli.hoy;
  h.entrada += u.input_tokens || 0; h.salida += u.output_tokens || 0; h.cache += (u.cache_read_input_tokens || 0) + (u.cache_creation_input_tokens || 0);
  h.costo += r.total_cost_usd || 0; h.llamadas++; usoGuardar();
}
const uso = () => (usoCli.hoy.fecha === diaActual() ? usoCli : { ...usoCli, hoy: { fecha: diaActual(), entrada: 0, salida: 0, cache: 0, costo: 0, llamadas: 0 } });
/** Consulta mínima para que el CLI informe el % de uso de la suscripción (solo si el dato tiene más de `minutos`) */
function usoSondear(minutos = 10) {
  if (soloLocal() || Date.now() - usoCli.actualizado < minutos * 60000) return Promise.resolve(uso());
  return new Promise(resolve => {
    const cwd = fs.mkdtempSync(path.join(os.tmpdir(), 'pwd-'));
    const hijo = spawn('claude', ['-p', 'ok', '--output-format', 'stream-json', '--verbose', '--no-session-persistence', '--tools', ''], { cwd, env: entorno(), stdio: ['ignore', 'pipe', 'ignore'] });
    let resto = '';
    const fin = () => { clearTimeout(tope); fs.rm(cwd, { recursive: true, force: true }, () => {}); resolve(uso()); };
    const tope = setTimeout(() => { hijo.kill(); }, 45000);
    const linea = l => { try { const j = JSON.parse(l); if (j.type === 'rate_limit_event') usoVentanas(j.rate_limit_info); else if (j.type === 'result') usoResultado(j); } catch { /* línea parcial */ } };
    hijo.stdout.on('data', d => { resto += d; const ps = resto.split('\n'); resto = ps.pop(); ps.forEach(linea); });
    hijo.on('error', fin); hijo.on('close', fin);
  });
}

function urlBase(p) {
  const u = new URL(p.url || TIPOS[p.tipo].url);
  if (!['http:', 'https:'].includes(u.protocol) || u.username || u.password) throw new Error('URL no válida (http/https sin usuario ni contraseña)');
  return u.toString().replace(/\/+$/, '');
}

/**
 * Como fetch pero sin el límite de ~5 min que fetch (undici) impone a la espera de las cabeceras: un modelo en CPU puede
 * tardar mucho en empezar a responder. `timeout` es el tope total de la petición.
 */
function fetchLargo(url, { method = 'GET', headers = {}, body, timeout = TIMEOUT_MS, senal } = {}) {
  return new Promise((resolve, reject) => {
    const u = new URL(url);
    const req = (u.protocol === 'https:' ? https : httpNodo).request(u, { method, headers: { ...headers, ...(body ? { 'Content-Length': Buffer.byteLength(body) } : {}) } }, res => {
      const web = Readable.toWeb(res);
      resolve({
        ok: res.statusCode >= 200 && res.statusCode < 300, status: res.statusCode, body: web,
        text: async () => { const l = web.getReader(), d = new TextDecoder(); let t = ''; for (;;) { const { done, value } = await l.read(); if (done) return t + d.decode(); t += d.decode(value, { stream: true }); } },
      });
    });
    const tope = setTimeout(() => req.destroy(new Error('Tiempo de espera agotado (' + Math.round(timeout / 60000) + ' min)')), timeout);
    const cortar = () => req.destroy(new Error('Análisis cancelado.'));
    if (senal?.aborted) cortar(); else senal?.addEventListener('abort', cortar, { once: true });
    req.on('close', () => { clearTimeout(tope); senal?.removeEventListener('abort', cortar); });
    req.on('error', e => reject(new Error(e.code === 'ECONNREFUSED' ? 'No se pudo conectar con ' + u.host + ' (¿está en marcha?)' : e.message)));
    req.end(body);
  });
}

async function http(url, opciones, timeout = TIMEOUT_MS) {
  const r = await fetchLargo(url, { ...opciones, timeout });
  const texto = await r.text();
  if (texto.length > MAX_RESPUESTA) throw new Error('La respuesta del modelo supera el tamaño máximo permitido');
  let j = null; try { j = JSON.parse(texto); } catch { /* respuesta no JSON */ }
  if (!r.ok) throw new Error('El servidor respondió ' + r.status + (j && (j.error?.message || j.error) ? ': ' + (j.error.message || j.error) : ''));
  return j;
}

// Al lanzar la app desde el menú del escritorio puede llegar SIN PATH (se comprobó en este equipo: la app
// arranca con el entorno vacío): entonces se usa el del sistema y se añaden las rutas donde suelen quedar
// los agentes CLI — opencode en ~/.opencode/bin, claude en ~/.local/bin (por eso Claude sí se encontraba)
const PATH_SISTEMA = '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin';
const rutasAgentes = () => ['.opencode/bin', '.local/bin', '.claude/local', '.npm-global/bin', '.bun/bin'].map(r => path.join(os.homedir(), r));
const rutasExtra = () => [...rutasAgentes(), '/usr/local/bin', '/opt/homebrew/bin', '/usr/bin', '/bin'];

/** Entorno para ejecutar los CLI: el del proceso (o el del sistema si vino vacío) más las rutas de los agentes */
function entorno() {
  const actual = (process.env.PATH || '').split(path.delimiter).filter(Boolean);
  const base = actual.length ? actual : PATH_SISTEMA.split(path.delimiter);
  return { ...process.env, PATH: [...base, ...rutasExtra().filter(d => !base.includes(d))].join(path.delimiter) };
}

/** Quita los códigos de color y las líneas de estado de los agentes («> build · modelo») que los CLI imprimen en stderr */
function limpiarCli(t) {
  return String(t || '').split('\n').map(l => l.replace(/\x1b\[[0-9;]*m/g, '').trim()).filter(l => l && !l.startsWith('> ')).join(' ').slice(0, 400);
}

function errorCli(bin, err, errout) {
  if (err.code === 'ENOENT') return new Error(bin + ' no está instalado o no está en el PATH (esta app también mira en ' + rutasAgentes().map(r => r.replace(os.homedir(), '~')).join(', ') + ')');
  const texto = limpiarCli(errout || err.message);
  if (/free usage limit/i.test(texto))   // opencode: se agotó la cuota de los modelos gratuitos
    return new Error(texto + ' (se agotó la cuota de los modelos gratuitos: elige otro modelo con «Listar modelos», por ejemplo uno de opencode-go/, o conecta un proveedor con «opencode auth» en el terminal).');
  return new Error(texto || err.message);
}

const MAX_SALIDA = 8 * 1024 * 1024;
/**
 * Ejecuta un CLI y devuelve su stdout. La entrada estándar va «ignore»: opencode trata la entrada abierta como una sesión
 * interactiva y, sin datos, termina sin responder (código 130) — con execFile le pasa justo eso.
 */
function cli(bin, args, timeout = TIMEOUT_MS, preparar = null) {
  return new Promise((resolve, reject) => {
    // cwd temporal: el agente no debe tocar ningún proyecto del usuario
    const cwd = fs.mkdtempSync(path.join(os.tmpdir(), 'pwd-'));
    const limpiar = () => fs.rm(cwd, { recursive: true, force: true }, () => {});
    try { preparar?.(cwd); } catch (e) { limpiar(); return reject(e); }
    const hijo = spawn(bin, args, { cwd, env: entorno(), stdio: ['ignore', 'pipe', 'pipe'] });
    let out = '', errout = '', agotado = false, lleno = false;
    const acabar = (f, v) => { clearTimeout(tope); limpiar(); f(v); };
    const tope = setTimeout(() => { agotado = true; hijo.kill(); setTimeout(() => hijo.kill('SIGKILL'), 5000).unref(); }, timeout);
    hijo.stdout.on('data', d => { out += d; if (out.length > MAX_SALIDA) { lleno = true; hijo.kill('SIGKILL'); } });
    hijo.stderr.on('data', d => { errout += d; });
    hijo.on('error', e => acabar(reject, errorCli(bin, e, '')));
    hijo.on('close', (codigo, senal) => {
      if (agotado) return acabar(reject, new Error('Tiempo de espera agotado (' + Math.round(timeout / 60000) + ' min)'));
      if (lleno) return acabar(reject, new Error('La respuesta de ' + bin + ' supera el tamaño máximo permitido'));
      if (codigo !== 0 || senal) return acabar(reject, errorCli(bin, { code: codigo, message: 'El proceso terminó con código ' + codigo + (senal ? ' (' + senal + ')' : '') }, errout));
      acabar(resolve, out.trim());
    });
  });
}

/** Los agentes CLI reciben un solo texto: la instrucción de sistema (si hay) y el historial completo van dentro de él */
function guion(mensajes) {
  const dialogo = mensajes.filter(m => m.role !== 'system');
  const ultimo = dialogo.pop();
  if (!ultimo) return '';
  if (!dialogo.length) return ultimo.content;
  return 'Conversación hasta ahora:\n\n' + dialogo.map(m => (m.role === 'assistant' ? 'Asistente' : 'Usuario') + ': ' + m.content).join('\n\n')
    + '\n\nResponde ahora al último mensaje del usuario, teniendo en cuenta lo anterior:\n\n' + ultimo.content;
}
const sistemaDe = mensajes => mensajes.filter(m => m.role === 'system').map(m => m.content).join('\n\n');
const EXT_IMG = { 'image/png': 'png', 'image/jpeg': 'jpg', 'image/jpg': 'jpg', 'image/webp': 'webp', 'image/gif': 'gif' };

/**
 * Claude Code con la sesión de suscripción del terminal: historial e instrucción de sistema completos, imágenes (se dejan en la
 * carpeta temporal y se leen con la herramienta Read, lo único permitido) y progreso en streaming.
 */
function claudeCode(mensajes, opts, timeout) {
  return new Promise((resolve, reject) => {
    const cwd = fs.mkdtempSync(path.join(os.tmpdir(), 'pwd-'));
    const limpiar = () => fs.rm(cwd, { recursive: true, force: true }, () => {});
    let prompt = guion(mensajes);
    const rutas = (opts.imagenes || []).map((im, i) => {
      const f = 'imagen-' + (i + 1) + '.' + (EXT_IMG[im.mime] || 'jpg');
      fs.writeFileSync(path.join(cwd, f), Buffer.from(im.base64, 'base64'));
      return f;
    });
    if (rutas.length) prompt = 'Se adjuntan ' + rutas.length + ' imagen(es) en estos archivos: ' + rutas.join(', ') + '. Ábrelas con la herramienta Read antes de responder.\n\n' + prompt;
    const sistema = sistemaDe(mensajes);
    const args = ['-p', prompt, '--output-format', 'stream-json', '--verbose', '--include-partial-messages', '--no-session-persistence',
      ...(rutas.length ? ['--tools', 'Read', '--allowedTools', 'Read'] : ['--tools', '']), ...(sistema ? ['--append-system-prompt', sistema] : [])];
    const hijo = spawn('claude', args, { cwd, env: entorno(), stdio: ['ignore', 'pipe', 'pipe'] });
    let resto = '', out = '', final = null, n = 0, errtxt = '', terminado = false, lleno = false;
    const acabar = (f, v) => { if (terminado) return; terminado = true; clearTimeout(tope); limpiar(); f(v); };
    const tope = setTimeout(() => { hijo.kill(); acabar(reject, new Error('Tiempo de espera agotado (' + Math.round(timeout / 60000) + ' min)')); }, timeout);
    opts.alAvanzar?.({ tokens: 0, fase: 'leyendo' });
    const linea = l => {
      let j; try { j = JSON.parse(l); } catch { return; }
      if (j.type === 'stream_event' && j.event?.delta?.type === 'text_delta') { n++; if (n % 5 === 0) opts.alAvanzar?.({ tokens: n, fase: 'escribiendo' }); }
      else if (j.type === 'rate_limit_event') usoVentanas(j.rate_limit_info);
      else if (j.type === 'result') { final = j; usoResultado(j); }
    };
    hijo.stdout.on('data', d => {
      if (out.length + d.length > MAX_SALIDA) { lleno = true; hijo.kill('SIGKILL'); return; }
      out += d; resto += d; const partes = resto.split('\n'); resto = partes.pop(); partes.forEach(linea);
    });
    hijo.stderr.on('data', d => { errtxt += d; });
    hijo.on('error', e => acabar(reject, errorCli('claude', e, '')));
    hijo.on('close', () => {
      if (lleno) return acabar(reject, new Error('La respuesta de Claude Code supera el tamaño máximo permitido'));
      if (resto.trim()) linea(resto);
      if (final && !final.is_error) { opts.alAvanzar?.({ tokens: n, fase: 'listo' }); return acabar(resolve, String(final.result ?? '').trim()); }
      const motivo = String(final?.result || errtxt || 'Claude Code terminó sin respuesta').trim();
      acabar(reject, new Error(/log ?in|auth|credential|401/i.test(motivo) ? 'Claude Code no tiene sesión: ejecuta «claude» en el terminal e inicia sesión (/login). ' + motivo.slice(0, 200) : motivo.slice(0, 400)));
    });
  });
}

/**
 * @param mensajes [{role:'user'|'assistant', content}]
 * @param opts {timeout (ms), maxTokens, json (true o un esquema JSON), senal (AbortSignal), alAvanzar, alTexto(texto acumulado)}
 */
/** Adjunta imágenes [{mime, base64}] al primer mensaje del usuario con el formato de cada proveedor */
function conImagenes(tipo, mensajes, imagenes) {
  if (!imagenes?.length) return mensajes;
  let hecho = false;
  return mensajes.map(m => {
    if (hecho || m.role !== 'user') return m;
    hecho = true;
    if (tipo === 'ollama') return { ...m, images: imagenes.map(i => i.base64) };
    if (esOpenAI(tipo)) return { ...m, content: [{ type: 'text', text: m.content }, ...imagenes.map(i => ({ type: 'image_url', image_url: { url: 'data:' + i.mime + ';base64,' + i.base64 } }))] };
    return { ...m, content: [...imagenes.map(i => ({ type: 'image', source: { type: 'base64', media_type: i.mime, data: i.base64 } })), { type: 'text', text: m.content }] };
  });
}

async function chatSinMedir(p, clave, mensajes, opts = {}) {
  const timeout = opts.timeout || TIMEOUT_MS;
  const t = TIPOS[p.tipo];
  if (!t) throw new Error('Tipo de conexión desconocido');
  if (opts.imagenes?.length && t.bin && !t.imagenes) throw new Error('Esta conexión (agente de línea de comandos) no admite imágenes: usa Ollama con un modelo de visión o una API con visión.');
  if (p.tipo === 'claude-code') return claudeCode(mensajes, opts, timeout);
  if (t.bin) {
    if (p.tipo === 'opencode' && !p.modelo) throw new Error('Esta conexión no tiene modelo elegido: ábrela, pulsa «Listar modelos» y elige uno (por ejemplo opencode-go/mimo-v2.6-flash, o uno …-free).');
    const texto = [sistemaDe(mensajes), guion(mensajes)].filter(Boolean).join('\n\n');
    opts.alAvanzar?.({ tokens: 0, fase: 'leyendo' });   // los CLI no dan streaming: solo se avisa al empezar y al terminar
    const salida = await cli(t.bin, t.args(p, texto), timeout, p.tipo === 'opencode' ? escribirCfgOpencode : null);
    opts.alAvanzar?.({ tokens: 0, fase: 'listo' });
    return salida;
  }
  mensajes = conImagenes(p.tipo, mensajes, opts.imagenes);
  if (!p.modelo) throw new Error('Indica el modelo en la conexión');
  const base = urlBase(p);
  if (p.tipo === 'ollama') return ollamaChat(base, p.modelo, mensajes, opts, timeout);
  if (!clave) throw new Error('Falta la API key de esta conexión');
  if (esOpenAI(p.tipo)) {
    const j = await http(base + '/chat/completions', { method: 'POST', headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + clave }, body: JSON.stringify({ model: p.modelo, messages: mensajes }) }, timeout);
    return j?.choices?.[0]?.message?.content ?? '';
  }
  const j = await http(base + '/v1/messages', { method: 'POST', headers: { 'Content-Type': 'application/json', 'x-api-key': clave, 'anthropic-version': '2023-06-01' }, body: JSON.stringify({ model: p.modelo, max_tokens: opts.maxTokens || 4096, messages: mensajes }) }, timeout);
  return (j?.content || []).filter(b => b.type === 'text').map(b => b.text).join('');
}

// ---- Medidor de uso: cada llamada al modelo hecha dentro de conUso({herramienta, proyectoId}, fn) se informa a alMedir ----
const almacenUso = new AsyncLocalStorage();
let alMedir = null;
const conUso = (ctx, fn) => almacenUso.run(ctx, fn);
/** Las llamadas al modelo hechas dentro de fn se cortan al abortar la señal */
const conSenal = (senal, fn) => almacenUso.run({ ...almacenUso.getStore(), senal }, fn);
const medirUso = fn => { alMedir = fn; };
const largo = m => (Array.isArray(m) ? m : []).reduce((n, x) => n + (typeof x.content === 'string' ? x.content.length : JSON.stringify(x.content || '').length), 0);

// «Solo modelos locales»: con el interruptor encendido ninguna llamada sale del equipo o de la red local
let soloLocal = () => false;
const fijarSoloLocal = fn => { soloLocal = fn; };
const MSG_SOLO_LOCAL = 'Esta conexión envía datos fuera de tu equipo y tienes encendido «Solo modelos locales» (Ajustes → Configuración de IA).';
const bloqueada = p => soloLocal() && !capacidad.esLocal(p);

const colaLocal = crearCola();   // el modelo local atiende una petición a la vez; el chat pasa primero

async function chat(p, clave, mensajes, opts = {}) {
  if (bloqueada(p)) throw new Error(MSG_SOLO_LOCAL);
  const ctx = almacenUso.getStore(), senal = opts.senal || ctx?.senal, llamar = () => chatMedido(p, clave, mensajes, { ...opts, senal }, ctx);
  return p.tipo === 'ollama' ? colaLocal.usar(llamar, { prioridad: !!ctx?.prioridad, senal, alEsperar: opts.alEsperar }) : llamar();
}

async function chatMedido(p, clave, mensajes, opts, ctx) {
  const inicio = Date.now();
  let ok = false, salida = '';
  try { salida = await chatSinMedir(p, clave, mensajes, opts); ok = true; return salida; }
  finally {
    if (alMedir && ctx?.herramienta) {
      try { alMedir({ herramienta: ctx.herramienta, proyectoId: ctx.proyectoId || 0, modelo: p.modelo || p.nombre || p.tipo, proveedor: p.tipo, ms: Date.now() - inicio, ok, entrada: largo(mensajes), salida: String(salida || '').length }); } catch { /* medir nunca rompe la llamada */ }
    }
  }
}

async function modelos(p, clave) {
  if (bloqueada({ ...p, modelo: '' })) throw new Error(MSG_SOLO_LOCAL);
  if (p.tipo === 'ollama') return ((await http(urlBase(p) + '/api/tags', {}))?.models || []).map(m => m.name);
  if (p.tipo === 'opencode') return ordenarOpencode(await cli('opencode', ['models']));   // los de este equipo: primero opencode-go/… (suscripción), luego …-free (gratuitos)
  if (esOpenAI(p.tipo)) return ((await http(urlBase(p) + '/models', { headers: { Authorization: 'Bearer ' + clave } }))?.data || []).map(m => m.id);
  return [];
}

/** Família de un modelo de opencode: 'go' (tu suscripción OpenCode Go), 'free' (capa gratuita) o 'otro' (proveedor conectado) */
const familiaOpencode = id => id.startsWith('opencode-go/') ? 'go' : id.endsWith('-free') ? 'free' : 'otro';
/** opencode los lista por proveedor; se ordena para que lo de tu suscripción y lo gratuito salgan primero */
function ordenarOpencode(salida) {
  const peso = { go: 0, free: 1, otro: 2 };
  return String(salida || '').split('\n').map(s => s.trim()).filter(Boolean)
    .sort((a, b) => peso[familiaOpencode(a)] - peso[familiaOpencode(b)] || a.localeCompare(b));
}

/** Qué agentes CLI hay instalados */
async function detectarCli() {
  const r = {};
  for (const [k, t] of Object.entries(TIPOS)) {
    if (!t.bin) continue;
    r[k] = await new Promise(res => execFile('which', [t.bin], { env: entorno() }, e => res(!e)));
  }
  return r;
}

/**
 * Comprueba que la conexión funciona; devuelve un texto de éxito o lanza un error explicativo.
 * `economico` = solo comprobaciones locales y baratas (sin llamar al modelo): es lo que usa la lista de conexiones.
 */
async function probar(p, clave, economico = false) {
  const t = TIPOS[p.tipo];
  if (!t) throw new Error('Tipo de conexión desconocido');
  if (bloqueada(p)) throw new Error(MSG_SOLO_LOCAL);
  if (t.bin) {
    const v = await cli(t.bin, ['--version']);
    if (p.tipo === 'claude-code') {   // además de la instalación, comprueba que haya sesión iniciada
      const e = JSON.parse(await cli(t.bin, ['auth', 'status']).catch(() => '{}'));
      if (!e.loggedIn) throw new Error('Claude Code está instalado (' + v.split('\n')[0] + ') pero no hay sesión: ejecuta «claude» en el terminal e inicia sesión (/login).');
      return 'Claude Code instalado (' + v.split('\n')[0] + ') con la sesión de ' + (e.authMethod || 'suscripción') + ' iniciada.';
    }
    if (p.tipo === 'opencode') {
      if (!p.modelo) throw new Error('Falta el modelo: con «Listar modelos» elige uno (opencode-go/… usa tu suscripción; los …-free son gratuitos).');
      const lista = await modelos(p, '').catch(() => null);
      if (lista && !lista.includes(p.modelo)) throw new Error('El modelo «' + p.modelo + '» no está en opencode: pulsa «Listar modelos» y elige uno disponible.');
      if (economico) return 'opencode instalado (' + v.split('\n')[0] + ') · modelo «' + p.modelo + '» disponible.';
      const r = await cli(t.bin, t.args(p, 'Responde únicamente con la palabra listo.'), 90000, escribirCfgOpencode);   // además: que el modelo responda de verdad (saldo, sesión…)
      return 'opencode instalado (' + v.split('\n')[0] + ') · «' + p.modelo + '» responde' + (r ? ' (' + r.split('\n')[0].slice(0, 60) + ')' : '') + '.';
    }
    return t.bin + ' instalado (' + v.split('\n')[0] + ').';
  }
  if (p.tipo === 'ollama') {
    const lista = await modelos(p, clave);
    if (p.modelo && !lista.some(n => n === p.modelo || n.split(':')[0] === p.modelo)) throw new Error('Ollama responde, pero el modelo «' + p.modelo + '» no está descargado. Ejecuta: ollama pull ' + p.modelo);
    return 'Ollama responde (' + lista.length + ' modelos instalados).';
  }
  if (!clave) throw new Error('Falta la API key');
  const base = urlBase(p);
  if (esOpenAI(p.tipo)) await http(base + '/models', { headers: { Authorization: 'Bearer ' + clave } });
  else await http(base + '/v1/models', { headers: { 'x-api-key': clave, 'anthropic-version': '2023-06-01' } });
  return 'Conexión correcta: la API aceptó la clave.';
}

// ---- Gestión de modelos de Ollama: descargar (pull), listar, cargar en memoria y eliminar ----
const NOMBRE_MODELO = /^[A-Za-z0-9][\w.\-]*(\/[\w.\-]+)*(:[\w.\-]+)?$/;
const urlOllama = url => urlBase({ tipo: 'ollama', url });
function nombreModelo(m) {
  if (!NOMBRE_MODELO.test(String(m || '')) || m.length > 100) throw new Error('Nombre de modelo no válido');
  return m;
}
const JSON_POST = { 'Content-Type': 'application/json' };

// ---- Contexto a la medida: pedir siempre 32k gasta memoria y saca parte del modelo de la GPU ----
const CONTEXTOS = [8192, 16384, 32768];
const KEEP_ALIVE = '30m', KEEP_ALIVE_MS = 30 * 60000;
const RESERVA_MIN = 2048, RESERVA_MAX = 8192;
const TOKENS_IMAGEN = 1500;
const cargadoCon = new Map();   // url|modelo → {ctx, t}: mientras siga en memoria no se reduce, porque Ollama tendría que recargarlo
const sinFormato = new Set();   // modelos que rechazan `format`
/** Tokens aproximados (por lo alto: en español son ~3.3 caracteres por token) */
const tokensDe = mensajes => Math.ceil(largo(mensajes) / 3) + mensajes.reduce((n, m) => n + (m.images?.length || 0) * TOKENS_IMAGEN, 0);

/** Contexto para una petición: el menor en el que caben lo leído y la respuesta, nunca menos que `minimo` ni que el ya cargado */
function contextoPara(clave, entrada, minimo = 0) {
  const maximo = CONTEXTOS[CONTEXTOS.length - 1];
  if (entrada + RESERVA_MIN > maximo) throw new Error('Este paquete no cabe en el modelo local (~' + Math.round(entrada / 1000) + ' mil tokens de ' + Math.round(maximo / 1000) + ' mil). Reduce el alcance del análisis.');
  const reserva = Math.max(RESERVA_MIN, Math.min(RESERVA_MAX, Math.ceil(entrada * 1.3)));
  const c = cargadoCon.get(clave), vivo = c && Date.now() - c.t < KEEP_ALIVE_MS ? c.ctx : 0;
  return Math.max(CONTEXTOS.find(x => x >= entrada + reserva) || maximo, minimo, vivo);
}

async function ollamaChat(base, modelo, mensajes, opts, timeout) {
  const clave = base + '|' + modelo, entrada = tokensDe(mensajes);
  for (let minimo = 0; ;) {
    const ctx = contextoPara(clave, entrada, minimo), formato = opts.json && !sinFormato.has(clave) ? (opts.json === true ? 'json' : opts.json) : null;
    // num_predict: si la respuesta no cabe, Ollama avisa (done_reason=length) en vez de olvidar el principio del texto
    const cuerpo = { model: modelo, messages: mensajes, stream: true, keep_alive: KEEP_ALIVE, options: { num_ctx: ctx, num_predict: ctx - entrada, ...(opts.json ? { temperature: 0 } : {}) }, ...(formato ? { format: formato } : {}) };
    let r;
    try { r = await ollamaStream(base, cuerpo, timeout, opts); }
    catch (x) {
      if (opts.senal?.aborted) throw new Error('Análisis cancelado.');
      if (formato && /respondió (400|500)/.test(x.message) && /format|schema|grammar/i.test(x.message)) { sinFormato.add(clave); continue; }
      throw x;
    }
    cargadoCon.set(clave, { ctx, t: Date.now() });
    if (r.motivo !== 'length') return r.texto;
    minimo = CONTEXTOS.find(x => x > ctx);
    if (!minimo) throw new Error('La respuesta no cupo en el modelo local: reduce el alcance del análisis.');
  }
}

/** Chat de Ollama en streaming: alAvanzar({tokens, fase}) mientras genera (fase 'leyendo' hasta el primer token) y alTexto(acumulado) */
async function ollamaStream(base, cuerpo, timeout, { alAvanzar, alTexto, senal }) {
  const r = await fetchLargo(base + '/api/chat', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(cuerpo), timeout, senal });
  if (!r.ok) throw new Error('El servidor respondió ' + r.status + ': ' + (await r.text()).slice(0, 200));
  const lector = r.body.getReader(), dec = new TextDecoder();
  let resto = '', texto = '', n = 0, motivo = '';
  alAvanzar?.({ tokens: 0, fase: 'leyendo' });
  const linea = l => {
    if (!l.trim()) return;
    let j; try { j = JSON.parse(l); } catch { return; }
    if (j.error) throw new Error(j.error);
    if (j.message?.content) {
      texto += j.message.content; n++;
      if (texto.length > MAX_RESPUESTA) throw new Error('La respuesta del modelo supera el tamaño máximo permitido');
      if (n % 5 === 0) alAvanzar?.({ tokens: n, fase: 'escribiendo' });
      alTexto?.(texto);
    }
    if (j.done_reason) motivo = j.done_reason;
  };
  for (;;) {
    const { done, value } = await lector.read();
    if (done) break;
    resto += dec.decode(value, { stream: true });
    const partes = resto.split('\n'); resto = partes.pop();
    partes.forEach(linea);
  }
  linea(resto);
  alAvanzar?.({ tokens: n, fase: 'listo' });
  return { texto, motivo };
}

// Tamaño y visión reales de los modelos instalados, con un minuto de memoria para no preguntar en cada pantalla
const detalles = new Map();
async function detalleModelo(p) {
  if (p?.tipo !== 'ollama' || !p.modelo) return null;
  let base; try { base = urlBase(p); } catch { return null; }
  let d = detalles.get(base);
  if (!d || Date.now() - d.t > 60000) {
    const tags = await http(base + '/api/tags', {}, 4000).catch(() => null);
    d = { t: Date.now(), mapa: new Map((tags?.models || []).map(m => [m.name, capacidad.detalle(m)])) };
    detalles.set(base, d);
  }
  return d.mapa.get(p.modelo) || d.mapa.get(p.modelo + ':latest') || null;
}
/** Perfil de una conexión con los datos reales del modelo cuando Ollama los informa */
const perfilReal = async p => capacidad.perfil(p, await detalleModelo(p));

/** Estado de Ollama: si responde, qué modelos hay descargados y cuáles están cargados en memoria */
async function ollamaEstado(url) {
  const base = urlOllama(url);
  const binario = await new Promise(res => execFile('which', ['ollama'], { env: entorno() }, e => res(!e)));
  try {
    const tags = await http(base + '/api/tags', {}, 8000);
    const ps = await http(base + '/api/ps', {}, 8000).catch(() => ({ models: [] }));
    return {
      activo: true, binario,
      instalados: (tags?.models || []).map(m => ({ nombre: m.name, tamGB: Math.round((m.size || 0) / 1e8) / 10 })),
      cargados: (ps?.models || []).map(m => m.name),
    };
  } catch (x) {
    return { activo: false, binario, instalados: [], cargados: [], error: x.message };
  }
}

/** Descarga un modelo con progreso. alAvanzar({estado, pct}); signal permite cancelar (lo ya descargado se conserva y se retoma) */
async function ollamaDescargar(url, modelo, alAvanzar, signal) {
  const r = await fetch(urlOllama(url) + '/api/pull', { method: 'POST', headers: JSON_POST, body: JSON.stringify({ model: nombreModelo(modelo), stream: true }), signal });
  if (!r.ok) throw new Error('Ollama respondió ' + r.status + ': ' + (await r.text()).slice(0, 200));
  const lector = r.body.getReader(), dec = new TextDecoder();
  let resto = '', ultimo = '';
  const linea = l => {
    if (!l.trim()) return;
    let j; try { j = JSON.parse(l); } catch { return; }
    if (j.error) throw new Error(j.error);
    ultimo = j.status || ultimo;
    alAvanzar({ estado: ultimo, pct: j.total ? Math.min(100, Math.round((j.completed || 0) / j.total * 100)) : null });
  };
  for (;;) {
    const { done, value } = await lector.read();
    if (done) break;
    resto += dec.decode(value, { stream: true });
    const partes = resto.split('\n'); resto = partes.pop();
    partes.forEach(linea);
  }
  linea(resto);
  if (ultimo !== 'success') throw new Error('La descarga terminó sin confirmar (último estado: ' + (ultimo || 'ninguno') + ')');
}

/** Carga el modelo en memoria (o lo descarga de memoria con cargar=false) para que la primera respuesta no espere */
async function ollamaCargar(url, modelo, cargar = true) {
  const base = urlOllama(url), clave = base + '|' + nombreModelo(modelo);
  // mismo contexto que usarán las consultas: si no coincide, Ollama vuelve a cargar el modelo en la primera
  const ctx = cargar ? contextoPara(clave, 0) : 0;
  await http(base + '/api/generate', { method: 'POST', headers: JSON_POST, body: JSON.stringify({ model: modelo, keep_alive: cargar ? KEEP_ALIVE : 0, ...(cargar ? { options: { num_ctx: ctx } } : {}) }) }, 300000);
  if (cargar) cargadoCon.set(clave, { ctx, t: Date.now() }); else cargadoCon.delete(clave);
}

async function ollamaEliminar(url, modelo) {
  const r = await fetch(urlOllama(url) + '/api/delete', { method: 'DELETE', headers: JSON_POST, body: JSON.stringify({ model: nombreModelo(modelo) }), signal: AbortSignal.timeout(30000) });
  if (!r.ok) throw new Error('No se pudo eliminar (' + r.status + ')');
}

/**
 * Estado de una conexión para mostrarlo al usuario: {nivel: 'ok' | 'aviso' | 'error', texto}
 * ok = lista para responder; aviso = funciona pero con una salvedad; error = no puede responder ahora
 */
async function estado(p, clave) {
  const t = TIPOS[p.tipo];
  if (!t) return { nivel: 'error', texto: 'Tipo de conexión desconocido' };
  if (bloqueada(p)) return { nivel: 'aviso', texto: 'Guardada, pero apagada por «Solo modelos locales»' };
  try {
    if (p.tipo === 'ollama') {
      const e = await ollamaEstado(p.url);
      if (!e.activo) return { nivel: 'error', texto: e.binario ? 'Ollama está instalado pero no responde' : 'Ollama no está instalado o no responde' };
      if (!p.modelo) return { nivel: 'error', texto: 'La conexión no tiene modelo elegido' };
      const hay = e.instalados.some(m => m.nombre === p.modelo || m.nombre === p.modelo + ':latest');
      if (!hay) return { nivel: 'error', texto: 'El modelo «' + p.modelo + '» no está descargado' };
      return e.cargados.some(m => m === p.modelo || m === p.modelo + ':latest')
        ? { nivel: 'ok', texto: 'Lista · modelo cargado en memoria' }
        : { nivel: 'ok', texto: 'Lista · el modelo se cargará en la primera consulta' };
    }
    const texto = await probar(p, clave, true);
    if (t.bin) return { nivel: 'aviso', texto: texto.replace(/\.$/, '') + (p.tipo === 'opencode' ? ' · pulsa «Comprobar» para confirmar que responde' : '') };
    return { nivel: 'ok', texto: 'Lista · ' + texto.replace(/\.$/, '') };
  } catch (x) {
    return { nivel: 'error', texto: x.message };
  }
}

module.exports = { fijarSoloLocal, bloqueada, MSG_SOLO_LOCAL, detalleModelo, perfilReal, contextoPara, conUso, conSenal, medirUso, uso, usoConfigurar, usoSondear, estado, TIPOS, probar, chat, modelos, familiaOpencode, detectarCli, entorno, PATH_SISTEMA, urlBase, ollamaEstado, ollamaDescargar, ollamaCargar, ollamaEliminar, nombreModelo };
