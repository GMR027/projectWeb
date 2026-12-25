<?php

namespace Controllers;

use Classes\Decisiones;
use Classes\HallazgosIA;
use Classes\RondaIA;

/** «Decisiones» de la app de escritorio: la lista única de casos, resolverlos y la ronda que los prepara. API JSON, solo admin */
class DecisionesController
{
    public static function lista()
    {
        $p = proyecto_api();
        json_respuesta(['success' => true, 'motivos' => HallazgosIA::MOTIVOS, 'ronda' => RondaIA::ultima((int)$p->id)] + Decisiones::lista($p));
    }

    public static function ensayar()
    {
        json_respuesta(['success' => true] + Decisiones::ensayar(proyecto_api(), Decisiones::refs(texto_param($_POST['refs'] ?? ''))));
    }

    /** accion = aceptar (todo o nada) | rechazar (con motivo) */
    public static function resolver()
    {
        $p = proyecto_api();
        $refs = Decisiones::refs(texto_param($_POST['refs'] ?? ''));
        $r = texto_param($_POST['accion'] ?? 'aceptar') === 'rechazar' ? Decisiones::rechazar($p, $refs, texto_param($_POST['motivo'] ?? 'no_aplica')) : Decisiones::resolver($p, $refs, trim(texto_param($_POST['titulo'] ?? '')));
        json_respuesta($r, $r['success'] ? 200 : 422);
    }

    public static function deshacer()
    {
        $r = Decisiones::deshacer(proyecto_api(), (int)texto_param($_POST['orden'] ?? ''), Decisiones::refs(texto_param($_POST['refs'] ?? '')));
        json_respuesta($r, $r['success'] ? 200 : 422);
    }

    /** Reglas y limpieza: la primera parte de la ronda, sin IA */
    public static function iniciarRonda()
    {
        json_respuesta(['success' => true, 'csrf' => csrf_token()] + RondaIA::iniciar(proyecto_api()));
    }

    /** Limpieza final, lo que esté en «Automático» y el resumen. Con deshacer=1 regresa lo que esa ronda aplicó sola */
    public static function cerrarRonda()
    {
        $p = proyecto_api();
        $id = (int)texto_param($_POST['ronda'] ?? '');
        if (!empty($_POST['deshacer'])) $r = RondaIA::deshacerAutomaticas($p, $id);
        else {
            $avisos = json_decode(texto_param($_POST['avisos'] ?? ''), true);
            $r = RondaIA::cerrar($p, $id, !empty($_POST['cancelada']), is_array($avisos) ? array_filter($avisos, 'is_string') : []);
        }
        json_respuesta($r, $r['success'] ? 200 : 422);
    }
}
