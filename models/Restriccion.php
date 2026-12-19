<?php

namespace Model;

class Restriccion extends ActiveRecord
{
    protected static $tabla = 'restricciones';
    protected static $columnasDB = [
        'id', 'actividad_id', 'subactividad_id', 'tipo_id', 'codigo', 'descripcion',
        'responsable_id', 'responsable_texto', 'fecha', 'fecha_limite', 'estado',
        'nota_resolucion', 'resuelta_en', 'resuelta_por',
        'contrato_id', 'contrato_numero', 'contrato_motivo', 'depende_de',
        'fecha_recordatorio', 'fecha_aviso', 'fecha_emision', 'fecha_respuesta_esperada', 'fecha_resolucion',
        'material_id', 'equipo_id', 'rfi_id', 'submittal_id',
        'clima_lugar', 'clima_lat', 'clima_lon', 'clima_resumen',
    ];

    public $id;
    public $actividad_id;
    /** Si la restricción es propia de una subactividad (NULL = de la actividad) */
    public $subactividad_id;
    public $tipo_id;
    public $codigo;
    public $descripcion;
    public $responsable_id;
    public $responsable_texto;
    public $fecha;
    public $fecha_limite;
    public $estado;
    public $nota_resolucion;
    public $resuelta_en;
    public $resuelta_por;
    public $contrato_id;
    public $contrato_numero;
    public $contrato_motivo;
    public $depende_de;
    public $fecha_recordatorio;
    public $fecha_aviso;
    public $fecha_emision;
    public $fecha_respuesta_esperada;
    public $fecha_resolucion;
    public $material_id;
    public $equipo_id;
    public $rfi_id;
    public $submittal_id;
    public $clima_lugar;
    public $clima_lat;
    public $clima_lon;
    public $clima_resumen;
    // Solo lectura (columnas de auditoría que no se escriben desde el modelo)
    public $creado;
    public $actualizado;

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->actividad_id = $args['actividad_id'] ?? null;
        $this->subactividad_id = $args['subactividad_id'] ?? null;
        $this->tipo_id = $args['tipo_id'] ?? null;
        $this->codigo = $args['codigo'] ?? '';
        $this->descripcion = $args['descripcion'] ?? '';
        $this->responsable_id = $args['responsable_id'] ?? null;
        $this->responsable_texto = $args['responsable_texto'] ?? '';
        $this->fecha = $args['fecha'] ?? null;
        $this->fecha_limite = $args['fecha_limite'] ?? null;
        $this->estado = $args['estado'] ?? 'activa';
        $this->nota_resolucion = $args['nota_resolucion'] ?? null;
        $this->resuelta_en = $args['resuelta_en'] ?? null;
        $this->resuelta_por = $args['resuelta_por'] ?? null;
        $this->contrato_id = $args['contrato_id'] ?? null;
        $this->contrato_numero = $args['contrato_numero'] ?? '';
        $this->contrato_motivo = $args['contrato_motivo'] ?? '';
        $this->depende_de = $args['depende_de'] ?? null;
        $this->fecha_recordatorio = $args['fecha_recordatorio'] ?? null;
        $this->fecha_aviso = $args['fecha_aviso'] ?? null;
        $this->fecha_emision = $args['fecha_emision'] ?? null;
        $this->fecha_respuesta_esperada = $args['fecha_respuesta_esperada'] ?? null;
        $this->fecha_resolucion = $args['fecha_resolucion'] ?? null;
        $this->material_id = $args['material_id'] ?? null;
        $this->equipo_id = $args['equipo_id'] ?? null;
        $this->rfi_id = $args['rfi_id'] ?? null;
        $this->submittal_id = $args['submittal_id'] ?? null;
        $this->clima_lugar = $args['clima_lugar'] ?? '';
        $this->clima_lat = $args['clima_lat'] ?? null;
        $this->clima_lon = $args['clima_lon'] ?? null;
        $this->clima_resumen = $args['clima_resumen'] ?? '';
    }

    public function getTipo(): ?TipoRestriccion
    {
        return $this->tipo_id ? TipoRestriccion::find((int)$this->tipo_id) : null;
    }

    /** @return array<int, array<int, Restriccion>> actividad_id => [Restriccion, …] */
    public static function activasPorProyecto(int $proyectoId): array
    {
        $id = (int)$proyectoId;
        $rows = self::consultarSQL(
            "SELECT r.* FROM restricciones r
             JOIN actividades a ON a.id = r.actividad_id
             JOIN partidas p ON p.id = a.partida_id
             WHERE p.proyecto_id = $id AND r.estado = 'activa' AND r.subactividad_id IS NULL
             ORDER BY r.creado DESC"
        );
        $out = [];
        foreach ($rows as $r) $out[(int)$r->actividad_id][] = $r;
        return $out;
    }

    /** @return array<int, array<int, Restriccion>> subactividad_id => [Restriccion, …] */
    public static function activasSubactividadesPorProyecto(int $proyectoId): array
    {
        $id = (int)$proyectoId;
        try {
            $rows = self::consultarSQL(
                "SELECT r.* FROM restricciones r
                 JOIN subactividades s ON s.id = r.subactividad_id
                 JOIN actividades a ON a.id = s.actividad_id
                 JOIN partidas p ON p.id = a.partida_id
                 WHERE p.proyecto_id = $id AND r.estado = 'activa'
                 ORDER BY r.creado DESC"
            );
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) $out[(int)$r->subactividad_id][] = $r;
        return $out;
    }

    public function getSubactividad(): ?Subactividad
    {
        return $this->subactividad_id ? Subactividad::find((int)$this->subactividad_id) : null;
    }
}
