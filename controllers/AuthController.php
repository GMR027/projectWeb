<?php

namespace Controllers;

use MVC\Router;
use Model\Usuario;
use Model\Proyecto;
use Model\ProyectoAcceso;
use Model\Organizacion;
use Classes\Email;
use Classes\LoginLimite;
use Classes\Plan;

class AuthController
{
    public static function login(Router $router)
    {
        $alertas = [];
        $usuario = new Usuario();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Solo textos: un formulario manipulado (email[]=…) no debe romper la autenticación
            $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $usuario = new Usuario(['email' => $email, 'password' => $password]);
            $alertas = $usuario->validarLogin();

            if (empty($alertas)) {
                $ip = ip_cliente();
                if (random_int(1, 100) === 1) LoginLimite::limpiar();   // ~1 % de los intentos purga registros de +24 h
                $espera = LoginLimite::espera($ip, $email);
                if ($espera > 0) {
                    \Classes\Accesos::registrar(null, $email, 'bloqueado');
                    Usuario::setAlerta('error', 'Demasiados intentos fallidos. Espera ' . (int)ceil($espera / 60) . ' minuto(s) antes de volver a probar.');
                } else {
                    $usuarioDB = Usuario::where('email', $usuario->email);
                    if (!$usuarioDB || !$usuarioDB->confirmado) {
                        LoginLimite::fallo($ip, $email);
                        \Classes\Accesos::registrar(null, $email, 'fallo');
                        Usuario::setAlerta('error', 'El usuario no existe o no está confirmado');
                    } else {
                        if ($usuarioDB->comprobarPassword($password)) {
                            LoginLimite::exito($ip, $email);
                            // Coste del hash actualizado con el tiempo: se rehace sin pedir nada al usuario
                            if (password_needs_rehash((string)$usuarioDB->password, PASSWORD_BCRYPT)) {
                                $usuarioDB->password = $password;
                                $usuarioDB->hashPassword();
                                $usuarioDB->guardar();
                            }
                            session_regenerate_id(true);
                            \Classes\Sesiones::revocarActual();   // si el navegador ya tenía una sesión, no dejarla huérfana
                            $_SESSION['id'] = $usuarioDB->id;
                            $_SESSION['nombre'] = $usuarioDB->nombre;
                            $_SESSION['email'] = $usuarioDB->email;
                            $_SESSION['rol'] = $usuarioDB->rol;
                            // Sesiones y dispositivos: token propio para poder cerrarla desde Ajustes
                            $_SESSION['sesion_id'] = \Classes\Sesiones::crearWeb((int)$usuarioDB->id) ?: '';
                            unset($_SESSION['sesion_tocado']);
                            // Contraseña inicial o temporal: se pide cambiarla antes de seguir
                            $_SESSION['debe_cambiar'] = Usuario::debeCambiarPassword((int)$usuarioDB->id);
                            \Model\Usuario::marcarUltimoAcceso((int)$usuarioDB->id);
                            \Classes\Accesos::registrar((int)$usuarioDB->id, (string)$usuarioDB->email, 'ok');
                            // Quien escaneó el QR de una lámina sin sesión vuelve a ella después de entrar
                            $volver = (string)($_SESSION['volver_qr'] ?? '');
                            unset($_SESSION['volver_qr']);
                            header('Location: ' . (!empty($_SESSION['debe_cambiar']) ? '/cuenta/password?obligatorio=1' : (str_starts_with($volver, '/vplan/qr?') ? $volver : '/dashboard')));
                            exit;
                        } else {
                            LoginLimite::fallo($ip, $email);
                            \Classes\Accesos::registrar((int)$usuarioDB->id, $email, 'fallo');
                            Usuario::setAlerta('error', 'Password incorrecto');
                        }
                    }
                }
            }
        }

        $alertas = Usuario::getAlertas();
        $router->render('auth/login', [
            'titulo' => 'Iniciar Sesión',
            'alertas' => $alertas,
            'usuario' => $usuario,
            'authLayout' => true
        ]);
    }

    /**
     * Puente de sesión app → web: canjea el código de un solo uso, inicia la sesión normal y
     * redirige a la herramienta pedida. El código caduca a los 120 s y solo sirve una vez.
     */
    public static function accesoApp()
    {
        $codigo = is_string($_GET['c'] ?? null) ? $_GET['c'] : '';
        $enlace = \Classes\EnlacesApp::canjear($codigo);
        if (!$enlace) {
            header('Location: /login?acceso=invalido');
            exit;
        }
        $usuarioDB = Usuario::find((int)$enlace['usuario_id']);
        if (!$usuarioDB || !(int)$usuarioDB->confirmado) {
            header('Location: /login?acceso=invalido');
            exit;
        }

        // Se cierra la sesión web que hubiera en este navegador antes de abrir la de la app.
        \Classes\Sesiones::revocarActual();
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['id'] = $usuarioDB->id;
        $_SESSION['nombre'] = $usuarioDB->nombre;
        $_SESSION['email'] = $usuarioDB->email;
        $_SESSION['rol'] = $usuarioDB->rol;
        $_SESSION['sesion_id'] = \Classes\Sesiones::crearWeb((int)$usuarioDB->id) ?: '';
        unset($_SESSION['sesion_tocado']);
        $_SESSION['debe_cambiar'] = Usuario::debeCambiarPassword((int)$usuarioDB->id);
        Usuario::marcarUltimoAcceso((int)$usuarioDB->id);
        \Classes\Accesos::registrar((int)$usuarioDB->id, (string)$usuarioDB->email, 'ok');

        header('Location: ' . \Classes\EnlacesApp::rutaSegura((string)($enlace['ruta'] ?? '/dashboard')));
        exit;
    }

    public static function logout()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {   // cerrar sesión cambia estado: nada de enlaces GET
            header('Location: /');
            exit;
        }
        \Classes\Sesiones::revocarActual();
        $_SESSION = [];
        session_destroy();
        header('Location: /');   // al cerrar sesión se vuelve a la página principal
        exit;
    }

    public static function crear(Router $router)
    {
        if (self::esClienteGestor()) {
            self::crearVisitante($router);
            return;
        }
        redirigir_si_no_admin();
        $alertas = [];
        $usuario = new Usuario();
        // Alta dentro de una organización ya existente (ficha de Organizaciones):
        //   ?contexto=organizacion&org=ID  → cliente propietario o gestor
        //   ?contexto=equipo&org=ID&tipo=  → visitante o colaborador
        // Sin «org» el contexto organizacion conserva el alta rápida de empresa + propietario.
        $contexto = (string)($_GET['contexto'] ?? $_POST['contexto'] ?? '');
        $contextoOrganizacion = $contexto === 'organizacion';
        $contextoEquipo = $contexto === 'equipo';
        $orgFija = filter_var($_GET['org'] ?? $_POST['org'] ?? null, FILTER_VALIDATE_INT);
        $orgFijaObj = $orgFija ? Organizacion::find($orgFija) : null;
        if (($contextoOrganizacion || $contextoEquipo) && !$orgFijaObj) {
            header('Location: /organizaciones');
            exit;
        }
        $tipoEquipo = (string)($_GET['tipo'] ?? $_POST['tipo'] ?? 'visitante') === 'colaborador' ? 'colaborador' : 'visitante';

        if ($contextoOrganizacion && $orgFijaObj) {
            $rolFijo = $orgFijaObj->propietario_id ? 'gestor' : 'propietario';
            $_POST['rol'] = 'cliente';
            $_POST['rol_org'] = $rolFijo;
            $_POST['organizacion_id'] = (string)$orgFijaObj->id;
            $usuario->rol = 'cliente';
            $usuario->rol_org = $rolFijo;
            $usuario->organizacion_id = (string)$orgFijaObj->id;
        } elseif ($contextoOrganizacion) {
            // Alta rápida: la organización nace con su usuario propietario
            $_POST['rol'] = 'cliente';
            $_POST['rol_org'] = 'propietario';
            $usuario->rol = 'cliente';
            $usuario->rol_org = 'propietario';
        } elseif ($contextoEquipo) {
            $_POST['rol'] = 'visitante';
            $_POST['nivel_acceso'] = $tipoEquipo === 'colaborador' ? 'editar' : 'ver';
            $_POST['organizacion_id'] = (string)$orgFijaObj->id;
            $usuario->rol = 'visitante';
            $usuario->nivel_acceso = $_POST['nivel_acceso'];
            $usuario->rol_org = $tipoEquipo === 'colaborador' ? 'colaborador' : 'visitante';
            $usuario->organizacion_id = (string)$orgFijaObj->id;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $usuario->sincronizar($_POST);
            $esVis = $usuario->rol === 'visitante';
            // Colaborador = visitante con nivel_acceso 'editar' (solo puede escribir donde el dueño lo marque)
            $usuario->nivel_acceso = $esVis && ($_POST['nivel_acceso'] ?? '') === 'editar' ? 'editar' : 'ver';
            $usuario->herramientas = $esVis ? Usuario::herramientasDePost($_POST['herr'] ?? []) : null;
            $usuario->herramientas_edicion = $esVis && $usuario->nivel_acceso === 'editar'
                ? Usuario::herramientasEdicionDePost($_POST['herr_edit'] ?? [], $usuario->herramientasPermitidas()) : null;
            $usuario->puede_archivos_ajenos = $esVis && $usuario->nivel_acceso === 'editar' && !empty($_POST['archivos_ajenos']) ? 1 : 0;
            $usuario->logo = guardar_imagen_subida('logo', 'logos');

            // Organización y rol interno
            $usuario->organizacion_id = null;
            if ($usuario->rol === 'cliente') {
                $rolOrg = (string)($_POST['rol_org'] ?? 'propietario') === 'gestor' ? 'gestor' : 'propietario';
                $usuario->rol_org = $rolOrg;
                $usuario->puede_crear_proyectos = 1;
                if ($rolOrg === 'gestor') {
                    $orgPost = filter_var($_POST['organizacion_id'] ?? null, FILTER_VALIDATE_INT);
                    $orgGestor = $orgPost ? Organizacion::find($orgPost) : null;
                    if (!$orgGestor || !$orgGestor->permiteGestores()) {
                        Usuario::setAlerta('error', 'Para crear un gestor elige una organización con plan Pro o superior.');
                    } else {
                        $usuario->organizacion_id = (int)$orgGestor->id;
                    }
                    $plan = $orgGestor ? $orgGestor->plan() : Plan::de(Plan::POR_DEFECTO);
                } else {
                    // En una organización existente manda su plan, no el del formulario
                    $plan = $contextoOrganizacion && $orgFijaObj ? $orgFijaObj->plan() : Plan::de((string)($_POST['plan_id'] ?? Plan::POR_DEFECTO));
                }
                // Los campos legacy se siembran desde el plan para que nada quede en 0 por descuido.
                $usuario->limite_proyectos = $plan['obras'] ?? 999;
                $usuario->limite_almacenamiento_mb = (int)$plan['almacenamiento_por_obra_mb'];
                $usuario->limite_colaboradores = $plan['usuarios'] === null ? 999 : max(0, (int)$plan['usuarios'] - 1);
                $usuario->limite_visitantes = $plan['visitantes'] === null ? 999 : (int)$plan['visitantes'];
                if ($contextoOrganizacion && $orgFijaObj) {
                    $usuario->organizacion_id = (int)$orgFijaObj->id;
                }
            } elseif ($usuario->rol === 'admin') {
                $usuario->rol_org = 'propietario';
                $usuario->puede_crear_proyectos = 1;
            } else {
                $usuario->rol_org = $usuario->nivel_acceso === 'editar' ? 'colaborador' : 'visitante';
                $usuario->puede_crear_proyectos = 0;
                $orgPostRaw = $_POST['organizacion_id'] ?? null;
                $orgPost = filter_var($orgPostRaw, FILTER_VALIDATE_INT);
                if ($orgPost && Organizacion::find($orgPost)) {
                    $usuario->organizacion_id = $orgPost;
                } elseif ($orgPostRaw === '') {
                    $usuario->organizacion_id = null;   // visitante externo (sin empresa)
                }
            }

            $alertas = $usuario->validarNuevaCuenta();
            $usuario->validarLimiteProyectos();
            $usuario->validarLimitesEquipo();
            // Topes del plan de la organización donde se está dando de alta
            if ($orgFijaObj && ($contextoOrganizacion || $contextoEquipo)) {
                $lim = $orgFijaObj->limites();
                if ($contextoOrganizacion && $lim['usuarios'] !== null && $orgFijaObj->contarAsientos() >= (int)$lim['usuarios']) {
                    Usuario::setAlerta('error', 'La organización ya usó sus ' . (int)$lim['usuarios'] . ' asientos del plan. Sube de plan o libera un usuario.');
                }
                if ($contextoEquipo && $lim['visitantes'] !== null && $orgFijaObj->contarVisitantes() >= (int)$lim['visitantes']) {
                    Usuario::setAlerta('error', 'La organización ya tiene sus ' . (int)$lim['visitantes'] . ' visitantes del plan.');
                }
            }
            $alertas = Usuario::getAlertas();

            if (empty($alertas)) {
                $existe = Usuario::where('email', $usuario->email);
                if ($existe) {
                    Usuario::setAlerta('error', 'El email ya está registrado');
                } else {
                    $usuario->hashPassword();
                    unset($usuario->password2);
                    $usuario->confirmado = 1; // admin crea usuarios ya confirmados
                    $usuario->crearToken();
                    $resultado = $usuario->guardar();
                    $orgFallida = false;
                    if ($resultado['resultado']) {
                        $nuevoId = (int)$resultado['id'];
                        $usuario->id = $nuevoId;   // para crear la organización con el propietario correcto
                        // La contraseña la eligió quien creó la cuenta: se pide cambiarla al entrar
                        Usuario::marcarPasswordTemporal($nuevoId);
                        if ($usuario->rol === 'cliente' && $usuario->rol_org === 'propietario') {
                            if ($contextoOrganizacion && $orgFijaObj && !$orgFijaObj->propietario_id) {
                                // El propietario se suma a la organización que ya existía (no se crea otra)
                                $orgFijaObj->propietario_id = $nuevoId;
                                $orgFijaObj->guardar();
                                $usuario->organizacion_id = (int)$orgFijaObj->id;
                                $usuario->guardar();
                                $org = $orgFijaObj;
                            } else {
                                $org = Organizacion::crearPara($usuario, (string)($_POST['plan_id'] ?? Plan::POR_DEFECTO), $_POST);
                                if ($org) {
                                    $usuario->organizacion_id = (int)$org->id;
                                    $usuario->guardar();
                                } else {
                                    // No se pudo crear (migración sin aplicar o error de BD): que se entere
                                    $orgFallida = true;
                                }
                            }
                        } elseif ($usuario->rol === 'admin') {
                            $interna = Organizacion::interna();
                            if ($interna) {
                                $usuario->organizacion_id = (int)$interna->id;
                                $usuario->guardar();
                            }
                        }
                        if ($usuario->rol !== 'admin') {
                            ProyectoAcceso::sincronizarUsuario($nuevoId, $_POST['proyectos'] ?? []);
                        }
                        if ($orgFallida) {
                            $destino = $contextoOrganizacion
                                ? '/organizaciones?error=org'
                                : '/usuarios?creado=1&organizacion=error';
                        } elseif ($contextoEquipo && $orgFijaObj) {
                            $destino = '/organizaciones/ver?id=' . (int)$orgFijaObj->id . '&creado=1#equipo';
                        } elseif ($contextoOrganizacion && $orgFijaObj) {
                            $destino = '/organizaciones/ver?id=' . (int)$orgFijaObj->id . '&creado=1#clientes';
                        } else {
                            $destino = $contextoOrganizacion ? '/organizaciones?creada=1' : '/usuarios?creado=1';
                        }
                        header('Location: ' . $destino);
                        exit;
                    }
                }
            }
        }

        $alertas = Usuario::getAlertas();
        if ($contextoEquipo) {
            $titulo = $tipoEquipo === 'colaborador' ? 'Nuevo colaborador' : 'Nuevo visitante';
        } elseif ($contextoOrganizacion) {
            $titulo = $orgFijaObj ? 'Nuevo cliente' : 'Nueva organización y cliente';
        } else {
            $titulo = 'Crear Usuario';
        }
        $router->render('auth/crear', [
            'titulo' => $titulo,
            'alertas' => $alertas,
            'usuario' => $usuario,
            'contextoOrganizacion' => $contextoOrganizacion,
            'contextoEquipo' => $contextoEquipo,
            'orgFija' => $orgFijaObj,
            'tipoEquipo' => $tipoEquipo,
            'proyectos' => Proyecto::all('nombre ASC'),
            'asignados' => array_map('intval', $_POST['proyectos'] ?? []),
            'herramientasMarcadas' => $usuario->herramientasPermitidas(),
            'herramientasEdicionMarcadas' => $usuario->herramientasEdicionPermitidas(),
            'archivosAjenos' => (int)$usuario->puede_archivos_ajenos,
            'tipo' => ($usuario->nivel_acceso ?? 'ver') === 'editar' ? 'colaborador' : 'visitante',
            'planes' => Plan::comerciales(),
            'organizaciones' => Organizacion::disponible() ? Organizacion::activas() : [],
        ]);
    }

    public static function listar(Router $router)
    {
        if (self::esClienteGestor()) {
            self::listarVisitantes($router);
            return;
        }
        redirigir_si_no_admin();
        $q = trim($_GET['q'] ?? '');
        $rol = in_array($_GET['rol'] ?? '', ['admin', 'cliente', 'visitante'], true) ? (string)$_GET['rol'] : '';
        $porPagina = 25;
        $pagina = max(1, (int)($_GET['pagina'] ?? 1));
        $r = Usuario::buscar($q, $porPagina, ($pagina - 1) * $porPagina, $rol !== '' ? $rol : null);
        $router->render('auth/listar', [
            'titulo' => 'Usuarios',
            'usuarios' => $r['usuarios'],
            'q' => $q,
            'rol' => $rol,
            'conteos' => Usuario::conteosPorRol(),
            'total' => $r['total'],
            'pagina' => $pagina,
            'paginas' => max(1, (int)ceil($r['total'] / $porPagina)),
            'organizaciones' => \Model\Organizacion::disponible() ? count(\Model\Organizacion::activas()) : 0,
        ]);
    }

    public static function editar(Router $router)
    {
        if (self::esClienteGestor()) {
            self::editarVisitante($router);
            return;
        }
        redirigir_si_no_admin();
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            header('Location: /usuarios');
            exit;
        }
        $usuario = Usuario::find($id);
        if (!$usuario) {
            header('Location: /usuarios');
            exit;
        }
        $alertas = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $logoActual = $usuario->logo;
            $orgActual = $usuario->organizacion_id;
            $usuario->sincronizar($_POST);
            $usuario->id = $id;
            // El select «Sin organización» manda '' y organizacion_id es INT: MySQL estricto lo rechaza
            $usuario->organizacion_id = filter_var($usuario->organizacion_id ?? null, FILTER_VALIDATE_INT) ?: null;
            $esVis = $usuario->rol === 'visitante';
            $usuario->nivel_acceso = $esVis && ($_POST['nivel_acceso'] ?? '') === 'editar' ? 'editar' : 'ver';
            $usuario->herramientas = $esVis ? Usuario::herramientasDePost($_POST['herr'] ?? []) : null;
            $usuario->herramientas_edicion = $esVis && $usuario->nivel_acceso === 'editar'
                ? Usuario::herramientasEdicionDePost($_POST['herr_edit'] ?? [], $usuario->herramientasPermitidas()) : null;
            $usuario->puede_archivos_ajenos = $esVis && $usuario->nivel_acceso === 'editar' && !empty($_POST['archivos_ajenos']) ? 1 : 0;
            $usuario->logo = guardar_imagen_subida('logo', 'logos') ?? $logoActual;

            if ($usuario->rol === 'cliente') {
                $rolOrg = (string)($_POST['rol_org'] ?? 'propietario') === 'gestor' ? 'gestor' : 'propietario';
                $usuario->rol_org = $rolOrg;
                $usuario->puede_crear_proyectos = 1;
                if ($rolOrg === 'gestor') {
                    $orgProp = $orgActual ? Organizacion::find((int)$orgActual) : null;
                    if ($orgProp && $orgProp->esPropietario((int)$id)) {
                        Usuario::setAlerta('error', 'El propietario de una organización no puede convertirse en gestor. Transfiere la propiedad primero.');
                        $usuario->organizacion_id = $orgActual;
                    } else {
                        $orgPost = filter_var($_POST['organizacion_id'] ?? null, FILTER_VALIDATE_INT);
                        $orgGestor = $orgPost ? Organizacion::find($orgPost) : null;
                        if (!$orgGestor || !$orgGestor->permiteGestores()) {
                            Usuario::setAlerta('error', 'Para asignar un gestor elige una organización con plan Pro o superior.');
                            $usuario->organizacion_id = $orgActual;
                        } else {
                            $usuario->organizacion_id = (int)$orgGestor->id;
                        }
                    }
                } else {
                    $usuario->organizacion_id = $orgActual ?: $usuario->organizacion_id;
                    // Una organización solo tiene un propietario: se cambia con «Transferir propiedad»
                    $orgNueva = $usuario->organizacion_id ? Organizacion::find((int)$usuario->organizacion_id) : null;
                    if ($orgNueva && $orgNueva->propietario_id && (int)$orgNueva->propietario_id !== (int)$id) {
                        Usuario::setAlerta('error', 'Esa organización ya tiene propietario. Usa «Transferir propiedad» en su ficha.');
                    }
                }
            } elseif ($usuario->rol === 'admin') {
                $usuario->rol_org = 'propietario';
                $usuario->puede_crear_proyectos = 1;
                $usuario->organizacion_id = $orgActual ?: $usuario->organizacion_id;
            } else {
                $usuario->rol_org = $usuario->nivel_acceso === 'editar' ? 'colaborador' : 'visitante';
                $usuario->puede_crear_proyectos = 0;
                $orgPostRaw = $_POST['organizacion_id'] ?? null;
                $orgPost = filter_var($orgPostRaw, FILTER_VALIDATE_INT);
                if ($orgPost && Organizacion::find($orgPost)) {
                    $usuario->organizacion_id = $orgPost;
                } elseif ($orgPostRaw === '') {
                    $usuario->organizacion_id = null;   // visitante externo (sin empresa)
                }
            }

            $usuario->validarLimiteProyectos();
            $usuario->validarLimitesEquipo();
            if (!in_array($usuario->rol, ['admin', 'cliente', 'visitante'], true)) {
                Usuario::setAlerta('error', 'Rol no válido');
            }
            // Evita que el admin se quite a sí mismo el acceso de administrador
            if ($id == $_SESSION['id'] && $usuario->rol !== 'admin') {
                Usuario::setAlerta('error', 'No puedes quitarte tu propio rol de administrador');
            }
            if (!empty($_POST['password'])) {
                if ($motivo = Usuario::passwordDebil((string)$_POST['password'])) {
                    Usuario::setAlerta('error', $motivo);
                } elseif ($_POST['password'] !== $_POST['password2']) {
                    Usuario::setAlerta('error', 'Los passwords no coinciden');
                } else {
                    $usuario->hashPassword();
                }
            } else {
                // Mantener password actual
                $usuarioDB = Usuario::find($id);
                $usuario->password = $usuarioDB->password;
            }
            unset($usuario->password2);
            $alertas = Usuario::getAlertas();
            if (empty($alertas)) {
                $resultado = $usuario->guardar();
                if ($resultado) {
                    // Organización: crear si el cliente no tenía (migración). El plan y el
                    // estado de una organización existente se editan en su ficha.
                    if ($usuario->rol === 'cliente' && $usuario->rol_org === 'propietario') {
                        $org = Organizacion::deUsuario((int)$id);
                        $orgFallida = false;
                        if (!$org) {
                            $org = Organizacion::crearPara($usuario, (string)($_POST['plan_id'] ?? Plan::POR_DEFECTO), $_POST);
                            if ($org) {
                                $usuario->organizacion_id = (int)$org->id;
                                $usuario->guardar();
                            } else {
                                $orgFallida = true;
                            }
                        }
                    }
                    // Admin no necesita asignaciones; para los demás se reemplazan con las marcadas
                    ProyectoAcceso::sincronizarUsuario((int)$id, $usuario->rol === 'admin' ? [] : ($_POST['proyectos'] ?? []));
                    header('Location: /usuarios?editado=1' . (!empty($orgFallida) ? '&organizacion=error' : ''));
                    exit;
                }
            }
        }

        $router->render('auth/editar', [
            'titulo' => 'Editar Usuario',
            'alertas' => $alertas,
            'usuario' => $usuario,
            'proyectos' => Proyecto::all('nombre ASC'),
            'asignados' => $_SERVER['REQUEST_METHOD'] === 'POST'
                ? array_map('intval', $_POST['proyectos'] ?? [])
                : ProyectoAcceso::proyectosDe((int)$id),
            'herramientasMarcadas' => $usuario->herramientasPermitidas(),
            'herramientasEdicionMarcadas' => $usuario->herramientasEdicionPermitidas(),
            'archivosAjenos' => (int)$usuario->puede_archivos_ajenos,
            'tipo' => ($usuario->nivel_acceso ?? 'ver') === 'editar' ? 'colaborador' : 'visitante',
            'planes' => Plan::comerciales(),
            'organizaciones' => Organizacion::disponible() ? Organizacion::activas() : [],
            'organizacion' => Organizacion::deUsuario((int)$id),
        ]);
    }

    public static function eliminar()
    {
        if (self::esClienteGestor()) {
            self::eliminarVisitante();
            return;
        }
        redirigir_si_no_admin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id && $id != $_SESSION['id']) {
                $usuario = Usuario::find($id);
                if ($usuario) {
                    $org = Organizacion::deUsuario((int)$id);
                    $usuario->eliminar();
                    if ($org && $org->esPropietario((int)$id)) $org->eliminar();
                }
            }
            header('Location: /usuarios');
            exit;
        }
    }

    /** El cliente cambia su propia contraseña desde Ajustes (pide la actual) */
    public static function cambiarPassword()
    {
        redirigir_si_no_auth();
        $obligatorio = !empty($_SESSION['debe_cambiar']);
        $proyecto = filter_var($_POST['proyecto'] ?? null, FILTER_VALIDATE_INT);
        $volver = $obligatorio ? '/cuenta/password?obligatorio=1' : ($proyecto ? '/ajustes?proyecto=' . $proyecto : '/dashboard');
        $fallo = function (string $m) use ($volver) {
            header('Location: ' . $volver . (str_contains($volver, '?') ? '&' : '?') . 'pw_error=' . urlencode($m) . (str_contains($volver, '/cuenta/password') ? '' : '#cuenta'));
            exit;
        };
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /dashboard');
            exit;
        }
        $usuario = Usuario::find((int)$_SESSION['id']);
        $actual = texto_param($_POST['password_actual'] ?? '');
        $nueva = texto_param($_POST['password_nueva'] ?? '');
        if (!$usuario || !$usuario->comprobarPassword($actual)) $fallo('La contraseña actual no es correcta');
        if ($motivo = Usuario::passwordDebil($nueva)) $fallo($motivo);
        if ($nueva !== texto_param($_POST['password_nueva2'] ?? '')) $fallo('Las contraseñas nuevas no coinciden');
        if ($nueva === $actual) $fallo('La nueva contraseña debe ser distinta a la actual');

        $usuario->password = $nueva;
        $usuario->hashPassword();
        unset($usuario->password2);
        if (!$usuario->guardar()) $fallo('No se pudo guardar la nueva contraseña. Intenta de nuevo.');
        Usuario::marcarPasswordCambiada((int)$usuario->id);
        $_SESSION['debe_cambiar'] = false;
        session_regenerate_id(true);
        // Cambiar la contraseña cierra las demás sesiones; la actual sigue viva.
        \Classes\Sesiones::asegurarWeb();
        \Classes\Sesiones::revocarTodas((int)$usuario->id, \Classes\Sesiones::tokenActual());
        header('Location: ' . ($obligatorio ? '/dashboard' : $volver . (str_contains($volver, '?') ? '&' : '?') . 'pw=ok#cuenta'));
        exit;
    }

    /** Formulario de contraseña (también el paso obligatorio de la contraseña inicial) */
    public static function cambiarPasswordForm(Router $router)
    {
        redirigir_si_no_auth();
        $router->render('auth/password', [
            'titulo' => 'Cambiar contraseña',
            'authLayout' => true,
            'obligatorio' => !empty($_SESSION['debe_cambiar']),
        ]);
    }

    // ==================== VISITANTES DE UN CLIENTE ====================
    // El rol cliente puede crear hasta Usuario::MAX_VISITANTES_CLIENTE usuarios con rol visitante, solo para
    // sus propios proyectos. Nunca se leen rol, límites, logo ni creado_por del formulario: se fijan aquí.

    private static function esClienteGestor(): bool
    {
        return is_auth() && !is_admin() && ($_SESSION['rol'] ?? '') === 'cliente';
    }

    /** ids de los proyectos que el cliente en sesión puede gestionar: los que creó + los que el admin le asignó */
    private static function proyectosGestionables(): array
    {
        return array_map(fn($p) => (int)$p->id, Proyecto::gestionablesDe((int)$_SESSION['id']));
    }

    /** Proyectos gestionables como objetos, para las listas de «Mi equipo» */
    private static function proyectosDeGestion(): array
    {
        return Proyecto::gestionablesDe((int)$_SESSION['id']);
    }

    /** Visitante creado por el cliente en sesión, o null (también si es de otro cliente o de otro rol) */
    private static function visitantePropio($id): ?Usuario
    {
        $u = $id ? Usuario::find((int)$id) : null;
        return ($u && $u->rol === 'visitante' && (int)$u->creado_por === (int)$_SESSION['id']) ? $u : null;
    }

    private static function listarVisitantes(Router $router)
    {
        if (!puede_administrar_equipo()) {
            header('Location: /dashboard');
            exit;
        }
        $yo = Usuario::find((int)$_SESSION['id']);
        $visitantes = Usuario::equipoDe((int)$_SESSION['id'], 'visitante');
        $colaboradores = Usuario::equipoDe((int)$_SESSION['id'], 'colaborador');
        $limV = $yo ? $yo->limiteEquipo('visitante') : Usuario::MAX_VISITANTES_CLIENTE;
        $limC = $yo ? $yo->limiteEquipo('colaborador') : Usuario::MAX_COLABORADORES_CLIENTE;
        $router->render('auth/visitantes', [
            'titulo' => 'Mi equipo',
            'visitantes' => $visitantes,
            'colaboradores' => $colaboradores,
            'limiteVisitantes' => $limV,
            'limiteColaboradores' => $limC,
            'ilimitadoVisitantes' => $limV === null,
            'ilimitadoColaboradores' => $limC === null,
        ]);
    }

    /** Normaliza el tipo de cuenta que puede crear el cliente: 'visitante' (solo lectura) o 'colaborador' */
    private static function tipoEquipo($valor): string
    {
        return ($valor === 'colaborador') ? 'colaborador' : 'visitante';
    }

    private static function crearVisitante(Router $router)
    {
        if (!puede_administrar_equipo()) {
            header('Location: /dashboard');
            exit;
        }
        $yo = (int)$_SESSION['id'];
        $cuenta = Usuario::find($yo);
        $tipo = self::tipoEquipo($_POST['tipo'] ?? ($_GET['tipo'] ?? 'visitante'));
        $usar = Usuario::equipoDe($yo, $tipo);
        $limite = $cuenta ? $cuenta->limiteEquipo($tipo) : ($tipo === 'colaborador' ? Usuario::MAX_COLABORADORES_CLIENTE : Usuario::MAX_VISITANTES_CLIENTE);
        $ilimitado = $limite === null;
        $lleno = !$ilimitado && count($usar) >= $limite;
        $usuario = new Usuario(['nivel_acceso' => $tipo === 'colaborador' ? 'editar' : 'ver']);
        if ($lleno) Usuario::setAlerta('error', 'Ya tienes el máximo de ' . $limite . ' ' . ($tipo === 'colaborador' ? 'colaboradores' : 'visitantes') . '. Elimina uno para crear otro.');

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$lleno) {
            $visibles = Usuario::herramientasDePost($_POST['herr'] ?? []);
            $usuario = new Usuario([
                'nombre' => trim($_POST['nombre'] ?? ''), 'email' => trim($_POST['email'] ?? ''),
                'password' => $_POST['password'] ?? '', 'password2' => $_POST['password2'] ?? '',
                'rol' => 'visitante', 'creado_por' => $yo, 'confirmado' => 1,
                'nivel_acceso' => $tipo === 'colaborador' ? 'editar' : 'ver',
                'herramientas' => $visibles,
                'herramientas_edicion' => null,
                'puede_archivos_ajenos' => $tipo === 'colaborador' && !empty($_POST['archivos_ajenos']) ? 1 : 0,
                'organizacion_id' => $cuenta->organizacion_id ?? null,
                'rol_org' => $tipo === 'colaborador' ? 'colaborador' : 'visitante',
                'puede_crear_proyectos' => 0,
            ]);
            // La lista de edición nunca puede incluir herramientas que no ve
            $usuario->herramientas_edicion = $tipo === 'colaborador'
                ? Usuario::herramientasEdicionDePost($_POST['herr_edit'] ?? [], $usuario->herramientasPermitidas()) : null;
            $usuario->validarNuevaCuenta();
            if (!Usuario::getAlertas() && Usuario::where('email', $usuario->email)) Usuario::setAlerta('error', 'El email ya está registrado');
            if (!Usuario::getAlertas()) {
                $usuario->hashPassword();
                unset($usuario->password2);
                $usuario->crearToken();
                $r = $usuario->guardar();
                if ($r['resultado']) {
                    Usuario::marcarPasswordTemporal((int)$r['id']);
                    ProyectoAcceso::sincronizarUsuarioEn((int)$r['id'], $_POST['proyectos'] ?? [], self::proyectosGestionables());
                    header('Location: /usuarios?creado=1');
                    exit;
                }
            }
        }
        $router->render('auth/visitante-form', [
            'titulo' => $tipo === 'colaborador' ? 'Nuevo colaborador' : 'Nuevo visitante',
            'alertas' => Usuario::getAlertas(), 'usuario' => $usuario, 'lleno' => $lleno, 'tipo' => $tipo,
            'limite' => $limite, 'usados' => count($usar), 'ilimitado' => $ilimitado,
            'proyectos' => self::proyectosDeGestion(),
            'asignados' => array_map('intval', $_POST['proyectos'] ?? []),
            'herramientasMarcadas' => $usuario->herramientasPermitidas(),
            'herramientasEdicionMarcadas' => $usuario->herramientasEdicionPermitidas(),
            'archivosAjenos' => (int)$usuario->puede_archivos_ajenos,
        ]);
    }

    private static function editarVisitante(Router $router)
    {
        if (!puede_administrar_equipo()) {
            header('Location: /dashboard');
            exit;
        }
        $usuario = self::visitantePropio(filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT));
        if (!$usuario) {
            header('Location: /usuarios');
            exit;
        }
        $yo = (int)$_SESSION['id'];
        $cuenta = Usuario::find($yo);
        $tipo = self::tipoEquipo($_POST['tipo'] ?? ($usuario->esColaborador() ? 'colaborador' : 'visitante'));
        $limite = $cuenta ? $cuenta->limiteEquipo($tipo) : Usuario::MAX_VISITANTES_CLIENTE;
        $ilimitado = $limite === null;
        $usar = Usuario::equipoDe($yo, $tipo);
        // Cambiar de visitante a colaborador (o al revés) consume del tope del tipo nuevo
        $cambiaTipo = ($tipo === 'colaborador') !== $usuario->esColaborador();
        $lleno = !$ilimitado && $cambiaTipo && count($usar) >= $limite;

        $gestionables = self::proyectosGestionables();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($lleno) {
                Usuario::setAlerta('error', 'Ya tienes el máximo de ' . $limite . ' ' . ($tipo === 'colaborador' ? 'colaboradores' : 'visitantes') . '.');
            } else {
                $usuario->nombre = trim($_POST['nombre'] ?? '');
                $usuario->email = trim($_POST['email'] ?? '');
                $usuario->nivel_acceso = $tipo === 'colaborador' ? 'editar' : 'ver';
                $usuario->rol_org = $tipo === 'colaborador' ? 'colaborador' : 'visitante';
                $usuario->herramientas = Usuario::herramientasDePost($_POST['herr'] ?? []);
                $usuario->herramientas_edicion = $tipo === 'colaborador'
                    ? Usuario::herramientasEdicionDePost($_POST['herr_edit'] ?? [], $usuario->herramientasPermitidas()) : null;
                $usuario->puede_archivos_ajenos = $tipo === 'colaborador' && !empty($_POST['archivos_ajenos']) ? 1 : 0;
                if (!$usuario->nombre) Usuario::setAlerta('error', 'El nombre es obligatorio');
                if (!filter_var($usuario->email, FILTER_VALIDATE_EMAIL)) Usuario::setAlerta('error', 'Email no válido');
                $otro = Usuario::where('email', $usuario->email);
                if ($otro && (int)$otro->id !== (int)$usuario->id) Usuario::setAlerta('error', 'El email ya está registrado');
                if (!empty($_POST['password'])) {
                    if ($motivo = Usuario::passwordDebil((string)$_POST['password'])) Usuario::setAlerta('error', $motivo);
                    elseif ($_POST['password'] !== ($_POST['password2'] ?? '')) Usuario::setAlerta('error', 'Los passwords no coinciden');
                    else {
                        $usuario->password = $_POST['password'];
                        $usuario->hashPassword();
                    }
                }
                unset($usuario->password2);
                if (!Usuario::getAlertas() && $usuario->guardar()) {
                    ProyectoAcceso::sincronizarUsuarioEn((int)$usuario->id, $_POST['proyectos'] ?? [], $gestionables);
                    header('Location: /usuarios?editado=1');
                    exit;
                }
            }
        }
        $router->render('auth/visitante-form', [
            'titulo' => 'Editar ' . ($usuario->esColaborador() ? 'colaborador' : 'visitante'),
            'alertas' => Usuario::getAlertas(), 'usuario' => $usuario, 'lleno' => false,
            'tipo' => $tipo,
            'limite' => $limite, 'usados' => count($usar), 'ilimitado' => $ilimitado,
            'proyectos' => self::proyectosDeGestion(),
            'asignados' => $_SERVER['REQUEST_METHOD'] === 'POST' ? array_map('intval', $_POST['proyectos'] ?? [])
                : array_values(array_intersect(ProyectoAcceso::proyectosDe((int)$usuario->id), $gestionables)),
            'herramientasMarcadas' => $usuario->herramientasPermitidas(),
            'herramientasEdicionMarcadas' => $usuario->herramientasEdicionPermitidas(),
            'archivosAjenos' => (int)$usuario->puede_archivos_ajenos,
        ]);
    }

    private static function eliminarVisitante()
    {
        if (!puede_administrar_equipo()) {
            header('Location: /dashboard');
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($u = self::visitantePropio(filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT)))) {
            $u->eliminar();
        }
        header('Location: /usuarios');
        exit;
    }
}
