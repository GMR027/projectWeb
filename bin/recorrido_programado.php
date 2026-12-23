<?php
// Recorrido automático de actividades vencidas sin iniciar. Uso (cron, una vez al día):
//   0 0 * * * php /ruta/al/proyecto/bin/recorrido_programado.php
// Opciones: --forzar (comprueba todos los proyectos activos aunque ya se hayan revisado hoy)
//           --proyecto=ID (solo ese proyecto)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/app.php';

use Classes\RecorridoAutomatico;

$forzar = in_array('--forzar', $argv ?? [], true);
$solo = null;
foreach ($argv ?? [] as $arg) {
    if (preg_match('/^--proyecto=(\d+)$/', $arg, $m)) $solo = (int)$m[1];
}
try {
    $n = RecorridoAutomatico::ejecutarSiToca($solo, $forzar, 'cron');
    echo '[' . date('c') . '] ' . ($n ? "Proyectos comprobados: $n" : 'Nada que hacer') . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('c') . '] Error: ' . $e->getMessage() . "\n");
    exit(1);
}
