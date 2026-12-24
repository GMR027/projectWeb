<?php
/**
 * Seguimiento de pendientes. Variables: $proyecto, $disponible, $items, $conteo, $vista,
 * $filtros, $personas, $puedeEditar, $eventos, $seleccionada, $uid, $hoy, $ok, $error.
 */
$pid = (int)$proyecto->id;
$vistas = [
    'atender' => ['Por atender', 'fa-list-check'],
    'vencidos' => ['Vencidos', 'fa-clock'],
    'mios' => ['Míos', 'fa-hand'],
    'pospuestos' => ['Pospuestos', 'fa-clock-rotate-left'],
    'descartados' => ['Descartados', 'fa-ban'],
    'resueltos' => ['Resueltos', 'fa-circle-check'],
    'todos' => ['Todos', 'fa-layer-group'],
];
$cuentas = [
    'atender' => (int)$conteo['atender'],
    'vencidos' => (int)$conteo['vencidos'],
    'mios' => (int)$conteo['mios'],
    'pospuestos' => (int)$conteo['pospuestos'],
    'descartados' => (int)$conteo['descartados'],
    'resueltos' => (int)$conteo['resueltos'],
    'todos' => (int)$conteo['todos'],
];
$tabUrl = fn(string $v): string => '/seguimiento?' . http_build_query(['proyecto' => $pid, 'vista' => $v]);
$volverActual = (string)($_SERVER['REQUEST_URI'] ?? ('/seguimiento?proyecto=' . $pid));
$limpiar = '/seguimiento?' . http_build_query(['proyecto' => $pid, 'vista' => $vista]);
?>
<div class="page-header">
    <div>
        <span class="adm-eyebrow">Obra y seguimiento</span>
        <h2><i class="fa-solid fa-list-check"></i> Seguimiento</h2>
        <p class="text-muted"><?php echo s($proyecto->nombre); ?> · pendientes vencidos y en atención de todos los módulos.</p>
        <div class="adm-meta">
            <span><i class="fa-solid fa-circle-dot"></i> <b><?php echo (int)$conteo['atender']; ?></b> por atender</span>
            <span><i class="fa-solid fa-clock"></i> <b><?php echo (int)$conteo['vencidos']; ?></b> vencidos</span>
            <span><i class="fa-solid fa-hand"></i> <b><?php echo (int)$conteo['mios']; ?></b> míos</span>
        </div>
    </div>
    <div class="cb-acciones">
        <a href="/acciones?proyecto=<?php echo $pid; ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-bolt"></i> Acciones rápidas</a>
        <a href="/proyectos/ver?id=<?php echo $pid; ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-heart-pulse"></i> Salud</a>
    </div>
</div>

<?php if ($error !== ''): ?><div class="alerta alerta-error" role="alert"><?php echo s($error); ?></div><?php endif; ?>
<?php if ($ok !== ''): ?><div class="alerta alerta-ok" role="status"><?php echo s($ok); ?></div><?php endif; ?>
<?php if (!$disponible): ?>
<div class="alerta alerta-aviso" role="status">
    <i class="fa-solid fa-triangle-exclamation"></i> Falta aplicar <code>database/migracion_seguimiento.sql</code>:
    la lista se calcula en vivo y no puede guardar responsable, notas, posposiciones ni historial.
</div>
<?php endif; ?>

<div class="cb-kpis">
    <div class="cb-kpi <?php echo $conteo['atender'] ? 'is-warning' : 'is-success'; ?>">
        <span class="adm-kpi-icono"><i class="fa-solid fa-list-check"></i></span>
        <small>Por atender</small><strong><?php echo (int)$conteo['atender']; ?></strong><span>Pendientes y en atención vigentes</span>
    </div>
    <div class="cb-kpi <?php echo $conteo['vencidos'] ? 'is-danger' : 'is-success'; ?>">
        <span class="adm-kpi-icono"><i class="fa-solid fa-clock"></i></span>
        <small>Vencidos</small><strong><?php echo (int)$conteo['vencidos']; ?></strong><span>Ya pasó su fecha límite</span>
    </div>
    <div class="cb-kpi <?php echo $conteo['criticos'] ? 'is-danger' : 'is-success'; ?>">
        <span class="adm-kpi-icono"><i class="fa-solid fa-triangle-exclamation"></i></span>
        <small>Críticos</small><strong><?php echo (int)$conteo['criticos']; ?></strong><span>Requieren atención prioritaria</span>
    </div>
    <div class="cb-kpi <?php echo $conteo['atencion'] ? 'is-info' : ''; ?>">
        <span class="adm-kpi-icono"><i class="fa-solid fa-hand"></i></span>
        <small>En atención</small><strong><?php echo (int)$conteo['atencion']; ?></strong><span>Con responsable asignado</span>
    </div>
    <div class="cb-kpi">
        <span class="adm-kpi-icono"><i class="fa-solid fa-clock-rotate-left"></i></span>
        <small>Pospuestos</small><strong><?php echo (int)$conteo['pospuestos']; ?></strong><span>Vuelven en su fecha</span>
    </div>
    <div class="cb-kpi <?php echo $conteo['resueltos'] ? 'is-success' : ''; ?>">
        <span class="adm-kpi-icono"><i class="fa-solid fa-circle-check"></i></span>
        <small>Resueltos</small><strong><?php echo (int)$conteo['resueltos']; ?></strong><span>Cerrados al resolverse el origen</span>
    </div>
</div>

<nav class="pestanas seg-tabs" aria-label="Vistas de seguimiento">
    <?php foreach ($vistas as $vk => [$vt, $vi]): ?>
        <a href="<?php echo s($tabUrl($vk)); ?>" class="<?php echo $vista === $vk ? 'activo' : ''; ?>"<?php echo $vista === $vk ? ' aria-current="page"' : ''; ?>>
            <i class="fa-solid <?php echo s($vi); ?>" aria-hidden="true"></i> <?php echo s($vt); ?>
            <span class="seg-tab-n"><?php echo (int)$cuentas[$vk]; ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<form method="GET" action="/seguimiento" class="card seg-filtros" role="search">
    <input type="hidden" name="proyecto" value="<?php echo $pid; ?>">
    <input type="hidden" name="vista" value="<?php echo s($vista); ?>">
    <label>Buscar
        <input type="search" name="q" value="<?php echo s($filtros['q']); ?>" placeholder="Actividad, material, nota…" maxlength="120">
    </label>
    <label>Tipo
        <select name="tipo">
            <option value="">Todos</option>
            <?php foreach (\Classes\Seguimiento::TIPOS as $tk => $ti): ?>
                <option value="<?php echo s($tk); ?>"<?php echo $filtros['tipo'] === $tk ? ' selected' : ''; ?>><?php echo s($ti['titulo']); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Severidad
        <select name="severidad">
            <option value="">Todas</option>
            <option value="critico"<?php echo $filtros['severidad'] === 'critico' ? ' selected' : ''; ?>>Crítica</option>
            <option value="aviso"<?php echo $filtros['severidad'] === 'aviso' ? ' selected' : ''; ?>>Aviso</option>
        </select>
    </label>
    <label>Responsable
        <select name="responsable">
            <option value="">Todos</option>
            <option value="0"<?php echo $filtros['responsable'] === '0' ? ' selected' : ''; ?>>Sin responsable</option>
            <?php foreach ($personas as $per): ?>
                <option value="<?php echo (int)$per['id']; ?>"<?php echo $filtros['responsable'] === (string)(int)$per['id'] ? ' selected' : ''; ?>><?php echo s($per['nombre']); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <div class="seg-filtros-acciones">
        <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Filtrar</button>
        <a href="<?php echo s($limpiar); ?>" class="btn btn-ghost btn-sm">Limpiar</a>
    </div>
</form>

<?php if (!$items): ?>
    <div class="card seg-vacio">
        <i class="fa-regular fa-circle-check" aria-hidden="true"></i>
        <h3><?php echo $vista === 'atender' ? 'Nada pendiente por atender' : 'Sin pendientes en esta vista'; ?></h3>
        <p class="text-muted">
            <?php if ($vista === 'atender'): ?>
                No hay actividades atrasadas, materiales con fechas vencidas, restricciones vencidas ni otros pendientes del núcleo.
            <?php else: ?>
                Prueba con otra pestaña o <a href="<?php echo s($tabUrl('atender')); ?>">vuelve a «Por atender»</a>.
            <?php endif; ?>
        </p>
    </div>
<?php else: ?>
<div class="seg-lista">
    <?php foreach ($items as $it):
        $estado = (string)$it['estado'];
        $activo = \Classes\Seguimiento::esActivo($it);
        $gestionable = in_array($estado, ['pendiente', 'en_atencion', 'pospuesto'], true);
        $sel = $seleccionada !== '' && $seleccionada === $it['clave'];
        $idDom = $it['id'] > 0 ? 'seg-' . (int)$it['id'] : 'seg-e' . substr(md5((string)$it['clave']), 0, 10);
        $evs = $it['id'] > 0 ? ($eventos[(int)$it['id']] ?? []) : [];
        $vence = $it['vence'] ?? null;
        $clases = 'seg-item seg-item--' . $estado;
        if ($activo && ($it['severidad'] ?? '') === 'critico') $clases .= ' seg-item--critico';
        if (!empty($it['vencido'])) $clases .= ' seg-item--vencido';
        if ($sel) $clases .= ' seg-item--foco';
        $hBase = function (string $accion) use ($pid, $it, $volverActual): string {
            return '<input type="hidden" name="proyecto" value="' . (int)$pid . '">'
                . '<input type="hidden" name="clave" value="' . s($it['clave']) . '">'
                . '<input type="hidden" name="accion" value="' . s($accion) . '">'
                . '<input type="hidden" name="volver" value="' . s($volverActual) . '">';
        };
    ?>
    <article class="<?php echo s($clases); ?>" id="<?php echo s($idDom); ?>" data-seg-clave="<?php echo s($it['clave']); ?>">
        <div class="seg-item-cab">
            <span class="seg-item-ico" title="<?php echo s($it['tipo_label']); ?>" aria-hidden="true">
                <i class="fa-solid <?php echo s($it['tipo_icono']); ?>"></i>
            </span>
            <div class="seg-item-txt">
                <div class="seg-item-titulo">
                    <strong><?php echo s($it['titulo']); ?></strong>
                    <span class="seg-chip seg-chip--tipo"><?php echo s($it['tipo_label']); ?></span>
                    <span class="seg-chip seg-chip--estado seg-chip--<?php echo s($estado); ?>">
                        <i class="fa-solid <?php echo s($it['estado_icono']); ?>" aria-hidden="true"></i> <?php echo s($it['estado_label']); ?>
                    </span>
                    <?php if ($activo && ($it['severidad'] ?? '') === 'critico'): ?>
                        <span class="seg-chip seg-chip--critico"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Crítico</span>
                    <?php endif; ?>
                    <?php if (!empty($it['vencido'])): ?>
                        <span class="seg-chip seg-chip--vencido"><i class="fa-solid fa-clock" aria-hidden="true"></i> Vencido hace <?php echo (int)$it['dias_vencido']; ?> día(s)</span>
                    <?php elseif ($activo && $vence === $hoy): ?>
                        <span class="seg-chip seg-chip--hoy">Vence hoy</span>
                    <?php elseif ($activo && $vence): ?>
                        <span class="seg-chip">Vence <?php echo s(date('d/m/Y', strtotime($vence))); ?></span>
                    <?php endif; ?>
                </div>
                <p class="seg-item-detalle"><?php echo s($it['detalle']); ?></p>
                <div class="seg-item-meta">
                    <?php if ($it['responsable_nombre'] !== ''): ?>
                        <span><i class="fa-solid fa-user" aria-hidden="true"></i> <?php echo s($it['responsable_nombre']); ?></span>
                    <?php elseif ($gestionable): ?>
                        <span class="seg-sin-resp"><i class="fa-regular fa-user" aria-hidden="true"></i> Sin responsable</span>
                    <?php endif; ?>
                    <?php if ($estado === 'pospuesto' && !empty($it['pospuesto_hasta'])): ?>
                        <span><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Pospuesto hasta <?php echo s(date('d/m/Y', strtotime($it['pospuesto_hasta']))); ?></span>
                    <?php endif; ?>
                    <?php if ($estado === 'resuelto' && !empty($it['resuelto_en'])): ?>
                        <span><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Resuelto el <?php echo s(date('d/m/Y H:i', strtotime($it['resuelto_en']))); ?><?php echo $it['motivo_cierre'] !== '' ? ' · ' . s($it['motivo_cierre']) : ''; ?></span>
                    <?php elseif ($estado === 'descartado' && $it['motivo_cierre'] !== ''): ?>
                        <span><i class="fa-solid fa-ban" aria-hidden="true"></i> <?php echo s($it['motivo_cierre']); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($it['detectado_en'])): ?>
                        <span><i class="fa-solid fa-radar" aria-hidden="true"></i> Detectado el <?php echo s(date('d/m/Y', strtotime($it['detectado_en']))); ?></span>
                    <?php endif; ?>
                </div>
                <?php if (trim((string)($it['nota'] ?? '')) !== ''): ?>
                    <p class="seg-nota"><i class="fa-solid fa-note-sticky" aria-hidden="true"></i> <?php echo nl2br(s($it['nota'])); ?></p>
                <?php endif; ?>
            </div>
            <div class="seg-item-acciones">
                <?php if ($puedeEditar && $gestionable && (int)($it['responsable_id'] ?? 0) !== $uid): ?>
                    <form method="POST" action="/seguimiento/accion" class="seg-form-inline">
                        <?php echo $hBase('tomar'); ?>
                        <button type="submit" class="btn btn-sm btn-primary" title="Asignármelo y ponerlo en atención">
                            <i class="fa-solid fa-hand" aria-hidden="true"></i> Tomar
                        </button>
                    </form>
                <?php endif; ?>
                <?php if (!empty($it['url'])): ?>
                    <a href="<?php echo s($it['url']); ?>" class="btn btn-sm btn-ghost" title="Abrir el módulo de origen">
                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Abrir módulo
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (($puedeEditar && ($gestionable || $estado === 'descartado')) || $evs): ?>
        <div class="seg-item-extra">
            <?php if ($puedeEditar && ($gestionable || $estado === 'descartado')): ?>
            <details class="seg-gestion"<?php echo $sel ? ' open' : ''; ?>>
                <summary><i class="fa-solid fa-sliders" aria-hidden="true"></i> Gestionar</summary>
                <div class="seg-gestion-cuerpo">
                    <?php if ($gestionable): ?>
                        <form method="POST" action="/seguimiento/accion" class="seg-form">
                            <?php echo $hBase('asignar'); ?>
                            <label class="seg-campo">Responsable
                                <select name="responsable_id">
                                    <option value="0">Sin responsable</option>
                                    <?php foreach ($personas as $per): $perId = (int)$per['id']; ?>
                                        <option value="<?php echo $perId; ?>"<?php echo (int)($it['responsable_id'] ?? 0) === $perId ? ' selected' : ''; ?>><?php echo s($per['nombre']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <button type="submit" class="btn btn-sm btn-secondary">Asignar</button>
                        </form>

                        <form method="POST" action="/seguimiento/accion" class="seg-form seg-form-posponer">
                            <?php echo $hBase('pospender'); ?>
                            <span class="seg-campo-etq">Posponer:</span>
                            <button type="submit" name="dias" value="1" class="btn btn-sm btn-ghost">1 día</button>
                            <button type="submit" name="dias" value="3" class="btn btn-sm btn-ghost">3 días</button>
                            <button type="submit" name="dias" value="7" class="btn btn-sm btn-ghost">7 días</button>
                            <label class="seg-campo seg-campo-fecha">Hasta
                                <input type="date" name="hasta" min="<?php echo s($hoy); ?>" value="<?php echo s((string)($it['pospuesto_hasta'] ?? '')); ?>">
                            </label>
                            <button type="submit" class="btn btn-sm btn-ghost">Posponer hasta</button>
                        </form>

                        <form method="POST" action="/seguimiento/accion" class="seg-form seg-form-nota">
                            <?php echo $hBase('nota'); ?>
                            <label class="seg-campo seg-campo-crece">Nota interna
                                <textarea name="nota" rows="2" maxlength="2000" placeholder="Qué se hizo, a quién se pidió…"><?php echo s((string)($it['nota'] ?? '')); ?></textarea>
                            </label>
                            <button type="submit" class="btn btn-sm btn-secondary">Guardar nota</button>
                        </form>

                        <form method="POST" action="/seguimiento/accion" class="seg-form seg-form-descartar"
                              data-confirm="¿Descartar este pendiente?|Dejará de contar en la campana y en los totales; podrás reactivarlo desde Descartados.|Descartar">
                            <?php echo $hBase('descartar'); ?>
                            <label class="seg-campo">Motivo
                                <select name="motivo">
                                    <?php foreach (\Classes\Seguimiento::MOTIVOS_DESCARTE as $mk => $ml): ?>
                                        <option value="<?php echo s($mk); ?>"><?php echo s($ml); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="seg-campo seg-campo-crece">Detalle
                                <input type="text" name="motivo_texto" maxlength="180" placeholder="Opcional (obligatorio si es «Otro motivo»)">
                            </label>
                            <button type="submit" class="btn btn-sm btn-ghost">Descartar</button>
                        </form>
                    <?php else: ?>
                        <form method="POST" action="/seguimiento/accion" class="seg-form">
                            <?php echo $hBase('reactivar'); ?>
                            <span class="seg-campo-etq">Mientras siga existiendo en su módulo, volverá a contar entre los pendientes.</span>
                            <button type="submit" class="btn btn-sm btn-secondary"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reactivar</button>
                        </form>
                        <form method="POST" action="/seguimiento/accion" class="seg-form seg-form-nota">
                            <?php echo $hBase('nota'); ?>
                            <label class="seg-campo seg-campo-crece">Nota interna
                                <textarea name="nota" rows="2" maxlength="2000" placeholder="Por qué se descartó o qué se encontró…"><?php echo s((string)($it['nota'] ?? '')); ?></textarea>
                            </label>
                            <button type="submit" class="btn btn-sm btn-secondary">Guardar nota</button>
                        </form>
                    <?php endif; ?>
                </div>
            </details>
            <?php endif; ?>

            <?php if ($evs): ?>
            <details class="seg-historial">
                <summary><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Historial (<?php echo count($evs); ?>)</summary>
                <ul class="seg-eventos">
                    <?php foreach ($evs as $ev): ?>
                        <li>
                            <span class="seg-ev-accion"><?php echo s($ev['accion_label']); ?></span>
                            <span class="seg-ev-detalle"><?php echo s($ev['detalle']); ?></span>
                            <small><?php echo s(($ev['usuario_nombre'] ?: 'Sistema') . ' · ' . date('d/m/Y H:i', strtotime((string)$ev['creado']))); ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<script src="/vendor/seguimiento.js?v=<?php echo filemtime(__DIR__ . '/../../public/vendor/seguimiento.js'); ?>"></script>
