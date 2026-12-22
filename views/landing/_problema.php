<?php
// Lo que hoy le pasa a la constructora y qué cambia con la plataforma.
$cambios = [
    ['El programa se hizo para firmar el contrato y nadie lo volvió a tocar.', 'El programa sigue vivo', 'Cada avance y cada fecha se registran ahí mismo. Sabes esta semana si vas atrasado, no al cierre del mes.'],
    ['La cuadrilla llega y el material todavía no está ni pedido.', 'El material avisa antes', 'Cada material está ligado a la actividad que lo necesita. Si falta aprobarlo, la actividad se marca en riesgo hasta 30 días antes.'],
    ['La junta se va en discutir qué pasó y de quién fue la culpa.', 'La junta sirve para decidir', 'Plano, avance y pendientes en la misma lámina. Los acuerdos salen con responsable y fecha.'],
    ['Fotos, acuerdos y cambios se pierden entre chats y correos.', 'Todo queda con fecha y evidencia', 'Reportes diarios, minutas, fotos y órdenes de cambio en el expediente de la obra. Si hay un reclamo, tienes con qué responder.'],
];
?>
<section class="lp-sec" id="problema" aria-labelledby="lp-prob-t">
    <div class="lp-wrap">
        <div class="lp-head">
            <h2 id="lp-prob-t">No te falta un programa. Te falta que siga vivo.</h2>
            <p>La obra cambia todos los días. Cuando el programa, los planos y las compras viven en archivos distintos, el atraso se descubre cuando ya cuesta dinero.</p>
        </div>
        <div class="lp-cambios">
            <div class="lp-cambios-cab" aria-hidden="true"><span>Lo que pasa hoy</span><span>Con ProjectWeb</span></div>
            <?php foreach ($cambios as [$hoy, $titulo, $texto]): ?>
                <div class="lp-cambio">
                    <p class="lp-cambio-hoy"><?php echo s($hoy); ?></p>
                    <div><h3><?php echo s($titulo); ?></h3><p><?php echo s($texto); ?></p></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
