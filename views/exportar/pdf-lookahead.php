<?php
// Variables: $proyecto, $semanas, $tipos, $filas, $lunes, $logoBase64, $config, $partes, $cpValores
$marcarSub = $marcarSub ?? true;   // Centro de Exportación: ocultar la marca de subactividad
$partes = $partes ?? \Classes\ListaDiseno::lookaheadPartes((int)$proyecto->id);
$cpValores = $cpValores ?? [];
$bloques = [];
foreach ($partes['bloques'] as $b) {
    if ($b['tipo'] === 'limitaciones' && empty($tipos)) continue;
    $bloques[] = $b;
}
$compCol = $partes['comp'] ?? null;
$ptaCol = $partes['pta'] ?? null;
$verComp = $compCol !== null;
$verPta = $ptaCol !== null;
$compLabel = $verComp ? $compCol['n'] : '';
$ptaLabel = $verPta ? (!empty($ptaCol['propio']) ? $ptaCol['n'] : $config->pta()) : '';
$nLim = 0;
foreach ($bloques as $b) if ($b['tipo'] === 'limitaciones') $nLim = count($tipos);
$nDias = count($semanas) * 7;
$gridSpan = $nDias + ($verComp ? 1 : 0) + ($verPta ? 1 : 0);
$colorX = [
    'completada' => \Classes\ColoresEstado::colorAvance('completada', $proyecto),
    'en_proceso' => \Classes\ColoresEstado::colorAvance('en_proceso', $proyecto),
    'no_iniciada' => \Classes\ColoresEstado::colorAvance('no_iniciada', $proyecto),
    'restriccion' => \Classes\ColoresEstado::colorAvance('restriccion', $proyecto),
];
$colorXInk = array_map(fn(string $c): string => \Classes\Color::ink($c, '#ffffff'), $colorX);
// Anchos proporcionales de todas las columnas para que quepan en tabloide horizontal (1180 pt)
$anchuras = [];
foreach ($bloques as $b) {
    if ($b['tipo'] === 'columna') {
        $k = $b['col']['k'];
        $anchuras[] = $k === 'id' ? 32 : ($k === 'actividad' ? 250 : 62);
    } elseif ($b['tipo'] === 'limitaciones') {
        for ($i = 0; $i < $nLim; $i++) $anchuras[] = 18;
    } else {
        for ($i = 0; $i < $nDias; $i++) {
            $anchuras[] = 15;
            if ($i === 6) {
                if ($verComp) $anchuras[] = 24;
                if ($verPta) $anchuras[] = 17;
            }
        }
    }
}
$sumaAnchos = array_sum($anchuras) ?: 1;
$factorAncho = 1180.0 / $sumaAnchos;
$nColumnas = count($anchuras);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 22px 20px 26px 20px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 6.5pt; color: #111; }
    .info-cab { display: table; width: 100%; border: 0.5pt solid #444; background: #ddd; padding: 3pt 5pt; margin-bottom: 4pt; font-size: 7.5pt; }
    .info-cab img { max-height: 24pt; max-width: 70pt; margin-right: 6pt; }
    .info-cab .txt { display: inline-block; vertical-align: middle; }
    table { width: 100%; border-collapse: collapse; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    th, td { border: 0.5pt solid #444; padding: 1.5pt 1pt; text-align: center; overflow: hidden; word-wrap: break-word; }
    .esp th { padding: 0; border: 0; height: 0; line-height: 0; font-size: 0; }
    .banner { background: #0a2a6b; color: #fff; font-size: 11pt; font-weight: bold; padding: 5pt; }
    .sem { background: #0b6fc0; color: #fff; font-size: 6pt; }
    .sem-act { background: #0a8fb0; }
    .mes { background: #fff; font-size: 5.5pt; }
    .dia { background: #ddd; font-size: 5.5pt; }
    .inh { background: #cfcfcf; }
    .cab { background: #ddd; font-weight: bold; }
    .tipo { background: #0b6fc0; padding: 0; }
    .partida td { background: #cfcfcf; font-weight: bold; text-align: left; text-transform: uppercase; }
    .id { font-size: 6pt; }
    .nom { text-align: left; }
    .nom.sub { padding-left: 18px; color: #555; }
    .cp { text-align: left; font-size: 6pt; }
    tr.sub td { background: #fafafa; }
    /* La fila hija no debe borrar el gris de sábado/domingo inhábiles */
    tr.sub td.inh { background: #cfcfcf; }
    .x { font-weight: bold; font-size: 7pt; }
    .ok { color: #16a34a; font-weight: bold; }
    .no { color: #dc2626; font-weight: bold; }
    .c100 { background: <?php echo $colorX['completada']; ?>; color: <?php echo \Classes\Color::tinta($colorX['completada']); ?>; font-weight: bold; }
    .cpar { background: <?php echo $colorX['en_proceso']; ?>; color: <?php echo \Classes\Color::tinta($colorX['en_proceso']); ?>; font-weight: bold; }
    .atr { color: <?php echo $colorXInk['restriccion']; ?>; }
    .foot { margin-top: 6pt; font-size: 6pt; color: #555; }
</style>
</head>
<body>
<?php $encEst = $config->encabezado();
if ($encEst): [$Wu, $Hu] = \Classes\Estampas::dimensiones($encEst->config()); $Kenc = 1184.0 / $Wu;
$optsEnc = ['lamina_n' => 1, 'lamina_total' => 1];
if (!empty($fechaReferencia)) $optsEnc += ['corte' => $fechaReferencia, 'fecha' => $fechaReferencia]; ?>
<div style="position:relative;width:1184pt;height:<?php echo round($Hu * $Kenc, 2); ?>pt;margin-bottom:4pt"><?php echo \Classes\Estampas::renderGuardada($encEst, $proyecto, null, $optsEnc, 'pt', $Kenc); ?></div>
<?php if (corte_exportacion_visible()): ?><div style="text-align:right;font-size:6pt;color:#555;margin-bottom:3pt">Corte: <?php echo s(date('d/m/Y', strtotime($fechaReferencia))); ?></div><?php endif; ?>
<?php else: ?>
<div class="info-cab">
    <?php if ($logoContratista): ?><img src="<?php echo $logoContratista; ?>" alt=""><?php endif; ?>
    <?php if ($logoBase64): ?><img src="<?php echo $logoBase64; ?>" alt=""><?php endif; ?>
    <span class="txt"><strong><?php echo s($proyecto->nombre); ?></strong><br>
    <strong>Inicio:</strong> <?php echo date('d/m/Y', strtotime($proyecto->fecha_inicio)); ?> &nbsp; <strong>Fin:</strong> <?php echo date('d/m/Y', strtotime($proyecto->fecha_fin)); ?><br>
    <strong>Generado:</strong> <?php echo date('d/m/Y H:i'); ?><?php echo s(etiqueta_corte_exportacion()); ?></span>
</div>
<?php endif; ?>
<table>
    <colgroup>
        <?php foreach ($anchuras as $w): ?><col style="width:<?php echo round($w * $factorAncho, 2); ?>pt"><?php endforeach; ?>
    </colgroup>
    <thead>
        <tr class="esp">
            <?php foreach ($anchuras as $w): $ww = round($w * $factorAncho, 2); ?><th width="<?php echo (int)round($ww); ?>" style="width:<?php echo $ww; ?>pt"></th><?php endforeach; ?>
        </tr>
        <tr>
            <?php foreach ($bloques as $b):
                if ($b['tipo'] === 'columna'): ?>
                    <th rowspan="4" class="cab"<?php echo !empty($b['col']['campo']) ? \Classes\CamposPersonalizados::estiloTitulo($b['col']['campo']) : ''; ?>><?php echo s($b['col']['n']); ?></th>
                <?php elseif ($b['tipo'] === 'limitaciones'): ?>
                    <th colspan="<?php echo $nLim; ?>" rowspan="2" class="banner"><?php echo s($b['col']['n']); ?></th>
                <?php else: ?>
                    <th colspan="<?php echo $gridSpan; ?>" class="banner"><?php echo s($config->tituloBanner($proyecto)); ?></th>
                <?php endif;
            endforeach; ?>
        </tr>
        <tr>
            <?php foreach ($bloques as $b) { if ($b['tipo'] !== 'rejilla') continue;
                foreach ($semanas as $i => $sem): ?>
                    <th colspan="7" class="sem <?php echo $i === 0 ? 'sem-act' : ''; ?>"><?php echo s($sem['etiqueta']); ?> · S<?php echo s($sem['iso']); ?></th>
                    <?php if ($i === 0): ?>
                        <?php if ($verComp): ?><th rowspan="3" class="cab"><?php echo s($compLabel); ?></th><?php endif; ?>
                        <?php if ($verPta): ?><th rowspan="3" class="cab"><?php echo s($ptaLabel); ?></th><?php endif; ?>
                    <?php endif; ?>
                <?php endforeach;
            } ?>
        </tr>
        <tr>
            <?php foreach ($bloques as $b):
                if ($b['tipo'] === 'limitaciones'):
                    foreach ($tipos as $t): ?>
                        <th rowspan="2" class="tipo"><img src="<?php echo $tiposImg[$t->id]['src']; ?>" style="width:<?php echo round($tiposImg[$t->id]['ancho'], 1); ?>pt; height:<?php echo round($tiposImg[$t->id]['alto'], 1); ?>pt;"></th>
                    <?php endforeach;
                elseif ($b['tipo'] === 'rejilla'):
                    foreach ($semanas as $sem): ?>
                        <th colspan="7" class="mes"><?php echo s($sem['mes']); ?></th>
                    <?php endforeach;
                endif;
            endforeach; ?>
        </tr>
        <tr>
            <?php foreach ($bloques as $b) { if ($b['tipo'] !== 'rejilla') continue;
                foreach ($semanas as $sem): foreach ($sem['dias'] as $d): ?>
                    <th class="dia <?php echo !$d['habil'] ? 'inh' : ''; ?>"><?php echo s($d['numero']); ?><br><?php echo s($d['letra']); ?></th>
                <?php endforeach; endforeach;
            } ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($filas as $bloque): $partida = $bloque['partida']; ?>
            <tr class="partida">
                <?php foreach ($bloques as $b):
                    if ($b['tipo'] === 'columna'):
                        $k = $b['col']['k'];
                        if ($k === 'id'): ?>
                            <td class="id"><?php echo s($partida->codigo); ?></td>
                        <?php elseif ($k === 'actividad'): ?>
                            <td class="nom"><?php echo s($partida->nombre); ?></td>
                        <?php else: ?>
                            <td>&nbsp;</td>
                        <?php endif;
                    elseif ($b['tipo'] === 'limitaciones'): ?>
                        <td colspan="<?php echo $nLim; ?>">&nbsp;</td>
                    <?php else: ?>
                        <td colspan="<?php echo $gridSpan; ?>">&nbsp;</td>
                    <?php endif;
                endforeach; ?>
            </tr>
            <?php foreach ($bloque['actividades'] as $f): $act = $f['actividad']; $esSub = ($f['tipo'] ?? '') === 'subactividad'; ?>
                <?php $color = $colorXInk[$f['con_restriccion'] ? 'restriccion' : $act->status] ?? '#555'; $prog = (int)$act->progreso; ?>
                <tr class="<?php echo $esSub ? 'sub' : ''; ?>">
                    <?php foreach ($bloques as $b):
                        if ($b['tipo'] === 'columna'):
                            $k = $b['col']['k'];
                            if ($k === 'id'): ?>
                                <td class="id"><?php echo s($act->codigo); ?></td>
                            <?php elseif ($k === 'actividad'): ?>
                                <td class="nom <?php echo $f['atrasada'] ? 'atr' : ''; ?> <?php echo $esSub ? 'sub' : ''; ?>"><?php echo marca_subactividad($esSub && $marcarSub); ?><?php echo s($act->nombre); ?></td>
                            <?php else:
                                $txt = '';
                                if (!$esSub && !empty($b['col']['campo'])) {
                                    $txt = \Classes\CamposPersonalizados::texto($b['col']['campo'], $cpValores[(int)$act->id][$b['col']['campo']['id']] ?? null);
                                } ?>
                                <td class="cp"><?php echo $txt !== '' ? s($txt) : '&nbsp;'; ?></td>
                            <?php endif;
                        elseif ($b['tipo'] === 'limitaciones'):
                            foreach ($tipos as $t): $on = isset($f['tipos'][$t->id]); ?>
                                <td <?php echo $on ? 'style="color:' . s($t->color) . ';font-size:8pt"' : ''; ?>><?php echo $on ? '&#9679;' : '&nbsp;'; ?></td>
                            <?php endforeach;
                        else:
                            foreach ($semanas as $i => $sem):
                                foreach ($sem['dias'] as $d): $on = $f['celdas'][$d['fecha']] ?? false; ?>
                                    <td class="<?php echo !$d['habil'] ? 'inh' : ''; ?> <?php echo $on ? 'x' : ''; ?>" <?php echo $on ? 'style="color:' . $color . '"' : ''; ?>><?php echo $on ? 'X' : '&nbsp;'; ?></td>
                                <?php endforeach; ?>
                                <?php if ($i === 0): ?>
                                    <?php if ($verComp): ?><td class="<?php echo $prog >= 100 ? 'c100' : ($prog > 0 ? 'cpar' : ''); ?>"><?php echo $prog; ?>%</td><?php endif; ?>
                                    <?php if ($verPta): ?><td class="<?php echo $f['pta_ok'] ? 'ok' : 'no'; ?>"><?php echo $f['pta_ok'] ? 'OK' : '!'; ?></td><?php endif; ?>
                                <?php endif; ?>
                            <?php endforeach;
                        endif;
                    endforeach; ?>
                </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </tbody>
</table>
<div class="foot">X = día programado · <?php echo s($config->pta()); ?>: OK = lista para ejecutarse, ! = pendiente · Semana actual desde el <?php echo $lunes->format('d/m/Y'); ?></div>
</body>
</html>
