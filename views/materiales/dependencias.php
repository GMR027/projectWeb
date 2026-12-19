<?php
// Variables: $proyecto, $datos, $puedeEditar
require_once __DIR__ . '/../templates/herramientas-proyecto.php';
$modos = [
    'apagado' => ['fa-toggle-off', 'Apagado', 'Las relaciones se guardan y se ven, pero no se reprograma nada.'],
    'informativo' => ['fa-eye', 'Informativo', 'Muestra qué materiales bloquean actividades y cuánto se atrasarían. Nunca mueve fechas.'],
    'automatico' => ['fa-wand-magic-sparkles', 'Automático', 'Empuja las actividades hasta que sus materiales estén disponibles. Siempre con vista previa y opción de deshacer.'],
];
?>
<?php pestanas_herramienta('materiales', '/materiales/dependencias', $proyecto); ?>
<?php if (!empty($_GET['error'])): ?><div class="alerta alerta-error" role="alert"><?php echo s((string)$_GET['error']); ?></div><?php endif; ?>
<div class="page-header md-cab">
    <div>
        <h2><i class="fa-solid fa-diagram-project"></i> Dependencias de materiales</h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · conecta qué material necesita de otros antes de poder usarse o instalarse. Un material puede requerir varios a la vez.</p>
        <div class="herr-meta">
            <span class="herr-chip"><i class="fa-solid fa-cubes"></i><b><?php echo count($datos['materiales']); ?></b> materiales</span>
            <span class="herr-chip herr-chip-suave"><i class="fa-solid fa-link"></i><b><?php echo (int)$datos['resumen']['relaciones']; ?></b> relaciones</span>
            <span class="herr-chip<?php echo $datos['resumen']['materiales_bloqueados'] ? '' : ' herr-chip-suave'; ?>"><i class="fa-solid fa-lock"></i><b><?php echo (int)$datos['resumen']['materiales_bloqueados']; ?></b> bloqueados</span>
        </div>
    </div>
    <div class="md-cab-acciones">
        <a href="/materiales?proyecto=<?php echo (int)$proyecto->id; ?>" class="btn btn-ghost"><i class="fa-solid fa-cubes"></i> Catálogo</a>
        <?php if (puede_descargar() && !es_demo()): ?>
            <details class="md-exportar" id="md-exportar-grupo">
                <summary class="btn btn-ghost" title="Exportar a PDF la trazabilidad, el índice de materiales finales, las fotos y los anexos"><i class="fa-regular fa-file-pdf"></i> Exportar PDF</summary>
                <div class="md-exportar-menu" role="menu">
                    <a href="/materiales/dependencias/exportar?proyecto=<?php echo (int)$proyecto->id; ?>" id="md-exportar" role="menuitem"><i class="fa-regular fa-file-pdf"></i><span><strong>Reporte completo</strong><small>Mapa y trazabilidad de todos los materiales (respeta filtros y cadena aislada).</small></span></a>
                    <a href="#" id="md-exportar-seleccion" role="menuitem" aria-disabled="true"><i class="fa-solid fa-crosshairs"></i><span><strong>Solo el material seleccionado + sus dependencias</strong><small id="md-exportar-sel-txt">Selecciona primero un material en el mapa para exportar la vista actual con él resaltado y sus conexiones.</small></span></a>
                </div>
            </details>
        <?php endif; ?>
        <?php if ($puedeEditar): ?>
            <button type="button" class="btn btn-ghost" id="md-sugerir"><i class="fa-solid fa-wand-magic-sparkles"></i> Sugerir actividades</button>
            <button type="button" class="btn btn-ghost" id="md-deshacer" hidden><i class="fa-solid fa-rotate-left"></i> Deshacer</button>
            <button type="button" class="btn btn-ghost md-btn-alerta" id="md-reprogramar" hidden><i class="fa-solid fa-calendar-check"></i> <span>Revisar y reprogramar</span></button>
        <?php endif; ?>
    </div>
</div>

<div class="md-modos">
    <div class="md-modos-seg" role="radiogroup" aria-label="Modo de dependencias de materiales">
        <?php foreach ($modos as $k => [$ic, $nom, $desc]): ?>
            <button type="button" class="md-modo" data-modo="<?php echo $k; ?>" data-desc="<?php echo s($desc); ?>" role="radio" aria-checked="false" title="<?php echo s($desc); ?>"<?php echo $puedeEditar ? '' : ' disabled'; ?>>
                <i class="fa-solid <?php echo $ic; ?>"></i><strong><?php echo s($nom); ?></strong>
            </button>
        <?php endforeach; ?>
    </div>
    <p class="md-modo-desc" id="md-modo-desc"><i class="fa-solid fa-circle-info"></i><span></span></p>
</div>

<div id="md-aviso" class="md-aviso" hidden aria-live="polite"></div>
<div id="md-kpis" class="md-kpis" aria-live="polite"></div>

<div class="suite-panel md-barra">
    <div class="md-barra-filtros">
        <label class="md-busca"><i class="fa-solid fa-magnifying-glass"></i><input type="search" id="md-buscar" placeholder="Buscar material, referencia o especialidad…" aria-label="Buscar material" autocomplete="off"></label>
        <select id="md-esp" class="btn btn-ghost btn-sm" aria-label="Filtrar por especialidad"><option value="">Todas las especialidades</option></select>
        <select id="md-estado" class="btn btn-ghost btn-sm" aria-label="Filtrar por disponibilidad">
            <option value="">Todos los estados</option>
            <option value="bloqueado">Bloqueados</option>
            <option value="listo">Disponibles</option>
            <option value="justo">Llegan tarde</option>
            <option value="sinrequisitos">Sin requisitos</option>
        </select>
        <label class="campo-check md-solo"><input type="checkbox" id="md-solo"> Solo con relaciones</label>
        <button type="button" class="btn btn-ghost btn-sm md-limpiar" id="md-limpiar" hidden><i class="fa-solid fa-filter-circle-xmark"></i> Limpiar</button>
    </div>
    <div class="md-barra-derecha">
        <div class="md-barra-vistas" role="group" aria-label="Vista">
            <button type="button" class="md-vista activa" data-vista="cadenas" title="Mapa de cadenas" aria-pressed="true"><i class="fa-solid fa-diagram-project"></i><span>Cadenas</span></button>
            <button type="button" class="md-vista" data-vista="lista" title="Lista de materiales" aria-pressed="false"><i class="fa-solid fa-list"></i><span>Lista</span></button>
        </div>
        <?php if ($puedeEditar): ?>
            <button type="button" class="btn btn-sm btn-primary" id="md-conectar"><i class="fa-solid fa-link"></i> Conectar materiales</button>
        <?php endif; ?>
    </div>
</div>

<div class="md-layout">
    <div class="md-main">
        <div class="suite-panel md-tablero" id="md-tablero">
            <div class="md-tablero-cab">
                <div class="md-tablero-tit">
                    <strong><i class="fa-solid fa-diagram-project"></i> Mapa de cadenas</strong>
                    <span class="text-muted" id="md-tablero-sub"></span>
                </div>
                <div class="md-leyenda-grupo" aria-label="Leyenda de líneas">
                    <span class="md-leyenda md-leyenda-color" title="Cada relación tiene su propio color y se resalta con un trazo animado al pasar el cursor o seleccionar un material; el estado del material se muestra dentro de su tarjeta"><i class="fa-solid fa-palette"></i> Color por relación</span>
                    <span class="md-leyenda md-leyenda-trazo" title="La línea continua indica requisito entregado; la discontinua, instalado"><i class="md-trazo continua"></i> Entregado</span>
                    <span class="md-leyenda md-leyenda-trazo" title="La línea discontinua indica requisito instalado"><i class="md-trazo discontinua"></i> Instalado</span>
                    <span class="md-leyenda md-leyenda-estado" title="Disponible, Llega tarde, Bloqueado o Sin requisitos se indican en la tarjeta de cada material"><i class="fa-solid fa-circle-info"></i> Estado en cada tarjeta</span>
                </div>
                <div class="md-mapa-opciones" aria-label="Opciones de visualización del mapa">
                    <label class="md-opt" title="Cuándo mostrar las etiquetas de requisito y retraso">
                        <span>Etiquetas</span>
                        <select id="md-etiquetas" aria-label="Mostrar etiquetas de relaciones">
                            <option value="auto">Automático</option>
                            <option value="todas">Todas</option>
                            <option value="foco">Al foco</option>
                            <option value="ocultas">Ocultas</option>
                        </select>
                    </label>
                    <label class="md-opt" title="Qué materiales resaltar al seleccionar o pasar el cursor por un material">
                        <span>Foco</span>
                        <select id="md-foco-modo" aria-label="Modo de foco al seleccionar un material">
                            <option value="vecindario">Vecindario</option>
                            <option value="ruta">Ruta completa</option>
                            <option value="antes">Solo lo que necesita</option>
                            <option value="despues">Solo lo que depende de él</option>
                            <option value="cadena">Toda la cadena</option>
                        </select>
                    </label>
                    <label class="md-opt" title="Tarjetas compactas para mapas con muchos materiales; Automático usa Nodos en cadenas grandes para que quepan más materiales legibles de un vistazo">
                        <span>Densidad</span>
                        <select id="md-densidad" aria-label="Densidad de las tarjetas">
                            <option value="auto">Automático</option>
                            <option value="comodo">Cómodo</option>
                            <option value="compacto">Compacto</option>
                            <option value="nodos">Nodos</option>
                        </select>
                    </label>
                    <label class="md-opt" title="Oculta materiales del mapa alrededor del material seleccionado: fuera de su foco, los que dependen de él, o todos los no seleccionados y dependientes para dejar solo el material y sus dependencias">
                        <span>Ocultar</span>
                        <select id="md-ocultar" aria-label="Ocultar materiales del mapa">
                            <option value="nada">Nada</option>
                            <option value="foco">Fuera del foco</option>
                            <option value="dependientes">Dependientes</option>
                            <option value="solo_deps">Solo material y dependencias</option>
                        </select>
                    </label>
                </div>
                <span class="md-ayuda"><i class="fa-regular fa-lightbulb"></i> Rueda o pellizco para acercar; arrastra el fondo o mantén Espacio para moverlo; pasa el cursor por una relación o material para seguir sus conexiones y pulsa un material para ver su ruta.</span>
            </div>
            <div class="md-foco" id="md-foco" hidden></div>
            <div class="md-conectar-banner" id="md-conectar-banner" hidden></div>
            <div class="md-scroll" id="md-scroll">
                <div class="md-lienzo" id="md-lienzo">
                    <div class="md-carriles" id="md-carriles"></div>
                    <svg class="md-lineas" id="md-svg" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"></svg>
                    <div class="md-etiquetas" id="md-etq-capa" aria-label="Relaciones del mapa"></div>
                </div>
                <div class="md-zoom no-gesto" id="md-zoom" role="group" aria-label="Zoom y navegación del mapa">
                    <button type="button" class="md-zb" id="md-zoom-menos" title="Alejar" aria-label="Alejar"><i class="fa-solid fa-minus"></i></button>
                    <span class="md-zoom-val" id="md-zoom-val" aria-live="polite" title="Zoom actual">100 %</span>
                    <button type="button" class="md-zb" id="md-zoom-mas" title="Acercar" aria-label="Acercar"><i class="fa-solid fa-plus"></i></button>
                    <button type="button" class="btn btn-ghost btn-sm" id="md-zoom-fit" title="Ajustar el mapa al ancho disponible (usa todo el espacio horizontal)" aria-label="Ajustar al ancho"><i class="fa-solid fa-arrows-left-right"></i><span class="hide-m">Ancho</span></button>
                    <button type="button" class="btn btn-ghost btn-sm" id="md-zoom-todo" title="Ver todo el mapa en la ventana" aria-label="Ver todo el mapa"><i class="fa-solid fa-expand"></i><span class="hide-m">Todo</span></button>
                </div>
                <div class="md-movil" id="md-movil" hidden></div>
            </div>
            <div class="md-sinconex" id="md-sinconex" hidden>
                <button type="button" class="md-sinconex-cab" id="md-sinconex-toggle" aria-expanded="false" aria-controls="md-sinconex-grid">
                    <span class="md-sinconex-tit"><i class="fa-solid fa-link-slash"></i> Sin conexiones <b id="md-sinconex-n">0</b></span>
                    <small class="text-muted">Materiales que aún no necesitan a otros ni son necesarios para otro material.</small>
                    <i class="fa-solid fa-chevron-down md-sinconex-chevron"></i>
                </button>
                <div class="md-sinconex-grid" id="md-sinconex-grid" hidden></div>
            </div>
            <div class="md-vacio" id="md-vacio" hidden>
                <span class="md-vacio-ico"><i class="fa-solid fa-diagram-project"></i></span>
                <h3>Conecta tus materiales</h3>
                <p>Empieza con el material que debe estar primero (por ejemplo, <strong>soportería</strong> o <strong>muro</strong>) y conéctalo con el que lo necesita (<strong>cable</strong> o <strong>pintura</strong>).</p>
                <div class="md-vacio-acc">
                    <?php if ($puedeEditar): ?><button type="button" class="btn btn-primary" id="md-vacio-conectar"><i class="fa-solid fa-link"></i> Conectar el primero</button><?php endif; ?>
                    <button type="button" class="btn btn-ghost" id="md-vacio-limpiar" hidden><i class="fa-solid fa-filter-circle-xmark"></i> Limpiar filtros</button>
                </div>
            </div>
        </div>
        <div class="suite-panel md-lista" id="md-lista" hidden>
            <div class="tabla-wrapper">
                <table class="tabla tabla-md">
                    <thead><tr><th>Material</th><th class="hide-m">Especialidad</th><th class="hide-m">Compra</th><th class="hide-m">Entrega</th><th>Necesita antes</th><th>Lo necesitan después</th><th>Disponible</th><th class="hide-m">Se necesita</th><th>Estado</th></tr></thead>
                    <tbody id="md-lista-cuerpo"></tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="md-panel-velo" id="md-panel-velo" hidden></div>
    <aside class="suite-panel md-panel vacio" id="md-panel" aria-live="polite">
        <div class="md-panel-vacio">
            <span class="md-panel-vacio-ico"><i class="fa-solid fa-route"></i></span>
            <h3>Ruta del material</h3>
            <p class="text-muted">Elige un material en el mapa para ver qué necesita antes, qué materiales dependen de él y qué actividades lo usan.</p>
        </div>
    </aside>
</div>

<?php if ($puedeEditar): ?>
<div class="modal-overlay" id="md-modal-conectar" aria-hidden="true">
    <div class="modal-card md-modal md-modal-conectar" role="dialog" aria-modal="true" aria-labelledby="md-mc-t">
        <div class="md-modal-cab">
            <div><h3 id="md-mc-t">Conectar materiales</h3><p class="text-muted text-sm">Elige qué materiales deben estar disponibles antes. Puedes marcar varios y ajustar el requisito de cada uno.</p></div>
            <button type="button" class="btn btn-ghost btn-sm" data-cerrar="md-modal-conectar" aria-label="Cerrar"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="md-mc-suc" id="md-mc-suc"></div>
        <label class="md-busca md-mc-busca"><i class="fa-solid fa-magnifying-glass"></i><input type="search" id="md-mc-buscar" placeholder="Buscar el material que debe estar antes…" aria-label="Buscar materiales prerrequisito" autocomplete="off"></label>
        <div class="md-mc-lista" id="md-mc-lista"></div>
        <div class="md-mc-sel" id="md-mc-sel"></div>
        <div class="modal-acciones">
            <button type="button" class="btn btn-ghost" data-cerrar="md-modal-conectar">Cancelar</button>
            <button type="button" class="btn btn-primary" id="md-mc-guardar"><i class="fa-solid fa-link"></i> Conectar</button>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($puedeEditar): ?>
<div class="modal-overlay" id="md-modal-titulo" aria-hidden="true">
    <div class="modal-card md-modal md-modal-titulo" role="dialog" aria-modal="true" aria-labelledby="md-mt-t">
        <div class="md-modal-cab">
            <div><h3 id="md-mt-t"><i class="fa-solid fa-pen"></i> Título de la cadena</h3><p class="text-muted text-sm">Ponle un nombre a esta cadena para identificarla en el mapa y en el reporte PDF. Déjalo vacío para volver al resumen automático.</p></div>
            <button type="button" class="btn btn-ghost btn-sm" data-cerrar="md-modal-titulo" aria-label="Cerrar"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="md-mt-cuerpo">
            <label class="md-mt-campo" for="md-mt-input"><span>Título de la cadena</span>
                <input type="text" id="md-mt-input" maxlength="160" placeholder="Ej. Sistema de videovigilancia perimetral" autocomplete="off">
            </label>
            <p class="md-mt-resumen text-muted text-sm" id="md-mt-resumen"></p>
        </div>
        <div class="modal-acciones">
            <button type="button" class="btn btn-ghost" data-cerrar="md-modal-titulo">Cancelar</button>
            <button type="button" class="btn btn-primary" id="md-mt-guardar"><i class="fa-solid fa-check"></i> Guardar título</button>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="modal-overlay" id="md-modal-previa" aria-hidden="true">
    <div class="modal-card md-modal" role="dialog" aria-modal="true" aria-labelledby="md-mp-t">
        <div class="md-modal-cab">
            <div><h3 id="md-mp-t">Reprogramación por materiales</h3><p class="text-muted text-sm" id="md-mp-txt"></p></div>
            <button type="button" class="btn btn-ghost btn-sm" data-cerrar="md-modal-previa" aria-label="Cerrar"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="md-mp-cuerpo" class="md-mp-cuerpo"></div>
        <div class="modal-acciones">
            <button type="button" class="btn btn-ghost" data-cerrar="md-modal-previa">Cancelar</button>
            <?php if ($puedeEditar): ?><button type="button" class="btn btn-primary" id="md-mp-aplicar" disabled><i class="fa-solid fa-check"></i> Aplicar</button><?php endif; ?>
        </div>
    </div>
</div>

<?php if ($puedeEditar): ?>
<div class="modal-overlay" id="md-modal-sugerencias" aria-hidden="true">
    <div class="modal-card md-modal md-modal-ancho" role="dialog" aria-modal="true" aria-labelledby="md-ms-t">
        <div class="md-modal-cab">
            <div><h3 id="md-ms-t"><i class="fa-solid fa-wand-magic-sparkles"></i> Sugerencias a partir de las cadenas</h3><p class="text-muted text-sm">Revisa y edita antes de aceptar. Nada se guarda hasta que pulses «Aplicar seleccionadas». Si una actividad existente recibe un prerrequisito nuevo, se moverá para respetarlo.</p></div>
            <button type="button" class="btn btn-ghost btn-sm" data-cerrar="md-modal-sugerencias" aria-label="Cerrar"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="md-ms-tabs" role="tablist">
            <button type="button" class="md-ms-tab activa" data-tab="rel" role="tab"><i class="fa-solid fa-link"></i> Relaciones nuevas <span id="md-ms-nrel">0</span></button>
            <button type="button" class="md-ms-tab" data-tab="act" role="tab"><i class="fa-solid fa-list-check"></i> Actividades nuevas <span id="md-ms-nact">0</span></button>
        </div>
        <div id="md-ms-cuerpo" class="md-ms-cuerpo"><p class="text-muted">Calculando sugerencias…</p></div>
        <div class="modal-acciones">
            <button type="button" class="btn btn-ghost" data-cerrar="md-modal-sugerencias">Cancelar</button>
            <button type="button" class="btn btn-primary" id="md-ms-aplicar"><i class="fa-solid fa-check"></i> Aplicar seleccionadas</button>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
window.DEPMAT = <?php echo json_encode([
    'proyecto' => (int)$proyecto->id,
    'puedeEditar' => (bool)$puedeEditar,
    'datos' => $datos,
    'requisitos' => \Classes\DependenciasMateriales::REQUISITOS,
    'roles' => \Classes\DependenciasMateriales::ROLES,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
</script>
<script src="/vendor/gestos-lienzo.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/gestos-lienzo.js'); ?>"></script>
<script src="/vendor/dependencias-materiales.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/dependencias-materiales.js'); ?>"></script>
