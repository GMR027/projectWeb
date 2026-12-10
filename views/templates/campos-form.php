<?php
/**
 * Controles de campos personalizados para un formulario.
 * Variables: $cpCampos [id => fila], $cpValores [id => valor], $cpPrefijo ('cp'),
 *            $cpModo ('campo' | 'label'), $cpClaseCampo ('campo').
 */
use Classes\CamposPersonalizados as CP;

$cpPrefijo = $cpPrefijo ?? 'cp';
$cpModo = $cpModo ?? 'campo';
$cpClaseCampo = $cpClaseCampo ?? 'campo';
$cpValores = $cpValores ?? [];
foreach (($cpCampos ?? []) as $cpCampo) {
    $cpId = (int)$cpCampo['id'];
    $cpValor = (string)($cpValores[$cpId] ?? '');
    $cpNombre = $cpPrefijo . '[' . $cpId . ']';
    $cpInputId = 'cp-' . $cpId;
    if ($cpModo === 'label') {
        echo '<label>' . s($cpCampo['nombre']) . ' ' . CP::controlForm($cpCampo, $cpValor, $cpNombre, $cpInputId) . '</label>';
        continue;
    }
    echo '<div class="' . s($cpClaseCampo) . '"><label for="' . s($cpInputId) . '">' . s($cpCampo['nombre']) . '</label>'
        . CP::controlForm($cpCampo, $cpValor, $cpNombre, $cpInputId) . '</div>';
}
