<?php

namespace Controllers;

use Classes\OrdenesIA;
use Model\Proyecto;

/** Órdenes del asistente de escritorio: preparar (sin cambiar datos), confirmar y deshacer. Solo admin */
class OrdenesIAController
{
    private static function proyecto(): Proyecto
    {
        $p = proyecto_api();
        if (!OrdenesIA::disponible()) json_respuesta(['success' => false, 'error' => 'Falta aplicar database/migracion_ia_ordenes.sql en este servidor.'], 503);
        return $p;
    }

    private static function lista(string $campo): array
    {
        $j = json_decode(texto_param($_POST[$campo] ?? ''), true);
        return is_array($j) ? $j : [];
    }

    /** ¿Es una orden? Resuelta sin IA (intenciones) o con lo que hay que preguntarle al modelo (prompt y esquema) */
    public static function contexto()
    {
        $p = self::proyecto();
        $texto = trim(texto_param($_POST['texto'] ?? ''));
        if ($texto === '') json_respuesta(['success' => false, 'error' => 'Escribe qué quieres hacer.'], 422);
        json_respuesta(['success' => true, 'csrf' => csrf_token()] + OrdenesIA::contexto($p, $texto, texto_param($_POST['pagina'] ?? '')));
    }

    public static function preparar()
    {
        $p = self::proyecto();
        $texto = trim(texto_param($_POST['texto'] ?? ''));
        $int = self::lista('intenciones');
        if ($texto === '' || !$int) json_respuesta(['success' => false, 'error' => 'No entendí qué cambiar. Dilo con el código de la actividad o el nombre del material.'], 422);
        json_respuesta(['success' => true, 'csrf' => csrf_token(), 'orden' => OrdenesIA::preparar($p, $texto, $int, !empty($_POST['ia']), texto_param($_POST['modelo'] ?? ''), texto_param($_POST['pagina'] ?? ''), self::lista('elecciones'))]);
    }

    public static function confirmar()
    {
        $p = self::proyecto();
        $r = OrdenesIA::confirmar($p, (int)texto_param($_POST['orden'] ?? ''), self::lista('pasos'));
        json_respuesta($r + ['csrf' => csrf_token()], $r['success'] ? 200 : 409);
    }

    public static function deshacer()
    {
        $p = self::proyecto();
        $r = OrdenesIA::deshacer($p, (int)texto_param($_POST['orden'] ?? ''));
        json_respuesta($r + ['csrf' => csrf_token()], $r['success'] ? 200 : 409);
    }

    public static function recientes()
    {
        json_respuesta(['success' => true, 'csrf' => csrf_token(), 'ordenes' => OrdenesIA::recientes((int)self::proyecto()->id)]);
    }
}
