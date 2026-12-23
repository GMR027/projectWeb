<?php
// Servicio ADICIONAL de modelado BIM. No es una función de la plataforma: va después de la oferta.
// La obra se construye al arrastrar sobre su programa (public/vendor/landing.js). Fotogramas obra4d-00…20, uno cada 5 %.
// Sin JavaScript queda fijo el fotograma 12 (60 %).
$fases = [   // [nombre, inicio %, fin %, color]
    ['Cimentación', 1, 19, '#64788a'],
    ['Estructura', 19, 34, '#cf3f08'],
    ['Cubierta y muros', 34, 57, '#8a98a5'],
    ['Fachada', 56, 66, '#0f766e'],
    ['Instalaciones', 57, 72, '#1d6fb8'],
    ['Sala blanca y entrega', 71, 100, '#0d1b2a'],
];
?>
<section class="lp-sec lp-sec-bim" id="bim" aria-labelledby="lp-bim-t">
    <div class="lp-wrap lp-bim">
        <div class="lp-bim-txt">
            <p class="lp-extra">Servicio adicional</p>
            <h2 id="lp-bim-t">¿Solo tienes planos? También los modelamos</h2>
            <p>Hacemos el modelo BIM de tu obra a partir de tus planos: revisión de interferencias, cantidades, vistas para tus juntas y la obra armándose semana a semana.</p>
            <p>Se cotiza aparte y no lo necesitas para usar la plataforma.</p>
            <a href="#contacto" class="lp-btn lp-btn-primary" data-interes="<?php echo s(\Classes\OfertaServicios::INTERES_BIM); ?>">Cotizar un modelo</a>
        </div>
        <img class="lp-bim-foto" src="/build/img/landing/foto-planos-700.webp" srcset="/build/img/landing/foto-planos-700.webp 700w, /build/img/landing/foto-planos-1300.webp 1300w" sizes="(max-width: 1000px) 94vw, 600px" width="1300" height="915" alt="Una mano marca un plano arquitectónico impreso sobre la mesa" loading="lazy" decoding="async">
    </div>

    <div class="lp-obra" id="lp-obra" style="--p:60">
        <div class="lp-4d">
            <img src="/build/img/landing/obra4d-12-1600.webp" srcset="/build/img/landing/obra4d-12-900.webp 900w, /build/img/landing/obra4d-12-1600.webp 1600w" sizes="(max-width: 1240px) 100vw, 1180px" width="1600" height="840" loading="lazy" decoding="async" alt="Modelo de un centro de datos a media construcción: estructura naranja, ductos azules, muros y fachada de cristal en montaje">
            <canvas width="1600" height="840" aria-hidden="true" hidden></canvas>
        </div>
        <div class="lp-prog">
            <div class="lp-prog-cab">
                <strong id="lp-sem">Semana 35 de 58</strong>
                <span id="lp-fase">Se monta el muro cortina y avanza la ductería.</span>
                <button type="button" id="lp-play" hidden><i class="fa-solid fa-play" aria-hidden="true"></i> <span>Ver la obra completa</span></button>
            </div>
            <div class="lp-gantt">
                <ul class="lp-gantt-n" aria-hidden="true"><?php foreach ($fases as [$n]): ?><li><?php echo s($n); ?></li><?php endforeach; ?></ul>
                <div class="lp-gantt-b">
                    <?php foreach (['plan', 'real'] as $capa): ?>
                        <div class="lp-barras lp-barras-<?php echo $capa; ?>" aria-hidden="true"><?php foreach ($fases as $i => [, $a, $b, $c]): ?><i style="--f:<?php echo $i; ?>;left:<?php echo $a; ?>%;width:<?php echo $b - $a; ?>%;background:<?php echo $c; ?>"></i><?php endforeach; ?></div>
                    <?php endforeach; ?>
                    <input type="range" id="lp-tiempo" min="0" max="100" step="1" value="60" aria-label="Semana de la obra" hidden>
                    <span class="lp-hoy" aria-hidden="true"><b></b></span>
                </div>
            </div>
            <p class="lp-prog-pie">Arrastra sobre el programa y mira cómo se construye. Modelo ilustrativo de un proyecto de ejemplo.</p>
        </div>
    </div>

    <div class="lp-wrap lp-bim-dos">
        <figure>
            <div class="lp-comp" style="--x:50">
                <img src="/build/img/landing/bim-modelo-1800.webp" srcset="/build/img/landing/bim-modelo-1000.webp 1000w, /build/img/landing/bim-modelo-1800.webp 1800w" sizes="(max-width: 1000px) 96vw, 700px" width="1800" height="967" loading="lazy" alt="Planta del modelo BIM con racks, equipos, muros y estructura a color">
                <img class="lp-comp-a" src="/build/img/landing/bim-plano-1800.webp" srcset="/build/img/landing/bim-plano-1000.webp 1000w, /build/img/landing/bim-plano-1800.webp 1800w" sizes="(max-width: 1000px) 96vw, 700px" width="1800" height="967" loading="lazy" alt="La misma planta como plano de líneas, con ejes y cotas">
                <span class="lp-comp-l" aria-hidden="true"><i class="fa-solid fa-left-right"></i></span>
                <b class="lp-comp-t izq" aria-hidden="true">Plano</b><b class="lp-comp-t der" aria-hidden="true">Modelo</b>
                <input type="range" min="0" max="100" value="50" aria-label="Comparar plano y modelo" hidden>
            </div>
            <figcaption><strong>De tu plano al modelo.</strong> Arrastra la línea para comparar.</figcaption>
        </figure>
        <figure>
            <img class="lp-choque" src="/build/img/landing/bim-choque-700.webp" srcset="/build/img/landing/bim-choque-700.webp 700w, /build/img/landing/bim-choque-1200.webp 1200w" sizes="(max-width: 1000px) 96vw, 460px" width="1200" height="800" loading="lazy" alt="Ducto azul que atraviesa una armadura naranja, con el punto de choque marcado en rojo">
            <figcaption><strong>El choque se resuelve en pantalla.</strong> Este ducto cruza la armadura: se corrige antes de fabricarlo.</figcaption>
        </figure>
    </div>
</section>
