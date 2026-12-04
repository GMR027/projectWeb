<?php
$catalogo = $catalogoEspecialidades ?? \Model\Especialidad::nombres((int)$proyecto->id);
$cantidad = $material->cantidad !== null && $material->cantidad !== '' ? rtrim(rtrim((string)$material->cantidad, '0'), '.') : '';
$costo = $material->costo_unitario !== null && $material->costo_unitario !== '' ? (string)$material->costo_unitario : '';
$compra = $material->compra ?: 'pendiente';
?>
<div class="mat-ficha mat-modal" data-mat-modal>
    <form id="form-material-modal" class="formulario mat-modal-form" method="POST" action="/materiales/crear?proyecto=<?php echo (int)$proyecto->id; ?>&amp;modal=1" enctype="multipart/form-data" data-mat-form>
        <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>">
        <div class="ventana-cuerpo mat-modal-cuerpo">
            <div class="mat-modal-contexto">
                <span class="mat-chip"><i class="fa-solid fa-building" aria-hidden="true"></i> <?php echo s($proyecto->nombre); ?></span>
                <span class="mat-modal-nota">Completa lo esencial; la ficha técnica, las especificaciones y la normativa se agregan en la ficha completa.</span>
            </div>

            <div class="mat-modal-grid">
                <section class="mat-mini-seccion">
                    <div class="mat-mini-cab"><span><i class="fa-solid fa-circle-info" aria-hidden="true"></i></span><h3>Identificación</h3></div>
                    <div class="campo">
                        <label for="nombre_base">Nombre del material (base) <b aria-hidden="true">*</b></label>
                        <input type="text" id="nombre_base" name="nombre_base" maxlength="255" value="<?php echo s($material->nombreBase()); ?>" placeholder="Ej: Tubería conduit galvanizada" required>
                    </div>
                    <div class="mat-modal-doble">
                        <div class="campo">
                            <label for="marca">Marca</label>
                            <input type="text" id="marca" name="marca" maxlength="100" value="<?php echo s($material->marca); ?>" placeholder="Opcional">
                        </div>
                        <div class="campo">
                            <label for="modelo">Modelo o tipo</label>
                            <input type="text" id="modelo" name="modelo" maxlength="100" value="<?php echo s($material->modelo); ?>" placeholder="Opcional">
                        </div>
                    </div>
                    <div class="campo">
                        <label for="valor_extra">Valor extra</label>
                        <input type="text" id="valor_extra" name="valor_extra" maxlength="150" value="<?php echo s($material->valor_extra); ?>" placeholder="Dimensiones, capacidad, potencia…">
                    </div>
                    <div class="mat-nombre-caja mat-nombre-caja-mini">
                        <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
                        <strong id="nombre-previo" data-mat-nombre-previo aria-live="polite"><?php echo s($material->nombre ?: '—'); ?></strong>
                    </div>
                    <div class="mat-modal-doble">
                        <div class="campo">
                            <label for="referencia">Referencia</label>
                            <input type="text" id="referencia" name="referencia" value="<?php echo s($material->referencia); ?>" class="mono" placeholder="Spec Number">
                        </div>
                        <div class="campo">
                            <label for="especialidad">Especialidad</label>
                            <select id="especialidad" name="especialidad">
                                <option value="">— Sin especialidad —</option>
                                <?php foreach ($catalogo as $e): ?>
                                    <option value="<?php echo s($e); ?>"<?php echo $material->especialidad === $e ? ' selected' : ''; ?>><?php echo s($e); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </section>

                <section class="mat-mini-seccion">
                    <div class="mat-mini-cab"><span><i class="fa-solid fa-truck-ramp-box" aria-hidden="true"></i></span><h3>Compra y entrega</h3></div>
                    <div class="mat-modal-doble">
                        <div class="campo">
                            <label for="cantidad">Cantidad</label>
                            <input type="number" id="cantidad" name="cantidad" min="0" step="0.01" value="<?php echo s($cantidad); ?>" placeholder="0.00">
                        </div>
                        <div class="campo">
                            <label for="unidad">Unidad</label>
                            <input type="text" id="unidad" name="unidad" maxlength="30" value="<?php echo s($material->unidad); ?>" placeholder="pza, m, kg…">
                        </div>
                    </div>
                    <div class="mat-modal-doble">
                        <div class="campo">
                            <label for="costo_unitario">Costo unitario</label>
                            <div class="mat-input-prefijo">
                                <span>$</span>
                                <input type="number" id="costo_unitario" name="costo_unitario" min="0" step="0.01" value="<?php echo s($costo); ?>" placeholder="0.00">
                            </div>
                        </div>
                        <div class="campo">
                            <label for="compra">Compra</label>
                            <select id="compra" name="compra">
                                <?php foreach (\Model\Material::COMPRA as $k => $etq): ?>
                                    <option value="<?php echo s($k); ?>"<?php echo $compra === $k ? ' selected' : ''; ?>><?php echo s($etq); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mat-modal-doble">
                        <div class="campo">
                            <label for="fecha_compra_prog">Fecha compra (prog.)</label>
                            <input type="date" id="fecha_compra_prog" name="fecha_compra_prog" value="<?php echo s($material->fecha_compra_prog); ?>">
                        </div>
                        <div class="campo">
                            <label for="fecha_entrega_prog">Entrega programada</label>
                            <input type="date" id="fecha_entrega_prog" name="fecha_entrega_prog" value="<?php echo s($material->fecha_entrega_prog); ?>">
                        </div>
                    </div>
                    <div class="campo">
                        <label>Imagen <span class="text-muted">(opcional)</span></label>
                        <div class="mat-drop mat-drop-mini">
                            <input type="file" id="imagen" name="imagen" accept="image/*">
                            <label for="imagen" class="mat-drop-label">
                                <span class="mat-drop-icono"><i class="fa-regular fa-image" aria-hidden="true"></i></span>
                                <span class="mat-drop-txt"><strong>Subir una imagen</strong><small>JPG, PNG, WebP o GIF</small></span>
                            </label>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <footer class="ventana-pie mat-modal-pie">
            <button type="button" class="btn btn-ghost" data-cerrar-modal>Cancelar</button>
            <button type="submit" name="destino" value="ficha" class="btn btn-secondary"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i> Crear y completar ficha</button>
            <button type="submit" name="destino" value="catalogo" class="btn btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Crear material</button>
        </footer>
    </form>
</div>
<script src="/vendor/materiales.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/materiales.js'); ?>"></script>
