<?php

namespace Controllers;

use Classes\NotasApi;
use Model\Proyecto;
use Model\VplanLamina;
use Model\VplanNota;

/** Notas de una lámina de Vplan (CRUD por JSON; la fecha la pone el servidor al crear) */
class VplanNotaController
{
    /** Lámina de la petición, solo si el usuario puede gestionar su proyecto */
    private static function laminaAutorizada(): VplanLamina
    {
        $l = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth() ? VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT)) : null;
        $proyecto = $l ? Proyecto::find($l->proyecto_id) : null;
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        return $l;
    }

    /** Crea (sin id) o edita (con id) una nota */
    public static function guardar()
    {
        $l = self::laminaAutorizada();
        $v = null;
        if (VplanNota::conSeguimiento()) {
            [$v, $error] = VplanNota::seguimientoDe($_POST, array_merge([0], array_keys(\Model\VplanPlanoAdicional::deLamina((int)$l->id))));
            if ($error) json_respuesta(['success' => false, 'error' => $error], 422);
        }
        NotasApi::guardar($l, VplanNota::class, 'lamina_id', fn() => VplanNota::totalDeLamina((int)$l->id), VplanNota::MAX_POR_LAMINA, 'lámina',
            $v ? fn($n, $nueva) => $n->guardarSeguimiento($v, $nueva ? (string)($_SESSION['nombre'] ?? '') : '') : null);
    }

    /** Marca una nota como resuelta o la vuelve a abrir */
    public static function estado()
    {
        $l = self::laminaAutorizada();
        $n = VplanNota::find(filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT));
        if (!$n || (int)$n->lamina_id !== (int)$l->id || !VplanNota::conSeguimiento()) json_respuesta(['success' => false, 'error' => 'Nota no encontrada'], 404);
        $n->guardarSeguimiento(['estado' => ($_POST['estado'] ?? '') === 'resuelta' ? 'resuelta' : 'pendiente']);
        json_respuesta(['success' => true, 'nota' => $n->aArray()]);
    }

    public static function eliminar()
    {
        NotasApi::eliminar(self::laminaAutorizada(), VplanNota::class, 'lamina_id');
    }
}
