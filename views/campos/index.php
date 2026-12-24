<?php
/** Campos personalizados del proyecto. Variables: $proyecto, $campos [id => fila], $error, $ok, $sync */
use Classes\CamposPersonalizados as CP;
use Classes\ListaDiseno;

$pid = (int)$proyecto->id;
$sync = (int)($sync ?? 0);
$rutas = ['actividad' => '/programa', 'punch' => '/punch', 'submittal' => '/submittals', 'bitacora' => '/bitacora', 'reporte' => '/reportes'];
$herr = ['actividad' => 'programa', 'punch' => 'punch', 'submittal' => 'submittals', 'bitacora' => 'bitacora', 'reporte' => 'reportes'];
$enLookahead = ['actividad' => 'lookahead'];
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-tags"></i> <?php echo s(t('Campos personalizados')); ?></h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · agrega tus propios datos («Nivel», «Frente», «Torre»…) a las herramientas; salen como columnas, se editan en la lista y en las fichas, y sirven para filtrar y agrupar. Cada campo puede llevar <strong>color en su título</strong> (fondo del encabezado), como en el MSR.</p>
    </div>
    <?php if ($campos): ?>
    <div class="la-controles">
        <form method="POST" action="/campos/sincronizar" data-confirm="¿Aplicar a las listas?|Agrega a los diseños guardados los campos que ya existen y no se estaban mostrando. No cambia los valores capturados.|Aplicar">
            <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
            <button type="submit" class="btn btn-ghost"><i class="fa-solid fa-table-columns"></i> <?php echo s(t('Aplicar a las listas')); ?></button>
        </form>
    </div>
    <?php endif; ?>
</div>
<?php if ($error !== ''): ?><div class="alerta alerta-error"><?php echo s($error); ?></div><?php elseif ($ok !== ''): ?><div class="alerta alerta-exito"><?php echo s(t('Listo.')); ?></div><?php endif; ?>
<?php if ($sync > 0): ?><div class="alerta alerta-exito"><?php echo s(sprintf(t('Se agregaron %d campos a las listas.'), $sync)); ?></div><?php endif; ?>

<?php foreach (CP::ENTIDADES as $ent => $etq): $lista = array_filter($campos, fn($c) => $c['entidad'] === $ent); ?>
<section class="card cp-seccion">
    <h3><?php echo s($etq); ?> <small class="text-muted">· <?php echo count($lista); ?> de <?php echo CP::MAX_POR_ENTIDAD; ?></small></h3>
    <?php if ($ent === 'actividad'): ?>
        <p class="text-muted text-sm"><?php echo s(t('Estos campos se comparten entre el Programa y el Lookahead: salen como columnas, filtros y en el PDF/Excel del Lookahead.')); ?></p>
    <?php endif; ?>
    <?php if (!$lista): ?><p class="text-muted"><?php echo s(t('Sin campos todavía.')); ?></p><?php endif; ?>
    <?php foreach ($lista as $c): $col = \Classes\Color::normalizar((string)($c['color'] ?? '')) ?? ''; ?>
        <form method="POST" action="/campos/guardar" class="cp-fila">
            <input type="hidden" name="proyecto" value="<?php echo $pid; ?>"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
            <input type="text" name="nombre" value="<?php echo s($c['nombre']); ?>" maxlength="60" required aria-label="Nombre">
            <select name="tipo" aria-label="Tipo"><?php foreach (CP::TIPOS as $k => $n): ?><option value="<?php echo $k; ?>"<?php echo $c['tipo'] === $k ? ' selected' : ''; ?>><?php echo s($n); ?></option><?php endforeach; ?></select>
            <textarea name="opciones" rows="2" placeholder="Una opción por línea" aria-label="Opciones"<?php echo $c['tipo'] === 'lista' ? '' : ' hidden'; ?>><?php echo s(implode("\n", $c['opciones'])); ?></textarea>
            <label class="cp-color-campo" title="Color del título del campo (fondo del encabezado, como en el MSR)"><input type="color" name="color" value="<?php echo s($col ?: '#1e3a5f'); ?>" aria-label="Color del título del campo"><span>Color del título</span></label>
            <label class="cp-sin-color"><input type="checkbox" name="sin_color" value="1"<?php echo $col === '' ? ' checked' : ''; ?>> Sin color</label>
            <button type="submit" class="btn btn-sm btn-primary"><?php echo s(t('Guardar')); ?></button>
            <button type="submit" formaction="/campos/eliminar" class="btn btn-sm btn-danger" formnovalidate data-confirm="¿Eliminar «<?php echo s($c['nombre']); ?>»?|Se borran también los valores guardados en todos los registros.">✕</button>
        </form>
    <?php endforeach; ?>
    <?php if (count($lista) < CP::MAX_POR_ENTIDAD): ?>
        <form method="POST" action="/campos/guardar" class="cp-fila cp-nuevo">
            <input type="hidden" name="proyecto" value="<?php echo $pid; ?>"><input type="hidden" name="entidad" value="<?php echo s($ent); ?>">
            <input type="text" name="nombre" maxlength="60" placeholder="Nuevo campo (ej. Nivel)" required aria-label="Nombre del nuevo campo">
            <select name="tipo" aria-label="Tipo"><?php foreach (CP::TIPOS as $k => $n): ?><option value="<?php echo $k; ?>"><?php echo s($n); ?></option><?php endforeach; ?></select>
            <textarea name="opciones" rows="2" placeholder="Una opción por línea" aria-label="Opciones" hidden></textarea>
            <label class="cp-color-campo" title="Color del título del campo (fondo del encabezado, como en el MSR)"><input type="color" name="color" value="#1e3a5f" aria-label="Color del título del campo"><span>Color del título</span></label>
            <label class="cp-sin-color"><input type="checkbox" name="sin_color" value="1" checked> Sin color</label>
            <button type="submit" class="btn btn-sm btn-primary"><?php echo s(t('+ Agregar')); ?></button>
        </form>
    <?php endif; ?>
    <p class="text-sm text-muted"><?php echo s(t('Ver en')); ?> <a href="<?php echo $rutas[$ent]; ?>?proyecto=<?php echo $pid; ?>"><?php echo s($etq); ?></a>
        <?php if (!empty($enLookahead[$ent])): ?> · <a href="/lookahead?proyecto=<?php echo $pid; ?>">Lookahead</a><?php endif; ?>
        <?php if ($ent === 'actividad'): ?>
            · <a href="/programa/diseno?proyecto=<?php echo $pid; ?>"><?php echo s(t('Diseñar columnas (Programa)')); ?></a>
            · <a href="/lista/diseno?proyecto=<?php echo $pid; ?>&herramienta=lookahead"><?php echo s(t('Diseñar columnas (Lookahead)')); ?></a>
        <?php elseif ($lista): ?> · <a href="/lista/diseno?proyecto=<?php echo $pid; ?>&herramienta=<?php echo $herr[$ent]; ?>"><?php echo s(t('Diseñar columnas')); ?></a><?php endif; ?></p>
</section>
<?php endforeach; ?>
<script>
document.querySelectorAll('.cp-fila').forEach((f) => {
    const tipo = f.querySelector('select[name=tipo]'), ops = f.querySelector('textarea');
    const ver = () => { ops.hidden = tipo.value !== 'lista'; ops.required = tipo.value === 'lista'; };
    tipo.addEventListener('change', ver); ver();
    const color = f.querySelector('input[name=color]'), sin = f.querySelector('input[name=sin_color]');
    if (color && sin) {
        const verColor = () => color.classList.toggle('cp-color-apagado', sin.checked);
        const quitarSin = () => { if (sin.checked) { sin.checked = false; verColor(); } };
        sin.addEventListener('change', verColor);
        color.addEventListener('input', quitarSin);
        color.addEventListener('change', quitarSin);
        verColor();
    }
});
</script>
