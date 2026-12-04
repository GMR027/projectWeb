<?php
$urlFicha = $esEdicion ? '/programa/actividades/editar?id=' . (int)$actividad->id : '';
?>
<div class="act-modal-cab">
    <div class="act-modal-contexto">
        <?php if ($esEdicion): ?>
            <span class="act-chip mono"><?php echo s($actividad->codigo); ?></span>
            <h2 class="act-modal-titulo"><?php echo s($actividad->nombre); ?></h2>
            <span class="badge-status <?php echo s($estadoAct['clase']); ?>">
                <i class="<?php echo s($estadoAct['icono']); ?>" aria-hidden="true"></i>
                <?php echo s($estadoAct['texto']); ?>
            </span>
            <?php if ($partida): ?><span class="act-chip"><i class="fa-solid fa-sitemap" aria-hidden="true"></i> <?php echo s($partida->codigo); ?></span><?php endif; ?>
            <?php if ($actividad->esHito()): ?><span class="act-chip"><i class="fa-solid fa-flag" aria-hidden="true"></i> <?php echo s(t('Hito')); ?></span><?php endif; ?>
        <?php else: ?>
            <span class="act-chip"><i class="fa-solid fa-folder-plus" aria-hidden="true"></i> <?php echo s(t('Nueva actividad')); ?></span>
            <h2 class="act-modal-titulo"><?php echo s($proyecto->nombre); ?></h2>
            <span class="act-chip"><?php echo s($proyecto->codigo); ?></span>
        <?php endif; ?>
    </div>

    <?php if ($esEdicion): ?>
        <div class="act-modal-resumen">
            <span><strong><?php echo (int)$actividad->progreso; ?>%</strong> <?php echo s(t('Avance')); ?></span>
            <span class="mono"><?php echo s(formatear_fecha($actividad->fecha_inicio)); ?> → <?php echo s(formatear_fecha($actividad->fecha_fin)); ?></span>
            <span><?php echo $actividad->esHito() ? s(t('Hito')) : ((int)$actividad->duracion_dias . ' ' . s(t('días hábiles'))); ?></span>
            <?php if ($restriccionesActivas > 0): ?>
                <a href="<?php echo s($urlFicha); ?>#restricciones" target="_blank" rel="noopener" class="act-modal-alerta">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                    <?php echo (int)$restriccionesActivas; ?> <?php echo s($restriccionesActivas === 1 ? t('restricción activa') : t('restricciones activas')); ?>
                </a>
            <?php endif; ?>
        </div>

        <?php if ($conceptosCount || $restriccionesTotal || $subCount): ?>
            <div class="act-modal-relacionado">
                <span><?php echo s(t('Relacionado')); ?>:</span>
                <?php if ($conceptosCount): ?>
                    <a href="<?php echo s($urlFicha); ?>#conceptos" target="_blank" rel="noopener"><?php echo (int)$conceptosCount; ?> <?php echo s($conceptosCount === 1 ? t('concepto') : t('conceptos')); ?></a>
                <?php endif; ?>
                <?php if ($restriccionesTotal): ?>
                    <a href="<?php echo s($urlFicha); ?>#restricciones" target="_blank" rel="noopener"><?php echo (int)$restriccionesTotal; ?> <?php echo s($restriccionesTotal === 1 ? t('restricción') : t('restricciones')); ?></a>
                <?php endif; ?>
                <?php if ($subCount): ?>
                    <a href="<?php echo s($urlFicha); ?>#subactividades" target="_blank" rel="noopener"><?php echo (int)$subCount; ?> <?php echo s($subCount === 1 ? t('subactividad') : t('subactividades')); ?></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="act-modal-resumen">
            <span><?php echo s(t('Completa los datos básicos; después podrás agregar materiales, conceptos, restricciones y subactividades.')); ?></span>
        </div>
    <?php endif; ?>
</div>
