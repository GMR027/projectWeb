<?php
// Navegador de láminas del Vplan (miniaturas agrupadas, como la lista de documentos del Redactor).
// Variables: $proyecto, $lamina, $paquete, $navLaminas, $modoDiseno, $puedeEditar
$hayGrupos = false;
$porGrupo = [];
foreach ($navLaminas as $n) {
    $g = trim((string)$n['lamina']->grupo);
    if ($g !== '') $hayGrupos = true;
    $porGrupo[$g][] = $n;
}
uksort($porGrupo, fn($a, $b) => ($a === '' ? -1 : ($b === '' ? 1 : 0)));
$urlDe = fn($id) => '/vplan/ver?proyecto=' . (int)$proyecto->id . '&id=' . (int)$id . ($modoDiseno ? '&diseno=1' : '');
?>
<aside class="vp-nav vp-nav-grid no-print" id="vp-nav" aria-label="Láminas del Vplan" data-nav-inicial="<?php echo $modoDiseno ? '1' : '0'; ?>">
<script>try{if(localStorage.getItem('vp-nav-vista')==='lista')document.getElementById('vp-nav').classList.remove('vp-nav-grid');}catch(_){}</script>
    <div class="vp-nav-cab">
        <strong title="<?php echo s($paquete ? $paquete->nombre : 'Láminas'); ?>"><i class="fa-solid fa-layer-group"></i> <?php echo s($paquete ? $paquete->nombre : 'Láminas'); ?> <small class="text-muted">(<?php echo count($navLaminas); ?>)</small></strong>
        <div class="vp-nav-acc">
            <button type="button" class="vp-ib vp-ib-sm" id="vp-nav-vista" title="Cambiar a vista de lista" aria-label="Cambiar a vista de lista"><i class="fa-solid fa-list" aria-hidden="true"></i></button>
            <button type="button" class="vp-ib vp-ib-sm" id="vp-nav-cerrar" title="Ocultar el panel de láminas" aria-label="Ocultar láminas"><i class="fa-solid fa-angles-left" aria-hidden="true"></i></button>
        </div>
    </div>
    <?php if (count($navLaminas) > 6): ?><input type="search" id="vp-nav-buscar" class="vp-nav-buscar" placeholder="Buscar lámina…" aria-label="Buscar lámina"><?php endif; ?>
    <div class="vp-nav-lista">
    <?php foreach ($porGrupo as $g => $lista): ?>
        <?php if ($hayGrupos): ?><h4 class="vp-nav-grupo"><?php echo $g === '' ? 'Sin grupo' : s($g); ?></h4><?php endif; ?>
        <?php foreach ($lista as $n): $h = $n['lamina']; $act = (int)$h->id === (int)$lamina->id;
            $ancho = (int)$h->ancho_mm; $alto = (int)$h->alto_mm;
            $visible = (int)$h->visible;
            $meta = $ancho . ' × ' . $alto . ' mm' . ($g !== '' ? ' · ' . $g : '') . ($visible ? '' : ' · Oculta');
            $ar = $alto > 0 ? round($ancho / $alto, 4) : 1.5; ?>
        <a class="vp-nav-item<?php echo $act ? ' activa' : ''; ?><?php echo $visible ? '' : ' oculta'; ?>" href="<?php echo $urlDe($h->id); ?>" data-titulo="<?php echo s(mb_strtolower($h->titulo . ' ' . $h->grupo)); ?>" data-nombre="<?php echo s($h->titulo); ?>" data-meta="<?php echo s($meta); ?>" data-ar="<?php echo $ar; ?>" title="<?php echo s($h->titulo . ' — ' . $meta); ?>"<?php echo $act ? ' aria-current="page"' : ''; ?>>
            <span class="vp-nav-mini">
                <span class="vp-mh" style="aspect-ratio:<?php echo $ancho; ?> / <?php echo $alto; ?>">
                    <?php foreach ($n['bloques'] as $b): if ($b['oculto']) continue; ?>
                        <i class="vp-mh-b vp-mh-<?php echo s($b['tipo']); ?>" style="left:<?php echo $b['x']; ?>%;top:<?php echo $b['y']; ?>%;width:<?php echo $b['w']; ?>%;height:<?php echo $b['h']; ?>%"><?php if ($b['tipo'] === 'plano' && $n['img']): ?><img src="/uploads/vplan/<?php echo s($n['img']); ?>" alt="" loading="lazy"><?php endif; ?></i>
                    <?php endforeach; ?>
                </span>
                <?php if (!$visible): ?><span class="vp-nav-oculta" title="Lámina oculta"><i class="fa-solid fa-eye-slash" aria-hidden="true"></i></span><?php endif; ?>
            </span>
            <span class="vp-nav-txt"><b><?php echo s($h->titulo); ?></b><small><?php echo $ancho; ?> × <?php echo $alto; ?> mm<?php echo $visible ? '' : ' · oculta'; ?></small></span>
        </a>
        <?php endforeach; ?>
    <?php endforeach; ?>
    </div>
    <?php if ($puedeEditar && $paquete): ?>
        <a class="btn btn-sm btn-ghost vp-nav-nueva" href="/vplan/crear?proyecto=<?php echo (int)$proyecto->id; ?>&paquete=<?php echo (int)$paquete->id; ?>"><i class="fa-solid fa-plus"></i> Nueva lámina</a>
    <?php endif; ?>
</aside>
<div class="vp-nav-prev no-print" id="vp-nav-prev" hidden aria-hidden="true">
    <div class="vp-nav-prev-mini" id="vp-nav-prev-mini"></div>
    <div class="vp-nav-prev-txt"><b id="vp-nav-prev-nombre"></b><small id="vp-nav-prev-meta"></small></div>
</div>
<button type="button" class="vp-nav-abrir no-print" id="vp-nav-abrir" title="Mostrar las láminas del Vplan" aria-label="Mostrar láminas" hidden><i class="fa-solid fa-layer-group"></i></button>
<script src="/vendor/vplan-nav.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/vplan-nav.js'); ?>"></script>
