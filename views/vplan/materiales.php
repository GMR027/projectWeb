<?php
// Consolidado de lo ubicado en los planos de un Vplan. Variables: $proyecto, $paquete, $filas, $sinEscala, $laminas
use Classes\MaterialesMedidas;
$tab = 'laminas';
$q = 'proyecto=' . (int)$proyecto->id . '&id=' . (int)$paquete->id;
$m = fn(float $v, int $div) => $v > 0 ? number_format($v / $div, 2) : '';
$largo = array_sum(array_column($filas, 'largo'));
$area = array_sum(array_column($filas, 'area'));
?>
<div class="vplan-paquete-page">
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-ruler-combined"></i> <?php echo s(t('Materiales en los planos')); ?></h2>
        <p class="text-muted"><?php echo s($paquete->nombre); ?> · <?php echo s($proyecto->nombre); ?></p>
        <div class="herr-meta">
            <span class="herr-chip"><b><?php echo count($filas); ?></b> <?php echo s(t('actividades ubicadas')); ?></span>
            <span class="herr-chip"><b><?php echo (int)$laminas; ?></b> <?php echo s(t('láminas')); ?></span>
            <?php if ($largo > 0): ?><span class="herr-chip"><b><?php echo $m($largo, 1000); ?></b> m</span><?php endif; ?>
            <?php if ($area > 0): ?><span class="herr-chip"><b><?php echo $m($area, 1000000); ?></b> m²</span><?php endif; ?>
        </div>
    </div>
    <div class="la-controles">
        <a href="/vplan/paquete?<?php echo $q; ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> <?php echo s(t('Láminas')); ?></a>
        <?php if ($filas && puede_descargar()): ?>
        <a href="/vplan/materiales?<?php echo $q; ?>&formato=xlsx" class="btn btn-primary"><i class="fa-solid fa-file-excel"></i> Excel</a>
        <a href="/vplan/materiales?<?php echo $q; ?>&formato=ods" class="btn btn-ghost"><i class="fa-solid fa-file-lines"></i> ODS</a>
        <?php endif; ?>
    </div>
</div>
<?php include __DIR__ . '/_tabs.php'; ?>
<?php if ($sinEscala): ?>
<div class="alerta alerta-info" role="status"><?php echo s(t('Estas láminas tienen marcas en un plano sin escala, así que sus medidas no se suman')); ?>:
    <?php echo implode(', ', array_map(fn($id, $t) => '<a href="/vplan/ver?proyecto=' . (int)$proyecto->id . '&id=' . (int)$id . '&modo=dibujar">' . s($t) . '</a>', array_keys($sinEscala), $sinEscala)); ?>.</div>
<?php endif; ?>
<?php if (!$filas): ?>
<div class="card"><?php echo estado_vacio('fa-ruler-combined', 'Aún no hay marcas ligadas a actividades', 'En Dibujar, asigna una actividad a cada línea o forma: aquí se suman sus longitudes y áreas.'); ?></div>
<?php else: ?>
<div class="card tabla-wrapper">
    <table class="tabla vp-mat-tabla">
        <thead><tr><th><?php echo s(t('Actividad')); ?></th><th><?php echo s(t('Láminas')); ?></th><th class="num"><?php echo s(t('Marcas')); ?></th><th class="num"><?php echo s(t('Longitud (m)')); ?></th><th class="num"><?php echo s(t('Área (m²)')); ?></th><th><?php echo s(t('Instalación')); ?></th><th><?php echo s(t('Estatus')); ?></th></tr></thead>
        <tbody>
        <?php $p = null; foreach ($filas as $f): ?>
            <?php if ($f['partida'] !== $p): $p = $f['partida']; ?><tr class="vp-mat-partida"><th colspan="7" scope="rowgroup"><?php echo s($p); ?></th></tr><?php endif; ?>
            <tr>
                <td><?php echo s($f['nombre']); ?></td>
                <td><?php echo implode(', ', array_map(fn($id, $t) => '<a href="/vplan/ver?proyecto=' . (int)$proyecto->id . '&id=' . (int)$id . '">' . s($t) . '</a>', array_keys($f['laminas']), $f['laminas'])); ?></td>
                <td class="num"><?php echo (int)$f['marcas']; ?></td>
                <td class="num"><?php echo $m($f['largo'], 1000); ?></td>
                <td class="num"><?php echo $m($f['area'], 1000000); ?></td>
                <td><?php echo $f['fecha'] ? s(formatear_fecha($f['fecha'])) : ''; ?></td>
                <td><?php echo s(t(MaterialesMedidas::estatus($f['status']))); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="text-sm text-muted"><?php echo s(t('Las medidas salen del dibujo y de la escala de cada plano: son una referencia, no sustituyen la medición en obra. Una marca con varias actividades cuenta en cada una.')); ?></p>
<?php endif; ?>
</div>
