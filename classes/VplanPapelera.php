<?php

namespace Classes;

use Model\Grafico;
use Model\VplanLamina;
use Model\VplanPaquete;
use Model\VplanTabla;

/**
 * Papelera del Vplan: eliminar una lámina (o un Vplan completo) solo la marca con `eliminada_en`; se conserva 30 días con
 * su plano, marcas, tablas y notas, y se restaura desde /vplan. Sin la migración, eliminar borra de inmediato como antes.
 */
class VplanPapelera
{
    use AccesoDb;

    public const DIAS = 30;

    private static function quien(): string
    {
        return self::esc(mb_substr((string)($_SESSION['nombre'] ?? ''), 0, 150));
    }

    public static function lamina(VplanLamina $l): void
    {
        if (!VplanLamina::conSeguridad()) {
            self::borrar($l);
        } else {
            self::db()->query("UPDATE vplan_laminas SET eliminada_en = NOW(), eliminada_por = '" . self::quien() . "' WHERE id = " . (int)$l->id . ' AND eliminada_en IS NULL');
            HistorialCambios::registrar((int)$l->proyecto_id, 'vplan', 'eliminado', 'Lámina «' . $l->titulo . '» enviada a la papelera (se restaura desde Vplan)', ['titulo' => $l->titulo], null, ['lamina', (int)$l->id, (string)$l->titulo]);
        }
        if ($l->paquete_id) VplanLamina::normalizarPorGrupos((int)$l->paquete_id);
    }

    /** El Vplan y sus láminas comparten la fecha: así, al restaurarlo, no reviven las que ya se habían eliminado aparte */
    public static function paquete(VplanPaquete $p): void
    {
        if (!VplanLamina::conSeguridad()) {
            foreach ($p->laminas() as $l) self::borrar($l);
            $p->eliminar();
            return;
        }
        $id = (int)$p->id;
        $quien = self::quien();
        $ahora = (string)self::db()->query('SELECT NOW()')->fetch_row()[0];
        $propia = self::abrirTx();
        try {
            self::db()->query("UPDATE vplan_laminas SET eliminada_en = '$ahora', eliminada_por = '$quien' WHERE paquete_id = $id AND eliminada_en IS NULL");
            $n = self::db()->affected_rows;
            self::db()->query("UPDATE vplan_paquetes SET eliminada_en = '$ahora', eliminada_por = '$quien' WHERE id = $id");
            self::confirmarTx($propia);
        } catch (\Throwable $e) {
            self::cancelarTx($propia);
            throw $e;
        }
        HistorialCambios::registrar((int)$p->proyecto_id, 'vplan', 'eliminado', "Vplan «{$p->nombre}» enviado a la papelera con $n lámina(s)", ['nombre' => $p->nombre], null, ['vplan', $id, (string)$p->nombre]);
    }

    /** Devuelve el Vplan donde quedó la lámina (el suyo, o el primero del proyecto si el suyo está en la papelera) */
    public static function restaurarLamina(VplanLamina $l): int
    {
        $paq = $l->paquete_id ? VplanPaquete::find((int)$l->paquete_id) : null;
        $pid = (int)($paq ?? VplanPaquete::principal((int)$l->proyecto_id))->id;
        $orden = VplanLamina::siguienteOrden($pid);
        self::db()->query("UPDATE vplan_laminas SET eliminada_en = NULL, eliminada_por = NULL, paquete_id = $pid, orden = $orden WHERE id = " . (int)$l->id);
        VplanLamina::normalizarPorGrupos($pid);
        HistorialCambios::registrar((int)$l->proyecto_id, 'vplan', 'creado', 'Lámina «' . $l->titulo . '» restaurada de la papelera', null, ['titulo' => $l->titulo], ['lamina', (int)$l->id, (string)$l->titulo]);
        return $pid;
    }

    public static function restaurarPaquete(VplanPaquete $p): void
    {
        $id = (int)$p->id;
        $propia = self::abrirTx();
        try {
            self::db()->query("UPDATE vplan_laminas SET eliminada_en = NULL, eliminada_por = NULL WHERE paquete_id = $id AND eliminada_en = '" . self::esc($p->eliminada_en) . "'");
            self::db()->query("UPDATE vplan_paquetes SET eliminada_en = NULL, eliminada_por = NULL WHERE id = $id");
            self::confirmarTx($propia);
        } catch (\Throwable $e) {
            self::cancelarTx($propia);
            throw $e;
        }
        VplanLamina::normalizarPorGrupos($id);
        HistorialCambios::registrar((int)$p->proyecto_id, 'vplan', 'creado', "Vplan «{$p->nombre}» restaurado de la papelera", null, ['nombre' => $p->nombre], ['vplan', $id, (string)$p->nombre]);
    }

    /** Lo que hay en la papelera: los Vplan completos y las láminas eliminadas por separado, con los días que les quedan */
    public static function lista(int $proyectoId): array
    {
        $paquetes = VplanPaquete::enPapelera($proyectoId);
        $fechas = [];
        foreach ($paquetes as $p) $fechas[(int)$p->id] = $p->eliminada_en;
        $sueltas = array_values(array_filter(VplanLamina::enPapelera($proyectoId), fn($l) => ($fechas[(int)$l->paquete_id] ?? null) !== $l->eliminada_en));
        $fila = fn($x, string $tipo, string $nombre, ?string $img, int $n) => ['tipo' => $tipo, 'id' => (int)$x->id, 'nombre' => $nombre, 'img' => $img, 'laminas' => $n, 'en' => $x->eliminada_en, 'por' => (string)$x->eliminada_por,
            'dias' => max(0, self::DIAS - (int)floor((time() - strtotime((string)$x->eliminada_en)) / 86400))];
        return array_merge(array_map(fn($p) => $fila($p, 'paquete', (string)$p->nombre, null, (int)$p->total), $paquetes),
            array_map(fn($l) => $fila($l, 'lamina', (string)$l->titulo, $l->marcas_png ?: $l->plano, 1), $sueltas));
    }

    /** Borra para siempre una lámina con sus imágenes (las que nadie más usa) y su tabla de materiales */
    public static function borrar(VplanLamina $l): void
    {
        $materiales = $l->materiales_tabla_id ? VplanTabla::find((int)$l->materiales_tabla_id) : null;
        $archivos = array_merge([$l->plano, $l->simbologia, $l->marcas_png], Grafico::imagenesDe($l->marcas_json));
        foreach (\Model\VplanBloque::deLamina((int)$l->id) as $b) if ($b->tipo === 'imagen') $archivos[] = $b->config()['archivo'] ?? null;
        foreach (\Model\VplanPlanoAdicional::deLamina((int)$l->id) as $p) $archivos = array_merge($archivos, $p->archivos());
        foreach (\Model\VplanRevision::deLamina((int)$l->id) as $r) VplanRevisiones::eliminar($r, (int)$l->proyecto_id);
        $l->eliminar();
        if ($materiales && $materiales->tipo === 'materiales') $materiales->eliminar();   // su hoja de SheetFlow se conserva
        VplanArchivos::borrarSinUso($archivos);
    }

    public static function borrarPaquete(VplanPaquete $p): void
    {
        foreach (VplanLamina::consultarSQL('SELECT * FROM vplan_laminas WHERE paquete_id = ' . (int)$p->id) as $l) self::borrar($l);
        $p->eliminar();
    }

    /** Vacía la papelera del proyecto. Devuelve cuántas entradas borró */
    public static function vaciar(int $proyectoId): int
    {
        $n = 0;
        foreach (VplanPaquete::enPapelera($proyectoId) as $p) { self::borrarPaquete($p); $n++; }
        foreach (VplanLamina::enPapelera($proyectoId) as $l) { self::borrar($l); $n++; }
        return $n;
    }

    /** Mantenimiento: borra lo que cumplió 30 días en la papelera y las imágenes sin uso. Pocas por vez; lo llama la lista de Vplan */
    public static function mantener(): void
    {
        if (!VplanLamina::conSeguridad()) return;
        try {
            HistorialCambios::silenciar(function () {
                $viejas = 'eliminada_en IS NOT NULL AND eliminada_en < NOW() - INTERVAL ' . self::DIAS . ' DAY';
                foreach (VplanPaquete::consultarSQL("SELECT * FROM vplan_paquetes WHERE $viejas LIMIT 5") as $p) self::borrarPaquete($p);
                foreach (VplanLamina::consultarSQL("SELECT * FROM vplan_laminas WHERE $viejas LIMIT 20") as $l) self::borrar($l);
                if (\Model\VplanPlanoAdicional::disponible()) {
                    foreach (\Model\VplanPlanoAdicional::consultarSQL('SELECT p.*, l.proyecto_id FROM vplan_planos p JOIN vplan_laminas l ON l.id = p.lamina_id WHERE p.sin_bloque < NOW() - INTERVAL ' . VplanArchivos::DIAS . ' DAY LIMIT 20') as $p) {
                        $p->eliminar();
                        VplanArchivos::borrarSinUso($p->archivos());
                    }
                }
                VplanArchivos::limpiar();
            });
        } catch (\Throwable $e) {
            error_log('VplanPapelera::mantener: ' . $e->getMessage());
        }
    }
}
