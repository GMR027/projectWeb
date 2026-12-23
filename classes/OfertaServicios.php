<?php

namespace Classes;

/**
 * Oferta comercial de la landing: qué se vende, qué se entrega y qué queda fuera.
 *
 * La página pública NO muestra precios: cada obra se cotiza después de una llamada.
 * Las referencias internas de precio están en docs/guia-comercial.md (local, fuera de git) y los planes
 * de la plataforma en Classes\Plan. No agregues montos aquí ni en las vistas.
 */
class OfertaServicios
{
    /** Opciones del formulario; Model\Contacto las reutiliza para validar. */
    public const INTERES_SERVICIO = 'Quiero que lleven el control de mi obra';
    public const INTERES_BIM = 'Necesito un modelo BIM de mi obra';
    public const INTERES_PLATAFORMA = 'Quiero usar la plataforma con mi equipo';
    public const INTERES_CLIENTE = 'Ya uso ProjectWeb, quiero el servicio';
    public const INTERES_DUDA = 'Todavía no lo sé';

    /** Lo que se puede contratar. `imagen` está en public/build/img/landing. */
    public const PUERTAS = [
        'plataforma' => [
            'nombre' => 'Úsala con tu gente',
            'para' => 'Para la empresa que ya planea y quiere dejar de armar reportes a mano.',
            'interes' => self::INTERES_PLATAFORMA,
            'cta' => 'Pedir una demostración',
            'principal' => true,
            'imagen' => 'pw-programa-960.webp',
            'incluye' => [
                'Todas las herramientas de obra en una sola cuenta',
                'Importación de tu programa de MS Project o Primavera P6',
                'Alta y capacitación a distancia para tu gente',
                'Permisos por persona y acceso de solo lectura para tu cliente',
                'Exportación a PDF, Excel y MS Project (XML)',
            ],
        ],
        'servicio' => [
            'nombre' => 'Te llevamos el control',
            'para' => 'Para la constructora que no tiene quién mantenga el programa al día.',
            'interes' => self::INTERES_SERVICIO,
            'cta' => 'Solicitar propuesta',
            'principal' => false,
            'imagen' => 'foto-tablero-960.webp',
            'incluye' => [
                'Plataforma incluida mientras dure el servicio',
                'Un especialista asignado a tu obra',
                'Arranque: programa, ruta crítica, plano visual y materiales montados',
                'Programa y Lookahead al día, junta a distancia e informe cada semana',
                'Seguimiento de aprobaciones, compras y entregas de material',
            ],
        ],
        // Servicio adicional: se muestra aparte (views/landing/_bim.php), nunca como función de la plataforma.
        'bim' => [
            'nombre' => 'Modelado BIM',
            'para' => 'Servicio adicional: el modelo de tu obra a partir de tus planos.',
            'interes' => self::INTERES_BIM,
            'cta' => 'Cotizar un modelo',
            'principal' => false,
            'adicional' => true,
            'imagen' => 'obra4d-10-900.webp',
            'incluye' => [
                'Arquitectura, estructura e instalaciones a partir de tus planos',
                'Revisión de interferencias con lista de puntos por resolver',
                'Cantidades, plantas, cortes y vistas para tus juntas',
            ],
        ],
    ];

    /** Lo que se monta una sola vez, al iniciar. */
    public const ARRANQUE = [
        ['Programa de obra', 'Partidas, actividades, dependencias y ruta crítica sobre tu calendario real.'],
        ['Plano visual (Vplan)', 'Tus planos convertidos en láminas por frente, con tareas y pendientes.'],
        ['Lista de materiales', 'Lo que hay que aprobar, comprar y recibir, ligado a la fecha en que se necesita.'],
        ['Accesos y capacitación', 'Tu gente entra, sabe dónde mirar y cómo reportar el avance.'],
    ];

    /** Ritmo de una semana normal de servicio. */
    public const SEMANA = [
        ['Lunes', 'Recibimos el avance', 'Tu residente manda porcentajes, fotos y novedades por la plataforma o WhatsApp.'],
        ['Martes', 'Actualizamos el programa', 'Fechas, ruta crítica y restricciones quedan al día.'],
        ['Miércoles', 'Revisamos lo que viene', 'Lookahead y materiales: qué puede frenar las próximas semanas.'],
        ['Jueves', 'Junta a distancia', 'Con el plano y el programa en pantalla. Salen acuerdos con responsable y fecha.'],
        ['Viernes', 'Informe ejecutivo', 'Avance, riesgos y decisiones pendientes en un PDF que se lee en minutos.'],
    ];

    /** Reparto de responsabilidades, para no prometer lo que no se hace. */
    public const HACEMOS = [
        'Armar y actualizar el programa de obra',
        'Preparar Lookahead, Last Planner y curvas de avance',
        'Montar las láminas visuales y ordenar los planos',
        'Dar seguimiento a materiales y aprobaciones',
        'Conducir la junta semanal y registrar los acuerdos',
        'Entregar el informe ejecutivo',
    ];
    public const NO_HACEMOS = [
        'Residencia, supervisión en sitio y dirección técnica',
        'Responsiva, cálculo y decisiones de construcción',
        'Precios unitarios, presupuestos y estimaciones de cobro',
        'Contratos, fianzas y asuntos legales',
        'Compras y pagos a proveedores',
    ];
}
