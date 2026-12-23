<?php
// Láminas reales del Vplan del demo, en abanico y con visor (public/vendor/landing.js). Efecto inspirado en el pen dPXMRWG de Chris Bolson. Los planos del teatro son históricos y
// de dominio público (docs/web-extras.md). El abanico lleva las primeras siete, con la cuarta al centro; el visor recorre todas. Sin JavaScript cada una abre su imagen.
$campus = 'Centro de datos'; $teatro = 'Restauración de teatro';
$laminas = [   // [archivo, nombre, obra, qué se lee en ella, texto alternativo]
    ['teatro-corte', 'Cubierta y balcón', $teatro, 'Media cubierta reparada, la otra en proceso y el balcón detenido hasta tener el cálculo.', 'Lámina con el corte longitudinal de un teatro y el avance de cubierta y balcón'],
    ['corte', 'Corte con control de colados', $campus, 'Niveles y estructura en corte, con volumen, resistencia y resultado de cada colado.', 'Lámina con corte transversal de una nave, tabla de colados y vista del modelo'],
    ['equipos', 'Patio de enfriamiento', $campus, 'Chillers, generadores y transformadores con su estado de montaje y la restricción que sigue abierta.', 'Lámina con vista aérea del patio de equipos, programa de equipos, montaje y actividades secundarias'],
    ['planta', 'Planta por zonas', $campus, 'La cubierta por tramos: montada, en montaje y pendiente. Al lado, las tareas de estructura y lo que las frena.', 'Lámina de planta con la cubierta por tramos en verde, amarillo y rojo, tareas de estructura y restricciones'],
    ['detalles', 'Detalles constructivos', $campus, 'Piso técnico, nodo de armadura y muro cortina, con especificaciones y secuencia de montaje.', 'Lámina con tres detalles constructivos, especificaciones y secuencia'],
    ['instalaciones', 'Ductos y charolas', $campus, 'Cada línea de instalación toma el color de su avance, encima de la planta.', 'Lámina de instalaciones con ductos y charolas coloreados según su avance'],
    ['teatro-fachada', 'Fachada histórica', $teatro, 'Columnas y accesos listos, frontón en limpieza. La tabla dice qué tratamiento lleva cada elemento.', 'Lámina con la fachada y el corte de un teatro neoclásico, con el avance de limpieza de cantera'],
    ['alzado', 'Muro cortina', $campus, 'Módulos instalados, en proceso y pendientes sobre el alzado, con cancelería y especificaciones.', 'Lámina con el alzado sur y los módulos de fachada por estado'],
    ['teatro-planta', 'Frentes de piso', $teatro, 'Escenario y vestíbulo listos, butacas en proceso y fondo de sala por empezar.', 'Lámina con la planta baja de un teatro y sus frentes de piso por estado'],
    ['materiales', 'Materiales y acabados', $campus, 'Dónde va cada acabado, cómo es y cuánto falta por colocar.', 'Lámina con la planta de acabados, imágenes de materiales y tabla de cantidades'],
];
$abanico = 7; $centro = intdiv($abanico, 2);
?>
<section class="lp-sec lp-dark" id="laminas" aria-labelledby="lp-lam-t">
    <div class="lp-wrap lp-ancho">
        <div class="lp-lam-cab">
            <div class="lp-head">
                <h2 id="lp-lam-t">Tus planos también dicen cómo va la obra</h2>
                <p>En una sola lámina: el plano, el avance por zona, las tareas y lo que falta resolver. <span class="lp-ley"><i class="v"></i>listo <i class="a"></i>en proceso <i class="r"></i>pendiente</span></p>
            </div>
            <button type="button" class="lp-btn lp-btn-borde" id="lp-lam-todas" hidden><i class="fa-regular fa-images" aria-hidden="true"></i> Ver las <?php echo count($laminas); ?> láminas</button>
        </div>
        <ul class="lp-hojas" id="lp-hojas">
            <?php foreach ($laminas as $i => [$k, $nombre, $obra, $texto, $alt]): $src = '/build/img/landing/lamina-' . $k; ?>
                <li<?php echo $i >= $abanico ? ' class="lp-mas"' : ' style="--i:' . ($i - $centro) . ';--z:' . ($centro - abs($i - $centro)) . '"'; ?>><a href="<?php echo $src; ?>-1600.webp" target="_blank" rel="noopener" data-grande="<?php echo $src; ?>-2800.webp" data-obra="<?php echo s($obra); ?>" data-texto="<?php echo s($texto); ?>">
                    <img src="<?php echo $src; ?>-900.webp" alt="<?php echo s($alt); ?>" width="1600" height="1034" loading="lazy" decoding="async" draggable="false">
                    <strong class="lp-oculto"><?php echo s($nombre); ?></strong>
                </a></li>
            <?php endforeach; ?>
        </ul>
        <p class="lp-hojas-pie" id="lp-hojas-pie" aria-hidden="true"><strong><?php echo s($laminas[$centro][1]); ?></strong><span><?php echo s($laminas[$centro][3]); ?></span></p>
        <p class="lp-credito">Láminas de ejemplo hechas en la plataforma. Planos del teatro: Sailors' Snug Harbor Music Hall, HABS, Library of Congress (dominio público).</p>
    </div>
</section>

<dialog class="lp-visor" id="lp-visor" aria-labelledby="lp-visor-t">
    <div class="lp-visor-caja">
        <header>
            <p aria-live="polite"><strong id="lp-visor-t"></strong> <span id="lp-visor-obra"></span></p>
            <span id="lp-visor-n"></span>
            <button type="button" id="lp-visor-zoom" aria-pressed="false"><i class="fa-solid fa-magnifying-glass-plus" aria-hidden="true"></i> <span>Ampliar</span></button>
            <button type="button" id="lp-visor-cerrar" aria-label="Cerrar"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </header>
        <div class="lp-visor-cuerpo">
            <div class="lp-visor-hoja" id="lp-visor-hoja"><img alt="" width="1600" height="1034" draggable="false"></div>
            <button type="button" class="lp-visor-ir" id="lp-visor-ant" aria-label="Lámina anterior"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
            <button type="button" class="lp-visor-ir der" id="lp-visor-sig" aria-label="Lámina siguiente"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
        </div>
        <footer>
            <p id="lp-visor-txt"></p>
            <div class="lp-visor-tira" id="lp-visor-tira"></div>
        </footer>
    </div>
</dialog>
