<?php

namespace Classes;

use Model\LineaBase;
use Model\Proyecto;
use Model\Subactividad;

/** Líneas base del programa: foto inmutable (actividades, fechas, ruta crítica y fechas de materiales) y comparación contra el programa actual */
class LineasBase
{
    use AccesoDb;

    /** Guarda la foto del programa de hoy. Devuelve el id de la línea base */
    public static function capturar(Proyecto $p, string $nombre, string $notas = '', bool $activa = false): int
    {
        $db = self::db();
        $pid = (int)$p->id;
        $esc = fn($v) => $db->real_escape_string((string)$v);
        $acts = Dependencias::actividades($pid);
        $criticas = [];
        foreach (Dependencias::datos($p)['actividades'] as $a) {
            if (!$a['critica']) continue;
            $nid = (int)preg_replace('/^[as]/', '', (string)$a['id']);
            if (($a['tipo'] ?? '') === 'subactividad' && !empty($a['padre'])) $nid = (int)substr((string)$a['padre'], 1);
            if ($nid > 0) $criticas[] = $nid;
        }
        $criticas = array_values(array_unique($criticas));
        $fin = $acts ? max(array_column($acts, 'fecha_fin')) : null;
        $previas = (int)(self::filas("SELECT COUNT(*) n FROM lineas_base WHERE proyecto_id = $pid")[0]['n'] ?? 0);
        $db->begin_transaction();
        try {
            $id = 0;
            HistorialCambios::escribir('lineas_base', 'creado', 0, function () use ($db, &$id, $pid, $esc, $nombre, $notas, $fin, $acts, $criticas) {
                $ok = $db->query("INSERT INTO lineas_base (proyecto_id, nombre, notas, fin_programado, total_actividades, criticas_json, creado_por) VALUES ($pid, '{$esc(mb_substr($nombre, 0, 150))}', '{$esc(mb_substr($notas, 0, 500))}', "
                    . ($fin ? "'$fin'" : 'NULL') . ', ' . count($acts) . ", '" . $esc(json_encode($criticas)) . "', '{$esc(mb_substr(usuario_actual()['nombre'] ?? '', 0, 150))}')");
                if ($ok) $id = (int)$db->insert_id;
                return $ok;
            });
            foreach ($acts as $a) {
                $db->query("INSERT INTO lineas_base_actividades (linea_id, actividad_id, codigo, nombre, partida, fecha_inicio, fecha_fin, duracion_dias, progreso, hito) VALUES ($id, " . (int)$a['id'] . ", '{$esc($a['codigo'])}', '{$esc($a['nombre'])}', '{$esc($a['partida_codigo'] . ' · ' . $a['partida'])}', '{$a['fecha_inicio']}', '{$a['fecha_fin']}', " . (int)$a['duracion_dias'] . ', ' . (int)$a['progreso'] . ', ' . (int)$a['hito'] . ')');
            }
            $nSub = 0;
            foreach (Subactividad::deProyecto($pid) as $aid => $lista) {
                $a = $acts[$aid] ?? null;
                if (!$a) continue;
                foreach ($lista as $i => $s) {
                    $codSub = $a['codigo'] . '.' . ($i + 1);
                    $db->query("INSERT INTO lineas_base_subactividades (linea_id, subactividad_id, actividad_id, codigo, nombre, partida, fecha_inicio, fecha_fin, duracion_dias, progreso, hito) VALUES ($id, " . (int)$s->id . ", $aid, '{$esc($codSub)}', '{$esc($s->nombre)}', '{$esc($a['partida_codigo'] . ' · ' . $a['partida'])}', '{$s->fecha_inicio}', '{$s->fecha_fin}', " . max(1, (int)ceil($s->duracion())) . ', ' . (int)$s->progreso . ', ' . ($s->esHito() ? 1 : 0) . ')');
                    $nSub++;
                }
            }
            $db->query("UPDATE lineas_base SET total_subactividades = $nSub WHERE id = $id");
            $db->query("INSERT INTO lineas_base_materiales (linea_id, material_id, nombre, cantidad, fecha_compra_prog, fecha_entrega_prog) SELECT $id, id, nombre, cantidad, fecha_compra_prog, fecha_entrega_prog FROM materiales WHERE proyecto_id = $pid");
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
        // La primera línea base queda activa automáticamente
        if ($activa || $previas === 0) self::activar($pid, $id);
        return $id;
    }

    public static function eliminar(int $pid, int $id): void
    {
        HistorialCambios::escribir('lineas_base', 'eliminado', $id,
            fn() => self::db()->query("DELETE FROM lineas_base WHERE id = $id AND proyecto_id = $pid"));
    }

    /** Marca una línea base como activa (solo una por proyecto) */
    public static function activar(int $pid, int $id): bool
    {
        $l = LineaBase::find($id);
        if (!$l || (int)$l->proyecto_id !== $pid) return false;
        $db = self::db();
        try {
            $db->begin_transaction();
            $db->query("UPDATE lineas_base SET activa = 0 WHERE proyecto_id = $pid AND activa <> 0");
            $db->query("UPDATE lineas_base SET activa = 1 WHERE id = $id AND proyecto_id = $pid");
            $db->commit();
            return true;
        } catch (\Throwable $e) {
            try { $db->rollback(); } catch (\Throwable $e2) {}
            return false;
        }
    }

    /** La línea base activa del proyecto (null si no hay o falta la migración) */
    public static function activa(int $pid): ?LineaBase
    {
        try {
            $r = self::filas("SELECT id FROM lineas_base WHERE proyecto_id = $pid AND activa = 1 ORDER BY id DESC LIMIT 1");
            return $r ? LineaBase::find((int)$r[0]['id']) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Línea base de referencia para resúmenes: la activa o, si no hay, la más reciente */
    public static function referencia(int $pid): ?LineaBase
    {
        return self::activa($pid) ?? (LineaBase::deProyecto($pid)[0] ?? null);
    }

    /** Línea base contra la que se compara por defecto: la más antigua (el programa inicial) */
    public static function inicial(int $pid): ?LineaBase
    {
        $l = LineaBase::deProyecto($pid);
        return $l ? end($l) : null;
    }

    /** Comparación completa (datos + materiales movidos) para vistas y exportadores */
    public static function comparacion(Proyecto $p, LineaBase $izq, ?LineaBase $der = null): array
    {
        $cmp = self::comparar($p, $izq, $der);
        $materiales = $der
            ? self::materialesEntre($izq, $der)
            : self::materialesMovidos((int)$p->id, (int)$izq->id);
        return ['cmp' => $cmp, 'materiales' => $materiales, 'izq' => $izq, 'der' => $der];
    }

    /** Actividades de una línea base con la misma forma que Dependencias::actividades() */
    private static function fotoActividades(int $lid): array
    {
        $out = [];
        foreach (self::filas("SELECT * FROM lineas_base_actividades WHERE linea_id = $lid ORDER BY fecha_inicio, codigo") as $b) {
            $parte = (string)($b['partida'] ?? '');
            $sep = mb_strpos($parte, ' · ');
            $id = (int)$b['actividad_id'];
            $out[$id] = [
                'id' => $id,
                'codigo' => (string)$b['codigo'],
                'nombre' => (string)$b['nombre'],
                'partida_codigo' => $sep !== false ? mb_substr($parte, 0, $sep) : '',
                'partida' => $sep !== false ? mb_substr($parte, $sep + 3) : $parte,
                'color' => null,
                'fecha_inicio' => (string)$b['fecha_inicio'],
                'fecha_fin' => (string)$b['fecha_fin'],
                'duracion_dias' => (int)$b['duracion_dias'],
                'progreso' => (int)$b['progreso'],
                'hito' => (int)$b['hito'],
            ];
        }
        return $out;
    }

    /** Subactividades de una línea base indexadas por id */
    private static function fotoSubactividades(int $lid): array
    {
        $out = [];
        try {
            $rows = self::filas("SELECT * FROM lineas_base_subactividades WHERE linea_id = $lid ORDER BY fecha_inicio, codigo");
        } catch (\Throwable $e) {   // migración pendiente
            return [];
        }
        foreach ($rows as $b) {
            $sid = (int)$b['subactividad_id'];
            $out[$sid] = [
                'id' => $sid,
                'actividad_id' => (int)$b['actividad_id'],
                'codigo' => (string)$b['codigo'],
                'nombre' => (string)$b['nombre'],
                'partida' => (string)$b['partida'],
                'fecha_inicio' => (string)$b['fecha_inicio'],
                'fecha_fin' => (string)$b['fecha_fin'],
                'duracion_dias' => (int)$b['duracion_dias'],
                'progreso' => (int)$b['progreso'],
                'hito' => (int)$b['hito'],
            ];
        }
        return $out;
    }

    /** Subactividades actuales normalizadas igual que las de una línea base */
    private static function subsActuales(int $pid, array $acts): array
    {
        $out = [];
        foreach (Subactividad::deProyecto($pid) as $aid => $lista) {
            $a = $acts[$aid] ?? null;
            if (!$a) continue;
            foreach ($lista as $i => $s) {
                $sid = (int)$s->id;
                $out[$sid] = [
                    'id' => $sid,
                    'actividad_id' => (int)$aid,
                    'codigo' => $a['codigo'] . '.' . ($i + 1),
                    'nombre' => (string)$s->nombre,
                    'partida' => $a['partida_codigo'] . ' · ' . $a['partida'],
                    'fecha_inicio' => (string)$s->fecha_inicio,
                    'fecha_fin' => (string)$s->fecha_fin,
                    'duracion_dias' => (int)ceil($s->duracion()),
                    'progreso' => (int)$s->progreso,
                    'hito' => $s->esHito() ? 1 : 0,
                ];
            }
        }
        return $out;
    }

    /** Actividades en ruta crítica del programa actual (las subactividades cuentan para su padre) */
    private static function criticasActuales(Proyecto $p): array
    {
        $out = [];
        foreach (Dependencias::datos($p)['actividades'] as $a) {
            if (!$a['critica']) continue;
            $nid = (int)preg_replace('/^[as]/', '', (string)$a['id']);
            if (($a['tipo'] ?? '') === 'subactividad' && !empty($a['padre'])) $nid = (int)substr((string)$a['padre'], 1);
            if ($nid > 0) $out[$nid] = true;
        }
        return $out;
    }

    /**
     * Compara una línea base contra el programa de hoy o contra otra línea base.
     * Estados por actividad: igual | movida (cambió inicio, fin o duración) | nueva | eliminada.
     * Contra el programa actual cada desviación se explica por una orden de cambio vigente, por un material
     * en riesgo o queda «sin justificar»; entre dos líneas base no se calculan justificaciones.
     */
    public static function comparar(Proyecto $p, LineaBase $lb, ?LineaBase $contra = null): array
    {
        $pid = (int)$p->id;
        $lid = (int)$lb->id;
        $modo = $contra ? 'lineas' : 'actual';
        $cal = new RutaCritica(new Calendario($pid));

        $izqActs = self::fotoActividades($lid);
        $izqSubs = self::fotoSubactividades($lid);
        if ($contra) {
            $derActs = self::fotoActividades((int)$contra->id);
            $derSubs = self::fotoSubactividades((int)$contra->id);
            $criticasAhora = array_flip($contra->criticas());
        } else {
            $derActs = Dependencias::actividades($pid);
            $derSubs = self::subsActuales($pid, $derActs);
            $criticasAhora = self::criticasActuales($p);
        }
        $criticasAntes = array_flip($lb->criticas());

        $oc = $modo === 'actual' ? Cambios::justificantes($pid) : [];
        $matRiesgo = $modo === 'actual' ? CruceMateriales::actividadesConMaterialEnRiesgo(CruceMateriales::cruzar($p)) : [];
        $causa = function (int $id) use ($oc, $matRiesgo, $modo): array {
            if ($modo !== 'actual') return [null, ''];
            if (!empty($oc[$id])) return ['oc', implode(', ', array_column($oc[$id], 'orden'))];
            if (isset($matRiesgo[$id])) return ['material', 'Material en riesgo'];
            return ['sin_justificar', ''];
        };

        $filas = [];
        foreach ($derActs as $id => $a) {
            $id = (int)$id;
            $b = $izqActs[$id] ?? null;
            $partidaA = $a['partida_codigo'] !== '' ? $a['partida_codigo'] . ' · ' . $a['partida'] : $a['partida'];
            $fila = ['tipo' => 'actividad', 'padre_id' => null, 'actividad_id' => $id, 'codigo' => $a['codigo'], 'nombre' => $a['nombre'], 'partida' => $partidaA, 'color' => $a['color'] ?? null, 'progreso' => (int)$a['progreso'],
                'base_inicio' => $b['fecha_inicio'] ?? null, 'base_fin' => $b['fecha_fin'] ?? null, 'inicio' => $a['fecha_inicio'], 'fin' => $a['fecha_fin'], 'd_inicio' => 0, 'd_fin' => 0, 'd_dur' => 0,
                'critica_antes' => isset($criticasAntes[$id]), 'critica_ahora' => isset($criticasAhora[$id]), 'causa' => null, 'detalle' => ''];
            if (!$b) {
                $fila['estado'] = 'nueva';
                [$fila['causa'], $fila['detalle']] = $causa($id);
            } else {
                $fila['d_inicio'] = $cal->difHab($b['fecha_inicio'], $a['fecha_inicio']);
                $fila['d_fin'] = $cal->difHab($b['fecha_fin'], $a['fecha_fin']);
                $fila['d_dur'] = (int)$a['duracion_dias'] - (int)$b['duracion_dias'];
                $fila['estado'] = $fila['d_inicio'] || $fila['d_fin'] || $fila['d_dur'] ? 'movida' : 'igual';
                if ($fila['estado'] === 'movida') [$fila['causa'], $fila['detalle']] = $causa($id);
            }
            $filas[] = $fila;
        }
        foreach ($izqActs as $id => $b) {
            $id = (int)$id;
            if (isset($derActs[$id])) continue;
            $partidaB = $b['partida_codigo'] !== '' ? $b['partida_codigo'] . ' · ' . $b['partida'] : $b['partida'];
            $filas[] = ['tipo' => 'actividad', 'padre_id' => null, 'actividad_id' => $id, 'codigo' => $b['codigo'], 'nombre' => $b['nombre'], 'partida' => $partidaB, 'color' => null, 'progreso' => (int)$b['progreso'],
                'base_inicio' => $b['fecha_inicio'], 'base_fin' => $b['fecha_fin'], 'inicio' => null, 'fin' => null, 'd_inicio' => 0, 'd_fin' => 0, 'd_dur' => 0,
                'critica_antes' => isset($criticasAntes[$id]), 'critica_ahora' => false, 'estado' => 'eliminada', 'causa' => $modo === 'actual' ? 'sin_justificar' : null, 'detalle' => ''];
        }

        // Subactividades: misma comparación, anidadas bajo su actividad
        foreach ($derSubs as $sid => $s) {
            $sid = (int)$sid;
            $aid = (int)$s['actividad_id'];
            $b = $izqSubs[$sid] ?? null;
            $a = $derActs[$aid] ?? $izqActs[$aid] ?? null;
            $partidaS = $a ? ($a['partida_codigo'] !== '' ? $a['partida_codigo'] . ' · ' . $a['partida'] : $a['partida']) : (string)($s['partida'] ?? '');
            $fila = ['tipo' => 'subactividad', 'padre_id' => $aid, 'subactividad_id' => $sid,
                'codigo' => $s['codigo'], 'nombre' => $s['nombre'], 'partida' => $partidaS, 'color' => $a['color'] ?? null, 'progreso' => (int)$s['progreso'],
                'base_inicio' => $b['fecha_inicio'] ?? null, 'base_fin' => $b['fecha_fin'] ?? null, 'inicio' => $s['fecha_inicio'], 'fin' => $s['fecha_fin'], 'd_inicio' => 0, 'd_fin' => 0, 'd_dur' => 0,
                'critica_antes' => isset($criticasAntes[$aid]), 'critica_ahora' => isset($criticasAhora[$aid]), 'causa' => null, 'detalle' => ''];
            if (!$b) {
                $fila['estado'] = 'nueva';
                [$fila['causa'], $fila['detalle']] = $causa($aid);
            } else {
                $fila['d_inicio'] = $cal->difHab($b['fecha_inicio'], $s['fecha_inicio']);
                $fila['d_fin'] = $cal->difHab($b['fecha_fin'], $s['fecha_fin']);
                $fila['d_dur'] = (int)$s['duracion_dias'] - (int)$b['duracion_dias'];
                $fila['estado'] = $fila['d_inicio'] || $fila['d_fin'] || $fila['d_dur'] ? 'movida' : 'igual';
                if ($fila['estado'] === 'movida') [$fila['causa'], $fila['detalle']] = $causa($aid);
            }
            $filas[] = $fila;
        }
        foreach ($izqSubs as $sid => $b) {
            $sid = (int)$sid;
            if (isset($derSubs[$sid])) continue;
            $aid = (int)$b['actividad_id'];
            $filas[] = ['tipo' => 'subactividad', 'padre_id' => $aid, 'subactividad_id' => $sid, 'codigo' => $b['codigo'], 'nombre' => $b['nombre'], 'partida' => $b['partida'], 'color' => null, 'progreso' => (int)$b['progreso'],
                'base_inicio' => $b['fecha_inicio'], 'base_fin' => $b['fecha_fin'], 'inicio' => null, 'fin' => null, 'd_inicio' => 0, 'd_fin' => 0, 'd_dur' => 0,
                'critica_antes' => isset($criticasAntes[$aid]), 'critica_ahora' => false, 'estado' => 'eliminada', 'causa' => $modo === 'actual' ? 'sin_justificar' : null, 'detalle' => ''];
        }
        usort($filas, fn($x, $y) => strcmp($x['base_inicio'] ?? $x['inicio'] ?? '', $y['base_inicio'] ?? $y['inicio'] ?? ''));

        $finActual = $contra
            ? ($contra->fin_programado ?: ($derActs ? max(array_column($derActs, 'fecha_fin')) : null))
            : ($derActs ? max(array_column($derActs, 'fecha_fin')) : null);
        $r = ['igual' => 0, 'movida' => 0, 'nueva' => 0, 'eliminada' => 0, 'oc' => 0, 'material' => 0, 'sin_justificar' => 0];
        foreach ($filas as $f) {
            $r[$f['estado']]++;
            if ($f['causa']) $r[$f['causa']]++;
        }
        $entran = array_values(array_filter($filas, fn($f) => $f['critica_ahora'] && !$f['critica_antes'] && $f['estado'] !== 'eliminada'));
        $salen = array_values(array_filter($filas, fn($f) => $f['critica_antes'] && !$f['critica_ahora']));
        $resumen = $r + [
            'total_subactividades' => (int)($lb->total_subactividades ?? 0),
            'fin_base' => $lb->fin_programado, 'fin_actual' => $finActual, 'd_fin' => $lb->fin_programado && $finActual ? $cal->difHab($lb->fin_programado, $finActual) : 0,
            'criticas_entran' => $entran, 'criticas_salen' => $salen, 'hay_ruta_critica' => (bool)$criticasAhora || (bool)$criticasAntes,
        ];
        return ['modo' => $modo, 'linea' => $lb, 'contra' => $contra, 'filas' => $filas, 'resumen' => $resumen, 'contrato' => self::contrato($pid, $lb, $izqActs, $derActs)];
    }

    /**
     * Fechas contractuales (las que dejó el Ensamblador) frente a la línea base y al programa de hoy.
     * Inicio y fin comparan el primer/último día; un hito se liga a la actividad de nombre parecido (≥ 0.65).
     * Los desfases son en días naturales: positivo = el programa queda DESPUÉS de la fecha del contrato.
     * @return array<int, array{tipo: string, nombre: string, fecha: string, penalizacion: string, base: ?string, actual: ?string, d_base: ?int, d_actual: ?int, actividad: ?string}>
     */
    public static function contrato(int $pid, LineaBase $lb, array $base, array $actuales): array
    {
        try {
            $fechas = self::filas("SELECT tipo, nombre, fecha, penalizacion FROM proyecto_fechas_contrato WHERE proyecto_id = $pid ORDER BY fecha ASC, id ASC");
        } catch (\Throwable $e) {   // migración pendiente
            return [];
        }
        $nombres = array_column($actuales, 'nombre', 'id');
        $dias = fn(?string $a, string $b) => $a ? (int)round((strtotime($a) - strtotime($b)) / 86400) : null;
        $out = [];
        foreach ($fechas as $f) {
            $b = $a = $act = null;
            if ($f['tipo'] === 'inicio') {
                $b = $base ? min(array_column($base, 'fecha_inicio')) : null;
                $a = $actuales ? min(array_column($actuales, 'fecha_inicio')) : null;
            } elseif ($f['tipo'] === 'fin') {
                $b = $lb->fin_programado ?: ($base ? max(array_column($base, 'fecha_fin')) : null);
                $a = $actuales ? max(array_column($actuales, 'fecha_fin')) : null;
            } else {
                [$id, $sim] = Ensamblador::mejor($f['nombre'], $nombres);
                if ($id && $sim >= 0.65) {
                    $act = $nombres[$id];
                    $a = $actuales[$id]['fecha_fin'];
                    $b = $base[$id]['fecha_fin'] ?? null;
                }
            }
            $out[] = ['tipo' => $f['tipo'], 'nombre' => $f['nombre'], 'fecha' => $f['fecha'], 'penalizacion' => $f['penalizacion'], 'base' => $b, 'actual' => $a,
                'd_base' => $dias($b, $f['fecha']), 'd_actual' => $dias($a, $f['fecha']), 'actividad' => $act];
        }
        return $out;
    }

    /** Materiales cuya fecha de entrega o compra cambió desde la línea base */
    public static function materialesMovidos(int $pid, int $lid): array
    {
        return self::filas("SELECT b.nombre, b.fecha_entrega_prog base_entrega, m.fecha_entrega_prog entrega, b.fecha_compra_prog base_compra, m.fecha_compra_prog compra, b.cantidad base_cantidad, m.cantidad
            FROM lineas_base_materiales b JOIN materiales m ON m.id = b.material_id
            WHERE b.linea_id = $lid AND m.proyecto_id = $pid AND (NOT (b.fecha_entrega_prog <=> m.fecha_entrega_prog) OR NOT (b.fecha_compra_prog <=> m.fecha_compra_prog) OR NOT (b.cantidad <=> m.cantidad)) ORDER BY m.nombre");
    }

    /** Materiales de una línea base indexados por material_id */
    private static function materialesDeLinea(int $lid): array
    {
        $out = [];
        foreach (self::filas("SELECT * FROM lineas_base_materiales WHERE linea_id = $lid") as $r) $out[(int)$r['material_id']] = $r;
        return $out;
    }

    /** Materiales cuyas fechas o cantidad cambiaron entre dos líneas base (incluye altas y bajas) */
    public static function materialesEntre(LineaBase $izq, LineaBase $der): array
    {
        $a = self::materialesDeLinea((int)$izq->id);
        $b = self::materialesDeLinea((int)$der->id);
        $fecha = fn($v) => $v === null || $v === '' ? null : (string)$v;
        $cant = fn($v) => $v === null ? null : (float)$v;
        $out = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $mid) {
            $x = $a[$mid] ?? null;
            $y = $b[$mid] ?? null;
            if ($x && $y
                && $fecha($x['fecha_compra_prog']) === $fecha($y['fecha_compra_prog'])
                && $fecha($x['fecha_entrega_prog']) === $fecha($y['fecha_entrega_prog'])
                && $cant($x['cantidad']) === $cant($y['cantidad'])) continue;
            $out[] = [
                'nombre' => $y['nombre'] ?? $x['nombre'] ?? '',
                'base_entrega' => $x['fecha_entrega_prog'] ?? null,
                'entrega' => $y['fecha_entrega_prog'] ?? null,
                'base_compra' => $x['fecha_compra_prog'] ?? null,
                'compra' => $y['fecha_compra_prog'] ?? null,
                'base_cantidad' => $x['cantidad'] ?? null,
                'cantidad' => $y['cantidad'] ?? null,
            ];
        }
        usort($out, fn($p, $q) => strcasecmp($p['nombre'], $q['nombre']));
        return $out;
    }
}
