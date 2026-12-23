<?php
/**
 * Aviso del recorrido automático de actividades.
 * Se incluye en Programa, Línea de tiempo y Dependencias. No necesita variables además de $proyecto.
 */
$recAv = $recorridoAviso ?? null;
if ($recAv === null && !empty($proyecto)) {
    try { $recAv = \Classes\RecorridoAutomatico::ultimoAviso((int)$proyecto->id); } catch (\Throwable $e) { $recAv = null; }
}
$recResultado = (string)($_GET['recorrido'] ?? '');
$recPuedeGestionar = !empty($proyecto) && puede_gestionar_proyecto($proyecto);
$recUrlActual = (string)($_SERVER['REQUEST_URI'] ?? '');
$recPath = parse_url($recUrlActual, PHP_URL_PATH) ?: '';
if (!in_array($recPath, ['/programa', '/lineatiempo', '/dependencias'], true)) $recUrlActual = '/programa?proyecto=' . (int)($proyecto->id ?? 0);
$recFmt = fn(string $f): string => $f !== '' ? formatear_fecha($f, 'd/m/Y') : '—';
$recPlural = fn(int $n, string $uno, string $varios): string => $n === 1 ? "1 $uno" : "$n $varios";
?>
<?php if ($recResultado === 'deshecho'): ?>
    <?php $recRest = max(0, (int)($_GET['restauradas'] ?? 0)); $recOmit = max(0, (int)($_GET['omitidas'] ?? 0)); ?>
    <div class="rec-aviso rec-aviso--ok" role="status">
        <span class="rec-aviso-ico" aria-hidden="true"><i class="fa-solid fa-rotate-left"></i></span>
        <div class="rec-aviso-cuerpo">
            <strong>Cambios del monitoreo deshechos</strong>
            <p>Se restauraron las fechas de <?php echo s($recPlural($recRest, 'actividad o subactividad', 'actividades y subactividades')); ?>.</p>
            <?php if ($recOmit > 0): ?><p class="rec-aviso-alerta"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> <?php echo s($recPlural($recOmit, 'fecha cambió después y no se pisó', 'fechas cambiaron después y no se pisaron')); ?>.</p><?php endif; ?>
        </div>
    </div>
<?php elseif ($recResultado === 'error'): ?>
    <div class="rec-aviso rec-aviso--error" role="alert">
        <span class="rec-aviso-ico" aria-hidden="true"><i class="fa-solid fa-circle-exclamation"></i></span>
        <div class="rec-aviso-cuerpo"><strong>No se pudieron deshacer los cambios del monitoreo</strong><p><?php echo s(texto_param($_GET['mensaje'] ?? 'Inténtalo de nuevo.')); ?></p></div>
    </div>
<?php elseif ($recAv): ?>
    <?php
    $recCambios = $recAv['cambios'] ?? [];
    $recAvisos = $recAv['avisos'] ?? [];
    $recActs = [];
    $recSubs = 0;
    foreach ($recCambios as $c) {
        if (!empty($c['actividad_id'])) $recActs[(int)$c['actividad_id']] = true;
        if (($c['tipo'] ?? '') === 'subactividad') $recSubs++;
    }
    $recNActs = count($recActs);
    ?>
    <div class="rec-aviso" data-rec-aviso="<?php echo (int)$recAv['id']; ?>" role="status">
        <span class="rec-aviso-ico" aria-hidden="true"><i class="fa-solid fa-arrows-rotate"></i></span>
        <div class="rec-aviso-cuerpo">
            <strong>Monitoreo automático aplicado</strong>
            <p>Se recorrieron <?php echo s($recPlural($recNActs, 'actividad', 'actividades')); ?><?php if ($recSubs > 0): ?> y <?php echo s($recPlural($recSubs, 'subactividad', 'subactividades')); ?><?php endif; ?> por inicio vencido sin iniciar o por dependencia.</p>
            <details class="rec-aviso-detalle">
                <summary>Ver detalle (<?php echo count($recCambios); ?> cambio<?php echo count($recCambios) === 1 ? '' : 's'; ?><?php echo $recAvisos ? ', ' . count($recAvisos) . ' aviso' . (count($recAvisos) === 1 ? '' : 's') : ''; ?>)</summary>
                <ul class="rec-aviso-lista">
                    <?php foreach ($recCambios as $c): ?>
                        <li>
                            <span class="rec-aviso-cod mono"><?php echo s((string)($c['codigo'] ?? '')); ?></span>
                            <span class="rec-aviso-nom"><?php echo s((string)($c['nombre'] ?? '')); ?></span>
                            <span class="rec-aviso-fechas"><span class="mono"><?php echo s($recFmt((string)($c['inicio'] ?? ''))); ?> → <?php echo s($recFmt((string)($c['fin'] ?? ''))); ?></span> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i> <strong class="mono"><?php echo s($recFmt((string)($c['nuevo_inicio'] ?? ''))); ?> → <?php echo s($recFmt((string)($c['nuevo_fin'] ?? ''))); ?></strong></span>
                            <span class="rec-aviso-motivo"><?php echo s(($c['motivo'] ?? '') === 'inicio_vencido' ? 'Inicio vencido' : (($c['detalle'] ?? '') !== '' ? (string)$c['detalle'] : 'Dependencia')); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($recAvisos): ?>
                    <div class="rec-aviso-no-movidas">
                        <strong><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> No se movieron</strong>
                        <ul class="rec-aviso-lista">
                            <?php foreach ($recAvisos as $a): ?>
                                <li>
                                    <span class="rec-aviso-cod mono"><?php echo s((string)($a['codigo'] ?? '')); ?></span>
                                    <span class="rec-aviso-nom"><?php echo s((string)($a['nombre'] ?? '')); ?></span>
                                    <span class="rec-aviso-motivo"><?php echo s((string)($a['motivo'] ?? '')); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </details>
        </div>
        <div class="rec-aviso-acciones">
            <?php if ($recPuedeGestionar): ?>
                <form method="post" action="/recorrido/deshacer" onsubmit="return confirm('¿Deshacer el último monitoreo automático? Se restaurarán las fechas anteriores de las actividades que no hayan cambiado después.');">
                    <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>">
                    <input type="hidden" name="id" value="<?php echo (int)$recAv['id']; ?>">
                    <input type="hidden" name="volver" value="<?php echo s($recUrlActual); ?>">
                    <button type="submit" class="btn btn-sm btn-ghost" title="Restaurar las fechas anteriores de este recorrido"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Deshacer</button>
                </form>
            <?php endif; ?>
            <button type="button" class="rec-aviso-cerrar" data-rec-cerrar title="Ocultar este aviso" aria-label="Ocultar el aviso del monitoreo automático"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
    </div>
<?php endif; ?>
<?php if ($recAv || $recResultado !== ''): ?>
<script>
(function () {
    document.querySelectorAll('[data-rec-aviso]').forEach(function (el) {
        var key = 'pw-rec-aviso-' + el.getAttribute('data-rec-aviso');
        try { if (localStorage.getItem(key) === '1') { el.hidden = true; return; } } catch (e) {}
        var b = el.querySelector('[data-rec-cerrar]');
        if (b) b.addEventListener('click', function () {
            try { localStorage.setItem(key, '1'); } catch (e) {}
            el.hidden = true;
        });
    });
})();
</script>
<?php endif; ?>
