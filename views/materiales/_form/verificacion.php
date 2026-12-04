<?php
$verif = $verificacion ?? null;
$inteligentes = $inteligentes ?? false;
$vigente = $verif && \Classes\MaterialesInteligentes::vigente($verif, $material);
?>
<details class="mat-verificacion"<?php echo $verif ? ' open' : ''; ?>>
    <summary>
        <span class="mat-verificacion-icono"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i></span>
        <span class="mat-verificacion-txt">
            <strong>Materiales inteligentes</strong>
            <small><?php echo $verif ? ($vigente ? 'Verificación vigente' : 'El material cambió después de la verificación') : 'Verificación pendiente'; ?></small>
        </span>
        <?php echo \Classes\MaterialesInteligentes::badge($verif, $vigente, $inteligentes); ?>
        <i class="fa-solid fa-chevron-down mat-verificacion-flecha" aria-hidden="true"></i>
    </summary>
    <div class="mat-verificacion-cuerpo">
        <?php if (!$verif): ?>
            <p class="text-muted">Materiales inteligentes está activo: al guardar, la app de escritorio comparará este material con la normativa y especificaciones del proyecto y aquí aparecerá el resultado. Esta información solo se escribe desde la app de escritorio.</p>
        <?php else: ?>
            <p><?php echo s($verif['resumen']); ?></p>
            <?php if (!$vigente): ?><p class="text-muted"><small>El material cambió después de esta verificación; se volverá a verificar desde la app de escritorio.</small></p><?php endif; ?>
            <?php if ($verif['info']['motivos']): ?>
                <strong>Motivos</strong>
                <ul><?php foreach ($verif['info']['motivos'] as $t): ?><li><?php echo s($t); ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <?php if ($verif['info']['requisitos']): ?>
                <strong>Requisitos aplicables</strong>
                <ul><?php foreach ($verif['info']['requisitos'] as $q): ?>
                    <li><?php echo $q['cumple'] === true ? '✔' : ($q['cumple'] === false ? '✘' : '•'); ?> <?php echo s($q['requisito']); ?>
                        <small class="text-muted">— <?php echo s($q['documento']); ?><?php echo $q['clausula'] !== '' ? ' · ' . s($q['clausula']) : ''; ?> · pág. <?php echo (int)$q['pagina']; ?></small></li>
                <?php endforeach; ?></ul>
            <?php endif; ?>
            <small class="text-muted">Verificado el <?php echo s(formatear_fecha(substr((string)$verif['verificado'], 0, 10))); ?><?php echo $verif['modelo'] !== '' ? ' con ' . s($verif['modelo']) : ''; ?>.</small>
        <?php endif; ?>
    </div>
</details>
