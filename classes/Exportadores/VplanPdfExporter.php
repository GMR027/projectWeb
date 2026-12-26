<?php

namespace Classes\Exportadores;

use Model\VplanLamina;
use Classes\Imagenes;
use Classes\Vplan;
use Dompdf\Dompdf;
use Classes\Pdf;
use Classes\ShellTools;

/** Láminas de Vplan en PDF, cada una al tamaño de hoja que tenga (una lámina por página) */
class VplanPdfExporter extends BaseExporter
{
    private string $lamina = 'todas';
    private int $paquete = 0;
    /** @var int[] láminas elegidas (vacío = usar «lamina») */
    private array $ids = [];
    private ?string $fechaReferencia = null;

    /** Fecha de emisión elegida en el Centro de Exportación (UPDATED y estampas con corte) */
    public function setFechaReferencia(string $fecha): self
    {
        $this->fechaReferencia = $fecha;
        return $this;
    }

    /** Limita «todas» a las láminas de un Vplan (0 = todos los Vplan del proyecto) */
    public function setPaquete(int $paquete): self
    {
        $this->paquete = $paquete;
        return $this;
    }

    /** Varias láminas a la vez (se exportan aunque estén ocultas, en el orden de los Vplan) */
    public function setLaminas(array $ids): self
    {
        $this->ids = array_values(array_filter(array_map('intval', $ids)));
        return $this;
    }

    public function setLamina(string $lamina): self
    {
        $this->lamina = $lamina;
        return $this;
    }

    /** Rombo con número como imagen (Dompdf no gira texto); $color = relleno de la simbología del schedule */
    public static function rombo(int $n, ?string $color = null): string
    {
        static $cache = [];
        $clave = $n . '|' . ($color ?? '');
        if (isset($cache[$clave])) return $cache[$clave];
        [$r, $g, $b] = self::rgb($color);
        [$tr, $tg, $tb] = self::rgb($color ? Vplan::tintaSobre($color) : '#ffffff', [255, 255, 255]);
        $t = 48;
        $im = imagecreatetruecolor($t, $t);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
        imagealphablending($im, true);
        imagefilledpolygon($im, [24, 1, 47, 24, 24, 47, 1, 24], imagecolorallocate($im, $r, $g, $b));
        $texto = imagecolorallocate($im, $tr, $tg, $tb);
        $f = __DIR__ . '/../../vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf';
        $caja = imagettfbbox(15, 0, $f, (string)$n);
        $w = abs($caja[2] - $caja[0]);
        imagettftext($im, 15, 0, (int)(24 - $w / 2), 31, $texto, $f, (string)$n);
        ob_start();
        imagepng($im);
        return $cache[$clave] = 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    /** Media imagen de un marcador vivo, en radios del marcador (deja lugar al anillo y su trazo) */
    public const VIVO_RADIO = 1.3;

    /** Marcador vivo (círculo con su clave) como imagen: mismas medidas que `MarcadoresVivos::svg` */
    public static function vivo(array $v): string
    {
        static $cache = [];
        $clave = md5(json_encode([$v['texto'], $v['color'], $v['fill'], $v['fillAlpha'], $v['opacity'], $v['rotation'], round($v['borde'] / $v['size'], 3), round($v['anillo'] / $v['size'], 3)]));
        if (isset($cache[$clave])) return $cache[$clave];
        $t = 480;                                   // se dibuja al triple y se reduce: bordes suaves
        $r = $t / 2 / self::VIVO_RADIO;             // radio del marcador en píxeles
        $im = imagecreatetruecolor($t, $t);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
        $tinta = function (string $hex, float $a) use ($im, $v) {
            [$x, $y, $z] = self::rgb($hex);
            return imagecolorallocatealpha($im, $x, $y, $z, (int)round(127 * (1 - max(0, min(1, $a * $v['opacity'])))));
        };
        $nada = imagecolorallocatealpha($im, 255, 255, 255, 127);
        $disco = fn(float $radio, int $color) => imagefilledellipse($im, (int)($t / 2), (int)($t / 2), (int)round(2 * $radio), (int)round(2 * $radio), $color);
        $anillo = $v['anillo'] / $v['size'] * $r;
        $borde = $v['borde'] / $v['size'] * $r;
        $disco($r * 1.12 + $anillo / 2, $tinta($v['color'], 0.45));
        $disco($r * 1.12 - $anillo / 2, $nada);
        $disco($r + $borde / 2, $tinta($v['color'], 1));
        $disco($r - $borde / 2, $tinta($v['fill'], $v['fillAlpha']));
        imagealphablending($im, true);
        $f = __DIR__ . '/../../vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf';
        $pt = $v['letra'] / $v['size'] * $r * 0.72;   // GD mide en puntos; DejaVu es más ancha que Helvetica
        $caja = imagettfbbox($pt, 0, $f, $v['texto']);
        $ancho = max(1, $caja[2] - $caja[0]);
        if ($ancho > 1.7 * $r) { $pt *= 1.7 * $r / $ancho; $caja = imagettfbbox($pt, 0, $f, $v['texto']); }
        $ang = deg2rad(-$v['rotation']);
        $dx = -($caja[0] + $caja[2]) / 2;
        $dy = -($caja[1] + $caja[7]) / 2;
        imagettftext($im, $pt, -$v['rotation'], (int)round($t / 2 + $dx * cos($ang) + $dy * sin($ang)), (int)round($t / 2 - $dx * sin($ang) + $dy * cos($ang)), $tinta($v['color'], 1), $f, $v['texto']);
        $fin = imagecreatetruecolor(160, 160);
        imagealphablending($fin, false);
        imagesavealpha($fin, true);
        imagecopyresampled($fin, $im, 0, 0, 0, 0, 160, 160, $t, $t);
        ob_start();
        imagepng($fin);
        return $cache[$clave] = 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    /** #rrggbb => [r, g, b]; si no es un color válido, devuelve el respaldo */
    private static function rgb(?string $hex, array $def = [220, 38, 38]): array
    {
        if ($hex && preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            return [(int)hexdec(substr($hex, 1, 2)), (int)hexdec(substr($hex, 3, 2)), (int)hexdec(substr($hex, 5, 2))];
        }
        return $def;
    }

    // Geometría de la hoja tabloide horizontal (cm): contenido de 41.18 de ancho; el plano usa la mitad
    private const ANCHO_PLANO_CM = 20.1;
    private const ALTO_HOJA_CM = 25.9;
    private const ANCHO_SCHEDULE_CM = 7.0;   // ancho de la simbología del schedule elegida en la lámina

    /**
     * Tamaño del plano en cm: ancho fijo a la mitad de la lámina y alto automático según la proporción.
     * La simbología y el SYMBOLOGY FOR SCHEDULE van fijos abajo (sobre el supervisor); si la imagen es muy
     * alta se reduce proporcionalmente para que todo quepa en la hoja (sin deformarla).
     * @return array{0:float,1:float}|null [ancho cm, alto cm]
     */
    public static function ajustarPlano(?string $archivo, ?string $simbologia, ?string $schedule = null): ?array
    {
        $ruta = $archivo ? Imagenes::CARPETA_VPLAN . '/' . basename($archivo) : null;
        $dim = $ruta && is_file($ruta) ? @getimagesize($ruta) : false;
        if (!$dim || $dim[0] < 1 || $dim[1] < 1) return null;

        // Altura que ocupa la fila de simbología (imagen de hasta 4.6 x 12 cm, o la leyenda como mínimo)
        $altoFila = 2.9;
        $sc = $schedule ? Imagenes::CARPETA_VPLAN . '/' . basename($schedule) : null;
        if ($sc && is_file($sc) && ($cd = @getimagesize($sc)) && $cd[0] > 0) $altoFila = min(4.6, self::ANCHO_SCHEDULE_CM * $cd[1] / $cd[0]);   // la simbología elegida marca el alto de la leyenda
        $rs = $simbologia ? Imagenes::CARPETA_VPLAN . '/' . basename($simbologia) : null;
        if ($rs && is_file($rs) && ($sd = @getimagesize($rs)) && $sd[0] > 0) {
            $altoFila = max($altoFila, min(4.6, 12 * $sd[1] / $sd[0]));
        }
        // hoja − encabezado (3.0) − pie y su separación (0.9) − fila fija de simbología − aire (0.4)
        $altoMax = self::ALTO_HOJA_CM - 3.0 - 0.9 - $altoFila - 0.4;
        $k = min(self::ANCHO_PLANO_CM / $dim[0], $altoMax / $dim[1]);
        return [round($dim[0] * $k, 2), round($dim[1] * $k, 2)];
    }

    private function nuevoDompdf(string $html, float $anchoMm, float $altoMm): Dompdf
    {
        // Helvetica: mismas medidas que Arial (la vista), así el PDF y la lámina se ven igual
        return Pdf::preparar($html, [0, 0, $anchoMm * 72 / 25.4, $altoMm * 72 / 25.4], 'portrait', ['isHtml5ParserEnabled' => true, 'defaultFont' => 'Helvetica', 'marca' => $this->proyecto, 'marca_herramienta' => 'vplan', 'marca_estilo' => 'sello']);
    }

    /**
     * Renderiza la lámina y devuelve [páginas, desborde máximo de una tabla sobre su bloque, en pt].
     * El desbordamiento es lo que hace que las tablas se impriman unas encima de otras: el `extra`
     * solo se probaba contra el número de páginas, y una tabla puede salirse de su bloque sin que
     * la hoja se pase a otra página.
     * @return array{0:int,1:float}
     */
    private function medir(string $html, VplanLamina $l): array
    {
        $pila = [];    // frames abiertos: ['id' => id del frame, 'blk' => caja del bloque o null]
        $tablas = [];  // ['tabla' => caja, 'bloque' => caja del .blk que la contiene]
        $entra = function ($frame) use (&$pila, &$tablas) {
            $id = spl_object_id($frame);
            $n = $frame->get_node();
            $reg = ['id' => $id, 'blk' => null];
            if ($n->nodeType === \XML_ELEMENT_NODE) {
                $cls = (string)$n->getAttribute('class');
                if ($n->nodeName === 'div' && preg_match('/\bbk\d+_\d+\b/', $cls)) {
                    $b = $frame->get_padding_box();
                    $reg['blk'] = ['x' => $b['x'], 'y' => $b['y'], 'w' => $b['w'], 'h' => $b['h']];
                } elseif ($n->nodeName === 'table') {
                    for ($i = count($pila) - 1; $i >= 0; $i--) {   // el bloque más cercano por arriba
                        if ($pila[$i]['blk']) {
                            $b = $frame->get_padding_box();
                            $tablas[] = ['tabla' => ['x' => $b['x'], 'y' => $b['y'], 'w' => $b['w'], 'h' => $b['h']], 'bloque' => $pila[$i]['blk']];
                            break;
                        }
                    }
                }
            }
            $pila[] = $reg;
        };
        // Dompdf no dispara end_frame en los frames con visibility:hidden: al cerrar uno, se cierra
        // también todo lo que haya quedado abierto por debajo (si no, la pila se descuadra).
        $sale = function ($frame) use (&$pila) {
            $i = array_search(spl_object_id($frame), array_column($pila, 'id'), true);
            if ($i !== false) array_splice($pila, $i);
        };
        $dompdf = $this->nuevoDompdf($html, (float)$l->ancho_mm, (float)$l->alto_mm);
        $dompdf->setCallbacks([['event' => 'begin_frame', 'f' => $entra], ['event' => 'end_frame', 'f' => $sale]]);
        $dompdf->render();

        $desborde = 0.0;
        foreach ($tablas as $x) {
            $t = $x['tabla'];
            $b = $x['bloque'];
            $desborde = max($desborde,
                ($t['y'] + $t['h']) - ($b['y'] + $b['h']),
                ($t['x'] + $t['w']) - ($b['x'] + $b['w']));
        }
        return [$dompdf->getCanvas()->get_page_count(), $desborde];
    }

    /**
     * Las tablas se ajustan al espacio de su bloque con una estimación; se comprueba renderizando la lámina sola
     * y, si se pasa de una página o alguna tabla se sale de su bloque (lo que la imprimiría encima de la de abajo),
     * se baja la letra de todas las tablas un paso más.
     */
    private function elegirAjuste(array $d, \Closure $htmlDe): int
    {
        for ($extra = 0; $extra < 3; $extra++) {
            $d['extra'] = $extra;
            [$paginas, $desborde] = $this->medir($htmlDe([$d]), $d['lamina']);
            if ($paginas <= 1 && $desborde <= 1.5) return $extra;
        }
        return 2;
    }

    /** Una lámina elegida se exporta aunque esté oculta; «todas» lleva solo las visibles, en el orden de los Vplan. @return VplanLamina[] */
    public function laminas(): array
    {
        $proyecto = $this->proyecto;
        if ($this->ids) {
            return VplanLamina::ordenarPorGrupos(array_values(array_filter(VplanLamina::deProyecto((int)$proyecto->id), fn($l) => in_array((int)$l->id, $this->ids, true))));
        } elseif ($this->lamina !== 'todas') {
            return array_values(array_filter(VplanLamina::deProyecto((int)$proyecto->id), fn($l) => (int)$l->id === (int)$this->lamina));
        }
        return VplanLamina::visiblesDeProyecto((int)$proyecto->id, $this->paquete ?: null);
    }

    public function generar(string $nombreBase): string
    {
        $proyecto = $this->proyecto;
        $laminas = $this->laminas();
        if (!$laminas) throw new \Exception('No hay láminas para exportar');

        $logoC = MsrPdfExporter::imagenBase64($proyecto->contratista_logo, 'build/img/logos');
        $logoE = MsrPdfExporter::imagenBase64($proyecto->logoEmpresa(), 'build/img/logos');
        $marcarSub = $this->marcarSubactividades;
        $htmlDe = function (array $paginas) use ($proyecto, $logoC, $logoE, $marcarSub): string {
            $fechaReferencia = $this->fechaReferencia;
            ob_start();
            include __DIR__ . '/../../views/exportar/pdf-vplan.php';
            return ob_get_clean();
        };

        $paginas = [];
        foreach ($laminas as $l) {
            try { \Classes\VplanRestricciones::sincronizarLamina($l, $proyecto); } catch (\Throwable $e) { error_log('Vplan restricciones (PDF): ' . $e->getMessage()); }
            $d = Vplan::datos($l, $proyecto, null, $this->fechaReferencia);
            $d['lamina'] = $l;
            $d['plano'] = Imagenes::vplanBase64($l->marcas_png ?: $l->plano, 2200);
            $d['planosImg'] = array_map(fn($p) => Imagenes::vplanBase64($p->marcas_png ?: $p->plano, 2200), $d['planos']);
            $d['simb'] = Imagenes::vplanBase64($l->simbologia, 1000);
            $d['simb_schedule'] = Imagenes::vplanBase64($l->imagenSimbologiaSchedule(), 1600);
            $d['extra'] = $this->elegirAjuste($d, $htmlDe);
            $paginas[] = $d;
        }

        $ruta = $this->carpetaSalida . '/' . $this->nombreFinal($nombreBase, 'pdf');
        $tamanos = array_unique(array_map(fn($d) => $d['lamina']->ancho_mm . 'x' . $d['lamina']->alto_mm, $paginas));
        if (count($tamanos) === 1) {
            $dompdf = $this->nuevoDompdf($htmlDe($paginas), (float)$laminas[0]->ancho_mm, (float)$laminas[0]->alto_mm);
            $dompdf->render();
            file_put_contents($ruta, $dompdf->output());
            return $ruta;
        }

        // Láminas de tamaños distintos: un PDF por lámina y se unen en orden (un PDF no puede mezclar tamaños con Dompdf)
        if (!ShellTools::disponible('pdfunite') && !ShellTools::disponible('gs')) throw new \Exception('Las láminas tienen tamaños de hoja distintos y el servidor no puede unirlas en un solo PDF. Exporta las láminas de una en una.');
        $partes = [];
        try {
            foreach ($paginas as $i => $d) {
                $dompdf = $this->nuevoDompdf($htmlDe([$d]), (float)$d['lamina']->ancho_mm, (float)$d['lamina']->alto_mm);
                $dompdf->render();
                $parte = $ruta . ".parte$i.pdf";
                file_put_contents($parte, $dompdf->output());
                $partes[] = $parte;
            }
            if (!ShellTools::unirPdf($partes, $ruta) || !is_file($ruta)) throw new \Exception('No se pudieron unir las láminas en un solo PDF');
        } finally {
            foreach ($partes as $parte) @unlink($parte);
        }
        return $ruta;
    }
}
