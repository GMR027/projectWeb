<?php

namespace Classes\Exportadores;

use Classes\DependenciasMateriales;
use Classes\Pdf;

/**
 * Reporte PDF de dependencias de materiales:
 * - Portada: resumen, KPIs, leyenda y cadenas incluidas.
 * - Mapa de nodos por cadena y nivel semántico (todos los nodos juntos, con conectores).
 * - Detalle por nivel (necesita antes / lo necesitan después / actividades).
 * - Anexo de relaciones.
 * Formato tabloid horizontal (11 × 17") con geometría en puntos compatible con Dompdf.
 */
class DependenciasMaterialesPdfExporter extends BaseExporter
{
    private const MAP_W = 1188.0;   // ancho útil de la hoja tabloid horizontal (1224 - 2×18 pt)
    private const MAP_Y = 62.0;     // altura reservada a la cabecera de cada hoja
    private const MAP_H = 650.0;    // deja 40 pt inferiores para la ruta principal
    private const GAP_Y = 4.0;
    private const MAX_POR_COLUMNA = 24;   // filas máximas por columna de nivel antes de partirla

    private array $filtros = [];
    private static array $miniCache = [];

    public function setFiltros(array $filtros): self
    {
        $this->filtros = $filtros;
        return $this;
    }

    /** Color estable y distinto por relación (misma regla HSL que la pantalla). */
    public static function colorRelacion(array $r, int $indice = 0): string
    {
        $raw = (int)($r['id'] ?? 0);
        $seed = $raw > 0 ? $raw : $indice + 1;
        $h = fmod($seed * 137.508 + 11, 360);
        if ($h < 0) $h += 360;
        $sat = 62 + ($seed % 3) * 6;
        $luz = 43 + ($seed % 4) * 2.5;
        return self::hslHex((float)$h, (float)$sat, (float)$luz);
    }

    /** Mezcla un color HEX con blanco (alpha = proporción del color original). */
    public static function mezclarHex(string $hex, float $alpha, string $base = '#ffffff'): string
    {
        $hex = ltrim($hex, '#');
        $base = ltrim($base, '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) $hex = '64748b';
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $base)) $base = 'ffffff';
        $alpha = max(0.0, min(1.0, $alpha));
        $out = '#';
        for ($i = 0; $i < 3; $i++) {
            $a = hexdec(substr($hex, $i * 2, 2));
            $b = hexdec(substr($base, $i * 2, 2));
            $out .= str_pad(dechex((int)round($a * $alpha + $b * (1 - $alpha))), 2, '0', STR_PAD_LEFT);
        }
        return $out;
    }

    private static function hslHex(float $h, float $s, float $l): string
    {
        $h = fmod($h, 360.0); if ($h < 0) $h += 360.0;
        $s = max(0.0, min(100.0, $s)) / 100.0;
        $l = max(0.0, min(100.0, $l)) / 100.0;
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60.0, 2) - 1));
        $m = $l - $c / 2;
        $r = $g = $b = 0.0;
        if ($h < 60) { $r = $c; $g = $x; }
        elseif ($h < 120) { $r = $x; $g = $c; }
        elseif ($h < 180) { $g = $c; $b = $x; }
        elseif ($h < 240) { $g = $x; $b = $c; }
        elseif ($h < 300) { $r = $x; $b = $c; }
        else { $r = $c; $b = $x; }
        return sprintf('#%02x%02x%02x', (int)round(($r + $m) * 255), (int)round(($g + $m) * 255), (int)round(($b + $m) * 255));
    }

    /** Miniatura cuadrada (JPEG en base64) de la foto de un material para el PDF; cachea por archivo. */
    public static function miniaturaBase64(?string $archivo, int $size = 56): ?string
    {
        $archivo = trim((string)$archivo);
        if ($archivo === '') return null;
        $size = max(16, min(160, $size));
        $key = $archivo . '|' . $size;
        if (array_key_exists($key, self::$miniCache)) return self::$miniCache[$key];
        $ruta = __DIR__ . '/../../public/uploads/materiales/' . basename($archivo);
        if (!is_file($ruta)) return self::$miniCache[$key] = null;
        $raw = @file_get_contents($ruta);
        $src = $raw !== false && function_exists('imagecreatefromstring') ? @imagecreatefromstring($raw) : null;
        if (!$src) {
            $info = @getimagesize($ruta);
            $mime = $info ? (string)($info['mime'] ?? '') : '';
            if (in_array($mime, ['image/jpeg', 'image/png', 'image/gif'], true)) {
                return self::$miniCache[$key] = 'data:' . $mime . ';base64,' . base64_encode((string)$raw);
            }
            return self::$miniCache[$key] = null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $dst = imagecreatetruecolor($size, $size);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        $lado = max(1, min($w, $h));
        $sx = (int)(($w - $lado) / 2);
        $sy = (int)(($h - $lado) / 2);
        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $size, $size, $lado, $lado);
        ob_start();
        imagejpeg($dst, null, 78);
        $jpg = (string)ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);
        return self::$miniCache[$key] = 'data:image/jpeg;base64,' . base64_encode($jpg);
    }

    public function generar(string $nombreBase): string
    {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        $datos = DependenciasMateriales::datos($this->proyecto);
        if (!$datos['materiales']) throw new \Exception('El proyecto no tiene materiales para exportar.');

        $filtros = $this->normalizarFiltros();
        $vistaSnap = $this->decodificarVistaMapa($filtros['vista_mapa'], $datos, (int)$filtros['enfocar_material']);
        $vista = $vistaSnap
            ? ['materiales' => $vistaSnap['materiales'], 'relaciones' => $vistaSnap['relaciones']]
            : $this->filtrarDatos($datos, $filtros);
        if (!$vista['materiales']) throw new \Exception('No hay materiales que cumplan los filtros para exportar.');

        $mapa = DependenciasMateriales::mapa($vista['materiales'], $vista['relaciones']);
        $titulosCadena = $datos['titulos_cadena'] ?? DependenciasMateriales::titulosCadenas((int)$this->proyecto->id);
        $clavePorMaterial = [];
        foreach ($datos['materiales'] as $mD) $clavePorMaterial[(int)$mD['id']] = (string)($mD['cadena_clave'] ?? '');
        $grupos = [];
        if ($vistaSnap) {
            $mapaFull = DependenciasMateriales::mapa($datos['materiales'], $datos['relaciones']);
            $grupos = $this->gruposVistaActual($vistaSnap, $datos, $mapaFull, $titulosCadena, $clavePorMaterial);
        } else {
            $grupos = $this->gruposFinales($mapa);
            foreach ($grupos as &$gTit) {
                $claveTit = '';
                foreach ($gTit['objetivos_ids'] as $oid) {
                    if (!empty($clavePorMaterial[(int)$oid])) { $claveTit = $clavePorMaterial[(int)$oid]; break; }
                }
                if ($claveTit === '') {
                    foreach ($gTit['cadena']['materiales'] as $mTit) {
                        $mid = (int)$mTit['id'];
                        if (!empty($clavePorMaterial[$mid])) { $claveTit = $clavePorMaterial[$mid]; break; }
                    }
                }
                $gTit['titulo_cadena'] = $claveTit !== '' ? (string)($titulosCadena[$claveTit] ?? '') : '';
            }
            unset($gTit);
            if (!$grupos && $filtros['enfocar_material'] > 0) {
                $selMat = null;
                foreach ($vista['materiales'] as $mSel) {
                    if ((int)$mSel['id'] === (int)$filtros['enfocar_material']) { $selMat = $mSel; break; }
                }
                if ($selMat) {
                    $sid = (int)$selMat['id'];
                    $claveSel = $clavePorMaterial[$sid] ?? '';
                    $grupos = [[
                        'key' => 'enfoque',
                        'cadena' => ['n' => 1, 'resumen' => (string)$selMat['nombre'], 'materiales' => [$selMat], 'relaciones' => []],
                        'ci' => 0,
                        'niveles' => [['nivel' => 0, 'materiales' => [$selMat]]],
                        'relaciones' => [],
                        'objetivos_ids' => [$sid],
                        'objetivos_info' => [$sid => ['id' => $sid, 'm' => $selMat, 'nivel' => 0, 'red' => 1, 'relaciones' => 0, 'directos' => 0, 'ruta_pasos' => 1]],
                        'rutas' => [[$sid]],
                        'ruta_keys' => [],
                        'ruta_nodos' => [$sid => true],
                        'nivel_max' => 0,
                        'nombre_orden' => (string)$selMat['nombre'],
                        'n' => 1,
                        'titulo_cadena' => $claveSel !== '' ? (string)($titulosCadena[$claveSel] ?? '') : '',
                    ]];
                }
            }
        }
        $diagramas = [];
        foreach ($grupos as $gi => $g) {
            $opts = [
                'ruta_keys' => $g['ruta_keys'],
                'ruta_nodos' => $g['ruta_nodos'],
                'objetivos' => array_fill_keys($g['objetivos_ids'], true),
            ];
            if (!empty($g['columnas_layout'])) $opts['columnas_layout'] = $g['columnas_layout'];
            $diagramas[$gi] = $this->diagrama(
                ['niveles' => $g['niveles'], 'relaciones' => $g['relaciones']],
                $opts
            );
        }

        $proyecto = $this->proyecto;
        $datosProyecto = $datos;
        $materialesReporte = $vista['materiales'];
        $relacionesReporte = $vista['relaciones'];
        $filtroTexto = $vistaSnap
            ? 'Vista actual del mapa: ' . count($vista['materiales']) . ' materiales visibles de ' . count($datos['materiales']) . ' del proyecto'
            : self::textoFiltros($filtros, $datos);
        $generado = date('d/m/Y H:i');
        $modo = DependenciasMateriales::MODOS[$datos['modo']] ?? $datos['modo'];

        $bloqueados = 0; $justos = 0;
        foreach ($vista['materiales'] as $m) {
            $ek = DependenciasMateriales::estadoMaterial($m)['k'];
            if ($ek === 'bloqueado') $bloqueados++;
            elseif ($ek === 'justo') $justos++;
        }
        $resumen = [
            'materiales' => count($vista['materiales']),
            'relaciones' => count($vista['relaciones']),
            'cadenas' => count($mapa['cadenas']),
            'sueltos' => count($mapa['sueltos']),
            'bloqueados' => $bloqueados,
            'justos' => $justos,
        ];
        $totalProyecto = $datos['resumen'];
        $sinFiltros = !$vistaSnap && $filtros['q'] === '' && $filtros['especialidad'] === '' && $filtros['estado'] === ''
            && !$filtros['solo'] && $filtros['aislar_material'] <= 0 && $filtros['enfocar_material'] <= 0;

        ob_start();
        include __DIR__ . '/../../views/exportar/pdf-dependencias-materiales.php';
        $html = ob_get_clean();

        $opciones = [
            'isHtml5ParserEnabled' => true,
            'isPhpEnabled' => true,
            'isRemoteEnabled' => false,
            'chroot' => realpath(__DIR__ . '/../../public'),
            'marca' => $this->proyecto,
            'marca_herramienta' => 'materiales',
            'marca_estilo' => 'sello',
        ];
        $pdf = Pdf::preparar($html, 'tabloid', 'landscape', $opciones);
        $pdf->render();
        $ruta = $this->carpetaSalida . '/' . $this->nombreFinal($nombreBase, 'pdf');
        file_put_contents($ruta, $pdf->output());
        return $ruta;
    }

    private function normalizarFiltros(): array
    {
        $f = $this->filtros;
        return [
            'q' => trim((string)($f['q'] ?? '')),
            'especialidad' => trim((string)($f['especialidad'] ?? '')),
            'estado' => in_array($f['estado'] ?? '', ['bloqueado', 'listo', 'justo', 'sinrequisitos'], true) ? (string)$f['estado'] : '',
            'solo' => !empty($f['solo']),
            'aislar_material' => max(0, (int)($f['aislar_material'] ?? 0)),
            'enfocar_material' => max(0, (int)($f['enfocar_material'] ?? 0)),
            'ocultar' => in_array($f['ocultar'] ?? '', ['nada', 'foco', 'dependientes', 'solo_deps'], true) ? (string)$f['ocultar'] : 'nada',
            'foco_modo' => in_array($f['foco_modo'] ?? '', ['vecindario', 'ruta', 'antes', 'despues', 'cadena'], true) ? (string)$f['foco_modo'] : 'vecindario',
            'vista_mapa' => trim((string)($f['vista_mapa'] ?? '')),
        ];
    }

    /** Decodifica la instantánea de la vista actual (columnas y tarjetas visibles) que envía el mapa. */
    private function decodificarVistaMapa(string $b64, array $datos, int $selId): ?array
    {
        if ($b64 === '' || $selId <= 0 || strlen($b64) > 30000) return null;
        $raw = strtr($b64, '-_', '+/');
        $raw .= str_repeat('=', (4 - strlen($raw) % 4) % 4);
        $json = base64_decode($raw, true);
        if ($json === false) return null;
        $d = json_decode($json, true);
        if (!is_array($d) || (int)($d['s'] ?? 0) !== $selId || empty($d['c']) || !is_array($d['c'])) return null;
        $porId = [];
        foreach ($datos['materiales'] as $m) $porId[(int)$m['id']] = $m;
        if (!isset($porId[$selId])) return null;

        $cadenas = [];
        $vistos = [];
        foreach ($d['c'] as $lane) {
            if (!is_array($lane) || empty($lane['cols']) || !is_array($lane['cols'])) continue;
            $cols = [];
            $idsLane = [];
            foreach ($lane['cols'] as $col) {
                if (!is_array($col) || empty($col['ids']) || !is_array($col['ids'])) continue;
                $mats = []; $idsCol = [];
                foreach ($col['ids'] as $id) {
                    $id = (int)$id;
                    if (isset($porId[$id]) && !isset($vistos[$id]) && !in_array($id, $idsCol, true)) {
                        $mats[] = $porId[$id];
                        $idsCol[] = $id;
                    }
                }
                if (!$mats) continue;
                $label = isset($col['l']) && is_string($col['l']) ? trim(mb_substr(strip_tags($col['l']), 0, 40)) : '';
                if ($label === '') $label = 'Columna ' . (count($cols) + 1);
                $cols[] = ['label' => $label, 'ids' => $idsCol, 'materiales' => $mats];
                foreach ($idsCol as $id) { $idsLane[] = $id; $vistos[$id] = true; }
            }
            if (!$cols) continue;
            $titulo = isset($lane['t']) && is_string($lane['t']) ? trim(mb_substr(strip_tags($lane['t']), 0, 200)) : '';
            $cadenas[] = ['titulo' => $titulo, 'cols' => $cols, 'ids' => $idsLane];
            if (count($cadenas) >= 12) break;
        }
        if (!$cadenas) return null;
        $selVisible = false;
        foreach ($cadenas as $c) if (in_array($selId, $c['ids'], true)) { $selVisible = true; break; }
        if (!$selVisible) return null;
        $idsSet = array_fill_keys(array_keys($vistos), true);
        $mats = []; $rels = [];
        foreach ($datos['materiales'] as $m) if (isset($idsSet[(int)$m['id']])) $mats[] = $m;
        foreach ($datos['relaciones'] as $r) if (isset($idsSet[(int)$r['pred']], $idsSet[(int)$r['suc']])) $rels[] = $r;
        return ['sel' => $selId, 'cadenas' => $cadenas, 'materiales' => $mats, 'relaciones' => $rels];
    }

    /** Grupos de la «vista actual»: conserva columnas y orden exactos de la pantalla, con el seleccionado resaltado. */
    private function gruposVistaActual(array $snap, array $datos, array $mapaFull, array $titulosCadena, array $clavePorMaterial): array
    {
        $porId = [];
        foreach ($datos['materiales'] as $m) $porId[(int)$m['id']] = $m;
        $cadenaInfo = [];
        foreach ($mapaFull['cadenas'] as $c) {
            $ids = array_map(fn($m) => (int)$m['id'], $c['materiales']);
            if (!$ids) continue;
            $clave = $clavePorMaterial[$ids[0]] ?? '';
            $titulo = $clave !== '' ? (string)($titulosCadena[$clave] ?? '') : '';
            foreach ($ids as $id) {
                $cadenaInfo[$id] = ['n' => (int)$c['n'], 'total' => count($ids), 'titulo' => $titulo, 'resumen' => (string)$c['resumen']];
            }
        }
        $sel = (int)$snap['sel'];
        $out = [];
        $idx = 0;
        foreach ($snap['cadenas'] as $lane) {
            $colsLayout = [];
            $laneIds = [];
            $laneMats = [];
            foreach ($lane['cols'] as $col) {
                $matsCol = [];
                foreach ($col['ids'] as $id) {
                    $id = (int)$id;
                    if (!isset($porId[$id])) continue;
                    $matsCol[] = $porId[$id];
                    $laneMats[] = $porId[$id];
                    if (!in_array($id, $laneIds, true)) $laneIds[] = $id;
                }
                if ($matsCol) $colsLayout[] = ['label' => (string)$col['label'], 'materiales' => $matsCol];
            }
            if (!$colsLayout) continue;
            $set = array_fill_keys($laneIds, true);
            $relLane = [];
            foreach ($datos['relaciones'] as $r) {
                if (isset($set[(int)$r['pred']], $set[(int)$r['suc']])) $relLane[] = $r;
            }
            $infoC = $cadenaInfo[$laneIds[0]] ?? ['n' => $idx + 1, 'total' => count($laneIds), 'titulo' => '', 'resumen' => ''];
            $rutaKeys = [];
            $rutaNodos = [];
            $objInfo = [];
            if (in_array($sel, $laneIds, true)) {
                $rutaNodos[$sel] = true;
                foreach ($relLane as $r) {
                    $p = (int)$r['pred']; $s = (int)$r['suc'];
                    if ($p === $sel || $s === $sel) $rutaKeys[sprintf('%05d-%05d', $p, $s)] = true;
                }
                $nivelSel = 0;
                foreach ($colsLayout as $ci => $col) {
                    foreach ($col['materiales'] as $mm) if ((int)$mm['id'] === $sel) $nivelSel = $ci;
                }
                $directos = 0;
                foreach ($relLane as $r) if ((int)$r['pred'] === $sel || (int)$r['suc'] === $sel) $directos++;
                $objInfo[$sel] = [
                    'id' => $sel, 'm' => $porId[$sel], 'nivel' => $nivelSel,
                    'red' => count($laneIds), 'relaciones' => count($relLane),
                    'directos' => $directos, 'ruta_pasos' => 1,
                ];
            }
            $out[] = [
                'key' => 'vista_' . $idx,
                'cadena' => ['n' => (int)$infoC['n'], 'resumen' => (string)($lane['titulo'] ?: $infoC['resumen']), 'materiales' => $laneMats, 'relaciones' => $relLane],
                'ci' => $idx,
                'niveles' => [],
                'columnas_layout' => $colsLayout,
                'relaciones' => $relLane,
                'objetivos_ids' => array_keys($objInfo),
                'objetivos_info' => $objInfo,
                'rutas' => [],
                'ruta_keys' => $rutaKeys,
                'ruta_nodos' => $rutaNodos,
                'nivel_max' => count($colsLayout) - 1,
                'nombre_orden' => (string)($porId[$laneIds[0]]['nombre'] ?? ''),
                'n' => $idx + 1,
                'titulo_cadena' => (string)($infoC['titulo'] ?? ''),
                'vista_actual' => true,
                'sel_id' => $sel,
                'visibles' => count($laneIds),
                'total_cadena' => (int)$infoC['total'],
            ];
            $idx++;
        }
        return $out;
    }

    /** Aplica los mismos filtros que la pantalla y devuelve los materiales/relaciones del reporte. */
    private function filtrarDatos(array $datos, array $filtros): array
    {
        // Enfoque en un material seleccionado: solo él y todos sus prerrequisitos (dependencias).
        if (!empty($filtros['enfocar_material'])) {
            $selId = (int)$filtros['enfocar_material'];
            $porIdAll = [];
            foreach ($datos['materiales'] as $m) $porIdAll[(int)$m['id']] = $m;
            if (isset($porIdAll[$selId])) {
                $predDe = [];
                foreach ($datos['relaciones'] as $r) $predDe[(int)$r['suc']][] = (int)$r['pred'];
                $set = [$selId => true];
                $pila = [$selId];
                while ($pila) {
                    $x = array_pop($pila);
                    foreach ($predDe[$x] ?? [] as $p) {
                        if (!isset($set[$p])) { $set[$p] = true; $pila[] = $p; }
                    }
                }
                $mats = []; $rels = [];
                foreach ($datos['materiales'] as $m) if (isset($set[(int)$m['id']])) $mats[] = $m;
                foreach ($datos['relaciones'] as $r) if (isset($set[(int)$r['pred']], $set[(int)$r['suc']])) $rels[] = $r;
                return ['materiales' => $mats, 'relaciones' => $rels];
            }
        }
        $permitidos = null;
        if ($filtros['aislar_material'] > 0) {
            $mapaFull = DependenciasMateriales::mapa($datos['materiales'], $datos['relaciones']);
            $id = (int)$filtros['aislar_material'];
            foreach ($mapaFull['cadenas'] as $cadena) {
                $ids = array_map(fn($m) => (int)$m['id'], $cadena['materiales']);
                if (in_array($id, $ids, true)) {
                    $permitidos = array_fill_keys($ids, true);
                    break;
                }
            }
            if ($permitidos === null) $permitidos = [$id => true];
        }

        $q = mb_strtolower($filtros['q']);
        $mats = [];
        foreach ($datos['materiales'] as $m) {
            $id = (int)$m['id'];
            if ($permitidos !== null && !isset($permitidos[$id])) continue;
            if ($filtros['especialidad'] !== '' && (string)($m['especialidad'] ?? '') !== $filtros['especialidad']) continue;
            if ($q !== '') {
                $texto = mb_strtolower(($m['nombre'] ?? '') . ' ' . ($m['referencia'] ?? '') . ' ' . ($m['especialidad'] ?? ''));
                if (mb_strpos($texto, $q) === false) continue;
            }
            if ($filtros['estado'] !== '') {
                $e = DependenciasMateriales::estadoMaterial($m)['k'];
                $val = $e === 'sinreq' ? 'sinrequisitos' : $e;
                if ($val !== $filtros['estado']) continue;
            }
            if ($filtros['solo'] && empty($m['requiere']) && empty($m['requerido_por'])) continue;
            $mats[] = $m;
        }
        $ids = [];
        foreach ($mats as $m) $ids[(int)$m['id']] = true;
        $rels = [];
        foreach ($datos['relaciones'] as $r) {
            if (isset($ids[(int)$r['pred']], $ids[(int)$r['suc']])) $rels[] = $r;
        }
        return ['materiales' => $mats, 'relaciones' => $rels];
    }

    public static function textoFiltros(array $filtros, array $datos): string
    {
        $partes = [];
        if (($filtros['q'] ?? '') !== '') $partes[] = 'Texto: «' . $filtros['q'] . '»';
        if (($filtros['especialidad'] ?? '') !== '') $partes[] = 'Especialidad: ' . $filtros['especialidad'];
        $estados = ['bloqueado' => 'Bloqueados', 'listo' => 'Disponibles', 'justo' => 'Llegan tarde', 'sinrequisitos' => 'Sin requisitos'];
        if (($filtros['estado'] ?? '') !== '') $partes[] = 'Estado: ' . ($estados[$filtros['estado']] ?? $filtros['estado']);
        if (!empty($filtros['solo'])) $partes[] = 'Solo con relaciones';
        if (!empty($filtros['enfocar_material'])) {
            $id = (int)$filtros['enfocar_material'];
            $nom = '';
            foreach ($datos['materiales'] as $m) if ((int)$m['id'] === $id) { $nom = (string)$m['nombre']; break; }
            $partes[] = 'Solo material seleccionado: «' . ($nom !== '' ? $nom : '#' . $id) . '» y sus dependencias';
        }
        if (!empty($filtros['aislar_material'])) {
            $id = (int)$filtros['aislar_material'];
            $nom = '';
            foreach ($datos['materiales'] as $m) {
                if ((int)$m['id'] === $id) { $nom = (string)$m['nombre']; break; }
            }
            $partes[] = 'Cadena de ' . ($nom !== '' ? '«' . $nom . '»' : '#' . $id);
        }
        return $partes ? implode(' · ', $partes) : 'Todos los materiales';
    }

    /**
     * Agrupa los materiales finales (hojas: nadie depende de ellos) por red de prerrequisitos.
     * Cada grupo es una "trazabilidad": todos sus objetivos comparten los mismos ancestros, así
     * que se dibuja una sola red con los objetivos en la columna de nivel más alto y la ruta
     * principal resaltada. Los objetivos con la misma red (p. ej. módulos que solo dependen del
     * panel) comparten hoja para no repetir el mismo diagrama.
     */
    private function gruposFinales(array $mapa): array
    {
        $matById = [];
        foreach ($mapa['cadenas'] as $c) foreach ($c['materiales'] as $m) $matById[(int)$m['id']] = $m;
        $out = [];
        foreach ($mapa['cadenas'] as $ci => $cadena) {
            $nivelMap = [];
            foreach ($cadena['niveles'] as $nv) foreach ($nv['materiales'] as $m) $nivelMap[(int)$m['id']] = (int)$nv['nivel'];
            $relDe = []; $succ = [];
            foreach ($cadena['relaciones'] as $r) {
                $relDe[(int)$r['suc']][] = $r;
                $succ[(int)$r['pred']][(int)$r['suc']] = true;
            }
            $hojas = [];
            foreach ($cadena['materiales'] as $m) {
                $id = (int)$m['id'];
                if (empty($succ[$id]) && !empty($relDe[$id])) $hojas[] = $id;
            }
            if (!$hojas) continue;

            $porRed = [];
            foreach ($hojas as $hoja) {
                $anc = [$hoja => true];
                $pila = [$hoja];
                while ($pila) {
                    $x = array_pop($pila);
                    foreach ($relDe[$x] ?? [] as $r) {
                        $p = (int)$r['pred'];
                        if (!isset($anc[$p])) { $anc[$p] = true; $pila[] = $p; }
                    }
                }
                unset($anc[$hoja]);
                $baseIds = array_keys($anc);
                sort($baseIds);
                $key = $ci . '|' . implode(',', $baseIds);
                if (!isset($porRed[$key])) {
                    $porRed[$key] = ['ci' => $ci, 'cadena' => $cadena, 'base' => [], 'objetivos' => []];
                    foreach ($baseIds as $bid) $porRed[$key]['base'][$bid] = true;
                }
                $porRed[$key]['objetivos'][] = $hoja;
            }

            foreach ($porRed as $key => $g) {
                $union = $g['base'];
                foreach ($g['objetivos'] as $tid) $union[$tid] = true;
                $subNiveles = [];
                foreach ($cadena['niveles'] as $nv) {
                    $mats = array_values(array_filter($nv['materiales'], fn($m) => isset($union[(int)$m['id']])));
                    if ($mats) $subNiveles[] = ['nivel' => (int)$nv['nivel'], 'materiales' => $mats];
                }
                $subRels = [];
                foreach ($cadena['relaciones'] as $r) {
                    if (isset($union[(int)$r['pred']], $union[(int)$r['suc']])) $subRels[] = $r;
                }

                $objetivos = $g['objetivos'];
                usort($objetivos, fn($a, $b) => strnatcasecmp((string)($matById[$a]['nombre'] ?? ''), (string)($matById[$b]['nombre'] ?? '')));
                $rutas = [];
                $rutaKeys = [];
                $rutaNodos = [];
                $objInfo = [];
                foreach ($objetivos as $tid) {
                    $path = [];
                    $cur = $tid;
                    for ($guard = 0; $guard < 200 && $cur > 0; $guard++) {
                        $path[] = $cur;
                        $best = null; $bestNivel = -1;
                        foreach ($relDe[$cur] ?? [] as $r) {
                            $p = (int)$r['pred'];
                            if (!isset($union[$p]) || !isset($nivelMap[$p])) continue;
                            $lv = (int)$nivelMap[$p];
                            if ($lv > $bestNivel) { $bestNivel = $lv; $best = $p; }
                        }
                        if ($best === null) break;
                        $rutaKeys[sprintf('%05d-%05d', $best, $cur)] = true;
                        $rutaNodos[$best] = true;
                        $cur = $best;
                    }
                    $path = array_reverse($path);
                    foreach ($path as $pid) $rutaNodos[$pid] = true;
                    $rutas[] = $path;

                    $relCuenta = 0;
                    foreach ($subRels as $r) {
                        $rp = (int)$r['pred']; $rs = (int)$r['suc'];
                        if ((isset($g['base'][$rp]) && isset($g['base'][$rs])) || ($rs === $tid && isset($g['base'][$rp]))) $relCuenta++;
                    }
                    $objInfo[$tid] = [
                        'id' => $tid,
                        'm' => $matById[$tid],
                        'nivel' => (int)($nivelMap[$tid] ?? 0),
                        'red' => count($g['base']) + 1,
                        'relaciones' => $relCuenta,
                        'directos' => count($relDe[$tid] ?? []),
                        'ruta_pasos' => count($path),
                    ];
                }
                $nivelMax = max(array_map(fn($x) => $x['nivel'], $objInfo));
                $out[] = [
                    'key' => $key,
                    'cadena' => $cadena,
                    'ci' => $ci,
                    'niveles' => $subNiveles,
                    'relaciones' => $subRels,
                    'objetivos_ids' => $objetivos,
                    'objetivos_info' => $objInfo,
                    'rutas' => $rutas,
                    'ruta_keys' => $rutaKeys,
                    'ruta_nodos' => $rutaNodos,
                    'nivel_max' => $nivelMax,
                    'nombre_orden' => (string)($matById[$objetivos[0]]['nombre'] ?? ''),
                ];
            }
        }
        usort($out, fn($a, $b) => ($b['nivel_max'] <=> $a['nivel_max'])
            ?: ((int)$a['cadena']['n'] <=> (int)$b['cadena']['n'])
            ?: strnatcasecmp($a['nombre_orden'], $b['nombre_orden']));
        foreach ($out as $i => &$g) $g['n'] = $i + 1;
        unset($g);
        return $out;
    }

    /**
     * Geometría del mapa de una red: columnas = niveles semánticos (partidas en subcolumnas si
     * son muy altas), tarjetas, rutas ortogonales por pasillo/corredor superior y flechas.
     * Coordenadas relativas al contenedor .mapa (1188 × 660 pt).
     */
    private function diagrama(array $cadena, array $opts = []): array
    {
        $rutaKeys = $opts['ruta_keys'] ?? [];
        $rutaNodos = $opts['ruta_nodos'] ?? [];
        $objetivos = $opts['objetivos'] ?? [];
        $columnas = [];
        if (!empty($opts['columnas_layout'])) {
            foreach ($opts['columnas_layout'] as $ci => $cc) {
                $columnas[] = [
                    'nivel' => (int)$ci,
                    'label' => (string)($cc['label'] ?? ('Columna ' . ($ci + 1))),
                    'parte' => 1,
                    'partes' => 1,
                    'materiales' => $cc['materiales'],
                ];
            }
        } else {
            foreach ($cadena['niveles'] as $nv) {
                $mats = $nv['materiales'];
                $n = count($mats);
                $partes = max(1, (int)ceil($n / self::MAX_POR_COLUMNA));
                $size = max(1, (int)ceil($n / $partes));
                foreach (array_chunk($mats, $size) as $ci => $chunk) {
                    $columnas[] = [
                        'nivel' => (int)$nv['nivel'],
                        'parte' => $ci + 1,
                        'partes' => count(array_chunk($mats, $size)),
                        'materiales' => $chunk,
                    ];
                }
            }
        }
        $L = count($columnas);
        if ($L < 1) return ['ok' => false, 'motivo' => 'La cadena está vacía.'];

        // Pasillos más anchos para que quepan las píldoras de requisito como en la pantalla.
        $gapX = $L <= 4 ? 54.0 : ($L === 5 ? 46.0 : ($L === 6 ? 40.0 : ($L <= 8 ? 27.0 : 16.0)));
        $colW = min(260.0, floor((self::MAP_W - ($L - 1) * $gapX) / $L));
        if ($colW < 86) {
            return ['ok' => false, 'motivo' => 'La cadena tiene demasiados niveles para una sola lámina; revisa el detalle por nivel.'];
        }

        $nodoCol = [];
        $nodoRow = [];
        $colCuenta = [];
        foreach ($columnas as $ci => $col) {
            $colCuenta[$ci] = count($col['materiales']);
            foreach ($col['materiales'] as $ri => $m) {
                $id = (int)$m['id'];
                $nodoCol[$id] = $ci;
                $nodoRow[$id] = $ri;
            }
        }

        $edges = [];
        $ei = 0;
        foreach ($cadena['relaciones'] as $r) {
            $pred = (int)$r['pred'];
            $suc = (int)$r['suc'];
            if (!isset($nodoCol[$pred], $nodoCol[$suc])) continue;
            $span = $nodoCol[$suc] - $nodoCol[$pred];
            $key = sprintf('%05d-%05d', $pred, $suc);
            $edges[] = [
                'i' => $ei++,
                'pred' => $pred,
                'suc' => $suc,
                'colP' => $nodoCol[$pred],
                'colS' => $nodoCol[$suc],
                'span' => $span,
                'inst' => (($r['requisito'] ?? 'entrega') === 'instalacion'),
                'key' => $key,
                'ruta' => isset($rutaKeys[$key]),
                'r' => $r,
                'color' => self::colorRelacion((array)$r, $ei),
            ];
        }

        // Pistas del corredor superior para rutas que saltan columnas (reutilizan pista si no se solapan).
        $largas = [];
        foreach ($edges as $i => $e) {
            if ($e['span'] > 1) $largas[] = $i;
        }
        usort($largas, function ($a, $b) use ($edges) {
            $ea = $edges[$a]; $eb = $edges[$b];
            return ($ea['colP'] <=> $eb['colP']) ?: ($eb['colS'] <=> $ea['colS']) ?: strcmp($ea['key'], $eb['key']);
        });
        $fines = [];
        foreach ($largas as $idx) {
            $ini = $edges[$idx]['colP'];
            $fin = $edges[$idx]['colS'] - 1;
            $track = -1;
            foreach ($fines as $ti => $end) {
                if ($end < $ini) { $track = $ti; break; }
            }
            if ($track < 0) { $track = count($fines); $fines[] = $fin; } else { $fines[$track] = $fin; }
            $edges[$idx]['track'] = $track;
        }
        $trackCount = count($fines);
        $routePad = $trackCount ? 5.0 + $trackCount * 4.2 : 0.0;
        $labelH = 13.0;
        $cardsTop = $routePad + $labelH;
        $availH = self::MAP_H - $cardsTop;
        if ($availH < 40) {
            return ['ok' => false, 'motivo' => 'La cadena tiene demasiadas rutas largas para una sola lámina; revisa el detalle por nivel.'];
        }
        $maxRows = max($colCuenta);
        $cardH = floor(($availH - max(0, $maxRows - 1) * self::GAP_Y) / max(1, $maxRows));
        $cardH = min(46.0, $cardH);
        if ($cardH < 15) {
            return ['ok' => false, 'motivo' => 'La cadena es demasiado alta para una sola lámina; revisa el detalle por nivel.'];
        }

        $totalW = $L * $colW + ($L - 1) * $gapX;
        $startX = floor((self::MAP_W - $totalW) / 2);

        $colsGeo = [];
        $nodos = [];
        foreach ($columnas as $ci => $col) {
            $x = $startX + $ci * ($colW + $gapX);
            $colsGeo[] = [
                'left' => $x,
                'top' => $routePad + 1.5,
                'width' => $colW,
                'label' => $col['label'] ?? ('Nivel ' . ((int)$col['nivel'] + 1) . ($col['partes'] > 1 ? ' · ' . $col['parte'] . '/' . $col['partes'] : '')),
                'count' => count($col['materiales']),
                'nivel' => (int)$col['nivel'],
            ];
            foreach ($col['materiales'] as $ri => $m) {
                $id = (int)$m['id'];
                $nodos[$id] = [
                    'm' => $m,
                    'col' => $ci,
                    'row' => $ri,
                    'x' => $x,
                    'y' => $cardsTop + $ri * ($cardH + self::GAP_Y),
                    'w' => $colW,
                    'h' => $cardH,
                    'objetivo' => isset($objetivos[$id]),
                    'enRuta' => isset($rutaNodos[$id]),
                ];
            }
        }

        // Puertos en los bordes de cada tarjeta, ordenados según la posición del otro extremo.
        $outBy = [];
        $inBy = [];
        foreach ($edges as $i => $e) {
            $outBy[$e['pred']][] = $i;
            $inBy[$e['suc']][] = $i;
        }
        $cy = fn(int $id): float => $nodos[$id]['y'] + $nodos[$id]['h'] / 2;
        $yPuerto = function (int $id, int $pos, int $n) use ($nodos): float {
            $r = $nodos[$id];
            if ($n <= 1) return $r['y'] + $r['h'] / 2;
            $pad = min($r['h'] * 0.18, 4.0);
            return $r['y'] + $pad + ($r['h'] - 2 * $pad) * ($pos / ($n - 1));
        };
        foreach ($outBy as $id => $arr) {
            usort($arr, function ($a, $b) use ($edges, $cy) {
                return ($cy($edges[$a]['suc']) <=> $cy($edges[$b]['suc'])) ?: strcmp($edges[$a]['key'], $edges[$b]['key']);
            });
            foreach ($arr as $pos => $idx) {
                $edges[$idx]['y1'] = $yPuerto((int)$id, $pos, count($arr));
            }
        }
        foreach ($inBy as $id => $arr) {
            usort($arr, function ($a, $b) use ($edges, $cy) {
                return ($cy($edges[$a]['pred']) <=> $cy($edges[$b]['pred'])) ?: strcmp($edges[$a]['key'], $edges[$b]['key']);
            });
            foreach ($arr as $pos => $idx) {
                $edges[$idx]['y2'] = $yPuerto((int)$id, $pos, count($arr));
            }
        }

        // Pasillos verticales entre columnas: reparte las bajadas/subidas de cada frontera.
        $pasillos = [];
        foreach ($edges as $i => $e) {
            if ($e['span'] > 1) {
                $pasillos[$e['colP']][] = $i;
                $pasillos[$e['colS'] - 1][] = $i;
            } elseif ($e['span'] === 1) {
                $pasillos[$e['colP']][] = $i;
            }
        }
        foreach ($pasillos as $boundary => $arr) {
            $left = $startX + $boundary * ($colW + $gapX) + $colW;
            $right = $startX + ($boundary + 1) * ($colW + $gapX);
            if ($right <= $left) continue;
            $margen = min(5.0, max(1.2, ($right - $left) * 0.12));
            $usable = max(1.0, $right - $left - 2 * $margen);
            usort($arr, function ($a, $b) use ($edges) {
                $ea = $edges[$a]; $eb = $edges[$b];
                return ((($ea['y1'] ?? 0) + ($ea['y2'] ?? 0)) <=> (($eb['y1'] ?? 0) + ($eb['y2'] ?? 0)))
                    ?: strcmp($ea['key'], $eb['key']);
            });
            foreach ($arr as $pos => $idx) {
                $n = count($arr);
                $x = $left + $margen + ($n === 1 ? $usable / 2 : $usable * $pos / ($n - 1));
                if ($edges[$idx]['colP'] === $boundary) $edges[$idx]['xOut'] = $x;
                if ($edges[$idx]['colS'] - 1 === $boundary) $edges[$idx]['xIn'] = $x;
            }
        }
        foreach ($edges as $i => $e) {
            if (isset($e['track'])) $edges[$i]['yTop'] = 3.5 + $e['track'] * 4.2;
        }

        // Segmentos de color por relación, flechas, puertos y etiquetas tipo píldora.
        $segmentos = [];
        $flechas = [];
        $puertos = [];
        $ptsPorEdge = [];
        foreach ($edges as $e) {
            $src = $nodos[$e['pred']];
            $dst = $nodos[$e['suc']];
            $x1 = $src['x'] + $src['w'];
            $x2 = $dst['x'];
            $y1 = $e['y1'] ?? ($src['y'] + $src['h'] / 2);
            $y2 = $e['y2'] ?? ($dst['y'] + $dst['h'] / 2);
            $span = $e['span'];
            $pts = [];
            if ($span === 1 && isset($e['xOut'])) {
                $pts = [[$x1, $y1], [$e['xOut'], $y1], [$e['xOut'], $y2], [$x2, $y2]];
            } elseif ($span > 1 && isset($e['xOut'], $e['xIn'], $e['yTop'])) {
                $pts = [[$x1, $y1], [$e['xOut'], $y1], [$e['xOut'], $e['yTop']], [$e['xIn'], $e['yTop']], [$e['xIn'], $y2], [$x2, $y2]];
            } elseif ($span > 0) {
                $mid = $x1 + max(4.0, ($x2 - $x1) * 0.45);
                $pts = [[$x1, $y1], [$mid, $y1], [$mid, $y2], [$x2, $y2]];
            } else {
                $pts = [[$x1, $y1], [$x1 + 10, $y1], [$x1 + 10, $y2], [$x2, $y2]];
            }
            $ptsPorEdge[$e['i']] = $pts;
            for ($k = 0; $k < count($pts) - 1; $k++) {
                $a = $pts[$k]; $b = $pts[$k + 1];
                $dx = abs($b[0] - $a[0]);
                $dy = abs($b[1] - $a[1]);
                if ($dx < 0.05 && $dy < 0.05) continue;
                if ($dy < 0.05) {
                    $segmentos[] = ['t' => 'h', 'x' => min($a[0], $b[0]), 'y' => $a[1], 'len' => $dx, 'color' => $e['color'], 'ruta' => !empty($e['ruta'])];
                } else {
                    $segmentos[] = ['t' => 'v', 'x' => $a[0], 'y' => min($a[1], $b[1]), 'len' => $dy, 'color' => $e['color'], 'ruta' => !empty($e['ruta'])];
                }
            }
            $flechas[] = ['x' => $x2 - ($e['ruta'] ? 6.8 : 6.0), 'y' => $y2 - ($e['ruta'] ? 3.9 : 3.3), 'color' => $e['color'], 'ruta' => !empty($e['ruta'])];
            $puertos[] = ['x' => $x1 - ($e['ruta'] ? 1.3 : 1.0), 'y' => $y1 - ($e['ruta'] ? 1.3 : 1.0), 'color' => $e['color'], 'ruta' => !empty($e['ruta'])];
        }

        // Etiquetas de relación: píldora con punto de color y texto Entregado/Instalado (+ retraso).
        $etqH = 10.4;
        $ocupados = [];
        foreach ($nodos as $nd) {
            $ocupados[] = ['l' => $nd['x'] - 0.6, 'r' => $nd['x'] + $nd['w'] + 0.6, 't' => $nd['y'] - 0.6, 'b' => $nd['y'] + $nd['h'] + 0.6];
        }
        foreach ($colsGeo as $col) {
            $ocupados[] = ['l' => $col['left'] - 1, 'r' => $col['left'] + $col['width'] + 1, 't' => $col['top'] - 1, 'b' => $col['top'] + 10.5];
        }
        $chocaEtq = function (float $l, float $t, float $w, float $h) use (&$ocupados): bool {
            $r = $l + $w; $b = $t + $h;
            foreach ($ocupados as $q) {
                if ($l < $q['r'] && $r > $q['l'] && $t < $q['b'] && $b > $q['t']) return true;
            }
            return false;
        };
        $candidatosEtq = function (array $pts, float $lw) use ($etqH): array {
            $p = [];
            foreach ($pts as $pt) {
                $last = $p ? $p[count($p) - 1] : null;
                if (!$last || abs($pt[0] - $last[0]) + abs($pt[1] - $last[1]) > 0.6) $p[] = $pt;
            }
            if (count($p) < 2) return [];
            $segs = [];
            for ($i = 1; $i < count($p); $i++) {
                $dx = $p[$i][0] - $p[$i - 1][0];
                $dy = $p[$i][1] - $p[$i - 1][1];
                $len = hypot($dx, $dy);
                if ($len > 1.0) $segs[] = ['a' => $p[$i - 1], 'b' => $p[$i], 'len' => $len, 'dx' => $dx, 'dy' => $dy];
            }
            usort($segs, fn($a, $b) => $b['len'] <=> $a['len']);
            $out = [];
            foreach ($segs as $sg) {
                foreach ([0.5, 0.38, 0.62, 0.28, 0.72, 0.18, 0.82] as $frac) {
                    $cx = $sg['a'][0] + $sg['dx'] * $frac;
                    $cy = $sg['a'][1] + $sg['dy'] * $frac;
                    $horiz = abs($sg['dy']) < 0.05;
                    $offs = $horiz ? [0, -6, 6, -11, 11] : [0, -12, 12];
                    foreach ($offs as $off) {
                        $ox = $horiz ? 0 : $off;
                        $oy = $horiz ? $off : 0;
                        $l = $cx - $lw / 2 + $ox;
                        $t = $cy - $etqH / 2 + $oy;
                        if ($l < 1 || $t < 1 || $l + $lw > self::MAP_W - 1 || $t + $etqH > self::MAP_H - 1) continue;
                        $out[] = [$l, $t];
                    }
                }
            }
            return $out;
        };
        $etiquetas = [];
        $muchos = count($edges) > 12;
        $ordenEtq = array_values(array_filter($edges, function ($e) use ($muchos, $objetivos) {
            if (!$muchos) return true;
            return !empty($e['ruta']) || isset($objetivos[$e['suc']]);
        }));
        usort($ordenEtq, function ($a, $b) use ($objetivos) {
            $pa = (!empty($a['ruta']) ? 2 : 0) + (isset($objetivos[$a['suc']]) ? 1 : 0);
            $pb = (!empty($b['ruta']) ? 2 : 0) + (isset($objetivos[$b['suc']]) ? 1 : 0);
            return ($pb <=> $pa) ?: ($b['span'] <=> $a['span']) ?: strcmp($a['key'], $b['key']);
        });
        foreach ($ordenEtq as $e) {
            $r = $e['r'];
            $txt = (($r['requisito'] ?? '') === 'instalacion' ? 'Instalado' : 'Entregado') . (!empty($r['retraso']) ? ' +' . (int)$r['retraso'] . ' d' : '');
            $lw = 11.5 + mb_strlen($txt) * 2.85;
            $colocado = null;
            foreach ($candidatosEtq($ptsPorEdge[$e['i']] ?? [], $lw) as $cand) {
                if (!$chocaEtq($cand[0], $cand[1], $lw, $etqH)) { $colocado = $cand; break; }
            }
            if ($colocado === null && !empty($e['ruta'])) {
                $pts = $ptsPorEdge[$e['i']] ?? [];
                if (count($pts) >= 2) {
                    $a = $pts[0]; $b = $pts[count($pts) - 1];
                    $l = max(1.0, min(self::MAP_W - $lw - 1, ($a[0] + $b[0]) / 2 - $lw / 2));
                    $t = max(1.0, min(self::MAP_H - $etqH - 1, ($a[1] + $b[1]) / 2 - $etqH / 2));
                    $colocado = [$l, $t];
                }
            }
            if ($colocado === null) continue;
            $ocupados[] = ['l' => $colocado[0] - 1.2, 'r' => $colocado[0] + $lw + 1.2, 't' => $colocado[1] - 1.2, 'b' => $colocado[1] + $etqH + 1.2];
            $etiquetas[] = [
                'x' => round($colocado[0], 2), 'y' => round($colocado[1], 2),
                'w' => round($lw, 2), 'h' => $etqH,
                'txt' => $txt, 'color' => $e['color'],
                'bg' => self::mezclarHex($e['color'], 0.12),
                'ruta' => !empty($e['ruta']),
            ];
        }

        return [
            'ok' => true,
            'ancho' => self::MAP_W,
            'alto' => self::MAP_H,
            'columnas' => $colsGeo,
            'nodos' => $nodos,
            'segmentos' => $segmentos,
            'flechas' => $flechas,
            'puertos' => $puertos,
            'etiquetas' => $etiquetas,
            'cardH' => $cardH,
            'cardW' => $colW,
            'maxRows' => $maxRows,
        ];
    }
}
