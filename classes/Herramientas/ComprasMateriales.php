<?php

namespace Classes\Herramientas;

use Classes\CruceMateriales;
use Classes\Informes;
use Model\Proyecto;

/**
 * Compras y suministros: cruza los materiales con el cronograma y prioriza qué comprar o reclamar primero.
 * El servidor calcula el riesgo y qué hacer con cada material; la IA solo redacta el párrafo de lectura. No crea órdenes de compra.
 */
class ComprasMateriales extends Base
{
    public static function id(): string { return 'compras'; }

    public static function ficha(): array
    {
        return ['titulo' => 'Compras y suministros', 'grupo' => 'compras', 'tipo' => 'compras', 'aplicable' => false,
            'descripcion' => 'Revisa los materiales contra la fecha en que los necesita cada actividad: compras vencidas, entregas tardías, materiales sin fecha y submittals sin aprobar. El sistema dice qué hacer con cada uno y qué actividad se detiene; la IA redacta la lectura.',
            'requiere' => ['minimo' => 'basico', 'recomendado' => 'basico'],
            'parametros' => [['nombre' => 'maximo', 'etiqueta' => 'Máximo de materiales en el informe', 'tipo' => 'numero', 'defecto' => 25, 'min' => 5, 'max' => 80]]];
    }

    public static function titulo(Proyecto $p, array $params): string
    {
        return 'Compras y suministros · ' . date('d/m/Y');
    }

    public static function preparar(Proyecto $p, array $params): array
    {
        $cruce = CruceMateriales::cruzar($p);
        $riesgo = array_values(array_filter($cruce['filas'], fn($f) => in_array($f['estado'], ['tarde', 'compra_vencida', 'sin_fecha', 'submittal'], true)));
        $filas = array_slice($riesgo, 0, (int)$params['maximo']);
        $r = $cruce['resumen'];
        $hechos = 'Materiales en riesgo: ' . count($riesgo) . ' de ' . array_sum(array_intersect_key($r, CruceMateriales::ESTADOS)) . '. Llegan tarde: ' . ($r['tarde'] ?? 0) . '. Con la compra vencida: ' . ($r['compra_vencida'] ?? 0) . '. Sin fecha de entrega: ' . ($r['sin_fecha'] ?? 0) . '. Con submittal sin aprobar: ' . ($r['submittal'] ?? 0) . ".\n"
            . implode("\n", array_merge(array_slice(self::acciones(array_values(array_filter($filas, fn($f) => $f['origen'] === 'programa'))), 0, 2), array_slice(self::detenidas(array_values(array_filter($filas, fn($f) => $f['origen'] === 'programa'))), 0, 1)));
        $datos = ['filas' => $filas, 'resumen' => $r, 'hoy' => date('Y-m-d'), 'hechos' => $hechos];
        return ['datos' => $datos, 'lotes' => $filas ? [self::loteResumen('Redactando la lectura de compras', 'el comprador de una obra', $hechos, 'Di cuántos materiales están en riesgo, cuál urge más y qué actividad se detendría primero.')] : []];
    }

    /** Qué hacer con cada material, con su actividad y su fecha */
    private static function acciones(array $filas): array
    {
        return array_map(function ($f) {
            $para = " para {$f['ref']} " . self::corto($f['actividad'], 45) . ' (se necesita el ' . self::fmt($f['necesidad']) . ')';
            $m = '«' . self::corto($f['material'], 60) . '»';
            return match ($f['estado']) {
                'tarde' => "Reclamar $m$para: llega el " . self::fmt($f['entrega']) . ($f['dias'] ? ', ' . abs((int)$f['dias']) . ' día(s) tarde' : '') . '.',
                'compra_vencida' => "Comprar ya $m$para: su compra está vencida.",
                'submittal' => "Conseguir la aprobación del submittal de $m$para antes de comprarlo.",
                default => "Pedir fecha de entrega de $m$para.",
            };
        }, $filas);
    }

    /** Actividades que se detienen y los materiales que les faltan, de la que empieza antes a la que empieza después */
    private static function detenidas(array $filas): array
    {
        $por = [];
        foreach ($filas as $f) $por[$f['ref'] . ' ' . self::corto($f['actividad'], 50)][] = $f;
        uasort($por, fn($x, $y) => ($x[0]['necesidad'] ?? '9999') <=> ($y[0]['necesidad'] ?? '9999'));
        $out = [];
        foreach ($por as $act => $fs) $out[] = "$act (inicia el " . self::fmt($fs[0]['necesidad']) . ') espera ' . implode(', ', array_map(fn($f) => '«' . self::corto($f['material'], 45) . '»', array_slice($fs, 0, 3))) . (count($fs) > 3 ? ' y ' . (count($fs) - 3) . ' más' : '') . '.';
        return $out;
    }

    public static function componer(Proyecto $p, array $params, array $datos, array $respuestas): array
    {
        $filas = $datos['filas'];
        $nota = self::resumenIA($respuestas, $datos);
        $prioridades = array_slice(self::acciones($filas), 0, 8);
        $riesgos = array_slice(self::detenidas($filas), 0, 6);
        $r = $datos['resumen'];
        $secs = [
            Informes::kpis('Materiales en riesgo', [
                ['En riesgo', $r['en_riesgo'] ?? 0, 'de ' . ($r['total'] ?? 0) . ' renglones'],
                ['Llegan tarde', $r['tarde'] ?? 0], ['Compra vencida', $r['compra_vencida'] ?? 0],
                ['Sin fecha', $r['sin_fecha'] ?? 0], ['Submittal pendiente', $r['submittal'] ?? 0],
            ]),
            Informes::texto('Lectura', $nota ?: ($filas ? 'Estos materiales pueden detener actividades del programa. Atiende primero los que ya debían haber llegado o cuya compra está vencida.' : 'No hay materiales en riesgo con el programa actual.')),
        ];
        if ($prioridades) $secs[] = Informes::lista('Prioridades de compra y reclamo', $prioridades);
        if ($riesgos) $secs[] = Informes::lista('Qué se detiene si no llega', $riesgos);
        $secs[] = Informes::tabla('Materiales en riesgo', ['Material', 'Cantidad', 'Para', 'Estado', 'Se necesita', 'Entrega', 'Compra', 'Submittal'],
            array_map(fn($f) => [self::corto($f['material'], 70), $f['cantidad'] . ' ' . $f['unidad'], $f['ref'] . ' ' . self::corto($f['actividad'], 45),
                CruceMateriales::ESTADOS[$f['estado']][0] ?? $f['estado'], self::fmt($f['necesidad']), self::fmt($f['entrega']), $f['compra'] ?: '—', $f['submittal'] ?: '—'], $filas));
        return ['secciones' => $secs];
    }
}
