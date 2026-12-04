<section class="act-seccion" id="materiales" data-act-seccion="materiales">
    <div class="act-seccion-cab">
        <span class="act-seccion-icono" aria-hidden="true"><i class="fa-solid fa-cubes"></i></span>
        <div class="act-seccion-txt">
            <h2><?php echo s(t('Materiales')); ?></h2>
            <p><?php echo s(t('Insumos del catálogo que necesita la actividad')); ?></p>
        </div>
        <div class="act-seccion-meta">
            <span class="act-cuenta" data-act-count="materiales"><?php echo (int)$materialesCount; ?></span>
        </div>
    </div>
    <div class="act-seccion-cuerpo act-materiales">
        <p class="text-muted text-sm"><?php echo s(t('Los materiales se guardan con el botón Guardar cambios. Sirven para el Planificador y para la fecha de instalación del MSR.')); ?></p>
        <?php $sinTituloMateriales = true; include __DIR__ . '/../_materiales-actividad.php'; ?>
    </div>
</section>
