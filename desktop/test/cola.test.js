'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { agrupar, enPartes, alternar, deEntrada, visibles } = require('../src/renderer/cola');

test('agrupar: lo simple va junto por tipo de cambio, del grupo más grande al más chico', () => {
  const it = (id, accion, extra = {}) => ({ herramienta: 'inconsistencias', id, accion, titulo: 't' + id, categoria: 'c', ...extra });
  const g = agrupar([it(2, 'status'), it(4, 'nombre', { accion_texto: 'Nombres' }), it(5, 'nombre'), it(7, 'nombre', { herramienta: 'materiales' })]);
  assert.deepStrictEqual(g.map(x => [x.clave, x.texto, x.items.map(i => i.id)]), [['inconsistencias:nombre', 'Nombres', [4, 5]], ['inconsistencias:status', 'c', [2]], ['materiales:nombre', 'c', [7]]]);
});

test('enPartes: ningún envío supera lo que admite un campo', () => {
  const p = enPartes(Array.from({ length: 130 }, (_, i) => 'inconsistencias:' + (1000000 + i)));
  assert.strictEqual(p.flat().length, 130);
  assert.ok(p.every(x => x.join(',').length < 2000));
});

const caso = { clave: 'a:1', propuestas: [
  { herramienta: 'inconsistencias', id: 1, choque: 'fechas:1', marcada: false }, { herramienta: 'inconsistencias', id: 2, choque: 'fechas:1', marcada: false },
  { herramienta: 'materiales', id: 1, choque: '', marcada: true }, { herramienta: 'inconsistencias', id: 3, choque: '', marcada: false }] };

test('deEntrada: solo sale marcado lo que dice el servidor', () => {
  assert.deepStrictEqual([...deEntrada(caso)], ['materiales:1']);
});

test('alternar: de dos que cambian el mismo dato solo queda una, y el resto no se toca', () => {
  let m = alternar(caso, deEntrada(caso), 'inconsistencias:1');
  assert.deepStrictEqual([...m].sort(), ['inconsistencias:1', 'materiales:1']);
  m = alternar(caso, m, 'inconsistencias:2');
  assert.deepStrictEqual([...m].sort(), ['inconsistencias:2', 'materiales:1']);
  m = alternar(caso, m, 'inconsistencias:2');
  assert.deepStrictEqual([...m], ['materiales:1']);
  assert.deepStrictEqual([...alternar(caso, m, 'inconsistencias:99')], ['materiales:1']);
});

test('visibles: filtra por tipo y esconde lo pospuesto hasta que vence', () => {
  const c = [{ clave: 'a:1', propuestas: [1], obra: [] }, { clave: 'm:2', propuestas: [], obra: [1] }, { clave: 'g', propuestas: [1], obra: [1] }];
  const ver = (f, p = {}) => visibles(c, f, p, '2031-02-10').map(x => x.clave);
  assert.deepStrictEqual(ver('todo'), ['a:1', 'm:2', 'g']);
  assert.deepStrictEqual(ver('ia'), ['a:1', 'g']);
  assert.deepStrictEqual(ver('obra'), ['m:2', 'g']);
  assert.deepStrictEqual(ver('todo', { 'a:1': '2031-02-10', 'm:2': '2031-02-09' }), ['m:2', 'g']);
});
