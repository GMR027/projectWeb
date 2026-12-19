<?php

namespace Model;

class RestriccionArchivo extends ActiveRecord
{
    protected static $tabla = 'restriccion_archivos';
    protected static $columnasDB = ['id', 'restriccion_id', 'origen', 'archivo_id', 'nombre', 'nombre_original', 'archivo_guardado', 'mime', 'tamano', 'subido_por'];

    public $id;
    public $restriccion_id;
    public $origen;
    public $archivo_id;
    public $nombre;
    public $nombre_original;
    public $archivo_guardado;
    public $mime;
    public $tamano;
    public $subido_por;

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->restriccion_id = $args['restriccion_id'] ?? null;
        $this->origen = $args['origen'] ?? 'subido';
        $this->archivo_id = $args['archivo_id'] ?? null;
        $this->nombre = $args['nombre'] ?? '';
        $this->nombre_original = $args['nombre_original'] ?? '';
        $this->archivo_guardado = $args['archivo_guardado'] ?? '';
        $this->mime = $args['mime'] ?? '';
        $this->tamano = $args['tamano'] ?? 0;
        $this->subido_por = $args['subido_por'] ?? '';
    }

    public function tamanoLegible(): string
    {
        $b = (int)$this->tamano;
        return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, (int)round($b / 1024)) . ' KB';
    }
}
