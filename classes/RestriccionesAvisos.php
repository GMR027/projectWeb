<?php

namespace Classes;

use Model\Proyecto;
use Model\Restriccion;

/**
 * Proceso diario de restricciones:
 *  - envía por Telegram los recordatorios vencidos/hoy (una sola vez cada uno),
 *  - actualiza el clima diario de las restricciones de tipo Clima activas,
 *  - deja registro en la línea de tiempo de la restricción.
 * Se ejecuta con cron (bin/restricciones_programado.php) o, sin cron, al terminar
 * la primera petición de un administrador después de la hora configurada.
 */
class RestriccionesAvisos
{
    use AccesoDb;

    public static function hora(): int
    {
        $h = Telegram::env('RESTRICCIONES_HORA');
        return $h !== '' && ctype_digit($h) && (int)$h <= 23 ? (int)$h : 8;
    }

    private static function marca(): string
    {
        return __DIR__ . '/../storage/restricciones_avisos.json';
    }

    private static function leerMarca(): array
    {
        $j = is_file(self::marca()) ? json_decode((string)@file_get_contents(self::marca()), true) : null;
        return is_array($j) ? $j : [];
    }

    public static function pendiente(): bool
    {
        if ((int)date('G') < self::hora()) return false;
        $m = self::leerMarca();
        return ($m['ok'] ?? '') !== date('Y-m-d') && time() - (int)($m['intento'] ?? 0) > 1800;
    }

    /** @return array{ok:bool, recordatorios:int, climas:int, mensaje:string}|null */
    public static function ejecutarSiToca(bool $forzar = false): ?array
    {
        $lock = @fopen(self::marca() . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return null;
        try {
            if (!$forzar && !self::pendiente()) return null;
            $r = self::ejecutar();
            @file_put_contents(self::marca(), json_encode(['intento' => time(), 'ok' => $r['ok'] ? date('Y-m-d') : (self::leerMarca()['ok'] ?? '')]));
            return $r;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array{ok:bool, recordatorios:int, climas:int, mensaje:string} */
    public static function ejecutar(): array
    {
        $enviados = 0;
        $climas = 0;
        try {
            foreach (Restricciones::recordatoriosPorEnviar() as $rec) {
                $pid = (int)$rec['proyecto_id'];
                $rid = (int)$rec['restriccion_id'];
                $datos = [
                    'id' => $rid,
                    'recordatorio_id' => (int)$rec['id'],
                    'tipo' => (string)($rec['tipo_nombre'] ?? ''),
                    'codigo' => (string)($rec['codigo'] ?? ''),
                    'descripcion' => (string)($rec['descripcion'] ?? ''),
                    'mensaje' => (string)($rec['mensaje'] ?? ''),
                    'fecha' => (string)($rec['fecha'] ?? ''),
                    'actividad' => trim(($rec['act_codigo'] ?? '') . ' ' . ($rec['act_nombre'] ?? '')),
                    'fecha_limite' => (string)($rec['fecha_limite'] ?? ''),
                    'responsable_id' => (int)($rec['responsable_id'] ?? 0),
                    'responsable' => (string)($rec['responsable_texto'] ?? ''),
                ];
                if (Telegram::configurado()) {
                    Telegram::aviso($pid, 'restriccion.recordatorio', $datos);
                    if (!empty($datos['responsable_id'])) {
                        Telegram::avisoResponsable($pid, (int)$datos['responsable_id'], 'restriccion.recordatorio', $datos);
                    }
                }
                Restricciones::evento($rid, $pid, 'recordatorio', 'Recordatorio ' . formatear_fecha($datos['fecha'], 'd/m/Y') . ' mostrado en la campana' . (Telegram::configurado() ? ' y enviado a Telegram' : ''), ['nombre' => 'Sistema']);
                Restricciones::marcarRecordatorioEnviado((int)$rec['id']);
                $enviados++;
            }
        } catch (\Throwable $e) {
            error_log('Recordatorios de restricciones: ' . $e->getMessage());
        }
        try {
            $climas = self::actualizarClimas();
        } catch (\Throwable $e) {
            error_log('Clima de restricciones: ' . $e->getMessage());
        }
        return ['ok' => true, 'recordatorios' => $enviados, 'climas' => $climas,
            'mensaje' => $enviados . ' recordatorio(s) procesado(s), ' . $climas . ' clima(s) actualizado(s).'];
    }

    /** Guarda la foto diaria del clima de las restricciones activas de tipo Clima (si falta la de hoy) */
    public static function actualizarClimas(): int
    {
        $hoy = date('Y-m-d');
        $n = 0;
        foreach (Restricciones::climasActivos() as $fila) {
            $rid = (int)$fila['id'];
            $tiene = (int)(self::filas("SELECT COUNT(*) n FROM restriccion_clima WHERE restriccion_id = $rid AND fecha = '$hoy'")[0]['n'] ?? 0);
            if ($tiene > 0) continue;
            $r = new Restriccion($fila);
            $p = Proyecto::find(Restricciones::proyectoIdDe($r));
            if (!$p) continue;
            $res = Restricciones::guardarClima($r, $p, ['nombre' => 'Sistema'], $hoy);
            if (!empty($res['ok'])) $n++;
        }
        return $n;
    }
}
