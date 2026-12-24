<?php
// Sincroniza el seguimiento de pendientes de todos los proyectos (cierra los que ya no existen y abre los nuevos).
// Uso (cron, una vez al día; sin cron lo dispara la primera visita de un admin):
//   15 0 * * * php /ruta/al/proyecto/bin/seguimiento_programado.php
// Opciones: --forzar (corre aunque ya se haya hecho hoy).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/app.php';

use Classes\Seguimiento;

try {
    $r = Seguimiento::ejecutarSiToca(in_array('--forzar', $argv ?? [], true));
    if ($r === null) {
        echo '[' . date('c') . "] Nada que hacer (falta la migración, no toca o ya está hecho)\n";
        exit;
    }
    foreach ($r as $pid => $x) {
        echo '[' . date('c') . "] Proyecto $pid: " . ($x['ok'] ? '' : 'ERROR ') . $x['mensaje'] . "\n";
    }
    if (!$r) echo '[' . date('c') . "] No hay proyectos para sincronizar\n";
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('c') . '] Error: ' . $e->getMessage() . "\n");
    exit(1);
}
