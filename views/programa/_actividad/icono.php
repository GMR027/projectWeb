<?php
/**
 * Campo «Icono de la actividad»: subir una imagen o elegir la foto de un material del catálogo.
 *
 * Espera:
 *   $entidadIcono (Actividad|Subactividad), $catalogo [['id','nombre','ref','esp','img',…]]
 * Opcionales:
 *   $iconoEtiqueta, $iconoAyuda, $iconoDlgDescripcion
 */
$entidadIcono = $entidadIcono ?? null;
$catalogo = isset($catalogo) && is_array($catalogo) ? $catalogo : [];
$iconoEtiqueta = $iconoEtiqueta ?? t('Icono de la actividad');
$iconoAyuda = $iconoAyuda ?? t('Opcional: imagen circular sobre la barra en la Línea de tiempo.');
$iconoDlgDescripcion = $iconoDlgDescripcion ?? t('La foto del material se usará como icono de la actividad.');
$iconoActual = (string)($entidadIcono->icono ?? '');
$iconoActualUrl = $entidadIcono && method_exists($entidadIcono, 'urlIcono')
    ? $entidadIcono->urlIcono()
    : ($iconoActual !== '' ? '/build/img/actividades-iconos/' . basename($iconoActual) : null);
$iconoMaterialPost = filter_var($_POST['icono_material_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$materialesConImagen = array_values(array_filter($catalogo, fn($m) => !empty($m['img'])));
$iconoMaterialSel = null;
if ($iconoMaterialPost) {
    foreach ($materialesConImagen as $m) {
        if ((int)$m['id'] === (int)$iconoMaterialPost) { $iconoMaterialSel = $m; break; }
    }
}
$iconoPreviaUrl = $iconoMaterialSel
    ? '/uploads/materiales/' . basename((string)$iconoMaterialSel['img'])
    : $iconoActualUrl;
$proyectoIdIcono = isset($proyecto->id) ? (int)$proyecto->id : 0;
?>
<label for="icono"><?php echo s($iconoEtiqueta); ?></label>
<div class="icono-campo" data-icono-campo data-icono-inicial="<?php echo s((string)$iconoActualUrl); ?>">
    <div class="icono-campo-fila">
        <span class="prg-icono-vista" data-icono-vista<?php echo $iconoPreviaUrl ? '' : ' hidden'; ?>>
            <img src="<?php echo s((string)$iconoPreviaUrl); ?>" alt="<?php echo s(t('Icono actual')); ?>" data-icono-img>
        </span>
        <div class="icono-campo-acciones">
            <input type="file" id="icono" name="icono" accept="image/png,image/jpeg,image/webp,image/gif">
            <button type="button" class="btn btn-ghost btn-sm" data-icono-abrir>
                <i class="fa-solid fa-cubes" aria-hidden="true"></i> <?php echo s(t('Elegir de materiales')); ?>
            </button>
        </div>
    </div>
    <input type="hidden" name="icono_material_id" value="<?php echo $iconoMaterialPost ? (int)$iconoMaterialPost : ''; ?>" data-icono-material-id>
    <div class="icono-material-sel" data-icono-material-sel<?php echo $iconoMaterialSel ? '' : ' hidden'; ?>>
        <span><?php echo s(t('Material seleccionado:')); ?></span>
        <strong data-icono-material-nombre><?php echo s((string)($iconoMaterialSel['nombre'] ?? '')); ?></strong>
        <button type="button" class="btn btn-ghost btn-xs" data-icono-quitar-material>
            <i class="fa-solid fa-xmark" aria-hidden="true"></i> <?php echo s(t('Quitar selección')); ?>
        </button>
    </div>
    <?php if ($iconoActual !== ''): ?>
        <label class="campo-check">
            <input type="checkbox" name="quitar_icono" value="1" data-icono-quitar<?php echo !empty($_POST['quitar_icono']) ? ' checked' : ''; ?>>
            <?php echo s(t('Quitar el icono actual')); ?>
        </label>
    <?php endif; ?>
    <small><?php echo s($iconoAyuda); ?> <?php echo s(t('También puedes elegir la foto de un material del catálogo.')); ?></small>
</div>

<dialog id="icono-materiales-dlg" class="icono-dlg no-print" data-icono-dlg aria-labelledby="icono-materiales-titulo">
    <header class="ventana-cab">
        <span class="ventana-icono" aria-hidden="true"><i class="fa-solid fa-cubes"></i></span>
        <div class="ventana-cab-txt">
            <span class="ventana-eyebrow"><?php echo s(t('Materiales')); ?></span>
            <h3 id="icono-materiales-titulo"><?php echo s(t('Elegir imagen de un material')); ?></h3>
            <p><?php echo s($iconoDlgDescripcion); ?></p>
        </div>
        <button type="button" class="ventana-x" data-icono-cerrar aria-label="<?php echo s(t('Cerrar')); ?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </header>
    <div class="ventana-cuerpo icono-dlg-cuerpo">
        <?php if (!$materialesConImagen): ?>
            <p class="text-muted">
                <?php echo s(t('Aún no hay materiales con imagen en el catálogo.')); ?>
                <?php if ($proyectoIdIcono): ?>
                    <a href="/materiales?proyecto=<?php echo $proyectoIdIcono; ?>" target="_blank" rel="noopener"><?php echo s(t('Ir al catálogo')); ?></a>
                <?php endif; ?>
            </p>
        <?php else: ?>
            <input type="search" class="icono-dlg-buscar" data-icono-buscar placeholder="<?php echo s(t('Buscar material…')); ?>" aria-label="<?php echo s(t('Buscar material…')); ?>" autocomplete="off">
            <div class="icono-dlg-grid" data-icono-grid>
                <?php foreach ($materialesConImagen as $m): ?>
                    <?php
                    $imgMat = '/uploads/materiales/' . basename((string)$m['img']);
                    $textoMat = mb_strtolower(trim(($m['nombre'] ?? '') . ' ' . ($m['ref'] ?? '') . ' ' . ($m['esp'] ?? '')));
                    ?>
                    <button type="button" class="icono-dlg-item" data-icono-elegir
                            data-id="<?php echo (int)$m['id']; ?>"
                            data-img="<?php echo s($imgMat); ?>"
                            data-nombre="<?php echo s((string)($m['nombre'] ?? '')); ?>"
                            data-texto="<?php echo s($textoMat); ?>">
                        <img class="mat-thumb" src="<?php echo s($imgMat); ?>" alt="" loading="lazy">
                        <span class="icono-dlg-nombre"><?php echo s((string)($m['nombre'] ?? '')); ?></span>
                        <?php if (!empty($m['ref'])): ?><span class="icono-dlg-ref mono"><?php echo s((string)$m['ref']); ?></span><?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <p class="text-muted text-sm" data-icono-sin-resultados hidden><?php echo s(t('Sin resultados.')); ?></p>
        <?php endif; ?>
    </div>
    <div class="ventana-pie">
        <button type="button" class="btn btn-ghost btn-sm" data-icono-cerrar><?php echo s(t('Cerrar')); ?></button>
    </div>
</dialog>

<script>
(function () {
    const raiz = document.querySelector('[data-icono-campo]');
    if (!raiz) return;
    const dlg = document.getElementById('icono-materiales-dlg');
    const abrir = raiz.querySelector('[data-icono-abrir]');
    const hidden = raiz.querySelector('[data-icono-material-id]');
    const vista = raiz.querySelector('[data-icono-vista]');
    const img = raiz.querySelector('[data-icono-img]');
    const sel = raiz.querySelector('[data-icono-material-sel]');
    const selNombre = raiz.querySelector('[data-icono-material-nombre]');
    const quitarSel = raiz.querySelector('[data-icono-quitar-material]');
    const quitar = raiz.querySelector('[data-icono-quitar]');
    const archivo = raiz.querySelector('input[type="file"][name="icono"]');
    const inicial = raiz.dataset.iconoInicial || '';
    const items = dlg ? Array.from(dlg.querySelectorAll('[data-icono-elegir]')) : [];
    const buscar = dlg ? dlg.querySelector('[data-icono-buscar]') : null;
    const sinResultados = dlg ? dlg.querySelector('[data-icono-sin-resultados]') : null;
    let archivoUrl = '';

    const revocar = () => {
        if (archivoUrl && window.URL && typeof URL.revokeObjectURL === 'function') URL.revokeObjectURL(archivoUrl);
        archivoUrl = '';
    };
    const pintar = () => {
        if (!vista || !img) return;
        const id = hidden ? hidden.value.trim() : '';
        const item = id ? items.find(b => b.dataset.id === id) : null;
        let url = '';
        if (archivoUrl) url = archivoUrl;
        else if (item) url = item.dataset.img || '';
        else if (inicial && !(quitar && quitar.checked)) url = inicial;
        if (url) {
            img.src = url;
            vista.hidden = false;
        } else {
            img.removeAttribute('src');
            vista.hidden = true;
        }
        if (sel) sel.hidden = !item;
        if (item && selNombre) selNombre.textContent = item.dataset.nombre || '';
    };
    const cerrar = () => {
        if (!dlg) return;
        if (typeof dlg.close === 'function' && dlg.open) dlg.close();
        else dlg.removeAttribute('open');
    };
    const abrirDlg = () => {
        if (!dlg) return;
        if (typeof dlg.showModal === 'function') dlg.showModal();
        else dlg.setAttribute('open', '');
        if (buscar) {
            buscar.value = '';
            buscar.dispatchEvent(new Event('input'));
            buscar.focus();
        }
    };
    if (abrir) abrir.addEventListener('click', abrirDlg);
    if (dlg) {
        dlg.querySelectorAll('[data-icono-cerrar]').forEach(b => b.addEventListener('click', cerrar));
        dlg.addEventListener('click', e => { if (e.target === dlg) cerrar(); });
        // Enter en el buscador no debe enviar el formulario de la actividad que envuelve al diálogo
        dlg.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target && e.target.tagName === 'INPUT') e.preventDefault(); });
    }
    items.forEach(b => b.addEventListener('click', () => {
        if (hidden) hidden.value = b.dataset.id || '';
        if (quitar) quitar.checked = false;
        revocar();
        if (archivo) archivo.value = '';
        pintar();
        cerrar();
    }));
    if (quitarSel) quitarSel.addEventListener('click', () => {
        if (hidden) hidden.value = '';
        pintar();
    });
    if (archivo) archivo.addEventListener('change', () => {
        const f = archivo.files && archivo.files[0];
        revocar();
        if (f) {
            if (hidden) hidden.value = '';
            if (quitar) quitar.checked = false;
            if (window.URL && typeof URL.createObjectURL === 'function') archivoUrl = URL.createObjectURL(f);
        }
        pintar();
    });
    if (quitar) quitar.addEventListener('change', () => {
        if (quitar.checked) {
            if (hidden) hidden.value = '';
            revocar();
            if (archivo) archivo.value = '';
        }
        pintar();
    });
    if (buscar) {
        const norm = s => (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        buscar.addEventListener('input', () => {
            const q = norm(buscar.value.trim());
            let visibles = 0;
            items.forEach(b => {
                const ok = !q || norm(b.dataset.texto || '').includes(q);
                b.hidden = !ok;
                if (ok) visibles++;
            });
            if (sinResultados) sinResultados.hidden = visibles > 0;
        });
    }
    pintar();
})();
</script>
