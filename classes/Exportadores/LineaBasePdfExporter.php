<?php

namespace Classes\Exportadores;

use Classes\LineasBase;
use Classes\Pdf;
use Model\LineaBase;

/** Comparación de líneas base (A vs B o A vs programa actual) en PDF carta horizontal */
class LineaBasePdfExporter extends BaseExporter
{
    private ?LineaBase $izq = null;
    private ?LineaBase $der = null;
    private bool $soloCambios = true;

    public function setLineas(LineaBase $izq, ?LineaBase $der = null): self
    {
        $this->izq = $izq;
        $this->der = $der;
        return $this;
    }

    public function setSoloCambios(bool $solo): self
    {
        $this->soloCambios = $solo;
        return $this;
    }

    public function generar(string $nombreBase): string
    {
        if (!$this->izq) throw new \Exception('Falta la línea base de origen para exportar.');
        $proyecto = $this->proyecto;
        $datos = LineasBase::comparacion($proyecto, $this->izq, $this->der);
        $cmp = $datos['cmp'];
        $materiales = $datos['materiales'];
        $linea = $this->izq;
        $contra = $this->der;
        $esHoy = $contra === null;
        $nombreDer = $contra ? (string)$contra->nombre : 'Programa actual (hoy)';
        $filas = $this->soloCambios
            ? array_values(array_filter($cmp['filas'], fn($f) => $f['estado'] !== 'igual'))
            : $cmp['filas'];
        $soloCambios = $this->soloCambios;
        $generado = date('d/m/Y H:i');

        ob_start();
        include __DIR__ . '/../../views/exportar/pdf-linea-base.php';
        $html = ob_get_clean();
        $pdf = Pdf::generar($html, 'letter', 'landscape', ['isHtml5ParserEnabled' => true, 'isPhpEnabled' => true, 'marca' => $proyecto, 'marca_herramienta' => 'cambios']);
        $ruta = $this->carpetaSalida . '/' . $this->nombreFinal($nombreBase, 'pdf');
        file_put_contents($ruta, $pdf);
        return $ruta;
    }
}
