<?php

namespace Classes\Herramientas;

use Classes\Informes;
use Classes\PlantillasTrabajo;
use Classes\Seguridad;
use Model\Proyecto;

/**
 * Seguridad de la semana: para las actividades próximas el sistema pone riesgos, medidas y EPP según el tipo de trabajo, dice qué permisos exigen y cuáles
 * faltan, y puede dejar borradores de permiso para que los revises y solicites. La IA redacta la charla de 5 minutos con esos mismos riesgos.
 * No sustituye al responsable de seguridad.
 */
class SeguridadCharla extends Base
{
    public static function id(): string { return 'seguridad_charla'; }

    public static function ficha(): array
    {
        return ['titulo' => 'Seguridad: charla y permisos', 'grupo' => 'seguridad', 'tipo' => 'seguridad_charla', 'aplicable' => false,
            'descripcion' => 'Para las actividades de los próximos días reúne los riesgos, medidas y EPP de cada tipo de trabajo, redacta una charla de seguridad de 5 minutos y revisa qué permisos de trabajo faltan. Opcionalmente deja borradores de permiso (no se solicitan hasta que los revises). No sustituye al responsable de seguridad.',
            'requiere' => ['minimo' => 'basico', 'recomendado' => 'medio'],
            'parametros' => [['nombre' => 'dias', 'etiqueta' => 'Actividades de los próximos (días)', 'tipo' => 'numero', 'defecto' => 7, 'min' => 1, 'max' => 14],
                ['nombre' => 'borradores', 'etiqueta' => '¿Dejar borradores de los permisos que faltan?', 'tipo' => 'opcion', 'opciones' => ['si' => 'Sí, como borradores por revisar', 'no' => 'No'], 'defecto' => 'si']]];
    }

    public static function titulo(Proyecto $p, array $params): string
    {
        return 'Seguridad de la semana · ' . date('d/m/Y');
    }

    public static function preparar(Proyecto $p, array $params): array
    {
        $pid = (int)$p->id;
        $T = Seguridad::tipos($pid);
        $req = Seguridad::requeridos($pid, (int)$params['dias']);
        $hoy = date('Y-m-d');
        $fin = date('Y-m-d', strtotime('+' . (int)$params['dias'] . ' days'));
        $acts = array_values(array_filter(\Classes\Dependencias::actividades($pid), fn($a) => !(int)$a['hito'] && (int)$a['progreso'] < 100 && $a['fecha_fin'] >= $hoy && $a['fecha_inicio'] <= $fin));
        usort($acts, fn($x, $y) => [-count(Seguridad::tiposRequeridos($x['nombre'], '', $pid)), $x['fecha_inicio']] <=> [-count(Seguridad::tiposRequeridos($y['nombre'], '', $pid)), $y['fecha_inicio']]);
        $acts = array_slice($acts, 0, 10);
        // La charla trata los trabajos más riesgosos de la semana, uno por tipo
        $tipos = [];
        foreach ($acts as $a) { $t = PlantillasTrabajo::para($a['nombre']); $tipos[$t['clave']] ??= $t + ['act' => self::corto($a['nombre'], 60)]; }
        $temas = array_map(fn($t) => "- {$t['act']}. Riesgos: " . implode(', ', array_map('mb_strtolower', array_slice($t['riesgos'], 0, 2))) . '. Cuidado: ' . implode(', ', array_map('mb_strtolower', array_slice($t['medidas'], 0, 2))) . '.', array_slice(array_values($tipos), 0, 4));
        $prompt = "Eres el responsable de seguridad de una obra y vas a hablarle a la cuadrilla antes de empezar. Escribe la charla en español sencillo, de tú, en 120 a 150 palabras: saluda, explica cada trabajo de la lista con su riesgo y su cuidado, y cierra preguntando si hay dudas. "
            . "Usa solo los riesgos y cuidados de la lista; no inventes datos del sitio, cifras ni accidentes.\n\n## TRABAJOS DE LA SEMANA\n" . implode("\n", $temas) . "\n\nDevuelve SOLO un JSON: {\"charla\":\"\"}";
        return ['datos' => ['actividades' => array_map(fn($a) => ['id' => (int)$a['id'], 'codigo' => $a['codigo'], 'nombre' => $a['nombre'], 'inicio' => $a['fecha_inicio'], 'fin' => $a['fecha_fin'], 'tipos' => Seguridad::tiposRequeridos($a['nombre'], '', $pid)], $acts), 'requeridos' => array_map(fn($r) => ['id' => (int)$r['actividad']['id'], 'codigo' => $r['actividad']['codigo'], 'nombre' => $r['actividad']['nombre'], 'inicio' => $r['actividad']['fecha_inicio'], 'fin' => $r['actividad']['fecha_fin'], 'tipo' => $r['tipo'], 'estado' => $r['estado']], $req)],
            'lotes' => $acts ? [['titulo' => 'Redactando la charla de seguridad', 'prompt' => $prompt, 'esquema' => ['type' => 'object', 'properties' => ['charla' => ['type' => 'string']], 'required' => ['charla']]]] : []];
    }

    public static function componer(Proyecto $p, array $params, array $datos, array $respuestas): array
    {
        $pid = (int)$p->id;
        $T = Seguridad::tipos($pid);
        $charla = Informes::limpiarTexto(self::dato($respuestas, 'charla') ?? '', 3500);
        if (preg_match('/\d/', $charla) || preg_match('/[\x{0400}-\x{04FF}\x{4E00}-\x{9FFF}]/u', $charla) || str_word_count($charla) < 40) $charla = '';   // cifras inventadas u otro idioma
        // Una fila por tipo de trabajo: las actividades iguales no repiten los mismos riesgos
        $grupos = [];
        $plantilla = [];
        foreach ($datos['actividades'] as $a) {
            $t = $plantilla[$a['codigo']] = PlantillasTrabajo::para($a['nombre']);
            $k = $t['clave'] . '|' . implode(',', $a['tipos']);
            $grupos[$k] ??= ['t' => $t, 'tipos' => $a['tipos'], 'acts' => [], 'inicio' => $a['inicio']];
            $grupos[$k]['acts'][] = $a['codigo'] . ' ' . self::corto($a['nombre'], 60);
            $grupos[$k]['inicio'] = min($grupos[$k]['inicio'], $a['inicio']);
        }
        $filas = [];
        foreach ($grupos as $g) {
            $permiso = $g['tipos'] ? ' Exige permiso: ' . implode(', ', array_map(fn($t) => mb_strtolower($T[$t]['nombre']), $g['tipos'])) . '.' : '';
            $filas[] = [implode('; ', $g['acts']), self::fmt($g['inicio']), implode('; ', $g['t']['riesgos']), implode('; ', $g['t']['medidas']) . '.' . $permiso, implode(', ', $g['t']['epp'])];
        }
        $creados = 0;
        $falta = array_filter($datos['requeridos'], fn($r) => $r['estado'] === 'falta');
        if ($params['borradores'] === 'si') {
            foreach ($falta as $r) {
                $ya = $GLOBALS['db']->query("SELECT 1 FROM permisos_trabajo WHERE proyecto_id = $pid AND actividad_id = " . (int)$r['id'] . " AND tipo = '{$r['tipo']}' AND estado IN ('borrador','solicitado','aprobado')")->num_rows;
                if ($ya) continue;
                $x = $plantilla[$r['codigo']] ?? PlantillasTrabajo::para($r['nombre']);
                [$ok] = Seguridad::crearPermiso($pid, ['tipo' => $r['tipo'], 'titulo' => $T[$r['tipo']]['nombre'] . ': ' . self::corto($r['nombre'], 120), 'actividad_id' => $r['id'], 'vigente_desde' => max($r['inicio'], date('Y-m-d')), 'vigente_hasta' => max($r['fin'], $r['inicio'], date('Y-m-d')),
                    'descripcion' => 'Borrador generado a partir de la actividad ' . $r['codigo'] . ' (' . self::corto($r['nombre'], 100) . ').', 'riesgos' => implode("\n", self::textos($x['riesgos'] ?? [], 4, 160)), 'medidas' => Seguridad::medidas($r['tipo'], self::textos($x['medidas'] ?? [], 4, 160), $pid)], 'ia', 'borrador');
                if ($ok) $creados++;
            }
        }
        $secs = [
            Informes::kpis('Seguridad de los próximos ' . $params['dias'] . ' días', [['Actividades revisadas', count($datos['actividades'])], ['Permisos requeridos', count($datos['requeridos'])], ['Sin permiso', count($falta)], ['Borradores creados', $creados, $creados ? 'en Seguridad y permisos' : '']]),
            Informes::texto('Charla de seguridad de 5 minutos', $charla !== '' ? $charla : 'Reúne a la cuadrilla, repasa los riesgos y medidas de la tabla de abajo (especialmente los trabajos que exigen permiso), verifica el EPP de cada persona y confirma quién es el responsable de cada frente.'),
            Informes::tabla('Riesgos, medidas y EPP por actividad', ['Actividad', 'Inicio', 'Riesgos', 'Medidas de control', 'EPP'], $filas),
            Informes::tabla('Permisos de trabajo requeridos', ['Actividad', 'Inicio', 'Permiso', 'Situación'], array_map(fn($r) => [$r['codigo'] . ' ' . self::corto($r['nombre'], 60), self::fmt($r['inicio']), $T[$r['tipo']]['nombre'], ['ok' => 'Aprobado', 'tramite' => 'En trámite', 'falta' => 'FALTA'][$r['estado']]], $datos['requeridos'])),
        ];
        if ($creados) $secs[] = Informes::texto('Qué sigue', "Se dejaron $creados borrador(es) de permiso. Revísalos en Seguridad y permisos, completa responsable y contratista y solicítalos; el administrador los aprueba cuando las medidas estén verificadas.");
        return ['secciones' => $secs];
    }
}
