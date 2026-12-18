<?php

namespace Classes;

use Model\Proyecto;

/**
 * Seguridad e higiene: permisos de trabajo (altura, trabajos en caliente, espacios confinados, excavación, eléctrico, izaje) con su lista de medidas, vigencia y
 * aprobación del administrador; registro de incidentes; y qué permisos exige cada actividad próxima según su nombre (el sistema avisa si falta). Los registros
 * internos NO sustituyen la firma ni el cumplimiento de la normativa de seguridad aplicable.
 */
class Seguridad
{
    use AccesoDb;

    public const TIPOS = [
        'altura' => ['nombre' => 'Trabajo en altura', 'palabras' => ['azotea', 'fachada', 'andamio', 'escalera', 'plataforma de elevacion', 'torre', 'montaje en altura', 'estructura metalica', 'plafon', 'alturas', 'canalizacion en techo', 'colocacion de camaras en poste', 'poste', 'mastil'],
            'medidas' => ['Personal capacitado y con DC-3 vigente en trabajo en altura', 'Arnés de cuerpo completo con doble línea de vida inspeccionado', 'Puntos de anclaje certificados', 'Barandales o líneas de vida instalados', 'Área inferior delimitada y señalizada', 'Clima favorable (sin lluvia ni viento fuerte)', 'Escaleras o plataformas inspeccionadas y estables']],
        'caliente' => ['nombre' => 'Trabajo en caliente', 'palabras' => ['soldadura', 'soldar', 'corte con', 'esmeril', 'oxicorte', 'termofusion', 'cutweld', 'cadweld'],
            'medidas' => ['Extintor de polvo químico a menos de 5 m', 'Área libre de material combustible o protegida con manta ignífuga', 'Vigía de fuego durante y 30 min después', 'Detectores de incendio cercanos aislados o avisados', 'Equipo de soldar inspeccionado y con tierra física', 'EPP: careta, guantes y ropa de algodón']],
        'espacio_confinado' => ['nombre' => 'Espacio confinado', 'palabras' => ['cisterna', 'fosa', 'pozo', 'registro subterraneo', 'ducto subterraneo', 'carcamo', 'tanque', 'cuarto de bombas', 'sotano sin ventilacion'],
            'medidas' => ['Medición de atmósfera (oxígeno, gases) antes y durante', 'Ventilación forzada', 'Vigía permanente en el exterior', 'Plan de rescate y equipo de rescate disponible', 'Comunicación continua con quien entra', 'Personal capacitado en espacios confinados']],
        'excavacion' => ['nombre' => 'Excavación y zanjas', 'palabras' => ['excavacion', 'zanja', 'cimentacion', 'cepa', 'trinchera', 'relleno y compactacion', 'demolicion de piso'],
            'medidas' => ['Localización de instalaciones subterráneas (agua, luz, gas, datos)', 'Taludes o ademes según la profundidad', 'Barreras y señalización alrededor', 'Acceso y salida seguros (escalera) cada 7.5 m', 'Material excavado a más de 60 cm del borde', 'Inspección diaria antes de entrar']],
        'electrico' => ['nombre' => 'Trabajo eléctrico / energizado', 'palabras' => ['energiz', 'tablero', 'subestacion', 'alta tension', 'media tension', 'conexion electrica', 'cuchilla', 'transformador', 'gabinete electrico', 'alimentador', 'conexionado'],
            'medidas' => ['Bloqueo y etiquetado (LOTO) aplicado', 'Verificación de ausencia de tensión', 'EPP dieléctrico y herramienta aislada', 'Personal calificado y autorizado', 'Distancias de seguridad respetadas y área delimitada', 'Comunicación con el responsable de la instalación']],
        'izaje' => ['nombre' => 'Izaje de cargas', 'palabras' => ['grua', 'izaje', 'montacargas', 'elevacion de carga', 'maniobra de carga', 'telehandler', 'polipasto'],
            'medidas' => ['Peso de la carga y capacidad del equipo verificados', 'Operador certificado y señalero designado', 'Aparejos y eslingas inspeccionados', 'Terreno nivelado y estabilizado', 'Zona de maniobra delimitada y sin personal debajo de la carga', 'Viento dentro del límite del fabricante']],
        'general' => ['nombre' => 'Trabajo de riesgo general', 'palabras' => [], 'medidas' => ['Análisis de riesgos del trabajo realizado', 'EPP básico completo (casco, lentes, calzado de seguridad)', 'Personal informado de los riesgos y medidas', 'Área limpia y señalizada']],
    ];
    public const ESTADOS = ['borrador' => 'Borrador', 'solicitado' => 'Solicitado', 'aprobado' => 'Aprobado', 'rechazado' => 'Rechazado', 'cerrado' => 'Cerrado'];
    public const INCIDENTES = ['incidente' => 'Incidente', 'casi_accidente' => 'Casi accidente', 'acto_inseguro' => 'Acto inseguro', 'condicion_insegura' => 'Condición insegura'];
    public const ATS_TIPOS = ['altura', 'caliente', 'espacio_confinado', 'excavacion', 'electrico', 'izaje'];
    public const ATS_ESTADOS = ['borrador' => 'Borrador', 'firmado' => 'Firmado', 'cerrado' => 'Cerrado'];

    /** Tipos fijos + los creados en el proyecto (clave `t<id>`). Sin proyecto, solo los fijos. */
    public static function tipos(int $pid = 0): array
    {
        // El Gantt/Programa pide los tipos por cada actividad: se cargan una vez por proyecto y petición
        static $cache = [];
        if ($pid > 0 && isset($cache[$pid])) return $cache[$pid];
        $t = self::TIPOS;
        if ($pid > 0) foreach (self::filas("SELECT * FROM permisos_tipos WHERE proyecto_id = $pid ORDER BY nombre") as $r) {
            $med = json_decode((string)$r['medidas_json'], true) ?: [];
            $t['t' . $r['id']] = ['nombre' => $r['nombre'], 'propio' => true, 'id' => (int)$r['id'], 'medidas' => $med ?: self::TIPOS['general']['medidas'],
                'palabras' => array_values(array_filter(array_map(fn($w) => Voz::sinAcentos(trim($w)), preg_split('/\R/', (string)$r['palabras']) ?: [])))];
        }
        return $pid > 0 ? ($cache[$pid] = $t) : $t;
    }

    /** @return array{0: bool, 1: string} */
    public static function guardarTipo(int $pid, string $nombre, string $palabras, string $medidas): array
    {
        $nombre = trim(mb_substr($nombre, 0, 120));
        if ($nombre === '') return [false, 'El nombre del tipo es obligatorio.'];
        foreach (self::tipos($pid) as $t) if (mb_strtolower($t['nombre']) === mb_strtolower($nombre)) return [false, 'Ya existe un tipo con ese nombre.'];
        $med = array_values(array_filter(array_map(fn($m) => mb_substr(trim($m), 0, 250), preg_split('/\R/', $medidas) ?: [])));
        self::db()->query("INSERT INTO permisos_tipos (proyecto_id, nombre, palabras, medidas_json) VALUES ($pid, '" . self::esc($nombre) . "', '" . self::esc(mb_substr($palabras, 0, 2000)) . "', '" . self::esc(json_encode($med, JSON_UNESCAPED_UNICODE)) . "')");
        return [true, 'Tipo de permiso creado.'];
    }

    public static function eliminarTipo(int $pid, int $id): array
    {
        if (self::filas("SELECT 1 FROM permisos_trabajo WHERE proyecto_id = $pid AND tipo = 't$id' LIMIT 1")) return [false, 'Hay permisos que usan este tipo; elimínalos primero.'];
        self::db()->query("DELETE FROM permisos_tipos WHERE id = $id AND proyecto_id = $pid");
        return [true, 'Tipo eliminado.'];
    }

    /** Tipos de permiso que exige el nombre de una actividad (según palabras clave) */
    public static function tiposRequeridos(string $nombre, string $descripcion = '', int $pid = 0): array
    {
        $t = Voz::sinAcentos($nombre . ' ' . $descripcion);
        $out = [];
        foreach (self::tipos($pid) as $k => $d) foreach ($d['palabras'] as $w) if ($w !== '' && str_contains($t, $w)) { $out[] = $k; break; }
        return $out;
    }

    /** Medidas del tipo como lista [{texto, ok}] lista para guardar */
    public static function medidas(string $tipo, array $extra = [], int $pid = 0): array
    {
        $base = self::tipos($pid)[$tipo]['medidas'] ?? self::TIPOS['general']['medidas'];
        return array_map(fn($t) => ['texto' => $t, 'ok' => false], array_values(array_unique(array_merge($base, array_filter(array_map('trim', $extra))))));
    }

    // ---------- permisos ----------

    public static function listarPermisos(int $pid, string $estado = ''): array
    {
        $w = "p.proyecto_id = $pid" . (isset(self::ESTADOS[$estado]) ? " AND p.estado = '$estado'" : '');
        $f = self::filas("SELECT p.*, a.codigo act_codigo, a.nombre act_nombre FROM permisos_trabajo p LEFT JOIN actividades a ON a.id = p.actividad_id WHERE $w ORDER BY FIELD(p.estado,'solicitado','borrador','aprobado','rechazado','cerrado'), p.vigente_hasta DESC, p.id DESC LIMIT 300");
        $hoy = date('Y-m-d');
        foreach ($f as &$x) {
            $x['medidas'] = json_decode((string)$x['medidas_json'], true) ?: [];
            $x['vencido'] = $x['estado'] === 'aprobado' && $x['vigente_hasta'] < $hoy;
            $x['por_vencer'] = $x['estado'] === 'aprobado' && !$x['vencido'] && $x['vigente_hasta'] <= date('Y-m-d', strtotime('+2 days'));
        }
        return $f;
    }

    public static function obtenerPermiso(int $pid, int $id): ?array
    {
        $f = self::filas("SELECT p.*, a.codigo act_codigo, a.nombre act_nombre FROM permisos_trabajo p LEFT JOIN actividades a ON a.id = p.actividad_id WHERE p.id = $id AND p.proyecto_id = $pid")[0] ?? null;
        if ($f) $f['medidas'] = json_decode((string)$f['medidas_json'], true) ?: [];
        return $f;
    }

    /** @return array{0: bool, 1: string, 2: int} */
    public static function crearPermiso(int $pid, array $d, string $origen = 'manual', string $estado = 'solicitado'): array
    {
        $tipo = isset(self::tipos($pid)[$d['tipo'] ?? '']) ? $d['tipo'] : 'general';
        $titulo = trim(mb_substr((string)($d['titulo'] ?? ''), 0, 200));
        $desde = \DateTime::createFromFormat('Y-m-d', (string)($d['vigente_desde'] ?? ''));
        $hasta = \DateTime::createFromFormat('Y-m-d', (string)($d['vigente_hasta'] ?? ''));
        if ($titulo === '') return [false, 'El título es obligatorio', 0];
        if (!$desde || !$hasta || $hasta < $desde) return [false, 'Las fechas de vigencia no son válidas (la final debe ser igual o posterior a la inicial).', 0];
        $aid = (int)($d['actividad_id'] ?? 0);
        if ($aid && !self::filas("SELECT 1 FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $aid AND pa.proyecto_id = $pid")) $aid = 0;
        $medidas = $d['medidas'] ?? self::medidas($tipo, [], $pid);
        $medidas = array_values(array_map(fn($m) => ['texto' => mb_substr(trim((string)($m['texto'] ?? $m)), 0, 250), 'ok' => !empty($m['ok'])], array_filter((array)$medidas, fn($m) => trim((string)($m['texto'] ?? $m)) !== '')));
        $db = self::db();
        $db->query("INSERT INTO permisos_trabajo (proyecto_id, tipo, nombre_permiso, titulo, actividad_id, area, responsable, contratista, descripcion, riesgos, medidas_json, vigente_desde, vigente_hasta, estado, origen, solicitado_por) VALUES ($pid, '$tipo', '" . self::esc(mb_substr(trim((string)($d['nombre_permiso'] ?? '')), 0, 150)) . "', '" . self::esc($titulo) . "', " . ($aid ?: 'NULL') . ", '" . self::esc(mb_substr((string)($d['area'] ?? ''), 0, 150)) . "', '" . self::esc(mb_substr((string)($d['responsable'] ?? ''), 0, 150)) . "', '" . self::esc(mb_substr((string)($d['contratista'] ?? ''), 0, 150)) . "', '"
            . self::esc(mb_substr((string)($d['descripcion'] ?? ''), 0, 3000)) . "', '" . self::esc(mb_substr((string)($d['riesgos'] ?? ''), 0, 3000)) . "', '" . self::esc(json_encode($medidas, JSON_UNESCAPED_UNICODE)) . "', '{$desde->format('Y-m-d')}', '{$hasta->format('Y-m-d')}', '" . (isset(self::ESTADOS[$estado]) ? $estado : 'solicitado') . "', '" . ($origen === 'ia' ? 'ia' : 'manual') . "', '" . self::esc(mb_substr(usuario_actual()['nombre'] ?? '', 0, 150)) . "')");
        return [true, 'Permiso registrado.', (int)$db->insert_id];
    }

    /** Cambia el estado (solo admin aprueba/rechaza). Marca quién y cuándo. Todo queda en el historial de cambios. */
    public static function cambiarEstado(Proyecto $p, int $id, string $estado, bool $esAdmin): array
    {
        $pid = (int)$p->id;
        $x = self::obtenerPermiso($pid, $id);
        if (!$x || !isset(self::ESTADOS[$estado])) return [false, 'Permiso no encontrado'];
        if (in_array($estado, ['aprobado', 'rechazado'], true) && !$esAdmin) return [false, 'Solo el administrador aprueba o rechaza permisos'];
        if ($estado === 'aprobado' && in_array($x['tipo'], self::ATS_TIPOS, true)) {
            $aid = (int)($x['actividad_id'] ?? 0);
            if (!$aid) return [false, 'Un permiso de alto riesgo debe estar ligado a una actividad con ATS firmado.'];
            if (!self::atsFirmado($pid, $aid, (string)$x['vigente_desde'])) return [false, 'Falta el ATS firmado para esa actividad y fecha. Llénalo y fírmalo antes de aprobar el permiso.'];
        }
        if ($estado === 'aprobado') {
            $pend = array_filter($x['medidas'], fn($m) => empty($m['ok']));
            if ($pend && empty($_POST['forzar'])) return [false, 'Faltan ' . count($pend) . ' medida(s) de seguridad por marcar como verificadas. Márcalas antes de aprobar.'];
        }
        $quien = self::esc(mb_substr(usuario_actual()['nombre'] ?? '', 0, 150));
        self::db()->query("UPDATE permisos_trabajo SET estado = '$estado', resuelto_por = '$quien', resuelto_en = NOW() WHERE id = $id AND proyecto_id = $pid");
        Auditoria::registrar($pid, 'seguridad', in_array($estado, ['rechazado'], true) ? 'rechazado' : 'aplicado', 'permiso_trabajo', 'Permiso «' . mb_substr($x['titulo'], 0, 80) . '»: ' . self::ESTADOS[$x['estado']] . ' → ' . self::ESTADOS[$estado], ['estado' => $x['estado']], ['estado' => $estado], $id, '', ['permiso', $id, $x['titulo']]);
        return [true, 'Permiso ' . mb_strtolower(self::ESTADOS[$estado]) . '.'];
    }

    public static function marcarMedidas(int $pid, int $id, array $ok): bool
    {
        $x = self::obtenerPermiso($pid, $id);
        if (!$x) return false;
        $m = $x['medidas'];
        foreach ($m as $i => &$med) $med['ok'] = !empty($ok[$i]);
        self::db()->query("UPDATE permisos_trabajo SET medidas_json = '" . self::esc(json_encode($m, JSON_UNESCAPED_UNICODE)) . "' WHERE id = $id AND proyecto_id = $pid");
        return true;
    }

    public static function eliminarPermiso(int $pid, int $id): void
    {
        self::db()->query("DELETE FROM permisos_trabajo WHERE id = $id AND proyecto_id = $pid AND estado IN ('borrador','rechazado','solicitado')");
    }

    /**
     * Actividades de los próximos `$dias` días que exigen permiso y si lo tienen vigente (aprobado o en trámite) para la fecha de inicio.
     * @return array lista de ['actividad','tipo','permiso'=>?array,'estado'=>'ok'|'tramite'|'falta']
     */
    public static function requeridos(int $pid, int $dias = 14): array
    {
        $hoy = date('Y-m-d');
        $hasta = date('Y-m-d', strtotime("+$dias days"));
        $permisos = self::filas("SELECT id, tipo, actividad_id, estado, vigente_desde, vigente_hasta, titulo FROM permisos_trabajo WHERE proyecto_id = $pid AND estado IN ('solicitado','aprobado','borrador')");
        $out = [];
        foreach (Dependencias::actividades($pid) as $id => $a) {
            if ((int)$a['hito'] || (int)$a['progreso'] >= 100 || $a['fecha_fin'] < $hoy || $a['fecha_inicio'] > $hasta) continue;
            foreach (self::tiposRequeridos($a['nombre'], '', $pid) as $tipo) {
                $cubre = array_values(array_filter($permisos, fn($p) => (int)$p['actividad_id'] === $id && $p['tipo'] === $tipo && $p['vigente_hasta'] >= max($a['fecha_inicio'], $hoy)));
                $apr = array_values(array_filter($cubre, fn($p) => $p['estado'] === 'aprobado'));
                $out[] = ['actividad' => $a, 'tipo' => $tipo, 'permiso' => $apr[0] ?? ($cubre[0] ?? null), 'estado' => $apr ? 'ok' : ($cubre ? 'tramite' : 'falta')];
            }
        }
        usort($out, fn($x, $y) => [['falta' => 0, 'tramite' => 1, 'ok' => 2][$x['estado']], $x['actividad']['fecha_inicio']] <=> [['falta' => 0, 'tramite' => 1, 'ok' => 2][$y['estado']], $y['actividad']['fecha_inicio']]);
        return $out;
    }

    // ---------- incidentes ----------

    public static function registrarIncidente(int $pid, array $d): array
    {
        $f = \DateTime::createFromFormat('Y-m-d', (string)($d['fecha'] ?? ''));
        $desc = trim((string)($d['descripcion'] ?? ''));
        if (!$f || $desc === '') return [false, 'La fecha y la descripción son obligatorias.', 0];
        $aid = (int)($d['actividad_id'] ?? 0);
        if ($aid && !self::filas("SELECT 1 FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $aid AND pa.proyecto_id = $pid")) $aid = 0;
        $tipo = isset(self::INCIDENTES[$d['tipo'] ?? '']) ? $d['tipo'] : 'incidente';
        $sev = in_array($d['severidad'] ?? '', ['baja', 'media', 'alta', 'critica'], true) ? $d['severidad'] : 'media';
        $dias = max(0, (int)($d['dias_perdidos'] ?? 0));
        $costo = max(0, (float)str_replace([',', '$', ' '], '', (string)($d['costo'] ?? 0)));
        $v = fn($x) => "'" . self::esc($x) . "'";
        self::db()->query("INSERT INTO seguridad_incidentes
            (proyecto_id, fecha, tipo, severidad, area, actividad_id, descripcion, personas, acciones,
             causa_inmediata, causa_raiz, acciones_correctivas, dias_perdidos, costo, investigado_por, reportado_por)
            VALUES ($pid, '{$f->format('Y-m-d')}', '$tipo', '$sev', "
            . $v(mb_substr((string)($d['area'] ?? ''), 0, 150)) . ", " . ($aid ?: 'NULL') . ", "
            . $v(mb_substr($desc, 0, 3000)) . ", " . $v(mb_substr((string)($d['personas'] ?? ''), 0, 1000)) . ", "
            . $v(mb_substr((string)($d['acciones'] ?? ''), 0, 3000)) . ", "
            . $v(mb_substr((string)($d['causa_inmediata'] ?? ''), 0, 3000)) . ", "
            . $v(mb_substr((string)($d['causa_raiz'] ?? ''), 0, 3000)) . ", "
            . $v(mb_substr((string)($d['acciones_correctivas'] ?? ''), 0, 3000)) . ", "
            . "$dias, $costo, " . $v(mb_substr((string)($d['investigado_por'] ?? ''), 0, 150)) . ", "
            . $v(mb_substr((string)(usuario_actual()['nombre'] ?? ''), 0, 150)) . ")");
        return [true, 'Incidente registrado.', (int)self::db()->insert_id];
    }

    public static function incidentes(int $pid, int $limite = 200): array
    {
        return self::filas("SELECT i.*, a.codigo act_codigo,
                (SELECT COUNT(*) FROM seguridad_incidente_fotos f WHERE f.incidente_id = i.id) fotos
            FROM seguridad_incidentes i LEFT JOIN actividades a ON a.id = i.actividad_id
            WHERE i.proyecto_id = $pid ORDER BY i.estado = 'cerrado', i.fecha DESC, i.id DESC LIMIT $limite");
    }

    /** Fotos de un incidente (archivos en public/uploads/incidentes). */
    public static function fotosIncidente(int $id): array
    {
        return self::filas("SELECT * FROM seguridad_incidente_fotos WHERE incidente_id = $id ORDER BY id");
    }

    /** Guarda fotos que llegan como data URL base64 (app Android). */
    public static function adjuntarFotosIncidente(int $id, array $dataUrls): int
    {
        $inc = self::filas("SELECT proyecto_id FROM seguridad_incidentes WHERE id = $id LIMIT 1")[0] ?? null;
        if (!$inc) return 0;
        $pid = (int)$inc['proyecto_id'];
        $n = 0;
        foreach (array_slice($dataUrls, 0, 5) as $data) {
            if (!is_string($data) || !preg_match('#^data:image/(?:jpeg|jpg|png|webp);base64,(.+)$#s', $data, $m)) continue;
            $bin = base64_decode($m[1], true);
            if (!$bin || strlen($bin) > 15 * 1024 * 1024) continue;
            if (!\Classes\Almacenamiento::cabe($pid, strlen($bin))) break;
            $tmp = tempnam(sys_get_temp_dir(), 'inc');
            if (!$tmp || file_put_contents($tmp, $bin) === false) { @unlink((string)$tmp); continue; }
            $nombre = \Classes\Imagenes::guardarEn('incidentes', $tmp, 1600, 85);
            @unlink($tmp);
            if (!$nombre) continue;
            self::db()->query("INSERT INTO seguridad_incidente_fotos (incidente_id, archivo) VALUES ($id, '" . self::esc($nombre) . "')");
            $n++;
        }
        return $n;
    }

    /** Adjunta fotos subidas por el formulario web (input file multiple). */
    public static function adjuntarFotosIncidenteFiles(int $id, array $files): int
    {
        $inc = self::filas("SELECT proyecto_id FROM seguridad_incidentes WHERE id = $id LIMIT 1")[0] ?? null;
        if (!$inc) return 0;
        $pid = (int)$inc['proyecto_id'];
        $tmpNames = (array)($files['tmp_name'] ?? []);
        $errors = (array)($files['error'] ?? []);
        $sizes = (array)($files['size'] ?? []);
        $n = 0;
        foreach ($tmpNames as $i => $tmp) {
            if ($n >= 5) break;
            if ((int)($errors[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) continue;
            if ((int)($sizes[$i] ?? 0) > 15 * 1024 * 1024) continue;
            $nombre = \Classes\Imagenes::guardarEn('incidentes', $tmp, 1600, 85);
            if (!$nombre) continue;
            self::db()->query("INSERT INTO seguridad_incidente_fotos (incidente_id, archivo) VALUES ($id, '" . self::esc($nombre) . "')");
            $n++;
        }
        return $n;
    }

    public static function cerrarIncidente(int $pid, int $id, array|string $d): bool
    {
        $acciones = is_array($d) ? (string)($d['acciones'] ?? '') : $d;
        $dias = is_array($d) ? max(0, (int)($d['dias_perdidos'] ?? 0)) : 0;
        $costo = is_array($d) ? max(0, (float)str_replace([',', '$', ' '], '', (string)($d['costo'] ?? 0))) : 0;
        $u = self::esc(mb_substr((string)(usuario_actual()['nombre'] ?? ''), 0, 150));
        $extra = is_array($d) ? ", dias_perdidos = $dias, costo = $costo, investigado_por = '$u'" : '';
        self::db()->query("UPDATE seguridad_incidentes SET estado = 'cerrado', cerrado_en = NOW(), acciones = CONCAT(COALESCE(acciones, ''), IF(acciones IS NULL OR acciones = '', '', '\n'), '" . self::esc(mb_substr($acciones, 0, 1000)) . "')$extra WHERE id = $id AND proyecto_id = $pid");
        return true;
    }

    public static function resumen(int $pid): array
    {
        $c = fn(string $sql) => (int)(self::filas($sql)[0]['n'] ?? 0);
        $hoy = date('Y-m-d');
        return [
            'vigentes' => $c("SELECT COUNT(*) n FROM permisos_trabajo WHERE proyecto_id = $pid AND estado = 'aprobado' AND vigente_hasta >= '$hoy'"),
            'por_aprobar' => $c("SELECT COUNT(*) n FROM permisos_trabajo WHERE proyecto_id = $pid AND estado = 'solicitado'"),
            'vencidos' => $c("SELECT COUNT(*) n FROM permisos_trabajo WHERE proyecto_id = $pid AND estado = 'aprobado' AND vigente_hasta < '$hoy'"),
            'incidentes_abiertos' => $c("SELECT COUNT(*) n FROM seguridad_incidentes WHERE proyecto_id = $pid AND estado = 'abierto'"),
            'faltan' => count(array_filter(self::requeridos($pid, 7), fn($x) => $x['estado'] === 'falta')),
            'ats_pendientes' => count(self::atsPendientes($pid, 7)),
        ];
    }


    // ---------- ATS ----------

    public static function ats(int $pid): array
    {
        return self::filas("SELECT a.*, act.codigo act_codigo, act.nombre act_nombre,
                (SELECT COUNT(*) FROM seguridad_ats_firmas f WHERE f.ats_id = a.id) firmas
            FROM seguridad_ats a LEFT JOIN actividades act ON act.id = a.actividad_id
            WHERE a.proyecto_id = $pid ORDER BY a.fecha DESC, a.id DESC LIMIT 200");
    }

    public static function atsItem(int $pid, int $id): ?array
    {
        $a = self::filas("SELECT a.*, act.codigo act_codigo, act.nombre act_nombre FROM seguridad_ats a
            LEFT JOIN actividades act ON act.id = a.actividad_id WHERE a.id = $id AND a.proyecto_id = $pid")[0] ?? null;
        if ($a) $a['firmas_lista'] = self::filas("SELECT * FROM seguridad_ats_firmas WHERE ats_id = $id ORDER BY id");
        return $a;
    }

    public static function guardarAts(int $pid, array $d): array
    {
        $id = (int)($d['id'] ?? 0);
        $fecha = \DateTime::createFromFormat('Y-m-d', (string)($d['fecha'] ?? ''));
        $trabajo = trim((string)($d['trabajo'] ?? ''));
        if (!$fecha || $trabajo === '') return [false, 'La fecha y el trabajo son obligatorios', $id];
        $aid = (int)($d['actividad_id'] ?? 0);
        if ($aid && !self::filas("SELECT 1 FROM actividades a JOIN partidas p ON p.id = a.partida_id WHERE a.id = $aid AND p.proyecto_id = $pid")) $aid = 0;
        $estado = isset(self::ATS_ESTADOS[$d['estado'] ?? '']) ? $d['estado'] : 'borrador';
        $part = max(1, (int)($d['participantes'] ?? 1));
        $v = fn($x) => "'" . self::esc($x) . "'";
        $campos = "actividad_id = " . ($aid ?: 'NULL') . ", fecha = '{$fecha->format('Y-m-d')}',
            responsable = {$v(mb_substr((string)($d['responsable'] ?? ''), 0, 150))},
            trabajo = {$v(mb_substr($trabajo, 0, 5000))}, peligros = {$v(mb_substr((string)($d['peligros'] ?? ''), 0, 5000))},
            controles = {$v(mb_substr((string)($d['controles'] ?? ''), 0, 5000))}, epp = {$v(mb_substr((string)($d['epp'] ?? ''), 0, 3000))},
            participantes = $part, estado = '$estado'";
        if ($id) {
            if (!self::filas("SELECT id FROM seguridad_ats WHERE id = $id AND proyecto_id = $pid")) return [false, 'El ATS no existe', $id];
            self::db()->query("UPDATE seguridad_ats SET $campos WHERE id = $id AND proyecto_id = $pid");
        } else {
            $u = self::esc(mb_substr((string)(usuario_actual()['nombre'] ?? ''), 0, 150));
            self::db()->query("INSERT INTO seguridad_ats SET proyecto_id = $pid, usuario = '$u', $campos");
            $id = (int)self::db()->insert_id;
        }
        return [true, 'ATS guardado', $id];
    }

    public static function firmarAts(int $pid, int $id, array $d): array
    {
        $a = self::atsItem($pid, $id);
        if (!$a) return [false, 'El ATS no existe'];
        $nombre = mb_substr(trim((string)($d['nombre'] ?? '')), 0, 150);
        if ($nombre === '') return [false, 'Escribe el nombre de quien firma'];
        self::db()->query("INSERT INTO seguridad_ats_firmas (ats_id, nombre, puesto) VALUES ($id, '" . self::esc($nombre) . "', '" . self::esc(mb_substr((string)($d['puesto'] ?? ''), 0, 100)) . "')");
        $n = (int)(self::filas("SELECT COUNT(*) n FROM seguridad_ats_firmas WHERE ats_id = $id")[0]['n'] ?? 0);
        if ($n >= (int)$a['participantes']) self::db()->query("UPDATE seguridad_ats SET estado = 'firmado' WHERE id = $id AND proyecto_id = $pid");
        return [true, 'Firma registrada (' . $n . '/' . (int)$a['participantes'] . ')'];
    }

    public static function atsFirmado(int $pid, int $actividadId, string $fecha): bool
    {
        return (bool)self::filas("SELECT 1 FROM seguridad_ats WHERE proyecto_id = $pid AND actividad_id = $actividadId
            AND fecha = '" . self::esc($fecha) . "' AND estado IN ('firmado','cerrado') LIMIT 1");
    }

    /** Actividades de alto riesgo próximas sin ATS firmado para su fecha de inicio */
    public static function atsPendientes(int $pid, int $dias = 7): array
    {
        $hoy = date('Y-m-d');
        $hasta = date('Y-m-d', strtotime("+$dias days"));
        $out = [];
        foreach (Dependencias::actividades($pid) as $id => $a) {
            if ((int)$a['hito'] || (int)$a['progreso'] >= 100 || $a['fecha_fin'] < $hoy || $a['fecha_inicio'] > $hasta) continue;
            $tipos = array_values(array_intersect(self::tiposRequeridos($a['nombre'], '', $pid), self::ATS_TIPOS));
            if (!$tipos) continue;
            if (!self::atsFirmado($pid, (int)$id, (string)$a['fecha_inicio'])) {
                $out[] = ['actividad' => $a, 'tipos' => $tipos];
            }
        }
        return $out;
    }

    // ---------- acciones de incidentes ----------

    public static function accionesIncidente(int $id): array
    {
        return self::filas("SELECT * FROM seguridad_acciones WHERE incidente_id = $id ORDER BY fecha, id");
    }

    public static function accionIncidente(int $pid, int $id, array $d): array
    {
        if (!self::filas("SELECT id FROM seguridad_incidentes WHERE id = $id AND proyecto_id = $pid")) return [false, 'El incidente no existe'];
        $accion = trim((string)($d['accion'] ?? ''));
        if ($accion === '') return [false, 'Describe la acción'];
        $fecha = $d['fecha'] ?? date('Y-m-d');
        $v = fn($x) => "'" . self::esc($x) . "'";
        self::db()->query("INSERT INTO seguridad_acciones (incidente_id, fecha, accion, responsable, verificada, notas)
            VALUES ($id, " . ($fecha ? "'" . self::esc($fecha) . "'" : 'NULL') . ", {$v(mb_substr($accion, 0, 5000))}, {$v(mb_substr((string)($d['responsable'] ?? ''), 0, 150))}, " . (!empty($d['verificada']) ? 1 : 0) . ", {$v(mb_substr((string)($d['notas'] ?? ''), 0, 500))})");
        return [true, 'Acción registrada'];
    }

    /** Indicadores de seguridad con horas-hombre reales del parte diario */
    public static function indicadores(int $pid, int $meses = 6): array
    {
        $mensual = [];
        $hoy = new \DateTime('first day of this month');
        for ($i = $meses - 1; $i >= 0; $i--) {
            $ini = (clone $hoy)->modify("-$i month");
            $fin = (clone $ini)->modify('last day of this month');
            $a = $ini->format('Y-m-d'); $b = $fin->format('Y-m-d');
            $horas = (float)(self::filas("SELECT COALESCE(SUM(rp.horas_normal + rp.horas_extra), 0) n
                FROM reporte_personal rp JOIN reportes_diarios r ON r.id = rp.reporte_id
                WHERE r.proyecto_id = $pid AND r.fecha BETWEEN '$a' AND '$b'")[0]['n'] ?? 0);
            $inc = self::filas("SELECT COUNT(*) n, COALESCE(SUM(dias_perdidos), 0) d FROM seguridad_incidentes
                WHERE proyecto_id = $pid AND tipo = 'incidente' AND fecha BETWEEN '$a' AND '$b'")[0] ?? ['n' => 0, 'd' => 0];
            $acc = (int)$inc['n']; $dias = (int)$inc['d'];
            $mensual[] = ['mes' => $ini->format('Y-m'), 'etiqueta' => $ini->format('m/Y'), 'horas' => round($horas, 1),
                'accidentes' => $acc, 'dias_perdidos' => $dias,
                'frecuencia' => $horas > 0 ? round($acc * 200000 / $horas, 2) : null,
                'gravedad' => $horas > 0 ? round($dias * 200000 / $horas, 2) : null];
        }
        $desde = (clone $hoy)->modify('-11 month')->format('Y-m-d');
        $tot = self::filas("SELECT COUNT(*) n, COALESCE(SUM(dias_perdidos),0) d FROM seguridad_incidentes
            WHERE proyecto_id = $pid AND tipo = 'incidente' AND fecha >= '$desde'")[0] ?? ['n' => 0, 'd' => 0];
        $horas12 = (float)(self::filas("SELECT COALESCE(SUM(rp.horas_normal + rp.horas_extra), 0) n
            FROM reporte_personal rp JOIN reportes_diarios r ON r.id = rp.reporte_id
            WHERE r.proyecto_id = $pid AND r.fecha >= '$desde'")[0]['n'] ?? 0);
        $ultimo = self::filas("SELECT MAX(fecha) f FROM seguridad_incidentes WHERE proyecto_id = $pid AND tipo = 'incidente' AND dias_perdidos > 0")[0]['f'] ?? null;
        $diasSin = $ultimo ? max(0, (int)floor((strtotime(date('Y-m-d')) - strtotime($ultimo)) / 86400)) : null;
        return ['mensual' => $mensual, 'horas' => round($horas12, 1), 'accidentes' => (int)$tot['n'], 'dias_perdidos' => (int)$tot['d'],
            'frecuencia' => $horas12 > 0 ? round((int)$tot['n'] * 200000 / $horas12, 2) : null,
            'gravedad' => $horas12 > 0 ? round((int)$tot['d'] * 200000 / $horas12, 2) : null,
            'dias_sin' => $diasSin];
    }

    public static function pdfPermiso(Proyecto $p, array $x): string
    {
        $e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $fmt = fn($d) => $d ? date('d/m/Y', strtotime($d)) : '—';
        $med = implode('', array_map(fn($m) => '<tr><td style="width:18px;text-align:center">' . (!empty($m['ok']) ? '☑' : '☐') . '</td><td>' . $e($m['texto']) . '</td></tr>', $x['medidas']));
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans;font-size:10px;color:#111}h1{font-size:16px;margin:0}h2{font-size:11px;color:#555;margin:2px 0 12px;font-weight:normal}table{width:100%;border-collapse:collapse;margin:4px 0 10px}td,th{border:1px solid #999;padding:4px 6px;vertical-align:top;text-align:left}th{background:#eee;width:28%}.firmas td{height:55px;text-align:center;vertical-align:bottom;width:33%}</style></head><body>'
            . '<h1>Permiso de trabajo · ' . $e(self::tipos((int)$p->id)[$x['tipo']]['nombre'] ?? $x['tipo']) . '</h1><h2>' . $e($p->nombre) . ' · folio #' . (int)$x['id'] . ' · estado: ' . $e(self::ESTADOS[$x['estado']]) . '</h2>'
            . '<table>' . ($x['nombre_permiso'] !== '' ? '<tr><th>Nombre de permiso</th><td>' . $e($x['nombre_permiso']) . '</td></tr>' : '') . '<tr><th>Trabajo</th><td>' . $e($x['titulo']) . '</td></tr><tr><th>Actividad</th><td>' . $e(($x['act_codigo'] ?? '') . ' ' . ($x['act_nombre'] ?? '')) . '</td></tr><tr><th>Área</th><td>' . $e($x['area']) . '</td></tr><tr><th>Responsable / contratista</th><td>' . $e($x['responsable'] . ' · ' . $x['contratista']) . '</td></tr>'
            . '<tr><th>Vigencia</th><td>' . $fmt($x['vigente_desde']) . ' al ' . $fmt($x['vigente_hasta']) . '</td></tr><tr><th>Descripción</th><td>' . nl2br($e($x['descripcion'])) . '</td></tr><tr><th>Riesgos</th><td>' . nl2br($e($x['riesgos'])) . '</td></tr></table>'
            . '<b>Medidas de seguridad verificadas</b><table>' . $med . '</table>'
            . '<table class="firmas"><tr><td>Solicitó: ' . $e($x['solicitado_por']) . '<br>______________________<br>Nombre y firma</td><td>Responsable del área<br>______________________<br>Nombre y firma</td><td>Autorizó: ' . $e($x['resuelto_por']) . '<br>______________________<br>Nombre y firma</td></tr></table>'
            . '<p style="color:#666">Documento generado por el sistema; no sustituye la firma autógrafa ni el cumplimiento de la normativa de seguridad aplicable (NOM-009-STPS, NOM-017-STPS, etc.).</p></body></html>';
        return Pdf::generar($html, 'letter', 'portrait', ['marca' => $p, 'marca_herramienta' => 'seguridad']);
    }
}
