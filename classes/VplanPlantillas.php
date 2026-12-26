<?php

namespace Classes;

use Model\Partida;
use Model\Proyecto;
use Model\VplanBloque;
use Model\VplanLamina;
use Model\VplanPaquete;
use Model\VplanPlanoAdicional;
use Model\VplanTabla;

/**
 * Plantillas de lámina: el acomodo (hoja, bloques, estilos y tablas) sin el plano ni el dibujo.
 * Sirven para crear láminas de una en una o en lote y para llevar un mismo diseño a láminas que ya existen.
 * Al aplicar sobre una lámina, el diseño pone lugar y estilo; el contenido propio (planos, tareas, tablas, textos) se conserva.
 */
class VplanPlantillas
{
    use AccesoDb;

    public const MAX_LOTE = 40;
    public const MAX_PLANTILLAS = 60;
    private const HOJA = ['ancho_mm', 'alto_mm', 'preset', 'recovery_n', 'guias_json', 'simbologia', 'simbologia_grafico_id', 'supervisor'];
    /** Bloques con contenido propio: si el diseño no les da un lugar, se quedan donde estaban */
    private const CONTENIDO = ['plano', 'tareas', 'tabla', 'texto', 'imagen', 'estampa'];

    private static ?bool $disponible = null;

    /** ¿Está aplicada `migracion_vplan_productividad.sql`? */
    public static function disponible(): bool
    {
        if (self::$disponible !== null) return self::$disponible;
        try {
            $r = self::db()->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'vplan_plantillas'");
            return self::$disponible = VplanPlanoAdicional::disponible() && (int)$r->fetch_row()[0] === 1;
        } catch (\Throwable $e) {
            return self::$disponible = false;
        }
    }

    // ---------- leer un diseño ----------

    /** El diseño de una lámina, sin su plano ni sus marcas */
    public static function foto(VplanLamina $l): array
    {
        $d = ['v' => 1, 'hoja' => [], 'bloques' => [], 'tablas' => []];
        foreach (self::HOJA as $c) $d['hoja'][$c] = $l->$c;
        $porId = [];
        foreach ($l->tablas() as $t) $porId[(int)$t->id] = $t;
        foreach ($l->bloques() as $b) {
            $cfg = $b->config();
            if ($b->tipo === 'tabla') {
                $t = $porId[(int)($cfg['tabla_id'] ?? 0)] ?? null;
                if (!$t) continue;
                $d['tablas'][(int)$t->id] ??= ['titulo' => $t->titulo, 'nombre' => $t->etiqueta(), 'tipo' => $t->tipo, 'config' => $t->punch_config, 'auto' => $t->esAutoGenerada(),
                    'columnas' => $t->hoja() ? json_encode($t->columnasOtro(), JSON_UNESCAPED_UNICODE) : $t->columnas_json,
                    'filas' => $t->esPunchVista() || $t->esMateriales() ? [] : $t->filas()];
            }
            if ($b->tipo === 'plano' && !empty($cfg['plano_id'])) $cfg = ['adicional' => true] + array_diff_key($cfg, ['plano_id' => 1]);
            $d['bloques'][] = ['tipo' => $b->tipo, 'x' => (float)$b->x, 'y' => (float)$b->y, 'w' => (float)$b->w, 'h' => (float)$b->h, 'z' => (int)$b->z, 'config' => $cfg];
        }
        return $d;
    }

    /** @return array{0:?int,1:string} id y error */
    public static function guardar(VplanLamina $l, string $nombre, string $autor): array
    {
        $nombre = mb_substr(trim(preg_replace('/\s+/u', ' ', $nombre)), 0, 150);
        if ($nombre === '') return [null, 'Escribe un nombre para la plantilla'];
        $pid = (int)$l->proyecto_id;
        if ((int)(self::filas("SELECT COUNT(*) n FROM vplan_plantillas WHERE proyecto_id = $pid")[0]['n'] ?? 0) >= self::MAX_PLANTILLAS) return [null, 'Este proyecto ya tiene ' . self::MAX_PLANTILLAS . ' plantillas. Borra alguna para guardar otra.'];
        if (self::filas("SELECT id FROM vplan_plantillas WHERE proyecto_id = $pid AND nombre = '" . self::esc($nombre) . "'")) return [null, "Ya hay una plantilla llamada «{$nombre}»"];
        $json = json_encode(self::foto($l), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::db()->query("INSERT INTO vplan_plantillas (proyecto_id, nombre, datos_json, autor) VALUES ($pid, '" . self::esc($nombre) . "', '" . self::esc($json) . "', '" . self::esc(mb_substr($autor, 0, 150)) . "')");
        $id = (int)self::db()->insert_id;
        HistorialCambios::registrar($pid, 'vplan', 'creado', "Plantilla de lámina «{$nombre}» guardada", null, ['nombre' => $nombre], ['lamina', (int)$l->id, (string)$l->titulo]);
        return [$id, ''];
    }

    /** Lista para los menús: id, nombre, hoja, bloques y autor */
    public static function lista(int $pid): array
    {
        if (!self::disponible()) return [];
        return array_map(function ($f) {
            $d = json_decode($f['datos_json'], true) ?: [];
            return ['id' => (int)$f['id'], 'nombre' => $f['nombre'], 'autor' => $f['autor'], 'fecha' => formatear_fecha(substr((string)$f['creado'], 0, 10)),
                'hoja' => (int)($d['hoja']['ancho_mm'] ?? 0) . ' × ' . (int)($d['hoja']['alto_mm'] ?? 0) . ' mm', 'bloques' => count($d['bloques'] ?? [])];
        }, self::filas("SELECT id, nombre, autor, creado, datos_json FROM vplan_plantillas WHERE proyecto_id = $pid ORDER BY nombre, id"));
    }

    public static function eliminar(int $pid, int $id): bool
    {
        $f = self::filas("SELECT nombre, datos_json FROM vplan_plantillas WHERE id = $id AND proyecto_id = $pid")[0] ?? null;
        if (!$f) return false;
        self::db()->query("DELETE FROM vplan_plantillas WHERE id = $id AND proyecto_id = $pid");
        VplanArchivos::soltar($pid, self::archivos(json_decode($f['datos_json'], true) ?: []));
        HistorialCambios::registrar($pid, 'vplan', 'eliminado', "Plantilla de lámina «{$f['nombre']}» eliminada", ['nombre' => $f['nombre']], null, ['lamina', null, $f['nombre']]);
        return true;
    }

    private static function archivos(array $d): array
    {
        $a = [$d['hoja']['simbologia'] ?? null];
        foreach ($d['bloques'] ?? [] as $b) if ($b['tipo'] === 'imagen') $a[] = $b['config']['archivo'] ?? null;
        return array_values(array_filter($a));
    }

    /** Diseño de «plantilla:12» o «lamina:34»; null si no es del proyecto */
    public static function origen(Proyecto $p, string $ref): ?array
    {
        [$tipo, $id] = array_pad(explode(':', $ref, 2), 2, '');
        $id = (int)$id;
        if ($tipo === 'plantilla' && self::disponible()) {
            $f = self::filas("SELECT datos_json FROM vplan_plantillas WHERE id = $id AND proyecto_id = " . (int)$p->id)[0] ?? null;
            $d = $f ? json_decode($f['datos_json'], true) : null;
            return is_array($d) && isset($d['bloques'], $d['hoja']) ? $d : null;
        }
        $l = $tipo === 'lamina' ? VplanLamina::find($id) : null;
        return $l && (int)$l->proyecto_id === (int)$p->id ? self::foto($l) : null;
    }

    // ---------- crear láminas ----------

    /**
     * Lámina nueva con un diseño. `$datos`: titulo, grupo, partida (?int) y filas (copiar también los renglones de las tablas).
     * Con partida, la primera tabla de tareas muestra esa partida y las demás no se copian.
     */
    public static function crear(?array $d, Proyecto $p, VplanPaquete $q, array $datos): VplanLamina
    {
        $partida = (int)($datos['partida'] ?? 0);
        $l = new VplanLamina(['proyecto_id' => (int)$p->id, 'paquete_id' => (int)$q->id, 'partida_id' => $partida ?: null, 'titulo' => mb_substr((string)$datos['titulo'], 0, 200),
            'grupo' => mb_substr((string)($datos['grupo'] ?? ''), 0, 100), 'visible' => 1, 'orden' => VplanLamina::siguienteOrden((int)$q->id)] + ($d ? self::hojaDe($d, $p) : []));
        $l->id = $l->guardar()['id'];
        if (!$d) {
            $l->guardarSeleccion([]);
            $l->bloques();   // arma el diseño inicial
            return $l;
        }
        $conTareas = false;
        $z = 0;
        foreach ($d['bloques'] as $b) {
            $cfg = (array)($b['config'] ?? []);
            if ($b['tipo'] === 'tabla') {
                $t = self::tablaNueva($d['tablas'][(int)($cfg['tabla_id'] ?? 0)] ?? null, $l, !empty($datos['filas']), $z);
                if (!$t) continue;
                $cfg['tabla_id'] = $t;
            } elseif ($b['tipo'] === 'plano' && !empty($cfg['adicional'])) {
                if (!($np = VplanPlanoAdicional::crearEn($l))) continue;
                $cfg = ['plano_id' => (int)$np->id] + array_diff_key($cfg, ['adicional' => 1]);
            } elseif ($b['tipo'] === 'tareas' && $partida) {
                if ($conTareas) continue;
                $conTareas = true;
                $cfg['fuentes'] = [['partida' => $partida, 'actividades' => null]];
                unset($cfg['titulo']);
            } elseif ($b['tipo'] === 'titulo') {
                unset($cfg['texto']);   // vuelve al automático: proyecto y título de la lámina
            }
            self::bloque($l, $b, $cfg, $z++)->guardar();
        }
        $l->olvidarBloques();
        $l->bloques();
        return $l;
    }

    /**
     * Varias láminas de una vez, todas o ninguna. `$items`: [['titulo', 'partida' => ?int], …]
     * @return array{ok:bool, error?:string, ids?:int[]}
     */
    public static function lote(Proyecto $p, VplanPaquete $q, ?array $d, array $items, string $grupo, bool $filas): array
    {
        if (!$items) return ['ok' => false, 'error' => 'Elige al menos una partida o escribe un nombre'];
        if (count($items) > self::MAX_LOTE) return ['ok' => false, 'error' => 'Puedes crear hasta ' . self::MAX_LOTE . ' láminas a la vez'];
        $ids = [];
        $tx = self::abrirTx();
        try {
            foreach ($items as $i) $ids[] = (int)self::crear($d, $p, $q, $i + ['grupo' => $grupo, 'filas' => $filas])->id;
            VplanLamina::normalizarPorGrupos((int)$q->id);
            self::confirmarTx($tx);
        } catch (\Throwable $e) {
            self::cancelarTx($tx);
            error_log('Vplan lote: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudieron crear las láminas. No se creó ninguna.'];
        }
        foreach ($ids as $id) if ($l = VplanLamina::find($id)) Vplan::asegurarRestricciones($l, $p);
        HistorialCambios::registrar((int)$p->id, 'vplan', 'creado', count($ids) . ' láminas creadas en «' . $q->nombre . '»', null, ['laminas' => array_column($items, 'titulo')], ['lamina', null, (string)$q->nombre]);
        return ['ok' => true, 'ids' => $ids];
    }

    // ---------- aplicar un diseño a una lámina que ya existe ----------

    /** @return array{ok:bool, error?:string} Antes de cambiarla deja una copia en «Revisiones» */
    public static function aplicar(array $d, VplanLamina $l, Proyecto $p, array $quien): array
    {
        $tx = self::abrirTx();
        try {
            VplanRevisiones::respaldar($l, 'Copia automática antes de aplicar otro diseño', $quien);
            $tablas = [];
            foreach ($l->tablas() as $t) $tablas[(int)$t->id] = $t->tipo;
            $clave = function (string $tipo, array $c) use ($tablas, $d): string {
                if ($tipo === 'tabla') return 'tabla:' . ($tablas[(int)($c['tabla_id'] ?? 0)] ?? $d['tablas'][(int)($c['tabla_id'] ?? 0)]['tipo'] ?? '');
                if ($tipo === 'plano') return empty($c['plano_id']) && empty($c['adicional']) ? 'plano' : 'plano:adicional';
                if ($tipo === 'imagen') return 'imagen:' . ($c['archivo'] ?? '');
                if ($tipo === 'estampa') return 'estampa:' . ($c['estampa_id'] ?? '');
                if ($tipo === 'logo') return 'logo:' . ($c['cual'] ?? '');
                return $tipo;
            };
            $mios = [];
            foreach ($l->bloques() as $b) $mios[$clave($b->tipo, $b->config())][] = $b;
            $z = 0;
            $n = 0;
            foreach ($d['bloques'] as $b) {
                $src = (array)($b['config'] ?? []);
                $k = $b['tipo'] === 'tabla' ? 'tabla:' . ($d['tablas'][(int)($src['tabla_id'] ?? 0)]['tipo'] ?? '') : $clave($b['tipo'], $src);
                $mio = !empty($mios[$k]) ? array_shift($mios[$k]) : null;
                $cfg = self::mezclar($b['tipo'], $src, $mio?->config(), (int)$l->partida_id);
                if ($cfg === null || ++$n > 80) continue;
                $x = self::bloque($l, $b, $cfg, $z++);
                $x->id = $mio?->id;
                $x->guardar();
            }
            foreach ($mios as $lista) foreach ($lista as $b) {
                if (in_array($b->tipo, self::CONTENIDO, true)) {   // no tiene lugar en el diseño: se queda donde estaba, encima
                    $b->z = $z++;
                    $b->guardar();
                } else {
                    $b->eliminar();
                }
            }
            $hoja = self::hojaDe($d, $p);
            unset($hoja['supervisor']);
            if ($l->simbologia || $l->simbologia_grafico_id) unset($hoja['simbologia'], $hoja['simbologia_grafico_id']);
            foreach ($hoja as $c => $v) $l->$c = $v;
            $l->restr_auto = 0;
            $l->guardar();
            $l->reservarVersion('diseno', '', true);
            self::confirmarTx($tx);
        } catch (\Throwable $e) {
            self::cancelarTx($tx);
            error_log('Vplan aplicar diseño: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo aplicar el diseño a «' . $l->titulo . '». Esa lámina quedó como estaba.'];
        }
        $l->olvidarBloques();
        VplanRevisiones::podar($l, $p);
        Vplan::asegurarRestricciones($l, $p);
        HistorialCambios::registrar((int)$p->id, 'vplan', 'modificado', "Diseño aplicado a la lámina «{$l->titulo}»", null, null, ['lamina', (int)$l->id, (string)$l->titulo]);
        return ['ok' => true];
    }

    /** Configuración que resulta de poner el estilo `$src` sobre el bloque `$mio`; null = ese bloque no se agrega */
    private static function mezclar(string $tipo, array $src, ?array $mio, int $partida): ?array
    {
        switch ($tipo) {
            case 'plano':
                return $mio ?? (empty($src['adicional']) ? $src : null);   // un plano adicional vacío no aporta nada
            case 'tabla': case 'estampa':
                return $mio ?? ($tipo === 'estampa' ? $src : null);
            case 'tareas':
                $c = array_diff_key($src, ['fuentes' => 1, 'titulo' => 1]);
                $c['fuentes'] = $mio ? ($mio['fuentes'] ?? []) : ($partida ? [['partida' => $partida, 'actividades' => null]] : []);
                if (!empty($mio['titulo'])) $c['titulo'] = $mio['titulo'];
                if (!empty($mio['columnas'])) {   // sus columnas de texto tienen datos capturados
                    $c['columnas'] = $mio['columnas'];
                    if (!empty($mio['orden'])) $c['orden'] = $mio['orden']; else unset($c['orden']);
                }
                return $c;
            case 'titulo': case 'supervisor': case 'fecha': case 'texto':
                $c = $src;
                if ($mio) $c['texto'] = $mio['texto'] ?? '';
                elseif ($tipo !== 'texto') $c['texto'] = '';
                return $c;
            default:
                return $src;
        }
    }

    // ---------- piezas ----------

    private static function bloque(VplanLamina $l, array $b, array $cfg, int $z): VplanBloque
    {
        $x = new VplanBloque(['lamina_id' => (int)$l->id, 'tipo' => $b['tipo'], 'x' => $b['x'], 'y' => $b['y'], 'w' => $b['w'], 'h' => $b['h'], 'z' => $z]);
        $x->setConfig($cfg);
        return $x;
    }

    private static function hojaDe(array $d, Proyecto $p): array
    {
        $h = array_intersect_key((array)$d['hoja'], array_flip(self::HOJA));
        if (!empty($h['simbologia']) && !is_file(Imagenes::CARPETA_VPLAN . '/' . basename((string)$h['simbologia']))) $h['simbologia'] = null;
        $g = !empty($h['simbologia_grafico_id']) ? \Model\Grafico::find((int)$h['simbologia_grafico_id']) : null;
        if (!$g || (int)$g->proyecto_id !== (int)$p->id) $h['simbologia_grafico_id'] = null;
        return $h;
    }

    /** Copia de una tabla de la plantilla dentro de la lámina; null si ahí no se puede (la de materiales nace de las marcas) */
    private static function tablaNueva(?array $t, VplanLamina $l, bool $filas, int $orden): ?int
    {
        if (!$t || $t['tipo'] === 'materiales') return null;
        $n = new VplanTabla(['proyecto_id' => (int)$l->proyecto_id, 'titulo' => $t['titulo'], 'tipo' => $t['tipo'], 'columnas_json' => $t['columnas'], 'punch_config' => $t['config'],
            'nombre_interno' => mb_substr($t['nombre'], 0, 85) . ' · ' . mb_substr((string)$l->titulo, 0, 60)]);
        $n->id = $n->guardar()['id'];
        if ($filas && $t['filas']) $n->guardarFilas($t['filas']);
        if (!empty($t['auto'])) $n->marcarAutoGenerada(true);
        self::db()->query('INSERT INTO vplan_lamina_tablas (lamina_id, tabla_id, orden) VALUES (' . (int)$l->id . ', ' . (int)$n->id . ', ' . $orden . ')');
        return (int)$n->id;
    }

    /** [['titulo','partida'], …] desde las partidas elegidas (del proyecto) o desde una lista de nombres, uno por renglón */
    public static function items(Proyecto $p, array $partidas, string $nombres): array
    {
        $out = [];
        foreach (array_unique(array_filter(array_map('intval', array_filter($partidas, 'is_scalar')))) as $id) {
            $x = Partida::find($id);
            if ($x && (int)$x->proyecto_id === (int)$p->id) $out[] = ['titulo' => (string)$x->nombre, 'partida' => $id];
        }
        foreach (preg_split('/\R/u', $nombres) as $n) {
            $n = mb_substr(trim(preg_replace('/\s+/u', ' ', $n)), 0, 200);
            if ($n !== '') $out[] = ['titulo' => $n];
        }
        return $out;
    }
}
