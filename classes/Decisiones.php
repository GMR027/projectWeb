<?php

namespace Classes;

use Model\Proyecto;

/**
 * «¿Qué decido hoy?»: junta en casos por actividad lo que está repartido entre las herramientas de IA (CentroIA::pendientes), los
 * pendientes de obra (Seguimiento) y lo que se resuelve en su propia pantalla (Programador, Ensamblador, borradores e informes por aplicar).
 * El orden y sus razones los calcula el sistema, sin IA. No tiene tablas propias: cada cosa se resuelve en la clase de su herramienta;
 * lo que se acepta de un caso va en una sola transacción (o todo o nada) y se anota en ia_ordenes para deshacerlo completo.
 */
class Decisiones
{
    use AccesoDb;

    private const CLASES = ['inconsistencias' => Inconsistencias::class, 'materiales' => AnalisisMateriales::class];
    /** En qué orden se aplican: primero lo que desbloquea, luego avance, calendario, fechas, relaciones y al final textos */
    private const ORDEN = ['resolver_restriccion' => 0, 'marcar_comprado' => 1, 'ajustar_progreso' => 2, 'sincronizar_status' => 3, 'agregar_dia_no_habil' => 4, 'ajustar_duracion' => 5, 'ajustar_fechas' => 5,
        'quitar_dependencia' => 6, 'agregar_dependencia' => 7, 'recalcular_partida' => 8];
    /** Afirman algo que pasó en obra: nunca salen marcadas de entrada */
    private const SIN_MARCAR = ['resolver_restriccion', 'marcar_comprado'];
    /** Pendiente de obra y regla que dicen lo mismo de la misma cosa: se queda la propuesta, que además lo resuelve */
    private const MISMO = ['resolver_restriccion' => ['restriccion', 'restriccion_id'], 'vencida' => ['actividad', 'actividad_id']];
    private const PESO = ['critica' => 40, 'alta' => 25, 'media' => 10, 'baja' => 3];
    private const HORIZONTE = 21;   // días que mira la predicción de atrasos
    private const MAX_EXTERNAS = 12;

    /** Qué dato cambia una propuesta: dos con el mismo son alternativas. Fechas y duración son el mismo dato (una recalcula la otra) */
    public static function dato(array $x): string
    {
        $p = (array)($x['params'] ?? []);
        $a = (string)($x['accion'] ?? 'nota');
        $propio = $x['herramienta'] . ':' . $x['id'];
        return match ($a) {
            'ajustar_fechas', 'ajustar_duracion' => 'fechas:' . (int)($p['actividad_id'] ?? 0),
            'ajustar_progreso' => 'avance:' . (int)($p['actividad_id'] ?? 0),
            'renombrar_actividad', 'editar_descripcion', 'sincronizar_status' => $a . ':' . (int)($p['actividad_id'] ?? 0),
            'renombrar_material', 'marcar_comprado', 'sincronizar_msr_material' => $a . ':' . (int)($p['material_id'] ?? 0),
            'resolver_restriccion' => $a . ':' . (int)($p['restriccion_id'] ?? 0),
            'agregar_dependencia', 'quitar_dependencia' => 'relacion:' . min((int)($p['pred'] ?? 0), (int)($p['suc'] ?? 0)) . '-' . max((int)($p['pred'] ?? 0), (int)($p['suc'] ?? 0)),
            'agregar_dia_no_habil' => $a . ':' . ($p['fecha'] ?? ''),
            'recalcular_partida' => $a . ':' . (int)($p['partida_id'] ?? 0),
            default => $propio,
        };
    }

    // ---------- lista ----------

    /**
     * @return array{casos: list<array>, seguras: list<array>, observaciones: list<array>, externas: list<array>, totales: array{casos: int, propuestas: int, seguras: int, obra: int, externas: int, observaciones: int}}
     */
    public static function lista(Proyecto $p): array
    {
        $pid = (int)$p->id;
        $acts = Dependencias::actividades($pid);
        $restr = array_column(self::filas("SELECT r.id, r.actividad_id FROM restricciones r JOIN actividades a ON a.id = r.actividad_id JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid"), 'actividad_id', 'id');
        $mats = array_column(self::filas("SELECT id, nombre FROM materiales WHERE proyecto_id = $pid"), 'nombre', 'id');
        $casos = $seguras = $observaciones = $externas = $cubierto = [];

        foreach (CentroIA::pendientes($p)['items'] as $x) {
            if (!$x['resoluble']) { $externas[] = ['tipo' => 'programador', 'titulo' => $x['titulo'], 'detalle' => $x['solucion'], 'url' => $x['url'], 'seccion' => 'programador', 'fecha' => $x['fecha']]; continue; }
            $k = self::clave($x, $acts, $restr, $mats);
            $x['ref'] = $x['herramienta'] . ':' . $x['id'];
            unset($x['detalle'], $x['partidas']);
            if ($x['cola'] === 'observacion') { $casos[$k]['observaciones'][] = $x; continue; }
            if ($x['cola'] === 'segura') $seguras[] = $x;
            $casos[$k]['propuestas'][] = $x;
            foreach (self::MISMO as $regla => [$tipo, $campo]) {
                if ($x['accion'] === $regla || $x['grupo'] === $regla) $cubierto[$tipo . ':' . (int)($x['params'][$campo] ?? 0)] = true;
            }
        }
        foreach (self::obra($pid) as $o) {
            if (isset($cubierto[$o['clave']])) continue;
            $k = match ($o['tipo']) {
                'actividad', 'actividad_limite' => 'a:' . $o['ref_id'],
                'restriccion' => 'a:' . (int)($restr[$o['ref_id']] ?? 0),
                'material_compra', 'material_entrega' => 'm:' . $o['ref_id'],
                default => $o['actividad_id'] ? 'a:' . $o['actividad_id'] : ($o['material_id'] ? 'm:' . $o['material_id'] : 'g'),
            };
            if (($k[0] === 'a' && !isset($acts[(int)substr($k, 2)])) || ($k[0] === 'm' && !isset($mats[(int)substr($k, 2)]))) $k = 'g';
            $casos[$k]['obra'][] = $o;
        }

        $riesgo = array_column(Herramientas\PrediccionAtrasos::riesgos($p, self::HORIZONTE)['filas'], null, 'id');
        $criticas = [];
        try {
            foreach (Dependencias::datos($p)['actividades'] as $a) if ($a['tipo'] === 'actividad' && $a['critica'] && $a['enRed']) $criticas[(int)substr((string)$a['id'], 1)] = true;   // los nodos son «a<id>»
        } catch (\Throwable $e) {
            error_log('Decisiones · ruta crítica: ' . $e->getMessage());
        }
        $out = [];
        foreach ($casos as $k => $c) {
            $c += ['propuestas' => [], 'obra' => [], 'observaciones' => []];
            // Un caso existe si hay algo que decidir; lo que solo informa o se aplica por grupo no abre uno
            if (!$c['obra'] && !array_filter($c['propuestas'], fn($x) => $x['cola'] === 'revisar')) {
                $observaciones = array_merge($observaciones, $c['observaciones']);
                continue;
            }
            $out[] = self::armar((string)$k, $c, $acts, $mats, $riesgo, $criticas);
        }
        usort($out, fn($a, $b) => [$b['puntos'], $a['clave']] <=> [$a['puntos'], $b['clave']]);
        $externas = array_merge($externas, self::externas($pid));
        return ['casos' => $out, 'seguras' => $seguras, 'observaciones' => $observaciones, 'externas' => $externas, 'totales' => [
            'casos' => count($out), 'propuestas' => array_sum(array_map(fn($c) => count($c['propuestas']), $out)), 'seguras' => count($seguras), 'obra' => array_sum(array_map(fn($c) => count($c['obra']), $out)),
            'externas' => count($externas), 'observaciones' => count($observaciones)]];
    }

    /** A qué caso pertenece una propuesta: su actividad; si no hay, su material; si no, «Generales» */
    private static function clave(array $x, array $acts, array $restr, array $mats): string
    {
        $p = (array)$x['params'];
        $a = (int)($p['actividad_id'] ?? 0) ?: (int)($p['suc'] ?? 0) ?: (int)($restr[(int)($p['restriccion_id'] ?? 0)] ?? 0) ?: (int)($x['detalle']['actividades'][0]['id'] ?? 0);
        if (!$a && ($x['entidad'][0] ?? '') === 'actividad') $a = (int)$x['entidad'][1];
        if ($a && isset($acts[$a])) return 'a:' . $a;
        $m = (int)($p['material_id'] ?? 0) ?: (int)($x['materiales'][0] ?? 0);
        if (!$m && ($x['entidad'][0] ?? '') === 'material') $m = (int)$x['entidad'][1];
        return $m && isset($mats[$m]) ? 'm:' . $m : 'g';
    }

    private static function armar(string $k, array $c, array $acts, array $mats, array $riesgo, array $criticas): array
    {
        $id = (int)substr($k, 2);
        $a = $k[0] === 'a' ? $acts[$id] : null;
        $veces = array_count_values(array_map([self::class, 'dato'], $c['propuestas']));
        foreach ($c['propuestas'] as &$x) {
            $dato = self::dato($x);
            $x['choque'] = $veces[$dato] > 1 ? $dato : '';
            $x['marcada'] = $x['choque'] === '' && !in_array($x['accion'], self::SIN_MARCAR, true);
        }
        unset($x);
        usort($c['propuestas'], fn($x, $y) => [self::ORDEN[$x['accion']] ?? 9, $x['choque'], $x['id']] <=> [self::ORDEN[$y['accion']] ?? 9, $y['choque'], $y['id']]);

        // Prioridad: lo más grave del caso + ruta crítica + atraso + predicción. Cada sumando se explica
        $sev = 'baja';
        foreach ($c['propuestas'] as $x) if (CentroIA::SEVERIDADES[$x['severidad']] > CentroIA::SEVERIDADES[$sev]) $sev = $x['severidad'];
        foreach ($c['obra'] as $o) {
            $s = $o['severidad'] === 'critico' ? 'alta' : 'media';
            if (CentroIA::SEVERIDADES[$s] > CentroIA::SEVERIDADES[$sev]) $sev = $s;
        }
        $puntos = self::PESO[$sev];
        $razones = [];
        if ($a && isset($criticas[$id]) && (int)$a['progreso'] < 100) { $puntos += 20; $razones[] = 'Está en la ruta crítica: su atraso mueve el fin de obra'; }
        $dias = $a && (int)$a['progreso'] < 100 && $a['fecha_fin'] && $a['fecha_fin'] < date('Y-m-d') ? (int)round((strtotime(date('Y-m-d')) - strtotime($a['fecha_fin'])) / 86400) : 0;
        if ($dias) { $puntos += min(20, $dias); $razones[] = "Debió terminar hace $dias día" . ($dias === 1 ? '' : 's'); }
        if ($r = $riesgo[$id] ?? null) {
            if ($a) {
                $puntos += $r['puntos'] * 0.3;
                foreach ($r['razones'] as $t) if (count($razones) < 3 && !str_starts_with($t, 'Su fecha de fin')) $razones[] = $t;
            }
        }
        if (!$razones && $sev !== 'baja') $razones[] = $sev === 'media' ? 'Gravedad media' : 'Tiene un aviso de gravedad ' . ($sev === 'critica' ? 'crítica' : 'alta');
        return ['clave' => $k, 'tipo' => ['a' => 'actividad', 'm' => 'material', 'g' => 'general'][$k[0]], 'id' => $k === 'g' ? 0 : $id,
            'titulo' => $a ? $a['codigo'] . ' ' . $a['nombre'] : ($k[0] === 'm' ? $mats[$id] : 'Generales'), 'partida' => $a ? $a['partida_codigo'] . ' ' . $a['partida'] : '',
            'inicio' => $a['fecha_inicio'] ?? null, 'fin' => $a['fecha_fin'] ?? null, 'progreso' => $a ? (int)$a['progreso'] : null, 'status' => $a['status'] ?? null,
            'severidad' => $sev, 'puntos' => (int)round($puntos), 'razones' => array_map(fn($t) => rtrim((string)$t, ' .'), $razones)] + $c;
    }

    /** Pendientes de obra activos (los pospuestos y descartados en Seguimiento no vuelven a preguntar aquí) */
    private static function obra(int $pid): array
    {
        try {
            $l = Seguimiento::disponible() ? Seguimiento::sincronizar($pid) : Seguimiento::efimeros($pid);
        } catch (\Throwable $e) {
            error_log('Decisiones · seguimiento: ' . $e->getMessage());
            return [];
        }
        $l = array_filter($l, [Seguimiento::class, 'esActivo']);
        if (!$l) return [];
        $de = [];   // tipo => [ref => [actividad, material]]
        foreach (['punch' => 'SELECT id, actividad_id, NULL material_id FROM punch_items', 'rfi' => 'SELECT id, actividad_id, NULL material_id FROM rfis', 'cambio' => 'SELECT id, actividad_id, NULL material_id FROM ordenes_cambio', 'msr_envio' => 'SELECT id, NULL actividad_id, material_id FROM msr_items'] as $t => $sql) {
            $ids = array_map(fn($x) => (int)$x['ref_id'], array_filter($l, fn($x) => $x['tipo'] === $t));
            if ($ids) $de[$t] = array_column(self::filas("$sql WHERE proyecto_id = $pid AND id IN (" . implode(',', $ids) . ')'), null, 'id');
        }
        return array_values(array_map(fn($x) => ['clave' => $x['clave'], 'tipo' => $x['tipo'], 'ref_id' => (int)$x['ref_id'], 'tipo_texto' => Seguimiento::TIPOS[$x['tipo']]['titulo'] ?? $x['tipo'], 'titulo' => $x['titulo'], 'detalle' => $x['detalle'],
            'severidad' => $x['severidad'], 'vence' => $x['vence'], 'url' => $x['url'], 'responsable' => $x['responsable_nombre'] ?? '', 'en_atencion' => $x['estado'] === 'en_atencion', 'accionable' => (int)($x['id'] ?? 0) > 0,
            'actividad_id' => (int)($de[$x['tipo']][$x['ref_id']]['actividad_id'] ?? 0), 'material_id' => (int)($de[$x['tipo']][$x['ref_id']]['material_id'] ?? 0)], $l));
    }

    /** Lo que se revisa completo en su propia pantalla: aquí solo se avisa y se abre */
    private static function externas(int $pid): array
    {
        $out = [];
        $lee = function (string $sql) {
            try { return self::filas($sql); } catch (\Throwable $e) { return []; }   // una tabla sin migrar no tira la lista
        };
        foreach ($lee("SELECT id, instruccion, creado FROM ensamblador_propuestas WHERE proyecto_id = $pid AND estado = 'pendiente' ORDER BY id DESC LIMIT " . self::MAX_EXTERNAS) as $f) {
            $out[] = ['tipo' => 'ensamblador', 'titulo' => 'Propuesta del Ensamblador sin aceptar', 'detalle' => self::corto((string)$f['instruccion'], 160), 'url' => '', 'seccion' => 'ensamblador', 'fecha' => $f['creado']];
        }
        foreach (array_slice(Asistente::borradores(0, $pid, true), 0, self::MAX_EXTERNAS) as $f) {
            $out[] = ['tipo' => 'borrador', 'titulo' => 'Borrador del asistente: ' . str_replace('_', ' ', $f['tipo']), 'detalle' => self::corto((string)($f['datos']['titulo'] ?? $f['datos']['texto'] ?? $f['datos']['asunto'] ?? ''), 160) . ' · ' . $f['usuario'], 'url' => '/asistente?proyecto=' . $pid, 'seccion' => '', 'fecha' => $f['creado']];
        }
        foreach ($lee("SELECT id, titulo, creado FROM informes_ia WHERE proyecto_id = $pid AND estado <> 'descartado' AND aplicado_en IS NULL AND IF(JSON_VALID(contenido_json), JSON_CONTAINS_PATH(contenido_json, 'one', '$.aplicar.tipo'), 0) ORDER BY id DESC LIMIT " . self::MAX_EXTERNAS) as $f) {
            $out[] = ['tipo' => 'informe', 'titulo' => $f['titulo'], 'detalle' => 'Informe listo para llevarse a su módulo', 'url' => '/informes-ia/ver?proyecto=' . $pid . '&id=' . (int)$f['id'], 'seccion' => '', 'fecha' => $f['creado']];
        }
        return $out;
    }

    // ---------- ensayar y resolver ----------

    /** @return list<array{0: string, 1: int}> referencias «herramienta:id» válidas, sin repetir */
    public static function refs(string $texto): array
    {
        $out = [];
        foreach (explode(',', $texto) as $r) if (preg_match('/^(inconsistencias|materiales|normativa):(\d{1,10})$/', trim($r), $m)) $out[$m[0]] = [$m[1], (int)$m[2]];
        return array_values($out);
    }

    /**
     * Comprueba todo antes de tocar nada: que cada una siga siendo aplicable y que no haya dos sobre el mismo dato.
     * @return array{0: string, 1: list<array>} error ('' si se puede) y pasos en el orden en que se aplican
     */
    private static function pasos(Proyecto $p, array $refs): array
    {
        $pid = (int)$p->id;
        if (!$refs) return ['Marca al menos una propuesta.', []];
        $pasos = $datos = [];
        foreach ($refs as [$herr, $id]) {
            if ($herr === 'normativa') {
                $a = self::filas("SELECT id FROM normativa_aplicaciones WHERE id = $id AND proyecto_id = $pid AND estado = 'propuesta'")[0] ?? null;
                if (!$a) return ['Un vínculo de normativa ya no está pendiente. Actualiza la lista.', []];
                $s = ['herramienta' => $herr, 'id' => $id, 'accion' => 'vincular_normativa', 'params' => [], 'titulo' => 'Vincular normativa', 'h' => null];
            } else {
                [$h, $motivo, $params, $accion] = self::CLASES[$herr]::aplicable($p, $id);
                if (!$h) return [$motivo, []];
                $s = ['herramienta' => $herr, 'id' => $id, 'accion' => $accion, 'params' => $params, 'titulo' => $h['titulo'], 'h' => $h];
            }
            $d = self::dato($s);
            if (isset($datos[$d])) return ['Elegiste dos propuestas que cambian el mismo dato («' . self::corto($datos[$d], 80) . '» y «' . self::corto($s['titulo'], 80) . '»): deja solo una.', []];
            $datos[$d] = $s['titulo'];
            $pasos[] = $s;
        }
        usort($pasos, fn($a, $b) => [self::ORDEN[$a['accion']] ?? 9, $a['id']] <=> [self::ORDEN[$b['accion']] ?? 9, $b['id']]);
        return ['', $pasos];
    }

    /** Impacto conjunto de lo marcado, sin cambiar nada */
    public static function ensayar(Proyecto $p, array $refs): array
    {
        [$error, $pasos] = self::pasos($p, $refs);
        if ($error !== '') return ['ok' => false, 'mensaje' => $error, 'cambios' => [], 'impacto' => ''];
        $con = array_values(array_filter($pasos, fn($s) => isset(self::CLASES[$s['herramienta']]) && $s['accion'] !== 'nota'));
        $r = $con ? OrdenesIA::ensayarVarias($p, array_map(fn($s) => ['clase' => self::CLASES[$s['herramienta']], 'accion' => $s['accion'], 'params' => $s['params']], $con)) : ['ok' => true, 'mensaje' => '', 'cambios' => [], 'impacto' => ''];
        if (isset($r['falla'])) $r['mensaje'] = '«' . self::corto($con[$r['falla']]['titulo'], 90) . '» no se puede: ' . $r['mensaje'];
        $n = count(array_filter($pasos, fn($s) => $s['herramienta'] === 'normativa'));
        if ($r['ok'] && $n) $r['mensaje'] = trim(($con ? $r['mensaje'] . ' ' : '') . ($n === 1 ? 'Vincula una cláusula de normativa; no cambia el programa.' : "Vincula $n cláusulas de normativa; no cambian el programa."));
        unset($r['falla']);
        return $r;
    }

    /** Aplica lo marcado de un caso: o todo o nada. $titulo es solo para reconocerlo al deshacer */
    public static function resolver(Proyecto $p, array $refs, string $titulo = ''): array
    {
        $pid = (int)$p->id;
        $db = self::db();
        $por = [];
        foreach ($refs as [$h, $id]) $por[$h][] = $id;
        $error = '';
        $orden = 0;
        $avisos = [];
        $mensajes = [];
        $db->begin_transaction();
        try {
            // El candado va primero: un segundo clic espera aquí y ya no los encuentra pendientes
            foreach (self::CLASES as $h => $c) if (!empty($por[$h])) $c::reservar($pid, $por[$h]);
            [$error, $pasos] = self::pasos($p, $refs);
            if ($error === '') {
                $hacer = function () use ($p, $pid, $pasos, $titulo, &$error, &$mensajes, &$orden) {
                    $antes = FotoDatos::tomar($pid);
                    $hechos = [];
                    foreach ($pasos as $s) {
                        [$ok, $msg] = $s['herramienta'] === 'normativa' ? Normativa::resolver($p, $s['id'], 'aceptada') : self::CLASES[$s['herramienta']]::aplicarHallazgo($p, $s['h'], $s['accion'], $s['params']);
                        if (!$ok) { $error = '«' . self::corto($s['titulo'], 90) . '» no se pudo aplicar: ' . $msg; return; }
                        $mensajes[] = $msg;
                        $hechos[] = ['titulo' => $s['titulo'], 'mensaje' => $msg, 'hallazgo' => [$s['herramienta'], $s['id']]];
                    }
                    $dif = FotoDatos::diferencia($antes, FotoDatos::tomar($pid));
                    // Las alternativas que no se eligieron proponían cambiar un dato que ya cambió
                    $retiradas = [];
                    foreach (self::CLASES as $h => $c) foreach ($c::retirarInaplicables($p) as $id) $retiradas[] = [$h, $id];
                    if (OrdenesIA::disponible()) $orden = OrdenesIA::anotarDecision($pid, 'Decisión' . ($titulo !== '' ? ': ' . $titulo : ''), $hechos, $dif, $retiradas);
                };
                [, $avisos] = Webhooks::retener($hacer);
            }
            if ($error !== '') { $db->rollback(); return ['success' => false, 'error' => $error . (count($refs) > 1 ? ' No se cambió nada.' : '')]; }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            error_log('Decisiones::resolver: ' . $e->getMessage());
            return ['success' => false, 'error' => 'No se pudo aplicar; no se cambió nada.'];
        }
        Webhooks::soltar($avisos);
        return ['success' => true, 'orden' => $orden, 'aplicadas' => count($mensajes), 'mensaje' => count($mensajes) === 1 ? $mensajes[0] : count($mensajes) . ' cambios aplicados', 'pasos' => $mensajes];
    }

    /** Rechaza lo marcado con un motivo: no se vuelve a proponer */
    public static function rechazar(Proyecto $p, array $refs, string $motivo): array
    {
        $n = 0;
        $fallo = '';
        foreach ($refs as [$h, $id]) {
            [$ok, $msg] = CentroIA::rechazar($p, $h, $id, $motivo);
            if ($ok) $n++; else $fallo = $msg;
        }
        if (!$n) return ['success' => false, 'error' => $fallo ?: 'Marca al menos una propuesta.'];
        return ['success' => true, 'rechazadas' => $n, 'mensaje' => ($n === 1 ? '1 rechazada: no se volverá a proponer' : "$n rechazadas: no se volverán a proponer") . ($fallo !== '' ? ". Otra no se pudo: $fallo" : '')];
    }

    /** Deshace un caso resuelto (por su orden) o devuelve a pendiente lo rechazado (por referencias) */
    public static function deshacer(Proyecto $p, int $orden, array $refs = []): array
    {
        if ($orden) {
            $r = OrdenesIA::deshacer($p, $orden);
            if ($r['success']) $r['mensaje'] = str_replace('Se deshizo la orden', 'Se deshizo la decisión', $r['mensaje']);
            return $r;
        }
        $n = 0;
        $fallo = 'No hay nada que deshacer.';
        foreach (array_reverse($refs) as [$h, $id]) {
            [$ok, $msg] = CentroIA::reabrir($p, $h, $id);
            if ($ok) $n++; else $fallo = $msg;
        }
        return $n ? ['success' => true, 'mensaje' => $n === 1 ? 'Vuelve a estar pendiente' : "$n vuelven a estar pendientes"] : ['success' => false, 'error' => $fallo];
    }

    /** OrdenesIA ya regresó los datos: las propuestas del caso, y las alternativas que se retiraron con él, vuelven a estar pendientes */
    public static function reabrirTras(int $pid, array $hallazgos, array $retiradas): void
    {
        $por = [];
        foreach (array_merge($hallazgos, $retiradas) as [$h, $id]) $por[$h][] = (int)$id;
        foreach (self::CLASES as $h => $c) if (!empty($por[$h])) $c::devolverPendientes($pid, $por[$h]);
        if (!empty($por['normativa'])) self::db()->query("UPDATE normativa_aplicaciones SET estado = 'propuesta', resuelto_por = '' WHERE proyecto_id = $pid AND estado = 'aceptada' AND id IN (" . implode(',', $por['normativa']) . ')');
    }
}
