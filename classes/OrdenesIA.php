<?php

namespace Classes;

use Model\Proyecto;
use Model\Actividad;
use Model\Material;
use Model\Restriccion;

/**
 * Órdenes del asistente de escritorio: «resuelve la restricción de la 3.2 y ponla al 80 %».
 *
 * La IA (o OrdenesTexto, sin IA) solo dice QUÉ se pidió, con las palabras del usuario. Aquí se decide a qué registro se refiere,
 * se calculan fechas y se valida; si hay duda se devuelven opciones, nunca se adivina. preparar() ENSAYA los pasos dentro de una
 * transacción que se cancela: así el antes → después y el impacto son los del motor real, sin tocar los datos. confirmar() los aplica
 * una sola vez y guarda la diferencia completa (FotoDatos) para que deshacer() regrese también lo que se movió como consecuencia.
 */
class OrdenesIA
{
    use AccesoDb;

    public const MAX_PASOS = 50;
    public const CADUCA_MIN = 30;

    /** Lo que se puede pedir: acción => [descripción para el modelo, campos que usa] */
    public const ACCIONES = [
        'avance' => ['cambiar el % de avance de una actividad', 'actividad, valor (0 a 100)'],
        'mover' => ['cambiar fechas de una actividad: recorrerla N días o ponerle fecha de inicio y/o fin', 'actividad, y dias+unidad (negativo = adelantar) o inicio y/o fin'],
        'duracion' => ['cambiar la duración de una actividad', 'actividad, dias'],
        'renombrar' => ['cambiar el nombre de una actividad', 'actividad, texto (nombre nuevo)'],
        'descripcion' => ['cambiar la descripción de una actividad', 'actividad, texto'],
        'dependencia' => ['hacer que una actividad dependa de otra', 'actividad (la que espera), otra (la que va antes), tipo (FS, SS, FF, SF), dias'],
        'quitar_dependencia' => ['que una actividad ya no dependa de otra (dos actividades)', 'actividad, otra'],
        'crear_restriccion' => ['registrar una restricción (algo que impide avanzar) en una actividad', 'actividad, tipo (ingenieria, material, equipo, mano de obra, acceso, contrato, rfi, submittal, otro), texto, limite'],
        'resolver_restriccion' => ['resolver, quitar, levantar o liberar la restricción de una actividad', 'actividad, tipo'],
        'dia_no_habil' => ['marcar un día como no hábil o festivo', 'inicio (el día), texto (motivo)'],
        'comprado' => ['marcar un material como comprado', 'material'],
        'entregado' => ['marcar un material como entregado', 'material'],
        'editar_material' => ['cambiar un dato de un material', 'material, campo (marca, modelo, unidad, cantidad, referencia, proveedor, especialidad, costo, fecha de compra, fecha de entrega), valor'],
        'vincular_material' => ['asignar un material a una actividad', 'material, actividad'],
        'quitar_material' => ['quitar un material de una actividad', 'material, actividad'],
        'vincular_submittal' => ['agregar un material a un submittal', 'material, submittal'],
        'quitar_submittal' => ['quitar un material de un submittal', 'material, submittal'],
        'sincronizar_msr' => ['actualizar el MSR con las fechas del material', 'material (vacío = todos)'],
        'crear_punch' => ['levantar un pendiente (punch)', 'texto, actividad, nivel (baja, media, alta, critica), responsable, ubicacion, limite'],
        'estado_punch' => ['cambiar el estado de un pendiente (punch)', 'elemento (su título), valor (abierto, en_proceso, corregido, cerrado, rechazado)'],
        'crear_rfi' => ['crear un RFI', 'texto (asunto), actividad, nivel, responsable, limite'],
        'estado_rfi' => ['cambiar el estado de un RFI', 'elemento (número o asunto), valor (abierto, respondido, cerrado)'],
        'nota' => ['anotar algo en la bitácora', 'texto, nivel, inicio (fecha de la nota)'],
    ];
    private const CAMPOS = ['actividad', 'otra', 'material', 'submittal', 'elemento', 'partida', 'valor', 'inicio', 'fin', 'dias', 'unidad', 'campo', 'tipo', 'texto', 'nivel', 'responsable', 'ubicacion', 'limite', 'todos'];
    private const CAMPOS_MATERIAL = ['marca' => 'marca', 'modelo' => 'modelo', 'unidad' => 'unidad', 'cantidad' => 'cantidad', 'referencia' => 'referencia', 'proveedor' => 'proveedor', 'especialidad' => 'especialidad', 'costo' => 'costo_unitario', 'costo unitario' => 'costo_unitario',
        'fecha de compra' => 'fecha_compra_prog', 'fecha de compra programada' => 'fecha_compra_prog', 'fecha de entrega' => 'fecha_entrega_prog', 'fecha de entrega programada' => 'fecha_entrega_prog'];
    /** columna => cómo se lee en la tarjeta */
    private const ETIQUETAS = [
        'fecha_inicio' => 'Inicio', 'fecha_fin' => 'Fin', 'duracion_dias' => 'Duración', 'progreso' => 'Avance', 'status' => 'Estatus', 'nombre' => 'Nombre', 'descripcion' => 'Descripción', 'estado' => 'Estado',
        'marca' => 'Marca', 'modelo' => 'Modelo', 'unidad' => 'Unidad', 'cantidad' => 'Cantidad', 'referencia' => 'Referencia', 'proveedor' => 'Proveedor', 'especialidad' => 'Especialidad', 'costo_unitario' => 'Costo unitario', 'compra' => 'Compra',
        'fecha_compra_prog' => 'Compra programada', 'fecha_compra_real' => 'Compra real', 'fecha_entrega_prog' => 'Entrega programada', 'fecha_entrega_real' => 'Entrega real', 'titulo' => 'Título', 'asunto' => 'Asunto', 'numero' => 'Número',
        'severidad' => 'Severidad', 'prioridad' => 'Prioridad', 'importancia' => 'Importancia', 'responsable' => 'Responsable', 'ubicacion' => 'Ubicación', 'fecha_limite' => 'Fecha límite', 'fecha' => 'Fecha', 'motivo' => 'Motivo', 'tipo' => 'Tipo', 'retraso' => 'Días de espera',
    ];
    private const VALORES = ['no_iniciada' => 'No iniciada', 'en_proceso' => 'En proceso', 'completada' => 'Completada', 'pendiente' => 'Pendiente', 'comprado' => 'Comprado', 'activa' => 'Activa', 'resuelta' => 'Resuelta', 'abierto' => 'Abierto', 'corregido' => 'Corregido', 'cerrado' => 'Cerrado',
        'rechazado' => 'Rechazado', 'respondido' => 'Respondido', 'baja' => 'Baja', 'media' => 'Media', 'alta' => 'Alta', 'critica' => 'Crítica', 'festivo' => 'Festivo', 'clima' => 'Clima', 'otro' => 'Otro'];

    /** ¿Ya se aplicó migracion_ia_ordenes.sql? */
    public static function disponible(): bool
    {
        return (bool)self::filas("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'ia_ordenes'");
    }

    // =====================================================================================================================
    // 1. Contexto: ¿es una orden? ¿se entiende sin IA? Si no, qué preguntarle al modelo
    // =====================================================================================================================

    /** @return array{tipo: string, ...} orden | informe | fuera | deshacer | pregunta | ia (prompt y esquema) */
    public static function contexto(Proyecto $p, string $texto, string $pagina = ''): array
    {
        $texto = self::corto($texto, 600);
        $r = OrdenesTexto::interpretar($texto);
        if ($r !== null) return $r;
        if (!OrdenesTexto::pareceOrden($texto)) return ['tipo' => 'pregunta'];
        return ['tipo' => 'ia', 'prompt' => self::prompt($p, $texto, $pagina), 'esquema' => self::esquema()];
    }

    /** Esquema JSON que obliga la salida del modelo */
    public static function esquema(): array
    {
        $t = ['type' => 'string'];
        return ['type' => 'object', 'required' => ['pasos'], 'properties' => ['pasos' => ['type' => 'array', 'maxItems' => 12, 'items' => ['type' => 'object', 'required' => ['accion'], 'properties' => [
            'accion' => ['type' => 'string', 'enum' => array_keys(self::ACCIONES)], 'actividad' => $t, 'otra' => $t, 'material' => $t, 'submittal' => $t, 'elemento' => $t, 'partida' => $t, 'valor' => $t, 'inicio' => $t, 'fin' => $t,
            'dias' => ['type' => 'integer'], 'unidad' => ['type' => 'string', 'enum' => ['habiles', 'naturales', 'semanas']], 'campo' => $t, 'tipo' => $t, 'texto' => $t, 'nivel' => ['type' => 'string', 'enum' => ['baja', 'media', 'alta', 'critica']],
            'responsable' => $t, 'ubicacion' => $t, 'limite' => $t, 'todos' => ['type' => 'boolean'],
        ]]], 'no_puedo' => $t, 'es_pregunta' => ['type' => 'boolean']]];
    }

    private static function prompt(Proyecto $p, string $texto, string $pagina): string
    {
        $pid = (int)$p->id;
        $lineas = [];
        foreach (self::ACCIONES as $k => [$d, $c]) $lineas[] = "- $k: $d. Campos: $c";
        // Solo lo que comparte palabras con la orden: ayuda a distinguir un material de una actividad sin llenar el contexto
        $q = Voz::palabras(Voz::normalizar($texto));
        $cerca = function (array $filas, int $n) use ($q) {
            $pt = [];
            foreach ($filas as $id => $f) if ($c = self::comunes($q, $f['pal'])) $pt[$id] = $c;
            arsort($pt);
            return array_map(fn($id) => $filas[$id]['etq'], array_slice(array_keys($pt), 0, $n));
        };
        $listas = array_filter(['Actividades' => $cerca(self::entidades($pid, 'actividad'), 15), 'Materiales' => $cerca(self::entidades($pid, 'material'), 10), 'Punch' => $cerca(self::entidades($pid, 'punch'), 8), 'RFI' => $cerca(self::entidades($pid, 'rfi'), 6), 'Partidas' => $cerca(self::entidades($pid, 'partida'), 6)]);
        $ctx = '';
        foreach ($listas as $t => $l) $ctx .= "$t: " . implode(' | ', $l) . "\n";
        $pag = self::pagina($pid, $pagina);
        return "Convierte la orden de un administrador de obra en pasos. NO respondas ni expliques: solo clasifica lo que pidió.\n\n## ACCIONES\n" . implode("\n", $lineas)
            . "\n\n## REGLAS\n"
            . "- Un paso por cada cosa pedida, en el mismo orden. No agregues pasos que no pidió.\n"
            . "- En actividad, material, elemento y partida copia las palabras del usuario (su código o su nombre). Si dice «esta», «la» o no lo menciona, escribe \"esta\"; si se refiere a una ya mencionada, repite su código.\n"
            . "- Las fechas se copian tal como las dijo («el viernes», «15 de enero»); no las conviertas.\n"
            . "- Si habla de todos los elementos de una partida o actividad usa todos=true con partida o actividad.\n"
            . "- Omite los campos que el usuario no dijo. No inventes nombres, números ni fechas.\n"
            . "- Si pide algo que no está en ACCIONES (borrar, aprobar submittals, enviar correos…) deja pasos vacío y explica en no_puedo.\n"
            . "- Si no pide ningún cambio y solo quiere información, deja pasos vacío y es_pregunta=true.\n"
            . "\n## EJEMPLOS\n"
            . "«súbele a la 2.3 al 45 y recórrela tres días» → {\"pasos\":[{\"accion\":\"avance\",\"actividad\":\"2.3\",\"valor\":\"45\"},{\"accion\":\"mover\",\"actividad\":\"2.3\",\"dias\":3,\"unidad\":\"habiles\"}]}\n"
            . "«el colado empieza el martes» → {\"pasos\":[{\"accion\":\"mover\",\"actividad\":\"colado\",\"inicio\":\"el martes\"}]}\n"
            . "«ya llegó el cemento» → {\"pasos\":[{\"accion\":\"entregado\",\"material\":\"cemento\"}]}\n"
            . "«levanta un pendiente grave por fisura en el muro norte, que lo vea Ramón» → {\"pasos\":[{\"accion\":\"crear_punch\",\"texto\":\"Fisura en el muro norte\",\"nivel\":\"alta\",\"responsable\":\"Ramón\",\"ubicacion\":\"muro norte\"}]}\n"
            . "«quita la restricción de equipo de la 5.1 y déjala al 90» → {\"pasos\":[{\"accion\":\"resolver_restriccion\",\"actividad\":\"5.1\",\"tipo\":\"equipo\"},{\"accion\":\"avance\",\"actividad\":\"5.1\",\"valor\":\"90\"}]}\n"
            . "«necesitamos 40 bultos de cemento y su precio es de 210» → {\"pasos\":[{\"accion\":\"editar_material\",\"material\":\"cemento\",\"campo\":\"cantidad\",\"valor\":\"40\"},{\"accion\":\"editar_material\",\"material\":\"cemento\",\"campo\":\"costo\",\"valor\":\"210\"}]}\n"
            . "«ya compramos todo lo de acabados» → {\"pasos\":[{\"accion\":\"comprado\",\"partida\":\"acabados\",\"todos\":true}]}\n"
            . "\n## DATOS PARECIDOS EN EL PROYECTO (solo para saber de qué habla)\n" . ($ctx !== '' ? $ctx : "(ninguno)\n")
            . ($pag ? 'Página abierta: ' . $pag['tipo'] . ' «' . $pag['etq'] . "»\n" : '')
            . "\n## ORDEN\n" . $texto . "\n\nDevuelve SOLO el JSON.";
    }

    // =====================================================================================================================
    // 2. ¿De quién habla?
    // =====================================================================================================================

    /** Registros del proyecto de un tipo: id => [cod, pal (palabras), etq (etiqueta)] */
    private static function entidades(int $pid, string $tipo): array
    {
        static $cache = [];
        $k = "$pid-$tipo";
        if (isset($cache[$k])) return $cache[$k];
        $sql = [
            'actividad' => "SELECT a.id, a.codigo cod, a.nombre nom, CONCAT(a.codigo, ' ', a.nombre) etq, a.partida_id grupo FROM actividades a JOIN partidas p ON p.id = a.partida_id WHERE p.proyecto_id = $pid ORDER BY p.orden, a.orden",
            'partida' => "SELECT id, codigo cod, nombre nom, CONCAT(codigo, ' ', nombre) etq FROM partidas WHERE proyecto_id = $pid ORDER BY orden",
            'material' => "SELECT id, referencia cod, nombre nom, nombre etq FROM materiales WHERE proyecto_id = $pid ORDER BY nombre",
            'submittal' => "SELECT id, numero_submittal cod, CONCAT(numero_submittal, ' ', especialidad) nom, numero_submittal etq FROM submittals WHERE proyecto_id = $pid ORDER BY id",
            'punch' => "SELECT id, CONCAT('#', id) cod, titulo nom, CONCAT('#', id, ' ', titulo) etq, actividad_id grupo, estado FROM punch_items WHERE proyecto_id = $pid ORDER BY estado = 'cerrado', id",
            'rfi' => "SELECT id, numero cod, asunto nom, CONCAT(numero, ' ', asunto) etq, actividad_id grupo, estado FROM rfis WHERE proyecto_id = $pid ORDER BY estado = 'cerrado', id",
        ][$tipo];
        $out = [];
        foreach (self::filas($sql) as $f) $out[(int)$f['id']] = $f + ['pal' => Voz::palabras(Voz::normalizar((string)$f['nom']))];
        return $cache[$k] = $out;
    }

    /** Misma palabra aunque cambie el plural o la terminación: «rociadores» ~ «rociador» */
    private static function igualPalabra(string $a, string $b): bool
    {
        if ($a === $b) return true;
        $n = min(strlen($a), strlen($b));
        return $n >= 4 && abs(strlen($a) - strlen($b)) <= 2 && strncmp($a, $b, $n) === 0 && !ctype_digit($a) && !ctype_digit($b);
    }

    private static function comunes(array $a, array $b): int
    {
        return count(array_filter($a, function ($x) use ($b) {
            foreach ($b as $y) if (self::igualPalabra($x, $y)) return true;
            return false;
        }));
    }

    /** Actividad, material, punch… de la página que el usuario tiene abierta */
    private static function pagina(int $pid, string $url): ?array
    {
        $u = parse_url($url);
        parse_str((string)($u['query'] ?? ''), $q);
        $ruta = (string)($u['path'] ?? '');
        $id = is_scalar($q['id'] ?? null) ? (int)$q['id'] : 0;
        $tipo = match (true) {
            str_starts_with($ruta, '/programa/actividades/') => 'actividad',
            str_starts_with($ruta, '/materiales/') => 'material',
            str_starts_with($ruta, '/punch/ver') => 'punch',
            str_starts_with($ruta, '/submittals/') => 'submittal',
            default => null,
        };
        if (!$tipo || !$id) return null;
        $e = self::entidades($pid, $tipo)[$id] ?? null;
        return $e ? ['tipo' => $tipo, 'id' => $id, 'etq' => $e['etq']] : null;
    }

    /**
     * Encuentra el registro al que se refiere $ref. Con duda devuelve opciones; no elige por el usuario.
     * @return array{id: int}|array{opciones: list<array{id: int, etiqueta: string}>, mensaje: string}|array{error: string}
     */
    private static function resolver(int $pid, string $tipo, string $ref, array $c, string $clave): array
    {
        $filas = self::entidades($pid, $tipo);
        $nombre = ['actividad' => 'actividad', 'partida' => 'partida', 'material' => 'material', 'submittal' => 'submittal', 'punch' => 'pendiente (punch)', 'rfi' => 'RFI'][$tipo];
        $elegido = (int)($c['elecciones'][$clave] ?? 0);
        if ($elegido && isset($filas[$elegido])) return ['id' => $elegido];
        $n = Voz::normalizar($ref);
        if ($n === '' || preg_match('/^(?:est[ea]|es[ea]|ell?a|el|la|lo|mism[oa]|la misma|el mismo|est[ea] ' . Voz::normalizar($tipo) . ')$/', $n)) {
            if (($c['pagina']['tipo'] ?? '') === $tipo) return ['id' => $c['pagina']['id']];
            return ['error' => "No sé de qué $nombre hablas: escribe su " . ($tipo === 'material' ? 'nombre' : 'código o nombre') . ' o abre su ficha y vuelve a pedirlo.'];
        }
        $opc = function (array $ids, string $m) use ($filas) {
            return ['opciones' => array_map(fn($id) => ['id' => $id, 'etiqueta' => self::corto($filas[$id]['etq'], 110)], array_slice(array_values(array_unique($ids)), 0, 8)), 'mensaje' => $m];
        };
        $sugeridos = [];
        if ($c['ia']) {
            // El modelo pudo completar o cambiar lo que dijo el usuario: solo cuenta lo que está en su mensaje
            $sugeridos = self::coincidencias($filas, $n, $tipo);
            $n = self::sostener($n, $c['norm']);
            // Contestó con la etiqueta del registro («#213») en vez de copiar lo dicho: valen las palabras de ese registro que sí dijo el usuario
            if ($n === '' && count(array_unique($sugeridos)) === 1) $n = self::sostener(implode(' ', $filas[$sugeridos[0]]['pal']), $c['norm']);
            // No nombró nada («llévala al 20») y el modelo dio lo que está abierto en pantalla
            if ($n === '' && ($c['pagina']['tipo'] ?? '') === $tipo && array_unique($sugeridos) === [$c['pagina']['id']]) return ['id' => $c['pagina']['id']];
            if ($n === '') return $sugeridos ? $opc($sugeridos, "¿Te refieres a est" . (in_array($tipo, ['actividad', 'partida'], true) ? 'a' : 'e') . " $nombre?") : ['error' => "No encontré en tu mensaje de qué $nombre hablas. Escribe su código o nombre."];
        }
        $ids = self::coincidencias($filas, $n, $tipo);
        if (count($ids) === 1) return ['id' => $ids[0]];
        if (!$ids) return $sugeridos ? $opc($sugeridos, "¿Te refieres a alguno de estos?") : ['error' => "No encontré " . ($tipo === 'actividad' || $tipo === 'partida' ? 'la' : 'el') . " $nombre «" . self::corto($ref, 60) . '».'];
        usort($ids, fn($a, $b) => in_array($b, $sugeridos, true) <=> in_array($a, $sugeridos, true));
        return $opc($ids, 'Varios coinciden con «' . self::corto($ref, 60) . '»: elige cuál.');
    }

    /** De lo que devolvió el modelo, lo que de verdad está en el mensaje del usuario (códigos completos y palabras) */
    private static function sostener(string $ref, string $texto): string
    {
        preg_match_all('/(?<![\d.])\d+(?:\.\d+)+(?![\d.])/', $texto, $m);
        if (preg_match('/(?<![\d.])\d+(?:\.\d+)+(?![\d.])/', $ref, $k)) {
            if (in_array($k[0], $m[0], true)) return $k[0];
            $ref = str_replace($k[0], ' ', $ref);
        }
        if ($ref !== '' && (mb_strlen($ref) > 1 || ctype_digit($ref)) && preg_match('/(?<![a-z0-9])' . preg_quote($ref, '/') . '(?![a-z0-9])/', $texto)) return $ref;
        $t = Voz::palabras($texto);
        $out = [];
        foreach (Voz::palabras($ref) as $w) {
            if (self::comunes([$w], $t) > 0) { $out[] = $w; continue; }
            // Copió mal una palabra («cancillería» por «cancelería»): vale la del usuario
            if (strlen($w) >= 7) foreach ($t as $y) if (strlen($y) >= 7 && $y[0] === $w[0] && levenshtein($w, $y) <= 2) { $out[] = $y; break; }
        }
        return implode(' ', array_unique($out));
    }

    /** @return list<int> ids que coinciden, los más parecidos primero. Uno solo = sin duda */
    private static function coincidencias(array $filas, string $n, string $tipo): array
    {
        $n = trim((string)preg_replace('/^(?:partida|actividad|material|punch|pendiente|submittal|rfi)\s+(?=\S)/', '', $n));
        if ($n === '') return [];
        // Código o número exacto
        $cod = array_keys(array_filter($filas, fn($f) => (string)$f['cod'] !== '' && Voz::normalizar((string)$f['cod']) === $n));
        if ($cod) return $cod;
        if ($tipo === 'partida' && preg_match('/^\d+$/', $n)) return array_keys(array_filter($filas, fn($f) => preg_match('/^' . $n . '(?:\.0+)?$/', trim((string)$f['cod']))));
        if ($tipo === 'punch' && preg_match('/^#?(\d+)$/', $n, $m)) return isset($filas[(int)$m[1]]) ? [(int)$m[1]] : [];
        if (in_array($tipo, ['rfi', 'submittal'], true) && preg_match('/^(?:rfi)?[\s#-]*0*(\d+)$/', $n, $m)) return array_keys(array_filter($filas, fn($f) => preg_match('/0*(\d+)\s*$/', (string)$f['cod'], $k) && $k[1] === $m[1]));
        if ($tipo === 'actividad' && preg_match('/^(\d+(?:\.\d+)+)\b/', $n, $m)) return array_keys(array_filter($filas, fn($f) => trim((string)$f['cod']) === $m[1]));
        // Por nombre: todas las palabras dichas deben estar; si no hay ninguno así, los que compartan la mayoría se ofrecen como duda
        $t = Voz::palabras($n);
        if (!$t) return [];
        $todas = $parcial = [];
        foreach ($filas as $id => $f) {
            $k = self::comunes($t, $f['pal']);
            if ($k === count($t)) $todas[$id] = $k / max(1, count($f['pal']));
            elseif ($k >= 1 && $k / count($t) >= 0.5) $parcial[$id] = $k / count($t);
        }
        if ($todas) {
            arsort($todas);
            $ids = array_keys($todas);
            // Una sola palabra que no es la principal del nombre («acero» en «Rociadores y tubería de acero») no basta: se pregunta
            if (count($ids) === 1 && count($t) === 1 && !self::igualPalabra($t[0], (string)($filas[$ids[0]]['pal'][0] ?? ''))) return [$ids[0], $ids[0]];
            return $todas[$ids[0]] >= 1 && ($todas[$ids[1] ?? -1] ?? 0) < 1 ? [$ids[0]] : $ids;   // nombre completo exacto gana
        }
        arsort($parcial);
        $ids = array_keys($parcial);
        // Coincidencia parcial única: se devuelve repetida para que se pregunte en vez de darla por buena
        return count($ids) === 1 ? [$ids[0], $ids[0]] : $ids;
    }

    // =====================================================================================================================
    // 3. Intención → pasos concretos (con ids y valores del servidor)
    // =====================================================================================================================

    /** Deja solo los campos conocidos, como textos cortos */
    private static function sanear(array $lista): array
    {
        $out = [];
        foreach (array_slice($lista, 0, 12) as $x) {
            if (!is_array($x) || !isset(self::ACCIONES[$x['accion'] ?? ''])) continue;
            $y = ['accion' => $x['accion']];
            foreach (self::CAMPOS as $c) {
                $v = $x[$c] ?? null;
                if ($v === null || is_array($v) || (is_string($v) && trim($v) === '')) continue;
                $y[$c] = is_bool($v) ? $v : (is_int($v) ? $v : trim(mb_substr((string)$v, 0, $c === 'texto' ? 2000 : 200)));
            }
            // «3.2, 3.3 y 3.4» en un solo paso: uno por actividad
            if (isset($y['actividad']) && preg_match_all('/(?<![\d.])\d+(?:\.\d+)+(?![\d.])/', (string)$y['actividad'], $m) > 1) {
                foreach (array_unique($m[0]) as $cod) $out[] = ['actividad' => $cod] + $y;
                continue;
            }
            $out[] = $y;
        }
        return array_slice($out, 0, self::MAX_PASOS);
    }

    /** Tropiezos típicos del modelo local que se arreglan con lo que dijo el usuario (idempotente). @return list<array> */
    private static function reparar(array $x, string $norm): array
    {
        if (!$x) return [];
        $ac = $x['accion'];
        // El material escrito en «actividad», o el código de la actividad en «partida»
        if (in_array($ac, ['editar_material', 'comprado', 'entregado'], true) && !isset($x['material']) && isset($x['actividad']) && empty($x['todos'])) { $x['material'] = $x['actividad']; unset($x['actividad']); }
        if (isset($x['partida']) && !isset($x['actividad']) && preg_match('/^\d+(?:\.\d+)+$/', (string)$x['partida']) && in_array($ac, ['vincular_material', 'quitar_material', 'avance', 'mover', 'duracion', 'crear_punch', 'crear_rfi'], true) && empty($x['todos'])) { $x['actividad'] = $x['partida']; unset($x['partida']); }
        // Dijo un solo código y el modelo contestó «esta» (o lo dejó vacío)
        if (in_array($ac, ['avance', 'mover', 'duracion', 'renombrar', 'descripcion', 'crear_restriccion', 'resolver_restriccion'], true) && !isset($x['partida']) && preg_match('/^(?:est[ea]|la|)$/', Voz::normalizar((string)($x['actividad'] ?? '')))
            && preg_match_all('/(?<![\d.\/-])\d+(?:\.\d+)+(?![\d.])(?! ?%)/', $norm, $m) && count(array_unique($m[0])) === 1) $x['actividad'] = $m[0][0];
        // «deja la 9.2 en 22 días»: esos 22 son días, no avance
        if ($ac === 'avance' && preg_match('/\d{1,3}/', (string)($x['valor'] ?? ''), $m) && preg_match("/(?<![\\d.])$m[0] dias?\\b/", $norm) && !preg_match("/(?<![\\d.])$m[0](?! dias?\\b)(?![\\d.])/", $norm)) {
            unset($x['valor']);
            return [['accion' => 'duracion', 'dias' => (int)$m[0]] + $x];
        }
        // Un tipo de restricción que no se dijo no filtra nada
        if ($ac === 'resolver_restriccion' && isset($x['tipo']) && !self::comunes(Voz::palabras($x['tipo']), Voz::palabras($norm))) unset($x['tipo']);
        // Cantidad o costo sin valor: el único número suelto del mensaje
        if ($ac === 'editar_material' && !isset($x['valor']) && !isset($x['texto']) && preg_match('/cantidad|costo/', (string)($x['campo'] ?? '')) && preg_match_all('/(?<![\w.])\d+(?:\.\d+)?(?![\w.])/', $norm, $m) === 1) $x['valor'] = $m[0][0];
        // Comprar no es recibir: manda el verbo que usó
        if ($ac === 'comprado' || $ac === 'entregado') {
            $compra = (bool)preg_match('/\b(?:compr|adquir|pedid|pedimos|ordenad)/', $norm);
            $llego = (bool)preg_match('/\b(?:entreg|lleg|recib|descarg)/', $norm);
            if ($compra !== $llego) $x['accion'] = $ac = $compra ? 'comprado' : 'entregado';
            // «la entrega será el 12 de febrero», «la compra queda para el 4 de enero»: fechas programadas, no algo ya hecho
            $f = OrdenesTexto::fechasEn($norm);
            if (count($f) === 1 && $f[0] > date('Y-m-d') && isset($x['material'])) $x = ['accion' => 'editar_material', 'material' => $x['material'], 'campo' => $ac === 'entregado' ? 'fecha de entrega' : 'fecha de compra', 'valor' => date('d/m/Y', strtotime($f[0]))];
        }
        if ($ac !== 'mover') return [$x];
        // Cantidad de semanas: el modelo las pasa a días a su manera (7, 5, 14…) y aquí se toma la que se dijo
        if (preg_match_all('/(?<![\d.])(\d{1,2}) semanas?\b/', $norm, $m) === 1 && !preg_match('/\d dias?\b/', $norm) && isset($x['dias'])) {
            $x['dias'] = ((int)$x['dias'] < 0 || preg_match('/\badelant|semanas? antes/', $norm) ? -1 : 1) * (int)$m[1][0];
            $x['unidad'] = 'semanas';
        }
        // Una «fecha» que no lo es, junto a una cantidad de días: vale la cantidad
        foreach (['inicio', 'fin'] as $k) if (isset($x[$k], $x['dias']) && !OrdenesTexto::fecha((string)$x[$k])) unset($x[$k]);
        // Fecha y días a la vez: «para el 1 de marzo con 20 días de duración» son dos cambios
        if ((isset($x['inicio']) || isset($x['fin'])) && isset($x['dias'])) {
            $d = abs((int)$x['dias']);
            $e = $x;
            unset($x['dias'], $x['unidad']);
            if ($d && isset($x['inicio']) && !isset($x['fin']) && preg_match("/(?<![\\d.])$d dias?\\b/", $norm) && preg_match('/\bdura/', $norm)) return [$x, ['accion' => 'duracion', 'dias' => $d] + array_intersect_key($e, ['actividad' => 1, 'partida' => 1, 'todos' => 1])];
        }
        // «quítale 5 días de duración» no es recorrerla
        if (isset($x['dias']) && preg_match('/\bdura/', $norm) && !preg_match('/\b(?:recorr|muev|mov|atras|retras|adelant|pospon|pospong|desplaz|pas[ae])/', $norm)) $x['duda'] = 'Hablaste de duración y esto cambia las fechas de inicio y fin: revísalo.';
        return [$x];
    }

    private static function paso(string $accion, array $params, array $entidad, string $titulo, array $mas = []): array
    {
        return ['accion' => $accion, 'params' => $params, 'entidad' => $entidad, 'titulo' => $titulo, 'estado' => 'lista', 'marcado' => true, 'avisos' => [], 'mensaje' => ''] + ['cambios' => [], 'impacto' => '', 'opciones' => null] + $mas;
    }

    private static function mal(string $accion, string $titulo, string $mensaje, string $abrir = ''): array
    {
        return ['estado' => 'bloqueada', 'marcado' => false, 'mensaje' => $mensaje, 'abrir' => $abrir] + self::paso($accion, [], ['', 0, ''], $titulo);
    }

    /** ¿El número está en lo que escribió el usuario? (solo se comprueba lo que interpretó el modelo) */
    private static function numeroDicho($v, string $norm): bool
    {
        return (bool)preg_match('/(?<![\d.])' . preg_quote((string)abs((int)$v), '/') . '(?![\d.])/', $norm);
    }

    /** @return list<array> pasos de una intención */
    private static function pasosDe(Proyecto $p, array $x, array $c): array
    {
        $pid = (int)$p->id;
        $ac = $x['accion'];
        $verbo = ucfirst(self::ACCIONES[$ac][0]);
        $uno = function (string $tipo, string $campo) use ($pid, $x, $c, $ac, $verbo) {
            $r = self::resolver($pid, $tipo, (string)($x[$campo] ?? ''), $c, $campo);
            if (isset($r['id'])) return $r['id'];
            if (isset($r['error'])) return self::mal($ac, $verbo, $r['error']);
            return ['estado' => 'elegir', 'marcado' => false, 'mensaje' => $r['mensaje'], 'opciones' => ['clave' => $campo, 'lista' => $r['opciones']]] + self::paso($ac, [], ['', 0, ''], $verbo);
        };
        /** Fecha dicha → [Y-m-d, aviso] o null */
        $fecha = function (string $campo) use ($x, $c): ?array {
            $f = OrdenesTexto::fecha((string)$x[$campo]);
            if (!$f) return null;
            return [$f, $c['ia'] && !in_array($f, $c['fechas'], true) ? 'Revisa la fecha: no la encontré tal cual en tu mensaje.' : ''];
        };
        $grupo = !empty($x['todos']) && (isset($x['partida']) || isset($x['actividad']));

        // ---------- actividades ----------
        if (in_array($ac, ['avance', 'mover', 'duracion', 'renombrar', 'descripcion', 'crear_restriccion', 'resolver_restriccion'], true)) {
            $ids = [];
            if (isset($x['partida']) && (!isset($x['actividad']) || !empty($x['todos'])) && !in_array($ac, ['renombrar', 'descripcion', 'crear_restriccion'], true)) {
                $pa = $uno('partida', 'partida');
                if (is_array($pa)) return [$pa];
                foreach (self::entidades($pid, 'actividad') as $id => $f) if ((int)$f['grupo'] === $pa) $ids[] = $id;
                if (!$ids) return [self::mal($ac, $verbo, 'Esa partida no tiene actividades.')];
            } else {
                $a = $uno('actividad', 'actividad');
                if (is_array($a)) return [$a];
                $ids = [$a];
            }
            if (count($ids) > self::MAX_PASOS) return [self::mal($ac, $verbo, 'Son ' . count($ids) . ' actividades y el máximo por orden es ' . self::MAX_PASOS . '. Pídelo en partes.')];
            $out = [];
            foreach ($ids as $id) foreach (self::pasosActividad($p, $x, $c, $id, count($ids) > 1, $fecha) as $s) $out[] = $s;
            if (!$out) return [self::mal($ac, $verbo, $ac === 'resolver_restriccion' ? 'No hay restricciones activas ahí.' : 'No hay nada que cambiar: todas están ya así.')];
            return $out;
        }
        if ($ac === 'dependencia' || $ac === 'quitar_dependencia') {
            $a = $uno('actividad', 'actividad');
            if (is_array($a)) return [$a];
            $b = $uno('actividad', 'otra');
            if (is_array($b)) return [$b];
            $e = self::entidades($pid, 'actividad');
            if ($ac === 'quitar_dependencia') {
                $hay = fn($pr, $su) => (bool)self::filas("SELECT 1 FROM actividad_dependencias WHERE proyecto_id = $pid AND predecesora_id = $pr AND sucesora_id = $su");
                [$pr, $su] = $hay($b, $a) ? [$b, $a] : [$a, $b];
                if (!$hay($pr, $su)) return [self::mal($ac, $verbo, "No hay relación entre {$e[$a]['cod']} y {$e[$b]['cod']}.")];
                return [self::paso($ac, ['pred' => $pr, 'suc' => $su], ['dependencia', $su, $e[$pr]['cod'] . ' → ' . $e[$su]['cod']], "Quitar la relación {$e[$pr]['cod']} → {$e[$su]['cod']}")];
            }
            $tipo = strtoupper((string)($x['tipo'] ?? ''));
            $tipo = isset(Dependencias::TIPOS[$tipo]) ? $tipo : 'FS';
            $d = (int)($x['dias'] ?? 0);
            return [self::paso($ac, ['pred' => $b, 'suc' => $a, 'tipo' => $tipo, 'retraso' => $d], ['dependencia', $a, $e[$b]['cod'] . ' → ' . $e[$a]['cod']],
                "{$e[$a]['cod']} depende de {$e[$b]['cod']} ($tipo" . ($d ? ($d > 0 ? ', +' : ', ') . "$d d" : '') . ')')];
        }
        if ($ac === 'dia_no_habil') {
            $f = isset($x['inicio']) ? $fecha('inicio') : null;
            if (!$f) return [self::mal($ac, $verbo, 'No entendí qué día. Escríbelo como «24 de diciembre».')];
            $s = self::paso($ac, ['fecha' => $f[0], 'motivo' => self::corto($x['texto'] ?? '', 190) ?: 'Día no hábil', 'tipo' => ($x['tipo'] ?? '') === 'festivo' ? 'festivo' : 'otro'], ['calendario', 0, $f[0]], 'Día no hábil: ' . self::dia($f[0]));
            return [self::avisar($s, $f[1])];
        }

        // ---------- materiales ----------
        if (in_array($ac, ['comprado', 'entregado', 'editar_material', 'vincular_material', 'quitar_material', 'vincular_submittal', 'quitar_submittal', 'sincronizar_msr'], true)) {
            if ($ac === 'sincronizar_msr' && !isset($x['material'])) return [self::paso($ac, [], ['proyecto', $pid, 'MSR'], 'Actualizar las fechas de instalación del MSR')];
            $mats = self::entidades($pid, 'material');
            if ($grupo && !isset($x['material']) && in_array($ac, ['comprado', 'entregado', 'sincronizar_msr'], true)) {
                $porPartida = isset($x['partida']);
                $g = $uno($porPartida ? 'partida' : 'actividad', $porPartida ? 'partida' : 'actividad');
                if (is_array($g)) return [$g];
                $falta = $ac === 'comprado' ? " AND m.compra <> 'comprado'" : ($ac === 'entregado' ? ' AND m.fecha_entrega_real IS NULL' : '');
                $ids = array_map('intval', array_column(self::filas("SELECT DISTINCT m.id, m.nombre FROM materiales m JOIN actividad_materiales am ON am.material_id = m.id JOIN actividades a ON a.id = am.actividad_id
                    WHERE m.proyecto_id = $pid AND " . ($porPartida ? "a.partida_id = $g" : "a.id = $g") . "$falta ORDER BY m.nombre"), 'id'));
                $donde = self::entidades($pid, $porPartida ? 'partida' : 'actividad')[$g]['etq'];
                if (!$ids) return [self::mal($ac, $verbo, "No hay materiales vinculados a «{$donde}» que falten por marcar.", '/materiales')];
                if (count($ids) > self::MAX_PASOS) return [self::mal($ac, $verbo, 'Son ' . count($ids) . ' materiales y el máximo por orden es ' . self::MAX_PASOS . '. Pídelo por actividad.')];
            } else {
                $m = $uno('material', 'material');
                if (is_array($m)) return [$m];
                $ids = [$m];
            }
            $out = [];
            foreach ($ids as $m) {
                $ent = ['material', $m, $mats[$m]['nom']];
                $nom = self::corto($mats[$m]['nom'], 70);
                switch ($ac) {
                    case 'comprado': $out[] = self::paso($ac, ['material_id' => $m], $ent, "Comprado: $nom"); break;
                    case 'entregado': $out[] = self::paso($ac, ['material_id' => $m], $ent, "Entregado hoy: $nom"); break;
                    case 'sincronizar_msr': $out[] = self::paso($ac, ['material_id' => $m], $ent, "Actualizar el MSR: $nom"); break;
                    case 'editar_material':
                        $campo = self::CAMPOS_MATERIAL[trim(Voz::sinAcentos((string)($x['campo'] ?? '')))] ?? (in_array($x['campo'] ?? '', self::CAMPOS_MATERIAL, true) ? $x['campo'] : null);
                        $v = trim((string)($x['valor'] ?? $x['texto'] ?? ''));
                        if (!$campo || $v === '') { $out[] = self::mal($ac, "Editar: $nom", $campo ? 'Falta el valor nuevo.' : 'Ese dato se cambia en la ficha del material.', "/materiales/editar?id=$m"); break; }
                        $av = '';
                        if (str_starts_with($campo, 'fecha_')) {
                            $f = $fecha('valor');
                            if (!$f) { $out[] = self::mal($ac, "Editar: $nom", "No entendí la fecha «{$v}»."); break; }
                            [$v, $av] = $f;
                        } elseif (in_array($campo, ['cantidad', 'costo_unitario'], true)) {
                            $num = str_replace(',', '', (string)preg_replace('/[^\d.,]/', '', $v));
                            if (!is_numeric($num)) { $out[] = self::mal($ac, "Editar: $nom", "«{$v}» no es un número."); break; }
                            $v = $num;
                        } elseif ($c['ia'] && !str_contains($c['norm'], Voz::normalizar($v))) $av = 'Revisa el valor: no lo encontré tal cual en tu mensaje.';
                        $out[] = self::avisar(self::paso($ac, ['material_id' => $m, 'campo' => $campo, 'valor' => $v], $ent, self::ETIQUETAS[$campo] . " de $nom"), $av);
                        break;
                    case 'vincular_material':
                    case 'quitar_material':
                        $a = $uno('actividad', 'actividad');
                        if (is_array($a)) { $out[] = $a; break; }
                        $act = self::entidades($pid, 'actividad')[$a]['etq'];
                        $ya = (bool)self::filas("SELECT 1 FROM actividad_materiales WHERE actividad_id = $a AND material_id = $m");
                        if ($ya === ($ac === 'vincular_material')) { $out[] = self::yaEsta($ac, $ent, $nom, $ya ? "Ya está vinculado a «{$act}»." : "No está vinculado a «{$act}»."); break; }
                        $out[] = self::paso($ac, ['material_id' => $m, 'actividad_id' => $a], $ent, ($ya ? "Quitar $nom de " : "Vincular $nom a ") . $act);
                        break;
                    default:
                        $s = $uno('submittal', 'submittal');
                        if (is_array($s)) { $out[] = $s; break; }
                        $num = self::entidades($pid, 'submittal')[$s]['etq'];
                        $ya = (bool)self::filas("SELECT 1 FROM submittal_materiales WHERE submittal_id = $s AND material_id = $m");
                        if ($ya === ($ac === 'vincular_submittal')) { $out[] = self::yaEsta($ac, $ent, $nom, $ya ? "Ya está en el submittal {$num}." : "No está en el submittal {$num}."); break; }
                        $out[] = self::paso($ac, ['material_id' => $m, 'submittal_id' => $s], $ent, ($ya ? "Quitar $nom del submittal " : "Agregar $nom al submittal ") . $num);
                }
            }
            return $out;
        }

        // ---------- punch y RFI ----------
        if ($ac === 'estado_punch' || $ac === 'estado_rfi') {
            $tipo = $ac === 'estado_punch' ? 'punch' : 'rfi';
            $estados = $tipo === 'punch' ? Punch::ESTADOS : Rfi::ESTADOS;
            $v = str_replace(' ', '_', Voz::sinAcentos((string)($x['valor'] ?? '')));
            if (!isset($estados[$v])) return [self::mal($ac, $verbo, 'No entendí a qué estado cambiarlo (' . implode(', ', array_map('mb_strtolower', $estados)) . ').')];
            $duda = '';
            if ($c['ia']) {
                // El estado debe salir de lo que dijo: «ya lo respondieron» es respondido aunque el modelo conteste cerrado
                $dicho = array_keys(array_filter(['cerrado' => 'cerr|cierr', 'respondido' => 'respond|respuest|contest', 'corregido' => 'correg|corrig|arregl|repar', 'abierto' => '\\babr|abiert|reabr', 'rechazado' => 'rechaz|no procede', 'en_proceso' => 'proceso|trabajando|atendiendo'],
                    fn($re, $k) => isset($estados[$k]) && preg_match("/$re/", $c['norm']), ARRAY_FILTER_USE_BOTH));
                if (count($dicho) === 1) $v = $dicho[0];
                elseif (!in_array($v, $dicho, true)) $duda = 'Revisa el estado: no quedó claro en tu mensaje.';
            }
            $e = self::entidades($pid, $tipo);
            if ($grupo && !isset($x['elemento'])) {
                $g = $uno(isset($x['partida']) ? 'partida' : 'actividad', isset($x['partida']) ? 'partida' : 'actividad');
                if (is_array($g)) return [$g];
                $acts = isset($x['partida']) ? array_keys(array_filter(self::entidades($pid, 'actividad'), fn($f) => (int)$f['grupo'] === $g)) : [$g];
                $ids = array_keys(array_filter($e, fn($f) => $f['grupo'] !== null && in_array((int)$f['grupo'], $acts, true) && $f['estado'] !== $v && $f['estado'] !== 'rechazado'));
                if (!$ids) return [self::mal($ac, $verbo, 'No hay ninguno por cambiar ahí.')];
                if (count($ids) > self::MAX_PASOS) return [self::mal($ac, $verbo, 'Son ' . count($ids) . ' y el máximo por orden es ' . self::MAX_PASOS . '.')];
            } else {
                $i = $uno($tipo, 'elemento');
                if (is_array($i)) return [$i];
                $ids = [$i];
            }
            return array_map(fn($i) => self::avisar(self::paso($ac, ['id' => $i, 'estado' => $v], [$tipo, $i, $e[$i]['nom']], ($tipo === 'punch' ? 'Punch ' : '') . self::corto($e[$i]['etq'], 80) . ' → ' . $estados[$v]), $duda), $ids);
        }

        // ---------- crear punch, RFI o nota ----------
        $texto = trim((string)($x['texto'] ?? ''));
        if ($texto === '') return [self::mal($ac, $verbo, 'Falta decir qué escribir.')];
        if (str_starts_with($texto, '¿') && !str_ends_with($texto, '?')) $texto .= '?';
        $nivel = isset(Punch::SEVERIDADES[Voz::sinAcentos((string)($x['nivel'] ?? ''))]) ? Voz::sinAcentos((string)$x['nivel']) : 'media';
        $av = '';
        $limite = '';
        if (isset($x['limite']) && $f = $fecha('limite')) [$limite, $av] = $f;
        $aid = 0;
        if (isset($x['actividad']) && $ac !== 'nota') {
            $aid = $uno('actividad', 'actividad');
            if (is_array($aid)) {
                // Sin actividad clara el registro sirve igual: solo se pregunta si el usuario mencionó una que existe
                if ($aid['estado'] === 'elegir') return [$aid];
                $av = trim("$av Sin actividad: " . $aid['mensaje']);
                $aid = 0;
            }
        }
        $titulo = mb_strtoupper(mb_substr($texto, 0, 1)) . mb_substr($texto, 1);
        $resp = self::corto($x['responsable'] ?? '', 150);
        if ($ac === 'nota') {
            $fn = isset($x['inicio']) ? $fecha('inicio') : null;
            $d = ['descripcion' => $titulo, 'importancia' => $nivel, 'fecha' => $fn[0] ?? date('Y-m-d'), 'departamento' => ''];
            return [self::avisar(self::paso($ac, $d, ['bitacora', 0, self::corto($titulo, 80)], 'Nota de bitácora: ' . self::corto($titulo, 80)), $fn[1] ?? '')];
        }
        if ($ac === 'crear_punch') $d = ['titulo' => self::corto($titulo, 200), 'descripcion' => mb_strlen($titulo) > 200 ? $titulo : '', 'severidad' => $nivel, 'actividad_id' => $aid, 'responsable' => $resp, 'ubicacion' => self::corto($x['ubicacion'] ?? '', 200), 'fecha_limite' => $limite];
        else $d = ['asunto' => self::corto($titulo, 200), 'pregunta' => $titulo, 'prioridad' => $nivel, 'actividad_id' => $aid, 'responsable' => $resp, 'fecha_limite' => $limite];
        $s = self::paso($ac, $d, [$ac === 'crear_punch' ? 'punch' : 'rfi', 0, self::corto($titulo, 80)], ($ac === 'crear_punch' ? 'Nuevo punch: ' : 'Nuevo RFI: ') . self::corto($titulo, 80));
        if ($av !== '') $s['avisos'][] = $av;
        return [$s];
    }

    private static function yaEsta(string $accion, array $ent, string $nom, string $msg): array
    {
        return ['estado' => 'sin_cambio', 'marcado' => false, 'mensaje' => $msg] + self::paso($accion, [], $ent, $nom);
    }

    /** Un aviso de «revisa esto» deja el paso sin marcar: el usuario lo palomea a conciencia */
    private static function avisar(array $s, string $aviso): array
    {
        if ($aviso !== '') { $s['avisos'][] = $aviso; $s['marcado'] = false; }
        return $s;
    }

    /** @return list<array> pasos de una intención sobre una actividad concreta ($enGrupo: se callan las que ya están así) */
    private static function pasosActividad(Proyecto $p, array $x, array $c, int $id, bool $enGrupo, callable $fecha): array
    {
        $pid = (int)$p->id;
        $ac = $x['accion'];
        $a = Actividad::find($id);
        $etq = trim($a->codigo . ' ' . $a->nombre);
        $ent = ['actividad', $id, $etq];
        $ficha = "/programa/actividades/editar?id=$id";
        $conSubs = \Model\Subactividad::existePara($id);
        $historico = (int)$a->progreso > 0 ? 'Ya tiene ' . (int)$a->progreso . ' % de avance: marca la casilla si quieres corregir su histórico.' : '';
        switch ($ac) {
            case 'avance':
                $v = (string)($x['valor'] ?? '');
                $v = preg_match('/\d{1,3}/', $v, $m) ? (int)$m[0] : null;
                if ($v === null || $v > 100) return [self::mal($ac, $etq, 'El avance debe ser un número de 0 a 100.')];
                if ($enGrupo && (int)$a->progreso === $v) return [];
                if ($conSubs) return [self::mal($ac, "$etq · avance $v %", 'Tiene subactividades y su avance es el promedio de ellas: cámbialo en cada subactividad.', $ficha)];
                $ok = !$c['ia'] || self::numeroDicho($v, $c['norm']) || ($v === 100 && preg_match('/termin|complet|conclu|acab|list[oa]|cien/', $c['norm']));
                return [self::avisar(self::paso($ac, ['actividad_id' => $id, 'progreso' => $v], $ent, "$etq · avance $v %"), $ok ? '' : "Revisa el valor: «{$v} %» no está en tu mensaje.")];
            case 'renombrar':
            case 'descripcion':
                $t = trim((string)($x['texto'] ?? ''));
                if ($t === '') return [self::mal($ac, $etq, 'Falta el texto nuevo.')];
                $ok = !$c['ia'] || str_contains($c['norm'], Voz::normalizar($t));
                return [self::avisar(self::paso($ac, ['actividad_id' => $id, 'texto' => $t], $ent, ($ac === 'renombrar' ? 'Renombrar ' : 'Descripción de ') . $etq), $ok ? '' : 'Revisa el texto: no es exactamente el que escribiste.')];
            case 'crear_restriccion':
                return [self::pasoRestriccion($p, $x, $c, $a, $etq, $fecha)];
            case 'resolver_restriccion':
                $tipo = trim(Voz::sinAcentos((string)($x['tipo'] ?? '')));
                $rs = array_filter(self::filas("SELECT r.id, r.descripcion, COALESCE(t.nombre, 'Restricción') tipo FROM restricciones r LEFT JOIN tipos_restriccion t ON t.id = r.tipo_id WHERE r.actividad_id = $id AND r.estado = 'activa' ORDER BY r.id"),
                    fn($r) => $tipo === '' || self::comunes(Voz::palabras($tipo), Voz::palabras($r['tipo'])) > 0);
                $el = (int)($c['elecciones']['restriccion'] ?? 0);
                if ($el && in_array($el, array_map('intval', array_column($rs, 'id')), true)) $rs = array_filter($rs, fn($r) => (int)$r['id'] === $el);
                if (!$rs) return $enGrupo ? [] : [self::mal($ac, $etq, 'No tiene restricciones activas' . ($tipo !== '' ? " de $tipo" : '') . '.', $ficha)];
                if (count($rs) > 1 && empty($x['todos']) && !$enGrupo) return [['estado' => 'elegir', 'marcado' => false, 'mensaje' => 'Tiene varias restricciones activas: elige cuál, o pide «resuelve las restricciones de la ' . $a->codigo . '».',
                    'opciones' => ['clave' => 'restriccion', 'lista' => array_map(fn($r) => ['id' => (int)$r['id'], 'etiqueta' => $r['tipo'] . ': ' . self::corto($r['descripcion'], 90)], array_values($rs))]] + self::paso($ac, [], $ent, "Resolver restricción de $etq")];
                return array_map(fn($r) => self::paso($ac, ['restriccion_id' => (int)$r['id'], 'actividad_id' => $id], ['restriccion', (int)$r['id'], self::corto($r['descripcion'], 100)], "Resolver restricción de {$a->codigo} · {$r['tipo']}: " . self::corto($r['descripcion'], 80)), array_values($rs));
            case 'duracion':
                $d = abs((int)($x['dias'] ?? 0));
                if ((int)$a->hito) return $enGrupo ? [] : [self::mal($ac, $etq, 'Es un hito: no tiene duración.')];
                if ($conSubs) return [self::mal($ac, "$etq · $d días", 'Tiene subactividades y su duración sale de ellas: cámbiala en cada una.', $ficha)];
                if ($d < 1) return [self::mal($ac, $etq, 'La duración debe ser de al menos 1 día.')];
                if ($enGrupo && (int)$a->duracion_dias === $d) return [];
                $s = self::avisar(self::paso($ac, ['actividad_id' => $id, 'dur' => $d], $ent, "$etq · $d días hábiles"), $historico);
                return [self::avisar($s, $c['ia'] && !self::numeroDicho($d, $c['norm']) ? "Revisa la duración: «{$d}» no está en tu mensaje." : '')];
        }
        // ---- mover
        $cal = new Calendario($pid, (int)($a->calendario_id ?? 0));
        $habil = function (string $f, int $paso) use ($cal): string {
            for ($i = 0; $i < 60 && !$cal->esHabil($f); $i++) $f = date('Y-m-d', strtotime("$f " . ($paso > 0 ? '+1' : '-1') . ' day'));
            return $f;
        };
        $avisos = [];
        $dur = max(1, (int)$a->duracion_dias);
        if (isset($x['inicio']) || isset($x['fin'])) {
            $i = isset($x['inicio']) ? $fecha('inicio') : null;
            $f = isset($x['fin']) ? $fecha('fin') : null;
            if ((isset($x['inicio']) && !$i) || (isset($x['fin']) && !$f)) return [self::mal($ac, $etq, 'No entendí la fecha «' . self::corto(!$i && isset($x['inicio']) ? $x['inicio'] : $x['fin'], 40) . '». Escríbela como «15 de enero».')];
            foreach ([$i, $f] as $y) if ($y && $y[1] !== '') $avisos[] = $y[1];
            if ($f && $conSubs) return [self::mal($ac, $etq, 'Tiene subactividades y su fecha de fin sale de ellas: cámbiala en cada una (el inicio sí se puede mover).', $ficha)];
            $ini = $i ? $habil($i[0], 1) : (string)$a->fecha_inicio;
            $nota = $i && $ini !== $i[0] ? self::dia($i[0]) . ' no es hábil: se usa el ' . self::dia($ini) . '.' : '';
            if ($f) {
                $fin = $habil($f[0], -1);
                if ($fin !== $f[0]) $nota = trim($nota . ' ' . self::dia($f[0]) . ' no es hábil: termina el ' . self::dia($fin) . '.');
                if ($fin < $ini) return [self::mal($ac, $etq, 'El fin (' . self::dia($fin) . ') quedaría antes del inicio (' . self::dia($ini) . ').')];
            } else $fin = (int)$a->hito ? $ini : $cal->calcularFechaFin($ini, $dur);
        } else {
            $d = (int)($x['dias'] ?? 0);
            if ($d === 0 || abs($d) > 730) return [self::mal($ac, $etq, 'Dime cuántos días moverla o a qué fecha.')];
            $u = $x['unidad'] ?? 'habiles';
            if ($c['ia'] && !self::numeroDicho($d, $c['norm'])) $avisos[] = 'Revisa los días: «' . abs($d) . '» no está en tu mensaje.';
            $ini = $u === 'habiles' ? $cal->sumarHabiles((string)$a->fecha_inicio, $d) : $habil(date('Y-m-d', strtotime($a->fecha_inicio . ' ' . ($d * ($u === 'semanas' ? 7 : 1)) . ' days')), $d);
            $fin = (int)$a->hito ? $ini : $cal->calcularFechaFin($ini, $dur);
            $nota = '';
        }
        $s = self::paso('mover', ['actividad_id' => $id, 'inicio' => $ini, 'fin' => $fin] + (isset($x['fin']) || (int)$a->hito ? [] : ['dur' => $dur]), $ent, "$etq · " . self::dia($ini) . ((int)$a->hito ? '' : ' al ' . ($conSubs ? '…' : self::dia($fin))));
        if ($nota !== '') $s['avisos'][] = $nota;
        if (isset($x['duda'])) $avisos[] = $x['duda'];
        foreach ($avisos as $v) $s = self::avisar($s, $v);
        if ($historico !== '' && $enGrupo && (int)$a->progreso >= 100) return [];   // en grupo, lo terminado no se mueve
        return [self::avisar($s, $historico)];
    }

    /** Una restricción nueva: los datos que exige su tipo salen de la orden; si falta alguno se dice cuál (no se inventa) */
    private static function pasoRestriccion(Proyecto $p, array $x, array $c, Actividad $a, string $etq, callable $fecha): array
    {
        $pid = (int)$p->id;
        $form = '/programa/restricciones/crear?actividad_id=' . (int)$a->id;
        $texto = trim((string)($x['texto'] ?? ''));
        if ($texto === '') return self::mal('crear_restriccion', $etq, 'Falta decir cuál es la restricción.', $form);
        $dicho = rtrim(str_replace(' ', '_', trim(Voz::sinAcentos((string)($x['tipo'] ?? '')))), 's');
        // Un tipo que el usuario no dijo sería inventado por el modelo: queda como «Otro»
        if ($c['ia'] && !self::comunes(Voz::palabras(str_replace('_', ' ', $dicho)), Voz::palabras($c['norm']))) $dicho = '';
        $tipo = null;
        foreach (Restricciones::tipos() as $t) {
            $k = Restricciones::claveDeTipo($t);
            if ($k === ($dicho ?: 'otro') || rtrim($k, 's') === $dicho || ($dicho === 'materiale' && $k === 'material')) { $tipo = $t; break; }
        }
        if (!$tipo) return self::mal('crear_restriccion', $etq, 'No reconozco ese tipo de restricción: elige uno en su formulario.', $form);
        $clave = Restricciones::claveDeTipo($tipo);
        if ($clave === 'clima') return self::mal('crear_restriccion', $etq, 'Las restricciones de clima consultan el pronóstico: regístrala en su formulario.', $form);
        $lim = null;
        $av = '';
        foreach (['limite', 'inicio', 'fin'] as $k) if (!$lim && isset($x[$k]) && $f = $fecha($k)) [$lim, $av] = $f;
        $d = ['tipo_id' => (int)$tipo->id, 'descripcion' => mb_strtoupper(mb_substr($texto, 0, 1)) . mb_substr($texto, 1), 'fecha' => date('Y-m-d'), 'responsable_texto' => self::corto($x['responsable'] ?? '', 150), 'fecha_limite' => $lim ?? ''];
        // La fecha dicha cubre la que pide cada tipo
        foreach (['ingenieria' => 'fecha_aviso', 'mano_obra' => 'fecha_resolucion', 'acceso' => 'fecha_recordatorio', 'contrato' => 'fecha_recordatorio'] as $k => $col) if ($clave === $k && $lim) $d[$col] = $lim;
        if ($clave === 'material') {
            $r = self::resolver($pid, 'material', (string)($x['material'] ?? ($c['ia'] ? $texto : '')) ?: $texto, $c, 'material');
            if (isset($r['id'])) $d['material_id'] = $r['id'];
            elseif (isset($r['opciones'])) return ['estado' => 'elegir', 'marcado' => false, 'mensaje' => '¿Qué material la causa?', 'opciones' => ['clave' => 'material', 'lista' => $r['opciones']]] + self::paso('crear_restriccion', [], ['actividad', (int)$a->id, $etq], "Restricción en $etq");
        }
        $s = self::paso('crear_restriccion', ['actividad_id' => (int)$a->id] + $d, ['restriccion', 0, self::corto($texto, 100)], "Restricción de {$tipo->nombre} en $etq", ['abrir' => $form]);
        return self::avisar($s, $av);
    }

    // =====================================================================================================================
    // 4. Ejecutar un paso (en el ensayo y al confirmar es el mismo código)
    // =====================================================================================================================

    /** @return array{0: bool, 1: string} */
    private static function ejecutar(Proyecto $p, string $accion, array $x): array
    {
        $pid = (int)$p->id;
        $quien = usuario_actual() ?: [];
        $inc = function (string $ac, array $pp) use ($p, $pid): array {
            $v = Inconsistencias::validarAccion($pid, $ac, $pp);
            if ($v === null) return [false, 'No procede con los datos actuales de la actividad (por ejemplo, una fecha en el pasado).'];
            [$ok, $msg] = Inconsistencias::aplicarAccion($p, $ac, $v);
            return [$ok, $msg];
        };
        $mat = function (string $ac, array $pp) use ($p, $pid): array {
            $v = AnalisisMateriales::validarAccion($pid, $ac, $pp);
            if ($v === null) return [false, 'El dato ya no existe o cambió.'];
            [$ok, $msg] = AnalisisMateriales::aplicarAccion($p, $ac, $v);
            return [$ok, $msg];
        };
        switch ($accion) {
            case 'avance':
                return $inc('ajustar_progreso', ['actividad_id' => $x['actividad_id'], 'progreso' => $x['progreso']]);
            case 'mover':
                $a = Actividad::find($x['actividad_id']);
                if (!$a) return [false, 'La actividad ya no existe'];
                if ((int)$a->fecha_fija) return [false, 'La actividad tiene fecha fija: quita el candado primero'];
                if ($a->tieneSubactividades()) {
                    $r = Subactividades::moverInicio($a, $x['inicio']);
                    if (!empty($r['errores'])) return [false, implode(' ', $r['errores'])];
                    $r = [true, 'Se movió con sus subactividades'];
                } else $r = $inc('ajustar_fechas', ['actividad_id' => $x['actividad_id'], 'inicio' => $x['inicio'], 'fin' => $x['fin'], 'confirmar_historico' => 1] + (isset($x['dur']) ? ['dur' => $x['dur']] : []));
                if ($r[0]) DependenciasMateriales::propagar($p);
                return $r;
            case 'duracion':
                $r = $inc('ajustar_duracion', ['actividad_id' => $x['actividad_id'], 'dur' => $x['dur'], 'confirmar_historico' => 1]);
                if ($r[0]) DependenciasMateriales::propagar($p);
                return $r;
            case 'renombrar': return $inc('renombrar_actividad', ['actividad_id' => $x['actividad_id'], 'nombre' => $x['texto']]);
            case 'descripcion': return $inc('editar_descripcion', ['actividad_id' => $x['actividad_id'], 'descripcion' => $x['texto']]);
            case 'dependencia':
                $r = $inc('agregar_dependencia', $x);
                if ($r[0]) Dependencias::propagar($p);
                return $r;
            case 'quitar_dependencia': return $inc('quitar_dependencia', $x);
            case 'crear_restriccion':
                $r = Restricciones::guardar($p, new Restriccion(['actividad_id' => $x['actividad_id'], 'fecha' => date('Y-m-d')]), $x, [], $quien);
                return $r['ok'] ? [true, 'Restricción registrada'] : [false, 'Falta información: ' . implode(' ', $r['errores'])];
            case 'resolver_restriccion':
                $r = Restriccion::find($x['restriccion_id']);
                if (!$r || $r->estado !== 'activa') return [false, 'La restricción ya no está activa'];
                return Restricciones::resolver($r, 'Resuelta desde el asistente', $quien) ? [true, 'Restricción resuelta'] : [false, 'No se pudo resolver la restricción'];
            case 'dia_no_habil':
                if (self::filas("SELECT 1 FROM calendario_festivos WHERE proyecto_id = $pid AND fecha = '" . self::esc($x['fecha']) . "'")) return [false, 'Ese día ya está marcado como no hábil'];
                self::db()->query("INSERT INTO calendario_festivos (proyecto_id, fecha, motivo, tipo) VALUES ($pid, '" . self::esc($x['fecha']) . "', '" . self::esc($x['motivo']) . "', '" . self::esc($x['tipo']) . "')");
                return [true, 'Día marcado como no hábil'];
            case 'comprado':
            case 'entregado':
            case 'editar_material':
                return self::editarMaterial($p, $accion, $x);
            case 'vincular_material': return $inc('vincular_material', ['actividad_id' => $x['actividad_id'], 'material_id' => $x['material_id'], 'rol' => 'instala']);
            case 'quitar_material': return $inc('desvincular_material', $x);
            case 'vincular_submittal': return $mat('vincular_submittal', $x);
            case 'quitar_submittal': return $mat('desvincular_submittal', $x);
            case 'sincronizar_msr': return isset($x['material_id']) ? $mat('sincronizar_msr_material', $x) : $mat('sincronizar_instalacion', []);
            case 'crear_punch':
                [$ok, $msg] = Punch::guardar($pid, $x, null, 'ia');
                return [$ok, $msg];
            case 'crear_rfi':
                $e = Rfi::guardar($pid, $x, (string)($quien['nombre'] ?? ''));
                return $e === null ? [true, 'RFI creado'] : [false, $e];
            case 'nota':
                [$ok, $msg] = Asistente::crearNota($pid, $x);
                return [$ok, $msg];
            case 'estado_punch': return Punch::estado($p, (int)$x['id'], $x['estado']);
            case 'estado_rfi':
                if (!self::filas('SELECT 1 FROM rfis WHERE id = ' . (int)$x['id'] . " AND proyecto_id = $pid")) return [false, 'El RFI ya no existe'];
                return Rfi::cambiarEstado($pid, (int)$x['id'], $x['estado']) ? [true, 'Estado del RFI actualizado'] : [false, 'Estado no válido'];
        }
        return [false, 'Acción no permitida'];
    }

    /** Cambia solo lo pedido y conserva el resto del material; el MSR y las dependencias siguen igual que al editarlo en su ficha */
    private static function editarMaterial(Proyecto $p, string $accion, array $x): array
    {
        $m = Material::find($x['material_id']);
        if (!$m || (int)$m->proyecto_id !== (int)$p->id) return [false, 'El material ya no existe'];
        if ($accion === 'comprado') $m->fijarCompra('comprado');
        elseif ($accion === 'entregado') $m->fijarEntregado(true);
        else {
            $m->{$x['campo']} = $x['campo'] === 'especialidad' ? \Model\Especialidad::resolver((int)$p->id, $x['valor']) : $x['valor'];
            if (in_array($x['campo'], ['marca', 'modelo'], true)) $m->armarNombre();
        }
        $al = $m->validar();
        if ($al) return [false, implode(' ', array_merge(...array_values(array_map(fn($v) => (array)$v, $al))))];
        $m->guardar();
        $m->sincronizarMsr();
        DependenciasMateriales::propagar($p);
        return [true, 'Material actualizado'];
    }

    /** Tablas que puede tocar cada acción (la foto completa solo cuando hace falta) */
    private static function tablas(array $acciones): ?array
    {
        $prog = array_merge(FotoDatos::PROGRAMA, ['actividad_avance']);
        $out = [];
        foreach ($acciones as $a) {
            $out = array_merge($out, match ($a) {
                'avance', 'renombrar', 'descripcion' => ['actividades', 'actividad_avance'],
                'mover', 'duracion' => $prog,
                'dependencia', 'quitar_dependencia' => array_merge($prog, ['actividad_dependencias']),
                'crear_restriccion', 'resolver_restriccion' => ['restricciones', 'restriccion_recordatorios'],
                'dia_no_habil' => ['calendario_festivos'],
                'comprado', 'entregado', 'editar_material' => array_merge($prog, ['materiales']),
                'vincular_material', 'quitar_material' => ['actividad_materiales', 'msr_items'],
                'vincular_submittal', 'quitar_submittal' => ['submittal_materiales'],
                'sincronizar_msr' => ['msr_items'],
                'crear_punch', 'estado_punch' => ['punch_items'],
                'crear_rfi', 'estado_rfi' => ['rfis'],
                'nota' => ['bitacora'],
                default => array_merge($prog, ['materiales']),
            });
        }
        return array_values(array_unique($out));
    }

    /** Fila principal que cambia cada acción: [tabla, llave] o null si se crea */
    private static function objetivo(array $s): ?array
    {
        $x = $s['params'];
        return match ($s['accion']) {
            'avance', 'mover', 'duracion', 'renombrar', 'descripcion' => ['actividades', (string)$x['actividad_id']],
            'resolver_restriccion' => ['restricciones', (string)$x['restriccion_id']],
            'comprado', 'entregado', 'editar_material' => ['materiales', (string)$x['material_id']],
            'estado_punch' => ['punch_items', (string)$x['id']],
            'estado_rfi' => ['rfis', (string)$x['id']],
            default => null,
        };
    }

    // =====================================================================================================================
    // 5. Preparar (ensayo sin guardar)
    // =====================================================================================================================

    /** @param array $elecciones [n.º de intención => [clave => id elegido]] @return array la orden lista para mostrarse */
    public static function preparar(Proyecto $p, string $texto, array $intenciones, bool $ia, string $modelo = '', string $pagina = '', array $elecciones = []): array
    {
        $pid = (int)$p->id;
        $texto = self::corto($texto, 600);
        $norm = Voz::normalizar($texto);
        $intenciones = self::sanear($intenciones);
        if ($ia) $intenciones = array_slice(array_merge(...array_map(fn($x) => self::reparar($x, $norm), $intenciones ?: [[]])), 0, self::MAX_PASOS);
        $c = ['ia' => $ia, 'norm' => $norm, 'fechas' => OrdenesTexto::fechasEn($texto), 'pagina' => self::pagina($pid, $pagina)];
        $pasos = [];
        foreach ($intenciones as $i => $x) {
            foreach (self::pasosDe($p, $x, $c + ['elecciones' => (array)($elecciones[$i] ?? [])]) as $s) $pasos[] = $s + ['intencion' => $i];
        }
        $sobran = max(0, count($pasos) - self::MAX_PASOS);
        $pasos = array_slice($pasos, 0, self::MAX_PASOS);
        $avisos = $sobran ? ["Solo se prepararon los primeros " . self::MAX_PASOS . " pasos; faltan $sobran."] : [];
        if ($ia && $pasos) {
            // Una actividad mencionada que no quedó en ningún paso no se calla
            preg_match_all('/(?<![\d.\/-])\d+(?:\.\d+)+(?![\d.])(?! ?%)/', $norm, $m);
            $usadas = implode(' ', array_map(fn($s) => $s['titulo'] . ' ' . $s['entidad'][2] . ' ' . $s['mensaje'], $pasos)) . ' ' . json_encode($intenciones);
            $faltan = array_filter(array_unique($m[0]), fn($k) => !preg_match('/(?<![\d.])' . preg_quote($k, '/') . '(?![\d.])/', $usadas));
            // Tampoco una cantidad: «…con 20 días», «…al 80»
            preg_match_all('/(?<![\d.\/#-])(\d{1,4}) ?(?:%|dias?\b|semanas?\b|piezas?\b)/', $norm, $q);
            foreach (array_unique($q[1]) as $k => $v) if (!preg_match('/(?<![\d.])' . $v . '(?![\d.])/', $usadas)) $faltan[] = trim($q[0][$k]);
            if ($faltan) $avisos[] = 'No usé esto de tu mensaje: ' . implode(', ', $faltan) . '. Revisa que esté todo.';
        }

        // Ensayo: se aplica de verdad dentro de una transacción que siempre se cancela
        $listos = array_keys(array_filter($pasos, fn($s) => $s['estado'] === 'lista'));
        $total = '';
        if ($listos) {
            $tablas = self::tablas(array_map(fn($i) => $pasos[$i]['accion'], $listos));
            $db = self::db();
            $db->begin_transaction();
            try {
                $ensayo = function () use ($p, $pid, &$pasos, $listos, $tablas, $db, &$total) {
                    $inicial = $antes = FotoDatos::tomar($pid, $tablas);
                    foreach ($listos as $i) {
                        $s = &$pasos[$i];
                        $db->query('SAVEPOINT paso');
                        [$ok, $msg] = self::ejecutar($p, $s['accion'], $s['params']);
                        if (!$ok) {
                            $db->query('ROLLBACK TO SAVEPOINT paso');
                            $s['estado'] = 'bloqueada';
                            $s['marcado'] = false;
                            $s['mensaje'] = $msg;
                            continue;
                        }
                        $despues = FotoDatos::tomar($pid, $tablas);
                        $dif = FotoDatos::diferencia($antes, $despues);
                        if (!$dif) { $s['estado'] = 'sin_cambio'; $s['marcado'] = false; $s['mensaje'] = $s['accion'] === 'mover' ? 'Sus fechas no cambian: ya está ahí o sus dependencias no la dejan moverse.' : 'Ya está así.'; continue; }
                        self::describir($s, $dif, $inicial, $antes, $despues);
                        $antes = $despues;
                    }
                    unset($s);
                    $total = self::impactoTotal(FotoDatos::diferencia($inicial, $antes), $inicial, $antes, $pasos);
                };
                Webhooks::retener(fn() => HistorialCambios::silenciar($ensayo));   // los avisos de un ensayo se tiran
            } finally {
                $db->rollback();
            }
        }
        $id = 0;
        $n = count(array_filter($pasos, fn($s) => $s['estado'] === 'lista'));
        if ($n) {
            $js = self::esc((string)json_encode($pasos, JSON_UNESCAPED_UNICODE));
            self::db()->query("INSERT INTO ia_ordenes (proyecto_id, usuario_id, texto, modelo, pasos_json) VALUES ($pid, " . ((int)(usuario_actual()['id'] ?? 0) ?: 'NULL') . ", '" . self::esc($texto) . "', '" . self::esc(self::corto($modelo, 150)) . "', '$js')");
            $id = (int)self::db()->insert_id;
            if (random_int(1, 40) === 1) self::limpiar();
        }
        return ['id' => $id, 'texto' => $texto, 'estado' => $n ? 'preparada' : 'vacia', 'caduca_min' => self::CADUCA_MIN, 'pasos' => array_map([self::class, 'publico'], $pasos, array_keys($pasos)), 'impacto' => $total, 'avisos' => $avisos, 'intenciones' => $intenciones, 'sin_ia' => !$ia];
    }

    /** Lo que ve el usuario de un paso */
    private static function publico(array $s, int $n): array
    {
        [$tipo, $id] = $s['entidad'];
        $url = ['actividad' => "/programa/actividades/editar?id=$id", 'material' => "/materiales/editar?id=$id", 'punch' => "/punch/ver?id=$id"][$tipo] ?? '';
        return ['n' => $n, 'accion' => $s['accion'], 'intencion' => $s['intencion'] ?? 0, 'estado' => $s['estado'], 'marcado' => $s['marcado'], 'titulo' => $s['titulo'], 'mensaje' => $s['mensaje'], 'avisos' => $s['avisos'], 'cambios' => $s['cambios'], 'impacto' => $s['impacto'],
            'opciones' => $s['opciones'], 'abrir' => ($s['abrir'] ?? '') ?: ($id ? $url : '')];
    }

    private static function dia(?string $f): string
    {
        if (!$f) return '—';
        $t = strtotime($f);
        return ['', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'][(int)date('N', $t)] . ' ' . date('d/m/Y', $t);
    }

    private static function valor(string $col, ?string $v): string
    {
        if ($v === null || $v === '') return '—';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return self::dia($v);
        if ($col === 'progreso') return "$v %";
        if ($col === 'duracion_dias' || $col === 'retraso') return "$v d";
        if ($col === 'cantidad' || $col === 'costo_unitario') return rtrim(rtrim(number_format((float)$v, 2), '0'), '.');
        return self::VALORES[$v] ?? self::corto($v, 160);
    }

    /**
     * Qué cambiaría una solución de Inconsistencias o Análisis de materiales, ensayada con los datos de ahora y cancelada.
     * @param string $clase Inconsistencias::class | AnalisisMateriales::class
     * @return array{ok: bool, mensaje: string, cambios: list<array>, impacto: string}
     */
    public static function ensayarSolucion(Proyecto $p, string $clase, string $accion, array $params): array
    {
        $pid = (int)$p->id;
        $x = $clase::validarAccion($pid, $accion, $params);
        if ($x === null) return ['ok' => false, 'mensaje' => 'Ya no se puede aplicar: los datos cambiaron desde el análisis.', 'cambios' => [], 'impacto' => ''];
        if ($accion === 'nota') return ['ok' => true, 'mensaje' => 'Solo informa: no cambia datos.', 'cambios' => [], 'impacto' => ''];
        return self::ensayarVarias($p, [['clase' => $clase, 'accion' => $accion, 'params' => $x]]);
    }

    /**
     * Impacto CONJUNTO de varias soluciones ya validadas, aplicadas en ese orden dentro de una transacción que siempre se cancela.
     * Si una no se puede, no se calcula el resto: al resolver tampoco se aplicaría ninguna.
     * @param list<array{clase: string, accion: string, params: array}> $acciones
     * @return array{ok: bool, mensaje: string, cambios: list<array>, impacto: string, falla?: int}
     */
    public static function ensayarVarias(Proyecto $p, array $acciones): array
    {
        $pid = (int)$p->id;
        $db = self::db();
        $r = ['ok' => false, 'mensaje' => 'No se pudo calcular el impacto.', 'cambios' => [], 'impacto' => ''];
        $db->begin_transaction();
        try {
            // Con funciones normales y no flecha: las flecha copian $r y el resultado se perdería
            $ensayo = function () use ($p, $pid, $acciones, &$r) {
                $antes = FotoDatos::tomar($pid);
                foreach (array_values($acciones) as $i => $s) {
                    [$ok, $msg] = $s['clase']::aplicarAccion($p, $s['accion'], $s['params']);
                    if (!$ok) { $r['mensaje'] = $msg; $r['falla'] = $i; return; }
                }
                $despues = FotoDatos::tomar($pid);
                $dif = FotoDatos::diferencia($antes, $despues);
                $r = ['ok' => true, 'mensaje' => $dif ? '' : 'No cambia nada: ya está así.', 'cambios' => [], 'impacto' => ''];
                // La fila propia es la que nombra la solución; el resto es arrastre
                $propias = $pedidas = [];
                $sinFila = false;
                foreach ($acciones as $s) {
                    $propia = '';
                    foreach (['actividad_id' => 'actividades', 'material_id' => 'materiales', 'restriccion_id' => 'restricciones', 'partida_id' => 'partidas'] as $k => $t) if (!empty($s['params'][$k])) { $propia = $t . '#' . (int)$s['params'][$k]; break; }
                    if ($propia !== '') $propias[$propia] = true; else $sinFila = true;
                    if (!empty($s['params']['actividad_id'])) $pedidas[(string)(int)$s['params']['actividad_id']] = true;
                }
                foreach ($dif as $d) {
                    if (!isset($propias[$d['t'] . '#' . $d['k']]) && (!$sinFila || in_array($d['t'], ['actividades', 'partidas', 'actividad_avance'], true))) continue;
                    foreach ($d['despues'] ?? [] as $col => $v) {
                        if (!isset(self::ETIQUETAS[$col]) || ($d['antes'] === null && ($v === null || $v === '' || $v === '0'))) continue;
                        $r['cambios'][] = ['campo' => self::ETIQUETAS[$col], 'antes' => $d['antes'] === null ? '' : self::valor($col, $d['antes'][$col]), 'despues' => self::valor($col, $v)];
                    }
                }
                $r['cambios'] = array_slice($r['cambios'], 0, 12);
                $r['impacto'] = self::impacto(array_filter($dif, fn($d) => $d['t'] !== 'actividades' || !isset($pedidas[$d['k']])), $antes, $despues, '');
            };
            Webhooks::retener(fn() => HistorialCambios::silenciar($ensayo));
        } catch (\Throwable $e) {
            error_log('OrdenesIA::ensayarVarias: ' . $e->getMessage());
        } finally {
            $db->rollback();
        }
        return $r;
    }

    /** Antes → después del dato pedido, lo que se mueve con él y los valores con los que se comprobará al confirmar */
    private static function describir(array &$s, array $dif, array $inicial, array $antes, array $despues): void
    {
        $obj = self::objetivo($s);
        foreach ($dif as $d) {
            $esObj = $obj && $d['t'] === $obj[0] && $d['k'] === $obj[1];
            if (!$esObj && !($obj === null && $d['antes'] === null && in_array($d['t'], ['punch_items', 'rfis', 'bitacora', 'restricciones', 'calendario_festivos', 'actividad_dependencias'], true))) continue;
            foreach ($d['despues'] ?? [] as $col => $v) {
                if (!isset(self::ETIQUETAS[$col]) || ($d['antes'] === null && ($v === null || $v === '' || $v === '0'))) continue;
                if ($s['accion'] === 'avance' && $col === 'nombre') continue;
                $s['cambios'][] = ['campo' => self::ETIQUETAS[$col], 'antes' => $d['antes'] === null ? '' : self::valor($col, $d['antes'][$col]), 'despues' => self::valor($col, $v)];
            }
            if ($esObj) $s['base'] = ['t' => $d['t'], 'k' => $d['k'], 'v' => array_intersect_key($inicial[$d['t']][$d['k']] ?? [], $d['antes'] ?? [])];
        }
        if ($s['accion'] === 'mover') {
            $q = $despues['actividades'][(string)$s['params']['actividad_id']]['fecha_inicio'];
            if ($q !== $s['params']['inicio']) $s['avisos'][] = 'Por sus dependencias queda en el ' . self::dia($q) . ', no en el ' . self::dia($s['params']['inicio']) . '.';
        }
        $s['impacto'] = self::impacto($dif, $antes, $despues, $obj ? $obj[1] : '');
    }

    private static function impacto(array $dif, array $antes, array $despues, string $propia): string
    {
        $mov = [];
        foreach ($dif as $d) if ($d['t'] === 'actividades' && $d['k'] !== $propia && (isset($d['despues']['fecha_inicio']) || isset($d['despues']['fecha_fin']))) $mov[] = $despues['actividades'][$d['k']]['codigo'];
        $out = [];
        if ($mov) $out[] = (count($mov) === 1 ? 'Se mueve también la ' : 'Se mueven también ') . implode(', ', array_slice($mov, 0, 6)) . (count($mov) > 6 ? ' y ' . (count($mov) - 6) . ' más' : '');
        if (isset($antes['actividades'])) {
            $fa = max(array_filter(array_column($antes['actividades'], 'fecha_fin')) ?: ['']);
            $fd = max(array_filter(array_column($despues['actividades'], 'fecha_fin')) ?: ['']);
            if ($fa !== $fd && $fa && $fd) {
                $n = (int)round((strtotime($fd) - strtotime($fa)) / 86400);
                $out[] = 'el fin de obra pasa del ' . self::dia($fa) . ' al ' . self::dia($fd) . ' (' . ($n > 0 ? "+$n" : $n) . ' días)';
            }
        }
        return ucfirst(implode('; ', $out));
    }

    /** Impacto de la orden completa (solo si son varios pasos: con uno ya lo dice el paso) */
    private static function impactoTotal(array $dif, array $antes, array $despues, array $pasos): string
    {
        if (count(array_filter($pasos, fn($s) => $s['estado'] === 'lista')) < 2) return '';
        $pedidas = array_map(fn($s) => (string)($s['params']['actividad_id'] ?? ''), $pasos);
        return self::impacto(array_filter($dif, fn($d) => $d['t'] !== 'actividades' || !in_array($d['k'], $pedidas, true)), $antes, $despues, '');
    }

    // =====================================================================================================================
    // 6. Confirmar y deshacer
    // =====================================================================================================================

    private static function orden(int $pid, int $id, string $extra = ''): ?array
    {
        return self::filas("SELECT *, creado < NOW() - INTERVAL " . self::CADUCA_MIN . " MINUTE AS vencida FROM ia_ordenes WHERE id = $id AND proyecto_id = $pid $extra")[0] ?? null;
    }

    /** @param list<int> $marcados índices de los pasos que el usuario dejó marcados */
    public static function confirmar(Proyecto $p, int $id, array $marcados): array
    {
        $pid = (int)$p->id;
        $db = self::db();
        $res = [];
        $avisos = [];
        $db->begin_transaction();
        try {
            // El candado va primero: un segundo clic espera aquí y encuentra la orden ya aplicada
            $o = self::orden($pid, $id, 'FOR UPDATE');
            $error = !$o ? 'La orden no existe.' : ($o['estado'] === 'aplicada' ? 'Esa orden ya se aplicó.' : ($o['estado'] !== 'preparada' ? 'Esa orden ya no se puede aplicar.' : ((int)$o['vencida'] ? 'La orden caducó (pasaron más de ' . self::CADUCA_MIN . ' minutos): vuelve a pedirla para calcularla con los datos de ahora.' : '')));
            if ($error !== '') { $db->rollback(); return ['success' => false, 'error' => $error]; }
            $pasos = json_decode((string)$o['pasos_json'], true) ?: [];
            $marcados = array_values(array_unique(array_filter(array_map('intval', $marcados), fn($i) => ($pasos[$i]['estado'] ?? '') === 'lista')));
            sort($marcados);
            if (!$marcados) { $db->rollback(); return ['success' => false, 'error' => 'Marca al menos un paso.']; }
            $tablas = self::tablas(array_map(fn($i) => $pasos[$i]['accion'], $marcados));
            $aplicar = function () use ($p, $pid, $db, $marcados, $pasos, $tablas, &$res, $o, $id) {
                $antes = FotoDatos::tomar($pid, $tablas);
                // Se compara contra lo que se vio al preparar, antes de aplicar nada
                $cambio = [];
                foreach ($marcados as $i) {
                    $b = $pasos[$i]['base'] ?? null;
                    if (!$b) continue;
                    $f = $antes[$b['t']][$b['k']] ?? null;
                    if (!$f || array_intersect_key($f, $b['v']) != $b['v']) $cambio[$i] = $f ? 'Alguien cambió este dato mientras revisabas: no se tocó.' : 'Ese registro ya no existe.';
                }
                foreach ($marcados as $i) {
                    $s = $pasos[$i];
                    if (isset($cambio[$i])) { $res[$i] = [false, $cambio[$i]]; continue; }
                    $db->query('SAVEPOINT paso');
                    [$ok, $msg] = self::ejecutar($p, $s['accion'], $s['params']);
                    if (!$ok) $db->query('ROLLBACK TO SAVEPOINT paso');
                    $res[$i] = [$ok, $msg];
                }
                $dif = FotoDatos::diferencia($antes, FotoDatos::tomar($pid, $tablas));
                foreach ($res as $i => [$ok]) {
                    $s = $pasos[$i];
                    if (!$ok || $s['accion'] === 'estado_punch') continue;   // Punch::estado ya lo anota
                    $va = $vd = [];
                    foreach ($s['cambios'] as $c) { $va[$c['campo']] = $c['antes']; $vd[$c['campo']] = $c['despues']; }
                    Auditoria::registrar($pid, 'ordenes', 'aplicado', $s['accion'], $s['titulo'], $va, $vd, $id, (string)$o['modelo'], [$s['entidad'][0], $s['entidad'][1] ?: null, $s['entidad'][2]]);
                }
                return $dif;
            };
            [$dif, $avisos] = Webhooks::retener(fn() => HistorialCambios::silenciar($aplicar));
            foreach ($res as $i => [$ok, $msg]) $pasos[$i]['resultado'] = ['ok' => $ok, 'mensaje' => $msg];
            $n = count(array_filter($res, fn($r) => $r[0]));
            if (!$n) {
                $db->rollback();
                return ['success' => false, 'error' => 'No se aplicó ningún paso.', 'pasos' => self::resultados($res)];
            }
            $quien = self::esc(mb_substr(usuario_actual()['nombre'] ?? '', 0, 150));
            $db->query("UPDATE ia_ordenes SET estado = 'aplicada', aplicados = $n, aplicada_en = NOW(), aplicada_por = '$quien', pasos_json = '" . self::esc((string)json_encode($pasos, JSON_UNESCAPED_UNICODE)) . "', cambios_json = '" . self::esc((string)json_encode($dif, JSON_UNESCAPED_UNICODE)) . "' WHERE id = $id");
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            error_log('OrdenesIA::confirmar: ' . $e->getMessage());
            return ['success' => false, 'error' => 'No se pudo aplicar; no se cambió nada.'];
        }
        Webhooks::soltar($avisos);
        $mal = count($res) - $n;
        return ['success' => true, 'mensaje' => ($n === 1 ? 'Listo: 1 cambio aplicado' : "Listo: $n cambios aplicados") . ($mal ? ($mal === 1 ? ' y 1 que no se pudo' : " y $mal que no se pudieron") : '') . '.', 'aplicados' => $n, 'pasos' => self::resultados($res)];
    }

    private static function resultados(array $res): array
    {
        $out = [];
        foreach ($res as $i => [$ok, $msg]) $out[] = ['n' => $i, 'ok' => $ok, 'mensaje' => $msg];
        return $out;
    }

    /**
     * Anota como orden ya aplicada un caso resuelto en «Decisiones»: así se deshace igual (incluido lo que se movió como consecuencia)
     * y «deshaz lo último» del asistente también lo alcanza. Va dentro de la transacción de quien llama.
     * @param list<array> $pasos {titulo, mensaje, hallazgo: [herramienta, id]}; $retiradas = alternativas que dejaron de aplicar
     */
    public static function anotarDecision(int $pid, string $texto, array $pasos, array $dif, array $retiradas): int
    {
        $pasos = array_map(fn($s) => ['titulo' => $s['titulo'], 'hallazgo' => $s['hallazgo'], 'resultado' => ['ok' => true, 'mensaje' => $s['mensaje']]], $pasos);
        $j = fn($v) => self::esc((string)json_encode($v, JSON_UNESCAPED_UNICODE));
        self::db()->query("INSERT INTO ia_ordenes (proyecto_id, usuario_id, texto, estado, pasos_json, cambios_json, aplicados, aplicada_por, aplicada_en) VALUES ($pid, " . ((int)(usuario_actual()['id'] ?? 0) ?: 'NULL') . ", '" . self::esc(self::corto($texto, 600)) . "', 'aplicada', '"
            . $j(array_merge($pasos, $retiradas ? [['titulo' => '', 'retiradas' => $retiradas]] : [])) . "', '" . $j($dif) . "', " . count($pasos) . ", '" . self::esc(mb_substr(usuario_actual()['nombre'] ?? '', 0, 150)) . "', NOW())");
        return (int)self::db()->insert_id;
    }

    /** Regresa los datos a como estaban, incluido lo que se movió como consecuencia. Lo que alguien cambió después se respeta */
    public static function deshacer(Proyecto $p, int $id): array
    {
        $pid = (int)$p->id;
        $db = self::db();
        $db->begin_transaction();
        try {
            if (!$id) $id = (int)(self::filas("SELECT id FROM ia_ordenes WHERE proyecto_id = $pid AND estado = 'aplicada' AND usuario_id = " . (int)(usuario_actual()['id'] ?? 0) . ' ORDER BY aplicada_en DESC, id DESC LIMIT 1')[0]['id'] ?? 0);
            $o = $id ? self::orden($pid, $id, 'FOR UPDATE') : null;
            if (!$o || $o['estado'] !== 'aplicada') { $db->rollback(); return ['success' => false, 'error' => $o && $o['estado'] === 'deshecha' ? 'Esa orden ya se deshizo.' : 'No hay ninguna orden aplicada que deshacer.']; }
            $dif = json_decode((string)$o['cambios_json'], true) ?: [];
            $pasos = json_decode((string)$o['pasos_json'], true) ?: [];
            $decision = array_filter(array_column($pasos, 'hallazgo'));
            [$r] = Webhooks::retener(fn() => HistorialCambios::silenciar(function () use ($p, $pid, $dif) {
                $r = FotoDatos::restaurar($dif);
                if (!$r['restauradas']) return $r;
                self::despuesDeRestaurar($p, $pid, $dif);
                return $r;
            }));
            if ($decision && (!$dif || $r['restauradas'])) Decisiones::reabrirTras($pid, $decision, array_merge(...array_values(array_column($pasos, 'retiradas') ?: [[]])));
            elseif (!$r['restauradas']) { $db->rollback(); return ['success' => false, 'error' => 'No se deshizo nada: ' . ($r['omitidas'] ? 'alguien cambió después ' . implode(', ', array_slice($r['omitidas'], 0, 5)) . '.' : 'no hay cambios guardados.')]; }
            $db->query("UPDATE ia_ordenes SET estado = 'deshecha', deshecha_en = NOW() WHERE id = $id");
            Auditoria::registrar($pid, 'ordenes', 'revertido', 'orden', 'Orden deshecha: ' . self::corto($o['texto'], 300) . ($r['omitidas'] ? ' (se respetó: ' . implode(', ', $r['omitidas']) . ')' : ''), null, null, $id, (string)$o['modelo'], ['', null, '']);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            error_log('OrdenesIA::deshacer: ' . $e->getMessage());
            return ['success' => false, 'error' => 'No se pudo deshacer; no se cambió nada.'];
        }
        return ['success' => true, 'id' => $id, 'mensaje' => 'Se deshizo la orden: todo volvió a como estaba.' . ($r['omitidas'] ? ' No toqué lo que cambió después: ' . implode(', ', array_slice($r['omitidas'], 0, 8)) . '.' : ''), 'omitidas' => $r['omitidas']];
    }

    /** Lo que se deriva de los datos restaurados: rombos del Vplan, historial de la restricción y tablas de SheetFlow */
    private static function despuesDeRestaurar(Proyecto $p, int $pid, array $dif): void
    {
        $conSubs = [];
        foreach ($dif as $d) {
            $f = ($d['despues'] ?? []) + ($d['antes'] ?? []);
            if ($d['t'] === 'restricciones') {
                $r = self::filas('SELECT actividad_id, subactividad_id FROM restricciones WHERE id = ' . (int)$d['k'])[0] ?? null;
                if ($r) Restricciones::evento((int)$d['k'], $pid, 'reabierta', 'Se deshizo la orden del asistente', usuario_actual() ?: []);
                $a = (int)($r['actividad_id'] ?? $f['actividad_id'] ?? 0);
                $s = $r['subactividad_id'] ?? $f['subactividad_id'] ?? null;
                try { if ($a) VplanRestricciones::sincronizarPorNodo($pid, $a, $s ? (int)$s : null, (int)$d['k']); } catch (\Throwable $e) { error_log('OrdenesIA · Vplan: ' . $e->getMessage()); }
            } elseif ($d['t'] === 'subactividades') {
                $a = (int)(self::filas('SELECT actividad_id FROM subactividades WHERE id = ' . (int)$d['k'])[0]['actividad_id'] ?? 0);
                if ($a) $conSubs[$a] = true;
            }
        }
        foreach (array_keys($conSubs) as $a) {
            try { if ($act = Actividad::find($a)) \Model\SubactividadHoja::reflejar($act); } catch (\Throwable $e) { error_log('OrdenesIA · SheetFlow: ' . $e->getMessage()); }
        }
    }

    /** Órdenes recientes aplicadas o deshechas */
    public static function recientes(int $pid, int $n = 15): array
    {
        $out = [];
        foreach (self::filas("SELECT id, texto, estado, aplicados, aplicada_en, aplicada_por, deshecha_en, pasos_json FROM ia_ordenes WHERE proyecto_id = $pid AND estado <> 'preparada' ORDER BY aplicada_en DESC, id DESC LIMIT " . max(1, min(50, $n))) as $f) {
            $hechos = array_filter(json_decode((string)$f['pasos_json'], true) ?: [], fn($s) => !empty($s['resultado']['ok']));
            unset($f['pasos_json']);
            $f['id'] = (int)$f['id'];
            $f['aplicados'] = (int)$f['aplicados'];
            $out[] = $f + ['pasos' => array_values(array_map(fn($s) => $s['titulo'], $hechos))];
        }
        return $out;
    }

    private static function limpiar(): void
    {
        self::db()->query("DELETE FROM ia_ordenes WHERE (estado = 'preparada' AND creado < NOW() - INTERVAL 1 DAY) OR creado < NOW() - INTERVAL 180 DAY");
    }
}
