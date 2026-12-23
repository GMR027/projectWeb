<?php

namespace Classes\Herramientas;

use Classes\Calidad;
use Classes\Dependencias;
use Classes\Informes;
use Classes\Normativa;
use Classes\PlantillasTrabajo;
use Classes\VerificaIA;
use Model\Proyecto;

/**
 * Plan de inspección (ITP): cada actividad pendiente parte de la plantilla de su tipo de trabajo y de las cláusulas de normativa ya vinculadas;
 * la IA solo agrega lo específico de sus materiales. El admin revisa el informe y, al aprobarlo, se crean los planes y puntos en Calidad e
 * inspecciones. Nada se crea al generar el borrador.
 */
class ItpCalidad extends Base
{
    public static function id(): string { return 'itp_calidad'; }

    public static function ficha(): array
    {
        return ['titulo' => 'Plan de inspección (ITP) con IA', 'grupo' => 'seguridad', 'tipo' => 'itp_calidad', 'aplicable' => true,
            'descripcion' => 'Para las actividades pendientes (o una en concreto) arma los puntos de inspección con la plantilla de su tipo de trabajo y la normativa vinculada: qué revisar, con qué criterio y con qué referencia. La IA agrega lo específico de sus materiales. Al aprobar el informe se crean los planes y puntos en Calidad e inspecciones para que los marques en campo.',
            'requiere' => ['minimo' => 'basico', 'recomendado' => 'medio'],
            'parametros' => [
                ['nombre' => 'codigo', 'etiqueta' => 'Código o nombre de la actividad (vacío = pendientes)', 'tipo' => 'texto', 'defecto' => '', 'max' => 80],
                ['nombre' => 'maximo', 'etiqueta' => 'Máximo de actividades', 'tipo' => 'numero', 'defecto' => 6, 'min' => 1, 'max' => 20],
            ]];
    }

    public static function titulo(Proyecto $p, array $params): string
    {
        return 'Plan de inspección (ITP) · ' . date('d/m/Y');
    }

    /** Actividades pendientes con su normativa vinculada y sus materiales */
    private static function actividades(Proyecto $p, array $params): array
    {
        $pid = (int)$p->id;
        $busca = trim((string)$params['codigo']);
        $out = [];
        foreach (Dependencias::actividades($pid) as $id => $a) {
            if ((int)$a['hito'] || (int)$a['progreso'] >= 100) continue;
            if ($busca !== '' && mb_stripos((string)$a['codigo'], $busca) === false && mb_stripos((string)$a['nombre'], $busca) === false) continue;
            $a['id'] = (int)$id;
            $a['normativa'] = [];
            try { $a['normativa'] = Normativa::deEntidad($pid, 'actividad', (int)$id); } catch (\Throwable $e) { /* módulo pendiente */ }
            $a['materiales'] = self::filas("SELECT m.nombre, m.cantidad, m.unidad FROM actividad_materiales am JOIN materiales m ON m.id = am.material_id WHERE am.actividad_id = $id ORDER BY m.nombre LIMIT 12");
            $out[] = $a;
            if (count($out) >= (int)$params['maximo']) break;
        }
        return $out;
    }

    public static function preparar(Proyecto $p, array $params): array
    {
        $acts = self::actividades($p, $params);
        // Una sola pregunta para todas: qué falta revisar por sus materiales (la plantilla ya trae lo general del trabajo)
        $con = array_values(array_filter($acts, fn($a) => $a['materiales']));
        $lin = array_map(fn($a) => "{$a['codigo']} | " . self::corto($a['nombre'], 70) . ' | ' . implode(', ', array_map(fn($m) => self::corto($m['nombre'], 55), array_slice($a['materiales'], 0, 4))), $con);
        $prompt = "Eres el responsable de calidad de una obra. El plan de inspección general de cada actividad ya está hecho. Para cada una agrega UN solo punto que dependa de sus materiales: qué revisar en ese material (nómbralo) y cómo se acepta.\n"
            . "- Usa solo los materiales de su línea. No escribas normas ni valores que no estén ahí.\n- Frases cortas: máximo 15 palabras cada una. Si no hay nada específico, omite la actividad.\n\n## ACTIVIDADES (código | nombre | materiales)\n" . implode("\n", $lin)
            . "\n\nDevuelve SOLO un JSON: {\"puntos\":[{\"codigo\":\"\",\"descripcion\":\"\",\"criterio\":\"\"}]}";
        $punto = ['type' => 'object', 'properties' => ['codigo' => ['type' => 'string'], 'descripcion' => ['type' => 'string'], 'criterio' => ['type' => 'string']], 'required' => ['codigo', 'descripcion', 'criterio']];
        return ['datos' => ['actividades' => $acts], 'lotes' => $con ? [['titulo' => 'Buscando puntos específicos por material', 'prompt' => $prompt,
            'esquema' => ['type' => 'object', 'properties' => ['puntos' => ['type' => 'array', 'items' => $punto, 'maxItems' => count($con)]], 'required' => ['puntos']]]] : []];
    }

    private static function referencia(array $n): string
    {
        return trim(($n['codigo'] ? $n['codigo'] . ' ' : '') . ($n['doc'] ?? '') . ($n['clausula'] ? ' · ' . $n['clausula'] : ''));
    }

    /** Puntos de una actividad: los de su tipo de trabajo, los de la normativa vinculada que sí es de calidad y el específico de la IA si se sostiene */
    private static function puntos(array $a, array $deIA): array
    {
        $out = array_map(fn($x) => ['descripcion' => $x[0], 'criterio' => $x[1], 'norma' => ''], PlantillasTrabajo::para($a['nombre'])['puntos']);
        foreach (array_slice($a['normativa'], 0, 6) as $n) {
            $req = Informes::limpiarTexto(($n['requisito'] ?? '') ?: ($n['ftitulo'] ?? ''), 300);
            if ($req === '' || PlantillasTrabajo::esDeSeguridad($req . ' ' . ($n['doc'] ?? ''))) continue;
            $out[] = ['descripcion' => $req, 'criterio' => 'Cumple lo indicado en la cláusula', 'norma' => self::referencia($n)];
        }
        $mats = implode("\n", array_column($a['materiales'], 'nombre'));
        foreach ($deIA as $x) {
            $d = Informes::limpiarTexto($x['descripcion'] ?? '', 250);
            $c = Informes::limpiarTexto($x['criterio'] ?? '', 200);
            $suyo = array_filter($a['materiales'], fn($m) => VerificaIA::habla($d, '', $m['nombre']) || VerificaIA::habla($d . ' ' . $c, '', $m['nombre']));
            if ($d === '' || $c === '' || !$suyo || !VerificaIA::cifrasEn($d . ' ' . $c, $a['nombre'] . "\n" . $mats) || preg_match('/\b(?:NOM|ASTM|ACI|AWS|ISO|NFPA|NMX|ANSI|norma)\b/u', $d . ' ' . $c)) continue;
            $out[] = ['descripcion' => $d, 'criterio' => $c, 'norma' => ''];
            break;
        }
        return $out;
    }

    public static function componer(Proyecto $p, array $params, array $datos, array $respuestas): array
    {
        $por = [];
        foreach ((array)(self::dato($respuestas, 'puntos') ?? []) as $x) if (is_array($x)) $por[trim(strtok((string)($x['codigo'] ?? ''), ' ') ?: '')][] = $x;
        $filas = [];
        $planes = [];
        $total = 0;
        $sinNorma = 0;
        foreach ($datos['actividades'] as $a) {
            $puntos = self::puntos($a, $por[$a['codigo']] ?? []);
            $total += count($puntos);
            if (!$a['normativa']) $sinNorma++;
            foreach ($puntos as $x) $filas[] = [$a['codigo'] . ' ' . self::corto($a['nombre'], 45), self::corto($x['descripcion'], 80), self::corto($x['criterio'], 55), self::corto($x['norma'], 45)];
            $planes[] = ['actividad_id' => $a['id'], 'codigo' => 'ITP-' . mb_substr((string)$a['codigo'], 0, 30), 'titulo' => 'ITP · ' . $a['codigo'] . ' ' . self::corto($a['nombre'], 140),
                'tipo' => 'itp', 'norma' => self::corto(implode('; ', array_unique(array_filter(array_column($puntos, 'norma')))), 190),
                'puntos' => $puntos];
        }
        $secs = [
            Informes::kpis('Plan de inspección', [['Actividades', count($datos['actividades'])], ['Puntos propuestos', $total], ['Sin normativa vinculada', $sinNorma]]),
            Informes::texto('Cómo usarlo', $datos['actividades']
                ? 'Revisa los puntos y, si estás de acuerdo, aprueba el informe: se crearán los planes y sus puntos en Calidad e inspecciones. Después se marcan en campo como cumple, no cumple o no aplica.'
                : 'No hay actividades pendientes que coincidan. Cambia el código o revisa que el programa tenga actividades sin terminar.'),
        ];
        if ($filas) $secs[] = Informes::tabla('Puntos de inspección propuestos', ['Actividad', 'Qué revisar', 'Criterio de aceptación', 'Norma / cláusula'], $filas);
        if ($sinNorma) $secs[] = Informes::texto('Aviso de normativa', 'Algunas actividades no tienen normativa aceptada vinculada. Sus puntos salen de la plantilla de su tipo de trabajo; para exigir una cláusula concreta, vincúlala en Normativa y especificaciones y vuelve a generar el ITP.');
        return ['secciones' => $secs, 'aplicar' => ['tipo' => 'itp_calidad', 'planes' => $planes]];
    }
}
