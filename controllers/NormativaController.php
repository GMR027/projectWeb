<?php

namespace Controllers;

use MVC\Router;
use Model\Proyecto;
use Classes\Normativa;
use Classes\VistaArchivo;

/** Normativa y especificaciones: documentos PDF indexados, vínculos con materiales y actividades. Solo admin (todo el módulo, incluidas las propuestas de IA) */
class NormativaController
{
    /** Página del módulo: solo el administrador */
    private static function soloAdmin(): Proyecto
    {
        $p = proyecto_de_peticion();
        if (!is_admin()) { http_response_code(403); exit('Solo el administrador puede usar Normativa y especificaciones'); }
        return $p;
    }

    private static function gestionApi(): Proyecto
    {
        $p = Proyecto::find(filter_var($_POST['proyecto'] ?? null, FILTER_VALIDATE_INT));
        if (!$p || !is_auth() || !is_admin()) json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        return $p;
    }

    public static function index(Router $router)
    {
        $proyecto = self::soloAdmin();
        $pid = (int)$proyecto->id;
        $q = trim(texto_param($_GET['q'] ?? ''));
        $router->render('normativa/index', ['titulo' => 'Normativa y especificaciones - ' . $proyecto->nombre, 'proyecto' => $proyecto, 'documentos' => Normativa::listar($pid), 'pendientes' => Normativa::conteoPendientes($pid),
            'puede' => puede_gestionar_proyecto($proyecto), 'q' => $q, 'resultados' => $q !== '' ? Normativa::buscar($pid, \Classes\Glosario::palabras($q), 15) : [], 'mensaje' => $_SESSION['normativa_msg'] ?? null]);
        unset($_SESSION['normativa_msg']);
    }

    public static function subir()
    {
        $p = self::gestionApi();
        $f = $_FILES['archivos'] ?? [];
        if (!is_array($f['name'] ?? null)) $f = [];
        [$ok, $fallos, $avisos] = $f ? Normativa::subirLote($p, $f, (array)($_POST['titulo'] ?? []), (array)($_POST['codigo'] ?? []), (array)($_POST['tipo'] ?? [])) : [0, 1, ['No llegó ningún archivo.']];
        $texto = $ok ? "Se subieron e indexaron $ok documento" . ($ok === 1 ? '' : 's') . '.' : 'No se subió ningún documento.';
        if ($avisos) $texto .= ' ' . implode(' ', array_slice($avisos, 0, 5));
        $_SESSION['normativa_msg'] = ['ok' => $ok > 0 && !$fallos, 'texto' => $texto];
        header('Location: /normativa?proyecto=' . (int)$p->id);
        exit;
    }

    public static function documento(Router $router)
    {
        $proyecto = self::soloAdmin();
        $d = Normativa::obtener((int)$proyecto->id, (int)($_GET['id'] ?? 0));
        if (!$d) { header('Location: /normativa?proyecto=' . (int)$proyecto->id); exit; }
        $q = trim(texto_param($_GET['q'] ?? ''));
        $paginas = max(1, (int)$d['paginas']);
        $pagina = max(1, min($paginas, (int)($_GET['pagina'] ?? 1)));
        $ext = strtolower(pathinfo((string)$d['archivo'], PATHINFO_EXTENSION));
        $ruta = Normativa::ruta($d);
        $modoVisor = 'texto';
        $avisoVisor = '';
        if (!is_file($ruta)) {
            $avisoVisor = 'El archivo original ya no está en el servidor; se muestran las cláusulas indexadas.';
        } elseif ($ext === 'pdf') {
            $modoVisor = 'pdf';
        } elseif (in_array($ext, Normativa::EXT_WORD, true)) {
            $pdf = VistaArchivo::hayLibreOffice() ? VistaArchivo::pdfDe($ruta, $ext) : null;
            if ($pdf) {
                $modoVisor = 'pdf';
            } else {
                $avisoVisor = VistaArchivo::hayLibreOffice()
                    ? 'No se pudo convertir el documento de Word para verlo; descárgalo o consulta las cláusulas indexadas.'
                    : 'Este servidor no puede previsualizar Word (falta LibreOffice); descárgalo o consulta las cláusulas indexadas.';
            }
        } else {
            $avisoVisor = 'Este formato no se puede previsualizar; descárgalo o consulta las cláusulas indexadas.';
        }
        $router->render('normativa/documento', [
            'titulo' => $d['titulo'] . ' - ' . $proyecto->nombre, 'proyecto' => $proyecto, 'doc' => $d,
            'fragmentos' => Normativa::fragmentos((int)$d['id'], $q), 'q' => $q,
            'puede' => puede_gestionar_proyecto($proyecto),
            'pagina' => $pagina, 'paginas' => $paginas, 'modoVisor' => $modoVisor, 'avisoVisor' => $avisoVisor,
        ]);
    }

    /** PDF listo para el visor (los Word se convierten a PDF con caché vía LibreOffice) */
    public static function ver()
    {
        $p = self::soloAdmin();
        $d = Normativa::obtener((int)$p->id, (int)($_GET['id'] ?? 0));
        if (!$d) { http_response_code(404); exit('Documento no encontrado'); }
        $ruta = Normativa::ruta($d);
        if (!is_file($ruta)) { http_response_code(404); exit('El archivo original ya no está en el servidor'); }
        $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            if (!in_array($ext, Normativa::EXT_WORD, true)) { http_response_code(415); exit('Este formato no se puede mostrar en el visor'); }
            $pdf = VistaArchivo::pdfDe($ruta, $ext);
            if (!$pdf) { http_response_code(422); exit('No se pudo convertir el documento para verlo; descárgalo.'); }
            $ruta = $pdf;
        }
        $nombre = slug_archivo($d['titulo']) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $nombre . '"');
        header('Content-Length: ' . filesize($ruta));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        readfile($ruta);
        exit;
    }

    /** Entrega el archivo original (con control de acceso; fuera de public) */
    public static function pdf()
    {
        $p = self::soloAdmin();
        $d = Normativa::obtener((int)$p->id, (int)($_GET['id'] ?? 0));
        $ruta = $d ? Normativa::ruta($d) : '';
        if (!$d || !is_file($ruta)) { http_response_code(404); exit('Documento no encontrado'); }
        $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $esPdf = $ext === 'pdf';
        $descargar = !empty($_GET['descargar']);
        header('Content-Type: ' . ($esPdf ? 'application/pdf' : ($ext === 'docx' ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' : 'application/msword')));
        header('Content-Disposition: ' . ($esPdf && !$descargar ? 'inline' : 'attachment') . '; filename="' . slug_archivo($d['titulo']) . '.' . $ext . '"');
        header('Content-Length: ' . filesize($ruta));
        header('X-Content-Type-Options: nosniff');
        readfile($ruta);
        exit;
    }

    public static function reindexar()
    {
        $p = self::gestionApi();
        $d = Normativa::obtener((int)$p->id, (int)($_POST['id'] ?? 0));
        $_SESSION['normativa_msg'] = $d ? (fn($r) => ['ok' => $r[0], 'texto' => $r[1]])(Normativa::indexar((int)$d['id'])) : ['ok' => false, 'texto' => 'Documento no encontrado'];
        header('Location: /normativa?proyecto=' . (int)$p->id);
        exit;
    }

    public static function eliminar()
    {
        $p = self::gestionApi();
        Normativa::eliminar((int)$p->id, (int)($_POST['id'] ?? 0));
        $_SESSION['normativa_msg'] = ['ok' => true, 'texto' => 'Documento eliminado junto con sus cláusulas y los vínculos que tenía.'];
        header('Location: /normativa?proyecto=' . (int)$p->id);
        exit;
    }

    public static function vinculos(Router $router)
    {
        $proyecto = self::soloAdmin();
        $f = ['estado' => $_GET['estado'] ?? 'propuesta', 'entidad_tipo' => $_GET['tipo'] ?? ''];
        $router->render('normativa/vinculos', ['titulo' => 'Vínculos de normativa - ' . $proyecto->nombre, 'proyecto' => $proyecto, 'filtros' => $f, 'lista' => Normativa::aplicaciones((int)$proyecto->id, $f), 'puede' => true]);
    }

    /** Vista «Por material y actividad»: cada elemento con la normativa que le aplica (solo admin) */
    public static function porElemento(Router $router)
    {
        $proyecto = self::soloAdmin();
        $f = [
            'tipo' => in_array($_GET['tipo'] ?? '', ['material', 'actividad'], true) ? $_GET['tipo'] : '',
            'estado' => in_array($_GET['estado'] ?? '', ['aceptada', 'propuesta'], true) ? $_GET['estado'] : '',
            'sin' => !empty($_GET['sin']),
            'q' => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
        ];
        if ($f['sin']) $f['estado'] = '';   // «solo sin normativa aplicada» ya incluye propuestas y elementos sin vínculos
        $router->render('normativa/por-elemento', ['titulo' => 'Por material y actividad - ' . $proyecto->nombre, 'proyecto' => $proyecto,
            'filtros' => $f, 'elementos' => Normativa::porEntidad((int)$proyecto->id, $f), 'puede' => true]);
    }

    public static function resolver()
    {
        $p = self::gestionApi();
        [$ok, $msg] = Normativa::resolver($p, (int)($_POST['id'] ?? 0), texto_param($_POST['estado'] ?? ''));
        json_respuesta(['success' => $ok, 'mensaje' => $msg, 'pendientes' => Normativa::conteoPendientes((int)$p->id)], $ok ? 200 : 422);
    }

    public static function quitar()
    {
        $p = self::gestionApi();
        $ok = Normativa::quitar($p, (int)($_POST['id'] ?? 0));
        json_respuesta(['success' => $ok], $ok ? 200 : 404);
    }

    /** Vincula a mano desde el formulario de una actividad o un material ya guardados */
    public static function agregar()
    {
        $p = self::gestionApi();
        $tipo = in_array($_POST['tipo'] ?? '', ['actividad', 'material'], true) ? $_POST['tipo'] : '';
        $ok = $tipo && Normativa::agregarManual((int)$p->id, $tipo, (int)($_POST['entidad'] ?? 0), ((int)($_POST['documento'] ?? 0)) ?: null, texto_param($_POST['referencia'] ?? ''), texto_param($_POST['nota'] ?? ''));
        json_respuesta(['success' => $ok, 'error' => $ok ? '' : 'Indica la referencia o el documento'], $ok ? 200 : 422);
    }

    /** Sugiere (sin IA) vínculos para una sola actividad o material */
    public static function sugerir()
    {
        $p = self::gestionApi();
        $tipo = in_array($_POST['tipo'] ?? '', ['actividad', 'material'], true) ? $_POST['tipo'] : '';
        $id = (int)($_POST['entidad'] ?? 0);
        $n = 0;
        if ($tipo && Normativa::entidad((int)$p->id, $tipo, $id)) foreach (Normativa::candidatos((int)$p->id, $tipo, $id, 3) as $c) if ($c['origen'] === 'csi' || $c['puntaje'] >= 40) if (Normativa::proponerRegla((int)$p->id, $tipo, $id, $c)) $n++;
        json_respuesta(['success' => true, 'propuestas' => $n]);
    }
}
