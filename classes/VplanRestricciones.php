<?php

namespace Classes;

use Model\Proyecto;
use Model\VplanLamina;
use Model\VplanTabla;

/**
 * Restricciones activas en el Vplan:
 *  - cada restricción de una actividad/subactividad que una lámina muestra tiene un rombo `restr` vinculado;
 *  - la tabla de restricciones se crea/retira sola (salvo que tenga renglones manuales capturados);
 *  - al resolver/eliminar la restricción (o quitarla de las fuentes de la lámina) desaparece del dibujo y de la tabla.
 *
 * Los rombos vinculados son una capa dinámica: se guardan en `marcas_json` (posición, tamaño, estilo) pero no se
 * hornean en `marcas_png`; la vista, el PDF y el editor los dibujan a partir de las restricciones activas.
 */
class VplanRestricciones
{
    use AccesoDb;

    private const RELLENO = '#dc2626';
    private const BORDE = '#991b1b';

    /**
     * Sincroniza las láminas del proyecto afectadas por un cambio en una restricción.
     * Se llama después de crear/editar/resolver/eliminar una restricción.
     */
    public static function sincronizarPorNodo(int $proyectoId, int $actividadId, ?int $subactividadId = null, ?int $restriccionId = null): int
    {
        if ($proyectoId <= 0 || $actividadId <= 0) return 0;
        $proyecto = Proyecto::find($proyectoId);
        if (!$proyecto) return 0;
        $nodo = ($subactividadId ? 's' . $subactividadId : 'a' . $actividadId);
        $hechas = 0;
        \Classes\HistorialCambios::silenciar(function () use ($proyectoId, $proyecto, $nodo, $restriccionId, &$hechas) {
            foreach (VplanLamina::deProyecto($proyectoId) as $l) {
                if (!self::laminaAfectada($l, $proyecto, $nodo, $restriccionId)) continue;
                if (self::sincronizarLamina($l, $proyecto)) $hechas++;
            }
        });
        return $hechas;
    }

    /** Proyecto de una actividad (para las clases que solo tienen el id de la restricción) */
    public static function proyectoDeActividad(int $actividadId): int
    {
        if ($actividadId <= 0) return 0;
        $f = self::filas("SELECT p.proyecto_id FROM actividades a JOIN partidas p ON p.id = a.partida_id WHERE a.id = $actividadId LIMIT 1")[0] ?? null;
        return (int)($f['proyecto_id'] ?? 0);
    }

    /** Sincroniza una lámina concreta. Devuelve true si cambió algo (marcas o tabla). */
    public static function sincronizarLamina(VplanLamina $lamina, Proyecto $proyecto): bool
    {
        if (!$lamina->id || (int)$lamina->proyecto_id !== (int)$proyecto->id) return false;

        return (bool)\Classes\HistorialCambios::silenciar(function () use ($lamina, $proyecto) {
            $bloques = $lamina->bloques();
            $nodos = Vplan::nodosDeLamina($lamina, $proyecto, $bloques);
            $datos = Vplan::restriccionesDeNodos((int)$proyecto->id, $nodos);
            $activas = $datos['lista'];
            if (Vplan::conFiltro($bloques)) {   // el rombo se conserva aunque el filtro lo esconda; el número es el que se ve en la hoja
                $n = array_column(Vplan::restriccionesDeNodos((int)$proyecto->id, Vplan::nodosDeLamina($lamina, $proyecto, $bloques, true))['lista'], 'n', 'id');
                foreach ($activas as &$r) $r['n'] = $n[(int)$r['id']] ?? $r['n'];
                unset($r);
            }
            $porId = [];
            foreach ($activas as $r) $porId[(int)$r['id']] = $r;

            $cambioMarcas = self::sincronizarMarcas($lamina, $activas, $porId);
            $cambioTabla = self::sincronizarTabla($lamina, $activas, $proyecto);

            if ($cambioMarcas || $cambioTabla) {
                $lamina->guardar();
                return true;
            }
            return false;
        });
    }

    /** ¿Esta lámina puede verse afectada por el cambio de nodo o de restricción? */
    private static function laminaAfectada(VplanLamina $l, Proyecto $proyecto, string $nodo, ?int $restriccionId): bool
    {
        if ($restriccionId && self::jsonContieneRestriccion((string)$l->marcas_json, $restriccionId)) return true;
        try {
            return in_array($nodo, Vplan::nodosDeLamina($l, $proyecto), true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function jsonContieneRestriccion(string $json, int $rid): bool
    {
        return $json !== '' && (bool)preg_match('/"restr_id"\s*:\s*' . $rid . '\b/', $json);
    }

    /**
     * Añade/actualiza/retira los rombos `restr` vinculados de `marcas_json`.
     * - Los rombos automáticos (`restr_auto`) siguen las restricciones activas de esta lámina y su numeración.
     * - Los rombos vinculados a mano se conservan mientras la restricción siga activa en el proyecto, aunque la
     *   actividad no esté en las fuentes de esta lámina; se retiran al resolver/eliminar/cancelar la restricción.
     */
    private static function sincronizarMarcas(VplanLamina $lamina, array $activas, array $porId): bool
    {
        $json = (string)($lamina->marcas_json ?? '');
        $d = $json !== '' ? json_decode($json, true) : [];
        if (!is_array($d)) $d = [];
        $shapes = isset($d['shapes']) && is_array($d['shapes']) ? $d['shapes'] : [];
        $cambio = false;

        // Estado actual en la base de las restricciones vinculadas que no están entre las activas de esta lámina
        // (rombos manuales vinculados a restricciones de otras actividades de la misma obra).
        $idsVinculados = [];
        foreach ($shapes as $s) {
            if (is_array($s) && ($s['type'] ?? '') === 'restr' && !empty($s['restr_id'])) $idsVinculados[(int)$s['restr_id']] = true;
        }
        $activasProyecto = [];
        if ($idsVinculados) {
            foreach (self::filas("SELECT id, estado FROM restricciones WHERE id IN (" . implode(',', array_keys($idsVinculados)) . ")") as $f) {
                if ((string)($f['estado'] ?? '') === 'activa') $activasProyecto[(int)$f['id']] = true;
            }
        }

        $nuevas = [];
        $vinculadas = [];
        $idsUsados = [];
        $indiceAuto = 0;
        foreach ($shapes as $s) {
            if (!is_array($s)) continue;
            if (!empty($s['id'])) $idsUsados[(string)$s['id']] = true;
            if (($s['type'] ?? '') !== 'restr') {
                $nuevas[] = $s;
                continue;
            }
            $rid = (int)($s['restr_id'] ?? 0);
            if ($rid <= 0) {   // rombo manual sin vínculo: es del usuario y no se toca
                $nuevas[] = $s;
                continue;
            }
            $esAuto = !empty($s['restr_auto']);
            if (isset($porId[$rid])) {
                if ($esAuto) {
                    $indiceAuto++;
                    $n = (int)$porId[$rid]['n'];
                    if ((int)($s['n'] ?? 0) !== $n) {
                        $s['n'] = $n;
                        $cambio = true;
                    }
                }
                $vinculadas[$rid] = true;
                $nuevas[] = $s;
            } elseif (!$esAuto && isset($activasProyecto[$rid])) {
                $vinculadas[$rid] = true;
                $nuevas[] = $s;
            } else {
                // Resuelta, cancelada o eliminada; o rombo automático cuya actividad ya no se muestra en la lámina.
                $cambio = true;
            }
        }

        $tienePlano = !empty($lamina->plano) && is_file(Imagenes::CARPETA_VPLAN . '/' . basename((string)$lamina->plano));
        if ($tienePlano) {
            [$W, $H] = self::dimensiones($lamina, $d);
            if ($W > 0 && $H > 0) {
                foreach ($activas as $r) {
                    $rid = (int)$r['id'];
                    if (isset($vinculadas[$rid])) continue;
                    $id = 'ra' . $rid;
                    $extra = 1;
                    while (isset($idsUsados[$id])) $id = 'ra' . $rid . '_' . (++$extra);
                    $idsUsados[$id] = true;
                    $nuevo = self::nuevoRomboAuto($id, $rid, (int)$r['n'], $indiceAuto++, $W, $H);
                    $capa = self::capaParaAuto($d);
                    if ($capa !== null) $nuevo['layer'] = $capa;
                    $nuevas[] = $nuevo;
                    $cambio = true;
                }
            }
        }

        if (!$cambio) return false;
        $d['v'] = $d['v'] ?? 2;
        if (!isset($d['shapes']) || !is_array($d['shapes'])) $d['shapes'] = [];
        $d['shapes'] = $nuevas;
        if (!isset($d['layers']) || !is_array($d['layers'])) $d['layers'] = [];
        if (!isset($d['guides']) || !is_array($d['guides'])) $d['guides'] = [];
        // El canvas sí tiene tamaño guardado cuando se dibujó; si es una lámina nueva, lo fija el plano.
        if ($tienePlano) {
            [$W, $H] = self::dimensiones($lamina, $d);
            if ($W > 0 && $H > 0) { $d['w'] = $W; $d['h'] = $H; }
        }
        $lamina->marcas_json = json_encode($d, JSON_UNESCAPED_UNICODE);
        return true;
    }

    private static function nuevoRomboAuto(string $id, int $rid, int $n, int $indice, float $W, float $H): array
    {
        $sw = max(3, (int)round($W / 400));
        $size = max(10, $sw * 5);
        $paso = $size * 2.4;
        $col = $indice % 6;
        $fila = intdiv($indice, 6);
        $x = $W * 0.06 + $col * $paso;
        $y = $H * 0.06 + $fila * $paso;
        $x = min($W - $size - 2, max($size + 2, $x));
        $y = min($H - $size - 2, max($size + 2, $y));
        return [
            'id' => $id, 'type' => 'restr',
            'x' => round($x, 2), 'y' => round($y, 2), 'size' => $size,
            'n' => $n, 'rotation' => 0, 'opacity' => 100,
            'restr_id' => $rid, 'restr_auto' => true,
        ];
    }

    /** Capa visible (y no bloqueada) más alta para colocar los rombos nuevos que agrega el sistema */
    private static function capaParaAuto(array $d): ?string
    {
        $capas = is_array($d['layers'] ?? null) ? $d['layers'] : [];
        $visible = null;
        foreach ($capas as $c) {
            if (!is_array($c) || empty($c['id'])) continue;
            if (($c['visible'] ?? true) === false) continue;
            $visible = (string)$c['id'];
            if (empty($c['locked'])) $mejor = (string)$c['id'];
        }
        return $mejor ?? $visible;
    }

    /**
     * Crea la tabla de restricciones automática cuando hay restricciones activas y la retira cuando ya no
     * quedan (si no tiene renglones manuales capturados). Las tablas creadas a mano no se tocan.
     */
    private static function sincronizarTabla(VplanLamina $lamina, array $activas, Proyecto $proyecto): bool
    {
        $cambio = false;
        $tablas = [];
        foreach ($lamina->tablas() as $t) if ($t->tipo === 'restricciones') $tablas[] = $t;

        if ($activas) {
            if (!$tablas) {
                $tabla = new VplanTabla([
                    'proyecto_id' => (int)$proyecto->id, 'titulo' => 'RESTRICCIONES',
                    'nombre_interno' => 'Restricciones · ' . mb_substr((string)$lamina->titulo, 0, 120),
                    'tipo' => 'restricciones',
                ]);
                $r = $tabla->guardar();
                $tid = (int)($r['id'] ?? $tabla->id ?? 0);
                if ($tid) {
                    $tabla->id = $tid;
                    $tabla->marcarAutoGenerada(true);
                    $lamina->agregarTabla($tid);
                    $cambio = true;
                }
            }
            if ((int)$lamina->restr_auto !== 1) { $lamina->restr_auto = 1; $cambio = true; }
            return $cambio;
        }

        foreach ($tablas as $t) {
            if (!$t->esAutoGenerada()) continue;
            if (count($t->filas()) > 0) continue;   // conservar si tiene renglones manuales
            $lamina->quitarTabla((int)$t->id);
            $usos = (int)(self::filas("SELECT COUNT(*) n FROM vplan_lamina_tablas WHERE tabla_id = " . (int)$t->id)[0]['n'] ?? 0);
            if ($usos === 0) $t->eliminar();
            $cambio = true;
        }
        if ((int)$lamina->restr_auto !== 0) { $lamina->restr_auto = 0; $cambio = true; }
        return $cambio;
    }

    /** Tamaño del lienzo de una lámina (guardado en marcas_json o el del plano) */
    public static function dimensiones(VplanLamina|\Model\VplanPlanoAdicional $lamina, ?array $d = null): array
    {
        $d ??= json_decode((string)$lamina->marcas_json, true) ?: [];
        $W = (float)($d['w'] ?? 0);
        $H = (float)($d['h'] ?? 0);
        if (($W <= 0 || $H <= 0) && !empty($lamina->plano)) {
            $ruta = Imagenes::CARPETA_VPLAN . '/' . basename((string)$lamina->plano);
            $dim = is_file($ruta) ? @getimagesize($ruta) : false;
            if ($dim && $dim[0] > 0 && $dim[1] > 0) { $W = (float)$dim[0]; $H = (float)$dim[1]; }
        }
        return [$W, $H];
    }

    /**
     * Rombos vinculados activos para pintar la capa dinámica en la vista y el PDF.
     * @param array $restriccionesActivas lista de Vplan::restriccionesDeNodos()['lista']
     * @param array $ocultas ids de restricciones cuya tarea esconde el filtro de su tabla: su rombo automático no se pinta
     * @return array{w:float,h:float,marcas:array,vivos:array} `vivos`: marcadores de punch, RFI, actividad o restricción con su estado de hoy
     */
    public static function marcasDinamicas(VplanLamina|\Model\VplanPlanoAdicional $lamina, array $restriccionesActivas, array $ocultas = []): array
    {
        $ocultas = array_flip(array_map('intval', $ocultas));
        $d = json_decode((string)($lamina->marcas_json ?? ''), true);
        if (!is_array($d)) return ['w' => 0.0, 'h' => 0.0, 'marcas' => [], 'vivos' => []];
        [$W, $H] = self::dimensiones($lamina, $d);
        if ($W <= 0 || $H <= 0) return ['w' => 0.0, 'h' => 0.0, 'marcas' => [], 'vivos' => []];
        $porId = [];
        foreach ($restriccionesActivas as $r) $porId[(int)$r['id']] = $r;
        // Rombos manuales vinculados a restricciones activas de otra actividad de la obra (no están en la lista de la lámina)
        $extra = [];
        foreach ((array)($d['shapes'] ?? []) as $s) {
            if (is_array($s) && ($s['type'] ?? '') === 'restr' && !empty($s['restr_id'])) {
                $rid = (int)$s['restr_id'];
                if (!isset($porId[$rid])) $extra[$rid] = true;
            }
        }
        $extraActivas = [];
        if ($extra) {
            foreach (self::filas("SELECT id FROM restricciones WHERE id IN (" . implode(',', array_keys($extra)) . ") AND estado = 'activa'") as $f) $extraActivas[(int)$f['id']] = true;
        }
        $out = [];
        foreach ((array)($d['shapes'] ?? []) as $s) {
            if (!is_array($s) || ($s['type'] ?? '') !== 'restr') continue;
            $rid = (int)($s['restr_id'] ?? 0);
            if ($rid <= 0 || (!isset($porId[$rid]) && !isset($extraActivas[$rid]))) continue;
            $auto = !empty($s['restr_auto']);
            if ($auto && isset($ocultas[$rid])) continue;
            $n = $auto ? (int)($porId[$rid]['n'] ?? $s['n'] ?? 1) : (int)($s['n'] ?? $porId[$rid]['n'] ?? 1);
            $size = max(4.0, (float)($s['size'] ?? 20));
            $fill = self::color((string)($s['fill'] ?? ''), self::RELLENO);
            $stroke = self::color((string)($s['stroke'] ?? ''), self::BORDE);
            $out[] = [
                'id' => (string)($s['id'] ?? ''), 'restr_id' => $rid, 'n' => $n,
                'x' => (float)($s['x'] ?? 0), 'y' => (float)($s['y'] ?? 0), 'size' => $size,
                'rotation' => (float)($s['rotation'] ?? 0),
                'opacity' => max(0.0, min(100.0, (float)($s['opacity'] ?? 100))) / 100,
                'fill' => $fill, 'stroke' => $stroke,
                'fillAlpha' => max(0.0, min(100.0, (float)($s['fillAlpha'] ?? 100))) / 100,
            ];
        }
        return ['w' => $W, 'h' => $H, 'marcas' => $out, 'vivos' => MarcadoresVivos::deMarcas((int)$lamina->proyecto_id, $d)];
    }

    /** rgba() de un color #rrggbb con alfa 0..1 (para la capa dinámica HTML) */
    public static function rgba(string $hex, float $alpha = 1.0): string
    {
        if (!preg_match('/^#([0-9a-fA-F]{6})$/', $hex, $m)) $hex = self::RELLENO;
        if (!preg_match('/^#([0-9a-fA-F]{6})$/', $hex, $m)) $m = [1, 'dc2626'];
        $r = hexdec(substr($m[1], 0, 2)); $g = hexdec(substr($m[1], 2, 2)); $b = hexdec(substr($m[1], 4, 2));
        return 'rgba(' . $r . ',' . $g . ',' . $b . ',' . round(max(0.0, min(1.0, $alpha)), 3) . ')';
    }

    private static function color(string $c, string $def): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : $def;
    }
}
