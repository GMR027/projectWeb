<?php
// Portada con video de obra en bucle. La foto fija es lo primero que se pinta (y lo único que se ve sin JavaScript,
// con ahorro de datos o con movimiento reducido); public/vendor/landing.js arranca el video encima.
$hechosPortada = [
    [\Classes\LandingContenido::total() . ' herramientas', 'en la misma cuenta'],
    ['MS Project y P6', 'se importa tu programa'],
    ['Con o sin señal', 'el reporte de campo se sube solo'],
    ['Nada que instalar', 'funciona desde el navegador'],
];
?>
<section class="lp-hero" id="lp-portada" aria-labelledby="lp-hero-t">
    <div class="lp-hero-media" aria-hidden="true">
        <picture>
            <source media="(max-width: 760px)" srcset="/build/img/landing/portada-movil.webp">
            <img src="/build/img/landing/portada-1600.webp" width="1600" height="900" alt="" fetchpriority="high">
        </picture>
        <video id="lp-video" muted loop playsinline preload="none" tabindex="-1">
            <source src="/build/video/portada-movil.mp4" type="video/mp4" media="(max-width: 760px)">
            <source src="/build/video/portada-1080.webm" type='video/webm; codecs="av01.0.08M.08"'>
            <source src="/build/video/portada-1080.mp4" type="video/mp4">
        </video>
    </div>
    <div class="lp-wrap lp-hero-in">
        <h1 id="lp-hero-t">Toda tu obra <em>al día</em>, en una sola plataforma</h1>
        <div class="lp-hero-pie">
            <p>Programa, planos, materiales y reportes de campo, conectados. Ves el atraso antes de que te cueste.</p>
            <div class="lp-cta">
                <a href="#contacto" class="lp-btn lp-btn-primary">Solicitar propuesta</a>
                <?php if ($demoDisponible): ?><a href="/demo" class="lp-btn lp-btn-borde">Ver el demo</a><?php endif; ?>
            </div>
        </div>
        <ul class="lp-datos">
            <?php foreach ($hechosPortada as [$dato, $detalle]): ?><li><strong><?php echo s($dato); ?></strong><span><?php echo s($detalle); ?></span></li><?php endforeach; ?>
        </ul>
    </div>
    <button type="button" class="lp-pausa" id="lp-pausa" aria-label="Pausar el video de fondo" hidden><i class="fa-solid fa-pause" aria-hidden="true"></i></button>
</section>
