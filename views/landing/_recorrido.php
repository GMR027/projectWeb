<?php
// Recorrido por la plataforma: pestañas con capturas reales del proyecto demo.
$vistas = [
    ['programa', 'Programa', 'Toda la obra en una sola lista', 'Partidas, avance, restricciones y días hábiles restantes. Si una fecha se mueve, lo que depende de ella también.', 'Programa de obra con 52 actividades, avance ponderado de 38 % y ocho restricciones activas'],
    ['lineatiempo', 'Línea de tiempo', 'Ve qué se cruza esta semana', 'Cada especialidad con su color, la línea de hoy y una alerta donde algo está frenado.', 'Diagrama de barras diario con actividades de fachada, eléctrica, hidrosanitaria y enfriamiento'],
    ['vplan', 'Vplan', 'El programa, encima del plano', 'Una lámina por frente con plano, tareas y pendientes. En la junta todos señalan lo mismo.', 'Lámina con la planta por zonas de avance, tareas de estructura, lista de pendientes y restricciones'],
    ['lookahead', 'Lookahead', 'Lo que viene, antes de que llegue', 'La semana actual y las siguientes, día por día, con lo que está listo y lo que aún falta liberar.', 'Tabla de las próximas semanas con días programados, avance y actividades atrasadas'],
    ['msr', 'Materiales', 'Ninguna compra se queda en el olvido', 'Aprobación, compra y entrega de cada equipo. La fecha vencida se pinta de rojo sola.', 'Reporte de materiales con fotografía, zona, estatus de aprobación y fechas de compra y entrega'],
    ['catalogo', 'Catálogo', 'Cada pieza con su foto y su ficha', 'Todos los materiales con código, zona y ficha técnica. Marcas lo comprado y lo entregado desde la misma lista.', 'Lista de materiales con fotografía, código, zona y botones de comprado y entregado'],
    ['restricciones', 'Restricciones', 'Lo que frena, con nombre y fecha', 'Cada bloqueo queda ligado a su actividad, con tipo, responsable y fecha límite. Lo resuelto se guarda en el historial.', 'Tablero de restricciones con una activa, once resueltas y el detalle por actividad'],
    ['curvas', 'Curvas', 'El ritmo real de cada frente', 'Lo planeado contra lo ejecutado, semana a semana, para saber si el paso alcanza.', 'Curva de concreto colado: volumen planeado contra real por semana y acumulado'],
    ['maestra', 'Gráfica maestra', 'Todas las especialidades en una gráfica', 'La línea continua es lo planeado y la punteada lo real. Se ve de inmediato quién va adelante y quién se quedó.', 'Gráfica con el avance acumulado planeado y real de comunicaciones, control de acceso y cableado'],
];
// Medidas de cada captura: [ancho chico, ancho grande, alto grande]
$medidas = ['lineatiempo' => [1200, 1920, 1200], 'curvas' => [960, 1600, 640], 'catalogo' => [960, 1513, 888], 'restricciones' => [960, 1542, 662], 'maestra' => [960, 1548, 712]];
// Señales sobre cada captura: [x %, y %, texto, lado de la etiqueta (opcional; si no, a la izquierda desde el 60 %)]
$senales = [
    'programa' => [[84.5, 29.5, 'Avance ponderado de toda la obra'], [43.5, 41, 'Lo que hoy está frenado']],
    'lineatiempo' => [[65, 48.5, 'La línea de hoy'], [92, 58, 'Alerta: tiene una restricción']],
    'vplan' => [[46.5, 50, 'Tramo en montaje'], [80, 66, 'Lo que frena esta zona']],
    'lookahead' => [[26, 32, 'Actividad atrasada'], [52, 39, '¿Está lista para ejecutarse?']],
    'msr' => [[59, 25, 'Aprobado por el cliente'], [76, 52, 'Compra vencida']],
    'catalogo' => [[74.5, 35, 'Se marca al recibirlo', 'der'], [80, 65.5, 'Enlace y ficha en PDF', 'der']],
    'restricciones' => [[60, 63, 'Sigue frenando la actividad', 'der'], [65, 14, 'Con historial', 'der']],
    'maestra' => [[36.8, 41.4, 'Va adelante de lo planeado', 'izq'], [47.5, 76.4, 'Aquí despegó el cableado']],
    'curvas' => [[66.3, 23, 'Lo ejecutado, un paso abajo de lo planeado'], [82, 45, 'Hoy']],
];
?>
<section class="lp-sec lp-sec-claro" id="recorrido" aria-labelledby="lp-rec-t">
    <div class="lp-wrap">
        <div class="lp-head">
            <h2 id="lp-rec-t">Así se ve por dentro</h2>
            <p>Pantallas reales de la plataforma con información de obra. Elige una herramienta y mira cómo resuelve su parte.</p>
        </div>
        <div class="lp-tabs" role="tablist" aria-label="Herramientas de la plataforma">
            <?php foreach ($vistas as $i => [$k, $nombre]): ?>
                <button type="button" role="tab" id="lp-tab-<?php echo $k; ?>" aria-controls="lp-panel-<?php echo $k; ?>" aria-selected="<?php echo $i === 0 ? 'true' : 'false'; ?>" tabindex="<?php echo $i === 0 ? '0' : '-1'; ?>"><?php echo s($nombre); ?></button>
            <?php endforeach; ?>
        </div>
        <div>
        <?php foreach ($vistas as $i => [$k, $nombre, $titulo, $texto, $alt]):
            [$c, $g, $alto] = $medidas[$k] ?? [960, 1600, 1000]; ?>
            <div class="lp-panel" role="tabpanel" id="lp-panel-<?php echo $k; ?>" aria-labelledby="lp-tab-<?php echo $k; ?>" tabindex="0"<?php echo $i ? ' hidden' : ''; ?>>
                <div class="lp-panel-txt"><h3><?php echo s($titulo); ?></h3><p><?php echo s($texto); ?></p></div>
                <div class="lp-pantalla"><picture>
                    <source type="image/webp" srcset="/build/img/landing/pw-<?php echo $k; ?>-<?php echo $c; ?>.webp <?php echo $c; ?>w, /build/img/landing/pw-<?php echo $k; ?>-<?php echo $g; ?>.webp <?php echo $g; ?>w" sizes="(max-width: 1240px) 94vw, 1180px">
                    <img src="/build/img/landing/pw-<?php echo $k; ?>.jpg" alt="<?php echo s($alt); ?>" width="<?php echo $g; ?>" height="<?php echo $alto; ?>" loading="lazy" decoding="async">
                </picture>
                <?php foreach ($senales[$k] as $senal): [$x, $y, $txt] = $senal; ?><span class="lp-senal<?php echo ($senal[3] ?? ($x > 60 ? 'izq' : 'der')) === 'izq' ? ' izq' : ''; ?>" style="left:<?php echo $x; ?>%;top:<?php echo $y; ?>%"><i></i><b><?php echo s($txt); ?></b></span><?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
        <div class="lp-tour-pie">
            <?php if ($demoDisponible): ?><a href="/demo" class="lp-btn lp-btn-linea">Abrir el demo</a> <span>Sin registro y de solo lectura.</span><?php endif; ?>
        </div>
        <details class="lp-todas" id="herramientas">
            <summary>Ver las <?php echo \Classes\LandingContenido::total(); ?> herramientas de la plataforma</summary>
            <div class="lp-mosaico">
                <?php foreach (\Classes\LandingContenido::frentes() as $f): ?>
                    <section aria-label="<?php echo s($f['titulo']); ?>">
                        <h3><?php echo s($f['titulo']); ?></h3>
                        <ul><?php foreach ($f['herramientas'] as [$nombre, $icono, $detalle]): ?><li title="<?php echo s($detalle); ?>"><i class="fa-solid <?php echo s($icono); ?>" aria-hidden="true"></i> <?php echo s($nombre); ?></li><?php endforeach; ?></ul>
                    </section>
                <?php endforeach; ?>
            </div>
        </details>
    </div>
</section>
