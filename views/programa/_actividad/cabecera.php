<?php if ($esModal) return; ?>
<?php if (!empty($_GET['nueva'])): ?>
    <div class="alerta alerta-exito act-alerta-nueva" role="status">
        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
        <?php echo s(t('Actividad creada. Ya puedes agregar conceptos, restricciones y subactividades.')); ?>
    </div>
<?php endif; ?>

<header class="act-cab">
    <div class="act-cab-principal">
        <nav class="act-migas" aria-label="<?php echo s(t('Ruta de navegación')); ?>">
            <a href="/proyectos/ver?id=<?php echo (int)$proyecto->id; ?>"><?php echo s($proyecto->nombre); ?></a>
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            <a href="<?php echo s($volverPrograma); ?>"><?php echo s(t('Programa de obra')); ?></a>
            <?php if ($esEdicion): ?>
                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                <span class="mono"><?php echo s($actividad->codigo); ?></span>
            <?php endif; ?>
        </nav>

        <div class="act-cab-titulo">
            <span class="act-cab-icono" aria-hidden="true"><i class="fa-solid fa-list-check"></i></span>
            <div class="act-cab-txt">
                <span class="act-eyebrow">
                    <?php echo $esEdicion ? s(t('Ficha de actividad')) : s(t('Nueva actividad')); ?>
                    · <?php echo s($proyecto->codigo); ?>
                </span>
                <h1><?php echo $esEdicion ? s($actividad->nombre) : s(t('Nueva actividad')); ?></h1>
                <div class="act-chips">
                    <?php if ($esEdicion): ?>
                        <span class="act-chip mono"><?php echo s($actividad->codigo); ?></span>
                        <span class="badge-status <?php echo s($estadoAct['clase']); ?>">
                            <i class="<?php echo s($estadoAct['icono']); ?>" aria-hidden="true"></i>
                            <?php echo s($estadoAct['texto']); ?>
                        </span>
                        <?php if ($partida): ?>
                            <span class="act-chip"><i class="fa-solid fa-sitemap" aria-hidden="true"></i> <?php echo s($partida->codigo . ' · ' . $partida->nombre); ?></span>
                        <?php endif; ?>
                        <?php if ($actividad->esHito()): ?>
                            <span class="act-chip"><i class="fa-solid fa-flag" aria-hidden="true"></i> <?php echo s(t('Hito')); ?></span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="act-chip"><i class="fa-solid fa-folder-plus" aria-hidden="true"></i> <?php echo s($proyecto->nombre); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="act-cab-acciones">
        <a href="<?php echo s($volverPrograma); ?>" class="btn btn-ghost" title="<?php echo s(t('Volver al programa')); ?>">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
            <span class="hide-m"><?php echo s(t('Volver al programa')); ?></span>
        </a>
        <?php if ($esEdicion): ?>
            <a href="<?php echo s(programa_url_con_foco($volverPrograma, 'a' . (int)$actividad->id, ['vista' => 'gantt'])); ?>" class="btn btn-ghost" title="<?php echo s(t('Ver en Gantt')); ?>">
                <i class="fa-solid fa-chart-gantt" aria-hidden="true"></i>
                <span class="hide-m"><?php echo s(t('Ver en Gantt')); ?></span>
            </a>
            <?php if ($esAdmin): ?>
                <a href="/historial-cambios?proyecto=<?php echo (int)$proyecto->id; ?>&entidad_tipo=actividad&entidad_id=<?php echo (int)$actividad->id; ?>"
                   target="_top" class="btn btn-ghost" title="<?php echo s(t('Historial')); ?>">
                    <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
                    <span class="hide-m"><?php echo s(t('Historial')); ?></span>
                </a>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($puedeEditar): ?>
            <button type="submit" form="form-actividad" class="btn btn-primary">
                <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                <?php echo $esEdicion ? s(t('Guardar cambios')) : s(t('Crear actividad')); ?>
            </button>
        <?php endif; ?>
    </div>
</header>

<?php if ($esEdicion): ?>
    <div class="act-resumen" data-act-resumen>
        <div class="act-resumen-metrica act-resumen-avance">
            <span class="act-ring" style="--p: <?php echo (int)$actividad->progreso; ?>"><span><?php echo (int)$actividad->progreso; ?>%</span></span>
            <div>
                <span class="act-resumen-label"><?php echo s(t('Avance')); ?></span>
                <strong><?php echo s($estadoAct['texto']); ?></strong>
            </div>
        </div>
        <div class="act-resumen-metrica">
            <i class="fa-regular fa-calendar" aria-hidden="true"></i>
            <div>
                <span class="act-resumen-label"><?php echo s(t('Inicio')); ?></span>
                <strong><?php echo s(formatear_fecha($actividad->fecha_inicio) ?: '—'); ?></strong>
            </div>
        </div>
        <div class="act-resumen-metrica">
            <i class="fa-solid fa-flag-checkered" aria-hidden="true"></i>
            <div>
                <span class="act-resumen-label"><?php echo s(t('Fin')); ?></span>
                <strong><?php echo s(formatear_fecha($actividad->fecha_fin) ?: '—'); ?></strong>
            </div>
        </div>
        <div class="act-resumen-metrica">
            <i class="fa-solid fa-clock" aria-hidden="true"></i>
            <div>
                <span class="act-resumen-label"><?php echo s(t('Duración')); ?></span>
                <strong><?php echo $actividad->esHito() ? s(t('Hito')) : ((int)$actividad->duracion_dias . ' ' . s(t('días hábiles'))); ?></strong>
            </div>
        </div>
        <?php if ($restriccionesActivas > 0): ?>
            <a class="act-resumen-alerta" href="#restricciones" data-act-nav-link data-act-seccion="restricciones">
                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                <?php echo (int)$restriccionesActivas; ?>
                <?php echo s($restriccionesActivas === 1 ? t('restricción activa') : t('restricciones activas')); ?>
            </a>
        <?php endif; ?>
    </div>
<?php endif; ?>
