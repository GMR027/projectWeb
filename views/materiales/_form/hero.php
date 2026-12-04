<?php
$compraEtiqueta = \Model\Material::COMPRA[$material->compra] ?? 'Pendiente';
$volver = '/materiales?proyecto=' . (int)$proyecto->id;
?>
<header class="mat-hero">
    <div class="mat-hero-main">
        <span class="mat-hero-icono" aria-hidden="true"><i class="fa-solid fa-cubes"></i></span>
        <div class="mat-hero-txt">
            <span class="mat-eyebrow">Catálogo de materiales</span>
            <h1><?php echo $esNuevo ? 'Nuevo material' : 'Editar material'; ?></h1>
            <p class="mat-hero-sub"><?php echo s($proyecto->nombre); ?><?php if (!$esNuevo && $material->nombre): ?> · <span class="mono"><?php echo s($material->nombre); ?></span><?php endif; ?></p>
            <div class="mat-chips">
                <?php if ($esNuevo): ?><span class="mat-chip is-nuevo"><i class="fa-solid fa-plus" aria-hidden="true"></i> Nuevo</span><?php else: ?><span class="mat-chip"><i class="fa-solid fa-pen" aria-hidden="true"></i> Editando</span><?php endif; ?>
                <span class="mat-chip<?php echo $material->especialidad ? '' : ' is-warning'; ?>" data-mat-chip-especialidad>
                    <i class="fa-solid fa-tags" aria-hidden="true"></i> <span><?php echo s($material->especialidad ?: 'Sin especialidad'); ?></span>
                </span>
                <span class="mat-chip<?php echo $material->compra === 'comprado' ? ' is-success' : ' is-warning'; ?>" data-mat-chip-compra>
                    <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i> <span><?php echo s($compraEtiqueta); ?></span>
                </span>
            </div>
        </div>
    </div>
    <div class="mat-hero-acciones">
        <a href="<?php echo s($volver); ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Volver</a>
        <?php if (!$esNuevo && is_admin()): ?>
            <a href="/historial-cambios?proyecto=<?php echo (int)$proyecto->id; ?>&entidad_tipo=material&entidad_id=<?php echo (int)$material->id; ?>" class="btn btn-ghost" title="Cambios que las herramientas de IA hicieron a este material">
                <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Historial
            </a>
        <?php endif; ?>
        <button type="submit" form="form-material" class="btn btn-primary">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Guardar material
        </button>
    </div>
</header>
