<?php
use Classes\CurvaProductividad as CP;
use Classes\CurvasEstilo;
$n = $serie['n'];
$fmtF = fn($f) => date('n/j/y', strtotime($f));
$datos = [
    'labels' => array_map($fmtF, $serie['fechas']), 'unidad' => $curva->unidad, 'nombre' => $curva->nombre,
    'planeado' => $serie['planeado'], 'actual' => $serie['actual'], 'planeadoAcum' => $serie['planeado_acum'], 'actualAcum' => $serie['actual_acum'],
    'partes' => $serie['actual_partes'] ?? [],
    'hoy' => $serie['hoy'], 'hoyTexto' => 'HOY ' . date('d/m/y'),
];
$estilo = CurvasEstilo::deCurva($curva);
$totalPlan = array_sum(array_map(fn($v) => (float)$v, $serie['planeado']));
$totalReal = 0.0;
foreach ($serie['actual'] as $v) { if ($v !== null) $totalReal += (float)$v; }
$ultimoAcum = null;
foreach ($serie['actual_acum'] as $v) { if ($v !== null) $ultimoAcum = $v; }
$avanceReal = $ultimoAcum === null ? null : round($ultimoAcum / max(1, (int)$curva->cantidad) * 100, 1);
$kpis = [
    ['etiqueta' => 'Planeado (' . $curva->unidad . ')', 'valor' => number_format($totalPlan), 'titulo' => 'Suma del planeado en todas las semanas'],
    ['etiqueta' => 'Real (' . $curva->unidad . ')', 'valor' => number_format($totalReal), 'titulo' => 'Suma de los reales capturados o de los partes diarios'],
    ['etiqueta' => 'Avance real acumulado', 'valor' => $avanceReal === null ? '—' : number_format($avanceReal, 1) . ' %', 'tono' => 'primario'],
    ['etiqueta' => 'Semanas', 'valor' => (string)$n],
];
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-chart-line"></i> <?php echo s($curva->nombre); ?></h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · <?php echo number_format((int)$curva->cantidad); ?> <?php echo s($curva->unidad); ?> · <?php echo s(CP::TIPOS[$curva->tipo_curva]); ?> · <?php echo $n; ?> semana(s)</p>
        <?php $materiales = $materiales ?? []; ?>
        <?php if ($materiales): ?>
            <div class="curva-mats curva-mats-ver">
                <?php foreach ($materiales as $m): ?>
                    <span class="curva-mat-chip" title="<?php echo s($m->nombre); ?>">
                        <?php if ($m->imagen): ?>
                            <img class="curva-mat-thumb curva-mat-thumb-sm" src="/uploads/materiales/<?php echo s($m->imagen); ?>" alt="" loading="lazy" decoding="async">
                        <?php else: ?>
                            <span class="curva-mat-thumb curva-mat-thumb-sm mat-thumb-vacio" aria-hidden="true"><i class="fa-regular fa-image"></i></span>
                        <?php endif; ?>
                        <span class="curva-mat-chip-nombre"><?php echo s($m->nombre); ?></span>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="la-controles">
        <a href="/curvas/maestra?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-ghost">Gráfica maestra</a>
        <?php if ($puedeEditar): ?><a href="/curvas/editar?proyecto=<?php echo s($proyecto->id); ?>&id=<?php echo s($curva->id); ?>" class="btn btn-ghost">Editar</a><?php endif; ?>
        <a href="/curvas?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-ghost">← Curvas</a>
    </div>
</div>

<div class="curva-pagina">
<div class="card curva-datos">
    <div class="la-wrap">
    <table class="curva-tabla" id="curva-tabla">
        <thead><tr><th><?php echo s($curva->nombre); ?></th><?php foreach ($serie['fechas'] as $f): ?><th class="mono"><?php echo s($fmtF($f)); ?></th><?php endforeach; ?></tr></thead>
        <tbody>
            <tr><th>Planned <?php echo s($curva->unidad); ?></th><?php foreach ($serie['planeado'] as $v): ?><td><?php echo number_format($v); ?></td><?php endforeach; ?></tr>
            <tr><th>Actual <?php echo s($curva->unidad); ?></th>
                <?php foreach ($serie['actual'] as $i => $v): $dePartes = ($serie['actual_origen'][$i] ?? null) === 'partes'; ?>
                    <td><?php if ($puedeEditar): ?><input type="number" min="0" step="any" class="curva-real<?php echo $dePartes ? ' curva-real-auto' : ''; ?>" data-periodo="<?php echo $i; ?>" value="<?php echo $v === null ? '' : s($v + 0); ?>"<?php echo $dePartes ? ' title="Suma de los partes diarios de esta semana. Escribe un valor para reemplazarla o déjalo vacío para volver a la suma."' : ''; ?>><?php else: ?><?php echo $v === null ? '' : number_format($v); ?><?php endif; ?></td>
                <?php endforeach; ?></tr>
            <tr><th>Planned Cumulative <?php echo s($curva->unidad); ?></th><?php foreach ($serie['planeado_acum'] as $v): ?><td><?php echo number_format($v); ?></td><?php endforeach; ?></tr>
            <tr id="fila-actual-acum"><th>Actual Cumulative <?php echo s($curva->unidad); ?></th><?php foreach ($serie['actual_acum'] as $v): ?><td><?php echo $v === null ? '' : number_format($v); ?></td><?php endforeach; ?></tr>
        </tbody>
    </table>
    </div>
    <p class="text-muted text-sm curva-nota">Las celdas con borde punteado suman las cantidades capturadas en el <a href="/reportes?proyecto=<?php echo s($proyecto->id); ?>">parte diario</a>. Si escribes un valor en una semana, reemplaza a esa suma; si lo dejas vacío, vuelve a la suma de partes.</p>
</div>

<?php
$gTipo = 'curva';
$gEstilo = $estilo;
$gEditable = $puedeEditar;
$gProyectoId = (int)$proyecto->id;
$gCurvaId = (int)$curva->id;
$gCanvasId = 'grafica';
$gIcono = 'fa-chart-column';
$gEtiqueta = 'Curva de productividad';
$gMeta = $n . ' semana' . ($n === 1 ? '' : 's') . ' · ' . $curva->unidad;
$gKpis = $kpis;
$gNota = '';
$gAria = 'Gráfica de avance planeado y real de la curva ' . $curva->nombre;
$gSemanas = $n;
include __DIR__ . '/_grafica.php';
?>
</div>

<script src="/vendor/chart.umd.js"></script>
<script src="/vendor/curvas-graficas.js"></script>
<script>
(function () {
    const D = <?php echo json_encode($datos, JSON_UNESCAPED_UNICODE); ?>;
    const curvaId = <?php echo (int)$curva->id; ?>;
    const card = document.querySelector('[data-curvas-card]');
    const nf = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
    const ctrl = CurvasGraficas.crear('curva', document.getElementById('grafica'), {
        labels: D.labels, nombre: D.nombre, unidad: D.unidad,
        planeado: D.planeado, actual: D.actual, planeadoAcum: D.planeadoAcum, actualAcum: D.actualAcum,
        hoy: D.hoy, hoyTexto: D.hoyTexto, estilo: <?php echo json_encode($estilo); ?>,
    });
    CurvasGraficas.montarBarra(card, ctrl, { guardar: <?php echo $puedeEditar ? 'true' : 'false'; ?>, nombre: D.nombre });

    // Captura del real: guarda, recalcula el acumulado y actualiza gráfica y tabla
    const inputs = [...document.querySelectorAll('.curva-real')];
    const filaAcum = document.querySelectorAll('#fila-actual-acum td');
    const recalcular = () => {
        const vals = inputs.map(i => i.value === '' ? null : parseFloat(i.value));
        let ultimo = -1; vals.forEach((v, i) => { if (v !== null && !isNaN(v)) ultimo = i; });
        let acc = 0;
        const acum = vals.map((v, i) => { acc += (v && !isNaN(v)) ? v : 0; return i <= ultimo ? acc : null; });
        ctrl.actualizarDatos({ actual: vals, actualAcum: acum });
        filaAcum.forEach((td, i) => { td.textContent = acum[i] === null ? '' : nf.format(acum[i]); });
    };
    inputs.forEach(inp => inp.addEventListener('change', async () => {
        inp.classList.remove('msr-error');
        try {
            const r = await fetch('/api/curvas/real', { method: 'POST', body: new URLSearchParams({ curva: curvaId, periodo: inp.dataset.periodo, valor: inp.value }) });
            const d = await r.json();
            if (!d.success) { inp.classList.add('msr-error'); return; }
            const i = Number(inp.dataset.periodo);
            D.partes[i] = d.partes;
            const auto = !d.manual && d.partes !== null;
            inp.value = d.valor === null ? '' : d.valor;
            inp.classList.toggle('curva-real-auto', auto);
            if (auto) inp.title = 'Suma de los partes diarios de esta semana. Escribe un valor para reemplazarla o déjalo vacío para volver a la suma.';
            else inp.removeAttribute('title');
            recalcular();
        } catch (_) { inp.classList.add('msr-error'); }
    }));
})();
</script>
