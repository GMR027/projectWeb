<?php

namespace Model;

class Curva extends ActiveRecord
{
    protected static $tabla = 'curvas';
    protected static $columnasDB = ['id', 'proyecto_id', 'nombre', 'material_id', 'cantidad', 'unidad', 'tipo_curva', 'estilo_grafica', 'fecha_inicio', 'fecha_fin'];

    public $id;
    public $proyecto_id;
    public $nombre;
    public $material_id;
    public $cantidad;
    public $unidad;
    public $tipo_curva;
    /** Estilo visual de la gráfica (Classes\CurvasEstilo; migración database/migracion_curvas_estilo.sql) */
    public $estilo_grafica = 'clasico';
    public $fecha_inicio;
    public $fecha_fin;
    // Unión (solo lectura)
    public $mat_nombre;
    /** @var Material[] Materiales vinculados (curva_materiales) */
    public $materiales = [];

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->proyecto_id = $args['proyecto_id'] ?? null;
        $this->nombre = $args['nombre'] ?? '';
        $this->material_id = $args['material_id'] ?? null;
        $this->cantidad = $args['cantidad'] ?? 0;
        $this->unidad = $args['unidad'] ?? 'm';
        $this->tipo_curva = $args['tipo_curva'] ?? 'campana';
        $this->estilo_grafica = \Classes\CurvasEstilo::norm($args['estilo_grafica'] ?? 'clasico');
        $this->fecha_inicio = $args['fecha_inicio'] ?? '';
        $this->fecha_fin = $args['fecha_fin'] ?? '';
        $this->materiales = $args['materiales'] ?? [];
    }

    public function validar(): array
    {
        self::$alertas = [];
        if (!trim($this->nombre)) self::$alertas['error'][] = 'El nombre de la curva es obligatorio';
        if ((int)$this->cantidad < 1) self::$alertas['error'][] = 'La cantidad debe ser un entero mayor a 0';
        foreach (['fecha_inicio' => 'inicio', 'fecha_fin' => 'fin'] as $c => $t) {
            $d = \DateTime::createFromFormat('Y-m-d', (string)$this->$c);
            if (!$d || $d->format('Y-m-d') !== $this->$c) self::$alertas['error'][] = "La fecha de $t no es válida";
        }
        if (empty(self::$alertas) && $this->fecha_fin < $this->fecha_inicio) {
            self::$alertas['error'][] = 'La fecha fin no puede ser anterior al inicio';
        }
        if (!in_array($this->tipo_curva, ['lineal', 'final', 'inicio', 'campana'], true)) {
            self::$alertas['error'][] = 'Tipo de curva no válido';
        }
        $this->estilo_grafica = \Classes\CurvasEstilo::norm($this->estilo_grafica);
        return self::$alertas;
    }

    private static function pivoteDisponible(): bool
    {
        static $hay = null;
        if ($hay === null) {
            $res = self::$db->query("SHOW TABLES LIKE 'curva_materiales'");
            $hay = $res instanceof \mysqli_result && $res->num_rows > 0;
        }
        return $hay;
    }

    /** @return Material[] */
    public function materiales(): array
    {
        $id = (int)$this->id;
        if (!$id) return [];
        if (self::pivoteDisponible()) {
            $mats = Material::consultarSQL(
                "SELECT m.* FROM materiales m JOIN curva_materiales cm ON cm.material_id = m.id
                 WHERE cm.curva_id = $id ORDER BY m.especialidad ASC, m.nombre ASC"
            );
            if ($mats) return $mats;
        }
        if ($this->material_id) {
            $m = Material::find((int)$this->material_id);
            if ($m) return [$m];
        }
        return [];
    }

    /**
     * Reemplaza los materiales de la curva (solo del mismo proyecto).
     * Mantiene curvas.material_id con el primero para compatibilidad con datos anteriores.
     */
    public function guardarMateriales(int $proyectoId, array $ids): void
    {
        $id = (int)$this->id;
        if (!$id) return;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($n) => $n > 0)));
        if ($ids) {
            $res = self::$db->query("SELECT id FROM materiales WHERE proyecto_id = $proyectoId AND id IN (" . implode(',', $ids) . ")");
            $validos = [];
            while ($res && ($r = $res->fetch_row())) $validos[(int)$r[0]] = true;
            $ids = array_values(array_filter($ids, fn($mid) => isset($validos[$mid])));
        }
        $this->material_id = $ids[0] ?? null;
        if (self::pivoteDisponible()) {
            $filtro = $ids ? ' AND material_id NOT IN (' . implode(',', $ids) . ')' : '';
            self::$db->query("DELETE FROM curva_materiales WHERE curva_id = $id$filtro");
            foreach ($ids as $mid) {
                self::$db->query("INSERT IGNORE INTO curva_materiales (curva_id, material_id) VALUES ($id, $mid)");
            }
        }
        self::$db->query("UPDATE curvas SET material_id = " . ($this->material_id ? (int)$this->material_id : 'NULL') . " WHERE id = $id");
    }

    public static function deProyecto(int $proyectoId): array
    {
        $curvas = self::consultarSQL(
            "SELECT c.* FROM curvas c WHERE c.proyecto_id = $proyectoId ORDER BY c.nombre ASC"
        );
        if (!$curvas) return [];

        $porCurva = [];
        if (self::pivoteDisponible()) {
            $res = self::$db->query(
                "SELECT cm.curva_id, m.* FROM curva_materiales cm
                 JOIN curvas c ON c.id = cm.curva_id
                 JOIN materiales m ON m.id = cm.material_id
                 WHERE c.proyecto_id = $proyectoId
                 ORDER BY m.especialidad ASC, m.nombre ASC"
            );
            while ($res && ($r = $res->fetch_assoc())) {
                $cid = (int)$r['curva_id'];
                unset($r['curva_id']);
                $porCurva[$cid][] = new Material($r);
            }
        }

        // Respaldo para curvas antiguas con material_id pero sin fila en el pivote
        $necesitaRespaldo = false;
        foreach ($curvas as $c) {
            if (empty($porCurva[(int)$c->id]) && $c->material_id) { $necesitaRespaldo = true; break; }
        }
        if ($necesitaRespaldo) {
            $proyMats = [];
            foreach (Material::deProyecto($proyectoId) as $m) $proyMats[(int)$m->id] = $m;
            foreach ($curvas as $c) {
                $mid = (int)$c->material_id;
                if (empty($porCurva[(int)$c->id]) && $mid && isset($proyMats[$mid])) {
                    $porCurva[(int)$c->id] = [$proyMats[$mid]];
                }
            }
        }

        foreach ($curvas as $c) {
            $c->materiales = $porCurva[(int)$c->id] ?? [];
            $c->mat_nombre = implode(', ', array_map(fn($m) => $m->nombre, $c->materiales));
        }
        return $curvas;
    }

    /** [periodo => valor|null] (capturas manuales de /curvas/ver) */
    public function reales(): array
    {
        $res = self::$db->query("SELECT periodo, valor FROM curva_reales WHERE curva_id = " . (int)$this->id);
        $out = [];
        while ($r = $res->fetch_assoc()) $out[(int)$r['periodo']] = $r['valor'] === null ? null : (float)$r['valor'];
        return $out;
    }

    /** Curvas del proyecto vigentes para una fecha (inicio <= fecha <= fin) */
    public static function activasEnFecha(int $proyectoId, string $fecha): array
    {
        $f = self::$db->escape_string($fecha);
        return self::consultarSQL(
            "SELECT * FROM curvas WHERE proyecto_id = $proyectoId AND fecha_inicio <= '$f' AND fecha_fin >= '$f' ORDER BY nombre ASC"
        );
    }

    /**
     * Suma de cantidades capturadas en el parte diario por periodo semanal.
     * Solo cuentan los partes con fecha dentro de las fechas actuales de la curva.
     * @return array<int,float> [periodo => suma]
     */
    public function realesPartes(): array
    {
        $id = (int)$this->id;
        if (!$id || !\Model\ReporteCurva::disponible()) return [];
        $res = self::$db->query(
            "SELECT FLOOR(DATEDIFF(r.fecha, c.fecha_inicio) / 7) AS periodo, SUM(rc.cantidad) AS total
             FROM reporte_curvas rc
             JOIN reportes_diarios r ON r.id = rc.reporte_id
             JOIN curvas c ON c.id = rc.curva_id
             WHERE rc.curva_id = $id AND r.fecha BETWEEN c.fecha_inicio AND c.fecha_fin
             GROUP BY periodo"
        );
        $out = [];
        while ($res && ($r = $res->fetch_assoc())) $out[(int)$r['periodo']] = (float)$r['total'];
        return $out;
    }

    /** Reales efectivos: el valor manual reemplaza a la suma de partes del mismo periodo */
    public function realesEfectivos(): array
    {
        return \Classes\CurvaProductividad::combinarReales($this->reales(), $this->realesPartes());
    }

    /** Guarda (o borra si es null) el real de un periodo */
    public function guardarReal(int $periodo, ?float $valor): void
    {
        $id = (int)$this->id;
        $periodo = (int)$periodo;
        if ($valor === null) {
            self::$db->query("DELETE FROM curva_reales WHERE curva_id = $id AND periodo = $periodo");
        } else {
            $v = (float)$valor;
            self::$db->query("INSERT INTO curva_reales (curva_id, periodo, valor) VALUES ($id, $periodo, $v) ON DUPLICATE KEY UPDATE valor = $v");
        }
    }
}
