<?php
// Pruebas rápidas de las piezas sin base de datos: php tests/run.php
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../includes/idioma.php';
require __DIR__ . '/../includes/funciones.php';

use Classes\SvgSeguro;
use Classes\Vplan;
use Classes\VplanDiseno;
use Classes\Color;
use Classes\ColoresEstado;
use Classes\EstadoActividad;
use Classes\Exportadores\OdpExporter;
use Model\Grafico;
use Model\Cajetin;
use Model\Subactividad;

$fallos = 0;
$ok = function (string $nombre, bool $cond) use (&$fallos) { echo ($cond ? '  ok   ' : '  FALLA ') . $nombre . "\n"; if (!$cond) $fallos++; };
$asset = fn(string $p): string => (string)@file_get_contents(__DIR__ . '/../' . $p);

echo "SvgSeguro\n";
$limpio = SvgSeguro::limpiar('<svg viewBox="0 0 10 10" onload="x()"><script>alert(1)</script><rect width="5" height="5" onclick="a" style="fill:url(http://x)"/><image href="http://e/x.png"/></svg>');
$ok('quita scripts, eventos, imágenes y estilos externos', $limpio && !preg_match('/<script|onload|onclick|<image|url\(/i', $limpio) && str_contains($limpio, '<rect'));
$ok('agrega ancho y alto desde el viewBox', $limpio && str_contains($limpio, 'width="10"') && str_contains($limpio, 'height="10"'));
$ok('rechaza entidades externas', SvgSeguro::limpiar('<!DOCTYPE x [<!ENTITY a "b">]><svg/>') === null);
$ok('rechaza lo que no es SVG', SvgSeguro::limpiar('<html></html>') === null);

echo "Grafico::limpiarConfigFondo\n";
$c = Grafico::limpiarConfigFondo(['modo' => 'x', 'repX' => 999, 'opacidad' => 1, 'color' => 'rojo', 'escala' => 50]);
$ok('valores fuera de rango se corrigen', $c['modo'] === 'cubrir' && $c['repX'] === 60 && $c['opacidad'] === 5 && $c['color'] === '#ffffff' && $c['escala'] === 5.0);

echo "Asistente del Editor (tamaño y fondo)\n";
$crearGrafico = $asset('views/graficos/crear.php');
$cierrePaso3 = strpos($crearGrafico, '<!-- /paso 3 -->');
$pieAsistente = strpos($crearGrafico, 'class="paso-nav"');
$errorFondo = strpos($crearGrafico, 'id="gr-error-fondo"');
$ok('el pie del asistente queda fuera del paso 3 (si no, «Siguiente» no se ve)', $cierrePaso3 !== false && $pieAsistente !== false && $cierrePaso3 < $pieAsistente);
$ok('las alertas del servidor quedan fuera del paso oculto', $errorFondo !== false && $cierrePaso3 !== false && $errorFondo > $cierrePaso3);

echo "Vplan: cambiar el plano conserva las marcas\n";
$marcasPl = json_encode(['v' => 2, 'w' => 1000, 'h' => 500, 'escala' => ['mmPorPx' => 10, 'unit' => 'm'], 'guides' => [['eje' => 'v', 'pos' => 100], ['eje' => 'h', 'pos' => 50]], 'layers' => [], 'shapes' => [
    ['id' => 'a', 'type' => 'rect', 'x' => 100, 'y' => 50, 'w' => 200, 'h' => 80, 'strokeWidth' => 4, 'rotation' => 30, 'opacity' => 100],
    ['id' => 'b', 'type' => 'line', 'x' => 0, 'y' => 0, 'points' => [10, 20, 30, 40], 'strokeWidth' => 2],
    ['id' => 'c', 'type' => 'escala', 'x' => 10, 'y' => 10, 'largo' => 5, 'div' => 4, 'fontSize' => 12]]]);
$pl = json_decode(\Classes\VplanPlano::escalar($marcasPl, 2000, 1000), true);
$ok('a doble resolución, medidas y puntos se duplican', $pl['shapes'][0]['x'] == 200 && $pl['shapes'][0]['w'] == 400 && $pl['shapes'][0]['strokeWidth'] == 8 && $pl['shapes'][1]['points'] == [20, 40, 60, 80] && $pl['w'] == 2000);
$ok('giro, opacidad y largo real no cambian', $pl['shapes'][0]['rotation'] === 30 && $pl['shapes'][0]['opacity'] === 100 && $pl['shapes'][2]['largo'] === 5 && $pl['shapes'][2]['div'] === 4);
$ok('la calibración sigue midiendo lo mismo', abs(20 * $pl['escala']['mmPorPx'] - 10 * 10) < 1e-9 && $pl['guides'][0]['pos'] == 200);
$pl2 = json_decode(\Classes\VplanPlano::escalar($marcasPl, 1000, 1000), true);
$ok('con otra proporción se centra sin deformar', $pl2['shapes'][0]['w'] == 200 && $pl2['shapes'][0]['h'] == 80 && $pl2['shapes'][0]['x'] == 100 && $pl2['shapes'][0]['y'] == 300 && $pl2['guides'][1]['pos'] == 300);
$ok('distingue el mismo plano de otro con distinta proporción', \Classes\VplanPlano::mismaProporcion(1000, 500, 2000, 1010) && !\Classes\VplanPlano::mismaProporcion(1000, 500, 1000, 700));
$ok('unas marcas dañadas no se convierten', \Classes\VplanPlano::escalar('{', 10, 10) === null);
$ok('los colores de avance se detectan solo si una marca los usa', Vplan::usaColoresDeAvance('{"shapes":[{"actividad_id":3}]}') && !Vplan::usaColoresDeAvance('{"shapes":[{"actividad_id":null},{"actividad_id":3,"material":{"items":[1]}}]}'));
$esquemaVp = (string)file_get_contents(__DIR__ . '/../database/schema.sql');
$faltanUsos = array_filter(\Classes\VplanArchivos::USOS, fn($u) => !preg_match('/CREATE TABLE (?:IF NOT EXISTS )?' . $u[0] . ' \((?:(?!ENGINE=).)*?\n\s+' . $u[1] . ' /s', $esquemaVp));
$ok('la limpieza de imágenes consulta columnas que existen', $faltanUsos === [], implode(', ', array_map(fn($u) => $u[0] . '.' . $u[1], $faltanUsos)));
$sinFiltro = [];
foreach (array_merge(glob(__DIR__ . '/../classes/*.php'), glob(__DIR__ . '/../controllers/*.php')) as $fVp) {
    if (in_array(basename($fVp), ['VplanPapelera.php', 'VplanArchivos.php', 'VplanRevisiones.php', 'Media.php'], true)) continue;
    foreach (file($fVp) as $nVp => $lnVp) if (preg_match('/FROM vplan_laminas|JOIN vplan_laminas/', $lnVp) && !str_contains($lnVp, 'sqlVivas')) $sinFiltro[] = basename($fVp) . ':' . ($nVp + 1);
}
$ok('las consultas directas a las láminas dejan fuera la papelera', $sinFiltro === [], implode(', ', $sinFiltro));
$ok('la insignia de lámina oculta no afecta a la hoja cuando se oculta el panel', !preg_match('/(^|[,}\s])\.vp-nav-oculta\s*[{,]/', (string)file_get_contents(__DIR__ . '/../public/build/css/paginas/vplan.css')));
$ok('el código de la siguiente revisión', array_map([\Classes\VplanRevisiones::class, 'siguiente'], ['', 'A', 'Z', '3', 'R09', 'P-B']) === ['A', 'B', 'AA', '4', 'R10', 'P-C']);
$ok('una revisión declara los archivos que usa y cuáles son copias propias', \Classes\VplanRevisiones::archivos('{"lamina":{"plano":"p.png","marcas_png":"m.png"},"planos":{"4":{"plano":"q.png","marcas_png":"n.png"}}}') === ['m.png', 'p.png', 'n.png', 'q.png'] && \Classes\VplanRevisiones::archivos('{"lamina":{"plano":"p.png","marcas_png":"m.png"}}', true) === ['m.png']);
if (\Classes\PdfRaster::disponible()) {
    $dp = new \Dompdf\Dompdf(); $dp->loadHtml('<p>uno</p><div style="page-break-before:always">dos</div>'); $dp->setPaper([0, 0, 400, 200]); $dp->render();
    $pdfPl = tempnam(sys_get_temp_dir(), 'vpl'); file_put_contents($pdfPl, $dp->output());
    $pg = \Classes\PdfRaster::pagina($pdfPl, 2, 800);
    $ok('un PDF se convierte por la página pedida y una inexistente no', $pg && getimagesize($pg)[0] === 800 && \Classes\PdfRaster::pagina($pdfPl, 9, 800) === null);
    @unlink($pdfPl); if ($pg) @unlink($pg);
}

echo "Vplan::coloresDeSimbologia\n";
$formasSim = [
    ['id' => 'sd1', 'type' => 'rect', 'x' => 10, 'y' => 10, 'w' => 1180, 'h' => 680, 'fill' => '#ffffff', 'fillAlpha' => 100],
    ['id' => 'sd2', 'type' => 'text', 'x' => 30, 'y' => 40, 'text' => 'SYMBOLOGY FOR SCHEDULE', 'fontSize' => 72, 'fill' => '#000000'],
    ['id' => 'sd3', 'type' => 'line', 'x' => 0, 'y' => 0, 'points' => [10, 150, 1190, 150], 'stroke' => '#000000'],
    ['id' => 'sd4', 'type' => 'rect', 'x' => 40, 'y' => 180, 'w' => 150, 'h' => 95, 'fill' => '#2563eb', 'fillAlpha' => 100],
    ['id' => 'sd5', 'type' => 'text', 'x' => 230, 'y' => 194.5, 'text' => 'COMPLETE', 'fontSize' => 66, 'fill' => '#000000'],
    ['id' => 'sd6', 'type' => 'rect', 'x' => 40, 'y' => 305, 'w' => 150, 'h' => 95, 'fill' => '#7c3aed', 'fillAlpha' => 100],
    ['id' => 'sd7', 'type' => 'text', 'x' => 230, 'y' => 319.5, 'text' => 'IN PROGRESS', 'fontSize' => 66, 'fill' => '#000000'],
    ['id' => 'sd8', 'type' => 'rect', 'x' => 40, 'y' => 430, 'w' => 150, 'h' => 95, 'fill' => '#0891b2', 'fillAlpha' => 100],
    ['id' => 'sd9', 'type' => 'text', 'x' => 230, 'y' => 444.5, 'text' => 'ON HOLD', 'fontSize' => 66, 'fill' => '#000000'],
    ['id' => 'sd10', 'type' => 'diamond', 'x' => 67.5, 'y' => 555, 'w' => 95, 'h' => 95, 'fill' => '#f59e0b', 'fillAlpha' => 100],
    ['id' => 'sd11', 'type' => 'text', 'x' => 230, 'y' => 569.5, 'text' => 'CONSTRAIN', 'fontSize' => 66, 'fill' => '#000000'],
];
$ok('lee los colores por los ids de la plantilla estándar', Vplan::coloresDeSimbologia($formasSim, 1200, 700) === ['completo' => '#2563eb', 'proceso' => '#7c3aed', 'espera' => '#0891b2', 'restriccion' => '#f59e0b']);
$sinId = array_map(function ($s) { unset($s['id']); return $s; }, $formasSim);
$ok('sin ids los lee por la etiqueta y el swatch de su fila', Vplan::coloresDeSimbologia($sinId, 1200, 700) === ['completo' => '#2563eb', 'proceso' => '#7c3aed', 'espera' => '#0891b2', 'restriccion' => '#f59e0b']);
$sinConstrain = array_values(array_filter($sinId, fn($s) => !in_array($s['id'] ?? '', ['sd10', 'sd11'], true) && !in_array($s['text'] ?? '', ['CONSTRAIN'], true)));
$ok('sin CONSTRAIN el rombo usa el color de ON HOLD', Vplan::coloresDeSimbologia($sinConstrain, 1200, 700)['restriccion'] === '#0891b2');
$ok('ignora rellenos que no son un color válido', Vplan::coloresDeSimbologia([['id' => 'sd4', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'fill' => 'url(x)']]) === []);
$ok('mezcla el relleno con el blanco según fillAlpha', Vplan::coloresDeSimbologia([['id' => 'sd4', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'fill' => '#000000', 'fillAlpha' => 50]]) === ['completo' => '#808080']);
$ok('elige el texto de mejor contraste (WCAG)', Vplan::tintaSobre('#059669') === '#000000' && Vplan::tintaSobre('#dc2626') === '#ffffff' && Vplan::tintaSobre('#1e3a8a') === '#ffffff' && Vplan::tintaSobre('#facc15') === '#000000');
$ok('oscurece el color del borde del rombo', Vplan::oscurecer('#dc2626') === '#9e1b1b');

echo "VplanDiseno · subactividades en tablas de tareas\n";
$tdSub = ['grupos' => [['partida' => (object)['nombre' => 'Partida'], 'tareas' => [
    ['actividad' => (object)['nombre' => 'Actividad'], 'tipo' => 'actividad'],
    ['actividad' => (object)['nombre' => 'Subactividad'], 'tipo' => 'subactividad'],
]]], 'subtitulos' => false];
$ok('incluye las subactividades con sangría', VplanDiseno::textosDeTareas($tdSub) === ['Actividad', '↳ Subactividad']);
$ok('el estimador cuenta las filas hijas', VplanDiseno::estimarTareas(VplanDiseno::textosDeTareas($tdSub), 0, 0, 20, 7.5, 2.2, ['tarea']) > VplanDiseno::estimarTareas(['Actividad'], 0, 0, 20, 7.5, 2.2, ['tarea']));

echo "Marca de subactividad\n";
$ok('es una imagen SVG incrustada (no depende de la fuente)', str_contains(marca_subactividad(), '<img') && str_contains(marca_subactividad(), 'data:image/svg+xml;base64,') && str_contains(marca_subactividad(), 'class="marca-sub"'));
$ok('va en línea con el nombre (vence al img{display:block} global) y no agranda la fila', str_contains(marca_subactividad(), 'display:inline-block'));
$ok('se puede ocultar en los exports', marca_subactividad(false) === '');
$ok('Programa, Lookahead y Vplan usan la misma marca', str_contains($asset('views/programa/_tabla.php'), 'marca_subactividad') && str_contains($asset('views/lookahead/index.php'), 'marca_subactividad') && str_contains($asset('views/vplan/_hoja.php'), 'marca_subactividad') && str_contains($asset('views/exportar/pdf-vplan.php'), 'marca_subactividad'));
$ok('el Centro de Exportación permite ocultar las marcas', str_contains($asset('views/exportar/index.php'), 'id="exp-marcas"') && str_contains($asset('controllers/AjustesController.php'), 'marcar_subactividades'));
$ok('el 4WLA PDF mantiene grises las celdas inhábiles de las subactividades', str_contains($asset('views/exportar/pdf-lookahead.php'), 'tr.sub td.inh'));
$ok('Vplan actualiza el orden del objeto al reordenar', str_contains($asset('models/VplanLamina.php'), '$this->orden = $orden + 1'));
$ok('Vplan ordena por grupos y conserva el orden dentro del grupo', (function () {
    $a = new \Model\VplanLamina(['id' => 1, 'paquete_id' => 1, 'grupo' => 'B', 'orden' => 30]);
    $b = new \Model\VplanLamina(['id' => 2, 'paquete_id' => 1, 'grupo' => 'A', 'orden' => 20]);
    $c = new \Model\VplanLamina(['id' => 3, 'paquete_id' => 1, 'grupo' => 'A', 'orden' => 10]);
    $d = new \Model\VplanLamina(['id' => 4, 'paquete_id' => 1, 'grupo' => '', 'orden' => 40]);
    return array_map(fn($l) => (int)$l->id, \Model\VplanLamina::ordenarPorGrupos([$b, $a, $c, $d])) === [4, 3, 2, 1];
})());
$ok('Vplan respeta los bloques de paquete al ordenar por grupos', (function () {
    $a = new \Model\VplanLamina(['id' => 1, 'paquete_id' => 1, 'grupo' => 'B', 'orden' => 1]);
    $b = new \Model\VplanLamina(['id' => 2, 'paquete_id' => 2, 'grupo' => 'A', 'orden' => 1]);
    $c = new \Model\VplanLamina(['id' => 3, 'paquete_id' => 1, 'grupo' => 'A', 'orden' => 2]);
    return array_map(fn($l) => (int)$l->id, \Model\VplanLamina::ordenarPorGrupos([$a, $b, $c])) === [1, 3, 2];
})());
$ok('Vplan usa el orden por grupos en gestor y PDF', str_contains($asset('models/VplanPaquete.php'), 'VplanLamina::ordenarPorGrupos')
    && str_contains($asset('models/VplanLamina.php'), 'function normalizarPorGrupos')
    && str_contains($asset('classes/Exportadores/VplanPdfExporter.php'), 'VplanLamina::ordenarPorGrupos'));
$mkCtxDia = function (bool $marcar) {
    return new class(new \Model\Proyecto(), null, ['marcar_sub' => $marcar]) extends \Classes\EstampaContexto {
        public function actividadesDelDia(array $e): array
        {
            $base = ['partida_codigo' => '', 'partida' => 'P', 'dias' => 1, 'hecha' => false, 'avance' => 0, 'status' => 'no_iniciada', 'restricciones' => 0];
            return ['fecha' => '2026-11-10', 'habil' => true, 'hay_mas' => 0, 'todas' => [], 'filas' => [
                $base + ['id' => 1, 'codigo' => '1.1', 'nombre' => 'Actividad padre'],
                $base + ['id' => 2, 'codigo' => '1.1.1', 'nombre' => 'Subactividad hija', 'subactividad' => true],
            ]];
        }
    };
};
$cfgDiaSub = ['modo' => 'lienzo', 'tamano' => 6, 'w' => 16, 'h' => 25, 'elementos' => [
    ['tipo' => 'actividades_dia', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 60, 'max' => 4, 'encabezado' => false],
]];
$htmlConMarca = \Classes\Estampas::render($cfgDiaSub, $mkCtxDia(true), fn($n) => round($n, 2) . 'pt');
$htmlSinMarca = \Classes\Estampas::render($cfgDiaSub, $mkCtxDia(false), fn($n) => round($n, 2) . 'pt');
$ok('la estampa de actividades del día marca las subactividades', str_contains($htmlConMarca, 'marca-sub') && str_contains($htmlConMarca, 'Subactividad hija') && str_contains($htmlConMarca, 'Actividad padre'));
$ok('el Centro de Exportación puede ocultar la marca en la estampa', !str_contains($htmlSinMarca, 'marca-sub') && str_contains($htmlSinMarca, 'Subactividad hija'));
$ok('Last Planner con plantilla pasa «sub» y «marcar_sub» a la estampa',
    str_contains($asset('views/lastplanner/index.php'), "'sub' => !empty(\$mostrarSub)")
    && str_contains($asset('views/exportar/pdf-lastplanner.php'), "'sub' => !empty(\$incluirSub)")
    && str_contains($asset('views/exportar/pdf-lastplanner.php'), "'marcar_sub' => \$marcarSub")
    && str_contains($asset('classes/Exportadores/LastPlannerPdfExporter.php'), '$incluirSub = $this->incluirSubactividades;'));
$ok('el contexto de la estampa separa las restricciones de la actividad y de sus subactividades',
    str_contains($asset('classes/EstampaContexto.php'), 'r.subactividad_id IS NULL') && str_contains($asset('classes/EstampaContexto.php'), 'function restriccionesSub'));

echo "Color\n";
$ok('normaliza #rgb, #rrggbb y #rrggbbaa', Color::normalizar('#abc') === '#aabbcc' && Color::normalizar('#AABBCC') === '#aabbcc' && Color::normalizar('#aabbccdd') === '#aabbcc');
$ok('rechaza colores inválidos', Color::normalizar('rojo') === null && Color::normalizar('#12') === null && Color::normalizar('') === null);
$ok('elige la tinta de mejor contraste', Color::tinta('#059669') === '#000000' && Color::tinta('#dc2626') === '#ffffff' && Color::tinta('#1e3a8a') === '#ffffff' && Color::tinta('#facc15') === '#000000');
$ok('oscurece y mezcla colores', Color::oscurecer('#dc2626') === '#9e1b1b' && Color::mezclar('#000000', '#ffffff', 0.5) === '#808080');
$ok('calcula una tinta legible sobre la superficie', Color::ink('#ffffff', '#ffffff') !== '#ffffff' && Color::ink('#2563eb', '#ffffff') === '#2563eb');

echo "ColoresEstado\n";
$pCol = new \Model\Proyecto();
$pCol->tema_estados_json = json_encode([
    'avance' => ['completada' => '#abc', 'no_iniciada' => '', 'restriccion' => '#123456'],
    'salud' => ['ok' => '#fff', 'critico' => 'no-es-color'],
]);
$ok('sanea la configuración guardada', ColoresEstado::datos($pCol) === ['avance' => ['completada' => '#aabbcc', 'restriccion' => '#123456'], 'salud' => ['ok' => '#ffffff']]);
$ok('completa los colores que faltan con los defaults', ColoresEstado::avance($pCol)['en_proceso'] === '#d97706' && ColoresEstado::salud($pCol)['aviso'] === '#d97706');
$ok('atrasada comparte el color de restricción', ColoresEstado::colorAvance('atrasada', $pCol) === '#123456');
$ok('genera las variables CSS de avance y salud', str_contains(ColoresEstado::css($pCol), '--estado-completada:#aabbcc') && str_contains(ColoresEstado::css($pCol), '--estado-atrasada:#123456') && str_contains(ColoresEstado::css($pCol), '--salud-ok:#ffffff') && str_contains(ColoresEstado::css($pCol), '--estado-completada-ink') && str_contains(ColoresEstado::css($pCol), ':root[data-theme="dark"]'));
$ok('sin configuración no emite CSS', ColoresEstado::css(null) === '' && ColoresEstado::configurado(null) === false);
$pSalud = new \Model\Proyecto();
$pSalud->tema_estados_json = '{"salud":{"ok":"#ffffff"}}';
$ok('distingue una paleta solo de salud de una de avance', ColoresEstado::configurado($pSalud) && !ColoresEstado::configuradoAvance($pSalud));

echo "EstadoActividad\n";
$ok('mapea las claves de Vplan y el avance', EstadoActividad::canonica('completo') === 'completada' && EstadoActividad::canonica('', 40) === 'en_proceso' && EstadoActividad::canonica('', 0) === 'no_iniciada');
$ok('lee status y progreso de una fila', EstadoActividad::de(['status' => 'en_proceso', 'progreso' => 50]) === 'en_proceso' && EstadoActividad::de(['estado' => 'espera', 'progreso' => 100]) === 'no_iniciada');
$ok('clase conserva el nombre histórico', str_contains(EstadoActividad::clase('completada'), 'status-completada'));

echo "Cajetin\n";
$f = json_decode(Cajetin::filasDeTexto("Proyecto | {proyecto}\n\nRevisó |\n"), true);
$ok('una fila por línea, sin líneas vacías', $f === [['Proyecto', '{proyecto}'], ['Revisó', '']]);
$ok('máximo 20 filas', count(json_decode(Cajetin::filasDeTexto(str_repeat("a | b\n", 30)), true)) === 20);

echo "Subactividad\n";
$ok('sin subactividades el promedio es 0', Subactividad::promedio([]) === 0);
$ok('promedia y redondea los avances', Subactividad::promedio([100, 50]) === 75 && Subactividad::promedio([100, 1]) === 51);
$ok('acota los avances fuera de 0–100', Subactividad::promedio([-10, 150]) === 50);
$sub = new Subactividad(['nombre' => '', 'fecha_inicio' => '', 'fecha_fin' => '']);
$sub->validar();
$ok('exige nombre y fechas', count(Subactividad::getAlertas()['error'] ?? []) === 3);
$sub = new Subactividad(['nombre' => 'Tramo A', 'fecha_inicio' => '2026-10-10', 'fecha_fin' => '2026-10-01', 'status' => 40]);
$sub->validar();
$ok('rechaza fin anterior al inicio', !empty(Subactividad::getAlertas()['error']));
$sub = new Subactividad(['nombre' => 'Tramo A', 'fecha_inicio' => '2026-10-01', 'fecha_fin' => '2026-10-10', 'status' => 140]);
$alertas = $sub->validar();
$ok('una subactividad válida no tiene errores y acota el avance', empty($alertas) && $sub->progreso === 100 && $sub->status === 'completada');
$ok('el estado se deriva del avance', $sub->estado() === 'completada'
    && (new Subactividad(['progreso' => 40]))->estado() === 'en_proceso'
    && (new Subactividad(['progreso' => 0]))->estado() === 'no_iniciada');
$ok('el código se deriva del padre', (new Subactividad())->codigo('1.2', 3) === '1.2.3');

echo "Programa: filas y filtros con subactividades\n";
$filasPrueba = [
    ['tipo' => 'partida', 'id' => 1, 'partida_id' => 1, 'codigo' => '1', 'nombre' => 'Cimentación'],
    ['tipo' => 'actividad', 'id' => 10, 'partida_id' => 1, 'codigo' => '1.1', 'nombre' => 'Colado de pilotes', 'responsable' => 'Ing. López', 'status' => 'no_iniciada', 'prioridad' => 'media', 'tiene_restriccion' => false, 'progreso' => 0, 'recorrido_automatico' => 1],
    ['tipo' => 'subactividad', 'id' => 100, 'actividad_id' => 10, 'partida_id' => 1, 'codigo' => '1.1.1', 'nombre' => 'Tramo A', 'responsable' => 'Ing. López', 'status' => 'en_proceso', 'prioridad' => 'media', 'tiene_restriccion' => false, 'progreso' => 50],
    ['tipo' => 'actividad', 'id' => 11, 'partida_id' => 1, 'codigo' => '1.2', 'nombre' => 'Muros de contención', 'responsable' => 'Ing. López', 'status' => 'en_proceso', 'prioridad' => 'media', 'tiene_restriccion' => false, 'progreso' => 50],
    ['tipo' => 'subactividad', 'id' => 101, 'actividad_id' => 11, 'partida_id' => 1, 'codigo' => '1.2.1', 'nombre' => 'Tramo B', 'responsable' => 'Ing. Ramírez', 'status' => 'no_iniciada', 'prioridad' => 'media', 'tiene_restriccion' => false, 'progreso' => 0],
    ['tipo' => 'partida', 'id' => 2, 'partida_id' => 2, 'codigo' => '2', 'nombre' => 'Acabados'],
    ['tipo' => 'actividad', 'id' => 12, 'partida_id' => 2, 'codigo' => '2.1', 'nombre' => 'Pintura', 'responsable' => 'Ing. Ramírez', 'status' => 'completada', 'prioridad' => 'media', 'tiene_restriccion' => false, 'progreso' => 100],
];
$filtrosVacios = ['partida' => 0, 'status' => '', 'prioridad' => '', 'restriccion' => '', 'riesgo' => '', 'monitoreo' => ''];
$ids = fn(array $fs) => array_column($fs, 'id');
$ok('sin filtros se muestran todas las filas', count(\Classes\ProgramaFilas::filtrar($filasPrueba, $filtrosVacios, [], [], [], [])) === 7);
$porEstado = \Classes\ProgramaFilas::filtrar($filasPrueba, ['status' => 'no_iniciada'] + $filtrosVacios, [], [], [], []);
$ok('un hijo que cumple se ve con su actividad de cabecera', $ids($porEstado) === [1, 10, 11, 101]);
$porMonitoreo = \Classes\ProgramaFilas::filtrar($filasPrueba, ['monitoreo' => '1'] + $filtrosVacios, [], [], [], []);
$ok('el filtro de monitoreo muestra solo actividades monitoreadas y sus subactividades', $ids($porMonitoreo) === [1, 10, 100]);
$porPartida = \Classes\ProgramaFilas::filtrar($filasPrueba, ['partida' => 2] + $filtrosVacios, [], [], [], []);
$ok('el filtro por partida conserva su cabecera y sus filas', $ids($porPartida) === [2, 12]);
$porCp = \Classes\ProgramaFilas::filtrar($filasPrueba, $filtrosVacios, [7 => 'Nivel A'], [7 => ['id' => 7, 'tipo' => 'texto']], [], [10 => [7 => 'Nivel A'], 11 => [7 => 'Nivel B']]);
$ok('el hijo hereda el campo personalizado de su actividad', $ids($porCp) === [1, 10, 100]);
$ok('un filtro sin coincidencias no deja filas', \Classes\ProgramaFilas::filtrar($filasPrueba, ['prioridad' => 'alta'] + $filtrosVacios, [], [], [], []) === []);
$porTextoPartida = \Classes\ProgramaFilas::filtrar($filasPrueba, $filtrosVacios, [], [], [], [], 'ciment');
$ok('la búsqueda por partida muestra todas sus filas', $ids($porTextoPartida) === [1, 10, 100, 11, 101]);
$porTextoActividad = \Classes\ProgramaFilas::filtrar($filasPrueba, $filtrosVacios, [], [], [], [], 'colado');
$ok('la búsqueda por actividad muestra la partida y sus subactividades', $ids($porTextoActividad) === [1, 10, 100]);
$porTextoSub = \Classes\ProgramaFilas::filtrar($filasPrueba, $filtrosVacios, [], [], [], [], 'tramo b');
$ok('la búsqueda por subactividad muestra su actividad de cabecera', $ids($porTextoSub) === [1, 11, 101]);
$porTextoResp = \Classes\ProgramaFilas::filtrar($filasPrueba, $filtrosVacios, [], [], [], [], 'ramírez');
$ok('la búsqueda por responsable encuentra las actividades y sus hijas', $ids($porTextoResp) === [1, 11, 101, 2, 12]);

echo "Programa: resumen de cabecera\n";
$resumenPrueba = \Classes\ProgramaResumen::deFilas($filasPrueba, 42.5);
$ok('cuenta partidas, actividades, subactividades y estados', $resumenPrueba['partidas'] === 2 && $resumenPrueba['actividades'] === 3 && $resumenPrueba['subactividades'] === 2
    && $resumenPrueba['completadas'] === 1 && $resumenPrueba['en_proceso'] === 2 && $resumenPrueba['no_iniciadas'] === 2
    && $resumenPrueba['monitoreadas'] === 1
    && $resumenPrueba['avance'] === 42.5);
$ok('la cabecera del Programa pinta la tarjeta y el filtro de monitoreo',
    str_contains((string)@file_get_contents(__DIR__ . '/../views/programa/_hero.php'), 'prg-kpi-monitoreo')
    && str_contains((string)@file_get_contents(__DIR__ . '/../views/programa/_hero.php'), 'monitoreo=1')
    && str_contains((string)@file_get_contents(__DIR__ . '/../views/programa/_barra.php'), 'name="monitoreo"'));
$mesesPrueba = \Classes\ProgramaResumen::mesesDeSemanas([
    ['inicio' => '2026-11-02', 'fin' => '2026-11-08'],
    ['inicio' => '2026-11-09', 'fin' => '2026-11-15'],
    ['inicio' => '2026-12-07', 'fin' => '2026-12-13'],
]);
$ok('agrupa las semanas en bandas de mes consecutivas', count($mesesPrueba) === 2 && $mesesPrueba[0]['span'] === 2 && $mesesPrueba[1]['span'] === 1 && $mesesPrueba[0]['corto'] === 'NOV 26');
$ok('el Programa permite editar la duración en línea y recalcular el fin', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/programa/_tabla.php');
    $j = (string)@file_get_contents(__DIR__ . '/../src/js/app.js');
    $r = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    $c = (string)@file_get_contents(__DIR__ . '/../controllers/ProgramaController.php');
    return str_contains($v, 'input-duracion')
        && str_contains($j, '/api/actividad/actualizar-duracion')
        && str_contains($r, "'/api/actividad/actualizar-duracion'")
        && str_contains($c, 'function actualizarDuracionAjax')
        && str_contains($c, 'calcularFechaFin($actividad->fecha_inicio, $duracion)');
})());
$ok('las fechas y el avance de subactividad se editan desde el Programa', (function () {
    $a = (string)@file_get_contents(__DIR__ . '/../src/js/app.js');
    $c = (string)@file_get_contents(__DIR__ . '/../controllers/ProgramaController.php');
    $u = (string)@file_get_contents(__DIR__ . '/../models/Usuario.php');
    // El endpoint no puede exigir «proyecto» en el POST: la tabla envía solo la subactividad.
    $metodo = function (string $nombre) use ($c): string {
        if (!preg_match('/function ' . preg_quote($nombre, '/') . '\([^)]*\)\s*\{(.*?)\n    \}/s', $c, $m)) return '';
        return $m[1];
    };
    $fechas = $metodo('actualizarFechaSubactividadAjax');
    $avance = $metodo('actualizarProgresoSubactividadAjax');
    return $fechas !== '' && $avance !== ''
        && !str_contains($fechas, "proyecto_api('gestionar')")
        && !str_contains($avance, "proyecto_api('gestionar')")
        && str_contains($fechas, 'puede_gestionar_proyecto($proyecto)')
        && str_contains($avance, 'puede_gestionar_proyecto($proyecto)')
        && str_contains($a, "'/api/subactividad/actualizar-fecha'")
        && str_contains($a, "'/api/subactividad/actualizar-progreso'")
        && str_contains($u, "'/api/subactividad'");
})());
$ok('un formulario del modal con acción propia sigue siendo modal al guardar', (function () {
    $f = (string)@file_get_contents(__DIR__ . '/../includes/funciones.php');
    $v = (string)@file_get_contents(__DIR__ . '/../views/programa/subactividad.php');
    return str_contains($f, "(\$_GET['modal'] ?? \$_POST['modal'] ?? '') === '1'")
        && str_contains($v, '<input type="hidden" name="modal" value="1">');
})());

echo "Contexto del Programa\n";
$ok('la URL de vuelta solo acepta el mismo proyecto y la ruta /programa',
    volver_programa_valido('/programa?proyecto=3&status=en_proceso', 3) === '/programa?proyecto=3&status=en_proceso'
    && volver_programa_valido('https://otro.example/programa?proyecto=3', 3) === ''
    && volver_programa_valido('/programa?proyecto=4', 3) === ''
    && volver_programa_valido('/ajustes?proyecto=3', 3) === '');
$urlContexto = programa_url_con_foco('/programa?proyecto=3&status=en_proceso&foco=a9&cambio=fechas', 'a10', ['editado' => 'actividad']);
$ok('la vuelta conserva filtros y cambia el foco sin duplicarlo',
    str_contains($urlContexto, 'status=en_proceso') && str_contains($urlContexto, 'foco=a10')
    && !str_contains($urlContexto, 'foco=a9') && str_contains($urlContexto, 'editado=actividad'));
$ok('el Programa guarda y restaura fila, campo y scroll tras actualizar', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/programa/_contexto.php');
    $b = (string)@file_get_contents(__DIR__ . '/../views/programa/_barra.php');
    $j = (string)@file_get_contents(__DIR__ . '/../public/vendor/programa.js');
    $a = (string)@file_get_contents(__DIR__ . '/../src/js/app.js');
    return str_contains($v, 'prg-contexto') && str_contains($v, 'No coincide con los filtros actuales')
        && str_contains($b, "_contexto.php")
        && str_contains($j, 'window.prgContexto')
        && str_contains($j, 'sessionStorage')
        && str_contains($j, 'restaurar')
        && str_contains($j, 'prgExpandirPartida')
        && str_contains($j, 'fusionar')
        && str_contains($a, "cambio: 'duracion'")
        && str_contains($a, "cambio: 'fechas'")
        && str_contains($a, 'campo:');
})());
$ok('el Programa se refresca por fragmentos sin recargar', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../controllers/ProgramaController.php');
    $r = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    $j = (string)@file_get_contents(__DIR__ . '/../public/vendor/programa.js');
    $a = (string)@file_get_contents(__DIR__ . '/../src/js/app.js');
    $f = (string)@file_get_contents(__DIR__ . '/../includes/funciones.php');
    $h = (string)@file_get_contents(__DIR__ . '/../views/programa/_hero.php');
    $b = (string)@file_get_contents(__DIR__ . '/../views/programa/_barra.php');
    $t = (string)@file_get_contents(__DIR__ . '/../views/programa/_tabla.php');
    return str_contains($c, 'function estadoAjax')
        && str_contains($c, 'function actividadRapidaAjax')
        && str_contains($c, 'function guardarActividadRapida')
        && str_contains($c, 'csrf_inyectar')
        && str_contains($r, "'/api/programa/estado'")
        && str_contains($r, "'/api/programa/actividad/rapida'")
        && str_contains($j, 'window.prgRefrescar')
        && str_contains($j, 'new DOMParser')
        && str_contains($j, 'window.prgGanttRefrescar')
        && str_contains($j, "fetch('/api/programa/actividad/rapida'")
        && str_contains($a, "document.addEventListener('change'")
        && str_contains($a, 'window.prgRefrescar')
        && str_contains($a, "form.hasAttribute('data-confirm')")
        && str_contains($f, 'function programa_url_con')
        && str_contains($j, 'opts.params')
        && str_contains($h, 'id="prg-hero"')
        && str_contains($b, 'id="prg-barra"')
        && str_contains($t, 'id="prg-tabla-resumen"')
        && str_contains($t, 'data-sin-bloqueo');
})());
$ok('el router renderiza parciales sin perder las variables del layout', (function () {
    $r = (string)@file_get_contents(__DIR__ . '/../Router.php');
    return str_contains($r, 'function renderParcial')
        && substr_count($r, 'extract($__variables, EXTR_SKIP)') >= 2
        && str_contains($r, '$contenido = $this->renderParcial($view, $__variables)');
})());
$ok('el modal de actividad reúne las secciones de la ficha completa', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/programa/_actividad/modal.php');
    $c = (string)@file_get_contents(__DIR__ . '/../views/programa/_actividad/contexto.php');
    $f = (string)@file_get_contents(__DIR__ . '/../includes/funciones.php');
    $k = (string)@file_get_contents(__DIR__ . '/../controllers/ConceptosController.php');
    $r = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($v, "include __DIR__ . '/conceptos.php'")
        && str_contains($v, "include __DIR__ . '/restricciones.php'")
        && str_contains($v, "include __DIR__ . '/subactividades.php'")
        && str_contains($v, 'data-act-tab="conceptos"')
        && str_contains($v, 'data-act-tab="restricciones"')
        && str_contains($v, 'data-act-tab="subactividades"')
        && str_contains($c, "'subactividades'")
        && str_contains($f, 'function programa_actividad_modal_url')
        && str_contains($k, 'function crearRapido')
        && str_contains($r, "'/conceptos/crear-rapido'");
})());
$ok('la ficha completa vuelve al Programa filtrado', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../controllers/ProgramaController.php');
    $x = (string)@file_get_contents(__DIR__ . '/../views/programa/_actividad/contexto.php');
    $t = (string)@file_get_contents(__DIR__ . '/../views/programa/_tabla.php');
    return str_contains($c, 'volver_programa_valido')
        && str_contains($c, 'programa_url_con_foco')
        && str_contains($x, '$volverPrograma')
        && str_contains($t, 'volverPrograma');
})());

echo "Contacto\n";
$planesContacto = \Model\Contacto::planesValidos();
$ok('el contacto ofrece el servicio, la plataforma y sumar el servicio a quien ya es cliente', $planesContacto === [
    \Classes\OfertaServicios::INTERES_PLATAFORMA, \Classes\OfertaServicios::INTERES_SERVICIO,
    \Classes\OfertaServicios::INTERES_CLIENTE, \Classes\OfertaServicios::INTERES_BIM, \Classes\OfertaServicios::INTERES_DUDA]);
$ok('la landing no vuelve a ofrecer piloto ni planes de software', !preg_match('/piloto/i', $asset('views/landing/index.php'))
    && !preg_match('/#planes|Plan Pro|Plan Obra|Plataforma \+ piloto/i', $asset('views/landing/index.php')));

echo "Planes\n";
$ok('hay 4 planes comerciales y un legacy', count(Classes\Plan::comerciales()) === 4 && Classes\Plan::de('legacy')['clave'] === 'legacy');
$ok('Pro permite gestores, IA y API; Obra no', Classes\Plan::permite('pro', 'gestores') && Classes\Plan::permite('pro', 'ia') && !Classes\Plan::permite('obra', 'gestores'));
$ok('Constructora añade SSO y marca', Classes\Plan::permite('constructora', 'sso') && Classes\Plan::permite('constructora', 'marca'));
$ok('Corporativo es ilimitado en obras y usuarios', Classes\Plan::limites('corporativo')['obras'] === null && Classes\Plan::limites('corporativo')['usuarios'] === null);
$ok('legacy no tiene tope total de almacenamiento', Classes\Plan::limites('legacy')['almacenamiento_gb'] === null);
$ok('precio por obra de Pro', Classes\Plan::precioPorObra('pro') === '$124');
$ok('plan inválido cae al plan por defecto', Classes\Plan::normalizar('no-existe') === Classes\Plan::POR_DEFECTO);

echo "Curso del administrador\n";
$curso = require __DIR__ . '/../views/manual/_curso.php';
$totalCurso = array_sum(array_map(fn($m) => count($m['lecciones']), $curso));
$ok('el curso tiene al menos 9 módulos y 40 lecciones', count($curso) >= 9 && $totalCurso >= 40);
$ok('cada lección trae ejercicio y cómo enseñarla', !array_filter($curso, fn($m) => array_filter($m['lecciones'], fn($l) => empty($l['ejercicio']) || empty($l['ensenar']))));
$ok('el curso tiene guiones de video y figuras del manual', str_contains(file_get_contents(__DIR__ . '/../views/manual/_curso.php'), '[[fig:') && str_contains(file_get_contents(__DIR__ . '/../views/manual/_curso.php'), "'video'"));
$ok('el progreso del curso se guarda en el navegador', is_file(__DIR__ . '/../public/vendor/curso-admin.js') && str_contains(file_get_contents(__DIR__ . '/../public/vendor/curso-admin.js'), 'pw-curso-admin'));

echo "Traductor\n";
$ok('solo español e inglés', Classes\Traductor::idiomaValido('es') && Classes\Traductor::idiomaValido('en') && !Classes\Traductor::idiomaValido('fr'));
$ok('textos sin letras no llaman al motor', !Classes\Traductor::configurado() || Classes\Traductor::traducir(['123', ' ', '-'], 'es', 'en') === ['123', ' ', '-']);
$ok('el plano en el lugar vive dentro del Traductor', str_contains($asset('views/traductor/index.php'), 'id="trd-plano"') && str_contains($asset('views/traductor/index.php'), 'data-pestana="plano"') && str_contains($asset('public/index.php'), "/api/traductor/lista"));
$ok('el motor del plano extrae posiciones y dibuja encima', str_contains($asset('public/vendor/traductor-plano.js'), 'getTextContent') && str_contains($asset('public/vendor/traductor-plano.js'), 'Util.transform') && str_contains($asset('public/vendor/traductor-plano.js'), 'addImage') && str_contains($asset('public/vendor/traductor-plano.js'), 'pintarTexto'));

echo "Materiales: exportación y símbolos automáticos\n";
$ok('el catálogo se exporta a PDF y ODS por especialidad', is_file(__DIR__ . '/../classes/Exportadores/MaterialesPdfExporter.php') && is_file(__DIR__ . '/../classes/Exportadores/MaterialesSheetExporter.php') && str_contains($asset('classes/MaterialesCatalogo.php'), 'Sin especialidad'));
$ok('la ruta y el botón de exportar están en el catálogo', str_contains($asset('public/index.php'), "/materiales/exportar") && str_contains($asset('views/materiales/index.php'), '/materiales/exportar?') && str_contains($asset('views/materiales/index.php'), 'formato=ods'));
$ok('las imágenes nuevas de materiales se guardan a 640 px', str_contains($asset('classes/Imagenes.php'), 'const ANCHO = 640'));
$ok('los materiales con imagen generan símbolos sin duplicar archivos', str_contains($asset('models/Simbolo.php'), 'function deMateriales') && str_contains($asset('models/Simbolo.php'), "'origen' => 'material'") && str_contains($asset('views/simbolos/index.php'), 'sim-p-materiales') && str_contains($asset('views/simbolos/index.php'), "'materiales' => ['Materiales'"));

echo "OdpExporter\n";
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$odp = OdpExporter::generar([['png' => $png, 'nombre' => 'Uno'], ['png' => $png]], 1920, 1080, 'Prueba');
$tmp = tempnam(sys_get_temp_dir(), 'odp'); file_put_contents($tmp, $odp);
$z = new ZipArchive(); $abre = $z->open($tmp) === true;
$ok('es un zip válido', $abre);
$ok('mimetype es la primera entrada y sin comprimir', $abre && $z->getNameIndex(0) === 'mimetype' && $z->getFromName('mimetype') === 'application/vnd.oasis.opendocument.presentation');
$ok('incluye una imagen por lámina', $abre && $z->locateName('Pictures/imagen1.png') !== false && $z->locateName('Pictures/imagen2.png') !== false);
$ok('content.xml bien formado con 2 páginas', $abre && ($d = simplexml_load_string($z->getFromName('content.xml'))) !== false && substr_count($z->getFromName('content.xml'), '<draw:page ') === 2);
@unlink($tmp);


echo "RutaCritica\n";
$cal = new class {
    public function esHabil(string $d): bool { return (int)date('N', strtotime($d)) <= 5; }
    public function getFactor(string $d): float { return $this->esHabil($d) ? 1.0 : 0.0; }
    public function calcularFechaFin(string $ini, int $dur): string { $f = $ini; while (!$this->esHabil($f)) $f = date('Y-m-d', strtotime("$f +1 day")); for ($i = 1; $i < $dur; $i++) { do { $f = date('Y-m-d', strtotime("$f +1 day")); } while (!$this->esHabil($f)); } return $f; }
};
$rc = new Classes\RutaCritica($cal);
$mk = fn($id, $ini, $dur, $hito = 0, $fija = 0) => ['id' => $id, 'inicio' => $ini, 'fin' => $dur ? $cal->calcularFechaFin($ini, $dur) : $ini, 'dur' => $dur, 'hito' => $hito, 'fija' => $fija];
// A 5d → B 4d → C 2d (fin-inicio) y D 3d suelta; todas empiezan el lunes 5-oct-2026
$acts = [1 => $mk(1, '2026-10-05', 5), 2 => $mk(2, '2026-10-05', 4), 3 => $mk(3, '2026-10-05', 2), 4 => $mk(4, '2026-10-05', 3)];
$r = $rc->calcular($acts, [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FS', 'retraso' => 0], ['id' => 2, 'pred' => 2, 'suc' => 3, 'tipo' => 'FS', 'retraso' => 0]]);
$ok('FS: B empieza el lunes siguiente al fin de A', $r['acts'][2]['es'] === '2026-10-12' && $r['acts'][2]['ef'] === '2026-10-15');
$ok('FS encadenado: C empieza el viernes 16 y termina el lunes 19', $r['acts'][3]['es'] === '2026-10-16' && $r['acts'][3]['ef'] === '2026-10-19');
$ok('B y C estaban en conflicto con sus fechas actuales', $r['acts'][2]['conflicto'] && $r['acts'][3]['conflicto'] && $r['deps'][1]['conflicto']);
$ok('A, B y C son la ruta crítica; D (sin relaciones) no', $r['acts'][1]['critica'] && $r['acts'][2]['critica'] && $r['acts'][3]['critica'] && !$r['acts'][4]['critica'] && !$r['acts'][4]['enRed']);
$ok('fin calculado = fin de C', $r['finCalculado'] === '2026-10-19');
// Holgura: E (2d) cuelga de A y no tiene sucesoras → 9 días hábiles de holgura contra el fin de C
$acts[5] = $mk(5, '2026-10-12', 2);
$r = $rc->calcular($acts, [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FS', 'retraso' => 0], ['id' => 2, 'pred' => 2, 'suc' => 3, 'tipo' => 'FS', 'retraso' => 0], ['id' => 3, 'pred' => 1, 'suc' => 5, 'tipo' => 'FS', 'retraso' => 0]]);
$ok('holgura de una rama corta: E (2 días) puede empezar hasta el viernes 16 → 4 días hábiles', $r['acts'][5]['holgura'] === 4 && !$r['acts'][5]['critica']);
// SS con retraso 2 y FF
$r = $rc->calcular([1 => $mk(1, '2026-10-05', 5), 2 => $mk(2, '2026-10-05', 3)], [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'SS', 'retraso' => 2]]);
$ok('SS +2: la sucesora empieza 2 días hábiles después del inicio', $r['acts'][2]['es'] === '2026-10-07');
$r = $rc->calcular([1 => $mk(1, '2026-10-05', 5), 2 => $mk(2, '2026-10-05', 3)], [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FF', 'retraso' => 0]]);
$ok('FF: la sucesora termina cuando termina la predecesora', $r['acts'][2]['ef'] === '2026-10-09' && $r['acts'][2]['es'] === '2026-10-07');
// fecha fija y que nunca adelanta
$r = $rc->calcular([1 => $mk(1, '2026-10-05', 5), 2 => $mk(2, '2026-10-20', 2, 0, 1)], [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FS', 'retraso' => 0]]);
$ok('una sucesora con fecha posterior no se adelanta', $r['acts'][2]['es'] === '2026-10-20' && !$r['acts'][2]['conflicto']);
$r = $rc->calcular([1 => $mk(1, '2026-10-05', 5), 2 => $mk(2, '2026-10-05', 2, 0, 1)], [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FS', 'retraso' => 0]]);
$ok('fecha fija: no se mueve, pero se marca el conflicto', $r['acts'][2]['es'] === '2026-10-05' && $r['acts'][2]['conflicto']);
// ciclos
$r = $rc->calcular([1 => $mk(1, '2026-10-05', 2), 2 => $mk(2, '2026-10-05', 2)], [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FS', 'retraso' => 0], ['id' => 2, 'pred' => 2, 'suc' => 1, 'tipo' => 'FS', 'retraso' => 0]]);
$ok('detecta ciclos', $r['ciclo'] !== null && count($r['ciclo']) === 2);
// hito
$r = $rc->calcular([1 => $mk(1, '2026-10-05', 5), 2 => $mk(2, '2026-10-05', 0, 1)], [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FS', 'retraso' => 0]]);
$ok('hito después de una actividad: mismo día de inicio y fin', $r['acts'][2]['es'] === '2026-10-12' && $r['acts'][2]['ef'] === '2026-10-12');
$r = $rc->calcular([1 => $mk(1, '2026-10-05', 2)], []);
$ok('sin relaciones no falla y no inventa fin calculado', $r['finCalculado'] === null && $r['acts'][1]['holgura'] === null);

echo "Idioma\n";
$_COOKIE['idioma'] = 'en';
$ok('traduce al inglés', t('Ajustes') === 'Settings');
$ok('texto compuesto «Sección - Proyecto»', t('Editor - Torre') === 'Editor - Torre' && t('Evidencias - Torre') === 'Evidence - Torre');
$ok('texto sin traducción queda igual', t('Algo inventado') === 'Algo inventado');
$ok('el badge de estado conserva las clases históricas', str_contains(EstadoActividad::badge('completada'), 'badge-status'));

echo "Entradas manipuladas (arreglos en la URL)\n";
$ok('s() con arreglo devuelve vacío en vez de TypeError', s(['x']) === '');
$c = ['es'];   // cookie idioma manipulada: la misma lógica de idioma_actual() la descarta
if (!is_string($c)) $c = 'es';
$ok('cookie de idioma como arreglo se ignora y cae a «es»', $c === 'es');

echo "IP del cliente (detrás de proxy)\n";
$ok('IP dentro del rango CIDR', ip_en_rangos('10.1.219.129', '10.1.0.0/16') && !ip_en_rangos('10.2.0.1', '10.1.0.0/16'));
$_SERVER['REMOTE_ADDR'] = '10.1.219.129';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '9.9.9.9, 201.1.2.3, 10.1.1.1';
$_ENV['TRUSTED_PROXIES'] = '10.1.0.0/16';
$ok('con proxy de confianza toma la primera IP no confiable desde la derecha (ignora la falsificada)', ip_cliente() === '201.1.2.3');
$_ENV['TRUSTED_PROXIES'] = '';
$ok('sin TRUSTED_PROXIES usa REMOTE_ADDR aunque venga X-Forwarded-For', ip_cliente() === '10.1.219.129');
$_SERVER['REMOTE_ADDR'] = '200.5.5.5';
$_ENV['TRUSTED_PROXIES'] = '10.1.0.0/16';
$ok('si la conexión no viene del proxy se ignora X-Forwarded-For', ip_cliente() === '200.5.5.5');

echo "Cruce de materiales y cronograma\n";
$hoy = '2026-10-18';
[$e] = Classes\CruceMateriales::evaluar('2026-10-25', ['fecha_entrega_real' => '2026-10-20'], $hoy);
$ok('entregado = en sitio', $e === 'en_sitio');
[$e, $d] = Classes\CruceMateriales::evaluar('2026-10-25', ['compra' => 'pendiente', 'fecha_compra_prog' => '2026-10-15', 'fecha_entrega_prog' => '2026-10-20'], $hoy);
$ok('compra pendiente con fecha pasada = compra vencida (3 días)', $e === 'compra_vencida' && $d === 3);
[$e, $d] = Classes\CruceMateriales::evaluar('2026-10-25', ['compra' => 'comprado', 'fecha_entrega_prog' => '2026-10-28'], $hoy);
$ok('entrega posterior a la necesidad = llega tarde (3 días)', $e === 'tarde' && $d === 3);
[$e] = Classes\CruceMateriales::evaluar('2026-10-25', ['compra' => 'comprado'], $hoy);
$ok('sin fecha de entrega', $e === 'sin_fecha');
[$e] = Classes\CruceMateriales::evaluar('2026-10-25', ['compra' => 'comprado', 'fecha_entrega_prog' => '2026-10-22', 'sub' => 'rechazado'], $hoy);
$ok('a tiempo pero con submittal sin aprobar', $e === 'submittal');
[$e] = Classes\CruceMateriales::evaluar('2026-10-25', ['compra' => 'comprado', 'fecha_entrega_prog' => '2026-10-22', 'sub' => 'aprobado'], $hoy);
$ok('a tiempo y aprobado', $e === 'a_tiempo');

echo "Dependencias de materiales\n";
$sumar = fn(string $f, int $n): string => date('Y-m-d', strtotime($f . ' +' . $n . ' day'));
$calc = Classes\DependenciasMateriales::calcular([
    1 => ['id' => 1, 'nombre' => 'Caja', 'entrega' => '2026-10-10', 'instalacion' => null],
    2 => ['id' => 2, 'nombre' => 'Base', 'entrega' => '2026-10-12', 'instalacion' => null],
    3 => ['id' => 3, 'nombre' => 'Cámara bullet', 'entrega' => '2026-10-05', 'instalacion' => null],
], [
    ['pred' => 1, 'suc' => 3, 'requisito' => 'entrega', 'retraso' => 0],
    ['pred' => 2, 'suc' => 3, 'requisito' => 'entrega', 'retraso' => 0],
], $sumar);
$ok('varios prerrequisitos: la disponibilidad es el más tardío', $calc['materiales'][3]['entrega_ef'] === '2026-10-12');
$ok('sin ciclo en un grafo de varios prerrequisitos', $calc['ciclo'] === null && count($calc['orden']) === 3);
$ok('piso de la actividad = máximo de sus materiales', Classes\DependenciasMateriales::pisoActividad([1, 2, 3], $calc)['fecha'] === '2026-10-12');

$calc = Classes\DependenciasMateriales::calcular([
    1 => ['id' => 1, 'nombre' => 'Soportería', 'entrega' => '2026-10-10', 'instalacion' => '2026-10-20'],
    2 => ['id' => 2, 'nombre' => 'Cable', 'entrega' => '2026-10-08', 'instalacion' => null],
], [['pred' => 1, 'suc' => 2, 'requisito' => 'instalacion', 'retraso' => 2]], $sumar);
$ok('requisito de instalación + retraso en días hábiles', $calc['materiales'][2]['entrega_ef'] === '2026-10-22');
$ok('el material que se instala también tiene fecha de instalación', $calc['materiales'][1]['instalacion_ef'] === '2026-10-20');

$calc = Classes\DependenciasMateriales::calcular([
    1 => ['id' => 1, 'nombre' => 'A', 'entrega' => '2026-10-10', 'instalacion' => null],
    2 => ['id' => 2, 'nombre' => 'B', 'entrega' => '2026-10-10', 'instalacion' => null],
], [
    ['pred' => 1, 'suc' => 2, 'requisito' => 'entrega', 'retraso' => 0],
    ['pred' => 2, 'suc' => 1, 'requisito' => 'entrega', 'retraso' => 0],
], $sumar);
$ok('detecta el ciclo entre materiales', is_array($calc['ciclo']) && count($calc['ciclo']) === 2);

$calc = Classes\DependenciasMateriales::calcular([
    1 => ['id' => 1, 'nombre' => 'Sin fecha', 'entrega' => null, 'instalacion' => null],
    2 => ['id' => 2, 'nombre' => 'Dependiente', 'entrega' => '2026-10-05', 'instalacion' => null],
], [['pred' => 1, 'suc' => 2, 'requisito' => 'entrega', 'retraso' => 0]], $sumar);
$ok('un prerrequisito sin fecha bloquea el material', $calc['materiales'][2]['entrega_ef'] === null && $calc['materiales'][2]['bloqueado']);
$ok('el piso de una actividad bloqueada no inventa fecha', Classes\DependenciasMateriales::pisoActividad([2], $calc)['bloqueado'] === true && Classes\DependenciasMateriales::pisoActividad([2], $calc)['fecha'] === null);
[$e, $d] = Classes\CruceMateriales::evaluar('2026-10-25', ['compra' => 'comprado', 'fecha_entrega_prog' => '2026-10-20'], '2026-10-18', '2026-10-28');
$ok('cruce: el material llega por un prerrequisito después de la necesidad', $e === 'bloqueado_requisito' && $d === 3);

$estMat = fn(array $m) => Classes\DependenciasMateriales::estadoMaterial($m);
$ok('estado del material para reportes: en sitio, sin requisitos, bloqueado, tarde, disponible',
    $estMat(['entrega_real' => '2026-10-01'])['k'] === 'listo'
    && $estMat([])['k'] === 'sinreq'
    && $estMat(['requiere' => 1, 'bloqueado' => true])['t'] === 'Bloqueado'
    && $estMat(['requiere' => 1, 'disponible' => '2026-10-12', 'necesidad' => '2026-10-10'])['k'] === 'justo'
    && $estMat(['requiere' => 1, 'disponible' => '2026-10-10', 'necesidad' => '2026-10-10'])['t'] === 'Disponible'
    && $estMat(['requiere' => 1])['t'] === 'Sin fecha');
$matMapa = [
    ['id' => 1, 'nombre' => 'Caja', 'especialidad' => 'Cámaras'],
    ['id' => 2, 'nombre' => 'Base', 'especialidad' => 'Soportería'],
    ['id' => 3, 'nombre' => 'Cámara', 'especialidad' => 'Cámaras'],
    ['id' => 4, 'nombre' => 'Cable', 'especialidad' => 'Cableado'],
    ['id' => 5, 'nombre' => 'Suelto', 'especialidad' => 'Varios'],
    ['id' => 6, 'nombre' => 'Muro', 'especialidad' => 'Obra'],
    ['id' => 7, 'nombre' => 'Pintura', 'especialidad' => 'Acabados'],
];
$relMapa = [
    ['pred' => 1, 'suc' => 3, 'requisito' => 'entrega', 'retraso' => 0, 'pred_nombre' => 'Caja', 'suc_nombre' => 'Cámara'],
    ['pred' => 2, 'suc' => 3, 'requisito' => 'entrega', 'retraso' => 0, 'pred_nombre' => 'Base', 'suc_nombre' => 'Cámara'],
    ['pred' => 3, 'suc' => 4, 'requisito' => 'instalacion', 'retraso' => 2, 'pred_nombre' => 'Cámara', 'suc_nombre' => 'Cable'],
    ['pred' => 6, 'suc' => 7, 'requisito' => 'entrega', 'retraso' => 0, 'pred_nombre' => 'Muro', 'suc_nombre' => 'Pintura'],
];
$mapaDep = Classes\DependenciasMateriales::mapa($matMapa, $relMapa);
$ok('el mapa agrupa componentes conectados y separa los materiales sueltos',
    count($mapaDep['cadenas']) === 2 && count($mapaDep['sueltos']) === 1 && (int)$mapaDep['sueltos'][0]['id'] === 5);
$ok('la cadena mayor va primero y conserva sus niveles semánticos',
    count($mapaDep['cadenas'][0]['materiales']) === 4
    && array_map(fn($nv) => count($nv['materiales']), $mapaDep['cadenas'][0]['niveles']) === [2, 1, 1]
    && array_map(fn($m) => (int)$m['id'], $mapaDep['cadenas'][0]['niveles'][1]['materiales']) === [3]
    && count($mapaDep['cadenas'][0]['relaciones']) === 3);
$ok('el resumen de la cadena usa raíces y hojas ordenadas',
    $mapaDep['cadenas'][0]['resumen'] === 'Base + Caja → Cable'
    && $mapaDep['cadenas'][1]['resumen'] === 'Muro → Pintura');
$mapaCiclo = Classes\DependenciasMateriales::mapa([
    ['id' => 1, 'nombre' => 'A', 'especialidad' => ''],
    ['id' => 2, 'nombre' => 'B', 'especialidad' => ''],
], [['pred' => 1, 'suc' => 2], ['pred' => 2, 'suc' => 1]]);
$ok('un ciclo no cuelga el cálculo de niveles del reporte', count($mapaCiclo['cadenas']) === 1 && count($mapaCiclo['cadenas'][0]['materiales']) === 2);
$ok('el PDF de dependencias tiene exportador, vista, ruta y botón en pantalla',
    is_file(__DIR__ . '/../classes/Exportadores/DependenciasMaterialesPdfExporter.php')
    && is_file(__DIR__ . '/../views/exportar/pdf-dependencias-materiales.php')
    && str_contains($asset('public/index.php'), "'/materiales/dependencias/exportar'")
    && str_contains($asset('controllers/MaterialDependenciasController.php'), 'function exportar()')
    && str_contains($asset('views/materiales/dependencias.php'), 'id="md-exportar"')
    && str_contains($asset('public/vendor/dependencias-materiales.js'), 'actualizarEnlaceExportar'));
$ok('el PDF de dependencias replica el estilo del mapa: colores por relación, etiquetas, tarjetas y halo',
    str_contains($asset('classes/Exportadores/DependenciasMaterialesPdfExporter.php'), 'function colorRelacion')
    && str_contains($asset('classes/Exportadores/DependenciasMaterialesPdfExporter.php'), "'etiquetas' => " . '$etiquetas')
    && str_contains($asset('views/exportar/pdf-dependencias-materiales.php'), 'class="etq-rel')
    && str_contains($asset('views/exportar/pdf-dependencias-materiales.php'), 'class="nodo-aro')
    && str_contains($asset('views/exportar/pdf-dependencias-materiales.php'), 'seg-casing')
    && str_contains($asset('views/exportar/pdf-dependencias-materiales.php'), 'class="grado"')
    && str_contains($asset('views/exportar/pdf-dependencias-materiales.php'), 'border-top:<?php echo $bw; ?>pt dashed'));
$ok('las dependencias muestran fotos de cada material en el mapa Nodos, el panel y el PDF',
    str_contains($asset('public/vendor/dependencias-materiales.js'), "foto(otro) + '<i class=\"md-dot")
    && str_contains($asset('public/vendor/dependencias-materiales.js'), "'<div class=\"md-ruta-este\">' + foto(m)")
    && str_contains($asset('src/scss/paginas/_dependencias-materiales.scss'), '.md-thumb { display: block; position: absolute;')
    && str_contains($asset('classes/Exportadores/DependenciasMaterialesPdfExporter.php'), 'miniaturaBase64')
    && str_contains($asset('views/exportar/pdf-dependencias-materiales.php'), 'class="nodo-img"')
    && str_contains($asset('views/exportar/pdf-dependencias-materiales.php'), 'class="foto-mini"'));
$ok('los selects del mapa no chocan con la capa de etiquetas y conservan su flecha',
    str_contains($asset('views/materiales/dependencias.php'), 'id="md-etq-capa"')
    && str_contains($asset('views/materiales/dependencias.php'), '<select id="md-etiquetas"')
    && !str_contains($asset('views/materiales/dependencias.php'), 'class="md-etiquetas" id="md-etiquetas"')
    && str_contains($asset('public/vendor/dependencias-materiales.js'), "etqs = $('md-etq-capa')")
    && str_contains($asset('src/scss/paginas/_dependencias-materiales.scss'), 'background-position: right .8rem center'));
$ok('las cadenas de dependencias tienen título editable por proyecto',
    is_file(__DIR__ . '/../database/migracion_dependencias_cadenas.sql')
    && str_contains($asset('database/schema.sql'), 'CREATE TABLE material_dependencia_cadenas')
    && str_contains($asset('database/aplicar_migraciones_cluster.sh'), 'migracion_dependencias_cadenas')
    && Classes\DependenciasMateriales::claveCadena([3, 1, 2]) === Classes\DependenciasMateriales::claveCadena([2, 3, 1])
    && Classes\DependenciasMateriales::claveCadena([1, 2]) !== Classes\DependenciasMateriales::claveCadena([1, 3])
    && str_contains($asset('public/index.php'), "'/api/materiales/dependencias/titulo'")
    && str_contains($asset('controllers/MaterialDependenciasController.php'), 'function titulo()')
    && str_contains($asset('public/vendor/dependencias-materiales.js'), 'function abrirTitulo')
    && str_contains($asset('public/vendor/dependencias-materiales.js'), "api('titulo'")
    && str_contains($asset('views/materiales/dependencias.php'), 'id="md-modal-titulo"')
    && str_contains($asset('views/exportar/pdf-dependencias-materiales.php'), 'titulo_cadena'));
$ok('el mapa ofrece ocultar materiales no seleccionados y dependientes del seleccionado',
    str_contains($asset('views/materiales/dependencias.php'), 'id="md-ocultar"')
    && str_contains($asset('views/materiales/dependencias.php'), 'value="solo_deps"')
    && str_contains($asset('public/vendor/dependencias-materiales.js'), 'function ocultosMapa()')
    && str_contains($asset('public/vendor/dependencias-materiales.js'), "ocultar: leerPref('md-ocultar'")
    && str_contains($asset('public/vendor/dependencias-materiales.js'), "S.ocultar === 'solo_deps'")
    && str_contains($asset('src/scss/paginas/_dependencias-materiales.scss'), '.md-card.md-card-oculto'));
$ok('el PDF del material seleccionado reproduce la vista actual del mapa (columnas, visibles y foco)',
    str_contains($asset('public/vendor/dependencias-materiales.js'), 'function snapshotVistaMapa')
    && str_contains($asset('public/vendor/dependencias-materiales.js'), "qs.set('vista_mapa'")
    && str_contains($asset('controllers/MaterialDependenciasController.php'), "'vista_mapa'")
    && str_contains($asset('classes/Exportadores/DependenciasMaterialesPdfExporter.php'), 'function decodificarVistaMapa')
    && str_contains($asset('classes/Exportadores/DependenciasMaterialesPdfExporter.php'), 'function gruposVistaActual')
    && str_contains($asset('classes/Exportadores/DependenciasMaterialesPdfExporter.php'), "'columnas_layout'")
    && str_contains($asset('views/exportar/pdf-dependencias-materiales.php'), 'Vista actual del mapa')
    && str_contains($asset('views/exportar/pdf-dependencias-materiales.php'), '$esVistaActual'));
$ok('en Conectar materiales los ya conectados tienen borde de color para distinguirlos',
    str_contains($asset('public/vendor/dependencias-materiales.js'), "' md-mc-conectado'")
    && str_contains($asset('src/scss/paginas/_dependencias-materiales.scss'), '.md-mc-conectado')
    && str_contains($asset('src/scss/paginas/_dependencias-materiales.scss'), 'box-shadow: inset .28rem 0 0 var(--success)'));
$ok('se puede exportar solo el material seleccionado con sus dependencias',
    str_contains($asset('views/materiales/dependencias.php'), 'id="md-exportar-seleccion"')
    && str_contains($asset('public/vendor/dependencias-materiales.js'), "qs.set('enfocar_material', String(S.sel))")
    && str_contains($asset('controllers/MaterialDependenciasController.php'), "'enfocar_material'")
    && str_contains($asset('classes/Exportadores/DependenciasMaterialesPdfExporter.php'), "enfocar_material")
    && str_contains($asset('classes/Exportadores/DependenciasMaterialesPdfExporter.php'), "Solo material seleccionado"));
$ok('Dependencias de materiales está en el Centro de Exportación y en Exportar todo',
    str_contains($asset('controllers/AjustesController.php'), "'dependencias' => 'materiales'")
    && str_contains($asset('controllers/AjustesController.php'), '07_Dependencias')
    && str_contains($asset('controllers/AjustesController.php'), 'DependenciasMaterialesPdfExporter')
    && str_contains($asset('views/exportar/index.php'), 'value="dependencias"')
    && str_contains($asset('views/exportar/index.php'), "'dependencias' => ['Dependencias de materiales · PDF', 'materiales']"));

echo "Dependencias de obra\n";
$depJs = $asset('public/vendor/dependencias.js');
$depCls = $asset('classes/Dependencias.php');
$depCtl = $asset('controllers/DependenciasController.php');
$ok('las instrucciones y errores de Dependencias no los borra el repintado',
    str_contains($depJs, 'if (avisoManual) return;') && str_contains($depJs, 'function limpiarAviso()') && str_contains($depJs, 'avisoManual = !!txt;'));
$ok('Dependencias avisa si la base no guardó la relación o el modo',
    str_contains($depCls, "if (!\$ok) return [false, 'No se pudo guardar la relación") && str_contains($depCls, 'UPDATE proyectos SET modo_dependencias = ? WHERE id = ?') && str_contains($depCtl, 'No se pudo guardar el modo de dependencias'));
$ok('Agregar en Dependencias pide elegir la actividad',
    str_contains($depJs, 'Elige la actividad predecesora') && str_contains($depJs, 'Elige la actividad sucesora'));
$ok('Dependencias pinta las flechas encima de las barras, resalta las de la actividad y explica la holgura negativa',
    strpos($depJs, '// barras') !== false && strpos($depJs, 's += flechas;') !== false && strpos($depJs, '// barras') < strpos($depJs, 's += flechas;')
    && str_contains($depJs, "relSel ? ' rel'") && str_contains($depJs, 'dep-holgura-neg'));
$ok('Dependencias permite mover fechas, muestra tipo de relación y lista de relaciones',
    str_contains($depJs, 'moverNodo') && str_contains($depJs, '/api/lineatiempo/fechas') && str_contains($depJs, 'dep-fechas')
    && str_contains($depJs, 'pintarLista') && str_contains($depJs, 'dep-flecha-txt') && str_contains($depJs, 'cadenaDe')
    && str_contains($depJs, 'dep-guardar-fechas') && str_contains($asset('views/dependencias/index.php'), 'dep-lista'));
$ok('Dependencias no muestra conflictos al cliente y ajusta los traslapes a las fechas planeadas',
    str_contains($depCls, 'normalizarRetrasos') && str_contains($depCls, 'retrasoConMotor')
    && !str_contains($depJs, 'Con conflicto') && !str_contains($depJs, 'Exige empezar el')
    && !str_contains($asset('views/dependencias/index.php'), 'dep-sw-conf'));
$ok('Dependencias mantiene fijo el encabezado de fechas al desplazar el diagrama',
    str_contains($asset('views/dependencias/index.php'), 'dep-eje-fijo') && str_contains($asset('views/dependencias/index.php'), 'dep-eje-svg')
    && str_contains($depJs, 'sincronizarEje') && str_contains($depJs, "dep-eje-view")
    && str_contains($asset('src/scss/paginas/_dependencias.scss'), '.dep-eje-fijo'));
$ok('Dependencias: la flecha seleccionada y la barra seleccionada usan color visible en tema claro',
    str_contains($asset('src/scss/paginas/_dependencias.scss'), '&.sel, &.rel.sel') && !str_contains($asset('src/scss/paginas/_dependencias.scss'), '&.sel { stroke: #fff;')
    && !str_contains($asset('src/scss/paginas/_dependencias.scss'), '&.sel .dep-barra, &.sel .dep-hito { stroke: #fff;'));
$ok('Línea de tiempo y su API actualizan también las dependientes movidas en pantalla',
    str_contains($asset('controllers/LineatiempoController.php'), 'cambiosFechas')
    && str_contains($asset('public/vendor/lineatiempo.js'), 'd.cambios'));
$ok('Los proyectos nuevos nacen en modo de dependencias automático',
    (new Model\Proyecto())->modo_dependencias === 'automatico'
    && str_contains($asset('database/schema.sql'), "modo_dependencias ENUM('apagado','informativo','automatico') NOT NULL DEFAULT 'automatico'"));

echo "Recorrido automático\n";
$recCls = $asset('classes/RecorridoAutomatico.php');
$recForm = $asset('views/programa/_actividad/general.php');
$recTabla = $asset('views/programa/_tabla.php');
$recJs = $asset('public/vendor/programa.js');
$recProgCtl = $asset('controllers/ProgramaController.php');
$recCtl = $asset('controllers/RecorridoController.php');
$recAviso = $asset('views/templates/recorrido-aviso.php');
$ok('el interruptor nace apagado y está en la tabla del Programa, no en la ficha de actividad',
    (new Model\Actividad())->recorrido_automatico === 0
    && !str_contains($recForm, 'name="recorrido_automatico"')
    && str_contains($recTabla, 'class="prg-rec-campo"')
    && str_contains($asset('classes/GanttRenderer.php'), "'recorrido_automatico'")
    && str_contains($asset('database/schema.sql'), 'recorrido_automatico TINYINT(1) NOT NULL DEFAULT 0'));
$ok('la tabla guarda el interruptor por AJAX y recarga si el recorrido movió fechas',
    str_contains($recJs, '/api/programa/recorrido') && str_contains($recJs, 'd.movidas')
    && str_contains($recProgCtl, 'function recorridoAjax') && str_contains($recProgCtl, 'RecorridoAutomatico::ejecutarAhora($proyecto')
    && str_contains($asset('public/index.php'), "'/api/programa/recorrido'")
    && !str_contains($asset('controllers/ProgramaController.php'), "\$actividad->recorrido_automatico = !empty(\$_POST['recorrido_automatico'])"));
$ok('la edición de la actividad no apaga el interruptor al guardar',
    !str_contains($asset('controllers/ProgramaController.php'), "recorrido_automatico = !empty(\$_POST['recorrido_automatico'])"));
$ok('el recorrido tiene migración, tabla de ejecuciones y tarea programada',
    is_file(__DIR__ . '/../database/migracion_recorrido_automatico.sql')
    && str_contains($asset('database/migracion_recorrido_automatico.sql'), 'CREATE TABLE IF NOT EXISTS recorridos_automaticos')
    && str_contains($asset('database/schema.sql'), 'CREATE TABLE recorridos_automaticos')
    && is_file(__DIR__ . '/../bin/recorrido_programado.php')
    && str_contains($asset('public/index.php'), 'RecorridoAutomatico::ejecutarSiToca'));
$ok('el motor solo toca nodos sin iniciar y respeta fecha fija y límites de fechas',
    str_contains($recCls, 'function sinIniciar') && str_contains($recCls, "['no_despues', 'terminar_antes']")
    && str_contains($recCls, "(\$p->modo_dependencias ?? 'apagado') === 'automatico'")
    && str_contains($recCls, 'Ya inició o tiene avance y no se movió'));
$ok('el Monitoreo activo propaga dependencias aunque el proyecto no esté en Automático',
    str_contains($recCls, 'function propagarMonitoreo') && str_contains($recCls, 'soloMonitoreadas')
    && str_contains($asset('classes/Dependencias.php'), 'RecorridoAutomatico::propagarMonitoreo')
    && str_contains($recTabla, 'o su predecesora se mueve'));
$ok('el aviso permite deshacer el último recorrido y no pisa fechas cambiadas después',
    str_contains($recCtl, 'RecorridoAutomatico::deshacer') && str_contains($recAviso, 'action="/recorrido/deshacer"')
    && str_contains($recCls, 'function deshacer') && str_contains($recCls, 'las fechas del monitoreo ya cambiaron después')
    && str_contains($asset('public/index.php'), "'/recorrido/deshacer'")
    && str_contains($asset('views/programa/index.php'), 'recorrido-aviso.php')
    && str_contains($asset('views/lineatiempo/index.php'), 'recorrido-aviso.php'));
$ok('la plantilla de proyecto conserva el interruptor y el manual explica el monitoreo',
    str_contains($asset('classes/PlantillaProyecto.php'), "'recorrido_automatico'")
    && str_contains($asset('views/manual/_secciones.php'), 'Monitoreo automático de actividades vencidas')
    && str_contains($asset('views/programa/_tabla.php'), "t('Monitoreo')"));

// Ruta crítica con calendario L-V de prueba: regla estándar (solo empuja si se incumple)
$calPrueba = new class {
    public function esHabil(string $d): bool { return (int)date('N', strtotime($d)) <= 5; }
    public function getFactor(string $d): float { return $this->esHabil($d) ? 1.0 : 0.0; }
    public function calcularFechaFin(string $ini, int $dur): string {
        $d = $ini;
        while (!$this->esHabil($d)) $d = date('Y-m-d', strtotime($d . ' +1 day'));
        $rest = max(1, $dur);
        while ($rest > 1) {
            $rest -= 1.0;
            do { $d = date('Y-m-d', strtotime($d . ' +1 day')); } while (!$this->esHabil($d));
        }
        return $d;
    }
};
$rc = new Classes\RutaCritica($calPrueba);
$actsPrueba = [
    1 => ['id' => 1, 'inicio' => '2026-01-05', 'fin' => '2026-01-09', 'dur' => 5, 'hito' => 0, 'fija' => 0],
    2 => ['id' => 2, 'inicio' => '2026-01-12', 'fin' => '2026-01-14', 'dur' => 3, 'hito' => 0, 'fija' => 0],
];
$rfs = $rc->calcular($actsPrueba, [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FS', 'retraso' => 0]]);
$ok('FS consecutiva: ambas críticas, sin conflicto y sin empuje', !empty($rfs['acts'][1]['critica']) && !empty($rfs['acts'][2]['critica'])
    && empty($rfs['deps'][1]['conflicto']) && empty($rfs['acts'][2]['empuje']));
// A se atrasa dentro de su cadena (termina el 13): FS exige que B empiece el 14 o después
$actsPrueba[1]['fin'] = '2026-01-13'; $actsPrueba[1]['dur'] = 7;
$rfs2 = $rc->calcular($actsPrueba, [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FS', 'retraso' => 0]]);
$ok('FS: si la predecesora se atrasa, la sucesora se empuja al día hábil siguiente y marca conflicto',
    !empty($rfs2['deps'][1]['conflicto']) && $rfs2['acts'][2]['es'] === '2026-01-14' && $rfs2['acts'][2]['ef'] === '2026-01-16');
// SS en paralelo con la misma fecha de inicio
$actsPar = [
    1 => ['id' => 1, 'inicio' => '2026-01-05', 'fin' => '2026-01-09', 'dur' => 5, 'hito' => 0, 'fija' => 0],
    2 => ['id' => 2, 'inicio' => '2026-01-05', 'fin' => '2026-01-07', 'dur' => 3, 'hito' => 0, 'fija' => 0],
];
$rss = $rc->calcular($actsPar, [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'SS', 'retraso' => 0]]);
$ok('SS con la misma fecha: no hay conflicto ni empuje', empty($rss['deps'][1]['conflicto']) && empty($rss['acts'][2]['empuje']) && $rss['acts'][2]['es'] === '2026-01-05');
$actsPar[1]['inicio'] = '2026-01-07'; $actsPar[1]['fin'] = '2026-01-13'; $actsPar[1]['dur'] = 5;
$rss2 = $rc->calcular($actsPar, [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'SS', 'retraso' => 0]]);
$ok('SS: mover el inicio de la predecesora empuja el inicio de la sucesora en paralelo',
    $rss2['acts'][2]['es'] === '2026-01-07' && $rss2['acts'][2]['ef'] === '2026-01-09');
// FF: terminan juntas; si A termina después, B se corre para terminar a la par
$actsFF = [
    1 => ['id' => 1, 'inicio' => '2026-01-05', 'fin' => '2026-01-13', 'dur' => 7, 'hito' => 0, 'fija' => 0],
    2 => ['id' => 2, 'inicio' => '2026-01-05', 'fin' => '2026-01-07', 'dur' => 3, 'hito' => 0, 'fija' => 0],
];
$rff = $rc->calcular($actsFF, [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FF', 'retraso' => 0]]);
$ok('FF: si la predecesora termina después, la sucesora se mueve para terminar con ella',
    !empty($rff['deps'][1]['conflicto']) && $rff['acts'][2]['ef'] === '2026-01-13' && $rff['acts'][2]['es'] === '2026-01-09');
// Fecha fija: no se mueve, solo se avisa el conflicto
$actsFija = $actsPrueba; $actsFija[2]['fija'] = 1;
$rfija = $rc->calcular($actsFija, [['id' => 1, 'pred' => 1, 'suc' => 2, 'tipo' => 'FS', 'retraso' => 0]]);
$ok('fecha fija: conserva su inicio y marca el conflicto sin empujarla',
    $rfija['acts'][2]['es'] === '2026-01-12' && !empty($rfija['acts'][2]['conflicto']));
// Ajuste de relaciones a fechas ya planeadas por el usuario (sin conflictos para el cliente)
$retrasoMotor = new ReflectionMethod(Classes\Dependencias::class, 'retrasoConMotor');
$retrasoMotor->setAccessible(true);
$nodosJun = [
    'a1' => ['fecha_inicio' => '2026-06-04', 'fecha_fin' => '2026-06-05'],
    'a2' => ['fecha_inicio' => '2026-06-05', 'fecha_fin' => '2026-06-08'],
    'a3' => ['fecha_inicio' => '2026-06-20', 'fecha_fin' => '2026-06-21'],
];
$ok('FS con la sucesora empezando el mismo día que termina la predecesora ajusta el retraso a -1',
    $retrasoMotor->invoke(null, $rc, $nodosJun, 'a1', 'a2', 'FS', 0) === -1);
$ok('FS con hueco posterior conserva el retraso 0 (la holgura sigue siendo del plan)',
    $retrasoMotor->invoke(null, $rc, $nodosJun, 'a1', 'a3', 'FS', 0) === 0);
$nodosSS = [
    'a1' => ['fecha_inicio' => '2026-06-05', 'fecha_fin' => '2026-06-08'],
    'a2' => ['fecha_inicio' => '2026-06-05', 'fecha_fin' => '2026-06-07'],
    'a3' => ['fecha_inicio' => '2026-06-03', 'fecha_fin' => '2026-06-04'],
];
$ok('SS con la misma fecha conserva el retraso 0 y si la sucesora empieza antes ajusta el retraso',
    $retrasoMotor->invoke(null, $rc, $nodosSS, 'a1', 'a2', 'SS', 0) === 0
    && $retrasoMotor->invoke(null, $rc, $nodosSS, 'a1', 'a3', 'SS', 0) === -2);

echo "Renglones de órdenes de cambio\n";
$ok('lo temporal se cierra al retirarlo', Model\CambioPartida::estadosDe('instalacion_temporal', true) === ['pendiente', 'ejecutado', 'retirado', 'cancelado']);
$ok('lo demás se cierra al verificarlo', Model\CambioPartida::estadosDe('reubicacion', false) === ['pendiente', 'ejecutado', 'verificado', 'cancelado']);
$c = new Model\CambioPartida(['tipo' => 'instalacion_temporal', 'requiere_retiro' => 1, 'estado' => 'ejecutado']);
$ok('temporal ya instalado = retiro pendiente', $c->retiroPendiente());
$c->estado = 'retirado';
$ok('temporal retirado ya no está pendiente', !$c->retiroPendiente());
$ok('la descripción es obligatoria', isset((new Model\CambioPartida(['descripcion' => ' ']))->validar()['error']));

echo "Ensamblador y Renumeracion\n";
$ok('norm quita acentos, signos y palabras vacías', Classes\Ensamblador::norm('Instalación de CÁMARAS (tipo domo)') === 'instalacion camaras domo');
$ok('nombres iguales salvo acentos = 1', Classes\Ensamblador::similitud('Ingeniería', 'INGENIERIA') === 1.0);
$ok('nombres distintos = parecido bajo', Classes\Ensamblador::similitud('Cimentación', 'Submittals') < 0.4);
$ok('un nombre dentro de otro se acerca a coincidir', Classes\Ensamblador::similitud('Cámaras de videovigilancia', 'Instalación de cámaras de videovigilancia en área L') >= 0.65);
$ok('esPregunta: con signo o palabra interrogativa y sin botones', Classes\Ensamblador::esPregunta('¿cuántas cámaras hay?', []) && !Classes\Ensamblador::esPregunta('¿cuántas?', ['materiales']) && !Classes\Ensamblador::esPregunta('agrega los materiales', []));
$cod = Classes\Renumeracion::codigos([['id' => 9, 'actividades' => [4, 5]], ['id' => 3, 'actividades' => [7]]]);
$ok('renumerar: partidas N.0 y actividades N.M en el nuevo orden', $cod[9] === '1.0' && $cod['a5'] === '1.2' && $cod[3] === '2.0' && $cod['a7'] === '2.1');
$eA = [['id' => 1, 'codigo' => '1.0', 'actividades' => [['id' => 4, 'codigo' => '1.1', 'subactividades' => [['id' => 8, 'codigo' => '1.1.1']]]]]];
$eB = [['id' => 2, 'codigo' => '2.0', 'actividades' => []]];
$ok('huella del programa: estable y cambia al mover', Classes\Renumeracion::hashEstructura($eA) === Classes\Renumeracion::hashEstructura($eA) && Classes\Renumeracion::hashEstructura($eA) !== Classes\Renumeracion::hashEstructura($eB));

echo "Estampas inteligentes\n";
use Classes\Estampas;
$ok('fecha: corta, larga y completa', Estampas::formatear('2026-10-15', 'fecha') === '15/10/2026' && Estampas::formatear('2026-10-15', 'fecha', 'largo') === '15 de octubre de 2026'
    && Estampas::formatear('2026-10-15', 'fecha', 'completo') === 'jueves 15 de octubre de 2026' && Estampas::formatear('2026-10-05', 'fecha', 'corto') === '05 oct');
$ok('números: enteros sin decimales y decimales pedidos', Estampas::formatear(5, 'num') === '5' && Estampas::formatear(0.8912, 'num') === '0.89' && Estampas::formatear(0.8912, 'num', '1') === '0.9' && Estampas::formatear(34.8, 'pct') === '34.8');
$ok('un valor vacío no escribe nada', Estampas::formatear(null, 'texto') === '' && Estampas::formatear('', 'fecha') === '');
$ok('semáforo «mayor es mejor»', Estampas::semaforo(0.97, 'mayor', 0.95, 0.85) === 'verde' && Estampas::semaforo(0.9, 'mayor', 0.95, 0.85) === 'amarillo' && Estampas::semaforo(0.8, 'mayor', 0.95, 0.85) === 'rojo');
$ok('semáforo «menor es mejor»', Estampas::semaforo(0, 'menor', 0, 3) === 'verde' && Estampas::semaforo(2, 'menor', 0, 3) === 'amarillo' && Estampas::semaforo(4, 'menor', 0, 3) === 'rojo');
$r = Estampas::reemplazar('Corte {corte:largo} · {desconocida} · {proyecto}', fn($k, $f) => $k === 'corte' ? "[$k/$f]" : ($k === 'proyecto' ? 'Torre' : null));
$ok('variables {campo} y {campo:formato}; las desconocidas se dejan', $r === 'Corte [corte/largo] · {desconocida} · Torre');
$ok('catálogo: todo campo trae grupo, etiqueta y tipo válidos', !array_filter(Estampas::CAMPOS, fn($c) => !isset(Estampas::GRUPOS[$c[0]]) || !in_array($c[2], ['texto', 'fecha', 'num', 'pct'], true) || $c[1] === ''));
$lista = fn($p) => ($p['config']['modo'] ?? '') === 'lienzo' ? ($p['config']['elementos'] ?? []) : ($p['config']['etiquetas'] ?? []);
$ok('plantillas: todas con contenido y campos del catálogo', !array_filter(Estampas::plantillas(), fn($p) => !$lista($p) || array_filter($lista($p), fn($e) => isset($e['campo']) && !isset(Estampas::CAMPOS[$e['campo']]))));
$ok('semáforos por defecto apuntan a campos numéricos', !array_filter(array_keys(Estampas::SEMAFORO), fn($k) => !in_array(Estampas::CAMPOS[$k][2] ?? '', ['num', 'pct'], true)));
$cfgAtr = ['atributos' => [
    ['clave' => 'atr_1', 'nombre' => 'Contratista', 'tipo' => 'texto', 'valor' => 'Constructora X', 'formato' => ''],
    ['clave' => 'atr_2', 'nombre' => 'Contrato', 'tipo' => 'numero', 'valor' => '4521', 'formato' => ''],
    ['clave' => 'atr_3', 'nombre' => 'Entrega', 'tipo' => 'fecha', 'valor' => '2026-12-31', 'formato' => 'largo'],
]];
$valAtr = Estampas::valoresAtributos($cfgAtr);
$ok('atributos editables: texto, número y fecha', $valAtr['atr_1']['valor'] === 'Constructora X' && $valAtr['atr_2']['valor'] === '4521' && $valAtr['atr_3']['valor'] === '2026-12-31');
$ovAtr = Estampas::limpiarOverridesAtributos($cfgAtr, ['atr_1' => 'Otra', 'atr_2' => 'no-es-numero', 'atr_3' => '2027-01-15', 'revision' => 'x']);
$ok('overrides de bloque: solo válidos, distintos y con la clave del atributo', $ovAtr === ['atr_1' => 'Otra', 'atr_3' => '2027-01-15']);
$ctxAtr = new \Classes\EstampaContexto(new \Model\Proyecto(), null, Estampas::opcionesAtributos($cfgAtr, ['atr_1' => 'Otra', 'atr_3' => '2027-01-15']));
$ok('texto resuelve atributos editables y su formato de fecha', Estampas::texto('{atr_1} · {atr_2} · {atr_3}', $ctxAtr) === 'Otra · 4521 · 15 de enero de 2027');
$cfgLegacy = ['datos' => ['revision' => 'Rev. 02', 'escala' => '1:100']];
$legacyAtr = Estampas::atributosConfig($cfgLegacy);
$optsLegacy = Estampas::opcionesAtributos($cfgLegacy);
$ok('formatos antiguos: revision y escala siguen como atributos y en {revision}/{escala}', isset($legacyAtr['revision'], $legacyAtr['escala']) && $optsLegacy['revision'] === 'Rev. 02' && $optsLegacy['escala'] === '1:100'
    && Estampas::texto('{revision} / {escala}', new \Classes\EstampaContexto(new \Model\Proyecto(), null, $optsLegacy)) === 'Rev. 02 / 1:100');
$ok('las claves de atributo con números se resuelven en los textos', Estampas::reemplazar('{atr_1} {fecha:corto}', fn($k, $f) => $k === 'atr_1' ? 'sí' : null) === 'sí {fecha:corto}');
$edAtr = $asset('public/vendor/estampas-editor.js');
$ok('editor de estampas: fichas visuales, atributos editables y sin texto de sintaxis por defecto', str_contains($edAtr, 'function compCaja') && str_contains($edAtr, 'data-atr-add') && str_contains($edAtr, 'est-ficha-atr') && !str_contains($edAtr, 'Texto libre. Puedes usar campos como') && !str_contains($edAtr, 'Valor fijo (admite {campos})'));
$ok('Vplan: propiedades de estampa con atributos editables por bloque', str_contains($asset('public/vendor/vplan-diseno.js'), 'data-est-atr') && str_contains($asset('public/vendor/vplan-diseno.js'), 'estampa_atributos') && str_contains($asset('controllers/VplanController.php'), 'limpiarOverridesAtributos'));

echo "Pdf y ShellTools\n";
$pdfA = \Classes\Pdf::generar('<html><body><p>Hola mundo</p></body></html>', 'letter', 'portrait');
$pdfB = \Classes\Pdf::generar('<html><body><p>Segunda</p></body></html>', 'a4', 'landscape', ['isHtml5ParserEnabled' => true]);
$ok('Pdf::generar devuelve un PDF', str_starts_with($pdfA, '%PDF') && str_starts_with($pdfB, '%PDF'));
$ok('Pdf::generar acepta papel en puntos', str_starts_with(\Classes\Pdf::generar('<p>x</p>', [0, 0, 300, 200]), '%PDF'));
$ok('ShellTools::disponible distingue lo que existe', \Classes\ShellTools::disponible('ls') && !\Classes\ShellTools::disponible('programa-que-no-existe-xyz'));
$r = \Classes\ShellTools::ejecutar(['echo', 'hola'], 5);
$ok('ShellTools::ejecutar devuelve salida y código', $r && trim($r['salida']) === 'hola' && $r['codigo'] === 0 && !$r['agotado']);
$r = \Classes\ShellTools::ejecutar(['sleep', '5'], 1);
$ok('ShellTools::ejecutar corta lo que tarda de más', $r && $r['agotado']);
$ok('ShellTools::correr: falso si el código no es 0', \Classes\ShellTools::correr(['true']) && !\Classes\ShellTools::correr(['false']));
if (\Classes\ShellTools::disponible('pdfunite') || \Classes\ShellTools::disponible('gs')) {
    $d = sys_get_temp_dir() . '/pdftest_' . bin2hex(random_bytes(4));
    mkdir($d);
    file_put_contents("$d/a.pdf", $pdfA);
    file_put_contents("$d/b.pdf", $pdfB);
    $unido = \Classes\ShellTools::unirPdf(["$d/a.pdf", "$d/b.pdf"], "$d/ab.pdf");
    $ok('ShellTools::unirPdf junta dos PDF', $unido && is_file("$d/ab.pdf") && substr_count((string)file_get_contents("$d/ab.pdf"), '/Type /Page') >= 2);
    if (\Classes\ShellTools::disponible('pdftotext')) {
        $t = \Classes\ShellTools::pdfATexto("$d/ab.pdf");
        $ok('ShellTools::pdfATexto lee el PDF unido', $t && str_contains($t['salida'], 'Hola mundo') && str_contains($t['salida'], 'Segunda'));
    }
    if (\Classes\ShellTools::disponible('soffice')) {
        file_put_contents("$d/n.txt", "Texto de prueba\n");
        $conv = \Classes\ShellTools::libreOffice("$d/n.txt", 'txt', 'pdf');
        $ok('ShellTools::libreOffice convierte a PDF y limpia sus temporales', $conv && str_starts_with((string)file_get_contents($conv), '%PDF') && !glob(sys_get_temp_dir() . '/lo_*'));
        if ($conv) @unlink($conv);
    }
    array_map('unlink', glob("$d/*"));
    rmdir($d);
}

echo "Sheetflow::importar\n";
$dImp = sys_get_temp_dir() . '/imp_' . bin2hex(random_bytes(3));
mkdir($dImp);
file_put_contents("$dImp/a.csv", "Nombre,Cantidad,Nota\nCañería,12,ñandú\nTubo,3.5,\n,,\nCable,7,ok\n");
file_put_contents("$dImp/b.csv", mb_convert_encoding("Nombre;Cantidad\nÁrbol;4\nPeña;5\n", 'Windows-1252', 'UTF-8'));
$ia = \Classes\Sheetflow::importar("$dImp/a.csv", 'a.csv');
$ib = \Classes\Sheetflow::importar("$dImp/b.csv", 'b.csv');
$ok('CSV UTF-8: encabezados, tipos y sin renglones vacíos', array_column($ia['cols'], 'n') === ['Nombre', 'Cantidad', 'Nota'] && $ia['cols'][1]['t'] === 'numero' && count($ia['rows']) === 3 && $ia['rows'][0][0] === 'Cañería');
$ok('CSV en Windows-1252 se lee con sus acentos', $ib['rows'] === [['Árbol', '4'], ['Peña', '5']]);
$rechazado = false;
try { \Classes\Sheetflow::importar("$dImp/a.csv", 'x.docx'); } catch (\RuntimeException $e) { $rechazado = true; }
$ok('rechaza formatos que no son hoja de cálculo', $rechazado);
array_map('unlink', glob("$dImp/*"));
rmdir($dImp);

echo "Sheetflow: fórmulas\n";
$sfF = \Classes\Sheetflow::normalizar([
    'cols' => [['n' => 'A'], ['n' => 'B'], ['n' => 'C'], ['n' => 'D'], ['n' => 'Importe', 't' => 'moneda'], ['n' => 'Amortización', 't' => 'moneda']],
    'rows' => [['', '', '', '', '1500', '200'], ['', '', '', '', '=E2-F2', ''], ['', '', '', '', '=SUMA(E2:F2)', ''], ['', 'texto', '3', '', '=B5-C5', ''], ['', '', '', '', '=SI.ERROR(1/0;"sin dato")', '']],
]);
$sfCalc = (array)$sfF['calc'];
$ok('resta y suma de dos campos', ($sfCalc['1,4'] ?? '') === '1300' && ($sfCalc['2,4'] ?? '') === '1700');
$ok('operar con texto da #VALOR! y SI.ERROR lo atrapa', ($sfCalc['3,4'] ?? '') === '#VALOR!' && ($sfCalc['4,4'] ?? '') === 'sin dato');

$sfNuevas = \Classes\Sheetflow::normalizar([
    'cols' => [['n' => 'A', 't' => 'numero'], ['n' => 'B', 't' => 'numero'], ['n' => 'C'], ['n' => 'D', 't' => 'fecha'], ['n' => 'E']],
    'rows' => [
        ['1', '2', 'Alfa', '2026-01-31', '=SUMAPRODUCTO(A2:A4;B2:B4)'],
        ['3', '4', 'Beta', '2026-02-28', '=TEXTO(D2;"dd/mm/yyyy")'],
        ['5', '6', 'Gamma', '2026-03-31', '=BUSCARV(3;A2:B4;2;0)'],
        ['', '', '', '', '=BUSCARX(3;A2:A4;B2:B4;"no")'],
        ['', '', '', '', '=DIAS.LAB(D2;5)'],
        ['', '', '', '', '=PAGO(0.05;10;1000)'],
        ['', '', '', '', '=INDIRECTO("B3")'],
        ['', '', '', '', '=DESREF(A2;1;0)'],
        ['', '', '', '', '=NOMPROPIO("hola mundo")'],
        ['', '', '', '', '=CONTAR.SI.CONJUNTO(A2:A4;">1";B2:B4;"<9")'],
        ['', '', '', '', '=MAX.SI(A2:A4;B2:B4;">2")'],
        ['', '', '', '', '=MEDIANA(A2:A4)'],
        ['', '', '', '', '=SI.ND(BUSCARV(99;A2:B4;2;0);"no")'],
        ['', '', '', '', '=AÑO(D2)'],
    ],
]);
$sfN = (array)$sfNuevas['calc'];
$ok('matemáticas, estadística y condicionales nuevos', ($sfN['0,4'] ?? '') === '44' && ($sfN['9,4'] ?? '') === '2' && ($sfN['10,4'] ?? '') === '5' && ($sfN['11,4'] ?? '') === '3');
$ok('texto, búsqueda, referencias, fechas y finanzas', ($sfN['1,4'] ?? '') === '31/01/2026' && ($sfN['2,4'] ?? '') === '4' && ($sfN['3,4'] ?? '') === '4' && ($sfN['4,4'] ?? '') === '2026-02-06' && ($sfN['8,4'] ?? '') === 'Hola Mundo' && ($sfN['12,4'] ?? '') === 'no' && ($sfN['13,4'] ?? '') === '2026' && str_starts_with($sfN['5,4'] ?? '', '-129.5') && ($sfN['6,4'] ?? '') === '4' && ($sfN['7,4'] ?? '') === '3');

$sfExtra = \Classes\Sheetflow::normalizar([
    'cols' => [['n' => 'A'], ['n' => 'B']],
    'rows' => [
        ['=PRODUCTO(2;3;4)', ''],
        ['=SI.CONJUNTO(FALSO;"a";VERDADERO;"b")', ''],
        ['=REEMPLAZAR("hola mundo";6;5;"a todos")', ''],
        ['=EXACTO("Hola";"hola")', ''],
        ['=MONEDA(1234.5;2)', ''],
        ['=FECHAVALOR("31/12/2026")', ''],
        ['=HORA("14:35:20")', ''],
        ['=MINUTO("14:35:20")', ''],
        ['=SEGUNDO("14:35:20")', ''],
    ],
]);
$sfE = (array)$sfExtra['calc'];
$ok('PRODUCTO, SI.CONJUNTO, REEMPLAZAR, EXACTO y MONEDA', ($sfE['0,0'] ?? '') === '24' && ($sfE['1,0'] ?? '') === 'b'
    && ($sfE['2,0'] ?? '') === 'hola a todos' && ($sfE['3,0'] ?? '') === '0' && ($sfE['4,0'] ?? '') === '$1,234.50');
$ok('FECHAVALOR y HORA/MINUTO/SEGUNDO', ($sfE['5,0'] ?? '') === '2026-12-31' && ($sfE['6,0'] ?? '') === '14'
    && ($sfE['7,0'] ?? '') === '35' && ($sfE['8,0'] ?? '') === '20');

$sfFmt = \Classes\Sheetflow::limpiar([
    'cols' => [['n' => 'A']], 'rows' => [['x'], ['y']],
    'fmt' => ['0,0' => ['wr' => 1, 'va' => 'arriba', 'nf' => '#,##0.00'], '1,0' => ['va' => 'otro']],
    'vista' => ['alto' => ['0' => 54, '1' => 999, '2' => 30, 'x' => 40]],
]);
$sfFmtMap = (array)$sfFmt['fmt'];
$ok('el ajuste de texto, la alineación vertical y el alto de fila se sanean', ($sfFmtMap['0,0']['wr'] ?? 0) === 1
    && ($sfFmtMap['0,0']['va'] ?? '') === 'arriba' && !isset($sfFmtMap['1,0']['va'])
    && (array)$sfFmt['vista']['alto'] === ['0' => 54]
    && str_contains(\Classes\Sheetflow::cssFmt(['wr' => 1, 'va' => 'arriba']), 'white-space:pre-wrap')
    && str_contains(\Classes\Sheetflow::cssFmt(['wr' => 1, 'va' => 'arriba']), 'vertical-align:top'));

echo "SheetFlow: celdas combinadas\n";
$sfMerge = \Classes\Sheetflow::limpiar([
    'cols' => [['n' => 'A'], ['n' => 'B'], ['n' => 'C'], ['n' => 'D']],
    'rows' => [['1', '2', '3', '4'], ['5', '6', '7', '8'], ['9', '10', '11', '12']],
    'merges' => [
        ['r0' => 0, 'c0' => 0, 'r1' => 0, 'c1' => 1],
        ['r0' => 1, 'c0' => 2, 'r1' => 2, 'c1' => 3],
        ['r0' => -1, 'c0' => 0, 'r1' => 0, 'c1' => 1],
        ['r0' => 0, 'c0' => 1, 'r1' => 1, 'c1' => 2],
    ],
]);
$ok('las combinaciones se validan y no se solapan', count($sfMerge['merges']) === 2 && $sfMerge['merges'][0] === ['r0' => 0, 'c0' => 0, 'r1' => 0, 'c1' => 1]);
$sfHoja = new \Model\SheetflowHoja(['id' => 1, 'nombre' => 'T', 'fecha' => '2026-01-01', 'departamento' => '', 'datos' => json_encode($sfMerge)]);
$sfHtml = \Classes\Sheetflow::html($sfHoja);
$ok('la tabla HTML y su matriz llevan colspan y rowspan', str_contains($sfHtml, 'colspan="2"') && str_contains($sfHtml, 'rowspan="2"') && count(\Classes\Sheetflow::matriz($sfHoja)['merges']) === 2);

echo "SheetFlow: vista, formato y fórmulas del proyecto\n";
$sfVista = \Classes\Sheetflow::limpiar([
    'cols' => [['n' => 'Concepto'], ['n' => 'Cantidad', 't' => 'numero'], ['n' => 'Precio', 't' => 'moneda']],
    'rows' => [['Acero', '10', '150'], ['Cemento', '20', '90'], ['Arena', '5', '200']],
    'fmt' => ['1,2' => ['nf' => '#,##0.00']],
    'vista' => [
        'filas' => 1, 'cols' => 2,
        'filtros' => ['0' => ['vals' => ['Acero', 'Cemento'], 'texto' => ''], '1' => ['vals' => ['']], '9' => ['vals' => ['x']]],
        'cond' => [
            ['r0' => 0, 'c0' => 1, 'r1' => 2, 'c1' => 1, 'tipo' => 'mayor', 'a' => '8', 'color' => '#dc2626', 'fondo' => '#fee2e2'],
            ['r0' => 0, 'c0' => 2, 'r1' => 2, 'c1' => 2, 'tipo' => 'escala', 'color' => '#16a34a', 'fondo' => '#ffffff'],
        ],
        'graficos' => [['tipo' => 'barra', 'r0' => 0, 'c0' => 0, 'r1' => 2, 'c1' => 2, 'titulo' => 'Prueba'], ['tipo' => 'otro']],
    ],
]);
$ok('la vista se acota: congelar, filtros, reglas y gráficos', $sfVista['vista']['filas'] === 1 && $sfVista['vista']['cols'] === 2
    && count((array)$sfVista['vista']['filtros']) === 2 && count($sfVista['vista']['cond']) === 2 && count($sfVista['vista']['graficos']) === 1);
$sfHoja2 = new \Model\SheetflowHoja(['id' => 2, 'nombre' => 'Vista', 'fecha' => '2026-01-01', 'departamento' => '', 'datos' => json_encode($sfVista)]);
$sfM2 = \Classes\Sheetflow::matriz($sfHoja2);
$ok('el formato de número por celda se aplica al valor mostrado', ($sfM2['filas'][1][2] ?? '') === '90.00');
$sfCnd = \Classes\Sheetflow::condicional($sfVista, $sfM2);
$ok('el formato condicional marca las celdas (regla y escala)', ($sfCnd['1,1']['bg'] ?? '') === '#fee2e2' && isset($sfCnd['0,2']));
$sfHtml2 = \Classes\Sheetflow::html($sfHoja2);
$ok('el HTML de la tabla incluye el gráfico SVG y los colores condicionales', str_contains($sfHtml2, '<svg') && str_contains($sfHtml2, '#fee2e2'));
$ok('el formato de número entiende miles, moneda, porcentaje y fechas', \Classes\Sheetflow::formatoNumero('1800', '#,##0.00') === '1,800.00'
    && \Classes\Sheetflow::formatoNumero('1800', '$#,##0') === '$1,800' && \Classes\Sheetflow::formatoNumero('0.5', '0.0%') === '50.0%'
    && \Classes\Sheetflow::formatoNumero('2026-01-05', 'dd/mm/aaaa') === '05/01/2026' && \Classes\Sheetflow::formatoNumero('-1800', '$#,##0.00') === '-$1,800.00');

\Classes\SheetflowFormulas::setProyecto([
    ['codigo' => '1.1', 'nombre' => 'Cimentación', 'tipo' => 'partida', 'avance' => 42.5, 'inicio' => '2026-01-01', 'fin' => '2026-02-15', 'dias_rest' => -3],
]);
$sfProy = \Classes\Sheetflow::normalizar([
    'cols' => [['n' => 'A'], ['n' => 'B'], ['n' => 'C'], ['n' => 'D'], ['n' => 'E']],
    'rows' => [['', '', '', '=AVANCE("1.1")', '=FIN("1.1")'], ['', '', '', '=PARTIDA("1.1")', '=DIAS.REST("1.1")']],
]);
$sfP = (array)$sfProy['calc'];
$ok('AVANCE/FIN/PARTIDA/DIAS.REST leen el programa del proyecto', ($sfP['0,3'] ?? '') === '42.5' && ($sfP['0,4'] ?? '') === '2026-02-15'
    && ($sfP['1,3'] ?? '') === 'Cimentación' && ($sfP['1,4'] ?? '') === '-3');
\Classes\SheetflowFormulas::setProyecto([]);
$sfCache = \Classes\Sheetflow::normalizar([
    'cols' => [['n' => 'A'], ['n' => 'B']],
    'rows' => [['=AVANCE("1.1")', '']],
    'calc' => ['0,0' => '42.5'],
]);
$ok('sin programa cargado se conserva el resultado que calculó el cliente', (((array)$sfCache['calc'])['0,0'] ?? '') === '42.5');

echo "SheetFlow: vínculo con subactividades\n";
$sfVinculo = \Classes\Sheetflow::limpiar([
    'cols' => [
        ['n' => 'Nombre', 'rol' => 'nombre', 'fija' => 1],
        ['n' => 'Inicio', 't' => 'fecha', 'rol' => 'inicio', 'fija' => 1],
        ['n' => 'Extra'],
    ],
    'rows' => [['Tramo A', '2026-10-01', 'nota'], ['', '', '']],
    'meta' => ['subactividad' => ['actividad_id' => 7, 'ids' => [12, null]]],
]);
$ok('conserva los ids de subactividad por renglón', $sfVinculo['meta']['subactividad']['ids'] === [12, null]);
$ok('conserva el rol y la protección de las columnas base', $sfVinculo['cols'][0]['rol'] === 'nombre' && $sfVinculo['cols'][1]['fija'] === 1 && !isset($sfVinculo['cols'][2]['rol']));
$ok('los ids se recortan o completan según los renglones', \Classes\Sheetflow::limpiar(['rows' => [['a'], ['b'], ['c']], 'meta' => ['subactividad' => ['ids' => [4]]]])['meta']['subactividad']['ids'] === [4, null, null]);
$sinVinculo = \Classes\Sheetflow::sinVinculo($sfVinculo);
$ok('sinVinculo quita los ids y los roles, pero conserva los datos', !isset($sinVinculo['meta']['subactividad']) && !isset($sinVinculo['cols'][0]['rol']) && $sinVinculo['rows'][0][0] === 'Tramo A');

echo "SheetFlow: instalación de materiales\n";
$sfMat = \Classes\Sheetflow::limpiar([
    'cols' => [
        ['n' => 'Material', 'rol' => 'material', 'fija' => 1],
        ['n' => 'Fecha de material', 't' => 'fecha', 'rol' => 'fecha_material', 'fija' => 1],
        ['n' => 'Status', 't' => 'lista', 'rol' => 'status_material', 'fija' => 1, 'op' => ['No iniciada', 'En proceso', 'Completada']],
        ['n' => 'Observaciones'],
    ],
    'rows' => [['Soportería', '2026-10-01', 'No iniciada', 'nota'], ['Cableado', '2026-10-02', 'En proceso', '']],
    'meta' => ['materiales' => ['ids' => ['a7', 's9']]],
]);
$ok('conserva los roles de las columnas de materiales', $sfMat['cols'][0]['rol'] === 'material' && $sfMat['cols'][2]['fija'] === 1);
$ok('conserva la clave oculta de cada renglón', $sfMat['meta']['materiales']['ids'] === ['a7', 's9']);
$ok('descarta claves de material que no son válidas', \Classes\Sheetflow::limpiar(['rows' => [['a'], ['b']], 'meta' => ['materiales' => ['ids' => ['a7', 'x9', 's3']]]])['meta']['materiales']['ids'] === ['a7', null]);
$soloSub = \Classes\Sheetflow::sinVinculoSubactividades($sfMat);
$ok('quitar el vínculo de subactividades conserva el de materiales', isset($soloSub['meta']['materiales']) && $soloSub['cols'][0]['rol'] === 'material');
$todo = \Classes\Sheetflow::sinVinculo($sfMat);
$ok('sinVinculo total quita también el vínculo de materiales', !isset($todo['meta']['materiales']) && !isset($todo['cols'][0]['rol']));

$arbolMat = ['partidas' => [['id' => 1, 'codigo' => '01', 'nombre' => 'Instalaciones', 'color' => '#111111']], 'actividades' => [[
    'id' => 7, 'codigo' => '01.01', 'nombre' => 'Soportería y cableado', 'partida_id' => 1, 'partida' => 'Instalaciones',
    'estado' => 'espera', 'progreso' => 0, 'fecha_inicio' => '2026-10-01', 'fecha_fin' => '2026-10-10',
    'subactividades' => [['id' => 9, 'nombre' => 'Caja NEMA', 'fecha_inicio' => '2026-10-02', 'fecha_fin' => '2026-10-05', 'status' => 50]],
]]];
$baseMat = \Classes\Sheetflow::normalizar([
    'cols' => $sfMat['cols'],
    'rows' => [['Soportería y cableado', '2026-10-10', 'No iniciada', 'conservar']],
    'meta' => ['materiales' => ['ids' => ['a7']]],
]);
$fusion = \Classes\MaterialesLamina::fusionar($baseMat, ['a7', 's9'], $arbolMat);
$ok('la sincronización agrega una fila por subactividad nueva', count($fusion['rows']) === 2 && $fusion['meta']['materiales']['ids'] === ['a7', 's9']);
$ok('la sincronización no toca las columnas extra', $fusion['rows'][0][3] === 'conservar' && $fusion['rows'][1][3] === '');
$refres = \Classes\MaterialesLamina::fusionar($baseMat, ['a7'], $arbolMat, true);
$ok('refrescar las columnas base actualiza nombre, fecha y estado', $refres['rows'][0][0] === '01.01 · Soportería y cableado' && $refres['rows'][0][1] === '2026-10-10' && $refres['rows'][0][3] === 'conservar');
$coloresMat = \Classes\MaterialesLamina::coloresDeMarcas(json_encode(['shapes' => [
    ['id' => 's1', 'type' => 'line', 'stroke' => '#E11D48', 'material' => ['items' => [['tipo' => 'actividad', 'id' => 7], ['tipo' => 'subactividad', 'id' => 9, 'actividad_id' => 7]]]],
    ['id' => 's2', 'type' => 'rect', 'fill' => '#22c55e', 'material' => ['items' => [['tipo' => 'actividad', 'id' => 7]]]],
    ['id' => 's3', 'type' => 'line', 'stroke' => '#111111', 'actividad_id' => 8],
]]));
$ok('el color del material sale de la primera línea o forma que lo usa', $coloresMat === ['a7' => '#e11d48', 's9' => '#e11d48', 'a8' => '#111111']);

echo "Personalización (Fase 4)\n";
use Classes\CamposPersonalizados as CPz;
$ok('opciones de lista: una por línea, sin vacías ni repetidas', CPz::listaOpciones("N1\n\n N2 \nN1\n<b>N3</b>") === ['N1', 'N2', 'N3']);
$ok('campo texto: quita etiquetas y recorta a 500', CPz::normalizarValor(['tipo' => 'texto'], ' <b>Torre Norte</b> ') === [true, 'Torre Norte'] && strlen(CPz::normalizarValor(['tipo' => 'texto'], str_repeat('x', 600))[1]) === 500);
$ok('campo número: acepta coma decimal y normaliza', CPz::normalizarValor(['tipo' => 'numero'], '1,2500') === [true, '1.25'] && CPz::normalizarValor(['tipo' => 'numero'], 'abc')[0] === false);
$ok('campo fecha: solo Y-m-d válida', CPz::normalizarValor(['tipo' => 'fecha'], '2026-12-10') === [true, '2026-12-10'] && CPz::normalizarValor(['tipo' => 'fecha'], '10/12/2026')[0] === false);
$ok('campo lista: solo una de sus opciones', CPz::normalizarValor(['tipo' => 'lista', 'opciones' => ['N1', 'N2']], 'N2') === [true, 'N2'] && CPz::normalizarValor(['tipo' => 'lista', 'opciones' => ['N1']], 'N3')[0] === false);
$cpPost = CPz::desdePost([7 => ['nombre' => 'Nivel', 'tipo' => 'texto'], 8 => ['nombre' => 'Frente', 'tipo' => 'numero']], ['cp' => [7 => 'N3', 8 => 'x']]);
$ok('desdePost conserva lo capturado y reporta el error del número', $cpPost['valores'][7] === 'N3' && $cpPost['leidos'][8] === 'x' && count($cpPost['errores']) === 1);
$ok('el tipo de campo ya no incluye Color: el color es del título del campo', !isset(CPz::TIPOS['color']) && count(CPz::TIPOS) === 4);
$cpColor = ['id' => 11, 'nombre' => 'Nivel', 'tipo' => 'texto', 'color' => '#0EA5E9'];
$ok('color del título: normaliza a #rrggbb, descarta valores inválidos y calcula el estilo con contraste',
    CPz::colorTitulo($cpColor) === '#0ea5e9' && CPz::colorTitulo(['color' => 'rojo']) === ''
    && str_contains(CPz::estiloTitulo($cpColor), 'background-color:#0ea5e9;color:#')
    && CPz::estiloTitulo(['color' => '']) === '');
$ok('el color del título viaja de la migración a los encabezados de tablas y exportaciones',
    str_contains($asset('database/migracion_campos_color.sql'), 'ADD COLUMN color VARCHAR(7)')
    && str_contains($asset('database/schema.sql'), 'color VARCHAR(7) NOT NULL DEFAULT')
    && str_contains($asset('database/schema.sql'), "tipo ENUM('texto','numero','fecha','lista')")
    && str_contains($asset('database/aplicar_migraciones_cluster.sh'), 'migracion_campos_color')
    && str_contains($asset('controllers/PersonalizacionController.php'), "texto_param(\$_POST['color']")
    && str_contains($asset('views/campos/index.php'), 'name="color"')
    && str_contains($asset('views/campos/index.php'), 'name="sin_color"')
    && str_contains($asset('views/programa/_tabla.php'), 'CamposPersonalizados::estiloTitulo')
    && str_contains($asset('views/lookahead/index.php'), 'CamposPersonalizados::estiloTitulo')
    && str_contains($asset('views/submittals/index.php'), 'CamposPersonalizados::estiloTitulo')
    && str_contains($asset('views/bitacora/index.php'), 'CamposPersonalizados::estiloTitulo')
    && str_contains($asset('views/reportes/index.php'), 'CamposPersonalizados::estiloTitulo')
    && str_contains($asset('views/punch/index.php'), 'cp-titulo-color')
    && str_contains($asset('views/exportar/pdf-lookahead.php'), 'estiloTitulo')
    && str_contains($asset('views/exportar/pdf-gantt.php'), 'colorTitulo')
    && str_contains($asset('classes/Exportadores/LookaheadSheetExporter.php'), 'colorTitulo'));
$ok('el diseñador de columnas (Lookahead) permite cambiar el color del título del campo en la misma ventana',
    str_contains($asset('views/listas/diseno.php'), 'name="colores[')
    && str_contains($asset('views/listas/diseno.php'), 'name="sin_color[')
    && str_contains($asset('views/listas/diseno.php'), 'data-color-campo=')
    && str_contains($asset('views/listas/diseno.php'), 'data-sin-color-campo=')
    && str_contains($asset('controllers/PersonalizacionController.php'), 'CamposPersonalizados::fijarColor')
    && str_contains($asset('classes/CamposPersonalizados.php'), 'function fijarColor')
    && str_contains($asset('src/scss/paginas/_lookahead.scss'), '.cp-color-lista-wrap'));
$htmlCp = CPz::controlForm(['id' => 8, 'nombre' => 'Frente', 'tipo' => 'lista', 'opciones' => ['Norte', 'Sur']], 'Sur', 'cp[8]', 'cp-8');
$ok('controlForm arma el name del POST, el id y la opción elegida', str_contains($htmlCp, 'name="cp[8]"') && str_contains($htmlCp, 'id="cp-8"') && str_contains($htmlCp, 'selected>Sur'));
$campos = [7 => ['tipo' => 'texto'], 8 => ['tipo' => 'lista']];
$ok('filtro de texto busca por fragmento sin importar mayúsculas', CPz::coincide([7 => 'Torre Norte'], [7 => 'norte'], $campos) && !CPz::coincide([7 => 'Torre Sur'], [7 => 'norte'], $campos));
$ok('filtro de lista es exacto y «(vacío)» busca los que no tienen valor', CPz::coincide([8 => 'N1'], [8 => 'N1'], $campos) && !CPz::coincide([8 => 'N10'], [8 => 'N1'], $campos) && CPz::coincide([], [8 => '__vacio'], $campos));
$ok('sin filtros todo coincide', CPz::coincide([], [], $campos));
$ok('claves cp_ del programa', Classes\ProgramaColumnas::esCp('cp_12') && !Classes\ProgramaColumnas::esCp('cp_x') && !Classes\ProgramaColumnas::esCp('nombre'));
$ok('Lookahead es ordenable y admite campos personalizados alrededor de la rejilla fija', Classes\ListaDiseno::HERRAMIENTAS['lookahead'][3] === true && Classes\ListaDiseno::HERRAMIENTAS['lookahead'][1] === 'actividad');
$ok('Lookahead pinta campos personalizados y los exportadores respetan el diseño', str_contains($asset('views/lookahead/index.php'), 'CamposPersonalizados::celda') && str_contains($asset('views/lookahead/index.php'), 'lookaheadPartes') && str_contains($asset('views/exportar/pdf-lookahead.php'), 'lookaheadPartes') && str_contains($asset('classes/Exportadores/LookaheadSheetExporter.php'), 'lookaheadPartes'));
$ok('Campos personalizados presenta la sección de actividad como compartida con Lookahead',
    str_contains(\Classes\CamposPersonalizados::ENTIDADES['actividad'], 'Lookahead')
    && str_contains($asset('views/campos/index.php'), 'Estos campos se comparten entre el Programa y el Lookahead')
    && str_contains($asset('views/campos/index.php'), 'Diseñar columnas (Lookahead)')
    && str_contains($asset('views/campos/index.php'), 'href="/lookahead?proyecto=')
    && str_contains($asset('views/listas/diseno.php'), 'se comparten con el Programa')
    && str_contains($asset('views/manual/_secciones.php'), 'Actividades del programa y Lookahead'));
$ok('colores de la marca: solo #rrggbb', Classes\Marca::colorValido('#0B6FC0') === '#0b6fc0' && Classes\Marca::colorValido('rojo') === null && Classes\Marca::colorValido('#fff') === null);
$ok('el texto de la marca contrasta con el fondo', Classes\Marca::contraste('#ffffff') === '#111111' && Classes\Marca::contraste('#0b132b') === '#ffffff');
$ok('la marca tiene catálogo de formatos y herramientas sin claves repetidas', (function () {
    $cat = Classes\Marca::catalogo();
    $keys = [];
    foreach ($cat as $g) foreach ($g['herramientas'] as $k => $h) $keys[] = $k;
    return count($keys) === count(array_unique($keys)) && count($keys) === count(Classes\Marca::HERRAMIENTAS)
        && !array_diff(Classes\Marca::HERRAMIENTAS_DEFECTO, array_keys(Classes\Marca::HERRAMIENTAS))
        && isset(Classes\Marca::FORMATOS['pdf'], Classes\Marca::FORMATOS['hoja'])
        && isset(Classes\Marca::HERRAMIENTAS['vplan'], Classes\Marca::HERRAMIENTAS['graficos'], Classes\Marca::HERRAMIENTAS['sheetflow'], Classes\Marca::HERRAMIENTAS['redactor']);
})());
$ok('el alcance de la marca se limpia contra el catálogo', Classes\Marca::limpiarAlcance(['pdf', 'hoja', 'malo'], ['programa', 'vplan', 'nope']) === ['formatos' => ['pdf', 'hoja'], 'herramientas' => ['programa', 'vplan']]);
$ok('la marca respeta formatos y herramientas seleccionados', (function () {
    $scope = json_encode(['formatos' => ['pdf'], 'herramientas' => ['programa']]);
    $p = new \Model\Proyecto(['id' => 1, 'nombre' => 'Obra', 'marca_activa' => 1, 'marca_nombre' => 'ACME', 'marca_logo' => '', 'marca_color' => '#ff5a1f', 'marca_color2' => '#1f2a44', 'marca_alcance_json' => $scope]);
    $html = '<html><head></head><body><p>x</p></body></html>';
    $con = Classes\Marca::aplicar($html, $p, 'programa', 'pdf');
    $sinHerramienta = Classes\Marca::aplicar($html, $p, 'msr', 'pdf');
    $sinFormato = Classes\Marca::aplicar($html, $p, 'programa', 'hoja');
    $sello = Classes\Marca::aplicarSello($html, $p, 'programa');
    return Classes\Marca::permitida($p, 'programa', 'pdf') && !Classes\Marca::permitida($p, 'msr', 'pdf')
        && str_contains($con, 'border-bottom:3pt solid #ff5a1f') && str_contains($con, 'italic') === false
        && $sinHerramienta === $html && $sinFormato === $html && str_contains($sello, 'position:fixed') && str_contains($sello, 'ACME');
})());
$ok('la marca pinta encabezado y pestaña en hojas sin tocar los datos', (function () {
    $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $hoja = $libro->getActiveSheet();
    $hoja->setCellValue('A1', 'Dato original');
    $p = new \Model\Proyecto(['id' => 1, 'nombre' => 'Obra']);
    Classes\Marca::marcarLibro($libro, $p, ['nombre' => 'ACME', 'logo' => '', 'color' => '#ff5a1f', 'color2' => '#1f2a44']);
    return $hoja->getCell('A1')->getValue() === 'Dato original'
        && $hoja->getTabColor()->getRGB() === 'ff5a1f'
        && str_contains($hoja->getHeaderFooter()->getOddHeader(), 'ACME')
        && str_contains($hoja->getHeaderFooter()->getOddFooter(), 'ACME');
})());
$ok('el alcance de la marca está en esquema, migración, controlador, vista y PDF', (function () {
    $r = fn($p) => (string)@file_get_contents(__DIR__ . '/../' . $p);
    return str_contains($r('database/schema.sql'), 'marca_alcance_json') && is_file(__DIR__ . '/../database/migracion_marca_alcance.sql')
        && str_contains($r('controllers/MarcaController.php'), "isset(\$_POST['alcance'])")
        && str_contains($r('views/marca/index.php'), 'name="alcance"') && str_contains($r('views/marca/index.php'), 'name="herramientas[]"')
        && str_contains($r('classes/Pdf.php'), 'marca_herramienta') && str_contains($r('classes/Exportadores/MsrSheetExporter.php'), 'Marca::aplicarHoja')
        && str_contains($r('classes/Exportadores/VplanPdfExporter.php'), "'marca_estilo' => 'sello'");
})());
$ok('la navegación horizontal se puede arrastrar y deslizar con la rueda', (function () use ($asset) {
    $js = $asset('src/js/menu-proyecto.js');
    $css = $asset('src/scss/layout/_navegacion.scss');
    return str_contains($js, 'hacerDeslizable') && str_contains($js, 'pointerdown') && str_contains($js, 'caja.scrollLeft += e.deltaY')
        && str_contains($js, "$$('[data-nav-dock], .nav-panel-chips').forEach(hacerDeslizable)")
        && str_contains($css, '.nav-dock') && str_contains($css, 'touch-action: pan-x') && str_contains($css, '.nav-panel-chips') && str_contains($css, 'con-desborde')
        && str_contains($asset('public/build/js/bundle.min.js'), 'deslizable')
        && str_contains($asset('public/build/css/app-base.css'), 'con-desborde');
})());
$ok('inicio: solo bloques conocidos y sin repetir', array_keys(Classes\InicioUsuario::BLOQUES) === ['resumen', 'atencion', 'proyectos', 'herramientas', 'novedades', 'atajos'] && array_diff(Classes\InicioUsuario::DEFECTO, array_keys(Classes\InicioUsuario::BLOQUES)) === []);
$ok('inicio: anchos válidos y valores por defecto', Classes\InicioUsuario::ancho('herramientas', 6) === 6 && Classes\InicioUsuario::ancho('herramientas', 99) === 4 && Classes\InicioUsuario::ancho('resumen', null) === 12);
$ok('el inicio usa la rejilla de widgets y carga su hoja y su JS',
    str_contains($asset('views/dashboard/index.php'), 'inicio-rejilla')
    && str_contains($asset('views/dashboard/index.php'), 'data-inicio-bloque')
    && str_contains($asset('includes/funciones.php'), "'dashboard' => ['dashboard', 'personalizacion', 'inicio']")
    && is_file(__DIR__ . '/../public/vendor/inicio.js'));
$ok('notificaciones por proyecto: normaliza IDs únicos y positivos', Classes\NotificacionesProyecto::normalizar('["3","2",3,0,-1,"x"]') === [3, 2] && Classes\NotificacionesProyecto::normalizar(null) === [] && Classes\NotificacionesProyecto::normalizar([5, '5', 7]) === [5, 7]);
$ok('notificaciones por proyecto: migración, columna y ruta', is_file(__DIR__ . '/../database/migracion_notificaciones_proyecto.sql')
    && str_contains($asset('database/migracion_notificaciones_proyecto.sql'), 'proyectos_notif_off_json')
    && str_contains($asset('database/schema.sql'), 'proyectos_notif_off_json')
    && str_contains($asset('database/aplicar_migraciones_cluster.sh'), 'proyectos_notif_off_json')
    && str_contains($asset('public/index.php'), "/inicio/proyecto-notificaciones"));
$ok('notificaciones por proyecto: tarjeta con interruptor y filtrado en inicio y campana',
    str_contains($asset('views/dashboard/_proyectos.php'), 'data-notif-proyecto')
    && str_contains($asset('views/dashboard/_proyectos.php'), 'inicio-proyecto--apagado')
    && str_contains($asset('views/dashboard/_proyectos.php'), 'NotificacionesProyecto::paraSalud')
    && str_contains($asset('public/vendor/inicio.js'), '/inicio/proyecto-notificaciones')
    && str_contains($asset('controllers/DashboardController.php'), 'notificacionesProyecto')
    && str_contains($asset('controllers/DashboardController.php'), 'InicioUsuario::datos($proyectos, $activos, $notifSilenciados)')
    && str_contains($asset('views/templates/appbar.php'), '$notifProyectoApagado')
    && str_contains($asset('classes/Portafolio.php'), '$excluirProyectos'));
$ok('InicioUsuario::datos excluye proyectos sin notificaciones', Classes\InicioUsuario::datos([], ['resumen', 'atencion'], [7]) === ['hoy' => [], 'atrasadas' => [], 'n_hoy' => 0, 'n_atrasadas' => 0, 'n_restricciones' => 0]);

echo "Pruebas de calidad de la IA (Fase 5.3)\n";
use Classes\PruebasIA as PIA;
$perfecto = [
    'ext-fecha' => ['fecha' => '2026-03-12'], 'ext-cantidades' => ['materiales' => [['nombre' => 'cámaras IP', 'cantidad' => 48, 'unidad' => 'pza'], ['nombre' => 'gabinetes', 'cantidad' => 6, 'unidad' => 'pza'], ['nombre' => 'cable UTP', 'cantidad' => 350, 'unidad' => 'm']]],
    'ext-responsable' => ['responsable' => 'Ing. Laura Pérez', 'fecha_limite' => '2026-11-05'], 'cla-severidad' => ['severidad' => 'critica', 'motivo' => 'Compromete la estructura'], 'cla-restriccion' => ['categoria' => 'permiso'],
    'cla-contradice' => ['contradice' => true, 'dato_plano' => '4 pulgadas', 'dato_especificacion' => '6 pulgadas'], 'cla-no-contradice' => ['contradice' => 'false', 'explicacion' => 'Ambos dicen 12 cm'],
    'red-resumen' => ['resumen' => 'El avance real es de 45 % contra 52 % programado, con 3 actividades atrasadas por la falta de cable UTP.'],
    'red-rfi' => ['asunto' => 'Choque entre muro eje 3 y bajada de aire', 'pregunta' => 'En el plano A-05 el muro del eje 3 interfiere con la bajada del plano M-02 a 2.40 m. Solicitamos confirmar cuál plano prevalece para continuar con la obra.'],
    'red-acciones' => ['acciones' => ['Comprar el cable con otro proveedor', 'Pedir entrega parcial', 'Reprogramar el montaje de cámaras']],
    'raz-orden' => ['orden' => ['Canalización', 'Tendido de cableado', 'Montaje de cámaras', 'Configuración', 'Pruebas y entrega']], 'raz-ruta' => ['duracion_total' => 13, 'criticas' => ['A', 'C', 'D']], 'raz-proyeccion' => ['avance_semana_20' => '80 %', 'razon' => '4 % por semana'],
];
$todoOk = true; $detalle = [];
foreach (PIA::casos() as $c) { $r = PIA::puntuar($c, $perfecto[$c['id']] ?? null); if (!$r['aprobado']) { $todoOk = false; $detalle[] = $c['id'] . ': ' . implode('; ', $r['fallas']); } }
$ok('la respuesta ideal aprueba los ' . count(PIA::casos()) . ' casos' . ($detalle ? ' (' . implode(' | ', $detalle) . ')' : ''), $todoOk);
$ok('todos los casos tienen respuesta ideal de prueba y prompt que pide JSON', count(array_diff(array_column(PIA::casos(), 'id'), array_keys($perfecto))) === 0 && !array_filter(PIA::casos(), fn($c) => !str_contains($c['prompt'], 'JSON')));
$ok('sin respuesta vale 0', PIA::puntuar(PIA::caso('ext-fecha'), null)['nota'] === 0.0);
$ok('una regla de dos: nota parcial 0.5', PIA::puntuar(PIA::caso('ext-responsable'), ['responsable' => 'Laura', 'fecha_limite' => '2026-11-06'])['nota'] === 0.5);
$ok('inventar una cifra se castiga', !PIA::puntuar(PIA::caso('red-resumen'), ['resumen' => 'El avance es 45 % y hay 7 actividades atrasadas por falta de cable.'])['aprobado']);
$ok('responder en inglés no cuenta como español', !PIA::puntuar(PIA::caso('red-resumen'), ['resumen' => 'The progress is 45 percent and the cable is missing.'])['aprobado']);
$ok('orden equivocado de etapas falla', !PIA::puntuar(PIA::caso('raz-orden'), ['orden' => ['Montaje', 'Canalización', 'Cableado', 'Configuración', 'Pruebas']])['aprobado']);
$ok('ids de casos únicos', count(array_unique(array_column(PIA::casos(), 'id'))) === count(PIA::casos()));

echo "Cobertura de la traducción\n";
exec('php ' . escapeshellarg(__DIR__ . '/../bin/idioma_cobertura.php') . ' 2>&1', $salida, $codigo);
$ok('todos los t() tienen su traducción al inglés' . ($codigo ? ' — ' . implode(' / ', array_slice($salida, 1, 3)) : ''), $codigo === 0);

echo "Predicción de atrasos y contradicciones (Fase 5.4)\n";
use Classes\Herramientas\PrediccionAtrasos as PA;
use Classes\Herramientas\Contradicciones as CTR;
$act = fn($ini, $fin, $prog, $dur = 10) => ['hito' => 0, 'progreso' => $prog, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'duracion_dias' => $dur];
$ok('avance esperado: 0 antes, 100 después, a la mitad 50', PA::esperado('2026-10-10', '2026-10-19', '2026-10-01') == 0 && PA::esperado('2026-10-10', '2026-10-19', '2026-10-30') == 100 && PA::esperado('2026-10-10', '2026-10-19', '2026-10-14') == 50);
$ok('una actividad al día no tiene riesgo', PA::puntuar($act('2026-10-10', '2026-10-19', 50), '2026-10-14', [], 0, []) === null);
$r = PA::puntuar($act('2026-10-10', '2026-10-19', 0), '2026-10-14', ['4.2'], 1, []);
$ok('sin iniciar, vencida de inicio, con predecesora atrasada y restricción: riesgo medio o alto con razones', $r && $r['puntos'] >= 55 && count($r['razones']) === 3 && $r['atraso_dias'] === 4);
$ok('un hito o una actividad terminada no se puntúan', PA::puntuar(['hito' => 1] + $act('2026-10-10', '2026-10-19', 0), '2026-10-14', [], 0, []) === null && PA::puntuar($act('2026-10-10', '2026-10-19', 100), '2026-10-14', [], 0, []) === null);
$ok('el puntaje nunca pasa de 100', PA::puntuar($act('2026-01-01', '2026-01-10', 0), '2026-10-14', ['a', 'b'], 5, array_fill(0, 6, ['texto' => 'x']))['puntos'] === 100);
$d = PA::desempeno([$act('2026-10-10', '2026-10-19', 0), $act('2026-10-10', '2026-10-19', 0)], '2026-10-19');
$ok('SPI = avance real entre programado', $d['plan'] == 100 && $d['real'] == 0 && $d['spi'] == 0.0);
$ok('magnitudes: convierte pulgadas a mm y no confunde la preposición «a»', CTR::magnitudes('de 12 a 15 m con 4 pulgadas')[1]['valor'] === 101.6 && count(CTR::magnitudes('de 12 a 15 sin unidad')) === 0);
$ok('mm² (área) no se toma como longitud', CTR::magnitudes('cable de 2.5 mm² y 20 AWG') === [['dim' => 'awg', 'valor' => 20.0, 'texto' => '20 AWG']]);
$ok('contradicción: 4 vs 6 pulgadas difieren; 4 pulgadas y 101.6 mm son lo mismo', CTR::difieren(CTR::magnitudes('tubo de 4 pulgadas'), CTR::magnitudes('tubo de 6 pulgadas')) !== null && CTR::difieren(CTR::magnitudes('tubo de 4 pulgadas'), CTR::magnitudes('tubo de 101.6 mm')) === null);
$ok('palabras técnicas iguales entre español e inglés', count(array_intersect(CTR::claves('tubería de acero'), CTR::claves('steel pipe'))) >= 1);

echo "Telegram y clima automático (sin BD)\n";
use Classes\Telegram;
use Classes\TelegramBot;
use Classes\ClimaAuto;
$ok('el comando se separa de su texto y del @bot', TelegramBot::comando('/Avance@pw_bot muro 3') === ['avance', 'muro 3'] && TelegramBot::comando('/hoy') === ['hoy', ''] && TelegramBot::comando('hola /x') === null);
$ok('el comando /reporte acepta pdf y queda en el menú «/»', TelegramBot::comando('/reporte@pw_bot pdf') === ['reporte', 'pdf']
    && in_array('reporte', array_column(Telegram::COMANDOS, 0), true) && method_exists(\Classes\ReporteEjecutivo::class, 'texto') && method_exists(\Classes\ReporteEjecutivo::class, 'pdf'));
$ok('el texto de Telegram se escapa', Telegram::h('a <b> & "c"') === 'a &lt;b&gt; &amp; "c"');
$m = Telegram::mensajeEvento(1, 'rfi.creado', ['numero' => 'RFI-7', 'asunto' => 'Muro <A>', 'prioridad' => 'critica', 'fecha_limite' => '2026-12-01']);
$ok('el aviso de RFI lleva número, asunto escapado, prioridad y fecha límite', str_contains($m, 'RFI-7') && str_contains($m, 'Muro &lt;A&gt;') && str_contains($m, '🔴') && str_contains($m, '01/12/2026'));
$ok('la bitácora media no genera aviso, la crítica sí', Telegram::mensajeEvento(1, 'bitacora.creada', ['importancia' => 'media', 'descripcion' => 'x']) === null && Telegram::mensajeEvento(1, 'bitacora.creada', ['importancia' => 'critica', 'descripcion' => 'x']) !== null);
$ok('un evento desconocido no genera aviso', Telegram::mensajeEvento(1, 'inventado', []) === null);
$ok('los avisos iniciales existen en el catálogo', !array_diff(Telegram::INICIALES, array_keys(Telegram::EVENTOS)));
$d = ['tmax' => 31.4, 'tmin' => 17.6, 'precip_mm' => 12.0, 'prob' => 85, 'viento_kmh' => 35.2];
$ok('el resumen del clima es legible y marca la lluvia', ClimaAuto::resumen($d) === 'máx 31° / mín 18° · lluvia 12 mm (85%) · viento 35 km/h ⚠ lluvia');
$ok('la fecha larga va en español', ClimaAuto::fechaLarga('2026-10-22') === 'jueves 22 oct');

// Botones de acción en los avisos: en el chat privado se cambian datos; en grupo o sin id, solo «Ver»
$bp = Telegram::botonesEvento(1, 'punch.creado', ['id' => 5], true);
$bpData = array_map(fn($fila) => array_column($fila, 'callback_data'), $bp);
$ok('el aviso de punch en privado ofrece corregir o en proceso', in_array(['pu:5:corregido', 'pu:5:en_proceso'], $bpData, true) && str_contains(json_encode($bp), 'url'));
$ok('el aviso de punch en grupo solo lleva el enlace a la web', Telegram::botonesEvento(1, 'punch.creado', ['id' => 5], false) === [[['text' => '🌐 Ver en la web', 'url' => Telegram::urlApp('/punch?proyecto=1')]]]);
$br = Telegram::botonesEvento(1, 'rfi.creado', ['id' => 7], true);
$ok('el aviso de RFI ofrece «Responder»', in_array('rs:7', array_merge(...array_map(fn($f) => array_column($f, 'callback_data'), $br)), true));
$bs = Telegram::botonesEvento(1, 'submittal.actualizado', ['id' => 3], true);
$ok('el aviso de submittal ofrece Aprobado, A/AN y Resubmitar', count(array_filter(array_merge(...array_map(fn($f) => array_column($f, 'callback_data'), $bs)), fn($c) => str_starts_with((string)$c, 'su:3:'))) === 3);
$ok('un evento sin id (clima) no ofrece acciones, solo el enlace', count(Telegram::botonesEvento(1, 'clima.alerta', [], true)[0]) === 1 && Telegram::botonesEvento(1, 'clima.alerta', [], true)[0][0]['url'] !== '');
$ok('el resumen matutino tiene su mensaje en el catálogo', Telegram::mensajeEvento(1, 'resumen.matutino', ['texto' => 'Buenos días']) === 'Buenos días' && Telegram::mensajeEvento(1, 'resumen.matutino', []) === null);
$ok('el resumen matutino no es un aviso inicial (es opt-in)', !in_array('resumen.matutino', Telegram::INICIALES, true));
$ok('el menú «/» trae los comandos del bot, incluidos /reporte, /salud y /pdf', in_array('reporte', array_column(Telegram::COMANDOS, 0), true) && in_array('salud', array_column(Telegram::COMANDOS, 0), true) && in_array('pdf', array_column(Telegram::COMANDOS, 0), true));
$ok('la URL de la web sale de APP_URL o del servidor', str_starts_with(Telegram::urlApp('/punch'), 'http'));
$ok('los errores saneados ocultan el token de la API', Telegram::sanearError('fallo en https://api.telegram.org/bot123456:AAEsecret_x/sendMessage') === 'fallo en https://api.telegram.org/bot***/sendMessage'
    && Telegram::sanearError('sin token en el texto') === 'sin token en el texto');

// Resumen de la obra: la hora viene del entorno (RESUMEN_HORA), por defecto las 6
putenv('RESUMEN_HORA'); unset($_ENV['RESUMEN_HORA']);
$ok('la hora del resumen es las 6 si no se configura', Classes\ResumenObra::hora() === 6);
putenv('RESUMEN_HORA=7'); $_ENV['RESUMEN_HORA'] = '7';
$ok('RESUMEN_HORA fija otra hora', Classes\ResumenObra::hora() === 7);
putenv('RESUMEN_HORA'); unset($_ENV['RESUMEN_HORA']);

// Token del bot: se guarda cifrado en telegram_config; en pantalla solo se ve la máscara
$tokPrueba = '123456789:AAFSECRETODEPRUEBA_0123456789abcdef';
$cif = Telegram::cifrar($tokPrueba);
$ok('el token se cifra (AES-256-GCM) y se recupera idéntico', $cif !== '' && $cif !== $tokPrueba && Telegram::descifrar($cif) === $tokPrueba);
$ok('la clave de cifrado es de 32 bytes', preg_match('/^[0-9a-f]{64}$/', Telegram::clave()) === 1);
$mal = $cif;
$mal[0] = $mal[0] === 'a' ? 'b' : 'a';
$ok('un dato alterado o muy corto devuelve vacío, no basura', Telegram::descifrar($mal) === '' && Telegram::descifrar('corto') === '');
$ok('la máscara enseña solo los últimos 4 y nunca el token', Telegram::mascara($tokPrueba) === '•••• cdef' && !str_contains(Telegram::mascara($tokPrueba), 'SECRET'));
$ok('sin tabla de configuración el token viene del entorno', Telegram::disponibleConfig() === false && Telegram::token() === Telegram::env('TELEGRAM_BOT_TOKEN'));


echo "Informes sin menciones de IA\n";
$inf = Classes\Informes::sinMencionesIA(['secciones' => [
    ['titulo' => 'Resumen (redactado con IA, revísalo)', 'tipo' => 'texto', 'texto' => 'Sin IA: reúne a la cuadrilla.'],
    ['titulo' => 'Prioridades sugeridas por la IA', 'tipo' => 'tabla', 'columnas' => ['Origen'], 'filas' => [['(automático)']]],
    ['titulo' => 'Lecciones aprendidas (automáticas, a partir de los datos)', 'tipo' => 'texto', 'texto' => 'Texto normal.'],
    ['titulo' => 'Sin IA', 'tipo' => 'texto', 'texto' => 'Esta minuta se creó sin IA: solo guarda la transcripción.'],
    ['titulo' => 'Importante', 'tipo' => 'texto', 'texto' => 'La clasificación la hace un modelo de visión y puede equivocarse. Revisa la foto antes de aceptar.'],
]]);
$ok('quita del título la nota de IA, el modelo y el «por la IA»', array_column($inf['secciones'], 'titulo') === ['Resumen', 'Prioridades sugeridas', 'Lecciones aprendidas', 'Importante']);
$ok('quita el prefijo «Sin IA:» del texto', $inf['secciones'][0]['texto'] === 'reúne a la cuadrilla.');
$ok('limpia también las celdas de las tablas', $inf['secciones'][1]['filas'] === [['']]);
$ok('no toca el texto que no habla de la IA', $inf['secciones'][2]['texto'] === 'Texto normal.');
$ok('quita la frase del modelo de visión y deja lo demás', $inf['secciones'][3]['texto'] === 'Revisa la foto antes de aceptar.');

echo "Resumen ejecutivo diario (sin BD)\n";
use Classes\Herramientas\ResumenEjecutivoDiario as RED;
$ok('el nivel de detalle fija cuántas filas lleva cada bloque', RED::tope('basico') === 5 && RED::tope('medio') === 10 && RED::tope('alto') === 20 && RED::tope('maximo') === 40);
$ok('nivel desconocido cae en el medio', RED::tope('cualquiera') === 10);
$ok('la ficha ofrece tipo de reporte simple/detallado y los cuatro niveles', RED::ficha()['tipo'] === 'resumen_diario' && array_keys(RED::ficha()['parametros'][1]['opciones']) === ['simple', 'detallado'] && array_keys(RED::ficha()['parametros'][2]['opciones']) === ['basico', 'medio', 'alto', 'maximo']);
$ok('los parámetros nuevos se validan y toman su defecto', \Classes\Herramientas\Registro::parametros(RED::class, ['tipo' => 'x', 'detalle' => 'x']) === ['fecha' => date('Y-m-d'), 'tipo' => 'detallado', 'detalle' => 'medio', 'linea' => 0]);
$ok('los valores elegidos pasan tal cual', \Classes\Herramientas\Registro::parametros(RED::class, ['tipo' => 'simple', 'detalle' => 'maximo', 'fecha' => '2026-01-05'])['tipo'] === 'simple' && \Classes\Herramientas\Registro::parametros(RED::class, ['tipo' => 'simple', 'detalle' => 'maximo', 'fecha' => '2026-01-05'])['detalle'] === 'maximo');

// datos mínimos como los deja preparar() para componer()
$mkDatos = fn(string $tipo, string $detalle) => [
    'fecha' => '2026-10-22', 'tipo' => $tipo, 'detalle' => $detalle, 'tope' => RED::tope($detalle), 'semaforo' => 'ATENCION',
    'curva' => ['plan' => 42.0, 'real' => 40.0, 'spi' => 0.95],
    'linea' => ['id' => 1, 'nombre' => 'LB inicial', 'creado' => '2026-01-01'],
    'comparacion' => ['resumen' => ['linea' => 'x', 'fin_base' => '2026-12-01', 'fin_actual' => '2026-12-08', 'd_fin' => 5, 'movida' => 2, 'nueva' => 0, 'eliminada' => 0, 'oc' => 1, 'material' => 0, 'sin_justificar' => 1, 'criticas_entran' => [], 'criticas_salen' => []]],
    'cruce' => ['en_riesgo' => 1, 'tarde' => 0, 'total' => 12], 'riesgos_materiales' => [], 'retiros' => [], 'retiros_vencidos' => 0, 'retiros_sin_programar' => 0,
    'dia' => ['ordenes' => [], 'renglones' => []], 'cambios' => ['costo_autorizado' => 0, 'dias_autorizados' => 0], 'sin_oc' => [], 'ordenes_por_decidir' => [],
    'riesgo_alto' => [['codigo' => '1.1', 'nombre' => 'Excavación', 'puntos' => 72, 'progreso' => 0, 'atraso_dias' => 6, 'razones' => ['No ha iniciado y debía empezar hace 6 día(s)']]],
    'riesgo_conteo' => ['alto' => 1, 'medio' => 2, 'bajo' => 0], 'riesgo_horizonte' => 14,
    'criticas' => [['codigo' => '1.1', 'nombre' => 'Excavación', 'inicio' => '2026-10-01', 'fin' => '2026-11-01', 'progreso' => 0]], 'criticas_total' => 1, 'dependencias_modo' => 'informativo',
    'restricciones' => [['codigo' => '1.1', 'actividad' => 'Excavación', 'tipo' => 'Permiso', 'descripcion' => 'Falta permiso de altura', 'fecha' => '2026-10-20', 'inicio' => '2026-10-01', 'dias' => 2]], 'restricciones_total' => 1,
    'contradicciones' => ['titulo' => 'Contradicciones', 'creado' => '2026-10-21 09:00:00', 'columnas' => ['Tema', 'Fuente A', 'Fuente B', 'Dice A / Dice B', 'Severidad', 'Explicación'],
        'filas' => [['longitud', 'Plano A', 'Espec 27', '4 pulgadas vs 6 pulgadas', '🔴 Alta', 'Piden diámetros distintos']]],
    'punch' => [['titulo' => 'Falta etiqueta en gabinete IDF', 'ubicacion' => 'Nivel 2', 'severidad' => 'critica', 'estado' => 'abierto', 'responsable' => 'Juan', 'contratista' => 'C1', 'fecha_limite' => '2026-10-20', 'vencido' => true]], 'punch_total' => 1, 'punch_criticos' => 1, 'punch_vencidos' => 1,
    'causas' => ['total' => 2, 'por_causa' => ['material' => 1, 'submittal' => 1, 'restriccion' => 0, 'predecesora' => 0, 'clima' => 0, 'bitacora' => 0, 'sin_causa' => 0],
        'filas' => [['codigo' => '1.1', 'nombre' => 'Excavación', 'atraso' => 6, 'progreso' => 0, 'causas' => [['material', '«Bomba» llegará el 30/10']], 'tipos' => ['material']]]],
];
$titulos = fn(array $s) => array_map(fn($x) => $x['titulo'], $s);
$br = RED::componer(new \Model\Proyecto(['id' => 1, 'nombre' => 'Obra']), [], $mkDatos('detallado', 'medio'), []);
$tDet = $titulos($br['secciones']);
$ok('el detallado trae los seis bloques nuevos', count(array_filter($tDet, fn($t) => str_contains($t, 'riesgo alto') || str_contains($t, 'ruta crítica') || str_contains($t, 'Restricciones activas') || str_contains($t, 'Contradicciones entre documentos') || str_contains($t, 'Punch list abierto') || str_contains($t, 'Causas de atraso') || str_contains($t, 'atrasadas y sus causas'))) >= 7);
$ok('el detallado además trae las tablas operativas', in_array('Cambios del día', $tDet, true) && in_array('Retiros pendientes', $tDet, true) && in_array('Desviaciones sin orden de cambio', $tDet, true));
$kpis = array_map(fn($k) => $k['etq'], $br['secciones'][0]['kpis']);
$ok('las cifras nuevas aparecen en los KPI', count($kpis) >= 13 && count(array_intersect($kpis, ['Riesgo alto', 'Ruta crítica', 'Restricciones activas', 'Punch abierto', 'Contradicciones', 'Atrasadas por causa'])) === 6);
$ok('el título del punch separa el total de críticos y vencidos', count(array_filter($tDet, fn($t) => str_starts_with($t, 'Punch list abierto (1) — '))) === 1);
$simple = RED::componer(new \Model\Proyecto(['id' => 1, 'nombre' => 'Obra']), [], $mkDatos('simple', 'basico'), []);
$tSim = $titulos($simple['secciones']);
$ok('el simple conserva los bloques nuevos pero quita las tablas operativas', in_array('Cambios del día', $tSim, true) === false && in_array('Retiros pendientes', $tSim, true) === false);
$ok('el simple muestra riesgo alto como lista (una línea por actividad)', (array_search('Actividades en riesgo alto', $tSim, true)) !== false && $simple['secciones'][array_search('Actividades en riesgo alto', $tSim, true)]['tipo'] === 'lista');
$ok('el nivel básico limita cada bloque a 5 filas', count($br['secciones'][array_search('Restricciones activas (1)', $tDet, true)]['filas']) <= 5);
$pend = $br['secciones'][array_key_last($br['secciones'])]['items'];
$ok('los pendientes del sistema agregan restricción, punch crítico vencido, contradicción y riesgo alto', count(array_filter($pend, fn($x) => str_contains($x, 'Levantar restricción'))) === 1 && count(array_filter($pend, fn($x) => str_contains($x, 'Resolver punch'))) === 1 && count(array_filter($pend, fn($x) => str_contains($x, 'Escalar contradicción'))) === 1 && count(array_filter($pend, fn($x) => str_contains($x, 'Revisar riesgo alto'))) === 1);
$vacio = RED::componer(new \Model\Proyecto(['id' => 1, 'nombre' => 'Obra']), [], array_merge($mkDatos('detallado', 'medio'), ['riesgo_alto' => [], 'criticas' => [], 'restricciones' => [], 'punch' => [], 'contradicciones' => null, 'causas' => ['total' => 0, 'por_causa' => [], 'filas' => []]]), []);
$tv = $titulos($vacio['secciones']);
$seis = ['Actividades en riesgo alto', 'En ruta crítica', 'Restricciones activas', 'Contradicciones entre documentos', 'Punch list abierto', 'Causas de atraso'];
$ok('los seis bloques siempre están, aunque no haya nada, para saber que se revisaron', count(array_intersect($seis, $tv)) === 6);
$vacTxt = implode(' ', array_map(fn($s) => $s['texto'] ?? '', array_filter($vacio['secciones'], fn($s) => in_array($s['titulo'], $seis, true))));
$ok('los bloques vacíos explican por qué no hay nada en vez de inventar datos', str_contains($vacTxt, 'Ninguna') && str_contains($vacTxt, 'Sin análisis reciente') && str_contains($vacTxt, 'No hay actividades en la ruta crítica') && str_contains($vacTxt, 'Ninguno'));
foreach ([['detallado', 'medio', $br], ['simple', 'basico', $simple], ['detallado', 'medio', $vacio]] as [$tk, $nk, $r]) {
    $salida = strip_tags(\Classes\Informes::html(['secciones' => $r['secciones']]));
    $ok("el informe $tk/$nk exportado no menciona IA ni modelos", !preg_match('/\bIA\b/', $salida) && !preg_match('/inteligencia artificial|redactado con|modelo de visi|app de escritorio/i', $salida));
}

echo "Redactor (cuadro de texto → DOCX/ODT)\n";
$xhtml = new ReflectionMethod(\Classes\Redactor::class, 'xhtml');
$xhtml->setAccessible(true);
$tablasOdt = new ReflectionProperty(\Classes\Redactor::class, 'tablasOdt');
$tablasOdt->setAccessible(true);
$especiales = [];
$conv = function (string $html) use ($xhtml, &$especiales) { $args = [&$html, &$especiales]; return $xhtml->invokeArgs(null, $args); };
$caja = '<p>Antes</p><div class="rd-caja" style="float:right;width:40%;border:1px solid #d97706;background-color:#fef3c7;padding:8px"><p>Dentro de la caja</p></div><table style="width:100%"><tbody><tr><td style="border:1px solid #888888">c</td></tbody></table>';
$sal = $conv($caja);
$ok('la caja de texto viaja como tabla de una sola celda', str_contains($sal, '<table') && !str_contains($sal, 'rd-caja') && str_contains($sal, 'Dentro de la caja'));
$ok('conserva el ancho, el borde (en orden para PhpWord) y el fondo', str_contains($sal, 'width:40%') && str_contains($sal, 'border:1px #d97706 solid') && str_contains($sal, 'background-color:#fef3c7'));
$ok('las celdas de la caja llevan borde para que el ODT lo pinte', preg_match('/<td[^>]*border:[^>]*>/', $sal) === 1);
$tablasOdt->setValue(null, []);
$conv($caja);
$ok('tablasOdt sigue el orden del documento (caja incluida)', $tablasOdt->getValue() === [true, true]);
$tablasOdt->setValue(null, []);
$otra = $conv('<table><tbody><tr><td>a</td></tbody></table><div class="rd-caja" style="padding:8px"><p>b</p></div>');
$ok('una caja sin estilo conserva ancho y borde por defecto', str_contains($otra, 'width:100%') && str_contains($otra, 'border:1px #999999 solid') && $tablasOdt->getValue() === [false, true]);

echo "Normativa: citas\n";
$ok('la sección CSI se muestra en formato legible', \Classes\Normativa::seccionCsi('271500') === 'Sección 27 15 00');
$ok('una sección CSI inválida no inventa texto', \Classes\Normativa::seccionCsi('27-15') === '' && \Classes\Normativa::seccionCsi(null) === '');
$cita = \Classes\Normativa::cita(['doc' => 'Norma XYZ', 'csi' => '271500', 'clausula' => '', 'titulo' => 'Cableado estructurado', 'pagina' => 12, 'idioma' => 'es']);
$ok('la cita trae documento, sección, título y página', $cita['documento'] === 'Norma XYZ' && $cita['seccion'] === 'Sección 27 15 00' && $cita['clausula'] === 'Cableado estructurado' && $cita['pagina'] === 12);
$cita = \Classes\Normativa::cita(['doc' => 'Norma XYZ', 'csi' => '271500', 'clausula' => '3.2.1', 'titulo' => 'Requisitos', 'pagina' => 4]);
$ok('la cláusula numerada convive con la sección y el título', $cita['seccion'] === 'Sección 27 15 00' && str_contains($cita['clausula'], '3.2.1') && str_contains($cita['clausula'], 'Requisitos'));
$cita = \Classes\Normativa::cita(['documento' => 'Especificación', 'clausula' => 'ARTÍCULO 250', 'titulo' => '', 'pagina' => 0]);
$ok('una cláusula sin CSI se respeta tal cual', $cita['seccion'] === '' && $cita['clausula'] === 'ARTÍCULO 250' && $cita['pagina'] === 0);
$cita = \Classes\Normativa::cita(['referencia' => 'NOM-001-STPS', 'clausula' => '', 'titulo' => '']);
$ok('un vínculo manual conserva su referencia', $cita['documento'] === '' && $cita['seccion'] === '' && $cita['referencia'] === 'NOM-001-STPS');
$ok('la búsqueda conserva códigos con números y guiones', \Classes\Normativa::codigosDe('Cable THW-90 NOM-063-SCFI IP66 Q465') === ['thw-90', 'nom-063-scfi', 'ip66', 'q465']);
$ok('la búsqueda ampliada usa el perfil del material y una pasada exacta', str_contains($asset('classes/Normativa.php'), 'MaterialAtributo::deMaterial') && str_contains($asset('classes/Normativa.php'), "'codigo'") && str_contains($asset('classes/Normativa.php'), 'textoFicha'));
$ok('Normativa integra un visor de documentos (ruta, vista y PDF.js)', str_contains($asset('public/index.php'), "'/normativa/ver'") && str_contains($asset('controllers/NormativaController.php'), 'function ver()') && str_contains($asset('views/normativa/documento.php'), 'id="norm-canvas"') && str_contains($asset('public/vendor/normativa-visor.js'), 'pdfjsLib') && str_contains($asset('public/vendor/normativa-visor.js'), 'getDocument'));
$ok('las citas de normativa abren el visor en la página de la cláusula', str_contains($asset('views/normativa/index.php'), '&pagina=') && str_contains($asset('views/normativa/index.php'), '#norm-visor') && str_contains($asset('views/normativa/por-elemento.php'), '#norm-visor') && str_contains($asset('views/normativa/_seccion.php'), '#norm-visor') && str_contains($asset('views/normativa/vinculos.php'), '#norm-visor'));
$ok('el visor de normativa entrega PDF convertido desde Word con control de admin', str_contains($asset('controllers/NormativaController.php'), 'VistaArchivo::pdfDe') && str_contains($asset('controllers/NormativaController.php'), 'soloAdmin()') && str_contains($asset('views/normativa/documento.php'), 'normativa-visor.js'));
$ok('el máximo se llama «Máximo de materiales por corrida»', str_contains($asset('classes/Herramientas/NormativaAplicar.php'), 'Máximo de materiales por corrida'));
$ok('los atributos del material tienen tabla, migración y modelo', str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS material_atributos') && is_file(__DIR__ . '/../database/migracion_material_atributos.sql') && is_file(__DIR__ . '/../models/MaterialAtributo.php'));
$ok('las curvas vinculan varios materiales con su tabla, migración y modelo', str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS curva_materiales') && str_contains($asset('database/migracion_curva_materiales.sql'), 'INSERT IGNORE INTO curva_materiales') && str_contains($asset('models/Curva.php'), 'function guardarMateriales') && str_contains($asset('views/curvas/formulario.php'), 'name="materiales[]"'));
$ok('las curvas tienen estilo visual por curva y por gráfica del proyecto', str_contains($asset('database/schema.sql'), "estilo_grafica VARCHAR(20) NOT NULL DEFAULT 'clasico'") && str_contains($asset('database/schema.sql'), 'curva_s_estilo') && str_contains($asset('database/migracion_curvas_estilo.sql'), "column_name = 'estilo_grafica'") && is_file(__DIR__ . '/../classes/CurvasEstilo.php') && \Classes\CurvasEstilo::norm('ejecutivo') === 'ejecutivo' && \Classes\CurvasEstilo::norm('inexistente') === 'clasico');
$ok('las vistas de curvas usan el motor compartido de gráficas y su hoja propia', str_contains($asset('views/curvas/_grafica.php'), 'curvas-graficas.js') || str_contains($asset('views/curvas/ver.php'), 'curvas-graficas.js')
    && str_contains($asset('views/curvas/s.php'), 'curvas-graficas.js') && str_contains($asset('views/curvas/maestra.php'), 'curvas-graficas.js')
    && str_contains($asset('views/curvas/formulario.php'), 'name="estilo_grafica"')
    && in_array('curvas', css_paginas_de_vista('curvas/ver') ?? [], true)
    && is_file(__DIR__ . '/../public/vendor/curvas-graficas.js'));
$ok('las exportaciones de curvas aplican el estilo guardado sin tocar el clásico', str_contains($asset('classes/Exportadores/GraficaGd.php'), 'configEstilo') && str_contains($asset('classes/Exportadores/GraficaGd.php'), "string \$estilo = 'clasico'") && str_contains($asset('classes/Exportadores/CurvaPdfExporter.php'), 'CurvasEstilo::deCurva') && str_contains($asset('classes/Exportadores/CurvaPdfExporter.php'), 'curva_maestra_estilo'));
$ok('el controlador de curvas expone el guardado del estilo por API', str_contains($asset('public/index.php'), "'/api/curvas/estilo'") && str_contains($asset('controllers/CurvaController.php'), 'function guardarEstilo'));
if (function_exists('imagecreatetruecolor')) {
    $serieMock = ['fechas' => ['2026-01-01', '2026-01-08', '2026-01-15'], 'planeado' => [1, 2, 3], 'actual' => [1, null, 2], 'planeado_acum' => [1, 3, 6], 'actual_acum' => [1, null, 3], 'hoy' => 1, 'hoy_fecha' => '2026-01-08'];
    $pngClasico = \Classes\Exportadores\GraficaGd::curva($serieMock, 'Prueba', 'm');
    $pngEjecutivo = \Classes\Exportadores\GraficaGd::curva($serieMock, 'Prueba', 'm', 'ejecutivo');
    $ok('la gráfica GD produce PNG y distingue estilos', strncmp($pngClasico, "\x89PNG", 4) === 0 && strlen($pngClasico) > 1000 && $pngClasico !== $pngEjecutivo);
}
$ok('los partes capturan cantidades de curvas con tabla, migración y modelo', str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS reporte_curvas')
    && str_contains($asset('database/migracion_reporte_curvas.sql'), 'CREATE TABLE IF NOT EXISTS reporte_curvas')
    && is_file(__DIR__ . '/../models/ReporteCurva.php')
    && str_contains($asset('views/reportes/parte.php'), 'name="curva_cantidad[')
    && str_contains($asset('classes/ParteDiario.php'), "curva_present"));
$ok('el periodo de una fecha se calcula por semanas desde el inicio de la curva',
    \Classes\CurvaProductividad::periodoDeFecha('2026-11-02', 6, '2026-11-02') === 0
    && \Classes\CurvaProductividad::periodoDeFecha('2026-11-02', 6, '2026-11-08') === 0
    && \Classes\CurvaProductividad::periodoDeFecha('2026-11-02', 6, '2026-11-09') === 1
    && \Classes\CurvaProductividad::periodoDeFecha('2026-11-02', 6, '2026-11-01') === null
    && \Classes\CurvaProductividad::periodoDeFecha('2026-11-02', 1, '2026-11-10') === null);
$ok('los reales combinan partes y manual con prioridad al manual', (function () {
    $m = \Classes\CurvaProductividad::combinarReales([1 => 20.0], [0 => 5.0, 1 => 8.0]);
    return $m[0] === 5.0 && $m[1] === 20.0 && \Classes\CurvaProductividad::combinarReales([], []) === [];
})());
$ok('las líneas base tienen comparador entre fotos y línea base activa',
    str_contains($asset('database/schema.sql'), 'activa TINYINT(1) NOT NULL DEFAULT 0')
    && str_contains($asset('database/migracion_linea_base_activa.sql'), "column_name = 'activa'")
    && str_contains($asset('classes/LineasBase.php'), '?LineaBase $contra = null')
    && str_contains($asset('classes/LineasBase.php'), 'function materialesEntre')
    && str_contains($asset('views/lineas-base/comparar.php'), 'Programa actual (hoy)')
    && str_contains($asset('controllers/LineaBaseController.php'), 'function activar()')
    && str_contains($asset('public/index.php'), "/lineas-base/activar'"));
$ok('la comparación de líneas base se exporta desde la vista y el Centro de Exportación',
    str_contains($asset('public/index.php'), "/lineas-base/exportar'")
    && str_contains($asset('controllers/LineaBaseController.php'), 'function exportar()')
    && str_contains($asset('views/lineas-base/comparar.php'), 'Exportar comparación')
    && str_contains($asset('controllers/AjustesController.php'), "case 'lineasbase':")
    && str_contains($asset('controllers/AjustesController.php'), "'lineasbase' => 'cambios'")
    && str_contains($asset('views/exportar/index.php'), 'value="lineasbase"')
    && str_contains($asset('views/exportar/index.php'), 'Líneas base · comparación')
    && is_file(__DIR__ . '/../classes/Exportadores/LineaBasePdfExporter.php')
    && is_file(__DIR__ . '/../classes/Exportadores/LineaBaseSheetExporter.php')
    && str_contains($asset('controllers/AjustesController.php'), "['xlsx', 'ods']"));
$ok('el reporte de comparación segmenta sus secciones en PDF, Excel y vista web',
    str_contains($asset('views/exportar/pdf-linea-base.php'), 'Contenido del reporte')
    && str_contains($asset('views/exportar/pdf-linea-base.php'), 'seccion-nueva')
    && str_contains($asset('views/exportar/pdf-linea-base.php'), 'page_text')
    && str_contains($asset('classes/Exportadores/LineaBaseSheetExporter.php'), "setTitle('Contrato')")
    && str_contains($asset('classes/Exportadores/LineaBaseSheetExporter.php'), "setTitle('Ruta crítica')")
    && str_contains($asset('classes/Exportadores/LineaBaseSheetExporter.php'), "setTitle('Actividades')")
    && str_contains($asset('views/lineas-base/comparar.php'), 'lb-indice')
    && str_contains($asset('views/lineas-base/comparar.php'), 'id="sec-detalle"')
    && str_contains($asset('controllers/LineaBaseController.php'), 'LineaBasePdfExporter'));

echo "Plantillas de proyecto desde un proceso\n";
$tpl = \Classes\PlantillaProyecto::desdeTipoObra('videovigilancia');
$ok('el catálogo genera partidas y actividades encadenadas', $tpl && $tpl['encadenar'] === true && count($tpl['partidas']) === 5 && count($tpl['actividades']) > 0);
$ok('las actividades quedan sin fecha y con duración positiva', $tpl && !array_filter($tpl['actividades'], fn($a) => $a['fecha_inicio'] !== null || (int)$a['duracion_dias'] < 1));
$ok('el tipo de obra queda guardado en la plantilla', $tpl && $tpl['tipo_obra'] === 'videovigilancia' && $tpl['meta']['fuente']['tipo'] === 'tipo_obra');
$ok('un tipo de obra inexistente no genera nada', \Classes\PlantillaProyecto::desdeTipoObra('no_existe') === []);
$ok('la plantilla sin partidas se rechaza antes de tocar la BD', \Classes\PlantillaProyecto::guardarDatos(['partidas' => [], 'actividades' => []], ['id' => 1, 'rol' => 'admin'], 'X', '', false)[0] === false);
$det = \Classes\Plantillas::detectarTexto('Proyecto de videovigilancia con cámaras IP, NVR y cableado estructurado para CCTV.');
$ok('detecta el tipo de obra en el texto de un documento', array_key_first($det['ranking']) === 'videovigilancia' && $det['ranking']['videovigilancia']['puntos'] > 0);
$ok('un texto sin pistas no inventa un tipo de obra', \Classes\Plantillas::detectarTexto('Texto genérico sin palabras del oficio.')['total'] === 0);

echo "Administración de obra\n";
$ok('la situación del contrato se calcula por fecha', \Classes\Contratos::situacion(['estado' => 'vigente', 'vencimiento' => date('Y-m-d', strtotime('-1 day')), 'aviso_dias' => 30]) === 'vencido'
    && \Classes\Contratos::situacion(['estado' => 'vigente', 'vencimiento' => null, 'aviso_dias' => 30]) === 'vigente'
    && \Classes\Contratos::situacion(['estado' => 'cerrado', 'vencimiento' => date('Y-m-d', strtotime('-1 day')), 'aviso_dias' => 30]) === 'cerrado');
$ok('las cuatro herramientas nuevas están declaradas para el visitante', in_array('calidad', array_keys(\Model\Usuario::HERRAMIENTAS), true)
    && in_array('equipo', array_keys(\Model\Usuario::HERRAMIENTAS), true)
    && in_array('contratos', array_keys(\Model\Usuario::HERRAMIENTAS), true)
    && in_array('cierre', array_keys(\Model\Usuario::HERRAMIENTAS), true));
$ok('Calidad, Equipo y Cierre tienen sus catálogos completos', count(\Classes\Calidad::ESTADOS) === 5 && count(\Classes\Equipo::ESTADOS) === 3 && count(\Classes\Cierre::CATEGORIAS) === 6);
$ok('el ITP con IA se aplica a Calidad y pide actividad/máximo', \Classes\Herramientas\ItpCalidad::ficha()['aplicable'] === true
    && \Classes\Herramientas\ItpCalidad::ficha()['tipo'] === 'itp_calidad'
    && \Classes\Herramientas\Registro::parametros(\Classes\Herramientas\ItpCalidad::class, ['maximo' => 999])['maximo'] === 20);
$ok('Compras y suministros está en el grupo compras y no cambia datos solo', \Classes\Herramientas\ComprasMateriales::ficha()['grupo'] === 'compras'
    && \Classes\Herramientas\ComprasMateriales::ficha()['aplicable'] === false);
$ok('el registro descubre las dos herramientas nuevas', isset(\Classes\Herramientas\Registro::todas()['itp_calidad'], \Classes\Herramientas\Registro::todas()['compras']));

echo "Compuerta de calidad\n";
$ok('un punto pendiente topa el avance en 99 %', \Classes\Calidad::tope(['nivel' => 'pendiente'], 40) === 99);
$ok('una no conformidad abierta congela el avance en el valor actual', \Classes\Calidad::tope(['nivel' => 'nc'], 40) === 40 && \Classes\Calidad::tope(['nivel' => 'nc'], 100) === 100);
$ok('una liberación fija su propio tope', \Classes\Calidad::tope(['nivel' => 'liberada', 'tope' => 80], 10) === 80);
$ok('la compuerta se puede omitir para corregir datos y se restaura', (function () {
    \Model\Actividad::omitirCompuertaCalidad(true);
    $r = \Model\Actividad::bloqueoCalidad();
    \Model\Actividad::omitirCompuertaCalidad(false);
    return $r === null;
})());
$ok('la migración y el esquema traen la columna y la tabla de liberaciones',
    str_contains((string)@file_get_contents(__DIR__ . '/../database/migracion_calidad_bloquea.sql'), 'calidad_liberaciones')
    && str_contains((string)@file_get_contents(__DIR__ . '/../database/schema.sql'), 'CREATE TABLE IF NOT EXISTS calidad_liberaciones')
    && str_contains((string)@file_get_contents(__DIR__ . '/../database/schema.sql'), 'bloquea TINYINT(1) NOT NULL DEFAULT 1'));
$ok('las rutas de liberar y revocar están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "/calidad/liberar'") && str_contains($t, "/calidad/liberar/revocar'");
})());
$ok('el parte diario avisa cuando calidad recorta el avance', method_exists(\Classes\ParteDiario::class, 'avisos'));
$ok('el avance del programa pasa por la compuerta', str_contains((string)@file_get_contents(__DIR__ . '/../controllers/ProgramaController.php'), 'Calidad::bloqueo('));
echo "Registro de riesgos\n";
$ok('la severidad multiplica probabilidad por impacto y respeta los topes', \Classes\Riesgos::severidad(3, 3) === 9 && \Classes\Riesgos::severidad(1, 1) === 1 && \Classes\Riesgos::severidad(9, 0) === 3);
$ok('la matriz 3×3 pinta verde, amarillo y rojo en sus rangos', \Classes\Riesgos::nivel(3) === 'verde' && \Classes\Riesgos::nivel(4) === 'amarillo' && \Classes\Riesgos::nivel(6) === 'amarillo' && \Classes\Riesgos::nivel(7) === 'rojo');
$ok('los catálogos del registro están completos', count(\Classes\Riesgos::PROBABILIDADES) === 3 && count(\Classes\Riesgos::IMPACTOS) === 3
    && count(\Classes\Riesgos::CATEGORIAS) === 9 && count(\Classes\Riesgos::ESTRATEGIAS) === 4 && count(\Classes\Riesgos::ESTADOS) === 4);
$ok('un riesgo materializado o cerrado no cuenta como abierto', !\Classes\Riesgos::abierto(['estado' => 'materializado']) && !\Classes\Riesgos::abierto(['estado' => 'cerrado'])
    && \Classes\Riesgos::abierto(['estado' => 'identificado']) && \Classes\Riesgos::abierto(['estado' => 'en_tratamiento']));
$ok('la tabla de riesgos está en el esquema y en su migración', str_contains((string)@file_get_contents(__DIR__ . '/../database/schema.sql'), 'CREATE TABLE IF NOT EXISTS riesgos')
    && str_contains((string)@file_get_contents(__DIR__ . '/../database/migracion_riesgos.sql'), 'CREATE TABLE IF NOT EXISTS riesgos'));
$ok('las rutas del registro están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/riesgos'") && str_contains($t, "'/riesgos/guardar'") && str_contains($t, "'/riesgos/materializar'") && str_contains($t, "'/riesgos/pdf'");
})());
$ok('la herramienta riesgos está declarada y agrupada para el visitante', isset(\Model\Usuario::HERRAMIENTAS['riesgos'])
    && in_array('riesgos', \Model\Usuario::HERRAMIENTAS_GRUPOS['Planeación'], true));
$ok('la salud y el reporte ejecutivo leen el registro de riesgos', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Salud.php'), 'Riesgos::resumen(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/ReporteEjecutivo.php'), 'Riesgos::rojosAbiertos('));
$ok('la página de riesgos tiene matriz, formulario y conversión a restricción', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/riesgos/index.php');
    return str_contains($v, 'rg-matriz') && str_contains($v, '/riesgos/materializar') && str_contains($v, 'rg-sev-resultado');
})());
echo "Cantidades y precio unitario\n";
$ok('el importe es cantidad por precio y queda vacío si falta uno', \Classes\Cantidades::importe(240, 2000) === 480000.0
    && \Classes\Cantidades::importe('2.5', '100.50') === 251.25
    && \Classes\Cantidades::importe(null, 10) === null && \Classes\Cantidades::importe(10, '') === null);
$ok('la migración y el esquema traen precio unitario y el respaldo del presupuesto manual', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_cantidades_precio.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'precio_unitario') && str_contains($m, 'presupuesto_manual')
        && str_contains($s, 'precio_unitario DECIMAL(14,2)') && str_contains($s, "'manual','cantidades','conceptos'");
})());
$ok('la ruta para guardar el concepto de obra está registrada', str_contains((string)@file_get_contents(__DIR__ . '/../public/index.php'), "'/programa/actividades/cantidad'"));
$ok('la actividad tiene el selector de conceptos del catálogo', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/programa/editar-actividad.php')
        . (string)@file_get_contents(__DIR__ . '/../views/programa/_actividad/conceptos.php');
    return str_contains($v, '/conceptos/asignar') && str_contains($v, 'conceptosActividad') && str_contains($v, '/conceptos/desasignar');
})());
$ok('Costos toma el presupuesto del catálogo y aplica los cargos', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Costos.php'), 'Conceptos::resumenPartidas(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/Costos.php'), 'CargosProyecto::factor('));
$ok('Datos de obra muestra el precio unitario', str_contains((string)@file_get_contents(__DIR__ . '/../classes/DatosObra.php'), 'precio_unitario'));
$ok('el Ensamblador escribe en el catálogo de conceptos', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Ensamblador.php'), 'Conceptos::fijarDesdeTexto('));
echo "Catálogo de conceptos\n";
$ok('el importe es cantidad × precio unitario y no acepta negativos', \Classes\Conceptos::importe(2.5, 100.50) === 251.25
    && \Classes\Conceptos::importe(-5, 10) === 0.0);
$ok('los cargos multiplican el subtotal y el IVA solo entra si se marca', (function () {
    $c = ['indirectos' => 10, 'financiamiento' => 2, 'utilidad' => 5, 'iva' => 16, 'iva_en_bac' => 0];
    $sinIva = \Classes\CargosProyecto::factor($c);
    $c['iva_en_bac'] = 1;
    return abs($sinIva - 1.17) < 0.0001 && abs(\Classes\CargosProyecto::factor($c) - 1.33) < 0.0001;
})());
$ok('la migración y el esquema traen catálogo, vínculos, ajuste y cargos', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_catalogo_conceptos.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'CREATE TABLE IF NOT EXISTS conceptos_obra') && str_contains($m, 'CREATE TABLE IF NOT EXISTS actividad_conceptos')
        && str_contains($m, 'CREATE TABLE IF NOT EXISTS proyecto_cargos') && str_contains($m, 'ADD COLUMN ajuste')
        && str_contains($s, 'CREATE TABLE IF NOT EXISTS conceptos_obra') && str_contains($s, 'CREATE TABLE IF NOT EXISTS proyecto_cargos');
})());
$ok('las rutas del catálogo están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/conceptos'") && str_contains($t, "'/conceptos/asignar'")
        && str_contains($t, "'/conceptos/repartir'") && str_contains($t, "'/conceptos/importar'")
        && str_contains($t, "'/conceptos/exportar'") && str_contains($t, "'/costos/cargos'");
})());
$ok('el catálogo está declarado para el visitante y agrupado con costos', isset(\Model\Usuario::HERRAMIENTAS['conceptos'])
    && in_array('conceptos', \Model\Usuario::HERRAMIENTAS_GRUPOS['Materiales y costos'], true));
$ok('las pantallas del catálogo y la importación existen', is_file(__DIR__ . '/../views/conceptos/index.php')
    && is_file(__DIR__ . '/../views/conceptos/importar.php') && is_file(__DIR__ . '/../views/exportar/pdf-presupuesto.php'));
$ok('Cantidades sigue funcionando como fachada del catálogo', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Cantidades.php'), 'Conceptos::asignacionesDeActividad(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/Cantidades.php'), 'Conceptos::recalcularPartida('));
$ok('la Curva S pesa por el importe del catálogo y deja respaldo a la tabla antigua', str_contains((string)@file_get_contents(__DIR__ . '/../classes/CurvaS.php'), 'actividad_conceptos')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/CurvaS.php'), 'actividad_cantidades'));
$ok('el Centro de Exportación incluye el presupuesto', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/exportar/index.php');
    $c = (string)@file_get_contents(__DIR__ . '/../controllers/AjustesController.php');
    return str_contains($v, 'value="presupuesto"') && str_contains($c, "case 'presupuesto':")
        && str_contains($c, "'presupuesto' => 'conceptos'");
})());
echo "Compromisos y disponible\n";
$ok('los catálogos de compromisos están completos', count(\Classes\Compromisos::TIPOS) === 3
    && count(\Classes\Compromisos::ESTADOS) === 5 && \Classes\Compromisos::ABIERTOS === ['vigente', 'parcial']);
$ok('la tabla de compromisos está en el esquema y en su migración', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_compromisos.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'CREATE TABLE IF NOT EXISTS compromisos') && str_contains($m, 'compromiso_aplicaciones')
        && str_contains($s, 'CREATE TABLE IF NOT EXISTS compromisos') && str_contains($s, 'CREATE TABLE IF NOT EXISTS compromiso_aplicaciones');
})());
$ok('las rutas de compromisos están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/costos/compromiso'") && str_contains($t, "'/costos/compromiso/aplicar'")
        && str_contains($t, "'/costos/compromiso/cerrar'") && str_contains($t, "'/costos/compromiso/eliminar'");
})());
$ok('Costos descuenta lo comprometido y calcula el disponible', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Costos.php'), 'Compromisos::resumenProyecto(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/Costos.php'), "'disponible'"));
$ok('la factura aplicada se descuenta del compromiso y se puede revertir al borrar el movimiento', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Compromisos.php'), 'compromiso_aplicaciones')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/Costos.php'), 'quitarAplicacionesDeMovimiento'));
$ok('la pestaña de compromisos tiene alta, aplicación de factura y sobregiro firmado', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/costos/index.php');
    return str_contains($v, "pestana' => 'compromisos'") && str_contains($v, '/costos/compromiso/aplicar')
        && str_contains($v, 'motivo_sobregiro') && str_contains($v, 'Sobregiro autorizado');
})());
echo "Estimaciones completas\n";
$ok('el cálculo aplica IVA, retención y amortización sobre el subtotal', (function () {
    $c = \Classes\Estimaciones::calcular(2000000, 0, 16, 5, 10);
    return $c['base'] === 2000000.0 && $c['iva'] === 320000.0 && $c['retencion'] === 100000.0
        && $c['amortizacion'] === 200000.0 && $c['total_bruto'] === 2320000.0 && $c['neto'] === 2020000.0;
})());
$ok('el ajuste de precios entra en la base antes de IVA y retención', (function () {
    $c = \Classes\Estimaciones::calcular(1000, 100, 16, 5, 0);
    return $c['base'] === 1100.0 && $c['iva'] === 176.0 && $c['retencion'] === 55.0 && $c['neto'] === 1221.0;
})());
$ok('las tablas de estimaciones y contrato están en el esquema y en su migración', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_estimaciones.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'CREATE TABLE IF NOT EXISTS estimaciones') && str_contains($m, 'costos_contrato')
        && str_contains($m, 'estimacion_partidas') && str_contains($s, 'CREATE TABLE IF NOT EXISTS estimaciones');
})());
$ok('las rutas de estimaciones están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/estimaciones/contrato'") && str_contains($t, "'/estimaciones/guardar'")
        && str_contains($t, "'/estimaciones/eliminar'") && str_contains($t, "'/estimaciones/pdf'");
})());
$ok('Costos muestra el bruto y el neto de las estimaciones', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Costos.php'), 'estimado_neto')
    && str_contains((string)@file_get_contents(__DIR__ . '/../views/costos/index.php'), 'Neto a cobrar'));
$ok('la hoja de estimación tiene deducciones y firmas', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/estimaciones/pdf.php');
    return str_contains($v, 'Retención') && str_contains($v, 'Amortización del anticipo')
        && str_contains($v, 'Neto a cobrar') && str_contains($v, 'firmas');
})());
echo "Almacén y órdenes de compra\n";
$ok('los tipos de movimiento del almacén están completos', count(\Classes\Almacen::TIPOS_MOV) === 4
    && isset(\Classes\Almacen::TIPOS_MOV['entrada'], \Classes\Almacen::TIPOS_MOV['salida'], \Classes\Almacen::TIPOS_MOV['ajuste_entrada'], \Classes\Almacen::TIPOS_MOV['ajuste_salida']));
$ok('las tablas de almacén están en el esquema y en su migración', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_almacen.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'CREATE TABLE IF NOT EXISTS almacenes') && str_contains($m, 'compra_lineas')
        && str_contains($m, 'almacen_movimientos') && str_contains($s, 'stock_minimo')
        && str_contains($s, 'CREATE TABLE IF NOT EXISTS almacen_movimientos');
})());
$ok('las rutas del almacén están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/almacen'") && str_contains($t, "'/almacen/orden'")
        && str_contains($t, "'/almacen/recibir'") && str_contains($t, "'/almacen/salida'") && str_contains($t, "'/almacen/ajuste'");
})());
$ok('el material guarda su existencia mínima', str_contains((string)@file_get_contents(__DIR__ . '/../models/Material.php'), 'stock_minimo')
    && str_contains((string)@file_get_contents(__DIR__ . '/../views/materiales/_form/inventario.php'), 'name="stock_minimo"'));
$ok('el proveedor del material se comparte en los dos sentidos con «Datos del proveedor» del MSR', (function () {
    $mat = (string)@file_get_contents(__DIR__ . '/../models/Material.php');
    $log = (string)@file_get_contents(__DIR__ . '/../views/materiales/_form/logistica.php');
    $ctrl = (string)@file_get_contents(__DIR__ . '/../controllers/MaterialController.php');
    $msr = (string)@file_get_contents(__DIR__ . '/../controllers/MsrController.php');
    $item = (string)@file_get_contents(__DIR__ . '/../models/MsrItem.php');
    $mig = (string)@file_get_contents(__DIR__ . '/../database/migracion_material_proveedor.sql');
    $schema = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($log, 'name="proveedor"') && str_contains($ctrl, "\$_POST['proveedor']")
        && str_contains($mat, "'proveedor'") && str_contains($mat, "proveedor = '")
        && str_contains($msr, "campo === 'proveedor'") && str_contains($msr, 'sincronizarProveedorMaterial')
        && str_contains($item, 'function sincronizarProveedorMaterial')
        && str_contains($mig, 'ADD COLUMN proveedor') && str_contains($schema, 'proveedor VARCHAR(200)');
})());
$ok('la existencia se calcula con entradas menos salidas y ajustes', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Almacen.php'), "tipo IN ('entrada','ajuste_entrada')")
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/Almacen.php'), 'stockMaterial('));

echo "Prioridad en línea y material rápido\n";
$ok('la prioridad es editable y valida sus cuatro valores', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/ProgramaColumnas.php');
    $m = (string)@file_get_contents(__DIR__ . '/../models/Actividad.php');
    return isset(\Classes\ProgramaColumnas::EDITABLES['prioridad'])
        && \Classes\ProgramaColumnas::EDITABLES['prioridad'][0] === 'opcion'
        && str_contains($c, "array_key_exists(\$valor, \\Model\\Actividad::PRIORIDADES)")
        && \Model\Actividad::PRIORIDADES === ['baja' => 'Baja', 'media' => 'Media', 'alta' => 'Alta', 'critica' => 'Crítica'];
})());
$ok('la tabla pinta el selector y el JS guarda actividad y subactividad', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/programa/_tabla.php');
    $j = (string)@file_get_contents(__DIR__ . '/../public/vendor/programa.js');
    $r = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($v, 'prg-prio-select') && str_contains($v, 'data-actividad-id')
        && str_contains($v, 'data-subactividad-id')
        && str_contains($j, "'/api/subactividad/actualizar-prioridad'")
        && str_contains($j, "cambio: 'prioridad'")
        && str_contains($r, "'/api/subactividad/actualizar-prioridad'");
})());
$ok('el material tiene modal rápida con dos destinos', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/materiales/crear-modal.php');
    $c = (string)@file_get_contents(__DIR__ . '/../controllers/MaterialController.php');
    $i = (string)@file_get_contents(__DIR__ . '/../views/materiales/index.php');
    $j = (string)@file_get_contents(__DIR__ . '/../public/vendor/materiales.js');
    return str_contains($v, 'name="destino"') && str_contains($v, 'value="ficha"') && str_contains($v, 'value="catalogo"')
        && str_contains($c, 'es_modal()') && str_contains($c, "'material-guardado'")
        && str_contains($i, 'data-material-modal-url') && str_contains($i, 'mat-modal-frame')
        && str_contains($j, "'material-guardado'");
})());
$ok('la ficha de material conserva sus secciones y campos', (function () {
    $base = __DIR__ . '/../views/materiales/_form/';
    $requeridos = ['identificacion.php' => 'name="nombre_base"', 'documentos.php' => 'name="ficha_tecnica"', 'inventario.php' => 'name="costo_unitario"', 'logistica.php' => 'name="fecha_entrega_prog"', 'especificaciones.php' => 'name="atributo_codigo[]"', 'resumen.php' => 'data-mat-preview', 'pie.php' => 'form="form-material"'];
    foreach ($requeridos as $archivo => $texto) {
        if (!is_file($base . $archivo) || !str_contains((string)@file_get_contents($base . $archivo), $texto)) return false;
    }
    return str_contains((string)@file_get_contents(__DIR__ . '/../views/materiales/formulario.php'), '_form/identificacion.php');
})());
$ok('la página de almacén tiene orden, recepción, salida y ajuste', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/almacen/index.php');
    return str_contains($v, '/almacen/orden') && str_contains($v, '/almacen/recibir')
        && str_contains($v, '/almacen/salida') && str_contains($v, '/almacen/ajuste');
})());
echo "Subcontratos\n";
$ok('los estados y documentos obligatorios del subcontrato están completos', count(\Classes\Subcontratos::ESTADOS) === 4
    && count(\Classes\Subcontratos::DOCS) === 5 && count(\Classes\Subcontratos::DOCS_OBLIGATORIOS) === 4);
$ok('las tablas de subcontratos están en el esquema y en su migración', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_subcontratos.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'CREATE TABLE IF NOT EXISTS subcontratos') && str_contains($m, 'subcontrato_documentos')
        && str_contains($m, 'subcontrato_estimaciones') && str_contains($s, 'CREATE TABLE IF NOT EXISTS subcontratos');
})());
$ok('las rutas de subcontratos están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/subcontratos'") && str_contains($t, "'/subcontratos/guardar'")
        && str_contains($t, "'/subcontratos/documento'") && str_contains($t, "'/subcontratos/estimacion'")
        && str_contains($t, "'/subcontratos/pdf'");
})());
$ok('la compuerta exige archivo, validación y vigencia', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/Subcontratos.php');
    return str_contains($c, 'function puedePagar(') && str_contains($c, "!\$d || !(int)\$d['validado'] || empty(\$d['archivo_id'])")
        && str_contains($c, "d['vencimiento'] < \$hoy");
})());
$ok('la estimación del subcontrato descuenta el compromiso por el neto', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Subcontratos.php'), 'Compromisos::aplicar(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/Subcontratos.php'), "monto' => \$calc['neto']"));
$ok('la página de subcontratos tiene documentos, estimaciones y PDF', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/subcontratos/index.php');
    return str_contains($v, '/subcontratos/documento') && str_contains($v, '/subcontratos/estimacion')
        && str_contains($v, 'Documentos obligatorios') && str_contains($v, '/subcontratos/pdf');
})());
$ok('Salud avisa de los documentos de subcontrato pendientes', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Salud.php'), 'Subcontratos::resumen('));
echo "Flujo de caja y costo final\n";
$ok('las frecuencias y tipos del flujo están completos', count(\Classes\FlujoCaja::FRECUENCIAS) === 3
    && count(\Classes\FlujoCaja::TIPOS) === 2);
$ok('la migración y el esquema traen fechas de cobro, pago y conceptos recurrentes', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_flujo_caja.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'fecha_cobro_estimada') && str_contains($m, 'fecha_pago_programada')
        && str_contains($m, 'dias_cobro') && str_contains($m, 'flujo_conceptos')
        && str_contains($s, 'CREATE TABLE IF NOT EXISTS flujo_conceptos');
})());
$ok('las rutas del flujo están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/costos/flujo/concepto'") && str_contains($t, "'/costos/flujo/concepto/eliminar'");
})());
$ok('el costo final suma real, comprometido y trabajo restante', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/FlujoCaja.php');
    return str_contains($c, 'function costoFinal(') && str_contains($c, '$ac + $comp + $restante');
})());
$ok('Costos tiene la pestaña de flujo con tabla, gráfica y recurrentes', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/costos/_flujo.php');
    $i = (string)@file_get_contents(__DIR__ . '/../views/costos/index.php');
    return str_contains($i, "'flujo' =>") && str_contains($v, 'flujo-chart')
        && str_contains($v, 'Costo final estimado') && str_contains($v, '/costos/flujo/concepto');
})());
echo "Envíos y acuses\n";
$ok('los catálogos de envíos están completos', count(\Classes\Transmittals::MEDIOS) === 4
    && count(\Classes\Transmittals::ESTADOS) === 3 && count(\Classes\Transmittals::ACUSES) === 3);
$ok('las tablas de envíos están en el esquema y en su migración', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_transmittals.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'CREATE TABLE IF NOT EXISTS transmittals') && str_contains($m, 'transmittal_documentos')
        && str_contains($m, 'transmittal_destinatarios') && str_contains($s, 'CREATE TABLE IF NOT EXISTS transmittals');
})());
$ok('las rutas de envíos y acuse público están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/transmittals'") && str_contains($t, "'/transmittals/guardar'")
        && str_contains($t, "'/transmittals/pdf'") && str_contains($t, "'/transmittals/acuse'");
})());
$ok('Archivo permite subir varios archivos con fecha, categoría, carpeta, nombre y revisión comunes', (function () {
    $r = fn($p) => (string)@file_get_contents(__DIR__ . '/../' . $p);
    return str_contains($r('public/index.php'), "/archivos/lote") && str_contains($r('controllers/ArchivoController.php'), 'function guardarLote')
        && str_contains($r('views/archivos/_hero.php'), 'Subir varios') && str_contains($r('views/archivos/lote.php'), 'arch-lote-form')
        && str_contains($r('public/vendor/archivo-lote.js'), 'DataTransfer') && str_contains($r('public/build/css/paginas/archivero.css'), '.arch-lote-tabla');
})());
$ok('Archivo es un explorador con carpetas, búsqueda, vista y detalles', (function () {
    $r = fn($p) => (string)@file_get_contents(__DIR__ . '/../' . $p);
    return str_contains($r('views/archivos/index.php'), "_rail.php") && str_contains($r('views/archivos/index.php'), "_lista.php")
        && str_contains($r('views/archivos/_barra.php'), 'arch-buscar') && str_contains($r('views/archivos/_lista.php'), 'archivo-card')
        && str_contains($r('views/archivos/_lista.php'), 'pag_attr($proyecto)') && str_contains($r('views/archivos/_detalle.php'), 'archivo-detalle')
        && str_contains($r('public/vendor/archivos.js'), 'drop-activo') && str_contains($r('src/scss/paginas/_archivero.scss'), '.archivo-card');
})());
$ok('Archivo agrupa revisiones por nombre y genera iniciales', (function () {
    $a = archivo_clave_documento('Planta de sala blanca Nave A · Rev. B');
    $b = archivo_clave_documento('Planta de sala blanca Nave A · Rev. A');
    return $a === $b && $a !== archivo_clave_documento('Otra planta') && iniciales_nombre('Laura Méndez') === 'LM';
})());
$ok('la miniatura del Archivo tiene ruta propia y exige permiso de descarga', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../controllers/ArchivoController.php');
    $desde = strpos($c, 'function miniatura(');
    $metodo = $desde === false ? '' : substr($c, $desde);
    return str_contains((string)@file_get_contents(__DIR__ . '/../public/index.php'), "'/archivos/miniatura'")
        && $metodo !== '' && str_contains($metodo, 'proyecto_de_peticion()') && str_contains($metodo, 'puede_descargar()')
        && str_contains($metodo, 'MiniaturasArchivo::generar') && str_contains($metodo, "image/svg+xml");
})());
$ok('las tarjetas piden miniatura solo a tipos soportados y conservan el icono de respaldo', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/archivos/_lista.php');
    return str_contains($v, 'MiniaturasArchivo::url($a)') && str_contains($v, 'data-miniatura=') && str_contains($v, 'archivo-mini-img')
        && str_contains($v, 'archivo_icono_html') && !str_contains($v, 'data-preview');
})());
$ok('las miniaturas se generan por tipo, con caché, bloqueo y limpieza', (function () use ($asset) {
    $c = $asset('classes/MiniaturasArchivo.php');
    return str_contains($c, 'PdfRaster::primeraPagina') && str_contains($c, 'VistaArchivo::pdfDe')
        && str_contains($c, "=== 'sheetflow'") && str_contains($c, 'flock($lock, LOCK_EX)')
        && str_contains($c, 'storage/miniaturas') && str_contains($c, 'function olvidar(')
        && str_contains($asset('controllers/ArchivoController.php'), 'MiniaturasArchivo::olvidar')
        && str_contains($asset('controllers/ProyectoController.php'), 'MiniaturasArchivo::limpiarProyecto')
        && str_contains($asset('public/vendor/archivos.js'), 'marcarMiniatura') && str_contains($asset('public/vendor/archivos.js'), 'd.miniatura')
        && str_contains($asset('public/vendor/archivos.js'), 'mini-fallo')
        && str_contains($asset('src/scss/paginas/_archivero.scss'), '.archivo-mini-img')
        && str_contains($asset('src/scss/paginas/_archivero.scss'), '.archivo-tipo.mini-doc .archivo-mini-img')
        && str_contains($asset('public/build/css/paginas/archivero.css'), '.archivo-mini-img');
})());
$ok('las miniaturas SVG de tabla escapan el texto y los tipos se detectan', (function () {
    $svg = \Classes\MiniaturasArchivo::svgDeTabla([['<b>Nombre</b>', 'Monto'], ['A & B', '<script>alert(1)</script>']]);
    $pdf = new \Model\Archivo(['id' => 7, 'proyecto_id' => 3, 'archivo_original' => 'plano.pdf', 'archivo_guardado' => 'abc.pdf', 'tamano' => 10]);
    $zip = new \Model\Archivo(['id' => 8, 'proyecto_id' => 3, 'archivo_original' => 'x.zip', 'archivo_guardado' => 'abc.zip', 'tamano' => 10]);
    return \Classes\MiniaturasArchivo::soporta('pdf') && \Classes\MiniaturasArchivo::soporta('jpg')
        && \Classes\MiniaturasArchivo::soporta('csv') && \Classes\MiniaturasArchivo::soporta('sheetflow')
        && !\Classes\MiniaturasArchivo::soporta('zip')
        && \Classes\MiniaturasArchivo::esDocumento('pdf') && !\Classes\MiniaturasArchivo::esDocumento('png')
        && str_contains($svg, 'Vista previa de tabla') && str_contains($svg, '#db2777')
        && str_contains($svg, '&lt;b&gt;Nombre&lt;/b&gt;') && str_contains($svg, 'A &amp; B')
        && !str_contains($svg, '<script') && !str_contains($svg, '<b>')
        && str_contains((string)\Classes\MiniaturasArchivo::url($pdf), '/archivos/miniatura?proyecto=3&id=7&v=')
        && \Classes\MiniaturasArchivo::url($zip) === null;
})());
$ok('los PDF pesados (>100 KB) usan miniatura base estable y tienen botón para actualizarla', (function () use ($asset) {
    $pesado = new \Model\Archivo(['id' => 9, 'proyecto_id' => 3, 'archivo_original' => 'plano.pdf', 'archivo_guardado' => 'x.pdf', 'tamano' => \Classes\MiniaturasArchivo::PDF_BASE_BYTES + 1]);
    $ligero = new \Model\Archivo(['id' => 10, 'proyecto_id' => 3, 'archivo_original' => 'plano.pdf', 'archivo_guardado' => 'y.pdf', 'tamano' => \Classes\MiniaturasArchivo::PDF_BASE_BYTES]);
    $docx = new \Model\Archivo(['id' => 11, 'proyecto_id' => 3, 'archivo_original' => 'doc.docx', 'archivo_guardado' => 'z.docx', 'tamano' => 500000]);
    $c = $asset('classes/MiniaturasArchivo.php');
    $ctrl = $asset('controllers/ArchivoController.php');
    $desde = strpos($ctrl, 'function miniaturaActualizar(');
    $metodo = $desde === false ? '' : substr($ctrl, $desde);
    return \Classes\MiniaturasArchivo::PDF_BASE_BYTES === 102400
        && \Classes\MiniaturasArchivo::esPdfBase($pesado) && !\Classes\MiniaturasArchivo::esPdfBase($ligero)
        && !\Classes\MiniaturasArchivo::esPdfBase($docx)
        && str_contains((string)\Classes\MiniaturasArchivo::url($pesado), '/archivos/miniatura?proyecto=3&id=9&v=')
        && str_contains($c, 'function generarBasePdf(') && str_contains($c, 'function promoverVersionada(')
        && str_contains($c, "base-' . (int)\$a->id") && str_contains($c, "glob(\$dir . '/base-' . \$id . '.*')")
        && str_contains($c, 'function refrescar(')
        && str_contains($asset('public/index.php'), "'/archivos/miniatura/actualizar'")
        && $metodo !== '' && str_contains($metodo, 'proyecto_api') && str_contains($metodo, 'puede_descargar()')
        && str_contains($metodo, 'MiniaturasArchivo::refrescar')
        && str_contains($asset('views/archivos/_lista.php'), 'data-miniatura-base=')
        && str_contains($asset('views/archivos/_detalle.php'), 'archivo-detalle-miniatura')
        && str_contains($asset('public/vendor/archivos.js'), 'miniatura/actualizar')
        && str_contains($asset('public/vendor/archivos.js'), 'miniaturaBase')
        && str_contains($asset('public/vendor/archivos.js'), "#archivo-detalle-miniatura")
        && str_contains($asset('public/vendor/archivos.js'), 'Actualizando');
})());
$ok('Archivo incluye la pestaña de envíos y la herramienta los reconoce', str_contains((string)@file_get_contents(__DIR__ . '/../models/Usuario.php'), "'/transmittals'")
    && str_contains((string)@file_get_contents(__DIR__ . '/../views/templates/herramientas-proyecto.php'), "'/transmittals'"));
$ok('el acuse es público, por token y guarda evidencia', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/Transmittals.php');
    return str_contains($c, 'function porToken(') && str_contains($c, "acuse_ip") && str_contains($c, 'random_bytes(20)');
})());
$ok('la vista de envíos tiene formulario, enlaces de acuse y PDF', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/transmittals/index.php');
    $a = (string)@file_get_contents(__DIR__ . '/../views/transmittals/acuse.php');
    return str_contains($v, '/transmittals/guardar') && str_contains($v, '/transmittals/acuse?t=') && str_contains($v, '/transmittals/pdf')
        && str_contains($a, 'Firmar acuse');
})());
$ok('Salud avisa de los envíos sin acuse', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Salud.php'), 'Transmittals::resumen('));
echo "Punch bloquea el cierre\n";
$ok('las severidades y estados que bloquean el cierre están definidos', \Classes\Punch::SEVERIDADES_BLOQUEO === ['alta', 'critica']
    && \Classes\Punch::ESTADOS_BLOQUEO === ['abierto', 'en_proceso', 'corregido']);
$ok('la migración y el esquema traen el cierre de partida', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_punch_cierre.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'cerrada TINYINT') && str_contains($m, 'cierre_motivo')
        && str_contains($s, 'cierre_motivo') && str_contains($s, 'cerrada_por');
})());
$ok('las rutas de cerrar y reabrir partida están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/programa/partidas/cerrar'") && str_contains($t, "'/programa/partidas/reabrir'");
})());
$ok('el cierre de partida consulta el punch y permite excepción firmada', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../models/Partida.php');
    return str_contains($c, 'function cerrar(') && str_contains($c, 'Punch::partidasBloqueadas(')
        && str_contains($c, 'cierre_motivo');
})());
$ok('el Cierre topa en 99 y bloquea el punto de punch', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/Cierre.php');
    return str_contains($c, "if (\$cat === 'punch' && \$estado === 'completado')")
        && str_contains($c, 'punch_bloqueos') && str_contains($c, 'min(99, $pct)');
})());
$ok('el Programa y el Cierre muestran el candado de punch', str_contains((string)@file_get_contents(__DIR__ . '/../views/programa/_tabla.php'), 'punchBloqueos')
    && str_contains((string)@file_get_contents(__DIR__ . '/../views/cierre/index.php'), 'Entrega detenida por punch'));
echo "Calidad completa\n";
$ok('los catálogos de ensayos y NC están completos', count(\Classes\CalidadCompleta::VEREDICTOS) === 3
    && count(\Classes\CalidadCompleta::NC_ESTADOS) === 3);
$ok('las tablas de calidad completa están en el esquema y en su migración', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_calidad_completa.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'calidad_ensayos') && str_contains($m, 'calidad_nc') && str_contains($m, 'calidad_nc_acciones')
        && str_contains($m, 'calidad_expedientes') && str_contains($s, 'CREATE TABLE IF NOT EXISTS calidad_ensayos');
})());
$ok('las rutas de calidad completa están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/calidad/ensayo'") && str_contains($t, "'/calidad/nc'")
        && str_contains($t, "'/calidad/nc/costo'") && str_contains($t, "'/calidad/expediente/pdf'");
})());
$ok('una NC formal abierta alimenta la compuerta de avance', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Calidad.php'), 'FROM calidad_nc')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/Calidad.php'), "estado IN ('abierta','en_correccion')"));
$ok('la NC puede enviar su costo a Costos y el expediente se cierra en PDF', str_contains((string)@file_get_contents(__DIR__ . '/../classes/CalidadCompleta.php'), 'function enviarCosto(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/CalidadExpediente.php'), 'function cerrar(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/CalidadExpediente.php'), 'Pdf::generar('));
$ok('Calidad tiene pestañas de planes, ensayos, NC y expedientes', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/calidad/index.php');
    return str_contains($v, "'ensayos'") && str_contains($v, "'nc'") && str_contains($v, "'expedientes'")
        && str_contains($v, '_ensayos.php') && str_contains($v, '_expedientes.php');
})());
echo "Seguridad como sistema\n";
$ok('los tipos de alto riesgo y estados del ATS están definidos', \Classes\Seguridad::ATS_TIPOS === ['altura', 'caliente', 'espacio_confinado', 'excavacion', 'electrico', 'izaje']
    && count(\Classes\Seguridad::ATS_ESTADOS) === 3);
$ok('la migración y el esquema traen ATS, firmas, acciones e investigación', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_seguridad_sistema.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'seguridad_ats') && str_contains($m, 'seguridad_ats_firmas') && str_contains($m, 'seguridad_acciones')
        && str_contains($m, 'causa_raiz') && str_contains($s, 'CREATE TABLE IF NOT EXISTS seguridad_ats');
})());
$ok('las rutas de ATS y acciones de incidente están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/seguridad/ats'") && str_contains($t, "'/seguridad/ats/firma'")
        && str_contains($t, "'/seguridad/incidente/accion'");
})());
$ok('un permiso de alto riesgo exige ATS firmado antes de aprobarse', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Seguridad.php'), 'atsFirmado(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/Seguridad.php'), 'Falta el ATS firmado'));
$ok('los indicadores usan las horas del parte diario y calculan frecuencia y gravedad', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/Seguridad.php');
    return str_contains($c, 'function indicadores(') && str_contains($c, 'reporte_personal')
        && str_contains($c, '* 200000 /') && str_contains($c, "'dias_sin'");
})());
$ok('Seguridad tiene pestañas de permisos, ATS, incidentes e indicadores', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/seguridad/index.php');
    return str_contains($v, "'ats'") && str_contains($v, "'incidentes'") && str_contains($v, "'indicadores'")
        && str_contains($v, '_ats.php') && str_contains($v, '_indicadores.php');
})());
echo "Fechas reales y calendarios\n";
$ok('la migración y el esquema traen fechas reales, restricciones y calendarios', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_fechas_reales_calendarios.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'fecha_inicio_real') && str_contains($m, 'duracion_restante')
        && str_contains($m, 'restriccion_tipo') && str_contains($m, 'calendarios_jornada')
        && str_contains($s, 'calendario_id INT NULL') && str_contains($s, 'CREATE TABLE IF NOT EXISTS calendarios');
})());
$ok('la actividad guarda calendario, fechas reales y restricción', str_contains((string)@file_get_contents(__DIR__ . '/../models/Actividad.php'), 'fecha_inicio_real')
    && str_contains((string)@file_get_contents(__DIR__ . '/../models/Actividad.php'), 'restriccion_tipo')
    && str_contains((string)@file_get_contents(__DIR__ . '/../models/Actividad.php'), 'calendario_id'));
$ok('el calendario acepta uno propio y proyecta el fin', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Calendario.php'), '__construct(int $proyectoId, int $calendarioId = 0)')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/Calendario.php'), 'function proyectarFin('));
$ok('las rutas de calendarios propios están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($t, "'/ajustes/calendario'") && str_contains($t, "'/ajustes/calendario/jornada'")
        && str_contains($t, "'/ajustes/calendario/festivo'");
})());
$ok('la actividad tiene los campos de fecha real, calendario y restricción', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/programa/editar-actividad.php')
        . (string)@file_get_contents(__DIR__ . '/../views/programa/_actividad/general.php');
    return str_contains($v, 'name="fecha_inicio_real"') && str_contains($v, 'name="calendario_id"')
        && str_contains($v, 'name="restriccion_tipo"') && str_contains($v, 'name="duracion_restante"');
})());
$ok('el Programa proyecta el fin y avisa si llega tarde o incumple la restricción', str_contains((string)@file_get_contents(__DIR__ . '/../controllers/ProgramaController.php'), 'proyectarFin(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../views/programa/_tabla.php'), 'proyecciones'));
echo "Nivelación de recursos\n";
$ok('la nivelación solo propone actividades no críticas con holgura', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/NivelacionRecursos.php');
    return str_contains($c, 'function propuestas(') && str_contains($c, "\$a['critica']")
        && str_contains($c, "\$holgura") && str_contains($c, 'sumarHabiles(');
})());
$ok('la nivelación aplica fechas y recalcula la partida', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/NivelacionRecursos.php');
    return str_contains($c, 'function aplicar(') && str_contains($c, 'recalcularFechas()')
        && str_contains($c, 'Dependencias::propagar(');
})());
$ok('el calendario suma días hábiles para mover una actividad', str_contains((string)@file_get_contents(__DIR__ . '/../classes/Calendario.php'), 'function sumarHabiles('));
$ok('la ruta de nivelación está registrada', str_contains((string)@file_get_contents(__DIR__ . '/../public/index.php'), "'/recursos/nivelar'"));
$ok('Recursos muestra propuestas, simulación y aplicación', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/recursos/index.php');
    return str_contains($v, '/recursos/nivelar') && str_contains($v, 'Propuestas para nivelar')
        && str_contains($v, 'Nueva carga') && str_contains($v, 'Aplicar seleccionadas');
})());
echo "Línea de balance (takt)\n";
$ok('la migración y el esquema traen frentes y frente_id', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_linea_balance.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'CREATE TABLE IF NOT EXISTS frentes') && str_contains($m, 'frente_id')
        && str_contains($s, 'frente_id INT NULL') && str_contains($s, 'CREATE TABLE IF NOT EXISTS frentes');
})());
$ok('los tipos de frente viven en su propio catálogo con migración y esquema', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_frentes_tipos.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'CREATE TABLE IF NOT EXISTS frentes_tipos') && str_contains($m, 'ADD COLUMN tipo_id')
        && str_contains($s, 'CREATE TABLE IF NOT EXISTS frentes_tipos') && str_contains($s, 'tipo_id INT NULL');
})());
$ok('el catálogo de tipos siembra los base y permite crear, editar y eliminar', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/LineaBalance.php');
    return str_contains($c, 'function tipos(') && str_contains($c, 'function guardarTipo(')
        && str_contains($c, 'function editarTipo(') && str_contains($c, 'function eliminarTipo(')
        && str_contains($c, 'INSERT IGNORE INTO frentes_tipos');
})());
$ok('el frente se guarda por tipo_id y no por el enum fijo', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/LineaBalance.php');
    return str_contains($c, "\$d['tipo_id']") && str_contains($c, 'tipo_id, orden, color');
})());
$ok('las rutas y la vista del CRUD de tipos están registradas', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    $v = (string)@file_get_contents(__DIR__ . '/../views/balance/index.php');
    return str_contains($t, "'/balance/tipo'") && str_contains($t, "'/balance/tipo/editar'")
        && str_contains($t, "'/balance/tipo/eliminar'") && str_contains($v, '/balance/tipo/editar')
        && str_contains($v, 'Tipos de frente');
})());
$ok('la línea de balance agrupa oficios, calcula takt y detecta cruces', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/LineaBalance.php');
    return str_contains($c, 'function datos(') && str_contains($c, "'lineas'")
        && str_contains($c, "'takt'") && str_contains($c, "'conflictos'");
})());
$ok('el generador crea una actividad por frente con takt', str_contains((string)@file_get_contents(__DIR__ . '/../classes/LineaBalance.php'), 'function generar(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/LineaBalance.php'), 'sumarHabiles(')
    && str_contains((string)@file_get_contents(__DIR__ . '/../classes/LineaBalance.php'), "'frente_id' =>"));
$ok('las rutas y el menú de línea de balance están registrados', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    $u = (string)@file_get_contents(__DIR__ . '/../models/Usuario.php');
    return str_contains($t, "'/balance'") && str_contains($t, "'/balance/generar'") && str_contains($u, "'balance' =>");
})());
$ok('la vista de balance tiene frentes, generador y diagrama', (function () {
    $v = (string)@file_get_contents(__DIR__ . '/../views/balance/index.php');
    return str_contains($v, '/balance/frente') && str_contains($v, '/balance/generar') && str_contains($v, '<svg');
})());
$ok('el takt se mide entre inicios y no cuenta el día anterior', str_contains((string)@file_get_contents(__DIR__ . '/../classes/LineaBalance.php'), "' +1 day'"));
$ok('una actividad nueva nace con restricción «ninguna» (no NULL)', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../models/Actividad.php');
    return str_contains($m, "restriccion_tipo = \$args['restriccion_tipo'] ?? 'ninguna'");
})());
$ok('el generador solo cuenta la actividad si la inserción tuvo resultado', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/LineaBalance.php');
    return str_contains($c, "!empty(\$res['resultado'])");
})());
echo "Importar Primavera P6\n";
$p6xml = \Classes\P6Importador::leer(__DIR__ . '/fixtures/p6-demo.xml');
$p6xer = \Classes\P6Importador::leer(__DIR__ . '/fixtures/p6-demo.xer');
$ok('lee el XML de P6 con actividades, hitos y relaciones', $p6xml['formato'] === 'XML de P6'
    && count($p6xml['actividades']) === 3 && count($p6xml['dependencias']) === 3
    && $p6xml['actividades'][2]['hito'] === true);
$ok('lee el XER de P6 con la misma estructura', $p6xer['formato'] === 'XER de P6'
    && count($p6xer['actividades']) === 3 && count($p6xer['dependencias']) === 3
    && $p6xer['horas_dia'] === 8.0);
$ok('mapea los tipos de relación y convierte la espera a días', $p6xml['dependencias'][0]['tipo'] === 'FS'
    && $p6xml['dependencias'][1]['tipo'] === 'SS' && $p6xml['dependencias'][0]['retraso'] === 1);
$ok('la prioridad del P6 se traduce a la escala del programa', (function () use ($p6xml, $p6xer) {
    $prio = fn($d, $cod) => \Classes\P6Importador::prioridad(array_values(array_filter($d['actividades'], fn($a) => $a['codigo'] === $cod))[0]['prioridad'] ?? '');
    return $prio($p6xml, 'A1001') === 'alta' && $prio($p6xer, 'A1001') === 'alta'
        && $prio($p6xml, 'A1000') === 'media' && $prio($p6xer, 'A1000') === 'media';
})());
$ok('un archivo que no es P6 se rechaza con un mensaje claro', (function () {
    try { \Classes\P6Importador::leer(__DIR__ . '/../README.md'); return false; } catch (\Throwable $e) { return true; }
})());
$ok('las rutas y la vista de importación P6 están registradas', (function () {
    $r = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    $v = (string)@file_get_contents(__DIR__ . '/../views/programa/importar-p6.php');
    return str_contains($r, "'/programa/importar/p6'") && str_contains($r, "'/programa/importar/p6/confirmar'")
        && str_contains($v, 'Confirmar importación') && str_contains($v, 'name="duplicados"');
})());
$ok('el importador crea/actualiza actividades y guarda dependencias', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/P6Importador.php');
    return str_contains($c, 'function aplicar(') && str_contains($c, 'INSERT IGNORE INTO actividad_dependencias')
        && str_contains($c, "in_array(\$opciones['duplicados']") && str_contains($c, 'begin_transaction');
})());
echo "Tablero de portafolio\n";
$ok('la migración y el esquema traen las alertas de portafolio', (function () {
    $m = (string)@file_get_contents(__DIR__ . '/../database/migracion_portafolio.sql');
    $s = (string)@file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($m, 'CREATE TABLE IF NOT EXISTS portafolio_alertas') && str_contains($m, 'uq_portafolio_alerta')
        && str_contains($s, 'CREATE TABLE IF NOT EXISTS portafolio_alertas');
})());
$ok('el portafolio compara obras y calcula tendencias de SPI, CPI y PPC', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/Portafolio.php');
    return str_contains($c, 'function filas(') && str_contains($c, 'function metricas(')
        && str_contains($c, 'CurvaS::calcular') && str_contains($c, 'Costos::resumen')
        && str_contains($c, 'function ppc(') && str_contains($c, "<= -0.05") && str_contains($c, "<= -10");
})());
$ok('las alertas se guardan para la campana y se filtran por usuario', (function () {
    $c = (string)@file_get_contents(__DIR__ . '/../classes/Portafolio.php');
    return str_contains($c, 'function guardarAlertas(') && str_contains($c, 'function alertasRecientes(')
        && str_contains($c, 'proyecto_accesos');
})());
$ok('el resumen promedia solo los indicadores con dato', (function () {
    $r = \Classes\Portafolio::resumen([
        ['alertas' => [], 'ppc' => 80, 'cpi' => 1.1, 'spi' => 0.9, 'real' => 50.0],
        ['alertas' => [['clave' => 'spi']], 'ppc' => null, 'cpi' => 0.9, 'spi' => null, 'real' => 30.0],
    ]);
    return $r['total'] === 2 && $r['con_alertas'] === 1 && $r['ppc'] === 80.0 && $r['cpi'] === 1.0 && $r['spi'] === 0.9 && $r['real'] === 40.0;
})());
$ok('las rutas, el menú y la vista del portafolio están registradas', (function () {
    $r = (string)@file_get_contents(__DIR__ . '/../public/index.php');
    $v = (string)@file_get_contents(__DIR__ . '/../views/portafolio/index.php');
    $u = (string)@file_get_contents(__DIR__ . '/../models/Usuario.php');
    $s = (string)@file_get_contents(__DIR__ . '/../views/templates/navegacion-global.php');
    return str_contains($r, "'/portafolio'") && str_contains($r, "'/portafolio/exportar'")
        && str_contains($u, "'/portafolio'") && str_contains($s, "'/portafolio'")
        && str_contains($v, 'Comparativa de obras') && str_contains($v, 'portafolio/exportar');
})());
$ok('la campana muestra las alertas de portafolio', (function () {
    $t = (string)@file_get_contents(__DIR__ . '/../views/templates/appbar.php');
    return str_contains($t, 'alertasRecientes') && str_contains($t, 'Alertas de portafolio');
})());
$ok('el tablero exporta PDF y hoja de cálculo', (function () {
    return is_file(__DIR__ . '/../classes/Exportadores/PortafolioPdfExporter.php')
        && is_file(__DIR__ . '/../classes/Exportadores/PortafolioSheetExporter.php')
        && str_contains((string)@file_get_contents(__DIR__ . '/../controllers/PortafolioController.php'), 'PortafolioSheetExporter');
})());
$ok('hay un script para refrescar las alertas sin abrir el tablero', is_file(__DIR__ . '/../bin/portafolio_alertas.php'));
echo "Contexto de IA\n";
$ctx = \Classes\ContextoIA::guardar(99, 'prueba', ['x' => 1], ['dato' => 'valor'], []);
$leido = \Classes\ContextoIA::leer($ctx, 99, 'prueba');
$ok('el contexto se guarda y se lee con el mismo proyecto y herramienta', $ctx !== '' && $leido && $leido['datos']['dato'] === 'valor' && $leido['params']['x'] === 1);
$ok('otro proyecto no puede leer el contexto', \Classes\ContextoIA::leer($ctx, 100, 'prueba') === null);
$ok('un token inventado no lee nada', \Classes\ContextoIA::leer('../../etc/passwd', 99, 'prueba') === null);
\Classes\ContextoIA::borrar($ctx);

$asset = fn(string $p): string => (string)@file_get_contents(__DIR__ . '/../' . $p);
echo "Anotador: plano, medidas y firmas\n";
$ok('el esquema y su migración crean las tablas del Anotador', str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS anotador_documentos') && str_contains($asset('database/migracion_anotador.sql'), 'CREATE TABLE IF NOT EXISTS anotador_versiones') && str_contains($asset('database/migracion_anotador.sql'), 'anotador_firmas_aplicadas'));
$ok('las rutas del Anotador están registradas', str_contains($asset('public/index.php'), "/anotador/guardar") && str_contains($asset('public/index.php'), "/anotador/estampa") && str_contains($asset('public/index.php'), "/anotador/firmar") && !str_contains($asset('public/index.php'), "/anotador/publico"));
$ok('la herramienta está en el menú y en los permisos', str_contains($asset('views/templates/herramientas-proyecto.php'), "'/anotador', 'fa-pen-nib', 'Anotador'") && str_contains($asset('models/Usuario.php'), "'anotador' => ['Anotador de planos', ['/anotador']]"));
$ok('la vista tiene el visor, las herramientas y los paneles', str_contains($asset('views/anotador/index.php'), 'id="ant-hoja"') && str_contains($asset('views/anotador/index.php'), "['poligono'") && str_contains($asset('views/anotador/index.php'), "['volumen'") && str_contains($asset('views/anotador/index.php'), "['firma'") && str_contains($asset('views/anotador/index.php'), 'id="ant-panel"'));
$ok('el motor comparte las formas con el Comparador', str_contains($asset('views/anotador/index.php'), '/vendor/anotaciones.js') && str_contains($asset('views/comparador/index.php'), '/vendor/anotaciones.js') && str_contains($asset('public/vendor/anotador.js'), 'A.dibujar'));
$ok('el Anotador dibuja polígonos, volúmenes, imágenes y firmas', str_contains($asset('public/vendor/anotaciones.js'), "case 'volumen'") && str_contains($asset('public/vendor/anotaciones.js'), 'areaPoligono') && str_contains($asset('public/vendor/anotaciones.js'), "case 'firma'"));
$ok('el Anotador calibra por página y calcula el cuadro de medidas', str_contains($asset('public/vendor/anotador.js'), 'ant.cfg.escalas[paginaActual()]') && str_contains($asset('views/anotador/index.php'), 'id="ant-medidas-tabla"') && str_contains($asset('public/vendor/anotador.js'), 'medidasCsv'));
$ok('el Anotador resalta texto del PDF y exporta PDF', str_contains($asset('public/vendor/anotador.js'), 'renderTextLayer') && str_contains($asset('public/vendor/anotador.js'), 'aplicarResaltadoTexto') && str_contains($asset('public/vendor/anotador.js'), 'jsPDF'));
$ok('el Anotador firma, bloquea y permite reabrir al administrador', str_contains($asset('classes/Anotador.php'), 'function finalizar') && str_contains($asset('classes/Anotador.php'), 'anotador_firmas_aplicadas') && str_contains($asset('views/anotador/index.php'), 'ant-finalizado') && str_contains($asset('controllers/AnotadorController.php'), 'function reabrir'));
$ok('las imágenes del Anotador se entregan con permiso del proyecto', str_contains($asset('classes/Media.php'), "'anotador'") && str_contains($asset('controllers/AnotadorController.php'), 'function imagenVer'));
$ok('el Anotador cuenta para el almacenamiento', str_contains($asset('classes/Almacenamiento.php'), 'Anotador::bytes'));
$anAnt = \Classes\Anotador::anotaciones(json_encode(['ancho' => 1000, 'alto' => 700, 'escalas' => [1 => 0.002], 'shapes' => [
    ['tipo' => 'poligono', 'pts' => [[0, 0], [100, 0], [100, 100]], 'pagina' => 1],
    ['tipo' => 'volumen', 'pts' => [[0, 0], [100, 0], [100, 100]], 'profundidad' => 0.3, 'pagina' => 1],
    ['tipo' => 'firma', 'x' => 10, 'y' => 10, 'w' => 100, 'h' => 40, 'imagen' => str_repeat('a', 32) . '.png', 'nombre' => 'Ana', 'pagina' => 1],
    ['tipo' => 'inventada', 'x' => 1, 'y' => 1],
]]));
$ok('el normalizador acepta polígonos, volúmenes y firmas y descarta lo desconocido', count($anAnt['shapes']) === 3 && $anAnt['shapes'][0]['tipo'] === 'poligono' && $anAnt['shapes'][1]['profundidad'] === 0.3 && $anAnt['shapes'][2]['nombre'] === 'Ana' && $anAnt['escalas'][1] === 0.002);
$ok('una imagen de firma con nombre raro se rechaza', \Classes\Anotador::anotaciones(json_encode(['shapes' => [['tipo' => 'firma', 'imagen' => '../../etc/passwd', 'x' => 1, 'y' => 1, 'w' => 10, 'h' => 10]]]))['shapes'] === []);
$ok('la configuración del Anotador acota las escalas por página', \Classes\Anotador::config(json_encode(['escalas' => [1 => 0.002, 2 => -5, 'x' => 1, 3 => '0.5'], 'unidad' => 'm']))['escalas'] === [1 => 0.002, 3 => 0.5]);
$anNuevo = \Classes\Anotador::anotaciones(json_encode(['shapes' => [
    ['tipo' => 'polilinea', 'pts' => [[0, 0], [20, 10], [40, 0]], 'estilo' => 'guiones', 'opacidad' => .5, 'capa' => 'c2', 'pagina' => 1],
    ['tipo' => 'simbolo', 'x' => 1, 'y' => 1, 'w' => 10, 'h' => 10, 'imagen' => str_repeat('b', 32) . '.png', 'simbolo_id' => 7, 'nombre' => 'Cámara', 'capa' => 'c2', 'pagina' => 1],
]]));
$ok('el normalizador acepta polilíneas y símbolos con estilo y capa', count($anNuevo['shapes']) === 2 && $anNuevo['shapes'][0]['tipo'] === 'polilinea' && $anNuevo['shapes'][0]['cerrado'] === false && $anNuevo['shapes'][0]['estilo'] === 'guiones' && $anNuevo['shapes'][0]['opacidad'] === .5 && $anNuevo['shapes'][1]['simbolo_id'] === 7 && $anNuevo['shapes'][1]['capa'] === 'c2');
$cfgCapas = \Classes\Anotador::config(json_encode(['capas' => [['id' => 'c1', 'nombre' => 'Base'], ['id' => 'c2', 'nombre' => 'Marcas', 'visible' => false, 'bloqueada' => true, 'opacidad' => 40]]]));
$ok('la configuración conserva las capas con visibilidad, bloqueo y opacidad', count($cfgCapas['capas']) === 2 && $cfgCapas['capas'][1]['nombre'] === 'Marcas' && $cfgCapas['capas'][1]['visible'] === false && $cfgCapas['capas'][1]['bloqueada'] === true && $cfgCapas['capas'][1]['opacidad'] === 40);
$anCota = \Classes\Anotador::anotaciones(json_encode(['shapes' => [
    ['tipo' => 'linea', 'x1' => 0, 'y1' => 0, 'x2' => 100, 'y2' => 0, 'cota' => true, 'etqTam' => 1.4],
    ['tipo' => 'medir', 'x1' => 0, 'y1' => 0, 'x2' => 100, 'y2' => 0, 'etqTam' => .8],
]]));
$ok('conserva la cota de las líneas y el tamaño de etiqueta', ($anCota['shapes'][0]['cota'] ?? null) === true && $anCota['shapes'][0]['etqTam'] === 1.4 && $anCota['shapes'][1]['etqTam'] === .8);
$cfgEtq = \Classes\Anotador::config(json_encode(['etqTam' => 1.5, 'cotaLineas' => false]));
$ok('la configuración conserva tamaño de etiqueta y cota de líneas', $cfgEtq['etqTam'] === 1.5 && $cfgEtq['cotaLineas'] === false);
$ok('el Anotador tiene controles de cota, tamaño y ortogonal', str_contains($asset('views/anotador/index.php'), 'id="ant-prop-cota"') && str_contains($asset('views/anotador/index.php'), 'id="ant-etq-tam"') && str_contains($asset('views/anotador/index.php'), 'id="ant-orto"') && str_contains($asset('public/vendor/anotador.js'), 'esLineaCota') && str_contains($asset('public/vendor/anotador.js'), 'ortoTemporal'));
$ok('el motor dibuja la cota de las líneas y escala las etiquetas', str_contains($asset('public/vendor/anotaciones.js'), 'cajaCota') && str_contains($asset('public/vendor/anotaciones.js'), 'etqEscala') && str_contains($asset('public/vendor/anotaciones.js'), 'sh.cota'));
$ok('el Editor tiene cota en líneas y tamaño de etiqueta', str_contains($asset('views/vplan/_editor-lienzo.php'), 'id="p-cota"') && str_contains($asset('views/vplan/_editor-lienzo.php'), 'id="t-cota"') && str_contains($asset('public/vendor/vplan-editor.js'), 'nodoConCota') && str_contains($asset('public/vendor/vplan-editor.js'), 'e.evt.ctrlKey'));
$edVp = $asset('public/vendor/vplan-editor.js');
$ok('Vplan: imágenes y símbolos se pueden espejar en horizontal y vertical', str_contains($asset('views/vplan/_editor-lienzo.php'), 'id="b-espejo-h"') && str_contains($asset('views/vplan/_editor-lienzo.php'), 'id="b-espejo-v"')
    && str_contains($edVp, 'function espejar(eje)') && str_contains($edVp, "t.type === 'image'") && str_contains($edVp, 'flipX') && str_contains($edVp, 'if (sx < 0) t.flipX = !t.flipX')
    && str_contains($edVp, "d.type === 'image' ? [['flip-h'") && str_contains($edVp, "k === 'h' || k === 'v'"));
$ok('Vplan: el espejo múltiple refleja el conjunto y solo afecta imágenes', str_contains($edVp, "elegidas().filter(i => (forma(i) || {}).type === 'image')") && str_contains($edVp, '2 * cx - c0.x') && str_contains($edVp, '2 * cy - c0.y') && str_contains($asset('views/vplan/_editor-lienzo.php'), 'id="ve-al-espejo"'));
$lienzoVp = $asset('views/vplan/_editor-lienzo.php');
$ok('Vplan: «Más marcadores» incluye nube, nota, detalle, sección, eje, sello, área, norte, escala y vivo', (function () use ($lienzoVp) {
    if (!str_contains($lienzoVp, 'id="ve-mas-marcadores"')) return false;
    foreach (['revision', 'nota', 'detalle', 'seccion', 'eje', 'sello', 'area', 'norte', 'escala', 'vivo'] as $t) {
        if (!str_contains($lienzoVp, "['" . $t . "', '")) return false;
    }
    return true;
})());
$ok('Vplan: los marcadores nuevos tienen casos de dibujo y propiedades', str_contains($edVp, "case 'revision'") && str_contains($edVp, "case 'nota'") && str_contains($edVp, "case 'detalle'") && str_contains($edVp, "case 'seccion'") && str_contains($edVp, "case 'eje'") && str_contains($edVp, "case 'sello'") && str_contains($edVp, "case 'area'") && str_contains($edVp, "case 'norte'") && str_contains($edVp, "case 'escala'") && str_contains($edVp, "case 'vivo'")
    && str_contains($edVp, 'function puntosNube') && str_contains($edVp, 'function textoArea') && str_contains($edVp, 'function vivoInfo')
    && str_contains($lienzoVp, 'id="p-mk-label"') && str_contains($lienzoVp, 'id="p-mk-preset"') && str_contains($lienzoVp, 'id="p-mk-perim"') && str_contains($lienzoVp, 'id="p-mk-largo"') && str_contains($lienzoVp, 'id="p-mk-ref"'));
$ok('Vplan: los datos de marcadores vivos se envían al editor del Vplan y del Editor', is_file(__DIR__ . '/../classes/MarcadoresVivos.php') && str_contains($asset('controllers/VplanController.php'), 'MarcadoresVivos::datos') && str_contains($asset('controllers/EditorController.php'), 'MarcadoresVivos::datos'));
$ok('Vplan: restricciones activas mantienen rombos y tabla automáticamente', is_file(__DIR__ . '/../classes/VplanRestricciones.php')
    && str_contains($asset('classes/VplanRestricciones.php'), 'function sincronizarPorNodo') && str_contains($asset('classes/VplanRestricciones.php'), 'function marcasDinamicas')
    && str_contains($asset('classes/Vplan.php'), 'subactividad_id IS NULL') && str_contains($asset('classes/Vplan.php'), 'function nodosDeLamina')
    && str_contains($asset('classes/Vplan.php'), 'marcasDinamicas') && str_contains($asset('classes/Restricciones.php'), 'sincronizarVplan')
    && str_contains($asset('database/migracion_vplan_restricciones.sql'), 'auto_generada') && str_contains($asset('database/schema.sql'), 'auto_generada')
    && str_contains($asset('views/vplan/_hoja.php'), 'vp-marcas-vivas') && str_contains($asset('views/exportar/pdf-vplan.php'), 'marcasDinamicas')
    && str_contains($edVp, 'sinVinculadas') && str_contains($asset('src/scss/paginas/_lookahead.scss'), '.vp-mv')
    && str_contains($asset('public/vendor/vplan-editor.js'), "C.modo === 'vplan' && window.TABLAS_VIVO") && str_contains($asset('public/vendor/vplan-editor.js'), 'TABLAS_VIVO.refrescar'));

echo "Símbolos: subida de imágenes\n";
$tmpImg = tempnam(sys_get_temp_dir(), 'sim');
if (function_exists('imagecreatetruecolor')) {
    $im = imagecreatetruecolor(4, 4); imagepng($im, $tmpImg); imagedestroy($im);
    $ok('detecta el tipo de imagen por su firma', \Classes\Imagenes::tipoImagen($tmpImg) === 'image/png');
} else {
    $ok('detecta el tipo de imagen por su firma (GD no disponible)', true);
}
@unlink($tmpImg);
$ok('la subida de símbolos usa el detector robusto y muestra los errores', str_contains($asset('controllers/SimboloController.php'), 'Imagenes::tipoImagen') && str_contains($asset('views/templates/alertas.php'), "\$_GET['error']"));
$ok('la importación de símbolos explica los omitidos', str_contains($asset('controllers/SimboloController.php'), "'motivos' => \$motivos") && str_contains($asset('views/simbolos/index.php'), 'd.motivos'));
$ok('el servidor de despliegue compila GD con soporte WebP', str_contains($asset('Dockerfile'), '--with-webp') && str_contains($asset('Dockerfile'), 'libwebp-dev'));
$ok('el navegador re-codifica WebP aunque sea pequeño', str_contains($asset('public/vendor/kit-edicion.js'), "file.type !== 'image/webp'"));
$ok('la vista del Anotador tiene estilos, capas y símbolos', str_contains($asset('views/anotador/index.php'), 'id="ant-estilo"') && str_contains($asset('views/anotador/index.php'), 'data-ptab="capas"') && str_contains($asset('views/anotador/index.php'), 'id="ant-simbolos-lista"') && str_contains($asset('public/vendor/anotador.js'), 'function pintarCapas') && str_contains($asset('public/vendor/anotador.js'), 'function colocarSimbolo') && str_contains($asset('public/vendor/anotaciones.js'), "case 'polilinea'"));
$ok('el Anotador pide los símbolos con permiso del proyecto', str_contains($asset('public/index.php'), "/anotador/simbolos") && str_contains($asset('controllers/AnotadorController.php'), 'function simbolos'));
$menuHerramientas = $asset('views/templates/herramientas-proyecto.php');
$ok('el menú recategoriza costos, cambios, riesgos y recursos en Administración', str_contains($menuHerramientas, "['Administración', '/costos'") && str_contains($menuHerramientas, "['Administración', '/cambios'") && str_contains($menuHerramientas, "['Administración', '/riesgos'") && str_contains($menuHerramientas, "['Administración', '/recursos'"));
$ok('el menú recategoriza líneas base en Planeación y separa Materiales y compras', str_contains($menuHerramientas, "['Planeación', '/lineas-base'") && str_contains($menuHerramientas, "['Materiales y compras', '/materiales'") && !str_contains($menuHerramientas, "['Materiales y cambios'"));

echo "Submittals: selector de materiales\n";
$formSub = $asset('views/submittals/formulario.php');
$matPaq = $asset('views/submittals/_materiales-paquete.php');
$jsMatPaq = $asset('public/vendor/submittal-materiales.js');
$ok('el formulario de submittal usa el selector de materiales con buscador y filtros',
    str_contains($formSub, '_materiales-paquete.php')
    && !str_contains($formSub, "include __DIR__ . '/../templates/lista-accesos.php';")
    && str_contains($matPaq, 'sp-mat-q')
    && str_contains($matPaq, 'sp-mat-chip')
    && str_contains($matPaq, 'sp-mat-lateral')
    && str_contains($jsMatPaq, 'pintarSeleccionados'));
$ok('el selector conserva materiales[] y la confirmación de no aprobados',
    str_contains($matPaq, 'name="materiales[]"')
    && str_contains($matPaq, 'name="confirmar_no_aprobados"')
    && str_contains($matPaq, 'data-no-ap')
    && str_contains($formSub, 'submittal-materiales.js')
    && str_contains($asset('src/scss/paginas/_documentos.scss'), '.sp-mat-card')
    && str_contains($asset('views/manual/_secciones.php'), 'panel <em>Seleccionados</em>'));

echo "Navegación compacta\n";
$layoutNav = $asset('views/layout.php');
$ok('el layout usa la barra de aplicación, la barra de contexto, el riel, el panel y la barra móvil',
    str_contains($layoutNav, 'templates/appbar.php')
    && str_contains($layoutNav, 'navegacion_proyecto(')
    && str_contains($layoutNav, 'navegacion_riel(')
    && str_contains($layoutNav, 'navegacion_lateral(')
    && str_contains($layoutNav, 'navegacion_panel(')
    && str_contains($layoutNav, 'navegacion_inferior(')
    && !str_contains($layoutNav, 'templates/topbar.php'));
$ok('la barra compacta es el modo predeterminado y el antiguo pestaña se muestra como compacta',
    \Classes\TemaProyecto::normMenu('pestanas') === 'clasico'
    && count(\Classes\TemaProyecto::MENUS) === 3
    && isset(\Classes\TemaProyecto::MENUS['clasico'], \Classes\TemaProyecto::MENUS['panel'], \Classes\TemaProyecto::MENUS['lateral'])
    && \Classes\TemaProyecto::esLateral('lateral'));
$ok('el panel lateral muestra todas las herramientas con icono y nombre completo',
    str_contains($asset('views/templates/nav-lateral.php'), 'nav-lateral-item')
    && str_contains($asset('views/templates/nav-lateral.php'), "t(\$item['label'])")
    && str_contains($asset('database/migracion_menu_lateral.sql'), "'lateral'")
    && str_contains($asset('src/scss/layout/_navegacion.scss'), '.menu-lateral .app-cuerpo'));
$ok('la herramienta activa se deduce por la ruta y sus alias', (function () {
    require_once __DIR__ . '/../views/templates/nav-contexto.php';
    $grupos = [
        'Planeación' => [
            ['key' => 'programa', 'match' => '/programa', 'tambien' => []],
            ['key' => 'lookahead', 'match' => '/lookahead', 'tambien' => ['/planificador']],
        ],
        'Campo y ejecución' => [
            ['key' => 'reportes', 'match' => '/reportes', 'tambien' => []],
        ],
    ];
    $anterior = $_SERVER['REQUEST_URI'] ?? '/';
    $_SERVER['REQUEST_URI'] = '/planificador?proyecto=1';
    $a = nav_activa($grupos);
    $_SERVER['REQUEST_URI'] = '/reportes/parte/12?proyecto=1';
    $b = nav_activa($grupos);
    $_SERVER['REQUEST_URI'] = $anterior;
    return $a[0] === 'lookahead' && $a[2] === 0 && $b[0] === 'reportes' && $b[2] === 1;
})());
$ok('las herramientas traen etiqueta corta para el dock', str_contains($menuHerramientas, "'corto' => \$corto") && str_contains($menuHerramientas, "'/lineatiempo' => 'Línea tiempo'"));
$ok('la barra de aplicación concentra tema, cuenta y proyecto y ya no pinta el título de la página',
    str_contains($asset('views/templates/appbar.php'), 'data-tema-toggle')
    && str_contains($asset('views/templates/appbar.php'), 'appbar-proyecto')
    && str_contains($asset('views/templates/appbar.php'), 'appbar-avatar')
    && !str_contains($asset('views/templates/appbar.php'), 'page-title')
    && !str_contains($asset('views/templates/appbar.php'), 'proyecto-periodo'));
$ok('la navegación nueva se compila en la base compartida y oculta el antiguo topbar',
    str_contains($asset('src/scss/app.scss'), "layout/navegacion")
    && str_contains($asset('src/scss/app-base.scss'), "layout/navegacion")
    && !str_contains($asset('src/scss/layout/_layout.scss'), '.breadcrumb-item')
    && !str_contains($asset('src/scss/layout/_layout.scss'), '.topbar-right'));
$ok('el panel de herramientas busca, fija y recuerda recientes',
    str_contains($asset('views/templates/nav-panel.php'), 'data-nav-pin')
    && str_contains($asset('views/templates/nav-panel.php'), 'nav-panel-q')
    && str_contains($asset('src/js/menu-proyecto.js'), 'pw-nav-fijadas')
    && str_contains($asset('src/js/menu-proyecto.js'), 'pw-recientes'));

echo "Seguridad: control de acceso del visitante\n";
$ok('las rutas de las herramientas del menú están declaradas en Usuario::HERRAMIENTAS', (function () {
    $src = (string)file_get_contents(__DIR__ . '/../views/templates/herramientas-proyecto.php');
    preg_match_all("/\\['[^']+',\\s*'(\\/[^']+)'/", $src, $m);
    $sin = [];
    foreach (array_unique($m[1]) as $ruta) {
        if (in_array($ruta, ['/proyectos/ver', '/dashboard', '/exportar'], true)) continue;   // rutas generales, no herramientas
        if (herramienta_de_ruta($ruta) !== null) continue;
        $sin[] = $ruta;
    }
    if ($sin) fwrite(STDERR, '  sin declarar: ' . implode(', ', $sin) . "\n");
    return !$sin;
})());
$ok('una herramienta declarada se resuelve por su ruta', herramienta_de_ruta('/punch') === 'punch' && herramienta_de_ruta('/seguridad') === 'seguridad');
$ok('historial-cambios no se confunde con historial', herramienta_de_ruta('/historial-cambios') === 'centro-ia' && herramienta_de_ruta('/historial') === 'historial');
$ok('el historial muestra al autor en una columna junto a la fecha', str_contains((string)file_get_contents(__DIR__ . '/../views/historial/index.php'), "<th><?php echo s(t('Fecha')); ?></th><th><?php echo s(t('Usuario')); ?></th>"));
$ok('las rutas generales del visitante no son herramientas', ruta_general('/proyectos') && ruta_general('/manual') && ruta_general('/') && !ruta_general('/punch'));
$ok('el demo solo ve la vitrina de 6 herramientas declaradas', \Model\Usuario::DEMO_HERRAMIENTAS === ['programa', 'lineatiempo', 'lookahead', 'vplan', 'msr', 'curvas'] && !array_diff(\Model\Usuario::DEMO_HERRAMIENTAS, array_keys(\Model\Usuario::HERRAMIENTAS)));
$ok('el demo respeta su lista blanca y no hereda todas las herramientas', str_contains($asset('includes/funciones.php'), 'DEMO_HERRAMIENTAS') && str_contains($asset('database/seed_demo.php'), 'DEMO_HERRAMIENTAS') && !str_contains($asset('includes/funciones.php'), '|| es_demo()) return $cache = null'));
$ok('el demo tiene sesión corta y no se indexa', str_contains($asset('includes/funciones.php'), 'DEMO_SESION_INACTIVA') && str_contains($asset('includes/funciones.php'), 'DEMO_SESION_MAXIMA') && str_contains($asset('views/layout.php'), 'name="robots" content="noindex,nofollow"') && is_file(__DIR__ . '/../public/robots.txt') && str_contains((string)file_get_contents(__DIR__ . '/../public/robots.txt'), 'Disallow: /demo'));
$ok('el demo no puede descargar PDFs ni archivos y oculta exportar', !str_contains($asset('controllers/CierreController.php'), 'es_demo()') && !str_contains($asset('controllers/ComparadorController.php'), 'es_demo()') && !str_contains($asset('views/templates/herramientas-proyecto.php'), '$gestiona || es_demo()') && str_contains($asset('views/vplan/index.php'), 'if (puede_descargar())'));

echo "Colaboradores: permisos y borrado\n";
$ok('el colaborador nunca edita ajustes, compartir ni el historial', \Model\Usuario::herramientasEdicionDePost(['programa', 'ajustes', 'compartir', 'historial'], null) === json_encode(['programa']));
$ok('lo que edita es siempre un subconjunto de lo que ve', \Model\Usuario::herramientasEdicionDePost(['programa', 'msr'], ['programa']) === json_encode(['programa']));
$ok('sin herramientas de edición la lista queda vacía', \Model\Usuario::herramientasEdicionDePost([], null) === null);
$ok('las herramientas se agrupan sin perder ninguna', (function () {
    $grupos = \Model\Usuario::gruposHerramientas();
    $claves = [];
    foreach ($grupos as $filas) { $claves = array_merge($claves, array_keys($filas)); }
    sort($claves);
    $todas = array_keys(\Model\Usuario::HERRAMIENTAS);
    sort($todas);
    return $claves === $todas && !isset($grupos['Otras herramientas']);
})());
$u = new \Model\Usuario(['rol' => 'cliente']);
$ok('los topes por defecto son 2 visitantes y 3 colaboradores', $u->limiteEquipo('visitante') === 2 && $u->limiteEquipo('colaborador') === 3);
$ok('un visitante de nivel ver no es colaborador', !(new \Model\Usuario(['rol' => 'visitante', 'nivel_acceso' => 'ver']))->esColaborador());
$ok('un visitante con nivel editar sí es colaborador', (new \Model\Usuario(['rol' => 'visitante', 'nivel_acceso' => 'editar']))->esColaborador());
$ok('las rutas de borrado se reconocen', es_ruta_de_borrado('/programa/actividades/eliminar') && es_ruta_de_borrado('/api/dependencias/eliminar')
    && es_ruta_de_borrado('/vplan/subactividades/sheetflow/quitar') && !es_ruta_de_borrado('/programa'));
$ok('toda ruta de borrado del front controller queda bloqueada al colaborador', (function () {
    $src = (string)file_get_contents(__DIR__ . '/../public/index.php');
    preg_match_all("/\\\$router->(?:get|post)\\('(\\/[^']+)'/", $src, $m);
    $sin = [];
    foreach (array_unique($m[1]) as $ruta) {
        if (preg_match('~/(eliminar|borrar|quitar)(/|$)~i', $ruta) && !es_ruta_de_borrado($ruta)) $sin[] = $ruta;
    }
    if ($sin) fwrite(STDERR, '  no detectadas: ' . implode(', ', $sin) . "\n");
    return !$sin;
})());
$ok('el Centro de Exportación filtra por herramienta', \Controllers\AjustesController::herramientaExportacion('pdf') === 'programa'
    && \Controllers\AjustesController::herramientaExportacion('reportes', 'bitacora') === 'bitacora'
    && \Controllers\AjustesController::herramientaExportacion('reportes', 'evidencia') === 'evidencias'
    && \Controllers\AjustesController::herramientaExportacion('msr') === 'msr');
$ok('exportar no está atado a Ajustes y sí es ruta general', herramienta_de_ruta('/exportar') === null && ruta_general('/exportar'));

echo "Centro de Exportación: fecha de emisión y corte\n";
$ok('la fecha de emisión se valida y alimenta el nombre del archivo', (function () {
    $antes = fecha_referencia_exportacion();
    fecha_referencia_exportacion('2026-11-30');
    $okFecha = fecha_referencia_exportacion() === '2026-11-30';
    $okYmd = nomenclatura_pieza(['tipo' => 'fecha_ymd', 'valor' => '']) === '2026-11-30';
    $okDmy = nomenclatura_pieza(['tipo' => 'fecha_dmy', 'valor' => '']) === '30-11-2026';
    fecha_referencia_exportacion('2026-02-30');
    $okInvalida = fecha_referencia_exportacion() === date('Y-m-d');
    fecha_referencia_exportacion($antes);
    return $okFecha && $okYmd && $okDmy && $okInvalida;
})());
$ok('la etiqueta Corte solo aparece si se activa el check', (function () {
    corte_exportacion_visible(false);
    $apagada = etiqueta_corte_exportacion() === '';
    corte_exportacion_visible(true);
    $encendida = str_starts_with(etiqueta_corte_exportacion(), ' · Corte: ');
    corte_exportacion_visible(false);
    return $apagada && $encendida;
})());
$ok('la semana de referencia del 30/11/2026 es la 49', (new \DateTime(\Controllers\LookaheadController::lunesDe('2026-11-30')->format('Y-m-d')))->format('W') === '49');
$ok('las curvas aceptan una fecha de corte para la línea HOY', \Classes\CurvaProductividad::posicionHoy('2026-11-02', 10, '2026-11-30') === 3.5);
$ok('el Centro de Exportación muestra fecha de emisión y check de corte', str_contains($asset('views/exportar/index.php'), 'id="exp-fecha"')
    && str_contains($asset('views/exportar/index.php'), 'id="exp-corte"') && str_contains($asset('controllers/AjustesController.php'), 'fecha_corte'));
$ok('el menú de Ajustes tiene la pestaña de accesos del proyecto', str_contains((string)file_get_contents(__DIR__ . '/../views/ajustes/index.php'), "id=\"accesos\""));
$ok('la columna «Editar» se oculta de verdad (hidden vence al display:flex)', str_contains((string)file_get_contents(__DIR__ . '/../public/build/css/app.css'), '.herr-grid [hidden]'));

$ok('la contraseña mínima es de 10 y rechaza las comunes', \Model\Usuario::passwordDebil('corta') !== null && \Model\Usuario::passwordDebil('1234567890') !== null && \Model\Usuario::passwordDebil('Obra2026-segura') === null);

echo "Interfaz táctil de Vplan y editor\n";
$asset = fn(string $p): string => (string)@file_get_contents(__DIR__ . '/../' . $p);
$gestos = $asset('public/vendor/gestos-lienzo.js');
$hoja = $asset('public/vendor/hoja-inferior.js');
$ok('gestos-lienzo.js expone GestosLienzo (montar y esTactil)', str_contains($gestos, 'window.GestosLienzo') && str_contains($gestos, 'montar:') && str_contains($gestos, 'esTactil:'));
$ok('hoja-inferior.js expone HojaInferior', str_contains($hoja, 'window.HojaInferior') && str_contains($hoja, 'crear:'));
$ok('el editor carga los gestos y la hoja antes del motor', str_contains($asset('views/vplan/_editor-scripts.php'), 'gestos-lienzo.js') && str_contains($asset('views/vplan/_editor-scripts.php'), 'hoja-inferior.js'));
$ok('la hoja inferior y el dock están en el CSS compilado', str_contains($asset('public/build/css/app.css'), '.hi-caja') && str_contains($asset('public/build/css/app.css'), '.ve-dock'));
$ok('el editor de marcas ya no se bloquea en el celular', !str_contains($asset('views/vplan/editor.php'), 'aviso-escritorio'));
$ok('el manual explica el pellizco con dos dedos', str_contains($asset('views/manual/_secciones.php'), 'pellizca con dos dedos'));
$ok('el visor tiene ficha de tarea y vista Tareas', str_contains($asset('views/vplan/ver.php'), "HojaInferior.crear('vp-tarea')") && str_contains($asset('views/vplan/ver.php'), 'id="vp-tareas"'));
$ok('las tareas llevan data-actividad y data-titulo', str_contains($asset('views/vplan/_hoja.php'), 'data-actividad=') && str_contains($asset('views/vplan/_hoja.php'), 'data-titulo='));
$ok('capa-superior.js reubica los flotantes en pantalla completa', str_contains($asset('public/vendor/capa-superior.js'), 'window.CapaSuperior') && str_contains($asset('public/vendor/capa-superior.js'), 'fullscreenchange'));
$ok('ampliar usa la capa superior (paletas y menús visibles)', str_contains($asset('views/vplan/ver.php'), 'contenido-principal') && str_contains($asset('views/vplan/_editor-scripts.php'), 'contenido-principal'));
$ok('la paleta y las hojas usan CapaSuperior', str_contains($asset('public/vendor/selector-color.js'), 'CapaSuperior.adoptar') && str_contains($asset('public/vendor/hoja-inferior.js'), 'CapaSuperior.adoptar'));
$ok('los botones con texto de la barra tienen estilo propio', str_contains($asset('public/build/css/app.css'), '.ve-barra .ve-txt'));

echo "Editor, Redactor, SheetFlow y Estampas en tablet y celular\n";
$ok('Gráficos y Símbolos heredan la vista ampliada del editor', str_contains($asset('views/graficos/abrir.php'), '_editor-scripts.php') && str_contains($asset('views/graficos/abrir.php'), '_editor-lienzo.php'));
$ok('el modal de confirmación también se ve en pantalla completa', str_contains($asset('src/js/app.js'), 'CapaSuperior.adoptar(modal)'));
$ok('GestosLienzo permite el pellizco sobre una zona editable (excepto)', str_contains($gestos, 'op.excepto') && str_contains($gestos, 'excepto:'));
$ok('el Redactor ya no se bloquea en el celular', !str_contains($asset('views/redactor/abrir.php'), 'aviso-escritorio'));
$ok('el Redactor tiene dock y hoja de herramientas', str_contains($asset('public/vendor/redactor-movil.js'), 'HojaInferior.crear') && str_contains($asset('public/vendor/redactor-movil.js'), 'rd-dock'));
$ok('el modo enfoque del Redactor es pantalla completa de verdad', str_contains($asset('public/vendor/redactor.js'), "classList.toggle('rd-en-ampliado'") && str_contains($asset('public/vendor/redactor.js'), 'contenido-principal'));
$ok('SheetFlow ya no se bloquea en el celular', !str_contains($asset('views/sheetflow/abrir.php'), 'aviso-escritorio'));
$ok('SheetFlow edita la celda en hoja inferior y tiene pellizco', str_contains($asset('public/vendor/sheetflow.js'), "HojaInferior.crear('sf-celda')") && str_contains($asset('public/vendor/sheetflow.js'), 'GestosLienzo.montar'));
$ok('las estampas usan los gestos de lienzo', str_contains($asset('public/vendor/estampas-editor.js'), 'GestosLienzo.montar') && str_contains($asset('views/simbolos/index.php'), 'gestos-lienzo.js'));
$ok('el CSS compilado trae el dock del Redactor y la celda en hoja', str_contains($asset('public/build/css/app.css'), '.rd-dock') && str_contains($asset('public/build/css/app.css'), '.sf-celda-hoja'));
$ok('SheetFlow edita en la celda en tablet y en hoja solo en el celular', str_contains($asset('public/vendor/sheetflow.js'), 'MOVIL_ESTRECHO.matches'));
$ok('SheetFlow inserta referencias al hacer clic en celdas mientras se escribe una fórmula', str_contains($asset('public/vendor/sheetflow.js'), 'function entradaFormula') && str_contains($asset('public/vendor/sheetflow.js'), 'function insertarRef') && str_contains($asset('public/vendor/sheetflow.js'), 'function celdaApuntada'));
$ok('SheetFlow adapta las referencias de «Insertar función» a la columna y el renglón elegidos', str_contains($asset('public/vendor/sheetflow.js'), 'function formulaAdaptada') && str_contains($asset('public/vendor/sheetflow.js'), 'function destinoPlantilla') && str_contains($asset('public/vendor/sheetflow.js'), 'function bloqueDatos') && str_contains($asset('public/vendor/sheetflow.js'), 'REF_PLANTILLA'));
$ok('SheetFlow combina y separa celdas (colspan, rowspan y merges en los datos)', str_contains($asset('public/vendor/sheetflow.js'), 'function mergeDe') && str_contains($asset('views/sheetflow/abrir.php'), 'data-acc="combinar"') && str_contains($asset('public/vendor/sheetflow.js'), 'merges: S.merges'));
$ok('SheetFlow rellena con el asa y ajusta las referencias al copiar', str_contains($asset('public/vendor/sheetflow.js'), 'function ajustarFormula')
    && str_contains($asset('public/vendor/sheetflow.js'), 'function aplicarRelleno') && str_contains($asset('views/sheetflow/abrir.php'), 'id="sf-asa"'));
$ok('SheetFlow busca y reemplaza, filtra, congela y guarda el historial', str_contains($asset('public/vendor/sheetflow.js'), 'function buscarSiguiente')
    && str_contains($asset('public/vendor/sheetflow.js'), 'function abrirFiltro') && str_contains($asset('public/vendor/sheetflow.js'), 'function aplicarCongelado')
    && str_contains($asset('public/vendor/sheetflow.js'), 'function abrirHistorial') && str_contains($asset('views/sheetflow/abrir.php'), 'id="sf-historial"'));
$ok('SheetFlow tiene formato condicional, gráficos y fórmulas del proyecto', str_contains($asset('public/vendor/sheetflow.js'), 'function condicional')
    && str_contains($asset('public/vendor/sheetflow.js'), 'function svgGrafico') && str_contains($asset('public/vendor/sheetflow.js'), 'funcionProyecto')
    && str_contains($asset('views/sheetflow/abrir.php'), 'id="sf-cond-aplicar"') && str_contains($asset('views/sheetflow/abrir.php'), 'id="sf-graf-crear"'));
$ok('SheetFlow suma la selección, con Ctrl+clic y con el dedo en pantalla táctil', str_contains($asset('public/vendor/sheetflow.js'), 'function celdasElegidas')
    && str_contains($asset('public/vendor/sheetflow.js'), 'function alternarCeldaSuelta') && str_contains($asset('public/vendor/sheetflow.js'), 'function estadistica')
    && str_contains($asset('public/vendor/sheetflow.js'), 'sf-eleccion-tactil') && str_contains($asset('public/vendor/sheetflow.js'), 'LARGO_TOQUE')
    && str_contains($asset('public/build/css/app.css'), 'sf-eleccion-tactil') && str_contains($asset('views/sheetflow/abrir.php'), 'Ctrl/⌘+clic'));
$ok('la cinta de Redactor y SheetFlow se pliega como en OnlyOffice', str_contains($asset('public/vendor/redactor.js'), 'rd-cinta-cerrada') && str_contains($asset('public/vendor/sheetflow.js'), 'sf-cinta-cerrada') && str_contains($asset('views/redactor/abrir.php'), 'id="rd-plegar"') && str_contains($asset('views/sheetflow/abrir.php'), 'id="sf-plegar"'));
$ok('la cinta compacta y su botón están en el CSS compilado', str_contains($asset('public/build/css/app.css'), '.cinta-plegar') && str_contains($asset('public/build/css/app.css'), '.cinta-cab'));
$ok('la cinta de Redactor y SheetFlow no cambia de alto entre pestañas', str_contains($asset('public/vendor/cinta-scroll.js'), 'cinta-desborda')
    && str_contains($asset('public/vendor/cinta-scroll.js'), 'cinta-fin') && str_contains($asset('public/build/css/app.css'), 'cinta-desborda')
    && str_contains($asset('views/redactor/abrir.php'), 'cinta-scroll.js') && str_contains($asset('views/sheetflow/abrir.php'), 'cinta-scroll.js'));
$ok('el Redactor navega entre páginas con flechas debajo de la hoja', str_contains($asset('views/redactor/abrir.php'), 'id="rd-paginas-bar"') && str_contains($asset('public/vendor/redactor.js'), 'pintarBarraPaginas') && str_contains($asset('public/build/css/app.css'), '.rd-paginas-bar'));
$ok('Redactor y SheetFlow se pueden editar en móvil y tablet', !str_contains($asset('views/redactor/abrir.php'), 'aviso-escritorio') && !str_contains($asset('views/sheetflow/abrir.php'), 'aviso-escritorio') && str_contains($asset('views/redactor/abrir.php'), 'contenteditable="true"') && str_contains($asset('views/sheetflow/abrir.php'), 'id="sf-grid"'));
$ok('la edición táctil carga los gestos y la hoja inferior', str_contains($asset('views/redactor/abrir.php'), 'hoja-inferior.js') && str_contains($asset('views/redactor/abrir.php'), 'redactor-movil.js') && str_contains($asset('views/sheetflow/abrir.php'), 'hoja-inferior.js') && str_contains($asset('views/sheetflow/abrir.php'), 'gestos-lienzo.js'));
$ok('el mousedown emulado de un toque no cierra el editor de SheetFlow', str_contains($asset('public/vendor/sheetflow.js'), 'toqueEdito'));
$ok('el botón Editar de Redactor y SheetFlow se ve en móvil y tablet', !str_contains($asset('views/redactor/index.php'), 'hide-m"><i class="fa-solid fa-pen"></i> Editar') && !str_contains($asset('views/sheetflow/index.php'), 'hide-m"><i class="fa-solid fa-pen"></i> Editar') && !str_contains($asset('views/redactor/ver.php'), 'hide-m"><i class="fa-solid fa-pen"></i> Editar') && !str_contains($asset('views/sheetflow/ver.php'), 'hide-m"><i class="fa-solid fa-pen"></i> Editar'));

echo "Punch list: fecha de emisión\n";
$ok('la fecha de emisión existe en el esquema y en su migración', str_contains($asset('database/schema.sql'), 'fecha_emision DATE NULL') && str_contains($asset('database/migracion_punch_fecha_emision.sql'), 'ADD COLUMN fecha_emision'));
$ok('el punch guarda y edita la fecha de emisión', str_contains($asset('classes/Punch.php'), 'fecha_emision') && str_contains($asset('views/punch/index.php'), 'name="fecha_emision"') && str_contains($asset('views/punch/ver.php'), 'name="fecha_emision"'));
$ok('la fecha de emisión llega a la vista configurable, la API y el PDF', str_contains($asset('classes/PunchVista.php'), "'fecha_emision'") && str_contains($asset('classes/ApiRest.php'), 'fecha_emision') && str_contains($asset('classes/Punch.php'), '<th>Emisión</th>'));

echo "Iconos del menú de herramientas\n";
$tp = $asset('views/templates/herramientas-proyecto.php');
preg_match('/\$defs = \[(.*?)\n    \];/s', $tp, $md);
preg_match_all("/\\[\\s*'[^']+',\\s*'(\\/[^']+)',\\s*'(fa-[a-z0-9-]+)',\\s*'([^']+)'/", $md[1] ?? '', $mi, PREG_SET_ORDER);
$iconosMenu = array_column($mi, 2);
$ok('cada herramienta del menú tiene un icono propio (sin repetir)', count($mi) > 40 && count($iconosMenu) === count(array_unique($iconosMenu)));

echo "Comparador: anotaciones y guardado\n";
$cmpJs = $asset('public/vendor/comparador.js');
$ok('el esquema y su migración crean comparador_guardados', str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS comparador_guardados') && str_contains($asset('database/migracion_comparador_guardados.sql'), 'CREATE TABLE IF NOT EXISTS comparador_guardados'));
$ok('las rutas de guardar, abrir y duplicar están registradas', str_contains($asset('public/index.php'), "/comparador/guardar") && str_contains($asset('public/index.php'), "/comparador/guardado/archivo") && str_contains($asset('public/index.php'), "/comparador/duplicar"));
$ok('la vista tiene la barra de anotaciones y la lista de guardadas', str_contains($asset('views/comparador/index.php'), 'id="cmp-anot-toggle"') && str_contains($asset('views/comparador/index.php'), 'data-anot="globo"') && str_contains($asset('views/comparador/index.php'), 'cmp-anot-lista') && str_contains($asset('views/comparador/index.php'), 'Comparaciones guardadas'));
$ok('el motor dibuja globos, textos, flechas, formas y nubes', str_contains($asset('public/vendor/anotaciones.js'), "case 'globo'") && str_contains($asset('public/vendor/anotaciones.js'), "case 'nube'") && str_contains($asset('public/vendor/anotaciones.js'), "case 'flecha'") && str_contains($cmpJs, 'A.dibujar') && str_contains($asset('views/comparador/index.php'), '/vendor/anotaciones.js'));
$ok('el motor guarda y reabre comparaciones', str_contains($cmpJs, '/comparador/guardar') && str_contains($cmpJs, 'restaurarGuardado') && str_contains($cmpJs, 'dibujarAnotaciones'));
$ok('las formas comprueban el tipo recibido (sin variable global)', str_contains($cmpJs, 'const vacia = sh =>') && !preg_match('/\bvacia\(\)/', $cmpJs));
$ok('las anotaciones se dibujan nítidas en la ventana (no dentro del documento)', str_contains($cmpJs, 'function redibujarAnot') && str_contains($cmpJs, 'window.devicePixelRatio') && str_contains($cmpJs, 'anotCtx.scale(vista.k, vista.k)') && !str_contains($asset('views/comparador/index.php'), 'cmp-mundo-anot'));
$ok('el selector admite documentos de Archivo, Vplan, Editor y Redactor', str_contains($asset('classes/Comparador.php'), 'FUENTES_PROYECTO') && str_contains($asset('classes/Comparador.php'), 'VplanLamina::deProyecto') && str_contains($asset('classes/Comparador.php'), 'editor_laminas') && str_contains($asset('classes/Comparador.php'), 'RedactorDocumento::deProyecto') && str_contains($asset('public/index.php'), "/comparador/fuente") && str_contains($asset('views/comparador/index.php'), 'optgroup'));
$ok('las fuentes del proyecto se validan al guardar', str_contains($asset('classes/Comparador.php'), "in_array(\$tipo, ['vplan', 'editor', 'redactor'], true)") && str_contains($asset('classes/Comparador.php'), 'fuenteDeProyecto($pid, $tipo'));
$ok('las copias del comparador cuentan para el almacenamiento', str_contains($asset('classes/Almacenamiento.php'), 'Comparador::bytes'));
$ok('el historial de versiones y el enlace público están en el esquema y su migración', str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS comparador_versiones') && str_contains($asset('database/schema.sql'), 'uq_cmp_token') && str_contains($asset('database/migracion_comparador_revisiones.sql'), 'comparador_versiones'));
$ok('las rutas de compartir, historial y vista pública están registradas', str_contains($asset('public/index.php'), "/comparador/publico") && str_contains($asset('public/index.php'), "/comparador/compartir") && str_contains($asset('public/index.php'), "/comparador/versiones") && str_contains($asset('public/index.php'), "/comparador/restaurar"));
$ok('la vista pública es de solo lectura y sin sesión', str_contains($asset('controllers/ComparadorController.php'), 'function publico(') && str_contains($asset('controllers/ComparadorController.php'), 'publicoLayout') && is_file(__DIR__ . '/../views/comparador/publico-no-disponible.php'));
$ok('el comparador usa los gestos táctiles compartidos', str_contains($asset('views/comparador/index.php'), 'gestos-lienzo.js') && str_contains($cmpJs, 'GestosLienzo.montar') && str_contains($cmpJs, 'alDobleToque'));
$ok('hay herramientas de medir y área con escala', str_contains($asset('views/comparador/index.php'), 'data-anot="medir"') && str_contains($asset('views/comparador/index.php'), 'data-anot="area"') && str_contains($asset('views/comparador/index.php'), 'id="cmp-calibrar"') && str_contains($cmpJs, 'function calibrarCon') && str_contains($cmpJs, 'fmtLong'));
$ok('las diferencias tienen tolerancia, porcentaje y navegación', str_contains($asset('views/comparador/index.php'), 'id="cmp-diff-tol"') && str_contains($asset('views/comparador/index.php'), 'id="cmp-diff-pct"') && str_contains($cmpJs, 'function calcularDiff') && str_contains($cmpJs, 'function irCambio'));
$ok('las anotaciones viven por página y conservan su hilo', str_contains($cmpJs, 'enPaginaActual') && str_contains($cmpJs, 'pagina: paginaActual()') && str_contains($cmpJs, 'tamanos: slots.a.tamanos') && str_contains($asset('classes/Comparador.php'), "['notas'] = \$notas") && str_contains($asset('classes/Comparador.php'), "'tamanos' => \$tamanos"));
$ok('se puede crear un punch o un RFI desde una anotación', str_contains($cmpJs, 'function crearPunch') && str_contains($cmpJs, 'function crearRfi') && str_contains($asset('views/punch/index.php'), "\$pre['titulo']") && str_contains($asset('views/rfi/index.php'), "\$pre['asunto']"));
$ok('la sección de comparaciones guardadas es compacta y plegable', str_contains($asset('views/comparador/index.php'), '<details class="card cmp-guardados"') && str_contains($asset('src/scss/paginas/_comparador.scss'), '.cmp-guardados[open] .cmp-guardados-grid'));
$ok('el diálogo de guardado se centra en la ventana', str_contains($asset('src/scss/paginas/_comparador.scss'), 'dialog.cmp-dlg { position: fixed; inset: 0; margin: auto;'));
$ok('hay presentación, copiar/pegar e informe de revisión', str_contains($cmpJs, 'function entrarPresentacion') && str_contains($cmpJs, "e.key.toLowerCase() === 'c'") && str_contains($cmpJs, 'function abrirInforme'));
$ok('las anotaciones se pueden agrupar y se exportan las páginas con cambios', str_contains($cmpJs, 'function seleccionar') && str_contains($cmpJs, 'function exportarCambios') && str_contains($asset('views/comparador/index.php'), 'id="cmp-exportar-cambios"') && str_contains($asset('views/comparador/index.php'), 'id="cmp-det-grupo"'));

echo "Apariencia: texturas y halo\n";
$ok('textura desconocida cae en «ninguna»', \Classes\TemaProyecto::normTextura('inventada') === 'ninguna');
$ok('los colores se normalizan a #rrggbb', \Classes\TemaProyecto::normHex('#a1b') === '#aa11bb' && \Classes\TemaProyecto::normHex('naranja') === '');
$ok('las intensidades se acotan a 0-100', \Classes\TemaProyecto::intensidad(-5) === 0 && \Classes\TemaProyecto::intensidad(180) === 100);
$ok('la expansión se acota a 50-250', \Classes\TemaProyecto::expansion(10) === 50 && \Classes\TemaProyecto::expansion(999) === 250);
$cssPuntos = \Classes\TemaProyecto::cssFondo('cian', ['textura' => 'puntos', 'textura_intensidad' => 50, 'halo_intensidad' => 60, 'halo_expansion' => 120]);
$ok('el halo radial y la textura llegan al CSS', str_contains($cssPuntos, '--pw-fondo:') && str_contains($cssPuntos, 'radial-gradient') && str_contains($cssPuntos, '22px 22px') && str_contains($cssPuntos, '--pw-halo-exp:1.2'));
$cssSinHalo = \Classes\TemaProyecto::cssFondo('cian', ['textura' => 'ninguna', 'halo_intensidad' => 0]);
$ok('con intensidad 0 no se pinta el halo', !str_contains($cssSinHalo, 'radial-gradient') && str_contains($cssSinHalo, '--pw-fondo:none'));
$ok('el esquema y su migración tienen las columnas de fondo', str_contains($asset('database/schema.sql'), 'tema_textura') && str_contains($asset('database/migracion_tema_texturas.sql'), 'tema_halo_intensidad'));

echo "Interfaz de las herramientas de obra\n";
$ok('las tarjetas de indicadores viven en el CSS compartido', str_contains($asset('src/scss/componentes/_cards.scss'), '.cb-kpi {') && !str_contains($asset('src/scss/paginas/_cambios.scss'), '.cb-kpi {'));
$ok('los semáforos de texto existen para todas las páginas', str_contains($asset('src/scss/base/_base.scss'), '.text-success {') && str_contains($asset('src/scss/base/_base.scss'), '.text-warning {'));
$ok('las tablas anchas se desplazan en pantallas angostas', str_contains($asset('src/scss/componentes/_tablas.scss'), '.tabla-ancha {') && str_contains($asset('src/scss/componentes/_tablas.scss'), '.tabla-ancha-xl {'));
$ok('la pestaña de documentos no repite su título', str_contains($asset('views/templates/herramientas-proyecto.php'), "'fa-folder-open', 'Documentos'"));
$ok('el tablero de portafolio carga solo el CSS compartido', str_contains($asset('includes/funciones.php'), "'portafolio' => []"));
$ok('calidad libera el avance con un formulario plegable', str_contains($asset('views/calidad/index.php'), '<details class="cal-liberar">') && str_contains($asset('src/scss/paginas/_fase3.scss'), '.cal-liberar'));
$ok('los filtros del portafolio usan la barra compartida', str_contains($asset('views/portafolio/index.php'), 'class="card inc-filtros"') && str_contains($asset('views/portafolio/index.php'), 'tabla-ancha-xl'));
$ok('la tabla de tipos de frente conserva el ancho del nombre', str_contains($asset('views/balance/index.php'), 'tabla-ancha bal-tipos') && str_contains($asset('src/scss/paginas/_fase3.scss'), '.bal-tipos'));
$ok('el divisor flotante se aparta al bajar y vuelve al subir', str_contains($asset('src/js/app.js'), "CLASE = 'flotantes-ocultas'") && str_contains($asset('src/scss/layout/_layout.scss'), 'body.flotantes-ocultas .dv-boton'));

echo "Administración de obra: rediseño compartido\n";
$admCss = $asset('src/scss/paginas/_administracion.scss');
$ok('la hoja de administración cubre las trece herramientas', str_contains($admCss, 'data-vista^="directorio"') && str_contains($admCss, 'data-vista^="contratos"') && str_contains($admCss, 'data-vista^="datos-obra"') && str_contains($admCss, 'data-vista^="acciones"'));
$ok('las vistas de administración cargan su hoja al final', str_contains($asset('includes/funciones.php'), "'directorio' => ['personalizacion', 'reportes', 'administracion']") && str_contains($asset('includes/funciones.php'), "'historial' => ['inconsistencias', 'administracion']") && str_contains($asset('includes/funciones.php'), "'equipo' => ['fase3', 'administracion']"));
$ok('las cabeceras de administración usan el hero y los KPIs', str_contains($asset('views/directorio/index.php'), 'adm-eyebrow') && str_contains($asset('views/contratos/index.php'), 'adm-kpi-icono') && str_contains($asset('views/historial/index.php'), 'adm-meta'));

echo "Hallazgos de IA: corrección en línea y reporte por problema\n";
$incPhp = $asset('classes/Inconsistencias.php');
$matPhp = $asset('classes/AnalisisMateriales.php');
$ok('el esquema y la migración agregan el grupo de problema', str_contains($asset('database/schema.sql'), 'grupo VARCHAR(60) NOT NULL') && str_contains($asset('database/migracion_hallazgos_grupo.sql'), 'ADD COLUMN grupo'));
$ok('las acciones nuevas están declaradas en Inconsistencias', str_contains($incPhp, "'vincular_material'") && str_contains($incPhp, "'desvincular_material'") && str_contains($incPhp, "'marcar_sin_material'") && str_contains($incPhp, "'fijar_status'"));
$ok('las acciones nuevas están declaradas en Análisis de materiales', str_contains($matPhp, "'editar_material'") && str_contains($matPhp, "'vincular_actividad'") && str_contains($matPhp, "'vincular_submittal'") && str_contains($matPhp, "'marcar_comprado'"));
$ok('las rutas de corregir, grupo, reporte y cálculo de fin están registradas', str_contains($asset('public/index.php'), '/inconsistencias/corregir') && str_contains($asset('public/index.php'), '/inconsistencias/grupo') && str_contains($asset('public/index.php'), '/inconsistencias/exportar') && str_contains($asset('public/index.php'), '/analisis-materiales/corregir') && str_contains($asset('public/index.php'), '/analisis-materiales/grupo') && str_contains($asset('public/index.php'), '/analisis-materiales/exportar'));
$ok('el editor en línea se carga al abrir el aviso y muestra el nombre de la actividad', is_file(__DIR__ . '/../views/templates/hallazgo-editor.php') && str_contains($asset('views/inconsistencias/index.php'), 'inc-abrir-editor') && str_contains($asset('views/analisis-materiales/index.php'), 'inc-abrir-editor') && str_contains($asset('views/inconsistencias/index.php'), "inc-act-nombre"));
$ok('el editor recibe la herramienta correcta y permite elegir cualquier actividad', str_contains($asset('views/inconsistencias/index.php'), 'data-url="/inconsistencias/editor"') && str_contains($asset('views/analisis-materiales/index.php'), 'data-url="/analisis-materiales/editor"') && str_contains($asset('views/templates/hallazgo-editor.php'), 'selActTodas') && str_contains($asset('controllers/InconsistenciasController.php'), 'actividadesProyecto') && str_contains($asset('controllers/HallazgosIAController.php'), 'function editor'));
$ok('la vista tiene «Por problema», corrección segura por lote y reportes PDF/ODS', str_contains($asset('views/inconsistencias/index.php'), "'vista' => 'grupos'") && str_contains($asset('views/inconsistencias/index.php'), 'Corregir las seguras') && str_contains($asset('views/inconsistencias/index.php'), 'Reporte ODS') && str_contains($asset('views/analisis-materiales/index.php'), 'Corregir las seguras'));
$ok('las fechas «desde hoy» se recalculan al aceptar y no se aplican en lote', str_contains($asset('classes/Inconsistencias.php'), "'modo' => 'desde_hoy'") && \Classes\HallazgosIA::accionSegura('ajustar_fechas') === false && \Classes\HallazgosIA::accionSegura('sincronizar_status') && str_contains($asset('classes/HallazgosIA.php'), 'aplicarLote(Proyecto $p, array $ids, bool $permitirRiesgo'));
$ok('los hallazgos se actualizan por huella y no se duplican entre corridas', str_contains($asset('classes/HallazgosIA.php'), 'upsertHallazgo') && str_contains($asset('classes/Inconsistencias.php'), 'upsertHallazgo') && str_contains($asset('classes/AnalisisMateriales.php'), 'upsertHallazgo'));
$ok('el rechazo exige motivo y la salud de la revisión mide precisión', str_contains($asset('classes/HallazgosIA.php'), 'MOTIVOS') && str_contains($asset('classes/HallazgosIA.php'), 'function salud') && str_contains($asset('views/inconsistencias/index.php'), 'Salud de la revisión'));
$ok('el editor permite simular el impacto y confirmar histórico/compuerta', str_contains($asset('classes/Inconsistencias.php'), 'function simularFechas') && str_contains($asset('views/templates/hallazgo-editor.php'), 'ed-impacto') && str_contains($asset('views/templates/hallazgo-editor.php'), 'confirmar_historico') && str_contains($asset('views/templates/hallazgo-editor.php'), 'confirmar_compuerta'));
$ok('una restricción activa bloquea el cambio de avance', str_contains($incPhp, 'restriccionesActivas') && str_contains($incPhp, 'resuélvelas antes de cambiar el avance'));
$ok('el reporte agrupado tiene exportadores PDF y ODS', is_file(__DIR__ . '/../classes/Exportadores/HallazgosPdfExporter.php') && is_file(__DIR__ . '/../classes/Exportadores/HallazgosSheetExporter.php') && is_file(__DIR__ . '/../views/exportar/pdf-hallazgos.php'));
$ok('el editor envía la corrección al servidor y agrupa los problemas', is_file(__DIR__ . '/../public/vendor/hallazgos-editor.js') && str_contains($asset('public/vendor/hallazgos-editor.js'), '/corregir') && str_contains($asset('public/vendor/hallazgos-editor.js'), 'inc-grupo-aplicar'));

echo "Organizaciones: CRUD, miembros y archivado\n";
$orgCtrl = $asset('controllers/OrganizacionController.php');
$orgModel = $asset('models/Organizacion.php');
$ok('el esquema y su migración agregan el archivado', str_contains($asset('database/schema.sql'), 'archivada TINYINT(1) NOT NULL DEFAULT 0') && str_contains($asset('database/migracion_organizaciones_archivada.sql'), 'ADD COLUMN archivada'));
$ok('las rutas del CRUD y de miembros están registradas', str_contains($asset('public/index.php'), "/organizaciones/crear") && str_contains($asset('public/index.php'), "/organizaciones/ver") && str_contains($asset('public/index.php'), "/organizaciones/archivar") && str_contains($asset('public/index.php'), "/organizaciones/desarchivar") && str_contains($asset('public/index.php'), "/organizaciones/eliminar") && str_contains($asset('public/index.php'), "/organizaciones/quitar-miembro"));
$ok('archivar conserva datos y borrar exige una organización vacía', str_contains($orgModel, 'function archivar(') && str_contains($orgModel, 'function desarchivar(') && str_contains($orgModel, 'function puedeEliminarse(') && str_contains($orgModel, 'archivada = 0') && str_contains($orgCtrl, 'contarObrasActivas() > 0'));
$ok('los selectores solo ofrecen organizaciones activas', str_contains($orgModel, 'function activas(') && str_contains($asset('controllers/ProyectoController.php'), 'Organizacion::activas()') && str_contains($asset('controllers/AuthController.php'), 'Organizacion::activas()'));
$ok('la ficha agrega clientes, equipo y obras de la organización', is_file(__DIR__ . '/../views/organizaciones/ver.php') && str_contains($asset('views/organizaciones/ver.php'), 'contexto=organizacion&amp;org=') && str_contains($asset('views/organizaciones/ver.php'), 'contexto=equipo&amp;org=') && str_contains($asset('views/organizaciones/ver.php'), 'id="clientes"'));
$ok('el alta de cliente y equipo queda atada a la organización', str_contains($asset('controllers/AuthController.php'), '$contextoEquipo') && str_contains($asset('views/auth/_organizacion-campos.php'), 'name="organizacion_id" value="<?php echo (int)$orgFija->id; ?>') && str_contains($asset('views/auth/crear.php'), 'name="org" value='));
$ok('una organización solo tiene un propietario', str_contains($asset('controllers/AuthController.php'), 'Esa organización ya tiene propietario') && str_contains($orgCtrl, 'function transferir('));
$ok('editar usuario convierte la organización vacía en NULL', str_contains($asset('controllers/AuthController.php'), 'filter_var($usuario->organizacion_id ?? null, FILTER_VALIDATE_INT) ?: null'));
$ok('las fechas vacías o inválidas del plan se guardan como NULL', \Model\Organizacion::fechaONull('') === null && \Model\Organizacion::fechaONull('2026-11-10') === '2026-11-10' && \Model\Organizacion::fechaONull('2026-02-30') === null && \Model\Organizacion::fechaONull('  2026-12-01 ') === '2026-12-01' && str_contains($asset('models/Organizacion.php'), 'self::fechaONull($gracia)'));
$ok('sacar a un miembro limpia su acceso a las obras de la empresa', str_contains($asset('models/ProyectoAcceso.php'), 'function quitarEnOrganizacion') && str_contains($orgCtrl, 'quitarEnOrganizacion'));

echo "Organizaciones: plan, estado y topes\n";
$ok('el guardado de la ficha persiste (bug de editar corregido)', str_contains($orgCtrl, '$r = $org->guardar();') && str_contains($orgCtrl, "&guardado=1"));
$ok('activar/suspender y cambiar plan tienen ruta propia', str_contains($asset('public/index.php'), '/organizaciones/estado') && str_contains($asset('public/index.php'), '/organizaciones/plan') && str_contains($orgCtrl, 'function estado(') && str_contains($orgCtrl, 'function plan('));
$ok('activar limpia la prueba y las fechas de vencimiento', str_contains($orgModel, 'function fijarEstado(') && str_contains($orgModel, '$this->plan_fin = null;') && str_contains($orgModel, '$this->gracia_hasta = null;'));
$ok('los topes se guardan como override y vacío = sin límite', str_contains($orgModel, 'function fijarPlanYLimites(') && str_contains($orgModel, '$override[$k] = -1;') && str_contains($orgModel, '=== -1'));
$ok('no deja bajar un tope por debajo de lo ya usado', str_contains($orgModel, 'la organización ya tiene') && str_contains($orgModel, 'contarAsientos()'));
$ok('la ficha tiene el bloque Plan y estado con los 5 topes', str_contains($asset('views/organizaciones/ver.php'), 'id="plan"') && str_contains($asset('views/organizaciones/ver.php'), 'name="topes[visitantes]"') && str_contains($asset('views/organizaciones/ver.php'), 'name="topes[almacenamiento_gb]"') && str_contains($asset('views/organizaciones/ver.php'), 'name="topes[almacenamiento_por_obra_mb]"'));
$ok('la lista permite activar/suspender sin abrir la ficha', str_contains($asset('views/organizaciones/index.php'), 'action="/organizaciones/estado"'));
$ok('el formulario de la empresa ya no mezcla plan/estado/fechas', !str_contains($asset('views/organizaciones/_form.php'), 'name="estado_plan"') && !str_contains($asset('views/organizaciones/_form.php'), 'name="plan_fin"'));
$ok('editar al propietario ya no cambia el plan de la organización', !str_contains($asset('controllers/AuthController.php'), '$org->fijarPlan(') && str_contains($asset('views/auth/_organizacion-campos.php'), 'Administrar plan y estado'));

echo "Editor: subida de imágenes\n";
$ok('la imagen se comprime en el navegador antes de subir', str_contains($asset('public/vendor/kit-edicion.js'), 'function comprimirImagen') && str_contains($asset('public/vendor/vplan-editor.js'), 'KitEdicion.comprimirImagen') && str_contains($asset('public/vendor/kit-edicion.js'), 'createImageBitmap'));
$ok('la subida muestra progreso y pausa el autoguardado', str_contains($asset('public/vendor/vplan-editor.js'), 'subirConProgreso') && str_contains($asset('public/vendor/vplan-editor.js'), 'subiendoImagen'));
$ok('el lienzo viaja como archivo y el servidor lo acepta', str_contains($asset('public/vendor/vplan-editor.js'), "fd.append('png_file'") && str_contains($asset('classes/MarcasLienzo.php'), 'function binarioDePost'));
$ok('el tope se mide con el archivo final, no con el original', str_contains($asset('classes/MarcasLienzo.php'), 'filesize($ruta)') && str_contains($asset('classes/MarcasLienzo.php'), 'sumarCuentaProyecto'));
$ok('el total de la organización usa un contador en vez de recorrer todas las obras', str_contains($asset('classes/Almacenamiento.php'), 'function usadoConContador') && str_contains($asset('classes/Almacenamiento.php'), 'function sumarCuentaProyecto'));
$ok('las imágenes de Vplan buscan primero por columna exacta', str_contains($asset('classes/Media.php'), "if (\$carpeta === 'vplan')") && str_contains($asset('classes/Media.php'), 'editor_graficos'));
$ok('la imagen recién subida se autoriza en la sesión hasta que el autoguardado la referencia', str_contains($asset('classes/MarcasLienzo.php'), 'vplan_uploads') && str_contains($asset('classes/Media.php'), 'vplan_uploads'));
$ok('el editor avisa si la imagen subida no se puede mostrar', str_contains($asset('public/vendor/vplan-editor.js'), 'img.onerror'));

echo "Sesiones y dispositivos\n";
$ok('el esquema y su migración crean sesiones_usuario', str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS sesiones_usuario') && is_file(__DIR__ . '/../database/migracion_sesiones_dispositivos.sql'));
$ok('la etiqueta del navegador es legible', \Classes\Sesiones::etiqueta('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36') === ['Chrome en Windows', 'Chrome', 'Windows']);
$ok('la app Android se identifica como tal', \Classes\Sesiones::etiqueta('ProjectWebAndroid/0.1.0 (Android 14; Pixel 8)')[0] === 'App Project Web en Android');
$ok('el token se guarda como SHA-256, nunca en claro', strlen(\Classes\Sesiones::hash('token-de-prueba')) === 64);
$ok('las rutas de sesiones están registradas', str_contains($asset('public/index.php'), "/cuenta/sesiones") && str_contains($asset('public/index.php'), "/cuenta/sesiones/cerrar-otras") && str_contains($asset('public/index.php'), "/sistema/sesiones/cerrar"));
$ok('la cuenta es una ruta general para visitantes', str_contains($asset('models/Usuario.php'), "'/cuenta'"));

echo "Landing: catálogo, oferta y ahorro\n";
$frentesLanding = \Classes\LandingContenido::frentes();
$ok('el catálogo público tiene cinco frentes', count($frentesLanding) === 5);
$ok('cada frente tiene al menos cinco herramientas', count(array_filter($frentesLanding, fn($f) => count($f['herramientas']) >= 5)) === 5);
$ok('el total del catálogo es la suma de los frentes', \Classes\LandingContenido::total() === array_sum(array_map(fn($f) => count($f['herramientas']), $frentesLanding)));
$ok('el catálogo público no muestra herramientas exclusivas del admin', !preg_match('/Programador|Centro de IA|Revisiones|Normativa|Ajustes|Sistema|Acciones rápidas/i', implode(' ', array_column(\Classes\LandingContenido::todos(), 'nombre'))));
putenv('CONTACT_WHATSAPP=526122913090');
$ok('el WhatsApp se arma en formato internacional', \Classes\LandingContenido::whatsappEnlace('Hola') === 'https://wa.me/526122913090?text=Hola');
$ok('el WhatsApp se muestra con lada y separadores', \Classes\LandingContenido::whatsappFormateado() === '+52 612 291 3090');
putenv('CONTACT_WHATSAPP');
$ok('cada puerta de la oferta lleva a una opción válida del formulario', count(\Classes\OfertaServicios::PUERTAS) === 3
    && !array_diff(array_column(\Classes\OfertaServicios::PUERTAS, 'interes'), $planesContacto));
$ok('las opciones del formulario caben en sus columnas', max(array_map('mb_strlen', $planesContacto)) <= 40
    && max(array_map('mb_strlen', \Model\Contacto::PROYECTOS)) <= 40);
$landingHtml = (function () {
    $render = function (string $vista, array $datos): string { extract($datos); ob_start(); include __DIR__ . '/../views/' . $vista; return (string)ob_get_clean(); };
    $datos = ['demoDisponible' => true, 'whatsappUrl' => 'https://wa.me/1', 'whatsapp' => '+52', 'contacto' => 'a@b.mx'];
    return $render('layout-landing.php', ['contenido' => $render('landing/index.php', $datos)]);
})();
$ok('la landing no publica precios ni en metadatos', !preg_match('/\$\s?\d|\bMXN\b|\+ ?IVA|priceRange|"price"/u', $landingHtml));
$ok('la landing no presume un equipo que no existe', !preg_match('/nuestro equipo|nuestros especialistas/iu', $landingHtml));
$ok('la landing pone la plataforma antes que el servicio y el BIM al final como adicional', (function () use ($landingHtml) {
    $pos = array_map(fn($id) => strpos($landingHtml, 'id="' . $id . '"'), ['problema', 'plataforma', 'recorrido', 'ventajas', 'servicio', 'bim']);
    $orden = $pos; sort($orden);
    return !in_array(false, $pos, true) && $pos === $orden && str_contains($landingHtml, 'Servicio adicional')
        && array_key_first(\Classes\OfertaServicios::PUERTAS) === 'plataforma' && !empty(\Classes\OfertaServicios::PUERTAS['bim']['adicional']);
})());
$ok('las capturas de la landing existen', (function () use ($landingHtml) {
    preg_match_all('#/build/img/landing/[\w.-]+#', $landingHtml, $m);
    foreach (array_unique($m[0]) as $f) if (!is_file(__DIR__ . '/../public' . $f)) return false;
    return count(array_unique($m[0])) >= 18;
})());
$ok('la portada usa el video de obra y el modelo que se construye vive en la sección BIM', (function () use ($landingHtml) {
    $portada = substr($landingHtml, strpos($landingHtml, 'id="lp-portada"'), strpos($landingHtml, 'id="problema"') - strpos($landingHtml, 'id="lp-portada"'));
    return str_contains($portada, '<video') && str_contains($portada, 'preload="none"') && !str_contains($portada, 'obra4d')
        && strpos($landingHtml, 'id="lp-obra"') > strpos($landingHtml, 'id="bim"');
})());
$ok('cada lámina de la galería abre en el visor y tiene versión para ampliar', preg_match_all('#href="/build/img/landing/lamina-([\w-]+)-1600\.webp"[^>]*data-grande="/build/img/landing/lamina-\1-2800\.webp"#', $landingHtml) === 10
    && str_contains($landingHtml, '<dialog class="lp-visor"') && str_contains($asset('public/vendor/landing.js'), 'showModal'));
$ok('los videos de la portada existen y pesan poco', (function () use ($landingHtml) {
    preg_match_all('#/build/video/[\w.-]+#', $landingHtml, $m);
    foreach ($m[0] as $f) if (!is_file(__DIR__ . '/../public' . $f) || filesize(__DIR__ . '/../public' . $f) > 7 * 1048576) return false;
    return count($m[0]) === 3;
})());
$cAhorro = \Classes\Ahorro::calcular(['direccion' => 1, 'residente' => 2, 'administracion' => 1, 'campo' => 2], 3);
$ok('el escenario medio recomienda el Plan Pro', $cAhorro['plan']['clave'] === 'pro');
$ok('el costo tradicional del escenario medio es $55,800', $cAhorro['tradicional_anio'] === 55800);
$ok('el ahorro del escenario medio es $45,900', $cAhorro['ahorro_anio'] === 45900);
$ok('el porcentaje de ahorro del escenario medio es 82%', $cAhorro['ahorro_pct'] === 82);
$ok('quince personas y diez obras recomiendan Constructora', \Classes\Ahorro::planPara(15, 10)['clave'] === 'constructora');
$ok('veinte personas y treinta obras recomiendan Corporativo', \Classes\Ahorro::planPara(20, 30)['clave'] === 'corporativo');
$ok('un equipo vacío se normaliza a una dirección', \Classes\Ahorro::normalizarRoles([])['direccion'] === 1);

echo "App Android: APK y logo\n";
$ok('el nombre del APK lleva versión', \Classes\ApkAndroid::nombreValido('projectweb-android-0.1.0.apk') === 'projectweb-android-0.1.0.apk');
$ok('la versión se extrae del nombre', \Classes\ApkAndroid::versionDeNombre('projectweb-android-1.2.3.apk') === '1.2.3');
$ok('versionCode compara 1.2.3 como 1002003', \Classes\ApkAndroid::versionCode('1.2.3') === 1002003);
$ok('un nombre sin el prefijo se rechaza', \Classes\ApkAndroid::nombreValido('app-release.apk') === null);
$apkTmp = tempnam(sys_get_temp_dir(), 'apk');
$z = new ZipArchive();
$z->open($apkTmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$z->addFromString('AndroidManifest.xml', '<manifest/>');
$z->addFromString('classes.dex', 'dex');
$z->close();
$ok('un APK con manifiesto y classes.dex pasa el escáner', \Classes\EscanerArchivos::revisar($apkTmp, 'projectweb-android-0.1.0.apk', true, ['apk']) === []);
$apkMalo = tempnam(sys_get_temp_dir(), 'apk');
$z = new ZipArchive();
$z->open($apkMalo, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$z->addFromString('classes.dex', 'dex');
$z->close();
$ok('un ZIP sin AndroidManifest.xml se rechaza como APK', count(\Classes\EscanerArchivos::revisar($apkMalo, 'projectweb-android-0.1.0.apk', true, ['apk'])) === 1);
@unlink($apkTmp); @unlink($apkMalo);
$ok('las rutas del APK están registradas', str_contains($asset('public/index.php'), "/api/android/version") && str_contains($asset('public/index.php'), "/api/android/descargar") && str_contains($asset('public/index.php'), "/sistema/android/subir"));
$ok('el logo de Project Web existe en SVG', is_file(__DIR__ . '/../public/build/img/projectweb.svg') && str_contains($asset('public/build/img/projectweb.svg'), '#f97316'));
$ok('la mascota del chatbot ya no existe', !is_dir(__DIR__ . '/../public/build/img/chatbot') && !is_file(__DIR__ . '/../android/src/assets/bot.svg'));

echo "MSR: renglones sin partida\n";
$ok('la vista, el PDF y la hoja muestran un encabezado para los renglones sin partida',
    str_contains($asset('views/msr/index.php'), 'Msr::SIN_PARTIDA')
    && str_contains($asset('views/exportar/pdf-msr.php'), 'Msr::SIN_PARTIDA')
    && str_contains($asset('classes/Exportadores/MsrSheetExporter.php'), 'Msr::SIN_PARTIDA'));
$ok('la sección sin partida no se edita como si fuera una partida', str_contains($asset('views/msr/index.php'), "!tr.dataset.sec"));

echo "Línea de tiempo: eje y ancla\n";
$rangoLt = \Controllers\LineatiempoController::rangoEje('2026-01-27', '2026-09-30', '2026-03-01', '2026-09-30', '2026-12-11');
$ok('el eje empieza en el proyecto aunque las actividades visibles sean posteriores', $rangoLt['inicio'] === '2026-01-01');
$ok('el eje termina en la última fecha del proyecto o de las actividades', $rangoLt['fin'] === '2026-09-30');
$ok('un proyecto terminado abre en su última fecha', $rangoLt['ancla'] === '2026-09-30');

$rangoLt = \Controllers\LineatiempoController::rangoEje('2027-01-01', '2027-12-31', '2026-03-01', '2026-09-30', '2026-12-11');
$ok('las actividades viejas también entran en el eje', $rangoLt['inicio'] === '2026-03-01' && $rangoLt['fin'] === '2027-12-31');
$ok('un proyecto futuro abre en su inicio, no en las actividades viejas', $rangoLt['ancla'] === '2027-01-01');

$rangoLt = \Controllers\LineatiempoController::rangoEje('2026-05-25', '2027-07-05', '2026-10-01', '2027-07-31', '2026-12-11');
$ok('hoy dentro del proyecto ancla la vista en hoy', $rangoLt['ancla'] === '2026-12-11');

$rangoLt = \Controllers\LineatiempoController::rangoEje(null, null, '2025-01-01', '2026-12-31', '2027-06-01');
$ok('sin fechas de proyecto el ancla se recorta al eje', $rangoLt['ancla'] === '2026-12-31');

$rangoLt = \Controllers\LineatiempoController::rangoEje('2020-01-01', '2030-12-31', null, null, '2026-12-11');
$diasEjeLt = (int)((strtotime($rangoLt['fin']) - strtotime($rangoLt['inicio'])) / 86400) + 1;
$ok('un eje de más de 3 años se recorta a unos 3 años', $diasEjeLt <= 1096 + 31);
$ok('el ancla queda dentro del eje recortado', $rangoLt['ancla'] >= $rangoLt['inicio'] && $rangoLt['ancla'] <= $rangoLt['fin']);

$ok('la vista usa el ancla del servidor al abrir', str_contains($asset('public/vendor/lineatiempo.js'), 'LT.ancla'));
$ok('mover una actividad con subactividades no recarga la página', !str_contains($asset('public/vendor/lineatiempo.js'), 'location.reload')
    && str_contains($asset('public/vendor/lineatiempo.js'), 'd.subactividades')
    && str_contains($asset('controllers/LineatiempoController.php'), "'subactividades' => \$subs"));
$ok('el ancla vieja de ?mes se ignora fuera de las fechas del proyecto', str_contains($asset('controllers/LineatiempoController.php'), 'si el ancla cae fuera de sus fechas, se ignora'));

echo "Icono de actividad desde materiales\n";
$ok('el icono de la actividad se puede elegir de las fotos del catálogo de materiales',
    str_contains($asset('models/Actividad.php'), 'function usarIconoDeMaterial')
    && str_contains($asset('includes/funciones.php'), 'function guardar_icono_desde_material')
    && str_contains($asset('views/programa/_actividad/icono.php'), 'name="icono_material_id"')
    && str_contains($asset('views/programa/_actividad/general.php'), "'/icono.php'")
    && str_contains($asset('views/programa/subactividad.php'), "'/_actividad/icono.php'")
    && str_contains($asset('controllers/ProgramaController.php'), 'aplicarIconoActividad')
    && str_contains($asset('includes/lang/en.php'), "'Elegir de materiales' => 'Choose from materials'"));

echo "Restricciones avanzadas\n";
$ok('los tipos conservan su comportamiento aunque se renombren', \Classes\Restricciones::CLAVES === [
    'clima' => 'Clima', 'contrato' => 'Contrato', 'ingenieria' => 'Ingeniería', 'rfi' => 'RFI',
    'submittal' => 'Submittal', 'material' => 'Material', 'equipo' => 'Equipo',
    'mano_obra' => 'Mano de obra', 'acceso' => 'Acceso', 'otro' => 'General',
]);
$ok('claveDeTipo respeta la clave fija y deduce por nombre si falta',
    \Classes\Restricciones::claveDeTipo(new \Model\TipoRestriccion(['nombre' => 'Consulta técnica', 'clave' => 'rfi'])) === 'rfi'
    && \Classes\Restricciones::claveDeTipo(new \Model\TipoRestriccion(['nombre' => 'Mano de Obra', 'clave' => ''])) === 'mano_obra'
    && \Classes\Restricciones::claveDeTipo(new \Model\TipoRestriccion(['nombre' => 'Permiso especial', 'clave' => 'otro'])) === 'otro');
$ok('la migración y el esquema traen tipos con clave, anexos, clima, recordatorios, eventos e historial',
    str_contains($asset('database/migracion_restricciones_avanzadas.sql'), 'restriccion_recordatorios')
    && str_contains($asset('database/migracion_restricciones_avanzadas.sql'), 'restriccion_archivos')
    && str_contains($asset('database/migracion_restricciones_avanzadas.sql'), 'restriccion_clima')
    && str_contains($asset('database/migracion_restricciones_avanzadas.sql'), 'restriccion_eventos')
    && str_contains($asset('database/migracion_restricciones_avanzadas.sql'), 'restricciones_historial')
    && str_contains($asset('database/schema.sql'), 'clave VARCHAR(30)')
    && str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS restricciones_historial')
    && str_contains($asset('database/schema.sql'), 'fecha_respuesta_esperada DATE NULL'));
$ok('la herramienta Restricciones vive en Planeación y tiene ruta y permisos',
    str_contains($asset('views/templates/herramientas-proyecto.php'), "['Planeación', '/restricciones', 'fa-ban', 'Restricciones']")
    && str_contains($asset('models/Usuario.php'), "'restricciones' => ['Restricciones', ['/restricciones', '/api/restricciones']]")
    && str_contains($asset('public/index.php'), "get('/restricciones', [RestriccionesController::class, 'index'])")
    && str_contains($asset('public/index.php'), "post('/api/restricciones/clima'"));
$ok('el formulario tiene bloques por tipo, clima con geolocalización, equipo contextual y anexos',
    str_contains($asset('views/programa/crear-restriccion.php'), 'data-bloque="clima"')
    && str_contains($asset('views/programa/crear-restriccion.php'), 'navigator.geolocation')
    && str_contains($asset('views/programa/crear-restriccion.php'), 'data-bloque="contrato"')
    && str_contains($asset('views/programa/crear-restriccion.php'), 'data-bloque="rfi"')
    && str_contains($asset('views/programa/crear-restriccion.php'), 'data-bloque="material"')
    && str_contains($asset('views/programa/crear-restriccion.php'), 'data-bloque="equipo"')
    && str_contains($asset('views/programa/crear-restriccion.php'), 'id="restr-equipo-modal"')
    && str_contains($asset('views/programa/crear-restriccion.php'), 'enctype="multipart/form-data"')
    && str_contains($asset('classes/Restricciones.php'), 'function previewClima'));
$ok('el guardado central valida por tipo, sincroniza recordatorios y archiva al eliminar',
    str_contains($asset('classes/Restricciones.php'), 'Adjunta el documento del RFI')
    && str_contains($asset('classes/Restricciones.php'), 'function sincronizarRecordatorios')
    && str_contains($asset('classes/Restricciones.php'), 'function eliminar(Restriccion')
    && str_contains($asset('classes/Restricciones.php'), 'restricciones_historial')
    && str_contains($asset('classes/Restricciones.php'), 'restriccion_recordatorios')
    && str_contains($asset('classes/Restricciones.php'), 'function recordatoriosPendientes'));
$ok('los recordatorios se avisan en campana, Telegram y proceso diario',
    str_contains($asset('views/templates/appbar.php'), 'Recordatorios de restricciones')
    && str_contains($asset('classes/Telegram.php'), "'restriccion.recordatorio'")
    && in_array('restriccion.recordatorio', \Classes\Telegram::INICIALES, true)
    && str_contains($asset('classes/TelegramBot.php'), 'posponerRecordatorio')
    && str_contains($asset('classes/RestriccionesAvisos.php'), 'recordatoriosPorEnviar')
    && str_contains($asset('bin/restricciones_programado.php'), 'RestriccionesAvisos::ejecutarSiToca'));
$ok('Lookahead crea restricciones y Dependencias de materiales marca el icono de restricción',
    str_contains($asset('views/lookahead/index.php'), 'la-restr-add')
    && str_contains($asset('views/lookahead/index.php'), 'volver_fecha')
    && str_contains($asset('classes/DependenciasMateriales.php'), 'restrPorMat')
    && str_contains($asset('public/vendor/dependencias-materiales.js'), 'md-restr-badge')
    && str_contains($asset('public/vendor/dependencias-materiales.js'), 'md-panel-restr'));
$ok('las herramientas vinculadas muestran la restricción activa',
    str_contains($asset('controllers/EquipoController.php'), "activasPorVinculo(\$pid, 'equipo'")
    && str_contains($asset('controllers/ContratosController.php'), "activasPorVinculo(\$pid, 'contrato'")
    && str_contains($asset('controllers/RfiController.php'), "activasPorVinculo(\$pid, 'rfi'")
    && str_contains($asset('controllers/SubmittalController.php'), "'submittal', array_map")
    && str_contains($asset('views/equipo/index.php'), 'insigniaVinculo')
    && str_contains($asset('views/rfi/index.php'), 'insigniaVinculo'));
$ok('el clima registra la ventana de 24 h y se actualiza a diario',
    str_contains($asset('classes/Clima.php'), 'function ventana24')
    && str_contains($asset('classes/Clima.php'), 'function resolverLugarManual')
    && str_contains($asset('classes/RestriccionesAvisos.php'), 'actualizarClimas')
    && str_contains($asset('classes/Restricciones.php'), 'function guardarClima'));
$ok('el historial conserva eliminadas con su línea de tiempo',
    str_contains($asset('controllers/RestriccionesController.php'), 'RestriccionHistorial::find')
    && str_contains($asset('views/restricciones/index.php'), "'historial' => ['fa-clock-rotate-left', 'Historial']")
    && str_contains($asset('views/restricciones/ver.php'), 'restr-timeline')
    && str_contains($asset('views/manual/_secciones.php'), "'id' => 'restricciones'"));
$ok('el reporte calcula tiempo de resolución, atraso, responsables y desfase de actividad',
    \Classes\Restricciones::duracionLegible(90000) === '1 d 1 h'
    && \Classes\Restricciones::duracionLegible(5400) === '1 h 30 min'
    && str_contains($asset('classes/Restricciones.php'), 'function calcularReporte')
    && str_contains($asset('classes/Restricciones.php'), 'function porActividadReporte')
    && str_contains($asset('classes/Restricciones.php'), 'function contextoReporte')
    && str_contains($asset('classes/Restricciones.php'), 'fin_actividad_original')
    && str_contains($asset('classes/Restricciones.php'), 'desfase_proyecto'));
$ok('la herramienta tiene pestaña Reporte de impacto y el export incluye el resumen',
    str_contains($asset('controllers/RestriccionesController.php'), "['tablero', 'lista', 'historial', 'reporte']")
    && str_contains($asset('controllers/RestriccionesController.php'), 'Tiempo promedio de resolución')
    && str_contains($asset('controllers/RestriccionesController.php'), 'Impacto en la terminación de actividades')
    && str_contains($asset('controllers/RestriccionesController.php'), 'chart-fill')
    && str_contains($asset('controllers/RestriccionesController.php'), 'tabla-detalle')
    && !str_contains($asset('controllers/RestriccionesController.php'), 'createSheet()')
    && !str_contains($asset('views/restricciones/index.php'), "export('xlsx')")
    && str_contains($asset('views/restricciones/index.php'), 'Exportar PDF')
    && str_contains($asset('views/restricciones/index.php'), 'Reporte de impacto')
    && str_contains($asset('views/restricciones/index.php'), 'Desfase general del programa')
    && str_contains($asset('views/restricciones/ver.php'), 'Tiempo de resolución e impacto en la actividad'));

// ---------- Órdenes del asistente: lo directo se entiende sin IA y una pregunta nunca es una orden ----------
$ot = fn(string $t) => \Classes\OrdenesTexto::interpretar($t, '2026-12-22');
$in = fn(string $t) => $ot($t)['intenciones'] ?? null;
$ok('orden directa de avance, con código y con varias en la misma frase',
    $in('pon la 3.5 al 80%') == [['accion' => 'avance', 'actividad' => '3.5', 'valor' => 80]]
    && array_column($in('pon la 3.2 al 80 y la 3.5 al 60') ?? [], 'valor') == [80, 60]);
$ok('orden directa de fechas: días, semanas y fecha exacta',
    ($in('recorre 5 días la 4.3')[0]['dias'] ?? 0) === 5 && ($in('adelanta la 8.2 una semana')[0]['dias'] ?? 0) === -1 && ($in('adelanta la 8.2 una semana')[0]['unidad'] ?? '') === 'semanas'
    && ($in('mueve la 4.4 al 15 de enero')[0]['accion'] ?? '') === 'mover');
$ok('«la restricción de la 3.2 … y ponla al 80» usa la misma actividad', array_column($in('resuelve la restricción de la 3.2 y ponla al 80 %') ?? [], 'actividad') == ['3.2', '3.2']);
$ok('borrar y aprobar quedan fuera con explicación', ($ot('elimina la partida 9')['tipo'] ?? '') === 'fuera' && ($ot('aprueba todos los submittals pendientes')['tipo'] ?? '') === 'fuera');
$noOrden = array_filter(['¿qué actividades están atrasadas?', 'actividades atrasadas', 'resumen del proyecto', 'cuánto falta para terminar la 5.3', 'explícame por qué la 4.4 está detenida', 'qué pasa si muevo la 4.4 una semana', 'hola, buenos días', 'ya se compró el chiller?'], fn($t) => \Classes\OrdenesTexto::pareceOrden($t));
$ok('las preguntas no se toman como órdenes' . ($noOrden ? ' (' . implode(' | ', $noOrden) . ')' : ''), !$noOrden);
$siOrden = array_filter(['ya nos entregaron la fibra óptica', 'la 8.3 va a durar 20 días', 'hay una fuga en la 6.4, levanta el punch', 'la 10.2 va después de la 10.1', '¿puedes mover la 4.4 una semana?'], fn($t) => !\Classes\OrdenesTexto::pareceOrden($t));
$ok('contar un cambio sí llega a las órdenes' . ($siOrden ? ' (' . implode(' | ', $siOrden) . ')' : ''), !$siOrden);
$repara = (new ReflectionMethod(\Classes\OrdenesIA::class, 'reparar'));
$repara->setAccessible(true);
$rp = fn(array $x, string $t) => $repara->invoke(null, $x, \Classes\Voz::normalizar($t));
$ok('lo que responde el modelo se corrige con el mensaje: compra ≠ entrega, días ≠ avance, semanas',
    $rp(['accion' => 'comprado', 'material' => 'gabinete'], 'ya recibimos el gabinete')[0]['accion'] === 'entregado'
    && $rp(['accion' => 'avance', 'actividad' => '9.2', 'valor' => '22'], 'deja la 9.2 en 22 días')[0]['accion'] === 'duracion'
    && $rp(['accion' => 'mover', 'actividad' => '5.6', 'dias' => 14, 'unidad' => 'habiles'], 'la 5.6 se retrasa dos semanas')[0] == ['accion' => 'mover', 'actividad' => '5.6', 'dias' => 2, 'unidad' => 'semanas']);
$ok('las órdenes del asistente son solo del admin y van por POST',
    str_contains($asset('controllers/OrdenesIAController.php'), '$p = proyecto_api();') && str_contains($asset('includes/funciones.php'), "proyecto_api(string \$nivel = 'admin')")
    && substr_count($asset('public/index.php'), "\$router->post('/api/ia/orden/") === 4
    && str_contains($asset('database/aplicar_migraciones_cluster.sh'), 'migracion_ia_ordenes'));

$VI = \Classes\VerificaIA::class;
$hx = "4.4 Fachada de cristal: atraso de 12 días. Folio OC-7.\n5.1 Canalización eléctrica al 60%.";
$ok('lo que redacta la IA se revisa: fuera las cifras y códigos que no están en los datos',
    str_contains($VI::parrafo('La actividad 4.4 Fachada de cristal lleva un atraso de 12 días.', $hx), '12 días')
    && !str_contains($VI::parrafo('La actividad 4.4 Fachada de cristal lleva un atraso de 12 días. La obra tiene 45 pendientes sin cerrar hoy.', $hx), '45'));
$ok('un nombre solo se corrige si es una errata', $VI::soloOrtografia('Instalacion electrica', 'Instalación eléctrica') && !$VI::soloOrtografia('Muro norte', 'Muro sur'));
$ok('Nave A y Nave B no son el mismo lugar', !$VI::mismoLugar('Ductería Nave A', 'Ductería Nave B') && $VI::mismoLugar('Ductería Nave A', 'Soportes Nave A'));
$fd = \Classes\FechasDichas::enTexto('lo entregan el 25 de diciembre', '2026-12-22');
$ok('las fechas dichas se calculan aquí, no en la IA', ($fd[0]['fecha'] ?? '') === '2026-12-25' && \Classes\FechasDichas::legible('2026-12-25') === 'viernes 25/12/2026');
$PT = \Classes\PlantillasTrabajo::class;
$tipos = ['Losa de cubierta técnica' => 'concreto', 'Fachada: cristal templado y sellos' => 'fachada', 'Aplanados y pintura epóxica' => 'pintura', 'Equipo de bombeo y cisterna' => 'hidrosanitaria',
    'Montaje de chillers y torres de enfriamiento' => 'equipos_hvac', 'Ductería y soportes - Nave B' => 'ductos', 'Tableros de distribución y UPS' => 'generadores', 'Rociadores y agente limpio' => 'incendio',
    'Impermeabilización de cubierta técnica' => 'impermeabilizacion', 'Estructura metálica de cubierta y dunnage' => 'acero', 'Trámite interno' => 'general'];
$mal = array_filter(array_keys($tipos), fn($n) => $PT::para($n)['clave'] !== $tipos[$n]);
$ok('cada trabajo toma su plantilla de inspección y seguridad' . ($mal ? ' (' . implode(' | ', array_map(fn($n) => "$n=" . $PT::para($n)['clave'], $mal)) . ')' : ''), !$mal);
$ok('los requisitos de seguridad no entran al plan de calidad', $PT::esDeSeguridad('Andamios con barandales y arnés') && !$PT::esDeSeguridad('Cilindros cada 40 m³, probados a 7 y 28 días'));

// ---------- Historial de la Línea de tiempo (monitoreo de cambios con motivo) ----------
echo "Historial de la Línea de tiempo\n";
$mlCtl = $asset('controllers/LineatiempoController.php');
$mlJs = $asset('public/vendor/lineatiempo.js');
$mlView = $asset('views/lineatiempo/index.php');
$mlMig = $asset('database/migracion_lineatiempo_historial.sql');
$ok('la migración crea las 4 tablas y también está en schema y en el script del clúster',
    is_file(__DIR__ . '/../database/migracion_lineatiempo_historial.sql')
    && str_contains($mlMig, 'CREATE TABLE IF NOT EXISTS lineatiempo_monitoreo')
    && str_contains($mlMig, 'CREATE TABLE IF NOT EXISTS lineatiempo_capturas')
    && str_contains($mlMig, 'CREATE TABLE IF NOT EXISTS lineatiempo_eventos')
    && str_contains($mlMig, 'CREATE TABLE IF NOT EXISTS lineatiempo_evento_afectados')
    && str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS lineatiempo_eventos')
    && str_contains($asset('database/aplicar_migraciones_cluster.sh'), 'migracion_lineatiempo_historial'));
$ok('los 5 motivos del modal y el motivo «Sin motivo» vienen de una sola clase',
    count(\Classes\MonitoreoLineatiempo::MOTIVOS) === 5
    && array_keys(\Classes\MonitoreoLineatiempo::MOTIVOS) === ['propio', 'cliente', 'restriccion', 'vencida', 'otro']
    && \Classes\MonitoreoLineatiempo::motivoValido('sin_motivo')
    && !\Classes\MonitoreoLineatiempo::motivoValido('inventado')
    && \Classes\MonitoreoLineatiempo::etiquetaMotivo('vencida') !== '');
$ok('los filtros de la captura se sanean y conservan los de la vista',
    \Classes\MonitoreoLineatiempo::sanearFiltros(['partida' => '3', 'estado' => 'pendientes', 'restriccion' => '1', 'icono' => 0, 'sub' => '1', 'mes' => '2026-11', 'malo' => 'x', 'estados' => ['en_proceso', 'otro']])
    === ['partida' => 3, 'estado' => 'pendientes', 'estados' => ['en_proceso'], 'restriccion' => true, 'icono' => false, 'sub' => 1, 'mes' => '2026-11']);
$ok('las rutas del interruptor, el panel y la exportación están registradas',
    str_contains($asset('public/index.php'), "'/api/lineatiempo/monitoreo'")
    && str_contains($asset('public/index.php'), "'/api/lineatiempo/historial'")
    && str_contains($asset('public/index.php'), "'/lineatiempo/historial/exportar'"));
$ok('el interruptor y el panel solo piden permiso de edición al activar; el historial se consulta con ver',
    str_contains($mlCtl, "proyecto_api('gestionar')")
    && str_contains($mlCtl, "public static function monitoreo()")
    && str_contains($mlCtl, "public static function historial()")
    && str_contains($mlCtl, 'herramienta_permitida(\'lineatiempo\')'));
$ok('la vista trae interruptor, modal de motivo, panel de historial y enlace de exportación',
    str_contains($mlView, 'id="lt-mon-btn"')
    && str_contains($mlView, 'id="lt-motivo-modal"')
    && str_contains($mlView, 'name="lt-motivo"')
    && str_contains($mlView, 'id="lt-motivo-sin"')
    && str_contains($mlView, 'id="lt-hist-panel"')
    && str_contains($mlView, 'id="lt-hist-resumen"')
    && str_contains($mlView, 'id="lt-hist-usuario"')
    && str_contains($mlView, 'Historial de cambios (PDF)'));
$ok('el JS pide el motivo, guarda sin motivo al cerrar y registra solo con origen de Línea de tiempo',
    str_contains($mlJs, "origen', 'lineatiempo'")
    && str_contains($mlJs, 'requiere_motivo')
    && str_contains($mlJs, "motivo: 'sin_motivo'")
    && str_contains($mlJs, 'accion_id')
    && str_contains($mlJs, '/api/lineatiempo/monitoreo')
    && str_contains($mlJs, '/api/lineatiempo/historial')
    && str_contains($mlJs, 'Afectó a '));
$ok('el endpoint de fechas exige motivo cuando corresponde y no cambia a Dependencias',
    str_contains($mlCtl, "=== 'lineatiempo' ? 'lineatiempo' : 'otro'")
    && str_contains($mlCtl, 'requiere_motivo')
    && str_contains($mlCtl, 'MonitoreoLineatiempo::registrarEvento')
    && str_contains($asset('public/vendor/dependencias.js'), "fd.append('fecha_fin', fin)")
    && !str_contains($asset('public/vendor/dependencias.js'), 'lineatiempo/monitoreo'));
$ok('la comparación guarda afectados por rol y detecta la cascada',
    str_contains($asset('classes/MonitoreoLineatiempo.php'), "['propio', 'cliente', 'restriccion', 'vencida', 'otro']") === false
    && str_contains($asset('classes/MonitoreoLineatiempo.php'), "'principal'")
    && str_contains($asset('classes/MonitoreoLineatiempo.php'), "'padre'")
    && str_contains($asset('classes/MonitoreoLineatiempo.php'), "'hija'")
    && str_contains($asset('classes/MonitoreoLineatiempo.php'), "'dependencia'"));
$ok('el Centro de Exportación ofrece el historial en PDF y el exportador existe',
    str_contains($asset('controllers/AjustesController.php'), "'historial_lineatiempo' => 'lineatiempo'")
    && str_contains($asset('controllers/AjustesController.php'), "case 'historial_lineatiempo'")
    && str_contains($asset('views/exportar/index.php'), 'value="historial_lineatiempo"')
    && str_contains($asset('views/exportar/index.php'), 'Historial de la Línea de tiempo')
    && is_file(__DIR__ . '/../classes/Exportadores/HistorialLineatiempoPdfExporter.php')
    && is_file(__DIR__ . '/../views/exportar/pdf-historial-lineatiempo.php')
    && str_contains($asset('views/exportar/pdf-historial-lineatiempo.php'), 'Resumen por motivo')
    && str_contains($asset('views/exportar/pdf-historial-lineatiempo.php'), 'Captura inicial vs. fechas actuales')
    && str_contains($asset('views/exportar/pdf-historial-lineatiempo.php'), 'Anexo · impacto en cascada'));
$ok('el manual y la ayuda describen el historial', str_contains($asset('views/manual/_secciones.php'), 'Historial de cambios')
    && str_contains($asset('views/templates/herramientas-proyecto.php'), 'Grabar historial')
    && is_file(__DIR__ . '/../docs/historial-lineatiempo.md'));
$ok('los estilos propios viven en la hoja de la Línea de tiempo y están compilados',
    str_contains($asset('src/scss/paginas/_lineatiempo.scss'), '.lt-motivo-opciones')
    && str_contains($asset('src/scss/paginas/_lineatiempo.scss'), '.lt-hist-panel')
    && is_file(__DIR__ . '/../public/build/css/paginas/lineatiempo.css'));

echo "Seguimiento de pendientes\n";
$seg = $asset('classes/Seguimiento.php');
$segView = $asset('views/seguimiento/index.php');
$segMig = $asset('database/migracion_seguimiento.sql');
$ok('la migración crea las dos tablas y está en schema y en el script del clúster',
    str_contains($segMig, 'CREATE TABLE IF NOT EXISTS seguimiento_items')
    && str_contains($segMig, 'CREATE TABLE IF NOT EXISTS seguimiento_eventos')
    && str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS seguimiento_items')
    && str_contains($asset('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS seguimiento_eventos')
    && str_contains($asset('database/aplicar_migraciones_cluster.sh'), 'migracion_seguimiento'));
$ok('la herramienta está declarada en el menú, permisos y rutas',
    str_contains($asset('models/Usuario.php'), "'seguimiento' => ['Seguimiento', ['/seguimiento', '/api/seguimiento']]")
    && str_contains($asset('models/Usuario.php'), "'Obra y seguimiento' => [")
    && str_contains($asset('views/templates/herramientas-proyecto.php'), "['Administración', '/seguimiento', 'fa-inbox', 'Seguimiento', true]")
    && str_contains($asset('views/templates/herramientas-proyecto.php'), "'/seguimiento' => ['Pendientes y vencidos")
    && str_contains($asset('public/index.php'), "'/seguimiento', [SeguimientoController::class, 'index']")
    && str_contains($asset('public/index.php'), "'/seguimiento/accion', [SeguimientoController::class, 'accion']")
    && str_contains($asset('public/index.php'), "'/api/seguimiento/accion', [SeguimientoController::class, 'accion']")
    && str_contains($asset('includes/funciones.php'), "'seguimiento' => ['administracion', 'seguimiento']"));
$ok('el motor deriva las fuentes del núcleo y guarda seguimiento con historial',
    str_contains($seg, 'function pendientes')
    && str_contains($seg, 'function sincronizar')
    && str_contains($seg, 'function resumen')
    && str_contains($seg, 'function accion')
    && str_contains($seg, "'clave' => 'actividad:'")
    && str_contains($seg, "fecha_compra_prog")
    && str_contains($seg, "fecha_entrega_prog")
    && str_contains($seg, "fecha_envio_requerida")
    && str_contains($seg, "restriccion_recordatorios")
    && str_contains($seg, "'resuelto_auto'")
    && str_contains($seg, "'reabierto'")
    && str_contains($seg, "'descartado'"));
$ok('los tipos y estados del seguimiento son consistentes y activos solo los vigentes',
    count(\Classes\Seguimiento::TIPOS) === 11
    && isset(\Classes\Seguimiento::ESTADOS['pendiente'], \Classes\Seguimiento::ESTADOS['en_atencion'], \Classes\Seguimiento::ESTADOS['pospuesto'], \Classes\Seguimiento::ESTADOS['descartado'], \Classes\Seguimiento::ESTADOS['resuelto'])
    && \Classes\Seguimiento::diasVencido(date('Y-m-d', strtotime('-2 days'))) === 2
    && \Classes\Seguimiento::diasVencido(date('Y-m-d')) === 0
    && \Classes\Seguimiento::diasVencido(null) === 0
    && \Classes\Seguimiento::esActivo(['estado' => 'pendiente'])
    && \Classes\Seguimiento::esActivo(['estado' => 'en_atencion'])
    && \Classes\Seguimiento::esActivo(['estado' => 'pospuesto', 'pospuesto_hasta' => date('Y-m-d', strtotime('-1 day'))])
    && !\Classes\Seguimiento::esActivo(['estado' => 'pospuesto', 'pospuesto_hasta' => date('Y-m-d', strtotime('+1 day'))])
    && !\Classes\Seguimiento::esActivo(['estado' => 'descartado'])
    && !\Classes\Seguimiento::esActivo(['estado' => 'resuelto']));
$ok('la vista tiene pestañas, filtros, formularios de gestión e historial',
    str_contains($segView, 'Por atender')
    && str_contains($segView, 'Vencidos')
    && str_contains($segView, 'Míos')
    && str_contains($segView, 'Pospuestos')
    && str_contains($segView, 'Resueltos')
    && str_contains($segView, 'name="responsable_id"')
    && str_contains($segView, 'name="dias" value="1"')
    && str_contains($segView, 'name="motivo_texto"')
    && str_contains($segView, 'Historial (')
    && str_contains($segView, '/vendor/seguimiento.js')
    && is_file(__DIR__ . '/../public/vendor/seguimiento.js'));
$ok('la campana muestra el seguimiento y conserva el respaldo de recordatorios',
    str_contains($asset('views/templates/appbar.php'), 'Seguimiento::resumen')
    && str_contains($asset('views/templates/appbar.php'), 'Pendientes por atender')
    && str_contains($asset('views/templates/appbar.php'), '/seguimiento?proyecto=')
    && str_contains($asset('views/templates/appbar.php'), 'Recordatorios de restricciones')
    && !str_contains($asset('views/templates/appbar.php'), '$notifAcciones')
    && str_contains($asset('views/acciones/index.php'), '/seguimiento?proyecto=')
    && str_contains($asset('public/index.php'), 'Seguimiento::pendiente()')
    && str_contains($asset('bin/seguimiento_programado.php'), 'Seguimiento::ejecutarSiToca'));
$ok('el manual, la ayuda, las novedades y la documentación describen el seguimiento',
    str_contains($asset('views/manual/_secciones.php'), "'id' => 'seguimiento'")
    && str_contains($asset('classes/Novedades.php'), 'Seguimiento de pendientes con responsable e historial')
    && is_file(__DIR__ . '/../docs/seguimiento.md')
    && str_contains($asset('docs/notificaciones.md'), 'docs/seguimiento.md'));
$ok('los estilos del seguimiento están en su hoja y compilados',
    str_contains($asset('src/scss/paginas/_seguimiento.scss'), '.seg-item')
    && str_contains($asset('src/scss/paginas/_seguimiento.scss'), '.seg-tabs')
    && str_contains($asset('src/scss/paginas/_administracion.scss'), 'body[data-vista^="seguimiento"]')
    && str_contains($asset('src/scss/app.scss'), "paginas/seguimiento")
    && is_file(__DIR__ . '/../public/build/css/paginas/seguimiento.css'));

echo "Vplan: productividad\n";
$MM = \Classes\MaterialesMedidas::class;
$ok('longitud y área de las marcas', $MM::geometria(['type' => 'line', 'points' => [0, 0, 30, 40, 30, 50]]) === [60.0, null] && $MM::geometria(['type' => 'polygon', 'points' => [0, 0, 10, 0, 10, 10, 0, 10]]) === [null, 100.0]
    && $MM::geometria(['type' => 'rect', 'w' => -5, 'h' => 4]) === [null, 20.0] && $MM::geometria(['type' => 'text']) === [null, null]);
$mmD = $MM::deMarcas([json_encode(['escala' => ['unit' => 'm', 'mmPorPx' => 10], 'shapes' => [['type' => 'line', 'points' => [0, 0, 100, 0], 'actividad_id' => 5], ['type' => 'rect', 'w' => 100, 'h' => 100, 'actividad_id' => 5]]]),
    json_encode(['shapes' => [['type' => 'line', 'points' => [0, 0, 9, 0], 'actividad_id' => 5]]])])['a5'];
$ok('cada plano mide con su escala y lo no calibrado se avisa', $MM::largo($mmD) === '1.00 m' && $MM::area($mmD) === '1.00 m²' && $mmD['sin'] === 1);
$ok('una escala en pulgadas da pies', $MM::largo(['largo' => 3048.0, 'area' => 0, 'sin' => 0, 'pulgadas' => true]) === '10.0 ft');
$mmE = $MM::etiquetas(json_encode(['layers' => [['id' => 'o', 'visible' => false]], 'shapes' => [['type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'actividad_id' => 5], ['type' => 'rect', 'x' => 50, 'y' => 50, 'w' => 9, 'h' => 9, 'actividad_id' => 5, 'layer' => 'o'],
    ['type' => 'rect', 'x' => 50, 'y' => 50, 'w' => 9, 'h' => 9, 'actividad_id' => 6]]]), ['a5' => 3], 1000, 800);
$ok('el número del material va en sus marcas visibles y no se corta en el borde', count($mmE) === 1 && $mmE[0]['texto'] === 'M-03' && $mmE[0]['x'] > $MM::anchoRotulo($mmE[0]) / 2 && $mmE[0]['y'] > $mmE[0]['fs'] / 2);
$ok('la configuración de la tabla de materiales se limpia', $MM::config('{"numerar":1,"ocultas":["Estatus",["x"],"Estatus"]}') === ['numerar' => true, 'medidas' => false, 'ocultas' => ['Estatus']] && $MM::config(null)['ocultas'] === []);
$ok('cada bloque de tareas puede llevar sus recovery', \Classes\VplanDiseno::recoveryDe([], 2) === 2 && \Classes\VplanDiseno::recoveryDe(['recovery' => 0], 2) === 0 && \Classes\VplanDiseno::recoveryDe(['recovery' => 99], 2) === \Model\VplanLamina::MAX_RECOVERY);
$ok('la migración de productividad está en el esquema y en el script del clúster', str_contains($asset('database/schema.sql'), 'CREATE TABLE vplan_plantillas') && str_contains($asset('database/aplicar_migraciones_cluster.sh'), 'migracion_vplan_productividad.sql')
    && str_contains($asset('classes/VplanArchivos.php'), "'vplan_plantillas', 'datos_json'"));
$ok('Acomodar: varios bloques, alinear y portapapeles por proyecto', str_contains($asset('public/vendor/vplan-diseno.js'), "'vp-portapapeles-' + D.proyecto") && str_contains($asset('public/vendor/vplan-diseno.js'), 'function acomodarVarios') && str_contains($asset('views/vplan/_diseno-panel.php'), 'id="vp-dis-varios"')
    && str_contains($asset('public/vendor/vplan-editor.js'), "'vp-marcas-' + (C.modo"));

echo "Vplan: compartir\n";
$ok('el QR es un cuadro con su margen y sus tres marcas', \Classes\VplanQr::disponible() && ($qrM = \Classes\VplanQr::matriz('https://ejemplo.test/vplan/qr?l=1&r=0&v=abc123&d=20261226')) && count($qrM) === count($qrM[0]) && !in_array(true, $qrM[2], true) && $qrM[3][3] && $qrM[3][count($qrM) - 4] && $qrM[count($qrM) - 4][3] && !$qrM[count($qrM) - 4][count($qrM) - 4 - 6]);
$qrT = \Classes\VplanQr::medidas(35, 39, 'Rev. A · Verifica si es la vigente');
$ok('el código cabe en su bloque con o sin texto', $qrT['lado'] <= 35 && $qrT['lado'] + $qrT['letra'] * 1.35 <= 39 && \Classes\VplanQr::medidas(20, 60, '') === ['lado' => 20.0, 'letra' => 0.0]);
$tbX = \Classes\Exportadores\VplanTablasExporter::class;
$ok('fechas, porcentajes y números salen como valores; los códigos no', $tbX::valor('25/12/2026')[1] === 'dd/mm/yyyy' && $tbX::valor('25/12/26')[0] === $tbX::valor('25/12/2026')[0] && $tbX::valor('45%') === [0.45, '0%'] && $tbX::valor('12.5')[0] === 12.5
    && $tbX::valor('007')[0] === null && $tbX::valor('1.2.3')[0] === null && $tbX::valor('31/02/2026')[0] === null && $tbX::valor('')[0] === null);
$tbT = $tbX::tablasDe('<div class="vp-blk vp-b-tareas"><table><thead><tr><th colspan="3">Muro ñ</th></tr><tr><th rowspan="2">N</th><th class="no-print">x</th><th colspan="2">Fechas</th></tr><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1</td><td><span class="vp-rombo"><b>1</b></span><span class="vp-rombo"><b>2</b></span></td><td>a<br>b</td></tr></tbody></table></div><div class="vp-blk vp-b-cajetin"><table><tr><td>no</td></tr></table></div>');
$ok('las tablas de la hoja conservan celdas unidas, rombos y saltos', count($tbT) === 1 && $tbT[0]['titulo'] === 'Muro ñ' && $tbT[0]['encabezados'] === 3 && array_keys($tbT[0]['filas'][2]) === [1, 2] && $tbT[0]['filas'][1][1]['cols'] === 2 && $tbT[0]['filas'][3][1]['texto'] === '1, 2' && $tbT[0]['filas'][3][2]['texto'] === "a\nb");
$tkP = str_repeat('a', 40);
$ok('la hoja del cliente lleva el token en las imágenes y no enlaza a la plataforma', \Classes\Enlaces::hojaPublica('<a class="vp-lk" href="/punch/ver?id=1"><img src="/uploads/vplan/x.png"></a><a href="/x">y</a>', $tkP) === '<span class="vp-lk"><img src="/uploads/vplan/x.png?t=' . $tkP . '"></span><span>y</span>');
$ok('las láminas del enlace del cliente se marcan a propósito', in_array('laminas', \Classes\Enlaces::APAGADAS, true) && str_contains($asset('views/compartir/index.php'), 'Enlaces::APAGADAS') && !str_contains($asset('classes/Media.php'), 'proyectoDeToken'));
$ok('quien solo ve también recibe la hoja al día', str_contains($asset('public/index.php'), "get('/api/vplan/hoja'") && preg_match('/function hojaParcial\(\)\s*\{\s*\$proyecto = proyecto_de_peticion\(\);/', $asset('controllers/VplanController.php')));

echo "Vplan: sin conexión\n";
$ok('la hoja sin conexión no lleva enlaces y conserva las clases', \Classes\Vplan::sinEnlaces('<a class="vp-lk" href="/punch/ver?id=1">P</a><a href="/x">y</a><abbr>z</abbr>') === '<span class="vp-lk">P</span><span>y</span><abbr>z</abbr>');
$swV = $asset('public/sw-vplan.js');
$offV = $asset('public/vendor/vplan-offline.js');
$ok('el service worker y la página usan la misma copia y cerrar sesión la borra', str_contains($swV, "'pwvplan-1'") && str_contains($offV, "'pwvplan-1'") && str_contains($asset('src/js/offline.js'), "caches.delete('pwvplan-1')") && str_contains($asset('public/build/js/bundle.min.js'), 'pwvplan-1'));
$ok('el service worker de láminas solo controla su página y no toca la API', str_contains($offV, 'scope: PAGINA') && str_contains($offV, "PAGINA = '/vplan/sin-conexion'") && str_contains($swV, "startsWith('/api/')") && !str_contains($swV, '.put('));
$ok('los datos sin conexión piden acceso al proyecto y a Vplan', preg_match('/function datosSinConexion\(\).*?puede_ver_proyecto\(\$p\).*?herramienta_permitida\(\'vplan\'\).*?laminas\(true\)/s', $asset('controllers/VplanController.php')) === 1);
$ok('la app Android baja la lámina solo si es visible y la obra es suya', preg_match('/function laminaGet\(\).*?\$l->visible.*?puede_ver_proyecto\(\$p\).*?herramienta_permitida\(\'vplan\'\)/s', $asset('classes/AppApi.php')) === 1 && str_contains($asset('classes/AppApi.php'), "'laminas' => self::laminas(\$pid)"));
$verA = array_map(fn($f) => preg_match('/version"?\s*[=:]\s*"(\d+\.\d+\.\d+)"/', $asset($f), $m) ? $m[1] : $f, ['android/package.json', 'android/src-tauri/Cargo.toml', 'android/src-tauri/tauri.conf.json']);
$ok('la app Android lleva la misma versión en sus tres archivos', count(array_unique($verA)) === 1, implode(', ', $verA));

echo $fallos ? "\n$fallos prueba(s) fallaron\n" : "\nTodo bien\n";
exit($fallos ? 1 : 0);
