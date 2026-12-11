<?php

namespace MVC;

class Router
{
    public array $getRoutes = [];
    public array $postRoutes = [];

    public function get($url, $fn)
    {
        $this->getRoutes[$url] = $fn;
    }

    public function post($url, $fn)
    {
        $this->postRoutes[$url] = $fn;
    }

    public function comprobarRutas()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();   // algún include ya pudo iniciarla
        sesion_por_inactividad();                                      // cierra la sesión de la web tras 12 h sin uso
        $currentUrl = strtok($_SERVER['REQUEST_URI'], '?') ?: '/';
        // Normalizar: si el proyecto corre en subdirectorio, se limpia aquí
        $method = $_SERVER['REQUEST_METHOD'];

        if ($method === 'GET') {
            $fn = $this->getRoutes[$currentUrl] ?? null;
        } else {
            $fn = $this->postRoutes[$currentUrl] ?? null;
        }

        if ($fn) {
            call_user_func($fn, $this);
        } else {
            http_response_code(404);
            $this->render('templates/404', ['titulo' => 'Página no encontrada']);
        }
    }

    public function render($view, $__variables = [])
    {
        // Las variables de la vista no pueden sobrescribir las internas del renderizador
        // (antes un $datos con la clave «view» o «contenido» las pisaba). El parámetro se
        // llama $__variables y no $datos: con EXTR_SKIP una clave «datos» quedaba sin extraer
        // y las vistas de Dependencias, Inicio, Curvas o Directorio recibían el arreglo entero.
        $contenido = $this->renderParcial($view, $__variables);

        // El layout también usa el nombre de la vista (CSS por página y data-vista) y
        // variables de la vista (título, proyecto y el tipo de layout público/landing/auth).
        // Se extraen aquí, sin pisar las internas.
        $__vista = $view;
        unset($view);
        extract($__variables, EXTR_SKIP);

        $layout = __DIR__ . '/views/layout.php';
        if (es_modal()) {
            $layout = __DIR__ . '/views/layout-modal.php';   // formulario dentro de un modal (iframe)
        } elseif (isset($publicoLayout) && $publicoLayout) {
            $layout = __DIR__ . '/views/layout-publico.php';   // páginas de solo lectura con enlace (sin sesión)
        } elseif (isset($landingLayout) && $landingLayout) {
            $layout = __DIR__ . '/views/layout-landing.php';
        } elseif (isset($authLayout) && $authLayout) {
            $layout = __DIR__ . '/views/layout-auth.php';
        }
        ob_start();
        include $layout;
        echo csrf_inyectar(ob_get_clean());
    }

    /**
     * Renderiza una vista o parcial sin layout. Se usa para devolver fragmentos HTML
     * por AJAX (por ejemplo, la tabla y el Gantt del Programa) sin repetir la página.
     */
    public function renderParcial($view, $__variables = []): string
    {
        $__vista = $view;
        unset($view);
        extract($__variables, EXTR_SKIP);
        unset($__variables);

        ob_start();
        include __DIR__ . "/views/{$__vista}.php";
        return ob_get_clean();
    }
}
