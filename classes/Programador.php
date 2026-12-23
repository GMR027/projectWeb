<?php

namespace Classes;

use Model\Proyecto;

/**
 * Programador de actividades (IA): calcula un programa PROPUESTO que el usuario compara con el vigente y acepta por partida.
 *
 * Qué se adelanta lo decide el sistema (Adelantos) con las relaciones, los materiales y las restricciones; las fechas, el motor de calendario
 * (RutaCritica). La IA solo explica el resultado. Traslapes y predecesoras faltantes se sugieren, no se aplican. Nada de esto toca `actividades`.
 */
class Programador
{
    use AccesoDb;

    private const ADMIN = '/\b(tr[aá]mite|permiso|licencia|autorizaci[oó]n|aprobaci[oó]n|submittal|compra|adquisici[oó]n|contrataci[oó]n|cotizaci[oó]n|licitaci[oó]n|ingenier[ií]a|planos?|dise[nñ]o|estudio|dictamen|certificaci[oó]n|fianza|seguro|entrega de documentaci[oó]n|memoria|catalogo|cat[aá]logo|conciliaci[oó]n|estimaci[oó]n|programa de|gesti[oó]n|solicitud|revisi[oó]n de)\b/iu';
    private const SEVERIDADES = ['baja' => 1, 'media' => 2, 'alta' => 3, 'critica' => 4];
    public const CATEGORIAS_MEJORA = ['inconsistencia', 'relacion_faltante', 'duracion', 'riesgo', 'dato_faltante', 'oportunidad'];

    // ---------- contexto ----------

    /** Todo lo que el modelo necesita saber del proyecto (solo actividades; las partidas son separadores) */
    public static function contexto(Proyecto $p, ?string $hoy = null): array
    {
        $pid = (int)$p->id;
        $hoy ??= date('Y-m-d');
        $acts = Dependencias::actividades($pid);
        $extra = [];
        foreach (self::filas("SELECT a.id, a.descripcion, a.prioridad, a.sin_material FROM actividades a JOIN partidas p ON p.id = a.partida_id WHERE p.proyecto_id = $pid") as $f) $extra[(int)$f['id']] = $f;

        $mats = [];
        foreach (self::filas(
            "SELECT am.actividad_id, m.id, m.nombre, m.compra, m.fecha_compra_prog, m.fecha_entrega_prog, m.fecha_entrega_real,
                    (SELECT s.estatus FROM submittal_materiales sm JOIN submittals s ON s.id = sm.submittal_id WHERE sm.material_id = m.id
                     ORDER BY (s.estatus IN ('aprobado','aprobado_an')) DESC, s.fecha DESC LIMIT 1) AS submittal
             FROM actividad_materiales am JOIN materiales m ON m.id = am.material_id WHERE m.proyecto_id = $pid"
        ) as $f) $mats[(int)$f['actividad_id']][] = $f;

        // Disponibilidad efectiva por materiales (incluye sus propios prerrequisitos)
        $dispMat = DependenciasMateriales::disponibilidad($pid);
        $nombresMat = [];
        foreach (DependenciasMateriales::materiales($pid) as $mid => $mm) $nombresMat[$mid] = $mm['nombre'];
        $cadenasMat = array_map(fn($r) => [
            'pred' => $nombresMat[$r['pred']] ?? ('#' . $r['pred']), 'suc' => $nombresMat[$r['suc']] ?? ('#' . $r['suc']),
            'requisito' => $r['requisito'], 'retraso' => (int)$r['retraso'],
        ], array_slice(DependenciasMateriales::relaciones($pid), 0, 40));

        $restr = [];
        foreach (self::filas("SELECT r.actividad_id, r.descripcion, r.fecha, t.nombre AS tipo FROM restricciones r JOIN tipos_restriccion t ON t.id = r.tipo_id JOIN actividades a ON a.id = r.actividad_id JOIN partidas p ON p.id = a.partida_id WHERE p.proyecto_id = $pid AND r.estado = 'activa'") as $f) $restr[(int)$f['actividad_id']][] = $f;

        $preds = [];
        foreach (Dependencias::relaciones($pid) as $r) $preds[$r['suc']][] = ['id' => $r['pred'], 'tipo' => $r['tipo'], 'retraso' => $r['retraso']];

        $lista = [];
        foreach ($acts as $id => $a) {
            $m = [];
            foreach ($mats[$id] ?? [] as $x) {
                $c = $dispMat['materiales'][(int)$x['id']] ?? null;
                $m[] = [
                    'id' => (int)$x['id'], 'nombre' => self::corto($x['nombre'], 80), 'compra' => $x['compra'], 'compra_prog' => $x['fecha_compra_prog'],
                    'entrega_prog' => $x['fecha_entrega_prog'], 'entrega_real' => $x['fecha_entrega_real'], 'submittal' => $x['submittal'],
                    'disponible' => $c['entrega_ef'] ?? null, 'bloqueado' => (bool)($c['bloqueado'] ?? false),
                    'requiere' => array_values(array_map(fn($mid) => $nombresMat[$mid] ?? ('#' . $mid), $c['requiere'] ?? [])),
                ];
            }
            $lista[$id] = [
                'id' => $id, 'codigo' => $a['codigo'], 'partida' => $a['partida_codigo'] . ' ' . $a['partida'], 'nombre' => $a['nombre'],
                'descripcion' => self::corto($extra[$id]['descripcion'] ?? '', 200), 'inicio' => $a['fecha_inicio'], 'fin' => $a['fecha_fin'], 'dur' => (int)$a['duracion_dias'],
                'hito' => (int)$a['hito'], 'progreso' => (int)$a['progreso'], 'prioridad' => $extra[$id]['prioridad'] ?? 'media', 'fija' => (int)$a['fecha_fija'],
                'sin_material' => (int)($extra[$id]['sin_material'] ?? 0), 'predecesoras' => $preds[$id] ?? [], 'materiales' => $m,
                'restricciones' => array_map(fn($r) => ['tipo' => $r['tipo'], 'descripcion' => self::corto($r['descripcion'], 160), 'fecha' => $r['fecha']], $restr[$id] ?? []),
            ];
        }

        $bitacora = array_map(fn($f) => ['id' => (int)$f['id'], 'fecha' => $f['fecha'], 'depto' => $f['departamento'], 'importancia' => $f['importancia'], 'texto' => self::corto($f['descripcion'], 320)],
            self::filas("SELECT id, fecha, departamento, importancia, descripcion FROM bitacora WHERE proyecto_id = $pid ORDER BY FIELD(importancia,'critica','alta','media','baja'), fecha DESC LIMIT 40"));
        $reportes = [];
        foreach (self::filas("SELECT id, fecha, area, comentarios, actividades_json FROM reportes_diarios WHERE proyecto_id = $pid AND comentarios <> '' ORDER BY fecha DESC LIMIT 15") as $f) {
            $reportes[] = ['id' => (int)$f['id'], 'fecha' => $f['fecha'], 'area' => $f['area'], 'texto' => self::corto($f['comentarios'], 320), 'actividades' => array_values(array_filter((array)json_decode((string)$f['actividades_json'], true), 'is_int'))];
        }

        $cal = new Calendario($pid);
        $festivos = array_column(self::filas("SELECT fecha FROM calendario_festivos WHERE proyecto_id = $pid AND fecha >= '$hoy' ORDER BY fecha LIMIT 40"), 'fecha');
        $jornada = [];
        for ($d = 1; $d <= 7; $d++) $jornada[$d] = $cal->getFactor(date('Y-m-d', strtotime("next monday +" . ($d - 1) . " day")));

        return [
            'proyecto' => ['id' => $pid, 'nombre' => $p->nombre, 'inicio' => $p->fecha_inicio, 'fin' => $p->fecha_fin], 'hoy' => $hoy,
            'jornada_lun_a_dom' => array_values($jornada), 'festivos_proximos' => $festivos,
            'actividades' => $lista, 'bitacora' => $bitacora, 'reportes' => $reportes,
            'dependencias_materiales' => $cadenasMat,
            'obstaculos' => self::obstaculosObjetivos($lista, $hoy),
        ];
    }

    /** Obstáculos que se detectan sin IA, con los datos del propio sistema */
    public static function obstaculosObjetivos(array $acts, string $hoy): array
    {
        $out = [];
        foreach ($acts as $a) {
            if ($a['progreso'] >= 100) continue;
            foreach ($a['materiales'] as $m) {
                $entrega = $m['entrega_real'] ?: $m['entrega_prog'];
                if (!$m['entrega_real'] && $m['entrega_prog'] && $m['entrega_prog'] > $a['inicio']) {
                    $out[] = self::obst([$a['id']], 'material', $m['entrega_prog'] > $a['fin'] ? 'alta' : 'media', "«{$m['nombre']}» llega el {$m['entrega_prog']} y la actividad inicia el {$a['inicio']}", 'Adelantar la compra o mover el inicio hasta la entrega', 'sistema', $m['entrega_prog']);
                } elseif (!$entrega && $m['compra'] !== 'comprado') {
                    $out[] = self::obst([$a['id']], 'material', 'media', "«{$m['nombre']}» sin comprar y sin fecha de entrega programada", 'Programar la compra y fijar fecha de entrega', 'sistema');
                }
                // La disponibilidad efectiva incluye los materiales que este requiere
                $disp = $m['disponible'] ?? null;
                $req = $m['requiere'] ?? [];
                if (!$m['entrega_real'] && $req) {
                    if ($disp === null) {
                        $out[] = self::obst([$a['id']], 'material', 'alta', "«{$m['nombre']}» no tiene fecha disponible: requiere " . implode(', ', $req), 'Programar la entrega de los materiales prerrequisito', 'sistema');
                    } elseif ($disp > $a['inicio'] && $disp !== ($m['entrega_prog'] ?: null)) {
                        $out[] = self::obst([$a['id']], 'material', $disp > $a['fin'] ? 'alta' : 'media', "«{$m['nombre']}» no está disponible hasta el {$disp} porque requiere " . implode(', ', $req) . " y la actividad inicia el {$a['inicio']}", 'Adelantar los prerrequisitos o mover el inicio', 'sistema', $disp);
                    }
                }
                if (in_array($m['submittal'], ['enviado', 'rechazado'], true) && !$m['entrega_real']) {
                    $out[] = self::obst([$a['id']], 'submittal', $m['submittal'] === 'rechazado' ? 'alta' : 'media', "Submittal de «{$m['nombre']}» " . ($m['submittal'] === 'rechazado' ? 'rechazado (hay que reenviarlo)' : 'aún en revisión'), 'Dar seguimiento a la aprobación antes de comprar', 'sistema');
                }
            }
            foreach ($a['restricciones'] as $r) {
                $out[] = self::obst([$a['id']], 'restriccion', ($r['fecha'] && $r['fecha'] < $hoy) ? 'alta' : 'media', "Restricción activa ({$r['tipo']}): {$r['descripcion']}", 'Liberar la restricción antes del inicio', 'sistema');
            }
        }
        return $out;
    }

    private static function obst(array $ids, string $fuente, string $sev, string $desc, string $rec, string $origen, ?string $fecha = null): array
    {
        return ['actividades' => $ids, 'fuente' => $fuente, 'severidad' => $sev, 'descripcion' => $desc, 'recomendacion' => $rec, 'origen' => $origen, 'fecha' => $fecha];
    }

    // ---------- fase 1 (sin IA): qué analizar y cómo empacarlo ----------

    /** Clasificación por palabras clave del nombre/descripción; la IA solo la corrige cuando se equivoca */
    public static function clasificar(array $a): string
    {
        return preg_match(self::ADMIN, $a['nombre'] . ' ' . $a['descripcion']) ? 'administrativa' : 'operativa';
    }

    /** Solo lo que aún puede cambiar: lo iniciado, terminado o los hitos no se analizan ni se mueven */
    public static function analizables(array $ctx): array
    {
        return array_filter($ctx['actividades'], fn($a) => $a['progreso'] === 0 && !$a['hito'] && !$a['fija']);
    }

    /** Motor y cálculo de adelantos sobre las relaciones vigentes: [Calendario, RutaCritica, relaciones, Adelantos] */
    private static function motor(array $ctx): array
    {
        $pid = (int)$ctx['proyecto']['id'];
        $cal = new Calendario($pid);
        $motor = new RutaCritica($cal);
        $rels = [];
        foreach (Dependencias::relaciones($pid) as $r) $rels[] = ['id' => count($rels) + 1] + $r;
        return [$cal, $motor, $rels, new Adelantos($ctx, $rels, $cal, $motor)];
    }

    private static function titular(string $actual, string $prop, int $dif, int $adelantadas): string
    {
        $f = fn(string $d) => date('d/m/Y', strtotime($d));
        if ($dif === 0) return 'La fecha final de la obra no cambia: ' . $f($actual) . '.' . ($adelantadas ? '' : ' No hay actividades que se puedan adelantar.');
        return 'La obra terminaría el ' . $f($prop) . ' en vez del ' . $f($actual) . ': ' . abs($dif) . ' día(s) hábil(es) ' . ($dif < 0 ? 'antes' : 'después') . '.';
    }

    /** Hechos ya calculados, una línea por dato: con ellos la IA redacta la explicación y contra ellos se comprueba */
    private static function hechos(array $ctx, Adelantos $ad): string
    {
        $a = $ctx['actividades'];
        $l = ['Actividades que se pueden adelantar: ' . count($ad->adelantar) . '.'];
        $orden = $ad->adelantar;
        uasort($orden, fn($x, $y) => $y['dias'] <=> $x['dias']);
        foreach (array_slice($orden, 0, 3, true) as $id => $x) $l[] = "{$a[$id]['codigo']} " . self::corto($a[$id]['nombre'], 50) . ": {$x['motivo']}";
        foreach (array_slice($ad->detenidas, 0, 2, true) as $id => $m) $l[] = "{$a[$id]['codigo']} " . self::corto($a[$id]['nombre'], 50) . ' no se puede adelantar: ' . self::corto($m, 130) . '.';
        return implode("\n", $l);
    }

    /**
     * Una sola pregunta a la IA: que explique la propuesta ya calculada. Su respuesta no mueve fechas ni relaciones.
     * @return list<array{titulo: string, prompt: string, ids: list<int>, esquema: array}>
     */
    public static function lotes(array $ctx): array
    {
        if (!self::analizables($ctx)) return [];
        $ad = self::motor($ctx)[3];
        $prompt = "Eres un programador de obra con experiencia. El sistema ya calculó qué se puede adelantar. Explícaselo al residente en UN párrafo de máximo 70 palabras, con frases completas y usando solo los HECHOS. "
            . "Copia cifras, fechas y códigos tal cual; no hables de la fecha final de la obra, no des recomendaciones ni agregues causas.\n\n## HECHOS\n" . self::hechos($ctx, $ad) . "\n\nDevuelve SOLO un JSON: {\"resumen\":\"\"}";
        return [['titulo' => 'la propuesta', 'ids' => array_keys(self::analizables($ctx)), 'prompt' => $prompt,
            'esquema' => ['type' => 'object', 'properties' => ['resumen' => ['type' => 'string']], 'required' => ['resumen']]]];
    }

    /** Las apps de escritorio anteriores piden estas dos fases: ya no hacen falta (el sistema calcula lo que antes adivinaba la IA) */
    public static function integracion(array $ctx, array $respuestas): ?array
    {
        return null;
    }

    public static function revision(Proyecto $p, array $respuestas, ?string $hoy = null): ?array
    {
        return null;
    }

    /** Sugerencias calculadas. Nada de esto se aplica solo: son decisiones de quien conoce la obra */
    private static function mejoras(array $ctx, Adelantos $ad): array
    {
        $a = $ctx['actividades'];
        $nom = fn(int $id) => $a[$id]['codigo'] . ' ' . self::corto($a[$id]['nombre'], 60);
        $out = [];
        $poner = function (array $ids, string $cat, string $sev, string $h, string $m) use (&$out) { $out[] = ['actividades' => $ids, 'categoria' => $cat, 'severidad' => $sev, 'hallazgo' => $h, 'mejora' => $m]; };
        if ($ad->sinEfecto) $poner(array_slice(array_values(array_unique(array_column($ad->sinEfecto, 'suc'))), 0, 12), 'inconsistencia', 'alta',
            count($ad->sinEfecto) . ' relación(es) tienen un adelanto mayor que la actividad anterior: no la hacen esperar.', 'Revisa el adelanto en Dependencias. Aquí se calcularon como si no lo tuvieran.');
        foreach ($ad->traslapes($ctx) as $t) $poner([$t['pred'], $t['suc']], 'oportunidad', 'media',
            "Empezar «{$nom($t['suc'])}» cuando «{$nom($t['pred'])}» vaya a la mitad ganaría {$t['gana']} día(s) hábil(es) más en la fecha final.", 'No se aplicó: si en tu obra es posible, cambia la relación en Dependencias y vuelve a analizar.');
        foreach (array_slice($ad->detenidas, 0, 6, true) as $id => $m) $poner([$id], 'dato_faltante', 'media', "«{$nom($id)}» podría empezar antes, pero $m.", 'Resuélvelo para poder adelantarla.');
        foreach ($ad->sinPredecesora() as $x) $poner([$x['id']], 'relacion_faltante', 'media', "«{$nom($x['id'])}» no dice qué debe terminar antes, así que no se calculó si puede adelantarse.",
            'Agrega su predecesora en Dependencias. Terminan antes: ' . implode('; ', array_map($nom, array_slice($x['candidatas'], 0, 3))) . '.');
        usort($out, fn($x, $y) => self::SEVERIDADES[$y['severidad']] <=> self::SEVERIDADES[$x['severidad']]);
        return $out;
    }

    // ---------- programa propuesto ----------

    /**
     * Calcula el programa propuesto: qué se adelanta (Adelantos), qué estaba vencido y qué espera material. La IA solo aporta la explicación;
     * sin su respuesta la propuesta es la misma.
     * @param array $respuestas lista de arrays decodificados (uno por lote)
     * @return array{resumen: array, filas: array}
     */
    public static function construir(Proyecto $p, array $respuestas, ?string $hoy = null): array
    {
        $hoy ??= date('Y-m-d');
        $ctx = self::contexto($p, $hoy);
        $acts = $ctx['actividades'];
        [$cal, $motor, $rels, $ad] = self::motor($ctx);
        $avisos = [];
        $explica = '';
        if ($acts) foreach ($respuestas as $r) if (is_string($r['resumen'] ?? null)) {
            // La fecha final la escribe el sistema: la IA llegó a confundirla con los días de una actividad
            $explica = implode(' ', array_filter(VerificaIA::frases(VerificaIA::parrafo($r['resumen'], self::hechos($ctx, $ad))), fn($x) => !preg_match('/\b(?:fecha final|fin|final|t[ée]rmino|entrega) de (?:la obra|el proyecto|obra)|\bdel proyecto\b|\b(?:la obra|el proyecto) (?:se|termina)/iu', $x)));
            break;
        }

        // 3) Modelo para el motor: lo avanzado/terminado no se mueve; el resto parte de su "piso" y las relaciones lo empujan
        $modelo = [];
        $info = [];
        foreach ($acts as $id => $a) {
            $bloqueada = $a['progreso'] > 0 || $a['fija'];
            $dur = $a['dur'];
            $accion = isset($ad->adelantar[$id]) ? 'adelantar' : 'mantener';
            $piso = $a['inicio'];
            $motivo = [];
            if (!$bloqueada) {
                if ($a['inicio'] < $hoy) { $piso = $motor->sig($hoy); $motivo[] = 'inicio vencido: se reubica desde hoy'; }
                if ($accion === 'adelantar') $piso = $ad->adelantar[$id]['inicio'];
                foreach ($a['materiales'] as $m) {
                    if (!$m['entrega_real'] && $m['entrega_prog'] && $m['entrega_prog'] > $piso && !$a['sin_material']) { $piso = $motor->sig($m['entrega_prog']); $motivo[] = "espera material «{$m['nombre']}» ({$m['entrega_prog']})"; }
                    // La fecha efectiva ya incluye los materiales prerrequisito (DependenciasMateriales)
                    if (!$a['sin_material'] && !empty($m['disponible']) && $m['disponible'] > $piso) {
                        $piso = $motor->sig($m['disponible']);
                        $motivo[] = "espera disponibilidad de «{$m['nombre']}»" . (!empty($m['requiere']) ? ' (requiere ' . implode(', ', $m['requiere']) . ')' : '') . " ({$m['disponible']})";
                    }
                }
            }
            $fin = $bloqueada ? $a['fin'] : ($a['hito'] ? $piso : $cal->calcularFechaFin($piso, $dur));
            $modelo[$id] = ['id' => $id, 'inicio' => $piso, 'fin' => $fin, 'dur' => $dur, 'hito' => $a['hito'], 'fija' => $bloqueada ? 1 : 0];
            $info[$id] = ['dur' => $dur, 'accion' => $accion, 'motivo' => $motivo, 'bloqueada' => $bloqueada];
        }
        $c = $motor->calcular($modelo, $rels);
        if ($c['ciclo']) { $avisos[] = 'Las relaciones propuestas formaban un ciclo; se usaron solo las fechas base'; $c['acts'] = array_map(fn($m) => ['es' => $m['inicio'], 'ef' => $m['fin'], 'holgura' => null, 'critica' => false], $modelo); }

        // 4) Filas comparativas
        $filas = [];
        $mov = $adm = $ope = 0;
        foreach ($acts as $id => $a) {
            $k = $c['acts'][$id];
            $tipo = $a['progreso'] === 0 && !$a['hito'] && !$a['fija'] ? self::clasificar($a) : null;
            $tipo === 'administrativa' ? $adm++ : ($tipo === 'operativa' ? $ope++ : null);
            $cambia = $k['es'] !== $a['inicio'] || $k['ef'] !== $a['fin'];
            if ($cambia) $mov++;
            $predsProp = [];
            foreach ($rels as $r) if ($r['suc'] === $id) $predsProp[] = ['id' => $r['pred'], 'codigo' => $acts[$r['pred']]['codigo'], 'tipo' => $r['tipo'], 'retraso' => $r['retraso']];
            $just = $ad->adelantar[$id]['motivo'] ?? '';
            if ($info[$id]['motivo']) $just = trim($just . ' [' . implode('; ', $info[$id]['motivo']) . ']');
            $filas[] = [
                'id' => $id, 'codigo' => $a['codigo'], 'nombre' => $a['nombre'], 'partida' => $a['partida'], 'tipo' => $tipo, 'accion' => $info[$id]['accion'], 'hito' => $a['hito'], 'progreso' => $a['progreso'],
                'actual' => ['inicio' => $a['inicio'], 'fin' => $a['fin'], 'dur' => $a['dur']],
                'propuesto' => ['inicio' => $k['es'], 'fin' => $k['ef'], 'dur' => $info[$id]['dur']],
                'delta_dias' => (int)round((strtotime($k['ef']) - strtotime($a['fin'])) / 86400), 'cambia' => $cambia,
                'holgura' => $k['holgura'], 'critica' => (bool)$k['critica'], 'predecesoras' => $predsProp, 'justificacion' => $just, 'bloqueada' => $info[$id]['bloqueada'],
            ];
        }

        $mejoras = self::mejoras($ctx, $ad);
        $obst = $ctx['obstaculos'];
        usort($obst, fn($x, $y) => self::SEVERIDADES[$y['severidad']] <=> self::SEVERIDADES[$x['severidad']]);
        $finActual = $acts ? max(array_column($acts, 'fin')) : null;
        $finProp = $filas ? max(array_map(fn($f) => $f['propuesto']['fin'], $filas)) : null;
        $cont = array_count_values(array_column($obst, 'severidad'));
        if ($finProp && $p->fecha_fin && $finProp > $p->fecha_fin) $avisos[] = "La propuesta termina el $finProp, después de la fecha fin del proyecto ({$p->fecha_fin})";

        return [
            'resumen' => [
                'actividades' => count($acts), 'analizadas' => count(self::analizables($ctx)), 'adelantadas' => count($ad->adelantar), 'explicacion' => trim(($finActual && $finProp ? self::titular($finActual, $finProp, $motor->difHab($finActual, $finProp), count($ad->adelantar)) : '') . ' ' . $explica), 'administrativas' => $adm, 'operativas' => $ope, 'movidas' => $mov,
                'relaciones_nuevas' => 0, 'relaciones_reemplazadas' => 0, 'fin_actual' => $finActual, 'fin_propuesto' => $finProp,
                'dif_dias_habiles' => ($finActual && $finProp) ? $motor->difHab($finActual, $finProp) : 0, 'fin_proyecto' => $p->fecha_fin,
                'obstaculos' => $obst, 'mejoras' => array_slice($mejoras, 0, 20), 'obstaculos_por_severidad' => $cont, 'avisos' => array_values(array_unique($avisos)), 'hoy' => $hoy,
                'cadenas_materiales' => $ctx['dependencias_materiales'] ?? [],
            ],
            'filas' => $filas,
        ];
    }

    // ---------- persistencia ----------

    public static function guardar(Proyecto $p, array $calculo, string $modelo): int
    {
        $db = self::db();
        $pid = (int)$p->id;
        $r = $calculo['resumen'];
        $fa = $r['fin_actual'] ? "'" . $db->real_escape_string($r['fin_actual']) . "'" : 'NULL';
        $fp = $r['fin_propuesto'] ? "'" . $db->real_escape_string($r['fin_propuesto']) . "'" : 'NULL';
        $db->query("INSERT INTO programador_propuestas (proyecto_id, modelo, fin_actual, fin_propuesto, resumen_json, filas_json) VALUES ($pid, '" . $db->real_escape_string(self::corto($modelo, 150)) . "', $fa, $fp, '"
            . $db->real_escape_string(json_encode($r, JSON_UNESCAPED_UNICODE)) . "', '" . $db->real_escape_string(json_encode($calculo['filas'], JSON_UNESCAPED_UNICODE)) . "')");
        $id = (int)$db->insert_id;
        \Classes\Revisiones::registrarEjecucion($pid, 'programador');
        // Solo se conservan las 10 últimas propuestas sin guardar por proyecto; las guardadas se quedan
        $db->query("DELETE FROM programador_propuestas WHERE proyecto_id = $pid AND guardada = 0 AND id NOT IN (SELECT id FROM (SELECT id FROM programador_propuestas WHERE proyecto_id = $pid AND guardada = 0 ORDER BY id DESC LIMIT 10) t)");
        return $id;
    }

    public static function lista(int $proyectoId): array
    {
        return self::filas("SELECT id, modelo, fin_actual, fin_propuesto, creado, guardada, nombre FROM programador_propuestas WHERE proyecto_id = $proyectoId ORDER BY id DESC");
    }

    /** Propuestas guardadas por el admin, con los totales para listarlas en el Programa */
    public static function guardadas(int $proyectoId): array
    {
        $out = [];
        foreach (self::filas("SELECT id, nombre, modelo, fin_propuesto, creado, resumen_json FROM programador_propuestas WHERE proyecto_id = $proyectoId AND guardada = 1 ORDER BY id DESC") as $f) {
            $r = json_decode($f['resumen_json'], true) ?: [];
            $out[] = ['id' => (int)$f['id'], 'nombre' => $f['nombre'], 'modelo' => $f['modelo'], 'creado' => $f['creado'], 'fin_propuesto' => $f['fin_propuesto'],
                'dif' => (int)($r['dif_dias_habiles'] ?? 0), 'movidas' => (int)($r['movidas'] ?? 0), 'obstaculos' => count($r['obstaculos'] ?? []), 'mejoras' => count($r['mejoras'] ?? [])];
        }
        return $out;
    }

    /** Guarda (con nombre) o quita de guardadas una propuesta */
    public static function marcar(int $proyectoId, int $id, bool $guardar, string $nombre = ''): void
    {
        $db = self::db();
        $g = $guardar ? 1 : 0;
        $n = $db->real_escape_string(self::corto($nombre, 150));
        $db->query("UPDATE programador_propuestas SET guardada = $g, nombre = '" . ($guardar ? $n : '') . "' WHERE id = $id AND proyecto_id = $proyectoId");
    }

    public static function obtener(int $proyectoId, int $id): ?array
    {
        $f = self::filas("SELECT * FROM programador_propuestas WHERE id = $id AND proyecto_id = $proyectoId")[0] ?? null;
        if (!$f) return null;
        return ['id' => (int)$f['id'], 'modelo' => $f['modelo'], 'guardada' => (int)$f['guardada'], 'nombre' => $f['nombre'], 'creado' => $f['creado'], 'resumen' => json_decode($f['resumen_json'], true) ?: [], 'filas' => json_decode($f['filas_json'], true) ?: []];
    }

    public static function eliminar(int $proyectoId, int $id): void
    {
        self::db()->query("DELETE FROM programador_propuestas WHERE id = $id AND proyecto_id = $proyectoId");
    }
}
