<?php
$rMsg = texto_param($_GET['restriccion'] ?? '');
$rMensajes = [
    'creada' => t('Restricción de obra creada.'),
    'editada' => t('Restricción de obra actualizada.'),
    'resuelta' => t('Restricción de obra resuelta.'),
    'eliminada' => t('Restricción de obra eliminada.'),
];
$urlNuevaRestriccion = '/programa/restricciones/crear?actividad=' . (int)$actividad->id . '&volver=actividad';
if ($esModal) $urlNuevaRestriccion .= '&modal=1&volver_modal=1&tab=restricciones';
?>
<details class="act-seccion act-plegable" id="restricciones" data-act-seccion="restricciones"<?php echo $abrirRestricciones ? ' open' : ''; ?>>
    <summary class="act-seccion-cab">
        <span class="act-seccion-icono" aria-hidden="true"><i class="fa-solid fa-triangle-exclamation"></i></span>
        <span class="act-seccion-txt">
            <h2><?php echo s(t('Restricciones de obra')); ?></h2>
            <small><?php echo s(t('RFI, material, permiso y otros bloqueos')); ?></small>
        </span>
        <span class="act-seccion-meta">
            <span class="act-cuenta<?php echo $restriccionesActivas > 0 ? ' act-nav-cuenta-alerta' : ''; ?>"><?php echo (int)$restriccionesTotal; ?></span>
            <?php if ($restriccionesActivas > 0): ?><span class="act-meta-alerta"><?php echo (int)$restriccionesActivas; ?> <?php echo s($restriccionesActivas === 1 ? t('activa') : t('activas')); ?></span><?php endif; ?>
            <i class="fa-solid fa-chevron-right act-chevron" aria-hidden="true"></i>
        </span>
    </summary>
    <div class="act-seccion-cuerpo">
        <p class="text-muted text-sm"><?php echo s(t('Una restricción de obra es algo que impide o pone en riesgo la actividad. No confundir con el límite de fechas de Programación y avance.')); ?> <?php echo s(t('Las restricciones de una subactividad se ven en la ficha de esa subactividad.')); ?></p>
        <?php if (isset($rMensajes[$rMsg])): ?><div class="alerta alerta-exito" role="status"><?php echo s($rMensajes[$rMsg]); ?></div><?php endif; ?>

        <div class="act-seccion-acciones">
            <a href="<?php echo s($urlNuevaRestriccion); ?>" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> <?php echo s(t('Agregar restricción')); ?>
            </a>
        </div>

        <?php if (empty($restricciones)): ?>
            <p class="text-muted"><?php echo s(t('No hay restricciones de obra registradas.')); ?></p>
        <?php else: ?>
            <div class="tabla-wrapper">
                <table class="tabla">
                    <thead>
                        <tr>
                            <th><?php echo s(t('Tipo')); ?></th>
                            <th><?php echo s(t('Código')); ?></th>
                            <th><?php echo s(t('Descripción')); ?></th>
                            <th><?php echo s(t('Fecha')); ?></th>
                            <th><?php echo s(t('Estado')); ?></th>
                            <th><?php echo s(t('Acciones')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($restricciones as $r): $urlEditarRestriccion = '/programa/restricciones/editar?id=' . (int)$r->id . ($esModal ? '&modal=1&volver_modal=1&tab=restricciones' : ''); ?>
                            <tr>
                                <td><span class="badge" style="background: <?php echo s($r->getTipo()->color); ?>22; color: <?php echo s($r->getTipo()->color); ?>"><?php echo s($r->getTipo()->nombre); ?></span></td>
                                <td class="mono"><?php echo s($r->codigo); ?></td>
                                <td><?php echo s(\Classes\Restricciones::descripcionCompleta($r)); ?></td>
                                <td class="mono"><?php echo s(formatear_fecha($r->fecha)); ?></td>
                                <td><span class="badge-status status-<?php echo s($r->estado); ?>"><?php echo s(ucfirst($r->estado)); ?></span></td>
                                <td class="acciones">
                                    <?php if ($r->estado === 'activa'): ?>
                                        <form class="inline" method="POST" action="/programa/restricciones/resolver">
                                            <input type="hidden" name="id" value="<?php echo s($r->id); ?>">
                                            <input type="hidden" name="volver_ficha" value="1">
                                            <?php if ($esModal): ?><input type="hidden" name="volver_modal" value="1"><?php endif; ?>
                                            <button type="submit" class="btn btn-xs btn-primary"><?php echo s(t('Resolver')); ?></button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="<?php echo s($urlEditarRestriccion); ?>" class="btn btn-xs btn-secondary"><?php echo s(t('Editar')); ?></a>
                                    <form class="inline" method="POST" action="/programa/restricciones/eliminar" data-confirm="<?php echo s(t('¿Eliminar restricción?|La restricción se quitará de la actividad. Esta acción no se puede deshacer.')); ?>">
                                        <input type="hidden" name="id" value="<?php echo s($r->id); ?>">
                                        <input type="hidden" name="volver_ficha" value="1">
                                        <?php if ($esModal): ?><input type="hidden" name="volver_modal" value="1"><?php endif; ?>
                                        <button type="submit" class="btn btn-xs btn-danger" title="<?php echo s(t('Eliminar restricción')); ?>" aria-label="<?php echo s(t('Eliminar restricción')); ?>">✕</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</details>
