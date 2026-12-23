<?php
// Barra superior de la landing: transparente sobre el video y sólida al bajar (clase `fija`, public/vendor/landing.js).
// $base = '' en la landing (anclas locales) o '/' desde otras páginas.
$base = $base ?? '';
$demoDisponible = !empty($demoDisponible);
?>
<a class="lp-skip" href="#contenido">Saltar al contenido</a>
<header class="lp-nav" id="top">
    <div class="lp-wrap lp-nav-in">
        <a href="/" class="lp-logo" aria-label="ProjectWeb · inicio"><span class="lp-logo-i"><i class="fa-solid fa-helmet-safety"></i></span> ProjectWeb</a>
        <button type="button" class="lp-burger" id="lp-burger" aria-expanded="false" aria-controls="lp-links" aria-label="Abrir menú"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
        <nav class="lp-links" id="lp-links" aria-label="Secciones de la página">
            <a href="<?php echo $base; ?>#plataforma">La plataforma</a>
            <a href="<?php echo $base; ?>#ventajas">Ventajas</a>
            <a href="<?php echo $base; ?>#servicio">Servicios</a>
            <a href="<?php echo $base; ?>#bim">Modelado BIM</a>
            <a href="<?php echo $base; ?>#faq">Preguntas</a>
            <a href="/login">Iniciar sesión</a>
            <a href="<?php echo $base; ?>#contacto" class="lp-btn lp-btn-primary lp-btn-sm">Solicitar propuesta</a>
        </nav>
    </div>
</header>
