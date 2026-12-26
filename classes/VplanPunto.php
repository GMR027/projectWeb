<?php

namespace Classes;

use Model\Evidencia;
use Model\Proyecto;
use Model\VplanLamina;
use Model\VplanPlanoAdicional;

/**
 * Reportar desde un punto del plano: crea un punch, un RFI, una restricción o una foto de evidencia con las reglas de su
 * herramienta y deja su marcador en ese lugar. Exige poder editar el Vplan (cambia el dibujo) y la herramienta del registro.
 */
class VplanPunto
{
    /** tipo => [nombre, ícono, herramienta que manda] */
    public const TIPOS = [
        'punch' => ['Punch', 'fa-list-check', 'punch'],
        'rfi' => ['RFI', 'fa-circle-question', 'rfi'],
        'restriccion' => ['Restricción', 'fa-triangle-exclamation', 'restricciones'],
        'evidencia' => ['Foto', 'fa-camera', 'evidencias'],
    ];
    public const MAX_FOTO = 15 * 1024 * 1024;

    /** Lo que puede reportar quien está en sesión. @return string[] */
    public static function permitidos(Proyecto $p): array
    {
        if (!puede_editar_herramienta($p, 'vplan')) return [];
        return array_values(array_filter(array_keys(self::TIPOS), fn($t) => puede_editar_herramienta($p, self::TIPOS[$t][2])
            && match ($t) { 'rfi' => Rfi::disponible(), 'restriccion' => (bool)self::tiposRestriccion(), default => true }));
    }

    /** Tipos de restricción que se pueden registrar en el momento: los que no piden datos propios (contrato, material, clima…) */
    public static function tiposRestriccion(): array
    {
        return array_values(array_filter(Restricciones::tipos(), fn($t) => Restricciones::claveDeTipo($t) === 'otro'));
    }

    /**
     * @param float $x,$y posición en el plano, de 0 a 1
     * @return array{ok:bool, error?:string, aviso?:string, marca?:array, vivo?:array, version?:int, url?:string}
     */
    public static function crear(Proyecto $p, VplanLamina $l, VplanLamina|VplanPlanoAdicional $lz, string $tipo, float $x, float $y, array $d, ?array $foto): array
    {
        $pid = (int)$p->id;
        if (!in_array($tipo, self::permitidos($p), true)) return ['ok' => false, 'error' => 'No tienes permiso para registrar esto.'];
        [$W, $H] = VplanRestricciones::dimensiones($lz);
        if ($W <= 0 || $H <= 0) return ['ok' => false, 'error' => 'Ese plano ya no tiene imagen. Recarga la página.'];
        $x = round(max(0, min(1, $x)) * $W, 2);
        $y = round(max(0, min(1, $y)) * $H, 2);
        $hayFoto = $foto && !empty($foto['tmp_name']) && is_uploaded_file($foto['tmp_name']);
        if ($hayFoto || ($foto && ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)) {
            if (!$hayFoto || $foto['size'] > self::MAX_FOTO) return ['ok' => false, 'error' => 'La foto supera 15 MB o no se recibió completa.'];
            if (!Almacenamiento::cabe($pid, (int)$foto['size'])) return ['ok' => false, 'error' => Almacenamiento::mensajeLleno($pid)];
        }
        $texto = trim((string)($d['texto'] ?? ''));
        $detalle = trim((string)($d['detalle'] ?? ''));
        $act = (int)($d['actividad_id'] ?? 0);
        if ($act && !$GLOBALS['db']->query("SELECT 1 FROM actividades a JOIN partidas q ON q.id = a.partida_id WHERE a.id = $act AND q.proyecto_id = $pid")->fetch_row()) return ['ok' => false, 'error' => 'La actividad no es de este proyecto.'];
        $lugar = 'Plano: ' . $l->titulo;
        $resp = trim((string)($d['responsable'] ?? ''));
        $limite = (string)($d['fecha_limite'] ?? '');
        $aviso = '';
        $id = 0;
        switch ($tipo) {
            case 'punch':
                [$ok, $msg, $id] = Punch::guardar($pid, ['titulo' => $texto, 'descripcion' => $detalle, 'actividad_id' => $act, 'ubicacion' => mb_substr($lugar, 0, 150), 'severidad' => $d['severidad'] ?? 'media', 'responsable' => $resp, 'fecha_limite' => $limite]);
                if (!$ok) return ['ok' => false, 'error' => $msg];
                if ($hayFoto) {
                    $n = Imagenes::guardarEn(Punch::CARPETA, $foto['tmp_name'], 1600, 85);
                    if ($n) Punch::ponerFoto($pid, $id, 'foto_antes', $n); else $aviso = 'La foto no es válida (jpg, png, webp o gif) y no se guardó.';
                }
                break;
            case 'rfi':
                $e = Rfi::guardar($pid, ['asunto' => $texto, 'pregunta' => trim($detalle . "\n\n" . $lugar), 'responsable' => $resp, 'actividad_id' => $act, 'fecha_limite' => $limite, 'prioridad' => $d['severidad'] ?? 'media'], (string)($_SESSION['nombre'] ?? ''));
                if ($e) return ['ok' => false, 'error' => $e];
                $id = (int)Rfi::$ultimoId;
                Rfi::sincronizarLaminas($pid, $id, [(int)$l->id]);
                break;
            case 'restriccion':
                if (!$act) return ['ok' => false, 'error' => 'Elige la actividad que detiene esta restricción.'];
                $tr = (int)($d['tipo_id'] ?? 0);
                if (!in_array($tr, array_map(fn($t) => (int)$t->id, self::tiposRestriccion()), true)) return ['ok' => false, 'error' => 'Elige el tipo de restricción.'];
                if ($texto === '') return ['ok' => false, 'error' => 'Describe la restricción.'];
                $r = Restricciones::guardar($p, new \Model\Restriccion(['actividad_id' => $act, 'fecha' => date('Y-m-d')]), ['tipo_id' => $tr, 'descripcion' => trim($texto . "\n" . $detalle), 'fecha' => date('Y-m-d'), 'fecha_limite' => $limite, 'responsable_texto' => $resp], [], usuario_actual() ?: [], false);
                if (!$r['ok']) return ['ok' => false, 'error' => implode(' ', $r['errores'])];
                $id = (int)$r['id'];
                break;
            case 'evidencia':
                if (!$act) return ['ok' => false, 'error' => 'Elige la actividad a la que pertenece la foto.'];
                if (!$hayFoto) return ['ok' => false, 'error' => 'Toma o elige una foto.'];
                $n = Imagenes::guardarEn(Evidencia::CARPETA, $foto['tmp_name'], 1920, 85);
                if (!$n) return ['ok' => false, 'error' => 'La foto no es válida (jpg, png, webp o gif).'];
                $r = (new Evidencia(['proyecto_id' => $pid, 'actividad_id' => $act, 'fecha' => date('Y-m-d'), 'descripcion' => $texto, 'foto' => $n, 'usuario_id' => $_SESSION['id'] ?? null]))->guardar();
                $id = (int)($r['id'] ?? 0);
                break;
        }
        if (!$id) return ['ok' => false, 'error' => 'No se pudo guardar.'];
        // El registro ya existe: si marcarlo falla, se dice en vez de devolver un error que invite a repetirlo
        try {
            return ['ok' => true, 'aviso' => $aviso] + self::marcar($p, $lz, $tipo, $id, $x, $y, $W, $H);
        } catch (\Throwable $e) {
            error_log('Vplan punto: ' . $e->getMessage());
            return ['ok' => true, 'aviso' => 'Se registró, pero no se pudo poner su marcador en el plano.'];
        }
    }

    /** Pone el marcador en el dibujo guardado y sube su versión: quien esté dibujando en otra sesión recibe el aviso de cambios */
    private static function marcar(Proyecto $p, VplanLamina|VplanPlanoAdicional $lz, string $tipo, int $id, float $x, float $y, float $W, float $H): array
    {
        $version = $lz->reservarVersion('marcas', '', true);
        $lz = $lz instanceof VplanLamina ? VplanLamina::find((int)$lz->id) : VplanPlanoAdicional::find((int)$lz->id);   // la restricción pudo agregar su rombo
        $d = json_decode((string)$lz->marcas_json, true);
        if (!is_array($d)) $d = [];
        $d += ['v' => 2, 'w' => $W, 'h' => $H, 'layers' => [], 'shapes' => [], 'guides' => []];
        $marca = null;
        if ($tipo === 'restriccion') {   // si la lámina ya le puso su rombo numerado, se mueve al punto en vez de duplicarlo
            foreach ($d['shapes'] as &$s) if (is_array($s) && ($s['type'] ?? '') === 'restr' && (int)($s['restr_id'] ?? 0) === $id) { $s['x'] = $x; $s['y'] = $y; $marca = $s; break; }
            unset($s);
        }
        $ref = ['punch' => 'punch', 'rfi' => 'rfi', 'restriccion' => 'restr', 'evidencia' => 'foto'][$tipo];
        if (!$marca) {
            $sw = max(3, (int)round($W / 400));
            $marca = ['id' => 'pt' . bin2hex(random_bytes(5)), 'type' => 'vivo', 'x' => $x, 'y' => $y, 'size' => max(14, $sw * 5), 'refTipo' => $ref, 'refId' => $id, 'stroke' => '#6b7280', 'strokeWidth' => max(2, (int)round($sw * 0.5)), 'fill' => '#ffffff', 'fillAlpha' => 100, 'opacity' => 100, 'rotation' => 0];
            $visibles = array_filter($d['layers'], fn($c) => is_array($c) && ($c['visible'] ?? true) !== false && !empty($c['id']));
            if ($visibles) $marca['layer'] = end($visibles)['id'];
            $d['shapes'][] = $marca;
        }
        $lz->marcas_json = json_encode($d, JSON_UNESCAPED_UNICODE);
        $lz->guardar();
        $lista = ['punch' => 'punch', 'rfi' => 'rfis', 'restr' => 'restricciones', 'foto' => 'evidencias'][$ref];
        $vivo = array_values(array_filter(MarcadoresVivos::datos((int)$p->id)[$lista], fn($i) => (int)$i['id'] === $id))[0] ?? null;
        return ['marca' => $marca, 'vivo' => $vivo ? ['lista' => $lista, 'item' => $vivo] : null, 'version' => (int)$version, 'url' => $vivo['url'] ?? ''];
    }
}
