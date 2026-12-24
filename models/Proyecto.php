<?php

namespace Model;

class Proyecto extends ActiveRecord
{
    protected static $tabla = 'proyectos';
    protected static $columnasDB = ['id', 'codigo', 'nombre', 'descripcion', 'ubicacion', 'empresa', 'contratista', 'contratista_logo', 'numero_trabajo', 'msr_umbral_critico', 'logo', 'caratula', 'fecha_inicio', 'fecha_fin', 'color', 'usuario_id', 'modo_dependencias', 'modo_dependencias_materiales', 'recorrido_ultimo', 'mostrar_subactividades', 'organizacion_id', 'archivado', 'archivado_en', 'archivado_por'];

    public $id;
    public $codigo;
    public $nombre;
    public $descripcion;
    public $ubicacion;
    public $empresa;
    public $contratista;
    public $contratista_logo;
    public $numero_trabajo;
    public $msr_umbral_critico;
    public $logo;
    public $caratula;
    public $fecha_inicio;
    public $fecha_fin;
    public $color;
    public $usuario_id;
    public $modo_dependencias;
    public $modo_dependencias_materiales;
    // Última comprobación diaria del recorrido automático (se escribe con SQL propio)
    public $recorrido_ultimo;
    // Mostrar subactividades en el programa y las vistas de planeación (Ajustes → General)
    public $mostrar_subactividades;
    public $tema_modo;
    // Programa configurable (Classes\ProgramaColumnas): se escriben con SQL propio, no con guardar()
    public $programa_nombre;
    public $programa_columnas_json;
    public $programa_indicador_json;
    // Marca del cliente (Classes\Marca): se guarda con SQL propio en /marca
    public $marca_activa;
    public $marca_nombre;
    public $marca_logo;
    public $marca_color;
    public $marca_color2;
    public $marca_alcance_json;
    public $tema_paleta;
    // Colores de avance y salud del proyecto (Ajustes → Apariencia; migración database/migracion_colores_estado.sql)
    public $tema_estados_json;
    // Fondo del proyecto: textura y halo radial (Ajustes → Apariencia)
    public $tema_textura;
    public $tema_textura_intensidad;
    public $tema_halo_color;
    public $tema_halo_intensidad;
    public $tema_halo_expansion;
    // Barra superior de herramientas: escribe el nombre debajo de cada icono (Ajustes → Apariencia)
    public $nombres_herramientas;
    // Apariencia de la barra superior: clasico (barra compacta) | panel (riel lateral) | lateral (panel lateral con nombres); 'pestanas' antiguo se muestra compacto (Ajustes → Apariencia)
    public $menu_superior;
    // Mostrar los mensajes emergentes de ayuda de la interfaz (Ajustes → Apariencia)
    public $ayuda_burbujas;
    // Estilos de las gráficas de Curvas que no pertenecen a una curva concreta
    // (migración database/migracion_curvas_estilo.sql; se escriben con SQL propio)
    public $curva_s_estilo = 'clasico';
    public $curva_maestra_estilo = 'clasico';
    // Espacio propio del proyecto en MB (lo asigna el admin; NULL = hereda del cliente dueño)
    public $limite_almacenamiento_mb;
    // Organización dueña del proyecto (NULL en proyectos antiguos sin migrar)
    public $organizacion_id;
    // Archivar libera cupo de obras activas, pero no el almacenamiento
    public $archivado;
    public $archivado_en;
    public $archivado_por;

    public function __construct($args = [])
    {
        $this->id = $args['id'] ?? null;
        $this->codigo = $args['codigo'] ?? '';
        $this->nombre = $args['nombre'] ?? '';
        $this->descripcion = $args['descripcion'] ?? '';
        $this->ubicacion = $args['ubicacion'] ?? '';
        $this->empresa = $args['empresa'] ?? '';
        $this->contratista = $args['contratista'] ?? '';
        $this->contratista_logo = $args['contratista_logo'] ?? null;
        $this->numero_trabajo = $args['numero_trabajo'] ?? '';
        $this->msr_umbral_critico = $args['msr_umbral_critico'] ?? 60;
        $this->logo = $args['logo'] ?? null;
        $this->caratula = $args['caratula'] ?? null;
        $this->fecha_inicio = $args['fecha_inicio'] ?? '';
        $this->fecha_fin = $args['fecha_fin'] ?? '';
        $this->color = $args['color'] ?? '#FF5A1F';
        $this->usuario_id = $args['usuario_id'] ?? null;
        $this->modo_dependencias = $args['modo_dependencias'] ?? 'automatico';
        $this->modo_dependencias_materiales = $args['modo_dependencias_materiales'] ?? 'apagado';
        $this->recorrido_ultimo = $args['recorrido_ultimo'] ?? null;
        $this->mostrar_subactividades = (int)($args['mostrar_subactividades'] ?? 0);
        $this->ayuda_burbujas = $args['ayuda_burbujas'] ?? 1;
        $this->curva_s_estilo = \Classes\CurvasEstilo::norm($args['curva_s_estilo'] ?? 'clasico');
        $this->curva_maestra_estilo = \Classes\CurvasEstilo::norm($args['curva_maestra_estilo'] ?? 'clasico');
        $this->tema_textura = $args['tema_textura'] ?? 'ninguna';
        $this->tema_textura_intensidad = $args['tema_textura_intensidad'] ?? 35;
        $this->tema_halo_color = $args['tema_halo_color'] ?? '';
        $this->tema_halo_intensidad = $args['tema_halo_intensidad'] ?? 45;
        $this->tema_halo_expansion = $args['tema_halo_expansion'] ?? 100;
        $this->organizacion_id = $args['organizacion_id'] ?? null;
        $this->archivado = $args['archivado'] ?? 0;
        $this->marca_activa = (int)($args['marca_activa'] ?? 0);
        $this->marca_nombre = $args['marca_nombre'] ?? '';
        $this->marca_logo = $args['marca_logo'] ?? '';
        $this->marca_color = $args['marca_color'] ?? '';
        $this->marca_color2 = $args['marca_color2'] ?? '';
        $this->marca_alcance_json = $args['marca_alcance_json'] ?? null;
    }

    public function validar(): array
    {
        if (!$this->codigo) {
            self::setAlertaCampo('codigo', 'El código del proyecto es obligatorio');
        }
        if (!$this->nombre) {
            self::setAlertaCampo('nombre', 'El nombre del proyecto es obligatorio');
        }
        if (!$this->fecha_inicio) {
            self::setAlertaCampo('fecha_inicio', 'La fecha de inicio es obligatoria');
        }
        if (!$this->fecha_fin) {
            self::setAlertaCampo('fecha_fin', 'La fecha de fin es obligatoria');
        }
        if ($this->fecha_inicio && $this->fecha_fin && strtotime($this->fecha_fin) < strtotime($this->fecha_inicio)) {
            self::setAlertaCampo('fecha_fin', 'La fecha de fin no puede ser anterior a la de inicio');
        }
        return self::$alertas;
    }

    /** Proyectos que el usuario puede ver: admin todos; propietario/gestor los de su organización; resto propios + asignados */
    public static function visiblesPara(array $usuario): array
    {
        if ($usuario['rol'] === 'admin') {
            return self::all('creado DESC');
        }
        $uid = (int)$usuario['id'];
        $u = Usuario::find($uid);
        $orgId = $u && !empty($u->organizacion_id) ? (int)$u->organizacion_id : 0;
        $porOrg = $orgId > 0 && in_array((string)($u->rol_org ?? ''), ['propietario', 'gestor'], true)
            ? " OR organizacion_id = $orgId" : '';
        return self::consultarSQL(
            "SELECT * FROM proyectos WHERE usuario_id = $uid
             $porOrg
             OR id IN (SELECT proyecto_id FROM proyecto_accesos WHERE usuario_id = $uid)
             ORDER BY creado DESC"
        );
    }

    /** Proyectos que un cliente puede gestionar: los de su organización + los que el administrador le asignó */
    public static function gestionablesDe(int $usuarioId): array
    {
        $u = Usuario::find($usuarioId);
        $orgId = $u && !empty($u->organizacion_id) ? (int)$u->organizacion_id : 0;
        $ids = [];
        if ($orgId > 0 && in_array((string)($u->rol_org ?? ''), ['propietario', 'gestor'], true)) {
            $r = self::consultarSQL("SELECT id FROM proyectos WHERE organizacion_id = $orgId");
            $ids = array_map(fn($p) => (int)$p->id, $r);
        }
        $propios = array_map(fn($p) => (int)$p->id, self::whereAll('usuario_id', (string)$usuarioId));
        $ids = array_values(array_unique(array_merge($ids, $propios, ProyectoAcceso::proyectosDe($usuarioId))));
        if (!$ids) return [];
        return self::consultarSQL('SELECT * FROM proyectos WHERE id IN (' . implode(',', $ids) . ') ORDER BY nombre ASC');
    }

    /** Obras activas de una organización (las archivadas no cuentan para el cupo) */
    public static function totalActivosDeOrganizacion(int $orgId): int
    {
        return self::total('organizacion_id = ' . $orgId . ' AND archivado = 0');
    }

    public function estaArchivado(): bool
    {
        return (int)($this->archivado ?? 0) === 1;
    }

    /** Archiva la obra: deja de contar para el cupo, pero conserva datos y almacenamiento */
    public function archivar(int $porUsuario = 0): bool
    {
        $this->archivado = 1;
        $this->archivado_en = date('Y-m-d H:i:s');
        $this->archivado_por = $porUsuario ?: null;
        return (bool)$this->guardar();
    }

    public function desarchivar(): bool
    {
        $this->archivado = 0;
        $this->archivado_en = null;
        $this->archivado_por = null;
        return (bool)$this->guardar();
    }

    /** Logo de la empresa: el del usuario dueño (rol cliente) o, si no tiene, el del proyecto */
    public function logoEmpresa(): ?string
    {
        static $cache = [];   // en listas se repite el dueño: una consulta por usuario, no por proyecto
        $uid = (int)$this->usuario_id;
        if (!array_key_exists($uid, $cache)) $cache[$uid] = Usuario::find($uid);
        $dueno = $cache[$uid];
        return ($dueno && $dueno->logo) ? $dueno->logo : ($this->logo ?: null);
    }

    public function getPartidas(): array
    {
        return Partida::whereAll('proyecto_id', $this->id, 'orden ASC, codigo ASC');
    }

    /**
     * Partidas con sus actividades cargadas en dos consultas (no una por partida).
     * [ ['partida' => Partida, 'actividades' => [Actividad, …]], … ]
     */
    public function getPartidasConActividades(): array
    {
        $partidas = $this->getPartidas();
        if (!$partidas) return [];
        $porPartida = [];
        foreach (Actividad::deProyecto((int)$this->id) as $a) $porPartida[(int)$a->partida_id][] = $a;
        $out = [];
        foreach ($partidas as $p) $out[] = ['partida' => $p, 'actividades' => $porPartida[(int)$p->id] ?? []];
        return $out;
    }

    public function getJornada(): array
    {
        return CalendarioJornada::whereAll('proyecto_id', $this->id, 'dia_semana ASC');
    }

    public function getFestivos(): array
    {
        return CalendarioFestivo::whereAll('proyecto_id', $this->id, 'fecha ASC');
    }

    /** Inicializa la jornada por defecto L-V=1, S=0.5, D=0 */
    public function inicializarJornadaDefault(): void
    {
        $defaults = [
            1 => 1.0, 2 => 1.0, 3 => 1.0, 4 => 1.0, 5 => 1.0,
            6 => 0.5, // Sábado
            7 => 0.0  // Domingo
        ];
        // Es la puesta en marcha del proyecto, no una edición del usuario: no debe llenar el historial de cambios
        \Classes\HistorialCambios::silenciar(function () use ($defaults) {
            foreach ($defaults as $dia => $factor) {
                $jornada = new CalendarioJornada([
                    'proyecto_id' => $this->id,
                    'dia_semana' => $dia,
                    'factor' => $factor
                ]);
                $jornada->guardar();
            }
        });
    }

    /** Calcula progreso ponderado del proyecto */
    /**
     * Avance general del proyecto ponderado por duración (los hitos no pesan), la misma regla que la partida,
     * el Gantt y la Curva S. Si solo hay hitos se usa el promedio simple para no mostrar 0 %.
     * Se memoriza por proyecto: las vistas lo piden 2–3 veces.
     */
    public function getProgreso(): float
    {
        static $memo = [];
        $id = (int)$this->id;
        if (array_key_exists($id, $memo)) return $memo[$id];
        $r = self::$db->query(
            "SELECT ROUND(COALESCE(
                SUM(CASE WHEN a.hito = 0 THEN GREATEST(1, a.duracion_dias) * a.progreso ELSE 0 END) /
                NULLIF(SUM(CASE WHEN a.hito = 0 THEN GREATEST(1, a.duracion_dias) ELSE 0 END), 0),
                AVG(a.progreso)
            ), 1) pct
            FROM actividades a JOIN partidas p ON p.id = a.partida_id WHERE p.proyecto_id = $id"
        );
        return $memo[$id] = (float)($r ? ($r->fetch_row()[0] ?? 0) : 0);
    }
}
