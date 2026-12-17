<?php

namespace Model;

class Submittal extends ActiveRecord
{
    protected static $tabla = 'submittals';
    protected static $columnasDB = ['id', 'proyecto_id', 'msr_id', 'fecha', 'numero_trabajo', 'departamento', 'para', 'numero_submittal', 'especialidad', 'estatus', 'fecha_respuesta'];

    public $id;
    public $proyecto_id;
    public $msr_id;
    public $fecha;
    public $numero_trabajo;
    public $departamento;
    public $para;
    public $numero_submittal;
    public $especialidad;
    public $estatus;
    public $fecha_respuesta;

    public const ESTATUS = ['enviado' => 'En revisión', 'rechazado' => 'Resubmitar', 'aprobado' => 'Aprobado', 'aprobado_an' => 'A/AN'];
    /** Status equivalente en el MSR */
    public const STATUS_MSR = ['enviado' => 'P', 'rechazado' => 'RA', 'aprobado' => 'A', 'aprobado_an' => 'AN'];

    public static function esAprobado(?string $estatus): bool
    {
        return in_array($estatus, ['aprobado', 'aprobado_an'], true);
    }

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->proyecto_id = $args['proyecto_id'] ?? null;
        $this->msr_id = $args['msr_id'] ?? null;
        $this->fecha = $args['fecha'] ?? date('Y-m-d');
        $this->numero_trabajo = $args['numero_trabajo'] ?? '';
        $this->departamento = $args['departamento'] ?? '';
        $this->para = $args['para'] ?? '';
        $this->numero_submittal = $args['numero_submittal'] ?? '';
        $this->especialidad = $args['especialidad'] ?? '';
        $this->estatus = $args['estatus'] ?? 'enviado';
        $this->fecha_respuesta = $args['fecha_respuesta'] ?? null;
    }

    public function validar(): array
    {
        self::$alertas = [];
        if (!trim($this->numero_submittal)) {
            self::setAlertaCampo('numero_submittal', 'El número de submittal es obligatorio');
        }
        if (!$this->fecha || !\DateTime::createFromFormat('Y-m-d', $this->fecha)) {
            self::setAlertaCampo('fecha', 'La fecha no es válida');
        }
        return self::$alertas;
    }

    /**
     * Pasa el estatus del submittal a sus renglones del MSR: status equivalente, y AnswerDate
     * al aprobar (se limpia si deja de estar aprobado).
     */
    public function sincronizarMsr(?string $estatusAnterior = null): void
    {
        $db = self::$db;
        $sid = (int)$this->id;
        $st = self::STATUS_MSR[$this->estatus] ?? 'P';
        $items = "UPDATE msr_items SET status = '$st'";
        if (self::esAprobado($this->estatus)) {
            if (!self::esAprobado($estatusAnterior)) {
                $this->fecha_respuesta = date('Y-m-d');
                $db->query("UPDATE submittals SET fecha_respuesta = CURDATE() WHERE id = $sid");
                $items .= ", fecha_respuesta = CURDATE()";
            } elseif ($this->fecha_respuesta) {
                $items .= ", fecha_respuesta = COALESCE(fecha_respuesta, '" . $db->escape_string($this->fecha_respuesta) . "')";
            } else {
                $this->fecha_respuesta = date('Y-m-d');
                $db->query("UPDATE submittals SET fecha_respuesta = CURDATE() WHERE id = $sid");
                $items .= ", fecha_respuesta = COALESCE(fecha_respuesta, CURDATE())";
            }
        } elseif (self::esAprobado($estatusAnterior)) {
            $this->fecha_respuesta = null;
            $db->query("UPDATE submittals SET fecha_respuesta = NULL WHERE id = $sid");
            $items .= ", fecha_respuesta = NULL";
        }
        $db->query("$items WHERE " . $this->condicionRenglones());
    }

    /** Renglones del paquete y los renglones sueltos (sin submittal) de sus mismos materiales: comparten status y fechas del submittal */
    private function condicionRenglones(): string
    {
        $sid = (int)$this->id;
        return "(submittal_id = $sid OR (submittal_id IS NULL AND proyecto_id = " . (int)$this->proyecto_id
            . " AND material_id IN (SELECT material_id FROM submittal_materiales WHERE submittal_id = $sid)))";
    }

    /** Fecha del submittal y de respuesta → renglones del MSR (Real Submittal Date y AnswerDate) */
    public function sincronizarFechas(): void
    {
        $f = self::$db->escape_string($this->fecha);
        $r = $this->fecha_respuesta ? "'" . self::$db->escape_string($this->fecha_respuesta) . "'" : 'NULL';
        self::$db->query("UPDATE msr_items SET fecha_envio_real = '$f', fecha_respuesta = $r WHERE " . $this->condicionRenglones());
    }

    public static function deProyecto(int $proyectoId): array
    {
        return self::consultarSQL("SELECT * FROM submittals WHERE proyecto_id = $proyectoId ORDER BY numero_submittal ASC, id ASC");   // alfabético por número de submittal
    }

    public static function buscarPorNumero(int $proyectoId, string $numero): ?self
    {
        $n = self::$db->escape_string($numero);
        $res = self::consultarSQL("SELECT * FROM submittals WHERE proyecto_id = $proyectoId AND numero_submittal = '$n' LIMIT 1");
        return $res[0] ?? null;
    }

    public static function vincular(int $submittalId, int $materialId): void
    {
        self::$db->query("INSERT IGNORE INTO submittal_materiales (submittal_id, material_id) VALUES ($submittalId, $materialId)");
    }

    /** [submittal_id => cantidad de materiales] */
    public static function conteos(int $proyectoId): array
    {
        $res = self::$db->query("SELECT sm.submittal_id, COUNT(*) n FROM submittal_materiales sm JOIN submittals s ON s.id = sm.submittal_id WHERE s.proyecto_id = $proyectoId GROUP BY sm.submittal_id");
        $out = [];
        while ($r = $res->fetch_assoc()) $out[(int)$r['submittal_id']] = (int)$r['n'];
        return $out;
    }

    /** @return Material[] */
    public function materiales(): array
    {
        return Material::consultarSQL(
            "SELECT m.* FROM materiales m JOIN submittal_materiales sm ON sm.material_id = m.id
             WHERE sm.submittal_id = " . (int)$this->id . " ORDER BY m.nombre ASC"
        );
    }

    /** Ids de materiales del paquete */
    public function idsMateriales(): array
    {
        return array_map(fn($m) => (int)$m->id, $this->materiales());
    }

    /**
     * Láminas del Editor (/graficos) adjuntas al paquete, con el nombre del gráfico y su categoría.
     * @return GraficoLamina[]
     */
    public function laminas(): array
    {
        try {
            return GraficoLamina::consultarSQL(
                "SELECT l.*, g.nombre AS grafico_nombre, g.categoria_id, g.ancho AS grafico_ancho, g.alto AS grafico_alto,
                        c.nombre AS categoria_nombre
                 FROM submittal_laminas sl
                 JOIN editor_laminas l ON l.id = sl.lamina_id
                 JOIN editor_graficos g ON g.id = l.grafico_id
                 LEFT JOIN editor_categorias c ON c.id = g.categoria_id
                 WHERE sl.submittal_id = " . (int)$this->id . "
                 ORDER BY g.nombre ASC, l.orden ASC, l.id ASC"
            );
        } catch (\Throwable $e) {   // migración pendiente
            return [];
        }
    }

    /** Ids de láminas adjuntas al paquete */
    public function idsLaminas(): array
    {
        return array_map(fn($l) => (int)$l->id, $this->laminas());
    }

    /** Reemplaza las láminas adjuntas (solo del proyecto y de gráficos, no simbologías) */
    public function sincronizarLaminas(array $ids): void
    {
        try {
            $db = self::$db;
            $sid = (int)$this->id;
            $pid = (int)$this->proyecto_id;
            $n0 = (int)($db->query("SELECT COUNT(*) FROM submittal_laminas WHERE submittal_id = $sid")->fetch_row()[0] ?? 0);
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
            if ($ids) {
                $res = $db->query("SELECT l.id FROM editor_laminas l JOIN editor_graficos g ON g.id = l.grafico_id
                                   WHERE g.proyecto_id = $pid AND g.tipo = 'grafico' AND l.id IN (" . implode(',', $ids) . ")");
                $ids = [];
                while ($r = $res->fetch_assoc()) $ids[] = (int)$r['id'];
            }
            $db->query("DELETE FROM submittal_laminas WHERE submittal_id = $sid");
            $orden = 0;
            foreach ($ids as $lid) {
                $db->query("INSERT INTO submittal_laminas (submittal_id, lamina_id, orden) VALUES ($sid, $lid, " . (++$orden) . ")");
            }
            $n1 = count($ids);
            if ($n1 !== $n0) {
                $etq = trim((string)($this->numero_submittal ?? '')) ?: ('#' . $sid);
                \Classes\HistorialCambios::registrar($pid, 'submittals', 'modificado',
                    "Láminas del submittal $etq: $n0 → $n1", ['laminas' => $n0], ['laminas' => $n1],
                    ['submittal', $sid, $etq]);
            }
        } catch (\Throwable $e) {   // migración pendiente
        }
    }

    /**
     * Reemplaza los materiales del paquete (solo del mismo proyecto) y mantiene el MSR:
     * agrega renglones nuevos y quita los de materiales retirados, sin tocar lo ya capturado.
     */
    public function sincronizarMateriales(array $ids): void
    {
        $db = self::$db;
        $sid = (int)$this->id;
        $pid = (int)$this->proyecto_id;
        $n0 = (int)($db->query("SELECT COUNT(*) FROM submittal_materiales WHERE submittal_id = $sid")->fetch_row()[0] ?? 0);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids) {
            $lista = implode(',', $ids);
            $res = $db->query("SELECT id FROM materiales WHERE proyecto_id = $pid AND id IN ($lista)");
            $ids = [];
            while ($r = $res->fetch_assoc()) $ids[] = (int)$r['id'];
        }
        // Los renglones viven en el MSR del paquete; sin MSR no hay renglones
        $msr = $this->msr_id ? (int)$this->msr_id : null;
        if ($msr) {
            $db->query("UPDATE msr_items SET msr_id = $msr WHERE submittal_id = $sid");
        } else {
            $db->query("DELETE FROM msr_items WHERE submittal_id = $sid");
        }
        // Al quitar un material del paquete, si estaba en una partida se conserva como renglón manual
        $filtro = $ids ? ' AND material_id NOT IN (' . implode(',', $ids) . ')' : '';
        if ($msr) {
            $db->query("UPDATE msr_items SET submittal_id = NULL WHERE submittal_id = $sid$filtro AND seccion <> ''");
        }
        $db->query("DELETE FROM submittal_materiales WHERE submittal_id = $sid$filtro");
        $db->query("DELETE FROM msr_items WHERE submittal_id = $sid$filtro");
        $orden = (int)($db->query("SELECT COALESCE(MAX(orden),0) FROM msr_items WHERE proyecto_id = $pid")->fetch_row()[0]);
        $st = self::STATUS_MSR[$this->estatus] ?? 'P';
        $resp = $this->fecha_respuesta ? "'" . $db->escape_string($this->fecha_respuesta) . "'" : 'NULL';
        foreach ($ids as $mid) {
            $db->query("INSERT IGNORE INTO submittal_materiales (submittal_id, material_id) VALUES ($sid, $mid)");
            if (!$msr) continue;
            $ya = $db->query("SELECT id FROM msr_items WHERE submittal_id = $sid AND material_id = $mid LIMIT 1");
            if ($ya && ($fila = $ya->fetch_row())) {
                // Ya existe el renglón del submittal (por ejemplo, se movió de MSR): se fusiona cualquier copia manual
                $fid = (int)$fila[0];
                $db->query("UPDATE msr_items SET msr_id = $msr WHERE id = $fid");
                MsrItem::consolidar($msr, $mid);
                // Si quedó sin partida, hereda la del mismo material o la de los demás renglones del submittal
                $sec = MsrItem::seccionSugerida($msr, $mid, $sid, $fid);
                if ($sec !== '') $db->query("UPDATE msr_items SET seccion = '" . $db->escape_string($sec) . "' WHERE id = $fid AND seccion = ''");
                continue;
            }
            // Si el material ya estaba en una partida como renglón manual, se convierte en el renglón del submittal
            $manual = MsrItem::consolidarManual($msr, $mid);
            if ($manual) {
                $db->query("UPDATE msr_items SET submittal_id = $sid, msr_id = $msr, status = '$st', fecha_respuesta = $resp WHERE id = $manual");
                $sec = MsrItem::seccionSugerida($msr, $mid, $sid, $manual);
                if ($sec !== '') $db->query("UPDATE msr_items SET seccion = '" . $db->escape_string($sec) . "' WHERE id = $manual AND seccion = ''");
                continue;
            }
            $sec = MsrItem::seccionSugerida($msr, $mid, $sid);
            $secSql = $db->escape_string($sec);
            $db->query("INSERT IGNORE INTO msr_items (proyecto_id, msr_id, submittal_id, material_id, seccion, orden) VALUES ($pid, $msr, $sid, $mid, '$secSql', " . (++$orden) . ")");
            if ($db->affected_rows > 0) {
                $nuevo = (int)$db->insert_id;
                MsrItem::heredarDeOtroMsr($nuevo);
                // El status y la respuesta son del submittal
                $db->query("UPDATE msr_items SET status = '$st', fecha_respuesta = $resp WHERE id = $nuevo");
            }
        }
        self::$db->query("UPDATE msr_items i JOIN materiales m ON m.id = i.material_id SET i.fecha_compra_prog = m.fecha_compra_prog, i.fecha_compra_real = m.fecha_compra_real, i.fecha_entrega_prog = m.fecha_entrega_prog, i.fecha_entrega_real = m.fecha_entrega_real, i.proveedor = m.proveedor WHERE i.submittal_id = $sid");
        self::$db->query("UPDATE msr_items SET fecha_envio_real = '" . self::$db->escape_string($this->fecha) . "' WHERE submittal_id = $sid");
        if ($this->fecha_respuesta) self::$db->query("UPDATE msr_items SET fecha_respuesta = '" . self::$db->escape_string($this->fecha_respuesta) . "' WHERE submittal_id = $sid AND fecha_respuesta IS NULL");
        // Los materiales se agregan/quitan en bloque: se anota un solo cambio (sin reversión automática)
        $n1 = count($ids);
        if ($n1 !== $n0) {
            $etq = trim((string)($this->numero_submittal ?? '')) ?: ('#' . $sid);
            \Classes\HistorialCambios::registrar($pid, 'submittals', 'modificado',
                "Materiales del submittal $etq: $n0 → $n1 renglón(es)", ['materiales' => $n0], ['materiales' => $n1],
                ['submittal', $sid, $etq]);
        }
    }
}
