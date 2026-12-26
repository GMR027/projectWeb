<?php

namespace Classes;

use Model\VplanLamina;
use Model\VplanPlanoAdicional;

/** Cambiar el plano de una lámina (el principal o uno adicional) sin perder lo dibujado: las marcas se pasan a la escala de la imagen nueva */
class VplanPlano
{
    /** Diferencia de proporción (ancho/alto) que se considera el mismo plano con otra resolución */
    private const TOLERANCIA = 0.02;

    private const MEDIDAS = ['w', 'h', 'rx', 'ry', 'size', 'isize', 'fontSize', 'strokeWidth', 'boxW', 'dx', 'dy', 'mat_tam'];
    private const LISTAS = ['points', 'colW', 'rowH'];

    public static function mismaProporcion(float $w0, float $h0, float $w1, float $h1): bool
    {
        if ($w0 <= 0 || $h0 <= 0 || $w1 <= 0 || $h1 <= 0) return true;
        $a = $w0 / $h0;
        return abs($w1 / $h1 - $a) / $a <= self::TOLERANCIA;
    }

    /**
     * Marcas (JSON) de un lienzo de w0×h0 pasadas a uno de w1×h1. La escala es la misma en los dos ejes para no deformar
     * círculos ni textos; si la proporción cambió, el dibujo se centra. La calibración (mm por píxel) se ajusta igual.
     */
    public static function escalar(string $json, float $w1, float $h1, float $w0 = 0, float $h0 = 0): ?string
    {
        $d = json_decode($json, true);
        if (!is_array($d) || $w1 <= 0 || $h1 <= 0) return null;
        $w0 = (float)($d['w'] ?? 0) ?: $w0;
        $h0 = (float)($d['h'] ?? 0) ?: $h0;
        if ($w0 <= 0 || $h0 <= 0) return null;
        $k = min($w1 / $w0, $h1 / $h0);
        $ox = ($w1 - $w0 * $k) / 2;
        $oy = ($h1 - $h0 * $k) / 2;
        $r = fn($v) => round((float)$v, 3);
        foreach ($d['shapes'] ?? [] as $i => $s) {
            if (!is_array($s)) continue;
            foreach (self::MEDIDAS as $c) if (isset($s[$c]) && is_numeric($s[$c])) $s[$c] = $r($s[$c] * $k);
            foreach (self::LISTAS as $c) if (isset($s[$c]) && is_array($s[$c])) $s[$c] = array_map(fn($v) => is_numeric($v) ? $r($v * $k) : $v, $s[$c]);
            $s['x'] = $r((float)($s['x'] ?? 0) * $k + $ox);
            $s['y'] = $r((float)($s['y'] ?? 0) * $k + $oy);
            $d['shapes'][$i] = $s;
        }
        foreach ($d['guides'] ?? [] as $i => $g) if (is_array($g) && isset($g['pos'])) $d['guides'][$i]['pos'] = $r($g['pos'] * $k + (($g['eje'] ?? '') === 'h' ? $oy : $ox));
        if (!empty($d['escala']['mmPorPx'])) $d['escala']['mmPorPx'] = $d['escala']['mmPorPx'] / $k;
        $d['w'] = $w1;
        $d['h'] = $h1;
        return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** ¿La imagen subida tiene otra proporción que el plano sobre el que se dibujó? (solo importa si hay marcas) */
    public static function cambiaProporcion(VplanLamina|VplanPlanoAdicional $l, string $ruta): bool
    {
        if (!$l->marcas_json) return false;
        [$w, $h] = VplanRestricciones::dimensiones($l);
        $g = @getimagesize($ruta);
        return $g && !self::mismaProporcion($w, $h, (float)$g[0], (float)$g[1]);
    }

    /** Pone el plano nuevo. La imagen compuesta se descarta: hay que volver a generarla en el navegador (`&auto=1`) */
    public static function poner(VplanLamina|VplanPlanoAdicional $l, string $archivo, bool $conservar = true): void
    {
        $sueltos = [$l->plano];
        if ($conservar && $l->marcas_json) {
            [$w0, $h0] = VplanRestricciones::dimensiones($l);
            $g = @getimagesize(Imagenes::CARPETA_VPLAN . '/' . basename($archivo));
            $l->marcas_json = $g ? (self::escalar($l->marcas_json, (float)$g[0], (float)$g[1], $w0, $h0) ?? $l->marcas_json) : $l->marcas_json;
        } elseif ($l->marcas_json) {
            $sueltos = array_merge($sueltos, \Model\Grafico::imagenesDe($l->marcas_json));
            $l->marcas_json = null;
        }
        self::sinCompuesta($l, $sueltos);
        $l->plano = $archivo;
    }

    /** Quita el plano y, con él, lo dibujado encima */
    public static function quitar(VplanLamina|VplanPlanoAdicional $l): void
    {
        self::sinCompuesta($l, array_merge([$l->plano], \Model\Grafico::imagenesDe($l->marcas_json)));
        $l->plano = null;
        $l->marcas_json = null;
    }

    private static function sinCompuesta(VplanLamina|VplanPlanoAdicional $l, array $sueltos): void
    {
        VplanArchivos::soltar((int)$l->proyecto_id, array_merge($sueltos, [$l->marcas_png]));
        $l->marcas_png = null;
        $l->marcas_estados_hash = null;
        if ($l->id) $l->reservarVersion('marcas', '', true);   // quien tenga abierto el editor debe enterarse
    }
}
