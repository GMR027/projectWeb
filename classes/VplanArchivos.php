<?php

namespace Classes;

/**
 * Imágenes que una lámina deja de usar. No se borran al guardar: el autoguardado corre cada pocos segundos y «Deshacer»
 * devolvía una marca cuyo archivo ya no existía. Quedan anotadas en `vplan_archivos_sueltos` y se borran días después,
 * solo si nada las usa (hay archivos compartidos entre láminas, gráficos, hojas de SheetFlow y documentos).
 */
class VplanArchivos
{
    use AccesoDb;

    /** Días que se conserva una imagen que ya nadie usa */
    public const DIAS = 7;

    /** Columnas donde puede aparecer el nombre de un archivo de uploads/vplan */
    public const USOS = [
        ['vplan_laminas', 'plano', '='], ['vplan_laminas', 'simbologia', '='], ['vplan_laminas', 'marcas_png', '='], ['vplan_laminas', 'marcas_json', 'LIKE'],
        ['vplan_bloques', 'config_json', 'LIKE'],
        ['vplan_planos', 'plano', '='], ['vplan_planos', 'marcas_png', '='], ['vplan_planos', 'marcas_json', 'LIKE'], ['vplan_revisiones', 'datos_json', 'LIKE'], ['vplan_plantillas', 'datos_json', 'LIKE'],
        ['editor_laminas', 'marcas_png', '='], ['editor_laminas', 'marcas_json', 'LIKE'], ['editor_graficos', 'fondo_imagen', '='],
        ['sheetflow_hojas', 'datos', 'LIKE'], ['sheetflow_versiones', 'datos', 'LIKE'], ['redactor_documentos', 'contenido', 'LIKE'], ['redactor_versiones', 'contenido', 'LIKE'],
    ];

    /** Anota archivos que la lámina dejó de usar. Sin la tabla (migración pendiente) no se borra nada: sobra un archivo, no falta */
    public static function soltar(int $proyectoId, array $archivos): void
    {
        $valores = [];
        foreach (array_unique(array_filter(array_map(fn($a) => basename((string)$a), $archivos))) as $a) $valores[] = "('" . self::esc($a) . "', $proyectoId)";
        if (!$valores) return;
        try {
            self::db()->query('INSERT INTO vplan_archivos_sueltos (archivo, proyecto_id) VALUES ' . implode(',', $valores) . ' ON DUPLICATE KEY UPDATE desde = CURRENT_TIMESTAMP');
        } catch (\Throwable $e) {
            error_log('VplanArchivos::soltar: ' . $e->getMessage());
        }
    }

    /** ¿Algo lo usa todavía? Ante la duda (no se pudo consultar una tabla que existe) responde que sí */
    public static function enUso(string $archivo): bool
    {
        $a = self::esc(basename($archivo));
        foreach (self::USOS as [$tabla, $col, $op]) {
            try {
                $r = self::db()->query("SELECT 1 FROM $tabla WHERE $col " . ($op === '=' ? "= '$a'" : "LIKE '%$a%'") . ' LIMIT 1');
                if ($r && $r->num_rows) return true;
            } catch (\Throwable $e) {
                if (!in_array((int)$e->getCode(), [1146, 1054], true)) return true;   // 1146/1054: tabla o columna que esta instalación no tiene
            }
        }
        return false;
    }

    /** Borra del disco los que cumplieron su plazo y nadie usa. Devuelve cuántos borró */
    public static function limpiar(int $max = 60, int $dias = self::DIAS): int
    {
        $n = 0;
        foreach (self::filas('SELECT archivo FROM vplan_archivos_sueltos WHERE desde < NOW() - INTERVAL ' . max(0, $dias) . ' DAY ORDER BY desde LIMIT ' . max(1, $max)) as $f) {
            if (!self::enUso($f['archivo'])) {
                Imagenes::eliminarVplan($f['archivo']);
                $n++;
            }
            self::db()->query("DELETE FROM vplan_archivos_sueltos WHERE archivo = '" . self::esc($f['archivo']) . "'");
        }
        return $n;
    }

    /** Borra ya (p. ej. al vaciar la papelera) los que nadie más usa */
    public static function borrarSinUso(array $archivos): void
    {
        foreach (array_unique(array_filter($archivos)) as $a) {
            if (self::enUso($a)) continue;
            Imagenes::eliminarVplan($a);
            try {
                self::db()->query("DELETE FROM vplan_archivos_sueltos WHERE archivo = '" . self::esc(basename($a)) . "'");
            } catch (\Throwable $e) {
            }
        }
    }
}
