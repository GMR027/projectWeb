<div class="act-modal" data-act-modal>
    <?php include __DIR__ . '/modal-cabecera.php'; ?>

    <div class="pestanas act-tabs" role="tablist" aria-label="<?php echo s(t('Secciones de la actividad')); ?>" data-act-tabs>
        <button type="button" role="tab" id="act-tab-general" aria-controls="act-panel-general"
                aria-selected="<?php echo $tabInicial === 'general' ? 'true' : 'false'; ?>"
                tabindex="<?php echo $tabInicial === 'general' ? '0' : '-1'; ?>"
                class="<?php echo $tabInicial === 'general' ? 'activo' : ''; ?>" data-act-tab="general">
            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> <?php echo s(t('General')); ?>
        </button>
        <button type="button" role="tab" id="act-tab-materiales" aria-controls="act-panel-materiales"
                aria-selected="<?php echo $tabInicial === 'materiales' ? 'true' : 'false'; ?>"
                tabindex="<?php echo $tabInicial === 'materiales' ? '0' : '-1'; ?>"
                class="<?php echo $tabInicial === 'materiales' ? 'activo' : ''; ?>" data-act-tab="materiales">
            <i class="fa-solid fa-cubes" aria-hidden="true"></i> <?php echo s(t('Materiales')); ?>
            <span class="act-tab-cuenta" data-act-tab-count="materiales"><?php echo (int)$materialesCount; ?></span>
        </button>
        <?php if ($esAdmin): ?>
            <button type="button" role="tab" id="act-tab-normativa" aria-controls="act-panel-normativa"
                    aria-selected="<?php echo $tabInicial === 'normativa' ? 'true' : 'false'; ?>"
                    tabindex="<?php echo $tabInicial === 'normativa' ? '0' : '-1'; ?>"
                    class="<?php echo $tabInicial === 'normativa' ? 'activo' : ''; ?>" data-act-tab="normativa">
                <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i> <?php echo s(t('Normativa')); ?>
                <span class="act-tab-cuenta"><?php echo (int)$normativaCount; ?></span>
            </button>
        <?php endif; ?>
    </div>

    <form id="form-actividad" class="formulario act-modal-form" method="POST" enctype="multipart/form-data" data-act-form>
        <div class="act-modal-scroll">
            <section class="act-tab-panel" id="act-panel-general" role="tabpanel" aria-labelledby="act-tab-general"
                     data-act-panel="general"<?php echo $tabInicial !== 'general' ? ' hidden' : ''; ?>>
                <?php include __DIR__ . '/general.php'; ?>
            </section>

            <section class="act-tab-panel" id="act-panel-materiales" role="tabpanel" aria-labelledby="act-tab-materiales"
                     data-act-panel="materiales"<?php echo $tabInicial !== 'materiales' ? ' hidden' : ''; ?>>
                <?php include __DIR__ . '/materiales.php'; ?>
            </section>

            <?php if ($esAdmin): ?>
                <section class="act-tab-panel" id="act-panel-normativa" role="tabpanel" aria-labelledby="act-tab-normativa"
                         data-act-panel="normativa"<?php echo $tabInicial !== 'normativa' ? ' hidden' : ''; ?>>
                    <?php include __DIR__ . '/normativa.php'; ?>
                </section>
            <?php endif; ?>
        </div>
        <?php include __DIR__ . '/pie.php'; ?>
    </form>

    <?php include __DIR__ . '/datos.php'; ?>
</div>
