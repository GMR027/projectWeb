<?php

namespace Classes\Exportadores;

use Controllers\LookaheadController;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** 4WLA en hoja de cálculo editable (.xlsx / .ods), tabloide horizontal */
class LookaheadSheetExporter extends BaseExporter
{
    private \DateTime $lunes;
    private ?string $fechaRef = null;
    private string $formato = 'xlsx';

    /** Color de estado del proyecto para texto sobre la hoja, en el formato que espera PhpSpreadsheet (sin #, mayúsculas) */
    private function colorEstado(string $clave): string
    {
        $color = \Classes\ColoresEstado::colorAvance($clave, $this->proyecto);
        return strtoupper(ltrim(\Classes\Color::ink($color, '#ffffff'), '#'));
    }

    public function setFechaReferencia(string $fechaYmd): self
    {
        $this->fechaRef = $fechaYmd;
        $this->lunes = LookaheadController::lunesDe($fechaYmd);
        return $this;
    }

    public function setFormato(string $formato): self
    {
        $this->formato = $formato === 'ods' ? 'ods' : 'xlsx';
        return $this;
    }

    public function generar(string $nombreBase): string
    {
        $p = $this->proyecto;
        $lunes = $this->lunes ?? LookaheadController::lunesDe('');
        $d = LookaheadController::datos($p, $lunes, $this->incluirSubactividades, $this->fechaRef);
        $semanas = $d['semanas'];
        $tipos = $d['tipos'];

        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $cfg = $d['config'];
        $hoja->setTitle(mb_substr(preg_replace('/[\\\\\/?*:\[\]]/', ' ', $cfg->nombreHerramienta()), 0, 31));

        // Diseño del Lookahead: bloques en orden alrededor de la rejilla fija
        $partes = \Classes\ListaDiseno::lookaheadPartes((int)$p->id);
        $cpValores = [];
        foreach ($partes['cols'] as $c) {
            if (!empty($c['campo'])) { $cpValores = \Classes\CamposPersonalizados::valores((int)$p->id, 'actividad'); break; }
        }
        $bloques = [];
        foreach ($partes['bloques'] as $b) {
            if ($b['tipo'] === 'limitaciones' && empty($tipos)) continue;
            $bloques[] = $b;
        }
        $compCol = $partes['comp'] ?? null;
        $ptaCol = $partes['pta'] ?? null;
        $verComp = $compCol !== null;
        $verPta = $ptaCol !== null;
        $compLabel = $verComp ? $compCol['n'] : '';
        $ptaLabel = $verPta ? (!empty($ptaCol['propio']) ? $ptaCol['n'] : $cfg->pta()) : '';
        $L = fn(int $c) => Coordinate::stringFromColumnIndex($c);

        // Mapa de columnas según el diseño
        $col = 1;
        $mapCol = [];
        $mapTipoIni = []; $mapTipoFin = []; $mapTipo = [];
        $mapGridIni = []; $mapGridFin = [];
        $colDia = [];
        $mapComp = null; $mapPta = null;
        $anchoCols = [];
        foreach ($bloques as $bi => $b) {
            if ($b['tipo'] === 'columna') {
                $k = $b['col']['k'];
                $mapCol[$k] = $col;
                $anchoCols[$col] = $k === 'id' ? 8 : ($k === 'actividad' ? 62 : 22);
                $col++;
            } elseif ($b['tipo'] === 'limitaciones') {
                $mapTipoIni[$bi] = $col;
                foreach ($tipos as $t) {
                    $mapTipo[$t->id] = $col;
                    $anchoCols[$col] = 4;
                    $col++;
                }
                $mapTipoFin[$bi] = $col - 1;
            } else {
                $mapGridIni[$bi] = $col;
                foreach ($semanas as $i => $sem) {
                    foreach ($sem['dias'] as $dia) {
                        $colDia[$dia['fecha']] = $col;
                        $anchoCols[$col] = 3.6;
                        $col++;
                    }
                    if ($i === 0) {
                        if ($verComp) { $mapComp = $col; $anchoCols[$col] = 7; $col++; }
                        if ($verPta) { $mapPta = $col; $anchoCols[$col] = 5; $col++; }
                    }
                }
                $mapGridFin[$bi] = $col - 1;
            }
        }
        $ultima = $col - 1;

        $azulOscuro = '0A2A6B';
        $azul = '0B6FC0';
        $gris = 'D9D9D9';
        $relleno = fn(string $rango, string $color) => $hoja->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);

        // ---- Encabezado superior ----
        $hoja->mergeCells('A1:' . $L($ultima) . '1');
        $hoja->setCellValue('A1', $p->nombre . "   Inicio: " . date('d/m/Y', strtotime($p->fecha_inicio))
            . '   Fin: ' . date('d/m/Y', strtotime($p->fecha_fin))
            . "\nGenerado: " . date('d/m/Y H:i') . etiqueta_corte_exportacion(' · '));
        $hoja->getStyle('A1')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(10);
        $relleno('A1:' . $L($ultima) . '1', $gris);
        foreach ([[$p->logoEmpresa(), 'A1', 4], [$p->contratista_logo, 'B1', 260]] as [$logo, $celda, $offX]) {
            $ruta = $logo ? __DIR__ . '/../../public/build/img/logos/' . basename($logo) : null;
            if ($ruta && is_file($ruta)) {
                if (strtolower(pathinfo($ruta, PATHINFO_EXTENSION)) === 'webp' && function_exists('imagecreatefromwebp')) {
                    $tmp = tempnam(sys_get_temp_dir(), 'logo') . '.png';
                    imagepng(imagecreatefromwebp($ruta), $tmp);
                    $ruta = $tmp;
                }
                $dr = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
                $dr->setPath($ruta)->setCoordinates($celda)->setHeight(30)->setOffsetX($offX)->setOffsetY(4)->setWorksheet($hoja);
            }
        }

        // ---- Cabecera de la tabla: filas 2-5 ----
        foreach ($bloques as $bi => $b) {
            if ($b['tipo'] === 'columna') {
                $cl = $L($mapCol[$b['col']['k']]);
                $hoja->mergeCells($cl . '2:' . $cl . '5');
                $hoja->setCellValue($cl . '2', $b['col']['n']);
                $hoja->getStyle($cl . '2')->getFont()->setBold(true);
                $hoja->getStyle($cl . '2')->getAlignment()->setHorizontal('center')->setVertical('center')->setWrapText(true);
                $hexTit = !empty($b['col']['campo']) ? \Classes\CamposPersonalizados::colorTitulo($b['col']['campo']) : '';
                $relleno($cl . '2:' . $cl . '5', $hexTit !== '' ? ltrim($hexTit, '#') : $gris);
                if ($hexTit !== '') $hoja->getStyle($cl . '2')->getFont()->getColor()->setRGB(ltrim(\Classes\Color::tinta($hexTit), '#'));
            } elseif ($b['tipo'] === 'limitaciones') {
                $ini = $mapTipoIni[$bi]; $fin = $mapTipoFin[$bi];
                $hoja->mergeCells($L($ini) . '2:' . $L($fin) . '3');
                $hoja->setCellValue($L($ini) . '2', $b['col']['n']);
                $relleno($L($ini) . '2:' . $L($fin) . '3', $azulOscuro);
                $hoja->getStyle($L($ini) . '2')->getFont()->setBold(true)->setSize(12)->getColor()->setRGB('FFFFFF');
                $hoja->getStyle($L($ini) . '2')->getAlignment()->setHorizontal('center')->setVertical('center');
                foreach ($tipos as $t) {
                    $cl = $L($mapTipo[$t->id]);
                    $hoja->mergeCells($cl . '4:' . $cl . '5');
                    $hoja->setCellValue($cl . '4', $t->nombre);
                    $hoja->getStyle($cl . '4')->getAlignment()->setTextRotation(90)->setHorizontal('center')->setVertical('center');
                    $relleno($cl . '4:' . $cl . '5', $azul);
                    $hoja->getStyle($cl . '4')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                }
            } else {
                $ini = $mapGridIni[$bi]; $fin = $mapGridFin[$bi];
                $hoja->mergeCells($L($ini) . '2:' . $L($fin) . '2');
                $hoja->setCellValue($L($ini) . '2', $cfg->tituloBanner($p));
                $relleno($L($ini) . '2:' . $L($fin) . '2', $azulOscuro);
                $hoja->getStyle($L($ini) . '2')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('FFFFFF');
                $hoja->getStyle($L($ini) . '2')->getAlignment()->setHorizontal('center')->setVertical('center');
                foreach ($semanas as $i => $sem) {
                    $cIni = $colDia[$sem['dias'][0]['fecha']];
                    $cFin = $colDia[$sem['dias'][6]['fecha']];
                    $hoja->mergeCells($L($cIni) . '3:' . $L($cFin) . '3');
                    $hoja->setCellValue($L($cIni) . '3', $sem['etiqueta'] . ' · S' . $sem['iso']);
                    $relleno($L($cIni) . '3:' . $L($cFin) . '3', $i === 0 ? '0A8FB0' : $azul);
                    $hoja->getStyle($L($cIni) . '3')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                    $hoja->getStyle($L($cIni) . '3')->getAlignment()->setHorizontal('center')->setVertical('center');
                    $hoja->mergeCells($L($cIni) . '4:' . $L($cFin) . '4');
                    $hoja->setCellValue($L($cIni) . '4', $sem['mes']);
                    $hoja->getStyle($L($cIni) . '4')->getAlignment()->setHorizontal('center')->setVertical('center');
                    foreach ($sem['dias'] as $dia) {
                        $cd = $L($colDia[$dia['fecha']]);
                        $hoja->setCellValue($cd . '5', $dia['numero'] . "\n" . $dia['letra']);
                        $relleno($cd . '5', $dia['habil'] ? $gris : 'BFBFBF');
                        $hoja->getStyle($cd . '5')->getAlignment()->setHorizontal('center')->setVertical('center')->setWrapText(true);
                    }
                    if ($i === 0) {
                        foreach ([[$mapComp, $compLabel], [$mapPta, $ptaLabel]] as [$cc, $txt]) {
                            if ($cc === null) continue;
                            $cl = $L($cc);
                            $hoja->mergeCells($cl . '3:' . $cl . '5');
                            $hoja->setCellValue($cl . '3', $txt);
                            $relleno($cl . '3:' . $cl . '5', $gris);
                            $hoja->getStyle($cl . '3')->getFont()->setBold(true)->getColor()->setRGB('000000');
                            $hoja->getStyle($cl . '3')->getAlignment()->setHorizontal('center')->setVertical('center');
                        }
                    }
                }
            }
        }
        $hoja->getStyle('A2:' . $L($ultima) . '5')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        // ---- Filas de datos ----
        $r = 6;
        foreach ($d['filas'] as $bloque) {
            $partida = $bloque['partida'];
            foreach ($bloques as $b) {
                if ($b['tipo'] !== 'columna') continue;
                $k = $b['col']['k'];
                $cl = $L($mapCol[$k]) . $r;
                if ($k === 'id') {
                    $hoja->setCellValueExplicit($cl, (string)$partida->codigo, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $hoja->getStyle($cl)->getFont()->setBold(true);
                } elseif ($k === 'actividad') {
                    $hoja->setCellValue($cl, mb_strtoupper($partida->nombre));
                    $hoja->getStyle($cl)->getFont()->setBold(true);
                }
            }
            $relleno('A' . $r . ':' . $L($ultima) . $r, 'CFCFCF');
            $r++;
            foreach ($bloque['actividades'] as $f) {
                $act = $f['actividad'];
                $esSub = ($f['tipo'] ?? '') === 'subactividad';
                foreach ($bloques as $b) {
                    if ($b['tipo'] === 'columna') {
                        $k = $b['col']['k'];
                        $celda = $L($mapCol[$k]) . $r;
                        if ($k === 'id') {
                            $hoja->setCellValueExplicit($celda, (string)$act->codigo, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                            if ($esSub) $hoja->getStyle($celda)->getFont()->getColor()->setRGB('475569');
                        } elseif ($k === 'actividad') {
                            $hoja->setCellValue($celda, ($esSub && $this->marcarSubactividades ? '↳ ' : '') . $act->nombre);
                            if ($esSub) $hoja->getStyle($celda)->getFont()->getColor()->setRGB('475569');
                            if ($f['atrasada']) $hoja->getStyle($celda)->getFont()->getColor()->setRGB($this->colorEstado('atrasada'));
                        } else {
                            $txt = '';
                            if (!$esSub && !empty($b['col']['campo'])) {
                                $txt = \Classes\CamposPersonalizados::texto($b['col']['campo'], $cpValores[(int)$act->id][$b['col']['campo']['id']] ?? null);
                            }
                            if ($txt !== '') $hoja->setCellValue($celda, $txt);
                            if ($esSub) $hoja->getStyle($celda)->getFont()->getColor()->setRGB('475569');
                        }
                    } elseif ($b['tipo'] === 'limitaciones') {
                        foreach ($tipos as $t) {
                            if (isset($f['tipos'][$t->id])) {
                                $celda = $L($mapTipo[$t->id]) . $r;
                                $hoja->setCellValue($celda, '●');
                                $hoja->getStyle($celda)->getFont()->getColor()->setRGB(ltrim($t->color, '#'));
                            }
                        }
                    } else {
                        $colorX = $this->colorEstado($f['con_restriccion'] ? 'restriccion' : (string)$act->status);
                        foreach ($semanas as $sem) {
                            foreach ($sem['dias'] as $dia) {
                                $celda = $L($colDia[$dia['fecha']]) . $r;
                                if (!$dia['habil']) $relleno($celda, 'D9D9D9');
                                if ($f['celdas'][$dia['fecha']] ?? false) {
                                    $hoja->setCellValue($celda, 'X');
                                    $hoja->getStyle($celda)->getFont()->setBold(true)->getColor()->setRGB($colorX);
                                }
                            }
                        }
                        $prog = (int)$act->progreso;
                        if ($mapComp !== null) {
                            $cc = $L($mapComp) . $r;
                            $hoja->setCellValue($cc, $prog / 100);
                            $hoja->getStyle($cc)->getNumberFormat()->setFormatCode('0%');
                            if ($prog >= 100) $relleno($cc, '22C55E');
                            elseif ($prog > 0) $relleno($cc, 'FACC15');
                        }
                        if ($mapPta !== null) {
                            $cp = $L($mapPta) . $r;
                            $hoja->setCellValue($cp, $f['pta_ok'] ? 'OK' : '!');
                            $hoja->getStyle($cp)->getFont()->setBold(true)->getColor()->setRGB($f['pta_ok'] ? '16A34A' : 'DC2626');
                        }
                    }
                }
                $r++;
            }
        }
        $fin = max(6, $r - 1);

        // ---- Formato general ----
        $hoja->getStyle('A6:' . $L($ultima) . $fin)->getFont()->setSize(9);
        $hoja->getStyle('A6:' . $L($ultima) . $fin)->getAlignment()->setHorizontal('center')->setVertical('center');
        foreach ($mapCol as $k => $c) {
            $rango = $L($c) . '6:' . $L($c) . $fin;
            if ($k === 'actividad' || str_starts_with($k, 'cp_')) {
                $hoja->getStyle($rango)->getAlignment()->setHorizontal('left')->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
            }
        }
        $hoja->getStyle('A1:' . $L($ultima) . $fin)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach ($anchoCols as $c => $w) $hoja->getColumnDimension($L($c))->setWidth($w);
        $hoja->getRowDimension(1)->setRowHeight(28);
        for ($i = 2; $i <= 5; $i++) $hoja->getRowDimension($i)->setRowHeight(22);
        // Congela las filas de cabecera y las columnas que queden antes de la rejilla
        $antes = 0;
        foreach ($bloques as $b) {
            if ($b['tipo'] === 'rejilla') break;
            $antes += $b['tipo'] === 'columna' ? 1 : count($tipos);
        }
        $hoja->freezePane($antes > 0 ? $L($antes + 1) . '6' : 'A6');

        // ---- Impresión: tabloide horizontal, 1 página de ancho ----
        $ps = $hoja->getPageSetup();
        $ps->setPaperSize(PageSetup::PAPERSIZE_TABLOID)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $ps->setFitToWidth(1)->setFitToHeight(0);
        $hoja->getSheetView()->setZoomScale(90);
        $ps->setRowsToRepeatAtTopByStartAndEnd(1, 5);
        $ps->setPrintArea('A1:' . $L($ultima) . $fin);

        $ruta = $this->carpetaSalida . '/' . $this->nombreFinal($nombreBase, $this->formato);
        \Classes\Marca::aplicarHoja($libro, $this->proyecto, 'lookahead');
        IOFactory::createWriter($libro, $this->formato === 'ods' ? 'Ods' : 'Xlsx')->save($ruta);
        return $ruta;
    }
}
