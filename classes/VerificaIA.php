<?php

namespace Classes;

/**
 * Comprueba, sin IA, lo que escribió un modelo contra los datos que se le dieron. El modelo redacta; esto decide qué se conserva:
 *  - parrafo(): quita las frases con cifras, fechas o códigos que no están en los datos, las que mezclan una actividad con lo de otra y las de relleno
 *  - cita() y habla(): la evidencia existe y trata de esa actividad o material
 *  - fusionar(): corrige puntuación de lo dictado sin cambiar palabras, cifras ni su orden
 */
class VerificaIA
{
    /** Palabras que aparecen en casi cualquier actividad: compartirlas no prueba nada */
    private const COMUNES = ['nave', 'sala', 'area', 'zona', 'nivel', 'obra', 'proyecto', 'actividad', 'trabajo', 'instalacion', 'montaje', 'sistema', 'equipo', 'general', 'planta', 'edificio', 'colocacion', 'suministro', 'revision', 'partida', 'material', 'pendiente', 'sobre', 'entre', 'para', 'desde', 'hasta', 'como', 'esta', 'este', 'tiene', 'avance'];
    private const ETIQUETAS = 'nave|edificio|torre|eje|zona|modulo|módulo|bloque|seccion|sección|cuerpo|nivel|piso|cuarto|tramo|etapa|fase';
    private const MESES = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12];
    private const MULETILLAS = ['eh', 'em', 'mmm', 'este', 'pues', 'bueno', 'aja', 'digamos', 'osea', 'o', 'sea', 'ok'];

    // ---------- palabras ----------

    private static function raiz(string $w): string
    {
        if (strlen($w) > 5 && str_ends_with($w, 'es')) $w = substr($w, 0, -2);
        elseif (strlen($w) > 4 && str_ends_with($w, 's')) $w = substr($w, 0, -1);
        return strlen($w) > 7 ? substr($w, 0, 7) : $w;
    }

    /** Raíces de las palabras con significado (sin las comunes a cualquier obra) */
    public static function claves(string $t): array
    {
        $out = [];
        foreach (Voz::palabras($t) as $w) {
            if (strlen($w) < 4 && !preg_match('/\d/', $w)) continue;
            if (in_array($w, self::COMUNES, true) || in_array(self::raiz($w), array_map([self::class, 'raiz'], self::COMUNES), true)) continue;
            $out[self::raiz($w)] = true;
        }
        return array_map('strval', array_keys($out));
    }

    /** Etiquetas de lugar («nave a», «nivel 2»): dos textos con la misma palabra y distinta letra hablan de sitios distintos */
    private static function lugares(string $t): array
    {
        preg_match_all('/\b(' . self::ETIQUETAS . ')\s+([a-z]|\d{1,2})\b/', Voz::normalizar($t), $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) $out[$x[1]][$x[2]] = true;
        return $out;
    }

    public static function mismoLugar(string $a, string $b): bool
    {
        $x = self::lugares($a);
        $y = self::lugares($b);
        foreach ($x as $k => $v) if (isset($y[$k]) && !array_intersect_key($v, $y[$k])) return false;
        return true;
    }

    /** ¿El texto trata de esta actividad o material? Por su código o por la mitad de las palabras propias de su nombre */
    public static function habla(string $texto, string $codigo, string $nombre): bool
    {
        if ($codigo !== '' && preg_match('/(?<![\d.])' . preg_quote($codigo, '/') . '(?![\d]|\.\d)/u', $texto)) return true;
        $n = self::claves($nombre);
        if (!$n || !self::mismoLugar($texto, $nombre)) return false;
        return count(array_intersect($n, self::claves($texto))) >= max(1, (int)ceil(count($n) / 2));
    }

    /** Línea de la fuente donde de verdad está la cita (tolera recortes y puntuación), o null si no existe */
    public static function cita(string $cita, array $lineas): ?string
    {
        $limpiar = fn(string $t) => trim((string)preg_replace('/[^a-z0-9]+/', ' ', Voz::sinAcentos($t)));
        $c = $limpiar(str_replace('…', '', $cita));
        if (strlen($c) < 8) return null;
        foreach ($lineas as $l) if (str_contains($limpiar($l), $c)) return $l;
        $w = array_unique(explode(' ', $c));
        if (count($w) < 4) return null;
        foreach ($lineas as $l) {
            $en = array_flip(explode(' ', $limpiar($l)));
            $faltan = array_filter($w, fn($x) => !isset($en[$x]));
            if (count($faltan) <= count($w) * 0.15 && !array_filter($faltan, 'ctype_digit')) return $l;
        }
        return null;
    }

    /** «No se menciona», «no hay registro de…»: que algo no aparezca no demuestra nada */
    public static function esAusencia(string $t): bool
    {
        return (bool)preg_match('/\bno (?:se )?(?:ha sido |ha |han |fue )?(?:mencion|especific|indic|aparec|coincid|registr|report|detall)|\bsin menci[oó]n|\bno hay (?:menci|registro|evidencia|informaci|reporte)|no tiene sentido|no parece/iu', $t);
    }

    /** Dos nombres iguales salvo por erratas, acentos o mayúsculas */
    public static function soloOrtografia(string $a, string $b): bool
    {
        $sep = fn(string $t) => preg_split('/[^a-z0-9]+/', Voz::sinAcentos($t), -1, PREG_SPLIT_NO_EMPTY);
        $x = $sep($a);
        $y = $sep($b);
        if ($a === $b || !$x || count($x) !== count($y)) return false;
        foreach ($x as $i => $w) if ($w !== $y[$i] && (strlen($w) < 5 || preg_match('/\d/', $w . $y[$i]) || levenshtein($w, $y[$i]) > 2 || self::soloTerminacion($w, $y[$i]))) return false;
        return true;
    }

    /** «Columnas - Nave A» y «Columnas - Nave B» no son repetidas: cambia el lugar o el número */
    public static function repetidas(string $a, string $b): bool
    {
        $x = Voz::normalizar($a);
        $y = Voz::normalizar($b);
        if (!self::mismoLugar($a, $b)) return false;
        preg_match_all('/\d+/', $x, $m);
        preg_match_all('/\d+/', $y, $n);
        if ($m[0] !== $n[0]) return false;
        $c = self::claves($a);
        $d = self::claves($b);
        return $c && $d && count(array_intersect($c, $d)) / max(count($c), count($d)) >= 0.75;
    }

    // ---------- cifras ----------

    /** Cifras de un texto como números (1,200 → 1200; «julio» → 7; «cinco» → 5) */
    public static function cifras(string $t): array
    {
        $n = Voz::normalizar($t);
        foreach (self::MESES as $mes => $i) $n = preg_replace('/\b' . $mes . '\b/', " $i ", $n);
        preg_match_all('/\d+(?:[.,]\d+)*/', $n, $m);
        $out = [];
        foreach ($m[0] as $x) {
            if (preg_match('/^\d{1,3}(?:,\d{3})+(?:\.\d+)?$/', $x)) $x = str_replace(',', '', $x);
            foreach (substr_count($x, '.') + substr_count($x, ',') > 1 ? preg_split('/[.,]/', $x) : [str_replace(',', '.', $x)] as $y) $out[] = (float)$y;
        }
        return $out;
    }

    /** ¿Todas las cifras del texto salen de la fuente? Acepta redondeos («38 %» por 37.98 %) */
    public static function cifrasEn(string $texto, string $fuente): bool
    {
        $f = self::cifras($fuente);
        foreach (self::cifras($texto) as $x) {
            if ($x == 1.0) continue;   // «una», «un»
            $ok = false;
            foreach ($f as $y) if (abs($x - $y) < 0.0001 || ($y != floor($y) && ($x == round($y) || $x == round($y, 1)))) { $ok = true; break; }
            if (!$ok) return false;
        }
        return true;
    }

    // ---------- párrafos de los informes ----------

    /** @return list<string> */
    public static function frases(string $t): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/(?<=[.!?])\s+(?=[\p{Lu}¿¡«"])|\n+/u', trim($t)) ?: []), fn($f) => $f !== ''));
    }

    /**
     * Deja solo las frases sustentadas en los hechos. Si no queda nada útil devuelve '' y el informe usa su propio texto.
     * @param string $hechos  lo que se le dio al modelo, una línea por dato
     * @param bool $terminada true si la obra de verdad está terminada
     */
    public static function parrafo(string $texto, string $hechos, bool $terminada = false): string
    {
        $lineas = array_values(array_filter(array_map('trim', explode("\n", $hechos))));
        $cods = [];
        foreach ($lineas as $i => $l) {
            preg_match_all('/(?<![\d.\/,])(\d{1,3}(?:\.\d{1,3})+)(?=\s+\p{L}|:|\s+\()|\b(\p{Lu}{2,5}(?:-\p{Lu}+)*-\d+)\b/u', $l, $m);
            $cods[$i] = $m[0];
        }
        $todos = array_unique(array_merge([], ...$cods));
        $quedan = [];
        foreach (self::frases($texto) as $f) {
            if (!preg_match('/[.!?]$/u', $f)) continue;   // frase cortada
            if (preg_match('/[\x{0400}-\x{04FF}\x{0600}-\x{06FF}\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}]/u', $f)) continue;
            if (preg_match('/\b(?:es|resulta|ser[aá]) (?:crucial|importante|fundamental|vital|esencial|necesario|imperativo)\b|\bimplementar (?:un|una) (?:sistema|plan|proceso|protocolo)|mejorar la comunicaci|medidas correctivas|\bse (?:recomienda|sugiere)\b/iu', $f)) continue;
            if (!$terminada && self::diceTerminada($f)) continue;
            if (!self::cifrasEn($f, $hechos)) continue;
            if (self::mezcla($f, $lineas, $cods, $todos)) continue;
            $quedan[] = $f;
        }
        $t = implode(' ', array_values(array_unique($quedan)));
        return mb_strlen($t) >= 40 ? $t : '';
    }

    private static function diceTerminada(string $f): bool
    {
        $hecho = '(?:complet|conclu|finaliz|termin)(?:ó|yó|ado|ada|ido|ida)';
        return !preg_match('/\b(?:no|sin|aún|todavía)\b/iu', $f)
            && (bool)preg_match('/\b' . $hecho . '\b(?:\s+\w+){0,3}\s+(?:proyecto|obra)\b|\b(?:proyecto|obra)\b(?:\s+[\w.]+){0,4}\s+(?:se|fue|ha sido|está|quedó)\s+' . $hecho . '\b/iu', $f);
    }

    /** ¿La frase le atribuye a una actividad algo que los hechos dicen solo de otra? */
    private static function mezcla(string $f, array $lineas, array $cods, array $todos): bool
    {
        $mias = array_values(array_filter($todos, fn($c) => preg_match('/(?<![\d.])' . preg_quote($c, '/') . '(?!\d|\.\d)/', $f)));
        if (!$mias) return false;
        // un folio (OC-001, RFI-006) junto a una actividad debe venir junto a ella en los hechos
        foreach (array_filter($mias, fn($c) => str_contains($c, '-')) as $folio) {
            foreach (array_diff($mias, [$folio]) as $c) if (!str_contains($c, '-') && !array_filter($cods, fn($k) => in_array($folio, $k, true) && in_array($c, $k, true))) return true;
        }
        $ajenas = 0;
        foreach (self::claves($f) as $w) {
            $en = [];
            foreach ($lineas as $i => $l) if (in_array($w, self::claves($l), true)) $en[] = $i;
            if (!$en) continue;
            foreach ($en as $i) if (!$cods[$i] || array_intersect($cods[$i], $mias)) continue 2;
            $ajenas++;
        }
        return $ajenas >= 2;
    }

    // ---------- dictado ----------

    /** Escribe con mayúscula los lugares que existen en la obra: «nave a» → «Nave A» (no toca «la nave a las diez») */
    public static function etiquetar(string $t, array $nombres): string
    {
        $hay = [];
        foreach ($nombres as $n) foreach (self::lugares((string)$n) as $k => $v) foreach (array_keys($v) as $x) if (ctype_alpha((string)$x)) $hay[$k][$x] = true;
        foreach ($hay as $k => $v) {
            $t = preg_replace_callback('/\b(' . $k . ')\s+(' . implode('|', array_keys($v)) . ')\b(?!\s+(?:las?|los|el|una?|unos|unas|que|su|sus)\b)/iu', fn($m) => mb_strtoupper(mb_substr($m[1], 0, 1)) . mb_strtolower(mb_substr($m[1], 1)) . ' ' . mb_strtoupper($m[2]), $t);
        }
        return $t;
    }

    /** Cambió solo el final de la palabra: tiempo, género o número («llegó» → «llega») */
    private static function soloTerminacion(string $a, string $b): bool
    {
        $n = min(strlen($a), strlen($b));
        $i = 0;
        while ($i < $n && $a[$i] === $b[$i]) $i++;
        return $i >= 3 && strlen($a) - $i <= 2 && strlen($b) - $i <= 2;
    }

    /** @return list<array{0: string, 1: string, 2: string}> [separador anterior, palabra, clave de comparación] */
    private static function piezas(string $t): array
    {
        preg_match_all('/[\p{L}\p{N}]+(?:[.,:\/-][\p{L}\p{N}]+)*%?/u', $t, $m, PREG_OFFSET_CAPTURE);
        $out = [];
        $fin = 0;
        foreach ($m[0] as [$w, $p]) {
            $out[] = [substr($t, $fin, $p - $fin), $w, Voz::normalizar($w)];
            $fin = $p + strlen($w);
        }
        $out[] = [substr($t, $fin), '', ''];   // cierre
        return $out;
    }

    /**
     * Toma la puntuación, los acentos y las mayúsculas de la versión corregida y las palabras del original.
     * @return array{0: string, 1: list<string>} texto y cambios de palabra aceptados («abitamiento → habitamiento»)
     */
    public static function fusionar(string $orig, string $ia): array
    {
        $o = self::piezas($orig);
        $a = self::piezas($ia);
        $cierre = array_pop($a);
        array_pop($o);
        $n = count($o);
        $m = count($a);
        if (!$n || !$m || $n > 1200 || $m > 1200) return [self::cerrar($orig), []];
        $L = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) for ($j = $m - 1; $j >= 0; $j--) $L[$i][$j] = $o[$i][2] === $a[$j][2] ? $L[$i + 1][$j + 1] + 1 : max($L[$i + 1][$j], $L[$i][$j + 1]);
        $sal = '';
        $cambios = [];
        $ho = $ha = [];
        $tramo = function () use (&$ho, &$ha, &$sal, &$cambios) {
            $ho = array_values(array_filter($ho, fn($x) => !in_array($x[2], ['eh', 'em', 'mmm', 'aja', 'osea'], true)));
            if (!$ho && !$ha) return;
            $txt = fn(array $h) => implode(' ', array_column($h, 1));
            $junto = fn(array $h) => str_replace(' ', '', Voz::normalizar($txt($h)));
            $sep = $ha ? $ha[0][0] : ' ';
            if ($ho && $ha && $junto($ho) === $junto($ha)) {
                foreach ($ha as $x) $sal .= $x[0] . $x[1];   // lo mismo escrito de otra forma: «ochenta por ciento» → «80%»
            } elseif ($ho && count($ho) === count($ha)) {
                foreach ($ho as $k => $x) {
                    [$p, $q] = [$x[2], $ha[$k][2]];
                    $errata = strlen($p) >= 6 && !preg_match('/\d/', $p . $q) && levenshtein($p, $q) <= (strlen($p) >= 10 ? 3 : 2) && !self::soloTerminacion($p, $q);
                    if ($errata) $cambios[] = $x[1] . ' → ' . $ha[$k][1];
                    // «llego la grúa» → la IA entendió «llega»: es él o ella y la palabra dicha acaba en «o», así que era «llegó»
                    $tercera = strlen($p) >= 4 && $x[1] === $p && str_ends_with($p, 'o') && $q === substr($p, 0, -1) . 'a';
                    $sal .= $ha[$k][0] . ($errata ? $ha[$k][1] : ($tercera ? mb_substr($x[1], 0, -1) . 'ó' : $x[1]));
                }
            } elseif ($ho && !($ha === [] && !array_diff(array_column($ho, 2), self::MULETILLAS))) {
                $sal .= ($sal === '' ? '' : (trim($sep) === '' ? ' ' : $sep)) . $txt($ho);
            }
            $ho = $ha = [];
        };
        for ($i = $j = 0; $i < $n || $j < $m;) {
            if ($i < $n && $j < $m && $o[$i][2] === $a[$j][2]) {
                $previo = $ha && !$ho ? $ha[0][0] : '';   // la IA agregó palabras: se quitan pero se conserva el punto que las precedía
                $tramo();
                $sal .= trim($previo) !== '' && trim($a[$j][0]) === '' ? $previo : ($a[$j][0] === '' && $sal !== '' ? ' ' : $a[$j][0]);
                // mayúscula de inicio de frase en la IA que aquí quedó a media frase
                $abria = $j === 0 || preg_match('/[.!?\n]/', $a[$j][0]);
                $sal .= $abria && $sal !== '' && !preg_match('/[.!?\n]\s*$/', $sal) && ($o[$i][1] === mb_strtolower($o[$i][1])) ? mb_strtolower($a[$j][1]) : $a[$j][1];
                $i++; $j++;
            } elseif ($j >= $m || ($i < $n && $L[$i + 1][$j] >= $L[$i][$j + 1])) $ho[] = $o[$i++];
            else $ha[] = $a[$j++];
        }
        $tramo();
        $sal .= $cierre[0];
        // «la nave, a por el viento»: la coma no puede partir un lugar que el original traía junto
        preg_match_all('/\b(?:' . self::ETIQUETAS . ')\s+(?:\p{Lu}|\d{1,2})\b/iu', $orig, $lug);
        foreach (array_unique($lug[0]) as $x) if (preg_match('/\p{Lu}$|\d$/u', $x)) $sal = preg_replace('/\b' . preg_replace('/\s+/', '[\\s,;.]+', preg_quote($x, '/')) . '\b/iu', $x, $sal);
        return [self::cerrar((string)$sal), $cambios];
    }

    private static function cerrar(string $t): string
    {
        $t = trim((string)preg_replace('/[ \t]+/', ' ', $t));
        if ($t === '') return '';
        $t = mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
        return preg_match('/[.!?…»")]$/u', $t) ? $t : rtrim($t, ' ,;:') . '.';
    }

    /** Completa un lugar con el número o la letra que se dijo: «cuarto eléctrico» → «Cuarto eléctrico 2» si el texto dice «cuarto eléctrico dos» */
    public static function completarLugar(string $lugar, string $texto): string
    {
        $l = Voz::normalizar($lugar);
        if ($l === '' || preg_match('/(?:\d|\b[a-z])$/', $l)) return $lugar;
        $re = '/\b' . preg_quote($l, '/') . '\s+(\d{1,3}|[b-df-np-xz])\b/';   // «a», «e», «o», «y» sueltas son palabras
        return preg_match_all($re, Voz::normalizar($texto), $m) && count(array_unique($m[1])) === 1 ? rtrim($lugar) . ' ' . mb_strtoupper($m[1][0]) : $lugar;
    }

    /** ¿Lo que redactó el modelo sale de lo que se dijo? La mitad de sus palabras propias debe estar en el texto */
    public static function saleDe(string $x, string $texto): bool
    {
        $c = self::claves($x);
        return !$c || count(array_intersect($c, self::claves($texto))) >= count($c) / 2;
    }
}
