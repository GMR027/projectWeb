<?php $volver = '/materiales?proyecto=' . (int)$proyecto->id; ?>
<footer class="mat-pie">
    <p class="mat-pie-estado" data-mat-dirty hidden><span></span> Cambios sin guardar</p>
    <div class="mat-pie-acciones">
        <a href="<?php echo s($volver); ?>" class="btn btn-ghost">Cancelar</a>
        <button type="submit" form="form-material" class="btn btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Guardar material</button>
    </div>
</footer>
