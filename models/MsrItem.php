<?php

namespace Model;

class MsrItem extends ActiveRecord
{
    protected static $tabla = 'msr_items';
    protected static $columnasDB = ['id', 'proyecto_id', 'msr_id', 'submittal_id', 'material_id', 'seccion', 'fecha_envio_requerida', 'no_submittal_contratista', 'fecha_envio_real', 'fecha_respuesta', 'status', 'fecha_compra_prog', 'fecha_instalacion_prog', 'fecha_compra_real', 'fecha_entrega_prog', 'fecha_entrega_real', 'proveedor', 'observaciones', 'extras_json', 'orden'];

    /** Campos editables en línea y su tipo */
    public const EDITABLES = [
        'seccion' => 'texto', 'no_submittal_contratista' => 'texto', 'proveedor' => 'texto', 'observaciones' => 'texto',
        'fecha_envio_requerida' => 'fecha', 'fecha_envio_real' => 'fecha', 'fecha_respuesta' => 'fecha',
        'fecha_compra_prog' => 'fecha', 'fecha_instalacion_prog' => 'fecha', 'fecha_compra_real' => 'fecha',
        'fecha_entrega_prog' => 'fecha', 'fecha_entrega_real' => 'fecha',
    ];
    /** Ciclo del toggle de status */
    public const STATUS_CICLO = ['P' => 'A', 'A' => 'AN', 'AN' => 'RA', 'RA' => 'P'];
    /** Campos que se copian al fusionar una copia en otra (si el destino los tiene vacíos) */
    private const FUSION_CAMPOS = ['seccion', 'no_submittal_contratista', 'fecha_envio_requerida', 'fecha_instalacion_prog',
        'fecha_compra_prog', 'fecha_compra_real', 'fecha_entrega_prog', 'fecha_entrega_real', 'proveedor', 'observaciones'];

    public $id, $proyecto_id, $msr_id, $submittal_id, $material_id, $seccion, $fecha_envio_requerida, $no_submittal_contratista,
        $fecha_envio_real, $fecha_respuesta, $status, $fecha_compra_prog, $fecha_instalacion_prog, $fecha_compra_real,
        $fecha_entrega_prog, $fecha_entrega_real, $proveedor, $observaciones, $extras_json, $orden;
    // Datos de unión (solo lectura)
    public $mat_nombre, $mat_referencia, $mat_imagen, $sub_numero;

    public function __construct($args = [])
    {
        foreach (static::$columnasDB as $c) {
            $this->$c = $args[$c] ?? null;
        }
        $this->status = $args['status'] ?? 'P';
        foreach (['seccion', 'no_submittal_contratista', 'proveedor', 'observaciones'] as $c) $this->$c = $args[$c] ?? '';
        $this->orden = $args['orden'] ?? 0;
    }

    public static function getDB(): \mysqli
    {
        return self::$db;
    }

    /** Valor de una columna de texto libre del usuario (txt_N) */
    public function extra(string $k): string
    {
        $d = json_decode((string)$this->extras_json, true);
        return is_array($d) ? (string)($d[$k] ?? '') : '';
    }

    public function fijarExtra(string $k, string $v): void
    {
        $d = json_decode((string)$this->extras_json, true);
        $d = is_array($d) ? $d : [];
        if ($v === '') unset($d[$k]); else $d[$k] = $v;
        $this->extras_json = $d ? json_encode($d, JSON_UNESCAPED_UNICODE) : null;
    }

    /** Renglones del MSR con datos del material y del paquete */
    public static function deProyecto(int $proyectoId, ?int $msrId = null): array
    {
        $filtro = $msrId !== null ? " AND i.msr_id = $msrId" : '';
        return self::consultarSQL(
            "SELECT i.*, m.nombre AS mat_nombre, m.referencia AS mat_referencia, m.imagen AS mat_imagen, s.numero_submittal AS sub_numero
             FROM msr_items i
             JOIN materiales m ON m.id = i.material_id
             LEFT JOIN submittals s ON s.id = i.submittal_id
             WHERE i.proyecto_id = $proyectoId$filtro ORDER BY i.orden ASC, i.id ASC"
        );
    }

    /** Días entre la compra programada y la entrega programada (Delivery Time Schedule) */
    public function diasEntrega(): ?int
    {
        if (!$this->fecha_compra_prog || !$this->fecha_entrega_prog) return null;
        return (int)(new \DateTime($this->fecha_compra_prog))->diff(new \DateTime($this->fecha_entrega_prog))->format('%r%a');
    }

    public function esCritico(int $umbral): bool
    {
        $d = $this->diasEntrega();
        return $d !== null && $d >= $umbral;
    }

    public function compraAtrasada(): bool
    {
        return $this->fecha_compra_prog && !$this->fecha_compra_real && $this->fecha_compra_prog < date('Y-m-d');
    }

    public function entregaAtrasada(): bool
    {
        return $this->fecha_entrega_prog && !$this->fecha_entrega_real && $this->fecha_entrega_prog < date('Y-m-d');
    }

    /**
     * Propaga el proveedor de un renglón del MSR al material y a todos sus renglones
     * (actualización bidireccional con el campo Proveedor del catálogo de materiales).
     */
    public static function sincronizarProveedorMaterial(int $itemId): void
    {
        $item = self::find($itemId);
        if (!$item) return;
        $mat = Material::find($item->material_id);
        if (!$mat) return;
        $mat->proveedor = mb_substr(trim((string)$item->proveedor), 0, 200);
        $mat->guardar();
        $mat->sincronizarMsr();
    }

    /**
     * Un renglón nuevo hereda lo ya capturado del mismo material en otro MSR del proyecto
     * (prefiere el que viene de un paquete de submittal y el que ya tiene status).
     * Con submittal, el status y las fechas de envío/respuesta los manda el submittal y no se copian.
     */
    public static function heredarDeOtroMsr(int $itemId): void
    {
        $db = self::$db;
        $n = self::find($itemId);
        if (!$n) return;
        $res = $db->query("SELECT * FROM msr_items WHERE material_id = " . (int)$n->material_id . " AND proyecto_id = " . (int)$n->proyecto_id
            . " AND id <> $itemId AND (msr_id <> " . (int)$n->msr_id . " OR msr_id IS NULL)"
            . " ORDER BY (submittal_id IS NOT NULL) DESC, (status <> 'P') DESC, id ASC LIMIT 1");
        $o = $res ? $res->fetch_assoc() : null;
        if (!$o) return;
        $campos = ['fecha_envio_requerida', 'no_submittal_contratista', 'fecha_instalacion_prog', 'proveedor', 'observaciones'];
        if (!$n->submittal_id) $campos = array_merge($campos, ['status', 'fecha_envio_real', 'fecha_respuesta']);
        $sets = [];
        foreach ($campos as $c) {
            $sets[] = "$c = " . ($o[$c] === null || $o[$c] === '' ? ($c === 'status' ? "'P'" : (in_array($c, ['proveedor', 'observaciones', 'no_submittal_contratista'], true) ? "''" : 'NULL')) : "'" . $db->escape_string($o[$c]) . "'");
        }
        $db->query("UPDATE msr_items SET " . implode(', ', $sets) . " WHERE id = $itemId");
    }

    /**
     * Partida sugerida para un renglón que quedó sin sección: primero la de otro renglón del
     * mismo material en el MSR; si no hay, la partida más usada por los demás renglones de su
     * submittal en el mismo MSR (por ejemplo, al agregar un material nuevo a un paquete ya agrupado).
     */
    public static function seccionSugerida(int $msrId, int $materialId, ?int $submittalId = null, int $excluirId = 0): string
    {
        $db = self::$db;
        $excluir = $excluirId > 0 ? " AND id <> $excluirId" : '';
        $res = $db->query("SELECT seccion FROM msr_items
            WHERE msr_id = $msrId AND material_id = $materialId AND seccion <> ''$excluir
            ORDER BY (submittal_id IS NULL) ASC, orden ASC, id ASC LIMIT 1");
        if ($res && ($r = $res->fetch_row())) return (string)$r[0];
        if ($submittalId) {
            $res = $db->query("SELECT seccion, COUNT(*) AS n, MIN(orden) AS primera FROM msr_items
                WHERE msr_id = $msrId AND submittal_id = $submittalId AND seccion <> ''$excluir
                GROUP BY seccion ORDER BY n DESC, primera ASC, seccion ASC LIMIT 1");
            if ($res && ($r = $res->fetch_row())) return (string)$r[0];
        }
        return '';
    }

    /** ¿El valor está vacío? (null o cadena vacía) */
    private static function vacio($v): bool
    {
        return $v === null || $v === '';
    }

    /**
     * Pasa los datos de $origen a $destino y elimina $origen. Solo fusiona renglones del mismo
     * MSR y material. Conserva los datos ya capturados en el destino; si el destino tiene
     * submittal, el status y las fechas del submittal no se pisan con los de una copia manual.
     */
    public static function fusionar(int $destinoId, int $origenId): void
    {
        if ($destinoId === $origenId) return;
        $destino = self::find($destinoId);
        $origen = self::find($origenId);
        if (!$destino || !$origen) return;
        if ((int)$destino->msr_id !== (int)$origen->msr_id || (int)$destino->material_id !== (int)$origen->material_id) return;

        $db = self::$db;
        $sets = [];
        foreach (self::FUSION_CAMPOS as $c) {
            if (self::vacio($destino->$c) && !self::vacio($origen->$c)) {
                $sets[] = "$c = '" . $db->escape_string((string)$origen->$c) . "'";
            }
        }
        // Columnas de texto libre: se conservan las del destino y se agregan las que falten
        $extrasDestino = json_decode((string)$destino->extras_json, true);
        $extrasOrigen = json_decode((string)$origen->extras_json, true);
        $extrasDestino = is_array($extrasDestino) ? $extrasDestino : [];
        $extrasOrigen = is_array($extrasOrigen) ? $extrasOrigen : [];
        if ($extrasOrigen && array_diff_key($extrasOrigen, $extrasDestino)) {
            $extras = $extrasDestino + $extrasOrigen;
            $sets[] = "extras_json = '" . $db->escape_string(json_encode($extras, JSON_UNESCAPED_UNICODE)) . "'";
        }
        // Un renglón manual puede heredar status y fechas de respuesta de otra copia; el de submittal manda
        if (!$destino->submittal_id) {
            if ($destino->status === 'P' && in_array($origen->status, ['A', 'AN', 'RA'], true)) {
                $sets[] = "status = '" . $db->escape_string($origen->status) . "'";
            }
            foreach (['fecha_envio_real', 'fecha_respuesta'] as $c) {
                if (self::vacio($destino->$c) && !self::vacio($origen->$c)) {
                    $sets[] = "$c = '" . $db->escape_string((string)$origen->$c) . "'";
                }
            }
        }
        if ($sets) $db->query("UPDATE msr_items SET " . implode(', ', $sets) . " WHERE id = $destinoId");
        $db->query("DELETE FROM msr_items WHERE id = $origenId");
    }

    /**
     * Deja un solo renglón manual por material en el MSR (sin tocar los renglones de submittal).
     * Prefiere el que ya tiene partida. Devuelve el id que queda o null si no hay manuales.
     */
    public static function consolidarManual(int $msrId, int $materialId): ?int
    {
        $db = self::$db;
        $res = $db->query("SELECT id FROM msr_items WHERE msr_id = $msrId AND material_id = $materialId
            AND submittal_id IS NULL ORDER BY (seccion <> '') DESC, orden ASC, id ASC");
        $ids = [];
        while ($r = $res->fetch_row()) $ids[] = (int)$r[0];
        if (!$ids) return null;
        $canonico = $ids[0];
        foreach (array_slice($ids, 1) as $id) self::fusionar($canonico, $id);
        return $canonico;
    }

    /**
     * Consolida las copias de un material en un MSR. Si hay renglones de submittal, uno de ellos
     * es el que queda y absorbe a los manuales; si solo hay manuales, queda uno. Devuelve el id.
     */
    public static function consolidar(int $msrId, int $materialId): ?int
    {
        $db = self::$db;
        $res = $db->query("SELECT id, submittal_id FROM msr_items WHERE msr_id = $msrId AND material_id = $materialId
            ORDER BY (submittal_id IS NOT NULL) DESC, (seccion <> '') DESC, orden ASC, id ASC");
        $filas = [];
        while ($r = $res->fetch_assoc()) $filas[] = $r;
        if (!$filas) return null;
        $canonico = (int)$filas[0]['id'];
        if ($filas[0]['submittal_id'] === null) return self::consolidarManual($msrId, $materialId);
        foreach (array_slice($filas, 1) as $f) {
            if ($f['submittal_id'] === null) self::fusionar($canonico, (int)$f['id']);
        }
        return $canonico;
    }
}
