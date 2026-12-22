<?php
// Portada: el modelo del proyecto demo se construye al arrastrar sobre su programa (public/vendor/landing.js).
// Fotogramas obra4d-00…20 cada 5 %. Sin JavaScript queda fijo en «hoy» (fotograma 12 = 60 %).
$fases = [   // [nombre, inicio %, fin %, color]
    ['Cimentación', 1, 19, '#64788a'],
    ['Estructura', 19, 34, '#cf3f08'],
    ['Cubierta y muros', 34, 57, '#8a98a5'],
    ['Fachada', 56, 66, '#0f766e'],
    ['Instalaciones', 57, 72, '#1d6fb8'],
    ['Sala blanca y entrega', 71, 100, '#0d1b2a'],
];
?>
<section class="lp-hero" aria-labelledby="lp-hero-t" id="lp-obra" style="--p:60">
    <div class="lp-hero-in">
        <div class="lp-hero-txt">
            <h1 id="lp-hero-t">Toda tu obra al día, en una sola plataforma</h1>
            <p>Programa, planos, materiales y reportes de campo, conectados. Ves el atraso antes de que te cueste. Úsala con tu gente o deja que llevemos el control por ti.</p>
            <div class="lp-cta">
                <a href="#contacto" class="lp-btn lp-btn-primary">Solicitar propuesta</a>
                <?php if ($demoDisponible): ?><a href="/demo" class="lp-btn lp-btn-linea">Ver el demo</a><?php endif; ?>
            </div>
        </div>
        <div class="lp-4d">
            <img src="/build/img/landing/obra4d-12-1600.webp" srcset="/build/img/landing/obra4d-12-900.webp 900w, /build/img/landing/obra4d-12-1600.webp 1600w" sizes="(max-width: 1000px) 120vw, 66vw" width="1600" height="840" fetchpriority="high" alt="Modelo de un centro de datos a media construcción: estructura naranja, ductos azules, muros y fachada de cristal en montaje">
            <canvas width="1600" height="840" aria-hidden="true" hidden></canvas>
            <span class="lp-aviso" aria-hidden="true"><i class="fa-solid fa-triangle-exclamation"></i> Chillers: la compra ya venció</span>
        </div>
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
</section>
