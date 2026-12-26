<?php

namespace Classes\Exportadores;

use Classes\PdfRaster;

/** Una lámina de Vplan como imagen PNG: es su mismo PDF convertido, para que se vea igual */
class VplanPngExporter extends BaseExporter
{
    private int $lamina = 0;
    private ?string $fecha = null;

    public function setLamina(int $id, ?string $fecha = null): self
    {
        $this->lamina = $id;
        $this->fecha = $fecha;
        return $this;
    }

    public function generar(string $nombreBase): string
    {
        if (!PdfRaster::disponible()) throw new \Exception('El servidor no tiene la herramienta para convertir láminas en imagen (poppler)');
        $exp = (new VplanPdfExporter($this->proyecto))->setLaminas([$this->lamina])->setMarcarSubactividades($this->marcarSubactividades);
        if ($this->fecha) $exp->setFechaReferencia($this->fecha);
        $pdf = $exp->generar('png-' . bin2hex(random_bytes(6)));
        try {
            $png = PdfRaster::primeraPagina($pdf, 4000);
        } finally {
            @unlink($pdf);
        }
        if (!$png) throw new \Exception('No se pudo convertir la lámina en imagen');
        $ruta = $this->carpetaSalida . '/' . $this->nombreFinal($nombreBase, 'png');
        $ok = copy($png, $ruta);
        @unlink($png);
        if (!$ok) throw new \Exception('No se pudo guardar la imagen de la lámina');
        return $ruta;
    }
}
