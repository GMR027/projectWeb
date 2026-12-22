<?php
// Láminas reales del Vplan del demo. Los planos del teatro son históricos y de dominio público (docs/web-extras.md).
$laminas = [
    ['planta', 'Planta por zonas', 'Lámina de planta con la cubierta por tramos en verde, amarillo y rojo, tareas de estructura y restricciones'],
    ['corte', 'Corte con control de colados', 'Lámina con corte longitudinal de una nave, tabla de colados y vista del modelo'],
    ['teatro-fachada', 'Fachada de un teatro histórico', 'Lámina con la fachada y el corte de un teatro neoclásico, con el avance de limpieza de cantera'],
    ['teatro-planta', 'Frentes de piso', 'Lámina con la planta baja de un teatro y sus frentes de piso por estado'],
    ['instalaciones', 'Ductos y charolas', 'Lámina de instalaciones con ductos y charolas coloreados según su avance'],
];
?>
<section class="lp-sec lp-dark" id="laminas" aria-labelledby="lp-lam-t">
    <div class="lp-wrap lp-ancho">
        <div class="lp-head">
            <h2 id="lp-lam-t">Tus planos también dicen cómo va la obra</h2>
            <p>En una sola lámina: el plano, el avance por zona, las tareas y lo que falta resolver. <span class="lp-ley"><i class="v"></i>listo <i class="a"></i>en proceso <i class="r"></i>pendiente</span></p>
        </div>
        <ul class="lp-hojas">
            <?php foreach ($laminas as $i => [$k, $nombre, $alt]): ?>
                <li><a href="/build/img/landing/lamina-<?php echo $k; ?>-1600.webp" target="_blank" rel="noopener">
                    <img src="/build/img/landing/lamina-<?php echo $k; ?>-900.webp"<?php if ($i === 0): ?> srcset="/build/img/landing/lamina-planta-900.webp 900w, /build/img/landing/lamina-planta-1600.webp 1600w" sizes="(max-width: 760px) 84vw, 48vw"<?php endif; ?> alt="<?php echo s($alt); ?>" width="1600" height="1033" loading="lazy" decoding="async">
                    <span><?php echo s($nombre); ?> <i class="fa-solid fa-up-right-and-down-left-from-center" aria-hidden="true"></i></span>
                </a></li>
            <?php endforeach; ?>
        </ul>
        <p class="lp-credito">Láminas de ejemplo hechas en la plataforma. Planos del teatro: Sailors' Snug Harbor Music Hall, HABS, Library of Congress (dominio público).</p>
    </div>
</section>
