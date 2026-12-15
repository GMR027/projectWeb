<?php

namespace Controllers;

use Classes\LandingContenido;
use Classes\OfertaServicios;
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
            'ogImage' => '/build/img/landing/hero.jpg',
        ]);
    }

    /** La página de servicios se integró en la landing: /servicios redirige a los niveles. */
    public static function servicios()
    {
        header('Location: /#niveles', true, 301);
        exit;
    }

    private static function render(Router $router): void
    {
        $router->render('landing/index', [
            'titulo' => 'Administración de obra en México',
            'descripcion' => 'Administramos tu programa de obra, Vplan, Lookahead, MSR y curvas de productividad. Niveles desde $10,000 MXN/mes + IVA (16%). Facturación incluida. Diagnóstico de obra acreditable al primer mes.',
            'ogImage' => '/build/img/landing/hero.jpg',
            'landingLayout' => true,
            'demoDisponible' => (bool)self::proyectoDemo(),
            'contacto' => LandingContenido::contacto(),
            'whatsapp' => LandingContenido::whatsappFormateado(),
            'whatsappNumero' => LandingContenido::whatsappNumero(),
            'whatsappUrl' => LandingContenido::whatsappEnlace(),
            'niveles' => OfertaServicios::niveles(),
            'modulos' => OfertaServicios::modulos(),
            'nucleo' => OfertaServicios::NUCLEO,
            'transversales' => OfertaServicios::TRANSVERSALES,
            'totalHerramientas' => LandingContenido::total(),
            'diagnostico' => OfertaServicios::diagnostico(),
            'obraExtra' => [
                'precio' => OfertaServicios::precioObraExtra(),
                'iva' => OfertaServicios::iva(OfertaServicios::precioObraExtra()),
                'total_con_iva' => OfertaServicios::totalConIva(OfertaServicios::precioObraExtra()),
            ],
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
