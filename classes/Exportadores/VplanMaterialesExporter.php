<?php

namespace Classes\Exportadores;

use Classes\MaterialesMedidas;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/** Consolidado de lo ubicado en los planos de un Vplan (.xlsx / .ods), con las medidas como números en m y m² */
class VplanMaterialesExporter extends BaseExporter
{
    private array $datos = ['filas' => [], 'sinEscala' => []];
    private string $vplan = '';
    private string $formato = 'xlsx';

    public function setDatos(array $datos, string $vplan, string $formato): self
    {
        $this->datos = $datos;
        $this->vplan = $vplan;
        $this->formato = $formato === 'ods' ? 'ods' : 'xlsx';
        return $this;
    }

    public function generar(string $nombreBase): string
    {
        $libro = new Spreadsheet();
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        $h = $libro->getActiveSheet()->setTitle('Materiales en planos')->setShowGridlines(false);
        $texto = fn(string $c, string $v) => $h->setCellValueExplicit($c, $v, DataType::TYPE_STRING);
        foreach (['A1' => 'Materiales en los planos · ' . $this->vplan, 'A2' => (string)$this->proyecto->nombre,
            'A3' => count($this->datos['filas']) . ' renglones · Generado el ' . date('d/m/Y H:i')
                . ($this->datos['sinEscala'] ? ' · Sin escala (sus marcas no se miden): ' . implode(', ', $this->datos['sinEscala']) : '')] as $c => $v) {
            $h->mergeCells($c . ':H' . substr($c, 1));
            $texto($c, $v);
        }
        $h->getStyle('A1')->getFont()->setBold(true)->setSize(15);
        $h->getStyle('A3')->getAlignment()->setWrapText(true);
        foreach (['Partida', 'Actividad', 'Láminas', 'Marcas', 'Longitud (m)', 'Área (m²)', 'Instalación', 'Estatus'] as $i => $t) $texto(chr(65 + $i) . '5', $t);
        $h->getStyle('A5:H5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('17365D');
        $h->getStyle('A5:H5')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $r = 6;
        foreach ($this->datos['filas'] as $f) {
            $texto("A$r", $f['partida']);
            $texto("B$r", $f['nombre']);
            $texto("C$r", implode(', ', $f['laminas']));
            $h->setCellValue("D$r", $f['marcas']);
            if ($f['largo'] > 0) $h->setCellValue("E$r", round($f['largo'] / 1000, 2));
            if ($f['area'] > 0) $h->setCellValue("F$r", round($f['area'] / 1e6, 2));
            if ($f['fecha']) {
                $h->setCellValue("G$r", ExcelDate::PHPToExcel(new \DateTime($f['fecha'])));
                $h->getStyle("G$r")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            }
            $texto("H$r", MaterialesMedidas::estatus($f['status']));
            $r++;
        }
        $fin = max(6, $r - 1);
        $h->getStyle("E6:F$fin")->getNumberFormat()->setFormatCode('#,##0.00');
        $h->getStyle("A5:H$fin")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle("A6:H$fin")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        foreach (['A' => 24, 'B' => 46, 'C' => 34, 'D' => 9, 'E' => 13, 'F' => 12, 'G' => 13, 'H' => 14] as $c => $w) $h->getColumnDimension($c)->setWidth($w);
        $h->freezePane('A6');
        $h->setAutoFilter("A5:H$fin");
        $h->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0)->setFitToPage(true);
        $h->getPageSetup()->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(5, 5);
        $ruta = $this->carpetaSalida . '/' . $this->nombreFinal($nombreBase, $this->formato);
        \Classes\Marca::aplicarHoja($libro, $this->proyecto, 'materiales');
        IOFactory::createWriter($libro, $this->formato === 'xlsx' ? 'Xlsx' : 'Ods')->save($ruta);
        return $ruta;
    }
}
