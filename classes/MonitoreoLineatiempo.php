<?php

namespace Classes;

use Model\Proyecto;

/**
 * Historial de cambios de la Línea de tiempo activa.
 *
 * Cuando el monitoreo está activo en un proyecto:
 *  - al activarlo se guarda una captura (snapshot de todos los nodos del proyecto + filtros visibles);
 *  - cada gesto de arrastre/redimensionado en /lineatiempo registra un evento con su motivo,
 *    las fechas antes/después y todos los nodos afectados (hijas, padre y dependencias automáticas).
 *
 * Solo aplica a movimientos hechos desde la Línea de tiempo (`origen=lineatiempo`).
 * La migración `database/migracion_lineatiempo_historial.sql` crea las tablas; si falta,
 * `disponible()` devuelve false y la Línea de tiempo sigue funcionando como antes.
 */
class MonitoreoLineatiempo
{
    use AccesoDb;

    /** Motivos que se muestran en el modal (clave => [título, descripción]) */
    public const MOTIVOS = [
        'propio' => [
            'titulo' => 'Ajuste propio del programador',
            'desc' => 'Reprogramación interna del equipo de planeación',
        ],
        'cliente' => [
            'titulo' => 'Solicitud del cliente',
            'desc' => 'El cliente pidió cambiar las fechas',
        ],
        'restriccion' => [
            'titulo' => 'Restricción o cambio de alcance',
            'desc' => 'Una restricción, material o cambio de alcance obligó a moverla',
        ],
        'vencida' => [
            'titulo' => 'Reprogramación por fecha vencida (atraso)',
            'desc' => 'La actividad ya había vencido o se atrasó',
        ],
        'otro' => [
            'titulo' => 'Otro motivo',
            'desc' => 'Escribe abajo el motivo del cambio',
        ],
    ];

    public const MOTIVO_SIN = 'sin_motivo';

    /** Catálogo completo para panel, chips y reporte (incluye el motivo automático «Sin motivo») */
    public const MOTIVOS_TODOS = self::MOTIVOS + [
        self::MOTIVO_SIN => [
            'titulo' => 'Sin motivo',
            'desc' => 'El usuario cerró la ventana sin indicar motivo',
        ],
    ];

    public const ROLES = [
        'principal' => 'Actividad movida',
        'padre' => 'Actividad padre (envolvente)',
        'hija' => 'Subactividad',
        'dependencia' => 'Dependencia automática',
    ];

    private static ?bool $disponibleCache = null;

    /** ¿Están creadas las 4 tablas del historial? Cache por petición. */
    public static function disponible(): bool
    {
        if (self::$disponibleCache !== null) return self::$disponibleCache;
        try {
            $db = self::db();
            foreach (['lineatiempo_monitoreo', 'lineatiempo_capturas', 'lineatiempo_eventos', 'lineatiempo_evento_afectados'] as $t) {
                $r = $db->query("SHOW TABLES LIKE '" . self::esc($t) . "'");
                if (!$r || !$r->num_rows) return self::$disponibleCache = false;
            }
            return self::$disponibleCache = true;
        } catch (\Throwable $e) {
            return self::$disponibleCache = false;
        }
    }

    public static function motivoValido(string $clave): bool
    {
        return isset(self::MOTIVOS_TODOS[$clave]);
    }

    /** Devuelve el mensaje de error si el motivo/nota no son válidos; null si están bien */
    public static function validarMotivo(string $motivo, string $nota): ?string
    {
        if (!self::motivoValido($motivo)) return 'Motivo de cambio no válido';
        if ($motivo === 'otro' && trim($nota) === '') return 'Describe el motivo del cambio.';
        if (mb_strlen(trim($nota)) > 500) return 'La nota no puede superar 500 caracteres.';
        return null;
    }

    public static function etiquetaMotivo(string $clave): string
    {
        return self::MOTIVOS_TODOS[$clave]['titulo'] ?? ucfirst(str_replace('_', ' ', $clave));
    }

    public static function etiquetaRol(string $rol): string
    {
        return self::ROLES[$rol] ?? $rol;
    }

    /** Deja solo claves conocidas de los filtros de la vista para guardarlos con la captura */
    public static function sanearFiltros(array $f): array
    {
        $out = [];
        if (isset($f['partida'])) $out['partida'] = (int)$f['partida'];
        if (isset($f['estado'])) $out['estado'] = mb_substr((string)$f['estado'], 0, 20);
        if (isset($f['estados'])) {
            $out['estados'] = array_values(array_intersect(
                array_map('strval', is_array($f['estados']) ? $f['estados'] : [$f['estados']]),
                ['no_iniciada', 'en_proceso', 'completada']
            ));
        }
        foreach (['restriccion', 'icono'] as $k) if (array_key_exists($k, $f)) $out[$k] = !empty($f[$k]);
        if (isset($f['sub'])) $out['sub'] = !empty($f['sub']) ? 1 : 0;
        if (isset($f['mes']) && preg_match('/^\d{4}-\d{2}$/', (string)$f['mes'])) $out['mes'] = (string)$f['mes'];
        return $out;
    }

    // ==================== instantáneas y comparación ====================

    /**
     * Nodos actuales del proyecto para detectar cambios de fechas. Clave = «a<id>» / «s<id>»
     * (mismo formato que Dependencias::nodos). Incluye datos para el reporte y los afectados.
     * @return array<string, array<string, mixed>>
     */
    public static function instantanea(int $pid, bool $conRestricciones = false): array
    {
        $out = [];
        try {
            $nodos = Dependencias::nodos($pid);
        } catch (\Throwable $e) {
            error_log('Monitoreo de la Línea de tiempo · instantánea: ' . $e->getMessage());
            return [];
        }
        $restAct = $restSub = [];
        if ($conRestricciones) {
            try {
                foreach (self::filas(
                    "SELECT r.actividad_id AS id, COUNT(*) n
                     FROM restricciones r JOIN actividades a ON a.id = r.actividad_id
                     JOIN partidas p ON p.id = a.partida_id
                     WHERE p.proyecto_id = $pid AND r.estado = 'activa' AND r.subactividad_id IS NULL
                     GROUP BY r.actividad_id"
                ) as $r) $restAct[(int)$r['id']] = (int)$r['n'];
                foreach (self::filas(
                    "SELECT r.subactividad_id AS id, COUNT(*) n
                     FROM restricciones r JOIN subactividades s ON s.id = r.subactividad_id
                     JOIN actividades a ON a.id = s.actividad_id
                     JOIN partidas p ON p.id = a.partida_id
                     WHERE p.proyecto_id = $pid AND r.estado = 'activa'
                     GROUP BY r.subactividad_id"
                ) as $r) $restSub[(int)$r['id']] = (int)$r['n'];
            } catch (\Throwable $e) {
                // Sin restricciones disponibles: la instantánea sigue sirviendo para fechas
            }
        }
        foreach ($nodos as $clave => $n) {
            $esSub = str_starts_with((string)$clave, 's');
            $nodoId = (int)substr((string)$clave, 1);
            $actId = $esSub ? (int)($n['actividad_id'] ?? 0) : $nodoId;
            $out[(string)$clave] = [
                'clave' => (string)$clave,
                'timeline_id' => $esSub ? 's' . $nodoId : $nodoId,
                'nodo_tipo' => $esSub ? 'subactividad' : 'actividad',
                'nodo_id' => $nodoId,
                'actividad_id' => $actId,
                'padre_clave' => $esSub ? 'a' . $actId : null,
                'codigo' => (string)($n['codigo'] ?? ''),
                'nombre' => (string)($n['nombre'] ?? ''),
                'partida_id' => (int)($n['partida_id'] ?? 0),
                'partida' => (string)($n['partida'] ?? ''),
                'partida_codigo' => (string)($n['partida_codigo'] ?? ''),
                'color' => (string)($n['color'] ?? ''),
                'fecha_inicio' => (string)($n['fecha_inicio'] ?? ''),
                'fecha_fin' => (string)($n['fecha_fin'] ?? ''),
                'duracion_dias' => (int)($n['duracion_dias'] ?? 0),
                'hito' => (int)($n['hito'] ?? 0),
                'fecha_fija' => (int)($n['fecha_fija'] ?? 0),
                'progreso' => (int)($n['progreso'] ?? 0),
                'status' => (string)($n['status'] ?? ''),
                'calendario_id' => (int)($n['calendario_id'] ?? 0),
                'restricciones' => $esSub ? (int)($restSub[$nodoId] ?? 0) : (int)($restAct[$nodoId] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * Compara dos instantáneas y devuelve los nodos cuya fecha o duración cambió.
     * @return array<int, array<string, mixed>> rol, antes/después, desplazamiento y cambio de duración
     */
    public static function cambios(int $pid, array $antes, array $despues, ?string $principalClave = null): array
    {
        $out = [];
        $principal = $despues[$principalClave] ?? $antes[$principalClave] ?? null;
        $principalEsSub = $principal && $principal['nodo_tipo'] === 'subactividad';
        $principalId = $principal ? (int)$principal['nodo_id'] : 0;
        foreach ($despues as $clave => $n) {
            $a = $antes[$clave] ?? null;
            if (!$a) continue;   // nodo creado después: no es un movimiento de fechas
            if ($a['fecha_inicio'] === $n['fecha_inicio'] && $a['fecha_fin'] === $n['fecha_fin']
                && (int)$a['duracion_dias'] === (int)$n['duracion_dias']) continue;
            if ($principalClave !== null && $clave === $principalClave) $rol = 'principal';
            elseif ($principalEsSub && $clave === ($principal['padre_clave'] ?? '')) $rol = 'padre';
            elseif (!$principalEsSub && $principal && $n['nodo_tipo'] === 'subactividad' && (int)$n['actividad_id'] === $principalId) $rol = 'hija';
            else $rol = 'dependencia';
            $desp = self::desplazamientoInicio($pid, (int)$n['calendario_id'], (string)$a['fecha_inicio'], (string)$n['fecha_inicio']);
            $out[] = [
                'clave' => (string)$clave,
                'id' => $n['timeline_id'],
                'tipo' => $n['nodo_tipo'],
                'nodo_tipo' => $n['nodo_tipo'],
                'nodo_id' => (int)$n['nodo_id'],
                'codigo' => $n['codigo'],
                'nombre' => $n['nombre'],
                'partida_id' => (int)$n['partida_id'],
                'partida' => $n['partida'],
                'partida_codigo' => $n['partida_codigo'],
                'rol' => $rol,
                'rol_titulo' => self::etiquetaRol($rol),
                'fecha_inicio_antes' => (string)$a['fecha_inicio'],
                'fecha_fin_antes' => (string)$a['fecha_fin'],
                'duracion_antes' => (int)$a['duracion_dias'],
                'fecha_inicio_despues' => (string)$n['fecha_inicio'],
                'fecha_fin_despues' => (string)$n['fecha_fin'],
                'duracion_despues' => (int)$n['duracion_dias'],
                'desplazamiento_dias' => $desp,
                'cambio_duracion_dias' => (int)$n['duracion_dias'] - (int)$a['duracion_dias'],
            ];
        }
        // El principal primero; luego hijas/padre y dependencias
        $orden = ['principal' => 1, 'padre' => 2, 'hija' => 2, 'dependencia' => 3];
        usort($out, fn($x, $y) => [$orden[$x['rol']] ?? 9, $x['codigo']] <=> [$orden[$y['rol']] ?? 9, $y['codigo']]);
        return $out;
    }

    /** Días hábiles entre dos fechas de inicio (excluye el día final; firmado) */
    private static function desplazamientoInicio(int $pid, int $calId, string $desde, string $hasta): int
    {
        if ($desde === '' || $hasta === '' || $desde === $hasta) return 0;
        static $cals = [];
        try {
            if (!isset($cals[$pid . ':' . $calId])) $cals[$pid . ':' . $calId] = new Calendario($pid, $calId);
            $cal = $cals[$pid . ':' . $calId];
            $signo = $desde < $hasta ? 1 : -1;
            [$a, $b] = $signo > 0 ? [$desde, $hasta] : [$hasta, $desde];
            $total = 0.0;
            for ($d = new \DateTime($a); $d->format('Y-m-d') < $b; $d->modify('+1 day')) {
                $total += $cal->getFactor($d->format('Y-m-d'));
            }
            return $signo * (int)round($total);
        } catch (\Throwable $e) {
            return (int)round((strtotime($hasta) - strtotime($desde)) / 86400);
        }
    }

    // ==================== estado, activar y desactivar ====================

    /** Estado del monitoreo y conteos del proyecto */
    public static function estado(int $pid): array
    {
        $out = [
            'disponible' => self::disponible(),
            'activo' => false,
            'captura_id' => null,
            'iniciado_por' => '',
            'iniciado_por_id' => null,
            'iniciado_en' => '',
            'detenido_en' => '',
            'capturas' => 0,
            'total_eventos' => 0,
            'total_afectados' => 0,
            'ultimo_evento' => '',
            'captura_resumen' => null,
            'captura_creada' => '',
        ];
        if (!$out['disponible']) return $out;
        $f = self::filas(
            "SELECT m.*, COALESCE(u.nombre, '') AS iniciado_nombre
             FROM lineatiempo_monitoreo m LEFT JOIN usuarios u ON u.id = m.iniciado_por
             WHERE m.proyecto_id = $pid LIMIT 1"
        )[0] ?? null;
        if ($f) {
            $out['activo'] = (int)$f['activo'] === 1;
            $out['captura_id'] = $f['captura_id'] !== null ? (int)$f['captura_id'] : null;
            $out['iniciado_por'] = (string)($f['iniciado_nombre'] ?? '');
            $out['iniciado_por_id'] = $f['iniciado_por'] !== null ? (int)$f['iniciado_por'] : null;
            $out['iniciado_en'] = (string)($f['iniciado_en'] ?? '');
            $out['detenido_en'] = (string)($f['detenido_en'] ?? '');
        }
        $c = self::filas("SELECT COUNT(*) n FROM lineatiempo_capturas WHERE proyecto_id = $pid")[0] ?? null;
        $out['capturas'] = (int)($c['n'] ?? 0);
        $e = self::filas(
            "SELECT COUNT(*) n, COALESCE(SUM(afectados_total), 0) af, MAX(creado) ultimo
             FROM lineatiempo_eventos WHERE proyecto_id = $pid"
        )[0] ?? null;
        $out['total_eventos'] = (int)($e['n'] ?? 0);
        $out['total_afectados'] = (int)($e['af'] ?? 0);
        $out['ultimo_evento'] = (string)($e['ultimo'] ?? '');
        if ($out['captura_id']) {
            $cap = self::filas(
                "SELECT resumen_json, creado FROM lineatiempo_capturas WHERE id = " . (int)$out['captura_id']
                . " AND proyecto_id = $pid LIMIT 1"
            )[0] ?? null;
            if ($cap) {
                $res = json_decode((string)($cap['resumen_json'] ?? ''), true);
                $out['captura_resumen'] = is_array($res) ? $res : null;
                $out['captura_creada'] = (string)($cap['creado'] ?? '');
            }
        }
        return $out;
    }

    /** Activa el monitoreo y guarda una captura inicial si aún no estaba activo. */
    public static function activar(Proyecto $p, array $filtros = [], ?array $usuario = null): array
    {
        $pid = (int)$p->id;
        $uid = (int)($usuario['id'] ?? 0) ?: null;
        $db = self::db();
        $db->begin_transaction();
        try {
            $db->query("INSERT IGNORE INTO lineatiempo_monitoreo (proyecto_id, activo) VALUES ($pid, 0)");
            $r = $db->query("SELECT activo FROM lineatiempo_monitoreo WHERE proyecto_id = $pid FOR UPDATE");
            $activo = $r && (int)($r->fetch_assoc()['activo'] ?? 0) === 1;
            if ($activo) {
                $db->commit();
                return ['estado' => self::estado($pid), 'ya_activo' => true];
            }
            $capId = self::capturar($p, $filtros, $uid, 'inicio');
            $uidSql = $uid ? (string)$uid : 'NULL';
            $ok = $db->query(
                "UPDATE lineatiempo_monitoreo SET activo = 1, captura_id = " . (int)$capId . ",
                 iniciado_por = $uidSql, iniciado_en = NOW(), detenido_por = NULL, detenido_en = NULL
                 WHERE proyecto_id = $pid"
            );
            if (!$ok) throw new \RuntimeException('No se pudo activar la grabación del historial');
            $db->commit();
            return ['estado' => self::estado($pid), 'ya_activo' => false, 'captura_id' => $capId];
        } catch (\Throwable $e) {
            try { $db->rollback(); } catch (\Throwable $ignore) {}
            throw $e;
        }
    }

    /** Pausa el monitoreo sin borrar capturas ni eventos */
    public static function desactivar(Proyecto $p, ?array $usuario = null): array
    {
        $pid = (int)$p->id;
        $uid = (int)($usuario['id'] ?? 0) ?: null;
        $uidSql = $uid ? (string)$uid : 'NULL';
        $ok = self::db()->query(
            "UPDATE lineatiempo_monitoreo SET activo = 0, detenido_por = $uidSql, detenido_en = NOW()
             WHERE proyecto_id = $pid"
        );
        if (!$ok) throw new \RuntimeException('No se pudo pausar la grabación del historial');
        return ['estado' => self::estado($pid)];
    }

    /** Guarda una captura (snapshot) de todos los nodos del proyecto y devuelve su id */
    public static function capturar(Proyecto $p, array $filtros, ?int $uid, string $evento = 'inicio'): int
    {
        $pid = (int)$p->id;
        $filtros = self::sanearFiltros($filtros);
        $nodos = self::instantanea($pid, true);
        $acts = $subs = 0;
        foreach ($nodos as $n) {
            if (($n['nodo_tipo'] ?? '') === 'subactividad') $subs++;
            else $acts++;
        }
        $resumen = [
            'actividades' => $acts,
            'subactividades' => $subs,
            'total' => $acts + $subs,
            'proyecto_inicio' => (string)($p->fecha_inicio ?? ''),
            'proyecto_fin' => (string)($p->fecha_fin ?? ''),
            'modo_dependencias' => (string)($p->modo_dependencias ?? ''),
        ];
        $flags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
        $filtrosJson = json_encode($filtros ?: new \stdClass(), $flags);
        $resumenJson = json_encode($resumen, $flags);
        $nodosJson = json_encode($nodos, $flags);
        $uidSql = $uid ? (string)(int)$uid : 'NULL';
        $db = self::db();
        $ev = $evento === 'cierre' ? 'cierre' : ($evento === 'manual' ? 'manual' : 'inicio');
        $ok = $db->query(
            "INSERT INTO lineatiempo_capturas (proyecto_id, usuario_id, evento, filtros_json, resumen_json, nodos_json)
             VALUES ($pid, $uidSql, '" . self::esc($ev) . "', '" . self::esc($filtrosJson) . "',
             '" . self::esc($resumenJson) . "', '" . self::esc($nodosJson) . "')"
        );
        if (!$ok) throw new \RuntimeException('No se pudo guardar la captura: ' . $db->error);
        return (int)$db->insert_id;
    }

    // ==================== eventos ====================

    /**
     * Registra un evento de movimiento y sus nodos afectados. Devuelve null si no hubo cambio
     * o si no se pudo registrar (no interrumpe el guardado de fechas).
     */
    public static function registrarEvento(
        Proyecto $p,
        array $antes,
        ?array $despues,
        string $principalClave,
        string $motivo,
        string $nota,
        ?array $usuario,
        string $origen = 'lineatiempo',
        string $uuid = ''
    ): ?array {
        $pid = (int)$p->id;
        if ($motivo === '') $motivo = self::MOTIVO_SIN;
        if (!self::motivoValido($motivo)) $motivo = self::MOTIVO_SIN;
        $nota = trim($nota);
        if ($motivo === self::MOTIVO_SIN) $nota = '';
        if (mb_strlen($nota) > 500) $nota = mb_substr($nota, 0, 500);
        $uuid = preg_replace('/[^A-Za-z0-9-]/', '', trim($uuid));
        if ($uuid !== '') $uuid = mb_substr($uuid, 0, 36);
        $db = self::db();
        try {
            if ($uuid !== '') {
                $exist = self::filas("SELECT id FROM lineatiempo_eventos WHERE accion_uuid = '" . self::esc($uuid) . "' LIMIT 1")[0] ?? null;
                if ($exist) return ['id' => (int)$exist['id'], 'afectados' => [], 'total' => 0, 'duplicado' => true];
            }
            $despues = $despues ?? self::instantanea($pid);
            $cambios = self::cambios($pid, $antes, $despues, $principalClave);
            if (!$cambios) return null;
            $principal = null;
            foreach ($cambios as $c) {
                if ($c['rol'] === 'principal') { $principal = $c; break; }
            }
            if (!$principal) $principal = $cambios[0];
            $uid = (int)($usuario['id'] ?? 0) ?: null;
            $uidSql = $uid ? (string)$uid : 'NULL';
            $cap = self::filas("SELECT captura_id FROM lineatiempo_monitoreo WHERE proyecto_id = $pid LIMIT 1")[0] ?? null;
            $capId = $cap && $cap['captura_id'] !== null ? (int)$cap['captura_id'] : null;
            $capSql = $capId ? (string)$capId : 'NULL';
            $notaSql = $nota !== '' ? "'" . self::esc($nota) . "'" : 'NULL';
            $uuidSql = $uuid !== '' ? "'" . self::esc($uuid) . "'" : 'NULL';

            $db->begin_transaction();
            $ok = $db->query(
                "INSERT INTO lineatiempo_eventos
                 (proyecto_id, usuario_id, captura_id, origen, motivo, nota, nodo_tipo, nodo_id, codigo, nombre,
                  fecha_inicio_antes, fecha_fin_antes, duracion_antes,
                  fecha_inicio_despues, fecha_fin_despues, duracion_despues,
                  afectados_total, accion_uuid)
                 VALUES ($pid, $uidSql, $capSql, '" . self::esc($origen) . "', '" . self::esc($motivo) . "', $notaSql,
                  '" . self::esc($principal['nodo_tipo']) . "', " . (int)$principal['nodo_id'] . ",
                  '" . self::esc($principal['codigo']) . "', '" . self::esc($principal['nombre']) . "',
                  " . self::sqlFecha($principal['fecha_inicio_antes']) . ", " . self::sqlFecha($principal['fecha_fin_antes']) . ", " . (int)$principal['duracion_antes'] . ",
                  " . self::sqlFecha($principal['fecha_inicio_despues']) . ", " . self::sqlFecha($principal['fecha_fin_despues']) . ", " . (int)$principal['duracion_despues'] . ",
                  " . count($cambios) . ", $uuidSql)"
            );
            if (!$ok) throw new \RuntimeException($db->error);
            $eventoId = (int)$db->insert_id;
            foreach ($cambios as $c) {
                $ok = $db->query(
                    "INSERT INTO lineatiempo_evento_afectados
                     (evento_id, nodo_tipo, nodo_id, codigo, nombre, partida_id, partida, rol,
                      fecha_inicio_antes, fecha_fin_antes, duracion_antes,
                      fecha_inicio_despues, fecha_fin_despues, duracion_despues,
                      desplazamiento_dias, cambio_duracion_dias)
                     VALUES ($eventoId, '" . self::esc($c['nodo_tipo']) . "', " . (int)$c['nodo_id'] . ",
                      '" . self::esc($c['codigo']) . "', '" . self::esc($c['nombre']) . "', " . (int)$c['partida_id'] . ",
                      '" . self::esc($c['partida']) . "', '" . self::esc($c['rol']) . "',
                      " . self::sqlFecha($c['fecha_inicio_antes']) . ", " . self::sqlFecha($c['fecha_fin_antes']) . ", " . (int)$c['duracion_antes'] . ",
                      " . self::sqlFecha($c['fecha_inicio_despues']) . ", " . self::sqlFecha($c['fecha_fin_despues']) . ", " . (int)$c['duracion_despues'] . ",
                      " . (int)$c['desplazamiento_dias'] . ", " . (int)$c['cambio_duracion_dias'] . ")"
                );
                if (!$ok) throw new \RuntimeException($db->error);
            }
            $db->commit();
            return ['id' => $eventoId, 'afectados' => $cambios, 'total' => count($cambios)];
        } catch (\Throwable $e) {
            try { $db->rollback(); } catch (\Throwable $ignore) {}
            error_log('Historial de la Línea de tiempo · registrar evento: ' . $e->getMessage());
            return null;
        }
    }

    /** WHERE para la tabla de eventos según filtros (motivo, usuario_id, desde, hasta, q) */
    private static function whereEventos(array $f, string $alias = 'e'): string
    {
        $w = '';
        $motivo = (string)($f['motivo'] ?? '');
        if ($motivo !== '' && self::motivoValido($motivo)) {
            $w .= " AND {$alias}.motivo = '" . self::esc($motivo) . "'";
        }
        $uid = (int)($f['usuario_id'] ?? $f['usuario'] ?? 0);
        if ($uid > 0) $w .= " AND {$alias}.usuario_id = $uid";
        $desde = self::fechaValida($f['desde'] ?? '');
        if ($desde) $w .= " AND {$alias}.creado >= '" . self::esc($desde) . " 00:00:00'";
        $hasta = self::fechaValida($f['hasta'] ?? '');
        if ($hasta) $w .= " AND {$alias}.creado <= '" . self::esc($hasta) . " 23:59:59'";
        $q = trim((string)($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $l = "'" . self::esc($like) . "'";
            $w .= " AND ({$alias}.codigo LIKE $l OR {$alias}.nombre LIKE $l OR EXISTS (
                SELECT 1 FROM lineatiempo_evento_afectados af
                WHERE af.evento_id = {$alias}.id AND (af.codigo LIKE $l OR af.nombre LIKE $l)
            ))";
        }
        return $w;
    }

    /**
     * Lista eventos con sus afectados. $por = 0 devuelve todos (para el reporte).
     */
    public static function listarEventos(int $pid, array $f = [], int $pagina = 1, int $por = 25): array
    {
        $w = self::whereEventos($f, 'e');
        $total = (int)(self::filas("SELECT COUNT(*) n FROM lineatiempo_eventos e WHERE e.proyecto_id = $pid $w")[0]['n'] ?? 0);
        $pagina = max(1, $pagina);
        $limite = '';
        if ($por > 0) {
            $paginas = max(1, (int)ceil($total / $por));
            $pagina = min($pagina, $paginas);
            $off = ($pagina - 1) * $por;
            $limite = " LIMIT $por OFFSET $off";
        } else {
            $paginas = 1;
        }
        $rows = self::filas(
            "SELECT e.*, COALESCE(u.nombre, '') AS usuario_nombre
             FROM lineatiempo_eventos e LEFT JOIN usuarios u ON u.id = e.usuario_id
             WHERE e.proyecto_id = $pid $w ORDER BY e.id DESC$limite"
        );
        $eventos = [];
        if ($rows) {
            $ids = array_map(fn($r) => (int)$r['id'], $rows);
            $afRows = self::filas(
                "SELECT * FROM lineatiempo_evento_afectados WHERE evento_id IN (" . implode(',', $ids) . ")
                 ORDER BY FIELD(rol, 'principal', 'padre', 'hija', 'dependencia'), id"
            );
            $porEvento = [];
            foreach ($afRows as $af) $porEvento[(int)$af['evento_id']][] = self::normalizarAfectado($af);
            foreach ($rows as $r) {
                $afs = $porEvento[(int)$r['id']] ?? [];
                $princ = null;
                foreach ($afs as $af) {
                    if (($af['rol'] ?? '') === 'principal') { $princ = $af; break; }
                }
                if (!$princ && $afs) $princ = $afs[0];
                $eventos[] = [
                    'id' => (int)$r['id'],
                    'usuario_id' => $r['usuario_id'] !== null ? (int)$r['usuario_id'] : null,
                    'usuario_nombre' => (string)(($r['usuario_nombre'] ?? '') ?: ($r['usuario_id'] ? 'Usuario #' . (int)$r['usuario_id'] : 'Sistema')),
                    'captura_id' => $r['captura_id'] !== null ? (int)$r['captura_id'] : null,
                    'origen' => (string)$r['origen'],
                    'motivo' => (string)$r['motivo'],
                    'motivo_titulo' => self::etiquetaMotivo((string)$r['motivo']),
                    'nota' => (string)($r['nota'] ?? ''),
                    'nodo_tipo' => (string)$r['nodo_tipo'],
                    'nodo_id' => (int)$r['nodo_id'],
                    'codigo' => (string)($r['codigo'] ?? ''),
                    'nombre' => (string)($r['nombre'] ?? ''),
                    'partida_id' => (int)($princ['partida_id'] ?? 0),
                    'partida' => (string)($princ['partida'] ?? ''),
                    'fecha_inicio_antes' => (string)($r['fecha_inicio_antes'] ?? ''),
                    'fecha_fin_antes' => (string)($r['fecha_fin_antes'] ?? ''),
                    'duracion_antes' => $r['duracion_antes'] !== null ? (int)$r['duracion_antes'] : 0,
                    'fecha_inicio_despues' => (string)($r['fecha_inicio_despues'] ?? ''),
                    'fecha_fin_despues' => (string)($r['fecha_fin_despues'] ?? ''),
                    'duracion_despues' => $r['duracion_despues'] !== null ? (int)$r['duracion_despues'] : 0,
                    'desplazamiento_dias' => (int)($princ['desplazamiento_dias'] ?? 0),
                    'cambio_duracion_dias' => (int)($princ['cambio_duracion_dias'] ?? 0),
                    'afectados_total' => (int)$r['afectados_total'],
                    'creado' => (string)$r['creado'],
                    'afectados' => $afs,
                ];
            }
        }
        return ['eventos' => $eventos, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas, 'por' => $por];
    }

    private static function normalizarAfectado(array $af): array
    {
        return [
            'id' => (int)$af['id'],
            'nodo_tipo' => (string)$af['nodo_tipo'],
            'nodo_id' => (int)$af['nodo_id'],
            'codigo' => (string)($af['codigo'] ?? ''),
            'nombre' => (string)($af['nombre'] ?? ''),
            'partida_id' => $af['partida_id'] !== null ? (int)$af['partida_id'] : null,
            'partida' => (string)($af['partida'] ?? ''),
            'rol' => (string)$af['rol'],
            'rol_titulo' => self::etiquetaRol((string)$af['rol']),
            'fecha_inicio_antes' => (string)($af['fecha_inicio_antes'] ?? ''),
            'fecha_fin_antes' => (string)($af['fecha_fin_antes'] ?? ''),
            'duracion_antes' => $af['duracion_antes'] !== null ? (int)$af['duracion_antes'] : 0,
            'fecha_inicio_despues' => (string)($af['fecha_inicio_despues'] ?? ''),
            'fecha_fin_despues' => (string)($af['fecha_fin_despues'] ?? ''),
            'duracion_despues' => $af['duracion_despues'] !== null ? (int)$af['duracion_despues'] : 0,
            'desplazamiento_dias' => (int)($af['desplazamiento_dias'] ?? 0),
            'cambio_duracion_dias' => (int)($af['cambio_duracion_dias'] ?? 0),
        ];
    }

    /** Resumen y agregados para el panel y el PDF */
    public static function resumen(int $pid, array $f = []): array
    {
        $w = self::whereEventos($f, 'e');
        $base = "FROM lineatiempo_eventos e WHERE e.proyecto_id = $pid $w";
        $porMotivo = [];
        foreach (self::MOTIVOS_TODOS as $clave => $m) {
            $porMotivo[$clave] = ['clave' => $clave, 'titulo' => $m['titulo'], 'total' => 0, 'porcentaje' => 0.0, 'dias' => 0];
        }
        foreach (self::filas("SELECT e.motivo, COUNT(*) n $base GROUP BY e.motivo") as $r) {
            $k = (string)$r['motivo'];
            if (!isset($porMotivo[$k])) $porMotivo[$k] = ['clave' => $k, 'titulo' => self::etiquetaMotivo($k), 'total' => 0, 'porcentaje' => 0.0, 'dias' => 0];
            $porMotivo[$k]['total'] = (int)$r['n'];
        }
        foreach (self::filas(
            "SELECT e.motivo, COALESCE(SUM(af.desplazamiento_dias), 0) dias
             FROM lineatiempo_eventos e
             LEFT JOIN lineatiempo_evento_afectados af ON af.evento_id = e.id AND af.rol = 'principal'
             WHERE e.proyecto_id = $pid $w GROUP BY e.motivo"
        ) as $r) {
            $k = (string)$r['motivo'];
            if (isset($porMotivo[$k])) $porMotivo[$k]['dias'] = (int)$r['dias'];
        }
        $total = (int)(self::filas("SELECT COUNT(*) n, COALESCE(SUM(e.afectados_total), 0) af $base")[0]['n'] ?? 0);
        $afectados = (int)(self::filas("SELECT COALESCE(SUM(e.afectados_total), 0) af $base")[0]['af'] ?? 0);
        $nodos = (int)(self::filas(
            "SELECT COUNT(DISTINCT CONCAT(af.nodo_tipo, '#', af.nodo_id)) n
             FROM lineatiempo_eventos e JOIN lineatiempo_evento_afectados af ON af.evento_id = e.id
             WHERE e.proyecto_id = $pid $w"
        )[0]['n'] ?? 0);
        $dias = (int)(self::filas(
            "SELECT COALESCE(SUM(af.desplazamiento_dias), 0) dias, COALESCE(SUM(af.cambio_duracion_dias), 0) dur
             FROM lineatiempo_eventos e JOIN lineatiempo_evento_afectados af ON af.evento_id = e.id AND af.rol = 'principal'
             WHERE e.proyecto_id = $pid $w"
        )[0]['dias'] ?? 0);
        $dur = (int)(self::filas(
            "SELECT COALESCE(SUM(af.cambio_duracion_dias), 0) dur
             FROM lineatiempo_eventos e JOIN lineatiempo_evento_afectados af ON af.evento_id = e.id AND af.rol = 'principal'
             WHERE e.proyecto_id = $pid $w"
        )[0]['dur'] ?? 0);
        foreach ($porMotivo as &$pm) {
            $pm['porcentaje'] = $total > 0 ? round($pm['total'] * 100 / $total, 1) : 0.0;
        }
        unset($pm);
        $top = array_map(fn($r) => [
            'nodo_tipo' => (string)$r['nodo_tipo'],
            'nodo_id' => (int)$r['nodo_id'],
            'codigo' => (string)$r['codigo'],
            'nombre' => (string)$r['nombre'],
            'partida' => (string)$r['partida'],
            'cambios' => (int)$r['cambios'],
            'dias' => (int)$r['dias'],
        ], self::filas(
            "SELECT af.nodo_tipo, af.nodo_id, MAX(af.codigo) codigo, MAX(af.nombre) nombre, MAX(af.partida) partida,
                    COUNT(DISTINCT e.id) cambios, COALESCE(SUM(af.desplazamiento_dias), 0) dias
             FROM lineatiempo_eventos e JOIN lineatiempo_evento_afectados af ON af.evento_id = e.id
             WHERE e.proyecto_id = $pid $w
             GROUP BY af.nodo_tipo, af.nodo_id ORDER BY cambios DESC, dias DESC LIMIT 10"
        ));
        $usuarios = array_map(fn($r) => [
            'usuario_id' => $r['usuario_id'] !== null ? (int)$r['usuario_id'] : null,
            'nombre' => (string)(($r['usuario_nombre'] ?? '') ?: ($r['usuario_id'] ? 'Usuario #' . (int)$r['usuario_id'] : 'Sistema')),
            'cambios' => (int)$r['cambios'],
        ], self::filas(
            "SELECT e.usuario_id, COALESCE(u.nombre, '') usuario_nombre, COUNT(*) cambios
             FROM lineatiempo_eventos e LEFT JOIN usuarios u ON u.id = e.usuario_id
             WHERE e.proyecto_id = $pid $w GROUP BY e.usuario_id, u.nombre ORDER BY cambios DESC LIMIT 10"
        ));
        return [
            'total_eventos' => $total,
            'total_afectados' => $afectados,
            'nodos_afectados' => $nodos,
            'dias_movidos' => $dias,
            'cambio_duracion' => $dur,
            'por_motivo' => array_values($porMotivo),
            'top_actividades' => $top,
            'usuarios' => $usuarios,
        ];
    }

    /** Usuarios que registraron cambios en el proyecto: [['id'=>, 'nombre'=>], …] */
    public static function usuarios(int $pid): array
    {
        return array_map(fn($r) => ['id' => (int)$r['id'], 'nombre' => (string)$r['nombre']], self::filas(
            "SELECT DISTINCT e.usuario_id AS id,
                    COALESCE(NULLIF(u.nombre, ''), CONCAT('Usuario #', e.usuario_id)) AS nombre
             FROM lineatiempo_eventos e LEFT JOIN usuarios u ON u.id = e.usuario_id
             WHERE e.proyecto_id = $pid AND e.usuario_id IS NOT NULL ORDER BY nombre"
        ));
    }

    /** Capturas guardadas del proyecto, la más reciente primero (sin decodificar nodos) */
    public static function capturas(int $pid): array
    {
        $out = [];
        foreach (self::filas(
            "SELECT c.id, c.usuario_id, c.evento, c.filtros_json, c.resumen_json, c.creado,
                    COALESCE(u.nombre, '') usuario_nombre
             FROM lineatiempo_capturas c LEFT JOIN usuarios u ON u.id = c.usuario_id
             WHERE c.proyecto_id = $pid ORDER BY c.id DESC"
        ) as $r) {
            $filtros = json_decode((string)($r['filtros_json'] ?? ''), true);
            $resumen = json_decode((string)($r['resumen_json'] ?? ''), true);
            $out[] = [
                'id' => (int)$r['id'],
                'usuario_id' => $r['usuario_id'] !== null ? (int)$r['usuario_id'] : null,
                'usuario_nombre' => (string)(($r['usuario_nombre'] ?? '') ?: 'Sistema'),
                'evento' => (string)$r['evento'],
                'creado' => (string)$r['creado'],
                'filtros' => is_array($filtros) ? $filtros : [],
                'resumen' => is_array($resumen) ? $resumen : [],
            ];
        }
        return $out;
    }

    /**
     * Compara una captura (por defecto la más reciente) contra las fechas actuales del proyecto.
     * @return array{captura:?array, filas:array, total:int, nuevas:int, eliminadas:int}
     */
    public static function compararConCaptura(int $pid, ?int $capturaId = null): array
    {
        $vacio = ['captura' => null, 'filas' => [], 'total' => 0, 'nuevas' => 0, 'eliminadas' => 0];
        $where = $capturaId ? "AND c.id = " . (int)$capturaId : '';
        $row = self::filas(
            "SELECT c.*, COALESCE(u.nombre, '') usuario_nombre
             FROM lineatiempo_capturas c LEFT JOIN usuarios u ON u.id = c.usuario_id
             WHERE c.proyecto_id = $pid $where ORDER BY c.id DESC LIMIT 1"
        )[0] ?? null;
        if (!$row) return $vacio;
        $snap = json_decode((string)($row['nodos_json'] ?? ''), true);
        if (!is_array($snap)) $snap = [];
        $actual = self::instantanea($pid, true);
        $claves = array_unique(array_merge(array_keys($snap), array_keys($actual)));
        $filas = [];
        $nuevas = $eliminadas = 0;
        foreach ($claves as $clave) {
            $a = $snap[$clave] ?? null;
            $b = $actual[$clave] ?? null;
            if ($a && $b) {
                if ((string)$a['fecha_inicio'] === (string)$b['fecha_inicio']
                    && (string)$a['fecha_fin'] === (string)$b['fecha_fin']
                    && (int)$a['duracion_dias'] === (int)$b['duracion_dias']) continue;
                $situacion = 'fechas';
            } elseif ($b) {
                $situacion = 'nueva';
                $nuevas++;
            } else {
                $situacion = 'eliminada';
                $eliminadas++;
            }
            $n = $b ?: $a;
            $desp = ($a && $b) ? self::desplazamientoInicio($pid, (int)$n['calendario_id'], (string)$a['fecha_inicio'], (string)$b['fecha_inicio']) : 0;
            $filas[] = [
                'nodo_tipo' => (string)$n['nodo_tipo'],
                'nodo_id' => (int)$n['nodo_id'],
                'codigo' => (string)$n['codigo'],
                'nombre' => (string)$n['nombre'],
                'partida' => (string)$n['partida'],
                'situacion' => $situacion,
                'situacion_titulo' => ['fechas' => 'Cambio de fechas', 'nueva' => 'Nueva después de la captura', 'eliminada' => 'Eliminada después de la captura'][$situacion] ?? $situacion,
                'fecha_inicio_antes' => $a ? (string)$a['fecha_inicio'] : '',
                'fecha_fin_antes' => $a ? (string)$a['fecha_fin'] : '',
                'duracion_antes' => $a ? (int)$a['duracion_dias'] : 0,
                'fecha_inicio_despues' => $b ? (string)$b['fecha_inicio'] : '',
                'fecha_fin_despues' => $b ? (string)$b['fecha_fin'] : '',
                'duracion_despues' => $b ? (int)$b['duracion_dias'] : 0,
                'desplazamiento_dias' => $desp,
                'cambio_duracion_dias' => ($a && $b) ? (int)$b['duracion_dias'] - (int)$a['duracion_dias'] : 0,
            ];
        }
        usort($filas, fn($x, $y) => [$x['partida'], $x['codigo']] <=> [$y['partida'], $y['codigo']]);
        $filtrosCap = json_decode((string)($row['filtros_json'] ?? ''), true);
        $resumenCap = json_decode((string)($row['resumen_json'] ?? ''), true);
        return [
            'captura' => [
                'id' => (int)$row['id'],
                'usuario_nombre' => (string)(($row['usuario_nombre'] ?? '') ?: 'Sistema'),
                'evento' => (string)$row['evento'],
                'creado' => (string)$row['creado'],
                'filtros' => is_array($filtrosCap) ? $filtrosCap : [],
                'resumen' => is_array($resumenCap) ? $resumenCap : [],
            ],
            'filas' => $filas,
            'total' => count($filas),
            'nuevas' => $nuevas,
            'eliminadas' => $eliminadas,
        ];
    }

    /** Datos completos para el PDF */
    public static function datosReporte(Proyecto $p, array $filtros = []): array
    {
        $pid = (int)$p->id;
        $f = [
            'captura_id' => !empty($filtros['captura_id']) ? (int)$filtros['captura_id'] : null,
            'motivo' => (string)($filtros['motivo'] ?? ''),
            'usuario_id' => (int)($filtros['usuario_id'] ?? $filtros['usuario'] ?? 0),
            'desde' => (string)($filtros['desde'] ?? ''),
            'hasta' => (string)($filtros['hasta'] ?? ''),
        ];
        $eventos = self::listarEventos($pid, $f, 1, 0);
        return [
            'estado' => self::estado($pid),
            'capturas' => self::capturas($pid),
            'filtros' => $f,
            'eventos' => $eventos['eventos'],
            'total_eventos' => $eventos['total'],
            'resumen' => self::resumen($pid, $f),
            'comparacion' => self::compararConCaptura($pid, $f['captura_id']),
            'generado' => date('d/m/Y H:i'),
            'fecha_emision' => fecha_referencia_exportacion(),
        ];
    }

    // ==================== utilidades ====================

    private static function fechaValida($v): ?string
    {
        $v = trim((string)$v);
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : null;
    }

    private static function sqlFecha($v): string
    {
        $f = self::fechaValida($v);
        return $f ? "'" . self::esc($f) . "'" : 'NULL';
    }
}
