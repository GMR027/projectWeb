<?php

namespace Classes;

use Model\Archivo;

/**
 * Miniaturas del explorador del Archivo: imágenes, PDF, ofimática (Redactor/SheetFlow),
 * CSV y archivos propios .sheetflow. Se generan bajo demanda y se guardan en
 * storage/miniaturas/archivos/{proyecto}/ (fuera de public/, del respaldo y de la cuota).
 */
class MiniaturasArchivo
{
    public const LADO = 640;
    /** Súbela cuando cambie el generador para invalidar cachés viejas */
    private const VERSION = 1;

    private const IMAGENES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'];
    private const OFIMATICA = ['doc', 'docx', 'rtf', 'odt', 'ott', 'xls', 'xlsx', 'ods', 'ots', 'ppt', 'pptx', 'odp', 'otp'];
    private const MAX_OFIMATICA = 60 * 1024 * 1024;
    private const MAX_SHEETFLOW = 25 * 1024 * 1024;
    private const MAX_CSV = 5 * 1024 * 1024;
    private const FALLO_SEGUNDOS = 3600;

    /** ¿La extensión tiene miniatura? La ofimática solo si hay LibreOffice para convertirla. */
    public static function soporta(string $ext): bool
    {
        $ext = strtolower($ext);
        if (in_array($ext, self::IMAGENES, true) || $ext === 'pdf' || $ext === 'sheetflow' || $ext === 'csv') return true;
        return in_array($ext, self::OFIMATICA, true) && VistaArchivo::hayLibreOffice();
    }

    /** Las imágenes se muestran recortadas (cover); los documentos, completos sobre fondo claro (contain). */
    public static function esDocumento(string $ext): bool
    {
        $ext = strtolower($ext);
        return $ext !== '' && !in_array($ext, self::IMAGENES, true);
    }

    /** URL del endpoint protegido (solo debe pintarse si el usuario puede descargar). Null si no hay miniatura. */
    public static function url(Archivo $a): ?string
    {
        $ext = strtolower((string)$a->extension());
        if (!self::soporta($ext)) return null;
        $v = substr(sha1(self::VERSION . '|' . (string)$a->archivo_guardado . '|' . (int)$a->tamano . '|' . $ext), 0, 12);
        return '/archivos/miniatura?proyecto=' . (int)$a->proyecto_id . '&id=' . (int)$a->id . '&v=' . $v;
    }

    /** Devuelve la ruta de la miniatura cacheada; la genera si todavía no existe. Null si no se pudo. */
    public static function generar(Archivo $a): ?string
    {
        $ext = strtolower((string)$a->extension());
        if (!self::soporta($ext)) return null;
        $ruta = $a->ruta();   // en ensambles vivos, refresca el PDF antes de sacarle la miniatura
        if (!$ruta || !is_file($ruta)) return null;
        $cache = self::datosCache($a, $ext, $ruta);
        if (!$cache) return null;
        [$dir, $base, $destino, $salida] = $cache;

        if (is_file($destino) && filesize($destino) > 0) return $destino;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return null;
        if (!is_writable($dir)) return null;

        $lock = @fopen($dir . '/' . $base . '.lock', 'c');
        if (!$lock) return null;
        if (!flock($lock, LOCK_EX)) { fclose($lock); return null; }
        @set_time_limit(120);
        try {
            if (is_file($destino) && filesize($destino) > 0) return $destino;
            $fallo = $destino . '.fallo';
            if (is_file($fallo) && (time() - (int)@filemtime($fallo)) < self::FALLO_SEGUNDOS) return null;

            $tmp = $destino . '.tmp' . bin2hex(random_bytes(4));
            $ok = false;
            if ($salida === 'svg') {
                $svg = $ext === 'sheetflow' ? self::svgDeSheetflow($ruta) : self::svgDeCsv($ruta);
                if ($svg !== null) $ok = @file_put_contents($tmp, $svg) === strlen($svg);
            } elseif (in_array($ext, self::IMAGENES, true)) {
                $ok = self::jpegDeImagen($ruta, $tmp);
            } elseif ($ext === 'pdf') {
                $ok = self::jpegDePdf($ruta, $tmp);
            } else {
                $ok = self::jpegDeOficina($ruta, $ext, $tmp);
            }

            if (!$ok || !is_file($tmp) || filesize($tmp) === 0) {
                @unlink($tmp);
                @touch($fallo);
                return null;
            }
            if (!@rename($tmp, $destino)) {
                @unlink($tmp);
                @touch($fallo);
                return null;
            }
            @unlink($fallo);
            self::limpiarViejas($dir, (int)$a->id, $base);
            return $destino;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Borra las miniaturas (y bloqueos/fallos) de un archivo al eliminarlo o reemplazarlo */
    public static function olvidar(int $id, int $proyectoId): void
    {
        if ($id <= 0 || $proyectoId <= 0) return;
        foreach (glob(self::carpeta($proyectoId) . '/' . $id . '-*') ?: [] as $f) {
            if (is_file($f)) @unlink($f);
        }
    }

    /** Borra toda la caché de miniaturas de un proyecto (al eliminarlo) */
    public static function limpiarProyecto(int $proyectoId): void
    {
        if ($proyectoId <= 0) return;
        $dir = self::carpeta($proyectoId);
        if (is_dir($dir)) ShellTools::borrarDir($dir);
        $padre = dirname($dir);
        if (is_dir($padre) && count(scandir($padre) ?: []) <= 2) @rmdir($padre);
    }

    /** Carpeta de caché del proyecto */
    private static function carpeta(int $proyectoId): string
    {
        return __DIR__ . '/../storage/miniaturas/archivos/' . $proyectoId;
    }

    /** [carpeta, base del nombre, ruta final, extensión de salida] */
    private static function datosCache(Archivo $a, string $ext, string $ruta): ?array
    {
        $stat = @stat($ruta);
        if (!$stat) return null;
        $salida = in_array($ext, ['sheetflow', 'csv'], true) ? 'svg' : 'jpg';
        $firma = implode('|', [
            self::VERSION, $ext, (string)$a->archivo_guardado, (int)$a->id,
            (int)$stat['size'], (int)$stat['mtime'],
        ]);
        $dir = self::carpeta((int)$a->proyecto_id);
        $base = (int)$a->id . '-' . substr(sha1($firma), 0, 16);
        return [$dir, $base, $dir . '/' . $base . '.' . $salida, $salida];
    }

    private static function limpiarViejas(string $dir, int $id, string $baseActual): void
    {
        if ($id <= 0) return;
        foreach (glob($dir . '/' . $id . '-*') ?: [] as $f) {
            $n = basename($f);
            if ($n === $baseActual || str_starts_with($n, $baseActual . '.')) continue;
            if (is_file($f)) @unlink($f);
        }
    }

    // ---------- Imágenes y rasterizados ----------

    private static function jpegDeImagen(string $origen, string $destino): bool
    {
        if (!function_exists('imagecreatefromstring')) return false;
        $info = @getimagesize($origen);
        if ($info && isset($info[0], $info[1]) && (int)$info[0] * (int)$info[1] > 60_000_000) return false;
        $im = self::cargarImagen($origen);
        if (!$im) return false;
        $im = self::orientarImagen($im, $origen);
        if (!imageistruecolor($im) && function_exists('imagepalettetotruecolor')) @imagepalettetotruecolor($im);
        $w = imagesx($im);
        $h = imagesy($im);
        if ($w < 1 || $h < 1) { imagedestroy($im); return false; }
        $k = min(1, self::LADO / max($w, $h));
        $nw = max(1, (int)round($w * $k));
        $nh = max(1, (int)round($h * $k));
        $nueva = imagecreatetruecolor($nw, $nh);
        if (!$nueva) { imagedestroy($im); return false; }
        $fondo = imagecolorallocate($nueva, 255, 255, 255);
        imagefill($nueva, 0, 0, $fondo);
        imagealphablending($nueva, true);
        imagecopyresampled($nueva, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($im);
        $ok = @imagejpeg($nueva, $destino, 82);
        imagedestroy($nueva);
        return $ok && is_file($destino) && filesize($destino) > 0;
    }

    private static function cargarImagen(string $ruta)
    {
        $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $im = null;
        if ($ext === 'bmp' && function_exists('imagecreatefrombmp')) $im = @imagecreatefrombmp($ruta);
        if (!$im) {
            $bin = @file_get_contents($ruta);
            if ($bin === false || $bin === '') return null;
            $im = @imagecreatefromstring($bin);
        }
        return $im ?: null;
    }

    /** Corrige la orientación EXIF de las fotos de teléfono (grados y volteos habituales) */
    private static function orientarImagen($im, string $ruta)
    {
        if (!function_exists('exif_read_data')) return $im;
        $ext = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg'], true)) return $im;
        $exif = @exif_read_data($ruta);
        $o = (int)($exif['Orientation'] ?? 1);
        if ($o === 2 && function_exists('imageflip')) { @imageflip($im, IMG_FLIP_HORIZONTAL); return $im; }
        if ($o === 4 && function_exists('imageflip')) { @imageflip($im, IMG_FLIP_VERTICAL); return $im; }
        $r = null;
        if ($o === 3) $r = @imagerotate($im, 180, 0);
        elseif ($o === 6) $r = @imagerotate($im, -90, 0);
        elseif ($o === 8) $r = @imagerotate($im, 90, 0);
        if ($r) { imagedestroy($im); return $r; }
        return $im;
    }

    private static function jpegDePdf(string $pdf, string $destino): bool
    {
        $png = PdfRaster::primeraPagina($pdf, self::LADO);
        if (!$png) return false;
        try {
            return self::jpegDeImagen($png, $destino);
        } finally {
            @unlink($png);
        }
    }

    private static function jpegDeOficina(string $ruta, string $ext, string $destino): bool
    {
        if (!VistaArchivo::hayLibreOffice()) return false;
        if ((int)@filesize($ruta) > self::MAX_OFIMATICA) return false;
        $pdf = VistaArchivo::pdfDe($ruta, $ext);
        if (!$pdf || !is_file($pdf)) return false;
        return self::jpegDePdf($pdf, $destino);
    }

    // ---------- Hojas (.sheetflow y CSV) en SVG ----------

    private static function svgDeSheetflow(string $ruta): ?string
    {
        if ((int)@filesize($ruta) > self::MAX_SHEETFLOW) return null;
        $raw = @file_get_contents($ruta);
        if ($raw === false || $raw === '') return null;
        $j = json_decode($raw, true);
        if (!is_array($j) || (int)($j['sheetflow'] ?? 0) !== 1 || !is_array($j['datos'] ?? null)) return null;
        $d = $j['datos'];
        $cols = array_values((array)($d['cols'] ?? []));
        $rows = array_values((array)($d['rows'] ?? []));
        if (!$cols) return null;
        $calc = (array)($d['calc'] ?? []);
        $enc = [];
        foreach ($cols as $c) $enc[] = is_array($c) ? (string)($c['n'] ?? '') : (string)$c;
        $matriz = [$enc];
        foreach ($rows as $ri => $f) {
            if (!is_array($f)) continue;
            $fila = [];
            foreach (array_keys($enc) as $i) {
                $val = (string)($f[$i] ?? '');
                if (($val[0] ?? '') === '=' && isset($calc[$ri . ',' . $i])) $val = (string)$calc[$ri . ',' . $i];
                $fila[] = $val;
            }
            $matriz[] = $fila;
            if (count($matriz) >= 10) break;
        }
        return self::svgDeTabla($matriz);
    }

    private static function svgDeCsv(string $ruta): ?string
    {
        if ((int)@filesize($ruta) > self::MAX_CSV) return null;
        $f = @fopen($ruta, 'rb');
        if (!$f) return null;
        try {
            $primera = (string)fgets($f);
            $sep = substr_count($primera, ';') > substr_count($primera, ',') ? ';' : ',';
            rewind($f);
            $matriz = [];
            while (($fila = fgetcsv($f, 0, $sep, '"', '')) !== false) {
                if ($fila === [null] || $fila === []) continue;
                $fila = array_map(fn($v) => (string)($v ?? ''), $fila);
                if (!$matriz) $fila[0] = (string)preg_replace('/^\xEF\xBB\xBF/', '', $fila[0]);
                if (!array_filter($fila, fn($v) => trim($v) !== '')) continue;
                $matriz[] = $fila;
                if (count($matriz) >= 10) break;
            }
            if (!$matriz) return null;
            return self::svgDeTabla($matriz);
        } finally {
            fclose($f);
        }
    }

    /** Miniatura SVG de una tabla: encabezado y primeras filas/columnas. Todo el texto va escapado. */
    public static function svgDeTabla(array $matriz): string
    {
        $filas = [];
        foreach (array_slice($matriz, 0, 10) as $f) {
            $f = is_array($f) ? array_values($f) : [(string)$f];
            $fila = [];
            foreach (array_slice($f, 0, 6) as $v) $fila[] = self::textoPlano((string)$v);
            if ($fila) $filas[] = $fila;
        }
        if (!$filas) $filas = [['']];
        $cols = max(1, max(array_map('count', $filas)));
        foreach ($filas as &$f) $f = array_pad($f, $cols, '');
        unset($f);
        if (count($filas) === 1) $filas[] = array_fill(0, $cols, '');

        $W = 640;
        $H = 480;
        $margen = 14;
        $cw = ($W - 2 * $margen) / $cols;
        $filaH = 40;
        $y0 = 24;
        $num = fn($n): string => rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.') ?: '0';

        $svg = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<svg xmlns="http://www.w3.org/2000/svg" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Vista previa de tabla">'
            . '<rect width="' . $W . '" height="' . $H . '" fill="#ffffff"/>'
            . '<rect width="' . $W . '" height="8" fill="#db2777"/>';

        foreach ($filas as $r => $fila) {
            $esEnc = $r === 0;
            $y = $y0 + $r * $filaH;
            foreach ($fila as $c => $txt) {
                $x = $margen + $c * $cw;
                $fondo = $esEnc ? '#fdf2f8' : ($r % 2 === 0 ? '#f8fafc' : '#ffffff');
                $svg .= '<rect x="' . $num($x) . '" y="' . $num($y) . '" width="' . $num($cw) . '" height="' . $filaH . '" fill="' . $fondo . '" stroke="#dbe3ec" stroke-width="1"/>';
                if ($txt === '') continue;
                $max = max(3, (int)floor(($cw - 12) / 6.8));
                $max = min($max, 30);
                $recorte = mb_strlen($txt) > $max ? mb_substr($txt, 0, max(1, $max - 1)) . '…' : $txt;
                $color = $esEnc ? '#831843' : '#334155';
                $peso = $esEnc ? ' font-weight="700"' : '';
                $svg .= '<text x="' . $num($x + 6) . '" y="' . $num($y + $filaH / 2 + 4) . '" fill="' . $color . '" font-family="Inter, Segoe UI, Helvetica, Arial, sans-serif" font-size="12"' . $peso . '>'
                    . htmlspecialchars($recorte, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</text>';
            }
        }
        return $svg . '</svg>';
    }

    private static function textoPlano(string $t): string
    {
        if ($t !== '' && !mb_check_encoding($t, 'UTF-8')) $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
        $t = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', ' ', $t) ?? '';
        $t = str_replace(["\r", "\n", "\t"], ' ', $t);
        $t = preg_replace('/\s+/u', ' ', $t) ?? $t;
        return trim($t);
    }
}
