'use strict';
const test = require('node:test');
const assert = require('node:assert');
const http = require('http');
const { responder, promptPlan, promptRespuesta, pideCambio, afirmaAccion } = require('../src/chat');

const servidor = manejar => new Promise(ok => { const s = http.createServer(manejar).listen(0, '127.0.0.1', () => ok(s)); });
const leer = req => new Promise(ok => { let d = ''; req.on('data', c => d += c); req.on('end', () => ok(d)); });
const json = (res, o, c = 200) => { res.writeHead(c, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(o)); };
const CAT = { actividades: { descripcion: 'Lista', parametros: ['estado'] }, resumen: { descripcion: 'Resumen', parametros: [] } };
const web = (visto = {}, orden) => servidor(async (req, res) => {
  if (req.url.startsWith('/api/ia/orden/')) { const b = new URLSearchParams(await leer(req)); (visto.ordenes ||= []).push([req.url, b]); return orden ? orden(req, res, b) : json(res, { success: false }, 404); }
  if (req.url === '/api/ia/consultas') return json(res, { success: true, csrf: 'tok', consultas: CAT });
  const c = new URLSearchParams(await leer(req)); visto.cuerpo = c; visto.csrf = req.headers['x-csrf-token'];
  json(res, { success: true, resultados: [{ nombre: 'actividades' }], texto: '### Actividades\n3.2 | Retiro' });
});
const ia = respuestas => servidor(async (req, res) => { await leer(req); json(res, { message: { content: respuestas.shift() } }); });

test('el prompt del plan lista solo las consultas del catálogo y avisa de la lectura', () => {
  const p = promptPlan(CAT, '¿atrasadas?');
  assert.match(p, /- actividades: Lista/); assert.match(p, /SOLO LECTURA/); assert.match(p, /modificar=true/);
  assert.match(promptRespuesta('¿y ahora?', [{ rol: 'usuario', texto: 'hola' }], 'DATOS'), /Usuario: hola/);
});

test('con IA: elige consultas, las ejecuta y redacta; ignora consultas inventadas', async () => {
  const visto = {}, w = await web(visto);
  const m = await ia(['{"consultas":[{"nombre":"actividades","params":{"estado":"atrasadas"}},{"nombre":"borrar_todo","params":{}}],"modificar":false}', 'Hay una atrasada: **3.2**']);
  const r = await responder({ servidor: 'http://127.0.0.1:' + w.address().port, sesion: (u, o) => fetch(u, o), proyectoId: 10, pregunta: '¿qué está atrasado?', historial: [], clave: '', alAvanzar() {}, conexion: { nombre: 'L', tipo: 'ollama', url: 'http://127.0.0.1:' + m.address().port, modelo: 'm' } });
  assert.strictEqual(r.respuesta, 'Hay una atrasada: 3.2'); assert.ok(r.sugerencias.length); assert.strictEqual(r.sinIA, false);
  assert.deepStrictEqual(JSON.parse(visto.cuerpo.get('consultas')), [{ nombre: 'actividades', params: { estado: 'atrasadas' } }]);
  assert.strictEqual(visto.csrf, 'tok'); assert.strictEqual(visto.cuerpo.get('pregunta'), '¿qué está atrasado?'); assert.strictEqual(visto.cuerpo.get('completar'), '1');
  m.close(); w.close();
});

test('sin IA o con un modelo que falla: se muestran los datos; la pregunta va al servidor para las palabras clave', async () => {
  const visto = {}, w = await web(visto);
  const base = { servidor: 'http://127.0.0.1:' + w.address().port, sesion: (u, o) => fetch(u, o), proyectoId: 10, pregunta: 'resumen', historial: [], clave: '', alAvanzar() {} };
  let r = await responder({ ...base, conexion: null });
  assert.strictEqual(r.sinIA, true); assert.match(r.respuesta, /Actividades/); assert.strictEqual(visto.cuerpo.get('pregunta'), 'resumen');
  const roto = await servidor(async (req, res) => { await leer(req); json(res, { error: 'x' }, 500); });
  r = await responder({ ...base, conexion: { nombre: 'L', tipo: 'ollama', url: 'http://127.0.0.1:' + roto.address().port, modelo: 'm' } });
  assert.strictEqual(r.sinIA, true); assert.match(r.respuesta, /Actividades/);
  roto.close(); w.close();
});

test('pedir un cambio no ejecuta nada; sin proyecto o pregunta vacía da error claro', async () => {
  const w = await web(), m = await ia(['{"consultas":[],"modificar":true}']);
  const base = { servidor: 'http://127.0.0.1:' + w.address().port, sesion: (u, o) => fetch(u, o), historial: [], clave: '', alAvanzar() {} };
  const r = await responder({ ...base, proyectoId: 10, pregunta: 'borra la actividad 3.2', conexion: { nombre: 'L', tipo: 'ollama', url: 'http://127.0.0.1:' + m.address().port, modelo: 'm' } });
  assert.match(r.respuesta, /solo consulta/); assert.deepStrictEqual(r.consultas, []);
  await assert.rejects(responder({ ...base, proyectoId: null, pregunta: 'hola', conexion: null }), /Abre un proyecto/);
  await assert.rejects(responder({ ...base, proyectoId: 10, pregunta: '  ', conexion: null }), /Escribe una pregunta/);
  m.close(); w.close();
});

test('pideCambio detecta órdenes pero no preguntas sobre cambios; afirmaAccion detecta engaños del modelo', () => {
  for (const q of ['Borra la actividad 3.2', 'por favor elimina el material', 'puedes cambiar la fecha de la 4.1', 'Quiero que apruebes el submittal', 'pon la 3.2 al 80%']) assert.strictEqual(pideCambio(q), true, q);
  for (const q of ['¿Qué actividades se crearon esta semana?', 'qué cambios hizo la IA', '¿Cuál actividad está al 80%?', 'resumen del proyecto', 'materiales que se eliminaron']) assert.strictEqual(pideCambio(q), false, q);
  assert.strictEqual(afirmaAccion('Se ha eliminado la actividad 3.2'), true);
  assert.strictEqual(afirmaAccion('Ya cambié la fecha'), false);   // cubre solo las formas pasivas/perfectas más comunes
  assert.strictEqual(afirmaAccion('La actividad 3.2 está al 0%'), false);
});

const base = (w, m, mas = {}) => ({ servidor: 'http://127.0.0.1:' + w.address().port, sesion: (u, o) => fetch(u, o), proyectoId: 10, historial: [], clave: '', alAvanzar() {}, conexion: m && { nombre: 'L', tipo: 'ollama', url: 'http://127.0.0.1:' + m.address().port, modelo: 'm' }, ...mas });
const ORDEN = { id: 7, texto: 'x', pasos: [{ n: 0, estado: 'lista', titulo: '3.2 · avance 80 %' }], intenciones: [], avisos: [], sin_ia: true };

test('con un servidor sin órdenes, pedir un cambio se responde sin tocar nada ni llamar al modelo', async () => {
  let llamadas = 0; const visto = {}, w = await web(visto), m = await servidor(async (req, res) => { llamadas++; await leer(req); json(res, {}); });
  const r = await responder({ ...base(w, m), pregunta: 'Borra la actividad 3.2' });
  assert.match(r.respuesta, /solo consulta/); assert.strictEqual(llamadas, 0); assert.strictEqual(visto.cuerpo, undefined);
  m.close(); w.close();
});

test('una orden directa se prepara sin el modelo y devuelve la tarjeta: nada se confirma solo', async () => {
  const visto = {}, w = await web(visto, (req, res) => json(res, req.url.endsWith('contexto') ? { success: true, tipo: 'orden', intenciones: [{ accion: 'avance', actividad: '3.2', valor: 80 }] } : { success: true, orden: ORDEN }));
  const r = await responder({ ...base(w, null), pregunta: 'pon la 3.2 al 80%', pagina: '/programa?proyecto=10' });
  assert.strictEqual(r.tipo, 'orden'); assert.strictEqual(r.orden.id, 7);
  assert.deepStrictEqual(visto.ordenes.map(x => x[0]), ['/api/ia/orden/contexto', '/api/ia/orden/preparar']);
  assert.strictEqual(visto.ordenes[0][1].get('pagina'), '/programa?proyecto=10'); assert.strictEqual(visto.ordenes[1][1].get('ia'), '');
  w.close();
});

test('una orden libre la clasifica el modelo; si dice que es pregunta, se responde como pregunta', async () => {
  const visto = {}, w = await web(visto, (req, res) => json(res, req.url.endsWith('contexto') ? { success: true, tipo: 'ia', prompt: 'P', esquema: { type: 'object' } } : { success: true, orden: ORDEN }));
  let m = await ia(['{"pasos":[{"accion":"avance","actividad":"3.2","valor":"80"}]}']);
  let r = await responder({ ...base(w, m), pregunta: 'la 3.2 ya va en 80' });
  assert.strictEqual(r.tipo, 'orden'); assert.strictEqual(visto.ordenes[1][1].get('ia'), '1'); assert.strictEqual(JSON.parse(visto.ordenes[1][1].get('intenciones'))[0].valor, '80'); m.close();
  m = await ia(['{"pasos":[],"es_pregunta":true}', '{"consultas":[{"nombre":"actividades","params":{}}]}', 'Va en 80 %.']);
  r = await responder({ ...base(w, m), pregunta: 'la obra va atrasada' });
  assert.strictEqual(r.tipo, 'respuesta'); assert.strictEqual(r.respuesta, 'Va en 80 %.');
  m.close(); w.close();
});

test('si las palabras clave bastan se llama al modelo una sola vez, los datos salen antes y el texto llega en vivo', async () => {
  let llamadas = 0; const pasos = [];
  const w = await servidor(async (req, res) => {
    if (req.url === '/api/ia/consultas') return json(res, { success: true, csrf: 't', consultas: CAT });
    const b = new URLSearchParams(await leer(req));
    if (req.url.startsWith('/api/ia/orden/')) return json(res, { success: true, tipo: 'pregunta' });
    assert.strictEqual(b.get('solo_claras'), '1'); json(res, { success: true, claras: true, resultados: [{ nombre: 'actividades', titulo: 'A', columnas: [], filas: [] }], texto: 'DATOS' });
  });
  const m = await servidor(async (req, res) => { llamadas++; await leer(req); res.write(JSON.stringify({ message: { content: 'Hay ' } }) + '\n'); res.end(JSON.stringify({ message: { content: 'dos.' }, done: true }) + '\n'); });
  const r = await responder({ ...base(w, m), pregunta: '¿qué está atrasado?', alDatos: () => pasos.push('datos'), alTexto: t => pasos.push(t) });
  assert.strictEqual(r.respuesta, 'Hay dos.'); assert.strictEqual(llamadas, 1); assert.deepStrictEqual(pasos, ['datos', 'Hay', 'Hay dos.']);
  m.close(); w.close();
});

test('la página abierta solo cuenta si es del mismo servidor y proyecto; los editores nunca se recargan', () => {
  const { paginaDe, puedeRecargar } = require('../src/ordenes');
  assert.strictEqual(paginaDe('https://a.mx/materiales/editar?id=5', 'https://a.mx', 10), '/materiales/editar?id=5');
  assert.strictEqual(paginaDe('https://a.mx/programa?proyecto=11', 'https://a.mx', 10), ''); assert.strictEqual(paginaDe('https://b.mx/programa?proyecto=10', 'https://a.mx', 10), '');
  assert.strictEqual(puedeRecargar('https://a.mx/programa?proyecto=10'), true); assert.strictEqual(puedeRecargar('https://a.mx/vplan/ver?id=1'), false);
});

test('si el modelo afirma haber hecho un cambio se antepone la advertencia', async () => {
  const w = await web(), m = await ia(['{"consultas":[{"nombre":"actividades","params":{}}]}', 'Se ha eliminado la actividad 3.2']);
  const r = await responder({ servidor: 'http://127.0.0.1:' + w.address().port, sesion: (u, o) => fetch(u, o), proyectoId: 10, pregunta: 'qué pasó con la 3.2', historial: [], clave: '', alAvanzar() {}, conexion: { nombre: 'L', tipo: 'ollama', url: 'http://127.0.0.1:' + m.address().port, modelo: 'm' } });
  assert.match(r.respuesta, /^⚠ No se cambió nada/); assert.match(r.respuesta, /Se ha eliminado/);
  m.close(); w.close();
});
