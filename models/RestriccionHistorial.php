<?php

namespace Model;

class RestriccionHistorial extends ActiveRecord
{
    protected static $tabla = 'restricciones_historial';
    protected static $columnasDB = [
        'id', 'proyecto_id', 'restriccion_id', 'actividad_id', 'actividad_codigo', 'actividad_nombre', 'subactividad_id',
        'tipo_id', 'tipo_nombre', 'tipo_clave', 'codigo', 'descripcion', 'fecha', 'fecha_limite', 'estado', 'responsable',
        'resuelta_en', 'resuelta_por', 'nota_resolucion', 'eliminada_en', 'eliminada_por',
        'datos_json', 'eventos_json', 'archivos_json', 'recordatorios_json', 'clima_json',
    ];

    public $id;
    public $proyecto_id;
    public $restriccion_id;
    public $actividad_id;
    public $actividad_codigo;
    public $actividad_nombre;
    public $subactividad_id;
    public $tipo_id;
    public $tipo_nombre;
    public $tipo_clave;
    public $codigo;
    public $descripcion;
    public $fecha;
    public $fecha_limite;
    public $estado;
    public $responsable;
    public $resuelta_en;
    public $resuelta_por;
    public $nota_resolucion;
    public $eliminada_en;
    public $eliminada_por;
    public $datos_json;
    public $eventos_json;
    public $archivos_json;
    public $recordatorios_json;
    public $clima_json;
    public $creado;

    public function __construct($args = [])
    {
        foreach (static::$columnasDB as $c) $this->$c = $args[$c] ?? null;
    }

    /** Arreglo decodificado de una columna JSON */
    public function json(string $campo): array
    {
        $v = $this->$campo ?? '';
        $j = is_string($v) && $v !== '' ? json_decode($v, true) : null;
        return is_array($j) ? $j : [];
    }
}
