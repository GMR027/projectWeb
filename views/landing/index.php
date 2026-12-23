<?php
use Classes\LandingContenido;

$whatsappUrl = $whatsappUrl ?? '';
$whatsapp = $whatsapp ?? '';
$contacto = $contacto ?? '';
$demoDisponible = !empty($demoDisponible);

$faq = [
    ['¿Tengo que contratar el servicio para usar la plataforma?', 'No. Puedes contratar solo la plataforma y operarla con tu gente; te ayudamos con el alta y la capacitación. Si prefieres delegar el seguimiento, la plataforma va incluida.'],
    ['¿Cuánto cuesta?', 'La plataforma depende de cuántas obras y personas la usarán. El servicio, del tamaño de la obra, su etapa y cuánto quieras delegar. Después de la llamada recibes un precio cerrado por escrito, sin compromiso.'],
    ['Ya tengo mi programa en MS Project o Primavera. ¿Se pierde?', 'No. Se importa desde MS Project (guardado como XML) y desde Primavera P6 (XML o XER), y lo revisas antes de aplicarlo. También puedes exportar en XML para volver a abrirlo en MS Project.'],
    ['Mi obra ya empezó, ¿sirve de algo?', 'Sí. Se parte de tu programa actual y del avance real, y desde ahí se replantea lo que falta.'],
    ['¿Funciona si en la obra no hay internet?', 'El reporte de campo se puede llenar sin señal y se sube solo cuando vuelve la conexión. El modo sin conexión se activa en cada equipo.'],
    ['¿Mi gente la va a usar?', 'Cada persona ve solo lo que le toca: el residente reporta en una pantalla de celular, compras ve materiales y tu cliente únicamente consulta. No todos tienen que aprender todo.'],
    ['Si me llevan el control, ¿cómo saben qué pasa sin estar en la obra?', 'Tu residente reporta avance, fotos y novedades cada semana. Con eso actualizamos el programa y en la junta se valida todo. Si hace falta recorrer el sitio, programamos una visita y se cotiza aparte.'],
    ['¿Sustituyen a mi residente o supervisor?', 'No. Residencia, supervisión, cálculo, responsiva técnica y decisiones de construcción siguen siendo de tu empresa.'],
    ['¿También llevan costos, estimaciones o contratos?', 'No como servicio. La plataforma tiene herramientas para eso y tu gente puede usarlas, pero los números y los contratos los lleva tu empresa.'],
    ['¿El modelo BIM viene con la plataforma?', 'No. Es un servicio adicional que se cotiza aparte, a partir de tus planos en PDF o DWG. Muestra lo que dicen los planos: no sustituye el cálculo ni la firma del proyectista.'],
    ['¿Qué pasa con mi información si me voy?', 'Es tuya. Puedes exportar tus programas y documentos cuando quieras.'],
];
?>
<?php include __DIR__ . '/_nav.php'; ?>

<main id="contenido">
<?php include __DIR__ . '/_portada.php'; ?>
<?php include __DIR__ . '/_problema.php'; ?>
<?php include __DIR__ . '/_cadena.php'; ?>
<?php include __DIR__ . '/_recorrido.php'; ?>
<?php include __DIR__ . '/_ventajas.php'; ?>
<?php include __DIR__ . '/_laminas.php'; ?>
<?php include __DIR__ . '/_ofertas.php'; ?>
<?php include __DIR__ . '/_bim.php'; ?>

<section class="lp-sec" id="faq" aria-labelledby="lp-faq-t">
    <div class="lp-wrap lp-faq-sec">
        <h2 id="lp-faq-t">Preguntas que nos harías en la llamada</h2>
        <div class="lp-faq">
            <?php foreach ($faq as [$q, $a]): ?>
                <details><summary><?php echo s($q); ?></summary><p><?php echo s($a); ?></p></details>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php include __DIR__ . '/_contacto.php'; ?>
</main>

<footer class="lp-foot">
    <div class="lp-wrap lp-foot-in">
        <div>
            <a href="#top" class="lp-logo"><span class="lp-logo-i"><i class="fa-solid fa-helmet-safety" aria-hidden="true"></i></span> ProjectWeb</a>
            <p>Plataforma de control de obra para constructoras en México.</p>
        </div>
        <nav aria-label="Secciones">
            <a href="#plataforma">La plataforma</a>
            <a href="#recorrido">Pantallas</a>
            <a href="#laminas">Láminas</a>
            <a href="#servicio">Servicios</a>
            <a href="#bim">Modelado BIM</a>
        </nav>
        <nav aria-label="Accesos">
            <?php if ($demoDisponible): ?><a href="/demo">Ver el demo</a><?php endif; ?>
            <a href="/login">Iniciar sesión</a>
            <a href="#contacto">Contacto</a>
            <a href="/terminos">Términos y condiciones</a>
        </nav>
    </div>
    <p class="lp-wrap lp-foot-c">© <?php echo date('Y'); ?> ProjectWeb</p>
</footer>
<?php if ($whatsappUrl): ?><a class="lp-wa" href="<?php echo s($whatsappUrl); ?>" target="_blank" rel="noopener" aria-label="Escribir por WhatsApp"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></a><?php endif; ?>
