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

<?php if (!empty($duplicado)): ?>
    <div class="modal-overlay abierto" id="modal-codigo-duplicado" data-tono="aviso" aria-hidden="false">
        <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="mcd-titulo">
            <h4 id="mcd-titulo"><?php echo s(t('No se puede renumerar')); ?></h4>
            <p><?php echo s(t('El código')); ?> <strong class="mono"><?php echo s($duplicado['codigo']); ?></strong> <?php echo s(t('ya existe en este programa, así que no se puede asignar a esta actividad.')); ?></p>
            <p><?php echo s(t('¿Quieres usar el siguiente número disponible de su partida?')); ?> <strong class="mono"><?php echo s($duplicado['propuesto']); ?></strong></p>
            <div class="mf-botones">
                <button type="button" class="btn btn-ghost" id="mcd-cancelar"><?php echo s(t('Cancelar')); ?></button>
                <button type="button" class="btn btn-primary" id="mcd-aceptar" data-codigo="<?php echo s($duplicado['propuesto']); ?>"><?php echo s(t('Usar')); ?> <?php echo s($duplicado['propuesto']); ?></button>
            </div>
        </div>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.getElementById('modal-codigo-duplicado');
        const campo = document.getElementById('codigo');
        if (!modal || !campo) return;
        const cerrar = () => {
            modal.classList.remove('abierto');
            modal.setAttribute('aria-hidden', 'true');
            campo.focus();
            campo.select();
        };
        document.getElementById('mcd-cancelar').addEventListener('click', cerrar);
        modal.addEventListener('click', (e) => { if (e.target === modal) cerrar(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') cerrar(); });
        document.getElementById('mcd-aceptar').addEventListener('click', (e) => {
            campo.value = e.currentTarget.dataset.codigo;
            campo.form.requestSubmit();
        });
    });
    </script>
<?php endif; ?>

<?php if ($esModal): ?>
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

                <?php include __DIR__ . '/_actividad/conceptos.php'; ?>
                <?php include __DIR__ . '/_actividad/restricciones.php'; ?>
                <?php include __DIR__ . '/_actividad/subactividades.php'; ?>
                <?php if ($esAdmin): ?><?php include __DIR__ . '/_actividad/normativa.php'; ?><?php endif; ?>
                <?php include __DIR__ . '/_actividad/pie.php'; ?>
            </div>
        </div>

        <?php include __DIR__ . '/_actividad/datos.php'; ?>
    </div>
<?php endif; ?>
