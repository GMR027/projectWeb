<?php
// Completa la partida (seccion) de los renglones del MSR que quedaron sin grupo:
//   1) Si otro renglón del mismo material en el MSR ya tiene partida, la usa.
//   2) Si no, usa la partida más común de los demás renglones de su submittal en el MSR.
// Es idempotente y nunca cambia una partida ya asignada.
//
// Uso:
//   php bin/reparar_msr_secciones.php                          (solo muestra lo que haría)
//   php bin/reparar_msr_secciones.php --proyecto=18
//   php bin/reparar_msr_secciones.php --proyecto=18 --msr=5    (un MSR en específico)
//   php bin/reparar_msr_secciones.php --aplicar                (crea respaldo previo y aplica)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/app.php';

use Model\MsrItem;
use Classes\RespaldoProyecto;
use Classes\HistorialCambios;

$db = $GLOBALS['db'];
$aplicar = in_array('--aplicar', $argv ?? [], true);
$soloProyecto = null;
$soloMsr = null;
foreach ($argv ?? [] as $a) {
    if (preg_match('/^--proyecto=(\d+)$/', $a, $m)) $soloProyecto = (int)$m[1];
    if (preg_match('/^--msr=(\d+)$/', $a, $m)) $soloMsr = (int)$m[1];
    if ($a === '--ayuda' || $a === '-h') {
        print("Uso: php bin/reparar_msr_secciones.php [--proyecto=ID] [--msr=ID] [--aplicar]\n");
        print("Sin --aplicar solo muestra el resumen (dry-run).\n");
        exit(0);
    }
}

$where = ["i.seccion = ''", 'i.msr_id IS NOT NULL'];
if ($soloProyecto) $where[] = 'm.proyecto_id = ' . (int)$soloProyecto;
if ($soloMsr) $where[] = 'i.msr_id = ' . (int)$soloMsr;
$res = $db->query("SELECT i.id, i.msr_id, i.material_id, i.submittal_id, i.proyecto_id,
        m.nombre AS msr_nombre, p.nombre AS proyecto, mat.nombre AS material, mat.referencia,
        COALESCE(s.numero_submittal, '') AS submittal
    FROM msr_items i
    JOIN msrs m ON m.id = i.msr_id
    JOIN proyectos p ON p.id = m.proyecto_id
    JOIN materiales mat ON mat.id = i.material_id
    LEFT JOIN submittals s ON s.id = i.submittal_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY i.msr_id, i.orden, i.id");

$plan = [];
$proyectos = [];
while ($r = $res->fetch_assoc()) {
    $sec = MsrItem::seccionSugerida((int)$r['msr_id'], (int)$r['material_id'], $r['submittal_id'] !== null ? (int)$r['submittal_id'] : null, (int)$r['id']);
    if ($sec === '') continue;
    $mid = (int)$r['msr_id'];
    $plan[$mid]['msr'] = ['id' => $mid, 'nombre' => $r['msr_nombre'], 'proyecto_id' => (int)$r['proyecto_id'], 'proyecto' => $r['proyecto']];
    $plan[$mid]['cambios'][] = [
        'id' => (int)$r['id'], 'seccion' => $sec, 'material_id' => (int)$r['material_id'],
        'material' => (string)$r['material'], 'referencia' => (string)$r['referencia'], 'submittal' => (string)$r['submittal'],
    ];
    $proyectos[(int)$r['proyecto_id']] = (string)$r['proyecto'];
}
$sinSugerencia = (int)($db->query("SELECT COUNT(*) FROM msr_items i JOIN msrs m ON m.id = i.msr_id JOIN proyectos p ON p.id = m.proyecto_id
    WHERE i.seccion = '' AND i.msr_id IS NOT NULL"
    . ($soloProyecto ? ' AND m.proyecto_id = ' . (int)$soloProyecto : '')
    . ($soloMsr ? ' AND i.msr_id = ' . (int)$soloMsr : ''))->fetch_row()[0] ?? 0) - array_sum(array_map(fn($p) => count($p['cambios']), $plan));

$total = array_sum(array_map(fn($p) => count($p['cambios']), $plan));
print($aplicar ? "Reparando secciones vacías del MSR...\n\n" : "Dry-run: no se cambiará nada (usa --aplicar para guardar).\n\n");
foreach ($plan as $p) {
    $m = $p['msr'];
    print("  " . ($aplicar ? 'aplicar' : 'pendiente') . " {$m['proyecto']} · {$m['nombre']} (MSR #{$m['id']}): "
        . count($p['cambios']) . " renglón(es) sin partida.\n");
    foreach ($p['cambios'] as $c) {
        $quien = $c['submittal'] !== '' ? 'submittal ' . $c['submittal'] : 'sin submittal';
        print("    " . ($aplicar ? 'mover' : 'movería') . " renglón {$c['id']} ({$c['referencia']} {$c['material']}, $quien) → «{$c['seccion']}»\n");
    }
}
print("\nResumen: $total renglón(es) " . ($aplicar ? 'a completar' : 'por completar')
    . ($sinSugerencia > 0 ? " · $sinSugerencia sin partida inferible (revisar a mano)" : '') . ".\n");
if (!$aplicar) {
    print("\nNo se guardó nada. Ejecuta con --aplicar para hacer los cambios (crea un respaldo previo).\n");
    exit(0);
}
if (!$plan) { print("No había nada que reparar.\n"); exit(0); }

foreach ($proyectos as $pid => $nombre) {
    try {
        $archivo = RespaldoProyecto::crear($pid, 'previo');
        print("Respaldo previo de $nombre: $archivo\n");
    } catch (Throwable $e) {
        fwrite(STDERR, "No se pudo crear el respaldo de $nombre: " . $e->getMessage() . "\n");
        exit(1);
    }
}

$hechos = 0;
foreach ($plan as $p) {
    $m = $p['msr'];
    $mid = (int)$m['id'];
    foreach ($p['cambios'] as $c) {
        $sec = $db->escape_string($c['seccion']);
        $db->query("UPDATE msr_items SET seccion = '$sec' WHERE id = " . (int)$c['id'] . " AND seccion = ''");
        $hechos += $db->affected_rows > 0 ? 1 : 0;
    }
    HistorialCambios::registrar((int)$m['proyecto_id'], 'msr', 'modificado',
        'Partidas del MSR completadas: ' . count($p['cambios']) . ' renglón(es) sin partida',
        ['sin_partida' => count($p['cambios'])], ['sin_partida' => 0], ['msr', $mid, (string)$m['nombre']]);
}
print("Listo: $hechos renglón(es) con partida asignada.\n");
exit(0);
