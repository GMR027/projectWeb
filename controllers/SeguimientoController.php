<?php

namespace Controllers;

use MVC\Router;
use Model\Proyecto;
use Classes\Seguimiento;

/** Seguimiento de pendientes del proyecto: vencidos, responsables, posposición, notas e historial */
class SeguimientoController
{
    public static function index(Router $router)
    {
        redirigir_si_no_auth();
        $proyecto = proyecto_de_peticion();
        $pid = (int)$proyecto->id;
        $disponible = Seguimiento::disponible();
        $eventos = [];
        if ($disponible) {
            try {
                $todos = Seguimiento::sincronizar($pid);
            } catch (\Throwable $e) {
                error_log('Seguimiento: ' . $e->getMessage());
                $todos = Seguimiento::listar($pid);
            }
            $eventos = Seguimiento::eventosPorProyecto($pid);
        } else {
            $todos = Seguimiento::efimeros($pid);
        }

        $uid = (int)($_SESSION['id'] ?? 0);
        $hoy = date('Y-m-d');
        $vista = (string)texto_param($_GET['vista'] ?? 'atender');
        if (!in_array($vista, ['atender', 'vencidos', 'mios', 'pospuestos', 'descartados', 'resueltos', 'todos'], true)) $vista = 'atender';

        $fTipo = (string)texto_param($_GET['tipo'] ?? '');
        if ($fTipo !== '' && !isset(Seguimiento::TIPOS[$fTipo])) $fTipo = '';
        $sevGet = texto_param($_GET['severidad'] ?? '');
        $fSev = in_array($sevGet, ['critico', 'aviso'], true) ? $sevGet : '';
        $respRaw = (string)texto_param($_GET['responsable'] ?? '');
        $fResp = $respRaw === '' ? '' : ($respRaw === '0' ? 0 : (ctype_digit($respRaw) ? (int)$respRaw : ''));
        $q = trim(texto_param($_GET['q'] ?? ''));
        $seleccionada = trim(texto_param($_GET['item'] ?? ''));

        $conteo = ['atender' => 0, 'vencidos' => 0, 'mios' => 0, 'criticos' => 0, 'atencion' => 0,
            'pospuestos' => 0, 'descartados' => 0, 'resueltos' => 0, 'todos' => count($todos)];
        foreach ($todos as $it) {
            $activo = Seguimiento::esActivo($it);
            $estado = (string)$it['estado'];
            if ($activo) {
                $conteo['atender']++;
                if (!empty($it['vencido'])) $conteo['vencidos']++;
                if ($uid > 0 && (int)($it['responsable_id'] ?? 0) === $uid) $conteo['mios']++;
                if (($it['severidad'] ?? '') === 'critico') $conteo['criticos']++;
            }
            if ($estado === 'en_atencion' && $activo) $conteo['atencion']++;
            if ($estado === 'pospuesto') $conteo['pospuestos']++;
            if ($estado === 'descartado') $conteo['descartados']++;
            if ($estado === 'resuelto') $conteo['resueltos']++;
        }

        $lista = array_values(array_filter($todos, function ($it) use ($vista, $uid, $fTipo, $fSev, $fResp, $q) {
            $estado = (string)$it['estado'];
            $activo = Seguimiento::esActivo($it);
            if ($vista === 'atender' && !$activo) return false;
            if ($vista === 'vencidos' && !($activo && !empty($it['vencido']))) return false;
            if ($vista === 'mios' && !($activo && $uid > 0 && (int)($it['responsable_id'] ?? 0) === $uid)) return false;
            if ($vista === 'pospuestos' && $estado !== 'pospuesto') return false;
            if ($vista === 'descartados' && $estado !== 'descartado') return false;
            if ($vista === 'resueltos' && $estado !== 'resuelto') return false;
            if ($fTipo !== '' && (string)$it['tipo'] !== $fTipo) return false;
            if ($fSev !== '' && (string)$it['severidad'] !== $fSev) return false;
            if ($fResp !== '') {
                $rid = empty($it['responsable_id']) ? 0 : (int)$it['responsable_id'];
                if ($rid !== (int)$fResp) return false;
            }
            if ($q !== '') {
                $hay = trim(($it['titulo'] ?? '') . ' ' . ($it['detalle'] ?? '') . ' ' . ($it['clave'] ?? '')
                    . ' ' . ($it['nota'] ?? '') . ' ' . ($it['responsable_nombre'] ?? ''));
                if (mb_stripos($hay, $q) === false) return false;
            }
            return true;
        }));

        $peso = ['pendiente' => 0, 'en_atencion' => 0, 'pospuesto' => 1, 'descartado' => 2, 'resuelto' => 3];
        usort($lista, function ($a, $b) use ($vista, $peso) {
            if ($vista === 'resueltos') return strcmp((string)($b['resuelto_en'] ?? ''), (string)($a['resuelto_en'] ?? ''));
            if ($vista === 'descartados') return strcmp((string)($b['actualizado_en'] ?? ''), (string)($a['actualizado_en'] ?? ''));
            $ea = $peso[$a['estado']] ?? 4;
            $eb = $peso[$b['estado']] ?? 4;
            if ($ea !== $eb) return $ea <=> $eb;
            $pa = $a['severidad'] === 'critico' ? 0 : 1;
            $pb = $b['severidad'] === 'critico' ? 0 : 1;
            if ($pa !== $pb) return $pa <=> $pb;
            $va = $a['vence'];
            $vb = $b['vence'];
            if ($va !== $vb) {
                if ($va === null) return 1;
                if ($vb === null) return -1;
                return strcmp($va, $vb);
            }
            return strcmp((string)$a['titulo'], (string)$b['titulo']);
        });

        $router->render('seguimiento/index', [
            'titulo' => 'Seguimiento - ' . $proyecto->nombre,
            'proyecto' => $proyecto,
            'disponible' => $disponible,
            'items' => $lista,
            'conteo' => $conteo,
            'vista' => $vista,
            'filtros' => ['q' => $q, 'tipo' => $fTipo, 'severidad' => $fSev, 'responsable' => $fResp === '' ? '' : (string)$fResp],
            'personas' => Seguimiento::personas($pid),
            'puedeEditar' => !es_demo() && puede_gestionar_proyecto($proyecto),
            'eventos' => $eventos,
            'seleccionada' => $seleccionada,
            'uid' => $uid,
            'hoy' => $hoy,
            'ok' => texto_param($_GET['ok'] ?? ''),
            'error' => texto_param($_GET['error'] ?? ''),
        ]);
    }

    /** Aplica una acción de seguimiento (formulario con redirección o JSON si se pide) */
    public static function accion()
    {
        $ruta = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $json = str_starts_with($ruta, '/api/') || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        if (!is_auth()) {
            if ($json) json_respuesta(['success' => false, 'error' => 'Tu sesión venció. Vuelve a iniciar sesión.'], 401);
            header('Location: /login');
            exit;
        }
        if (es_demo()) {
            if ($json) json_respuesta(['success' => false, 'error' => 'La cuenta demo es de solo lectura.'], 403);
            header('Location: /proyectos');
            exit;
        }
        $proyecto = Proyecto::find(filter_var($_POST['proyecto'] ?? null, FILTER_VALIDATE_INT));
        if (!$proyecto || !puede_ver_proyecto($proyecto)) {
            if ($json) json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
            header('Location: /proyectos');
            exit;
        }
        $pid = (int)$proyecto->id;
        $volver = self::volverSeguro($proyecto, (string)texto_param($_POST['volver'] ?? ''));
        if (!puede_gestionar_proyecto($proyecto)) {
            $msg = 'Solo quien gestiona el proyecto puede dar seguimiento a los pendientes.';
            if ($json) json_respuesta(['success' => false, 'error' => $msg], 403);
            header('Location: ' . $volver . '&error=' . rawurlencode($msg));
            exit;
        }
        $r = Seguimiento::accion($pid, (string)texto_param($_POST['clave'] ?? ''), (string)texto_param($_POST['accion'] ?? ''), $_POST, [
            'id' => (int)($_SESSION['id'] ?? 0),
            'nombre' => (string)($_SESSION['nombre'] ?? ''),
        ]);
        if ($json) {
            if (!empty($r['ok'])) {
                json_respuesta(['success' => true, 'mensaje' => (string)($r['mensaje'] ?? 'Listo'), 'item' => $r['item'] ?? null]);
            }
            json_respuesta(['success' => false, 'error' => (string)($r['error'] ?? 'No se pudo guardar el cambio.')], 422);
        }
        $param = !empty($r['ok'])
            ? 'ok=' . rawurlencode((string)($r['mensaje'] ?? 'Listo'))
            : 'error=' . rawurlencode((string)($r['error'] ?? 'No se pudo guardar el cambio.'));
        header('Location: ' . $volver . '&' . $param);
        exit;
    }

    /** Solo se permite volver a una URL interna de seguimiento; sin ok/error anteriores */
    private static function volverSeguro(Proyecto $proyecto, string $volver): string
    {
        $volver = trim($volver);
        $p = $volver !== '' ? parse_url($volver) : null;
        if (!$p || empty($p['path']) || !str_starts_with((string)$p['path'], '/seguimiento') || str_contains($volver, '\\')) {
            return '/seguimiento?proyecto=' . (int)$proyecto->id;
        }
        $qs = [];
        if (!empty($p['query'])) parse_str((string)$p['query'], $qs);
        unset($qs['ok'], $qs['error']);
        if (empty($qs['proyecto'])) $qs['proyecto'] = (int)$proyecto->id;
        return $p['path'] . '?' . http_build_query($qs);
    }
}
