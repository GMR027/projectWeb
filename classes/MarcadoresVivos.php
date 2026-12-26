<?php

namespace Classes;

use Model\Actividad;
use Model\Restriccion;

/** Datos para los marcadores vivos del editor de marcas (Vplan y Editor): restricciones, actividades, punch y RFI */
class MarcadoresVivos
{
    public static function datos(int $proyectoId): array
    {
        return [
            'restricciones' => self::restricciones($proyectoId),
            'actividades' => self::actividades($proyectoId),
            'punch' => self::punch($proyectoId),
            'rfis' => self::rfis($proyectoId),
            'evidencias' => self::evidencias($proyectoId),
        ];
    }

    private static array $cache = [];

    /**
     * Marcadores vivos de unas marcas con el estado de hoy, para pintarlos encima del plano (vista y PDF) en vez de
     * dejarlos congelados en la imagen guardada. Mismas medidas que `crearNodo` del editor (caso «vivo»).
     */
    public static function deMarcas(int $pid, array $d): array
    {
        $ocultas = [];
        foreach ((array)($d['layers'] ?? []) as $c) if (is_array($c) && ($c['visible'] ?? true) === false) $ocultas[(string)($c['id'] ?? '')] = true;
        $marcas = array_filter((array)($d['shapes'] ?? []), fn($s) => is_array($s) && ($s['type'] ?? '') === 'vivo' && !isset($ocultas[(string)($s['layer'] ?? '')]));
        if (!$marcas) return [];
        if (!isset(self::$cache[$pid])) {
            foreach (self::datos($pid) as $lista => $items) self::$cache[$pid][['restricciones' => 'restr', 'actividades' => 'act', 'punch' => 'punch', 'rfis' => 'rfi', 'evidencias' => 'foto'][$lista]] = array_column($items, null, 'id');
        }
        $color = fn($c, $def) => preg_match('/^#[0-9a-fA-F]{6}$/', (string)$c) ? strtolower((string)$c) : $def;
        $pct = fn($v, $def) => max(0.0, min(100.0, is_numeric($v) ? (float)$v : $def)) / 100;
        $out = [];
        foreach ($marcas as $s) {
            $i = self::$cache[$pid][(string)($s['refTipo'] ?? '')][(int)($s['refId'] ?? 0)] ?? null;
            $size = max(8.0, (float)($s['size'] ?? 20));
            $txt = $i ? $i['corto'] : '?';
            $n = mb_strlen($txt);
            $trazo = (float)($s['strokeWidth'] ?? 2) ?: 2.0;
            $out[] = ['x' => (float)($s['x'] ?? 0), 'y' => (float)($s['y'] ?? 0), 'size' => $size, 'texto' => $txt,
                'color' => $i ? $i['color'] : $color($s['stroke'] ?? '', '#6b7280'), 'fill' => $color($s['fill'] ?? '', '#ffffff'), 'fillAlpha' => $pct($s['fillAlpha'] ?? null, 100),
                'opacity' => $pct($s['opacity'] ?? null, 100), 'rotation' => (float)($s['rotation'] ?? 0),
                'anillo' => max(1.0, $trazo * 0.4), 'borde' => max(2.0, $trazo), 'letra' => max(6.0, $size * ($n <= 2 ? 0.95 : ($n <= 3 ? 0.78 : ($n <= 5 ? 0.62 : 0.5)))),
                'titulo' => $i ? $i['label'] . ' · ' . $i['estado_txt'] : 'El registro vinculado ya no existe'];
        }
        return $out;
    }

    /** Marcadores vivos como SVG del tamaño del lienzo (la vista lo estira sobre el plano) */
    public static function svg(array $vivos, float $w, float $h): string
    {
        if (!$vivos || $w <= 0 || $h <= 0) return '';
        $o = '<svg class="vp-vivos" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none">';
        foreach ($vivos as $v) {
            $o .= '<g transform="translate(' . round($v['x'], 2) . ' ' . round($v['y'], 2) . ') rotate(' . round($v['rotation'], 2) . ')" opacity="' . round($v['opacity'], 3) . '">'
                . '<circle r="' . round($v['size'] * 1.12, 2) . '" fill="none" stroke="' . s($v['color']) . '" stroke-width="' . round($v['anillo'], 2) . '" opacity=".45"/>'
                . '<circle r="' . round($v['size'], 2) . '" fill="' . s($v['fill']) . '" fill-opacity="' . round($v['fillAlpha'], 3) . '" stroke="' . s($v['color']) . '" stroke-width="' . round($v['borde'], 2) . '"/>'
                . '<text text-anchor="middle" dominant-baseline="central" font-family="Helvetica, Arial, sans-serif" font-weight="700" font-size="' . round($v['letra'], 2) . '" fill="' . s($v['color']) . '">' . s($v['texto']) . '</text></g>';
        }
        return $o . '</svg>';
    }

    /** Fotos de evidencia: su marcador no cambia de color, solo ubica dónde se tomó */
    private static function evidencias(int $pid): array
    {
        try {
            $r = $GLOBALS['db']->query("SELECT id, fecha, descripcion FROM evidencias WHERE proyecto_id = $pid ORDER BY id DESC");
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        while ($r && ($f = $r->fetch_assoc())) {
            $out[] = ['id' => (int)$f['id'], 'corto' => 'F' . (int)$f['id'], 'label' => trim((string)$f['descripcion']) ?: 'Foto de evidencia', 'estado' => 'foto', 'estado_txt' => formatear_fecha($f['fecha'], 'd/m/Y'),
                'color' => '#7c3aed', 'url' => '/evidencias?proyecto=' . $pid];
        }
        return $out;
    }

    private static function restricciones(int $pid): array
    {
        try {
            $rows = Restriccion::consultarSQL(
                "SELECT r.id, r.codigo, r.descripcion, r.estado FROM restricciones r
                 JOIN actividades a ON a.id = r.actividad_id
                 JOIN partidas p ON p.id = a.partida_id
                 WHERE p.proyecto_id = $pid AND r.subactividad_id IS NULL
                 ORDER BY r.id DESC LIMIT 500"
            );
        } catch (\Throwable $e) {
            return [];
        }
        $col = ['activa' => '#dc2626', 'resuelta' => '#059669', 'cancelada' => '#6b7280', 'eliminada' => '#6b7280'];
        $txt = ['activa' => 'Activa', 'resuelta' => 'Resuelta', 'cancelada' => 'Cancelada', 'eliminada' => 'Eliminada'];
        $out = [];
        foreach ($rows as $r) {
            $id = (int)$r->id;
            $cod = trim((string)$r->codigo);
            $estado = (string)($r->estado ?? 'activa');
            $desc = trim((string)$r->descripcion);
            $out[] = [
                'id' => $id,
                'corto' => $cod !== '' ? mb_substr($cod, 0, 9) : 'R' . $id,
                'label' => $desc !== '' ? $desc : ($cod !== '' ? $cod : 'Restricción #' . $id),
                'estado' => $estado,
                'estado_txt' => $txt[$estado] ?? $estado,
                'color' => $col[$estado] ?? '#6b7280',
                'url' => '/restricciones/ver?proyecto=' . $pid . '&id=' . $id,
            ];
        }
        return $out;
    }

    private static function actividades(int $pid): array
    {
        try {
            $rows = Actividad::consultarSQL(
                "SELECT a.id, a.codigo, a.nombre, a.status FROM actividades a
                 JOIN partidas p ON p.id = a.partida_id
                 WHERE p.proyecto_id = $pid
                 ORDER BY p.orden ASC, p.codigo ASC, a.orden ASC, a.codigo ASC LIMIT 600"
            );
        } catch (\Throwable $e) {
            return [];
        }
        $col = ['completada' => '#059669', 'en_proceso' => '#d97706', 'no_iniciada' => '#0070c0', 'completo' => '#059669', 'proceso' => '#d97706', 'espera' => '#dc2626'];
        $txt = ['completada' => 'Completada', 'en_proceso' => 'En proceso', 'no_iniciada' => 'No iniciada', 'completo' => 'Completada', 'proceso' => 'En proceso', 'espera' => 'En espera'];
        $out = [];
        foreach ($rows as $a) {
            $id = (int)$a->id;
            $cod = trim((string)($a->codigo ?? ''));
            $estado = (string)($a->status ?? 'no_iniciada');
            $out[] = [
                'id' => $id,
                'corto' => $cod !== '' ? mb_substr($cod, 0, 9) : 'A' . $id,
                'label' => trim(($cod !== '' ? $cod . ' · ' : '') . (string)$a->nombre),
                'estado' => $estado,
                'estado_txt' => $txt[$estado] ?? $estado,
                'color' => $col[$estado] ?? '#6b7280',
                'url' => '/programa/actividades/editar?id=' . $id . '&modal=1&tab=general&proyecto=' . $pid,
            ];
        }
        return $out;
    }

    private static function punch(int $pid): array
    {
        try {
            $rows = Punch::listar($pid, []);
        } catch (\Throwable $e) {
            return [];
        }
        $col = ['abierto' => '#dc2626', 'en_proceso' => '#d97706', 'corregido' => '#0070c0', 'cerrado' => '#059669', 'rechazado' => '#6b7280'];
        $out = [];
        foreach ($rows as $x) {
            $id = (int)($x['id'] ?? 0);
            if ($id <= 0) continue;
            $estado = (string)($x['estado'] ?? 'abierto');
            $out[] = [
                'id' => $id,
                'corto' => 'P' . $id,
                'label' => (string)($x['titulo'] ?? ('Punch #' . $id)),
                'estado' => $estado,
                'estado_txt' => Punch::ESTADOS[$estado] ?? $estado,
                'color' => $col[$estado] ?? '#6b7280',
                'url' => '/punch/ver?proyecto=' . $pid . '&id=' . $id,
            ];
        }
        return $out;
    }

    private static function rfis(int $pid): array
    {
        try {
            if (!Rfi::disponible()) return [];
            $rows = Rfi::lista($pid);
        } catch (\Throwable $e) {
            return [];
        }
        $col = ['abierto' => '#dc2626', 'respondido' => '#0070c0', 'cerrado' => '#059669'];
        $out = [];
        foreach ($rows as $r) {
            $id = (int)($r['id'] ?? 0);
            if ($id <= 0) continue;
            $estado = (string)($r['estado'] ?? 'abierto');
            $numero = trim((string)($r['numero'] ?? '')) ?: ('RFI-' . $id);
            $out[] = [
                'id' => $id,
                'corto' => mb_substr($numero, 0, 9),
                'label' => $numero . ' · ' . (string)($r['asunto'] ?? ''),
                'estado' => $estado,
                'estado_txt' => Rfi::ESTADOS[$estado] ?? $estado,
                'color' => $col[$estado] ?? '#6b7280',
                'url' => '/rfi?proyecto=' . $pid . '&editar=' . $id,
            ];
        }
        return $out;
    }
}
