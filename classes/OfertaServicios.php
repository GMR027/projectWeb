<?php

namespace Classes;

/**
 * Oferta comercial de la landing: administración de obra por niveles y módulos.
 *
 * Es la única fuente de verdad de nombres, precios, módulos incluidos y
 * herramientas de cada servicio. Los precios son mensuales, por obra, en MXN
 * y siempre se muestran + IVA (16%). Los sobreescriben variables de entorno
 * opcionales (LANDING_*_PRECIO) sin tocar las vistas.
 */
class OfertaServicios
{
    public const IVA = 0.16;
    public const MONEDA = 'MXN';
    public const TARIFA_HORA = 500;

    /** Niveles comerciales, de menor a mayor alcance. */
    public const NIVELES = [
        'n1' => [
            'clave' => 'n1',
            'etiqueta' => 'Nivel 1',
            'nombre' => 'Control de Programa',
            'precio' => 10000,
            'env' => 'LANDING_NIVEL_1_PRECIO',
            'desde' => false,
            'calcular_lista' => false,
            'destacado' => false,
            'badge' => '',
            'icono' => 'fa-calendar-check',
            'lema' => 'Para una obra que necesita orden, fechas confiables y seguimiento semanal.',
            'modulos' => [],
            'incluye' => [
                'Núcleo completo: programa, Vplan, Lookahead, MSR y curvas',
                'Línea base, Last Planner y salud del proyecto',
                '1 junta semanal e informe ejecutivo',
                'Plataforma incluida para tu equipo y cliente (solo lectura)',
            ],
            'cta' => 'Elegir Nivel 1',
        ],
        'n2' => [
            'clave' => 'n2',
            'etiqueta' => 'Nivel 2',
            'nombre' => 'Control Operativo',
            'precio' => 17900,
            'env' => 'LANDING_NIVEL_2_PRECIO',
            'desde' => false,
            'calcular_lista' => true,
            'destacado' => true,
            'badge' => 'Más elegido',
            'icono' => 'fa-people-group',
            'lema' => 'Para una obra en marcha que necesita operación diaria y evidencia.',
            'modulos' => ['abasto', 'campo', 'documentos'],
            'incluye' => [
                'Todo lo del Nivel 1',
                'Abasto: submittals, materiales y almacén',
                'Campo: reportes, bitácora, minutas, evidencias y RFI',
                'Documentos: planos, versiones, actas y envíos con acuse',
            ],
            'cta' => 'Quiero el Nivel 2',
        ],
        'n3' => [
            'clave' => 'n3',
            'etiqueta' => 'Nivel 3',
            'nombre' => 'Administración Total',
            'precio' => 25900,
            'env' => 'LANDING_NIVEL_3_PRECIO',
            'desde' => false,
            'calcular_lista' => true,
            'destacado' => false,
            'badge' => '',
            'icono' => 'fa-building-shield',
            'lema' => 'Para constructoras que quieren delegar el control completo de una obra.',
            'modulos' => ['abasto', 'campo', 'documentos', 'costos', 'calidad'],
            'incluye' => [
                'Todo lo del Nivel 2',
                'Costos, estimaciones, órdenes de cambio y contratos',
                'Calidad, seguridad, riesgos, punch list y cierre',
                'Control integral de la obra de principio a fin',
            ],
            'cta' => 'Elegir Nivel 3',
        ],
        'n4' => [
            'clave' => 'n4',
            'etiqueta' => 'Nivel 4',
            'nombre' => 'Portafolio',
            'precio' => 39900,
            'env' => 'LANDING_NIVEL_4_PRECIO',
            'desde' => true,
            'calcular_lista' => false,
            'destacado' => false,
            'badge' => '',
            'icono' => 'fa-city',
            'lema' => 'Para constructoras con varias obras en paralelo y reporte consolidado.',
            'modulos' => ['abasto', 'campo', 'documentos', 'costos', 'calidad'],
            'incluye' => [
                'Nivel 3 en tu obra principal',
                'Nivel 1 en dos obras adicionales',
                'Informes consolidados y comité mensual',
                'Obra adicional con Nivel 1: +$7,000/mes + IVA (16%)',
            ],
            'cta' => 'Cotizar portafolio',
        ],
    ];

    /** Módulos adicionales que se suman al Nivel 1 o al Nivel 2. */
    public const MODULOS = [
        'abasto' => [
            'clave' => 'abasto',
            'nombre' => 'Abasto',
            'icono' => 'fa-truck-ramp-box',
            'precio' => 3500,
            'env' => 'LANDING_MOD_ABASTO_PRECIO',
            'horas' => 7,
            'lema' => 'Control de requisiciones, compras, submittals y entregas contra el programa.',
            'herramientas' => [
                'Submittals',
                'Catálogo de materiales',
                'Almacén',
                'Dependencias de materiales',
                'Planificador por material',
            ],
        ],
        'campo' => [
            'clave' => 'campo',
            'nombre' => 'Campo',
            'icono' => 'fa-clipboard-list',
            'precio' => 3500,
            'env' => 'LANDING_MOD_CAMPO_PRECIO',
            'horas' => 7,
            'lema' => 'Bitácora diaria, reportes, minutas, evidencias y pendientes con responsables.',
            'herramientas' => [
                'Reporte diario',
                'Bitácora de obra',
                'Minutas',
                'Evidencias',
                'RFI',
                'Mapa de avance',
                'View360',
            ],
        ],
        'documentos' => [
            'clave' => 'documentos',
            'nombre' => 'Documentos',
            'icono' => 'fa-folder-open',
            'precio' => 2500,
            'env' => 'LANDING_MOD_DOCUMENTOS_PRECIO',
            'horas' => 5,
            'lema' => 'Planos, versiones, actas, tablas y envíos con acuse siempre en orden.',
            'herramientas' => [
                'Archivo del proyecto',
                'Visor de documentos',
                'Editor de gráficos',
                'Símbolos',
                'Redactor',
                'SheetFlow',
                'Unir documentos (PDF)',
                'Comparador',
                'Anotador',
                'Traductor',
                'Envíos con acuse',
            ],
        ],
        'costos' => [
            'clave' => 'costos',
            'nombre' => 'Costos y cambios',
            'icono' => 'fa-sack-dollar',
            'precio' => 6000,
            'env' => 'LANDING_MOD_COSTOS_PRECIO',
            'horas' => 12,
            'lema' => 'Presupuesto, estimaciones, órdenes de cambio, contratos y recursos.',
            'herramientas' => [
                'Costos y presupuesto',
                'Catálogo de conceptos',
                'Estimaciones',
                'Órdenes de cambio',
                'Contratos y fianzas',
                'Subcontratos',
                'Recursos y cuadrillas',
                'Equipo y maquinaria',
            ],
        ],
        'calidad' => [
            'clave' => 'calidad',
            'nombre' => 'Calidad y cierre',
            'icono' => 'fa-clipboard-check',
            'precio' => 4000,
            'env' => 'LANDING_MOD_CALIDAD_PRECIO',
            'horas' => 8,
            'lema' => 'Calidad, seguridad, riesgos y cierre con expediente completo.',
            'herramientas' => [
                'Calidad e inspecciones',
                'Seguridad y permisos',
                'Punch list',
                'Riesgos',
                'Cierre de obra',
            ],
        ],
    ];

    /** Herramientas del servicio núcleo (Nivel 1). */
    public const NUCLEO = [
        'Programa y Gantt',
        'Calendario operativo',
        'Dependencias y ruta crítica',
        'Línea de tiempo activa',
        'Línea de balance',
        'Líneas base',
        'Lookahead 4S',
        'Last Planner',
        'Vplan',
        'MSR · materiales',
        'Curvas de productividad',
        'Salud del proyecto',
    ];

    /** Herramientas de soporte incluidas en todos los niveles. */
    public const TRANSVERSALES = [
        'Tipo de obra y plantillas',
        'Datos de obra',
        'Historial de cambios',
        'Campos personalizados',
        'Plantillas de proyecto',
        'Compartir en solo lectura',
    ];

    /** Precio del diagnóstico de entrada (una vez, acreditable al primer mes). */
    public static function precioDiagnostico(): int
    {
        return self::enteroEnv('LANDING_DIAGNOSTICO_PRECIO', 4900);
    }

    /** Precio por obra adicional con el Nivel 1. */
    public static function precioObraExtra(): int
    {
        return self::enteroEnv('LANDING_OBRA_EXTRA_PRECIO', 7000);
    }

    /** Precio mensual efectivo de un nivel (con override de entorno). */
    public static function precioNivel(string $clave): int
    {
        $n = self::NIVELES[$clave] ?? null;
        return $n ? self::enteroEnv($n['env'], (int)$n['precio']) : 0;
    }

    /** Precio mensual efectivo de un módulo (con override de entorno). */
    public static function precioModulo(string $clave): int
    {
        $m = self::MODULOS[$clave] ?? null;
        return $m ? self::enteroEnv($m['env'], (int)$m['precio']) : 0;
    }

    /** Niveles con precio efectivo, lista de referencia, ahorro, IVA y total. */
    public static function niveles(): array
    {
        $salida = [];
        foreach (self::NIVELES as $clave => $n) {
            $precio = self::precioNivel($clave);
            $lista = null;
            if (!empty($n['calcular_lista'])) {
                $lista = self::precioNivel('n1');
                foreach ($n['modulos'] as $m) {
                    $lista += self::precioModulo($m);
                }
            }
            $salida[$clave] = array_merge($n, [
                'precio' => $precio,
                'precio_lista' => $lista,
                'ahorro' => $lista !== null ? max(0, $lista - $precio) : 0,
                'iva' => self::iva($precio),
                'total_con_iva' => self::totalConIva($precio),
            ]);
        }
        return $salida;
    }

    /** Módulos con precio efectivo, IVA y total. */
    public static function modulos(): array
    {
        $salida = [];
        foreach (self::MODULOS as $clave => $m) {
            $precio = self::precioModulo($clave);
            $salida[$clave] = array_merge($m, [
                'precio' => $precio,
                'iva' => self::iva($precio),
                'total_con_iva' => self::totalConIva($precio),
            ]);
        }
        return $salida;
    }

    /** Nivel individual con datos efectivos. */
    public static function nivel(string $clave): array
    {
        $niveles = self::niveles();
        return $niveles[$clave] ?? $niveles['n1'];
    }

    /** Módulo individual con datos efectivos. */
    public static function modulo(string $clave): array
    {
        $modulos = self::modulos();
        return $modulos[$clave] ?? $modulos['abasto'];
    }

    /** Etiqueta que usa el formulario de contacto para cada nivel. */
    public static function etiquetaNivel(string $clave): string
    {
        $n = self::NIVELES[$clave] ?? self::NIVELES['n1'];
        return $n['etiqueta'] . ' · ' . $n['nombre'];
    }

    /** IVA (16%) de un monto entero en pesos. */
    public static function iva(int $monto): int
    {
        return (int)round($monto * self::IVA);
    }

    /** Total con IVA de un monto entero en pesos. */
    public static function totalConIva(int $monto): int
    {
        return $monto + self::iva($monto);
    }

    /** Monto en pesos: $10,000. */
    public static function mxn(int $monto): string
    {
        return '$' . number_format($monto, 0, '.', ',');
    }

    /** Precio del diagnóstico con IVA y total. */
    public static function diagnostico(): array
    {
        $precio = self::precioDiagnostico();
        return [
            'precio' => $precio,
            'iva' => self::iva($precio),
            'total_con_iva' => self::totalConIva($precio),
        ];
    }

    /**
     * Todas las herramientas del catálogo público asignadas a núcleo,
     * transversales o un módulo. Sirve para pintar la oferta y para la prueba
     * que garantiza que ninguna de las 54 quede huérfana.
     */
    public static function herramientasAsignadas(): array
    {
        $asignadas = [];
        foreach (self::NUCLEO as $nombre) {
            $asignadas[$nombre] = 'nucleo';
        }
        foreach (self::TRANSVERSALES as $nombre) {
            $asignadas[$nombre] = 'transversal';
        }
        foreach (self::MODULOS as $clave => $modulo) {
            foreach ($modulo['herramientas'] as $nombre) {
                $asignadas[$nombre] = $clave;
            }
        }
        return $asignadas;
    }

    /** Entero positivo desde entorno; si no existe o es inválido, el valor por defecto. */
    private static function enteroEnv(string $variable, int $defecto): int
    {
        $valor = getenv($variable);
        if ($valor === false || $valor === '') {
            $valor = $_ENV[$variable] ?? '';
        }
        $n = (int)preg_replace('/[^0-9]/', '', (string)$valor);
        return $n > 0 ? $n : $defecto;
    }
}
