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
        ];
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
