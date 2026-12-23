# Programador (IA)

_Movido de `AGENTS.md`. Se lee solo al trabajar en este módulo._

## 🧠 Programador de actividades (IA)

- Solo admin. La app de escritorio (Herramientas IA → Programador de actividades) pide `GET /api/programador/contexto?proyecto=` (lotes de prompt armados por `classes/Programador.php`), manda cada lote al modelo elegido y devuelve las respuestas a `POST /api/programador/propuesta`; usa la sesión web de la vista (cookies + `X-CSRF-Token`), nunca API keys en el servidor.
- **Qué se adelanta lo calcula `classes/Adelantos.php`, sin IA:** actividad sin iniciar, no fija, con predecesoras, sin restricción activa, con material y submittal a tiempo, y que quede libre al menos 2 días hábiles antes. Un adelanto (`retraso` negativo) mayor que la predecesora se toma como 0 y se avisa. Las fechas las calcula `RutaCritica` con el `Calendario`; lo terminado o con avance no se mueve.
- **Sugerencias que nunca se aplican** (`Programador::mejoras()` → `resumen.mejoras`): traslapes FS→SS que acortan la obra (se recalcula todo por cada uno), actividades sin predecesora (con las que terminan antes) y lo detenido por material o restricción.
- **La IA solo redacta** un párrafo (`Programador::lotes()`, una llamada con esquema) que se revisa con `VerificaIA::parrafo()`. La frase de la fecha final la escribe `titular()`: el modelo local la confundía con los días de una actividad. Se probó pedirle opinión sobre traslapes y predecesoras y se quitó: daba motivos contradictorios.
- Las **dependencias de materiales** (`classes/DependenciasMateriales.php`, `material_dependencias`) viajan en el contexto: cada material lleva `disp` (disponibilidad efectiva, ya con sus prerrequisitos) y `req` (materiales que requiere). La disponibilidad efectiva se usa como piso de fecha en `construir()` y sus bloqueos se suman a los obstáculos (`fuente: material`).
- `integracion()` y `revision()` devuelven `null` solo para las apps de escritorio anteriores, que aún las piden. Sin respuesta de la IA la propuesta se guarda igual, sin la explicación.
- Las propuestas viven en `programador_propuestas` (JSON, últimas 10 por proyecto) y se ven en `/programador?proyecto=`. **Nunca** modifican `actividades`; aún no hay botón «aplicar».
- Acciones sobre una propuesta (`classes/ProgramadorAcciones.php`, solo admin, solo en `/programador`): **guardar** con nombre (`guardada`, no rota), **aceptar por partida** (único punto que escribe en `actividades` y `actividad_dependencias`: solo actividades sin avance ni fecha fija y cuyo programa actual aún coincide con el que vio la IA; respaldo en `programador_respaldos` y **deshacer**), impacto por partida, comparar dos propuestas, seguimiento (estado/responsable) de obstáculos y mejoras, Curva S programa actual vs propuesta (`CurvaS::calcular($p, $alterno)`) y exportar a Excel/PDF. Listadas en `/programa` (sección plegable «Propuestas del Programador»).
- Migraciones: `database/migracion_programador.sql`, `migracion_programador_guardadas.sql`, `migracion_programador_acciones.sql`.
- Pruebas con copia de BD: `DB_NAME` del entorno NO se respeta (phpdotenv/`$_ENV`); define `$_ENV['DB_NAME']` en un `auto_prepend_file` o script antes de cargar `includes/app.php` y comprueba con `select database()`.

