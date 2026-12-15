<?php
$niveles = $niveles ?? \Classes\OfertaServicios::niveles();
$modulos = $modulos ?? \Classes\OfertaServicios::modulos();
$diagnostico = $diagnostico ?? \Classes\OfertaServicios::diagnostico();
$totalHerramientas = $totalHerramientas ?? \Classes\LandingContenido::total();
$whatsappUrl = $whatsappUrl ?? '';
$whatsappNumero = $whatsappNumero ?? '';
$contacto = $contacto ?? '';
$demoDisponible = !empty($demoDisponible);
$fmt = fn(int $monto): string => \Classes\OfertaServicios::mxn($monto);

$dolores = [
    ['fa-calendar-xmark', 'Programa desactualizado', 'El cronograma se hizo al inicio para cumplir con el cliente y nadie lo volvió a tocar. Hoy no sabes si vas adelantado o atrasado hasta que ya es tarde.'],
    ['fa-boxes-stacked', 'Materiales que frenan la obra', 'Submittals críticos y suministros sin seguimiento ni fechas reales de llegada. La cuadrilla se queda parada esperando equipo que debió pedirse hace un mes.'],
    ['fa-comments', 'Juntas sin decisiones', 'Reuniones semanales largas, llenas de excusas y sin datos confiables. Se discute qué pasó la semana pasada en lugar de destrabar lo que viene.'],
];

$nucleoEntregables = [
    [
        'tipo' => 'programa', 'icono' => 'fa-chart-gantt', 'num' => '01', 'kicker' => 'RUTA CRÍTICA', 'titulo' => 'Programa de obra',
        'desc' => 'Fechas confiables y ruta crítica actualizada semanalmente para anticipar desviaciones antes de que se vuelvan atrasos.',
    ],
    [
        'tipo' => 'vplan', 'icono' => 'fa-sheet-plastic', 'num' => '02', 'kicker' => 'PLANO VISUAL', 'titulo' => 'Vplan',
        'desc' => 'Juntas visuales sobre plano. Todos ven exactamente qué frente se ataca esta semana y quién entra, sin interpretar una tabla eterna.',
    ],
    [
        'tipo' => 'lookahead', 'icono' => 'fa-binoculars', 'num' => '03', 'kicker' => '4 SEMANAS', 'titulo' => 'Lookahead 4S',
        'desc' => 'La semana actual y las tres siguientes con restricciones detectadas antes de que detengan un frente.',
    ],
    [
        'tipo' => 'msr', 'icono' => 'fa-truck-ramp-box', 'num' => '04', 'kicker' => 'MATERIALES', 'titulo' => 'MSR · materiales',
        'desc' => 'Materiales y submittals sin sorpresas. Seguimiento puntual de aprobaciones, fabricación y entrega.',
    ],
    [
        'tipo' => 'curvas', 'icono' => 'fa-chart-line', 'num' => '05', 'kicker' => 'PRODUCTIVIDAD', 'titulo' => 'Curvas de productividad',
        'desc' => 'Avance planeado contra real para medir el ritmo verdadero de cada frente y contratista.',
    ],
];

$pasos = [
    ['01', 'Llamada de alcance', 'Revisamos tu tipo de obra, etapa actual y qué entregables necesitas delegar. Sin costo y sin compromiso.'],
    ['02', 'Diagnóstico de obra', 'Auditamos tu programa, calendario y brechas actuales. Cuesta ' . $fmt($diagnostico['precio']) . ' MXN + IVA (16%) = ' . $fmt($diagnostico['total_con_iva']) . ' con IVA, se factura y se acredita al primer mes de servicio.'],
    ['03', 'Implementación', 'En 10–15 días hábiles dejamos montado tu tablero, programa, Vplan y Lookahead. Capacitamos a tu equipo.'],
    ['04', 'Operación semanal', 'Actualización continua, junta de planeación semanal, informe ejecutivo y soporte por WhatsApp.'],
];

$faq = [
    ['¿Esto es un software o un servicio?', 'Es un servicio de administración de obra. Nuestro equipo opera la información dentro de ProjectWeb y te entrega el programa, Vplan, Lookahead, MSR, curvas e informes al día. La plataforma va incluida; no pagas licencia aparte.'],
    ['¿Qué incluye el Nivel 1 y cuánto cuesta?', 'Incluye programa y Gantt, calendario, dependencias y ruta crítica, línea de tiempo, línea de balance, líneas base, Lookahead 4S, Last Planner, Vplan, MSR, curvas de productividad, salud del proyecto, una junta semanal y un informe ejecutivo. Cuesta ' . $fmt($niveles['n1']['precio']) . ' MXN/mes + IVA (16%) = ' . $fmt($niveles['n1']['total_con_iva']) . ' MXN con IVA.'],
    ['¿Los precios incluyen IVA? ¿Emiten factura?', 'Los precios publicados son mensuales por obra en pesos mexicanos y se les suma IVA (16%). Por ejemplo, el Nivel 1 son ' . $fmt($niveles['n1']['precio']) . ' + ' . $fmt($niveles['n1']['iva']) . ' de IVA = ' . $fmt($niveles['n1']['total_con_iva']) . ' MXN al mes. Emitimos factura por cada cobro; el diagnóstico de obra también se factura.'],
    ['¿Puedo empezar con el Nivel 1 y sumar módulos después?', 'Sí. Puedes iniciar con el Nivel 1 y agregar Abasto, Campo, Documentos, Costos y cambios o Calidad y cierre cuando tu obra lo necesite. También puedes subir a un nivel superior en cualquier momento y se ajusta el precio del siguiente corte.'],
    ['¿Puedo cambiar de nivel o cancelar?', 'No hay permanencia forzosa. Puedes cambiar de nivel o cancelar con aviso por escrito antes del siguiente corte mensual. La información es tuya y se puede exportar cuando la necesites.'],
    ['¿Ustedes hacen la función de residente o se responsabilizan de la obra?', 'No. Nosotros administramos y damos seguimiento a la información; la experiencia técnica, la residencia y las decisiones de construcción las aporta tu empresa, supervisor o residente. Trabajamos con los datos que tu equipo comparte y valida.'],
    ['¿La plataforma ProjectWeb tiene costo adicional?', 'No. Durante el servicio, la plataforma va incluida para tu equipo y con acceso de solo lectura para tu cliente. No hay que comprar un plan de software aparte.'],
    ['¿Ya uso ProjectWeb? ¿Puedo contratar el servicio?', 'Sí. Conservas tu plan actual (Obra, Pro, Constructora o Corporativo) tal como está y sumas el servicio de administración. En el formulario elige “Quiero sumar el servicio a mi plan actual”.'],
    ['¿Qué es el diagnóstico de obra?', 'Es una revisión inicial de tu programa, calendario y brechas actuales. Cuesta ' . $fmt($diagnostico['precio']) . ' MXN + IVA (16%) = ' . $fmt($diagnostico['total_con_iva']) . ' MXN con IVA, se factura y se acredita al primer mes si contratas el servicio.'],
    ['¿Cómo se entrega el trabajo?', 'Todo vive en la plataforma y se entrega en PDF, Word, Excel, ODS, XML de MS Project, POD de ProjectLibre, CSV, ZIP, PNG e ICS según el entregable. La junta semanal es remota y podemos coordinar reuniones con tu cliente.'],
    ['¿Atienden varias obras?', 'Sí. El Nivel 4 · Portafolio cubre una obra principal con Nivel 3 y dos obras adicionales con Nivel 1 desde ' . $fmt($niveles['n4']['precio']) . ' MXN/mes + IVA (16%) = ' . $fmt($niveles['n4']['total_con_iva']) . ' MXN con IVA. Cada obra adicional con Nivel 1 suma ' . $fmt($obraExtra['precio'] ?? \Classes\OfertaServicios::precioObraExtra()) . ' MXN/mes + IVA (16%).'],
];
?>

<?php include __DIR__ . '/_nav.php'; ?>

<main id="contenido">
<section class="lp-hero" aria-labelledby="lp-hero-t">
    <span class="lp-orb lp-orb1" aria-hidden="true"></span><span class="lp-orb lp-orb2" aria-hidden="true"></span>
    <div class="lp-wrap lp-hero-in">
        <div class="lp-hero-copy lp-rev">
            <span class="lp-pill"><i class="fa-solid fa-circle-dot"></i> Administración de obra · ProjectWeb</span>
            <h1 id="lp-hero-t">Tú construyes.<br><span class="lp-grad">Nosotros te llevamos el control.</span></h1>
            <p class="lp-lead">Administramos tu <strong>programa de obra, Vplan, Lookahead, MSR y curvas de productividad</strong>. Tu equipo toma las decisiones; nosotros mantenemos la información al día, lista para construir y para decidir.</p>
            <p class="lp-price-anchor"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i> <span>Desde <strong><?php echo s($fmt($niveles['n1']['precio'])); ?> MXN/mes + IVA (16%)</strong> · Facturación incluida</span></p>
            <div class="lp-cta">
                <a href="#contacto" class="lp-btn lp-btn-primary lp-btn-lg" data-plan="Aún no lo sé">Solicitar propuesta <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                <a href="#niveles" class="lp-btn lp-btn-ghost lp-btn-lg">Ver niveles y precios</a>
            </div>
            <ul class="lp-check">
                <li><i class="fa-solid fa-circle-check"></i> Junta semanal</li>
                <li><i class="fa-solid fa-circle-check"></i> Informe ejecutivo</li>
                <li><i class="fa-solid fa-circle-check"></i> Plataforma incluida</li>
                <li><i class="fa-solid fa-circle-check"></i> Cliente en solo lectura</li>
            </ul>
        </div>

        <div class="lp-hero-visual lp-rev" style="--d:120ms" aria-label="Ejemplo ilustrativo de tablero de control de obra">
            <div class="lp-dash">
                <div class="lp-dash-top"><span><i></i> CTRL-OBRA // MX-CDMX-04</span><em>SEM 14 · ACTUALIZADO HOY</em></div>
                <div class="lp-dash-photo" style="background-image:url('/build/img/landing/hero.jpg')">
                    <span class="lp-dash-live"><i></i> Obra en seguimiento</span>
                </div>
                <div class="lp-dash-body">
                    <div class="lp-dash-head"><span>TABLERO DE CONTROL</span><strong>Avance físico vs. programado</strong></div>
                    <div class="lp-dash-metrics">
                        <div><small>Programado</small><b>64.0%</b></div>
                        <div><small>Real</small><b>62.8%</b></div>
                        <div><small>Restricciones</small><b class="lp-warn">3 activas</b></div>
                    </div>
                    <div class="lp-dash-bar"><div><span>Estructura metálica N3</span><b>92%</b></div><i><u style="width:92%"></u></i></div>
                    <div class="lp-dash-bar"><div><span>Instalaciones MEP · Sótano</span><b>58%</b></div><i><u class="lp-cyan" style="width:58%"></u></i></div>
                    <div class="lp-dash-rows">
                        <span><i class="lp-dot ok"></i> Programa actualizado</span>
                        <span><i class="lp-dot cyan"></i> MSR al día</span>
                        <span><i class="lp-dot warn"></i> 2 materiales por liberar</span>
                    </div>
                </div>
            </div>
            <span class="lp-dash-tag lp-tag-a"><i class="fa-solid fa-chart-line"></i> Curva S actualizada</span>
            <p class="lp-dash-note"><i class="fa-solid fa-circle-info"></i> Ilustración con datos de ejemplo.</p>
        </div>
    </div>
</section>

<section class="lp-strip" aria-label="Alcance del servicio">
    <div class="lp-wrap lp-strip-in">
        <span><b>5</b> entregables núcleo</span>
        <span><b><?php echo (int)$totalHerramientas; ?></b> herramientas incluidas</span>
        <span><b>1</b> junta semanal</span>
        <span><b>+ IVA (16%)</b> Facturación incluida</span>
    </div>
</section>

<section class="lp-sec" id="diagnostico">
    <div class="lp-wrap">
        <div class="lp-head lp-head-left lp-rev">
            <span class="lp-eyebrow">02 // Diagnóstico de obra</span>
            <h2>No te falta un programa.<br>Te falta quien lo mantenga vivo.</h2>
            <p>El programa se hizo al inicio, pero la obra cambia todos los días. Si nadie lo actualiza, se convierte en un archivo viejo que nadie consulta.</p>
        </div>
        <div class="lp-pains">
            <?php foreach ($dolores as $i => [$ico, $t, $d]): ?>
                <article class="lp-pain lp-rev" style="--d:<?php echo $i * 80; ?>ms">
                    <span class="lp-pain-ico"><i class="fa-solid <?php echo s($ico); ?>"></i></span>
                    <h3><?php echo s($t); ?></h3>
                    <p><?php echo s($d); ?></p>
                </article>
            <?php endforeach; ?>
        </div>

        <div class="lp-cuadra lp-rev">
            <div class="lp-cuadra-copy">
                <span class="lp-cuadra-tag"><i class="fa-solid fa-circle-check"></i> Con ProjectWeb</span>
                <h3>Todo cuadra a la primera.</h3>
                <p>El programa, el Vplan, el Lookahead, el MSR, las curvas y los informes se alimentan de los mismos datos. <strong>Sin errores de información entre documentos:</strong> una sola cifra, una sola versión y todos trabajando sobre lo mismo.</p>
            </div>
            <div class="lp-sync" aria-hidden="true">
                <div class="lp-sync-src"><span>Fuente única de datos</span><strong>Avance real · Nivel 3 <b>68%</b></strong></div>
                <div class="lp-sync-grid">
                    <span><i class="fa-solid fa-chart-gantt"></i> Programa <b>68%</b></span>
                    <span><i class="fa-solid fa-binoculars"></i> Lookahead <b>68%</b></span>
                    <span><i class="fa-solid fa-sheet-plastic"></i> Vplan <b>68%</b></span>
                    <span><i class="fa-solid fa-chart-line"></i> Curvas <b>68%</b></span>
                </div>
                <em class="lp-sync-ok"><i class="fa-solid fa-check"></i> 0 desfases documentales</em>
            </div>
        </div>
    </div>
</section>

<section class="lp-sec lp-alt" id="servicio">
    <div class="lp-wrap">
        <div class="lp-head lp-head-split lp-rev">
            <div>
                <span class="lp-eyebrow">03 // Servicio núcleo</span>
                <h2>Cinco entregables que mantienen<br>tu obra bajo control</h2>
            </div>
            <p>Nuestro equipo opera la información cada semana para que tú y tu residente se enfoquen en ejecutar. Todo vive en una sola plataforma incluida en el servicio.</p>
        </div>
        <div class="lp-core-grid">
            <?php foreach ($nucleoEntregables as $i => $e): ?>
                <article class="lp-core-card lp-rev <?php echo $i < 2 ? 'lp-core-lg' : ''; ?>" style="--d:<?php echo $i * 70; ?>ms">
                    <div class="lp-core-head">
                        <span class="lp-core-ico"><i class="fa-solid <?php echo s($e['icono']); ?>"></i></span>
                        <div>
                            <span class="lp-core-num"><?php echo s($e['num']); ?> // <?php echo s($e['kicker']); ?></span>
                            <h3><?php echo s($e['titulo']); ?></h3>
                        </div>
                    </div>
                    <p class="lp-core-desc"><?php echo s($e['desc']); ?></p>
                    <div class="lp-core-visual lp-visual-<?php echo s($e['tipo']); ?>" aria-hidden="true">
                        <?php if ($e['tipo'] === 'programa'): ?>
                            <div class="lp-mini-panel">
                                <div class="lp-mini-top"><span><i class="fa-solid fa-chart-gantt"></i> Programa · Nivel 3</span><em><i class="fa-solid fa-circle"></i> Actualizado hoy</em></div>
                                <div class="lp-gantt">
                                    <div class="lp-gantt-head"><span>Partida</span><div class="lp-gantt-weeks"><i>S1</i><i>S2</i><i>S3</i><i>S4</i><i>S5</i><i>S6</i></div></div>
                                    <div class="lp-gantt-row"><span>Cimentación</span><div class="lp-gantt-track"><i class="lp-gantt-bar is-done" style="--a:0%;--w:31%"><b>100%</b></i></div></div>
                                    <div class="lp-gantt-row"><span>Estructura N3</span><div class="lp-gantt-track"><i class="lp-gantt-bar is-active" style="--a:26%;--w:40%"><b>92%</b></i><span class="lp-gantt-today" style="left:53%"><b>HOY</b></span></div></div>
                                    <div class="lp-gantt-row"><span>Inst. eléctricas</span><div class="lp-gantt-track"><i class="lp-gantt-bar is-cyan" style="--a:46%;--w:38%"><b>61%</b></i></div></div>
                                    <div class="lp-gantt-row"><span>Acabados</span><div class="lp-gantt-track"><i class="lp-gantt-bar is-muted" style="--a:70%;--w:27%"><b>38%</b></i></div></div>
                                </div>
                                <div class="lp-mini-foot">
                                    <span class="lp-mini-pill ok"><i class="fa-solid fa-circle-check"></i> Ruta crítica protegida</span>
                                    <span class="lp-mini-pill warn"><i class="fa-solid fa-triangle-exclamation"></i> 2 partidas por revisar</span>
                                </div>
                            </div>
                        <?php elseif ($e['tipo'] === 'vplan'): ?>
                            <div class="lp-mini-panel">
                                <div class="lp-mini-top"><span><i class="fa-solid fa-sheet-plastic"></i> Vplan · Nave A</span><em>Semana 14</em></div>
                                <div class="lp-vplan-canvas">
                                    <svg class="lp-vplan-svg" viewBox="0 0 520 230" preserveAspectRatio="none" aria-hidden="true">
                                        <g fill="none" stroke="rgba(170,205,255,.28)" stroke-width="1.5">
                                            <path d="M38 34h214v86H38z"/><path d="M252 34h222v106h-150v-20"/><path d="M38 120h170v78H38z"/><path d="M208 120h164v78H208z"/><path d="M372 140h102v58H372z"/>
                                        </g>
                                        <path d="M150 150 C 210 140, 260 110, 330 80 S 420 60, 470 55" fill="none" stroke="rgba(255,138,76,.6)" stroke-width="2" stroke-dasharray="5 5" stroke-linecap="round"/>
                                        <circle cx="150" cy="150" r="5" fill="#ff8a4c"/><circle cx="330" cy="80" r="5" fill="#ff8a4c"/><circle cx="470" cy="55" r="5" fill="#4cd6fb"/>
                                    </svg>
                                    <div class="lp-vplan-zone z-a"><span>Zona A</span><strong>Albañilería</strong><em>92%</em></div>
                                    <div class="lp-vplan-zone z-b"><span>Zona B</span><strong>Eléctrico</strong><em>61%</em></div>
                                    <div class="lp-vplan-zone z-c"><span>Zona C</span><strong>Acabados</strong><em>38%</em></div>
                                </div>
                                <div class="lp-mini-foot">
                                    <span class="lp-mini-pill cyan"><i class="fa-solid fa-crosshairs"></i> 3 frentes activos</span>
                                    <span class="lp-mini-pill"><i class="fa-solid fa-file-pdf"></i> Listo para junta</span>
                                </div>
                            </div>
                        <?php elseif ($e['tipo'] === 'lookahead'): ?>
                            <div class="lp-mini-panel">
                                <div class="lp-mini-top"><span><i class="fa-solid fa-binoculars"></i> Lookahead 4S</span><em>Semana 14</em></div>
                                <div class="lp-look">
                                    <div class="lp-look-col is-now"><span>S14 <em>Actual</em></span><i class="lp-look-item ok">Estructura</i><i class="lp-look-item ok">MEP</i></div>
                                    <div class="lp-look-col"><span>S15</span><i class="lp-look-item cyan">Losas</i><i class="lp-look-item warn">Chiller</i></div>
                                    <div class="lp-look-col"><span>S16</span><i class="lp-look-item cyan">Acabados</i><i class="lp-look-item muted">Eléctrico</i></div>
                                    <div class="lp-look-col"><span>S17</span><i class="lp-look-item muted">Pruebas</i><i class="lp-look-item muted">Entrega</i></div>
                                </div>
                                <div class="lp-mini-foot">
                                    <span class="lp-mini-pill ok"><i class="fa-solid fa-circle-check"></i> 9 tareas listas</span>
                                    <span class="lp-mini-pill warn"><i class="fa-solid fa-lock"></i> 1 restricción crítica</span>
                                </div>
                            </div>
                        <?php elseif ($e['tipo'] === 'msr'): ?>
                            <div class="lp-mini-panel">
                                <div class="lp-mini-top"><span><i class="fa-solid fa-truck-ramp-box"></i> MSR · Materiales</span><em>Semana 14</em></div>
                                <div class="lp-msr">
                                    <div class="lp-msr-row"><i class="lp-msr-dot ok"></i><div><strong>Chiller principal</strong><small>Submittal aprobado · Entrega S16</small></div><em class="ok">En tránsito</em></div>
                                    <div class="lp-msr-row"><i class="lp-msr-dot cyan"></i><div><strong>Tablero MT</strong><small>Aprobado · En sitio</small></div><em class="cyan">OK</em></div>
                                    <div class="lp-msr-row"><i class="lp-msr-dot warn"></i><div><strong>Acero N4</strong><small>Compra vencida 3 días</small></div><em class="warn">Riesgo</em></div>
                                </div>
                                <div class="lp-msr-progress"><span>Materiales en ruta</span><b>94% a tiempo</b><i><u style="width:94%"></u></i></div>
                            </div>
                        <?php else: ?>
                            <div class="lp-mini-panel">
                                <div class="lp-mini-top"><span><i class="fa-solid fa-chart-line"></i> Curvas de productividad</span><em>Semana 14</em></div>
                                <div class="lp-curve-head">
                                    <div><small>Avance real</small><b>62.8%</b></div>
                                    <div><small>Programado</small><b>64.0%</b></div>
                                    <span class="lp-mini-pill ok">SPI 0.97</span>
                                </div>
                                <div class="lp-curve-chart">
                                    <svg viewBox="0 0 360 120" preserveAspectRatio="none" aria-hidden="true">
                                        <defs><linearGradient id="lpCurvaFill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff7a35" stop-opacity=".34"/><stop offset="1" stop-color="#ff7a35" stop-opacity="0"/></linearGradient></defs>
                                        <g stroke="rgba(160,190,255,.12)" stroke-width="1" vector-effect="non-scaling-stroke"><line x1="0" y1="30" x2="360" y2="30"/><line x1="0" y1="60" x2="360" y2="60"/><line x1="0" y1="90" x2="360" y2="90"/><line x1="0" y1="119" x2="360" y2="119"/></g>
                                        <path d="M0 112 C 45 104, 70 92, 105 76 S 170 50, 220 36 S 300 18, 360 8" fill="none" stroke="#4cd6fb" stroke-width="2" stroke-dasharray="5 5" stroke-linecap="round" opacity=".85" vector-effect="non-scaling-stroke"/>
                                        <path d="M0 114 C 45 108, 72 98, 108 84 S 172 62, 222 47 S 300 28, 360 16 L360 120 L0 120 Z" fill="url(#lpCurvaFill)"/>
                                        <path d="M0 114 C 45 108, 72 98, 108 84 S 172 62, 222 47 S 300 28, 360 16" fill="none" stroke="#ff7a35" stroke-width="3" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                                        <circle cx="222" cy="47" r="4.5" fill="#0a122a" stroke="#ff7a35" stroke-width="2.5" vector-effect="non-scaling-stroke"/>
                                        <circle cx="360" cy="16" r="4" fill="#ff7a35"/>
                                    </svg>
                                    <div class="lp-curve-axis"><span>S1</span><span>S4</span><span>S8</span><span>S12</span><span>S16</span></div>
                                </div>
                                <div class="lp-curve-legend"><span><i class="cyan"></i> Programado</span><span><i class="orange"></i> Real</span></div>
                            </div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <div class="lp-core-foot lp-rev">
            <p><i class="fa-solid fa-layer-group"></i> Además, <strong>todas las herramientas de tu nivel</strong> y las transversales (datos de obra, historial, campos personalizados, plantillas y acceso de solo lectura) están disponibles para tu equipo. <span class="lp-core-nota">Visuales ilustrativos; entra al demo para ver la plataforma completa.</span></p>
            <?php if ($demoDisponible): ?><a href="/demo" class="lp-btn lp-btn-ghost"><i class="fa-solid fa-play"></i> Mira la plataforma por dentro</a><?php endif; ?>
        </div>
    </div>
</section>

<section class="lp-sec" id="niveles">
    <div class="lp-wrap">
        <div class="lp-head lp-rev">
            <span class="lp-eyebrow">04 // Niveles de servicio</span>
            <h2>Elige cuánto quieres delegar</h2>
            <p>Precios mensuales por obra en pesos mexicanos + IVA (16%). Facturación incluida. Sin permanencia.</p>
        </div>
        <div class="lp-tiers">
            <?php $d = 0; foreach ($niveles as $n): ?>
                <article class="lp-tier lp-rev <?php echo $n['destacado'] ? 'lp-tier-top' : ''; ?>" style="--d:<?php echo $d * 70; ?>ms">
                    <?php if ($n['badge']): ?><span class="lp-tier-badge"><?php echo s($n['badge']); ?></span><?php endif; ?>
                    <div class="lp-tier-topline"><span><?php echo s($n['etiqueta']); ?></span><i class="fa-solid <?php echo s($n['icono']); ?>" aria-hidden="true"></i></div>
                    <h3><?php echo s($n['nombre']); ?></h3>
                    <p class="lp-tier-lema"><?php echo s($n['lema']); ?></p>
                    <p class="lp-tier-precio"><?php if ($n['desde']): ?><small>desde</small><?php endif; ?><b><?php echo s($fmt($n['precio'])); ?></b><span>MXN/mes</span></p>
                    <p class="lp-tier-iva">+ IVA (16%) = <strong><?php echo s($fmt($n['total_con_iva'])); ?> MXN</strong> con IVA</p>
                    <?php if ($n['ahorro'] > 0): ?><p class="lp-tier-ahorro"><i class="fa-solid fa-tag"></i> Ahorras <?php echo s($fmt($n['ahorro'])); ?>/mes vs. suelto</p><?php else: ?><p class="lp-tier-ahorro lp-tier-ahorro-vacio" aria-hidden="true">&nbsp;</p><?php endif; ?>
                    <a href="#cotizador" class="lp-btn <?php echo $n['destacado'] ? 'lp-btn-primary' : 'lp-btn-ghost'; ?> lp-btn-block" data-cot-nivel="<?php echo s($n['clave']); ?>"><?php echo s($n['cta']); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    <ul class="lp-tier-list">
                        <?php foreach ($n['incluye'] as $item): ?><li><i class="fa-solid fa-circle-check"></i> <span><?php echo s($item); ?></span></li><?php endforeach; ?>
                    </ul>
                </article>
            <?php $d++; endforeach; ?>
        </div>
        <p class="lp-tiers-nota lp-rev"><i class="fa-solid fa-circle-info"></i> Precios por obra en MXN + IVA (16%). Facturación incluida. Sin permanencia · Pago anual opcional: 10 meses por 12. ¿Varias obras? El Nivel 4 · Portafolio se cotiza desde <?php echo s($fmt($niveles['n4']['precio'])); ?> MXN/mes + IVA (16%).</p>
    </div>
</section>

<section class="lp-sec lp-alt" id="modulos">
    <div class="lp-wrap">
        <div class="lp-head lp-head-split lp-rev">
            <div>
                <span class="lp-eyebrow">05 // Módulos adicionales</span>
                <h2>Suma solo lo que<br>tu obra necesita</h2>
            </div>
            <p>Personaliza tu Nivel 1 o 2 con módulos operativos según la etapa de tu proyecto. Puedes contratarlos desde el primer mes o sumarlos después; cada uno se factura por separado.</p>
        </div>

        <div class="lp-mod-layout">
            <div class="lp-mod-list" role="group" aria-label="Módulos adicionales disponibles">
                <?php $dm = 0; foreach ($modulos as $m): ?>
                    <label class="lp-mod-card lp-rev" style="--d:<?php echo $dm * 60; ?>ms">
                        <input type="checkbox" class="lp-mod-chk" data-modulo="<?php echo s($m['clave']); ?>" data-precio="<?php echo (int)$m['precio']; ?>" data-nombre="<?php echo s($m['nombre']); ?>">
                        <span class="lp-mod-box" aria-hidden="true"><i class="fa-solid fa-check"></i></span>
                        <span class="lp-mod-ico" aria-hidden="true"><i class="fa-solid <?php echo s($m['icono']); ?>"></i></span>
                        <span class="lp-mod-body">
                            <span class="lp-mod-top">
                                <strong><?php echo s($m['nombre']); ?></strong>
                                <em>+<?php echo s($fmt($m['precio'])); ?>/mes + IVA</em>
                            </span>
                            <span class="lp-mod-desc"><?php echo s($m['lema']); ?></span>
                            <span class="lp-mod-tools"><b>Incluye:</b> <?php echo s(implode(' · ', $m['herramientas'])); ?></span>
                            <span class="lp-mod-bottom">
                                <span class="lp-mod-iva">Con IVA (16%): <?php echo s($fmt($m['total_con_iva'])); ?> MXN/mes</span>
                                <span class="lp-mod-tag">Incluido en tu nivel</span>
                            </span>
                        </span>
                    </label>
                <?php $dm++; endforeach; ?>
            </div>

            <aside class="lp-quote lp-rev" id="cotizador" aria-labelledby="lp-quote-t" data-wa-numero="<?php echo s($whatsappNumero); ?>">
                <div class="lp-quote-top"><span><i class="fa-solid fa-sliders"></i> Cotizador</span><em>Cálculo en vivo</em></div>
                <h3 id="lp-quote-t">Arma tu servicio</h3>
                <p class="lp-quote-sub">Elige tu nivel base y agrega los módulos que necesites. Aplicamos automáticamente el mejor precio por paquete.</p>

                <label class="lp-quote-label" for="lp-cot-nivel">Nivel base</label>
                <div class="lp-quote-selectwrap">
                    <select id="lp-cot-nivel" class="lp-quote-select">
                        <?php foreach ($niveles as $n): ?>
                            <option value="<?php echo s($n['clave']); ?>"
                                data-precio="<?php echo (int)$n['precio']; ?>"
                                data-desde="<?php echo $n['desde'] ? '1' : '0'; ?>"
                                data-modulos="<?php echo s(implode(',', $n['modulos'])); ?>"
                                data-nombre="<?php echo s($n['etiqueta'] . ' · ' . $n['nombre']); ?>"
                                data-plan="<?php echo s(\Classes\OfertaServicios::etiquetaNivel($n['clave'])); ?>"><?php echo s($n['etiqueta'] . ' · ' . $n['nombre']); ?> — <?php echo $n['desde'] ? 'desde ' : ''; ?><?php echo s($fmt($n['precio'])); ?>/mes + IVA</option>
                        <?php endforeach; ?>
                    </select>
                    <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                </div>

                <div class="lp-quote-incl">
                    <span class="lp-quote-mini">Módulos incluidos en tu nivel</span>
                    <div class="lp-quote-chips" id="lp-cot-incluidos"></div>
                </div>
                <div class="lp-quote-extra" id="lp-cot-extra" hidden></div>

                <div class="lp-quote-total" aria-live="polite">
                    <div class="lp-quote-row"><span id="lp-cot-base-nombre">Nivel 1 · Control de Programa</span><b id="lp-cot-base-precio"><?php echo s($fmt($niveles['n1']['precio'])); ?></b></div>
                    <div class="lp-quote-subtotal"><span>Subtotal mensual</span><strong id="lp-cot-subtotal"><span class="lp-cot-desde" id="lp-cot-desde" hidden>desde </span><?php echo s($fmt($niveles['n1']['precio'])); ?> <small>MXN</small></strong></div>
                    <div class="lp-quote-row lp-quote-iva-row"><span>IVA (16%)</span><b id="lp-cot-iva"><?php echo s($fmt($niveles['n1']['iva'])); ?> <small>MXN</small></b></div>
                    <div class="lp-quote-final"><span>Total con IVA</span><strong id="lp-cot-total"><span class="lp-cot-desde" id="lp-cot-desde-total" hidden>desde </span><?php echo s($fmt($niveles['n1']['total_con_iva'])); ?> <small>MXN</small></strong></div>
                </div>
                <p class="lp-quote-nota"><i class="fa-solid fa-file-invoice"></i> Facturación incluida · Sin permanencia · Precio por obra</p>

                <div class="lp-quote-aviso" id="lp-cot-aviso" hidden>
                    <p id="lp-cot-aviso-txt"></p>
                    <button type="button" class="lp-quote-aviso-btn" id="lp-cot-aplicar">Aplicar Nivel 2</button>
                </div>

                <?php if ($whatsappNumero): ?>
                    <a href="<?php echo s($whatsappUrl); ?>" id="lp-cot-wa" class="lp-btn lp-btn-primary lp-btn-block lp-btn-lg" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Enviar configuración por WhatsApp</a>
                <?php endif; ?>
                <a href="#contacto" id="lp-cot-contacto" class="lp-btn <?php echo $whatsappNumero ? 'lp-btn-ghost' : 'lp-btn-primary lp-btn-lg'; ?> lp-btn-block"><i class="fa-solid fa-paper-plane"></i> Solicitar propuesta</a>
            </aside>
        </div>

        <div class="lp-trust-strip lp-rev">
            <div>
                <span><i class="fa-solid fa-file-invoice-dollar"></i></span>
                <p><strong>Diagnóstico de obra</strong><small><?php echo s($fmt($diagnostico['precio'])); ?> MXN + IVA (16%) = <?php echo s($fmt($diagnostico['total_con_iva'])); ?> con IVA · acreditable al primer mes</small></p>
            </div>
            <div>
                <span><i class="fa-solid fa-layer-group"></i></span>
                <p><strong>Plataforma incluida</strong><small>Sin costo aparte durante tu servicio</small></p>
            </div>
            <div>
                <span><i class="fa-solid fa-file-invoice"></i></span>
                <p><strong>Facturación incluida</strong><small>Emitimos factura por cada cobro · Precios + IVA (16%)</small></p>
            </div>
        </div>
    </div>
</section>

<section class="lp-sec" id="entregables">
    <div class="lp-wrap lp-show">
        <div class="lp-show-txt lp-rev">
            <span class="lp-eyebrow">06 // Entregables</span>
            <h2>Un informe que se entiende en dos minutos</h2>
            <p>Cada semana recibes un informe ejecutivo con avance real contra programado, restricciones críticas, materiales en riesgo y decisiones pendientes. Sin 40 hojas de Excel adjuntas.</p>
            <ul class="lp-list">
                <li><i class="fa-solid fa-circle-check"></i> Avance, SPI y curva S del periodo</li>
                <li><i class="fa-solid fa-circle-check"></i> Restricciones y materiales que pueden frenar la obra</li>
                <li><i class="fa-solid fa-circle-check"></i> Cambios, riesgos y decisiones pendientes</li>
                <li><i class="fa-solid fa-circle-check"></i> PDF para enviar y versión viva en la plataforma</li>
            </ul>
            <div class="lp-cta">
                <?php if ($demoDisponible): ?><a href="/demo" class="lp-btn lp-btn-primary lp-btn-lg"><i class="fa-solid fa-play"></i> Entrar al demo</a><?php endif; ?>
                <a href="#niveles" class="lp-btn lp-btn-ghost lp-btn-lg">Ver niveles</a>
            </div>
            <p class="lp-muted">Ejemplo ilustrativo con datos de referencia, no de un cliente real.</p>
        </div>
        <figure class="lp-informe lp-rev" style="--d:120ms">
            <div class="lp-informe-top"><span>Informe ejecutivo · Semana 42</span><em>Ejemplo</em></div>
            <div class="lp-informe-kpis">
                <div><b>68%</b><small>Avance real</small></div>
                <div><b>0.97</b><small>SPI</small></div>
                <div><b class="lp-warn">6</b><small>Restricciones</small></div>
            </div>
            <div class="lp-informe-barras">
                <div><span>Estructura</span><i style="--w:82%;--c:#10b981"></i><b>82%</b></div>
                <div><span>Instalación eléctrica</span><i style="--w:61%;--c:#f59e0b"></i><b>61%</b></div>
                <div><span>Equipo de A/A</span><i style="--w:38%;--c:#ef4444"></i><b>38%</b></div>
                <div><span>Acabados</span><i style="--w:74%;--c:#00b4d8"></i><b>74%</b></div>
            </div>
            <ul class="lp-informe-decisiones">
                <li><i class="fa-solid fa-triangle-exclamation"></i> <span>Compra de chiller vencida 12 días: define proveedor antes del viernes.</span></li>
                <li><i class="fa-solid fa-circle-dot"></i> <span>Liberar 3 restricciones de instalación eléctrica en nivel 3.</span></li>
                <li><i class="fa-solid fa-circle-dot"></i> <span>Aprobar OC-014 con impacto de 4 días en acabados.</span></li>
            </ul>
        </figure>
    </div>
</section>

<section class="lp-sec lp-alt" id="proceso">
    <div class="lp-wrap">
        <div class="lp-head lp-head-left lp-rev">
            <span class="lp-eyebrow">07 // Cómo funciona</span>
            <h2>De la primera llamada a la operación semanal</h2>
            <p>Sin implementaciones eternas: en dos semanas tu obra ya está en el tablero y con seguimiento activo.</p>
        </div>
        <ol class="lp-steps">
            <?php foreach ($pasos as $i => [$num, $titulo, $desc]): ?>
                <li class="lp-step lp-rev" style="--d:<?php echo $i * 80; ?>ms">
                    <span class="lp-step-num"><?php echo s($num); ?></span>
                    <h3><?php echo s($titulo); ?></h3>
                    <p><?php echo s($desc); ?></p>
                </li>
            <?php endforeach; ?>
        </ol>
        <div class="lp-banner lp-rev">
            <div>
                <h3>Tú decides la obra. Nosotros la administramos.</h3>
                <p>Plataforma incluida, sin costo aparte. Precios por obra + IVA (16%). Facturación incluida. Sin permanencia. La responsabilidad técnica y la residencia siguen siendo de tu equipo.</p>
            </div>
            <a href="#contacto" class="lp-btn lp-btn-primary lp-btn-lg" data-plan="Aún no lo sé"><i class="fa-solid fa-calendar-check"></i> Agendar llamada de alcance</a>
        </div>
    </div>
</section>

<section class="lp-sec lp-contact" id="contacto">
    <div class="lp-wrap lp-contact-grid">
        <div class="lp-faq-col lp-rev" id="faq">
            <span class="lp-eyebrow">08 // Preguntas frecuentes</span>
            <h2>Dudas operativas</h2>
            <div class="lp-faq">
                <?php foreach ($faq as $i => [$q, $a]): ?>
                    <details<?php echo $i === 0 ? ' open' : ''; ?>>
                        <summary><?php echo s($q); ?></summary>
                        <p><?php echo s($a); ?></p>
                    </details>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="lp-form-wrap lp-rev" id="propuesta" style="--d:120ms">
            <span class="lp-eyebrow">Solicitar propuesta</span>
            <h2>Hablemos de tu obra</h2>
            <p class="lp-form-sub">Cuéntanos sobre tu obra y te respondemos en horario hábil. Precios en MXN + IVA (16%). Facturación incluida.</p>
            <form id="lp-form" class="lp-form" method="POST" action="/contacto" novalidate>
                <input type="hidden" name="t" id="lp-t" value="0">
                <div class="lp-hp" aria-hidden="true"><label>Sitio web <input type="text" name="sitio_web" tabindex="-1" autocomplete="off"></label></div>
                <div class="lp-row2">
                    <label>Nombre *<input type="text" name="nombre" maxlength="150" autocomplete="name" required></label>
                    <label>Empresa *<input type="text" name="empresa" maxlength="150" autocomplete="organization" required></label>
                </div>
                <div class="lp-row2">
                    <label>Correo *<input type="email" name="correo" maxlength="150" autocomplete="email" required></label>
                    <label>Teléfono *<input type="tel" name="telefono" maxlength="25" autocomplete="tel" placeholder="Con lada" required></label>
                </div>
                <div class="lp-row2">
                    <label>Puesto<input type="text" name="puesto" maxlength="100" autocomplete="organization-title" placeholder="Ej. Gerente de obra"></label>
                    <label>¿Qué te interesa?
                        <select name="plan" id="lp-plan"><option value="">Selecciona…</option><?php foreach (\Model\Contacto::PLANES as $grupo => $opciones): ?><optgroup label="<?php echo s($grupo); ?>"><?php foreach ($opciones as $o): ?><option><?php echo s($o); ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select>
                    </label>
                </div>
                <div class="lp-row2">
                    <label>Proyectos simultáneos
                        <select name="proyectos_aprox"><option value="">Selecciona…</option><?php foreach (\Model\Contacto::PROYECTOS as $o): ?><option><?php echo s($o); ?></option><?php endforeach; ?></select>
                    </label>
                    <label>¿Cómo prefieres que te contactemos?
                        <select name="preferencia"><?php foreach (\Model\Contacto::PREFERENCIAS as $k => $o): ?><option value="<?php echo s($k); ?>"<?php echo $k === 'whatsapp' ? ' selected' : ''; ?>><?php echo s($o); ?></option><?php endforeach; ?></select>
                    </label>
                </div>
                <label>¿Cómo nos conociste?
                    <select name="origen"><option value="">Selecciona…</option><?php foreach (\Model\Contacto::ORIGENES as $o): ?><option><?php echo s($o); ?></option><?php endforeach; ?></select>
                </label>
                <label>Mensaje *<textarea name="mensaje" id="lp-mensaje" rows="4" maxlength="4000" placeholder="Cuéntanos sobre tu obra: tipo, ubicación, etapa actual y qué te gustaría resolver" required></textarea></label>
                <label class="lp-check-l"><input type="checkbox" name="privacidad" value="1" required> <span>Acepto que usen mis datos para contactarme sobre el servicio de administración de obra de ProjectWeb.</span></label>
                <div class="lp-form-err" id="lp-err" role="alert" hidden></div>
                <button type="submit" class="lp-btn lp-btn-primary lp-btn-lg lp-btn-block" id="lp-send"><i class="fa-solid fa-paper-plane"></i> Solicitar propuesta</button>
            </form>
            <div class="lp-form-ok" id="lp-ok" hidden>
                <span><i class="fa-solid fa-circle-check"></i></span>
                <h3>¡Mensaje enviado!</h3>
                <p>Gracias por escribirnos. Te contactaremos en horario hábil.</p>
            </div>
            <div class="lp-contact-alt">
                <?php if ($whatsappUrl): ?>
                    <a class="lp-contact-wa" href="<?php echo s($whatsappUrl); ?>" target="_blank" rel="noopener">
                        <span><i class="fa-brands fa-whatsapp"></i></span>
                        <div><strong>WhatsApp directo</strong><small><?php echo s($whatsapp); ?></small></div>
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
                <?php if ($contacto): ?><p class="lp-contact-mail"><i class="fa-solid fa-envelope"></i> <a href="mailto:<?php echo s($contacto); ?>"><?php echo s($contacto); ?></a></p><?php endif; ?>
            </div>
        </div>
    </div>
</section>
</main>

<footer class="lp-foot">
    <div class="lp-wrap">
        <span class="lp-logo"><span class="lp-logo-i"><i class="fa-solid fa-helmet-safety"></i></span> ProjectWeb</span>
        <span>© <?php echo date('Y'); ?> ProjectWeb · Administración de obra en México · <a href="/terminos" class="lp-foot-link">Términos y condiciones</a></span>
        <div class="lp-foot-links">
            <?php if ($demoDisponible): ?><a href="/demo" class="lp-foot-link"><i class="fa-solid fa-play"></i> Demo</a><?php endif; ?>
            <a href="/login" class="lp-foot-link"><i class="fa-solid fa-arrow-right-to-bracket"></i> Iniciar sesión</a>
            <?php if ($whatsappUrl): ?><a href="<?php echo s($whatsappUrl); ?>" class="lp-foot-link" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> <?php echo s($whatsapp); ?></a><?php endif; ?>
        </div>
    </div>
</footer>
