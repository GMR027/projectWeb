<?php
// Variables: $proyecto, $semanas, $tipos, $filas, $lunes, $logoBase64
$marcarSub = $marcarSub ?? true;   // Centro de Exportación: ocultar la marca de subactividad
$colorX = [
    'completada' => \Classes\ColoresEstado::colorAvance('completada', $proyecto),
    'en_proceso' => \Classes\ColoresEstado::colorAvance('en_proceso', $proyecto),
    'no_iniciada' => \Classes\ColoresEstado::colorAvance('no_iniciada', $proyecto),
    'restriccion' => \Classes\ColoresEstado::colorAvance('restriccion', $proyecto),
];
$colorXInk = array_map(fn(string $c): string => \Classes\Color::ink($c, '#ffffff'), $colorX);
$nDias = count($semanas) * 7;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 22px 20px 26px 20px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 6.5pt; color: #111; }
    table { width: 100%; border-collapse: collapse; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    th, td { border: 0.5pt solid #444; padding: 1.5pt 1pt; text-align: center; overflow: hidden; }
    .esp th { padding: 0; border: 0; height: 0; line-height: 0; font-size: 0; }
    .banner { background: #0a2a6b; color: #fff; font-size: 11pt; font-weight: bold; padding: 5pt; }
    .info { text-align: left; background: #ddd; font-weight: bold; font-size: 8pt; }
    .info small { font-weight: normal; font-size: 7pt; }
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
<?php $encEst = $config->encabezado(); $pta = $config->pta();
if ($encEst): [$Wu, $Hu] = \Classes\Estampas::dimensiones($encEst->config()); $Kenc = 1184.0 / $Wu;
$optsEnc = ['lamina_n' => 1, 'lamina_total' => 1];
if (!empty($fechaReferencia)) $optsEnc += ['corte' => $fechaReferencia, 'fecha' => $fechaReferencia]; ?>
<div style="position:relative;width:1184pt;height:<?php echo round($Hu * $Kenc, 2); ?>pt;margin-bottom:4pt"><?php echo \Classes\Estampas::renderGuardada($encEst, $proyecto, null, $optsEnc, 'pt', $Kenc); ?></div>
<?php if (corte_exportacion_visible()): ?><div style="text-align:right;font-size:6pt;color:#555;margin-bottom:3pt">Corte: <?php echo s(date('d/m/Y', strtotime($fechaReferencia))); ?></div><?php endif; ?>
<?php endif; ?>
<table>
    <thead>
        <tr class="esp">
            <th width="32" style="width:32pt"></th><th width="262" style="width:262pt"></th>
            <?php for ($i = 0; $i < $nDias; $i++): ?><th width="15" style="width:15pt"></th><?php if ($i === 6): ?><th width="24" style="width:24pt"></th><th width="17" style="width:17pt"></th><?php endif; ?><?php endfor; ?>
            <?php foreach ($tipos as $t): ?><th width="19" style="width:19pt"></th><?php endforeach; ?>
        </tr>
        <tr>
            <th colspan="2" class="info">
                <?php if (!$encEst): ?>
                <?php if ($logoContratista): ?><img src="<?php echo $logoContratista; ?>" style="height:22pt; float:right; margin-left:6pt;"><?php endif; ?>
                <?php if ($logoBase64): ?><img src="<?php echo $logoBase64; ?>" style="height:22pt; float:right;"><?php endif; ?>
                <?php echo s($proyecto->nombre); ?><br>
                <small><strong>Inicio:</strong> <?php echo date('d/m/Y', strtotime($proyecto->fecha_inicio)); ?> &nbsp; <strong>Fin:</strong> <?php echo date('d/m/Y', strtotime($proyecto->fecha_fin)); ?></small><br>
                <small><strong>Generado:</strong> <?php echo date('d/m/Y H:i'); ?><?php echo s(etiqueta_corte_exportacion()); ?></small>
                <?php endif; ?>
            </th>
            <th colspan="<?php echo $nDias + 2; ?>" class="banner"><?php echo s($config->tituloBanner($proyecto)); ?></th>
            <th colspan="<?php echo count($tipos); ?>" class="banner" style="font-size:8pt;">Limitaciones</th>
        </tr>
        <tr>
            <th class="cab">ID<br>(EDT)</th>
            <th class="cab" style="font-size:8pt;">ACTIVIDAD</th>
            <?php foreach ($semanas as $i => $sem): ?>
                <th colspan="7" class="sem <?php echo $i === 0 ? 'sem-act' : ''; ?>"><?php echo s($sem['etiqueta']); ?> · S<?php echo s($sem['iso']); ?><br><span style="font-size:5pt"><?php echo s($sem['mes']); ?></span></th>
                <?php if ($i === 0): ?><th class="cab" rowspan="2">%<br>Comp</th><th class="cab" rowspan="2"><?php echo s($pta); ?></th><?php endif; ?>
            <?php endforeach; ?>
            <?php foreach ($tipos as $t): ?>
                <th class="tipo" rowspan="2"><img src="<?php echo $tiposImg[$t->id]['src']; ?>" style="width:<?php echo round($tiposImg[$t->id]['ancho'], 1); ?>pt; height:<?php echo round($tiposImg[$t->id]['alto'], 1); ?>pt;"></th>
            <?php endforeach; ?>
        </tr>
        <tr>
            <th class="cab"></th><th class="cab"></th>
            <?php foreach ($semanas as $sem): foreach ($sem['dias'] as $d): ?>
                <th class="dia <?php echo !$d['habil'] ? 'inh' : ''; ?>"><?php echo s($d['numero']); ?><br><?php echo s($d['letra']); ?></th>
            <?php endforeach; endforeach; ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($filas as $bloque): $partida = $bloque['partida']; ?>
            <tr class="partida">
                <td class="id"><?php echo s($partida->codigo); ?></td>
                <td colspan="<?php echo $nDias + 3 + count($tipos); ?>"><?php echo s($partida->nombre); ?></td>
            </tr>
            <?php foreach ($bloque['actividades'] as $f): $act = $f['actividad']; $esSub = ($f['tipo'] ?? '') === 'subactividad'; ?>
                <?php $color = $colorXInk[$f['con_restriccion'] ? 'restriccion' : $act->status] ?? '#555'; $prog = (int)$act->progreso; ?>
                <tr class="<?php echo $esSub ? 'sub' : ''; ?>">
                    <td class="id"><?php echo s($act->codigo); ?></td>
                    <td class="nom <?php echo $f['atrasada'] ? 'atr' : ''; ?> <?php echo $esSub ? 'sub' : ''; ?>"><?php echo marca_subactividad($esSub && $marcarSub); ?><?php echo s($act->nombre); ?></td>
                    <?php foreach ($semanas as $i => $sem): ?>
                        <?php foreach ($sem['dias'] as $d): $on = $f['celdas'][$d['fecha']] ?? false; ?>
                            <td class="<?php echo !$d['habil'] ? 'inh' : ''; ?> <?php echo $on ? 'x' : ''; ?>" <?php echo $on ? 'style="color:' . $color . '"' : ''; ?>><?php echo $on ? 'X' : '&nbsp;'; ?></td>
                        <?php endforeach; ?>
                        <?php if ($i === 0): ?>
                            <td class="<?php echo $prog >= 100 ? 'c100' : ($prog > 0 ? 'cpar' : ''); ?>"><?php echo $prog; ?>%</td>
                            <td class="<?php echo $f['pta_ok'] ? 'ok' : 'no'; ?>"><?php echo $f['pta_ok'] ? 'OK' : '!'; ?></td>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <?php foreach ($tipos as $t): $on = isset($f['tipos'][$t->id]); ?>
                        <td <?php echo $on ? 'style="color:' . s($t->color) . ';font-size:8pt"' : ''; ?>><?php echo $on ? '&#9679;' : '&nbsp;'; ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </tbody>
</table>
<div class="foot">X = día programado · <?php echo s($pta); ?>: OK = lista para ejecutarse, ! = pendiente · Semana actual desde el <?php echo $lunes->format('d/m/Y'); ?></div>
</body>
</html>
