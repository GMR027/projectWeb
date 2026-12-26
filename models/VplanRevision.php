<?php

namespace Model;

/** Revisión de una lámina de Vplan: cómo estaban el diseño y el dibujo, y el PDF que se entregó (lógica en `Classes\VplanRevisiones`) */
class VplanRevision extends ActiveRecord
{
    protected static $tabla = 'vplan_revisiones';
    protected static $columnasDB = ['id', 'lamina_id', 'tipo', 'codigo', 'motivo', 'datos_json', 'pdf', 'versiones', 'autor', 'autor_id'];

    public $id, $lamina_id, $tipo, $codigo, $motivo, $datos_json, $pdf, $versiones, $autor, $autor_id, $creado;

    public function __construct($args = [])
    {
        foreach (static::$columnasDB as $c) $this->$c = $args[$c] ?? null;
        $this->tipo ??= 'emitida';
        $this->motivo ??= '';
        $this->versiones ??= '';
        $this->autor ??= '';
    }

    /** Sin `datos_json` (puede pesar varios MB); la más reciente primero. @return self[] */
    public static function deLamina(int $laminaId, ?string $tipo = null): array
    {
        if (!VplanPlanoAdicional::disponible()) return [];
        $t = $tipo ? " AND tipo = '" . self::$db->escape_string($tipo) . "'" : '';
        return self::consultarSQL("SELECT id, lamina_id, tipo, codigo, motivo, pdf, versiones, autor, autor_id, creado FROM vplan_revisiones WHERE lamina_id = $laminaId$t ORDER BY id DESC");
    }

    public static function vigente(int $laminaId): ?self
    {
        if (!VplanPlanoAdicional::disponible()) return null;
        return self::consultarSQL("SELECT id, lamina_id, tipo, codigo, motivo, pdf, versiones, autor, autor_id, creado FROM vplan_revisiones WHERE lamina_id = $laminaId AND tipo = 'emitida' ORDER BY id DESC LIMIT 1")[0] ?? null;
    }
}
