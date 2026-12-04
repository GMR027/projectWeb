<?php
$navGrupos = [
    ['titulo' => t('Edición'), 'items' => [
        ['id' => 'identificacion', 'icono' => 'fa-solid fa-clipboard-list', 'texto' => t('Identificación')],
        ['id' => 'programacion', 'icono' => 'fa-regular fa-calendar-days', 'texto' => t('Programación y avance')],
    ]],
    ['titulo' => t('Recursos'), 'items' => [
        ['id' => 'materiales', 'icono' => 'fa-solid fa-cubes', 'texto' => t('Materiales'), 'cuenta' => $materialesCount, 'cuentaAttr' => 'materiales'],
    ]],
];
if ($esEdicion) {
    $navGrupos[1]['items'][] = ['id' => 'conceptos', 'icono' => 'fa-solid fa-list-check', 'texto' => t('Conceptos'), 'cuenta' => $conceptosCount];
    $navGrupos[] = ['titulo' => t('Control'), 'items' => [
        ['id' => 'restricciones', 'icono' => 'fa-solid fa-triangle-exclamation', 'texto' => t('Restricciones de obra'), 'cuenta' => $restriccionesTotal, 'alerta' => $restriccionesActivas],
        ['id' => 'subactividades', 'icono' => 'fa-solid fa-diagram-project', 'texto' => t('Subactividades'), 'cuenta' => $subCount],
    ]];
}
if ($esAdmin) {
    $navGrupos[] = ['titulo' => t('Documentos'), 'items' => [
        ['id' => 'normativa', 'icono' => 'fa-solid fa-scale-balanced', 'texto' => t('Normativa y especificaciones'), 'cuenta' => $normativaCount],
    ]];
}
?>
<nav class="act-nav" data-act-nav aria-label="<?php echo s(t('Secciones de la actividad')); ?>">
    <?php foreach ($navGrupos as $grupo): ?>
        <div class="act-nav-grupo">
            <span class="act-nav-titulo"><?php echo s($grupo['titulo']); ?></span>
            <?php foreach ($grupo['items'] as $item): ?>
                <a href="#<?php echo s($item['id']); ?>" class="act-nav-link" data-act-nav-link data-act-seccion="<?php echo s($item['id']); ?>">
                    <i class="<?php echo s($item['icono']); ?>" aria-hidden="true"></i>
                    <span><?php echo s($item['texto']); ?></span>
                    <?php if (isset($item['cuenta'])): ?>
                        <span class="act-nav-cuenta<?php echo !empty($item['alerta']) ? ' act-nav-cuenta-alerta' : ''; ?>"<?php if (!empty($item['cuentaAttr'])) echo ' data-act-nav-count="' . s($item['cuentaAttr']) . '"'; ?>><?php echo (int)$item['cuenta']; ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <?php if (!$esEdicion): ?>
        <p class="act-nav-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <?php echo s(t('Después de crear podrás agregar conceptos, restricciones y subactividades.')); ?></p>
    <?php endif; ?>

    <div class="act-nav-pie">
        <?php if ($esEdicion): ?>
            <a href="<?php echo s(programa_url_con_foco($volverPrograma, 'a' . (int)$actividad->id, ['vista' => 'gantt'])); ?>" class="btn btn-ghost btn-sm">
                <i class="fa-solid fa-chart-gantt" aria-hidden="true"></i> <?php echo s(t('Ver en Gantt')); ?>
            </a>
        <?php endif; ?>
        <a href="/manual#programa" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">
            <i class="fa-regular fa-circle-question" aria-hidden="true"></i> <?php echo s(t('Ayuda')); ?>
        </a>
    </div>
</nav>
