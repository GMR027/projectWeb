<?php
// Renumera 1..N el orden de las láminas de cada Vplan.
// Por defecto junta las láminas por grupo (orden de grupos por su primera aparición) y
// conserva el orden dentro de cada grupo; así la Galería, la Lista y el PDF coinciden.
// Con --sin-grupos solo limpia huecos y duplicados respetando el orden global actual.
//
// Uso:
//   php bin/reparar_vplan_orden.php
//   php bin/reparar_vplan_orden.php --paquete=1
//   php bin/reparar_vplan_orden.php --sin-grupos
// Es idempotente: se puede volver a ejecutar sin efectos adversos.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/app.php';

use Model\VplanLamina;
use Model\VplanPaquete;

$soloPaquete = null;
$porGrupos = true;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--paquete=(\d+)$/', $arg, $m)) $soloPaquete = (int)$m[1];
    elseif ($arg === '--sin-grupos') $porGrupos = false;
}

try {
    $paquetes = VplanPaquete::consultarSQL("SELECT * FROM vplan_paquetes ORDER BY proyecto_id, orden, id");
} catch (\Throwable $e) {
    fwrite(STDERR, "No se pudo leer vplan_paquetes: {$e->getMessage()}\n");
    exit(1);
}
if ($soloPaquete !== null) {
    $paquetes = array_values(array_filter($paquetes, fn($p) => (int)$p->id === $soloPaquete));
}

if (!$paquetes) {
    print($soloPaquete !== null ? "No existe el Vplan #$soloPaquete.\n" : "No hay Vplan para normalizar.\n");
    exit(0);
}

$total = 0;
foreach ($paquetes as $p) {
    $n = $porGrupos
        ? VplanLamina::normalizarPorGrupos((int)$p->id)
        : VplanLamina::normalizarOrden((int)$p->id);
    $total += $n;
    printf("  ok   Vplan #%d «%s»: %d lámina(s)%s\n", (int)$p->id, (string)$p->nombre, $n, $porGrupos ? ' por grupos' : '');
}
print("Listo: $total lámina(s) renumeradas.\n");
