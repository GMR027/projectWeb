'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { parametrosB, perfil, evaluar, esLocal, detalle } = require('../src/capacidad');
const { HERRAMIENTAS, GRUPOS } = require('../src/herramientas');

test('parametrosB lee el tamaño del nombre del modelo', () => {
  assert.strictEqual(parametrosB('qwen2.5:7b'), 7);
  assert.strictEqual(parametrosB('llama3.1:70b-instruct-q4'), 70);
  assert.strictEqual(parametrosB('mistral-nemo:12B'), 12);
  assert.strictEqual(parametrosB('gpt-4o'), null);
  assert.strictEqual(parametrosB(''), null);
});

test('perfil: niveles por tamaño, nube y visión', () => {
  assert.deepStrictEqual(perfil({ tipo: 'ollama', modelo: 'qwen2.5:7b' }), { nivel: 'basico', vision: false, local: true, nube: false, parametros: 7 });
  assert.strictEqual(perfil({ tipo: 'ollama', modelo: 'qwen2.5:14b' }).nivel, 'medio');
  assert.strictEqual(perfil({ tipo: 'ollama', modelo: 'llama3.3:70b' }).nivel, 'grande');
  assert.strictEqual(perfil({ tipo: 'ollama', modelo: 'llava:7b' }).vision, true);
  assert.strictEqual(perfil({ tipo: 'ollama', modelo: 'qwen2.5vl:7b' }).vision, true);
  assert.strictEqual(perfil({ tipo: 'ollama', modelo: '' }).nivel, 'basico');
  const claude = perfil({ tipo: 'anthropic', modelo: 'claude-sonnet' });
  assert.deepStrictEqual([claude.nivel, claude.vision, claude.nube], ['grande', true, true]);
  assert.strictEqual(perfil({ tipo: 'openai', modelo: 'gpt-4o', url: 'https://api.openai.com/v1' }).nube, true);
  assert.strictEqual(perfil({ tipo: 'openai', modelo: 'mistral:7b', url: 'http://localhost:1234/v1' }).nube, false);
  const cli = perfil({ tipo: 'claude-code' });
  assert.deepStrictEqual([cli.nivel, cli.vision], ['grande', true]);   // Claude Code lee imágenes con Read
  assert.strictEqual(evaluar({ vision: true }, cli).estado, 'ok');
  assert.strictEqual(perfil({ tipo: 'opencode', modelo: '' }).vision, false);
});

test('evaluar: ok, limitado, bloqueado y sin conexión', () => {
  const chico = perfil({ tipo: 'ollama', modelo: 'qwen2.5:7b' });
  const grande = perfil({ tipo: 'anthropic', modelo: 'claude-sonnet' });
  assert.strictEqual(evaluar({ minimo: 'basico', recomendado: 'basico' }, chico).estado, 'ok');
  assert.strictEqual(evaluar({ minimo: 'basico', recomendado: 'medio' }, chico).estado, 'limitado');
  assert.strictEqual(evaluar({ minimo: 'medio', recomendado: 'grande' }, chico).estado, 'bloqueado');
  assert.strictEqual(evaluar({ minimo: 'medio', recomendado: 'grande' }, grande).estado, 'ok');
  assert.strictEqual(evaluar({ vision: true }, chico).estado, 'bloqueado');
  assert.strictEqual(evaluar({ vision: true }, grande).estado, 'ok');
  assert.match(evaluar({ vision: true }, chico).texto, /visión/);
  assert.strictEqual(evaluar({ minimo: 'grande', vision: true }, null).estado, 'limitado');   // sin conexión nunca se bloquea
});

test('el catálogo: ids únicos, grupos válidos y destino definido', () => {
  const ids = HERRAMIENTAS.map(h => h.id);
  assert.strictEqual(new Set(ids).size, ids.length);
  for (const h of HERRAMIENTAS) {
    assert.ok(GRUPOS.some(g => g.id === h.grupo), h.id + ' tiene un grupo válido');
    assert.ok(h.sec || h.web, h.id + ' lleva a algún lado');
  }
});

test('esLocal: este equipo y la red privada sí; internet y los modelos -cloud de Ollama no', () => {
  for (const c of [{ tipo: 'ollama' }, { tipo: 'ollama', url: 'http://192.168.1.20:11434' }, { tipo: 'ollama', url: 'http://servidor:11434' }, { tipo: 'openai', url: 'http://localhost:1234/v1' }, { tipo: 'openai', url: 'http://172.20.0.3/v1' }]) assert.strictEqual(esLocal(c), true, JSON.stringify(c));
  for (const c of [{ tipo: 'openai' }, { tipo: 'openai', url: 'https://10.ejemplo.com/v1' }, { tipo: 'ollama', url: 'https://ollama.com' }, { tipo: 'ollama', modelo: 'gpt-oss:120b-cloud' }, { tipo: 'anthropic' }, { tipo: 'claude-code' }, { tipo: 'opencode' }, { tipo: 'opencode-api', url: 'http://localhost' }, null]) assert.strictEqual(esLocal(c), false, JSON.stringify(c));
});

test('perfil: el tamaño y la visión que informa Ollama mandan sobre el nombre', () => {
  const c = { tipo: 'ollama', modelo: 'qwen3-coder-16k:latest' };
  assert.strictEqual(perfil(c).nivel, 'basico');   // el nombre no dice nada
  const real = detalle({ details: { parameter_size: '30.5B' }, capabilities: ['completion', 'tools'] });
  assert.deepStrictEqual([perfil(c, real).nivel, perfil(c, real).parametros, perfil(c, real).vision], ['medio', 30.5, false]);
  assert.strictEqual(perfil({ tipo: 'ollama', modelo: 'miau' }, detalle({ capabilities: ['vision'] })).vision, true);
  assert.strictEqual(detalle({ details: { parameter_size: '500M' } }).parametros, 0.5);
});
