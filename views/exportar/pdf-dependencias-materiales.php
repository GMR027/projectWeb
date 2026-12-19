<?php
// Variables desde DependenciasMaterialesPdfExporter:
// $proyecto, $datosProyecto, $mapa, $grupos, $diagramas, $filtros, $filtroTexto, $generado,
// $modo, $resumen, $totalProyecto, $sinFiltros, $materialesReporte, $relacionesReporte.
$h = fn($t): string => htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
$fmt = fn($f): string => $f ? date('d/m/Y', strtotime((string)$f)) : '—';
$reqTxt = fn(array $r): string => \Classes\DependenciasMateriales::REQUISITOS[$r['requisito'] ?? 'entrega'] ?? (string)($r['requisito'] ?? 'Entrega');
$reqCorto = fn(array $r): string => (($r['requisito'] ?? '') === 'instalacion') ? 'Instalado' : 'Entregado';
$retTxt = fn(array $r): string => !empty($r['retraso']) ? ' +' . (int)$r['retraso'] . ' d' : '';
$estado = fn(array $m): array => \Classes\DependenciasMateriales::estadoMaterial($m);
$compra = fn(array $m): string => ($m['compra'] ?? '') === 'comprado' ? 'Comprado' : 'Sin comprar';
$entrega = function (array $m) use ($fmt): string {
    if (!empty($m['entrega_real'])) return 'Entregado ' . $fmt($m['entrega_real']);
    if (!empty($m['entrega_prog'])) return 'Entrega prog. ' . $fmt($m['entrega_prog']);
    return 'Sin entrega';
};

$matById = [];
foreach ($mapa['cadenas'] as $c) foreach ($c['materiales'] as $m) $matById[(int)$m['id']] = $m;
foreach ($mapa['sueltos'] as $m) $matById[(int)$m['id']] = $m;
$cadenaDe = [];
foreach ($mapa['cadenas'] as $c) foreach ($c['materiales'] as $m) $cadenaDe[(int)$m['id']] = $c['n'];
$nombreDe = fn(array $r, string $lado) => (string)($r[$lado . '_nombre'] ?? ($matById[(int)$r[$lado]]['nombre'] ?? ('#' . (int)$r[$lado])));
$porEspSueltos = [];
foreach ($mapa['sueltos'] as $m) {
    $esp = trim((string)($m['especialidad'] ?? '')) ?: 'Sin especialidad';
    $porEspSueltos[$esp][] = $m;
}
ksort($porEspSueltos);
$pillClase = fn(string $k): string => in_array($k, ['listo', 'justo', 'bloqueado', 'sinreq'], true) ? $k : 'sinreq';
$totalMatsLista = count($datosProyecto['materiales'] ?? []);
$totalRelsLista = count($datosProyecto['relaciones'] ?? []);
$tituloFiltros = $sinFiltros ? 'Todos los materiales' : $filtroTexto;
$numObjetivos = 0;
$hayVistaActual = false;
$numVisiblesVista = 0;
foreach ($grupos as $g) {
    $numObjetivos += count($g['objetivos_ids']);
    if (!empty($g['vista_actual'])) {
        $hayVistaActual = true;
        $numVisiblesVista += (int)($g['visibles'] ?? 0);
    }
}
$focoEtiquetas = ['vecindario' => 'Vecindario', 'ruta' => 'Ruta completa', 'antes' => 'Solo lo que necesita', 'despues' => 'Solo lo que depende de él', 'cadena' => 'Toda la cadena'];
$ocultarEtiquetas = ['nada' => 'Nada', 'foco' => 'Fuera del foco', 'dependientes' => 'Dependientes', 'solo_deps' => 'Solo material y dependencias'];
$nombreMat = fn(int $id): string => (string)($matById[$id]['nombre'] ?? ('#' . $id));
$miniatura = fn(array $m, int $size = 56): ?string => \Classes\Exportadores\DependenciasMaterialesPdfExporter::miniaturaBase64($m['imagen'] ?? null, $size);
$fuenteBoldPdf = __DIR__ . '/../../vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf';
$fuenteRegPdf = __DIR__ . '/../../vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf';
$anchoPdf = function (string $texto, float $fs, bool $bold = true) use ($fuenteBoldPdf, $fuenteRegPdf): float {
    $f = $bold ? $fuenteBoldPdf : $fuenteRegPdf;
    if (function_exists('imagettfbbox') && is_file($f)) {
        $b = @imagettfbbox($fs, 0, $f, $texto);
        if (is_array($b)) return (float)($b[2] - $b[0]) * 0.75;
    }
    return mb_strlen($texto) * $fs * ($bold ? 0.62 : 0.55);
};
$envolverPdf = function (string $texto, float $maxW, float $fs, int $maxLineas) use ($anchoPdf): array {
    $palabras = preg_split('/\s+/u', trim($texto));
    $lineas = []; $act = '';
    foreach ($palabras as $pal) {
        if ($pal === '') continue;
        $cand = $act === '' ? $pal : $act . ' ' . $pal;
        if ($anchoPdf($cand, $fs) <= $maxW) { $act = $cand; continue; }
        if ($act !== '') { $lineas[] = $act; $act = ''; }
        while ($pal !== '' && $anchoPdf($pal, $fs) > $maxW) {
            $corte = mb_strlen($pal);
            while ($corte > 1 && $anchoPdf(mb_substr($pal, 0, $corte), $fs) > $maxW) $corte--;
            $lineas[] = mb_substr($pal, 0, $corte);
            $pal = ltrim(mb_substr($pal, $corte));
        }
        if ($pal !== '') $act = $pal;
    }
    if ($act !== '') $lineas[] = $act;
    if (count($lineas) > $maxLineas) {
        $lineas = array_slice($lineas, 0, $maxLineas);
        $ult = $lineas[$maxLineas - 1];
        while (mb_strlen($ult) > 1 && $anchoPdf(rtrim($ult) . '…', $fs) > $maxW) $ult = mb_substr($ult, 0, mb_strlen($ult) - 1);
        $lineas[$maxLineas - 1] = rtrim($ult) . '…';
    }
    return $lineas;
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Dependencias de materiales - <?php echo $h($proyecto->nombre); ?></title>
<style>
    @page { margin: 18pt; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body { font-family: 'DejaVu Sans', sans-serif; color: #111827; font-size: 8pt; line-height: 1.3; }
    h1, h2, h3, h4 { margin: 0; color: #0f172a; }
    h1 { font-size: 18pt; line-height: 1.12; margin: 2pt 0 3pt; }
    h2 { font-size: 12pt; margin: 0 0 6pt; }
    h3 { font-size: 10pt; }
    .eyebrow { font-size: 6.3pt; font-weight: bold; text-transform: uppercase; letter-spacing: .8pt; color: #f97316; }
    .sub { font-size: 8pt; color: #475569; }
    .meta { font-size: 7pt; color: #64748b; margin-top: 3pt; }
    .portada { page-break-after: always; }
    .cab { border-bottom: 1.6pt solid #0f172a; padding-bottom: 7pt; margin-bottom: 9pt; }
    .cab .sub strong { color: #334155; }
    .filtros-caja { padding: 5pt 7pt; border: .6pt solid #cbd5e1; background: #f8fafc; border-radius: 3pt; margin: 0 0 9pt; font-size: 7.1pt; color: #334155; line-height: 1.4; }
    .filtros-caja b { color: #0f172a; }
    .kpi-tab { width: 100%; border-collapse: collapse; margin: 0 0 9pt; table-layout: fixed; }
    .kpi-tab td { width: 20%; padding: 5pt 6pt; vertical-align: top; border: .6pt solid #cbd5e1; background: #f8fafc; }
    .kpi-tab .kpi-n { display: block; font-size: 16pt; font-weight: bold; line-height: 1.05; color: #0f172a; margin-top: 2pt; }
    .kpi-tab .kpi-t { display: block; font-size: 6.2pt; font-weight: bold; text-transform: uppercase; letter-spacing: .5pt; color: #64748b; }
    .kpi-tab .kpi-s { display: block; font-size: 6.1pt; color: #64748b; margin-top: 1pt; }
    .kpi-tab td.kpi-bad { border-color: #fecaca; background: #fef2f2; }
    .kpi-tab td.kpi-warn { border-color: #fde68a; background: #fffbeb; }
    .leyenda-tab { width: 100%; border-collapse: collapse; margin: 0 0 9pt; font-size: 6.8pt; color: #334155; }
    .leyenda-tab td { padding: 2pt 10pt 2pt 0; vertical-align: middle; white-space: nowrap; }
    .muestra-linea { display: inline-block; width: 22pt; height: 0; border-top: 1.2pt dashed #16a34a; vertical-align: middle; margin-right: 3pt; }
    .muestra-linea.ruta { border-top: 2pt dashed #ea580c; }
    .muestra-nodo { display: inline-block; width: 14pt; height: 9pt; border: 1pt solid #65a30d; background: #f7fbe9; vertical-align: middle; margin-right: 3pt; border-radius: 3pt; }
    .muestra-aro { display: inline-block; width: 15pt; height: 10pt; border: 1.4pt solid #4d7c0f; background: #f4fae5; vertical-align: middle; margin-right: 3pt; border-radius: 4pt; }
    .etq-demo { display: inline-block; border: .6pt solid #16a34a; border-radius: 6pt; background: #f0fdf4; color: #0f172a; font-size: 5.3pt; font-weight: bold; line-height: 10pt; padding: 0 3pt; margin-right: 4pt; vertical-align: middle; }
    .etq-demo .etq-dot, .etq-rel .etq-dot { display: inline-block; width: 2.6pt; height: 2.6pt; border-radius: 50%; background: #16a34a; margin-right: 2pt; vertical-align: middle; }
    .pill { display: inline-block; padding: .35pt 3pt .35pt 2pt; border-radius: 6pt; font-size: 5.4pt; font-weight: bold; line-height: 1.25; white-space: nowrap; border: .45pt solid transparent; }
    .pill .pdot { display: inline-block; width: 2.4pt; height: 2.4pt; border-radius: 2pt; margin-right: 1.7pt; vertical-align: middle; }
    .pill.listo { background: #dcfce7; color: #166534; border-color: #86efac; }
    .pill.listo .pdot { background: #16a34a; }
    .pill.justo { background: #fef3c7; color: #92400e; border-color: #fcd34d; }
    .pill.justo .pdot { background: #d97706; }
    .pill.bloqueado { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
    .pill.bloqueado .pdot { background: #dc2626; }
    .pill.sinreq { background: #e2e8f0; color: #475569; border-color: #cbd5e1; }
    .pill.sinreq .pdot { background: #94a3b8; }
    .resumen-tab { width: 100%; border-collapse: collapse; margin-top: 3pt; font-size: 6.9pt; table-layout: fixed; }
    .resumen-tab th { background: #17365d; color: #ffffff; text-align: left; padding: 4pt 4.5pt; border: .5pt solid #17365d; font-size: 6.2pt; line-height: 1.2; }
    .resumen-tab td { border: .5pt solid #cbd5e1; padding: 3.2pt 4.5pt; vertical-align: top; }
    .resumen-tab tr:nth-child(even) td { background: #f8fafc; }
    .resumen-tab .num { text-align: center; white-space: nowrap; }
    .resumen-tab .mat-final { font-weight: bold; color: #0f172a; }
    .resumen-tab .foto-mini { width: 18pt; height: 18pt; border-radius: 2pt; border: .4pt solid #cbd5e1; }
    .nota { font-size: 6.9pt; color: #475569; margin: 8pt 0 0; line-height: 1.4; }
    .nota b { color: #334155; }

    /* Hojas de trazabilidad: área útil 1188 × 756 pt (tabloid horizontal con margen 18 pt) */
    .hoja { position: relative; width: 1188pt; height: 746pt; overflow: hidden; page-break-after: always; }
    .hoja-cab { position: absolute; left: 0; top: 0; width: 1188pt; height: 56pt; border-bottom: 1pt solid #cbd5e1; overflow: hidden; }
    .hoja-cab-t { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .hoja-cab-t td { vertical-align: top; padding: 0; border: 0; }
    .hoja-tit { font-size: 9.8pt; font-weight: bold; color: #0f172a; line-height: 1.17; margin-top: 1pt; max-height: 24pt; overflow: hidden; }
    .hoja-sub { font-size: 6.5pt; color: #64748b; margin-top: 1pt; overflow: hidden; white-space: nowrap; }
    .hoja-meta { font-size: 6.5pt; color: #334155; text-align: right; line-height: 1.5; }
    .hoja-leyenda { font-size: 6pt; color: #475569; text-align: right; margin-top: 1pt; white-space: nowrap; }
    .mapa { position: absolute; left: 0; top: 62pt; width: 1188pt; height: 650pt; }
    .col-cab { position: absolute; font-size: 5.9pt; font-weight: bold; text-transform: uppercase; letter-spacing: .35pt; color: #64748b; line-height: 10pt; height: 10pt; overflow: hidden; }
    .col-cab b { display: inline-block; margin-left: 2pt; padding: 0 2.5pt; border-radius: 4pt; background: #e2e8f0; color: #334155; font-size: 5.4pt; }
    .seg-casing { position: absolute; background: #ffffff; }
    .seg { position: absolute; }
    .seg.ruta { }
    .puerto { position: absolute; width: 2.2pt; height: 2.2pt; border-radius: 1.2pt; border: .5pt solid #ffffff; }
    .puerto.ruta { width: 2.8pt; height: 2.8pt; border-radius: 1.5pt; }
    .flecha { position: absolute; width: 6pt; height: 6pt; overflow: hidden; font-family: 'DejaVu Sans', sans-serif; font-size: 5.3pt; line-height: 1; }
    .flecha.ruta { width: 7pt; height: 7pt; font-size: 6.2pt; line-height: 1; }
    .etq-rel {
      position: absolute; z-index: 6; box-sizing: border-box; border: .7pt solid #94a3b8; border-radius: 6pt;
      background: #ffffff; color: #0f172a; font-size: 5pt; font-weight: bold; line-height: 9.2pt;
      height: 10.4pt; text-align: center; white-space: nowrap; overflow: hidden;
    }
    .etq-rel.ruta { border-width: .9pt; }
    .nodo-aro { position: absolute; border: 1.35pt solid #65a30d; border-radius: 6pt; background: transparent; }
    .nodo-aro.est-justo { border-color: #d97706; }
    .nodo-aro.est-bloqueado { border-color: #dc2626; }
    .nodo-aro.est-sinreq { border-color: #94a3b8; }
    .nodo {
      position: absolute; overflow: hidden; border: .8pt solid #cbd5e1; border-radius: 4.2pt;
      background: #f8fafc;
    }
    .nodo.est-listo { border-color: #65a30d; background: #f7fbe9; }
    .nodo.est-justo { border-color: #d97706; background: #fff8e6; }
    .nodo.est-bloqueado { border-color: #dc2626; background: #fff1f2; }
    .nodo.est-sinreq { border-color: #94a3b8; background: #f8fafc; }
    .nodo.en-ruta { border-width: 1.05pt; }
    .nodo.objetivo { border-width: 1.55pt; background: #f4fae5; border-color: #4d7c0f; }
    .nodo.objetivo.est-justo { background: #fff8e6; border-color: #b45309; }
    .nodo.objetivo.est-bloqueado { background: #fff1f2; border-color: #b91c1c; }
    .nodo.objetivo.est-sinreq { background: #f8fafc; border-color: #64748b; }
    .nodo-img { position: absolute; border-radius: 2.8pt; border: .5pt solid #d6d3c8; background: #ffffff; }
    .nodo-nom { position: absolute; font-weight: bold; color: #0f172a; overflow: hidden; word-wrap: break-word; }
    .nodo-ref { position: absolute; color: #64748b; white-space: nowrap; overflow: hidden; }
    .nodo-grados { position: absolute; text-align: right; white-space: nowrap; overflow: hidden; }
    .grado {
      display: inline-block; margin-left: 1.2pt; padding: .1pt 1.8pt; border: .45pt solid #cbd5e1;
      border-radius: 4pt; background: #ffffff; color: #475569; font-size: 4.4pt; font-weight: bold; line-height: 1.2;
    }
    .grado b { color: #0284c7; font-weight: bold; }
    .nodo-meta { position: absolute; white-space: nowrap; overflow: hidden; }
    .nodo-fecha-line { position: absolute; white-space: nowrap; overflow: hidden; color: #64748b; }
    .nodo-fecha { margin-left: 3pt; color: #64748b; }
    .mapa-no { position: absolute; left: 0; top: 100pt; width: 1188pt; padding: 18pt; border: .8pt solid #cbd5e1; background: #f8fafc; color: #475569; text-align: center; font-size: 8.5pt; }
    .ruta-caja { position: absolute; left: 0; top: 714pt; width: 1188pt; height: 30pt; border-top: 1pt solid #cbd5e1; padding-top: 2.5pt; overflow: hidden; font-size: 6pt; line-height: 1.28; color: #334155; }
    .ruta-caja b { color: #c2410c; }
    .ruta-flecha { color: #ea580c; font-weight: bold; }

    /* Anexos en flujo normal para que Dompdf pagine solo */
    .detalle { padding-top: 2pt; }
    .det-cab { border-bottom: 1.4pt solid #0f172a; padding-bottom: 5pt; margin-bottom: 8pt; }
    .det-cab h2 { margin: 0; }
    .det-seccion { margin-top: 10pt; }
    .det-seccion-cab { border-bottom: 1pt solid #cbd5e1; padding-bottom: 3pt; margin-bottom: 5pt; page-break-after: avoid; }
    .det-seccion-cab h3 { font-size: 10pt; }
    .det-seccion-cab span { font-size: 7pt; font-weight: normal; color: #64748b; margin-left: 4pt; }
    table.det-tabla { width: 100%; border-collapse: collapse; font-size: 6.6pt; margin-bottom: 2pt; }
    .det-tabla thead { display: table-header-group; }
    .det-tabla th { background: #17365d; color: #ffffff; text-align: left; padding: 3pt 3.5pt; border: .5pt solid #17365d; font-size: 6.1pt; line-height: 1.2; }
    .det-tabla td { border: .5pt solid #cbd5e1; padding: 3pt 3.5pt; vertical-align: top; line-height: 1.3; }
    .det-tabla tr { page-break-inside: avoid; }
    .det-tabla tr.grupo td { background: #e2e8f0; color: #0f172a; font-weight: bold; font-size: 7pt; padding: 4pt 5pt; border: .5pt solid #94a3b8; }
    .det-tabla .mat-nom { font-weight: bold; color: #0f172a; }
    .det-tabla .mat-ref { display: block; font-size: 5.8pt; color: #64748b; margin-top: .5pt; }
    .det-tabla .foto-mini { width: 15pt; height: 15pt; border-radius: 2pt; border: .4pt solid #cbd5e1; }
    .det-tabla .rel-dot { display: inline-block; width: 5pt; height: 5pt; border-radius: 3pt; margin-right: 2.5pt; vertical-align: middle; }
    .vacio { padding: 12pt; text-align: center; color: #64748b; background: #f8fafc; border: .6pt solid #cbd5e1; }
</style>
</head>
<body>

<!-- ===================== PORTADA / ÍNDICE DE PUNTOS B ===================== -->
<div class="portada">
    <div class="cab">
        <div class="eyebrow">Materiales y compras · Trazabilidad de dependencias</div>
        <h1>Dependencias de materiales</h1>
        <div class="sub"><strong><?php echo $h($proyecto->nombre); ?></strong><?php echo $proyecto->codigo ? ' · ' . $h($proyecto->codigo) : ''; ?><?php echo $proyecto->ubicacion ? ' · ' . $h($proyecto->ubicacion) : ''; ?></div>
        <div class="meta">Generado el <?php echo $h($generado); ?> · Modo: <?php echo $h($modo); ?> · <?php echo $h($tituloFiltros); ?></div>
    </div>

    <div class="filtros-caja">
        <b>Filtros del reporte:</b> <?php echo $h($filtroTexto); ?>
        <?php if (!$sinFiltros && !$hayVistaActual): ?> · <b><?php echo (int)$resumen['materiales']; ?></b> de <?php echo $totalMatsLista; ?> materiales del proyecto<?php endif; ?>
        · <b>Cómo leerlo:</b> <?php echo $hayVistaActual
            ? 'el reporte reproduce la vista actual del mapa con sus mismas columnas, materiales visibles, foco y ocultamiento; el material seleccionado queda resaltado con doble borde y halo, y cada relación conserva su color y etiqueta.'
            : 'cada hoja sigue la trazabilidad de un material final (punto B): los prerrequisitos aparecen a la izquierda y se conectan hasta el material objetivo a la derecha. Cada relación tiene su <b>color y etiqueta</b> (Entregado / Instalado y retraso); la <b>ruta principal</b> lleva trazo más grueso y el objetivo doble borde con halo.'; ?>
    </div>

    <table class="kpi-tab">
        <tr>
            <td><span class="kpi-t">Materiales</span><span class="kpi-n"><?php echo (int)$resumen['materiales']; ?></span><span class="kpi-s"><?php echo $sinFiltros ? 'en el reporte' : 'de ' . $totalMatsLista . ' del proyecto'; ?></span></td>
            <td><span class="kpi-t">Relaciones</span><span class="kpi-n"><?php echo (int)$resumen['relaciones']; ?></span><span class="kpi-s"><?php echo $sinFiltros ? 'en el reporte' : 'de ' . $totalRelsLista . ' del proyecto'; ?></span></td>
            <td><span class="kpi-t">Cadenas</span><span class="kpi-n"><?php echo (int)$resumen['cadenas']; ?></span><span class="kpi-s">conectadas</span></td>
            <?php if ($hayVistaActual): ?>
            <td><span class="kpi-t">Visibles en mapa</span><span class="kpi-n"><?php echo (int)$numVisiblesVista; ?></span><span class="kpi-s">de <?php echo count($datosProyecto['materiales']); ?> del proyecto</span></td>
            <td><span class="kpi-t">Hojas</span><span class="kpi-n"><?php echo count($grupos); ?></span><span class="kpi-s">vista actual</span></td>
            <?php else: ?>
            <td class="<?php echo $numObjetivos ? '' : ''; ?>"><span class="kpi-t">Materiales finales</span><span class="kpi-n"><?php echo (int)$numObjetivos; ?></span><span class="kpi-s">puntos B del reporte</span></td>
            <td><span class="kpi-t">Redes</span><span class="kpi-n"><?php echo count($grupos); ?></span><span class="kpi-s">hojas de trazabilidad</span></td>
            <?php endif; ?>
        </tr>
        <tr>
            <td class="<?php echo $resumen['bloqueados'] ? 'kpi-bad' : ''; ?>"><span class="kpi-t">Bloqueados</span><span class="kpi-n"><?php echo (int)$resumen['bloqueados']; ?></span><span class="kpi-s">materiales</span></td>
            <td class="<?php echo $resumen['justos'] ? 'kpi-warn' : ''; ?>"><span class="kpi-t">Llegan tarde</span><span class="kpi-n"><?php echo (int)$resumen['justos']; ?></span><span class="kpi-s">materiales</span></td>
            <td class="<?php echo !empty($totalProyecto['actividades_bloqueadas']) ? 'kpi-bad' : ''; ?>"><span class="kpi-t">Act. bloqueadas</span><span class="kpi-n"><?php echo (int)($totalProyecto['actividades_bloqueadas'] ?? 0); ?></span><span class="kpi-s">por materiales</span></td>
            <td class="<?php echo !empty($totalProyecto['actividades_atrasadas']) ? 'kpi-warn' : ''; ?>"><span class="kpi-t">Act. atrasadas</span><span class="kpi-n"><?php echo (int)($totalProyecto['actividades_atrasadas'] ?? 0); ?></span><span class="kpi-s">por materiales</span></td>
            <td class="<?php echo !empty($totalProyecto['dias']) ? 'kpi-warn' : ''; ?>"><span class="kpi-t">Días de atraso</span><span class="kpi-n"><?php echo (int)($totalProyecto['dias'] ?? 0); ?></span><span class="kpi-s">acumulados</span></td>
        </tr>
    </table>

    <table class="leyenda-tab">
        <tr>
            <td><span class="pill listo"><i class="pdot"></i>Disponible</span></td>
            <td><span class="pill justo"><i class="pdot"></i>Llega tarde</span></td>
            <td><span class="pill bloqueado"><i class="pdot"></i>Bloqueado</span></td>
            <td><span class="pill sinreq"><i class="pdot"></i>Sin requisitos</span></td>
            <td><span class="muestra-nodo"></span> Tarjeta de material</td>
            <td><span class="muestra-aro"></span> Material final (punto B) con halo</td>
        </tr>
        <tr>
            <td colspan="6"><span class="muestra-linea"></span> Línea discontinua de color = relación con etiqueta <span class="etq-demo"><i class="etq-dot"></i>Entregado</span> · <span class="muestra-linea ruta"></span> ruta principal más gruesa · las etiquetas muestran <b>Entregado</b> o <b>Instalado</b> y el retraso si existe.</td>
        </tr>
    </table>

    <h2><?php echo $hayVistaActual ? 'Vista actual del mapa (material seleccionado)' : 'Materiales finales del reporte (puntos B)'; ?></h2>
    <?php if (!$grupos): ?>
        <div class="vacio">No hay materiales finales conectados en este reporte.<?php if ($mapa['sueltos']): ?> Los <?php echo count($mapa['sueltos']); ?> materiales sin conexiones se listan en el anexo.<?php endif; ?></div>
    <?php else: ?>
        <table class="resumen-tab">
            <thead><tr>
                <th style="width:4%">Hoja</th>
                <th style="width:4%">Foto</th>
                <th style="width:20%"><?php echo $hayVistaActual ? 'Material seleccionado' : 'Material final (punto B)'; ?></th>
                <th style="width:5%">Cadena</th>
                <th style="width:15%">Título de cadena</th>
                <th style="width:5%">Nivel</th>
                <th style="width:7%"><?php echo $hayVistaActual ? 'Materiales visibles' : 'Materiales en su red'; ?></th>
                <th style="width:8%"><?php echo $hayVistaActual ? 'Relaciones visibles' : 'Relaciones de su red'; ?></th>
                <th style="width:7%">Entrada directa</th>
                <th style="width:7%">Pasos ruta principal</th>
                <th style="width:18%">Especialidad</th>
            </tr></thead>
            <tbody>
            <?php foreach ($grupos as $gi => $g): foreach ($g['objetivos_info'] as $oid => $info): $m = $info['m']; $mini = $miniatura($m, 44); ?>
                <tr>
                    <td class="num"><strong><?php echo (int)$g['n'] + 1; ?></strong></td>
                    <td><?php if ($mini): ?><img class="foto-mini" src="<?php echo $mini; ?>" alt=""><?php else: ?><span style="color:#94a3b8">—</span><?php endif; ?></td>
                    <td><span class="mat-final"><?php echo $h($m['nombre']); ?></span></td>
                    <td class="num"><?php echo (int)$g['cadena']['n']; ?></td>
                    <td><?php echo !empty($g['titulo_cadena']) ? '<strong>' . $h($g['titulo_cadena']) . '</strong>' : '<span style="color:#94a3b8">—</span>'; ?></td>
                    <td class="num"><?php echo (int)$info['nivel'] + 1; ?></td>
                    <td class="num"><?php echo (int)$info['red']; ?></td>
                    <td class="num"><?php echo (int)$info['relaciones']; ?></td>
                    <td class="num"><?php echo (int)$info['directos']; ?></td>
                    <td class="num"><?php echo (int)$info['ruta_pasos']; ?></td>
                    <td><?php echo $h($m['especialidad'] ?: '—'); ?></td>
                </tr>
            <?php endforeach; endforeach; ?>
            <?php if ($mapa['sueltos']): ?>
                <tr>
                    <td class="num">—</td>
                    <td>—</td>
                    <td><strong>Sin conexiones</strong> (no tienen ruta de dependencias)</td>
                    <td class="num">—</td>
                    <td>—</td>
                    <td class="num">—</td>
                    <td class="num">—</td>
                    <td class="num">0</td>
                    <td class="num">—</td>
                    <td class="num">—</td>
                    <td>Listados en el anexo</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <p class="nota"><b>Notas:</b> <?php echo $hayVistaActual
        ? 'esta hoja reproduce la vista actual del mapa: mismas columnas, materiales visibles, foco y ocultamiento que en pantalla. El material seleccionado se marca con doble borde y halo; cada relación conserva su color y etiqueta (Entregado / Instalado y retraso).'
        : 'un material final es el que ningún otro material necesita después de él (hoja del grafo, nivel más alto de su ruta). Los objetivos que comparten exactamente la misma red de prerrequisitos se dibujan en la misma hoja para no repetir el mismo diagrama; en la columna de nivel más alto aparecen todos los puntos B. Cada relación usa su color y etiqueta (Entregado / Instalado y retraso) con flechas del prerrequisito al material que lo necesita; el borde y fondo de cada tarjeta indican el estado, la ruta principal lleva trazo más grueso y el objetivo doble borde con halo. El anexo final incluye las relaciones y los materiales sin conexiones.'; ?></p>
</div>

<!-- ===================== HOJAS DE TRAZABILIDAD POR MATERIAL FINAL ===================== -->
<?php foreach ($grupos as $gi => $g): $dg = $diagramas[$gi] ?? ['ok' => false, 'motivo' => 'No se pudo calcular el mapa.']; $infos = $g['objetivos_info']; $multi = count($infos) > 1; $objs = array_values($infos);
    $tituloCadena = trim((string)($g['titulo_cadena'] ?? ''));
    $esEnfoque = !empty($filtros['enfocar_material']);
    $esVistaActual = !empty($g['vista_actual']);
    if ($esVistaActual) {
        $selMapa = (int)($g['sel_id'] ?? 0);
        $mSel = $matById[$selMapa] ?? ($g['objetivos_info'][$selMapa]['m'] ?? null);
        $titMapa = $mSel ? (string)$mSel['nombre'] : 'Vista actual del mapa';
        if (mb_strlen($titMapa) > 96) $titMapa = mb_substr($titMapa, 0, 95) . '…';
        $eyebrow = 'Vista actual del mapa · Material seleccionado';
        $subMapa = 'Cadena ' . (int)$g['cadena']['n'] . ($tituloCadena !== '' ? ' · ' . $tituloCadena : '') . ' · ' . (int)($g['visibles'] ?? 0) . ' materiales visibles de ' . (int)($g['total_cadena'] ?? 0) . ' · ' . count($g['relaciones']) . ' relaciones';
        $metaMapa = 'Foco: ' . ($focoEtiquetas[$filtros['foco_modo'] ?? 'vecindario'] ?? 'Vecindario') . ' · Ocultar: ' . ($ocultarEtiquetas[$filtros['ocultar'] ?? 'nada'] ?? 'Nada');
    } elseif (!$multi) {
        $o0 = $objs[0];
        $titMapa = (string)$o0['m']['nombre'];
        if (mb_strlen($titMapa) > 96) $titMapa = mb_substr($titMapa, 0, 95) . '…';
        $eyebrow = 'Trazabilidad · ' . ($esEnfoque ? 'Material seleccionado' : 'Material final') . ' · Nivel ' . ((int)$o0['nivel'] + 1);
        $subMapa = 'Cadena ' . (int)$g['cadena']['n'] . ($tituloCadena !== '' ? ' · ' . $tituloCadena : '') . ' · ' . ($o0['m']['especialidad'] ?: 'Sin especialidad') . ' · ' . (int)$o0['red'] . ' materiales en su red · ' . (int)$o0['relaciones'] . ' relaciones';
        $metaMapa = ($esEnfoque ? 'Material seleccionado + sus dependencias' : 'Destino: 1 material final') . ' · ' . (int)$o0['directos'] . ' entrada(s) directa(s)';
    } else {
        $nivelesObj = array_unique(array_map(fn($x) => (int)$x['nivel'] + 1, $objs));
        $eyebrow = 'Trazabilidad · ' . count($objs) . ' materiales finales · Nivel ' . implode(' / ', $nivelesObj);
        $titMapa = count($objs) . ' materiales finales que comparten la misma red';
        $destinos = implode(' · ', array_map(fn($x) => (string)$x['m']['nombre'], $objs));
        if (mb_strlen($destinos) > 150) $destinos = mb_substr($destinos, 0, 149) . '…';
        $subMapa = 'Cadena ' . (int)$g['cadena']['n'] . ($tituloCadena !== '' ? ' · ' . $tituloCadena : '') . ' · Destinos: ' . $destinos;
        $metaMapa = count($objs) . ' materiales finales en la columna de nivel más alto';
    }
?>
<div class="hoja">
    <div class="hoja-cab">
        <table class="hoja-cab-t"><tr>
            <td style="width:70%">
                <div class="eyebrow"><?php echo $h($eyebrow); ?></div>
                <div class="hoja-tit"><?php echo $h($titMapa); ?></div>
                <div class="hoja-sub"><?php echo $h($subMapa); ?></div>
            </td>
            <td style="width:30%">
                <div class="hoja-meta"><?php echo $h($metaMapa); ?></div>
                <div class="hoja-leyenda">Color = relación &nbsp;·&nbsp; etiqueta = requisito &nbsp;·&nbsp; objetivo con halo</div>
            </td>
        </tr></table>
    </div>

    <?php if (!empty($dg['ok'])): ?>
    <div class="mapa" style="width:<?php echo (float)$dg['ancho']; ?>pt;height:<?php echo (float)$dg['alto']; ?>pt;">
        <?php foreach ($dg['segmentos'] as $sg): $cw = !empty($sg['ruta']) ? 3.4 : 2.2; ?>
            <?php if ($sg['t'] === 'h'): ?>
            <div class="seg-casing" style="left:<?php echo number_format((float)$sg['x'], 2, '.', ''); ?>pt;top:<?php echo number_format((float)$sg['y'] - $cw / 2, 2, '.', ''); ?>pt;width:<?php echo number_format((float)$sg['len'], 2, '.', ''); ?>pt;height:<?php echo number_format($cw, 2, '.', ''); ?>pt;"></div>
            <?php else: ?>
            <div class="seg-casing" style="left:<?php echo number_format((float)$sg['x'] - $cw / 2, 2, '.', ''); ?>pt;top:<?php echo number_format((float)$sg['y'], 2, '.', ''); ?>pt;width:<?php echo number_format($cw, 2, '.', ''); ?>pt;height:<?php echo number_format((float)$sg['len'], 2, '.', ''); ?>pt;"></div>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php foreach ($dg['segmentos'] as $sg): $bw = !empty($sg['ruta']) ? 2.1 : 1.2; ?>
            <?php if ($sg['t'] === 'h'): ?>
            <div class="seg<?php echo !empty($sg['ruta']) ? ' ruta' : ''; ?>" style="left:<?php echo number_format((float)$sg['x'], 2, '.', ''); ?>pt;top:<?php echo number_format((float)$sg['y'] - $bw / 2, 2, '.', ''); ?>pt;width:<?php echo number_format((float)$sg['len'], 2, '.', ''); ?>pt;height:0;border-top:<?php echo $bw; ?>pt dashed <?php echo $h($sg['color']); ?>;"></div>
            <?php else: ?>
            <div class="seg<?php echo !empty($sg['ruta']) ? ' ruta' : ''; ?>" style="left:<?php echo number_format((float)$sg['x'] - $bw / 2, 2, '.', ''); ?>pt;top:<?php echo number_format((float)$sg['y'], 2, '.', ''); ?>pt;width:0;height:<?php echo number_format((float)$sg['len'], 2, '.', ''); ?>pt;border-left:<?php echo $bw; ?>pt dashed <?php echo $h($sg['color']); ?>;"></div>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php foreach ($dg['puertos'] as $pt): ?>
            <div class="puerto<?php echo !empty($pt['ruta']) ? ' ruta' : ''; ?>" style="left:<?php echo number_format((float)$pt['x'], 2, '.', ''); ?>pt;top:<?php echo number_format((float)$pt['y'], 2, '.', ''); ?>pt;background:<?php echo $h($pt['color']); ?>;"></div>
        <?php endforeach; ?>
        <?php foreach ($dg['flechas'] as $fl): ?>
            <div class="flecha<?php echo !empty($fl['ruta']) ? ' ruta' : ''; ?>" style="left:<?php echo number_format((float)$fl['x'], 2, '.', ''); ?>pt;top:<?php echo number_format((float)$fl['y'], 2, '.', ''); ?>pt;color:<?php echo $h($fl['color']); ?>">▶</div>
        <?php endforeach; ?>
        <?php foreach ($dg['columnas'] as $col): ?>
            <div class="col-cab" style="left:<?php echo number_format((float)$col['left'], 2, '.', ''); ?>pt;top:<?php echo number_format((float)$col['top'], 2, '.', ''); ?>pt;width:<?php echo number_format((float)$col['width'], 2, '.', ''); ?>pt;"><?php echo $h($col['label']); ?><b><?php echo (int)$col['count']; ?></b></div>
        <?php endforeach; ?>
        <?php foreach ($dg['nodos'] as $id => $nd): $m = $nd['m']; $e = $estado($m); $cardH = (float)$nd['h']; $cardW = (float)$nd['w'];
            $full = $cardH >= 37.5; $medium = !$full && $cardH >= 26.5;
            $padX = $full ? 4.0 : ($medium ? 2.8 : 2.2);
            $padY = $full ? 3.2 : ($medium ? 2.2 : 1.5);
            $mini = $cardH >= 18 ? $miniatura($m, 72) : null;
            $imgPt = $mini ? ($full ? min(22.0, max(16.0, $cardH - 23.0)) : ($medium ? min(17.0, max(11.0, $cardH - 12.0)) : min(13.0, max(8.0, $cardH - 9.0)))) : 0.0;
            if (!$mini) $imgPt = 0.0;
            $reqN = (int)($m['requiere'] ?? 0); $depN = (int)($m['requerido_por'] ?? 0);
            $mostrarGrados = ($reqN || $depN) && $cardW >= 115;
            $gradoW = $mostrarGrados ? ($full ? 21.5 : ($medium ? 19.5 : 17.0)) : 0.0;
            $fsGrado = $full ? 4.8 : ($medium ? 4.5 : 4.0);
            $fsNom = $full ? 6.8 : ($medium ? 5.8 : 5.0);
            $lhNom = $fsNom * 1.14;
            $lineasMax = ($full || $medium) ? 2 : ($cardH >= 23 ? 2 : 1);
            $txtLeft = $padX + ($imgPt > 0 ? $imgPt + ($full ? 3.0 : ($medium ? 2.3 : 1.9)) : 0.0);
            $anchoNom = max(18.0, $cardW - $txtLeft - $padX - $gradoW);
            $nom = (string)($m['nombre'] ?? '');
            $partesNom = $envolverPdf($nom, max(10.0, $anchoNom - 1.5), $fsNom, $lineasMax);
            $nomHtml = implode('<br>', array_map($h, $partesNom));
            $nomLineas = count($partesNom);
            $ref = trim((string)($m['referencia'] ?? ''));
            $showRef = $ref !== '' && ($full || ($medium && $cardH >= 29.5));
            $refFs = $full ? 5.2 : 4.4;
            $refTxt = $ref;
            if ($showRef) {
                while (mb_strlen($refTxt) > 1 && $anchoPdf($refTxt, $refFs, false) > $anchoNom - 1.5) $refTxt = mb_substr($refTxt, 0, mb_strlen($refTxt) - 1);
                if ($refTxt !== $ref) $refTxt = rtrim($refTxt) . '…';
            }
            $fechaTxt = !empty($m['disponible']) ? 'Disponible ' . $fmt($m['disponible']) : (!empty($m['entrega_prog']) ? 'Entrega ' . $fmt($m['entrega_prog']) : '');
            $pillFs = $full ? 5.2 : ($medium ? 4.9 : 4.4);
            $dateFs = $full ? 5.0 : ($medium ? 4.7 : 4.2);
            $pills = '<span class="pill ' . $pillClase($e['k']) . '" style="font-size:' . number_format($pillFs, 1, '.', '') . 'pt;"><i class="pdot"></i>' . $h($e['t']) . '</span>';
            $stacked = $full && $cardH >= 41;
            $metaTop = $cardH - $padY - max(5.8, $pillFs * 1.55) + 0.2;
            $statusFs = $pillFs;
            $clNodo = 'nodo est-' . $pillClase($e['k']) . (!empty($nd['enRuta']) ? ' en-ruta' : '') . (!empty($nd['objetivo']) ? ' objetivo' : '');
            $gradosHtml = '';
            if ($mostrarGrados) {
                $gradosHtml = '<div class="nodo-grados" style="left:' . number_format($cardW - $padX - $gradoW, 2, '.', '') . 'pt;top:' . number_format($padY, 2, '.', '') . 'pt;width:' . number_format($gradoW, 2, '.', '') . 'pt;font-size:' . number_format($fsGrado, 1, '.', '') . 'pt;">'
                    . ($reqN ? '<span class="grado"><b>←</b> ' . $reqN . '</span>' : '')
                    . ($depN ? '<span class="grado">' . $depN . ' <b>→</b></span>' : '')
                    . '</div>';
            }
        ?>
            <?php if (!empty($nd['objetivo'])): ?>
            <div class="nodo-aro est-<?php echo $pillClase($e['k']); ?>" style="left:<?php echo number_format((float)$nd['x'] - 2.0, 2, '.', ''); ?>pt;top:<?php echo number_format((float)$nd['y'] - 2.0, 2, '.', ''); ?>pt;width:<?php echo number_format($cardW + 4.0, 2, '.', ''); ?>pt;height:<?php echo number_format($cardH + 4.0, 2, '.', ''); ?>pt;"></div>
            <?php endif; ?>
            <div class="<?php echo $clNodo; ?>" style="left:<?php echo number_format((float)$nd['x'], 2, '.', ''); ?>pt;top:<?php echo number_format((float)$nd['y'], 2, '.', ''); ?>pt;width:<?php echo number_format($cardW, 2, '.', ''); ?>pt;height:<?php echo number_format($cardH, 2, '.', ''); ?>pt;">
                <?php if ($mini): ?><img class="nodo-img" src="<?php echo $mini; ?>" style="left:<?php echo number_format($padX, 2, '.', ''); ?>pt;top:<?php echo number_format($padY, 2, '.', ''); ?>pt;width:<?php echo number_format($imgPt, 2, '.', ''); ?>pt;height:<?php echo number_format($imgPt, 2, '.', ''); ?>pt;" alt=""><?php endif; ?>
                <div class="nodo-nom" style="left:<?php echo number_format($txtLeft, 2, '.', ''); ?>pt;top:<?php echo number_format($padY, 2, '.', ''); ?>pt;width:<?php echo number_format($anchoNom, 2, '.', ''); ?>pt;font-size:<?php echo number_format($fsNom, 2, '.', ''); ?>pt;line-height:<?php echo number_format($lhNom, 2, '.', ''); ?>pt;max-height:<?php echo number_format($lineasMax * $lhNom, 2, '.', ''); ?>pt;"><?php echo $nomHtml; ?></div>
                <?php if ($showRef): ?>
                <div class="nodo-ref" style="left:<?php echo number_format($txtLeft, 2, '.', ''); ?>pt;top:<?php echo number_format($padY + $nomLineas * $lhNom + ($full ? 0.8 : 0.3), 2, '.', ''); ?>pt;width:<?php echo number_format($anchoNom, 2, '.', ''); ?>pt;font-size:<?php echo number_format($refFs, 1, '.', ''); ?>pt;line-height:<?php echo number_format($refFs * 1.25, 2, '.', ''); ?>pt;"><?php echo $h($refTxt); ?></div>
                <?php endif; ?>
                <?php if ($stacked): ?>
                    <div class="nodo-meta" style="left:<?php echo number_format($padX, 2, '.', ''); ?>pt;top:<?php echo number_format($cardH - 16.8, 2, '.', ''); ?>pt;"><?php echo $pills; ?></div>
                    <?php if ($fechaTxt !== ''): ?><div class="nodo-fecha-line" style="left:<?php echo number_format($padX, 2, '.', ''); ?>pt;top:<?php echo number_format($cardH - 8.2, 2, '.', ''); ?>pt;font-size:<?php echo number_format($dateFs, 1, '.', ''); ?>pt;line-height:<?php echo number_format($dateFs * 1.25, 2, '.', ''); ?>pt;"><?php echo $h($fechaTxt); ?></div><?php endif; ?>
                <?php elseif ($cardH >= 16): ?>
                    <div class="nodo-meta" style="left:<?php echo number_format($padX, 2, '.', ''); ?>pt;top:<?php echo number_format($metaTop, 2, '.', ''); ?>pt;font-size:<?php echo number_format($dateFs, 1, '.', ''); ?>pt;"><?php echo $pills; ?><?php if ($fechaTxt !== '' && $cardH >= 19): ?><span class="nodo-fecha" style="font-size:<?php echo number_format($dateFs, 1, '.', ''); ?>pt;"><?php echo $h($fechaTxt); ?></span><?php endif; ?></div>
                <?php endif; ?>
                <?php echo $gradosHtml; ?>
            </div>
        <?php endforeach; ?>
        <?php foreach ($dg['etiquetas'] as $eq): ?>
            <div class="etq-rel<?php echo !empty($eq['ruta']) ? ' ruta' : ''; ?>" style="left:<?php echo number_format((float)$eq['x'], 2, '.', ''); ?>pt;top:<?php echo number_format((float)$eq['y'], 2, '.', ''); ?>pt;width:<?php echo number_format((float)$eq['w'], 2, '.', ''); ?>pt;height:<?php echo number_format((float)$eq['h'], 2, '.', ''); ?>pt;border-color:<?php echo $h($eq['color']); ?>;background:<?php echo $h($eq['bg']); ?>;"><span class="etq-dot" style="background:<?php echo $h($eq['color']); ?>"></span><?php echo $h($eq['txt']); ?></div>
        <?php endforeach; ?>
    </div>

    <?php
    // Ruta principal: si varios objetivos comparten red, se muestra la ruta común y los puntos B.
    $rutasIds = $g['rutas'];
    $rutaHtml = '';
    if (!$esVistaActual && $rutasIds) {
        if (count($rutasIds) === 1) {
            $rutaHtml = implode(' <span class="ruta-flecha">→</span> ', array_map(fn($id) => $h($nombreMat((int)$id)), $rutasIds[0]));
        } else {
            $minLen = min(array_map('count', $rutasIds));
            $cp = 0;
            while ($cp < $minLen) {
                $id0 = $rutasIds[0][$cp];
                $same = true;
                foreach ($rutasIds as $rt) if ((int)($rt[$cp] ?? 0) !== (int)$id0) { $same = false; break; }
                if (!$same) break;
                $cp++;
            }
            $comun = $cp ? array_map(fn($id) => $h($nombreMat((int)$id)), array_slice($rutasIds[0], 0, $cp)) : [];
            $destinosRuta = array_map(fn($x) => (string)$x['m']['nombre'], array_values($infos));
            if ($cp >= 1 && $cp === $minLen - 1) {
                $rutaHtml = implode(' <span class="ruta-flecha">→</span> ', $comun) . ' <span class="ruta-flecha">→</span> <b>{' . implode(' · ', array_map($h, $destinosRuta)) . '}</b>';
            } else {
                $partesRuta = [];
                foreach ($rutasIds as $rt) $partesRuta[] = implode(' <span class="ruta-flecha">→</span> ', array_map(fn($id) => $h($nombreMat((int)$id)), $rt));
                $rutaHtml = implode(' &nbsp;·&nbsp; ', $partesRuta);
            }
        }
    }
    ?>
    <?php if (!$esVistaActual): ?>
    <div class="ruta-caja"><b>Ruta principal (más larga) para llegar al material final:</b> <?php echo $rutaHtml; ?></div>
    <?php endif; ?>
    <?php else: ?>
        <div class="mapa-no"><?php echo $h($dg['motivo'] ?? 'El mapa no cabe en una lámina.'); ?></div>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<!-- ===================== ANEXOS ===================== -->
<div class="detalle">
    <div class="det-cab">
        <div class="eyebrow">Anexos</div>
        <h2>Conexiones y materiales sin conexiones</h2>
        <div class="sub"><?php echo $h($proyecto->nombre); ?> · <?php echo $h($tituloFiltros); ?> · <?php echo (int)$resumen['relaciones']; ?> relación(es) · <?php echo count($mapa['sueltos']); ?> material(es) sin conexiones</div>
    </div>

    <?php if ($mapa['sueltos']): ?>
    <div class="det-seccion">
        <div class="det-seccion-cab"><h3>Materiales sin conexiones <span><?php echo count($mapa['sueltos']); ?> material(es)</span></h3></div>
        <table class="det-tabla">
            <thead><tr>
                <th style="width:4%">Foto</th>
                <th style="width:34%">Material</th>
                <th style="width:14%">Especialidad</th>
                <th style="width:11%">Estado</th>
                <th style="width:15%">Compra / entrega</th>
                <th style="width:22%">Disponible / se necesita</th>
            </tr></thead>
            <tbody>
            <?php foreach ($porEspSueltos as $esp => $lista): ?>
                <tr class="grupo"><td colspan="6"><?php echo $h($esp); ?> · <?php echo count($lista); ?> material(es)</td></tr>
                <?php foreach ($lista as $m): $e = $estado($m); $mini = $miniatura($m, 44); ?>
                <tr>
                    <td><?php if ($mini): ?><img class="foto-mini" src="<?php echo $mini; ?>" alt=""><?php else: ?><span style="color:#94a3b8">—</span><?php endif; ?></td>
                    <td><span class="mat-nom"><?php echo $h($m['nombre']); ?></span><?php if (!empty($m['referencia'])): ?><span class="mat-ref">Ref. <?php echo $h($m['referencia']); ?></span><?php endif; ?></td>
                    <td><?php echo $h($m['especialidad'] ?: '—'); ?></td>
                    <td><span class="pill <?php echo $pillClase($e['k']); ?>"><?php echo $h($e['t']); ?></span></td>
                    <td><?php echo $h($compra($m)); ?><br><span class="mat-ref"><?php echo $h($entrega($m)); ?></span></td>
                    <td><div><b>Disp.:</b> <?php echo $h($fmt($m['disponible'] ?? null)); ?></div><div><b>Nec.:</b> <?php echo $h($fmt($m['necesidad'] ?? null)); ?></div></td>
                </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <div class="det-seccion">
        <div class="det-seccion-cab"><h3>Anexo de relaciones <span><?php echo count($relacionesReporte); ?> relación(es)</span></h3></div>
        <?php if (!$relacionesReporte): ?>
            <div class="vacio">No hay relaciones guardadas en este reporte.</div>
        <?php else: ?>
        <table class="det-tabla">
            <thead><tr>
                <th style="width:5%">#</th>
                <th style="width:6%">Cadena</th>
                <th style="width:24%">Prerrequisito (punto A)</th>
                <th style="width:24%">Material que lo necesita</th>
                <th style="width:14%">Requisito</th>
                <th style="width:8%">Retraso</th>
                <th style="width:19%">Nota</th>
            </tr></thead>
            <tbody>
            <?php $nRel = 0; foreach ($relacionesReporte as $r): $nRel++; $predId = (int)$r['pred']; $sucId = (int)$r['suc']; $colRel = \Classes\Exportadores\DependenciasMaterialesPdfExporter::colorRelacion((array)$r, $nRel - 1); ?>
                <tr>
                    <td><span class="rel-dot" style="background:<?php echo $h($colRel); ?>"></span><?php echo $nRel; ?></td>
                    <td class="num"><?php echo isset($cadenaDe[$predId]) ? (int)$cadenaDe[$predId] : '—'; ?></td>
                    <td><?php echo $h($nombreDe($r, 'pred')); ?></td>
                    <td><?php echo $h($nombreDe($r, 'suc')); ?></td>
                    <td><?php echo $h($reqTxt($r)); ?></td>
                    <td><?php echo !empty($r['retraso']) ? '+' . (int)$r['retraso'] . ' día(s)' : '—'; ?></td>
                    <td><?php echo !empty($r['nota']) ? $h($r['nota']) : '—'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<script type="text/php">
if (isset($pdf)) {
    $font = $fontMetrics->get_font("DejaVu Sans", "normal");
    $texto = <?php echo json_encode('Dependencias de materiales · ' . $proyecto->nombre, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> . " · Página {PAGE_NUM} de {PAGE_COUNT}";
    $ancho = $fontMetrics->get_text_width($texto, $font, 6.5);
    $pdf->page_text(($pdf->get_width() - $ancho) / 2, $pdf->get_height() - 11, $texto, $font, 6.5, [0.39, 0.45, 0.55]);
}
</script>
</body>
</html>
