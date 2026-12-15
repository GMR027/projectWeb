<?php
// Barra superior de la landing. $base = '' en la landing (anclas locales) o '/' desde otras páginas.
$base = $base ?? '';
$whatsappUrl = $whatsappUrl ?? '';
?>
<a class="lp-skip" href="#contenido">Saltar al contenido</a>
<header class="lp-nav" id="top">
    <div class="lp-wrap lp-nav-in">
        <a href="/" class="lp-logo" aria-label="ProjectWeb · inicio"><span class="lp-logo-i"><i class="fa-solid fa-helmet-safety"></i></span> ProjectWeb</a>
        <input type="checkbox" id="lp-menu" class="lp-menu-chk" aria-label="Abrir o cerrar menú">
        <?php if ($whatsappUrl): ?><a href="<?php echo s($whatsappUrl); ?>" class="lp-btn lp-btn-wa lp-btn-sm lp-nav-wa-movil" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> <span>WhatsApp</span></a><?php endif; ?>
        <label for="lp-menu" class="lp-burger" aria-hidden="true"><i class="fa-solid fa-bars"></i></label>
        <nav class="lp-links" aria-label="Secciones de la página">
            <a href="<?php echo $base; ?>#servicio">Servicio</a>
            <a href="<?php echo $base; ?>#niveles">Niveles</a>
            <a href="<?php echo $base; ?>#modulos">Módulos</a>
            <a href="<?php echo $base; ?>#proceso">Cómo funciona</a>
            <a href="<?php echo $base; ?>#contacto">Contacto</a>
            <?php if ($whatsappUrl): ?><a href="<?php echo s($whatsappUrl); ?>" class="lp-btn lp-btn-wa lp-btn-sm" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a><?php endif; ?>
            <a href="/login" class="lp-btn lp-btn-primary lp-btn-sm"><i class="fa-solid fa-arrow-right-to-bracket"></i> Iniciar sesión</a>
        </nav>
    </div>
</header>
