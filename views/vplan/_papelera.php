<?php
// Papelera del Vplan: láminas y Vplan eliminados en los últimos 30 días. Variables: $proyecto, $papelera (Classes\VplanPapelera::lista)
if (!$papelera) return;
$boton = function (array $x, string $accion, string $icono, string $texto, string $clase, string $confirma = '') use ($proyecto) { ?>
    <form method="POST" action="/vplan/papelera"<?php echo $confirma !== '' ? ' data-confirm="' . s($confirma) . '"' : ''; ?>>
        <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>"><input type="hidden" name="accion" value="<?php echo $accion; ?>">
        <input type="hidden" name="tipo" value="<?php echo s($x['tipo']); ?>"><input type="hidden" name="id" value="<?php echo (int)$x['id']; ?>">
        <button type="submit" class="btn btn-sm <?php echo $clase; ?>"><i class="fa-solid <?php echo $icono; ?>"></i> <?php echo s(t($texto)); ?></button>
    </form>
<?php };
?>
<details class="card vp-papelera" id="vp-papelera"<?php echo !empty($_GET['papelera']) ? ' open' : ''; ?>>
    <summary><i class="fa-solid fa-trash-can" aria-hidden="true"></i> <b><?php echo s(t('Papelera')); ?></b> <span class="vp-chip-meta"><?php echo count($papelera); ?></span>
        <small class="text-muted"><?php echo s(t('Lo eliminado se conserva 30 días')); ?></small></summary>
    <ul class="vp-papelera-lista">
        <?php foreach ($papelera as $x): ?>
        <li>
            <span class="vp-papelera-img"><?php if ($x['img']): ?><img src="/uploads/vplan/<?php echo s($x['img']); ?>" alt="" loading="lazy"><?php else: ?><i class="fa-solid <?php echo $x['tipo'] === 'paquete' ? 'fa-folder' : 'fa-sheet-plastic'; ?>" aria-hidden="true"></i><?php endif; ?></span>
            <span class="vp-papelera-txt"><b><?php echo s($x['nombre']); ?></b>
                <small class="text-muted"><?php echo $x['tipo'] === 'paquete' ? 'Vplan · ' . (int)$x['laminas'] . ' ' . s(t('láminas')) : s(t('Lámina')); ?> · <?php echo s(date('d/m/Y H:i', strtotime($x['en']))); ?><?php echo $x['por'] !== '' ? ' · ' . s($x['por']) : ''; ?> · <?php echo s(t('Días restantes')); ?>: <?php echo (int)$x['dias']; ?></small></span>
            <span class="vp-papelera-acc">
                <?php $boton($x, 'restaurar', 'fa-rotate-left', 'Restaurar', 'btn-primary'); ?>
                <?php $boton($x, 'borrar', 'fa-xmark', 'Borrar', 'btn-ghost', '¿Borrar para siempre?|«' . str_replace('|', '/', $x['nombre']) . '» se borra con sus imágenes y marcas. Esto no se puede deshacer.|Sí, borrar'); ?>
            </span>
        </li>
        <?php endforeach; ?>
    </ul>
    <form method="POST" action="/vplan/papelera" class="vp-papelera-vaciar" data-confirm="¿Vaciar la papelera?|Se borra para siempre todo lo que hay en ella. Esto no se puede deshacer.|Sí, vaciar">
        <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>"><input type="hidden" name="accion" value="vaciar">
        <button type="submit" class="btn btn-sm btn-ghost"><i class="fa-solid fa-broom"></i> <?php echo s(t('Vaciar papelera')); ?></button>
    </form>
</details>
