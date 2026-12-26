<?php

namespace Controllers;

use MVC\Router;
use Model\Partida;
use Model\VplanLamina;
use Model\VplanBloque;
use Model\VplanPaquete;
use Model\VplanPlanoAdicional;
use Model\VplanTabla;
use Classes\Imagenes;
use Classes\Vplan;
use Classes\VplanArchivos;
use Classes\VplanPapelera;
use Classes\VplanPlano;
use Classes\VplanRevisiones;
use Classes\MarcasLienzo;
use Model\Grafico;

/** Vplan: láminas de plan visual por partida */
class VplanController
{
    private static function laminaDe($proyecto): ?VplanLamina
    {
        $fuente = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
        $l = VplanLamina::find(filter_var($fuente['id'] ?? $fuente['lamina'] ?? null, FILTER_VALIDATE_INT));
        return $l && (int)$l->proyecto_id === (int)$proyecto->id ? $l : null;
    }

    private static function paqueteDe($proyecto): ?VplanPaquete
    {
        $fuente = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
        $p = VplanPaquete::find(filter_var($fuente['paquete'] ?? $fuente['id'] ?? null, FILTER_VALIDATE_INT));
        return $p && (int)$p->proyecto_id === (int)$proyecto->id ? $p : null;
    }

    /** Lista de los Vplan del proyecto */
    public static function index(Router $router)
    {
        $proyecto = proyecto_de_peticion();
        $puedeEditar = puede_gestionar_proyecto($proyecto);
        if ($puedeEditar) VplanPapelera::mantener();   // vacía lo que ya cumplió su plazo
        $paquetes = VplanPaquete::deProyecto((int)$proyecto->id);
        if (!$puedeEditar) $paquetes = array_values(array_filter($paquetes, fn($p) => (int)$p->visibles > 0));
        $portadas = [];
        foreach ($paquetes as $p) {
            foreach ($p->laminas(true) as $l) {
                if ($img = $l->marcas_png ?: $l->plano) $portadas[(int)$p->id][] = $img;
                if (count($portadas[(int)$p->id] ?? []) >= 3) break;
            }
        }
        $router->render('vplan/index', [
            'titulo' => 'Vplan - ' . $proyecto->nombre, 'proyecto' => $proyecto, 'paquetes' => $paquetes, 'portadas' => $portadas,
            'puedeEditar' => $puedeEditar, 'alertas' => [],
            'papelera' => puede_borrar_contenido($proyecto) ? VplanPapelera::lista((int)$proyecto->id) : [],
        ]);
    }

    /** Gestor de un Vplan: sus láminas (áreas) con visibilidad, orden, grupo, duplicar… */
    public static function paquete(Router $router)
    {
        $proyecto = proyecto_de_peticion();
        $paquete = self::paqueteDe($proyecto);
        if (!$paquete) {
            header('Location: /vplan?proyecto=' . $proyecto->id);
            exit;
        }
        $puedeEditar = puede_gestionar_proyecto($proyecto);
        $laminas = $paquete->laminas(!$puedeEditar);
        $grupos = array_values(array_unique(array_filter(array_map(fn($l) => trim((string)$l->grupo), $paquete->laminas()))));
        $router->render('vplan/paquete', [
            'titulo' => 'Vplan - ' . $paquete->nombre, 'proyecto' => $proyecto, 'paquete' => $paquete, 'laminas' => $laminas,
            'grupos' => $grupos, 'puedeEditar' => $puedeEditar,
            'partidas' => $puedeEditar ? $proyecto->getPartidas() : [], 'plantillas' => $puedeEditar ? \Classes\VplanPlantillas::lista((int)$proyecto->id) : [],
        ]);
    }

    public static function paqueteCrear()
    {
        $proyecto = proyecto_de_peticion(true);
        $nombre = mb_substr(trim($_POST['nombre'] ?? ''), 0, 200) ?: 'Vplan';
        $p = new VplanPaquete(['proyecto_id' => $proyecto->id, 'nombre' => $nombre, 'orden' => count(VplanPaquete::deProyecto((int)$proyecto->id))]);
        $p->id = $p->guardar()['id'];
        header('Location: /vplan/paquete?proyecto=' . $proyecto->id . '&id=' . $p->id);
        exit;
    }

    public static function paqueteRenombrar()
    {
        $proyecto = proyecto_de_peticion(true);
        if (($p = self::paqueteDe($proyecto)) && ($n = mb_substr(trim($_POST['nombre'] ?? ''), 0, 200)) !== '') {
            $p->nombre = $n;
            $p->guardar();
        }
        header('Location: ' . (($_POST['volver'] ?? '') === 'lista' ? '/vplan?proyecto=' . $proyecto->id : '/vplan/paquete?proyecto=' . $proyecto->id . '&id=' . ($p->id ?? '')));
        exit;
    }

    public static function paqueteEliminar()
    {
        $proyecto = proyecto_de_peticion(true);
        if (($p = self::paqueteDe($proyecto)) && puede_borrar_contenido($proyecto)) VplanPapelera::paquete($p);
        header('Location: /vplan?proyecto=' . $proyecto->id . ($p && VplanLamina::conSeguridad() ? '&papelera=1' : ''));
        exit;
    }

    /** POST /vplan/papelera — accion: restaurar | borrar (una entrada) o vaciar (todas). Solo quien puede borrar contenido */
    public static function papelera()
    {
        $proyecto = proyecto_de_peticion(true);
        $pid = (int)$proyecto->id;
        $volver = '/vplan?proyecto=' . $pid . '&papelera=1';
        if (!puede_borrar_contenido($proyecto)) {
            header('Location: /vplan?proyecto=' . $pid . '&error=' . urlencode('Solo el dueño del proyecto puede restaurar o vaciar la papelera'));
            exit;
        }
        $accion = texto_param($_POST['accion'] ?? '');
        $id = (int)filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $esPaquete = ($_POST['tipo'] ?? '') === 'paquete';
        $x = $id ? ($esPaquete ? VplanPaquete::conPapelera($id) : VplanLamina::conPapelera($id)) : null;
        if (!$x || (int)$x->proyecto_id !== $pid || !$x->eliminada_en) $x = null;
        if ($accion === 'vaciar') {
            VplanPapelera::vaciar($pid);
        } elseif ($x && $accion === 'restaurar') {
            if ($esPaquete) VplanPapelera::restaurarPaquete($x);
            $volver = '/vplan/paquete?proyecto=' . $pid . '&id=' . ($esPaquete ? $id : VplanPapelera::restaurarLamina($x));
        } elseif ($x && $accion === 'borrar') {
            $esPaquete ? VplanPapelera::borrarPaquete($x) : VplanPapelera::borrar($x);
        }
        header('Location: ' . $volver);
        exit;
    }

    /** Muestra u oculta todas las láminas de un grupo del Vplan */
    public static function paqueteGrupoVisible()
    {
        $proyecto = proyecto_de_peticion(true);
        if ($p = self::paqueteDe($proyecto)) {
            $v = !empty($_POST['visible']) ? 1 : 0;
            $grupo = trim(texto_param($_POST['grupo'] ?? ''));
            VplanLamina::ejecutar("UPDATE vplan_laminas SET visible = $v WHERE paquete_id = " . (int)$p->id . " AND grupo = '" . VplanLamina::escapar($grupo) . "'");
            // Cambio en bloque sobre varias láminas: un solo registro (sin reversión automática)
            \Classes\HistorialCambios::registrar((int)$proyecto->id, 'vplan', 'modificado',
                'Láminas del grupo «' . $grupo . '» pasaron a ' . ($v ? 'visibles' : 'ocultas'),
                ['visible' => !$v], ['visible' => (bool)$v], ['lamina', null, $grupo]);
        }
        header('Location: /vplan/paquete?proyecto=' . $proyecto->id . '&id=' . ($p->id ?? ''));
        exit;
    }

    /** Cambia la visibilidad, el grupo o el título de una lámina (JSON) */
    public static function ajustarLamina()
    {
        header('Content-Type: application/json');
        $l = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth() ? VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT)) : null;
        $proyecto = $l ? \Model\Proyecto::find($l->proyecto_id) : null;
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        if (isset($_POST['visible'])) $l->visible = (int)(!empty($_POST['visible']));
        $grupoAnterior = trim((string)$l->grupo);
        if (isset($_POST['grupo'])) $l->grupo = mb_substr(trim((string)$_POST['grupo']), 0, 100);
        if (isset($_POST['titulo']) && trim((string)$_POST['titulo']) !== '') $l->titulo = mb_substr(trim((string)$_POST['titulo']), 0, 200);
        // Primero los campos propios; el orden va al final para que guardar() no escriba el orden viejo
        $l->guardar();
        $grupoNuevo = trim((string)$l->grupo);
        $ordenParam = isset($_POST['orden']) ? filter_var($_POST['orden'], FILTER_VALIDATE_INT) : false;
        if ($ordenParam !== false) {
            $l->ordenar(max(0, $ordenParam));   // galería del Vplan: arrastrar para reordenar dentro del grupo
        }
        if ($grupoNuevo !== $grupoAnterior) {
            // Al cambiar de grupo la lámina se va al final del grupo nuevo y se renumera el Vplan.
            $nuevoOrden = VplanLamina::siguienteOrden((int)$l->paquete_id);
            VplanLamina::ejecutar("UPDATE vplan_laminas SET orden = $nuevoOrden WHERE id = " . (int)$l->id);
            $l->orden = $nuevoOrden;
            VplanLamina::normalizarPorGrupos((int)$l->paquete_id);
            $actual = VplanLamina::find((int)$l->id);
            if ($actual) $l->orden = (int)$actual->orden;
        }
        echo json_encode(['success' => true, 'visible' => (int)$l->visible, 'grupo' => $l->grupo, 'titulo' => $l->titulo, 'orden' => (int)$l->orden]);
        exit;
    }

    public static function moverLamina()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::laminaDe($proyecto);
        if ($l) $l->mover(($_POST['dir'] ?? '') === 'subir' ? -1 : 1);
        header('Location: /vplan/paquete?proyecto=' . $proyecto->id . '&id=' . ($l->paquete_id ?? ''));
        exit;
    }

    public static function duplicarLamina()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::laminaDe($proyecto);
        if ($l) {
            $copia = $l->duplicar();
            Vplan::asegurarRestricciones($copia, $proyecto);
            header('Location: /vplan/ver?proyecto=' . $proyecto->id . '&id=' . $copia->id . '&diseno=1');
            exit;
        }
        header('Location: /vplan?proyecto=' . $proyecto->id);
        exit;
    }

    public static function crear(Router $router)
    {
        $proyecto = proyecto_de_peticion(true);
        $paquete = self::paqueteDe($proyecto) ?? VplanPaquete::principal((int)$proyecto->id);
        self::formulario($router, $proyecto, new VplanLamina(['proyecto_id' => $proyecto->id, 'paquete_id' => $paquete->id]));
    }

    public static function editar(Router $router)
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::laminaDe($proyecto);
        if (!$l) {
            header('Location: /vplan?proyecto=' . $proyecto->id);
            exit;
        }
        self::formulario($router, $proyecto, $l);
    }

    private static function formulario(Router $router, $proyecto, VplanLamina $l)
    {
        $alertas = [];
        $bloques = $proyecto->getPartidasConActividades();
        $partidas = array_map(fn($b) => $b['partida'], $bloques);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $esNueva = !$l->id;
            if ($esNueva) {   // en una lámina existente la partida y las actividades se cambian en el bloque de tareas (modo diseño)
                $pid = filter_var($_POST['partida_id'] ?? null, FILTER_VALIDATE_INT);
                $partida = $pid ? Partida::find($pid) : null;
                $l->partida_id = $partida && (int)$partida->proyecto_id === (int)$proyecto->id ? $partida->id : null;
            } else {
                $partida = $l->partida_id ? Partida::find($l->partida_id) : null;
            }
            $l->titulo = trim($_POST['titulo'] ?? '') ?: ($partida ? $partida->nombre : '');
            [$l->ancho_mm, $l->alto_mm, $l->preset] = \Classes\VplanDiseno::tamanoDe($_POST);
            $l->supervisor = mb_substr(trim($_POST['supervisor'] ?? ''), 0, 200);
            $l->proyecto_id = $proyecto->id;
            if ($esNueva) {
                $paq = self::paqueteDe($proyecto) ?? VplanPaquete::principal((int)$proyecto->id);
                $l->paquete_id = $paq->id;
                $l->orden = VplanLamina::siguienteOrden((int)$paq->id);
            }
            $l->grupo = mb_substr(trim($_POST['grupo'] ?? $l->grupo), 0, 100);
            $sg = (int)($_POST['simbologia_grafico_id'] ?? 0);
            $simb = $sg ? \Model\Grafico::find($sg) : null;
            $l->simbologia_grafico_id = $simb && $simb->tipo === 'simbologia' && (int)$simb->proyecto_id === (int)$proyecto->id ? $simb->id : null;
            $alertas = $l->validar();

            // Actividades del bloque de tareas inicial: solo las de la partida elegida; todas o ninguna = partida completa
            $seleccion = [];
            if ($esNueva && $partida && $l->partida_id) {
                $idsPartida = [];
                foreach ($bloques as $b) if ((int)$b['partida']->id === (int)$partida->id) $idsPartida = array_map(fn($a) => (int)$a->id, $b['actividades']);
                $pedidas = array_unique(array_map('intval', (array)($_POST['actividades'] ?? [])));
                $seleccion = array_values(array_intersect($pedidas, $idsPartida));
                if ($pedidas && !$seleccion) $alertas['error'][] = 'Las actividades elegidas no pertenecen a la partida';
                if (count($seleccion) === count($idsPartida)) $seleccion = [];   // todas marcadas = partida completa
            }

            // Subidas que el servidor rechazó antes de llegar aquí (más pesadas que upload_max_filesize / post_max_size): avisar en vez de ignorarlas
            if (!empty($_SERVER['CONTENT_LENGTH']) && empty($_POST) && empty($_FILES)) {
                $alertas['error'][] = 'Las imágenes superan el tamaño máximo permitido por el servidor (' . ini_get('post_max_size') . ' en total). Reduce su tamaño e inténtalo de nuevo.';
            }
            foreach (['plano', 'simbologia'] as $campo) {
                $codigo = $_FILES[$campo]['error'] ?? UPLOAD_ERR_NO_FILE;
                if ($codigo === UPLOAD_ERR_INI_SIZE || $codigo === UPLOAD_ERR_FORM_SIZE) $alertas['error'][] = "La imagen de $campo pesa más de lo que permite el servidor (" . ini_get('upload_max_filesize') . ').';
                elseif (!in_array($codigo, [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true)) $alertas['error'][] = "No se pudo subir la imagen de $campo (error $codigo). Inténtalo de nuevo.";
            }
            foreach (['plano', 'simbologia'] as $campo) {
                $hay = $campo !== 'plano' && !empty($_FILES[$campo]['tmp_name']) && is_uploaded_file($_FILES[$campo]['tmp_name']);   // el plano se revisa aparte: puede ser PDF o de Archivo
                if ($hay && !in_array(mime_content_type($_FILES[$campo]['tmp_name']), ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
                    $alertas['error'][] = "La imagen de $campo debe ser jpg, png, webp o gif";
                }
            }
            $bytesNuevos = 0;
            foreach (['plano', 'simbologia'] as $campo) {
                if (!empty($_FILES[$campo]['tmp_name']) && is_uploaded_file($_FILES[$campo]['tmp_name'])) $bytesNuevos += (int)$_FILES[$campo]['size'];
            }
            if ($bytesNuevos && !\Classes\Almacenamiento::cabe((int)$proyecto->id, $bytesNuevos)) $alertas['error'][] = \Classes\Almacenamiento::mensajeLleno((int)$proyecto->id);
            $rutaPlano = null;
            $planoTemporal = false;
            $deArchivo = (int)($_POST['plano_archivo_id'] ?? 0);
            if (!$alertas && ($deArchivo || (!empty($_FILES['plano']['tmp_name']) && is_uploaded_file($_FILES['plano']['tmp_name'])))) {
                [$rutaPlano, $errorPlano, $planoTemporal] = self::planoDePeticion($proyecto, $_FILES['plano'] ?? null, $deArchivo, (int)($_POST['plano_pagina'] ?? 1));
                if ($errorPlano) $alertas['error'][] = $errorPlano;
            }
            if (!$alertas) {
                if ($rutaPlano) {
                    if ($nuevo = Imagenes::guardarGrande($rutaPlano)) {
                        VplanPlano::poner($l, $nuevo, ($_POST['marcas'] ?? '') !== 'borrar');
                        $planoNuevo = true;
                    }
                    if ($planoTemporal) @unlink($rutaPlano);
                }
                foreach (['plano', 'simbologia'] as $campo) {
                    if ($campo === 'plano' && $rutaPlano) continue;
                    if (!empty($_FILES[$campo]['tmp_name']) && is_uploaded_file($_FILES[$campo]['tmp_name'])) {
                        if ($nuevo = Imagenes::guardarGrande($_FILES[$campo]['tmp_name'])) {
                            VplanArchivos::soltar((int)$proyecto->id, [$l->$campo]);
                            $l->$campo = $nuevo;
                        }
                    } elseif (!empty($_POST['quitar_' . $campo])) {
                        if ($campo === 'plano') {
                            VplanPlano::quitar($l);
                        } else {
                            VplanArchivos::soltar((int)$proyecto->id, [$l->$campo]);
                            $l->$campo = null;
                        }
                    }
                }
                $r = $l->guardar();
                if (is_array($r)) $l->id = $r['id'];
                if ($esNueva) {
                    VplanLamina::normalizarPorGrupos((int)$l->paquete_id);   // la nueva queda al final de su grupo
                    $l->guardarSeleccion($seleccion);   // el diseño inicial (bloques) se arma con esto al abrir la lámina
                    if ($t = self::tablaInicial($proyecto, texto_param($_POST['tabla_inicial'] ?? ''), $l->titulo)) $l->agregarTabla((int)$t->id);
                }
                Vplan::asegurarRestricciones($l, $proyecto);
                // Tras crearla se entra directo al modo diseño (con la guía de 3 pasos): el usuario ve
                // la hoja vacía y dónde meter su plano y sus tablas, no una lámina terminada de golpe.
                // Con un plano nuevo y marcas conservadas, el editor vuelve a componer la imagen (plano + marcas) y regresa solo.
                $recomponer = !empty($planoNuevo) && $l->marcas_json ? '&modo=dibujar&auto=1' : '';
                header('Location: /vplan/ver?proyecto=' . $proyecto->id . '&id=' . $l->id . ($esNueva ? '&diseno=1&tour=1' : $recomponer));
                exit;
            }
        }
        $router->render('vplan/formulario', [
            'titulo' => $l->id ? 'Editar lámina' : 'Nueva lámina', 'proyecto' => $proyecto, 'lamina' => $l,
            'partidas' => $partidas, 'simbologias' => \Model\Grafico::simbologias((int)$proyecto->id), 'alertas' => $alertas, 'actividadesPorPartida' => self::actividadesPorPartida($proyecto, $bloques, $l),
            'hojasSheetflow' => $l->id ? [] : \Model\SheetflowHoja::resumen((int)$proyecto->id),
            'tablaInicial' => $_SERVER['REQUEST_METHOD'] === 'POST' ? texto_param($_POST['tabla_inicial'] ?? '') : (!empty($_GET['sheetflow']) ? 'sf:' . (int)$_GET['sheetflow'] : ''),
            'seleccion' => $_SERVER['REQUEST_METHOD'] === 'POST' ? array_map('intval', (array)($_POST['actividades'] ?? [])) : $l->seleccion(),
        ]);
    }

    /** Tabla con la que nace una lámina: una hoja de SheetFlow ya hecha («sf:id») o una nueva en blanco («nueva»); '' = ninguna */
    private static function tablaInicial($proyecto, string $valor, string $titulo): ?VplanTabla
    {
        if ($valor === 'nueva') {
            $h = \Classes\Sheetflow::crearHoja((int)$proyecto->id, $titulo !== '' ? $titulo : 'Tabla de lámina', null, $_SESSION['id'] ?? null);
        } elseif (preg_match('/^sf:(\d+)$/', $valor, $m)) {
            $h = \Model\SheetflowHoja::find((int)$m[1]);
            if (!$h || (int)$h->proyecto_id !== (int)$proyecto->id) return null;
        } else {
            return null;
        }
        return \Classes\Sheetflow::tablaVplanDe($h);
    }

    /**
     * Para el formulario: por partida, sus actividades con su número original y en qué OTRAS láminas ya se muestran.
     * Una lámina sin selección muestra toda su partida.
     */
    private static function actividadesPorPartida($proyecto, array $bloques, VplanLamina $actual): array
    {
        $porPartida = [];   // partida_id => [actividad_id|'*' => [títulos]]
        foreach (VplanLamina::deProyecto((int)$proyecto->id) as $o) {
            if (!$o->partida_id || (int)$o->id === (int)$actual->id) continue;
            $sel = $o->seleccion();
            foreach ($sel ?: ['*'] as $aid) $porPartida[(int)$o->partida_id][$aid][] = $o->titulo;
        }
        $out = [];
        foreach ($bloques as $bloque) {
            $p = $bloque['partida'];
            $lista = [];
            foreach ($bloque['actividades'] as $i => $a) {
                $en = array_merge($porPartida[(int)$p->id]['*'] ?? [], $porPartida[(int)$p->id][(int)$a->id] ?? []);
                $lista[] = ['id' => (int)$a->id, 'seq' => $i + 1, 'nombre' => $a->nombre, 'en' => array_values(array_unique($en))];
            }
            $out[(int)$p->id] = $lista;
        }
        return $out;
    }

    public static function eliminar()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::laminaDe($proyecto);
        $paquete = $l ? (int)$l->paquete_id : null;
        if ($l && puede_borrar_contenido($proyecto)) VplanPapelera::lamina($l);
        header('Location: ' . ($paquete ? '/vplan/paquete?proyecto=' . $proyecto->id . '&id=' . $paquete : '/vplan?proyecto=' . $proyecto->id));
        exit;
    }

    public static function ver(Router $router)
    {
        $proyecto = proyecto_de_peticion();
        $l = self::laminaDe($proyecto);
        if (!$l) {
            header('Location: /vplan?proyecto=' . $proyecto->id);
            exit;
        }
        if (!puede_gestionar_proyecto($proyecto) && !(int)$l->visible) {   // una lámina oculta solo la ve quien administra el Vplan
            header('Location: /vplan?proyecto=' . $proyecto->id);
            exit;
        }
        Vplan::asegurarRestricciones($l, $proyecto);   // mantiene al día la tabla y los rombos vinculados (también tras resolver/eliminar)
        $paquete = $l->paquete_id ? VplanPaquete::find($l->paquete_id) : null;
        $hermanas = $paquete ? $paquete->laminas(!puede_gestionar_proyecto($proyecto)) : [];
        $datos = Vplan::datos($l, $proyecto);
        $enLamina = array_map(fn($t) => (int)$t['tabla']->id, $datos['tablas']);
        $edita = puede_gestionar_proyecto($proyecto);
        $modo = (string)($_GET['modo'] ?? '');
        if (!in_array($modo, ['ver', 'acomodar', 'dibujar'], true)) $modo = !empty($_GET['diseno']) ? 'acomodar' : 'ver';
        if (!$edita && $modo !== 'ver') $modo = 'ver';
        $lz = self::lienzoDe($l, (int)($_GET['plano'] ?? 0));   // sobre qué plano se dibuja: el pedido, el principal o el primero que tenga imagen
        if (!$lz || !$lz->plano || (empty($_GET['plano']) && !$l->plano)) {
            $conImagen = array_filter($datos['planos'], fn($p) => (bool)$p->plano);
            $lz = $l->plano ? $l : (reset($conImagen) ?: null);
        }
        if ($modo === 'dibujar' && !$lz) $modo = 'ver';
        $planoId = $lz instanceof VplanPlanoAdicional ? (int)$lz->id : 0;
        $urlLamina = '/vplan/ver?proyecto=' . $proyecto->id . '&id=' . $l->id;
        $atrasados = array_keys(array_filter([0 => $l] + $datos['planos'], fn($x) => Vplan::coloresAtrasados($x, $datos['hash'])));
        $router->render('vplan/ver', $datos + [
            'titulo' => 'Vplan - ' . $l->titulo, 'proyecto' => $proyecto, 'lamina' => $l, 'paquete' => $paquete, 'hermanas' => $hermanas,
            'puedeEditar' => $edita, 'tablasDiseno' => $edita ? self::tablasParaDiseno($datos['tablas']) : [],
            'modoInicial' => $modo,
            'avisoQr' => preg_match('/^(\d{1,10})\.([0-9a-f]{6})?\.(\d{8})?$/', texto_param($_GET['qr'] ?? ''), $qr) ? \Classes\VplanQr::estado($l, (int)$qr[1], $qr[2] ?? '', $qr[3] ?? '') : null,
            'config' => $edita && $lz ? self::configMarcas($proyecto, $l, $datos, $urlLamina . ($planoId ? "&plano=$planoId" : '') . '&modo=' . (!empty($_GET['auto']) ? 'ver' : 'dibujar'), !empty($_GET['auto']), $lz) : null,
            'planoActual' => $planoId,
            'planosDibujo' => ($l->plano ? [0 => 'Plano principal'] : []) + array_intersect_key(VplanPlanoAdicional::nombres($datos['bloques']), array_filter($datos['planos'], fn($p) => (bool)$p->plano)),
            'revision' => $vigente = \Model\VplanRevision::vigente((int)$l->id), 'revisionCambios' => $vigente && $vigente->versiones !== VplanRevisiones::versiones($l),
            'notas' => array_map(fn($n) => $n->aArray(), \Model\VplanNota::deLamina((int)$l->id)),
            'catalogo' => array_values(array_filter(VplanTabla::deProyecto((int)$proyecto->id), fn($t) => !in_array((int)$t->id, $enLamina, true))),
            'catalogoTablas' => puede_gestionar_proyecto($proyecto) ? self::catalogoTablas($proyecto, $enLamina) : [],
            'navLaminas' => self::navLaminas($hermanas),
            'biblioteca' => puede_gestionar_proyecto($proyecto) ? ['simbolos' => \Model\Simbolo::paraEditor((int)$proyecto->id), 'graficos' => \Model\Grafico::paraInsertar((int)$proyecto->id), 'cajetines' => \Model\Cajetin::paraEditor((int)$proyecto->id), 'estampas' => \Model\Estampa::paraInsertar((int)$proyecto->id)] : [],
            'partidasDiseno' => puede_gestionar_proyecto($proyecto) ? self::partidasParaDiseno($proyecto) : [],
            'desactualizada' => $atrasados ? $urlLamina . ($atrasados[0] ? '&plano=' . $atrasados[0] : '') . '&modo=dibujar&auto=1' : null,
        ]);
    }

    /**
     * Valida y guarda una imagen subida (la simbología) en la lámina. Devuelve el mensaje de error o null.
     * Mismo criterio que el formulario de la lámina: tipo real, almacenamiento y re-codificación con Imagenes.
     */
    /** El plano sobre el que se trabaja: el de la lámina (0) o uno adicional suyo; null si no existe */
    private static function lienzoDe(VplanLamina $l, int $planoId): VplanLamina|VplanPlanoAdicional|null
    {
        if ($planoId <= 0) return $l;
        $p = VplanPlanoAdicional::find($planoId);
        return $p && (int)$p->lamina_id === (int)$l->id ? $p : null;
    }

    /**
     * El plano que llega en la petición: una imagen o un PDF subidos, o un documento de Archivo (`archivo_id`). De un PDF se
     * toma la página `pagina`. @return array{0:?string,1:?string,2:bool} [ruta lista para Imagenes, error, es temporal]
     */
    private static function planoDePeticion(\Model\Proyecto $proyecto, ?array $file, int $archivoId, int $pagina): array
    {
        if ($archivoId > 0) {
            $a = herramienta_permitida('archivos') ? \Model\Archivo::find($archivoId) : null;
            $ruta = $a && (int)$a->proyecto_id === (int)$proyecto->id ? $a->ruta() : null;
            if (!$ruta) return [null, 'Ese documento ya no está en Archivo.', false];
        } else {
            $codigo = $file['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($codigo === UPLOAD_ERR_INI_SIZE || $codigo === UPLOAD_ERR_FORM_SIZE) return [null, 'El plano pesa más de lo que permite el servidor (' . ini_get('upload_max_filesize') . ').', false];
            if ($codigo !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) return [null, 'No se pudo subir el plano. Inténtalo de nuevo.', false];
            $ruta = $file['tmp_name'];
        }
        if (\Classes\PdfRaster::esPdf($ruta)) {
            if (!\Classes\PdfRaster::disponible()) return [null, 'Este servidor no puede convertir PDF a imagen. Sube el plano como imagen (PNG o JPG).', false];
            $png = \Classes\PdfRaster::pagina($ruta, max(1, $pagina), 3840);
            return $png ? [$png, null, true] : [null, 'No se pudo leer esa página del PDF. Revisa que exista y que el archivo no tenga contraseña.', false];
        }
        if (!in_array(mime_content_type($ruta), ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) return [null, 'El plano debe ser una imagen (jpg, png, webp o gif) o un PDF.', false];
        return [$ruta, null, false];
    }

    /** GET /api/vplan/archivos — documentos de Archivo que pueden usarse como plano */
    public static function archivosPlano()
    {
        $proyecto = proyecto_de_peticion(true);
        $out = [];
        if (herramienta_permitida('archivos')) {
            foreach (\Model\Archivo::deProyecto((int)$proyecto->id) as $a) {
                $ext = $a->extension();
                if (in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif'], true)) $out[] = ['id' => (int)$a->id, 'nombre' => trim((string)($a->nombre ?: $a->archivo_original)), 'ext' => $ext, 'categoria' => (string)($a->categoria_nombre ?? '')];
            }
        }
        json_respuesta(['success' => true, 'archivos' => $out]);
    }

    private static function subirImagenLamina(\Model\Proyecto $proyecto, VplanLamina $l, string $campo, array $file): ?string
    {
        $codigo = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($codigo === UPLOAD_ERR_INI_SIZE || $codigo === UPLOAD_ERR_FORM_SIZE) return "La imagen de $campo pesa más de lo que permite el servidor (" . ini_get('upload_max_filesize') . ').';
        if ($codigo !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) return "No se pudo subir la imagen de $campo. Inténtalo de nuevo.";
        if (!in_array(mime_content_type($file['tmp_name']), ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) return "La imagen de $campo debe ser jpg, png, webp o gif";
        if (!\Classes\Almacenamiento::cabe((int)$proyecto->id, (int)$file['size'])) return \Classes\Almacenamiento::mensajeLleno((int)$proyecto->id);
        $nuevo = Imagenes::guardarGrande($file['tmp_name']);
        if (!$nuevo) return "No se pudo procesar la imagen de $campo.";
        VplanArchivos::soltar((int)$l->proyecto_id, [$l->$campo]);
        $l->$campo = $nuevo;
        return null;
    }

    /** POST /api/vplan/plano — sube o reemplaza el plano (o la simbología) desde la propia lámina, sin pasar por el formulario */
    public static function subirPlano()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::laminaDe($proyecto);
        header('Content-Type: application/json');
        if (!$l) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Lámina no encontrada']);
            exit;
        }
        $rechazar = function (string $error, array $mas = [], int $codigo = 422) { json_respuesta(['success' => false, 'error' => $error] + $mas, $codigo); };
        if (($_POST['campo'] ?? 'plano') === 'simbologia') {
            if ($error = self::subirImagenLamina($proyecto, $l, 'simbologia', $_FILES['imagen'] ?? [])) $rechazar($error);
            $l->guardar();
            json_respuesta(['success' => true, 'archivo' => $l->simbologia, 'recomponer' => false] + self::cargaHoja($proyecto, $l, true));
        }
        $lz = self::lienzoDe($l, (int)($_POST['plano'] ?? 0));
        if (!$lz) $rechazar('Ese plano ya no está en la lámina. Recarga la página.', [], 404);
        $marcas = texto_param($_POST['marcas'] ?? '');   // conservar | borrar; vacío = preguntar si la proporción cambió
        [$ruta, $error, $temporal] = self::planoDePeticion($proyecto, $_FILES['imagen'] ?? null, (int)($_POST['archivo_id'] ?? 0), (int)($_POST['pagina'] ?? 1));
        if ($error) $rechazar($error);
        $cambia = $marcas === '' && VplanPlano::cambiaProporcion($lz, $ruta);
        $lleno = !$cambia && !\Classes\Almacenamiento::cabe((int)$proyecto->id, (int)filesize($ruta));
        $nuevo = $cambia || $lleno ? null : Imagenes::guardarGrande($ruta);
        if ($temporal) @unlink($ruta);
        if ($cambia) $rechazar('El plano nuevo tiene otra proporción que el anterior.', ['proporcion' => true], 409);
        if ($lleno) $rechazar(\Classes\Almacenamiento::mensajeLleno((int)$proyecto->id));
        if (!$nuevo) $rechazar('No se pudo procesar la imagen del plano.');
        VplanPlano::poner($lz, $nuevo, $marcas !== 'borrar');
        $lz->guardar();
        Vplan::asegurarRestricciones($l, $proyecto);   // si la lámina ya tenía restricciones, el plano nuevo recibe sus rombos
        json_respuesta(['success' => true, 'archivo' => $lz->plano, 'plano' => (int)($_POST['plano'] ?? 0), 'recomponer' => (bool)$lz->marcas_json] + self::cargaHoja($proyecto, $l, true));
    }

    /**
     * La hoja (#vp-sheet) renderizada + el modelo de la lámina, para refrescarla sin recargar la página.
     * La usan el guardado del diseño, la inserción de tablas/recovery y la actualización en vivo.
     */
    private static function cargaHoja(\Model\Proyecto $proyecto, VplanLamina $lamina, bool $edita): array
    {
        $lamina->olvidarBloques();
        $datos = Vplan::datos($lamina, $proyecto);
        extract($datos + ['proyecto' => $proyecto, 'lamina' => $lamina, 'puedeEditar' => $edita, 'modoDiseno' => $edita]);
        ob_start();
        include __DIR__ . '/../views/vplan/_hoja.php';
        $html = ob_get_clean();
        $enLamina = array_map(fn($t) => (int)$t['tabla']->id, $datos['tablas']);
        return [
            'html' => $html,
            'bloques' => array_map(fn($b) => $b->aArray(), $lamina->bloques()),
            'tamano' => ['preset' => $lamina->preset, 'ancho_mm' => (int)$lamina->ancho_mm, 'alto_mm' => (int)$lamina->alto_mm],
            'guias' => $lamina->guias(),
            'recovery' => ['n' => (int)$lamina->recovery_n, 'max' => VplanLamina::MAX_RECOVERY],
            'tablas' => self::tablasParaDiseno($datos['tablas']),
            'catalogo' => $edita ? self::catalogoTablas($proyecto, $enLamina) : [],
            'hash' => (string)($datos['hash'] ?? ''),
            'version' => (string)($lamina->version_diseno ?? ''),
        ];
    }

    /** GET|POST /api/vplan/hoja — la hoja al día en JSON (quien solo ve la recibe sin campos editables) */
    public static function hojaParcial()
    {
        $proyecto = proyecto_de_peticion();
        $l = self::laminaDe($proyecto);
        header('Content-Type: application/json');
        $edita = $l && puede_gestionar_proyecto($proyecto);
        $lectura = !empty($_REQUEST['lectura']);   // presentación: sin campos editables aunque se pueda editar
        if (!$l || (!$edita && !(int)$l->visible)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Lámina no encontrada']);
            exit;
        }
        echo json_encode(['success' => true] + self::cargaHoja($proyecto, $l, $edita && !$lectura), JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** GET /vplan/sin-conexion — láminas guardadas en el equipo; la página no trae datos, los pone el navegador */
    public static function sinConexion(Router $router)
    {
        redirigir_si_no_auth();
        $router->render('vplan/sin-conexion', ['titulo' => t('Láminas guardadas'), 'publicoLayout' => true]);
    }

    /** GET /api/vplan/sin-conexion?proyecto=&id= — láminas visibles de un Vplan para guardarlas; con acceso=1 solo dice si aún se puede ver */
    public static function datosSinConexion()
    {
        if (!is_auth()) json_respuesta(['success' => false, 'error' => 'Inicia sesión para continuar'], 401);
        $q = VplanPaquete::find(filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT));
        $p = $q ? \Model\Proyecto::find((int)$q->proyecto_id) : null;
        if (!$p || (int)$p->id !== (int)($_GET['proyecto'] ?? 0) || !puede_ver_proyecto($p) || !herramienta_permitida('vplan')) json_respuesta(['success' => false, 'error' => 'Vplan no encontrado'], 404);
        $r = ['success' => true, 'usuario' => (int)$_SESSION['id'], 'id' => (int)$q->id, 'proyecto_id' => (int)$p->id];
        if (!empty($_GET['acceso'])) json_respuesta($r);
        $laminas = $q->laminas(true);
        if (!$laminas) json_respuesta(['success' => false, 'error' => 'Este Vplan no tiene láminas visibles'], 422);
        @set_time_limit(180);
        $img = [];
        $r += ['vplan' => (string)$q->nombre, 'proyecto' => (string)$p->nombre, 'fecha' => date('c'), 'caduca' => date('c', strtotime('+15 days')), 'laminas' => []];
        foreach ($laminas as $l) {
            $html = Vplan::sinEnlaces(Vplan::hojaSoloLectura($l, $p));
            if (preg_match_all('~/(?:uploads|build/img)/[^"\')\s]+~', $html, $m)) foreach ($m[0] as $u) $img[html_entity_decode($u)] = true;
            $r['laminas'][] = ['id' => (int)$l->id, 'titulo' => (string)$l->titulo, 'ancho' => (int)$l->ancho_mm, 'alto' => (int)$l->alto_mm, 'html' => $html];
        }
        header('Cache-Control: no-store');
        json_respuesta($r + ['imagenes' => array_keys($img)]);
    }

    /**
     * GET /vplan/qr — a donde lleva el código impreso. Sin sesión pide entrar y vuelve aquí; después abre la lámina con el
     * aviso de si la hoja impresa sigue vigente. El código no da permisos: valen los del usuario.
     */
    public static function qr()
    {
        $dato = fn(string $k, string $re) => preg_match($re, $x = texto_param($_GET[$k] ?? '')) ? $x : '';
        [$id, $r, $v, $d] = [(int)$dato('l', '/^\d{1,10}$/'), (int)$dato('r', '/^\d{1,10}$/'), $dato('v', '/^[0-9a-f]{6}$/'), $dato('d', '/^\d{8}$/')];
        if (!is_auth()) {
            $_SESSION['volver_qr'] = "/vplan/qr?l=$id&r=$r&v=$v&d=$d";
            header('Location: /login');
            exit;
        }
        $l = $id ? VplanLamina::find($id) : null;
        $p = $l ? \Model\Proyecto::find((int)$l->proyecto_id) : null;
        if (!$p || !puede_ver_proyecto($p) || !herramienta_permitida('vplan') || (!(int)$l->visible && !puede_gestionar_proyecto($p))) {
            header('Location: /dashboard?error=' . urlencode(t('Esa lámina ya no está disponible o tu cuenta no tiene acceso a ella.')));
            exit;
        }
        header('Location: /vplan/ver?proyecto=' . (int)$p->id . "&id=$id&qr=$r.$v.$d");
        exit;
    }

    /** Todas las tablas que se pueden insertar, de todos los tipos: las del catálogo y las hojas de SheetFlow que aún no son tabla del Vplan */
    private static function catalogoTablas($proyecto, array $enLamina): array
    {
        $out = [];
        $vinculadas = [];
        foreach (VplanTabla::deProyecto((int)$proyecto->id) as $t) {
            if ($t->sheetflow_id) $vinculadas[(int)$t->sheetflow_id] = true;
            $out[] = [
                'id' => (int)$t->id, 'nombre' => $t->etiqueta(), 'titulo' => $t->titulo, 'tipo' => $t->tipo, 'tipoNombre' => VplanTabla::TIPOS[$t->tipo] ?? $t->tipo,
                'filas' => count($t->filas()), 'sheetflow' => (bool)$t->sheetflow_id, 'enLamina' => in_array((int)$t->id, $enLamina, true),
            ];
        }
        foreach (\Model\SheetflowHoja::resumen((int)$proyecto->id) as $h) {
            if (isset($vinculadas[(int)$h['id']])) continue;
            $out[] = ['id' => 0, 'sheetflow_id' => (int)$h['id'], 'nombre' => $h['nombre'], 'titulo' => mb_strtoupper($h['nombre']), 'tipo' => 'sheetflow', 'tipoNombre' => 'SheetFlow (hoja nueva)',
                'filas' => (int)$h['filas'], 'sheetflow' => true, 'enLamina' => false];
        }
        return $out;
    }

    /** Miniaturas del navegador de láminas: cada lámina con sus bloques en % (más el plano si tiene) */
    private static function navLaminas(array $laminas): array
    {
        $out = [];
        foreach ($laminas as $h) {
            $out[] = [
                'lamina' => $h,
                'bloques' => array_map(fn($b) => ['tipo' => $b->tipo, 'x' => (float)$b->x, 'y' => (float)$b->y, 'w' => (float)$b->w, 'h' => (float)$b->h, 'oculto' => !empty($b->config()['oculto'])], $h->bloques()),
                'img' => $h->marcas_png ?: $h->plano,
            ];
        }
        return $out;
    }

    /** Configuración del editor de marcas (Konva): la comparten el editor del Vplan y la lámina unificada */
    private static function configMarcas(\Model\Proyecto $proyecto, VplanLamina $l, array $datos, string $volver, bool $auto = false, VplanLamina|VplanPlanoAdicional|null $lz = null): array
    {
        $lz ??= $l;
        $adicional = $lz instanceof VplanPlanoAdicional;
        return [
            'modo' => 'vplan',
            'lamina' => (int)$l->id, 'proyecto' => (int)$proyecto->id,
            'planoId' => $adicional ? (int)$lz->id : 0,
            'plano' => '/uploads/vplan/' . $lz->plano, 'nombre' => $l->titulo,
            'marcas' => $lz->marcas_json ? json_decode($lz->marcas_json, true) : null,
            'actividades' => array_map(fn($t) => ['id' => (int)$t['actividad']->id, 'seq' => $t['seq'], 'nombre' => $t['actividad']->nombre, 'estado' => $t['estado']], $datos['tareas']),
            'restricciones' => $datos['restricciones'],
            'simbolos' => \Model\Simbolo::paraEditor((int)$proyecto->id), 'graficos' => \Model\Grafico::paraInsertar((int)$proyecto->id),
            'urlSimbolos' => '/simbolos?proyecto=' . $proyecto->id,
            'cajetines' => \Model\Cajetin::paraEditor((int)$proyecto->id), 'proyectoNombre' => $proyecto->nombre, 'usuario' => (string)($_SESSION['nombre'] ?? ''),
            'destinos' => \Classes\EnlacesLamina::destinos((int)$proyecto->id),
            'vivos' => \Classes\MarcadoresVivos::datos((int)$proyecto->id),
            'materiales' => $adicional ? null : \Classes\MaterialesLamina::config($proyecto, $l),   // la tabla de instalación se arma con el plano principal
            'hash' => $datos['hash'],
            'version' => (string)($lz->version_marcas ?? ''),   // para avisar si otra sesión guardó mientras se dibujaba
            'auto' => $auto,
            'volver' => $volver,
        ];
    }

    /** Editor de marcas (Konva): desde la lámina unificada es el modo «Dibujar». Se conserva la URL por compatibilidad. */
    public static function editor(Router $router)
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::laminaDe($proyecto);
        if (!$l || !$l->plano) {
            header('Location: /vplan' . ($l ? '/ver?proyecto=' . $proyecto->id . '&id=' . $l->id : '?proyecto=' . $proyecto->id) . '&error=' . urlencode('Sube primero la imagen del plano'));
            exit;
        }
        header('Location: /vplan/ver?proyecto=' . $proyecto->id . '&id=' . $l->id . '&modo=dibujar' . (!empty($_GET['auto']) ? '&auto=1' : ''));
        exit;
    }

    /** Huella de las tablas de la lámina (datos de SheetFlow incluidos): la página la consulta para refrescarse sola */
    public static function versionTablas()
    {
        header('Content-Type: application/json');
        $l = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth() ? VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT)) : null;
        $proyecto = $l ? \Model\Proyecto::find($l->proyecto_id) : null;
        if (!$proyecto || !puede_ver_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        $huella = [];
        foreach ($l->tablas() as $t) $huella[] = [$t->id, $t->titulo, $t->campos(), $t->filas()] + ($t->esMateriales() ? [4 => $t->punch_config] : []);
        echo json_encode(['success' => true, 'version' => md5(json_encode([$huella, Vplan::huella($l, $proyecto)]))]);
        exit;
    }

    /** POST /api/vplan/desactualizadas — láminas visibles cuyos colores de avance son anteriores al último cambio (Centro de Exportación) */
    public static function desactualizadas()
    {
        $proyecto = proyecto_de_peticion(true);
        $out = [];
        foreach (VplanLamina::visiblesDeProyecto((int)$proyecto->id) as $l) {
            $planos = VplanPlanoAdicional::deLamina((int)$l->id);
            if (!$l->marcas_json && !$planos) continue;
            $d = Vplan::datos($l, $proyecto);
            foreach ([0 => $l] + $d['planos'] as $id => $x) if (Vplan::coloresAtrasados($x, $d['hash'])) { $out[] = ['id' => (int)$l->id, 'titulo' => $l->titulo, 'plano' => (int)$id]; break; }
        }
        json_respuesta(['success' => true, 'laminas' => $out]);
    }

    /** Guarda las marcas (JSON) y la imagen compuesta (plano + marcas) */
    public static function guardarMarcas()
    {
        header('Content-Type: application/json');
        $l = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth() ? VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT)) : null;
        $proyecto = $l ? \Model\Proyecto::find($l->proyecto_id) : null;
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        $lz = self::lienzoDe($l, (int)($_POST['plano'] ?? 0));
        if (!$lz) json_respuesta(['success' => false, 'error' => 'Ese plano ya no está en la lámina. Recarga la página.'], 404);
        $json = texto_param($_POST['json'] ?? '');
        // Las imágenes dentro de las marcas deben ser archivos subidos por el editor
        $bin = MarcasLienzo::binarioDePost('png');
        if (!MarcasLienzo::leer($json, '#^/uploads/vplan/[a-f0-9]{32}\.(png|jpg)$#', $bin, 30_000_000)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Datos no válidos']);
            exit;
        }
        $anterior = $lz->marcas_png ? (int)@filesize(Imagenes::CARPETA_VPLAN . '/' . basename($lz->marcas_png)) : 0;
        $nuevo = MarcasLienzo::guardarBinario($bin, 3840);
        if (!$nuevo) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Imagen no válida']);
            exit;
        }
        // Con la imagen ya lista se reserva la versión: si otra sesión guardó después de abrir esta, no se pisa su trabajo
        $version = $lz->reservarVersion('marcas', texto_param($_POST['version'] ?? ''), !empty($_POST['forzar']));
        if ($version === null) {
            Imagenes::eliminarVplan($nuevo);
            json_respuesta(['success' => false, 'conflicto' => true, 'error' => 'Esta lámina se guardó desde otra sesión después de que la abrieras.'], 409);
        }
        Imagenes::eliminarVplan($lz->marcas_png);
        // Las imágenes que ya no usa ninguna marca se borran días después: con «Deshacer» pueden volver
        VplanArchivos::soltar((int)$proyecto->id, array_diff(Grafico::imagenesDe($lz->marcas_json), Grafico::imagenesDe($json)));
        $lz->marcas_png = $nuevo;
        $lz->marcas_json = $json;
        $lz->marcas_estados_hash = Vplan::datos($l, $proyecto)['hash'];
        $lz->guardar();
        // Reconciliación tras guardar el cliente: retira rombos de restricciones ya resueltas/eliminadas y
        // agrega los de restricciones nuevas sin tocar la posición de los existentes.
        Vplan::asegurarRestricciones($l, $proyecto);
        $nuevoTam = (int)@filesize(Imagenes::CARPETA_VPLAN . '/' . $nuevo);
        \Classes\Almacenamiento::sumarCuentaProyecto($proyecto, $nuevoTam - $anterior);
        // La tabla de instalación de materiales se mantiene sola: si la lámina ya tiene una,
        // cada guardado de marcas agrega las actividades/subactividades nuevas (sin pisar lo capturado).
        $materiales = null;
        if ($lz === $l && \Classes\MaterialesLamina::tablaDe($proyecto, $l)) {
            try {
                \Classes\MaterialesLamina::sincronizar($proyecto, $l, false);
                $materiales = \Classes\MaterialesLamina::datos($proyecto, VplanLamina::find((int)$l->id));
            } catch (\Throwable $e) {
                error_log('Materiales Vplan (auto-sincronizar): ' . $e->getMessage());
            }
        }
        echo json_encode(['success' => true, 'version' => (string)$version] + ($materiales ? ['materiales' => $materiales] : []), JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Lámina y proyecto de una petición de revisiones; `$edita` exige poder editar */
    private static function laminaRevision(bool $edita): array
    {
        $proyecto = proyecto_de_peticion($edita);
        $l = self::laminaDe($proyecto);
        if (!$l || !VplanPlanoAdicional::disponible() || (!puede_gestionar_proyecto($proyecto) && !(int)$l->visible)) json_respuesta(['success' => false, 'error' => 'Lámina no encontrada'], 404);
        return [$proyecto, $l];
    }

    /** GET /api/vplan/revisiones — lista y código sugerido para la siguiente */
    public static function revisiones()
    {
        [, $l] = self::laminaRevision(false);
        json_respuesta(['success' => true, 'revisiones' => VplanRevisiones::lista($l), 'siguiente' => VplanRevisiones::siguiente(\Model\VplanRevision::vigente((int)$l->id)?->codigo)]);
    }

    /** POST /api/vplan/revision — accion=emitir (codigo, motivo) | restaurar (revision) */
    public static function revision()
    {
        [$proyecto, $l] = self::laminaRevision(true);
        $quien = ['id' => (int)($_SESSION['id'] ?? 0), 'nombre' => (string)($_SESSION['nombre'] ?? '')];
        if (($_POST['accion'] ?? '') === 'restaurar') {
            $r = \Model\VplanRevision::find((int)($_POST['revision'] ?? 0));
            if (!$r || (int)$r->lamina_id !== (int)$l->id) json_respuesta(['success' => false, 'error' => 'Esa revisión ya no existe'], 404);
            $res = VplanRevisiones::restaurar($l, $proyecto, $r, $quien);
        } else {
            Vplan::asegurarRestricciones($l, $proyecto);
            $res = VplanRevisiones::emitir($l, $proyecto, texto_param($_POST['codigo'] ?? ''), texto_param($_POST['motivo'] ?? ''), $quien);
        }
        if (!$res['ok']) json_respuesta(['success' => false, 'error' => $res['error']], 422);
        json_respuesta(['success' => true, 'omitidas' => $res['omitidas'] ?? 0, 'revisiones' => VplanRevisiones::lista(VplanLamina::find((int)$l->id))]);
    }

    /** POST /api/vplan/revision/eliminar — solo quien puede borrar contenido del proyecto */
    public static function revisionEliminar()
    {
        [$proyecto, $l] = self::laminaRevision(true);
        $r = \Model\VplanRevision::find((int)($_POST['revision'] ?? 0));
        if (!puede_borrar_contenido($proyecto)) json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        if ($r && (int)$r->lamina_id === (int)$l->id) {
            VplanRevisiones::eliminar($r, (int)$proyecto->id);
            \Classes\HistorialCambios::registrar((int)$proyecto->id, 'vplan', 'eliminado', "Revisión {$r->codigo} de la lámina «{$l->titulo}» eliminada", ['codigo' => $r->codigo], null, ['lamina', (int)$l->id, (string)$l->titulo]);
        }
        json_respuesta(['success' => true, 'revisiones' => VplanRevisiones::lista($l)]);
    }

    /** GET /vplan/revision/pdf — el PDF tal como se entregó */
    public static function revisionPdf()
    {
        [$proyecto, $l] = self::laminaRevision(false);
        if (!puede_descargar()) json_respuesta(['success' => false, 'error' => 'No autorizado'], 403);
        $r = \Model\VplanRevision::find((int)($_GET['revision'] ?? 0));
        $ruta = $r && (int)$r->lamina_id === (int)$l->id ? VplanRevisiones::rutaPdf($r, (int)$proyecto->id) : null;
        if (!$ruta) json_respuesta(['success' => false, 'error' => 'El PDF de esta revisión no está disponible'], 404);
        $nombre = preg_replace('/[^\p{L}\p{N} ._-]+/u', '_', $l->titulo . ' - Rev ' . $r->codigo) . '.pdf';
        header('Content-Type: application/pdf');
        header('X-Content-Type-Options: nosniff');
        header("Content-Disposition: inline; filename=\"revision.pdf\"; filename*=UTF-8''" . rawurlencode($nombre));
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }

    /** Agrega una columna de Recovery al final (Recovery, Recovery 02, 03…) o quita la última. Las fechas capturadas se conservan */
    public static function recoveryCols()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::laminaDe($proyecto);
        if ($l) {
            $n = (int)$l->recovery_n;
            $l->recovery_n = ($_POST['accion'] ?? '') === 'quitar' ? max(0, $n - 1) : min(VplanLamina::MAX_RECOVERY, $n + 1);
            $l->guardar();
            $l->reservarVersion('diseno', '', true);
        }
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => (bool)$l, 'n' => $l ? (int)$l->recovery_n : 0]);
            exit;
        }
        header('Location: /vplan/ver?proyecto=' . $proyecto->id . '&id=' . ($l->id ?? '') . (!empty($_POST['diseno']) ? '&diseno=1' : ''));
        exit;
    }

    /** Sube una imagen para usarla como marca dentro del editor */
    public static function subirImagen()
    {
        header('Content-Type: application/json');
        $l = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth() ? VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT)) : null;
        $proyecto = $l ? \Model\Proyecto::find($l->proyecto_id) : null;
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        MarcasLienzo::subirImagen($proyecto);
    }

    /** Agrega, quita o mueve una tabla adicional de la lámina */
    public static function tablaLamina()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::laminaDe($proyecto);
        $t = VplanTabla::find(filter_var($_POST['tabla_id'] ?? null, FILTER_VALIDATE_INT));
        if (!$t && $l && !empty($_POST['sheetflow_id'])) {   // hoja de SheetFlow: se crea (o reutiliza) su tabla de Vplan
            $h = \Model\SheetflowHoja::find(filter_var($_POST['sheetflow_id'], FILTER_VALIDATE_INT));
            if ($h && (int)$h->proyecto_id === (int)$proyecto->id) {
                $t = \Classes\Sheetflow::tablaVplanDe($h);
            }
        }
        $ok = false;
        if ($l && $t && (int)$t->proyecto_id === (int)$proyecto->id) {
            $ok = true;
            if (($_POST['accion'] ?? '') === 'quitar' && (int)$l->materiales_tabla_id === (int)$t->id) {
                $l->materiales_tabla_id = null;   // la tabla se puede volver a crear; la hoja de SheetFlow queda
                $l->guardar();
            }
            match ($_POST['accion'] ?? '') {
                'agregar' => $l->agregarTabla((int)(!empty($_POST['copia']) && !$t->esMateriales() ? $t->duplicar()->id : $t->id)),
                'quitar' => $l->quitarTabla((int)$t->id),
                'subir' => $l->moverTabla((int)$t->id, -1),
                'bajar' => $l->moverTabla((int)$t->id, 1),
                default => $ok = false,
            };
            if ($ok) $l->reservarVersion('diseno', '', true);   // otra sesión con el diseño abierto borraría el bloque nuevo al guardar
        }
        if (!empty($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => $ok]);
            exit;
        }
        header('Location: /vplan/ver?proyecto=' . $proyecto->id . '&id=' . ($l->id ?? '') . (!empty($_POST['diseno']) ? '&diseno=1' : ''));
        exit;
    }


    /** Partidas del proyecto con sus actividades (y su SEQ original), para elegir qué muestra un bloque de tareas */
    private static function partidasParaDiseno($proyecto): array
    {
        $subs = \Model\Subactividad::deProyecto((int)$proyecto->id);
        $out = [];
        foreach ($proyecto->getPartidasConActividades() as $bloque) {
            $p = $bloque['partida'];
            $out[] = ['id' => (int)$p->id, 'codigo' => (string)$p->codigo, 'nombre' => (string)$p->nombre, 'color' => (string)$p->color_bg,
                'actividades' => array_map(fn($a, $i) => [
                    'id' => (int)$a->id, 'seq' => $i + 1, 'nombre' => (string)$a->nombre,
                    'subs' => count($subs[(int)$a->id] ?? []),
                ], $bloque['actividades'], array_keys($bloque['actividades']))];
        }
        return $out;
    }

    private static function hex(?string $c): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', (string)$c) ? strtolower($c) : '';
    }

    /** Deja de la configuración de un bloque solo lo que su tipo entiende (y que sea válido para este proyecto) */
    private static function configDeBloque(string $tipo, array $c, $proyecto, VplanLamina $l): array
    {
        $out = self::configBase($tipo, $c, $proyecto, $l);
        if (!empty($c['bloqueado'])) $out['bloqueado'] = true;
        $nombre = mb_substr(trim(str_replace(["\r", "\n"], ' ', (string)($c['nombre'] ?? ''))), 0, 60);
        if ($nombre !== '') $out['nombre'] = $nombre;
        return $out;
    }

    private static function configBase(string $tipo, array $c, $proyecto, VplanLamina $l): array
    {
        $texto = fn($k, $max = 1000) => mb_substr(str_replace("\r", '', trim((string)($c[$k] ?? ''))), 0, $max);
        $num = fn($k, $min, $max, $def) => isset($c[$k]) && is_numeric($c[$k]) ? max($min, min($max, (float)$c[$k])) : $def;
        $alinear = in_array($c['alinear'] ?? '', ['izquierda', 'centro', 'derecha'], true) ? $c['alinear'] : null;
        switch ($tipo) {
            case 'titulo': case 'supervisor': case 'fecha': case 'texto':
                $out = ['texto' => $texto('texto'), 'tamano' => (float)($c['tamano'] ?? 0) > 0 ? $num('tamano', 3, 120, 0) : 0, 'negrita' => !empty($c['negrita']), 'color' => self::hex($c['color'] ?? '')];
                if ($alinear) $out['alinear'] = $alinear;
                return $out;
            case 'logo':
                return ['cual' => ($c['cual'] ?? '') === 'empresa' ? 'empresa' : 'contratista'] + ($alinear ? ['alinear' => $alinear] : []);
            case 'tareas':
                $fuentes = [];
                foreach (array_slice((array)($c['fuentes'] ?? []), 0, 40) as $f) {
                    $p = Partida::find((int)($f['partida'] ?? 0));
                    if (!$p || (int)$p->proyecto_id !== (int)$proyecto->id) continue;
                    $ids = array_map(fn($a) => (int)$a->id, $p->getActividades());
                    $sel = isset($f['actividades']) && is_array($f['actividades']) ? array_values(array_intersect(array_map('intval', $f['actividades']), $ids)) : null;
                    $fuentes[] = ['partida' => (int)$p->id, 'actividades' => $sel && count($sel) < count($ids) ? $sel : null];
                }
                $out = ['fuentes' => $fuentes, 'seq' => ($c['seq'] ?? '') === 'partida' ? 'partida' : 'continuo', 'subactividades' => !empty($c['subactividades']), 'titulo' => $texto('titulo', 200), 'color' => self::hex($c['color'] ?? '')];
                if ($filtro = \Classes\VplanTareas::filtro($c)) $out['filtro'] = $filtro;
                if (is_numeric($c['recovery'] ?? null)) $out['recovery'] = \Classes\VplanDiseno::recoveryDe($c, 0);
                $cols = \Classes\VplanDiseno::columnasTexto($c);
                if ($cols) {   // columnas de texto propias y el orden horizontal de todas las columnas
                    $out['columnas'] = $cols;
                    $out['orden'] = \Classes\VplanDiseno::ordenTareas(['columnas' => $cols, 'orden' => $c['orden'] ?? []]);
                } elseif (!empty($c['orden'])) {
                    $out['orden'] = \Classes\VplanDiseno::ordenTareas(['orden' => $c['orden']]);
                }
                return $out;
            case 'tabla':
                return ['tabla_id' => (int)($c['tabla_id'] ?? 0)];
            case 'imagen':   // copia propia de un símbolo o simbología, subida con /api/vplan/imagen
                $arch = basename((string)($c['archivo'] ?? ''));
                $vinc = \Classes\ImagenVinculada::valida($c['ref'] ?? null) ? ['ref' => $c['ref'], 'refv' => preg_replace('/[^A-Za-z0-9._-]/', '', (string)($c['refv'] ?? ''))] : [];
                return ['archivo' => preg_match('/^[A-Za-z0-9._-]+$/', $arch) && is_file(Imagenes::CARPETA_VPLAN . '/' . $arch) ? $arch : ''] + $vinc + ($alinear ? ['alinear' => $alinear] : []);
            case 'cajetin':
                $cid = (int)($c['cajetin_id'] ?? 0);
                $ok = $cid === 0 || (($cj = \Model\Cajetin::find($cid)) && (int)$cj->proyecto_id === (int)$proyecto->id);
                return ['cajetin_id' => $ok ? $cid : 0, 'tamano' => (float)($c['tamano'] ?? 0) > 0 ? $num('tamano', 3, 60, 0) : 0];
            case 'estampa':   // estampa inteligente: cuál, fecha fija (o la de hoy), actividad y valores de sus atributos editables para este bloque
                $eid = (int)($c['estampa_id'] ?? 0);
                $ok = $eid > 0 && \Model\Estampa::disponible() && ($es = \Model\Estampa::find($eid)) && (int)$es->proyecto_id === (int)$proyecto->id;
                $f = (string)($c['fecha'] ?? '');
                $act = (int)($c['actividad_id'] ?? 0);
                $atrs = $ok ? \Classes\Estampas::limpiarOverridesAtributos($es->config(), is_array($c['estampa_atributos'] ?? null) ? $c['estampa_atributos'] : []) : [];
                return ['estampa_id' => $ok ? $eid : 0, 'fecha_modo' => ($c['fecha_modo'] ?? '') === 'fija' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) ? 'fija' : 'hoy',
                    'fecha' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) ? $f : '', 'actividad_id' => $act > 0 && Partida::consultarSQL("SELECT p.* FROM partidas p JOIN actividades a ON a.partida_id = p.id WHERE a.id = $act AND p.proyecto_id = " . (int)$proyecto->id) ? $act : 0,
                    'estampa_atributos' => $atrs];
            case 'qr':
                return ['texto' => str_replace("\n", ' ', $texto('texto', 60)), 'sin_texto' => !empty($c['sin_texto'])];
            case 'plano':   // sin plano_id = el principal; `adicional` pide crear su registro al guardar
                $pid = (int)($c['plano_id'] ?? 0);
                if ($pid) return self::lienzoDe($l, $pid) ? ['plano_id' => $pid] : ['adicional' => true];
                return !empty($c['adicional']) ? ['adicional' => true] : [];
            default:   // simbologia, schedule
                return $alinear ? ['alinear' => $alinear] : [];
        }
    }

    /** Datos de las tablas de la lámina para el panel de Acomodar: título y, en la de materiales, qué muestra */
    private static function tablasParaDiseno(array $tablas): array
    {
        $out = [];
        foreach ($tablas as $t) {
            $x = $t['tabla'];
            $out[(int)$x->id] = ['titulo' => $x->etiqueta(), 'tipo' => $x->tipo] + ($x->esMateriales() ? ['materiales' => \Classes\MaterialesMedidas::config($x->punch_config) + ['columnas' => $x->columnasOtro()]] : []);
        }
        return $out;
    }

    /** Copia independiente de una tabla del proyecto, ya ligada a la lámina (sin bloque todavía); null si ahí no se puede */
    private static function copiarTabla(VplanLamina $l, int $id): ?int
    {
        $t = $id ? VplanTabla::find($id) : null;
        if (!$t || (int)$t->proyecto_id !== (int)$l->proyecto_id || $t->esMateriales()) return null;
        // La de restricciones se numera por lámina: dos dirían lo mismo
        if ($t->tipo === 'restricciones' && array_filter($l->tablas(), fn($x) => $x->tipo === 'restricciones')) return null;
        $n = $t->duplicar();
        if ($t->esAutoGenerada()) $n->marcarAutoGenerada(true);
        VplanLamina::ejecutar('INSERT INTO vplan_lamina_tablas (lamina_id, tabla_id, orden) SELECT ' . (int)$l->id . ', ' . (int)$n->id . ', COALESCE(MAX(orden), 0) + 1 FROM vplan_lamina_tablas WHERE lamina_id = ' . (int)$l->id);
        return (int)$n->id;
    }

    /**
     * Guarda el diseño de la lámina: tamaño de la hoja y bloques (posición, tamaño y configuración).
     * Los bloques que ya no vienen se eliminan; un bloque de tabla que se quita saca la tabla de la lámina.
     */
    public static function guardarDiseno()
    {
        header('Content-Type: application/json');
        $l = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth() ? VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT)) : null;
        $proyecto = $l ? \Model\Proyecto::find($l->proyecto_id) : null;
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        $datos = json_decode(texto_param($_POST['diseno'] ?? ''), true);
        if (!is_array($datos) || !is_array($datos['bloques'] ?? null) || count($datos['bloques']) > 80) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Diseño no válido']);
            exit;
        }
        if ($l->reservarVersion('diseno', texto_param($_POST['version'] ?? ''), !empty($_POST['forzar'])) === null) {
            json_respuesta(['success' => false, 'conflicto' => true, 'error' => 'El diseño de esta lámina se guardó desde otra sesión después de que la abrieras.'], 409);
        }
        $actuales = [];
        foreach ($l->bloques() as $b) $actuales[(int)$b->id] = $b;
        $imagenesDe = fn(array $bs) => array_filter(array_map(fn($b) => $b->tipo === 'imagen' ? ($b->config()['archivo'] ?? '') : '', $bs));
        $imagenesAntes = $imagenesDe($actuales);
        $miembros = array_map(fn($t) => (int)$t->id, $l->tablas());
        $antes = md5(json_encode(array_map(fn($b) => $b->tipo === 'tareas' ? [($b->config()['fuentes'] ?? []), !empty($b->config()['subactividades'])] : null, $l->bloques())));

        $conservados = [];
        $nuevos = [];
        $clavePorBloque = [];   // clave del cliente => id guardado (para que el modo diseño actualice su modelo sin recargar)
        $planosVistos = [];
        $z = 0;
        foreach ($datos['bloques'] as $in) {
            $tipo = (string)($in['tipo'] ?? '');
            if (!isset(VplanBloque::TIPOS[$tipo])) continue;
            $id = (int)($in['id'] ?? 0);
            $b = $actuales[$id] ?? null;
            if ($b && $b->tipo !== $tipo) $b = null;
            if (!$b && $tipo === 'tabla') {   // las tablas se agregan desde su lista; aquí solo llegan las que se pegaron de otro bloque
                $copia = !empty($in['config']['copiar']) ? self::copiarTabla($l, (int)($in['config']['tabla_id'] ?? 0)) : null;
                if (!$copia) continue;
                $in['config']['tabla_id'] = $miembros[] = $copia;
            }
            $b ??= new VplanBloque(['lamina_id' => $l->id, 'tipo' => $tipo]);
            $cfg = self::configDeBloque($tipo, (array)($in['config'] ?? []), $proyecto, $l);
            if (!empty($in['config']['oculto'])) $cfg['oculto'] = true;
            if ($tipo === 'plano') {   // un solo bloque para el principal y uno por cada plano adicional
                if (!empty($cfg['adicional'])) {
                    unset($cfg['adicional']);
                    $previo = $b->id ? (int)($b->config()['plano_id'] ?? 0) : 0;
                    $nuevoPlano = $previo ? self::lienzoDe($l, $previo) : (count($planosVistos) <= VplanPlanoAdicional::MAX ? VplanPlanoAdicional::crearEn($l) : null);
                    if (!$nuevoPlano) continue;
                    $cfg['plano_id'] = (int)$nuevoPlano->id;
                }
                $clavePlano = (int)($cfg['plano_id'] ?? 0);
                if (isset($planosVistos[$clavePlano])) continue;
                $planosVistos[$clavePlano] = true;
            }
            if ($tipo === 'tabla' && !in_array($cfg['tabla_id'], $miembros, true)) continue;
            $clamp = fn($v, $min, $max) => round(max($min, min($max, is_numeric($v) ? (float)$v : $min)), 3);
            $b->w = $clamp($in['w'] ?? 10, 1, 100);
            $b->h = $clamp($in['h'] ?? 5, 0.5, 100);
            $b->x = $clamp($in['x'] ?? 0, 0, 100 - (float)$b->w);
            $b->y = $clamp($in['y'] ?? 0, 0, 100 - (float)$b->h);
            $b->z = $z++;
            $b->setConfig($cfg);
            $nuevos[] = $b;
            $clave = substr(preg_replace('/[^a-z0-9_-]/i', '', (string)($in['clave'] ?? '')), 0, 20);
            if ($clave !== '') $clavePorBloque[spl_object_id($b)] = $clave;
            if ($b->id) $conservados[(int)$b->id] = true;
        }
        foreach ($actuales as $id => $b) {
            if (isset($conservados[$id])) continue;
            if ($b->tipo === 'tabla') $l->quitarTabla((int)($b->config()['tabla_id'] ?? 0));
            else $b->eliminar();
        }
        foreach ($nuevos as $b) {
            $r = $b->guardar();
            if (is_array($r)) $b->id = $r['id'];
        }

        if (isset($datos['tamano']) && is_array($datos['tamano'])) {
            [$l->ancho_mm, $l->alto_mm, $l->preset] = \Classes\VplanDiseno::tamanoDe($datos['tamano']);
        }
        if (isset($datos['guias']) && is_array($datos['guias'])) {
            $guias = [];
            foreach (array_slice($datos['guias'], 0, 60) as $g) {
                if (!is_array($g) || !in_array($g['eje'] ?? '', ['v', 'h'], true) || !isset($g['pos']) || !is_numeric($g['pos'])) continue;
                $nombre = mb_substr(trim(str_replace(["\r", "\n"], ' ', (string)($g['nombre'] ?? ''))), 0, 60);
                $guias[] = ['id' => substr(preg_replace('/[^a-z0-9]/i', '', (string)($g['id'] ?? '')) ?: bin2hex(random_bytes(3)), 0, 12), 'eje' => $g['eje'],
                    'pos' => round(max(-50, min(150, (float)$g['pos'])), 3), 'visible' => ($g['visible'] ?? true) !== false, 'bloqueada' => !empty($g['bloqueada']), 'nombre' => $nombre];
            }
            $l->guias_json = $guias ? json_encode($guias, JSON_UNESCAPED_UNICODE) : null;
        }
        $l->olvidarBloques();
        VplanPlanoAdicional::anotarSueltos($l);
        VplanArchivos::soltar((int)$proyecto->id, array_diff($imagenesAntes, $imagenesDe($l->bloques())));
        $despues = md5(json_encode(array_map(fn($b) => $b->tipo === 'tareas' ? [($b->config()['fuentes'] ?? []), !empty($b->config()['subactividades'])] : null, $l->bloques())));
        if ($antes !== $despues) $l->restr_auto = 0;   // otras actividades: se reevalúan las restricciones
        $l->guardar();
        Vplan::asegurarRestricciones($l, $proyecto);
        $respuesta = ['success' => true];
        if (!empty($_POST['html'])) {   // el modo diseño pide la hoja al día para refrescarla sin recargar
            $ids = [];
            foreach ($nuevos as $b) if (isset($clavePorBloque[spl_object_id($b)])) $ids[$clavePorBloque[spl_object_id($b)]] = (int)$b->id;
            $respuesta += ['ids' => $ids] + self::cargaHoja($proyecto, $l, true);
        }
        echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Tamaño de letra (en cqw) con el que la tabla de cada bloque cabe en su caja.
     * El modo diseño lo pide al terminar de redimensionar, así la lámina muestra la misma letra que
     * verán la vista y el PDF sin tener que guardar: mismas llamadas que hace `_hoja.php`.
     * @param POST lamina, bloques (JSON: [{clave, tipo, x, y, w, h, config}]), ancho, alto (mm de la hoja)
     */
    public static function escalaBloque()
    {
        header('Content-Type: application/json');
        $l = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth() ? VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT)) : null;
        $proyecto = $l ? \Model\Proyecto::find($l->proyecto_id) : null;
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        $in = json_decode(texto_param($_POST['bloques'] ?? ''), true);
        if (!is_array($in) || count($in) > 80) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Bloques no válidos']);
            exit;
        }
        $num = fn($v, $def) => is_numeric($v) ? (float)$v : $def;
        $hoja = clone $l;   // tamaño de la hoja como quedó en el editor (aún sin guardar); nunca se guarda
        if (is_numeric($_POST['ancho'] ?? null)) $hoja->ancho_mm = (int)$_POST['ancho'];
        if (is_numeric($_POST['alto'] ?? null)) $hoja->alto_mm = (int)$_POST['alto'];

        $sinteticos = [];
        foreach ($in as $x) {
            $tipo = (string)($x['tipo'] ?? '');
            $clave = (string)($x['clave'] ?? '');
            if ($clave === '' || !in_array($tipo, ['tareas', 'tabla'], true)) continue;
            $b = new VplanBloque(['lamina_id' => (int)$l->id, 'tipo' => $tipo,
                'x' => $num($x['x'] ?? null, 0), 'y' => $num($x['y'] ?? null, 0),
                'w' => $num($x['w'] ?? null, 10), 'h' => $num($x['h'] ?? null, 5)]);
            $b->setConfig(self::configDeBloque($tipo, (array)($x['config'] ?? []), $proyecto, $l));
            $sinteticos[$clave] = $b;
        }
        $escala = [];
        if ($sinteticos) {
            // Los mismos datos que pinta la vista (con las restricciones numeradas) y los bloques del editor
            $datos = Vplan::datos($l, $proyecto, array_merge($l->bloques(), array_values($sinteticos)));
            $cqw = fn($pt) => round($pt / 1224.57 * 100, 4) . 'cqw';
            foreach ($sinteticos as $clave => $b) {
                try {
                    if ($b->tipo === 'tareas') {
                        $td = $datos['porBloque'][spl_object_id($b)] ?? null;
                        if (!$td) continue;
                        $fz = \Classes\VplanDiseno::ESCALAS[\Classes\VplanDiseno::escalaTareas($hoja, $b, $td, (int)$td['nRec'])][1];
                    } else {
                        $bt = $datos['tablasPorId'][(int)($b->config()['tabla_id'] ?? 0)] ?? null;
                        if (!$bt) continue;
                        [$fz] = \Classes\VplanDiseno::medidasTabla($hoja, $b, $bt, 0);
                    }
                    $escala[$clave] = $cqw($fz);
                } catch (\Throwable $e) {
                    error_log('Vplan escala de bloque: ' . $e->getMessage());
                }
            }
        }
        echo json_encode(['success' => true, 'escala' => $escala]);
        exit;
    }

    /** Vuelve al diseño estándar de la hoja (conserva el contenido del primer bloque de tareas y las tablas) */
    public static function restablecerDiseno()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::laminaDe($proyecto);
        if ($l) {
            $fuentes = null;
            $seq = 'continuo';
            foreach ($l->bloques() as $b) {
                if ($b->tipo === 'tareas') { $fuentes = $b->config()['fuentes'] ?? null; $seq = $b->config()['seq'] ?? 'continuo'; break; }
            }
            \Model\VplanBloque::ejecutar("DELETE FROM vplan_bloques WHERE lamina_id = " . (int)$l->id);
            $l->olvidarBloques();
            foreach (\Classes\VplanDiseno::porDefecto($l, $fuentes, $seq) as $b) {
                $b->lamina_id = $l->id;
                $b->guardar();
            }
            VplanPlanoAdicional::anotarSueltos($l);
            $l->olvidarBloques();
            $l->reservarVersion('diseno', '', true);
        }
        header('Location: /vplan/ver?proyecto=' . $proyecto->id . '&id=' . ($l->id ?? '') . '&diseno=1');
        exit;
    }

    /** POST /api/vplan/punto — registra un punch, RFI, restricción o foto desde un punto del plano y deja su marcador */
    public static function punto()
    {
        $proyecto = proyecto_de_peticion(true);
        $l = self::laminaDe($proyecto);
        $lz = $l ? self::lienzoDe($l, (int)($_POST['plano'] ?? 0)) : null;
        if (!$lz) json_respuesta(['success' => false, 'error' => 'La lámina o el plano ya no existen. Recarga la página.'], 404);
        $d = [];
        foreach (['texto', 'detalle', 'actividad_id', 'severidad', 'responsable', 'fecha_limite', 'tipo_id'] as $k) $d[$k] = texto_param($_POST[$k] ?? '');
        $r = \Classes\VplanPunto::crear($proyecto, $l, $lz, texto_param($_POST['tipo'] ?? ''), (float)texto_param($_POST['x'] ?? ''), (float)texto_param($_POST['y'] ?? ''), $d, is_array($_FILES['foto'] ?? null) && !is_array($_FILES['foto']['name']) ? $_FILES['foto'] : null);
        json_respuesta(['success' => $r['ok']] + $r, $r['ok'] ? 200 : 422);
    }

    /** Guarda una fecha de recovery de una actividad en la lámina */
    public static function recovery()
    {
        header('Content-Type: application/json');
        $l = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth() ? VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT)) : null;
        $proyecto = $l ? \Model\Proyecto::find($l->proyecto_id) : null;
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        $act = \Model\Actividad::find(filter_var($_POST['actividad'] ?? null, FILTER_VALIDATE_INT));
        $v = trim(texto_param($_POST['valor'] ?? ''));
        $d = $v === '' ? null : \DateTime::createFromFormat('Y-m-d', $v);
        $n = filter_var($_POST['n'] ?? null, FILTER_VALIDATE_INT);
        if (!$act || !$n || $n < 1 || $n > VplanLamina::MAX_RECOVERY || !in_array($_POST['campo'] ?? '', ['inicio', 'fin'], true) || ($v !== '' && (!$d || $d->format('Y-m-d') !== $v))) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Dato no válido']);
            exit;
        }
        if (!in_array((int)$act->id, array_map(fn($t) => (int)$t['actividad']->id, Vplan::datos($l, $proyecto)['tareas']), true)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'La actividad no está en esta lámina']);
            exit;
        }
        $l->guardarRecovery((int)$act->id, (int)$n, $_POST['campo'], $v === '' ? null : $v);
        echo json_encode(['success' => true]);
        exit;
    }

    /** Guarda el texto de una columna propia de un bloque de tareas para una actividad */
    public static function textoColumna()
    {
        header('Content-Type: application/json');
        $l = $_SERVER['REQUEST_METHOD'] === 'POST' && is_auth() ? VplanLamina::find(filter_var($_POST['lamina'] ?? null, FILTER_VALIDATE_INT)) : null;
        $proyecto = $l ? \Model\Proyecto::find($l->proyecto_id) : null;
        if (!$proyecto || !puede_gestionar_proyecto($proyecto)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'No autorizado']);
            exit;
        }
        $act = \Model\Actividad::find(filter_var($_POST['actividad'] ?? null, FILTER_VALIDATE_INT));
        $col = texto_param($_POST['col'] ?? '');
        $ids = [];
        foreach ($l->bloques() as $b) if ($b->tipo === 'tareas') foreach (\Classes\VplanDiseno::columnasTexto($b->config()) as $c) $ids[$c['id']] = true;
        if (!$act || !isset($ids[$col]) || !in_array((int)$act->id, array_map(fn($t) => (int)$t['actividad']->id, Vplan::datos($l, $proyecto)['tareas']), true)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Dato no válido']);
            exit;
        }
        $l->guardarTextoColumna((int)$act->id, $col, str_replace(["\r", "\n"], ' ', trim(texto_param($_POST['valor'] ?? ''))));
        echo json_encode(['success' => true]);
        exit;
    }
}
