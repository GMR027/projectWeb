<?php

namespace Controllers;

use MVC\Router;
use Model\Proyecto;
use Model\Partida;
use Model\Actividad;
use Model\Restriccion;
use Model\SheetflowHoja;
use Model\Subactividad;
use Model\SubactividadHoja;
use Model\TipoRestriccion;
use Classes\Calendario;
use Classes\GanttRenderer;
use Classes\Dependencias;
use Classes\ProgramaColumnas;
use Classes\Restricciones;
use Classes\ProgramaFilas;
use Classes\ProgramaResumen;
use Classes\Cantidades;
use Classes\Conceptos;

class ProgramaController
{
    /** Vista principal: tabla de actividades + Gantt semanal */
    public static function index(Router $router)
    {
        redirigir_si_no_auth();
        $proyectoId = filter_var($_GET['proyecto'] ?? null, FILTER_VALIDATE_INT);
        if (!$proyectoId) {
            header('Location: /proyectos');
            exit;
        }
        $proyecto = Proyecto::find($proyectoId);
        if (!$proyecto) {
            header('Location: /proyectos');
            exit;
        }

        exigir_ver_proyecto($proyecto);

        $router->render('programa/index', self::datos($proyecto));
    }

    /**
     * Datos de la vista del Programa (tabla, Gantt y KPIs) según los filtros de la URL.
     * Los comparten la página completa y /api/programa/estado para no tener dos cálculos.
     */
    private static function datos(Proyecto $proyecto): array
    {
        $proyectoId = (int)$proyecto->id;

        // Mostrar subactividades: ?sub=1/0 manda; si no viene, se usa el ajuste del proyecto.
        $subParam = $_GET['sub'] ?? null;
        $mostrarSub = $subParam === '1' ? true : ($subParam === '0' ? false : (bool)($proyecto->mostrar_subactividades ?? 0));
        $gantt = new GanttRenderer($proyecto);
        $gantt->setIncluirSubactividades($mostrarSub);
        $semanas = $gantt->getSemanas();
        $todas = $gantt->getFilas();
        $calendario = new Calendario($proyectoId);

        // Filtros (GET): partida, status, prioridad, restricción, búsqueda y vista
        $filtros = [
            'partida' => filter_var($_GET['partida'] ?? null, FILTER_VALIDATE_INT) ?: 0,
            'status' => in_array($_GET['status'] ?? '', ['no_iniciada', 'en_proceso', 'completada'], true) ? $_GET['status'] : '',
            'prioridad' => in_array($_GET['prioridad'] ?? '', array_keys(Actividad::PRIORIDADES), true) ? $_GET['prioridad'] : '',
            'restriccion' => in_array($_GET['restriccion'] ?? '', ['con', 'sin'], true) ? $_GET['restriccion'] : '',
            'riesgo' => ($_GET['riesgo'] ?? '') === '1' ? '1' : '',
            'monitoreo' => ($_GET['monitoreo'] ?? '') === '1' ? '1' : '',
        ];
        $texto = mb_substr(trim(texto_param($_GET['q'] ?? '')), 0, 80);
        $vista = in_array($_GET['vista'] ?? '', ['tabla', 'gantt', 'ambos'], true) ? $_GET['vista'] : 'ambos';
        $proyecciones = [];
        $cals = [];
        foreach ($todas as $f) {
            if ($f['tipo'] !== 'actividad') continue;
            $cid = (int)($f['calendario_id'] ?? 0);
            $cal = $cals[$cid] ??= new Calendario($proyectoId, $cid);
            $rest = $f['duracion_restante'] !== null ? (float)$f['duracion_restante'] : max(0, (int)$f['duracion_dias'] * (100 - (int)$f['progreso']) / 100);
            $base = $f['fecha_inicio_real'] ?: $f['fecha_inicio'];
            $desde = max($base, date('Y-m-d'));
            $finProy = $cal->proyectarFin($rest, $desde);
            $aviso = '';
            $tipo = (string)($f['restriccion_tipo'] ?? 'ninguna');
            $limite = $f['restriccion_fecha'] ?: null;
            if ($limite) {
                if ($tipo === 'no_antes' && $base < $limite) $aviso = 'No puede iniciar antes del ' . formatear_fecha($limite, 'd/m/Y');
                elseif (in_array($tipo, ['no_despues', 'terminar_antes'], true) && $finProy && $finProy > $limite) $aviso = 'No llega a la fecha límite del ' . formatear_fecha($limite, 'd/m/Y');
            }
            $tarde = $finProy && $f['fecha_fin'] && $finProy > $f['fecha_fin'];
            $proyecciones[(int)$f['id']] = ['fin' => $finProy, 'tarde' => $tarde, 'aviso' => $aviso];
        }
        $riesgos = \Classes\Salud::riesgosActividades($proyectoId);
        $bloqueosCalidad = \Classes\Calidad::disponible() ? \Classes\Calidad::bloqueosProyecto($proyectoId) : [];
        $punchBloqueos = \Classes\Punch::partidasBloqueadas($proyectoId);
        // Campos personalizados de las actividades (Nivel, Frente…): filtran igual que los demás
        $camposCp = \Classes\CamposPersonalizados::deProyecto($proyectoId, 'actividad');
        $filtrosCp = \Classes\CamposPersonalizados::filtrosDePeticion($proyectoId, 'actividad');
        $valoresCp = $camposCp ? \Classes\CamposPersonalizados::valores($proyectoId, 'actividad') : [];
        $filas = ProgramaFilas::filtrar($todas, $filtros, $filtrosCp, $camposCp, $riesgos, $valoresCp, $texto);

        // KPIs de la cabecera: se calculan sobre TODAS las filas del proyecto (no sobre el filtro).
        $resumen = ProgramaResumen::deFilas($todas, $proyecto->getProgreso());
        $resumen['dias_restantes'] = ProgramaResumen::diasHabilesRestantes($calendario, date('Y-m-d'), $proyecto->fecha_fin);
        $resumen['meses'] = ProgramaResumen::mesesDeSemanas($semanas);
        $resumen['riesgo'] = count($riesgos);
        $resumen['punch_bloqueos'] = count($punchBloqueos);
        $resumen['calidad_bloqueos'] = count($bloqueosCalidad);
        $resumen['vista'] = $vista;

        // Programas grandes: la tabla y el Gantt se pintan por tramos (300 filas por defecto).
        // «Mostrar más» recarga con ?filas=N en vez de renderizar miles de filas de golpe.
        $limiteFilas = filter_var($_GET['filas'] ?? null, FILTER_VALIDATE_INT) ?: 300;
        $limiteFilas = max(50, min(5000, $limiteFilas));
        $totalFilas = count($filas);
        if ($totalFilas > $limiteFilas) {
            // El corte cae en una partida para no dejar actividades sin su cabecera
            $corte = $limiteFilas;
            while ($corte > 0 && ($filas[$corte - 1]['tipo'] ?? '') !== 'partida') $corte--;
            if ($corte > 0) $filas = array_slice($filas, 0, $corte);
        }

        // Dependencias de obra: solo se dibujan si el modo no está apagado
        $depFlechas = [];
        if (($proyecto->modo_dependencias ?? 'apagado') !== 'apagado') {
            $dd = Dependencias::datos($proyecto);
            $crit = [];
            foreach ($dd['actividades'] as $a) $crit[$a['id']] = $a['critica'];
            foreach ($dd['relaciones'] as $r) {
                $depFlechas[] = ['pred' => $r['pred'], 'suc' => $r['suc'], 'tipo' => $r['tipo'], 'conflicto' => $r['conflicto'], 'critica' => !empty($crit[$r['pred']]) && !empty($crit[$r['suc']])];
            }
        }

        // URL de vuelta al Programa sin el foco/aviso de la petición: es la que llevan
        // los enlaces a la ficha completa para no perder filtros, búsqueda ni vista.
        $qVolver = $_GET;
        foreach (['foco', 'cambio', 'editado', 'creado', 'eliminado', 'modal', 'nueva'] as $k) unset($qVolver[$k]);
        $volverPrograma = '/programa?' . http_build_query($qVolver);
        $contextoActividad = self::contextoActividad($todas, $filas, $proyectoId, $volverPrograma);
        // Estos bloques también viven en el hero: se calculan aquí para que el fragmento
        // de /api/programa/estado los conserve al refrescar sin recargar.
        $propuestasGuardadas = is_admin() ? \Classes\Programador::guardadas($proyectoId) : [];
        $alertasObra = [];
        try { $alertasObra = array_slice(\Classes\DatosObra::alertas($proyectoId), 0, 3); } catch (\Throwable $e) {}

        return [
            'columnas' => ProgramaColumnas::columnas($proyecto),
            'indicador' => ProgramaColumnas::indicador($proyecto),
            'vecinas' => ProgramaColumnas::vecinas($proyectoId),
            'actividadesLista' => array_map(fn($a) => $a['codigo'] . ' · ' . $a['nombre'], Dependencias::actividades($proyectoId)),
            'propuestasGuardadas' => $propuestasGuardadas,
            'pg' => $propuestasGuardadas,
            'alertasObra' => $alertasObra,
            'depFlechas' => $depFlechas,
            'partidasFiltro' => array_values(array_filter($todas, fn($f) => $f['tipo'] === 'partida')),
            'filtros' => $filtros,
            'riesgos' => $riesgos,
            'bloqueosCalidad' => $bloqueosCalidad,
            'punchBloqueos' => $punchBloqueos,
            'proyecciones' => $proyecciones,
            'hayFiltros' => (bool)array_filter($filtros) || (bool)$filtrosCp || $texto !== '',
            'camposCp' => $camposCp, 'filtrosCp' => $filtrosCp, 'valoresCp' => $valoresCp,
            'texto' => $texto,
            'vista' => $vista,
            'resumen' => $resumen,
            'titulo' => 'Programa de Obra · ' . $proyecto->codigo,
            'proyecto' => $proyecto,
            'semanas' => $semanas,
            'filas' => $filas,
            'limiteFilas' => $limiteFilas,
            'totalFilas' => $totalFilas,
            'calendario' => $calendario,
            'mostrarSub' => $mostrarSub,
            'contextoActividad' => $contextoActividad,
            'volverPrograma' => $volverPrograma,
            'puedeGestionar' => puede_gestionar_proyecto($proyecto),
            'puedeBorrar' => puede_borrar_contenido($proyecto),
            'huellaPrograma' => \Classes\Renumeracion::huella($proyectoId),
        ];
    }

    /**
     * Fragmentos HTML del Programa para refrescar la vista sin recargar la página.
     * Devuelve el hero, la barra, la tabla y el Gantt ya renderizados con los filtros
     * actuales, más los metadatos que el JS necesita (foco, semanas, dependencias).
     */
    public static function estadoAjax(Router $router)
    {
        if (!is_auth()) json_respuesta(['success' => false, 'error' => 'Tu sesión venció. Vuelve a iniciar sesión.'], 401);
        $proyecto = Proyecto::find(filter_var($_GET['proyecto'] ?? null, FILTER_VALIDATE_INT));
        if (!$proyecto || !puede_ver_proyecto($proyecto)) {
            json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        }

        $vars = self::datos($proyecto);
        $soloGantt = ($_GET['solo'] ?? '') === 'gantt';
        $html = [];
        if (!$soloGantt) {
            $html = [
                'hero' => csrf_inyectar($router->renderParcial('programa/_hero', $vars)),
                'barra' => csrf_inyectar($router->renderParcial('programa/_barra', $vars)),
            ];
        }
        // Solo se renderiza lo que la vista actual muestra (Tabla, Gantt o Ambos).
        if (!$soloGantt && ($vars['vista'] ?? 'ambos') !== 'gantt') $html['tabla'] = csrf_inyectar($router->renderParcial('programa/_tabla', $vars));
        if (($vars['vista'] ?? 'ambos') !== 'tabla') $html['gantt'] = csrf_inyectar($router->renderParcial('programa/_gantt', $vars));

        $hoy = date('Y-m-d');
        $hoyCol = 0;
        foreach (($vars['semanas'] ?? []) as $i => $sem) {
            if ($hoy >= $sem['inicio'] && $hoy <= $sem['fin']) { $hoyCol = $i + 1; break; }
        }
        $ctx = $vars['contextoActividad'] ?? null;

        json_respuesta([
            'success' => true,
            'html' => $html,
            'foco' => $ctx['foco'] ?? '',
            'focoVisible' => !empty($ctx['visible']),
            'mostrarUrl' => $ctx['mostrar_url'] ?? '',
            'totalFilas' => (int)($vars['totalFilas'] ?? 0),
            'mostrando' => count($vars['filas'] ?? []),
            'depFlechas' => $vars['depFlechas'] ?? [],
            'hoyCol' => $hoyCol,
            'resumen' => $vars['resumen'] ?? [],
            'huella' => $vars['huellaPrograma'] ?? '',
        ]);
    }

    /**
     * «Estás en…»: datos de la fila enfocada después de guardar o actualizar en línea.
     * Busca en TODAS las filas del proyecto para poder avisar cuando un filtro la oculta.
     */
    private static function contextoActividad(array $todas, array $filas, int $proyectoId, string $volverPrograma): ?array
    {
        $foco = is_string($_GET['foco'] ?? null) ? trim((string)$_GET['foco']) : '';
        if (!preg_match('/^([as])(\d+)$/', $foco, $m)) return null;
        $tipo = $m[1] === 's' ? 'subactividad' : 'actividad';
        $id = (int)$m[2];

        $nodo = null;
        foreach ($todas as $f) {
            if (($f['tipo'] ?? '') === $tipo && (int)($f['id'] ?? 0) === $id) { $nodo = $f; break; }
        }
        if (!$nodo) return null;

        $partidaId = (int)($nodo['partida_id'] ?? 0);
        $partida = null;
        foreach ($todas as $f) {
            if (($f['tipo'] ?? '') === 'partida' && (int)($f['id'] ?? 0) === $partidaId) { $partida = $f; break; }
        }

        $visible = self::indiceFoco($filas, $tipo, $id) !== null;

        $cambio = is_string($_GET['cambio'] ?? null) ? trim((string)$_GET['cambio']) : '';
        if ($cambio === '') {
            $creado = is_string($_GET['creado'] ?? null) ? $_GET['creado'] : '';
            $cambio = $creado === 'actividad' ? 'creada' : 'guardada';
        }
        $motivos = [
            'fechas' => 'Fechas actualizadas',
            'duracion' => 'Duración actualizada',
            'avance' => 'Avance actualizado',
            'subactividad' => 'Subactividad actualizada',
            'dependencia' => 'Dependencia guardada',
            'campo' => 'Campo actualizado',
            'prioridad' => 'Prioridad actualizada',
            'creada' => 'Actividad creada',
            'guardada' => 'Actividad guardada',
        ];
        $motivo = t($motivos[$cambio] ?? 'Actividad actualizada');

        $mostrar = ['proyecto' => $proyectoId, 'vista' => 'tabla', 'sub' => 1, 'foco' => $foco];
        if ($cambio !== '') $mostrar['cambio'] = $cambio;
        // Al limpiar filtros la fila puede quedar detrás del tramo renderizado (y las
        // subactividades desplazan posiciones): «Mostrar» pide el tope máximo una vez.
        if (!$visible) $mostrar['filas'] = 5000;

        $editarUrl = '/programa/actividades/editar?id=' . ($tipo === 'subactividad' ? (int)($nodo['actividad_id'] ?? 0) : $id);
        $editarUrl .= '&volver=' . rawurlencode($volverPrograma);
        if ($tipo === 'subactividad') $editarUrl .= '#subactividades';

        return [
            'foco' => $foco,
            'tipo' => $tipo,
            'id' => $id,
            'codigo' => (string)($nodo['codigo'] ?? ''),
            'nombre' => (string)($nodo['nombre'] ?? ''),
            'partida_codigo' => (string)($partida['codigo'] ?? ''),
            'partida_nombre' => (string)($partida['nombre'] ?? ''),
            'motivo' => $motivo,
            'visible' => $visible,
            'mostrar_url' => '/programa?' . http_build_query($mostrar),
            'editar_url' => $editarUrl,
        ];
    }

    /** Posición de un nodo aX/sX dentro de una lista de filas (null si no está) */
    private static function indiceFoco(array $filas, string $tipo, int $id): ?int
    {
        foreach ($filas as $i => $f) {
            if (($f['tipo'] ?? '') === $tipo && (int)($f['id'] ?? 0) === $id) return (int)$i;
        }
        return null;
    }

    // ==================== DISEÑO DEL PROGRAMA (columnas y campos, al estilo MSR) ====================
    /** Nombre del programa, columnas visibles (con nombre propio y orden) e indicador condicional */
    public static function diseno(Router $router)
    {
        $proyecto = proyecto_de_peticion(true);
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $cols = [];
            foreach ((array)($_POST['columnas'] ?? []) as $c) {
                if (is_array($c) && !empty($c['k'])) $cols[] = ['k' => (string)$c['k'], 'n' => (string)($c['n'] ?? '')];
            }
            $ind = ['campo' => (string)($_POST['indicador_campo'] ?? 'progreso'), 'reglas' => array_values(array_filter((array)($_POST['reglas'] ?? []), 'is_array'))];
            if (ProgramaColumnas::guardarDiseno((int)$proyecto->id, texto_param($_POST['programa_nombre'] ?? ''), $cols, $ind)) {
                header('Location: /programa?proyecto=' . $proyecto->id . '&diseno=1');
                exit;
            }
            $error = 'No se pudo guardar el diseño (¿falta aplicar la migración del programa?)';
        }
        $router->render('programa/diseno', [
            'titulo' => 'Diseñar programa - ' . $proyecto->nombre, 'proyecto' => $proyecto, 'error' => $error,
            'columnas' => ProgramaColumnas::paraFormulario($proyecto), 'indicador' => ProgramaColumnas::indicador($proyecto),
        ]);
    }

    /** Actividad de la petición si el usuario puede gestionar su proyecto (403 en JSON si no) */
    private static function actividadGestionable(): array
    {
        $actividad = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth()
            ? Actividad::find(filter_var($_POST['actividad_id'] ?? null, FILTER_VALIDATE_INT)) : null;
        $partida = $actividad ? Partida::find($actividad->partida_id) : null;
        $proyecto = $partida ? Proyecto::find($partida->proyecto_id) : null;
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        return [$actividad, $proyecto];
    }

    /** Activa o desactiva el recorrido automático desde la tabla del Programa */
    public static function recorridoAjax()
    {
        [$actividad, $proyecto] = self::actividadGestionable();
        $activo = !empty($_POST['activo']) && (string)$_POST['activo'] !== '0' ? 1 : 0;
        if ((int)$actividad->recorrido_automatico !== $activo) {
            $actividad->recorrido_automatico = $activo;
            if (!$actividad->guardar()) {
                json_respuesta(['success' => false, 'error' => 'No se pudo guardar el monitoreo automático'], 500);
            }
        }
        $movidas = 0;
        if ($activo) {
            try {
                $r = \Classes\RecorridoAutomatico::ejecutarAhora($proyecto, 'guardado');
                $movidas = count($r['cambios'] ?? []);
            } catch (\Throwable $e) {
                error_log('Recorrido automático: ' . $e->getMessage());
            }
        }
        json_respuesta([
            'success' => true, 'activo' => $activo, 'movidas' => $movidas,
            'mensaje' => $movidas > 0 ? 'Monitoreo automático aplicado' : ($activo ? 'Monitoreo automático activado' : 'Monitoreo automático desactivado'),
        ]);
    }

    /** Edición en línea de los campos nuevos (responsable, recuperación, libres) */
    public static function campoAjax()
    {
        $subId = filter_var($_POST['subactividad_id'] ?? null, FILTER_VALIDATE_INT);
        if ($subId) {
            $sub = Subactividad::find($subId);
            $proyecto = $sub ? Proyecto::find($sub->proyectoId()) : null;
            if (!$sub || !$proyecto || !puede_gestionar_proyecto($proyecto)) {
                json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
            }
            [$ok, $v] = ProgramaColumnas::guardarCampoSub((int)$sub->id, texto_param($_POST['campo'] ?? ''), texto_param($_POST['valor'] ?? ''));
            json_respuesta($ok ? ['success' => true, 'valor' => $v] : ['success' => false, 'error' => $v], $ok ? 200 : 422);
        }
        [$actividad, ] = self::actividadGestionable();
        [$ok, $v] = ProgramaColumnas::guardarCampo((int)$actividad->id, texto_param($_POST['campo'] ?? ''), texto_param($_POST['valor'] ?? ''));
        json_respuesta($ok ? ['success' => true, 'valor' => $v] : ['success' => false, 'error' => $v], $ok ? 200 : 422);
    }

    /** Predecesora o sucesora de una actividad (usa la tabla de dependencias: ruta crítica y modo automático la respetan) */
    public static function dependenciaAjax()
    {
        [$actividad, $proyecto] = self::actividadGestionable();
        $lado = ($_POST['lado'] ?? '') === 'suc' ? 'suc' : 'pred';
        [$ok, $msg] = ProgramaColumnas::fijarVecina($proyecto, (int)$actividad->id, $lado, (int)($_POST['valor'] ?? 0));
        if (!$ok) json_respuesta(['success' => false, 'error' => $msg], 422);
        $v = ProgramaColumnas::vecinas((int)$proyecto->id);
        $lista = $v[$lado][(int)$actividad->id] ?? [];
        json_respuesta(['success' => true, 'valor' => $lista[0] ?? 0, 'otras' => max(0, count($lista) - 1)]);
    }

    /** Renombrar una columna desde su encabezado (doble clic) */
    public static function columnaAjax()
    {
        $proyecto = proyecto_api('gestionar');
        $k = texto_param($_POST['k'] ?? '');
        $cp = ProgramaColumnas::esCp($k) ? (\Classes\CamposPersonalizados::deProyecto((int)$proyecto->id, 'actividad')[(int)substr($k, 3)] ?? null) : null;
        if (!isset(ProgramaColumnas::COLUMNAS[$k]) && !$cp) json_respuesta(['success' => false, 'error' => 'Columna no válida'], 422);
        $n = mb_substr(trim(strip_tags(texto_param($_POST['n'] ?? ''))), 0, 60);
        $ok = ProgramaColumnas::renombrar($proyecto, $k, $n);
        json_respuesta(['success' => $ok, 'nombre' => $n !== '' ? $n : ($cp['nombre'] ?? ProgramaColumnas::COLUMNAS[$k][0])], $ok ? 200 : 500);
    }

    /** Reordenar columnas (arrastrar encabezados) */
    public static function ordenAjax()
    {
        $proyecto = proyecto_api('gestionar');
        $claves = array_filter(explode(',', texto_param($_POST['orden'] ?? '')));
        json_respuesta(['success' => ProgramaColumnas::ordenar($proyecto, $claves)]);
    }

    /** Endpoint AJAX para actualizar fechas de actividad */
    public static function actualizarFechaAjax()
    {
        header('Content-Type: application/json');

        if (!is_auth()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Método no permitido']);
            exit;
        }

        $actividadId = filter_var($_POST['actividad_id'] ?? null, FILTER_VALIDATE_INT);
        $tipo = $_POST['tipo'] ?? ''; // 'inicio' o 'fin'
        $nuevaFecha = $_POST['fecha'] ?? '';

        if (!$actividadId || !$nuevaFecha || !in_array($tipo, ['inicio', 'fin'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Datos inválidos']);
            exit;
        }

        $actividad = Actividad::find($actividadId);
        if (!$actividad) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Actividad no encontrada']);
            exit;
        }

        // Validar formato de fecha
        $fecha = \DateTime::createFromFormat('Y-m-d', $nuevaFecha);
        if (!$fecha) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Formato de fecha inválido']);
            exit;
        }

        $partida = Partida::find($actividad->partida_id);
        if (!puede_gestionar_proyecto(Proyecto::find($partida->proyecto_id))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        $calendario = new Calendario((int)$partida->proyecto_id, (int)($actividad->calendario_id ?? 0));

        try {
            if ($actividad->tieneSubactividades()) {
                // La actividad es el resumen: mover el inicio desplaza a todas sus hijas;
                // el fin/duración se calcula del envolvente y no se edita a mano.
                if ($tipo === 'fin') {
                    json_respuesta(['success' => false, 'error' => 'El fin de la actividad se calcula de sus subactividades. Mueve el inicio o edita las subactividades.'], 422);
                }
                $res = \Classes\Subactividades::moverInicio($actividad, $nuevaFecha);
                if (!empty($res['errores'])) json_respuesta(['success' => false, 'error' => implode(' ', $res['errores'])], 422);
                $actividad = Actividad::find((int)$actividad->id);
                json_respuesta([
                    'success' => true, 'dependientes_movidas' => (int)($res['movidas'] ?? 0),
                    'fecha_inicio' => $actividad->fecha_inicio,
                    'fecha_fin' => $actividad->fecha_fin,
                    'duracion_dias' => (int)$actividad->duracion_dias,
                    'duracion_real' => $calendario->calcularDuracion($actividad->fecha_inicio, $actividad->fecha_fin),
                ]);
            }
            if ($actividad->esHito()) {
                // Un hito no tiene duración: cualquier fecha lo mueve completo
                $actividad->fecha_inicio = $nuevaFecha;
                $actividad->normalizarHito();
            } elseif ($tipo === 'inicio') {
                // Cambiar fecha inicio → recalcular fecha fin con la duración actual
                $actividad->fecha_inicio = $nuevaFecha;
                $actividad->fecha_fin = $calendario->calcularFechaFin($nuevaFecha, (int)$actividad->duracion_dias);
            } else {
                // Cambiar fecha fin → recalcular duración
                if ($nuevaFecha < (string)$actividad->fecha_inicio) {
                    json_respuesta(['success' => false, 'error' => 'La fecha de fin no puede ser anterior a la de inicio'], 422);
                }
                $actividad->fecha_fin = $nuevaFecha;
                $nuevaDuracion = $calendario->calcularDuracion($actividad->fecha_inicio, $nuevaFecha);
                $actividad->duracion_dias = max(1, (int)ceil($nuevaDuracion));
            }

            $resultado = $actividad->guardar();

            if ($resultado) {
                // Recalcular fechas de la partida
                $partida->recalcularFechas();
                \Model\ActividadMaterial::sincronizarInstalacion((int)$partida->proyecto_id);
                $movidas = \Classes\Dependencias::propagar(Proyecto::find($partida->proyecto_id));   // modo automático
                \Classes\DependenciasMateriales::propagar(Proyecto::find($partida->proyecto_id));

                echo json_encode([
                    'success' => true, 'dependientes_movidas' => $movidas,
                    'fecha_inicio' => $actividad->fecha_inicio,
                    'fecha_fin' => $actividad->fecha_fin,
                    'duracion_dias' => $actividad->duracion_dias,
                    'duracion_real' => $calendario->calcularDuracion($actividad->fecha_inicio, $actividad->fecha_fin)
                ]);
            } else {
                throw new \Exception('Error al guardar');
            }
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Endpoint AJAX para actualizar la duración en días hábiles de una actividad y recalcular su fin */
    public static function actualizarDuracionAjax()
    {
        header('Content-Type: application/json');

        if (!is_auth()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Método no permitido']);
            exit;
        }

        $actividadId = filter_var($_POST['actividad_id'] ?? null, FILTER_VALIDATE_INT);
        $duracion = filter_var($_POST['duracion_dias'] ?? null, FILTER_VALIDATE_INT);
        if (!$actividadId || $duracion === false || $duracion < 1 || $duracion > 3650) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'La duración debe ser un número entero entre 1 y 3650 días hábiles']);
            exit;
        }

        $actividad = Actividad::find($actividadId);
        if (!$actividad) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Actividad no encontrada']);
            exit;
        }

        $partida = Partida::find($actividad->partida_id);
        $proyecto = $partida ? Proyecto::find($partida->proyecto_id) : null;
        if (!$partida || !$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }

        if ($actividad->tieneSubactividades()) {
            json_respuesta(['success' => false, 'error' => 'La duración se calcula de sus subactividades. Edítalas en la ficha de la actividad.'], 422);
        }
        if ($actividad->esHito()) {
            json_respuesta(['success' => false, 'error' => 'Un hito no tiene duración. Quita la marca de hito desde la ficha de la actividad.'], 422);
        }

        $calendario = new Calendario((int)$proyecto->id, (int)($actividad->calendario_id ?? 0));
        $actividad->duracion_dias = $duracion;
        $actividad->fecha_fin = $calendario->calcularFechaFin($actividad->fecha_inicio, $duracion);

        try {
            $resultado = $actividad->guardar();
            if (!$resultado) throw new \Exception('Error al guardar');

            $partida->recalcularFechas();
            \Model\ActividadMaterial::sincronizarInstalacion((int)$proyecto->id);
            $movidas = \Classes\Dependencias::propagar($proyecto);
            \Classes\DependenciasMateriales::propagar($proyecto);

            echo json_encode([
                'success' => true,
                'dependientes_movidas' => $movidas,
                'fecha_inicio' => $actividad->fecha_inicio,
                'fecha_fin' => $actividad->fecha_fin,
                'duracion_dias' => (int)$actividad->duracion_dias,
                'duracion_real' => $calendario->calcularDuracion($actividad->fecha_inicio, $actividad->fecha_fin),
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Duración en días hábiles entre dos fechas, para la vista previa del modal de fechas */
    public static function duracionCalendarioAjax()
    {
        header('Content-Type: application/json');
        $proyecto = proyecto_api('ver');
        $inicio = self::fechaOpcional($_GET['inicio'] ?? null);
        $fin = self::fechaOpcional($_GET['fin'] ?? null);
        if (!$inicio || !$fin) {
            json_respuesta(['success' => false, 'error' => 'Fechas no válidas'], 422);
        }
        $calendario = new Calendario((int)$proyecto->id);
        json_respuesta([
            'success' => true,
            'dias' => round($calendario->calcularDuracion($inicio, $fin), 1),
        ]);
    }

    /** Endpoint AJAX para actualizar el % de avance de una actividad */
    public static function actualizarProgresoAjax()
    {
        header('Content-Type: application/json');
        $actividad = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth()
            ? Actividad::find(filter_var($_POST['actividad_id'] ?? null, FILTER_VALIDATE_INT)) : null;
        $partida = $actividad ? Partida::find($actividad->partida_id) : null;
        $proyecto = $partida ? Proyecto::find($partida->proyecto_id) : null;
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        $valor = $_POST['progreso'] ?? '';
        if (!is_numeric($valor)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Valor inválido']);
            exit;
        }
        if ($actividad->tieneSubactividades()) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'El avance se calcula a partir de sus subactividades. Edítalas en la actividad.']);
            exit;
        }
        $nuevo = max(0, min(100, (int)round((float)$valor)));
        // Compuerta de calidad: la inspección pendiente topa el avance y la no conformidad lo congela
        $bloqueo = \Classes\Calidad::disponible() ? \Classes\Calidad::bloqueo((int)$proyecto->id, (int)$actividad->id, (int)$actividad->progreso) : null;
        if ($bloqueo && $nuevo > (int)$bloqueo['tope']) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'error' => $bloqueo['motivo'] . ' El máximo permitido ahora es ' . (int)$bloqueo['tope'] . ' %.',
                'tope' => (int)$bloqueo['tope'],
                'url' => '/calidad?proyecto=' . (int)$proyecto->id . ($bloqueo['plan_id'] ? '&ver=' . (int)$bloqueo['plan_id'] : ''),
            ]);
            exit;
        }
        $actividad->progreso = $nuevo;
        $actividad->sincronizarStatus();
        if (!$actividad->guardar()) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Error al guardar']);
            exit;
        }
        echo json_encode(['success' => true, 'progreso' => (int)$actividad->progreso]);
        exit;
    }

    /** Endpoint AJAX para actualizar fechas de una subactividad (mueve el envolvente de su actividad) */
    public static function actualizarFechaSubactividadAjax()
    {
        // El proyecto se deduce de la propia subactividad: la tabla del Programa envía
        // solo subactividad_id, tipo y fecha (no manda «proyecto»).
        $sub = Subactividad::find(filter_var($_POST['subactividad_id'] ?? null, FILTER_VALIDATE_INT));
        $actividad = $sub ? Actividad::find((int)$sub->actividad_id) : null;
        $partida = $actividad ? Partida::find((int)$actividad->partida_id) : null;
        $proyecto = $partida ? Proyecto::find((int)$partida->proyecto_id) : null;
        if (!$sub || !$actividad || !$partida || !$proyecto) {
            json_respuesta(['success' => false, 'error' => 'Subactividad no encontrada'], 404);
        }
        if (!puede_gestionar_proyecto($proyecto)) {
            json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        }
        $tipo = ($_POST['tipo'] ?? '') === 'fin' ? 'fin' : 'inicio';
        $nueva = self::fechaOpcional($_POST['fecha'] ?? null);
        if (!$nueva) json_respuesta(['success' => false, 'error' => 'Fecha inválida'], 422);

        $cal = new Calendario((int)$proyecto->id, (int)($sub->calendario_id ?? 0));
        $nueva = self::fechaHabilMasCercana($cal, $nueva);
        if ($sub->esHito()) {
            $sub->fecha_inicio = $nueva;
            $sub->fecha_fin = $nueva;
        } elseif ($tipo === 'inicio') {
            $dur = max(1, (int)ceil($sub->duracion($cal)));
            $sub->fecha_inicio = $nueva;
            $sub->fecha_fin = $cal->calcularFechaFin($nueva, $dur);
        } else {
            if ($nueva < (string)$sub->fecha_inicio) {
                json_respuesta(['success' => false, 'error' => 'La fecha de fin no puede ser anterior a la de inicio'], 422);
            }
            $sub->fecha_fin = $nueva;
        }

        $r = \Classes\Subactividades::guardar($sub, $actividad);
        if (!$r['ok']) json_respuesta(['success' => false, 'error' => implode(' ', $r['errores'])], 422);

        $actividad = Actividad::find((int)$actividad->id);
        json_respuesta([
            'success' => true,
            'fecha_inicio' => $sub->fecha_inicio,
            'fecha_fin' => $sub->fecha_fin,
            'duracion_real' => $sub->duracion($cal),
            'actividad' => [
                'progreso' => (int)($actividad->progreso ?? 0),
                'status' => (string)($actividad->status ?? ''),
                'fecha_inicio' => $actividad->fecha_inicio ?? null,
                'fecha_fin' => $actividad->fecha_fin ?? null,
            ],
        ]);
    }

    /** Endpoint AJAX para actualizar el avance de una subactividad (recalcula el promedio de su actividad) */
    public static function actualizarProgresoSubactividadAjax()
    {
        // Igual que las fechas: el proyecto sale de la subactividad, no del POST.
        $sub = Subactividad::find(filter_var($_POST['subactividad_id'] ?? null, FILTER_VALIDATE_INT));
        $actividad = $sub ? Actividad::find((int)$sub->actividad_id) : null;
        $partida = $actividad ? Partida::find((int)$actividad->partida_id) : null;
        $proyecto = $partida ? Proyecto::find((int)$partida->proyecto_id) : null;
        if (!$sub || !$actividad || !$partida || !$proyecto) {
            json_respuesta(['success' => false, 'error' => 'Subactividad no encontrada'], 404);
        }
        if (!puede_gestionar_proyecto($proyecto)) {
            json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        }
        if (!is_numeric($_POST['progreso'] ?? null)) {
            json_respuesta(['success' => false, 'error' => 'Valor inválido'], 422);
        }
        $sub->progreso = max(0, min(100, (int)round((float)$_POST['progreso'])));
        $r = \Classes\Subactividades::guardar($sub, $actividad, ['envolvente' => false]);
        if (!$r['ok']) json_respuesta(['success' => false, 'error' => implode(' ', $r['errores'])], 422);

        $actividad = Actividad::find((int)$actividad->id);
        $bloqueo = Actividad::bloqueoCalidad();
        json_respuesta([
            'success' => true,
            'progreso' => (int)$sub->progreso,
            'status' => (string)$sub->estado(),
            'actividad_progreso' => (int)($actividad->progreso ?? 0),
            'actividad_status' => (string)($actividad->status ?? ''),
            'bloqueo' => $bloqueo,
        ]);
    }

    /** Endpoint AJAX para cambiar la prioridad de una subactividad (solo ese dato) */
    public static function actualizarPrioridadSubactividadAjax()
    {
        $sub = Subactividad::find(filter_var($_POST['subactividad_id'] ?? null, FILTER_VALIDATE_INT));
        $actividad = $sub ? Actividad::find((int)$sub->actividad_id) : null;
        $partida = $actividad ? Partida::find((int)$actividad->partida_id) : null;
        $proyecto = $partida ? Proyecto::find((int)$partida->proyecto_id) : null;
        if (!$sub || !$actividad || !$proyecto || !puede_gestionar_proyecto($proyecto)) {
            json_respuesta(['success' => false, 'error' => 'Subactividad no encontrada o sin permiso'], 403);
        }
        $prioridad = texto_param($_POST['prioridad'] ?? '');
        if (!in_array($prioridad, Subactividad::PRIORIDADES, true)) {
            json_respuesta(['success' => false, 'error' => 'Prioridad no válida'], 422);
        }
        $sub->prioridad = $prioridad;
        if (!$sub->guardar()) {
            json_respuesta(['success' => false, 'error' => 'No se pudo guardar la prioridad'], 500);
        }
        // La prioridad también vive en la tabla vinculada de SheetFlow, si existe.
        try { \Model\SubactividadHoja::reflejar($actividad); } catch (\Throwable $e) { error_log('Prioridad de subactividad · SheetFlow: ' . $e->getMessage()); }
        json_respuesta(['success' => true, 'prioridad' => $sub->prioridad]);
    }

    /** Día hábil más cercano (hacia delante si hay empate) */
    private static function fechaHabilMasCercana(Calendario $cal, string $fecha): string
    {
        if ($cal->esHabil($fecha)) return $fecha;
        $adelante = new \DateTime($fecha);
        $atras = new \DateTime($fecha);
        for ($i = 0; $i < 400; $i++) {
            $adelante->modify('+1 day');
            if ($cal->esHabil($adelante->format('Y-m-d'))) return $adelante->format('Y-m-d');
            $atras->modify('-1 day');
            if ($cal->esHabil($atras->format('Y-m-d'))) return $atras->format('Y-m-d');
        }
        return $fecha;
    }

    // ==================== IMPORTAR XML / POD ====================
    public static function importar(Router $router)
    {
        $proyecto = proyecto_de_peticion(true);
        $vista = ['titulo' => 'Importar programa - ' . $proyecto->nombre, 'proyecto' => $proyecto, 'previa' => null];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $f = $_FILES['archivo'] ?? null;
            $ext = $f ? strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) : '';
            if (!$f || empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name']) || !in_array($ext, ['xml', 'pod'], true) || $f['size'] > 30 * 1024 * 1024) {
                Proyecto::setAlerta('error', 'Sube un archivo .xml o .pod de máximo 30 MB');
            } else {
                try {
                    @set_time_limit(120);
                    $vista['previa'] = \Classes\ProgramaImportador::analizar($f['tmp_name'], (int)$proyecto->id);
                } catch (\Throwable $e) {
                    Proyecto::setAlerta('error', 'No se pudo leer el archivo: ' . $e->getMessage());
                }
            }
        }
        $vista['alertas'] = Proyecto::getAlertas();
        $router->render('programa/importar', $vista);
    }

    public static function confirmarImportacion()
    {
        $proyecto = proyecto_de_peticion(true);
        try {
            // Importación masiva: el resumen de lo importado basta; fila por fila llenaría el historial de cambios
            $r = \Classes\HistorialCambios::silenciar(fn() => \Classes\ProgramaImportador::aplicar($_POST['token'] ?? '', $proyecto));
            header('Location: /programa?proyecto=' . $proyecto->id . '&importado=' . $r['actividades'] . '&partidas=' . $r['partidas'] . '&subactividades=' . ($r['subactividades'] ?? 0));
        } catch (\Throwable $e) {
            header('Location: /programa/importar?proyecto=' . $proyecto->id . '&error=' . urlencode($e->getMessage()));
        }
        exit;
    }

    public static function cancelarImportacion()
    {
        $proyecto = proyecto_de_peticion(true);
        \Classes\ProgramaImportador::limpiar($_POST['token'] ?? '');
        header('Location: /programa/importar?proyecto=' . $proyecto->id);
        exit;
    }

    // ==================== IMPORTAR PRIMAVERA P6 ====================
    public static function importarP6(Router $router)
    {
        $proyecto = proyecto_de_peticion(true);
        $vista = ['titulo' => 'Importar Primavera P6 - ' . $proyecto->nombre, 'proyecto' => $proyecto, 'previa' => null];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $f = $_FILES['archivo'] ?? null;
            $ext = $f ? strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) : '';
            if (!$f || empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name']) || !in_array($ext, ['xml', 'xer'], true) || $f['size'] > \Classes\P6Importador::MAX_BYTES) {
                Proyecto::setAlerta('error', 'Sube un archivo .xml o .xer de Primavera P6 de máximo 30 MB');
            } else {
                try {
                    @set_time_limit(150);
                    $vista['previa'] = \Classes\P6Importador::analizar($f['tmp_name'], (int)$proyecto->id, $_POST);
                } catch (\Throwable $e) {
                    Proyecto::setAlerta('error', 'No se pudo leer el archivo: ' . $e->getMessage());
                }
            }
        }
        $vista['alertas'] = Proyecto::getAlertas();
        $router->render('programa/importar-p6', $vista);
    }

    public static function confirmarImportacionP6()
    {
        $proyecto = proyecto_de_peticion(true);
        try {
            $r = \Classes\HistorialCambios::silenciar(fn() => \Classes\P6Importador::aplicar($_POST['token'] ?? '', $proyecto));
            header('Location: /programa?proyecto=' . $proyecto->id . '&importado=' . $r['actividades'] . '&partidas=' . $r['partidas'] . '&dependencias=' . $r['dependencias']);
        } catch (\Throwable $e) {
            header('Location: /programa/importar/p6?proyecto=' . $proyecto->id . '&error=' . urlencode($e->getMessage()));
        }
        exit;
    }

    public static function cancelarImportacionP6()
    {
        $proyecto = proyecto_de_peticion(true);
        \Classes\P6Importador::limpiar($_POST['token'] ?? '');
        header('Location: /programa/importar/p6?proyecto=' . $proyecto->id);
        exit;
    }

    // ==================== PARTIDAS ====================
    /** Reordenar y renumerar partidas y actividades (web y app de escritorio) */
    public static function ordenar(Router $router)
    {
        redirigir_si_no_auth();
        $proyecto = Proyecto::find(filter_var($_GET['proyecto'] ?? null, FILTER_VALIDATE_INT));
        if (!$proyecto) {
            header('Location: /proyectos');
            exit;
        }
        exigir_gestionar_proyecto($proyecto);
        $router->render('programa/ordenar', [
            'titulo' => 'Ordenar y renumerar', 'proyecto' => $proyecto,
            'estructura' => \Classes\Renumeracion::estructura((int)$proyecto->id),
            'deshacer' => \Classes\Renumeracion::ultimaDeshacible((int)$proyecto->id),
        ]);
    }

    /** Detalle de una partida o actividad para decidir antes de moverla (JSON) */
    public static function detalleOrden()
    {
        redirigir_si_no_auth();
        header('Content-Type: application/json');
        $proyecto = Proyecto::find(filter_var($_GET['proyecto'] ?? null, FILTER_VALIDATE_INT));
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        $tipo = ($_GET['tipo'] ?? '') === 'partida' ? 'partida' : 'actividad';
        $d = \Classes\Renumeracion::detalle((int)$proyecto->id, $tipo, (int)($_GET['id'] ?? 0));
        echo json_encode($d ? ['success' => true] + $d : ['success' => false, 'error' => 'No se encontró'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function deshacerOrden()
    {
        redirigir_si_no_auth();
        header('Content-Type: application/json');
        $proyecto = Proyecto::find(filter_var($_POST['proyecto'] ?? null, FILTER_VALIDATE_INT));
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        exigir_eliminar_contenido($proyecto, true);   // deshacer la renumeración la hace el dueño, no un colaborador
        $error = \Classes\Renumeracion::deshacer((int)$proyecto->id, (int)($_POST['id'] ?? 0));
        if ($error !== '') http_response_code(409);
        echo json_encode($error === '' ? ['success' => true] : ['success' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function guardarOrden()
    {
        redirigir_si_no_auth();
        header('Content-Type: application/json');
        $proyecto = Proyecto::find(filter_var($_POST['proyecto'] ?? null, FILTER_VALIDATE_INT));
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        $orden = json_decode(texto_param($_POST['orden'] ?? ''), true);
        $error = is_array($orden) ? \Classes\Renumeracion::validar((int)$proyecto->id, $orden) : 'Orden no válido';
        if ($error !== '') {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $r = \Classes\Renumeracion::aplicar((int)$proyecto->id, $orden, !empty($_POST['renumerar']));
        echo json_encode(['success' => true] + $r);
        exit;
    }

    /** Reordena arrastrando una partida, actividad o subactividad en el Programa (AJAX, sin recargar) */
    public static function moverNodoAjax()
    {
        if (!is_auth()) json_respuesta(['success' => false, 'error' => 'Tu sesión venció. Vuelve a iniciar sesión.'], 401);
        $proyecto = Proyecto::find(filter_var($_POST['proyecto'] ?? null, FILTER_VALIDATE_INT));
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        }
        $r = \Classes\Renumeracion::mover(
            (int)$proyecto->id,
            texto_param($_POST['huella'] ?? ''),
            texto_param($_POST['tipo'] ?? ''),
            (int)filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT),
            texto_param($_POST['destino_tipo'] ?? ''),
            (int)filter_var($_POST['destino_id'] ?? 0, FILTER_VALIDATE_INT),
            texto_param($_POST['posicion'] ?? 'despues')
        );
        if (is_string($r)) {
            json_respuesta(['success' => false, 'error' => $r, 'huella' => \Classes\Renumeracion::huella((int)$proyecto->id)], 409);
        }
        json_respuesta(['success' => true] + $r);
    }

    public static function crearPartida(Router $router)
    {
        redirigir_si_no_auth();
        $proyectoId = filter_var($_GET['proyecto'] ?? null, FILTER_VALIDATE_INT);
        $proyecto = Proyecto::find($proyectoId);
        if (!$proyecto) {
            header('Location: /proyectos');
            exit;
        }
        exigir_gestionar_proyecto($proyecto);

        $alertas = [];
        $partida = new Partida(['proyecto_id' => $proyectoId]);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $partida->sincronizar($_POST);
            $partida->id = null;
            $partida->proyecto_id = $proyectoId;
            $alertas = $partida->validar();

            if (empty($alertas)) {
                // Validar código único en el proyecto
                $existe = Partida::whereAll('proyecto_id', $proyectoId);
                foreach ($existe as $p) {
                    if ($p->codigo === $partida->codigo) {
                        Partida::setAlerta('error', 'El código ya existe en este proyecto');
                        break;
                    }
                }
                $alertas = Partida::getAlertas();
            }

            if (empty($alertas)) {
                $resultado = $partida->guardar();
                if ($resultado['resultado']) {
                    terminar_guardado('/programa?proyecto=' . $proyectoId . '&creado=partida&foco=p' . (int)$resultado['id'], 'partida-guardada');
                }
            }
        }

        $router->render('programa/crear-partida', [
            'titulo' => 'Nueva Partida',
            'proyecto' => $proyecto,
            'partida' => $partida,
            'alertas' => $alertas
        ]);
    }

    public static function editarPartida(Router $router)
    {
        redirigir_si_no_auth();
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $partida = Partida::find($id);
        if (!$partida) {
            header('Location: /proyectos');
            exit;
        }
        $proyecto = Proyecto::find($partida->proyecto_id);
        exigir_gestionar_proyecto($proyecto);
        $alertas = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $partida->sincronizar($_POST);
            $partida->id = $id;
            $partida->proyecto_id = $proyecto->id;
            $alertas = $partida->validar();
            if (empty($alertas)) {
                if ($partida->guardar()) {
                    terminar_guardado('/programa?proyecto=' . $proyecto->id . '&editado=partida&foco=p' . (int)$partida->id, 'partida-guardada');
                }
            }
        }

        $router->render('programa/editar-partida', [
            'titulo' => 'Editar Partida',
            'proyecto' => $proyecto,
            'partida' => $partida,
            'alertas' => $alertas
        ]);
    }

    public static function eliminarPartida()
    {
        redirigir_si_no_auth();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $partida = Partida::find($id);
            if ($partida) {
                $proyectoId = $partida->proyecto_id;
                $proyecto = Proyecto::find($proyectoId);
                exigir_gestionar_proyecto($proyecto);
                if (!puede_borrar_contenido($proyecto)) {
                    header('Location: /programa?proyecto=' . $proyectoId . '&error=' . urlencode('Solo el dueño o el administrador pueden eliminar partidas.'));
                    exit;
                }
                $partida->eliminarConActividades();
                header('Location: /programa?proyecto=' . $proyectoId . '&eliminado=partida');
                exit;
            }
            header('Location: /proyectos');
            exit;
        }
    }

    /** Elimina varias partidas y/o actividades a la vez («p12», «a34»); todas deben ser del mismo proyecto */
    public static function eliminarVarias()
    {
        redirigir_si_no_auth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /proyectos');
            exit;
        }
        $proyectoId = filter_var($_POST['proyecto'] ?? null, FILTER_VALIDATE_INT);
        $proyecto = $proyectoId ? Proyecto::find($proyectoId) : null;
        if (!$proyecto) {
            header('Location: /proyectos');
            exit;
        }
        exigir_gestionar_proyecto($proyecto);
        if (!puede_borrar_contenido($proyecto)) {
            header('Location: /programa?proyecto=' . $proyectoId . '&error=' . urlencode('Solo el dueño o el administrador pueden eliminar partidas o actividades.'));
            exit;
        }

        $partidas = $actividades = [];
        foreach ((array)($_POST['sel'] ?? []) as $ref) {
            if (preg_match('/^([pa])(\d+)$/', (string)$ref, $m)) {
                if ($m[1] === 'p') $partidas[(int)$m[2]] = true; else $actividades[(int)$m[2]] = true;
            }
        }

        $nPartidas = $nActividades = 0;
        $tocadas = [];
        foreach (array_keys($partidas) as $id) {
            $partida = Partida::find($id);
            if ($partida && (int)$partida->proyecto_id === (int)$proyectoId) {
                $partida->eliminarConActividades();
                $nPartidas++;
            }
        }
        foreach (array_keys($actividades) as $id) {
            $actividad = Actividad::find($id);   // ya no existe si su partida se eliminó arriba
            $partida = $actividad ? Partida::find($actividad->partida_id) : null;
            if ($partida && (int)$partida->proyecto_id === (int)$proyectoId) {
                $actividad->eliminar();
                $tocadas[(int)$partida->id] = $partida;
                $nActividades++;
            }
        }
        foreach ($tocadas as $partida) {
            $partida->recalcularFechas();
        }
        if ($nPartidas || $nActividades) {
            \Model\ActividadMaterial::sincronizarInstalacion((int)$proyectoId);
        }
        header('Location: /programa?proyecto=' . $proyectoId . '&eliminado=varias&p=' . $nPartidas . '&a=' . $nActividades);
        exit;
    }

    // ==================== ACTIVIDADES ====================
    /** Catálogo para el selector de materiales de la actividad (con estado de compra/entrega) */
    private static function catalogoMateriales(int $proyectoId): array
    {
        return array_map(fn($m) => [
            'id' => (int)$m->id, 'nombre' => $m->nombre, 'ref' => $m->referencia, 'esp' => $m->especialidad, 'img' => $m->imagen,
            'cant' => $m->cantidad !== null ? rtrim(rtrim((string)$m->cantidad, '0'), '.') . ($m->unidad ? ' ' . $m->unidad : '') : '',
            'estado' => $m->entregado() ? 'entregado' : ($m->compra === 'comprado' ? 'comprado' : 'pendiente'),
        ], \Model\Material::deProyecto($proyectoId));
    }

    /** Guarda los materiales de la actividad si el formulario trae «Gestionar materiales» y refresca la instalación del MSR */
    private static function guardarMaterialesActividad(int $actividadId, int $proyectoId): void
    {
        if (!empty($_POST['sin_material'])) {
            // Una actividad que no requiere material no conserva vínculos
            \Model\ActividadMaterial::guardarDeActividad($actividadId, $proyectoId, []);
        } elseif (!empty($_POST['gestionar_materiales'])) {
            $roles = [];
            foreach ((array)($_POST['roles'] ?? []) as $mid => $rol) {
                if (in_array($rol, ['instala', 'consume'], true)) $roles[(int)$mid] = $rol;
            }
            \Model\ActividadMaterial::guardarDeActividad($actividadId, $proyectoId, (array)($_POST['materiales'] ?? []), $roles);
        }
        \Model\ActividadMaterial::sincronizarInstalacion($proyectoId);
        \Classes\Normativa::guardarManuales('actividad', $actividadId, $proyectoId, $_POST);   // normativa capturada a mano en el formulario
    }

    /** ¿El formulario trae una imagen nueva válida en el input «icono»? */
    private static function hayIconoSubido(): bool
    {
        return !empty($_FILES['icono']['tmp_name'])
            && (int)($_FILES['icono']['error'] ?? UPLOAD_ERR_OK) === UPLOAD_ERR_OK
            && is_uploaded_file($_FILES['icono']['tmp_name']);
    }

    /**
     * Valida el material elegido como icono (campo icono_material_id). Solo aplica si no se subió un
     * archivo nuevo ni se está quitando el icono actual. Devuelve el material o null; si no es válido deja $error.
     */
    private static function materialIconoDesdePost(int $proyectoId, ?string &$error = null): ?\Model\Material
    {
        $error = null;
        if (self::hayIconoSubido() || !empty($_POST['quitar_icono'])) return null;
        $id = filter_var($_POST['icono_material_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) return null;
        $material = \Model\Material::find((int)$id);
        if (!$material || (int)$material->proyecto_id !== $proyectoId) {
            $error = 'El material elegido no pertenece a este proyecto.';
            return null;
        }
        if (empty($material->imagen)) {
            $error = 'El material elegido no tiene imagen. Elige otro o sube una imagen.';
            return null;
        }
        if (!\Classes\Imagenes::ruta((string)$material->imagen)) {
            $error = 'La imagen del material elegido ya no está disponible.';
            return null;
        }
        return $material;
    }

    /** Aplica al guardar el icono enviado (quitar, archivo nuevo o foto de un material del catálogo) */
    private static function aplicarIconoActividad(int $actividadId, ?string $anterior, ?\Model\Material $material): void
    {
        if (!empty($_POST['quitar_icono'])) {
            Actividad::quitarIcono($actividadId, $anterior);
            return;
        }
        if (self::hayIconoSubido()) {
            Actividad::subirIcono($actividadId, $anterior);
            return;
        }
        if ($material) {
            Actividad::usarIconoDeMaterial($actividadId, $anterior, (string)$material->imagen);
        }
    }

    public static function crearActividad(Router $router)
    {
        redirigir_si_no_auth();
        $proyectoId = filter_var($_GET['proyecto'] ?? null, FILTER_VALIDATE_INT);
        $proyecto = Proyecto::find($proyectoId);
        if (!$proyecto) {
            header('Location: /proyectos');
            exit;
        }
        exigir_gestionar_proyecto($proyecto);
        $volver = volver_programa_valido($_GET['volver'] ?? ($_POST['volver'] ?? ''), (int)$proyecto->id);
        $partidas = $proyecto->getPartidas();
        $partidaIdSeleccionada = filter_var($_GET['partida'] ?? null, FILTER_VALIDATE_INT) ?: null;

        $alertas = [];
        $actividad = new Actividad();
        $calendario = new Calendario($proyectoId);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $actividad->sincronizar($_POST);
            $actividad->hito = !empty($_POST['hito']) ? 1 : 0;   // casilla: sin marcar no viaja en el POST
            $actividad->sin_material = !empty($_POST['sin_material']) ? 1 : 0;
            $actividad->id = null;
            self::normalizarFechasActividad($actividad);
            $actividad->calendario_id = self::calendarioValido($proyectoId, (int)($actividad->calendario_id ?? 0));
            $actividad->frente_id = self::frenteValido($proyectoId, (int)($actividad->frente_id ?? 0));
            $calendario = new Calendario($proyectoId, (int)($actividad->calendario_id ?? 0));
            $camposCp = \Classes\CamposPersonalizados::deProyecto((int)$proyectoId, 'actividad');
            $cp = \Classes\CamposPersonalizados::desdePost($camposCp, $_POST['cp'] ?? []);
            $alertas = $actividad->validar();
            if ($cp['errores']) $alertas['error'] = array_merge($alertas['error'] ?? [], $cp['errores']);
            $iconoMaterialError = null;
            $iconoMaterial = self::materialIconoDesdePost((int)$proyecto->id, $iconoMaterialError);
            if ($iconoMaterialError) $alertas['error'][] = $iconoMaterialError;
            // La partida elegida debe pertenecer a este proyecto
            $partidaElegida = Partida::find($actividad->partida_id);
            if (!$partidaElegida || (int)$partidaElegida->proyecto_id !== (int)$proyecto->id) {
                header('Location: /proyectos');
                exit;
            }

            if (empty($alertas)) {
                // Calcular fecha_fin con calendario
                $actividad->fecha_fin = $actividad->esHito() ? $actividad->fecha_inicio : $calendario->calcularFechaFin(
                    $actividad->fecha_inicio,
                    (int)$actividad->duracion_dias
                );
                $actividad->normalizarHito();
                $actividad->sincronizarStatus();

                $resultado = $actividad->guardar();
                if ($resultado['resultado']) {
                    // Icono del formulario: archivo subido o foto de un material del catálogo (queda en public/build/img/actividades-iconos/)
                    self::aplicarIconoActividad((int)$resultado['id'], null, $iconoMaterial);
                    \Classes\CamposPersonalizados::escribirValores((int)$proyectoId, 'actividad', (int)$resultado['id'], $cp['valores']);
                    // Recalcular fechas de partida
                    $partida = Partida::find($actividad->partida_id);
                    $partida->recalcularFechas();
                    Cantidades::recalcularPartida((int)$proyectoId, (int)$partida->id);   // una actividad nueva sin valuar puede volver manual la partida
                    self::guardarMaterialesActividad((int)$resultado['id'], (int)$proyectoId);
                    \Classes\DependenciasMateriales::propagar($proyecto);
                    try { \Classes\RecorridoAutomatico::ejecutarAhora($proyecto, 'guardado'); } catch (\Throwable $e) { error_log('Recorrido automático: ' . $e->getMessage()); }
                    $destino = es_modal()
                        ? '/programa?proyecto=' . $proyectoId . '&creado=actividad&foco=a' . (int)$resultado['id']
                        : '/programa/actividades/editar?id=' . (int)$resultado['id'] . '&nueva=1'
                            . ($volver !== '' ? '&volver=' . rawurlencode($volver) : '');
                    terminar_guardado($destino);
                }
            }
        }

        // Fecha recomendada: día hábil siguiente al fin de la última actividad (de la partida; si no tiene, del proyecto)
        $finProyecto = null;
        $sugeridas = [];
        $finPartida = [];
        foreach ($proyecto->getPartidasConActividades() as $bloque) {
            $fin = null;
            foreach ($bloque['actividades'] as $a) if ($a->fecha_fin && (!$fin || $a->fecha_fin > $fin)) $fin = $a->fecha_fin;
            $finPartida[(int)$bloque['partida']->id] = $fin;
            if ($fin && (!$finProyecto || $fin > $finProyecto)) $finProyecto = $fin;
        }
        foreach ($partidas as $p) {
            $fin = $finPartida[$p->id] ?: $finProyecto;
            $d = new \DateTime($fin ?: ($p->fecha_inicio ?: $proyecto->fecha_inicio));
            if ($fin) {
                do { $d->modify('+1 day'); } while (!$calendario->esHabil($d->format('Y-m-d')) && $d->format('Y') < 2100);
            }
            $sugeridas[$p->id] = $d->format('Y-m-d');
        }
        if (empty($actividad->fecha_inicio)) {
            $sel = $partidaIdSeleccionada ?: ($partidas[0]->id ?? null);
            $actividad->fecha_inicio = $sugeridas[$sel] ?? ($finProyecto ? max($sugeridas) : $proyecto->fecha_inicio);
        }

        $router->render('programa/crear-actividad', [
            'sugeridas' => $sugeridas,
            'titulo' => 'Nueva Actividad',
            'proyecto' => $proyecto,
            'partidas' => $partidas,
            'partidaIdSeleccionada' => $partidaIdSeleccionada,
            'actividad' => $actividad,
            'alertas' => $alertas,
            'volver' => $volver,
            'catalogo' => self::catalogoMateriales((int)$proyectoId),
            'seleccion' => !empty($_POST['gestionar_materiales'])
                ? array_map('intval', (array)($_POST['materiales'] ?? [])) : [],
            'roles' => $_SERVER['REQUEST_METHOD'] === 'POST' ? (array)($_POST['roles'] ?? []) : [],
            'gestionarMateriales' => !empty($_POST['gestionar_materiales']),
            'calendarios' => \Classes\Calendarios::disponible() ? \Classes\Calendarios::opciones((int)$proyectoId) : [],
            'frentes' => \Classes\LineaBalance::disponible() ? \Classes\LineaBalance::frentes((int)$proyectoId) : [],
        ]);
    }

    private static function normalizarFechasActividad(Actividad $a): void
    {
        foreach (['fecha_inicio_real', 'fecha_fin_real', 'restriccion_fecha'] as $c) if ((string)$a->$c === '') $a->$c = null;
        if ((string)$a->duracion_restante === '') $a->duracion_restante = null;
        if (!isset(['ninguna' => 1, 'no_antes' => 1, 'no_despues' => 1, 'terminar_antes' => 1][$a->restriccion_tipo ?? ''])) $a->restriccion_tipo = 'ninguna';
    }

    private static function calendarioValido(int $pid, int $calendarioId): ?int
    {
        if (!$calendarioId) return null;
        return \Classes\Calendarios::disponible() && \Classes\Calendarios::calendario($pid, $calendarioId) ? $calendarioId : null;
    }

    private static function frenteValido(int $pid, int $frenteId): ?int
    {
        if (!$frenteId) return null;
        return \Classes\LineaBalance::disponible() && \Classes\LineaBalance::frentes($pid) && in_array($frenteId, array_map(fn($f) => (int)$f['id'], \Classes\LineaBalance::frentes($pid)), true) ? $frenteId : null;
    }

    /** Primera y última fecha con parte diario para una actividad (sugerencia de fechas reales) */
    private static function fechasRealesSugeridas(int $pid, int $actividadId): array
    {
        $r = $GLOBALS['db']->query("SELECT MIN(rd.fecha) ini, MAX(rd.fecha) fin
            FROM reporte_personal rp JOIN reportes_diarios rd ON rd.id = rp.reporte_id
            WHERE rd.proyecto_id = $pid AND rp.actividad_id = $actividadId")->fetch_assoc();
        return ['inicio' => $r['ini'] ?? null, 'fin' => $r['fin'] ?? null];
    }

    /** Prefijo de los códigos de las actividades de una partida: «3.0» → «3» */
    private static function prefijoPartida(Partida $partida): string
    {
        return preg_replace('/\.0+$/', '', (string)$partida->codigo);
    }

    /** Alta rápida desde la tabla del programa: solo nombre (y, si se quiere, inicio y duración); el código sigue al de la última actividad de la partida */
    public static function actividadRapida()
    {
        redirigir_si_no_auth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /proyectos');
            exit;
        }
        $partida = Partida::find(filter_var($_POST['partida'] ?? null, FILTER_VALIDATE_INT));
        if (!$partida) {
            header('Location: /proyectos');
            exit;
        }
        $proyectoId = (int)$partida->proyecto_id;
        $proyecto = Proyecto::find($proyectoId);
        exigir_gestionar_proyecto($proyecto);
        $volver = '/programa?proyecto=' . $proyectoId;

        $r = self::guardarActividadRapida($partida, $_POST, $proyecto);
        if (!$r['ok']) {
            header('Location: ' . $volver . '&error=' . urlencode($r['error']));
            exit;
        }
        header('Location: ' . $volver . '&creado=actividad&foco=a' . (int)$r['id']);
        exit;
    }

    /** Alta rápida por AJAX: misma validación y recálculos que el POST normal, sin recargar */
    public static function actividadRapidaAjax()
    {
        if (!is_auth()) json_respuesta(['success' => false, 'error' => 'Tu sesión venció. Vuelve a iniciar sesión.'], 401);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_respuesta(['success' => false, 'error' => 'Método no permitido'], 405);
        $partida = Partida::find(filter_var($_POST['partida'] ?? null, FILTER_VALIDATE_INT));
        $proyecto = $partida ? Proyecto::find((int)$partida->proyecto_id) : null;
        if (!$partida || !$proyecto) json_respuesta(['success' => false, 'error' => 'Partida no encontrada'], 404);
        if (!puede_gestionar_proyecto($proyecto)) json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);

        $r = self::guardarActividadRapida($partida, $_POST, $proyecto);
        if (!$r['ok']) json_respuesta(['success' => false, 'error' => $r['error']], 422);
        json_respuesta(['success' => true, 'id' => (int)$r['id'], 'codigo' => $r['codigo']]);
    }

    /**
     * Crea la actividad del alta rápida y deja listas fechas, materiales y dependencias.
     * Devuelve ['ok'=>true,'id'=>…,'codigo'=>…] o ['ok'=>false,'error'=>…].
     */
    private static function guardarActividadRapida(Partida $partida, array $post, Proyecto $proyecto): array
    {
        $proyectoId = (int)$proyecto->id;
        $nombre = trim(texto_param($post['nombre'] ?? ''));
        if ($nombre === '') return ['ok' => false, 'error' => 'Escribe el nombre de la actividad.'];

        $existentes = $partida->getActividades();
        $calendario = new Calendario($proyectoId);
        $inicio = texto_param($post['fecha_inicio'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio)) {
            // Sin fecha: el día hábil siguiente a la última actividad de la partida (o el inicio de la partida / del proyecto)
            $finMax = null;
            foreach ($existentes as $a) if ($a->fecha_fin && (!$finMax || $a->fecha_fin > $finMax)) $finMax = $a->fecha_fin;
            $d = new \DateTime($finMax ?: ($partida->fecha_inicio ?: $proyecto->fecha_inicio));
            if ($finMax) {
                do { $d->modify('+1 day'); } while (!$calendario->esHabil($d->format('Y-m-d')) && $d->format('Y') < 2100);
            }
            $inicio = $d->format('Y-m-d');
        }
        $duracion = max(1, min(3650, (int)($post['duracion_dias'] ?? 1)));

        // Código = prefijo de la partida + siguiente número libre; orden = al final de la partida
        $usados = array_flip(array_map(fn($a) => $a->codigo, $existentes));
        $prefijo = self::prefijoPartida($partida);
        $n = count($existentes) + 1;
        while (isset($usados[$prefijo . '.' . $n])) $n++;
        $orden = 1;
        foreach ($existentes as $a) $orden = max($orden, (int)$a->orden + 1);

        $actividad = new Actividad([
            'partida_id' => $partida->id, 'codigo' => $prefijo . '.' . $n, 'nombre' => mb_substr($nombre, 0, 200),
            'fecha_inicio' => $inicio, 'duracion_dias' => $duracion, 'orden' => $orden,
        ]);
        $actividad->fecha_fin = $calendario->calcularFechaFin($inicio, $duracion);
        $avance = $post['progreso'] ?? '';
        $actividad->progreso = is_numeric($avance) ? max(0, min(100, (int)round((float)$avance))) : 0;
        $actividad->sincronizarStatus();
        $r = $actividad->guardar();
        if (!$r || empty($r['resultado'])) return ['ok' => false, 'error' => 'No se pudo crear la actividad.'];

        $partida->recalcularFechas();
        \Model\ActividadMaterial::sincronizarInstalacion($proyectoId);
        \Classes\DependenciasMateriales::propagar($proyecto);
        return ['ok' => true, 'id' => (int)$r['id'], 'codigo' => $prefijo . '.' . $n];
    }

    /** Sube o baja una actividad dentro de su partida y renumera las actividades de esa partida (1.1, 1.2…) */
    public static function moverActividad()
    {
        redirigir_si_no_auth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /proyectos');
            exit;
        }
        $actividad = Actividad::find(filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT));
        $partida = $actividad ? Partida::find($actividad->partida_id) : null;
        if (!$partida) {
            header('Location: /proyectos');
            exit;
        }
        $proyectoId = (int)$partida->proyecto_id;
        exigir_gestionar_proyecto(Proyecto::find($proyectoId));
        $delta = ($_POST['dir'] ?? '') === 'arriba' ? -1 : 1;

        $orden = [];
        foreach (\Classes\Renumeracion::estructura($proyectoId) as $p) {
            $orden[] = ['id' => $p['id'], 'actividades' => array_column($p['actividades'], 'id')];
        }
        $prefijo = self::prefijoPartida($partida);
        foreach ($orden as &$p) {
            if ((int)$p['id'] !== (int)$partida->id) continue;
            $i = array_search((int)$actividad->id, $p['actividades'], true);
            $j = $i === false ? false : $i + $delta;
            if ($i !== false && isset($p['actividades'][$j])) {
                [$p['actividades'][$i], $p['actividades'][$j]] = [$p['actividades'][$j], $p['actividades'][$i]];
            }
            // Renumera solo las actividades de esta partida, en su nuevo orden
            $codigos = [];
            foreach ($p['actividades'] as $k => $aid) $codigos['a' . $aid] = $prefijo . '.' . ($k + 1);
        }
        unset($p);
        if (!empty($codigos)) {
            \Classes\Renumeracion::aplicar($proyectoId, $orden, false, $codigos, 'mover actividad');
        }
        header('Location: /programa?proyecto=' . $proyectoId . '&foco=a' . (int)$actividad->id);
        exit;
    }

    /**
     * Si el código elegido ya lo usa otra actividad del proyecto, devuelve
     * ['codigo' => el repetido, 'propuesto' => el siguiente libre de la partida]; si no, null.
     */
    private static function codigoActividadDuplicado(Actividad $actividad, Proyecto $proyecto): ?array
    {
        $usados = [];
        $propias = [];
        foreach (Actividad::deProyecto((int)$proyecto->id) as $a) {
            if ((int)$a->id !== (int)$actividad->id) $usados[mb_strtolower(trim((string)$a->codigo))] = true;
            if ((int)$a->partida_id === (int)$actividad->partida_id) $propias[] = $a;
        }
        if (!isset($usados[mb_strtolower(trim((string)$actividad->codigo))])) return null;

        $partida = Partida::find($actividad->partida_id);
        $prefijo = self::prefijoPartida($partida);
        $max = 0;
        foreach ($propias as $a) {
            if ((int)$a->id !== (int)$actividad->id && preg_match('/^' . preg_quote($prefijo, '/') . '\.(\d+)$/', trim((string)$a->codigo), $m)) {
                $max = max($max, (int)$m[1]);
            }
        }
        $n = $max + 1;
        while (isset($usados[mb_strtolower($prefijo . '.' . $n)])) $n++;
        return ['codigo' => trim((string)$actividad->codigo), 'propuesto' => $prefijo . '.' . $n];
    }

    public static function editarActividad(Router $router)
    {
        redirigir_si_no_auth();
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $actividad = Actividad::find($id);
        if (!$actividad) {
            header('Location: /proyectos');
            exit;
        }
        $partida = Partida::find($actividad->partida_id);
        $proyecto = Proyecto::find($partida->proyecto_id);
        exigir_gestionar_proyecto($proyecto);
        $volver = volver_programa_valido($_GET['volver'] ?? ($_POST['volver'] ?? ''), (int)$proyecto->id);
        $partidas = $proyecto->getPartidas();
        $calendario = new Calendario($proyecto->id);
        $alertas = [];
        $duplicado = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $actividad->sincronizar($_POST);
            $actividad->hito = !empty($_POST['hito']) ? 1 : 0;
            $actividad->sin_material = !empty($_POST['sin_material']) ? 1 : 0;
            $actividad->id = $id;
            self::normalizarFechasActividad($actividad);
            $actividad->calendario_id = self::calendarioValido((int)$proyecto->id, (int)($actividad->calendario_id ?? 0));
            $actividad->frente_id = self::frenteValido((int)$proyecto->id, (int)($actividad->frente_id ?? 0));
            $calendario = new Calendario((int)$proyecto->id, (int)($actividad->calendario_id ?? 0));
            // Solo se puede mover a una partida del mismo proyecto
            $destino = Partida::find($actividad->partida_id);
            if (!$destino || (int)$destino->proyecto_id !== (int)$proyecto->id) {
                $actividad->partida_id = $partida->id;
            }
            $camposCp = \Classes\CamposPersonalizados::deProyecto((int)$proyecto->id, 'actividad');
            $cp = \Classes\CamposPersonalizados::desdePost($camposCp, $_POST['cp'] ?? []);
            $alertas = $actividad->validar();
            if ($cp['errores']) $alertas['error'] = array_merge($alertas['error'] ?? [], $cp['errores']);
            $iconoMaterialError = null;
            $iconoMaterial = self::materialIconoDesdePost((int)$proyecto->id, $iconoMaterialError);
            if ($iconoMaterialError) $alertas['error'][] = $iconoMaterialError;

            if (empty($alertas)) {
                $duplicado = self::codigoActividadDuplicado($actividad, $proyecto);
            }
            if (empty($alertas) && !$duplicado) {
                $actividad->fecha_fin = $actividad->esHito() ? $actividad->fecha_inicio : $calendario->calcularFechaFin(
                    $actividad->fecha_inicio,
                    (int)$actividad->duracion_dias
                );
                $actividad->normalizarHito();
                $actividad->sincronizarStatus();
                if ($actividad->guardar()) {
                    \Classes\CamposPersonalizados::escribirValores((int)$proyecto->id, 'actividad', (int)$id, $cp['valores']);
                    // Con hijas, las fechas de la actividad las manda el envolvente (no la duración del formulario).
                    if ($actividad->tieneSubactividades()) \Classes\Subactividades::recalcular($actividad);
                    $partida->recalcularFechas();
                    Cantidades::recalcularPartida((int)$proyecto->id, (int)$partida->id);
                    if ((int)$actividad->partida_id !== (int)$partida->id) Cantidades::recalcularPartida((int)$proyecto->id, (int)$actividad->partida_id);
                    // Icono: quitar, imagen nueva o foto de un material del catálogo (reemplaza la anterior)
                    $iconoAnterior = (string)($actividad->icono ?? '');
                    self::aplicarIconoActividad((int)$id, $iconoAnterior !== '' ? $iconoAnterior : null, $iconoMaterial);
                    \Classes\Dependencias::propagar($proyecto);   // modo automático: las sucesoras siguen a la actividad
                    self::guardarMaterialesActividad((int)$id, (int)$proyecto->id);
                    \Classes\DependenciasMateriales::propagar($proyecto);   // los materiales prerrequisito siguen a la actividad
                    try { \Classes\RecorridoAutomatico::ejecutarAhora($proyecto, 'guardado'); } catch (\Throwable $e) { error_log('Recorrido automático: ' . $e->getMessage()); }
                    $destino = (!es_modal() && $volver !== '')
                        ? programa_url_con_foco($volver, 'a' . (int)$id, ['editado' => 'actividad'])
                        : '/programa?proyecto=' . $proyecto->id . '&editado=actividad&foco=a' . (int)$id;
                    terminar_guardado($destino);
                }
            }
        }

        $router->render('programa/editar-actividad', [
            'titulo' => 'Editar Actividad',
            'proyecto' => $proyecto,
            'partidas' => $partidas,
            'partida' => $partida,
            'actividad' => $actividad,
            'alertas' => $alertas,
            'volver' => $volver,
            'duplicado' => $duplicado,
            'subactividades' => $actividad->getSubactividades(),
            'hojaSubactividades' => SubactividadHoja::hojaDeActividad((int)$id),
            'subEstado' => in_array($_GET['sub'] ?? '', ['creada', 'editada', 'eliminada', 'desvinculada'], true) ? $_GET['sub'] : '',
            'subError' => trim(texto_param($_GET['sub_error'] ?? '')),
            'catalogo' => self::catalogoMateriales((int)$proyecto->id),
            'seleccion' => \Model\ActividadMaterial::deActividad((int)$id),
            'roles' => $_SERVER['REQUEST_METHOD'] === 'POST' ? (array)($_POST['roles'] ?? []) : \Model\ActividadMaterial::rolesDeActividad((int)$id),
            'gestionarMateriales' => $_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST['gestionar_materiales']) : (bool)\Model\ActividadMaterial::deActividad((int)$id),
            'conceptosActividad' => Conceptos::asignacionesDeActividad((int)$id),
            'conceptosCatalogo' => Conceptos::asignables((int)$proyecto->id, (int)$partida->id),
            'conceptoResumen' => Conceptos::resumenPartida((int)$proyecto->id, (int)$partida->id),
            'calendarios' => \Classes\Calendarios::disponible() ? \Classes\Calendarios::opciones((int)$proyecto->id) : [],
            'fechasSugeridas' => self::fechasRealesSugeridas((int)$proyecto->id, (int)$id),
            'frentes' => \Classes\LineaBalance::disponible() ? \Classes\LineaBalance::frentes((int)$proyecto->id) : [],
        ]);
    }

    /** Guarda el concepto de obra de una actividad (cantidad × precio unitario) y recalcula el presupuesto de su partida */
    public static function guardarCantidad()
    {
        redirigir_si_no_auth();
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $actividad = Actividad::find($id);
        if (!$actividad) {
            header('Location: /proyectos');
            exit;
        }
        $partida = Partida::find($actividad->partida_id);
        $proyecto = Proyecto::find($partida->proyecto_id);
        exigir_gestionar_proyecto($proyecto);
        if (!puede_gestionar_conceptos($proyecto)) {
            header('Location: /programa/actividades/editar?id=' . (int)$id . '&concepto_error=' . urlencode('No tienes permiso para editar el catálogo de conceptos'));
            exit;
        }
        [$ok, $msg] = Cantidades::guardar((int)$proyecto->id, (int)$id, $_POST);
        header('Location: /programa/actividades/editar?id=' . (int)$id . ($ok ? '&cant=1' : '&cant_error=' . urlencode($msg)));
        exit;
    }

    /** Cerrar una partida: la compuerta de punch se muestra en su propia pantalla */
    public static function cerrarPartida(Router $router)
    {
        redirigir_si_no_auth();
        $id = filter_var($_GET['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $partida = Partida::find($id);
        if (!$partida) { header('Location: /proyectos'); exit; }
        $proyecto = Proyecto::find($partida->proyecto_id);
        exigir_gestionar_proyecto($proyecto);
        $bloqueos = \Classes\Punch::partidasBloqueadas((int)$proyecto->id)[(int)$id] ?? 0;
        $puedeExcepcion = is_admin() || es_propietario($proyecto);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($bloqueos && !$puedeExcepcion) {
                header('Location: /programa?proyecto=' . $proyecto->id . '&error=' . urlencode('Solo el dueño del proyecto o el administrador pueden cerrar una partida con pendientes graves de punch.'));
                exit;
            }
            [$ok, $msg] = Partida::cerrar((int)$proyecto->id, (int)$id, texto_param($_POST['motivo'] ?? ''));
            header('Location: /programa?proyecto=' . $proyecto->id . ($ok ? '&cerrada=1' : '&error=' . urlencode($msg)));
            exit;
        }
        $router->render('programa/cerrar-partida', [
            'titulo' => 'Cerrar partida - ' . $proyecto->nombre,
            'proyecto' => $proyecto,
            'partida' => $partida,
            'bloqueos' => $bloqueos,
            'puedeExcepcion' => $puedeExcepcion,
        ]);
    }

    public static function reabrirPartida()
    {
        redirigir_si_no_auth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: /proyectos'); exit; }
        $partida = Partida::find(filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT));
        if (!$partida) { header('Location: /proyectos'); exit; }
        $proyecto = Proyecto::find($partida->proyecto_id);
        exigir_gestionar_proyecto($proyecto);
        if (!is_admin() && !es_propietario($proyecto)) {
            header('Location: /programa?proyecto=' . $proyecto->id . '&error=' . urlencode('Solo el dueño del proyecto o el administrador pueden reabrir una partida.'));
            exit;
        }
        Partida::reabrir((int)$proyecto->id, (int)$partida->id);
        header('Location: /programa?proyecto=' . $proyecto->id . '&reabierta=1');
        exit;
    }

    public static function eliminarActividad()
    {
        redirigir_si_no_auth();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $actividad = Actividad::find($id);
            if ($actividad) {
                $partida = Partida::find($actividad->partida_id);
                $proyectoId = $partida->proyecto_id;
                $proyecto = Proyecto::find($proyectoId);
                exigir_gestionar_proyecto($proyecto);
                if (!puede_borrar_contenido($proyecto)) {
                    header('Location: /programa?proyecto=' . $proyectoId . '&error=' . urlencode('Solo el dueño o el administrador pueden eliminar actividades.'));
                    exit;
                }
                Actividad::quitarIcono((int)$id, (string)($actividad->icono ?? ''));   // borra también el archivo del icono
                try { SubactividadHoja::desvincular($actividad); } catch (\Throwable $e) { error_log('Subactividades al eliminar actividad: ' . $e->getMessage()); }
                $actividad->eliminar();
                $partida->recalcularFechas();
                Cantidades::recalcularPartida((int)$proyectoId, (int)$partida->id);   // la partida pudo quedar incompleta
                \Model\ActividadMaterial::sincronizarInstalacion((int)$proyectoId);
                $proy = Proyecto::find($proyectoId);
                if ($proy) \Classes\DependenciasMateriales::propagar($proy);
                header('Location: /programa?proyecto=' . $proyectoId . '&eliminado=actividad');
                exit;
            }
            header('Location: /proyectos');
            exit;
        }
    }

    // ==================== SUBACTIVIDADES ====================
    /* Subactividades: se gestionan desde la actividad y, a partir de la fase 1,
       también desde el programa, dependencias, línea de tiempo, lookahead, etc. */

    /** Formulario completo de una subactividad nueva */
    public static function crearSubactividadForm(Router $router)
    {
        [$actividad, $proyecto] = self::contextoSubactividad($_GET['actividad'] ?? null, false);
        $sub = new Subactividad([
            'actividad_id' => $actividad->id,
            'fecha_inicio' => $actividad->fecha_inicio,
            'fecha_fin' => $actividad->fecha_fin,
            'orden' => count(Subactividad::deActividad((int)$actividad->id)) + 1,
        ]);
        self::renderSubactividadForm($router, $proyecto, $actividad, $sub, [], texto_param($_GET['volver'] ?? 'programa'));
    }

    /** Formulario completo de una subactividad existente */
    public static function editarSubactividadForm(Router $router)
    {
        $sub = Subactividad::find(filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT));
        if (!$sub) {
            header('Location: /proyectos');
            exit;
        }
        [$actividad, $proyecto] = self::contextoSubactividad($sub->actividad_id, false);
        self::renderSubactividadForm($router, $proyecto, $actividad, $sub, [], texto_param($_GET['volver'] ?? 'programa'));
    }

    /** Guarda una subactividad desde su formulario completo (crear o editar) */
    public static function guardarSubactividad()
    {
        redirigir_si_no_auth();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /proyectos');
            exit;
        }
        $actividadId = filter_var($_POST['actividad_id'] ?? null, FILTER_VALIDATE_INT);
        [$actividad, $proyecto] = self::contextoSubactividad($actividadId, true);
        $volverModal = desde_modal_actividad();
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $sub = $id ? Subactividad::find($id) : new Subactividad(['actividad_id' => $actividad->id]);
        if (!$sub || (int)$sub->actividad_id !== (int)$actividad->id) {
            header('Location: /programa?proyecto=' . (int)$proyecto->id);
            exit;
        }

        $sub->nombre = $_POST['nombre'] ?? '';
        $sub->descripcion = $_POST['descripcion'] ?? '';
        $sub->fecha_inicio = $_POST['fecha_inicio'] ?? '';
        $sub->fecha_fin = $_POST['fecha_fin'] ?? '';
        $sub->progreso = $_POST['progreso'] ?? 0;
        $sub->prioridad = $_POST['prioridad'] ?? 'media';
        $sub->responsable = $_POST['responsable'] ?? null;
        $sub->fecha_inicio_real = self::fechaOpcional($_POST['fecha_inicio_real'] ?? null);
        $sub->fecha_fin_real = self::fechaOpcional($_POST['fecha_fin_real'] ?? null);
        $sub->duracion_restante = ($_POST['duracion_restante'] ?? '') === '' ? null : (float)$_POST['duracion_restante'];
        $sub->restriccion_tipo = $_POST['restriccion_tipo'] ?? 'ninguna';
        $sub->restriccion_fecha = self::fechaOpcional($_POST['restriccion_fecha'] ?? null);
        $sub->restriccion_motivo = $_POST['restriccion_motivo'] ?? '';
        $sub->pta = !empty($_POST['pta']) ? 1 : 0;
        $sub->hito = !empty($_POST['hito']) ? 1 : 0;
        $sub->sin_material = !empty($_POST['sin_material']) ? 1 : 0;
        $sub->fecha_fija = !empty($_POST['fecha_fija']) ? 1 : 0;
        $sub->rec_inicio = self::fechaOpcional($_POST['rec_inicio'] ?? null);
        $sub->rec_fin = self::fechaOpcional($_POST['rec_fin'] ?? null);
        $sub->libre_texto = $_POST['libre_texto'] ?? null;
        $sub->libre_numero = ($_POST['libre_numero'] ?? '') === '' ? null : (float)$_POST['libre_numero'];
        $sub->libre_fecha = self::fechaOpcional($_POST['libre_fecha'] ?? null);
        $sub->calendario_id = filter_var($_POST['calendario_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $sub->frente_id = filter_var($_POST['frente_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $sub->orden = (int)($_POST['orden'] ?? $sub->orden ?? 0);

        // Icono: quitar, imagen nueva o foto de un material del catálogo (sustituye al anterior)
        $iconoAnterior = (string)($sub->icono ?? '');
        $iconoNuevo = $sub->icono ?? null;
        $iconoError = null;
        $materialIconoError = null;
        if (!empty($_POST['quitar_icono'])) {
            $iconoNuevo = null;
        } elseif (self::hayIconoSubido()) {
            $nuevo = guardar_imagen_subida('icono', 'actividades-iconos', $iconoError);
            if ($nuevo) $iconoNuevo = $nuevo;
        } else {
            $materialIcono = self::materialIconoDesdePost((int)$proyecto->id, $materialIconoError);
            if ($materialIcono) {
                $nuevo = guardar_icono_desde_material((string)$materialIcono->imagen, $iconoError);
                if ($nuevo) $iconoNuevo = $nuevo;
            }
        }
        $sub->icono = $iconoNuevo;

        $alertas = $sub->validar();
        foreach (array_filter([$materialIconoError, $iconoError]) as $errorIcono) $alertas['error'][] = $errorIcono;
        if ($alertas) {
            if ($iconoNuevo && $iconoNuevo !== $iconoAnterior) eliminar_icono_actividad($iconoNuevo);
            $sub->icono = $iconoAnterior !== '' ? $iconoAnterior : null;
            self::renderSubactividadForm($router, $proyecto, $actividad, $sub, $alertas, texto_param($_POST['volver'] ?? 'programa'));
            return;
        }
        $r = \Classes\Subactividades::guardar($sub, $actividad);
        if (!$r['ok']) {
            if ($iconoNuevo && $iconoNuevo !== $iconoAnterior) eliminar_icono_actividad($iconoNuevo);
            $sub->icono = $iconoAnterior !== '' ? $iconoAnterior : null;
            self::renderSubactividadForm($router, $proyecto, $actividad, $sub, ['error' => $r['errores']], texto_param($_POST['volver'] ?? 'programa'));
            return;
        }
        if ($iconoAnterior && $iconoAnterior !== $iconoNuevo) eliminar_icono_actividad($iconoAnterior);

        // Materiales propios de la subactividad (independientes de los de la actividad)
        try {
            if (!empty($_POST['sin_material'])) {
                \Model\SubactividadMaterial::guardarDeSubactividad((int)$sub->id, (int)$proyecto->id, []);
            } elseif (!empty($_POST['gestionar_materiales'])) {
                $rolesMat = [];
                foreach ((array)($_POST['roles'] ?? []) as $mid => $rol) {
                    if (in_array($rol, ['instala', 'consume'], true)) $rolesMat[(int)$mid] = $rol;
                }
                \Model\SubactividadMaterial::guardarDeSubactividad((int)$sub->id, (int)$proyecto->id, (array)($_POST['materiales'] ?? []), $rolesMat);
            }
            \Model\ActividadMaterial::sincronizarInstalacion((int)$proyecto->id);
        } catch (\Throwable $e) {
            error_log('Materiales de subactividad: ' . $e->getMessage());
        }

        $destino = texto_param($_POST['volver'] ?? '') === 'actividad'
            ? '/programa/actividades/editar?id=' . (int)$actividad->id . '#subactividades'
            : '/programa?proyecto=' . (int)$proyecto->id . '&sub=1&foco=s' . (int)$sub->id;
        if ($volverModal) {
            header('Location: ' . programa_actividad_modal_url((int)$actividad->id, 'subactividades', [
                'sub' => $id ? 'editada' : 'creada',
            ]));
            exit;
        }
        terminar_guardado($destino, 'subactividad-guardada');
    }

    private static function renderSubactividadForm(Router $router, Proyecto $proyecto, Actividad $actividad, Subactividad $sub, array $alertas, string $volver): void
    {
        $router->render('programa/subactividad', [
            'titulo' => ($sub->id ? 'Editar' : 'Nueva') . ' subactividad - ' . $proyecto->nombre,
            'proyecto' => $proyecto,
            'actividad' => $actividad,
            'subactividad' => $sub,
            'alertas' => $alertas,
            'volver' => $volver === 'actividad' ? 'actividad' : 'programa',
            'volverModal' => desde_modal_actividad(),
            'calendarios' => \Classes\Calendarios::disponible() ? \Classes\Calendarios::opciones((int)$proyecto->id) : [],
            'frentes' => \Classes\LineaBalance::disponible() ? \Classes\LineaBalance::frentes((int)$proyecto->id) : [],
            'catalogoMateriales' => self::catalogoMateriales((int)$proyecto->id),
            'materialesSub' => $sub->id ? \Model\SubactividadMaterial::deSubactividad((int)$sub->id) : [],
            'rolesSub' => $sub->id ? \Model\SubactividadMaterial::rolesDeSubactividad((int)$sub->id) : [],
            'gestionarMateriales' => $sub->id ? (bool)\Model\SubactividadMaterial::deSubactividad((int)$sub->id) : false,
        ]);
    }

    private static function fechaOpcional($v): ?string
    {
        $v = trim((string)$v);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    public static function crearSubactividad()
    {
        redirigir_si_no_auth();
        [$actividad] = self::contextoSubactividad($_POST['actividad_id'] ?? null, true);
        self::verificarVersionHoja($actividad);

        $subactividad = new Subactividad([
            'actividad_id' => $actividad->id,
            'nombre' => $_POST['nombre'] ?? '',
            'fecha_inicio' => $_POST['fecha_inicio'] ?? '',
            'fecha_fin' => $_POST['fecha_fin'] ?? '',
            'progreso' => $_POST['progreso'] ?? $_POST['status'] ?? 0,
            'orden' => count(Subactividad::deActividad((int)$actividad->id)) + 1,
        ]);
        $alertas = $subactividad->validar();
        if (!empty($alertas)) {
            self::volverSubactividad($actividad, 'error', implode(' ', $alertas['error'] ?? []));
        }
        self::aplicarCambioSubactividades($actividad, function () use ($subactividad) {
            $resultado = $subactividad->guardar();
            if (!$resultado || (is_array($resultado) && empty($resultado['resultado']))) {
                throw new \RuntimeException('No se pudo guardar la subactividad.');
            }
        });
        self::volverSubactividad($actividad, 'creada');
    }

    public static function editarSubactividad()
    {
        redirigir_si_no_auth();
        [$actividad] = self::contextoSubactividad($_POST['actividad_id'] ?? null, true);
        self::verificarVersionHoja($actividad);

        $filas = (array)($_POST['sub'] ?? []);
        $errores = [];
        $cambios = [];
        foreach ($filas as $id => $datos) {
            if (!is_array($datos)) continue;
            $subactividad = Subactividad::find((int)$id);
            if (!$subactividad || (int)$subactividad->actividad_id !== (int)$actividad->id) continue;
            $subactividad->nombre = $datos['nombre'] ?? '';
            $subactividad->fecha_inicio = $datos['fecha_inicio'] ?? '';
            $subactividad->fecha_fin = $datos['fecha_fin'] ?? '';
            $subactividad->progreso = $datos['progreso'] ?? $datos['status'] ?? 0;
            $alertas = $subactividad->validar();
            if (!empty($alertas)) {
                $errores = array_merge($errores, $alertas['error'] ?? []);
                continue;
            }
            $cambios[] = $subactividad;
        }
        if ($errores) {
            self::volverSubactividad($actividad, 'error', implode(' ', array_unique($errores)));
        }
        if ($cambios) {
            self::aplicarCambioSubactividades($actividad, function () use ($cambios) {
                foreach ($cambios as $subactividad) {
                    if (!$subactividad->guardar()) throw new \RuntimeException('No se pudo guardar una subactividad.');
                }
            });
        }
        self::volverSubactividad($actividad, 'editada');
    }

    public static function eliminarSubactividad()
    {
        redirigir_si_no_auth();
        $subactividad = Subactividad::find(filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT));
        if (!$subactividad) {
            header('Location: /proyectos');
            exit;
        }
        [$actividad] = self::contextoSubactividad($subactividad->actividad_id, true);
        self::verificarVersionHoja($actividad);

        self::aplicarCambioSubactividades($actividad, function () use ($subactividad) {
            $subactividad->eliminar();
        });
        self::volverSubactividad($actividad, 'eliminada');
    }

    /** Genera la tabla de SheetFlow vinculada a las subactividades de la actividad */
    public static function crearTablaSubactividades()
    {
        redirigir_si_no_auth();
        [$actividad, $proyecto] = self::contextoSubactividad($_POST['actividad_id'] ?? null, true);
        try {
            [$hoja] = SubactividadHoja::crearParaActividad($actividad, $proyecto, $_SESSION['id'] ?? null);
        } catch (\Throwable $e) {
            error_log('Subactividades SheetFlow: ' . $e->getMessage());
            self::volverSubactividad($actividad, 'error', 'No se pudo crear la tabla en SheetFlow. Revisa que la migración esté aplicada.');
        }
        header('Location: /sheetflow/abrir?proyecto=' . (int)$proyecto->id . '&id=' . (int)$hoja->id);
        exit;
    }

    /** Desvincula la tabla (se conserva como tabla normal de SheetFlow) */
    public static function quitarTablaSubactividades()
    {
        redirigir_si_no_auth();
        [$actividad] = self::contextoSubactividad($_POST['actividad_id'] ?? null, true);
        try {
            SubactividadHoja::desvincular($actividad);
        } catch (\Throwable $e) {
            error_log('Subactividades SheetFlow desvincular: ' . $e->getMessage());
            self::volverSubactividad($actividad, 'error', 'No se pudo desvincular la tabla. Inténtalo de nuevo.');
        }
        self::volverSubactividad($actividad, 'desvinculada');
    }

    /**
     * Guarda un cambio de subactividades, recalcula el avance y lo refleja en la tabla
     * vinculada. Si algo falla, se deshace todo (incluida la subactividad).
     */
    private static function aplicarCambioSubactividades(Actividad $actividad, callable $cambio): void
    {
        $db = SheetflowHoja::conexion();
        $db->begin_transaction();
        try {
            $cambio();
            // Promedio + envolvente de la actividad + tabla vinculada, en un solo sitio.
            $res = \Classes\Subactividades::recalcular($actividad);
            if (!empty($res['errores'])) {
                $db->rollback();
                self::volverSubactividad($actividad, 'error', implode(' ', $res['errores']));
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            error_log('Subactividades: ' . $e->getMessage());
            self::volverSubactividad($actividad, 'error', 'No se pudo guardar la subactividad. Inténtalo de nuevo.');
        }
    }

    /** Comprueba que la tabla vinculada no cambió desde que se abrió el formulario */
    private static function verificarVersionHoja(Actividad $actividad): void
    {
        $hoja = SubactividadHoja::hojaDeActividad((int)$actividad->id);
        if (!$hoja) return;
        $version = trim(texto_param($_POST['hoja_version'] ?? ''));
        if ($version !== '' && $version !== (string)$hoja->actualizado) {
            self::volverSubactividad($actividad, 'error', 'La tabla vinculada cambió desde otra sesión. Recarga la actividad y vuelve a intentarlo.');
        }
    }

    /**
     * Actividad y proyecto de una subactividad, comprobando que se puede gestionar.
     * Las acciones de subactividades son solo POST.
     */
    private static function contextoSubactividad($actividadId, bool $soloPost): array
    {
        if ($soloPost && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /proyectos');
            exit;
        }
        $actividad = Actividad::find(filter_var($actividadId, FILTER_VALIDATE_INT));
        $partida = $actividad ? Partida::find($actividad->partida_id) : null;
        $proyecto = $partida ? Proyecto::find($partida->proyecto_id) : null;
        if (!$actividad || !$proyecto) {
            header('Location: /proyectos');
            exit;
        }
        exigir_gestionar_proyecto($proyecto);
        return [$actividad, $proyecto];
    }

    private static function volverSubactividad(Actividad $actividad, string $estado, string $mensaje = ''): void
    {
        if (desde_modal_actividad()) {
            $params = $estado === 'error' ? ['sub_error' => $mensaje] : ['sub' => $estado];
            header('Location: ' . programa_actividad_modal_url((int)$actividad->id, 'subactividades', $params));
            exit;
        }
        if (texto_param($_POST['volver'] ?? '') === 'programa') {
            $partida = Partida::find($actividad->partida_id);
            $url = '/programa?proyecto=' . (int)($partida->proyecto_id ?? 0) . '&sub=1#fila-a' . (int)$actividad->id;
            if ($estado === 'error') $url = '/programa/actividades/editar?id=' . (int)$actividad->id . '&sub_error=' . urlencode($mensaje) . '#subactividades';
            header('Location: ' . $url);
            exit;
        }
        $url = '/programa/actividades/editar?id=' . (int)$actividad->id;
        $url .= $estado === 'error' ? '&sub_error=' . urlencode($mensaje) : '&sub=' . urlencode($estado);
        header('Location: ' . $url . '#subactividades');
        exit;
    }

    // ==================== RESTRICCIONES ====================
    /** URL de regreso permitida según desde dónde se abrió la restricción */
    private static function urlVolverRestriccion(Proyecto $proyecto, int $actividadId, ?int $subId, bool $modal, string $volver, string $volverFecha = ''): string
    {
        if ($modal) return programa_actividad_modal_url($actividadId, 'restricciones');
        if ($volver === 'actividad') return '/programa/actividades/editar?id=' . $actividadId . '#restricciones';
        if ($volver === 'lookahead') {
            $u = '/lookahead?proyecto=' . (int)$proyecto->id;
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $volverFecha)) $u .= '&fecha=' . $volverFecha;
            return $u;
        }
        if ($volver === 'restricciones') return '/restricciones?proyecto=' . (int)$proyecto->id;
        if ($volver === '/acciones') return '/acciones?proyecto=' . (int)$proyecto->id . '#acc-restr';
        return '/programa?proyecto=' . (int)$proyecto->id . ($subId ? '&sub=1&foco=s' . $subId : '');
    }

    public static function crearRestriccion(Router $router)
    {
        redirigir_si_no_auth();
        $subId = filter_var($_GET['subactividad'] ?? $_POST['subactividad_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
        $subactividad = $subId ? Subactividad::find($subId) : null;
        $actividadId = $subactividad ? (int)$subactividad->actividad_id : filter_var($_GET['actividad'] ?? null, FILTER_VALIDATE_INT);
        $actividad = Actividad::find($actividadId);
        if (!$actividad || ($subactividad && (int)$subactividad->actividad_id !== (int)$actividad->id)) {
            header('Location: /proyectos');
            exit;
        }
        $partida = Partida::find($actividad->partida_id);
        $proyecto = Proyecto::find($partida->proyecto_id);
        exigir_gestionar_proyecto($proyecto);
        $volver = texto_param($_GET['volver'] ?? $_POST['volver'] ?? '');
        $volverFecha = texto_param($_GET['volver_fecha'] ?? $_POST['volver_fecha'] ?? '');
        $volverModal = (($_GET['volver_modal'] ?? $_POST['volver_modal'] ?? '') === '1');
        $volverUrl = self::urlVolverRestriccion($proyecto, (int)$actividad->id, $subId, $volverModal, $volver, $volverFecha);
        if ($volverModal) $volverUrl = programa_actividad_modal_url((int)$actividad->id, 'restricciones');
        $datosForm = Restricciones::datosFormulario($proyecto);
        $tipos = $datosForm['tipos'];

        $alertas = [];
        $restriccion = new Restriccion(['actividad_id' => $actividadId, 'subactividad_id' => $subId, 'fecha' => date('Y-m-d')]);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $res = Restricciones::guardar($proyecto, $restriccion, $_POST, $_FILES, usuario_actual() ?: [], puede_borrar_contenido($proyecto));
            if ($res['ok']) {
                $rid = (int)$res['id'];
                if ($volverModal) {
                    header('Location: ' . programa_actividad_modal_url((int)$actividad->id, 'restricciones', ['restriccion' => 'creada']));
                    exit;
                }
                if ($volver === 'actividad') {
                    header('Location: /programa/actividades/editar?id=' . (int)$actividad->id . '&restriccion=creada#restricciones');
                    exit;
                }
                if ($volver === 'lookahead') {
                    $u = '/lookahead?proyecto=' . (int)$proyecto->id;
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $volverFecha)) $u .= '&fecha=' . $volverFecha;
                    header('Location: ' . $u . '&creado=restriccion');
                    exit;
                }
                if ($volver === 'restricciones') {
                    header('Location: /restricciones/ver?proyecto=' . (int)$proyecto->id . '&id=' . $rid . '&ok=creada');
                    exit;
                }
                if ($volver === '/acciones') {
                    header('Location: /acciones?proyecto=' . (int)$proyecto->id . '&ok=restriccion#acc-restr');
                    exit;
                }
                header('Location: /programa?proyecto=' . $proyecto->id . ($subId ? '&sub=1&foco=s' . $subId : '&creado=restriccion'));
                exit;
            }
            $alertas = ['error' => $res['errores']];
        }

        $router->render('programa/crear-restriccion', [
            'titulo' => 'Nueva Restricción',
            'proyecto' => $proyecto,
            'actividad' => $actividad,
            'subactividad' => $subactividad,
            'tipos' => $tipos,
            'datosForm' => $datosForm,
            'restriccion' => $restriccion,
            'alertas' => $alertas,
            'archivosActuales' => [],
            'recordatoriosActuales' => [],
            'volver' => $volver,
            'volverFecha' => $volverFecha,
            'volverUrl' => $volverUrl
        ]);
    }

    public static function editarRestriccion(Router $router)
    {
        redirigir_si_no_auth();
        $restriccion = Restriccion::find(filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT));
        $actividad = $restriccion ? Actividad::find($restriccion->actividad_id) : null;
        if (!$actividad) {
            header('Location: /proyectos');
            exit;
        }
        $partida = Partida::find($actividad->partida_id);
        $proyecto = Proyecto::find($partida->proyecto_id);
        exigir_gestionar_proyecto($proyecto);
        $datosForm = Restricciones::datosFormulario($proyecto);
        $tipos = $datosForm['tipos'];
        $subactividad = $restriccion->subactividad_id ? Subactividad::find((int)$restriccion->subactividad_id) : null;
        $volver = texto_param($_GET['volver'] ?? $_POST['volver'] ?? '');
        $volverFecha = texto_param($_GET['volver_fecha'] ?? $_POST['volver_fecha'] ?? '');
        $volverModal = (($_GET['volver_modal'] ?? $_POST['volver_modal'] ?? '') === '1');
        $volverUrl = self::urlVolverRestriccion($proyecto, (int)$actividad->id, $restriccion->subactividad_id ? (int)$restriccion->subactividad_id : null, $volverModal, $volver, $volverFecha);

        $alertas = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $res = Restricciones::guardar($proyecto, $restriccion, $_POST, $_FILES, usuario_actual() ?: [], puede_borrar_contenido($proyecto));
            if ($res['ok']) {
                if ($volverModal) {
                    header('Location: ' . programa_actividad_modal_url((int)$actividad->id, 'restricciones', ['restriccion' => 'editada']));
                    exit;
                }
                if ($volver === '/acciones') {
                    header('Location: /acciones?proyecto=' . $proyecto->id . '#acc-restr');
                    exit;
                }
                if ($volver === 'restricciones') {
                    header('Location: /restricciones/ver?proyecto=' . (int)$proyecto->id . '&id=' . (int)$restriccion->id . '&ok=editada');
                    exit;
                }
                if ($volver === 'lookahead') {
                    $u = '/lookahead?proyecto=' . (int)$proyecto->id;
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $volverFecha)) $u .= '&fecha=' . $volverFecha;
                    header('Location: ' . $u . '&editado=restriccion');
                    exit;
                }
                $destino = $subactividad ? '/programa?proyecto=' . $proyecto->id . '&sub=1&foco=s' . (int)$subactividad->id
                    : '/programa/actividades/editar?id=' . $actividad->id . '&restriccion=editada#restricciones';
                header('Location: ' . $destino);
                exit;
            }
            $alertas = ['error' => $res['errores']];
        }

        $router->render('programa/crear-restriccion', [
            'titulo' => 'Editar Restricción',
            'proyecto' => $proyecto,
            'actividad' => $actividad,
            'subactividad' => $subactividad,
            'tipos' => $tipos,
            'datosForm' => $datosForm,
            'restriccion' => $restriccion,
            'alertas' => $alertas,
            'editando' => true,
            'archivosActuales' => Restricciones::archivos((int)$restriccion->id),
            'recordatoriosActuales' => Restricciones::recordatorios((int)$restriccion->id),
            'volver' => $volver,
            'volverFecha' => $volverFecha,
            'volverUrl' => $volverUrl,
        ]);
    }

    public static function eliminarRestriccion()
    {
        redirigir_si_no_auth();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $restriccion = Restriccion::find($id);
            if (!$restriccion) { header('Location: /proyectos'); exit; }
            $actividad = Actividad::find($restriccion->actividad_id);
            $partida = $actividad ? Partida::find($actividad->partida_id) : null;
            if (!$actividad || !$partida) { header('Location: /proyectos'); exit; }
            $proyectoId = (int)$partida->proyecto_id;
            exigir_gestionar_proyecto(Proyecto::find($proyectoId));
            $volverFicha = !empty($_POST['volver_ficha']);
            $volverModal = desde_modal_actividad();
            $volver = texto_param($_POST['volver'] ?? '');
            $volverFecha = texto_param($_POST['volver_fecha'] ?? '');
            Restricciones::eliminar($restriccion, usuario_actual() ?: []);
            if ($volverModal && $actividad) {
                header('Location: ' . programa_actividad_modal_url((int)$actividad->id, 'restricciones', ['restriccion' => 'eliminada']));
                exit;
            }
            if ($volverFicha && $actividad) {
                header('Location: /programa/actividades/editar?id=' . (int)$actividad->id . '&restriccion=eliminada#restricciones');
                exit;
            }
            if ($volver === 'restricciones') {
                header('Location: /restricciones?proyecto=' . $proyectoId . '&ok=eliminada');
                exit;
            }
            if ($volver === 'lookahead') {
                $u = '/lookahead?proyecto=' . $proyectoId;
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $volverFecha)) $u .= '&fecha=' . $volverFecha;
                header('Location: ' . $u . '&eliminado=restriccion');
                exit;
            }
            header('Location: ' . (self::volverA('/acciones', $proyectoId) ?? '/programa?proyecto=' . $proyectoId . '&eliminado=restriccion'));
            exit;
        }
    }

    public static function resolverRestriccion()
    {
        redirigir_si_no_auth();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $restriccion = Restriccion::find($id);
            if ($restriccion) {
                $actividad = Actividad::find($restriccion->actividad_id);
                $partida = $actividad ? Partida::find($actividad->partida_id) : null;
                if (!$partida) { header('Location: /proyectos'); exit; }
                $proyectoId = (int)$partida->proyecto_id;
                exigir_gestionar_proyecto(Proyecto::find($proyectoId));
                $volverFicha = !empty($_POST['volver_ficha']);
                $volverModal = desde_modal_actividad();
                $volver = texto_param($_POST['volver'] ?? '');
                $nota = texto_param($_POST['nota_resolucion'] ?? '');
                Restricciones::resolver($restriccion, $nota, usuario_actual() ?: []);
                if ($volverModal && $actividad) {
                    header('Location: ' . programa_actividad_modal_url((int)$actividad->id, 'restricciones', ['restriccion' => 'resuelta']));
                    exit;
                }
                if ($volver === 'restricciones') {
                    header('Location: /restricciones/ver?proyecto=' . $proyectoId . '&id=' . (int)$restriccion->id . '&ok=resuelta');
                    exit;
                }
                if ($volverFicha && $actividad) {
                    header('Location: /programa/actividades/editar?id=' . (int)$actividad->id . '&restriccion=resuelta#restricciones');
                    exit;
                }
                header('Location: ' . (self::volverA('/acciones', $proyectoId) ?? '/programa?proyecto=' . $proyectoId));
                exit;
            }
            header('Location: /proyectos');
            exit;
        }
    }

    /** Destino de regreso permitido (solo la página de acciones rápidas del mismo proyecto) */
    private static function volverA(string $ruta, $proyectoId): ?string
    {
        return ($_POST['volver'] ?? '') === $ruta ? $ruta . '?proyecto=' . (int)$proyectoId . '#acc-restr' : null;
    }
}
