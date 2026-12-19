<?php

namespace Controllers;

use MVC\Router;
use Model\Proyecto;
use Classes\DependenciasMateriales;

/** Dependencias de materiales: pantalla, relaciones, reprogramación y sugerencias (API JSON) */
class MaterialDependenciasController
{
    public static function index(Router $router)
    {
        $proyecto = proyecto_de_peticion();
        $router->render('materiales/dependencias', [
            'titulo' => 'Dependencias de materiales - ' . $proyecto->nombre,
            'proyecto' => $proyecto,
            'datos' => DependenciasMateriales::datos($proyecto),
            'puedeEditar' => puede_gestionar_proyecto($proyecto),
        ]);
    }

    /** Exporta el mapa y detalle de dependencias a PDF (respeta filtros del tablero y cadena aislada). */
    public static function exportar()
    {
        $proyecto = proyecto_de_peticion();
        if ((!puede_descargar() && !is_admin()) || es_demo()) {
            http_response_code(403);
            exit;
        }
        $q = texto_param($_GET['q'] ?? '');
        $esp = texto_param($_GET['esp'] ?? '');
        $estado = texto_param($_GET['estado'] ?? '');
        if (!in_array($estado, ['bloqueado', 'listo', 'justo', 'sinrequisitos'], true)) $estado = '';
        $ocultar = texto_param($_GET['ocultar'] ?? '');
        if (!in_array($ocultar, ['nada', 'foco', 'dependientes', 'solo_deps'], true)) $ocultar = 'nada';
        $focoModo = texto_param($_GET['foco_modo'] ?? '');
        if (!in_array($focoModo, ['vecindario', 'ruta', 'antes', 'despues', 'cadena'], true)) $focoModo = 'vecindario';
        $vistaMapa = is_string($_GET['vista_mapa'] ?? null) ? preg_replace('/[^A-Za-z0-9_\-]/', '', $_GET['vista_mapa']) : '';
        $filtros = [
            'q' => $q,
            'especialidad' => $esp,
            'estado' => $estado,
            'solo' => !empty($_GET['solo']),
            'aislar_material' => max(0, (int)($_GET['aislar_material'] ?? 0)),
            'enfocar_material' => max(0, (int)($_GET['enfocar_material'] ?? 0)),
            'ocultar' => $ocultar,
            'foco_modo' => $focoModo,
            'vista_mapa' => substr((string)$vistaMapa, 0, 30000),
        ];
        if (isset($_GET['nom_pre_tipo'])) nomenclatura_desde_post($_GET);
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');
        try {
            $exporter = (new \Classes\Exportadores\DependenciasMaterialesPdfExporter($proyecto))->setFiltros($filtros);
            $ruta = $exporter->generar('Dependencias-materiales');
            $datos = (string)file_get_contents($ruta);
            $nombre = basename($ruta);
            @unlink($ruta);
            enviar_descarga($datos, 'application/pdf', $nombre);
        } catch (\Throwable $e) {
            header('Location: /materiales/dependencias?proyecto=' . (int)$proyecto->id . '&error=' . urlencode($e->getMessage()));
            exit;
        }
    }

    /** Guarda o quita el título personalizado de una cadena (misma clave por material). */
    public static function titulo()
    {
        $p = proyecto_api('gestionar');
        $clave = texto_param($_POST['clave'] ?? '');
        $titulo = texto_param($_POST['titulo'] ?? '');
        [$ok, $msg] = DependenciasMateriales::guardarTituloCadena((int)$p->id, $clave, $titulo);
        if (!$ok) json_respuesta(['success' => false, 'error' => $msg], 422);
        json_respuesta(['success' => true, 'datos' => DependenciasMateriales::datos($p)]);
    }

    public static function datos()
    {
        $p = proyecto_api('ver');
        json_respuesta(['success' => true, 'datos' => DependenciasMateriales::datos($p)]);
    }

    public static function guardar()
    {
        $p = proyecto_api('gestionar');
        [$ok, $msg] = DependenciasMateriales::guardar(
            (int)$p->id,
            (int)($_POST['pred'] ?? 0),
            (int)($_POST['suc'] ?? 0),
            (string)($_POST['requisito'] ?? 'entrega'),
            (int)($_POST['retraso'] ?? 0),
            texto_param($_POST['nota'] ?? '')
        );
        if (!$ok) json_respuesta(['success' => false, 'error' => $msg], 422);
        json_respuesta(['success' => true, 'datos' => DependenciasMateriales::datos($p)]);
    }

    /** Guarda varios prerrequisitos para un mismo material en una sola petición */
    public static function guardarVarios()
    {
        $p = proyecto_api('gestionar');
        $suc = (int)($_POST['suc'] ?? 0);
        $items = json_decode((string)($_POST['items'] ?? '[]'), true);
        if (!is_array($items) || !$items) json_respuesta(['success' => false, 'error' => 'No hay materiales seleccionados'], 422);
        $errores = [];
        $n = 0;
        foreach ($items as $x) {
            [$ok, $msg] = DependenciasMateriales::guardar(
                (int)$p->id, (int)($x['pred'] ?? 0), $suc,
                (string)($x['requisito'] ?? 'entrega'), (int)($x['retraso'] ?? 0), (string)($x['nota'] ?? '')
            );
            if ($ok) $n++; else $errores[] = $msg;
        }
        json_respuesta(['success' => true, 'guardadas' => $n, 'errores' => array_values(array_unique($errores)), 'datos' => DependenciasMateriales::datos($p)]);
    }

    public static function eliminar()
    {
        $p = proyecto_api('gestionar');
        DependenciasMateriales::eliminar((int)$p->id, (int)($_POST['id'] ?? 0));
        json_respuesta(['success' => true, 'datos' => DependenciasMateriales::datos($p)]);
    }

    public static function modo()
    {
        $p = proyecto_api('gestionar');
        if (!DependenciasMateriales::cambiarModo($p, texto_param($_POST['modo'] ?? ''))) {
            json_respuesta(['success' => false, 'error' => 'Modo no válido'], 422);
        }
        json_respuesta(['success' => true, 'datos' => DependenciasMateriales::datos($p)]);
    }

    public static function previa()
    {
        $p = proyecto_api('gestionar');
        json_respuesta(['success' => true] + DependenciasMateriales::previa($p));
    }

    public static function aplicar()
    {
        $p = proyecto_api('gestionar');
        if (($p->modo_dependencias_materiales ?? 'apagado') !== 'automatico') {
            json_respuesta(['success' => false, 'error' => 'Solo se reprograma en modo automático'], 422);
        }
        $n = DependenciasMateriales::aplicar($p);
        json_respuesta(['success' => true, 'movidas' => $n, 'datos' => DependenciasMateriales::datos($p)]);
    }

    public static function deshacer()
    {
        $p = proyecto_api('gestionar');
        exigir_eliminar_contenido($p);
        $n = DependenciasMateriales::deshacer($p);
        json_respuesta(['success' => $n > 0, 'restauradas' => $n, 'error' => $n ? null : 'No hay nada que deshacer', 'datos' => DependenciasMateriales::datos($p)]);
    }

    public static function sugerencias()
    {
        $p = proyecto_api('ver');
        json_respuesta(['success' => true, 'sugerencias' => DependenciasMateriales::sugerencias($p)]);
    }

    public static function aplicarSugerencias()
    {
        $p = proyecto_api('gestionar');
        $rel = json_decode((string)($_POST['relaciones'] ?? '[]'), true);
        $act = json_decode((string)($_POST['actividades'] ?? '[]'), true);
        if (!is_array($rel) || !is_array($act)) json_respuesta(['success' => false, 'error' => 'Datos no válidos'], 422);
        $r = DependenciasMateriales::aplicarSugerencias($p, $rel, $act);
        json_respuesta(['success' => true] + $r + ['datos' => DependenciasMateriales::datos($p)]);
    }
}
