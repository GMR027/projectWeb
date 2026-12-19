<?php

namespace Classes;

use Model\Proyecto;

/**
 * Reporte ejecutivo del día de un proyecto: actividades de hoy, atrasadas, restricciones activas,
 * recordatorios, materiales (envíos vencidos, submittals rechazados, entregas vencidas), punch list,
 * órdenes de cambio, RFI, riesgos altos, contratos/equipo por vencer, clima guardado y semáforo.
 *
 * Lo usan:
 *  - el comando /reporte del bot de Telegram (texto con botones y PDF ejecutivo);
 *  - el resumen matutino de ResumenObra (texto con opción 'matutino' => true; vacío si no hay nada relevante);
 *  - el PDF de una página (Pdf::generar) para descargar desde Telegram.
 * No consulta la red: el clima sale de clima_dias si ya está guardado.
 */
class ReporteEjecutivo
{
    use AccesoDb;

    private const MAX_LISTA = 8;
    private const MAX_HOY = 6;
    private const MAX_ATRASADAS = 4;
    private const MAX_RESTRICCIONES = 4;
    private const MAX_RECORDATORIOS = 4;
    private const MAX_MATERIALES = 4;
    private const MAX_PUNCH = 4;
    private const MAX_CAMBIOS = 3;
    private const MAX_RIESGOS = 3;
    private const MAX_CONTRATOS = 3;
    private const MAX_EQUIPO = 3;
    private const ICONOS = ['ok' => '🟢', 'aviso' => '🟠', 'critico' => '🔴'];

    /** Datos del reporte para un proyecto y día (por defecto hoy) */
    public static function datos(Proyecto $p, ?string $fecha = null): array
    {
        $pid = (int)$p->id;
        $hoy = $fecha ?: date('Y-m-d');
        $en7 = date('Y-m-d', strtotime("$hoy +7 days"));
        $lim = self::MAX_LISTA;
        $cuenta = fn(string $sql) => (int)(self::filas($sql)[0]['n'] ?? 0);

        // ---- actividades de hoy y atrasadas ----
        $hoyN = $cuenta("SELECT COUNT(*) n FROM actividades a JOIN partidas pa ON pa.id = a.partida_id
            WHERE pa.proyecto_id = $pid AND a.hito = 0 AND a.progreso < 100 AND a.fecha_inicio <= '$hoy' AND a.fecha_fin >= '$hoy'");
        $hoyItems = $hoyN ? self::filas("SELECT a.id, a.codigo, a.nombre, a.progreso, a.fecha_inicio, a.fecha_fin
            FROM actividades a JOIN partidas pa ON pa.id = a.partida_id
            WHERE pa.proyecto_id = $pid AND a.hito = 0 AND a.progreso < 100 AND a.fecha_inicio <= '$hoy' AND a.fecha_fin >= '$hoy'
            ORDER BY a.fecha_fin, a.id LIMIT $lim") : [];

        $atrN = $cuenta("SELECT COUNT(*) n FROM actividades a JOIN partidas pa ON pa.id = a.partida_id
            WHERE pa.proyecto_id = $pid AND a.hito = 0 AND a.progreso < 100 AND a.fecha_fin < '$hoy'");
        $atrItems = $atrN ? self::filas("SELECT a.id, a.codigo, a.nombre, a.progreso, a.fecha_inicio, a.fecha_fin
            FROM actividades a JOIN partidas pa ON pa.id = a.partida_id
            WHERE pa.proyecto_id = $pid AND a.hito = 0 AND a.progreso < 100 AND a.fecha_fin < '$hoy'
            ORDER BY a.fecha_fin, a.id LIMIT $lim") : [];
        $hoyDt = new \DateTimeImmutable($hoy);
        foreach ($atrItems as &$a) {
            $a['dias_atraso'] = max(1, (int)$hoyDt->diff(new \DateTimeImmutable((string)$a['fecha_fin']))->days);
        }
        unset($a);

        // ---- restricciones activas (urgentes primero) ----
        $restTotal = $cuenta("SELECT COUNT(*) n FROM restricciones r JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid AND r.estado = 'activa'");
        $restUrg = $cuenta("SELECT COUNT(DISTINCT r.id) n FROM restricciones r JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid AND r.estado = 'activa' AND a.progreso < 100 AND a.fecha_inicio <= '$en7'");
        $restItems = $restTotal ? self::filas("SELECT r.id, r.codigo, r.descripcion, r.fecha_limite, t.nombre AS tipo,
                a.codigo AS act_codigo, a.nombre AS act_nombre, (a.progreso < 100 AND a.fecha_inicio <= '$en7') AS urgente
            FROM restricciones r
            JOIN tipos_restriccion t ON t.id = r.tipo_id
            JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas pa ON pa.id = a.partida_id
            WHERE pa.proyecto_id = $pid AND r.estado = 'activa'
            ORDER BY urgente DESC, (r.fecha_limite IS NULL), r.fecha_limite, r.id LIMIT $lim") : [];
        foreach ($restItems as &$r) {
            $r['urgente'] = (bool)$r['urgente'];
            $r['vencida'] = $r['fecha_limite'] && $r['fecha_limite'] < $hoy;
        }
        unset($r);

        // ---- recordatorios de restricciones de hoy o atrasados ----
        $recQ = "FROM restriccion_recordatorios rr
            JOIN restricciones r ON r.id = rr.restriccion_id
            JOIN tipos_restriccion t ON t.id = r.tipo_id
            JOIN actividades a ON a.id = r.actividad_id
            JOIN partidas pa ON pa.id = a.partida_id
            WHERE pa.proyecto_id = $pid AND r.estado = 'activa' AND rr.fecha <= '$hoy'";
        $recN = $cuenta("SELECT COUNT(*) n $recQ");
        $recItems = $recN ? self::filas("SELECT rr.fecha, rr.mensaje, r.descripcion, t.nombre AS tipo, a.codigo AS act_codigo, a.nombre AS act_nombre
            $recQ ORDER BY rr.fecha ASC, rr.id ASC LIMIT $lim") : [];

        // ---- materiales: envíos de submittal vencidos, submittals rechazados y entregas vencidas ----
        $matEnvios = $cuenta("SELECT COUNT(*) n FROM msr_items i WHERE i.proyecto_id = $pid AND i.status = 'P'
            AND i.fecha_envio_real IS NULL AND i.fecha_envio_requerida IS NOT NULL AND i.fecha_envio_requerida < '$hoy'");
        $matRech = $cuenta("SELECT COUNT(*) n FROM submittals s WHERE s.proyecto_id = $pid AND s.estatus = 'rechazado'");
        $matEntregas = $cuenta("SELECT COUNT(*) n FROM msr_items i WHERE i.proyecto_id = $pid
            AND i.fecha_entrega_real IS NULL AND i.fecha_entrega_prog IS NOT NULL AND i.fecha_entrega_prog < '$hoy'");
        $matItems = [];
        foreach (self::filas("SELECT m.nombre AS material, i.fecha_envio_requerida AS fecha
            FROM msr_items i JOIN materiales m ON m.id = i.material_id
            WHERE i.proyecto_id = $pid AND i.status = 'P' AND i.fecha_envio_real IS NULL
              AND i.fecha_envio_requerida IS NOT NULL AND i.fecha_envio_requerida < '$hoy'
            ORDER BY i.fecha_envio_requerida, i.id LIMIT $lim") as $m) {
            $matItems[] = ['tipo' => 'envio', 'etiqueta' => 'envío de submittal vencido', 'detalle' => (string)$m['material'], 'fecha' => (string)$m['fecha']];
        }
        foreach (self::filas("SELECT s.numero_submittal, s.fecha FROM submittals s
            WHERE s.proyecto_id = $pid AND s.estatus = 'rechazado' ORDER BY s.fecha DESC, s.id DESC LIMIT $lim") as $s) {
            $matItems[] = ['tipo' => 'rechazado', 'etiqueta' => 'submittal rechazado', 'detalle' => 'Submittal ' . ($s['numero_submittal'] ?: 's/n'), 'fecha' => (string)$s['fecha']];
        }
        foreach (self::filas("SELECT m.nombre AS material, i.fecha_entrega_prog AS fecha
            FROM msr_items i JOIN materiales m ON m.id = i.material_id
            WHERE i.proyecto_id = $pid AND i.fecha_entrega_real IS NULL AND i.fecha_entrega_prog IS NOT NULL AND i.fecha_entrega_prog < '$hoy'
            ORDER BY i.fecha_entrega_prog, i.id LIMIT $lim") as $m) {
            $matItems[] = ['tipo' => 'entrega', 'etiqueta' => 'entrega vencida', 'detalle' => (string)$m['material'], 'fecha' => (string)$m['fecha']];
        }
        $matTotal = $matEnvios + $matRech + $matEntregas;

        // ---- punch list abierto (abierto / en proceso) ----
        $pq = self::filas("SELECT COUNT(*) pendientes,
                COALESCE(SUM(severidad IN ('alta','critica')), 0) graves,
                COALESCE(SUM(severidad = 'critica'), 0) criticos,
                COALESCE(SUM(fecha_limite IS NOT NULL AND fecha_limite < '$hoy'), 0) vencidos
            FROM punch_items WHERE proyecto_id = $pid AND estado IN ('abierto','en_proceso')")[0] ?? [];
        $punch = ['pendientes' => (int)($pq['pendientes'] ?? 0), 'graves' => (int)($pq['graves'] ?? 0),
            'criticos' => (int)($pq['criticos'] ?? 0), 'vencidos' => (int)($pq['vencidos'] ?? 0), 'items' => []];
        if ($punch['pendientes']) {
            $punch['items'] = self::filas("SELECT i.id, i.titulo, i.severidad, i.estado, i.ubicacion, i.responsable, i.contratista, i.fecha_limite
                FROM punch_items i WHERE i.proyecto_id = $pid AND i.estado IN ('abierto','en_proceso')
                ORDER BY FIELD(i.severidad,'critica','alta','media','baja'), (i.fecha_limite IS NULL), i.fecha_limite, i.id LIMIT $lim");
            foreach ($punch['items'] as &$x) $x['vencido'] = $x['fecha_limite'] && $x['fecha_limite'] < $hoy;
            unset($x);
        }

        // ---- órdenes de cambio por decidir ----
        $cambiosN = $cuenta("SELECT COUNT(*) n FROM ordenes_cambio WHERE proyecto_id = $pid AND estado IN ('borrador','solicitada')");
        $cambiosItems = $cambiosN ? self::filas("SELECT id, numero, titulo, estado, impacto_dias, impacto_costo
            FROM ordenes_cambio WHERE proyecto_id = $pid AND estado IN ('borrador','solicitada')
            ORDER BY FIELD(estado,'solicitada','borrador'), fecha, id LIMIT $lim") : [];

        // ---- otros indicadores ----
        $rfi = Rfi::disponible() ? Rfi::resumen($pid) : ['abierto' => 0, 'vencidos' => 0, 'bloqueando' => 0, 'total' => 0];
        $riesgosTodos = Riesgos::disponible() ? Riesgos::rojosAbiertos($pid) : [];
        $riesgos = ['total' => count($riesgosTodos), 'items' => array_slice($riesgosTodos, 0, $lim)];
        $contratos = Contratos::disponible() ? Contratos::porVencer($pid) : [];
        $servicios = Equipo::disponible() ? Equipo::serviciosProximos($pid) : [];

        // ---- clima guardado (sin red) y semáforo ----
        $clima = null;
        if ($cd = self::filas("SELECT * FROM clima_dias WHERE proyecto_id = $pid AND fecha = '$hoy'")[0] ?? null) {
            $cond = Clima::condicion($cd);
            $clima = ['resumen' => ClimaAuto::resumen($cd), 'alerta' => (bool)$cond, 'condicion' => $cond ?: ''];
        }
        $sem = Salud::semaforo($p);

        $relevante = $hoyN > 0 || $atrN > 0 || $restUrg > 0 || $recN > 0 || $punch['graves'] > 0 || $punch['vencidos'] > 0
            || $matTotal > 0 || ($rfi['abierto'] ?? 0) > 0 || $cambiosN > 0 || count($riesgosTodos) > 0
            || count($contratos) > 0 || count($servicios) > 0;

        return [
            'fecha' => $hoy,
            'nivel' => $sem['nivel'],
            'semaforo' => $sem,
            'clima' => $clima,
            'relevante' => $relevante,
            'hoy' => ['total' => $hoyN, 'items' => $hoyItems],
            'atrasadas' => ['total' => $atrN, 'items' => $atrItems],
            'restricciones' => ['total' => $restTotal, 'urgentes' => $restUrg, 'items' => $restItems],
            'recordatorios' => ['total' => $recN, 'items' => $recItems],
            'materiales' => ['envios' => $matEnvios, 'rechazados' => $matRech, 'entregas' => $matEntregas, 'total' => $matTotal, 'items' => $matItems],
            'punch' => $punch,
            'cambios' => ['total' => $cambiosN, 'items' => $cambiosItems],
            'rfi' => $rfi,
            'riesgos' => $riesgos,
            'contratos' => $contratos,
            'equipo' => $servicios,
        ];
    }

    /**
     * Texto HTML para Telegram. Con ['matutino' => true] omite secciones vacías y devuelve '' si no hay nada relevante.
     */
    public static function texto(Proyecto $p, array $opciones = []): string
    {
        $matutino = !empty($opciones['matutino']);
        $d = self::datos($p);
        if ($matutino && !$d['relevante']) return '';

        $h = fn($t) => Telegram::h((string)$t);
        $ico = self::ICONOS;
        $nivel = $d['nivel'];
        $t = ($matutino ? '🌅 <b>Resumen de la mañana · ' : '📊 <b>Reporte ejecutivo · ') . $h($p->nombre) . '</b>';
        $t .= "\n" . ClimaAuto::fechaLarga($d['fecha']) . ' · ' . $ico[$nivel] . ' ' . $h(Salud::NIVELES[$nivel] ?? $nivel);
        if ($d['clima']) $t .= "\n🌤 " . $h($d['clima']['resumen']) . ($d['clima']['alerta'] ? ' ⚠ puede afectar el exterior' : '');

        // Actividades de hoy
        if ($d['hoy']['total']) {
            $t .= "\n\n📅 <b>Actividades de hoy ({$d['hoy']['total']})</b>";
            $i = 0;
            foreach ($d['hoy']['items'] as $a) {
                if (++$i > self::MAX_HOY) { $t .= "\n… y " . max(0, $d['hoy']['total'] - self::MAX_HOY) . ' más'; break; }
                $t .= "\n• " . $h(self::corto(trim($a['codigo'] . ' ' . $a['nombre']), 100)) . ' — <b>' . (int)$a['progreso'] . '%</b>';
            }
        } elseif (!$matutino) {
            $t .= "\n\n📅 <b>Actividades de hoy</b>\nSin actividades programadas para hoy.";
        }

        // Atrasadas
        if ($d['atrasadas']['total']) {
            $t .= "\n\n⚠️ <b>Atrasadas ({$d['atrasadas']['total']})</b>";
            $i = 0;
            foreach ($d['atrasadas']['items'] as $a) {
                if (++$i > self::MAX_ATRASADAS) { $t .= "\n… y " . max(0, $d['atrasadas']['total'] - self::MAX_ATRASADAS) . ' más'; break; }
                $t .= "\n• " . $h(self::corto(trim($a['codigo'] . ' ' . $a['nombre']), 90)) . ' — <b>' . (int)$a['progreso'] . '%</b>'
                    . ' (debía terminar ' . date('d/m', strtotime((string)$a['fecha_fin'])) . ' · ' . (int)$a['dias_atraso'] . ' día(s))';
            }
        } elseif (!$matutino) {
            $t .= "\n\n⚠️ <b>Atrasadas</b>\nNinguna.";
        }

        // Restricciones activas
        if ($d['restricciones']['total']) {
            $r = $d['restricciones'];
            $t .= "\n\n🚧 <b>Restricciones activas ({$r['total']})</b>" . ($r['urgentes'] ? " · {$r['urgentes']} urgente(s) para los próximos 7 días" : '');
            $i = 0;
            foreach ($r['items'] as $x) {
                if (++$i > self::MAX_RESTRICCIONES) { $t .= "\n… y " . max(0, $r['total'] - self::MAX_RESTRICCIONES) . ' más'; break; }
                $linea = '• ' . $h(self::corto(trim(($x['act_codigo'] ? $x['act_codigo'] . ' ' : '') . $x['act_nombre']), 70)) . ' · ' . $h($x['tipo']);
                $desc = trim((string)$x['descripcion']);
                if ($desc !== '') $linea .= ' — ' . $h(self::corto($desc, 90));
                if ($x['fecha_limite']) {
                    $linea .= $x['vencida'] ? ' (límite vencido ' . date('d/m', strtotime((string)$x['fecha_limite'])) . ')' : ' (límite ' . date('d/m', strtotime((string)$x['fecha_limite'])) . ')';
                }
                $t .= "\n" . $linea;
            }
        } elseif (!$matutino) {
            $t .= "\n\n🚧 <b>Restricciones activas</b>\nSin restricciones activas.";
        }

        // Recordatorios de restricciones
        if ($d['recordatorios']['total']) {
            $t .= "\n\n🔔 <b>Recordatorios de restricciones ({$d['recordatorios']['total']})</b>";
            $i = 0;
            foreach ($d['recordatorios']['items'] as $rr) {
                if (++$i > self::MAX_RECORDATORIOS) { $t .= "\n… y " . max(0, $d['recordatorios']['total'] - self::MAX_RECORDATORIOS) . ' más'; break; }
                $t .= "\n• " . date('d/m', strtotime((string)$rr['fecha'])) . ' · ' . $h($rr['tipo'])
                    . ($rr['act_codigo'] ? ' · ' . $h(self::corto(trim($rr['act_codigo'] . ' ' . $rr['act_nombre']), 70)) : '')
                    . ' — ' . $h(self::corto((string)($rr['mensaje'] ?: $rr['descripcion']), 90));
            }
        }

        // Materiales
        if ($d['materiales']['total']) {
            $m = $d['materiales'];
            $partes = [];
            if ($m['envios']) $partes[] = "{$m['envios']} envío(s) de submittal vencido(s)";
            if ($m['rechazados']) $partes[] = "{$m['rechazados']} submittal(es) rechazado(s)";
            if ($m['entregas']) $partes[] = "{$m['entregas']} entrega(s) vencida(s)";
            $t .= "\n\n📦 <b>Materiales</b>: " . $h(implode(' · ', $partes));
            $i = 0;
            foreach ($m['items'] as $x) {
                if (++$i > self::MAX_MATERIALES) { $t .= "\n… y " . max(0, $m['total'] - self::MAX_MATERIALES) . ' más'; break; }
                $t .= "\n• " . $h(self::corto((string)$x['detalle'], 90)) . ' — ' . $h($x['etiqueta'])
                    . ($x['fecha'] ? ' ' . date('d/m', strtotime((string)$x['fecha'])) : '');
            }
        } elseif (!$matutino) {
            $t .= "\n\n📦 <b>Materiales</b>\nSin envíos vencidos ni submittals rechazados.";
        }

        // Punch list
        if ($d['punch']['pendientes']) {
            $pu = $d['punch'];
            $t .= "\n\n🔧 <b>Punch list ({$pu['pendientes']} pendiente(s))</b>";
            $extra = [];
            if ($pu['graves']) $extra[] = "{$pu['graves']} grave(s)";
            if ($pu['criticos']) $extra[] = "{$pu['criticos']} crítico(s)";
            if ($pu['vencidos']) $extra[] = "{$pu['vencidos']} vencido(s)";
            if ($extra) $t .= ' · ' . $h(implode(' · ', $extra));
            $i = 0;
            foreach ($pu['items'] as $x) {
                if (++$i > self::MAX_PUNCH) { $t .= "\n… y " . max(0, $pu['pendientes'] - self::MAX_PUNCH) . ' más'; break; }
                $linea = '• ' . $h(self::corto((string)$x['titulo'], 90)) . ' — ' . $h(Punch::SEVERIDADES[$x['severidad']] ?? $x['severidad']);
                if ($x['ubicacion']) $linea .= ' · ' . $h(self::corto((string)$x['ubicacion'], 40));
                if ($x['fecha_limite']) {
                    $linea .= $x['vencido'] ? ' · ⚠ vencido ' . date('d/m', strtotime((string)$x['fecha_limite'])) : ' · vence ' . date('d/m', strtotime((string)$x['fecha_limite']));
                }
                $t .= "\n" . $linea;
            }
        } elseif (!$matutino) {
            $t .= "\n\n🔧 <b>Punch list</b>\nSin pendientes abiertos.";
        }

        // Órdenes de cambio por decidir
        if ($d['cambios']['total']) {
            $t .= "\n\n📝 <b>Órdenes de cambio por decidir ({$d['cambios']['total']})</b>";
            $i = 0;
            foreach ($d['cambios']['items'] as $c) {
                if (++$i > self::MAX_CAMBIOS) { $t .= "\n… y " . max(0, $d['cambios']['total'] - self::MAX_CAMBIOS) . ' más'; break; }
                $t .= "\n• " . $h(self::corto(trim(($c['numero'] ?: 'OC #' . $c['id']) . ' ' . $c['titulo']), 100))
                    . ' — ' . $h($c['estado']) . ((int)$c['impacto_dias'] ? ' · +' . (int)$c['impacto_dias'] . ' día(s)' : '');
            }
        }

        // RFI
        if (!empty($d['rfi']['abierto'])) {
            $t .= "\n\n❓ <b>{$d['rfi']['abierto']} RFI abierto(s)</b>"
                . (!empty($d['rfi']['vencidos']) ? " · {$d['rfi']['vencidos']} vencido(s)" : '')
                . (!empty($d['rfi']['bloqueando']) ? " · {$d['rfi']['bloqueando']} bloqueando actividad(es)" : '') . '.';
        }

        // Riesgos altos abiertos
        if ($d['riesgos']['total']) {
            $t .= "\n\n⚠️ <b>{$d['riesgos']['total']} riesgo(s) alto(s)</b> en el registro";
            foreach (array_slice($d['riesgos']['items'], 0, self::MAX_RIESGOS) as $r) {
                $t .= "\n• " . $h(self::corto((string)$r['titulo'], 100)) . (!empty($r['fecha_compromiso']) ? ' — ' . date('d/m', strtotime((string)$r['fecha_compromiso'])) : '');
            }
            if ($d['riesgos']['total'] > self::MAX_RIESGOS) $t .= "\n… y " . ($d['riesgos']['total'] - self::MAX_RIESGOS) . ' más';
        }

        // Contratos, fianzas, seguros y licencias por vencer
        if ($d['contratos']) {
            $t .= "\n\n📄 <b>" . count($d['contratos']) . ' contrato(s), fianza(s) o seguro(s) por vencer</b>';
            $i = 0;
            foreach ($d['contratos'] as $c) {
                if (++$i > self::MAX_CONTRATOS) { $t .= "\n… y " . (count($d['contratos']) - self::MAX_CONTRATOS) . ' más'; break; }
                $dias = (int)($c['dias'] ?? 0);
                $t .= "\n• " . $h(self::corto(trim(($c['numero'] ? $c['numero'] . ' · ' : '') . ($c['contraparte'] ?: (Contratos::TIPOS[$c['tipo']] ?? 'Registro'))), 90))
                    . ' — ' . ($dias < 0 ? '<b>vencido hace ' . abs($dias) . ' día(s)</b>' : 'vence en ' . $dias . ' día(s)');
            }
        }

        // Equipo con servicio próximo
        if ($d['equipo']) {
            $t .= "\n\n🛠 <b>" . count($d['equipo']) . ' equipo(s) con servicio próximo</b>';
            $i = 0;
            foreach ($d['equipo'] as $e) {
                if (++$i > self::MAX_EQUIPO) { $t .= "\n… y " . (count($d['equipo']) - self::MAX_EQUIPO) . ' más'; break; }
                $t .= "\n• " . $h(self::corto((string)$e['nombre'], 90)) . (!empty($e['proximo_servicio'])
                    ? ' — ' . date('d/m', strtotime((string)$e['proximo_servicio'])) : ' — por horas');
            }
        }

        $t .= "\n\n" . $ico[$nivel] . ' Semáforo: <b>' . $h(Salud::NIVELES[$nivel] ?? $nivel) . '</b>';
        $t .= $matutino
            ? "\n<i>Reporta avance con /avance o mira el detalle en la web.</i>"
            : "\n<i>Pide el PDF con /reporte pdf o mira el detalle en la web.</i>";
        return self::limitar($t);
    }

    /** Recorta un mensaje largo sin partir una etiqueta HTML (corta en un salto de línea) */
    private static function limitar(string $t, int $max = 3900): string
    {
        if (mb_strlen($t) <= $max) return $t;
        $corte = mb_substr($t, 0, $max - 40);
        $nl = mb_strrpos($corte, "\n");
        if ($nl !== false && $nl > (int)($max * 0.6)) $corte = mb_substr($corte, 0, $nl);
        else $corte = strip_tags($corte);
        return rtrim($corte) . "\n… <i>recortado; pide el PDF con /reporte pdf</i>";
    }

    /** PDF ejecutivo de una página con los mismos datos (para /reporte pdf y el botón del chat) */
    public static function pdf(Proyecto $p): string
    {
        $d = self::datos($p);
        $e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $fecha = fn($f) => $f ? date('d/m/Y', strtotime((string)$f)) : '—';
        $nivel = $d['nivel'];

        $vacio = fn(string $t) => '<p class="vacio">' . $e($t) . '</p>';
        $tabla = function (array $cab, array $filas) use ($e): string {
            if (!$filas) return '';
            $out = '<table><thead><tr>';
            foreach ($cab as $c) $out .= '<th>' . $e($c) . '</th>';
            $out .= '</tr></thead><tbody>';
            foreach ($filas as $fila) {
                $out .= '<tr>';
                foreach ($fila as $celda) $out .= '<td>' . $e($celda) . '</td>';
                $out .= '</tr>';
            }
            return $out . '</tbody></table>';
        };

        $html = '<html><head><meta charset="utf-8"><style>'
            . 'body{font-family:DejaVu Sans;font-size:9px;color:#111}'
            . 'h1{font-size:17px;margin:0 0 2px}h2{font-size:10px;color:#555;margin:0 0 10px;font-weight:normal}'
            . 'h3{font-size:11px;border-bottom:1px solid #999;padding-bottom:2px;margin:12px 0 5px;color:#222}'
            . 'table{width:100%;border-collapse:collapse;margin:0 0 6px}'
            . 'th,td{border:1px solid #bbb;padding:2px 4px;text-align:left;vertical-align:top;font-size:8.5px}'
            . 'th{background:#e8ecf1}'
            . 'table.kpis{border-collapse:separate;border-spacing:4px 0;margin:6px 0 8px}'
            . 'table.kpis td{border:1px solid #ccc;padding:5px 6px;width:16.6%}'
            . 'table.kpis b{font-size:15px;display:block}table.kpis small{color:#555;font-size:7.5px;display:block}'
            . '.vacio{color:#777;margin:2px 0 6px}.clima{margin:4px 0 0}'
            . '</style></head><body>';

        $html .= '<h1>Reporte ejecutivo · ' . $e($p->nombre) . '</h1>'
            . '<h2>' . $e(ClimaAuto::fechaLarga($d['fecha'])) . ' · Semáforo: ' . $e(Salud::NIVELES[$nivel] ?? $nivel)
            . ' · generado el ' . date('d/m/Y H:i') . '</h2>';
        if ($d['clima']) {
            $html .= '<p class="clima">Clima: ' . $e($d['clima']['resumen']) . ($d['clima']['alerta'] ? ' — puede afectar trabajos de exterior' : '') . '</p>';
        }

        $kpi = fn(string $valor, string $titulo, string $detalle = '') => '<td><b>' . $e($valor) . '</b>' . $e($titulo)
            . ($detalle !== '' ? '<small>' . $e($detalle) . '</small>' : '') . '</td>';
        $html .= '<table class="kpis"><tr>'
            . $kpi((string)$d['hoy']['total'], 'Actividades de hoy')
            . $kpi((string)$d['atrasadas']['total'], 'Atrasadas')
            . $kpi((string)$d['restricciones']['total'], 'Restricciones activas', "{$d['restricciones']['urgentes']} urgente(s)")
            . $kpi((string)$d['materiales']['total'], 'Materiales con pendiente', "{$d['materiales']['envios']} envíos · {$d['materiales']['rechazados']} rechazados · {$d['materiales']['entregas']} entregas")
            . $kpi((string)$d['punch']['pendientes'], 'Punch pendientes', "{$d['punch']['graves']} graves · {$d['punch']['vencidos']} vencidos")
            . $kpi((string)($d['rfi']['abierto'] ?? 0), 'RFI abiertos', (string)($d['rfi']['vencidos'] ?? 0) . ' vencidos')
            . '</tr></table>';

        // Actividades de hoy
        $html .= '<h3>Actividades de hoy (' . $d['hoy']['total'] . ')</h3>';
        $html .= $tabla(['Código', 'Actividad', 'Avance', 'Inicio', 'Fin'], array_map(fn($a) => [
            $a['codigo'], $a['nombre'], (int)$a['progreso'] . '%', $fecha($a['fecha_inicio']), $fecha($a['fecha_fin']),
        ], $d['hoy']['items'])) ?: $vacio('Sin actividades programadas para hoy.');

        // Atrasadas
        $html .= '<h3>Atrasadas (' . $d['atrasadas']['total'] . ')</h3>';
        $html .= $tabla(['Código', 'Actividad', 'Avance', 'Debía terminar', 'Días'], array_map(fn($a) => [
            $a['codigo'], $a['nombre'], (int)$a['progreso'] . '%', $fecha($a['fecha_fin']), (string)$a['dias_atraso'],
        ], $d['atrasadas']['items'])) ?: $vacio('Ninguna actividad vencida sin terminar.');

        // Restricciones activas
        $html .= '<h3>Restricciones activas (' . $d['restricciones']['total'] . ' · ' . $d['restricciones']['urgentes'] . ' urgentes)</h3>';
        $html .= $tabla(['Actividad', 'Tipo', 'Descripción', 'Fecha límite', 'Urgente'], array_map(fn($r) => [
            trim(($r['act_codigo'] ? $r['act_codigo'] . ' ' : '') . $r['act_nombre']), $r['tipo'],
            self::corto((string)$r['descripcion'], 140), $fecha($r['fecha_limite']),
            $r['urgente'] ? ($r['vencida'] ? 'Sí (vencida)' : 'Sí') : 'No',
        ], $d['restricciones']['items'])) ?: $vacio('Sin restricciones activas.');

        if ($d['recordatorios']['total']) {
            $html .= '<h3>Recordatorios de restricciones (' . $d['recordatorios']['total'] . ')</h3>';
            $html .= $tabla(['Fecha', 'Tipo', 'Actividad', 'Mensaje'], array_map(fn($rr) => [
                $fecha($rr['fecha']), $rr['tipo'], trim($rr['act_codigo'] . ' ' . $rr['act_nombre']),
                self::corto((string)($rr['mensaje'] ?: $rr['descripcion']), 140),
            ], $d['recordatorios']['items']));
        }

        // Materiales
        $html .= '<h3>Materiales</h3>';
        $html .= $tabla(['Tipo', 'Detalle', 'Fecha'], array_map(fn($m) => [
            $m['etiqueta'], self::corto((string)$m['detalle'], 140), $fecha($m['fecha']),
        ], array_slice($d['materiales']['items'], 0, 12)));
        if (!$d['materiales']['items']) $html .= $vacio('Sin envíos vencidos ni submittals rechazados.');

        // Punch list
        $html .= '<h3>Punch list (' . $d['punch']['pendientes'] . ' pendientes · ' . $d['punch']['graves'] . ' graves)</h3>';
        $html .= $tabla(['Pendiente', 'Severidad', 'Ubicación', 'Fecha límite', 'Vencido'], array_map(fn($x) => [
            self::corto((string)$x['titulo'], 120), Punch::SEVERIDADES[$x['severidad']] ?? $x['severidad'],
            $x['ubicacion'], $fecha($x['fecha_limite']), $x['vencido'] ? 'Sí' : 'No',
        ], $d['punch']['items'])) ?: $vacio('Sin pendientes abiertos.');

        // Órdenes de cambio, RFI, riesgos, contratos y equipo
        if ($d['cambios']['total']) {
            $html .= '<h3>Órdenes de cambio por decidir (' . $d['cambios']['total'] . ')</h3>';
            $html .= $tabla(['Número', 'Título', 'Estado', 'Impacto (días)'], array_map(fn($c) => [
                $c['numero'] ?: 'OC #' . $c['id'], $c['titulo'], $c['estado'], (string)(int)$c['impacto_dias'],
            ], $d['cambios']['items']));
        }
        if (!empty($d['rfi']['abierto']) || !empty($d['rfi']['vencidos'])) {
            $html .= '<h3>RFI</h3><p>' . $e("{$d['rfi']['abierto']} abierto(s) · {$d['rfi']['vencidos']} vencido(s) · {$d['rfi']['bloqueando']} bloqueando actividad(es).") . '</p>';
        }
        if ($d['riesgos']['total']) {
            $html .= '<h3>Riesgos altos abiertos (' . $d['riesgos']['total'] . ')</h3>';
            $html .= $tabla(['Riesgo', 'Compromiso'], array_map(fn($r) => [
                self::corto((string)$r['titulo'], 140), $fecha($r['fecha_compromiso'] ?? ''),
            ], $d['riesgos']['items']));
        }
        if ($d['contratos']) {
            $html .= '<h3>Contratos, fianzas o seguros por vencer (' . count($d['contratos']) . ')</h3>';
            $html .= $tabla(['Tipo', 'Número', 'Contraparte', 'Vencimiento', 'Días'], array_map(fn($c) =>
                [Contratos::TIPOS[$c['tipo']] ?? $c['tipo'], $c['numero'], $c['contraparte'], $fecha($c['vencimiento'] ?? ''), (string)(int)($c['dias'] ?? 0)],
                array_slice($d['contratos'], 0, 12)));
        }
        if ($d['equipo']) {
            $html .= '<h3>Equipo con servicio próximo (' . count($d['equipo']) . ')</h3>';
            $html .= $tabla(['Equipo', 'Próximo servicio'], array_map(fn($x) =>
                [$x['nombre'], !empty($x['proximo_servicio']) ? $fecha($x['proximo_servicio']) : 'Por horas'],
                array_slice($d['equipo'], 0, 12)));
        }

        // Indicadores del semáforo que no están en verde
        $mal = array_values(array_filter($d['semaforo']['indicadores'] ?? [], fn($i) => ($i['nivel'] ?? '') !== 'ok'));
        $html .= '<h3>Semáforo: ' . $e(Salud::NIVELES[$nivel] ?? $nivel) . '</h3>';
        if ($mal) {
            $html .= $tabla(['Nivel', 'Indicador', 'Valor', 'Detalle'], array_map(fn($i) => [
                Salud::NIVELES[$i['nivel']] ?? $i['nivel'], $i['titulo'], (string)$i['valor'], self::corto((string)$i['detalle'], 160),
            ], $mal));
        } else {
            $html .= $vacio('Sin indicadores en ámbar o rojo.');
        }

        $html .= '</body></html>';
        return Pdf::generar($html, 'letter', 'portrait', ['marca' => $p, 'marca_herramienta' => 'reporte']);
    }
}
