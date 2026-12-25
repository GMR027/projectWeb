<?php

namespace Classes;

use Model\Actividad;
use Model\Partida;
use Model\Proyecto;

/**
 * Inconsistencias de proyecto: reglas del sistema (sin IA) + revisión semántica de la IA. Cada hallazgo trae una solución propuesta
 * de una lista cerrada de acciones; solo se aplica cuando el admin la acepta, y casi todas se pueden revertir.
 */
class Inconsistencias extends HallazgosIA
{
    use AccesoDb;

    protected const TABLA_CORRIDAS = 'inconsistencias_corridas';
    protected const TABLA_HALLAZGOS = 'inconsistencias';
    protected const CATEGORIAS_AJENAS = ['avance_plano', 'clima', 'voz'];   // Mapa de avance, Clima y calendario, Comandos de voz
    protected const TABLA_LOTES = 'inconsistencias_lotes';
    protected const HERRAMIENTA = 'inconsistencias';
    protected const ENTIDAD_LOTES = 'actividades';
    protected const TXT_ESTE = 'La inconsistencia';
    protected const TXT_RECHAZADO = 'Rechazada';
    protected const TXT_CAMBIO = 'La actividad cambió desde que se hizo este análisis, así que la solución ya no aplica. Vuelve a analizar el proyecto o resuélvelo a mano.';

    public const CATEGORIAS = ['fechas' => 'Fechas', 'avance' => 'Avance', 'calendario' => 'Calendario', 'dependencias' => 'Dependencias', 'materiales' => 'Materiales',
        'restricciones' => 'Restricciones', 'submittals' => 'Submittals', 'reportes' => 'Reportes y bitácora', 'duplicados' => 'Duplicados', 'estructura' => 'Estructura', 'nomenclatura' => 'Nomenclatura', 'duraciones' => 'Duraciones',
        'clima' => 'Clima', 'voz' => 'Comandos de voz', 'avance_plano' => 'Avance en planos', 'otro' => 'Otro'];
    public const SEVERIDADES = ['baja' => 1, 'media' => 2, 'alta' => 3, 'critica' => 4];
    /** Acciones que una solución puede ejecutar: nombre => parámetros que exige */
    public const ACCIONES = [
        'nota' => [], 'ajustar_fechas' => ['actividad_id', 'inicio', 'fin'], 'sincronizar_status' => ['actividad_id'], 'ajustar_progreso' => ['actividad_id', 'progreso'],
        'recalcular_partida' => ['partida_id'], 'marcar_comprado' => ['material_id'], 'resolver_restriccion' => ['restriccion_id'], 'quitar_dependencia' => ['pred', 'suc'],
        'ajustar_duracion' => ['actividad_id', 'dur'], 'renombrar_actividad' => ['actividad_id', 'nombre'], 'editar_descripcion' => ['actividad_id', 'descripcion'], 'agregar_dia_no_habil' => ['fecha', 'motivo'], 'agregar_dependencia' => ['pred', 'suc', 'tipo', 'retraso'],
        // Correcciones que el admin puede hacer desde el aviso (editor en línea), no solo aceptar lo que propuso la IA
        'vincular_material' => ['actividad_id', 'material_id', 'rol'], 'desvincular_material' => ['actividad_id', 'material_id'],
        'marcar_sin_material' => ['actividad_id', 'sin_material'], 'fijar_status' => ['actividad_id', 'status'],
    ];
    /** Nombre legible de cada grupo de problema (regla del sistema); la IA usa «categoria» o «accion» */
    public const GRUPOS = [
        'fin_antes_inicio' => 'Fin anterior al inicio', 'status' => 'Estatus no corresponde al avance', 'hito' => 'Hito con duración',
        'fuera_proyecto' => 'Actividad fuera de las fechas del proyecto', 'duracion' => 'Duración distinta a las fechas', 'no_habil' => 'Inicia en día no hábil',
        'avance_futuro' => 'Avance con inicio futuro', 'completa_futuro' => 'Completada con fin futuro', 'vencida' => 'Vencida sin avance',
        'partida_fechas' => 'Fechas de partida desactualizadas', 'dep_conflicto' => 'Dependencia incumplida', 'mat_entregado_sin_compra' => 'Material entregado sin compra',
        'mat_entrega_antes_compra' => 'Entrega programada antes de la compra', 'mat_real_invertida' => 'Entrega real antes de la compra real',
        'avance_sin_material' => 'Avance sin material entregado', 'mat_requisito_sin_fecha' => 'Actividad bloqueada por materiales',
        'mat_requisito_tarde' => 'Actividad antes de sus materiales', 'rest_activa' => 'Restricciones activas', 'rest_activa_completa' => 'Restricción activa en actividad terminada',
        'sub_enviado_con_respuesta' => 'Submittal enviado con respuesta', 'sub_sin_respuesta' => 'Submittal sin fecha de respuesta', 'sub_resp_invertida' => 'Submittal respondido antes de enviarse',
        'reporte_sin_avance' => 'Reportada en obra pero sin avance', 'reporte_antes_inicio' => 'Reportada antes de su inicio', 'dup_nombre' => 'Actividades con el mismo nombre',
        'dup_codigo' => 'Código repetido', 'nomenclatura' => 'Nombre por ordenar', 'duracion_atipica' => 'Duración atípica', 'secuencia' => 'Secuencia lógica del programa',
        'ajustar_progreso' => 'Avance corregido a mano', 'fijar_status' => 'Estatus corregido a mano',
    ];

    private static function fecha($v): ?string
    {
        if (!is_string($v)) return null;
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }

    private static function hallazgo(string $regla, string $cat, string $sev, string $titulo, string $desc, array $acts, string $texto, string $accion = 'nota', array $params = [], array $evidencia = []): array
    {
        $corte = strpos($regla, ':');
        return ['huella' => sha1('s:' . $regla), 'grupo' => $corte === false ? $regla : substr($regla, 0, $corte), 'categoria' => $cat, 'severidad' => $sev, 'origen' => 'sistema', 'titulo' => self::corto($titulo, 200), 'descripcion' => $desc,
            'actividades' => array_values($acts), 'evidencia' => $evidencia, 'solucion' => ['texto' => $texto, 'accion' => $accion, 'params' => $params]];
    }

    // ---------- fase 1: reglas del sistema ----------

    public static function detectarSistema(Proyecto $p, ?string $hoy = null): array
    {
        $pid = (int)$p->id;
        $hoy ??= date('Y-m-d');
        $cal = new Calendario($pid);
        $motor = new RutaCritica($cal);
        $out = [];
        $acts = [];
        foreach (self::filas("SELECT a.*, pa.codigo AS pcodigo, pa.nombre AS pnombre, pa.fecha_inicio AS p_ini, pa.fecha_fin AS p_fin FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid ORDER BY pa.orden, a.orden") as $a) $acts[(int)$a['id']] = $a;
        $nom = fn($a) => $a['codigo'] . ' ' . self::corto($a['nombre'], 60);

        foreach ($acts as $id => $a) {
            $prog = (int)$a['progreso'];
            $hito = (int)$a['hito'];
            $fija = (int)$a['fecha_fija'];
            $dur = (int)$a['duracion_dias'];
            // fin antes que inicio
            if ($a['fecha_fin'] < $a['fecha_inicio']) {
                $fin = $cal->calcularFechaFin($a['fecha_inicio'], max(1, $dur));
                $out[] = self::hallazgo("fin_antes_inicio:$id:{$a['fecha_inicio']}:{$a['fecha_fin']}", 'fechas', 'alta', 'Fin anterior al inicio: ' . $nom($a), "«{$a['nombre']}» empieza el {$a['fecha_inicio']} pero termina el {$a['fecha_fin']}.",
                    [$id], "Mantener el inicio y recalcular el fin con su duración ($dur d): $fin.", 'ajustar_fechas', ['actividad_id' => $id, 'inicio' => $a['fecha_inicio'], 'fin' => $fin]);
                continue;   // el resto de reglas de fechas no tiene sentido con fechas invertidas
            }
            // estatus que no corresponde al avance
            $esperado = $prog <= 0 ? 'no_iniciada' : ($prog >= 100 ? 'completada' : 'en_proceso');
            if ($a['status'] !== $esperado) {
                $out[] = self::hallazgo("status:$id:{$a['status']}:$prog", 'avance', 'media', 'Estatus no corresponde al avance: ' . $nom($a), "Avance {$prog}% pero el estatus es «{$a['status']}» (debería ser «{$esperado}»).",
                    [$id], "Sincronizar el estatus a «{$esperado}» según el avance.", 'sincronizar_status', ['actividad_id' => $id]);
            }
            // hito con duración
            if ($hito && $a['fecha_inicio'] !== $a['fecha_fin']) {
                $out[] = self::hallazgo("hito:$id:{$a['fecha_inicio']}:{$a['fecha_fin']}", 'fechas', 'baja', 'Hito con duración: ' . $nom($a), "Un hito debe ocurrir en un solo día; este va del {$a['fecha_inicio']} al {$a['fecha_fin']}.",
                    [$id], "Poner el fin igual al inicio ({$a['fecha_inicio']}).", 'ajustar_fechas', ['actividad_id' => $id, 'inicio' => $a['fecha_inicio'], 'fin' => $a['fecha_inicio']]);
            }
            // fuera del rango del proyecto
            if (($p->fecha_inicio && $a['fecha_inicio'] < $p->fecha_inicio) || ($p->fecha_fin && $a['fecha_fin'] > $p->fecha_fin)) {
                $out[] = self::hallazgo("fuera_proyecto:$id:{$a['fecha_inicio']}:{$a['fecha_fin']}", 'fechas', 'media', 'Actividad fuera de las fechas del proyecto: ' . $nom($a),
                    "La actividad va del {$a['fecha_inicio']} al {$a['fecha_fin']} y el proyecto del {$p->fecha_inicio} al {$p->fecha_fin}.", [$id], 'Revisar si se amplían las fechas del proyecto o se reprograma la actividad (no se cambia nada automáticamente).');
            }
            // duración que no cuadra con las fechas y el calendario
            if (!$hito && $dur > 0 && !$fija) {
                $calc = $cal->calcularFechaFin($a['fecha_inicio'], $dur);
                $dif = abs($motor->difHab($calc, $a['fecha_fin']));
                if ($dif >= 3) {
                    $real = max(1, (int)round($cal->calcularDuracion($a['fecha_inicio'], $a['fecha_fin'])));
                    $out[] = self::hallazgo("duracion:$id:$dur:{$a['fecha_inicio']}:{$a['fecha_fin']}", 'fechas', 'baja', 'Duración distinta a las fechas: ' . $nom($a),
                        "Dice durar $dur d hábiles pero con el calendario del proyecto sus fechas ({$a['fecha_inicio']} → {$a['fecha_fin']}) equivalen a ~$real d ($dif d hábiles de diferencia).",
                        [$id], 'Conservar el inicio y recalcular el fin con la duración indicada: ' . $calc . '.', 'ajustar_fechas', ['actividad_id' => $id, 'inicio' => $a['fecha_inicio'], 'fin' => $calc]);
                }
            }
            // inicio en día no hábil
            if (!$hito && !$fija && $prog === 0 && !$cal->esHabil($a['fecha_inicio']) && $a['fecha_inicio'] >= $hoy) {
                $ini = $motor->sig($a['fecha_inicio']);
                $fin = $cal->calcularFechaFin($ini, max(1, $dur));
                $out[] = self::hallazgo("no_habil:$id:{$a['fecha_inicio']}", 'calendario', 'baja', 'Inicia en día no hábil: ' . $nom($a), "Empieza el {$a['fecha_inicio']}, que es festivo o día sin jornada en el calendario del proyecto.",
                    [$id], "Mover el inicio al siguiente día hábil ($ini) y el fin a $fin.", 'ajustar_fechas', ['actividad_id' => $id, 'inicio' => $ini, 'fin' => $fin]);
            }
            // avance con inicio futuro / 100% con fin futuro
            if ($prog > 0 && $a['fecha_inicio'] > $hoy) {
                $out[] = self::hallazgo("avance_futuro:$id:$prog:{$a['fecha_inicio']}", 'avance', 'alta', 'Tiene avance pero inicia en el futuro: ' . $nom($a), "Reporta {$prog}% de avance y su inicio programado es el {$a['fecha_inicio']} (hoy es $hoy).",
                    [$id], 'Revisar si el avance está mal capturado o si la actividad se adelantó y su fecha de inicio debe corregirse (no se cambia nada automáticamente).');
            } elseif ($prog >= 100 && $a['fecha_fin'] > $hoy) {
                $out[] = self::hallazgo("completa_futuro:$id:{$a['fecha_fin']}", 'avance', 'media', 'Completada con fin en el futuro: ' . $nom($a), "Está al 100% pero su fin programado es el {$a['fecha_fin']} (hoy es $hoy).",
                    [$id], 'Confirmar que terminó antes de lo programado; si es así, ajustar su fecha de fin (no se cambia nada automáticamente).');
            }
            // vencida sin avance
            if (!$hito && !$fija && $prog === 0 && $a['fecha_fin'] < $hoy) {
                $ini = $motor->sig($hoy);
                $fin = $cal->calcularFechaFin($ini, max(1, $dur));
                $out[] = self::hallazgo("vencida:$id:{$a['fecha_fin']}", 'avance', 'media', 'Vencida sin avance: ' . $nom($a), "Debió terminar el {$a['fecha_fin']} y no tiene avance.",
                    [$id], "Reprogramar desde hoy conservando su duración ($dur d): $ini → $fin (se recalcula al aceptar).", 'ajustar_fechas',
                    ['actividad_id' => $id, 'modo' => 'desde_hoy'], ['fuente' => 'programa', 'cita' => "Fin programado {$a['fecha_fin']} sin avance"]);
            }
        }

        // partidas con fechas que no son las de sus actividades
        $porPartida = [];
        foreach ($acts as $a) $porPartida[(int)$a['partida_id']][] = $a;
        foreach ($porPartida as $pidPartida => $lista) {
            $ini = min(array_column($lista, 'fecha_inicio'));
            $fin = max(array_column($lista, 'fecha_fin'));
            $a0 = $lista[0];
            if ($a0['p_ini'] !== $ini || $a0['p_fin'] !== $fin) {
                $out[] = self::hallazgo("partida_fechas:$pidPartida:{$a0['p_ini']}:{$a0['p_fin']}", 'estructura', 'baja', "Fechas de la partida {$a0['pcodigo']} desactualizadas",
                    "La partida «{$a0['pnombre']}» dice {$a0['p_ini']} → {$a0['p_fin']} pero sus actividades van de $ini a $fin.", array_map(fn($x) => (int)$x['id'], array_slice($lista, 0, 5)),
                    "Recalcular las fechas de la partida ($ini → $fin).", 'recalcular_partida', ['partida_id' => $pidPartida]);
            }
        }

        // dependencias que no se respetan
        $rels = Dependencias::relaciones($pid);
        if ($rels) {
            $m = [];
            foreach ($acts as $id => $a) $m[$id] = ['id' => $id, 'inicio' => $a['fecha_inicio'], 'fin' => $a['fecha_fin'], 'dur' => (int)$a['duracion_dias'], 'hito' => (int)$a['hito'], 'fija' => (int)$a['fecha_fija']];
            $c = $motor->calcular($m, $rels);
            if (!$c['ciclo']) {
                foreach ($rels as $r) {
                    if (empty($c['deps'][$r['id']]['conflicto'])) continue;
                    $s = $acts[$r['suc']];
                    $pr = $acts[$r['pred']];
                    $req = $c['deps'][$r['id']]['requerido'];
                    $puede = (int)$s['progreso'] === 0 && !(int)$s['fecha_fija'] && !(int)$s['hito'];
                    $fin = $puede ? $cal->calcularFechaFin($req, max(1, (int)$s['duracion_dias'])) : null;
                    $out[] = self::hallazgo("dep_conflicto:{$r['pred']}:{$r['suc']}:{$s['fecha_inicio']}:{$pr['fecha_fin']}", 'dependencias', 'alta', "Dependencia incumplida: {$pr['codigo']} → {$s['codigo']}",
                        "«{$s['nombre']}» inicia el {$s['fecha_inicio']} pero por su relación {$r['tipo']} con «{$pr['nombre']}» no debería iniciar antes del $req.", [$r['pred'], $r['suc']],
                        $puede ? "Mover «{$s['codigo']}» a iniciar el $req (fin $fin)." : 'La sucesora tiene avance, es hito o tiene fecha fija: revisar a mano si se quita la relación o se reprograma (no se cambia nada automáticamente).',
                        $puede ? 'ajustar_fechas' : 'nota', $puede ? ['actividad_id' => $r['suc'], 'inicio' => $req, 'fin' => $fin] : []);
                }
            }
        }

        // materiales
        foreach (self::filas("SELECT m.id, m.nombre, m.compra, m.fecha_compra_prog AS cp, m.fecha_compra_real AS cr, m.fecha_entrega_prog AS ep, m.fecha_entrega_real AS er FROM materiales m WHERE m.proyecto_id = $pid") as $m) {
            $mid = (int)$m['id'];
            $nm = self::corto($m['nombre'], 60);
            if ($m['er'] && $m['compra'] === 'pendiente') {
                $out[] = self::hallazgo("mat_entregado_sin_compra:$mid", 'materiales', 'media', "Material entregado pero sin compra: $nm", "«{$m['nombre']}» tiene entrega real el {$m['er']} y aparece como compra «pendiente».", [], 'Marcar el material como comprado.', 'marcar_comprado', ['material_id' => $mid]);
            }
            if ($m['cp'] && $m['ep'] && $m['ep'] < $m['cp']) {
                $out[] = self::hallazgo("mat_entrega_antes_compra:$mid:{$m['cp']}:{$m['ep']}", 'materiales', 'media', "Entrega programada antes de la compra: $nm", "«{$m['nombre']}» se compra el {$m['cp']} pero su entrega está programada el {$m['ep']}.", [], 'Revisar cuál de las dos fechas es la correcta (no se cambia nada automáticamente).');
            }
            if ($m['cr'] && $m['er'] && $m['er'] < $m['cr']) {
                $out[] = self::hallazgo("mat_real_invertida:$mid:{$m['cr']}:{$m['er']}", 'materiales', 'media', "Entrega real antes de la compra real: $nm", "«{$m['nombre']}» se compró el {$m['cr']} pero se entregó el {$m['er']}.", [], 'Corregir la fecha mal capturada (no se cambia nada automáticamente).');
            }
        }
        foreach (self::filas("SELECT a.id, a.codigo, a.nombre, a.progreso, m.id AS mid, m.nombre AS mnombre FROM actividad_materiales am JOIN actividades a ON a.id = am.actividad_id JOIN materiales m ON m.id = am.material_id JOIN partidas pa ON pa.id = a.partida_id
                              WHERE pa.proyecto_id = $pid AND a.progreso > 0 AND a.sin_material = 0 AND m.fecha_entrega_real IS NULL") as $f) {
            $out[] = self::hallazgo("avance_sin_material:{$f['id']}:{$f['mid']}", 'materiales', 'media', "Avance sin material entregado: {$f['codigo']} ", "«{$f['nombre']}» lleva {$f['progreso']}% pero «{$f['mnombre']}» no tiene entrega real registrada.", [(int)$f['id']],
                'Registrar la entrega del material o marcar la actividad «sin material» si no lo requiere (no se cambia nada automáticamente).');
        }

        // Disponibilidad por dependencias entre materiales (muchos a muchos)
        try {
            foreach ((DependenciasMateriales::relaciones($pid) ? DependenciasMateriales::datos($p)['actividades'] : []) as $a) {
                if ($a['bloqueado']) {
                    $out[] = self::hallazgo("mat_requisito_sin_fecha:{$a['id']}:" . sha1(implode('|', $a['motivos'])), 'materiales', 'alta', "Actividad bloqueada por materiales: {$a['codigo']}",
                        "«{$a['nombre']}» no puede programarse: " . self::corto(implode('; ', $a['motivos']), 220), [(int)$a['id']],
                        'Programar la compra o entrega de los materiales prerrequisito en Dependencias de materiales (no se cambia nada automáticamente).');
                } elseif ($a['piso'] && $a['inicio'] && $a['piso'] > $a['inicio']) {
                    $out[] = self::hallazgo("mat_requisito_tarde:{$a['id']}:{$a['piso']}:{$a['inicio']}", 'materiales', 'media', "Actividad antes de sus materiales: {$a['codigo']}",
                        "«{$a['nombre']}» inicia el {$a['inicio']} pero sus materiales no están disponibles hasta el {$a['piso']}.", [(int)$a['id']],
                        'Mover el inicio o adelantar los materiales prerrequisito en Dependencias de materiales (no se cambia nada automáticamente).');
                }
            }
        } catch (\Throwable $e) {
        }

        // restricciones activas: una por restricción (grupo «rest_activa») para poder resolverlas desde el aviso
        foreach (self::filas("SELECT r.id, r.descripcion, r.tipo_id, a.id AS aid, a.codigo, a.nombre, a.progreso FROM restricciones r JOIN actividades a ON a.id = r.actividad_id JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid AND r.estado = 'activa'") as $f) {
            $out[] = self::hallazgo('rest_activa:' . $f['id'], 'restricciones', (int)$f['progreso'] >= 100 ? 'media' : 'alta', 'Restricción activa: ' . $f['codigo'] . ' ' . self::corto($f['nombre'], 60),
                "«{$f['nombre']}» tiene una restricción sin resolver: " . rtrim(self::corto($f['descripcion'], 140), '. ') . ((int)$f['progreso'] >= 100 ? ' (y ya está al 100 %)' : '') . '. Mientras siga activa no se puede cambiar su avance.', [(int)$f['aid']],
                'Marcar la restricción como resuelta (después podrás corregir el avance).', 'resolver_restriccion', ['restriccion_id' => (int)$f['id']]);
        }

        // submittals
        foreach (self::filas("SELECT id, numero_submittal AS num, estatus, fecha, fecha_respuesta AS resp FROM submittals WHERE proyecto_id = $pid") as $f) {
            $n = $f['num'] ?: ('#' . $f['id']);
            if ($f['estatus'] === 'enviado' && $f['resp']) {
                $out[] = self::hallazgo("sub_enviado_con_respuesta:{$f['id']}", 'submittals', 'baja', "Submittal $n «enviado» con fecha de respuesta", "Tiene respuesta el {$f['resp']} pero sigue como «enviado».", [], 'Actualizar el estatus a aprobado o rechazado según la respuesta (no se cambia nada automáticamente).');
            } elseif (in_array($f['estatus'], ['aprobado', 'aprobado_an', 'rechazado'], true) && !$f['resp']) {
                $out[] = self::hallazgo("sub_sin_respuesta:{$f['id']}:{$f['estatus']}", 'submittals', 'baja', "Submittal $n {$f['estatus']} sin fecha de respuesta", 'Tiene un estatus de respuesta pero no se registró cuándo llegó.', [], 'Capturar la fecha de respuesta (no se cambia nada automáticamente).');
            } elseif ($f['resp'] && $f['resp'] < $f['fecha']) {
                $out[] = self::hallazgo("sub_resp_invertida:{$f['id']}:{$f['fecha']}:{$f['resp']}", 'submittals', 'media', "Submittal $n respondido antes de enviarse", "Se envió el {$f['fecha']} y la respuesta es del {$f['resp']}.", [], 'Corregir la fecha mal capturada (no se cambia nada automáticamente).');
            }
        }

        // reportes diarios: trabajo reportado en actividades sin avance
        foreach (self::filas("SELECT id, fecha, area, actividades_json FROM reportes_diarios WHERE proyecto_id = $pid AND fecha <= '$hoy' AND actividades_json IS NOT NULL") as $f) {
            foreach (array_filter((array)json_decode((string)$f['actividades_json'], true), 'is_int') as $aid) {
                $a = $acts[$aid] ?? null;
                if ($a && (int)$a['progreso'] === 0) {
                    $out[] = self::hallazgo("reporte_sin_avance:{$f['id']}:$aid", 'reportes', 'media', 'Reportada en obra pero sin avance: ' . $nom($a), "El reporte diario del {$f['fecha']} ({$f['area']}) menciona «{$a['nombre']}» y la actividad sigue en 0%.", [$aid],
                        'Registrar el avance real de la actividad (no se cambia nada automáticamente).');
                } elseif ($a && $f['fecha'] < $a['fecha_inicio'] && !(int)$a['hito']) {
                    $out[] = self::hallazgo("reporte_antes_inicio:{$f['id']}:$aid:{$a['fecha_inicio']}", 'reportes', 'baja', 'Reportada antes de su inicio programado: ' . $nom($a), "El reporte del {$f['fecha']} la menciona y su inicio programado es el {$a['fecha_inicio']}.", [$aid],
                        'Revisar si se adelantó (corregir la fecha de inicio) o si el reporte está mal asignado (no se cambia nada automáticamente).');
                }
            }
        }

        // duplicados evidentes
        $vistos = [];
        $codigos = [];
        foreach ($acts as $id => $a) {
            $k = mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $a['nombre']))) . '|' . $a['partida_id'];
            $vistos[$k][] = $id;
            $codigos[mb_strtolower($a['codigo']) . '|' . $a['partida_id']][] = $id;
        }
        foreach ($vistos as $k => $ids) if (count($ids) > 1) {
            sort($ids);
            $out[] = self::hallazgo('dup_nombre:' . implode(',', $ids), 'duplicados', 'media', 'Actividades con el mismo nombre en una partida: ' . self::corto($acts[$ids[0]]['nombre'], 60), 'Hay ' . count($ids) . ' actividades con el mismo nombre en «' . $acts[$ids[0]]['pnombre'] . '» (' . implode(', ', array_map(fn($i) => $acts[$i]['codigo'], $ids)) . ').', $ids,
                'Revisar si es un duplicado y eliminar o renombrar la que sobre (no se cambia nada automáticamente).');
        }
        foreach ($codigos as $k => $ids) if (count($ids) > 1) {
            sort($ids);
            $out[] = self::hallazgo('dup_codigo:' . implode(',', $ids), 'duplicados', 'baja', 'Código repetido en una partida: ' . $acts[$ids[0]]['codigo'], 'Las actividades ' . implode(' y ', array_map(fn($i) => '«' . self::corto($acts[$i]['nombre'], 40) . '»', $ids)) . ' comparten el código ' . $acts[$ids[0]]['codigo'] . '.', $ids,
                'Darles códigos distintos (no se cambia nada automáticamente).');
        }
        foreach (self::nomenclatura($acts) as $h) $out[] = $h;
        foreach (Plantillas::reglaSecuencia($p, $acts, $rels) as $h) $out[] = $h;
        foreach (self::duracionesAtipicas($p, $acts, $cal) as $h) $out[] = $h;
        usort($out, fn($x, $y) => self::SEVERIDADES[$y['severidad']] <=> self::SEVERIDADES[$x['severidad']]);
        return $out;
    }

    /** Palabras significativas de un nombre (sin acentos, mayúsculas ni palabras de relleno) */
    private static function palabras(string $t): array
    {
        $t = mb_strtolower(strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'ñ' => 'n', 'Ñ' => 'n']));
        $vacias = ['de', 'del', 'la', 'el', 'los', 'las', 'en', 'y', 'e', 'a', 'con', 'para', 'por', 'un', 'una', 'al', 'sobre', 'the', 'of', 'and', 'in', 'to'];
        return array_values(array_unique(array_filter(preg_split('/[^a-z0-9]+/', $t), fn($w) => strlen($w) > 1 && !in_array($w, $vacias, true) && !ctype_digit($w))));
    }

    /** Orden de la nomenclatura: solo limpiezas seguras (espacios, mayúscula inicial, punto final); lo semántico lo propone la IA */
    private static function nomenclatura(array $acts): array
    {
        $out = [];
        foreach ($acts as $id => $a) {
            $n = (string)$a['nombre'];
            $limpio = trim((string)preg_replace('/\s+/u', ' ', $n));
            $limpio = rtrim($limpio, " .;,");
            if ($limpio !== '' && mb_strtolower(mb_substr($limpio, 0, 1)) === mb_substr($limpio, 0, 1) && preg_match('/^\p{Ll}/u', $limpio)) $limpio = mb_strtoupper(mb_substr($limpio, 0, 1)) . mb_substr($limpio, 1);
            if ($limpio === '' || $limpio === $n) continue;
            $out[] = self::hallazgo("nomenclatura:$id:" . md5($n), 'nomenclatura', 'baja', 'Nombre por ordenar: ' . $a['codigo'] . ' ' . self::corto($n, 60), "El nombre «" . self::corto($n, 100) . "» tiene espacios sobrantes, no empieza con mayúscula o termina en signo de puntuación.",
                [$id], "Renombrar a «" . self::corto($limpio, 100) . "».", 'renombrar_actividad', ['actividad_id' => $id, 'nombre' => $limpio]);
        }
        return array_slice($out, 0, 40);
    }

    /**
     * Actividades de nombre parecido (este y otros proyectos) para sugerir una duración al crear o editar una actividad.
     * @return array{n: int, min: int, p50: int, max: int, ejemplos: array}|null  null si hay menos de 3 comparables
     */
    public static function similares(Proyecto $p, string $nombre, int $excluir = 0): ?array
    {
        $t = self::palabras($nombre);
        if (count($t) < 2) return null;
        $d = [];
        $ej = [];
        foreach (self::filas("SELECT a.id, a.codigo, a.nombre, a.duracion_dias, pa.proyecto_id FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.hito = 0 AND a.duracion_dias > 0 AND a.id <> $excluir") as $f) {
            $comunes = count(array_intersect($t, self::palabras($f['nombre'])));
            $union = count(array_unique(array_merge($t, self::palabras($f['nombre']))));
            if ($comunes >= 2 && $union > 0 && $comunes / $union >= 0.5) {
                $d[] = (int)$f['duracion_dias'];
                if ((int)$f['proyecto_id'] === (int)$p->id && count($ej) < 4) $ej[] = $f['codigo'] . ' ' . self::corto($f['nombre'], 50) . ' (' . $f['duracion_dias'] . ' d)';
            }
        }
        if (count($d) < 3) return null;
        sort($d);
        return ['n' => count($d), 'min' => $d[0], 'p50' => $d[intdiv(count($d), 2)], 'max' => end($d), 'ejemplos' => $ej];
    }

    /**
     * Estimador de duraciones: compara cada actividad sin empezar con otras de nombre parecido (en este y en los demás proyectos).
     * Con al menos 3 comparables y una diferencia clara propone la mediana. Solo cuentas, nunca se muestran nombres de otros proyectos.
     */
    private static function duracionesAtipicas(Proyecto $p, array $acts, Calendario $cal): array
    {
        $pid = (int)$p->id;
        $todas = [];
        foreach ($acts as $id => $a) if (!(int)$a['hito'] && (int)$a['duracion_dias'] > 0) $todas[] = ['id' => $id, 'p' => $pid, 't' => self::palabras($a['nombre']), 'd' => (int)$a['duracion_dias']];
        foreach (self::filas("SELECT a.id, pa.proyecto_id, a.nombre, a.duracion_dias FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id <> $pid AND a.hito = 0 AND a.duracion_dias > 0") as $f) $todas[] = ['id' => (int)$f['id'], 'p' => (int)$f['proyecto_id'], 't' => self::palabras($f['nombre']), 'd' => (int)$f['duracion_dias']];
        if (count($todas) < 8) return [];
        $out = [];
        foreach ($acts as $id => $a) {
            if ((int)$a['hito'] || (int)$a['progreso'] > 0 || (int)$a['fecha_fija'] || (int)$a['duracion_dias'] < 1) continue;
            $t = self::palabras($a['nombre']);
            if (count($t) < 2) continue;
            $d = [];
            foreach ($todas as $o) {
                if ($o['id'] === $id) continue;
                $comunes = count(array_intersect($t, $o['t']));
                $union = count(array_unique(array_merge($t, $o['t'])));
                if ($comunes >= 2 && $union > 0 && $comunes / $union >= 0.5) $d[] = $o['d'];
            }
            if (count($d) < 3) continue;
            sort($d);
            $med = $d[intdiv(count($d), 2)];
            $dur = (int)$a['duracion_dias'];
            if ($med < 1 || abs($dur - $med) < 3 || !($dur >= 2 * $med || $dur * 2 <= $med)) continue;
            $out[] = ['dev' => abs($dur - $med), 'h' => self::hallazgo("duracion_atipica:$id:$dur:$med", 'duraciones', 'baja', 'Duración atípica: ' . $a['codigo'] . ' ' . self::corto($a['nombre'], 60),
                "Dura $dur d hábiles y " . count($d) . " actividades parecidas duran entre {$d[0]} y " . end($d) . " d (mediana $med d).", [$id],
                "Ajustar la duración a $med d (la fecha de fin se recalcula con el calendario).", 'ajustar_duracion', ['actividad_id' => $id, 'dur' => $med])];
        }
        usort($out, fn($x, $y) => $y['dev'] <=> $x['dev']);
        return array_map(fn($x) => $x['h'], array_slice($out, 0, 15));
    }

    // ---------- vigilancia continua ----------

    /** Foto numérica del proyecto para detectar cambios bruscos entre comprobaciones */
    private static function metricas(int $pid): array
    {
        $f = self::filas("SELECT COALESCE(SUM(a.progreso * GREATEST(a.duracion_dias, 1)) / NULLIF(SUM(GREATEST(a.duracion_dias, 1)), 0), 0) av, MAX(a.fecha_fin) fin, COUNT(*) n FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid AND a.hito = 0")[0] ?? [];
        return ['avance' => round((float)($f['av'] ?? 0), 2), 'fin' => $f['fin'] ?? null, 'actividades' => (int)($f['n'] ?? 0),
            'restricciones' => (int)(self::filas("SELECT COUNT(*) n FROM restricciones r JOIN actividades a ON a.id = r.actividad_id JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid AND r.estado = 'activa'")[0]['n'] ?? 0)];
    }

    /**
     * Comprueba el proyecto con las reglas del sistema (sin IA) y lo compara con la comprobación anterior: devuelve los hallazgos nuevos
     * (que no estén ya aceptados o rechazados) y los cambios bruscos. No escribe hallazgos: solo avisa; el usuario decide si hace «Revisar ahora».
     * Con $avanzar en false la comparación sigue siendo contra la última foto que alguien vio (la del servidor no la mueve).
     * @return array{revisado: string, pendientes: int, nuevos: array, cambios: array, primera: bool}
     */
    public static function vigilar(Proyecto $p, bool $avanzar = true): array
    {
        $pid = (int)$p->id;
        $db = self::db();
        $h = self::detectarSistema($p);
        $resueltas = [];
        foreach (self::filas("SELECT huella FROM inconsistencias WHERE proyecto_id = $pid AND estado NOT IN ('pendiente', 'obsoleta')") as $f) $resueltas[$f['huella']] = true;
        $h = array_values(array_filter($h, fn($x) => !isset($resueltas[$x['huella']])));
        $previo = self::filas("SELECT huellas_json, metricas_json FROM vigilancia_estado WHERE proyecto_id = $pid")[0] ?? null;
        $vistas = $previo ? array_flip((array)json_decode($previo['huellas_json'], true)) : [];
        $nuevos = array_values(array_filter($h, fn($x) => !isset($vistas[$x['huella']])));
        $m = self::metricas($pid);
        $cambios = [];
        if ($previo) {
            $a = json_decode($previo['metricas_json'], true) ?: [];
            if (isset($a['avance']) && $m['avance'] < $a['avance'] - 1) $cambios[] = ['severidad' => 'alta', 'titulo' => 'El avance global bajó de ' . $a['avance'] . '% a ' . $m['avance'] . '%', 'descripcion' => 'Alguna actividad retrocedió en avance o se agregó trabajo nuevo. Revisa el historial de avance.'];
            if (!empty($a['fin']) && $m['fin'] && abs(strtotime($m['fin']) - strtotime($a['fin'])) >= 5 * 86400) $cambios[] = ['severidad' => 'media', 'titulo' => 'El fin del programa cambió de ' . $a['fin'] . ' a ' . $m['fin'], 'descripcion' => 'La última actividad del programa se movió cinco días o más desde la comprobación anterior.'];
            if (isset($a['actividades']) && $m['actividades'] < $a['actividades']) $cambios[] = ['severidad' => 'media', 'titulo' => ($a['actividades'] - $m['actividades']) . ' actividad(es) menos que en la comprobación anterior', 'descripcion' => 'Se eliminaron actividades del programa.'];
            if (isset($a['restricciones']) && $m['restricciones'] >= $a['restricciones'] + 3) $cambios[] = ['severidad' => 'media', 'titulo' => 'Aumentaron las restricciones activas de ' . $a['restricciones'] . ' a ' . $m['restricciones'], 'descripcion' => 'Se abrieron restricciones nuevas desde la comprobación anterior.'];
        }
        $resumenNuevos = array_map(fn($x) => ['severidad' => $x['severidad'], 'titulo' => $x['titulo'], 'categoria' => $x['categoria']], array_slice($nuevos, 0, 60));
        $esc = fn($v) => $db->real_escape_string(json_encode($v, JSON_UNESCAPED_UNICODE));
        $nuevosJson = $esc(['hallazgos' => $resumenNuevos, 'cambios' => $cambios, 'total_nuevos' => count($nuevos)]);
        if (!$avanzar && $previo) {
            // Comprobación del servidor: deja la foto anterior para que la app de escritorio y el administrador sigan viendo lo nuevo hasta que lo vean
            $db->query("UPDATE vigilancia_estado SET nuevos_json = '$nuevosJson', revisado = NOW() WHERE proyecto_id = $pid");
        } else {
            $db->query("REPLACE INTO vigilancia_estado (proyecto_id, huellas_json, metricas_json, nuevos_json, revisado) VALUES ($pid, '" . $esc(array_column($h, 'huella')) . "', '" . $esc($m) . "', '$nuevosJson', NOW())");
        }
        return ['revisado' => date('Y-m-d H:i:s'), 'pendientes' => count($h), 'nuevos' => $resumenNuevos, 'total_nuevos' => count($nuevos), 'cambios' => $cambios, 'primera' => !$previo];
    }

    /** Resultado de la última comprobación (o null si nunca se hizo) */
    public static function estadoVigilancia(int $pid): ?array
    {
        $f = self::filas("SELECT revisado, nuevos_json FROM vigilancia_estado WHERE proyecto_id = $pid")[0] ?? null;
        if (!$f) return null;
        return ['revisado' => $f['revisado']] + ((array)json_decode((string)$f['nuevos_json'], true) + ['hallazgos' => [], 'cambios' => [], 'total_nuevos' => 0]);
    }

    // ---------- fase 2: revisión con IA ----------

    /** Qué puede afirmar una nota de obra sobre una actividad; lo que se propone con cada cosa lo decide el sistema (deNotas) */
    private const DICE = ['termino' => 'la actividad completa ya se terminó', 'avance' => 'da su porcentaje de avance', 'empieza' => 'da la fecha en que empieza o empezará',
        'resuelto' => 'ya se resolvió algo que la detenía', 'problema' => 'hay un atraso, faltante u obstáculo que la afecta'];

    /** Notas de bitácora y reportes que nombran alguna actividad: clave estable («B12», «R4») => [línea completa, texto, fecha, ids candidatas] */
    private static function notas(array $ctx): array
    {
        $out = [];
        foreach ($ctx['bitacora'] as $b) $out['B' . $b['id']] = ["{$b['fecha']} {$b['importancia']} {$b['depto']}: {$b['texto']}", $b['texto'], $b['fecha'], []];
        foreach ($ctx['reportes'] as $r) $out['R' . $r['id']] = ["{$r['fecha']} {$r['area']} [" . implode(',', $r['actividades']) . "]: {$r['texto']}", $r['texto'], $r['fecha'], $r['actividades']];
        foreach ($out as $k => &$n) {
            foreach ($ctx['actividades'] as $id => $a) if (VerificaIA::habla($n[1], (string)$a['codigo'], $a['nombre'])) $n[3][] = $id;
            $n[3] = array_slice(array_values(array_filter(array_unique($n[3]), fn($i) => isset($ctx['actividades'][$i]))), 0, 6);
            if (!$n[3]) unset($out[$k]);
        }
        return $out;
    }

    /**
     * Lo único que las reglas no pueden leer es el texto libre: por cada nota de obra la IA dice de qué actividad habla y qué afirma.
     * La comparación con los datos y la solución las arma el sistema, así la respuesta es corta y no puede inventar.
     */
    public static function lotes(Proyecto $p, array $sistema): array
    {
        $ctx = Programador::contexto($p);
        $notas = self::notas($ctx);
        $lotes = [];
        $hechas = 0;
        foreach (array_chunk($notas, 12, true) as $trozo) {
            $lineas = [];
            $ids = [];
            foreach ($trozo as $k => $n) {
                $ids = array_merge($ids, $n[3]);
                $lineas[] = "$k. «" . $n[1] . "»\n   Candidatas: " . implode('; ', array_map(function ($i) use ($ctx) {
                    $a = $ctx['actividades'][$i];
                    return "{$a['codigo']} " . self::corto($a['nombre'], 60) . " ({$a['progreso']}%, " . date('d/m/Y', strtotime($a['inicio'])) . ' a ' . date('d/m/Y', strtotime($a['fin'])) . ')';
                }, $n[3]));
            }
            $prompt = "Eres residente de obra. Para cada NOTA di de cuál de sus actividades candidatas habla y qué afirma sobre ella.\n- \"actividad\": solo su código.\n- \"dice\": "
                . implode('; ', array_map(fn($k, $t) => "$k = $t", array_keys(self::DICE), self::DICE)) . ".\n- Terminar una parte no es terminar la actividad completa. Omite las notas que no afirmen nada; si dudas, omítela.\n\n## NOTAS\n" . implode("\n", $lineas)
                . "\n\nDevuelve SOLO un JSON: {\"notas\":[{\"nota\":\"\",\"actividad\":\"\",\"dice\":\"\"}]}";
            $una = ['type' => 'object', 'properties' => ['nota' => ['type' => 'string', 'enum' => array_map('strval', array_keys($trozo))], 'actividad' => ['type' => 'string', 'enum' => array_values(array_unique(array_map(fn($i) => (string)$ctx['actividades'][$i]['codigo'], $ids)))], 'dice' => ['type' => 'string', 'enum' => array_keys(self::DICE)]], 'required' => ['nota', 'actividad', 'dice']];
            $lotes[] = ['titulo' => 'Notas de obra ' . ($hechas + 1) . ' a ' . ($hechas + count($trozo)) . ' de ' . count($notas), 'ids' => array_values(array_unique($ids)), 'prompt' => $prompt,
                'esquema' => ['type' => 'object', 'properties' => ['notas' => ['type' => 'array', 'items' => $una, 'maxItems' => count($trozo) + 4]], 'required' => ['notas']]];
            $hechas += count($trozo);
        }
        return $lotes;
    }

    /** Convierte lo que la IA entendió de cada nota en un hallazgo, solo si no coincide con los datos de la actividad */
    private static function deNotas(array $dichos, array $ctx): array
    {
        $notas = self::notas($ctx);
        $f = fn(string $d) => date('d/m/Y', strtotime($d));
        $out = [];
        foreach ($dichos as $x) {
            $n = is_array($x) ? ($notas[$x['nota'] ?? ''] ?? null) : null;
            if (!$n) continue;
            $id = null;
            foreach ($n[3] as $i) if ((string)$ctx['actividades'][$i]['codigo'] === trim(strtok((string)($x['actividad'] ?? ''), ' ') ?: '')) $id = $i;
            if ($id === null) continue;
            $a = $ctx['actividades'][$id];
            $quien = "{$a['codigo']} " . self::corto($a['nombre'], 60);
            // El porcentaje o la fecha tienen que estar en la frase que habla de esta actividad, no en la de otra
            $frase = count($n[3]) === 1 ? $n[1] : implode(' ', array_filter(preg_split('/(?<=[.;])\s+/u', $n[1]), fn($t) => VerificaIA::habla($t, (string)$a['codigo'], $a['nombre'])));
            $accion = 'nota';
            $params = [];
            [$cat, $titulo, $texto] = ['avance', '', ''];
            switch ($x['dice'] ?? '') {
                case 'termino':
                    if ($a['progreso'] >= 100 || !self::respaldada('ajustar_progreso', ['actividad_id' => $id, 'progreso' => 100], $frase, [], $ctx)) continue 2;
                    [$titulo, $texto, $accion, $params] = ["$quien: la obra dice que terminó y está al {$a['progreso']}%", 'Poner el avance en 100%.', 'ajustar_progreso', ['actividad_id' => $id, 'progreso' => 100]];
                    break;
                case 'avance':
                    preg_match_all('/(\d{1,3})\s*(?:%|por ciento)/u', $frase, $m);
                    if (count($m[1]) !== 1 || (int)$m[1][0] > 100 || (int)$m[1][0] <= $a['progreso']) continue 2;   // un avance menor suele ser una nota vieja
                    [$titulo, $texto, $accion, $params] = ["$quien: la obra reporta {$m[1][0]}% y está al {$a['progreso']}%", "Poner el avance en {$m[1][0]}%.", 'ajustar_progreso', ['actividad_id' => $id, 'progreso' => (int)$m[1][0]]];
                    break;
                case 'empieza':
                    $dichas = FechasDichas::enTexto($frase, $n[2]);
                    if (count($dichas) !== 1 || $a['progreso'] > 0 || $a['fija'] || $dichas[0]['fecha'] === $a['inicio']) continue 2;
                    $ini = $dichas[0]['fecha'];
                    $cat = 'fechas';
                    [$titulo, $texto, $accion, $params] = ["$quien: la obra dice que empieza el {$f($ini)} y está programada para el {$f($a['inicio'])}", "Mover el inicio al {$f($ini)}.", 'ajustar_fechas',
                        ['actividad_id' => $id, 'inicio' => $ini, 'fin' => $a['hito'] ? $ini : (new Calendario((int)$ctx['proyecto']['id']))->calcularFechaFin($ini, max(1, $a['dur'])), 'dur' => $a['dur']]];
                    break;
                case 'resuelto':
                    if (!$a['restricciones']) continue 2;
                    $cat = 'restricciones';
                    [$titulo, $texto] = ["$quien: la obra dice que ya se resolvió algo y su restricción sigue activa", 'Revisa si la restricción «' . self::corto($a['restricciones'][0]['descripcion'], 90) . '» ya se puede cerrar.'];
                    break;
                case 'problema':
                    if ($a['progreso'] >= 100 || $a['restricciones']) continue 2;
                    $cat = 'restricciones';
                    [$titulo, $texto] = ["$quien: hay un problema reportado y no tiene restricción registrada", 'Si la detiene, registra la restricción con responsable y fecha.'];
                    break;
                default: continue 2;
            }
            $out[$id . $x['dice']] ??= ['categoria' => $cat, 'severidad' => 'media', 'titulo' => $titulo, 'descripcion' => "Nota del {$f($n[2])}: «" . self::corto($n[1], 240) . '»', 'evidencia' => self::corto($n[1], 240),
                'actividades' => [$id], 'solucion' => ['texto' => $texto, 'accion' => $accion, 'params' => $params]];
        }
        return $out;
    }

    /** Valida lo que dijo la IA: ids del proyecto, categorías y acciones permitidas con sus parámetros; si algo no cuadra, la solución queda como «nota» */
    /** Líneas de donde la IA puede citar: [lo que se escribió en obra (bitácora y reportes), los datos de las actividades] */
    private static function fuentes(array $ctx): array
    {
        $relato = array_map(fn($b) => "{$b['fecha']} {$b['importancia']} {$b['depto']}: {$b['texto']}", $ctx['bitacora']);
        foreach ($ctx['reportes'] as $r) $relato[] = "{$r['fecha']} {$r['area']} [" . implode(',', $r['actividades']) . "]: {$r['texto']}";
        $datos = [];
        foreach ($ctx['actividades'] as $a) {
            $datos[] = "{$a['id']} {$a['codigo']} {$a['nombre']} {$a['inicio']} {$a['fin']} " . substr($a['inicio'], 2) . ' ' . substr($a['fin'], 2) . " {$a['dur']}d {$a['progreso']}% {$a['partida']}";
            foreach ($a['materiales'] as $m) $datos[] = "{$m['nombre']} " . ($m['entrega_real'] ? 'entregado' : ($m['entrega_prog'] ?: 'sin fecha'));
            foreach ($a['restricciones'] as $r) $datos[] = "{$r['tipo']}: {$r['descripcion']}";
        }
        return [$relato, $datos];
    }

    /** ¿Lo que se escribió en obra respalda este cambio? Sin eso, la propuesta queda como observación o se descarta */
    private static function respaldada(string $accion, array $x, string $linea, array $acts, array $ctx): bool
    {
        $niega = (bool)preg_match('/\b(?:no|sin|falta|faltan|pendiente|pendientes|atras\w*|retras\w*)\b/iu', $linea);
        $a = $acts[$x['actividad_id'] ?? 0] ?? null;
        switch ($accion) {
            case 'ajustar_progreso':
                if (preg_match_all('/(\d{1,3})\s*(?:%|por ciento)/u', $linea, $m) && in_array((string)$x['progreso'], $m[1], true)) return true;
                return (int)$x['progreso'] === 100 && !$niega && preg_match('/\b(?:conclu|termin|finaliz|complet)/iu', $linea);
            case 'ajustar_fechas':
                $dichas = array_column(FechasDichas::enTexto($linea, substr($linea, 0, 10)), 'fecha');
                return (bool)array_filter([$x['inicio'], $x['fin']], fn($f) => ($a ? !in_array($f, [$a['fecha_inicio'], $a['fecha_fin']], true) : true) && (in_array($f, $dichas, true) || strpos($linea, $f, 10) !== false));
            case 'sincronizar_status':
                return true;   // no cambia el avance: solo pone el estatus que le toca
            case 'resolver_restriccion':
                return !$niega && preg_match('/\b(?:liber|resuel|resolv|levant|autoriz|aprob|entreg|solucion)/iu', $linea);
            case 'marcar_comprado':
                foreach ($ctx['actividades'] as $k) foreach ($k['materiales'] as $m) if ((int)$m['id'] === (int)$x['material_id']) return !$niega && VerificaIA::habla($linea, '', $m['nombre']) && preg_match('/\b(?:compr|orden de compra|pedido|entreg|recib|lleg)/iu', $linea);
                return false;
            case 'editar_descripcion':
                return VerificaIA::saleDe($x['descripcion'], $linea);
        }
        return false;   // quitar relaciones y lo demás: nunca por la sola palabra de la IA
    }

    /**
     * Convierte las respuestas en hallazgos y descarta lo que no se puede comprobar: citas inventadas o de otra actividad, «no se menciona…»,
     * repetidas que son sitios distintos, renombrados que cambian el significado y lo que ya detectaron las reglas ($sistema).
     */
    public static function normalizarIA(Proyecto $p, array $respuestas, array $sistema = []): array
    {
        $pid = (int)$p->id;
        $acts = Dependencias::actividades($pid);
        $ctx = Programador::contexto($p);
        [$relato, $datos] = self::fuentes($ctx);
        $ya = [];
        foreach ($sistema as $h) foreach ($h['actividades'] ?? [] as $i) $ya[$h['categoria'] . ':' . $i] = true;
        self::$descartadas = 0;
        $out = [];
        foreach ($respuestas as $r) {
            // «hallazgos»: respuestas de versiones anteriores que se reutilizan; pasan por las mismas comprobaciones
            foreach (array_merge((array)($r['hallazgos'] ?? []), self::deNotas((array)($r['notas'] ?? []), $ctx)) as $h) {
                if (!is_array($h)) continue;
                $titulo = self::corto($h['titulo'] ?? '', 200);
                $desc = self::corto($h['descripcion'] ?? '', 500);
                if ($titulo === '' || $desc === '') continue;
                $ids = array_values(array_unique(array_filter(array_map('intval', (array)($h['actividades'] ?? [])), fn($i) => isset($acts[$i]))));
                if (!$ids) continue;   // la revisión es por actividad: un hallazgo sin actividad del proyecto no se puede ubicar
                $cat = isset(self::CATEGORIAS[$h['categoria'] ?? '']) ? $h['categoria'] : 'otro';
                $sev = isset(self::SEVERIDADES[$h['severidad'] ?? '']) ? $h['severidad'] : 'media';
                if ($sev === 'critica') $sev = 'alta';   // la severidad la decide el servidor: la IA no puede marcar «crítica»
                $ev = self::corto(is_scalar($h['evidencia'] ?? '') ? (string)$h['evidencia'] : '', 260);
                $s = is_array($h['solucion'] ?? null) ? $h['solucion'] : [];
                $accion = isset(self::ACCIONES[$s['accion'] ?? '']) && !in_array($s['accion'], ['ajustar_duracion', 'agregar_dia_no_habil', 'agregar_dependencia', 'quitar_dependencia'], true) ? $s['accion'] : 'nota';   // duración, días no hábiles y relaciones los proponen solo las reglas del sistema
                $params = self::paramsValidos($pid, $accion, is_array($s['params'] ?? null) ? $s['params'] : []);
                $texto = self::corto($s['texto'] ?? '', 300) ?: 'Revisar y corregir a mano.';

                if ($accion === 'renombrar_actividad') {
                    $a = $acts[$params['actividad_id'] ?? 0] ?? null;
                    if (!$a || !VerificaIA::soloOrtografia($a['nombre'], (string)$params['nombre'])) { self::$descartadas++; continue; }   // solo erratas: lo demás cambiaría el alcance
                } elseif (in_array($cat, ['duplicados', 'estructura'], true)) {
                    $par = fn() => count($ids) === 2 && VerificaIA::repetidas($acts[$ids[0]]['nombre'], $acts[$ids[1]]['nombre']);
                    if ($cat === 'duplicados' ? !$par() : (count($ids) > 1 && !$par())) { self::$descartadas++; continue; }
                    $accion = 'nota';
                    $params = [];
                } else {
                    $l = VerificaIA::cita($ev, $relato);
                    $suya = $l !== null && array_filter($ids, fn($i) => VerificaIA::habla($l, (string)$acts[$i]['codigo'], $acts[$i]['nombre']) || preg_match('/^\S+ [^\[]*\[(?:\d+,)*' . (int)$i . '(?:,\d+)*\]:/', $l));
                    $propia = $l === null && VerificaIA::cita($ev, $datos) !== null && !in_array($cat, ['materiales', 'restricciones', 'submittals', 'avance', 'reportes'], true);   // esas las revisan mejor las reglas
                    if ((!$suya && !$propia) || (VerificaIA::esAusencia($titulo . '. ' . $desc) && !$suya)) { self::$descartadas++; continue; }
                    // Coherencia acción↔categoría: no se mueve el programa para resolver una restricción o un material
                    $incoherente = in_array($cat, ['restricciones', 'materiales'], true) && in_array($accion, ['ajustar_fechas', 'ajustar_progreso'], true);
                    if ($accion !== 'nota' && ($params === null || $incoherente || !$suya || !self::respaldada($accion, $params, $l, $acts, $ctx))) {
                        $accion = 'nota';
                        $texto = 'Compara lo que dice la cita con la actividad y corrígelo a mano si hace falta.';
                    }
                    if ($accion === 'nota') $params = [];
                    if ($accion === 'nota' && array_filter($ids, fn($i) => isset($ya[$cat . ':' . $i]))) { self::$descartadas++; continue; }   // las reglas ya lo avisaron con una solución
                }
                $out[] = ['huella' => sha1('i:' . $cat . '|' . implode(',', $ids) . '|' . $accion . '|' . json_encode($params) . '|' . mb_strtolower(preg_replace('/\W+/u', '', $titulo))), 'grupo' => $accion !== 'nota' ? $accion : $cat, 'categoria' => $cat, 'severidad' => $sev,
                    'origen' => 'ia', 'titulo' => $titulo, 'descripcion' => $desc, 'evidencia' => $ev !== '' ? ['fuente' => 'ia', 'cita' => $ev] : [],
                    'actividades' => $ids, 'solucion' => ['texto' => $texto, 'accion' => $accion, 'params' => $params]];
            }
        }
        return $out;
    }

    /** Parámetros de una acción ya saneados, o null si no son válidos / no pertenecen al proyecto */
    protected static function paramsValidos(int $pid, string $accion, array $p): ?array
    {
        $db = self::db();
        $en = fn(string $sql) => (bool)($db->query($sql)?->num_rows);
        switch ($accion) {
            case 'nota': return [];
            case 'ajustar_fechas':
                $a = (int)($p['actividad_id'] ?? 0);
                $act = self::filas("SELECT a.fecha_inicio, a.fecha_fin, a.duracion_dias, a.progreso, a.hito, a.fecha_fija
                    FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $a AND pa.proyecto_id = $pid")[0] ?? null;
                if (!$act) return null;
                // «desde_hoy» se resuelve al aceptar: la propuesta nunca envejece ni cae en una fecha pasada.
                if (($p['modo'] ?? '') === 'desde_hoy') {
                    $cal = new Calendario($pid);
                    $ini = (new RutaCritica($cal))->sig(date('Y-m-d'));
                    $fin = (int)$act['hito'] ? $ini : $cal->calcularFechaFin($ini, max(1, (int)$act['duracion_dias']));
                    return ['actividad_id' => $a, 'inicio' => $ini, 'fin' => $fin, 'modo' => 'desde_hoy'];
                }
                $i = self::fecha($p['inicio'] ?? null);
                $f = self::fecha($p['fin'] ?? null);
                if (!$i || !$f || $f < $i) return null;
                // Una actividad sin avance no se puede reprogramar al pasado por accidente (propuesta vieja).
                if ((int)$act['progreso'] === 0 && $f < date('Y-m-d') && empty($p['permitir_pasado'])) return null;
                // Corregir el histórico de una actividad ya iniciada/terminada exige confirmación explícita.
                if ((int)$act['progreso'] > 0 && empty($p['confirmar_historico'])) return null;
                // «dur»: al recorrer sin estirar se conserva la duración capturada (medir entre fechas la cambia si hay sábados de media jornada)
                $dur = (int)($p['dur'] ?? 0);
                return ['actividad_id' => $a, 'inicio' => $i, 'fin' => $f] + ($dur > 0 && $dur <= 3650 ? ['dur' => $dur] : []) + [
                    'confirmar_historico' => (int)$act['progreso'] > 0 ? 1 : 0, 'permitir_pasado' => !empty($p['permitir_pasado']) ? 1 : 0];
            case 'sincronizar_status':
                $a = (int)($p['actividad_id'] ?? 0);
                return $en("SELECT 1 FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $a AND pa.proyecto_id = $pid") ? ['actividad_id' => $a] : null;
            case 'ajustar_progreso':
                $a = (int)($p['actividad_id'] ?? 0);
                $v = $p['progreso'] ?? null;
                if (!is_numeric($v) || $v < 0 || $v > 100 || !$en("SELECT 1 FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $a AND pa.proyecto_id = $pid")) return null;
                return ['actividad_id' => $a, 'progreso' => (int)$v, 'confirmar_compuerta' => !empty($p['confirmar_compuerta']) ? 1 : 0];
            case 'recalcular_partida':
                $x = (int)($p['partida_id'] ?? 0);
                return $en("SELECT 1 FROM partidas WHERE id = $x AND proyecto_id = $pid") ? ['partida_id' => $x] : null;
            case 'marcar_comprado':
                $x = (int)($p['material_id'] ?? 0);
                return $en("SELECT 1 FROM materiales WHERE id = $x AND proyecto_id = $pid") ? ['material_id' => $x] : null;
            case 'resolver_restriccion':
                $x = (int)($p['restriccion_id'] ?? 0);
                return $en("SELECT 1 FROM restricciones r JOIN actividades a ON a.id = r.actividad_id JOIN partidas pa ON pa.id = a.partida_id WHERE r.id = $x AND pa.proyecto_id = $pid") ? ['restriccion_id' => $x] : null;
            case 'ajustar_duracion':
                $a = (int)($p['actividad_id'] ?? 0);
                $d = (int)($p['dur'] ?? 0);
                $act = self::filas("SELECT a.progreso FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $a AND pa.proyecto_id = $pid")[0] ?? null;
                if ($d < 1 || $d > 3650 || !$act) return null;
                if ((int)$act['progreso'] > 0 && empty($p['confirmar_historico'])) return null;
                return ['actividad_id' => $a, 'dur' => $d, 'confirmar_historico' => (int)$act['progreso'] > 0 ? 1 : 0];
            case 'renombrar_actividad':
                $a = (int)($p['actividad_id'] ?? 0);
                $n = self::corto($p['nombre'] ?? '', 200);
                if ($n === '' || !$en("SELECT 1 FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $a AND pa.proyecto_id = $pid")) return null;
                return ['actividad_id' => $a, 'nombre' => $n];
            case 'editar_descripcion':
                $a = (int)($p['actividad_id'] ?? 0);
                $t = trim((string)($p['descripcion'] ?? ''));
                if (mb_strlen($t) > 2000 || !$en("SELECT 1 FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $a AND pa.proyecto_id = $pid")) return null;
                return ['actividad_id' => $a, 'descripcion' => $t];
            case 'fijar_status':
                $a = (int)($p['actividad_id'] ?? 0);
                $st = (string)($p['status'] ?? '');
                if (!in_array($st, ['no_iniciada', 'en_proceso', 'completada'], true) || !$en("SELECT 1 FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $a AND pa.proyecto_id = $pid")) return null;
                return ['actividad_id' => $a, 'status' => $st];
            case 'marcar_sin_material':
                $a = (int)($p['actividad_id'] ?? 0);
                if (!isset($p['sin_material']) || !$en("SELECT 1 FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $a AND pa.proyecto_id = $pid")) return null;
                return ['actividad_id' => $a, 'sin_material' => empty($p['sin_material']) ? 0 : 1];
            case 'vincular_material':
                $a = (int)($p['actividad_id'] ?? 0);
                $m = (int)($p['material_id'] ?? 0);
                $rol = (string)($p['rol'] ?? 'instala');
                if (!isset(\Model\ActividadMaterial::ROLES[$rol])) $rol = 'instala';
                if (!$en("SELECT 1 FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $a AND pa.proyecto_id = $pid") || !$en("SELECT 1 FROM materiales WHERE id = $m AND proyecto_id = $pid")) return null;
                return ['actividad_id' => $a, 'material_id' => $m, 'rol' => $rol];
            case 'desvincular_material':
                $a = (int)($p['actividad_id'] ?? 0);
                $m = (int)($p['material_id'] ?? 0);
                return $en("SELECT 1 FROM actividad_materiales am JOIN actividades a ON a.id = am.actividad_id JOIN partidas pa ON pa.id = a.partida_id WHERE am.actividad_id = $a AND am.material_id = $m AND pa.proyecto_id = $pid") ? ['actividad_id' => $a, 'material_id' => $m] : null;
            case 'agregar_dia_no_habil':
                $f = self::fecha($p['fecha'] ?? null);
                if (!$f) return null;
                return ['fecha' => $f, 'motivo' => self::corto($p['motivo'] ?? 'Día no hábil', 190)];
            case 'agregar_dependencia':
                $a = (int)($p['pred'] ?? 0);
                $b = (int)($p['suc'] ?? 0);
                $tipo = $p['tipo'] ?? 'FS';
                if ($a === $b || !isset(Dependencias::TIPOS[$tipo]) || !$en("SELECT 1 FROM actividades x JOIN partidas pa ON pa.id = x.partida_id WHERE x.id = $a AND pa.proyecto_id = $pid") || !$en("SELECT 1 FROM actividades x JOIN partidas pa ON pa.id = x.partida_id WHERE x.id = $b AND pa.proyecto_id = $pid")) return null;
                return ['pred' => $a, 'suc' => $b, 'tipo' => $tipo, 'retraso' => max(-365, min(365, (int)($p['retraso'] ?? 0)))];
            case 'quitar_dependencia':
                $a = (int)($p['pred'] ?? 0);
                $b = (int)($p['suc'] ?? 0);
                return $en("SELECT 1 FROM actividad_dependencias WHERE proyecto_id = $pid AND predecesora_id = $a AND sucesora_id = $b") ? ['pred' => $a, 'suc' => $b] : null;
        }
        return null;
    }

    // ---------- persistencia ----------

    public const CORRIDAS_SIN_GUARDAR = 5;

    /**
     * Guarda un análisis nuevo (corrida) con sus hallazgos. Los análisis anteriores NO se tocan; lo ya aceptado o rechazado en cualquiera
     * de ellos no se vuelve a proponer. Los análisis sin guardar rotan (se conservan los 5 últimos).
     * @return array{corrida: int, nuevos: int, ya_resueltos: int}
     */
    public static function guardar(Proyecto $p, array $hallazgos, string $modelo = '', array $conteo = []): array
    {
        $db = self::db();
        $pid = (int)$p->id;
        $esc = fn($v) => $db->real_escape_string((string)$v);
        $sist = count(array_filter($hallazgos, fn($h) => $h['origen'] === 'sistema'));
        $db->query("INSERT INTO inconsistencias_corridas (proyecto_id, modelo, del_sistema, de_la_ia) VALUES ($pid, '" . $esc(self::corto($modelo, 150)) . "', " . (int)($conteo['del_sistema'] ?? $sist) . ', ' . (int)($conteo['de_la_ia'] ?? count($hallazgos) - $sist) . ')');
        $corrida = (int)$db->insert_id;
        \Classes\Revisiones::registrarEjecucion($pid, 'inconsistencias');
        $resueltas = [];
        foreach (self::filas("SELECT huella FROM inconsistencias WHERE proyecto_id = $pid AND estado NOT IN ('pendiente', 'obsoleta')") as $f) $resueltas[$f['huella']] = true;
        $nuevos = $actualizados = $ya = 0;
        $vistos = [];
        foreach ($hallazgos as $h) {
            if (isset($vistos[$h['huella']])) continue;
            $vistos[$h['huella']] = true;
            if (isset($resueltas[$h['huella']])) { $ya++; continue; }
            $h['solucion']['esperado'] = self::esperado($h['solucion']['accion'], $h['solucion']['params']);
            // Si ya hay un pendiente con la misma huella se actualiza (no se duplica entre corridas).
            $r = self::upsertHallazgo($pid, $corrida, $h, $modelo, ['actividades_json' => $h['actividades']]);
            if ($r === 'nuevo') $nuevos++; else $actualizados++;
        }
        $db->query("DELETE FROM inconsistencias_corridas WHERE proyecto_id = $pid AND guardada = 0 AND id NOT IN (SELECT id FROM (SELECT id FROM inconsistencias_corridas WHERE proyecto_id = $pid AND guardada = 0 ORDER BY id DESC LIMIT " . self::CORRIDAS_SIN_GUARDAR . ') t)');
        return ['corrida' => $corrida, 'nuevos' => $nuevos, 'actualizados' => $actualizados, 'ya_resueltos' => $ya];
    }

    /**
     * Guarda el registro de cada lote de la IA ({titulo, ids, estado, error, respuesta}): actividades cubiertas, hallazgos validados y
     * respuesta cruda, para consultarlo después aunque el lote no haya generado hallazgos o haya fallado.
     */
    public static function guardarLotes(Proyecto $p, int $corrida, array $lotes): int
    {
        $db = self::db();
        $pid = (int)$p->id;
        $esc = fn($v) => $db->real_escape_string((string)$v);
        $acts = Dependencias::actividades($pid);
        $n = 0;
        foreach (array_values($lotes) as $orden => $l) {
            if (!is_array($l)) continue;
            $ok = ($l['estado'] ?? 'ok') !== 'error';
            $cubiertas = [];
            foreach ((array)($l['ids'] ?? []) as $i) if (isset($acts[(int)$i])) $cubiertas[] = ['id' => (int)$i, 'codigo' => $acts[(int)$i]['codigo'], 'nombre' => $acts[(int)$i]['nombre']];
            $hallazgos = [];
            if ($ok && is_array($l['respuesta'] ?? null)) {
                foreach (self::normalizarIA($p, [$l['respuesta']]) as $h) $hallazgos[] = ['titulo' => $h['titulo'], 'severidad' => $h['severidad'], 'categoria' => $h['categoria'], 'accion' => $h['solucion']['accion']];
            }
            $resp = $ok && isset($l['respuesta']) ? mb_substr(json_encode($l['respuesta'], JSON_UNESCAPED_UNICODE), 0, 60000) : '';
            $db->query("INSERT INTO inconsistencias_lotes (proyecto_id, corrida_id, orden, titulo, estado, error, actividades_json, hallazgos_json, respuesta_json) VALUES ($pid, $corrida, " . ($orden + 1) . ", '" . $esc(self::corto($l['titulo'] ?? 'Lote ' . ($orden + 1), 150)) . "', '" . ($ok ? 'ok' : 'error') . "', '" . $esc(self::corto($l['error'] ?? '', 500)) . "', '"
                . $esc(json_encode($cubiertas, JSON_UNESCAPED_UNICODE)) . "', '" . $esc(json_encode($hallazgos, JSON_UNESCAPED_UNICODE)) . "', '" . $esc($resp) . "')");
            self::anotarHuella((int)$db->insert_id, $l, $ok);
            $n++;
        }
        return $n;
    }

    /** Estado de los datos que la solución va a tocar al momento de detectar: si cambian antes de aceptar, la solución ya no se aplica */
    private static function esperado(string $accion, array $params): ?array
    {
        if ($accion === 'ajustar_fechas' || $accion === 'ajustar_progreso') {
            $f = self::filas('SELECT fecha_inicio, fecha_fin, progreso FROM actividades WHERE id = ' . (int)$params['actividad_id'])[0] ?? null;
            if (!$f) return null;
            return $accion === 'ajustar_fechas' ? ['inicio' => $f['fecha_inicio'], 'fin' => $f['fecha_fin']] : ['progreso' => (int)$f['progreso']];
        }
        if (in_array($accion, ['ajustar_duracion', 'renombrar_actividad', 'editar_descripcion'], true)) {
            $f = self::filas('SELECT duracion_dias, fecha_fin, nombre, descripcion FROM actividades WHERE id = ' . (int)$params['actividad_id'])[0] ?? null;
            if (!$f) return null;
            return $accion === 'ajustar_duracion' ? ['dur' => (int)$f['duracion_dias'], 'fin' => $f['fecha_fin']] : ($accion === 'renombrar_actividad' ? ['nombre' => $f['nombre']] : ['descripcion' => (string)$f['descripcion']]);
        }
        return null;
    }

    // ---------- hooks de HallazgosIA ----------

    protected static function esperadoDe(int $pid, string $accion, array $params): ?array
    {
        return self::esperado($accion, $params);
    }

    protected static function ejecutarAccion(Proyecto $p, string $accion, array $x): array
    {
        return self::ejecutar($p, $accion, $x);
    }

    protected static function restaurarAccion(Proyecto $p, array $antes): array
    {
        return self::restaurar($p, $antes);
    }

    /** Actividades implicadas ya resueltas a código y nombre, su contexto actual (para el editor en línea) y la solución decodificada */
    protected static function enriquecer(int $pid, array $filas): array
    {
        $acts = Dependencias::actividades($pid);
        $ids = [];
        foreach ($filas as $x) foreach ((array)json_decode((string)$x['actividades_json'], true) as $i) $ids[(int)$i] = true;
        $extra = $rest = $mats = [];
        if ($ids) {
            $lista = implode(',', array_keys($ids));
            foreach (self::filas("SELECT id, descripcion, sin_material FROM actividades WHERE id IN ($lista)") as $f) $extra[(int)$f['id']] = $f;
            foreach (self::filas("SELECT id, actividad_id, descripcion FROM restricciones WHERE actividad_id IN ($lista) AND estado = 'activa' ORDER BY id") as $r) {
                $rest[(int)$r['actividad_id']][] = ['id' => (int)$r['id'], 'descripcion' => (string)$r['descripcion']];
            }
            foreach (self::filas("SELECT am.actividad_id, am.material_id, am.rol, m.nombre FROM actividad_materiales am JOIN materiales m ON m.id = am.material_id WHERE am.actividad_id IN ($lista) ORDER BY m.nombre") as $m) {
                $mats[(int)$m['actividad_id']][] = ['id' => (int)$m['material_id'], 'nombre' => (string)$m['nombre'], 'rol' => (string)($m['rol'] ?: 'instala')];
            }
        }
        foreach ($filas as &$x) {
            $x['id'] = (int)$x['id'];
            $x['grupo'] = (string)($x['grupo'] ?? '') !== '' ? (string)$x['grupo'] : (string)$x['categoria'];
            $x['actividades'] = array_values(array_filter(array_map(fn($i) => isset($acts[$i]) ? ['id' => $i, 'codigo' => $acts[$i]['codigo'], 'nombre' => $acts[$i]['nombre']] : null, (array)json_decode((string)$x['actividades_json'], true))));
            $x['contexto'] = array_values(array_map(function ($a) use ($acts, $extra, $rest, $mats) {
                $id = (int)$a['id'];
                $f = $acts[$id];   // fila completa de la actividad (la de $x['actividades'] solo trae código y nombre)
                return ['id' => $id, 'codigo' => $f['codigo'], 'nombre' => $f['nombre'], 'partida_id' => (int)$f['partida_id'], 'partida' => $f['partida_codigo'] . ' · ' . $f['partida'],
                    'inicio' => $f['fecha_inicio'], 'fin' => $f['fecha_fin'], 'dur' => (int)$f['duracion_dias'], 'hito' => (int)$f['hito'], 'fija' => (int)$f['fecha_fija'],
                    'progreso' => (int)$f['progreso'], 'status' => (string)$f['status'], 'descripcion' => (string)($extra[$id]['descripcion'] ?? ''),
                    'sin_material' => (int)($extra[$id]['sin_material'] ?? 0), 'restricciones' => $rest[$id] ?? [], 'materiales' => $mats[$id] ?? []];
            }, $x['actividades']));
            $x['solucion'] = json_decode($x['solucion_json'], true) ?: ['texto' => '', 'accion' => 'nota', 'params' => []];
            $x['evidencia'] = json_decode((string)($x['evidencia_json'] ?? ''), true) ?: [];
            $x['vencido'] = $x['estado'] === 'pendiente' && !empty($x['vigente_hasta']) && strtotime((string)$x['vigente_hasta']) < time();
            $x['revertible'] = $x['estado'] === 'aceptada' && $x['antes_json'] !== null;
        }
        return $filas;
    }

    // ---------- aplicar / revertir ----------

    /**
     * Simula mover una actividad SIN guardar: cuántas sucesoras se mueven, cuánto se corre el fin de obra
     * y cuántas actividades críticas hay. Se usa en «Ver impacto» antes de aceptar una fecha.
     */
    public static function simularFechas(Proyecto $p, int $aid, string $inicio, string $fin): array
    {
        $pid = (int)$p->id;
        $i = self::fecha($inicio);
        $f = self::fecha($fin);
        if (!$i || !$f || $f < $i) return ['success' => false, 'error' => 'Fechas no válidas'];
        $a = Actividad::find($aid);
        if (!$a) return ['success' => false, 'error' => 'La actividad no existe'];
        $ok = self::filas("SELECT 1 FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE a.id = $aid AND pa.proyecto_id = $pid");
        if (!$ok) return ['success' => false, 'error' => 'La actividad no pertenece al proyecto'];
        if ((int)$a->fecha_fija) return ['success' => false, 'error' => 'La actividad tiene fecha fija: quita el candado primero'];
        $finAntes = (string)(self::filas("SELECT MAX(a.fecha_fin) f FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid")[0]['f'] ?? '');
        $db = self::db();
        $db->begin_transaction();
        try {
            $a->fecha_inicio = $i;
            $a->fecha_fin = $f;
            if (!(int)$a->hito) $a->duracion_dias = max(1, (int)round((new Calendario($pid, (int)($a->calendario_id ?? 0)))->calcularDuracion($i, $f)));
            $a->guardar();
            if ($pa = Partida::find((int)$a->partida_id)) $pa->recalcularFechas();
            $movidas = \Classes\Dependencias::aplicar($p, false);
            $finDespues = (string)(self::filas("SELECT MAX(a.fecha_fin) f FROM actividades a JOIN partidas pa ON pa.id = a.partida_id WHERE pa.proyecto_id = $pid")[0]['f'] ?? '');
            $datos = \Classes\Dependencias::datos($p);
            $criticas = (int)($datos['resumen']['criticas'] ?? 0);
            $db->rollback();
        } catch (\Throwable $e) {
            $db->rollback();
            return ['success' => false, 'error' => 'No se pudo simular: ' . $e->getMessage()];
        }
        $dias = ($finAntes && $finDespues) ? (int)round((strtotime($finDespues) - strtotime($finAntes)) / 86400) : 0;
        $partes = [];
        $partes[] = $movidas ? "$movidas sucesora(s) se moverían" : 'no hay sucesoras que mover';
        if ($dias) $partes[] = 'el fin de obra se corre ' . ($dias > 0 ? '+' : '') . $dias . ' día(s)';
        else $partes[] = 'el fin de obra no cambia';
        $partes[] = "$criticas actividad(es) en ruta crítica";
        return ['success' => true, 'movidas' => $movidas, 'fin_antes' => $finAntes, 'fin_despues' => $finDespues, 'dias' => $dias, 'criticas' => $criticas,
            'mensaje' => ucfirst(implode('; ', $partes)) . '.'];
    }

    private static function refrescar(int $pid, array $partidas): void
    {
        foreach (array_unique($partidas) as $x) if ($pa = Partida::find((int)$x)) $pa->recalcularFechas();
        try {
            \Model\ActividadMaterial::sincronizarInstalacion($pid);
        } catch (\Throwable $e) {
        }
    }

    /** Restricciones activas de una actividad (bloquean el cambio de avance) */
    private static function restriccionesActivas(int $actividadId): int
    {
        return (int)(self::filas("SELECT COUNT(*) n FROM restricciones WHERE actividad_id = $actividadId AND estado = 'activa'")[0]['n'] ?? 0);
    }

    /** @return array{0: bool, 1: string, 2: ?array} resultado, mensaje y valores previos (null si la acción no cambia datos) */
    private static function ejecutar(Proyecto $p, string $accion, array $x): array
    {
        $pid = (int)$p->id;
        $db = self::db();
        switch ($accion) {
            case 'nota':
                return [true, 'Marcada como atendida (no se cambió ningún dato)', null];
            case 'ajustar_fechas':
                $a = Actividad::find($x['actividad_id']);
                if ((int)$a->fecha_fija) return [false, 'La actividad tiene fecha fija: quita el candado primero', null];
                $antes = ['accion' => $accion, 'actividad_id' => (int)$a->id, 'inicio' => $a->fecha_inicio, 'fin' => $a->fecha_fin, 'dur' => (int)$a->duracion_dias];
                $foto = FotoDatos::tomar($pid, FotoDatos::PROGRAMA);
                $a->fecha_inicio = $x['inicio'];
                $a->fecha_fin = $x['fin'];
                if (!(int)$a->hito) $a->duracion_dias = $x['dur'] ?? max(1, (int)round((new Calendario($pid, (int)($a->calendario_id ?? 0)))->calcularDuracion($x['inicio'], $x['fin'])));
                $a->guardar();
                self::refrescar($pid, [$a->partida_id]);
                // Si el proyecto tiene dependencias automáticas, las sucesoras se mueven con ella.
                $movidas = \Classes\Dependencias::propagar($p);
                // Todo lo que se movió (también las sucesoras) queda anotado para que «Revertir» lo regrese completo
                $antes['filas'] = FotoDatos::diferencia($foto, FotoDatos::tomar($pid, FotoDatos::PROGRAMA));
                return [true, "«{$a->codigo}» ahora va del {$x['inicio']} al {$x['fin']}" . ($movidas ? " · {$movidas} sucesora(s) reprogramada(s)" : ''), $antes];
            case 'sincronizar_status':
                $a = Actividad::find($x['actividad_id']);
                if (!$a) return [false, 'La actividad ya no existe', null];
                $antes = ['accion' => $accion, 'actividad_id' => (int)$a->id, 'progreso' => (int)$a->progreso, 'status' => $a->status];
                $a->sincronizarStatus();
                Actividad::omitirCompuertaCalidad(true);
                try { $a->guardar(); } finally { Actividad::omitirCompuertaCalidad(false); }
                return [true, "«{$a->codigo}»: avance {$a->progreso}%, estatus {$a->status}", $antes];
            case 'ajustar_progreso':
                $a = Actividad::find($x['actividad_id']);
                if (!$a) return [false, 'La actividad ya no existe', null];
                $n = self::restriccionesActivas((int)$a->id);
                if ($n > 0) return [false, "La actividad tiene $n restricción(es) activa(s): resuélvelas antes de cambiar el avance.", null];
                // Compuerta de calidad: si el avance pasa el tope del ITP/NC, solo se aplica con confirmación explícita.
                try {
                    $bloqueo = \Classes\Calidad::bloqueo($pid, (int)$a->id, (int)$a->progreso);
                    if ($bloqueo && (int)$x['progreso'] > (int)$bloqueo['tope'] && empty($x['confirmar_compuerta'])) {
                        return [false, 'La compuerta de calidad topa el avance en ' . (int)$bloqueo['tope'] . ' % (' . ($bloqueo['motivo'] ?? 'ITP o no conformidad') . '). Marca «omitir compuerta» si el admin decide corregirlo igual.', null];
                    }
                } catch (\Throwable $e) {
                }
                $antes = ['accion' => $accion, 'actividad_id' => (int)$a->id, 'progreso' => (int)$a->progreso, 'status' => $a->status];
                $a->progreso = $x['progreso'];
                $a->sincronizarStatus();
                // Corrección de datos aprobada por el admin: no la detiene la compuerta de calidad
                Actividad::omitirCompuertaCalidad(true);
                try { $a->guardar(); } finally { Actividad::omitirCompuertaCalidad(false); }
                return [true, "«{$a->codigo}»: avance {$a->progreso}%, estatus {$a->status}", $antes];
            case 'recalcular_partida':
                $pa = Partida::find($x['partida_id']);
                $antes = ['accion' => $accion, 'partida_id' => (int)$pa->id, 'inicio' => $pa->fecha_inicio, 'fin' => $pa->fecha_fin];
                $pa->recalcularFechas();
                return [true, "Partida «{$pa->codigo}» recalculada", $antes];
            case 'marcar_comprado':
                $f = self::filas("SELECT compra FROM materiales WHERE id = " . (int)$x['material_id'] . " AND proyecto_id = $pid")[0] ?? null;
                if (!$f) return [false, 'Material no encontrado', null];
                $db->query("UPDATE materiales SET compra = 'comprado' WHERE id = " . (int)$x['material_id']);
                return [true, 'Material marcado como comprado', ['accion' => $accion, 'material_id' => (int)$x['material_id'], 'compra' => $f['compra']]];
            case 'resolver_restriccion':
                $f = self::filas('SELECT estado, actividad_id, subactividad_id FROM restricciones WHERE id = ' . (int)$x['restriccion_id'])[0] ?? null;
                if (!$f) return [false, 'Restricción no encontrada', null];
                $db->query("UPDATE restricciones SET estado = 'resuelta' WHERE id = " . (int)$x['restriccion_id']);
                try { VplanRestricciones::sincronizarPorNodo($pid, (int)$f['actividad_id'], $f['subactividad_id'] ? (int)$f['subactividad_id'] : null, (int)$x['restriccion_id']); } catch (\Throwable $e) { error_log('Vplan restricciones (inconsistencias): ' . $e->getMessage()); }
                return [true, 'Restricción marcada como resuelta', ['accion' => $accion, 'restriccion_id' => (int)$x['restriccion_id'], 'estado' => $f['estado']]];
            case 'ajustar_duracion':
                $a = Actividad::find($x['actividad_id']);
                if ((int)$a->fecha_fija) return [false, 'La actividad tiene fecha fija: quita el candado primero', null];
                $antes = ['accion' => $accion, 'actividad_id' => (int)$a->id, 'inicio' => $a->fecha_inicio, 'fin' => $a->fecha_fin, 'dur' => (int)$a->duracion_dias];
                $foto = FotoDatos::tomar($pid, FotoDatos::PROGRAMA);
                $a->duracion_dias = $x['dur'];
                $a->fecha_fin = (int)$a->hito ? $a->fecha_inicio : (new Calendario($pid, (int)($a->calendario_id ?? 0)))->calcularFechaFin($a->fecha_inicio, $x['dur']);
                $a->guardar();
                self::refrescar($pid, [$a->partida_id]);
                $movidas = \Classes\Dependencias::propagar($p);
                // Todo lo que se movió (también las sucesoras) queda anotado para que «Revertir» lo regrese completo
                $antes['filas'] = FotoDatos::diferencia($foto, FotoDatos::tomar($pid, FotoDatos::PROGRAMA));
                return [true, "«{$a->codigo}» ahora dura {$x['dur']} d hábiles y termina el {$a->fecha_fin}" . ($movidas ? " · {$movidas} sucesora(s) reprogramada(s)" : ''), $antes];
            case 'renombrar_actividad':
                $a = Actividad::find($x['actividad_id']);
                $antes = ['accion' => $accion, 'actividad_id' => (int)$a->id, 'nombre' => $a->nombre];
                $a->nombre = $x['nombre'];
                $a->guardar();
                return [true, "Actividad «{$a->codigo}» renombrada a «{$x['nombre']}»", $antes];
            case 'editar_descripcion':
                $a = Actividad::find($x['actividad_id']);
                $antes = ['accion' => $accion, 'actividad_id' => (int)$a->id, 'descripcion' => $a->descripcion];
                $a->descripcion = $x['descripcion'];
                $a->guardar();
                return [true, "Descripción de «{$a->codigo}» actualizada", $antes];
            case 'fijar_status':
                $a = Actividad::find($x['actividad_id']);
                if (!$a) return [false, 'La actividad ya no existe', null];
                $n = self::restriccionesActivas((int)$a->id);
                if ($n > 0) return [false, "La actividad tiene $n restricción(es) activa(s): resuélvelas antes de cambiar el estatus.", null];
                $antes = ['accion' => $accion, 'actividad_id' => (int)$a->id, 'status' => $a->status];
                $db->query("UPDATE actividades SET status = '" . $db->real_escape_string($x['status']) . "' WHERE id = " . (int)$a->id);
                return [true, "Estatus de «{$a->codigo}» puesto en «{$x['status']}»", $antes];
            case 'marcar_sin_material':
                $a = Actividad::find($x['actividad_id']);
                if (!$a) return [false, 'La actividad ya no existe', null];
                $antes = ['accion' => $accion, 'actividad_id' => (int)$a->id, 'sin_material' => (int)$a->sin_material];
                $db->query('UPDATE actividades SET sin_material = ' . (int)$x['sin_material'] . ' WHERE id = ' . (int)$a->id);
                return [true, $x['sin_material'] ? 'Actividad marcada como «sin material»' : 'Actividad marcada como que sí requiere material', $antes];
            case 'vincular_material':
                $ya = self::filas('SELECT rol FROM actividad_materiales WHERE actividad_id = ' . (int)$x['actividad_id'] . ' AND material_id = ' . (int)$x['material_id'])[0] ?? null;
                $antes = ['accion' => $accion, 'actividad_id' => (int)$x['actividad_id'], 'material_id' => (int)$x['material_id'], 'rol' => $ya['rol'] ?? null];
                $db->query('INSERT INTO actividad_materiales (actividad_id, material_id, rol) VALUES (' . (int)$x['actividad_id'] . ', ' . (int)$x['material_id'] . ", '" . $db->real_escape_string($x['rol']) . "') ON DUPLICATE KEY UPDATE rol = VALUES(rol)");
                \Model\ActividadMaterial::sincronizarInstalacion($pid);
                $mn = self::filas('SELECT nombre FROM materiales WHERE id = ' . (int)$x['material_id'])[0]['nombre'] ?? '';
                return [true, 'Material «' . self::corto($mn, 60) . "» vinculado a la actividad ({$x['rol']})", $antes];
            case 'desvincular_material':
                $f = self::filas('SELECT rol FROM actividad_materiales WHERE actividad_id = ' . (int)$x['actividad_id'] . ' AND material_id = ' . (int)$x['material_id'])[0] ?? null;
                if (!$f) return [false, 'El material ya no está vinculado a la actividad', null];
                $db->query('DELETE FROM actividad_materiales WHERE actividad_id = ' . (int)$x['actividad_id'] . ' AND material_id = ' . (int)$x['material_id']);
                \Model\ActividadMaterial::sincronizarInstalacion($pid);
                return [true, 'Material desvinculado de la actividad', ['accion' => $accion, 'actividad_id' => (int)$x['actividad_id'], 'material_id' => (int)$x['material_id'], 'rol' => $f['rol']]];
            case 'agregar_dia_no_habil':
                $ya = self::filas("SELECT id FROM calendario_festivos WHERE proyecto_id = $pid AND fecha = '" . $db->real_escape_string($x['fecha']) . "'")[0] ?? null;
                if ($ya) return [false, 'Ese día ya está marcado como no hábil', null];
                $db->query("INSERT INTO calendario_festivos (proyecto_id, fecha, motivo, tipo) VALUES ($pid, '" . $db->real_escape_string($x['fecha']) . "', '" . $db->real_escape_string($x['motivo']) . "', 'clima')");
                return [true, "Día {$x['fecha']} marcado como no hábil ({$x['motivo']})", ['accion' => $accion, 'festivo_id' => (int)$db->insert_id]];
            case 'agregar_dependencia':
                $prev = self::filas("SELECT tipo, retraso FROM actividad_dependencias WHERE proyecto_id = $pid AND predecesora_id = " . (int)$x['pred'] . ' AND sucesora_id = ' . (int)$x['suc'])[0] ?? null;
                [$ok, $msg] = Dependencias::guardar($pid, (int)$x['pred'], (int)$x['suc'], $x['tipo'], (int)$x['retraso']);
                if (!$ok) return [false, $msg, null];
                return [true, 'Relación agregada (' . $x['tipo'] . ')', ['accion' => $accion, 'pred' => (int)$x['pred'], 'suc' => (int)$x['suc'], 'previa' => $prev ? ['tipo' => $prev['tipo'], 'retraso' => (int)$prev['retraso']] : null]];
            case 'quitar_dependencia':
                $f = self::filas("SELECT tipo, retraso FROM actividad_dependencias WHERE proyecto_id = $pid AND predecesora_id = " . (int)$x['pred'] . ' AND sucesora_id = ' . (int)$x['suc'])[0] ?? null;
                if (!$f) return [false, 'La relación ya no existe', null];
                $db->query("DELETE FROM actividad_dependencias WHERE proyecto_id = $pid AND predecesora_id = " . (int)$x['pred'] . ' AND sucesora_id = ' . (int)$x['suc']);
                return [true, 'Relación eliminada', ['accion' => $accion, 'pred' => (int)$x['pred'], 'suc' => (int)$x['suc'], 'tipo' => $f['tipo'], 'retraso' => (int)$f['retraso']]];
        }
        return [false, 'Acción no permitida', null];
    }

    private static function restaurar(Proyecto $p, array $a): array
    {
        $pid = (int)$p->id;
        $db = self::db();
        if (isset($a['filas'])) {
            foreach (FotoDatos::conflictos($a['filas']) as $i => $q) {
                $f = $a['filas'][$i];
                if ($f['t'] === 'actividades' && (int)$f['k'] === (int)$a['actividad_id']) return [false, 'Las fechas de la ' . $q . ' se cambiaron después: corrígelas a mano para no perder ese cambio.'];
            }
            $r = FotoDatos::restaurar($a['filas']);
            return [true, $r['omitidas'] ? 'No se tocó lo que alguien cambió después: ' . implode(', ', array_slice($r['omitidas'], 0, 5)) : ''];
        }
        switch ($a['accion'] ?? '') {
            case 'ajustar_fechas':
                $x = Actividad::find($a['actividad_id']);
                if (!$x) return [false, 'La actividad ya no existe'];
                $x->fecha_inicio = $a['inicio'];
                $x->fecha_fin = $a['fin'];
                $x->duracion_dias = $a['dur'];
                $x->guardar();
                self::refrescar($pid, [$x->partida_id]);
                return [true, ''];
            case 'sincronizar_status':
            case 'ajustar_progreso':
                $x = Actividad::find($a['actividad_id']);
                if (!$x) return [false, 'La actividad ya no existe'];
                $x->progreso = $a['progreso'];
                $x->status = $a['status'];
                $x->guardar();
                return [true, ''];
            case 'recalcular_partida':
                $db->query('UPDATE partidas SET fecha_inicio = ' . ($a['inicio'] ? "'" . $db->real_escape_string($a['inicio']) . "'" : 'NULL') . ', fecha_fin = ' . ($a['fin'] ? "'" . $db->real_escape_string($a['fin']) . "'" : 'NULL') . ' WHERE id = ' . (int)$a['partida_id'] . " AND proyecto_id = $pid");
                return [true, ''];
            case 'ajustar_duracion':
                $x = Actividad::find($a['actividad_id']);
                if (!$x) return [false, 'La actividad ya no existe'];
                $x->fecha_inicio = $a['inicio'];
                $x->fecha_fin = $a['fin'];
                $x->duracion_dias = $a['dur'];
                $x->guardar();
                self::refrescar($pid, [$x->partida_id]);
                return [true, ''];
            case 'renombrar_actividad':
                $x = Actividad::find($a['actividad_id']);
                if (!$x) return [false, 'La actividad ya no existe'];
                $x->nombre = $a['nombre'];
                $x->guardar();
                return [true, ''];
            case 'editar_descripcion':
                $x = Actividad::find($a['actividad_id']);
                if (!$x) return [false, 'La actividad ya no existe'];
                $x->descripcion = $a['descripcion'];
                $x->guardar();
                return [true, ''];
            case 'fijar_status':
                $db->query("UPDATE actividades SET status = '" . $db->real_escape_string($a['status']) . "' WHERE id = " . (int)$a['actividad_id']);
                return [true, ''];
            case 'marcar_sin_material':
                $db->query('UPDATE actividades SET sin_material = ' . (int)$a['sin_material'] . ' WHERE id = ' . (int)$a['actividad_id']);
                return [true, ''];
            case 'vincular_material':
                if ($a['rol'] === null) $db->query('DELETE FROM actividad_materiales WHERE actividad_id = ' . (int)$a['actividad_id'] . ' AND material_id = ' . (int)$a['material_id']);
                else $db->query("UPDATE actividad_materiales SET rol = '" . $db->real_escape_string($a['rol']) . "' WHERE actividad_id = " . (int)$a['actividad_id'] . ' AND material_id = ' . (int)$a['material_id']);
                \Model\ActividadMaterial::sincronizarInstalacion($pid);
                return [true, ''];
            case 'desvincular_material':
                $db->query("INSERT IGNORE INTO actividad_materiales (actividad_id, material_id, rol) VALUES (" . (int)$a['actividad_id'] . ', ' . (int)$a['material_id'] . ", '" . $db->real_escape_string((string)$a['rol']) . "')");
                \Model\ActividadMaterial::sincronizarInstalacion($pid);
                return [true, ''];
            case 'agregar_dia_no_habil':
                $db->query('DELETE FROM calendario_festivos WHERE id = ' . (int)$a['festivo_id'] . " AND proyecto_id = $pid");
                return [true, ''];
            case 'marcar_comprado':
                $db->query("UPDATE materiales SET compra = '" . $db->real_escape_string($a['compra']) . "' WHERE id = " . (int)$a['material_id'] . " AND proyecto_id = $pid");
                return [true, ''];
            case 'resolver_restriccion':
                $fr = self::filas('SELECT actividad_id, subactividad_id FROM restricciones WHERE id = ' . (int)$a['restriccion_id'])[0] ?? null;
                $db->query("UPDATE restricciones SET estado = '" . $db->real_escape_string($a['estado']) . "' WHERE id = " . (int)$a['restriccion_id']);
                if ($fr) {
                    try { VplanRestricciones::sincronizarPorNodo($pid, (int)$fr['actividad_id'], $fr['subactividad_id'] ? (int)$fr['subactividad_id'] : null, (int)$a['restriccion_id']); } catch (\Throwable $e) { error_log('Vplan restricciones (revertir): ' . $e->getMessage()); }
                }
                return [true, ''];
            case 'agregar_dependencia':
                if ($a['previa']) $db->query("UPDATE actividad_dependencias SET tipo = '" . $db->real_escape_string($a['previa']['tipo']) . "', retraso = " . (int)$a['previa']['retraso'] . " WHERE proyecto_id = $pid AND predecesora_id = " . (int)$a['pred'] . ' AND sucesora_id = ' . (int)$a['suc']);
                else $db->query("DELETE FROM actividad_dependencias WHERE proyecto_id = $pid AND predecesora_id = " . (int)$a['pred'] . ' AND sucesora_id = ' . (int)$a['suc']);
                return [true, ''];
            case 'quitar_dependencia':
                $db->query("INSERT IGNORE INTO actividad_dependencias (proyecto_id, predecesora_id, sucesora_id, tipo, retraso) VALUES ($pid, " . (int)$a['pred'] . ', ' . (int)$a['suc'] . ", '" . $db->real_escape_string($a['tipo']) . "', " . (int)$a['retraso'] . ')');
                return [true, ''];
        }
        return [false, 'No se puede revertir esta acción'];
    }
}
