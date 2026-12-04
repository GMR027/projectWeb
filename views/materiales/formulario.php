<?php
$esNuevo = !$material->id;
$atributos = $atributos ?? [];
$catalogoEspecialidades = $catalogoEspecialidades ?? \Model\Especialidad::nombres((int)$proyecto->id);
$verif = $verificacion ?? null;
$inteligentes = $inteligentes ?? false;
$vigente = $verif && \Classes\MaterialesInteligentes::vigente($verif, $material);
$accion = $esNuevo ? '/materiales/crear' : '/materiales/editar';
?>
<div class="mat-ficha" data-mat-ficha>
    <?php include __DIR__ . '/_form/hero.php'; ?>

    <form id="form-material" class="mat-form" method="POST" action="<?php echo s($accion); ?>" enctype="multipart/form-data" data-mat-form>
        <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>">
        <?php if (!$esNuevo): ?><input type="hidden" name="id" value="<?php echo (int)$material->id; ?>"><?php endif; ?>

        <div class="mat-layout">
            <div class="mat-main">
                <?php if ($verif || $inteligentes): ?><?php include __DIR__ . '/_form/verificacion.php'; ?><?php endif; ?>
                <?php include __DIR__ . '/_form/identificacion.php'; ?>
                <?php include __DIR__ . '/_form/documentos.php'; ?>
                <?php include __DIR__ . '/_form/inventario.php'; ?>
                <?php include __DIR__ . '/_form/logistica.php'; ?>
                <?php include __DIR__ . '/_form/especificaciones.php'; ?>

                <section class="mat-seccion mat-normativa" id="normativa">
                    <div class="mat-seccion-cab">
                        <span class="mat-seccion-icono"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i></span>
                        <div>
                            <h2>Normativa y especificaciones</h2>
                            <p>Cláusulas, artículos y documentos que aplican a este material.</p>
                        </div>
                    </div>
                    <div class="mat-seccion-cuerpo">
                        <?php
                        $tipoEntidad = 'material';
                        $entidadId = $esNuevo ? null : $material->id;
                        $sinTituloNormativa = true;
                        include __DIR__ . '/../normativa/_seccion.php';
                        ?>
                    </div>
                </section>
            </div>

            <?php include __DIR__ . '/_form/resumen.php'; ?>
        </div>

        <?php include __DIR__ . '/_form/pie.php'; ?>
    </form>
</div>
<script src="/vendor/materiales.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/materiales.js'); ?>"></script>
