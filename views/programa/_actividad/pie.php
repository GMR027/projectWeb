<footer class="act-pie" data-act-pie>
    <p class="act-pie-estado" data-act-dirty hidden>
        <span class="act-pie-punto" aria-hidden="true"></span>
        <?php echo s(t('Cambios sin guardar')); ?>
    </p>
    <div class="act-pie-acciones">
        <?php if ($esModal): ?>
            <button type="button" class="btn btn-ghost" data-cerrar-modal><?php echo s(t('Cancelar')); ?></button>
        <?php else: ?>
            <a href="<?php echo s($volverPrograma); ?>" class="btn btn-ghost"><?php echo s(t('Cancelar')); ?></a>
        <?php endif; ?>
        <button type="submit" form="form-actividad" class="btn btn-primary">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
            <?php echo $esEdicion ? s(t('Guardar cambios')) : s(t('Crear actividad')); ?>
        </button>
    </div>
</footer>
