<?php

namespace Classes;

use Model\Proyecto;
use Model\VplanBloque;
use Model\VplanLamina;
use Model\VplanPlanoAdicional;
use Model\VplanRevision;
use Model\VplanTabla;

/**
 * Revisiones de una lámina (Rev. A, B…). Emitir guarda el diseño, los planos y el dibujo tal como están y congela el PDF que
 * se entrega. Restaurar devuelve eso a la lámina y antes guarda el estado actual como copia automática. Los datos vivos
 * (tareas, fechas de recovery, contenido de las tablas) no se restauran: están en el PDF, que es la evidencia.
 */
class VplanRevisiones
{
    use AccesoDb;

    /** Copias automáticas que se conservan por lámina */
    private const RESPALDOS = 5;
    private const CAMPOS = ['titulo', 'supervisor', 'ancho_mm', 'alto_mm', 'preset', 'recovery_cols', 'recovery_n', 'guias_json', 'simbologia', 'simbologia_grafico_id', 'plano', 'marcas_json', 'marcas_png', 'marcas_estados_hash'];

    public static function carpeta(int $pid): string
    {
        return __DIR__ . '/../storage/archivos/' . $pid . '/vplan';
    }

    public static function rutaPdf(VplanRevision $r, int $pid): ?string
    {
        $ruta = $r->pdf ? self::carpeta($pid) . '/' . basename($r->pdf) : '';
        return $ruta !== '' && is_file($ruta) ? $ruta : null;
    }

    /** Siguiente código a partir del anterior: A → B, Z → AA, 3 → 4, «R02» → «R03» */
    public static function siguiente(?string $codigo): string
    {
        $c = trim((string)$codigo);
        if ($c === '') return 'A';
        if (preg_match('/^(.*?)(\d+)$/', $c, $m)) return $m[1] . str_pad((string)((int)$m[2] + 1), strlen($m[2]), '0', STR_PAD_LEFT);
        if (preg_match('/^(.*?)([A-Za-z]+)$/', $c, $m)) { $x = $m[2]; $x++; return $m[1] . $x; }
        return $c . '1';
    }

    /** Versiones de diseño y dibujo: si cambian después de emitir, la revisión ya no refleja la lámina */
    public static function versiones(VplanLamina $l): string
    {
        $l = VplanLamina::find((int)$l->id) ?? $l;
        $v = 'd' . (int)$l->version_diseno . 'm' . (int)$l->version_marcas;
        foreach (VplanPlanoAdicional::deLamina((int)$l->id) as $p) if (!$p->sin_bloque) $v .= 'p' . (int)$p->id . '.' . (int)$p->version_marcas;
        return strlen($v) > 250 ? md5($v) : $v;
    }

    /** El estado de la lámina. La imagen compuesta se copia: la original se reemplaza en cada guardado del dibujo */
    private static function foto(VplanLamina $l): array
    {
        $d = ['v' => 1, 'lamina' => [], 'bloques' => [], 'planos' => []];
        foreach (self::CAMPOS as $c) $d['lamina'][$c] = $l->$c;
        $d['lamina']['marcas_png'] = Imagenes::copiarVplan($l->marcas_png);
        $usados = [];
        foreach ($l->bloques() as $b) {
            $d['bloques'][] = ['tipo' => $b->tipo, 'x' => (float)$b->x, 'y' => (float)$b->y, 'w' => (float)$b->w, 'h' => (float)$b->h, 'z' => (int)$b->z, 'config' => $b->config()];
            if ($b->tipo === 'plano' && !empty($b->config()['plano_id'])) $usados[(int)$b->config()['plano_id']] = true;
        }
        foreach (array_intersect_key(VplanPlanoAdicional::deLamina((int)$l->id), $usados) as $id => $p) {
            $d['planos'][$id] = ['plano' => $p->plano, 'marcas_json' => $p->marcas_json, 'marcas_png' => Imagenes::copiarVplan($p->marcas_png), 'marcas_estados_hash' => $p->marcas_estados_hash];
        }
        return $d;
    }

    private static function insertar(VplanLamina $l, string $tipo, string $codigo, string $motivo, array $quien): VplanRevision
    {
        $r = new VplanRevision(['lamina_id' => (int)$l->id, 'tipo' => $tipo, 'codigo' => mb_substr($codigo, 0, 20), 'motivo' => mb_substr($motivo, 0, 300),
            'datos_json' => json_encode(self::foto($l), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'versiones' => self::versiones($l),
            'autor' => mb_substr((string)($quien['nombre'] ?? ''), 0, 150), 'autor_id' => (int)($quien['id'] ?? 0) ?: null]);
        $r->id = $r->guardar()['id'] ?? null;
        if (!$r->id) throw new \RuntimeException('No se pudo guardar la revisión');
        return $r;
    }

    /** @return array{ok:bool, error?:string, revision?:VplanRevision} */
    public static function emitir(VplanLamina $l, Proyecto $p, string $codigo, string $motivo, array $quien): array
    {
        $codigo = trim(preg_replace('/\s+/', ' ', $codigo));
        if ($codigo === '' || mb_strlen($codigo) > 20) return ['ok' => false, 'error' => 'Escribe el código de la revisión (hasta 20 caracteres)'];
        foreach (VplanRevision::deLamina((int)$l->id, 'emitida') as $r) {
            if (mb_strtolower($r->codigo) === mb_strtolower($codigo)) return ['ok' => false, 'error' => "Esta lámina ya tiene la revisión $codigo"];
        }
        $bytes = 0;
        foreach (array_merge([$l], VplanPlanoAdicional::deLamina((int)$l->id)) as $x) $bytes += $x->marcas_png ? (int)@filesize(Imagenes::CARPETA_VPLAN . '/' . basename($x->marcas_png)) : 0;
        if (!Almacenamiento::cabe((int)$p->id, $bytes * 2)) return ['ok' => false, 'error' => Almacenamiento::mensajeLleno((int)$p->id)];
        $r = null;
        $tmp = null;
        try {
            // Primero la revisión: así su código ya sale en el cajetín del PDF que se congela
            $r = self::insertar($l, 'emitida', $codigo, trim($motivo), $quien);
            $exp = new Exportadores\VplanPdfExporter($p);
            $exp->setLaminas([(int)$l->id]);
            $tmp = $exp->generar('vplan-rev-' . (int)$r->id . '-' . bin2hex(random_bytes(4)));
            $dir = self::carpeta((int)$p->id);
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $r->pdf = bin2hex(random_bytes(16)) . '.pdf';
            if (!\Model\Archivo::reemplazarContenido($tmp, $dir . '/' . $r->pdf)) throw new \RuntimeException('No se pudo guardar el PDF de la revisión');
            self::db()->query("UPDATE vplan_revisiones SET pdf = '" . self::esc($r->pdf) . "' WHERE id = " . (int)$r->id);
        } catch (\Throwable $e) {
            if ($tmp) @unlink($tmp);
            if ($r) self::eliminar($r, (int)$p->id);
            error_log('Vplan emitir revisión: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo generar el PDF de la revisión. No se guardó nada.'];
        }
        HistorialCambios::registrar((int)$p->id, 'vplan', 'creado', "Revisión $codigo de la lámina «{$l->titulo}» emitida", null, ['codigo' => $codigo, 'motivo' => $r->motivo], ['lamina', (int)$l->id, (string)$l->titulo]);
        return ['ok' => true, 'revision' => $r];
    }

    /** Copia automática del estado actual, para volver atrás desde «Revisiones» después de un cambio grande */
    public static function respaldar(VplanLamina $l, string $motivo, array $quien): void
    {
        self::insertar($l, 'respaldo', 'Antes', $motivo, $quien);
    }

    /** Deja solo las últimas copias automáticas. Va fuera de la transacción: borra archivos */
    public static function podar(VplanLamina $l, Proyecto $p): void
    {
        foreach (array_slice(VplanRevision::deLamina((int)$l->id, 'respaldo'), self::RESPALDOS) as $vieja) self::eliminar($vieja, (int)$p->id);
    }

    /** @return array{ok:bool, error?:string, omitidas?:int} omitidas: tablas de la revisión que ya no existen */
    public static function restaurar(VplanLamina $l, Proyecto $p, VplanRevision $r, array $quien): array
    {
        $d = json_decode((string)$r->datos_json, true);
        if (!is_array($d) || empty($d['lamina']) || !isset($d['bloques'])) return ['ok' => false, 'error' => 'Los datos de esta revisión no se pueden leer'];
        $omitidas = 0;
        $sueltos = array_filter([$l->marcas_png]);
        $tx = self::abrirTx();
        try {
            self::insertar($l, 'respaldo', 'Antes de ' . $r->codigo, 'Copia automática antes de restaurar la revisión ' . $r->codigo, $quien);
            foreach (self::CAMPOS as $c) $l->$c = $d['lamina'][$c] ?? null;
            $l->titulo = (string)$l->titulo;
            $l->supervisor = (string)$l->supervisor;
            $l->marcas_png = Imagenes::copiarVplan($l->marcas_png);
            if ($l->simbologia_grafico_id && !\Model\Grafico::find($l->simbologia_grafico_id)) $l->simbologia_grafico_id = null;

            // Planos adicionales: si el registro ya no está se crea otro y el bloque apunta al nuevo
            $mios = VplanPlanoAdicional::deLamina((int)$l->id);
            $ids = [];
            foreach ((array)($d['planos'] ?? []) as $id => $x) {
                $pl = $mios[(int)$id] ?? VplanPlanoAdicional::crearEn($l);
                if (!$pl) continue;
                if ($pl->marcas_png) $sueltos[] = $pl->marcas_png;
                foreach (['plano', 'marcas_json', 'marcas_estados_hash'] as $c) $pl->$c = $x[$c] ?? null;
                $pl->marcas_png = Imagenes::copiarVplan($x['marcas_png'] ?? null);
                $pl->guardar();
                $pl->reservarVersion('marcas', '', true);
                $ids[(int)$id] = (int)$pl->id;
            }

            $tablas = array_map(fn($t) => (int)$t->id, $l->tablas());
            $enRevision = [];
            VplanBloque::ejecutar('DELETE FROM vplan_bloques WHERE lamina_id = ' . (int)$l->id);
            foreach ($d['bloques'] as $b) {
                $cfg = (array)($b['config'] ?? []);
                if ($b['tipo'] === 'tabla') {
                    $t = VplanTabla::find((int)($cfg['tabla_id'] ?? 0));
                    if (!$t || (int)$t->proyecto_id !== (int)$p->id) { $omitidas++; continue; }
                    $enRevision[] = (int)$t->id;
                    if (!in_array((int)$t->id, $tablas, true)) self::db()->query('INSERT IGNORE INTO vplan_lamina_tablas (lamina_id, tabla_id, orden) VALUES (' . (int)$l->id . ', ' . (int)$t->id . ', ' . (int)$b['z'] . ')');
                }
                if ($b['tipo'] === 'plano' && !empty($cfg['plano_id'])) {
                    if (empty($ids[(int)$cfg['plano_id']])) continue;
                    $cfg['plano_id'] = $ids[(int)$cfg['plano_id']];
                }
                $n = new VplanBloque(['lamina_id' => (int)$l->id] + $b);
                $n->setConfig($cfg);
                $n->guardar();
            }
            // Las tablas que se agregaron después se sacan de la lámina; siguen en «Tablas adicionales»
            foreach (array_diff($tablas, $enRevision) as $tid) self::db()->query('DELETE FROM vplan_lamina_tablas WHERE lamina_id = ' . (int)$l->id . " AND tabla_id = $tid");
            $l->restr_auto = 0;
            $l->guardar();
            $l->reservarVersion('marcas', '', true);
            $l->reservarVersion('diseno', '', true);
            VplanPlanoAdicional::anotarSueltos($l);
            self::confirmarTx($tx);
        } catch (\Throwable $e) {
            self::cancelarTx($tx);
            error_log('Vplan restaurar revisión: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo restaurar la revisión. La lámina quedó como estaba.'];
        }
        $l->olvidarBloques();
        VplanArchivos::soltar((int)$p->id, $sueltos);
        Vplan::asegurarRestricciones($l, $p);
        self::podar($l, $p);
        HistorialCambios::registrar((int)$p->id, 'vplan', 'modificado', "Lámina «{$l->titulo}» restaurada a la revisión {$r->codigo}", null, null, ['lamina', (int)$l->id, (string)$l->titulo]);
        return ['ok' => true, 'omitidas' => $omitidas];
    }

    /** Nombres de archivo de uploads/vplan que guarda una revisión. `$propias`: solo las copias que nadie más usa */
    public static function archivos(?string $datos, bool $propias = false): array
    {
        $d = json_decode((string)$datos, true) ?: [];
        $out = [];
        foreach (array_merge([$d['lamina'] ?? []], array_values($d['planos'] ?? [])) as $x) {
            $out[] = $x['marcas_png'] ?? null;
            if (!$propias) $out = array_merge($out, [$x['plano'] ?? null, $x['simbologia'] ?? null], \Model\Grafico::imagenesDe($x['marcas_json'] ?? null));
        }
        return array_values(array_unique(array_filter($out)));
    }

    public static function eliminar(VplanRevision $r, int $pid): void
    {
        $datos = $r->datos_json ?? (self::filas('SELECT datos_json FROM vplan_revisiones WHERE id = ' . (int)$r->id)[0]['datos_json'] ?? '');
        if ($r->pdf) @unlink(self::carpeta($pid) . '/' . basename($r->pdf));
        self::db()->query('DELETE FROM vplan_revisiones WHERE id = ' . (int)$r->id);
        foreach (self::archivos($datos, true) as $a) Imagenes::eliminarVplan($a);
        VplanArchivos::soltar($pid, self::archivos($datos));   // planos o imágenes que solo guardaba esta revisión
    }

    /** Bytes de las revisiones del proyecto: el PDF y su copia de la imagen compuesta */
    public static function bytes(int $pid): int
    {
        if (!VplanPlanoAdicional::disponible()) return 0;
        $t = 0;
        foreach (self::filas("SELECT r.pdf, r.datos_json FROM vplan_revisiones r JOIN vplan_laminas l ON l.id = r.lamina_id WHERE l.proyecto_id = $pid") as $f) {
            if ($f['pdf']) $t += (int)@filesize(self::carpeta($pid) . '/' . basename($f['pdf']));
            foreach (self::archivos($f['datos_json'], true) as $a) $t += (int)@filesize(Imagenes::CARPETA_VPLAN . '/' . basename($a));
        }
        return $t;
    }

    /** Lista para la ventana de revisiones */
    public static function lista(VplanLamina $l): array
    {
        $ahora = self::versiones($l);
        $vigente = true;
        return array_map(function ($r) use ($ahora, &$vigente) {
            $esVigente = $r->tipo === 'emitida' && $vigente;
            if ($esVigente) $vigente = false;
            return ['id' => (int)$r->id, 'tipo' => $r->tipo, 'codigo' => $r->codigo, 'motivo' => $r->motivo, 'autor' => $r->autor, 'fecha' => formatear_fecha(substr((string)$r->creado, 0, 10)) . ' ' . substr((string)$r->creado, 11, 5),
                'pdf' => (bool)$r->pdf, 'vigente' => $esVigente, 'cambios' => $esVigente && $r->versiones !== $ahora];
        }, VplanRevision::deLamina((int)$l->id));
    }
}
