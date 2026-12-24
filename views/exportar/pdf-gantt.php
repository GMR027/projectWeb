<?php
$marcarSub = $marcarSub ?? true;   // Centro de Exportación: ocultar la marca de subactividad
$ceComp = \Classes\ColoresEstado::colorAvance('completada', $proyecto);
$ceProc = \Classes\ColoresEstado::colorAvance('en_proceso', $proyecto);
$ceNo = \Classes\ColoresEstado::colorAvance('no_iniciada', $proyecto);
$ceRestr = \Classes\ColoresEstado::colorAvance('restriccion', $proyecto);
$ceBadgeBg = fn(string $c): string => \Classes\Color::mezclar($c, '#ffffff', 0.85) ?? '#ffffff';
$ceBadgeInk = fn(string $c): string => \Classes\Color::ink($c, '#ffffff');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #1a1a2e; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .header { display: table; width: 100%; margin-bottom: 16px; border-bottom: 3px solid #FF5A1F; padding-bottom: 8px; }
        .header-logo { display: table-cell; width: 80px; vertical-align: middle; }
        .header-logo img { max-width: 70px; }
        .header-text { display: table-cell; vertical-align: middle; }
        .header-text h1 { font-size: 18pt; color: #0B132B; }
        .header-text p { font-size: 9pt; color: #555; margin-top: 4px; }
        .header-meta { display: table-cell; text-align: right; vertical-align: middle; font-size: 8pt; color: #777; }
        h2 { font-size: 12pt; margin: 12px 0 8px 0; color: #0B132B; border-bottom: 1px solid #ccc; padding-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 8pt; }
        th { background: #0B132B; color: #fff; padding: 5px 4px; text-align: left; font-weight: bold; }
        td { padding: 4px; border-bottom: 1px solid #e0e0e0; vertical-align: top; }
        tr.partida td { background: #f0f0f5; font-weight: bold; }
        tr.actividad td:first-child { padding-left: 14px; }
        tr.subactividad td { background: #fafafa; font-size: 7.5pt; }
        tr.subactividad td:first-child { padding-left: 30px; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 7pt; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 3px; font-size: 7pt; }
        .badge-completada { background: <?php echo $ceBadgeBg($ceComp); ?>; color: <?php echo $ceBadgeInk($ceComp); ?>; }
        .badge-en_proceso { background: <?php echo $ceBadgeBg($ceProc); ?>; color: <?php echo $ceBadgeInk($ceProc); ?>; }
        .badge-no_iniciada { background: <?php echo $ceBadgeBg($ceNo); ?>; color: <?php echo $ceBadgeInk($ceNo); ?>; }
        .restriccion-dot { color: <?php echo $ceRestr; ?>; font-size: 12pt; }
        .gantt { margin-top: 8px; }
        .gantt-table { width: 100%; border-collapse: collapse; font-size: 7pt; }
        .gantt-table th, .gantt-table td { border: 1px solid #ddd; padding: 2px; }
        .gantt-table th { background: #212942; color: #fff; font-size: 7pt; }
        .gantt-table-compacto { font-size: 6.5pt; }
        .gantt-table-compacto th, .gantt-table-compacto td { padding: 1px; }
        .gantt-table-compacto th { font-size: 6.5pt; }
        .fila-partida-gantt td { background: #eef0f5; font-weight: bold; }
        .barra { height: 12px; border-radius: 2px; position: relative; }
        .gantt-compacto .barra { height: 9px; }
        .barra-completada { background: <?php echo $ceComp; ?>; }
        .barra-en_proceso { background: <?php echo $ceProc; ?>; }
        .barra-no_iniciada { background: <?php echo $ceNo; ?>; }
        .barra-partida { background: #212942; height: 8px; }
        .gantt-compacto .barra-partida { height: 6px; }
        .barra-subactividad { height: 8px; opacity: .85; }
        .gantt-compacto .barra-subactividad { height: 6px; }
        .footer { position: fixed; bottom: 12px; left: 0; right: 0; text-align: center; font-size: 7pt; color: #888; }
    </style>
</head>
<body>
    <!-- Página 1: Resumen + tabla -->
    <div class="page">
        <div class="header">
            <div class="header-logo">
                <?php
                // Convertir logo a base64 para que Dompdf lo renderice.
                // Dompdf no soporta webp: se convierte a PNG en memoria con GD.
                $logoBase64 = null;
                if ($proyecto->logo) {
                    $rutaLogo = __DIR__ . '/../../public/build/img/logos/' . $proyecto->logo;
                    if (file_exists($rutaLogo)) {
                        $ext = strtolower(pathinfo($rutaLogo, PATHINFO_EXTENSION));
                        if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif'])) {
                            $logoBase64 = 'data:image/' . ($ext === 'jpg' ? 'jpeg' : $ext) . ';base64,' . base64_encode(file_get_contents($rutaLogo));
                        } else {
                            // Convertir (webp, etc.) a PNG
                            $img = @imagecreatefromstring(file_get_contents($rutaLogo));
                            if ($img !== false) {
                                ob_start();
                                imagepng($img);
                                $logoBase64 = 'data:image/png;base64,' . base64_encode(ob_get_clean());
                                imagedestroy($img);
                            }
                        }
                    }
                }
                ?>
                <?php if ($logoBase64): ?>
                    <img src="<?php echo $logoBase64; ?>" alt="logo" width="60" height="60">
                <?php endif; ?>
            </div>
            <div class="header-text">
                <?php $nomPrograma = \Classes\ProgramaColumnas::nombrePrograma($proyecto); ?>
                <h1><?php echo htmlspecialchars($nomPrograma); ?></h1>
                <p><?php echo $nomPrograma !== $proyecto->nombre ? htmlspecialchars($proyecto->nombre) . ' · ' : ''; ?><?php echo htmlspecialchars($proyecto->codigo); ?> · <?php echo htmlspecialchars($proyecto->ubicacion); ?></p>
            </div>
            <div class="header-meta">
                <div><strong>Inicio:</strong> <?php echo date('d/m/Y', strtotime($proyecto->fecha_inicio)); ?></div>
                <div><strong>Fin:</strong> <?php echo date('d/m/Y', strtotime($proyecto->fecha_fin)); ?></div>
                <div><strong>Generado:</strong> <?php echo date('d/m/Y H:i'); ?><?php echo htmlspecialchars(etiqueta_corte_exportacion(), ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
        </div>

        <h2>Desglose WBS & Partidas</h2>
        <?php
        // Ancho relativo de cada columna (se normaliza a 100 %)
        $pesos = ['codigo' => 8, 'nombre' => 30, 'fecha_inicio' => 9, 'fecha_fin' => 9, 'duracion' => 7, 'progreso' => 8, 'status' => 11, 'prioridad' => 9, 'restriccion' => 7,
            'responsable' => 14, 'rec_inicio' => 10, 'rec_fin' => 10, 'predecesora' => 10, 'sucesora' => 10, 'libre_texto' => 13, 'libre_numero' => 9, 'libre_fecha' => 9, 'indicador' => 7];
        $sumaPesos = array_sum(array_map(fn($c) => $pesos[$c['k']] ?? 8, $columnasTabla)) ?: 1;
        $fmtF = fn($f) => $f ? date('d/m/y', strtotime($f)) : '—';
        $fmtN = fn($v) => $v === null || $v === '' ? '—' : rtrim(rtrim(number_format((float)$v, 4, '.', ''), '0'), '.');
        $campoInd = $indicador['campo'];
        ?>
        <table>
            <thead>
                <tr>
                    <?php foreach ($columnasTabla as $c): $hexTit = !empty($c['campo']) ? \Classes\CamposPersonalizados::colorTitulo($c['campo']) : ''; ?>
                        <th style="width:<?php echo round(($pesos[$c['k']] ?? 8) * 100 / $sumaPesos, 1); ?>%<?php echo $hexTit !== '' ? ';background-color:' . s($hexTit) . ';color:' . s(\Classes\Color::tinta($hexTit)) : ''; ?>"><?php echo htmlspecialchars($c['k'] === 'restriccion' && !$c['propio'] ? 'Restric.' : ($c['k'] === 'fecha_inicio' && !$c['propio'] ? 'Inicio' : ($c['k'] === 'fecha_fin' && !$c['propio'] ? 'Fin' : $c['n']))); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php
                foreach ($filas as $fila):
                    $esPartida = $fila['tipo'] === 'partida';
                    $esSub = $fila['tipo'] === 'subactividad';
                    $dur = $esPartida ? '—' : (!empty($fila['hito']) ? 'Hito'
                        : number_format($esSub ? (float)($fila['duracion_dias'] ?? 0) : $calendario->calcularDuracion($fila['fecha_inicio'], $fila['fecha_fin']), 1) . ' d');
                ?>
                    <tr class="<?php echo $esPartida ? 'partida' : ($esSub ? 'subactividad' : 'actividad'); ?>">
                        <?php foreach ($columnasTabla as $c): $k = $c['k']; ?>
                            <?php if ($k === 'codigo'): ?><td class="mono"><?php echo htmlspecialchars($fila['codigo']); ?></td>
                            <?php elseif ($k === 'nombre'): ?><td><?php echo marca_subactividad($esSub && $marcarSub); ?><?php echo htmlspecialchars($fila['nombre']); ?></td>
                            <?php elseif ($k === 'fecha_inicio'): ?><td class="mono"><?php echo $fmtF($fila['fecha_inicio']); ?></td>
                            <?php elseif ($k === 'fecha_fin'): ?><td class="mono"><?php echo $fmtF($fila['fecha_fin']); ?></td>
                            <?php elseif ($k === 'duracion'): ?><td class="mono"><?php echo $dur; ?></td>
                            <?php elseif ($k === 'progreso'): ?><td class="mono"><?php echo (int)$fila['progreso']; ?>%</td>
                            <?php elseif ($k === 'status'): ?><td>
                                <?php if (!$esPartida): ?><span class="badge badge-<?php echo $fila['status']; ?>"><?php echo ucfirst(str_replace('_', ' ', $fila['status'])); ?></span><?php endif; ?></td>
                            <?php elseif ($k === 'prioridad'): ?><td><?php echo $esPartida ? '—' : ucfirst($fila['prioridad']); ?></td>
                            <?php elseif ($k === 'restriccion'): ?><td class="text-center">
                                <?php if (!$esPartida && $fila['tiene_restriccion']): ?><span class="restriccion-dot">●</span><?php endif; ?></td>
                            <?php elseif ($k === 'responsable' || $k === 'libre_texto'): ?><td><?php echo $esPartida || ($fila[$k] ?? '') === '' ? '—' : htmlspecialchars((string)$fila[$k]); ?></td>
                            <?php elseif ($k === 'libre_numero'): ?><td class="mono text-right"><?php echo $esPartida ? '—' : $fmtN($fila['libre_numero'] ?? null); ?></td>
                            <?php elseif ($k === 'rec_inicio' || $k === 'rec_fin' || $k === 'libre_fecha'): ?><td class="mono"><?php echo $esPartida ? '—' : $fmtF($fila[$k] ?? null); ?></td>
                            <?php elseif ($k === 'predecesora' || $k === 'sucesora'): $lista = ($esPartida || $esSub) ? [] : ($vecinas[$k === 'predecesora' ? 'pred' : 'suc'][(int)$fila['id']] ?? []); ?>
                                <td class="mono"><?php echo $lista ? htmlspecialchars(implode(', ', array_map(fn($i) => $codigosAct[$i] ?? '', $lista))) : '—'; ?></td>
                            <?php elseif ($k === 'indicador'):
                                $vi = $campoInd === 'duracion' ? (!$esPartida && empty($fila['hito'])
                                        ? ($esSub ? (float)($fila['duracion_dias'] ?? 0) : $calendario->calcularDuracion($fila['fecha_inicio'], $fila['fecha_fin']))
                                        : null)
                                    : ($campoInd === 'libre_numero' ? ($esPartida ? null : ($fila['libre_numero'] ?? null)) : ($fila['progreso'] ?? null));
                                $colI = \Classes\ProgramaColumnas::colorIndicador($indicador['reglas'], $vi); ?>
                                <td class="text-center"><?php if ($colI): ?><span style="color:<?php echo htmlspecialchars($colI); ?>;font-size:12pt">●</span><?php else: ?>—<?php endif; ?></td>
                            <?php elseif (!empty($c['campo'])): $vcp = ($esPartida || $esSub) ? '' : \Classes\CamposPersonalizados::texto($c['campo'], $valoresCp[(int)$fila['id']][$c['campo']['id']] ?? ''); ?>
                                <td><?php echo $vcp === '' ? '—' : htmlspecialchars($vcp); ?></td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Páginas de Gantt -->
    <?php foreach ($paginas as $numPagina => $columnasPagina): ?>
        <div class="page">
            <?php if (!$modoCompacto || $numPagina > 0): ?>
                <div class="header">
                    <div class="header-text">
                        <h1><?php echo htmlspecialchars($proyecto->nombre); ?> — Gantt</h1>
                        <p>
                            <?php if (count($paginas) > 1): ?>
                                Página <?php echo $numPagina + 1; ?> de <?php echo count($paginas); ?> ·
                            <?php endif; ?>
                            Vista <?php echo $modo === 'semanal' ? 'Semanal' : ($modo === 'quincenal' ? 'Quincenal' : 'Mensual'); ?>:
                            <?php echo reset($columnasPagina)['etiqueta']; ?> a <?php echo end($columnasPagina)['etiqueta']; ?>
                        </p>
                    </div>
                    <div class="header-meta">
                        <div><strong>Generado:</strong> <?php echo date('d/m/Y H:i'); ?><?php echo htmlspecialchars(etiqueta_corte_exportacion(), ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                </div>
            <?php else: ?>
                <h2>Diagrama de Gantt — Vista <?php echo $modo === 'semanal' ? 'Semanal' : ($modo === 'quincenal' ? 'Quincenal' : 'Mensual'); ?></h2>
            <?php endif; ?>

            <div class="gantt <?php echo $modoCompacto ? 'gantt-compacto' : ''; ?>">
                <table class="gantt-table <?php echo $modoCompacto ? 'gantt-table-compacto' : ''; ?>">
                    <thead>
                        <tr>
                            <th style="width:<?php echo $modoCompacto ? '18%' : '24%'; ?>">Actividad</th>
                            <?php foreach ($columnasPagina as $col): ?>
                                <th><?php echo $col['etiqueta']; ?><br><small><?php echo $col['sub']; ?></small></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $indices = array_keys($columnasPagina);
                        $primera = min($indices);
                        $ultima = max($indices);
                        $totalCols = $ultima - $primera + 1;
                        foreach ($filas as $fila):
                            [$colI, $colF] = $fila['pdf_pos'];
                            // Solo mostrar si intersecta con las columnas de esta página
                            $pagColI = max($colI, $primera + 1);
                            $pagColF = min($colF, $ultima + 1);
                            $visible = $pagColF >= $pagColI;

                            $spanAntes = $visible ? ($pagColI - $primera - 1) : $totalCols;
                            $spanBarra = $visible ? ($pagColF - $pagColI + 1) : 0;
                            $spanDespues = $visible ? ($totalCols - $spanAntes - $spanBarra) : 0;

                            $esPartida = $fila['tipo'] === 'partida';
                            $esSub = $fila['tipo'] === 'subactividad';
                            $clase = $esPartida ? 'barra-partida' : ($esSub ? 'barra-' . $fila['status'] . ' barra-subactividad' : 'barra-' . $fila['status']);
                        ?>
                            <tr class="<?php echo $esPartida ? 'fila-partida-gantt' : ($esSub ? 'fila-subactividad-gantt' : ''); ?>">
                                <td>
                                    <?php if ($esSub): ?><span style="padding-left:16px"></span><?php endif; ?><?php echo marca_subactividad($esSub && $marcarSub); ?><span class="mono"><?php echo htmlspecialchars($fila['codigo']); ?></span>
                                    <?php echo htmlspecialchars(mb_substr($fila['nombre'], 0, $modoCompacto ? 35 : 45)); ?>
                                </td>
                                <?php if (!$visible): ?>
                                    <td colspan="<?php echo $totalCols; ?>"></td>
                                <?php else: ?>
                                    <?php if ($spanAntes > 0): ?>
                                        <td colspan="<?php echo $spanAntes; ?>"></td>
                                    <?php endif; ?>
                                    <td colspan="<?php echo $spanBarra; ?>" style="padding:1px;">
                                        <div class="barra <?php echo $clase; ?>" style="width:100%;"></div>
                                    </td>
                                    <?php if ($spanDespues > 0): ?>
                                        <td colspan="<?php echo $spanDespues; ?>"></td>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="footer">
        <?php echo htmlspecialchars($proyecto->nombre); ?> · Generado por ProjectWeb · <?php echo date('d/m/Y H:i'); ?><?php echo htmlspecialchars(etiqueta_corte_exportacion(), ENT_QUOTES, 'UTF-8'); ?>
    </div>
</body>
</html>
