<?php

namespace Controllers;

use MVC\Router;
use Model\Proyecto;
use Model\Usuario;
use Classes\ApkAndroid;
use Classes\InicioUsuario;
use Classes\NotificacionesProyecto;
use Classes\Novedades;

class DashboardController
{
    public static function index(Router $router)
    {
        redirigir_si_no_auth();
        $usuario = usuario_actual();

        // Admin ve todos; cliente sus proyectos + asignados; visitante solo los asignados
        $proyectos = Proyecto::visiblesPara($usuario);

        // Inicio personalizado por usuario (Fase 4.5): bloques activos y en su orden
        $inicio = InicioUsuario::de((int)$usuario['id']);
        $activos = array_column(array_filter($inicio['bloques'], fn($b) => $b['on']), 'k');
        if (es_demo()) $activos = array_values(array_diff($activos, ['novedades']));   // el demo no ve novedades internas

        // Proyecto de referencia del lanzador de herramientas: la obra activa más reciente.
        $proyectoInicio = null;
        foreach ($proyectos as $p) {
            if (method_exists($p, 'estaArchivado') && $p->estaArchivado()) continue;
            $proyectoInicio = $p;
            break;
        }
        $proyectoInicio ??= $proyectos[0] ?? null;

        // Proyectos en ejecución hoy (sin consultas: se usan las fechas que ya trae la lista).
        $hoy = date('Y-m-d');
        $proyectosActivos = count(array_filter($proyectos, function ($p) use ($hoy) {
            if (method_exists($p, 'estaArchivado') && $p->estaArchivado()) return false;
            if (!empty($p->fecha_inicio) && $p->fecha_inicio > $hoy) return false;
            if (!empty($p->fecha_fin) && $p->fecha_fin < $hoy) return false;
            return true;
        }));

        $apkAndroid = ApkAndroid::ultima();
        $uid = (int)$usuario['id'];
        $notifSilenciados = NotificacionesProyecto::silenciados($uid);
        $notifDisponible = NotificacionesProyecto::disponible() && !es_demo();
        $alertasPorProyecto = [];
        if ($notifDisponible) {
            try {
                $alertas = \Classes\Portafolio::alertasRecientes($usuario, 200, $notifSilenciados);
                foreach ($alertas as $al) {
                    $apid = (int)($al['proyecto_id'] ?? 0);
                    if ($apid > 0) $alertasPorProyecto[$apid][] = $al;
                }
            } catch (\Throwable $e) {
                $alertasPorProyecto = [];
            }
        }
        $router->render('dashboard/index', [
            'titulo' => 'Inicio',
            'proyectos' => $proyectos,
            'usuario' => $usuario,
            'totalProyectos' => count($proyectos),
            'proyectosActivos' => $proyectosActivos,
            'proyectoInicio' => $proyectoInicio,
            'apk_android' => $apkAndroid,
            'mostrar_banner_android' => $apkAndroid && puede_descargar() && Usuario::bannerAndroidVisible($uid),
            'inicio' => $inicio,
            'activos' => $activos,
            'datos' => InicioUsuario::datos($proyectos, $activos, $notifSilenciados),
            'notifSilenciados' => $notifSilenciados,
            'notifDisponible' => $notifDisponible,
            'alertasPorProyecto' => $alertasPorProyecto,
            'novedades' => in_array('novedades', $activos, true) && !es_demo() ? array_slice(Novedades::para($usuario['rol'], $uid), 0, 4) : [],
            'personalizando' => isset($_GET['personalizar']),
        ]);
    }

    /** Enciende o apaga las notificaciones web de un proyecto para el usuario actual */
    public static function notificacionesProyecto()
    {
        if (!is_auth()) json_respuesta(['success' => false, 'error' => 'Tu sesión venció. Vuelve a iniciar sesión.'], 401);
        if (es_demo()) json_respuesta(['success' => false, 'error' => 'La cuenta demo es de solo lectura.'], 403);
        $pid = (int)filter_var($_POST['proyecto_id'] ?? 0, FILTER_VALIDATE_INT);
        $proyecto = $pid > 0 ? Proyecto::find($pid) : null;
        if (!$proyecto || !puede_ver_proyecto($proyecto)) {
            json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        }
        if (!NotificacionesProyecto::disponible()) {
            json_respuesta(['success' => false, 'error' => 'Falta aplicar la migración de notificaciones por proyecto.'], 409);
        }
        $activo = (string)($_POST['activo'] ?? '0') === '1';
        if (!NotificacionesProyecto::establecer((int)($_SESSION['id'] ?? 0), $pid, $activo)) {
            json_respuesta(['success' => false, 'error' => 'No se pudieron guardar las notificaciones del proyecto.'], 500);
        }
        json_respuesta(['success' => true, 'proyecto_id' => $pid, 'activo' => $activo]);
    }

    public static function ocultarBannerAndroid()
    {
        redirigir_si_no_auth();
        Usuario::ocultarBannerAndroid((int)($_SESSION['id'] ?? 0));
        header('Location: /dashboard');
        exit;
    }

    public static function guardarInicio()
    {
        redirigir_si_no_auth();
        $bloques = [];
        foreach ((array)($_POST['bloques'] ?? []) as $b) {
            if (is_array($b) && !empty($b['k'])) {
                $bloques[] = ['k' => (string)$b['k'], 'on' => !empty($b['on']), 'ancho' => (int)($b['ancho'] ?? 12)];
            }
        }
        if (isset($_POST['restablecer'])) InicioUsuario::restablecer((int)$_SESSION['id']);
        else InicioUsuario::guardar((int)$_SESSION['id'], $bloques, (int)($_POST['proyectos_n'] ?? 6));
        header('Location: /dashboard');
        exit;
    }
}
