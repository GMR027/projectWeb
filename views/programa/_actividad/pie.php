<footer class="act-pie" data-act-pie>
    <p class="act-pie-estado" data-act-dirty hidden>
        <span class="act-pie-punto" aria-hidden="true"></span>
        <?php echo s(t('Cambios sin guardar')); ?>
    </p>
    <?php if ($esModal && $esEdicion): ?>
        <p class="act-pie-nota"><?php echo s(t('Conceptos, restricciones y subactividades se editan en la ficha completa.')); ?></p>
    <?php endif; ?>
    <div class="act-pie-acciones">
        <?php if ($esModal): ?>
            <button type="button" class="btn btn-ghost" data-cerrar-modal><?php echo s(t('Cancelar')); ?></button>
            <?php if ($esEdicion): $volverFicha = $volverSolicitado !== '' ? $volverSolicitado : $volverPrograma; ?>
                <a href="/programa/actividades/editar?id=<?php echo (int)$actividad->id; ?>&amp;volver=<?php echo rawurlencode($volverFicha); ?>" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">
                    <i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i> <?php echo s(t('Abrir ficha completa')); ?>
                </a>
            <?php endif; ?>
        <?php else: ?>
            <a href="<?php echo s($volverPrograma); ?>" class="btn btn-ghost"><?php echo s(t('Cancelar')); ?></a>
        <?php endif; ?>
        <button type="submit" form="form-actividad" class="btn btn-primary">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
            <?php echo $esEdicion ? s(t('Guardar cambios')) : s(t('Crear actividad')); ?>
        </button>
    </div>
</footer>
