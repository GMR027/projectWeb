<?php $series = $maestra['series']; ?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-chart-area"></i> Gráfica maestra</h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · programa del <?php echo formatear_fecha($proyecto->fecha_inicio); ?> al <?php echo formatear_fecha($proyecto->fecha_fin); ?> · avance acumulado (%) de cada curva</p>
    </div>
    <div class="la-controles">
        <a href="/curvas/s?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-ghost"><i class="fa-solid fa-chart-line"></i> Curva S del programa</a>
        <a href="/curvas?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-ghost">← Curvas</a>
    </div>
</div>
<?php if (!$series): ?>
    <div class="card"><?php echo estado_vacio('fa-chart-area', 'Aún no hay curvas',
        'Crea al menos una curva para comparar su productividad en la gráfica maestra.',
        null, null, '', 'estado-vacio-sm'); ?></div>
<?php else: ?>
<?php
$estilo = $estiloGrafica ?? \Classes\CurvasEstilo::deProyecto($proyecto, 'curva_maestra_estilo');
$gTipo = 'maestra';
$gEstilo = $estilo;
$gEditable = $puedeEditar ?? false;
$gProyectoId = (int)$proyecto->id;
$gCurvaId = 0;
$gCanvasId = 'maestra';
$gIcono = 'fa-chart-area';
$gEtiqueta = 'Gráfica maestra';
$gMeta = count($series) . ' curva' . (count($series) === 1 ? '' : 's') . ' · ' . count($maestra['semanas']) . ' semanas';
$gKpis = [
    ['etiqueta' => 'Curvas comparadas', 'valor' => (string)count($series), 'tono' => 'primario'],
    ['etiqueta' => 'Semanas del programa', 'valor' => (string)count($maestra['semanas'])],
    ['etiqueta' => 'Inicio del programa', 'valor' => date('d/m/y', strtotime($proyecto->fecha_inicio))],
    ['etiqueta' => 'Fin del programa', 'valor' => date('d/m/y', strtotime($proyecto->fecha_fin))],
];
$gNota = 'Línea continua = planeado · línea discontinua = real. Haz clic en una leyenda para ocultar o mostrar esa curva.';
$gAria = 'Gráfica maestra de avance acumulado de las curvas del proyecto';
?>
<div class="curva-pagina">
<?php include __DIR__ . '/_grafica.php'; ?>
</div>
<script src="/vendor/chart.umd.js"></script>
<script src="/vendor/curvas-graficas.js"></script>
<script>
(function () {
    const M = <?php echo json_encode($maestra, JSON_UNESCAPED_UNICODE); ?>;
    const card = document.querySelector('[data-curvas-card]');
    const fmt = d => { const [y, m, dd] = d.split('-'); return dd + '/' + m + '/' + y.slice(2); };
    const ctrl = CurvasGraficas.crear('maestra', document.getElementById('maestra'), {
        labels: M.semanas.map(fmt),
        series: M.series,
        hoy: M.hoy,
        hoyTexto: 'HOY <?php echo date('d/m/y', strtotime($maestra['hoy_fecha'] ?? 'today')); ?>',
        titulo: 'GRÁFICA MAESTRA',
        estilo: <?php echo json_encode($estilo); ?>,
        nombre: 'gráfica maestra',
    });
    CurvasGraficas.montarBarra(card, ctrl, { guardar: <?php echo !empty($gEditable) ? 'true' : 'false'; ?>, nombre: 'grafica-maestra' });
})();
</script>
<?php endif; ?>
