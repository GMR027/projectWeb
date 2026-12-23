'use strict';
const test = require('node:test');
const assert = require('node:assert');
const http = require('http');
const { extraerJson, ejecutar } = require('../src/programador');

const servidor = manejar => new Promise(ok => { const s = http.createServer(manejar).listen(0, '127.0.0.1', () => ok(s)); });
const leer = req => new Promise(ok => { let d = ''; req.on('data', c => d += c); req.on('end', () => ok(d)); });
const json = (res, o, c = 200) => { res.writeHead(c, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(o)); };

test('extraerJson acepta JSON puro, con texto alrededor y en bloque de código', () => {
  assert.deepStrictEqual(extraerJson('{"a":1}'), { a: 1 });
  assert.deepStrictEqual(extraerJson('Claro:\n```json\n{"a":{"b":2}}\n```\nListo'), { a: { b: 2 } });
  assert.strictEqual(extraerJson('sin json'), null);
  assert.strictEqual(extraerJson('{roto'), null);
  assert.strictEqual(extraerJson('[1,2]'), null);
});

test('ejecutar: lee lotes, reintenta si el modelo no devuelve JSON y guarda la propuesta', async () => {
  let llamadas = 0, guardado = null;
  const ia = await servidor(async (req, res) => {
    await leer(req); llamadas++;
    json(res, { message: { content: llamadas === 1 ? 'no sé' : '{"actividades":[],"obstaculos":[]}' } });
  });
  const web = await servidor(async (req, res) => {
    if (req.url.startsWith('/api/programador/contexto')) return json(res, { success: true, csrf: 'tok', proyecto: 'P', actividades: 1, lotes: [{ titulo: 'Lote 1 de 1', prompt: 'analiza', ids: [1] }] });
    guardado = { cab: req.headers['x-csrf-token'], cuerpo: new URLSearchParams(await leer(req)) };
    json(res, { success: true, id: 7, resumen: { movidas: 0 } });
  });
  const avances = [];
  const r = await ejecutar({
    servidor: 'http://127.0.0.1:' + web.address().port, proyectoId: 5, clave: '', sesion: (u, o) => fetch(u, o), cancelado: () => false, alAvanzar: p => avances.push(p.texto),
    conexion: { nombre: 'Local', tipo: 'ollama', url: 'http://127.0.0.1:' + ia.address().port, modelo: 'm' },
  });
  assert.strictEqual(r.id, 7);
  assert.strictEqual(llamadas, 2);
  assert.strictEqual(guardado.cab, 'tok');
  assert.strictEqual(guardado.cuerpo.get('proyecto'), '5');
  assert.deepStrictEqual(JSON.parse(guardado.cuerpo.get('datos')).respuestas, [{ actividades: [], obstaculos: [] }]);
  assert.ok(avances.length >= 3);
  ia.close(); web.close();
});

test('ejecutar: error claro si la sesión no es de admin', async () => {
  const web = await servidor((req, res) => json(res, { success: false, error: 'No autorizado' }, 403));
  await assert.rejects(ejecutar({ servidor: 'http://127.0.0.1:' + web.address().port, proyectoId: 1, conexion: {}, sesion: (u, o) => fetch(u, o), cancelado: () => false, alAvanzar() {} }), /No autorizado/);
  web.close();
});

test('ejecutar: pasa el esquema al modelo y, si la IA falla, guarda igual la propuesta calculada', async () => {
  let pedido = null, guardado = null, falla = false;
  const ia = await servidor(async (req, res) => { pedido = JSON.parse(await leer(req)); falla ? json(res, { error: 'sin memoria' }, 500) : json(res, { message: { content: '{"resumen":"ok"}' } }); });
  const rutas = [];
  const web = await servidor(async (req, res) => {
    rutas.push(req.url.split('?')[0]);
    if (req.url.startsWith('/api/programador/contexto')) return json(res, { success: true, csrf: 't', proyecto: 'P', actividades: 2, lotes: [{ titulo: 'la propuesta', prompt: 'p1', esquema: { type: 'object' } }] });
    guardado = JSON.parse(new URLSearchParams(await leer(req)).get('datos')); json(res, { success: true, id: 1, resumen: {} });
  });
  const correr = () => ejecutar({ servidor: 'http://127.0.0.1:' + web.address().port, proyectoId: 1, clave: '', sesion: (u, o) => fetch(u, o), cancelado: () => false, alAvanzar() {}, conexion: { nombre: 'L', tipo: 'ollama', url: 'http://127.0.0.1:' + ia.address().port, modelo: 'm' } });
  try {
    const bien = await correr();
    assert.deepStrictEqual(pedido.format, { type: 'object' });
    assert.deepStrictEqual(guardado.respuestas, [{ resumen: 'ok' }]);
    assert.deepStrictEqual(bien.fallidos, []);
    assert.deepStrictEqual(rutas, ['/api/programador/contexto', '/api/programador/propuesta']);
    falla = true;
    const mal = await correr();
    assert.deepStrictEqual(guardado.respuestas, []);
    assert.strictEqual(mal.fallidos.length, 1);
  } finally { ia.close(); web.close(); }
});
