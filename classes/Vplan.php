<?php

namespace Classes;

use Model\Partida;
use Model\Proyecto;
use Model\Restriccion;
use Model\Subactividad;
use Model\VplanBloque;
use Model\VplanLamina;

/**
 * Datos de una lámina de Vplan. La lámina es un lienzo de bloques: cada bloque de tareas lista actividades de una o varias
 * partidas (todas o solo algunas), con recovery por actividad, restricciones numeradas en toda la lámina y tablas adicionales.
 */
class Vplan
{
    public static function estado($a): string
    {
        if ($a->status === 'completada' || (int)$a->progreso >= 100) return 'completo';
        return (int)$a->progreso > 0 ? 'proceso' : 'espera';
    }

    /** Color de la partida en el programa de obra (o el azul de referencia) y un color de texto legible sobre él */
    public static function colorTabla(?string $hex): array
    {
        $hex = $hex && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? $hex : '#5b82b4';
        [$r, $g, $b] = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
        $lum = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        return [$hex, $lum > 0.6 ? '#000000' : '#ffffff'];
    }

    /** Texto negro o blanco, el que tenga mejor contraste WCAG sobre $hex (para las celdas de estado) */
    public static function tintaSobre(?string $hex): string
    {
        return Color::tinta($hex);
    }

    /** Versión más oscura de un color #rrggbb (para el borde del rombo de restricciones) */
    public static function oscurecer(?string $hex, float $factor = 0.72): ?string
    {
        return Color::oscurecer($hex, $factor);
    }

    /**
     * Colores de estado que declara una simbología del schedule (COMPLETE, IN PROGRESS, ON HOLD y CONSTRAIN).
     * Se leen de las formas del Editor: primero por los ids de la plantilla estándar (sd4/sd6/sd8/sd10)
     * y, si no están, por la etiqueta de texto y el swatch (rect/diamond) que la acompaña.
     * @param array $shapes Formas de la lámina de la simbología (marcas_json['shapes'])
     * @return array{completo?:string,proceso?:string,espera?:string,restriccion?:string}
     */
    public static function coloresDeSimbologia(array $shapes, float $ancho = 0, float $alto = 0): array
    {
        $porId = ['sd4' => 'completo', 'sd6' => 'proceso', 'sd8' => 'espera', 'sd10' => 'restriccion'];
        $etiquetas = [
            'completo' => ['COMPLETE', 'COMPLETADO', 'TERMINADO'],
            'proceso' => ['IN PROGRESS', 'EN PROCESO', 'EN EJECUCION'],
            'espera' => ['ON HOLD', 'EN ESPERA', 'DETENIDO', 'PAUSADO'],
            'restriccion' => ['CONSTRAIN', 'CONSTRAINT', 'RESTRICCION'],
        ];
        $out = [];
        $formas = [];
        $usados = [];
        foreach ($shapes as $s) {
            if (!is_array($s)) continue;
            $tipo = (string)($s['type'] ?? '');
            if (!in_array($tipo, ['rect', 'diamond', 'ellipse'], true)) continue;
            $w = $tipo === 'ellipse' ? 2 * (float)($s['rx'] ?? 0) : (float)($s['w'] ?? 0);
            $h = $tipo === 'ellipse' ? 2 * (float)($s['ry'] ?? 0) : (float)($s['h'] ?? 0);
            if ($w <= 0 || $h <= 0) continue;
            if ($ancho > 0 && $alto > 0 && $w * $h >= $ancho * $alto * 0.4) continue;   // rectángulo de fondo del lienzo
            $fill = self::colorDeForma($s);
            if ($fill === null) continue;
            $x = (float)($s['x'] ?? 0);
            $y = (float)($s['y'] ?? 0);
            $j = count($formas);
            $formas[] = ['id' => (string)($s['id'] ?? ''), 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'cx' => $x + $w / 2, 'cy' => $y + $h / 2, 'fill' => $fill];
            $claveId = $porId[$formas[$j]['id']] ?? null;
            if ($claveId !== null && !isset($out[$claveId])) {
                $out[$claveId] = $fill;
                $usados[$j] = true;
            }
        }

        foreach ($shapes as $s) {
            if (!is_array($s) || (string)($s['type'] ?? '') !== 'text') continue;
            $texto = self::normalizarEtiqueta((string)($s['text'] ?? ''));
            if ($texto === '') continue;
            $clave = null;
            foreach ($etiquetas as $k => $lista) {
                foreach ($lista as $etq) {
                    if (preg_match('/\b' . preg_quote($etq, '/') . '\b/u', $texto)) { $clave = $k; break 2; }
                }
            }
            if ($clave === null || isset($out[$clave])) continue;
            $tx = (float)($s['x'] ?? 0);
            $ty = (float)($s['y'] ?? 0) + (float)($s['fontSize'] ?? 20) / 2;
            $tolerancia = max(18, (float)($s['fontSize'] ?? 20) * 1.35);
            $mejor = null;
            $mejorPunt = INF;
            foreach ($formas as $j => $f) {
                if (isset($usados[$j])) continue;
                $dy = abs($f['cy'] - $ty);
                if ($dy > $tolerancia) continue;
                $punt = $dy + abs($f['cx'] - $tx) * 0.05;
                if ($punt < $mejorPunt) { $mejorPunt = $punt; $mejor = $j; }
            }
            if ($mejor === null) {   // sin swatch a la misma altura: el último antes del texto
                foreach ($formas as $j => $f) {
                    if (!isset($usados[$j]) && $f['y'] <= $ty && ($mejor === null || $f['y'] > $formas[$mejor]['y'])) $mejor = $j;
                }
            }
            if ($mejor !== null) {
                $out[$clave] = $formas[$mejor]['fill'];
                $usados[$mejor] = true;
            }
        }
        if (!isset($out['restriccion']) && isset($out['espera'])) $out['restriccion'] = $out['espera'];
        return array_filter($out);
    }

    /** Texto normalizado para comparar las etiquetas de una simbología (mayúsculas, sin acentos ni espacios repetidos) */
    private static function normalizarEtiqueta(string $texto): string
    {
        $texto = strtr(mb_strtoupper(trim($texto)), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        return trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
    }

    /** Color #rrggbb efectivo de una forma (respeta fillAlpha/opacidad y lo mezcla con el blanco de la hoja) */
    private static function colorDeForma(array $s): ?string
    {
        $fill = trim((string)($s['fill'] ?? ''));
        if (!preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $fill, $m)) return null;
        $h = $m[1];
        if (strlen($h) === 3) $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        $alfa = max(0, min(100, (int)($s['fillAlpha'] ?? 100))) / 100;
        $alfa *= max(0, min(100, (int)($s['opacity'] ?? 100))) / 100;
        if (strlen($h) === 8) $alfa *= hexdec(substr($h, 6, 2)) / 255;
        if ($alfa <= 0) return null;
        $rgb = [];
        foreach ([0, 2, 4] as $i) $rgb[] = (int)round(hexdec(substr($h, $i, 2)) * $alfa + 255 * (1 - $alfa));
        return sprintf('#%02x%02x%02x', ...$rgb);
    }

    /** Cache por petición: partida => actividades, para no repetir consultas entre bloques */
    private static array $actividadesDe = [];

    private static function actividadesDePartida(Partida $p): array
    {
        return self::$actividadesDe[(int)$p->id] ??= $p->getActividades();
    }

    /** Cache por petición: proyecto => [actividad_id => [Subactividad, …]] */
    private static array $subactividadesDe = [];

    private static function subactividadesDeProyecto(int $proyectoId): array
    {
        return self::$subactividadesDe[$proyectoId] ??= Subactividad::deProyecto($proyectoId);
    }

    /** Fuentes de un bloque de tareas equivalentes a la configuración antigua de la lámina (una partida + selección) */
    public static function fuentesAntiguas(VplanLamina $lamina): ?array
    {
        if (!$lamina->partida_id) return null;
        $sel = $lamina->seleccion();
        return [['partida' => (int)$lamina->partida_id, 'actividades' => $sel ?: null]];
    }

    /**
     * Qué muestra un bloque de tareas: grupos por partida con sus actividades (y, si el bloque lo pide,
     * sus subactividades debajo de cada una). Numeración (SEQ):
     *  - 'continuo' (por defecto): 1..n en el bloque; las subactividades son 4.1, 4.2…
     *  - 'partida': la original de cada actividad dentro de su partida, con un renglón de subtítulo por partida.
     * @return array{grupos: array, subtitulos: bool, titulo: string, color: array, seq: string}
     */
    public static function tareasDeBloque(VplanBloque $b, Proyecto $proyecto): array
    {
        $cfg = $b->config();
        $modo = ($cfg['seq'] ?? 'continuo') === 'partida' ? 'partida' : 'continuo';
        $incluirSub = !empty($cfg['subactividades']);
        $subs = $incluirSub ? self::subactividadesDeProyecto((int)$proyecto->id) : [];
        $grupos = [];
        $vistas = [];
        $n = 0;
        foreach ((array)($cfg['fuentes'] ?? []) as $f) {
            $partida = Partida::find((int)($f['partida'] ?? 0));
            if (!$partida || (int)$partida->proyecto_id !== (int)$proyecto->id) continue;
            $todas = self::actividadesDePartida($partida);
            $sel = isset($f['actividades']) && is_array($f['actividades']) && $f['actividades'] ? array_flip(array_map('intval', $f['actividades'])) : null;
            $tareas = [];
            foreach ($todas as $i => $a) {
                if (($sel && !isset($sel[(int)$a->id])) || isset($vistas[(int)$a->id])) continue;
                $vistas[(int)$a->id] = true;
                $n++;
                $seq = $modo === 'partida' ? $i + 1 : $n;
                $tareas[] = [
                    'actividad' => $a, 'tipo' => 'actividad', 'padre' => null,
                    'con_sub' => !empty($subs[(int)$a->id]), 'seq' => $seq, 'estado' => self::estado($a),
                ];
                if (!$incluirSub) continue;
                foreach ($subs[(int)$a->id] ?? [] as $j => $s) {
                    $tareas[] = [
                        'actividad' => $s, 'tipo' => 'subactividad', 'padre' => $a,
                        'con_sub' => false, 'seq' => $seq . '.' . ($j + 1), 'estado' => self::estado($s),
                    ];
                }
            }
            if (!$tareas) continue;
            $grupos[] = ['partida' => $partida, 'tareas' => $tareas];
        }
        $titulo = trim((string)($cfg['titulo'] ?? ''));
        if ($titulo === '') $titulo = implode(' / ', array_map(fn($g) => $g['partida']->nombre, $grupos));
        $color = trim((string)($cfg['color'] ?? ''));
        return [
            'grupos' => $grupos, 'subtitulos' => $modo === 'partida' && count($grupos) > 1, 'seq' => $modo,
            'titulo' => mb_strtoupper($titulo),
            'color' => self::colorTabla($color !== '' ? $color : ($grupos ? $grupos[0]['partida']->color_bg : null)),
        ];
    }

    /**
     * Restricciones activas de esas actividades, numeradas 1..n en el orden recibido.
     * @return array{lista: array, porAct: array}
     */
    public static function restriccionesDe(array $idsActividad): array
    {
        $ids = array_values(array_unique(array_map('intval', $idsActividad)));
        if (!$ids) return ['lista' => [], 'porAct' => []];
        $filas = [];
        foreach (Restriccion::consultarSQL("SELECT r.* FROM restricciones r WHERE r.actividad_id IN (" . implode(',', $ids) . ") AND r.estado = 'activa' ORDER BY r.id") as $r) {
            $filas[(int)$r->actividad_id][] = $r;
        }
        $lista = [];
        $porAct = [];
        $n = 0;
        foreach ($ids as $id) {
            foreach ($filas[$id] ?? [] as $r) {
                $n++;
                $porAct[$id][] = $n;
                $lista[] = ['n' => $n, 'descripcion' => trim((string)$r->descripcion) ?: (trim((string)$r->codigo) ?: 'Restricción')];
            }
        }
        return ['lista' => $lista, 'porAct' => $porAct];
    }

    /**
     * Restricciones activas de las actividades y subactividades de la lámina, numeradas 1..n en el
     * orden en que se leen las filas. $nodos = ['a12', 's34', …] (a = actividad, s = subactividad).
     * @return array{lista: array, porNodo: array<string,int[]>}
     */
    public static function restriccionesDeNodos(int $proyectoId, array $nodos): array
    {
        $idsAct = [];
        $idsSub = [];
        foreach ($nodos as $nodo) {
            $nodo = (string)$nodo;
            $id = (int)substr($nodo, 1);
            if ($id <= 0) continue;
            if ($nodo[0] === 's') $idsSub[$id] = true; else $idsAct[$id] = true;
        }

        $porAct = [];
        if ($idsAct) {
            foreach (Restriccion::consultarSQL("SELECT r.* FROM restricciones r WHERE r.actividad_id IN (" . implode(',', array_keys($idsAct)) . ") AND r.estado = 'activa' ORDER BY r.id") as $r) {
                $porAct[(int)$r->actividad_id][] = $r;
            }
        }
        $porSub = [];
        if ($idsSub) {
            foreach (Restriccion::activasSubactividadesPorProyecto($proyectoId) as $sid => $lista) {
                if (isset($idsSub[(int)$sid])) $porSub[(int)$sid] = $lista;
            }
        }

        $lista = [];
        $porNodo = [];
        $vistos = [];
        $n = 0;
        foreach ($nodos as $nodo) {
            $nodo = (string)$nodo;
            if (isset($vistos[$nodo])) continue;   // la misma tarea puede salir en dos bloques
            $vistos[$nodo] = true;
            $id = (int)substr($nodo, 1);
            $rest = $nodo[0] === 's' ? ($porSub[$id] ?? []) : ($porAct[$id] ?? []);
            foreach ($rest as $r) {
                $n++;
                $porNodo[$nodo][] = $n;
                $lista[] = ['n' => $n, 'descripcion' => trim((string)$r->descripcion) ?: (trim((string)$r->codigo) ?: 'Restricción')];
            }
        }
        return ['lista' => $lista, 'porNodo' => $porNodo];
    }

    /** Bloques de tareas ordenados como se leen en la hoja (arriba→abajo, izquierda→derecha) */
    private static function tareasEnOrden(array $bloques): array
    {
        $bt = array_values(array_filter($bloques, fn($b) => $b->tipo === 'tareas' && empty($b->config()['oculto'])));   // un bloque oculto no cuenta (ni numera restricciones)
        usort($bt, fn($a, $b) => [round((float)$a->y, 1), (float)$a->x] <=> [round((float)$b->y, 1), (float)$b->x]);
        return $bt;
    }

    /**
     * Si las actividades de la lámina tienen restricciones activas, agrega por defecto la tabla de
     * restricciones a la lámina (una sola vez: si luego se quita a mano, no se vuelve a agregar).
     * Lo decide el sistema al abrir la lámina, así que no se anota en el historial de cambios.
     */
    public static function asegurarRestricciones(VplanLamina $lamina, Proyecto $proyecto): void
    {
        HistorialCambios::silenciar(function () use ($lamina, $proyecto) {
            if ((int)$lamina->restr_auto === 1 || !$lamina->id) return;
            $nodos = [];
            foreach (self::tareasEnOrden($lamina->bloques()) as $b) {
                foreach (self::tareasDeBloque($b, $proyecto)['grupos'] as $g) {
                    foreach ($g['tareas'] as $t) $nodos[] = (($t['tipo'] ?? 'actividad') === 'subactividad' ? 's' : 'a') . (int)$t['actividad']->id;
                }
            }
            if (!self::restriccionesDeNodos((int)$proyecto->id, $nodos)['lista']) return;   // sin restricciones todavía: se vuelve a evaluar en la siguiente visita

            // Si la lámina ya tiene una tabla de restricciones (p. ej. con renglones manuales), no se duplica;
            // si no, se crea una propia de la lámina para que los renglones manuales no se compartan con otras láminas.
            foreach ($lamina->tablas() as $t) {
                if ($t->tipo === 'restricciones') {
                    $lamina->restr_auto = 1;
                    $lamina->guardar();
                    return;
                }
            }
            $tabla = new \Model\VplanTabla(['proyecto_id' => $proyecto->id, 'titulo' => 'RESTRICCIONES', 'nombre_interno' => 'Restricciones · ' . $lamina->titulo, 'tipo' => 'restricciones']);
            $tabla->id = $tabla->guardar()['id'];
            $lamina->agregarTabla((int)$tabla->id);
            $lamina->restr_auto = 1;
            $lamina->guardar();
        });
    }

    public static function textoFecha(?string $fecha = null): string
    {
        $meses = ['', 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SEPTIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];
        $base = $fecha && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : date('Y-m-d');
        return $meses[(int)date('n', strtotime($base))] . ' | ' . date('d', strtotime($base)) . ' | ' . date('Y', strtotime($base));
    }

    /** Filas [etiqueta, valor] de un cajetín (0 = el estándar) con sus variables resueltas para esta lámina, y su forma */
    public static function cajetinDeBloque(VplanBloque $b, VplanLamina $lamina, Proyecto $proyecto): array
    {
        $id = (int)($b->config()['cajetin_id'] ?? 0);
        $c = null;
        foreach (\Model\Cajetin::paraEditor((int)$proyecto->id) as $x) if ((int)$x['id'] === $id) { $c = $x; break; }
        $c ??= \Model\Cajetin::paraEditor((int)$proyecto->id)[0];
        $ctx = new EstampaContexto($proyecto, $lamina);   // todas las variables del catálogo ({proyecto}, {titulo}, {fecha}, {avance_real}…)
        $val = fn($t) => Estampas::texto((string)$t, $ctx);
        return ['banda' => $c['orientacion'] === 'banda', 'filas' => array_map(fn($f) => [$val($f[0]), $val($f[1])], $c['filas'])];
    }

    /** Opciones de contexto de un bloque de estampa: fecha de corte fija, la de la exportación o la de hoy; actividad de las etiquetas «de la actividad del bloque» */
    public static function opcionesEstampa(array $cfg, ?string $fecha = null): array
    {
        $corte = ($cfg['fecha_modo'] ?? '') === 'fija' ? (string)($cfg['fecha'] ?? '') : (string)($fecha ?? '');
        return ['corte' => $corte, 'fecha' => (string)($fecha ?? ''), 'actividad' => (int)($cfg['actividad_id'] ?? 0),
            'atributos' => is_array($cfg['estampa_atributos'] ?? null) ? $cfg['estampa_atributos'] : []];
    }

    /** Textos que se calculan solos si el bloque no trae uno propio */
    public static function textoDeBloque(VplanBloque $b, VplanLamina $lamina, Proyecto $proyecto, ?string $fecha = null): string
    {
        $c = $b->config();
        $propio = trim((string)($c['texto'] ?? ''));
        return match ($b->tipo) {
            'titulo' => $propio !== '' ? $propio : ($proyecto->codigo ?: $proyecto->nombre) . "\n" . mb_strtoupper((string)$lamina->titulo),
            'supervisor' => $propio !== '' ? $propio : ($lamina->supervisor ? 'SUPERVISOR: ' . $lamina->supervisor : ''),
            'fecha' => $propio !== '' ? $propio : 'UPDATED: ' . self::textoFecha($fecha),
            default => $propio,
        };
    }

    /**
     * Todo lo que necesitan las vistas, el editor de marcas y el PDF.
     * $bloques permite calcular con un diseño aún no guardado (se usa al crear el diseño por defecto).
     */
    /** Encabezado de la columna de recovery n: RECOVERY, RECOVERY 02, RECOVERY 03… */
    public static function etiquetaRecovery(int $n): string
    {
        return $n <= 1 ? 'RECOVERY' : 'RECOVERY ' . str_pad((string)$n, 2, '0', STR_PAD_LEFT);
    }

    public static function datos(VplanLamina $lamina, Proyecto $proyecto, ?array $bloques = null): array
    {
        $bloques ??= $lamina->bloques();
        try { $lamina->sincronizarImagenes($bloques); } catch (\Throwable $e) { error_log('Vplan imágenes vinculadas: ' . $e->getMessage()); }
        $partida = $lamina->partida_id ? Partida::find($lamina->partida_id) : null;
        if ($partida && (int)$partida->proyecto_id !== (int)$proyecto->id) $partida = null;
        $rec = $lamina->recovery();
        $textos = $lamina->textosColumnas();

        // Qué muestra cada bloque de tareas y, con todo junto, las restricciones numeradas de la lámina
        $bt = self::tareasEnOrden($bloques);
        $base = [];
        $nodos = [];
        foreach ($bt as $b) {
            $base[spl_object_id($b)] = self::tareasDeBloque($b, $proyecto);
            foreach ($base[spl_object_id($b)]['grupos'] as $g) {
                foreach ($g['tareas'] as $t) $nodos[] = (($t['tipo'] ?? 'actividad') === 'subactividad' ? 's' : 'a') . (int)$t['actividad']->id;
            }
        }
        ['lista' => $listaRestr, 'porNodo' => $numPorNodo] = self::restriccionesDeNodos((int)$proyecto->id, $nodos);

        $nRec = max(0, min(VplanLamina::MAX_RECOVERY, (int)$lamina->recovery_n));
        $hash = [];
        $tareas = [];       // todas las actividades de la lámina, una vez (para el editor de marcas)
        $porBloque = [];
        foreach ($bt as $b) {
            $td = $base[spl_object_id($b)];
            foreach ($td['grupos'] as &$g) {
                foreach ($g['tareas'] as &$t) {
                    $a = $t['actividad'];
                    $esSub = ($t['tipo'] ?? 'actividad') === 'subactividad';
                    $nodo = ($esSub ? 's' : 'a') . (int)$a->id;
                    $r = $esSub ? [] : ($rec[(int)$a->id] ?? []);
                    // Las subactividades tienen su propio par de recuperación (rec_inicio/rec_fin) en el programa;
                    // el recovery por lámina con varias columnas sigue siendo de la actividad.
                    $recTarea = $esSub
                        ? array_map(fn($n) => ['inicio' => $n === 1 ? ($a->rec_inicio ?? null) : null, 'fin' => $n === 1 ? ($a->rec_fin ?? null) : null], $nRec ? range(1, $nRec) : [])
                        : array_map(fn($n) => ['inicio' => $r[$n]['inicio'] ?? null, 'fin' => $r[$n]['fin'] ?? null], $nRec ? range(1, $nRec) : []);
                    $t += [
                        'rec' => $recTarea,
                        'textos' => $esSub ? [] : ($textos[(int)$a->id] ?? []),
                        'restricciones' => $numPorNodo[$nodo] ?? [],
                    ];
                    if (!$esSub && !isset($tareas[(int)$a->id])) $tareas[(int)$a->id] = $t;
                    $hash[] = ($esSub ? 's' : 'a') . (int)$a->id . ':' . $a->progreso . ':' . $a->status;
                }
                unset($t);
            }
            unset($g);
            $porBloque[spl_object_id($b)] = $td;
        }

        $tablas = [];
        $tablasPorId = [];
        foreach ($lamina->tablas() as $t) {
            $filas = $t->filas();
            if ($t->tipo === 'restricciones') {
                $n = count($listaRestr);
                $filas = array_merge($listaRestr, array_map(function ($f, $i) use (&$n) {
                    return ['n' => ++$n, 'descripcion' => $f['descripcion'] ?? '', '_i' => $i];
                }, $filas, array_keys($filas)));
            } else {
                foreach ($filas as $i => &$f) { $f['n'] = $i + 1; $f['_i'] = $i; }
                unset($f);
            }
            if ($t->esMateriales() && ($h = $t->hoja())) {   // color de la marca en el renglón que le corresponde
                $ids = \Classes\Sheetflow::matriz($h)['meta']['materiales']['ids'] ?? [];
                $colores = \Classes\MaterialesLamina::coloresDeMarcas($lamina->marcas_json);
                foreach ($filas as $i => &$f) {
                    $k = (string)($ids[$i] ?? '');
                    if ($k !== '' && !empty($colores[$k])) $f['s0'] = 'border-left:4px solid ' . $colores[$k] . ';';
                }
                unset($f);
            }
            $tablas[] = $tablasPorId[(int)$t->id] = ['tabla' => $t, 'campos' => $t->campos(), 'filas' => $filas, 'base' => $t->tipo === 'restricciones' ? count($listaRestr) : 0];
        }

        $primero = $bt ? $porBloque[spl_object_id($bt[0])] : null;
        return [
            'partida' => $partida, 'bloques' => $bloques, 'porBloque' => $porBloque, 'tareas' => array_values($tareas),
            'nRec' => $nRec, 'restricciones' => $listaRestr,
            'tablas' => $tablas, 'tablasPorId' => $tablasPorId, 'hash' => md5(implode('|', $hash)),
            'colorTabla' => $primero ? $primero['color'] : self::colorTabla($partida ? $partida->color_bg : null),
        ];
    }
}
