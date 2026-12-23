'use strict';
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { crear } = require('../src/config');

const seguro = { isEncryptionAvailable: () => true, encryptString: s => Buffer.from(s), decryptString: b => b.toString() };
const nuevo = (nube = true) => { const c = crear(fs.mkdtempSync(path.join(os.tmpdir(), 'pwd-cfg-')), seguro); if (nube) c.guardarSoloLocal(false); return c; };

test('conexionPara: sin elección usa la principal y luego la primera', () => {
  const c = nuevo();
  assert.strictEqual(c.conexionPara('rapida'), null);
  c.guardarProveedor({ id: 'a', nombre: 'A', tipo: 'ollama' });
  c.guardarProveedor({ id: 'b', nombre: 'B', tipo: 'openai' });
  assert.strictEqual(c.conexionPara('rapida').id, 'b');   // la recién creada es la principal
});

test('conexionPara: respeta la elección por tarea y descarta ids que ya no existen', () => {
  const c = nuevo();
  c.guardarProveedor({ id: 'a', nombre: 'A', tipo: 'ollama' });
  c.guardarProveedor({ id: 'b', nombre: 'B', tipo: 'openai' });
  c.guardarPorTarea({ rapida: 'a', avanzada: 'zzz' });
  assert.strictEqual(c.conexionPara('rapida').id, 'a');
  assert.strictEqual(c.conexionPara('avanzada').id, 'b');
  assert.deepStrictEqual(c.publica().porTarea, { rapida: 'a', avanzada: '' });
});

test('«Solo modelos locales» viene encendido: la nube queda guardada pero no se usa', () => {
  const c = nuevo(false);
  assert.strictEqual(c.soloLocal(), true);
  c.guardarProveedor({ id: 'n', nombre: 'Nube', tipo: 'anthropic' });
  assert.strictEqual(c.conexionPara('rapida'), null);
  c.guardarProveedor({ id: 'l', nombre: 'Local', tipo: 'ollama', url: 'http://localhost:11434', modelo: 'm' });
  c.guardarActiva('n');
  c.guardarPorTarea({ rapida: 'n', avanzada: '' });
  assert.strictEqual(c.conexionPara('rapida').id, 'l');
  assert.strictEqual(c.publica().activa, 'l');
  assert.deepStrictEqual(c.publica().proveedores.map(p => [p.id, p.apagada]), [['n', true], ['l', false]]);
  c.guardarSoloLocal(false);
  assert.strictEqual(c.conexionPara('rapida').id, 'n');   // al apagarlo se recupera lo que había elegido
});
