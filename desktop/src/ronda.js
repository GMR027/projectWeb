'use strict';
// Ronda de IA: un solo botón que revisa todo en orden. 1) Reglas y limpieza en Project Web (la lista ya se puede usar), 2) la IA, solo en lo que
// cambió desde la última vez, 3) cierre: limpieza, lo que el admin puso en «Automático» y el resumen. Sin conexión de IA termina igual, solo con reglas;
// un paso que falla no detiene el resto y cancelar conserva lo que ya se encontró. Nunca corre sola.
const { enviar, leer, pagina } = require('./api');

const PASOS = [
  { clave: 'inconsistencias', titulo: 'Inconsistencias', tarea: 'rapida' },
  { clave: 'materiales', titulo: 'Materiales', tarea: 'rapida' },
  { clave: 'inteligentes', titulo: 'Materiales contra normativa', tarea: 'rapida', hayTrabajo: async o => { const e = await leer(o.sesion, pagina(o.servidor, '/api/materiales-inteligentes/estado', o.proyectoId), 'No se pudo leer el estado'); return !!(e.activo && e.documentos && e.conteos?.pendiente); } },
  { clave: 'programador', titulo: 'Programador', tarea: 'avanzada', opcional: true },
];

/**
 * @param o {servidor, sesion, proyectoId, alAvanzar({texto, hecho, total, lista}), cancelado()}
 *   csrf()  código CSRF de la sesión;  conexiones {rapida, avanzada} → {conexion, clave} o null
 *   herramientas {clave: ejecutar(opc)};  medir(clave, fn) anota el uso de cada herramienta por separado
 *   todo = analiza también lo que no cambió;  programador = incluye el Programador (tarda más)
 */
async function ejecutar(o) {
  const inicio = Date.now(), avisos = [], medir = o.medir || ((_c, fn) => fn());
  const post = async (ruta, campos, que) => enviar(o.sesion, o.servidor + ruta, { proyecto: String(o.proyectoId), ...campos }, await o.csrf(), que);
  const pasos = PASOS.filter(p => !p.opcional || o[p.clave]), total = pasos.length + 2;
  o.alAvanzar({ texto: 'Pasando las reglas y retirando lo que ya no aplica…', hecho: 0, total });
  const ini = await post('/api/ia/ronda/iniciar', {}, 'No se pudo empezar la ronda');
  o.alAvanzar({ texto: 'Lista al día. Sigue la IA con lo que cambió…', hecho: 1, total, lista: true });
  let iguales = 0, paquetes = 0, conIA = false, cancelada = false;
  for (const [i, p] of pasos.entries()) {
    if (o.cancelado()) { cancelada = true; break; }
    const c = o.conexiones[p.tarea];
    if (!c?.conexion) continue;
    try {
      if (p.hayTrabajo && !await p.hayTrabajo(o)) continue;
      conIA = true;
      const r = (await medir(p.clave, () => o.herramientas[p.clave]({ servidor: o.servidor, sesion: o.sesion, proyectoId: o.proyectoId, conexion: c.conexion, clave: c.clave, todo: !!o.todo, cancelado: o.cancelado,
        alAvanzar: a => o.alAvanzar({ texto: p.titulo + ' · ' + a.texto, hecho: 1 + i + (a.total ? Math.min(1, a.hecho / a.total) : 0), total }) })));
      const s = r.resumen || {};
      iguales += s.sin_cambios || 0; paquetes += s.paquetes || 0;
      for (const f of s.fallidos || r.fallidos || []) avisos.push(p.titulo + ' · ' + f);
      o.alAvanzar({ texto: p.titulo + ' · listo', hecho: 2 + i, total, lista: true });
    } catch (x) {
      if (o.cancelado() || /cancelad/i.test(x.message)) { cancelada = true; break; }
      avisos.push(p.titulo + ': ' + x.message);
    }
  }
  o.alAvanzar({ texto: cancelada ? 'Cancelada: guardando lo que ya se encontró…' : 'Ordenando los casos…', hecho: total - 1, total });
  const fin = await post('/api/ia/ronda/cerrar', { ronda: String(ini.ronda), cancelada: cancelada ? '1' : '', avisos: JSON.stringify(avisos.slice(0, 12)) }, 'No se pudo cerrar la ronda');
  return { ...fin, cancelada, sinIA: !conIA && !cancelada, iguales, paquetes, avisos, segundos: Math.round((Date.now() - inicio) / 1000) };
}

module.exports = { ejecutar, PASOS };
