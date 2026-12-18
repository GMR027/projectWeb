<?php

namespace Classes;

use Model\Curva;

/**
 * Cálculo de curvas de productividad (equivale a las macros/hojas del Excel de referencia).
 * Periodos semanales a partir de la fecha de inicio; el planeado suma siempre la cantidad total.
 */
class CurvaProductividad
{
    public const MAX_PERIODOS = 90;
    public const TIPOS = ['campana' => 'Campana', 'lineal' => 'Lineal', 'inicio' => 'Cargada al inicio', 'final' => 'Cargada al final'];
    private static ?array $tablas = null;

    /** Número de periodos semanales entre inicio y fin (ambos incluidos), mínimo 1 */
    public static function numPeriodos(string $inicio, string $fin): int
    {
        $dias = (int)(new \DateTime($inicio))->diff(new \DateTime($fin))->format('%r%a') + 1;
        return max(1, min(self::MAX_PERIODOS, (int)ceil($dias / 7)));
    }

    /** Fechas de inicio de cada periodo (Y-m-d) */
    public static function fechasPeriodos(string $inicio, int $n): array
    {
        $f = new \DateTime($inicio);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = $f->format('Y-m-d');
            $f->modify('+7 days');
        }
        return $out;
    }

    /** Porcentajes por periodo (suman 1) */
    public static function porcentajes(string $tipo, int $n): array
    {
        if ($n <= 1) return [1.0];
        if ($tipo !== 'lineal') {
            self::$tablas ??= json_decode(file_get_contents(__DIR__ . '/../database/curvas_porcentajes.json'), true);
            $fila = self::$tablas[$tipo][$n] ?? null;
            if ($fila) {
                $suma = array_sum($fila) ?: 1;
                return array_map(fn($p) => $p / $suma, $fila);
            }
        }
        return array_fill(0, $n, 1 / $n);
    }

    /** Planeado por periodo en enteros; el redondeo se reparte para que el total sea exactamente la cantidad */
    public static function planeado(int $cantidad, string $tipo, int $n): array
    {
        $pct = self::porcentajes($tipo, $n);
        $base = $resto = [];
        foreach ($pct as $i => $p) {
            $v = $cantidad * $p;
            $base[$i] = (int)floor($v);
            $resto[$i] = $v - $base[$i];
        }
        $faltan = $cantidad - array_sum($base);
        arsort($resto);
        foreach (array_keys($resto) as $i) {
            if ($faltan <= 0) break;
            $base[$i]++;
            $faltan--;
        }
        ksort($base);
        return array_values($base);
    }

    /** Posición de la fecha actual en el eje de periodos (centro del periodo k = k) o null si queda fuera */
    public static function posicionHoy(string $inicio, int $n, ?string $hoy = null): ?float
    {
        $fecha = $hoy && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hoy) ? $hoy : 'today';
        $dias = (int)(new \DateTime($inicio))->diff(new \DateTime($fecha))->format('%r%a');
        $pos = $dias / 7 - 0.5;
        return ($pos < -0.5 || $pos > $n - 0.5) ? null : round($pos, 3);
    }

    public static function acumular(array $valores): array
    {
        $acc = 0;
        $out = [];
        foreach ($valores as $v) {
            $acc += (float)$v;
            $out[] = $acc;
        }
        return $out;
    }

    /**
     * Periodo semanal al que pertenece una fecha (semanas de 7 días desde el inicio),
     * o null si la fecha queda fuera de los n periodos.
     */
    public static function periodoDeFecha(string $inicio, int $n, string $fecha): ?int
    {
        $d = \DateTime::createFromFormat('Y-m-d', $fecha);
        $i = \DateTime::createFromFormat('Y-m-d', $inicio);
        if (!$d || $d->format('Y-m-d') !== $fecha || !$i || $i->format('Y-m-d') !== $inicio || $n < 1) return null;
        $dias = (int)$i->diff($d)->format('%r%a');
        if ($dias < 0) return null;
        $k = intdiv($dias, 7);
        return $k < $n ? $k : null;
    }

    /**
     * Combina los reales manuales con la suma de los partes diarios por periodo.
     * El valor manual reemplaza a la suma de partes del mismo periodo; si no hay manual, se usa la suma.
     * @param array<int,float|null> $manual [periodo => valor]
     * @param array<int,float|null> $partes [periodo => suma]
     * @return array<int,float> [periodo => valor efectivo]
     */
    public static function combinarReales(array $manual, array $partes): array
    {
        $out = [];
        foreach ($partes as $k => $v) if ($v !== null) $out[(int)$k] = (float)$v;
        foreach ($manual as $k => $v) if ($v !== null) $out[(int)$k] = (float)$v;
        return $out;
    }

    /**
     * Series completas de una curva.
     * actual[i] es null mientras no haya captura; el acumulado real se detiene en el último dato capturado.
     * El real de cada semana combina la captura manual de la curva y la suma de los partes diarios.
     */
    public static function series(Curva $c, ?string $hoy = null): array
    {
        $n = self::numPeriodos($c->fecha_inicio, $c->fecha_fin);
        $planeado = self::planeado((int)$c->cantidad, $c->tipo_curva, $n);
        $manual = $c->reales();
        $partes = $c->realesPartes();
        $reales = self::combinarReales($manual, $partes);
        $actual = $origen = $actualPartes = [];
        for ($i = 0; $i < $n; $i++) {
            $actual[] = array_key_exists($i, $reales) ? (float)$reales[$i] : null;
            $esManual = array_key_exists($i, $manual) && $manual[$i] !== null;
            $origen[] = $esManual ? 'manual' : (array_key_exists($i, $partes) ? 'partes' : null);
            $actualPartes[] = array_key_exists($i, $partes) ? (float)$partes[$i] : null;
        }
        $ultimo = -1;
        foreach ($actual as $i => $v) if ($v !== null) $ultimo = $i;
        $actualAcum = [];
        $acc = 0;
        foreach ($actual as $i => $v) {
            $acc += $v ?? 0;
            $actualAcum[] = $i <= $ultimo ? $acc : null;
        }
        return [
            'n' => $n,
            'fechas' => self::fechasPeriodos($c->fecha_inicio, $n),
            'planeado' => $planeado,
            'actual' => $actual,
            'actual_origen' => $origen,
            'actual_partes' => $actualPartes,
            'planeado_acum' => self::acumular($planeado),
            'actual_acum' => $actualAcum,
            // posición de hoy sobre el eje (0 = centro del 1er periodo); null si está fuera de la curva
            'hoy' => self::posicionHoy($c->fecha_inicio, $n, $hoy),
            'hoy_fecha' => $hoy && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hoy) ? $hoy : date('Y-m-d'),
        ];
    }

    /**
     * Gráfica maestra: avance acumulado (%) por semana de cada curva entre las fechas del programa.
     * @param Curva[] $curvas
     */
    public static function maestra(array $curvas, string $inicio, string $fin, ?string $hoy = null): array
    {
        $semanas = [];
        $f = new \DateTime($inicio);
        if ((int)$f->format('N') !== 1) $f->modify('last monday');
        $limite = new \DateTime($fin);
        while ($f <= $limite && count($semanas) < 520) {
            $semanas[] = $f->format('Y-m-d');
            $f->modify('+7 days');
        }
        $series = [];
        foreach ($curvas as $c) {
            $s = self::series($c, $hoy);
            $cant = max(1, (int)$c->cantidad);
            $plan = $real = [];
            foreach ($semanas as $d) {
                $dias = (int)(new \DateTime($c->fecha_inicio))->diff(new \DateTime($d))->format('%r%a');
                // semana (lunes a domingo) que termina antes del inicio de la curva => 0 %
                if ($dias + 6 < 0) {
                    $plan[] = 0;
                    $real[] = null;
                    continue;
                }
                $k = max(0, min($s['n'] - 1, (int)floor(max(0, $dias) / 7)));
                $plan[] = round($s['planeado_acum'][$k] / $cant * 100, 1);
                // El real solo existe dentro de las semanas de la curva (no se extiende tras su fin)
                $dentro = $dias <= ($s['n'] * 7 - 1);
                $real[] = $dentro && $s['actual_acum'][$k] !== null ? round($s['actual_acum'][$k] / $cant * 100, 1) : null;
            }
            $series[] = ['id' => (int)$c->id, 'nombre' => $c->nombre, 'planeado' => $plan, 'real' => $real];
        }
        // Hoy en el eje de semanas (0 = primera semana, 1 por semana) o null si queda fuera del programa
        $fechaHoy = $hoy && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hoy) ? $hoy : date('Y-m-d');
        $posHoy = null;
        if ($semanas) {
            $pos = (int)(new \DateTime($semanas[0]))->diff(new \DateTime($fechaHoy))->format('%r%a') / 7;
            $posHoy = ($pos >= 0 && $pos <= count($semanas) - 1) ? round($pos, 3) : null;
        }
        return ['semanas' => $semanas, 'series' => $series, 'hoy' => $posHoy, 'hoy_fecha' => $fechaHoy];
    }
}
