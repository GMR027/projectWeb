'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { ejecutar } = require('../src/ronda');

/** Project Web de mentira: anota a qué se llamó y con qué */
function montar({ conexion = { nombre: 'Local' }, mi = { activo: false }, herramientas = {}, extra = {} } = {}) {
  const orden = [], posts = {};
  const sesion = async (url, op = {}) => {
    const ruta = new URL(url).pathname;
    if (op.method === 'POST') { orden.push(ruta.split('/').pop()); posts[ruta.split('/').pop()] = Object.fromEntries(new URLSearchParams(op.body)); return Response.json({ success: true, ronda: 7, texto: 'resumen' }); }
    return Response.json({ success: true, ...mi });
  };
  const hacer = k => async a => { orden.push(k); return (herramientas[k] || (() => ({ resumen: { sin_cambios: 1, paquetes: 2, fallidos: [] } })))(a); };
  const c = conexion ? { conexion, clave: '' } : null, avances = [];
  const o = { servidor: 'http://x', sesion, proyectoId: 5, csrf: async () => 'tok', conexiones: { rapida: c, avanzada: c }, cancelado: () => false, alAvanzar: a => avances.push(a),
    herramientas: { inconsistencias: hacer('inconsistencias'), materiales: hacer('materiales'), inteligentes: hacer('inteligentes'), programador: hacer('programador') }, ...extra };
  return { o, orden, posts, avances };
}

test('ronda: reglas, IA en orden y cierre; la lista queda lista antes de la IA', async () => {
  const m = montar(), r = await ejecutar(m.o);
  assert.deepStrictEqual(m.orden, ['iniciar', 'inconsistencias', 'materiales', 'cerrar']);
  assert.strictEqual(m.posts.cerrar.ronda, '7'); assert.strictEqual(m.posts.cerrar._csrf, 'tok'); assert.strictEqual(m.posts.cerrar.cancelada, '');
  assert.deepStrictEqual([r.iguales, r.paquetes, r.sinIA, r.cancelada], [2, 4, false, false]);
  assert.ok(m.avances.findIndex(a => a.lista) < m.avances.findIndex(a => /Inconsistencias/.test(a.texto)) || !m.avances.some(a => /Inconsistencias · [^l]/.test(a.texto)));
  assert.ok(m.avances.every(a => a.hecho <= a.total));
});

test('ronda: el Programador solo si se pide y Materiales contra normativa solo si hay pendientes', async () => {
  const m = montar({ mi: { activo: true, documentos: 2, conteos: { pendiente: 3 } }, extra: { programador: true, todo: true } });
  let todo = null; m.o.herramientas.materiales = async a => { todo = a.todo; m.orden.push('materiales'); return { resumen: {} }; };
  await ejecutar(m.o);
  assert.deepStrictEqual(m.orden, ['iniciar', 'inconsistencias', 'materiales', 'inteligentes', 'programador', 'cerrar']);
  assert.strictEqual(todo, true);
});

test('ronda: sin conexión de IA termina solo con reglas', async () => {
  const m = montar({ conexion: null }), r = await ejecutar(m.o);
  assert.deepStrictEqual(m.orden, ['iniciar', 'cerrar']);
  assert.strictEqual(r.sinIA, true); assert.strictEqual(r.avisos.length, 0);
});

test('ronda: un paso que falla no detiene el resto y se avisa', async () => {
  const m = montar({ herramientas: { inconsistencias: () => { throw new Error('sin memoria'); }, materiales: () => ({ resumen: { fallidos: ['Paquete 2: tardó demasiado'] } }) } }), r = await ejecutar(m.o);
  assert.deepStrictEqual(m.orden, ['iniciar', 'inconsistencias', 'materiales', 'cerrar']);
  assert.deepStrictEqual(r.avisos, ['Inconsistencias: sin memoria', 'Materiales · Paquete 2: tardó demasiado']);
  assert.deepStrictEqual(JSON.parse(m.posts.cerrar.avisos), r.avisos);
});

test('ronda: cancelar corta la IA pero cierra la ronda como cancelada', async () => {
  let paro = false;
  const m = montar({ herramientas: { inconsistencias: () => { paro = true; throw new Error('Análisis cancelado.'); } }, extra: { cancelado: () => paro } }), r = await ejecutar(m.o);
  assert.deepStrictEqual(m.orden, ['iniciar', 'inconsistencias', 'cerrar']);
  assert.strictEqual(m.posts.cerrar.cancelada, '1'); assert.strictEqual(r.cancelada, true); assert.deepStrictEqual(r.avisos, []);
});

test('ronda: sin sesión no sigue', async () => {
  const m = montar(); m.o.sesion = async () => Response.json({ success: false, error: 'No autorizado' }, { status: 403 });
  await assert.rejects(ejecutar(m.o), /No autorizado/);
  assert.deepStrictEqual(m.orden, []);
});
