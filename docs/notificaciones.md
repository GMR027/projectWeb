# Notificaciones y novedades de la plataforma

Campana de la barra superior (`views/templates/appbar.php`) y sección **Ajustes → Novedades**
(`views/ajustes/index.php`), más la página `/novedades`.

## Silenciar las notificaciones de un proyecto (por usuario)

Cada tarjeta de **Proyectos recientes** en `/dashboard` tiene un interruptor **Notificaciones del proyecto**.
El estado se guarda por usuario en `usuarios.proyectos_notif_off_json` (lista de IDs de proyecto;
migración `database/migracion_notificaciones_proyecto.sql`, lógica en `Classes\NotificacionesProyecto`).

- **Encendido:** la tarjeta muestra la lista de notificaciones del proyecto: los indicadores de
  `Salud::semaforo()` (atrasadas, restricciones, submittals, punch, cambios, RFI, riesgos, seguridad…),
  las actividades de hoy (`AccionesRapidas::seccionHoy()`) y las alertas de portafolio del proyecto.
- **Apagado:** la tarjeta queda atenuada y el proyecto se excluye de las superficies web de aviso:
  `InicioUsuario::datos()` (KPIs, chip del hero y bloque «Requiere atención»), la campana
  (`appbar.php`, incluidas las alertas de portafolio de `Portafolio::alertasRecientes()`) y la
  lista de notificaciones de su tarjeta. Dentro del proyecto la información sigue disponible.
- `POST /inicio/proyecto-notificaciones` (`DashboardController::notificacionesProyecto`) valida sesión
  y `puede_ver_proyecto()` y guarda el cambio; en demo o sin migración el interruptor no se muestra.
- La campana muestra un aviso cuando el proyecto actual está apagado.

## Qué muestra la campana

Se calcula en el propio `appbar.php` en cada página:

| Bloque | De dónde sale |
|---|---|
| **Alertas de portafolio** | `Classes\Portafolio::alertasRecientes()` — las 3 últimas (admin y cliente) |
| **Pendientes por atender** | `Classes\Seguimiento::resumen()` — hasta 5 pendientes activos del proyecto (vencidos, críticos, restricciones, materiales, etc.); cada uno abre su ficha en `/seguimiento?proyecto=…&item=clave` |
| **Actividades de hoy** | Sección `hoy` de `Classes\AccionesRapidas::secciones()`, la misma que pinta el sidebar |

El **Seguimiento de pendientes** (`classes/Seguimiento.php`) guarda responsable, notas, posposición, descarte e historial, y cierra solo lo que deja de existir en su módulo. Si la migración `database/migracion_seguimiento.sql` no está aplicada (o el proyecto todavía no tiene registros sincronizados), la campana muestra el bloque anterior de **Recordatorios de restricciones** (`Classes\Restricciones::recordatoriosPendientes()`) para no quedarse sin avisos. Detalle en `docs/seguimiento.md`.

Las **novedades de la plataforma** (`Classes\Novedades`) **no se muestran en la campana**: su
historial vive en `/novedades` y en Ajustes → Novedades, y abrir la campana ya no las marca como
vistas.

El sidebar calcula `$accionesRapidas` con `puede_gestionar_proyecto()`, así que **el cliente no
recibe las secciones del administrador** (materiales pendientes, actividades sin materiales,
materiales sin asignar) y el visitante solo ve lo que su herramienta permita. El topbar reutiliza
esa variable: no vuelve a consultar la base.

El contador de la campana es **actividades de hoy + pendientes por atender + alertas de portafolio** (máximo visual `9+`).
Los pendientes de Acciones rápidas viven en `/acciones` y el seguimiento en `/seguimiento`; la campana no calcula las 10 secciones de Acciones rápidas.

## Publicar una novedad

No hay tabla: el historial vive en `classes/Novedades.php` (`ENTRADAS`), la más reciente primero.

```php
[
    'fecha'  => '2026-10-21 17:30',   // Y-m-d H:i — la hora decide qué está «sin ver»
    'tipo'   => 'nuevo',              // nuevo | mejora | arreglo
    'titulo' => '…',
    'texto'  => '…',
    'roles'  => ['admin'],            // opcional; sin esto la ven admin, cliente y visitante
]
```

`Novedades::tipo()` da etiqueta e icono; `Novedades::ancla()` el id del bloque en `/novedades`.

## Leído / no leído

- Columna `usuarios.novedades_vistas DATETIME NULL` (migración `database/migracion_novedades.sql`,
  `col usuarios novedades_vistas` en `aplicar_migraciones_cluster.sh`).
- Una novedad está «sin ver» si su fecha es mayor que esa marca; `NULL` = nunca abrió (todas nuevas).
- Se marca al **abrir `/novedades`** y con el botón **Marcar como vistas** de Ajustes; la campana ya
  no marca novedades.
- `NovedadesController::vistas()` responde JSON si la petición es `fetch` y, si es un formulario,
  redirige al campo `volver` (solo rutas internas).

## Archivos

| Archivo | Papel |
|---|---|
| `classes/Novedades.php` | Entradas, tipos, filtro por rol y estado leído |
| `controllers/NovedadesController.php` | `/novedades` y `POST /novedades/vistas` |
| `views/templates/appbar.php` | Campana y panel |
| `views/templates/novedades-lista.php` | Lista compartida (página y Ajustes) |
| `views/novedades/index.php` | Historial completo |
| `src/js/notificaciones.js` | Abrir/cerrar el panel y marcar leídas |
| `src/scss/layout/_notificaciones.scss` | Estilos (en móvil el panel se abre como hoja bajo la barra) |

## Al agregar una herramienta nueva

Además de documentarla en el manual, agrega su novedad en `classes/Novedades.php` con la fecha y
hora del despliegue para que aparezca en `/novedades` y en Ajustes → Novedades.

## Prueba rápida

1. `UPDATE usuarios SET novedades_vistas = NULL WHERE id = <id>;` → la campana **no** muestra
   novedades (solo actividades de hoy y alertas de portafolio).
2. Abrir `/novedades` → `novedades_vistas` queda con la hora actual.
3. Entrar como cliente con un proyecto asignado → no aparecen «Materiales pendientes», «Actividades
   sin materiales» ni «Materiales sin asignar».
