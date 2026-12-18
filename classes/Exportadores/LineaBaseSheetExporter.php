<?php

namespace Classes\Exportadores;

use Classes\LineasBase;
use Model\LineaBase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Comparación de líneas base en .xlsx / .ods, segmentada por hojas:
 * Resumen, Contrato, Ruta crítica, Actividades y Materiales.
 */
class LineaBaseSheetExporter extends BaseExporter
{
    private ?LineaBase $izq = null;
    private ?LineaBase $der = null;
    private bool $soloCambios = true;
    private string $formato = 'xlsx';

    public function setLineas(LineaBase $izq, ?LineaBase $der = null): self
    {
        $this->izq = $izq;
        $this->der = $der;
        return $this;
    }

    public function setSoloCambios(bool $solo): self
    {
        $this->soloCambios = $solo;
        return $this;
    }

    public function setFormato(string $formato): self
    {
        $this->formato = $formato === 'ods' ? 'ods' : 'xlsx';
        return $this;
    }

    public function generar(string $nombreBase): string
    {
        if (!$this->izq) throw new \Exception('Falta la línea base de origen para exportar.');
        @ini_set('memory_limit', '512M');
        $datos = LineasBase::comparacion($this->proyecto, $this->izq, $this->der);
        $cmp = $datos['cmp'];
        $materiales = $datos['materiales'];
        $r = $cmp['resumen'];
        $linea = $this->izq;
        $contra = $this->der;
        $esHoy = $contra === null;
        $nombreDer = $contra ? (string)$contra->nombre : 'Programa actual (hoy)';
        $filas = $this->soloCambios
            ? array_values(array_filter($cmp['filas'], fn($f) => $f['estado'] !== 'igual'))
            : $cmp['filas'];
        $fmt = fn($f) => $f ? date('d/m/Y', strtotime((string)$f)) : '';
        $L = fn(int $c) => Coordinate::stringFromColumnIndex($c);
        $etqEstado = ['igual' => 'Sin cambios', 'movida' => 'Movida', 'nueva' => $esHoy ? 'Nueva' : 'Nueva en B', 'eliminada' => $esHoy ? 'Eliminada' : 'Solo en A'];
        $causas = ['oc' => 'Orden de cambio', 'material' => 'Material en riesgo', 'sin_justificar' => 'Sin justificar'];
        $generado = date('d/m/Y H:i');
        $subtitulo = 'Generado ' . $generado . etiqueta_corte_exportacion() . ($this->soloCambios ? ' · Solo actividades con cambios' : ' · Todas las actividades');

        $libro = new Spreadsheet();
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $tituloHoja = function ($hoja, string $titulo, string $sub, int $cols) use ($L): int {
            $ult = $L($cols);
            $hoja->mergeCells("A1:{$ult}1");
            $hoja->setCellValueExplicit('A1', $titulo, DataType::TYPE_STRING);
            $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('0F172A');
            $hoja->mergeCells("A2:{$ult}2");
            $hoja->setCellValueExplicit('A2', $sub, DataType::TYPE_STRING);
            $hoja->getStyle('A2')->getFont()->getColor()->setRGB('64748B');
            $hoja->getRowDimension(1)->setRowHeight(22);
            return 4;
        };
        $cabecera = function ($hoja, array $cab, int $fila) use ($L) {
            foreach ($cab as $i => $t) $hoja->setCellValueExplicit([$i + 1, $fila], $t, DataType::TYPE_STRING);
            $ult = $L(count($cab));
            $hoja->getStyle("A$fila:{$ult}$fila")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $hoja->getStyle("A$fila:{$ult}$fila")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E293B');
            return $fila + 1;
        };
        $bordes = function ($hoja, string $rango) {
            $hoja->getStyle($rango)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $hoja->getStyle($rango)->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        };
        $pagina = function ($hoja) {
            $hoja->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
            $hoja->getPageSetup()->setFitToPage(true);
        };

        // ---------- Resumen ----------
        $h = $libro->getActiveSheet();
        $h->setTitle('Resumen');
        $h->setShowGridlines(false);
        $fila = $tituloHoja($h, 'Comparación de líneas base — ' . $this->proyecto->nombre, $subtitulo, 4);

        $h->setCellValueExplicit("A$fila", 'Origen (A)', DataType::TYPE_STRING);
        $h->setCellValueExplicit("B$fila", (string)$linea->nombre, DataType::TYPE_STRING);
        $h->setCellValueExplicit("C$fila", 'Guardada', DataType::TYPE_STRING);
        $h->setCellValueExplicit("D$fila", $fmt(substr((string)$linea->creado, 0, 10)) . ' · ' . (int)$linea->total_actividades . ' actividades', DataType::TYPE_STRING);
        $fila++;
        $h->setCellValueExplicit("A$fila", 'Destino (B)', DataType::TYPE_STRING);
        $h->setCellValueExplicit("B$fila", $nombreDer, DataType::TYPE_STRING);
        $h->setCellValueExplicit("C$fila", 'Guardada', DataType::TYPE_STRING);
        $h->setCellValueExplicit("D$fila", $contra ? ($fmt(substr((string)$contra->creado, 0, 10)) . ' · ' . (int)$contra->total_actividades . ' actividades') : 'Programa actual en vivo', DataType::TYPE_STRING);
        $h->getStyle('A' . ($fila - 1) . ':A' . $fila)->getFont()->setBold(true);
        $h->getStyle('C' . ($fila - 1) . ':C' . $fila)->getFont()->setBold(true);
        $h->getStyle("A" . ($fila - 1) . ":D$fila")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $kpis = [
            ['Fecha de término', ($r['d_fin'] > 0 ? '+' : '') . (int)$r['d_fin'] . ' d', $fmt($r['fin_base']) . ' → ' . $fmt($r['fin_actual']) . ' (días hábiles)'],
            ['Nodos movidos', (int)$r['movida'], (int)$r['nueva'] . ' nueva(s) · ' . (int)$r['eliminada'] . ' eliminada(s)'],
        ];
        if ($esHoy) {
            $kpis[] = ['Justificadas', (int)$r['oc'] + (int)$r['material'], (int)$r['oc'] . ' por orden de cambio · ' . (int)$r['material'] . ' por material'];
            $kpis[] = ['Sin justificar', (int)$r['sin_justificar'], 'cambios sin orden de cambio'];
        } else {
            $kpis[] = ['Cambios en ruta crítica', count($r['criticas_entran']) + count($r['criticas_salen']), count($r['criticas_entran']) . ' entra(n) · ' . count($r['criticas_salen']) . ' sale(n)'];
            $kpis[] = ['Materiales con cambios', count($materiales), 'fechas o cantidades distintas'];
        }
        $fila += 2;
        $h->setCellValueExplicit("A$fila", 'Indicador', DataType::TYPE_STRING);
        $h->setCellValueExplicit("B$fila", 'Valor', DataType::TYPE_STRING);
        $h->setCellValueExplicit("C$fila", 'Detalle', DataType::TYPE_STRING);
        $h->mergeCells("C$fila:D$fila");
        $filaCabK = $fila;
        foreach ($kpis as $kp) {
            $fila++;
            $h->setCellValueExplicit("A$fila", $kp[0], DataType::TYPE_STRING);
            $h->setCellValueExplicit("B$fila", (string)$kp[1], DataType::TYPE_STRING);
            $h->mergeCells("C$fila:D$fila");
            $h->setCellValueExplicit("C$fila", $kp[2], DataType::TYPE_STRING);
        }
        $bordes($h, "A$filaCabK:D$fila");
        $h->getStyle("A$filaCabK:D$filaCabK")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $h->getStyle("A$filaCabK:D$filaCabK")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E293B');

        $fila += 2;
        $h->setCellValueExplicit("A$fila", 'Contenido del reporte', DataType::TYPE_STRING);
        $h->getStyle("A$fila")->getFont()->setBold(true)->setSize(12);
        $fila++;
        $h->setCellValueExplicit("A$fila", 'Hoja', DataType::TYPE_STRING);
        $h->setCellValueExplicit("B$fila", 'Contenido', DataType::TYPE_STRING);
        $h->mergeCells("B$fila:D$fila");
        $filaCabI = $fila;
        $contenido = [
            ['Resumen', 'Portada, datos de A y B, KPIs e índice de secciones'],
        ];
        if (!empty($cmp['contrato'])) $contenido[] = ['Contrato', count($cmp['contrato']) . ' fecha(s) contractual(es) frente a A y B'];
        if ($r['criticas_entran'] || $r['criticas_salen']) $contenido[] = ['Ruta crítica', count($r['criticas_entran']) . ' entra(n) · ' . count($r['criticas_salen']) . ' sale(n)'];
        $contenido[] = ['Actividades', count($filas) . ' fila(s) con fechas, desviaciones, estado y causa'];
        if ($materiales) $contenido[] = ['Materiales', count($materiales) . ' material(es) con cambios'];
        foreach ($contenido as $c) {
            $fila++;
            $h->setCellValueExplicit("A$fila", $c[0], DataType::TYPE_STRING);
            $h->mergeCells("B$fila:D$fila");
            $h->setCellValueExplicit("B$fila", $c[1], DataType::TYPE_STRING);
        }
        $bordes($h, "A$filaCabI:D$fila");
        $h->getStyle("A$filaCabI:D$filaCabI")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $h->getStyle("A$filaCabI:D$filaCabI")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E293B');
        foreach (['A' => 28, 'B' => 42, 'C' => 28, 'D' => 42] as $col => $w) $h->getColumnDimension($col)->setWidth($w);

        // ---------- Contrato ----------
        if (!empty($cmp['contrato'])) {
            $hc = $libro->createSheet();
            $hc->setTitle('Contrato');
            $hc->setShowGridlines(false);
            $fc = $tituloHoja($hc, 'Contra el contrato', 'Fechas contractuales del Ensamblador frente a A y B. Un desfase positivo indica que el programa queda después del contrato.', 9);
            $cabC = ['Fecha contractual', 'Contrato', 'Tipo', 'A · ' . $linea->nombre, 'Desfase A (d)', 'B · ' . $nombreDer, 'Desfase B (d)', 'Penalización', 'Actividad'];
            $fc = $cabecera($hc, $cabC, $fc);
            $tipos = ['inicio' => 'Inicio', 'fin' => 'Fin', 'hito' => 'Hito'];
            $filaIni = $fc;
            foreach ($cmp['contrato'] as $c) {
                $vals = [
                    (string)$c['nombre'], $fmt($c['fecha']), $tipos[$c['tipo']] ?? (string)$c['tipo'],
                    $fmt($c['base']), $c['d_base'] === null ? '' : (int)$c['d_base'],
                    $fmt($c['actual']), $c['d_actual'] === null ? '' : (int)$c['d_actual'],
                    (string)$c['penalizacion'], (string)($c['actividad'] ?? ''),
                ];
                foreach ($vals as $i => $v) {
                    if (is_int($v)) $hc->setCellValue([$i + 1, $fc], $v);
                    else $hc->setCellValueExplicit([$i + 1, $fc], $v, DataType::TYPE_STRING);
                }
                $fc++;
            }
            $bordes($hc, 'A' . ($filaIni - 1) . ':' . $L(count($cabC)) . ($fc - 1));
            foreach ([14, 26, 9, 18, 11, 26, 11, 22, 24] as $i => $w) $hc->getColumnDimension($L($i + 1))->setWidth($w);
            $hc->freezePane('A5');
            $pagina($hc);
        }

        // ---------- Ruta crítica ----------
        if ($r['criticas_entran'] || $r['criticas_salen']) {
            $hr = $libro->createSheet();
            $hr->setTitle('Ruta crítica');
            $hr->setShowGridlines(false);
            $fr = $tituloHoja($hr, 'Ruta crítica', 'Actividades que entran o salen de la ruta crítica entre A y B.', 5);
            $cabR = ['Cambio', 'Código', 'Actividad', 'Partida', 'Estado'];
            $fr = $cabecera($hr, $cabR, $fr);
            $filaIniR = $fr;
            foreach ([['Entra', $r['criticas_entran']], ['Sale', $r['criticas_salen']]] as [$cambio, $lista]) {
                foreach ($lista as $f) {
                    $vals = [$cambio, (string)$f['codigo'], (string)$f['nombre'], (string)$f['partida'], (string)($etqEstado[$f['estado']] ?? $f['estado'])];
                    foreach ($vals as $i => $v) $hr->setCellValueExplicit([$i + 1, $fr], $v, DataType::TYPE_STRING);
                    $color = $cambio === 'Entra' ? 'FEE2E2' : 'DCFCE7';
                    $hr->getStyle('A' . $fr . ':' . $L(count($cabR)) . $fr)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
                    $fr++;
                }
            }
            $bordes($hr, 'A' . ($filaIniR - 1) . ':' . $L(count($cabR)) . ($fr - 1));
            foreach ([10, 10, 40, 28, 14] as $i => $w) $hr->getColumnDimension($L($i + 1))->setWidth($w);
            $hr->freezePane('A5');
            $pagina($hr);
        }

        // ---------- Actividades ----------
        $h2 = $libro->createSheet();
        $h2->setTitle('Actividades');
        $h2->setShowGridlines(false);
        $f2 = $tituloHoja($h2, 'Detalle de actividades', ($this->soloCambios ? 'Solo actividades con cambios' : 'Todas las actividades') . ' · ' . count($filas) . ' fila(s)', 13);
        $cab2 = ['Tipo', 'Código', 'Actividad', 'Partida', 'Estado', 'Inicio A', 'Fin A', 'Inicio B', 'Fin B', 'Δ inicio (d)', 'Δ fin (d)', 'Δ duración (d)', 'Causa'];
        $f2 = $cabecera($h2, $cab2, $f2);
        $filaIni2 = $f2;
        foreach ($filas as $f) {
            $esSub = ($f['tipo'] ?? '') === 'subactividad';
            $vals = [
                $esSub ? 'Subactividad' : 'Actividad',
                $f['codigo'], $f['nombre'], $f['partida'], $etqEstado[$f['estado']] ?? $f['estado'],
                $fmt($f['base_inicio']), $fmt($f['base_fin']), $fmt($f['inicio']), $fmt($f['fin']),
                $f['estado'] === 'movida' ? (int)$f['d_inicio'] : '',
                $f['estado'] === 'movida' ? (int)$f['d_fin'] : '',
                $f['estado'] === 'movida' && (int)$f['d_dur'] !== 0 ? (int)$f['d_dur'] : '',
                $f['causa'] ? ($causas[$f['causa']] ?? $f['causa']) . ($f['detalle'] ? ' ' . $f['detalle'] : '') : '',
            ];
            foreach ($vals as $i => $v) {
                $celda = [$i + 1, $f2];
                if (is_int($v)) $h2->setCellValue($celda, $v);
                else $h2->setCellValueExplicit($celda, (string)$v, DataType::TYPE_STRING);
            }
            $color = ['movida' => 'FEF3C7', 'nueva' => 'DCFCE7', 'eliminada' => 'FEE2E2'][$f['estado']] ?? null;
            if ($color) $h2->getStyle('A' . $f2 . ':' . $L(count($cab2)) . $f2)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
            $f2++;
        }
        $bordes($h2, 'A' . ($filaIni2 - 1) . ':' . $L(count($cab2)) . max($filaIni2 - 1, $f2 - 1));
        foreach ([13, 10, 34, 26, 13, 10, 10, 10, 10, 10, 10, 11, 26] as $i => $w) $h2->getColumnDimension($L($i + 1))->setWidth($w);
        $h2->freezePane('A5');
        $h2->setAutoFilter('A' . ($filaIni2 - 1) . ':' . $L(count($cab2)) . max($filaIni2 - 1, $f2 - 1));
        $pagina($h2);

        // ---------- Materiales ----------
        if ($materiales) {
            $h3 = $libro->createSheet();
            $h3->setTitle('Materiales');
            $h3->setShowGridlines(false);
            $f3 = $tituloHoja($h3, 'Materiales', count($materiales) . ' material(es) con cambios de fecha o cantidad entre A y B.', 7);
            $cab3 = ['Material', 'Compra A', 'Compra B', 'Entrega A', 'Entrega B', 'Cantidad A', 'Cantidad B'];
            $f3 = $cabecera($h3, $cab3, $f3);
            $filaIni3 = $f3;
            foreach ($materiales as $m) {
                $vals = [$m['nombre'], $fmt($m['base_compra']), $fmt($m['compra']), $fmt($m['base_entrega']), $fmt($m['entrega']),
                    $m['base_cantidad'] !== null ? (float)$m['base_cantidad'] : '',
                    $m['cantidad'] !== null ? (float)$m['cantidad'] : ''];
                foreach ($vals as $i => $v) {
                    $celda = [$i + 1, $f3];
                    if (is_float($v)) $h3->setCellValue($celda, $v);
                    else $h3->setCellValueExplicit($celda, (string)$v, DataType::TYPE_STRING);
                }
                $f3++;
            }
            $bordes($h3, 'A' . ($filaIni3 - 1) . ':' . $L(count($cab3)) . ($f3 - 1));
            foreach ([40, 12, 12, 12, 12, 12, 12] as $i => $w) $h3->getColumnDimension($L($i + 1))->setWidth($w);
            $h3->freezePane('A5');
            $pagina($h3);
        }

        $libro->setActiveSheetIndex(0);
        $ruta = $this->carpetaSalida . '/' . $this->nombreFinal($nombreBase, $this->formato);
        \Classes\Marca::aplicarHoja($libro, $this->proyecto, 'cambios');
        IOFactory::createWriter($libro, $this->formato === 'ods' ? 'Ods' : 'Xlsx')->save($ruta);
        return $ruta;
    }
}
