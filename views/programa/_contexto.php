<?php
/**
 * Barra «Estás en…»: aparece tras actualizar una fila y sobrevive a la recarga.
 * La construye ProgramaController::contextoActividad() con datos de TODAS las filas,
 * para poder avisar cuando los filtros actuales ocultan la actividad.
 */
$ctx = $contextoActividad ?? null;
if (empty($ctx)) return;
$visible = !empty($ctx['visible']);
$partida = trim((string)($ctx['partida_codigo'] ?? '') . ' · ' . (string)($ctx['partida_nombre'] ?? ''), ' ·');
$partida = preg_replace('/\s*·\s*$/', '', $partida);
?>
<div class="prg-contexto<?php echo $visible ? '' : ' prg-contexto-oculto'; ?>" id="prg-contexto"
     data-foco="<?php echo s($ctx['foco']); ?>" data-visible="<?php echo $visible ? '1' : '0'; ?>">
    <span class="prg-contexto-pin" aria-hidden="true"><i class="fa-solid fa-location-dot"></i></span>
    <div class="prg-contexto-txt">
        <span class="prg-contexto-eyebrow"><?php echo s(t('Estás en')); ?></span>
        <div class="prg-contexto-fila">
            <?php if ($partida !== ''): ?><span class="prg-contexto-partida" title="<?php echo s($partida); ?>"><?php echo s($partida); ?></span><?php endif; ?>
            <span class="prg-contexto-actividad"><span class="mono"><?php echo s($ctx['codigo']); ?></span> <?php echo s($ctx['nombre']); ?></span>
        </div>
        <span class="prg-contexto-motivo">
            <i class="fa-solid <?php echo $visible ? 'fa-circle-check' : 'fa-filter-circle-xmark'; ?>" aria-hidden="true"></i>
            <?php echo s($ctx['motivo']); ?>
            <?php if (!$visible): ?><span class="prg-contexto-sep">·</span> <?php echo s(t('No coincide con los filtros actuales')); ?><?php endif; ?>
        </span>
    </div>
    <div class="prg-contexto-acciones">
        <?php if ($visible): ?>
            <button type="button" class="btn btn-ghost btn-sm" data-prg-contexto-ir>
                <i class="fa-solid fa-crosshairs" aria-hidden="true"></i> <?php echo s(t('Ver fila')); ?>
            </button>
        <?php else: ?>
            <a class="btn btn-secondary btn-sm" href="<?php echo s($ctx['mostrar_url']); ?>">
                <i class="fa-solid fa-eye" aria-hidden="true"></i> <?php echo s(t('Mostrar')); ?>
            </a>
        <?php endif; ?>
        <?php if (!empty($ctx['editar_url'])): ?>
            <a class="btn btn-ghost btn-sm hide-m" href="<?php echo s($ctx['editar_url']); ?>">
                <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> <?php echo s(t('Abrir')); ?>
            </a>
        <?php endif; ?>
        <button type="button" class="btn btn-ghost btn-sm prg-contexto-x" data-prg-contexto-cerrar
                aria-label="<?php echo s(t('Cerrar el contexto')); ?>" title="<?php echo s(t('Cerrar el contexto')); ?>">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>
</div>
