<?php

namespace Classes;

use Model\Proyecto;

/**
 * Lo que las tablas de tareas del Vplan toman del programa además de fechas y avance:
 *  - el filtro del bloque (`config.filtro`), que decide qué renglones se ven;
 *  - línea base, variación, ruta crítica y holgura (solo lectura).
 * El filtro solo afecta a lo que se muestra: los rombos guardados, los colores de avance y las ligas de las marcas siguen
 * usando la lista completa de la lámina (si no, filtrar borraría el trabajo hecho sobre el plano).
 */
class VplanTareas
{
    use AccesoDb;

    public const ESTADOS = ['no_iniciada' => 'No iniciadas', 'en_proceso' => 'En proceso', 'completada' => 'Completadas'];
    public const PERIODOS = ['semana' => 'Esta semana', 'proxima' => 'La próxima semana', 'semanas' => 'Las próximas semanas', 'mes' => 'Este mes'];
    public const MAX_SEMANAS = 12;
    /** Columnas de solo lectura que calcula esta clase */
    public const COLUMNAS = ['lb_inicio' => 'LB inicio', 'lb_fin' => 'LB fin', 'variacion' => 'Variación', 'critica' => 'Crítica', 'holgura' => 'Holgura'];

    private static array $cache = [];

    /** Vacía lo calculado en esta petición (procesos largos y pruebas) */
    public static function olvidar(): void
    {
        self::$cache = [];
    }

    // ---------- filtro ----------

    /** Filtro saneado de un bloque; [] si no filtra nada */
    public static function filtro(array $cfg): array
    {
        $f = is_array($cfg['filtro'] ?? null) ? $cfg['filtro'] : [];
        $out = [];
        $est = array_values(array_intersect(array_keys(self::ESTADOS), array_filter((array)($f['estados'] ?? []), 'is_string')));
        if ($est && count($est) < count(self::ESTADOS)) $out['estados'] = $est;
        if (is_string($f['periodo'] ?? null) && isset(self::PERIODOS[$f['periodo']])) {
            $out['periodo'] = $f['periodo'];
            if ($f['periodo'] === 'semanas') $out['semanas'] = max(1, min(self::MAX_SEMANAS, (int)($f['semanas'] ?? 3)));
            if (!empty($f['atrasadas'])) $out['atrasadas'] = true;
        }
        if (!empty($f['restriccion'])) $out['restriccion'] = true;
        if (!empty($f['critica'])) $out['critica'] = true;
        $r = is_scalar($f['responsable'] ?? null) ? mb_substr(trim((string)$f['responsable']), 0, 80) : '';
        if ($r !== '') $out['responsable'] = $r;
        return $out;
    }

    /** [inicio, fin] del periodo contado desde `$fecha` (la de emisión en el PDF, hoy en pantalla); las semanas van de lunes a domingo */
    public static function periodo(array $filtro, string $fecha): ?array
    {
        $lunes = date('Y-m-d', strtotime('-' . ((int)date('N', strtotime($fecha)) - 1) . ' days', strtotime($fecha)));
        $mas = fn($d, $n) => date('Y-m-d', strtotime("$n days", strtotime($d)));
        return match ($filtro['periodo'] ?? '') {
            'semana' => [$lunes, $mas($lunes, 6)],
            'proxima' => [$mas($lunes, 7), $mas($lunes, 13)],
            'semanas' => [$lunes, $mas($lunes, 7 * (int)($filtro['semanas'] ?? 3) - 1)],
            'mes' => [date('Y-m-01', strtotime($fecha)), date('Y-m-t', strtotime($fecha))],
            default => null,
        };
    }

    /** Función que dice si una actividad o subactividad pasa el filtro */
    public static function prueba(array $filtro, Proyecto $p, ?string $fecha = null): callable
    {
        $fecha = $fecha && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : date('Y-m-d');
        $rango = self::periodo($filtro, $fecha);
        $restr = !empty($filtro['restriccion']) ? self::conRestriccion((int)$p->id) : [];
        $crit = !empty($filtro['critica']) ? self::holguras($p) : [];
        $quien = isset($filtro['responsable']) ? self::llano($filtro['responsable']) : '';
        return function ($a) use ($filtro, $fecha, $rango, $restr, $crit, $quien): bool {
            $nodo = self::nodo($a);
            $pg = (int)$a->progreso;
            if (isset($filtro['estados']) && !in_array($pg >= 100 ? 'completada' : ($pg > 0 ? 'en_proceso' : 'no_iniciada'), $filtro['estados'], true)) return false;
            if ($rango) {
                $ini = (string)$a->fecha_inicio;
                $fin = (string)($a->fecha_fin ?: $a->fecha_inicio);
                $dentro = $ini !== '' && $ini <= $rango[1] && $fin >= $rango[0];
                if (!$dentro && !(!empty($filtro['atrasadas']) && $fin !== '' && $fin < $fecha && $pg < 100)) return false;
            }
            if (!empty($filtro['restriccion']) && !isset($restr[$nodo])) return false;
            if (!empty($filtro['critica']) && empty($crit[$nodo]['critica'])) return false;
            return $quien === '' || str_contains(self::llano((string)($a->responsable ?? '')), $quien);
        };
    }

    /** El filtro en palabras (aviso en la lámina para quien la edita) */
    public static function describir(array $filtro): string
    {
        $t = [];
        if (isset($filtro['estados'])) $t[] = implode(' y ', array_map(fn($e) => mb_strtolower(self::ESTADOS[$e]), $filtro['estados']));
        if (isset($filtro['periodo'])) {
            $t[] = ($filtro['periodo'] === 'semanas' ? 'próximas ' . $filtro['semanas'] . ' semanas' : mb_strtolower(self::PERIODOS[$filtro['periodo']])) . (!empty($filtro['atrasadas']) ? ' y lo atrasado' : '');
        }
        if (!empty($filtro['restriccion'])) $t[] = 'con restricción activa';
        if (!empty($filtro['critica'])) $t[] = 'en ruta crítica';
        if (isset($filtro['responsable'])) $t[] = 'responsable «' . $filtro['responsable'] . '»';
        return implode(' · ', $t);
    }

    // ---------- línea base y ruta crítica ----------

    /** ¿Hay con qué llenar las columnas? El panel del bloque lo avisa */
    public static function fuentes(Proyecto $p): array
    {
        $lb = LineasBase::referencia((int)$p->id);
        return ['linea_base' => $lb ? (string)$lb->nombre : '', 'dependencias' => (bool)self::holguras($p)];
    }

    /** Valor de una de las COLUMNAS: ['raw', 'texto', 'color', 'mal' => ¿se pinta en rojo?] */
    public static function valor(string $k, \Model\Actividad|\Model\Subactividad $a, Proyecto $p): array
    {
        $vacio = ['raw' => '', 'texto' => '', 'color' => null, 'mal' => false];
        $nodo = self::nodo($a);
        if ($k === 'critica' || $k === 'holgura') {
            $h = self::holguras($p)[$nodo] ?? null;
            if (!$h) return $vacio;
            if ($k === 'critica') return ['raw' => $h['critica'] ? 1 : 0, 'texto' => $h['critica'] ? 'Sí' : 'No', 'color' => null, 'mal' => $h['critica']];
            return ['raw' => $h['holgura'], 'texto' => $h['holgura'] . ' d', 'color' => null, 'mal' => $h['holgura'] <= 0];
        }
        $b = self::lineaBase((int)$p->id)[$nodo] ?? null;
        if (!$b) return $vacio;
        if ($k !== 'variacion') {
            $f = $b[$k === 'lb_inicio' ? 0 : 1];
            return ['raw' => $f, 'texto' => $f ? date('d/m/y', strtotime($f)) : '', 'color' => null, 'mal' => false];
        }
        if (!$b[1] || !$a->fecha_fin) return $vacio;
        $n = self::motor((int)$p->id)->difHab($b[1], (string)$a->fecha_fin);
        return ['raw' => $n, 'texto' => ($n > 0 ? '+' : '') . $n . ' d', 'color' => null, 'mal' => $n > 0];
    }

    /** nodo => ['holgura' => días hábiles, 'critica' => bool]; vacío con las dependencias apagadas o sin relaciones */
    public static function holguras(Proyecto $p): array
    {
        return self::$cache['cpm'][(int)$p->id] ??= Dependencias::holguras($p);
    }

    /** nodo => [inicio, fin] de la línea base de referencia (la activa o, si no hay, la más reciente) */
    private static function lineaBase(int $pid): array
    {
        if (isset(self::$cache['lb'][$pid])) return self::$cache['lb'][$pid];
        $out = [];
        if ($lb = LineasBase::referencia($pid)) {
            foreach (self::filas('SELECT actividad_id i, fecha_inicio a, fecha_fin b FROM lineas_base_actividades WHERE linea_id = ' . (int)$lb->id) as $f) $out['a' . (int)$f['i']] = [$f['a'], $f['b']];
            try {
                foreach (self::filas('SELECT subactividad_id i, fecha_inicio a, fecha_fin b FROM lineas_base_subactividades WHERE linea_id = ' . (int)$lb->id) as $f) $out['s' . (int)$f['i']] = [$f['a'], $f['b']];
            } catch (\Throwable $e) {   // migración pendiente
            }
        }
        return self::$cache['lb'][$pid] = $out;
    }

    private static function motor(int $pid): RutaCritica
    {
        return self::$cache['motor'][$pid] ??= new RutaCritica(new Calendario($pid));
    }

    /** Nodos con alguna restricción activa: ['a12' => true, 's34' => true] */
    private static function conRestriccion(int $pid): array
    {
        $out = [];
        foreach (self::filas("SELECT DISTINCT r.actividad_id a, r.subactividad_id s FROM restricciones r JOIN actividades a ON a.id = r.actividad_id JOIN partidas p ON p.id = a.partida_id WHERE p.proyecto_id = $pid AND r.estado = 'activa'") as $f) {
            $out[$f['s'] ? 's' . (int)$f['s'] : 'a' . (int)$f['a']] = true;
        }
        return $out;
    }

    public static function nodo(\Model\Actividad|\Model\Subactividad $a): string
    {
        return ($a instanceof \Model\Subactividad ? 's' : 'a') . (int)$a->id;
    }

    /** Minúsculas y sin acentos, para comparar nombres */
    private static function llano(string $t): string
    {
        return strtr(mb_strtolower(trim($t)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }

    // ---------- marcas del plano ligadas a tareas ----------

    /**
     * Zonas invisibles sobre las marcas ligadas a actividades o subactividades: enlazan plano y tabla en la vista
     * (`public/vendor/vplan-tareas-plano.js`). Mismas medidas que `crearNodo` del editor; se omiten las capas ocultas.
     */
    public static function zonas(?string $json, float $w, float $h, array $nombres = []): string
    {
        $d = $json ? json_decode($json, true) : null;
        if (!is_array($d) || $w <= 0 || $h <= 0) return '';
        $ocultas = [];
        foreach ((array)($d['layers'] ?? []) as $c) if (is_array($c) && ($c['visible'] ?? true) === false) $ocultas[(string)($c['id'] ?? '')] = true;
        $o = '';
        foreach ((array)($d['shapes'] ?? []) as $s) {
            if (!is_array($s) || isset($ocultas[(string)($s['layer'] ?? '')])) continue;
            $nodos = self::nodosDeMarca($s);
            if (!$nodos || ($g = self::geometria($s)) === '') continue;
            $t = implode("\n", array_filter(array_map(fn($n) => $nombres[$n] ?? '', $nodos)));
            $o .= '<g class="vp-zona" data-nodos="' . implode(' ', $nodos) . '" transform="translate(' . round((float)($s['x'] ?? 0), 2) . ' ' . round((float)($s['y'] ?? 0), 2) . ') rotate(' . round((float)($s['rotation'] ?? 0), 2) . ')">'
                . ($t !== '' ? '<title>' . s($t) . '</title>' : '') . $g . '</g>';
        }
        return $o === '' ? '' : '<svg class="vp-zonas no-print" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none">' . $o . '</svg>';
    }

    /** ['a12', 's34'] ligados a una marca: su lista de materiales o la liga directa a una actividad */
    public static function nodosDeMarca(array $s): array
    {
        $out = [];
        $m = is_array($s['material'] ?? null) ? $s['material'] : [];
        foreach ((array)($m['items'] ?? []) as $i) if (is_array($i) && (int)($i['id'] ?? 0) > 0) $out[(($i['tipo'] ?? '') === 'subactividad' ? 's' : 'a') . (int)$i['id']] = true;
        if (!empty($s['actividad_id'])) $out['a' . (int)$s['actividad_id']] = true;
        return array_map('strval', array_keys($out));
    }

    private static function geometria(array $s): string
    {
        $n = fn($k, $def = 0) => is_numeric($s[$k] ?? null) ? round((float)$s[$k], 2) : (float)$def;
        if (isset($s['points']) && is_array($s['points'])) {
            $p = array_map(fn($v) => round((float)$v, 2), array_values(array_filter($s['points'], 'is_numeric')));
            if (count($p) < 4) return '';
            $cerrada = in_array($s['type'] ?? '', ['polygon', 'area'], true);
            return '<' . ($cerrada ? 'polygon' : 'polyline class="vp-zona-linea"') . ' points="' . implode(' ', array_slice($p, 0, intdiv(count($p), 2) * 2)) . '"/>';
        }
        if ($n('rx') > 0 && $n('ry') > 0) return '<ellipse rx="' . $n('rx') . '" ry="' . $n('ry') . '"/>';
        if ($n('w') > 0 && $n('h') > 0) return '<rect width="' . $n('w') . '" height="' . $n('h') . '"/>';
        if ($n('size') > 0) return '<circle r="' . $n('size') . '"/>';
        if (($s['type'] ?? '') === 'text' && ($fs = $n('fontSize')) > 0) {
            $lin = explode("\n", (string)($s['text'] ?? ''));
            return '<rect width="' . ($n('boxW') ?: round(max(array_map('mb_strlen', $lin)) * $fs * 0.55, 2)) . '" height="' . round(count($lin) * $fs * 1.1, 2) . '"/>';
        }
        return '';
    }
}
