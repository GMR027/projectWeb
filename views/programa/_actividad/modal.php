<div class="act-modal" data-act-modal>
    <?php include __DIR__ . '/modal-cabecera.php'; ?>

    <?php
    // Las secciones de la ficha completa se muestran como paneles abiertos dentro del modal.
    $abrirConceptos = true;
    $abrirRestricciones = true;
    $abrirSubactividades = true;
    ?>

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
        <?php if ($esEdicion): ?>
            <button type="button" role="tab" id="act-tab-conceptos" aria-controls="act-panel-conceptos"
                    aria-selected="<?php echo $tabInicial === 'conceptos' ? 'true' : 'false'; ?>"
                    tabindex="<?php echo $tabInicial === 'conceptos' ? '0' : '-1'; ?>"
                    class="<?php echo $tabInicial === 'conceptos' ? 'activo' : ''; ?>" data-act-tab="conceptos">
                <i class="fa-solid fa-list-check" aria-hidden="true"></i> <?php echo s(t('Conceptos')); ?>
                <span class="act-tab-cuenta" data-act-tab-count="conceptos"><?php echo (int)$conceptosCount; ?></span>
            </button>
            <button type="button" role="tab" id="act-tab-restricciones" aria-controls="act-panel-restricciones"
                    aria-selected="<?php echo $tabInicial === 'restricciones' ? 'true' : 'false'; ?>"
                    tabindex="<?php echo $tabInicial === 'restricciones' ? '0' : '-1'; ?>"
                    class="<?php echo $tabInicial === 'restricciones' ? 'activo' : ''; ?>" data-act-tab="restricciones">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> <?php echo s(t('Restricciones')); ?>
                <span class="act-tab-cuenta<?php echo $restriccionesActivas > 0 ? ' act-nav-cuenta-alerta' : ''; ?>" data-act-tab-count="restricciones"><?php echo (int)$restriccionesTotal; ?></span>
            </button>
            <button type="button" role="tab" id="act-tab-subactividades" aria-controls="act-panel-subactividades"
                    aria-selected="<?php echo $tabInicial === 'subactividades' ? 'true' : 'false'; ?>"
                    tabindex="<?php echo $tabInicial === 'subactividades' ? '0' : '-1'; ?>"
                    class="<?php echo $tabInicial === 'subactividades' ? 'activo' : ''; ?>" data-act-tab="subactividades">
                <i class="fa-solid fa-diagram-project" aria-hidden="true"></i> <?php echo s(t('Subactividades')); ?>
                <span class="act-tab-cuenta" data-act-tab-count="subactividades"><?php echo (int)$subCount; ?></span>
            </button>
        <?php endif; ?>
        <?php if ($esAdmin): ?>
            <button type="button" role="tab" id="act-tab-normativa" aria-controls="act-panel-normativa"
                    aria-selected="<?php echo $tabInicial === 'normativa' ? 'true' : 'false'; ?>"
                    tabindex="<?php echo $tabInicial === 'normativa' ? '0' : '-1'; ?>"
                    class="<?php echo $tabInicial === 'normativa' ? 'activo' : ''; ?>" data-act-tab="normativa">
                <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i> <?php echo s(t('Normativa')); ?>
                <span class="act-tab-cuenta" data-act-tab-count="normativa"><?php echo (int)$normativaCount; ?></span>
            </button>
        <?php endif; ?>
    </div>

    <div class="act-modal-form">
        <div class="act-modal-scroll">
            <?php /* El formulario principal solo envuelve General y Materiales: las demás
                     secciones tienen formularios propios y no se pueden anidar. */ ?>
            <form id="form-actividad" class="formulario act-modal-main" method="POST" enctype="multipart/form-data" data-act-form>
                <section class="act-tab-panel" id="act-panel-general" role="tabpanel" aria-labelledby="act-tab-general"
                         data-act-panel="general"<?php echo $tabInicial !== 'general' ? ' hidden' : ''; ?>>
                    <?php include __DIR__ . '/general.php'; ?>
                </section>

                <section class="act-tab-panel" id="act-panel-materiales" role="tabpanel" aria-labelledby="act-tab-materiales"
                         data-act-panel="materiales"<?php echo $tabInicial !== 'materiales' ? ' hidden' : ''; ?>>
                    <?php include __DIR__ . '/materiales.php'; ?>
                </section>
            </form>

            <?php if ($esEdicion): ?>
                <section class="act-tab-panel" id="act-panel-conceptos" role="tabpanel" aria-labelledby="act-tab-conceptos"
                         data-act-panel="conceptos"<?php echo $tabInicial !== 'conceptos' ? ' hidden' : ''; ?>>
                    <?php include __DIR__ . '/conceptos.php'; ?>
                </section>

                <section class="act-tab-panel" id="act-panel-restricciones" role="tabpanel" aria-labelledby="act-tab-restricciones"
                         data-act-panel="restricciones"<?php echo $tabInicial !== 'restricciones' ? ' hidden' : ''; ?>>
                    <?php include __DIR__ . '/restricciones.php'; ?>
                </section>

                <section class="act-tab-panel" id="act-panel-subactividades" role="tabpanel" aria-labelledby="act-tab-subactividades"
                         data-act-panel="subactividades"<?php echo $tabInicial !== 'subactividades' ? ' hidden' : ''; ?>>
                    <?php include __DIR__ . '/subactividades.php'; ?>
                </section>
            <?php endif; ?>

            <?php if ($esAdmin): ?>
                <section class="act-tab-panel" id="act-panel-normativa" role="tabpanel" aria-labelledby="act-tab-normativa"
                         data-act-panel="normativa"<?php echo $tabInicial !== 'normativa' ? ' hidden' : ''; ?>>
                    <?php include __DIR__ . '/normativa.php'; ?>
                </section>
            <?php endif; ?>
        </div>
        <?php include __DIR__ . '/pie.php'; ?>
    </div>

    <?php include __DIR__ . '/datos.php'; ?>

    <?php
    $__restriccionEstado = is_string($_GET['restriccion'] ?? null) ? $_GET['restriccion'] : '';
    $__subEstadoGuardado = is_string($_GET['sub'] ?? null) ? $_GET['sub'] : '';
    $__seccionGuardada = isset($_GET['concepto_ok'])
        || in_array($__restriccionEstado, ['creada', 'editada', 'resuelta', 'eliminada'], true)
        || in_array($__subEstadoGuardado, ['creada', 'editada', 'eliminada', 'desvinculada'], true);
    ?>
    <?php if ($esModal && $__seccionGuardada): ?>
        <script>
        if (window.parent && window.parent !== window) {
            parent.postMessage({ tipo: 'seccion-guardada' }, location.origin);
        }
        </script>
    <?php endif; ?>
</div>
