<?php

namespace Model;

class VplanLamina extends ActiveRecord
{
    protected static $tabla = 'vplan_laminas';
    protected static $columnasDB = ['id', 'proyecto_id', 'paquete_id', 'partida_id', 'titulo', 'supervisor', 'ancho_mm', 'alto_mm', 'preset', 'recovery_cols', 'recovery_n', 'restr_auto', 'plano', 'simbologia', 'simbologia_grafico_id', 'marcas_json', 'marcas_png', 'marcas_estados_hash', 'materiales_tabla_id', 'guias_json', 'orden', 'visible', 'grupo'];

    public $id, $proyecto_id, $paquete_id, $partida_id, $titulo, $supervisor, $ancho_mm, $alto_mm, $preset, $recovery_cols, $recovery_n, $restr_auto, $plano, $simbologia, $simbologia_grafico_id, $marcas_json, $marcas_png, $marcas_estados_hash, $materiales_tabla_id, $guias_json, $orden, $visible, $grupo;
    // Unión (solo lectura)
    public $partida_nombre;
    // Las maneja su propio SQL (no `guardar()`): versión para avisar si dos personas editan, y papelera
    public $version_marcas, $version_diseno, $eliminada_en, $eliminada_por;

    /** Máximo de columnas de Recovery en una lámina */
    public const MAX_RECOVERY = 6;

    public function __construct($args = [])
    {
        foreach (static::$columnasDB as $c) {
            $this->$c = $args[$c] ?? null;
        }
        $this->titulo = $args['titulo'] ?? '';
        $this->supervisor = $args['supervisor'] ?? '';
        $this->orden = (int)($args['orden'] ?? 0);
        $this->visible = (int)($args['visible'] ?? 1);
        $this->grupo = $args['grupo'] ?? '';
        $this->ancho_mm = (int)($args['ancho_mm'] ?? 432);
        $this->alto_mm = (int)($args['alto_mm'] ?? 279);
        $this->preset = $args['preset'] ?? 'tabloide';
        $this->recovery_cols = (int)($args['recovery_cols'] ?? 0);
        $this->recovery_n = max(0, min(self::MAX_RECOVERY, (int)($args['recovery_n'] ?? 0)));
        $this->restr_auto = (int)($args['restr_auto'] ?? 0);
    }

    public function validar(): array
    {
        self::$alertas = [];
        if (!trim($this->titulo)) self::$alertas['error'][] = 'El título de la lámina es obligatorio';
        return self::$alertas;
    }

    private static ?bool $conSeguridad = null;

    /** ¿Está aplicada `migracion_vplan_seguridad.sql`? Sin ella todo funciona como antes (sin versiones ni papelera) */
    public static function conSeguridad(): bool
    {
        if (self::$conSeguridad !== null) return self::$conSeguridad;
        try {
            $r = self::$db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE()
                AND ((table_name = 'vplan_laminas' AND column_name IN ('version_marcas','version_diseno','eliminada_en','eliminada_por'))
                  OR (table_name = 'vplan_paquetes' AND column_name IN ('eliminada_en','eliminada_por'))
                  OR (table_name = 'vplan_archivos_sueltos' AND column_name = 'archivo'))");
            return self::$conSeguridad = (int)$r->fetch_row()[0] === 7;
        } catch (\Throwable $e) {
            return self::$conSeguridad = false;
        }
    }

    /** Condición SQL que deja fuera lo que está en la papelera ('' sin la migración) */
    public static function sqlVivas(string $alias = ''): string
    {
        return self::conSeguridad() ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'eliminada_en IS NULL' : '';
    }

    /** Una lámina de la papelera no existe para el resto de la plataforma (usa `conPapelera()` para restaurarla o borrarla) */
    public static function find($id)
    {
        $l = parent::find($id);
        return $l && $l->eliminada_en ? null : $l;
    }

    public static function conPapelera(int $id): ?self
    {
        return parent::find($id) ?: null;
    }

    /**
     * Reserva el siguiente número de versión antes de escribir. `$cual`: 'marcas' o 'diseno'; `$vista` es la versión que
     * tenía quien guarda. Devuelve la nueva, o null si otra sesión guardó antes. La comparación y el aumento son una
     * sola sentencia: dos guardados simultáneos no pueden ganar los dos.
     */
    public function reservarVersion(string $cual, string $vista, bool $forzar = false): ?int
    {
        if (!self::conSeguridad()) return 0;
        $col = $cual === 'diseno' ? 'version_diseno' : 'version_marcas';
        $id = (int)$this->id;
        $cond = $forzar || $vista === '' ? '' : " AND $col = " . (int)$vista;
        self::$db->query("UPDATE vplan_laminas SET $col = LAST_INSERT_ID($col + 1) WHERE id = $id$cond");
        if (self::$db->affected_rows < 1) return null;
        return $this->$col = (int)self::$db->insert_id;
    }

    /** Láminas del proyecto que están en la papelera, la más reciente primero */
    public static function enPapelera(int $proyectoId): array
    {
        if (!self::conSeguridad()) return [];
        return self::consultarSQL("SELECT * FROM vplan_laminas WHERE proyecto_id = $proyectoId AND eliminada_en IS NOT NULL ORDER BY eliminada_en DESC, id DESC");
    }

    public static function deProyecto(int $proyectoId): array
    {
        return self::consultarSQL(
            "SELECT l.*, p.nombre AS partida_nombre FROM vplan_laminas l
             LEFT JOIN partidas p ON p.id = l.partida_id
             LEFT JOIN vplan_paquetes q ON q.id = l.paquete_id
             WHERE l.proyecto_id = $proyectoId" . self::sqlVivas('l') . " ORDER BY COALESCE(q.orden, 9999), q.id, l.orden, l.id"
        );
    }

    /**
     * Ordena las láminas por grupos: primero el grupo vacío y después cada grupo según
     * su primera aparición; dentro de cada grupo conserva el orden y el id. Respeta los
     * bloques de paquete (Vplan) en el orden en que llegan.
     *
     * @param VplanLamina[] $laminas
     * @return VplanLamina[]
     */
    public static function ordenarPorGrupos(array $laminas): array
    {
        if (count($laminas) < 2) return array_values($laminas);
        $paquetes = [];
        foreach ($laminas as $l) $paquetes[(int)($l->paquete_id ?? 0)][] = $l;
        $out = [];
        foreach ($paquetes as $lista) {
            $grupos = [];
            $ordenGrupos = [];
            foreach ($lista as $l) {
                $g = trim((string)($l->grupo ?? ''));
                if (!array_key_exists($g, $grupos)) {
                    $grupos[$g] = [];
                    $ordenGrupos[] = $g;
                }
                $grupos[$g][] = $l;
            }
            // El grupo vacío (sin clasificar) va primero, como en la Lista del gestor.
            if (in_array('', $ordenGrupos, true)) {
                $ordenGrupos = array_values(array_filter($ordenGrupos, fn($g) => $g !== ''));
                array_unshift($ordenGrupos, '');
            }
            foreach ($ordenGrupos as $g) {
                usort($grupos[$g], fn($a, $b) => [(int)$a->orden, (int)$a->id] <=> [(int)$b->orden, (int)$b->id]);
                foreach ($grupos[$g] as $l) $out[] = $l;
            }
        }
        return $out;
    }

    /** Renumera 1..N juntando los grupos y conservando el orden dentro de cada uno */
    public static function normalizarPorGrupos(int $paqueteId): int
    {
        $paquete = VplanPaquete::find($paqueteId);
        if (!$paquete) return 0;
        $laminas = self::ordenarPorGrupos($paquete->laminas());
        foreach ($laminas as $i => $l) {
            self::$db->query("UPDATE vplan_laminas SET orden = " . ($i + 1) . " WHERE id = " . (int)$l->id);
        }
        return count($laminas);
    }

    /** Láminas visibles del proyecto en el orden de los Vplan (lo que sale en el PDF de «todas») */
    public static function visiblesDeProyecto(int $proyectoId, ?int $paqueteId = null): array
    {
        $laminas = array_values(array_filter(self::deProyecto($proyectoId), fn($l) => (int)$l->visible === 1 && (!$paqueteId || (int)$l->paquete_id === $paqueteId)));
        return self::ordenarPorGrupos($laminas);
    }

    public static function siguienteOrden(int $paqueteId): int
    {
        return (int)self::$db->query("SELECT COALESCE(MAX(orden),0)+1 FROM vplan_laminas WHERE paquete_id = $paqueteId")->fetch_row()[0];
    }

    /** Intercambia el lugar con la lámina vecina del mismo grupo (dir -1 sube, +1 baja) */
    public function mover(int $dir): void
    {
        $laminas = VplanPaquete::find($this->paquete_id)?->laminas() ?? [];
        $i = null;
        foreach ($laminas as $idx => $l) if ((int)$l->id === (int)$this->id) { $i = $idx; break; }
        if ($i === null) return;
        $j = $i + ($dir < 0 ? -1 : 1);
        if ($j < 0 || $j >= count($laminas)) return;
        // No cruzar grupos: la lámina se mueve solo dentro de su bloque.
        if (trim((string)$laminas[$j]->grupo) !== trim((string)$this->grupo)) return;
        $ordenAnterior = (int)$this->orden;
        $ids = array_map(fn($l) => (int)$l->id, $laminas);
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        foreach ($ids as $orden => $id) {
            self::$db->query("UPDATE vplan_laminas SET orden = " . ($orden + 1) . " WHERE id = $id");
            if ($id === (int)$this->id) $this->orden = $orden + 1;   // el objeto también queda al día
        }
        $this->auditarOrden($ordenAnterior);
    }

    /** La coloca en la posición $pos (0 = primera) del Vplan: la Galería del gestor la arrastra hasta ahí */
    public function ordenar(int $pos): void
    {
        $laminas = VplanPaquete::find($this->paquete_id)?->laminas() ?? [];
        if (count($laminas) < 2) return;
        $porId = [];
        $i = null;
        foreach ($laminas as $idx => $l) {
            $porId[(int)$l->id] = $l;
            if ((int)$l->id === (int)$this->id) $i = $idx;
        }
        if ($i === null) return;
        $ordenAnterior = (int)$this->orden;
        $ids = array_map(fn($l) => (int)$l->id, $laminas);
        array_splice($ids, $i, 1);
        // Limitar el destino al bloque del grupo: no se puede salir de él arrastrando.
        $grupo = trim((string)$this->grupo);
        $primero = null;
        $ultimo = null;
        foreach ($ids as $idx => $id) {
            if (trim((string)($porId[$id]->grupo ?? '')) !== $grupo) continue;
            if ($primero === null) $primero = $idx;
            $ultimo = $idx;
        }
        if ($primero === null) return;   // el grupo no tiene otras láminas: no hay nada que reordenar
        $pos = max($primero, min($ultimo + 1, $pos));
        array_splice($ids, $pos, 0, [(int)$this->id]);
        foreach ($ids as $orden => $id) {
            self::$db->query("UPDATE vplan_laminas SET orden = " . ($orden + 1) . " WHERE id = $id");
            if ($id === (int)$this->id) $this->orden = $orden + 1;   // el objeto también queda al día
        }
        $this->auditarOrden($ordenAnterior);
    }

    /** Deja constancia del cambio de orden de esta lámina (los movimientos usan SQL directo). */
    private function auditarOrden(int $antes): void
    {
        if ($antes === (int)$this->orden) return;
        \Classes\HistorialCambios::registrar(
            (int)$this->proyecto_id,
            'vplan',
            'modificado',
            'Lámina «' . $this->titulo . '» reordenada',
            ['orden' => $antes],
            ['orden' => (int)$this->orden],
            ['lamina', (int)$this->id, (string)$this->titulo]
        );
    }

    /** Renumera las láminas de un Vplan 1..N respetando el orden actual (limpia huecos y duplicados) */
    public static function normalizarOrden(int $paqueteId): int
    {
        $ids = array_map(fn($l) => (int)$l->id, self::consultarSQL(
            "SELECT id FROM vplan_laminas WHERE paquete_id = $paqueteId" . self::sqlVivas() . " ORDER BY orden, id"
        ));
        foreach ($ids as $i => $id) self::$db->query("UPDATE vplan_laminas SET orden = " . ($i + 1) . " WHERE id = $id");
        return count($ids);
    }

    /**
     * Copia el diseño de la lámina como una lámina nueva del mismo Vplan: tamaño, bloques, tablas (copias
     * independientes con sus renglones), simbología y supervisor. NO copia el plano ni las marcas: se sube el del área nueva.
     */
    public function duplicar(): self
    {
        $origen = $this->bloques();
        $copia = new self([
            'proyecto_id' => $this->proyecto_id, 'paquete_id' => $this->paquete_id, 'partida_id' => $this->partida_id,
            'titulo' => mb_substr((string)$this->titulo, 0, 180) . ' (copia)', 'supervisor' => $this->supervisor,
            'ancho_mm' => $this->ancho_mm, 'alto_mm' => $this->alto_mm, 'preset' => $this->preset, 'recovery_cols' => $this->recovery_cols, 'recovery_n' => $this->recovery_n, 'guias_json' => $this->guias_json,
            'restr_auto' => $this->restr_auto, 'simbologia_grafico_id' => $this->simbologia_grafico_id, 'grupo' => $this->grupo, 'visible' => 1,
            'orden' => self::siguienteOrden((int)$this->paquete_id),
        ]);
        if ($this->simbologia && \Classes\Almacenamiento::cabe((int)$this->proyecto_id, (int)@filesize(\Classes\Imagenes::CARPETA_VPLAN . '/' . basename($this->simbologia)))) {
            $copia->simbologia = \Classes\Imagenes::copiarVplan($this->simbologia);
        }
        $copia->id = $copia->guardar()['id'];
        self::normalizarPorGrupos((int)$this->paquete_id);
        $porId = [];
        foreach ($this->tablas() as $t) $porId[(int)$t->id] = $t;
        $nuevas = [];
        foreach ($origen as $b) {
            $nb = new VplanBloque(['lamina_id' => $copia->id, 'tipo' => $b->tipo, 'x' => $b->x, 'y' => $b->y, 'w' => $b->w, 'h' => $b->h, 'z' => $b->z]);
            $cfg = $b->config();
            if ($b->tipo === 'tabla') {
                $t = $porId[(int)($cfg['tabla_id'] ?? 0)] ?? null;
                if (!$t || $t->esMateriales()) continue;   // la lámina nueva no tiene marcas: su tabla de materiales nace vacía
                $nt = $t->duplicar();
                $nt->nombre_interno = mb_substr($t->etiqueta(), 0, 120) . ' · ' . mb_substr((string)$copia->titulo, 0, 60);
                $nt->guardar();
                if ($t->esAutoGenerada()) $nt->marcarAutoGenerada(true);
                self::$db->query("INSERT INTO vplan_lamina_tablas (lamina_id, tabla_id, orden) VALUES (" . (int)$copia->id . ", " . (int)$nt->id . ", " . (int)$b->z . ")");
                $cfg['tabla_id'] = (int)$nt->id;
            }
            if ($b->tipo === 'plano' && !empty($cfg['plano_id'])) {   // como el principal: el hueco se copia, la imagen se sube
                $np = VplanPlanoAdicional::crearEn($copia);
                if (!$np) continue;
                $cfg['plano_id'] = (int)$np->id;
            }
            $nb->setConfig($cfg);
            $nb->guardar();
        }
        return $copia;
    }

    /** Tablas adicionales de la lámina, en orden */
    public function tablas(): array
    {
        return VplanTabla::consultarSQL(
            "SELECT t.* FROM vplan_tablas t JOIN vplan_lamina_tablas lt ON lt.tabla_id = t.id
             WHERE lt.lamina_id = " . (int)$this->id . " ORDER BY lt.orden, t.id"
        );
    }

    public function agregarTabla(int $tablaId): void
    {
        $id = (int)$this->id;
        $orden = (int)self::$db->query("SELECT COALESCE(MAX(orden),0)+1 FROM vplan_lamina_tablas WHERE lamina_id = $id")->fetch_row()[0];
        self::$db->query("INSERT IGNORE INTO vplan_lamina_tablas (lamina_id, tabla_id, orden) VALUES ($id, " . (int)$tablaId . ", $orden)");
        $this->bloquesCache = null;
        $this->bloques();   // crea el bloque de la tabla nueva
    }

    public function quitarTabla(int $tablaId): void
    {
        self::$db->query("DELETE FROM vplan_lamina_tablas WHERE lamina_id = " . (int)$this->id . " AND tabla_id = " . (int)$tablaId);
        $this->bloquesCache = null;
        $this->bloques();   // retira su bloque
    }

    private ?array $bloquesCache = null;

    public function olvidarBloques(): void
    {
        $this->bloquesCache = null;
    }

    /**
     * Bloques de la lámina. Una lámina anterior a los bloques se convierte aquí, la primera vez que se pide, a un
     * diseño idéntico al que tenía. Además cada tabla adicional de la lámina tiene su bloque (se crea o se retira).
     * @return \Model\VplanBloque[]
     */
    /**
     * Renueva las imágenes vinculadas (bloques «imagen» con `ref`) cuyo origen cambió: copia propia nueva del archivo actual.
     * Un símbolo SVG no se puede copiar en el servidor (se queda como está hasta que se vuelva a insertar).
     */
    public function sincronizarImagenes(array $bloques): void
    {
        foreach ($bloques as $b) {
            if ($b->tipo !== 'imagen') continue;
            $c = $b->config();
            if (empty($c['ref'])) continue;
            $o = \Classes\ImagenVinculada::actual((string)$c['ref'], (int)$this->proyecto_id);
            if (!$o || $o['token'] === ($c['refv'] ?? '')) continue;
            if (!\Classes\Almacenamiento::cabe((int)$this->proyecto_id, (int)@filesize($o['ruta']))) continue;
            $nuevo = preg_match('/\.svg$/i', $o['ruta']) ? null : \Classes\Imagenes::guardarGrande($o['ruta'], 1600);
            if (!$nuevo) continue;
            $viejo = $c['archivo'] ?? '';
            $c['archivo'] = $nuevo;
            $c['refv'] = $o['token'];
            $b->setConfig($c);
            $b->guardar();
            \Classes\VplanArchivos::soltar((int)$this->proyecto_id, [$viejo]);   // una revisión o una plantilla pueden seguir usándolo
        }
    }

    public function bloques(): array
    {
        if (!$this->id) return [];
        if ($this->bloquesCache !== null) return $this->bloquesCache;
        $id = (int)$this->id;
        $lock = "vplan_bloques_$id";
        self::$db->query("SELECT GET_LOCK('$lock', 10)")->free();   // dos peticiones a la vez no deben crear el diseño dos veces
        try {
            $bloques = VplanBloque::deLamina($id);
            if (!$bloques) {
                $seq = $this->seleccion() ? 'partida' : 'continuo';
                foreach (\Classes\VplanDiseno::porDefecto($this, \Classes\Vplan::fuentesAntiguas($this), $seq) as $b) {
                    $b->lamina_id = $id;
                    $b->id = $b->guardar()['id'];
                    $bloques[] = $b;
                }
            }
            $miembros = array_map(fn($t) => (int)$t->id, $this->tablas());
            $conBloque = [];
            foreach ($bloques as $k => $b) {
                if ($b->tipo !== 'tabla') continue;
                $tid = (int)($b->config()['tabla_id'] ?? 0);
                if (!in_array($tid, $miembros, true) || isset($conBloque[$tid])) {   // la tabla ya no está en la lámina (o está repetida)
                    $b->eliminar();
                    unset($bloques[$k]);
                } else {
                    $conBloque[$tid] = true;
                }
            }
            $bloques = array_values($bloques);
            foreach ($this->tablas() as $t) {
                if (isset($conBloque[(int)$t->id])) continue;
                $nuevo = \Classes\VplanDiseno::posicionNueva($this, $t, $bloques);
                $nuevo->id = $nuevo->guardar()['id'];
                $bloques[] = $nuevo;
            }
        } finally {
            self::$db->query("SELECT RELEASE_LOCK('$lock')")->free();
        }
        return $this->bloquesCache = $bloques;
    }

    /** Intercambia el orden con la tabla vecina (dir -1 sube, +1 baja) */
    public function moverTabla(int $tablaId, int $dir): void
    {
        $ids = array_map(fn($t) => (int)$t->id, $this->tablas());
        $i = array_search($tablaId, $ids, true);
        $j = $i === false ? false : $i + ($dir < 0 ? -1 : 1);
        if ($i === false || $j < 0 || $j >= count($ids)) return;
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        foreach ($ids as $orden => $tid) {
            self::$db->query("UPDATE vplan_lamina_tablas SET orden = $orden WHERE lamina_id = " . (int)$this->id . " AND tabla_id = $tid");
        }
    }

    /** Ids de las actividades elegidas para esta lámina (vacío = toda la partida) */
    public function seleccion(): array
    {
        if (!$this->id) return [];
        $res = self::$db->query("SELECT actividad_id FROM vplan_lamina_actividades WHERE lamina_id = " . (int)$this->id);
        $out = [];
        while ($r = $res->fetch_row()) $out[] = (int)$r[0];
        return $out;
    }

    /** Reemplaza la selección. Los ids deben ser de la partida de la lámina; vacío = toda la partida */
    public function guardarSeleccion(array $ids): void
    {
        $id = (int)$this->id;
        $ids = array_values(array_unique(array_map('intval', $ids)));
        self::$db->query("DELETE FROM vplan_lamina_actividades WHERE lamina_id = $id");
        foreach ($ids as $aid) {
            self::$db->query("INSERT IGNORE INTO vplan_lamina_actividades (lamina_id, actividad_id) VALUES ($id, $aid)");
        }
    }

    /** [actividad_id => [n => ['inicio' => fecha|null, 'fin' => fecha|null]]] */
    public function recovery(): array
    {
        $res = self::$db->query("SELECT actividad_id, n, inicio, fin FROM vplan_recovery_n WHERE lamina_id = " . (int)$this->id);
        $out = [];
        while ($r = $res->fetch_assoc()) $out[(int)$r['actividad_id']][(int)$r['n']] = ['inicio' => $r['inicio'], 'fin' => $r['fin']];
        return $out;
    }

    /** $campo: 'inicio' | 'fin'; $n: 1..MAX_RECOVERY */
    public function guardarRecovery(int $actividadId, int $n, string $campo, ?string $valor): void
    {
        if (!in_array($campo, ['inicio', 'fin'], true) || $n < 1 || $n > self::MAX_RECOVERY) return;
        $id = (int)$this->id;
        $aid = (int)$actividadId;
        $v = $valor === null ? 'NULL' : "'" . self::$db->escape_string($valor) . "'";
        self::$db->query("INSERT INTO vplan_recovery_n (lamina_id, actividad_id, n, $campo) VALUES ($id, $aid, $n, $v) ON DUPLICATE KEY UPDATE $campo = $v");
    }

    /** [actividad_id => [col_id => texto]] de las columnas de texto de los bloques de tareas */
    public function textosColumnas(): array
    {
        $out = [];
        try {
            $res = self::$db->query("SELECT actividad_id, col_id, texto FROM vplan_col_texto WHERE lamina_id = " . (int)$this->id);
            while ($res && $r = $res->fetch_assoc()) $out[(int)$r['actividad_id']][$r['col_id']] = $r['texto'];
        } catch (\Throwable $e) { /* migración pendiente */ }
        return $out;
    }

    public function guardarTextoColumna(int $actividadId, string $colId, string $texto): void
    {
        $id = (int)$this->id;
        $aid = (int)$actividadId;
        $c = self::$db->escape_string(substr($colId, 0, 12));
        $t = self::$db->escape_string(mb_substr($texto, 0, 500));
        self::$db->query("INSERT INTO vplan_col_texto (lamina_id, actividad_id, col_id, texto) VALUES ($id, $aid, '$c', '$t') ON DUPLICATE KEY UPDATE texto = '$t'");
    }

    /** Guías del modo diseño: [{id, eje: 'v'|'h', pos: % de la hoja, visible, bloqueada, nombre}] */
    public function guias(): array
    {
        $g = json_decode((string)$this->guias_json, true);
        return is_array($g) ? array_values($g) : [];
    }

    /** Cache por petición: id del gráfico => objeto (la misma simbología se consulta varias veces en una lámina/PDF) */
    private static array $simbologiaScheduleCache = [];
    /** Cache por petición: id del gráfico => colores de estado */
    private static array $coloresSimbologiaCache = [];

    /** La simbología del schedule asignada a la lámina, si existe y es del proyecto */
    private function simbologiaSchedule(): ?Grafico
    {
        if (!$this->simbologia_grafico_id) return null;
        $id = (int)$this->simbologia_grafico_id;
        if (!array_key_exists($id, self::$simbologiaScheduleCache)) self::$simbologiaScheduleCache[$id] = Grafico::find($id) ?: null;
        $g = self::$simbologiaScheduleCache[$id];
        return $g && $g->tipo === 'simbologia' && (int)$g->proyecto_id === (int)$this->proyecto_id ? $g : null;
    }

    /** Imagen de la simbología del schedule elegida (siempre la versión actual del gráfico); null = tabla estándar */
    public function imagenSimbologiaSchedule(): ?string
    {
        return $this->simbologiaSchedule()?->imagenSimbologia();
    }

    /**
     * Colores de estado de la simbología del schedule (COMPLETE, IN PROGRESS, ON HOLD, CONSTRAIN) para pintar
     * la tabla de la lámina y el PDF. Si no hay simbología o no se detectan, devuelve [] y se usa el semáforo del tema.
     * @return array{completo?:string,proceso?:string,espera?:string,restriccion?:string}
     */
    public function coloresSimbologiaSchedule(): array
    {
        if (!$this->simbologia_grafico_id) return [];
        $id = (int)$this->simbologia_grafico_id;
        if (array_key_exists($id, self::$coloresSimbologiaCache)) return self::$coloresSimbologiaCache[$id];
        $g = $this->simbologiaSchedule();
        if (!$g) return self::$coloresSimbologiaCache[$id] = [];
        $elegida = null;
        foreach ($g->laminas() as $l) {   // la misma lámina con imagen que usa imagenSimbologiaSchedule()
            if ($l->marcas_png) { $elegida = $l; break; }
            if ($elegida === null && $l->marcas_json) $elegida = $l;
        }
        if (!$elegida) return self::$coloresSimbologiaCache[$id] = [];
        $d = json_decode((string)$elegida->marcas_json, true);
        $shapes = is_array($d) && isset($d['shapes']) && is_array($d['shapes']) ? $d['shapes'] : [];
        return self::$coloresSimbologiaCache[$id] = \Classes\Vplan::coloresDeSimbologia($shapes, (float)$g->ancho, (float)$g->alto);
    }
}
