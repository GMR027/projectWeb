# Historial de la Línea de tiempo activa

_Se lee solo al trabajar en este módulo._ Migración: `database/migracion_lineatiempo_historial.sql` (también está en `database/schema.sql` y en `database/aplicar_migraciones_cluster.sh`).

## Qué hace

- Interruptor **Grabar historial** en `/lineatiempo` (persistente por proyecto en `lineatiempo_monitoreo`). Al activarlo se guarda una captura inicial en `lineatiempo_capturas` con todos los nodos del proyecto y los filtros visibles.
- Cada gesto de arrastre/redimensionado en `/lineatiempo` con la grabación activa pide el motivo en una ventana modal (`Ajuste propio del programador`, `Solicitud del cliente`, `Restricción o cambio de alcance`, `Reprogramación por fecha vencida (atraso)`, `Otro motivo`). Cerrar la ventana guarda el movimiento como `sin_motivo`.
- El evento se guarda en `lineatiempo_eventos` y todos los nodos movidos en `lineatiempo_evento_afectados`: el nodo principal, subactividades hijas, actividad padre y sucesoras movidas por dependencias o recorrido automático dentro del mismo guardado.
- `POST /api/lineatiempo/fechas` solo exige motivo y registra eventos cuando recibe `origen=lineatiempo` (lo envía `public/vendor/lineatiempo.js`). Dependencias no envía ese origen y conserva su comportamiento.
- Panel **Historial** en `/lineatiempo` (`GET /api/lineatiempo/historial`) con resumen por motivo, filtros (motivo, usuario, fechas, texto) y paginación.
- Reporte PDF: `GET /lineatiempo/historial/exportar` y la tarjeta **Historial de la Línea de tiempo** del Centro de Exportación (`formato=historial_lineatiempo`). Lo genera `Classes\Exportadores\HistorialLineatiempoPdfExporter` con `views/exportar/pdf-historial-lineatiempo.php`.
- Pruebas: `tests/run.php` (estructura) y `tests/integracion.php` (flujo y cascadas con la BD de prueba).

## Piezas

- `classes/MonitoreoLineatiempo.php`: **única fuente** de los motivos (`MOTIVOS` / `MOTIVOS_TODOS`), instantáneas, activación, capturas, registro de eventos, resumen y comparación de capturas.
- `controllers/LineatiempoController.php`: `index()`, `monitoreo()`, `historial()`, `exportarHistorial()` y la ampliación de `fechas()`.
- `views/lineatiempo/index.php`, `public/vendor/lineatiempo.js`, `src/scss/paginas/_lineatiempo.scss`: interruptor, modal, panel y estilos propios de la página.
- `controllers/AjustesController.php`, `views/exportar/index.php`: tarjeta y caso del formato.
