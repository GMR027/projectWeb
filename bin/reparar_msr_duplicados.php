<?php
// Unifica los renglones duplicados de los MSR: cuando un material está en un submittal y
// además tiene una copia manual en una partida, deja el renglón del submittal (conserva su
// status y fechas) y le pasa la partida y los datos capturados en la copia.
//
// Uso:
//   php bin/reparar_msr_duplicados.php                     (solo muestra lo que haría)
//   php bin/reparar_msr_duplicados.php --proyecto=18       (solo ese proyecto)
//   php bin/reparar_msr_duplicados.php --aplicar           (crea respaldo previo y aplica)
//
// Es idempotente. No borra renglones de submittals distintos: si un material está en dos
// paquetes, se conservan ambos y se avisa para revisarlo a mano.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/app.php';

use Model\MsrItem;
use Classes\RespaldoProyecto;

$db = $GLOBALS['db'];
$aplicar = in_array('--aplicar', $argv ?? [], true);
$soloProyecto = null;
foreach ($argv ?? [] as $a) {
    if (preg_match('/^--proyecto=(\d+)$/', $a, $m)) $soloProyecto = (int)$m[1];
    if ($a === '--ayuda' || $a === '-h') {
        print("Uso: php bin/reparar_msr_duplicados.php [--proyecto=ID] [--aplicar]\n");
        print("Sin --aplicar solo muestra el resumen (dry-run).\n");
        exit(0);
    }
}

/** @return array<int, array{id:int,nombre:string,proyecto_id:int,proyecto:string}> */
function msrs_objetivo(mysqli $db, ?int $proyecto): array
{
    $filtro = $proyecto ? " WHERE m.proyecto_id = $proyecto" : '';
    $res = $db->query("SELECT m.id, m.nombre, m.proyecto_id, p.nombre AS proyecto
        FROM msrs m JOIN proyectos p ON p.id = m.proyecto_id$filtro ORDER BY m.proyecto_id, m.id");
    $out = [];
    while ($r = $res->fetch_assoc()) {
        $out[] = ['id' => (int)$r['id'], 'nombre' => (string)$r['nombre'],
            'proyecto_id' => (int)$r['proyecto_id'], 'proyecto' => (string)$r['proyecto']];
    }
    return $out;
}

/** Secciones que solo existen en renglones y todavía no tienen registro en msr_partidas. */
function partidas_faltantes(mysqli $db, int $msrId): array
{
    $res = $db->query("SELECT seccion, MIN(orden) AS primera FROM msr_items
        WHERE msr_id = $msrId AND seccion <> '' GROUP BY seccion ORDER BY primera ASC, seccion ASC");
    $out = [];
    while ($r = $res->fetch_assoc()) {
        $t = $db->escape_string($r['seccion']);
        $ya = $db->query("SELECT id FROM msr_partidas WHERE msr_id = $msrId AND titulo = '$t' LIMIT 1");
        if (!$ya || !$ya->num_rows) $out[] = (string)$r['seccion'];
    }
    return $out;
}

$msrs = msrs_objetivo($db, $soloProyecto);
if (!$msrs) {
    print("No hay MSR para revisar.\n");
    exit(0);
}

print($aplicar ? "Reparando duplicados de MSR...\n\n" : "Dry-run: no se cambiará nada (usa --aplicar para guardar).\n\n");

// 1) Armar el plan completo antes de tocar nada (y antes de cualquier respaldo)
$plan = [];
$proyectos = [];
$avisos = [];
$totalFusiones = 0;
$totalPartidas = 0;
$totalMultiSub = 0;
foreach ($msrs as $m) {
    $mid = $m['id'];
    $res = $db->query("SELECT material_id, COUNT(*) n FROM msr_items WHERE msr_id = $mid
        GROUP BY material_id HAVING n > 1 ORDER BY material_id");
    $materiales = [];
    while ($r = $res->fetch_assoc()) $materiales[] = (int)$r['material_id'];

    $fusiones = [];
    foreach ($materiales as $matId) {
        $res = $db->query("SELECT id, submittal_id, seccion FROM msr_items
            WHERE msr_id = $mid AND material_id = $matId
            ORDER BY (submittal_id IS NOT NULL) DESC, (seccion <> '') DESC, orden ASC, id ASC");
        $filas = [];
        while ($r = $res->fetch_assoc()) $filas[] = $r;
        if (count($filas) < 2) continue;

        $subs = array_values(array_filter($filas, fn($f) => $f['submittal_id'] !== null));
        $manuales = array_values(array_filter($filas, fn($f) => $f['submittal_id'] === null));
        $canonico = (int)$filas[0]['id'];
        if ($subs) {
            $canonico = (int)$subs[0]['id'];
            if (count($subs) > 1) {
                $totalMultiSub++;
                $avisos[] = "MSR $mid · material $matId: está en " . count($subs) . " submittals; se conservan y se revisa a mano.";
            }
        }
        foreach ($manuales as $f) $fusiones[] = ['destino' => $canonico, 'origen' => (int)$f['id'], 'material' => $matId];
    }

    $partidas = partidas_faltantes($db, $mid);
    if (!$fusiones && !$partidas) continue;

    $plan[] = ['msr' => $m, 'fusiones' => $fusiones, 'partidas' => $partidas];
    $proyectos[$m['proyecto_id']] = $m['proyecto'];
    $totalFusiones += count($fusiones);
    $totalPartidas += count($partidas);
}

foreach ($avisos as $a) print("  aviso $a\n");
foreach ($plan as $p) {
    $m = $p['msr'];
    print("  " . ($aplicar ? 'aplicar' : 'pendiente') . " {$m['proyecto']} · {$m['nombre']}: "
        . count($p['fusiones']) . " copia(s), " . count($p['partidas']) . " partida(s) por registrar.\n");
    foreach ($p['fusiones'] as $f) {
        print("    " . ($aplicar ? 'fusionar' : 'fusionaría') . " material {$f['material']}: renglón {$f['origen']} → {$f['destino']}\n");
    }
    foreach ($p['partidas'] as $t) print("    " . ($aplicar ? 'registrar' : 'registraría') . " partida «{$t}»\n");
}

print("\nResumen: $totalFusiones copia(s) " . ($aplicar ? 'a fusionar' : 'por fusionar')
    . " · $totalPartidas partida(s) " . ($aplicar ? 'a registrar' : 'por registrar')
    . " · $totalMultiSub material(es) en más de un submittal.\n");

if (!$aplicar) {
    print("\nNo se guardó nada. Ejecuta con --aplicar para hacer los cambios (crea un respaldo previo).\n");
    exit(0);
}
if (!$plan) {
    print("No había nada que reparar.\n");
    exit(0);
}

// 2) Respaldo previo de cada proyecto afectado, antes de aplicar cambios
foreach ($proyectos as $pid => $nombre) {
    try {
        $archivo = RespaldoProyecto::crear($pid, 'previo');
        print("Respaldo previo de $nombre: $archivo\n");
    } catch (Throwable $e) {
        fwrite(STDERR, "No se pudo crear el respaldo de $nombre: " . $e->getMessage() . "\n");
        exit(1);
    }
}

// 3) Aplicar el plan
$hechas = 0;
$partidasHechas = 0;
foreach ($plan as $p) {
    $m = $p['msr'];
    $mid = (int)$m['id'];
    foreach ($p['fusiones'] as $f) {
        MsrItem::fusionar($f['destino'], $f['origen']);
        $hechas++;
    }
    foreach ($p['partidas'] as $t) {
        $esc = $db->escape_string($t);
        $orden = (int)$db->query("SELECT COALESCE(MAX(orden),-1)+1 FROM msr_partidas WHERE msr_id = $mid")->fetch_row()[0];
        $db->query("INSERT INTO msr_partidas (msr_id, titulo, color, orden) VALUES ($mid, '$esc', '', $orden)");
        $partidasHechas++;
    }
    \Classes\HistorialCambios::registrar((int)$m['proyecto_id'], 'msr', 'modificado',
        'Duplicados del MSR unificados: ' . count($p['fusiones']) . ' copia(s) manual(es) fusionada(s)'
        . ($p['partidas'] ? ' · ' . count($p['partidas']) . ' partida(s) registrada(s)' : ''),
        ['duplicados' => count($p['fusiones'])], ['duplicados' => 0], ['msr', $mid, $m['nombre']]);
}

// 4) Verificación final
$quedan = 0;
foreach (array_keys($proyectos) as $pid) {
    $res = $db->query("SELECT COUNT(*) FROM msr_items i JOIN msrs m ON m.id = i.msr_id
        WHERE m.proyecto_id = $pid AND i.submittal_id IS NULL AND EXISTS (
            SELECT 1 FROM msr_items x WHERE x.msr_id = i.msr_id AND x.material_id = i.material_id
            AND x.submittal_id IS NOT NULL)");
    $quedan += (int)$res->fetch_row()[0];
}
print("\nListo: $hechas copia(s) fusionada(s), $partidasHechas partida(s) registrada(s).\n");
print("Copias manuales que aún coinciden con un submittal: $quedan.\n");
if ($quedan) print("Revisa los avisos de materiales en más de un submittal.\n");
exit($quedan ? 1 : 0);
