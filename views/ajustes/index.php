<?php
$diasHabilesSemana = array_sum(array_map(fn($j) => (float)$j->factor, $jornada));
$festivosCount = count($festivos);
$nSesiones = count($sesiones);
$usadoAlm = array_sum($almacenamiento['desglose']);
$limiteAlm = \Classes\Almacenamiento::limite((int)$proyecto->id);
$pctAlm = $limiteAlm > 0 ? min(100, $usadoAlm / $limiteAlm * 100) : 0;
?>
<div class="page-header">
    <div>
        <span class="adm-eyebrow">Configuración de obra</span>
        <h2><i class="fa-solid fa-sliders"></i> <?php echo s(t('Ajustes del Proyecto')); ?></h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · <span class="mono"><?php echo s($proyecto->codigo); ?></span></p>
        <div class="adm-meta">
            <span><i class="fa-solid fa-clock"></i> Jornada de <b><?php echo number_format($diasHabilesSemana, 1, '.', ''); ?></b> días</span>
            <span><i class="fa-solid fa-calendar-xmark"></i> <b><?php echo (int)$festivosCount; ?></b> festivos</span>
            <span><i class="fa-solid fa-hard-drive"></i> <b><?php echo number_format($pctAlm, 0); ?>%</b> de almacenamiento</span>
            <span><i class="fa-solid fa-shield-halved"></i> <b><?php echo (int)$nSesiones; ?></b> sesiones</span>
            <?php if (!empty($apk['version'])): ?><span><i class="fab fa-android"></i> App <b><?php echo s($apk['version']); ?></b></span><?php endif; ?>
        </div>
    </div>
    <div class="la-controles">
        <a href="/proyectos/ver?id=<?php echo s($proyecto->id); ?>" class="btn btn-secondary">
            <i class="fa-solid fa-heart-pulse"></i> Salud del proyecto
        </a>
        <a href="/calendario?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-secondary">
            <i class="fa-solid fa-calendar-days"></i> Ver Calendario
        </a>
        <?php if (puede_descargar()): ?>
            <a href="/exportar?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-primary">
                <i class="fa-solid fa-file-export"></i> <?php echo s(t('Exportar')); ?>
            </a>
        <?php endif; ?>
        <a href="/programa?proyecto=<?php echo s($proyecto->id); ?>" class="btn btn-ghost">
            <i class="fa-solid fa-arrow-left"></i> <?php echo s(t('Programa')); ?>
        </a>
    </div>
</div>

<?php
$alm = $almacenamiento['desglose'];
$usado = array_sum($alm);
$limite = \Classes\Almacenamiento::limite((int)$proyecto->id);
$pct = min(100, $usado / $limite * 100);
$fmt = fn($b) => \Classes\Almacenamiento::formato((int)$b);
$limiteMb = \Classes\Almacenamiento::limiteMb((int)$proyecto->id);
$limiteHeredado = \Classes\Almacenamiento::limiteHeredado((int)$proyecto->id);
$orgAlm = \Model\Organizacion::deUsuario((int)$proyecto->usuario_id) ?: organizacion_actual();
$limiteCuenta = $orgAlm ? \Classes\Almacenamiento::limiteCuenta((int)$orgAlm->id) : null;
$usadoCuenta = $orgAlm ? \Classes\Almacenamiento::usadoCuenta((int)$orgAlm->id) : null;
$puedeAjustarAlmacenamiento = is_admin() && \Classes\Almacenamiento::hayColumnaProyecto();
?>
<?php
$pidResp = (int)$proyecto->id;
$respaldos = \Classes\RespaldoProyecto::listar($pidResp);
$respAnterior = \Classes\RespaldoProyecto::anterior($pidResp);
$etiquetaResp = ['auto' => 'Diario (automático)', 'semanal' => 'Semanal (automático)', 'mensual' => 'Mensual (automático)', 'manual' => 'Manual', 'previo' => 'Previo a restaurar'];
?>
<?php
$dias = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
$jornadaMap = [];
foreach ($jornada as $j) { $jornadaMap[(int)$j->dia_semana] = $j->factor; }
$esCliente = ($_SESSION['rol'] ?? '') === 'cliente';
$esElectron = str_contains($_SERVER['HTTP_USER_AGENT'] ?? '', 'Electron/');
$novedadesPlataforma = \Classes\Novedades::para($_SESSION['rol'] ?? 'visitante', (int)($_SESSION['id'] ?? 0));
$novedadesSinVer = \Classes\Novedades::sinVer($novedadesPlataforma);
$secNav = [
    'Proyecto' => [
        ['general', 'fa-sliders', 'General', 'Jornada, festivos e idioma'],
        ['apariencia', 'fa-palette', 'Apariencia', 'Tema, color y textura'],
        ['novedades', 'fa-bullhorn', 'Novedades', 'Lo último de la plataforma'],
        ['empezar', 'fa-flag-checkered', 'Por dónde empezar', 'Ruta de arranque'],
    ],
    'Datos' => [
        ['datos', 'fa-database', 'Datos', 'Almacenamiento y respaldos'],
        ['android', 'fa-mobile-screen', 'App Android', 'Descargar e instalar'],
    ],
];
if (is_admin() || $esElectron) $secNav['Datos'][] = ['equipo', 'fa-desktop', 'Equipo', 'App y modo sin conexión'];
$personas = [];
if ($esCliente) $personas[] = ['accesos', 'fa-user-lock', 'Accesos', 'Quién entra al proyecto'];
if ($esCliente || is_admin()) $personas[] = ['cuenta-sec', 'fa-user-shield', 'Cuenta', 'Contraseña y soporte'];
if ($personas) $secNav['Personas'] = $personas;
?>
<div class="ctl-layout">
<aside class="ctl-rail">
<nav class="ctl-rail-nav" data-control-nav data-modo="tabs" aria-label="Secciones de ajustes">
<div class="ctl-rail-busca">
    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
    <input type="search" id="ajustes-busca" data-control-busca placeholder="<?php echo s(t('Buscar en los ajustes…')); ?>" aria-label="<?php echo s(t('Buscar en los ajustes')); ?>" autocomplete="off">
</div>
<?php foreach ($secNav as $grupo => $items): ?>
    <div class="ctl-rail-grupo">
        <p class="ctl-rail-titulo"><?php echo s($grupo); ?></p>
        <?php foreach ($items as [$sid, $ico, $tit, $sub]): ?>
            <a href="#<?php echo $sid; ?>" class="ctl-rail-link" data-sec="<?php echo $sid; ?>">
                <i class="fa-solid <?php echo $ico; ?>"></i>
                <span><strong><?php echo s($tit); ?></strong><small><?php echo s($sub); ?></small></span>
                <?php if ($sid === 'novedades' && $novedadesSinVer > 0): ?><span class="ctl-rail-contador"><?php echo (int)$novedadesSinVer; ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
<p class="ctl-rail-vacio" data-control-vacio hidden><?php echo s(t('Ninguna sección coincide.')); ?></p>
</nav>
</aside>
<div class="ctl-contenido">

<section class="ajustes-seccion ctl-seccion" id="general">
    <h3 class="seccion-titulo"><i class="fa-solid fa-sliders"></i> General</h3>
    <div class="ajustes-grid">
    <!-- Configuración de jornada semanal -->
    <div class="card" id="jornada">
        <h3 class="card-titulo"><i class="fa-solid fa-clock"></i> <?php echo s(t('Jornada Semanal')); ?></h3>
        <p class="text-muted text-sm"><?php echo s(t('Factor de jornada por día. 0 = inhábil, 0.5 = medio turno, 1 = jornada completa.')); ?></p>
        <?php if (puede_gestionar_proyecto($proyecto)): ?>
            <form method="POST" action="/ajustes/jornada">
                <input type="hidden" name="proyecto_id" value="<?php echo s($proyecto->id); ?>">
                <div class="jornada-grid">
                    <?php
                    foreach ($dias as $num => $nombre):
                        $factor = $jornadaMap[$num] ?? ($num <= 5 ? 1 : ($num === 6 ? 0.5 : 0));
                    ?>
                        <div class="jornada-dia">
                            <label for="factor_<?php echo $num; ?>"><?php echo s($nombre); ?></label>
                            <select id="factor_<?php echo $num; ?>" name="factor_<?php echo $num; ?>">
                                <option value="0" <?php echo (float)$factor === 0.0 ? 'selected' : ''; ?>><?php echo s(t('0 — Inhábil')); ?></option>
                                <option value="0.5" <?php echo (float)$factor === 0.5 ? 'selected' : ''; ?>><?php echo s(t('0.5 — Medio turno')); ?></option>
                                <option value="1" <?php echo (float)$factor === 1.0 ? 'selected' : ''; ?>><?php echo s(t('1 — Completa')); ?></option>
                            </select>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-save"></i> Guardar Jornada
                </button>
            </form>
        <?php else: ?>
            <div class="jornada-grid">
                <?php foreach ($dias ?? [] as $num => $nombre): ?>
                    <div class="jornada-dia">
                        <label><?php echo s($nombre); ?></label>
                        <span class="mono"><?php echo s($jornadaMap[$num] ?? 0); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="text-muted text-sm" style="margin-top: 1rem;">
                <i class="fa-solid fa-lock"></i> Solo el administrador puede modificar la jornada.
            </p>
        <?php endif; ?>
    </div>

    <!-- Días No Laborables -->
    <div class="card">
        <h3 class="card-titulo"><i class="fa-solid fa-calendar-xmark"></i> <?php echo s(t('Días No Laborables')); ?></h3>
        <p class="text-muted text-sm"><?php echo s(t('Festivos, paros técnicos y suspensiones por clima.')); ?></p>

        <?php if (puede_gestionar_proyecto($proyecto)): ?>
            <form method="POST" action="/ajustes/festivo/agregar" class="festivo-form">
                <input type="hidden" name="proyecto_id" value="<?php echo s($proyecto->id); ?>">
                <div class="form-grid form-grid-inline">
                    <div class="campo">
                        <label for="fecha"><?php echo s(t('Fecha')); ?></label>
                        <input type="date" id="fecha" name="fecha" required>
                    </div>
                    <div class="campo">
                        <label for="tipo"><?php echo s(t('Tipo')); ?></label>
                        <select id="tipo" name="tipo">
                            <option value="festivo"><?php echo s(t('Festivo')); ?></option>
                            <option value="paro_tecnico"><?php echo s(t('Paro Técnico')); ?></option>
                            <option value="clima"><?php echo s(t('Clima')); ?></option>
                            <option value="otro"><?php echo s(t('Otro')); ?></option>
                        </select>
                    </div>
                    <div class="campo campo-full">
                        <label for="motivo"><?php echo s(t('Motivo')); ?></label>
                        <input type="text" id="motivo" name="motivo" required placeholder="Ej: Día de la Independencia">
                    </div>
                    <div class="campo">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-plus"></i> <?php echo s(t('Agregar')); ?>
                        </button>
                    </div>
                </div>
            </form>
        <?php endif; ?>

        <table class="tabla">
            <thead>
                <tr>
                    <th><?php echo s(t('Fecha')); ?></th>
                    <th><?php echo s(t('Tipo')); ?></th>
                    <th><?php echo s(t('Motivo')); ?></th>
                    <?php if (puede_gestionar_proyecto($proyecto)): ?><th></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($festivos)): ?>
                    <tr><td colspan="4" class="text-center text-muted"><?php echo s(t('No hay días no laborables registrados.')); ?></td></tr>
                <?php else: ?>
                    <?php foreach ($festivos as $f): ?>
                        <tr>
                            <td class="mono"><?php echo formatear_fecha($f->fecha, 'd/m/Y (D)'); ?></td>
                            <td><span class="badge badge-<?php echo s($f->tipo); ?>"><?php echo s(ucfirst(str_replace('_', ' ', $f->tipo))); ?></span></td>
                            <td><?php echo s($f->motivo); ?></td>
                            <?php if (puede_gestionar_proyecto($proyecto)): ?>
                                <td>
                                    <form class="inline" method="POST" action="/ajustes/festivo/eliminar" data-confirm="¿Eliminar día no laborable?|El día volverá a contarse como hábil en el calendario.">
                                        <input type="hidden" name="id" value="<?php echo s($f->id); ?>">
                                        <input type="hidden" name="proyecto_id" value="<?php echo s($proyecto->id); ?>">
                                        <button type="submit" class="btn btn-xs btn-danger">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card" id="calendarios">
        <h3 class="card-titulo"><i class="fa-solid fa-calendar-days"></i> Calendarios por cuadrilla o subcontratista</h3>
        <p class="text-muted text-sm">El calendario general es el de arriba. Crea calendarios propios cuando una cuadrilla o subcontratista trabaje otros días o tenga otros festivos; luego se asignan en la actividad.</p>
        <?php if (puede_gestionar_proyecto($proyecto)): ?>
        <form method="POST" action="/ajustes/calendario" style="display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap;margin-bottom:1rem">
            <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>">
            <label style="min-width:20rem">Nombre del calendario<input type="text" name="nombre" maxlength="120" required placeholder="Ej.: Estructura, Eléctrica, Cliente"></label>
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-plus"></i> Crear calendario</button>
        </form>
        <?php endif; ?>
        <?php if (empty($calendarios)): ?><p class="text-muted">No hay calendarios propios; todas las actividades usan el general.</p><?php else: ?>
        <?php foreach ($calendarios as $c): ?>
            <details class="card" style="margin-bottom:.8rem">
                <summary><strong><?php echo s($c['nombre']); ?></strong> <small class="text-muted">· <?php echo count($c['festivos']); ?> día(s) no laborable(s)</small></summary>
                <form method="POST" action="/ajustes/calendario/jornada" style="margin-top:1rem">
                    <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                    <div class="jornada-grid">
                        <?php foreach ([1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'] as $num => $dia): ?>
                            <div class="jornada-dia"><label><?php echo $dia; ?></label><input type="number" name="factor[<?php echo $num; ?>]" min="0" max="1" step="0.5" value="<?php echo s($c['jornada'][$num] ?? 0); ?>"></div>
                        <?php endforeach; ?>
                    </div>
                    <button class="btn btn-sm btn-secondary" type="submit">Guardar jornada</button>
                </form>
                <p class="text-muted text-sm" style="margin-top:1rem">Días no laborables propios:</p>
                <form method="POST" action="/ajustes/calendario/festivo" style="display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap">
                    <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                    <label>Fecha<input type="date" name="fecha" required></label>
                    <label>Tipo<select name="tipo"><option value="festivo">Festivo</option><option value="paro_tecnico">Paro técnico</option><option value="clima">Clima</option><option value="otro">Otro</option></select></label>
                    <label>Motivo<input type="text" name="motivo" maxlength="200"></label>
                    <button class="btn btn-sm btn-ghost" type="submit">Agregar</button>
                </form>
                <?php if ($c['festivos']): ?><table class="tabla" style="margin-top:.8rem"><thead><tr><th>Fecha</th><th>Motivo</th><th>Tipo</th><th></th></tr></thead><tbody>
                    <?php foreach ($c['festivos'] as $f): ?><tr><td class="mono"><?php echo s(formatear_fecha($f['fecha'], 'd/m/Y')); ?></td><td><?php echo s($f['motivo']); ?></td><td><?php echo s($f['tipo']); ?></td><td><form class="inline" method="POST" action="/ajustes/calendario/festivo/eliminar" data-confirm="Eliminar día|Volverá a contar como hábil en este calendario.|Eliminar"><input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>"><input type="hidden" name="festivo_id" value="<?php echo (int)$f['id']; ?>"><button class="btn btn-xs btn-ghost" type="submit"><i class="fa-solid fa-trash"></i></button></form></td></tr><?php endforeach; ?>
                </tbody></table><?php endif; ?>
            </details>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
    </div>
<div class="card" id="registros">
    <h3 class="card-titulo"><i class="fa-solid fa-list-ol"></i> Registros por página</h3>
    <?php if (($_GET['registros'] ?? '') === 'ok'): ?><div class="alerta alerta-exito">Guardado.</div><?php endif; ?>
    <p class="text-muted text-sm">Cuántos registros se ven a la vez en las listas de Archivo, Reporte diario, Bitácora, Minutas, Evidencias, Punch list, Submittals, Catálogo de materiales, Editor, Redactor y SheetFlow; el resto se recorre con el paginador. Por defecto, 10.</p>
    <form method="POST" action="/ajustes/registros" style="display:flex;gap:1rem;align-items:flex-end;flex-wrap:wrap">
        <input type="hidden" name="proyecto_id" value="<?php echo (int)$proyecto->id; ?>">
        <label>Registros <input type="number" name="registros_por_pagina" min="1" max="500" value="<?php echo registros_por_pagina($proyecto); ?>" style="width:10rem"></label>
        <button type="submit" class="btn btn-primary"><?php echo s(t('Guardar')); ?></button>
    </form>
</div>
<div class="card" id="subactividades">
    <h3 class="card-titulo"><i class="fa-solid fa-list-tree"></i> Subactividades</h3>
    <?php if (($_GET['subactividades'] ?? '') === 'ok'): ?><div class="alerta alerta-exito">Guardado.</div><?php endif; ?>
    <?php if (($_GET['subactividades'] ?? '') === 'error'): ?><div class="alerta alerta-error">No se pudo guardar. Revisa que la migración <code>database/migracion_mostrar_subactividades.sql</code> esté aplicada.</div><?php endif; ?>
    <p class="text-muted text-sm">Si está activo, las subactividades aparecen indentadas bajo su actividad en el programa y en las vistas de planeación. Cada vista conserva su propio check: puedes ocultarlas o mostrarlas ahí sin cambiar esta preferencia. Por defecto están ocultas.</p>
    <form method="POST" action="/ajustes/subactividades" style="display:flex;gap:1rem;align-items:flex-end;flex-wrap:wrap">
        <input type="hidden" name="proyecto_id" value="<?php echo (int)$proyecto->id; ?>">
        <label class="campo-check" style="margin:0">
            <input type="checkbox" name="mostrar_subactividades" value="1"<?php echo (int)($proyecto->mostrar_subactividades ?? 0) === 1 ? ' checked' : ''; ?>>
            Mostrar subactividades por defecto
        </label>
        <button type="submit" class="btn btn-primary"><?php echo s(t('Guardar')); ?></button>
    </form>
</div>
<div class="card" id="idioma">
    <h3 class="card-titulo"><i class="fa-solid fa-language"></i> <?php echo s(t('Idioma de la interfaz')); ?> · Language</h3>
    <form method="POST" action="/idioma" style="display:flex;gap:1rem;align-items:flex-end;flex-wrap:wrap">
        <input type="hidden" name="volver" value="<?php echo s($_SERVER['REQUEST_URI'] ?? '/'); ?>#idioma">
        <select name="idioma" aria-label="<?php echo s(t('Idioma')); ?>"><?php foreach (IDIOMAS as $cod => $nom): ?><option value="<?php echo $cod; ?>"<?php echo idioma_actual() === $cod ? ' selected' : ''; ?>><?php echo s($nom); ?></option><?php endforeach; ?></select>
        <button type="submit" class="btn btn-primary"><?php echo s(t('Guardar')); ?></button>
    </form>
    <p class="text-muted text-sm" style="margin-top:.8rem">Español / English · <?php echo idioma_actual() === 'en' ? 'Menus and the main screens are translated; the rest of the app keeps showing Spanish for now.' : 'Menús y pantallas principales traducidos; el resto de la aplicación sigue en español por ahora.'; ?></p>
</div>

<?php
$temaModo = \Classes\TemaProyecto::normModo($proyecto->tema_modo ?? 'usuario');
$temaPaleta = \Classes\TemaProyecto::normPaleta($proyecto->tema_paleta ?? 'naranja');
$temaNombres = \Classes\TemaProyecto::nombresHerramientas($proyecto->nombres_herramientas ?? 0);
$temaMenu = \Classes\TemaProyecto::normMenu($proyecto->menu_superior ?? 'clasico');
$temaAyuda = \Classes\TemaProyecto::ayudasVisibles($proyecto->ayuda_burbujas ?? 1);
$hayAyuda = \Classes\TemaProyecto::disponibleAyuda();
$temaFondo = \Classes\TemaProyecto::opciones($proyecto);
$hayTexturas = \Classes\TemaProyecto::disponibleTexturas();
$paletaActual = \Classes\TemaProyecto::PALETAS[$temaPaleta];
$haloColorVista = $temaFondo['halo_color'] !== '' ? $temaFondo['halo_color'] : $paletaActual[2];
?>
</section>

<section class="ajustes-seccion ctl-seccion" id="apariencia">
    <h3 class="seccion-titulo"><i class="fa-solid fa-palette"></i> Apariencia</h3>
<div class="card" id="tema">
    <h3 class="card-titulo"><i class="fa-solid fa-palette"></i> Apariencia del proyecto</h3>
    <?php if (($_GET['tema'] ?? '') === 'ok'): ?><div class="alerta alerta-exito">Guardado.</div><?php endif; ?>
    <p class="text-muted text-sm">Se guarda en el proyecto: se mantiene al cambiar de navegador o de equipo y lo ven todos los que abran el proyecto. El color se usa también en la carátula del portafolio. Las exportaciones (PDF, Excel, XML) no cambian.</p>
    <form method="POST" action="/ajustes/tema" class="tema-form" id="tema-form">
        <input type="hidden" name="proyecto_id" value="<?php echo (int)$proyecto->id; ?>">

        <div class="tema-lienzo">
        <div class="tema-campos">

        <div class="tema-bloque">
            <span class="tema-etq">Modo</span>
            <div class="tema-modos">
                <?php foreach (\Classes\TemaProyecto::MODOS as $k => $etq): ?>
                    <label class="tema-modo">
                        <input type="radio" name="tema_modo" value="<?php echo s($k); ?>"<?php echo $temaModo === $k ? ' checked' : ''; ?>>
                        <span><?php echo s($etq); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="tema-bloque">
            <span class="tema-etq">Color de acento</span>
            <div class="tema-paletas">
                <?php foreach (\Classes\TemaProyecto::PALETAS as $k => [$nombre, $claro, $oscuro]): ?>
                    <label class="tema-paleta" title="<?php echo s($nombre); ?>">
                        <input type="radio" name="tema_paleta" value="<?php echo s($k); ?>"<?php echo $temaPaleta === $k ? ' checked' : ''; ?> data-claro="<?php echo s($claro); ?>" data-oscuro="<?php echo s($oscuro); ?>">
                        <span class="tema-chip" style="--chip-claro:<?php echo s($claro); ?>;--chip-oscuro:<?php echo s($oscuro); ?>"></span>
                        <span class="tema-nom"><?php echo s($nombre); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="tema-bloque">
            <span class="tema-etq">Textura del fondo</span>
            <div class="tema-texturas">
                <?php foreach (\Classes\TemaProyecto::TEXTURAS as $k => [$nomTex, $descTex]): ?>
                    <label class="tema-textura" title="<?php echo s($descTex); ?>">
                        <input type="radio" name="tema_textura" value="<?php echo s($k); ?>"<?php echo $temaFondo['textura'] === $k ? ' checked' : ''; ?><?php echo $hayTexturas ? '' : ' disabled'; ?>>
                        <span class="tema-textura-muestra" data-textura="<?php echo s($k); ?>" aria-hidden="true"></span>
                        <span class="tema-textura-txt"><b><?php echo s($nomTex); ?></b><small><?php echo s($descTex); ?></small></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php if (!$hayTexturas): ?><p class="text-muted text-sm" style="margin:.2rem 0 0"><i class="fa-solid fa-triangle-exclamation"></i> Falta aplicar <code>database/migracion_tema_texturas.sql</code> para guardar texturas y halo.</p><?php endif; ?>
            <div class="tema-rangos">
                <label class="tema-rango" for="tema-tex-int">Intensidad de la textura
                    <input type="range" id="tema-tex-int" name="tema_textura_intensidad" min="0" max="100" step="5" value="<?php echo (int)$temaFondo['textura_intensidad']; ?>" data-tema-rango="tema-tex-int-v"<?php echo $hayTexturas ? '' : ' disabled'; ?>>
                    <output id="tema-tex-int-v" for="tema-tex-int"><?php echo (int)$temaFondo['textura_intensidad']; ?>%</output>
                </label>
            </div>
        </div>

        <div class="tema-bloque">
            <span class="tema-etq">Halo de fondo</span>
            <p class="text-muted text-sm" style="margin:0">Un lavado de color muy suave en las esquinas, como una luz de estudio. Se combina con el color de acento y con la textura.</p>
            <div class="tema-halo">
                <label class="tema-color" for="tema-halo-color">Color
                    <input type="color" id="tema-halo-color" name="tema_halo_color" value="<?php echo s($haloColorVista); ?>"<?php echo $temaFondo['halo_color'] === '' ? ' disabled' : ''; ?><?php echo $hayTexturas ? '' : ' disabled'; ?>>
                </label>
                <label class="tema-modo">
                    <input type="checkbox" id="tema-halo-auto" name="tema_halo_auto" value="1"<?php echo $temaFondo['halo_color'] === '' ? ' checked' : ''; ?><?php echo $hayTexturas ? '' : ' disabled'; ?>>
                    <span>Usar el color de acento de la paleta</span>
                </label>
            </div>
            <div class="tema-rangos">
                <label class="tema-rango" for="tema-halo-int">Intensidad
                    <input type="range" id="tema-halo-int" name="tema_halo_intensidad" min="0" max="100" step="5" value="<?php echo (int)$temaFondo['halo_intensidad']; ?>" data-tema-rango="tema-halo-int-v"<?php echo $hayTexturas ? '' : ' disabled'; ?>>
                    <output id="tema-halo-int-v" for="tema-halo-int"><?php echo (int)$temaFondo['halo_intensidad']; ?>%</output>
                </label>
                <label class="tema-rango" for="tema-halo-exp">Expansión
                    <input type="range" id="tema-halo-exp" name="tema_halo_expansion" min="50" max="250" step="10" value="<?php echo (int)$temaFondo['halo_expansion']; ?>" data-tema-rango="tema-halo-exp-v"<?php echo $hayTexturas ? '' : ' disabled'; ?>>
                    <output id="tema-halo-exp-v" for="tema-halo-exp"><?php echo (int)$temaFondo['halo_expansion']; ?>%</output>
                </label>
            </div>
        </div>

        <div class="tema-bloque">
            <span class="tema-etq">Mostrar nombres de herramientas</span>
            <div class="tema-modos">
                <?php foreach (\Classes\TemaProyecto::NOMBRES as $k => $etq): ?>
                    <label class="tema-modo">
                        <input type="radio" name="nombres_herramientas" value="<?php echo s($k); ?>"<?php echo $temaNombres === ((int)$k === 1) ? ' checked' : ''; ?>>
                        <span><?php echo s($etq); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="text-muted text-sm" style="margin:.6rem 0 0">En la barra compacta, muestra el nombre junto al icono de cada herramienta. Con «No» queda solo el icono y el nombre aparece al pasar el puntero. En el panel «Todas las herramientas», en el riel lateral y en el panel lateral con nombres, los nombres siempre se ven.</p>
        </div>

        <div class="tema-bloque">
            <label class="tema-etq" for="tema-menu">Apariencia de menú superior</label>
            <select name="menu_superior" id="tema-menu" class="tema-select">
                <?php foreach (\Classes\TemaProyecto::MENUS as $k => $etq): ?>
                    <option value="<?php echo s($k); ?>"<?php echo $temaMenu === $k ? ' selected' : ''; ?>><?php echo s($etq); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="text-muted text-sm" id="tema-menu-ayuda" style="margin:.6rem 0 0"><?php echo s(\Classes\TemaProyecto::MENUS_AYUDA[$temaMenu]); ?></p>
        </div>

        <div class="tema-bloque">
            <span class="tema-etq">Mensajes de ayuda</span>
            <div class="tema-modos">
                <?php foreach (\Classes\TemaProyecto::AYUDAS as $k => $etq): ?>
                    <label class="tema-modo">
                        <input type="radio" name="ayuda_burbujas" value="<?php echo s($k); ?>"<?php echo $temaAyuda === ((int)$k === 1) ? ' checked' : ''; ?><?php echo $hayAyuda ? '' : ' disabled'; ?>>
                        <span><?php echo s($etq); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="text-muted text-sm" style="margin:.6rem 0 0">Son las burbujas que explican qué hace cada herramienta y cada botón, y los avisos de primeros pasos, al pasar el cursor o al enfocar el elemento. Con «No» la aplicación queda sin esos mensajes emergentes; el botón «Ver en el manual» y el manual siguen disponibles desde el menú.</p>
            <?php if (!$hayAyuda): ?>
                <p class="text-muted text-sm" style="margin:.6rem 0 0"><i class="fa-solid fa-triangle-exclamation"></i> Falta aplicar <code>database/migracion_ayuda_burbujas.sql</code> para guardar esta preferencia.</p>
            <?php endif; ?>
        </div>

        </div><!-- /.tema-campos -->

        <aside class="tema-previa-panel" aria-label="Vista previa de la apariencia del proyecto">
            <div class="tema-previa-cab">
                <span class="tema-previa-etq"><i class="fa-solid fa-eye"></i> Vista previa</span>
                <div class="tema-previa-modo" role="group" aria-label="Ver la vista previa en tema claro u oscuro">
                    <button type="button" data-previa-tema="light">Claro</button>
                    <button type="button" data-previa-tema="dark">Oscuro</button>
                </div>
            </div>
            <div class="tema-previa" id="tema-previa">
                <div class="tema-mock" aria-hidden="true">
                    <div class="tema-mock-barra">
                        <span class="tema-mock-logo"></span>
                        <span class="tema-mock-marca">Proyecto</span>
                        <span class="tema-mock-nav"></span>
                        <span class="tema-mock-nav act"></span>
                        <span class="tema-mock-nav"></span>
                    </div>
                    <div class="tema-mock-cuerpo">
                        <div class="tema-mock-fila">
                            <span class="tema-mock-chip">En proceso</span>
                            <span class="tema-mock-chip suave">Terminado</span>
                        </div>
                        <span class="tema-mock-titulo"></span>
                        <span class="tema-mock-linea"></span>
                        <span class="tema-mock-linea corta"></span>
                        <div class="tema-mock-acciones">
                            <span class="tema-mock-btn">Guardar</span>
                            <span class="tema-mock-btn-sec">Cancelar</span>
                        </div>
                    </div>
                </div>
            </div>
            <p class="tema-previa-pie text-muted text-sm">Así se verán el acento, el halo y la textura. El texto de los botones se ajusta solo para que se lea. Este conmutador no cambia el modo del proyecto.</p>
        </aside>
        </div><!-- /.tema-lienzo -->

        <div class="tema-guardar">
            <p class="tema-resumen" id="tema-resumen"></p>
            <div class="tema-guardar-acciones">
                <button type="button" class="btn btn-secondary" id="tema-restablecer"><i class="fa-solid fa-rotate-left"></i> Restablecer color y fondo</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Guardar apariencia</button>
            </div>
        </div>
    </form>
    <script>
        // Vista previa en vivo: el panel de la derecha muestra el acento, el halo y la textura.
        // «Guardar apariencia» los deja en el proyecto (lo ven todos los que lo abran).
        (function () {
            const card = document.getElementById('tema');
            const form = document.getElementById('tema-form');
            if (!card || !form) return;
            const raiz = document.documentElement;
            const TEMA = { usuario: null, claro: 'light', oscuro: 'dark' };
            const AYUDA_MENU = <?php echo json_encode(\Classes\TemaProyecto::MENUS_AYUDA, JSON_UNESCAPED_UNICODE); ?>;
            const DEFECTO = {
                paleta: <?php echo json_encode(\Classes\TemaProyecto::POR_DEFECTO); ?>,
                texInt: <?php echo (int)\Classes\TemaProyecto::TEXTURA_INTENSIDAD_DEFECTO; ?>,
                haloInt: <?php echo (int)\Classes\TemaProyecto::HALO_INTENSIDAD_DEFECTO; ?>,
                haloExp: <?php echo (int)\Classes\TemaProyecto::HALO_EXPANSION_DEFECTO; ?>
            };
            const previa = document.getElementById('tema-previa');
            const colorHalo = document.getElementById('tema-halo-color');
            const haloAuto = document.getElementById('tema-halo-auto');
            const resumen = document.getElementById('tema-resumen');
            const val = id => (document.getElementById(id) || {}).value || '0';
            const rgb = h => [1, 3, 5].map(i => parseInt(h.substr(i, 2), 16));
            const oscurecer = (h, p) => '#' + rgb(h).map(v => Math.round(v * (1 - p)).toString(16).padStart(2, '0')).join('');
            const rgba = (h, a) => 'rgba(' + rgb(h).join(',') + ',' + a + ')';

            const lum = v => { const c = v / 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
            const luz = ([r, g, b]) => 0.2126 * lum(r) + 0.7152 * lum(g) + 0.0722 * lum(b);
            const contraste = (a, b) => {
                const la = luz(a), lb = luz(b);
                return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
            };

            // Texto que se lee mejor encima del acento (misma regla que TemaProyecto::textoSobre).
            const textoSobre = (h) => {
                const L = luz(rgb(h));
                return 1.05 / (L + 0.05) >= (L + 0.05) / 0.05 ? '#ffffff' : '#0f172a';
            };

            // Tinta legible del acento sobre la superficie (TemaProyecto::tinta), para que
            // pestañas y enlaces de acento mantengan 4.5:1 también durante la vista previa.
            const tinta = (h, fondo) => {
                let c = rgb(h);
                const f = rgb(fondo);
                const hacia = luz(f) > 0.35 ? 0 : 255;
                for (let i = 0; i < 12 && contraste(c, f) < 4.5; i++) {
                    c = c.map(v => Math.round(v + (hacia - v) * 0.1));
                }
                return '#' + c.map(v => v.toString(16).padStart(2, '0')).join('');
            };

            const paleta = () => card.querySelector('input[name="tema_paleta"]:checked');

            // El tema de la vista previa es independiente del modo del proyecto:
            // así se compara la paleta en claro y en oscuro sin cambiarlo.
            let previaTema = raiz.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
            let sucio = false;

            const salida = (input) => {
                const out = document.getElementById(input.dataset.temaRango || '');
                if (out) out.textContent = input.value + '%';
            };

            // Patrones de la vista previa (los mismos dibujos que genera TemaProyecto::texturaCapa).
            const textura = (tipo, intensidad) => {
                const a = Math.max(0, Math.min(100, parseInt(intensidad, 10) || 0)) / 100;
                const ink = previaTema === 'light' ? '15,23,42' : '226,232,240';
                if (tipo === 'grano' || tipo === 'papel') {
                    const op = (tipo === 'papel' ? .55 : .45) * a;
                    const f = tipo === 'papel' ? '.95' : '.85';
                    return {
                        capa: "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='180' height='180'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='" + f + "' numOctaves='4' stitchTiles='stitch'/%3E%3CfeColorMatrix type='saturate' values='0'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='" + op.toFixed(3) + "'/%3E%3C/svg%3E\")",
                        tam: tipo === 'papel' ? '240px 240px' : '180px 180px'
                    };
                }
                if (tipo === 'puntos') return { capa: 'radial-gradient(rgba(' + ink + ',' + (.30 * a).toFixed(3) + ') 1px, transparent 1.35px)', tam: '22px 22px' };
                if (tipo === 'vetas') return { capa: 'repeating-linear-gradient(115deg, rgba(' + ink + ',' + (.075 * a).toFixed(3) + ') 0 1px, transparent 1px 8px)', tam: 'auto' };
                if (tipo === 'trama') return { capa: 'repeating-linear-gradient(0deg, rgba(' + ink + ',' + (.055 * a).toFixed(3) + ') 0 1px, transparent 1px 26px), repeating-linear-gradient(90deg, rgba(' + ink + ',' + (.055 * a).toFixed(3) + ') 0 1px, transparent 1px 26px)', tam: 'auto' };
                if (tipo === 'cuadricula') return { capa: 'linear-gradient(rgba(' + ink + ',' + (.07 * a).toFixed(3) + ') 1px, transparent 1px), linear-gradient(90deg, rgba(' + ink + ',' + (.07 * a).toFixed(3) + ') 1px, transparent 1px)', tam: '32px 32px' };
                if (tipo === 'diagonal') return { capa: 'repeating-linear-gradient(45deg, rgba(' + ink + ',' + (.07 * a).toFixed(3) + ') 0 1.5px, transparent 1.5px 13px)', tam: 'auto' };
                return null;
            };

            const pintarFondo = () => {
                if (!previa) return;
                const p = paleta();
                if (!p) return;
                const claro = previaTema === 'light';
                const acento = claro ? p.dataset.claro : p.dataset.oscuro;

                // El mock (barra, chip, botón) usa el acento de la paleta y su texto legible.
                previa.style.setProperty('--pv-primary', acento);
                previa.style.setProperty('--pv-on', textoSobre(acento));
                previa.style.setProperty('--pv-soft', rgba(acento, claro ? .12 : .16));
                previa.style.setProperty('--pv-line', rgba(acento, claro ? .35 : .45));
                previa.classList.toggle('pv-claro', claro);
                previa.classList.toggle('pv-oscuro', !claro);

                // El halo usa el acento o un color propio; si es automático, el color
                // mostrado se mantiene al día con la paleta y el tema de la vista previa.
                let c = acento;
                if (haloAuto && !haloAuto.checked && colorHalo && colorHalo.value) c = colorHalo.value;
                else if (haloAuto && haloAuto.checked && colorHalo) colorHalo.value = acento;

                const [r, g, b] = rgb(c);
                const f = Math.max(0, Math.min(100, parseInt(val('tema-halo-int'), 10) || 0)) / 100;
                const exp = Math.max(50, Math.min(250, parseInt(val('tema-halo-exp'), 10) || 100)) / 100;
                const capas = [
                    'radial-gradient(calc(170px * ' + exp + ') calc(110px * ' + exp + ') at 8% -12%, rgba(' + r + ',' + g + ',' + b + ',' + (0.13 * f).toFixed(3) + '), transparent 60%)',
                    'radial-gradient(calc(150px * ' + exp + ') calc(100px * ' + exp + ') at 102% 4%, rgba(' + r + ',' + g + ',' + b + ',' + (0.15 * f).toFixed(3) + '), transparent 58%)',
                    'radial-gradient(calc(120px * ' + exp + ') calc(80px * ' + exp + ') at 50% 112%, rgba(' + r + ',' + g + ',' + b + ',' + (0.08 * f).toFixed(3) + '), transparent 65%)'
                ];
                const tam = ['auto', 'auto', 'auto'];
                const tipo = (card.querySelector('input[name="tema_textura"]:checked') || {}).value || 'ninguna';
                const t = textura(tipo, val('tema-tex-int'));
                if (t) { capas.push(t.capa); tam.push(t.tam); }
                previa.style.backgroundImage = capas.join(', ');
                previa.style.backgroundSize = tam.join(', ');
            };

            // Resumen de lo elegido en la barra de guardado (y aviso si falta guardar).
            const actualizarResumen = () => {
                if (!resumen) return;
                const p = paleta();
                const nomPaleta = p ? (p.closest('.tema-paleta').querySelector('.tema-nom') || {}).textContent : '';
                const tex = card.querySelector('input[name="tema_textura"]:checked');
                const nomTex = tex && tex.value !== 'ninguna'
                    ? ((tex.closest('.tema-textura').querySelector('b') || {}).textContent || '') + ' ' + val('tema-tex-int') + '%'
                    : 'Sin textura';
                const partes = [nomPaleta, nomTex, 'Halo ' + val('tema-halo-int') + '%'].filter(Boolean);
                resumen.textContent = (sucio ? 'Sin guardar · ' : '') + partes.join(' · ');
                resumen.classList.toggle('pend', sucio);
            };

            const refrescar = () => {
                if (haloAuto && colorHalo) colorHalo.disabled = haloAuto.checked;
                pintarFondo();
                actualizarResumen();
            };

            // Aplica al momento lo que se ve en la interfaz (modo, acento, barra y burbujas).
            const aplicar = () => {
                const modo = (card.querySelector('input[name="tema_modo"]:checked') || {}).value || 'usuario';
                raiz.setAttribute('data-theme', TEMA[modo] || localStorage.getItem('theme') || 'dark');

                const p = paleta();
                if (p) {
                    const claro = raiz.getAttribute('data-theme') === 'light';
                    const c = claro ? p.dataset.claro : p.dataset.oscuro;
                    raiz.style.setProperty('--primary', c);
                    raiz.style.setProperty('--primary-hover', oscurecer(c, 0.12));
                    raiz.style.setProperty('--primary-glow', rgba(c, claro ? .15 : .25));
                    raiz.style.setProperty('--primary-soft', rgba(c, claro ? .12 : .16));
                    raiz.style.setProperty('--primary-line', rgba(c, claro ? .35 : .45));
                    raiz.style.setProperty('--on-primary', textoSobre(c));
                    raiz.style.setProperty('--on-primary-hover', textoSobre(oscurecer(c, 0.12)));
                    raiz.style.setProperty('--primary-ink', tinta(c, claro ? '#f5f7fa' : '#1e293b'));
                }

                const nombres = card.querySelector('input[name="nombres_herramientas"]:checked');
                if (nombres) raiz.classList.toggle('herr-con-nombres', nombres.value === '1');

                const menu = card.querySelector('#tema-menu');
                if (menu) {   // el modo se aplica al guardar; aquí solo se explica
                    const ayuda = document.getElementById('tema-menu-ayuda');
                    if (ayuda && AYUDA_MENU[menu.value]) ayuda.textContent = AYUDA_MENU[menu.value];
                }

                const ayudaChk = card.querySelector('input[name="ayuda_burbujas"]:checked');
                if (ayudaChk) raiz.classList.toggle('sin-ayuda-burbujas', ayudaChk.value === '0');

                refrescar();
            };

            // Conmutador claro/oscuro de la vista previa (no toca el modo del proyecto).
            card.querySelectorAll('[data-previa-tema]').forEach(btn => {
                const activo = btn.dataset.previaTema === previaTema;
                btn.classList.toggle('activo', activo);
                btn.setAttribute('aria-pressed', activo ? 'true' : 'false');
                btn.addEventListener('click', () => {
                    previaTema = btn.dataset.previaTema;
                    card.querySelectorAll('[data-previa-tema]').forEach(b => {
                        const on = b === btn;
                        b.classList.toggle('activo', on);
                        b.setAttribute('aria-pressed', on ? 'true' : 'false');
                    });
                    refrescar();
                });
            });

            form.addEventListener('input', (e) => {
                if (e.target.matches('[data-tema-rango]')) salida(e.target);
                sucio = true;
                refrescar();
            });

            form.addEventListener('change', () => {
                sucio = true;
                aplicar();
            });

            form.addEventListener('submit', () => { sucio = false; });

            // Aviso al salir con cambios sin guardar (el formulario es largo y el guardado va al final).
            window.addEventListener('beforeunload', (e) => {
                if (!sucio) return;
                e.preventDefault();
                e.returnValue = '';
            });

            // Restablecer color y fondo a los valores de fábrica (la paleta base, sin textura y halo por defecto).
            const restablecer = document.getElementById('tema-restablecer');
            if (restablecer) restablecer.addEventListener('click', () => {
                const marcar = (name, value) => {
                    const el = card.querySelector('input[name="' + name + '"][value="' + value + '"]');
                    if (el) el.checked = true;
                };
                const poner = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
                marcar('tema_paleta', DEFECTO.paleta);
                marcar('tema_textura', 'ninguna');
                poner('tema-tex-int', DEFECTO.texInt);
                poner('tema-halo-int', DEFECTO.haloInt);
                poner('tema-halo-exp', DEFECTO.haloExp);
                if (haloAuto) haloAuto.checked = true;
                card.querySelectorAll('[data-tema-rango]').forEach(salida);
                sucio = true;
                aplicar();
            });

            card.querySelectorAll('[data-tema-rango]').forEach(salida);
            refrescar();
        })();
    </script>
</div>

<?php
$caDefAvance = \Classes\ColoresEstado::avance(null);
$caDefSalud = \Classes\ColoresEstado::salud(null);
$caUsarTema = !$estadosPersonalizados;
$caSimbologias = $simbologiasAvance ?? [];
?>
<div class="card" id="colores-avance">
    <h3 class="card-titulo"><i class="fa-solid fa-palette"></i> Colores de avance y salud</h3>
    <p class="text-muted text-sm">Se aplican al Programa, Lookahead, Línea de tiempo, Last Planner, Vplan, Inicio, Portafolio, Salud y las exportaciones PDF/ODS/XLSX. «Atrasada» usa el mismo rojo que «restricción». Sin configuración, cada tema (claro/oscuro) mantiene sus colores.</p>

    <?php if (!($estadosDisponibles ?? false)): ?>
        <div class="alerta alerta-error"><i class="fa-solid fa-triangle-exclamation"></i> Falta aplicar <code>database/migracion_colores_estado.sql</code> para guardar esta configuración.</div>
    <?php else: ?>
        <?php if (($_GET['colores'] ?? '') === 'ok'): ?><div class="alerta alerta-exito">Colores guardados.</div><?php endif; ?>
        <?php if (($caError = (string)($_GET['colores_error'] ?? '')) !== ''): ?><div class="alerta alerta-error"><?php echo s($caError); ?></div><?php endif; ?>

        <form method="POST" action="/ajustes/colores-avance" class="colores-avance-form" id="colores-avance-form">
            <input type="hidden" name="proyecto_id" value="<?php echo (int)$proyecto->id; ?>">
            <label class="colores-avance-usar" for="ca-usar-tema">
                <input type="checkbox" name="usar_tema" id="ca-usar-tema" value="1"<?php echo $caUsarTema ? ' checked' : ''; ?>>
                Usar los colores del tema (sin personalizar)
            </label>

            <fieldset class="colores-avance-grupo">
                <legend>Avance de actividades</legend>
                <?php
                $caAvance = [
                    'completada' => ['Completada', 'fa-solid fa-circle-check', 'Actividad terminada'],
                    'en_proceso' => ['En proceso', 'fa-solid fa-spinner', 'Avance mayor que 0 y menor que 100'],
                    'no_iniciada' => ['No iniciada', 'fa-regular fa-circle', 'Sin avance'],
                    'restriccion' => ['Con restricción', 'fa-solid fa-lock', 'También pinta «Atrasada»'],
                ];
                foreach ($caAvance as $k => [$caEtq, $caIco, $caAyuda]): ?>
                    <label class="colores-avance-color" for="ca-avance-<?php echo s($k); ?>">
                        <input type="color" id="ca-avance-<?php echo s($k); ?>" name="avance[<?php echo s($k); ?>]" value="<?php echo s($coloresAvance[$k] ?? $caDefAvance[$k]); ?>" data-default="<?php echo s($caDefAvance[$k]); ?>"<?php echo $caUsarTema ? ' disabled' : ''; ?>>
                        <span><b><i class="<?php echo s($caIco); ?>" aria-hidden="true"></i> <?php echo s($caEtq); ?></b><small><?php echo s($caAyuda); ?></small></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>

            <fieldset class="colores-avance-grupo">
                <legend>Salud del proyecto</legend>
                <?php
                $caSalud = [
                    'ok' => ['En orden', 'fa-solid fa-circle-check', 'Semáforo verde'],
                    'aviso' => ['Requiere atención', 'fa-solid fa-triangle-exclamation', 'Semáforo amarillo'],
                    'critico' => ['Urgente', 'fa-solid fa-circle-exclamation', 'Semáforo rojo'],
                ];
                foreach ($caSalud as $k => [$caEtq, $caIco, $caAyuda]): ?>
                    <label class="colores-avance-color" for="ca-salud-<?php echo s($k); ?>">
                        <input type="color" id="ca-salud-<?php echo s($k); ?>" name="salud[<?php echo s($k); ?>]" value="<?php echo s($coloresSalud[$k] ?? $caDefSalud[$k]); ?>" data-default="<?php echo s($caDefSalud[$k]); ?>"<?php echo $caUsarTema ? ' disabled' : ''; ?>>
                        <span><b><i class="<?php echo s($caIco); ?>" aria-hidden="true"></i> <?php echo s($caEtq); ?></b><small><?php echo s($caAyuda); ?></small></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>

            <div class="colores-avance-copiar">
                <label for="ca-copiar-simbologia">Copiar de una simbología</label>
                <select id="ca-copiar-simbologia"<?php echo $caSimbologias ? '' : ' disabled'; ?>>
                    <option value="">— Elegir —</option>
                    <?php foreach ($caSimbologias as $sg): ?>
                        <option value="<?php echo (int)$sg['id']; ?>" data-colores="<?php echo s(json_encode($sg['colores'], JSON_UNESCAPED_UNICODE)); ?>"><?php echo s($sg['nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
                <small><?php echo $caSimbologias ? 'Rellena los colores de avance con los de la leyenda; no los guarda hasta pulsar «Guardar colores».' : 'No hay simbologías con colores COMPLETE / IN PROGRESS / ON HOLD / CONSTRAIN en este proyecto.'; ?></small>
            </div>

            <div class="colores-avance-previa" id="ca-previa">
                <div class="colores-avance-fila">
                    <span class="colores-avance-titulo">Vista previa</span>
                    <span class="estado-badge estado-completada" id="ca-prev-completada" style="--estado-color:<?php echo s($coloresAvance['completada'] ?? $caDefAvance['completada']); ?>;--estado-ink:var(--estado-completada-ink, var(--success-ink))"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Completada</span>
                    <span class="estado-badge estado-en_proceso" id="ca-prev-en_proceso" style="--estado-color:<?php echo s($coloresAvance['en_proceso'] ?? $caDefAvance['en_proceso']); ?>;--estado-ink:var(--estado-en-proceso-ink, var(--warning-ink))"><i class="fa-solid fa-spinner" aria-hidden="true"></i> En proceso</span>
                    <span class="estado-badge estado-no_iniciada" id="ca-prev-no_iniciada" style="--estado-color:<?php echo s($coloresAvance['no_iniciada'] ?? $caDefAvance['no_iniciada']); ?>;--estado-ink:var(--estado-no-iniciada-ink, var(--text-muted))"><i class="fa-regular fa-circle" aria-hidden="true"></i> No iniciada</span>
                    <span class="estado-badge estado-restriccion" id="ca-prev-restriccion" style="--estado-color:<?php echo s($coloresAvance['restriccion'] ?? $caDefAvance['restriccion']); ?>;--estado-ink:var(--estado-restriccion-ink, var(--danger-ink))"><i class="fa-solid fa-lock" aria-hidden="true"></i> Restricción</span>
                </div>
                <div class="estado-barra estado-completada" id="ca-prev-barra" style="--estado-color:<?php echo s($coloresAvance['completada'] ?? $caDefAvance['completada']); ?>"><span style="width:68%"></span></div>
                <div class="colores-avance-fila">
                    <span class="colores-avance-titulo">Salud</span>
                    <span class="salud-chip" id="ca-prev-salud-ok" style="--salud-color:<?php echo s($coloresSalud['ok'] ?? $caDefSalud['ok']); ?>;--salud-ink:var(--salud-ok-ink, var(--success-ink))"><i></i> En orden</span>
                    <span class="salud-chip" id="ca-prev-salud-aviso" style="--salud-color:<?php echo s($coloresSalud['aviso'] ?? $caDefSalud['aviso']); ?>;--salud-ink:var(--salud-aviso-ink, var(--warning-ink))"><i></i> Atención</span>
                    <span class="salud-chip" id="ca-prev-salud-critico" style="--salud-color:<?php echo s($coloresSalud['critico'] ?? $caDefSalud['critico']); ?>;--salud-ink:var(--salud-critico-ink, var(--danger-ink))"><i></i> Urgente</span>
                </div>
            </div>

            <div class="tema-guardar-acciones">
                <button type="button" class="btn btn-secondary" id="ca-reset"><i class="fa-solid fa-rotate-left"></i> Usar los colores del tema</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Guardar colores</button>
            </div>
        </form>

        <script>
        (function () {
            const form = document.getElementById('colores-avance-form');
            if (!form) return;
            const usar = document.getElementById('ca-usar-tema');
            const input = (grupo, clave) => form.querySelector('input[name="' + grupo + '[' + clave + ']"]');
            const DEF = <?php echo json_encode(['avance' => $caDefAvance, 'salud' => $caDefSalud], JSON_UNESCAPED_UNICODE); ?>;
            const rgb = h => [1, 3, 5].map(i => parseInt(h.substr(i, 2), 16));
            const lum = ([r, g, b]) => {
                const c = v => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
                return 0.2126 * c(r) + 0.7152 * c(g) + 0.0722 * c(b);
            };
            const contraste = (a, b) => { const la = lum(a), lb = lum(b); return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05); };
            const fondo = () => {
                const v = getComputedStyle(document.documentElement).getPropertyValue('--bg-secondary').trim();
                return /^#[0-9a-f]{6}$/i.test(v) ? v : '#0f172a';
            };
            // Texto legible sobre la superficie (no encima del relleno sólido).
            const ink = (h, f) => {
                let c = rgb(h);
                const cf = rgb(f);
                if (contraste(c, cf) >= 4.5) return h;
                const hacia = lum(cf) > 0.35 ? 0 : 255;
                for (let i = 0; i < 16 && contraste(c, cf) < 4.5; i++) c = c.map(v => Math.round(v + (hacia - v) * 0.12));
                return '#' + c.map(v => v.toString(16).padStart(2, '0')).join('');
            };
            const colorDe = (grupo, clave) => {
                if (usar.checked) return DEF[grupo][clave];
                const i = input(grupo, clave);
                return i && i.value ? i.value : DEF[grupo][clave];
            };
            const pintar = () => {
                const bg = fondo();
                ['completada', 'en_proceso', 'no_iniciada', 'restriccion'].forEach(k => {
                    const el = document.getElementById('ca-prev-' + k);
                    if (!el) return;
                    const c = colorDe('avance', k);
                    el.style.setProperty('--estado-color', c);
                    el.style.setProperty('--estado-ink', ink(c, bg));
                });
                const barra = document.getElementById('ca-prev-barra');
                if (barra) barra.style.setProperty('--estado-color', colorDe('avance', 'completada'));
                ['ok', 'aviso', 'critico'].forEach(k => {
                    const el = document.getElementById('ca-prev-salud-' + k);
                    if (!el) return;
                    const c = colorDe('salud', k);
                    el.style.setProperty('--salud-color', c);
                    el.style.setProperty('--salud-ink', ink(c, bg));
                });
            };
            const alternar = () => {
                form.querySelectorAll('input[type=color]').forEach(i => i.disabled = usar.checked);
                pintar();
            };
            usar.addEventListener('change', alternar);
            form.querySelectorAll('input[type=color]').forEach(i => i.addEventListener('input', pintar));
            document.getElementById('ca-reset').addEventListener('click', () => {
                form.querySelectorAll('input[type=color]').forEach(i => { if (i.dataset.default) i.value = i.dataset.default; });
                usar.checked = true;
                alternar();
            });
            const copiar = document.getElementById('ca-copiar-simbologia');
            if (copiar) copiar.addEventListener('change', () => {
                const opt = copiar.options[copiar.selectedIndex];
                if (!opt || !opt.dataset.colores) return;
                let c;
                try { c = JSON.parse(opt.dataset.colores); } catch (_) { return; }
                Object.keys(c).forEach(k => { const i = input('avance', k); if (i) i.value = c[k]; });
                usar.checked = false;
                alternar();
            });
            alternar();
        })();
        </script>
    <?php endif; ?>
</div>

</section>

<section class="ajustes-seccion ctl-seccion" id="novedades">
    <h3 class="seccion-titulo"><i class="fa-solid fa-bullhorn"></i> <?php echo s(t('Novedades de la plataforma')); ?></h3>
    <div class="card">
        <p class="text-muted text-sm">Lo que se publica aquí es lo mismo que avisa la campana de la barra superior.<?php if ($novedadesSinVer > 0): ?> Tienes <strong><?php echo (int)$novedadesSinVer; ?></strong> sin ver.<?php endif; ?></p>
        <?php if ($novedadesSinVer > 0): ?>
            <form method="POST" action="/novedades/vistas" style="margin:0 0 1.2rem">
                <input type="hidden" name="volver" value="/ajustes?proyecto=<?php echo (int)$proyecto->id; ?>#novedades">
                <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-check-double"></i> Marcar como vistas</button>
            </form>
        <?php endif; ?>
        <?php $novedades = $novedadesPlataforma; include __DIR__ . '/../templates/novedades-lista.php'; ?>
    </div>
</section>

<section class="ajustes-seccion ctl-seccion" id="empezar">
<div class="card" id="por-donde-empezar">
    <h3 class="card-titulo"><i class="fa-solid fa-flag-checkered"></i> Por dónde empezar</h3>
    <p class="text-muted text-sm">Ruta recomendada para arrancar el proyecto. Lo que captures aquí se guarda en la herramienta correspondiente.</p>
    <?php $pdeProyecto = $proyecto; $pdeModo = 'lista'; $pdeEnModal = false; include __DIR__ . '/../templates/por-donde-empezar.php'; ?>
</div>

</section>

<section class="ajustes-seccion ctl-seccion" id="datos">
    <h3 class="seccion-titulo"><i class="fa-solid fa-database"></i> Datos</h3>
<div class="card" id="almacenamiento">
    <h3 class="card-titulo"><i class="fa-solid fa-database"></i> <?php echo s(t('Almacenamiento')); ?></h3>
    <p class="text-muted text-sm">Cada proyecto dispone de <?php echo $fmt($limite); ?> para sus archivos, fotos, planos, fichas y logos. No cuenta lo generado al exportar.</p>
    <?php if ($orgAlm && $limiteCuenta !== null): ?>
        <p class="text-muted text-sm">
            <i class="fa-solid fa-building"></i> <strong><?php echo s($orgAlm->nombre); ?></strong> usa
            <strong><?php echo $fmt((int)$usadoCuenta); ?></strong> de <?php echo $fmt($limiteCuenta); ?>
            (<?php echo number_format(min(100, $limiteCuenta > 0 ? $usadoCuenta / $limiteCuenta * 100 : 0), 1); ?> %).
            Las obras archivadas también ocupan espacio.
        </p>
    <?php endif; ?>
    <?php if ($puedeAjustarAlmacenamiento): ?>
        <form method="POST" action="/ajustes/almacenamiento">
            <input type="hidden" name="proyecto_id" value="<?php echo (int)$proyecto->id; ?>">
            <div class="form-grid form-grid-inline" style="margin-top:1rem">
                <div class="campo">
                    <label for="limite_almacenamiento_mb">Espacio del proyecto (MB)</label>
                    <input type="number" id="limite_almacenamiento_mb" name="limite_almacenamiento_mb" min="0" max="100000" step="1" value="<?php echo $limiteMb ?>">
                </div>
                <div class="campo" style="align-self:end">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-arrows-up-down"></i> Ampliar o reducir
                    </button>
                </div>
            </div>
        </form>
        <p class="text-muted text-sm" style="margin-top:.6rem">
            <?php if ($limiteMb > 0): ?>
                Límite propio de este proyecto: <strong><?php echo number_format($limiteMb, 0, '.', ','); ?> MB</strong>.
                Escribe <strong>0</strong> para volver al límite heredado (<?php echo $fmt($limiteHeredado); ?>).
            <?php else: ?>
                Este proyecto usa el límite heredado: <strong><?php echo $fmt($limiteHeredado); ?></strong>. Escribe los MB que quieras asignarle.
            <?php endif; ?>
            <?php if (!empty($_GET['alm'])): ?>
                <br><span class="text-sm" style="color:var(--primary)">Espacio actualizado.</span>
            <?php endif; ?>
        </p>
    <?php elseif (is_admin()): ?>
        <p class="text-muted text-sm" style="margin-top:.8rem">
            <i class="fa-solid fa-lock"></i> Este proyecto usa el límite heredado: <strong><?php echo $fmt($limiteHeredado); ?></strong>.
        </p>
    <?php endif; ?>
    <div class="alm-barra" title="<?php echo number_format($pct, 1); ?> %"><span class="<?php echo $pct >= 90 ? 'alm-rojo' : ($pct >= 70 ? 'alm-amarillo' : ''); ?>" style="width: <?php echo number_format($pct, 2, '.', ''); ?>%"></span></div>
    <p><strong><?php echo $fmt($usado); ?></strong> usados de <?php echo $fmt($limite); ?> · <?php echo number_format($pct, 1); ?> % · libres <?php echo $fmt(max(0, $limite - $usado)); ?></p>
    <table class="tabla">
        <thead><tr><th><?php echo s(t('Concepto')); ?></th><th class="text-right"><?php echo s(t('Ocupado')); ?></th></tr></thead>
        <tbody>
        <?php foreach ($alm as $nombre => $bytes): ?>
            <tr><td><?php echo s($nombre); ?></td><td class="mono text-right"><?php echo $fmt($bytes); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card" id="respaldo-proyecto">
    <h3 class="card-titulo"><i class="fa-solid fa-clock-rotate-left"></i> Respaldo de proyecto</h3>
    <?php if (!puede_eliminar_proyecto($proyecto)): ?>
        <p class="text-muted text-sm">Solo el propietario del proyecto y el administrador pueden crear o restaurar respaldos. Si necesitas volver a una versión anterior, pídeselo al administrador.</p>
    <?php else: ?>
    <p class="text-muted text-sm">Guarda una copia de los datos y archivos de este proyecto para poder recuperar los cambios del día anterior. Se hace a mano con el botón o automáticamente cada noche a las <?php echo \Classes\RespaldoProyecto::HORA_AUTO; ?>. Se conserva un respaldo diario, uno semanal y uno mensual, además de los manuales. Restaurar no borra archivos del servidor; solo devuelve los que falten.</p>
    <?php if (!empty($_GET['resp_msg'])): ?><div class="alerta <?php echo ($_GET['resp'] ?? '') === 'error' ? 'alerta-error' : 'alerta-exito'; ?>"><?php echo s($_GET['resp_msg']); ?></div><?php endif; ?>
    <div style="display:flex;gap:1rem;flex-wrap:wrap;align-items:center;margin-bottom:1rem">
        <form method="POST" action="/ajustes/respaldo/crear">
            <input type="hidden" name="proyecto_id" value="<?php echo $pidResp; ?>">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Respaldar ahora</button>
        </form>
        <form method="POST" action="/ajustes/respaldo/restaurar" data-confirm="Restaurar el último respaldo|Se reemplazarán los datos actuales del proyecto por los del último respaldo. Antes se guardará una copia del estado actual. ¿Continuar?|Restaurar">
            <input type="hidden" name="proyecto_id" value="<?php echo $pidResp; ?>">
            <button type="submit" class="btn btn-secondary"<?php echo $respAnterior ? '' : ' disabled'; ?>><i class="fa-solid fa-rotate-left"></i> Restaurar desde el respaldo anterior<?php echo $respAnterior ? ' (' . date('d/m/Y H:i', $respAnterior['fecha']) . ')' : ''; ?></button>
        </form>
        <form method="POST" action="/ajustes/respaldo/automatico">
            <input type="hidden" name="proyecto_id" value="<?php echo $pidResp; ?>">
            <label class="campo-check"><input type="checkbox" name="auto" value="1" onchange="this.form.submit()"<?php echo \Classes\RespaldoProyecto::automatico($pidResp) ? ' checked' : ''; ?>> Respaldo automático diario (<?php echo \Classes\RespaldoProyecto::HORA_AUTO; ?>)</label>
        </form>
    </div>
    <?php if ($respaldos): ?>
    <table class="tabla">
        <thead><tr><th>Fecha</th><th>Tipo</th><th class="text-right">Tamaño</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($respaldos as $r): ?>
            <tr>
                <td class="mono"><?php echo date('d/m/Y H:i', $r['fecha']); ?></td>
                <td><?php echo s($etiquetaResp[$r['tipo']] ?? $r['tipo']); ?></td>
                <td class="mono text-right"><?php echo $fmt($r['bytes']); ?></td>
                <td style="display:flex;gap:.6rem;justify-content:flex-end;flex-wrap:wrap">
                    <a class="btn btn-ghost" href="/ajustes/respaldo/descargar?proyecto=<?php echo $pidResp; ?>&archivo=<?php echo urlencode($r['archivo']); ?>"><i class="fa-solid fa-download"></i></a>
                    <form method="POST" action="/ajustes/respaldo/restaurar" data-confirm="Restaurar este respaldo|Se restaurará el proyecto a este respaldo. Antes se guardará una copia del estado actual.|Restaurar">
                        <input type="hidden" name="proyecto_id" value="<?php echo $pidResp; ?>"><input type="hidden" name="archivo" value="<?php echo s($r['archivo']); ?>">
                        <button type="submit" class="btn btn-ghost" title="Restaurar"><i class="fa-solid fa-rotate-left"></i></button>
                    </form>
                    <form method="POST" action="/ajustes/respaldo/eliminar" data-confirm="Eliminar respaldo|Se eliminará este respaldo. Esta acción no se puede deshacer.|Eliminar">
                        <input type="hidden" name="proyecto_id" value="<?php echo $pidResp; ?>"><input type="hidden" name="archivo" value="<?php echo s($r['archivo']); ?>">
                        <button type="submit" class="btn btn-ghost" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p class="text-muted">Aún no hay respaldos de este proyecto.</p>
    <?php endif; ?>
    <?php endif; ?>
</div>

</section>

<section class="ajustes-seccion ctl-seccion" id="android">
    <h3 class="seccion-titulo"><i class="fa-solid fa-mobile-screen"></i> <?php echo s(t('App Android')); ?></h3>
    <div class="card">
        <h3 class="card-titulo"><i class="fa-brands fa-android"></i> <?php echo s(t('Project Web para Android')); ?><?php echo !empty($apk['version']) ? ' · v' . s($apk['version']) : ''; ?></h3>
        <div style="display:flex;gap:1.4rem;align-items:center;flex-wrap:wrap">
            <img src="/build/img/projectweb.svg" alt="Project Web" width="96" height="96" loading="lazy" style="width:9.6rem;height:9.6rem;flex:0 0 auto">
            <div style="flex:1 1 28rem;min-width:0">
                <p class="text-muted text-sm" style="margin-top:0">
                    <?php echo s(t('Lleva tus obras en el teléfono. La app está pensada para funcionar sin conexión y con el asistente de IA en el dispositivo.')); ?>
                </p>
                <?php if (!empty($apk['archivo'])): ?>
                    <p class="text-sm" style="margin:.4rem 0">
                        <strong><?php echo s(t('Versión')); ?> <?php echo s($apk['version']); ?></strong>
                        <span class="text-muted">· <?php echo number_format($apk['tam'] / 1048576, 1); ?> MB · <?php echo s(date('d/m/Y', $apk['fecha'])); ?></span>
                    </p>
                    <?php if (!empty($apk['notas'])): ?><p class="text-muted text-sm" style="margin:.2rem 0"><?php echo s($apk['notas']); ?></p><?php endif; ?>
                    <div style="display:flex;gap:.8rem;flex-wrap:wrap;margin:1rem 0">
                        <a href="/api/android/descargar" class="btn btn-primary"><i class="fa-solid fa-download"></i> <?php echo s(t('Descargar APK')); ?></a>
                        <?php if (is_admin()): ?><a href="/sistema#android" class="btn btn-ghost"><i class="fa-solid fa-upload"></i> <?php echo s(t('Publicar otra versión')); ?></a><?php endif; ?>
                    </div>
                    <p class="text-muted text-sm" style="margin-bottom:0">
                        <?php echo s(t('Abre el APK y permite instalar apps de esta fuente. Para actualizar, descarga la versión nueva encima de la anterior: no desinstales.')); ?>
                    </p>
                <?php else: ?>
                    <p class="text-muted"><?php echo s(t('Aún no hay una versión publicada.')); ?><?php echo is_admin() ? ' ' . s(t('Súbela desde Sistema → App Android.')) : ''; ?></p>
                    <?php if (is_admin()): ?><a href="/sistema#android" class="btn btn-primary"><i class="fa-solid fa-upload"></i> <?php echo s(t('Publicar la primera versión')); ?></a><?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php if (is_admin() || $esElectron): ?>
<section class="ajustes-seccion ctl-seccion" id="equipo">
    <h3 class="seccion-titulo"><i class="fa-solid fa-desktop"></i> Equipo</h3>
<?php if (is_admin()): $instaladores = \Classes\Instaladores::listar(); $verInst = \Classes\Instaladores::version(); ?>
<div class="card" id="app-escritorio">
    <h3 class="card-titulo"><i class="fa-solid fa-desktop"></i> Aplicación de escritorio<?php echo $verInst ? ' · v' . s($verInst) : ''; ?></h3>
    <p class="text-muted text-sm">Instala la aplicación en tu equipo para usar las herramientas de IA y el modo sin conexión. Solo la ve el administrador.</p>
    <?php if ($instaladores): ?>
        <div style="display:flex;gap:1rem;flex-wrap:wrap">
        <?php foreach ($instaladores as $a): if (!preg_match('/\.(deb|AppImage|exe|dmg|rpm|zip)$/i', $a['nombre'])) continue; ?>
            <a class="btn btn-primary" href="/sistema/instalador?archivo=<?php echo urlencode($a['nombre']); ?>"><i class="fa-solid fa-download"></i> <?php echo s($a['nombre']); ?> <span class="text-sm">(<?php echo number_format($a['tam'] / 1048576, 1); ?> MB)</span></a>
        <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="text-muted">Aún no hay instaladores publicados. Súbelos desde <a href="/sistema#escritorio">Sistema</a>.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (str_contains($_SERVER['HTTP_USER_AGENT'] ?? '', 'Electron/')): // el modo sin conexión es solo de la app de escritorio ?>
<div class="card" id="sin-conexion">
    <h3 class="card-titulo"><i class="fa-solid fa-plane"></i> Modo sin conexión (este equipo)</h3>
    <p class="text-muted text-sm">Guarda en este equipo las pantallas que abres y los cambios de estado de las órdenes de cambio. Sin red puedes seguir consultando y marcando avances; al volver la conexión se suben solos. Si algo cambió en el servidor mientras tanto, se te pregunta cuál versión queda. También funciona dentro de la aplicación de escritorio. Las fotos y los archivos grandes requieren conexión.</p>
    <label class="campo-check"><input type="checkbox" id="po-offline-activar"> Activar el modo sin conexión en este equipo</label>
    <div id="po-offline-acciones" hidden style="margin-top:1rem;display:flex;gap:1rem;align-items:center;flex-wrap:wrap">
        <button type="button" class="btn btn-primary" id="po-offline-bajar"><i class="fa-solid fa-download"></i> Descargar este proyecto para usarlo sin conexión</button>
        <span id="po-offline-estado" class="text-muted text-sm"></span>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {   // el bundle (POOffline) se carga al final de la página
    const chk = document.getElementById('po-offline-activar'), acc = document.getElementById('po-offline-acciones'), est = document.getElementById('po-offline-estado');
    if (!window.POOffline) { chk.disabled = true; est.textContent = 'Este navegador no admite el modo sin conexión.'; return; }
    const pintar = async () => {
        chk.checked = POOffline.activo(); acc.hidden = !chk.checked;
        if (chk.checked) { const n = (await POOffline.listar().catch(() => [])).length; est.textContent = n ? n + ' cambio(s) en la cola' : ''; }
    };
    chk.addEventListener('change', async () => {
        if (chk.checked) { const ok = await POOffline.activar(); if (!ok) est.textContent = 'No se pudo registrar el servicio sin conexión (requiere https o localhost).'; }
        else await POOffline.desactivar();
        pintar();
    });
    document.getElementById('po-offline-bajar').addEventListener('click', async e => {
        e.target.disabled = true;
        const n = await POOffline.precargar(new URLSearchParams(location.search).get('proyecto'), (h, t) => { est.textContent = 'Descargando ' + h + ' de ' + t + '…'; });
        est.textContent = 'Listo: ' + n + ' pantalla(s) guardadas en este equipo.';
        e.target.disabled = false;
    });
    pintar();
});
</script>
<?php endif; ?>

</section>
<?php endif; ?>

<?php if ($esCliente): ?>
<section class="ajustes-seccion ctl-seccion" id="accesos">
    <h3 class="seccion-titulo"><i class="fa-solid fa-user-lock"></i> Accesos al proyecto</h3>
    <div class="card">
        <h3 class="card-titulo"><i class="fa-solid fa-user-group"></i> Quién entra a «<?php echo s($proyecto->nombre); ?>»</h3>
        <p class="text-muted text-sm">Marca a las personas de tu equipo que pueden entrar a <strong>este</strong> proyecto. Sus permisos (ver o editar y en qué herramientas) se cambian en <a href="/usuarios">Mi equipo</a>: aquí solo decides el acceso a esta obra.</p>
        <?php if (isset($_GET['ok']) && $_GET['ok'] === 'accesos'): ?><div class="alerta alerta-exito">Accesos guardados.</div><?php endif; ?>
        <?php if (!$equipoDisponible): ?>
            <p class="text-muted">Todavía no tienes equipo. <a href="/usuarios/crear?tipo=colaborador">Crea un colaborador</a> o <a href="/usuarios/crear?tipo=visitante">un visitante</a>.</p>
        <?php else: ?>
        <form method="POST" action="/ajustes/accesos">
            <input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>">
            <?php
            $items = array_map(fn($u) => [
                'id' => (int)$u->id, 'titulo' => $u->nombre,
                'detalle' => $u->esColaborador() ? 'Colaborador' : 'Visitante',
            ], $equipoDisponible);
            $nombreCampo = 'usuarios';
            $marcados = $equipoProyecto ?? [];
            include __DIR__ . '/../templates/lista-accesos.php';
            ?>
            <div style="margin-top:1.2rem;display:flex;gap:1rem;flex-wrap:wrap">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Guardar accesos</button>
                <a href="/usuarios" class="btn btn-ghost">Gestionar mi equipo</a>
            </div>
        </form>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($esCliente || is_admin()): ?>
<section class="ajustes-seccion ctl-seccion" id="cuenta-sec">
    <h3 class="seccion-titulo"><i class="fa-solid fa-user-shield"></i> Cuenta</h3>
<?php if ($esCliente): ?>
<div class="card">
    <h3 class="card-titulo"><i class="fa-solid fa-headset"></i> <?php echo s(t('Soporte')); ?></h3>
    <p class="text-muted text-sm"><?php echo s(t('¿Tienes una duda o necesitas ayuda? Escríbenos desde aquí y el administrador recibirá tu mensaje.')); ?></p>
    <a href="/soporte" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> <?php echo s(t('Abrir soporte')); ?></a>
</div>
<?php endif; ?>

<div class="card" id="cuenta">
    <h3 class="card-titulo"><i class="fa-solid fa-key"></i> <?php echo s(t('Cambiar contraseña')); ?></h3>
    <?php if (isset($_GET['pw'])): ?><div class="alerta alerta-exito"><?php echo s(t('Tu contraseña se actualizó correctamente.')); ?></div><?php endif; ?>
    <?php if (!empty($_GET['pw_error'])): ?><div class="alerta alerta-error"><?php echo s($_GET['pw_error']); ?></div><?php endif; ?>
    <form method="POST" action="/cuenta/password" class="formulario" autocomplete="off">
        <input type="hidden" name="proyecto" value="<?php echo s($proyecto->id); ?>">
        <div class="campo">
            <label for="password_actual"><?php echo s(t('Contraseña actual')); ?></label>
            <input type="password" id="password_actual" name="password_actual" autocomplete="current-password" required>
        </div>
        <div class="campo">
            <label for="password_nueva"><?php echo s(t('Nueva contraseña')); ?></label>
            <input type="password" id="password_nueva" name="password_nueva" minlength="10" autocomplete="new-password" required>
        </div>
        <div class="campo">
            <label for="password_nueva2"><?php echo s(t('Repetir nueva contraseña')); ?></label>
            <input type="password" id="password_nueva2" name="password_nueva2" minlength="10" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-lock"></i> <?php echo s(t('Actualizar contraseña')); ?></button>
    </form>
</div>

<?php $nSesiones = count($sesiones ?? []); ?>
<div class="card" id="sesiones">
    <h3 class="card-titulo"><i class="fa-solid fa-shield-halved"></i> <?php echo s(t('Sesiones y dispositivos')); ?></h3>
    <p class="text-muted text-sm">
        <?php echo $nSesiones === 1
            ? s(t('Tienes 1 dispositivo con la sesión abierta.'))
            : s(t('Tienes {n} dispositivos con la sesión abierta.', ['n' => $nSesiones])); ?>
        <?php echo s(t('Desde aquí puedes ver dónde iniciaste sesión y cerrar los dispositivos que ya no uses.')); ?>
    </p>
    <a href="/cuenta/sesiones" class="btn btn-primary"><i class="fa-solid fa-shield-halved"></i> <?php echo s(t('Gestionar sesiones')); ?></a>
</div>
</section>
<?php endif; ?>

</div>
</div>
<script src="/vendor/control.js" defer></script>
