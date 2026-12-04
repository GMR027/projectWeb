<?php
$subactividades = $subactividades ?? [];
$hojaSubactividades = $hojaSubactividades ?? null;
$subEstado = $subEstado ?? '';
$subError = $subError ?? '';
$conceptosActividad = $conceptosActividad ?? [];
$conceptosCatalogo = $conceptosCatalogo ?? [];
$conceptoResumen = $conceptoResumen ?? ['conceptos' => 0, 'suma' => 0.0, 'programado' => 0.0, 'pendiente' => 0.0, 'actividades' => 0];
$fechasSugeridas = $fechasSugeridas ?? ['inicio' => null, 'fin' => null];
include __DIR__ . '/_actividad/contexto.php';
?>
<?php if (empty($partidas)): ?>
    <div class="act-vacio">
        <span class="act-vacio-icono" aria-hidden="true"><i class="fa-solid fa-folder-plus"></i></span>
        <h1><?php echo s(t('Nueva actividad')); ?></h1>
        <div class="alerta alerta-error"><?php echo s(t('Primero debes crear al menos una partida.')); ?></div>
        <a href="/programa/partidas/crear?proyecto=<?php echo (int)$proyecto->id; ?>" class="btn btn-primary" target="_top"><?php echo s(t('Crear partida')); ?></a>
    </div>
<?php elseif ($esModal): ?>
    <?php include __DIR__ . '/_actividad/modal.php'; ?>
<?php else: ?>
    <div class="act-ficha" data-act-ficha>
        <?php include __DIR__ . '/_actividad/cabecera.php'; ?>

        <div class="act-layout">
            <?php include __DIR__ . '/_actividad/nav.php'; ?>

            <div class="act-main">
                <form id="form-actividad" class="formulario act-form" method="POST" enctype="multipart/form-data" data-act-form>
                    <?php include __DIR__ . '/_actividad/general.php'; ?>
                    <?php include __DIR__ . '/_actividad/materiales.php'; ?>
                </form>

                <div class="act-nota-post">
                    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                    <span><?php echo s(t('Después de crear la actividad podrás agregar conceptos, restricciones de obra y subactividades.')); ?></span>
                </div>

                <?php if ($esAdmin): ?><?php include __DIR__ . '/_actividad/normativa.php'; ?><?php endif; ?>
                <?php include __DIR__ . '/_actividad/pie.php'; ?>
            </div>
        </div>

        <?php include __DIR__ . '/_actividad/datos.php'; ?>
    </div>
<?php endif; ?>
