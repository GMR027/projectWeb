<?php
use Classes\OfertaServicios;
?>
<section class="lp-sec" id="servicio" aria-labelledby="lp-serv-t">
    <div class="lp-wrap">
        <div class="lp-head">
            <h2 id="lp-serv-t">Dos formas de tener el control</h2>
            <p>La plataforma es la misma. Tú eliges quién la opera, y puedes cambiar después sin volver a capturar.</p>
        </div>
        <div class="lp-puertas">
            <?php foreach (array_filter(OfertaServicios::PUERTAS, fn($p) => empty($p['adicional'])) as $p): ?>
                <article class="lp-puerta<?php echo $p['principal'] ? ' lp-puerta-top' : ''; ?>">
                    <div class="lp-puerta-img"><img src="/build/img/landing/<?php echo s($p['imagen']); ?>" alt="" width="960" height="600" loading="lazy"></div>
                    <h3><?php echo s($p['nombre']); ?></h3>
                    <p class="lp-puerta-para"><?php echo s($p['para']); ?></p>
                    <ul>
                        <?php foreach ($p['incluye'] as $x): ?><li><i class="fa-solid fa-check" aria-hidden="true"></i> <?php echo s($x); ?></li><?php endforeach; ?>
                    </ul>
                    <a href="#contacto" class="lp-btn <?php echo $p['principal'] ? 'lp-btn-primary' : 'lp-btn-linea'; ?>" data-interes="<?php echo s($p['interes']); ?>"><?php echo s($p['cta']); ?></a>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="lp-sec lp-sec-junta" id="proceso" aria-labelledby="lp-proc-t">
    <div class="lp-wrap lp-proceso">
        <div>
            <h2 id="lp-proc-t">Si nos delegas el control, así va cada semana</h2>
            <p class="lp-arr">En dos o tres semanas montamos programa, plano visual, lista de materiales y accesos. Después:</p>
            <ol class="lp-semana">
                <?php foreach (OfertaServicios::SEMANA as [$dia, $t, $d]): ?>
                    <li><span><?php echo s($dia); ?></span><div><strong><?php echo s($t); ?></strong><p><?php echo s($d); ?></p></div></li>
                <?php endforeach; ?>
            </ol>
            <p class="lp-nota">Los días se acuerdan según tu junta. Si hace falta recorrer el sitio, se programa una visita y se cotiza aparte.</p>
        </div>
        <figure class="lp-informe">
            <figcaption><strong>Informe ejecutivo</strong><span>Ejemplo</span></figcaption>
            <div class="lp-informe-kpis">
                <div><b>38 %</b><small>avance ponderado</small></div>
                <div><b>8</b><small>restricciones activas</small></div>
                <div><b>153</b><small>días hábiles restantes</small></div>
            </div>
            <svg class="lp-curva" viewBox="0 0 520 170" role="img" aria-label="Curva de ejemplo: el avance real va ligeramente debajo del programado">
                <path d="M0 40h520M0 80h520M0 120h520M0 160h520" class="c-g"/><path d="M0 158C90 150 130 128 200 92S360 22 520 12" class="c-p"/><path d="M0 159C90 153 135 136 200 106S268 76 290 68" class="c-r" pathLength="1"/><circle cx="290" cy="68" r="7" class="c-h"/><text x="304" y="88">Real</text><text x="414" y="60">Programado</text>
            </svg>
            <h4>Necesita tu decisión</h4>
            <ul>
                <li><b>Chiller de 250 TR.</b> La fecha de compra ya venció. Confirma proveedor.</li>
                <li><b>Cristal templado.</b> Tres semanas más de entrega: aprobar cambio de secuencia en fachada.</li>
                <li><b>Rociadores.</b> Liberar el cuarto de bombas para iniciar el montaje.</li>
            </ul>
        </figure>
    </div>
</section>
