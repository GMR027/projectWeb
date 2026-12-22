<?php // Servicio ADICIONAL de modelado BIM. No es una función de la plataforma: va después de la oferta y en tamaño menor. ?>
<section class="lp-sec lp-sec-bim" id="bim" aria-labelledby="lp-bim-t">
    <div class="lp-wrap lp-bim">
        <div class="lp-bim-txt">
            <p class="lp-extra">Servicio adicional</p>
            <h2 id="lp-bim-t">¿Solo tienes planos? También los modelamos</h2>
            <p>Hacemos el modelo BIM de tu obra a partir de tus planos: revisión de interferencias, cantidades y vistas para tus juntas.</p>
            <p>Se cotiza aparte y no lo necesitas para usar la plataforma.</p>
            <a href="#contacto" class="lp-btn lp-btn-linea" data-interes="<?php echo s(\Classes\OfertaServicios::INTERES_BIM); ?>">Cotizar un modelo</a>
        </div>
        <figure>
            <div class="lp-comp" style="--x:50">
                <img src="/build/img/landing/bim-modelo-1800.webp" srcset="/build/img/landing/bim-modelo-1000.webp 1000w, /build/img/landing/bim-modelo-1800.webp 1800w" sizes="(max-width: 1000px) 96vw, 760px" width="1800" height="967" loading="lazy" alt="Planta del modelo BIM con racks, equipos, muros y estructura a color">
                <img class="lp-comp-a" src="/build/img/landing/bim-plano-1800.webp" srcset="/build/img/landing/bim-plano-1000.webp 1000w, /build/img/landing/bim-plano-1800.webp 1800w" sizes="(max-width: 1000px) 96vw, 760px" width="1800" height="967" loading="lazy" alt="La misma planta como plano de líneas, con ejes y cotas">
                <span class="lp-comp-l" aria-hidden="true"><i class="fa-solid fa-left-right"></i></span>
                <b class="lp-comp-t izq" aria-hidden="true">Plano</b><b class="lp-comp-t der" aria-hidden="true">Modelo</b>
                <input type="range" min="0" max="100" value="50" aria-label="Comparar plano y modelo" hidden>
            </div>
            <figcaption>Arrastra la línea para comparar el plano con su modelo.</figcaption>
        </figure>
    </div>
</section>
