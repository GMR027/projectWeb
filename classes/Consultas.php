<?php

namespace Classes;

use Model\Proyecto;

/**
 * Consultas predefinidas de solo lectura sobre un proyecto, para el chat «Asistente del proyecto». La IA elige cuáles ejecutar y con qué
 * parámetros (nunca escribe consultas libres) y redacta la respuesta con los datos devueltos. Cada resultado es compacto: [titulo, columnas, filas, nota].
 */
class Consultas
{
    use AccesoDb;

    private const LIMITE = 25;

    private static function esc(string $s): string
    {
        return self::db()->real_escape_string(str_replace(['%', '_'], ['\\%', '\\_'], mb_substr(trim($s), 0, 80)));
    }

    private static function lim($v): int
    {
        return max(1, min(self::LIMITE, (int)($v ?: self::LIMITE)));
    }

    private static function res(string $titulo, array $cols, array $filas, string $nota = ''): array
    {
        return ['titulo' => $titulo, 'columnas' => $cols, 'filas' => array_map(fn($f) => array_map(fn($c) => $c === null ? '' : (string)$c, array_values($f)), $filas), 'nota' => $nota];
    }

    public static function catalogo(): array
    {
        return [
            'resumen' => ['descripcion' => 'Resumen general del proyecto: fechas, avance, actividades completadas/atrasadas, restricciones, submittals y materiales pendientes.', 'parametros' => []],
            'actividades' => ['descripcion' => 'Lista de actividades. Filtros: estado (todas|atrasadas|en_curso|proximas|completadas|criticas|sin_iniciar), partida (texto), texto (palabra del nombre), dias (para proximas, por defecto 14), limite.', 'parametros' => ['estado', 'partida', 'texto', 'dias', 'limite']],
            'actividad' => ['descripcion' => 'Detalle de UNA actividad (por código como 3.2 o por palabras del nombre): fechas, avance, predecesoras, materiales, restricciones.', 'parametros' => ['codigo', 'texto']],
            'partidas' => ['descripcion' => 'Partidas con sus fechas, número de actividades y avance.', 'parametros' => []],
            'ruta_critica' => ['descripcion' => 'Actividades de la ruta crítica (holgura cero).', 'parametros' => ['limite']],
            'materiales' => ['descripcion' => 'Materiales. Filtros: filtro (todos|sin_comprar|sin_entrega|entrega_tarde|sin_submittal|comprados), texto, limite.', 'parametros' => ['filtro', 'texto', 'limite']],
            'submittals' => ['descripcion' => 'Submittals. Filtro: estatus (todos|pendientes|rechazados|aprobados), limite.', 'parametros' => ['estatus', 'limite']],
            'restricciones' => ['descripcion' => 'Restricciones activas de actividades, con su tipo y fecha. Filtro opcional: tipo (texto).', 'parametros' => ['tipo', 'limite']],
            'bitacora' => ['descripcion' => 'Entradas de bitácora recientes. Filtros: dias (por defecto 30), importancia (baja|media|alta|critica), texto.', 'parametros' => ['dias', 'importancia', 'texto', 'limite']],
            'reportes' => ['descripcion' => 'Reportes diarios recientes con sus comentarios.', 'parametros' => ['limite']],
            'obstaculos' => ['descripcion' => 'Obstáculos detectados: materiales que llegan tarde, submittals sin aprobar y restricciones activas, con severidad.', 'parametros' => ['limite']],
            'punch' => ['descripcion' => 'Pendientes de obra (punch list). Filtros: estado (abiertos|vencidos|cerrados|todos), texto, limite.', 'parametros' => ['estado', 'texto', 'limite']],
            'rfi' => ['descripcion' => 'RFI (solicitudes de información). Filtros: estado (abiertos|vencidos|cerrados|todos), texto, limite.', 'parametros' => ['estado', 'texto', 'limite']],
            'salud' => ['descripcion' => 'Salud del proyecto: semáforo con sus indicadores y cuántas actividades están en riesgo.', 'parametros' => []],
            'bloqueos' => ['descripcion' => 'Por qué no avanza una actividad o qué está detenido: restricciones activas, calidad, material sin aprobar, punch grave, RFI, permisos y predecesoras sin terminar. Con codigo o texto, solo esa actividad.', 'parametros' => ['codigo', 'texto', 'limite']],
            'curva_s' => ['descripcion' => 'Avance programado contra avance real de las últimas semanas (Curva S).', 'parametros' => ['semanas']],
            'decisiones' => ['descripcion' => 'Qué decidir hoy: actividades y materiales con propuestas de IA o pendientes de obra por resolver, de lo más urgente a lo menos, y por qué.', 'parametros' => []],
            'propuestas' => ['descripcion' => 'Propuestas de IA pendientes de aceptar o rechazar (inconsistencias y análisis de materiales), por severidad.', 'parametros' => []],
            'historial' => ['descripcion' => 'Últimos cambios aplicados o revertidos por las herramientas de IA.', 'parametros' => ['limite']],
        ];
    }

    /** Ejecuta una consulta del catálogo. Lanza \InvalidArgumentException si no existe */
    public static function ejecutar(Proyecto $p, string $nombre, array $a = []): array
    {
        if (!isset(self::catalogo()[$nombre])) throw new \InvalidArgumentException('Consulta no válida');
        $pid = (int)$p->id;
        $hoy = date('Y-m-d');
        $L = self::lim($a['limite'] ?? 0);
        $acts = fn() => Dependencias::actividades($pid);
        switch ($nombre) {
            case 'resumen':
                $todas = $acts();
                $n = count($todas);
                $comp = count(array_filter($todas, fn($x) => (int)$x['progreso'] >= 100));
                $atr = count(array_filter($todas, fn($x) => !(int)$x['hito'] && (int)$x['progreso'] < 100 && $x['fecha_fin'] < $hoy));
                $curva = CurvaS::calcular($p);
                $per = null;
                foreach ($curva['periodos'] ?? [] as $x) if ($x['inicio'] <= $hoy) $per = $x;
                $dep = Dependencias::datos($p);
                $c = fn(string $sql) => (int)(self::filas($sql)[0]['n'] ?? 0);
                return self::res('Resumen de ' . $p->nombre, ['Dato', 'Valor'], [
                    ['Fechas del proyecto', $p->fecha_inicio . ' a ' . $p->fecha_fin], ['Hoy', $hoy], ['Actividades', "$n ($comp completadas, $atr atrasadas)"], ['En ruta crítica', $dep['resumen']['criticas'] ?? 0],
                    ['Avance programado / real (semana actual)', $per ? $per['plan'] . '% / ' . ($per['real'] ?? 's/d') . '%' : 's/d'], ['Restricciones activas', $c("SELECT COUNT(*) n FROM restricciones r JOIN actividades a ON a.id = r.actividad_id JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid AND r.estado = 'activa'")],
                    ['Submittals en revisión', $c("SELECT COUNT(*) n FROM submittals WHERE proyecto_id = $pid AND estatus = 'enviado'")], ['Submittals rechazados', $c("SELECT COUNT(*) n FROM submittals WHERE proyecto_id = $pid AND estatus = 'rechazado'")],
                    ['Materiales sin entrega real', $c("SELECT COUNT(*) n FROM materiales WHERE proyecto_id = $pid AND fecha_entrega_real IS NULL")], ['Propuestas de IA pendientes', $c("SELECT COUNT(*) n FROM inconsistencias WHERE proyecto_id = $pid AND estado = 'pendiente'") + $c("SELECT COUNT(*) n FROM analisis_materiales_hallazgos WHERE proyecto_id = $pid AND estado = 'pendiente'")],
                ]);
            case 'actividades':
                $estado = in_array($a['estado'] ?? '', ['todas', 'atrasadas', 'en_curso', 'proximas', 'completadas', 'criticas', 'sin_iniciar'], true) ? $a['estado'] : 'todas';
                $dias = max(1, min(90, (int)($a['dias'] ?? 14)));
                $lista = $acts();
                $crit = [];
                if ($estado === 'criticas') foreach (Dependencias::datos($p)['actividades'] as $x) if ($x['critica']) $crit[$x['id']] = true;
                $parte = Voz::sinAcentos((string)($a['partida'] ?? ''));
                $txt = Voz::palabras((string)($a['texto'] ?? ''));
                $f = array_filter($lista, function ($x) use ($estado, $hoy, $dias, $crit, $parte, $txt) {
                    if ($parte !== '' && !str_contains(Voz::sinAcentos($x['partida_codigo'] . ' ' . $x['partida']), $parte)) return false;
                    if ($txt && count(array_intersect($txt, Voz::palabras($x['nombre']))) < 1) return false;
                    return match ($estado) {
                        'atrasadas' => !(int)$x['hito'] && (int)$x['progreso'] < 100 && $x['fecha_fin'] < $hoy,
                        'en_curso' => (int)$x['progreso'] < 100 && $x['fecha_inicio'] <= $hoy && $x['fecha_fin'] >= $hoy,
                        'proximas' => (int)$x['progreso'] < 100 && $x['fecha_inicio'] > $hoy && $x['fecha_inicio'] <= date('Y-m-d', strtotime("+$dias days")),
                        'completadas' => (int)$x['progreso'] >= 100,
                        'sin_iniciar' => (int)$x['progreso'] === 0,
                        'criticas' => isset($crit[$x['id']]),
                        default => true,
                    };
                });
                usort($f, fn($x, $y) => [$estado === 'atrasadas' ? $x['fecha_fin'] : $x['fecha_inicio'], $x['codigo']] <=> [$estado === 'atrasadas' ? $y['fecha_fin'] : $y['fecha_inicio'], $y['codigo']]);
                return self::res("Actividades ($estado)", ['Código', 'Actividad', 'Partida', 'Inicio', 'Fin', 'Avance'], array_map(fn($x) => [$x['codigo'], self::corto($x['nombre'], 80), $x['partida_codigo'], $x['fecha_inicio'], $x['fecha_fin'], $x['progreso'] . '%'], array_slice($f, 0, $L)), count($f) > $L ? 'Se muestran ' . $L . ' de ' . count($f) : 'Total: ' . count($f));
            case 'actividad':
                $lista = $acts();
                [$id, $motivo] = Voz::resolverActividad($lista, (string)($a['codigo'] ?? '') ?: (string)($a['texto'] ?? ''));
                if (!$id) return self::res('Actividad', ['Resultado'], [[$motivo ?: 'no encontrada']]);
                $x = $lista[$id];
                $preds = self::filas("SELECT a.codigo, a.nombre, d.tipo, d.retraso FROM actividad_dependencias d JOIN actividades a ON a.id = d.predecesora_id WHERE d.sucesora_id = $id");
                $mats = self::filas("SELECT m.nombre, m.compra, m.fecha_entrega_prog, m.fecha_entrega_real FROM actividad_materiales am JOIN materiales m ON m.id = am.material_id WHERE am.actividad_id = $id");
                $rest = self::filas("SELECT t.nombre tipo, r.descripcion, r.estado FROM restricciones r JOIN tipos_restriccion t ON t.id = r.tipo_id WHERE r.actividad_id = $id");
                $filas = [['Actividad', $x['codigo'] . ' ' . $x['nombre']], ['Partida', $x['partida_codigo'] . ' ' . $x['partida']], ['Fechas', $x['fecha_inicio'] . ' a ' . $x['fecha_fin'] . ' (' . $x['duracion_dias'] . ' d)'], ['Avance', $x['progreso'] . '% · ' . $x['status']], ['Fecha fija', (int)$x['fecha_fija'] ? 'sí' : 'no']];
                foreach ($preds as $d) $filas[] = ['Predecesora', "{$d['codigo']} {$d['nombre']} ({$d['tipo']}" . ($d['retraso'] ? ", {$d['retraso']} d" : '') . ')'];
                foreach ($mats as $m) $filas[] = ['Material', self::corto($m['nombre'], 60) . ' · compra ' . $m['compra'] . ' · entrega ' . ($m['fecha_entrega_real'] ? 'real ' . $m['fecha_entrega_real'] : ($m['fecha_entrega_prog'] ?: 'sin fecha'))];
                foreach ($rest as $r) $filas[] = ['Restricción ' . $r['estado'], $r['tipo'] . ': ' . self::corto($r['descripcion'], 120)];
                return self::res('Detalle de la actividad ' . $x['codigo'], ['Dato', 'Valor'], $filas);
            case 'partidas':
                $por = [];
                foreach ($acts() as $x) { $por[$x['partida_id']]['n'] = ($por[$x['partida_id']]['n'] ?? 0) + 1; $por[$x['partida_id']]['p'] = ($por[$x['partida_id']]['p'] ?? 0) + (int)$x['progreso']; $por[$x['partida_id']]['d'] = $x['partida_codigo'] . ' ' . $x['partida']; $por[$x['partida_id']]['i'] = min($por[$x['partida_id']]['i'] ?? '9999', $x['fecha_inicio']); $por[$x['partida_id']]['f'] = max($por[$x['partida_id']]['f'] ?? '0', $x['fecha_fin']); }
                return self::res('Partidas', ['Partida', 'Actividades', 'Avance medio', 'Inicio', 'Fin'], array_map(fn($x) => [self::corto($x['d'], 70), $x['n'], round($x['p'] / $x['n']) . '%', $x['i'], $x['f']], array_slice(array_values($por), 0, 40)));
            case 'ruta_critica':
                $c = array_filter(Dependencias::datos($p)['actividades'], fn($x) => $x['critica']);
                usort($c, fn($x, $y) => strcmp((string)$x['es'], (string)$y['es']));
                return self::res('Ruta crítica', ['Código', 'Actividad', 'Inicio', 'Fin', 'Avance'], array_map(fn($x) => [$x['codigo'], self::corto($x['nombre'], 80), $x['es'] ?? $x['inicio'], $x['ef'] ?? $x['fin'], $x['progreso'] . '%'], array_slice($c, 0, $L)), count($c) ? '' : 'No hay ruta crítica calculada (revisa que las dependencias estén en modo informativo o automático).');
            case 'materiales':
                $filtro = in_array($a['filtro'] ?? '', ['todos', 'sin_comprar', 'sin_entrega', 'entrega_tarde', 'sin_submittal', 'comprados'], true) ? $a['filtro'] : 'todos';
                $w = ["m.proyecto_id = $pid"];
                if ($filtro === 'sin_comprar') $w[] = "m.compra = 'pendiente'";
                if ($filtro === 'comprados') $w[] = "m.compra = 'comprado'";
                if ($filtro === 'sin_entrega') $w[] = 'm.fecha_entrega_real IS NULL';
                if ($filtro === 'entrega_tarde') $w[] = "m.fecha_entrega_real IS NULL AND m.fecha_entrega_prog IS NOT NULL AND EXISTS (SELECT 1 FROM actividad_materiales am JOIN actividades a ON a.id = am.actividad_id WHERE am.material_id = m.id AND a.fecha_inicio < m.fecha_entrega_prog)";
                if ($filtro === 'sin_submittal') $w[] = 'NOT EXISTS (SELECT 1 FROM submittal_materiales sm WHERE sm.material_id = m.id)';
                if (($a['texto'] ?? '') !== '') $w[] = "m.nombre LIKE '%" . self::esc((string)$a['texto']) . "%'";
                $r = self::filas('SELECT m.nombre, m.compra, m.fecha_compra_prog, m.fecha_entrega_prog, m.fecha_entrega_real FROM materiales m WHERE ' . implode(' AND ', $w) . ' ORDER BY m.fecha_entrega_prog IS NULL, m.fecha_entrega_prog LIMIT ' . $L);
                $t = (int)(self::filas('SELECT COUNT(*) n FROM materiales m WHERE ' . implode(' AND ', $w))[0]['n'] ?? 0);
                return self::res("Materiales ($filtro)", ['Material', 'Compra', 'Entrega programada', 'Entrega real'], array_map(fn($x) => [self::corto($x['nombre'], 80), $x['compra'], $x['fecha_entrega_prog'], $x['fecha_entrega_real']], $r), "Total: $t");
            case 'submittals':
                $e = ['pendientes' => "estatus = 'enviado'", 'rechazados' => "estatus = 'rechazado'", 'aprobados' => "estatus IN ('aprobado','aprobado_an')"][$a['estatus'] ?? ''] ?? '1=1';
                $r = self::filas("SELECT COALESCE(NULLIF(numero_submittal,''), CONCAT('#', id)) n, estatus, fecha, fecha_respuesta, departamento, DATEDIFF('$hoy', fecha) dias FROM submittals WHERE proyecto_id = $pid AND $e ORDER BY fecha LIMIT $L");
                return self::res('Submittals', ['Número', 'Estatus', 'Enviado', 'Respuesta', 'Departamento', 'Días desde el envío'], array_map(fn($x) => [$x['n'], $x['estatus'], $x['fecha'], $x['fecha_respuesta'], $x['departamento'], $x['dias']], $r));
            case 'restricciones':
                $w = "pa.proyecto_id = $pid AND r.estado = 'activa'" . (($a['tipo'] ?? '') !== '' ? " AND t.nombre LIKE '%" . self::esc((string)$a['tipo']) . "%'" : '');
                $r = self::filas("SELECT a.codigo, t.nombre tipo, r.descripcion, r.fecha FROM restricciones r JOIN tipos_restriccion t ON t.id = r.tipo_id JOIN actividades a ON a.id = r.actividad_id JOIN partidas pa ON pa.id = a.partida_id WHERE $w ORDER BY r.fecha IS NULL, r.fecha LIMIT $L");
                return self::res('Restricciones activas', ['Actividad', 'Tipo', 'Descripción', 'Fecha límite'], array_map(fn($x) => [$x['codigo'], $x['tipo'], self::corto($x['descripcion'], 120), $x['fecha']], $r));
            case 'bitacora':
                $dias = max(1, min(365, (int)($a['dias'] ?? 30)));
                $w = "proyecto_id = $pid AND fecha >= DATE_SUB('$hoy', INTERVAL $dias DAY)" . (in_array($a['importancia'] ?? '', ['baja', 'media', 'alta', 'critica'], true) ? " AND importancia = '{$a['importancia']}'" : '') . (($a['texto'] ?? '') !== '' ? " AND descripcion LIKE '%" . self::esc((string)$a['texto']) . "%'" : '');
                $r = self::filas("SELECT fecha, departamento, importancia, descripcion FROM bitacora WHERE $w ORDER BY fecha DESC, id DESC LIMIT $L");
                return self::res("Bitácora (últimos $dias días)", ['Fecha', 'Departamento', 'Importancia', 'Descripción'], array_map(fn($x) => [$x['fecha'], $x['departamento'], $x['importancia'], self::corto($x['descripcion'], 160)], $r));
            case 'reportes':
                $r = self::filas("SELECT fecha, area, comentarios FROM reportes_diarios WHERE proyecto_id = $pid ORDER BY fecha DESC, id DESC LIMIT " . min($L, 10));
                return self::res('Reportes diarios recientes', ['Fecha', 'Área', 'Comentarios'], array_map(fn($x) => [$x['fecha'], $x['area'], self::corto($x['comentarios'], 220)], $r));
            case 'obstaculos':
                $o = Programador::contexto($p, $hoy)['obstaculos'];
                $sv = ['critica' => 4, 'alta' => 3, 'media' => 2, 'baja' => 1];
                usort($o, fn($x, $y) => ($sv[$y['severidad']] ?? 0) <=> ($sv[$x['severidad']] ?? 0));
                return self::res('Obstáculos detectados', ['Severidad', 'Fuente', 'Descripción', 'Recomendación'], array_map(fn($x) => [$x['severidad'], $x['fuente'], self::corto($x['descripcion'], 140), self::corto($x['recomendacion'], 100)], array_slice($o, 0, $L)), 'Total: ' . count($o));
            case 'punch':
            case 'rfi':
                $punch = $nombre === 'punch';
                $abre = $punch ? "x.estado IN ('abierto','en_proceso')" : "x.estado = 'abierto'";
                $e = in_array($a['estado'] ?? '', ['abiertos', 'vencidos', 'cerrados', 'todos'], true) ? $a['estado'] : 'abiertos';
                $w = "x.proyecto_id = $pid" . ['abiertos' => " AND $abre", 'vencidos' => " AND $abre AND x.fecha_limite < '$hoy'", 'cerrados' => " AND x.estado = 'cerrado'", 'todos' => ''][$e];
                $col = $punch ? 'titulo' : 'asunto';
                if (($a['texto'] ?? '') !== '') $w .= " AND x.$col LIKE '%" . self::esc((string)$a['texto']) . "%'";
                $nivel = $punch ? 'severidad' : 'prioridad';
                $num = $punch ? "CONCAT('#', x.id)" : 'x.numero';
                $tabla = $punch ? 'punch_items' : 'rfis';
                $r = self::filas("SELECT $num num, x.$col t, x.$nivel nivel, x.estado, x.responsable, x.fecha_limite, a.codigo FROM $tabla x LEFT JOIN actividades a ON a.id = x.actividad_id WHERE $w ORDER BY FIELD(x.$nivel, 'critica', 'alta', 'media', 'baja'), x.fecha_limite IS NULL, x.fecha_limite LIMIT $L");
                $t = (int)(self::filas("SELECT COUNT(*) n FROM $tabla x WHERE $w")[0]['n'] ?? 0);
                return self::res(($punch ? 'Punch' : 'RFI') . " ($e)", ['Número', $punch ? 'Pendiente' : 'Asunto', $punch ? 'Severidad' : 'Prioridad', 'Estado', 'Responsable', 'Fecha límite', 'Actividad'],
                    array_map(fn($x) => [$x['num'], self::corto($x['t'], 90), $x['nivel'], str_replace('_', ' ', $x['estado']), $x['responsable'], $x['fecha_limite'], $x['codigo']], $r), "Total: $t");
            case 'salud':
                $s = Salud::semaforo($p);
                $nv = ['ok' => 'bien', 'aviso' => 'atención', 'critico' => 'crítico'];
                $f = [['Semáforo', $nv[$s['nivel']] ?? $s['nivel']]];
                foreach ($s['indicadores'] ?? [] as $x) $f[] = [$x['titulo'], ($nv[$x['nivel']] ?? $x['nivel']) . ' · ' . self::corto(strip_tags((string)($x['detalle'] ?? $x['valor'])), 170)];
                $f[] = ['Actividades en riesgo (próximas)', count(Salud::riesgosActividades($pid))];
                return self::res('Salud del proyecto', ['Indicador', 'Estado'], $f);
            case 'bloqueos':
                return self::bloqueos($p, $a, $L, $hoy);
            case 'curva_s':
                $n = max(2, min(12, (int)($a['semanas'] ?? 6)));
                $per = array_values(array_filter(CurvaS::calcular($p)['periodos'] ?? [], fn($x) => $x['inicio'] <= $hoy));
                return self::res('Curva S (últimas semanas)', ['Semana', 'Programado', 'Real'], array_map(fn($x) => [$x['inicio'] . ' a ' . $x['fin'], $x['plan'] . '%', $x['real'] !== null ? $x['real'] . '%' : 's/d'], array_slice($per, -$n)));
            case 'decisiones':
                $d = Decisiones::lista($p);
                $t = $d['totales'];
                return self::res("Por decidir: {$t['casos']} caso(s)", ['Caso', 'Por qué', 'Propuestas', 'Pendientes de obra'], array_map(fn($x) => [self::corto($x['titulo'], 80), implode('; ', $x['razones']), count($x['propuestas']), count($x['obra'])], array_slice($d['casos'], 0, min($L, 12))),
                    'Van por urgencia. Se resuelven en Herramientas IA → Decisiones' . ($t['seguras'] ? "; además hay {$t['seguras']} corrección(es) simple(s) que se aplican por grupo" : '') . '.');
            case 'propuestas':
                $r = self::filas("SELECT 'Inconsistencias' h, severidad, COUNT(*) n FROM inconsistencias WHERE proyecto_id = $pid AND estado = 'pendiente' GROUP BY severidad UNION ALL SELECT 'Análisis de materiales', severidad, COUNT(*) FROM analisis_materiales_hallazgos WHERE proyecto_id = $pid AND estado = 'pendiente' GROUP BY severidad");
                return self::res('Propuestas de IA pendientes', ['Herramienta', 'Severidad', 'Cantidad'], array_map(fn($x) => [$x['h'], $x['severidad'], $x['n']], $r), 'Se aceptan o rechazan en Decisiones.');
            case 'historial':
                $r = self::filas("SELECT creado, usuario, herramienta, evento, resumen FROM auditoria_cambios WHERE proyecto_id = $pid ORDER BY id DESC LIMIT $L");
                return self::res('Auditoría de la IA', ['Fecha', 'Usuario', 'Herramienta', 'Evento', 'Resumen'], array_map(fn($x) => [$x['creado'], $x['usuario'], $x['herramienta'], $x['evento'], self::corto($x['resumen'], 120)], $r));
        }
        return self::res('Sin datos', ['Resultado'], []);
    }

    /** Qué detiene a una actividad (o a las que están en curso o por empezar): lo mismo que bloquea en pantalla, reunido */
    private static function bloqueos(Proyecto $p, array $a, int $L, string $hoy): array
    {
        $pid = (int)$p->id;
        $acts = Dependencias::actividades($pid);
        $una = 0;
        if (($ref = trim((string)($a['codigo'] ?? '') ?: (string)($a['texto'] ?? ''))) !== '') {
            [$una, $motivo] = Voz::resolverActividad($acts, $ref);
            if (!$una) return self::res('Bloqueos', ['Resultado'], [[$motivo ?: 'No se encontró la actividad']]);
        }
        $por = [];
        foreach (self::filas("SELECT r.actividad_id, COALESCE(t.nombre, 'Restricción') tipo, r.descripcion, COALESCE(r.responsable_texto, '') resp FROM restricciones r LEFT JOIN tipos_restriccion t ON t.id = r.tipo_id JOIN actividades x ON x.id = r.actividad_id JOIN partidas pa ON pa.id = x.partida_id
            WHERE pa.proyecto_id = $pid AND r.estado = 'activa'") as $r) $por[(int)$r['actividad_id']][] = 'Restricción de ' . $r['tipo'] . ': ' . self::corto($r['descripcion'], 110) . ($r['resp'] !== '' ? " (responsable: {$r['resp']})" : '');
        foreach (Calidad::disponible() ? Calidad::bloqueosProyecto($pid) : [] as $id => $b) $por[(int)$id][] = 'Calidad: ' . self::corto((string)($b['motivo'] ?? 'inspección pendiente'), 140);
        foreach (Salud::riesgosActividades($pid) as $id => $rs) foreach ($rs as $r) $por[(int)$id][] = self::corto($r['texto'], 140);
        foreach (self::filas("SELECT d.sucesora_id, x.codigo, x.nombre, x.progreso, x.fecha_fin FROM actividad_dependencias d JOIN actividades x ON x.id = d.predecesora_id WHERE d.proyecto_id = $pid AND d.tipo = 'FS' AND x.progreso < 100") as $r) $por[(int)$r['sucesora_id']][] = "Espera a {$r['codigo']} " . self::corto($r['nombre'], 60) . " ({$r['progreso']}%, termina {$r['fecha_fin']})";
        $filas = [];
        foreach ($acts as $id => $x) {
            if ($una ? (int)$x['id'] !== (int)$una : ((int)$x['progreso'] >= 100 || $x['fecha_inicio'] > date('Y-m-d', strtotime("$hoy +14 days")))) continue;
            foreach (array_unique($por[(int)$x['id']] ?? []) as $m) $filas[] = [$x['codigo'] . ' ' . self::corto($x['nombre'], 60), $x['progreso'] . '%', $x['fecha_inicio'], $m];
        }
        if ($una && !$filas) $filas[] = [$acts[$una]['codigo'] . ' ' . $acts[$una]['nombre'], $acts[$una]['progreso'] . '%', $acts[$una]['fecha_inicio'], 'Nada registrado la detiene'];
        return self::res($una ? 'Qué detiene a la ' . $acts[$una]['codigo'] : 'Actividades detenidas (en curso o por empezar en 14 días)', ['Actividad', 'Avance', 'Inicio', 'Motivo'], array_slice($filas, 0, $L), count($filas) > $L ? 'Hay ' . count($filas) . ' motivos en total' : '');
    }

    /** Palabras que no distinguen de qué registro se habla: si no queda ninguna otra, las palabras clave bastan y no hace falta que la IA planee */
    private const GENERICAS = '/^(?:actividad|atras|retras|vencid|fecha|critic|ruta|proxim|siguient|seman|lookahead|sigue|empez|inici|curso|ejecuci|trabaj|proces|material|entreg|compr|suministr|tarde|llega|lleg|submittal|aproba|aprob|rechaz|restric|bitacora|report|obstacul|riesg|problem|bloque|deten|avanz|avance|curva|program|real|plan|partid|propuest|inconsist|pendient|histori|cambio|audit|resum|estad|vamos|llevamos|general|proyect|obra|punch|rfi|salud|semaforo|abiert|cerrad|dia|hoy|manana|mes|falt|activ|total|cuant|cuand|cual|quien|respons|termin|grav|que|como|por|esta|estan|van|hay|tien|tenemos|list|muestra|dame|dime|ver|todo|toda|ultim|recient|import|principal|sin|con|del|los|las|una|respond|hola|buen|gracias|favor|quiero|saber|necesito|bien|mal|respecto|sobre|actual|ahora|semaf|registr|haya|son|fue|para|decid|decis|resuelv|atiend)/';

    /** @return array{0:array,1:bool} consultas por palabras clave y si con ellas basta (se entendió toda la pregunta) */
    public static function rutearClaro(Proyecto $p, string $pregunta): array
    {
        $q = Voz::normalizar($pregunta);
        $r = self::rutear($pregunta);
        $resto = array_values(array_filter(Voz::palabras((string)preg_replace('/\b\d+(?:\.\d+)+\b/', ' ', $q)), fn($w) => strlen($w) > 2 && !preg_match(self::GENERICAS, $w) && !is_numeric($w)));
        $solo = $r === [['resumen', []]];
        if (!$resto) return [$r, !$solo || (bool)preg_match('/avance|resumen|estado|como va|vamos|cuanto llevamos|general/', $q)];
        // Lo que queda es el nombre de algo: «avance de la fachada», «entrega del chiller»
        $pid = (int)$p->id;
        $casa = fn(string $nom) => count(array_intersect($resto, Voz::palabras($nom))) === count($resto);
        $mats = array_filter(self::filas("SELECT nombre FROM materiales WHERE proyecto_id = $pid"), fn($x) => $casa($x['nombre']));
        $acts = array_filter(Dependencias::actividades($pid), fn($x) => $casa($x['nombre']));
        $out = [];
        if ($mats) $out[] = ['materiales', ['texto' => $resto[0]]];
        if ($acts) $out[] = count($acts) === 1 ? ['actividad', ['codigo' => (string)reset($acts)['codigo']]] : ['actividades', ['texto' => implode(' ', $resto)]];
        if (!$out) return [$r, false];
        foreach ($r as $x) if (!in_array($x[0], ['resumen', 'materiales', 'actividades'], true)) $out[] = $x;
        return [array_slice($out, 0, 4), true];
    }

    /** Respaldo sin IA: de la pregunta, qué consultas ejecutar (palabras clave) */
    public static function rutear(string $pregunta): array
    {
        $q = Voz::normalizar($pregunta);
        $out = [];
        $add = function (string $n, array $p = []) use (&$out) { foreach ($out as $o) if ($o[0] === $n && $o[1] == $p) return; $out[] = [$n, $p]; };
        $cod = preg_match('/\b\d+(?:\.\d+)+\b/', $q, $m) ? $m[0] : '';
        if ($cod !== '') $add('actividad', ['codigo' => $cod]);
        if (preg_match('/bloque|deten|no avanza|no ha avanzado|no empieza|no arranca|que (?:la |lo )?(?:frena|impide)|en riesgo/', $q)) $add('bloqueos', $cod !== '' ? ['codigo' => $cod] : []);
        if (preg_match('/\bpunch|pendientes? (?:de obra|abiert|grave|critic)|desperfecto/', $q)) $add('punch', ['estado' => preg_match('/vencid/', $q) ? 'vencidos' : (preg_match('/cerrad/', $q) ? 'cerrados' : 'abiertos')]);
        if (preg_match('/\brfis?\b|solicitud(?:es)? de informacion/', $q)) $add('rfi', ['estado' => preg_match('/vencid/', $q) ? 'vencidos' : (preg_match('/cerrad|respondid/', $q) && !preg_match('/sin /', $q) ? 'cerrados' : 'abiertos')]);
        if (preg_match('/salud|semaforo|vamos bien|bien o mal/', $q)) $add('salud');
        if (preg_match('/atrasad|retras|vencid|fuera de fecha/', $q)) $add('actividades', ['estado' => 'atrasadas']);
        if (preg_match('/critic|ruta critica/', $q)) $add('ruta_critica');
        if (preg_match('/proxim|siguiente|esta semana|lookahead|que sigue|por empezar|iniciar/', $q)) $add('actividades', ['estado' => 'proximas']);
        if (preg_match('/en curso|ejecucion|trabajando|en proceso/', $q)) $add('actividades', ['estado' => 'en_curso']);
        if (preg_match('/material|entrega|compra|suministro/', $q)) $add('materiales', preg_match('/tarde|retras|despues/', $q) ? ['filtro' => 'entrega_tarde'] : (preg_match('/sin comprar|por comprar|pendiente/', $q) ? ['filtro' => 'sin_comprar'] : ['filtro' => 'sin_entrega']));
        if (preg_match('/submittal|aprobacion|aprobar/', $q)) $add('submittals', preg_match('/rechaz/', $q) ? ['estatus' => 'rechazados'] : ['estatus' => 'pendientes']);
        if (preg_match('/restric/', $q)) $add('restricciones');
        if (preg_match('/bitacora/', $q)) $add('bitacora');
        if (preg_match('/reporte/', $q)) $add('reportes');
        if (preg_match('/obstacul|riesgo|problema/', $q)) $add('obstaculos');
        if (preg_match('/curva|programado contra real|plan.*real/', $q)) $add('curva_s');
        if (preg_match('/partida/', $q)) $add('partidas');
        if (preg_match('/que (?:decido|decidimos|resuelvo|atiendo|debo decidir|hay que decidir|tengo que decidir)|por decidir|\bdecisiones\b/', $q)) $add('decisiones');
        if (preg_match('/propuesta|inconsisten|pendientes de ia/', $q)) $add('propuestas');
        if (preg_match('/historial|cambios|auditor|quien cambio/', $q)) $add('historial');
        if (preg_match('/avance|resumen|estado|como va|cuanto llevamos|general/', $q) || !$out) array_unshift($out, ['resumen', []]);
        return array_slice($out, 0, 4);
    }

    /** Resultado en texto compacto para el prompt del modelo o para mostrar sin IA */
    public static function texto(array $r, int $max = 2200): string
    {
        $n = count($r['filas']);
        $t = '### ' . $r['titulo'] . (count($r['columnas']) > 2 ? " ($n " . ($n === 1 ? 'registro' : 'registros') . ')' : '') . "\n" . implode(' | ', $r['columnas']) . "\n";
        foreach ($r['filas'] as $f) $t .= implode(' | ', $f) . "\n";
        if ($r['nota'] !== '') $t .= '(' . $r['nota'] . ")\n";
        return mb_strlen($t) > $max ? mb_substr($t, 0, $max - 1) . '…' : $t;
    }
}
