<?php
/** Almacén. Variables: $proyecto, $vista, $disponible, $almacen, $stock, $resumen, $ordenes, $ordenEditar, $recibir, $recepciones, $salidas, $movimientos, $materiales, $actividades, $partidas, $puedeEditar, $ok, $error */
use Classes\Almacen;

$pid = (int)$proyecto->id;
$url = fn(array $q = []) => '/almacen?' . http_build_query(['proyecto' => $pid] + $q);
$m = fn($v) => '$' . number_format((float)$v, 2);
$n = fn($v, $d = 3) => number_format((float)$v, $d);
$stockPorMaterial = [];
foreach ($stock as $s) $stockPorMaterial[(int)$s['id']] = $s;
$lineasOrden = $ordenEditar['lineas'] ?? [];
while (count($lineasOrden) < 6) $lineasOrden[] = null;
$tabs = ['existencias' => ['fa-warehouse', 'Existencias'], 'ordenes' => ['fa-file-signature', 'Órdenes de compra'], 'movimientos' => ['fa-arrow-right-arrow-left', 'Movimientos']];
$bajos = array_values(array_filter($stock, fn($s) => !empty($s['bajo'])));
$nBajos = count($bajos);
$urlReposicion = $vista === 'existencias' ? '#alm-reposicion' : $url(['vista' => 'existencias']) . '#alm-reposicion';
$pctBajo = fn($s) => (float)$s['stock_minimo'] > 0 ? min(100, round((float)$s['existencia'] / (float)$s['stock_minimo'] * 100, 1)) : 0;
?>
<div class="page-header alm-hero">
    <div>
        <span class="alm-eyebrow">MATERIALES Y COMPRAS</span>
        <h2><i class="fa-solid fa-warehouse"></i> Almacén</h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · existencias, órdenes de compra, recepciones y salidas a actividad</p>
    </div>
    <?php if ($disponible && $puedeEditar): ?>
    <div class="la-controles alm-hero-acciones">
        <a class="btn btn-ghost" href="<?php echo s($url(['vista' => 'existencias', 'ajuste' => 1])); ?>"><i class="fa-solid fa-sliders"></i> Ajuste</a>
        <a class="btn btn-ghost" href="<?php echo s($url(['vista' => 'existencias', 'salida' => 1])); ?>"><i class="fa-solid fa-dolly"></i> Salida</a>
        <a class="btn btn-primary" href="<?php echo s($url(['vista' => 'ordenes', 'nueva' => 1])); ?>"><i class="fa-solid fa-plus"></i> Orden de compra</a>
    </div>
    <?php endif; ?>
</div>

<?php if (es_demo()): ?>
<div class="alerta alerta-info">
    <strong>Demo · Almacén.</strong> Aquí se sigue el material desde la orden de compra hasta la actividad: recepciones parciales, existencias, salidas y ajustes. Las existencias se calculan con los movimientos; no se escriben a mano.
    <a href="/manual#almacen">Ver en el manual</a>.
</div>
<?php endif; ?>

<?php if (!$disponible): ?>
    <div class="card"><p>Falta aplicar la migración <code>database/migracion_almacen.sql</code> para usar el almacén.</p></div>
<?php return; endif; ?>

<?php if ($error !== ''): ?><div class="alerta alerta-error" role="alert"><?php echo s($error); ?></div><?php elseif ($ok !== ''): ?><div class="alerta alerta-exito" role="status"><?php echo s($ok); ?></div><?php endif; ?>

<div class="alm-kpis">
    <article class="alm-kpi">
        <div><small>Materiales</small><strong><?php echo (int)$resumen['materiales']; ?></strong><span>en el catálogo</span></div>
        <i class="fa-solid fa-cubes" aria-hidden="true"></i>
    </article>
    <article class="alm-kpi <?php echo $resumen['bajos'] ? 'is-warning' : 'is-success'; ?>">
        <div><small>Bajo mínimo</small><strong><?php echo $nBajos; ?></strong><span>requieren reposición</span></div>
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
    </article>
    <article class="alm-kpi is-info">
        <div><small>Órdenes abiertas</small><strong><?php echo (int)$resumen['abiertas']; ?></strong><span>por recibir o parciales</span></div>
        <i class="fa-solid fa-file-signature" aria-hidden="true"></i>
    </article>
    <article class="alm-kpi is-money">
        <div><small>Valor del inventario</small><strong class="mono"><?php echo $m($resumen['valor']); ?></strong><span><?php echo number_format((float)$resumen['movimientos']); ?> movimiento(s)</span></div>
        <i class="fa-solid fa-sack-dollar" aria-hidden="true"></i>
    </article>
</div>

<?php if ($resumen['bajos'] > 0): ?>
<div class="alm-alerta" role="status">
    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
    <p><b><?php echo $nBajos === 1 ? '1 material está' : $nBajos . ' materiales están'; ?></b> por debajo del mínimo. Revisa la reposición sugerida.</p>
    <a href="<?php echo s($urlReposicion); ?>">Ver reposición <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
</div>
<?php endif; ?>

<nav class="alm-tabs" aria-label="Almacén">
    <?php foreach ($tabs as $k => [$icono, $nombre]): ?>
        <a href="<?php echo s($url(['vista' => $k])); ?>" class="alm-tab<?php echo $k === $vista ? ' activa' : ''; ?>"<?php echo $k === $vista ? ' aria-current="page"' : ''; ?>><i class="fa-solid <?php echo $icono; ?>" aria-hidden="true"></i> <?php echo s($nombre); ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($vista === 'existencias'): ?>
    <?php if ($puedeEditar && isset($_GET['salida'])): ?>
    <form method="POST" action="/almacen/salida" class="alm-panel co-form alm-form-panel">
        <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
        <header class="alm-panel-cab">
            <div><h3><i class="fa-solid fa-dolly"></i> Salida a actividad</h3><p class="text-muted text-sm">El material sale del almacén y queda cargado a la actividad. No se permite sacar más de lo que hay.</p></div>
            <a class="btn btn-ghost btn-sm" href="<?php echo s($url(['vista' => 'existencias'])); ?>"><i class="fa-solid fa-xmark"></i> Cerrar</a>
        </header>
        <div class="alm-panel-cuerpo">
            <div class="co-campos">
                <label>Actividad *<select name="actividad_id" required><option value="">— Elige —</option>
                    <?php foreach ($actividades as $a): ?><option value="<?php echo (int)$a['id']; ?>"><?php echo s($a['codigo'] . ' · ' . $a['nombre']); ?></option><?php endforeach; ?>
                </select></label>
                <label>Fecha<input type="date" name="fecha" value="<?php echo date('Y-m-d'); ?>"></label>
                <label>Recibió<input type="text" name="recibio" maxlength="150" value="<?php echo s($_SESSION['nombre'] ?? ''); ?>"></label>
                <label class="co-ancho">Notas<textarea name="notas" rows="2" maxlength="5000"></textarea></label>
            </div>
            <div class="tabla-wrapper"><table class="tabla" data-sin-buscador>
                <thead><tr><th>Material</th><th class="num">Existencia</th><th class="num">Cantidad a sacar</th></tr></thead>
                <tbody>
                <?php for ($i = 0; $i < 6; $i++): ?>
                    <tr><td><select name="linea_material[]"><option value="">— Sin material —</option>
                        <?php foreach ($materiales as $mat): $st = $stockPorMaterial[(int)$mat['id']]['existencia'] ?? 0; ?><option value="<?php echo (int)$mat['id']; ?>"><?php echo s($mat['nombre']); ?> — disp. <?php echo $n($st) . ' ' . s($mat['unidad']); ?></option><?php endforeach; ?>
                    </select></td><td class="num mono">—</td><td class="num"><input type="number" name="linea_cantidad[]" min="0" step="0.001" class="co-in" placeholder="0"></td></tr>
                <?php endfor; ?>
                </tbody>
            </table></div>
            <div class="alm-form-pie"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-dolly"></i> Registrar salida</button> <a class="btn btn-ghost" href="<?php echo s($url(['vista' => 'existencias'])); ?>">Cancelar</a></div>
        </div>
    </form>
    <?php endif; ?>

    <?php if ($puedeEditar && isset($_GET['ajuste'])): ?>
    <form method="POST" action="/almacen/ajuste" class="alm-panel co-form alm-form-panel">
        <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
        <header class="alm-panel-cab">
            <div><h3><i class="fa-solid fa-sliders"></i> Ajuste de inventario</h3><p class="text-muted text-sm">Para corregir una diferencia física. El motivo es obligatorio y queda en el historial.</p></div>
            <a class="btn btn-ghost btn-sm" href="<?php echo s($url(['vista' => 'existencias'])); ?>"><i class="fa-solid fa-xmark"></i> Cerrar</a>
        </header>
        <div class="alm-panel-cuerpo">
            <div class="co-campos">
                <label>Material *<select name="material_id" required><option value="">— Elige —</option><?php foreach ($materiales as $mat): ?><option value="<?php echo (int)$mat['id']; ?>"><?php echo s($mat['nombre'] . ' (' . $mat['unidad'] . ')'); ?></option><?php endforeach; ?></select></label>
                <label>Tipo<select name="tipo"><option value="entrada">Entrada</option><option value="salida">Salida</option></select></label>
                <label>Cantidad *<input type="number" name="cantidad" min="0" step="0.001" required></label>
                <label>Fecha<input type="date" name="fecha" value="<?php echo date('Y-m-d'); ?>"></label>
                <label class="co-ancho">Motivo *<input type="text" name="motivo" maxlength="300" required placeholder="Ej.: conteo físico, merma, devolución"></label>
            </div>
            <div class="alm-form-pie"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Registrar ajuste</button> <a class="btn btn-ghost" href="<?php echo s($url(['vista' => 'existencias'])); ?>">Cancelar</a></div>
        </div>
    </form>
    <?php endif; ?>

    <div class="alm-grid">
        <section class="alm-panel alm-stock">
            <header class="alm-panel-cab">
                <div><h3><i class="fa-solid fa-boxes-stacked"></i> Existencias · <?php echo s($almacen['nombre'] ?? 'Almacén'); ?></h3><p class="text-muted text-sm">La existencia sale de entradas, salidas y ajustes.</p></div>
                <span class="alm-chip" id="alm-mostrados"><?php echo count($stock); ?> mostrados</span>
            </header>
            <div class="alm-panel-cuerpo">
                <div class="alm-barra">
                    <label class="alm-busca"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" id="alm-buscar" placeholder="Buscar material o referencia…" autocomplete="off" aria-label="Buscar material"></label>
                    <label class="alm-check"><input type="checkbox" id="alm-solo-bajos"> Solo bajo mínimo</label>
                    <a class="btn btn-ghost btn-sm" href="/materiales?proyecto=<?php echo $pid; ?>"><i class="fa-solid fa-cubes"></i> Catálogo</a>
                </div>
                <?php if (!$stock): ?><p class="text-muted">Aún no hay materiales en el catálogo.</p><?php else: ?>
                <div class="tabla-wrapper"><table class="tabla al-tabla alm-tabla" id="alm-tabla" data-sin-buscador>
                    <thead><tr><th>Material</th><th>Unidad</th><th class="num">Existencia</th><th class="num">Mínimo</th><th>Estado</th><th class="num">Costo prom.</th><th class="num">Valor</th></tr></thead>
                    <tbody>
                    <?php foreach ($stock as $s): ?>
                        <tr class="<?php echo $s['bajo'] ? 'al-bajo' : ''; ?>" data-bajo="<?php echo $s['bajo'] ? '1' : '0'; ?>" data-texto="<?php echo s(mb_strtolower(($s['nombre'] ?? '') . ' ' . ($s['referencia'] ?? ''))); ?>">
                            <td>
                                <div class="alm-mat">
                                    <?php if (!empty($s['imagen'])): ?><img src="/uploads/materiales/<?php echo s($s['imagen']); ?>" alt="" loading="lazy"><?php else: ?><span class="alm-mat-vacio"><i class="fa-regular fa-image" aria-hidden="true"></i></span><?php endif; ?>
                                    <div><strong><?php echo s($s['nombre']); ?></strong><small class="mono"><?php echo s($s['referencia'] ?: 'Sin referencia'); ?></small></div>
                                </div>
                            </td>
                            <td><?php echo s($s['unidad']); ?></td>
                            <td class="num mono"><b><?php echo $n($s['existencia']); ?></b></td>
                            <td class="num mono"><?php echo (float)$s['stock_minimo'] > 0 ? $n($s['stock_minimo']) : '—'; ?></td>
                            <td><?php if ($s['bajo']): ?><span class="al-badge al-badge-bajo"><i class="fa-solid fa-triangle-exclamation"></i> Bajo mínimo</span><?php elseif ((float)$s['stock_minimo'] > 0): ?><span class="al-badge al-badge-ok"><i class="fa-solid fa-circle-check"></i> Suficiente</span><?php else: ?><span class="al-badge al-badge-neutro">Sin mínimo</span><?php endif; ?></td>
                            <td class="num mono"><?php echo $m($s['costo_promedio']); ?></td>
                            <td class="num mono"><?php echo $m($s['valor']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="alm-sin-resultados" hidden><td colspan="7" class="text-muted">No hay materiales que coincidan con el filtro.</td></tr>
                    </tbody>
                </table></div>
                <p class="alm-nota"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> La existencia es la suma de entradas menos salidas y ajustes. El mínimo se configura en el <a href="/materiales?proyecto=<?php echo $pid; ?>">catálogo de materiales</a>.</p>
                <?php endif; ?>
            </div>
        </section>

        <aside class="alm-side">
            <section class="alm-panel" id="alm-reposicion">
                <header class="alm-panel-cab">
                    <div><h3><i class="fa-solid fa-truck-fast"></i> Reposición sugerida</h3><p class="text-muted text-sm">Materiales que ya están por debajo de su mínimo.</p></div>
                    <span class="alm-chip"><?php echo $nBajos . ($nBajos === 1 ? ' ítem' : ' ítems'); ?></span>
                </header>
                <div class="alm-panel-cuerpo">
                    <?php if (!$bajos): ?>
                        <div class="alm-vacio"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><strong>Todo en orden</strong><span>Ningún material está bajo mínimo.</span></div>
                    <?php else: ?>
                        <div class="alm-repo">
                        <?php foreach (array_slice($bajos, 0, 4) as $s): $faltan = max(0, (float)$s['stock_minimo'] - (float)$s['existencia']); ?>
                            <article class="alm-repo-item">
                                <div class="alm-repo-cab"><strong><?php echo s($s['nombre']); ?></strong><a class="btn btn-xs btn-ghost" href="<?php echo s($url(['vista' => 'ordenes', 'nueva' => 1])); ?>">Crear orden</a></div>
                                <div class="alm-repo-meta"><span><?php echo $n($s['existencia']) . ' / ' . $n($s['stock_minimo']) . ' ' . s($s['unidad']); ?></span><b>Faltan <?php echo $n($faltan) . ' ' . s($s['unidad']); ?></b></div>
                                <div class="alm-barra-prog"><span style="width:<?php echo $pctBajo($s); ?>%"></span></div>
                            </article>
                        <?php endforeach; ?>
                        <?php if ($nBajos > 4): ?><p class="text-muted text-sm">+ <?php echo $nBajos - 4; ?> material(es) más bajo mínimo.</p><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="alm-panel">
                <header class="alm-panel-cab"><div><h3><i class="fa-solid fa-chart-simple"></i> Resumen del almacén</h3><p class="text-muted text-sm">Cómo se mueve el inventario del proyecto.</p></div></header>
                <div class="alm-panel-cuerpo">
                    <div class="alm-resumen">
                        <div><strong><?php echo (int)$resumen['materiales']; ?></strong><span>materiales</span></div>
                        <div><strong><?php echo (int)$resumen['bajos']; ?></strong><span>bajo mínimo</span></div>
                        <div><strong><?php echo (int)$resumen['abiertas']; ?></strong><span>órdenes abiertas</span></div>
                        <div><strong><?php echo number_format((float)$resumen['movimientos']); ?></strong><span>movimientos</span></div>
                    </div>
                    <p class="alm-nota">Las existencias se calculan sumando recepciones de órdenes de compra, menos salidas a actividad y ajustes manuales auditados.</p>
                </div>
            </section>
        </aside>
    </div>

<?php elseif ($vista === 'ordenes'): ?>
    <?php if ($recibir): ?>
    <form method="POST" action="/almacen/recibir" class="alm-panel co-form alm-form-panel">
        <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
        <input type="hidden" name="id" value="<?php echo (int)$recibir['id']; ?>">
        <header class="alm-panel-cab">
            <div><h3><i class="fa-solid fa-truck-ramp-box"></i> Recibir orden <?php echo s($recibir['numero'] ?: '#' . $recibir['id']); ?></h3><p class="text-muted text-sm"><?php echo s($recibir['proveedor']); ?> · saldo comprometido <b class="mono"><?php echo $m($recibir['saldo']); ?></b>. Captura lo que llegó; puedes recibir en partes.</p></div>
            <a class="btn btn-ghost btn-sm" href="<?php echo s($url(['vista' => 'ordenes'])); ?>"><i class="fa-solid fa-xmark"></i> Cerrar</a>
        </header>
        <div class="alm-panel-cuerpo">
            <div class="co-campos">
                <label>Fecha de recepción<input type="date" name="fecha" value="<?php echo date('Y-m-d'); ?>"></label>
                <label>Factura (opcional)<input type="text" name="factura" maxlength="100" placeholder="F-8891"></label>
                <label class="co-ancho">Notas<textarea name="notas" rows="2" maxlength="5000"></textarea></label>
            </div>
            <?php if (!$recibir['lineas']): ?>
                <div class="alerta alerta-aviso">Esta orden se creó sin detalle de materiales. Edítala en <a href="<?php echo s($url(['vista' => 'ordenes', 'orden' => $recibir['id']])); ?>">Órdenes de compra</a> para agregar líneas.</div>
            <?php else: ?>
            <div class="tabla-wrapper"><table class="tabla" data-sin-buscador>
                <thead><tr><th>Material</th><th class="num">Pedido</th><th class="num">Recibido</th><th class="num">Pendiente</th><th class="num">Recibir ahora</th></tr></thead>
                <tbody>
                <?php foreach ($recibir['lineas'] as $l): ?>
                    <tr><td><?php echo s($l['material']); ?> <small class="text-muted">(<?php echo s($l['unidad']); ?>)</small></td>
                        <td class="num mono"><?php echo $n($l['cantidad']); ?></td>
                        <td class="num mono"><?php echo $n($l['recibido']); ?></td>
                        <td class="num mono"><?php echo $n($l['pendiente']); ?></td>
                        <td class="num"><input type="number" name="recibir[<?php echo (int)$l['id']; ?>]" min="0" max="<?php echo $l['pendiente']; ?>" step="0.001" class="co-in" value="<?php echo $l['pendiente'] > 0 ? $l['pendiente'] : ''; ?>"></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
            <div class="alm-form-pie"><button class="btn btn-primary" type="submit" <?php echo $recibir['lineas'] ? '' : 'disabled'; ?>><i class="fa-solid fa-truck-ramp-box"></i> Registrar recepción</button> <a class="btn btn-ghost" href="<?php echo s($url(['vista' => 'ordenes'])); ?>">Cancelar</a></div>
            <p class="alm-nota">Si escribes la factura, el monto recibido se aplica al compromiso y se registra como costo real. Si la dejas vacía, solo entra al almacén y la factura se aplica después desde Costos.</p>
        </div>
    </form>
    <?php endif; ?>

    <?php if ($puedeEditar && ($ordenEditar || isset($_GET['nueva']))): $o = $ordenEditar; ?>
    <form method="POST" action="/almacen/orden" class="alm-panel co-form alm-form-panel">
        <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
        <input type="hidden" name="id" value="<?php echo $o ? (int)$o['id'] : 0; ?>">
        <header class="alm-panel-cab">
            <div><h3><i class="fa-solid fa-file-signature"></i> <?php echo $o ? 'Editar orden de compra' : 'Nueva orden de compra'; ?></h3><p class="text-muted text-sm">La orden reserva presupuesto como compromiso. Si editas una orden con recepciones, primero debes cerrarla o ajustar el inventario.</p></div>
            <a class="btn btn-ghost btn-sm" href="<?php echo s($url(['vista' => 'ordenes'])); ?>"><i class="fa-solid fa-xmark"></i> Cerrar</a>
        </header>
        <div class="alm-panel-cuerpo">
            <div class="co-campos">
                <label>Proveedor *<input type="text" name="proveedor" maxlength="200" required value="<?php echo s($o['proveedor'] ?? ''); ?>"></label>
                <label>Número<input type="text" name="numero" maxlength="80" value="<?php echo s($o['numero'] ?? ''); ?>" placeholder="OC-2026-014"></label>
                <label>Partida *<select name="partida_id" required><option value="">— Elige —</option><?php foreach ($partidas as $p): ?><option value="<?php echo (int)$p->id; ?>"<?php echo (int)($o['partida_id'] ?? 0) === (int)$p->id ? ' selected' : ''; ?>><?php echo s($p->codigo . ' ' . $p->nombre); ?></option><?php endforeach; ?></select></label>
                <label>Actividad (opcional)<select name="actividad_id"><option value="0">— Toda la partida —</option><?php foreach ($actividades as $a): ?><option value="<?php echo (int)$a['id']; ?>"<?php echo (int)($o['actividad_id'] ?? 0) === (int)$a['id'] ? ' selected' : ''; ?>><?php echo s($a['codigo'] . ' · ' . $a['nombre']); ?></option><?php endforeach; ?></select></label>
                <label>Fecha<input type="date" name="fecha" value="<?php echo s($o['fecha'] ?? date('Y-m-d')); ?>"></label>
                <label>Entrega / vigencia<input type="date" name="entrega" value="<?php echo s($o['entrega'] ?? ''); ?>"></label>
                <label>Estado<select name="estado"><option value="vigente"<?php echo ($o['estado'] ?? 'vigente') === 'vigente' ? ' selected' : ''; ?>>Vigente (reserva)</option><option value="borrador"<?php echo ($o['estado'] ?? '') === 'borrador' ? ' selected' : ''; ?>>Borrador</option></select></label>
                <label class="co-ancho">Concepto<input type="text" name="concepto" maxlength="255" value="<?php echo s($o['concepto'] ?? 'Orden de compra'); ?>"></label>
                <label class="co-ancho">Motivo del sobregiro (si el total supera el disponible)<input type="text" name="motivo_sobregiro" maxlength="500" value="<?php echo s($o['motivo_sobregiro'] ?? ''); ?>"></label>
                <label class="co-ancho">Notas<textarea name="notas" rows="2" maxlength="5000"><?php echo s($o['notas'] ?? ''); ?></textarea></label>
            </div>
            <div class="tabla-wrapper"><table class="tabla" data-sin-buscador>
                <thead><tr><th>Material</th><th class="num">Cantidad</th><th class="num">Precio unitario</th></tr></thead>
                <tbody>
                <?php foreach ($lineasOrden as $i => $l): ?>
                    <tr><td><select name="linea_material[]"><option value="">— Sin material —</option>
                        <?php foreach ($materiales as $mat): ?><option value="<?php echo (int)$mat['id']; ?>" data-costo="<?php echo (float)$mat['costo_unitario']; ?>"<?php echo (int)($l['material_id'] ?? 0) === (int)$mat['id'] ? ' selected' : ''; ?>><?php echo s($mat['nombre'] . ' (' . $mat['unidad'] . ')'); ?></option><?php endforeach; ?>
                    </select></td>
                    <td class="num"><input type="number" name="linea_cantidad[]" min="0" step="0.001" class="co-in" value="<?php echo $l ? s($l['cantidad']) : ''; ?>" placeholder="0"></td>
                    <td class="num"><input type="number" name="linea_precio[]" min="0" step="0.01" class="co-in" value="<?php echo $l ? s($l['precio_unitario']) : ''; ?>" placeholder="0.00"></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <div class="alm-form-pie"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Guardar orden</button> <a class="btn btn-ghost" href="<?php echo s($url(['vista' => 'ordenes'])); ?>">Cancelar</a></div>
        </div>
    </form>
    <?php endif; ?>

    <section class="alm-panel">
        <header class="alm-panel-cab">
            <div><h3><i class="fa-solid fa-file-signature"></i> Órdenes de compra</h3><p class="text-muted text-sm">Cada orden reserva presupuesto como compromiso; se recibe en partes.</p></div>
            <a class="btn btn-primary btn-sm" href="<?php echo s($url(['vista' => 'ordenes', 'nueva' => 1])); ?>"><i class="fa-solid fa-plus"></i> Nueva orden</a>
        </header>
        <div class="alm-panel-cuerpo">
        <?php if (!$ordenes): ?><p class="text-muted">Todavía no hay órdenes de compra con materiales.</p><?php else: ?>
        <div class="tabla-wrapper"><table class="tabla al-tabla alm-tabla">
            <thead><tr><th>Orden</th><th>Partida</th><th class="num">Total</th><th>Recibido</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($ordenes as $o): ?>
                <tr>
                    <td><strong class="mono"><?php echo s($o['numero'] ?: '#' . $o['id']); ?></strong><br><small class="text-muted"><?php echo s($o['proveedor']); ?> · <?php echo (int)$o['lineas']; ?> línea(s)</small></td>
                    <td><span class="mono"><?php echo s($o['partida_codigo']); ?></span> <?php echo s($o['partida']); ?></td>
                    <td class="num mono"><?php echo $m($o['monto']); ?></td>
                    <td><div class="barra-progreso" style="min-width:10rem"><div class="barra-fill" style="width:<?php echo min(100, (float)$o['avance']); ?>%"></div></div><small class="text-muted"><?php echo number_format((float)$o['avance'], 0); ?>%</small></td>
                    <td><span class="al-badge"><?php echo s(\Classes\Compromisos::ESTADOS[$o['estado']] ?? $o['estado']); ?></span></td>
                    <td class="acciones" style="white-space:nowrap">
                        <?php if (in_array($o['estado'], ['vigente', 'parcial'], true) && (int)$o['lineas'] > 0): ?><a class="btn btn-xs btn-primary" href="<?php echo s($url(['vista' => 'ordenes', 'recibir' => $o['id']])); ?>" title="Recibir" aria-label="Recibir"><i class="fa-solid fa-truck-ramp-box"></i></a><?php endif; ?>
                        <?php if ($puedeEditar && (float)$o['recibido_unidades'] <= 0): ?><a class="btn btn-xs btn-ghost" href="<?php echo s($url(['vista' => 'ordenes', 'orden' => $o['id']])); ?>" title="Editar" aria-label="Editar"><i class="fa-solid fa-pen"></i></a><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <p class="alm-nota">Las órdenes también aparecen en <a href="/costos?proyecto=<?php echo $pid; ?>&pestana=compromisos">Costos → Compromisos</a>, donde se aplican las facturas y se controla el sobregiro.</p>
        </div>
    </section>

<?php else: ?>
    <section class="alm-panel">
        <header class="alm-panel-cab">
            <div><h3><i class="fa-solid fa-arrow-right-arrow-left"></i> Movimientos recientes</h3><p class="text-muted text-sm">Entradas, salidas y ajustes con su costo y destino.</p></div>
            <span class="alm-chip" id="alm-mov-mostrados"><?php echo count($movimientos); ?></span>
        </header>
        <div class="alm-panel-cuerpo">
        <?php if (!$movimientos): ?><p class="text-muted">Aún no hay entradas ni salidas.</p><?php else: ?>
        <div class="alm-barra">
            <label class="alm-busca"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" id="alm-buscar-mov" placeholder="Buscar material, actividad o usuario…" autocomplete="off" aria-label="Buscar movimiento"></label>
        </div>
        <div class="tabla-wrapper"><table class="tabla al-tabla alm-tabla" id="alm-tabla-mov" data-sin-buscador>
            <thead><tr><th>Fecha</th><th>Tipo</th><th>Material</th><th class="num">Cantidad</th><th class="num">Costo unit.</th><th class="num">Importe</th><th>Actividad / orden</th><th>Usuario</th></tr></thead>
            <tbody>
            <?php foreach ($movimientos as $mv): ?>
                <tr data-texto="<?php echo s(mb_strtolower(($mv['material'] ?? '') . ' ' . ($mv['act_codigo'] ?? '') . ' ' . ($mv['act_nombre'] ?? '') . ' ' . ($mv['usuario'] ?? '') . ' ' . ($mv['motivo'] ?? ''))); ?>">
                    <td class="mono"><?php echo s(formatear_fecha($mv['fecha'], 'd/m/Y')); ?></td>
                    <td><span class="al-badge al-tipo-<?php echo s($mv['tipo']); ?>"><?php echo s(Almacen::TIPOS_MOV[$mv['tipo']] ?? $mv['tipo']); ?></span></td>
                    <td><?php echo s($mv['material']); ?><small class="text-muted"> (<?php echo s($mv['unidad']); ?>)</small></td>
                    <td class="num mono"><?php echo $n($mv['cantidad']); ?></td>
                    <td class="num mono"><?php echo $m($mv['costo_unitario']); ?></td>
                    <td class="num mono"><?php echo $m($mv['importe']); ?></td>
                    <td class="text-sm"><?php echo $mv['act_codigo'] ? s($mv['act_codigo'] . ' · ' . $mv['act_nombre']) : ($mv['compromiso_id'] ? 'Orden #' . (int)$mv['compromiso_id'] : '—'); ?><?php if ($mv['motivo'] !== ''): ?><br><small class="text-muted"><?php echo s($mv['motivo']); ?></small><?php endif; ?></td>
                    <td class="text-sm"><?php echo s($mv['usuario']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<script>
(function () {
    const buscar = document.getElementById('alm-buscar');
    const soloBajos = document.getElementById('alm-solo-bajos');
    const tabla = document.getElementById('alm-tabla');
    const mostrados = document.getElementById('alm-mostrados');
    const vacio = document.getElementById('alm-sin-resultados');
    if (tabla) {
        const filas = [...tabla.querySelectorAll('tbody tr[data-texto]')];
        const aplicar = () => {
            const q = (buscar?.value || '').trim().toLowerCase();
            let n = 0;
            filas.forEach(tr => {
                const ok = (!soloBajos?.checked || tr.dataset.bajo === '1') && (!q || (tr.dataset.texto || '').includes(q));
                tr.hidden = !ok;
                if (ok) n++;
            });
            if (mostrados) mostrados.textContent = n + ' mostrados';
            if (vacio) vacio.hidden = n > 0;
        };
        buscar?.addEventListener('input', aplicar);
        soloBajos?.addEventListener('change', aplicar);
        aplicar();
    }

    const buscarMov = document.getElementById('alm-buscar-mov');
    const tablaMov = document.getElementById('alm-tabla-mov');
    const movMostrados = document.getElementById('alm-mov-mostrados');
    if (tablaMov) {
        const filas = [...tablaMov.querySelectorAll('tbody tr[data-texto]')];
        const aplicar = () => {
            const q = (buscarMov?.value || '').trim().toLowerCase();
            let n = 0;
            filas.forEach(tr => {
                const ok = !q || (tr.dataset.texto || '').includes(q);
                tr.hidden = !ok;
                if (ok) n++;
            });
            if (movMostrados) movMostrados.textContent = n;
        };
        buscarMov?.addEventListener('input', aplicar);
    }
})();
</script>
