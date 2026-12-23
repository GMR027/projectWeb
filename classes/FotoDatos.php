<?php

namespace Classes;

/**
 * Foto de los datos de un proyecto antes y después de un cambio, para deshacerlo tal cual: además de lo que se pidió cambiar
 * guarda lo que se movió como consecuencia (sucesoras reprogramadas, partidas recalculadas, instalación del MSR…).
 * Compara columna por columna: si alguien cambió después el mismo dato, esa fila se omite y se informa en lugar de pisarla.
 */
class FotoDatos
{
    use AccesoDb;

    private const DE_ACTIVIDAD = 'actividad_id IN (SELECT a.id FROM actividades a JOIN partidas p ON p.id = a.partida_id WHERE p.proyecto_id = {pid})';

    /** tabla => [llave primaria, filtro del proyecto, etiqueta] en el orden en que se pueden volver a insertar */
    private const TABLAS = [
        'partidas' => [['id'], 'proyecto_id = {pid}', 'partida'],
        'materiales' => [['id'], 'proyecto_id = {pid}', 'material'],
        'actividades' => [['id'], 'partida_id IN (SELECT id FROM partidas WHERE proyecto_id = {pid})', 'actividad'],
        'subactividades' => [['id'], self::DE_ACTIVIDAD, 'subactividad'],
        'restricciones' => [['id'], self::DE_ACTIVIDAD, 'restricción'],
        'restriccion_recordatorios' => [['id'], 'restriccion_id IN (SELECT r.id FROM restricciones r JOIN actividades a ON a.id = r.actividad_id JOIN partidas p ON p.id = a.partida_id WHERE p.proyecto_id = {pid})', 'recordatorio'],
        'actividad_dependencias' => [['id'], 'proyecto_id = {pid}', 'relación'],
        'subactividad_dependencias' => [['id'], 'proyecto_id = {pid}', 'relación'],
        'actividad_materiales' => [['actividad_id', 'material_id'], self::DE_ACTIVIDAD, 'vínculo de material'],
        'submittal_materiales' => [['submittal_id', 'material_id'], 'submittal_id IN (SELECT id FROM submittals WHERE proyecto_id = {pid})', 'vínculo de submittal'],
        'msr_items' => [['id'], 'proyecto_id = {pid}', 'renglón del MSR'],
        'calendario_festivos' => [['id'], 'proyecto_id = {pid}', 'día no hábil'],
        'actividad_avance' => [['actividad_id', 'fecha'], self::DE_ACTIVIDAD, 'registro de avance'],
        'punch_items' => [['id'], 'proyecto_id = {pid}', 'punch'],
        'rfis' => [['id'], 'proyecto_id = {pid}', 'RFI'],
        'bitacora' => [['id'], 'proyecto_id = {pid}', 'nota de bitácora'],
    ];
    /** Lo que se mueve al cambiar fechas o duraciones */
    public const PROGRAMA = ['partidas', 'actividades', 'subactividades', 'msr_items'];
    /** Columnas que la base actualiza sola: no cuentan como cambio */
    private const IGNORAR = ['actualizado'];

    /** @return array<string, array<string, array<string, ?string>>> tabla => clave => fila */
    public static function tomar(int $pid, ?array $tablas = null): array
    {
        $foto = [];
        foreach ($tablas ?? array_keys(self::TABLAS) as $t) {
            [$pk, $filtro] = self::TABLAS[$t];
            $foto[$t] = [];
            foreach (self::filas("SELECT * FROM $t WHERE " . str_replace('{pid}', (string)$pid, $filtro)) as $f) {
                $foto[$t][implode('-', array_map(fn($c) => $f[$c], $pk))] = $f;
            }
        }
        return $foto;
    }

    /**
     * Diferencia entre dos fotos: [{t, k, antes, despues}] solo con las columnas que cambiaron.
     * antes = null → la fila se creó; despues = null → la fila se borró.
     */
    public static function diferencia(array $antes, array $despues): array
    {
        $out = [];
        foreach ($antes as $t => $filas) {
            foreach ($filas as $k => $f) {
                $n = $despues[$t][$k] ?? null;
                if ($n === null) { $out[] = ['t' => $t, 'k' => (string)$k, 'antes' => $f, 'despues' => null]; continue; }
                if ($n === $f) continue;
                $a = $b = [];
                foreach ($f as $c => $v) if ($v !== $n[$c] && !in_array($c, self::IGNORAR, true)) { $a[$c] = $v; $b[$c] = $n[$c]; }
                if ($a) $out[] = ['t' => $t, 'k' => (string)$k, 'antes' => $a, 'despues' => $b];
            }
            foreach (array_diff_key($despues[$t] ?? [], $filas) as $k => $n) $out[] = ['t' => $t, 'k' => (string)$k, 'antes' => null, 'despues' => $n];
        }
        return $out;
    }

    /** ¿La fila sigue como la dejó el cambio? (null = ya no existe) */
    private static function actual(string $t, string $k): ?array
    {
        return self::filas("SELECT * FROM $t WHERE " . self::donde($t, $k))[0] ?? null;
    }

    private static function donde(string $t, string $k): string
    {
        $pk = self::TABLAS[$t][0];
        $v = count($pk) === 1 ? [$k] : explode('-', $k, count($pk));
        return implode(' AND ', array_map(fn($c, $x) => "$c = '" . self::esc($x) . "'", $pk, $v));
    }

    private static function nombre(array $d, ?array $fila): string
    {
        $f = ($fila ?? []) + ($d['antes'] ?? []) + ($d['despues'] ?? []);
        $n = trim((string)($f['codigo'] ?? '') . ' ' . (string)($f['nombre'] ?? $f['titulo'] ?? $f['asunto'] ?? $f['descripcion'] ?? ''));
        return self::TABLAS[$d['t']][2] . ($n !== '' ? ' «' . self::corto($n, 60) . '»' : '');
    }

    /** Filas de la diferencia que alguien volvió a cambiar después (índice => descripción) */
    public static function conflictos(array $dif): array
    {
        $out = [];
        foreach ($dif as $i => $d) {
            if (!isset(self::TABLAS[$d['t'] ?? ''])) continue;
            $f = self::actual($d['t'], $d['k']);
            if ($d['despues'] === null) { if ($f) $out[$i] = self::nombre($d, $f); continue; }
            // Una fila creada por el cambio se compara completa: si ya la completaron a mano no se borra
            if (!$f) { if ($d['antes'] !== null) $out[$i] = self::nombre($d, null) . ' (ya no existe)'; continue; }
            foreach ($d['despues'] as $c => $v) {
                if (in_array($c, self::IGNORAR, true) || !array_key_exists($c, $f)) continue;
                if ($f[$c] !== ($v === null ? null : (string)$v)) { $out[$i] = self::nombre($d, $f); break; }
            }
        }
        return $out;
    }

    /**
     * Deja los datos como estaban antes del cambio. Lo modificado después por alguien no se toca.
     * @return array{restauradas: int, omitidas: list<string>}
     */
    public static function restaurar(array $dif): array
    {
        $db = self::db();
        $malas = self::conflictos($dif);
        $orden = array_flip(array_keys(self::TABLAS));
        $n = 0;
        $val = fn($v) => $v === null ? 'NULL' : "'" . self::esc($v) . "'";
        // Primero se quita lo creado (de lo más dependiente a lo más general) y luego se repone lo borrado y lo cambiado
        $filas = array_filter($dif, fn($d, $i) => !isset($malas[$i]) && isset(self::TABLAS[$d['t'] ?? '']), ARRAY_FILTER_USE_BOTH);
        usort($filas, function ($a, $b) use ($orden) {
            $ca = $a['antes'] === null ? 0 : 1;
            $cb = $b['antes'] === null ? 0 : 1;
            return $ca !== $cb ? $ca <=> $cb : ($ca ? $orden[$a['t']] <=> $orden[$b['t']] : $orden[$b['t']] <=> $orden[$a['t']]);
        });
        foreach ($filas as $d) {
            $w = self::donde($d['t'], $d['k']);
            if ($d['antes'] === null) $db->query("DELETE FROM {$d['t']} WHERE $w");
            elseif ($d['despues'] === null) $db->query("INSERT INTO {$d['t']} (`" . implode('`, `', array_keys($d['antes'])) . '`) VALUES (' . implode(', ', array_map($val, $d['antes'])) . ')');
            else $db->query("UPDATE {$d['t']} SET " . implode(', ', array_map(fn($c, $v) => "`$c` = " . $val($v), array_keys($d['antes']), $d['antes'])) . " WHERE $w");
            $n++;
        }
        return ['restauradas' => $n, 'omitidas' => array_values($malas)];
    }
}
