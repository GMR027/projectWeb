'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { repartir, enPartes } = require('../src/renderer/cola');

test('repartir: lo seguro por tipo de cambio, lo demás en su orden y las observaciones aparte', () => {
  const it = (id, cola, accion = 'x', extra = {}) => ({ herramienta: 'inconsistencias', id, cola, accion, titulo: 't' + id, categoria: 'c', ...extra });
  const r = repartir([it(1, 'revisar'), it(2, 'segura', 'status'), it(3, 'observacion'), it(4, 'segura', 'nombre'), it(5, 'segura', 'nombre', { accion_texto: 'Nombres' }), it(6, 'revisar'),
    it(7, 'segura', 'nombre', { herramienta: 'materiales' })]);
  assert.deepStrictEqual(r.revisar.map(x => x.id), [1, 6]);
  assert.deepStrictEqual(r.observaciones.map(x => x.id), [3]);
  assert.deepStrictEqual(r.seguras.map(g => [g.clave, g.items.map(x => x.id)]), [['inconsistencias:nombre', [4, 5]], ['inconsistencias:status', [2]], ['materiales:nombre', [7]]]);
});

test('repartir: una propuesta sin clasificar nunca entra en lo seguro', () => {
  const r = repartir([{ herramienta: 'x', id: 1 }]);
  assert.strictEqual(r.seguras.length, 0); assert.strictEqual(r.revisar.length, 1);
});

test('enPartes: ningún envío supera lo que admite un campo', () => {
  const p = enPartes(Array.from({ length: 130 }, (_, i) => 'inconsistencias:' + (1000000 + i)));
  assert.strictEqual(p.flat().length, 130);
  assert.ok(p.every(x => x.join(',').length < 2000));
});
