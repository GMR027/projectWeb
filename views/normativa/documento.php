<?php // Variables: $proyecto, $doc, $fragmentos, $q, $puede, $pagina, $paginas, $modoVisor, $avisoVisor
use Classes\Normativa;
$pid = (int)$proyecto->id;
$docId = (int)$doc['id'];
$totalPaginas = max(1, (int)($paginas ?? $doc['paginas'] ?? 1));
$pagina = max(1, min($totalPaginas, (int)($pagina ?? 1)));
$modoVisor = ($modoVisor ?? 'texto') === 'pdf' ? 'pdf' : 'texto';
$avisoVisor = (string)($avisoVisor ?? '');
$urlBase = '/normativa/documento?' . http_build_query(['proyecto' => $pid, 'id' => $docId]);
$urlVer = '/normativa/ver?' . http_build_query(['proyecto' => $pid, 'id' => $docId]);
$urlDescargar = '/normativa/pdf?' . http_build_query(['proyecto' => $pid, 'id' => $docId, 'descargar' => 1]);
$urlDoc = fn(array $extra = []) => $urlBase . ($extra ? '&' . http_build_query($extra) : '');
$marcar = function (string $texto) use ($q): string {
    if ($q === '') return s($texto);
    $partes = @preg_split('/(' . preg_quote($q, '/') . ')/iu', $texto, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($partes)) return s($texto);
    $out = '';
    foreach ($partes as $i => $parte) $out .= ($i % 2 === 1 ? '<mark class="norm-mark">' . s($parte) . '</mark>' : s($parte));
    return $out;
};
$nMostradas = count($fragmentos);
$totalClausulas = (int)$doc['fragmentos'];
$jsonCfg = json_encode([
    'modo' => $modoVisor, 'url' => $urlVer, 'worker' => '/vendor/pdfjs/pdf.worker.min.js',
    'pagina' => $pagina, 'total' => $totalPaginas,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-scale-balanced"></i> <?php echo s($doc['titulo']); ?></h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · lee el documento en el visor y salta a cada cláusula indexada.</p>
        <div class="herr-meta">
            <span class="herr-chip"><i class="fa-solid fa-book"></i><?php echo s(Normativa::TIPOS[$doc['tipo']] ?? $doc['tipo']); ?></span>
            <?php if ($doc['codigo'] !== ''): ?><span class="herr-chip herr-chip-suave"><i class="fa-solid fa-hashtag"></i><?php echo s($doc['codigo']); ?></span><?php endif; ?>
            <span class="herr-chip herr-chip-suave"><i class="fa-solid fa-language"></i><?php echo s(Normativa::IDIOMAS[$doc['idioma']] ?? $doc['idioma']); ?></span>
            <span class="herr-chip herr-chip-suave"><i class="fa-solid fa-file-lines"></i><b><?php echo $totalPaginas; ?></b> páginas</span>
            <span class="herr-chip herr-chip-suave"><i class="fa-solid fa-list-ol"></i><b><?php echo $totalClausulas; ?></b> cláusulas</span>
            <?php if (($doc['estado'] ?? '') !== 'indexado'): ?><span class="herr-chip"><i class="fa-solid fa-triangle-exclamation"></i><?php echo s(($doc['estado'] ?? '') === 'sin_texto' ? 'Sin texto seleccionable' : 'No se pudo leer'); ?></span><?php endif; ?>
        </div>
    </div>
    <div class="la-controles">
        <a href="/normativa?proyecto=<?php echo $pid; ?>" class="btn btn-ghost"><i class="fa-solid fa-arrow-left"></i> Documentos</a>
    </div>
</div>

<div class="norm-lector" id="norm-visor">
    <section class="suite-panel norm-visor-panel" aria-label="Visor del documento">
        <div class="norm-barra">
            <?php if ($modoVisor === 'pdf'): ?>
                <div class="norm-barra-grupo">
                    <button type="button" class="btn btn-sm btn-ghost" id="norm-ant" title="Página anterior" aria-label="Página anterior" disabled><i class="fa-solid fa-chevron-left"></i></button>
                    <span class="norm-pagina"><input type="number" id="norm-pagina" min="1" max="<?php echo $totalPaginas; ?>" value="<?php echo $pagina; ?>" aria-label="Página actual" title="Escribe una página y pulsa Enter"> <span>/ <span id="norm-total"><?php echo $totalPaginas; ?></span></span></span>
                    <button type="button" class="btn btn-sm btn-ghost" id="norm-sig" title="Página siguiente" aria-label="Página siguiente" disabled><i class="fa-solid fa-chevron-right"></i></button>
                </div>
                <div class="norm-barra-grupo">
                    <button type="button" class="btn btn-sm btn-ghost" id="norm-menos" title="Alejar" aria-label="Alejar"><i class="fa-solid fa-minus"></i></button>
                    <span class="norm-zoom-txt" id="norm-zoom-txt">100%</span>
                    <button type="button" class="btn btn-sm btn-ghost" id="norm-mas" title="Acercar" aria-label="Acercar"><i class="fa-solid fa-plus"></i></button>
                    <button type="button" class="btn btn-sm btn-ghost" id="norm-ajustar" title="Ajustar al ancho">Ajustar</button>
                </div>
            <?php else: ?>
                <span class="text-muted text-sm"><i class="fa-regular fa-file-lines"></i> Sin vista previa en PDF</span>
            <?php endif; ?>
            <div class="norm-barra-acciones">
                <?php if ($modoVisor === 'pdf'): ?>
                    <a class="btn btn-sm btn-ghost" id="norm-abrir" href="<?php echo s($urlVer); ?>#page=<?php echo $pagina; ?>" target="_blank" rel="noopener" title="Abrir en otra pestaña"><i class="fa-solid fa-arrow-up-right-from-square"></i><span class="hide-m">Abrir</span></a>
                <?php endif; ?>
                <a class="btn btn-sm btn-primary" href="<?php echo s($urlDescargar); ?>" title="Descargar archivo original"><i class="fa-solid fa-download"></i><span class="hide-m">Descargar</span></a>
            </div>
        </div>
        <div class="norm-marco" id="norm-marco">
            <?php if ($modoVisor === 'pdf'): ?>
                <div class="norm-visor-msg" id="norm-cargando"><i class="fa-solid fa-spinner fa-spin"></i><p>Cargando documento…</p></div>
                <canvas id="norm-canvas" hidden aria-label="Documento <?php echo s($doc['titulo']); ?>"></canvas>
                <div class="norm-visor-msg norm-visor-error" id="norm-error" hidden><i class="fa-solid fa-triangle-exclamation"></i><p id="norm-error-txt">No se pudo mostrar el documento.</p><a class="btn btn-sm btn-ghost" href="<?php echo s($urlVer); ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Abrir en otra pestaña</a></div>
            <?php else: ?>
                <div class="norm-visor-msg norm-visor-sin"><i class="fa-regular fa-file-lines"></i><p><?php echo s($avisoVisor !== '' ? $avisoVisor : 'Vista previa no disponible para este documento.'); ?></p><a class="btn btn-sm btn-primary" href="<?php echo s($urlDescargar); ?>"><i class="fa-solid fa-download"></i> Descargar archivo</a></div>
            <?php endif; ?>
        </div>
    </section>

    <aside class="suite-panel norm-clausulas" aria-label="Cláusulas del documento">
        <div class="norm-clausulas-cab">
            <h3><i class="fa-solid fa-list-ol"></i> Cláusulas <span class="suite-chip"><?php echo $nMostradas; ?><?php echo $q !== '' && $totalClausulas !== $nMostradas ? ' de ' . $totalClausulas : ''; ?></span></h3>
            <p class="text-muted text-sm"><?php echo $modoVisor === 'pdf' ? 'Toca una cláusula para ir a su página en el visor.' : 'Consulta el documento por sus cláusulas indexadas.'; ?></p>
        </div>
        <form method="get" action="/normativa/documento" class="suite-toolbar norm-busca">
            <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
            <input type="hidden" name="id" value="<?php echo $docId; ?>">
            <input type="hidden" name="pagina" id="norm-busca-pagina" value="<?php echo $pagina; ?>">
            <label class="norm-busca-campo"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" name="q" value="<?php echo s($q); ?>" placeholder="Buscar en este documento…" aria-label="Buscar en este documento"></label>
            <button class="btn btn-sm btn-ghost" type="submit">Buscar</button>
            <?php if ($q !== ''): ?><a class="btn btn-sm btn-ghost" href="<?php echo s($urlDoc(['pagina' => $pagina])); ?>">Limpiar</a><?php endif; ?>
        </form>
        <div class="norm-clausulas-lista" id="norm-clausulas-lista">
            <?php if (!$fragmentos): ?>
                <div class="norm-sin-clausulas">
                    <?php if ($q !== ''): ?>
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <b>Sin coincidencias</b>
                        <p>No hay cláusulas que coincidan con «<?php echo s($q); ?>».</p>
                        <a class="btn btn-sm btn-ghost" href="<?php echo s($urlDoc(['pagina' => $pagina])); ?>">Limpiar búsqueda</a>
                    <?php else: ?>
                        <i class="fa-regular fa-file-circle-question"></i>
                        <b>Sin cláusulas</b>
                        <p><?php echo s($doc['nota'] ?: (($doc['estado'] ?? '') === 'sin_texto' ? 'El PDF no tiene texto seleccionable (parece escaneado); el visor sigue disponible.' : 'No hay cláusulas que mostrar.')); ?></p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <ul class="norm-clausulas-ul">
                    <?php foreach ($fragmentos as $f): $fp = max(1, (int)$f['pagina']); $sec = Normativa::seccionCsi($f['csi'] ?? null); ?>
                        <li class="norm-clausula<?php echo $fp === $pagina ? ' en-pagina' : ''; ?>" data-pagina="<?php echo $fp; ?>">
                            <div class="norm-clausula-cab">
                                <strong><?php echo $marcar(($f['clausula'] !== '' ? $f['clausula'] . ' ' : '') . $f['titulo']); ?></strong>
                                <span class="norm-clausula-pag" title="Página <?php echo $fp; ?>">pág. <?php echo $fp; ?></span>
                            </div>
                            <div class="norm-clausula-meta"><?php echo strtoupper(s($f['idioma'])); ?><?php echo $sec !== '' ? ' · ' . s($sec) : ''; ?></div>
                            <p class="norm-clausula-txt"><?php echo $marcar((string)$f['texto']); ?><?php echo mb_strlen((string)$f['texto']) >= 600 ? '…' : ''; ?></p>
                            <?php if ($modoVisor === 'pdf'): ?>
                                <a class="btn btn-sm btn-ghost norm-clausula-ir" href="<?php echo s($urlDoc(['pagina' => $fp])); ?>#norm-visor" data-pagina="<?php echo $fp; ?>"><i class="fa-solid fa-arrow-right-to-bracket"></i> Ir a la página <?php echo $fp; ?></a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </aside>
</div>

<script>window.NORM_VISOR = <?php echo $jsonCfg; ?>;</script>
<?php if ($modoVisor === 'pdf'): ?>
<script src="/vendor/pdfjs/pdf.min.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/pdfjs/pdf.min.js'); ?>"></script>
<?php endif; ?>
<script src="/vendor/normativa-visor.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/normativa-visor.js'); ?>"></script>
