'use strict';
// Una sola cola para el modelo local (el equipo no puede con dos a la vez) y el manejador común de las tareas largas de la app:
// una por tipo a la vez, avance a la ventana y cancelación inmediata (corta la petición en curso, no espera a que acabe el paquete).

/** Turnos de uno en uno. Con prioridad (el chat) se atiende en cuanto termina la petición en curso, antes que el resto de la fila */
function crearCola() {
  const fila = [];
  let ocupada = false;
  const siguiente = () => { const t = fila.shift(); if (t) t(); else ocupada = false; };
  return {
    /** @param opciones {prioridad, senal, alEsperar} alEsperar se llama si hay que hacer fila */
    async usar(fn, { prioridad = false, senal, alEsperar } = {}) {
      if (senal?.aborted) throw new Error('Análisis cancelado.');
      if (ocupada) {
        alEsperar?.();
        await new Promise((ok, mal) => {
          const turno = () => { senal?.removeEventListener('abort', salir); ok(); };
          turno.prioridad = prioridad;
          const salir = () => { const i = fila.indexOf(turno); if (i >= 0) { fila.splice(i, 1); mal(new Error('Análisis cancelado.')); } };
          senal?.addEventListener('abort', salir, { once: true });
          const i = prioridad ? fila.findIndex(t => !t.prioridad) : -1;
          if (i >= 0) fila.splice(i, 0, turno); else fila.push(turno);
        });
      } else ocupada = true;
      try { return await fn(); } finally { siguiente(); }
    },
    get enFila() { return fila.length; },
  };
}

/**
 * Registra en ipc los canales `<nombre>:<verbo>` y `<nombre>:cancelar` de una tarea larga.
 * @param base {ipc, emitir(canal, datos), contexto(proyectoId, provId, opciones) → {servidor, sesion, proyectoId, conexion, clave}}
 * @param t {nombre, verbo='ejecutar', leer(args) → {proyectoId, provId, extra, sinConexion}, hacer(contexto + extra), ocupado}
 */
function registrarTarea({ ipc, emitir, contexto }, t) {
  let control = null;
  ipc.handle(t.nombre + ':' + (t.verbo || 'ejecutar'), async (_e, ...args) => {
    if (control) throw new Error(t.ocupado || 'Ya hay un análisis en curso.');
    const propio = control = new AbortController();
    try {
      const { proyectoId, provId, extra, sinConexion } = t.leer ? t.leer(args) : { proyectoId: args[0], provId: args[1] };
      const ctx = contexto(proyectoId, provId, { sinConexion });
      return await t.hacer({ ...ctx, ...extra, senal: propio.signal, alAvanzar: p => emitir(t.nombre + ':progreso', p), cancelado: () => propio.signal.aborted });
    } finally { control = null; }
  });
  ipc.handle(t.nombre + ':cancelar', () => { control?.abort(); });
  return { enCurso: () => !!control };
}

module.exports = { crearCola, registrarTarea };
