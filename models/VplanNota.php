<?php

namespace Model;

class VplanNota extends ActiveRecord
{
    protected static $tabla = 'vplan_notas';
    protected static $columnasDB = ['id', 'lamina_id', 'descripcion', 'fecha'];

    public $id, $lamina_id, $descripcion, $fecha;
    // Seguimiento: con su propio SQL, para no romper una base sin migrar
    public $estado = 'nota', $responsable = '', $fecha_limite, $autor = '', $resuelta_en, $plano_id, $punto_x, $punto_y;

    public const ESTADOS = ['nota' => 'Solo nota', 'pendiente' => 'Pendiente', 'resuelta' => 'Resuelta'];

    public const MAX_POR_LAMINA = 200;
    public const MAX_LARGO = 2000;

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->lamina_id = $args['lamina_id'] ?? null;
        $this->descripcion = $args['descripcion'] ?? '';
        $this->fecha = $args['fecha'] ?? date('Y-m-d H:i:s');
    }

    private static ?bool $conSeguimiento = null;

    /** ¿Está aplicada `migracion_vplan_productividad.sql`? Sin ella las notas son solo texto y fecha */
    public static function conSeguimiento(): bool
    {
        if (self::$conSeguimiento !== null) return self::$conSeguimiento;
        try {
            $r = self::$db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'vplan_notas' AND column_name IN ('estado','punto_y')");
            return self::$conSeguimiento = (int)$r->fetch_row()[0] === 2;
        } catch (\Throwable $e) {
            return self::$conSeguimiento = false;
        }
    }

    /**
     * Datos de seguimiento que llegan del formulario, ya revisados.
     * @param int[] $planos ids de plano válidos en la lámina (0 = principal)
     * @return array{0:?array,1:string} valores y error
     */
    public static function seguimientoDe(array $in, array $planos): array
    {
        $texto = fn($k) => is_scalar($in[$k] ?? null) ? trim((string)$in[$k]) : '';
        $estado = isset(self::ESTADOS[$texto('estado')]) ? $texto('estado') : 'nota';
        $limite = $texto('fecha_limite');
        if ($limite !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $limite, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))) return [null, 'La fecha límite no es válida'];
        if ($limite !== '' && $estado === 'nota') $estado = 'pendiente';   // con fecha límite ya es algo por hacer
        $v = ['estado' => $estado, 'responsable' => mb_substr($texto('responsable'), 0, 150), 'fecha_limite' => $limite ?: null, 'plano_id' => null, 'punto_x' => null, 'punto_y' => null];
        if (is_numeric($texto('punto_x')) && is_numeric($texto('punto_y')) && in_array((int)$texto('plano_id'), $planos, true)) {
            $v['plano_id'] = (int)$texto('plano_id');
            foreach (['punto_x', 'punto_y'] as $k) $v[$k] = round(max(0, min(1, (float)$texto($k))), 5);
        }
        return [$v, ''];
    }

    public function guardarSeguimiento(array $v, string $autor = ''): void
    {
        if (!self::conSeguimiento() || !$this->id) return;
        if (isset($v['estado'])) $v['resuelta_en'] = $v['estado'] !== 'resuelta' ? null : ($this->estado === 'resuelta' && $this->resuelta_en ? $this->resuelta_en : date('Y-m-d H:i:s'));
        if ($autor !== '') $v['autor'] = mb_substr($autor, 0, 150);
        $set = [];
        foreach ($v as $k => $x) {
            $set[] = "$k = " . ($x === null ? 'NULL' : "'" . self::$db->escape_string((string)$x) . "'");
            $this->$k = $x;
        }
        if ($set) self::$db->query('UPDATE vplan_notas SET ' . implode(', ', $set) . ' WHERE id = ' . (int)$this->id);
    }

    public static function deLamina(int $laminaId): array
    {
        return self::consultarSQL("SELECT * FROM vplan_notas WHERE lamina_id = $laminaId ORDER BY fecha DESC, id DESC");
    }

    public static function totalDeLamina(int $laminaId): int
    {
        return (int)self::$db->query("SELECT COUNT(*) FROM vplan_notas WHERE lamina_id = $laminaId")->fetch_row()[0];
    }

    /** Para el JSON de la página */
    public function aArray(): array
    {
        $n = ['id' => (int)$this->id, 'descripcion' => (string)$this->descripcion, 'fecha' => date('d/m/Y H:i', strtotime((string)$this->fecha))];
        if (!self::conSeguimiento()) return $n;
        return $n + ['estado' => (string)$this->estado, 'responsable' => (string)$this->responsable, 'limite' => (string)$this->fecha_limite, 'limite_txt' => $this->fecha_limite ? formatear_fecha($this->fecha_limite) : '',
            'vencida' => $this->estado === 'pendiente' && $this->fecha_limite && $this->fecha_limite < date('Y-m-d'), 'autor' => (string)$this->autor,
            'punto' => $this->punto_x === null || $this->plano_id === null ? null : ['plano' => (int)$this->plano_id, 'x' => (float)$this->punto_x, 'y' => (float)$this->punto_y]];
    }
}
