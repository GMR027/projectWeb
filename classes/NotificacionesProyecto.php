<?php

namespace Classes;

use Model\Proyecto;

/**
 * Notificaciones por proyecto en el inicio.
 *
 * Cada usuario puede apagar las notificaciones de un proyecto (por ejemplo, una obra
 * terminada o que no quiere revisar a diario). El silencio se guarda por usuario en
 * `usuarios.proyectos_notif_off_json` y se aplica a las superficies web: tarjeta del
 * inicio, bloque «Requiere atención», KPIs del inicio, campana y alertas de portafolio.
 *
 * La información dentro del proyecto sigue disponible; solo se dejan de mostrar avisos.
 */
class NotificacionesProyecto
{
    use AccesoDb;

    private static ?bool $disponibleCache = null;

    /** ¿La migración de notificaciones por proyecto está aplicada? */
    public static function disponible(): bool
    {
        if (self::$disponibleCache !== null) return self::$disponibleCache;
        try {
            $r = self::db()->query("SHOW COLUMNS FROM usuarios LIKE 'proyectos_notif_off_json'");
            return self::$disponibleCache = (bool)($r && $r->num_rows > 0);
        } catch (\Throwable $e) {
            return self::$disponibleCache = false;
        }
    }

    /** Normaliza una lista de IDs de proyecto (JSON o arreglo) a enteros positivos únicos. */
    public static function normalizar($ids): array
    {
        if (is_string($ids)) {
            $d = json_decode($ids, true);
            $ids = is_array($d) ? $d : [];
        }
        if (!is_array($ids)) return [];
        $out = [];
        foreach ($ids as $id) {
            $n = (int)$id;
            if ($n > 0) $out[$n] = $n;
        }
        return array_values($out);
    }

    /** IDs de proyecto que el usuario tiene silenciados. */
    public static function silenciados(int $uid): array
    {
        if ($uid <= 0 || !self::disponible()) return [];
        $f = self::filas("SELECT proyectos_notif_off_json v FROM usuarios WHERE id = $uid LIMIT 1")[0] ?? null;
        return self::normalizar($f['v'] ?? null);
    }

    /** ¿El usuario tiene apagadas las notificaciones de este proyecto? */
    public static function estaSilenciado(int $uid, int $pid): bool
    {
        if ($pid <= 0) return false;
        return in_array($pid, self::silenciados($uid), true);
    }

    /**
     * Enciende o apaga las notificaciones de un proyecto para el usuario.
     * @param bool $activo true = encender notificaciones (quitar de la lista de silenciados)
     */
    public static function establecer(int $uid, int $pid, bool $activo): bool
    {
        if ($uid <= 0 || $pid <= 0 || !self::disponible()) return false;
        $ids = self::silenciados($uid);
        if ($activo) {
            $ids = array_values(array_diff($ids, [$pid]));
        } else {
            $ids[] = $pid;
        }
        $ids = self::normalizar($ids);
        sort($ids);
        $json = $ids ? json_encode($ids, JSON_UNESCAPED_UNICODE) : null;
        try {
            $st = self::db()->prepare('UPDATE usuarios SET proyectos_notif_off_json = ? WHERE id = ?');
            $st->bind_param('si', $json, $uid);
            return $st->execute();
        } catch (\Throwable $e) {
            error_log('Notificaciones por proyecto: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Semáforo del proyecto enriquecido con las notificaciones propias de la tarjeta:
     * actividades de hoy y alertas de portafolio del proyecto. Así la tarjeta muestra
     * una sola lista con todo lo relacionado que requiere atención.
     *
     * @param array $alertas filas de portafolio_alertas del proyecto
     * @return array{nivel:string, indicadores:array[]}
     */
    public static function paraSalud(Proyecto $proyecto, array $alertas = []): array
    {
        $pid = (int)$proyecto->id;
        $sal = Salud::semaforo($proyecto);

        try {
            $hoy = AccionesRapidas::seccionHoy($pid, 5);
        } catch (\Throwable $e) {
            $hoy = null;
        }
        if ($hoy && (int)($hoy['total'] ?? 0) > 0) {
            $nombres = array_map(fn($it) => (string)($it['titulo'] ?? ''), array_slice($hoy['items'] ?? [], 0, 3));
            $nombres = array_values(array_filter($nombres));
            $detalle = (int)$hoy['total'] . ' actividad(es) programada(s) para hoy';
            if ($nombres) $detalle .= ': ' . implode(' · ', $nombres) . ((int)$hoy['total'] > count($nombres) ? ' y más' : '') . '.';
            $sal['indicadores'][] = [
                'clave' => 'hoy',
                'titulo' => 'Actividades de hoy',
                'valor' => (int)$hoy['total'],
                'icono' => 'fa-sun',
                'url' => "/programa?proyecto=$pid",
                'nivel' => 'aviso',
                'detalle' => $detalle,
            ];
        }

        if ($alertas) {
            $nivel = 'aviso';
            foreach ($alertas as $al) {
                if (($al['nivel'] ?? '') === 'critico') { $nivel = 'critico'; break; }
            }
            $primera = trim((string)($alertas[0]['mensaje'] ?? ''));
            $sal['indicadores'][] = [
                'clave' => 'portafolio',
                'titulo' => 'Alerta de portafolio',
                'valor' => count($alertas),
                'icono' => 'fa-arrow-trend-down',
                'url' => '/portafolio',
                'nivel' => $nivel,
                'detalle' => count($alertas) . ' alerta(s) de tendencia' . ($primera !== '' ? ': ' . $primera : '') . '.',
            ];
        }

        $nivelMax = 'ok';
        foreach ($sal['indicadores'] ?? [] as $i) {
            if (($i['nivel'] ?? '') === 'critico') { $nivelMax = 'critico'; break; }
            if (($i['nivel'] ?? '') === 'aviso') $nivelMax = 'aviso';
        }
        $sal['nivel'] = $nivelMax;
        return $sal;
    }
}
