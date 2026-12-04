<?php $tieneImagen = !empty($material->imagen); $tieneFicha = !empty($material->ficha_tecnica); ?>
<section class="mat-seccion" id="documentos">
    <div class="mat-seccion-cab">
        <span class="mat-seccion-icono"><i class="fa-solid fa-paperclip" aria-hidden="true"></i></span>
        <div>
            <h2>Documentos y cumplimiento</h2>
            <p>Respaldo visual y técnico del material. La imagen se guarda en miniatura.</p>
        </div>
    </div>
    <div class="mat-seccion-cuerpo">
        <div class="mat-grid">
            <div class="campo mat-col-6">
                <label for="certificado_calidad">Certificado de calidad</label>
                <input type="text" id="certificado_calidad" name="certificado_calidad" maxlength="255" value="<?php echo s($material->certificado_calidad); ?>" placeholder="Número o referencia del certificado">
            </div>
            <div class="campo mat-col-6">
                <label for="link_web">Link web</label>
                <input type="url" id="link_web" name="link_web" value="<?php echo s($material->link_web); ?>" placeholder="https://…">
            </div>

            <div class="campo mat-col-6">
                <label>Imagen del material</label>
                <div class="mat-drop<?php echo $tieneImagen ? ' tiene-archivo' : ''; ?>" data-mat-drop="imagen">
                    <input type="file" id="imagen" name="imagen" accept="image/*">
                    <label for="imagen" class="mat-drop-label">
                        <span class="mat-drop-icono"><i class="fa-regular fa-image" aria-hidden="true"></i></span>
                        <span class="mat-drop-txt">
                            <strong><?php echo $tieneImagen ? 'Reemplazar imagen' : 'Subir una imagen'; ?></strong>
                            <small>JPG, PNG, WebP o GIF · se guarda en miniatura</small>
                        </span>
                    </label>
                    <?php if ($tieneImagen): ?>
                        <div class="mat-archivo-actual">
                            <img class="mat-thumb" src="/uploads/materiales/<?php echo s($material->imagen); ?>" alt="">
                            <label class="text-sm"><input type="checkbox" name="quitar_imagen" value="1"> Quitar imagen</label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="campo mat-col-6">
                <label>Ficha técnica (PDF)</label>
                <div class="mat-drop<?php echo $tieneFicha ? ' tiene-archivo' : ''; ?>" data-mat-drop="ficha">
                    <input type="file" id="ficha_tecnica" name="ficha_tecnica" accept="application/pdf">
                    <label for="ficha_tecnica" class="mat-drop-label">
                        <span class="mat-drop-icono"><i class="fa-regular fa-file-pdf" aria-hidden="true"></i></span>
                        <span class="mat-drop-txt">
                            <strong><?php echo $tieneFicha ? 'Reemplazar ficha técnica' : 'Subir ficha técnica'; ?></strong>
                            <small>PDF de máximo 20 MB · se guarda como nombre-del-material-especialidad.pdf</small>
                        </span>
                    </label>
                    <?php if ($tieneFicha): ?>
                        <div class="mat-archivo-actual">
                            <a href="/materiales/ficha?id=<?php echo (int)$material->id; ?>" target="_blank" class="mat-archivo-link"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i> <?php echo s($material->ficha_tecnica); ?></a>
                            <label class="text-sm"><input type="checkbox" name="quitar_ficha" value="1"> Quitar ficha</label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>
