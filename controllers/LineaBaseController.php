<?php

namespace Controllers;

use MVC\Router;
use Classes\LineasBase;
use Model\LineaBase;

/** Líneas base del programa: guardar la foto de hoy y compararla con el programa actual */
class LineaBaseController
{
    private static function lineaDe($proyecto): ?LineaBase
    {
        $fuente = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
        $l = LineaBase::find(filter_var($fuente['id'] ?? null, FILTER_VALIDATE_INT));
        return $l && (int)$l->proyecto_id === (int)$proyecto->id ? $l : null;
    }

    public static function index(Router $router)
    {
        $proyecto = proyecto_de_peticion();
        $router->render('lineas-base/index', [
            'titulo' => 'Líneas base - ' . $proyecto->nombre, 'proyecto' => $proyecto, 'lineas' => LineaBase::deProyecto((int)$proyecto->id),
            'puede' => puede_gestionar_proyecto($proyecto), 'mensaje' => $_SESSION['lineas_msg'] ?? null,
        ]);
        unset($_SESSION['lineas_msg']);
    }

    public static function capturar()
    {
        $proyecto = proyecto_de_peticion(true);
        $nombre = trim($_POST['nombre'] ?? '');
        if ($nombre === '') $nombre = (LineaBase::deProyecto((int)$proyecto->id) ? 'Línea base ' : 'Programa inicial ') . date('d/m/Y');
        $activa = !empty($_POST['activa']);
        $id = LineasBase::capturar($proyecto, $nombre, trim($_POST['notas'] ?? ''), $activa);
        $_SESSION['lineas_msg'] = ['ok' => true, 'texto' => 'Línea base guardada: ' . $nombre . ($activa ? ' (activa)' : '')];
        header('Location: /lineas-base?proyecto=' . $proyecto->id . '&nueva=' . $id);
        exit;
    }

    public static function activar()
    {
        $proyecto = proyecto_de_peticion(true);
        $id = (int)($_POST['id'] ?? 0);
        $ok = $id > 0 && LineasBase::activar((int)$proyecto->id, $id);
        $_SESSION['lineas_msg'] = $ok
            ? ['ok' => true, 'texto' => 'Línea base activa actualizada.']
            : ['ok' => false, 'texto' => 'No se pudo activar la línea base.'];
        header('Location: /lineas-base?proyecto=' . $proyecto->id);
        exit;
    }

    public static function eliminar()
    {
        $proyecto = proyecto_de_peticion(true);
        if ($l = self::lineaDe($proyecto)) LineasBase::eliminar((int)$proyecto->id, (int)$l->id);
        header('Location: /lineas-base?proyecto=' . $proyecto->id);
        exit;
    }

    /** Resuelve A y B de la comparación desde los parámetros de la petición */
    private static function seleccion($proyecto): array
    {
        $pid = (int)$proyecto->id;
        $lineas = LineaBase::deProyecto($pid);
        $porId = [];
        foreach ($lineas as $l) $porId[(int)$l->id] = $l;
        $inicial = $lineas ? end($lineas) : null;   // la más antigua: primer programa guardado

        $aRaw = $_GET['a'] ?? null;
        $bRaw = $_GET['b'] ?? null;
        $legadoId = ($aRaw === null && $bRaw === null && isset($_GET['id'])) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;
        if ($legadoId !== null && $legadoId !== false) $aRaw = $legadoId;

        $aId = filter_var($aRaw, FILTER_VALIDATE_INT) ?: 0;
        $izq = $aId && isset($porId[$aId]) ? $porId[$aId] : $inicial;
        if (!$izq) return [null, null, '', $lineas];

        $der = null;
        $error = '';
        $bHoy = ($bRaw === null || $bRaw === '' || $bRaw === 'hoy');
        if ($legadoId !== null) {
            $bHoy = true;   // compatibilidad: el antiguo ?id=X comparaba X contra el programa actual
        } elseif (!$bHoy) {
            $bId = filter_var($bRaw, FILTER_VALIDATE_INT) ?: 0;
            if ($bId && isset($porId[$bId])) {
                $der = $porId[$bId];
            } else {
                $error = 'La línea base de destino no existe en este proyecto.';
            }
        }
        // Por defecto (sin parámetros): A = primer programa guardado; B = línea base activa si es distinta, si no «hoy»
        if ($aRaw === null && $bRaw === null) {
            $act = LineasBase::activa($pid);
            if ($act && (int)$act->id !== (int)$izq->id) $der = $act;
        }
        if (!$error && $der && (int)$der->id === (int)$izq->id) {
            $error = 'Elige dos líneas base distintas para comparar (o «Programa actual (hoy)» como destino).';
            $der = null;
        }
        return [$izq, $der, $error, $lineas];
    }

    public static function comparar(Router $router)
    {
        $proyecto = proyecto_de_peticion();
        $pid = (int)$proyecto->id;
        [$izq, $der, $error, $lineas] = self::seleccion($proyecto);
        if (!$izq) {
            header('Location: /lineas-base?proyecto=' . $pid);
            exit;
        }
        $cmp = null;
        $materiales = [];
        if (!$error) {
            $datos = LineasBase::comparacion($proyecto, $izq, $der);
            $cmp = $datos['cmp'];
            $materiales = $datos['materiales'];
        }
        $router->render('lineas-base/comparar', [
            'titulo' => 'Comparar ' . $izq->nombre . ' vs ' . ($der ? $der->nombre : 'programa actual') . ' - ' . $proyecto->nombre,
            'proyecto' => $proyecto, 'linea' => $izq, 'contra' => $der, 'lineas' => $lineas,
            'cmp' => $cmp, 'error' => $error, 'errorExport' => texto_param($_GET['error'] ?? ''),
            'materiales' => $materiales, 'soloCambios' => ($_GET['todas'] ?? '') !== '1',
        ]);
    }

    /** Exporta la comparación actual (PDF, Excel o ODS) */
    public static function exportar()
    {
        redirigir_si_no_auth();
        $proyecto = proyecto_de_peticion();
        $pid = (int)$proyecto->id;
        if (!puede_descargar()) {
            header('Location: /lineas-base?proyecto=' . $pid);
            exit;
        }
        [$izq, $der, $error] = self::seleccion($proyecto);
        if (!$izq || $error) {
            header('Location: /lineas-base?proyecto=' . $pid);
            exit;
        }
        $formato = (string)($_GET['formato'] ?? 'pdf');
        if (!in_array($formato, ['pdf', 'xlsx', 'ods'], true)) $formato = 'pdf';
        $soloCambios = ($_GET['todas'] ?? '') !== '1';
        fecha_referencia_exportacion(texto_param($_GET['fecha'] ?? ''));
        corte_exportacion_visible(!empty($_GET['corte']));
        try {
            $exporter = $formato === 'pdf'
                ? (new \Classes\Exportadores\LineaBasePdfExporter($proyecto))->setLineas($izq, $der)->setSoloCambios($soloCambios)
                : (new \Classes\Exportadores\LineaBaseSheetExporter($proyecto))->setLineas($izq, $der)->setSoloCambios($soloCambios)->setFormato($formato);
            $ruta = $exporter->generar('Comparacion-lineas-base');
            $mime = $formato === 'pdf'
                ? 'application/pdf'
                : ($formato === 'ods' ? 'application/vnd.oasis.opendocument.spreadsheet' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $datos = (string)file_get_contents($ruta);
            $nombre = basename($ruta);
            @unlink($ruta);
            enviar_descarga($datos, $mime, $nombre);
        } catch (\Throwable $e) {
            $volver = '/lineas-base/comparar?proyecto=' . $pid . '&a=' . (int)$izq->id . '&b=' . ($der ? (int)$der->id : 'hoy')
                . ($soloCambios ? '' : '&todas=1') . '&error=' . urlencode($e->getMessage());
            header('Location: ' . $volver);
            exit;
        }
    }
}
