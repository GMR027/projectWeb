<?php

namespace Model;

/**
 * Plano adicional de una lámina: lo muestra un bloque «plano» con `config.plano_id`. El principal sigue en `vplan_laminas`.
 * Tiene los mismos campos de plano y marcas que la lámina, así `VplanPlano`, `VplanRestricciones::marcasDinamicas()` y el
 * guardado del dibujo sirven para los dos.
 */
class VplanPlanoAdicional extends ActiveRecord
{
    protected static $tabla = 'vplan_planos';
    protected static $columnasDB = ['id', 'lamina_id', 'plano', 'marcas_json', 'marcas_png', 'marcas_estados_hash'];

    public $id, $lamina_id, $plano, $marcas_json, $marcas_png, $marcas_estados_hash;
    /** De la lámina (solo lectura) */
    public $proyecto_id;
    // Con su propio SQL
    public $version_marcas, $sin_bloque, $creado;

    /** Máximo de planos adicionales en una lámina */
    public const MAX = 11;

    private const SELECT = 'SELECT p.*, l.proyecto_id FROM vplan_planos p JOIN vplan_laminas l ON l.id = p.lamina_id';

    public function __construct($args = [])
    {
        foreach (static::$columnasDB as $c) $this->$c = $args[$c] ?? null;
        $this->proyecto_id = $args['proyecto_id'] ?? null;
    }

    private static ?bool $disponible = null;

    /** ¿Está aplicada `migracion_vplan_planos_revisiones.sql`? Sin ella la lámina tiene un solo plano y no hay revisiones */
    public static function disponible(): bool
    {
        if (self::$disponible !== null) return self::$disponible;
        try {
            $r = self::$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('vplan_planos','vplan_revisiones')");
            return self::$disponible = VplanLamina::conSeguridad() && (int)$r->fetch_row()[0] === 2;
        } catch (\Throwable $e) {
            return self::$disponible = false;
        }
    }

    public static function find($id)
    {
        return self::disponible() ? (self::consultarSQL(self::SELECT . ' WHERE p.id = ' . (int)$id)[0] ?? null) : null;
    }

    /** @return self[] por id */
    public static function deLamina(int $laminaId): array
    {
        $out = [];
        if (self::disponible()) foreach (self::consultarSQL(self::SELECT . " WHERE p.lamina_id = $laminaId ORDER BY p.id") as $p) $out[(int)$p->id] = $p;
        return $out;
    }

    /** @return self[] de todas las láminas del proyecto, también las de la papelera (siguen ocupando espacio) */
    public static function deProyecto(int $proyectoId): array
    {
        return self::disponible() ? self::consultarSQL(self::SELECT . " WHERE l.proyecto_id = $proyectoId ORDER BY p.lamina_id, p.id") : [];
    }

    public static function crearEn(VplanLamina $l): ?self
    {
        if (!self::disponible()) return null;
        $p = new self(['lamina_id' => (int)$l->id, 'proyecto_id' => (int)$l->proyecto_id]);
        $p->id = $p->guardar()['id'] ?? null;
        return $p->id ? $p : null;
    }

    /** Igual que `VplanLamina::reservarVersion()`: compara y aumenta en una sola sentencia; null = otra sesión guardó antes */
    public function reservarVersion(string $cual, string $vista, bool $forzar = false): ?int
    {
        $cond = $forzar || $vista === '' ? '' : ' AND version_marcas = ' . (int)$vista;
        self::$db->query('UPDATE vplan_planos SET version_marcas = LAST_INSERT_ID(version_marcas + 1) WHERE id = ' . (int)$this->id . $cond);
        if (self::$db->affected_rows < 1) return null;
        return $this->version_marcas = (int)self::$db->insert_id;
    }

    /** Anota qué planos se quedaron sin bloque (se borran días después: «Deshacer» puede devolver el bloque) */
    public static function anotarSueltos(VplanLamina $l): void
    {
        if (!self::disponible()) return;
        $ids = [0];
        foreach (VplanBloque::deLamina((int)$l->id) as $b) if ($b->tipo === 'plano' && !empty($b->config()['plano_id'])) $ids[] = (int)$b->config()['plano_id'];
        $en = implode(',', $ids);
        self::$db->query("UPDATE vplan_planos SET sin_bloque = IF(id IN ($en), NULL, COALESCE(sin_bloque, NOW())) WHERE lamina_id = " . (int)$l->id);
    }

    /** Nombre para menús: el del bloque o «Plano 2», «Plano 3»… en el orden de los bloques. @return array<int,string> */
    public static function nombres(array $bloques): array
    {
        $out = [];
        $n = 1;
        foreach ($bloques as $b) {
            if ($b->tipo !== 'plano' || empty($b->config()['plano_id'])) continue;
            $n++;
            $out[(int)$b->config()['plano_id']] = trim((string)($b->config()['nombre'] ?? '')) ?: "Plano $n";
        }
        return $out;
    }

    /** Nombres de archivo que usa */
    public function archivos(): array
    {
        return array_filter(array_merge([$this->plano, $this->marcas_png], Grafico::imagenesDe($this->marcas_json)));
    }
}
