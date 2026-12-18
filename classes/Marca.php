<?php

namespace Classes;

use Model\Proyecto;
use Classes\Exportadores\MsrPdfExporter;

/**
 * Marca del cliente (Fase 4.4): logo, nombre y dos colores del proyecto que se aplican a los PDF
 * y hojas de cálculo de reportes. Los exportadores pasan `'marca' => $proyecto` y
 * `'marca_herramienta' => '<clave>'` a Pdf::generar/preparar, o llaman a Marca::aplicarHoja()
 * antes de guardar un libro de PhpSpreadsheet.
 * El alcance se guarda por proyecto en proyectos.marca_alcance_json: formatos y herramientas
 * elegidos en /marca. Sin configuración (NULL) conserva el comportamiento histórico: PDF en las
 * herramientas que ya lo usaban.
 */
class Marca
{
    use AccesoDb;

    public const COLOR_DEFECTO = '#ff5a1f';
    public const COLOR2_DEFECTO = '#1f2a44';

    /** Formatos en los que se puede aplicar la marca */
    public const FORMATOS = [
        'pdf' => 'PDF',
        'hoja' => 'Excel / LibreOffice (.xlsx, .ods)',
    ];

    public const GRUPOS = [
        'planeacion' => 'Planeación',
        'campo' => 'Campo y seguimiento',
        'costos' => 'Costos y cierre',
        'documentos' => 'Documentos y diseño',
        'ia' => 'Inteligencia artificial',
    ];

    /**
     * Herramientas con salida PDF y/o hoja de cálculo propia.
     * clave => [nombre, grupo, formatos compatibles]
     */
    public const HERRAMIENTAS = [
        'programa' => ['nombre' => 'Programa de obra', 'grupo' => 'planeacion', 'formatos' => ['pdf']],
        'lineatiempo' => ['nombre' => 'Línea de tiempo activa', 'grupo' => 'planeacion', 'formatos' => ['pdf', 'hoja']],
        'lookahead' => ['nombre' => 'Lookahead (4WLA)', 'grupo' => 'planeacion', 'formatos' => ['pdf', 'hoja']],
        'lastplanner' => ['nombre' => 'Last Planner', 'grupo' => 'planeacion', 'formatos' => ['pdf']],
        'curvas' => ['nombre' => 'Curvas de productividad', 'grupo' => 'planeacion', 'formatos' => ['pdf', 'hoja']],
        'msr' => ['nombre' => 'MSR · Materiales', 'grupo' => 'planeacion', 'formatos' => ['pdf', 'hoja']],
        'cambios' => ['nombre' => 'Líneas base y órdenes de cambio', 'grupo' => 'planeacion', 'formatos' => ['pdf', 'hoja']],
        'vplan' => ['nombre' => 'Vplan', 'grupo' => 'planeacion', 'formatos' => ['pdf']],

        'reportes' => ['nombre' => 'Reportes diarios', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'bitacora' => ['nombre' => 'Bitácora de obra', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'minutas' => ['nombre' => 'Minutas', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'submittals' => ['nombre' => 'Submittals', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'evidencias' => ['nombre' => 'Evidencias fotográficas', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'punch' => ['nombre' => 'Punch list', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'seguridad' => ['nombre' => 'Seguridad y permisos', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'calidad' => ['nombre' => 'Calidad e inspecciones', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'riesgos' => ['nombre' => 'Riesgos', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'subcontratos' => ['nombre' => 'Subcontratos', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'transmittals' => ['nombre' => 'Envíos y acuses', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'rfi' => ['nombre' => 'RFI · Solicitudes de información', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'materiales' => ['nombre' => 'Catálogo de materiales', 'grupo' => 'campo', 'formatos' => ['pdf', 'hoja']],
        'hallazgos' => ['nombre' => 'Revisión de datos / Hallazgos', 'grupo' => 'campo', 'formatos' => ['pdf', 'hoja']],
        'historial' => ['nombre' => 'Historial de cambios', 'grupo' => 'campo', 'formatos' => ['pdf']],
        'programador' => ['nombre' => 'Programador de actividades', 'grupo' => 'planeacion', 'formatos' => ['pdf', 'hoja']],

        'informes' => ['nombre' => 'Informes de IA', 'grupo' => 'ia', 'formatos' => ['pdf']],
        'centro-ia' => ['nombre' => 'Centro de IA / Auditoría', 'grupo' => 'ia', 'formatos' => ['pdf', 'hoja']],

        'conceptos' => ['nombre' => 'Presupuesto / Catálogo de conceptos', 'grupo' => 'costos', 'formatos' => ['pdf', 'hoja']],
        'estimaciones' => ['nombre' => 'Estimaciones', 'grupo' => 'costos', 'formatos' => ['pdf']],
        'cierre' => ['nombre' => 'Cierre de obra', 'grupo' => 'costos', 'formatos' => ['pdf']],
        'portafolio' => ['nombre' => 'Tablero de portafolio', 'grupo' => 'costos', 'formatos' => ['pdf', 'hoja']],

        'redactor' => ['nombre' => 'Redactor', 'grupo' => 'documentos', 'formatos' => ['pdf']],
        'sheetflow' => ['nombre' => 'SheetFlow', 'grupo' => 'documentos', 'formatos' => ['pdf', 'hoja']],
        'graficos' => ['nombre' => 'Editor y símbolos', 'grupo' => 'documentos', 'formatos' => ['pdf']],
        'anotador' => ['nombre' => 'Anotador de planos', 'grupo' => 'documentos', 'formatos' => ['pdf']],
    ];

    /** Comportamiento histórico cuando el proyecto aún no guarda alcance */
    public const FORMATOS_DEFECTO = ['pdf'];
    public const HERRAMIENTAS_DEFECTO = [
        'programa', 'lineatiempo', 'lookahead', 'lastplanner', 'curvas', 'msr', 'cambios',
        'reportes', 'bitacora', 'minutas', 'submittals', 'rfi', 'punch', 'informes', 'seguridad',
        'riesgos', 'subcontratos', 'transmittals', 'calidad', 'estimaciones', 'hallazgos',
        'conceptos', 'materiales', 'evidencias',
    ];

    public static function colorValido(?string $c): ?string
    {
        return $c !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : null;
    }

    /**
     * Marca vigente del proyecto (o de su organización) o null si está apagada o sin migración.
     * No tiene en cuenta el alcance: para decidir si una exportación lleva marca usa para()/permitida().
     */
    public static function de(Proyecto $p): ?array
    {
        if (!(int)($p->marca_activa ?? 0)) {
            $f = self::filas('SELECT marca_activa, marca_nombre, marca_logo, marca_color, marca_color2 FROM proyectos WHERE id = ' . (int)$p->id)[0] ?? null;
            if ($f && (int)$f['marca_activa']) {
                return [
                    'nombre' => (string)$f['marca_nombre'], 'logo' => (string)$f['marca_logo'],
                    'color' => self::colorValido($f['marca_color']) ?? self::COLOR_DEFECTO,
                    'color2' => self::colorValido($f['marca_color2']) ?? self::COLOR2_DEFECTO,
                ];
            }
            // Sin marca propia activa: se hereda la de la organización.
            try {
                $org = \Model\Organizacion::deUsuario((int)$p->usuario_id);
                if ($org && (int)$org->marca_activa) {
                    return [
                        'nombre' => (string)$org->marca_nombre, 'logo' => (string)$org->marca_logo,
                        'color' => self::colorValido($org->marca_color) ?? self::COLOR_DEFECTO,
                        'color2' => self::colorValido($org->marca_color2) ?? self::COLOR2_DEFECTO,
                    ];
                }
            } catch (\Throwable $e) {
            }
            return null;
        }
        $f = ['marca_nombre' => $p->marca_nombre ?? '', 'marca_logo' => $p->marca_logo ?? '', 'marca_color' => $p->marca_color ?? '', 'marca_color2' => $p->marca_color2 ?? ''];
        return [
            'nombre' => (string)$f['marca_nombre'], 'logo' => (string)$f['marca_logo'],
            'color' => self::colorValido($f['marca_color']) ?? self::COLOR_DEFECTO, 'color2' => self::colorValido($f['marca_color2']) ?? self::COLOR2_DEFECTO,
        ];
    }

    /** Valores guardados aunque la marca esté apagada (para el formulario), incluido el alcance */
    public static function configuracion(Proyecto $p): array
    {
        $f = self::filas('SELECT marca_activa, marca_nombre, marca_logo, marca_color, marca_color2, marca_alcance_json FROM proyectos WHERE id = ' . (int)$p->id)[0] ?? null;
        $alcance = self::alcance($p);
        return [
            'disponible' => $f !== null, 'activa' => (bool)($f['marca_activa'] ?? 0), 'nombre' => (string)($f['marca_nombre'] ?? ''), 'logo' => (string)($f['marca_logo'] ?? ''),
            'color' => self::colorValido($f['marca_color'] ?? null) ?? self::COLOR_DEFECTO, 'color2' => self::colorValido($f['marca_color2'] ?? null) ?? self::COLOR2_DEFECTO,
            'formatos' => $alcance['formatos'], 'herramientas' => $alcance['herramientas'],
        ];
    }

    /** Alcance efectivo de la marca: formatos y herramientas seleccionados (o los históricos por defecto) */
    public static function alcance(Proyecto $p): array
    {
        $json = property_exists($p, 'marca_alcance_json') ? $p->marca_alcance_json : null;
        if ($json === null) {
            $fila = self::filas('SELECT marca_alcance_json FROM proyectos WHERE id = ' . (int)$p->id)[0] ?? null;
            $json = $fila['marca_alcance_json'] ?? null;
        }
        $d = is_string($json) && $json !== '' ? json_decode($json, true) : null;
        if (!is_array($d)) {
            return ['formatos' => self::FORMATOS_DEFECTO, 'herramientas' => self::HERRAMIENTAS_DEFECTO];
        }
        return [
            'formatos' => array_values(array_intersect(array_keys(self::FORMATOS), array_map('strval', (array)($d['formatos'] ?? [])))),
            'herramientas' => array_values(array_intersect(array_keys(self::HERRAMIENTAS), array_map('strval', (array)($d['herramientas'] ?? [])))),
        ];
    }

    /** Valida las casillas enviadas desde /marca y devuelve el alcance limpio */
    public static function limpiarAlcance($formatos, $herramientas): array
    {
        return [
            'formatos' => array_values(array_intersect(array_keys(self::FORMATOS), array_map('strval', (array)$formatos))),
            'herramientas' => array_values(array_intersect(array_keys(self::HERRAMIENTAS), array_map('strval', (array)$herramientas))),
        ];
    }

    /** Catálogo agrupado para pintar las casillas de /marca */
    public static function catalogo(): array
    {
        $out = [];
        foreach (self::GRUPOS as $gk => $gn) $out[$gk] = ['nombre' => $gn, 'herramientas' => []];
        foreach (self::HERRAMIENTAS as $k => $h) $out[$h['grupo']]['herramientas'][$k] = $h;
        return $out;
    }

    /** Marca aplicable a una herramienta y formato concretos, o null si no aplica */
    public static function para(Proyecto $p, string $herramienta, string $formato = 'pdf'): ?array
    {
        if (!isset(self::HERRAMIENTAS[$herramienta]) || !in_array($formato, self::HERRAMIENTAS[$herramienta]['formatos'], true)) return null;
        $m = self::de($p);
        if (!$m) return null;
        $alcance = self::alcance($p);
        if (!in_array($formato, $alcance['formatos'], true) || !in_array($herramienta, $alcance['herramientas'], true)) return null;
        return $m;
    }

    public static function permitida(Proyecto $p, string $herramienta, string $formato = 'pdf'): bool
    {
        return self::para($p, $herramienta, $formato) !== null;
    }

    /**
     * Guarda la marca. $logo: nombre de archivo nuevo, '' para quitarlo, null para dejar el que hay.
     * $formatos/$herramientas: null = no tocar el alcance guardado; arreglos (aunque estén vacíos) = guardarlo.
     */
    public static function guardar(int $pid, bool $activa, string $nombre, string $color, string $color2, ?string $logo, ?array $formatos = null, ?array $herramientas = null): bool
    {
        $nombre = mb_substr(trim(strip_tags($nombre)), 0, 150);
        $color = self::colorValido($color) ?? self::COLOR_DEFECTO;
        $color2 = self::colorValido($color2) ?? self::COLOR2_DEFECTO;
        $a = $activa ? 1 : 0;
        $alcanceJson = null;
        if ($formatos !== null || $herramientas !== null) {
            $alcanceJson = json_encode(self::limpiarAlcance($formatos ?? [], $herramientas ?? []), JSON_UNESCAPED_UNICODE);
        }
        try {
            return (bool)HistorialCambios::escribir('proyectos', 'modificado', (int)$pid, function () use ($a, $nombre, $color, $color2, $logo, $alcanceJson, $pid) {
                $sets = ['marca_activa = ?', 'marca_nombre = ?', 'marca_color = ?', 'marca_color2 = ?'];
                $tipos = 'isss';
                $vals = [$a, $nombre, $color, $color2];
                if ($logo !== null) {
                    $sets[] = 'marca_logo = ?';
                    $tipos .= 's';
                    $vals[] = $logo === '' ? null : $logo;
                }
                if ($alcanceJson !== null) {
                    $sets[] = 'marca_alcance_json = ?';
                    $tipos .= 's';
                    $vals[] = $alcanceJson;
                }
                $sets[] = 'id = ?';
                $tipos .= 'i';
                $vals[] = $pid;
                $st = self::db()->prepare('UPDATE proyectos SET ' . implode(', ', $sets) . ' WHERE id = ?');
                $refs = [];
                $refs[] = &$tipos;
                foreach ($vals as $k => $v) { $refs[] = &$vals[$k]; }
                call_user_func_array([$st, 'bind_param'], $refs);
                return $st->execute();
            });
        } catch (\Throwable $e) {
            error_log('Marca: ' . $e->getMessage());
            return false;
        }
    }

    /** Blanco o casi negro según el fondo, para que el texto se lea */
    public static function contraste(string $hex): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#111111' : '#ffffff';
    }

    /** Banda de marca (logo + nombre + colores) como HTML con estilos en línea, apta para Dompdf y para la vista previa */
    public static function banda(array $m, string $proyectoNombre = ''): string
    {
        $logo = $m['logo'] !== '' ? MsrPdfExporter::imagenBase64($m['logo'], 'build/img/logos') : null;
        $h = '<div style="margin:0 0 10pt 0;border-bottom:3pt solid ' . $m['color'] . ';padding-bottom:5pt;"><table style="width:100%;border-collapse:collapse"><tr>'
            . '<td style="width:28%;border:0;padding:0;vertical-align:middle">' . ($logo ? '<img src="' . $logo . '" style="max-height:34pt;max-width:130pt">' : '') . '</td>'
            . '<td style="border:0;padding:0;text-align:center;vertical-align:middle;font-size:13pt;font-weight:bold;color:' . $m['color'] . '">' . htmlspecialchars($m['nombre']) . '</td>'
            . '<td style="width:28%;border:0;padding:0;text-align:right;vertical-align:middle;font-size:8pt;color:#555">' . htmlspecialchars($proyectoNombre) . '</td>'
            . '</tr></table></div>'
            . '<div style="height:2pt;background:' . $m['color2'] . ';margin:-8pt 0 10pt 0"></div>';
        return $h;
    }

    /** Estilo que lleva los colores de la marca a títulos y encabezados de tabla */
    public static function css(array $m): string
    {
        return '<style>h1,h2,h3{color:' . $m['color'] . ' !important}table th{background:' . $m['color'] . ' !important;color:' . self::contraste($m['color']) . ' !important}</style>';
    }

    /** Sello discreto para herramientas con diseño propio (Vplan, Editor, Redactor, SheetFlow, Anotador) */
    public static function sello(array $m, string $proyectoNombre = ''): string
    {
        $logo = $m['logo'] !== '' ? MsrPdfExporter::imagenBase64($m['logo'], 'build/img/logos') : null;
        return '<div style="position:fixed;right:8pt;bottom:8pt;z-index:1000;padding:3pt 6pt;background:#ffffff;border-left:3pt solid ' . $m['color'] . ';border-top:1pt solid ' . $m['color2'] . ';font-family:DejaVu Sans,Helvetica,sans-serif;font-size:6.5pt;color:#334155;line-height:1.25">'
            . ($logo ? '<img src="' . $logo . '" style="max-height:12pt;max-width:52pt;vertical-align:middle;margin-right:4pt">' : '')
            . '<strong style="color:' . $m['color'] . ';font-size:8pt">' . htmlspecialchars($m['nombre']) . '</strong>'
            . ($proyectoNombre !== '' ? ' · ' . htmlspecialchars($proyectoNombre) : '')
            . '</div>';
    }

    /** Devuelve el HTML con la marca puesta (banda y colores); si el alcance no permite esta herramienta/formato lo deja igual */
    public static function aplicar(string $html, Proyecto $p, string $herramienta = '', string $formato = 'pdf'): string
    {
        if ($herramienta === '') return $html;
        $m = self::para($p, $herramienta, $formato);
        if (!$m) return $html;
        $estilo = self::css($m);
        $html = stripos($html, '</head>') !== false ? preg_replace('~</head>~i', $estilo . '</head>', $html, 1) : $estilo . $html;
        $banda = self::banda($m, (string)$p->nombre);
        return preg_match('~<body[^>]*>~i', $html) ? preg_replace('~(<body[^>]*>)~i', '$1' . $banda, $html, 1) : $html;
    }

    /** Inserta solo el sello discreto (sin recolorear ni cambiar el diseño del documento) */
    public static function aplicarSello(string $html, Proyecto $p, string $herramienta): string
    {
        $m = self::para($p, $herramienta, 'pdf');
        if (!$m) return $html;
        $sello = self::sello($m, (string)$p->nombre);
        return preg_match('~</body>~i', $html) ? preg_replace('~</body>~i', $sello . '</body>', $html, 1) : $html . $sello;
    }

    /** Aplica la marca a un libro de PhpSpreadsheet (.xlsx / .ods): propiedades, pestaña, encabezado/pie con logo; sin tocar filas ni datos */
    public static function aplicarHoja($libro, Proyecto $p, string $herramienta): void
    {
        $m = self::para($p, $herramienta, 'hoja');
        if (!$m) return;
        self::marcarLibro($libro, $p, $m);
    }

    /** Pinta la marca en un libro ya construido (separado para poder probarlo sin BD) */
    public static function marcarLibro($libro, Proyecto $p, array $m): void
    {
        $hex = ltrim($m['color'], '#');
        $nombre = str_replace(['&', "\r", "\n"], ' ', (string)$m['nombre']);
        $proyecto = str_replace(['&', "\r", "\n"], ' ', (string)$p->nombre);
        $logoRuta = null;
        if ($m['logo'] !== '') {
            $r = __DIR__ . '/../public/build/img/logos/' . basename((string)$m['logo']);
            if (is_file($r)) {
                $ext = strtolower(pathinfo($r, PATHINFO_EXTENSION));
                if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif'], true)) $logoRuta = $r;
            }
        }
        try {
            $props = $libro->getProperties();
            if ($nombre !== '') {
                $props->setCreator($nombre);
                $props->setCompany($nombre);
            }
            $titulo = trim((string)$props->getTitle());
            $props->setTitle(trim($titulo . ($nombre !== '' ? ' · ' . $nombre : ''), ' ·'));
        } catch (\Throwable $e) {
        }
        foreach ($libro->getAllSheets() as $hoja) {
            try {
                $hoja->getTabColor()->setRGB($hex);
                $hf = $hoja->getHeaderFooter();
                $textoIzq = $nombre . ($proyecto !== '' ? ' · ' . $proyecto : '');
                if ($logoRuta) {
                    try {
                        $img = new \PhpOffice\PhpSpreadsheet\Worksheet\HeaderFooterDrawing();
                        $img->setName('Marca')->setPath($logoRuta)->setHeight(24)->setWidth(88);
                        $hf->addImage($img, \PhpOffice\PhpSpreadsheet\Worksheet\HeaderFooter::IMAGE_HEADER_LEFT);
                        $hf->setOddHeader('&L&G&C' . $textoIzq);
                    } catch (\Throwable $e) {
                        $hf->setOddHeader('&L' . $textoIzq);
                    }
                } else {
                    $hf->setOddHeader('&L' . $textoIzq);
                }
                $hf->setOddFooter('&C' . ($nombre !== '' ? $nombre : $proyecto));
            } catch (\Throwable $e) {
            }
        }
    }
}
