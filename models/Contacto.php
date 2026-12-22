<?php

namespace Model;

/** Mensaje enviado desde el formulario público de contacto */
class Contacto extends ActiveRecord
{
    protected static $tabla = 'contactos';
    protected static $columnasDB = ['id', 'nombre', 'empresa', 'puesto', 'correo', 'telefono', 'plan', 'proyectos_aprox', 'preferencia', 'origen', 'mensaje', 'ip', 'leido'];

    /** Opciones del selector «¿Qué te interesa?» (los textos viven en Classes\OfertaServicios). */
    public const PLANES = [
        \Classes\OfertaServicios::INTERES_PLATAFORMA,
        \Classes\OfertaServicios::INTERES_SERVICIO,
        \Classes\OfertaServicios::INTERES_CLIENTE,
        \Classes\OfertaServicios::INTERES_BIM,
        \Classes\OfertaServicios::INTERES_DUDA,
    ];
    public const PROYECTOS = ['1 obra', '2 a 3 obras', '4 a 10 obras', 'Más de 10 obras'];
    public const PREFERENCIAS = ['correo' => 'Correo electrónico', 'telefono' => 'Llamada telefónica', 'whatsapp' => 'WhatsApp'];
    public const ORIGENES = ['Búsqueda en internet', 'Recomendación', 'Redes sociales', 'Evento o expo', 'Otro'];

    public $creado;
    public $id, $nombre, $empresa, $puesto, $correo, $telefono, $plan, $proyectos_aprox, $preferencia, $origen, $mensaje, $ip, $leido;

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        foreach (['nombre', 'empresa', 'puesto', 'correo', 'telefono', 'plan', 'proyectos_aprox', 'origen', 'mensaje', 'ip'] as $c) {
            $this->$c = trim((string)($args[$c] ?? ''));
        }
        $this->preferencia = $args['preferencia'] ?? 'correo';
        $this->leido = (int)($args['leido'] ?? 0);
    }

    /** Opciones válidas del formulario. */
    public static function planesValidos(): array
    {
        return self::PLANES;
    }

    public function validar(): array
    {
        self::$alertas = [];
        if ($this->nombre === '') self::setAlertaCampo('nombre', 'El nombre es obligatorio');
        if ($this->empresa === '') self::setAlertaCampo('empresa', 'La empresa es obligatoria');
        if (!filter_var($this->correo, FILTER_VALIDATE_EMAIL)) self::setAlertaCampo('correo', 'El correo no es válido');
        if (!preg_match('/^[0-9 +()\-.]{7,25}$/', $this->telefono)) self::setAlertaCampo('telefono', 'El teléfono no es válido');
        if ($this->plan !== '' && !in_array($this->plan, self::planesValidos(), true)) self::setAlertaCampo('plan', 'Plan no válido');
        if ($this->proyectos_aprox !== '' && !in_array($this->proyectos_aprox, self::PROYECTOS, true)) $this->proyectos_aprox = '';
        if (!isset(self::PREFERENCIAS[$this->preferencia])) $this->preferencia = 'correo';
        if ($this->origen !== '' && !in_array($this->origen, self::ORIGENES, true)) $this->origen = '';
        if (mb_strlen($this->mensaje) < 10) self::setAlertaCampo('mensaje', 'Cuéntanos un poco más en el mensaje (mínimo 10 caracteres)');
        foreach (['nombre' => 150, 'empresa' => 150, 'puesto' => 100, 'correo' => 150, 'mensaje' => 4000] as $c => $max) {
            if (mb_strlen($this->$c) > $max) self::$alertas['error'][] = "El campo $c es demasiado largo";
        }
        return self::$alertas;
    }
}
