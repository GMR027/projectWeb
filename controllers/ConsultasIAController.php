<?php

namespace Controllers;

use Model\Proyecto;
use Classes\Consultas;

/** API de solo lectura para el chat «Asistente del proyecto» de la app de escritorio. Solo admin; nunca modifica datos */
class ConsultasIAController
{
    public static function catalogo()
    {
        if (!is_admin()) json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        json_respuesta(['success' => true, 'csrf' => csrf_token(), 'consultas' => Consultas::catalogo()]);
    }

    /** Ejecuta hasta 4 consultas ({consultas: [{nombre, params}]}) o, con `pregunta`, las que sugiere la ruta por palabras clave */
    public static function ejecutar()
    {
        $p = is_admin() ? Proyecto::find(filter_var($_POST['proyecto'] ?? null, FILTER_VALIDATE_INT)) : null;
        if (!$p) json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        $lista = json_decode((string)($_POST['consultas'] ?? '[]'), true);
        $lista = is_array($lista) ? $lista : [];
        $ruteadas = false;
        $pregunta = texto_param($_POST['pregunta'] ?? '');
        // El chat pregunta primero si las palabras clave bastan: si no, no se consulta nada y la IA planea
        $claras = null;
        if ($pregunta !== '' && !$lista && !empty($_POST['solo_claras'])) {
            [$rut, $claras] = Consultas::rutearClaro($p, $pregunta);
            if (!$claras) json_respuesta(['success' => true, 'claras' => false, 'resultados' => [], 'texto' => '']);
            $lista = array_map(fn($x) => ['nombre' => $x[0], 'params' => $x[1]], $rut);
        } elseif ($pregunta !== '' && (!$lista || !empty($_POST['completar']))) {
            // Sin plan, o completando el del modelo con las consultas que sugieren las palabras clave (hasta 4 en total)
            $lista = array_slice(array_merge($lista, array_filter(array_map(fn($x) => ['nombre' => $x[0], 'params' => $x[1]], Consultas::rutear($pregunta)),
                fn($r) => !array_filter($lista, fn($c) => is_array($c) && ($c['nombre'] ?? '') === $r['nombre'] && ($c['params'] ?? []) == $r['params']))), 0, 4);
            $ruteadas = true;
        }
        $res = [];
        foreach (array_slice($lista, 0, 4) as $c) {
            if (!is_array($c)) continue;
            try {
                $r = Consultas::ejecutar($p, (string)($c['nombre'] ?? ''), is_array($c['params'] ?? null) ? $c['params'] : []);
                $res[] = $r + ['nombre' => $c['nombre']];
            } catch (\InvalidArgumentException $e) {
                // consulta inventada por el modelo: se ignora
            }
        }
        if (!$res) $res[] = Consultas::ejecutar($p, 'resumen') + ['nombre' => 'resumen'];
        json_respuesta(['success' => true, 'ruteadas' => $ruteadas, 'claras' => $claras, 'resultados' => $res, 'texto' => implode("\n", array_map(fn($r) => Consultas::texto($r), $res))]);
    }
}
