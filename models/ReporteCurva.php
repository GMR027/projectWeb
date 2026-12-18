<?php

namespace Model;

/** Cantidad instalada de una curva de productividad capturada en el parte diario */
class ReporteCurva extends ActiveRecord
{
    protected static $tabla = 'reporte_curvas';
    protected static $columnasDB = ['id', 'reporte_id', 'curva_id', 'cantidad'];

    public $id;
    public $reporte_id;
    public $curva_id;
    public $cantidad;
    // Datos de la curva (solo lectura, vía JOIN)
    public $curva_nombre;
    public $curva_unidad;
    public $curva_cantidad;
    public $curva_inicio;
    public $curva_fin;

    /** ¿Ya existe la tabla? (migración pendiente no debe romper el parte ni las curvas) */
    public static function disponible(): bool
    {
        static $hay = null;
        if ($hay === null) {
            try {
                $res = self::$db->query("SHOW TABLES LIKE 'reporte_curvas'");
                $hay = $res instanceof \mysqli_result && $res->num_rows > 0;
            } catch (\Throwable $e) {
                $hay = false;
            }
        }
        return $hay;
    }

    public static function deReporte(int $reporteId): array
    {
        if (!self::disponible()) return [];
        return self::consultarSQL(
            "SELECT rc.*, c.nombre AS curva_nombre, c.unidad AS curva_unidad, c.cantidad AS curva_cantidad,
                    c.fecha_inicio AS curva_inicio, c.fecha_fin AS curva_fin
             FROM reporte_curvas rc
             JOIN curvas c ON c.id = rc.curva_id
             WHERE rc.reporte_id = $reporteId
             ORDER BY c.nombre ASC"
        );
    }
}
