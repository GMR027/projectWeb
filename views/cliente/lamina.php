<?php
/** Una lámina en el enlace del cliente. Variables: $proyecto, $lamina, $hoja, $token, $anterior, $siguiente, $revision */
$u = fn($l) => '/cliente/lamina?t=' . urlencode($token) . '&id=' . (int)$l->id;
?>
<header class="publico-cab publico-cab--lamina">
    <div>
        <p class="text-sm"><a href="/cliente?t=<?php echo urlencode($token); ?>#laminas"><i class="fa-solid fa-arrow-left"></i> <?php echo s($proyecto->nombre); ?></a></p>
        <h1><?php echo s($lamina->titulo); ?></h1>
    </div>
    <nav class="publico-lam-nav" aria-label="Láminas">
        <?php if ($anterior): ?><a class="btn btn-ghost" href="<?php echo s($u($anterior)); ?>" title="<?php echo s($anterior->titulo); ?>"><i class="fa-solid fa-chevron-left"></i> Anterior</a><?php endif; ?>
        <?php if ($siguiente): ?><a class="btn btn-ghost" href="<?php echo s($u($siguiente)); ?>" title="<?php echo s($siguiente->titulo); ?>">Siguiente <i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
        <?php if ($revision): ?><a class="btn btn-primary" href="<?php echo s($u($lamina)); ?>&pdf=1" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i> Rev. <?php echo s($revision->codigo); ?></a><?php endif; ?>
    </nav>
</header>
<div class="vp-hoja publico-lamina"><?php echo $hoja; ?></div>
<script src="/vendor/vplan-ajuste.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/vplan-ajuste.js'); ?>"></script>
