# Seguimiento de pendientes

Centro de seguimiento del proyecto en `/seguimiento` (sección **Administración**). Reúne los pendientes vencidos o por atender de todos los módulos y guarda el seguimiento humano: responsable, nota, posposición, descarte e historial.

## Cómo funciona

El estado de cada pendiente **se deriva de su módulo**. Las tablas de seguimiento solo guardan las decisiones humanas; no duplican actividades, materiales ni restricciones.

- `classes/Seguimiento.php`
  - `pendientes($pid)`: motor de fuentes, devuelve ítems normalizados con clave estable `tipo:ref_id`.
  - `sincronizar($pid)`: da de alta los nuevos, actualiza el título/detalle, cierra los que ya no existen y reabre los que vuelven (salvo descartados).
  - `accion($pid, $clave, $accion, $datos, $usuario)`: `tomar`, `asignar`, `pospender`, `nota`, `descartar`, `reactivar`.
  - `resumen($pid, $limite)`: lo que lee la campana.
  - `ejecutar()` / `ejecutarSiToca()`: sincronización de todos los proyectos (cron o primera visita de un admin).
- `controllers/SeguimientoController.php`: `index()` (filtros, conteos y vista) y `accion()` (formulario con redirección o JSON en `/api/seguimiento/accion`).
- `views/seguimiento/index.php`, `public/vendor/seguimiento.js`, `src/scss/paginas/_seguimiento.scss`.
- `database/migracion_seguimiento.sql`: `seguimiento_items` y `seguimiento_eventos` (también en `database/schema.sql` y en `database/aplicar_migraciones_cluster.sh`).

## Fuentes (v1)

| Tipo | Criterio | Módulo |
|---|---|---|
| `actividad` | `progreso < 100` y `fecha_fin < hoy` (sin hitos) | Programa |
| `actividad_limite` | `restriccion_fecha < hoy` con tipo `no_despues` / `terminar_antes` | Programa |
| `restriccion` | activa con `fecha_limite < hoy` o recordatorio `fecha <= hoy` | Restricciones |
| `material_compra` / `material_entrega` | compra programada vencida sin compra real, o entrega programada vencida sin entrega real; cruza catálogo y `msr_items` y se deduplica por material usando la fecha más vencida | Materiales / MSR |
| `msr_envio` | ítem `msr_items` en estado `P` o `RA` (vencido si `fecha_envio_requerida < hoy`) | MSR |
| `submittal` | `submittals.estatus = 'rechazado'` | Submittals |
| `punch` | abierto/en proceso con severidad alta/crítica o `fecha_limite < hoy` | Punch |
| `rfi` | abierto con `fecha_limite < hoy` o bloqueando una actividad pendiente | RFI |
| `cambio` | `ordenes_cambio.estado = 'solicitada'` | Cambios |
| `vplan_nota` | nota de una lámina visible, sin resolver y con `fecha_limite < hoy` | Vplan |

Cada fuente respeta `herramienta_permitida()` (un visitante sin acceso a un módulo no ve sus pendientes) y la severidad sigue los criterios de `Salud` (`critico` si prioridad alta/crítica, vencimiento prolongado, etc.).

## Estados y reglas

- **`pendiente`**: estado inicial al detectarse.
- **`en_atencion`**: al «Tomar» o «Asignar»; exige `responsable_id`. Al quitar el responsable vuelve a `pendiente`.
- **`pospuesto`**: `pospuesto_hasta` con fecha; sale de la campana y de «Por atender». Al vencer la fecha, la siguiente sincronización lo devuelve a `en_atencion` (si tiene responsable) o `pendiente` y registra el evento.
- **`descartado`**: con `motivo_cierre` («No aplica», «Duplicado», «Falso positivo», «Otro motivo» + detalle). No se reabre solo; se puede reactivar a mano.
- **`resuelto`**: solo automático cuando el origen desaparece en `sincronizar()`. No hay acción «resolver a mano»: el pendiente se resuelve en su módulo (o se descarta con motivo). Si el origen reaparece, se reabre.
- Todas las acciones y los cambios automáticos se escriben en `seguimiento_eventos` (`detectado`, `tomado`, `asignado`, `pospuesto`, `nota`, `descartado`, `reactivado`, `resuelto_auto`, `reabierto`).

## Pantalla

- Pestañas: **Por atender**, **Vencidos**, **Míos**, **Pospuestos**, **Descartados**, **Resueltos**, **Todos**.
- Filtros: búsqueda de texto, tipo, severidad y responsable (incluye «Sin responsable»).
- Cada tarjeta muestra tipo, severidad, estado, vencimiento, responsable, nota y enlaces al módulo de origen; los formularios de gestión están plegados en «Gestionar» y el historial en «Historial».
- Solo `puede_gestionar_proyecto()` (admin, dueño o gestor; colaborador con `seguimiento` editable) puede actuar; el visitante con la herramienta permitida ve solo lectura. La cuenta demo no puede escribir.
- La campana muestra hasta 5 pendientes activos con enlace directo a `/seguimiento?proyecto=…&item=<clave>` y enlaza al centro. Si la migración no está aplicada, o el proyecto aún no tiene registros sincronizados, la campana conserva el bloque anterior de recordatorios de restricciones.

## Programación

`bin/seguimiento_programado.php` sincroniza todos los proyectos (una vez al día; `--forzar` repite). Sin cron, `public/index.php` lo dispara al terminar la primera petición de un administrador pasada la hora (`Seguimiento::pendiente()`). `/seguimiento` también sincroniza el proyecto al abrirse.

## Pruebas

`php tests/run.php` (rutas, menú, herramienta, migración, CSS, documentación) y `DB_NAME=project_claude_<n> php tests/integracion.php` (fuentes, estados, cierre automático, reapertura, permisos).
