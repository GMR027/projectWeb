<?php if (!is_admin()) return; ?>
<?php
$tipoEntidad = 'actividad';
$entidadId = $esEdicion ? (int)$actividad->id : null;
$sinTituloNormativa = true;
$normativaForm = $esModal ? '' : 'form-actividad';
$normativaDocs = $normativaDocs ?? [];
$normativaVinculos = $normativaVinculos ?? [];
$normativaCount = $normativaCount ?? count($normativaVinculos);
?>
<?php if ($esModal): ?>
    <section class="act-seccion" id="normativa" data-act-seccion="normativa">
        <div class="act-seccion-cab">
            <span class="act-seccion-icono" aria-hidden="true"><i class="fa-solid fa-scale-balanced"></i></span>
            <div class="act-seccion-txt">
                <h2><?php echo s(t('Normativa y especificaciones')); ?></h2>
                <p><?php echo s(t('Cláusulas y especificaciones que aplican')); ?></p>
            </div>
            <div class="act-seccion-meta"><span class="act-cuenta"><?php echo (int)$normativaCount; ?></span></div>
        </div>
        <div class="act-seccion-cuerpo act-normativa">
            <?php include __DIR__ . '/../../normativa/_seccion.php'; ?>
        </div>
    </section>
<?php else: ?>
    <details class="act-seccion act-plegable" id="normativa" data-act-seccion="normativa"<?php echo !empty($abrirNormativa) ? ' open' : ''; ?>>
        <summary class="act-seccion-cab">
            <span class="act-seccion-icono" aria-hidden="true"><i class="fa-solid fa-scale-balanced"></i></span>
            <span class="act-seccion-txt">
                <h2><?php echo s(t('Normativa y especificaciones')); ?></h2>
                <small><?php echo s(t('Cláusulas y especificaciones que aplican')); ?></small>
            </span>
            <span class="act-seccion-meta">
                <span class="act-cuenta"><?php echo (int)$normativaCount; ?></span>
                <i class="fa-solid fa-chevron-right act-chevron" aria-hidden="true"></i>
            </span>
        </summary>
        <div class="act-seccion-cuerpo act-normativa">
            <?php include __DIR__ . '/../../normativa/_seccion.php'; ?>
        </div>
    </details>
<?php endif; ?>
