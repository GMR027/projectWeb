<?php $compra = $material->compra ?: 'pendiente'; ?>
<section class="mat-seccion" id="logistica">
    <div class="mat-seccion-cab">
        <span class="mat-seccion-icono"><i class="fa-solid fa-truck-ramp-box" aria-hidden="true"></i></span>
        <div>
            <h2>Logística y entrega</h2>
            <p>Estas fechas se reflejan automáticamente en el MSR y en las alertas de materiales.</p>
        </div>
    </div>
    <div class="mat-seccion-cuerpo">
        <div class="mat-grid">
            <div class="campo mat-col-4">
                <label for="proveedor">Proveedor</label>
                <input type="text" id="proveedor" name="proveedor" maxlength="200" value="<?php echo s($material->proveedor ?? ''); ?>" placeholder="Ej: Aceros del Norte">
                <small class="text-muted">Se comparte con «Datos del proveedor» en el MSR: si cambias uno, se actualiza el otro.</small>
            </div>
            <div class="campo mat-col-4">
                <label for="compra">Estado de compra</label>
                <select id="compra" name="compra" data-mat-preview-compra>
                    <?php foreach (\Model\Material::COMPRA as $k => $etq): ?>
                        <option value="<?php echo s($k); ?>"<?php echo $compra === $k ? ' selected' : ''; ?>><?php echo s($etq); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($material->fecha_compra_real): ?><small class="text-muted">Compra real: <?php echo formatear_fecha($material->fecha_compra_real); ?></small><?php endif; ?>
            </div>
            <div class="campo mat-col-4">
                <label for="fecha_compra_prog">Fecha compra de material (prog.)</label>
                <input type="date" id="fecha_compra_prog" name="fecha_compra_prog" value="<?php echo s($material->fecha_compra_prog); ?>" data-mat-preview-fecha="compra">
            </div>
            <div class="campo mat-col-4">
                <label for="fecha_entrega_prog">Fecha de entrega programada</label>
                <input type="date" id="fecha_entrega_prog" name="fecha_entrega_prog" value="<?php echo s($material->fecha_entrega_prog); ?>" data-mat-preview-fecha="entrega">
            </div>
            <div class="campo mat-col-4">
                <label for="fecha_entrega_real">Fecha de entrega real</label>
                <input type="date" id="fecha_entrega_real" name="fecha_entrega_real" value="<?php echo s($material->fecha_entrega_real); ?>" data-mat-preview-fecha="real">
                <small class="text-muted">También se llena con el botón «Entregado» del listado.</small>
            </div>
        </div>
        <div class="mat-linea-entrega" aria-hidden="true">
            <span class="mat-linea-punto<?php echo $material->fecha_compra_prog ? ' activo' : ''; ?>"><i class="fa-solid fa-cart-shopping"></i><small>Compra</small></span>
            <span class="mat-linea-trazo"></span>
            <span class="mat-linea-punto<?php echo $material->fecha_entrega_prog ? ' activo' : ''; ?>"><i class="fa-solid fa-truck"></i><small>Entrega prog.</small></span>
            <span class="mat-linea-trazo"></span>
            <span class="mat-linea-punto<?php echo $material->fecha_entrega_real ? ' activo' : ''; ?>"><i class="fa-solid fa-circle-check"></i><small>Entrega real</small></span>
        </div>
    </div>
</section>
