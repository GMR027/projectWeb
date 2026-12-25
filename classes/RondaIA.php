<?php

namespace Classes;

use Model\Proyecto;

/**
 * Ronda de IA: la revisión completa que pide el administrador con un solo botón (la app de escritorio, desktop/src/ronda.js).
 * iniciar() pasa las reglas y limpia la lista; luego la app manda al modelo solo lo que cambió; cerrar() vuelve a limpiar, aplica lo que
 * el administrador haya puesto en «Automático» (RiesgoIA) y resume. Nada corre en segundo plano: sin una ronda en curso no se aplica nada solo.
 */
class RondaIA
{
    use AccesoDb;

    /** Tope de cambios automáticos por ronda */
    public const MAX_AUTO = 50;
    private const TABLAS = ['inconsistencias' => 'inconsistencias', 'materiales' => 'analisis_materiales_hallazgos'];

    /** ¿Ya se aplicó migracion_ia_rondas.sql? */
    public static function disponible(): bool
    {
        return (bool)self::filas("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'ia_rondas'");
    }

    /** @return array<string, list<int>> pendientes de ahora por herramienta */
    private static function pendientes(int $pid): array
    {
        return array_map(fn($t) => array_map('intval', array_column(self::filas("SELECT id FROM $t WHERE proyecto_id = $pid AND estado = 'pendiente'"), 'id')), self::TABLAS);
    }

    /** Reglas y limpieza, sin IA: al volver, la lista ya se puede usar */
    public static function iniciar(Proyecto $p): array
    {
        $pid = (int)$p->id;
        $id = 0;
        if (self::disponible()) {
            $previas = self::esc((string)json_encode(self::pendientes($pid)));
            self::db()->query("UPDATE ia_rondas SET estado = 'cancelada', terminada_en = NOW() WHERE proyecto_id = $pid AND estado = 'en_curso'");   // quedó a medias (se cerró la app)
            $u = usuario_actual() ?: [];
            self::db()->query("INSERT INTO ia_rondas (proyecto_id, usuario_id, usuario, previas_json) VALUES ($pid, " . ((int)($u['id'] ?? 0) ?: 'NULL') . ", '" . self::esc(mb_substr((string)($u['nombre'] ?? ''), 0, 150)) . "', '$previas')");
            $id = (int)self::db()->insert_id;
            self::db()->query("DELETE FROM ia_rondas WHERE proyecto_id = $pid AND iniciada < NOW() - INTERVAL 180 DAY");
        }
        return ['ronda' => $id] + CentroIA::revisarReglas($p);
    }

    /**
     * Limpieza final, lo automático y el resumen. Una ronda se cierra una sola vez; cancelada no aplica nada.
     * @param list<string> $avisos pasos que no se pudieron completar
     */
    public static function cerrar(Proyecto $p, int $id, bool $cancelada = false, array $avisos = []): array
    {
        $pid = (int)$p->id;
        $db = self::db();
        $previas = [];
        $mia = false;
        if ($id && self::disponible()) {
            $db->query("UPDATE ia_rondas SET estado = '" . ($cancelada ? 'cancelada' : 'terminada') . "', terminada_en = NOW() WHERE id = $id AND proyecto_id = $pid AND estado = 'en_curso'");
            $mia = $db->affected_rows === 1;
            if (!$mia) return ['success' => false, 'error' => 'Esa ronda ya terminó.'];
            $previas = json_decode((string)(self::filas("SELECT previas_json FROM ia_rondas WHERE id = $id")[0]['previas_json'] ?? ''), true) ?: [];
        }
        self::limpiar($p);
        $nuevas = $retiradas = 0;
        foreach ($mia ? self::pendientes($pid) : [] as $h => $ids) {
            $nuevas += count(array_diff($ids, $previas[$h] ?? []));
            if (!empty($previas[$h])) $retiradas += (int)self::filas('SELECT COUNT(*) n FROM ' . self::TABLAS[$h] . " WHERE proyecto_id = $pid AND estado = 'obsoleta' AND id IN (" . implode(',', array_map('intval', $previas[$h])) . ')')[0]['n'];
        }
        $auto = $mia && !$cancelada ? self::aplicarAutomaticas($p) : [];
        if ($auto) self::limpiar($p);
        $t = Decisiones::lista($p)['totales'];
        $r = ['nuevas' => $nuevas, 'retiradas' => $retiradas, 'automaticas' => count($auto), 'casos' => $t['casos'], 'seguras' => $t['seguras'], 'cancelada' => $cancelada,
            'avisos' => array_map(fn($a) => self::corto((string)$a, 200), array_slice(array_values($avisos), 0, 12))];
        if ($mia) $db->query("UPDATE ia_rondas SET resumen_json = '" . self::esc((string)json_encode($r, JSON_UNESCAPED_UNICODE)) . "', automaticas_json = " . ($auto ? "'" . self::esc((string)json_encode($auto)) . "'" : 'NULL') . " WHERE id = $id");
        return ['success' => true, 'ronda' => $id, 'texto' => self::texto($r)] + $r;
    }

    private static function limpiar(Proyecto $p): void
    {
        foreach ([Inconsistencias::class, AnalisisMateriales::class] as $c) $c::retirarInaplicables($p);
    }

    /** «12 nuevas, 34 retiradas, 5 aplicadas solas, 18 casos por decidir» */
    public static function texto(array $r): string
    {
        $n = fn(int $c, string $uno, string $varios) => "$c " . ($c === 1 ? $uno : $varios);
        $out = [$n((int)$r['nuevas'], 'nueva', 'nuevas'), $n((int)$r['retiradas'], 'retirada', 'retiradas')];
        if ($r['automaticas']) $out[] = $n((int)$r['automaticas'], 'aplicada sola', 'aplicadas solas');
        $out[] = $n((int)$r['casos'], 'caso por decidir', 'casos por decidir');
        return implode(', ', $out);
    }

    /** @return list<int> ids de auditoría de lo aplicado: con ellos se deshace */
    private static function aplicarAutomaticas(Proyecto $p): array
    {
        $pid = (int)$p->id;
        $items = array_filter(CentroIA::pendientes($p)['items'], fn($x) => $x['resoluble'] && $x['riesgo'] === 'auto' && RiesgoIA::permitido($x['accion'], 'auto'));
        if (!$items) return [];
        // Dos propuestas sobre el mismo dato son una decisión: no la toma la ronda
        $veces = array_count_values(array_map([Decisiones::class, 'dato'], $items));
        $items = array_slice(array_filter($items, fn($x) => $veces[Decisiones::dato($x)] === 1), 0, self::MAX_AUTO);
        $desde = (int)(self::filas("SELECT COALESCE(MAX(id), 0) m FROM auditoria_cambios WHERE proyecto_id = $pid")[0]['m'] ?? 0);
        $hechas = [];
        Auditoria::$automatico = true;
        try {
            foreach ($items as $x) if (CentroIA::aceptar($p, $x['herramienta'], $x['id'])[0]) $hechas[$x['herramienta'] . ':' . $x['id']] = true;
        } finally {
            Auditoria::$automatico = false;
        }
        if (!$hechas) return [];
        $ids = [];
        foreach (self::filas("SELECT id, herramienta, referencia_id FROM auditoria_cambios WHERE proyecto_id = $pid AND id > $desde AND evento = 'aplicado' AND resumen LIKE '" . Auditoria::AUTOMATICO . "%'") as $a) {
            if (isset($hechas[$a['herramienta'] . ':' . $a['referencia_id']])) $ids[] = (int)$a['id'];
        }
        return $ids;
    }

    /** Deshace lo que esa ronda aplicó sola; cada acción deshecha deja de ser automática (alRevertir) */
    public static function deshacerAutomaticas(Proyecto $p, int $id): array
    {
        $pid = (int)$p->id;
        $f = self::disponible() ? (self::filas("SELECT iniciada, automaticas_json FROM ia_rondas WHERE id = $id AND proyecto_id = $pid")[0] ?? null) : null;
        $ids = $f ? (json_decode((string)$f['automaticas_json'], true) ?: []) : [];
        if (!$ids) return ['success' => false, 'error' => 'Esa ronda no aplicó nada sola.'];
        $r = TandaIA::aplicar($p, $f['iniciada'], $ids);
        if (!$r['revertidos'] && !$r['fallos']) return ['success' => false, 'error' => 'Esos cambios ya se habían deshecho.'];
        if (!$r['fallos']) self::db()->query("UPDATE ia_rondas SET automaticas_deshechas = NOW() WHERE id = $id");
        return ['success' => true, 'mensaje' => $r['revertidos'] . ' cambio(s) automático(s) deshecho(s). Esas acciones vuelven a pedir tu clic.' . ($r['fallos'] ? ' ' . count($r['fallos']) . ' no se pudieron: ' . $r['fallos'][0]['motivo'] : '')] + $r;
    }

    /** Si se deshace algo que se aplicó solo, esa acción vuelve a «Simple»: la confianza se perdió */
    public static function alRevertir(int $pid, string $herramienta, int $ref): void
    {
        $a = self::filas("SELECT accion, resumen FROM auditoria_cambios WHERE proyecto_id = $pid AND herramienta = '" . self::esc($herramienta) . "' AND referencia_id = $ref AND evento = 'aplicado' ORDER BY id DESC LIMIT 1")[0] ?? null;
        if ($a && str_starts_with($a['resumen'], Auditoria::AUTOMATICO) && RiesgoIA::nivel($pid, $a['accion']) === 'auto') RiesgoIA::fijar($pid, $a['accion'], 'simple');
    }

    /** Última ronda terminada o cancelada, con su texto y si aún se puede deshacer lo automático */
    public static function ultima(int $pid): ?array
    {
        if (!self::disponible()) return null;
        $f = self::filas("SELECT id, usuario, estado, terminada_en, resumen_json, automaticas_json, automaticas_deshechas FROM ia_rondas WHERE proyecto_id = $pid AND resumen_json IS NOT NULL ORDER BY id DESC LIMIT 1")[0] ?? null;
        if (!$f) return null;
        $r = json_decode((string)$f['resumen_json'], true) ?: [];
        return ['id' => (int)$f['id'], 'usuario' => $f['usuario'], 'estado' => $f['estado'], 'fecha' => $f['terminada_en'], 'texto' => self::texto($r), 'deshacer' => $f['automaticas_json'] !== null && $f['automaticas_deshechas'] === null] + $r;
    }
}
