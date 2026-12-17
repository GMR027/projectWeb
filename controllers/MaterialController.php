<?php

namespace Controllers;

use MVC\Router;
use Model\Proyecto;
use Model\Material;
use Model\MaterialAtributo;
use Classes\Imagenes;
use Classes\MaterialesInteligentes;
use Classes\Exportadores\MaterialesPdfExporter;
use Classes\Exportadores\MaterialesSheetExporter;

/** Catálogo de materiales por proyecto (alimenta submittals y MSR) */
class MaterialController
{
    private const MAX_PDF = 20 * 1024 * 1024;

    /** Proyecto de la petición con permiso de gestión */
    private static function proyecto(string $origen = 'GET'): Proyecto
    {
        redirigir_si_no_auth();
        $fuente = $origen === 'POST' ? $_POST : $_GET;
        $proyecto = Proyecto::find(filter_var($fuente['proyecto'] ?? null, FILTER_VALIDATE_INT));
        if (!$proyecto) {
            header('Location: /proyectos');
            exit;
        }
        exigir_gestionar_proyecto($proyecto);
        return $proyecto;
    }

    private static function fichaDir(int $proyectoId): string
    {
        return __DIR__ . '/../storage/fichas/' . $proyectoId;
    }

    public static function index(Router $router)
    {
        $proyecto = self::proyecto();
        $q = trim($_GET['q'] ?? '');
        $fEsp = trim($_GET['especialidad'] ?? '');
        $fEntrega = in_array($_GET['entrega'] ?? '', ['entregado', 'pendiente'], true) ? $_GET['entrega'] : '';
        $compraGet = $_GET['compra'] ?? '';
        $fCompra = is_string($compraGet) && isset(Material::COMPRA[$compraGet]) ? $compraGet : '';
        $materiales = array_values(array_filter(
            Material::deProyecto((int)$proyecto->id),
            fn($m) => ($q === '' || stripos($m->nombre . ' ' . $m->referencia . ' ' . $m->especialidad, $q) !== false)
                && ($fEsp === '' || ($fEsp === '__sin' ? $m->especialidad === '' : $m->especialidad === $fEsp))
                && ($fEntrega === '' || ($fEntrega === 'entregado') === $m->entregado())
                && ($fCompra === '' || $m->compra === $fCompra)
        ));
        $router->render('materiales/index', [
            'titulo' => 'Materiales - ' . $proyecto->nombre,
            'proyecto' => $proyecto,
            'materiales' => $materiales,
            'q' => $q,
            'fEsp' => $fEsp, 'fEntrega' => $fEntrega, 'fCompra' => $fCompra,
            'especialidades' => \Model\Especialidad::nombres((int)$proyecto->id),
            'inteligentes' => is_admin() && MaterialesInteligentes::activo((int)$proyecto->id),
            'verificaciones' => is_admin() ? MaterialesInteligentes::deProyecto((int)$proyecto->id) : [],
            'revisiones' => \Classes\Revisiones::mapa((int)$proyecto->id, 'material'),
        ]);
    }

    /** Exporta el catálogo filtrado (PDF o .ods) agrupado por especialidad */
    public static function exportar()
    {
        $proyecto = proyecto_de_peticion();
        if ((!puede_descargar() && !is_admin()) || es_demo()) {
            http_response_code(403);
            exit;
        }
        $formato = ($_GET['formato'] ?? '') === 'ods' ? 'ods' : 'pdf';
        $q = trim((string)($_GET['q'] ?? ''));
        $fEsp = trim((string)($_GET['especialidad'] ?? ''));
        $fEntrega = in_array($_GET['entrega'] ?? '', ['entregado', 'pendiente'], true) ? $_GET['entrega'] : '';
        $compraGet = $_GET['compra'] ?? '';
        $fCompra = is_string($compraGet) && isset(Material::COMPRA[$compraGet]) ? $compraGet : '';
        $materiales = array_values(array_filter(
            Material::deProyecto((int)$proyecto->id),
            fn($m) => ($q === '' || stripos($m->nombre . ' ' . $m->referencia . ' ' . $m->especialidad, $q) !== false)
                && ($fEsp === '' || ($fEsp === '__sin' ? $m->especialidad === '' : $m->especialidad === $fEsp))
                && ($fEntrega === '' || ($fEntrega === 'entregado') === $m->entregado())
                && ($fCompra === '' || $m->compra === $fCompra)
        ));
        $filtros = ['q' => $q, 'especialidad' => $fEsp, 'entrega' => $fEntrega, 'compra' => $fCompra];
        if (isset($_GET['nom_pre_tipo'])) nomenclatura_desde_post($_GET);   // respeta el prefijo/sufijo del Centro de Exportación
        $nombreBase = 'Materiales' . ($fEsp !== '' && $fEsp !== '__sin' ? '-' . slug_archivo($fEsp) : '');
        @set_time_limit(180); @ini_set('memory_limit', '512M');
        try {
            $exporter = $formato === 'ods'
                ? (new MaterialesSheetExporter($proyecto))->setMateriales($materiales)->setFiltros($filtros)->setFormato('ods')
                : (new MaterialesPdfExporter($proyecto))->setMateriales($materiales)->setFiltros($filtros);
            $ruta = $exporter->generar($nombreBase);
        } catch (\Throwable $e) {
            error_log('Exportar materiales: ' . $e->getMessage());
            header('Location: /materiales?proyecto=' . (int)$proyecto->id . '&error=' . urlencode('No se pudo generar el archivo.'));
            exit;
        }
        $mime = $formato === 'ods' ? 'application/vnd.oasis.opendocument.spreadsheet' : 'application/pdf';
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($ruta));
        header('Content-Disposition: attachment; filename="' . basename($ruta) . '"; filename*=UTF-8\'\'' . rawurlencode(basename($ruta)));
        readfile($ruta);
        @unlink($ruta);
        exit;
    }

    public static function crear(Router $router)
    {
        $proyecto = self::proyecto($_SERVER['REQUEST_METHOD'] === 'POST' ? 'POST' : 'GET');
        $esModal = es_modal();
        $material = new Material();
        $alertas = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $alertas = self::guardarDesdePost($material, $proyecto);
            if (!$alertas) {
                // El modal puede quedarse en el catálogo o abrir la ficha completa para
                // terminar documentos, especificaciones y normativa.
                $destino = (texto_param($_POST['destino'] ?? '') === 'ficha' && $material->id)
                    ? '/materiales/editar?proyecto=' . (int)$proyecto->id . '&id=' . (int)$material->id
                    : '/materiales?proyecto=' . (int)$proyecto->id . '&ok=1';
                if ($esModal) {
                    terminar_guardado($destino, 'material-guardado');
                }
                header('Location: ' . $destino);
                exit;
            }
        }
        if ($esModal) {
            $router->render('materiales/crear-modal', [
                'titulo' => 'Nuevo material', 'proyecto' => $proyecto, 'material' => $material, 'alertas' => $alertas,
                'catalogoEspecialidades' => \Model\Especialidad::nombres((int)$proyecto->id),
            ]);
            return;
        }
        $router->render('materiales/formulario', [
            'titulo' => 'Nuevo material', 'proyecto' => $proyecto, 'material' => $material, 'alertas' => $alertas,
            'inteligentes' => is_admin() && MaterialesInteligentes::activo((int)$proyecto->id), 'verificacion' => null,
            'atributos' => $material->id ? MaterialAtributo::deMaterial((int)$proyecto->id, (int)$material->id) : [],
        ]);
    }

    public static function editar(Router $router)
    {
        $proyecto = self::proyecto($_SERVER['REQUEST_METHOD'] === 'POST' ? 'POST' : 'GET');
        $id = filter_var(($_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET)['id'] ?? null, FILTER_VALIDATE_INT);
        $material = Material::find($id);
        if (!$material || (int)$material->proyecto_id !== (int)$proyecto->id) {
            header('Location: /materiales?proyecto=' . $proyecto->id);
            exit;
        }
        $alertas = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $alertas = self::guardarDesdePost($material, $proyecto);
            if (!$alertas) {
                header('Location: /materiales?proyecto=' . $proyecto->id . '&ok=1');
                exit;
            }
        }
        $router->render('materiales/formulario', [
            'titulo' => 'Editar material', 'proyecto' => $proyecto, 'material' => $material, 'alertas' => $alertas,
            'inteligentes' => is_admin() && MaterialesInteligentes::activo((int)$proyecto->id), 'verificacion' => is_admin() ? MaterialesInteligentes::deMaterial((int)$material->id) : null,
            'atributos' => MaterialAtributo::deMaterial((int)$proyecto->id, (int)$material->id),
        ]);
    }

    public static function eliminar()
    {
        $proyecto = self::proyecto('POST');
        $material = Material::find(filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT));
        if ($material && (int)$material->proyecto_id === (int)$proyecto->id) {
            Imagenes::eliminar($material->imagen);
            if ($material->ficha_tecnica) @unlink(self::fichaDir((int)$proyecto->id) . '/' . basename($material->ficha_tecnica));
            $material->eliminar();
        }
        header('Location: /materiales?proyecto=' . $proyecto->id);
        exit;
    }

    /** Toggles de la tabla: compra (pendiente/comprado) y entregado */
    public static function estado()
    {
        $proyecto = self::proyecto('POST');
        $m = Material::find(filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT));
        header('Content-Type: application/json');
        $campo = $_POST['campo'] ?? '';
        if (!$m || (int)$m->proyecto_id !== (int)$proyecto->id || !in_array($campo, ['compra', 'entregado'], true)) {
            http_response_code(422);
            echo json_encode(['success' => false]);
            exit;
        }
        if ($campo === 'compra') $m->fijarCompra($_POST['valor'] ?? '');
        else $m->fijarEntregado(($_POST['valor'] ?? '') === '1');
        $m->guardar();
        $m->sincronizarMsr();
        try { \Classes\DependenciasMateriales::propagar($proyecto); } catch (\Throwable $e) { error_log('Dependencias de materiales: ' . $e->getMessage()); }
        echo json_encode(['success' => true, 'compra' => $m->compra, 'entregado' => $m->entregado(), 'fecha_entrega_real' => $m->fecha_entrega_real, 'fecha_compra_real' => $m->fecha_compra_real]);
        exit;
    }

    /** Descarga de ficha técnica (cualquiera que pueda ver el proyecto) */
    public static function ficha()
    {
        redirigir_si_no_auth();
        $material = Material::find(filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT));
        $proyecto = $material ? Proyecto::find($material->proyecto_id) : null;
        if (!$proyecto) {
            http_response_code(404);
            exit;
        }
        exigir_ver_proyecto($proyecto);
        $ruta = $material->ficha_tecnica ? self::fichaDir((int)$proyecto->id) . '/' . basename($material->ficha_tecnica) : null;
        if (!$ruta || !is_file($ruta)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . basename($ruta) . '"');
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }

    /** Aplica el formulario al material y lo guarda; devuelve alertas */
    private static function guardarDesdePost(Material $material, Proyecto $proyecto): array
    {
        $anterior = ['nombre' => $material->nombre, 'especialidad' => $material->especialidad, 'ficha' => $material->ficha_tecnica];
        $imagenActual = $material->imagen;
        $material->nombre_base = mb_substr(trim($_POST['nombre_base'] ?? ''), 0, 255);
        $material->marca = mb_substr(trim($_POST['marca'] ?? ''), 0, 100);
        $material->modelo = mb_substr(trim($_POST['modelo'] ?? ''), 0, 100);
        $material->valor_extra = mb_substr(trim($_POST['valor_extra'] ?? ''), 0, 150);
        $material->armarNombre();
        $material->referencia = trim($_POST['referencia'] ?? '');
        $material->proveedor = mb_substr(trim($_POST['proveedor'] ?? ''), 0, 200);   // Logística y entrega; se comparte con «Datos del proveedor» del MSR
        $material->especialidad = \Model\Especialidad::resolver((int)$proyecto->id, $_POST['especialidad'] ?? '');
        $material->link_web = trim($_POST['link_web'] ?? '') ?: null;
        $material->certificado_calidad = trim($_POST['certificado_calidad'] ?? '') ?: null;
        $cant = str_replace(',', '.', trim($_POST['cantidad'] ?? ''));
        $material->cantidad = $cant === '' ? null : (is_numeric($cant) ? $cant : 'x');
        $material->unidad = mb_substr(trim($_POST['unidad'] ?? ''), 0, 30);
        $costo = str_replace(',', '.', trim($_POST['costo_unitario'] ?? ''));
        $material->costo_unitario = $costo === '' || !is_numeric($costo) ? null : max(0, (float)$costo);
        $compraAnterior = $material->compra;
        foreach (['fecha_compra_prog', 'fecha_entrega_prog', 'fecha_entrega_real'] as $f) {
            $material->$f = trim($_POST[$f] ?? '') ?: null;
        }
        $compraNueva = is_string($_POST['compra'] ?? null) && isset(Material::COMPRA[$_POST['compra']]) ? $_POST['compra'] : 'pendiente';
        if ($compraNueva !== $compraAnterior) $material->fijarCompra($compraNueva);
        $material->proyecto_id = $proyecto->id;

        $alertas = $material->validar();
        $pdf = $_FILES['ficha_tecnica'] ?? null;
        $hayPdf = $pdf && !empty($pdf['tmp_name']) && is_uploaded_file($pdf['tmp_name']);
        if ($hayPdf && (mime_content_type($pdf['tmp_name']) !== 'application/pdf' || $pdf['size'] > self::MAX_PDF)) {
            $alertas['error'][] = 'La ficha técnica debe ser un PDF de máximo 20 MB';
        }
        $hayImg = !empty($_FILES['imagen']['tmp_name']) && is_uploaded_file($_FILES['imagen']['tmp_name']);
        if ($hayImg && !in_array(mime_content_type($_FILES['imagen']['tmp_name']), ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            $alertas['error'][] = 'La imagen no es válida (jpg, png, webp o gif)';
        }
        if ($hayPdf && !$alertas && !\Classes\Almacenamiento::cabe((int)$proyecto->id, (int)$pdf['size'])) $alertas['error'][] = \Classes\Almacenamiento::mensajeLleno((int)$proyecto->id);
        if ($alertas) return $alertas;

        if ($hayImg) {
            if ($nueva = Imagenes::miniatura($_FILES['imagen']['tmp_name'])) {
                Imagenes::eliminar($imagenActual);
                $material->imagen = $nueva;
            }
        } elseif (!empty($_POST['quitar_imagen'])) {
            Imagenes::eliminar($imagenActual);
            $material->imagen = null;
        }

        $dir = self::fichaDir((int)$proyecto->id);
        if ($hayPdf || $anterior['ficha']) {
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $nombre = $material->nombreFicha();
            $destino = $dir . '/' . $nombre;
            // Si otro material ya usa ese nombre, se agrega sufijo
            $n = 2;
            while (is_file($destino) && $destino !== $dir . '/' . basename((string)$anterior['ficha'])) {
                $destino = $dir . '/' . preg_replace('/\.pdf$/', "-$n.pdf", $nombre);
                $n++;
            }
            if ($hayPdf) {
                if ($anterior['ficha']) @unlink($dir . '/' . basename($anterior['ficha']));
                move_uploaded_file($pdf['tmp_name'], $destino);
                $material->ficha_tecnica = basename($destino);
            } elseif (is_file($dir . '/' . basename($anterior['ficha'])) && basename($destino) !== basename($anterior['ficha'])) {
                // Cambió el nombre o la especialidad: se renombra el PDF existente
                rename($dir . '/' . basename($anterior['ficha']), $destino);
                $material->ficha_tecnica = basename($destino);
            }
        }
        if (!empty($_POST['quitar_ficha']) && !$hayPdf && $material->ficha_tecnica) {
            @unlink($dir . '/' . basename($material->ficha_tecnica));
            $material->ficha_tecnica = null;
        }

        $r = $material->guardar();
        if (!$material->id && is_array($r)) $material->id = $r['id'];
        if ($material->id) {
            try { MaterialAtributo::sincronizarDesdePost((int)$proyecto->id, (int)$material->id, $_POST, (string)($_SESSION['nombre'] ?? '')); }
            catch (\Throwable $e) { error_log('Atributos del material: ' . $e->getMessage()); }   // migración pendiente
        }
        $material->sincronizarMsr();
        try { \Classes\DependenciasMateriales::propagar($proyecto); } catch (\Throwable $e) { error_log('Dependencias de materiales: ' . $e->getMessage()); }
        \Classes\Normativa::guardarManuales('material', (int)$material->id, (int)$proyecto->id, $_POST);   // normativa capturada a mano en el formulario
        return [];
    }
}
