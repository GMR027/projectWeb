<?php
// «Se captura una vez»: un hecho de obra y todo lo que se actualiza con él. Cada efecto existe en la
// plataforma (ParteDiario::aplicarAvance, Dependencias::propagar, Salud::riesgosActividades). Cifras de ejemplo.
$hechos = [
    ['avance', 'fa-mobile-screen-button', 'El residente reporta avance', 'Desde el celular, al cerrar el día: ductería al 60 %.', [
        ['fa-list-check', 'Programa', 'Ductería', '45 %', '60 %'],
        ['fa-chart-line', 'Curva S', 'Avance real de la obra', '37 %', '38 %'],
        ['fa-sheet-plastic', 'Vplan', 'Tabla de tareas de la lámina', '45 %', '60 %'],
        ['fa-binoculars', 'Lookahead', 'La misma actividad, esta semana', '45 %', '60 %'],
        ['fa-file-lines', 'Reporte ejecutivo', 'Avance del día, listo para enviar', 'ayer', 'hoy'],
    ]],
    ['material', 'fa-truck-ramp-box', 'Un equipo no está aprobado', 'Faltan tres semanas para montar el chiller y el submittal sigue en revisión.', [
        ['fa-truck-ramp-box', 'Materiales', 'Chiller de 250 TR', 'en revisión', 'urgente'],
        ['fa-list-check', 'Programa', 'Montaje de chillers', 'normal', 'en riesgo'],
        ['fa-binoculars', 'Lookahead', 'Misma actividad, misma alerta', 'normal', 'en riesgo'],
        ['fa-heart-pulse', 'Salud del proyecto', 'Semáforo de la obra', 'verde', 'amarillo'],
    ]],
    ['fecha', 'fa-calendar-days', 'La estructura se atrasa 4 días', 'Cambias una sola fecha. Con las dependencias automáticas, lo demás se acomoda.', [
        ['fa-diagram-project', 'Dependencias', 'Cubierta, muros y fachada', '3 mar', '9 mar'],
        ['fa-calendar-days', 'Calendario', 'Domingos y festivos', 'a mano', 'se saltan solos'],
        ['fa-chart-gantt', 'Línea de tiempo', 'Barras y ruta crítica', 'antes', 'recorridas'],
        ['fa-timeline', 'Línea base', 'Contra lo que se prometió', '0 días', '+4 días'],
    ]],
];
?>
<section class="lp-sec lp-dark lp-sec-cadena" id="plataforma" aria-labelledby="lp-cad-t">
    <div class="lp-wrap">
        <div class="lp-head">
            <h2 id="lp-cad-t">Se captura una vez y toda la obra se entera</h2>
            <p>Programa, planos, materiales y reportes usan los mismos datos. Nadie vuelve a teclear y nadie llega a la junta con otra cifra. Elige qué pasó en la obra:</p>
        </div>
        <div class="lp-cadena">
            <div class="lp-hechos" role="tablist" aria-label="Qué pasó en la obra" aria-orientation="vertical">
                <?php foreach ($hechos as $i => [$k, $ico, $titulo, $texto]): ?>
                    <button type="button" role="tab" id="lp-hecho-<?php echo $k; ?>" aria-controls="lp-efecto-<?php echo $k; ?>" aria-selected="<?php echo $i ? 'false' : 'true'; ?>" tabindex="<?php echo $i ? '-1' : '0'; ?>">
                        <i class="fa-solid <?php echo $ico; ?>" aria-hidden="true"></i><span><strong><?php echo s($titulo); ?></strong><small><?php echo s($texto); ?></small></span>
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="lp-efectos">
                <?php foreach ($hechos as $i => [$k, , , , $efectos]): ?>
                    <ul role="tabpanel" id="lp-efecto-<?php echo $k; ?>" aria-labelledby="lp-hecho-<?php echo $k; ?>" tabindex="0"<?php echo $i ? ' hidden' : ''; ?>>
                        <?php foreach ($efectos as $n => [$ico, $donde, $que, $antes, $despues]): ?>
                            <li style="--n:<?php echo $n; ?>"><i class="fa-solid <?php echo $ico; ?>" aria-hidden="true"></i><span><strong><?php echo s($donde); ?></strong><small><?php echo s($que); ?></small></span><span class="lp-paso"><s><?php echo s($antes); ?></s><b><?php echo s($despues); ?></b></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
                <p class="lp-nota">Cifras de ejemplo.</p>
            </div>
        </div>
    </div>
</section>
