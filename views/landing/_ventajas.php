<?php
// Qué gana cada persona de la empresa y comparación honesta con lo que ya usan (por tipo de herramienta, sin marcas rivales).
$roles = [
    ['foto-junta', 'Dirección', '¿Cómo van mis obras?', 'Avance, atrasos y alertas de todas las obras en un tablero, sin esperar a que alguien arme el reporte.'],
    ['foto-campo', 'Residencia', '¿Qué sigue y qué me frena?', 'Las próximas semanas día por día. Reporta avance, personal y fotos desde el celular, también donde no hay señal.'],
    ['foto-acero', 'Compras', '¿Qué pido primero?', 'Cada material con su aprobación, compra y entrega, ligado a la actividad que lo espera. Lo vencido se pinta de rojo.'],
    ['foto-edificio', 'Tu cliente', '¿En qué va lo que pagué?', 'Consulta el avance con un enlace de solo lectura. Ve lo que tú decides mostrar y no puede mover nada.'],
];
$comparacion = [
    ['Actualizar una fecha', 'Se cambia una vez y se recorre lo que depende de ella', 'Se corrige archivo por archivo', 'Se recorre el programa, lo demás no'],
    ['Materiales y aprobaciones', 'Ligados a la actividad que los espera', 'En otra hoja, sin aviso', 'Fuera del programa'],
    ['Avance sobre el plano', 'Láminas con zonas, tareas y pendientes', 'Se colorea a mano para cada junta', 'No incluido'],
    ['Reporte de campo', 'Desde el celular, y actualiza el avance', 'Fotos y mensajes por ordenar', 'Alguien lo vuelve a capturar'],
    ['Explicar un atraso', 'Línea base, historial y evidencias', 'Buscar entre chats y versiones', 'Línea base, sin evidencias'],
    ['Lo que ve tu cliente', 'Un enlace de solo lectura al día', 'El último archivo que le mandaste', 'Un PDF exportado'],
];
?>
<section class="lp-sec" id="ventajas" aria-labelledby="lp-ven-t">
    <div class="lp-wrap">
        <div class="lp-head">
            <h2 id="lp-ven-t">Lo que gana tu empresa</h2>
            <p>Cada quien encuentra su respuesta sin interrumpir a los demás. Tú dejas de perseguir información y empiezas a decidir con ella.</p>
        </div>
        <div class="lp-roles">
            <?php foreach ($roles as [$foto, $quien, $pregunta, $respuesta]): ?>
                <div><img src="/build/img/landing/<?php echo $foto; ?>-640.webp" srcset="/build/img/landing/<?php echo $foto; ?>-640.webp 640w, /build/img/landing/<?php echo $foto; ?>-1100.webp 1100w" sizes="(max-width: 640px) 94vw, (max-width: 1000px) 46vw, 600px" width="640" height="480" alt="" loading="lazy" decoding="async">
                    <span><?php echo s($quien); ?></span><h3><?php echo s($pregunta); ?></h3><p><?php echo s($respuesta); ?></p></div>
            <?php endforeach; ?>
        </div>

        <h3 class="lp-compara-t" id="lp-compara-t">Comparado con lo que ya usas</h3>
        <table class="lp-compara" aria-labelledby="lp-compara-t">
            <thead><tr><td></td><th scope="col">ProjectWeb</th><th scope="col">Excel y WhatsApp</th><th scope="col">Solo un programa de Gantt</th></tr></thead>
            <tbody>
                <?php foreach ($comparacion as [$tema, $pw, $excel, $gantt]): ?>
                    <tr><th scope="row"><?php echo s($tema); ?></th><td data-t="ProjectWeb"><?php echo s($pw); ?></td><td data-t="Excel y WhatsApp"><?php echo s($excel); ?></td><td data-t="Solo Gantt"><?php echo s($gantt); ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="lp-compara-pie"><strong>No empiezas de cero.</strong> Importas tu programa de MS Project o Primavera P6, trabajas desde el navegador sin instalar nada y exportas a PDF, Excel o XML cuando quieras. Tu información es tuya.</p>
    </div>
</section>
