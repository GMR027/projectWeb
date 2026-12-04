<?php
$tieneImagen = !empty($material->imagen);
$tieneFicha = !empty($material->ficha_tecnica);
$cantidad = $material->cantidad !== null && $material->cantidad !== '' ? rtrim(rtrim((string)$material->cantidad, '0'), '.') : '';
$costo = $material->costo_unitario !== null && $material->costo_unitario !== '' ? (string)$material->costo_unitario : '';
$compraEtiqueta = \Model\Material::COMPRA[$material->compra] ?? 'Pendiente';
$volver = '/materiales?proyecto=' . (int)$proyecto->id;
?>
<aside class="mat-aside">
    <div class="mat-preview" data-mat-preview>
        <div class="mat-preview-media">
            <?php if ($tieneImagen): ?>
                <img data-mat-preview-img data-inicial="/uploads/materiales/<?php echo s($material->imagen); ?>" src="/uploads/materiales/<?php echo s($material->imagen); ?>" alt="">
                <span class="mat-preview-vacio" data-mat-preview-vacio hidden><i class="fa-solid fa-cubes" aria-hidden="true"></i></span>
            <?php else: ?>
                <img data-mat-preview-img src="" alt="" hidden>
                <span class="mat-preview-vacio" data-mat-preview-vacio><i class="fa-solid fa-cubes" aria-hidden="true"></i></span>
            <?php endif; ?>
        </div>
        <span class="mat-preview-eyebrow">Vista previa</span>
        <strong class="mat-preview-nombre" data-mat-preview-nombre><?php echo s($material->nombre ?: 'Nombre del material'); ?></strong>
        <div class="mat-preview-chips">
            <span class="mat-chip" data-mat-preview-especialidad><?php echo s($material->especialidad ?: 'Sin especialidad'); ?></span>
            <span class="mat-chip<?php echo $material->compra === 'comprado' ? ' is-success' : ' is-warning'; ?>" data-mat-preview-compra><?php echo s($compraEtiqueta); ?></span>
        </div>
        <dl class="mat-preview-datos">
            <div><dt>Cantidad</dt><dd data-mat-preview-cantidad><?php echo s($cantidad ?: '—'); ?></dd></div>
            <div><dt>Unidad</dt><dd data-mat-preview-unidad><?php echo s($material->unidad ?: '—'); ?></dd></div>
            <div><dt>Costo unitario</dt><dd class="mono" data-mat-preview-costo><?php echo $costo !== '' ? '$' . s(number_format((float)$costo, 2)) : '—'; ?></dd></div>
        </dl>
        <div class="mat-preview-fechas">
            <div><span>Compra prog.</span><strong data-mat-preview-fecha-compra><?php echo s($material->fecha_compra_prog ? formatear_fecha($material->fecha_compra_prog) : '—'); ?></strong></div>
            <div><span>Entrega prog.</span><strong data-mat-preview-fecha-entrega><?php echo s($material->fecha_entrega_prog ? formatear_fecha($material->fecha_entrega_prog) : '—'); ?></strong></div>
            <div><span>Entrega real</span><strong data-mat-preview-fecha-real><?php echo s($material->fecha_entrega_real ? formatear_fecha($material->fecha_entrega_real) : '—'); ?></strong></div>
        </div>
    </div>

    <div class="mat-checklist">
        <div class="mat-checklist-cab">
            <span>Checklist de captura</span>
            <strong data-mat-check-num>0/5</strong>
        </div>
        <div class="mat-progreso"><span data-mat-check-barra></span></div>
        <ul>
            <li data-mat-check="nombre"><i class="fa-regular fa-circle-check" aria-hidden="true"></i> Nombre del material</li>
            <li data-mat-check="especialidad"><i class="fa-regular fa-circle-check" aria-hidden="true"></i> Especialidad</li>
            <li data-mat-check="inventario"><i class="fa-regular fa-circle-check" aria-hidden="true"></i> Cantidad y unidad</li>
            <li data-mat-check="imagen" data-mat-check-inicial="<?php echo $tieneImagen ? '1' : '0'; ?>"><i class="fa-regular fa-circle-check" aria-hidden="true"></i> Imagen</li>
            <li data-mat-check="ficha" data-mat-check-inicial="<?php echo $tieneFicha ? '1' : '0'; ?>"><i class="fa-regular fa-circle-check" aria-hidden="true"></i> Ficha técnica</li>
        </ul>
    </div>

    <div class="mat-aside-acciones">
        <button type="submit" form="form-material" class="btn btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Guardar material</button>
        <a href="<?php echo s($volver); ?>" class="btn btn-ghost">Cancelar</a>
    </div>
    <p class="mat-aside-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Los documentos y la normativa se guardan con el material.</p>
</aside>
