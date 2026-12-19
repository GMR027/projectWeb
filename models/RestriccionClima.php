<?php

namespace Model;

class RestriccionClima extends ActiveRecord
{
    protected static $tabla = 'restriccion_clima';
    protected static $columnasDB = ['id', 'restriccion_id', 'fecha', 'desde', 'hasta', 'lugar', 'lat', 'lon', 'precip_mm', 'viento_kmh', 'tmax', 'tmin', 'condicion', 'detalle_json', 'manual'];

    public $id;
    public $restriccion_id;
    public $fecha;
    public $desde;
    public $hasta;
    public $lugar;
    public $lat;
    public $lon;
    public $precip_mm;
    public $viento_kmh;
    public $tmax;
    public $tmin;
    public $condicion;
    public $detalle_json;
    public $manual;

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->restriccion_id = $args['restriccion_id'] ?? null;
        $this->fecha = $args['fecha'] ?? null;
        $this->desde = $args['desde'] ?? null;
        $this->hasta = $args['hasta'] ?? null;
        $this->lugar = $args['lugar'] ?? '';
        $this->lat = $args['lat'] ?? null;
        $this->lon = $args['lon'] ?? null;
        $this->precip_mm = $args['precip_mm'] ?? 0;
        $this->viento_kmh = $args['viento_kmh'] ?? 0;
        $this->tmax = $args['tmax'] ?? null;
        $this->tmin = $args['tmin'] ?? null;
        $this->condicion = $args['condicion'] ?? '';
        $this->detalle_json = $args['detalle_json'] ?? null;
        $this->manual = $args['manual'] ?? 0;
    }
}
