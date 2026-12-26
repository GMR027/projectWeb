<?php

namespace Classes;

use Model\Proyecto;
use Model\VplanLamina;
use Model\VplanPaquete;
use Model\VplanPlanoAdicional;
use Model\VplanTabla;

/**
 * Lo que la tabla de instalación de materiales toma de las marcas del plano: número (M-01, M-02…), longitud y área según la
 * escala calibrada. Nada de esto se guarda: se calcula al mostrar la lámina, al exportarla y en el consolidado del Vplan.
 * La configuración va en `vplan_tablas.punch_config` de la tabla de tipo `materiales`.
 */
class MaterialesMedidas
{
    private const LINEAS = ['line', 'arrow', 'darrow', 'measure'];

    /** @return array{numerar:bool, medidas:bool, ocultas:string[]} */
    public static function config(?string $json): array
    {
        $c = json_decode((string)$json, true);
        $c = is_array($c) ? $c : [];
        $oc = array_values(array_unique(array_map(fn($x) => mb_substr($x, 0, 40), array_filter((array)($c['ocultas'] ?? []), 'is_string'))));
        return ['numerar' => !empty($c['numerar']), 'medidas' => !empty($c['medidas']), 'ocultas' => array_slice($oc, 0, 60)];
    }

    public static function numero(int $n): string
    {
        return 'M-' . str_pad((string)$n, 2, '0', STR_PAD_LEFT);
    }

    /** Estatus del programa en texto; lo que no se reconozca se muestra tal cual */
    public static function estatus(?string $s): string
    {
        return ['no_iniciada' => 'No iniciada', 'en_proceso' => 'En proceso', 'completada' => 'Completada'][(string)$s] ?? (string)$s;
    }

    // ---------- medir ----------

    /** Milímetros reales por píxel del dibujo y si la escala está en pulgadas; null si el plano no se calibró */
    private static function escala(array $d): ?array
    {
        $mm = (float)($d['escala']['mmPorPx'] ?? 0);
        return $mm > 0 ? [$mm, ($d['escala']['unit'] ?? '') === 'in'] : null;
    }

    /** [largo, area] de una marca en píxeles; null donde no aplica (símbolos, textos, figuras decorativas) */
    public static function geometria(array $s): array
    {
        $t = (string)($s['type'] ?? '');
        $p = array_map('floatval', array_values(array_filter((array)($s['points'] ?? []), 'is_numeric')));
        $n = intdiv(count($p), 2);
        if (in_array($t, self::LINEAS, true)) {
            $l = 0.0;
            for ($i = 1; $i < $n; $i++) $l += hypot($p[2 * $i] - $p[2 * $i - 2], $p[2 * $i + 1] - $p[2 * $i - 1]);
            return [$l, null];
        }
        if (in_array($t, ['polygon', 'area'], true) && $n >= 3) {
            $a = 0.0;
            for ($i = 0; $i < $n; $i++) { $j = ($i + 1) % $n; $a += $p[2 * $i] * $p[2 * $j + 1] - $p[2 * $j] * $p[2 * $i + 1]; }
            return [null, abs($a) / 2];
        }
        if (in_array($t, ['rect', 'rrect'], true)) return [null, abs((float)($s['w'] ?? 0) * (float)($s['h'] ?? 0))];
        if (in_array($t, ['ellipse', 'zone'], true)) return [null, M_PI * abs((float)($s['rx'] ?? 0) * (float)($s['ry'] ?? 0))];
        return [null, null];
    }

    /**
     * Suma de las marcas de uno o varios planos por actividad o subactividad. Cada plano usa su propia escala.
     * @param array<?string> $jsons
     * @return array<string, array{marcas:int, largo:float, area:float, sin:int, pulgadas:bool}> largo en mm, área en mm²; `sin`: marcas medibles en planos sin calibrar
     */
    public static function deMarcas(array $jsons): array
    {
        $out = [];
        foreach ($jsons as $json) {
            $d = json_decode((string)$json, true);
            if (!is_array($d)) continue;
            $e = self::escala($d);
            foreach ((array)($d['shapes'] ?? []) as $s) {
                if (!is_array($s) || !($claves = VplanTareas::nodosDeMarca($s))) continue;
                [$l, $a] = self::geometria($s);
                foreach ($claves as $k) {
                    $out[$k] ??= ['marcas' => 0, 'largo' => 0.0, 'area' => 0.0, 'sin' => 0, 'pulgadas' => false];
                    $out[$k]['marcas']++;
                    if ($l === null && $a === null) continue;
                    if (!$e) { $out[$k]['sin']++; continue; }
                    $out[$k]['largo'] += (float)$l * $e[0];
                    $out[$k]['area'] += (float)$a * $e[0] * $e[0];
                    $out[$k]['pulgadas'] = $out[$k]['pulgadas'] || $e[1];
                }
            }
        }
        return $out;
    }

    public static function largo(array $m): string
    {
        if ($m['largo'] <= 0) return $m['sin'] ? 'sin escala' : '';
        return $m['pulgadas'] ? number_format($m['largo'] / 304.8, 1) . ' ft' : number_format($m['largo'] / 1000, 2) . ' m';
    }

    public static function area(array $m): string
    {
        if ($m['area'] <= 0) return '';
        return $m['pulgadas'] ? number_format($m['area'] / 92903.04, 1) . ' ft²' : number_format($m['area'] / 1e6, 2) . ' m²';
    }

    // ---------- en la lámina ----------

    /** Agrega a la tabla de materiales el número de cada renglón y las columnas de longitud y área */
    public static function enTabla(VplanTabla $t, array $ids, array $campos, array $filas, array $jsons): array
    {
        $c = self::config($t->punch_config);
        if ($c['numerar']) foreach ($filas as $i => &$f) $f['n'] = $i < count($ids) ? self::numero($i + 1) : '';
        unset($f);
        if ($c['medidas']) {
            $campos += ['cL' => ['Longitud', 'text'], 'cA' => ['Área', 'text']];
            $m = self::deMarcas($jsons);
            foreach ($filas as $i => &$f) {
                $x = $m[(string)($ids[$i] ?? '')] ?? null;
                $f['cL'] = $x ? self::largo($x) : '';
                $f['cA'] = $x ? self::area($x) : '';
                $f['sL'] = $f['sA'] = 'text-align:center;';
            }
            unset($f);
        }
        return [$campos, $filas];
    }

    /**
     * Rótulos con el número de material sobre las marcas de un plano.
     * @param array<string,int> $numeros clave => renglón
     * @return array<array{x:float, y:float, texto:string, color:string, fs:float}> en las coordenadas del dibujo
     */
    public static function etiquetas(?string $json, array $numeros, float $w, float $h): array
    {
        $d = json_decode((string)$json, true);
        if (!$numeros || !is_array($d) || $w <= 0) return [];
        $ocultas = [];
        foreach ((array)($d['layers'] ?? []) as $c) if (is_array($c) && ($c['visible'] ?? true) === false) $ocultas[(string)($c['id'] ?? '')] = true;
        $out = [];
        foreach ((array)($d['shapes'] ?? []) as $s) {
            if (!is_array($s) || isset($ocultas[(string)($s['layer'] ?? '')])) continue;
            $n = array_values(array_intersect_key($numeros, array_flip(VplanTareas::nodosDeMarca($s))));
            if (!$n) continue;
            sort($n);
            $texto = implode(', ', array_map([self::class, 'numero'], array_slice($n, 0, 3))) . (count($n) > 3 ? ' +' . (count($n) - 3) : '');
            [$x, $y] = self::ancla($s);
            $a = deg2rad((float)($s['rotation'] ?? 0));
            $color = in_array($s['type'] ?? '', self::LINEAS, true) ? ($s['stroke'] ?? '') : (($s['fill'] ?? '') ?: ($s['stroke'] ?? ''));
            $e = ['x' => (float)($s['x'] ?? 0) + $x * cos($a) - $y * sin($a), 'y' => (float)($s['y'] ?? 0) + $x * sin($a) + $y * cos($a), 'texto' => $texto,
                'color' => is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#1f2937', 'fs' => max(9.0, $w * 0.0095)];
            // Pegada al borde no se corta: el rótulo queda completo dentro del plano
            [$mx, $my] = [self::anchoRotulo($e) / 2 + 2, $e['fs'] * 0.75 + 2];
            $e['x'] = max($mx, min($w - $mx, $e['x']));
            if ($h > 0) $e['y'] = max($my, min($h - $my, $e['y']));
            $out[] = $e;
        }
        return $out;
    }

    /** Dónde va el rótulo, desde el origen de la marca: al centro de una línea, arriba y al centro de una figura */
    private static function ancla(array $s): array
    {
        $p = array_map('floatval', array_values(array_filter((array)($s['points'] ?? []), 'is_numeric')));
        $n = intdiv(count($p), 2);
        if ($n >= 2) {
            $xs = $ys = [];
            for ($i = 0; $i < $n; $i++) { $xs[] = $p[2 * $i]; $ys[] = $p[2 * $i + 1]; }
            if (!in_array($s['type'] ?? '', self::LINEAS, true)) return [(min($xs) + max($xs)) / 2, min($ys)];
            $i = intdiv($n, 2);
            return $n % 2 ? [$xs[$i], $ys[$i]] : [($xs[$i - 1] + $xs[$i]) / 2, ($ys[$i - 1] + $ys[$i]) / 2];
        }
        if (isset($s['ry'])) return [0.0, -(float)$s['ry']];
        return [(float)($s['w'] ?? 0) / 2, 0.0];
    }

    /** Ancho aproximado del rótulo en la misma unidad que su letra */
    public static function anchoRotulo(array $e): float
    {
        return mb_strlen($e['texto']) * $e['fs'] * 0.6 + $e['fs'] * 0.8;
    }

    /** Los rótulos como SVG del tamaño del dibujo (la vista lo estira sobre el plano) */
    public static function svg(array $etiquetas, float $w, float $h): string
    {
        if (!$etiquetas || $w <= 0 || $h <= 0) return '';
        $o = '<svg class="vp-vivos vp-mat-num" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none">';
        foreach ($etiquetas as $e) {
            $an = self::anchoRotulo($e);
            $al = $e['fs'] * 1.5;
            $o .= '<g transform="translate(' . round($e['x'], 2) . ' ' . round($e['y'], 2) . ')"><rect x="' . round(-$an / 2, 2) . '" y="' . round(-$al / 2, 2) . '" width="' . round($an, 2) . '" height="' . round($al, 2) . '" rx="' . round($al * 0.2, 2)
                . '" fill="#ffffff" stroke="' . s($e['color']) . '" stroke-width="' . round($e['fs'] * 0.13, 2) . '"/><text text-anchor="middle" dominant-baseline="central" font-family="Helvetica, Arial, sans-serif" font-weight="700" font-size="' . round($e['fs'], 2) . '" fill="#111827">' . s($e['texto']) . '</text></g>';
        }
        return $o . '</svg>';
    }

    // ---------- consolidado del Vplan ----------

    /**
     * Todo lo que las marcas de un Vplan ubican, un renglón por actividad o subactividad.
     * @return array{filas:array, sinEscala:array, laminas:int} `sinEscala`: láminas con marcas medibles y plano sin calibrar
     */
    public static function consolidado(Proyecto $p, VplanPaquete $q, bool $soloVisibles): array
    {
        $arbol = MaterialesLamina::arbol($p);
        $partida = [];
        foreach ($arbol['actividades'] as $a) $partida[(int)$a['id']] = (string)$a['partida'];
        $filas = [];
        $sin = [];
        $n = 0;
        foreach ($q->laminas($soloVisibles) as $l) {
            /** @var VplanLamina $l */
            $m = self::deMarcas(array_merge([$l->marcas_json], array_map(fn($x) => $x->sin_bloque ? null : $x->marcas_json, array_values(VplanPlanoAdicional::deLamina((int)$l->id)))));
            if ($m) $n++;
            foreach ($m as $k => $x) {
                if (!isset($filas[$k])) {
                    if (!($r = MaterialesLamina::resolver($k, $arbol))) continue;   // ya no existe en el programa
                    $filas[$k] = ['clave' => $k, 'nombre' => $r['nombre'], 'partida' => $partida[$r['actividad_id']] ?? '', 'fecha' => $r['fecha'], 'status' => $r['status'], 'laminas' => [],
                        'marcas' => 0, 'largo' => 0.0, 'area' => 0.0, 'sin' => 0, 'pulgadas' => false];
                }
                $f = &$filas[$k];
                $f['laminas'][(int)$l->id] = (string)$l->titulo;
                foreach (['marcas', 'largo', 'area', 'sin'] as $c) $f[$c] += $x[$c];
                $f['pulgadas'] = $f['pulgadas'] || $x['pulgadas'];
                unset($f);
                if ($x['sin']) $sin[(int)$l->id] = (string)$l->titulo;
            }
        }
        uasort($filas, fn($a, $b) => [$a['partida'], $a['nombre']] <=> [$b['partida'], $b['nombre']]);
        return ['filas' => array_values($filas), 'sinEscala' => $sin, 'laminas' => $n];
    }
}
