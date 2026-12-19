<?php

namespace Controllers;

use MVC\Router;
use Model\Proyecto;
use Model\Restriccion;
use Model\RestriccionArchivo;
use Model\RestriccionHistorial;
use Classes\Restricciones;

/** Herramienta Restricciones (Planeación): tablero, lista, historial permanente y reportes */
class RestriccionesController
{
    public static function index(Router $router)
    {
        redirigir_si_no_auth();
        $proyecto = proyecto_de_peticion();
        $pid = (int)$proyecto->id;
        $gestiona = puede_gestionar_proyecto($proyecto);
        $puedeEliminar = puede_borrar_contenido($proyecto);

        $tab = in_array($_GET['tab'] ?? '', ['tablero', 'lista', 'historial', 'reporte'], true) ? $_GET['tab'] : 'tablero';
        $filtros = [
            'q' => mb_substr(trim(texto_param($_GET['q'] ?? '')), 0, 80),
            'tipo' => filter_var($_GET['tipo'] ?? null, FILTER_VALIDATE_INT) ?: 0,
            'estado' => in_array($_GET['estado'] ?? '', ['activa', 'vencida', 'resuelta', 'cancelada', 'eliminada'], true) ? $_GET['estado'] : '',
            'responsable' => filter_var($_GET['responsable'] ?? null, FILTER_VALIDATE_INT) ?: 0,
            'actividad' => filter_var($_GET['actividad'] ?? null, FILTER_VALIDATE_INT) ?: 0,
        ];
        $lineaId = filter_var($_GET['lb'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $vista = Restricciones::filasDeTab($pid, $tab, $filtros);
        $filas = $vista['filas'];
        $reporte = null;
        if ($tab === 'reporte') {
            $reporte = Restricciones::calcularReporte($pid, $filas, $lineaId);
            $filas = $reporte['filas'];
        }
        $datos = ['actuales' => $vista['actuales'], 'eliminadas' => $vista['eliminadas']];

        $router->render('restricciones/index', [
            'titulo' => 'Restricciones - ' . $proyecto->nombre,
            'proyecto' => $proyecto,
            'tab' => $tab,
            'filtros' => $filtros,
            'filas' => $filas,
            'datos' => $datos,
            'reporte' => $reporte,
            'lineaId' => $lineaId,
            'resumen' => Restricciones::resumen($pid),
            'recordatorios' => Restricciones::recordatoriosPendientes($pid, 12),
            'tipos' => Restricciones::tipos(),
            'responsables' => Restricciones::responsables($pid),
            'puedeEditar' => $gestiona,
            'puedeEliminar' => $puedeEliminar,
            'ok' => texto_param($_GET['ok'] ?? ''),
            'creado_desde' => texto_param($_GET['creado'] ?? ''),
        ]);
    }

    public static function ver(Router $router)
    {
        redirigir_si_no_auth();
        $hid = filter_var($_GET['historial'] ?? null, FILTER_VALIDATE_INT);
        $rid = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $proyecto = null;
        $restriccion = null;
        $historial = null;
        if ($hid) {
            $historial = RestriccionHistorial::find($hid);
            if (!$historial) { header('Location: /proyectos'); exit; }
            $proyecto = Proyecto::find((int)$historial->proyecto_id);
        } elseif ($rid) {
            $restriccion = Restriccion::find($rid);
            if (!$restriccion) { header('Location: /proyectos'); exit; }
            $proyecto = Proyecto::find(Restricciones::proyectoIdDe($restriccion));
        }
        if (!$proyecto) {
            $proyecto = Proyecto::find(filter_var($_GET['proyecto'] ?? null, FILTER_VALIDATE_INT));
        }
        if (!$proyecto) { header('Location: /proyectos'); exit; }
        exigir_ver_proyecto($proyecto);
        $pid = (int)$proyecto->id;

        $lineaId = filter_var($_GET['lb'] ?? null, FILTER_VALIDATE_INT) ?: null;
        if ($historial) {
            $filaHist = get_object_vars($historial);
            $filaHist['eliminada'] = true;
            $met = Restricciones::calcularReporte($pid, [$filaHist], $lineaId);
            $router->render('restricciones/ver', [
                'titulo' => 'Restricción eliminada - ' . $proyecto->nombre,
                'proyecto' => $proyecto,
                'esHistorial' => true,
                'historial' => $historial,
                'restriccion' => null,
                'clave' => (string)$historial->tipo_clave,
                'datosHist' => $historial->json('datos_json'),
                'eventos' => $historial->json('eventos_json'),
                'archivos' => $historial->json('archivos_json'),
                'recordatorios' => $historial->json('recordatorios_json'),
                'climas' => $historial->json('clima_json'),
                'metricas' => $met['filas'][0] ?? [],
                'referencia' => $met['referencia'] ?? [],
                'actividad' => null,
                'puedeEditar' => false,
                'puedeEliminar' => false,
                'ok' => '',
            ]);
            return;
        }

        $info = Restricciones::infoActividad((int)$restriccion->actividad_id);
        $clave = Restricciones::claveTipoId((int)$restriccion->tipo_id);
        $filaAct = [
            'id' => (int)$restriccion->id, 'actividad_id' => (int)$restriccion->actividad_id,
            'subactividad_id' => $restriccion->subactividad_id, 'tipo_id' => (int)$restriccion->tipo_id,
            'tipo_nombre' => (string)($restriccion->getTipo()?->nombre ?? ''), 'tipo_clave' => $clave,
            'estado' => $restriccion->estado, 'codigo' => $restriccion->codigo, 'descripcion' => $restriccion->descripcion,
            'fecha' => $restriccion->fecha, 'fecha_limite' => $restriccion->fecha_limite,
            'creado' => $restriccion->creado, 'resuelta_en' => $restriccion->resuelta_en, 'resuelta_por' => $restriccion->resuelta_por,
            'responsable_id' => $restriccion->responsable_id, 'responsable_texto' => $restriccion->responsable_texto,
            'contrato_motivo' => $restriccion->contrato_motivo, 'depende_de' => $restriccion->depende_de,
            'eliminada' => false,
        ];
        $met = Restricciones::calcularReporte($pid, [$filaAct], $lineaId);
        $router->render('restricciones/ver', [
            'titulo' => 'Restricción - ' . $proyecto->nombre,
            'proyecto' => $proyecto,
            'esHistorial' => false,
            'historial' => null,
            'restriccion' => $restriccion,
            'clave' => $clave,
            'descripcionCompleta' => Restricciones::descripcionCompleta($restriccion),
            'responsableNombre' => Restricciones::nombreResponsable($restriccion),
            'materialNombre' => $restriccion->material_id ? Restricciones::nombreMaterial((int)$restriccion->material_id) : '',
            'equipoNombre' => $restriccion->equipo_id ? Restricciones::nombreEquipo((int)$restriccion->equipo_id) : '',
            'contratoNombre' => $restriccion->contrato_id ? Restricciones::nombreContrato((int)$restriccion->contrato_id) : '',
            'rfiNombre' => $restriccion->rfi_id ? Restricciones::nombreRfi((int)$restriccion->rfi_id) : '',
            'submittalNombre' => $restriccion->submittal_id ? Restricciones::nombreSubmittal((int)$restriccion->submittal_id) : '',
            'eventos' => Restricciones::eventos((int)$restriccion->id),
            'archivos' => Restricciones::archivos((int)$restriccion->id),
            'recordatorios' => Restricciones::recordatorios((int)$restriccion->id),
            'climas' => Restricciones::climas((int)$restriccion->id),
            'metricas' => $met['filas'][0] ?? [],
            'referencia' => $met['referencia'] ?? [],
            'actividad' => $info,
            'puedeEditar' => puede_gestionar_proyecto($proyecto),
            'puedeEliminar' => puede_borrar_contenido($proyecto),
            'ok' => texto_param($_GET['ok'] ?? ''),
        ]);
    }

    /** Pospone un día un recordatorio desde la ficha web */
    public static function posponer()
    {
        redirigir_si_no_auth();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Location: /proyectos'); exit; }
        $recId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $f = $recId ? Restricciones::recordatorioConProyecto((int)$recId) : null;
        if (!$f) { header('Location: /proyectos'); exit; }
        $p = Proyecto::find((int)$f['proyecto_id']);
        if (!$p) { header('Location: /proyectos'); exit; }
        exigir_gestionar_proyecto($p);
        Restricciones::posponerRecordatorio((int)$recId, (int)($_POST['dias'] ?? 1), usuario_actual() ?: []);
        header('Location: /restricciones/ver?proyecto=' . (int)$p->id . '&id=' . (int)$f['restriccion_id'] . '&ok=pospuesto');
        exit;
    }

    /** Descarga/visualiza un anexo de una restricción */
    public static function archivo()
    {
        redirigir_si_no_auth();
        $aid = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $a = $aid ? RestriccionArchivo::find($aid) : null;
        if (!$a) { http_response_code(404); exit('Archivo no encontrado'); }
        $r = Restriccion::find((int)$a->restriccion_id);
        if (!$r) { http_response_code(404); exit('Restricción no encontrada'); }
        $pid = Restricciones::proyectoIdDe($r);
        $p = Proyecto::find($pid);
        if (!$p || !puede_ver_proyecto($p)) { http_response_code(403); exit('No autorizado'); }
        if ($a->origen === 'archivo' && $a->archivo_id) {
            header('Location: /archivos/descargar?id=' . (int)$a->archivo_id);
            exit;
        }
        $ruta = Restricciones::rutaArchivoSubido($a, $pid, (int)$r->id);
        if (!$ruta || !is_file($ruta)) { http_response_code(404); exit('El archivo ya no está disponible'); }
        $inline = !empty($_GET['inline']) && in_array(strtolower(pathinfo($ruta, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'], true);
        $mime = $a->mime ?: (function_exists('mime_content_type') ? (mime_content_type($ruta) ?: 'application/octet-stream') : 'application/octet-stream');
        $nombre = str_replace(['"', "\r", "\n"], '', (string)($a->nombre_original ?: $a->nombre ?: 'archivo'));
        header_remove('Content-Type');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nombre . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }

    /** Vista previa del clima de 24 h para el formulario (no guarda) */
    public static function apiClima()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_respuesta(['ok' => false, 'error' => 'Método no permitido'], 405);
        $p = proyecto_api('gestionar');
        $r = Restricciones::previewClima($p, $_POST);
        json_respuesta($r, !empty($r['ok']) ? 200 : 422);
    }

    /** Exporta lista/historial/reporte a un PDF ejecutivo (tabloide horizontal) */
    public static function exportar()
    {
        redirigir_si_no_auth();
        $p = proyecto_de_peticion();
        if (!puede_descargar()) { http_response_code(403); exit('No autorizado'); }
        $pid = (int)$p->id;
        $tab = in_array($_GET['tab'] ?? 'lista', ['lista', 'historial', 'reporte'], true) ? $_GET['tab'] : 'lista';
        $filtros = [
            'q' => mb_substr(trim(texto_param($_GET['q'] ?? '')), 0, 80),
            'tipo' => filter_var($_GET['tipo'] ?? null, FILTER_VALIDATE_INT) ?: 0,
            'estado' => in_array($_GET['estado'] ?? '', ['activa', 'vencida', 'resuelta', 'cancelada', 'eliminada'], true) ? $_GET['estado'] : '',
            'actividad' => filter_var($_GET['actividad'] ?? null, FILTER_VALIDATE_INT) ?: 0,
        ];
        $lineaId = filter_var($_GET['lb'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $vista = Restricciones::filasDeTab($pid, $tab, $filtros);
        $rep = Restricciones::calcularReporte($pid, $vista['filas'], $lineaId);
        $filas = $rep['filas'];
        $resumen = $rep['resumen'];
        $ref = $rep['referencia'];
        $porActividad = Restricciones::porActividadReporte($filas);
        $linea = $ref['linea'] ?? null;
        $proyecto = $resumen['proyecto'] ?? [];
        $finActual = (string)($proyecto['fin_actual'] ?? '');
        $finOriginal = (string)($proyecto['fin_original'] ?? '');
        $desfaseProyecto = $proyecto['desfase_dias'] ?? null;
        $filtrosTxt = trim(($filtros['q'] !== '' ? 'Búsqueda: ' . $filtros['q'] . ' · ' : '')
            . ($filtros['estado'] !== '' ? 'Estado: ' . $filtros['estado'] . ' · ' : ''), ' ·');

        $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $corto = fn($t, $n) => \Classes\Restricciones::corto((string)$t, (int)$n);
        $fmtSigno = fn($v) => $v === null ? '—' : (($v > 0 ? '+' : '') . (int)$v . ' d');
        $fmtDias = fn($v) => $v === null ? '—' : (rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.') . ' d');
        $paleta = ['#fd761a', '#1d4ed8', '#131b2e', '#0f766e', '#ba1a1a', '#64748b'];

        $grafico = function (string $titulo, array $items, string $nota = '', string $unidad = 'd') use ($e, $corto): string {
            if (!$items) return '<div class="chart"><h3>' . $e($titulo) . '</h3><p class="chart-empty">Sin datos suficientes para graficar.</p></div>';
            $max = 0.0;
            foreach ($items as $it) $max = max($max, abs((float)$it['value']));
            $html = '<div class="chart"><h3>' . $e($titulo) . '</h3>';
            if ($nota !== '') $html .= '<p class="chart-nota">' . $e($nota) . '</p>';
            $html .= '<table class="chart-tabla">';
            foreach ($items as $it) {
                $val = (float)$it['value'];
                $w = $max > 0 ? min(100, abs($val) / $max * 100) : 0;
                $color = $it['color'] ?? '#fd761a';
                $txt = $it['text'] ?? (($val > 0 ? '+' : '') . rtrim(rtrim(number_format($val, 1, '.', ''), '0'), '.') . ' ' . $unidad);
                $html .= '<tr><td class="chart-lab">' . $e($corto((string)$it['label'], 42)) . '</td>'
                    . '<td class="chart-track-cell"><div class="chart-track"><div class="chart-fill" style="width:' . round($w, 2) . '%;background-color:' . $color . ';"></div></div></td>'
                    . '<td class="chart-val">' . $e($txt) . '</td></tr>';
            }
            $html .= '</table></div>';
            return $html;
        };

        $graficoDivergente = function (string $titulo, array $items, string $nota = '') use ($e, $corto): string {
            if (!$items) return '<div class="chart"><h3>' . $e($titulo) . '</h3><p class="chart-empty">Sin desfases registrados.</p></div>';
            $max = 0.0;
            foreach ($items as $it) $max = max($max, abs((float)$it['value']));
            if ($max <= 0) $max = 1;
            $html = '<div class="chart"><h3>' . $e($titulo) . '</h3>';
            if ($nota !== '') $html .= '<p class="chart-nota">' . $e($nota) . '</p>';
            $html .= '<table class="chart-leyenda"><tr><td><span class="lg-dot" style="background-color:#0f766e;"></span>Adelanto (- días)</td><td class="der"><span class="lg-dot" style="background-color:#ba1a1a;"></span>Atraso (+ días)</td></tr></table>';
            $html .= '<table class="chart-tabla div">';
            foreach ($items as $it) {
                $val = (float)$it['value'];
                $w = min(50, abs($val) / $max * 50);
                $txt = $it['text'] ?? $fmtSigno((int)$val);
                $fill = '';
                if ($val > 0) $fill = '<div class="div-mitad der"><div class="div-fill" style="width:' . round($w, 2) . '%;background-color:#ba1a1a;"></div></div>';
                elseif ($val < 0) $fill = '<div class="div-mitad izq"><div class="div-fill" style="width:' . round($w, 2) . '%;background-color:#0f766e;"></div></div>';
                else $fill = '<div class="div-mitad izq"></div><div class="div-mitad der"></div>';
                if ($val > 0) $fill = '<div class="div-mitad izq"></div>' . $fill;
                if ($val < 0) $fill = $fill . '<div class="div-mitad der"></div>';
                $html .= '<tr><td class="chart-lab">' . $e($corto((string)$it['label'], 46)) . '</td>'
                    . '<td class="chart-track-cell div-cell"><table class="div-track"><tr>' . $fill . '</tr></table></td>'
                    . '<td class="chart-val">' . $e($txt) . '</td></tr>';
            }
            $html .= '</table></div>';
            return $html;
        };

        // ---- gráficos ----
        $respItems = [];
        $sumAtrasoResp = 0;
        foreach ($resumen['por_responsable'] as $nom => $g) {
            $sumAtrasoResp += (int)$g['atraso_total'];
            if ((int)$g['atraso_total'] > 0) $respItems[] = ['label' => $nom, 'value' => (int)$g['atraso_total'], 'text' => (int)$g['atraso_total'] . ' d · ' . (int)$g['n'] . ' restr.'];
        }
        if ($sumAtrasoResp > 0) {
            $respTitulo = 'Atraso acumulado por responsable';
            usort($respItems, fn($a, $b) => $b['value'] <=> $a['value']);
        } else {
            $respTitulo = 'Restricciones por responsable';
            $respItems = [];
            foreach ($resumen['por_responsable'] as $nom => $g) $respItems[] = ['label' => $nom, 'value' => (int)$g['n'], 'text' => (int)$g['n'] . ' restr.'];
            usort($respItems, fn($a, $b) => $b['value'] <=> $a['value']);
        }
        $respItems = array_slice($respItems, 0, 6);
        foreach ($respItems as $i => &$it) $it['color'] = $paleta[$i % count($paleta)];
        unset($it);

        $tipoItems = [];
        $hayTiempoTipo = false;
        foreach ($resumen['por_tipo'] as $nom => $g) {
            if ($g['tiempo_promedio'] !== null) {
                $hayTiempoTipo = true;
                $tipoItems[] = ['label' => $nom, 'value' => (float)$g['tiempo_promedio'], 'text' => rtrim(rtrim(number_format((float)$g['tiempo_promedio'], 1, '.', ''), '0'), '.') . ' d · ' . (int)$g['resueltas'] . ' resueltas'];
            }
        }
        if ($hayTiempoTipo) {
            $tipoTitulo = 'Tiempo promedio de resolución por tipo';
            usort($tipoItems, fn($a, $b) => $b['value'] <=> $a['value']);
        } else {
            $tipoTitulo = 'Restricciones por tipo';
            foreach ($resumen['por_tipo'] as $nom => $g) $tipoItems[] = ['label' => $nom, 'value' => (int)$g['n'], 'text' => (int)$g['n'] . ' restr.'];
            usort($tipoItems, fn($a, $b) => $b['value'] <=> $a['value']);
        }
        $tipoItems = array_slice($tipoItems, 0, 6);
        foreach ($tipoItems as $i => &$it) $it['color'] = $paleta[($i + 1) % count($paleta)];
        unset($it);

        $actItems = [];
        $hayDesfase = false;
        foreach ($porActividad as $a) if ($a['desfase_dias'] !== null) { $hayDesfase = true; break; }
        if ($hayDesfase) {
            foreach ($porActividad as $a) {
                if ($a['desfase_dias'] === null) continue;
                $v = (int)$a['desfase_dias'];
                $actItems[] = ['label' => $a['entidad'], 'value' => $v, 'text' => (($v > 0 ? '+' : '') . $v . ' d')];
            }
            $actTitulo = 'Impacto en la terminación de actividades';
            $actNota = 'Días de desfase del fin actual contra la fecha original de la línea base.';
            usort($actItems, fn($a, $b) => abs($b['value']) <=> abs($a['value']));
            $actItems = array_slice($actItems, 0, 10);
            $actChart = $graficoDivergente($actTitulo, $actItems, $actNota);
        } else {
            foreach ($porActividad as $a) {
                if ((int)$a['atraso_total'] <= 0) continue;
                $actItems[] = ['label' => $a['entidad'], 'value' => (int)$a['atraso_total'], 'text' => (int)$a['atraso_total'] . ' d · ' . (int)$a['restricciones'] . ' restr.'];
            }
            $actTitulo = 'Atraso de restricciones por actividad';
            $actNota = $linea ? 'Sin desfase calculable para las actividades mostradas; se muestra el atraso acumulado de sus restricciones.' : 'Sin línea base registrada: se muestra el atraso acumulado de las restricciones por actividad. Captura una línea base para ver el desfase de fechas.';
            usort($actItems, fn($a, $b) => $b['value'] <=> $a['value']);
            $actItems = array_slice($actItems, 0, 10);
            foreach ($actItems as $i => &$it) $it['color'] = $i % 2 ? '#1d4ed8' : '#fd761a';
            unset($it);
            $actChart = $grafico($actTitulo, $actItems, $actNota);
        }

        // ---- distribución apilada ----
        $segs = [
            ['Activas', (int)$resumen['activas'], '#fd761a', '#5c2400'],
            ['Resueltas', (int)$resumen['resueltas'], '#1d4ed8', '#ffffff'],
            ['Canceladas', (int)$resumen['canceladas'], '#131b2e', '#ffffff'],
            ['Eliminadas', (int)$resumen['eliminadas'], '#c6c6cd', '#1f2937'],
        ];
        $totSeg = max(1, (int)$resumen['total']);
        $stackHtml = '<table class="stack"><tr>';
        $haySeg = false;
        foreach ($segs as [$lbl, $n, $col, $txt]) {
            if ($n <= 0) continue;
            $haySeg = true;
            $pct = $n / $totSeg * 100;
            $stackHtml .= '<td style="width:' . round($pct, 2) . '%;background-color:' . $col . ';color:' . $txt . ';">' . ($pct >= 7 ? round($pct) . '%' : '') . '</td>';
        }
        if (!$haySeg) $stackHtml .= '<td style="width:100%;background-color:#e2e8f0;">&nbsp;</td>';
        $stackHtml .= '</tr></table>';
        $legendHtml = '<table class="legend"><tr>';
        foreach ($segs as [$lbl, $n, $col]) {
            $pct = $totSeg > 0 ? round($n / $totSeg * 100, 1) : 0;
            $legendHtml .= '<td><span class="legend-dot" style="background-color:' . $col . ';"></span>' . $e($lbl) . ': <strong>' . (int)$n . '</strong> <span class="muted">(' . $pct . '%)</span></td>';
        }
        $legendHtml .= '</tr></table>';

        // ---- tablas ----
        $tablaPdf = function (array $cols, array $rows, string $clase = '') use ($e): string {
            $h = '<table class="tabla-pdf ' . $clase . '"><thead><tr>' . implode('', array_map(fn($c) => '<th>' . $e($c) . '</th>', $cols)) . '</tr></thead><tbody>';
            if (!$rows) $h .= '<tr><td colspan="' . count($cols) . '" class="vacio">Sin datos para mostrar.</td></tr>';
            $i = 0;
            foreach ($rows as $fila) $h .= '<tr class="' . (($i++ % 2) ? 'par' : '') . '">' . implode('', array_map(fn($v) => '<td>' . $e($v) . '</td>', $fila)) . '</tr>';
            return $h . '</tbody></table>';
        };
        $respRows = [];
        foreach ($resumen['por_responsable'] as $nom => $g) {
            $respRows[] = [$nom, $g['n'], $g['resueltas'], $fmtDias($g['tiempo_promedio']), $g['tarde_n'], $g['atraso_total'] . ' d'];
        }
        $tipoRows = [];
        foreach ($resumen['por_tipo'] as $nom => $g) {
            $tipoRows[] = [$nom, $g['n'], $g['resueltas'], $fmtDias($g['tiempo_promedio']), $g['tarde_n'], $g['atraso_total'] . ' d'];
        }
        $actRows = [];
        foreach ($porActividad as $a) {
            $actRows[] = [$a['entidad'], $a['restricciones'], $a['activas'], $a['resueltas'], $a['eliminadas'],
                formatear_fecha($a['fin_actual'] ?? '') ?: '—', formatear_fecha($a['fin_original'] ?? '') ?: '—',
                $a['desfase_dias'] !== null ? $fmtSigno((int)$a['desfase_dias']) : ($a['desfase_texto'] ?? '—'),
                $a['atraso_total'] . ' d', $a['tiempo_promedio'] !== null ? rtrim(rtrim(number_format((float)$a['tiempo_promedio'], 1, '.', ''), '0'), '.') . ' d' : '—'];
        }

        // Detalle con badges y colores (sin escapar todo el HTML)
        $detalleHtml = '<table class="tabla-pdf tabla-detalle"><thead><tr>'
            . '<th>Estado</th><th>Tipo</th><th>Actividad / subactividad</th><th>Motivo / descripción</th><th>Responsable</th>'
            . '<th>Resolvió / eliminó</th><th>Fecha límite</th><th>Tiempo de resolución</th><th>Atraso vs límite</th>'
            . '<th>Fin actual</th><th>Fin original</th><th>Desfase</th></tr></thead><tbody>';
        if (!$filas) {
            $detalleHtml .= '<tr><td colspan="12" class="vacio">Sin restricciones con esos filtros.</td></tr>';
        } else {
            $i = 0;
            foreach ($filas as $f) {
                $esElim = !empty($f['es_eliminada']);
                $estKey = $esElim ? 'eliminada' : (string)($f['estado'] ?? '');
                if (!empty($f['vencida']) && $estKey === 'activa') $estKey = 'vencida';
                $estTxt = $esElim ? 'Eliminada' : Restricciones::etiquetaEstado($f);
                $act = trim((string)($f['actividad_reporte'] ?? ''));
                if (!empty($f['subactividad_reporte'])) $act = trim($act . ' · ' . $f['subactividad_reporte']);
                $resolvio = trim((string)($f['resuelta_por_ref'] ?? ''));
                if (!empty($f['eliminada_por_ref'])) $resolvio = trim($resolvio . ($resolvio !== '' ? ' · ' : '') . 'Eliminó: ' . $f['eliminada_por_ref']);
                $tiempo = (string)($f['tiempo_resolucion'] ?? '—');
                if (($f['tiempo_estado'] ?? '') === 'abierta') $tiempo .= ' · abierta';
                $atraso = (string)($f['atraso_texto'] ?? '—');
                $atrasoClase = (($f['dias_atraso'] ?? 0) > 0) ? 'rojo' : (($f['atraso_texto'] ?? '') === 'A tiempo' ? 'verde' : 'gris');
                $desfaseClase = $f['desfase_actividad_dias'] === null ? 'gris' : ($f['desfase_actividad_dias'] > 0 ? 'rojo' : ($f['desfase_actividad_dias'] < 0 ? 'verde' : 'gris'));
                $cod = trim((string)($f['codigo'] ?? ''));
                $detalleHtml .= '<tr class="' . (($i++ % 2) ? 'par' : '') . '">'
                    . '<td><span class="pill pill-' . $estKey . '">' . $e($estTxt) . '</span></td>'
                    . '<td><strong>' . $e((string)($f['tipo_nombre'] ?? '')) . '</strong></td>'
                    . '<td><strong>' . $e($act ?: '—') . '</strong>' . ($cod !== '' ? '<br><span class="mini">' . $e($cod) . '</span>' : '') . '</td>'
                    . '<td>' . $e($corto((string)($f['motivo_reporte'] ?? ''), 180)) . '</td>'
                    . '<td>' . $e(($f['responsable_reporte'] ?? '') ?: 'Sin asignar')
                    . (!empty($f['depende_de_reporte']) ? '<br><span class="mini">Depende de: ' . $e(ucfirst((string)$f['depende_de_reporte'])) . '</span>' : '') . '</td>'
                    . '<td>' . $e($resolvio ?: '—') . '</td>'
                    . '<td class="mono">' . $e(formatear_fecha($f['fecha_limite'] ?? ($f['fecha'] ?? '')) ?: '—') . '</td>'
                    . '<td class="mono"><strong>' . $e($tiempo) . '</strong></td>'
                    . '<td class="' . $atrasoClase . '"><strong>' . $e($atraso) . '</strong></td>'
                    . '<td class="mono">' . $e(formatear_fecha($f['fin_actividad_actual'] ?? '') ?: '—') . '</td>'
                    . '<td class="mono">' . $e(formatear_fecha($f['fin_actividad_original'] ?? '') ?: '—') . '</td>'
                    . '<td class="' . $desfaseClase . '"><strong>' . $e((string)($f['desfase_actividad_texto'] ?? '—')) . '</strong></td>'
                    . '</tr>';
            }
        }
        $detalleHtml .= '</tbody></table>';

        // ---- KPIs ----
        $kpiTiempo = $resumen['tiempo_promedio'] !== null ? rtrim(rtrim(number_format((float)$resumen['tiempo_promedio'], 1, '.', ''), '0'), '.') . ' días' : '—';
        $kpiTiempoSub = (int)$resumen['resueltas_con_tiempo'] . ' resuelta(s) con tiempo' . ($resumen['tiempo_max'] !== null ? ' · máx. ' . rtrim(rtrim(number_format((float)$resumen['tiempo_max'], 1, '.', ''), '0'), '.') . ' días' : '');
        $kpiAtraso = (int)$resumen['atraso_total'] . ' días';
        $kpiAtrasoSub = (int)$resumen['tarde_n'] . ' restricción(es) tarde · ' . (int)$resumen['a_tiempo_n'] . ' a tiempo';
        $kpiAct = (string)(int)$resumen['actividades_desfasadas'];
        $kpiActSub = 'De ' . (int)$resumen['actividades_con_restriccion'] . ' actividad(es) con restricción' . ($resumen['desfase_max'] !== null ? ' · máx. ' . $fmtSigno((int)$resumen['desfase_max']) : '');
        $kpiProy = $desfaseProyecto !== null ? $fmtSigno((int)$desfaseProyecto) : '—';
        $kpiProySub = $linea ? 'Fin actual ' . (formatear_fecha($finActual) ?: '—') . ' · Original ' . (formatear_fecha($finOriginal) ?: '—') : 'Sin línea base de referencia';
        $kpiProyColor = ($desfaseProyecto ?? 0) > 0 ? '#ba1a1a' : '#131b2e';

        $css = '@page{margin:24px 26px 26px 26px;}'
            . 'body{font-family:"DejaVu Sans",sans-serif;font-size:11px;color:#1f2937;line-height:1.4;margin:0;background-color:#fff;}'
            . 'h1,h2,h3{margin:0;color:#131b2e;}'
            . 'h2{font-size:17px;margin:16px 0 9px;padding-left:10px;border-left:5px solid #fd761a;}'
            . 'h3{font-size:13px;margin:0 0 6px;}'
            . 'p{margin:0 0 6px;color:#45464d;font-size:10.8px;line-height:1.42;}'
            . '.cab{background-color:#131b2e;color:#fff;padding:18px 22px 16px;margin-bottom:10px;}'
            . '.cab-tabla{width:100%;border-collapse:collapse;} .cab-tabla td{border:0;padding:0;vertical-align:top;color:#fff;}'
            . '.cab-eyebrow{font-size:9px;letter-spacing:1.3px;text-transform:uppercase;color:#fd761a;font-weight:bold;}'
            . '.cab-badge{display:inline-block;margin-left:8px;padding:2px 7px;background-color:#ba1a1a;color:#fff;font-size:7.5px;letter-spacing:.7px;font-weight:bold;}'
            . '.cab-title{font-size:25px;font-weight:bold;line-height:1.15;color:#fff;margin:4px 0 2px;}'
            . '.cab-sub{font-size:10.5px;color:#cbd5e1;}'
            . '.cab-der{text-align:right;font-size:9.5px;color:#cbd5e1;line-height:1.5;}'
            . '.cab-der strong{color:#fff;font-size:10px;}'
            . '.aviso{background-color:#fff7ed;border-left:4px solid #fd761a;padding:8px 11px;font-size:10.4px;color:#9a3412;margin-bottom:8px;}'
            . '.kpis{width:100%;border-collapse:separate;border-spacing:9px;margin:2px -9px 2px;}'
            . '.kpi-cell{width:25%;vertical-align:top;padding:0;}'
            . '.kpi-box{background-color:#fff;border:1px solid #d1d5db;border-radius:7px;padding:10px 12px 9px;min-height:76px;}'
            . '.kpi-label{font-size:8.2px;text-transform:uppercase;letter-spacing:.5px;font-weight:bold;color:#45464d;line-height:1.28;}'
            . '.kpi-value{font-size:27px;font-weight:bold;line-height:1.15;margin:3px 0 2px;color:#131b2e;}'
            . '.kpi-sub{font-size:8.6px;color:#6b7280;line-height:1.3;} .kpi-sub-naranja{color:#9d4300;font-weight:bold;}'
            . '.dist-cab{width:100%;border-collapse:collapse;margin:3px 0 3px;} .dist-cab td{border:0;padding:0;font-size:11px;font-weight:bold;color:#131b2e;} .dist-cab td.der{text-align:right;font-weight:normal;color:#45464d;font-size:10px;}'
            . '.stack{width:100%;border-collapse:collapse;height:24px;margin:2px 0 3px;border:1px solid #d1d5db;}'
            . '.stack td{height:24px;padding:0;font-size:9px;font-weight:bold;text-align:center;line-height:24px;overflow:hidden;}'
            . '.legend{width:100%;border-collapse:collapse;margin:0 0 7px;} .legend td{font-size:9.8px;color:#45464d;padding:2px 8px 2px 0;} .legend .muted{color:#6b7280;}'
            . '.legend-dot{display:inline-block;width:9px;height:9px;margin-right:4px;}'
            . '.grid2{width:100%;border-collapse:separate;border-spacing:9px;margin:2px -9px;} .grid2>tbody>tr>td{width:50%;vertical-align:top;padding:0;} .grid2 tr{page-break-inside:avoid;}'
            . '.chart{background-color:#fff;border:1px solid #d1d5db;border-radius:7px;padding:10px 12px 8px;margin-bottom:4px;page-break-inside:avoid;}'
            . '.chart h3{font-size:12.4px;margin-bottom:4px;color:#131b2e;}'
            . '.chart-nota{font-size:8.8px;color:#6b7280;margin:0 0 6px;line-height:1.32;}'
            . '.chart-empty{font-size:10px;color:#6b7280;margin:4px 0;}'
            . '.chart-tabla{width:100%;border-collapse:collapse;} .chart-tabla td{padding:2.5px 3px;vertical-align:middle;font-size:9.8px;}'
            . '.chart-lab{width:31%;color:#1f2937;font-weight:bold;line-height:1.22;}'
            . '.chart-track-cell{width:49%;padding-right:7px !important;}'
            . '.chart-track{width:100%;height:13px;background-color:#f3f3f4;border-radius:2px;}'
            . '.chart-fill{height:13px;border-radius:2px;}'
            . '.chart-val{width:20%;text-align:right;font-weight:bold;color:#131b2e;white-space:nowrap;font-size:9.4px;}'
            . '.chart-leyenda{width:100%;border-collapse:collapse;margin-bottom:3px;} .chart-leyenda td{font-size:8.8px;color:#6b7280;padding:0 0 3px;} .chart-leyenda td.der{text-align:right;}'
            . '.lg-dot{display:inline-block;width:8px;height:8px;margin-right:3px;}'
            . '.div-track{width:100%;border-collapse:collapse;height:13px;background-color:#f3f3f4;} .div-track td{padding:0;border:0;vertical-align:middle;}'
            . '.div-mitad{width:50%;height:13px;padding:0;vertical-align:middle;} .div-mitad.der{text-align:left;} .div-mitad.izq{text-align:right;}'
            . '.div-fill{display:inline-block;height:13px;vertical-align:top;font-size:1px;line-height:13px;}'
            . '.tabla-pdf{width:100%;border-collapse:collapse;margin:5px 0 10px;page-break-inside:auto;}'
            . '.tabla-pdf thead{display:table-header-group;} .tabla-pdf tr{page-break-inside:avoid;}'
            . '.tabla-pdf th{background-color:#131b2e;color:#fff;text-align:left;padding:7px 6px;font-size:10.2px;font-weight:bold;line-height:1.28;}'
            . '.tabla-pdf td{border-bottom:1px solid #e5e7eb;padding:5px 6px;vertical-align:top;font-size:10.4px;line-height:1.35;}'
            . '.tabla-pdf tr.par td{background-color:#f8fafc;}'
            . '.tabla-pdf .vacio{text-align:center;color:#6b7280;padding:12px;}'
            . '.tabla-compacta td{font-size:10px;padding:4px 6px;} .tabla-compacta th{font-size:10px;}'
            . '.tabla-detalle td{font-size:9.8px;padding:5px 5px;line-height:1.32;} .tabla-detalle th{font-size:9.5px;padding:6px 5px;}'
            . '.pill{display:inline-block;padding:2px 6px;border-radius:8px;font-size:8.6px;font-weight:bold;white-space:nowrap;}'
            . '.pill-activa{background-color:#ffedd5;color:#9a3412;} .pill-vencida{background-color:#fee2e2;color:#991b1b;}'
            . '.pill-resuelta{background-color:#dbeafe;color:#1d4ed8;} .pill-cancelada{background-color:#e2e8f0;color:#334155;} .pill-eliminada{background-color:#e2e8f0;color:#64748b;}'
            . '.mini{font-size:8.4px;color:#6b7280;}'
            . '.rojo{color:#ba1a1a;} .verde{color:#0f766e;} .gris{color:#64748b;} .mono{font-family:"DejaVu Sans Mono",monospace;font-size:9px;}'
            . '.page-break{page-break-before:always;}'
            . '.nota-metodologica{background-color:#f8fafc;border:1px solid #d1d5db;border-left:4px solid #131b2e;padding:10px 12px;font-size:9.4px;color:#45464d;line-height:1.45;margin-top:9px;}'
            . '.pie{position:fixed;bottom:-14px;left:0;right:0;border-top:1px solid #d1d5db;padding-top:4px;font-size:8px;color:#6b7280;} .pie .der{text-align:right;}';

        $lineaTxt = $linea
            ? 'Línea base de referencia: ' . $linea->nombre . ($linea->creado ? ' · capturada el ' . formatear_fecha(substr((string)$linea->creado, 0, 10)) : '')
            : 'Sin línea base registrada · los días de desfase de actividades no se pueden calcular';
        $header = '<div class="cab"><table class="cab-tabla"><tr><td style="width:70%;">'
            . '<div class="cab-eyebrow">Reporte de impacto · Restricciones de obra <span class="cab-badge">Confidencial</span></div>'
            . '<div class="cab-title">' . $e($p->nombre) . '</div>'
            . '<div class="cab-sub">' . $e($lineaTxt) . '</div>'
            . '</td><td style="width:30%;" class="cab-der">'
            . '<strong>Generado:</strong> ' . $e(date('d/m/Y H:i')) . '<br>'
            . $e(($p->codigo ? $p->codigo . ' · ' : '') . ($tab === 'reporte' ? 'Reporte de impacto' : ($tab === 'historial' ? 'Historial' : 'Lista de restricciones')))
            . ($filtrosTxt !== '' ? '<br>' . $e($filtrosTxt) : '')
            . '<br>Control de Obra · ProjectWeb'
            . '</td></tr></table></div>';
        $aviso = $linea ? '' : '<div class="aviso"><strong>Sin línea base registrada:</strong> el tiempo de resolución, atraso y responsables sí se calculan; para demostrar el desfase de fechas contra el programa original captura una línea base en <strong>Líneas base</strong>.</div>';

        $kpiHtml = '<table class="kpis"><tr>'
            . '<td class="kpi-cell"><div class="kpi-box"><div class="kpi-label">Tiempo promedio de resolución (días)</div><div class="kpi-value">' . $e($kpiTiempo) . '</div><div class="kpi-sub kpi-sub-naranja">' . $e($kpiTiempoSub) . '</div></div></td>'
            . '<td class="kpi-cell"><div class="kpi-box"><div class="kpi-label">Atraso acumulado (días)</div><div class="kpi-value">' . $e($kpiAtraso) . '</div><div class="kpi-sub">' . $e($kpiAtrasoSub) . '</div></div></td>'
            . '<td class="kpi-cell"><div class="kpi-box"><div class="kpi-label">Actividades con desfase</div><div class="kpi-value">' . $e($kpiAct) . '</div><div class="kpi-sub">' . $e($kpiActSub) . '</div></div></td>'
            . '<td class="kpi-cell"><div class="kpi-box"><div class="kpi-label">Desfase general del programa</div><div class="kpi-value" style="color:' . $kpiProyColor . ';">' . $e($kpiProy) . '</div><div class="kpi-sub">' . $e($kpiProySub) . '</div></div></td>'
            . '</tr></table>';

        $distHtml = '<div class="dist-cab"><table width="100%"><tr><td>Distribución de restricciones</td><td class="der">Total registradas: ' . (int)$resumen['total'] . '</td></tr></table></div>'
            . $stackHtml . $legendHtml;

        $html = '<!doctype html><html lang="es"><head><meta charset="utf-8"><style>' . $css . '</style></head><body>'
            . $header
            . $aviso
            . $kpiHtml
            . $distHtml
            . '<table class="grid2"><tr><td>' . $grafico($respTitulo, $respItems) . '</td><td>' . $grafico($tipoTitulo, $tipoItems) . '</td></tr>'
            . '<tr><td colspan="2">' . $actChart . '</td></tr></table>'
            . '<div class="page-break"></div>'
            . '<h2>Indicadores por responsable y tipo</h2>'
            . '<table class="grid2"><tr><td>' . $tablaPdf(['Responsable', 'N.º', 'Resueltas', 'Tiempo prom.', 'Tarde', 'Atraso'], $respRows, 'tabla-compacta') . '</td>'
            . '<td>' . $tablaPdf(['Tipo', 'N.º', 'Resueltas', 'Tiempo prom.', 'Tarde', 'Atraso'], $tipoRows, 'tabla-compacta') . '</td></tr></table>'
            . '<div class="page-break"></div>'
            . '<h2>Impacto en la terminación de actividades</h2>'
            . '<p>El <strong>desfase</strong> compara el fin actual de la actividad o subactividad contra la fecha original de la línea base de referencia. Un valor positivo indica que terminó más tarde de lo originalmente programado.</p>'
            . $tablaPdf(['Actividad / subactividad', 'Restric.', 'Activas', 'Resueltas', 'Eliminadas', 'Fin actual', 'Fin original', 'Desfase', 'Atraso acum.', 'Tiempo prom.'], $actRows, 'tabla-compacta')
            . '<div class="page-break"></div>'
            . '<h2>Detalle de restricciones</h2>'
            . $detalleHtml
            . '<div class="nota-metodologica"><strong>Cómo leer este reporte:</strong> el tiempo de resolución se mide desde el registro de la restricción hasta su resolución (si sigue activa, hasta la fecha de emisión del reporte). El atraso compara la fecha de cierre contra la fecha límite de la restricción. El desfase de cada actividad compara su fecha de término actual contra la fecha original de la línea base seleccionada. Los periodos se expresan en días calendario.</div>'
            . '<div class="pie"><table width="100%"><tr><td>CONFIDENCIAL · Documento ejecutivo de control de obra</td><td class="der">Reporte de restricciones · Formato Tabloide 11×17 · ProjectWeb</td></tr></table></div>'
            . '</body></html>';
        $pdf = \Classes\Pdf::generar($html, 'tabloid', 'landscape');
        $base = 'restricciones-' . ($tab === 'historial' ? 'historial' : ($tab === 'reporte' ? 'reporte' : 'lista'));
        $nombre = generar_nombre_archivo($base, 'pdf', $p);
        header_remove('Content-Type');
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
}
