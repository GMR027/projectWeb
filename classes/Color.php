<?php

namespace Classes;

/**
 * Utilidades de color compartidas por el tema, los estados y las exportaciones.
 * Todo lo que entra se normaliza a #rrggbb (el alfa se descarta: los colores de la app son sólidos).
 */
final class Color
{
    /** #rgb, #rrggbb o #rrggbbaa (con o sin #) => #rrggbb; null si no es un color válido */
    public static function normalizar(?string $hex): ?string
    {
        $hex = trim((string)$hex);
        if (!preg_match('/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $hex, $m)) return null;
        $h = strtolower($m[1]);
        if (strlen($h) === 3) $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        if (strlen($h) === 8) $h = substr($h, 0, 6);
        return '#' . $h;
    }

    /** @return int[]|null [r, g, b] */
    public static function rgb(?string $hex): ?array
    {
        $h = self::normalizar($hex);
        if ($h === null) return null;
        return [(int)hexdec(substr($h, 1, 2)), (int)hexdec(substr($h, 3, 2)), (int)hexdec(substr($h, 5, 2))];
    }

    /** Texto negro o blanco, el que tenga mejor contraste WCAG sobre $hex */
    public static function tinta(?string $hex): string
    {
        $rgb = self::rgb($hex);
        if ($rgb === null) return '#000000';
        return self::contraste($rgb, [0, 0, 0]) >= self::contraste($rgb, [255, 255, 255]) ? '#000000' : '#ffffff';
    }

    /**
     * Color de texto legible sobre una superficie ($fondo): oscurece o aclara el color
     * hasta alcanzar 4.5:1. Para textos y badges sobre fondo blanco/oscuro (no para texto
     * encima de un relleno sólido, que usa tinta()).
     */
    public static function ink(?string $hex, string $fondo = '#ffffff'): string
    {
        $c = self::rgb($hex);
        $f = self::rgb($fondo) ?? [255, 255, 255];
        if ($c === null) return '#000000';
        if (self::contraste($c, $f) >= 4.5) return self::hex($c);
        $hacia = self::luminancia($f) > 0.35 ? 0 : 255;
        for ($i = 0; $i < 16 && self::contraste($c, $f) < 4.5; $i++) {
            $c = array_map(fn(int $v): int => (int)round($v + ($hacia - $v) * 0.12), $c);
        }
        return self::hex($c);
    }

    /** @param int[] $rgb */
    public static function hex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', max(0, min(255, $rgb[0])), max(0, min(255, $rgb[1])), max(0, min(255, $rgb[2])));
    }

    /** @param int[] $rgb */
    private static function luminancia(array $rgb): float
    {
        $canal = function (int $v): float {
            $v /= 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $canal($rgb[0]) + 0.7152 * $canal($rgb[1]) + 0.0722 * $canal($rgb[2]);
    }

    /** @param int[] $a @param int[] $b */
    private static function contraste(array $a, array $b): float
    {
        $la = self::luminancia($a);
        $lb = self::luminancia($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** Versión más oscura de un color (factor 0 = igual, 0.5 = mitad de brillo) */
    public static function oscurecer(?string $hex, float $factor = 0.72): ?string
    {
        $rgb = self::rgb($hex);
        if ($rgb === null) return null;
        $factor = max(0, min(1, $factor));
        return sprintf('#%02x%02x%02x', ...array_map(fn(int $v): int => (int)round($v * $factor), $rgb));
    }

    /** Mezcla dos colores: $k = 0 devuelve $a, 1 devuelve $b */
    public static function mezclar(?string $a, ?string $b, float $k = 0.5): ?string
    {
        $ca = self::rgb($a);
        $cb = self::rgb($b);
        if ($ca === null || $cb === null) return null;
        $k = max(0, min(1, $k));
        return sprintf('#%02x%02x%02x', ...array_map(fn(int $i): int => (int)round($ca[$i] * (1 - $k) + $cb[$i] * $k), [0, 1, 2]));
    }
}
