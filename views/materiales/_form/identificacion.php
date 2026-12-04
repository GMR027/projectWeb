<?php
$catalogo = $catalogoEspecialidades;
if ($material->especialidad && !in_array($material->especialidad, $catalogo, true)) $catalogo[] = $material->especialidad;
?>
<section class="mat-seccion" id="identificacion">
    <div class="mat-seccion-cab">
        <span class="mat-seccion-icono"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></span>
        <div>
            <h2>Identificación</h2>
            <p>El nombre se arma con estos datos y es el que verás en el catálogo, el MSR y los submittals.</p>
        </div>
    </div>
    <div class="mat-seccion-cuerpo">
        <div class="mat-grid">
            <div class="campo mat-col-8">
                <label for="nombre_base">Nombre del material (base) <b aria-hidden="true">*</b></label>
                <input type="text" id="nombre_base" name="nombre_base" maxlength="255" value="<?php echo s($material->nombreBase()); ?>" placeholder="Ej: Tubería conduit galvanizada" required>
            </div>
            <div class="campo mat-col-4">
                <label for="marca">Marca</label>
                <input type="text" id="marca" name="marca" maxlength="100" value="<?php echo s($material->marca); ?>" placeholder="Opcional">
            </div>
            <div class="campo mat-col-4">
                <label for="modelo">Modelo o tipo</label>
                <input type="text" id="modelo" name="modelo" maxlength="100" value="<?php echo s($material->modelo); ?>" placeholder="Opcional">
            </div>
            <div class="campo mat-col-4">
                <label for="valor_extra">Valor extra</label>
                <input type="text" id="valor_extra" name="valor_extra" maxlength="150" value="<?php echo s($material->valor_extra); ?>" placeholder="Dimensiones, capacidad, potencia…">
            </div>
            <div class="campo mat-col-4">
                <label for="referencia">Referencia (Spec Number)</label>
                <input type="text" id="referencia" name="referencia" value="<?php echo s($material->referencia); ?>" class="mono" placeholder="Opcional">
            </div>
            <div class="campo mat-col-4">
                <label for="especialidad">Especialidad</label>
                <select id="especialidad" name="especialidad">
                    <option value="">— Sin especialidad —</option>
                    <?php foreach ($catalogo as $e): ?>
                        <option value="<?php echo s($e); ?>"<?php echo $material->especialidad === $e ? ' selected' : ''; ?>><?php echo s($e); ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted"><a href="/especialidades?proyecto=<?php echo (int)$proyecto->id; ?>">Administrar especialidades</a></small>
            </div>
            <div class="campo mat-col-12">
                <label>Nombre completo</label>
                <div class="mat-nombre-caja">
                    <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
                    <strong id="nombre-previo" data-mat-nombre-previo aria-live="polite"><?php echo s($material->nombre ?: '—'); ?></strong>
                </div>
                <small class="text-muted">Se arma solo uniendo nombre, marca, modelo y valor extra; los que dejes vacíos se omiten.</small>
            </div>
        </div>
    </div>
</section>
