<?php

namespace Classes;

/**
 * Entiende sin IA las órdenes directas escritas en español («recorre la 3.2 cinco días y ponla al 80 %») y las fechas dichas
 * («el viernes», «15 de enero»). Solo acepta lo que entiende COMPLETO: si una parte de la frase no encaja devuelve null y la
 * interpreta el modelo; nunca ignora en silencio algo que el usuario pidió. No toca la base: quién es cada cosa lo decide OrdenesIA.
 */
class OrdenesTexto
{
    private const COD = '\d+(?:\.\d+)+';
    private const MESES = ['ene' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'ago' => 8, 'sep' => 9, 'set' => 9, 'oct' => 10, 'nov' => 11, 'dic' => 12];
    private const DIAS = ['lunes' => 1, 'martes' => 2, 'miercoles' => 3, 'jueves' => 4, 'viernes' => 5, 'sabado' => 6, 'domingo' => 7];
    private const MES = '(?:ene(?:ro)?|feb(?:rero)?|mar(?:zo)?|abr(?:il)?|may(?:o)?|jun(?:io)?|jul(?:io)?|ago(?:sto)?|sept?(?:iembre)?|set(?:iembre)?|oct(?:ubre)?|nov(?:iembre)?|dic(?:iembre)?)';
    /** Fecha dicha, sobre texto normalizado (sin acentos, números en cifras) */
    private const FECHA = '(?:(?:el |la |del |al )?(?:dia )?(?:hoy|pasado manana|manana|ayer|antier|fin de mes|(?:proximo |este |siguiente )?(?:lunes|martes|miercoles|jueves|viernes|sabado|domingo)(?: (?:proximo|siguiente|pasado|que viene))?|\d{4}-\d{1,2}-\d{1,2}|\d{1,2}[\/-]\d{1,2}(?:[\/-]\d{2,4})?|(?:\d{1,2}|primero)(?: de)? {MES}(?: (?:de |del )?\d{4})?))';
    /** Verbos con los que empieza una orden (sin acentos). Se usan para partir la frase y para saber si es una orden */
    private const VERBOS = 'pon|poner|pongas|deja|dejar|dejes|marca|marcar|marques|sube|subir|subas|baja|bajar|bajes|actualiza|actualizar|actualices|cambia|cambiar|cambies|fija|fijar|registra|registrar|registres|reporta|reportar|ajusta|ajustar|ajustes|captura|capturar'
        . '|recorre|recorrer|recorras|mueve|mover|muevas|atrasa|atrasar|atrases|retrasa|retrasar|pospon|posponer|pospongas|adelanta|adelantar|adelantes|desplaza|desplazar|reprograma|reprogramar|reprogrames|pasa|pasar|pases'
        . '|resuelve|resolver|resuelvas|libera|liberar|liberes|levanta|cierra|cerrar|cierres|reabre|reabrir|abre|termina|terminar|completa|completar|quita|quitar|quites|borra|borrar|borres|elimina|eliminar|elimines|desvincula|desvincular|desliga'
        . '|crea|crear|crees|agrega|agregar|agregues|anade|anadir|anota|anotar|anotes|apunta|vincula|vincular|vincules|liga|ligar|relaciona|relacionar|asocia|asociar|conecta|conectar|haz|hacer|hagas|genera|generar|generes|prepara|preparar|redacta|redactar|escribe'
        . '|renombra|renombrar|corrige|corregir|sincroniza|sincronizar|aprueba|aprobar|apruebes|rechaza|rechazar|rechaces|acepta|aceptar|modifica|modificar|edita|editar|compra|echa|asigna|asignar|asignes|avanza|avanzar|suma|sumar|alarga|alargar|acorta|acortar|coloca|colocar|deshaz|deshacer|revierte|revertir|desbloquea|desbloquear|da';
    private const ENCL = '(?:me|se)?(?:le|la|lo|les|las|los)?';
    private const PONER = '(?:pon|poner|pongas|deja|dejar|dejes|marca|marcar|marques|sube|subir|subas|baja|bajar|bajes|actualiza|actualizar|actualices|cambia|cambiar|cambies|fija|fijar|registra|registrar|registres|reporta|reportar|ajusta|ajustar|ajustes|captura|capturar)';
    private const MOVER = '(?:recorre|recorrer|recorras|mueve|mover|muevas|atrasa|atrasar|atrases|retrasa|retrasar|pospon|posponer|pospongas|adelanta|adelantar|adelantes|desplaza|desplazar|reprograma|reprogramar|reprogrames|pasa|pasar|pases|cambia|cambiar|cambies)';

    // ---------- fechas ----------

    private static function reFecha(): string
    {
        return str_replace('{MES}', self::MES, self::FECHA);
    }

    /** Fecha dicha en español → Y-m-d (null si no se entiende). Sin año se toma la más cercana a hoy */
    public static function fecha(string $texto, ?string $hoy = null): ?string
    {
        $hoy = $hoy ?: date('Y-m-d');
        $t = Voz::normalizar($texto);
        $t = trim((string)preg_replace('/^(?:para |desde |hasta |a partir de(?:l)? )?(?:el |la |al |del )?(?:dia )?/', '', $t), " .,;");
        $d = new \DateTimeImmutable($hoy);
        $rel = ['hoy' => 0, 'manana' => 1, 'pasado manana' => 2, 'ayer' => -1, 'antier' => -2];
        if (isset($rel[$t])) return $d->modify(($rel[$t] >= 0 ? '+' : '') . $rel[$t] . ' days')->format('Y-m-d');
        if ($t === 'fin de mes') return $d->format('Y-m-t');
        if (preg_match('/^(?:proximo |este |siguiente )?(' . implode('|', array_keys(self::DIAS)) . ')( proximo| siguiente| pasado| que viene)?$/', $t, $m)) {
            $dif = self::DIAS[$m[1]] - (int)$d->format('N');
            if (($m[2] ?? '') === ' pasado') return $d->modify(($dif >= 0 ? $dif - 7 : $dif) . ' days')->format('Y-m-d');
            return $d->modify('+' . ($dif <= 0 ? $dif + 7 : $dif) . ' days')->format('Y-m-d');
        }
        $a = $mes = $dia = null;
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $t, $m)) [$a, $mes, $dia] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        elseif (preg_match('/^(\d{1,2})[\/-](\d{1,2})(?:[\/-](\d{2}|\d{4}))?$/', $t, $m)) [$dia, $mes, $a] = [(int)$m[1], (int)$m[2], isset($m[3]) ? (int)$m[3] : null];
        elseif (preg_match('/^(\d{1,2}|primero)(?: de)? (' . self::MES . ')(?: (?:de |del )?(\d{4}))?$/', $t, $m)) [$dia, $mes, $a] = [$m[1] === 'primero' ? 1 : (int)$m[1], self::MESES[substr($m[2], 0, 3)], isset($m[3]) ? (int)$m[3] : null];
        else return null;
        if ($a !== null && $a < 100) $a += 2000;
        if ($a === null) {
            // El año que deja la fecha más cerca de hoy: en diciembre, «15 de enero» es el enero que viene
            $mejor = null;
            foreach ([-1, 0, 1] as $x) {
                $c = (int)$d->format('Y') + $x;
                if (!checkdate($mes, $dia, $c)) continue;
                $n = abs((new \DateTimeImmutable("$c-$mes-$dia"))->getTimestamp() - $d->getTimestamp());
                if ($mejor === null || $n < $mejor) [$mejor, $a] = [$n, $c];
            }
        }
        return $a !== null && $a >= 2000 && $a < 2100 && checkdate($mes, $dia, $a) ? sprintf('%04d-%02d-%02d', $a, $mes, $dia) : null;
    }

    /** @return list<string> todas las fechas que se mencionan en un texto */
    public static function fechasEn(string $texto, ?string $hoy = null): array
    {
        if (!preg_match_all('/(?<![\w.])' . self::reFecha() . '(?![\w])/', Voz::normalizar($texto), $m)) return [];
        return array_values(array_unique(array_filter(array_map(fn($x) => self::fecha($x, $hoy), $m[0]))));
    }

    // ---------- órdenes ----------

    private static function sinComillas(string $t): string
    {
        return (string)preg_replace('/^[\s«"“]+|[\s»"”]+$/u', '', $t);
    }

    /** Quita saludos y cortesías: «por favor, ¿puedes…?» */
    private static function limpiar(string $t): string
    {
        $t = (string)preg_replace('/^[\s.¿¡]+|[\s.?!]+$/u', '', (string)preg_replace('/\s+/u', ' ', $t));
        for ($i = 0; $i < 3; $i++) {
            $t = (string)preg_replace('/^(?:por favor|porfa(?:vor)?|oye|hola|asistente|ok|bueno|ahora|me ayudas a|ay[uú]dame a|(?:me )?(?:puedes|podr[ií]as|podr[ií]a)|(?:quiero|necesito|quisiera) que|quiero|necesito)[, ]+/iu', '', $t);
        }
        return trim((string)preg_replace('/[, ]+(?:por favor|porfa(?:vor)?|gracias)$/iu', '', $t), ' ,.');
    }

    /**
     * ¿Pide un cambio o es una pregunta? Basta con que no parezca consulta: la gente cuenta los
     * cambios de mil formas («ya nos entregaron la fibra», «la 8.3 va a durar 20 días») y el modelo puede responder «es una pregunta».
     */
    public static function pareceOrden(string $texto): bool
    {
        $n = Voz::normalizar(self::limpiar($texto));
        if (str_ends_with(rtrim($texto), '?') && !preg_match('/^\s*¿?\s*(?:me |nos )?(?:puedes|podr[ií]as?|puede)\b/iu', $texto)) return false;
        if (preg_match('/[,;:.] (?:y |entonces |por favor )?(?:' . self::VERBOS . ')' . self::ENCL . '\b/', $n) && !preg_match('/^(?:que |como |cuando |cuant|por ?que|dime|explica)/', $n)) return true;   // «hay una fuga en la 6.4, levanta el punch»
        if (preg_match('/^(?:y |entonces |oye )?(?:que (?!la |el |las |los |no |se |sea )|cuales?\b|cuant[oa]s?\b|como (?:va|vamos|esta|ando|sigue)|cuando\b|donde\b|quien(?:es)?\b|por ?que\b|hay\b(?! que)|existe|dime|dame|muestra|mostrar|muestrame|ensena|lista(?:me)? |listar|enlista|explica|resume|resumen|cuentame|busca|buscar|consulta|ver\b|necesito (?:saber|ver)|hola\b|gracias)/', $n)) return false;
        if (preg_match('/^(?:' . self::VERBOS . ')' . self::ENCL . '\b/', $n)) return true;
        // Encabezados sin verbo («actividades atrasadas», «avance de la obra»): consultas
        if (preg_match('/^(?:el |la |los |las |un |una )?(?:actividad(?:es)?|materiales|partidas|restricciones|avances?|estado|estatus|pendientes|punch|rfis?|submittals|informacion|datos|detalle|analisis|costos?|presupuesto|riesgos|bloqueos|salud|clima|equipo|personal)\b(?!.*\d)(?!.*\b(?:ya|es de|son|quedo|quedaron|esta|estan|llego|llegaron|se)\b)/', $n)) return false;
        // Cualquier otra afirmación puede contar un cambio («llegaron las cámaras», «la 10.2 va después de la 10.1»): decide el modelo
        return count(explode(' ', trim($n))) >= 3 || (bool)preg_match('/\b(?:compr|entreg|recib|termin|cerr|resuel)\w*(?:ad|id|t)[oa]s?$/', $n);
    }

    /** Parte la frase en órdenes: el separador solo cuenta si lo que sigue empieza con un verbo de acción */
    private static function partes(string $t): array
    {
        $out = [];
        $resto = $t;
        $des = 0;
        while (preg_match('/\s*(?:[;.]\s+|,\s*(?:y\s+|e\s+)?|\s+(?:y|e)\s+)(?:(?:luego|despu[eé]s|adem[aá]s|tambi[eé]n)\s+)?/iu', $resto, $m, PREG_OFFSET_CAPTURE, $des)) {
            $fin = $m[0][1] + strlen($m[0][0]);
            $sigue = substr($resto, $fin);
            // También «… y la 3.5 al 60»: otra actividad con su propio valor
            if (preg_match('/^(?:(?:' . self::VERBOS . ')' . self::ENCL . '\b|(?:la )?' . self::COD . ' (?:al|a|en) \d{1,3}(?: ?%|(?= *(?:$|[,;.]| y )))(?! ?(?:de|\/|dias)))/', Voz::sinAcentos($sigue))) {
                $out[] = substr($resto, 0, $m[0][1]);
                $resto = $sigue;
                $des = 0;
            } else $des = $fin;
        }
        $out[] = $resto;
        return array_values(array_filter(array_map('trim', $out), fn($x) => $x !== ''));
    }

    /**
     * @return array{tipo: string, ...}|null tipo = orden (intenciones) | informe (herramienta, params) | fuera (mensaje, abrir) | deshacer;
     *         null = no se entendió completa
     */
    public static function interpretar(string $texto, ?string $hoy = null): ?array
    {
        $t = self::limpiar($texto);
        if ($t === '') return null;
        $n = Voz::normalizar($t);
        if (preg_match('/^(?:deshaz|deshacer|revierte|revertir)(?:lo|la)?(?: (?:lo ultimo|el ultimo cambio|la ultima orden|ese cambio|eso|lo anterior))?$/', $n)) return ['tipo' => 'deshacer'];
        if ($i = self::informe($t, $n, $hoy)) return $i;
        // Texto libre después de «:» — no se parte aunque lleve verbos dentro
        $partes = preg_match('/^\S+\s+(?:un[ao]?\s+|el\s+|la\s+)?(?:nueva?\s+)?(?:punch|pendiente|rfi|nota|entrada|restricci[oó]n)\b[^:]{0,60}:/iu', $t) ? [$t] : self::partes($t);
        $out = [];
        $ultimo = null;
        foreach ($partes as $x) {
            $r = self::parte($x, $ultimo, count($partes) > 1);
            if ($r === null) return null;
            if (isset($r['tipo'])) return count($partes) === 1 ? $r : null;
            foreach ($r as $y) $out[] = $y;
        }
        return $out ? ['tipo' => 'orden', 'intenciones' => $out] : null;
    }

    private static function informe(string $t, string $n, ?string $hoy): ?array
    {
        $mapa = ['reporte (?:diario|del dia)' => 'reporte_diario', 'resumen (?:ejecutivo )?semanal' => 'resumen_semanal', 'resumen (?:ejecutivo )?(?:diario|del dia)' => 'resumen_diario', 'lookahead' => 'lookahead',
            '(?:analisis de )?(?:las )?causas de (?:los )?(?:retrasos?|atrasos?)' => 'causas_retraso', 'prediccion de (?:los )?(?:atrasos|retrasos)' => 'prediccion_atrasos', 'charla de seguridad' => 'seguridad_charla'];
        foreach ($mapa as $re => $id) {
            if (!preg_match('/^(?:haz|hacer|hagas|genera|generar|generes|prepara|preparar|redacta|redactar|crea|crear|escribe|arma)(?:me)? (?:el |la |un |1 )?' . $re . '(?: (?:de |para |del? )?(' . self::reFecha() . '))?$/', $n, $m)) continue;
            $p = [];
            if (!empty($m[1])) {
                $f = self::fecha($m[1], $hoy);
                if (!$f || !in_array($id, ['reporte_diario', 'resumen_semanal', 'resumen_diario'], true)) return null;
                $p['fecha'] = $f;
            }
            return ['tipo' => 'informe', 'herramienta' => $id, 'params' => $p];
        }
        return null;
    }

    /** Sujeto de la orden → lista de referencias; null si no parece una actividad */
    private static function actividades(string $s, ?string &$ultimo): ?array
    {
        $s = trim((string)preg_replace('/^(?:el inicio|el arranque|el comienzo|la fecha) (?:de |del )/', '', trim($s)));
        $s = trim((string)preg_replace('/^(?:a |de |en |para )?(?:la |el |las |los )?(?:actividad(?:es)? |act |tareas? )?/', '', trim($s)));
        if ($s === '' || preg_match('/^(?:esta|esa|la misma|misma|ella)(?: actividad)?$/', $s) || $s === 'actividad') return [['actividad' => $ultimo ?? 'esta']];
        if (preg_match('/^' . self::COD . '(?:\s*(?:,\s*y?|y|e)\s*(?:la )?' . self::COD . ')*$/', $s)) {
            preg_match_all('/' . self::COD . '/', $s, $m);
            $ultimo = count($m[0]) === 1 ? $m[0][0] : null;
            return array_map(fn($c) => ['actividad' => $c], $m[0]);
        }
        if (preg_match('/^(?:todas? )?(?:las |la )?(?:actividades )?(?:de |en )?(?:la |toda la )?partida (?:de )?(.{1,60})$/', $s, $m)) {
            $ultimo = null;
            return [['partida' => $m[1], 'todos' => true]];
        }
        if (preg_match('/\d+\.\d+|\btod[oa]s?\b|[:;]| y /', $s) || str_word_count($s) > 9 || mb_strlen($s) < 4) return null;
        $ultimo = $s;
        return [['actividad' => $s]];
    }

    /** De qué materiales, punch o RFI se habla: uno por su nombre, los de una actividad o los de una partida */
    private static function grupo(string $s, string $que, ?string &$ultimo): ?array
    {
        $plural = '(?:tod[oa]s )?(?:l[oa]s )?' . $que;
        if (preg_match('/^' . $plural . ' (?:de|en) (?:la )?partida (.{1,60})$/', $s, $m)) return ['partida' => $m[1], 'todos' => true];
        if (preg_match('/^' . $plural . ' (?:de|en) (?:la )?(?:actividad )?(' . self::COD . '|esta(?: actividad)?)$/', $s, $m)) return ['actividad' => str_starts_with($m[1], 'esta') ? ($ultimo ?? 'esta') : ($ultimo = $m[1]), 'todos' => true];
        return null;
    }

    /** Una sola orden → intenciones, ['tipo' => 'fuera'…] o null */
    private static function parte(string $t, ?string &$ultimo, bool $varias): ?array
    {
        $n = Voz::normalizar($t);
        $F = self::reFecha();
        $P = self::PONER;
        $E = self::ENCL;
        $M = self::MOVER;
        $con = fn(?array $objs, array $mas) => $objs === null ? null : array_map(fn($o) => $o + $mas, $objs);

        // --- texto libre: se toma del original para conservar mayúsculas y acentos
        $C = '(?:crea|crear|agrega|agregar|a[nñ]ade|registra|registrar|levanta|anota|anotar|apunta|pon|haz|genera|abre)(?:me|le)?';
        $EN = '(?:\s+(?:en|de|para|a|sobre)\s+(?:la\s+)?(?:actividad\s+)?(' . self::COD . '|esta(?:\s+actividad)?))?';
        if (preg_match('/^' . $C . '\s+(?:un\s+|el\s+)?(?:nuevo\s+)?(punch|pendiente|rfi)(?:\s+(?:de\s+prioridad\s+|de\s+severidad\s+)?(baja|media|alta|cr[ií]tica))?' . $EN . '\s*(?::|,|\bpor(?:que)?\b|\bde\b|\bcon\b|\s)\s*(.{4,})$/iu', $t, $m)) {
            if ($varias) return null;
            $act = Voz::normalizar($m[3]);
            $r = ['accion' => strtolower($m[1]) === 'rfi' ? 'crear_rfi' : 'crear_punch', 'texto' => self::sinComillas($m[4])];
            if ($m[2] !== '') $r['nivel'] = Voz::sinAcentos($m[2]);
            if ($act !== '') $r['actividad'] = str_starts_with($act, 'esta') ? 'esta' : $act;
            // «… en la 3.4» al final también dice de qué actividad es
            if ($act === '' && preg_match('/^(.{4,}?)[,]?\s+en\s+(?:la\s+)?(?:actividad\s+)?(' . self::COD . ')$/iu', $r['texto'], $k)) [$r['texto'], $r['actividad']] = [$k[1], $k[2]];
            return [$r];
        }
        if (preg_match('/^' . $C . '\s+(?:una\s+|la\s+)?(?:nueva\s+)?(?:nota|entrada)(?:\s+(?:de|en|a)\s+(?:la\s+)?bit[aá]cora)?\s*(?:[:,]|\bque\b|\bde\s+que\b|\s)\s*(.{4,})$/iu', $t, $m)
            || preg_match('/^' . $C . '\s+en\s+(?:la\s+)?bit[aá]cora\s*(?:[:,]|\bque\b|\s)\s*(.{4,})$/iu', $t, $m)) {
            return $varias ? null : [['accion' => 'nota', 'texto' => self::sinComillas($m[1])]];
        }
        if (preg_match('/^' . $C . '\s+(?:una\s+)?restricci[oó]n\s+(?:(?:de|por)\s+)?(?:tipo\s+)?(clima|contrato|ingenier[ií]a|rfi|submittal|material(?:es)?|equipo|mano de obra|acceso|otro)?\s*(?:a|en|para|de)\s+(?:la\s+)?(?:actividad\s+)?(' . self::COD . '|esta(?:\s+actividad)?)\s*(?::|,|\bporque\b|\bpor\b|\s)\s*(.{4,})$/iu', $t, $m)) {
            return $varias ? null : [['accion' => 'crear_restriccion', 'tipo' => Voz::sinAcentos($m[1]), 'actividad' => stripos($m[2], 'esta') === 0 ? 'esta' : $m[2], 'texto' => self::sinComillas($m[3])]];
        }
        if (preg_match('/^(?:renombra(?:r)?|cambia(?:r|le)?\s+el\s+nombre\s+(?:de|a))\s+(?:a\s+)?(?:la\s+)?(?:actividad\s+)?(' . self::COD . '|esta(?:\s+actividad)?)\s+(?:a|por|como)\s+(.{3,})$/iu', $t, $m)) {
            return [['accion' => 'renombrar', 'actividad' => stripos($m[1], 'esta') === 0 ? 'esta' : ($ultimo = $m[1]), 'texto' => self::sinComillas($m[2])]];
        }
        if (preg_match('/^(?:cambia|cambiar|pon|poner|actualiza|actualizar|corrige|corregir|ajusta|ajustar|fija)(?:le)?\s+(?:la|el)\s+(marca|modelo|unidad|cantidad|referencia|proveedor|especialidad|costo(?:\s+unitario)?|fecha\s+de\s+compra(?:\s+programada)?|fecha\s+de\s+entrega(?:\s+programada)?)\s+(?:del|de\s+la|de\s+los|de\s+las|de|al|a\s+la)\s+(?:material\s+)?(.+?)\s+(?:a|por|como|al|para\s+el)\s+(.+)$/iu', $t, $m)) {
            return [['accion' => 'editar_material', 'campo' => Voz::sinAcentos($m[1]), 'material' => $m[2], 'valor' => self::sinComillas($m[3])]];
        }

        // --- avance
        $PC = '(?:al |a |en |hasta (?:el )?)?(\d{1,3}) ?%(?: de avance)?';
        if (preg_match('/^' . $P . $E . ' ' . $PC . '$/', $n, $m) && (int)$m[1] <= 100) return [['accion' => 'avance', 'actividad' => $ultimo ?? 'esta', 'valor' => (int)$m[1]]];
        if (preg_match('/^' . $P . $E . ' (?:al|en) (\d{1,3}) ?% (?:de avance )?(?:a |de )?(.+)$/', $n, $m) && (int)$m[1] <= 100) return $con(self::actividades($m[2], $ultimo), ['accion' => 'avance', 'valor' => (int)$m[1]]);
        if (preg_match('/^(?:' . $P . $E . ' )(?:el avance (?:de )?)?(.+?) ' . $PC . '$/', $n, $m) && (int)$m[2] <= 100) return $con(self::actividades($m[1], $ultimo), ['accion' => 'avance', 'valor' => (int)$m[2]]);
        if (preg_match('/^(?:la )?(?:actividad )?(' . self::COD . ') (?:ya )?(?:va |esta |llega |llego |quedo )?(?:al |a |en )(\d{1,3})( ?%)?$/', $n, $m) && (int)$m[2] <= 100 && ($varias || !empty($m[3]))) { $ultimo = $m[1]; return [['accion' => 'avance', 'actividad' => $m[1], 'valor' => (int)$m[2]]]; }
        if (preg_match('/^' . $P . $E . ' (?:el avance (?:de )?)?((?:la |las )?' . self::COD . '(?:(?: y |, ?)(?:la )?' . self::COD . ')*) (?:al|a|en) (\d{1,3})$/', $n, $m) && (int)$m[2] <= 100) return $con(self::actividades($m[1], $ultimo), ['accion' => 'avance', 'valor' => (int)$m[2]]);
        if (preg_match('/^(?:termina|terminar|completa|completar|da por (?:terminad|completad)as?|' . $P . $E . ' como (?:terminad|completad|concluid)as?) (.+)$/', $n, $m)
            || preg_match('/^' . $P . $E . ' (.+?) como (?:terminad|completad|concluid)as?$/', $n, $m)) return $con(self::actividades($m[1], $ultimo), ['accion' => 'avance', 'valor' => 100]);

        if (preg_match('/^(?:ya )?(?:quedo|esta|estan|quedaron|se termino|se terminaron|termino|terminamos|terminaron|acabamos|acabaron|se acabo) (?:ya )?(?:(?:list|terminad|complet|concluid)[oa]s? )?(.+)$/', $n, $m) && preg_match('/^(?:ya )?(?:\S+ ){1,3}?(?:list|terminad|complet|concluid)|termin|acab/', $n) && preg_match('/^(?:la |las )?(?:actividad(?:es)? )?' . self::COD . '/', $m[1])) return $con(self::actividades($m[1], $ultimo), ['accion' => 'avance', 'valor' => 100]);
        if (preg_match('/^(?:la )?(?:actividad )?(' . self::COD . ') (?:ya )?(?:quedo|esta|se termino|termino) ?(?:list|terminad|complet|concluid)?[oa]?$/', $n, $m) && preg_match('/list|termin|complet|conclu/', $n)) { $ultimo = $m[1]; return [['accion' => 'avance', 'actividad' => $m[1], 'valor' => 100]]; }

        // --- fechas
        $signo = preg_match('/^adelanta/', $n) ? -1 : 1;
        $CANT = '(\d{1,3}) (dias?|semanas?)( habiles| naturales)?(?: (antes|despues|mas tarde))?';
        $cant = function (array $m, int $i) use ($signo): array {
            $u = str_starts_with($m[$i + 1], 'semana') ? 'semanas' : (($m[$i + 2] ?? '') === ' naturales' ? 'naturales' : 'habiles');
            $s = ($m[$i + 3] ?? '') === 'antes' ? -1 : (($m[$i + 3] ?? '') !== '' ? 1 : $signo);
            return ['accion' => 'mover', 'dias' => $s * (int)$m[$i], 'unidad' => $u];
        };
        $RM = '(?:recorre|recorrer|recorras|mueve|mover|muevas|atrasa|atrasar|atrases|retrasa|retrasar|pospon|posponer|pospongas|adelanta|adelantar|adelantes|desplaza|desplazar)';
        if (preg_match('/^' . $RM . $E . ' ' . $CANT . '$/', $n, $m)) return [['actividad' => $ultimo ?? 'esta'] + $cant($m, 1)];
        if (preg_match('/^' . $RM . $E . ' ' . $CANT . ' (?:a )?(.+)$/', $n, $m)) return $con(self::actividades($m[5], $ultimo), $cant($m, 1));
        if (preg_match('/^' . $RM . $E . ' (.+?) ' . $CANT . '$/', $n, $m)) return $con(self::actividades($m[1], $ultimo), $cant($m, 2));
        if (preg_match('/^(?:' . $M . '|' . $P . ')' . $E . ' (?:el fin|el termino|la fecha (?:de )?(?:fin|final|termino)|el final) (?:de )?(.+?) (?:al?|para) (' . $F . ')$/', $n, $m)) return $con(self::actividades($m[1], $ultimo), ['accion' => 'mover', 'fin' => $m[2]]);
        if (preg_match('/^(?:' . $M . '|' . $P . ')' . $E . ' (?:(?:el inicio|la fecha (?:de )?inicio) (?:de )?)?(.+?) (?:del?|desde) (' . $F . ') (?:al?|hasta) (' . $F . ')$/', $n, $m)) return $con(self::actividades($m[1], $ultimo), ['accion' => 'mover', 'inicio' => $m[2], 'fin' => $m[3]]);
        if (preg_match('/^(?:' . $M . '|' . $P . ')' . $E . ' (?:(?:el inicio|la fecha (?:de )?inicio) (?:de )?)?(.+?) (?:al?|para(?: que (?:empiece|inicie))?|desde) (' . $F . ')$/', $n, $m)) return $con(self::actividades($m[1], $ultimo), ['accion' => 'mover', 'inicio' => $m[2]]);
        if (preg_match('/^' . $M . $E . ' (?:al?|para) (' . $F . ')$/', $n, $m)) return [['accion' => 'mover', 'actividad' => $ultimo ?? 'esta', 'inicio' => $m[1]]];
        $D = '(\d{1,4}) dias?(?: habiles)?(?: de duracion)?';
        if (preg_match('/^' . $P . $E . ' (?:1 |la )?duracion (?:de )?(.+?) (?:a|en|de) ' . $D . '$/', $n, $m)) return $con(self::actividades($m[1], $ultimo), ['accion' => 'duracion', 'dias' => (int)$m[2]]);
        if (preg_match('/^' . $P . $E . ' ' . $D . ' (?:a )(.+)$/', $n, $m)) return $con(self::actividades($m[2], $ultimo), ['accion' => 'duracion', 'dias' => (int)$m[1]]);
        if (preg_match('/^' . $P . '(?:le) (?:1 duracion de )?' . $D . '$/', $n, $m)) return [['accion' => 'duracion', 'actividad' => $ultimo ?? 'esta', 'dias' => (int)$m[1]]];

        // --- dependencias (códigos explícitos: el orden importa)
        $c = '(?:la )?(?:actividad )?(' . self::COD . ')';
        if (preg_match('/^(?:haz que |pon(?:er)? que )?' . $c . ' (?:dependa|depende|dependera) de ' . $c . '(?: (fs|ss|ff|sf))?(?: con (\d{1,3}) dias?(?: de (?:retraso|espera|desfase))?)?$/', $n, $m)) return [['accion' => 'dependencia', 'actividad' => $ultimo = $m[1], 'otra' => $m[2], 'tipo' => strtoupper($m[3] ?? ''), 'dias' => (int)($m[4] ?? 0)]];
        if (preg_match('/^(?:quita|quitar|quites|elimina|eliminar|borra|borrar) (?:la )?(?:dependencia|relacion|liga|predecesora) (?:de|entre) ' . $c . ' (?:a|y|con|de|hacia) ' . $c . '$/', $n, $m)) return [['accion' => 'quitar_dependencia', 'actividad' => $m[1], 'otra' => $m[2]]];

        // --- restricciones
        if (preg_match('/^(?:resuelve|resolver|resuelvas|libera|liberar|liberes|cierra|cerrar|cierres|quita|quitar|quites)' . $E . ' (la|las|todas las|toda la)? ?(restriccion|restricciones)(?: (?:de|por) (clima|contrato|ingenieria|rfi|submittal|material|equipo|mano de obra|acceso|otro))? (?:de|en|a) (.+)$/', $n, $m)) {
            return $con(self::actividades($m[4], $ultimo), ['accion' => 'resolver_restriccion', 'tipo' => $m[3]] + ($m[2] === 'restricciones' ? ['todos' => true] : []));
        }
        // «libera la 6.4»: quitarle lo que la detiene
        if (preg_match('/^(?:libera|liberar|liberes|desbloquea|desbloquear) (.+)$/', $n, $m) && preg_match('/' . self::COD . '|^esta|^la$/', $m[1])) return $con(self::actividades($m[1], $ultimo), ['accion' => 'resolver_restriccion', 'tipo' => '']);
        // --- día no hábil
        if (preg_match('/^(?:' . $P . $E . '|agrega|agregar) (?:el )?(' . $F . ') como (?:dia )?(?:no habil|inhabil|no laborable|festivo|feriado|no trabajado)(?: (?:por|:) ?(.+))?$/', $n, $m)) {
            return [['accion' => 'dia_no_habil', 'inicio' => $m[1], 'tipo' => str_contains($n, 'festivo') || str_contains($n, 'feriado') ? 'festivo' : '', 'texto' => isset($m[2]) && preg_match('/\bpor\s+(.+)$/iu', $t, $k) ? $k[1] : '']];
        }

        // --- materiales
        $COMP = '(?:como )?(comprad|entregad|recibid)[oa]s?';
        if (preg_match('/^' . $P . $E . ' ' . $COMP . ' (.+)$/', $n, $m) || (preg_match('/^' . $P . $E . ' (.+?) ' . $COMP . '$/', $n, $k) && $m = [$k[0], $k[2], $k[1]])) {
            $que = ['accion' => $m[1] === 'comprad' ? 'comprado' : 'entregado'];
            if ($g = self::grupo($m[2], 'materiales', $ultimo)) return [$g + $que];
            $mat = preg_replace('/^(?:el |la |los |las )?(?:material )?/', '', $m[2]);
            if (preg_match('/ y |,/', $mat)) return null;   // varios materiales por nombre: que los separe el modelo
            return [$que + ['material' => preg_match('/^(?:este|ese)?$/', $mat) ? 'este' : $mat]];
        }
        if (preg_match('/^(?:vincula|vincular|vincules|liga|ligar|relaciona|relacionar|asocia|asociar|agrega|agregar|asigna|asignar) (?:el |la |los |las )?(?:material )?(.+?) (?:a|con|en) (?:la )?(?:actividad )?(' . self::COD . '|esta actividad)$/', $n, $m) && !preg_match('/\d+\.\d+| y /', $m[1])) return [['accion' => 'vincular_material', 'material' => $m[1], 'actividad' => str_starts_with($m[2], 'esta') ? 'esta' : ($ultimo = $m[2])]];
        if (preg_match('/^(?:quita|quitar|quites|desvincula|desvincular|desliga) (?:el |la |los )?(?:material )(.+?) (?:de|a) (?:la )?(?:actividad )?(' . self::COD . '|esta actividad)$/', $n, $m)) return [['accion' => 'quitar_material', 'material' => $m[1], 'actividad' => str_starts_with($m[2], 'esta') ? 'esta' : ($ultimo = $m[2])]];
        if (preg_match('/^(vincula|vincular|liga|agrega|agregar|asocia|quita|quitar|desvincula|desvincular) (?:el |la |los )?(?:material )?(.+?) (?:a|al|del|de|con|en)(?: el)? submittal (.+)$/', $n, $m)) return [['accion' => str_starts_with($m[1], 'qui') || str_starts_with($m[1], 'desv') ? 'quitar_submittal' : 'vincular_submittal', 'material' => $m[2], 'submittal' => $m[3]]];
        if (preg_match('/^(?:sincroniza|sincronizar|actualiza|actualizar) (?:el )?msr(?: (?:de|del|con)(?: el| la)?(?: material)? (.+))?$/', $n, $m)) return [['accion' => 'sincronizar_msr', 'material' => $m[1] ?? '']];

        // --- punch y RFI: cambio de estado
        $EST = ['cierra' => 'cerrado', 'cerrar' => 'cerrado', 'cierres' => 'cerrado', 'reabre' => 'abierto', 'reabrir' => 'abierto', 'abre' => 'abierto', 'rechaza' => 'rechazado', 'rechazar' => 'rechazado'];
        $DEST = ['cerrad' => 'cerrado', 'abiert' => 'abierto', 'corregid' => 'corregido', 'en proceso' => 'en_proceso', 'rechazad' => 'rechazado', 'respondid' => 'respondido'];
        $PR = '(?:el |los |la |todos los )?(punch|pendientes?|rfi)s?(?: list)?';
        if ((preg_match('/^(' . implode('|', array_keys($EST)) . ')' . $E . ' ' . $PR . '[ -]?(?:de |del )?(.+)$/', $n, $m) && $m = [$m[2], $m[3], $EST[$m[1]], $m[0]])
            || (preg_match('/^' . $P . $E . ' ' . $PR . '[ -]?(?:de |del )?(.+?) (?:como |en )?(cerrad|abiert|corregid|en proceso|rechazad|respondid)[oa]?s?$/', $n, $m) && $m = [$m[1], $m[2], $DEST[$m[3]], $m[0]])) {
            $rfi = $m[0] === 'rfi';
            if (($rfi && !in_array($m[2], ['abierto', 'respondido', 'cerrado'], true)) || (!$rfi && $m[2] === 'respondido')) return null;
            $r = ['accion' => $rfi ? 'estado_rfi' : 'estado_punch', 'valor' => $m[2]];
            $ref = trim($m[1]);
            if ($g = self::grupo('punch de ' . preg_replace('/^(?:de |en )/', '', $ref), 'punch', $ultimo)) return [$r + $g];
            if (preg_match('/ y |,/', $ref) && preg_match('/^#?\d+(?:(?: y |, ?)#?\d+)+$/', $ref) && preg_match_all('/\d+/', $ref, $k)) return array_map(fn($x) => $r + ['elemento' => '#' . $x], $k[0]);
            return [$r + ['elemento' => preg_replace('/^(?:numero |no\.? ?|# ?)(?=\d)/', '#', $ref)]];
        }

        // --- lo que el asistente no hace por ti
        if (preg_match('/^(?:aprueba|aprobar|apruebes|rechaza|rechazar|acepta|aceptar)' . $E . ' (?:el |los |todos los )?submittals?\b/', $n)) return ['tipo' => 'fuera', 'mensaje' => 'Aprobar o rechazar submittals es una decisión que se firma en su pantalla: el asistente no lo hace por ti.', 'abrir' => '/submittals'];
        if (preg_match('/^(?:borra|borrar|borres|elimina|eliminar|elimines|quita)' . $E . ' (?:la |el |las |los |toda la |todas las |todos los )?(?:(actividad(?:es)?|partidas?|material(?:es)?)\b.*|' . self::COD . ')$/', $n, $m)) {
            $q = $m[1] ?? 'actividad';
            return ['tipo' => 'fuera', 'mensaje' => 'El asistente no borra actividades, partidas ni materiales: se pierde información que no se puede recuperar con «Deshacer». Hazlo desde su pantalla.', 'abrir' => str_starts_with($q, 'material') ? '/materiales' : '/programa'];
        }
        return null;
    }
}
