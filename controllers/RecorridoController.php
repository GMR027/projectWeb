<?php

namespace Controllers;

use Model\Organizacion;
use Classes\RecorridoAutomatico;

/** Acciones del recorrido automático: deshacer el último recorrido desde el aviso */
class RecorridoController
{
    public static function deshacer(): void
    {
        redirigir_si_no_auth();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: /proyectos');
            exit;
        }
        $p = proyecto_de_peticion(true);
        $volver = self::volverValido($_POST['volver'] ?? '', (int)$p->id);
        if (!empty($p->organizacion_id)) {
            $org = Organizacion::find((int)$p->organizacion_id);
            if ($org && $org->soloLectura()) {
                header('Location: ' . self::conParam($volver, ['recorrido' => 'error', 'mensaje' => 'La organización está en solo lectura.']));
                exit;
            }
        }
        $r = RecorridoAutomatico::deshacer($p, (int)($_POST['id'] ?? 0), (int)($_SESSION['id'] ?? 0));
        $url = $r['ok']
            ? self::conParam($volver, ['recorrido' => 'deshecho', 'restauradas' => (int)$r['restauradas'], 'omitidas' => (int)$r['omitidas']])
            : self::conParam($volver, ['recorrido' => 'error', 'mensaje' => $r['error'] ?: 'No se pudo deshacer el recorrido.']);
        header('Location: ' . $url);
        exit;
    }

    /** Devuelve una URL de vuelta segura dentro de las vistas que muestran el aviso */
    private static function volverValido($url, int $pid): string
    {
        $fallback = '/programa?proyecto=' . $pid;
        if (!is_string($url) || trim($url) === '') return $fallback;
        $partes = parse_url($url);
        if (!is_array($partes) || !empty($partes['scheme']) || !empty($partes['host'])) return $fallback;
        $path = (string)($partes['path'] ?? '');
        if (!in_array($path, ['/programa', '/lineatiempo', '/dependencias'], true)) return $fallback;
        $q = [];
        parse_str((string)($partes['query'] ?? ''), $q);
        if (isset($q['proyecto']) && (int)$q['proyecto'] !== $pid) return $fallback;
        $q['proyecto'] = $pid;
        return $path . '?' . http_build_query($q);
    }

    private static function conParam(string $url, array $params): string
    {
        $partes = parse_url($url);
        $q = [];
        parse_str((string)($partes['query'] ?? ''), $q);
        foreach ($params as $k => $v) $q[$k] = $v;
        return ($partes['path'] ?? '/programa') . '?' . http_build_query($q);
    }
}
