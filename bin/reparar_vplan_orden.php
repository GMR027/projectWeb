<?php
// Renumera 1..N el orden de las láminas de cada Vplan respetando el orden actual.
// Limpia huecos y duplicados que dejó el guardado del orden (galería) sin cambiar el orden visible.
//
// Uso: php bin/reparar_vplan_orden.php
// Es idempotente: se puede volver a ejecutar sin efectos adversos.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/app.php';

use Model\VplanLamina;
use Model\VplanPaquete;

try {
    $paquetes = VplanPaquete::consultarSQL("SELECT * FROM vplan_paquetes ORDER BY proyecto_id, orden, id");
} catch (\Throwable $e) {
    fwrite(STDERR, "No se pudo leer vplan_paquetes: {$e->getMessage()}\n");
    exit(1);
}

if (!$paquetes) {
    print("No hay Vplan para normalizar.\n");
    exit(0);
}

$total = 0;
foreach ($paquetes as $p) {
    $n = VplanLamina::normalizarOrden((int)$p->id);
    $total += $n;
    printf("  ok   Vplan #%d «%s»: %d lámina(s)\n", (int)$p->id, (string)$p->nombre, $n);
}
print("Listo: $total lámina(s) renumeradas.\n");
