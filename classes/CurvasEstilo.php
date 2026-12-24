<?php

namespace Classes;

/**
 * Estilos visuales de las gráficas de Curvas (web y exportaciones).
 *
 * El estilo «clasico» reproduce la gráfica original: es el valor por defecto
 * de toda curva existente y de los proyectos sin configurar. Los demás estilos
 * son mejoras visuales opcionales que no cambian los datos ni los cálculos.
 */
class CurvasEstilo
{
    public const POR_DEFECTO = 'clasico';

    public const ESTILOS = [
        'clasico' => [
            'nombre' => 'Clásico',
            'descripcion' => 'El diseño original: colores sobrios, línea roja planeada y línea oscura real.',
            'icono' => 'fa-chart-simple',
        ],
        'ejecutivo' => [
            'nombre' => 'Ejecutivo',
            'descripcion' => 'Áreas degradadas, barras redondeadas y colores del tema del proyecto.',
            'icono' => 'fa-chart-area',
        ],
        'tecnico' => [
            'nombre' => 'Técnico',
            'descripcion' => 'Cuadrícula marcada, trazos rectos, valores visibles y cifras monoespaciadas.',
            'icono' => 'fa-ruler-combined',
        ],
        'alto-contraste' => [
            'nombre' => 'Alto contraste',
            'descripcion' => 'Trazos y puntos más gruesos con colores de máxima legibilidad.',
            'icono' => 'fa-eye',
        ],
        'compacto' => [
            'nombre' => 'Compacto',
            'descripcion' => 'Versión más ligera y pequeña, pensada para pantallas reducidas o resúmenes.',
            'icono' => 'fa-compress',
        ],
    ];

    /** Columnas de proyectos donde se guarda el estilo de las gráficas sin curva propia */
    public const CAMPOS_PROYECTO = ['curva_s_estilo', 'curva_maestra_estilo'];

    public static function norm($estilo): string
    {
        $estilo = (string)$estilo;
        return isset(self::ESTILOS[$estilo]) ? $estilo : self::POR_DEFECTO;
    }

    public static function nombre($estilo): string
    {
        $e = self::norm($estilo);
        return self::ESTILOS[$e]['nombre'];
    }

    /** Lista para selects: [clave => ['nombre' => ..., 'descripcion' => ..., 'icono' => ...]] */
    public static function listado(): array
    {
        return self::ESTILOS;
    }

    public static function deCurva($curva): string
    {
        return self::norm(is_object($curva) ? ($curva->estilo_grafica ?? self::POR_DEFECTO) : self::POR_DEFECTO);
    }

    public static function deProyecto($proyecto, string $campo): string
    {
        if (!in_array($campo, self::CAMPOS_PROYECTO, true)) return self::POR_DEFECTO;
        return self::norm(is_object($proyecto) ? ($proyecto->$campo ?? self::POR_DEFECTO) : self::POR_DEFECTO);
    }

    /** ¿Existe la columna en la base? (migración database/migracion_curvas_estilo.sql) */
    public static function columnaExiste(string $tabla, string $columna): bool
    {
        if (!in_array($tabla, ['curvas', 'proyectos'], true) || !in_array($columna, array_merge(['estilo_grafica'], self::CAMPOS_PROYECTO), true)) {
            return false;
        }
        $db = $GLOBALS['db'] ?? null;
        if (!is_object($db)) return false;
        try {
            $r = $db->query("SHOW COLUMNS FROM `$tabla` LIKE '" . $db->escape_string($columna) . "'");
        } catch (\Throwable $e) {
            return false;
        }
        return (bool)($r && $r->num_rows);
    }

    /** Guarda el estilo de una gráfica del proyecto (Curva S o gráfica maestra) */
    public static function guardarProyecto(int $proyectoId, string $campo, string $estilo): bool
    {
        if (!in_array($campo, self::CAMPOS_PROYECTO, true)) return false;
        if (!self::columnaExiste('proyectos', $campo)) return false;
        $estilo = self::norm($estilo);
        $db = $GLOBALS['db'] ?? null;
        if (!is_object($db)) return false;
        $e = $db->escape_string($estilo);
        return (bool)$db->query("UPDATE proyectos SET `$campo` = '$e' WHERE id = " . (int)$proyectoId . ' LIMIT 1');
    }

    /** Guarda el estilo de una curva concreta */
    public static function guardarCurva(int $curvaId, string $estilo): bool
    {
        if (!self::columnaExiste('curvas', 'estilo_grafica')) return false;
        $estilo = self::norm($estilo);
        $db = $GLOBALS['db'] ?? null;
        if (!is_object($db)) return false;
        $e = $db->escape_string($estilo);
        return (bool)$db->query("UPDATE curvas SET estilo_grafica = '$e' WHERE id = " . (int)$curvaId . ' LIMIT 1');
    }
}
