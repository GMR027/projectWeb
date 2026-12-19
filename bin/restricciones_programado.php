<?php
// Recordatorios de restricciones (campana + Telegram) y clima diario de restricciones activas.
// Cron sugerido (todos los días a las 8:00): 0 8 * * * php /ruta/al/proyecto/bin/restricciones_programado.php
// Opciones: --forzar (corre ahora aunque no toque o ya se haya hecho hoy).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/app.php';

use Classes\RestriccionesAvisos;
use Classes\Telegram;

try {
    $r = RestriccionesAvisos::ejecutarSiToca(in_array('--forzar', $argv ?? [], true));
    if ($r === null) { echo '[' . date('c') . "] Nada que hacer (no toca o ya está hecho)\n"; exit; }
    echo '[' . date('c') . '] ' . $r['mensaje'] . "\n";
    Telegram::vaciar();
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('c') . '] Error: ' . $e->getMessage() . "\n");
    exit(1);
}
