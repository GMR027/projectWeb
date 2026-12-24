<?php

namespace Classes;

/**
 * Campos personalizados por proyecto («Nivel», «Frente», «Torre»…). Cada campo pertenece a una entidad (actividad, punch,
 * submittal, bitácora, reporte) y guarda un valor por registro en campos_valores. Se muestran como columnas «cp_<id>» del
 * diseño de cada lista (ListaDiseno), se editan en la celda y sirven para filtrar y agrupar.
 */
class CamposPersonalizados
{
    use AccesoDb;

    public const ENTIDADES = ['actividad' => 'Actividades del programa y Lookahead', 'punch' => 'Punch list', 'submittal' => 'Submittals', 'bitacora' => 'Bitácora', 'reporte' => 'Reporte diario'];
    public const TIPOS = ['texto' => 'Texto', 'numero' => 'Número', 'fecha' => 'Fecha', 'lista' => 'Lista de opciones'];
    /** Cómo se comprueba que un registro es del proyecto */
    private const TABLAS = [
        'actividad' => 'SELECT a.id FROM actividades a JOIN partidas p ON p.id = a.partida_id WHERE p.proyecto_id = %d AND a.id = %d',
        'punch' => 'SELECT id FROM punch_items WHERE proyecto_id = %d AND id = %d',
        'submittal' => 'SELECT id FROM submittals WHERE proyecto_id = %d AND id = %d',
        'bitacora' => 'SELECT id FROM bitacora WHERE proyecto_id = %d AND id = %d',
        'reporte' => 'SELECT id FROM reportes_diarios WHERE proyecto_id = %d AND id = %d',
    ];
    /** Entidad => herramienta de ListaDiseno que la muestra como columnas */
    private const LISTA = ['punch' => 'punch', 'submittal' => 'submittals', 'bitacora' => 'bitacora', 'reporte' => 'reportes'];
    public const MAX_POR_ENTIDAD = 12;

    /** Campos del proyecto (de una entidad o todos): [id => fila con 'opciones' como arreglo] */
    public static function deProyecto(int $pid, ?string $entidad = null, bool $recargar = false): array
    {
        static $cache = [];
        if ($recargar || !isset($cache[$pid])) {
            $cache[$pid] = [];
            foreach (self::filas("SELECT * FROM campos_personalizados WHERE proyecto_id = $pid ORDER BY orden, id") as $f) {
                $f['id'] = (int)$f['id'];
                $f['opciones'] = self::listaOpciones((string)$f['opciones']);
                $cache[$pid][$f['id']] = $f;
            }
        }
        return $entidad === null ? $cache[$pid] : array_filter($cache[$pid], fn($c) => $c['entidad'] === $entidad);
    }

    public static function listaOpciones(string $texto): array
    {
        $o = [];
        foreach (preg_split('/\R/u', $texto) ?: [] as $l) {
            $l = mb_substr(trim(strip_tags($l)), 0, 80);
            if ($l !== '' && !in_array($l, $o, true)) $o[] = $l;
        }
        return array_slice($o, 0, 50);
    }

    /** Crea o edita un campo. Devuelve [ok, mensaje] */
    public static function guardar(int $pid, int $id, string $entidad, string $nombre, string $tipo, string $opciones, string $color = ''): array
    {
        $nombre = mb_substr(trim(strip_tags($nombre)), 0, 60);
        if ($nombre === '') return [false, 'Escribe el nombre del campo.'];
        if (!isset(self::TIPOS[$tipo]) || ($id <= 0 && !isset(self::ENTIDADES[$entidad]))) return [false, 'Datos no válidos.'];
        $ops = $tipo === 'lista' ? self::listaOpciones($opciones) : [];
        if ($tipo === 'lista' && !$ops) return [false, 'Escribe al menos una opción (una por línea).'];
        $opTexto = $ops ? implode("\n", $ops) : null;
        $color = \Classes\Color::normalizar($color) ?? '';
        $db = self::db();
        $nuevoId = 0;
        if ($id > 0) {
            $actual = self::deProyecto($pid)[$id] ?? null;
            if (!$actual) return [false, 'El campo no existe.'];
            $ok = HistorialCambios::escribir('campos_personalizados', 'modificado', $id, function () use ($db, $nombre, $tipo, $opTexto, $color, $id, $pid) {
                $st = $db->prepare('UPDATE campos_personalizados SET nombre = ?, tipo = ?, opciones = ?, color = ? WHERE id = ? AND proyecto_id = ?');
                $st->bind_param('ssssii', $nombre, $tipo, $opTexto, $color, $id, $pid);
                return $st->execute();
            });
        } else {
            if (count(self::deProyecto($pid, $entidad)) >= self::MAX_POR_ENTIDAD) return [false, 'Máximo ' . self::MAX_POR_ENTIDAD . ' campos por herramienta.'];
            foreach (self::deProyecto($pid, $entidad) as $c) if (mb_strtolower($c['nombre']) === mb_strtolower($nombre)) return [false, 'Ya existe un campo con ese nombre.'];
            $orden = count(self::deProyecto($pid));
            $ok = HistorialCambios::escribir('campos_personalizados', 'creado', 0, function () use ($db, $pid, $entidad, $nombre, $tipo, $opTexto, $color, $orden, &$nuevoId) {
                $st = $db->prepare('INSERT INTO campos_personalizados (proyecto_id, entidad, nombre, tipo, opciones, color, orden) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $st->bind_param('isssssi', $pid, $entidad, $nombre, $tipo, $opTexto, $color, $orden);
                if (!$st->execute()) return false;
                $nuevoId = (int)$db->insert_id;
                return true;
            });
        }
        self::deProyecto($pid, null, true);
        if ($ok) {
            // El campo nuevo entra de una vez al diseño guardado de su herramienta (si existe).
            $campoId = $id > 0 ? $id : $nuevoId;
            $campo = self::deProyecto($pid)[$campoId] ?? null;
            if ($campo) self::agregarADiseno($pid, (string)$campo['entidad'], (int)$campoId);
        }
        return $ok ? [true, ''] : [false, 'No se pudo guardar.'];
    }

    /** Actualiza solo el color del título de un campo (lo usa también el diseñador de columnas). */
    public static function fijarColor(int $pid, int $id, string $color): bool
    {
        $actual = self::deProyecto($pid)[$id] ?? null;
        if (!$actual) return false;
        $color = \Classes\Color::normalizar($color) ?? '';
        if ((string)($actual['color'] ?? '') === $color) return true;
        $db = self::db();
        $ok = HistorialCambios::escribir('campos_personalizados', 'modificado', $id, function () use ($db, $color, $id, $pid) {
            $st = $db->prepare('UPDATE campos_personalizados SET color = ? WHERE id = ? AND proyecto_id = ?');
            $st->bind_param('sii', $color, $id, $pid);
            return $st->execute();
        });
        self::deProyecto($pid, null, true);
        return $ok;
    }

    /** Asegura que un campo esté en el diseño guardado de su herramienta (las listas o el Programa) */
    private static function agregarADiseno(int $pid, string $entidad, int $campoId): void
    {
        $clave = 'cp_' . $campoId;
        if ($entidad === 'actividad') {
            ProgramaColumnas::agregarClave($pid, $clave);
            ListaDiseno::agregarClave($pid, 'lookahead', $clave);
            return;
        }
        if (isset(self::LISTA[$entidad])) ListaDiseno::agregarClave($pid, self::LISTA[$entidad], $clave);
    }

    /**
     * Repara los diseños guardados del proyecto: agrega los campos que falten y quita los de campos borrados.
     * No hace nada en las herramientas sin diseño guardado (ahí los campos ya salen solos).
     * Devuelve ['listas' => n, 'programa' => n].
     */
    public static function sincronizarDisenos(int $pid): array
    {
        $n = ['listas' => 0, 'programa' => 0];
        self::deProyecto($pid, null, true);
        foreach (self::LISTA as $herramienta) $n['listas'] += ListaDiseno::sincronizarCampos($pid, $herramienta);
        $n['listas'] += ListaDiseno::sincronizarCampos($pid, 'lookahead');
        $n['programa'] = ProgramaColumnas::sincronizarCampos($pid);
        return $n;
    }

    /** Repara los diseños de todos los proyectos (para el script de mantenimiento) */
    public static function sincronizarDisenosTodos(): array
    {
        $out = [];
        foreach (self::filas('SELECT id FROM proyectos ORDER BY id') as $f) $out[(int)$f['id']] = self::sincronizarDisenos((int)$f['id']);
        return $out;
    }

    public static function eliminar(int $pid, int $id): bool
    {
        $c = self::deProyecto($pid)[$id] ?? null;
        if (!$c) return false;
        HistorialCambios::escribir('campos_personalizados', 'eliminado', $id,
            fn() => self::db()->query("DELETE FROM campos_personalizados WHERE id = $id AND proyecto_id = $pid"));
        self::deProyecto($pid, null, true);
        ListaDiseno::quitarClave($pid, 'cp_' . $id);
        ProgramaColumnas::quitarClave($pid, 'cp_' . $id);
        return true;
    }

    /** Valores de una entidad: [registro_id => [campo_id => valor]] */
    public static function valores(int $pid, string $entidad): array
    {
        $ids = array_keys(self::deProyecto($pid, $entidad));
        if (!$ids) return [];
        $out = [];
        foreach (self::filas('SELECT campo_id, registro_id, valor FROM campos_valores WHERE campo_id IN (' . implode(',', $ids) . ')') as $f) {
            $out[(int)$f['registro_id']][(int)$f['campo_id']] = (string)$f['valor'];
        }
        return $out;
    }

    /** Valores de un registro concreto: [campo_id => valor] */
    public static function valoresDe(int $pid, string $entidad, int $registroId): array
    {
        $ids = array_keys(self::deProyecto($pid, $entidad));
        if (!$ids || $registroId <= 0) return [];
        $out = [];
        foreach (self::filas('SELECT campo_id, valor FROM campos_valores WHERE registro_id = ' . (int)$registroId . ' AND campo_id IN (' . implode(',', $ids) . ')') as $f) {
            $out[(int)$f['campo_id']] = (string)$f['valor'];
        }
        return $out;
    }

    /** Valida y normaliza un valor según su campo. Devuelve [ok, valor normalizado | mensaje] */
    public static function normalizarValor(array $campo, string $valor): array
    {
        $valor = trim($valor);
        if ($valor === '') return [true, ''];
        switch ($campo['tipo']) {
            case 'fecha':
                $d = \DateTime::createFromFormat('Y-m-d', $valor);
                if (!$d || $d->format('Y-m-d') !== $valor) return [false, 'Fecha no válida'];
                return [true, $valor];
            case 'numero':
                $valor = str_replace(',', '.', $valor);
                if (!is_numeric($valor) || abs((float)$valor) > 9999999999) return [false, 'Número no válido'];
                return [true, rtrim(rtrim(number_format((float)$valor, 4, '.', ''), '0'), '.')];
            case 'lista':
                if (!in_array($valor, $campo['opciones'] ?? [], true)) return [false, 'Elige una de las opciones'];
                return [true, $valor];
            default:
                return [true, mb_substr(strip_tags($valor), 0, 500)];
        }
    }

    /**
     * Lee los valores enviados por un formulario (`cp[<id>]`). Devuelve los normalizados, lo capturado
     * (para volver a pintarlo si hay error) y los errores de validación.
     * [valores => [campo_id => valor], leidos => [campo_id => texto], errores => [...]]
     */
    public static function desdePost(array $campos, $post, string $clave = 'cp'): array
    {
        if (!is_array($post)) $entrada = [];
        elseif (isset($post[$clave]) && is_array($post[$clave])) $entrada = $post[$clave];
        else $entrada = $post;
        $valores = [];
        $leidos = [];
        $errores = [];
        foreach ($campos as $id => $c) {
            $id = (int)$id;
            if (!array_key_exists($id, $entrada)) continue;
            $v = $entrada[$id];
            if (!is_string($v)) { $errores[] = $c['nombre'] . ': valor no válido'; continue; }
            $leidos[$id] = $v;
            [$ok, $res] = self::normalizarValor($c, $v);
            if (!$ok) { $errores[] = $c['nombre'] . ': ' . $res; continue; }
            $valores[$id] = $res;
        }
        return ['valores' => $valores, 'leidos' => $leidos, 'errores' => $errores];
    }

    /** Guarda valores ya normalizados de una entidad para un registro (los vacíos borran). Devuelve errores. */
    public static function escribirValores(int $pid, string $entidad, int $registroId, array $valores): array
    {
        $errores = [];
        $campos = self::deProyecto($pid, $entidad);
        foreach ($valores as $id => $v) {
            $id = (int)$id;
            if (!isset($campos[$id]) || !is_string($v)) continue;
            [$ok, $msg] = self::guardarValor($pid, $id, $registroId, $v);
            if (!$ok) $errores[] = $campos[$id]['nombre'] . ': ' . $msg;
        }
        return $errores;
    }

    /** Valida y guarda un valor. Devuelve [ok, valor normalizado | mensaje] */
    public static function guardarValor(int $pid, int $campoId, int $registroId, string $valor): array
    {
        $c = self::deProyecto($pid)[$campoId] ?? null;
        if (!$c) return [false, 'El campo no existe.'];
        if (!self::filas(sprintf(self::TABLAS[$c['entidad']], $pid, $registroId))) return [false, 'El registro no es de este proyecto.'];
        [$ok, $res] = self::normalizarValor($c, $valor);
        if (!$ok) return [false, $res];
        if (!self::escribirValor($campoId, $registroId, $res)) return [false, 'No se pudo guardar'];
        return [true, $res];
    }

    private static function escribirValor(int $campoId, int $registroId, string $valor): bool
    {
        if ($valor === '') {
            $antes = self::filaValor($campoId, $registroId);
            self::db()->query("DELETE FROM campos_valores WHERE campo_id = $campoId AND registro_id = $registroId");
            HistorialCambios::desdeImagen('campos_valores', 'eliminado', $antes, null);
            return true;
        }
        $antes = self::filaValor($campoId, $registroId);
        $st = self::db()->prepare('INSERT INTO campos_valores (campo_id, registro_id, valor) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)');
        $st->bind_param('iis', $campoId, $registroId, $valor);
        if (!$st->execute()) return false;
        HistorialCambios::desdeImagen('campos_valores', $antes ? 'modificado' : 'creado', $antes, self::filaValor($campoId, $registroId));
        return true;
    }

    /** Valor guardado de un campo en un registro (la tabla no tiene `id`, se localiza por sus dos llaves) */
    private static function filaValor(int $campoId, int $registroId): ?array
    {
        return self::filas("SELECT campo_id, registro_id, valor FROM campos_valores WHERE campo_id = $campoId AND registro_id = $registroId")[0] ?? null;
    }

    /** Texto para mostrar un valor (las fechas en d/m/y) */
    public static function texto(array $campo, ?string $valor): string
    {
        if ($valor === null || $valor === '') return '';
        return $campo['tipo'] === 'fecha' ? date('d/m/y', strtotime($valor)) : $valor;
    }

    /** Color válido del título del campo (encabezado) o vacío si no tiene */
    public static function colorTitulo(array $campo): string
    {
        return \Classes\Color::normalizar((string)($campo['color'] ?? '')) ?? '';
    }

    /** Atributo style para pintar el título del campo como encabezado (fondo + texto con contraste) */
    public static function estiloTitulo(array $campo): string
    {
        $hex = self::colorTitulo($campo);
        if ($hex === '') return '';
        return ' style="background-color:' . $hex . ';color:' . \Classes\Color::tinta($hex) . '"';
    }

    /** Control (o texto) de un campo para un registro; editable se guarda por /api/campos/valor */
    public static function control(array $campo, int $registroId, ?string $valor, bool $editable): string
    {
        $v = (string)$valor;
        if (!$editable) return s(self::texto($campo, $v));
        $attr = ' class="cp-input" data-campo="' . (int)$campo['id'] . '" data-registro="' . $registroId . '" aria-label="' . s($campo['nombre']) . '"';
        if ($campo['tipo'] === 'lista') {
            $h = '<select' . $attr . '><option value="">—</option>';
            foreach ($campo['opciones'] as $o) $h .= '<option' . ($o === $v ? ' selected' : '') . '>' . s($o) . '</option>';
            return $h . '</select>';
        }
        $tipo = ['texto' => 'text', 'numero' => 'number', 'fecha' => 'date'][$campo['tipo']];
        return '<input type="' . $tipo . '"' . $attr . ' value="' . s($v) . '"' . ($tipo === 'number' ? ' step="any"' : ($tipo === 'text' ? ' maxlength="500"' : '')) . '>';
    }

    /** Control para un formulario normal (name="cp[<id>]"), sin el guardado en línea de control() */
    public static function controlForm(array $campo, ?string $valor, string $name, string $id = ''): string
    {
        $v = (string)$valor;
        $idAttr = $id !== '' ? ' id="' . s($id) . '"' : '';
        if ($campo['tipo'] === 'lista') {
            $h = '<select name="' . s($name) . '"' . $idAttr . '><option value="">—</option>';
            foreach ($campo['opciones'] as $o) $h .= '<option' . ($o === $v ? ' selected' : '') . '>' . s($o) . '</option>';
            return $h . '</select>';
        }
        $tipo = ['texto' => 'text', 'numero' => 'number', 'fecha' => 'date'][$campo['tipo']];
        return '<input type="' . $tipo . '" name="' . s($name) . '"' . $idAttr . ' value="' . s($v) . '"' . ($tipo === 'number' ? ' step="any"' : ($tipo === 'text' ? ' maxlength="500"' : '')) . '>';
    }

    /** Celda <td> de un campo para un registro */
    public static function celda(array $campo, int $registroId, ?string $valor, bool $editable, string $extraClase = 'hide-m'): string
    {
        return '<td class="' . trim('cp-celda ' . $extraClase) . '">' . self::control($campo, $registroId, $valor, $editable) . '</td>';
    }

    // ---------- filtro y agrupación ----------

    /** Filtros de la URL (cp[campo_id]=valor): solo de campos de esa entidad */
    public static function filtrosDePeticion(int $pid, string $entidad): array
    {
        $campos = self::deProyecto($pid, $entidad);
        $out = [];
        foreach ((array)($_GET['cp'] ?? []) as $id => $v) {
            if (isset($campos[(int)$id]) && is_string($v) && trim($v) !== '') $out[(int)$id] = trim($v);
        }
        return $out;
    }

    /** Campo por el que se agrupa (de la URL), o 0 */
    public static function agruparDePeticion(int $pid, string $entidad): int
    {
        $id = (int)($_GET['agrupar'] ?? 0);
        return isset(self::deProyecto($pid, $entidad)[$id]) ? $id : 0;
    }

    /** ¿Los valores de un registro [campo_id => valor] cumplen todos los filtros? */
    public static function coincide(array $valoresRegistro, array $filtros, array $campos): bool
    {
        foreach ($filtros as $cid => $buscado) {
            $v = $valoresRegistro[$cid] ?? '';
            if ($buscado === '__vacio') { if ($v !== '') return false; continue; }
            if (($campos[$cid]['tipo'] ?? '') === 'texto' ? mb_stripos($v, $buscado) === false : $v !== $buscado) return false;
        }
        return true;
    }

    /**
     * Aplica filtros y agrupación a una lista de registros; $idDe saca el id de cada uno.
     * 'items' queda ordenado por grupo y 'grupo' da la etiqueta de cada registro (vacío si no se agrupa).
     */
    public static function aplicar(int $pid, string $entidad, array $items, callable $idDe): array
    {
        $valores = self::valores($pid, $entidad);
        $campos = self::deProyecto($pid, $entidad);
        $filtros = self::filtrosDePeticion($pid, $entidad);
        $items = array_values(array_filter($items, fn($it) => self::coincide($valores[$idDe($it)] ?? [], $filtros, $campos)));
        $grupo = [];
        $agrupar = self::agruparDePeticion($pid, $entidad);
        if ($agrupar) {
            $sin = '(sin ' . mb_strtolower($campos[$agrupar]['nombre']) . ')';
            foreach ($items as $it) $grupo[$idDe($it)] = ($valores[$idDe($it)][$agrupar] ?? '') ?: $sin;
            usort($items, function ($a, $b) use ($grupo, $idDe, $sin) {   // usort es estable: dentro de cada grupo se conserva el orden
                [$ga, $gb] = [$grupo[$idDe($a)], $grupo[$idDe($b)]];
                if (($ga === $sin) !== ($gb === $sin)) return $ga === $sin ? 1 : -1;   // «sin valor» al final
                return strnatcasecmp($ga, $gb);
            });
        }
        return ['items' => $items, 'grupo' => $grupo, 'valores' => $valores, 'campos' => $campos, 'filtros' => $filtros, 'agrupar' => $agrupar];
    }
}
