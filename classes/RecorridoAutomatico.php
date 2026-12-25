<?php

namespace Classes;

use Model\Actividad;
use Model\Organizacion;
use Model\Partida;
use Model\Proyecto;

/**
 * Recorrido automático de actividades con el inicio vencido y sin iniciar.
 *
 * Reglas:
 *  - Solo las actividades con `recorrido_automatico = 1` (y sus subactividades) se recorren
 *    por su propio inicio vencido. El interruptor viene apagado por defecto.
 *  - Lo que ya inició (avance, estado o inicio real) o tiene fecha fija no se mueve.
 *  - La nueva fecha es el primer día hábil desde hoy según el calendario del nodo; se conserva
 *    su duración en días hábiles.
 *  - En actividades con subactividades se evalúan las hijas una por una: las pendientes se
 *    recorren y las que ya empezaron se quedan; el padre recalcula su envolvente.
 *  - Si el proyecto está en dependencias Automático, el movimiento se propaga por las
 *    relaciones (aunque la sucesora tenga el interruptor apagado). La cascada solo toca nodos
 *    sin iniciar y sin fecha fija; lo demás se conserva y se avisa como conflicto.
 *  - Fuera de Automático, una sucesora con Monitoreo activo también sigue a su predecesora
 *    cuando esta se mueve (propagarMonitoreo), sin tocar lo iniciado ni lo de fecha fija.
 *  - Cada ejecución con cambios se guarda para avisar y poder deshacer el último recorrido.
 */
class RecorridoAutomatico
{
    use AccesoDb;

    private const MAX_ITERACIONES = 60;
    private static ?bool $disponibleCache = null;

    // ==================== API pública ====================

    /** ¿La migración del recorrido está aplicada? */
    public static function disponible(): bool
    {
        if (self::$disponibleCache !== null) return self::$disponibleCache;
        try {
            $db = self::db();
            $c1 = $db->query("SHOW COLUMNS FROM actividades LIKE 'recorrido_automatico'");
            $c2 = $db->query("SHOW COLUMNS FROM proyectos LIKE 'recorrido_ultimo'");
            $t = $db->query("SHOW TABLES LIKE 'recorridos_automaticos'");
            return self::$disponibleCache = ($c1 && $c1->num_rows > 0 && $c2 && $c2->num_rows > 0 && $t && $t->num_rows > 0);
        } catch (\Throwable $e) {
            return self::$disponibleCache = false;
        }
    }

    /**
     * Comprueba los proyectos que aún no se han revisado hoy (o todos con $forzar).
     * Si se indica $soloProyecto, trabaja solo con ese proyecto (respaldo sin cron).
     * @return int proyectos comprobados
     */
    public static function ejecutarSiToca(?int $soloProyecto = null, bool $forzar = false, string $origen = 'web', ?string $hoy = null): int
    {
        if (!self::disponible()) return 0;
        $hoy = self::fechaValida($hoy) ?: date('Y-m-d');
        $n = 0;
        if ($soloProyecto) {
            $p = Proyecto::find($soloProyecto);
            if (!$p || !empty($p->archivado) || self::orgSoloLectura($p)) return 0;
            if (!$forzar && (string)($p->recorrido_ultimo ?? '') >= $hoy) return 0;
            self::ejecutarYMarcar($p, $origen, $hoy);
            return 1;
        }
        $where = "archivado = 0 AND (recorrido_ultimo IS NULL OR recorrido_ultimo < '" . self::esc($hoy) . "')";
        if ($forzar) $where = 'archivado = 0';
        foreach (self::filas("SELECT id FROM proyectos WHERE $where ORDER BY id") as $f) {
            $p = Proyecto::find((int)$f['id']);
            if (!$p || self::orgSoloLectura($p)) continue;
            try {
                self::ejecutarYMarcar($p, $origen, $hoy);
                $n++;
            } catch (\Throwable $e) {
                error_log('Recorrido automático · proyecto ' . (int)$p->id . ': ' . $e->getMessage());
            }
        }
        return $n;
    }

    /** Ejecuta el recorrido de un proyecto en el momento (p. ej. tras guardar una actividad) */
    public static function ejecutarAhora(Proyecto $p, string $origen = 'guardado', ?string $hoy = null): array
    {
        if (!self::disponible() || !empty($p->archivado) || self::orgSoloLectura($p)) return self::vacio();
        $hoy = self::fechaValida($hoy) ?: date('Y-m-d');
        return self::ejecutarYMarcar($p, $origen, $hoy);
    }

    /**
     * Propaga las dependencias a las actividades con Monitoreo activado cuando el proyecto no está
     * en modo Automático. Solo mueve sucesoras monitoreadas, sin iniciar y sin fecha fija.
     */
    public static function propagarMonitoreo(Proyecto $p, ?string $hoy = null): int
    {
        if (!self::disponible() || !empty($p->archivado) || self::orgSoloLectura($p)) return 0;
        $pid = (int)$p->id;
        $hoy = self::fechaValida($hoy) ?: date('Y-m-d');
        $db = self::db();
        $lock = 'pw_recorrido_' . $pid;
        $q = $db->query("SELECT GET_LOCK('" . self::esc($lock) . "', 5)");
        if (!$q || (int)$q->fetch_row()[0] !== 1) return 0;
        $movidas = 0;
        $propia = null;
        try {
            $propia = self::abrirTx();   // se llama desde ensayos y aceptaciones que ya tienen la suya
            $res = self::vacio();
            self::faseCascada($p, $hoy, $res, true, true);
            if ($res['cambios']) {
                self::efectos($pid, array_values($res['cambios']));
                self::guardarLog($pid, $hoy, 'dependencia', $res);
                $movidas = count($res['cambios']);
            }
            self::confirmarTx($propia);
        } catch (\Throwable $e) {
            if ($propia !== null) self::cancelarTx($propia);
            error_log('Monitoreo automático · dependencias: ' . $e->getMessage());
            $movidas = 0;
        } finally {
            try { $db->query("SELECT RELEASE_LOCK('" . self::esc($lock) . "')"); } catch (\Throwable $ignore) {}
        }
        return $movidas;
    }

    /** Último recorrido del proyecto si sigue vigente (sin deshacer), para mostrar el aviso */
    public static function ultimoAviso(int $pid): ?array
    {
        if (!self::disponible()) return null;
        $f = self::filas("SELECT id, fecha, origen, cambios_json, avisos_json, deshecho_en, creado FROM recorridos_automaticos WHERE proyecto_id = $pid ORDER BY id DESC LIMIT 1")[0] ?? null;
        if (!$f || !empty($f['deshecho_en'])) return null;
        $cambios = json_decode((string)$f['cambios_json'], true) ?: [];
        $avisos = json_decode((string)($f['avisos_json'] ?? ''), true) ?: [];
        if (!$cambios) return null;
        return [
            'id' => (int)$f['id'], 'fecha' => $f['fecha'], 'origen' => $f['origen'], 'creado' => $f['creado'],
            'cambios' => $cambios, 'avisos' => $avisos, 'deshecho_en' => null,
        ];
    }

    /**
     * Deshace el último recorrido automático del proyecto. Si una fecha cambió después, ese nodo
     * no se pisa: se omite y se informa.
     * @return array{ok: bool, restauradas: int, omitidas: int, error: string}
     */
    public static function deshacer(Proyecto $p, int $runId, int $usuarioId = 0): array
    {
        if (!self::disponible()) return ['ok' => false, 'restauradas' => 0, 'omitidas' => 0, 'error' => 'El monitoreo automático no está disponible en esta base de datos.'];
        $pid = (int)$p->id;
        $db = self::db();
        $lock = 'pw_recorrido_' . $pid;
        $q = $db->query("SELECT GET_LOCK('" . self::esc($lock) . "', 5)");
        if (!$q || (int)$q->fetch_row()[0] !== 1) {
            return ['ok' => false, 'restauradas' => 0, 'omitidas' => 0, 'error' => 'El monitoreo automático se está ejecutando. Inténtalo de nuevo en unos segundos.'];
        }
        try {
            $db->begin_transaction();
            $f = self::filas("SELECT id, cambios_json, deshecho_en FROM recorridos_automaticos WHERE proyecto_id = $pid ORDER BY id DESC LIMIT 1")[0] ?? null;
            if (!$f || !empty($f['deshecho_en'])) {
                $db->rollback();
                return ['ok' => false, 'restauradas' => 0, 'omitidas' => 0, 'error' => 'No hay cambios del monitoreo automático pendientes por deshacer.'];
            }
            if ($runId > 0 && (int)$f['id'] !== $runId) {
                $db->rollback();
                return ['ok' => false, 'restauradas' => 0, 'omitidas' => 0, 'error' => 'Solo se pueden deshacer los últimos cambios del monitoreo automático del proyecto.'];
            }
            $cambios = json_decode((string)$f['cambios_json'], true) ?: [];
            $restauradas = 0;
            $omitidas = 0;
            $padres = [];
            $afectadas = [];
            foreach ($cambios as $c) {
                $tipo = ($c['tipo'] ?? '') === 'subactividad' ? 'subactividad' : 'actividad';
                $id = (int)($c['id'] ?? 0);
                $tabla = $tipo === 'subactividad' ? 'subactividades' : 'actividades';
                if ($id <= 0) { $omitidas++; continue; }
                $actual = self::filas("SELECT fecha_inicio, fecha_fin FROM $tabla WHERE id = $id LIMIT 1")[0] ?? null;
                if (!$actual) { $omitidas++; continue; }
                $coincide = (string)$actual['fecha_inicio'] === (string)$c['nuevo_inicio'] && (string)$actual['fecha_fin'] === (string)$c['nuevo_fin'];
                if (!$coincide) { $omitidas++; continue; }
                $ini = self::esc((string)$c['inicio']);
                $fin = self::esc((string)$c['fin']);
                if (!$db->query("UPDATE $tabla SET fecha_inicio = '$ini', fecha_fin = '$fin' WHERE id = $id")) { $omitidas++; continue; }
                $restauradas++;
                $aid = (int)($c['actividad_id'] ?? 0);
                if ($aid > 0) $afectadas[$aid] = true;
                if ($tipo === 'subactividad' && $aid > 0) $padres['a' . $aid] = true;
            }
            if ($restauradas === 0) {
                $db->rollback();
                return ['ok' => false, 'restauradas' => 0, 'omitidas' => $omitidas, 'error' => 'No se pudo deshacer: las fechas del monitoreo ya cambiaron después.'];
            }
            if ($padres) self::recalcularPadres($pid, array_keys($padres));
            self::efectos($pid, array_map(fn($aid) => ['actividad_id' => $aid], array_keys($afectadas)));
            $db->query("UPDATE recorridos_automaticos SET deshecho_en = NOW(), deshecho_por = " . ($usuarioId > 0 ? $usuarioId : 'NULL') . " WHERE id = " . (int)$f['id']);
            $db->commit();
            return ['ok' => true, 'restauradas' => $restauradas, 'omitidas' => $omitidas, 'error' => ''];
        } catch (\Throwable $e) {
            try { $db->rollback(); } catch (\Throwable $ignore) {}
            error_log('Recorrido automático · deshacer: ' . $e->getMessage());
            return ['ok' => false, 'restauradas' => 0, 'omitidas' => 0, 'error' => 'No se pudieron deshacer los cambios del monitoreo. Inténtalo de nuevo.'];
        } finally {
            try { $db->query("SELECT RELEASE_LOCK('" . self::esc($lock) . "')"); } catch (\Throwable $ignore) {}
        }
    }

    // ==================== ejecución ====================

    private static function ejecutarYMarcar(Proyecto $p, string $origen, string $hoy): array
    {
        $res = self::procesar($p, $origen, $hoy);
        if (self::disponible()) {
            $h = self::esc($hoy);
            self::db()->query("UPDATE proyectos SET recorrido_ultimo = '$h' WHERE id = " . (int)$p->id);
            $p->recorrido_ultimo = $hoy;
        }
        return $res;
    }

    private static function procesar(Proyecto $p, string $origen, string $hoy): array
    {
        $pid = (int)$p->id;
        $db = self::db();
        $lock = 'pw_recorrido_' . $pid;
        $q = $db->query("SELECT GET_LOCK('" . self::esc($lock) . "', 5)");
        if (!$q || (int)$q->fetch_row()[0] !== 1) return self::vacio();
        $res = self::vacio();
        try {
            $db->begin_transaction();
            $snap = self::cargar($pid);
            self::faseDirecta($p, $snap, $hoy, $res);
            if ($res['cambios']) {
                $padres = [];
                foreach ($res['cambios'] as $c) {
                    if (($c['tipo'] ?? '') === 'subactividad' && !empty($c['actividad_id'])) $padres['a' . (int)$c['actividad_id']] = true;
                }
                if ($padres) self::recalcularPadres($pid, array_keys($padres));
                if (($p->modo_dependencias ?? 'apagado') === 'automatico') {
                    self::faseCascada($p, $hoy, $res);
                }
                self::efectos($pid, array_values($res['cambios']));
                self::guardarLog($pid, $hoy, $origen, $res);
            }
            $db->commit();
        } catch (\Throwable $e) {
            try { $db->rollback(); } catch (\Throwable $ignore) {}
            error_log('Recorrido automático · proyecto ' . $pid . ': ' . $e->getMessage());
            throw $e;
        } finally {
            try { $db->query("SELECT RELEASE_LOCK('" . self::esc($lock) . "')"); } catch (\Throwable $ignore) {}
        }
        return $res;
    }

    /** Recorre actividades y subactividades con el interruptor propio activado */
    private static function faseDirecta(Proyecto $p, array $snap, string $hoy, array &$res): void
    {
        $pid = (int)$p->id;
        $nodes = $snap['nodes'];
        foreach ($nodes as $n) {
            if ($n['tipo'] !== 'actividad' || empty($n['recorrido'])) continue;
            if (!empty($n['hijos'])) {
                foreach ($n['hijos'] as $cid) {
                    $c = $nodes[$cid] ?? null;
                    if (!$c || !self::sinIniciar($c)) continue;
                    if ((string)$c['inicio'] >= $hoy) continue;
                    if (!empty($n['fija']) || !empty($c['fija'])) {
                        self::aviso($res, $c, !empty($n['fija']) ? 'La actividad tiene fecha fija y no se movió' : 'La subactividad tiene fecha fija y no se movió');
                        continue;
                    }
                    $cal = new Calendario($pid, (int)$c['calendario_id']);
                    $mv = self::moverFecha($pid, $c, self::primerHabil($cal, $hoy));
                    if (!$mv['ok']) {
                        if ($mv['motivo'] !== '') self::aviso($res, $c, $mv['motivo']);
                        continue;
                    }
                    self::escribirNodo($c, $mv['inicio'], $mv['fin']);
                    self::registrarCambio($res, $c, $mv['inicio'], $mv['fin'], 'inicio_vencido', '');
                }
                continue;
            }
            if (!self::sinIniciar($n)) continue;
            if ((string)$n['inicio'] >= $hoy) continue;
            if (!empty($n['fija'])) {
                self::aviso($res, $n, 'La actividad tiene fecha fija y no se movió');
                continue;
            }
            $cal = new Calendario($pid, (int)$n['calendario_id']);
            $mv = self::moverFecha($pid, $n, self::primerHabil($cal, $hoy));
            if (!$mv['ok']) {
                if ($mv['motivo'] !== '') self::aviso($res, $n, $mv['motivo']);
                continue;
            }
            self::escribirNodo($n, $mv['inicio'], $mv['fin']);
            self::registrarCambio($res, $n, $mv['inicio'], $mv['fin'], 'inicio_vencido', '');
        }
    }

    /**
     * Propaga el movimiento por las dependencias del proyecto en modo Automático.
     * Solo se desplazan nodos sin iniciar y sin fecha fija; las relaciones que no se pueden
     * cumplir se quedan como conflicto y se avisan.
     */
    private static function faseCascada(Proyecto $p, string $hoy, array &$res, bool $soloMonitoreadas = false, bool $global = false): void
    {
        $pid = (int)$p->id;
        $blocked = [];
        $shiftedParents = [];

        for ($iter = 0; $iter < self::MAX_ITERACIONES; $iter++) {
            $snap = self::cargar($pid);
            $nodes = $snap['nodes'];
            $rels = $snap['rels'];
            if (!$rels) break;
            $affected = $global
                ? array_fill_keys(array_keys($nodes), true)
                : self::downstream(self::semillas($res['cambios'], $nodes), $rels);
            if (!$affected) break;

            $cal = new Calendario($pid);
            $rc = new RutaCritica($cal);
            $acts = [];
            $movable = [];
            foreach ($nodes as $id => $n) {
                $mov = self::puedeCascada($id, $n, $nodes, $affected, $blocked, $soloMonitoreadas);
                $acts[$id] = ['id' => $id, 'inicio' => $n['inicio'], 'fin' => $n['fin'], 'dur' => (int)$n['dur'], 'hito' => (int)$n['hito'], 'fija' => $mov ? 0 : 1];
                if ($mov) $movable[$id] = true;
            }
            if (!$movable) break;
            $deps = array_map(fn($r) => ['id' => $r['id'], 'pred' => $r['pred'], 'suc' => $r['suc'], 'tipo' => $r['tipo'], 'retraso' => (int)$r['retraso']], $rels);
            $calc = $rc->calcular($acts, $deps);
            if (!empty($calc['ciclo'])) break;

            $targets = [];
            foreach (array_keys($movable) as $id) {
                $k = $calc['acts'][$id] ?? null;
                if (!$k || (int)($k['empuje'] ?? 0) <= 0) continue;
                $n = $nodes[$id];
                $reqStart = (string)$k['es'];
                if ($reqStart <= (string)$n['inicio']) continue;

                if (empty($n['hijos'])) {
                    $t = ['inicio' => $reqStart, 'detalle' => self::predecesorasDetalle($id, $rels, $nodes)];
                    $targets[$id] = self::fusionarTarget($targets[$id] ?? null, $t);
                    continue;
                }

                // Actividad resumen: se traduce el empuje a sus subactividades movibles.
                if (isset($shiftedParents[$id])) {
                    $blocked[$id] = true;   // ya se intentó y sigue en conflicto: no insistir
                    continue;
                }
                $shiftedParents[$id] = true;
                $nd = max(1, $rc->difHab((string)$n['inicio'], $reqStart));
                $any = false;
                foreach ($n['hijos'] as $cid) {
                    $c = $nodes[$cid] ?? null;
                    if (!$c || !self::hijoMovible($c, $n, $blocked)) continue;
                    $calC = new Calendario($pid, (int)$c['calendario_id']);
                    $nuevoIni = $calC->sumarHabiles(self::primerHabil($calC, (string)$c['inicio']), $nd);
                    $t = ['inicio' => $nuevoIni, 'detalle' => 'Actividad ' . $n['codigo'] . ' (' . $n['nombre'] . ')'];
                    $targets[$cid] = self::fusionarTarget($targets[$cid] ?? null, $t);
                    $any = true;
                }
                if (!$any) $blocked[$id] = true;
            }
            if (!$targets) break;

            $applied = 0;
            $padres = [];
            foreach ($targets as $lid => $t) {
                $n = $nodes[$lid] ?? null;
                if (!$n) continue;
                $mv = self::moverFecha($pid, $n, (string)$t['inicio']);
                if (!$mv['ok']) {
                    if ($mv['motivo'] !== '') {
                        self::aviso($res, $n, $mv['motivo']);
                        $blocked[$lid] = true;
                    }
                    continue;
                }
                self::escribirNodo($n, $mv['inicio'], $mv['fin']);
                self::registrarCambio($res, $n, $mv['inicio'], $mv['fin'], 'dependencia', (string)($t['detalle'] ?? ''));
                if (!empty($n['padre'])) $padres[$n['padre']] = true;
                $applied++;
            }
            if ($applied === 0) break;
            if ($padres) self::recalcularPadres($pid, array_keys($padres));
        }

        if (!$soloMonitoreadas) self::avisosConflicto($pid, $res);
    }

    /** ¿Este nodo puede moverse en la cascada? Los padres se traducen a sus hijas. */
    private static function puedeCascada(string $id, array $n, array $nodes, array $affected, array $blocked, bool $soloMonitoreadas = false): bool
    {
        if (!isset($affected[$id]) || isset($blocked[$id]) || !empty($n['fija'])) return false;
        if ($soloMonitoreadas && empty($n['recorrido'])) return false;
        if (!empty($n['hijos'])) {
            foreach ($n['hijos'] as $cid) {
                $c = $nodes[$cid] ?? null;
                if ($c && self::hijoMovible($c, $n, $blocked)) return true;
            }
            return false;
        }
        if (!empty($n['padre'])) {
            $p = $nodes[$n['padre']] ?? null;
            if ($p && !empty($p['fija'])) return false;
        }
        return self::sinIniciar($n);
    }

    private static function hijoMovible(array $c, array $parent, array $blocked): bool
    {
        if (!empty($parent['fija']) || !empty($c['fija']) || isset($blocked[$c['id']])) return false;
        return self::sinIniciar($c);
    }

    /** Deja avisados los conflictos de dependencia que no se pudieron resolver */
    private static function avisosConflicto(int $pid, array &$res): void
    {
        if (!$res['cambios']) return;
        $snap = self::cargar($pid);
        $nodes = $snap['nodes'];
        $rels = $snap['rels'];
        if (!$rels) return;
        $affected = self::downstream(self::semillas($res['cambios'], $nodes), $rels);
        $cal = new Calendario($pid);
        $rc = new RutaCritica($cal);
        $acts = [];
        foreach ($nodes as $id => $n) {
            $acts[$id] = ['id' => $id, 'inicio' => $n['inicio'], 'fin' => $n['fin'], 'dur' => (int)$n['dur'], 'hito' => (int)$n['hito'], 'fija' => (int)$n['fija']];
        }
        $deps = array_map(fn($r) => ['id' => $r['id'], 'pred' => $r['pred'], 'suc' => $r['suc'], 'tipo' => $r['tipo'], 'retraso' => (int)$r['retraso']], $rels);
        try { $calc = $rc->calcular($acts, $deps); } catch (\Throwable $e) { return; }
        if (!empty($calc['ciclo'])) return;
        $yaAvisado = [];
        foreach (array_keys($res['avisos']) as $k) $yaAvisado[(string)strstr((string)$k, '|', true)] = true;
        foreach (array_keys($affected) as $id) {
            $n = $nodes[$id] ?? null;
            if (!$n || empty($calc['acts'][$id]['conflicto'])) continue;
            if (isset($res['cambios'][$id])) {
                self::aviso($res, $n, 'Sigue en conflicto con una dependencia después de moverse');
                continue;
            }
            if (isset($yaAvisado[$id])) continue;
            if (!empty($n['hijos'])) {
                if (!empty($n['fija'])) $motivo = 'La actividad tiene fecha fija y no se movió';
                else {
                    $notas = [];
                    if (self::tieneIniciadas($n, $nodes)) $notas[] = 'tiene subactividades ya iniciadas';
                    foreach ($n['hijos'] as $cid) if (!empty($nodes[$cid]['fija'])) { $notas[] = 'tiene subactividades con fecha fija'; break; }
                    $motivo = 'Conflicto de dependencia sin resolver' . ($notas ? ' (' . implode(' y ', $notas) . ')' : '');
                }
            } elseif (!self::sinIniciar($n)) {
                $motivo = 'Ya inició o tiene avance y no se movió';
            } elseif (!empty($n['fija'])) {
                $motivo = 'Tiene fecha fija y no se movió';
            } elseif (!empty($n['padre']) && !empty($nodes[$n['padre']]['fija'])) {
                $motivo = 'La actividad tiene fecha fija y no se movió';
            } else {
                $motivo = 'Conflicto de dependencia sin resolver';
            }
            self::aviso($res, $n, $motivo);
        }
    }

    // ==================== cálculos ====================

    /**
     * Calcula las fechas nuevas de un nodo a partir de un inicio propuesto.
     * @return array{ok: bool, inicio: string, fin: string, motivo: string}
     */
    private static function moverFecha(int $pid, array $n, string $nuevoInicio): array
    {
        $cal = new Calendario($pid, (int)($n['calendario_id'] ?? 0));
        $inicio = self::primerHabil($cal, $nuevoInicio);
        if (($n['restr_tipo'] ?? '') === 'no_antes' && !empty($n['restr_fecha'])) {
            $min = self::primerHabil($cal, (string)$n['restr_fecha']);
            if ($min > $inicio) $inicio = $min;
        }
        if ($inicio <= (string)$n['inicio']) return ['ok' => false, 'inicio' => '', 'fin' => '', 'motivo' => ''];
        $fin = !empty($n['hito']) ? $inicio : $cal->calcularFechaFin($inicio, max(1, (int)$n['dur']));
        if (in_array((string)($n['restr_tipo'] ?? ''), ['no_despues', 'terminar_antes'], true) && !empty($n['restr_fecha']) && $fin > (string)$n['restr_fecha']) {
            $lim = date('d/m/Y', strtotime((string)$n['restr_fecha']));
            return ['ok' => false, 'inicio' => '', 'fin' => '', 'motivo' => "Superaría el límite de fechas del $lim y no se movió"];
        }
        return ['ok' => true, 'inicio' => $inicio, 'fin' => $fin, 'motivo' => ''];
    }

    private static function primerHabil(Calendario $cal, string $fecha): string
    {
        $d = $fecha;
        for ($i = 0; $i < 400 && !$cal->esHabil($d); $i++) $d = date('Y-m-d', strtotime($d . ' +1 day'));
        return $d;
    }

    /** ¿El nodo no ha empezado? (avance 0, sin inicio real y estado no iniciado) */
    private static function sinIniciar(array $n): bool
    {
        if ((int)($n['progreso'] ?? 0) !== 0) return false;
        if ((string)($n['inicio_real'] ?? '') !== '') return false;
        return in_array((string)($n['status'] ?? 'no_iniciada'), ['no_iniciada', ''], true);
    }

    private static function tieneIniciadas(array $padre, array $nodes): bool
    {
        foreach ($padre['hijos'] ?? [] as $cid) {
            $c = $nodes[$cid] ?? null;
            if ($c && !self::sinIniciar($c)) return true;
        }
        return false;
    }

    private static function fusionarTarget(?array $actual, array $nuevo): array
    {
        if (!$actual || (string)$nuevo['inicio'] > (string)$actual['inicio']) return $nuevo;
        return $actual;
    }

    private static function predecesorasDetalle(string $id, array $rels, array $nodes): string
    {
        $preds = [];
        foreach ($rels as $r) {
            if ($r['suc'] === $id) $preds[] = (string)($nodes[$r['pred']]['codigo'] ?? $r['pred']);
        }
        $preds = array_values(array_unique($preds));
        return $preds ? 'Dependencia de ' . implode(', ', array_slice($preds, 0, 3)) : 'Dependencia';
    }

    private static function semillas(array $cambios, array $nodes): array
    {
        $sem = [];
        foreach ($cambios as $c) {
            $key = (string)($c['nodo'] ?? '');
            if ($key === '' || !isset($nodes[$key])) continue;
            $sem[$key] = true;
            if (!empty($nodes[$key]['padre'])) $sem[$nodes[$key]['padre']] = true;
        }
        return $sem;
    }

    private static function downstream(array $semillas, array $rels): array
    {
        if (!$semillas) return [];
        $adj = [];
        foreach ($rels as $r) $adj[$r['pred']][] = $r['suc'];
        $seen = $semillas;
        $cola = array_keys($semillas);
        while ($cola) {
            $x = array_shift($cola);
            foreach ($adj[$x] ?? [] as $y) {
                if (!isset($seen[$y])) { $seen[$y] = true; $cola[] = $y; }
            }
        }
        return $seen;
    }

    // ==================== escritura ====================

    private static function escribirNodo(array $n, string $inicio, string $fin): void
    {
        $tabla = $n['tipo'] === 'subactividad' ? 'subactividades' : 'actividades';
        $id = (int)$n['num'];
        $i = self::esc($inicio);
        $f = self::esc($fin);
        self::db()->query("UPDATE $tabla SET fecha_inicio = '$i', fecha_fin = '$f' WHERE id = $id");
    }

    private static function recalcularPadres(int $pid, array $padres): void
    {
        foreach (array_unique($padres) as $pk) {
            $aid = (int)preg_replace('/^a/', '', (string)$pk);
            if ($aid <= 0) continue;
            $act = Actividad::find($aid);
            if (!$act) continue;
            try {
                \Classes\Subactividades::recalcular($act, ['propagar' => false, 'hoja' => false]);
            } catch (\Throwable $e) {
                error_log('Recorrido automático · padre ' . $aid . ': ' . $e->getMessage());
            }
        }
    }

    /** Refresca partidas, materiales instalados y tablas vinculadas de las actividades tocadas */
    private static function efectos(int $pid, array $cambios): void
    {
        $acts = [];
        foreach ($cambios as $c) {
            $aid = (int)($c['actividad_id'] ?? 0);
            if ($aid > 0) $acts[$aid] = true;
        }
        $partidas = [];
        foreach (array_keys($acts) as $aid) {
            $a = Actividad::find($aid);
            if (!$a) continue;
            $partidas[(int)$a->partida_id] = true;
            try {
                \Model\SubactividadHoja::reflejar($a);
            } catch (\Throwable $e) {
                error_log('Recorrido automático · SheetFlow ' . $aid . ': ' . $e->getMessage());
            }
        }
        foreach (array_keys($partidas) as $partId) {
            $part = Partida::find($partId);
            if ($part) $part->recalcularFechas();
        }
        try {
            \Model\ActividadMaterial::sincronizarInstalacion($pid);
        } catch (\Throwable $e) {
        }
    }

    private static function guardarLog(int $pid, string $hoy, string $origen, array &$res): void
    {
        $cambios = array_values($res['cambios']);
        $avisos = array_values($res['avisos']);
        $db = self::db();
        $jc = self::esc(json_encode($cambios, JSON_UNESCAPED_UNICODE));
        $ja = self::esc(json_encode($avisos, JSON_UNESCAPED_UNICODE));
        $origen = substr(preg_replace('/[^a-z_]/i', '', $origen) ?: 'web', 0, 20);
        $db->query("INSERT INTO recorridos_automaticos (proyecto_id, fecha, origen, cambios_json, avisos_json) VALUES ($pid, '" . self::esc($hoy) . "', '$origen', '$jc', '$ja')");
        $res['id'] = (int)$db->insert_id;
        $res['movidas'] = count($cambios);
    }

    private static function registrarCambio(array &$res, array $n, string $nuevoInicio, string $nuevoFin, string $motivo, string $detalle): void
    {
        $key = (string)$n['id'];
        $aid = $n['tipo'] === 'subactividad' ? (int)$n['actividad_id'] : (int)$n['num'];
        if (!isset($res['cambios'][$key])) {
            $res['cambios'][$key] = [
                'nodo' => $key, 'tipo' => $n['tipo'], 'id' => (int)$n['num'], 'actividad_id' => $aid,
                'codigo' => $n['codigo'], 'nombre' => $n['nombre'],
                'actividad_codigo' => $n['actividad_codigo'] ?? $n['codigo'], 'actividad_nombre' => $n['actividad_nombre'] ?? $n['nombre'],
                'inicio' => $n['inicio'], 'fin' => $n['fin'],
                'nuevo_inicio' => $nuevoInicio, 'nuevo_fin' => $nuevoFin,
                'motivo' => $motivo, 'detalle' => $detalle,
            ];
            return;
        }
        $res['cambios'][$key]['nuevo_inicio'] = $nuevoInicio;
        $res['cambios'][$key]['nuevo_fin'] = $nuevoFin;
        if ($res['cambios'][$key]['motivo'] !== 'inicio_vencido') {
            $res['cambios'][$key]['motivo'] = $motivo;
            $res['cambios'][$key]['detalle'] = $detalle;
        }
    }

    private static function aviso(array &$res, array $n, string $motivo): void
    {
        $k = ($n['id'] ?? '') . '|' . $motivo;
        if (isset($res['avisos'][$k])) return;
        $res['avisos'][$k] = [
            'nodo' => (string)($n['id'] ?? ''), 'codigo' => (string)($n['codigo'] ?? ''), 'nombre' => (string)($n['nombre'] ?? ''),
            'actividad_codigo' => (string)($n['actividad_codigo'] ?? $n['codigo'] ?? ''), 'actividad_nombre' => (string)($n['actividad_nombre'] ?? $n['nombre'] ?? ''),
            'motivo' => $motivo,
        ];
    }

    // ==================== carga de datos ====================

    /** Nodos (actividades y subactividades) y relaciones del proyecto */
    private static function cargar(int $pid): array
    {
        $acts = self::filas(
            "SELECT a.id, a.codigo, a.nombre, a.fecha_inicio, a.fecha_fin, a.duracion_dias, a.hito, a.fecha_fija,
                    a.recorrido_automatico, a.progreso, a.status, a.fecha_inicio_real, a.calendario_id,
                    a.restriccion_tipo, a.restriccion_fecha, p.id AS partida_id
             FROM actividades a JOIN partidas p ON p.id = a.partida_id
             WHERE p.proyecto_id = $pid
             ORDER BY p.orden, p.codigo, a.orden, a.codigo, a.id"
        );
        $subs = self::filas(
            "SELECT s.id, s.actividad_id, s.nombre, s.fecha_inicio, s.fecha_fin, s.hito, s.fecha_fija,
                    s.progreso, s.status, s.fecha_inicio_real, s.calendario_id, s.restriccion_tipo, s.restriccion_fecha, s.orden
             FROM subactividades s
             JOIN actividades a ON a.id = s.actividad_id
             JOIN partidas p ON p.id = a.partida_id
             WHERE p.proyecto_id = $pid
             ORDER BY s.actividad_id, s.orden, s.fecha_inicio, s.id"
        );
        $porAct = [];
        foreach ($subs as $s) $porAct[(int)$s['actividad_id']][] = $s;

        $nodes = [];
        foreach ($acts as $a) {
            $aid = (int)$a['id'];
            $key = 'a' . $aid;
            $hijos = [];
            foreach ($porAct[$aid] ?? [] as $i => $s) {
                $sid = (int)$s['id'];
                $sk = 's' . $sid;
                $cal = new Calendario($pid, (int)($s['calendario_id'] ?? 0));
                $dur = (int)$s['hito'] === 1 ? 0 : max(1, (int)ceil($cal->calcularDuracion((string)$s['fecha_inicio'], (string)$s['fecha_fin'])));
                $nodes[$sk] = [
                    'id' => $sk, 'tipo' => 'subactividad', 'num' => $sid, 'padre' => $key, 'actividad_id' => $aid,
                    'codigo' => $a['codigo'] . '.' . ($i + 1), 'nombre' => (string)$s['nombre'],
                    'actividad_codigo' => (string)$a['codigo'], 'actividad_nombre' => (string)$a['nombre'],
                    'inicio' => (string)$s['fecha_inicio'], 'fin' => (string)$s['fecha_fin'], 'dur' => max(1, $dur),
                    'hito' => (int)$s['hito'], 'fija' => (int)$s['fecha_fija'],
                    'progreso' => (int)$s['progreso'], 'status' => (string)$s['status'],
                    'inicio_real' => $s['fecha_inicio_real'] ? (string)$s['fecha_inicio_real'] : '',
                    'calendario_id' => (int)($s['calendario_id'] ?? 0), 'partida_id' => (int)$a['partida_id'],
                    'restr_tipo' => (string)($s['restriccion_tipo'] ?? 'ninguna'), 'restr_fecha' => $s['restriccion_fecha'] ? (string)$s['restriccion_fecha'] : '',
                    'hijos' => [], 'recorrido' => (bool)(int)$a['recorrido_automatico'],
                ];
                $hijos[] = $sk;
            }
            $nodes[$key] = [
                'id' => $key, 'tipo' => 'actividad', 'num' => $aid, 'padre' => null,
                'codigo' => (string)$a['codigo'], 'nombre' => (string)$a['nombre'],
                'actividad_codigo' => (string)$a['codigo'], 'actividad_nombre' => (string)$a['nombre'],
                'inicio' => (string)$a['fecha_inicio'], 'fin' => (string)$a['fecha_fin'], 'dur' => max(0, (int)$a['duracion_dias']),
                'hito' => (int)$a['hito'], 'fija' => (int)$a['fecha_fija'],
                'progreso' => (int)$a['progreso'], 'status' => (string)$a['status'],
                'inicio_real' => $a['fecha_inicio_real'] ? (string)$a['fecha_inicio_real'] : '',
                'calendario_id' => (int)($a['calendario_id'] ?? 0), 'partida_id' => (int)$a['partida_id'],
                'restr_tipo' => (string)($a['restriccion_tipo'] ?? 'ninguna'), 'restr_fecha' => $a['restriccion_fecha'] ? (string)$a['restriccion_fecha'] : '',
                'hijos' => $hijos, 'recorrido' => (bool)(int)$a['recorrido_automatico'],
            ];
        }

        $rels = [];
        foreach (Dependencias::relacionesNodos($pid) as $r) {
            if (isset($nodes[$r['pred']], $nodes[$r['suc']])) $rels[] = $r;
        }
        return ['nodes' => $nodes, 'rels' => $rels];
    }

    private static function orgSoloLectura(Proyecto $p): bool
    {
        if (empty($p->organizacion_id)) return false;
        try {
            $org = Organizacion::find((int)$p->organizacion_id);
            return $org && method_exists($org, 'soloLectura') && $org->soloLectura();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function fechaValida(?string $fecha): string
    {
        return $fecha && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : '';
    }

    private static function vacio(): array
    {
        return ['cambios' => [], 'avisos' => [], 'id' => 0, 'movidas' => 0];
    }
}
