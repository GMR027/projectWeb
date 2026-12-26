<?php

namespace Model;

/** Un Vplan: agrupa las láminas (una por área) de un proyecto */
class VplanPaquete extends ActiveRecord
{
    protected static $tabla = 'vplan_paquetes';
    protected static $columnasDB = ['id', 'proyecto_id', 'nombre', 'orden'];

    public $id, $proyecto_id, $nombre, $orden;
    // Unión (solo lectura)
    public $total, $visibles;
    public $eliminada_en, $eliminada_por;   // papelera: las escribe Classes\VplanPapelera

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->proyecto_id = $args['proyecto_id'] ?? null;
        $this->nombre = $args['nombre'] ?? '';
        $this->orden = (int)($args['orden'] ?? 0);
    }

    /** Un Vplan de la papelera no existe para el resto de la plataforma */
    public static function find($id)
    {
        $p = parent::find($id);
        return $p && $p->eliminada_en ? null : $p;
    }

    public static function conPapelera(int $id): ?self
    {
        return parent::find($id) ?: null;
    }

    /** Vplans en la papelera, el más reciente primero */
    public static function enPapelera(int $proyectoId): array
    {
        if (!VplanLamina::conSeguridad()) return [];
        return self::consultarSQL("SELECT p.*, COUNT(l.id) AS total FROM vplan_paquetes p LEFT JOIN vplan_laminas l ON l.paquete_id = p.id AND l.eliminada_en = p.eliminada_en
            WHERE p.proyecto_id = $proyectoId AND p.eliminada_en IS NOT NULL GROUP BY p.id ORDER BY p.eliminada_en DESC, p.id DESC");
    }

    public function validar(): array
    {
        self::$alertas = [];
        if (!trim($this->nombre)) self::$alertas['error'][] = 'El nombre del Vplan es obligatorio';
        return self::$alertas;
    }

    /** Los Vplan del proyecto con cuántas láminas tienen; las láminas sin Vplan pasan al primero (o a uno nuevo) */
    public static function deProyecto(int $proyectoId): array
    {
        self::adoptarHuerfanas($proyectoId);
        return self::consultarSQL(
            "SELECT p.*, COUNT(l.id) AS total, COALESCE(SUM(l.visible = 1), 0) AS visibles
             FROM vplan_paquetes p LEFT JOIN vplan_laminas l ON l.paquete_id = p.id" . VplanLamina::sqlVivas('l') . "
             WHERE p.proyecto_id = $proyectoId" . VplanLamina::sqlVivas('p') . " GROUP BY p.id ORDER BY p.orden, p.id"
        );
    }

    /** Toda lámina debe pertenecer a un Vplan (las anteriores a esta función, o creadas por otras vías, se agrupan aquí) */
    public static function adoptarHuerfanas(int $proyectoId): void
    {
        $n = (int)self::$db->query("SELECT COUNT(*) FROM vplan_laminas WHERE proyecto_id = $proyectoId AND paquete_id IS NULL")->fetch_row()[0];
        if (!$n) return;
        $p = self::consultarSQL("SELECT * FROM vplan_paquetes WHERE proyecto_id = $proyectoId" . VplanLamina::sqlVivas() . " ORDER BY orden, id LIMIT 1")[0] ?? null;
        if (!$p) {
            $p = new self(['proyecto_id' => $proyectoId, 'nombre' => 'Vplan']);
            $p->id = $p->guardar()['id'];
        }
        self::$db->query("UPDATE vplan_laminas SET paquete_id = " . (int)$p->id . " WHERE proyecto_id = $proyectoId AND paquete_id IS NULL");
    }

    /** El primer Vplan del proyecto; se crea uno si no hay */
    public static function principal(int $proyectoId): self
    {
        $lista = self::deProyecto($proyectoId);
        if ($lista) return $lista[0];
        $p = new self(['proyecto_id' => $proyectoId, 'nombre' => 'Vplan']);
        $p->id = $p->guardar()['id'];
        return $p;
    }

    /** Láminas del Vplan en su orden por grupos; $soloVisibles las deja sin las ocultas */
    public function laminas(bool $soloVisibles = false): array
    {
        $laminas = VplanLamina::consultarSQL(
            "SELECT l.*, pa.nombre AS partida_nombre FROM vplan_laminas l LEFT JOIN partidas pa ON pa.id = l.partida_id
             WHERE l.paquete_id = " . (int)$this->id . ($soloVisibles ? ' AND l.visible = 1' : '') . VplanLamina::sqlVivas('l') . " ORDER BY l.orden, l.id"
        );
        return VplanLamina::ordenarPorGrupos($laminas);
    }
}
