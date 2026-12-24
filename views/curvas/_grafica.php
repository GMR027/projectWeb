<?php
/**
 * Tarjeta común de gráfica de Curvas: cabecera, barra de herramientas
 * (estilo, PNG, pantalla completa), KPIs opcionales, lienzo y leyenda.
 *
 * Variables de entrada (prefijo g para no chocar con las de la vista):
 *   $gTipo       curva | s | maestra
 *   $gEstilo     clave de Classes\CurvasEstilo
 *   $gEditable   bool (puede cambiar el estilo)
 *   $gProyectoId int
 *   $gCurvaId    int (0 si no aplica)
 *   $gCanvasId   id del canvas
 *   $gIcono      clase Font Awesome (sin fa-solid)
 *   $gEtiqueta   texto corto de la cabecera
 *   $gMeta       texto de apoyo (semanas, unidad…)
 *   $gKpis       array de ['etiqueta','valor','tono'?]
 *   $gNota       texto de ayuda sobre las líneas (opcional)
 *   $gAria       etiqueta accesible del canvas
 *   $gSemanas    int (opcional; conserva el ancho mínimo móvil de la curva)
 */
$gEstilo = \Classes\CurvasEstilo::norm($gEstilo ?? \Classes\CurvasEstilo::POR_DEFECTO);
$gEditable = !empty($gEditable);
$gKpis = $gKpis ?? [];
$gIcono = $gIcono ?? 'fa-chart-line';
$gEtiqueta = $gEtiqueta ?? 'Gráfica';
$gMeta = $gMeta ?? '';
$gNota = $gNota ?? '';
$gAria = $gAria ?? $gEtiqueta;
$gSemanas = isset($gSemanas) ? (int)$gSemanas : 0;
$gProyectoId = (int)($gProyectoId ?? 0);
$gCurvaId = (int)($gCurvaId ?? 0);
$gCanvasId = $gCanvasId ?? 'curva-grafica';
$claseLienzo = 'curvas-lienzo' . ($gSemanas > 0 ? ' curva-lienzo' : '');
$gTipoApi = $gTipo === 's' ? 'curva_s' : $gTipo;
?>
<div class="card curva-grafica curvas-card curvas-grafica"
     data-curvas-card
     data-tipo="<?php echo s($gTipoApi); ?>"
     data-estilo="<?php echo s($gEstilo); ?>"
     data-proyecto="<?php echo $gProyectoId; ?>"
     data-curva="<?php echo $gCurvaId; ?>"
     data-editable="<?php echo $gEditable ? '1' : '0'; ?>">
    <div class="curvas-encabezado">
        <div class="curvas-marca">
            <span class="curvas-icono" aria-hidden="true"><i class="fa-solid <?php echo s($gIcono); ?>"></i></span>
            <div class="curvas-marca-txt">
                <span class="curvas-etiqueta"><?php echo s($gEtiqueta); ?></span>
                <?php if ($gMeta !== ''): ?><span class="curvas-meta"><?php echo s($gMeta); ?></span><?php endif; ?>
            </div>
        </div>
        <div class="curvas-herramientas">
            <?php if ($gEditable): ?>
                <label class="curvas-estilo-campo" title="Cambia el aspecto de la gráfica sin modificar sus datos. Se guarda para esta gráfica y se aplica también a sus exportaciones.">
                    <span class="curvas-estilo-txt">Estilo</span>
                    <select class="curvas-estilo" data-curvas-estilo aria-label="Estilo de la gráfica">
                        <?php foreach (\Classes\CurvasEstilo::ESTILOS as $gk => $ge): ?>
                            <option value="<?php echo s($gk); ?>"<?php echo $gk === $gEstilo ? ' selected' : ''; ?>><?php echo s($ge['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php else: ?>
                <span class="curvas-estilo-fijo"><i class="fa-solid fa-palette" aria-hidden="true"></i> Estilo: <?php echo s(\Classes\CurvasEstilo::nombre($gEstilo)); ?></span>
            <?php endif; ?>
            <button type="button" class="btn btn-sm btn-ghost curvas-btn" data-curvas-png title="Descargar la gráfica como imagen PNG" aria-label="Descargar la gráfica como imagen PNG">
                <i class="fa-solid fa-image" aria-hidden="true"></i><span class="curvas-btn-txt">PNG</span>
            </button>
            <button type="button" class="btn btn-sm btn-ghost curvas-btn" data-curvas-pantalla title="Ver la gráfica en pantalla completa" aria-label="Ver la gráfica en pantalla completa" aria-pressed="false">
                <i class="fa-solid fa-expand" aria-hidden="true"></i><span class="curvas-btn-txt">Pantalla completa</span>
            </button>
        </div>
    </div>

    <?php if ($gKpis): ?>
        <div class="curvas-kpis">
            <?php foreach ($gKpis as $k): ?>
                <div class="curvas-kpi<?php echo !empty($k['tono']) ? ' is-' . s($k['tono']) : ''; ?>"<?php echo !empty($k['titulo']) ? ' title="' . s($k['titulo']) . '"' : ''; ?>>
                    <span class="curvas-kpi-etiqueta"><?php echo s($k['etiqueta'] ?? ''); ?></span>
                    <strong class="curvas-kpi-valor"><?php echo s($k['valor'] ?? '—'); ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($gNota !== ''): ?>
        <p class="curvas-nota text-muted text-sm"><?php echo s($gNota); ?></p>
    <?php endif; ?>

    <div class="<?php echo s($claseLienzo); ?>"<?php echo $gSemanas > 0 ? ' style="--semanas:' . $gSemanas . '"' : ''; ?>>
        <canvas id="<?php echo s($gCanvasId); ?>" height="120" role="img" aria-label="<?php echo s($gAria); ?>"></canvas>
        <div class="curvas-tooltip" hidden></div>
    </div>
    <div class="curvas-leyenda" data-curvas-leyenda hidden></div>
    <span class="curvas-estado" data-curvas-estado role="status" aria-live="polite"></span>
</div>
