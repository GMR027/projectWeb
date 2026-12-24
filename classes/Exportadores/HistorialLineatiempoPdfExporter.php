<?php

namespace Classes\Exportadores;

use Classes\MonitoreoLineatiempo;
use Classes\Pdf;

/**
 * Reporte PDF del historial de cambios de la Línea de tiempo: resumen por motivo,
 * cronología, impacto en cascada y comparación de la captura contra las fechas actuales.
 */
class HistorialLineatiempoPdfExporter extends BaseExporter
{
    private array $filtros = [];

    public function setFiltros(array $filtros): self
    {
        $this->filtros = $filtros;
        return $this;
    }

    public function generar(string $nombreBase): string
    {
        if (!MonitoreoLineatiempo::disponible()) {
            throw new \Exception('Falta aplicar la migración del historial de la Línea de tiempo.');
        }
        @set_time_limit(300);
        $proyecto = $this->proyecto;
        $datos = MonitoreoLineatiempo::datosReporte($proyecto, $this->filtros);
        if (empty($datos['eventos']) && empty($datos['capturas'])) {
            throw new \Exception('No hay historial de la Línea de tiempo para exportar.');
        }
        ob_start();
        include __DIR__ . '/../../views/exportar/pdf-historial-lineatiempo.php';
        $html = ob_get_clean();
        $pdf = Pdf::generar($html, 'a4', 'landscape', [
            'isHtml5ParserEnabled' => true,
            'marca' => $this->proyecto,
            'marca_herramienta' => 'lineatiempo',
        ]);
        $ruta = $this->carpetaSalida . '/' . $this->nombreFinal($nombreBase, 'pdf');
        file_put_contents($ruta, $pdf);
        return $ruta;
    }
}
