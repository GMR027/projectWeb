<?php

namespace Classes\Exportadores;

use Classes\Vplan;
use Model\VplanLamina;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Las tablas de una o varias láminas en Excel u ODS, una por hoja. Se leen de la misma hoja que se ve en pantalla, así que
 * llevan las mismas columnas, filtros y renglones; fechas, números y porcentajes quedan como valores.
 */
class VplanTablasExporter extends BaseExporter
{
    /** @var VplanLamina[] */
    private array $laminas = [];
    private string $formato = 'xlsx';

    public function setLaminas(array $laminas, string $formato): self
    {
        $this->laminas = $laminas;
        $this->formato = $formato === 'ods' ? 'ods' : 'xlsx';
        return $this;
    }

    /** @return array<int, array{titulo:string, encabezados:int, filas:array}> filas: celdas [columna => ['texto', 'cols', 'filas']] */
    public static function tablasDe(string $html): array
    {
        $doc = new \DOMDocument();
        if (!@$doc->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET)) return [];
        $xp = new \DOMXPath($doc);
        $out = [];
        foreach ($xp->query('//div[contains(concat(" ", @class, " "), " vp-b-tareas ") or contains(concat(" ", @class, " "), " vp-b-tabla ")]//table[not(ancestor::table)]') as $tabla) {
            $filas = $ocupadas = [];
            $enc = 0;
            $r = 0;
            foreach ($xp->query('./thead/tr | ./tbody/tr | ./tr', $tabla) as $tr) {
                if ($tr->parentNode->nodeName === 'thead') $enc = $r + 1;
                $c = 0;
                $filas[$r] = [];
                foreach ($xp->query('./th | ./td', $tr) as $celda) {
                    if (str_contains(' ' . $celda->getAttribute('class') . ' ', ' no-print ')) continue;
                    while (isset($ocupadas[$r][$c])) $c++;
                    $cols = max(1, (int)$celda->getAttribute('colspan'));
                    $alto = max(1, (int)$celda->getAttribute('rowspan'));
                    for ($i = 0; $i < $alto; $i++) for ($j = 0; $j < $cols; $j++) $ocupadas[$r + $i][$c + $j] = true;
                    $filas[$r][$c] = ['texto' => self::textoDe($celda), 'cols' => $cols, 'filas' => $alto];
                    $c += $cols;
                }
                $r++;
            }
            if (!$filas) continue;
            $out[] = ['titulo' => trim((string)(reset($filas[0])['texto'] ?? '')), 'encabezados' => $enc, 'filas' => $filas];
        }
        return $out;
    }

    /** Texto visible de la celda: los saltos se conservan y varios rombos quedan separados por comas */
    private static function textoDe(\DOMNode $n): string
    {
        $t = '';
        foreach ($n->childNodes as $h) {
            if ($h instanceof \DOMText) { $t .= preg_replace('/\s+/u', ' ', $h->data); continue; }
            if (!$h instanceof \DOMElement || $h->nodeName === 'svg') continue;
            $x = self::textoDe($h);
            if ($h->nodeName === 'br' || in_array($h->nodeName, ['div', 'p', 'li'], true)) $t .= $h->nodeName === 'br' ? "\n" : ($t !== '' ? "\n" : '') . $x;
            elseif (str_contains($h->getAttribute('class'), 'vp-rombo')) $t = trim($t) === '' ? $x : rtrim($t) . ', ' . $x;
            else $t .= $x;
        }
        return trim($t);
    }

    /** Fecha, número o porcentaje como valor; lo demás, como texto (un código «007» o «1.2.3» no se toca) */
    public static function valor(string $t): array
    {
        if (preg_match('#^(\d\d)/(\d\d)/(\d{4}|\d\d)$#', $t, $m)) {
            $a = strlen($m[3]) === 2 ? 2000 + (int)$m[3] : (int)$m[3];
            if (checkdate((int)$m[2], (int)$m[1], $a)) return [ExcelDate::PHPToExcel(new \DateTime("$a-$m[2]-$m[1]")), 'dd/mm/yyyy'];
        }
        if (preg_match('/^(\d{1,3}(?:\.\d+)?) ?%$/', $t, $m)) return [(float)$m[1] / 100, str_contains($m[1], '.') ? '0.0%' : '0%'];
        if (preg_match('/^-?(?:0|[1-9]\d{0,11})(?:\.\d{1,6})?$/', $t)) return [(float)$t, null];
        return [null, null];
    }

    public function generar(string $nombreBase): string
    {
        $libro = new Spreadsheet();
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        $libro->removeSheetByIndex(0);
        $usados = [];
        foreach ($this->laminas as $l) {
            foreach (self::tablasDe(Vplan::hojaSoloLectura($l, $this->proyecto)) as $t) {
                $base = trim(preg_replace('/[\\\\\/?*\[\]:\']+/u', ' ', $t['titulo'])) ?: 'Tabla';
                for ($i = 1; ; $i++) {   // 31 caracteres y sin repetir: límites de Excel
                    $fin = $i > 1 ? " ($i)" : '';
                    $nombre = trim(mb_substr($base, 0, 31 - strlen($fin))) . $fin;
                    if (!isset($usados[mb_strtolower($nombre)])) break;
                }
                $usados[mb_strtolower($nombre)] = true;
                $h = new Worksheet($libro, $nombre);
                $libro->addSheet($h);
                $this->pintar($h, $t, (string)$l->titulo);
            }
        }
        if (!$usados) throw new \Exception(count($this->laminas) === 1 ? 'Esta lámina no tiene tablas para exportar' : 'Las láminas elegidas no tienen tablas para exportar');
        $libro->setActiveSheetIndex(0);
        \Classes\Marca::aplicarHoja($libro, $this->proyecto, 'vplan');
        $ruta = $this->carpetaSalida . '/' . $this->nombreFinal($nombreBase, $this->formato);
        IOFactory::createWriter($libro, $this->formato === 'xlsx' ? 'Xlsx' : 'Ods')->save($ruta);
        return $ruta;
    }

    private function pintar(Worksheet $h, array $t, string $lamina): void
    {
        $h->setShowGridlines(false);
        $h->setCellValueExplicit('A1', "Lámina: $lamina · " . $this->proyecto->nombre . ' · ' . date('d/m/Y H:i'), DataType::TYPE_STRING);
        $h->getStyle('A1')->getFont()->setItalic(true)->getColor()->setRGB('64748B');
        $ini = 3;
        $anchos = [];
        $maxCol = 1;
        foreach ($t['filas'] as $r => $fila) {
            foreach ($fila as $c => $celda) {
                $col = Coordinate::stringFromColumnIndex($c + 1);
                $ref = $col . ($ini + $r);
                [$v, $fmt] = $r < $t['encabezados'] ? [null, null] : self::valor($celda['texto']);
                if ($v !== null) $h->setCellValue($ref, $v); else $h->setCellValueExplicit($ref, $celda['texto'], DataType::TYPE_STRING);
                if ($fmt) $h->getStyle($ref)->getNumberFormat()->setFormatCode($fmt);
                if ($celda['cols'] > 1 || $celda['filas'] > 1) $h->mergeCells($ref . ':' . Coordinate::stringFromColumnIndex($c + $celda['cols']) . ($ini + $r + $celda['filas'] - 1));
                if ($celda['cols'] === 1) $anchos[$col] = max($anchos[$col] ?? 9, min(48, max(array_map('mb_strlen', explode("\n", $celda['texto'] ?: ' '))) + 3));
                $maxCol = max($maxCol, $c + $celda['cols']);
            }
        }
        $ult = Coordinate::stringFromColumnIndex($maxCol);
        $fin = $ini + count($t['filas']) - 1;
        if ($t['encabezados']) {
            $e = $h->getStyle("A$ini:$ult" . ($ini + $t['encabezados'] - 1));
            $e->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('17365D');
            $e->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $e->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $h->freezePane('A' . ($ini + $t['encabezados']));
        }
        $h->getStyle("A$ini:$ult$fin")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle("A$ini:$ult$fin")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        foreach ($anchos as $c => $w) $h->getColumnDimension($c)->setWidth($w);
        $h->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToPage(true)->setFitToWidth(1)->setFitToHeight(0);
    }
}
