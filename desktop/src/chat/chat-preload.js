'use strict';
const { contextBridge, ipcRenderer } = require('electron');
contextBridge.exposeInMainWorld('chat', {
  abrir: abierto => ipcRenderer.invoke('chat:abrir', !!abierto),
  proyecto: id => ipcRenderer.invoke('chat:proyecto', Number(id) || 0),
  contexto: () => ipcRenderer.invoke('chat:contexto'),
  enviar: (pregunta, historial) => ipcRenderer.invoke('chat:enviar', String(pregunta), Array.isArray(historial) ? historial.slice(-8).map(m => ({ rol: m.rol === 'usuario' ? 'usuario' : 'asistente', texto: String(m.texto).slice(0, 1000) })) : []),
  preparar: (pid, o) => ipcRenderer.invoke('chat:preparar', Number(pid) || 0, o),
  confirmar: (pid, orden, pasos) => ipcRenderer.invoke('chat:confirmar', Number(pid) || 0, Number(orden) || 0, pasos),
  deshacer: (pid, orden) => ipcRenderer.invoke('chat:deshacer', Number(pid) || 0, Number(orden) || 0),
  recientes: pid => ipcRenderer.invoke('chat:recientes', Number(pid) || 0),
  informe: (pid, herramienta, params) => ipcRenderer.invoke('chat:informe', Number(pid) || 0, String(herramienta), params || {}),
  ir: ruta => ipcRenderer.invoke('chat:ir', String(ruta)),
  tamano: grande => ipcRenderer.invoke('chat:tamano', !!grande),
  alTexto: fn => ipcRenderer.on('chat:texto', (_e, t) => fn(String(t))),
  alDatos: fn => ipcRenderer.on('chat:datos', (_e, d) => fn(d)),
  alAvance: fn => ipcRenderer.on('chat:avance', (_e, t) => fn(String(t))),
});
