<?php
/** Proyectos recientes. Variables: $proyectos, $inicio, $fechaCorta; opcionales $notifSilenciados, $notifDisponible, $alertasPorProyecto */
$hoyISO = date('Y-m-d');
$total = count($proyectos);
$visibles = array_slice($proyectos, 0, (int)$inicio['proyectos_n']);
$notifDisponible = !empty($notifDisponible);
$notifSilenciados = array_map('intval', (array)($notifSilenciados ?? []));
$alertasPorProyecto = (array)($alertasPorProyecto ?? []);
?>
<section class="card inicio-panel">
    <header class="inicio-panel-cab">
        <div>
            <h3><i class="fa-solid fa-building" aria-hidden="true"></i> <?php echo s(t('Proyectos recientes')); ?></h3>
            <p class="text-muted"><?php echo $total; ?> <?php echo s($total === 1 ? t('obra a tu cargo') : t('obras a tu cargo')); ?></p>
        </div>
        <a class="inicio-panel-accion" href="/proyectos"><?php echo s(t('Ver todos')); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
    </header>
    <?php if (!$proyectos): ?>
        <div class="inicio-panel-cuerpo">
            <div class="inicio-vacio-lista"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><p><?php echo s(t('Aún no tienes proyectos. Crea el primero para empezar.')); ?></p></div>
        </div>
    <?php else: ?>
        <div class="inicio-proyectos">
            <?php foreach ($visibles as $proyecto):
                $prog = max(0, min(100, (int)$proyecto->getProgreso()));
                $archivado = method_exists($proyecto, 'estaArchivado') && $proyecto->estaArchivado();
                if ($archivado) {
                    $estado = ['Archivada', 'archivada'];
                } elseif (!empty($proyecto->fecha_inicio) && $proyecto->fecha_inicio > $hoyISO) {
                    $estado = ['Por iniciar', 'espera'];
                } elseif (!empty($proyecto->fecha_fin) && $proyecto->fecha_fin < $hoyISO) {
                    $estado = ['Finalizada', 'fin'];
                } else {
                    $estado = ['En ejecución', 'ok'];
                }
                $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($proyecto->color ?? '')) ? $proyecto->color : 'var(--primary)';
                $apagado = $notifDisponible && in_array((int)$proyecto->id, $notifSilenciados, true);
            ?>
            <article class="inicio-proyecto<?php echo $apagado ? ' inicio-proyecto--apagado' : ''; ?>" style="--pc: <?php echo s($color); ?>">
                <div class="inicio-proyecto-cab">
                    <span class="inicio-proyecto-codigo mono"><?php echo s($proyecto->codigo); ?></span>
                    <span class="inicio-estado inicio-estado--<?php echo s($estado[1]); ?>"><span aria-hidden="true"></span><?php echo s($estado[0]); ?></span>
                </div>
                <h4><a href="<?php echo s(url_inicio_proyecto((int)$proyecto->id)); ?>"><?php echo s($proyecto->nombre); ?></a></h4>
                <?php if (!empty($proyecto->ubicacion)): ?>
                    <p class="inicio-proyecto-ubi"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> <?php echo s($proyecto->ubicacion); ?></p>
                <?php endif; ?>
                <div class="inicio-progreso">
                    <span><?php echo s(t('Avance general')); ?></span>
                    <strong class="mono"><?php echo $prog; ?>%</strong>
                </div>
                <div class="barra-progreso"><div class="barra-fill" style="width: <?php echo $prog; ?>%"></div></div>
                <div class="inicio-proyecto-fechas">
                    <span><i class="fa-regular fa-calendar-check" aria-hidden="true"></i> <?php echo s($fechaCorta($proyecto->fecha_inicio)); ?></span>
                    <span><i class="fa-regular fa-calendar-xmark" aria-hidden="true"></i> <?php echo s($fechaCorta($proyecto->fecha_fin)); ?></span>
                </div>
                <?php if ($notifDisponible): ?>
                    <div class="inicio-proyecto-notif-toggle">
                        <span class="inicio-proyecto-notif-etq"><i class="fa-solid <?php echo $apagado ? 'fa-bell-slash' : 'fa-bell'; ?>" aria-hidden="true"></i> <?php echo s($apagado ? t('Notificaciones apagadas') : t('Notificaciones del proyecto')); ?></span>
                        <label class="inicio-switch" title="<?php echo s($apagado ? t('Activar notificaciones del proyecto') : t('Apagar notificaciones del proyecto')); ?>">
                            <input type="checkbox" class="inicio-notif-campo" data-notif-proyecto="<?php echo (int)$proyecto->id; ?>" aria-label="<?php echo s(t('Notificaciones del proyecto')); ?> <?php echo s($proyecto->nombre); ?>"<?php echo $apagado ? '' : ' checked'; ?>>
                            <span class="inicio-switch-caja" aria-hidden="true"><span class="inicio-switch-punto"></span></span>
                        </label>
                    </div>
                <?php endif; ?>
                <?php if ($apagado): ?>
                    <p class="inicio-proyecto-apagado-aviso"><i class="fa-solid fa-bell-slash" aria-hidden="true"></i> <?php echo s(t('Este proyecto no muestra avisos en el inicio, la campana ni portafolio.')); ?></p>
                <?php elseif (!es_demo()): ?>
                    <?php
                    $sal = \Classes\NotificacionesProyecto::paraSalud($proyecto, $alertasPorProyecto[(int)$proyecto->id] ?? []);
                    $saludCompacto = true;
                    include __DIR__ . '/../salud/_semaforo.php';
                    unset($sal, $saludCompacto, $saludMax);
                    ?>
                    <?php include __DIR__ . '/../revisiones/_mini.php'; ?>
                <?php endif; ?>
                <div class="inicio-proyecto-acciones">
                    <a href="<?php echo s(url_inicio_proyecto((int)$proyecto->id)); ?>" class="btn btn-sm btn-primary"><?php echo s(t('Abrir')); ?></a>
                    <a href="/programa?proyecto=<?php echo (int)$proyecto->id; ?>" class="btn btn-sm btn-ghost"><i class="fa-solid fa-chart-gantt" aria-hidden="true"></i> <?php echo s(t('Programa')); ?></a>
                    <?php if (puede_descargar()): ?>
                        <a href="/ajustes?proyecto=<?php echo (int)$proyecto->id; ?>" class="btn btn-sm btn-ghost" title="<?php echo s(t('Ajustes del proyecto')); ?>" aria-label="<?php echo s(t('Ajustes del proyecto')); ?>"><i class="fa-solid fa-gear" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
            <?php unset($proyecto); ?>
        </div>
        <?php if ($total > count($visibles)): ?>
            <div class="inicio-panel-pie">
                <a href="/proyectos" class="btn btn-sm btn-ghost"><?php echo s(t('Ver todos los proyectos')); ?> (<?php echo $total; ?>) <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
