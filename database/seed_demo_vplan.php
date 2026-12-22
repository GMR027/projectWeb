<?php
/**
 * Láminas del Vplan del proyecto DEMO con los planos de database/demo_planos.
 *
 *   php database/seed_demo_vplan.php
 *
 * - Cambia los planos, las zonas de avance y el acomodo de «Vplan · NEXO Data Campus · Nave A» (planta, corte, alzado,
 *   patio, instalaciones, detalles, acabados y localización) y liga las zonas con su actividad en el Mapa de avance.
 * - Crea (o recrea) «Vplan · Restauración de teatro» con planos históricos de dominio público.
 * Solo toca el Vplan y el Mapa de avance del proyecto DEMO; se puede ejecutar varias veces. seed_demo_herramientas.php lo ejecuta.
 * Origen de los planos: docs/web-extras.md.
 */
require_once __DIR__ . '/../includes/app.php';
if (PHP_SAPI !== 'cli') exit;

(function (): void {
    global $db;
    $proyecto = \Model\Proyecto::where('codigo', 'DEMO');
    if (!$proyecto) die("No existe el proyecto DEMO. Ejecuta primero php database/seed_demo.php\n");
    $pid = (int)$proyecto->id;
    $q = function (string $sql) use ($db) {
        if (!$db->query($sql)) throw new RuntimeException($db->error . "\n" . $sql);
        return (int)$db->insert_id;
    };
    $filas = fn(string $sql) => $db->query($sql)->fetch_all(MYSQLI_ASSOC);
    $str = fn($v) => $v === null ? 'NULL' : "'" . $db->real_escape_string((string)$v) . "'";
    $dir = __DIR__ . '/demo_planos';
    $marcas = json_decode((string)file_get_contents("$dir/marcas.json"), true) ?: [];
    $sube = function (string $clave) use ($dir): string {
        $n = is_file("$dir/$clave.jpg") ? \Classes\Imagenes::guardarGrande("$dir/$clave.jpg", 3000) : null;
        if (!$n) throw new RuntimeException("No se pudo guardar el plano «{$clave}»");
        return $n;
    };
    $act = fn(string $cod): int => (int)($filas("SELECT a.id FROM actividades a JOIN partidas p ON p.id = a.partida_id WHERE p.proyecto_id = $pid AND a.codigo = {$str($cod)}")[0]['id'] ?? 0);
    $borraImagenes = function (int $lam, bool $plano = true) use ($filas): void {
        $l = $filas("SELECT plano, marcas_png FROM vplan_laminas WHERE id = $lam")[0] ?? [];
        \Classes\Imagenes::eliminarVplan($l['marcas_png'] ?? null);
        if ($plano) \Classes\Imagenes::eliminarVplan($l['plano'] ?? null);
    };
    $x = fn(float $cm) => round($cm / 43.2 * 100, 3);
    $y = fn(float $cm) => round($cm / 27.9 * 100, 3);
    $blk = function (int $lam, string $tipo, array $r, array $cfg = [], int $z = 10) use ($x, $y): void {
        $b = new \Model\VplanBloque(['lamina_id' => $lam, 'tipo' => $tipo, 'x' => $x($r[0]), 'y' => $y($r[1]), 'w' => $x($r[2]), 'h' => $y($r[3]), 'z' => $z]);
        $b->setConfig($cfg);
        $b->guardar();
    };
    $ponPlano = function (int $lam, string $clave) use ($q, $str, $sube, $marcas, $borraImagenes): void {
        $plano = $sube($clave);
        $m = $marcas[$clave] ?? null;
        $png = $m ? $sube("$clave-marcas") : null;
        $borraImagenes($lam);
        $q("UPDATE vplan_laminas SET plano = {$str($plano)}, marcas_png = {$str($png)}, marcas_json = " . ($m ? $str(json_encode($m, JSON_UNESCAPED_UNICODE)) : 'NULL') . " WHERE id = $lam");
    };

    // ------------------------------------------------------------ 1. Nave A: planos nuevos y acomodo
    echo "Vplan del demo: Nave A...\n";
    $lam = [];
    foreach ($filas("SELECT l.id, l.titulo FROM vplan_laminas l JOIN vplan_paquetes p ON p.id = l.paquete_id WHERE l.proyecto_id = $pid AND p.nombre = 'Vplan · NEXO Data Campus · Nave A'") as $l) $lam[$l['titulo']] = (int)$l['id'];
    $partida = fn(string $cod): int => (int)($filas("SELECT id FROM partidas WHERE proyecto_id = $pid AND codigo = {$str($cod)}")[0]['id'] ?? 0);
    $tareas = fn(string $cod, string $t) => ['fuentes' => [['partida' => $partida($cod), 'actividades' => null]], 'seq' => 'continuo', 'titulo' => $t];
    $tabla = fn(string $interno): int => (int)($filas("SELECT id FROM vplan_tablas WHERE proyecto_id = $pid AND nombre_interno = {$str($interno)} ORDER BY id DESC LIMIT 1")[0]['id'] ?? 0);
    // título => [plano, bloques: tipo => [x, y, ancho, alto] en cm, y bloques adicionales]
    $diseno = [
        'PLANTA ARQUITECTÓNICA · SALA BLANCA' => ['planta', ['plano' => [1, 3.6, 27.4, 14.8], 'texto' => [29, 3.6, 13.2, 4.2], 'tabla' => [29, 8, 13.2, 7], 'restricciones' => [29, 15.4, 13.2, 5], 'schedule' => [29, 21, 13.2, 4.8]],
            [['tareas', [1, 18.8, 27.4, 7.2], $tareas('3.0', 'ESTRUCTURA')]]],
        'CORTE TRANSVERSAL A-A · SALA BLANCA' => ['corte', ['plano' => [1, 3.6, 41.2, 11.3], 'tabla' => [1, 15.4, 22.6, 6]],
            [['imagen', [24.4, 15.2, 17.8, 10.6], ['archivo' => 'modelo', 'nombre' => 'Modelo · avance al corte', 'alinear' => 'centro']],
             ['texto', [1, 21.2, 22.6, 4.6], ['texto' => "NOTAS DEL CORTE\n• Piso técnico a +0.72 m sobre losa; paso libre para agua helada y charolas.\n• Ductería principal bajo la cuerda inferior de la armadura (+6.50 m).\n• Verificar niveles en obra antes de fabricar soportes.", 'tamano' => 8, 'color' => '#334155', 'alinear' => 'izquierda']]]],
        'ALZADO SUR · MURO CORTINA' => ['alzado', ['plano' => [1, 3.6, 41.2, 11.3], 'tabla' => [1, 15.4, 12.4, 7.6], 'texto' => [14, 15.4, 9.8, 8.4], 'schedule' => [1, 21.6, 12.4, 4.4]],
            [['imagen', [24.4, 15.4, 17.8, 9], ['archivo' => 'acceso', 'nombre' => 'Vista del acceso', 'alinear' => 'centro']]]],
        'PLANTA DE EQUIPOS · PATIO DE ENFRIAMIENTO' => ['patio', ['plano' => [1, 3.6, 24.6, 16.8], 'tabla' => [26.2, 3.8, 16, 6.6], 'restricciones' => [26.2, 10.8, 16, 2.6], 'tareas' => [26.2, 13.8, 16, 6.6], 'schedule' => [26.2, 20.8, 16, 5]],
            [['tabla', [1, 20.8, 24.6, 5], ['tabla_id' => $tabla('Demo · Secundarias patio')]]]],
        'PLANTA DE INSTALACIONES · HVAC, ELÉCTRICA Y DATOS' => ['instalaciones', ['plano' => [1, 3.6, 41.2, 22.2]], []],
        'DETALLES CONSTRUCTIVOS' => ['detalles', ['plano' => [1, 3.6, 41.2, 15.3], 'texto' => [1, 18.8, 30, 7.4], 'schedule' => [32, 19.2, 10.2, 5.6]], []],
        'MATERIALES Y ACABADOS' => ['acabados', [], []],
        'PLANO DE LOCALIZACIÓN Y LOGÍSTICA' => ['localizacion', ['plano' => [1, 3.8, 30, 18.8]], []],
    ];
    foreach ($diseno as $titulo => [$clave, $mover, $extra]) {
        $id = $lam[$titulo] ?? 0;
        if (!$id) { echo "  (sin lámina «{$titulo}»)\n"; continue; }
        $ponPlano($id, $clave);
        // Los bloques que añade este script llevan config.demo_vplan: así se retiran al repetirlo
        foreach (\Model\VplanBloque::deLamina($id) as $b) {
            $c = $b->config();
            if (empty($c['demo_vplan'])) continue;
            if ($b->tipo === 'imagen') \Classes\Imagenes::eliminarVplan($c['archivo'] ?? null);
            $q('DELETE FROM vplan_bloques WHERE id = ' . (int)$b->id);
        }
        foreach ($mover as $tipo => $r) {
            // La tabla de restricciones la crea y la llena el sistema: se acomoda aparte de la tabla propia de la lámina
            $auto = 'JSON_UNQUOTE(JSON_EXTRACT(config_json, \'$.tabla_id\')) IN (SELECT id FROM vplan_tablas WHERE auto_generada = 1)';
            $cual = match ($tipo) { 'restricciones' => "tipo = 'tabla' AND $auto", 'tabla' => "tipo = 'tabla' AND NOT ($auto)", default => "tipo = '$tipo'" };
            $q("UPDATE vplan_bloques SET x = {$x($r[0])}, y = {$y($r[1])}, w = {$x($r[2])}, h = {$y($r[3])} WHERE lamina_id = $id AND $cual");
        }
        foreach ($extra as $i => [$tipo, $r, $cfg]) {
            if ($tipo === 'tabla') {
                if (!$cfg['tabla_id']) continue;
                $q("INSERT IGNORE INTO vplan_lamina_tablas (lamina_id, tabla_id, orden) VALUES ($id, {$cfg['tabla_id']}, 2)");
            }
            if ($tipo === 'imagen') $cfg['archivo'] = $sube($cfg['archivo']);
            $q("INSERT INTO vplan_bloques (lamina_id, tipo, x, y, w, h, z, config_json) VALUES ($id, '$tipo', {$x($r[0])}, {$y($r[1])}, {$x($r[2])}, {$y($r[3])}, " . (30 + $i) . ', ' . $str(json_encode($cfg + ['demo_vplan' => 1], JSON_UNESCAPED_UNICODE)) . ')');
        }
        $q("UPDATE vplan_bloques SET config_json = REPLACE(config_json, 'Sala blanca de 48 racks en 4 pods', 'Sala blanca de 304 racks en 4 pods') WHERE lamina_id = $id AND tipo = 'texto'");
        if ($clave !== 'acabados') $q("UPDATE vplan_bloques SET config_json = JSON_SET(config_json, '$.tamano', 11) WHERE lamina_id = $id AND tipo = 'texto'");
    }

    // ------------------------------------------------------------ 2. Mapa de avance: cada capa con su actividad
    $q("DELETE m FROM mapa_avance_capas m JOIN vplan_laminas l ON l.id = m.lamina_id WHERE l.proyecto_id = $pid");
    $q("DELETE FROM mapa_avance_instantaneas WHERE proyecto_id = $pid");
    foreach ([['PLANTA ARQUITECTÓNICA · SALA BLANCA', 'cubierta', '3.5'], ['ALZADO SUR · MURO CORTINA', 'cortina', '4.2'],
        ['PLANTA DE INSTALACIONES · HVAC, ELÉCTRICA Y DATOS', 'ducteria', '7.1'], ['PLANTA DE INSTALACIONES · HVAC, ELÉCTRICA Y DATOS', 'charolas', '8.1']] as [$t, $capa, $cod]) {
        if (($lam[$t] ?? 0) && $act($cod)) $q("INSERT IGNORE INTO mapa_avance_capas (proyecto_id, lamina_id, capa_id, actividad_id) VALUES ($pid, {$lam[$t]}, '$capa', {$act($cod)})");
    }
    $calc = \Classes\MapaAvance::calcular($proyecto);
    foreach ([0, 7, 14, 21] as $dias) {   // historia semanal: el avance crece hasta hoy
        $c = $calc;
        foreach ($c['actividades'] as &$a) foreach ($a['laminas'] as &$l) if ($l['pct'] !== null) $l['pct'] = max(0, round((float)$l['pct'] - $dias * 1.2, 2));
        unset($a, $l);
        \Classes\MapaAvance::instantanea($proyecto, $c, date('Y-m-d', strtotime("-$dias days")));
    }

    // ------------------------------------------------------------ 3. Teatro histórico
    echo "Vplan del demo: teatro histórico...\n";
    $nombre = 'Vplan · Restauración de teatro';
    foreach ($filas("SELECT l.id FROM vplan_laminas l JOIN vplan_paquetes p ON p.id = l.paquete_id WHERE p.proyecto_id = $pid AND p.nombre = {$str($nombre)}") as $l) {
        $borraImagenes((int)$l['id']);
        foreach (\Model\VplanBloque::deLamina((int)$l['id']) as $b) if ($b->tipo === 'imagen') \Classes\Imagenes::eliminarVplan($b->config()['archivo'] ?? null);
    }
    $q("DELETE FROM vplan_paquetes WHERE proyecto_id = $pid AND nombre = {$str($nombre)}");
    $q("DELETE FROM vplan_tablas WHERE proyecto_id = $pid AND nombre_interno LIKE 'Demo · Teatro%'");
    $paq = $q("INSERT INTO vplan_paquetes (proyecto_id, nombre, orden) VALUES ($pid, {$str($nombre)}, 2)");
    $nuevaTabla = function (string $titulo, string $interno, array $cols, array $datos) use ($q, $str, $pid): int {
        $id = $q("INSERT INTO vplan_tablas (proyecto_id, titulo, nombre_interno, tipo, columnas_json) VALUES ($pid, {$str($titulo)}, {$str($interno)}, 'otro', {$str(json_encode($cols, JSON_UNESCAPED_UNICODE))})");
        foreach ($datos as $i => $f) {
            $d = [];
            foreach ($f as $j => $v) $d["c$j"] = $v;
            $q("INSERT INTO vplan_tabla_filas (tabla_id, orden, datos) VALUES ($id, $i, {$str(json_encode($d, JSON_UNESCAPED_UNICODE))})");
        }
        return $id;
    };
    $credito = "Plano histórico: Sailors' Snug Harbor Music Hall, HABS NY-6116, Library of Congress (dominio público). Las zonas y tablas son un ejemplo.";
    $teatro = [
        ['PLANTA BAJA · PISO Y NIVELACIÓN', 'teatro-planta', [1, 3.6, 31, 20], [32.6, 3.8, 9.6, 10],
            $nuevaTabla('FRENTES DE PISO', 'Demo · Teatro · Piso', ['Zona', 'Trabajo', '%'], [['Escenario', 'Duela y nivelación', '100'], ['Vestíbulo', 'Mosaico original', '100'], ['Butacas', 'Firme y pendiente', '55'], ['Fondo de sala', 'Demolición de firme', '0'], ['Servicios', 'Instalación nueva', '20']]),
            [32.6, 10.6, 9.6, 6.4], "QUÉ SIGUE\n• Terminar firme de butacas antes de recibir la estructura del balcón.\n• Proteger el mosaico del vestíbulo.\n• Confirmar trazo de la pendiente con el cliente."],
        ['CORTE LONGITUDINAL · CUBIERTA Y BALCÓN', 'teatro-corte', [1, 3.6, 32.4, 19.2], [33.8, 3.8, 8.4, 9.4],
            $nuevaTabla('CUBIERTA Y BALCÓN', 'Demo · Teatro · Cubierta', ['Elemento', 'Estado'], [['Armaduras sur', 'Reparadas'], ['Tablazón sur', 'Terminada'], ['Armaduras norte', 'En proceso'], ['Impermeabilización', 'Pendiente'], ['Refuerzo de balcón', 'Bloqueado']]),
            [33.8, 9.8, 8.4, 5.6], "RESTRICCIÓN ACTIVA\n• El refuerzo del balcón espera el cálculo estructural.\n• Mientras tanto, avanza la cubierta norte."],
        ['FACHADA NORTE · CANTERA Y PÓRTICO', 'teatro-fachada', [1, 3.6, 24, 18.3], [26, 16.6, 16.2, 5.6],
            $nuevaTabla('CANTERA Y PÓRTICO', 'Demo · Teatro · Fachada', ['Elemento', 'Tratamiento', 'Estado'], [['Columnas', 'Limpieza y resane', 'Terminado'], ['Accesos', 'Carpintería original', 'Terminado'], ['Frontón', 'Limpieza de cantera', 'En proceso'], ['Linternilla', 'Revisión de sellos', 'Pendiente']]),
            [1, 22.6, 24, 2.6], "Andamio del frontón autorizado. Retiro programado al terminar la limpieza."],
    ];
    foreach ($teatro as $i => [$titulo, $clave, $rPlano, $rTabla, $tid, $rTexto, $texto]) {
        $id = $q("INSERT INTO vplan_laminas (proyecto_id, paquete_id, titulo, supervisor, ancho_mm, alto_mm, preset, recovery_n, restr_auto, orden, grupo)
            VALUES ($pid, $paq, {$str($titulo)}, 'Valeria Sotomayor', 432, 279, 'tabloide', 0, 0, " . ($i + 1) . ", 'Restauración')");
        $ponPlano($id, $clave);
        $blk($id, 'titulo', [1, 0.8, 32, 2.6], ['alinear' => 'izquierda', 'texto' => "RESTAURACIÓN DE TEATRO\n$titulo"], 1);
        $blk($id, 'logo', [33.9, 0.8, 8.2, 2.6], ['cual' => 'empresa', 'alinear' => 'derecha'], 2);
        $blk($id, 'plano', $rPlano, [], 5);
        $blk($id, 'tabla', $rTabla, ['tabla_id' => $tid], 10);
        $q("INSERT IGNORE INTO vplan_lamina_tablas (lamina_id, tabla_id, orden) VALUES ($id, $tid, 1)");
        $blk($id, 'texto', $rTexto, ['texto' => $texto, 'tamano' => 12, 'color' => '#334155', 'alinear' => 'izquierda'], 11);
        if ($clave === 'teatro-fachada') $blk($id, 'imagen', [26, 3.6, 16.2, 12.2], ['archivo' => $sube('teatro-corte-b'), 'nombre' => 'Corte B-B', 'alinear' => 'centro'], 12);
        $blk($id, 'texto', [1, 25.5, 41.2, 0.7], ['texto' => $credito, 'tamano' => 6.5, 'color' => '#64748b', 'alinear' => 'izquierda'], 13);
        $blk($id, 'supervisor', [1, 26.4, 20, 0.7], [], 90);
        $blk($id, 'fecha', [21.2, 26.4, 20.9, 0.7], [], 91);
    }
    echo "Listo: láminas del Vplan del demo actualizadas.\n";
})();
