<?php // Variables: $proyecto, $herramienta, $info [título, entidad, ruta, ordenable, obligatorias, catálogo], $columnas (todas; activas primero), $error
[$titulo, $entidad, $ruta, $ordenable, $obligatorias] = $info;
$pid = (int)$proyecto->id;
$esLookahead = $herramienta === 'lookahead';
$rejillaKey = \Classes\ListaDiseno::LOOKAHEAD_REJILLA;
$camposCp = \Classes\CamposPersonalizados::deProyecto($pid);
/** Controles de color para una fila de campo personalizado (se guardan junto con el diseño) */
$cpColor = function (string $k, bool $activa) use ($camposCp): string {
    if (!str_starts_with($k, 'cp_')) return '';
    $campo = $camposCp[(int)substr($k, 3)] ?? null;
    if (!$campo) return '';
    $id = (int)$campo['id'];
    $col = \Classes\Color::normalizar((string)($campo['color'] ?? '')) ?? '';
    $dis = $activa ? '' : ' disabled';
    return '<label class="cp-color-lista-wrap" title="Color del título del campo (fondo del encabezado)">'
        . '<input type="color" name="colores[' . $id . ']" value="' . s($col ?: '#1e3a5f') . '" data-color-campo="' . $id . '"'
        . ' aria-label="Color del título de ' . s($campo['nombre']) . '"' . $dis . '><span>Color del título</span></label>'
        . '<label class="cp-sin-color cp-sin-lista"><input type="checkbox" name="sin_color[' . $id . ']" value="1" data-sin-color-campo="' . $id . '"'
        . ($col === '' ? ' checked' : '') . $dis . '> Sin color</label>';
};
$listaOrden = [];
$porColumna = [];
foreach ($columnas as $c) $porColumna[$c['k']] = $c;
if ($esLookahead) {
    $hayDivisor = false;
    foreach ($columnas as $c) {
        if (empty($c['activa'])) continue;
        if ($c['k'] === 'comp' || $c['k'] === 'pta') continue;
        $listaOrden[] = $c;
        if ($c['k'] === $rejillaKey) $hayDivisor = true;
    }
    if (!$hayDivisor) $listaOrden[] = ['k' => $rejillaKey, 'n' => 'Semanas y días', 'generico' => 'Semanas y días', 'propio' => false, 'movil' => false, 'campo' => null, 'activa' => true];
    foreach ($columnas as $c) {
        if (!empty($c['activa']) || $c['k'] === 'comp' || $c['k'] === 'pta' || $c['k'] === $rejillaKey) continue;
        $listaOrden[] = $c;
    }
    $fijasRejilla = array_values(array_filter([$porColumna['comp'] ?? null, $porColumna['pta'] ?? null]));
}
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-table-columns"></i> Diseñar <?php echo s(mb_strtolower($titulo)); ?></h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · elige qué columnas lleva la lista, cómo se llaman<?php echo $ordenable ? ' y en qué orden' : ''; ?></p>
    </div>
    <a href="<?php echo s($ruta); ?>?proyecto=<?php echo $pid; ?>" class="btn btn-ghost">← <?php echo s($titulo); ?></a>
</div>
<?php if ($error): ?><div class="alerta alerta-error"><?php echo s($error); ?></div><?php endif; ?>
<div class="card">
    <form method="POST" action="/lista/diseno" class="formulario" id="lista-diseno">
        <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
        <input type="hidden" name="herramienta" value="<?php echo s($herramienta); ?>">
        <small class="text-muted"><?php echo s(t('Marca las columnas que quieres ver y ponles el nombre que prefieras')); ?><?php echo $ordenable ? s(t('; ordénalas con ☰ o las flechas')) : s(t(' (en esta herramienta el orden de las columnas es fijo)')); ?>.
            <?php echo s(t('Siempre están:')); ?> <strong><?php echo s(implode(', ', array_map(fn($k) => t($info[5][$k][0]), $obligatorias))); ?></strong>.
            <?php echo s(t('Los campos con')); ?> <span class="msr-origen msr-origen-dato">Propio</span> <?php echo s(t('son')); ?> <a href="/campos?proyecto=<?php echo $pid; ?>"><?php echo s(t('campos personalizados')); ?></a> <?php echo s(t('del proyecto.')); ?></small>
        <?php if ($esLookahead): ?>
            <p class="text-muted text-sm">Los campos propios de actividad se crean en <a href="/campos?proyecto=<?php echo $pid; ?>">Campos personalizados</a> y se comparten con el Programa; al crearlos se agregan aquí como columnas.</p>
            <p class="text-muted text-sm">Arrastra o usa las flechas para acomodar las columnas de datos. La fila <strong>Semanas y días</strong> es la rejilla fija: lo que quede encima se pinta antes del calendario y lo que quede debajo, después. <strong>% Comp</strong> y <strong>PTA</strong> se muestran, ocultan y renombran abajo, pero siguen fijas dentro de la rejilla.</p>
            <ul id="cols-lista" class="msr-cols">
                <?php foreach ($listaOrden as $c): if ($c['k'] === $rejillaKey): ?>
                    <li class="la-cols-divisor" data-divisor="1">
                        <span class="col-asa" title="Rejilla fija" aria-hidden="true">▦</span>
                        <input type="hidden" data-f="k" value="<?php echo s($c['k']); ?>">
                        <span><strong>Rejilla de semanas y días</strong> <small class="text-muted">· fija; pon columnas encima (antes) o debajo (después)</small></span>
                    </li>
                <?php else: $oblig = in_array($c['k'], $obligatorias, true); $esCp = str_starts_with($c['k'], 'cp_'); ?>
                    <li draggable="true"<?php echo $esCp ? ' class="cp-col-fila"' : ''; ?> data-k="<?php echo s($c['k']); ?>">
                        <span class="col-asa" title="Arrastra para mover">☰</span>
                        <input type="checkbox" class="col-on"<?php echo $c['activa'] ? ' checked' : ''; ?><?php echo $oblig ? ' disabled title="Siempre visible"' : ''; ?> aria-label="Mostrar <?php echo s($c['generico']); ?>">
                        <input type="hidden" data-f="k" value="<?php echo s($c['k']); ?>">
                        <input type="text" data-f="n" maxlength="60" value="<?php echo $c['propio'] ? s($c['n']) : ''; ?>" placeholder="<?php echo s($c['generico']); ?>" title="Nombre de la columna (vacío = <?php echo s($c['generico']); ?>)">
                        <?php echo $cpColor($c['k'], !empty($c['activa'])); ?>
                        <?php if ($esCp): ?><span class="msr-origen msr-origen-dato">Propio</span><?php endif; ?>
                        <button type="button" class="btn btn-sm btn-ghost" data-mover="-1" title="Mover antes">↑</button>
                        <button type="button" class="btn btn-sm btn-ghost" data-mover="1" title="Mover después">↓</button>
                    </li>
                <?php endif; endforeach; ?>
            </ul>
            <?php if ($fijasRejilla): ?>
                <h4>Dentro de la rejilla de semanas</h4>
                <p class="text-muted text-sm">Estas dos columnas se pintan entre la semana actual y las siguientes; aquí solo eliges si se ven y su nombre.</p>
                <ul id="cols-rejilla" class="msr-cols">
                    <?php foreach ($fijasRejilla as $c): ?>
                        <li data-fija-rejilla="1">
                            <span class="col-asa" title="Posición fija en la rejilla">·</span>
                            <input type="checkbox" class="col-on"<?php echo $c['activa'] ? ' checked' : ''; ?> aria-label="Mostrar <?php echo s($c['generico']); ?>">
                            <input type="hidden" data-f="k" value="<?php echo s($c['k']); ?>">
                            <input type="text" data-f="n" maxlength="60" value="<?php echo $c['propio'] ? s($c['n']) : ''; ?>" placeholder="<?php echo s($c['generico']); ?>" title="Nombre de la columna (vacío = <?php echo s($c['generico']); ?>)">
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php else: ?>
            <ul id="cols-lista" class="msr-cols">
                <?php foreach ($columnas as $c): $oblig = in_array($c['k'], $obligatorias, true); $esCp = str_starts_with($c['k'], 'cp_'); ?>
                    <li<?php echo $esCp ? ' class="cp-col-fila"' : ''; ?><?php echo $ordenable ? ' draggable="true"' : ''; ?> data-k="<?php echo s($c['k']); ?>">
                        <span class="col-asa" title="<?php echo $ordenable ? 'Arrastra para mover' : 'Orden fijo'; ?>"><?php echo $ordenable ? '☰' : '·'; ?></span>
                        <input type="checkbox" class="col-on"<?php echo $c['activa'] ? ' checked' : ''; ?><?php echo $oblig ? ' disabled title="Siempre visible"' : ''; ?> aria-label="Mostrar <?php echo s($c['generico']); ?>">
                        <input type="hidden" data-f="k" value="<?php echo s($c['k']); ?>">
                        <input type="text" data-f="n" maxlength="60" value="<?php echo $c['propio'] ? s($c['n']) : ''; ?>" placeholder="<?php echo s($c['generico']); ?>" title="Nombre de la columna (vacío = <?php echo s($c['generico']); ?>)">
                        <?php echo $cpColor($c['k'], !empty($c['activa'])); ?>
                        <?php if ($esCp): ?><span class="msr-origen msr-origen-dato">Propio</span><?php endif; ?>
                        <?php if ($ordenable): ?>
                            <button type="button" class="btn btn-sm btn-ghost" data-mover="-1" title="Mover antes">↑</button>
                            <button type="button" class="btn btn-sm btn-ghost" data-mover="1" title="Mover después">↓</button>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p style="margin-top:2rem"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> <?php echo s(t('Guardar diseño')); ?></button>
            <button type="submit" name="restablecer" value="1" class="btn btn-ghost" formnovalidate data-confirm="¿Restablecer el diseño?|Vuelven las columnas y los nombres de siempre."><?php echo s(t('Restablecer')); ?></button>
            <a href="<?php echo s($ruta); ?>?proyecto=<?php echo $pid; ?>" class="btn btn-ghost"><?php echo s(t('Cancelar')); ?></a></p>
    </form>
</div>
<script>
(() => {
    const lista = document.getElementById('cols-lista');
    const listas = ['cols-lista', 'cols-rejilla'].map((id) => document.getElementById(id)).filter(Boolean);
    const renumerar = () => {
        let i = 0;
        listas.forEach((ul) => [...ul.children].forEach((li) => {
            if (li.dataset.divisor) {
                const inp = li.querySelector('[data-f="k"]');
                if (inp) { inp.name = `columnas[${i}][k]`; inp.disabled = false; }
                i++;
                return;
            }
            const on = li.querySelector('.col-on');
            if (!on) return;
            const activo = on.checked || on.disabled;
            li.querySelectorAll('[data-f]').forEach((inp) => { inp.name = `columnas[${i}][${inp.dataset.f}]`; inp.disabled = !activo; });
            li.querySelectorAll('[data-color-campo], [data-sin-color-campo]').forEach((inp) => { inp.disabled = !activo; });
            i++;
        }));
    };
    // El selector de color (paleta) de los campos personalizados: al elegir un color se quita «Sin color».
    document.querySelectorAll('.cp-col-fila').forEach((li) => {
        const color = li.querySelector('[data-color-campo]'), sin = li.querySelector('[data-sin-color-campo]');
        if (!color || !sin) return;
        const verColor = () => color.classList.toggle('cp-color-apagado', sin.checked);
        const quitarSin = () => { if (sin.checked) { sin.checked = false; verColor(); } };
        sin.addEventListener('change', verColor);
        color.addEventListener('input', quitarSin);
        color.addEventListener('change', quitarSin);
        verColor();
    });
    listas.forEach((ul) => ul.addEventListener('change', (e) => { if (e.target.classList.contains('col-on')) renumerar(); }));
    lista.addEventListener('click', (e) => {
        const b = e.target.closest('[data-mover]'); if (!b) return;
        const li = b.closest('li'), d = +b.dataset.mover;
        if (d < 0 && li.previousElementSibling) li.previousElementSibling.before(li);
        if (d > 0 && li.nextElementSibling) li.nextElementSibling.after(li);
        renumerar();
    });
    lista.querySelectorAll('li[draggable]').forEach((li) => {
        li.addEventListener('dragstart', (e) => { li.classList.add('arrastrando'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', li.dataset.k); });
        li.addEventListener('dragend', () => { li.classList.remove('arrastrando'); renumerar(); });
    });
    lista.addEventListener('dragover', (e) => {
        e.preventDefault();
        const mov = lista.querySelector('.arrastrando'); if (!mov) return;
        const sig = [...lista.children].filter((x) => x !== mov).find((x) => e.clientY < x.getBoundingClientRect().top + x.offsetHeight / 2);
        sig ? sig.before(mov) : lista.append(mov);
    });
    renumerar();
})();
</script>
