<?php

namespace Classes;

/**
 * Niveles de riesgo de lo que proponen las herramientas de IA. Cada acción es «simple» (se puede aceptar de golpe, sin confirmación),
 * «permiso» (siempre se acepta una por una y con confirmación) o «auto» (se aplica sola al terminar una ronda que pidió el administrador,
 * Classes\RondaIA; solo las de AUTOMATIZABLES y ninguna viene encendida). El administrador cambia el nivel por proyecto (tabla `ia_ajustes`);
 * sin configuración rigen los valores por defecto: lo que mueve fechas, relaciones o avance pide permiso.
 */
class RiesgoIA
{
    use AccesoDb;

    public const NIVELES = ['simple' => 'Simple', 'permiso' => 'Pide permiso', 'auto' => 'Automático'];

    /** acción => [descripción, nivel por defecto] */
    public const ACCIONES = [
        'nota' => ['Sin cambio de datos', 'simple'],
        'ajustar_fechas' => ['Cambia fechas', 'permiso'],
        'ajustar_duracion' => ['Cambia duración', 'permiso'],
        'aceptar_partida' => ['Cambia el programa', 'permiso'],
        'agregar_dia_no_habil' => ['Marca día no hábil', 'permiso'],
        'ajustar_progreso' => ['Cambia avance', 'permiso'],
        'agregar_dependencia' => ['Agrega una relación', 'permiso'],
        'quitar_dependencia' => ['Quita relación', 'permiso'],
        'resolver_restriccion' => ['Resuelve restricción', 'permiso'],
        'marcar_comprado' => ['Marca material comprado', 'permiso'],
        'sincronizar_instalacion' => ['Recalcula instalación del MSR', 'permiso'],
        'sincronizar_status' => ['Cambia estatus', 'simple'],
        'recalcular_partida' => ['Recalcula partida', 'simple'],
        'renombrar_actividad' => ['Renombra la actividad', 'simple'],
        'editar_descripcion' => ['Edita la descripción', 'simple'],
        'renombrar_material' => ['Renombra el material', 'simple'],
        'sincronizar_msr_material' => ['Actualiza fechas del MSR', 'simple'],
        'sincronizar_msr_submittal' => ['Actualiza estatus del MSR', 'simple'],
        'vincular_normativa' => ['Vincula normativa', 'simple'],
    ];

    /**
     * Las únicas que pueden ponerse en «Automático». Quedan fuera para siempre lo que mueve el programa (fechas, duración, avance, relaciones,
     * días no hábiles, partidas) y lo que afirma algo que pasó en obra (restricción resuelta, material comprado).
     */
    public const AUTOMATIZABLES = ['sincronizar_status', 'recalcular_partida', 'sincronizar_msr_material', 'sincronizar_msr_submittal', 'sincronizar_instalacion', 'vincular_normativa', 'renombrar_actividad', 'renombrar_material', 'editar_descripcion'];

    private static array $cache = [];

    /** Acciones que por su naturaleza nunca se aceptan por lote (se revisan en su propia pantalla) */
    public const SIN_LOTE = ['aceptar_partida'];

    public static function etiqueta(string $accion): string
    {
        return self::ACCIONES[$accion][0] ?? $accion;
    }

    /** Niveles elegidos por el administrador (solo los que difieren del defecto) */
    public static function personalizados(int $pid): array
    {
        $j = self::filas("SELECT riesgo_json FROM ia_ajustes WHERE proyecto_id = $pid")[0]['riesgo_json'] ?? null;
        $m = $j ? json_decode($j, true) : [];
        return is_array($m) ? array_filter($m, fn($n, $a) => isset(self::ACCIONES[$a], self::NIVELES[$n]) && self::permitido($a, $n), ARRAY_FILTER_USE_BOTH) : [];
    }

    /** ¿Esa acción admite ese nivel? Se comprueba al guardar y también al leer */
    public static function permitido(string $accion, string $nivel): bool
    {
        return $nivel !== 'auto' || in_array($accion, self::AUTOMATIZABLES, true);
    }

    /** Nivel efectivo de cada acción */
    public static function niveles(int $pid): array
    {
        $p = self::personalizados($pid);
        $out = [];
        foreach (self::ACCIONES as $a => [, $def]) $out[$a] = $p[$a] ?? $def;
        return $out;
    }

    public static function nivel(int $pid, string $accion): string
    {
        self::$cache[$pid] ??= self::niveles($pid);
        return self::$cache[$pid][$accion] ?? 'permiso';   // lo desconocido siempre pide permiso
    }

    /** Lo que dice la franja de confianza de las pantallas de IA: depende de si el administrador encendió algo en este proyecto */
    public static function lema(int $pid): string
    {
        $n = count(array_keys(self::niveles($pid), 'auto', true));
        return $n ? 'En este proyecto ' . ($n === 1 ? 'un tipo de cambio' : "$n tipos de cambio") . ' en «Automático» se aplica' . ($n === 1 ? '' : 'n') . ' al terminar una ronda; el resto espera tu clic.' : 'Nada se aplica solo.';
    }

    /** Cambia una sola acción y deja las demás como estaban */
    public static function fijar(int $pid, string $accion, string $nivel): bool
    {
        return isset(self::ACCIONES[$accion]) && self::guardar($pid, [$accion => $nivel] + self::niveles($pid));
    }

    /** Guarda los niveles recibidos ({accion: nivel}); lo que coincide con el defecto no se guarda. Un «auto» no permitido rechaza todo el envío */
    public static function guardar(int $pid, array $niveles): bool
    {
        foreach ($niveles as $a => $n) if (!is_string($n) || !self::permitido((string)$a, $n)) return false;
        $m = [];
        foreach (self::ACCIONES as $a => [, $def]) {
            $n = $niveles[$a] ?? $def;
            if (isset(self::NIVELES[$n]) && $n !== $def) $m[$a] = $n;
        }
        try {
            $j = $m ? "'" . self::esc(json_encode($m)) . "'" : 'NULL';
            self::db()->query("INSERT INTO ia_ajustes (proyecto_id, riesgo_json) VALUES ($pid, $j) ON DUPLICATE KEY UPDATE riesgo_json = $j");
            unset(self::$cache[$pid]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
