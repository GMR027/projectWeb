<?php
// Repara los diseños de columnas para que muestren los campos personalizados que ya existen.
// Es idempotente: agrega los campos que falten y quita los de campos borrados; no toca valores.
// Uso: php bin/reparar_campos.php [--proyecto=ID]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/app.php';

use Classes\CamposPersonalizados;

$pid = 0;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--proyecto=(\d+)$/', $arg, $m)) $pid = (int)$m[1];
}

if ($pid > 0) {
    $n = CamposPersonalizados::sincronizarDisenos($pid);
    print("Proyecto $pid: {$n['listas']} campo(s) agregado(s) a listas, {$n['programa']} al programa.\n");
    exit(0);
}

$todo = CamposPersonalizados::sincronizarDisenosTodos();
$listas = 0;
$programa = 0;
foreach ($todo as $proyecto => $n) {
    $listas += (int)$n['listas'];
    $programa += (int)$n['programa'];
    if ($n['listas'] || $n['programa']) print("Proyecto $proyecto: {$n['listas']} a listas, {$n['programa']} al programa.\n");
}
print('Listo. ' . count($todo) . " proyecto(s): $listas campo(s) agregado(s) a listas y $programa al programa.\n");
exit(0);
