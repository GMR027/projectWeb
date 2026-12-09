<?php

namespace Classes;

/**
 * Presentación de un estado de actividad: una sola fuente para etiqueta, icono y clase.
 * No modifica el estado guardado; solo lo interpreta para las vistas.
 */
final class EstadoActividad
{
    public const CLAVES = ['completada', 'en_proceso', 'no_iniciada', 'restriccion'];
    public const ALIAS = [
        'completo' => 'completada', 'proceso' => 'en_proceso', 'espera' => 'no_iniciada',
        'atrasada' => 'restriccion', 'activa' => 'restriccion',
    ];

    public static function canonica(?string $clave, ?int $progreso = null): string
    {
        $clave = (string)$clave;
        $clave = self::ALIAS[$clave] ?? $clave;
        if (in_array($clave, self::CLAVES, true)) return $clave;
        if ($progreso !== null) return $progreso >= 100 ? 'completada' : ($progreso > 0 ? 'en_proceso' : 'no_iniciada');
        return 'no_iniciada';
    }

    /** Estado de una actividad, subactividad o fila de Vplan (status/estado + progreso) */
    public static function de($item): string
    {
        $esObjeto = is_object($item);
        $status = (string)($esObjeto ? ($item->status ?? '') : ($item['status'] ?? ''));
        $estado = (string)($esObjeto ? ($item->estado ?? '') : ($item['estado'] ?? ''));
        $progreso = $esObjeto ? ($item->progreso ?? null) : ($item['progreso'] ?? null);
        $progreso = is_numeric($progreso) ? (int)$progreso : null;

        if ($estado !== '') {
            $c = self::ALIAS[$estado] ?? $estado;
            if (in_array($c, self::CLAVES, true)) return $c;
        }
        if ($status !== '') {
            $c = self::ALIAS[$status] ?? $status;
            if (in_array($c, self::CLAVES, true)) return $c;
        }
        return self::canonica('', $progreso);
    }

    /** @return array<string,array{texto:string,icono:string,clase:string}> */
    public static function opciones(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        $def = [
            'completada' => ['Completada', 'fa-solid fa-circle-check'],
            'en_proceso' => ['En proceso', 'fa-solid fa-spinner'],
            'no_iniciada' => ['No iniciada', 'fa-regular fa-circle'],
            'restriccion' => ['Con restricción', 'fa-solid fa-lock'],
        ];
        $out = [];
        foreach ($def as $clave => [$texto, $icono]) {
            $out[$clave] = ['texto' => t($texto), 'icono' => $icono, 'clase' => self::clase($clave)];
        }
        return $cache = $out;
    }

    public static function opcion(string $clave): array
    {
        $clave = self::canonica($clave);
        $opciones = self::opciones();
        return $opciones[$clave] ?? $opciones['no_iniciada'];
    }

    public static function etiqueta(string $clave): string
    {
        return self::opcion($clave)['texto'];
    }

    public static function icono(string $clave): string
    {
        return self::opcion($clave)['icono'];
    }

    /** Clases compatibles con las vistas actuales y con los tokens nuevos */
    public static function clase(string $clave): string
    {
        $clave = self::canonica($clave);
        return 'status-' . $clave . ' estado-' . $clave;
    }

    /** Badge listo para incrustar; mantiene las clases históricas status-* */
    public static function badge(string $clave, ?string $texto = null, string $extra = ''): string
    {
        $op = self::opcion($clave);
        $clases = 'badge-status ' . $op['clase'] . ($extra !== '' ? ' ' . $extra : '');
        return '<span class="' . s($clases) . '"><i class="' . s($op['icono']) . '" aria-hidden="true"></i> '
            . s($texto ?? $op['texto']) . '</span>';
    }
}
