<?php

namespace Classes\Exportadores;

use Model\Proyecto;
use Classes\Calendario;

abstract class BaseExporter
{
    protected Proyecto $proyecto;
    protected string $carpetaSalida;
    /** Incluir subactividades como filas hijas (PDF del programa, XML/POD, etc.) */
    protected bool $incluirSubactividades = false;
    /** Marcar las subactividades con la flecha en los archivos exportados (el Centro de Exportación lo puede apagar) */
    protected bool $marcarSubactividades = true;

    public function __construct(Proyecto $proyecto)
    {
        $this->proyecto = $proyecto;
        $this->carpetaSalida = __DIR__ . '/../../public/exportaciones';
        if (!is_dir($this->carpetaSalida)) {
            mkdir($this->carpetaSalida, 0775, true);
        }
    }

    abstract public function generar(string $nombreBase): string; // retorna ruta absoluta

    public function setIncluirSubactividades(bool $incluir): static
    {
        $this->incluirSubactividades = $incluir;
        return $this;
    }

    public function incluyeSubactividades(): bool
    {
        return $this->incluirSubactividades;
    }

    public function setMarcarSubactividades(bool $marcar): static
    {
        $this->marcarSubactividades = $marcar;
        return $this;
    }

    protected function nombreFinal(string $nombreBase, string $extension): string
    {
        return generar_nombre_archivo($nombreBase, $extension, $this->proyecto, $this->prefijoNombre());
    }

    /** Texto que va antes del nombre en el archivo (p. ej. el nombre de la curva); vacío por defecto */
    protected function prefijoNombre(): string
    {
        return '';
    }
}
