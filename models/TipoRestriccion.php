<?php

namespace Model;

class TipoRestriccion extends ActiveRecord
{
    protected static $tabla = 'tipos_restriccion';
    protected static $columnasDB = ['id', 'nombre', 'clave', 'color'];

    public $id;
    public $nombre;
    public $clave;
    public $color;

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->nombre = $args['nombre'] ?? '';
        $this->clave = $args['clave'] ?? 'otro';
        $this->color = $args['color'] ?? '#FF5A1F';
    }
}
