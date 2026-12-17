<?php
/**
 * Selector de materiales del paquete de submittal.
 * Buscador, filtros por especialidad y estado, tarjetas de material y panel
 * de seleccionados con aviso de materiales no aprobados por normativa.
 * Reemplaza la lista genérica de casillas para proyectos con muchos materiales.
 *
 * Variables: $materiales (Material[]), $marcados (ids), $noAprobados (id => ['resumen']),
 * $proyecto, $pedirConfirmacion.
 */
$marcados = array_map('intval', $marcados ?? []);
$noAprobados = is_admin() ? ($noAprobados ?? []) : [];
$totalMateriales = count($materiales);
$espConteo = [];
$selInicial = 0;
$noApSeleccionados = [];
foreach ($materiales as $m) {
    $mid = (int)$m->id;
    $esp = trim((string)$m->especialidad) !== '' ? trim((string)$m->especialidad) : 'Sin especialidad';
    $espConteo[$esp] = ($espConteo[$esp] ?? 0) + 1;
    if (in_array($mid, $marcados, true)) {
        $selInicial++;
        if (isset($noAprobados[$mid])) $noApSeleccionados[] = $m->nombre;
    }
}
ksort($espConteo, SORT_NATURAL | SORT_FLAG_CASE);
$mostrarAviso = $noAprobados && ($noApSeleccionados || !empty($pedirConfirmacion));
$nNoAp = count($noApSeleccionados);
$idProyecto = (int)$proyecto->id;
?>
<div class="sp-mat" id="sp-mat" data-total="<?php echo $totalMateriales; ?>">
    <div class="sp-mat-cab">
        <div class="sp-mat-cab-txt">
            <span class="sp-mat-ico"><i class="fa-solid fa-cubes" aria-hidden="true"></i></span>
            <div>
                <h4>Materiales del paquete</h4>
                <p>Cada material marcado genera su renglón en el MSR. Busca por nombre, marca, modelo, referencia o especialidad.</p>
            </div>
        </div>
        <a class="btn btn-ghost btn-sm sp-mat-agregar" href="/materiales/crear?proyecto=<?php echo $idProyecto; ?>">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Agregar material al catálogo
        </a>
    </div>

    <?php if (!$materiales): ?>
        <p class="sp-mat-sin-materiales">
            <i class="fa-solid fa-cubes" aria-hidden="true"></i>
            No hay materiales en el catálogo de este proyecto. <a href="/materiales/crear?proyecto=<?php echo $idProyecto; ?>">Agrega el primero</a>.
        </p>
    <?php else: ?>
        <div class="sp-mat-barra">
            <div class="sp-mat-busca">
                <label class="sr-only" for="sp-mat-q">Buscar materiales</label>
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" id="sp-mat-q" placeholder="Buscar por nombre, marca, modelo o referencia…" autocomplete="off">
                <button type="button" class="sp-mat-limpia" data-sp-limpiar-busca hidden aria-label="Limpiar búsqueda" title="Limpiar búsqueda">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <label class="sr-only" for="sp-mat-estado">Filtrar por estado</label>
            <select id="sp-mat-estado" class="sp-mat-estado">
                <option value="todos">Todos</option>
                <option value="seleccionados">Seleccionados</option>
                <option value="pendientes">Sin seleccionar</option>
                <?php if ($noAprobados): ?><option value="no_aprobados">No aprobados</option><?php endif; ?>
            </select>
            <div class="sp-mat-acciones">
                <button type="button" class="btn btn-ghost btn-sm" data-sp-accion="todos"><i class="fa-solid fa-check-double" aria-hidden="true"></i> Marcar visibles</button>
                <button type="button" class="btn btn-ghost btn-sm" data-sp-accion="ninguno"><i class="fa-solid fa-eraser" aria-hidden="true"></i> Quitar visibles</button>
            </div>
        </div>

        <div class="sp-mat-chips" role="group" aria-label="Filtrar por especialidad">
            <button type="button" class="sp-mat-chip activo" data-sp-esp="" aria-pressed="true">Todas <span><?php echo $totalMateriales; ?></span></button>
            <?php foreach ($espConteo as $esp => $n): ?>
                <button type="button" class="sp-mat-chip" data-sp-esp="<?php echo s($esp); ?>" aria-pressed="false"><?php echo s($esp); ?> <span><?php echo $n; ?></span></button>
            <?php endforeach; ?>
        </div>

        <div class="sp-mat-cuerpo">
            <div class="sp-mat-principal">
                <div class="sp-mat-resumen-lista">
                    <span id="sp-mat-resultado" role="status" aria-live="polite"><?php echo $totalMateriales; ?> <?php echo $totalMateriales === 1 ? 'material' : 'materiales'; ?></span>
                    <span class="sp-mat-hint">Haz clic en una tarjeta para marcarla</span>
                </div>
                <div class="sp-mat-lista" id="sp-mat-lista">
                    <?php foreach ($materiales as $m):
                        $mid = (int)$m->id;
                        $sel = in_array($mid, $marcados, true);
                        $esp = trim((string)$m->especialidad) !== '' ? trim((string)$m->especialidad) : 'Sin especialidad';
                        $noAp = $noAprobados[$mid] ?? null;
                        $ref = trim((string)$m->referencia);
                        $meta = array_values(array_filter([
                            trim((string)$m->marca),
                            trim((string)$m->modelo),
                            trim((string)$m->valor_extra),
                        ], fn($v) => $v !== ''));
                        $buscar = implode(' ', array_filter([
                            $m->nombre, $m->referencia, $m->marca, $m->modelo, $m->valor_extra, $esp,
                        ], fn($v) => trim((string)$v) !== ''));
                    ?>
                        <label class="sp-mat-card<?php echo $sel ? ' marcado' : ''; ?><?php echo $noAp ? ' no-aprobado' : ''; ?>"
                               data-id="<?php echo $mid; ?>"
                               data-nombre="<?php echo s($m->nombre); ?>"
                               data-referencia="<?php echo s($ref); ?>"
                               data-esp="<?php echo s($esp); ?>"
                               data-no-ap="<?php echo $noAp ? '1' : '0'; ?>"
                               data-buscar="<?php echo s(mb_strtolower($buscar)); ?>">
                            <input type="checkbox" name="materiales[]" value="<?php echo $mid; ?>"<?php echo $sel ? ' checked' : ''; ?>>
                            <span class="sp-mat-thumb">
                                <?php if (!empty($m->imagen)): ?>
                                    <img src="/uploads/materiales/<?php echo s($m->imagen); ?>" alt="" loading="lazy">
                                <?php else: ?>
                                    <i class="fa-solid fa-cube" aria-hidden="true"></i>
                                <?php endif; ?>
                            </span>
                            <span class="sp-mat-txt">
                                <span class="sp-mat-nombre">
                                    <?php echo s($m->nombre); ?>
                                    <?php if ($noAp): ?>
                                        <span class="sp-mat-badge-danger" title="<?php echo s($noAp['resumen']); ?>">
                                            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> NO APROBADO
                                        </span>
                                    <?php endif; ?>
                                </span>
                                <span class="sp-mat-meta">
                                    <?php if ($ref !== ''): ?><span class="mono sp-mat-ref"><?php echo s($ref); ?></span><?php endif; ?>
                                    <?php if ($meta): ?><span><?php echo s(implode(' · ', $meta)); ?></span><?php endif; ?>
                                </span>
                            </span>
                            <span class="sp-mat-esp"><?php echo s($esp); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="sp-mat-sin" id="sp-mat-sin" hidden>
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <strong>No hay materiales que coincidan</strong>
                    <p>Prueba con otra búsqueda o quita los filtros.</p>
                    <button type="button" class="btn btn-ghost btn-sm" data-sp-limpiar>Limpiar filtros</button>
                </div>
            </div>

            <aside class="sp-mat-lateral" aria-label="Materiales seleccionados">
                <div class="sp-mat-sel-cab">
                    <h5><i class="fa-solid fa-list-check" aria-hidden="true"></i> Seleccionados (<span id="sp-mat-sel-cuenta"><?php echo $selInicial; ?></span>)</h5>
                    <button type="button" class="sp-mat-link" id="sp-mat-quitar-todos" data-sp-accion="quitar-todos"<?php echo $selInicial ? '' : ' hidden'; ?>>Quitar todos</button>
                </div>
                <div class="sp-mat-sel-lista" id="sp-mat-sel-lista">
                    <?php foreach ($materiales as $m): if (!in_array((int)$m->id, $marcados, true)) continue;
                        $mid = (int)$m->id;
                        $noAp = $noAprobados[$mid] ?? null;
                        $ref = trim((string)$m->referencia);
                    ?>
                        <div class="sp-mat-sel-item<?php echo $noAp ? ' no-aprobado' : ''; ?>">
                            <div class="sp-mat-sel-txt">
                                <strong><?php echo s($m->nombre); ?></strong>
                                <span class="mono"><?php echo s($ref !== '' ? $ref : 'Sin referencia'); ?></span>
                            </div>
                            <?php if ($noAp): ?><span class="sp-mat-sel-alerta" title="<?php echo s($noAp['resumen']); ?>"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i></span><?php endif; ?>
                            <button type="button" class="sp-mat-sel-x" data-sp-quitar="<?php echo $mid; ?>" aria-label="Quitar <?php echo s($m->nombre); ?>" title="Quitar">
                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="sp-mat-sel-vacio" id="sp-mat-sel-vacio"<?php echo $selInicial ? ' hidden' : ''; ?>>Todavía no has marcado materiales. Los que marques aparecerán aquí.</p>
                <?php if ($noAprobados): ?>
                    <div class="sp-mat-aviso" id="sp-mat-aviso" role="alert"<?php echo $mostrarAviso ? '' : ' hidden'; ?>>
                        <div class="sp-mat-aviso-cab"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><strong>Materiales sin aprobación normativa</strong></div>
                        <p id="sp-mat-aviso-txt"><?php if ($nNoAp): ?>El paquete incluye <b><?php echo $nNoAp; ?></b> material<?php echo $nNoAp === 1 ? '' : 'es'; ?> marcado<?php echo $nNoAp === 1 ? '' : 's'; ?> como <b>NO APROBADO</b><?php echo $noApSeleccionados ? ': ' . s(implode(', ', array_slice($noApSeleccionados, 0, 3))) . (count($noApSeleccionados) > 3 ? '…' : '') : ''; ?>. Confirma para continuar con el envío.<?php else: ?>El paquete incluye materiales marcados como <b>NO APROBADO</b>. Confirma para continuar con el envío.<?php endif; ?></p>
                        <label class="campo-check">
                            <input type="checkbox" name="confirmar_no_aprobados" value="1"<?php echo !empty($pedirConfirmacion) ? ' checked' : ''; ?>>
                            <span>Entiendo el riesgo: enviar el paquete aunque incluya materiales no aprobados</span>
                        </label>
                    </div>
                <?php endif; ?>
            </aside>
        </div>
    <?php endif; ?>
</div>
