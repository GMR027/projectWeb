<?php

namespace Controllers;

use Classes\Vplan;
use Classes\VplanPlantillas;
use Model\Proyecto;
use Model\VplanLamina;
use Model\VplanPaquete;

/** Plantillas de lámina, creación en lote y aplicar un mismo diseño a varias láminas (Classes\VplanPlantillas) */
class VplanLoteController
{
    private static function paquete(Proyecto $p): VplanPaquete
    {
        $q = VplanPaquete::find(filter_var($_POST['paquete'] ?? null, FILTER_VALIDATE_INT));
        if (!$q || (int)$q->proyecto_id !== (int)$p->id || !empty($q->eliminada_en)) {
            header('Location: /vplan?proyecto=' . (int)$p->id . '&error=' . urlencode('Ese Vplan ya no existe'));
            exit;
        }
        return $q;
    }

    private static function volver(Proyecto $p, VplanPaquete $q, string $clave, string $texto): void
    {
        header('Location: /vplan/paquete?proyecto=' . (int)$p->id . '&id=' . (int)$q->id . '&' . $clave . '=' . urlencode($texto));
        exit;
    }

    /** POST /api/vplan/plantilla — accion: guardar (lamina, nombre) o eliminar (id) */
    public static function plantilla()
    {
        $p = proyecto_de_peticion(true);
        if (!VplanPlantillas::disponible()) json_respuesta(['success' => false, 'error' => 'Falta actualizar la base de datos para usar plantillas'], 503);
        if (texto_param($_POST['accion'] ?? '') === 'eliminar') {
            if (!puede_borrar_contenido($p)) json_respuesta(['success' => false, 'error' => 'No tienes permiso para borrar plantillas'], 403);
            $ok = VplanPlantillas::eliminar((int)$p->id, (int)texto_param($_POST['id'] ?? ''));
            json_respuesta($ok ? ['success' => true] : ['success' => false, 'error' => 'Esa plantilla ya no existe'], $ok ? 200 : 404);
        }
        $l = VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT));
        if (!$l || (int)$l->proyecto_id !== (int)$p->id) json_respuesta(['success' => false, 'error' => 'Lámina no encontrada'], 404);
        [$id, $error] = VplanPlantillas::guardar($l, texto_param($_POST['nombre'] ?? ''), (string)($_SESSION['nombre'] ?? ''));
        json_respuesta($id ? ['success' => true, 'id' => $id] : ['success' => false, 'error' => $error], $id ? 200 : 422);
    }

    /** Diseño elegido en el formulario: null = el diseño inicial de siempre; si se pidió uno y ya no está, vuelve con el aviso */
    private static function diseno(Proyecto $p, VplanPaquete $q, bool $obligatorio): ?array
    {
        $ref = texto_param($_POST['origen'] ?? '');
        if ($ref === '' && !$obligatorio) return null;
        $d = VplanPlantillas::origen($p, $ref);
        if (!$d) self::volver($p, $q, 'error', $ref === '' ? 'Elige el diseño que quieres aplicar' : 'Ese diseño ya no existe');
        return $d;
    }

    /** POST /vplan/lote — una lámina por partida elegida y por cada nombre escrito */
    public static function crear()
    {
        @set_time_limit(180);
        $p = proyecto_de_peticion(true);
        $q = self::paquete($p);
        $d = self::diseno($p, $q, false);
        $items = VplanPlantillas::items($p, (array)($_POST['partidas'] ?? []), texto_param($_POST['nombres'] ?? ''));
        $r = VplanPlantillas::lote($p, $q, $d, $items, trim(texto_param($_POST['grupo'] ?? '')), !empty($_POST['filas']));
        self::volver($p, $q, $r['ok'] ? 'ok' : 'error', $r['ok'] ? (count($r['ids']) === 1 ? 'Se creó 1 lámina' : 'Se crearon ' . count($r['ids']) . ' láminas') : $r['error']);
    }

    /** POST /vplan/aplicar-diseno — el diseño elegido sobre las láminas marcadas de este Vplan */
    public static function aplicar()
    {
        @set_time_limit(180);
        $p = proyecto_de_peticion(true);
        $q = self::paquete($p);
        $origen = texto_param($_POST['origen'] ?? '');
        $d = self::diseno($p, $q, true);
        $ids = array_unique(array_map('intval', array_filter((array)($_POST['laminas'] ?? []), 'is_scalar')));
        $laminas = array_filter($q->laminas(), fn($l) => in_array((int)$l->id, $ids, true) && $origen !== 'lamina:' . (int)$l->id);
        if (!$laminas) self::volver($p, $q, 'error', 'Marca al menos una lámina distinta de la que da el diseño');
        if (count($laminas) > VplanPlantillas::MAX_LOTE) self::volver($p, $q, 'error', 'Puedes cambiar hasta ' . VplanPlantillas::MAX_LOTE . ' láminas a la vez');
        $quien = ['id' => (int)($_SESSION['id'] ?? 0), 'nombre' => (string)($_SESSION['nombre'] ?? '')];
        $n = 0;
        $errores = [];
        foreach ($laminas as $l) {
            $r = VplanPlantillas::aplicar($d, $l, $p, $quien);
            $r['ok'] ? $n++ : $errores[] = $r['error'];
        }
        if ($errores) self::volver($p, $q, 'error', ($n ? "Se cambiaron $n láminas. " : '') . implode(' ', $errores));
        self::volver($p, $q, 'ok', ($n === 1 ? 'Se cambió 1 lámina' : "Se cambiaron $n láminas") . '. El diseño anterior quedó en «Revisiones» de cada una.');
    }
}
