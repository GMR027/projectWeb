<?php

namespace Classes;

/** Convierte las fechas que se dicen al hablar («el viernes», «mañana», «15 de enero») en fechas reales, contadas desde un día dado. Sin IA */
class FechasDichas
{
    private const DIAS = ['lunes' => 1, 'martes' => 2, 'miercoles' => 3, 'jueves' => 4, 'viernes' => 5, 'sabado' => 6, 'domingo' => 7];
    private const MESES = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12];

    /** @return list<array{dicho: string, fecha: string}> en el orden en que se dicen */
    public static function enTexto(string $texto, string $base): array
    {
        $t = Voz::normalizar($texto);
        $b = strtotime($base);
        $out = [];
        $poner = function (int $pos, string $dicho, int $f) use (&$out) { $out[$pos] ??= ['dicho' => trim($dicho), 'fecha' => date('Y-m-d', $f)]; };
        preg_match_all('/\b(?:el |este |proximo |para el )*(' . implode('|', array_keys(self::DIAS)) . ')\b(\s+pasado)?(\s+\d{1,2} de)?/', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($m as $x) {
            if (($x[2][0] ?? '') !== '' || ($x[3][0] ?? '') !== '') continue;   // ya pasó, o trae su fecha completa
            $faltan = (self::DIAS[$x[1][0]] - (int)date('N', $b) + 7) % 7 ?: 7;
            $poner($x[1][1], $x[1][0], strtotime("+$faltan days", $b));
        }
        preg_match_all('/\b(pasado )?mañana\b/u', mb_strtolower($texto), $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($m as $x) {
            $antes = substr(mb_strtolower($texto), max(0, $x[0][1] - 8), min(8, $x[0][1]));
            if (empty($x[1][0]) && preg_match('/\b(?:la|esta|cada|de)\s$/u', $antes)) continue;   // «en la mañana»
            $poner($x[0][1], $x[0][0], strtotime(empty($x[1][0]) ? '+1 day' : '+2 days', $b));
        }
        preg_match_all('/\b(\d{1,2}) de (' . implode('|', array_keys(self::MESES)) . ')(?: (?:de|del) (\d{4}))?/', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($m as $x) {
            $mes = self::MESES[$x[2][0]];
            $dia = (int)$x[1][0];
            $anio = (int)($x[3][0] ?? 0) ?: (int)date('Y', $b);
            if (!checkdate($mes, $dia, $anio)) continue;
            $f = mktime(12, 0, 0, $mes, $dia, $anio);
            if (empty($x[3][0]) && $f < strtotime('-60 days', $b)) $f = mktime(12, 0, 0, $mes, $dia, $anio + 1);
            $poner($x[0][1], $x[0][0], $f);
        }
        preg_match_all('#\b(\d{1,2})/(\d{1,2})(?:/(\d{4}))?\b#', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($m as $x) {
            $anio = (int)($x[3][0] ?? 0) ?: (int)date('Y', $b);
            if (checkdate((int)$x[2][0], (int)$x[1][0], $anio)) $poner($x[0][1], $x[0][0], mktime(12, 0, 0, (int)$x[2][0], (int)$x[1][0], $anio));
        }
        preg_match_all('/\ben (\d{1,2}) dias\b/', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($m as $x) $poner($x[0][1], $x[0][0], strtotime('+' . $x[1][0] . ' days', $b));
        ksort($out);
        return array_values($out);
    }

    /** «viernes 25/12/2026» */
    public static function legible(string $f): string
    {
        return array_keys(self::DIAS)[(int)date('N', strtotime($f)) - 1] . ' ' . date('d/m/Y', strtotime($f));
    }
}
