<?php

namespace Model;

class Actividad extends ActiveRecord
{
    /** Prioridades de la actividad: clave guardada => etiqueta para la interfaz */
    public const PRIORIDADES = ['baja' => 'Baja', 'media' => 'Media', 'alta' => 'Alta', 'critica' => 'Crítica'];

    protected static $tabla = 'actividades';
    protected static $columnasDB = ['id', 'partida_id', 'calendario_id', 'frente_id', 'codigo', 'nombre', 'descripcion', 'fecha_inicio', 'duracion_dias', 'fecha_fin', 'fecha_inicio_real', 'fecha_fin_real', 'duracion_restante', 'restriccion_tipo', 'restriccion_fecha', 'restriccion_motivo', 'progreso', 'prioridad', 'status', 'pta', 'hito', 'sin_material', 'fecha_fija', 'recorrido_automatico', 'orden'];

    public $id;
    public $partida_id;
    public $calendario_id;
    public $frente_id;
    public $codigo;
    public $nombre;
    public $descripcion;
    public $fecha_inicio;
    public $duracion_dias;
    public $fecha_fin;
    public $fecha_inicio_real;
    public $fecha_fin_real;
    public $duracion_restante;
    public $restriccion_tipo;
    public $restriccion_fecha;
    public $restriccion_motivo;
    public $progreso;
    public $prioridad;
    public $status;
    public $pta;
    public $hito;
    public $sin_material;
    public $fecha_fija;
    public $recorrido_automatico;
    public $orden;
    // Campos del programa configurable: se leen con la fila (property_exists) y se escriben con Classes\ProgramaColumnas::guardarCampo(), no con guardar()
    public $responsable;
    public $rec_inicio;
    public $rec_fin;
    public $libre_texto;
    public $libre_numero;
    public $libre_fecha;
    // Icono de la actividad: nombre del archivo en public/build/img/actividades-iconos/ (se sube con subirIcono(), no con guardar())
    public $icono;

    /** Compuerta de calidad activa en los guardados de avance (ver Classes\Calidad) */
    protected static bool $compuertaCalidad = true;
    protected static ?array $bloqueoCalidad = null;

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->partida_id = $args['partida_id'] ?? null;
        $this->calendario_id = $args['calendario_id'] ?? null;
        $this->frente_id = $args['frente_id'] ?? null;
        $this->codigo = $args['codigo'] ?? '';
        $this->nombre = $args['nombre'] ?? '';
        $this->descripcion = $args['descripcion'] ?? '';
        $this->fecha_inicio = $args['fecha_inicio'] ?? '';
        $this->duracion_dias = $args['duracion_dias'] ?? 1;
        $this->fecha_fin = $args['fecha_fin'] ?? '';
        $this->fecha_inicio_real = $args['fecha_inicio_real'] ?? null;
        $this->fecha_fin_real = $args['fecha_fin_real'] ?? null;
        $this->duracion_restante = $args['duracion_restante'] ?? null;
        $this->restriccion_tipo = $args['restriccion_tipo'] ?? 'ninguna';
        $this->restriccion_fecha = $args['restriccion_fecha'] ?? null;
        $this->restriccion_motivo = $args['restriccion_motivo'] ?? '';
        $this->progreso = $args['progreso'] ?? 0;
        $this->prioridad = $args['prioridad'] ?? 'media';
        $this->status = $args['status'] ?? 'no_iniciada';
        $this->pta = $args['pta'] ?? 1;
        $this->hito = (int)($args['hito'] ?? 0);
        $this->sin_material = (int)($args['sin_material'] ?? 0);
        $this->fecha_fija = (int)($args['fecha_fija'] ?? 0);
        $this->recorrido_automatico = (int)($args['recorrido_automatico'] ?? 0);
        $this->orden = $args['orden'] ?? 0;
    }

    public function validar(): array
    {
        if (!$this->codigo) {
            self::setAlertaCampo('codigo', 'El código de la actividad es obligatorio');
        }
        if (!$this->nombre) {
            self::setAlertaCampo('nombre', 'El nombre es obligatorio');
        }
        if (!$this->fecha_inicio) {
            self::setAlertaCampo('fecha_inicio', 'La fecha de inicio es obligatoria');
        }
        if (!$this->esHito() && (int)$this->duracion_dias < 1) {
            self::setAlertaCampo('duracion_dias', 'La duración debe ser al menos 1 día hábil (o marca la actividad como hito)');
        }
        if ((int)$this->progreso < 0 || (int)$this->progreso > 100) {
            self::setAlertaCampo('progreso', 'El progreso debe estar entre 0 y 100');
        }
        if (!array_key_exists((string)$this->prioridad, self::PRIORIDADES)) {
            self::setAlertaCampo('prioridad', 'La prioridad debe ser Baja, Media, Alta o Crítica');
        }
        return self::$alertas;
    }

    public function esHito(): bool
    {
        return (int)$this->hito === 1;
    }

    /** Un hito dura 0 días: termina el mismo día que empieza */
    public function normalizarHito(): void
    {
        if ($this->esHito()) {
            $this->duracion_dias = 0;
            $this->fecha_fin = $this->fecha_inicio;
        }
    }

    /**
     * Si la actividad tiene subactividades, su avance es el promedio de ellas:
     * cualquier guardado (edición, reporte diario, Telegram, API…) respeta ese cálculo.
     * Además pasa por la compuerta de calidad: una inspección pendiente topa el avance en 99 %
     * y una no conformidad abierta lo congela (ver Classes\Calidad::bloqueo()).
     */
    public function guardar()
    {
        self::$bloqueoCalidad = null;
        $antes = null;
        if (!is_null($this->id)) {
            $promedio = $this->progresoDesdeSubactividades();
            if ($promedio !== null) {
                $this->progreso = $promedio;
                $this->sincronizarStatus();
            }
            $r = self::$db->query('SELECT progreso FROM actividades WHERE id = ' . (int)$this->id);
            $f = $r ? $r->fetch_row() : null;
            $antes = $f ? (int)$f[0] : null;
            if (self::$compuertaCalidad) $this->aplicarCompuertaCalidad($antes ?? (int)$this->progreso);
        }
        $res = parent::guardar();
        $id = is_array($res) ? ($res['id'] ?? $this->id) : $this->id;
        if ($res && $id && (int)$this->progreso !== ($antes ?? 0)) {
            try {
                self::$db->query('INSERT INTO actividad_avance (actividad_id, fecha, progreso) VALUES (' . (int)$id . ', CURDATE(), ' . (int)$this->progreso . ') ON DUPLICATE KEY UPDATE progreso = VALUES(progreso)');
            } catch (\Throwable $e) {   // migración de la Curva S pendiente: no debe impedir guardar la actividad
            }
        }
        return $res;
    }

    /**
     * Compuerta de calidad: si el nuevo avance pasa el tope que fija la inspección, se recorta y
     * se deja el detalle en self::$bloqueoCalidad para que el controlador avise al usuario.
     */
    private function aplicarCompuertaCalidad(int $actual): void
    {
        $nuevo = (int)$this->progreso;
        if ($nuevo <= $actual) return;   // bajar el avance nunca se bloquea
        $pid = (int)(self::$db->query('SELECT p.proyecto_id FROM partidas p WHERE p.id = ' . (int)$this->partida_id)->fetch_row()[0] ?? 0);
        if (!$pid) return;
        try {
            $bloqueo = \Classes\Calidad::bloqueo($pid, (int)$this->id, $actual);
        } catch (\Throwable $e) {
            return;   // sin la tabla de calidad (migración pendiente) el avance sigue libre
        }
        if (!$bloqueo || $nuevo <= (int)$bloqueo['tope']) return;
        $this->progreso = max($actual, (int)$bloqueo['tope']);
        $this->sincronizarStatus();
        self::$bloqueoCalidad = $bloqueo + ['pedido' => $nuevo, 'aplicado' => (int)$this->progreso];
    }

    /** Último bloqueo de calidad aplicado en este guardado (null si el avance pasó completo) */
    public static function bloqueoCalidad(): ?array
    {
        return self::$bloqueoCalidad;
    }

    /** Escape controlado para herramientas que corrigen datos con aprobación del admin (Inconsistencias, IA) */
    public static function omitirCompuertaCalidad(bool $omitir = true): void
    {
        self::$compuertaCalidad = !$omitir;
    }

    /** Sincroniza status según progreso */    public function sincronizarStatus(): void
    {
        $p = (int)$this->progreso;
        if ($p === 0) {
            $this->status = 'no_iniciada';
        } elseif ($p >= 100) {
            $this->status = 'completada';
            $this->progreso = 100;
        } else {
            $this->status = 'en_proceso';
        }
    }

    public function getRestricciones(): array
    {
        return Restriccion::whereAll('actividad_id', $this->id, 'creado DESC');
    }

    /** Proyecto de la actividad (a través de su partida), memorizado por partida */
    public function proyectoId(): int
    {
        $pid = (int)$this->partida_id;
        if (!$pid) return 0;
        static $cache = [];
        if (!array_key_exists($pid, $cache)) {
            $r = self::$db->query('SELECT proyecto_id FROM partidas WHERE id = ' . $pid);
            $f = $r ? $r->fetch_row() : null;
            $cache[$pid] = (int)($f[0] ?? 0);
        }
        return $cache[$pid];
    }

    /**
     * Todas las actividades del proyecto en UNA consulta (antes: una por partida). Para listas, Gantt y
     * exportadores; el orden respeta partida y actividad.
     */
    public static function deProyecto(int $proyectoId): array
    {
        $id = (int)$proyectoId;
        return self::consultarSQL(
            "SELECT a.* FROM actividades a JOIN partidas p ON p.id = a.partida_id
             WHERE p.proyecto_id = $id ORDER BY p.orden ASC, p.codigo ASC, a.orden ASC, a.codigo ASC"
        );
    }

    /** Subactividades de la actividad (solo se ven en su edición) */
    public function getSubactividades(): array
    {
        try {
            return Subactividad::deActividad((int)$this->id);
        } catch (\Throwable $e) {   // migración pendiente
            return [];
        }
    }

    public function tieneSubactividades(): bool
    {
        return Subactividad::existePara((int)$this->id);
    }

    /** Promedio de las subactividades, o null si la actividad no tiene ninguna */
    public function progresoDesdeSubactividades(): ?int
    {
        $valores = [];
        try {
            // `progreso` es el nombre nuevo; si la migración aún no se aplicó, se usa el antiguo `status` numérico.
            $r = self::$db->query('SELECT progreso FROM subactividades WHERE actividad_id = ' . (int)$this->id);
        } catch (\Throwable $e) {
            try {
                $r = self::$db->query('SELECT status FROM subactividades WHERE actividad_id = ' . (int)$this->id);
            } catch (\Throwable $e2) {   // migración pendiente
                return null;
            }
        }
        if (!$r) return null;
        while ($f = $r->fetch_row()) {
            if ($f[0] !== null && is_numeric($f[0])) $valores[] = (int)$f[0];
        }
        return $valores ? Subactividad::promedio($valores) : null;
    }

    /**
     * Aplica el avance calculado desde las subactividades y lo guarda.
     * Si no quedan subactividades se conserva el último % (vuelve a ser manual).
     */
    public function recalcularDesdeSubactividades(): void
    {
        $promedio = $this->progresoDesdeSubactividades();
        if ($promedio === null) return;
        $this->progreso = $promedio;
        $this->sincronizarStatus();
        $this->guardar();
    }

    public function getRestriccionesActivas(): array
    {
        $query = "SELECT * FROM restricciones WHERE actividad_id = '" . intval($this->id) . "' AND estado = 'activa' ORDER BY creado DESC";
        return Restriccion::consultarSQL($query);
    }

    public function tieneRestriccionActiva(): bool
    {
        return count($this->getRestriccionesActivas()) > 0;
    }

    /** Ruta pública del icono de la actividad (o null si no tiene) */
    public function urlIcono(): ?string
    {
        return $this->icono ? '/build/img/actividades-iconos/' . basename((string)$this->icono) : null;
    }

    /**
     * Guarda la imagen subida en el input «icono» como icono nuevo de la actividad (borra el anterior).
     * Devuelve el nombre del archivo nuevo, o el anterior si no llegó imagen. No usa guardar() para que
     * la actividad siga funcionando aunque la migración de la columna aún no esté aplicada.
     */
    public static function subirIcono(int $actividadId, ?string $anterior, ?string &$error = null): ?string
    {
        $nombre = guardar_imagen_subida('icono', 'actividades-iconos', $error);
        if (!$nombre) return $anterior;
        return self::fijarIconoArchivo($actividadId, $anterior, $nombre) ? $nombre : $anterior;
    }

    /**
     * Copia la foto de un material del catálogo como icono de la actividad (archivo independiente en
     * public/build/img/actividades-iconos/). Devuelve el nombre nuevo, o el anterior si falla.
     */
    public static function usarIconoDeMaterial(int $actividadId, ?string $anterior, string $imagenMaterial, ?string &$error = null): ?string
    {
        $nombre = guardar_icono_desde_material($imagenMaterial, $error);
        if (!$nombre) return $anterior;
        return self::fijarIconoArchivo($actividadId, $anterior, $nombre) ? $nombre : $anterior;
    }

    /** Apunta el icono en la actividad y borra el archivo anterior (o limpia el nuevo si falla) */
    private static function fijarIconoArchivo(int $actividadId, ?string $anterior, string $nombre): bool
    {
        $ok = false;
        try {
            $ok = \Classes\HistorialCambios::escribir('actividades', 'modificado', $actividadId, function () use ($nombre, $actividadId) {
                $st = self::$db->prepare('UPDATE actividades SET icono = ? WHERE id = ?');
                $st->bind_param('si', $nombre, $actividadId);
                return $st->execute();
            });
        } catch (\Throwable $e) {   // migración pendiente: se conserva el icono anterior
            $ok = false;
        }
        if (!$ok) {
            eliminar_icono_actividad($nombre);
            return false;
        }
        if ($anterior && $anterior !== $nombre) eliminar_icono_actividad($anterior);
        return true;
    }

    /** Quita el icono de la actividad (archivo y registro); funciona aunque falte la migración */
    public static function quitarIcono(int $actividadId, ?string $nombre): void
    {
        if (!$nombre) return;
        eliminar_icono_actividad($nombre);
        try {
            \Classes\HistorialCambios::escribir('actividades', 'modificado', $actividadId, function () use ($actividadId) {
                $st = self::$db->prepare('UPDATE actividades SET icono = NULL WHERE id = ?');
                $st->bind_param('i', $actividadId);
                return $st->execute();
            });
        } catch (\Throwable $e) {
        }
    }
}
