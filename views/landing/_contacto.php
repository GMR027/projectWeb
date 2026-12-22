<?php use Classes\OfertaServicios; ?>
<section class="lp-sec lp-dark" id="contacto" aria-labelledby="lp-cont-t">
    <div class="lp-wrap lp-contacto">
        <div>
            <h2 id="lp-cont-t">Cuéntanos de tu obra</h2>
            <p>Atendemos pocas obras a la vez para darle a cada una el seguimiento que necesita.</p>
            <ol class="lp-pasos">
                <li><strong>Llamada de 30 minutos.</strong> Revisamos tipo de obra, etapa y qué te urge resolver. No tiene costo.</li>
                <li><strong>Propuesta por escrito.</strong> Alcance, calendario de arranque y precio cerrado para tu obra.</li>
                <li><strong>Arranque.</strong> Nos compartes programa, planos y materiales, y empezamos a montar.</li>
            </ol>
            <?php if ($whatsappUrl): ?>
                <a class="lp-btn lp-btn-wa" href="<?php echo s($whatsappUrl); ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> Escribir por WhatsApp</a>
                <p class="lp-contacto-dato"><?php echo s($whatsapp); ?></p>
            <?php endif; ?>
            <?php if ($contacto): ?><p class="lp-contacto-dato"><a href="mailto:<?php echo s($contacto); ?>"><?php echo s($contacto); ?></a></p><?php endif; ?>
        </div>

        <div class="lp-form-caja" id="propuesta">
            <form id="lp-form" class="lp-form" method="POST" action="/contacto" novalidate>
                <input type="hidden" name="t" id="lp-t" value="0">
                <input type="hidden" name="preferencia" value="whatsapp">
                <div class="lp-hp" aria-hidden="true"><label>Sitio web <input type="text" name="sitio_web" tabindex="-1" autocomplete="off"></label></div>
                <div class="lp-row2">
                    <label>Nombre <input type="text" name="nombre" maxlength="150" autocomplete="name" required></label>
                    <label>Empresa <input type="text" name="empresa" maxlength="150" autocomplete="organization" required></label>
                </div>
                <div class="lp-row2">
                    <label>Teléfono o WhatsApp <input type="tel" name="telefono" maxlength="25" autocomplete="tel" required></label>
                    <label>Correo <input type="email" name="correo" maxlength="150" autocomplete="email" required></label>
                </div>
                <div class="lp-row2">
                    <label>¿Qué te interesa?
                        <select name="plan" id="lp-plan"><option value="">Selecciona…</option><?php foreach (\Model\Contacto::PLANES as $o): ?><option><?php echo s($o); ?></option><?php endforeach; ?></select>
                    </label>
                    <label>¿Cuántas obras llevas?
                        <select name="proyectos_aprox"><option value="">Selecciona…</option><?php foreach (\Model\Contacto::PROYECTOS as $o): ?><option><?php echo s($o); ?></option><?php endforeach; ?></select>
                    </label>
                </div>
                <label>¿Cómo es tu obra y qué quieres resolver? <textarea name="mensaje" id="lp-mensaje" rows="4" minlength="10" maxlength="4000" placeholder="Ej. Nave de 4,000 m², en cimentación. El programa no se actualiza desde hace un mes." required></textarea></label>
                <label class="lp-check-l"><input type="checkbox" name="privacidad" value="1" required> <span>Acepto que usen mis datos para responderme. <a href="/terminos">Términos</a></span></label>
                <div class="lp-form-err" id="lp-err" role="alert" hidden></div>
                <button type="submit" class="lp-btn lp-btn-primary lp-btn-block" id="lp-send">Solicitar propuesta</button>
            </form>
            <div class="lp-form-ok" id="lp-ok" role="status" tabindex="-1" hidden>
                <h3>Recibimos tu mensaje</h3>
                <p>Te escribimos en horario hábil para acordar la llamada.</p>
            </div>
        </div>
    </div>
</section>
