<?php

namespace Classes;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Model\VplanBloque;
use Model\VplanLamina;
use Model\VplanRevision;

/**
 * Bloque QR de una lámina. Lleva a la lámina en la plataforma (con sesión y permisos de siempre) y dice qué se imprimió:
 * `r` = revisión vigente en ese momento (0 si no había), `v` = huella del diseño y el dibujo, `d` = día. Al escanearlo se
 * compara con lo actual para avisar si el papel ya no sirve.
 */
class VplanQr
{
    /** Alto del texto de abajo, en proporción al bloque */
    private const ALTO_TEXTO = 0.15;

    public static function disponible(): bool
    {
        return class_exists(Encoder::class);
    }

    public static function url(VplanLamina $l): string
    {
        $r = VplanRevision::vigente((int)$l->id);
        return Telegram::urlApp('/vplan/qr?l=' . (int)$l->id . '&r=' . ($r ? (int)$r->id : 0) . '&v=' . self::huella(VplanRevisiones::versiones($l)) . '&d=' . date('Ymd'));
    }

    private static function huella(string $versiones): string
    {
        return substr(md5($versiones), 0, 6);
    }

    public static function texto(VplanBloque $b, VplanLamina $l): string
    {
        $c = $b->config();
        if (!empty($c['sin_texto'])) return '';
        if (trim((string)($c['texto'] ?? '')) !== '') return trim((string)$c['texto']);
        $r = VplanRevision::vigente((int)$l->id);
        return ($r ? 'Rev. ' . $r->codigo . ' · ' : '') . 'Verifica si es la vigente';
    }

    /** Lado del código y letra del texto en mm, iguales en la vista y en el PDF. @return array{lado:float, letra:float} */
    public static function medidas(float $anchoMm, float $altoMm, string $texto): array
    {
        $alto = $texto === '' ? 0.0 : $altoMm * self::ALTO_TEXTO;
        return ['lado' => max(1.0, min($anchoMm, $altoMm - $alto)), 'letra' => $texto === '' ? 0.0 : min($alto * 0.68, $anchoMm / max(1, mb_strlen($texto)) / 0.56)];
    }

    /** Módulos del código con su margen blanco: filas de true (negro) y false. @return array<int, array<int, bool>> */
    public static function matriz(string $contenido, int $margen = 3): array
    {
        $m = Encoder::encode($contenido, ErrorCorrectionLevel::M())->getMatrix();
        $n = $m->getWidth();
        $out = [];
        for ($y = -$margen; $y < $n + $margen; $y++) {
            $fila = [];
            for ($x = -$margen; $x < $n + $margen; $x++) $fila[] = $x >= 0 && $y >= 0 && $x < $n && $y < $n && $m->get($x, $y) === 1;
            $out[] = $fila;
        }
        return $out;
    }

    public static function svg(string $contenido): string
    {
        $m = self::matriz($contenido);
        $d = '';
        foreach ($m as $y => $fila) foreach ($fila as $x => $on) if ($on) $d .= "M$x {$y}h1v1h-1z";
        $n = count($m);
        return "<svg viewBox=\"0 0 $n $n\" role=\"img\" aria-label=\"Código QR de la lámina\" shape-rendering=\"crispEdges\"><path fill=\"#fff\" d=\"M0 0h{$n}v{$n}H0z\"/><path fill=\"#000\" d=\"$d\"/></svg>";
    }

    public static function png(string $contenido, int $modulo = 10): string
    {
        $m = self::matriz($contenido);
        $n = count($m) * $modulo;
        $im = imagecreate($n, $n);
        imagecolorallocate($im, 255, 255, 255);
        $negro = imagecolorallocate($im, 0, 0, 0);
        foreach ($m as $y => $fila) foreach ($fila as $x => $on) if ($on) imagefilledrectangle($im, $x * $modulo, $y * $modulo, ($x + 1) * $modulo - 1, ($y + 1) * $modulo - 1, $negro);
        ob_start();
        imagepng($im);
        return 'data:image/png;base64,' . base64_encode((string)ob_get_clean());
    }

    /**
     * Qué decirle a quien escaneó una hoja impresa.
     * @return array{nivel:string, texto:string, revision:?VplanRevision} nivel: ok | info | aviso; revision: la vigente, si conviene abrirla
     */
    public static function estado(VplanLamina $l, int $r, string $v, string $d): array
    {
        $ahora = VplanRevisiones::versiones($l);
        $vig = VplanRevision::vigente((int)$l->id);
        $dia = preg_match('/^(\d{4})(\d\d)(\d\d)$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? formatear_fecha("$m[1]-$m[2]-$m[3]") : '';
        $impresa = $dia ? " (impresa el $dia)" : '';
        if (!$vig) {
            return $v === self::huella($ahora)
                ? ['nivel' => 'info', 'revision' => null, 'texto' => "Tu hoja$impresa tiene el plano y el diseño actuales. Las fechas y los avances pueden haber cambiado: revisa aquí los de hoy."]
                : ['nivel' => 'aviso', 'revision' => null, 'texto' => "Tu hoja$impresa ya no está al día: la lámina cambió después. Usa la que ves aquí."];
        }
        $cod = $vig->codigo;
        if ($r === (int)$vig->id) {
            if ($v !== self::huella((string)$vig->versiones)) return ['nivel' => 'aviso', 'revision' => $vig, 'texto' => "Tu hoja$impresa lleva cambios posteriores a la Rev. $cod que no se han emitido. La vigente es la Rev. $cod."];
            return ['nivel' => 'ok', 'revision' => null, 'texto' => "Tu hoja es la revisión vigente: Rev. $cod." . ($vig->versiones !== $ahora ? ' La lámina ya tiene cambios sin emitir.' : '')];
        }
        $vieja = $r > 0 ? VplanRevision::find($r) : null;
        if ($vieja && (int)$vieja->lamina_id === (int)$l->id && $vieja->tipo === 'emitida') {
            return ['nivel' => 'aviso', 'revision' => $vig, 'texto' => "Tu hoja es la Rev. {$vieja->codigo} y ya no es la vigente. Usa la Rev. $cod."];
        }
        return ['nivel' => 'aviso', 'revision' => $vig, 'texto' => "Tu hoja$impresa no es una revisión emitida. La vigente es la Rev. $cod."];
    }
}
