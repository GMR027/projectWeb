<?php

namespace Model;

class RestriccionEvento extends ActiveRecord
{
    protected static $tabla = 'restriccion_eventos';
    protected static $columnasDB = ['id', 'restriccion_id', 'proyecto_id', 'usuario_id', 'usuario_nombre', 'tipo', 'descripcion'];

    public $id;
    public $restriccion_id;
    public $proyecto_id;
    public $usuario_id;
    public $usuario_nombre;
    public $tipo;
    public $descripcion;
    public $creado;

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->restriccion_id = $args['restriccion_id'] ?? null;
        $this->proyecto_id = $args['proyecto_id'] ?? null;
        $this->usuario_id = $args['usuario_id'] ?? null;
        $this->usuario_nombre = $args['usuario_nombre'] ?? '';
        $this->tipo = $args['tipo'] ?? '';
        $this->descripcion = $args['descripcion'] ?? '';
    }
}
