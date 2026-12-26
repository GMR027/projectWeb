<?php

namespace Classes;

/**
 * Centro de seguimiento de pendientes del proyecto.
 *
 * Los pendientes se derivan de cada módulo (actividades atrasadas, restricciones
 * vencidas, materiales y MSR con fechas vencidas, submittals, punch, RFI y cambios
 * por aprobar). En `seguimiento_items` solo se guarda el seguimiento humano:
 * responsable, nota, posposición, descarte, cierre automático e historial.
 *
 * El origen manda: si el pendiente desaparece de su módulo se cierra solo; si
 * vuelve a aparecer, se reabre salvo que se haya descartado.
 */
class Seguimiento
{
    use AccesoDb;

    /** Tipos de pendiente: etiqueta, icono y herramienta de la que sale */
    public const TIPOS = [
        'actividad' => ['titulo' => 'Actividad atrasada', 'icono' => 'fa-clock', 'herramienta' => 'programa'],
        'actividad_limite' => ['titulo' => 'Fecha límite vencida', 'icono' => 'fa-calendar-xmark', 'herramienta' => 'programa'],
        'restriccion' => ['titulo' => 'Restricción', 'icono' => 'fa-ban', 'herramienta' => 'restricciones'],
        'material_compra' => ['titulo' => 'Compra vencida', 'icono' => 'fa-cart-shopping', 'herramienta' => 'materiales'],
        'material_entrega' => ['titulo' => 'Entrega vencida', 'icono' => 'fa-truck-ramp-box', 'herramienta' => 'materiales'],
        'msr_envio' => ['titulo' => 'Envío de MSR pendiente', 'icono' => 'fa-paper-plane', 'herramienta' => 'msr'],
        'submittal' => ['titulo' => 'Submittal rechazado', 'icono' => 'fa-file-circle-exclamation', 'herramienta' => 'submittals'],
        'punch' => ['titulo' => 'Punch pendiente', 'icono' => 'fa-list-check', 'herramienta' => 'punch'],
        'rfi' => ['titulo' => 'RFI pendiente', 'icono' => 'fa-circle-question', 'herramienta' => 'rfi'],
        'cambio' => ['titulo' => 'Orden de cambio', 'icono' => 'fa-file-signature', 'herramienta' => 'cambios'],
        'vplan_nota' => ['titulo' => 'Nota del plano vencida', 'icono' => 'fa-note-sticky', 'herramienta' => 'vplan'],
    ];

    public const ESTADOS = [
        'pendiente' => ['titulo' => 'Pendiente', 'icono' => 'fa-circle-dot'],
        'en_atencion' => ['titulo' => 'En atención', 'icono' => 'fa-hand'],
        'pospuesto' => ['titulo' => 'Pospuesto', 'icono' => 'fa-clock-rotate-left'],
        'descartado' => ['titulo' => 'Descartado', 'icono' => 'fa-ban'],
        'resuelto' => ['titulo' => 'Resuelto', 'icono' => 'fa-circle-check'],
    ];

    public const MOTIVOS_DESCARTE = [
        'no_aplica' => 'No aplica',
        'duplicado' => 'Duplicado',
        'falso_positivo' => 'Falso positivo',
        'otro' => 'Otro motivo',
    ];

    public const EVENTOS = [
        'detectado' => 'Detectado',
        'tomado' => 'Tomado',
        'asignado' => 'Asignado',
        'pospuesto' => 'Pospuesto',
        'nota' => 'Nota',
        'descartado' => 'Descartado',
        'reactivado' => 'Reactivado',
        'resuelto_auto' => 'Resuelto automáticamente',
        'reabierto' => 'Reabierto',
    ];

    private static ?bool $disponibleCache = null;

    /** ¿Ya están las tablas de seguimiento? (si falta la migración la vista sigue funcionando en solo lectura) */
    public static function disponible(): bool
    {
        if (self::$disponibleCache !== null) return self::$disponibleCache;
        try {
            $r = self::db()->query("SHOW TABLES LIKE 'seguimiento_items'");
            $r2 = $r && $r->num_rows > 0 ? self::db()->query("SHOW TABLES LIKE 'seguimiento_eventos'") : null;
            return self::$disponibleCache = (bool)($r && $r->num_rows > 0 && $r2 && $r2->num_rows > 0);
        } catch (\Throwable $e) {
            return self::$disponibleCache = false;
        }
    }

    /** Para pruebas: olvida la comprobación de tablas */
    public static function reiniciarDisponible(): void
    {
        self::$disponibleCache = null;
    }

    // ---------- utilidades de fechas ----------

    private static function fecha(?string $fecha): string
    {
        return $fecha ? date('d/m/Y', strtotime($fecha)) : '';
    }

    public static function diasVencido(?string $fecha): int
    {
        if (!$fecha) return 0;
        $hoy = strtotime(date('Y-m-d'));
        $f = strtotime($fecha);
        return ($f && $f < $hoy) ? (int)floor(($hoy - $f) / 86400) : 0;
    }

    private static function diasTexto(int $dias): string
    {
        return max(0, $dias) . ' día' . ($dias === 1 ? '' : 's');
    }

    /** ¿Un ítem cuenta como activo (por atender / en atención, o pospuesto ya vencido)? */
    public static function esActivo(array $it): bool
    {
        $e = (string)($it['estado'] ?? '');
        if (in_array($e, ['pendiente', 'en_atencion'], true)) return true;
        return $e === 'pospuesto' && (empty($it['pospuesto_hasta']) || $it['pospuesto_hasta'] < date('Y-m-d'));
    }

    private static function permite(string $herramienta): bool
    {
        if (!function_exists('herramienta_permitida')) return true;
        return herramienta_permitida($herramienta);
    }

    // ---------- motor de pendientes (derivado de cada módulo) ----------

    /**
     * Pendientes vivos del proyecto, normalizados y ordenados por urgencia.
     * @return array<string, array> clave => item
     */
    public static function pendientes(int $pid): array
    {
        $pid = (int)$pid;
        if ($pid <= 0) return [];
        $hoy = date('Y-m-d');
        $items = [];

        // 1) Actividades atrasadas (progreso < 100 y fecha_fin vencida, sin hitos)
        if (self::permite('programa')) {
            $rows = self::filas("SELECT a.id, a.codigo, a.nombre, a.fecha_fin, a.progreso, a.prioridad, a.responsable, pa.codigo AS partida_codigo
                FROM actividades a JOIN partidas pa ON pa.id = a.partida_id
                WHERE pa.proyecto_id = $pid AND a.hito = 0 AND a.progreso < 100 AND a.fecha_fin < '$hoy'
                ORDER BY a.fecha_fin ASC, a.id ASC");
            foreach ($rows as $f) {
                $dias = self::diasVencido($f['fecha_fin']);
                $critico = in_array((string)$f['prioridad'], ['alta', 'critica'], true) || $dias >= 7;
                self::agregar($items, [
                    'clave' => 'actividad:' . (int)$f['id'],
                    'tipo' => 'actividad', 'ref_id' => (int)$f['id'],
                    'titulo' => $f['codigo'] . ' · ' . $f['nombre'],
                    'detalle' => 'Venció el ' . self::fecha($f['fecha_fin']) . ' (hace ' . self::diasTexto($dias) . ')'
                        . ($f['partida_codigo'] ? ' · Partida ' . $f['partida_codigo'] : '')
                        . ' · ' . (int)$f['progreso'] . '% de avance',
                    'severidad' => $critico ? 'critico' : 'aviso',
                    'vence' => $f['fecha_fin'],
                    'responsable' => (string)($f['responsable'] ?? ''),
                    'url' => '/programa?proyecto=' . $pid . '#fila-a' . (int)$f['id'],
                ]);
            }

            // 2) Actividades con fecha límite (no_despues / terminar_antes) vencida
            $rows = self::filas("SELECT a.id, a.codigo, a.nombre, a.restriccion_fecha, a.restriccion_tipo, a.progreso, a.responsable
                FROM actividades a JOIN partidas pa ON pa.id = a.partida_id
                WHERE pa.proyecto_id = $pid AND a.hito = 0 AND a.progreso < 100
                  AND a.restriccion_fecha IS NOT NULL AND a.restriccion_fecha < '$hoy'
                  AND a.restriccion_tipo IN ('no_despues','terminar_antes')
                ORDER BY a.restriccion_fecha ASC, a.id ASC");
            foreach ($rows as $f) {
                $dias = self::diasVencido($f['restriccion_fecha']);
                $etq = $f['restriccion_tipo'] === 'no_despues' ? 'No después de' : 'Terminar antes de';
                self::agregar($items, [
                    'clave' => 'actividad_limite:' . (int)$f['id'],
                    'tipo' => 'actividad_limite', 'ref_id' => (int)$f['id'],
                    'titulo' => $f['codigo'] . ' · ' . $f['nombre'],
                    'detalle' => 'Fecha límite vencida (' . $etq . '): ' . self::fecha($f['restriccion_fecha'])
                        . ' (hace ' . self::diasTexto($dias) . ') · ' . (int)$f['progreso'] . '% de avance',
                    'severidad' => 'critico',
                    'vence' => $f['restriccion_fecha'],
                    'responsable' => (string)($f['responsable'] ?? ''),
                    'url' => '/programa?proyecto=' . $pid . '#fila-a' . (int)$f['id'],
                ]);
            }
        }

        // 3) Restricciones activas con fecha límite vencida o recordatorio vencido/de hoy
        if (self::permite('restricciones')) {
            $rows = self::filas("SELECT r.id, r.codigo, r.descripcion, r.fecha, r.fecha_limite, r.responsable_texto,
                    t.nombre AS tipo, a.codigo AS act_codigo, a.nombre AS act_nombre,
                    (SELECT MIN(rr.fecha) FROM restriccion_recordatorios rr WHERE rr.restriccion_id = r.id AND rr.fecha <= '$hoy') AS rec_min
                FROM restricciones r
                JOIN tipos_restriccion t ON t.id = r.tipo_id
                JOIN actividades a ON a.id = r.actividad_id
                JOIN partidas pa ON pa.id = a.partida_id
                WHERE pa.proyecto_id = $pid AND r.estado = 'activa'
                  AND ((r.fecha_limite IS NOT NULL AND r.fecha_limite < '$hoy')
                       OR EXISTS (SELECT 1 FROM restriccion_recordatorios rr WHERE rr.restriccion_id = r.id AND rr.fecha <= '$hoy'))
                ORDER BY r.fecha_limite ASC, r.id ASC");
            foreach ($rows as $f) {
                $vence = null;
                $partes = [];
                if (!empty($f['fecha_limite']) && $f['fecha_limite'] < $hoy) {
                    $vence = $f['fecha_limite'];
                    $partes[] = 'Límite ' . self::fecha($f['fecha_limite']) . ' (vencido hace ' . self::diasTexto(self::diasVencido($f['fecha_limite'])) . ')';
                }
                if (!empty($f['rec_min'])) {
                    if ($vence === null || $f['rec_min'] < $vence) $vence = $f['rec_min'];
                    $dr = self::diasVencido($f['rec_min']);
                    $partes[] = 'Recordatorio del ' . self::fecha($f['rec_min']) . ($dr ? ' (hace ' . self::diasTexto($dr) . ')' : ' (hoy)');
                }
                $critico = !empty($f['fecha_limite']) && $f['fecha_limite'] < $hoy && self::diasVencido($f['fecha_limite']) >= 3;
                self::agregar($items, [
                    'clave' => 'restriccion:' . (int)$f['id'],
                    'tipo' => 'restriccion', 'ref_id' => (int)$f['id'],
                    'titulo' => $f['tipo'] . ' · ' . trim($f['act_codigo'] . ' ' . $f['act_nombre']),
                    'detalle' => ($f['descripcion'] ? self::corto((string)$f['descripcion'], 90) . ' · ' : '') . implode(' · ', $partes),
                    'severidad' => $critico ? 'critico' : 'aviso',
                    'vence' => $vence,
                    'responsable' => (string)($f['responsable_texto'] ?? ''),
                    'url' => '/restricciones/ver?proyecto=' . $pid . '&id=' . (int)$f['id'],
                ]);
            }
        }

        // 4) Materiales y MSR: compra / entrega con fecha programada vencida (deduplicado por material)
        $materiales = [];
        if (self::permite('materiales')) {
            foreach (self::filas("SELECT id, nombre, referencia, compra, fecha_compra_prog, fecha_compra_real, fecha_entrega_prog, fecha_entrega_real
                    FROM materiales WHERE proyecto_id = $pid") as $f) {
                $materiales[(int)$f['id']] = $f;
            }
        }
        $msr = [];
        if (self::permite('msr')) {
            $msr = self::filas("SELECT i.id, i.material_id, i.msr_id, i.status, i.fecha_envio_requerida, i.fecha_envio_real,
                    i.fecha_compra_prog, i.fecha_compra_real, i.fecha_entrega_prog, i.fecha_entrega_real,
                    m.nombre AS material, m.referencia AS referencia, ms.nombre AS msr_nombre
                FROM msr_items i
                JOIN materiales m ON m.id = i.material_id
                LEFT JOIN msrs ms ON ms.id = i.msr_id
                WHERE i.proyecto_id = $pid");
        }
        $matNombres = [];
        $matRefs = [];
        $venc = [];   // [material_id][compra|entrega] => lista de fechas vencidas con su fuente y enlace
        foreach ($materiales as $mid => $m) {
            $matNombres[$mid] = (string)$m['nombre'];
            $matRefs[$mid] = (string)($m['referencia'] ?? '');
            $urlMat = '/materiales/editar?proyecto=' . $pid . '&id=' . $mid;
            if ($m['compra'] === 'pendiente' && empty($m['fecha_compra_real']) && !empty($m['fecha_compra_prog']) && $m['fecha_compra_prog'] < $hoy) {
                $venc[$mid]['compra'][] = ['vence' => $m['fecha_compra_prog'], 'fuente' => 'Catálogo', 'url' => $urlMat];
            }
            if (empty($m['fecha_entrega_real']) && !empty($m['fecha_entrega_prog']) && $m['fecha_entrega_prog'] < $hoy) {
                $venc[$mid]['entrega'][] = ['vence' => $m['fecha_entrega_prog'], 'fuente' => 'Catálogo', 'url' => $urlMat];
            }
        }
        foreach ($msr as $f) {
            $mid = (int)$f['material_id'];
            $matNombres[$mid] ??= (string)$f['material'];
            $matRefs[$mid] ??= (string)($f['referencia'] ?? '');
            $urlMsr = !empty($f['msr_id']) ? '/msr/ver?proyecto=' . $pid . '&id=' . (int)$f['msr_id'] : '/msr?proyecto=' . $pid;
            $fuente = 'MSR' . (!empty($f['msr_nombre']) ? ' · ' . $f['msr_nombre'] : '');
            if (empty($f['fecha_compra_real']) && !empty($f['fecha_compra_prog']) && $f['fecha_compra_prog'] < $hoy) {
                $venc[$mid]['compra'][] = ['vence' => $f['fecha_compra_prog'], 'fuente' => $fuente, 'url' => $urlMsr];
            }
            if (empty($f['fecha_entrega_real']) && !empty($f['fecha_entrega_prog']) && $f['fecha_entrega_prog'] < $hoy) {
                $venc[$mid]['entrega'][] = ['vence' => $f['fecha_entrega_prog'], 'fuente' => $fuente, 'url' => $urlMsr];
            }
        }
        foreach ($venc as $mid => $tipos) {
            foreach (['compra' => ['Compra programada', 'material_compra'], 'entrega' => ['Entrega programada', 'material_entrega']] as $kind => [$etq, $tipo]) {
                if (empty($tipos[$kind])) continue;
                $lista = $tipos[$kind];
                usort($lista, fn($a, $b) => strcmp((string)$a['vence'], (string)$b['vence']));
                $primero = $lista[0];
                $dias = self::diasVencido($primero['vence']);
                $fuentes = array_values(array_unique(array_column($lista, 'fuente')));
                $detalle = $etq . ' vencida el ' . self::fecha($primero['vence']) . ' (hace ' . self::diasTexto($dias) . ')'
                    . (count($fuentes) > 1 ? ' · también en ' . implode(', ', array_slice($fuentes, 1)) : '')
                    . ' · ' . $fuentes[0];
                $nombre = $matNombres[$mid] ?? ('Material #' . $mid);
                $titulo = $nombre . (!empty($matRefs[$mid]) ? ' · ' . $matRefs[$mid] : '');
                self::agregar($items, [
                    'clave' => $tipo . ':' . $mid,
                    'tipo' => $tipo, 'ref_id' => $mid,
                    'titulo' => $titulo,
                    'detalle' => $detalle,
                    'severidad' => $dias >= 7 ? 'critico' : 'aviso',
                    'vence' => $primero['vence'],
                    'url' => $primero['url'],
                ]);
            }
        }

        // 5) MSR: envío requerido vencido y materiales en revisión / por resubmitir (P / RA)
        if (self::permite('msr')) {
            $estTxt = ['P' => 'En revisión', 'RA' => 'Resubmitir'];
            foreach ($msr as $f) {
                $st = (string)$f['status'];
                if (!in_array($st, ['P', 'RA'], true)) continue;
                $vence = !empty($f['fecha_envio_requerida']) ? (string)$f['fecha_envio_requerida'] : null;
                $vencido = $vence !== null && $vence < $hoy;
                $dias = $vence ? self::diasVencido($vence) : 0;
                $partes = [];
                if ($vence) {
                    $partes[] = ($vencido
                        ? 'Envío requerido el ' . self::fecha($vence) . ' (vencido, ' . self::diasTexto($dias) . ')'
                        : 'Envío requerido el ' . self::fecha($vence));
                } else {
                    $partes[] = 'Sin fecha de envío requerida';
                }
                if (!empty($f['fecha_envio_real'])) $partes[] = 'Enviado el ' . self::fecha($f['fecha_envio_real']);
                $partes[] = $estTxt[$st];
                if (!empty($f['msr_nombre'])) $partes[] = 'MSR: ' . $f['msr_nombre'];
                if (!empty($f['referencia'])) $partes[] = $f['referencia'];
                self::agregar($items, [
                    'clave' => 'msr_envio:' . (int)$f['id'],
                    'tipo' => 'msr_envio', 'ref_id' => (int)$f['id'],
                    'titulo' => (string)$f['material'],
                    'detalle' => implode(' · ', $partes),
                    'severidad' => ($vencido || $st === 'RA') ? 'critico' : 'aviso',
                    'vence' => $vence,
                    'url' => !empty($f['msr_id']) ? '/msr/ver?proyecto=' . $pid . '&id=' . (int)$f['msr_id'] : '/msr?proyecto=' . $pid,
                ]);
            }
        }

        // 6) Submittals rechazados (por resubmitir)
        if (self::permite('submittals')) {
            $rows = self::filas("SELECT s.id, s.numero_submittal, s.numero_trabajo, s.departamento, s.especialidad, s.fecha
                FROM submittals s WHERE s.proyecto_id = $pid AND s.estatus = 'rechazado'
                ORDER BY s.fecha ASC, s.id ASC");
            foreach ($rows as $f) {
                self::agregar($items, [
                    'clave' => 'submittal:' . (int)$f['id'],
                    'tipo' => 'submittal', 'ref_id' => (int)$f['id'],
                    'titulo' => 'Submittal ' . $f['numero_submittal'] . ($f['numero_trabajo'] !== '' ? ' · ' . $f['numero_trabajo'] : ''),
                    'detalle' => 'Rechazado · ' . ($f['especialidad'] ?: ($f['departamento'] ?: 'Sin especialidad'))
                        . ' · registrado el ' . self::fecha($f['fecha']) . ' · pendiente de resubmitir',
                    'severidad' => 'aviso',
                    'vence' => null,
                    'url' => '/submittals/ver?proyecto=' . $pid . '&id=' . (int)$f['id'],
                ]);
            }
        }

        // 7) Punch grave / crítico o con fecha límite vencida
        if (self::permite('punch')) {
            $rows = self::filas("SELECT id, titulo, severidad, estado, ubicacion, categoria, responsable, fecha_limite
                FROM punch_items WHERE proyecto_id = $pid AND estado IN ('abierto','en_proceso')
                  AND (severidad IN ('alta','critica') OR (fecha_limite IS NOT NULL AND fecha_limite < '$hoy'))
                ORDER BY fecha_limite ASC, id ASC");
            foreach ($rows as $f) {
                $vence = !empty($f['fecha_limite']) ? (string)$f['fecha_limite'] : null;
                $vencido = $vence !== null && $vence < $hoy;
                $dias = $vence ? self::diasVencido($vence) : 0;
                $partes = ['Severidad ' . $f['severidad']];
                if ($vence) {
                    $partes[] = $vencido
                        ? 'Límite vencido el ' . self::fecha($vence) . ' (' . self::diasTexto($dias) . ')'
                        : 'Límite ' . self::fecha($vence);
                }
                if (!empty($f['ubicacion'])) $partes[] = $f['ubicacion'];
                if (!empty($f['categoria'])) $partes[] = $f['categoria'];
                self::agregar($items, [
                    'clave' => 'punch:' . (int)$f['id'],
                    'tipo' => 'punch', 'ref_id' => (int)$f['id'],
                    'titulo' => (string)$f['titulo'],
                    'detalle' => implode(' · ', $partes),
                    'severidad' => ($f['severidad'] === 'critica' || $vencido) ? 'critico' : 'aviso',
                    'vence' => $vence,
                    'responsable' => (string)($f['responsable'] ?? ''),
                    'url' => '/punch/ver?proyecto=' . $pid . '&id=' . (int)$f['id'],
                ]);
            }
        }

        // 7b) Notas del Vplan pendientes con la fecha límite vencida. Solo de láminas visibles: la lista es la misma para todos
        if (self::permite('vplan') && \Model\VplanNota::conSeguimiento()) {
            $rows = self::filas("SELECT n.id, n.lamina_id, n.descripcion, n.responsable, n.fecha_limite, l.titulo
                FROM vplan_notas n JOIN vplan_laminas l ON l.id = n.lamina_id" . \Model\VplanLamina::sqlVivas('l') . "
                WHERE l.proyecto_id = $pid AND l.visible = 1 AND n.estado = 'pendiente' AND n.fecha_limite < '$hoy' ORDER BY n.fecha_limite, n.id");
            foreach ($rows as $f) {
                $vence = (string)$f['fecha_limite'];
                self::agregar($items, [
                    'clave' => 'vplan_nota:' . (int)$f['id'],
                    'tipo' => 'vplan_nota', 'ref_id' => (int)$f['id'],
                    'titulo' => mb_strimwidth(preg_replace('/\s+/u', ' ', trim((string)$f['descripcion'])), 0, 180, '…'),
                    'detalle' => 'Lámina «' . $f['titulo'] . '» · límite vencido el ' . self::fecha($vence) . ' (' . self::diasTexto(self::diasVencido($vence)) . ')',
                    'severidad' => 'aviso',
                    'vence' => $vence,
                    'responsable' => (string)$f['responsable'],
                    'url' => '/vplan/ver?proyecto=' . $pid . '&id=' . (int)$f['lamina_id'] . '&nota=' . (int)$f['id'],
                ]);
            }
        }

        // 8) RFI abiertos con fecha límite vencida o que bloquean una actividad pendiente
        if (self::permite('rfi')) {
            $rows = self::filas("SELECT r.id, r.numero, r.asunto, r.prioridad, r.fecha, r.fecha_limite, r.responsable,
                    (r.actividad_id IS NOT NULL AND EXISTS (SELECT 1 FROM actividades a JOIN partidas p ON p.id = a.partida_id
                        WHERE a.id = r.actividad_id AND p.proyecto_id = $pid AND a.progreso < 100)) AS bloquea
                FROM rfis r
                WHERE r.proyecto_id = $pid AND r.estado = 'abierto'
                  AND ((r.fecha_limite IS NOT NULL AND r.fecha_limite < '$hoy')
                       OR (r.actividad_id IS NOT NULL AND EXISTS (SELECT 1 FROM actividades a JOIN partidas p ON p.id = a.partida_id
                            WHERE a.id = r.actividad_id AND p.proyecto_id = $pid AND a.progreso < 100)))
                ORDER BY r.fecha_limite ASC, r.id ASC");
            foreach ($rows as $f) {
                $vence = !empty($f['fecha_limite']) ? (string)$f['fecha_limite'] : null;
                $vencido = $vence !== null && $vence < $hoy;
                $dias = $vence ? self::diasVencido($vence) : 0;
                $partes = ['Prioridad ' . $f['prioridad'], 'abierto desde ' . self::fecha($f['fecha'])];
                if ($vence) {
                    $partes[] = $vencido
                        ? 'límite vencido el ' . self::fecha($vence) . ' (' . self::diasTexto($dias) . ')'
                        : 'límite ' . self::fecha($vence);
                }
                if (!empty($f['bloquea'])) $partes[] = 'bloquea actividad';
                self::agregar($items, [
                    'clave' => 'rfi:' . (int)$f['id'],
                    'tipo' => 'rfi', 'ref_id' => (int)$f['id'],
                    'titulo' => $f['numero'] . ' · ' . $f['asunto'],
                    'detalle' => implode(' · ', $partes),
                    'severidad' => ($vencido || in_array((string)$f['prioridad'], ['alta', 'critica'], true)) ? 'critico' : 'aviso',
                    'vence' => $vence,
                    'responsable' => (string)($f['responsable'] ?? ''),
                    'url' => '/rfi?proyecto=' . $pid,
                ]);
            }
        }

        // 9) Órdenes de cambio solicitadas (por aprobar)
        if (self::permite('cambios')) {
            $rows = self::filas("SELECT id, numero, titulo, solicitante, fecha, impacto_costo, impacto_dias
                FROM ordenes_cambio WHERE proyecto_id = $pid AND estado = 'solicitada'
                ORDER BY fecha ASC, id ASC");
            foreach ($rows as $f) {
                $partes = ['Pendiente de aprobar', 'solicitada el ' . self::fecha($f['fecha'])];
                if ((float)$f['impacto_costo'] != 0.0) $partes[] = 'impacto $' . number_format((float)$f['impacto_costo'], 2);
                if ((int)$f['impacto_dias'] != 0) $partes[] = ((int)$f['impacto_dias']) . ' día(s)';
                self::agregar($items, [
                    'clave' => 'cambio:' . (int)$f['id'],
                    'tipo' => 'cambio', 'ref_id' => (int)$f['id'],
                    'titulo' => trim(($f['numero'] ? 'OC ' . $f['numero'] . ' · ' : '') . $f['titulo']),
                    'detalle' => implode(' · ', $partes),
                    'severidad' => 'aviso',
                    'vence' => null,
                    'url' => '/cambios/ver?proyecto=' . $pid . '&id=' . (int)$f['id'],
                ]);
            }
        }

        uasort($items, [self::class, 'comparar']);
        return $items;
    }

    private static function agregar(array &$items, array $it): void
    {
        $clave = (string)($it['clave'] ?? '');
        if ($clave === '') return;
        $items[$clave] = [
            'clave' => $clave,
            'tipo' => (string)$it['tipo'],
            'ref_id' => (int)($it['ref_id'] ?? 0),
            'titulo' => self::corto((string)($it['titulo'] ?? ''), 240),
            'detalle' => self::corto((string)($it['detalle'] ?? ''), 480),
            'severidad' => ($it['severidad'] ?? 'aviso') === 'critico' ? 'critico' : 'aviso',
            'vence' => !empty($it['vence']) ? (string)$it['vence'] : null,
            'responsable_origen' => (string)($it['responsable'] ?? ''),
            'url' => (string)($it['url'] ?? ''),
        ];
    }

    private static function comparar(array $a, array $b): int
    {
        $pa = ($a['severidad'] ?? '') === 'critico' ? 0 : 1;
        $pb = ($b['severidad'] ?? '') === 'critico' ? 0 : 1;
        if ($pa !== $pb) return $pa <=> $pb;
        $va = $a['vence'] ?? null;
        $vb = $b['vence'] ?? null;
        if ($va !== $vb) {
            if ($va === null) return 1;
            if ($vb === null) return -1;
            return strcmp($va, $vb);
        }
        return strcmp((string)($a['titulo'] ?? ''), (string)($b['titulo'] ?? ''));
    }

    /** Pendientes derivados sin tabla de seguimiento (solo lectura cuando falta la migración) */
    public static function efimeros(int $pid): array
    {
        $out = [];
        foreach (self::pendientes($pid) as $it) {
            $it['id'] = 0;
            $it['proyecto_id'] = $pid;
            $it['estado'] = 'pendiente';
            $it['responsable_id'] = null;
            $it['responsable_nombre'] = '';
            $it['nota'] = null;
            $it['pospuesto_hasta'] = null;
            $it['detectado_en'] = null;
            $it['actualizado_en'] = null;
            $it['resuelto_en'] = null;
            $it['resuelto_auto'] = 0;
            $it['resuelto_por'] = null;
            $it['motivo_cierre'] = '';
            $out[] = self::prepararFila($it);
        }
        return $out;
    }

    // ---------- sincronización y lectura ----------

    /**
     * Sincroniza los pendientes derivados con el seguimiento guardado:
     * da de alta los nuevos, actualiza el snapshot, cierra los que ya no existen y reabre los que vuelven.
     * @return array lista de ítems guardados (como listar)
     */
    public static function sincronizar(int $pid, ?array $derivados = null): array
    {
        $pid = (int)$pid;
        if ($pid <= 0 || !self::disponible()) return [];
        $derivados ??= self::pendientes($pid);
        $hoy = date('Y-m-d');
        $existentes = [];
        foreach (self::filas("SELECT * FROM seguimiento_items WHERE proyecto_id = $pid") as $f) {
            $existentes[(string)$f['clave']] = $f;
        }
        $vistos = [];
        foreach ($derivados as $clave => $d) {
            $vistos[$clave] = true;
            $snap = [
                'tipo' => (string)$d['tipo'],
                'ref_id' => (int)$d['ref_id'],
                'titulo' => (string)$d['titulo'],
                'detalle' => (string)$d['detalle'],
                'severidad' => $d['severidad'] === 'critico' ? 'critico' : 'aviso',
                'vence' => $d['vence'] ?: null,
                'url' => (string)($d['url'] ?? ''),
            ];
            if (!isset($existentes[$clave])) {
                $id = self::insertarItem($pid, $clave, $snap);
                if ($id > 0) {
                    self::evento($id, null, 'detectado', 'Detectado automáticamente (' . (self::TIPOS[$snap['tipo']]['titulo'] ?? $snap['tipo']) . ')');
                }
                continue;
            }
            $f = $existentes[$clave];
            $id = (int)$f['id'];
            $cambios = $snap;
            $evento = null;
            $estado = (string)$f['estado'];
            if ($estado === 'resuelto') {
                $cambios['estado'] = 'pendiente';
                $cambios['pospuesto_hasta'] = null;
                $cambios['resuelto_en'] = null;
                $cambios['resuelto_auto'] = 0;
                $cambios['resuelto_por'] = null;
                $cambios['motivo_cierre'] = '';
                $evento = ['reabierto', 'Volvió a aparecer en su módulo'];
            } elseif ($estado === 'pospuesto' && (empty($f['pospuesto_hasta']) || $f['pospuesto_hasta'] < $hoy)) {
                $cambios['estado'] = !empty($f['responsable_id']) ? 'en_atencion' : 'pendiente';
                $cambios['pospuesto_hasta'] = null;
                $evento = ['reactivado', 'Terminó la posposición'];
            }
            if (self::snapshotCambio($f, $snap) || $evento !== null) {
                self::actualizarItem($id, $cambios);
                if ($evento !== null) self::evento($id, null, $evento[0], $evento[1]);
            }
        }
        foreach ($existentes as $clave => $f) {
            if (isset($vistos[$clave])) continue;
            if (!in_array((string)$f['estado'], ['pendiente', 'en_atencion', 'pospuesto'], true)) continue;
            self::actualizarItem((int)$f['id'], [
                'estado' => 'resuelto',
                'pospuesto_hasta' => null,
                'resuelto_en' => date('Y-m-d H:i:s'),
                'resuelto_auto' => 1,
                'resuelto_por' => null,
                'motivo_cierre' => 'El pendiente dejó de existir en su módulo',
            ]);
            self::evento((int)$f['id'], null, 'resuelto_auto', 'El pendiente dejó de existir en su módulo');
        }
        return self::listar($pid);
    }

    private static function snapshotCambio(array $f, array $snap): bool
    {
        return (string)$f['tipo'] !== $snap['tipo']
            || (int)$f['ref_id'] !== (int)$snap['ref_id']
            || (string)$f['titulo'] !== (string)$snap['titulo']
            || (string)$f['detalle'] !== (string)$snap['detalle']
            || (string)$f['severidad'] !== (string)$snap['severidad']
            || (string)($f['vence'] ?? '') !== (string)($snap['vence'] ?? '')
            || (string)($f['url'] ?? '') !== (string)$snap['url'];
    }

    private static function insertarItem(int $pid, string $clave, array $d): int
    {
        $sql = "INSERT INTO seguimiento_items (proyecto_id, clave, tipo, ref_id, titulo, detalle, severidad, vence, url, estado, detectado_en)
            VALUES ($pid, '" . self::esc($clave) . "', '" . self::esc($d['tipo']) . "', " . (int)$d['ref_id'] . ", '"
            . self::esc($d['titulo']) . "', '" . self::esc($d['detalle']) . "', '" . ($d['severidad'] === 'critico' ? 'critico' : 'aviso') . "', "
            . ($d['vence'] ? "'" . self::esc($d['vence']) . "'" : 'NULL') . ", '" . self::esc($d['url']) . "', 'pendiente', NOW())";
        try {
            self::db()->query($sql);
            return (int)self::db()->insert_id;
        } catch (\Throwable $e) {
            error_log('Seguimiento: ' . $e->getMessage());
            return 0;
        }
    }

    private static function actualizarItem(int $id, array $campos): void
    {
        $permitidos = ['tipo', 'ref_id', 'titulo', 'detalle', 'severidad', 'vence', 'url', 'estado', 'responsable_id',
            'nota', 'pospuesto_hasta', 'resuelto_en', 'resuelto_auto', 'resuelto_por', 'motivo_cierre'];
        $partes = [];
        foreach ($campos as $k => $v) {
            if (!in_array($k, $permitidos, true)) continue;
            if ($v === null) $partes[] = "`$k` = NULL";
            elseif (is_int($v)) $partes[] = "`$k` = $v";
            elseif (is_bool($v)) $partes[] = "`$k` = " . ($v ? 1 : 0);
            else $partes[] = "`$k` = '" . self::esc((string)$v) . "'";
        }
        if (!$partes) return;
        $partes[] = 'actualizado_en = NOW()';
        try {
            self::db()->query("UPDATE seguimiento_items SET " . implode(', ', $partes) . " WHERE id = " . (int)$id);
        } catch (\Throwable $e) {
            error_log('Seguimiento: ' . $e->getMessage());
        }
    }

    private static function evento(int $itemId, ?int $usuarioId, string $accion, string $detalle = ''): void
    {
        $uid = $usuarioId ? (string)(int)$usuarioId : 'NULL';
        try {
            self::db()->query("INSERT INTO seguimiento_eventos (item_id, usuario_id, accion, detalle) VALUES ($itemId, $uid, '"
                . self::esc($accion) . "', '" . self::esc(self::corto($detalle, 480)) . "')");
        } catch (\Throwable $e) {
            error_log('Seguimiento: ' . $e->getMessage());
        }
    }

    public static function listar(int $pid): array
    {
        $rows = self::filas("SELECT s.*, u.nombre AS responsable_nombre FROM seguimiento_items s
            LEFT JOIN usuarios u ON u.id = s.responsable_id
            WHERE s.proyecto_id = " . (int)$pid);
        return array_map([self::class, 'prepararFila'], $rows);
    }

    public static function item(int $pid, string $clave): ?array
    {
        $row = self::filas("SELECT s.*, u.nombre AS responsable_nombre FROM seguimiento_items s
            LEFT JOIN usuarios u ON u.id = s.responsable_id
            WHERE s.proyecto_id = " . (int)$pid . " AND s.clave = '" . self::esc($clave) . "' LIMIT 1")[0] ?? null;
        return $row ? self::prepararFila($row) : null;
    }

    public static function prepararFila(array $f): array
    {
        $tipo = (string)($f['tipo'] ?? '');
        $estado = (string)($f['estado'] ?? 'pendiente');
        $infoT = self::TIPOS[$tipo] ?? ['titulo' => ucfirst(str_replace('_', ' ', $tipo)), 'icono' => 'fa-circle-exclamation'];
        $infoE = self::ESTADOS[$estado] ?? ['titulo' => ucfirst($estado), 'icono' => 'fa-circle'];
        $vence = !empty($f['vence']) ? (string)$f['vence'] : null;
        $activo = in_array($estado, ['pendiente', 'en_atencion'], true);
        $f['id'] = (int)($f['id'] ?? 0);
        $f['proyecto_id'] = (int)($f['proyecto_id'] ?? 0);
        $f['ref_id'] = (int)($f['ref_id'] ?? 0);
        $f['responsable_id'] = !empty($f['responsable_id']) ? (int)$f['responsable_id'] : null;
        $f['responsable_nombre'] = (string)($f['responsable_nombre'] ?? '');
        $f['tipo_label'] = $infoT['titulo'];
        $f['tipo_icono'] = $infoT['icono'];
        $f['estado_label'] = $infoE['titulo'];
        $f['estado_icono'] = $infoE['icono'];
        $f['vence'] = $vence;
        $f['dias_vencido'] = $vence ? self::diasVencido($vence) : 0;
        $f['vencido'] = $activo && $vence !== null && $vence < date('Y-m-d');
        return $f;
    }

    /** Eventos de todos los ítems del proyecto agrupados por item_id (de más reciente a más antiguo) */
    public static function eventosPorProyecto(int $pid): array
    {
        $out = [];
        $rows = self::filas("SELECT e.*, u.nombre AS usuario_nombre FROM seguimiento_eventos e
            JOIN seguimiento_items s ON s.id = e.item_id
            LEFT JOIN usuarios u ON u.id = e.usuario_id
            WHERE s.proyecto_id = " . (int)$pid . " ORDER BY e.id DESC");
        foreach ($rows as $f) {
            $f['item_id'] = (int)$f['item_id'];
            $f['id'] = (int)$f['id'];
            $f['accion_label'] = self::EVENTOS[(string)$f['accion']] ?? ucfirst((string)$f['accion']);
            $out[$f['item_id']][] = $f;
        }
        return $out;
    }

    public static function eventos(int $itemId): array
    {
        $out = [];
        $rows = self::filas("SELECT e.*, u.nombre AS usuario_nombre FROM seguimiento_eventos e
            LEFT JOIN usuarios u ON u.id = e.usuario_id WHERE e.item_id = " . (int)$itemId . " ORDER BY e.id DESC");
        foreach ($rows as $f) {
            $f['accion_label'] = self::EVENTOS[(string)$f['accion']] ?? ucfirst((string)$f['accion']);
            $out[] = $f;
        }
        return $out;
    }

    /** ¿Ya se sincronizó alguna vez este proyecto? (la campana usa el respaldo anterior si todavía no) */
    public static function tieneRegistros(int $pid): bool
    {
        if (!self::disponible()) return false;
        try {
            return (bool)(self::filas("SELECT 1 FROM seguimiento_items WHERE proyecto_id = " . (int)$pid . " LIMIT 1")[0] ?? null);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Resumen para la campana: pendientes activos con los más urgentes primero */
    public static function resumen(int $pid, int $limite = 5): array
    {
        if (!self::disponible()) return ['total' => 0, 'criticos' => 0, 'vencidos' => 0, 'items' => []];
        $hoy = date('Y-m-d');
        $rows = self::filas("SELECT s.*, u.nombre AS responsable_nombre FROM seguimiento_items s
            LEFT JOIN usuarios u ON u.id = s.responsable_id
            WHERE s.proyecto_id = " . (int)$pid . " AND (s.estado IN ('pendiente','en_atencion')
                OR (s.estado = 'pospuesto' AND (s.pospuesto_hasta IS NULL OR s.pospuesto_hasta < '$hoy')))
            ORDER BY (s.severidad = 'critico') DESC, (s.vence IS NULL), s.vence ASC, s.id ASC");
        $items = array_map([self::class, 'prepararFila'], $rows);
        $crit = 0;
        $venc = 0;
        foreach ($items as $it) {
            if ($it['severidad'] === 'critico') $crit++;
            if ($it['vencido']) $venc++;
        }
        return ['total' => count($items), 'criticos' => $crit, 'vencidos' => $venc, 'items' => array_slice($items, 0, max(1, $limite))];
    }

    /** Personas con acceso al proyecto que pueden ser responsables (dueño, equipo, accesos y admin) */
    public static function personas(int $pid): array
    {
        try {
            return Restricciones::responsables((int)$pid);
        } catch (\Throwable $e) {
            return [];
        }
    }

    // ---------- acciones de seguimiento ----------

    /**
     * Ejecuta una acción sobre un pendiente y registra el evento.
     * @return array{ok:bool, mensaje?:string, error?:string, item?:array}
     */
    public static function accion(int $pid, string $clave, string $accion, array $datos, array $usuario): array
    {
        $pid = (int)$pid;
        $clave = trim($clave);
        if ($pid <= 0 || $clave === '') return ['ok' => false, 'error' => 'Pendiente no válido.'];
        if (!self::disponible()) return ['ok' => false, 'error' => 'Falta aplicar la migración de seguimiento.'];
        self::sincronizar($pid);
        $f = self::filas("SELECT * FROM seguimiento_items WHERE proyecto_id = $pid AND clave = '" . self::esc($clave) . "' LIMIT 1")[0] ?? null;
        if (!$f) return ['ok' => false, 'error' => 'El pendiente ya no existe. Actualiza la página.'];
        $id = (int)$f['id'];
        $estado = (string)$f['estado'];
        $uid = (int)($usuario['id'] ?? 0);
        $nombre = trim((string)($usuario['nombre'] ?? '')) ?: 'Usuario';
        $hoy = date('Y-m-d');
        $activo = in_array($estado, ['pendiente', 'en_atencion', 'pospuesto'], true);
        $campos = null;
        $evento = null;
        $mensaje = '';

        switch ($accion) {
            case 'tomar':
                if (!$activo) return ['ok' => false, 'error' => 'Este pendiente ya no está activo.'];
                if ($uid <= 0) return ['ok' => false, 'error' => 'Tu sesión no es válida.'];
                $campos = ['estado' => 'en_atencion', 'responsable_id' => $uid, 'pospuesto_hasta' => null];
                $evento = ['tomado', 'Tomado por ' . $nombre];
                $mensaje = 'Pendiente asignado a ti.';
                break;

            case 'asignar':
                if (!$activo) return ['ok' => false, 'error' => 'Este pendiente ya no está activo.'];
                $rid = (int)($datos['responsable_id'] ?? 0);
                if ($rid > 0) {
                    $personas = self::personas($pid);
                    $encontrada = null;
                    foreach ($personas as $per) {
                        if ((int)$per['id'] === $rid) { $encontrada = (string)$per['nombre']; break; }
                    }
                    if ($encontrada === null) return ['ok' => false, 'error' => 'Esa persona no tiene acceso al proyecto.'];
                    $campos = ['responsable_id' => $rid];
                    if ($estado === 'pendiente') $campos['estado'] = 'en_atencion';
                    $evento = ['asignado', 'Asignado a ' . $encontrada];
                    $mensaje = 'Pendiente asignado a ' . $encontrada . '.';
                } else {
                    $campos = ['responsable_id' => null];
                    if ($estado === 'en_atencion') $campos['estado'] = 'pendiente';
                    $evento = ['asignado', 'Sin responsable'];
                    $mensaje = 'Pendiente sin responsable.';
                }
                break;

            case 'pospender':
                if (!$activo) return ['ok' => false, 'error' => 'Este pendiente ya no está activo.'];
                $dias = (int)($datos['dias'] ?? 0);
                $hasta = trim((string)($datos['hasta'] ?? ''));
                if ($dias > 0) {
                    $dias = min(60, max(1, $dias));
                    $hasta = date('Y-m-d', strtotime('+' . $dias . ' days'));
                    $etq = 'por ' . $dias . ' día' . ($dias === 1 ? '' : 's') . ' (hasta el ' . self::fecha($hasta) . ')';
                } else {
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) || !strtotime($hasta) || $hasta < $hoy) {
                        return ['ok' => false, 'error' => 'Elige cuántos días posponer o una fecha de hoy en adelante.'];
                    }
                    $etq = 'hasta el ' . self::fecha($hasta);
                }
                $campos = ['estado' => 'pospuesto', 'pospuesto_hasta' => $hasta];
                $evento = ['pospuesto', 'Pospuesto ' . $etq];
                $mensaje = 'Pendiente pospuesto ' . $etq . '.';
                break;

            case 'nota':
                $nota = trim((string)($datos['nota'] ?? ''));
                $nota = mb_substr($nota, 0, 2000);
                $antes = trim((string)($f['nota'] ?? ''));
                if ($nota === $antes) return ['ok' => true, 'mensaje' => 'La nota no cambió.', 'item' => self::item($pid, $clave)];
                $campos = ['nota' => $nota === '' ? null : $nota];
                $evento = ['nota', $nota === '' ? 'Nota eliminada' : 'Nota: ' . self::corto($nota, 300)];
                $mensaje = 'Nota guardada.';
                break;

            case 'descartar':
                if (!$activo) return ['ok' => false, 'error' => 'Solo se puede descartar un pendiente activo.'];
                $motivoKey = (string)($datos['motivo'] ?? 'no_aplica');
                if (!isset(self::MOTIVOS_DESCARTE[$motivoKey])) $motivoKey = 'otro';
                $texto = trim((string)($datos['motivo_texto'] ?? ''));
                if ($motivoKey === 'otro' && $texto === '') return ['ok' => false, 'error' => 'Escribe el motivo del descarte.'];
                $motivo = self::MOTIVOS_DESCARTE[$motivoKey] . ($texto !== '' ? ': ' . self::corto($texto, 180) : '');
                $campos = ['estado' => 'descartado', 'motivo_cierre' => $motivo, 'pospuesto_hasta' => null];
                $evento = ['descartado', 'Descartado: ' . $motivo];
                $mensaje = 'Pendiente descartado.';
                break;

            case 'reactivar':
                if ($estado !== 'descartado') return ['ok' => false, 'error' => 'Solo se puede reactivar un pendiente descartado.'];
                $campos = ['estado' => !empty($f['responsable_id']) ? 'en_atencion' : 'pendiente', 'motivo_cierre' => '', 'pospuesto_hasta' => null];
                $evento = ['reactivado', 'Reactivado manualmente'];
                $mensaje = 'Pendiente reactivado.';
                break;

            default:
                return ['ok' => false, 'error' => 'Acción no válida.'];
        }

        self::actualizarItem($id, $campos);
        if ($evento !== null) self::evento($id, $uid > 0 ? $uid : null, $evento[0], $evento[1]);
        return ['ok' => true, 'mensaje' => $mensaje, 'item' => self::item($pid, $clave)];
    }

    // ---------- trabajo programado (sincronización diaria) ----------

    private static function marca(): string
    {
        return __DIR__ . '/../storage/seguimiento_programado.json';
    }

    private static function leerMarca(): array
    {
        $j = is_file(self::marca()) ? json_decode((string)@file_get_contents(self::marca()), true) : null;
        return is_array($j) ? $j : [];
    }

    /** ¿Ya toca sincronizar hoy? (un reintento cada 30 min si falló) */
    public static function pendiente(): bool
    {
        if (!self::disponible()) return false;
        $m = self::leerMarca();
        if (($m['ok'] ?? '') === date('Y-m-d')) return false;
        return time() - (int)($m['intento'] ?? 0) > 1800;
    }

    /** Corre si toca (o si se fuerza). Devuelve null si no tocaba o ya había otra corrida en marcha */
    public static function ejecutarSiToca(bool $forzar = false): ?array
    {
        if (!self::disponible()) return null;
        $lock = @fopen(self::marca() . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return null;
        try {
            if (!$forzar && !self::pendiente()) return null;
            $r = self::ejecutar();
            $fallos = count(array_filter($r, fn($x) => !$x['ok']));
            @file_put_contents(self::marca(), json_encode(['intento' => time(), 'ok' => $fallos ? (self::leerMarca()['ok'] ?? '') : date('Y-m-d')]));
            return $r;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Sincroniza todos los proyectos (uno por uno; un fallo no detiene al resto) */
    public static function ejecutar(): array
    {
        $r = [];
        foreach (self::filas("SELECT id, nombre FROM proyectos ORDER BY id") as $f) {
            $pid = (int)$f['id'];
            try {
                $items = self::sincronizar($pid);
                $activos = count(array_filter($items, fn($x) => self::esActivo($x)));
                $r[$pid] = ['ok' => true, 'mensaje' => $activos . ' pendiente(s) activo(s)'];
            } catch (\Throwable $e) {
                error_log('Seguimiento programado (' . $pid . '): ' . $e->getMessage());
                $r[$pid] = ['ok' => false, 'mensaje' => 'Error: ' . $e->getMessage()];
            }
        }
        return $r;
    }
}
