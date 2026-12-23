<?php

namespace Classes\Herramientas;

use Classes\Informes;
use Classes\VerificaIA;

/** Utilidades comunes de las herramientas que generan informes */
abstract class Base implements Herramienta
{
    protected static function db(): \mysqli
    {
        return $GLOBALS['db'];
    }

    protected static function filas(string $sql): array
    {
        try {
            $r = self::db()->query($sql);
            return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected static function corto(?string $t, int $n): string
    {
        $t = trim((string)preg_replace('/\s+/u', ' ', (string)$t));
        return mb_strlen($t) > $n ? mb_substr($t, 0, $n - 1) . '…' : $t;
    }

    protected static function fmt(?string $d): string
    {
        return $d ? date('d/m/Y', strtotime($d)) : '—';
    }

    /** Primer valor no vacío de $clave entre las respuestas de la IA (o null) */
    protected static function dato(array $respuestas, string $clave)
    {
        foreach ($respuestas as $r) if (is_array($r) && isset($r[$clave]) && $r[$clave] !== '' && $r[$clave] !== []) return $r[$clave];
        return null;
    }

    /**
     * Pide al modelo un solo párrafo sobre hechos que ya calculó el sistema. Las acciones, tablas y cifras las pone el sistema.
     * @param string $hechos una línea por dato; se guarda en los datos del informe (clave «hechos») para comprobar lo redactado
     */
    protected static function loteResumen(string $titulo, string $rol, string $hechos, string $enfoque, int $palabras = 70): array
    {
        return ['titulo' => $titulo, 'esquema' => ['type' => 'object', 'properties' => ['resumen' => ['type' => 'string']], 'required' => ['resumen']],
            'prompt' => "Eres $rol. Escribe UN párrafo en español claro, de máximo $palabras palabras, a partir de los HECHOS de abajo.\n"
                . "- $enfoque\n- Copia las cifras, fechas y códigos exactamente como aparecen; no calcules ni agregues otras.\n- Cada actividad conserva lo suyo: no mezcles el problema de una con el de otra.\n"
                . "- Frases completas, como hablando; no hagas una lista de cifras: usa solo las cuatro o cinco que importan.\n- No des recomendaciones (van aparte), no expliques siglas y no uses frases de relleno.\n\n## HECHOS\n" . trim($hechos) . "\n\nDevuelve SOLO un JSON: {\"resumen\":\"el párrafo\"}"];
    }

    /** El párrafo del modelo con solo las frases comprobadas contra los hechos; '' si no quedó nada útil (el informe usa su propio texto) */
    protected static function resumenIA(array $respuestas, array $datos, bool $terminada = false): string
    {
        $t = self::dato($respuestas, 'resumen');
        if (is_array($t)) $t = implode(' ', array_filter($t, 'is_string'));
        return VerificaIA::parrafo(Informes::limpiarTexto($t ?? '', 1500), (string)($datos['hechos'] ?? ''), $terminada);
    }

    /** Lista de textos limpios de una respuesta de la IA */
    protected static function textos($v, int $max = 12, int $largo = 240): array
    {
        if (!is_array($v)) return [];
        $out = [];
        foreach ($v as $x) {
            $t = \Classes\Informes::limpiarTexto(is_array($x) ? implode(' · ', array_filter(array_map('strval', $x))) : $x, $largo);
            if ($t !== '') $out[] = $t;
            if (count($out) >= $max) break;
        }
        return $out;
    }

    protected static function lunes(string $fecha): string
    {
        return date('Y-m-d', strtotime('monday this week', strtotime($fecha)));
    }
}
