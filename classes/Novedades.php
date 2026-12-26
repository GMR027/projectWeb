<?php

namespace Classes;

/**
 * Novedades de la plataforma: lo que se publica en la campana de notificaciones
 * y en Ajustes → «Novedades de la plataforma».
 *
 * Para publicar una novedad agrega una entrada al inicio de ENTRADAS:
 *
 *   [
 *       'fecha'  => '2026-10-21 17:30',   // Y-m-d H:i (la hora decide qué está «sin ver»)
 *       'tipo'   => 'nuevo',              // nuevo | mejora | arreglo
 *       'titulo' => '…',
 *       'texto'  => '…',
 *       'roles'  => ['admin'],            // opcional: sin esto la ven todos
 *   ]
 *
 * No hay tabla: el historial vive en este archivo y lo que se guarda por usuario
 * es solo la fecha en que abrió las novedades (`usuarios.novedades_vistas`).
 */
class Novedades
{
    public const TIPOS = [
        'nuevo'   => ['Nuevo', 'fa-wand-magic-sparkles'],
        'mejora'  => ['Mejora', 'fa-arrow-trend-up'],
        'arreglo' => ['Arreglo', 'fa-screwdriver-wrench'],
    ];

    /** Roles que existen en la plataforma (una novedad sin `roles` la ven los tres) */
    private const ROLES = ['admin', 'cliente', 'visitante'];

    private const ENTRADAS = [
        [
            'fecha'  => '2026-12-26 14:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Vplan: láminas sin conexión',
            'texto'  => 'Guarda las láminas de un Vplan en tu equipo o celular y ábrelas en obra aunque no haya señal. Son una copia de solo lectura con su fecha, y se borran al cerrar sesión. La presentación ya permite acercar la lámina.',
        ],
        [
            'fecha'  => '2026-12-26 12:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Vplan: QR en las láminas, presentación y láminas para el cliente',
            'texto'  => 'Pon un código QR en la lámina y, al escanearlo, sabrás si la hoja impresa sigue vigente. Presenta las láminas a pantalla completa, compártelas en el enlace del cliente y descárgalas en PNG, o sus tablas en Excel y ODS. Las láminas también aparecen en el buscador del proyecto.',
        ],
        [
            'fecha'  => '2026-12-26 10:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Vplan: láminas en lote, plantillas y materiales medidos',
            'texto'  => 'Crea varias láminas de una vez por partida, nivel o área, y lleva un mismo diseño a las que ya tienes sin perder su contenido. Mueve, alinea y copia varios bloques, también entre láminas. Las notas ya tienen responsable, fecha límite y lugar en el plano, y las vencidas salen en Seguimiento. La tabla de materiales numera las marcas y calcula longitudes y áreas con la escala.',
        ],
        [
            'fecha'  => '2026-12-25 23:45',
            'tipo'   => 'nuevo',
            'titulo' => 'Vplan: reporta desde el plano y filtra las tareas',
            'texto'  => 'Toca un punto del plano para registrar un punch, un RFI, una restricción o una foto, con su marcador en ese lugar. Las tablas de tareas pueden mostrar solo lo de esta semana, lo pendiente, lo crítico o lo de un responsable, y comparar contra la línea base. Al señalar una tarea se resalta en el plano, y al revés.',
        ],
        [
            'fecha'  => '2026-12-25 23:40',
            'tipo'   => 'arreglo',
            'titulo' => 'Punch: la foto ya se guarda al crear el pendiente',
            'texto'  => 'Al crear un punch con foto, la foto podía perderse y se abría otro registro. Ya queda en el pendiente correcto.',
        ],
        [
            'fecha'  => '2026-12-25 23:30',
            'tipo'   => 'nuevo',
            'titulo' => 'Vplan: revisiones, varios planos por lámina y planos desde PDF',
            'texto'  => 'Emite la Rev. A, B, C… de una lámina: se conserva el PDF entregado y puedes volver a ese diseño y dibujo. Una lámina admite varios planos, cada uno con su propio dibujo, y el plano puede salir de un PDF (eliges la página) o de un documento de Archivo. El cajetín puede mostrar la revisión vigente.',
        ],
        [
            'fecha'  => '2026-12-25 23:00',
            'tipo'   => 'mejora',
            'titulo' => 'Vplan: papelera, aviso si dos personas editan y plano nuevo sin perder las marcas',
            'texto'  => 'Lo eliminado en Vplan pasa a una papelera por 30 días y se restaura con un clic. Al cambiar el plano, lo dibujado se conserva y se ajusta al tamaño nuevo. Si otra persona guardó la misma lámina, se avisa antes de reemplazar su trabajo. La hoja abierta se actualiza sola cuando cambian tareas o restricciones, y los marcadores de punch y RFI muestran el estado de hoy también en el PDF.',
        ],
        [
            'fecha'  => '2026-12-25 12:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Decisiones: una ronda de IA y una sola lista por actividad',
            'texto'  => 'En la app de escritorio, «Decisiones» sustituye a «Análisis inteligente». Un botón hace la ronda: pasa las reglas, retira lo que ya se corrigió y manda a la IA solo lo que cambió. Después resuelves actividad por actividad, con sus propuestas y pendientes de obra juntos, el impacto a la vista y el teclado; cada caso se puede deshacer completo. Si quieres, en Centro de IA → Propuestas → Niveles de riesgo eliges qué cambios menores se aplican al terminar una ronda (viene apagado).',
            'roles'  => ['admin'],
        ],
        [
            'fecha'  => '2026-12-23 12:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Seguimiento de pendientes con responsable e historial',
            'texto'  => 'En Administración → Seguimiento están reunidos los pendientes vencidos de la obra: actividades atrasadas y fuera de fecha límite, restricciones vencidas, materiales y MSR con compras o entregas vencidas, envíos pendientes, submittals rechazados, punch grave, RFI y órdenes de cambio. Cada uno se puede tomar, asignar a una persona del proyecto, posponer con fecha, anotar o descartar con motivo; al resolverse en su módulo se cierra solo y deja historial. La campana muestra los más urgentes y abre su ficha.',
        ],
        [
            'fecha'  => '2026-12-22 21:00',
            'tipo'   => 'mejora',
            'titulo' => 'Herramientas de IA más rápidas y con datos comprobados',
            'texto'  => 'El Programador, los informes, el plan de inspección y la seguridad de la semana ahora calculan primero con los datos de tu obra y la IA solo redacta. Las revisiones de datos descartan lo que no se puede comprobar, el dictado respeta tus cifras y avisa si un avance bajaría, y los cambios de nombre se aceptan uno por uno.',
            'roles'  => ['admin'],
        ],
        [
            'fecha'  => '2026-12-22 19:00',
            'tipo'   => 'nuevo',
            'titulo' => 'El asistente de la app de escritorio ya hace cambios contigo',
            'texto'  => 'Escribe lo que necesitas («recorre 5 días la 7.3 y pon la 7.5 al 20 %») y el asistente prepara el cambio, te enseña qué se movería y lo aplica cuando lo confirmas; también se puede deshacer. En Análisis inteligente, los pendientes se resuelven de corrido: lo seguro por grupo y lo demás uno por uno con su impacto. Repetir un análisis solo revisa lo que cambió. Todo funciona con el modelo de tu equipo.',
            'roles'  => ['admin'],
        ],
        [
            'fecha'  => '2026-10-27 10:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Línea de tiempo activa e historial de cambios',
            'texto'  => 'La Línea de tiempo muestra todos los meses con actividades en un Gantt diario: arrastra las barras para reprogramar, usa la rueda para ampliar y el botón central para moverte; el cambio se guarda al instante y recalcula duraciones y dependencias. En Administración, Historial de cambios reúne lo que se modificó en cada herramienta (quién, cuándo y qué), con opción de aceptar o cancelar el cambio.',
        ],
        [
            'fecha'  => '2026-10-26 18:30',
            'tipo'   => 'nuevo',
            'titulo' => 'Láminas del Editor en submittals y RFI, y vínculos por elemento en normativa',
            'texto'  => 'Los paquetes de submittals y los RFI ahora pueden llevar láminas del Editor adjuntas: el PDF de cada documento las incluye y, en submittals, la tabla de materiales muestra el detalle de lo que se está revisando. En Normativa, cada vínculo queda ligado al material o la actividad concreta y se consulta desde «Por material y actividad».',
        ],
        [
            'fecha'  => '2026-10-26 12:00',
            'tipo'   => 'mejora',
            'titulo' => 'Vplan, Editor y Símbolos más fáciles de usar',
            'texto'  => 'Al entrar por primera vez, Vplan, el Editor y la biblioteca de Símbolos explican qué se puede hacer y cómo empezar; el modo diseño del Vplan muestra el tamaño real de la hoja y los paneles estrenan la misma cabecera, pestañas y buscador en todas las herramientas.',
        ],
        [
            'fecha'  => '2026-10-25 09:00',
            'tipo'   => 'mejora',
            'titulo' => 'Tablas de Vplan y filtros de Last Planner en el PDF',
            'texto'  => 'Las tablas dentro de las láminas de Vplan se imprimen completas, sin encimarse ni salirse de su bloque, y la lámina y su PDF usan la misma letra. El PDF del Last Planner respeta los filtros de partida, periodo y restricción que tengas puestos en pantalla, y el Historial de cambios muestra nombres legibles en lugar de códigos internos.',
        ],
        [
            'fecha'  => '2026-10-22 11:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Telegram: avisos, avance y fotos desde el celular, y clima automático',
            'roles'  => ['admin', 'cliente'],
            'texto'  => 'En Integraciones conecta tu Telegram con un toque. Recibe avisos de RFI, pendientes y restricciones (en tu chat o en el grupo de la obra), reporta el avance de una actividad con botones, manda fotos para guardarlas como evidencia y anota en la bitácora sin abrir la plataforma. Además, el clima automático anota cada tarde el clima del día en la bitácora y avisa si mañana habrá lluvia o viento que afecten el exterior.',
        ],
        [
            'fecha'  => '2026-10-21 20:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Costos, recursos, RFI y enlaces de solo lectura',
            'roles'  => ['admin', 'cliente'],
            'texto'  => 'Cinco herramientas nuevas: Costos y presupuesto (valor ganado, CPI/SPI y curva de costos ligada a la Curva S y a las órdenes de cambio), Recursos y cuadrillas (carga semanal con alerta de sobrecarga), RFI (con la actividad que bloquean y su chip de revisión), enlace temporal de solo lectura para el cliente y calendario .ics para el celular.',
        ],
        [
            'fecha'  => '2026-10-21 18:30',
            'tipo'   => 'nuevo',
            'titulo' => 'Centro de IA: resumen, lotes, riesgos y medidor',
            'texto'  => 'Nuevo Resumen diario del administrador, aprobación por lotes de las propuestas de bajo riesgo, niveles de riesgo por tipo de cambio, revertir lo que hizo la IA desde una hora, medidor de uso del modelo y vigilancia en el servidor.',
            'roles'  => ['admin'],
        ],
        [
            'fecha'  => '2026-10-21 17:30',
            'tipo'   => 'nuevo',
            'titulo' => 'Campana de notificaciones',
            'texto'  => 'La barra superior estrena una campana con las novedades de la plataforma, las actividades que tocan hoy y lo que está pendiente en Acciones rápidas. Cada quien ve solo lo que le corresponde: el cliente no recibe avisos de herramientas del administrador.',
        ],
        [
            'fecha'  => '2026-10-21 17:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Color y modo por proyecto',
            'texto'  => 'En Ajustes → General → «Apariencia del proyecto» eliges si el proyecto se abre siempre claro, siempre oscuro o como cada usuario, y su color de acento entre 24 tonos. Se guarda en el proyecto, así que se mantiene al cambiar de navegador o de equipo, y también pinta la carátula del portafolio.',
        ],
        [
            'fecha'  => '2026-10-21 23:00',
            'tipo'   => 'nuevo',
            'titulo' => 'API REST, webhooks, inglés e IA nueva',
            'texto'  => 'Integraciones: tokens para una API REST y webhooks firmados que avisan cuando algo cambia. La interfaz se puede cambiar a inglés. Nuevas herramientas de IA para el administrador: predicción de atrasos, redactar un RFI, contradicciones entre planos y especificaciones, y pruebas de calidad para comparar modelos.',
            'roles'  => ['admin', 'cliente'],
        ],
        [
            'fecha'  => '2026-10-21 21:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Personalización del proyecto',
            'texto'  => 'Diseña las columnas de Submittals, Bitácora, Reporte diario, Punch y Lookahead; crea campos propios (Nivel, Frente, Torre) con filtro y agrupación; guarda un proyecto terminado como plantilla; pon el logo y los colores del cliente en los PDF; y arma tu propio inicio.',
            'roles'  => ['admin', 'cliente'],
        ],
        [
            'fecha'  => '2026-10-21 18:30',
            'tipo'   => 'mejora',
            'titulo' => 'El programa en el móvil',
            'texto'  => 'En pantallas pequeñas la tabla del programa queda con el nombre de la actividad y el botón de editar: el resto de columnas se consulta desde la ficha, sin apretujar la lectura.',
        ],
        [
            'fecha'  => '2026-10-20 18:00',
            'tipo'   => 'mejora',
            'titulo' => 'Ordenar y renumerar el programa',
            'texto'  => 'El programa se puede ordenar y renumerar sin tocar las dependencias ni las fechas; sirve para dejar la numeración WBS limpia después de importar o depurar partidas.',
        ],
        [
            'fecha'  => '2026-10-18 10:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Programa configurable',
            'texto'  => 'El programa de obra ahora se diseña: nombre del programa, columnas a mostrar (renombrar y ordenar) e indicador condicional. El PDF del programa respeta ese diseño; el XML para MS Project y el Gantt mantienen su estructura.',
        ],
        [
            'fecha'  => '2026-10-15 09:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Tablas dentro de las láminas de Vplan',
            'texto'  => 'Las láminas de Vplan pueden llevar tablas (SheetFlow) con tareas, materiales o cualquier dato del proyecto, y agregar campos del programa desde el modo diseño.',
        ],
        [
            'fecha'  => '2026-10-10 11:00',
            'tipo'   => 'arreglo',
            'titulo' => 'Fechas de recuperación en el programa',
            'texto'  => 'Las actividades muestran su fecha de recuperación (inicio y fin) cuando van atrasadas, y los campos nuevos del programa se conservan al editar la actividad.',
        ],
        [
            'fecha'  => '2026-10-01 09:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Traductor de texto y documentos',
            'texto'  => 'Traduce texto y documentos completos entre español e inglés sin salir del proyecto; el documento traducido se descarga en su formato original.',
        ],
        [
            'fecha'  => '2026-09-25 09:00',
            'tipo'   => 'nuevo',
            'titulo' => 'Centro de IA y Revisiones',
            'texto'  => 'Las herramientas de IA del administrador (informes, voz, normativa, seguridad, punch…) quedan en un solo centro, y Revisiones resume con ✅⚠❌ qué herramientas está usando cada proyecto.',
            'roles'  => ['admin'],
        ],
    ];

    /** Etiqueta e icono de un tipo de novedad */
    public static function tipo(string $tipo): array
    {
        return self::TIPOS[$tipo] ?? self::TIPOS['nuevo'];
    }

    /** Ancla de una novedad (para enlazar desde la campana a su ficha en /novedades) */
    public static function ancla(array $novedad): string
    {
        return 'n-' . substr(md5($novedad['titulo'] ?? ''), 0, 8);
    }

    /**
     * Novedades visibles para el rol, la más reciente primero.
     * @return array<int, array{fecha:string, tipo:string, titulo:string, texto:string, roles?:array}>
     */
    public static function visibles(string $rol): array
    {
        $rol = in_array($rol, self::ROLES, true) ? $rol : 'visitante';
        $out = [];
        foreach (self::ENTRADAS as $e) {
            if (!in_array($rol, $e['roles'] ?? self::ROLES, true)) continue;
            $out[] = $e;
        }
        usort($out, fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
        return $out;
    }

    /**
     * Novedades visibles para el rol con la marca `nueva` según lo que ya abrió el usuario.
     * @return array<int, array{fecha:string, tipo:string, titulo:string, texto:string, nueva:bool}>
     */
    public static function para(string $rol, int $usuarioId): array
    {
        $vistas = self::vistas($usuarioId);
        $out = [];
        foreach (self::visibles($rol) as $e) {
            $e['nueva'] = $vistas === null || ($e['fecha'] . ':00') > $vistas;
            $out[] = $e;
        }
        return $out;
    }

    /** Cuántas de esas novedades siguen sin ver */
    public static function sinVer(array $lista): int
    {
        return count(array_filter($lista, fn($e) => !empty($e['nueva'])));
    }

    /** Fecha y hora en que el usuario abrió las novedades por última vez (null = nunca) */
    public static function vistas(int $usuarioId): ?string
    {
        if ($usuarioId <= 0) return null;
        global $db;
        $r = $db->query("SELECT novedades_vistas FROM usuarios WHERE id = $usuarioId");
        $f = $r ? $r->fetch_row() : null;
        $v = $f[0] ?? null;
        return $v ? substr((string)$v, 0, 19) : null;
    }

    /** Marca todas las novedades como vistas (se llama al abrir la campana o la página) */
    public static function marcarVistas(int $usuarioId): void
    {
        if ($usuarioId <= 0) return;
        global $db;
        $db->query("UPDATE usuarios SET novedades_vistas = NOW() WHERE id = $usuarioId");
    }
}
