<?php

namespace Controllers;

use MVC\Router;
use Model\Actividad;
use Model\Partida;
use Model\Proyecto;
use Model\Restriccion;
use Classes\AccesoDb;
use Classes\Calendario;
use Classes\Dependencias;
use Classes\DependenciasMateriales;

/**
 * Línea de tiempo activa: Gantt diario del horizonte del proyecto y sus actividades,
 * agrupado por partida y centrado en lo que se está ejecutando (no iniciadas, en proceso
 * y con restricciones).
 * A diferencia del Gantt del Programa (solo lectura), aquí las barras se mueven o se
 * redimensionan con el mouse y las fechas se guardan al instante (POST /api/lineatiempo/fechas).
 */
class LineatiempoController
{
    use AccesoDb;

    public static function index(Router $router)
    {
        $proyecto = proyecto_de_peticion();

        // ?mes= solo ancla la vista inicial: el diagrama abarca el horizonte del proyecto
        // y sus actividades, y se navega dentro de la misma página (botones ‹ › y Hoy).
        $mesAncla = null;
        $f = \DateTime::createFromFormat('!Y-m', texto_param($_GET['mes'] ?? ''));
        if ($f) $mesAncla = $f->format('Y-m');
        // Un enlace viejo no debe dejar la vista clavada en un mes que ya no pertenece al
        // proyecto: si el ancla cae fuera de sus fechas, se ignora.
        if ($mesAncla) {
            $pIni = self::fechaValida($proyecto->fecha_inicio ?? '');
            $pFin = self::fechaValida($proyecto->fecha_fin ?? '');
            $mIni = $pIni ? substr($pIni, 0, 7) : null;
            $mFin = $pFin ? substr($pFin, 0, 7) : null;
            if (($mIni && $mesAncla < $mIni) || ($mFin && $mesAncla > $mFin)) $mesAncla = null;
        }
        $d = self::datos($proyecto);
        $d['lt']['mesAncla'] = $mesAncla;   // ancla inicial de la vista (no afecta a la exportación)
        $monitoreo = \Classes\MonitoreoLineatiempo::estado((int)$proyecto->id);
        $d['lt']['monitoreo'] = $monitoreo;
        $d['lt']['motivos'] = \Classes\MonitoreoLineatiempo::MOTIVOS;
        $d['lt']['filtros'] = $d['filtros'];

        $router->render('lineatiempo/index', [
            'titulo' => 'Línea de tiempo activa - ' . $proyecto->nombre,
            'proyecto' => $proyecto,
            'puedeEditar' => puede_gestionar_proyecto($proyecto),
            'lt' => $d['lt'],
            'partidasSel' => $d['partidasSel'],
            'filtros' => $d['filtros'],
            'motivosModal' => \Classes\MonitoreoLineatiempo::MOTIVOS,
            'motivosTodos' => \Classes\MonitoreoLineatiempo::MOTIVOS_TODOS,
            'usuariosLt' => $monitoreo['disponible'] ? \Classes\MonitoreoLineatiempo::usuarios((int)$proyecto->id) : [],
        ]);
    }

    /** Activa o pausa la grabación del historial de cambios de la Línea de tiempo (persistente por proyecto) */
    public static function monitoreo()
    {
        $p = proyecto_api('gestionar');
        if (!\Classes\MonitoreoLineatiempo::disponible()) {
            json_respuesta(['success' => false, 'error' => 'Falta aplicar la migración del historial de la Línea de tiempo'], 422);
        }
        $usuario = usuario_actual();
        try {
            if (!empty($_POST['activo'])) {
                $filtros = json_decode(texto_param($_POST['filtros'] ?? ''), true);
                if (!is_array($filtros)) $filtros = [];
                $r = \Classes\MonitoreoLineatiempo::activar($p, \Classes\MonitoreoLineatiempo::sanearFiltros($filtros), $usuario);
                $est = $r['estado'];
                $res = $est['captura_resumen'] ?? null;
                $textoCaptura = '';
                if ($res) {
                    $na = (int)($res['actividades'] ?? 0);
                    $ns = (int)($res['subactividades'] ?? 0);
                    $textoCaptura = ': ' . $na . ' actividad' . ($na === 1 ? '' : 'es') . ' y ' . $ns . ' subactividad' . ($ns === 1 ? '' : 'es') . '.';
                }
                $msg = !empty($r['ya_activo'])
                    ? 'La grabación ya estaba activa.'
                    : 'Grabación activada. Captura inicial guardada' . ($res ? $textoCaptura : '.');
                json_respuesta(['success' => true, 'estado' => $est, 'ya_activo' => !empty($r['ya_activo']), 'mensaje' => $msg]);
            }
            $r = \Classes\MonitoreoLineatiempo::desactivar($p, $usuario);
            json_respuesta(['success' => true, 'estado' => $r['estado'], 'mensaje' => 'Grabación en pausa. El historial registrado se conserva.']);
        } catch (\Throwable $e) {
            json_respuesta(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /** Lista paginada de cambios para el panel «Historial» de la Línea de tiempo */
    public static function historial()
    {
        $p = proyecto_api('ver');
        if (!herramienta_permitida('lineatiempo')) {
            json_respuesta(['success' => false, 'error' => 'No tienes acceso a esta herramienta'], 403);
        }
        $pid = (int)$p->id;
        if (!\Classes\MonitoreoLineatiempo::disponible()) {
            json_respuesta(['success' => true, 'eventos' => [], 'total' => 0, 'pagina' => 1, 'paginas' => 1,
                'resumen' => null, 'usuarios' => [], 'motivos' => \Classes\MonitoreoLineatiempo::MOTIVOS_TODOS,
                'monitoreo' => ['disponible' => false, 'activo' => false, 'total_eventos' => 0]]);
        }
        $f = [
            'motivo' => texto_param($_GET['motivo'] ?? ''),
            'usuario_id' => filter_var($_GET['usuario_id'] ?? null, FILTER_VALIDATE_INT) ?: 0,
            'desde' => texto_param($_GET['desde'] ?? ''),
            'hasta' => texto_param($_GET['hasta'] ?? ''),
            'q' => mb_substr(trim(texto_param($_GET['q'] ?? '')), 0, 80),
        ];
        $datos = \Classes\MonitoreoLineatiempo::listarEventos($pid, $f, max(1, (int)($_GET['pagina'] ?? 1)), 20);
        json_respuesta([
            'success' => true,
            'eventos' => $datos['eventos'],
            'total' => $datos['total'],
            'pagina' => $datos['pagina'],
            'paginas' => $datos['paginas'],
            'resumen' => \Classes\MonitoreoLineatiempo::resumen($pid),
            'usuarios' => \Classes\MonitoreoLineatiempo::usuarios($pid),
            'motivos' => \Classes\MonitoreoLineatiempo::MOTIVOS_TODOS,
            'monitoreo' => \Classes\MonitoreoLineatiempo::estado($pid),
        ]);
    }

    /** Descarga directa del reporte PDF del historial (también se exporta desde el Centro de Exportación) */
    public static function exportarHistorial()
    {
        $proyecto = proyecto_de_peticion();
        $volver = function (string $msg) use ($proyecto) {
            header('Location: /lineatiempo?proyecto=' . (int)$proyecto->id . '&error=' . urlencode($msg));
            exit;
        };
        if (!puede_descargar()) $volver('No tienes permiso para descargar archivos.');
        if (!herramienta_permitida('lineatiempo')) $volver('No tienes acceso a la Línea de tiempo.');
        if (!\Classes\MonitoreoLineatiempo::disponible()) $volver('Falta aplicar la migración del historial de la Línea de tiempo.');
        try {
            $exporter = (new \Classes\Exportadores\HistorialLineatiempoPdfExporter($proyecto))->setFiltros([
                'captura_id' => filter_var($_GET['captura_id'] ?? null, FILTER_VALIDATE_INT) ?: null,
                'motivo' => texto_param($_GET['motivo'] ?? ''),
                'usuario_id' => filter_var($_GET['usuario_id'] ?? null, FILTER_VALIDATE_INT) ?: 0,
                'desde' => texto_param($_GET['desde'] ?? ''),
                'hasta' => texto_param($_GET['hasta'] ?? ''),
            ]);
            $ruta = $exporter->generar('Historial-linea-de-tiempo');
            $datos = (string)file_get_contents($ruta);
            $nombre = basename($ruta);
            @unlink($ruta);
            enviar_descarga($datos, 'application/pdf', $nombre);
        } catch (\Throwable $e) {
            $volver($e->getMessage());
        }
    }

    /**
     * Exporta la vista actual (con los filtros elegidos) a PDF o a hoja de cálculo (.ods).
     * El PDF sale en UNA sola hoja del tamaño que haga falta (ver LineatiempoPdfExporter).
     */
    public static function exportar()
    {
        $proyecto = proyecto_de_peticion();
        if (!puede_descargar()) {
            header('Location: /lineatiempo?proyecto=' . (int)$proyecto->id . '&error=' . urlencode('No tienes permiso para descargar archivos.'));
            exit;
        }
        $d = self::datos($proyecto);
        $formato = ($_GET['formato'] ?? '') === 'ods' ? 'ods' : 'pdf';
        try {
            $exporter = $formato === 'ods'
                ? (new \Classes\Exportadores\LineatiempoSheetExporter($proyecto))->setFormato('ods')
                : new \Classes\Exportadores\LineatiempoPdfExporter($proyecto);
            $ruta = $exporter->setDatos($d['lt'], $d['filtros'], $d['partidasSel'])->generar('Linea-de-tiempo');
            $mime = $formato === 'ods' ? 'application/vnd.oasis.opendocument.spreadsheet' : 'application/pdf';
            $datos = (string)file_get_contents($ruta);
            $nombre = basename($ruta);
            // Sin historial: el archivo no se conserva en el servidor (public/ es accesible por URL)
            @unlink($ruta);
            enviar_descarga($datos, $mime, $nombre);
        } catch (\Throwable $e) {
            header('Location: /lineatiempo?proyecto=' . (int)$proyecto->id . '&error=' . urlencode($e->getMessage()));
            exit;
        }
    }

    /**
     * Datos de la vista: los mismos para la pantalla, el enlace directo (/lineatiempo/exportar) y
     * el Centro de Exportación (/exportar). $f puede venir de la URL (vista) o del POST:
     * - partida: id o vacío (todas)
     * - estados: lista de ['no_iniciada','en_proceso','completada'] (o «estado» único de la vista)
     * - restriccion / icono: booleanos
     * - mes: 'Y-m' para aislar ese mes completo (un archivo por mes en el Centro de Exportación)
     */
    public static function datos(\Model\Proyecto $proyecto, array $f = []): array
    {
        if (!$f) {   // desde la URL (la vista): el estado es único en su formulario
            $f = [
                'partida' => $_GET['partida'] ?? null,
                'estado' => $_GET['estado'] ?? '',
                'restriccion' => !empty($_GET['restriccion']),
                'icono' => !empty($_GET['icono']),
                'sub' => $_GET['sub'] ?? null,
            ];
        }
        $partidaFiltro = filter_var($f['partida'] ?? null, FILTER_VALIDATE_INT);

        // Estados: lista explícita (Centro de Exportación, en modo casillas) o el valor único de la vista
        $estadosSel = array_values(array_intersect((array)($f['estados'] ?? []), ['no_iniciada', 'en_proceso', 'completada']));
        $estado = in_array($f['estado'] ?? '', ['pendientes', 'todas', 'completadas'], true) ? $f['estado'] : 'pendientes';
        if (!$estadosSel) {
            $estadosSel = $estado === 'completadas' ? ['completada']
                : ($estado === 'todas' ? ['no_iniciada', 'en_proceso', 'completada'] : ['no_iniciada', 'en_proceso']);
        } else {
            $estado = $estadosSel === ['completada'] ? 'completadas' : (count($estadosSel) === 3 ? 'todas' : 'pendientes');
        }
        $soloRestriccion = !empty($f['restriccion']);
        $iconoActivo = !empty($f['icono']);   // casilla «Icono de actividad»: disco circular sobre cada barra
        $fechaRef = (string)($f['fecha'] ?? '');
        $hoy = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaRef) ? $fechaRef : date('Y-m-d');

        // Mes aislado (Centro de Exportación): el diagrama cubre ese mes completo
        $mes = $mesInicio = $mesFin = null;
        $md = \DateTime::createFromFormat('!Y-m', (string)($f['mes'] ?? ''));
        if ($md) {
            $mes = $md->format('Y-m');
            $mesInicio = $md->format('Y-m-01');
            $mesFin = $md->format('Y-m-t');
        }

        $todas = Dependencias::actividades((int)$proyecto->id);   // [id => fila con partida, color, etc.]
        $restricciones = self::restriccionesActivas((int)$proyecto->id);   // [actividad_id => ['tipos' => [], 'texto' => '']]
        $restriccionesSub = \Model\Restriccion::activasSubactividadesPorProyecto((int)$proyecto->id);
        $restriccionesSub = self::formatoRestricciones($restriccionesSub);
        $iconos = self::iconosActividades((int)$proyecto->id);   // [actividad_id => '/build/img/…']

        // Subactividades: mismo check que el programa, con el ajuste del proyecto como valor por defecto.
        $subParam = $f['sub'] ?? null;
        $mostrarSub = $subParam === '1' ? true : ($subParam === '0' ? false : (bool)($proyecto->mostrar_subactividades ?? 0));
        $subsPorActividad = $mostrarSub ? \Model\Subactividad::deProyecto((int)$proyecto->id) : [];
        $cals = [];

        // Selector de partidas: todas las que tienen actividades (aunque el filtro actual no las muestre)
        $partidasSel = [];
        foreach ($todas as $a) {
            $partidasSel[(int)$a['partida_id']] = $a['partida_codigo'] . ' · ' . $a['partida'];
        }
        asort($partidasSel);

        // Lista de nodos: actividad + sus subactividades (id de la subactividad con prefijo «s» para no chocar con la actividad)
        $nodos = [];
        foreach ($todas as $a) {
            $a['tipo'] = 'actividad';
            $propias = $subsPorActividad[(int)$a['id']] ?? [];
            $a['con_sub'] = count($propias);
            $nodos[] = $a;
            foreach ($propias as $i => $s) {
                $cid = (int)($s->calendario_id ?? 0);
                $calSub = $cals[$cid] ??= new Calendario((int)$proyecto->id, $cid);
                $nodos[] = [
                    'id' => 's' . (int)$s->id,
                    'tipo' => 'subactividad',
                    'actividad_id' => (int)$a['id'],
                    'partida_id' => (int)$a['partida_id'],
                    'partida_codigo' => $a['partida_codigo'],
                    'partida' => $a['partida'],
                    'color' => $a['color'],
                    'codigo' => $a['codigo'] . '.' . ($i + 1),
                    'nombre' => (string)$s->nombre,
                    'fecha_inicio' => (string)$s->fecha_inicio,
                    'fecha_fin' => (string)$s->fecha_fin,
                    'duracion_dias' => (int)ceil($s->duracion($calSub)),
                    'hito' => $s->esHito() ? 1 : 0,
                    'fecha_fija' => (int)$s->fecha_fija,
                    'progreso' => (int)$s->progreso,
                    'status' => $s->estado(),
                    'calendario_id' => $s->calendario_id,
                    'restriccion' => $restriccionesSub[(int)$s->id] ?? null,
                    'icono' => $s->urlIcono(),
                    'con_sub' => 0,
                ];
            }
        }

        $visibles = [];
        $conRestriccion = 0;
        $totalSub = 0;
        foreach ($nodos as $a) {
            $a['id'] = $a['tipo'] === 'actividad' ? (int)$a['id'] : (string)$a['id'];
            $a['partida_id'] = (int)$a['partida_id'];
            $a['hito'] = (int)$a['hito'];
            $a['progreso'] = (int)$a['progreso'];
            if ($a['tipo'] === 'actividad') $a['restriccion'] = $restricciones[(int)$a['id']] ?? null;
            if ($partidaFiltro && $a['partida_id'] !== $partidaFiltro) continue;
            if (!in_array($a['status'], $estadosSel, true)) continue;
            if ($soloRestriccion && !$a['restriccion']) continue;
            if (!$a['fecha_inicio'] || !$a['fecha_fin']) continue;
            if ($mes !== null && ($a['fecha_fin'] < $mesInicio || $a['fecha_inicio'] > $mesFin)) continue;   // solo lo de ese mes
            if ($a['tipo'] === 'actividad') $a['icono'] = $iconos[(int)$a['id']] ?? null;   // imagen subida a la actividad
            $visibles[] = $a;
            if ($a['restriccion']) $conRestriccion++;
            if ($a['tipo'] === 'subactividad') $totalSub++;
        }

        // Partidas que quedaron con actividades visibles (con cuántas restricciones hay en ellas)
        $partidas = [];
        foreach ($visibles as $a) {
            $id = $a['partida_id'];
            if (!isset($partidas[$id])) {
                $partidas[$id] = ['id' => $id, 'codigo' => $a['partida_codigo'], 'nombre' => $a['partida'],
                    'color' => $a['color'], 'total' => 0, 'restricciones' => 0];
            }
            $partidas[$id]['total']++;
            if ($a['restriccion']) $partidas[$id]['restricciones']++;
        }

        // Rango del diagrama: el horizonte del proyecto y las actividades visibles (meses
        // completos). Así el eje sigue las fechas del proyecto aunque sus actividades estén
        // en otro periodo, y no se queda en el primer mes de actividad.
        if ($mes !== null) {
            $inicioR = $mesInicio;
            $finR = $mesFin;
            $ancla = $mesInicio;
        } else {
            $actInicio = $actFin = null;
            foreach ($visibles as $a) {
                if ($actInicio === null || $a['fecha_inicio'] < $actInicio) $actInicio = $a['fecha_inicio'];
                if ($actFin === null || $a['fecha_fin'] > $actFin) $actFin = $a['fecha_fin'];
            }
            $rango = self::rangoEje(
                $proyecto->fecha_inicio ?? null,
                $proyecto->fecha_fin ?? null,
                $actInicio,
                $actFin,
                $hoy
            );
            $inicioR = $rango['inicio'];
            $finR = $rango['fin'];
            $ancla = $rango['ancla'];
        }

        $calendario = new Calendario((int)$proyecto->id);
        $dias = [];
        for ($d = new \DateTime($inicioR); $d->format('Y-m-d') <= $finR; $d->modify('+1 day')) {
            $fecha = $d->format('Y-m-d');
            $dias[] = [
                'fecha' => $fecha, 'nro' => (int)$d->format('j'), 'mes' => (int)$d->format('n'), 'anio' => (int)$d->format('Y'),
                'dow' => (int)$d->format('N'), 'habil' => $calendario->esHabil($fecha),
            ];
        }

        return [
            'lt' => [
                'proyecto' => (int)$proyecto->id, 'inicio' => $inicioR, 'fin' => $finR,
                'ancla' => $ancla, 'hoy' => $hoy, 'dias' => $dias, 'partidas' => array_values($partidas),
                'actividades' => $visibles, 'total' => count(array_filter($visibles, fn($x) => $x['tipo'] === 'actividad')),
                'totalSub' => $totalSub, 'conRestriccion' => $conRestriccion,
                'iconos' => $iconoActivo,
            ],
            'partidasSel' => $partidasSel,
            'filtros' => ['partida' => $partidaFiltro ?: 0, 'estado' => $estado, 'restriccion' => $soloRestriccion,
                'icono' => $iconoActivo, 'estados' => $estadosSel, 'mes' => $mes, 'sub' => $mostrarSub ? 1 : 0],
        ];
    }

    /**
     * Rango del eje y fecha de anclaje de la vista.
     *
     * El eje cubre las fechas del proyecto y las de las actividades visibles (lo que quede
     * antes o después), en meses completos. El ancla es «hoy» si está dentro del proyecto;
     * si no, el extremo del proyecto más cercano. El tope de 3 años evita miles de columnas
     * en proyectos muy largos.
     *
     * @return array{inicio:string, fin:string, ancla:string}
     */
    public static function rangoEje(?string $proyInicio, ?string $proyFin, ?string $actInicio, ?string $actFin, string $hoy): array
    {
        $proyInicio = self::fechaValida($proyInicio ?? '');
        $proyFin = self::fechaValida($proyFin ?? '');
        if ($proyInicio && $proyFin && $proyFin < $proyInicio) [$proyInicio, $proyFin] = [$proyFin, $proyInicio];
        $actInicio = self::fechaValida($actInicio ?? '');
        $actFin = self::fechaValida($actFin ?? '');
        if ($actInicio && $actFin && $actFin < $actInicio) [$actInicio, $actFin] = [$actFin, $actInicio];
        $hoy = self::fechaValida($hoy) ?: date('Y-m-d');

        $inicios = array_filter([$proyInicio, $actInicio]);
        $fines = array_filter([$proyFin, $actFin]);
        $inicio = $inicios ? min($inicios) : $hoy;
        $fin = $fines ? max($fines) : $hoy;
        if ($inicio > $fin) [$inicio, $fin] = [$fin, $inicio];

        // Ancla: hoy si está dentro del proyecto; si no, el borde del proyecto más cercano.
        // Sin fechas de proyecto se recorta al rango de las actividades.
        $ancla = $hoy;
        if ($proyInicio && $hoy < $proyInicio) $ancla = $proyInicio;
        elseif ($proyFin && $hoy > $proyFin) $ancla = $proyFin;
        $ancla = max($inicio, min($fin, $ancla));

        $inicioR = date('Y-m-01', strtotime($inicio));
        $finR = date('Y-m-t', strtotime($fin));
        $maxDias = 1096;
        if ((int)((strtotime($finR) - strtotime($inicioR)) / 86400) + 1 > $maxDias) {
            $ini = max(strtotime($inicioR), strtotime($ancla) - (int)($maxDias / 2) * 86400);
            $inicioR = date('Y-m-01', $ini);
            $finR = date('Y-m-t', $ini + ($maxDias - 1) * 86400);
            $ancla = max($inicioR, min($finR, $ancla));
        }

        return ['inicio' => $inicioR, 'fin' => $finR, 'ancla' => date('Y-m-d', strtotime($ancla))];
    }

    /** Meses con actividades del proyecto: [Y-m => 'Marzo 2026'] (para elegir el mes en /exportar) */
    public static function mesesConActividades(\Model\Proyecto $proyecto): array
    {
        $MESES = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        $marcados = [];
        foreach (Dependencias::actividades((int)$proyecto->id) as $a) {
            if (!$a['fecha_inicio'] || !$a['fecha_fin']) continue;
            $ini = date('Y-m-01', strtotime($a['fecha_inicio']));
            $fin = date('Y-m-t', strtotime($a['fecha_fin']));
            for ($d = new \DateTime($ini); $d->format('Y-m') <= $fin; $d->modify('+1 month')) {
                $marcados[$d->format('Y-m')] = true;
            }
        }
        ksort($marcados);
        $res = [];
        foreach (array_keys($marcados) as $m) {
            $dt = \DateTime::createFromFormat('!Y-m', $m);
            $res[$m] = $MESES[(int)$dt->format('n')] . ' ' . $dt->format('Y');
        }
        return $res;
    }

    /**
     * Guarda las fechas de una actividad tras mover o redimensionar su barra.
     * Misma secuencia que al editar fechas en el Programa: calendario, partida,
     * materiales instalados y dependencias (modo automático).
     */
    public static function fechas()
    {
        $p = proyecto_api('gestionar');
        $proyectoId = (int)$p->id;
        $antes = self::instantaneaNodos($proyectoId);
        $origen = texto_param($_POST['origen'] ?? '') === 'lineatiempo' ? 'lineatiempo' : 'otro';
        $usuario = usuario_actual();
        $motivo = texto_param($_POST['motivo'] ?? '');
        $nota = trim(texto_param($_POST['nota'] ?? ''));
        $accionUuid = texto_param($_POST['accion_id'] ?? '');
        $monDisponible = \Classes\MonitoreoLineatiempo::disponible();
        $monEstado = $origen === 'lineatiempo' && $monDisponible ? \Classes\MonitoreoLineatiempo::estado($proyectoId) : null;
        $exigeMotivo = $monEstado && !empty($monEstado['activo']);
        if ($origen === 'lineatiempo' && $monDisponible) {
            if ($exigeMotivo && $motivo === '') {
                json_respuesta([
                    'success' => false, 'requiere_motivo' => true,
                    'error' => 'Indica por qué se movió la actividad o guarda el cambio sin motivo.',
                    'monitoreo' => $monEstado,
                ], 428);
            }
            if ($motivo !== '') {
                $errorMotivo = \Classes\MonitoreoLineatiempo::validarMotivo($motivo, $nota);
                if ($errorMotivo !== null) json_respuesta(['success' => false, 'error' => $errorMotivo], 422);
            }
        }
        $registrarEvento = $exigeMotivo && $motivo !== '' && $monDisponible;
        $finalizar = function (array $payload, string $principalClave) use ($p, $proyectoId, $antes, $origen, $monDisponible, $registrarEvento, $motivo, $nota, $usuario, $accionUuid) {
            $payload['cambios'] = self::cambiosFechas($antes, $proyectoId);
            if ($origen === 'lineatiempo' && $monDisponible) {
                if ($registrarEvento) {
                    $ev = \Classes\MonitoreoLineatiempo::registrarEvento(
                        $p, $antes, null, $principalClave, $motivo, $nota, $usuario, 'lineatiempo', $accionUuid
                    );
                    if ($ev && !empty($ev['id'])) $payload['evento_id'] = (int)$ev['id'];
                }
                $payload['monitoreo'] = \Classes\MonitoreoLineatiempo::estado($proyectoId);
            }
            json_respuesta($payload);
        };
        $subId = filter_var($_POST['subactividad_id'] ?? null, FILTER_VALIDATE_INT);

        // Subactividad: se mueve ella y se recalcula el envolvente de su actividad.
        if ($subId) {
            $sub = \Model\Subactividad::find($subId);
            $actividad = $sub ? Actividad::find((int)$sub->actividad_id) : null;
            $partida = $actividad ? Partida::find((int)$actividad->partida_id) : null;
            if (!$sub || !$actividad || !$partida || (int)$partida->proyecto_id !== (int)$p->id) {
                json_respuesta(['success' => false, 'error' => 'Subactividad no encontrada'], 404);
            }
            $ini = self::fechaValida($_POST['fecha_inicio'] ?? '');
            $fin = self::fechaValida($_POST['fecha_fin'] ?? '');
            if (!$ini || !$fin) json_respuesta(['success' => false, 'error' => 'Fechas inválidas'], 422);
            if ($fin < $ini) json_respuesta(['success' => false, 'error' => 'La fecha de fin no puede ser anterior a la de inicio'], 422);
            $calSub = new Calendario((int)$p->id, (int)($sub->calendario_id ?? 0));
            $ini = self::habilMasCercano($calSub, $ini);
            $fin = self::habilMasCercano($calSub, $fin);
            if ($fin < $ini) $fin = $ini;
            $sub->fecha_inicio = $ini;
            $sub->fecha_fin = $sub->esHito() ? $ini : $fin;
            try {
                $r = \Classes\Subactividades::guardar($sub, $actividad);
                if (!$r['ok']) json_respuesta(['success' => false, 'error' => implode(' ', $r['errores'])], 422);
                $actividad = Actividad::find((int)$actividad->id);
                $finalizar([
                    'success' => true, 'dependientes_movidas' => (int)($r['movidas'] ?? 0),
                    'fecha_inicio' => $sub->fecha_inicio, 'fecha_fin' => $sub->fecha_fin,
                    'duracion_dias' => (int)ceil($sub->duracion($calSub)),
                    'duracion_real' => $sub->duracion($calSub),
                    'actividad_fecha_inicio' => $actividad->fecha_inicio ?? null,
                    'actividad_fecha_fin' => $actividad->fecha_fin ?? null,
                ], 's' . (int)$sub->id);
            } catch (\Throwable $e) {
                json_respuesta(['success' => false, 'error' => $e->getMessage()], 500);
            }
        }

        $actividad = Actividad::find(filter_var($_POST['actividad_id'] ?? null, FILTER_VALIDATE_INT));
        $partida = $actividad ? Partida::find($actividad->partida_id) : null;
        if (!$actividad || !$partida || (int)$partida->proyecto_id !== (int)$p->id) {
            json_respuesta(['success' => false, 'error' => 'Actividad no encontrada'], 404);
        }
        $ini = self::fechaValida($_POST['fecha_inicio'] ?? '');
        $fin = self::fechaValida($_POST['fecha_fin'] ?? '');
        if (!$ini || !$fin) json_respuesta(['success' => false, 'error' => 'Fechas inválidas'], 422);
        if ($fin < $ini) json_respuesta(['success' => false, 'error' => 'La fecha de fin no puede ser anterior a la de inicio'], 422);

        $calendario = new Calendario((int)$p->id, (int)($actividad->calendario_id ?? 0));
        $ini = self::habilMasCercano($calendario, $ini);
        $fin = self::habilMasCercano($calendario, $fin);
        if ($fin < $ini) $fin = $ini;

        try {
            // Actividad con subactividades: es un resumen. Mover el cuerpo o el inicio desplaza a todas las hijas;
            // el fin se deriva del máximo de ellas.
            if ($actividad->tieneSubactividades()) {
                $r = \Classes\Subactividades::moverInicio($actividad, $ini);
                if (!empty($r['errores'])) json_respuesta(['success' => false, 'error' => implode(' ', $r['errores'])], 422);
                $actividad = Actividad::find((int)$actividad->id);
                // Fechas nuevas de las hijas para que la vista las mueva sin recargar la página
                $subs = [];
                foreach (\Model\Subactividad::deActividad((int)$actividad->id) as $s) {
                    $calSub = new Calendario((int)$p->id, (int)($s->calendario_id ?? 0));
                    $subs[] = [
                        'id' => 's' . (int)$s->id,
                        'fecha_inicio' => (string)$s->fecha_inicio,
                        'fecha_fin' => (string)$s->fecha_fin,
                        'duracion_dias' => (int)ceil($s->duracion($calSub)),
                    ];
                }
                $finalizar([
                    'success' => true, 'dependientes_movidas' => (int)($r['dependencias_movidas'] ?? 0),
                    'subactividades' => $subs,
                    'fecha_inicio' => $actividad->fecha_inicio, 'fecha_fin' => $actividad->fecha_fin,
                    'duracion_dias' => (int)$actividad->duracion_dias,
                    'duracion_real' => $calendario->calcularDuracion($actividad->fecha_inicio, $actividad->fecha_fin),
                ], 'a' . (int)$actividad->id);
            }

            $actividad->fecha_inicio = $ini;
            if ($actividad->esHito()) {
                $actividad->normalizarHito();   // un hito no tiene duración: se mueve completo
            } else {
                $actividad->fecha_fin = $fin;
                $actividad->duracion_dias = max(1, (int)ceil($calendario->calcularDuracion($ini, $fin)));
            }
            if (!$actividad->guardar()) throw new \Exception('Error al guardar');

            $partida->recalcularFechas();
            \Model\ActividadMaterial::sincronizarInstalacion((int)$partida->proyecto_id);
            $movidas = Dependencias::propagar($p);   // modo automático
            // Los materiales nunca deben tumbar el guardado de fechas (igual que en MaterialController)
            try { DependenciasMateriales::propagar($p); } catch (\Throwable $e) { error_log('Dependencias de materiales: ' . $e->getMessage()); }

            $finalizar([
                'success' => true, 'dependientes_movidas' => $movidas,
                'fecha_inicio' => $actividad->fecha_inicio, 'fecha_fin' => $actividad->fecha_fin,
                'duracion_dias' => (int)$actividad->duracion_dias,
                'duracion_real' => $calendario->calcularDuracion($actividad->fecha_inicio, $actividad->fecha_fin),
            ], 'a' . (int)$actividad->id);
        } catch (\Throwable $e) {   // \Throwable: un \Error también debe devolver JSON, no un 500 genérico
            json_respuesta(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Fechas actuales de todos los nodos del proyecto para detectar quién se movió
     * tras propagar dependencias (incluye actividades y subactividades).
     * @return array<string, array<string, mixed>>
     */
    private static function instantaneaNodos(int $proyectoId): array
    {
        try {
            return \Classes\MonitoreoLineatiempo::instantanea($proyectoId);
        } catch (\Throwable $e) {
            error_log('Lineatiempo · instantánea de nodos: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Nodos cuya fecha o duración cambió respecto a la instantánea previa.
     * El id va como lo usa la Línea de tiempo: entero para actividades y «s<id>» para subactividades.
     */
    private static function cambiosFechas(array $antes, int $proyectoId): array
    {
        $despues = self::instantaneaNodos($proyectoId);
        $out = [];
        foreach ($despues as $id => $n) {
            $a = $antes[$id] ?? null;
            if (!$a) continue;
            if ($a['fecha_inicio'] === $n['fecha_inicio'] && $a['fecha_fin'] === $n['fecha_fin'] && $a['duracion_dias'] === $n['duracion_dias']) continue;
            $esSub = str_starts_with((string)$id, 's');
            $out[] = [
                'id' => $esSub ? (string)$id : (int)substr((string)$id, 1),
                'tipo' => $esSub ? 'subactividad' : 'actividad',
                'fecha_inicio' => $n['fecha_inicio'],
                'fecha_fin' => $n['fecha_fin'],
                'duracion_dias' => $n['duracion_dias'],
            ];
        }
        return $out;
    }

    /** Restricciones activas del proyecto agrupadas por actividad: [actividad_id => ['tipos' => [], 'texto' => '']] */
    /**
     * Marca una restricción como resuelta desde la burbuja de la ⚠ de la línea de tiempo.
     * Mismas reglas que el formulario del Programa: solo quien gestiona el proyecto (el token
     * CSRF llega en la cabecera X-CSRF-Token que agrega el JS global en cada fetch).
     */
    public static function resolver()
    {
        $p = proyecto_api('gestionar');
        $restriccion = Restriccion::find(filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT));
        $actividad = $restriccion ? Actividad::find($restriccion->actividad_id) : null;
        $partida = $actividad ? Partida::find($actividad->partida_id) : null;
        if (!$restriccion || !$partida || (int)$partida->proyecto_id !== (int)$p->id) {
            json_respuesta(['success' => false, 'error' => 'Restricción no encontrada'], 404);
        }
        if ($restriccion->estado !== 'activa') {
            json_respuesta(['success' => false, 'error' => 'La restricción ya estaba resuelta'], 409);
        }
        \Classes\Restricciones::resolver($restriccion, '', usuario_actual() ?: []);
        json_respuesta(['success' => true]);
    }

    /** Iconos subidos a las actividades del proyecto: [actividad_id => ruta pública]. Vacío si la migración no está aplicada */
    private static function iconosActividades(int $proyectoId): array
    {
        $out = [];
        $pid = (int)$proyectoId;
        try {
            foreach (self::filas("SELECT a.id, a.icono FROM actividades a JOIN partidas p ON p.id = a.partida_id WHERE p.proyecto_id = $pid AND a.icono IS NOT NULL AND a.icono <> ''") as $f) {
                $out[(int)$f['id']] = '/build/img/actividades-iconos/' . basename((string)$f['icono']);
            }
        } catch (\Throwable $e) {   // migración pendiente: la línea de tiempo funciona sin iconos
        }
        return $out;
    }

    /** Mismo formato que restriccionesActivas(), a partir de los objetos del modelo */
    private static function formatoRestricciones(array $map): array
    {
        $out = [];
        foreach ($map as $id => $lista) {
            foreach ($lista as $r) {
                $tipo = (string)($r->getTipo()?->nombre ?? '');
                if ($tipo !== '' && !in_array($tipo, $out[$id]['tipos'] ?? [], true)) $out[$id]['tipos'][] = $tipo;
                $out[$id]['texto'][] = trim(implode(' · ', array_filter([$tipo, $r->codigo ?? '', self::corto($r->descripcion ?? '', 60)])));
                $out[$id]['items'][] = ['id' => (int)$r->id, 'codigo' => (string)($r->codigo ?? ''), 'tipo' => $tipo, 'descripcion' => (string)($r->descripcion ?? '')];
                $out[$id]['total'] = ($out[$id]['total'] ?? 0) + 1;
            }
        }
        return $out;
    }

    private static function restriccionesActivas(int $proyectoId): array
    {
        $out = [];
        $pid = (int)$proyectoId;
        foreach (self::filas(
            "SELECT r.id, r.actividad_id, r.codigo, r.descripcion, tr.nombre AS tipo
             FROM restricciones r
             JOIN actividades a ON a.id = r.actividad_id
             JOIN partidas p ON p.id = a.partida_id
             LEFT JOIN tipos_restriccion tr ON tr.id = r.tipo_id
             WHERE p.proyecto_id = $pid AND r.estado = 'activa' AND r.subactividad_id IS NULL
             ORDER BY r.actividad_id, r.id"
        ) as $f) {
            $id = (int)$f['actividad_id'];
            $tipo = (string)($f['tipo'] ?? '');
            if ($tipo !== '' && !in_array($tipo, $out[$id]['tipos'] ?? [], true)) $out[$id]['tipos'][] = $tipo;
            $out[$id]['texto'][] = trim(implode(' · ', array_filter([$tipo, $f['codigo'] ?? '', self::corto($f['descripcion'] ?? '', 60)])));
            // Detalle completo (con id) para la burbuja flotante de la ⚠, con su botón «Resolver»
            $out[$id]['items'][] = ['id' => (int)$f['id'], 'codigo' => (string)($f['codigo'] ?? ''), 'tipo' => $tipo, 'descripcion' => (string)($f['descripcion'] ?? '')];
            $out[$id]['total'] = ($out[$id]['total'] ?? 0) + 1;
        }
        return $out;
    }

    /** La fecha si viene en formato Y-m-d exacto; null en otro caso */
    private static function fechaValida($v): ?string
    {
        $v = trim((string)$v);
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : null;
    }

    /** Acerca la fecha al día hábil más cercano (por delante si hay empate) */
    private static function habilMasCercano(Calendario $c, string $fecha): string
    {
        if ($c->esHabil($fecha)) return $fecha;
        $adelante = new \DateTime($fecha);
        $atras = new \DateTime($fecha);
        do {
            $adelante->modify('+1 day');
        } while (!$c->esHabil($adelante->format('Y-m-d')));
        do {
            $atras->modify('-1 day');
        } while (!$c->esHabil($atras->format('Y-m-d')));
        $ts = strtotime($fecha);
        return ($adelante->getTimestamp() - $ts) <= ($ts - $atras->getTimestamp())
            ? $adelante->format('Y-m-d') : $atras->format('Y-m-d');
    }
}
