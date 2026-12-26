<?php
// La hoja de la lámina: un lienzo del tamaño elegido con sus bloques posicionados en %.
// Variables: $proyecto, $lamina, $bloques, $porBloque, $tablasPorId, $nRec, $puedeEditar, $modoDiseno
use Classes\VplanDiseno;
use Classes\Vplan;
use Model\VplanBloque;

$fd = fn($f) => $f ? formatear_fecha($f) : '';
$cq = fn(float $pt) => round($pt / 1224.57 * 100, 4) . 'cqw';   // pt de referencia (tabloide) -> ancho del lienzo
$nRec = (int)$nRec;
// Nombre de cada tarea, para el rótulo de las marcas ligadas a ella
$nombresTareas = [];
foreach ($tareas ?? [] as $x) $nombresTareas['a' . (int)$x['actividad']->id] = $x['actividad']->nombre;
foreach ($porBloque as $x) foreach ($x['grupos'] as $y) foreach ($y['tareas'] as $z) $nombresTareas[\Classes\VplanTareas::nodo($z['actividad'])] = $z['actividad']->nombre;
$paletaEstadoProyecto = \Classes\ColoresEstado::configuradoAvance($proyecto);
// Colores de estado de la simbología del schedule: los usan la tabla y el rombo de restricciones (con el semáforo del tema como respaldo)
$varsEstado = '';
foreach ($lamina->coloresSimbologiaSchedule() as $clave => $hex) {
    $varsEstado .= '--vp-est-' . $clave . ':' . s($hex) . ';';
    $varsEstado .= '--vp-est-' . $clave . '-tinta:' . s(Vplan::tintaSobre($hex)) . ';';
    if ($clave === 'restriccion') $varsEstado .= '--vp-est-restriccion-borde:' . s(Vplan::oscurecer($hex)) . ';';
}
$editarFila = function ($t, $n, $campo) use ($puedeEditar, $fd) {
    $esSub = ($t['tipo'] ?? 'actividad') === 'subactividad';
    if ($esSub || !$puedeEditar) return s($fd($t['rec'][$n - 1][$campo] ?? null));
    return '<input type="date" class="vp-rec" data-actividad="' . (int)$t['actividad']->id . '" data-n="' . $n . '" data-campo="' . $campo . '" data-titulo="' . s(Vplan::etiquetaRecovery($n) . ' · ' . ($campo === 'inicio' ? 'inicio' : 'fin')) . '" value="' . s($t['rec'][$n - 1][$campo] ?? '') . '">';
};
$alinear = ['izquierda' => 'flex-start', 'centro' => 'center', 'derecha' => 'flex-end'];
$tam = function (VplanBloque $b, float $defecto) use ($cq): string {
    $c = $b->config();
    return 'font-size:' . $cq(!empty($c['tamano']) ? (float)$c['tamano'] : $defecto) . ';' . (!empty($c['negrita']) ? 'font-weight:700;' : '') . (!empty($c['color']) ? 'color:' . s($c['color']) . ';' : '');
};
/** Tamaño (en % del bloque) de una imagen que se ajusta sin deformarse dentro de su bloque */
$ajuste = function (?string $archivo, VplanBloque $b) use ($lamina): ?array {
    $ruta = $archivo ? \Classes\Imagenes::CARPETA_VPLAN . '/' . basename($archivo) : null;
    $dim = $ruta && is_file($ruta) ? @getimagesize($ruta) : false;
    if (!$dim || $dim[0] < 1 || $dim[1] < 1) return null;
    $caja = ((float)$b->w * (float)$lamina->ancho_mm) / max(0.01, (float)$b->h * (float)$lamina->alto_mm);
    $img = $dim[0] / $dim[1];
    return $img > $caja ? [100.0, round($caja / $img * 100, 3)] : [round($img / $caja * 100, 3), 100.0];
};
?>
<div class="vp-lamina vp-sheet<?php echo $modoDiseno ? ' vp-diseno' : ''; ?>" id="vp-sheet" style="aspect-ratio:<?php echo (int)$lamina->ancho_mm; ?> / <?php echo (int)$lamina->alto_mm; ?>;--vp-ratio:<?php echo round($lamina->ancho_mm / max(1, $lamina->alto_mm), 4); ?>;<?php echo $varsEstado; ?>" data-ancho="<?php echo (int)$lamina->ancho_mm; ?>" data-alto="<?php echo (int)$lamina->alto_mm; ?>">
<?php foreach ($bloques as $b):
    $cfg = $b->config();
    $estilo = 'left:' . (float)$b->x . '%;top:' . (float)$b->y . '%;width:' . (float)$b->w . '%;height:' . (float)$b->h . '%;z-index:' . (int)$b->z . ';';
    $porId = spl_object_id($b);
    if ($b->tipo === 'tabla' && !isset($tablasPorId[(int)($cfg['tabla_id'] ?? 0)])) continue;
    $oculto = !empty($cfg['oculto']);
    if ($oculto && !$modoDiseno) continue;   // oculto: no se ve (en modo diseño se ve atenuado para poder mostrarlo)
?>
    <div class="vp-blk vp-b-<?php echo s($b->tipo); ?><?php echo $oculto ? ' vp-b-oculto' : ''; ?>" data-id="<?php echo (int)$b->id; ?>" data-tipo="<?php echo s($b->tipo); ?>" style="<?php echo $estilo; ?>">
    <?php switch ($b->tipo):
        case 'titulo': case 'supervisor': case 'fecha': case 'texto':
            $texto = Vplan::textoDeBloque($b, $lamina, $proyecto);
            $lineas = $texto === '' ? [] : explode("\n", $texto);
            $propio = trim((string)($cfg['texto'] ?? '')) !== '';
            $def = ['titulo' => 20, 'supervisor' => 7.5, 'fecha' => 7.5, 'texto' => 10][$b->tipo];
            $al = $cfg['alinear'] ?? ['titulo' => 'centro', 'supervisor' => 'izquierda', 'fecha' => 'derecha', 'texto' => 'izquierda'][$b->tipo];
            $pie = in_array($b->tipo, ['supervisor', 'fecha'], true);
            ?>
            <div class="vp-txt" style="justify-content:<?php echo $alinear[$al]; ?>;text-align:<?php echo $al === 'centro' ? 'center' : ($al === 'derecha' ? 'right' : 'left'); ?>;<?php echo $b->tipo === 'titulo' ? 'font-weight:700;' : ''; ?><?php echo $pie && empty($cfg['color']) ? 'color:#dc2626;' : ''; ?><?php echo $tam($b, $def); ?>">
                <div><?php foreach ($lineas as $i => $ln): ?><div<?php echo ($b->tipo === 'titulo' && !$propio && $i === 1) ? ' style="font-size:1.1em"' : ''; ?>><?php echo s($ln); ?></div><?php endforeach; ?></div>
            </div>
            <?php break;
        case 'logo':
            $logo = ($cfg['cual'] ?? '') === 'empresa' ? $proyecto->logoEmpresa() : $proyecto->contratista_logo;
            $al = $cfg['alinear'] ?? (($cfg['cual'] ?? '') === 'empresa' ? 'derecha' : 'izquierda');
            ?>
            <div class="vp-img" style="justify-content:<?php echo $alinear[$al]; ?>"><?php if ($logo): ?><img src="/build/img/logos/<?php echo s($logo); ?>" alt=""><?php endif; ?></div>
            <?php break;
        case 'plano':
            // El principal vive en la lámina; un bloque con plano_id muestra uno adicional
            $planoId = (int)($cfg['plano_id'] ?? 0);
            $lz = $planoId ? ($planos[$planoId] ?? null) : $lamina;
            $planoImg = $lz ? ($lz->marcas_png ?: $lz->plano) : null;
            $lkW = $lkH = 0.0;
            $enlaces = $lz && $lz->marcas_png ? \Classes\EnlacesLamina::de($lz->marcas_json, $lkW, $lkH) : [];
            $fit = $ajuste($planoImg, $b);
            // El enlace para dibujar se renderiza siempre (el CSS lo oculta en Acomodar, donde manda la capa de diseño)
            if ($puedeEditar && $lz && $lz->plano): ?>
                <div class="vp-plano-esq no-print"><a href="/vplan/ver?proyecto=<?php echo s($proyecto->id); ?>&id=<?php echo s($lamina->id); ?>&modo=dibujar<?php echo $planoId ? '&plano=' . $planoId : ''; ?>" class="vp-plano-editar" data-plano="<?php echo $planoId; ?>" data-lz-modo="dibujar" data-lz-url="/vplan/ver?proyecto=<?php echo s($proyecto->id); ?>&id=<?php echo s($lamina->id); ?>&modo=dibujar<?php echo $planoId ? '&plano=' . $planoId : ''; ?>" title="Dibujar sobre este plano (líneas, formas, textos, materiales)"><i class="fa-solid fa-pen-ruler"></i> Dibujar en el plano</a></div>
            <?php endif;
            if ($fit): ?>
                <?php $mv = ($planoId ? ($marcasPlanos[$planoId] ?? []) : ($marcasDinamicas ?? [])); $mvW = (float)($mv['w'] ?? 0); $mvH = (float)($mv['h'] ?? 0); $mvMarks = $mv['marcas'] ?? []; ?>
                <div class="vp-plano-ajuste" data-plano="<?php echo $planoId; ?>" style="left:<?php echo round((100 - $fit[0]) / 2, 3); ?>%;top:<?php echo round((100 - $fit[1]) / 2, 3); ?>%;width:<?php echo $fit[0]; ?>%;height:<?php echo $fit[1]; ?>%">
                    <?php if ($enlaces): ?><div class="vp-lk-wrap"><?php endif; ?><img src="/uploads/vplan/<?php echo s($planoImg); ?>" alt="Plano"><?php if ($enlaces): echo \Classes\EnlacesLamina::html($enlaces, $lkW, $lkH); ?></div><?php endif; ?>
                    <?php if (($mvMarks || !empty($mv['vivos']) || !empty($mv['etiquetas'])) && $mvW > 0 && $mvH > 0): ?>
                    <div class="vp-marcas-vivas" aria-hidden="true">
                        <?php foreach ($mvMarks as $m):
                            $mw = round(2 * (float)$m['size'] / $mvW * 100, 4);
                            $mh = round(2 * (float)$m['size'] / $mvH * 100, 4);
                            $mfs = round((0.95 * (float)$m['size'] / $mvW) * ((float)$b->w / 100) * ($fit[0] / 100) * 100, 4);
                            $mrot = (float)($m['rotation'] ?? 0);
                            $mop = max(0, min(1, (float)($m['opacity'] ?? 1)));
                            $mfill = \Classes\VplanRestricciones::rgba((string)$m['fill'], (float)($m['fillAlpha'] ?? 1));
                        ?>
                        <div class="vp-mv" style="left:<?php echo round((float)$m['x'] / $mvW * 100, 4); ?>%;top:<?php echo round((float)$m['y'] / $mvH * 100, 4); ?>%;width:<?php echo $mw; ?>%;height:<?php echo $mh; ?>%;transform:translate(-50%,-50%) rotate(<?php echo $mrot; ?>deg);opacity:<?php echo $mop; ?>;">
                            <i style="background:<?php echo s($mfill); ?>;border-color:<?php echo s((string)$m['stroke']); ?>"></i>
                            <b style="font-size:<?php echo $mfs; ?>cqw"><?php echo (int)$m['n']; ?></b>
                        </div>
                        <?php endforeach; ?>
                        <?php echo \Classes\MaterialesMedidas::svg($mv['etiquetas'] ?? [], $mvW, $mvH), \Classes\MarcadoresVivos::svg($mv['vivos'] ?? [], $mvW, $mvH); ?>
                    </div>
                    <?php endif; ?>
                    <?php echo \Classes\VplanTareas::zonas($lz->marcas_json, $mvW, $mvH, $nombresTareas); ?>
                </div>
            <?php elseif ($puedeEditar): ?>
                <button type="button" class="vp-plano-drop no-print" data-plano-drop data-plano="<?php echo $planoId; ?>">
                    <i class="fa-solid fa-file-arrow-up" aria-hidden="true"></i>
                    <b>Arrastra aquí el plano</b>
                    <span>o toca para elegir una imagen, un PDF o un documento de Archivo</span>
                </button>
            <?php else: ?><p class="vp-vacio-blk">Sin imagen de plano.</p><?php endif;
            break;
        case 'simbologia':
            $fit = $ajuste($lamina->simbologia, $b); ?>
            <div class="vp-img" style="align-items:flex-end;justify-content:flex-start"><?php if ($lamina->simbologia): ?><img src="/uploads/vplan/<?php echo s($lamina->simbologia); ?>" alt="Simbología"><?php endif; ?></div>
            <?php break;
        case 'schedule':
            // Con paleta de proyecto, la leyenda estándar usa los colores del proyecto (la imagen de la simbología queda como biblioteca).
            $simbSchedule = $paletaEstadoProyecto ? null : $lamina->imagenSimbologiaSchedule(); ?>
            <?php if ($simbSchedule): ?>
                <div class="vp-img" style="align-items:flex-end;justify-content:flex-end"><img src="/uploads/vplan/<?php echo s($simbSchedule); ?>" alt="Simbología del schedule"></div>
            <?php else: ?>
                <div class="vp-img" style="align-items:flex-end;justify-content:flex-end;font-size:<?php echo $cq(7); ?>">
                <table class="vp-schedule">
                    <thead><tr><th colspan="2">SYMBOLOGY FOR SCHEDULE</th></tr></thead>
                    <tbody>
                        <tr><td class="vp-verde"></td><td>COMPLETE</td></tr>
                        <tr><td class="vp-amarillo"></td><td>IN PROGRESS</td></tr>
                        <tr><td class="vp-rojo"></td><td>ON HOLD</td></tr>
                        <tr><td class="vp-rombo-celda"><span class="vp-rombo vp-rombo-sm"></span></td><td>CONSTRAIN</td></tr>
                    </tbody>
                </table></div>
            <?php endif;
            break;
        case 'tareas':
            $td = $porBloque[$porId] ?? ['grupos' => [], 'subtitulos' => false, 'titulo' => '', 'color' => Vplan::colorTabla(null), 'seq' => 'continuo'];
            $nRec = (int)($td['nRec'] ?? 0);   // cada tabla puede llevar los suyos
            [, $f, $p] = VplanDiseno::ESCALAS[VplanDiseno::escalaTareas($lamina, $b, $td, $nRec)];
            $orden = VplanDiseno::ordenTareas($b->config());
            $ctx = array_column(VplanDiseno::columnasTexto($b->config()), 'titulo', 'id');
            $cols = 0; foreach ($orden as $o) $cols += $o === 'rec' ? 2 * $nRec : 1;
            $rs = $nRec ? 2 : 1;
            $cw = VplanDiseno::columnasTareas(VplanDiseno::anchoRefCm($b), $nRec, $f, $p, $orden);
            $fijas = ['seq' => '# SEQ', 'tarea' => 'TASK', 'inicio' => 'START', 'fin' => 'FINISH', 'pct' => '%', 'restr' => 'CONSTRAINS'];
            $prg = \Classes\ProgramaColumnas::contextoVplan($proyecto);   // campos del programa (responsable, recuperación, libres…)
            $ttlPrg = $prg['titulos'];
            ?>
            <div class="vp-tab" style="font-size:<?php echo $cq($f); ?>;--vp-pad:<?php echo $cq($p); ?>;--vp-max:<?php echo $cq($f); ?>">
            <table class="vp-tabla vp-programa" style="--vp-c:<?php echo s($td['color'][0]); ?>;--vp-t:<?php echo s($td['color'][1]); ?>">
                <colgroup><?php foreach ($cw as $w): ?><col style="width:<?php echo $w; ?>%"><?php endforeach; ?></colgroup>
                <thead>
                    <tr><th colspan="<?php echo $cols; ?>" class="vp-adic-titulo"><?php echo s($td['titulo'] ?: 'SIN ACTIVIDADES'); if ($puedeEditar && !empty($td['filtro'])): ?> <span class="vp-filtro-marca no-print" title="Esta tabla solo muestra: <?php echo s(\Classes\VplanTareas::describir($td['filtro'])); ?>"><i class="fa-solid fa-filter" aria-hidden="true"></i></span><?php endif; ?></th></tr>
                    <tr>
                        <?php foreach ($orden as $o):
                            if ($o === 'rec') { for ($r = 1; $r <= $nRec; $r++): ?><th colspan="2"><?php echo Vplan::etiquetaRecovery($r); ?></th><?php endfor; continue; }
                            $ttl = $fijas[$o] ?? ($ttlPrg[$o] ?? ($ctx[substr($o, 2)] ?? '')); ?>
                            <th rowspan="<?php echo $rs; ?>"<?php echo $o === 'tarea' ? ' class="vp-task"' : ''; ?>><?php echo s($ttl); ?></th>
                        <?php endforeach; ?>
                    </tr>
                    <?php if ($nRec): ?><tr><?php for ($r = 1; $r <= $nRec; $r++): ?><th>START</th><th>FINISH</th><?php endfor; ?></tr><?php endif; ?>
                </thead>
                <tbody>
                <?php foreach ($td['grupos'] as $g): ?>
                    <?php if ($td['subtitulos']): ?><tr class="vp-subtitulo"><td colspan="<?php echo $cols; ?>"><?php echo s(mb_strtoupper($g['partida']->nombre)); ?></td></tr><?php endif; ?>
                    <?php foreach ($g['tareas'] as $t):
                        $a = $t['actividad'];
                        $esSub = ($t['tipo'] ?? 'actividad') === 'subactividad';
                        $pg = (int)$a->progreso;
                        $atributosFila = $esSub
                            ? ' data-subactividad="' . (int)$a->id . '" data-padre="' . (int)($t['padre']->id ?? 0) . '"'
                            : ' data-actividad="' . (int)$a->id . '"';
                    ?>
                    <tr class="<?php echo $esSub ? 'vp-fila-sub' : ''; ?>"<?php echo $atributosFila; ?> data-tarea="<?php echo s($a->nombre); ?>">
                        <?php foreach ($orden as $o):
                            switch ($o):
                                case 'seq': ?><td class="c"><?php echo s($t['seq']); ?></td><?php break;
                                case 'tarea': ?><td data-campo="tarea"<?php echo $esSub ? ' class="vp-subtarea"' : ''; ?>><?php echo marca_subactividad($esSub); ?><?php echo s($a->nombre); ?></td><?php break;
                                case 'inicio': ?><td class="c" data-campo="inicio"><?php
                                    if ($esSub) {
                                        echo $puedeEditar
                                            ? '<input type="date" class="vp-rec vp-fecha-sub" data-subactividad="' . (int)$a->id . '" data-tipo="inicio" data-titulo="Inicio" value="' . s($a->fecha_inicio) . '" title="Misma fecha que el programa de obra">'
                                            : s($fd($a->fecha_inicio));
                                    } else {
                                        echo $puedeEditar
                                            ? '<input type="date" class="vp-rec vp-fecha-act" data-actividad="' . (int)$a->id . '" data-tipo="inicio" data-titulo="Inicio" value="' . s($a->fecha_inicio) . '" title="Misma fecha que el programa de obra">'
                                            : s($fd($a->fecha_inicio));
                                    }
                                ?></td><?php break;
                                case 'fin': ?><td class="c" data-campo="fin"><?php
                                    if ($esSub) {
                                        echo $puedeEditar
                                            ? '<input type="date" class="vp-rec vp-fecha-sub" data-subactividad="' . (int)$a->id . '" data-tipo="fin" data-titulo="Fin" value="' . s($a->fecha_fin) . '" title="Misma fecha que el programa de obra">'
                                            : s($fd($a->fecha_fin));
                                    } else {
                                        echo $puedeEditar
                                            ? '<input type="date" class="vp-rec vp-fecha-act" data-actividad="' . (int)$a->id . '" data-tipo="fin" data-titulo="Fin" value="' . s($a->fecha_fin) . '" title="Misma fecha que el programa de obra">'
                                            : s($fd($a->fecha_fin));
                                    }
                                ?></td><?php break;
                                case 'rec': for ($r = 1; $r <= $nRec; $r++): ?><td class="c<?php echo $r > 1 ? ' vp-rojo-txt' : ''; ?>" data-campo="rec-<?php echo $r; ?>-inicio"><?php echo $editarFila($t, $r, 'inicio'); ?></td><td class="c<?php echo $r > 1 ? ' vp-rojo-txt' : ''; ?>" data-campo="rec-<?php echo $r; ?>-fin"><?php echo $editarFila($t, $r, 'fin'); ?></td><?php endfor; break;
                                case 'pct': ?><td class="c vp-pct-act <?php echo $pg >= 100 ? 'vp-verde' : ($pg > 0 ? 'vp-amarillo' : ''); ?>" data-campo="pct"><?php
                                    if ($esSub) {
                                        echo $puedeEditar
                                            ? '<input type="number" min="0" max="100" step="1" class="vp-rec vp-progreso-sub" data-subactividad="' . (int)$a->id . '" data-titulo="Avance (%)" value="' . $pg . '" title="Mismo avance que el programa de obra">'
                                            : $pg . '%';
                                    } else {
                                        echo $puedeEditar
                                            ? '<input type="number" min="0" max="100" step="1" class="vp-rec vp-progreso-act" data-actividad="' . (int)$a->id . '" data-titulo="Avance (%)" value="' . $pg . '" title="Mismo avance que el programa de obra">'
                                            : $pg . '%';
                                    }
                                ?></td><?php break;
                                case 'restr': ?><td class="c"><?php if ($t['restricciones']): foreach ($t['restricciones'] as $n): ?><span class="vp-rombo"><b><?php echo (int)$n; ?></b></span><?php endforeach; elseif ($t['estado'] === 'completo'): ?>COMPLETE<?php endif; ?></td><?php break;
                                case 'responsable': case 'libre_texto': case 'libre_numero': case 'rec_inicio': case 'rec_fin': case 'libre_fecha': case 'predecesora': case 'sucesora': case 'indicador': case 'lb_inicio': case 'lb_fin': case 'variacion': case 'critica': case 'holgura':
                                    $vp = \Classes\ProgramaColumnas::valorVplan($o, $a, $prg);
                                    $tipoIn = ['responsable' => 'text', 'libre_texto' => 'text', 'libre_numero' => 'number', 'rec_inicio' => 'date', 'rec_fin' => 'date', 'libre_fecha' => 'date'][$o] ?? '';
                                    if (isset(\Classes\VplanTareas::COLUMNAS[$o])): ?><td class="c<?php echo !empty($vp['mal']) ? ' vp-mal' : ''; ?>"><?php echo s($vp['texto']); ?></td><?php
                                    elseif ($o === 'indicador'): ?><td class="c"><?php if ($vp['color']): ?><span class="vp-ind" style="background:<?php echo s($vp['color']); ?>" title="<?php echo s($vp['texto']); ?>"></span><?php endif; ?></td><?php
                                    elseif ($puedeEditar && $tipoIn): ?><td<?php echo $tipoIn === 'text' ? '' : ' class="c"'; ?>><input type="<?php echo $tipoIn; ?>" class="vp-rec vp-prg-campo" <?php echo $esSub ? 'data-subactividad="' . (int)$a->id . '"' : 'data-actividad="' . (int)$a->id . '"'; ?> data-campo="<?php echo s($o); ?>" data-titulo="<?php echo s($ttlPrg[$o] ?? $o); ?>" value="<?php echo s($vp['raw']); ?>"<?php echo $tipoIn === 'number' ? ' step="any"' : ($tipoIn === 'text' ? ' maxlength="255"' : ''); ?>></td><?php
                                    else: ?><td<?php echo $tipoIn === 'text' || $tipoIn === '' && $o !== 'indicador' ? '' : ' class="c"'; ?>><?php echo s($vp['texto']); ?></td><?php endif;
                                    break;
                                default: $cid = substr($o, 2); $tx = $t['textos'][$cid] ?? ''; ?><td><?php echo $puedeEditar && !$esSub ? '<input type="text" maxlength="500" class="vp-rec vp-col-texto" data-actividad="' . (int)$a->id . '" data-col="' . s($cid) . '" data-titulo="' . s($ctx[$cid] ?? 'Texto') . '" value="' . s($tx) . '">' : s($tx); ?></td><?php
                            endswitch;
                        endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <?php if (!$td['grupos']): ?><tr><td colspan="<?php echo $cols; ?>" class="text-muted"><?php echo $td['filtro'] ?? [] ? 'Ninguna tarea cumple el filtro de esta tabla.' : 'Sin actividades. En modo diseño, elige las partidas de este bloque.'; ?></td></tr><?php endif; ?>
                </tbody>
            </table></div>
            <?php break;
        case 'tabla':
            $bloque = $tablasPorId[(int)$cfg['tabla_id']];
            [$f, $p] = VplanDiseno::medidasTabla($lamina, $b, $bloque);
            $anchoTablaCm = VplanDiseno::anchoRefCm($b);   // el reparto de columnas lo comparten la vista, el PDF y el estimador
            ?>
            <div class="vp-tab" style="font-size:<?php echo $cq($f); ?>;--vp-pad:<?php echo $cq($p); ?>;--vp-max:<?php echo $cq($f); ?>">
                <?php include __DIR__ . '/_tabla-adicional.php'; ?>
            </div>
            <?php break;
        case 'imagen':
            $arch = (string)($cfg['archivo'] ?? '');
            $al = $cfg['alinear'] ?? 'centro'; ?>
            <div class="vp-img" style="justify-content:<?php echo $alinear[$al] ?? 'center'; ?>"><?php if ($arch !== ''): ?><img src="/uploads/vplan/<?php echo s($arch); ?>" alt="<?php echo s($cfg['nombre'] ?? 'Símbolo'); ?>"><?php else: ?><p class="vp-vacio-blk">Sin imagen</p><?php endif; ?></div>
            <?php break;
        case 'cajetin':
            $cj = Vplan::cajetinDeBloque($b, $lamina, $proyecto); ?>
            <div class="vp-tab" style="font-size:<?php echo $cq(!empty($cfg['tamano']) ? (float)$cfg['tamano'] : 7); ?>">
            <table class="vp-tabla vp-cajetin">
                <?php if ($cj['banda']): ?>
                <thead><tr><?php foreach ($cj['filas'] as $f): ?><th><?php echo s($f[0]); ?></th><?php endforeach; ?></tr></thead>
                <tbody><tr><?php foreach ($cj['filas'] as $f): ?><td class="c"><?php echo s($f[1]); ?></td><?php endforeach; ?></tr></tbody>
                <?php else: ?>
                <tbody><?php foreach ($cj['filas'] as $f): ?><tr><th style="width:38%"><?php echo s($f[0]); ?></th><td><?php echo s($f[1]); ?></td></tr><?php endforeach; ?></tbody>
                <?php endif; ?>
            </table></div>
            <?php break;
        case 'estampa':
            $est = \Model\Estampa::disponible() ? \Model\Estampa::find((int)($cfg['estampa_id'] ?? 0)) : null;
            if ($est && (int)$est->proyecto_id === (int)$proyecto->id) echo \Classes\Estampas::renderGuardada($est, $proyecto, $lamina, Vplan::opcionesEstampa($cfg), 'cq');
            else echo '<p class="vp-vacio-blk">Estampa no disponible</p>';
            break;
        case 'qr':
            if (!\Classes\VplanQr::disponible()) { echo '<p class="vp-vacio-blk">Código QR no disponible en este servidor</p>'; break; }
            $qrTxt = \Classes\VplanQr::texto($b, $lamina);
            $qrM = \Classes\VplanQr::medidas((float)$b->w * $lamina->ancho_mm / 100, (float)$b->h * $lamina->alto_mm / 100, $qrTxt);
            $qrU = fn(float $mm) => round($mm / $lamina->ancho_mm * 100, 4) . 'cqw'; ?>
            <div class="vp-qr"><span style="width:<?php echo $qrU($qrM['lado']); ?>;height:<?php echo $qrU($qrM['lado']); ?>"><?php echo \Classes\VplanQr::svg(\Classes\VplanQr::url($lamina)); ?></span><?php if ($qrTxt !== ''): ?><small style="font-size:<?php echo $qrU($qrM['letra']); ?>"><?php echo s($qrTxt); ?></small><?php endif; ?></div>
            <?php break;
    endswitch; ?>
    </div>
<?php endforeach; ?>
</div>
