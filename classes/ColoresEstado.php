<?php

namespace Classes;

use Model\Proyecto;

/**
 * Paleta de estados de un proyecto: avance de actividades + semáforo de salud.
 * Si el proyecto no tiene configuración, se devuelven los colores de fábrica y el CSS
 * deja que el tema (claro/oscuro) siga mandando donde no haya un valor explícito.
 */
final class ColoresEstado
{
    public const AVANCE = ['completada', 'en_proceso', 'no_iniciada', 'restriccion'];
    public const SALUD = ['ok', 'aviso', 'critico'];
    /** Alias de presentación: Vplan usa completo/proceso/espera; atrasada comparte el rojo de restricción */
    public const ALIAS = ['completo' => 'completada', 'proceso' => 'en_proceso', 'espera' => 'no_iniciada', 'atrasada' => 'restriccion'];

    private const DEF_AVANCE = [
        'completada' => '#059669',
        'en_proceso' => '#d97706',
        'no_iniciada' => '#64748b',
        'restriccion' => '#dc2626',
    ];
    private const DEF_SALUD = ['ok' => '#059669', 'aviso' => '#d97706', 'critico' => '#dc2626'];

    /** Convierte una clave de presentación (Vplan, atrasada…) a la clave canónica */
    public static function clave(string $clave): string
    {
        return self::ALIAS[$clave] ?? $clave;
    }

    /** Configuración guardada en el proyecto, solo con colores válidos y las claves conocidas */
    public static function datos(?Proyecto $proyecto): array
    {
        if (!$proyecto) return [];
        $raw = $proyecto->tema_estados_json ?? null;
        if (!is_string($raw) || trim($raw) === '') return [];
        $d = json_decode($raw, true);
        return is_array($d) ? self::normalizar($d) : [];
    }

    /**
     * Sanea la entrada de Ajustes: acepta {avance:{...}, salud:{...}} y también las claves planas.
     * Los colores vacíos o inválidos se descartan (vuelven al tema).
     */
    public static function normalizar(array $entrada): array
    {
        $out = [];
        foreach (['avance' => self::AVANCE, 'salud' => self::SALUD] as $grupo => $claves) {
            $vals = $entrada[$grupo] ?? [];
            if (!is_array($vals)) $vals = [];
            foreach ($claves as $k) {
                $hex = Color::normalizar($vals[$k] ?? ($entrada[$k] ?? null));
                if ($hex !== null) $out[$grupo][$k] = $hex;
            }
        }
        return $out;
    }

    /** Paleta de avance resuelta (configuración + defaults) */
    public static function avance(?Proyecto $proyecto = null): array
    {
        return array_merge(self::DEF_AVANCE, self::datos($proyecto)['avance'] ?? []);
    }

    /** Paleta de salud resuelta (configuración + defaults) */
    public static function salud(?Proyecto $proyecto = null): array
    {
        return array_merge(self::DEF_SALUD, self::datos($proyecto)['salud'] ?? []);
    }

    public static function colorAvance(string $clave, ?Proyecto $proyecto = null): string
    {
        $clave = self::clave($clave);
        return self::avance($proyecto)[$clave] ?? self::DEF_AVANCE['no_iniciada'];
    }

    public static function tintaAvance(string $clave, ?Proyecto $proyecto = null): string
    {
        return Color::tinta(self::colorAvance($clave, $proyecto));
    }

    public static function colorSalud(string $nivel, ?Proyecto $proyecto = null): string
    {
        return self::salud($proyecto)[$nivel] ?? self::DEF_SALUD['ok'];
    }

    public static function tintaSalud(string $nivel, ?Proyecto $proyecto = null): string
    {
        return Color::tinta(self::colorSalud($nivel, $proyecto));
    }

    /** ¿El proyecto tiene al menos un color personalizado? */
    public static function configurado(?Proyecto $proyecto): bool
    {
        return (bool)self::datos($proyecto);
    }

    /** ¿Hay una paleta de avance? (Vplan solo debe ignorar la simbología si hay colores de avance) */
    public static function configuradoAvance(?Proyecto $proyecto): bool
    {
        return !empty(self::datos($proyecto)['avance']);
    }

    /** Variables CSS con los valores explícitos; lo que no esté definido cae al tema en el SCSS */
    public static function css(?Proyecto $proyecto): string
    {
        $d = self::datos($proyecto);
        if (!$d) return '';
        $light = ':root{';
        $dark = ':root[data-theme="dark"]{';
        $var = function (string $nombre, string $hex) use (&$light, &$dark): void {
            $light .= $nombre . ':' . $hex . ';' . $nombre . '-tinta:' . Color::tinta($hex) . ';' . $nombre . '-ink:' . Color::ink($hex, '#ffffff') . ';';
            $dark .= $nombre . '-ink:' . Color::ink($hex, '#0f172a') . ';';
        };
        foreach ($d['avance'] ?? [] as $k => $hex) {
            $var('--estado-' . str_replace('_', '-', $k), $hex);
        }
        if (!empty($d['avance']['restriccion'])) {
            $hex = $d['avance']['restriccion'];
            $var('--estado-atrasada', $hex);
            $light .= '--estado-restriccion-borde:' . (Color::oscurecer($hex) ?? $hex) . ';';
        }
        foreach ($d['salud'] ?? [] as $k => $hex) {
            $var('--salud-' . $k, $hex);
        }
        return $light . '}' . ($dark !== ':root[data-theme="dark"]{' ? $dark . '}' : '');
    }
}
