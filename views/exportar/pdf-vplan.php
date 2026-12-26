<?php
// Variables: $paginas, $proyecto, $logoC, $logoE (cada página trae su lámina, sus bloques y su tamaño de hoja)
use Model\VplanTabla;
$marcarSub = $marcarSub ?? true;   // Centro de Exportación: ocultar la marca de subactividad
$fd = fn($f) => $f ? date('d/m/Y', strtotime($f)) : '';
$meses = ['', 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SEPTIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];
$fechaReferencia = $fechaReferencia ?? null;
$fechaBase = $fechaReferencia ?: date('Y-m-d');
$actualizado = $meses[(int)date('n', strtotime($fechaBase))] . ' | ' . date('d', strtotime($fechaBase)) . ' | ' . date('Y', strtotime($fechaBase));
// Colores de estado: la paleta del proyecto manda; si no existe, la simbología de cada hoja.
$paletaProyecto = \Classes\ColoresEstado::configuradoAvance($proyecto);
$ceProyecto = $paletaProyecto ? [
    'completo' => \Classes\ColoresEstado::colorAvance('completada', $proyecto),
    'proceso' => \Classes\ColoresEstado::colorAvance('en_proceso', $proyecto),
    'espera' => \Classes\ColoresEstado::colorAvance('no_iniciada', $proyecto),
    'restriccion' => \Classes\ColoresEstado::colorAvance('restriccion', $proyecto),
] : [];
$coloresEstado = [];
foreach ($paginas as $pi => $d) $coloresEstado[$pi] = $paletaProyecto ? $ceProyecto : $d['lamina']->coloresSimbologiaSchedule();
/**
 * Dompdf ignora <colgroup> (sus anchos se pierden): repite el reparto de columnas de `VplanDiseno::repartoColumnas()`
 * en la celda de la PRIMERA fila de datos de cada tabla adicional, así las columnas quedan como en la lámina de trabajo.
 */
$conAnchos = function (string $tabla, array $pct): string {
    if (!$pct || !preg_match('/<tr\b[^>]*>(?:(?!<\/tr>).)*<td/ s', $tabla, $m, PREG_OFFSET_CAPTURE)) return $tabla;
    $ini = (int)$m[0][1];
    $fin = strpos($tabla, '</tr>', $ini);
    if ($fin === false) return $tabla;
    $fila = substr($tabla, $ini, $fin - $ini);
    $k = 0;
    $nuevo = preg_replace_callback('/<td\b([^>]*)>/', function ($c) use (&$k, $pct) {
        if (!isset($pct[$k])) { $k++; return $c[0]; }
        $ancho = 'width:' . $pct[$k++] . '%';
        $attrs = (string)$c[1];
        if (preg_match('/\sstyle="([^"]*)"/', $attrs, $s)) $attrs = str_replace($s[0], ' style="' . rtrim($s[1], '; ') . ';' . $ancho . '"', $attrs);
        else $attrs .= ' style="' . $ancho . '"';
        return '<td' . $attrs . '>';
    }, $fila);
    if ($nuevo !== null) $fila = $nuevo;
    return substr($tabla, 0, $ini) . $fila . substr($tabla, (int)$fin);
};
?>
<!DOCTYPE html>
<html><head><meta charset="UTF-8">
<style>
    @page { margin: 0; }
    body { font-family: Helvetica, Arial, sans-serif; color: #000; margin: 0; }
    .hoja { position: relative; overflow: hidden; page-break-after: always; }
    .hoja.ultima { page-break-after: auto; }
    /* overflow:hidden = red de seguridad: aunque una tabla no quepa, se recorta en su bloque en vez de
       imprimirse encima del de abajo */
    .blk { position: absolute; overflow: hidden; }
    table { border-collapse: collapse; }
    /* Sin table-layout:fixed: Dompdf solo lee los anchos de la PRIMERA fila (aquí el título, con colspan)
       e ignora <colgroup>, así que repartía el ancho por igual y las tablas crecían fuera de su bloque. */
    .t { width: 100%; margin-bottom: 7pt; }
    .t th, .t td { border: 0.7pt solid #000; vertical-align: middle; overflow-wrap: anywhere; }
    .t tr.sub td { background: #f5f5f5; }
    .t td.nombre.sub { padding-left: 1.6em; }
    .t th { background: #5b82b4; color: #fff; text-align: center; font-weight: bold; }
    .c { text-align: center; }
    .tit { font-size: 1.25em; letter-spacing: 0.04em; }
    .punch th { background: #fff0c4; color: #000; } .sec th { background: #bfe3f7; color: #000; } .otro th { background: #d9d9d9; color: #000; }
    .t .subt td { background: #e2e8f0; font-weight: bold; }
    .verde { background: #059669; } .amarillo { background: #d97706; } .rojo { background: #dc2626; color: #fff; } .gris { background: #6b7280; color: #fff; }
    .rojotxt { color: #dc2626; }
    <?php foreach ($coloresEstado as $pi => $ce): foreach (['completo' => 'verde', 'proceso' => 'amarillo', 'espera' => 'gris', 'restriccion' => 'rojo'] as $k => $cl): if (empty($ce[$k])) continue; ?>
    .h<?php echo (int)$pi; ?> .<?php echo $cl; ?> { background: <?php echo s($ce[$k]); ?>; color: <?php echo s(\Classes\Vplan::tintaSobre($ce[$k])); ?>; }
    <?php endforeach; endforeach; ?>
    .leg { border: 0.8pt solid #000; background: #fff; } .leg td { border: none; padding: 0 4pt; white-space: nowrap; } .leg td.sw { border: 0.7pt solid #000; width: 22pt; } .leg td.leg-tit { text-decoration: underline; font-weight: bold; padding: 2pt 4pt; border-bottom: 0.8pt solid #000; }
</style></head><body>
<?php
$fd = fn($f) => $f ? date('d/m/Y', strtotime($f)) : '';
$MM = 72 / 25.4;   // mm -> pt
foreach ($paginas as $pi => $d):
    $l = $d['lamina'];
    $ce = $coloresEstado[$pi] ?? [];
    $K = \Classes\VplanDiseno::factor($l);
    $W = $l->ancho_mm * $MM; $H = $l->alto_mm * $MM;
    $nRec = (int)$d['nRec'];
    $alin = ['izquierda' => 'left', 'centro' => 'center', 'derecha' => 'right'];
    // Imagen ajustada al bloque sin deformarla; $ax/$ay = 0 pega a la izquierda/arriba, 0.5 centra, 1 a la derecha/abajo
    $ajustar = function (?string $archivo, string $src, float $bw, float $bh, float $ax, float $ay, string $extra = ''): string {
        $ruta = $archivo ? \Classes\Imagenes::CARPETA_VPLAN . '/' . basename($archivo) : null;
        $dim = $ruta && is_file($ruta) ? @getimagesize($ruta) : false;
        if (!$dim || !$dim[0] || !$dim[1]) return '';
        $k = min($bw / $dim[0], $bh / $dim[1]);
        $w = $dim[0] * $k; $h = $dim[1] * $k;
        return '<img src="' . $src . '" style="position:absolute;left:' . round(($bw - $w) * $ax, 2) . 'pt;top:' . round(($bh - $h) * $ay, 2) . 'pt;width:' . round($w, 2) . 'pt;height:' . round($h, 2) . 'pt;' . $extra . '">';
    };
?>
<div class="hoja h<?php echo (int)$pi; ?> <?php echo $pi === count($paginas) - 1 ? 'ultima' : ''; ?>" style="width:<?php echo floor($W); ?>pt;height:<?php echo floor($H) - 2; ?>pt">
<?php foreach ($d['bloques'] as $bi => $b):
    $cfg = $b->config();
    if (!empty($cfg['oculto'])) continue;
    $bw = (float)$b->w / 100 * $W; $bh = (float)$b->h / 100 * $H;
    $caja = 'left:' . round((float)$b->x / 100 * $W, 2) . 'pt;top:' . round((float)$b->y / 100 * $H, 2) . 'pt;width:' . round($bw, 2) . 'pt;height:' . round($bh, 2) . 'pt;';
    switch ($b->tipo):
        case 'titulo': case 'supervisor': case 'fecha': case 'texto':
            $texto = \Classes\Vplan::textoDeBloque($b, $l, $proyecto, $fechaReferencia);
            if ($b->tipo === 'fecha' && corte_exportacion_visible()) $texto .= etiqueta_corte_exportacion();
            $propio = trim((string)($cfg['texto'] ?? '')) !== '';
            $def = ['titulo' => 20, 'supervisor' => 7.5, 'fecha' => 7.5, 'texto' => 10][$b->tipo];
            $al = $cfg['alinear'] ?? ['titulo' => 'centro', 'supervisor' => 'izquierda', 'fecha' => 'derecha', 'texto' => 'izquierda'][$b->tipo];
            $pie = in_array($b->tipo, ['supervisor', 'fecha'], true);
            $fs = (!empty($cfg['tamano']) ? (float)$cfg['tamano'] : $def) * $K;
            $color = !empty($cfg['color']) ? $cfg['color'] : ($pie ? '#dc2626' : '#000');
            ?>
            <div class="blk" style="<?php echo $caja; ?>"><table style="width:<?php echo round($bw, 2); ?>pt;height:<?php echo round($bh, 2); ?>pt"><tr><td style="vertical-align:middle;text-align:<?php echo $alin[$al]; ?>;font-size:<?php echo round($fs, 2); ?>pt;line-height:1.1;color:<?php echo s($color); ?>;<?php echo ($b->tipo === 'titulo' || !empty($cfg['negrita'])) ? 'font-weight:bold;' : ''; ?>">
                <?php foreach (explode("\n", $texto) as $i => $ln): ?><div<?php echo ($b->tipo === 'titulo' && !$propio && $i === 1) ? ' style="font-size:' . round($fs * 1.1, 2) . 'pt"' : ''; ?>><?php echo s($ln); ?></div><?php endforeach; ?>
            </td></tr></table></div>
            <?php break;
        case 'logo':
            $es = ($cfg['cual'] ?? '') === 'empresa';
            $al = $cfg['alinear'] ?? ($es ? 'derecha' : 'izquierda');
            $src = $es ? $logoE : $logoC;
            $arch = $es ? $proyecto->logoEmpresa() : $proyecto->contratista_logo;
            if ($src && $arch):
                $ruta = __DIR__ . '/../../public/build/img/logos/' . basename($arch);
                $dim = is_file($ruta) ? @getimagesize($ruta) : false;
                if ($dim && $dim[0] && $dim[1]): $kk = min($bw / $dim[0], $bh / $dim[1]); $w = $dim[0] * $kk; $h = $dim[1] * $kk; ?>
                    <div class="blk" style="<?php echo $caja; ?>"><img src="<?php echo $src; ?>" style="position:absolute;left:<?php echo round(($bw - $w) * ['izquierda' => 0, 'centro' => 0.5, 'derecha' => 1][$al], 2); ?>pt;top:<?php echo round(($bh - $h) / 2, 2); ?>pt;width:<?php echo round($w, 2); ?>pt;height:<?php echo round($h, 2); ?>pt"></div>
                <?php endif;
            endif;
            break;
        case 'plano': ?>
            <div class="blk" style="<?php echo $caja; ?>">
                <?php
                $planoId = (int)($cfg['plano_id'] ?? 0);
                $lz = $planoId ? ($d['planos'][$planoId] ?? null) : $l;
                $archivoPlano = $lz ? ($lz->marcas_png ?: $lz->plano) : null;
                echo $ajustar($archivoPlano, (string)($planoId ? ($d['planosImg'][$planoId] ?? '') : $d['plano']), $bw, $bh, 0.5, 0.5, 'border:0.8pt solid #444;');
                // Rombos de restricción vinculados: capa dinámica sobre el plano (no horneados en marcas_png)
                $mv = $planoId ? ($d['marcasPlanos'][$planoId] ?? []) : ($d['marcasDinamicas'] ?? []);
                $mvW = (float)($mv['w'] ?? 0); $mvH = (float)($mv['h'] ?? 0); $mvMarks = $mv['marcas'] ?? [];
                $rutaPlanPdf = $archivoPlano ? \Classes\Imagenes::CARPETA_VPLAN . '/' . basename((string)$archivoPlano) : null;
                $dimPlanPdf = $rutaPlanPdf && is_file($rutaPlanPdf) ? @getimagesize($rutaPlanPdf) : false;
                $mvVivos = $mv['vivos'] ?? [];
                $mvEtq = $mv['etiquetas'] ?? [];
                if (($mvMarks || $mvVivos || $mvEtq) && $mvW > 0 && $mvH > 0 && $dimPlanPdf && $dimPlanPdf[0] > 0 && $dimPlanPdf[1] > 0) {
                    $kPdf = min($bw / $dimPlanPdf[0], $bh / $dimPlanPdf[1]);
                    $iwPdf = $dimPlanPdf[0] * $kPdf; $ihPdf = $dimPlanPdf[1] * $kPdf;
                    $oxPdf = ($bw - $iwPdf) * 0.5; $oyPdf = ($bh - $ihPdf) * 0.5;
                    foreach ($mvMarks as $m) {
                        $wpt = 2 * (float)$m['size'] / $mvW * $iwPdf;
                        $hpt = 2 * (float)$m['size'] / $mvH * $ihPdf;
                        $left = $oxPdf + (float)$m['x'] / $mvW * $iwPdf - $wpt / 2;
                        $top = $oyPdf + (float)$m['y'] / $mvH * $ihPdf - $hpt / 2;
                        echo '<img src="' . \Classes\Exportadores\VplanPdfExporter::rombo((int)$m['n'], (string)$m['fill']) . '" style="position:absolute;left:' . round($left, 2) . 'pt;top:' . round($top, 2) . 'pt;width:' . round($wpt, 2) . 'pt;height:' . round($hpt, 2) . 'pt">';
                    }
                    // Número de material (M-01…) sobre las marcas de la tabla de instalación
                    foreach ($mvEtq as $e) {
                        $u = $iwPdf / $mvW;
                        $an = \Classes\MaterialesMedidas::anchoRotulo($e) * $u; $al = $e['fs'] * 1.5 * $u;
                        echo '<div style="position:absolute;left:' . round($oxPdf + $e['x'] * $u - $an / 2, 2) . 'pt;top:' . round($oyPdf + $e['y'] / $mvH * $ihPdf - $al / 2, 2) . 'pt;width:' . round($an, 2) . 'pt;height:' . round($al, 2) . 'pt;line-height:' . round($al, 2)
                            . 'pt;text-align:center;font-weight:bold;font-size:' . round($e['fs'] * $u, 2) . 'pt;color:#111827;background:#fff;border:' . round(max(0.4, $e['fs'] * 0.13 * $u), 2) . 'pt solid ' . s($e['color']) . '">' . s($e['texto']) . '</div>';
                    }
                    // Marcadores vivos (punch, RFI, actividad, restricción) con el estado del día en que se exporta
                    foreach ($mvVivos as $v) {
                        $lado = 2 * \Classes\Exportadores\VplanPdfExporter::VIVO_RADIO * (float)$v['size'] / $mvW * $iwPdf;
                        echo '<img src="' . \Classes\Exportadores\VplanPdfExporter::vivo($v) . '" style="position:absolute;left:' . round($oxPdf + (float)$v['x'] / $mvW * $iwPdf - $lado / 2, 2) . 'pt;top:' . round($oyPdf + (float)$v['y'] / $mvH * $ihPdf - $lado / 2, 2) . 'pt;width:' . round($lado, 2) . 'pt;height:' . round($lado, 2) . 'pt">';
                    }
                }
                ?>
            </div>
            <?php break;
        case 'simbologia': ?>
            <div class="blk" style="<?php echo $caja; ?>"><?php echo $ajustar($l->simbologia, (string)$d['simb'], $bw, $bh, 0, 1); ?></div>
            <?php break;
        case 'imagen':
            $arch = (string)($cfg['archivo'] ?? '');
            $src = $arch !== '' ? \Classes\Imagenes::vplanBase64($arch, 1000) : null;
            $al = ['izquierda' => 0, 'centro' => 0.5, 'derecha' => 1][$cfg['alinear'] ?? 'centro'] ?? 0.5;
            if ($src): ?><div class="blk" style="<?php echo $caja; ?>"><?php echo $ajustar($arch, $src, $bw, $bh, $al, 0.5); ?></div><?php endif;
            break;
        case 'cajetin':
            $cj = \Classes\Vplan::cajetinDeBloque($b, $l, $proyecto);
            $fs = (!empty($cfg['tamano']) ? (float)$cfg['tamano'] : 7) * $K; ?>
            <div class="blk" style="<?php echo $caja; ?>font-size:<?php echo round($fs, 2); ?>pt"><table class="t" style="width:<?php echo round($bw, 2); ?>pt">
                <?php if ($cj['banda']): ?>
                <tr><?php foreach ($cj['filas'] as $f): ?><th><?php echo s($f[0]); ?></th><?php endforeach; ?></tr>
                <tr><?php foreach ($cj['filas'] as $f): ?><td class="c"><?php echo s($f[1]); ?></td><?php endforeach; ?></tr>
                <?php else: foreach ($cj['filas'] as $f): ?>
                <tr><th style="width:38%;text-align:left"><?php echo s($f[0]); ?></th><td><?php echo s($f[1]); ?></td></tr>
                <?php endforeach; endif; ?>
            </table></div>
            <?php break;
        case 'estampa':
            $est = \Model\Estampa::disponible() ? \Model\Estampa::find((int)($cfg['estampa_id'] ?? 0)) : null;
            if ($est && (int)$est->proyecto_id === (int)$proyecto->id): ?>
                <div class="blk" style="<?php echo $caja; ?>"><?php echo \Classes\Estampas::renderGuardada($est, $proyecto, $l, \Classes\Vplan::opcionesEstampa($cfg, $fechaReferencia), 'pt', $K); ?></div>
            <?php endif;
            break;
        case 'qr':
            if (!\Classes\VplanQr::disponible()) break;
            $qrTxt = \Classes\VplanQr::texto($b, $l);
            $mm = $W / (float)$l->ancho_mm;
            $qrM = \Classes\VplanQr::medidas($bw / $mm, $bh / $mm, $qrTxt);
            $lado = $qrM['lado'] * $mm; $fs = $qrM['letra'] * $mm; $arriba = ($bh - $lado - ($qrTxt === '' ? 0 : $fs * 1.35)) / 2; ?>
            <div class="blk" style="<?php echo $caja; ?>background:#fff"><img src="<?php echo \Classes\VplanQr::png(\Classes\VplanQr::url($l)); ?>" style="position:absolute;left:<?php echo round(($bw - $lado) / 2, 2); ?>pt;top:<?php echo round($arriba, 2); ?>pt;width:<?php echo round($lado, 2); ?>pt;height:<?php echo round($lado, 2); ?>pt" alt=""><?php if ($qrTxt !== ''): ?><div style="position:absolute;left:0;top:<?php echo round($arriba + $lado, 2); ?>pt;width:<?php echo round($bw, 2); ?>pt;text-align:center;white-space:nowrap;line-height:1.2;font-size:<?php echo round($fs, 2); ?>pt;color:#000"><?php echo s($qrTxt); ?></div><?php endif; ?></div>
            <?php break;
        case 'schedule':
            // Con paleta de proyecto se usa la leyenda estándar (colores del proyecto); la imagen de la simbología es la biblioteca.
            if (!$paletaProyecto && !empty($d['simb_schedule'])): ?>
                <div class="blk" style="<?php echo $caja; ?>"><?php echo $ajustar($l->imagenSimbologiaSchedule(), $d['simb_schedule'], $bw, $bh, 1, 1); ?></div>
            <?php else: $fs = 7 * $K; ?>
                <div class="blk" style="<?php echo $caja; ?>"><table style="width:<?php echo round($bw, 2); ?>pt;height:<?php echo round($bh, 2); ?>pt"><tr><td class="text-right" style="vertical-align:bottom; padding:0"><table class="leg" align="right" style="font-size:<?php echo round($fs, 2); ?>pt;width:<?php echo round(5.6 / 2.54 * 72 * $K, 1); ?>pt">
                    <tr><td colspan="2" class="leg-tit">SYMBOLOGY FOR SCHEDULE</td></tr>
                    <tr><td class="sw verde"></td><td>COMPLETE</td></tr>
                    <tr><td class="sw amarillo"></td><td>IN PROGRESS</td></tr>
                    <tr><td class="sw rojo"></td><td>ON HOLD</td></tr>
                    <tr><td class="sw c"><img src="<?php echo \Classes\Exportadores\VplanPdfExporter::rombo(0, $ce['restriccion'] ?? null); ?>" style="width:<?php echo round(9 * $K, 1); ?>pt"></td><td>CONSTRAIN</td></tr>
                </table></td></tr></table></div>
            <?php endif;
            break;
        case 'tareas':
        case 'tabla':
            if ($b->tipo === 'tareas') {
                $td = $d['porBloque'][spl_object_id($b)] ?? null;
                if (!$td) break;
                $nRec = (int)($td['nRec'] ?? 0);   // cada tabla puede llevar los suyos
                $idx = \Classes\VplanDiseno::escalaTareas($l, $b, $td, $nRec);
            } else {
                $bt = $d['tablasPorId'][(int)($cfg['tabla_id'] ?? 0)] ?? null;
                if (!$bt) break;
                [$fz, $pz] = \Classes\VplanDiseno::medidasTabla($l, $b, $bt, (int)($d['extra'] ?? 0));
            }
            if ($b->tipo === 'tareas') {
                $idx = min(count(\Classes\VplanDiseno::ESCALAS) - 1, $idx + (int)($d['extra'] ?? 0));
                [, $fz, $pz] = \Classes\VplanDiseno::ESCALAS[$idx];
            }
            $fs = round($fz * $K, 2); $pv = round($pz * $K, 2); $ph = round($pz * $K * 1.8 + 0.5, 2);
            ?>
            <style>.bk<?php echo $pi . '_' . $bi; ?> .t th, .bk<?php echo $pi . '_' . $bi; ?> .t td { padding: <?php echo $pv; ?>pt <?php echo $ph; ?>pt; }<?php if ($b->tipo === 'tareas'): ?> .bk<?php echo $pi . '_' . $bi; ?> th { background: <?php echo s($td['color'][0]); ?>; color: <?php echo s($td['color'][1]); ?>; }<?php endif; ?></style>
            <div class="blk bk<?php echo $pi . '_' . $bi; ?>" style="<?php echo $caja; ?>font-size:<?php echo $fs; ?>pt">
            <?php if ($b->tipo === 'tareas'): ?>
                <?php
                $orden = \Classes\VplanDiseno::ordenTareas($b->config());
                $ctx = array_column(\Classes\VplanDiseno::columnasTexto($b->config()), 'titulo', 'id');
                $cols = 0; foreach ($orden as $o) $cols += $o === 'rec' ? 2 * $nRec : 1;
                $rs = $nRec ? 2 : 1;
                $cw = \Classes\VplanDiseno::columnasTareas(\Classes\VplanDiseno::anchoRefCm($b), $nRec, $fz, $pz, $orden); $ci = 0;
                $fijas = ['seq' => '# SEQ', 'tarea' => 'TASK', 'inicio' => 'START', 'fin' => 'FINISH', 'pct' => '%', 'restr' => 'CONSTRAINS'];
                $prg = \Classes\ProgramaColumnas::contextoVplan($proyecto);
                ?>
                <table class="t">
                    <tr><th colspan="<?php echo $cols; ?>" class="tit"><?php echo s($td['titulo']); ?></th></tr>
                    <tr><?php foreach ($orden as $o):
                        if ($o === 'rec') { for ($r = 1; $r <= $nRec; $r++): $ci += 2; ?><th colspan="2"><?php echo \Classes\Vplan::etiquetaRecovery($r); ?></th><?php endfor; continue; } ?>
                        <th rowspan="<?php echo $rs; ?>" style="width:<?php echo $cw[$ci++]; ?>%"><?php echo s($fijas[$o] ?? ($prg['titulos'][$o] ?? ($ctx[substr($o, 2)] ?? ''))); ?></th>
                    <?php endforeach; ?></tr>
                    <?php if ($nRec): ?><tr><?php for ($r = 1; $r <= $nRec; $r++): ?><th>START</th><th>FINISH</th><?php endfor; ?></tr><?php endif; ?>
                    <?php foreach ($td['grupos'] as $g): ?>
                        <?php if ($td['subtitulos']): ?><tr class="subt"><td colspan="<?php echo $cols; ?>"><?php echo s(mb_strtoupper($g['partida']->nombre)); ?></td></tr><?php endif; ?>
                        <?php foreach ($g['tareas'] as $t): $a = $t['actividad']; $esSub = ($t['tipo'] ?? 'actividad') === 'subactividad'; $pg = (int)$a->progreso; ?>
                        <tr class="<?php echo $esSub ? 'sub' : ''; ?>">
                            <?php foreach ($orden as $o):
                                switch ($o):
                                    case 'seq': ?><td class="c"><?php echo s($t['seq']); ?></td><?php break;
                                    case 'tarea': ?><td class="nombre<?php echo $esSub ? ' sub' : ''; ?>"><?php echo marca_subactividad($esSub && $marcarSub); ?><?php echo s($a->nombre); ?></td><?php break;
                                    case 'inicio': ?><td class="c"><?php echo s($fd($a->fecha_inicio)); ?></td><?php break;
                                    case 'fin': ?><td class="c"><?php echo s($fd($a->fecha_fin)); ?></td><?php break;
                                    case 'rec': foreach ($t['rec'] as $r => $rc): ?><td class="c<?php echo $r > 0 ? ' rojotxt' : ''; ?>"><?php echo s($fd($rc['inicio'])); ?></td><td class="c<?php echo $r > 0 ? ' rojotxt' : ''; ?>"><?php echo s($fd($rc['fin'])); ?></td><?php endforeach; break;
                                    case 'pct': ?><td class="c <?php echo $pg >= 100 ? 'verde' : ($pg > 0 ? 'amarillo' : ''); ?>"><?php echo $pg; ?>%</td><?php break;
                                    case 'restr': ?><td class="c"><?php if ($t['restricciones']): foreach ($t['restricciones'] as $n): ?><img src="<?php echo \Classes\Exportadores\VplanPdfExporter::rombo((int)$n, $ce['restriccion'] ?? null); ?>" style="width:<?php echo round($fz * 1.45 * $K, 1); ?>pt"> <?php endforeach; elseif ($t['estado'] === 'completo'): ?>COMPLETE<?php endif; ?></td><?php break;
                                    case 'responsable': case 'libre_texto': case 'libre_numero': case 'rec_inicio': case 'rec_fin': case 'libre_fecha': case 'predecesora': case 'sucesora': case 'indicador': case 'lb_inicio': case 'lb_fin': case 'variacion': case 'critica': case 'holgura':
                                        $vp = \Classes\ProgramaColumnas::valorVplan($o, $a, $prg); ?>
                                        <td<?php echo in_array($o, ['responsable', 'libre_texto'], true) ? '' : ' class="c' . (!empty($vp['mal']) ? ' rojotxt' : '') . '"'; ?>><?php if ($o === 'indicador'): if ($vp['color']): ?><span style="display:inline-block;width:<?php echo round($fz * 1.1, 2); ?>pt;height:<?php echo round($fz * 1.1, 2); ?>pt;border-radius:50%;background:<?php echo s($vp['color']); ?>;border:0.7pt solid rgba(0,0,0,.25);vertical-align:middle"></span><?php endif; else: echo s($vp['texto']); endif; ?></td><?php break;
                                    default: ?><td><?php echo s($t['textos'][substr($o, 2)] ?? ''); ?></td><?php
                                endswitch;
                            endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                    <?php if (!$td['grupos'] && !empty($td['filtro'])): ?><tr><td colspan="<?php echo $cols; ?>" class="c">Ninguna tarea cumple el filtro de esta tabla.</td></tr><?php endif; ?>
                </table>
            <?php else: $b2 = $bt; $tb = $b2['tabla']; $campos = $b2['campos'];
                // El mismo reparto de columnas que la vista (y que el estimador): la lámina y el PDF se ven igual
                [$pctCol] = \Classes\VplanDiseno::repartoColumnas($tb->tipo, $b2['filas'], $campos, \Classes\VplanDiseno::anchoRefCm($b), $fz, $pz, 0, $tb->metaColumnas());
                $colgroup = '<colgroup>' . implode('', array_map(fn($w) => '<col style="width:' . $w . '%">', $pctCol)) . '</colgroup>';
                ob_start();   // Dompdf ignora <colgroup>: abajo se repiten los anchos en la primera fila de datos
            ?>
                <?php if ($tb->tipo === 'punch'): ?>
                    <table class="t punch">
                        <?php echo $colgroup; ?>
                        <tr><th rowspan="2" colspan="2" class="tit"><?php echo s($tb->titulo); ?></th><th colspan="2">DATE</th><th rowspan="2">%</th></tr>
                        <tr><th>START</th><th>FINISH</th></tr>
                        <?php foreach ($b2['filas'] as $f): $p = $f['pct'] ?? ''; ?>
                            <tr><td class="c"><?php echo (int)$f['n']; ?></td><td><?php echo s($f['descripcion'] ?? ''); ?></td><td class="c"><?php echo s($fd($f['inicio'] ?? '')); ?></td><td class="c"><?php echo s($fd($f['fin'] ?? '')); ?></td>
                                <td class="c <?php echo $p !== '' && (int)$p >= 100 ? 'verde' : ($p !== '' && (int)$p > 0 ? 'amarillo' : ''); ?>"><?php echo $p === '' ? '' : (int)$p . '%'; ?></td></tr>
                        <?php endforeach; ?>
                    </table>
                <?php elseif ($tb->tipo === 'restricciones'): ?>
                    <table class="t">
                        <?php echo $colgroup; ?>
                        <tr><th colspan="2" class="tit"><?php echo s($tb->titulo); ?></th></tr>
                        <?php foreach ($b2['filas'] as $f): ?>
                            <tr><td class="c"><img src="<?php echo \Classes\Exportadores\VplanPdfExporter::rombo((int)$f['n'], $ce['restriccion'] ?? null); ?>" style="width:<?php echo round($fz * 1.55 * $K, 1); ?>pt"></td><td><?php echo s($f['descripcion'] ?? ''); ?></td></tr>
                        <?php endforeach; ?>
                    </table>
                <?php elseif ($tb->tipo === 'secundarias'): ?>
                    <table class="t sec">
                        <?php echo $colgroup; ?>
                        <tr><th colspan="3" class="tit"><?php echo s($tb->titulo); ?></th></tr>
                        <tr><th>ELEMENTO</th><th>FECHA</th><th>FECHA (RECOVERY)</th></tr>
                        <?php foreach ($b2['filas'] as $f): $est = $f['estado'] ?? 'proceso'; $cl = ['completo' => 'verde', 'proceso' => 'amarillo', 'espera' => 'gris'][$est] ?? ''; ?>
                            <tr class="<?php echo $cl; ?>"><td class="<?php echo $cl; ?>"><?php echo s($f['elemento'] ?? ''); ?></td><td class="c <?php echo $cl; ?>"><?php echo s($f['fecha'] ?? ''); ?></td><td class="c <?php echo $cl; ?>"><?php echo s($f['recovery'] ?? ''); ?></td></tr>
                        <?php endforeach; ?>
                    </table>
                <?php else: ?>
                    <?php $metaPdf = $tb->metaColumnas(); ?>
                    <table class="t otro">
                        <?php echo $colgroup; ?>
                        <tr><th colspan="<?php echo count($campos) + 1; ?>" class="tit"><?php echo s($tb->titulo); ?></th></tr>
                        <?php $estEncPdf = $tb->estiloEncabezados(); ?>
                        <tr><th>N.</th><?php foreach ($campos as $k => [$etq]): ?><th<?php echo !empty($estEncPdf[$k]) ? ' style="' . s($estEncPdf[$k]) . '"' : ''; ?>><?php echo s($etq); ?></th><?php endforeach; ?></tr>
                        <?php foreach ($b2['filas'] as $f): ?>
                            <tr><td class="c"><?php echo s((string)$f['n']); ?></td><?php foreach ($campos as $k => $c): ?><td<?php echo ($metaPdf[$k]['t'] ?? '') === 'foto' ? ' class="c"' : ''; ?><?php echo !empty($f['s' . substr($k, 1)]) ? ' style="' . s($f['s' . substr($k, 1)]) . '"' : ''; ?>><?php
                                if (($metaPdf[$k]['t'] ?? '') === 'foto') { $mini = ($f['v' . substr($k, 1)] ?? '') !== '' ? \Classes\PunchVista::miniatura($f['v' . substr($k, 1)]) : null; echo $mini ? '<img src="' . $mini . '" style="height:' . round($fz * 3.4 * $K, 1) . 'pt">' : ''; }
                                else echo s($f[$k] ?? ''); ?></td><?php endforeach; ?></tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
                <?php echo $conAnchos(ob_get_clean(), $pctCol); ?>
            <?php endif; ?>
            </div>
            <?php break;
    endswitch;
endforeach; ?>
</div>
<?php endforeach; ?>
</body></html>
