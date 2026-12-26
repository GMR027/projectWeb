<?php
// Crear en lote, aplicar un diseño a varias láminas y plantillas guardadas (gestor de un Vplan).
// Variables: $proyecto, $paquete, $laminas, $grupos, $partidas (Partida[]), $plantillas (VplanPlantillas::lista)
$conPlantillas = \Classes\VplanPlantillas::disponible();
$campos = '<input type="hidden" name="proyecto" value="' . (int)$proyecto->id . '"><input type="hidden" name="paquete" value="' . (int)$paquete->id . '">';
$disenos = function (string $id, bool $inicial) use ($plantillas, $laminas) { ?>
    <div class="campo">
        <label for="<?php echo $id; ?>"><?php echo s(t('Diseño')); ?></label>
        <select name="origen" id="<?php echo $id; ?>"<?php echo $inicial ? '' : ' required'; ?>>
            <option value=""><?php echo s(t($inicial ? 'El inicial de Vplan' : 'Elige un diseño…')); ?></option>
            <?php if ($plantillas): ?><optgroup label="<?php echo s(t('Plantillas')); ?>"><?php foreach ($plantillas as $x): ?><option value="plantilla:<?php echo $x['id']; ?>"><?php echo s($x['nombre']); ?></option><?php endforeach; ?></optgroup><?php endif; ?>
            <?php if ($laminas): ?><optgroup label="<?php echo s(t('Láminas de este Vplan')); ?>"><?php foreach ($laminas as $l): ?><option value="lamina:<?php echo (int)$l->id; ?>"><?php echo s($l->titulo); ?></option><?php endforeach; ?></optgroup><?php endif; ?>
        </select>
    </div>
<?php }; ?>
<section class="vp-lote" aria-label="<?php echo s(t('Varias láminas a la vez')); ?>">
    <details class="card" id="vp-lote-crear">
        <summary><i class="fa-solid fa-copy" aria-hidden="true"></i> <b><?php echo s(t('Crear varias láminas')); ?></b> <small class="text-muted"><?php echo s(t('Una por partida, nivel o área')); ?></small></summary>
        <form method="POST" action="/vplan/lote" class="vp-lote-form">
            <?php echo $campos; ?>
            <?php $disenos('vp-lote-dis', true); ?>
            <?php if ($partidas): ?>
            <fieldset class="campo">
                <legend><?php echo s(t('Una lámina por partida')); ?></legend>
                <label class="vp-lote-todas"><input type="checkbox" data-todas="partidas[]"> <?php echo s(t('Todas')); ?></label>
                <div class="vp-lote-lista"><?php foreach ($partidas as $x): ?><label><input type="checkbox" name="partidas[]" value="<?php echo (int)$x->id; ?>"> <span class="mono"><?php echo s($x->codigo); ?></span> <?php echo s($x->nombre); ?></label><?php endforeach; ?></div>
                <small class="text-muted"><?php echo s(t('La primera tabla de tareas de cada lámina muestra su partida.')); ?></small>
            </fieldset>
            <?php endif; ?>
            <div class="campo">
                <label for="vp-lote-nombres"><?php echo s(t('Una lámina por nombre')); ?></label>
                <textarea id="vp-lote-nombres" name="nombres" rows="4" maxlength="8000" placeholder="<?php echo s(t("Nivel 1\nNivel 2\nAzotea")); ?>"></textarea>
                <small class="text-muted"><?php echo s(t('Un nombre por renglón.')); ?></small>
            </div>
            <div class="campo">
                <label for="vp-lote-grupo"><?php echo s(t('Grupo (opcional)')); ?></label>
                <input type="text" id="vp-lote-grupo" name="grupo" maxlength="100" list="vp-lote-grupos">
                <datalist id="vp-lote-grupos"><?php foreach ($grupos as $g): ?><option value="<?php echo s($g); ?>"><?php endforeach; ?></datalist>
            </div>
            <label class="text-sm"><input type="checkbox" name="filas" value="1"> <?php echo s(t('Copiar también los renglones de las tablas')); ?></label>
            <p class="text-sm text-muted"><?php echo s(t('El plano de cada lámina se sube después.')); ?></p>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> <span data-lote-n><?php echo s(t('Crear láminas')); ?></span></button>
        </form>
    </details>
    <?php if ($laminas && $conPlantillas && (count($laminas) > 1 || $plantillas)): ?>
    <details class="card" id="vp-lote-aplicar">
        <summary><i class="fa-solid fa-paint-roller" aria-hidden="true"></i> <b><?php echo s(t('Aplicar un diseño a varias láminas')); ?></b> <small class="text-muted"><?php echo s(t('Mismo acomodo, cada una con su contenido')); ?></small></summary>
        <form method="POST" action="/vplan/aplicar-diseno" class="vp-lote-form" data-confirm="¿Aplicar el diseño?|Cambia el acomodo y el tamaño de hoja de las láminas marcadas. Sus planos, tareas, tablas y textos se conservan, y el diseño anterior queda en «Revisiones».|Sí, aplicar">
            <?php echo $campos; ?>
            <?php $disenos('vp-apl-dis', false); ?>
            <fieldset class="campo">
                <legend><?php echo s(t('Láminas que cambian')); ?></legend>
                <label class="vp-lote-todas"><input type="checkbox" data-todas="laminas[]"> <?php echo s(t('Todas')); ?></label>
                <div class="vp-lote-lista"><?php foreach ($laminas as $l): ?><label><input type="checkbox" name="laminas[]" value="<?php echo (int)$l->id; ?>"> <?php echo s($l->titulo); ?></label><?php endforeach; ?></div>
            </fieldset>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> <?php echo s(t('Aplicar diseño')); ?></button>
        </form>
    </details>
    <?php endif; ?>
    <?php if ($conPlantillas): ?>
    <details class="card" id="vp-plantillas">
        <summary><i class="fa-solid fa-shapes" aria-hidden="true"></i> <b><?php echo s(t('Plantillas')); ?></b> <span class="vp-chip-meta"><?php echo count($plantillas); ?></span> <small class="text-muted"><?php echo s(t('Sirven en todos los Vplan del proyecto')); ?></small></summary>
        <?php if ($laminas): ?>
        <form class="vp-lote-form vp-pl-nueva" id="vp-pl-form">
            <div class="campo"><label for="vp-pl-lamina"><?php echo s(t('Guardar el diseño de')); ?></label>
                <select id="vp-pl-lamina" name="lamina"><?php foreach ($laminas as $l): ?><option value="<?php echo (int)$l->id; ?>"><?php echo s($l->titulo); ?></option><?php endforeach; ?></select></div>
            <div class="campo"><label for="vp-pl-nombre"><?php echo s(t('Nombre de la plantilla')); ?></label><input type="text" id="vp-pl-nombre" name="nombre" maxlength="150" required></div>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> <?php echo s(t('Guardar plantilla')); ?></button>
        </form>
        <?php endif; ?>
        <p class="msr-error-txt text-sm" id="vp-pl-error" role="alert" hidden></p>
        <ul class="vp-pl-lista">
            <?php foreach ($plantillas as $x): ?>
            <li><span><b><?php echo s($x['nombre']); ?></b> <small class="text-muted"><?php echo s($x['hoja'] . ' · ' . $x['bloques'] . ' ' . t('bloques') . ' · ' . $x['fecha'] . ($x['autor'] !== '' ? ' · ' . $x['autor'] : '')); ?></small></span>
                <?php if (puede_borrar_contenido($proyecto)): ?><button type="button" class="vp-ib" data-pl-borrar="<?php echo $x['id']; ?>" data-nombre="<?php echo s($x['nombre']); ?>" title="<?php echo s(t('Borrar plantilla')); ?>" aria-label="<?php echo s(t('Borrar plantilla') . ' ' . $x['nombre']); ?>"><i class="fa-solid fa-trash-can"></i></button><?php endif; ?></li>
            <?php endforeach; ?>
            <?php if (!$plantillas): ?><li class="text-muted text-sm"><?php echo s(t('Aún no hay plantillas. Guarda aquí el diseño de una lámina ya armada.')); ?></li><?php endif; ?>
        </ul>
    </details>
    <?php endif; ?>
</section>
<script>
(function () {
    const post = d => fetch('/api/vplan/plantilla', { method: 'POST', body: new URLSearchParams({ proyecto: <?php echo (int)$proyecto->id; ?>, ...d }) }).then(r => r.json()).catch(() => ({ error: 'Error de conexión' }));
    const err = document.getElementById('vp-pl-error'), fallo = d => { if (err) { err.textContent = d.error || 'No se pudo guardar'; err.hidden = false; } };
    const listo = () => { sessionStorage.setItem('vp-lote-abierto', 'vp-plantillas'); location.reload(); };
    document.querySelectorAll('[data-todas]').forEach(t => {
        const cajas = [...t.closest('form').querySelectorAll('[name="' + t.dataset.todas + '"]')], ver = () => { t.checked = cajas.length > 0 && cajas.every(c => c.checked); t.indeterminate = !t.checked && cajas.some(c => c.checked); };
        t.addEventListener('change', () => cajas.forEach(c => { c.checked = t.checked; }));
        cajas.forEach(c => c.addEventListener('change', ver));
    });
    const lote = document.querySelector('#vp-lote-crear form'), cuenta = lote.querySelector('[data-lote-n]'), base = cuenta.textContent;
    const contar = () => { const n = lote.querySelectorAll('[name="partidas[]"]:checked').length + lote.nombres.value.split('\n').filter(x => x.trim()).length; cuenta.textContent = base + (n ? ' (' + n + ')' : ''); };
    lote.addEventListener('input', contar); lote.addEventListener('change', contar);
    lote.addEventListener('submit', () => { const b = lote.querySelector('[type=submit]'); setTimeout(() => { b.disabled = true; }); });   // un doble clic no crea dos veces
    const f = document.getElementById('vp-pl-form');
    if (f) f.addEventListener('submit', async e => { e.preventDefault(); const d = await post({ accion: 'guardar', lamina: f.lamina.value, nombre: f.nombre.value }); d.success ? listo() : fallo(d); });
    document.addEventListener('click', async e => {
        const b = e.target.closest('[data-pl-borrar]'); if (!b) return;
        if (!(await window.confirmarModal({ titulo: '¿Borrar la plantilla?', mensaje: '«' + b.dataset.nombre + '» se borra para siempre. Las láminas creadas con ella no cambian.', aceptar: 'Sí, borrar', iconoBoton: 'fa-trash-can' }))) return;
        const d = await post({ accion: 'eliminar', id: b.dataset.plBorrar }); d.success ? listo() : fallo(d);
    });
    const ab = sessionStorage.getItem('vp-lote-abierto'); sessionStorage.removeItem('vp-lote-abierto');
    if (ab && document.getElementById(ab)) document.getElementById(ab).open = true;
})();
</script>
