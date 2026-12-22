<?php

namespace Controllers;

use Classes\LandingContenido;
use MVC\Router;
use Model\Proyecto;
use Model\Usuario;

class LandingController
{
    /** Visitantes sin sesión: página de presentación. Con sesión: el inicio de siempre. */
    public static function index(Router $router)
    {
        if (is_auth()) {
            DashboardController::index($router);
            return;
        }
        self::render($router);
    }

    /** Página de presentación también para quien ya tiene sesión (útil para el admin) */
    public static function inicio(Router $router)
    {
        self::render($router);
    }

    /** Términos y condiciones de uso (página pública) */
    public static function terminos(Router $router)
    {
        $router->render('landing/terminos', [
            'titulo' => 'Términos y condiciones',
            'landingLayout' => true,
            'actualizado' => '14 de octubre de 2026',
            'descripcion' => 'Términos y condiciones de uso de ProjectWeb, servicio de administración de obra y plataforma de programas de obra.',
            'ogImage' => '/build/img/landing/og-obra.jpg',
        ]);
    }

    /** La página de servicios se integró en la landing: /servicios redirige a la oferta. */
    public static function servicios()
    {
        header('Location: /#servicio', true, 301);
        exit;
    }

    private static function render(Router $router): void
    {
        $router->render('landing/index', [
            'titulo' => 'Plataforma de control de obra en México',
            'descripcion' => 'Programa, planos, materiales y reportes de campo conectados en una sola plataforma. Úsala con tu gente o deja que llevemos el control de tu obra a distancia. Conoce el demo.',
            'ogImage' => '/build/img/landing/og-obra.jpg',
            'landingLayout' => true,
            'demoDisponible' => (bool)self::proyectoDemo(),
            'contacto' => LandingContenido::contacto(),
            'whatsapp' => LandingContenido::whatsappFormateado(),
            'whatsappUrl' => LandingContenido::whatsappEnlace(),
        ]);
    }

    private static function proyectoDemo(): ?Proyecto
    {
        return Proyecto::where('codigo', 'DEMO') ?: null;
    }

    /** Entra como el usuario demo (rol visitante: solo puede ver) y abre el proyecto de ejemplo */
    public static function demo()
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        if (is_auth() && !es_demo()) {
            header('Location: /dashboard');
            exit;
        }
        $proyecto = self::proyectoDemo();
        $usuario = Usuario::where('email', DEMO_EMAIL);
        if (!$proyecto || !$usuario || $usuario->rol !== 'visitante') {
            header('Location: /');
            exit;
        }
        session_regenerate_id(true);
        $_SESSION = [];
        $_SESSION['id'] = $usuario->id;
        $_SESSION['nombre'] = $usuario->nombre;
        $_SESSION['email'] = $usuario->email;
        $_SESSION['rol'] = $usuario->rol;
        $_SESSION['_demo_inicio'] = time();
        $_SESSION['_demo_visto'] = time();
        header('Location: /programa?proyecto=' . $proyecto->id);
        exit;
    }
}
