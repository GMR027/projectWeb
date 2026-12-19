<?php

namespace Classes;

use Model\Archivo;
use Model\LineaBase;
use Model\Material;
use Model\Proyecto;
use Model\Restriccion;
use Model\RestriccionArchivo;
use Model\RestriccionClima;
use Model\RestriccionEvento;
use Model\RestriccionHistorial;
use Model\RestriccionRecordatorio;
use Model\TipoRestriccion;
use Model\Submittal;

/**
 * Lógica central de las restricciones de obra: tipos con comportamiento fijo,
 * campos por tipo, vínculos con material/equipo/RFI/contrato/submittal,
 * anexos, clima de 24 h, recordatorios, línea de tiempo e historial.
 */
class Restricciones
{
    use AccesoDb;

    public const CLAVES = [
        'clima' => 'Clima', 'contrato' => 'Contrato', 'ingenieria' => 'Ingeniería', 'rfi' => 'RFI',
        'submittal' => 'Submittal', 'material' => 'Material', 'equipo' => 'Equipo',
        'mano_obra' => 'Mano de obra', 'acceso' => 'Acceso', 'otro' => 'General',
    ];

    /** Extensiones permitidas para anexos de una restricción (PDF, imágenes y documentos de oficina) */
    public const EXT_PERMITIDAS = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff',
        'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'csv'];
    public const MAX_ARCHIVO = 104857600; // 100 MB

    private const NOMBRES_CLAVE = [
        'clima' => 'clima', 'contrato' => 'contrato', 'ingeniería' => 'ingenieria', 'ingenieria' => 'ingenieria',
        'rfi' => 'rfi', 'submittal' => 'submittal', 'material' => 'material', 'equipo' => 'equipo',
        'mano de obra' => 'mano_obra', 'mano_obra' => 'mano_obra', 'acceso' => 'acceso', 'otro' => 'otro',
    ];

    private static array $cacheNombres = [];

    /** Clave de comportamiento de un tipo (sin importar cómo se llame) */
    public static function claveDeTipo($tipo): string
    {
        if ($tipo instanceof TipoRestriccion) {
            $c = trim((string)($tipo->clave ?? ''));
            if ($c !== '' && isset(self::CLAVES[$c])) return $c;
            $tipo = $tipo->nombre;
        } elseif (is_array($tipo)) {
            $c = trim((string)($tipo['clave'] ?? ''));
            if ($c !== '' && isset(self::CLAVES[$c])) return $c;
            $tipo = $tipo['nombre'] ?? '';
        }
        $n = self::sinAcentos(mb_strtolower(trim((string)$tipo)));
        return self::NOMBRES_CLAVE[$n] ?? 'otro';
    }

    public static function claveTipoId(int $tipoId): string
    {
        if ($tipoId <= 0) return 'otro';
        try {
            $t = TipoRestriccion::find($tipoId);
            return $t ? self::claveDeTipo($t) : 'otro';
        } catch (\Throwable $e) {
            return 'otro';
        }
    }

    private static function sinAcentos(string $t): string
    {
        return strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n']);
    }

    public static function etiquetaClave(string $clave): string
    {
        return self::CLAVES[$clave] ?? self::CLAVES['otro'];
    }

    /** Tipos disponibles indexados por id */
    public static function tipos(): array
    {
        $out = [];
        foreach (TipoRestriccion::all('id ASC') as $t) $out[(int)$t->id] = $t;
        return $out;
    }

    public static function mapaClaves(): array
    {
        $out = [];
        foreach (self::tipos() as $id => $t) $out[$id] = self::claveDeTipo($t);
        return $out;
    }

    // ==================== datos para el formulario ====================

    public static function responsables(int $pid): array
    {
        $rows = self::filas("SELECT DISTINCT u.id, u.nombre, u.rol
            FROM usuarios u
            LEFT JOIN proyecto_accesos pa ON pa.usuario_id = u.id AND pa.proyecto_id = $pid
            LEFT JOIN proyectos p ON p.id = $pid
            WHERE u.id = p.usuario_id OR pa.usuario_id IS NOT NULL
               OR (p.organizacion_id IS NOT NULL AND u.organizacion_id = p.organizacion_id)
            ORDER BY u.nombre");
        if (!$rows) $rows = self::filas("SELECT id, nombre, rol FROM usuarios ORDER BY nombre LIMIT 200");
        return $rows;
    }

    public static function datosFormulario(Proyecto $p): array
    {
        $pid = (int)$p->id;
        $tipos = self::tipos();
        $claves = [];
        foreach ($tipos as $id => $t) $claves[$id] = self::claveDeTipo($t);

        $materiales = self::filas("SELECT id, nombre, referencia, especialidad, compra, unidad, cantidad,
                fecha_compra_prog, fecha_entrega_prog, fecha_entrega_real
            FROM materiales WHERE proyecto_id = $pid ORDER BY especialidad ASC, nombre ASC");

        $equipos = [];
        try { $equipos = Equipo::disponible() ? Equipo::lista($pid) : []; } catch (\Throwable $e) { $equipos = []; }

        $contratos = [];
        try { $contratos = Contratos::disponible() ? Contratos::lista($pid) : []; } catch (\Throwable $e) { $contratos = []; }

        $rfis = [];
        try {
            if (Rfi::disponible()) $rfis = self::filas("SELECT id, numero, asunto, estado, fecha, fecha_limite FROM rfis WHERE proyecto_id = $pid ORDER BY id DESC LIMIT 300");
        } catch (\Throwable $e) { $rfis = []; }

        $submittals = [];
        try {
            $submittals = self::filas("SELECT id, numero_submittal, departamento, estatus, fecha, fecha_respuesta FROM submittals WHERE proyecto_id = $pid ORDER BY id DESC LIMIT 300");
        } catch (\Throwable $e) { $submittals = []; }

        $archivos = [];
        try { $archivos = Archivo::deProyecto($pid); } catch (\Throwable $e) { $archivos = []; }

        return [
            'tipos' => $tipos, 'claves' => $claves,
            'materiales' => $materiales, 'equipos' => $equipos, 'contratos' => $contratos,
            'rfis' => $rfis, 'submittals' => $submittals, 'archivos' => $archivos,
            'responsables' => self::responsables($pid),
        ];
    }

    // ==================== validación / guardado ====================

    private static function fecha($v): ?string
    {
        $v = trim((string)$v);
        if ($v === '') return null;
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }

    private static function fechaPost(array $post, string $campo, array &$errores, string $etiqueta): ?string
    {
        $raw = trim((string)($post[$campo] ?? ''));
        if ($raw === '') return null;
        $f = self::fecha($raw);
        if (!$f) $errores[] = 'La fecha de ' . $etiqueta . ' no es válida.';
        return $f;
    }

    private static function entero($v): ?int
    {
        $n = filter_var($v, FILTER_VALIDATE_INT);
        return $n !== false && (int)$n > 0 ? (int)$n : null;
    }

    /**
     * Pasa el POST al modelo y valida lo necesario según el comportamiento del tipo.
     * Devuelve la clave del tipo y la ubicación resuelta (para clima).
     */
    private static function validarYAsignar(Proyecto $p, Restriccion $r, array $post, array &$errores, ?array &$ubicacion): string
    {
        $pid = (int)$p->id;
        $errores = [];
        $ubicacion = null;
        $tipoId = self::entero($post['tipo_id'] ?? null);
        $tipo = $tipoId ? TipoRestriccion::find($tipoId) : null;
        if (!$tipo) $errores[] = 'Debes seleccionar un tipo de restricción.';
        $clave = $tipo ? self::claveDeTipo($tipo) : 'otro';
        $r->tipo_id = $tipoId;

        $r->codigo = mb_substr(trim((string)($post['codigo'] ?? '')), 0, 50);
        $r->descripcion = trim((string)($post['descripcion'] ?? ''));
        $r->responsable_id = self::entero($post['responsable_id'] ?? null);
        if ($r->responsable_id) {
            $ru = self::filas("SELECT id FROM usuarios WHERE id = " . (int)$r->responsable_id . " LIMIT 1");
            if (!$ru) $r->responsable_id = null;
        }
        $r->responsable_texto = mb_substr(trim((string)($post['responsable_texto'] ?? '')), 0, 150);
        $r->fecha = self::fechaPost($post, 'fecha', $errores, 'la restricción');
        $r->fecha_limite = self::fechaPost($post, 'fecha_limite', $errores, 'la fecha límite');
        $r->fecha_recordatorio = self::fechaPost($post, 'fecha_recordatorio', $errores, 'el recordatorio');
        $r->fecha_aviso = self::fechaPost($post, 'fecha_aviso', $errores, 'el aviso');
        $r->fecha_emision = self::fechaPost($post, 'fecha_emision', $errores, 'la emisión');
        $r->fecha_respuesta_esperada = self::fechaPost($post, 'fecha_respuesta_esperada', $errores, 'la respuesta esperada');
        $r->fecha_resolucion = self::fechaPost($post, 'fecha_resolucion', $errores, 'la resolución');
        $r->nota_resolucion = trim((string)($post['nota_resolucion'] ?? '')) ?: $r->nota_resolucion;
        $r->contrato_numero = mb_substr(trim((string)($post['contrato_numero'] ?? '')), 0, 80);
        $r->contrato_motivo = mb_substr(trim((string)($post['contrato_motivo'] ?? '')), 0, 500);
        $dep = (string)($post['depende_de'] ?? '');
        $r->depende_de = in_array($dep, ['usuario', 'cliente'], true) ? $dep : null;

        // ---- Contrato
        $r->contrato_id = self::entero($post['contrato_id'] ?? null);
        if ($r->contrato_id) {
            $c = self::filas("SELECT id, numero FROM contratos WHERE id = {$r->contrato_id} AND proyecto_id = $pid LIMIT 1")[0] ?? null;
            if (!$c) { $r->contrato_id = null; if ($clave === 'contrato') $errores[] = 'El contrato seleccionado no pertenece al proyecto.'; }
            elseif ($r->contrato_numero === '') $r->contrato_numero = mb_substr((string)$c['numero'], 0, 80);
        }
        if ($clave === 'contrato') {
            if ($r->contrato_numero === '') $errores[] = 'Escribe el número de contrato (o elige uno registrado).';
            if ($r->contrato_motivo === '') $errores[] = 'Escribe el motivo de la restricción por contrato.';
            if (!$r->depende_de) $errores[] = 'Indica si la restricción depende del usuario o del cliente.';
            if (!$r->fecha_recordatorio) $errores[] = 'Indica la fecha de recordatorio del contrato.';
        }

        // ---- Ingeniería
        if ($clave === 'ingenieria' && !$r->fecha_aviso) $errores[] = 'Indica la fecha de aviso de la restricción de ingeniería.';

        // ---- RFI (puede tomar datos del RFI registrado)
        $r->rfi_id = self::entero($post['rfi_id'] ?? null);
        if ($r->rfi_id) {
            $rf = self::filas("SELECT id, numero, asunto, fecha, fecha_limite FROM rfis WHERE id = {$r->rfi_id} AND proyecto_id = $pid LIMIT 1")[0] ?? null;
            if (!$rf) { $r->rfi_id = null; if ($clave === 'rfi') $errores[] = 'El RFI seleccionado no pertenece al proyecto.'; }
            else {
                if ($r->codigo === '') $r->codigo = mb_substr((string)$rf['numero'], 0, 50);
                if ($r->descripcion === '') $r->descripcion = trim((string)$rf['asunto']);
                if (!$r->fecha_emision && $rf['fecha']) $r->fecha_emision = $rf['fecha'];
                if (!$r->fecha_respuesta_esperada && $rf['fecha_limite']) $r->fecha_respuesta_esperada = $rf['fecha_limite'];
            }
        }
        if ($clave === 'rfi') {
            if (!$r->fecha_emision) $errores[] = 'Indica la fecha de emisión del RFI.';
            if (!$r->fecha_respuesta_esperada) $errores[] = 'Indica la fecha esperada de respuesta del RFI.';
            if ($r->fecha_emision && $r->fecha_respuesta_esperada && $r->fecha_respuesta_esperada < $r->fecha_emision) {
                $errores[] = 'La fecha esperada de respuesta no puede ser anterior a la emisión del RFI.';
            }
        }

        // ---- Material
        $r->material_id = self::entero($post['material_id'] ?? null);
        if ($r->material_id) {
            $m = self::filas("SELECT id FROM materiales WHERE id = {$r->material_id} AND proyecto_id = $pid LIMIT 1");
            if (!$m) $r->material_id = null;
        }
        if ($clave === 'material' && !$r->material_id) $errores[] = 'Selecciona el material que causa la restricción.';

        // ---- Equipo
        $r->equipo_id = self::entero($post['equipo_id'] ?? null);
        if ($r->equipo_id) {
            $eq = self::filas("SELECT id FROM equipo WHERE id = {$r->equipo_id} AND proyecto_id = $pid LIMIT 1");
            if (!$eq) $r->equipo_id = null;
        }
        if ($clave === 'equipo' && !$r->equipo_id) $errores[] = 'Selecciona el equipo que causa la restricción (o regístralo).';

        // ---- Mano de obra
        if ($clave === 'mano_obra' && !$r->fecha_resolucion) $errores[] = 'Indica cuándo se espera la respuesta o resolución de mano de obra.';

        // ---- Acceso
        if ($clave === 'acceso') {
            if (!$r->depende_de) $errores[] = 'Indica si la restricción de acceso depende del usuario o del cliente.';
            if (!$r->fecha_recordatorio) $errores[] = 'Indica la fecha de recordatorio de la restricción de acceso.';
        }

        // ---- Submittal
        $r->submittal_id = self::entero($post['submittal_id'] ?? null);
        if ($r->submittal_id) {
            $sm = self::filas("SELECT id FROM submittals WHERE id = {$r->submittal_id} AND proyecto_id = $pid LIMIT 1");
            if (!$sm) $r->submittal_id = null;
        }

        // ---- Clima: coordenadas del navegador, ubicación manual o la del proyecto
        if ($clave === 'clima') {
            $lat = isset($post['clima_lat']) && is_numeric($post['clima_lat']) ? (float)$post['clima_lat'] : null;
            $lon = isset($post['clima_lon']) && is_numeric($post['clima_lon']) ? (float)$post['clima_lon'] : null;
            $manual = trim((string)($post['ubicacion_manual'] ?? ''));
            $lugarPost = trim((string)($post['clima_lugar'] ?? ''));
            if ($lat !== null && $lon !== null && abs($lat) <= 90 && abs($lon) <= 180) {
                $ubicacion = ['lat' => $lat, 'lon' => $lon, 'lugar' => $lugarPost !== '' ? mb_substr($lugarPost, 0, 200) : ('Ubicación detectada (' . round($lat, 4) . ', ' . round($lon, 4) . ')')];
            } elseif ($manual !== '') {
                $u = Clima::resolverLugarManual($manual);
                if ($u) $ubicacion = $u;
                else $errores[] = 'No se pudo ubicar «' . mb_substr($manual, 0, 60) . '». Escribe un lugar más específico o coordenadas «lat,lon».';
            } elseif ($r->clima_lat !== null && $r->clima_lon !== null && $r->clima_lat !== '' && $r->clima_lon !== '') {
                $ubicacion = ['lat' => (float)$r->clima_lat, 'lon' => (float)$r->clima_lon, 'lugar' => (string)$r->clima_lugar];
            } else {
                try { $u = Clima::ubicacion($p); } catch (\Throwable $e) { $u = null; }
                if ($u) $ubicacion = $u;
                else $errores[] = 'No hay ubicación registrada. Escribe un lugar o coordenadas manualmente para registrar el clima.';
            }
            if ($ubicacion) {
                $r->clima_lugar = mb_substr((string)$ubicacion['lugar'], 0, 200);
                $r->clima_lat = round((float)$ubicacion['lat'], 6);
                $r->clima_lon = round((float)$ubicacion['lon'], 6);
            }
        }

        // Limpiar datos que no corresponden al tipo actual (evita arrastrar datos viejos)
        if ($clave !== 'contrato') { $r->contrato_id = null; $r->contrato_numero = ''; $r->contrato_motivo = ''; }
        if ($clave !== 'ingenieria') $r->fecha_aviso = null;
        if ($clave !== 'rfi') { $r->rfi_id = null; $r->fecha_emision = null; $r->fecha_respuesta_esperada = null; }
        if ($clave !== 'material') $r->material_id = null;
        if ($clave !== 'equipo') $r->equipo_id = null;
        if ($clave !== 'mano_obra') $r->fecha_resolucion = null;
        if ($clave !== 'submittal') $r->submittal_id = null;
        if (!in_array($clave, ['contrato', 'acceso'], true)) $r->depende_de = null;

        if ($r->descripcion === '') $errores[] = 'La descripción es obligatoria.';
        if (mb_strlen($r->descripcion) > 5000) $r->descripcion = mb_substr($r->descripcion, 0, 5000);
        return $clave;
    }

    /** Normaliza $_FILES['archivos'] y valida extensión, tamaño, espacio y seguridad */
    private static function prepararSubidas(array $files, Proyecto $p, array &$errores): array
    {
        $out = [];
        if (isset($files['archivos']) && is_array($files['archivos'])) $files = $files['archivos'];
        if (empty($files['name'])) return $out;
        $names = is_array($files['name']) ? $files['name'] : [$files['name']];
        $tmps = is_array($files['tmp_name'] ?? null) ? $files['tmp_name'] : [$files['tmp_name'] ?? ''];
        $errs = is_array($files['error'] ?? null) ? $files['error'] : [$files['error'] ?? UPLOAD_ERR_NO_FILE];
        $sizes = is_array($files['size'] ?? null) ? $files['size'] : [$files['size'] ?? 0];
        $total = 0;
        foreach ($names as $i => $name) {
            $err = (int)($errs[$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            $name = trim((string)$name);
            if ($err !== UPLOAD_ERR_OK) { $errores[] = 'No se pudo recibir el archivo «' . mb_substr($name, 0, 60) . '».'; continue; }
            $tmp = (string)($tmps[$i] ?? '');
            if ($tmp === '' || (!is_uploaded_file($tmp) && !is_file($tmp))) { $errores[] = 'No llegó el archivo «' . mb_substr($name, 0, 60) . '».'; continue; }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, self::EXT_PERMITIDAS, true)) {
                $errores[] = '«' . mb_substr($name, 0, 60) . '»: solo se permiten PDF, imágenes o documentos de Office.';
                continue;
            }
            $tam = (int)@filesize($tmp);
            if ($tam < 1 || $tam > self::MAX_ARCHIVO) { $errores[] = '«' . mb_substr($name, 0, 60) . '»: tamaño no válido (máx. ' . Almacenamiento::formato(self::MAX_ARCHIVO) . ').'; continue; }
            $total += $tam;
            if ($motivos = EscanerArchivos::revisar($tmp, $name)) {
                $errores[] = '«' . mb_substr($name, 0, 60) . '»: ' . implode(' ', $motivos);
                continue;
            }
            $out[] = ['tmp' => $tmp, 'name' => mb_substr($name, 0, 255), 'ext' => $ext, 'tam' => $tam, 'mime' => (function_exists('mime_content_type') ? (mime_content_type($tmp) ?: 'application/octet-stream') : 'application/octet-stream')];
        }
        if ($out && !Almacenamiento::cabe((int)$p->id, $total)) {
            $errores[] = Almacenamiento::mensajeLleno((int)$p->id);
            return [];
        }
        return $out;
    }

    /** Recordatorios manuales del POST (fechas + mensaje) */
    private static function recordatoriosManualesPost(array $post, array &$errores): array
    {
        $fechas = $post['recordatorio_fecha'] ?? [];
        $mensajes = $post['recordatorio_mensaje'] ?? [];
        if (!is_array($fechas)) $fechas = [];
        if (!is_array($mensajes)) $mensajes = [];
        $out = [];
        $vistos = [];
        foreach ($fechas as $i => $f) {
            $raw = trim((string)$f);
            if ($raw === '') continue;
            $fecha = self::fecha($raw);
            if (!$fecha) { $errores[] = 'Una fecha de recordatorio extra no es válida.'; continue; }
            $msg = mb_substr(trim((string)($mensajes[$i] ?? '')), 0, 255);
            $k = $fecha . '|' . $msg;
            if (isset($vistos[$k])) continue;
            $vistos[$k] = true;
            $out[] = ['fecha' => $fecha, 'mensaje' => $msg];
        }
        return $out;
    }

    /**
     * Guarda (crea o actualiza) una restricción.
     * @return array{ok:bool, id:int, errores:string[], aviso:string}
     */
    public static function guardar(Proyecto $p, Restriccion $r, array $post, array $files = [], array $usuario = [], bool $puedeQuitar = true): array
    {
        $pid = (int)$p->id;
        $errores = [];
        $nuevo = empty($r->id);
        $oldEstado = (string)($r->estado ?? 'activa');
        $rid = (int)($r->id ?? 0);
        $ubicacion = null;
        $clave = self::validarYAsignar($p, $r, $post, $errores, $ubicacion);

        $subidas = $errores ? [] : self::prepararSubidas($files, $p, $errores);
        if ($subidas) {
            // El límite de almacenamiento se validó arriba; si los demás errores abortan, no se guarda nada
        }
        $manuales = self::recordatoriosManualesPost($post, $errores);

        // Archivos existentes / enlaces a Archivo
        $actuales = $rid ? self::archivos($rid) : [];
        $quitar = array_values(array_filter(array_map('intval', (array)($post['quitar_archivo'] ?? []))));
        if (!$puedeQuitar) $quitar = [];
        $enlazar = array_values(array_filter(array_map('intval', (array)($post['archivos_existentes'] ?? []))));
        if ($enlazar) {
            $validos = [];
            foreach (self::filas("SELECT id, nombre FROM archivos WHERE proyecto_id = $pid") as $af) $validos[(int)$af['id']] = $af;
            $enlazar = array_values(array_filter($enlazar, fn($id) => isset($validos[$id]) && !in_array($id, $quitar, true)));
        }

        // RFI: debe tener documento o un RFI registrado
        if ($clave === 'rfi' && !$errores) {
            $quedan = 0;
            foreach ($actuales as $a) if (!in_array((int)$a->id, $quitar, true)) $quedan++;
            if ($quedan + count($subidas) + count($enlazar) === 0 && empty($r->rfi_id)) {
                $errores[] = 'Adjunta el documento del RFI (PDF, Office o imagen) o elige un RFI registrado.';
            }
        }

        if ($errores) return ['ok' => false, 'id' => $rid, 'errores' => array_values(array_unique($errores)), 'aviso' => ''];

        // Estado / resolución
        if ($nuevo) {
            $r->estado = 'activa';
            $r->resuelta_en = null;
            $r->resuelta_por = null;
        } else {
            $estadoPost = (string)($post['estado'] ?? $oldEstado);
            if (!in_array($estadoPost, ['activa', 'resuelta', 'cancelada'], true)) $estadoPost = $oldEstado;
            if ($estadoPost === 'resuelta') {
                $r->estado = 'resuelta';
                if ($oldEstado !== 'resuelta') {
                    $r->resuelta_en = date('Y-m-d H:i:s');
                    $r->resuelta_por = trim((string)($usuario['nombre'] ?? ($_SESSION['nombre'] ?? '')));
                }
            } elseif ($estadoPost === 'activa') {
                $r->estado = 'activa';
                if ($oldEstado === 'resuelta') { $r->resuelta_en = null; $r->resuelta_por = null; }
            } else {
                $r->estado = 'cancelada';
            }
        }

        $res = $r->guardar();
        $ok = is_array($res) ? (bool)($res['resultado'] ?? false) : (bool)$res;
        if (!$ok) return ['ok' => false, 'id' => $rid, 'errores' => ['No se pudo guardar la restricción.'], 'aviso' => ''];
        if ($nuevo) $rid = (int)($res['id'] ?? $r->id);
        $r->id = $rid;

        $quien = trim((string)($usuario['nombre'] ?? ($_SESSION['nombre'] ?? 'Sistema')));
        if ($nuevo) {
            self::evento($rid, $pid, 'creada', 'Restricción creada' . ($r->codigo ? ' (' . $r->codigo . ')' : ''), $usuario);
        } else {
            self::evento($rid, $pid, 'editada', 'Restricción actualizada', $usuario);
            if ($r->estado === 'resuelta' && $oldEstado !== 'resuelta') {
                self::evento($rid, $pid, 'resuelta', 'Restricción resuelta' . ($r->nota_resolucion ? ': ' . self::corto($r->nota_resolucion, 180) : ''), $usuario);
            } elseif ($r->estado === 'activa' && $oldEstado === 'resuelta') {
                self::evento($rid, $pid, 'reabierta', 'Restricción reabierta', $usuario);
            }
        }

        // ---- Clima
        $aviso = '';
        if ($clave === 'clima' && $r->clima_lat !== null && $r->clima_lon !== null) {
            $cr = self::guardarClima($r, $p, $usuario);
            if (!$cr['ok']) {
                $aviso = $cr['msg'];
                self::evento($rid, $p->id, 'clima', 'No se pudo registrar el clima: ' . self::corto($cr['msg'], 180), $usuario);
            }
        }

        // ---- Anexos
        self::aplicarAnexos($r, $p, $actuales, $quitar, $enlazar, $subidas, $usuario);

        // ---- Recordatorios
        if ($r->estado === 'activa') {
            self::sincronizarRecordatorios($r, $clave, $manuales, $usuario);
        } else {
            self::db()->query('DELETE FROM restriccion_recordatorios WHERE restriccion_id = ' . (int)$rid);
        }

        // Vplan: alta/baja/reapertura de la restricción actualiza rombos y tabla de restricciones.
        self::sincronizarVplan($pid, $rid, (int)$r->actividad_id, $r->subactividad_id ? (int)$r->subactividad_id : null);

        return ['ok' => true, 'id' => $rid, 'errores' => [], 'aviso' => $aviso];
    }

    private static function sincronizarVplan(int $pid, int $rid, int $actividadId, ?int $subactividadId = null): void
    {
        try {
            if ($pid > 0 && $actividadId > 0) VplanRestricciones::sincronizarPorNodo($pid, $actividadId, $subactividadId, $rid ?: null);
        } catch (\Throwable $e) {
            error_log('Vplan restricciones (guardar): ' . $e->getMessage());
        }
    }

    private static function aplicarAnexos(Restriccion $r, Proyecto $p, array $actuales, array $quitar, array $enlazar, array $subidas, array $usuario): void
    {
        $pid = (int)$p->id;
        $rid = (int)$r->id;
        $db = self::db();
        $porId = [];
        foreach ($actuales as $a) $porId[(int)$a->id] = $a;
        $quien = trim((string)($usuario['nombre'] ?? ($_SESSION['nombre'] ?? '')));
        foreach ($quitar as $aid) {
            $a = $porId[$aid] ?? null;
            if (!$a) continue;
            if ($a->origen === 'subido') {
                $ruta = self::rutaArchivoSubido($a, $pid, $rid);
                if ($ruta && is_file($ruta)) @unlink($ruta);
            }
            $db->query('DELETE FROM restriccion_archivos WHERE id = ' . (int)$aid . ' AND restriccion_id = ' . $rid);
            self::evento($rid, $pid, 'adjunto', 'Adjunto eliminado: ' . ($a->nombre ?: $a->nombre_original), $usuario);
        }
        // Enlazar archivos existentes del Archivo
        $ya = [];
        foreach ($actuales as $a) if ($a->origen === 'archivo' && $a->archivo_id) $ya[(int)$a->archivo_id] = true;
        if ($enlazar) {
            $res = $db->query("SELECT id, nombre, archivo_original, archivo_guardado, tamano FROM archivos WHERE proyecto_id = $pid AND id IN (" . implode(',', $enlazar) . ")");
            while ($res && ($f = $res->fetch_assoc())) {
                $aid = (int)$f['id'];
                if (isset($ya[$aid])) continue;
                $qa = $db->escape_string((string)$f['nombre']);
                $qo = $db->escape_string((string)$f['archivo_original']);
                $qg = $db->escape_string((string)$f['archivo_guardado']);
                $db->query("INSERT INTO restriccion_archivos (restriccion_id, origen, archivo_id, nombre, nombre_original, archivo_guardado, tamano, subido_por) VALUES ($rid, 'archivo', $aid, '$qa', '$qo', '', " . (int)$f['tamano'] . ", '" . self::esc($quien) . "')");
                self::evento($rid, $pid, 'adjunto', 'Archivo enlazado desde Archivo: ' . $f['nombre'], $usuario);
            }
        }
        // Subidas nuevas
        if ($subidas) {
            $dir = self::carpetaProyecto($pid) . '/' . $rid;
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
                self::evento($rid, $pid, 'adjunto', 'No se pudo crear la carpeta de adjuntos', $usuario);
                return;
            }
            foreach ($subidas as $f) {
                $guardado = bin2hex(random_bytes(12)) . '.' . $f['ext'];
                $destino = $dir . '/' . $guardado;
                $okMove = is_uploaded_file($f['tmp']) ? move_uploaded_file($f['tmp'], $destino) : copy($f['tmp'], $destino);
                if (!$okMove) {
                    self::evento($rid, $pid, 'adjunto', 'No se pudo guardar el archivo «' . $f['name'] . '»', $usuario);
                    continue;
                }
                $nom = mb_substr(pathinfo($f['name'], PATHINFO_FILENAME) ?: 'Documento', 0, 200);
                $db->query("INSERT INTO restriccion_archivos (restriccion_id, origen, nombre, nombre_original, archivo_guardado, mime, tamano, subido_por)
                    VALUES ($rid, 'subido', '" . self::esc($nom) . "', '" . self::esc($f['name']) . "', '" . self::esc($guardado) . "', '" . self::esc($f['mime']) . "', " . (int)$f['tam'] . ", '" . self::esc($quien) . "')");
                Almacenamiento::sumarCuentaProyecto($p, (int)$f['tam']);
                self::evento($rid, $pid, 'adjunto', 'Documento adjuntado: ' . $f['name'], $usuario);
            }
        }
    }

    private static function sincronizarRecordatorios(Restriccion $r, string $clave, array $manuales, array $usuario): void
    {
        $rid = (int)$r->id;
        $pid = self::proyectoIdDe($r);
        $deseados = [];
        $tipo = function (string $k, ?string $fecha, string $msg) use (&$deseados) {
            if (!$fecha) return;
            $deseados[] = ['origen' => 'tipo', 'clave' => $k, 'fecha' => $fecha, 'mensaje' => mb_substr($msg, 0, 255)];
        };
        $ref = trim($r->codigo ? $r->codigo . ' · ' : '') . self::corto($r->descripcion, 90);
        switch ($clave) {
            case 'contrato':
                $tipo('recordatorio', $r->fecha_recordatorio, 'Recordatorio de contrato ' . $r->contrato_numero . ': ' . $ref);
                break;
            case 'ingenieria':
                $tipo('aviso', $r->fecha_aviso, 'Aviso de restricción de ingeniería: ' . $ref);
                break;
            case 'rfi':
                $tipo('respuesta', $r->fecha_respuesta_esperada, 'Respuesta esperada del RFI ' . ($r->codigo ?: $ref));
                break;
            case 'mano_obra':
                $tipo('resolucion', $r->fecha_resolucion, 'Respuesta esperada de mano de obra: ' . $ref);
                break;
            case 'acceso':
                $tipo('recordatorio', $r->fecha_recordatorio, 'Recordatorio de restricción de acceso: ' . $ref);
                break;
        }
        if ($r->fecha_recordatorio && !in_array($clave, ['contrato', 'acceso'], true)) {
            $tipo('recordatorio', $r->fecha_recordatorio, 'Recordatorio de restricción: ' . $ref);
        }
        if (!$deseados && !$manuales && $r->fecha && $clave !== 'clima') {
            $tipo('fecha', $r->fecha, 'Restricción programada: ' . $ref);
        }
        foreach ($manuales as $m) {
            $deseados[] = ['origen' => 'manual', 'clave' => '', 'fecha' => $m['fecha'], 'mensaje' => $m['mensaje'] !== '' ? $m['mensaje'] : ('Recordatorio: ' . $ref)];
        }

        $actuales = self::filas("SELECT * FROM restriccion_recordatorios WHERE restriccion_id = $rid ORDER BY id ASC");
        $porClave = [];
        foreach ($actuales as $a) {
            $k = $a['origen'] . '|' . $a['clave'] . '|' . $a['fecha'] . '|' . $a['mensaje'];
            $porClave[$k][] = $a;
        }
        $db = self::db();
        $nuevos = [];
        foreach ($deseados as $d) {
            $k = $d['origen'] . '|' . $d['clave'] . '|' . $d['fecha'] . '|' . $d['mensaje'];
            if (!empty($porClave[$k])) { unset($porClave[$k]); continue; }
            $nuevos[] = $d;
        }
        // Borrar los que ya no existen (los ya enviados que siguen vigentes se conservan)
        foreach ($porClave as $lista) foreach ($lista as $a) $db->query('DELETE FROM restriccion_recordatorios WHERE id = ' . (int)$a['id']);
        foreach ($nuevos as $d) {
            $db->query("INSERT INTO restriccion_recordatorios (restriccion_id, origen, clave, fecha, mensaje, plataforma, telegram, enviado)
                VALUES ($rid, '" . self::esc($d['origen']) . "', '" . self::esc($d['clave']) . "', '" . self::esc($d['fecha']) . "', '" . self::esc($d['mensaje']) . "', 1, 1, 0)");
        }
        if ($nuevos) {
            $fechas = implode(', ', array_map(fn($d) => formatear_fecha($d['fecha'], 'd/m/Y'), $nuevos));
            self::evento($rid, $pid, 'recordatorio', 'Recordatorio programado para el ' . $fechas, $usuario);
        }
    }

    // ==================== clima ====================

    public static function guardarClima(Restriccion $r, Proyecto $p, array $usuario = [], ?string $fechaSnapshot = null, bool $forzar = false): array
    {
        $rid = (int)$r->id;
        $pid = (int)$p->id;
        if ($r->clima_lat === null || $r->clima_lon === null || $r->clima_lat === '' || $r->clima_lon === '') {
            return ['ok' => false, 'msg' => 'La restricción no tiene ubicación para consultar el clima.', 'resumen' => ''];
        }
        $fecha = $fechaSnapshot ?: ($r->fecha ?: date('Y-m-d'));
        $lat = round((float)$r->clima_lat, 6);
        $lon = round((float)$r->clima_lon, 6);
        $existe = self::filas("SELECT * FROM restriccion_clima WHERE restriccion_id = $rid AND fecha = '" . self::esc($fecha) . "' LIMIT 1")[0] ?? null;
        if ($existe && !$forzar && abs((float)$existe['lat'] - $lat) < 0.00001 && abs((float)$existe['lon'] - $lon) < 0.00001) {
            return ['ok' => true, 'msg' => '', 'resumen' => (string)$existe['condicion'] ? '' : '', 'fila' => $existe];
        }
        $w = Clima::ventana24($lat, $lon, $fecha, (string)$r->clima_lugar);
        if (!$w) return ['ok' => false, 'msg' => 'No se pudo consultar el clima (sin conexión o servicio no disponible). Puedes reintentar desde la ficha.', 'resumen' => ''];
        $resumen = $w['resumen'];
        $manual = $forzar ? 0 : 0;
        $db = self::db();
        $lugar = self::esc($w['lugar']);
        $cond = self::esc($w['condicion']);
        $detalle = self::esc(json_encode($w['detalle'], JSON_UNESCAPED_UNICODE));
        $tmax = $w['tmax'] !== null ? (float)$w['tmax'] : 'NULL';
        $tmin = $w['tmin'] !== null ? (float)$w['tmin'] : 'NULL';
        $desde = self::esc($w['desde']);
        $hasta = self::esc($w['hasta']);
        if ($existe) {
            $db->query("UPDATE restriccion_clima SET desde='$desde', hasta='$hasta', lugar='$lugar', lat=$lat, lon=$lon,
                precip_mm=" . (float)$w['precip_mm'] . ", viento_kmh=" . (float)$w['viento_kmh'] . ", tmax=$tmax, tmin=$tmin,
                condicion='$cond', detalle_json='$detalle', `manual`=$manual WHERE id = " . (int)$existe['id']);
        } else {
            $db->query("INSERT INTO restriccion_clima (restriccion_id, fecha, desde, hasta, lugar, lat, lon, precip_mm, viento_kmh, tmax, tmin, condicion, detalle_json, `manual`)
                VALUES ($rid, '" . self::esc($fecha) . "', '$desde', '$hasta', '$lugar', $lat, $lon, " . (float)$w['precip_mm'] . ", " . (float)$w['viento_kmh'] . ", $tmax, $tmin, '$cond', '$detalle', $manual)");
        }
        $db->query("UPDATE restricciones SET clima_resumen = '" . self::esc($resumen) . "' WHERE id = $rid");
        $r->clima_resumen = $resumen;
        self::evento($rid, $pid, 'clima', 'Clima registrado (' . ($r->clima_lugar ?: 'ubicación') . ', ' . formatear_fecha($fecha, 'd/m/Y') . '): ' . $resumen, $usuario);
        return ['ok' => true, 'msg' => '', 'resumen' => $resumen, 'fila' => $existe];
    }

    /** Vista previa para el formulario (sin guardar) */
    public static function previewClima(Proyecto $p, array $post): array
    {
        $pid = (int)$p->id;
        $lat = isset($post['clima_lat']) && is_numeric($post['clima_lat']) ? (float)$post['clima_lat'] : null;
        $lon = isset($post['clima_lon']) && is_numeric($post['clima_lon']) ? (float)$post['clima_lon'] : null;
        $manual = trim((string)($post['ubicacion_manual'] ?? ''));
        $lugar = trim((string)($post['clima_lugar'] ?? ''));
        if ($manual !== '' && ($lat === null || $lon === null)) {
            $u = Clima::resolverLugarManual($manual);
            if (!$u) return ['ok' => false, 'error' => 'No se pudo ubicar esa dirección. Prueba con un lugar más específico o coordenadas «lat,lon».'];
            $lat = (float)$u['lat']; $lon = (float)$u['lon']; $lugar = $u['lugar'];
        }
        if ($lat === null || $lon === null) {
            try { $u = Clima::ubicacion($p); } catch (\Throwable $e) { $u = null; }
            if (!$u) return ['ok' => false, 'error' => 'No hay ubicación registrada. Escribe un lugar o coordenadas manualmente.'];
            $lat = (float)$u['lat']; $lon = (float)$u['lon']; $lugar = $u['lugar'];
        }
        if ($lugar === '') $lugar = 'Ubicación detectada (' . round($lat, 4) . ', ' . round($lon, 4) . ')';
        $fecha = self::fecha($post['fecha'] ?? '') ?: date('Y-m-d');
        $w = Clima::ventana24($lat, $lon, $fecha, $lugar);
        if (!$w) return ['ok' => false, 'error' => 'No se pudo consultar el clima en este momento. Puedes guardar la restricción y reintentar después.'];
        return ['ok' => true, 'lugar' => $lugar, 'lat' => $lat, 'lon' => $lon, 'fecha' => $fecha,
            'resumen' => $w['resumen'], 'condicion' => $w['condicion'], 'precip_mm' => $w['precip_mm'],
            'viento_kmh' => $w['viento_kmh'], 'tmax' => $w['tmax'], 'tmin' => $w['tmin'], 'desde' => $w['desde'], 'hasta' => $w['hasta']];
    }

    // ==================== resolver / eliminar ====================

    public static function resolver(Restriccion $r, string $nota = '', array $usuario = []): bool
    {
        $rid = (int)$r->id;
        $pid = self::proyectoIdDe($r);
        $nombre = trim((string)($usuario['nombre'] ?? ($_SESSION['nombre'] ?? '')));
        $nota = trim($nota);
        $r->estado = 'resuelta';
        $r->resuelta_en = date('Y-m-d H:i:s');
        $r->resuelta_por = $nombre !== '' ? $nombre : null;
        if ($nota !== '') $r->nota_resolucion = $nota;
        $ok = (bool)$r->guardar();
        if (!$ok) return false;
        self::db()->query('DELETE FROM restriccion_recordatorios WHERE restriccion_id = ' . $rid);
        self::evento($rid, $pid, 'resuelta', 'Restricción resuelta' . ($nota !== '' ? ': ' . self::corto($nota, 180) : ''), $usuario);
        self::sincronizarVplan($pid, $rid, (int)$r->actividad_id, $r->subactividad_id ? (int)$r->subactividad_id : null);
        return true;
    }

    public static function eliminar(Restriccion $r, array $usuario = []): bool
    {
        $rid = (int)$r->id;
        $pid = self::proyectoIdDe($r);
        if (!$pid) return false;
        $info = self::infoActividad((int)$r->actividad_id);
        $tipo = $r->getTipo();
        $eventos = self::eventos($rid);
        $archivos = self::archivos($rid);
        $recordatorios = self::recordatorios($rid);
        $climas = self::climas($rid);
        $quien = trim((string)($usuario['nombre'] ?? ($_SESSION['nombre'] ?? 'Sistema')));
        // Evento de eliminación dentro del historial
        $eventos[] = (object)['tipo' => 'eliminada', 'descripcion' => 'Restricción eliminada (se quitaron avisos y anexos)', 'usuario_nombre' => $quien, 'creado' => date('Y-m-d H:i:s')];

        // Borrar archivos propios del disco y relaciones (los archivos del Archivo solo se desenlazan)
        foreach ($archivos as $a) {
            if ($a->origen === 'subido') {
                $ruta = self::rutaArchivoSubido($a, $pid, $rid);
                if ($ruta && is_file($ruta)) @unlink($ruta);
            }
        }
        $dir = self::carpetaProyecto($pid) . '/' . $rid;
        if (is_dir($dir)) {
            foreach (glob($dir . '/*') ?: [] as $f) if (is_file($f)) @unlink($f);
            @rmdir($dir);
        }

        $datos = [];
        foreach (['id','actividad_id','subactividad_id','tipo_id','codigo','descripcion','responsable_id','responsable_texto','fecha','fecha_limite','estado','creado',
            'nota_resolucion','resuelta_en','resuelta_por','contrato_id','contrato_numero','contrato_motivo','depende_de','fecha_recordatorio','fecha_aviso',
            'fecha_emision','fecha_respuesta_esperada','fecha_resolucion','material_id','equipo_id','rfi_id','submittal_id','clima_lugar','clima_lat','clima_lon','clima_resumen'] as $k) {
            $datos[$k] = $r->$k ?? null;
        }
        $datos['material_nombre'] = $r->material_id ? self::nombreMaterial((int)$r->material_id) : '';
        $datos['equipo_nombre'] = $r->equipo_id ? self::nombreEquipo((int)$r->equipo_id) : '';
        $datos['contrato_nombre'] = $r->contrato_id ? self::nombreContrato((int)$r->contrato_id) : '';
        $datos['rfi_nombre'] = $r->rfi_id ? self::nombreRfi((int)$r->rfi_id) : '';
        $datos['submittal_nombre'] = $r->submittal_id ? self::nombreSubmittal((int)$r->submittal_id) : '';
        $datos['responsable_nombre'] = self::nombreResponsable($r);
        $responsable = self::nombreResponsable($r);

        $evOut = [];
        foreach ($eventos as $e) {
            $evOut[] = ['tipo' => $e->tipo ?? '', 'descripcion' => $e->descripcion ?? '', 'usuario_nombre' => $e->usuario_nombre ?? '', 'creado' => $e->creado ?? ''];
        }
        $arOut = [];
        foreach ($archivos as $a) $arOut[] = ['nombre' => $a->nombre, 'nombre_original' => $a->nombre_original, 'origen' => $a->origen, 'archivo_id' => $a->archivo_id, 'tamano' => $a->tamano, 'subido_por' => $a->subido_por];
        $reOut = [];
        foreach ($recordatorios as $rr) $reOut[] = ['origen' => $rr->origen, 'clave' => $rr->clave, 'fecha' => $rr->fecha, 'mensaje' => $rr->mensaje, 'enviado' => $rr->enviado, 'enviado_en' => $rr->enviado_en];
        $clOut = [];
        foreach ($climas as $c) $clOut[] = ['fecha' => $c->fecha, 'lugar' => $c->lugar, 'precip_mm' => $c->precip_mm, 'viento_kmh' => $c->viento_kmh, 'tmax' => $c->tmax, 'tmin' => $c->tmin, 'condicion' => $c->condicion];

        $h = new RestriccionHistorial([
            'proyecto_id' => $pid, 'restriccion_id' => $rid, 'actividad_id' => (int)$r->actividad_id,
            'actividad_codigo' => (string)($info['codigo'] ?? ''), 'actividad_nombre' => (string)($info['nombre'] ?? ''),
            'subactividad_id' => $r->subactividad_id ? (int)$r->subactividad_id : null,
            'tipo_id' => (int)$r->tipo_id, 'tipo_nombre' => (string)($tipo->nombre ?? ''), 'tipo_clave' => $tipo ? self::claveDeTipo($tipo) : 'otro',
            'codigo' => (string)$r->codigo, 'descripcion' => (string)$r->descripcion, 'fecha' => $r->fecha, 'fecha_limite' => $r->fecha_limite,
            'estado' => (string)$r->estado, 'responsable' => $responsable, 'resuelta_en' => $r->resuelta_en, 'resuelta_por' => $r->resuelta_por,
            'nota_resolucion' => $r->nota_resolucion, 'eliminada_en' => date('Y-m-d H:i:s'), 'eliminada_por' => $quien,
            'datos_json' => json_encode($datos, JSON_UNESCAPED_UNICODE),
            'eventos_json' => json_encode($evOut, JSON_UNESCAPED_UNICODE),
            'archivos_json' => json_encode($arOut, JSON_UNESCAPED_UNICODE),
            'recordatorios_json' => json_encode($reOut, JSON_UNESCAPED_UNICODE),
            'clima_json' => json_encode($clOut, JSON_UNESCAPED_UNICODE),
        ]);
        $h->guardar();

        // Borrar notificaciones/recordatorios y anexos; al eliminar la fila se limpian por FK en cascada
        $db = self::db();
        $db->query('DELETE FROM restriccion_recordatorios WHERE restriccion_id = ' . $rid);
        $db->query('DELETE FROM restriccion_archivos WHERE restriccion_id = ' . $rid);
        $db->query('DELETE FROM restriccion_clima WHERE restriccion_id = ' . $rid);
        $ok = (bool)$r->eliminar();
        if ($ok) self::sincronizarVplan($pid, $rid, (int)$r->actividad_id, $r->subactividad_id ? (int)$r->subactividad_id : null);
        return $ok;
    }

    // ==================== lectura auxiliar ====================

    public static function proyectoIdDe(Restriccion $r): int
    {
        $rid = (int)$r->id;
        $f = self::filas("SELECT p.proyecto_id FROM restricciones r
            JOIN actividades a ON a.id = r.actividad_id JOIN partidas p ON p.id = a.partida_id
            WHERE r.id = $rid LIMIT 1")[0] ?? null;
        return (int)($f['proyecto_id'] ?? 0);
    }

    public static function infoActividad(int $aid): array
    {
        return self::filas("SELECT a.id, a.codigo, a.nombre, a.fecha_inicio, a.fecha_fin, p.proyecto_id, p.codigo AS partida_codigo, p.nombre AS partida_nombre
            FROM actividades a JOIN partidas p ON p.id = a.partida_id WHERE a.id = $aid LIMIT 1")[0] ?? [];
    }

    public static function evento(int $rid, int $pid, string $tipo, string $descripcion, ?array $usuario = null): void
    {
        try {
            $u = $usuario ?: (function_exists('usuario_actual') && function_exists('is_auth') && is_auth() ? (usuario_actual() ?: []) : []);
            $uid = !empty($u['id']) ? (int)$u['id'] : 'NULL';
            $nom = self::esc(mb_substr(trim((string)($u['nombre'] ?? ($_SESSION['nombre'] ?? 'Sistema'))), 0, 150));
            $tipo = self::esc(mb_substr($tipo, 0, 30));
            $desc = self::esc(mb_substr($descripcion, 0, 500));
            self::db()->query("INSERT INTO restriccion_eventos (restriccion_id, proyecto_id, usuario_id, usuario_nombre, tipo, descripcion)
                VALUES ($rid, $pid, $uid, '$nom', '$tipo', '$desc')");
        } catch (\Throwable $e) {
        }
    }

    public static function eventos(int $rid): array
    {
        return RestriccionEvento::consultarSQL('SELECT * FROM restriccion_eventos WHERE restriccion_id = ' . (int)$rid . ' ORDER BY id ASC');
    }

    public static function archivos(int $rid): array
    {
        return RestriccionArchivo::consultarSQL('SELECT * FROM restriccion_archivos WHERE restriccion_id = ' . (int)$rid . ' ORDER BY id ASC');
    }

    public static function recordatorios(int $rid): array
    {
        return RestriccionRecordatorio::consultarSQL('SELECT * FROM restriccion_recordatorios WHERE restriccion_id = ' . (int)$rid . ' ORDER BY fecha ASC, id ASC');
    }

    public static function climas(int $rid): array
    {
        return RestriccionClima::consultarSQL('SELECT * FROM restriccion_clima WHERE restriccion_id = ' . (int)$rid . ' ORDER BY fecha DESC, id DESC');
    }

    public static function carpetaProyecto(int $pid): string
    {
        return __DIR__ . '/../storage/archivos/' . $pid . '/restricciones';
    }

    public static function rutaArchivoSubido(RestriccionArchivo $a, int $pid, int $rid): ?string
    {
        if ($a->origen !== 'subido' || !$a->archivo_guardado) return null;
        return self::carpetaProyecto($pid) . '/' . $rid . '/' . basename((string)$a->archivo_guardado);
    }

    public static function corto(string $t, int $n): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $t));
        return mb_strlen($t) > $n ? mb_substr($t, 0, $n - 1) . '…' : $t;
    }

    // ---- nombres de vínculos (con caché por petición) ----
    public static function nombreMaterial(int $id): string
    {
        if (!isset(self::$cacheNombres['material'][$id])) {
            $f = self::filas("SELECT nombre FROM materiales WHERE id = $id LIMIT 1")[0] ?? null;
            self::$cacheNombres['material'][$id] = (string)($f['nombre'] ?? '');
        }
        return self::$cacheNombres['material'][$id];
    }
    public static function nombreEquipo(int $id): string
    {
        if (!isset(self::$cacheNombres['equipo'][$id])) {
            $f = self::filas("SELECT nombre FROM equipo WHERE id = $id LIMIT 1")[0] ?? null;
            self::$cacheNombres['equipo'][$id] = (string)($f['nombre'] ?? '');
        }
        return self::$cacheNombres['equipo'][$id];
    }
    public static function nombreContrato(int $id): string
    {
        if (!isset(self::$cacheNombres['contrato'][$id])) {
            $f = self::filas("SELECT numero AS n, contraparte AS c FROM contratos WHERE id = $id LIMIT 1")[0] ?? null;
            self::$cacheNombres['contrato'][$id] = $f ? trim($f['n'] . ($f['c'] ? ' · ' . $f['c'] : '')) : '';
        }
        return self::$cacheNombres['contrato'][$id];
    }
    public static function nombreRfi(int $id): string
    {
        if (!isset(self::$cacheNombres['rfi'][$id])) {
            $f = self::filas("SELECT numero AS n, asunto AS a FROM rfis WHERE id = $id LIMIT 1")[0] ?? null;
            self::$cacheNombres['rfi'][$id] = $f ? trim($f['n'] . ($f['a'] ? ' · ' . $f['a'] : '')) : '';
        }
        return self::$cacheNombres['rfi'][$id];
    }
    public static function nombreSubmittal(int $id): string
    {
        if (!isset(self::$cacheNombres['submittal'][$id])) {
            $f = self::filas("SELECT numero_submittal AS n, departamento AS d FROM submittals WHERE id = $id LIMIT 1")[0] ?? null;
            self::$cacheNombres['submittal'][$id] = $f ? trim($f['n'] . ($f['d'] ? ' · ' . $f['d'] : '')) : '';
        }
        return self::$cacheNombres['submittal'][$id];
    }

    public static function nombreResponsable(Restriccion $r): string
    {
        $nom = trim((string)($r->responsable_texto ?? ''));
        if ($r->responsable_id) {
            $u = self::filas('SELECT nombre FROM usuarios WHERE id = ' . (int)$r->responsable_id . ' LIMIT 1')[0]['nombre'] ?? '';
            if ($u !== '') $nom = $nom !== '' ? $u . ' (' . $nom . ')' : $u;
        }
        return $nom;
    }

    /** Descripción con los datos especiales del tipo, para listas y avisos */
    public static function descripcionCompleta(Restriccion $r): string
    {
        $base = trim((string)$r->descripcion);
        $clave = self::claveTipoId((int)$r->tipo_id);
        $extra = [];
        if ($r->codigo && !str_contains($base, $r->codigo)) $extra[] = 'Código: ' . $r->codigo;
        if ($clave === 'contrato') {
            $extra[] = 'Contrato: ' . ($r->contrato_numero ?: ($r->contrato_id ? self::nombreContrato((int)$r->contrato_id) : '—'));
            if ($r->contrato_motivo) $extra[] = 'Motivo: ' . $r->contrato_motivo;
            if ($r->depende_de) $extra[] = 'Depende de: ' . ucfirst($r->depende_de);
        } elseif ($clave === 'ingenieria' && $r->fecha_aviso) {
            $extra[] = 'Aviso: ' . formatear_fecha($r->fecha_aviso);
        } elseif ($clave === 'rfi') {
            if ($r->rfi_id) $extra[] = 'RFI registrado: ' . self::nombreRfi((int)$r->rfi_id);
            if ($r->fecha_emision) $extra[] = 'Emisión: ' . formatear_fecha($r->fecha_emision);
            if ($r->fecha_respuesta_esperada) $extra[] = 'Respuesta esperada: ' . formatear_fecha($r->fecha_respuesta_esperada);
        } elseif ($clave === 'material' && $r->material_id) {
            $extra[] = 'Material: ' . self::nombreMaterial((int)$r->material_id);
        } elseif ($clave === 'equipo' && $r->equipo_id) {
            $extra[] = 'Equipo: ' . self::nombreEquipo((int)$r->equipo_id);
        } elseif ($clave === 'mano_obra' && $r->fecha_resolucion) {
            $extra[] = 'Respuesta esperada: ' . formatear_fecha($r->fecha_resolucion);
        } elseif ($clave === 'acceso' && $r->depende_de) {
            $extra[] = 'Depende de: ' . ucfirst($r->depende_de);
        } elseif ($clave === 'submittal' && $r->submittal_id) {
            $extra[] = 'Submittal: ' . self::nombreSubmittal((int)$r->submittal_id);
        } elseif ($clave === 'clima' && $r->clima_resumen) {
            $extra[] = 'Clima: ' . $r->clima_resumen;
        }
        return $base . ($extra ? ' · ' . implode(' · ', $extra) : '');
    }

    // ==================== campana / avisos ====================

    /** Recordatorios vencidos o de hoy de restricciones activas (para la campana) */
    public static function recordatoriosPendientes(int $pid, int $limite = 5): array
    {
        $pid = (int)$pid;
        $base = "FROM restriccion_recordatorios rr
            JOIN restricciones r ON r.id = rr.restriccion_id
            JOIN tipos_restriccion t ON t.id = r.tipo_id
            JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas pa ON pa.id = a.partida_id
            WHERE pa.proyecto_id = $pid AND r.estado = 'activa' AND rr.fecha <= CURDATE()";
        $total = (int)(self::filas("SELECT COUNT(*) n $base")[0]['n'] ?? 0);
        if ($total === 0) return ['total' => 0, 'items' => []];
        $rows = self::filas("SELECT rr.id, rr.fecha, rr.mensaje, rr.enviado, r.id AS rid, r.codigo, r.descripcion, r.fecha_limite, r.responsable_id, r.responsable_texto,
                t.nombre AS tipo, t.color, a.codigo AS act_codigo, a.nombre AS act_nombre
            $base ORDER BY rr.fecha ASC, rr.id ASC LIMIT " . max(1, min(50, $limite)));
        $items = [];
        foreach ($rows as $f) {
            $items[] = [
                'rid' => (int)$f['rid'], 'tipo' => $f['tipo'], 'color' => $f['color'],
                'titulo' => $f['tipo'] . ' · ' . trim($f['act_codigo'] . ' ' . $f['act_nombre']),
                'sub' => trim(($f['codigo'] ? $f['codigo'] . ' · ' : '') . self::corto((string)($f['mensaje'] ?: $f['descripcion']), 90) . ' · ' . formatear_fecha($f['fecha'], 'd/m/Y'), ' ·'),
                'chip' => $f['fecha'] < date('Y-m-d') ? 'vencida' : 'hoy',
                'url' => '/restricciones/ver?id=' . (int)$f['rid'],
            ];
        }
        return ['total' => $total, 'items' => $items];
    }

    /** Restricciones activas con avisos pendientes de enviar por Telegram (para el proceso diario) */
    public static function recordatoriosPorEnviar(): array
    {
        return self::filas("SELECT rr.*, r.actividad_id, r.tipo_id, r.codigo, r.descripcion, r.fecha, r.fecha_limite, r.responsable_id, r.responsable_texto,
                r.estado, p.proyecto_id, a.codigo AS act_codigo, a.nombre AS act_nombre, t.nombre AS tipo_nombre, t.clave AS tipo_clave
            FROM restriccion_recordatorios rr
            JOIN restricciones r ON r.id = rr.restriccion_id
            JOIN tipos_restriccion t ON t.id = r.tipo_id
            JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas p ON p.id = a.partida_id
            WHERE r.estado = 'activa' AND rr.enviado = 0 AND rr.fecha <= CURDATE() AND rr.telegram = 1
            ORDER BY rr.fecha ASC, rr.id ASC LIMIT 200");
    }

    public static function marcarRecordatorioEnviado(int $id): void
    {
        self::db()->query("UPDATE restriccion_recordatorios SET enviado = 1, enviado_en = NOW() WHERE id = " . (int)$id);
    }

    /** Datos mínimos un recordatorio con su proyecto y restricción */
    public static function recordatorioConProyecto(int $recId): ?array
    {
        return self::filas("SELECT rr.id, rr.restriccion_id, p.proyecto_id
            FROM restriccion_recordatorios rr
            JOIN restricciones r ON r.id = rr.restriccion_id
            JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas p ON p.id = a.partida_id
            WHERE rr.id = " . (int)$recId . " LIMIT 1")[0] ?? null;
    }

    /** Pospone un recordatorio $dias a partir de hoy (o de su fecha si es futura) y lo vuelve a dejar pendiente */
    public static function posponerRecordatorio(int $recId, int $dias = 1, array $usuario = []): bool
    {
        $f = self::filas("SELECT rr.id, rr.restriccion_id, rr.fecha, p.proyecto_id
            FROM restriccion_recordatorios rr
            JOIN restricciones r ON r.id = rr.restriccion_id
            JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas p ON p.id = a.partida_id
            WHERE rr.id = " . (int)$recId . " AND r.estado = 'activa' LIMIT 1")[0] ?? null;
        if (!$f) return false;
        $dias = max(1, min(60, $dias));
        $base = max((string)$f['fecha'], date('Y-m-d'));
        $nueva = date('Y-m-d', strtotime($base . ' +' . $dias . ' day'));
        self::db()->query("UPDATE restriccion_recordatorios SET fecha = '" . self::esc($nueva) . "', enviado = 0, enviado_en = NULL WHERE id = " . (int)$recId);
        self::evento((int)$f['restriccion_id'], (int)$f['proyecto_id'], 'recordatorio', 'Recordatorio pospuesto ' . $dias . ' día(s) para el ' . formatear_fecha($nueva, 'd/m/Y'), $usuario);
        return true;
    }

    /** Restricciones de clima activas para actualizar su registro diario */
    public static function climasActivos(): array
    {
        return self::filas("SELECT r.* FROM restricciones r
            JOIN tipos_restriccion t ON t.id = r.tipo_id
            WHERE r.estado = 'activa' AND t.clave = 'clima' AND r.clima_lat IS NOT NULL AND r.clima_lon IS NOT NULL");
    }

    // ==================== listas para la herramienta ====================

    /**
     * Filas de restricciones para tablero/lista/historial.
     * Devuelve activas/resueltas de `restricciones` y eliminadas de `restricciones_historial`.
     */
    public static function listado(int $pid, array $filtros = []): array
    {
        $pid = (int)$pid;
        $w = [];
        $q = trim((string)($filtros['q'] ?? ''));
        if ($q !== '') {
            $e = self::esc($q);
            $w[] = "(r.codigo LIKE '%$e%' OR r.descripcion LIKE '%$e%' OR a.codigo LIKE '%$e%' OR a.nombre LIKE '%$e%' OR t.nombre LIKE '%$e%')";
        }
        if (!empty($filtros['tipo'])) $w[] = 'r.tipo_id = ' . (int)$filtros['tipo'];
        if (!empty($filtros['actividad'])) $w[] = 'r.actividad_id = ' . (int)$filtros['actividad'];
        if (!empty($filtros['responsable'])) $w[] = 'r.responsable_id = ' . (int)$filtros['responsable'];
        $where = $w ? ' AND ' . implode(' AND ', $w) : '';
        $rows = self::filas("SELECT r.*, t.nombre AS tipo_nombre, t.color AS tipo_color, t.clave AS tipo_clave,
                a.codigo AS act_codigo, a.nombre AS act_nombre, a.fecha_inicio AS act_inicio, a.fecha_fin AS act_fin,
                pa.codigo AS partida_codigo, pa.nombre AS partida_nombre,
                (SELECT COUNT(*) FROM restriccion_archivos ra WHERE ra.restriccion_id = r.id) AS archivos_n,
                (SELECT COUNT(*) FROM restriccion_recordatorios rr WHERE rr.restriccion_id = r.id) AS recordatorios_n,
                (SELECT MIN(rr.fecha) FROM restriccion_recordatorios rr WHERE rr.restriccion_id = r.id AND rr.fecha >= CURDATE()) AS proximo_recordatorio,
                (SELECT COUNT(*) FROM restriccion_eventos re WHERE re.restriccion_id = r.id) AS eventos_n
            FROM restricciones r
            JOIN tipos_restriccion t ON t.id = r.tipo_id
            JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas pa ON pa.id = a.partida_id
            WHERE pa.proyecto_id = $pid$where
            ORDER BY FIELD(r.estado, 'activa', 'resuelta', 'cancelada'), (r.fecha_limite IS NULL), r.fecha_limite ASC, r.id DESC");
        foreach ($rows as &$f) {
            $f['eliminada'] = false;
            $f['origen'] = 'actual';
            $f['vencida'] = $f['estado'] === 'activa' && $f['fecha_limite'] && $f['fecha_limite'] < date('Y-m-d');
            $f['dias_abierta'] = (int)max(0, (strtotime(date('Y-m-d')) - strtotime(substr((string)($f['creado'] ?? date('Y-m-d')), 0, 10))) / 86400);
        }
        unset($f);

        // Historial de eliminadas
        $hw = ["h.proyecto_id = $pid"];
        if ($q !== '') {
            $e = self::esc($q);
            $hw[] = "(h.codigo LIKE '%$e%' OR h.descripcion LIKE '%$e%' OR h.actividad_codigo LIKE '%$e%' OR h.actividad_nombre LIKE '%$e%' OR h.tipo_nombre LIKE '%$e%')";
        }
        if (!empty($filtros['tipo'])) $hw[] = 'h.tipo_id = ' . (int)$filtros['tipo'];
        if (!empty($filtros['actividad'])) $hw[] = 'h.actividad_id = ' . (int)$filtros['actividad'];
        $hist = self::filas("SELECT h.* FROM restricciones_historial h WHERE " . implode(' AND ', $hw) . ' ORDER BY h.eliminada_en DESC, h.id DESC');
        foreach ($hist as &$h) {
            $h['eliminada'] = true;
            $h['origen'] = 'historial';
            $h['shadow_id'] = (int)$h['id'];
            $h['id'] = 'h' . $h['id'];
            $h['tipo_nombre'] = $h['tipo_nombre'];
            $h['tipo_color'] = '';
            $h['act_codigo'] = $h['actividad_codigo'];
            $h['act_nombre'] = $h['actividad_nombre'];
            $h['fecha_limite'] = $h['fecha_limite'] ?? null;
            $h['vencida'] = false;
            $h['dias_abierta'] = 0;
        }
        unset($h);
        return ['actuales' => $rows, 'eliminadas' => $hist];
    }

    /** Resumen de cifras para el tablero */
    public static function resumen(int $pid): array
    {
        $pid = (int)$pid;
        $hoy = date('Y-m-d');
        $r = [
            'activas' => 0, 'vencidas' => 0, 'proximas' => 0, 'resueltas' => 0, 'eliminadas' => 0,
            'recordatorios' => 0, 'por_tipo' => [], 'por_responsable' => [],
        ];
        foreach (self::filas("SELECT r.estado, r.fecha_limite, r.responsable_id, r.responsable_texto, u.nombre AS resp_nombre,
                t.nombre AS tipo, t.clave
                FROM restricciones r JOIN tipos_restriccion t ON t.id = r.tipo_id
                JOIN actividades a ON a.id = r.actividad_id JOIN partidas pa ON pa.id = a.partida_id
                LEFT JOIN usuarios u ON u.id = r.responsable_id
                WHERE pa.proyecto_id = $pid") as $f) {
            $esActiva = $f['estado'] === 'activa';
            if ($esActiva) {
                $r['activas']++;
                if ($f['fecha_limite'] && $f['fecha_limite'] < $hoy) $r['vencidas']++;
                elseif ($f['fecha_limite'] && $f['fecha_limite'] <= date('Y-m-d', strtotime('+7 days'))) $r['proximas']++;
                $t = $f['tipo'] ?: 'Otro';
                $r['por_tipo'][$t] = ($r['por_tipo'][$t] ?? 0) + 1;
                $resp = trim((string)$f['responsable_texto']);
                if (!empty($f['resp_nombre'])) $resp = $resp !== '' ? $f['resp_nombre'] . ' (' . $resp . ')' : $f['resp_nombre'];
                if ($resp === '') $resp = 'Sin asignar';
                $r['por_responsable'][$resp] = ($r['por_responsable'][$resp] ?? 0) + 1;
            } elseif ($f['estado'] === 'resuelta') {
                $r['resueltas']++;
            }
        }
        $r['eliminadas'] = (int)(self::filas("SELECT COUNT(*) n FROM restricciones_historial WHERE proyecto_id = $pid")[0]['n'] ?? 0);
        $r['recordatorios'] = (int)(self::filas("SELECT COUNT(*) n FROM restriccion_recordatorios rr
            JOIN restricciones r ON r.id = rr.restriccion_id JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid AND r.estado = 'activa' AND rr.fecha <= CURDATE()")[0]['n'] ?? 0);
        arsort($r['por_tipo']);
        arsort($r['por_responsable']);
        return $r;
    }

    /** Restricciones activas agrupadas por un vínculo (material, equipo, rfi, contrato, submittal) */
    public static function activasPorVinculo(int $pid, string $campo, array $ids): array
    {
        $mapa = ['material' => 'material_id', 'equipo' => 'equipo_id', 'rfi' => 'rfi_id', 'contrato' => 'contrato_id', 'submittal' => 'submittal_id'];
        $col = $mapa[$campo] ?? null;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($v) => $v > 0)));
        if (!$col || !$ids) return [];
        $out = [];
        $rows = self::filas("SELECT r.id, r.$col AS vid, r.codigo, r.descripcion, r.fecha_limite, t.nombre AS tipo, t.color AS tipo_color
            FROM restricciones r
            JOIN tipos_restriccion t ON t.id = r.tipo_id
            JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas p ON p.id = a.partida_id
            WHERE p.proyecto_id = " . (int)$pid . " AND r.estado = 'activa' AND r.$col IN (" . implode(',', $ids) . ")
            ORDER BY (r.fecha_limite IS NULL), r.fecha_limite ASC, r.id DESC");
        foreach ($rows as $r) {
            $vid = (int)$r['vid'];
            $out[$vid][] = $r + ['url' => '/restricciones/ver?proyecto=' . (int)$pid . '&id=' . (int)$r['id'], 'vencida' => $r['fecha_limite'] && $r['fecha_limite'] < date('Y-m-d')];
        }
        return $out;
    }

    /** Etiqueta HTML de una restricción activa para insertar en la ficha de otro registro */
    public static function insigniaVinculo(array $rs): string
    {
        if (!$rs) return '';
        $r = $rs[0];
        $t = trim(($r['tipo'] ?? 'Restricción') . ($r['codigo'] ? ' ' . $r['codigo'] : ''));
        $extra = count($rs) > 1 ? ' (+' . (count($rs) - 1) . ')' : '';
        return '<a class="md-restr-badge" href="' . s($r['url']) . '" title="' . s($t . ' · ' . ($r['descripcion'] ?? '')) . '"><i class="fa-solid fa-triangle-exclamation"></i> ' . s('Restricción: ' . $t . $extra) . '</a>';
    }

    /** Filas que corresponden a una pestaña (tablero, lista, historial o reporte) con sus filtros */
    public static function filasDeTab(int $pid, string $tab, array $filtros): array
    {
        $datos = self::listado($pid, $filtros);
        $actuales = $datos['actuales'];
        $eliminadas = $datos['eliminadas'];
        if ($tab === 'historial') {
            $filas = array_merge(array_values(array_filter($actuales, fn($f) => in_array($f['estado'], ['resuelta', 'cancelada'], true))), $eliminadas);
        } elseif ($tab === 'lista') {
            $filas = $actuales;
        } elseif ($tab === 'reporte') {
            $filas = array_merge($actuales, $eliminadas);
        } else {
            $filas = array_slice($actuales, 0, 8);
        }
        if (($filtros['estado'] ?? '') !== '') {
            $filas = array_values(array_filter($filas, function ($f) use ($filtros) {
                $estado = $filtros['estado'];
                if ($estado === 'eliminada') return !empty($f['eliminada']);
                if (!empty($f['eliminada'])) return false;
                if ($estado === 'vencida') return !empty($f['vencida']);
                return ($f['estado'] ?? '') === $estado;
            }));
        }
        if ($tab === 'historial') {
            usort($filas, function ($a, $b) {
                $ea = !empty($a['eliminada']) ? ($a['eliminada_en'] ?? '') : ($a['resuelta_en'] ?? $a['creado'] ?? '');
                $eb = !empty($b['eliminada']) ? ($b['eliminada_en'] ?? '') : ($b['resuelta_en'] ?? $b['creado'] ?? '');
                return strcmp((string)$eb, (string)$ea);
            });
        }
        return ['filas' => $filas, 'actuales' => $actuales, 'eliminadas' => $eliminadas];
    }

    /** Contexto de línea base y fechas actuales para el reporte de impacto */
    private static function contextoReporte(int $pid, ?int $lineaId = null): array
    {
        $lineas = [];
        $linea = null;
        try {
            $lineas = LineaBase::deProyecto($pid);   // más reciente primero
            if ($lineaId) {
                foreach ($lineas as $l) if ((int)$l->id === (int)$lineaId) { $linea = $l; break; }
            }
            if (!$linea && $lineas) $linea = end($lineas);   // la más antigua = programa inicial
        } catch (\Throwable $e) {
        }
        $baseActs = $baseSubs = [];
        if ($linea) {
            $lid = (int)$linea->id;
            foreach (self::filas("SELECT actividad_id, codigo, nombre, fecha_inicio, fecha_fin FROM lineas_base_actividades WHERE linea_id = $lid") as $b) {
                $baseActs[(int)$b['actividad_id']] = $b;
            }
            try {
                foreach (self::filas("SELECT subactividad_id, actividad_id, codigo, nombre, fecha_fin FROM lineas_base_subactividades WHERE linea_id = $lid") as $b) {
                    $baseSubs[(int)$b['subactividad_id']] = $b;
                }
            } catch (\Throwable $e) {
            }
        }
        $acts = [];
        $finActual = null;
        foreach (self::filas("SELECT a.id, a.codigo, a.nombre, a.fecha_inicio, a.fecha_fin, a.progreso,
                pa.codigo AS partida_codigo, pa.nombre AS partida_nombre
            FROM actividades a JOIN partidas pa ON pa.id = a.partida_id
            WHERE pa.proyecto_id = $pid") as $a) {
            $acts[(int)$a['id']] = $a;
            if (!empty($a['fecha_fin']) && ($finActual === null || $a['fecha_fin'] > $finActual)) $finActual = $a['fecha_fin'];
        }
        $subs = [];
        try {
            foreach (self::filas("SELECT s.id, s.actividad_id, s.nombre, s.fecha_inicio, s.fecha_fin, a.codigo AS act_codigo
                FROM subactividades s JOIN actividades a ON a.id = s.actividad_id
                JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid") as $s) {
                $subs[(int)$s['id']] = $s;
            }
        } catch (\Throwable $e) {
        }
        $finOriginal = null;
        if ($linea) {
            $finOriginal = $linea->fin_programado ?: null;
            if (!$finOriginal) foreach ($baseActs as $b) if (!empty($b['fecha_fin']) && ($finOriginal === null || $b['fecha_fin'] > $finOriginal)) $finOriginal = $b['fecha_fin'];
        }
        return ['linea' => $linea, 'lineas' => $lineas, 'base_acts' => $baseActs, 'base_subs' => $baseSubs,
            'acts' => $acts, 'subs' => $subs, 'fin_actual' => $finActual, 'fin_original' => $finOriginal];
    }

    /** Duración legible a partir de segundos */
    public static function duracionLegible(?int $segundos): string
    {
        if ($segundos === null) return '—';
        $segundos = max(0, $segundos);
        if ($segundos < 60) return 'menos de 1 min';
        if ($segundos < 3600) return (int)round($segundos / 60) . ' min';
        if ($segundos < 86400) {
            $h = intdiv($segundos, 3600); $m = (int)round(($segundos % 3600) / 60);
            return $h . ' h' . ($m ? ' ' . $m . ' min' : '');
        }
        $d = intdiv($segundos, 86400); $h = intdiv($segundos % 86400, 3600);
        return $d . ' d' . ($h ? ' ' . $h . ' h' : '');
    }

    private static function metricasDeFila(array $f, array $ctx): array
    {
        $esElim = !empty($f['eliminada']);
        $dj = [];
        if ($esElim) {
            $raw = $f['datos_json'] ?? '';
            $dj = is_array($raw) ? $raw : (json_decode((string)$raw, true) ?: []);
        }
        $eventos = [];
        if ($esElim && !empty($f['eventos_json'])) {
            $eventos = is_array($f['eventos_json']) ? $f['eventos_json'] : (json_decode((string)$f['eventos_json'], true) ?: []);
        }
        $creado = $esElim ? ($dj['creado'] ?? null) : ($f['creado'] ?? null);
        if (!$creado && $eventos) {
            foreach ($eventos as $ev) if (($ev['tipo'] ?? '') === 'creada' && !empty($ev['creado'])) { $creado = $ev['creado']; break; }
        }
        $estado = (string)($f['estado'] ?? ($dj['estado'] ?? ''));
        $resueltaEn = $f['resuelta_en'] ?? ($dj['resuelta_en'] ?? null);
        $eliminadaEn = $f['eliminada_en'] ?? null;
        $resueltaPor = $esElim ? ($f['resuelta_por'] ?? ($dj['resuelta_por'] ?? '')) : ($f['resuelta_por'] ?? '');
        $eliminadaPor = $esElim ? ($f['eliminada_por'] ?? '') : '';
        $fecha = $f['fecha'] ?? ($dj['fecha'] ?? null);
        $fechaLim = $f['fecha_limite'] ?? ($dj['fecha_limite'] ?? null);
        $descripcion = (string)($f['descripcion'] ?? ($dj['descripcion'] ?? ''));
        $contratoMotivo = (string)($f['contrato_motivo'] ?? ($dj['contrato_motivo'] ?? ''));
        $depende = (string)($f['depende_de'] ?? ($dj['depende_de'] ?? ''));
        $tipoNombre = (string)($f['tipo_nombre'] ?? '');
        $tipoClave = (string)($f['tipo_clave'] ?? '');
        if ($tipoClave === '' && !empty($f['tipo_id'])) $tipoClave = self::claveTipoId((int)$f['tipo_id']);
        $responsable = $esElim ? (string)($f['responsable'] ?? ($dj['responsable_nombre'] ?? '')) : '';
        if (!$esElim) {
            try { $responsable = self::nombreResponsable(new Restriccion($f)); } catch (\Throwable $e) { $responsable = (string)($f['responsable_texto'] ?? ''); }
        }

        // Tiempo transcurrido hasta resolver / eliminar / hoy
        $inicioTs = $creado ? strtotime((string)$creado) : null;
        $finTs = null;
        $finEtiqueta = '';
        if ($estado === 'resuelta' && $resueltaEn) {
            $finTs = strtotime((string)$resueltaEn); $finEtiqueta = 'resuelta';
        } elseif ($esElim && $eliminadaEn) {
            $finTs = strtotime((string)$eliminadaEn); $finEtiqueta = 'eliminada';
        } elseif ($estado === 'activa') {
            $finTs = time(); $finEtiqueta = 'abierta';
        } elseif ($resueltaEn) {
            $finTs = strtotime((string)$resueltaEn); $finEtiqueta = 'resuelta';
        } elseif ($eliminadaEn) {
            $finTs = strtotime((string)$eliminadaEn); $finEtiqueta = 'eliminada';
        }
        $segundos = ($inicioTs && $finTs && $finTs >= $inicioTs) ? ($finTs - $inicioTs) : null;
        $diasResolucion = $segundos !== null ? round($segundos / 86400, 2) : null;

        // Atraso contra la fecha límite (o la fecha de la restricción si no hay límite)
        $objetivo = $fechaLim ?: $fecha;
        $diasAtraso = null;
        $atrasoTexto = 'Sin fecha';
        if ($objetivo) {
            $finFecha = $finTs ? date('Y-m-d', $finTs) : date('Y-m-d');
            $dif = (int)round((strtotime($finFecha) - strtotime((string)$objetivo)) / 86400);
            $diasAtraso = max(0, $dif);
            $atrasoTexto = $diasAtraso > 0 ? ($diasAtraso . ' d tarde') : 'A tiempo';
        }

        // Impacto en la terminación de la actividad (o subactividad) restringida
        $aid = (int)($f['actividad_id'] ?? ($dj['actividad_id'] ?? 0));
        $sid = (int)($f['subactividad_id'] ?? ($dj['subactividad_id'] ?? 0));
        $act = $ctx['acts'][$aid] ?? null;
        $sub = $sid && isset($ctx['subs'][$sid]) ? $ctx['subs'][$sid] : null;
        $actCod = $act ? (string)$act['codigo'] : (string)($f['act_codigo'] ?? ($f['actividad_codigo'] ?? ''));
        $actNom = $act ? (string)$act['nombre'] : (string)($f['act_nombre'] ?? ($f['actividad_nombre'] ?? ''));
        $subNom = $sub ? (string)$sub['nombre'] : '';
        if ($sub) {
            $finActual = $sub['fecha_fin'];
            $finOrig = $ctx['base_subs'][$sid]['fecha_fin'] ?? null;
        } else {
            $finActual = $act['fecha_fin'] ?? ($f['act_fin'] ?? null);
            $finOrig = $ctx['base_acts'][$aid]['fecha_fin'] ?? null;
        }
        $desfase = ($finActual && $finOrig) ? (int)round((strtotime((string)$finActual) - strtotime((string)$finOrig)) / 86400) : null;
        if (!$ctx['linea']) $desfaseTexto = 'Sin línea base';
        elseif ($desfase === null) $desfaseTexto = 'Sin referencia';
        else $desfaseTexto = ($desfase > 0 ? '+' : '') . $desfase . ' d';
        $desfaseProyecto = ($ctx['fin_actual'] && $ctx['fin_original']) ? (int)round((strtotime((string)$ctx['fin_actual']) - strtotime((string)$ctx['fin_original'])) / 86400) : null;

        $motivo = trim(($contratoMotivo !== '' ? $contratoMotivo . ' — ' : '') . $descripcion);
        return $f + [
            'es_eliminada' => $esElim,
            'creado_ref' => $creado,
            'resuelta_en_ref' => $resueltaEn,
            'eliminada_en_ref' => $eliminadaEn,
            'resuelta_por_ref' => $resueltaPor,
            'eliminada_por_ref' => $eliminadaPor,
            'responsable_reporte' => $responsable,
            'tipo_clave_reporte' => $tipoClave,
            'motivo_reporte' => $motivo,
            'depende_de_reporte' => $depende,
            'tiempo_segundos' => $segundos,
            'dias_resolucion' => $diasResolucion,
            'tiempo_resolucion' => $segundos !== null ? self::duracionLegible($segundos) : '—',
            'tiempo_estado' => $finEtiqueta,
            'dias_atraso' => $diasAtraso,
            'atraso_texto' => $atrasoTexto,
            'actividad_reporte' => trim($actCod . ' ' . $actNom),
            'subactividad_reporte' => $subNom,
            'actividad_actual_id' => $aid,
            'fin_actividad_actual' => $finActual,
            'fin_actividad_original' => $finOrig,
            'desfase_actividad_dias' => $desfase,
            'desfase_actividad_texto' => $desfaseTexto,
            'desfase_proyecto_dias' => $desfaseProyecto,
        ];
    }

    /**
     * Calcula el reporte de impacto: tiempo de resolución, atraso, responsables,
     * desfase de la actividad y desfase general contra la línea base.
     * @return array{filas:array, resumen:array, referencia:array}
     */
    public static function calcularReporte(int $pid, array $filas, ?int $lineaId = null): array
    {
        $ctx = self::contextoReporte($pid, $lineaId);
        $out = [];
        foreach ($filas as $f) $out[] = self::metricasDeFila($f, $ctx);

        $res = [
            'total' => count($out), 'activas' => 0, 'resueltas' => 0, 'canceladas' => 0, 'eliminadas' => 0,
            'tiempo_promedio' => null, 'tiempo_max' => null, 'resueltas_con_tiempo' => 0,
            'tarde_n' => 0, 'a_tiempo_n' => 0, 'atraso_total' => 0,
            'actividades_con_restriccion' => 0, 'actividades_desfasadas' => 0, 'desfase_max' => null,
            'sin_linea_base' => !$ctx['linea'], 'por_responsable' => [], 'por_tipo' => [],
            'proyecto' => [
                'linea_id' => $ctx['linea'] ? (int)$ctx['linea']->id : null,
                'linea_nombre' => $ctx['linea'] ? (string)$ctx['linea']->nombre : '',
                'linea_creada' => $ctx['linea'] && !empty($ctx['linea']->creado) ? substr((string)$ctx['linea']->creado, 0, 10) : '',
                'fin_actual' => $ctx['fin_actual'], 'fin_original' => $ctx['fin_original'],
                'desfase_dias' => ($ctx['fin_actual'] && $ctx['fin_original']) ? (int)round((strtotime((string)$ctx['fin_actual']) - strtotime((string)$ctx['fin_original'])) / 86400) : null,
            ],
            'lineas' => $ctx['lineas'],
        ];
        $tiempos = [];
        $actsCon = $actsDesf = [];
        $agregar = function (string $clave, string $grupo, array $row) use (&$res) {
            if (!isset($res[$clave][$grupo])) {
                $res[$clave][$grupo] = ['n' => 0, 'resueltas' => 0, 'tiempo_suma' => 0.0, 'tiempo_n' => 0, 'tarde_n' => 0, 'atraso_total' => 0];
            }
            $g = &$res[$clave][$grupo];
            $g['n']++;
            if (($row['tiempo_estado'] ?? '') === 'resuelta') $g['resueltas']++;
            if ($row['dias_resolucion'] !== null && ($row['tiempo_estado'] ?? '') === 'resuelta') {
                $g['tiempo_suma'] += (float)$row['dias_resolucion']; $g['tiempo_n']++;
            }
            if (($row['dias_atraso'] ?? 0) > 0) { $g['tarde_n']++; $g['atraso_total'] += (int)$row['dias_atraso']; }
        };
        foreach ($out as $row) {
            $estado = (string)($row['estado'] ?? '');
            $esElim = !empty($row['es_eliminada']);
            if ($esElim) $res['eliminadas']++;
            elseif ($estado === 'resuelta' || ($row['resuelta_en_ref'] ?? '')) $res['resueltas']++;
            elseif ($estado === 'activa') $res['activas']++;
            elseif ($estado === 'cancelada') $res['canceladas']++;
            if ($row['dias_resolucion'] !== null && $row['tiempo_estado'] === 'resuelta') {
                $tiempos[] = (float)$row['dias_resolucion'];
            }
            if ($row['dias_atraso'] !== null) {
                if ($row['dias_atraso'] > 0) { $res['tarde_n']++; $res['atraso_total'] += (int)$row['dias_atraso']; }
                else $res['a_tiempo_n']++;
            }
            $aid = (int)($row['actividad_actual_id'] ?? 0);
            if ($aid) $actsCon[$aid] = true;
            if ($row['desfase_actividad_dias'] !== null) {
                if ($row['desfase_actividad_dias'] > 0) $actsDesf[$aid ?: ('r' . $row['id'])] = true;
                $res['desfase_max'] = $res['desfase_max'] === null ? (int)$row['desfase_actividad_dias'] : max((int)$res['desfase_max'], (int)$row['desfase_actividad_dias']);
            }
            $agregar('por_responsable', $row['responsable_reporte'] !== '' ? $row['responsable_reporte'] : 'Sin asignar', $row);
            $agregar('por_tipo', ($row['tipo_nombre'] ?? '') !== '' ? $row['tipo_nombre'] : 'Otro', $row);
        }
        $res['actividades_con_restriccion'] = count($actsCon);
        $res['actividades_desfasadas'] = count($actsDesf);
        if ($tiempos) {
            $res['resueltas_con_tiempo'] = count($tiempos);
            $res['tiempo_promedio'] = round(array_sum($tiempos) / count($tiempos), 2);
            $res['tiempo_max'] = round(max($tiempos), 2);
        }
        foreach (['por_responsable', 'por_tipo'] as $k) {
            foreach ($res[$k] as &$g) {
                $g['tiempo_promedio'] = $g['tiempo_n'] ? round($g['tiempo_suma'] / $g['tiempo_n'], 2) : null;
            }
            unset($g);
            uasort($res[$k], fn($a, $b) => $b['n'] <=> $a['n']);
        }
        return [
            'filas' => $out,
            'resumen' => $res,
            'referencia' => [
                'linea' => $ctx['linea'], 'lineas' => $ctx['lineas'],
                'fin_actual' => $ctx['fin_actual'], 'fin_original' => $ctx['fin_original'],
                'desfase_dias' => $res['proyecto']['desfase_dias'],
            ],
        ];
    }

    /** Agrupa el reporte por actividad / subactividad para ver el impacto en su terminación */
    public static function porActividadReporte(array $filas): array
    {
        $out = [];
        foreach ($filas as $f) {
            $act = trim((string)($f['actividad_reporte'] ?? ''));
            $sub = trim((string)($f['subactividad_reporte'] ?? ''));
            $label = $act !== '' ? $act : 'Sin actividad';
            if ($sub !== '') $label .= ' · ' . $sub;
            $key = ($f['actividad_actual_id'] ?? 0) . '|' . $sub;
            if (!isset($out[$key])) {
                $out[$key] = [
                    'entidad' => $label, 'actividad_id' => (int)($f['actividad_actual_id'] ?? 0),
                    'restricciones' => 0, 'activas' => 0, 'resueltas' => 0, 'eliminadas' => 0,
                    'atraso_total' => 0, 'tiempo_suma' => 0.0, 'tiempo_n' => 0,
                    'fin_actual' => $f['fin_actividad_actual'] ?? null,
                    'fin_original' => $f['fin_actividad_original'] ?? null,
                    'desfase_dias' => $f['desfase_actividad_dias'] ?? null,
                    'desfase_texto' => (string)($f['desfase_actividad_texto'] ?? ''),
                ];
            }
            $g = &$out[$key];
            $g['restricciones']++;
            $est = (string)($f['estado'] ?? '');
            if (!empty($f['es_eliminada'])) $g['eliminadas']++;
            elseif ($est === 'resuelta') $g['resueltas']++;
            elseif ($est === 'activa') $g['activas']++;
            if (($f['dias_atraso'] ?? 0) > 0) $g['atraso_total'] += (int)$f['dias_atraso'];
            if (($f['tiempo_estado'] ?? '') === 'resuelta' && $f['dias_resolucion'] !== null) {
                $g['tiempo_suma'] += (float)$f['dias_resolucion']; $g['tiempo_n']++;
            }
            unset($g);
        }
        foreach ($out as &$g) {
            $g['tiempo_promedio'] = $g['tiempo_n'] ? round($g['tiempo_suma'] / $g['tiempo_n'], 2) : null;
        }
        unset($g);
        uasort($out, fn($a, $b) => [$b['desfase_dias'] ?? -999999, $b['restricciones']] <=> [$a['desfase_dias'] ?? -999999, $a['restricciones']]);
        return array_values($out);
    }

    public static function etiquetaEstado(array $f): string
    {
        if (!empty($f['eliminada'])) return 'Eliminada';
        return match ((string)($f['estado'] ?? '')) {
            'activa' => !empty($f['vencida']) ? 'Vencida' : 'Activa',
            'resuelta' => 'Resuelta',
            'cancelada' => 'Cancelada',
            default => (string)($f['estado'] ?? ''),
        };
    }
}
