<?php
/** Láminas guardadas en este equipo. No lleva datos del proyecto: los pone el navegador desde su copia (public/vendor/vplan-offline.js) */
$v = fn(string $f) => '/vendor/' . $f . '?v=' . filemtime(__DIR__ . '/../../public/vendor/' . $f);
$textos = ['copia' => t('Copia del'), 'faltan' => t('{n} imágenes no se pudieron guardar'), 'quitar' => t('Quitar'), 'nada' => t('No hay láminas guardadas en este equipo.'), 'como' => t('Abre un Vplan con conexión y pulsa «Guardar para usar sin conexión».'),
    'caduca' => t('se borra el'), 'nombre' => t('Presentación'), 'ant' => t('Lámina anterior'), 'sig' => t('Lámina siguiente'), 'cerrar' => t('Salir de la presentación'), 'error' => t('No se pudo abrir esta lámina.'), 'menos' => t('Alejar'), 'mas' => t('Acercar')];
?>
<header class="publico-cab"><div>
    <p class="text-sm"><a href="/proyectos"><i class="fa-solid fa-arrow-left"></i> ProjectWeb</a></p>
    <h1><?php echo s(t('Láminas guardadas')); ?></h1>
    <p class="text-muted"><?php echo s(t('Se abren sin conexión. Son una copia de solo lectura: los cambios hechos después no aparecen hasta que la actualices.')); ?></p>
</div></header>
<div id="vp-guardadas" aria-live="polite"></div>
<script src="<?php echo $v('gestos-lienzo.js'); ?>"></script>
<script src="<?php echo $v('vplan-ajuste.js'); ?>"></script>
<script src="<?php echo $v('vplan-presentar.js'); ?>"></script>
<script src="<?php echo $v('vplan-offline.js'); ?>"></script>
<script>
(async function () {
    const T = <?php echo json_encode($textos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>, caja = document.getElementById('vp-guardadas');
    const esc = t => String(t == null ? '' : t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const fecha = (f, hora) => new Date(f).toLocaleString(document.documentElement.lang || 'es', hora ? { dateStyle: 'medium', timeStyle: 'short' } : { dateStyle: 'medium' });
    async function pintar() {
        const l = await VplanLocal.lista();
        caja.innerHTML = l.map(d => '<section class="card publico-seccion"><h2>' + esc(d.vplan) + '</h2><p class="text-muted">' + esc(d.proyecto) + '</p><p class="text-sm"><strong>' + T.copia + ' ' + esc(fecha(d.fecha, true)) + '</strong> · ' + T.caduca + ' ' + esc(fecha(d.caduca)) +
            (d.faltan ? ' · ' + T.faltan.replace('{n}', d.faltan) : '') + ' · <button type="button" class="enlace-boton" data-quitar="' + d.id + '">' + T.quitar + '</button></p><div class="vp-guardadas-lista">' +
            d.laminas.map((x, i) => '<button type="button" class="btn btn-ghost" data-vplan="' + d.id + '" data-i="' + i + '"><i class="fa-solid fa-sheet-plastic"></i> ' + esc(x.titulo) + '</button>').join('') + '</div></section>').join('')
            || '<div class="card publico-vacio"><h2>' + T.nada + '</h2><p class="text-muted">' + T.como + '</p></div>';
    }
    caja.addEventListener('click', async e => {
        const q = e.target.closest('[data-quitar]'), b = e.target.closest('[data-vplan]');
        if (q) { await VplanLocal.borrar(+q.dataset.quitar); return pintar(); }
        const d = b && (await VplanLocal.lista()).find(x => x.id === +b.dataset.vplan);
        if (d) VplanPresentar({ ...T, laminas: d.laminas, actual: d.laminas[+b.dataset.i].id }, async id => { const l = d.laminas.find(x => x.id === id); return { html: l.html, tamano: { ancho_mm: l.ancho, alto_mm: l.alto } }; });
    });
    await pintar();
    VplanLocal.revisar().then(pintar, () => {});
})();
</script>
