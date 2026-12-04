<?php
$filaAtributo = function ($a = null, bool $esPlantilla = false) {
    $id = $a ? (int)$a->id : '';
    $tipo = $a ? $a->tipo : 'norma';
    ob_start(); ?>
    <tr class="mat-atributo" data-mat-atributo>
        <td data-label="Tipo">
            <input type="hidden" name="atributo_id[]" value="<?php echo $id; ?>">
            <select name="atributo_tipo[]" aria-label="Tipo">
                <?php foreach (\Model\MaterialAtributo::TIPOS as $k => $t): ?><option value="<?php echo $k; ?>"<?php echo $tipo === $k ? ' selected' : ''; ?>><?php echo s($t); ?></option><?php endforeach; ?>
            </select>
        </td>
        <td data-label="Código"><input type="text" name="atributo_codigo[]" maxlength="80" value="<?php echo s($a->codigo ?? ''); ?>" placeholder="NOM-063"></td>
        <td data-label="Nombre / descripción"><input type="text" name="atributo_titulo[]" maxlength="200" value="<?php echo s($a->titulo ?? ''); ?>" placeholder="Nombre o descripción"></td>
        <td data-label="Valor"><input type="text" name="atributo_valor[]" maxlength="200" value="<?php echo s($a->valor ?? ''); ?>" placeholder="600"></td>
        <td data-label="Unidad"><input type="text" name="atributo_unidad[]" maxlength="30" value="<?php echo s($a->unidad ?? ''); ?>" placeholder="V"></td>
        <td data-label="Emisor"><input type="text" name="atributo_emisor[]" maxlength="120" value="<?php echo s($a->emisor ?? ''); ?>" placeholder="NOM, UL…"></td>
        <td data-label="Fuente"><input type="text" name="atributo_fuente[]" maxlength="500" value="<?php echo s($a->fuente_url ?? ''); ?>" placeholder="https://…"></td>
        <td data-label="Notas"><input type="text" name="atributo_notas[]" maxlength="500" value="<?php echo s($a->notas ?? ''); ?>" placeholder="Opcional"></td>
        <td class="centro" data-label="Quitar">
            <?php if ($a && !$esPlantilla): ?>
                <label class="mat-quitar-check" title="Quitar al guardar"><input type="checkbox" name="atributo_quitar[]" value="<?php echo $id; ?>" aria-label="Quitar atributo"> <span>Quitar</span></label>
            <?php else: ?>
                <button type="button" class="btn btn-ghost btn-sm" data-mat-quitar-atributo aria-label="Quitar fila" title="Quitar fila"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            <?php endif; ?>
        </td>
    </tr>
    <?php return ob_get_clean();
};
?>
<section class="mat-seccion" id="especificaciones">
    <div class="mat-seccion-cab">
        <span class="mat-seccion-icono"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span>
        <div>
            <h2>Normas, certificaciones y especificaciones</h2>
            <p>La búsqueda de normativa usa estos datos, la marca, el modelo, la referencia y el certificado para encontrar las cláusulas que de verdad aplican.</p>
        </div>
        <button type="button" class="btn btn-ghost btn-sm mat-seccion-accion" id="mat-atributo-agregar"><i class="fa-solid fa-plus" aria-hidden="true"></i> Agregar especificación</button>
    </div>
    <div class="mat-seccion-cuerpo">
        <div class="tabla-wrapper mat-atributos-wrap">
            <table class="tabla tabla-atributos" id="mat-atributos">
                <thead>
                    <tr><th>Tipo</th><th>Código</th><th>Nombre / descripción</th><th>Valor</th><th>Unidad</th><th>Emisor</th><th>Fuente</th><th>Notas</th><th>Quitar</th></tr>
                </thead>
                <tbody data-mat-atributos-cuerpo>
                    <?php foreach ($atributos as $a) echo $filaAtributo($a); ?>
                    <?php echo $filaAtributo(); echo $filaAtributo(); ?>
                </tbody>
            </table>
        </div>
        <p class="mat-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Completa solo lo que aplique. Las filas vacías se omiten al guardar.</p>
        <template id="mat-atributo-plantilla"><?php echo $filaAtributo(null, true); ?></template>
    </div>
</section>
