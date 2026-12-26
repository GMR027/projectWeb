<?php
// includes/funciones.php

function s($html): string
{
    // Un arreglo manipulado en la URL (?error[]=…) no debe provocar un TypeError al escapar
    if (is_array($html) || is_object($html)) return '';
    return htmlspecialchars((string)($html ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Texto de un parámetro de la petición. Un valor manipulado como arreglo
 * (?q[]=… o un campo[] en un POST) se ignora con el valor por defecto en vez
 * de provocar «Array to string conversion» en el registro de PHP.
 */
function texto_param($valor, string $defecto = ''): string
{
    if (is_string($valor)) return $valor;
    if (is_int($valor) || is_float($valor)) return (string)$valor;
    return $defecto;
}

function pagina_actual($path): bool
{
    return str_contains($_SERVER['REQUEST_URI'] ?? '', $path);
}

/** ¿La petición llegó por HTTPS? (directo o detrás del Ingress) */
function es_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

/**
 * Cabeceras de seguridad comunes a toda la aplicación. La CSP va en modo «Report-Only»: la plataforma usa
 * scripts y estilos en línea, así que primero se observan las violaciones en la consola antes de bloquear.
 */
function cabeceras_seguridad(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');          // no se puede incrustar en un sitio ajeno (clickjacking)
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), microphone=(self), geolocation=(self)');
    header('Cross-Origin-Opener-Policy: same-origin');       // aísla la ventana de ventanas ajenas
    header('Cross-Origin-Resource-Policy: same-origin');     // nadie enlaza nuestros recursos desde fuera
    header('X-Permitted-Cross-Domain-Policies: none');
    // Todos los recursos (íconos, fuentes, PDF.js) se sirven desde el propio dominio: sin CDN externos.
    header("Content-Security-Policy-Report-Only: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' 'unsafe-eval'; "
        . "style-src 'self' 'unsafe-inline'; "
        . "font-src 'self' data:; "
        . "img-src 'self' data: blob:; media-src 'self' blob:; connect-src 'self'; "
        . "frame-src 'self' blob:; object-src 'none'; base-uri 'self'; form-action 'self'");
    if (es_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

/**
 * Caducidad por inactividad de la web (la app de escritorio mantiene su sesión). Se llama al arrancar la
 * sesión; si pasaron más de 12 h sin actividad, se cierra antes de atender la petición.
 */
function sesion_por_inactividad(): void
{
    if (str_contains($_SERVER['HTTP_USER_AGENT'] ?? '', 'ProjectWebDesktop')) return;
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['id'])) return;
    $ahora = time();
    if (es_demo()) {
        $inicioDemo = (int)($_SESSION['_demo_inicio'] ?? $ahora);
        $vistoDemo = (int)($_SESSION['_demo_visto'] ?? $ahora);
        if (($ahora - $inicioDemo) > DEMO_SESION_MAXIMA || ($ahora - $vistoDemo) > DEMO_SESION_INACTIVA) {
            $_SESSION = [];
            session_regenerate_id(true);
            $rutaDemo = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            if (!str_starts_with($rutaDemo, '/api/')) {
                header('Location: /inicio?demo=expirado');
                exit;
            }
            return;
        }
        $_SESSION['_demo_inicio'] = $inicioDemo;
        $_SESSION['_demo_visto'] = $ahora;
        return;
    }
    $limite = 12 * 3600;              // inactividad máxima de la web
    $absoluta = 7 * 24 * 3600;        // vida máxima de la sesión, aunque haya actividad
    if (empty($_SESSION['_inicio'])) $_SESSION['_inicio'] = $ahora;
    if (isset($_SESSION['_ultimo']) && ($ahora - (int)$_SESSION['_ultimo']) > $limite) {
        $_SESSION = [];
        session_regenerate_id(true);
        return;
    }
    if (($ahora - (int)$_SESSION['_inicio']) > $absoluta) {
        $_SESSION = [];
        session_regenerate_id(true);
        return;
    }
    // El identificador se renueva cada 30 min (limita el daño de una cookie robada)
    if (empty($_SESSION['_regen']) || ($ahora - (int)$_SESSION['_regen']) > 1800) {
        session_regenerate_id(true);
        $_SESSION['_regen'] = $ahora;
    }
    $_SESSION['_ultimo'] = $ahora;
}

/**
 * Última red de seguridad: un error no controlado nunca debe dejar la página en blanco ni mostrar la
 * consulta SQL. Se registra con una referencia corta y se responde 500 (HTML o JSON según la petición).
 */
function manejar_error_no_controlado(\Throwable $e): void
{
    $ref = bin2hex(random_bytes(4));
    error_log("[error $ref] " . get_class($e) . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
    if (headers_sent()) {
        echo "\nError interno (ref. $ref)";
        return;
    }
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code(500);
    $ruta = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $json = str_starts_with($ruta, '/api/') || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Error interno del servidor', 'ref' => $ref], JSON_UNESCAPED_UNICODE);
        return;
    }
    header('Content-Type: text/html; charset=utf-8');
    $refE = htmlspecialchars($ref, ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Error interno | ProjectWeb</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0f172a;color:#e2e8f0;font:16px/1.6 system-ui,sans-serif}'
        . '.c{max-width:44rem;padding:3rem;text-align:center}h1{font-size:2.2rem;margin:0 0 1rem}p{color:#94a3b8}code{background:#1e293b;padding:.2rem .5rem;border-radius:.4rem}'
        . 'a{display:inline-block;margin-top:1.6rem;padding:.8rem 1.6rem;border-radius:.8rem;background:#f97316;color:#fff;text-decoration:none;font-weight:600}</style></head><body><div class="c">'
        . '<h1>Algo salió mal</h1><p>El error quedó registrado. Vuelve a intentarlo; si sigue pasando, envía esta referencia al administrador.</p>'
        . '<p>Referencia: <code>' . $refE . '</code></p><a href="/dashboard">Volver al inicio</a></div></body></html>';
}

/** Usuario de solo lectura que se usa en el demo público (lo crea database/seed_demo.php) */
const DEMO_EMAIL = 'demo@projectweb.demo';
const DEMO_SESION_INACTIVA = 1800;   // el demo se cierra tras 30 min sin actividad
const DEMO_SESION_MAXIMA = 3600;     // y a la hora, aunque se siga navegando

function es_demo(): bool
{
    if (session_status() === PHP_SESSION_NONE) session_start();
    return ($_SESSION['email'] ?? '') === DEMO_EMAIL;
}

/** Mensajes de contacto y soporte sin leer (bandeja del admin) */
function bandeja_sin_leer(): int
{
    return \Model\Contacto::total('leido = 0') + \Model\Soporte::total('leido = 0');
}

/** Respuestas del administrador que el cliente en sesión aún no ha visto (aviso en Soporte) */
function soporte_respuestas_nuevas(): int
{
    if (($_SESSION['rol'] ?? '') !== 'cliente' || empty($_SESSION['id'])) return 0;
    return \Model\SoporteRespuesta::nuevasDeUsuario((int)$_SESSION['id']);
}

function is_auth(): bool
{
    if (session_status() === PHP_SESSION_NONE) session_start();
    return !empty($_SESSION['id']);
}

/** La cuenta debe elegir una contraseña propia antes de usar la plataforma (seed o temporal) */
function debe_cambiar_password(): bool
{
    if (session_status() === PHP_SESSION_NONE) session_start();
    return !empty($_SESSION['debe_cambiar']);
}

function is_admin(): bool
{
    if (session_status() === PHP_SESSION_NONE) session_start();
    return ($_SESSION['rol'] ?? '') === 'admin';
}

function is_cliente(): bool
{
    if (session_status() === PHP_SESSION_NONE) session_start();
    return in_array($_SESSION['rol'] ?? '', ['admin', 'cliente']);
}

function is_visitante(): bool
{
    if (session_status() === PHP_SESSION_NONE) session_start();
    return ($_SESSION['rol'] ?? 'visitante') === 'visitante';
}

/** Proyectos de los que el usuario es dueño */
function proyectos_creados_por(int $usuarioId): int
{
    return \Model\Proyecto::total('usuario_id = ' . $usuarioId);
}

/** Organización de la sesión (null si no hay migración o el usuario no tiene) */
function organizacion_actual(): ?\Model\Organizacion
{
    static $org = false;
    if ($org !== false) return $org;
    if (!is_auth()) return $org = null;
    return $org = \Model\Organizacion::deUsuario((int)$_SESSION['id']);
}

/** Límites del plan de la organización en sesión (o legacy del usuario) */
function plan_actual(): array
{
    $org = organizacion_actual();
    if ($org) return $org->limites();
    $u = usuario_sesion();
    return \Classes\Plan::limites(\Classes\Plan::LEGACY, [
        'obras' => (int)($u->limite_proyectos ?? 0),
        'usuarios' => 1 + (int)($u->limite_colaboradores ?? 0),
        'visitantes' => (int)($u->limite_visitantes ?? 0),
        'almacenamiento_por_obra_mb' => (int)($u->limite_almacenamiento_mb ?? 300),
    ]);
}

/** ¿La organización está en solo lectura (trial vencido, suspendida o fin de plan + gracia)? */
function org_solo_lectura(? \Model\Organizacion $org = null): bool
{
    $org = $org ?: organizacion_actual();
    return $org ? $org->soloLectura() : false;
}

/**
 * Cupo de obras de la organización (o del cliente legacy): ['usados' => n, 'limite' => n|null].
 * null si no aplica (admin: sin límite).
 */
function cupo_proyectos(): ?array
{
    if (!is_auth() || is_admin()) return null;
    $org = organizacion_actual();
    if ($org) {
        return [
            'usados' => \Model\Proyecto::totalActivosDeOrganizacion((int)$org->id),
            'limite' => $org->limites()['obras'],
        ];
    }
    $u = usuario_sesion();
    if (!$u || $u->rol !== 'cliente') return null;
    return [
        'usados' => \Model\Proyecto::total('usuario_id = ' . (int)$u->id . ' AND archivado = 0'),
        'limite' => (int)($u->limite_proyectos ?? 0),
    ];
}

/** Admin: siempre. Propietario/gestor: mientras no alcance el cupo de su organización. Visitante: nunca. */
function puede_crear_proyecto(): bool
{
    if (is_admin()) return true;
    $u = usuario_sesion();
    if (!$u) return false;
    $org = organizacion_actual();
    if ($org) {
        if (!$u->puedeCrearProyectos()) return false;
        $cupo = cupo_proyectos();
        return $cupo !== null && ($cupo['limite'] === null || $cupo['usados'] < (int)$cupo['limite']);
    }
    $cupo = cupo_proyectos();
    return $cupo !== null && $cupo['usados'] < (int)$cupo['limite'];
}

/** Admin: todos. Propietario/gestor: los de su organización. Resto: propios o asignados. */
function es_propietario($proyecto): bool
{
    if (!is_auth() || !$proyecto) return false;
    if ((int)($proyecto->usuario_id ?? 0) === (int)$_SESSION['id']) return true;
    $org = organizacion_actual();
    return $org && (int)($proyecto->organizacion_id ?? 0) === (int)$org->id && $org->esPropietario((int)$_SESSION['id']);
}

/** Admin: todos. Propietario/gestor: los de su organización. Cliente asignado: los suyos. Colaborador: solo herramientas marcadas. */
function puede_gestionar_proyecto($proyecto): bool
{
    if (!$proyecto || !is_auth()) return false;
    if (is_admin()) return true;
    $u = usuario_sesion();
    $org = organizacion_actual();
    if ($org && (int)($proyecto->organizacion_id ?? 0) === (int)$org->id) {
        if ($u && ($u->esPropietarioOrg() || $u->esGestorOrg())) return true;
    }
    if (($_SESSION['rol'] ?? '') === 'cliente') {
        if (es_propietario($proyecto)) return true;
        // Proyecto asignado por el admin: el cliente lo gestiona igual que los que creó
        static $asignados = [];
        $pid = (int)$proyecto->id;
        if (!array_key_exists($pid, $asignados)) $asignados[$pid] = \Model\ProyectoAcceso::existe($pid, (int)$_SESSION['id']);
        return $asignados[$pid];
    }
    // Colaborador: puede escribir solo en las herramientas que el dueño le marcó como editables.
    // La herramienta sale de la ruta actual (todas las de escritura viven bajo el prefijo de su herramienta).
    if (!es_colaborador($proyecto)) return false;
    $herr = herramienta_de_ruta((string)($_SERVER['REQUEST_URI'] ?? '/'));
    if ($herr === null) return false;   // fuera de una herramienta conocida: se niega por defecto
    return in_array($herr, herramientas_edicion_permitidas(), true);
}

/** Borrar (crear no: eliminar) es siempre del propietario o del admin; el gestor y el colaborador no borran nada */
function puede_eliminar_proyecto($proyecto): bool
{
    if (!$proyecto || !is_auth()) return false;
    if (is_admin()) return true;
    return es_propietario($proyecto);
}

/** Borrar contenido dentro de un proyecto (archivos, registros): admin y propietario; el gestor y el colaborador no */
function puede_eliminar_contenido($proyecto): bool
{
    if (!$proyecto || !is_auth()) return false;
    return is_admin() || es_propietario($proyecto);
}

/**
 * ¿Puede borrar contenido de obra (actividades, partidas, conceptos)?
 * Admin y dueño siempre; el cliente que gestiona el proyecto (propio o asignado) también.
 * El colaborador y el visitante nunca borran, aunque puedan editar.
 */
function puede_borrar_contenido($proyecto): bool
{
    if (!$proyecto || !is_auth() || !puede_ver_proyecto($proyecto)) return false;
    if (is_admin() || es_propietario($proyecto)) return true;
    return ($_SESSION['rol'] ?? '') === 'cliente' && puede_gestionar_proyecto($proyecto);
}

/** ¿Puede editar el catálogo de conceptos? Admin, cliente que gestiona, o colaborador con «conceptos» habilitado */
function puede_gestionar_conceptos($proyecto): bool
{
    if (!$proyecto || !is_auth() || !puede_ver_proyecto($proyecto)) return false;
    if (is_admin()) return true;
    if (($_SESSION['rol'] ?? '') === 'cliente') return puede_gestionar_proyecto($proyecto);
    return es_colaborador($proyecto) && in_array('conceptos', herramientas_edicion_permitidas(), true);
}

/** Archivar: admin, propietario o gestor de la organización dueña. */
function puede_archivar_proyecto($proyecto): bool
{
    if (!$proyecto || !is_auth()) return false;
    if (is_admin()) return true;
    $u = usuario_sesion();
    $org = organizacion_actual();
    if ($org && (int)($proyecto->organizacion_id ?? 0) === (int)$org->id && $u && ($u->esPropietarioOrg() || $u->esGestorOrg())) return true;
    return es_propietario($proyecto);
}

/** Administrar equipo: admin o propietario de la organización (cliente legacy sin organización también). */
function puede_administrar_equipo(): bool
{
    if (is_admin()) return true;
    $u = usuario_sesion();
    if (!$u) return false;
    if ($u->esPropietarioOrg()) return true;
    return $u->rol === 'cliente' && empty($u->organizacion_id);
}

/** Ver plan y facturación: admin o propietario de la organización. */
function puede_ver_facturacion(): bool
{
    if (is_admin()) return true;
    $u = usuario_sesion();
    if (!$u) return false;
    if ($u->esPropietarioOrg()) return true;
    return $u->rol === 'cliente' && empty($u->organizacion_id);
}

/**
 * Corta una acción destructiva que el colaborador no puede hacer (borrar, restaurar una versión,
 * revertir cambios o aplicar una plantilla que reemplaza el programa). Es la guarda explícita que
 * complementa `es_ruta_de_borrado()`: no depende de cómo se llame la URL.
 */
function exigir_eliminar_contenido($proyecto, bool $json = false): void
{
    if (puede_eliminar_contenido($proyecto)) return;
    $ruta = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($json || str_starts_with($ruta, '/api/')) {
        json_respuesta(['success' => false, 'error' => 'Solo el dueño del proyecto (o el administrador) puede eliminar o restaurar'], 403);
    }
    header('Location: /proyectos?error=' . urlencode('Solo el dueño del proyecto (o el administrador) puede eliminar o restaurar'));
    exit;
}

/** ¿Esta ruta de la petición es una acción de borrado explícita? (la usa la guarda central del front controller) */
function es_ruta_de_borrado(string $ruta): bool
{
    $ruta = parse_url($ruta, PHP_URL_PATH) ?: '/';
    return (bool)preg_match('~/(eliminar|borrar|quitar)(/|$)~i', $ruta);
}

/**
 * ¿Puede esta persona editar/reemplazar este archivo? El dueño y el admin, siempre. El colaborador solo los
 * suyos, salvo que el dueño le haya marcado «archivos ajenos». Los archivos anteriores (sin `subido_por`) son del dueño.
 */
function puede_gestionar_archivo($archivo, $proyecto = null): bool
{
    if (!$archivo || !is_auth()) return false;
    if (is_admin()) return true;
    // El cliente que gestiona el proyecto (propietario o asignado) manda sobre sus archivos
    if (($_SESSION['rol'] ?? '') === 'cliente' && (!$proyecto || puede_gestionar_proyecto($proyecto))) return true;
    $u = usuario_sesion();
    if (!$u || !$u->esColaborador()) return false;
    if (!empty($u->puede_archivos_ajenos)) return true;
    return (int)($archivo->subido_por ?? 0) === (int)$u->id;
}

/** Fila del usuario en sesión (una consulta por petición) */
function usuario_sesion(): ?\Model\Usuario
{
    static $u = false;
    if ($u !== false) return $u;
    if (!is_auth()) return $u = null;
    return $u = \Model\Usuario::find((int)$_SESSION['id']);
}

/** ¿La cuenta en sesión es un colaborador (puede editar donde el dueño lo permita)? */
function es_colaborador($proyecto = null): bool
{
    static $cache = [];
    $u = usuario_sesion();
    if (!$u || !$u->esColaborador()) return false;
    if ($proyecto === null) return true;
    $pid = (int)$proyecto->id;
    if (!array_key_exists($pid, $cache)) $cache[$pid] = \Model\ProyectoAcceso::existe($pid, (int)$u->id);
    return $cache[$pid];
}

/**
 * ¿Puede editar en OTRA herramienta que la de la ruta actual? `puede_gestionar_proyecto()` mira la ruta; esto sirve cuando una
 * herramienta crea registros de otra (p. ej. un punch desde el plano del Vplan).
 */
function puede_editar_herramienta($proyecto, string $clave): bool
{
    if (!$proyecto || !is_auth() || !puede_ver_proyecto($proyecto)) return false;
    if (es_colaborador($proyecto)) return in_array($clave, herramientas_edicion_permitidas(), true);
    return !is_visitante() && puede_gestionar_proyecto($proyecto);
}

/** Herramientas que el colaborador en sesión puede editar ([] = ninguna) */
function herramientas_edicion_permitidas(): array
{
    static $h = null;
    if ($h !== null) return $h;
    $u = usuario_sesion();
    return $h = $u ? $u->herramientasEdicionPermitidas() : [];
}

/** Admin: todos. Resto: propios o asignados por el admin. */
function puede_ver_proyecto($proyecto): bool
{
    if (!$proyecto || !is_auth()) return false;
    if (is_admin() || es_propietario($proyecto)) return true;
    return \Model\ProyectoAcceso::existe((int)$proyecto->id, (int)$_SESSION['id']);
}

function exigir_ver_proyecto($proyecto): void
{
    if (!puede_ver_proyecto($proyecto)) {
        header('Location: /proyectos');
        exit;
    }
}

function exigir_gestionar_proyecto($proyecto): void
{
    if (!puede_gestionar_proyecto($proyecto)) {
        header('Location: /proyectos');
        exit;
    }
}

/** Marcar revisiones (✅ ⚠ ❌ y «revisado»): admin y cliente con acceso al proyecto; el visitante solo las ve */
function puede_revisar($proyecto): bool
{
    return $proyecto && is_admin() && puede_ver_proyecto($proyecto);   // Revisiones: solo el administrador (ni clientes ni demo)
}

function puede_descargar(): bool
{
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (in_array($_SESSION['rol'] ?? '', ['admin', 'cliente'], true)) return true;
    return es_colaborador();   // el colaborador edita y exporta lo que ve
}

function usuario_actual(): ?array
{
    if (!is_auth()) return null;
    return [
        'id' => $_SESSION['id'],
        'nombre' => $_SESSION['nombre'] ?? '',
        'email' => $_SESSION['email'] ?? '',
        'rol' => $_SESSION['rol'] ?? 'visitante'
    ];
}

function redirigir_si_no_auth(): void
{
    if (!is_auth()) {
        header('Location: /login');
        exit;
    }
}

function redirigir_si_no_admin(): void
{
    redirigir_si_no_auth();
    if (!is_admin()) {
        header('Location: /dashboard');
        exit;
    }
}

function formatear_fecha($fecha, $formato = 'd/m/Y'): string
{
    if (!$fecha) return '';
    try {
        $dt = new DateTime($fecha);
        return $dt->format($formato);
    } catch (Exception $e) {
        return '';
    }
}

function numero_semana($fecha): int
{
    return (int) date('W', strtotime($fecha));
}

/**
 * Nombre de archivo de exportación: [prefijo]-[curva-]nombre[-CODIGO-EMPRESA][-sufijo].ext
 * Prefijo y sufijo los elige el usuario (ver nomenclatura_exportacion()); por defecto el prefijo es la fecha año-mes-día.
 * El prefijo del exportador (p. ej. el nombre de la curva) va antes del nombre que escribe el usuario.
 */
function generar_nombre_archivo(string $nombre_base, string $extension, ?\Model\Proyecto $proyecto = null, string $prefijo = ''): string
{
    $n = nomenclatura_exportacion();
    $partes = [];
    if ($t = nomenclatura_pieza($n['pre'])) $partes[] = $t;
    $medio = [$prefijo, $nombre_base];
    if ($n['cod']) { $medio[] = $proyecto->codigo ?? ''; $medio[] = $proyecto->empresa ?? ''; }
    foreach ($medio as $texto) {
        if (trim((string)$texto) !== '') $partes[] = slug_archivo($texto);
    }
    if ($t = nomenclatura_pieza($n['suf'])) $partes[] = $t;
    return implode('-', $partes) . ".{$extension}";
}

/** Tipos de prefijo/sufijo del nombre de exportación */
const NOMENCLATURA_TIPOS = ['ninguno', 'fecha_ymd', 'fecha_dmy', 'numerador', 'texto'];

/**
 * Fecha de referencia de la exportación (Y-m-d). Se fija una vez por petición desde el Centro de
 * Exportación y solo afecta a cómo se calcula el documento; nunca modifica datos del proyecto.
 * Sin fijar (o con una fecha inválida) devuelve la fecha real.
 */
function fecha_referencia_exportacion(?string $fijar = null): string
{
    static $actual = null;
    if ($fijar !== null) {
        $d = \DateTime::createFromFormat('!Y-m-d', $fijar);
        $actual = $d && $d->format('Y-m-d') === $fijar ? $fijar : date('Y-m-d');
    }
    return $actual ?? date('Y-m-d');
}

/** ¿Se pidió imprimir la etiqueta adicional «Corte» en el documento? (check del Centro de Exportación) */
function corte_exportacion_visible(?bool $fijar = null): bool
{
    static $visible = false;
    if ($fijar !== null) $visible = $fijar;
    return $visible;
}

/** Texto para pies/cabeceras: " · Corte: 30/11/2026" solo si el check está activo; si no, vacío */
function etiqueta_corte_exportacion(string $separador = ' · '): string
{
    if (!corte_exportacion_visible()) return '';
    return $separador . 'Corte: ' . date('d/m/Y', strtotime(fecha_referencia_exportacion()));
}

/**
 * Nomenclatura vigente de la exportación (prefijo y sufijo + código/empresa). Sin configurar es la de siempre:
 * fecha año-mes-día al inicio y CÓDIGO-EMPRESA al final. Se fija con nomenclatura_desde_post().
 */
function nomenclatura_exportacion(?array $fijar = null): array
{
    static $actual = ['pre' => ['tipo' => 'fecha_ymd', 'valor' => ''], 'suf' => ['tipo' => 'ninguno', 'valor' => ''], 'cod' => true];
    if ($fijar !== null) $actual = $fijar;
    return $actual;
}

/** Lee del formulario (nom_pre_tipo, nom_pre_valor, nom_suf_tipo, nom_suf_valor, nom_cod) la nomenclatura elegida en el Centro de Exportación */
function nomenclatura_desde_post(array $p): void
{
    if (!isset($p['nom_pre_tipo']) && !isset($p['nom_suf_tipo'])) return;
    $pieza = function (string $k) use ($p) {
        $t = (string)($p["nom_{$k}_tipo"] ?? 'ninguno');
        return ['tipo' => in_array($t, NOMENCLATURA_TIPOS, true) ? $t : 'ninguno', 'valor' => mb_substr(trim((string)($p["nom_{$k}_valor"] ?? '')), 0, 60)];
    };
    nomenclatura_exportacion(['pre' => $pieza('pre'), 'suf' => $pieza('suf'), 'cod' => !empty($p['nom_cod'])]);
}

/** Texto de una pieza de la nomenclatura (vacío si no aplica) */
function nomenclatura_pieza(array $pz): string
{
    return match ($pz['tipo']) {
        'fecha_ymd' => fecha_referencia_exportacion(),
        'fecha_dmy' => date('d-m-Y', strtotime(fecha_referencia_exportacion())),
        'numerador' => str_pad((string)max(1, (int)$pz['valor']), 3, '0', STR_PAD_LEFT),
        'texto' => trim((string)$pz['valor']) !== '' ? slug_archivo($pz['valor']) : '',
        default => '',
    };
}


/**
 * Guarda una imagen subida (jpg/png/webp/gif) en public/build/img/{carpeta}.
 * Se vuelve a codificar con GD (quita EXIF, scripts incrustados y payloads), se limita el tamaño y se
 * decide el nombre y la extensión en el servidor. Devuelve el nombre o null; si hay un intento de
 * subida que falla, $error recibe el motivo para mostrarlo al usuario (null = no se envió archivo).
 */
function guardar_imagen_subida(string $campo, string $carpeta, ?string &$error = null): ?string
{
    $error = null;
    $f = $_FILES[$campo] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;   // no se envió archivo: no es un error
    }

    $codigo = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($codigo !== UPLOAD_ERR_OK) {
        $error = match ($codigo) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'La imagen supera el límite del servidor (' . ini_get('upload_max_filesize') . ').',
            UPLOAD_ERR_PARTIAL => 'La imagen se subió incompleta. Inténtalo de nuevo.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'El servidor no pudo guardar la imagen temporalmente.',
            UPLOAD_ERR_EXTENSION => 'Una extensión del servidor detuvo la subida.',
            default => 'No se pudo subir la imagen (código ' . $codigo . ').',
        };
        error_log('Imagen subida (' . $campo . '): ' . $error);
        return null;
    }
    if (empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name'])) {
        $error = 'La imagen no llegó al servidor. Inténtalo de nuevo.';
        error_log('Imagen subida (' . $campo . '): archivo temporal ausente');
        return null;
    }
    if ((int)($f['size'] ?? 0) > 20 * 1024 * 1024) {   // 20 MB
        $error = 'La imagen pesa más de 20 MB. Redúcela e inténtalo de nuevo.';
        return null;
    }
    $permitidos = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $mime = \Classes\Imagenes::tipoImagen($f['tmp_name']);
    if (!$mime || !in_array($mime, $permitidos, true)) {
        $error = 'Formato no compatible. Usa JPG, PNG, WebP o GIF.';
        return null;
    }

    $destino = __DIR__ . '/../public/build/img/' . preg_replace('/[^a-z0-9_-]/', '', $carpeta);
    if (!is_dir($destino) && !@mkdir($destino, 0775, true) && !is_dir($destino)) {
        $error = 'No se pudo crear la carpeta de imágenes en el servidor.';
        error_log('Imagen subida (' . $campo . '): no se pudo crear ' . $destino);
        return null;
    }
    if (!is_writable($destino)) {
        $error = 'La carpeta de imágenes no tiene permisos de escritura en el servidor.';
        error_log('Imagen subida (' . $campo . '): carpeta no escribible ' . $destino);
        return null;
    }

    try {
        // Intervention primero y GD como respaldo, igual que en Imagenes::codificar().
        $r = \Classes\Imagenes::codificar($f['tmp_name'], 2000, 88);
        if (!$r) {
            $error = 'No se pudo procesar la imagen. Usa otra foto (JPG, PNG, WebP o GIF).';
            return null;
        }
        $nombre = \Classes\Imagenes::guardarBinario($destino, $r['bin'], $r['ext']);
        if (!$nombre) {
            $error = 'El servidor no pudo guardar la imagen. Revisa los permisos de la carpeta de imágenes.';
            return null;
        }
        return $nombre;
    } catch (\Throwable $e) {
        error_log('Imagen subida: ' . $e->getMessage());
        $error = 'No se pudo guardar la imagen. Inténtalo de nuevo.';
        return null;
    }
}

/**
 * Copia la foto de un material del catálogo como icono independiente en public/build/img/actividades-iconos/.
 * La re-codifica (400 px) para que quede ligera y sin metadatos. Devuelve el nombre o null con $error.
 */
function guardar_icono_desde_material(string $imagenMaterial, ?string &$error = null): ?string
{
    $error = null;
    $origen = \Classes\Imagenes::ruta($imagenMaterial);
    if (!$origen) {
        $error = 'La imagen del material elegido ya no está disponible.';
        return null;
    }
    $destino = __DIR__ . '/../public/build/img/actividades-iconos';
    if (!is_dir($destino) && !@mkdir($destino, 0775, true) && !is_dir($destino)) {
        $error = 'No se pudo crear la carpeta de iconos en el servidor.';
        error_log('Icono desde material: no se pudo crear ' . $destino);
        return null;
    }
    if (!is_writable($destino)) {
        $error = 'La carpeta de iconos no tiene permisos de escritura en el servidor.';
        error_log('Icono desde material: carpeta no escribible ' . $destino);
        return null;
    }
    try {
        $r = \Classes\Imagenes::codificar($origen, 400, 88);
        if (!$r) {
            $error = 'No se pudo procesar la imagen del material.';
            return null;
        }
        $nombre = \Classes\Imagenes::guardarBinario($destino, $r['bin'], $r['ext']);
        if (!$nombre) {
            $error = 'El servidor no pudo guardar el icono. Revisa los permisos de la carpeta de imágenes.';
            return null;
        }
        return $nombre;
    } catch (\Throwable $e) {
        error_log('Icono desde material: ' . $e->getMessage());
        $error = 'No se pudo guardar el icono. Inténtalo de nuevo.';
        return null;
    }
}

/** Borra el archivo de un icono de actividad o subactividad (siempre dentro de actividades-iconos) */
function eliminar_icono_actividad(?string $nombre): void
{
    if (!$nombre) return;
    $ruta = __DIR__ . '/../public/build/img/actividades-iconos/' . basename((string)$nombre);
    if (is_file($ruta)) @unlink($ruta);
}

/** Texto seguro para nombres de archivo: sin acentos ni espacios ("Tubo Conduit 1/2" => "Tubo-Conduit-1-2") */
function slug_archivo(string $texto): string
{
    $texto = strtr($texto, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U','Ñ'=>'N']);
    $texto = preg_replace('/[^A-Za-z0-9]+/', '-', $texto);
    return trim($texto, '-') ?: 'sin-nombre';
}

/** Fecha compacta para móvil: 13/10/26 */
function fecha_movil($fecha): string
{
    $t = $fecha ? strtotime((string)$fecha) : false;
    return $t ? date('d/m/y', $t) : '—';
}

/** Icono Font Awesome según la extensión del archivo */
function archivo_icono(string $ext): string
{
    return match (true) {
        $ext === 'pdf' => 'fa-file-pdf',
        in_array($ext, ['doc', 'docx', 'odt', 'ott', 'rtf'], true) => 'fa-file-word',
        in_array($ext, ['xls', 'xlsx', 'ods', 'ots', 'csv'], true) => 'fa-file-excel',
        in_array($ext, ['ppt', 'pptx', 'odp', 'otp'], true) => 'fa-file-powerpoint',
        in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'svg', 'odg', 'otg'], true) => 'fa-file-image',
        in_array($ext, ['zip', 'rar', '7z'], true) => 'fa-file-zipper',
        $ext === 'sheetflow' => 'fa-table-cells',
        in_array($ext, ['xml', 'mpp', 'pod', 'kml'], true) => 'fa-file-code',
        in_array($ext, ['dwg', 'dxf', 'dwt', 'dws', 'dwf', 'dgn', 'rvt', 'rfa', 'rte', 'rft', 'ifc', 'ifczip', 'skp', 'nwd', 'nwc', '3dm', 'stp', 'step', 'obj'], true) => 'fa-drafting-compass',
        default => 'fa-file',
    };
}

/** Clase de color del icono según el tipo de archivo (PDF, documento, hoja de cálculo, imagen…) para distinguirlos de un vistazo */
function archivo_icono_clase(string $ext): string
{
    return match (true) {
        $ext === 'pdf' => 'ico-pdf',
        in_array($ext, ['doc', 'docx', 'odt', 'ott', 'rtf', 'txt'], true) => 'ico-doc',
        in_array($ext, ['xls', 'xlsx', 'ods', 'ots', 'csv'], true) => 'ico-hoja',
        in_array($ext, ['ppt', 'pptx', 'odp', 'otp'], true) => 'ico-pres',
        in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'svg', 'odg', 'otg'], true) => 'ico-img',
        in_array($ext, ['zip', 'rar', '7z'], true) => 'ico-zip',
        $ext === 'sheetflow' => 'ico-sheetflow',
        in_array($ext, ['xml', 'mpp', 'pod', 'kml'], true) => 'ico-codigo',
        in_array($ext, ['dwg', 'dxf', 'dwt', 'dws', 'dwf', 'dgn', 'rvt', 'rfa', 'rte', 'rft', 'ifc', 'ifczip', 'skp', 'nwd', 'nwc', '3dm', 'stp', 'step', 'obj'], true) => 'ico-cad',
        default => 'ico-otro',
    };
}

/** <i> del icono de un archivo por su extensión, con color propio del tipo */
function archivo_icono_html(string $ext, string $titulo = ''): string
{
    $ext = strtolower($ext);
    return '<i class="fa-solid ' . archivo_icono($ext) . ' ico-archivo ' . archivo_icono_clase($ext) . '"' . ($titulo !== '' ? ' title="' . htmlspecialchars($titulo, ENT_QUOTES) . '"' : '') . ' aria-hidden="true"></i>';
}

/**
 * Marca de subactividad: flecha acodada como SVG incrustado.
 * No depende de la fuente (Dompdf/Helvetica no tiene «↳») y se ve igual en pantalla y en los PDF.
 * Con $visible = false no imprime nada, para la opción «Mostrar marcas» del Centro de Exportación.
 */
function marca_subactividad(bool $visible = true): string
{
    if (!$visible) return '';
    static $html = null;
    if ($html === null) {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 14 14"><path d="M3 1v6.5A2.5 2.5 0 0 0 5.5 10H11" fill="none" stroke="#64748b" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M8.5 7 12 10l-3.5 3" fill="none" stroke="#64748b" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        // display:inline-block gana al `img { display: block }` global: la flecha va en la misma línea que el nombre.
        $html = '<img src="data:image/svg+xml;base64,' . base64_encode($svg) . '" class="marca-sub" alt="" aria-hidden="true" style="display:inline-block;width:1.05em;height:1.05em;vertical-align:-0.15em;margin-right:0.22em">';
    }
    return $html;
}

/** Clave para agrupar revisiones del mismo documento (sin «Rev. A», «R2» ni sufijos de versión) */
function archivo_clave_documento(string $nombre): string
{
    $k = mb_strtolower(trim($nombre));
    $k = preg_replace('/\s*[·\-–|]?\s*rev\.?\s*[a-z0-9]+\.?\s*$/u', '', $k) ?? $k;
    $k = preg_replace('/\s*[·\-–|]?\s*r\d+\s*$/u', '', $k) ?? $k;
    $k = preg_replace('/\s+/u', ' ', $k) ?? $k;
    return trim($k);
}

/** Iniciales para el avatar de un nombre («Laura Méndez» → «LM») */
function iniciales_nombre(?string $nombre): string
{
    $partes = preg_split('/\s+/u', trim((string)$nombre)) ?: [];
    $partes = array_values(array_filter($partes, fn($p) => $p !== ''));
    if (!$partes) return '·';
    $ini = mb_substr($partes[0], 0, 1);
    if (count($partes) > 1) $ini .= mb_substr($partes[count($partes) - 1], 0, 1);
    return mb_strtoupper($ini);
}

/** Proyecto indicado en la petición (campo "proyecto") validando permiso de ver o de gestionar */
function proyecto_de_peticion(bool $gestionar = false): \Model\Proyecto
{
    redirigir_si_no_auth();
    $fuente = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
    $proyecto = \Model\Proyecto::find(filter_var($fuente['proyecto'] ?? null, FILTER_VALIDATE_INT));
    if (!$proyecto) {
        header('Location: /proyectos');
        exit;
    }
    $gestionar ? exigir_gestionar_proyecto($proyecto) : exigir_ver_proyecto($proyecto);
    return $proyecto;
}

/** Entrega un archivo que ya está en memoria (cabeceras de descarga, o de vista en el navegador si $inline) y termina */
function enviar_descarga(string $datos, string $mime, string $nombre, bool $inline = false): void
{
    header_remove('Content-Type');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nombre . '"');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Content-Length: ' . strlen($datos));
    echo $datos;
    exit;
}

/** Responde JSON y termina. Único punto de salida de las APIs (antes cada controlador tenía su copia) */
function json_respuesta(array $datos, int $codigo = 200): void
{
    http_response_code($codigo);
    header('Content-Type: application/json');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/**
 * Proyecto de una petición de API (lee `proyecto` de POST o GET) o 403 en JSON.
 * $nivel: 'admin' (por defecto, herramientas de IA), 'gestionar' (admin o cliente dueño) o 'ver'.
 */
function proyecto_api(string $nivel = 'admin'): \Model\Proyecto
{
    $fuente = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
    $p = \Model\Proyecto::find(filter_var($fuente['proyecto'] ?? null, FILTER_VALIDATE_INT));
    $ok = $p && match ($nivel) {
        'gestionar' => puede_gestionar_proyecto($p),
        'ver' => puede_ver_proyecto($p),
        default => is_admin(),
    };
    if (!$ok) json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
    return $p;
}

/** Fecha corta del MSR: "05-may-26" */
function fecha_corta_es($fecha): string
{
    if (!$fecha) return '';
    $m = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $t = strtotime($fecha);
    return date('d', $t) . '-' . $m[(int)date('n', $t)] . '-' . date('y', $t);
}

/** Fecha larga del encabezado del MSR: "martes, junio 09, 2026" */
function fecha_larga_es($fecha = null): string
{
    $t = $fecha ? strtotime($fecha) : time();
    $dias = [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
    $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    return $dias[(int)date('N', $t)] . ', ' . $meses[(int)date('n', $t)] . ' ' . date('d, Y', $t);
}


/** ¿La petición viene de un modal (iframe)? Los formularios se muestran sin menú y, al guardar, avisan a la página padre */
function es_modal(): bool
{
    // Algunos formularios del modal tienen una acción propia sin ?modal=1
    // (p. ej. el de subactividad); llevan el indicador en un campo oculto.
    return (($_GET['modal'] ?? $_POST['modal'] ?? '') === '1');
}

/** Termina un guardado: en un modal avisa a la página que lo abrió; si no, redirige */
function terminar_guardado(string $destino, string $evento = 'actividad-guardada'): void
{
    if (es_modal()) {
        echo '<!DOCTYPE html><html><body><script>parent.postMessage({ tipo: ' . json_encode($evento) . ', destino: ' . json_encode($destino) . ' }, location.origin);</script></body></html>';
        exit;
    }
    header('Location: ' . $destino);
    exit;
}

/**
 * URL de vuelta al Programa si es segura: ruta /programa, mismo proyecto y sin host externo.
 * Devuelve '' cuando no se puede usar (así el llamador conserva su destino de siempre).
 */
function volver_programa_valido($url, int $proyectoId): string
{
    if (!is_string($url)) return '';
    $url = trim($url);
    if ($url === '') return '';
    $partes = parse_url($url);
    if (!is_array($partes) || !empty($partes['scheme']) || !empty($partes['host'])) return '';
    if (($partes['path'] ?? '') !== '/programa') return '';
    $q = [];
    parse_str($partes['query'] ?? '', $q);
    if ((int)($q['proyecto'] ?? 0) !== $proyectoId) return '';
    return $url;
}

/**
 * Devuelve una URL del Programa conservando filtros, vista y búsqueda, y cambia
 * el foco/aviso de la fila. Se usa al volver de la ficha completa o al guardar.
 */
function programa_url_con_foco(string $url, string $foco, array $extra = []): string
{
    $q = [];
    $query = parse_url($url, PHP_URL_QUERY);
    if (is_string($query) && $query !== '') parse_str($query, $q);
    foreach (['foco', 'cambio', 'editado', 'creado', 'eliminado', 'nueva', 'modal'] as $k) unset($q[$k]);
    if ($foco !== '') $q['foco'] = $foco;
    foreach ($extra as $k => $v) {
        if ($v === '' || $v === null) unset($q[$k]); else $q[$k] = $v;
    }
    return '/programa?' . http_build_query($q);
}

/**
 * URL de /programa conservando los parámetros actuales (filtros, vista, búsqueda)
 * y cambiando o quitando solo los indicados. La usan la barra, la tabla y el
 * refresco por fragmentos para que todos enlacen igual.
 */
function programa_url_con(array $cambios = [], array $quitar = []): string
{
    $q = $_GET;
    // foco/cambio son de un solo uso (aviso y fila resaltada), nunca de un enlace.
    foreach (['foco', 'cambio', 'editado', 'creado', 'eliminado', 'nueva', 'modal'] as $k) unset($q[$k]);
    foreach ($quitar as $k) unset($q[$k]);
    foreach ($cambios as $k => $v) {
        if ($v === '' || $v === null) unset($q[$k]); else $q[$k] = $v;
    }
    return '/programa?' . http_build_query($q);
}

/**
 * URL del modal de actividad para volver desde una acción de una sección
 * (conceptos, restricciones o subactividades) sin abrir otra página.
 */
function programa_actividad_modal_url(int $actividadId, string $tab = 'general', array $params = []): string
{
    $q = ['id' => $actividadId, 'modal' => 1];
    if ($tab !== '') $q['tab'] = $tab;
    foreach ($params as $k => $v) {
        if ($v === null || $v === '') unset($q[$k]);
        else $q[$k] = $v;
    }
    return '/programa/actividades/editar?' . http_build_query($q);
}

/** ¿La acción se pidió desde el modal de actividad? */
function desde_modal_actividad(): bool
{
    return (($_POST['volver_modal'] ?? '') === '1') || (($_GET['volver_modal'] ?? '') === '1');
}


// ========== HERRAMIENTAS VISIBLES PARA EL VISITANTE ==========

/** Clave de la herramienta a la que pertenece una ruta (o null si la ruta no es una herramienta restringible) */
function herramienta_de_ruta(string $ruta): ?string
{
    $ruta = parse_url($ruta, PHP_URL_PATH) ?: '/';
    foreach (\Model\Usuario::HERRAMIENTAS as $clave => [, $prefijos]) {
        foreach ($prefijos as $p) {
            if ($ruta === $p || str_starts_with($ruta, $p . '/')) return $clave;
        }
    }
    return null;
}

/** Herramientas que el visitante en sesión puede usar (null = todas; siempre null para admin y cliente) */
function herramientas_visitante(): ?array
{
    static $cache = false;
    if ($cache !== false) return $cache;
    if (!is_auth() || !is_visitante()) return $cache = null;
    $u = \Model\Usuario::find((int)$_SESSION['id']);
    if (es_demo()) {
        // El demo nunca hereda «todas»: se queda dentro de la vitrina, aun si en la BD se amplió su lista.
        $propias = $u ? $u->herramientasPermitidas() : null;
        return $cache = array_values(array_intersect($propias ?? \Model\Usuario::DEMO_HERRAMIENTAS, \Model\Usuario::DEMO_HERRAMIENTAS));
    }
    return $cache = $u ? $u->herramientasPermitidas() : null;
}

/**
 * Rutas que no son una herramienta del proyecto y que un visitante siempre puede usar
 * (navegación general, soporte, enlaces públicos, media autenticada…).
 */
function ruta_general(string $ruta): bool
{
    $ruta = parse_url($ruta, PHP_URL_PATH) ?: '/';
    foreach (\Model\Usuario::RUTAS_GENERALES as $p) {
        if ($ruta === $p || str_starts_with($ruta, $p . '/')) return true;
    }
    return false;
}

/**
 * ¿El visitante puede usar esta herramienta? Con `$clave` se resuelve contra `Usuario::HERRAMIENTAS`.
 * Sin clave (ruta que no es una herramienta declarada) se aplica **denegar por defecto**: solo pasan
 * las rutas generales. Así una herramienta nueva no queda expuesta al visitante por olvido.
 */
function herramienta_permitida(?string $clave, ?string $ruta = null): bool
{
    $h = herramientas_visitante();
    if ($h === null) return true;   // admin, cliente o demo: sin restricción
    if ($clave !== null) return in_array($clave, $h, true);
    return ruta_general($ruta ?? (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
}

/**
 * Aviso cuando el catálogo de conceptos está a medias en la base de datos.
 * Evita que el usuario llegue a un guardado que va a fallar.
 */
function aviso_esquema_catalogo(): string
{
    try {
        $e = \Classes\Conceptos::estadoEsquema();
    } catch (\Throwable $x) {
        return '';
    }
    if (!empty($e['ok'])) return '';
    $lista = '';
    foreach (($e['faltan'] ?? []) as $f) $lista .= '<li>' . s($f) . '</li>';
    return '<div class="alerta alerta-error" role="alert">'
        . '<strong>El catálogo de conceptos está incompleto en la base de datos.</strong>'
        . '<ul>' . $lista . '</ul>'
        . '<p>Ejecuta <code>php bin/reparar_conceptos.php</code> o aplica <code>database/migracion_catalogo_conceptos.sql</code>. '
        . 'Mientras tanto, los presupuestos manuales siguen funcionando.</p></div>';
}

/** Primera pantalla del proyecto a la que el usuario tiene acceso (el programa, salvo que se le haya ocultado) */
function url_inicio_proyecto(int $proyectoId): string
{
    $h = herramientas_visitante();
    $orden = ['programa', 'lookahead', 'vplan', 'lastplanner', 'reportes', 'bitacora', 'minutas', 'evidencias', 'archivos', 'curvas', 'msr', 'calendario', 'graficos'];
    foreach ($orden as $c) {
        if ($h === null || in_array($c, $h, true)) return \Model\Usuario::HERRAMIENTAS[$c][1][0] . '?proyecto=' . $proyectoId;
    }
    return '/proyectos';
}


// ========== PROTECCIÓN CSRF ==========
// Cada sesión tiene un código secreto. Se agrega solo a todos los formularios POST y a los fetch (ver csrf_inyectar) y el servidor
// rechaza cualquier POST que no lo traiga (public/index.php), así una página ajena no puede enviar formularios en nombre del usuario.

function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) session_start();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

/** Comprueba el código de una petición que modifica datos; si falla, responde con el error y termina */
function csrf_verificar(): void
{
    if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) return;
    if (session_status() === PHP_SESSION_NONE) session_start();
    sesion_por_inactividad();   // una sesión vencida no puede seguir enviando formularios
    $enviado = (string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($enviado !== '' && hash_equals(csrf_token(), $enviado)) return;

    $ruta = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    // Una subida mayor que post_max_size llega vacía: no es un ataque, es un archivo demasiado grande
    $vacia = (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && empty($_POST) && empty($_FILES);
    $msg = $vacia ? 'El archivo es demasiado grande para el servidor (revisa upload_max_filesize y post_max_size).' : 'La sesión caducó o la petición no es válida. Recarga la página e inténtalo de nuevo.';
    http_response_code(419);
    if (str_starts_with($ruta, '/api/') || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $msg]);
        exit;
    }
    $volver = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH) ?: '/';
    $host = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST);
    if ($host && $host !== ($_SERVER['SERVER_NAME'] ?? '') && $host !== explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]) $volver = '/';
    header('Location: ' . $volver . '?error=' . urlencode($msg));
    exit;
}

/** Agrega el código a cada <form method="post"> (fuera de los <script>) y, en el <head>, el meta y la pieza que lo manda en fetch y en formularios creados por JavaScript */
function csrf_inyectar(string $html): string
{
    $t = htmlspecialchars(csrf_token(), ENT_QUOTES);
    $partes = preg_split('#(<script\b.*?</script>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($partes as $i => $p) {
        if ($i % 2 === 0) {
            $partes[$i] = preg_replace_callback('#<form\b[^>]*\bmethod\s*=\s*["\']?post["\']?[^>]*>#i', fn($m) => $m[0] . '<input type="hidden" name="_csrf" value="' . $t . '">', $p);
        }
    }
    $html = implode('', $partes);
    $cabeza = '<meta name="csrf-token" content="' . $t . '"><script>(function(){var t=document.querySelector(\'meta[name=csrf-token]\').content,f=window.fetch;'
        . 'window.fetch=function(u,o){o=o||{};var m=String(o.method||(u&&u.method)||"GET").toUpperCase();if(m!=="GET"&&m!=="HEAD"){var url=typeof u==="string"?u:(u&&u.url)||"";if(!/^[a-z]+:/i.test(url)||url.indexOf(location.origin)===0){var h=new Headers(o.headers||(u&&u.headers)||{});h.set("X-CSRF-Token",t);o.headers=h;}}return f.call(this,u,o);};'
        // XMLHttpRequest (por si algún día se usa en vez de fetch): mismo encabezado, mismas exclusiones
        . 'var xo=XMLHttpRequest.prototype.open,xs=XMLHttpRequest.prototype.send;'
        . 'XMLHttpRequest.prototype.open=function(m,u){this.__pwM=String(m||"GET").toUpperCase();this.__pwU=String(u||"");return xo.apply(this,arguments)};'
        . 'XMLHttpRequest.prototype.send=function(){try{if(this.__pwM!=="GET"&&this.__pwM!=="HEAD"&&(!/^[a-z]+:/i.test(this.__pwU)||this.__pwU.indexOf(location.origin)===0))this.setRequestHeader("X-CSRF-Token",t)}catch(e){}return xs.apply(this,arguments)};'
        . 'function poner(fm){if(!fm||String(fm.method).toLowerCase()!=="post"||fm.querySelector(\'input[name=_csrf]\'))return;var i=document.createElement("input");i.type="hidden";i.name="_csrf";i.value=t;fm.appendChild(i);}'
        . 'document.addEventListener("submit",function(e){poner(e.target)},true);var s=HTMLFormElement.prototype.submit;HTMLFormElement.prototype.submit=function(){poner(this);return s.call(this)};})();</script>';
    return preg_replace('#</head>#i', $cabeza . '</head>', $html, 1);
}

// ========== IP DEL CLIENTE ==========

/** ¿La IP está en alguno de los rangos (IP suelta o CIDR, separados por coma)? Sirve para IPv4 e IPv6 */
function ip_en_rangos(string $ip, string $rangos): bool
{
    $bin = @inet_pton($ip);
    if ($bin === false) return false;
    foreach (array_filter(array_map('trim', explode(',', $rangos))) as $r) {
        [$base, $bits] = array_pad(explode('/', $r, 2), 2, null);
        $b = @inet_pton($base);
        if ($b === false || strlen($b) !== strlen($bin)) continue;
        $bits = $bits === null ? strlen($b) * 8 : max(0, min(strlen($b) * 8, (int)$bits));
        $bytes = intdiv($bits, 8);
        if (substr($bin, 0, $bytes) !== substr($b, 0, $bytes)) continue;
        $resto = $bits % 8;
        if ($resto === 0 || (ord($bin[$bytes]) >> (8 - $resto)) === (ord($b[$bytes]) >> (8 - $resto))) return true;
    }
    return false;
}

/**
 * IP real del visitante. Detrás de un proxy (Ingress de Kubernetes) REMOTE_ADDR es la IP del proxy, así que solo si ésta
 * está en TRUSTED_PROXIES (.env, p. ej. "10.1.0.0/16") se lee X-Forwarded-For, de derecha a izquierda, saltando los proxies de confianza.
 * Sin TRUSTED_PROXIES se usa siempre REMOTE_ADDR (no se puede falsificar con cabeceras).
 */
function ip_cliente(): string
{
    $directa = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $confiables = trim((string)($_ENV['TRUSTED_PROXIES'] ?? getenv('TRUSTED_PROXIES') ?: ''));
    if ($confiables === '' || !ip_en_rangos($directa, $confiables)) return $directa;
    $lista = array_reverse(array_filter(array_map('trim', explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')))));
    foreach ($lista as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP) && !ip_en_rangos($ip, $confiables)) return $ip;
    }
    return $directa;
}

/**
 * Atributos de la burbuja de ayuda (src/js/ayuda.js) para un enlace de herramienta: título, qué hace y sección del manual.
 * Con $conTitulo la burbuja también muestra el nombre (útil en la barra de iconos, que no lo escribe).
 */
function atributos_ayuda(array $item, bool $conTitulo = false): string
{
    if (empty($item['ayuda'])) return $conTitulo ? ' title="' . s(t($item['label'])) . '"' : '';
    $proy = (int)($_GET['proyecto'] ?? $_POST['proyecto'] ?? 0);
    $manual = !empty($item['manual']) ? '/manual' . ($proy ? '?proyecto=' . $proy : '') . '#' . $item['manual'] : '';
    return ' data-ayuda="' . s(t($item['ayuda'])) . '"' . ($manual ? ' data-manual="' . s($manual) . '"' : '')
        . ($conTitulo ? ' data-ayuda-titulo="' . s(t($item['label'])) . '"' : '');
}

/**
 * Glosario de la plataforma (2026-10-25): el vocabulario interno se define UNA vez aquí y cualquier vista lo
 * reusa con `<?php echo glosario('lamina'); ?>` → burbuja de ayuda con título y botón a su sección del manual.
 * Así «lámina», «bloque», «cajetín», «estampa»… significan lo mismo en todas las herramientas.
 */
function glosario(string $termino): string
{
    static $G = null;
    $G ??= [
        'vplan' => ['Vplan', 'Grupo de láminas que se gestionan juntas (p. ej. una por área o disciplina): cada lámina lleva su plano, sus tablas y su programa.', 'vplan'],
        'lamina' => ['Lámina', 'Cada hoja del Vplan: un plano de fondo con bloques (tablas, títulos, estampas) colocados donde tú quieras.', 'vplan'],
        'bloque' => ['Bloque', 'Cada cosa que vive en una lámina: tabla del programa, título, logo, plano, estampa… Se mueve y redimensiona en «Acomodar bloques».', 'vplan'],
        'marcas' => ['Marcas', 'Lo que se dibuja sobre el plano (líneas, formas, textos, símbolos) con «Dibujar sobre el plano». Se guarda como imagen de la lámina.', 'vplan'],
        'partida' => ['Partida', 'Grupo de actividades del programa de obra (p. ej. «Cimentación»). Las tablas de tareas del Vplan salen de aquí.', 'programa'],
        'plano' => ['Plano', 'La imagen de fondo de la lámina: el dibujo técnico de la obra sobre el que se marcan cosas.', 'vplan'],
        'simbologia' => ['Simbología', 'La leyenda del dibujo (COMPLETE, IN PROGRESS, ON HOLD…). Se dibuja con el Editor y se elige por lámina.', 'simbolos'],
        'cajetin' => ['Cajetín', 'La tablita con los datos del dibujo (proyecto, título, fecha, revisión…) que se inserta con un clic y se llena sola.', 'simbolos'],
        'estampa' => ['Estampa inteligente', 'Bloque que se llena solo con datos del proyecto (fecha, avance, restricciones, actividades del día) y se actualiza en cada visita.', 'simbolos'],
        'recovery' => ['Recovery', 'Recuperación de una actividad: cuánto se recuperó cada día que se retrasó (las 5R del programa).', 'programa'],
        'tabla' => ['Tabla adicional', 'Tabla reutilizable del Vplan (punch list, restricciones, secundarias…) que se crea una vez y se inserta en cuantas láminas quieras.', 'vplan'],
        'sheetflow' => ['SheetFlow', 'Hojas de cálculo del proyecto: se crean aquí y se usan en Vplan, Editor y Redactor; las enlazadas se actualizan solas.', 'sheetflow'],
        'grafico' => ['Gráfico', 'Dibujo libre (croquis, diagrama, leyenda) hecho en el Editor; puede tener varias láminas, como una presentación.', 'editor'],
        'documento' => ['Documento', 'Documento de texto del proyecto (oficio, minuta, RFI…) con corrector, plantillas y exportación a Word, LibreOffice o PDF.', 'redactor'],
        'plantilla' => ['Plantilla', 'Punto de partida listo para editar: trae el formato armado y las marcas (proyecto, fecha, tu nombre) se llenan solas.', null],
        'departamento' => ['Departamento (carpeta)', 'Agrupa los documentos o las tablas de la lista; se renombra con el lápiz y cada uno se mueve con «Mover a…».', 'redactor'],
        'formula' => ['Fórmulas', 'Como en Excel: =A1*2, SUMA(A1:A5), SI(…). Las calcula el navegador y el resultado queda guardado con la tabla.', 'sheetflow'],
    ];
    $t = $G[strtolower(trim($termino))] ?? null;
    if (!$t) return '';
    $proy = (int)($_GET['proyecto'] ?? $_POST['proyecto'] ?? 0);
    $manual = $t[2] ? '/manual' . ($proy ? '?proyecto=' . $proy : '') . '#' . $t[2] : '';
    return ' data-ayuda="' . s(t($t[1])) . '" data-ayuda-titulo="' . s(t($t[0])) . '"' . ($manual ? ' data-manual="' . s($manual) . '"' : '');
}

/**
 * `<option>` de actividades agrupadas por partida; cada partida lleva su color (franja ● y fondo) para no confundirlas.
 * $actividades: salida de `Dependencias::actividades()`. $sel: id seleccionado. $largo: recorte del nombre.
 */
function opciones_actividades(array $actividades, $sel = null, int $largo = 60): string
{
    $grupos = [];
    foreach ($actividades as $id => $a) $grupos[$a['partida_id'] ?? 0][] = [(int)($a['id'] ?? $id), $a];
    $h = '';
    foreach ($grupos as $acts) {
        $p = $acts[0][1];
        $col = preg_match('/^#[0-9a-f]{6}$/i', (string)($p['color'] ?? '')) ? $p['color'] : '#64748b';
        $h .= '<optgroup label="● ' . s(trim(($p['partida_codigo'] ?? '') . ' ' . ($p['partida'] ?? ''))) . '" style="background:' . $col . ';color:#fff">';
        foreach ($acts as [$id, $a]) $h .= '<option value="' . $id . '"' . ((int)$sel === $id ? ' selected' : '') . ' style="background:' . $col . '33;color:inherit">● ' . s($a['codigo'] . ' ' . mb_substr($a['nombre'], 0, $largo)) . '</option>';
        $h .= '</optgroup>';
    }
    return $h;
}

/**
 * Estado vacío ilustrado (componente compartido `.estado-vacio` de componentes/_estados.scss): icono,
 * título, texto de una línea y hasta dos acciones. Sustituye al «Aún no hay…» en gris de las listas:
 * el usuario nuevo ve qué hacer, no solo que no hay nada.
 * $accion / $secundaria = ['texto', 'url', 'icono' (fa-solid opcional)]; $extra = HTML adicional dentro.
 */
function estado_vacio(string $icono, string $titulo, string $texto, ?array $accion = null, ?array $secundaria = null, string $extra = '', string $clase = ''): string
{
    $btn = function (array $a, string $clase): string {
        if (empty($a['url'])) return '';
        return '<a class="btn ' . $clase . '" href="' . s($a['url']) . '">' . (empty($a['icono']) ? '' : '<i class="fa-solid ' . s($a['icono']) . '"></i> ') . s($a['texto']) . '</a>';
    };
    $acciones = $btn($accion ?? [], 'btn-primary') . $btn($secundaria ?? [], 'btn-ghost');
    return '<div class="estado-vacio' . ($clase !== '' ? ' ' . s($clase) : '') . '"><i class="fa-solid ' . s($icono) . '"></i><b>' . s(t($titulo)) . '</b><p>' . s(t($texto)) . '</p>'
        . ($acciones ? '<div class="estado-vacio-acciones">' . $acciones . '</div>' : '')
        . $extra . '</div>';
}

/** Registros por página de las listas del proyecto (Ajustes del proyecto; 10 por defecto). Si falta la migración, 10. */
function registros_por_pagina($proyecto): int
{
    static $cache = [];
    $id = (int)(is_object($proyecto) ? $proyecto->id : $proyecto);
    if (!isset($cache[$id])) {
        $n = 10;
        try {
            $r = $GLOBALS['db']->query("SELECT registros_por_pagina FROM proyectos WHERE id = $id");
            if ($r && ($f = $r->fetch_row())) $n = (int)$f[0];
        } catch (\Throwable $e) {
        }
        $cache[$id] = max(1, min(500, $n ?: 10));
    }
    return $cache[$id];
}

/** Atributo que activa el paginador (src/js/paginador.js) en una tabla o lista: `<table class="tabla" <?php echo pag_attr($proyecto); ?>>` */
function pag_attr($proyecto): string
{
    return 'data-paginar="' . registros_por_pagina($proyecto) . '"';
}

/**
 * Hojas de página que necesita una vista cuando se usa el CSS dividido.
 * Devuelve los nombres de public/build/css/paginas/<nombre>.css, o null
 * cuando la vista no está mapeada y debe cargarse app.css completo.
 */
function css_paginas_de_vista(?string $vista): ?array
{
    if (!$vista) return null;
    $v = trim(str_replace('\\', '/', $vista), '/');
    $mapa = [
        // Herramientas con hoja propia
        'programa' => ['programa', 'programador'],
        'restricciones' => ['restricciones'],
        'lineatiempo' => ['lineatiempo'],
        'planificador' => ['planificador'],
        'redactor' => ['redactor', 'documentos'],
        'sheetflow' => ['redactor', 'sheetflow', 'documentos'],
        'vplan' => ['vplan'],
        'graficos' => ['vplan', 'documentos'],
        'simbolos' => ['simbolos'],
        'comparador' => ['comparador', 'documentos'],
        'anotador' => ['anotador', 'documentos'],
        'traductor' => ['traductor', 'documentos'],
        'programador' => ['programador'],
        'mapa-avance' => ['inconsistencias', 'programador', 'campo'],
        'asistente' => ['asistente'],
        'calendario' => ['ajustes', 'campo'],
        'lineas-base' => ['cambios', 'programa', 'campo'],
        'punch' => ['inconsistencias', 'programador', 'campo'],
        'riesgos' => ['fase3', 'riesgos', 'administracion'],
        'almacen' => ['fase3', 'almacen', 'documentos'],
        'subcontratos' => ['fase3', 'subcontratos', 'administracion'],
        'contratos' => ['fase3', 'administracion'],
        'cierre' => ['fase3', 'administracion'],
        'transmittals' => ['fase3'],
        'balance' => ['fase3'],
        'costos' => ['fase3', 'cambios', 'administracion'],
        'conceptos' => ['fase3', 'administracion'],
        'recursos' => ['fase3', 'administracion'],
        'equipo' => ['fase3', 'administracion'],
        'datos-obra' => ['administracion'],
        'acciones' => ['administracion'],
        'seguimiento' => ['administracion', 'seguimiento'],
        'rfi' => ['fase3', 'cambios', 'campo'],
        'compartir' => ['fase3'],
        'cambios' => ['cambios', 'administracion'],
        'reportes' => ['reportes', 'campo'],
        'bitacora' => ['reportes', 'campo'],
        'ajustes' => ['ajustes', 'personalizacion', 'dependencias-materiales', 'empezar', 'administracion', 'control'],
        'sistema' => ['administracion', 'control'],
        'organizaciones' => ['administracion', 'control'],
        'bandeja' => ['administracion', 'control'],
        'centro-ia' => ['inconsistencias', 'centro-ia', 'personalizacion'],
        'revisiones' => ['inconsistencias', 'revisiones'],
        'seguridad' => ['inconsistencias', 'programador', 'fase3', 'riesgos', 'campo'],
        'inconsistencias' => ['inconsistencias', 'programador'],
        'historial' => ['inconsistencias', 'administracion'],
        'usuarios' => ['personalizacion'],
        'directorio' => ['personalizacion', 'reportes', 'administracion'],
        'plantillas' => ['personalizacion', 'campo'],
        'campos' => ['personalizacion'],
        'especialidades' => ['personalizacion'],
        'calidad' => ['fase3', 'riesgos', 'inconsistencias', 'campo'],
        'minutas' => ['reportes', 'campo'],
        'evidencias' => ['campo'],
        'auth/listar' => ['administracion', 'control'],
        'auth/visitantes' => ['administracion', 'control'],
        'auth/crear' => ['administracion', 'control'],
        'auth/editar' => ['administracion', 'control'],
        'auth/visitante-form' => ['administracion', 'control'],
        'auth/password' => ['administracion', 'control'],
        'materiales/dependencias' => ['dependencias-materiales', 'documentos'],
        'analisis-materiales' => ['dependencias-materiales', 'inconsistencias', 'programador'],
        'archivos' => ['archivero', 'documentos'],
        'visor' => ['visor', 'documentos'],
        'dashboard' => ['dashboard', 'personalizacion', 'inicio'],
        'proyectos' => ['dashboard'],
        'portafolio' => [],
        'msr' => ['personalizacion', 'reportes', 'documentos', 'msr'],

        // Vistas que se apoyan en los estilos compartidos de app-base.css
        'lookahead' => [],
        'manual' => ['curso-admin'],
        'manual/curso' => ['curso-admin'],
        'lastplanner' => [],
        'dependencias' => ['dependencias'],
        'curvas' => ['curvas'],
        'submittals' => ['documentos'],
        'materiales' => ['materiales', 'documentos'],
        'view360' => ['documentos'],
        'ensamblador-documentos' => ['documentos'],
        'normativa' => ['inconsistencias', 'programador', 'documentos'],
        'novedades' => [],
        'buscar' => [],
    ];
    $hojas = array_key_exists($v, $mapa) ? $mapa[$v] : ($mapa[explode('/', $v)[0]] ?? null);
    if ($hojas !== null && !in_array('ventanas', $hojas, true)) $hojas[] = 'ventanas';   // acabado común de ventanas, siempre al final
    return $hojas;
}
