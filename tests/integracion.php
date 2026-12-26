<?php
// Pruebas de integración con una base de datos real (vacía, solo para el test).
// Uso local: DB_HOST=127.0.0.1 DB_PORT=3307 DB_USER=root DB_PASS= DB_NAME=project_ci php tests/integracion.php
// En CI la BD viene de un servicio MySQL efímero; aquí se borra y se recrea desde database/schema.sql.

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../includes/idioma.php';
require __DIR__ . '/../includes/funciones.php';

use Classes\LoginLimite;
use Model\ActiveRecord;
use Model\Usuario;

$fallos = 0;
$ok = function (string $nombre, bool $cond) use (&$fallos) { echo ($cond ? '  ok   ' : '  FALLA ') . $nombre . "\n"; if (!$cond) $fallos++; };
// Sesión desde el principio: funciones como usuario_actual() la piden y en CLI ya habría salida (aviso de headers)
if (session_status() === PHP_SESSION_NONE) @session_start();

// ---------- conexión y esquema ----------
$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = (int)(getenv('DB_PORT') ?: 3306);
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
$name = getenv('DB_NAME') ?: 'project_ci';
$sock = getenv('DB_SOCKET') ?: null;
if ($sock) $host = 'localhost';

$admin = new mysqli($host, $user, $pass, '', $port, $sock);
if ($admin->connect_error) { fwrite(STDERR, "No se pudo conectar a MySQL ({$admin->connect_error})\n"); exit(1); }
echo "Preparando BD '$name' desde database/schema.sql\n";
$admin->query("DROP DATABASE IF EXISTS `$name`");

$schema = file_get_contents(__DIR__ . '/../database/schema.sql');
$schema = str_replace(['CREATE DATABASE IF NOT EXISTS project', 'USE project;'], ["CREATE DATABASE IF NOT EXISTS `$name`", "USE `$name`;"], $schema);
$ok('el esquema completo se aplica sin errores', $admin->multi_query($schema));
$pendientes = true;
while ($pendientes && $admin->more_results()) $pendientes = $admin->next_result();
if ($admin->errno) { echo "  ERROR SQL: {$admin->error}\n"; $fallos++; }

$GLOBALS['db'] = new mysqli($host, $user, $pass, $name, $port, $sock);
$GLOBALS['db']->set_charset('utf8mb4');
ActiveRecord::setDB($GLOBALS['db']);

// ---------- esquema de dependencias de materiales ----------
echo "Dependencias de materiales (esquema)\n";
$ok('tabla material_dependencias', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'material_dependencias'")->fetch_row());
$ok('tabla material_dependencias_cambios', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'material_dependencias_cambios'")->fetch_row());
$ok('columna rol en actividad_materiales', (bool)$GLOBALS['db']->query("SHOW COLUMNS FROM actividad_materiales LIKE 'rol'")->fetch_row());
$ok('columna modo_dependencias_materiales en proyectos', (bool)$GLOBALS['db']->query("SHOW COLUMNS FROM proyectos LIKE 'modo_dependencias_materiales'")->fetch_row());
$ok('tabla curva_materiales', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'curva_materiales'")->fetch_row());
$ok('columna recorrido_automatico en actividades', (bool)$GLOBALS['db']->query("SHOW COLUMNS FROM actividades LIKE 'recorrido_automatico'")->fetch_row());
$ok('columna recorrido_ultimo en proyectos', (bool)$GLOBALS['db']->query("SHOW COLUMNS FROM proyectos LIKE 'recorrido_ultimo'")->fetch_row());
$ok('tabla recorridos_automaticos', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'recorridos_automaticos'")->fetch_row());

// ---------- planes y organizaciones ----------
echo "Planes y organizaciones (esquema)\n";
$ok('tabla planes', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'planes'")->fetch_row());
$ok('tabla organizaciones', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'organizaciones'")->fetch_row());
$ok('tabla organizacion_pagos', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'organizacion_pagos'")->fetch_row());
$ok('columna organizacion_id en usuarios', (bool)$GLOBALS['db']->query("SHOW COLUMNS FROM usuarios LIKE 'organizacion_id'")->fetch_row());
$ok('columna rol_org en usuarios', (bool)$GLOBALS['db']->query("SHOW COLUMNS FROM usuarios LIKE 'rol_org'")->fetch_row());
$ok('columna puede_crear_proyectos en usuarios', (bool)$GLOBALS['db']->query("SHOW COLUMNS FROM usuarios LIKE 'puede_crear_proyectos'")->fetch_row());
$ok('columna organizacion_id en proyectos', (bool)$GLOBALS['db']->query("SHOW COLUMNS FROM proyectos LIKE 'organizacion_id'")->fetch_row());
$ok('columna archivado en proyectos', (bool)$GLOBALS['db']->query("SHOW COLUMNS FROM proyectos LIKE 'archivado'")->fetch_row());
$ok('los 4 planes comerciales están sembrados', (int)$GLOBALS['db']->query("SELECT COUNT(*) FROM planes WHERE clave IN ('obra','pro','constructora','corporativo')")->fetch_row()[0] === 4);

// ---------- plan, estado y topes de la organización ----------
echo "Organización: plan, estado y topes\n";
$orgPrueba = new Model\Organizacion([
    'nombre' => 'Prueba límites',
    'plan_id' => 'pro',
    'estado_plan' => 'trial',
    'trial_hasta' => date('Y-m-d'),
    'plan_inicio' => date('Y-m-d'),
]);
$orgPrueba->id = (int)$orgPrueba->guardar()['id'];
$ok('la organización de prueba se crea', $orgPrueba->id > 0);
$r = $orgPrueba->fijarPlanYLimites('pro', ['obras' => 3, 'usuarios' => 4, 'visitantes' => 2, 'almacenamiento_gb' => 12, 'almacenamiento_por_obra_mb' => 1024]);
$lim = $orgPrueba->limites();
$ok('cambiar plan y topes los aplica', $r['ok'] && (int)$lim['obras'] === 3 && (int)$lim['usuarios'] === 4 && (int)$lim['visitantes'] === 2 && (int)$lim['almacenamiento_gb'] === 12 && (int)$lim['almacenamiento_por_obra_mb'] === 1024);
$r = $orgPrueba->fijarPlanYLimites('pro', ['obras' => '', 'usuarios' => 4, 'visitantes' => '', 'almacenamiento_gb' => '', 'almacenamiento_por_obra_mb' => 6144]);
$lim = $orgPrueba->limites();
$ok('un tope vacío queda sin límite', $r['ok'] && $lim['obras'] === null && $lim['visitantes'] === null && $lim['almacenamiento_gb'] === null && (int)$lim['usuarios'] === 4);
$GLOBALS['db']->query("INSERT INTO usuarios (nombre, email, password, rol, nivel_acceso, confirmado, organizacion_id, rol_org, puede_crear_proyectos) VALUES ('Asiento prueba', 'asiento@prueba.local', 'x', 'visitante', 'editar', 1, {$orgPrueba->id}, 'colaborador', 0)");
$r = $orgPrueba->fijarPlanYLimites('pro', ['obras' => '', 'usuarios' => 0, 'visitantes' => '', 'almacenamiento_gb' => '', 'almacenamiento_por_obra_mb' => 6144]);
$ok('no deja bajar los asientos por debajo de los usuarios actuales', !$r['ok'] && str_contains($r['error'], 'personas con acceso'));
$orgPrueba->plan_fin = date('Y-m-d', strtotime('-60 days'));
$orgPrueba->gracia_hasta = null;
$orgPrueba->estado_plan = 'activo';
$orgPrueba->guardar();
$orgPrueba = Model\Organizacion::find($orgPrueba->id);
$ok('un plan vencido deja la organización en solo lectura', $orgPrueba->soloLectura());
$ok('activar quita las fechas y sale de solo lectura', $orgPrueba->fijarEstado('activo') && !$orgPrueba->soloLectura() && $orgPrueba->plan_fin === null && $orgPrueba->gracia_hasta === null);
$GLOBALS['db']->query("DELETE FROM usuarios WHERE email = 'asiento@prueba.local'");
$GLOBALS['db']->query('DELETE FROM organizaciones WHERE id = ' . (int)$orgPrueba->id);

// ---------- seed del administrador ----------
echo "Seed del administrador\n";
$u = Usuario::where('email', 'admin@po.local');
$ok('existe el admin del seed', $u !== null && $u->rol === 'admin' && (int)$u->confirmado === 1);
$ok('el password del seed es «admin123»', $u !== null && $u->comprobarPassword('admin123'));
$ok('un password distinto falla', $u !== null && !$u->comprobarPassword('otra-cosa'));

// ---------- login_intentos / LoginLimite ----------
echo "Límite de intentos de acceso\n";
$ok('la tabla login_intentos existe', LoginLimite::disponible());
$ip = '203.0.113.10';
$email = 'admin@po.local';
$ok('al inicio no hay espera', LoginLimite::espera($ip, $email) === 0);
for ($i = 0; $i < LoginLimite::MAX_INTENTOS - 1; $i++) LoginLimite::fallo($ip, $email);
$ok('con ' . (LoginLimite::MAX_INTENTOS - 1) . ' fallos aún no hay bloqueo', LoginLimite::espera($ip, $email) === 0);
LoginLimite::fallo($ip, $email);
$espera = LoginLimite::espera($ip, $email);
$ok('al llegar al máximo hay bloqueo (≈ ' . LoginLimite::BLOQUEO . ' s)', $espera > 0 && $espera <= LoginLimite::BLOQUEO);
$fila = $GLOBALS['db']->query("SELECT intentos FROM login_intentos WHERE ip = '$ip' AND email = '$email'")->fetch_assoc();
$ok('el contador registra todos los fallos', (int)$fila['intentos'] === LoginLimite::MAX_INTENTOS);
$ok('otro correo desde la misma IP no está bloqueado', LoginLimite::espera($ip, 'otro@correo.mx') === 0);
$ok('otra IP con el mismo correo no está bloqueada', LoginLimite::espera('203.0.113.11', $email) === 0);
LoginLimite::exito($ip, $email);
$ok('el acceso correcto limpia el bloqueo', LoginLimite::espera($ip, $email) === 0);

$GLOBALS['db']->query("INSERT INTO login_intentos (ip, email, intentos, ultimo, bloqueado_hasta) VALUES ('198.51.100.9', 'viejo@x.mx', 3, " . (time() - 90000) . ', 0)');
LoginLimite::limpiar();
$ok('limpiar() borra registros de más de un día', $GLOBALS['db']->query("SELECT COUNT(*) n FROM login_intentos WHERE email = 'viejo@x.mx'")->fetch_assoc()['n'] == 0);

// ---------- jornada por defecto y calendario ----------
echo "Modelo básico\n";
$proy = new Model\Proyecto(['codigo' => 'CI-1', 'nombre' => 'Prueba CI', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id]);
$r = $proy->guardar();
$ok('crear proyecto', (bool)$r['resultado']);
$proy->id = $r['id'];
$proy->inicializarJornadaDefault();
$jornada = Model\CalendarioJornada::whereAll('proyecto_id', $proy->id);
$ok('la jornada por defecto crea 7 días', count($jornada) === 7);
$cal = new Classes\Calendario((int)$proy->id);
// 2026-11-02 es lunes; 5 días hábiles (L-V=1) terminan el viernes 6
$ok('calcularFechaFin: 5 días hábiles desde el lunes terminan el viernes', $cal->calcularFechaFin('2026-11-02', 5) === '2026-11-06');
// Con medio sábado: 5.5 días no son enteros, pero 6 días pasan de L-V al lunes siguiente
$ok('calcularFechaFin: con sábado medio, 6 días caen al lunes siguiente', $cal->calcularFechaFin('2026-11-02', 6) === '2026-11-09');
$ok('un festivo se salta', (function () use ($proy) {
    (new Model\CalendarioFestivo(['proyecto_id' => $proy->id, 'fecha' => '2026-11-03', 'descripcion' => 'test']))->guardar();
    $cal2 = new Classes\Calendario((int)$proy->id);
    // 2 días hábiles: lunes 2 (queda 1) + martes es festivo → miércoles 4
    return $cal2->calcularFechaFin('2026-11-02', 2) === '2026-11-04';
})());


// ---------- Comparador de documentos: guardar, abrir, duplicar y borrar ----------
echo "Comparador de documentos\n";
$ok('la tabla comparador_guardados existe', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'comparador_guardados'")->fetch_row());
$_SESSION['id'] = (int)$u->id; $_SESSION['rol'] = 'admin'; $_SESSION['nombre'] = 'Admin CI';

// ---------- Campos personalizados: diseños guardados, reparación y valores ----------
echo "Campos personalizados: diseños y valores\n";
$pidCp = (int)$proy->id;
// Un diseño explícito (con nombre propio) para que no se trate como el clásico.
\Classes\ListaDiseno::guardar($pidCp, 'reportes', [
    ['k' => 'fecha', 'n' => 'Día'], ['k' => 'actividades', 'n' => ''], ['k' => 'acciones', 'n' => ''],
]);
[$okCp, $msgCp] = \Classes\CamposPersonalizados::guardar($pidCp, 0, 'reporte', 'Cuadrilla', 'texto', '');
$camposReporte = \Classes\CamposPersonalizados::deProyecto($pidCp, 'reporte', true);
$idCampoReporte = (int)array_key_first($camposReporte);
$colsReporte = array_column(\Classes\ListaDiseno::columnas($pidCp, 'reportes'), 'k');
$ok('el campo nuevo entra al diseño guardado de Reporte diario', $okCp && $idCampoReporte > 0 && in_array('cp_' . $idCampoReporte, $colsReporte, true));

$GLOBALS['db']->query("UPDATE proyectos SET programa_columnas_json = '[{\"k\":\"nombre\",\"n\":\"Tarea\"},{\"k\":\"acciones\",\"n\":\"\"}]' WHERE id = $pidCp");
\Classes\CamposPersonalizados::guardar($pidCp, 0, 'actividad', 'Zona', 'texto', '');
$camposActividad = \Classes\CamposPersonalizados::deProyecto($pidCp, 'actividad', true);
$idCampoActividad = (int)array_key_first($camposActividad);
$proyCp = Model\Proyecto::find($pidCp);
$colsPrograma = array_column(\Classes\ProgramaColumnas::columnas($proyCp), 'k');
$ok('el campo nuevo entra al diseño guardado del Programa', $idCampoActividad > 0 && in_array('cp_' . $idCampoActividad, $colsPrograma, true));

\Classes\ListaDiseno::guardar($pidCp, 'reportes', [
    ['k' => 'fecha', 'n' => 'Día'], ['k' => 'actividades', 'n' => ''], ['k' => 'acciones', 'n' => ''],
]);
$reparado = \Classes\CamposPersonalizados::sincronizarDisenos($pidCp);
$colsReparadas = array_column(\Classes\ListaDiseno::columnas($pidCp, 'reportes'), 'k');
$ok('el reparador vuelve a poner el campo en el diseño', $reparado['listas'] >= 1 && in_array('cp_' . $idCampoReporte, $colsReparadas, true));

// Lookahead: columnas alrededor de la rejilla fija, campos personalizados y auto-alta en diseños guardados
$cpActKey = 'cp_' . $idCampoActividad;
\Classes\ListaDiseno::guardar($pidCp, 'lookahead', [
    ['k' => 'actividad', 'n' => 'Tarea'], ['k' => 'id', 'n' => ''], ['k' => $cpActKey, 'n' => ''],
    ['k' => 'id', 'n' => 'repetida'], ['k' => '__rejilla', 'n' => ''],
    ['k' => 'limitaciones', 'n' => ''], ['k' => 'comp', 'n' => ''], ['k' => 'pta', 'n' => ''],
]);
$partesLa = \Classes\ListaDiseno::lookaheadPartes($pidCp);
$ordenLa = array_map(fn($b) => $b['tipo'] === 'columna' ? $b['col']['k'] : ($b['tipo'] === 'rejilla' ? '__rejilla' : 'limitaciones'), $partesLa['bloques']);
$colsLa = array_column($partesLa['cols'], 'k');
$ok('el diseño del Lookahead respeta el orden de columnas y la posición de la rejilla',
    $ordenLa === ['actividad', 'id', $cpActKey, '__rejilla', 'limitaciones']
    && $partesLa['comp'] !== null && $partesLa['pta'] !== null
    && array_column($partesLa['cols'], 'k') === ['actividad', 'id', 'cp_' . $idCampoActividad, '__rejilla', 'limitaciones', 'comp', 'pta']);
$ok('una columna dada de alta tras guardar el diseño entra antes de la rejilla', (function () use ($pidCp) {
    [$okC] = \Classes\CamposPersonalizados::guardar($pidCp, 0, 'actividad', 'Frente CI', 'texto', '');
    $campos = \Classes\CamposPersonalizados::deProyecto($pidCp, 'actividad', true);
    $id = 0;
    foreach ($campos as $c) if ($c['nombre'] === 'Frente CI') $id = (int)$c['id'];
    $cols = array_column(\Classes\ListaDiseno::columnas($pidCp, 'lookahead'), 'k');
    $iCampo = array_search('cp_' . $id, $cols, true);
    $iRej = array_search('__rejilla', $cols, true);
    return $okC && $id > 0 && $iCampo !== false && $iRej !== false && $iCampo < $iRej;
})());
\Classes\ListaDiseno::guardar($pidCp, 'lookahead', [
    ['k' => 'id', 'n' => ''], ['k' => 'actividad', 'n' => ''], ['k' => 'limitaciones', 'n' => ''],
]);
$partesViejo = \Classes\ListaDiseno::lookaheadPartes($pidCp);
$ordenViejo = array_map(fn($b) => $b['tipo'] === 'columna' ? $b['col']['k'] : ($b['tipo'] === 'rejilla' ? '__rejilla' : 'limitaciones'), $partesViejo['bloques']);
$ok('un diseño viejo sin rejilla la recibe tras Actividad', $ordenViejo === ['id', 'actividad', '__rejilla', 'limitaciones']);

$GLOBALS['db']->query("INSERT INTO reportes_diarios (proyecto_id, fecha, area) VALUES ($pidCp, '2026-11-02', 'Prueba de campos')");
$reporteCp = (int)$GLOBALS['db']->insert_id;
[$okValor] = \Classes\CamposPersonalizados::guardarValor($pidCp, $idCampoReporte, $reporteCp, 'Estructura');
$valoresReporte = \Classes\CamposPersonalizados::valoresDe($pidCp, 'reporte', $reporteCp);
$ok('el valor del campo se guarda y se lee en el parte', $okValor && ($valoresReporte[$idCampoReporte] ?? null) === 'Estructura');

$dirArch = Model\Archivo::carpetaCreada((int)$proy->id);
$img = imagecreatetruecolor(20, 20); imagepng($img, $dirArch . '/cmp-ci.png'); imagedestroy($img);
$arch = new Model\Archivo(['proyecto_id' => (int)$proy->id, 'fecha' => '2026-11-02', 'nombre' => 'Plano CI', 'archivo_original' => 'cmp-ci.png', 'archivo_guardado' => 'cmp-ci.png', 'tamano' => (int)filesize($dirArch . '/cmp-ci.png')]);
$ra = $arch->guardar(); $arch->id = (int)($ra['id'] ?? 0);
$postCmp = [
    'nombre' => 'Comparación CI',
    'a_json' => json_encode(['tipo' => 'archivo', 'id' => (int)$arch->id, 'nombre' => 'Plano CI', 'ext' => 'png', 'pagina' => 1]),
    'b_json' => json_encode(['tipo' => 'archivo', 'id' => (int)$arch->id, 'nombre' => 'Plano CI', 'ext' => 'png', 'pagina' => 1]),
    'vista' => json_encode(['x' => 0, 'y' => 0, 'k' => 1]), 'ajuste' => json_encode(['x' => 0, 'y' => 0, 's' => 1, 'rot' => 0]),
    'modo' => json_encode(['modo' => 'slider', 'pos' => .5, 'dir' => 'v', 'fade' => 50]),
    'anotaciones' => json_encode(['ancho' => 20, 'alto' => 20, 'shapes' => [['tipo' => 'globo', 'x' => 5, 'y' => 5, 'ax' => 2, 'ay' => 2, 'texto' => 'Revisar', 'numero' => 1]]]),
];
[$okG, $msgG, $idG] = Classes\Comparador::guardar($proy, $postCmp);
$ok('guardar una comparación con archivos del proyecto', $okG && $idG > 0 && Classes\Comparador::obtener((int)$proy->id, $idG) !== null);
$ok('la comparación guarda sus anotaciones y aparece en la lista', count(Classes\Comparador::listar((int)$proy->id)) === 1 && Classes\Comparador::obtener((int)$proy->id, $idG)->tarjeta()['anotaciones'] === 1);
$ok('una anotación inválida no se acepta', Classes\Comparador::anotaciones(json_encode(['shapes' => [['tipo' => 'no-existe']]]))['shapes'] === []);
$anCmp = Classes\Comparador::anotaciones(json_encode(['ancho' => 200, 'alto' => 100, 'escala' => 0.01, 'unidad' => 'm', 'tamanos' => [1 => [200, 100]], 'shapes' => [
    ['tipo' => 'medir', 'x1' => 1, 'y1' => 2, 'x2' => 30, 'y2' => 2, 'autor' => 'Ana', 'creado' => '2026-11-01T10:00:00Z', 'estado' => 'resuelta', 'notas' => [['texto' => 'Confirmado', 'autor' => 'Luis', 'fecha' => '2026-11-01']]],
    ['tipo' => 'area', 'x' => 1, 'y' => 1, 'w' => 20, 'h' => 10],
]]));
$ok('las medidas, áreas, notas y tamaños por página se guardan', $anCmp['escala'] === 0.01 && $anCmp['tamanos'][1] === [200, 100] && $anCmp['shapes'][0]['estado'] === 'resuelta' && $anCmp['shapes'][0]['notas'][0]['texto'] === 'Confirmado' && $anCmp['shapes'][1]['tipo'] === 'area');
$postCmp2 = $postCmp; $postCmp2['id'] = $idG;
$postCmp2['anotaciones'] = json_encode(['ancho' => 20, 'alto' => 20, 'shapes' => [['tipo' => 'globo', 'x' => 5, 'y' => 5, 'ax' => 2, 'ay' => 2, 'texto' => 'Segunda revisión', 'numero' => 1]]]);
[$okV] = Classes\Comparador::guardar($proy, $postCmp2);
$versionesCmp = Classes\Comparador::versiones((int)$proy->id, $idG);
$ok('al actualizar se guarda la versión anterior', $okV && count($versionesCmp) === 1 && $versionesCmp[0]['anotaciones'] === 1);
$restCmp = $versionesCmp ? Classes\Comparador::restaurarVersion((int)$proy->id, $idG, (int)$versionesCmp[0]['id']) : null;
$ok('restaurar una versión devuelve sus anotaciones', $restCmp && count($restCmp['anotaciones']['shapes']) === 1);
$tokCmp = Classes\Comparador::token((int)$proy->id, $idG);
$pubCmp = $tokCmp ? Classes\Comparador::publicoPorToken($tokCmp) : null;
$fpubCmp = $pubCmp ? Classes\Comparador::fuentePublica($pubCmp, 'a') : null;
$ok('el enlace público entrega la comparación sin sesión', strlen((string)$tokCmp) === 48 && $pubCmp && (int)$pubCmp->id === $idG && $fpubCmp && !empty($fpubCmp['ruta']));
$ok('revocar el enlace lo desactiva', Classes\Comparador::revocarToken((int)$proy->id, $idG) && Classes\Comparador::publicoPorToken((string)$tokCmp) === null);
$fuenteCmp = Classes\Comparador::fuenteDeProyecto((int)$proy->id, 'archivo', (int)$arch->id);
$ok('una fuente del proyecto se entrega para comparar', $fuenteCmp && !empty($fuenteCmp['ruta']) && $fuenteCmp['ext'] === 'png');
$ok('una fuente de otro proyecto se rechaza', Classes\Comparador::fuenteDeProyecto((int)$proy->id + 999999, 'archivo', (int)$arch->id) === null && Classes\Comparador::fuenteDeProyecto((int)$proy->id, 'vplan', 999999) === null);
$ok('el catálogo de fuentes incluye el Archivo del proyecto', count(array_filter(Classes\Comparador::fuentes((int)$proy->id), fn($g) => $g['grupo'] === 'Archivo del proyecto')) === 1);
$dupG = Classes\Comparador::duplicar($proy, Classes\Comparador::obtener((int)$proy->id, $idG));
$ok('duplicar una comparación crea otra', $dupG > 0 && $dupG !== $idG && count(Classes\Comparador::listar((int)$proy->id)) === 2);
$ok('eliminar borra la comparación', Classes\Comparador::eliminar((int)$proy->id, $idG) && Classes\Comparador::eliminar((int)$proy->id, $dupG) && count(Classes\Comparador::listar((int)$proy->id)) === 0);
// ---------- Materiales: atributos, perfil de búsqueda y símbolos automáticos ----------
echo "Materiales: atributos, perfil de búsqueda y símbolos\n";
$ok('la tabla material_atributos existe', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'material_atributos'")->fetch_row());
$imgMat = bin2hex(random_bytes(16)) . '.png';
if (!is_dir(Classes\Imagenes::CARPETA)) @mkdir(Classes\Imagenes::CARPETA, 0775, true);
$im = imagecreatetruecolor(40, 30); imagefill($im, 0, 0, imagecolorallocate($im, 20, 90, 160)); imagepng($im, Classes\Imagenes::CARPETA . '/' . $imgMat); imagedestroy($im);
$matPrueba = new Model\Material([
    'proyecto_id' => (int)$proy->id, 'referencia' => '26 05 19', 'nombre_base' => 'Cable THW-90',
    'marca' => 'Condumex', 'modelo' => 'THW-90', 'valor_extra' => 'Calibre 12 AWG 600 V 90 C',
    'nombre' => 'Cable THW-90 Condumex', 'especialidad' => 'Eléctrico', 'certificado_calidad' => 'NOM-063-SCFI',
    'imagen' => $imgMat, 'compra' => 'pendiente',
]);
$rMat = $matPrueba->guardar();
$matPrueba->id = (int)($rMat['id'] ?? 0);
$ok('un material con imagen se guarda', $matPrueba->id > 0);
$atr = new Model\MaterialAtributo(['proyecto_id' => (int)$proy->id, 'material_id' => (int)$matPrueba->id, 'tipo' => 'certificacion', 'codigo' => 'NOM-063-SCFI', 'titulo' => 'Certificado de conformidad', 'emisor' => 'NOM']);
$rAtr = $atr->guardar();
$ok('se guarda una norma/certificación del material', is_array($rAtr) && !empty($rAtr['resultado']));
$entMat = Classes\Normativa::entidad((int)$proy->id, 'material', (int)$matPrueba->id);
$ok('el perfil de búsqueda incluye marca, modelo y certificado', $entMat && stripos($entMat['texto'], 'condumex') !== false && stripos($entMat['texto'], 'thw-90') !== false && stripos($entMat['texto'], 'nom-063-scfi') !== false);
$ok('la pasada exacta conserva el código de la norma', in_array('nom-063-scfi', Classes\Normativa::codigosDe((string)$entMat['texto']), true));
$GLOBALS['db']->query("INSERT INTO normativa_documentos (proyecto_id, titulo, tipo, codigo, idioma, archivo, tamano, paginas, fragmentos) VALUES ({$proy->id}, 'Norma de prueba', 'norma', 'NOM-063-SCFI', 'es', 'prueba.pdf', 1, 1, 1)");
$docId = (int)$GLOBALS['db']->insert_id;
$GLOBALS['db']->query("INSERT INTO normativa_fragmentos (documento_id, proyecto_id, pagina, clausula, titulo, texto, idioma) VALUES ($docId, {$proy->id}, 1, '5.1', 'Conductores', 'El cable debe cumplir la norma NOM-063-SCFI y la temperatura de 90 C.', 'es')");
$candsMat = Classes\Normativa::candidatos((int)$proy->id, 'material', (int)$matPrueba->id, 6);
$ok('la pasada exacta encuentra la cláusula que menciona la norma del material', count(array_filter($candsMat, fn($c) => str_contains((string)$c['texto'], 'NOM-063-SCFI'))) === 1);
$sims = Model\Simbolo::deMateriales((int)$proy->id);
$ok('el material con imagen aparece como símbolo automático', count($sims) === 1 && $sims[0]['material_id'] === (int)$matPrueba->id && $sims[0]['categoria'] === 'Eléctrico');
$ok('el selector del editor incluye el símbolo del material', count(array_filter(Model\Simbolo::paraEditor((int)$proy->id), fn($s) => ($s['origen'] ?? '') === 'material')) === 1);
$matCurva2 = new Model\Material(['proyecto_id' => (int)$proy->id, 'nombre' => 'Material curva 2', 'referencia' => 'MC-2']);
$rMat2 = $matCurva2->guardar(); $matCurva2->id = (int)($rMat2['id'] ?? 0);
$curvaCi = new Model\Curva(['proyecto_id' => (int)$proy->id, 'nombre' => 'Curva CI', 'cantidad' => 100, 'unidad' => 'm', 'tipo_curva' => 'lineal', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31']);
$rcCurva = $curvaCi->guardar(); $curvaCi->id = (int)($rcCurva['id'] ?? 0);
$curvaCi->guardarMateriales((int)$proy->id, [(int)$matPrueba->id, (int)$matCurva2->id, (int)$matPrueba->id, 999999]);
$curvaCargada = Model\Curva::find($curvaCi->id);
$ok('una curva guarda varios materiales del proyecto', $curvaCargada && count($curvaCargada->materiales()) === 2 && (int)$curvaCargada->material_id === (int)$matPrueba->id);
$ok('una curva guarda su estilo de gráfica y las gráficas del proyecto también',
    $curvaCargada && $curvaCargada->estilo_grafica === 'clasico'
    && Classes\CurvasEstilo::guardarCurva((int)$curvaCi->id, 'ejecutivo')
    && Model\Curva::find($curvaCi->id)->estilo_grafica === 'ejecutivo'
    && Classes\CurvasEstilo::guardarProyecto((int)$proy->id, 'curva_s_estilo', 'tecnico')
    && Model\Proyecto::find((int)$proy->id)->curva_s_estilo === 'tecnico');
$listaCurvas = Model\Curva::deProyecto((int)$proy->id);
$ok('la lista de curvas carga los materiales de cada curva', count($listaCurvas) === 1 && count($listaCurvas[0]->materiales) === 2);
$curvaCi->guardarMateriales((int)$proy->id, [(int)$matCurva2->id]);
$matsCurva = Model\Curva::find($curvaCi->id)->materiales();
$ok('editar la curva reemplaza sus materiales', count($matsCurva) === 1 && (int)$matsCurva[0]->id === (int)$matCurva2->id);
$matCurva2->eliminar();
$ok('al eliminar un material se quita el vínculo de la curva', count(Model\Curva::find($curvaCi->id)->materiales()) === 0);
$matPrueba->eliminar();
@unlink(Classes\Imagenes::CARPETA . '/' . $imgMat);
$ok('al eliminar el material desaparece de los símbolos', count(Model\Simbolo::deMateriales((int)$proy->id)) === 0);

// ---------- Anotador: documento, medidas, versiones y firma ----------
echo "Anotador de planos\n";
$ok('las tablas del Anotador existen', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'anotador_documentos'")->fetch_row() && (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'anotador_firmas_aplicadas'")->fetch_row());
$sig = str_repeat('a', 32) . '.png';
if (!is_dir(Classes\Anotador::CARPETA)) @mkdir(Classes\Anotador::CARPETA, 0775, true);
$im = imagecreatetruecolor(60, 24); imagepng($im, Classes\Anotador::CARPETA . '/' . $sig); imagedestroy($im);
$postAnt = [
    'nombre' => 'Anotador CI', 'fuente_tipo' => 'archivo', 'fuente_id' => (int)$arch->id, 'paginas' => 1,
    'config' => json_encode(['escalas' => [1 => 0.002], 'unidad' => 'm']),
    'anotaciones' => json_encode(['version' => 2, 'ancho' => 20, 'alto' => 20, 'escalas' => [1 => 0.002], 'shapes' => [
        ['tipo' => 'poligono', 'pts' => [[0, 0], [10, 0], [10, 10]], 'pagina' => 1],
        ['tipo' => 'volumen', 'pts' => [[0, 0], [10, 0], [10, 10]], 'profundidad' => 0.3, 'pagina' => 1],
        ['tipo' => 'firma', 'x' => 2, 'y' => 2, 'w' => 8, 'h' => 3, 'imagen' => $sig, 'nombre' => 'Ana', 'pagina' => 1],
    ]]),
];
$rAnt = Classes\Anotador::guardar($proy, $postAnt);
$ok('guardar un documento del Anotador', !empty($rAnt['ok']) && (int)$rAnt['id'] > 0);
$idAnt = (int)($rAnt['id'] ?? 0);
$dAnt = Classes\Anotador::obtener((int)$proy->id, $idAnt);
$ok('el documento conserva sus formas y su escala por página', $dAnt && count($dAnt->anotaciones()['shapes']) === 3 && $dAnt->config()['escalas'][1] === 0.002);
$ok('la fuente del proyecto se puede entregar', $dAnt && (Classes\Anotador::fuenteDocumento($dAnt)['ext'] ?? '') === 'png');
$ok('el documento aparece en la lista y cuenta para el almacenamiento', count(Classes\Anotador::listar((int)$proy->id)) === 1 && Classes\Anotador::bytes((int)$proy->id) > 0);
$postAnt2 = $postAnt; $postAnt2['id'] = $idAnt; $postAnt2['nombre'] = 'Anotador CI 2';
$rAnt2 = Classes\Anotador::guardar($proy, $postAnt2);
$versionesAnt = Classes\Anotador::versiones((int)$proy->id, $idAnt);
$ok('al actualizar se guarda la versión anterior', !empty($rAnt2['ok']) && count($versionesAnt) === 1 && $versionesAnt[0]['formas'] === 3);
$restAnt = $versionesAnt ? Classes\Anotador::restaurarVersion((int)$proy->id, $idAnt, (int)$versionesAnt[0]['id']) : null;
$ok('restaurar la versión devuelve las formas', $restAnt && count(Classes\Anotador::obtener((int)$proy->id, $idAnt)->anotaciones()['shapes']) === 3);
$dAnt = Classes\Anotador::obtener((int)$proy->id, $idAnt);
$finAnt = Classes\Anotador::finalizar($proy, $dAnt, 'Residente');
$ok('finalizar la firma bloquea el documento y registra la huella', !empty($finAnt['ok']) && strlen((string)$finAnt['hash']) === 64 && $dAnt->finalizado());
$ok('la firma aplicada queda registrada', (int)$GLOBALS['db']->query("SELECT COUNT(*) c FROM anotador_firmas_aplicadas WHERE documento_id = $idAnt")->fetch_assoc()['c'] === 1);
$ok('un documento firmado no se puede volver a guardar', empty(Classes\Anotador::guardar($proy, $postAnt2)['ok']));
$ok('el administrador puede reabrir el documento', Classes\Anotador::reabrir($proy, $dAnt) && !$dAnt->finalizado());
$dupAnt = $dAnt ? Classes\Anotador::duplicar($proy, $dAnt) : null;
$ok('duplicar no hereda el bloqueo de firma', $dupAnt && $dupAnt !== $idAnt && !Classes\Anotador::obtener((int)$proy->id, (int)$dupAnt)->finalizado());
$ok('eliminar quita el documento', Classes\Anotador::eliminar((int)$proy->id, $idAnt) && Classes\Anotador::eliminar((int)$proy->id, (int)$dupAnt) && count(Classes\Anotador::listar((int)$proy->id)) === 0);
$postCapas = [
    'nombre' => 'Anotador capas CI', 'fuente_tipo' => 'archivo', 'fuente_id' => (int)$arch->id, 'paginas' => 1,
    'config' => json_encode(['escalas' => [], 'unidad' => 'm', 'capas' => [
        ['id' => 'c1', 'nombre' => 'Base', 'visible' => true, 'bloqueada' => false, 'opacidad' => 100],
        ['id' => 'c2', 'nombre' => 'Marcas', 'visible' => false, 'bloqueada' => true, 'opacidad' => 45],
    ]]),
    'anotaciones' => json_encode(['version' => 2, 'ancho' => 20, 'alto' => 20, 'shapes' => [
        ['tipo' => 'polilinea', 'pts' => [[0, 0], [20, 10], [40, 0]], 'capa' => 'c2', 'estilo' => 'punteada', 'opacidad' => .6, 'pagina' => 1],
        ['tipo' => 'simbolo', 'x' => 1, 'y' => 1, 'w' => 8, 'h' => 8, 'imagen' => $sig, 'simbolo_id' => 3, 'nombre' => 'Cámara', 'capa' => 'c1', 'pagina' => 1],
    ]]),
];
$rCapas = Classes\Anotador::guardar($proy, $postCapas);
$idCapas = (int)($rCapas['id'] ?? 0);
$dCapas = Classes\Anotador::obtener((int)$proy->id, $idCapas);
$ok('el Anotador guarda capas, polilíneas y símbolos', !empty($rCapas['ok']) && $dCapas && count($dCapas->config()['capas']) === 2 && $dCapas->config()['capas'][1]['visible'] === false && count($dCapas->anotaciones()['shapes']) === 2 && $dCapas->anotaciones()['shapes'][0]['estilo'] === 'punteada' && $dCapas->anotaciones()['shapes'][1]['simbolo_id'] === 3);
if ($idCapas) Classes\Anotador::eliminar((int)$proy->id, $idCapas);
@unlink(Classes\Anotador::CARPETA . '/' . $sig);

@unlink($dirArch . '/cmp-ci.png');
$GLOBALS['db']->query("DELETE FROM archivos WHERE id = " . (int)$arch->id);

// ---------- Telegram: vinculación, avance y fotos por chat, avisos y clima automático ----------
echo "Telegram y clima automático\n";
putenv('TELEGRAM_BOT_TOKEN=123456:TOKEN-DE-PRUEBA'); $_ENV['TELEGRAM_BOT_TOKEN'] = '123456:TOKEN-DE-PRUEBA';
putenv('TELEGRAM_BOT_USERNAME=pw_prueba_bot'); $_ENV['TELEGRAM_BOT_USERNAME'] = 'pw_prueba_bot';
use Classes\Telegram;
use Classes\TelegramBot;
use Classes\ClimaAuto;
use Classes\Clima;
$db = $GLOBALS['db'];
$enviados = [];
$jpg = (function () { $im = imagecreatetruecolor(40, 30); ob_start(); imagejpeg($im); return ob_get_clean(); })();
Telegram::$http = function (string $m, array $p) use (&$enviados, $jpg) {
    if ($m === 'sendMessage') { $enviados[] = $p; return ['ok' => true]; }
    if ($m === 'getFile') return ['ok' => true, 'result' => ['file_path' => 'photos/' . $p['file_id'] . '.jpg', 'file_size' => strlen($jpg)]];
    if ($m === '__descargar') return ['bytes' => $jpg];
    return ['ok' => true, 'result' => []];
};
$ultimo = function () use (&$enviados) { $x = end($enviados); return $x ? $x['text'] : ''; };
$teclas = function () use (&$enviados) { $x = end($enviados); return array_merge(...($x['reply_markup']['inline_keyboard'] ?? [])); };
$upd = 0;
$msg = function (int $chat, string $texto, string $tipo = 'private', array $extra = []) use (&$upd) {
    return ['update_id' => ++$upd, 'message' => ['chat' => ['id' => $chat, 'type' => $tipo, 'title' => 'Grupo obra'], 'from' => ['first_name' => 'Prueba'], 'text' => $texto] + $extra];
};
$cb = function (int $chat, string $data) use (&$upd) { return ['update_id' => ++$upd, 'callback_query' => ['id' => 'q' . $upd, 'data' => $data, 'message' => ['chat' => ['id' => $chat, 'type' => 'private']]]]; };

$hoy = date('Y-m-d');
$db->query("INSERT INTO partidas (proyecto_id, codigo, nombre) VALUES ({$proy->id}, 'P1', 'Estructura')");
$parId = $db->insert_id;
$db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin) VALUES ($parId, '1.1', 'Colado de losa exterior', '" . date('Y-m-d', strtotime('-1 day')) . "', 6, '" . date('Y-m-d', strtotime('+5 days')) . "')");
$actId = $db->insert_id;
$db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin) VALUES ($parId, '1.2', 'Muros interiores', '$hoy', 3, '" . date('Y-m-d', strtotime('+2 days')) . "')");
$act2 = $db->insert_id;

$ok('el secreto del webhook se deriva del token (48 caracteres)', strlen(Telegram::secretoWebhook()) === 48 && Telegram::secretoWebhook() !== hash('sha256', 'x'));

// token en la base (cifrado): se guarda y se quita desde la interfaz, sin tocar el entorno ni el clúster
$mockBase = Telegram::$http;
$nuevoTok = '987654321:AAFDEMOGUARDADO_0123456789abcdefghijklmnop';
Telegram::$http = fn(string $m, array $p) => $m === 'getMe'
    ? ['ok' => true, 'result' => ['username' => 'projectweb_prueba_bot', 'first_name' => 'ProjectWeb']]
    : ['ok' => true, 'result' => []];
[$okTok, $msgTok] = Telegram::guardarToken($nuevoTok, 'Admin de pruebas');
Telegram::$http = $mockBase;
$ok('el token pasa la comprobación con getMe y queda activo', $okTok && Telegram::token() === $nuevoTok);
$ok('lo que se guarda en la tabla no es el token en claro', (string)$db->query('SELECT token_cifrado c FROM telegram_config WHERE id = 1')->fetch_assoc()['c'] !== $nuevoTok);
$cfgTok = Telegram::configGuardada();
$ok('en la pantalla solo se ven la máscara y el @del bot', $cfgTok['guardado'] && $cfgTok['origen'] === 'base' && $cfgTok['username'] === 'projectweb_prueba_bot'
    && str_contains($cfgTok['mascara'], 'mnop') && !str_contains($cfgTok['mascara'], 'DEMO') && $cfgTok['actualizado_por'] === 'Admin de pruebas');
$secConToken = Telegram::secretoWebhook();   // derivado del token que está en la base
$ok('un token con formato raro no se guarda', Telegram::guardarToken('no-es-token', 'x')[0] === false && Telegram::token() === $nuevoTok);
$ok('al quitarlo vuelve el token del entorno', Telegram::borrarToken() && Telegram::token() === '123456:TOKEN-DE-PRUEBA' && Telegram::configGuardada()['origen'] === 'entorno');
$ok('el secreto del webhook cambia con el token (hay que re-registrarlo)', $secConToken !== Telegram::secretoWebhook() && strlen($secConToken) === 48);
$ok('el comando se separa de su texto y del @bot', TelegramBot::comando('/Avance@pw_bot muro 3') === ['avance', 'muro 3'] && TelegramBot::comando('hola') === null);

// persona sin vincular
TelegramBot::procesar($msg(900, '/avance'));
$ok('un chat sin vincular recibe instrucciones y no hace nada', str_contains($ultimo(), 'Conectar mi Telegram'));

// vincular con código
$codigo = Telegram::crearCodigo((int)$u->id, 'usuario');
$ok('el enlace usa el bot y el código', Telegram::enlace($codigo, 'usuario') === "https://t.me/pw_prueba_bot?start=$codigo" && str_contains(Telegram::enlace($codigo, 'grupo'), '?startgroup='));
TelegramBot::procesar($msg(1001, "/start $codigo"));
$v = Telegram::vinculoDeUsuario((int)$u->id);
$ok('/start con código vincula el chat con la persona', $v && (int)$v['chat_id'] === 1001);
$ok('el código es de un solo uso', Telegram::codigo($codigo) === null);
TelegramBot::procesar($msg(1002, "/start $codigo"));
$ok('un código gastado no vincula otro chat', Telegram::vinculoDeChat(1002) === null && str_contains($ultimo(), 'ya no sirve'));

// avance con botones
TelegramBot::procesar($msg(1001, '/avance'));
$ok('/avance lista las actividades de hoy como botones', in_array("a:$actId", array_column($teclas(), 'callback_data'), true) && in_array("a:$act2", array_column($teclas(), 'callback_data'), true));
TelegramBot::procesar($cb(1001, "a:$actId"));
$ok('elegir la actividad ofrece los porcentajes', in_array("p:$actId:50", array_column($teclas(), 'callback_data'), true));
TelegramBot::procesar($msg(1001, '60'));
$a = Model\Actividad::find($actId);
$ok('escribir el número aplica el avance y el estatus', (int)$a->progreso === 60 && $a->status === 'en_proceso');
TelegramBot::procesar($msg(1001, '150'));
$ok('un porcentaje mayor a 100 se rechaza', (int)Model\Actividad::find($actId)->progreso === 60 && str_contains($ultimo(), '0 a 100'));
TelegramBot::procesar($cb(1001, "p:$actId:100"));
$a = Model\Actividad::find($actId);
$ok('el botón 100 % deja la actividad completada', (int)$a->progreso === 100 && $a->status === 'completada');
$fila = $db->query("SELECT progreso FROM actividad_avance WHERE actividad_id = $actId AND fecha = CURDATE()")->fetch_assoc();
$ok('queda el avance del día para la Curva S', $fila && (int)$fila['progreso'] === 100);

// repetición de Telegram (mismo update_id)
$antes = count($enviados);
$repetido = $cb(1001, "p:$act2:25");
TelegramBot::procesar($repetido); TelegramBot::procesar($repetido);
$ok('un update repetido se atiende una sola vez', count($enviados) === $antes + 1 && (int)Model\Actividad::find($act2)->progreso === 25);

// fotos
$ev0 = (int)$db->query("SELECT COUNT(*) n FROM evidencias WHERE proyecto_id = {$proy->id}")->fetch_assoc()['n'];
TelegramBot::procesar($msg(1001, '', 'private', ['photo' => [['file_id' => 'chica', 'file_size' => 10], ['file_id' => 'grande', 'file_size' => strlen($jpg)]], 'caption' => 'Armado listo']) + []);
$e1 = Model\Evidencia::deProyecto((int)$proy->id);
$ok('una foto con actividad ya elegida se guarda como evidencia', count($e1) === $ev0 + 1 && (int)$e1[0]->actividad_id === $act2 && $e1[0]->descripcion === 'Armado listo' && (int)$e1[0]->usuario_id === (int)$u->id);
TelegramBot::procesar($msg(1001, '/cancelar'));
TelegramBot::procesar($msg(1001, '', 'private', ['photo' => [['file_id' => 'otra', 'file_size' => strlen($jpg)]]]));
$ok('una foto sin actividad elegida pregunta con botones', in_array("f:$act2", array_column($teclas(), 'callback_data'), true));
TelegramBot::procesar($cb(1001, "f:$act2"));
$e2 = Model\Evidencia::deProyecto((int)$proy->id);
$ok('elegir la actividad guarda la foto pendiente', count($e2) === $ev0 + 2 && str_contains($ultimo(), 'foto(s) guardada'));
$ok('el archivo de la evidencia existe en disco', is_file(__DIR__ . '/../public/uploads/evidencias/' . $e2[0]->foto));
foreach ($e2 as $e) if ((int)$e->id > 0) { $e->eliminarArchivo(); $e->eliminar(); }   // solo las de esta prueba (BD recién creada)

// nota
TelegramBot::procesar($msg(1001, '/nota alta: falta concreto para el colado'));
$b = $db->query("SELECT importancia, descripcion FROM bitacora WHERE proyecto_id = {$proy->id} ORDER BY id DESC LIMIT 1")->fetch_assoc();
$ok('/nota crea la entrada de bitácora con su importancia', $b && $b['importancia'] === 'alta' && str_starts_with($b['descripcion'], 'falta concreto para el colado') && str_contains($b['descripcion'], 'Telegram'));

// permisos: un cliente con acceso gestiona el proyecto que el admin le asignó
$cli = new Model\Usuario(['nombre' => 'Cliente CI', 'email' => 'cliente@ci.local', 'rol' => 'cliente', 'confirmado' => 1]);
$cli->password = password_hash('x', PASSWORD_DEFAULT);
$rc = $cli->guardar(); $cliId = (int)$rc['id'];
(new Model\ProyectoAcceso(['proyecto_id' => $proy->id, 'usuario_id' => $cliId]))->guardar();
$_SESSION = ['id' => $cliId, 'nombre' => 'Cliente CI', 'email' => 'cliente@ci.local', 'rol' => 'cliente'];
$ok('un cliente con el proyecto asignado lo puede gestionar', puede_gestionar_proyecto($proy));
$ok('pero no puede eliminar un proyecto que no creó', !puede_eliminar_proyecto($proy));
$listaGestion = Model\Proyecto::gestionablesDe($cliId);
$ok('el proyecto asignado aparece en la lista de proyectos del cliente', count(array_filter($listaGestion, fn($p) => (int)$p->id === (int)$proy->id)) === 1);
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Admin CI', 'email' => $u->email, 'rol' => 'admin'];
$cc = Telegram::crearCodigo($cliId, 'usuario');
TelegramBot::procesar($msg(2001, "/start $cc"));
TelegramBot::procesar($msg(2001, '/avance'));
$ok('el cliente asignado puede entrar a /avance', in_array("a:$act2", array_column($teclas(), 'callback_data'), true));
TelegramBot::procesar($cb(2001, "p:$act2:90"));
$ok('el botón del cliente asignado aplica el avance', (int)Model\Actividad::find($act2)->progreso === 90);
$db->query("UPDATE actividades SET progreso = 25, status = 'en_proceso' WHERE id = $act2");   // el grupo sigue sin poder cambiarlo
TelegramBot::procesar($msg(2001, '/hoy'));
$ok('pero sí puede consultar /hoy', str_contains($ultimo(), 'Muros interiores'));
$visId = (int)(new Model\Usuario(['nombre' => 'Vis', 'email' => 'vis@ci.local', 'rol' => 'visitante', 'confirmado' => 1, 'password' => 'x']))->guardar()['id'];
$cv = Telegram::crearCodigo($visId, 'usuario');
TelegramBot::procesar($msg(3001, "/start $cv"));
$ok('un visitante no puede vincular Telegram', Telegram::vinculoDeUsuario($visId) === null);

// grupo y avisos
$cg = Telegram::crearCodigo((int)$u->id, 'grupo', (int)$proy->id);
TelegramBot::procesar($msg(1001, "/start $cg"));
$ok('el código de grupo no sirve en el chat privado', Telegram::destinos((int)$proy->id) === []);
TelegramBot::procesar($msg(-9001, "/start@pw_prueba_bot $cg", 'supergroup'));
$d = Telegram::destinos((int)$proy->id);
$ok('en un grupo, el código lo deja como destino de avisos', count($d) === 1 && (int)$d[0]['chat_id'] === -9001 && $d[0]['eventos'] === implode(',', Telegram::INICIALES));
TelegramBot::procesar($msg(-9001, '/avance', 'supergroup'));
$ok('el grupo no recibe órdenes', (int)Model\Actividad::find($act2)->progreso === 25);

$antes = count($enviados);
$n = Telegram::entregarAviso((int)$proy->id, 'rfi.creado', ['id' => 1, 'numero' => 'RFI-001', 'asunto' => 'Conflicto de columna <C>', 'prioridad' => 'alta', 'fecha_limite' => '2026-12-01']);
$ok('un RFI nuevo avisa al grupo con el asunto escapado', $n === 1 && count($enviados) === $antes + 1 && str_contains($ultimo(), 'RFI-001') && str_contains($ultimo(), '&lt;C&gt;') && (int)end($enviados)['chat_id'] === -9001);
$ok('un evento que el destino no pidió no se envía', Telegram::entregarAviso((int)$proy->id, 'punch.estado', ['titulo' => 'x', 'antes' => 'abierto', 'estado' => 'cerrado']) === 0);
$ok('la bitácora de importancia media no se avisa', Telegram::mensajeEvento((int)$proy->id, 'bitacora.creada', ['importancia' => 'media', 'descripcion' => 'x']) === null);
Telegram::guardarEventos((int)$proy->id, (int)$d[0]['id'], ['bitacora.creada', 'inventado.x']);
$ok('guardar avisos ignora los desconocidos', Telegram::destino((int)$proy->id, (int)$d[0]['id'])['eventos'] === 'bitacora.creada');
Telegram::guardarEventos((int)$proy->id, (int)$d[0]['id'], array_keys(Telegram::EVENTOS));
foreach (array_keys(Telegram::EVENTOS) as $ev) {
    $datos = ['id' => 1, 'numero' => 'N', 'asunto' => 'a', 'titulo' => 't', 'severidad' => 'alta', 'estado' => 'cerrado', 'actividad_id' => $actId, 'descripcion' => 'd', 'numero_submittal' => 'S-1', 'estatus' => 'aprobado', 'importancia' => 'alta', 'texto' => 'T'];
    if (Telegram::mensajeEvento((int)$proy->id, $ev, $datos) === null) { $ok("el evento $ev tiene mensaje", false); }
}
$ok('todos los eventos del catálogo tienen mensaje', true);

// el aviso sale solo cuando un modelo emite (Webhooks::emitir → Telegram)
$antes = count($enviados);
Classes\Webhooks::emitir((int)$proy->id, 'punch.creado', ['id' => 5, 'titulo' => 'Grieta en muro', 'severidad' => 'alta', 'ubicacion' => 'Eje C', 'responsable' => 'Obra civil']);
Telegram::vaciar();
$ok('Webhooks::emitir también avisa por Telegram', count($enviados) === $antes + 1 && str_contains($ultimo(), 'Grieta en muro'));

// bot expulsado del grupo
TelegramBot::procesar(['update_id' => ++$upd, 'my_chat_member' => ['chat' => ['id' => -9001, 'type' => 'supergroup'], 'new_chat_member' => ['status' => 'kicked']]]);
$ok('si expulsan al bot, el grupo deja de ser destino', Telegram::destinos((int)$proy->id) === []);

// mi chat como destino
[$okc] = Telegram::activarMiChat((int)$proy->id, ['id' => (int)$u->id, 'nombre' => 'Admin'], true);
$ok('puedo recibir avisos en mi chat privado', $okc && Telegram::destinos((int)$proy->id)[0]['usuario_id'] == $u->id);

// ---- clima automático ----
$proy->ubicacion = 'Silao, Guanajuato';
$db->query("UPDATE proyectos SET ubicacion = 'Silao, Guanajuato' WHERE id = {$proy->id}");
Telegram::guardarEventos((int)$proy->id, (int)Telegram::destinos((int)$proy->id)[0]['id'], ['clima.alerta']);
Clima::$http = function (string $url) {
    if (str_contains($url, 'geocoding')) return ['results' => [['name' => 'Silao', 'admin1' => 'Guanajuato', 'country' => 'México', 'latitude' => 20.9, 'longitude' => -101.4]]];
    if (str_contains($url, 'archive')) return null;
    $t = $l = $v = $tx = $tn = $pr = [];
    for ($i = 0; $i < 16; $i++) { $t[] = date('Y-m-d', strtotime("+$i days")); $l[] = $i === 1 ? 24.0 : 0.0; $v[] = 12.0; $tx[] = 30.0; $tn[] = 15.0; $pr[] = $i === 1 ? 90 : 5; }
    return ['daily' => ['time' => $t, 'precipitation_sum' => $l, 'wind_speed_10m_max' => $v, 'temperature_2m_max' => $tx, 'temperature_2m_min' => $tn, 'precipitation_probability_max' => $pr]];
};
$ok('el clima automático arranca apagado', !ClimaAuto::activo((int)$proy->id) && ClimaAuto::ejecutar() === []);
ClimaAuto::cambiarActivo((int)$proy->id, true);
$db->query("UPDATE actividades SET progreso = 40, status = 'en_proceso' WHERE id = $actId");   // la losa vuelve a estar en curso
$antes = count($enviados);
$proy = Model\Proyecto::find((int)$proy->id);
$r = ClimaAuto::procesar($proy);
Telegram::vaciar();
$nb = (int)$db->query("SELECT COUNT(*) n FROM bitacora WHERE proyecto_id = {$proy->id} AND departamento = 'Clima' AND fecha = '$hoy'")->fetch_assoc()['n'];
$ok('registra el clima de hoy en la bitácora', $r['ok'] && $nb === 1);
$ok('avisa que mañana llueve y menciona la actividad de exterior', count($enviados) === $antes + 1 && str_contains($ultimo(), 'lluvia') && str_contains($ultimo(), 'Colado de losa exterior') && !str_contains($ultimo(), 'Muros interiores'));
$antes = count($enviados);
ClimaAuto::procesar($proy); Telegram::vaciar();
$nb = (int)$db->query("SELECT COUNT(*) n FROM bitacora WHERE proyecto_id = {$proy->id} AND departamento = 'Clima' AND fecha = '$hoy'")->fetch_assoc()['n'];
$ok('una segunda corrida el mismo día no repite bitácora ni aviso', $nb === 1 && count($enviados) === $antes);
$antes = count($enviados);
ClimaAuto::procesar($proy, true); Telegram::vaciar();
$ok('«Probar ahora» (forzar) vuelve a avisar sin duplicar la bitácora', count($enviados) === $antes + 1 && (int)$db->query("SELECT COUNT(*) n FROM bitacora WHERE proyecto_id = {$proy->id} AND departamento = 'Clima'")->fetch_assoc()['n'] === 1);
Clima::$http = null;

// ---- /salud, /pdf y acciones sobre avisos ----
echo "Bot: /salud, /pdf y acciones sobre avisos\n";
// datos de prueba del bloque: pendiente, RFI y submittal, y el destino con todos los avisos activos
$db->query("INSERT INTO punch_items (proyecto_id, titulo, severidad, estado) VALUES ({$proy->id}, 'Falta etiqueta en gabinete', 'alta', 'abierto')");
$puId = (int)$db->insert_id;
$db->query("INSERT INTO rfis (proyecto_id, numero, asunto, pregunta, prioridad, estado, fecha, fecha_limite) VALUES ({$proy->id}, 'RFI-002', 'Tipo de impermeabilizante', '¿Cuál especificación?', 'alta', 'abierto', '$hoy', DATE_ADD('$hoy', INTERVAL 3 DAY))");
$rfiId = (int)$db->insert_id;
$db->query("INSERT INTO submittals (proyecto_id, fecha, numero_submittal, estatus) VALUES ({$proy->id}, '$hoy', 'SUB-001', 'enviado')");
$subId = (int)$db->insert_id;
$destinoId = (int)Telegram::destinos((int)$proy->id)[0]['id'];
Telegram::guardarEventos((int)$proy->id, $destinoId, array_keys(Telegram::EVENTOS));

TelegramBot::procesar($msg(1001, '/salud'));
$ok('/salud devuelve el semáforo con su indicador ámbar o rojo', str_contains($ultimo(), 'Salud de Prueba CI') && preg_match('/[🔴🟠]/u', $ultimo()) === 1 && str_contains($ultimo(), 'punch'));
TelegramBot::procesar($msg(1001, '/pdf'));
$ok('/pdf sin tipo pregunta con botones de tipo', count(array_filter($teclas(), fn($t) => ($t['callback_data'] ?? '') === 'doc:punch')) === 1 && count(array_filter($teclas(), fn($t) => ($t['callback_data'] ?? '') === 'doc:programa')) === 1);
$docs = [];
$mockBase2 = Telegram::$http;
Telegram::$http = function (string $m, array $p) use (&$enviados, &$docs) {
    if ($m === 'sendDocument') { $docs[] = $p; $enviados[] = ['chat_id' => $p['chat_id'], 'text' => '[archivo] ' . $p['file_name']]; return ['ok' => true]; }
    if ($m === 'sendMessage') { $enviados[] = $p; return ['ok' => true]; }
    return ['ok' => true, 'result' => []];
};
TelegramBot::procesar($cb(1001, 'doc:punch'));
$ok('el botón del punch manda el PDF al chat', count($docs) === 1 && str_ends_with($docs[0]['file_name'], '.pdf') && ($docs[0]['bytes'] ?? '') !== '' && str_contains((string)$docs[0]['caption'], 'Punch list'));
$ok('el PDF generado no se queda en el servidor', count(glob(sys_get_temp_dir() . '/tgpunch*.pdf') ?: []) === 0);
Telegram::$http = $mockBase2;

// punch: botón «Corregido» desde un aviso (con permiso) y sin permiso
$antes = count($enviados);
Telegram::entregarAviso((int)$proy->id, 'punch.creado', ['id' => $puId, 'titulo' => 'Falta etiqueta en gabinete', 'severidad' => 'alta', 'ubicacion' => 'Nivel 2', 'responsable' => 'Juan']);
$ok('el aviso de punch trae los botones de acción en el chat privado', count($enviados) === $antes + 1 && count(array_filter($teclas(), fn($t) => ($t['callback_data'] ?? '') === "pu:$puId:corregido")) === 1);
TelegramBot::procesar($cb(1001, "pu:$puId:corregido"));
$ok('el botón «Corregido» cambia el estado del pendiente', (string)$db->query("SELECT estado FROM punch_items WHERE id = $puId")->fetch_row()[0] === 'corregido' && str_contains($ultimo(), 'Corregido'));
TelegramBot::procesar($cb(1001, "pu:$puId:corregido"));
$ok('pulsarlo dos veces no repite el cambio', str_contains($ultimo(), 'ya estaba'));
$db->query("UPDATE punch_items SET estado = 'abierto' WHERE id = $puId");   // se devuelve para probar al cliente asignado
TelegramBot::procesar($cb(2001, "pu:$puId:corregido"));
$ok('el cliente asignado sí cambia el punch por botón', (string)$db->query("SELECT estado FROM punch_items WHERE id = $puId")->fetch_row()[0] === 'corregido' && str_contains($ultimo(), 'Corregido'));

// RFI: botón «Responder» → el siguiente texto se guarda como respuesta
$antes = count($enviados);
Telegram::entregarAviso((int)$proy->id, 'rfi.creado', ['id' => $rfiId, 'numero' => 'RFI-002', 'asunto' => 'Tipo de impermeabilizante', 'prioridad' => 'alta', 'fecha_limite' => date('Y-m-d', strtotime('+3 days'))]);
$ok('el aviso de RFI trae el botón «Responder»', count($enviados) === $antes + 1 && count(array_filter($teclas(), fn($t) => ($t['callback_data'] ?? '') === "rs:$rfiId")) === 1);
TelegramBot::procesar($cb(1001, "rs:$rfiId"));
$ok('el botón «Responder» pide el texto', str_contains($ultimo(), 'RFI-002') && str_contains($ultimo(), 'Respondido'));
TelegramBot::procesar($cb(2001, "rs:$rfiId"));   // el cliente asignado también puede responder
$ok('el cliente asignado puede responder un RFI', str_contains($ultimo(), 'RFI-002') && str_contains($ultimo(), 'Respondido'));
TelegramBot::procesar($msg(1001, 'Usar impermeabilizante de 2 capas, marca Sika.'));
$rf = $db->query("SELECT respuesta, estado, fecha_respuesta FROM rfis WHERE id = $rfiId")->fetch_assoc();
$ok('el texto escrito se guarda como respuesta y pasa a Respondido', str_contains($rf['respuesta'], '2 capas') && $rf['estado'] === 'respondido' && $rf['fecha_respuesta'] !== null);

// submittal: botones de estatus
$antes = count($enviados);
Telegram::entregarAviso((int)$proy->id, 'submittal.actualizado', ['id' => $subId, 'numero_submittal' => 'SUB-001', 'estatus' => 'enviado']);
$ok('el aviso de submittal trae Aprobado, A/AN y Resubmitar', count($enviados) === $antes + 1 && count(array_filter($teclas(), fn($t) => str_starts_with($t['callback_data'] ?? '', "su:$subId:"))) === 3);
TelegramBot::procesar($cb(1001, "su:$subId:aprobado"));
$ok('el botón «Aprobado» cambia el estatus del submittal', (string)$db->query("SELECT estatus FROM submittals WHERE id = $subId")->fetch_row()[0] === 'aprobado' && str_contains($ultimo(), 'Aprobado'));
TelegramBot::procesar($cb(2001, "su:$subId:rechazado"));
$ok('el cliente asignado sí cambia submittals por botón', (string)$db->query("SELECT estatus FROM submittals WHERE id = $subId")->fetch_row()[0] === 'rechazado');

// ---- resumen de la obra cada mañana ----
echo "Resumen de la obra\n";
$ok('el resumen arranca apagado y sin corridas', !Classes\ResumenObra::activo((int)$proy->id) && Classes\ResumenObra::ejecutar() === [] && Classes\ResumenObra::texto($proy) !== '');
Classes\ResumenObra::cambiarActivo((int)$proy->id, true);
Telegram::guardarEventos((int)$proy->id, $destinoId, ['resumen.matutino']);
$antes = count($enviados);
$r = Classes\ResumenObra::procesar($proy); Telegram::vaciar();
$ok('el resumen se envía a los destinos que pidieron el evento', $r['ok'] && count($enviados) === $antes + 1 && str_contains($ultimo(), 'Resumen de la mañana') && str_contains($ultimo(), 'Actividades de hoy'));
$ok('queda marcado el día para no repetir', (string)$db->query("SELECT resumen_ultimo FROM proyectos WHERE id = {$proy->id}")->fetch_row()[0] === $hoy);
$antes = count($enviados);
$r = Classes\ResumenObra::procesar($proy); Telegram::vaciar();
$ok('una segunda corrida el mismo día no repite el resumen', $r['ok'] && count($enviados) === $antes);
$antes = count($enviados);
$r = Classes\ResumenObra::procesar($proy, true); Telegram::vaciar();
$ok('«Probar ahora» (forzar) lo vuelve a mandar', $r['ok'] && count($enviados) === $antes + 1 && str_contains($ultimo(), 'Resumen de la mañana'));
Telegram::guardarEventos((int)$proy->id, $destinoId, ['clima.alerta']);
$antes = count($enviados);
$r = Classes\ResumenObra::procesar($proy, true); Telegram::vaciar();
$ok('si ningún destino pidió el evento se explica en vez de mandar a ciegas', $r['ok'] && count($enviados) === $antes && str_contains($r['mensaje'], 'Resumen de la obra cada mañana'));
$sinEvento = Classes\ResumenObra::texto($proy);
$ok('el resumen trae clima, actividades y semáforo', str_contains($sinEvento, 'Resumen de la mañana') && str_contains($sinEvento, 'Actividades de hoy') && str_contains($sinEvento, 'Semáforo'));
// día sin nada relevante: sin actividades de hoy, atrasadas, restricciones, punch ni RFI → no manda nada
$vt = new Model\Proyecto(['codigo' => 'VACIO', 'nombre' => 'Sin actividades', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id]);
$vt->id = $vt->guardar()['id'];
$ok('un proyecto sin nada relevante no manda resumen', Classes\ResumenObra::texto($vt) === '');

// ---- /reporte ejecutivo: texto, botones, PDF y permisos ----
echo "Reporte ejecutivo (/reporte)\n";
$db->query("INSERT INTO punch_items (proyecto_id, titulo, severidad, estado, ubicacion, fecha_limite, fecha_emision) VALUES ({$proy->id}, 'Sellado pendiente en ventana', 'critica', 'abierto', 'Nivel 2', DATE_SUB('$hoy', INTERVAL 2 DAY), '$hoy')");
$db->query("INSERT INTO ordenes_cambio (proyecto_id, numero, titulo, estado, fecha, impacto_dias) VALUES ({$proy->id}, 'OC-01', 'Cambio de cancelería', 'solicitada', '$hoy', 4)");
$db->query("INSERT INTO contratos (proyecto_id, tipo, numero, contraparte, vencimiento, aviso_dias) VALUES ({$proy->id}, 'seguro', 'SEG-9', 'Aseguradora Prueba', DATE_ADD('$hoy', INTERVAL 5 DAY), 30)");
$db->query("INSERT INTO equipo (proyecto_id, nombre, proximo_servicio) VALUES ({$proy->id}, 'Revolvedora', DATE_ADD('$hoy', INTERVAL 3 DAY))");
$db->query("INSERT INTO materiales (proyecto_id, referencia, nombre) VALUES ({$proy->id}, 'MAT-1', 'Acero de refuerzo')");
$matId = (int)$db->insert_id;
$db->query("INSERT INTO msr_items (proyecto_id, material_id, status, fecha_envio_requerida) VALUES ({$proy->id}, $matId, 'P', DATE_SUB('$hoy', INTERVAL 3 DAY))");
$db->query("INSERT INTO materiales (proyecto_id, referencia, nombre) VALUES ({$proy->id}, 'MAT-2', 'Cemento gris')");
$matId2 = (int)$db->insert_id;
$db->query("INSERT INTO msr_items (proyecto_id, material_id, status, fecha_entrega_prog) VALUES ({$proy->id}, $matId2, 'A', DATE_SUB('$hoy', INTERVAL 1 DAY))");
$tipoMat = (int)$db->query("SELECT id FROM tipos_restriccion WHERE clave = 'material' LIMIT 1")->fetch_row()[0];
$db->query("INSERT INTO restricciones (actividad_id, tipo_id, descripcion, estado, fecha_limite) VALUES ($act2, $tipoMat, 'Falta acero en obra', 'activa', DATE_ADD('$hoy', INTERVAL 2 DAY))");
$restId = (int)$db->insert_id;
$db->query("INSERT INTO restriccion_recordatorios (restriccion_id, origen, fecha, mensaje) VALUES ($restId, 'manual', '$hoy', 'Confirmar entrega del acero')");
$db->query("INSERT INTO rfis (proyecto_id, numero, asunto, pregunta, prioridad, estado, fecha, fecha_limite) VALUES ({$proy->id}, 'RFI-003', 'Duda de nivel', '¿Cuál es la cota?', 'alta', 'abierto', '$hoy', DATE_SUB('$hoy', INTERVAL 1 DAY))");
$db->query("INSERT INTO riesgos (proyecto_id, titulo, probabilidad, impacto, fecha_compromiso, estado) VALUES ({$proy->id}, 'Retraso por lluvias', 3, 3, DATE_ADD('$hoy', INTERVAL 2 DAY), 'identificado')");
$db->query("INSERT INTO clima_dias (proyecto_id, fecha, precip_mm, prob, viento_kmh, tmax, tmin, tipo, actualizado) VALUES ({$proy->id}, '$hoy', 12, 90, 10, 24, 15, 'real', NOW())
    ON DUPLICATE KEY UPDATE precip_mm = 12, prob = 90, viento_kmh = 10, tmax = 24, tmin = 15, tipo = 'real', actualizado = NOW()");

TelegramBot::procesar($msg(1001, '/reporte'));
$rep = $ultimo();
$ok('/reporte trae el reporte ejecutivo completo del día', str_contains($rep, 'Reporte ejecutivo') && str_contains($rep, 'Muros interiores')
    && str_contains($rep, 'lluvia 12 mm') && str_contains($rep, 'Restricciones activas')
    && str_contains($rep, 'Falta acero en obra') && str_contains($rep, 'Recordatorios de restricciones') && str_contains($rep, 'Confirmar entrega del acero')
    && str_contains($rep, 'Materiales') && str_contains($rep, 'Acero de refuerzo') && str_contains($rep, 'Cemento gris')
    && str_contains($rep, 'Punch list') && str_contains($rep, 'Sellado pendiente en ventana')
    && str_contains($rep, 'Órdenes de cambio') && str_contains($rep, 'OC-01') && str_contains($rep, 'RFI abierto')
    && str_contains($rep, 'riesgo(s) alto(s)') && str_contains($rep, 'Retraso por lluvias')
    && str_contains($rep, 'contrato(s)') && str_contains($rep, 'SEG-9') && str_contains($rep, 'Revolvedora')
    && str_contains($rep, 'Semáforo'));
$ok('/reporte ofrece los botones de PDF ejecutivo y ver en la web', in_array("rep:pdf:{$proy->id}", array_column($teclas(), 'callback_data'), true)
    && count(array_filter($teclas(), fn($t) => str_contains((string)($t['url'] ?? ''), "/salud?proyecto={$proy->id}"))) === 1);

$resumenCompleto = Classes\ResumenObra::texto($proy);
$ok('el resumen matutino comparte el reporte ejecutivo completo', str_contains($resumenCompleto, 'Resumen de la mañana') && str_contains($resumenCompleto, 'Materiales')
    && str_contains($resumenCompleto, 'Punch list') && str_contains($resumenCompleto, 'Órdenes de cambio') && str_contains($resumenCompleto, 'Recordatorios de restricciones')
    && str_contains($resumenCompleto, 'riesgo(s) alto(s)') && str_contains($resumenCompleto, 'contrato(s)') && str_contains($resumenCompleto, 'Revolvedora'));

$docs = [];
$mockReporte = Telegram::$http;
Telegram::$http = function (string $m, array $p) use (&$enviados, &$docs) {
    if ($m === 'sendDocument') { $docs[] = $p; return ['ok' => true]; }
    if ($m === 'sendMessage') { $enviados[] = $p; return ['ok' => true]; }
    return ['ok' => true, 'result' => []];
};
TelegramBot::procesar($msg(1001, '/reporte pdf'));
$ok('/reporte pdf manda el PDF ejecutivo al chat', count($docs) === 1 && $docs[0]['file_name'] === 'reporte-ejecutivo.pdf'
    && str_starts_with((string)$docs[0]['bytes'], '%PDF') && str_contains((string)$docs[0]['caption'], 'Reporte ejecutivo')
    && count(glob(sys_get_temp_dir() . '/tgreporte*.pdf') ?: []) === 0);
$docs = [];
TelegramBot::procesar($cb(1001, "rep:pdf:{$proy->id}"));
$ok('el botón del PDF ejecutivo lo manda al chat', count($docs) === 1 && $docs[0]['file_name'] === 'reporte-ejecutivo.pdf'
    && str_starts_with((string)$docs[0]['bytes'], '%PDF'));
$docs = [];
$cliSin = new Model\Usuario(['nombre' => 'Cliente sin obra', 'email' => 'cliente-sin-obra@ci.local', 'rol' => 'cliente', 'confirmado' => 1]);
$cliSin->password = password_hash('x', PASSWORD_DEFAULT);
$cliSinId = (int)$cliSin->guardar()['id'];
$cs = Telegram::crearCodigo($cliSinId, 'usuario');
TelegramBot::procesar($msg(4001, "/start $cs"));
TelegramBot::procesar($cb(4001, "rep:pdf:{$proy->id}"));
$ok('un cliente sin acceso no puede descargar el PDF ejecutivo de otro proyecto', count($docs) === 0 && str_contains($ultimo(), 'No encuentro ese proyecto'));
Telegram::$http = $mockReporte;

Classes\ResumenObra::cambiarActivo((int)$proy->id, false);
Telegram::$http = null;

// ---- límite de peticiones al webhook por IP ----
echo "Límite del webhook por IP\n";
$ok('la tabla de límites existe en el esquema', (bool)$db->query("SHOW TABLES LIKE 'telegram_limites'")->fetch_row());
putenv('TELEGRAM_RATE_MAX=3'); $_ENV['TELEGRAM_RATE_MAX'] = '3';
$ipL = '203.0.113.77';
$db->query("DELETE FROM telegram_limites WHERE ip = '$ipL'");
$pasa = 0;
for ($i = 0; $i < 5; $i++) if (Telegram::limite($ipL)) $pasa++;
$ok('la IP pasa hasta el tope (3) y luego queda bloqueada', $pasa === 3);
$otra = 0;
for ($i = 0; $i < 3; $i++) if (Telegram::limite('198.51.100.' . $i)) $otra++;
$ok('otra IP tiene su propia cuota (no comparte el bloqueo)', $otra === 3);
putenv('TELEGRAM_RATE_MAX=0'); $_ENV['TELEGRAM_RATE_MAX'] = '0';
$ok('TELEGRAM_RATE_MAX=0 desactiva el límite', Telegram::limite($ipL) && Telegram::limite($ipL));
putenv('TELEGRAM_RATE_MAX'); unset($_ENV['TELEGRAM_RATE_MAX']);
$ok('una IP vacía nunca se bloquea (sin identidad no hay cuota)', Telegram::limite(''));
$db->query("DELETE FROM telegram_limites WHERE ip LIKE '203.0.113.%' OR ip LIKE '198.51.100.%'");

// ---- Historial de cambios: solo lo que cambia el usuario con las herramientas ----
echo "Historial de cambios\n";
$pidH = (int)$proy->id;
$cuenta = fn() => (int)$db->query("SELECT COUNT(*) FROM auditoria_cambios WHERE proyecto_id = $pidH")->fetch_row()[0];
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Historial Prueba', 'email' => $u->email, 'rol' => $u->rol];
$ok('con alguien en sesión hay a quién atribuir el cambio', Classes\HistorialCambios::conUsuario());
$antesH = $cuenta();
$ph = new Model\Partida(['proyecto_id' => $pidH, 'codigo' => 'HIST.1', 'nombre' => 'Partida del historial', 'orden' => 900]);
$ph->id = $ph->guardar()['id'];
$filaH = $db->query('SELECT usuario, evento, herramienta FROM auditoria_cambios ORDER BY id DESC LIMIT 1')->fetch_assoc();
$ok('un cambio del usuario queda registrado con su nombre', $cuenta() === $antesH + 1 && ($filaH['usuario'] ?? '') === 'Historial Prueba'
    && ($filaH['evento'] ?? '') === 'creado' && ($filaH['herramienta'] ?? '') === 'programa');
$ah = new Model\Actividad(['partida_id' => $ph->id, 'codigo' => 'HIST.1.1', 'nombre' => 'Actividad del historial',
    'fecha_inicio' => '2026-11-04', 'fecha_fin' => '2026-11-10', 'duracion_dias' => 5, 'progreso' => 0]);
$ok('crear una actividad también queda registrada', (bool)$ah->guardar()['resultado'] && $cuenta() === $antesH + 2);
$antesH = $cuenta();
$rec = Model\Partida::find($ph->id);
$rec->recalcularFechas();
$ok('las fechas que recalcula el sistema no ensucian el historial', $cuenta() === $antesH
    && (string)$db->query("SELECT fecha_inicio FROM partidas WHERE id = {$ph->id}")->fetch_row()[0] === '2026-11-04');
// ---- Subactividades: el avance de la actividad es su promedio ----
echo "Subactividades\n";
$ps = new Model\Partida(['proyecto_id' => $pidH, 'codigo' => 'SUB.1', 'nombre' => 'Partida con subactividades', 'orden' => 902]);
$ps->id = $ps->guardar()['id'];
$as = new Model\Actividad(['partida_id' => $ps->id, 'codigo' => 'SUB.1.1', 'nombre' => 'Actividad con subactividades',
    'fecha_inicio' => '2026-11-04', 'fecha_fin' => '2026-11-10', 'duracion_dias' => 5, 'progreso' => 40]);
$as->id = $as->guardar()['id'];
$ok('sin subactividades conserva el avance manual', (int)Model\Actividad::find($as->id)->progreso === 40 && !$as->tieneSubactividades());
foreach ([100, 50] as $i => $st) {
    $sb = new Model\Subactividad(['actividad_id' => $as->id, 'nombre' => 'Tramo ' . ($i + 1),
        'fecha_inicio' => '2026-11-04', 'fecha_fin' => '2026-11-10', 'progreso' => $st]);
    $ok('se guarda la subactividad ' . ($i + 1), (bool)$sb->guardar()['resultado']);
}
$as->recalcularDesdeSubactividades();
$f = Model\Actividad::find($as->id);
$ok('con subactividades el avance es su promedio', (int)$f->progreso === 75 && $f->status === 'en_proceso' && $as->tieneSubactividades());
$ok('el programa sabe qué actividades tienen subactividades', (Model\Subactividad::conteoPorProyecto($pidH)[$as->id] ?? 0) === 2);
$subs = Model\Subactividad::deActividad((int)$as->id);
$subs[1]->progreso = 100;
$ok('se edita una subactividad', (bool)$subs[1]->guardar());
$as->recalcularDesdeSubactividades();
$f = Model\Actividad::find($as->id);
$ok('al completar la última sube a 100 y queda completada', (int)$f->progreso === 100 && $f->status === 'completada');
$f->progreso = 10;
$f->sincronizarStatus();
$f->guardar();
$ok('cualquier guardado de la actividad respeta el promedio', (int)Model\Actividad::find($as->id)->progreso === 100);
$subs[0]->eliminar();
$as->recalcularDesdeSubactividades();
$ok('al quitar una subactividad recalcula con las que quedan', (int)Model\Actividad::find($as->id)->progreso === 100);
$subs[1]->eliminar();
$as->recalcularDesdeSubactividades();
$ok('al quitar la última se conserva el último promedio como avance manual',
    (int)Model\Actividad::find($as->id)->progreso === 100 && !$as->tieneSubactividades());

// ---- Subactividades: campos completos, envolvente y desplazamiento ----
echo "Subactividades: campos y fechas\n";
$ps0 = new Model\Partida(['proyecto_id' => $pidH, 'codigo' => 'SUB.0', 'nombre' => 'Partida de reglas de subactividades', 'orden' => 904]);
$ps0->id = $ps0->guardar()['id'];
$as0 = new Model\Actividad(['partida_id' => $ps0->id, 'codigo' => 'SUB.0.1', 'nombre' => 'Actividad con reglas',
    'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-11-06', 'duracion_dias' => 5, 'progreso' => 10]);
$as0->id = $as0->guardar()['id'];
$s0a = new Model\Subactividad(['actividad_id' => $as0->id, 'nombre' => 'Tramo A', 'fecha_inicio' => '2026-11-03', 'fecha_fin' => '2026-11-04',
    'progreso' => 0, 'prioridad' => 'alta', 'responsable' => 'Ing. Prueba', 'descripcion' => 'Detalle A']);
$s0a->id = $s0a->guardar()['id'];
$s0b = new Model\Subactividad(['actividad_id' => $as0->id, 'nombre' => 'Tramo B', 'fecha_inicio' => '2026-11-05', 'fecha_fin' => '2026-11-09', 'progreso' => 100]);
$s0b->id = $s0b->guardar()['id'];
$r0 = \Classes\Subactividades::recalcular($as0, ['hoja' => false, 'propagar' => false]);
$f0 = Model\Actividad::find($as0->id);
$ok('el recalculo deja el promedio y el envolvente', $r0['progreso'] === 50 && (int)$f0->progreso === 50
    && $f0->status === 'en_proceso' && $f0->fecha_inicio === '2026-11-03' && $f0->fecha_fin === '2026-11-09');
$ok('los campos nuevos de la subactividad persisten', (int)$s0a->pta === 1 && $s0a->prioridad === 'alta'
    && $s0a->responsable === 'Ing. Prueba' && $s0a->descripcion === 'Detalle A'
    && Model\Subactividad::find($s0a->id)->prioridad === 'alta');
$ok('el código se deriva del padre y del orden', Model\Subactividad::codigosDeActividad((int)$as0->id, 'SUB.0.1') ===
    [(int)$s0a->id => 'SUB.0.1.1', (int)$s0b->id => 'SUB.0.1.2']);
$r0 = \Classes\Subactividades::moverInicio($as0, '2026-11-10', ['hoja' => false, 'propagar' => false]);
$s0a = Model\Subactividad::find($s0a->id);
$s0b = Model\Subactividad::find($s0b->id);
$f0 = Model\Actividad::find($as0->id);
$ok('mover el inicio de la actividad desplaza a todas las hijas', $r0['movidas'] === 2
    && $s0a->fecha_inicio === '2026-11-10' && $s0a->fecha_fin === '2026-11-11'
    && $s0b->fecha_inicio === '2026-11-12' && $s0b->fecha_fin === '2026-11-16'
    && $f0->fecha_inicio === '2026-11-10' && $f0->fecha_fin === '2026-11-16');
$hito = new Model\Subactividad(['actividad_id' => $as0->id, 'nombre' => 'Hito interno', 'fecha_inicio' => '2026-11-17',
    'fecha_fin' => '2026-11-17', 'progreso' => 100, 'hito' => 1]);
$rh = $hito->guardar();
$hito->id = (int)($rh['id'] ?? 0);
$ok('un hito no tiene duración', !empty($rh['resultado']) && $hito->duracion() === 0.0 && $hito->fecha_fin === $hito->fecha_inicio);
\Classes\Subactividades::eliminar($hito, ['hoja' => false, 'propagar' => false]);
$ok('eliminar una subactividad recalcula la actividad', count(Model\Subactividad::deActividad((int)$as0->id)) === 2);
$gSub = new \Classes\GanttRenderer($proy);
$gSub->setIncluirSubactividades(true);
$filasSub = array_values(array_filter($gSub->getFilas(), fn($f) => $f['tipo'] === 'subactividad'));
$ok('el Gantt incluye las subactividades cuando se pide', count(array_filter($filasSub, fn($f) => (int)$f['actividad_id'] === (int)$as0->id)) === 2);
$ok('el Gantt no las incluye por defecto', count(array_filter((new \Classes\GanttRenderer($proy))->getFilas(), fn($f) => $f['tipo'] === 'subactividad')) === 0);

// Restricción propia de una subactividad (no se mezcla con las de la actividad)
$db->query("INSERT INTO tipos_restriccion (nombre, color) VALUES ('Prueba sub', '#dc2626')");
$tipoRest = (int)$db->insert_id;
$rr = new Model\Restriccion(['actividad_id' => $as0->id, 'subactividad_id' => $s0a->id, 'tipo_id' => $tipoRest,
    'codigo' => 'R-SUB', 'descripcion' => 'Restricción de la hija', 'fecha' => '2026-11-10', 'estado' => 'activa']);
$rr->id = (int)$rr->guardar()['id'];
$ok('la restricción de la subactividad no se lista como de la actividad', empty(Model\Restriccion::activasPorProyecto($pidH)[(int)$as0->id] ?? []));
$ok('la restricción se agrupa bajo su subactividad', count(Model\Restriccion::activasSubactividadesPorProyecto($pidH)[(int)$s0a->id] ?? []) === 1);
$gRest = new \Classes\GanttRenderer($proy);
$gRest->setIncluirSubactividades(true);
$filaRest = array_values(array_filter($gRest->getFilas(), fn($f) => $f['tipo'] === 'subactividad' && (int)$f['id'] === (int)$s0a->id))[0] ?? null;
$ok('el Gantt marca la restricción en la fila hija', $filaRest && $filaRest['tiene_restriccion'] && count($filaRest['restricciones']) === 1);
$rvSub = \Classes\Vplan::restriccionesDeNodos((int)$pidH, ['a' . (int)$as0->id, 's' . (int)$s0a->id]);
$ok('Vplan: la restricción de la subactividad no se duplica en la actividad padre', count($rvSub['lista']) === 1
    && (int)($rvSub['lista'][0]['subactividad_id'] ?? 0) === (int)$s0a->id && (int)$rvSub['lista'][0]['n'] === 1);

// Last Planner con plantilla (estampa): el elemento «actividades del día» incluye las subactividades si se pide
$ctxSub = new \Classes\EstampaContexto($proy, null, ['corte' => '2026-11-10', 'partida' => (int)$ps0->id, 'sub' => true, 'max' => 10]);
$diaSub = $ctxSub->actividadesDelDia(['fecha_modo' => 'corte', 'partidas' => [], 'responsable' => 0, 'solo_pendientes' => false, 'max' => 10]);
$ok('la estampa con «sub» incluye la actividad y sus subactividades del día', array_column($diaSub['filas'], 'nombre') === ['Actividad con reglas', 'Tramo A']);
$filaHija = $diaSub['filas'][1] ?? null;
$ok('la subactividad conserva su marca, su restricción propia y su código derivado', $filaHija && !empty($filaHija['subactividad'])
    && $filaHija['restricciones'] === 1 && $filaHija['codigo'] === 'SUB.0.1.1');
$filaPadre = $diaSub['filas'][0] ?? null;
$ok('la restricción de la subactividad no se cuenta en la actividad padre', $filaPadre && $filaPadre['restricciones'] === 0);
$ctxSinSub = new \Classes\EstampaContexto($proy, null, ['corte' => '2026-11-10', 'partida' => (int)$ps0->id, 'max' => 10]);
$diaSinSub = $ctxSinSub->actividadesDelDia(['fecha_modo' => 'corte', 'partidas' => [], 'responsable' => 0, 'solo_pendientes' => false, 'max' => 10]);
$ok('sin la opción «sub» la estampa no mete subactividades', array_column($diaSinSub['filas'], 'nombre') === ['Actividad con reglas']);

// Materiales propios de una subactividad: MSR, dependencias y cruce
$db->query("INSERT INTO materiales (proyecto_id, referencia, nombre, unidad) VALUES ($pidH, 'MAT-SUB', 'Material de subactividad', 'pza')");
$matSub = (int)$db->insert_id;
\Model\SubactividadMaterial::guardarDeSubactividad((int)$s0a->id, $pidH, [$matSub], [$matSub => 'instala']);
$ok('los materiales de la subactividad se guardan aparte', \Model\SubactividadMaterial::deSubactividad((int)$s0a->id) === [$matSub]);
$db->query("INSERT INTO msr_items (proyecto_id, material_id) VALUES ($pidH, $matSub)");
$msrId = (int)$db->insert_id;
\Model\ActividadMaterial::sincronizarInstalacion($pidH);
$fechaMsr = $db->query("SELECT fecha_instalacion_prog FROM msr_items WHERE id = $msrId")->fetch_row()[0] ?? null;
$ok('el MSR toma la fecha de la subactividad', $fechaMsr === $s0a->fecha_inicio);

// MSR: partidas que agrupan materiales de submittals sin duplicar renglones
$msrCi = new Model\Msr(['proyecto_id' => (int)$proy->id, 'nombre' => 'MSR CI']);
$msrCi->id = (int)$msrCi->guardar()['id'];
$matCi = new Model\Material(['proyecto_id' => (int)$proy->id, 'nombre' => 'Material MSR CI', 'referencia' => 'MSR-CI']);
$matCi->id = (int)$matCi->guardar()['id'];
$subCi = new Model\Submittal(['proyecto_id' => (int)$proy->id, 'msr_id' => $msrCi->id, 'fecha' => '2026-11-10', 'numero_submittal' => 'SUB-CI-1']);
$subCi->id = (int)$subCi->guardar()['id'];
$subCi->sincronizarMateriales([(int)$matCi->id]);
$ok('el submittal crea su renglón en el MSR', count(Model\MsrItem::deProyecto((int)$proy->id, (int)$msrCi->id)) === 1);
$db->query("INSERT INTO msr_items (proyecto_id, msr_id, material_id, seccion, orden) VALUES ({$proy->id}, {$msrCi->id}, {$matCi->id}, 'Partida CI', 99)");
$msrCi->sincronizarPartidas([['id' => 0, 'titulo' => 'Partida CI', 'color' => '#123456', 'materiales' => [(int)$matCi->id], 'orden' => 0]]);
$itemsCi = Model\MsrItem::deProyecto((int)$proy->id, (int)$msrCi->id);
$ok('la partida reutiliza el renglón del submittal y no lo duplica', count($itemsCi) === 1
    && (int)$itemsCi[0]->submittal_id === (int)$subCi->id && $itemsCi[0]->seccion === 'Partida CI');
$ok('la validación rechaza el mismo material en dos partidas', count(Model\Msr::validarPartidas([
    ['titulo' => 'A', 'materiales' => [(int)$matCi->id]],
    ['titulo' => 'B', 'materiales' => [(int)$matCi->id]],
])) > 0);
$msrCi->sincronizarPartidas([]);
$itemsCi = Model\MsrItem::deProyecto((int)$proy->id, (int)$msrCi->id);
$ok('quitar la partida no borra el renglón del submittal', count($itemsCi) === 1 && $itemsCi[0]->seccion === '');
$msrCi->sincronizarPartidas([
    ['id' => 0, 'titulo' => 'A', 'materiales' => [], 'orden' => 1],
    ['id' => 0, 'titulo' => 'B', 'materiales' => [], 'orden' => 0],
]);
$ok('las partidas se guardan en el orden del formulario', array_column($msrCi->partidas(), 'titulo') === ['B', 'A']);
$msrCi->sincronizarPartidas([['id' => 0, 'titulo' => 'C', 'materiales' => [(int)$matCi->id], 'orden' => 0]]);
$subCi->sincronizarMateriales([]);
$itemsCi = Model\MsrItem::deProyecto((int)$proy->id, (int)$msrCi->id);
$ok('quitar el material del submittal conserva su partida', count($itemsCi) === 1
    && $itemsCi[0]->submittal_id === null && $itemsCi[0]->seccion === 'C');
$subCi->sincronizarMateriales([(int)$matCi->id]);
$itemsCi = Model\MsrItem::deProyecto((int)$proy->id, (int)$msrCi->id);
$ok('volver a agregarlo al submittal reutiliza el renglón de la partida', count($itemsCi) === 1
    && (int)$itemsCi[0]->submittal_id === (int)$subCi->id && $itemsCi[0]->seccion === 'C');

// MSR: un material en varios submittals comparte partida y los renglones nuevos heredan la del paquete
$msrSec = new Model\Msr(['proyecto_id' => (int)$proy->id, 'nombre' => 'MSR secciones CI']);
$msrSec->id = (int)$msrSec->guardar()['id'];
$matSec1 = new Model\Material(['proyecto_id' => (int)$proy->id, 'nombre' => 'Material partida CI 1', 'referencia' => 'MSR-SEC-1']);
$matSec1->id = (int)$matSec1->guardar()['id'];
$matSec2 = new Model\Material(['proyecto_id' => (int)$proy->id, 'nombre' => 'Material partida CI 2', 'referencia' => 'MSR-SEC-2']);
$matSec2->id = (int)$matSec2->guardar()['id'];
$subSec1 = new Model\Submittal(['proyecto_id' => (int)$proy->id, 'msr_id' => $msrSec->id, 'fecha' => '2026-11-10', 'numero_submittal' => 'SUB-SEC-1']);
$subSec1->id = (int)$subSec1->guardar()['id'];
$subSec2 = new Model\Submittal(['proyecto_id' => (int)$proy->id, 'msr_id' => $msrSec->id, 'fecha' => '2026-11-11', 'numero_submittal' => 'SUB-SEC-2']);
$subSec2->id = (int)$subSec2->guardar()['id'];
$subSec1->sincronizarMateriales([(int)$matSec1->id]);
$subSec2->sincronizarMateriales([(int)$matSec1->id]);
$msrSec->sincronizarPartidas([['id' => 0, 'titulo' => 'Grupo A', 'materiales' => [(int)$matSec1->id], 'orden' => 0]]);
$filasSec = Model\MsrItem::consultarSQL("SELECT * FROM msr_items WHERE msr_id = {$msrSec->id} AND material_id = {$matSec1->id}");
$ok('asignar una partida agrupa todos los renglones del mismo material en el MSR', count($filasSec) === 2
    && count(array_filter($filasSec, fn($i) => $i->seccion === 'Grupo A')) === 2);
$subSec1->sincronizarMateriales([(int)$matSec1->id, (int)$matSec2->id]);
$filaSec2 = Model\MsrItem::consultarSQL("SELECT * FROM msr_items WHERE msr_id = {$msrSec->id} AND submittal_id = {$subSec1->id} AND material_id = {$matSec2->id}")[0] ?? null;
$ok('un material nuevo en un submittal hereda la partida de los demás renglones del paquete', $filaSec2 && $filaSec2->seccion === 'Grupo A');
$db->query("UPDATE msr_items SET seccion = '' WHERE submittal_id = {$subSec1->id} AND material_id = {$matSec2->id}");
$subSec1->sincronizarMateriales([(int)$matSec1->id, (int)$matSec2->id]);
$filaSec2 = Model\MsrItem::consultarSQL("SELECT * FROM msr_items WHERE msr_id = {$msrSec->id} AND submittal_id = {$subSec1->id} AND material_id = {$matSec2->id}")[0] ?? null;
$ok('guardar el submittal completa la partida de un renglón viejo sin sección', $filaSec2 && $filaSec2->seccion === 'Grupo A');

// Proveedor del material ↔ «Datos del proveedor» del MSR (bidireccional)
$matSec1->proveedor = 'Proveedor Prueba SA';
$matSec1->guardar();
$matSec1->sincronizarMsr();
$filasProv = Model\MsrItem::consultarSQL("SELECT * FROM msr_items WHERE material_id = {$matSec1->id}");
$ok('el proveedor del material se copia a todos sus renglones del MSR', count($filasProv) >= 2
    && count(array_filter($filasProv, fn($i) => $i->proveedor === 'Proveedor Prueba SA')) === count($filasProv));
$filaProv = $filasProv[0];
$filaProv->proveedor = 'Proveedor desde MSR';
$filaProv->guardar();
Model\MsrItem::sincronizarProveedorMaterial((int)$filaProv->id);
$matProv = Model\Material::find((int)$matSec1->id);
$filasProv2 = Model\MsrItem::consultarSQL("SELECT * FROM msr_items WHERE material_id = {$matSec1->id}");
$ok('cambiar «Datos del proveedor» en el MSR actualiza el material y sus renglones', $matProv->proveedor === 'Proveedor desde MSR'
    && count(array_filter($filasProv2, fn($i) => $i->proveedor === 'Proveedor desde MSR')) === count($filasProv2));

$porMat = \Classes\DependenciasMateriales::actividadesPorMaterial($pidH);
$ok('las dependencias de materiales ven la subactividad', count(array_filter($porMat[$matSub] ?? [], fn($x) => (int)($x['subactividad_id'] ?? 0) === (int)$s0a->id)) === 1);
$cruceSub = \Classes\CruceMateriales::cruzar($proy);
$ok('el cruce materiales-cronograma incluye la subactividad', count(array_filter($cruceSub['filas'], fn($x) => $x['origen'] === 'programa' && str_contains((string)$x['actividad'], 'Tramo A'))) === 1);

// Líneas base y órdenes de cambio con subactividades
$lbId = \Classes\LineasBase::capturar($proy, 'Línea base con subactividades', '');
$ok('la línea base guarda las subactividades', (int)$db->query("SELECT COUNT(*) FROM lineas_base_subactividades WHERE linea_id = $lbId")->fetch_row()[0] >= 2);
$lb = Model\LineaBase::find($lbId);
$cmpLb = \Classes\LineasBase::comparar($proy, $lb);
$ok('la comparación de línea base incluye subactividades', count(array_filter($cmpLb['filas'], fn($f) => ($f['tipo'] ?? '') === 'subactividad')) >= 2);
$oc = new Model\OrdenCambio(['proyecto_id' => $pidH, 'titulo' => 'Orden con subactividad', 'estado' => 'borrador', 'fecha' => '2026-11-13',
    'actividad_id' => $as0->id, 'subactividad_id' => $s0a->id]);
$oc->id = (int)$oc->guardar()['id'];
$cp = new Model\CambioPartida(['orden_id' => $oc->id, 'proyecto_id' => $pidH, 'tipo' => 'modificacion',
    'descripcion' => 'Renglón con subactividad', 'actividad_id' => $as0->id, 'subactividad_id' => $s0a->id, 'estado' => 'pendiente']);
$cp->id = (int)$cp->guardar()['id'];
$ok('la orden y el renglón guardan la subactividad', (int)Model\OrdenCambio::find($oc->id)->subactividad_id === (int)$s0a->id
    && (int)Model\CambioPartida::find($cp->id)->subactividad_id === (int)$s0a->id);

// Dependencias con subactividades: nodos unificados, ciclos y empuje del envolvente
$proy->modo_dependencias = 'informativo';
$proy->guardar();
$s0a = Model\Subactividad::find((int)$s0a->id);
$s0b = Model\Subactividad::find((int)$s0b->id);
[$okDep] = \Classes\Dependencias::guardar($pidH, 's' . $s0a->id, 's' . $s0b->id, 'FS', 0);
$ok('se crea una dependencia entre subactividades', $okDep);
[$okPadre] = \Classes\Dependencias::guardar($pidH, 'a' . $as0->id, 's' . $s0a->id, 'FS', 0);
$ok('no se permite que una subactividad dependa de su actividad padre', !$okPadre);
[$okCiclo] = \Classes\Dependencias::guardar($pidH, 's' . $s0b->id, 's' . $s0a->id, 'FS', 0);
$ok('no se permite un ciclo entre subactividades', !$okCiclo);
$depDatos = \Classes\Dependencias::datos($proy);
$ok('la pantalla de dependencias incluye los nodos hijos y la relación', count(array_filter($depDatos['actividades'], fn($a) => $a['tipo'] === 'subactividad')) >= 2
    && count(array_filter($depDatos['relaciones'], fn($r) => $r['pred'] === 's' . $s0a->id && $r['suc'] === 's' . $s0b->id)) === 1);

// Empuje automático: una actividad que termina después obliga a mover la subactividad y el padre recalcula su envolvente.
// Primero se enlaza con fechas compatibles (la relación se ajusta a lo planeado y no nace en conflicto)
// y después se simula que esa predecesora se mueve más adelante.
$empujeAct = new Model\Actividad(['partida_id' => $ps0->id, 'codigo' => 'SUB.0.2', 'nombre' => 'Actividad que empuja',
    'fecha_inicio' => '2026-11-03', 'fecha_fin' => '2026-11-07', 'duracion_dias' => 5, 'progreso' => 0]);
$empujeAct->id = (int)$empujeAct->guardar()['id'];
\Classes\Dependencias::guardar($pidH, 'a' . $empujeAct->id, 's' . $s0b->id, 'FS', 0);
$empujeAct->fecha_inicio = '2026-11-10'; $empujeAct->fecha_fin = '2026-11-20'; $empujeAct->duracion_dias = 9;
$empujeAct->guardar();
$proy->modo_dependencias = 'automatico';
$proy->guardar();
$previaDep = \Classes\Dependencias::previa($proy);
$ok('la previa detecta el movimiento de la subactividad', count(array_filter($previaDep, fn($c) => $c['id'] === 's' . $s0b->id)) === 1);
$movidasDep = \Classes\Dependencias::aplicar($proy);
$s0b = Model\Subactividad::find((int)$s0b->id);
$as0 = Model\Actividad::find((int)$as0->id);
$ok('aplicar mueve la subactividad y el padre recalcula su fin', $movidasDep > 0 && $s0b->fecha_inicio > '2026-11-16' && $as0->fecha_fin === $s0b->fecha_fin);
$restauradas = \Classes\Dependencias::deshacer($proy);
$s0b = Model\Subactividad::find((int)$s0b->id);
$ok('deshacer restaura la fecha de la subactividad', $restauradas > 0 && $s0b->fecha_inicio === '2026-11-12');
$proy->modo_dependencias = 'apagado';
$proy->guardar();

// XML/POD: viaje de ida y vuelta con subactividades y predecesoras
$xmlPrueba = (new \Classes\Exportadores\MspdiXmlExporter($proy))->setIncluirSubactividades(true)->generar('Prueba-Roundtrip');
$pd = new Model\Proyecto(['codigo' => 'IMP-1', 'nombre' => 'Proyecto importado', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id]);
$pd->id = (int)$pd->guardar()['id'];
$pd->inicializarJornadaDefault();
$preview = \Classes\ProgramaImportador::analizar($xmlPrueba, (int)$pd->id);
$ok('el XML exportado reconoce subactividades', ($preview['resumen']['subactividades'] ?? 0) > 0);
$imp = \Classes\ProgramaImportador::aplicar($preview['token'], $pd);
$ok('la importación crea las subactividades', ($imp['subactividades'] ?? 0) > 0 && count(Model\Subactividad::deProyecto((int)$pd->id)) > 0);
$relsDestino = \Classes\Dependencias::relacionesNodos((int)$pd->id);
$ok('la importación reconstruye las relaciones', count($relsDestino) > 0);
@unlink($xmlPrueba);

// ---- Subactividades ↔ SheetFlow: el vínculo se actualiza en los dos sentidos ----
echo "Subactividades ↔ SheetFlow\n";
$pf = new Model\Partida(['proyecto_id' => $pidH, 'codigo' => 'SUB.2', 'nombre' => 'Partida vinculada a SheetFlow', 'orden' => 903]);
$pf->id = $pf->guardar()['id'];
$asf = new Model\Actividad(['partida_id' => $pf->id, 'codigo' => 'SUB.2.1', 'nombre' => 'Actividad vinculada a SheetFlow',
    'fecha_inicio' => '2026-11-04', 'fecha_fin' => '2026-11-10', 'duracion_dias' => 5, 'progreso' => 0]);
$asf->id = $asf->guardar()['id'];
$sfA = new Model\Subactividad(['actividad_id' => $asf->id, 'nombre' => 'Tramo A', 'fecha_inicio' => '2026-11-04', 'fecha_fin' => '2026-11-06', 'progreso' => 40]);
$sfA->id = $sfA->guardar()['id'];
$sfB = new Model\Subactividad(['actividad_id' => $asf->id, 'nombre' => 'Tramo B', 'fecha_inicio' => '2026-11-07', 'fecha_fin' => '2026-11-10', 'progreso' => 60]);
$sfB->id = $sfB->guardar()['id'];
$asf->recalcularDesdeSubactividades();
[$sh, $sv] = Model\SubactividadHoja::crearParaActividad($asf, $proy, null);
$ok('crea la hoja y el vínculo con la actividad', $sh->id && $sv->id && (int)$sv->hoja_id === (int)$sh->id);
$shd = $sh->contenido();
$ok('la hoja trae una fila por subactividad', count($shd['rows']) === 2 && count($shd['meta']['subactividad']['ids']) === 2);
$roles = [];
foreach ($shd['cols'] as $i => $c) if (!empty($c['rol'])) $roles[$c['rol']] = $i;
$ok('las columnas base llevan su rol y están protegidas', ($roles['nombre'] ?? -1) === 0 && ($roles['progreso'] ?? -1) === 3 && !empty($shd['cols'][0]['fija']));

// Editar A, borrar B, agregar C y una columna extra desde la hoja
$ids = $shd['meta']['subactividad']['ids'];
$rA = array_search((int)$sfA->id, $ids, true);
$rB = array_search((int)$sfB->id, $ids, true);
$shd['rows'][$rA][0] = 'Tramo A editado';
$shd['rows'][$rA][3] = '100';
array_splice($shd['rows'], $rB, 1);
array_splice($ids, $rB, 1);
$shd['cols'][] = ['n' => 'Columna extra'];
foreach ($shd['rows'] as &$fila) $fila[] = 'Ing. X';
unset($fila);
$shd['rows'][] = ['Tramo C', '2026-11-05', '2026-11-08', '25', 'Ing. Y'];
$ids[] = null;
$shd['meta']['subactividad']['ids'] = $ids;
\Classes\Sheetflow::guardarDatos($sh, $shd);

$subsF = Model\Subactividad::deActividad((int)$asf->id);
$porNombre = [];
foreach ($subsF as $s) $porNombre[$s->nombre] = (int)$s->progreso;
$ok('la hoja actualiza, crea y elimina subactividades', $porNombre === ['Tramo A editado' => 100, 'Tramo C' => 25]);
$ok('el avance de la actividad se recalcula desde la hoja', (int)Model\Actividad::find($asf->id)->progreso === 63);
$shd = Model\SheetflowHoja::find((int)$sh->id)->contenido();
$idsF = $shd['meta']['subactividad']['ids'];
$ok('la hoja conserva los ids de las subactividades', in_array((int)$subsF[0]->id, $idsF, true) && in_array((int)$subsF[1]->id, $idsF, true));
$colExtra = array_search('Columna extra', array_column($shd['cols'], 'n'), true);
$ok('la columna extra se queda en SheetFlow', $colExtra !== false && ($shd['rows'][0][$colExtra] ?? null) === 'Ing. X');

// La hoja se queda con los valores ya validados (límite de avance y fechas de respaldo)
$rA2 = array_search((int)$subsF[0]->id, $shd['meta']['subactividad']['ids'], true);
$shd['rows'][$rA2][1] = '';
$shd['rows'][$rA2][2] = '';
$shd['rows'][$rA2][3] = '150';
\Classes\Sheetflow::guardarDatos($sh, $shd);
$shd = Model\SheetflowHoja::find((int)$sh->id)->contenido();
$ok('la hoja se queda con el avance acotado y las fechas de la actividad', $shd['rows'][$rA2][1] === '2026-11-04'
    && $shd['rows'][$rA2][2] === '2026-11-10' && $shd['rows'][$rA2][3] === '100');

// Cambio desde la sección de subactividades y se refleja en la hoja
$sfC = new Model\Subactividad(['actividad_id' => $asf->id, 'nombre' => 'Tramo D', 'fecha_inicio' => '2026-11-09', 'fecha_fin' => '2026-11-10', 'progreso' => 50]);
$sfC->id = $sfC->guardar()['id'];
$asf->recalcularDesdeSubactividades();
$errF = Model\SubactividadHoja::reflejar($asf);
$shd = Model\SheetflowHoja::find((int)$sh->id)->contenido();
$ok('la sección se refleja en la hoja', $errF === null && in_array((int)$sfC->id, $shd['meta']['subactividad']['ids'], true)
    && in_array('Tramo D', array_column($shd['rows'], 0), true));
$ok('la columna extra sigue después de reflejar', in_array('Columna extra', array_column($shd['cols'], 'n'), true));

// Quitar un renglón desde Vplan borra su subactividad y no desalinea los ids
$rC = array_search((int)$subsF[1]->id, $shd['meta']['subactividad']['ids'], true);
$errQ = \Classes\Sheetflow::quitarFila(Model\SheetflowHoja::find((int)$sh->id), (int)$rC);
$ok('quitar un renglón elimina su subactividad y conserva las demás', $errQ === null
    && Model\Subactividad::find((int)$subsF[1]->id) === null && Model\Subactividad::find((int)$sfC->id) !== null);
$shd = Model\SheetflowHoja::find((int)$sh->id)->contenido();
$ok('los ids siguen alineados después de quitar un renglón', in_array((int)$sfC->id, $shd['meta']['subactividad']['ids'], true));

// No se puede dejar sin nombre una subactividad existente; el intento se deshace completo
$shd2 = $shd;
$rD = array_search((int)$sfC->id, $shd2['meta']['subactividad']['ids'], true);
$shd2['rows'][$rD][0] = '';
$falloF = null;
try {
    \Classes\Sheetflow::guardarDatos(Model\SheetflowHoja::find((int)$sh->id), $shd2);
} catch (\RuntimeException $e) {
    $falloF = $e->getMessage();
}
$sfC = Model\Subactividad::find((int)$sfC->id);
$ok('no acepta dejar sin nombre una subactividad y no deja cambios a medias', $falloF !== null && str_contains($falloF, 'sin nombre')
    && $sfC->nombre === 'Tramo D' && (int)$sfC->progreso === 50);

// Desvincular conserva la tabla y las subactividades
Model\SubactividadHoja::desvincular($asf);
$ok('desvincular borra el vínculo pero conserva la hoja', !Model\SubactividadHoja::deActividad((int)$asf->id) && (bool)Model\SheetflowHoja::find((int)$sh->id));
$ok('desvincular conserva las subactividades', count(Model\Subactividad::deActividad((int)$asf->id)) === 2);
$shd = Model\SheetflowHoja::find((int)$sh->id)->contenido();
$ok('la hoja desvinculada ya no tiene ids ni roles', empty($shd['meta']['subactividad']) && empty(array_filter(array_column($shd['cols'], 'rol'))));

// Historial de versiones de la tabla
$hojaVer = Model\SheetflowHoja::find((int)$sh->id);
Model\SheetflowVersion::guardarCopia($hojaVer, null, true);
$vers = Model\SheetflowVersion::deHoja((int)$sh->id);
$ok('el historial guarda una copia de la tabla', count($vers) >= 1);
$verd = $hojaVer->contenido();
$verd['rows'][0][0] = 'Cambio temporal';
\Classes\Sheetflow::guardarDatos($hojaVer, $verd);
$v0 = Model\SheetflowVersion::deHojaId((int)$vers[0]['id'], (int)$sh->id);
\Classes\Sheetflow::guardarDatos(Model\SheetflowHoja::find((int)$sh->id), $v0->contenido());
$ok('restaurar una versión vuelve al contenido guardado', Model\SheetflowHoja::find((int)$sh->id)->contenido()['rows'][0][0] !== 'Cambio temporal');
$ok('el historial conserva la versión anterior al restaurar', count(Model\SheetflowVersion::deHoja((int)$sh->id)) >= 1);

// ---- Hallazgos de IA: fechas relativas, deduplicación, rechazo con motivo y salud ----
echo "Hallazgos de IA (frescura y precisión)\n";
$pi = new Model\Partida(['proyecto_id' => $pidH, 'codigo' => 'IA.1', 'nombre' => 'Partida de auditoría IA', 'orden' => 910]);
$pi->id = $pi->guardar()['id'];
$ai = new Model\Actividad(['partida_id' => $pi->id, 'codigo' => 'IA.1.1', 'nombre' => 'Actividad vencida sin avance',
    'fecha_inicio' => '2026-01-02', 'fecha_fin' => '2026-01-02', 'duracion_dias' => 1, 'progreso' => 0, 'status' => 'no_iniciada', 'hito' => 0, 'fecha_fija' => 0]);
$ai->id = (int)($ai->guardar()['id'] ?? 0);
$sistemaIA = Classes\Inconsistencias::detectarSistema($proy);
$vencida = null;
foreach ($sistemaIA as $h) if (($h['grupo'] ?? '') === 'vencida' && in_array((int)$ai->id, array_map('intval', $h['actividades']), true)) { $vencida = $h; break; }
$ok('la regla «vencida» propone reprogramar desde hoy (no una fecha fija que envejece)', $vencida && ($vencida['solucion']['params']['modo'] ?? '') === 'desde_hoy');
$r1 = Classes\Inconsistencias::guardar($proy, $sistemaIA);
$r2 = Classes\Inconsistencias::guardar($proy, $sistemaIA);
$ok('volver a analizar actualiza el pendiente en vez de duplicarlo', ($r2['actualizados'] ?? 0) > 0 && (int)$r2['nuevos'] === 0);
$filaIA = $db->query("SELECT id, estado FROM inconsistencias WHERE proyecto_id = $pidH AND estado = 'pendiente' AND grupo = 'vencida'
    AND FIND_IN_SET({$ai->id}, REPLACE(REPLACE(actividades_json, '[', ''), ']', '')) ORDER BY id DESC LIMIT 1")->fetch_assoc();
$ok('el hallazgo de la actividad existe y sigue pendiente', (bool)$filaIA && $filaIA['estado'] === 'pendiente');
if ($filaIA) {
    [$okA, $msgA] = Classes\Inconsistencias::aceptar($proy, (int)$filaIA['id']);
    $fechas = $db->query("SELECT fecha_inicio, fecha_fin FROM actividades WHERE id = {$ai->id}")->fetch_assoc();
    $ok('aceptar una fecha relativa la recalcula al día de hoy', $okA && $fechas['fecha_inicio'] >= date('Y-m-d'));
    $ok('el hallazgo aceptado guarda su valor anterior para revertir', (bool)$db->query("SELECT antes_json FROM inconsistencias WHERE id = " . (int)$filaIA['id'])->fetch_row()[0]);
}
$filaIA2 = $db->query("SELECT id FROM inconsistencias WHERE proyecto_id = $pidH AND estado = 'pendiente' ORDER BY id LIMIT 1")->fetch_assoc();
if ($filaIA2) {
    [$okR] = Classes\Inconsistencias::rechazar($pidH, (int)$filaIA2['id'], 'dato_correcto', 'prueba de integración');
    $mot = (string)$db->query("SELECT motivo_rechazo FROM inconsistencias WHERE id = " . (int)$filaIA2['id'])->fetch_row()[0];
    $ok('rechazar exige y guarda el motivo', $okR && $mot === 'dato_correcto');
}
$saludIA = Classes\Inconsistencias::salud($pidH);
$ok('la salud de la revisión calcula precisión y separa accionables de observaciones', isset($saludIA['precision'], $saludIA['accionables'], $saludIA['observaciones']));
$db->query("DELETE FROM actividades WHERE partida_id = {$pi->id}");
$db->query("DELETE FROM partidas WHERE id = {$pi->id}");

// ---------- Órdenes del asistente: preparar no toca nada, confirmar aplica una vez y deshacer deja todo igual ----------
echo "Órdenes del asistente\n";
$sesAntes = $_SESSION;
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Admin CI', 'email' => $u->email, 'rol' => 'admin'];
$po = new Model\Proyecto(['codigo' => 'ORD-1', 'nombre' => 'Órdenes CI', 'fecha_inicio' => date('Y-m-d'), 'fecha_fin' => date('Y-m-d', strtotime('+200 days')), 'usuario_id' => (int)$u->id]);
$po->id = $po->guardar()['id'];
$po->inicializarJornadaDefault();
$po = Model\Proyecto::find((int)$po->id);
$po->modo_dependencias = 'automatico';
$po->guardar();
$oid = (int)$po->id;
$pto = new Model\Partida(['proyecto_id' => $oid, 'codigo' => '1', 'nombre' => 'Obra civil', 'orden' => 1]);
$pto->id = $pto->guardar()['id'];
$base = date('Y-m-d', strtotime('next monday +2 weeks'));
$calO = new Classes\Calendario($oid);
$acts = [];
foreach (['Trazo', 'Zapatas', 'Muros'] as $k => $nom) {
    $x = new Model\Actividad(['partida_id' => $pto->id, 'codigo' => '1.' . ($k + 1), 'nombre' => $nom, 'fecha_inicio' => $base, 'fecha_fin' => $calO->calcularFechaFin($base, 5), 'duracion_dias' => 5, 'progreso' => 0, 'status' => 'no_iniciada', 'hito' => 0, 'fecha_fija' => 0]);
    $acts[$k] = (int)$x->guardar()['id'];
    $base = $calO->sumarHabiles((string)$x->fecha_fin, 1);
}
foreach ([[0, 1], [1, 2]] as [$pr, $su]) $db->query("INSERT INTO actividad_dependencias (proyecto_id, predecesora_id, sucesora_id, tipo, retraso) VALUES ($oid, {$acts[$pr]}, {$acts[$su]}, 'FS', 0)");
$db->query("INSERT INTO materiales (proyecto_id, nombre, marca, cantidad) VALUES ($oid, 'Cemento gris', 'Tolteca', 40)");
$matO = (int)$db->insert_id;
$db->query("INSERT INTO actividad_materiales (actividad_id, material_id) VALUES ({$acts[1]}, $matO)");
$db->query("INSERT INTO restricciones (actividad_id, descripcion, estado, tipo_id) VALUES ({$acts[1]}, 'Falta cimbra', 'activa', (SELECT MIN(id) FROM tipos_restriccion))");
$db->query("INSERT INTO punch_items (proyecto_id, titulo, estado) VALUES ($oid, 'Fisura en muro', 'abierto')");
$fotoO = fn() => Classes\FotoDatos::tomar($oid);
$igual = fn(array $a, array $b) => !Classes\FotoDatos::diferencia($a, $b);
$ordenO = function (string $t, bool $soloMarcados = false) use ($po) {
    $c = Classes\OrdenesIA::contexto($po, $t);
    if ($c['tipo'] !== 'orden') return ['id' => 0, 'pasos' => [], 'tipo' => $c['tipo']];
    return Classes\OrdenesIA::preparar($po, $t, $c['intenciones'], false);
};
$todosN = fn(array $o) => array_column(array_filter($o['pasos'], fn($s) => $s['estado'] === 'lista'), 'n');
$malas = [];
foreach (['recorre 5 días la 1.1', 'pon la 1.1 al 40%', 'pon duración de la 1.1 a 9 días', 'renombra la 1.3 a Muros de block', 'resuelve la restricción de la 1.2 y ponla al 30%', 'la 1.3 depende de la 1.1 con 2 días de espera',
    'quita la dependencia entre 1.1 y 1.2', 'marca como comprado el cemento', 'marca como entregado el cemento', 'cambia la marca del cemento a Cemex', 'vincula el cemento a la 1.3', 'quita el material cemento de la 1.2',
    'agrega una restricción de otro a la 1.3: falta permiso', 'crea punch de severidad alta en la 1.3: muro desplomado', 'cierra el punch de fisura en muro', 'crea un rfi: ¿Qué f\'c lleva la zapata?', 'agrega nota en bitácora: llegó el cemento',
    'marca el ' . date('d/m/Y', strtotime('next wednesday +3 weeks')) . ' como no hábil por mantenimiento'] as $t) {
    $f0 = $fotoO();
    $o = $ordenO($t);
    $f1 = $fotoO();
    $r = $o['id'] ? Classes\OrdenesIA::confirmar($po, $o['id'], $todosN($o)) : ['success' => false];
    $f2 = $fotoO();
    $d = $o['id'] ? Classes\OrdenesIA::deshacer($po, $o['id']) : ['success' => false];
    if (!$igual($f0, $f1) || empty($r['success']) || $igual($f0, $f2) || empty($d['success']) || !$igual($f0, $fotoO())) $malas[] = $t . ' ' . json_encode([$igual($f0, $f1), $r['success'] ?? 0, !$igual($f0, $f2), $d['success'] ?? 0, $igual($f0, $fotoO())]) . ' ' . ($o['pasos'][0]['mensaje'] ?? ($o['tipo'] ?? ''));
}
$ok('18 órdenes: preparar no cambia nada, confirmar aplica y deshacer regresa todo' . ($malas ? "\n         " . implode("\n         ", $malas) : ''), !$malas);
$f0 = $fotoO();
$o = $ordenO('recorre 5 días la 1.1');
$ok('mover en modo automático avisa a cuántas sucesoras arrastra', str_contains($o['pasos'][0]['impacto'] . $o['impacto'], '1.2'));
$finAntes = $db->query("SELECT fecha_fin FROM actividades WHERE id = {$acts[2]}")->fetch_row()[0];
$r = Classes\OrdenesIA::confirmar($po, $o['id'], $todosN($o));
$ok('las sucesoras se recorren al confirmar', !empty($r['success']) && $db->query("SELECT fecha_fin FROM actividades WHERE id = {$acts[2]}")->fetch_row()[0] > $finAntes);
$f1 = $fotoO();
$r = Classes\OrdenesIA::confirmar($po, $o['id'], $todosN($o));
$ok('confirmar dos veces no aplica dos veces', empty($r['success']) && $igual($f1, $fotoO()));
Classes\OrdenesIA::deshacer($po, $o['id']);
$ok('deshacer regresa también las sucesoras', $igual($f0, $fotoO()));
$o = $ordenO('pon la 1.1 al 40% y marca como comprado el cemento');
$db->query("UPDATE actividades SET progreso = 15 WHERE id = {$acts[0]}");
$r = Classes\OrdenesIA::confirmar($po, $o['id'], $todosN($o));
$ok('un dato que cambió después de preparar no se pisa; lo demás sí se aplica', (int)$db->query("SELECT progreso FROM actividades WHERE id = {$acts[0]}")->fetch_row()[0] === 15 && $db->query("SELECT compra FROM materiales WHERE id = $matO")->fetch_row()[0] === 'comprado');
$db->query("UPDATE materiales SET compra = 'pendiente', proveedor = 'Otro' WHERE id = $matO");
$d = Classes\OrdenesIA::deshacer($po, $o['id']);
$ok('deshacer no pisa lo que alguien cambió después', empty($d['success']) && $db->query("SELECT proveedor FROM materiales WHERE id = $matO")->fetch_row()[0] === 'Otro');
$o = $ordenO('cambia la marca del cemento a Moctezuma');
Classes\OrdenesIA::confirmar($po, $o['id'], $todosN($o));
$m = $db->query("SELECT marca, proveedor, cantidad FROM materiales WHERE id = $matO")->fetch_assoc();
$ok('editar solo la marca conserva el resto de la ficha', $m['marca'] === 'Moctezuma' && $m['proveedor'] === 'Otro' && (float)$m['cantidad'] === 40.0);
$o = $ordenO('pon la 1.2 al 50%');
$ok('una restricción activa sigue bloqueando el avance', ($o['pasos'][0]['estado'] ?? '') === 'bloqueada' && !$o['id']);
$o = $ordenO('pon la 1.3 al 20%');
$db->query("UPDATE ia_ordenes SET creado = NOW() - INTERVAL 45 MINUTE WHERE id = " . (int)$o['id']);
$r = Classes\OrdenesIA::confirmar($po, $o['id'], $todosN($o));
$ok('una orden preparada hace más de 30 minutos ya no se aplica', empty($r['success']) && (int)$db->query("SELECT progreso FROM actividades WHERE id = {$acts[2]}")->fetch_row()[0] === 0);
$b = Classes\Consultas::ejecutar($po, 'bloqueos', ['codigo' => '1.2']);
$ok('«por qué no avanza» reúne la restricción y la predecesora sin terminar', str_contains(json_encode($b['filas'], JSON_UNESCAPED_UNICODE), 'Falta cimbra') && str_contains(json_encode($b['filas'], JSON_UNESCAPED_UNICODE), 'Espera a 1.1'));
$ok('consultas de punch, RFI y salud', count(Classes\Consultas::ejecutar($po, 'punch')['filas']) === 1 && Classes\Consultas::ejecutar($po, 'rfi')['filas'] === [] && Classes\Consultas::ejecutar($po, 'salud')['filas'] !== []);
$ok('una pregunta entendida completa no necesita plan del modelo; una que no, sí', Classes\Consultas::rutearClaro($po, '¿qué actividades están atrasadas?')[1] && Classes\Consultas::rutearClaro($po, 'avance de los muros')[0][0][0] === 'actividad' && !Classes\Consultas::rutearClaro($po, 'qué opinó el supervisor de la lluvia')[1]);
$ok('el resumen de IA de Inicio se calcula', is_array(Classes\ResumenIA::datos($po)));
$db->query("DELETE FROM proyectos WHERE id = $oid");
$_SESSION = $sesAntes;

// ---------- Catálogo de conceptos y presupuesto ----------
echo "Catálogo de conceptos\n";
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Admin CI', 'email' => $u->email, 'rol' => $u->rol];
$ok('el esquema del catálogo está completo', Classes\Conceptos::estadoEsquema()['ok']);
$pc = new Model\Partida(['proyecto_id' => (int)$proy->id, 'codigo' => 'CAT.1', 'nombre' => 'Partida del catálogo', 'orden' => 950]);
$rpc = $pc->guardar();
$pc->id = (int)($rpc['id'] ?? 0);
$ac = new Model\Actividad(['partida_id' => $pc->id, 'codigo' => 'CAT.1.1', 'nombre' => 'Actividad del catálogo',
    'fecha_inicio' => '2026-11-02', 'duracion_dias' => 5, 'fecha_fin' => '2026-11-06', 'progreso' => 0]);
$rac = $ac->guardar();
$ac->id = (int)($rac['id'] ?? 0);
$ok('se crea la partida y la actividad de prueba', $pc->id > 0 && $ac->id > 0);
[$o1, $m1, $c1] = Classes\Conceptos::guardar((int)$proy->id, ['partida_id' => $pc->id, 'clave' => 'CI-C1', 'descripcion' => 'Concepto CI', 'unidad' => 'm2', 'cantidad' => 100, 'precio_unitario' => 10]);
$ok('crea un concepto', $o1 && $c1 > 0);
[$o2] = Classes\Conceptos::asignar((int)$proy->id, $ac->id, (int)$c1, 40);
$ok('liga el concepto a una actividad', $o2);
$res = Classes\Conceptos::resumenPartida((int)$proy->id, (int)$pc->id);
$ok('suma, programado y pendiente cuadran', $res['suma'] === 1000.0 && $res['programado'] === 400.0 && $res['pendiente'] === 600.0);
[$o3, $m3] = Classes\Conceptos::asignar((int)$proy->id, $ac->id, (int)$c1, 120);
$ok('pasarse de la cantidad pide motivo', !$o3 && str_contains($m3, 'motivo'));
[$o4] = Classes\Conceptos::asignar((int)$proy->id, $ac->id, (int)$c1, 120, 'Trabajo extra aprobado en campo');
$ok('con motivo se permite el excedido', $o4);
$prov = (float)$GLOBALS['db']->query("SELECT presupuesto FROM costos_partidas WHERE partida_id = {$pc->id}")->fetch_row()[0];
$ok('el presupuesto de la partida sale del catálogo', $prov === 1000.0);
[$cg] = Classes\CargosProyecto::guardar((int)$proy->id, ['indirectos' => 10, 'financiamiento' => 0, 'utilidad' => 5, 'iva' => 16, 'iva_en_bac' => 0]);
$ok('los cargos se guardan y el factor aplica', $cg && abs(Classes\CargosProyecto::factor(Classes\CargosProyecto::deProyecto((int)$proy->id)) - 1.15) < 0.0001);
$GLOBALS['db']->query("DELETE FROM actividades WHERE id = {$ac->id}");
$ok('borrar la actividad quita sus vínculos (FK en cascada)', (int)$GLOBALS['db']->query("SELECT COUNT(*) FROM actividad_conceptos WHERE concepto_id = {$c1}")->fetch_row()[0] === 0);
$GLOBALS['db']->query("DELETE FROM conceptos_obra WHERE id = {$c1}");
$GLOBALS['db']->query("DELETE FROM costos_partidas WHERE partida_id = {$pc->id}");
$GLOBALS['db']->query("DELETE FROM partidas WHERE id = {$pc->id}");
$GLOBALS['db']->query("DELETE FROM proyecto_cargos WHERE proyecto_id = {$proy->id}");

$_SESSION = [];
$ok('sin nadie con sesión no hay usuario que atribuir', !Classes\HistorialCambios::conUsuario());
$antesH = $cuenta();
$ph2 = new Model\Partida(['proyecto_id' => $pidH, 'codigo' => 'HIST.2', 'nombre' => 'Partida sin sesión', 'orden' => 901]);
$ok('lo que escribe el código solo se guarda, pero no se anota', (bool)$ph2->guardar()['resultado'] && $cuenta() === $antesH);
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Historial Prueba', 'email' => $u->email, 'rol' => $u->rol];
$db->query("INSERT INTO auditoria_cambios (proyecto_id, origen, herramienta, evento, estado, accion, resumen, usuario) VALUES ($pidH, 'manual', 'programa', 'modificado', 'pendiente', 'actividades', 'Fila del sistema', '')");
$selH = ['estado' => 'pendiente', 'q' => 'Fila del sistema'];
$ok('una fila vieja sin usuario ya no se cuenta', Classes\HistorialCambios::contar($pidH, $selH) === 0);
$ok('una fila vieja sin usuario ya no aparece en la lista (ni en el Excel/PDF)', Classes\HistorialCambios::listar($pidH, $selH, 1, 10) === []);
$db->query("DELETE FROM auditoria_cambios WHERE proyecto_id = $pidH AND (usuario = 'Historial Prueba' OR resumen = 'Fila del sistema')");
$db->query("DELETE FROM actividades WHERE partida_id = {$ph->id}");
$db->query("DELETE FROM partidas WHERE proyecto_id = $pidH AND codigo IN ('HIST.1', 'HIST.2')");
$_SESSION = [];

// ---------- Sesiones y dispositivos ----------
echo "Sesiones y dispositivos\n";
$ok('la tabla sesiones_usuario existe', \Classes\Sesiones::disponible());
$GLOBALS['db']->query("DELETE FROM sesiones_usuario WHERE usuario_id = " . (int)$u->id);
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36';
$_SERVER['REMOTE_ADDR'] = '203.0.113.77';
$t1 = \Classes\Sesiones::crearWeb((int)$u->id);
$ok('crea una sesión web con token de 64 caracteres', is_string($t1) && strlen($t1) === 64);
$lista = \Classes\Sesiones::listar((int)$u->id, $t1);
$ok('la lista trae la sesión actual marcada', count($lista) === 1 && !empty($lista[0]['actual']) && $lista[0]['dispositivo'] === 'Chrome en Windows');
$ok('tocar mantiene viva la sesión', \Classes\Sesiones::tocar($t1));
$ok('cuenta un dispositivo', \Classes\Sesiones::contar((int)$u->id) === 1);
$t2 = \Classes\Sesiones::crearWeb((int)$u->id);
$ok('dos dispositivos abiertos', is_string($t2) && \Classes\Sesiones::contar((int)$u->id) === 2);
$id2 = 0;
foreach (\Classes\Sesiones::listar((int)$u->id, $t1) as $s) if (empty($s['actual'])) $id2 = (int)$s['id'];
$ok('cerrar la otra sesión la revoca', $id2 > 0 && \Classes\Sesiones::cerrar((int)$u->id, $id2) && !\Classes\Sesiones::tocar($t2));
$ok('cerrar todas las demás deja solo la actual', \Classes\Sesiones::cerrarOtras((int)$u->id, $t1) >= 0 && \Classes\Sesiones::contar((int)$u->id) === 1);
$_SESSION['id'] = (int)$u->id;
$_SESSION['sesion_id'] = $t1;
\Classes\Sesiones::revocarActual();
$ok('logout revoca la sesión actual', !\Classes\Sesiones::tocar($t1) && \Classes\Sesiones::contar((int)$u->id) === 0);
$ok('el panel del administrador lista sesiones activas', is_array(\Classes\Sesiones::listarTodas()) && \Classes\Sesiones::contarTodas() >= 0);
$GLOBALS['db']->query("DELETE FROM sesiones_usuario WHERE usuario_id = " . (int)$u->id);
$_SESSION = [];


// ---------- Asistente: historial y borradores ----------
echo "Asistente: historial y borradores\n";
$ok('las tablas del asistente existen', Classes\Asistente::disponible());
$ok('la tabla de operaciones de la app existe', (bool)$GLOBALS['db']->query("SHOW TABLES LIKE 'app_operaciones'")->fetch_row());
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Admin CI', 'email' => $u->email, 'rol' => 'admin'];
$convAs = Classes\Asistente::crearConversacion((int)$u->id, (int)$proy->id, 'Conversación CI');
$ok('crea una conversación', $convAs > 0);
$m1 = Classes\Asistente::agregarMensaje($convAs, 'user', '¿Cómo va la obra?', ['fuente' => 'test']);
$m2 = Classes\Asistente::agregarMensaje($convAs, 'assistant', 'Va al 45 %.', ['fuente' => 'test']);
$ok('guarda mensajes de usuario y asistente', $m1 > 0 && $m2 > 0);
$msgs = Classes\Asistente::mensajes($convAs);
$ok('recupera el historial en orden', count($msgs) === 2 && $msgs[0]['rol'] === 'user' && $msgs[1]['rol'] === 'assistant');
$convs = Classes\Asistente::conversaciones((int)$u->id, (int)$proy->id, true);
$ok('el administrador ve la conversación con su conteo', count($convs) >= 1 && (int)$convs[0]['mensajes'] === 2);
$bor = Classes\Asistente::crearBorrador((int)$u->id, (int)$proy->id, 'bitacora', ['descripcion' => 'Nota del borrador', 'importancia' => 'alta'], $convAs);
$ok('crea un borrador', $bor > 0);
$ok('el borrador aparece pendiente', count(Classes\Asistente::borradores((int)$u->id, (int)$proy->id, true)) >= 1);
$resBor = Classes\Asistente::aplicarBorrador($bor, (int)$u->id, true);
$ok('aplica el borrador de bitácora y crea el registro', $resBor['ok'] && $resBor['entidad_id'] > 0);
$estadoBor = (string)($GLOBALS['db']->query("SELECT estado FROM asistente_borradores WHERE id = $bor")->fetch_row()[0] ?? '');
$ok('el borrador queda aplicado', $estadoBor === 'aplicado');
$GLOBALS['db']->query("DELETE FROM asistente_mensajes WHERE conversacion_id = $convAs");
$GLOBALS['db']->query("DELETE FROM asistente_borradores WHERE id = $bor");
$GLOBALS['db']->query("DELETE FROM asistente_conversaciones WHERE id = $convAs");
$GLOBALS['db']->query("DELETE FROM bitacora WHERE descripcion = 'Nota del borrador'");
$_SESSION = [];

// ---------- Arrastrar para reordenar y renumerar (partidas, actividades y subactividades) ----------
echo "Programa: arrastrar y renumerar\n";
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Admin CI', 'email' => $u->email, 'rol' => 'admin'];
$proyOrd = new Model\Proyecto(['codigo' => 'CI-ORD', 'nombre' => 'Programa orden', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id]);
$rProyOrd = $proyOrd->guardar();
$proyOrd->id = (int)($rProyOrd['id'] ?? 0);
$proyOrd->inicializarJornadaDefault();
$pidOrd = (int)$proyOrd->id;
$db = $GLOBALS['db'];
$mkPartida = function (string $codigo, string $nombre, int $orden) use ($db, $pidOrd): int {
    $db->query("INSERT INTO partidas (proyecto_id, codigo, nombre, orden) VALUES ($pidOrd, '" . $db->real_escape_string($codigo) . "', '" . $db->real_escape_string($nombre) . "', $orden)");
    return (int)$db->insert_id;
};
$mkActividad = function (int $partidaId, string $codigo, string $nombre, int $orden) use ($db): int {
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin, orden) VALUES ($partidaId, '" . $db->real_escape_string($codigo) . "', '" . $db->real_escape_string($nombre) . "', '2026-11-02', 1, '2026-11-02', $orden)");
    return (int)$db->insert_id;
};
$mkSub = function (int $actividadId, string $nombre, int $orden) use ($db): int {
    $db->query("INSERT INTO subactividades (actividad_id, nombre, fecha_inicio, fecha_fin, orden) VALUES ($actividadId, '" . $db->real_escape_string($nombre) . "', '2026-11-02', '2026-11-02', $orden)");
    return (int)$db->insert_id;
};
if ($pidOrd > 0) {
    $pOa = $mkPartida('1.0', 'Partida A', 1);
    $pOb = $mkPartida('2.0', 'Partida B', 2);
    $aOa1 = $mkActividad($pOa, '1.1', 'Actividad A1', 1);
    $aOa2 = $mkActividad($pOa, '1.2', 'Actividad A2', 2);
    $aOb1 = $mkActividad($pOb, '2.1', 'Actividad B1', 1);
    $sOa1 = $mkSub($aOa1, 'Sub A1-1', 1);
    $sOa2 = $mkSub($aOa1, 'Sub A1-2', 2);
    $est = Classes\Renumeracion::estructura($pidOrd);
    $ok('estructura incluye subactividades con código derivado', count($est) === 2 && ($est[0]['actividades'][0]['subactividades'][1]['codigo'] ?? '') === '1.1.2');
    $huella = Classes\Renumeracion::huella($pidOrd);
    $r = Classes\Renumeracion::mover($pidOrd, $huella, 'p', $pOb, 'p', $pOa, 'antes');
    $ok('mover partida renumera partidas, actividades y subactividades', is_array($r) && ($r['codigos']['p' . $pOb] ?? '') === '1.0' && ($r['codigos']['p' . $pOa] ?? '') === '2.0'
        && ($r['codigos']['a' . $aOb1] ?? '') === '1.1' && ($r['codigos']['a' . $aOa1] ?? '') === '2.1' && ($r['codigos']['s' . $sOa2] ?? '') === '2.1.2');
    $ok('la nueva huella invalida la anterior', is_string(Classes\Renumeracion::mover($pidOrd, $huella, 'p', $pOb, 'p', $pOa, 'despues')));
    if (is_array($r)) {
        $err = Classes\Renumeracion::deshacer($pidOrd, (int)$r['deshacer_id']);
        $e2 = Classes\Renumeracion::estructura($pidOrd);
        $ok('deshacer restaura partidas, códigos y subactividades', $err === '' && $e2[0]['id'] === $pOa && $e2[0]['codigo'] === '1.0'
            && ($e2[0]['actividades'][0]['subactividades'][0]['codigo'] ?? '') === '1.1.1' && ($e2[0]['actividades'][0]['codigo'] ?? '') === '1.1');
    }
    $r2 = Classes\Renumeracion::mover($pidOrd, Classes\Renumeracion::huella($pidOrd), 's', $sOa2, 's', $sOa1, 'antes');
    $ok('mover subactividad reordena y deriva N.M.K', is_array($r2) && ($r2['codigos']['s' . $sOa2] ?? '') === '1.1.1' && ($r2['codigos']['s' . $sOa1] ?? '') === '1.1.2'
        && array_column(Classes\Renumeracion::estructura($pidOrd)[0]['actividades'][0]['subactividades'], 'id') === [$sOa2, $sOa1]);
    $r3 = Classes\Renumeracion::mover($pidOrd, Classes\Renumeracion::huella($pidOrd), 'a', $aOa1, 'p', $pOb, 'dentro');
    $e3 = Classes\Renumeracion::estructura($pidOrd);
    $ok('mover actividad a otra partida actualiza partida y renumera solo las afectadas', is_array($r3) && ($r3['codigos']['a' . $aOa2] ?? '') === '1.1'
        && ($r3['codigos']['a' . $aOa1] ?? '') === '2.2' && ($r3['codigos']['s' . $sOa2] ?? '') === '2.2.1' && !isset($r3['codigos']['p' . $pOa]));
    $ok('una subactividad no se puede mover a otra actividad', is_string(Classes\Renumeracion::mover($pidOrd, Classes\Renumeracion::huella($pidOrd), 's', $sOa2, 'a', $aOa2, 'dentro')));
    $db->query("DELETE FROM proyectos WHERE id = $pidOrd");
} else {
    $ok('proyecto de prueba para orden', false);
}
$_SESSION = [];

// ---------- Curvas de productividad conectadas al parte diario ----------
echo "Curvas de productividad y partes diarios\n";
$db = $GLOBALS['db'];
$ok('la tabla reporte_curvas existe', (bool)$db->query("SHOW TABLES LIKE 'reporte_curvas'")->fetch_row());
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Admin CI', 'email' => $u->email, 'rol' => 'admin'];
$proyCv = new Model\Proyecto(['codigo' => 'CI-CUR', 'nombre' => 'Curvas con partes', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-13', 'usuario_id' => (int)$u->id]);
$proyCv->id = (int)($proyCv->guardar()['id'] ?? 0);
$pidCv = (int)$proyCv->id;
if ($pidCv > 0) {
    $db->query("INSERT INTO partidas (proyecto_id, codigo, nombre, orden) VALUES ($pidCv, 'C1', 'Partida curva', 1)");
    $partCv = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin, orden) VALUES ($partCv, 'C1.1', 'Actividad curva', '2026-11-02', 1, '2026-11-02', 1)");
    $actCv = (int)$db->insert_id;
    $curvaCv = new Model\Curva(['proyecto_id' => $pidCv, 'nombre' => 'Cableado CI', 'cantidad' => 600, 'unidad' => 'm', 'tipo_curva' => 'lineal', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-13']);
    $curvaCv->id = (int)($curvaCv->guardar()['id'] ?? 0);
    $cvId = (int)$curvaCv->id;
    $ok('crea la curva de prueba', $cvId > 0);
    $baseParte = function (array $extra) use ($pidCv, $actCv): array {
        return array_merge(['proyecto' => $pidCv, 'fecha' => '2026-11-10', 'turno' => 'dia', 'actividades' => [$actCv], 'curva_present' => 1], $extra);
    };
    $r1 = \Classes\ParteDiario::guardar($proyCv, $baseParte(['curva_cantidad' => [$cvId => 50]]));
    $ok('guarda el parte con cantidad de curva', !empty($r1['ok']) && (int)$r1['id'] > 0);
    $r2 = \Classes\ParteDiario::guardar($proyCv, $baseParte(['fecha' => '2026-11-12', 'curva_cantidad' => [$cvId => 25.5]]));
    $ok('guarda un segundo parte en la misma semana', !empty($r2['ok']));
    $sumPartes = $curvaCv->realesPartes();
    $ok('los partes se suman por periodo semanal', count($sumPartes) === 1 && abs(($sumPartes[1] ?? 0) - 75.5) < 0.001);
    $serieCv = \Classes\CurvaProductividad::series($curvaCv);
    $ok('la serie de la curva toma la suma de los partes', abs(($serieCv['actual'][1] ?? 0) - 75.5) < 0.001 && ($serieCv['actual_origen'][1] ?? '') === 'partes');
    $curvaCv->guardarReal(1, 100.0);
    $serieCv = \Classes\CurvaProductividad::series($curvaCv);
    $ok('el valor manual reemplaza a la suma de partes', abs(($serieCv['actual'][1] ?? 0) - 100.0) < 0.001 && ($serieCv['actual_origen'][1] ?? '') === 'manual' && abs(($serieCv['actual_partes'][1] ?? 0) - 75.5) < 0.001);
    $curvaCv->guardarReal(1, null);
    $serieCv = \Classes\CurvaProductividad::series($curvaCv);
    $ok('al limpiar el manual vuelve la suma de partes', abs(($serieCv['actual'][1] ?? 0) - 75.5) < 0.001 && ($serieCv['actual_origen'][1] ?? '') === 'partes');
    $curvaCv->fecha_fin = '2026-11-08';
    $curvaCv->guardar();
    $ok('un parte fuera de las fechas actuales de la curva no suma', $curvaCv->realesPartes() === []);
    $curvaCv->fecha_fin = '2026-12-13';
    $curvaCv->guardar();
    $ok('al ampliar de nuevo las fechas la captura vuelve a sumar', abs(($curvaCv->realesPartes()[1] ?? 0) - 75.5) < 0.001);
    $r3 = \Classes\ParteDiario::guardar($proyCv, ['id' => (int)$r1['id'], 'proyecto' => $pidCv, 'fecha' => '2026-11-10', 'turno' => 'dia', 'actividades' => [$actCv], 'comentarios' => 'Sin tocar curvas']);
    $ok('guardar sin la sección de curvas conserva lo capturado', !empty($r3['ok']) && count(\Model\ReporteCurva::deReporte((int)$r1['id'])) === 1);
    $r4 = \Classes\ParteDiario::guardar($proyCv, $baseParte(['fecha' => '2026-12-20', 'curva_cantidad' => [$cvId => 40]]));
    $ok('no acepta capturas de curvas fuera de vigencia', !empty($r4['ok']) && count(\Model\ReporteCurva::deReporte((int)$r4['id'])) === 0);
    $r5 = \Classes\ParteDiario::guardar($proyCv, $baseParte(['id' => (int)$r2['id'], 'fecha' => '2026-11-12', 'curva_cantidad' => [$cvId => '']]));
    $ok('vaciar la cantidad elimina la captura', !empty($r5['ok']) && abs(($curvaCv->realesPartes()[1] ?? 0) - 50.0) < 0.001);
    $db->query("DELETE FROM proyectos WHERE id = $pidCv");
} else {
    $ok('proyecto de prueba para curvas', false);
}
$_SESSION = [];

// ---------- Comparador entre líneas base y línea base activa ----------
echo "Líneas base: comparador A vs B y línea base activa\n";
$db = $GLOBALS['db'];
$ok('la columna activa existe en lineas_base', (bool)$db->query("SHOW COLUMNS FROM lineas_base LIKE 'activa'")->fetch_row());
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Admin CI', 'email' => $u->email, 'rol' => 'admin'];
$proyLb = new Model\Proyecto(['codigo' => 'CI-LBC', 'nombre' => 'Líneas base comparador', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id]);
$proyLb->id = (int)($proyLb->guardar()['id'] ?? 0);
$pidLb = (int)$proyLb->id;
if ($pidLb > 0) {
    $proyLb->inicializarJornadaDefault();
    $db->query("INSERT INTO partidas (proyecto_id, codigo, nombre, orden) VALUES ($pidLb, 'LB1', 'Partida líneas base', 1)");
    $partLb = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin, orden, progreso) VALUES ($partLb, 'LB1.1', 'Actividad que se mueve', '2026-11-02', 5, '2026-11-06', 1, 0)");
    $actLb1 = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin, orden, progreso) VALUES ($partLb, 'LB1.2', 'Actividad que se elimina', '2026-11-09', 3, '2026-11-11', 2, 0)");
    $actLb2 = (int)$db->insert_id;
    $db->query("INSERT INTO materiales (proyecto_id, nombre, unidad, cantidad, fecha_compra_prog, fecha_entrega_prog) VALUES ($pidLb, 'Material LB A', 'pza', 10, '2026-11-02', '2026-11-05')");
    $matLb1 = (int)$db->insert_id;

    $lb1Id = \Classes\LineasBase::capturar($proyLb, 'Programa inicial', '');
    $lb1 = Model\LineaBase::find($lb1Id);
    $ok('la primera línea base queda activa automáticamente', $lb1 && (int)$lb1->activa === 1 && (int)\Classes\LineasBase::activa($pidLb)->id === (int)$lb1Id);

    // Cambios después de la foto inicial: mover actividad, eliminar una, agregar otra y mover materiales
    $db->query("UPDATE actividades SET fecha_inicio = '2026-11-09', fecha_fin = '2026-11-13', duracion_dias = 5 WHERE id = $actLb1");
    $db->query("DELETE FROM actividades WHERE id = $actLb2");
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin, orden, progreso) VALUES ($partLb, 'LB1.3', 'Actividad nueva', '2026-11-16', 2, '2026-11-17', 3, 0)");
    $actLb3 = (int)$db->insert_id;
    $db->query("UPDATE materiales SET fecha_entrega_prog = '2026-11-12' WHERE id = $matLb1");
    $db->query("INSERT INTO materiales (proyecto_id, nombre, unidad, cantidad, fecha_compra_prog, fecha_entrega_prog) VALUES ($pidLb, 'Material LB B', 'pza', 4, '2026-11-10', '2026-11-14')");
    $lb2Id = \Classes\LineasBase::capturar($proyLb, 'Línea base 2', '', true);
    $lb2 = Model\LineaBase::find($lb2Id);
    $ok('capturar con activa cambia la línea base activa', $lb2 && (int)$lb2->activa === 1 && (int)Model\LineaBase::find($lb1Id)->activa === 0);

    $cmpLbs = \Classes\LineasBase::comparar($proyLb, $lb1, $lb2);
    $ok('la comparación entre dos líneas base usa el modo de fotos', ($cmpLbs['modo'] ?? '') === 'lineas' && (int)($cmpLbs['contra']->id ?? 0) === (int)$lb2Id);
    $porAct = [];
    foreach ($cmpLbs['filas'] as $f) if (($f['tipo'] ?? '') === 'actividad') $porAct[(int)$f['actividad_id']] = $f;
    $ok('detecta actividad movida con delta de días hábiles', ($porAct[$actLb1]['estado'] ?? '') === 'movida' && (int)$porAct[$actLb1]['d_inicio'] > 0 && (int)$porAct[$actLb1]['d_fin'] > 0);
    $ok('detecta actividad nueva y eliminada', ($porAct[$actLb3]['estado'] ?? '') === 'nueva' && ($porAct[$actLb2]['estado'] ?? '') === 'eliminada');
    $ok('entre líneas base no se calculan justificaciones OC/material', (int)$cmpLbs['resumen']['oc'] === 0 && (int)$cmpLbs['resumen']['material'] === 0 && (int)$cmpLbs['resumen']['sin_justificar'] === 0);
    $cmpActual = \Classes\LineasBase::comparar($proyLb, $lb1);
    $ok('la comparación contra el programa actual conserva el modo y las justificaciones', ($cmpActual['modo'] ?? '') === 'actual' && $cmpActual['contra'] === null && array_key_exists('sin_justificar', $cmpActual['resumen']));

    $matsEntre = \Classes\LineasBase::materialesEntre($lb1, $lb2);
    $nombresMat = array_column($matsEntre, 'nombre');
    $ok('los materiales comparan fechas y altas entre dos líneas base', in_array('Material LB A', $nombresMat, true) && in_array('Material LB B', $nombresMat, true) && count($matsEntre) === 2);

    $ok('activar valida que la línea base sea del proyecto', !\Classes\LineasBase::activar($pidLb, 999999));
    $ok('activar deja solo una línea base activa', \Classes\LineasBase::activar($pidLb, $lb1Id) && (int)\Classes\LineasBase::activa($pidLb)->id === (int)$lb1Id && (int)Model\LineaBase::find($lb2Id)->activa === 0);
    $ok('la referencia del resumen usa la línea base activa', (int)\Classes\LineasBase::referencia($pidLb)->id === (int)$lb1Id);
    $expPdf = (new \Classes\Exportadores\LineaBasePdfExporter($proyLb))->setLineas($lb1, $lb2)->setSoloCambios(false)->generar('Comparacion-ci');
    $ok('el PDF de comparación se genera segmentado y con páginas', is_file($expPdf) && filesize($expPdf) > 1000 && str_starts_with((string)file_get_contents($expPdf), '%PDF'));
    @unlink($expPdf);
    $expXlsx = (new \Classes\Exportadores\LineaBaseSheetExporter($proyLb))->setLineas($lb1, $lb2)->setSoloCambios(true)->setFormato('xlsx')->generar('Comparacion-ci');
    $hojas = is_file($expXlsx) ? \PhpOffice\PhpSpreadsheet\IOFactory::load($expXlsx)->getSheetNames() : [];
    $ok('el Excel de comparación separa secciones en hojas', in_array('Resumen', $hojas, true) && in_array('Actividades', $hojas, true) && in_array('Materiales', $hojas, true));
    @unlink($expXlsx);
    $db->query("DELETE FROM proyectos WHERE id = $pidLb");
} else {
    $ok('proyecto de prueba para líneas base', false);
}

// ---------- Restricciones avanzadas: tipos, anexos, recordatorios e historial ----------
echo "Restricciones avanzadas: guardado, anexos, recordatorios e historial\n";
$db = $GLOBALS['db'];
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Admin CI', 'email' => $u->email, 'rol' => 'admin'];
$proyR = new Model\Proyecto(['codigo' => 'CI-RESTR', 'nombre' => 'Restricciones CI', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id]);
$proyR->id = (int)($proyR->guardar()['id'] ?? 0);
$pidR = (int)$proyR->id;
$ok('se crea el proyecto de restricciones', $pidR > 0);
if ($pidR > 0) {
    $db->query("INSERT INTO partidas (proyecto_id, codigo, nombre, orden) VALUES ($pidR, 'R1', 'Partida restricciones', 1)");
    $partR = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin, orden, progreso) VALUES ($partR, 'R1.1', 'Actividad restringida', '2026-11-02', 5, '2026-11-06', 1, 0)");
    $actR = (int)$db->insert_id;
    $db->query("INSERT INTO materiales (proyecto_id, nombre, unidad, cantidad, compra) VALUES ($pidR, 'Material R', 'pza', 3, 'pendiente')");
    $matR = (int)$db->insert_id;
    $db->query("INSERT INTO equipo (proyecto_id, nombre, estado) VALUES ($pidR, 'Equipo R', 'operativo')");
    $eqR = (int)$db->insert_id;
    $tipoClima = (int)$db->query("SELECT id FROM tipos_restriccion WHERE clave = 'clima' LIMIT 1")->fetch_row()[0];
    $tipoContrato = (int)$db->query("SELECT id FROM tipos_restriccion WHERE clave = 'contrato' LIMIT 1")->fetch_row()[0];
    $tipoIng = (int)$db->query("SELECT id FROM tipos_restriccion WHERE clave = 'ingenieria' LIMIT 1")->fetch_row()[0];
    $tipoRfi = (int)$db->query("SELECT id FROM tipos_restriccion WHERE clave = 'rfi' LIMIT 1")->fetch_row()[0];
    $tipoMat = (int)$db->query("SELECT id FROM tipos_restriccion WHERE clave = 'material' LIMIT 1")->fetch_row()[0];
    $tipoEq = (int)$db->query("SELECT id FROM tipos_restriccion WHERE clave = 'equipo' LIMIT 1")->fetch_row()[0];
    $ok('los tipos base tienen su clave de comportamiento', $tipoClima && $tipoContrato && $tipoIng && $tipoRfi && $tipoMat && $tipoEq);
    $ok('las tablas nuevas de restricciones existen', (bool)$db->query("SHOW TABLES LIKE 'restriccion_recordatorios'")->fetch_row()
        && (bool)$db->query("SHOW TABLES LIKE 'restriccion_archivos'")->fetch_row()
        && (bool)$db->query("SHOW TABLES LIKE 'restriccion_clima'")->fetch_row()
        && (bool)$db->query("SHOW TABLES LIKE 'restricciones_historial'")->fetch_row());

    // Contrato incompleto: debe rechazarse con mensajes claros
    $rc = new Model\Restriccion(['actividad_id' => $actR, 'fecha' => '2026-11-02']);
    $resMal = \Classes\Restricciones::guardar($proyR, $rc, ['tipo_id' => $tipoContrato, 'descripcion' => 'Contrato incompleto'], [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('contrato sin número, motivo ni dependencia se rechaza', !$resMal['ok'] && count($resMal['errores']) >= 3);

    // Contrato válido con recordatorio (hoy para que aparezca en la campana)
    $hoyDbR = (string)$db->query('SELECT CURDATE()')->fetch_row()[0];
    $rc = new Model\Restriccion(['actividad_id' => $actR, 'fecha' => '2026-11-02']);
    $resC = \Classes\Restricciones::guardar($proyR, $rc, [
        'tipo_id' => $tipoContrato, 'codigo' => 'C-1', 'descripcion' => 'Contrato pendiente',
        'fecha' => $hoyDbR, 'fecha_limite' => date('Y-m-d', strtotime('+5 days')),
        'contrato_numero' => 'CT-CI-1', 'contrato_motivo' => 'Firma pendiente', 'depende_de' => 'cliente',
        'fecha_recordatorio' => $hoyDbR,
    ], [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('contrato válido se guarda con recordatorio', $resC['ok'] && count(\Classes\Restricciones::recordatorios((int)$resC['id'])) === 1);
    $bell = \Classes\Restricciones::recordatoriosPendientes($pidR);
    $ok('el recordatorio aparece en la campana del proyecto', $bell['total'] >= 1 && $bell['items'][0]['rid'] === (int)$resC['id']);

    // Material y equipo vinculados
    $rm = new Model\Restriccion(['actividad_id' => $actR, 'fecha' => date('Y-m-d')]);
    $resM = \Classes\Restricciones::guardar($proyR, $rm, ['tipo_id' => $tipoMat, 'descripcion' => 'Material retrasado', 'material_id' => $matR], [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('restricción de material se guarda y enlaza', $resM['ok'] && (int)Model\Restriccion::find((int)$resM['id'])->material_id === $matR);
    $mapaMat = \Classes\Restricciones::activasPorVinculo($pidR, 'material', [$matR]);
    $ok('el vínculo de material alimenta el icono de Dependencias', isset($mapaMat[$matR]) && count($mapaMat[$matR]) === 1);
    $re = new Model\Restriccion(['actividad_id' => $actR, 'fecha' => date('Y-m-d')]);
    $resE = \Classes\Restricciones::guardar($proyR, $re, ['tipo_id' => $tipoEq, 'descripcion' => 'Equipo detenido', 'equipo_id' => $eqR], [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('restricción de equipo se guarda y enlaza', $resE['ok'] && (int)Model\Restriccion::find((int)$resE['id'])->equipo_id === $eqR);

    // Ingeniería con archivo adjunto
    $pdfTmp = tempnam(sys_get_temp_dir(), 'rci');
    file_put_contents($pdfTmp, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
    $filesR = ['archivos' => ['name' => ['ref.pdf'], 'tmp_name' => [$pdfTmp], 'error' => [UPLOAD_ERR_OK], 'size' => [filesize($pdfTmp)]]];
    $ri = new Model\Restriccion(['actividad_id' => $actR, 'fecha' => date('Y-m-d')]);
    $resI = \Classes\Restricciones::guardar($proyR, $ri, ['tipo_id' => $tipoIng, 'descripcion' => 'Plano pendiente', 'fecha_aviso' => date('Y-m-d')], $filesR, ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $archI = $resI['ok'] ? \Classes\Restricciones::archivos((int)$resI['id']) : [];
    $rutaI = $archI ? \Classes\Restricciones::rutaArchivoSubido($archI[0], $pidR, (int)$resI['id']) : '';
    $ok('ingeniería guarda documento adjunto en su carpeta', $resI['ok'] && count($archI) === 1 && $rutaI && is_file($rutaI));

    // RFI sin documento se rechaza
    $rr = new Model\Restriccion(['actividad_id' => $actR, 'fecha' => date('Y-m-d')]);
    $resRSin = \Classes\Restricciones::guardar($proyR, $rr, ['tipo_id' => $tipoRfi, 'descripcion' => 'RFI sin doc', 'fecha_emision' => date('Y-m-d'), 'fecha_respuesta_esperada' => date('Y-m-d', strtotime('+3 days'))], [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('RFI sin documento ni RFI vinculado se rechaza', !$resRSin['ok'] && str_contains(implode(' ', $resRSin['errores']), 'Adjunta el documento del RFI'));

    // Resolver contrato cancela recordatorios
    $rC = Model\Restriccion::find((int)$resC['id']);
    \Classes\Restricciones::resolver($rC, 'Contrato firmado', ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('resolver cancela los recordatorios pendientes', count(\Classes\Restricciones::recordatorios((int)$resC['id'])) === 0 && Model\Restriccion::find((int)$resC['id'])->estado === 'resuelta');

    // Eliminar ingeniería: borra archivo y recordatorios, conserva historial
    $rI = Model\Restriccion::find((int)$resI['id']);
    \Classes\Restricciones::eliminar($rI, ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $filaHist = $db->query("SELECT * FROM restricciones_historial WHERE restriccion_id = " . (int)$resI['id'] . " ORDER BY id DESC LIMIT 1")->fetch_assoc();
    $ok('eliminar borra anexos y guarda historial con línea de tiempo',
        !Model\Restriccion::find((int)$resI['id']) && $rutaI && !is_file($rutaI)
        && $filaHist && str_contains((string)$filaHist['eventos_json'], 'eliminada')
        && str_contains((string)$filaHist['archivos_json'], 'ref.pdf')
        && (int)$db->query("SELECT COUNT(*) FROM restriccion_archivos WHERE restriccion_id = " . (int)$resI['id'])->fetch_row()[0] === 0);
    $ok('el historial se consulta desde el listado de la herramienta', count(\Classes\Restricciones::listado($pidR)['eliminadas']) === 1);
    @unlink($pdfTmp);

    // ---------- Vplan: restricciones automáticas en rombos y tabla ----------
    echo "Vplan: rombos y tabla de restricciones automáticos\n";
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin, orden, progreso) VALUES ($partR, 'R1.2', 'Actividad Vplan 2', '2026-11-02', 3, '2026-11-04', 2, 0)");
    $actV2 = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin, orden, progreso) VALUES ($partR, 'R1.3', 'Actividad Vplan 3', '2026-11-05', 3, '2026-11-09', 3, 0)");
    $actV3 = (int)$db->insert_id;
    $planoCi = 'ci_vplan_' . bin2hex(random_bytes(4)) . '.png';
    @copy(__DIR__ . '/../public/build/img/pwa/icon-192.png', \Classes\Imagenes::CARPETA_VPLAN . '/' . $planoCi);
    $lamA = 0; $lamB = 0; $lamC = 0;
    foreach ([['Lámina CI A', [$actV2, $actV3]], ['Lámina CI B', [$actV2]], ['Lámina CI C', [$actV3]]] as $i => [$titulo, $acts]) {
        $db->query("INSERT INTO vplan_laminas (proyecto_id, titulo, plano, orden) VALUES ($pidR, '$titulo', '$planoCi', " . ($i + 1) . ")");
        $lid = (int)$db->insert_id;
        if ($i === 0) $lamA = $lid; elseif ($i === 1) $lamB = $lid; else $lamC = $lid;
        $cfgL = json_encode(['fuentes' => [['partida' => $partR, 'actividades' => $acts]], 'seq' => 'continuo', 'subactividades' => false], JSON_UNESCAPED_UNICODE);
        $db->query("INSERT INTO vplan_bloques (lamina_id, tipo, x, y, w, h, z, config_json) VALUES ($lid, 'tareas', 5, 5, 90, 40, 0, '" . $db->real_escape_string($cfgL) . "')");
        $db->query("INSERT INTO vplan_bloques (lamina_id, tipo, x, y, w, h, z, config_json) VALUES ($lid, 'plano', 5, 50, 90, 45, 1, '{}')");
    }
    $restriccionesDeLamina = fn(int $lid): array => array_values(array_filter(Model\VplanLamina::find($lid)->tablas(), fn($t) => $t->tipo === 'restricciones'));
    $rombosDeLamina = function (int $lid): array {
        $d = json_decode((string)Model\VplanLamina::find($lid)->marcas_json, true) ?: [];
        return array_values(array_filter($d['shapes'] ?? [], fn($s) => is_array($s) && ($s['type'] ?? '') === 'restr' && !empty($s['restr_id'])));
    };
    $rv1 = new Model\Restriccion(['actividad_id' => $actV2, 'fecha' => date('Y-m-d')]);
    $resV1 = \Classes\Restricciones::guardar($proyR, $rv1, ['tipo_id' => $tipoMat, 'descripcion' => 'Vplan R1', 'material_id' => $matR], [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $idRV1 = (int)($resV1['id'] ?? 0);
    $ok('alta de restricción agrega rombo y tabla automática en todas las láminas que muestran la actividad', $resV1['ok'] && $idRV1 > 0
        && count($rombosDeLamina($lamA)) === 1 && count($rombosDeLamina($lamB)) === 1 && count($rombosDeLamina($lamC)) === 0
        && count($restriccionesDeLamina($lamA)) === 1 && count($restriccionesDeLamina($lamB)) === 1 && count($restriccionesDeLamina($lamC)) === 0);
    $ok('el rombo automático queda vinculado y numerado como la tabla', (function () use ($lamA, $idRV1, $proyR) {
        $r = $GLOBALS['db']->query("SELECT marcas_json FROM vplan_laminas WHERE id = $lamA")->fetch_assoc();
        $shapes = json_decode((string)$r['marcas_json'], true)['shapes'] ?? [];
        return count($shapes) === 1 && (int)$shapes[0]['restr_id'] === $idRV1 && (int)$shapes[0]['n'] === 1 && !empty($shapes[0]['restr_auto'])
            && count(\Classes\Vplan::datos(Model\VplanLamina::find($lamA), $proyR)['marcasDinamicas']['marcas']) === 1;
    })());
    $ok('la tabla automática queda marcada como del sistema', (int)($restriccionesDeLamina($lamB)[0]->auto_generada ?? 0) === 1);
    $tbB = $restriccionesDeLamina($lamB)[0];
    $tbB->guardarFilas([['descripcion' => 'Renglón manual Vplan']]);

    $rv2 = new Model\Restriccion(['actividad_id' => $actV3, 'fecha' => date('Y-m-d')]);
    $resV2 = \Classes\Restricciones::guardar($proyR, $rv2, ['tipo_id' => $tipoMat, 'descripcion' => 'Vplan R2', 'material_id' => $matR], [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $idRV2 = (int)($resV2['id'] ?? 0);
    $numsA = array_map(fn($s) => (int)$s['n'], $rombosDeLamina($lamA));
    sort($numsA);
    $ok('la numeración de los rombos por lámina coincide con sus restricciones activas', $resV2['ok'] && $numsA === [1, 2] && count($rombosDeLamina($lamC)) === 1 && count($restriccionesDeLamina($lamC)) === 1);
    $htmlV = (function () use ($lamA, $proyR) {
        $datosV = \Classes\Vplan::datos(Model\VplanLamina::find($lamA), $proyR);
        extract($datosV + ['proyecto' => $proyR, 'lamina' => Model\VplanLamina::find($lamA), 'puedeEditar' => false, 'modoDiseno' => false]);
        ob_start();
        include __DIR__ . '/../views/vplan/_hoja.php';
        return (string)ob_get_clean();
    })();
    $ok('la vista de la lámina dibuja los rombos vinculados como capa dinámica', str_contains($htmlV, 'vp-marcas-vivas') && substr_count($htmlV, 'class="vp-mv"') === 2);

    $rV1 = Model\Restriccion::find($idRV1);
    \Classes\Restricciones::resolver($rV1, 'Resuelta en prueba', ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $r1A = $rombosDeLamina($lamA);
    $ok('resolver retira el rombo y renumera; la tabla con renglón manual se conserva', count($r1A) === 1 && (int)$r1A[0]['restr_id'] === $idRV2 && (int)$r1A[0]['n'] === 1
        && count($rombosDeLamina($lamB)) === 0 && count($restriccionesDeLamina($lamB)) === 1
        && count($restriccionesDeLamina($lamA)) === 1);

    $rV1 = Model\Restriccion::find($idRV1);
    $resReabrir = \Classes\Restricciones::guardar($proyR, $rV1, ['tipo_id' => $tipoMat, 'descripcion' => 'Vplan R1', 'material_id' => $matR, 'estado' => 'activa'], [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('reabrir la restricción vuelve a poner su rombo', $resReabrir['ok'] && count($rombosDeLamina($lamB)) === 1 && count($rombosDeLamina($lamA)) === 2);
    $pdfV = (new \Classes\Exportadores\VplanPdfExporter($proyR))->setLaminas([$lamB])->generar('Vplan-ci');
    $ok('Vplan: el PDF de una lámina con rombos dinámicos se genera', is_file($pdfV) && str_starts_with((string)file_get_contents($pdfV), '%PDF'));
    @unlink($pdfV);

    // ---------- Vplan: versiones, papelera, imágenes sin uso y marcadores vivos ----------
    echo "Vplan: versiones, papelera y marcadores vivos\n";
    $L = fn(int $id) => Model\VplanLamina::find($id);
    $ok('la migración de seguridad del Vplan está en el esquema', Model\VplanLamina::conSeguridad());
    $vA = (string)$L($lamA)->version_marcas;
    $ok('quien guarda primero gana y el segundo recibe conflicto', $L($lamA)->reservarVersion('marcas', $vA) === (int)$vA + 1 && $L($lamA)->reservarVersion('marcas', $vA) === null);
    $ok('forzar reemplaza y el diseño lleva su propia versión', $L($lamA)->reservarVersion('marcas', $vA, true) === (int)$vA + 2 && (int)$L($lamA)->version_diseno === 1);
    \Classes\Vplan::asegurarRestricciones($L($lamA), $proyR);
    $ok('los rombos automáticos no suben la versión', (int)$L($lamA)->version_marcas === (int)$vA + 2);

    $db->query("INSERT INTO punch_items (proyecto_id, titulo, estado) VALUES ($pidR, 'Punch vivo', 'abierto')");
    $punchV = (int)$db->insert_id;
    $lv = $L($lamA);
    $mv = json_decode((string)$lv->marcas_json, true);
    $mv['shapes'][] = ['id' => 'viv1', 'type' => 'vivo', 'refTipo' => 'punch', 'refId' => $punchV, 'x' => 50, 'y' => 60, 'size' => 20, 'layer' => 'z'];
    $vivos = \Classes\MarcadoresVivos::deMarcas($pidR, $mv);
    $ok('un marcador vivo trae la clave y el color de su punch', count($vivos) === 1 && $vivos[0]['texto'] === 'P' . $punchV && $vivos[0]['color'] === '#dc2626');
    $ok('se dibuja en la vista y en el PDF', str_contains(\Classes\MarcadoresVivos::svg($vivos, 100, 100), 'P' . $punchV) && str_starts_with(\Classes\Exportadores\VplanPdfExporter::vivo($vivos[0]), 'data:image/png'));
    $ok('en una capa oculta no se dibuja', \Classes\MarcadoresVivos::deMarcas($pidR, ['layers' => [['id' => 'z', 'visible' => false]]] + $mv) === []);

    $h1 = \Classes\Vplan::huella($L($lamA), $proyR);
    $ok('la huella no cambia sola', $h1 === \Classes\Vplan::huella($L($lamA), $proyR));
    $nodoH = \Classes\Vplan::datos($L($lamA), $proyR)['tareas'][0]['actividad'];
    $db->query("UPDATE actividades SET nombre = CONCAT(nombre, ' *') WHERE id = " . (int)$nodoH->id);
    (new ReflectionProperty(\Classes\Vplan::class, 'actividadesDe'))->setValue(null, []);   // en la web cada consulta es otra petición
    $ok('la huella cambia con el nombre de una tarea', $h1 !== \Classes\Vplan::huella($L($lamA), $proyR));

    $suelto = bin2hex(random_bytes(16)) . '.png';
    $usado = bin2hex(random_bytes(16)) . '.png';
    foreach ([$suelto, $usado] as $f) file_put_contents(\Classes\Imagenes::CARPETA_VPLAN . '/' . $f, 'x');
    \Classes\VplanArchivos::soltar($pidR, [$suelto, $usado]);
    $db->query("UPDATE vplan_laminas SET simbologia = '$usado' WHERE id = $lamB");
    \Classes\VplanArchivos::limpiar();
    $ok('una imagen recién quitada no se borra', is_file(\Classes\Imagenes::CARPETA_VPLAN . '/' . $suelto));
    $db->query('UPDATE vplan_archivos_sueltos SET desde = NOW() - INTERVAL 8 DAY');
    \Classes\VplanArchivos::limpiar();
    $ok('a los 7 días se borra la que nadie usa y se respeta la que sí', !is_file(\Classes\Imagenes::CARPETA_VPLAN . '/' . $suelto) && is_file(\Classes\Imagenes::CARPETA_VPLAN . '/' . $usado));

    // Filtro de la tabla de tareas, línea base y ruta crítica
    $VT = \Classes\VplanTareas::class;
    $ok('el filtro se sanea y vacío no filtra', $VT::filtro(['filtro' => ['estados' => ['no_iniciada', 'en_proceso', 'completada', 'x'], 'periodo' => 'ayer', 'atrasadas' => 1, 'responsable' => ' ']]) === []
        && $VT::filtro(['filtro' => ['estados' => ['completada', ['x']], 'periodo' => 'semanas', 'semanas' => 99, 'critica' => 1]]) === ['estados' => ['completada'], 'periodo' => 'semanas', 'semanas' => 12, 'critica' => true]);
    $ok('las semanas van de lunes a domingo desde la fecha dada', $VT::periodo(['periodo' => 'semana'], '2026-12-27') === ['2026-12-21', '2026-12-27'] && $VT::periodo(['periodo' => 'proxima'], '2026-12-28') === ['2027-01-04', '2027-01-10']
        && $VT::periodo(['periodo' => 'semanas', 'semanas' => 2], '2026-12-30') === ['2026-12-28', '2027-01-10'] && $VT::periodo(['periodo' => 'mes'], '2026-02-10') === ['2026-02-01', '2026-02-28']);
    $blT = array_values(array_filter($L($lamA)->bloques(), fn($b) => $b->tipo === 'tareas'))[0];
    $cfgT = $blT->config();
    $sinF = \Classes\Vplan::datos($L($lamA), $proyR);
    $nodosV = fn($d) => array_merge(...array_values(array_map(fn($t) => array_merge([], ...array_map(fn($g) => array_map(fn($x) => $VT::nodo($x['actividad']), $g['tareas']), $t['grupos'])), $d['porBloque'])));
    $antesF = $nodosV($sinF);
    $rombosF = json_encode($rombosDeLamina($lamA));
    $ponerFiltro = function (array $f) use ($blT, $cfgT, $L, $lamA) { $blT->setConfig($cfgT + ['filtro' => $f]); $blT->guardar(); \Classes\VplanTareas::olvidar(); };
    $db->query("UPDATE actividades SET progreso = 100, status = 'completada' WHERE id = $actV2");
    (new ReflectionProperty(\Classes\Vplan::class, 'actividadesDe'))->setValue(null, []);
    $base100 = \Classes\Vplan::datos($L($lamA), $proyR);
    $ponerFiltro(['estados' => ['no_iniciada', 'en_proceso']]);
    $conF = \Classes\Vplan::datos($L($lamA), $proyR);
    $ok('el filtro esconde el renglón pero conserva la huella de colores y las ligas del plano', in_array("a$actV2", $antesF, true) && !in_array("a$actV2", $nodosV($conF), true) && $conF['hash'] === $base100['hash'] && count($conF['tareas']) === count($sinF['tareas']));
    \Classes\Vplan::asegurarRestricciones($L($lamA), $proyR);
    $ids = fn($r) => array_map(fn($s) => [$s['restr_id'], $s['x'], $s['y']], $r);
    $ok('sincronizar con el filtro puesto no borra ni mueve los rombos guardados', $ids($rombosDeLamina($lamA)) === $ids(json_decode($rombosF, true)));
    $pintados = array_column($conF['marcasDinamicas']['marcas'], 'restr_id');
    $ok('el rombo de una tarea escondida no se pinta y la lista es la misma en tabla y plano', !in_array($idRV1, $pintados, true) && count($pintados) === count($conF['restricciones']) && $pintados !== []);
    $ponerFiltro(['restriccion' => true]);
    $ok('filtrar por restricción activa', ($n = $nodosV(\Classes\Vplan::datos($L($lamA), $proyR))) !== [] && in_array("a$actV2", $n, true) && count($n) < count($antesF) + 1);
    $aF = Model\Actividad::find($actV3);
    $db->query("UPDATE actividades SET fecha_inicio = '2031-03-04', fecha_fin = '2031-03-06' WHERE id = $actV3");
    (new ReflectionProperty(\Classes\Vplan::class, 'actividadesDe'))->setValue(null, []);
    $ponerFiltro(['periodo' => 'semana']);
    $ok('en el PDF el periodo se cuenta desde la fecha de emisión', $nodosV(\Classes\Vplan::datos($L($lamA), $proyR, null, '2031-03-07')) === ["a$actV3"] && !in_array("a$actV3", $nodosV(\Classes\Vplan::datos($L($lamA), $proyR)), true));
    $ponerFiltro(['responsable' => 'nadie con este nombre']);
    $vacia = \Classes\Vplan::datos($L($lamA), $proyR);
    $ok('sin resultados la tabla conserva título y color', $nodosV($vacia) === [] && array_values($vacia['porBloque'])[0]['titulo'] === array_values($sinF['porBloque'])[0]['titulo'] && $vacia['colorTabla'] === $sinF['colorTabla']);
    $blT->setConfig($cfgT); $blT->guardar();
    $lbV = \Classes\LineasBase::capturar($proyR, 'LB Vplan', '', true);
    $db->query("UPDATE actividades SET fecha_fin = '2031-03-11' WHERE id = $actV3");
    $VT::olvidar();
    $a3 = Model\Actividad::find($actV3);
    $ok('línea base y variación en días hábiles', $VT::valor('lb_fin', $a3, $proyR)['texto'] === '06/03/31' && ($va = $VT::valor('variacion', $a3, $proyR))['raw'] === 3 && $va['mal'] && $va['texto'] === '+3 d');
    $db->query("UPDATE actividades SET fecha_inicio = '{$aF->fecha_inicio}', fecha_fin = '{$aF->fecha_fin}' WHERE id = $actV3");
    $db->query("UPDATE actividades SET progreso = 0, status = 'no_iniciada' WHERE id = $actV2");
    \Classes\LineasBase::eliminar($pidR, (int)$lbV);
    $db->query("DELETE FROM actividad_dependencias WHERE proyecto_id = $pidR");
    $db->query("UPDATE proyectos SET modo_dependencias = 'informativo' WHERE id = $pidR");
    $db->query("INSERT INTO actividad_dependencias (proyecto_id, predecesora_id, sucesora_id) VALUES ($pidR, $actV2, $actV3)");
    $VT::olvidar();
    $hV = $VT::holguras(Model\Proyecto::find($pidR));
    $ok('ruta crítica y holgura salen de las dependencias', ($hV["a$actV3"]['critica'] ?? false) === true && isset($hV["a$actV2"]) && $VT::valor('critica', $a3, $proyR)['texto'] === 'Sí');
    $db->query("DELETE FROM actividad_dependencias WHERE proyecto_id = $pidR");
    $VT::olvidar();
    $ok('sin dependencias esas columnas quedan vacías', $VT::valor('holgura', $a3, $proyR)['texto'] === '');
    (new ReflectionProperty(\Classes\Vplan::class, 'actividadesDe'))->setValue(null, []);

    // Marcas ligadas a tareas y registro desde un punto del plano
    $zn = $VT::zonas(json_encode(['layers' => [['id' => 'o', 'visible' => false]], 'shapes' => [
        ['id' => 'a', 'type' => 'rect', 'x' => 5, 'y' => 6, 'w' => 10, 'h' => 8, 'actividad_id' => 7],
        ['id' => 'b', 'type' => 'line', 'x' => 0, 'y' => 0, 'points' => [0, 0, 9, 9], 'material' => ['items' => [['tipo' => 'subactividad', 'id' => 3], ['tipo' => 'actividad', 'id' => 7]]]],
        ['id' => 'c', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 5, 'h' => 5, 'actividad_id' => 7, 'layer' => 'o'], ['id' => 'd', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 5, 'h' => 5]]]), 100, 50, ['a7' => 'Muro <1>']);
    $ok('las marcas ligadas dan su zona; las sueltas y las de capas ocultas no', substr_count($zn, '<g ') === 2 && str_contains($zn, 'data-nodos="a7"') && str_contains($zn, 'data-nodos="s3 a7"') && str_contains($zn, 'Muro &lt;1&gt;'));
    $_SESSION['rol'] = 'admin';
    $verAntes = (int)$L($lamA)->version_marcas;
    $pt = \Classes\VplanPunto::crear($proyR, $L($lamA), $L($lamA), 'punch', 0.5, 0.25, ['texto' => 'Punch desde el plano', 'severidad' => 'alta', 'actividad_id' => (string)$actV2], null);
    $mk = json_decode((string)$L($lamA)->marcas_json, true);
    $fin1 = end($mk['shapes']);
    $ok('un punch desde el plano deja su marcador en el punto y sube la versión', $pt['ok'] && $fin1['type'] === 'vivo' && $fin1['refTipo'] === 'punch' && abs($fin1['x'] - $mk['w'] / 2) < 1 && abs($fin1['y'] - $mk['h'] / 4) < 1 && (int)$L($lamA)->version_marcas === $verAntes + 1 && $pt['version'] === $verAntes + 1 && $pt['vivo']['item']['id'] === $fin1['refId']);
    $nPu = (int)$db->query("SELECT MAX(id) FROM punch_items WHERE proyecto_id = $pidR")->fetch_row()[0];
    [, , $idPu] = \Classes\Punch::guardar($pidR, ['titulo' => 'Punch con historial']);
    $ok('crear un punch devuelve su id, no el del historial', \Classes\HistorialCambios::observa('punch_items') && $fin1['refId'] === $nPu && $idPu === (int)$db->query("SELECT id FROM punch_items WHERE titulo = 'Punch con historial'")->fetch_row()[0]);
    $tipoOtro = (int)\Classes\VplanPunto::tiposRestriccion()[0]->id;
    $nR = count($rombosDeLamina($lamA));
    $pr = \Classes\VplanPunto::crear($proyR, $L($lamA), $L($lamA), 'restriccion', 0.8, 0.9, ['texto' => 'Falta andamio', 'tipo_id' => (string)$tipoOtro, 'actividad_id' => (string)$actV2], null);
    $rA = $rombosDeLamina($lamA);
    $nuevoR = $rA ? end($rA) : [];
    $ok('una restricción usa su rombo numerado en el punto, sin duplicarlo', $pr['ok'] && count($rA) === $nR + 1 && abs(($nuevoR['x'] ?? 0) - $mk['w'] * 0.8) < 1 && !empty($nuevoR['restr_auto']) && $pr['marca']['id'] === $nuevoR['id']);
    \Classes\Restricciones::eliminar(Model\Restriccion::find((int)$nuevoR['restr_id']), ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('los datos que faltan no crean nada', !\Classes\VplanPunto::crear($proyR, $L($lamA), $L($lamA), 'punch', 0, 0, ['texto' => ''], null)['ok'] && !\Classes\VplanPunto::crear($proyR, $L($lamA), $L($lamA), 'evidencia', 0, 0, ['actividad_id' => (string)$actV2], null)['ok']
        && !\Classes\VplanPunto::crear($proyR, $L($lamA), $L($lamA), 'restriccion', 0, 0, ['texto' => 'x', 'tipo_id' => (string)$tipoMat, 'actividad_id' => (string)$actV2], null)['ok'] && (int)$L($lamA)->version_marcas === $verAntes + 2);

    // Respaldo por proyecto: ninguna tabla con proyecto_id puede quedar a medias (las láminas sin simbología propia no se respaldaban)
    $rp = new ReflectionClass(\Classes\RespaldoProyecto::class);
    $esqR = $rp->getMethod('esquema')->invoke(null);
    $directas = array_column($db->query("SELECT DISTINCT table_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND referenced_table_name = 'proyectos'")->fetch_all(), 0);
    // Fase 4: plantillas, lote, aplicar diseño, recovery por bloque, notas y medidas
    $PL = \Classes\VplanPlantillas::class;
    $orig = $L($lamA);
    [$plId] = $PL::guardar($orig, 'Plantilla CI', 'Admin CI');
    $foto = $PL::origen($proyR, "plantilla:$plId");
    $partCi = (int)$db->query("SELECT MIN(id) FROM partidas WHERE proyecto_id = $pidR")->fetch_row()[0];
    $paqCi = new Model\VplanPaquete(['proyecto_id' => $pidR, 'nombre' => 'Vplan CI', 'orden' => 9]);
    $paqCi->id = $paqCi->guardar()['id'];
    $nLam = (int)$db->query('SELECT COUNT(*) FROM vplan_laminas')->fetch_row()[0];
    $lote = $PL::lote($proyR, $paqCi, $foto, $PL::items($proyR, [$partCi, 99999999], "Nivel CI\n\n"), 'CI', false);
    $nuevaP = $L($lote['ids'][0]);
    $tar = array_values(array_filter($nuevaP->bloques(), fn($b) => $b->tipo === 'tareas'));
    $ok('el lote crea una lámina por partida y por nombre, sin plano y con la partida en su tabla', $plId && $lote['ok'] && count($lote['ids']) === 2 && !$nuevaP->plano && (!$tar || $tar[0]->config()['fuentes'][0]['partida'] === $partCi));
    $ok('las tablas del lote son copias propias', !array_intersect(array_map(fn($t) => (int)$t->id, $nuevaP->tablas()), array_map(fn($t) => (int)$t->id, $orig->tablas())));
    $malo = $foto;
    $malo['bloques'][] = ['tipo' => str_repeat('x', 60), 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1, 'config' => []];
    $ok('si una lámina del lote falla no queda ninguna', !$PL::lote($proyR, $paqCi, $malo, [['titulo' => 'A'], ['titulo' => 'B']], '', false)['ok'] && (int)$db->query('SELECT COUNT(*) FROM vplan_laminas')->fetch_row()[0] === $nLam + 2);
    $marcasA = json_decode((string)$orig->marcas_json, true)['shapes'] ?? null;
    $tablasA = array_map(fn($t) => (int)$t->id, $orig->tablas());
    $apl = $PL::aplicar($PL::foto($nuevaP), $L($lamA), $proyR, ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $trasA = $L($lamA);
    $ok('aplicar un diseño conserva plano, marcas y tablas y deja copia para volver', $apl['ok'] && $trasA->plano === $orig->plano && count(json_decode((string)$trasA->marcas_json, true)['shapes'] ?? []) === count($marcasA ?? [])
        && !array_diff($tablasA, array_map(fn($t) => (int)$t->id, $trasA->tablas())) && (int)$db->query("SELECT COUNT(*) FROM vplan_revisiones WHERE lamina_id = $lamA AND tipo = 'respaldo'")->fetch_row()[0] > 0);
    foreach ($lote['ids'] as $x) $L($x)->eliminar();
    $ok('borrar la plantilla no toca las láminas', $PL::eliminar($pidR, $plId) && !$PL::eliminar($pidR, $plId) && (bool)$L($lamA));

    $nt = new Model\VplanNota(['lamina_id' => $lamA, 'descripcion' => 'Nota CI', 'fecha' => date('Y-m-d H:i:s')]);
    $nt->id = $nt->guardar()['id'];
    $ok('una nota sin seguimiento no pide nada', Model\VplanNota::find((int)$nt->id)->estado === 'nota' && !isset(\Classes\Seguimiento::pendientes($pidR)['vplan_nota:' . $nt->id]));
    [$sg, $sgE] = Model\VplanNota::seguimientoDe(['fecha_limite' => date('Y-m-d', strtotime('-2 days')), 'responsable' => 'Residente', 'plano_id' => '0', 'punto_x' => '0.5', 'punto_y' => '3'], [0]);
    $nt->guardarSeguimiento($sg, 'Admin CI');
    $db->query("UPDATE vplan_laminas SET visible = 1 WHERE id = $lamA");
    $ok('con fecha límite queda pendiente y vencida entra en Seguimiento', $sgE === '' && $sg['estado'] === 'pendiente' && $sg['punto_y'] === 1.0 && (\Classes\Seguimiento::pendientes($pidR)['vplan_nota:' . $nt->id]['responsable_origen'] ?? '') === 'Residente');
    $db->query("UPDATE vplan_laminas SET visible = 0 WHERE id = $lamA");
    $oculta = isset(\Classes\Seguimiento::pendientes($pidR)['vplan_nota:' . $nt->id]);
    $db->query("UPDATE vplan_laminas SET visible = 1 WHERE id = $lamA");
    $nt->guardarSeguimiento(['estado' => 'resuelta']);
    $ok('las de láminas ocultas y las resueltas no aparecen', !$oculta && !isset(\Classes\Seguimiento::pendientes($pidR)['vplan_nota:' . $nt->id]));
    $ok('la fecha límite y el plano se validan', Model\VplanNota::seguimientoDe(['fecha_limite' => '2026-02-31'], [0])[1] !== '' && Model\VplanNota::seguimientoDe(['plano_id' => '9', 'punto_x' => '0', 'punto_y' => '0'], [0])[0]['plano_id'] === null);
    $nt->eliminar();
    $db->query("UPDATE vplan_laminas SET visible = {$orig->visible} WHERE id = $lamA");
    // Fase 5: QR, enlace del cliente y descargas
    $db->query("DELETE FROM vplan_revisiones WHERE lamina_id = $lamA AND tipo = 'emitida'");
    $QR = \Classes\VplanQr::class;
    $datosQr = function (string $u) { parse_str((string)parse_url($u, PHP_URL_QUERY), $x); return [(int)$x['r'], $x['v'], $x['d']]; };
    $q0 = $datosQr($QR::url($L($lamA)));
    $n0 = $QR::estado($L($lamA), ...$q0)['nivel'];
    $rA = \Classes\VplanRevisiones::emitir($L($lamA), $proyR, 'QR-A', '', ['id' => (int)$u->id, 'nombre' => 'CI']);
    $q1 = $datosQr($QR::url($L($lamA)));
    $n1 = [$QR::estado($L($lamA), ...$q0)['nivel'], $QR::estado($L($lamA), ...$q1)['nivel']];
    $L($lamA)->reservarVersion('diseno', '', true);
    $q2 = $datosQr($QR::url($L($lamA)));
    $n2 = [$QR::estado($L($lamA), ...$q1), $QR::estado($L($lamA), ...$q2)['nivel']];
    \Classes\VplanRevisiones::emitir($L($lamA), $proyR, 'QR-B', '', ['id' => (int)$u->id, 'nombre' => 'CI']);
    $n3 = $QR::estado($L($lamA), ...$q1);
    $ok('el QR distingue la hoja al día, la vigente, la que lleva cambios sin emitir y la revisión vieja', $rA['ok'] && $n0 === 'info' && $n1 === ['aviso', 'ok'] && $n2[0]['nivel'] === 'ok' && str_contains($n2[0]['texto'], 'sin emitir') && $n2[1] === 'aviso'
        && $n3['nivel'] === 'aviso' && str_contains($n3['texto'], 'QR-A') && $n3['revision']->codigo === 'QR-B', json_encode([$n0, $n1, $n2, $n3['texto']], JSON_UNESCAPED_UNICODE));
    if (\Classes\Enlaces::disponible()) {
        $EN = \Classes\Enlaces::class;
        $tk = function (array $sec, string $tipo = 'cliente') use ($db, $EN, $pidR) { $EN::crear($pidR, $tipo, 'CI', $sec, 7, 'CI'); return $db->query("SELECT token FROM enlaces_proyecto WHERE proyecto_id = $pidR ORDER BY id DESC LIMIT 1")->fetch_row()[0]; };
        $arch = str_repeat('e', 32) . '.png';
        $prev = $L($lamA);
        $db->query("UPDATE vplan_laminas SET simbologia = '$arch', visible = 1 WHERE id = $lamA");
        [$tL, $tF, $tI] = [$tk(['laminas']), $tk(['fotos']), $tk([], 'ics')];
        $ve = fn(string $t, int $p = 0) => $EN::permiteArchivo($t, $p ?: $pidR, 'vplan', $arch);
        $r1 = [$ve($tL), $ve($tF), $ve($tI), $ve($tL, $pidR + 999), $EN::permiteArchivo($tL, $pidR, 'evidencias', $arch), $EN::permiteArchivo($tF, $pidR, 'evidencias', $arch)];
        $db->query("UPDATE vplan_laminas SET visible = 0 WHERE id = $lamA");
        $r2 = $ve($tL);
        $db->query("UPDATE vplan_laminas SET visible = 1, eliminada_en = NOW() WHERE id = $lamA");
        $r3 = $ve($tL) || in_array($lamA, array_map(fn($l) => (int)$l->id, $EN::laminas($pidR)), true);
        $db->query("UPDATE vplan_laminas SET eliminada_en = NULL WHERE id = $lamA");
        $db->query("UPDATE enlaces_proyecto SET revocado = 1 WHERE token = '$tL'");
        $ok('el token del cliente solo abre lo de su sección, su proyecto y láminas visibles', $r1 === [true, false, false, false, false, true] && !$r2 && !$r3 && !$ve($tL), json_encode([$r1, $r2, $r3]));
        $db->query("DELETE FROM enlaces_proyecto WHERE proyecto_id = $pidR AND nombre = 'CI'");
        $db->query("UPDATE vplan_laminas SET simbologia = " . ($prev->simbologia ? "'{$prev->simbologia}'" : 'NULL') . ", visible = {$prev->visible} WHERE id = $lamA");
    }
    // Fase 6: láminas en el contexto de la app Android; la versión cambia con el diseño y las ocultas no salen
    $appL = function () use ($pidR, $lamA) { $m = new \ReflectionMethod(\Classes\AppApi::class, 'laminas'); return array_column($m->invoke(null, $pidR), null, 'id')[$lamA] ?? null; };
    $visA = (int)$L($lamA)->visible;
    $db->query("UPDATE vplan_laminas SET visible = 1 WHERE id = $lamA");
    $a1 = $appL();
    $L($lamA)->reservarVersion('diseno', '', true);
    $a2 = $appL();
    $db->query("UPDATE vplan_laminas SET visible = 0 WHERE id = $lamA");
    $a3 = $appL();
    $db->query("UPDATE vplan_laminas SET visible = $visA WHERE id = $lamA");
    $ok('la app recibe las láminas visibles y su versión cambia con el diseño', $a1 && $a2 && $a1['version'] !== $a2['version'] && $a1['titulo'] !== '' && $a3 === null, json_encode([$a1, $a2, $a3], JSON_UNESCAPED_UNICODE));
    $tarX = $db->query("SELECT l.id FROM vplan_laminas l JOIN vplan_bloques b ON b.lamina_id = l.id WHERE l.proyecto_id = $pidR AND b.tipo = 'tareas' LIMIT 1")->fetch_row()[0] ?? null;
    if ($tarX) {
        $rx = (new \Classes\Exportadores\VplanTablasExporter($proyR))->setLaminas([$L((int)$tarX), $L((int)$tarX)], 'xlsx')->generar('CI');
        $lb = \PhpOffice\PhpSpreadsheet\IOFactory::load($rx);
        @unlink($rx);
        $ok('las tablas salen a Excel, una por hoja y sin nombres repetidos', $lb->getSheetCount() >= 2 && count(array_unique($lb->getSheetNames())) === $lb->getSheetCount());
    }
    if (\Classes\PdfRaster::disponible()) {
        $rx = (new \Classes\Exportadores\VplanPngExporter($proyR))->setLamina($lamA)->generar('CI');
        $dm = getimagesize($rx);
        @unlink($rx);
        $ok('la lámina sale como PNG con su proporción', $dm && $dm[2] === IMAGETYPE_PNG && abs($dm[0] / $dm[1] - $L($lamA)->ancho_mm / $L($lamA)->alto_mm) < 0.02);
    }
    $ok('el respaldo del proyecto alcanza por proyecto_id las tablas que lo tienen', !array_filter($directas, fn($t) => isset($esqR[$t]) && $esqR[$t]['padre'] !== 'proyectos') && isset($esqR['vplan_planos'], $esqR['vplan_revisiones'], $esqR['vplan_bloques']));

    // Planos adicionales y revisiones
    $adic = Model\VplanPlanoAdicional::crearEn($L($lamB));
    $imgA = \Classes\Imagenes::copiarVplan($L($lamB)->plano);
    $adic->plano = $imgA;
    $adic->marcas_json = json_encode(['w' => 100, 'h' => 100, 'layers' => [], 'shapes' => [['id' => 'z1', 'type' => 'rect', 'x' => 1, 'y' => 1, 'w' => 9, 'h' => 9, 'fill' => '#16a34a']]]);
    $adic->marcas_png = \Classes\Imagenes::copiarVplan($imgA);
    $adic->guardar();
    $blAd = new Model\VplanBloque(['lamina_id' => $lamB, 'tipo' => 'plano', 'x' => 60, 'y' => 60, 'w' => 30, 'h' => 30, 'z' => 40]);
    $blAd->setConfig(['plano_id' => (int)$adic->id]);
    $blAd->guardar();
    $dAd = \Classes\Vplan::datos($L($lamB), $proyR);
    $ok('la lámina reúne sus planos adicionales', array_keys($dAd['planos']) === [(int)$adic->id] && (new ReflectionMethod(\Classes\Media::class, 'proyectoDe'))->invoke(null, 'vplan', $imgA) === $pidR);
    $ok('un plano adicional tiene su propia versión', $adic->reservarVersion('marcas', '1') === 2 && $adic->reservarVersion('marcas', '1') === null);
    $quienV = ['id' => (int)$u->id, 'nombre' => 'Admin CI'];
    $rev = \Classes\VplanRevisiones::emitir($L($lamB), $proyR, 'A', 'Prueba', $quienV);
    $pdfRev = $rev['ok'] ? \Classes\VplanRevisiones::rutaPdf($rev['revision'], $pidR) : null;
    $ok('emitir guarda la revisión y congela su PDF', $rev['ok'] && $pdfRev && str_starts_with((string)file_get_contents($pdfRev), '%PDF'));
    $ok('no se repite el código', !\Classes\VplanRevisiones::emitir($L($lamB), $proyR, 'a', '', $quienV)['ok']);
    $ctxR = new \Classes\EstampaContexto($proyR, $L($lamB));
    $ok('el cajetín conoce la revisión vigente', \Classes\Estampas::texto('{revision}|{revision_motivo}|{revision_autor}', $ctxR) === 'A|Prueba|Admin CI');
    $nB = count($L($lamB)->bloques());
    $db->query("DELETE FROM vplan_bloques WHERE lamina_id = $lamB AND tipo IN ('titulo','plano')");
    $db->query("UPDATE vplan_planos SET marcas_json = NULL WHERE id = " . (int)$adic->id);
    $db->query("UPDATE vplan_laminas SET titulo = 'Otro título' WHERE id = $lamB");
    $titRev = json_decode((string)Model\VplanRevision::find($rev['revision']->id)->datos_json, true)['lamina']['titulo'];
    $res = \Classes\VplanRevisiones::restaurar($L($lamB), $proyR, Model\VplanRevision::find($rev['revision']->id), $quienV);
    $adR = Model\VplanPlanoAdicional::find((int)$adic->id);
    $ok('restaurar devuelve bloques, título y dibujo', $res['ok'] && count($L($lamB)->bloques()) === $nB && $L($lamB)->titulo === $titRev && str_contains((string)$adR->marcas_json, 'z1') && is_file(\Classes\Imagenes::CARPETA_VPLAN . '/' . $adR->marcas_png));
    $ok('antes guarda el estado actual y la vigente sigue siendo la emitida', count(Model\VplanRevision::deLamina($lamB, 'respaldo')) === 1 && Model\VplanRevision::vigente($lamB)->codigo === 'A');
    $db->query("DELETE FROM vplan_bloques WHERE lamina_id = $lamB AND config_json LIKE '%plano_id%'");
    Model\VplanPlanoAdicional::anotarSueltos($L($lamB));
    $db->query('UPDATE vplan_planos SET sin_bloque = NOW() - INTERVAL 8 DAY WHERE id = ' . (int)$adic->id);
    \Classes\VplanPapelera::mantener();
    $ok('un plano sin bloque se borra a los 7 días, pero su imagen queda si una revisión la usa', Model\VplanPlanoAdicional::find((int)$adic->id) === null && is_file(\Classes\Imagenes::CARPETA_VPLAN . '/' . $imgA));
    foreach (Model\VplanRevision::deLamina($lamB) as $rv) \Classes\VplanRevisiones::eliminar($rv, $pidR);
    $ok('eliminar la revisión borra su PDF', !is_file((string)$pdfRev) && Model\VplanRevision::deLamina($lamB) === []);
    @unlink(\Classes\Imagenes::CARPETA_VPLAN . '/' . $imgA);

    $paqV = (int)$L($lamB)->paquete_id;
    \Classes\VplanPapelera::lamina($L($lamB));
    $enLista = fn(int $id) => in_array($id, array_map(fn($x) => (int)$x->id, Model\VplanLamina::deProyecto($pidR)), true);
    $ok('eliminar manda a la papelera: no se encuentra ni se lista, pero sigue ahí', $L($lamB) === null && !$enLista($lamB) && Model\VplanLamina::conPapelera($lamB) !== null && count(\Classes\VplanPapelera::lista($pidR)) === 1);
    \Classes\VplanPapelera::restaurarLamina(Model\VplanLamina::conPapelera($lamB));
    $ok('restaurar la devuelve con lo suyo', $enLista($lamB) && $L($lamB)->simbologia === $usado && \Classes\VplanPapelera::lista($pidR) === []);
    if ($paqV) {
        $restantes = count(Model\VplanPaquete::find($paqV)->laminas());
        \Classes\VplanPapelera::lamina($L($lamB));
        $db->query("UPDATE vplan_laminas SET eliminada_en = NOW() - INTERVAL 2 DAY WHERE id = $lamB");
        \Classes\VplanPapelera::paquete(Model\VplanPaquete::find($paqV));
        $ok('el Vplan completo y la lámina eliminada antes son dos entradas', count(\Classes\VplanPapelera::lista($pidR)) === 2 && Model\VplanPaquete::find($paqV) === null);
        \Classes\VplanPapelera::restaurarPaquete(Model\VplanPaquete::conPapelera($paqV));
        $ok('al restaurar el Vplan no revive la eliminada por separado', count(Model\VplanPaquete::find($paqV)->laminas()) === $restantes - 1 && !$enLista($lamB));
        \Classes\VplanPapelera::mantener();
        $ok('antes de 30 días no se vacía sola', Model\VplanLamina::conPapelera($lamB) !== null);
        $db->query("UPDATE vplan_laminas SET eliminada_en = NOW() - INTERVAL 31 DAY WHERE id = $lamB");
        \Classes\VplanPapelera::mantener();
        $ok('a los 30 días se borra con sus imágenes sin uso', Model\VplanLamina::conPapelera($lamB) === null && !is_file(\Classes\Imagenes::CARPETA_VPLAN . '/' . $usado));
    }
    @unlink(\Classes\Imagenes::CARPETA_VPLAN . '/' . $usado);

    $rV1 = Model\Restriccion::find($idRV1);
    \Classes\Restricciones::resolver($rV1, '', ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $rV2 = Model\Restriccion::find($idRV2);
    \Classes\Restricciones::eliminar($rV2, ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('eliminar la última restricción quita rombos y la tabla automática vacía (la lámina con fila manual la conserva)', count($rombosDeLamina($lamA)) === 0
        && count($restriccionesDeLamina($lamA)) === 0 && count($restriccionesDeLamina($lamC)) === 0
        && count($restriccionesDeLamina($lamB)) === 1 && count(Model\VplanLamina::find($lamB)->tablas()[0]->filas()) === 1);
    @unlink(\Classes\Imagenes::CARPETA_VPLAN . '/' . $planoCi);

    $db->query("DELETE FROM proyectos WHERE id = $pidR");
}

// Programador: adelanta solo lo que sus predecesoras, materiales y restricciones permiten
{
    $db->query("INSERT INTO proyectos (usuario_id, nombre, codigo, fecha_inicio, fecha_fin) VALUES ({$u->id}, 'Adelantos CI', 'ADE-CI', '2031-01-06', '2031-12-19')");
    $pidA = (int)$db->insert_id;
    $proyA = Model\Proyecto::find($pidA);
    $proyA->inicializarJornadaDefault();
    $db->query("INSERT INTO partidas (proyecto_id, codigo, nombre, orden, fecha_inicio, fecha_fin) VALUES ($pidA, '1', 'Obra', 1, '2031-02-03', '2031-05-30')");
    $paA = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, fecha_fin, duracion_dias, progreso, status, orden) VALUES
        ($paA, '1.1', 'Excavación de zanja', '2031-02-03', '2031-02-15', 11, 0, 'no_iniciada', 1), ($paA, '1.2', 'Colado de zapatas', '2031-03-03', '2031-03-15', 11, 0, 'no_iniciada', 2),
        ($paA, '1.3', 'Montaje de tubería', '2031-04-07', '2031-04-19', 11, 0, 'no_iniciada', 3), ($paA, '1.4', 'Pintura exterior', '2031-05-05', '2031-05-17', 11, 0, 'no_iniciada', 4)");
    $a1 = (int)$db->insert_id;
    foreach ([[$a1, $a1 + 1], [$a1 + 1, $a1 + 2]] as [$x, $y]) $db->query("INSERT INTO actividad_dependencias (proyecto_id, predecesora_id, sucesora_id, tipo, retraso) VALUES ($pidA, $x, $y, 'FS', 0)");
    $progA = function () use ($proyA) { $c = \Classes\Programador::construir($proyA, [], '2031-01-20'); return [array_column($c['filas'], null, 'codigo'), $c['resumen']]; };
    [$fA, $rA] = $progA();
    $ok('Programador: adelanta en cadena lo que ya tiene libre su predecesora, sin necesitar a la IA', $fA['1.2']['propuesto']['inicio'] === '2031-02-17' && str_contains($fA['1.2']['justificacion'], '17/02/2031') && $fA['1.3']['propuesto']['inicio'] > $fA['1.2']['propuesto']['fin'] && $fA['1.3']['propuesto']['inicio'] === '2031-03-03' && $rA['adelantadas'] === 2);
    $ok('Programador: sin predecesora no mueve la actividad, solo lo sugiere', !$fA['1.4']['cambia'] && !$fA['1.1']['cambia'] && in_array('relacion_faltante', array_column($rA['mejoras'], 'categoria'), true));
    $db->query("INSERT INTO restricciones (actividad_id, descripcion, estado, tipo_id) VALUES ($a1 + 1, 'Falta cemento', 'activa', (SELECT MIN(id) FROM tipos_restriccion))");
    [$fB, $rB] = $progA();
    $ok('Programador: una restricción activa detiene el adelanto y lo explica', !$fB['1.2']['cambia'] && $rB['adelantadas'] === 1 && str_contains(json_encode($rB['mejoras'], JSON_UNESCAPED_UNICODE), 'Falta cemento'));
    $lA = \Classes\Programador::lotes(\Classes\Programador::contexto($proyA, '2031-01-20'));
    $ok('Programador: una sola pregunta corta a la IA y la app anterior no pide más fases', count($lA) === 1 && strlen($lA[0]['prompt']) < 3000 && isset($lA[0]['esquema']) && \Classes\Programador::integracion([], []) === null);
    $db->query("DELETE FROM proyectos WHERE id = $pidA");
}

// Resolver pendientes de corrido: colas, impacto ensayado, lote elegido, rechazo con motivo, reabrir y «solo lo que cambió»
{
    $db->query("INSERT INTO proyectos (usuario_id, nombre, codigo, fecha_inicio, fecha_fin) VALUES ({$u->id}, 'Cola CI', 'COLA-CI', '2031-01-06', '2031-12-19')");
    $pidQ = (int)$db->insert_id;
    $proyQ = Model\Proyecto::find($pidQ);
    $proyQ->inicializarJornadaDefault();
    $db->query("INSERT INTO partidas (proyecto_id, codigo, nombre, orden, fecha_inicio, fecha_fin) VALUES ($pidQ, '1', 'Cimentación', 1, '2031-02-03', '2031-02-21')");
    $paQ = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, fecha_fin, duracion_dias, progreso, status, orden) VALUES
        ($paQ, '1.1', 'Excavación', '2031-02-03', '2031-02-07', 5, 100, 'en_proceso', 1), ($paQ, '1.2', 'Armado', '2031-02-10', '2031-02-14', 5, 0, 'no_iniciada', 2)");
    $aQ = (int)$db->insert_id;
    $bQ = $aQ + 1;
    $C = \Classes\CentroIA::class;
    $I = \Classes\Inconsistencias::class;
    $rQ = $C::revisarReglas($proyQ);
    $colaQ = fn() => $C::pendientes($proyQ)['items'];
    $deQ = fn(string $cola) => array_values(array_filter($colaQ(), fn($x) => $x['cola'] === $cola));
    $segQ = $deQ('segura');
    $stQ = array_values(array_filter($segQ, fn($x) => $x['accion'] === 'sincronizar_status'));
    $ok('«Revisar ahora» encuentra con reglas lo que no cuadra, sin cambiar datos', $rQ['nuevos'] > 0 && count($stQ) === 1 && Model\Actividad::find($aQ)->status === 'en_proceso');
    $ok('las observaciones van aparte y lo que mueve fechas nunca es «seguro»', !array_filter($segQ, fn($x) => $x['accion'] === 'nota' || $x['riesgo'] !== 'simple') && !array_filter($deQ('observacion'), fn($x) => $x['accion'] !== 'nota'));

    $db->query("INSERT INTO bitacora (proyecto_id, fecha, departamento, descripcion) VALUES ($pidQ, '2031-02-06', 'Obra', 'El Armado de la cimentación empieza hasta el 17 de febrero porque falta acero')");
    $propQ = fn(string $t, string $accion, array $params) => ['titulo' => $t, 'descripcion' => 'd', 'categoria' => 'fechas', 'severidad' => 'alta', 'actividades' => [$params['actividad_id'] ?? $bQ], 'evidencia' => 'El Armado de la cimentación empieza hasta el 17 de febrero', 'solucion' => ['texto' => $t, 'accion' => $accion, 'params' => $params]];
    $promptQ = $I::lotes($proyQ, $I::detectarSistema($proyQ));
    $modQ = 'Local · prueba';
    $marcQ = $I::marcarReutilizables($pidQ, $promptQ, $modQ);
    $ok('la primera vez se analizan todos los paquetes', $marcQ && !array_filter($marcQ, fn($l) => $l['omitir']) && !array_filter($marcQ, fn($l) => strlen($l['huella']) !== 40));
    $respQ = [$propQ('Mover Armado', 'ajustar_fechas', ['actividad_id' => $bQ, 'inicio' => '2031-02-17', 'fin' => '2031-02-21'])];
    $iaQ = $I::normalizarIA($proyQ, [['hallazgos' => $respQ]]);
    $gQ = $I::guardar($proyQ, array_merge($I::detectarSistema($proyQ), $iaQ), $modQ, []);
    $dichoQ = fn(string $act, string $dice) => $I::normalizarIA($proyQ, [['notas' => [['nota' => 'B' . $db->query("SELECT MAX(id) m FROM bitacora WHERE proyecto_id = $pidQ")->fetch_assoc()['m'], 'actividad' => $act, 'dice' => $dice]]]]);
    $notaQ = $dichoQ('1.2', 'empieza');
    $ok('una nota de obra se convierte en propuesta con sus fechas calculadas aquí', count($promptQ) === 1 && count($notaQ) === 1 && $notaQ[0]['solucion']['accion'] === 'ajustar_fechas' && $notaQ[0]['solucion']['params']['inicio'] === '2031-02-17');
    $ok('una nota no cambia la actividad que no nombra ni un avance que no dice', !$dichoQ('1.1', 'empieza') && !$dichoQ('1.2', 'avance'));
    $I::guardar($proyQ, $I::normalizarIA($proyQ, [['hallazgos' => [$propQ('Vieja', 'ajustar_fechas', ['actividad_id' => $bQ, 'inicio' => '2031-02-17', 'fin' => '2031-02-28'])]]]), 'Vieja · x', []);
    $viejaQ = fn() => $db->query("SELECT estado FROM inconsistencias WHERE proyecto_id = $pidQ AND titulo = 'Vieja'")->fetch_assoc()['estado'];
    $maxQ = (int)$db->query("SELECT MAX(id) m FROM inconsistencias_corridas WHERE proyecto_id = $pidQ")->fetch_assoc()['m'];
    $db->query("UPDATE inconsistencias SET modelo = '' WHERE proyecto_id = $pidQ AND origen = 'ia' AND titulo <> 'Vieja'");
    $antesQ = $viejaQ();
    $I::retirarViejas($pidQ, $maxQ);
    $mismaQ = $viejaQ();
    $I::retirarViejas($pidQ, $maxQ + 1);
    $ok('un análisis nuevo retira lo que la IA ya no propone, sin tocar lo de voz ni borrar', $antesQ === 'pendiente' && $mismaQ === 'pendiente' && $viejaQ() === 'obsoleta'
        && (int)$db->query("SELECT COUNT(*) n FROM inconsistencias WHERE proyecto_id = $pidQ AND origen = 'ia' AND modelo = '' AND estado = 'pendiente'")->fetch_assoc()['n'] === 1);
    $db->query("DELETE FROM inconsistencias WHERE proyecto_id = $pidQ AND titulo = 'Vieja'");
    $db->query("UPDATE inconsistencias SET modelo = '$modQ' WHERE proyecto_id = $pidQ AND origen = 'ia'");
    $malasQ = [['evidencia' => 'El armado se terminó ayer'] + $propQ('Inventada', 'ajustar_progreso', ['actividad_id' => $bQ, 'progreso' => 100]),
        ['titulo' => 'Nombre', 'categoria' => 'estructura', 'solucion' => ['texto' => 't', 'accion' => 'renombrar_actividad', 'params' => ['actividad_id' => $bQ, 'nombre' => 'Montaje de acero']]] + $propQ('x', 'nota', [])];
    $filQ = $I::normalizarIA($proyQ, [['hallazgos' => $malasQ]]);
    $ok('una cita inventada o un nombre con otro significado no llegan como cambio', !array_filter($filQ, fn($h) => $h['solucion']['accion'] !== 'nota') && $I::$descartadas >= 1);
    $I::guardarLotes($proyQ, $gQ['corrida'], array_map(fn($l, $i) => ['titulo' => $l['titulo'], 'ids' => $l['ids'], 'huella' => $l['huella'], 'estado' => 'ok', 'respuesta' => ['hallazgos' => $i ? [] : $respQ]], $marcQ, array_keys($marcQ)));
    $otraQ = $I::marcarReutilizables($pidQ, $I::lotes($proyQ, $I::detectarSistema($proyQ)), $modQ);
    $ok('sin cambios se omiten todos y no se manda el texto', !array_filter($otraQ, fn($l) => !$l['omitir'] || $l['prompt'] !== ''));
    $ok('con otro modelo o con «Analizar todo» no se omite nada', !array_filter($I::marcarReutilizables($pidQ, $promptQ, 'Otro'), fn($l) => $l['omitir']) && !array_filter($I::marcarReutilizables($pidQ, $promptQ, $modQ, true), fn($l) => $l['omitir']));
    $ok('la huella no depende de la fecha de hoy', $I::huellaLote("Hoy: 2026-01-01\nX") === $I::huellaLote("Hoy: 2026-01-02\nX") && $I::huellaLote("Hoy: 2026-01-01\nX") !== $I::huellaLote("Hoy: 2026-01-01\nY"));
    [$respR, $lotR] = $I::completarOmitidos($pidQ, [], array_map(fn($l) => ['titulo' => $l['titulo'], 'ids' => $l['ids'], 'huella' => $l['huella'], 'omitido' => true], $otraQ), $modQ);
    $gQ2 = $I::guardar($proyQ, array_merge($I::detectarSistema($proyQ), $I::normalizarIA($proyQ, $respR)), $modQ, []);
    $I::guardarLotes($proyQ, $gQ2['corrida'], $lotR);
    $movQ = fn() => array_values(array_filter($colaQ(), fn($x) => $x['titulo'] === 'Mover Armado'));
    $ok('la propuesta de un paquete omitido sigue pendiente en el análisis nuevo', count($movQ()) === 1 && (int)$db->query("SELECT COUNT(*) n FROM inconsistencias_lotes WHERE corrida_id = {$gQ2['corrida']} AND huella <> '' AND estado = 'ok'")->fetch_assoc()['n'] === count($otraQ));
    [, $sinQ] = $I::completarOmitidos($pidQ, [], [['titulo' => 'x', 'omitido' => true, 'huella' => str_repeat('0', 40)]], $modQ);
    $ok('un paquete «omitido» sin respaldo queda como error, no como analizado', $sinQ[0]['estado'] === 'error');

    $fotoQ = json_encode(\Classes\FotoDatos::tomar($pidQ));
    $impQ = $C::impacto($proyQ, 'inconsistencias', $movQ()[0]['id']);
    $ok('el impacto dice qué cambia y no toca los datos', $movQ()[0]['cola'] === 'revisar' && $impQ['ok'] && count($impQ['cambios']) >= 2 && json_encode(\Classes\FotoDatos::tomar($pidQ)) === $fotoQ);
    $r0 = $C::aceptarLote($proyQ, ['ids' => ['inconsistencias:' . $movQ()[0]['id']]]);
    $ok('un lote no aplica lo que pide permiso aunque se le mande', $r0['aplicadas'] === 0 && Model\Actividad::find($bQ)->fecha_inicio === '2031-02-10');
    $stQ = array_values(array_filter($deQ('segura'), fn($x) => $x['accion'] === 'sincronizar_status'));
    $r1 = $C::aceptarLote($proyQ, ['ids' => ['inconsistencias:' . $stQ[0]['id']]]);
    $ok('el lote aplica solo lo elegido', $r1['aplicadas'] === 1 && !$r1['fallos'] && Model\Actividad::find($aQ)->status === 'completada');
    $idM = $movQ()[0]['id'];
    [$okM] = $C::aceptar($proyQ, 'inconsistencias', $idM);
    $trasM = Model\Actividad::find($bQ)->fecha_inicio;
    [$okRe] = $C::reabrir($proyQ, 'inconsistencias', $idM);
    $ok('aceptar y «Deshacer la última» devuelven la fecha y la dejan pendiente', $okM && $trasM === '2031-02-17' && $okRe && Model\Actividad::find($bQ)->fecha_inicio === '2031-02-10' && count($movQ()) === 1);
    $db->query("UPDATE actividades SET fecha_inicio = '2031-02-11' WHERE id = $bQ");
    $ok('si el dato cambió, el impacto lo avisa igual que «Aceptar»', !$C::impacto($proyQ, 'inconsistencias', $idM)['ok'] && !$C::aceptar($proyQ, 'inconsistencias', $idM)[0]);
    $ok('al cambiar un dato el paquete se vuelve a analizar', (bool)array_filter($I::marcarReutilizables($pidQ, $I::lotes($proyQ, $I::detectarSistema($proyQ)), $modQ), fn($l) => !$l['omitir']));
    [$okX] = $C::rechazar($proyQ, 'inconsistencias', $idM, 'dato_correcto');
    $ok('rechazar guarda el motivo', $okX && $db->query("SELECT motivo_rechazo m FROM inconsistencias WHERE id = $idM")->fetch_assoc()['m'] === 'dato_correcto');
    $db->query("DELETE FROM proyectos WHERE id = $pidQ");
}
// Decisiones: limpieza, casos por actividad, resolver todo o nada, ronda y acciones automáticas
{
    echo "Decisiones y ronda de IA\n";
    $D = \Classes\Decisiones::class; $R = \Classes\RondaIA::class; $C = \Classes\CentroIA::class; $I = \Classes\Inconsistencias::class; $K = \Classes\RiesgoIA::class;
    $dia = fn(string $d) => date('Y-m-d', strtotime($d));
    $db->query("INSERT INTO proyectos (usuario_id, nombre, codigo, fecha_inicio, fecha_fin, modo_dependencias) VALUES ({$u->id}, 'Decisiones CI', 'DEC-CI', '" . $dia('-60 days') . "', '" . $dia('+300 days') . "', 'automatico')");
    $pidD = (int)$db->insert_id;
    $proyD = Model\Proyecto::find($pidD);
    $proyD->inicializarJornadaDefault();
    $db->query("INSERT INTO partidas (proyecto_id, codigo, nombre, orden, fecha_inicio, fecha_fin) VALUES ($pidD, '1', 'Obra', 1, '" . $dia('-40 days') . "', '" . $dia('+30 days') . "')");
    $paD = (int)$db->insert_id;
    $actD = function (string $cod, string $nom, string $ini, string $fin, int $prog = 0, string $st = 'no_iniciada') use ($db, $paD, $dia) {
        $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, fecha_fin, duracion_dias, progreso, status, orden) VALUES ($paD, '$cod', '$nom', '" . $dia($ini) . "', '" . $dia($fin) . "', 5, $prog, '$st', 1)");
        return (int)$db->insert_id;
    };
    $d1 = $actD('1.1', 'Excavación de zanja', '-20 days', '-14 days');
    $d2 = $actD('1.2', 'Colado de zapatas', '-13 days', '-7 days');
    $d3 = $actD('1.3', 'Pintura exterior', '-6 days', '-1 days', 100, 'en_proceso');
    $d4 = $actD('1.4', 'Montaje de tubería', '+40 days', '+46 days');
    $db->query("INSERT INTO actividad_dependencias (proyecto_id, predecesora_id, sucesora_id, tipo, retraso) VALUES ($pidD, $d1, $d2, 'FS', 0)");
    $db->query("INSERT INTO restricciones (actividad_id, descripcion, estado, tipo_id, fecha, fecha_limite) VALUES ($d4, 'Falta el permiso', 'activa', (SELECT MIN(id) FROM tipos_restriccion), '" . $dia('-9 days') . "', '" . $dia('-5 days') . "')");
    $rsD = (int)$db->insert_id;
    $hD = fn(string $k, string $cat, string $origen, string $accion, array $params, int $a) => ['huella' => sha1("prueba:$k"), 'categoria' => $cat, 'severidad' => 'media', 'origen' => $origen, 'titulo' => $k, 'descripcion' => 'd', 'actividades' => [$a], 'solucion' => ['texto' => $k, 'accion' => $accion, 'params' => $params]];
    $estD = fn(string $t) => $db->query("SELECT estado FROM inconsistencias WHERE proyecto_id = $pidD AND titulo = '$t' ORDER BY id DESC LIMIT 1")->fetch_assoc()['estado'] ?? null;
    $porGrupoD = fn(string $g) => array_column($db->query("SELECT id, estado FROM inconsistencias WHERE proyecto_id = $pidD AND grupo = '$g' ORDER BY id")->fetch_all(MYSQLI_ASSOC), 'estado');
    // sin la hora de última modificación: la base la cambia sola y difiere si el deshacer cae en otro segundo
    $fotoD = fn() => json_encode(array_map(fn($t) => array_map(fn($f) => array_diff_key($f, ['actualizado' => 1]), $t), \Classes\FotoDatos::tomar($pidD)));
    $casoD = fn(int $a) => array_column($D::lista($proyD)['casos'], null, 'clave')["a:$a"] ?? null;
    $refsD = fn(array $c, callable $f) => array_map(fn($x) => [$x['herramienta'], $x['id']], array_values(array_filter($c['propuestas'], $f)));

    // limpieza
    $I::guardar($proyD, [$hD('Avance del plano', 'avance_plano', 'sistema', 'ajustar_progreso', ['actividad_id' => $d2, 'progreso' => 20], $d2), $hD('Lluvia', 'clima', 'sistema', 'agregar_dia_no_habil', ['fecha' => $dia('+3 days'), 'motivo' => 'Lluvia'], $d2)]);
    $C::revisarReglas($proyD);
    $antesD = $porGrupoD('status');
    $db->query("UPDATE actividades SET status = 'completada' WHERE id = $d3");
    $rD = $C::revisarReglas($proyD);
    $corrD = $porGrupoD('status');
    $db->query("UPDATE actividades SET status = 'en_proceso' WHERE id = $d3");
    $C::revisarReglas($proyD);
    $ok('lo que una regla ya no detecta se retira y vuelve si reaparece', $antesD === ['pendiente'] && $corrD === ['obsoleta'] && $rD['retiradas'] >= 1 && in_array('pendiente', $porGrupoD('status'), true));
    $ok('la limpieza no toca lo de Mapa de avance ni Clima', $estD('Avance del plano') === 'pendiente' && $estD('Lluvia') === 'pendiente');
    $I::guardar($proyD, [$hD('Caduca', 'fechas', 'ia', 'ajustar_fechas', ['actividad_id' => $d4, 'inicio' => $dia('+50 days'), 'fin' => $dia('+56 days')], $d4)], 'M');
    $db->query("UPDATE inconsistencias SET vigente_hasta = NOW() - INTERVAL 1 DAY WHERE proyecto_id = $pidD AND titulo = 'Caduca'");
    $C::revisarReglas($proyD);
    $ok('lo que caducó sale de la lista sin borrarse', $estD('Caduca') === 'obsoleta');

    // casos
    $I::guardar($proyD, [$hD('Alargar', 'duraciones', 'ia', 'ajustar_duracion', ['actividad_id' => $d1, 'dur' => 9], $d1), $hD('Montaje al 30', 'avance', 'ia', 'ajustar_progreso', ['actividad_id' => $d4, 'progreso' => 30], $d4)], 'M');
    $lD = $D::lista($proyD);
    $c1 = $casoD($d1); $c4 = $casoD($d4);
    $clavesD = array_column($lD['casos'], 'clave');
    $ok('un caso por actividad, con su por qué, y lo más urgente arriba', count($clavesD) === count(array_unique($clavesD)) && $c1 && $c1['razones'] && array_search("a:$d1", $clavesD) < array_search("a:$d4", $clavesD));
    $chD = array_values(array_filter($c1['propuestas'], fn($x) => $x['choque'] !== ''));
    $ok('fechas y duración de la misma actividad son alternativas y ninguna sale marcada', count($chD) === 2 && !array_filter($chD, fn($x) => $x['marcada']));
    $ok('lo mismo dicho por dos fuentes sale una vez', !array_filter($c1['obra'], fn($o) => $o['tipo'] === 'actividad') && !array_filter($c4['obra'], fn($o) => $o['tipo'] === 'restriccion') && $refsD($c4, fn($x) => $x['accion'] === 'resolver_restriccion'));
    $ok('lo que afirma algo de obra no sale marcado', !array_filter($c4['propuestas'], fn($x) => $x['accion'] === 'resolver_restriccion' && $x['marcada']));
    $f0 = $fotoD();
    $chR = $D::resolver($proyD, $refsD($c1, fn($x) => $x['choque'] !== ''));
    $ok('dos propuestas en choque no se aplican juntas', !$chR['success'] && str_contains($chR['error'], 'mismo dato') && $fotoD() === $f0);

    // ensayo y todo o nada
    $avD = $refsD($c4, fn($x) => $x['accion'] === 'ajustar_progreso');
    $todoD = $refsD($c4, fn($x) => in_array($x['accion'], ['ajustar_progreso', 'resolver_restriccion'], true));
    $ok('el avance solo no se puede con la restricción activa; junto con ella sí, y ensayar no cambia nada', !$D::ensayar($proyD, $avD)['ok'] && $D::ensayar($proyD, $todoD)['ok'] && $fotoD() === $f0);
    $mixD = array_merge($refsD($c1, fn($x) => $x['grupo'] === 'vencida'), $avD);
    $r3 = $D::resolver($proyD, $mixD);
    $ok('si un paso falla no se aplica ninguno', !$r3['success'] && $fotoD() === $f0 && $casoD($d1) && $estD('Montaje al 30') === 'pendiente');
    $r4 = $D::resolver($proyD, $todoD, '1.4 Montaje de tubería');
    $ok('resuelve primero la restricción y luego el avance', $r4['success'] && $r4['aplicadas'] === 2 && (int)Model\Actividad::find($d4)->progreso === 30 && $db->query("SELECT estado e FROM restricciones WHERE id = $rsD")->fetch_assoc()['e'] === 'resuelta');
    $ok('un segundo clic no lo aplica otra vez', !$D::resolver($proyD, $todoD)['success']);
    $u4 = $D::deshacer($proyD, $r4['orden']);
    $ok('deshacer un caso regresa los datos y sus propuestas', $u4['success'] && $fotoD() === $f0 && $estD('Montaje al 30') === 'pendiente' && !$D::deshacer($proyD, $r4['orden'])['success']);
    $r5 = $D::resolver($proyD, $refsD($c1, fn($x) => $x['grupo'] === 'vencida'), '1.1');
    $movD = Model\Actividad::find($d2)->fecha_inicio;
    $ok('al elegir una alternativa la otra se retira y la sucesora se mueve', $r5['success'] && Model\Actividad::find($d1)->fecha_inicio >= date('Y-m-d') && $movD > Model\Actividad::find($d1)->fecha_inicio && $estD('Alargar') === 'obsoleta');
    $u5 = $D::deshacer($proyD, $r5['orden']);
    $ok('deshacer también regresa la sucesora y la alternativa', $u5['success'] && $fotoD() === $f0 && $estD('Alargar') === 'pendiente');
    $rx = $D::rechazar($proyD, $avD, 'dato_correcto');
    $ok('rechazar y deshacer el rechazo', $rx['success'] && $estD('Montaje al 30') === 'rechazada' && $D::deshacer($proyD, 0, $avD)['success'] && $estD('Montaje al 30') === 'pendiente');
    $ok('las referencias raras se ignoran', $D::refs("inconsistencias:5,programador:1,materiales:x, inconsistencias:5,1 OR 1") === [['inconsistencias', 5]] && !$D::ensayar($proyD, [['inconsistencias', 999999999]])['ok']);
    $sgD = \Classes\Seguimiento::accion($pidD, 'actividad:' . $d2, 'pospender', ['dias' => 3], ['id' => (int)$u->id, 'nombre' => 'CI']);
    $c2 = $casoD($d2);
    $ok('lo pospuesto en Seguimiento no vuelve a preguntar', $sgD['ok'] && !array_filter($c2['obra'] ?? [], fn($o) => $o['clave'] === "actividad:$d2"));

    // fuera del modo Automático se propaga por el monitoreo, que abre su propia transacción: no debe confirmar el ensayo ni una aplicación que falla
    $db->query("UPDATE proyectos SET modo_dependencias = 'apagado' WHERE id = $pidD");
    $db->query("UPDATE actividades SET recorrido_automatico = 1 WHERE id = $d2");
    $proyD = Model\Proyecto::find($pidD);
    $fM = $fotoD();
    $fechasD = $refsD($casoD($d1), fn($x) => $x['grupo'] === 'vencida');
    $eM = $D::ensayar($proyD, $fechasD);
    $ok('ensayar con monitoreo tampoco guarda nada', $eM['ok'] && $eM['impacto'] !== '' && $fotoD() === $fM);
    $xM = $D::resolver($proyD, array_merge($fechasD, $refsD($casoD($d4), fn($x) => $x['accion'] === 'ajustar_progreso')));
    $ok('y si un paso falla tampoco deja a medias el que movió fechas', !$xM['success'] && $fotoD() === $fM);
    $aM = $D::resolver($proyD, $fechasD);
    $ok('al aceptar sí se mueve la sucesora monitoreada, y deshacer la regresa', $aM['success'] && Model\Actividad::find($d2)->fecha_inicio > Model\Actividad::find($d1)->fecha_inicio && $D::deshacer($proyD, $aM['orden'])['success'] && $fotoD() === $fM);
    $db->query("UPDATE actividades SET recorrido_automatico = 0 WHERE id = $d2");
    $db->query("UPDATE proyectos SET modo_dependencias = 'automatico' WHERE id = $pidD");
    $proyD = Model\Proyecto::find($pidD);

    // automático
    $ok('fechas en «Automático» se rechaza aunque se mande a mano', !$K::guardar($pidD, ['ajustar_fechas' => 'auto']) && !$K::fijar($pidD, 'resolver_restriccion', 'auto') && $K::nivel($pidD, 'ajustar_fechas') === 'permiso');
    $db->query("INSERT INTO ia_ajustes (proyecto_id, riesgo_json) VALUES ($pidD, '{\"ajustar_fechas\":\"auto\"}') ON DUPLICATE KEY UPDATE riesgo_json = VALUES(riesgo_json)");
    $ok('ni escrito directo en la base', ($K::niveles($pidD)['ajustar_fechas'] ?? '') === 'permiso');
    $K::guardar($pidD, []);
    $i0 = $R::iniciar($proyD);
    $z0 = $R::cerrar($proyD, $i0['ronda']);
    $ok('sin nada encendido la ronda no aplica nada', $z0['success'] && $z0['automaticas'] === 0 && Model\Actividad::find($d3)->status === 'en_proceso' && $z0['casos'] === $D::lista($proyD)['totales']['casos']);
    $ok('una ronda se cierra una sola vez', !$R::cerrar($proyD, $i0['ronda'])['success']);
    $K::fijar($pidD, 'sincronizar_status', 'auto');
    $C::revisarReglas($proyD);
    $ok('revisar reglas no aplica lo automático', Model\Actividad::find($d3)->status === 'en_proceso');
    $ic = $R::iniciar($proyD);
    $R::cerrar($proyD, $ic['ronda'], true);
    $ok('una ronda cancelada tampoco', Model\Actividad::find($d3)->status === 'en_proceso');
    $i1 = $R::iniciar($proyD);
    $z1 = $R::cerrar($proyD, $i1['ronda']);
    $audD = $db->query("SELECT resumen r FROM auditoria_cambios WHERE proyecto_id = $pidD AND accion = 'sincronizar_status' AND evento = 'aplicado' ORDER BY id DESC LIMIT 1")->fetch_assoc()['r'];
    $ok('al terminar la ronda se aplica solo lo elegido y queda como automático', $z1['automaticas'] === 1 && Model\Actividad::find($d3)->status === 'completada' && str_starts_with($audD, 'Automático') && $R::ultima($pidD)['deshacer']);
    $ud = $R::deshacerAutomaticas($proyD, $i1['ronda']);
    $ok('«Deshacer lo automático» lo regresa y esa acción baja a «Simple»', $ud['success'] && $ud['revertidos'] === 1 && Model\Actividad::find($d3)->status === 'en_proceso' && $K::nivel($pidD, 'sincronizar_status') === 'simple' && !$R::ultima($pidD)['deshacer']);
    $qD = \Classes\Consultas::rutear('¿qué decido hoy?');
    $ok('el asistente contesta «¿qué decido hoy?» con la misma lista', $qD === [['decisiones', []]] && str_contains(json_encode(\Classes\Consultas::ejecutar($proyD, 'decisiones', []), JSON_UNESCAPED_UNICODE), 'Excavación de zanja'));
    $db->query("DELETE FROM proyectos WHERE id = $pidD");
}
// Un ensayo o una aceptación tiene su transacción: propagar por el monitoreo no debe confirmarla
{
    $db->query("INSERT INTO proyectos (usuario_id, nombre, codigo, fecha_inicio, fecha_fin, modo_dependencias) VALUES ({$u->id}, 'Tx CI', 'TX-CI', CURDATE(), CURDATE() + INTERVAL 200 DAY, 'apagado')");
    $pidT = (int)$db->insert_id;
    $proyT = Model\Proyecto::find($pidT);
    $proyT->inicializarJornadaDefault();
    $db->query("INSERT INTO partidas (proyecto_id, codigo, nombre, orden) VALUES ($pidT, '1', 'Tx', 1)");
    $paT = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, fecha_fin, duracion_dias, orden) VALUES ($paT, '1.1', 'Previa', CURDATE() + INTERVAL 20 DAY, CURDATE() + INTERVAL 24 DAY, 5, 1)");
    $t1 = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, fecha_fin, duracion_dias, orden, recorrido_automatico) VALUES ($paT, '1.2', 'Sigue', CURDATE() + INTERVAL 30 DAY, CURDATE() + INTERVAL 34 DAY, 5, 2, 1)");
    $t2 = (int)$db->insert_id;
    $db->query("INSERT INTO actividad_dependencias (proyecto_id, predecesora_id, sucesora_id, tipo, retraso) VALUES ($pidT, $t1, $t2, 'FS', 0)");
    $iniT = fn(int $a) => $db->query("SELECT fecha_inicio f FROM actividades WHERE id = $a")->fetch_assoc()['f'];
    $moverT = fn() => $db->query("UPDATE actividades SET fecha_inicio = CURDATE() + INTERVAL 60 DAY, fecha_fin = CURDATE() + INTERVAL 64 DAY WHERE id = $t1");
    $antesT = [$iniT($t1), $iniT($t2)];
    $db->begin_transaction();
    $moverT();
    $nT = \Classes\Dependencias::propagar($proyT);
    $dentroT = $iniT($t2);
    $db->rollback();
    $ok('propagar por el monitoreo dentro de una transacción no la confirma', $nT === 1 && $dentroT > $antesT[1] && [$iniT($t1), $iniT($t2)] === $antesT);
    $moverT();
    \Classes\Dependencias::propagar($proyT);
    $ok('y fuera de una transacción sí guarda', $iniT($t2) === $dentroT);
    $db->query("DELETE FROM proyectos WHERE id = $pidT");
}

// ---------- Recorrido automático de actividades vencidas sin iniciar ----------
echo "Recorrido automático\n";
$hoyRec = '2026-11-10';
$proyRec = new Model\Proyecto(['codigo' => 'CI-REC', 'nombre' => 'Recorrido automático', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id, 'modo_dependencias' => 'automatico']);
$proyRec->id = (int)$proyRec->guardar()['id'];
$proyRec->inicializarJornadaDefault();
$partRec = new Model\Partida(['proyecto_id' => $proyRec->id, 'codigo' => 'REC.1', 'nombre' => 'Partida recorrido', 'orden' => 980]);
$partRec->id = (int)$partRec->guardar()['id'];
$mkActRec = function (string $codigo, string $nombre, string $ini, string $fin, int $dur, array $extra = []) use ($partRec) {
    $a = new Model\Actividad(array_merge([
        'partida_id' => $partRec->id, 'codigo' => $codigo, 'nombre' => $nombre,
        'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'duracion_dias' => $dur, 'progreso' => 0,
    ], $extra));
    $a->sincronizarStatus();
    $a->id = (int)$a->guardar()['id'];
    return Model\Actividad::find($a->id);
};

// Interruptor apagado por defecto (no se mueve), aunque esté vencida
$aOff = $mkActRec('REC.1.1', 'Apagada vencida', '2026-11-02', '2026-11-04', 3);
// Actividad encendida y vencida sin iniciar: se recorre conservando duración
$aOn = $mkActRec('REC.1.2', 'Encendida vencida', '2026-11-02', '2026-11-04', 3, ['recorrido_automatico' => 1]);
// Encendida pero ya iniciada: no se mueve
$aStarted = $mkActRec('REC.1.3', 'Encendida iniciada', '2026-11-02', '2026-11-04', 3, ['recorrido_automatico' => 1, 'progreso' => 25]);
// Encendida con inicio real registrado y avance 0: tampoco se mueve
$aReal = $mkActRec('REC.1.4', 'Inicio real registrado', '2026-11-02', '2026-11-04', 3, ['recorrido_automatico' => 1, 'fecha_inicio_real' => '2026-11-03']);
// Encendida pero futura: no se mueve
$aFut = $mkActRec('REC.1.5', 'Futura encendida', '2026-11-20', '2026-11-24', 3, ['recorrido_automatico' => 1]);

// Actividad con subactividades: hija iniciada se queda, hija vencida sin iniciar se recorre y hija futura se queda
$aPadre = $mkActRec('REC.1.6', 'Actividad con subactividades', '2026-11-02', '2026-11-19', 14, ['recorrido_automatico' => 1]);
$subIni = new Model\Subactividad(['actividad_id' => $aPadre->id, 'nombre' => 'Hija iniciada', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-11-06', 'progreso' => 30, 'orden' => 1]);
$subIni->id = (int)$subIni->guardar()['id'];
$subVen = new Model\Subactividad(['actividad_id' => $aPadre->id, 'nombre' => 'Hija vencida', 'fecha_inicio' => '2026-11-04', 'fecha_fin' => '2026-11-05', 'progreso' => 0, 'orden' => 2]);
$subVen->id = (int)$subVen->guardar()['id'];
$subFut = new Model\Subactividad(['actividad_id' => $aPadre->id, 'nombre' => 'Hija futura', 'fecha_inicio' => '2026-11-18', 'fecha_fin' => '2026-11-19', 'progreso' => 0, 'orden' => 3]);
$subFut->id = (int)$subFut->guardar()['id'];
$aPadre->recalcularDesdeSubactividades();

// Cadena con dependencia: la predecesora se recorre y la sucesora (con interruptor apagado) también por dependencia
$aPred = $mkActRec('REC.1.10', 'Cableado', '2026-11-02', '2026-11-03', 2, ['recorrido_automatico' => 1]);
$aSucc = $mkActRec('REC.1.11', 'Cámara', '2026-11-04', '2026-11-05', 2);
$aSuccFija = $mkActRec('REC.1.12', 'Sucesora con fecha fija', '2026-11-04', '2026-11-05', 2, ['fecha_fija' => 1]);
$mkActRec('REC.1.13', 'Después de la fija', '2026-11-06', '2026-11-09', 2);
\Classes\Dependencias::guardar((int)$proyRec->id, 'a' . $aPred->id, 'a' . $aSucc->id, 'FS', 0);
\Classes\Dependencias::guardar((int)$proyRec->id, 'a' . $aPred->id, 'a' . $aSuccFija->id, 'FS', 0);

// Sucesora ya iniciada: no se mueve y se avisa
$aPred2 = $mkActRec('REC.1.20', 'Predecesora con sucesora iniciada', '2026-11-02', '2026-11-03', 2, ['recorrido_automatico' => 1]);
$aSuccIni = $mkActRec('REC.1.21', 'Sucesora ya iniciada', '2026-11-04', '2026-11-05', 2, ['progreso' => 40]);
\Classes\Dependencias::guardar((int)$proyRec->id, 'a' . $aPred2->id, 'a' . $aSuccIni->id, 'FS', 0);

// Sucesora con subactividades: se desplazan sus hijas sin iniciar y el padre recalcula su envolvente
$aPred3 = $mkActRec('REC.1.30', 'Predecesora de bloque', '2026-11-02', '2026-11-03', 2, ['recorrido_automatico' => 1]);
$aBloque = $mkActRec('REC.1.31', 'Bloque sucesor', '2026-11-04', '2026-11-05', 2);
$b1 = new Model\Subactividad(['actividad_id' => $aBloque->id, 'nombre' => 'Tramo 1', 'fecha_inicio' => '2026-11-04', 'fecha_fin' => '2026-11-04', 'progreso' => 0, 'orden' => 1]);
$b1->id = (int)$b1->guardar()['id'];
$b2 = new Model\Subactividad(['actividad_id' => $aBloque->id, 'nombre' => 'Tramo 2', 'fecha_inicio' => '2026-11-05', 'fecha_fin' => '2026-11-05', 'progreso' => 0, 'orden' => 2]);
$b2->id = (int)$b2->guardar()['id'];
$aBloque->recalcularDesdeSubactividades();
\Classes\Dependencias::guardar((int)$proyRec->id, 'a' . $aPred3->id, 'a' . $aBloque->id, 'FS', 0);

// Límite de fechas: si el nuevo fin lo supera, no se mueve y se avisa
$aLimite = $mkActRec('REC.1.40', 'Con límite de fin', '2026-11-02', '2026-11-04', 3, ['recorrido_automatico' => 1, 'restriccion_tipo' => 'no_despues', 'restriccion_fecha' => '2026-11-11']);

// Proyecto en modo no automático: se recorre la propia pero no la sucesora
$proyRecInf = new Model\Proyecto(['codigo' => 'CI-REC2', 'nombre' => 'Recorrido informativo', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id, 'modo_dependencias' => 'informativo']);
$proyRecInf->id = (int)$proyRecInf->guardar()['id'];
$proyRecInf->inicializarJornadaDefault();
$partRec2 = new Model\Partida(['proyecto_id' => $proyRecInf->id, 'codigo' => 'REC2.1', 'nombre' => 'Partida informativa', 'orden' => 1]);
$partRec2->id = (int)$partRec2->guardar()['id'];
$mkActRec2 = function (string $codigo, string $ini, string $fin, int $dur, array $extra = []) use ($partRec2) {
    $a = new Model\Actividad(array_merge(['partida_id' => $partRec2->id, 'codigo' => $codigo, 'nombre' => $codigo, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'duracion_dias' => $dur, 'progreso' => 0], $extra));
    $a->id = (int)$a->guardar()['id'];
    return Model\Actividad::find($a->id);
};
$e1 = $mkActRec2('REC2.1.1', '2026-11-02', '2026-11-03', 2, ['recorrido_automatico' => 1]);
$e2 = $mkActRec2('REC2.1.2', '2026-11-04', '2026-11-05', 2);
\Classes\Dependencias::guardar((int)$proyRecInf->id, 'a' . $e1->id, 'a' . $e2->id, 'FS', 0);

$resRec = \Classes\RecorridoAutomatico::ejecutarAhora($proyRec, 'prueba', $hoyRec);
$aOff = Model\Actividad::find($aOff->id); $aOn = Model\Actividad::find($aOn->id); $aStarted = Model\Actividad::find($aStarted->id);
$aReal = Model\Actividad::find($aReal->id); $aFut = Model\Actividad::find($aFut->id);
$aPred = Model\Actividad::find($aPred->id); $aSucc = Model\Actividad::find($aSucc->id); $aSuccFija = Model\Actividad::find($aSuccFija->id);
$despuesFija = Model\Actividad::where('codigo', 'REC.1.13');
$aPred2 = Model\Actividad::find($aPred2->id); $aSuccIni = Model\Actividad::find($aSuccIni->id);
$aPred3 = Model\Actividad::find($aPred3->id); $aBloque = Model\Actividad::find($aBloque->id);
$b1 = Model\Subactividad::find($b1->id); $b2 = Model\Subactividad::find($b2->id);
$aLimite = Model\Actividad::find($aLimite->id);
$subIni = Model\Subactividad::find($subIni->id); $subVen = Model\Subactividad::find($subVen->id); $subFut = Model\Subactividad::find($subFut->id);
$aPadre = Model\Actividad::find($aPadre->id);

$ok('interruptor apagado por defecto: no se mueve', $aOff->fecha_inicio === '2026-11-02');
$ok('actividad encendida vencida sin iniciar se recorre a hoy y conserva su duración', $aOn->fecha_inicio === '2026-11-10' && $aOn->fecha_fin === '2026-11-12' && (int)$aOn->duracion_dias === 3);
$ok('actividad iniciada o con inicio real no se mueve', $aStarted->fecha_inicio === '2026-11-02' && $aReal->fecha_inicio === '2026-11-02');
$ok('actividad futura encendida no se mueve', $aFut->fecha_inicio === '2026-11-20');
$ok('subactividades: la iniciada y la futura se quedan, la vencida sin iniciar se recorre', $subIni->fecha_inicio === '2026-11-02' && $subVen->fecha_inicio === '2026-11-10' && $subVen->fecha_fin === '2026-11-11' && $subFut->fecha_inicio === '2026-11-18');
$ok('el padre recalcula su envolvente tras recorrer solo la hija pendiente', $aPadre->fecha_inicio === '2026-11-02' && $aPadre->fecha_fin === '2026-11-19');
$ok('la cascada mueve a la sucesora aunque su interruptor esté apagado', $aPred->fecha_inicio === '2026-11-10' && $aPred->fecha_fin === '2026-11-11' && $aSucc->fecha_inicio === '2026-11-12' && $aSucc->fecha_fin === '2026-11-13');
$ok('la sucesora con fecha fija no se mueve y la siguiente tampoco se empuja', $aSuccFija->fecha_inicio === '2026-11-04' && $despuesFija && $despuesFija->fecha_inicio === '2026-11-06');
$ok('la sucesora ya iniciada no se mueve', $aSuccIni->fecha_inicio === '2026-11-04');
$ok('la cascada a un bloque con subactividades desplaza a sus hijas y recalcula el padre', $aBloque->fecha_inicio === '2026-11-12' && $aBloque->fecha_fin === '2026-11-13' && $b1->fecha_inicio === '2026-11-12' && $b2->fecha_inicio === '2026-11-13');
$ok('si el nuevo fin supera el límite de fechas no se mueve', $aLimite->fecha_inicio === '2026-11-02');
$avisosRec = array_column($resRec['avisos'], 'motivo');
$ok('se avisa de la fecha fija, la sucesora iniciada y el límite de fechas', count(array_filter($avisosRec, fn($m) => str_contains($m, 'fecha fija'))) >= 1
    && count(array_filter($avisosRec, fn($m) => str_contains($m, 'Ya inició'))) >= 1
    && count(array_filter($avisosRec, fn($m) => str_contains($m, 'límite de fechas'))) >= 1);
$ok('el recorrido queda registrado para el aviso', ($resRec['id'] ?? 0) > 0 && ($avisoRec = \Classes\RecorridoAutomatico::ultimoAviso((int)$proyRec->id)) !== null
    && $avisoRec['id'] === $resRec['id'] && count($avisoRec['cambios']) >= 7 && count($avisoRec['avisos']) >= 3);
$ok('la comprobación diaria no repite el trabajo el mismo día', \Classes\RecorridoAutomatico::ejecutarSiToca((int)$proyRec->id, false, 'prueba', $hoyRec) === 0
    && (string)Model\Proyecto::find((int)$proyRec->id)->recorrido_ultimo === $hoyRec);

$resInf = \Classes\RecorridoAutomatico::ejecutarAhora($proyRecInf, 'prueba', $hoyRec);
$e1 = Model\Actividad::find($e1->id); $e2 = Model\Actividad::find($e2->id);
$ok('en dependencias no automático solo se recorre la actividad encendida', $e1->fecha_inicio === '2026-11-10' && $e2->fecha_inicio === '2026-11-04' && ($resInf['id'] ?? 0) > 0);

// Con Monitoreo activo, la sucesora sigue a su predecesora aunque el proyecto esté en Informativo
$proyMon = new Model\Proyecto(['codigo' => 'CI-MON', 'nombre' => 'Monitoreo dependencias', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id, 'modo_dependencias' => 'informativo']);
$proyMon->id = (int)$proyMon->guardar()['id'];
$proyMon->inicializarJornadaDefault();
$partMon = new Model\Partida(['proyecto_id' => $proyMon->id, 'codigo' => 'MON.1', 'nombre' => 'Partida monitoreo', 'orden' => 1]);
$partMon->id = (int)$partMon->guardar()['id'];
$mkActMon = function (string $codigo, string $ini, string $fin, array $extra = []) use ($partMon) {
    $a = new Model\Actividad(array_merge(['partida_id' => $partMon->id, 'codigo' => $codigo, 'nombre' => $codigo, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'duracion_dias' => 2, 'progreso' => 0], $extra));
    $a->id = (int)$a->guardar()['id'];
    return Model\Actividad::find($a->id);
};
$mP = $mkActMon('MON.1.1', '2026-11-02', '2026-11-03');
$mS = $mkActMon('MON.1.2', '2026-11-04', '2026-11-05', ['recorrido_automatico' => 1]);
$mN = $mkActMon('MON.1.3', '2026-11-04', '2026-11-05');
\Classes\Dependencias::guardar((int)$proyMon->id, 'a' . $mP->id, 'a' . $mS->id, 'FS', 0);
\Classes\Dependencias::guardar((int)$proyMon->id, 'a' . $mP->id, 'a' . $mN->id, 'FS', 0);
$mP->fecha_inicio = '2026-11-10'; $mP->fecha_fin = '2026-11-11'; $mP->guardar();
$movMon = \Classes\Dependencias::propagar(Model\Proyecto::find((int)$proyMon->id));
$mS = Model\Actividad::find($mS->id); $mN = Model\Actividad::find($mN->id);
$ok('con Monitoreo activo la sucesora sigue a su predecesora aunque el proyecto esté en Informativo', $movMon > 0
    && $mS->fecha_inicio === '2026-11-12' && $mS->fecha_fin === '2026-11-13' && $mN->fecha_inicio === '2026-11-04');
$avisoMon = \Classes\RecorridoAutomatico::ultimoAviso((int)$proyMon->id);
$ok('la propagación por Monitoreo queda registrada para el aviso', $avisoMon !== null && in_array('MON.1.2', array_column($avisoMon['cambios'], 'codigo'), true));
$db->query("DELETE FROM proyectos WHERE id = " . (int)$proyMon->id);

// Deshacer: restaura todas las fechas del último recorrido
$okRec = \Classes\RecorridoAutomatico::deshacer($proyRec, (int)$resRec['id'], (int)$u->id);
$aOn = Model\Actividad::find($aOn->id); $aPred = Model\Actividad::find($aPred->id); $aSucc = Model\Actividad::find($aSucc->id);
$subVen = Model\Subactividad::find($subVen->id); $aBloque = Model\Actividad::find($aBloque->id); $b1 = Model\Subactividad::find($b1->id); $b2 = Model\Subactividad::find($b2->id);
$ok('deshacer restaura actividades, subactividades y el envolvente de su padre', $okRec['ok'] && $okRec['restauradas'] === count($resRec['cambios']) && $okRec['omitidas'] === 0
    && $aOn->fecha_inicio === '2026-11-02' && $aPred->fecha_inicio === '2026-11-02' && $aSucc->fecha_inicio === '2026-11-04'
    && $subVen->fecha_inicio === '2026-11-04' && $aBloque->fecha_inicio === '2026-11-04' && $b1->fecha_inicio === '2026-11-04' && $b2->fecha_inicio === '2026-11-05');
$ok('el recorrido deshecho ya no aparece como aviso', \Classes\RecorridoAutomatico::ultimoAviso((int)$proyRec->id) === null);

// Deshacer no pisa una fecha que cambió después: la omite y restaura el resto
$resRec2 = \Classes\RecorridoAutomatico::ejecutarAhora($proyRec, 'prueba', $hoyRec);
$aPred = Model\Actividad::find($aPred->id);
$aPred->fecha_inicio = '2026-11-16'; $aPred->fecha_fin = '2026-11-17'; $aPred->guardar();
$okRec2 = \Classes\RecorridoAutomatico::deshacer($proyRec, (int)$resRec2['id'], (int)$u->id);
$aPred = Model\Actividad::find($aPred->id); $aSucc = Model\Actividad::find($aSucc->id);
$ok('deshacer omite la fecha cambiada después y restaura las demás', $okRec2['ok'] && $okRec2['omitidas'] === 1 && $okRec2['restauradas'] === count($resRec2['cambios']) - 1
    && $aPred->fecha_inicio === '2026-11-16' && $aSucc->fecha_inicio === '2026-11-04');

// El aviso se pinta con el detalle y el botón de deshacer
\Classes\RecorridoAutomatico::ejecutarAhora($proyRec, 'prueba', $hoyRec);
$_SESSION = ['id' => (int)$u->id, 'rol' => 'admin', 'nombre' => 'Admin CI', 'email' => 'admin@po.local'];
$proyRecVista = Model\Proyecto::find((int)$proyRec->id);
$_GET = [];
$_SERVER['REQUEST_URI'] = '/programa?proyecto=' . (int)$proyRec->id;
$proyecto = $proyRecVista;
ob_start();
include __DIR__ . '/../views/templates/recorrido-aviso.php';
$htmlAvisoRec = (string)ob_get_clean();
$ok('el aviso muestra el detalle, los cambios y el botón para deshacer', str_contains($htmlAvisoRec, 'data-rec-aviso=') && str_contains($htmlAvisoRec, 'Monitoreo automático aplicado')
    && str_contains($htmlAvisoRec, 'Encendida vencida') && str_contains($htmlAvisoRec, 'action="/recorrido/deshacer"') && str_contains($htmlAvisoRec, 'Deshacer'));
$_GET = [];

$db->query("DELETE FROM proyectos WHERE id = " . (int)$proyRec->id);
$db->query("DELETE FROM proyectos WHERE id = " . (int)$proyRecInf->id);

// ---- Historial de la Línea de tiempo: captura, motivo y cascada ----
echo "Historial de la Línea de tiempo\n";
$_SESSION = ['id' => (int)$u->id, 'rol' => 'admin', 'nombre' => 'Admin CI', 'email' => 'admin@po.local'];
$ML = \Classes\MonitoreoLineatiempo::class;
$ok('las tablas del historial de la Línea de tiempo existen', $ML::disponible());
$proyH = new Model\Proyecto(['codigo' => 'CI-LTH', 'nombre' => 'Historial LT', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id]);
$proyH->id = (int)$proyH->guardar()['id'];
$proyH->inicializarJornadaDefault();
$partH = new Model\Partida(['proyecto_id' => $proyH->id, 'codigo' => 'LTH.1', 'nombre' => 'Partida historial', 'orden' => 1]);
$partH->id = (int)$partH->guardar()['id'];
$mkH = function (string $codigo, string $ini, string $fin, int $dur) use ($partH) {
    $a = new Model\Actividad(['partida_id' => $partH->id, 'codigo' => $codigo, 'nombre' => 'Actividad ' . $codigo, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'duracion_dias' => $dur, 'progreso' => 0]);
    $a->id = (int)$a->guardar()['id'];
    return Model\Actividad::find($a->id);
};
$hPad = $mkH('LTH.1.1', '2026-11-02', '2026-11-06', 5);
$hSucc = $mkH('LTH.1.2', '2026-11-09', '2026-11-10', 2);
$mkS = function (string $nom, string $ini, string $fin) use ($hPad) {
    $s = new Model\Subactividad(['actividad_id' => $hPad->id, 'nombre' => $nom, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'progreso' => 0]);
    $s->id = (int)$s->guardar()['id'];
    return Model\Subactividad::find($s->id);
};
$hS1 = $mkS('Tramo 1', '2026-11-02', '2026-11-04');
$hS2 = $mkS('Tramo 2', '2026-11-05', '2026-11-06');
\Classes\Dependencias::guardar((int)$proyH->id, 'a' . $hPad->id, 'a' . $hSucc->id, 'FS', 0);

$snapIni = $ML::instantanea((int)$proyH->id, true);
$ok('la instantánea incluye actividades, subactividades y restricciones', count($snapIni) === 4
    && isset($snapIni['a' . $hPad->id], $snapIni['a' . $hSucc->id], $snapIni['s' . $hS1->id], $snapIni['s' . $hS2->id])
    && array_key_exists('restricciones', $snapIni['a' . $hPad->id]));
$estH = $ML::estado((int)$proyH->id);
$ok('el monitoreo nace apagado y sin capturas', !$estH['activo'] && $estH['capturas'] === 0 && $estH['total_eventos'] === 0);
$actH = $ML::activar($proyH, ['partida' => (int)$partH->id, 'sub' => 1, 'restriccion' => true, 'malo' => 'x'], ['id' => (int)$u->id]);
$ok('activar guarda la captura inicial con todos los nodos y los filtros visibles', $actH['estado']['activo'] && empty($actH['ya_activo'])
    && $actH['estado']['capturas'] === 1 && ($actH['estado']['captura_resumen']['actividades'] ?? 0) === 2
    && ($actH['estado']['captura_resumen']['subactividades'] ?? 0) === 2);
$capRow = $db->query("SELECT * FROM lineatiempo_capturas WHERE proyecto_id = {$proyH->id} ORDER BY id DESC LIMIT 1")->fetch_assoc();
$capFiltros = json_decode((string)$capRow['filtros_json'], true);
$capNodos = json_decode((string)$capRow['nodos_json'], true);
$ok('la captura guarda filtros saneados y los 4 nodos del proyecto', $capFiltros['partida'] === (int)$partH->id && $capFiltros['sub'] === 1 && !isset($capFiltros['malo'])
    && is_array($capNodos) && count($capNodos) === 4);
$actH2 = $ML::activar($proyH, [], ['id' => (int)$u->id]);
$ok('activar de nuevo no duplica la captura', !empty($actH2['ya_activo']) && $actH2['estado']['capturas'] === 1);
$desH = $ML::desactivar($proyH, ['id' => (int)$u->id]);
$ok('desactivar conserva capturas y devuelve la grabación a pausa', !$desH['estado']['activo'] && $desH['estado']['capturas'] === 1);
$actH3 = $ML::activar($proyH, ['estado' => 'pendientes'], ['id' => (int)$u->id]);
$ok('reactivar crea una captura nueva y conserva el historial', $actH3['estado']['activo'] && $actH3['estado']['capturas'] === 2);

$antesH = $ML::instantanea((int)$proyH->id);
\Classes\Subactividades::moverInicio(Model\Actividad::find((int)$hPad->id), '2026-11-09');
\Classes\Dependencias::propagar(Model\Proyecto::find((int)$proyH->id));
$hPad = Model\Actividad::find((int)$hPad->id); $hSucc = Model\Actividad::find((int)$hSucc->id);
$hS1 = Model\Subactividad::find((int)$hS1->id); $hS2 = Model\Subactividad::find((int)$hS2->id);
$ok('mover el padre desplaza sus subactividades y la sucesora automática', $hPad->fecha_inicio === '2026-11-09'
    && $hSucc->fecha_inicio !== '2026-11-09' && $hS1->fecha_inicio === '2026-11-09');
$ev1 = $ML::registrarEvento($proyH, $antesH, null, 'a' . $hPad->id, 'propio', 'Cambio de prueba', ['id' => (int)$u->id], 'lineatiempo', '11111111-1111-4111-8111-111111111111');
$rolesEv1 = $ev1 ? array_column($ev1['afectados'], 'rol') : [];
$ok('el evento guarda motivo, nota y todos los afectados con su rol', $ev1 && $ev1['total'] >= 4
    && in_array('principal', $rolesEv1, true) && in_array('hija', $rolesEv1, true) && in_array('dependencia', $rolesEv1, true));
$evRow = $db->query("SELECT * FROM lineatiempo_eventos WHERE id = " . (int)($ev1['id'] ?? 0))->fetch_assoc();
$ok('la fila del evento coincide con el motivo y la nota', ($evRow['motivo'] ?? '') === 'propio' && ($evRow['nota'] ?? '') === 'Cambio de prueba'
    && ($evRow['nodo_tipo'] ?? '') === 'actividad' && (int)($evRow['nodo_id'] ?? 0) === (int)$hPad->id && (int)($evRow['afectados_total'] ?? 0) === (int)($ev1['total'] ?? -1));
$evDup = $ML::registrarEvento($proyH, $antesH, null, 'a' . $hPad->id, 'propio', 'Cambio de prueba', ['id' => (int)$u->id], 'lineatiempo', '11111111-1111-4111-8111-111111111111');
$ok('el mismo gesto reenviado no duplica el evento', $evDup && !empty($evDup['duplicado'])
    && (int)$db->query("SELECT COUNT(*) FROM lineatiempo_eventos WHERE proyecto_id = {$proyH->id}")->fetch_row()[0] === 1);

$antesH = $ML::instantanea((int)$proyH->id);
$subMov = Model\Subactividad::find((int)$hS1->id);
$subMov->fecha_inicio = '2026-11-10'; $subMov->fecha_fin = '2026-11-12';
$rSub = \Classes\Subactividades::guardar($subMov, Model\Actividad::find((int)$hPad->id), ['propagar' => false, 'hoja' => false]);
$ev2 = $ML::registrarEvento($proyH, $antesH, null, 's' . $hS1->id, 'sin_motivo', 'nota que se descarta', ['id' => (int)$u->id], 'lineatiempo', '22222222-2222-4222-8222-222222222222');
$afEv2 = $ev2 ? $ev2['afectados'] : [];
$afPrin = null;
foreach ($afEv2 as $af) if ($af['rol'] === 'principal') $afPrin = $af;
$ok('mover una subactividad registra su evento con «Sin motivo» y al padre como afectado', !empty($rSub['ok']) && $ev2
    && $afPrin && $afPrin['nodo_tipo'] === 'subactividad' && in_array('padre', array_column($afEv2, 'rol'), true)
    && (string)$db->query("SELECT nota FROM lineatiempo_eventos WHERE id = " . (int)$ev2['id'])->fetch_row()[0] === '');

$resH = $ML::resumen((int)$proyH->id);
$porMot = [];
foreach ($resH['por_motivo'] as $pm) $porMot[$pm['clave']] = $pm['total'];
$ok('el resumen cuenta eventos y motivos', $resH['total_eventos'] === 2 && $resH['nodos_afectados'] >= 4
    && ($porMot['propio'] ?? 0) === 1 && ($porMot['sin_motivo'] ?? 0) === 1);
$evProp = $ML::listarEventos((int)$proyH->id, ['motivo' => 'propio'], 1, 20);
$ok('el panel filtra por motivo y trae los afectados', $evProp['total'] === 1 && $evProp['eventos'][0]['motivo'] === 'propio'
    && $evProp['eventos'][0]['usuario_nombre'] === (string)$u->nombre && count($evProp['eventos'][0]['afectados']) >= 4);
$evQ = $ML::listarEventos((int)$proyH->id, ['q' => 'LTH.1.2'], 1, 20);
$ok('el panel busca también en actividades afectadas', $evQ['total'] === 1 && $evQ['eventos'][0]['motivo'] === 'propio');
$usH = $ML::usuarios((int)$proyH->id);
$ok('el filtro de usuarios trae a quien registró cambios', count($usH) === 1 && $usH[0]['nombre'] === (string)$u->nombre);
$ok('la validación exige texto en «Otro motivo» y limita la nota a 500', $ML::validarMotivo('otro', '') !== null
    && $ML::validarMotivo('propio', str_repeat('x', 501)) !== null
    && $ML::validarMotivo('otro', 'Motivo escrito') === null && $ML::validarMotivo('sin_motivo', '') === null);

$capsH = $ML::capturas((int)$proyH->id);
$ok('las capturas se listan de la más reciente a la más antigua', count($capsH) === 2 && $capsH[0]['id'] > $capsH[1]['id'] && $capsH[0]['usuario_nombre'] === (string)$u->nombre);
$cmpH = $ML::compararConCaptura((int)$proyH->id);
$ok('la comparación de la última captura detecta las fechas cambiadas', $cmpH['captura'] !== null && $cmpH['total'] >= 3
    && in_array('fechas', array_column($cmpH['filas'], 'situacion'), true));
$cmpVieja = $ML::compararConCaptura((int)$proyH->id, (int)$capsH[1]['id']);
$ok('se puede comparar una captura anterior', $cmpVieja['captura']['id'] === (int)$capsH[1]['id'] && $cmpVieja['total'] >= 3);

$datosRep = $ML::datosReporte($proyH, ['motivo' => 'propio']);
$ok('los datos del reporte respetan el filtro de motivo', count($datosRep['eventos']) === 1
    && $datosRep['resumen']['total_eventos'] === 1 && !empty($datosRep['comparacion']['captura']));
$expH = new \Classes\Exportadores\HistorialLineatiempoPdfExporter($proyH);
$rutaH = $expH->setFiltros(['motivo' => 'propio'])->generar('Historial-linea-de-tiempo');
$pdfH = (string)@file_get_contents($rutaH);
$ok('el reporte PDF del historial se genera', str_starts_with($pdfH, '%PDF') && strlen($pdfH) > 1000);
@unlink($rutaH);

$desH2 = $ML::desactivar($proyH, ['id' => (int)$u->id]);
$ok('el historial sigue disponible tras pausar', !$desH2['estado']['activo'] && $desH2['estado']['total_eventos'] === 2 && $desH2['estado']['capturas'] === 2);
$db->query("DELETE FROM proyectos WHERE id = " . (int)$proyH->id);
$ok('borrar el proyecto elimina también su historial', (int)$db->query("SELECT COUNT(*) FROM lineatiempo_eventos WHERE proyecto_id = {$proyH->id}")->fetch_row()[0] === 0);

// ---- Campos personalizados de actividad compartidos con Lookahead ----
echo "Campos personalizados en Lookahead\n";
$_SESSION = ['id' => (int)$u->id, 'rol' => 'admin', 'nombre' => (string)$u->nombre, 'email' => (string)$u->email];
$proyCP = new Model\Proyecto(['codigo' => 'CP-LA', 'nombre' => 'Campos Lookahead', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-12-31', 'usuario_id' => (int)$u->id]);
$proyCP->id = (int)$proyCP->guardar()['id'];
$proyCP->inicializarJornadaDefault();
$partCP = new Model\Partida(['proyecto_id' => $proyCP->id, 'codigo' => 'CPL.1', 'nombre' => 'Partida CP', 'orden' => 1]);
$partCP->id = (int)$partCP->guardar()['id'];
$actCP = new Model\Actividad(['partida_id' => $partCP->id, 'codigo' => 'CPL.1.1', 'nombre' => 'Actividad CP', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-11-06', 'duracion_dias' => 5, 'progreso' => 0]);
$actCP->id = (int)$actCP->guardar()['id'];
$okDis = \Classes\ListaDiseno::guardar((int)$proyCP->id, 'lookahead', [
    ['k' => 'id', 'n' => ''], ['k' => 'actividad', 'n' => ''], ['k' => \Classes\ListaDiseno::LOOKAHEAD_REJILLA, 'n' => ''],
    ['k' => 'limitaciones', 'n' => ''], ['k' => 'comp', 'n' => ''], ['k' => 'pta', 'n' => ''],
]);
$ok('se guarda un diseño de Lookahead sin campos personalizados', $okDis);
[$okCP, $msgCP] = \Classes\CamposPersonalizados::guardar((int)$proyCP->id, 0, 'actividad', 'Turno', 'lista', "A\nB");
$camposCP = \Classes\CamposPersonalizados::deProyecto((int)$proyCP->id, 'actividad');
$campoCPId = (int)array_key_first($camposCP);
$colsLA = \Classes\ListaDiseno::columnas((int)$proyCP->id, 'lookahead');
$colCP = null;
foreach ($colsLA as $c) if ($c['k'] === 'cp_' . $campoCPId) $colCP = $c;
$ok('el campo de actividad se agrega al diseño guardado de Lookahead', $okCP && $campoCPId > 0
    && in_array('cp_' . $campoCPId, array_column($colsLA, 'k'), true)
    && $colCP && (int)($colCP['campo']['id'] ?? 0) === $campoCPId && ($colCP['campo']['nombre'] ?? '') === 'Turno');
$db->query("DELETE FROM disenos_lista WHERE proyecto_id = {$proyCP->id} AND herramienta = 'lookahead'");
$colsDef = \Classes\ListaDiseno::columnas((int)$proyCP->id, 'lookahead');
$ok('sin diseño guardado el Lookahead también trae el campo de actividad', in_array('cp_' . $campoCPId, array_column($colsDef, 'k'), true));
$okValCP = \Classes\CamposPersonalizados::guardarValor((int)$proyCP->id, $campoCPId, (int)$actCP->id, 'A');
$valsCP = \Classes\CamposPersonalizados::valores((int)$proyCP->id, 'actividad');
$ok('el valor del campo se guarda y el filtro del Lookahead coincide', $okValCP[0]
    && \Classes\CamposPersonalizados::coincide($valsCP[(int)$actCP->id] ?? [], [$campoCPId => 'A'], $camposCP)
    && !\Classes\CamposPersonalizados::coincide($valsCP[(int)$actCP->id] ?? [], [$campoCPId => 'B'], $camposCP));
$ok('la etiqueta de la entidad actividad menciona Lookahead', str_contains(\Classes\CamposPersonalizados::ENTIDADES['actividad'], 'Lookahead'));
[$okNoColorType] = \Classes\CamposPersonalizados::guardar((int)$proyCP->id, 0, 'actividad', 'Tipo inválido', 'color', '');
$ok('el tipo de campo Color ya no se acepta', $okNoColorType === false);
[$okColTitle, $msgColTitle] = \Classes\CamposPersonalizados::guardar((int)$proyCP->id, $campoCPId, 'actividad', 'Turno', 'lista', "A\nB", '#0EA5E9');
$camposTit = \Classes\CamposPersonalizados::deProyecto((int)$proyCP->id, 'actividad');
$ok('editar un campo guarda el color del título normalizado', $okColTitle && ($camposTit[$campoCPId]['color'] ?? '') === '#0ea5e9'
    && str_contains(\Classes\CamposPersonalizados::estiloTitulo($camposTit[$campoCPId]), 'background-color:#0ea5e9;color:#'));
$ok('un color inválido en el campo se guarda como sin color', (function () use ($proyCP, $campoCPId) {
    \Classes\CamposPersonalizados::guardar((int)$proyCP->id, $campoCPId, 'actividad', 'Turno', 'lista', "A\nB", 'rojo');
    $c = \Classes\CamposPersonalizados::deProyecto((int)$proyCP->id, 'actividad')[$campoCPId] ?? [];
    return ($c['color'] ?? 'x') === '';
})());
$okFijarColor = \Classes\CamposPersonalizados::fijarColor((int)$proyCP->id, $campoCPId, '#DC2626');
$ok('fijarColor actualiza solo el color del título del campo', $okFijarColor
    && (\Classes\CamposPersonalizados::deProyecto((int)$proyCP->id, 'actividad')[$campoCPId]['color'] ?? '') === '#dc2626'
    && !\Classes\CamposPersonalizados::fijarColor((int)$proyCP->id, 999999, '#dc2626'));
\Classes\CamposPersonalizados::fijarColor((int)$proyCP->id, $campoCPId, '#0EA5E9');
$colsLA2 = \Classes\ListaDiseno::columnas((int)$proyCP->id, 'lookahead');
$colTit2 = null;
foreach ($colsLA2 as $c) if ($c['k'] === 'cp_' . $campoCPId) $colTit2 = $c;
$ok('el diseño de Lookahead lleva el color del título del campo', $colTit2
    && ($colTit2['campo']['color'] ?? '') === '#0ea5e9'
    && str_contains(\Classes\CamposPersonalizados::estiloTitulo($colTit2['campo']), 'background-color:#0ea5e9;color:#'));
$db->query("DELETE FROM proyectos WHERE id = " . (int)$proyCP->id);

// ---------- Seguimiento de pendientes ----------
echo "Seguimiento de pendientes\n";
$_SESSION = ['id' => (int)$u->id, 'nombre' => 'Admin CI', 'email' => $u->email, 'rol' => 'admin'];
$proyS = new Model\Proyecto(['codigo' => 'CI-SEG', 'nombre' => 'Seguimiento CI', 'fecha_inicio' => date('Y-m-d', strtotime('-30 days')), 'fecha_fin' => date('Y-m-d', strtotime('+30 days')), 'usuario_id' => (int)$u->id]);
$proyS->id = (int)($proyS->guardar()['id'] ?? 0);
$pidS = (int)$proyS->id;
$ok('se crea el proyecto de seguimiento', $pidS > 0 && \Classes\Seguimiento::disponible());
if ($pidS > 0) {
    $hoyS = date('Y-m-d');
    $ayerS = date('Y-m-d', strtotime('-3 days'));
    $hace5S = date('Y-m-d', strtotime('-5 days'));
    $db->query("INSERT INTO partidas (proyecto_id, codigo, nombre, orden) VALUES ($pidS, 'S1', 'Partida seguimiento', 1)");
    $partS = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin, orden, progreso, prioridad) VALUES ($partS, 'S1.1', 'Actividad atrasada CI', '$hace5S', 1, '$ayerS', 1, 20, 'alta')");
    $actS = (int)$db->insert_id;
    $db->query("INSERT INTO actividades (partida_id, codigo, nombre, fecha_inicio, duracion_dias, fecha_fin, orden, progreso, restriccion_tipo, restriccion_fecha) VALUES ($partS, 'S1.2', 'Actividad limite CI', '$hace5S', 1, '" . date('Y-m-d', strtotime('+5 days')) . "', 2, 10, 'no_despues', '$ayerS')");
    $actLimS = (int)$db->insert_id;
    $tipoS = (int)$db->query("SELECT id FROM tipos_restriccion LIMIT 1")->fetch_row()[0];
    $db->query("INSERT INTO restricciones (actividad_id, tipo_id, descripcion, fecha_limite, responsable_texto) VALUES ($actS, $tipoS, 'Restriccion vencida CI', '$ayerS', 'Residente CI')");
    $resS = (int)$db->insert_id;
    $db->query("INSERT INTO restriccion_recordatorios (restriccion_id, fecha, mensaje) VALUES ($resS, '$hoyS', 'Recordar CI')");
    $db->query("INSERT INTO materiales (proyecto_id, nombre, referencia, unidad, cantidad, compra, fecha_compra_prog, fecha_entrega_prog) VALUES ($pidS, 'Acero CI', 'AC-1', 'kg', 10, 'pendiente', '$ayerS', '$ayerS')");
    $matS = (int)$db->insert_id;
    $db->query("INSERT INTO msrs (proyecto_id, nombre) VALUES ($pidS, 'MSR CI')");
    $msrS = (int)$db->insert_id;
    $db->query("INSERT INTO msr_items (proyecto_id, msr_id, material_id, status, fecha_envio_requerida, fecha_compra_prog) VALUES ($pidS, $msrS, $matS, 'P', '$ayerS', '$hace5S')");
    $msrItemS = (int)$db->insert_id;
    $db->query("INSERT INTO submittals (proyecto_id, fecha, numero_submittal, estatus) VALUES ($pidS, '$ayerS', 'SUB-CI-1', 'rechazado')");
    $subS = (int)$db->insert_id;
    $db->query("INSERT INTO punch_items (proyecto_id, titulo, severidad, estado, fecha_limite) VALUES ($pidS, 'Punch CI critico', 'critica', 'abierto', '$ayerS')");
    $punS = (int)$db->insert_id;
    $db->query("INSERT INTO rfis (proyecto_id, numero, asunto, fecha, fecha_limite, estado) VALUES ($pidS, 'RFI-CI-1', 'Consulta CI', '$ayerS', '$ayerS', 'abierto')");
    $rfiS = (int)$db->insert_id;
    $db->query("INSERT INTO ordenes_cambio (proyecto_id, numero, titulo, estado, fecha) VALUES ($pidS, 'OC-1', 'Cambio CI', 'solicitada', '$ayerS')");
    $camS = (int)$db->insert_id;

    $pendS = \Classes\Seguimiento::pendientes($pidS);
    $ok('el motor detecta las fuentes del núcleo: actividades, restricciones, materiales, MSR, submittals, punch, RFI y cambios',
        isset($pendS['actividad:' . $actS], $pendS['actividad_limite:' . $actLimS], $pendS['restriccion:' . $resS],
            $pendS['material_compra:' . $matS], $pendS['material_entrega:' . $matS], $pendS['msr_envio:' . $msrItemS],
            $pendS['submittal:' . $subS], $pendS['punch:' . $punS], $pendS['rfi:' . $rfiS], $pendS['cambio:' . $camS]));
    $ok('materiales vencidos cruzan catálogo y MSR sin duplicar y usan la fecha más vencida',
        isset($pendS['material_compra:' . $matS])
        && $pendS['material_compra:' . $matS]['vence'] === $hace5S
        && str_contains($pendS['material_compra:' . $matS]['detalle'], 'Catálogo')
        && str_contains($pendS['material_compra:' . $matS]['detalle'], 'MSR'));
    $ok('la severidad clasifica actividad alta, punch crítico y restricción con recordatorio',
        $pendS['actividad:' . $actS]['severidad'] === 'critico'
        && $pendS['punch:' . $punS]['severidad'] === 'critico'
        && str_contains($pendS['restriccion:' . $resS]['detalle'], 'Recordatorio')
        && $pendS['actividad_limite:' . $actLimS]['severidad'] === 'critico');

    $listaS = \Classes\Seguimiento::sincronizar($pidS);
    $porClaveS = [];
    foreach ($listaS as $x) $porClaveS[$x['clave']] = $x;
    $ok('sincronizar guarda los pendientes y registra la detección',
        isset($porClaveS['actividad:' . $actS]) && $porClaveS['actividad:' . $actS]['estado'] === 'pendiente'
        && (int)$db->query("SELECT COUNT(*) FROM seguimiento_items WHERE proyecto_id = $pidS")->fetch_row()[0] >= 10
        && (int)$db->query("SELECT COUNT(*) FROM seguimiento_eventos e JOIN seguimiento_items i ON i.id = e.item_id WHERE i.proyecto_id = $pidS AND e.accion = 'detectado'")->fetch_row()[0] >= 10);
    $ok('el resumen de la campana trae los críticos primero y respeta el límite',
        ($resS = \Classes\Seguimiento::resumen($pidS, 5)) && $resS['total'] >= 10 && $resS['criticos'] >= 2
        && count($resS['items']) === 5 && $resS['items'][0]['severidad'] === 'critico');

    $rTomar = \Classes\Seguimiento::accion($pidS, 'actividad:' . $actS, 'tomar', [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('tomar asigna al usuario y deja el pendiente en atención', $rTomar['ok'] && $rTomar['item']['estado'] === 'en_atencion' && (int)$rTomar['item']['responsable_id'] === (int)$u->id);
    $rAsig = \Classes\Seguimiento::accion($pidS, 'actividad:' . $actS, 'asignar', ['responsable_id' => '999999'], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('asignar rechaza a una persona sin acceso al proyecto', !$rAsig['ok']);
    $rAsig0 = \Classes\Seguimiento::accion($pidS, 'actividad:' . $actS, 'asignar', ['responsable_id' => '0'], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('quitar el responsable devuelve el pendiente a pendiente', $rAsig0['ok'] && $rAsig0['item']['estado'] === 'pendiente' && $rAsig0['item']['responsable_id'] === null);
    $rPos = \Classes\Seguimiento::accion($pidS, 'actividad:' . $actS, 'pospender', ['dias' => '3'], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('posponer guarda la fecha futura y el estado pospuesto', $rPos['ok'] && $rPos['item']['estado'] === 'pospuesto' && $rPos['item']['pospuesto_hasta'] === date('Y-m-d', strtotime('+3 days')));
    $db->query("UPDATE seguimiento_items SET pospuesto_hasta = '" . date('Y-m-d', strtotime('-1 day')) . "' WHERE proyecto_id = $pidS AND clave = 'actividad:" . $actS . "'");
    \Classes\Seguimiento::sincronizar($pidS);
    $itemWake = \Classes\Seguimiento::item($pidS, 'actividad:' . $actS);
    $ok('al vencer la posposición vuelve a pendiente', $itemWake && $itemWake['estado'] === 'pendiente' && $itemWake['pospuesto_hasta'] === null);
    $rNota = \Classes\Seguimiento::accion($pidS, 'actividad:' . $actS, 'nota', ['nota' => 'Llamar al proveedor'], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('la nota se guarda y queda en el evento', $rNota['ok'] && $rNota['item']['nota'] === 'Llamar al proveedor'
        && (int)$db->query("SELECT COUNT(*) FROM seguimiento_eventos WHERE accion = 'nota' AND item_id = " . (int)$rNota['item']['id'])->fetch_row()[0] === 1);

    $rDescMal = \Classes\Seguimiento::accion($pidS, 'rfi:' . $rfiS, 'descartar', ['motivo' => 'otro', 'motivo_texto' => ''], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('descartar con «Otro motivo» exige texto', !$rDescMal['ok']);
    $rDesc = \Classes\Seguimiento::accion($pidS, 'rfi:' . $rfiS, 'descartar', ['motivo' => 'no_aplica', 'motivo_texto' => 'Prueba'], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('descartar guarda el motivo y lo saca de la campana', $rDesc['ok'] && $rDesc['item']['estado'] === 'descartado'
        && str_contains($rDesc['item']['motivo_cierre'], 'No aplica')
        && !in_array('rfi:' . $rfiS, array_column(\Classes\Seguimiento::resumen($pidS, 50)['items'], 'clave'), true));
    $db->query("UPDATE rfis SET estado = 'cerrado' WHERE id = $rfiS");
    \Classes\Seguimiento::sincronizar($pidS);
    $ok('un descartado no se cierra ni se borra cuando desaparece su origen',
        (\Classes\Seguimiento::item($pidS, 'rfi:' . $rfiS)['estado'] ?? '') === 'descartado');
    $rReac = \Classes\Seguimiento::accion($pidS, 'rfi:' . $rfiS, 'reactivar', [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('reactivar devuelve un descartado a pendiente', $rReac['ok'] && $rReac['item']['estado'] === 'pendiente');

    $db->query("UPDATE actividades SET progreso = 100, status = 'completada' WHERE id = $actS");
    \Classes\Seguimiento::sincronizar($pidS);
    $itemRes = \Classes\Seguimiento::item($pidS, 'actividad:' . $actS);
    $ok('al completar la actividad el pendiente se cierra automáticamente con su motivo',
        $itemRes && $itemRes['estado'] === 'resuelto' && (int)$itemRes['resuelto_auto'] === 1 && $itemRes['resuelto_en'] !== null
        && str_contains((string)$itemRes['motivo_cierre'], 'dejó de existir'));
    $rRes = \Classes\Seguimiento::accion($pidS, 'actividad:' . $actS, 'tomar', [], ['id' => (int)$u->id, 'nombre' => 'Admin CI']);
    $ok('un pendiente resuelto ya no acepta acciones de seguimiento', !$rRes['ok']);
    $db->query("UPDATE actividades SET progreso = 20, status = 'en_proceso' WHERE id = $actS");
    \Classes\Seguimiento::sincronizar($pidS);
    $itemReab = \Classes\Seguimiento::item($pidS, 'actividad:' . $actS);
    $ok('si el problema vuelve, el pendiente se reabre solo', $itemReab && $itemReab['estado'] === 'pendiente' && $itemReab['resuelto_en'] === null);
    $nEvS = (int)$db->query("SELECT COUNT(*) FROM seguimiento_eventos e JOIN seguimiento_items i ON i.id = e.item_id WHERE i.proyecto_id = $pidS AND i.clave = 'actividad:" . $actS . "'")->fetch_row()[0];
    $ok('el historial conserva detección, acciones, cierre y reapertura', $nEvS >= 7);

    $idsS = array_map(fn($x) => (int)$x['id'], $db->query("SELECT id FROM seguimiento_items WHERE proyecto_id = $pidS")->fetch_all(MYSQLI_ASSOC));
    $db->query("DELETE FROM proyectos WHERE id = $pidS");
    $ok('borrar el proyecto elimina su seguimiento e historial',
        (int)$db->query("SELECT COUNT(*) FROM seguimiento_items WHERE proyecto_id = $pidS")->fetch_row()[0] === 0
        && (!$idsS || (int)$db->query("SELECT COUNT(*) FROM seguimiento_eventos WHERE item_id IN (" . implode(',', $idsS) . ")")->fetch_row()[0] === 0));
}

$_SESSION = [];

echo $fallos ? "\n$fallos prueba(s) fallaron\n" : "\nIntegración OK\n";
exit($fallos ? 1 : 0);
