<?php
$asignados = $conceptosActividad ?? [];
$catalogoC = $conceptosCatalogo ?? [];
$cr = $conceptoResumen ?? ['conceptos' => 0, 'suma' => 0.0, 'programado' => 0.0, 'pendiente' => 0.0, 'actividades' => 0];
$moneda = fn($n) => '$' . number_format((float)$n, 2);
?>
<details class="act-seccion act-plegable" id="conceptos" data-act-seccion="conceptos"<?php echo $abrirConceptos ? ' open' : ''; ?>>
    <summary class="act-seccion-cab">
        <span class="act-seccion-icono" aria-hidden="true"><i class="fa-solid fa-list-check"></i></span>
        <span class="act-seccion-txt">
            <h2><?php echo s(t('Conceptos de la actividad')); ?></h2>
            <small><?php echo s(t('Cantidades y precios del presupuesto')); ?></small>
        </span>
        <span class="act-seccion-meta">
            <span class="act-cuenta"><?php echo (int)$conceptosCount; ?></span>
            <?php if ($conceptosImporte > 0): ?><span class="act-meta-importe"><?php echo $moneda($conceptosImporte); ?></span><?php endif; ?>
            <i class="fa-solid fa-chevron-right act-chevron" aria-hidden="true"></i>
        </span>
    </summary>
    <div class="act-seccion-cuerpo act-conceptos">
        <div class="ce-cantidad">
            <?php echo aviso_esquema_catalogo(); ?>
            <p class="text-muted text-sm"><?php echo s(t('El catálogo de conceptos guarda la cantidad contractual y el precio unitario. Aquí indicas cuánto ejecuta esta actividad de cada concepto: una actividad puede tener varios y un concepto puede repartirse entre varias actividades.')); ?></p>
            <?php if (isset($_GET['concepto_ok']) || isset($_GET['concepto_error'])): ?>
                <div class="alerta <?php echo isset($_GET['concepto_ok']) ? 'alerta-exito' : 'alerta-error'; ?>" role="status"><?php echo isset($_GET['concepto_ok']) ? s(t('Conceptos actualizados.')) : s(texto_param($_GET['concepto_error'] ?? t('No se pudo guardar el concepto'))); ?></div>
            <?php endif; ?>

            <div class="act-metricas">
                <div><span><?php echo s(t('En la partida')); ?></span><strong><?php echo (int)$cr['conceptos']; ?></strong><small><?php echo s(t('conceptos')); ?></small></div>
                <div><span><?php echo s(t('Presupuesto')); ?></span><strong><?php echo $moneda($cr['suma']); ?></strong><small><?php echo s(t('de la partida')); ?></small></div>
                <div><span><?php echo s(t('Programado')); ?></span><strong><?php echo $moneda($cr['programado']); ?></strong></div>
                <div><span><?php echo s(t('Pendiente')); ?></span><strong><?php echo $moneda($cr['pendiente']); ?></strong></div>
            </div>

            <?php if ($asignados): ?>
                <div class="tabla-wrapper">
                    <table class="tabla">
                        <thead><tr><th><?php echo s(t('Clave')); ?></th><th><?php echo s(t('Concepto')); ?></th><th><?php echo s(t('Unidad')); ?></th><th><?php echo s(t('Cantidad en la actividad')); ?></th><th class="hide-m">% <?php echo s(t('del concepto')); ?></th><th class="hide-m"><?php echo s(t('P. unitario')); ?></th><th><?php echo s(t('Importe')); ?></th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($asignados as $a): ?>
                            <tr>
                                <td class="mono"><?php echo s($a['clave'] ?: '—'); ?></td>
                                <td><?php echo s($a['descripcion']); ?><?php if ($a['motivo_excedido'] !== ''): ?><br><span class="badge badge-pdf" title="<?php echo s($a['motivo_excedido']); ?>"><i class="fa-solid fa-triangle-exclamation"></i> <?php echo s(t('Excedido')); ?></span><?php endif; ?></td>
                                <td><?php echo s($a['unidad'] ?: '—'); ?></td>
                                <td>
                                    <?php if ($puedeConceptos): ?>
                                    <form method="POST" action="/conceptos/asignar" class="inline" style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">
                                        <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>">
                                        <input type="hidden" name="actividad_id" value="<?php echo (int)$actividad->id; ?>">
                                        <?php if ($esModal): ?><input type="hidden" name="volver_modal" value="1"><?php endif; ?>
                                        <input type="hidden" name="concepto_id" value="<?php echo (int)$a['concepto_id']; ?>">
                                        <input type="number" name="cantidad" min="0" step="0.001" value="<?php echo s((string)$a['cantidad']); ?>" class="co-in" aria-label="<?php echo s(t('Cantidad de')); ?> <?php echo s($a['descripcion']); ?>" required>
                                        <input type="text" name="motivo" maxlength="500" placeholder="<?php echo s(t('Motivo si excede')); ?>" aria-label="<?php echo s(t('Motivo del excedido')); ?>" style="max-width:16rem">
                                        <button class="btn btn-xs btn-ghost" type="submit" title="<?php echo s(t('Guardar la cantidad')); ?>" aria-label="<?php echo s(t('Guardar la cantidad')); ?>"><i class="fa-solid fa-floppy-disk"></i></button>
                                    </form>
                                    <?php else: ?>
                                        <span class="mono"><?php echo \Classes\Conceptos::cantidad($a['cantidad'], $a['unidad']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="hide-m mono"><?php echo number_format((float)$a['pct'], 1); ?> %<br><small class="text-muted"><?php echo s(t('de')); ?> <?php echo \Classes\Conceptos::cantidad($a['cantidad_concepto'], $a['unidad']); ?></small></td>
                                <td class="hide-m mono"><?php echo $moneda($a['precio_unitario']); ?></td>
                                <td class="mono"><?php echo $moneda($a['importe']); ?></td>
                                <td>
                                    <?php if ($puedeConceptos): ?>
                                    <form class="inline" method="POST" action="/conceptos/desasignar" data-confirm="<?php echo s(t('Quitar concepto|Se quitará este concepto de la actividad; su cantidad vuelve a quedar pendiente en el catálogo.|Quitar')); ?>">
                                        <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>">
                                        <input type="hidden" name="actividad_id" value="<?php echo (int)$actividad->id; ?>">
                                        <?php if ($esModal): ?><input type="hidden" name="volver_modal" value="1"><?php endif; ?>
                                        <input type="hidden" name="concepto_id" value="<?php echo (int)$a['concepto_id']; ?>">
                                        <button class="btn btn-xs btn-ghost text-danger" type="submit" title="<?php echo s(t('Quitar de la actividad')); ?>" aria-label="<?php echo s(t('Quitar de la actividad')); ?>"><i class="fa-solid fa-xmark"></i></button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-sm text-muted"><?php echo s(t('Esta actividad todavía no tiene conceptos ligados.')); ?></p>
            <?php endif; ?>

            <?php if ($catalogoC && $puedeConceptos): ?>
                <form method="POST" action="/conceptos/asignar" class="act-campos act-concepto-alta" id="form-concepto">
                    <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>">
                    <input type="hidden" name="actividad_id" value="<?php echo (int)$actividad->id; ?>">
                    <?php if ($esModal): ?><input type="hidden" name="volver_modal" value="1"><?php endif; ?>
                    <div class="campo act-col-12">
                        <label for="concepto_id"><?php echo s(t('Agregar concepto')); ?></label>
                        <select id="concepto_id" name="concepto_id" required>
                            <option value=""><?php echo s(t('— Elige un concepto de la partida o general —')); ?></option>
                            <?php foreach ($catalogoC as $c): ?>
                                <?php $pend = max(0, (float)$c['cantidad'] - (float)$c['programado_qty']); ?>
                                <option value="<?php echo (int)$c['id']; ?>" data-pendiente="<?php echo s((string)$pend); ?>" data-precio="<?php echo s((string)$c['precio_unitario']); ?>" data-unidad="<?php echo s($c['unidad']); ?>">
                                    <?php echo s(($c['clave'] ? $c['clave'] . ' · ' : '') . $c['descripcion']); ?><?php echo $c['partida_id'] === null ? ' (' . s(t('general')) . ')' : ''; ?> · <?php echo s(t('pendiente')); ?> <?php echo \Classes\Conceptos::cantidad($pend, $c['unidad']); ?> · <?php echo $moneda($c['precio_unitario']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo act-col-3">
                        <label for="cantidad-nueva"><?php echo s(t('Cantidad que ejecuta')); ?></label>
                        <input type="number" id="cantidad-nueva" name="cantidad" min="0" step="0.001" required>
                        <small><?php echo s(t('Se propone lo que falta por programar del concepto.')); ?></small>
                    </div>
                    <div class="campo act-col-4">
                        <label for="motivo-nuevo"><?php echo s(t('Motivo (solo si excede)')); ?></label>
                        <input type="text" id="motivo-nuevo" name="motivo" maxlength="500" placeholder="<?php echo s(t('Mínimo 10 caracteres')); ?>">
                    </div>
                    <div class="campo act-col-2">
                        <span class="act-campo-label"><?php echo s(t('Importe')); ?></span>
                        <output id="importe-nuevo" class="mono ce-importe">—</output>
                    </div>
                    <div class="campo act-col-12 act-acciones-linea">
                        <button type="submit" class="btn btn-secondary"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?php echo s(t('Ligar concepto')); ?></button>
                        <?php if ($esModal): ?>
                            <a class="btn btn-ghost" href="#nuevo-concepto"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?php echo s(t('Crear un concepto nuevo')); ?></a>
                        <?php else: ?>
                            <a class="btn btn-ghost" href="/conceptos?proyecto=<?php echo (int)$proyecto->id; ?>&partida=<?php echo (int)$partida->id; ?>&nuevo=1" target="_top"><i class="fa-solid fa-list-check" aria-hidden="true"></i> <?php echo s(t('Crear un concepto nuevo')); ?></a>
                        <?php endif; ?>
                    </div>
                </form>
                <script>
                (function () {
                    const sel = document.getElementById('concepto_id'), cant = document.getElementById('cantidad-nueva'), out = document.getElementById('importe-nuevo');
                    if (!sel || !cant || !out) return;
                    const pintar = () => {
                        const o = sel.selectedOptions[0], n = Number(cant.value), p = Number(o?.dataset.precio || 0);
                        out.textContent = (cant.value === '' || !isFinite(n)) ? '—' : '$' + (n * p).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    };
                    sel.addEventListener('change', () => {
                        const pend = sel.selectedOptions[0]?.dataset.pendiente;
                        if (pend !== undefined && pend !== '') cant.value = pend;
                        pintar();
                    });
                    cant.addEventListener('input', pintar);
                    pintar();
                })();
                </script>
            <?php elseif (!$puedeConceptos): ?>
                <p class="text-sm text-muted" style="margin-top:1rem"><?php echo s(t('Solo el dueño, el administrador o un colaborador con el catálogo habilitado pueden cambiar los conceptos de la actividad.')); ?></p>
            <?php elseif (!\Classes\Conceptos::disponible()): ?>
                <p class="text-sm text-muted" style="margin-top:1rem"><?php echo s(t('Completa la migración del catálogo para poder ligar conceptos a la actividad.')); ?></p>
            <?php else: ?>
                <p class="text-sm text-muted" style="margin-top:1rem"><?php echo s(t('La partida aún no tiene conceptos.')); ?> <?php if ($esModal): ?><a href="#nuevo-concepto"><?php echo s(t('Crea el primero aquí abajo')); ?></a>.<?php else: ?><a href="/conceptos?proyecto=<?php echo (int)$proyecto->id; ?>&partida=<?php echo (int)$partida->id; ?>&nuevo=1" target="_top"><?php echo s(t('Crea el primero en el catálogo')); ?></a>.<?php endif; ?></p>
            <?php endif; ?>

            <?php if ($esModal && $puedeConceptos): ?>
                <details class="act-nuevo-concepto" id="nuevo-concepto">
                    <summary><i class="fa-solid fa-plus" aria-hidden="true"></i> <?php echo s(t('¿No está en el catálogo? Crear concepto')); ?></summary>
                    <form method="POST" action="/conceptos/crear-rapido" class="act-campos" id="form-concepto-rapido">
                        <input type="hidden" name="actividad_id" value="<?php echo (int)$actividad->id; ?>">
                        <input type="hidden" name="volver_modal" value="1">
                        <div class="campo act-col-3">
                            <label for="nc-clave"><?php echo s(t('Clave')); ?></label>
                            <input type="text" id="nc-clave" name="clave" maxlength="60">
                        </div>
                        <div class="campo act-col-9">
                            <label for="nc-descripcion"><?php echo s(t('Descripción')); ?> *</label>
                            <input type="text" id="nc-descripcion" name="descripcion" maxlength="255" required>
                        </div>
                        <div class="campo act-col-3">
                            <label for="nc-unidad"><?php echo s(t('Unidad')); ?></label>
                            <input type="text" id="nc-unidad" name="unidad" maxlength="30" placeholder="<?php echo s(t('m2, ml, pza…')); ?>">
                        </div>
                        <div class="campo act-col-3">
                            <label for="nc-cantidad"><?php echo s(t('Cantidad contractual')); ?> *</label>
                            <input type="number" id="nc-cantidad" name="cantidad" min="0" step="0.001" required>
                        </div>
                        <div class="campo act-col-3">
                            <label for="nc-precio"><?php echo s(t('Precio unitario')); ?> *</label>
                            <input type="number" id="nc-precio" name="precio_unitario" min="0" step="0.01" required>
                        </div>
                        <div class="campo act-col-3">
                            <label for="nc-partida"><?php echo s(t('Partida')); ?></label>
                            <select id="nc-partida" name="partida_id">
                                <?php if ($partida): ?><option value="<?php echo (int)$partida->id; ?>"><?php echo s($partida->codigo . ' · ' . $partida->nombre); ?></option><?php endif; ?>
                                <option value="0"><?php echo s(t('General del proyecto')); ?></option>
                            </select>
                        </div>
                        <div class="campo act-col-3">
                            <label for="nc-cantidad-actividad"><?php echo s(t('Cantidad que ejecuta')); ?> *</label>
                            <input type="number" id="nc-cantidad-actividad" name="cantidad_actividad" min="0.001" step="0.001" required>
                        </div>
                        <div class="campo act-col-9">
                            <label for="nc-motivo"><?php echo s(t('Motivo (solo si excede)')); ?></label>
                            <input type="text" id="nc-motivo" name="motivo" maxlength="500">
                            <small><?php echo s(t('Si la cantidad que ejecuta supera la contractual, escribe el motivo.')); ?></small>
                        </div>
                        <div class="campo act-col-12 act-acciones-linea">
                            <button type="submit" class="btn btn-secondary"><i class="fa-solid fa-plus" aria-hidden="true"></i> <?php echo s(t('Crear y ligar')); ?></button>
                            <span class="text-muted text-sm"><?php echo s(t('Se crea en el catálogo y se liga a esta actividad con la cantidad indicada.')); ?></span>
                        </div>
                    </form>
                    <script>
                    (function () {
                        const cant = document.getElementById('nc-cantidad');
                        const ejecuta = document.getElementById('nc-cantidad-actividad');
                        if (!cant || !ejecuta) return;
                        let tocado = false;
                        ejecuta.addEventListener('input', () => { tocado = true; });
                        cant.addEventListener('input', () => { if (!tocado) ejecuta.value = cant.value; });
                    })();
                    </script>
                </details>
            <?php endif; ?>

            <?php if ($esModal): ?>
                <script>
                (function () {
                    const abrir = () => {
                        const d = document.getElementById('nuevo-concepto');
                        if (d) d.open = true;
                    };
                    document.querySelectorAll('a[href="#nuevo-concepto"]').forEach((a) => a.addEventListener('click', abrir));
                    if (location.hash === '#nuevo-concepto') abrir();
                })();
                </script>
            <?php endif; ?>
        </div>
    </div>
</details>
