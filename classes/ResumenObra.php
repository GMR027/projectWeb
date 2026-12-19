<?php

namespace Classes;

use Model\Proyecto;

/**
 * Resumen de la obra cada mañana (opción «Resumen de la obra» de Integraciones, proyectos.resumen_matutino):
 * a la hora RESUMEN_HORA (6 por defecto) manda por Telegram —evento resumen.matutino, que cada destino activa
 * con su casilla— el reporte ejecutivo del día que arma ReporteEjecutivo (clima, actividades de hoy y atrasadas,
 * restricciones con su detalle, recordatorios, materiales, punch list, órdenes de cambio, RFI, riesgos, contratos,
 * equipo y semáforo). Si el día no trae nada relevante, no manda nada.
 * Se ejecuta con cron (bin/resumen_programado.php) o, sin cron, al terminar la primera petición con sesión pasada
 * la hora (mismo patrón que ClimaAuto). Cada proyecto se resume una sola vez al día (proyectos.resumen_ultimo).
 */
class ResumenObra
{
    use AccesoDb;

    public static function hora(): int
    {
        $h = Telegram::env('RESUMEN_HORA');
        return $h !== '' && ctype_digit($h) && (int)$h <= 23 ? (int)$h : 6;
    }

    // ---------- cuándo toca ----------

    private static function marca(): string
    {
        return __DIR__ . '/../storage/resumen_obra.json';
    }

    private static function leerMarca(): array
    {
        $j = is_file(self::marca()) ? json_decode((string)@file_get_contents(self::marca()), true) : null;
        return is_array($j) ? $j : [];
    }

    /** ¿Ya pasó la hora y aún no se hace la corrida de hoy? (un reintento cada 30 min si falló) */
    public static function pendiente(): bool
    {
        if (!Telegram::configurado()) return false;
        if ((int)date('G') < self::hora()) return false;
        $m = self::leerMarca();
        return ($m['ok'] ?? '') !== date('Y-m-d') && time() - (int)($m['intento'] ?? 0) > 1800;
    }

    /** Corre si toca (o si se fuerza). Devuelve null si no tocaba o ya había otra corrida en marcha */
    public static function ejecutarSiToca(bool $forzar = false): ?array
    {
        $lock = @fopen(self::marca() . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return null;
        try {
            if (!$forzar && !self::pendiente()) return null;
            $r = self::ejecutar();
            $fallos = count(array_filter($r, fn($x) => !$x['ok']));
            @file_put_contents(self::marca(), json_encode(['intento' => time(), 'ok' => $fallos ? (self::leerMarca()['ok'] ?? '') : date('Y-m-d')]));
            return $r;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array<int, array{ok: bool, mensaje: string}> por proyecto con el resumen activo */
    public static function ejecutar(): array
    {
        $r = [];
        foreach (self::filas('SELECT id FROM proyectos WHERE resumen_matutino = 1') as $f) {
            $p = Proyecto::find((int)$f['id']);
            if ($p) $r[(int)$p->id] = self::procesar($p);
        }
        return $r;
    }

    // ---------- por proyecto ----------

    public static function activo(int $pid): bool
    {
        return (bool)(self::filas("SELECT resumen_matutino FROM proyectos WHERE id = $pid")[0]['resumen_matutino'] ?? 0);
    }

    public static function cambiarActivo(int $pid, bool $activo): void
    {
        self::db()->query('UPDATE proyectos SET resumen_matutino = ' . ($activo ? 1 : 0) . " WHERE id = $pid");
    }

    /** Manda el resumen de hoy (una vez al día; con $forzar se repite, para «Probar ahora»).
     *  @return array{ok: bool, mensaje: string} */
    public static function procesar(Proyecto $p, bool $forzar = false): array
    {
        $pid = (int)$p->id;
        $hoy = date('Y-m-d');
        $est = self::filas("SELECT resumen_ultimo FROM proyectos WHERE id = $pid")[0] ?? ['resumen_ultimo' => null];
        if (!$forzar && $est['resumen_ultimo'] === $hoy) return ['ok' => true, 'mensaje' => 'El resumen de hoy ya se envió.'];
        if (!self::tieneDestinoConEvento($pid)) {
            return ['ok' => true, 'mensaje' => 'Ningún destino de este proyecto tiene marcado el aviso «Resumen de la obra cada mañana» (márcalo en Avisos de un proyecto, arriba).'];
        }
        $texto = self::texto($p);
        self::db()->query("UPDATE proyectos SET resumen_ultimo = '$hoy' WHERE id = $pid");   // aunque hoy no haya novedad, no se vuelve a evaluar
        if ($texto === '') return ['ok' => true, 'mensaje' => 'Hoy no hay nada relevante que resumir (sin actividades ni pendientes).'];
        Telegram::aviso($pid, 'resumen.matutino', ['texto' => $texto]);
        return ['ok' => true, 'mensaje' => 'Resumen de hoy en cola de envío.'];
    }

    /** ¿Al menos un destino activo pidió este evento? */
    private static function tieneDestinoConEvento(int $pid): bool
    {
        return (bool)self::filas("SELECT 1 FROM telegram_destinos WHERE proyecto_id = $pid AND activo = 1 AND FIND_IN_SET('resumen.matutino', eventos) LIMIT 1");
    }

    /** Texto del resumen matutino (delegado al motor único ReporteEjecutivo); vacío si el día no trae nada relevante */
    public static function texto(Proyecto $p): string
    {
        return ReporteEjecutivo::texto($p, ['matutino' => true]);
    }
}
