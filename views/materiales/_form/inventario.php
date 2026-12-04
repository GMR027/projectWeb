<?php
$cantidad = $material->cantidad !== null && $material->cantidad !== '' ? rtrim(rtrim((string)$material->cantidad, '0'), '.') : '';
$costo = $material->costo_unitario !== null && $material->costo_unitario !== '' ? (string)$material->costo_unitario : '';
?>
<section class="mat-seccion" id="inventario">
    <div class="mat-seccion-cab">
        <span class="mat-seccion-icono"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i></span>
        <div>
            <h2>Inventario y costo</h2>
            <p>Cantidad estimada, control de almacén y costo para el parte diario.</p>
        </div>
    </div>
    <div class="mat-seccion-cuerpo">
        <div class="mat-grid">
            <div class="campo mat-col-3">
                <label for="cantidad">Cantidad</label>
                <input type="number" id="cantidad" name="cantidad" min="0" step="0.01" value="<?php echo s($cantidad); ?>" placeholder="0.00" data-mat-numero>
            </div>
            <div class="campo mat-col-3">
                <label for="unidad">Unidad</label>
                <input type="text" id="unidad" name="unidad" maxlength="30" value="<?php echo s($material->unidad); ?>" placeholder="pza, m, kg…">
            </div>
            <div class="campo mat-col-3">
                <label for="stock_minimo">Existencia mínima</label>
                <input type="number" id="stock_minimo" name="stock_minimo" min="0" step="0.001" value="<?php echo s($material->stock_minimo ?? 0); ?>" placeholder="Aviso de almacén">
                <small class="text-muted">Aviso cuando baje de aquí.</small>
            </div>
            <div class="campo mat-col-3">
                <label for="costo_unitario">Costo unitario</label>
                <div class="mat-input-prefijo">
                    <span>$</span>
                    <input type="number" id="costo_unitario" name="costo_unitario" min="0" step="0.01" value="<?php echo s($costo); ?>" placeholder="0.00" data-mat-numero>
                </div>
                <small class="text-muted">Para el costo del parte diario.</small>
            </div>
        </div>
    </div>
</section>
