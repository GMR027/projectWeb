<?php
/**
 * Panel lateral con nombres (modo lateral): todas las secciones y herramientas
 * del proyecto a la vista con su icono y su nombre completo. Pensado para quien
 * prefiere ver todo el menú sin desplegarlo.
 * En móvil el panel se oculta y mandan la barra inferior y la hoja «Más».
 */
function navegacion_lateral(array $grupos, ?string $claveActiva, $proyecto): void
{
    if (!$proyecto || !$grupos) return;
    $idProyecto = (int)$proyecto->id;
    ?>
    <nav class="nav-lateral" aria-label="<?php echo s(t('Herramientas del proyecto')); ?>">
        <div class="nav-lateral-cab">
            <span class="nav-lateral-eyebrow"><i class="fa-solid fa-compass" aria-hidden="true"></i> <?php echo s(t('Herramientas')); ?></span>
            <p><?php echo s($proyecto->nombre); ?></p>
        </div>
        <?php $gi = 0; foreach ($grupos as $nombre => $items): ?>
            <section class="nav-lateral-grupo" aria-labelledby="nav-lateral-g<?php echo $gi; ?>">
                <h3 class="nav-lateral-titulo" id="nav-lateral-g<?php echo $gi; ?>">
                    <i class="fa-solid <?php echo s(nav_icono_grupo($nombre)); ?>" aria-hidden="true"></i>
                    <span><?php echo s(t($nombre)); ?></span>
                </h3>
                <div class="nav-lateral-lista">
                    <?php foreach ($items as $item): $activa = ($item['key'] ?? '') === $claveActiva; ?>
                        <a href="<?php echo s($item['url']); ?>"
                           class="nav-lateral-item<?php echo $activa ? ' activa' : ''; ?>"
                           <?php echo $activa ? 'aria-current="page"' : ''; ?><?php echo atributos_ayuda($item, true); ?>>
                            <i class="fa-solid <?php echo s($item['icon']); ?>" aria-hidden="true"></i>
                            <span><?php echo s(t($item['label'])); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php $gi++; endforeach; ?>
        <div class="nav-lateral-pie">
            <a href="/manual?proyecto=<?php echo $idProyecto; ?>" class="nav-lateral-item">
                <i class="fa-solid fa-book-open" aria-hidden="true"></i>
                <span><?php echo s(t('Manual de usuario')); ?></span>
            </a>
        </div>
    </nav>
    <?php
}
