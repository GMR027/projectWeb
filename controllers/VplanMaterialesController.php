<?php

namespace Controllers;

use Classes\MaterialesLamina;
use Classes\MaterialesMedidas;
use Model\Proyecto;
use Model\VplanLamina;
use Model\VplanPaquete;
use Model\VplanTabla;

/** API de la tabla de instalación de materiales de una lámina de Vplan */
class VplanMaterialesController
{
    private static function lamina(Proyecto $proyecto): ?VplanLamina
    {
        $l = VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT));
        return $l && (int)$l->proyecto_id === (int)$proyecto->id ? $l : null;
    }

    private static function salida(Proyecto $proyecto, VplanLamina $l): void
    {
        $d = MaterialesLamina::datos($proyecto, $l);
        json_respuesta(['success' => true] + $d);
    }

    public static function crear()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::lamina($proyecto);
        if (!$l) json_respuesta(['success' => false, 'error' => 'Lámina no encontrada'], 404);
        try {
            MaterialesLamina::crear($proyecto, $l, (int)($_SESSION['id'] ?? 0) ?: null);
        } catch (\Throwable $e) {
            error_log('Materiales Vplan (crear): ' . $e->getMessage());
            json_respuesta(['success' => false, 'error' => 'No se pudo crear la tabla de materiales'], 500);
        }
        self::salida($proyecto, VplanLamina::find((int)$l->id));
    }

    public static function sincronizar()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::lamina($proyecto);
        if (!$l) json_respuesta(['success' => false, 'error' => 'Lámina no encontrada'], 404);
        try {
            MaterialesLamina::sincronizar($proyecto, $l, !empty($_POST['refrescar']));
        } catch (\Throwable $e) {
            error_log('Materiales Vplan (sincronizar): ' . $e->getMessage());
            json_respuesta(['success' => false, 'error' => 'No se pudo actualizar la tabla de materiales'], 500);
        }
        self::salida($proyecto, VplanLamina::find((int)$l->id));
    }

    public static function datos()
    {
        $proyecto = proyecto_de_peticion(false);
        $l = self::lamina($proyecto);
        if (!$l) json_respuesta(['success' => false, 'error' => 'Lámina no encontrada'], 404);
        self::salida($proyecto, $l);
    }

    /** Imágenes del catálogo de materiales de las actividades asignadas */
    public static function imagenes()
    {
        $proyecto = proyecto_de_peticion(false);
        $l = self::lamina($proyecto);
        if (!$l) json_respuesta(['success' => false, 'error' => 'Lámina no encontrada'], 404);
        $ids = $_POST['actividades'] ?? [];
        if (is_string($ids)) $ids = preg_split('/\D+/', $ids, -1, PREG_SPLIT_NO_EMPTY);
        $subIds = $_POST['subactividades'] ?? [];
        if (is_string($subIds)) $subIds = preg_split('/\D+/', $subIds, -1, PREG_SPLIT_NO_EMPTY);
        json_respuesta([
            'success' => true,
            'imagenes' => MaterialesLamina::imagenes($proyecto, (array)$ids),
            'imagenes_sub' => MaterialesLamina::imagenesSubactividades($proyecto, (array)$subIds),
        ]);
    }

    public static function desvincular()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::lamina($proyecto);
        if (!$l) json_respuesta(['success' => false, 'error' => 'Lámina no encontrada'], 404);
        $l->materiales_tabla_id = null;
        $l->guardar();
        self::salida($proyecto, VplanLamina::find((int)$l->id));
    }

    /** Vuelve a enlazar una tabla de materiales ya creada (por ejemplo, tras quitar su bloque) */
    public static function vincular()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::lamina($proyecto);
        $t = VplanTabla::find(filter_var($_POST['tabla'] ?? null, FILTER_VALIDATE_INT));
        if (!$l || !$t || (int)$t->proyecto_id !== (int)$proyecto->id || !$t->esMateriales()) {
            json_respuesta(['success' => false, 'error' => 'Tabla no válida'], 422);
        }
        $l->materiales_tabla_id = (int)$t->id;
        $l->guardar();
        $l->agregarTabla((int)$t->id);
        self::salida($proyecto, VplanLamina::find((int)$l->id));
    }

    /** POST /api/vplan/materiales/config — qué muestra la tabla en la lámina: número M-01, longitud y área, columnas ocultas */
    public static function configurar()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::lamina($proyecto);
        $t = VplanTabla::find(filter_var($_POST['tabla'] ?? null, FILTER_VALIDATE_INT));
        if (!$l || !$t || !$t->esMateriales() || !array_filter($l->tablas(), fn($x) => (int)$x->id === (int)$t->id)) json_respuesta(['success' => false, 'error' => 'Tabla no válida'], 422);
        $c = MaterialesMedidas::config(json_encode(['numerar' => !empty($_POST['numerar']), 'medidas' => !empty($_POST['medidas']), 'ocultas' => array_values((array)($_POST['ocultas'] ?? []))], JSON_UNESCAPED_UNICODE));
        $ver = array_diff(array_map('mb_strtolower', $t->columnasOtro()), array_map('mb_strtolower', $c['ocultas']));
        if (!$ver) json_respuesta(['success' => false, 'error' => 'Deja al menos una columna visible'], 422);
        $t->punch_config = json_encode($c, JSON_UNESCAPED_UNICODE);
        $t->guardar();
        json_respuesta(['success' => true, 'config' => $c]);
    }

    /** GET /vplan/materiales?proyecto=&id= — todo lo que ubican los planos de un Vplan; con formato=xlsx|ods se descarga */
    public static function consolidado(\MVC\Router $router)
    {
        $proyecto = proyecto_de_peticion();
        $q = VplanPaquete::find(filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT));
        if (!$q || (int)$q->proyecto_id !== (int)$proyecto->id) {
            header('Location: /vplan?proyecto=' . (int)$proyecto->id);
            exit;
        }
        $d = MaterialesMedidas::consolidado($proyecto, $q, !puede_gestionar_proyecto($proyecto));
        $formato = texto_param($_GET['formato'] ?? '');
        if (in_array($formato, ['xlsx', 'ods'], true)) {
            if (!puede_descargar()) {
                header('Location: /vplan/materiales?proyecto=' . (int)$proyecto->id . '&id=' . (int)$q->id);
                exit;
            }
            @set_time_limit(180);
            $ruta = (new \Classes\Exportadores\VplanMaterialesExporter($proyecto))->setDatos($d, (string)$q->nombre, $formato)->generar('Materiales-en-planos');
            $datos = (string)file_get_contents($ruta);
            @unlink($ruta);
            enviar_descarga($datos, $formato === 'ods' ? 'application/vnd.oasis.opendocument.spreadsheet' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', basename($ruta));
            exit;
        }
        $router->render('vplan/materiales', ['titulo' => 'Materiales en los planos - ' . $q->nombre, 'proyecto' => $proyecto, 'paquete' => $q] + $d);
    }
}
