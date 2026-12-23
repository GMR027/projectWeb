<?php

namespace Classes\Herramientas;

use Classes\Informes;
use Classes\Punch;
use Model\Proyecto;

/** Análisis del punch list: dónde se repiten los pendientes (categoría, contratista, ubicación) y cuáles están vencidos o son graves. La estadística la calcula el sistema; la IA redacta el párrafo de lectura */
class PunchAnalisis extends Base
{
    public static function id(): string { return 'punch_analisis'; }

    public static function ficha(): array
    {
        return ['titulo' => 'Análisis de causas repetidas (punch list)', 'grupo' => 'seguridad', 'tipo' => 'punch_analisis', 'aplicable' => false,
            'descripcion' => 'Agrupa los pendientes de calidad por categoría, contratista y ubicación para ver dónde se repiten las fallas y atacar la causa. El sistema dice dónde se repiten y qué cerrar primero; la IA redacta la lectura.',
            'requiere' => ['minimo' => 'basico', 'recomendado' => 'basico'], 'parametros' => []];
    }

    public static function titulo(Proyecto $p, array $params): string
    {
        return 'Análisis del punch list · ' . date('d/m/Y');
    }

    public static function preparar(Proyecto $p, array $params): array
    {
        $a = Punch::analisis((int)$p->id);
        $graves = array_slice(array_filter(Punch::listar((int)$p->id, ['estado' => 'pendientes']), fn($x) => in_array($x['severidad'], ['alta', 'critica'], true) || $x['vencido']), 0, 12);
        $datos = ['analisis' => $a, 'graves' => array_values($graves)];
        $datos['hechos'] = "Pendientes de calidad: {$a['pendientes']} de {$a['total']} registrados. Vencidos: {$a['vencidos']}." . ($a['edad'] !== null ? " Antigüedad media: {$a['edad']} días." : '') . "\n"
            . implode("\n", array_merge(self::repetidos($a), array_slice(self::acciones($datos), 0, 4)));
        return ['datos' => $datos, 'lotes' => $a['pendientes'] ? [self::loteResumen('Redactando la lectura del punch list', 'el jefe de calidad de una obra', $datos['hechos'], 'Di dónde se repiten las fallas y cuál urge cerrar. Si mencionas una causa, di «posible».')] : []];
    }

    /** Dónde se concentran los pendientes (dos o más) */
    private static function repetidos(array $a): array
    {
        $out = [];
        foreach (['categorias' => 'En la categoría', 'contratistas' => 'Con el contratista', 'ubicaciones' => 'En'] as $k => $t) {
            foreach (array_slice($a[$k], 0, 2) as $r) if ((int)$r['pendientes'] >= 2) $out[] = "$t «{$r['clave']}» hay {$r['pendientes']} pendientes" . ($r['graves'] ? ", {$r['graves']} de ellos graves" : '') . '.';
        }
        return $out;
    }

    private static function acciones(array $datos): array
    {
        $out = [];
        foreach (array_slice($datos['graves'], 0, 6) as $x) $out[] = 'Cerrar «' . self::corto($x['titulo'], 80) . '»' . ($x['ubicacion'] ? " en {$x['ubicacion']}" : '') . (($q = $x['contratista'] ?: $x['responsable']) ? " con $q" : '')
            . ' (severidad ' . mb_strtolower(Punch::SEVERIDADES[$x['severidad']] ?? $x['severidad']) . ($x['vencido'] ? ', venció el ' . self::fmt($x['fecha_limite']) : '') . ').';
        $c = $datos['analisis']['contratistas'][0] ?? null;
        if ($c && (int)$c['pendientes'] >= 2) $out[] = "Revisar con {$c['clave']} sus {$c['pendientes']} pendientes juntos: es quien más acumula.";
        return $out;
    }

    public static function componer(Proyecto $p, array $params, array $datos, array $respuestas): array
    {
        $a = $datos['analisis'];
        $resumen = self::resumenIA($respuestas, $datos);
        if ($resumen === '') $resumen = $a['total'] ? "Hay {$a['pendientes']} pendiente(s) de {$a['total']}, {$a['vencidos']} vencido(s)" . ($a['categorias'] ? '; la categoría con más pendientes es «' . $a['categorias'][0]['clave'] . '»' : '') . ($a['contratistas'] ? ' y el contratista con más es «' . $a['contratistas'][0]['clave'] . '»' : '') . '.' : 'Aún no hay pendientes registrados.';
        $secs = [Informes::kpis('Punch list', [['Pendientes', $a['pendientes'], 'de ' . $a['total']], ['Vencidos', $a['vencidos']], ['Cerrados', $a['cerrados']], ['Antigüedad media', $a['edad'] !== null ? $a['edad'] . ' d' : '—']]), Informes::texto('Resumen', $resumen)];
        $secs[] = Informes::lista('Dónde se repite', self::repetidos($a));
        $secs[] = Informes::lista('Qué cerrar primero', self::acciones($datos));
        foreach (['categorias' => 'Por categoría', 'contratistas' => 'Por contratista', 'ubicaciones' => 'Por ubicación'] as $k => $tit) $secs[] = Informes::tabla($tit, ['', 'Total', 'Pendientes', 'Graves'], array_map(fn($r) => [$r['clave'], $r['n'], $r['pendientes'], $r['graves']], $a[$k]));
        $secs[] = Informes::tabla('Graves o vencidos', ['Pendiente', 'Ubicación', 'Severidad', 'Responsable', 'Emisión', 'Límite'], array_map(fn($x) => [self::corto($x['titulo'], 80), $x['ubicacion'], Punch::SEVERIDADES[$x['severidad']], $x['responsable'] ?: $x['contratista'], self::fmt($x['fecha_emision']), self::fmt($x['fecha_limite']) . ($x['vencido'] ? ' ⚠' : '')], $datos['graves']));
        return ['secciones' => $secs];
    }
}
