<?php

namespace Model;

class RestriccionRecordatorio extends ActiveRecord
{
    protected static $tabla = 'restriccion_recordatorios';
    protected static $columnasDB = ['id', 'restriccion_id', 'origen', 'clave', 'fecha', 'mensaje', 'plataforma', 'telegram', 'enviado', 'enviado_en'];

    public $id;
    public $restriccion_id;
    public $origen;
    public $clave;
    public $fecha;
    public $mensaje;
    public $plataforma;
    public $telegram;
    public $enviado;
    public $enviado_en;

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->restriccion_id = $args['restriccion_id'] ?? null;
        $this->origen = $args['origen'] ?? 'manual';
        $this->clave = $args['clave'] ?? '';
        $this->fecha = $args['fecha'] ?? null;
        $this->mensaje = $args['mensaje'] ?? '';
        $this->plataforma = $args['plataforma'] ?? 1;
        $this->telegram = $args['telegram'] ?? 1;
        $this->enviado = $args['enviado'] ?? 0;
        $this->enviado_en = $args['enviado_en'] ?? null;
    }
}
