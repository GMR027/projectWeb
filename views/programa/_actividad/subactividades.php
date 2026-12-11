<?php
$totalSub = count($subactividades ?? []);
$promedioSub = $totalSub ? \Model\Subactividad::promedio(array_map(fn($x) => (int)$x->progreso, $subactividades)) : 0;
$hojaSub = $hojaSubactividades ?? null;
$hojaVersion = $hojaSub ? (string)$hojaSub->actualizado : '';
?>
<details class="act-seccion act-plegable" id="subactividades" data-act-seccion="subactividades"<?php echo $abrirSubactividades ? ' open' : ''; ?>>
    <summary class="act-seccion-cab">
        <span class="act-seccion-icono" aria-hidden="true"><i class="fa-solid fa-diagram-project"></i></span>
        <span class="act-seccion-txt">
            <h2><?php echo s(t('Subactividades')); ?></h2>
            <small><?php echo s(t('Partes con avance propio; la actividad es el resumen')); ?></small>
        </span>
        <span class="act-seccion-meta">
            <span class="act-cuenta"><?php echo (int)$totalSub; ?></span>
            <?php if ($totalSub): ?><span class="act-meta-importe"><?php echo (int)$promedioSub; ?>%</span><?php endif; ?>
            <i class="fa-solid fa-chevron-right act-chevron" aria-hidden="true"></i>
        </span>
    </summary>
    <div class="act-seccion-cuerpo">
        <p class="text-muted text-sm"><?php echo s(t('Divide la actividad en partes con su propio avance. Si hay subactividades, el progreso y las fechas de la actividad se calculan de ellas.')); ?></p>

        <?php if ($subEstado === 'creada'): ?><div class="alerta alerta-exito" role="status"><?php echo s(t('Subactividad agregada.')); ?></div><?php endif; ?>
        <?php if ($subEstado === 'editada'): ?><div class="alerta alerta-exito" role="status"><?php echo s(t('Subactividades guardadas y avance de la actividad recalculado.')); ?></div><?php endif; ?>
        <?php if ($subEstado === 'eliminada'): ?><div class="alerta alerta-exito" role="status"><?php echo s(t('Subactividad eliminada.')); ?></div><?php endif; ?>
        <?php if ($subEstado === 'desvinculada'): ?><div class="alerta alerta-exito" role="status"><?php echo s(t('Tabla desvinculada. Se conserva como una tabla normal de SheetFlow.')); ?></div><?php endif; ?>
        <?php if ($subError !== ''): ?><div class="alerta alerta-error" role="alert"><?php echo s($subError); ?></div><?php endif; ?>

        <div class="act-sheetflow">
            <?php if ($hojaSub): ?>
                <span class="badge" style="background:rgba(0,180,216,.12);color:var(--secondary);border-color:rgba(0,180,216,.3);"><i class="fa-solid fa-table-cells" aria-hidden="true"></i> <?php echo s(t('Vinculada a SheetFlow')); ?></span>
                <strong class="text-sm"><?php echo s($hojaSub->nombre); ?></strong>
                <a class="btn btn-secondary btn-sm" href="/sheetflow/abrir?proyecto=<?php echo (int)$proyecto->id; ?>&amp;id=<?php echo (int)$hojaSub->id; ?>"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i> <?php echo s(t('Abrir tabla')); ?></a>
                <a class="btn btn-ghost btn-sm" href="/vplan/crear?proyecto=<?php echo (int)$proyecto->id; ?>&amp;sheetflow=<?php echo (int)$hojaSub->id; ?>"><i class="fa-solid fa-file-circle-plus" aria-hidden="true"></i> <?php echo s(t('Usar en Vplan')); ?></a>
                <form class="inline" method="POST" action="/programa/subactividades/sheetflow/quitar" data-confirm="<?php echo s(t('¿Desvincular la tabla?|La tabla se conserva como una tabla normal de SheetFlow, pero dejará de sincronizarse con las subactividades. Las subactividades no se borran.|Desvincular')); ?>">
                    <input type="hidden" name="actividad_id" value="<?php echo s($actividad->id); ?>">
                    <input type="hidden" name="hoja_version" value="<?php echo s($hojaVersion); ?>">
                    <button type="submit" class="btn btn-ghost btn-sm"><i class="fa-solid fa-link-slash" aria-hidden="true"></i> <?php echo s(t('Desvincular')); ?></button>
                </form>
                <p class="text-muted text-sm full"><?php echo s(t('Los cambios de nombre, fechas y avance se sincronizan en los dos sentidos con la tabla. Las columnas extra se quedan en SheetFlow y Vplan. Si eliminas un renglón en la tabla, se elimina su subactividad.')); ?></p>
            <?php else: ?>
                <form class="inline" method="POST" action="/programa/subactividades/sheetflow">
                    <input type="hidden" name="actividad_id" value="<?php echo s($actividad->id); ?>">
                    <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-table-cells" aria-hidden="true"></i> <?php echo s(t('Generar tabla en SheetFlow')); ?></button>
                </form>
                <span class="text-muted text-sm"><?php echo s(t('Crea una tabla vinculada con una fila por subactividad. Se puede editar en SheetFlow y en Vplan sin que se desincronice.')); ?></span>
            <?php endif; ?>
        </div>

        <?php if (!$totalSub): ?>
            <p class="text-muted"><?php echo s(t('Esta actividad no tiene subactividades: su avance se toma del campo Progreso.')); ?></p>
        <?php else: ?>
            <p class="text-sm"><?php echo s(t('Avance calculado:')); ?> <strong><?php echo (int)$promedioSub; ?> %</strong> · <?php echo s(t('promedio de')); ?> <?php echo (int)$totalSub; ?> <?php echo s($totalSub === 1 ? t('subactividad') : t('subactividades')); ?>.</p>
            <form method="POST" action="/programa/subactividades/editar">
                <input type="hidden" name="actividad_id" value="<?php echo s($actividad->id); ?>">
                <?php if ($esModal): ?><input type="hidden" name="volver_modal" value="1"><?php endif; ?>
                <?php if ($hojaSub): ?><input type="hidden" name="hoja_version" value="<?php echo s($hojaVersion); ?>"><?php endif; ?>
                <div class="tabla-wrapper">
                    <table class="tabla tabla-subactividades">
                        <thead>
                            <tr>
                                <th><?php echo s(t('Nombre')); ?></th>
                                <th><?php echo s(t('Inicio')); ?></th>
                                <th><?php echo s(t('Fin')); ?></th>
                                <th><?php echo s(t('Avance')); ?></th>
                                <th><?php echo s(t('Acciones')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subactividades as $sub): $sid = (int)$sub->id; ?>
                                <tr>
                                    <td><input type="text" name="sub[<?php echo $sid; ?>][nombre]" value="<?php echo s($sub->nombre); ?>" maxlength="200" required aria-label="<?php echo s(t('Nombre de la subactividad')); ?>"></td>
                                    <td><input type="date" name="sub[<?php echo $sid; ?>][fecha_inicio]" value="<?php echo s($sub->fecha_inicio); ?>" required aria-label="<?php echo s(t('Fecha de inicio')); ?>"></td>
                                    <td><input type="date" name="sub[<?php echo $sid; ?>][fecha_fin]" value="<?php echo s($sub->fecha_fin); ?>" required aria-label="<?php echo s(t('Fecha de fin')); ?>"></td>
                                    <td class="mono"><input type="number" name="sub[<?php echo $sid; ?>][progreso]" value="<?php echo (int)$sub->progreso; ?>" min="0" max="100" step="1" required aria-label="<?php echo s(t('Avance')); ?> (%)" style="width:7rem"> %</td>
                                    <td class="acciones">
                                        <?php $urlEditarSub = '/programa/subactividades/editar?id=' . (int)$sid . '&volver=actividad' . ($esModal ? '&modal=1&volver_modal=1&tab=subactividades' : ''); ?>
                                        <a href="<?php echo s($urlEditarSub); ?>" class="btn btn-xs btn-ghost" title="<?php echo s(t('Editar todos los campos de la subactividad')); ?>"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></a>
                                        <button type="submit" form="sub-del-<?php echo $sid; ?>" class="btn btn-xs btn-danger" title="<?php echo s(t('Eliminar subactividad')); ?>" aria-label="<?php echo s(t('Eliminar subactividad')); ?>">✕</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit" class="btn btn-primary" style="margin-top:1rem;"><?php echo s(t('Guardar subactividades')); ?></button>
            </form>
            <?php foreach ($subactividades as $sub): ?>
                <form method="POST" action="/programa/subactividades/eliminar" id="sub-del-<?php echo (int)$sub->id; ?>" style="display:inline" data-confirm="<?php echo s(t('¿Eliminar subactividad?|Se quitará «{nombre}» y el avance de la actividad se recalculará. Esta acción no se puede deshacer.|Eliminar', ['nombre' => $sub->nombre])); ?>">
                    <input type="hidden" name="id" value="<?php echo s($sub->id); ?>">
                    <?php if ($esModal): ?><input type="hidden" name="volver_modal" value="1"><?php endif; ?>
                    <?php if ($hojaSub): ?><input type="hidden" name="hoja_version" value="<?php echo s($hojaVersion); ?>"><?php endif; ?>
                </form>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="act-subbloque">
            <h3 class="act-subtitulo">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> <?php echo s(t('Agregar subactividad')); ?>
                <?php if (!$esModal): ?>
                    <a href="/programa/subactividades/crear?actividad=<?php echo (int)$actividad->id; ?>&volver=actividad" class="btn btn-xs btn-ghost"><i class="fa-solid fa-up-right-from-square" aria-hidden="true"></i> <?php echo s(t('Abrir ficha completa')); ?></a>
                <?php endif; ?>
            </h3>
            <form method="POST" action="/programa/subactividades/crear" class="act-campos">
                <input type="hidden" name="actividad_id" value="<?php echo s($actividad->id); ?>">
                <?php if ($esModal): ?><input type="hidden" name="volver_modal" value="1"><?php endif; ?>
                <?php if ($hojaSub): ?><input type="hidden" name="hoja_version" value="<?php echo s($hojaVersion); ?>"><?php endif; ?>
                <div class="campo act-col-12">
                    <label for="sub-nombre"><?php echo s(t('Nombre')); ?> *</label>
                    <input type="text" id="sub-nombre" name="nombre" maxlength="200" required placeholder="<?php echo s(t('Ej.: Instalación de tubería en el eje A')); ?>">
                </div>
                <div class="campo act-col-4">
                    <label for="sub-inicio"><?php echo s(t('Fecha de inicio')); ?> *</label>
                    <input type="date" id="sub-inicio" name="fecha_inicio" value="<?php echo s($actividad->fecha_inicio); ?>" required>
                </div>
                <div class="campo act-col-4">
                    <label for="sub-fin"><?php echo s(t('Fecha de fin')); ?> *</label>
                    <input type="date" id="sub-fin" name="fecha_fin" value="<?php echo s($actividad->fecha_fin ?: $actividad->fecha_inicio); ?>" required>
                </div>
                <div class="campo act-col-4">
                    <label for="sub-status"><?php echo s(t('Avance')); ?> (%) *</label>
                    <input type="number" id="sub-status" name="progreso" value="0" min="0" max="100" step="1" required>
                </div>
                <div class="campo act-col-12 act-acciones-linea">
                    <button type="submit" class="btn btn-secondary"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?php echo s(t('Agregar subactividad')); ?></button>
                </div>
            </form>
        </div>
    </div>
</details>
