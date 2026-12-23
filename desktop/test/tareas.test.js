'use strict';
const test = require('node:test');
const assert = require('node:assert');
const http = require('http');
const { crearCola, registrarTarea } = require('../src/tareas');
const prov = require('../src/providers');

const leer = req => new Promise(ok => { let d = ''; req.on('data', c => d += c); req.on('end', () => ok(d ? JSON.parse(d) : null)); });
const servidor = (t, manejar) => new Promise(ok => { const s = http.createServer(manejar).listen(0, '127.0.0.1', () => { t.after(() => { s.closeAllConnections(); s.close(); }); ok('http://127.0.0.1:' + s.address().port); }); });
const respuesta = (res, texto, motivo = 'stop') => res.end(JSON.stringify({ message: { content: texto } }) + '\n' + JSON.stringify({ done: true, done_reason: motivo }) + '\n');
const espera = ms => new Promise(ok => setTimeout(ok, ms));

test('cola: de una en una y el chat pasa antes que los paquetes en espera', async () => {
  const cola = crearCola(), orden = []; let juntas = 0, max = 0, avisos = 0;
  const paso = n => async () => { juntas++; max = Math.max(max, juntas); await espera(5); orden.push(n); juntas--; };
  await Promise.all([cola.usar(paso('p1')), cola.usar(paso('p2')), cola.usar(paso('p3')), cola.usar(paso('chat'), { prioridad: true, alEsperar: () => avisos++ })]);
  assert.deepStrictEqual(orden, ['p1', 'chat', 'p2', 'p3']); assert.strictEqual(max, 1); assert.strictEqual(avisos, 1);
});

test('cola: un fallo no la atora y se puede cancelar mientras se espera', async () => {
  const cola = crearCola(), c = new AbortController();
  const lenta = cola.usar(async () => { await espera(20); throw new Error('x'); });
  const enEspera = cola.usar(async () => 'nunca', { senal: c.signal });
  c.abort();
  await assert.rejects(enEspera, /cancelado/); await assert.rejects(lenta, /x/);
  assert.strictEqual(await cola.usar(async () => 'ok'), 'ok');
});

test('ollama: pide JSON, contexto a la medida y no lo reduce mientras siga cargado', async t => {
  const vistos = [], url = await servidor(t, async (req, res) => { vistos.push(await leer(req)); respuesta(res, '{}'); });
  const p = { tipo: 'ollama', url, modelo: 'm' }, msg = n => [{ role: 'user', content: 'a'.repeat(n) }];
  await prov.chat(p, '', msg(300), { json: true });
  await prov.chat(p, '', msg(18000), { json: { type: 'object' } });
  await prov.chat(p, '', msg(300));
  assert.deepStrictEqual(vistos.map(v => v.options.num_ctx), [8192, 16384, 16384]);
  assert.deepStrictEqual(vistos.map(v => v.format), ['json', { type: 'object' }, undefined]);
  assert.deepStrictEqual(vistos.map(v => v.options.temperature), [0, 0, undefined]);
  await assert.rejects(prov.chat(p, '', msg(120000)), /no cabe en el modelo local/);
  assert.strictEqual(vistos.length, 3);   // lo que no cabe ni se envía
});

test('ollama: si la respuesta se corta reintenta con más contexto; si el modelo no admite format, sin él', async t => {
  const vistos = [], url = await servidor(t, async (req, res) => {
    const b = await leer(req); vistos.push([b.options.num_ctx, !!b.format]);
    if (b.format) { res.writeHead(400); return res.end('{"error":"format is not supported"}'); }
    respuesta(res, b.options.num_ctx < 16384 ? '{"a":' : '{"a":1}', b.options.num_ctx < 16384 ? 'length' : 'stop');
  });
  assert.strictEqual(await prov.chat({ tipo: 'ollama', url, modelo: 'm' }, '', [{ role: 'user', content: 'x' }], { json: true }), '{"a":1}');
  assert.deepStrictEqual(vistos, [[8192, true], [8192, false], [16384, false]]);
});

test('cancelar corta la petición en curso, no espera a que acabe', async t => {
  let cerrada = false;
  const url = await servidor(t, async (req, res) => { await leer(req); res.write(JSON.stringify({ message: { content: 'a' } }) + '\n'); res.on('close', () => { cerrada = true; }); });
  const manejadores = {}, avances = [];
  const tarea = registrarTarea({ ipc: { handle: (c, f) => { manejadores[c] = f; } }, emitir: (c, d) => avances.push([c, d]), contexto: (proyectoId, provId) => ({ proyectoId, conexion: { tipo: 'ollama', url, modelo: 'm' }, provId }) },
    { nombre: 'x', hacer: ({ conexion, senal, alAvanzar }) => prov.conSenal(senal, () => prov.chat(conexion, '', [{ role: 'user', content: 'hola' }], { alAvanzar })) });
  const p = manejadores['x:ejecutar'](null, 7, 'c');
  assert.strictEqual(tarea.enCurso(), true);
  await assert.rejects(manejadores['x:ejecutar'](null, 7, 'c'), /en curso/);
  await espera(40); manejadores['x:cancelar']();
  await assert.rejects(p, /Análisis cancelado/); await espera(20);
  assert.strictEqual(cerrada, true); assert.strictEqual(tarea.enCurso(), false);
  assert.strictEqual(avances[0][0], 'x:progreso');
});

test('«Solo modelos locales»: ninguna llamada a la nube, ni para comprobar o listar', async t => {
  prov.fijarSoloLocal(() => true); t.after(() => prov.fijarSoloLocal(() => false));
  const nube = { tipo: 'openai', url: 'https://api.openai.com/v1', modelo: 'gpt' };
  for (const c of [nube, { tipo: 'claude-code' }, { tipo: 'opencode', modelo: 'x' }, { tipo: 'anthropic', modelo: 'c' }]) await assert.rejects(prov.chat(c, 'k', [{ role: 'user', content: 'h' }]), /Solo modelos locales/);
  await assert.rejects(prov.modelos(nube, 'k'), /Solo modelos locales/); await assert.rejects(prov.probar(nube, 'k'), /Solo modelos locales/);
  assert.strictEqual((await prov.estado(nube, 'k')).nivel, 'aviso');
  const url = await servidor(t, async (req, res) => { await leer(req); respuesta(res, 'hola'); });
  assert.strictEqual(await prov.chat({ tipo: 'ollama', url, modelo: 'm' }, '', [{ role: 'user', content: 'h' }]), 'hola');
});
