<?php
/** @var \Model\Proyecto $proyecto @var \Model\Actividad $actividad @var ?\Model\Subactividad $subactividad
 *  @var array $tipos @var array $datosForm @var \Model\Restriccion $restriccion @var array $alertas
 *  @var array $archivosActuales @var array $recordatoriosActuales @var string $volver @var string $volverUrl */
$editando = !empty($editando);
$puedeQuitarAdj = puede_borrar_contenido($proyecto);
$tipoSel = (int)($restriccion->tipo_id ?? 0);
$claveSel = $datosForm['claves'][$tipoSel] ?? 'otro';
$claves = $datosForm['claves'] ?? [];
$old = function (string $campo, $def = '') use ($restriccion) {
    $v = $restriccion->$campo ?? null;
    if ($v === null || $v === '') return $_POST[$campo] ?? $def;
    return $v;
};
$manuales = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['recordatorio_fecha'])) {
    $fs = is_array($_POST['recordatorio_fecha']) ? $_POST['recordatorio_fecha'] : [];
    $ms = is_array($_POST['recordatorio_mensaje'] ?? null) ? $_POST['recordatorio_mensaje'] : [];
    foreach ($fs as $i => $f) if (trim((string)$f) !== '') $manuales[] = ['fecha' => (string)$f, 'mensaje' => (string)($ms[$i] ?? '')];
} else {
    foreach (($recordatoriosActuales ?? []) as $rr) if (($rr->origen ?? 'manual') === 'manual' && ($rr->enviado ?? 0) == 0) $manuales[] = ['fecha' => $rr->fecha, 'mensaje' => $rr->mensaje];
}
if (!$manuales) $manuales = [['fecha' => '', 'mensaje' => '']];
$errorCampos = $alertas['error'] ?? [];
if (!is_array($errorCampos)) $errorCampos = $errorCampos ? [$errorCampos] : [];
?>
<div class="page-header restr-form-cab">
    <div>
        <h2><i class="fa-solid fa-triangle-exclamation"></i> <?php echo $editando ? 'Editar' : 'Nueva'; ?> restricción — <?php echo s($actividad->codigo); ?></h2>
        <p class="text-muted"><?php echo s($actividad->nombre); ?><?php if (!empty($subactividad)): ?> · <strong>Subactividad:</strong> <?php echo s($subactividad->codigo ?: $subactividad->nombre); ?><?php endif; ?></p>
    </div>
    <a href="<?php echo s($volverUrl ?? ('/programa?proyecto=' . (int)$proyecto->id)); ?>" class="btn btn-ghost">← Volver</a>
</div>

<?php if ($errorCampos): ?>
    <div class="alerta alerta-error" role="alert">
        <strong>Revisa la restricción:</strong>
        <ul><?php foreach ($errorCampos as $er): ?><li><?php echo s($er); ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="card restr-form-card">
    <form method="POST" enctype="multipart/form-data" class="formulario restr-form" id="restr-form" novalidate>
        <input type="hidden" name="volver" value="<?php echo s($volver ?? ''); ?>">
        <input type="hidden" name="volver_fecha" value="<?php echo s($volverFecha ?? ''); ?>">
        <?php if (!empty($_GET['volver_modal']) || !empty($_POST['volver_modal'])): ?><input type="hidden" name="volver_modal" value="1"><?php endif; ?>
        <input type="hidden" name="subactividad_id" value="<?php echo (int)($subactividad->id ?? 0); ?>">

        <section class="restr-bloque">
            <h3><i class="fa-solid fa-tag"></i> Datos generales</h3>
            <div class="form-grid">
                <div class="campo">
                    <label for="tipo_id">Tipo de restricción *</label>
                    <select id="tipo_id" name="tipo_id" required>
                        <option value="">-- Selecciona --</option>
                        <?php foreach ($tipos as $tipo):
                            $k = $claves[(int)$tipo->id] ?? 'otro'; ?>
                            <option value="<?php echo (int)$tipo->id; ?>" data-clave="<?php echo s($k); ?>"<?php echo $tipoSel === (int)$tipo->id ? ' selected' : ''; ?>><?php echo s($tipo->nombre); ?><?php echo $k !== 'otro' ? ' · ' . s(\Classes\Restricciones::etiquetaClave($k)) : ''; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted" id="restr-tipo-ayuda">Al elegir el tipo se muestran los campos que necesita.</small>
                </div>
                <div class="campo">
                    <label for="codigo">Código (ej. RFI-04, C-12)</label>
                    <input type="text" id="codigo" name="codigo" maxlength="50" value="<?php echo s($old('codigo')); ?>">
                </div>
                <div class="campo">
                    <label for="fecha"><?php echo s(t('Fecha de la restricción')); ?></label>
                    <input type="date" id="fecha" name="fecha" value="<?php echo s($old('fecha')); ?>">
                </div>
                <div class="campo">
                    <label for="fecha_limite"><?php echo s(t('Fecha límite (cuándo debe quedar liberada)')); ?></label>
                    <input type="date" id="fecha_limite" name="fecha_limite" value="<?php echo s($old('fecha_limite')); ?>">
                </div>
                <div class="campo">
                    <label for="responsable_id">Responsable del equipo</label>
                    <select id="responsable_id" name="responsable_id">
                        <option value="">— Sin asignar —</option>
                        <?php foreach (($datosForm['responsables'] ?? []) as $u): ?>
                            <option value="<?php echo (int)$u['id']; ?>"<?php echo (int)$old('responsable_id') === (int)$u['id'] ? ' selected' : ''; ?>><?php echo s($u['nombre']); ?><?php echo !empty($u['rol']) ? ' · ' . s($u['rol']) : ''; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label for="responsable_texto">Responsable externo / cliente (texto libre)</label>
                    <input type="text" id="responsable_texto" name="responsable_texto" maxlength="150" value="<?php echo s($old('responsable_texto')); ?>" placeholder="Ej. Cliente · Ing. Pérez">
                </div>
                <div class="campo campo-full">
                    <label for="descripcion">Descripción *</label>
                    <textarea id="descripcion" name="descripcion" rows="3" required maxlength="5000"><?php echo s($old('descripcion')); ?></textarea>
                </div>
            </div>
        </section>

        <!-- CLIMA -->
        <section class="restr-bloque restr-tipo-bloque" data-bloque="clima"<?php echo $claveSel === 'clima' ? '' : ' hidden'; ?>>
            <h3><i class="fa-solid fa-cloud-sun-rain"></i> Clima</h3>
            <p class="text-muted text-sm">Al elegir Clima se pide la ubicación (automática si el navegador lo permite). Registraremos el clima de las <strong>24 horas previas</strong> y actualizaremos el registro cada día mientras la restricción siga activa.</p>
            <div class="form-grid">
                <div class="campo campo-full">
                    <label for="clima_ubicacion_estado">Ubicación</label>
                    <div class="restr-clima-ubic">
                        <span id="clima_ubicacion_estado" class="text-muted">Se intentará detectar automáticamente…</span>
                        <button type="button" class="btn btn-xs btn-ghost" id="clima-detectar"><i class="fa-solid fa-location-crosshairs"></i> Detectar ubicación</button>
                    </div>
                    <input type="hidden" name="clima_lat" id="clima_lat" value="<?php echo s($old('clima_lat')); ?>">
                    <input type="hidden" name="clima_lon" id="clima_lon" value="<?php echo s($old('clima_lon')); ?>">
                    <input type="hidden" name="clima_lugar" id="clima_lugar" value="<?php echo s($old('clima_lugar')); ?>">
                </div>
                <div class="campo campo-full">
                    <label for="ubicacion_manual">O escribe la ubicación manualmente (lugar o coordenadas «lat,lon»)</label>
                    <div class="restr-clima-manual">
                        <input type="text" id="ubicacion_manual" name="ubicacion_manual" maxlength="200" value="<?php echo s($_POST['ubicacion_manual'] ?? ''); ?>" placeholder="Ej. Silao, Guanajuato o 20.9436,-101.4270">
                        <button type="button" class="btn btn-secondary btn-sm" id="clima-buscar">Consultar clima</button>
                    </div>
                </div>
                <div class="campo campo-full">
                    <div id="clima-preview" class="restr-clima-preview"><?php if ($old('clima_resumen') !== ''): ?><strong>Registro actual:</strong> <?php echo s($old('clima_resumen')); ?><?php endif; ?></div>
                </div>
            </div>
        </section>

        <!-- CONTRATO -->
        <section class="restr-bloque restr-tipo-bloque" data-bloque="contrato"<?php echo $claveSel === 'contrato' ? '' : ' hidden'; ?>>
            <h3><i class="fa-solid fa-file-signature"></i> Contrato</h3>
            <div class="form-grid">
                <div class="campo">
                    <label for="contrato_id">Contrato registrado (opcional)</label>
                    <select id="contrato_id" name="contrato_id">
                        <option value="">— Escribir número manualmente —</option>
                        <?php foreach (($datosForm['contratos'] ?? []) as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>" data-numero="<?php echo s($c['numero']); ?>"><?php echo s(trim(($c['numero'] ?: 'Sin número') . ' · ' . ($c['contraparte'] ?? '') . ' · ' . ($c['objeto'] ?? ''))); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label for="contrato_numero">Número de contrato *</label>
                    <input type="text" id="contrato_numero" name="contrato_numero" maxlength="80" value="<?php echo s($old('contrato_numero')); ?>">
                </div>
                <div class="campo campo-full">
                    <label for="contrato_motivo">Motivo de la restricción *</label>
                    <textarea id="contrato_motivo" name="contrato_motivo" rows="2" maxlength="500"><?php echo s($old('contrato_motivo')); ?></textarea>
                </div>
            </div>
        </section>

        <!-- INGENIERÍA -->
        <section class="restr-bloque restr-tipo-bloque" data-bloque="ingenieria"<?php echo $claveSel === 'ingenieria' ? '' : ' hidden'; ?>>
            <h3><i class="fa-solid fa-drafting-compass"></i> Ingeniería</h3>
            <div class="form-grid">
                <div class="campo">
                    <label for="fecha_aviso">Fecha de aviso / notificación *</label>
                    <input type="date" id="fecha_aviso" name="fecha_aviso" value="<?php echo s($old('fecha_aviso')); ?>">
                    <small class="text-muted">Ese día se mostrará en la campana y se enviará a Telegram.</small>
                </div>
            </div>
            <p class="text-muted text-sm">Agrega los documentos de referencia (planos, especificaciones, PDF, Office o imágenes) en la sección <strong>Documentos adjuntos</strong>.</p>
        </section>

        <!-- RFI -->
        <section class="restr-bloque restr-tipo-bloque" data-bloque="rfi"<?php echo $claveSel === 'rfi' ? '' : ' hidden'; ?>>
            <h3><i class="fa-solid fa-circle-question"></i> RFI</h3>
            <div class="form-grid">
                <div class="campo">
                    <label for="rfi_id">Vincular a un RFI registrado (opcional)</label>
                    <select id="rfi_id" name="rfi_id">
                        <option value="">— Ninguno / capturar fechas manualmente —</option>
                        <?php foreach (($datosForm['rfis'] ?? []) as $rf): ?>
                            <option value="<?php echo (int)$rf['id']; ?>" data-numero="<?php echo s($rf['numero']); ?>" data-fecha="<?php echo s($rf['fecha']); ?>" data-limite="<?php echo s($rf['fecha_limite'] ?? ''); ?>"><?php echo s(trim($rf['numero'] . ' · ' . $rf['asunto'] . ' · ' . $rf['estado'])); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Si el RFI ya existe, se llenan sus fechas y puedes enlazar su documento.</small>
                </div>
                <div class="campo">
                    <label for="fecha_emision">Fecha de emisión del RFI *</label>
                    <input type="date" id="fecha_emision" name="fecha_emision" value="<?php echo s($old('fecha_emision')); ?>">
                </div>
                <div class="campo">
                    <label for="fecha_respuesta_esperada">Fecha esperada de respuesta *</label>
                    <input type="date" id="fecha_respuesta_esperada" name="fecha_respuesta_esperada" value="<?php echo s($old('fecha_respuesta_esperada')); ?>">
                    <small class="text-muted">Se programará un recordatorio automático para ese día.</small>
                </div>
            </div>
            <p class="text-muted text-sm">Adjunta el documento del RFI (PDF, Word, Excel o imagen) en <strong>Documentos adjuntos</strong>; es obligatorio si no vinculas un RFI registrado.</p>
        </section>

        <!-- MATERIAL -->
        <section class="restr-bloque restr-tipo-bloque" data-bloque="material"<?php echo $claveSel === 'material' ? '' : ' hidden'; ?>>
            <h3><i class="fa-solid fa-cubes"></i> Material</h3>
            <?php if (empty($datosForm['materiales'])): ?>
                <p class="text-muted">Todavía no hay materiales en el catálogo. <a href="/materiales?proyecto=<?php echo (int)$proyecto->id; ?>">Agrégalos en Catálogo de materiales</a>.</p>
            <?php else: ?>
            <div class="campo">
                <label for="material_id">Material que causa la restricción *</label>
                <select id="material_id" name="material_id">
                    <option value="">— Selecciona el material —</option>
                    <?php foreach ($datosForm['materiales'] as $m):
                        $estado = [];
                        $estado[] = $m['compra'] === 'comprado' ? 'Comprado' : 'Compra pendiente';
                        $estado[] = !empty($m['fecha_entrega_real']) ? 'Entregado ' . formatear_fecha($m['fecha_entrega_real'], 'd/m/Y') : (!empty($m['fecha_entrega_prog']) ? 'Entrega prog. ' . formatear_fecha($m['fecha_entrega_prog'], 'd/m/Y') : 'Sin fecha de entrega');
                        ?>
                        <option value="<?php echo (int)$m['id']; ?>"<?php echo (int)$old('material_id') === (int)$m['id'] ? ' selected' : ''; ?>><?php echo s(trim($m['nombre'] . ($m['referencia'] ? ' [' . $m['referencia'] . ']' : '') . ' · ' . ($m['especialidad'] ?: 'Sin especialidad') . ' · ' . implode(' · ', $estado))); ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted">Se muestra el estado actual de compra y entrega de cada material. En Dependencias de materiales aparecerá un icono de restricción.</small>
            </div>
            <?php endif; ?>
        </section>

        <!-- EQUIPO -->
        <section class="restr-bloque restr-tipo-bloque" data-bloque="equipo"<?php echo $claveSel === 'equipo' ? '' : ' hidden'; ?>>
            <h3><i class="fa-solid fa-truck"></i> Equipo</h3>
            <?php if (empty($datosForm['equipos'])): ?>
                <p class="text-muted">Aún no hay equipo registrado en este proyecto.</p>
            <?php endif; ?>
            <div class="campo">
                <label for="equipo_id">Equipo que causa la restricción *</label>
                <div class="restr-equipo-fila">
                    <select id="equipo_id" name="equipo_id">
                        <option value="">— Selecciona el equipo —</option>
                        <?php foreach (($datosForm['equipos'] ?? []) as $eq): ?>
                            <option value="<?php echo (int)$eq['id']; ?>"<?php echo (int)$old('equipo_id') === (int)$eq['id'] ? ' selected' : ''; ?>><?php echo s(trim($eq['nombre'] . (!empty($eq['tipo']) ? ' · ' . $eq['tipo'] : '') . (!empty($eq['estado']) ? ' · ' . (\Classes\Equipo::ESTADOS[$eq['estado']] ?? $eq['estado']) : ''))); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-secondary btn-sm" id="btn-equipo-nuevo"><i class="fa-solid fa-plus"></i> Registrar equipo</button>
                </div>
                <small class="text-muted">Si el equipo no está registrado, créalo aquí mismo sin salir de la restricción.</small>
            </div>
        </section>

        <!-- MANO DE OBRA -->
        <section class="restr-bloque restr-tipo-bloque" data-bloque="mano_obra"<?php echo $claveSel === 'mano_obra' ? '' : ' hidden'; ?>>
            <h3><i class="fa-solid fa-people-carry-box"></i> Mano de obra</h3>
            <div class="form-grid">
                <div class="campo">
                    <label for="fecha_resolucion">Fecha esperada de respuesta o resolución *</label>
                    <input type="date" id="fecha_resolucion" name="fecha_resolucion" value="<?php echo s($old('fecha_resolucion')); ?>">
                    <small class="text-muted">Se programará un recordatorio automático ese día.</small>
                </div>
            </div>
        </section>

        <!-- SUBMITTAL -->
        <section class="restr-bloque restr-tipo-bloque" data-bloque="submittal"<?php echo $claveSel === 'submittal' ? '' : ' hidden'; ?>>
            <h3><i class="fa-solid fa-boxes-packing"></i> Submittal</h3>
            <div class="campo">
                <label for="submittal_id">Submittal relacionado (opcional)</label>
                <select id="submittal_id" name="submittal_id">
                    <option value="">— Ninguno —</option>
                    <?php foreach (($datosForm['submittals'] ?? []) as $sm): ?>
                        <option value="<?php echo (int)$sm['id']; ?>"<?php echo (int)$old('submittal_id') === (int)$sm['id'] ? ' selected' : ''; ?>><?php echo s(trim(($sm['numero_submittal'] ?: 'Sin número') . ' · ' . ($sm['departamento'] ?? '') . ' · ' . (\Model\Submittal::ESTATUS[$sm['estatus']] ?? $sm['estatus']))); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </section>

        <!-- DEPENDE DE: contrato / acceso -->
        <section class="restr-bloque restr-tipo-bloque" data-mostrar="contrato,acceso"<?php echo in_array($claveSel, ['contrato', 'acceso'], true) ? '' : ' hidden'; ?>>
            <h3><i class="fa-solid fa-user-gear"></i> Dependencia</h3>
            <div class="form-grid">
                <div class="campo">
                    <label for="depende_de">¿De quién depende la restricción? *</label>
                    <select id="depende_de" name="depende_de">
                        <option value="">— Selecciona —</option>
                        <option value="usuario"<?php echo $old('depende_de') === 'usuario' ? ' selected' : ''; ?>>Del usuario</option>
                        <option value="cliente"<?php echo $old('depende_de') === 'cliente' ? ' selected' : ''; ?>>Del cliente</option>
                    </select>
                </div>
            </div>
        </section>

        <!-- RECORDATORIOS -->
        <section class="restr-bloque">
            <h3><i class="fa-solid fa-bell"></i> Recordatorios y avisos</h3>
            <div class="form-grid">
                <div class="campo">
                    <label for="fecha_recordatorio">Fecha de recordatorio<?php echo in_array($claveSel, ['contrato', 'acceso'], true) ? ' *' : ''; ?> <span class="text-muted" id="restr-rec-requerido"><?php echo in_array($claveSel, ['contrato', 'acceso'], true) ? '(obligatoria para este tipo)' : '(opcional)'; ?></span></label>
                    <input type="date" id="fecha_recordatorio" name="fecha_recordatorio" value="<?php echo s($old('fecha_recordatorio')); ?>">
                    <small class="text-muted">Se muestra en la campana y se envía a Telegram. Para Ingeniería, RFI y Mano de obra se usa además su fecha de aviso/respuesta.</small>
                </div>
                <div class="campo campo-full">
                    <label>Recordatorios adicionales</label>
                    <div id="restr-rec-lista" class="restr-rec-lista">
                        <?php foreach ($manuales as $m): ?>
                            <div class="restr-rec-fila">
                                <input type="date" name="recordatorio_fecha[]" value="<?php echo s($m['fecha']); ?>" aria-label="Fecha del recordatorio">
                                <input type="text" name="recordatorio_mensaje[]" maxlength="255" value="<?php echo s($m['mensaje']); ?>" placeholder="Mensaje (opcional)" aria-label="Mensaje del recordatorio">
                                <button type="button" class="btn btn-xs btn-ghost restr-rec-quitar" title="Quitar recordatorio" aria-label="Quitar recordatorio"><i class="fa-solid fa-xmark"></i></button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn btn-xs btn-secondary" id="restr-rec-agregar"><i class="fa-solid fa-plus"></i> Agregar otro recordatorio</button>
                </div>
            </div>
        </section>

        <!-- DOCUMENTOS -->
        <section class="restr-bloque">
            <h3><i class="fa-solid fa-paperclip"></i> Documentos adjuntos</h3>
            <p class="text-muted text-sm">PDF, imágenes o documentos de Office (Word, Excel, PowerPoint, ODT/ODS). Los anexos de esta restricción se borran si se elimina la restricción.</p>
            <?php if (!empty($archivosActuales)): ?>
                <ul class="restr-archivos-actuales">
                    <?php foreach ($archivosActuales as $a): ?>
                        <li>
                            <i class="fa-solid <?php echo $a->origen === 'archivo' ? 'fa-folder-open' : 'fa-file'; ?>"></i>
                            <a href="/restricciones/archivo?id=<?php echo (int)$a->id; ?>" target="_blank" rel="noopener"><?php echo s($a->nombre_original ?: $a->nombre); ?></a>
                            <small><?php echo $a->origen === 'archivo' ? 'Enlazado desde Archivo' : $a->tamanoLegible(); ?></small>
                            <?php if ($puedeQuitarAdj): ?>
                                <label class="campo-check"><input type="checkbox" name="quitar_archivo[]" value="<?php echo (int)$a->id; ?>"> Quitar</label>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="form-grid">
                <div class="campo campo-full">
                    <label for="archivos">Subir documentos nuevos</label>
                    <input type="file" id="archivos" name="archivos[]" multiple accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.rtf,.txt,.csv">
                </div>
                <?php if (!empty($datosForm['archivos'])): ?>
                <div class="campo campo-full">
                    <label for="archivos_existentes">O enlazar archivos que ya están en el Archivo del proyecto</label>
                    <select id="archivos_existentes" name="archivos_existentes[]" multiple size="4">
                        <?php foreach ($datosForm['archivos'] as $af): ?>
                            <option value="<?php echo (int)$af->id; ?>"><?php echo s($af->nombre . ($af->numero_revision ? ' · Rev. ' . $af->numero_revision : '') . ' · ' . formatear_fecha($af->fecha, 'd/m/Y')); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Se enlaza el archivo original; si se elimina la restricción, el archivo del Archivo no se borra.</small>
                </div>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($editando): ?>
        <section class="restr-bloque">
            <h3><i class="fa-solid fa-flag-checkered"></i> Estado y cierre</h3>
            <div class="form-grid">
                <div class="campo">
                    <label for="estado">Estado</label>
                    <select id="estado" name="estado">
                        <option value="activa"<?php echo ($old('estado', 'activa')) === 'activa' ? ' selected' : ''; ?>>Activa</option>
                        <option value="resuelta"<?php echo $old('estado') === 'resuelta' ? ' selected' : ''; ?>>Resuelta</option>
                    </select>
                </div>
                <div class="campo campo-full">
                    <label for="nota_resolucion">Nota de resolución</label>
                    <textarea id="nota_resolucion" name="nota_resolucion" rows="2" maxlength="2000" placeholder="Cómo o por qué se resolvió la restricción"><?php echo s($old('nota_resolucion')); ?></textarea>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <div class="restr-form-acciones">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> <?php echo $editando ? 'Guardar cambios' : 'Crear restricción'; ?></button>
            <a href="<?php echo s($volverUrl ?? ('/programa?proyecto=' . (int)$proyecto->id)); ?>" class="btn btn-ghost">Cancelar</a>
        </div>
    </form>
</div>

<!-- Ventana contextual: registrar equipo -->
<div class="modal-overlay" id="restr-equipo-modal" aria-hidden="true">
    <div class="modal-card restr-equipo-modal" role="dialog" aria-modal="true" aria-labelledby="restr-eq-t">
        <div class="restr-eq-cab">
            <div>
                <h3 id="restr-eq-t"><i class="fa-solid fa-truck"></i> Registrar equipo</h3>
                <p class="text-muted text-sm">Se guarda en la herramienta Equipo y queda disponible para esta y otras restricciones.</p>
            </div>
            <button type="button" class="btn btn-ghost btn-sm" id="restr-eq-cerrar" aria-label="Cerrar"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form id="restr-eq-form" class="form-grid">
            <input type="hidden" name="proyecto" value="<?php echo (int)$proyecto->id; ?>">
            <div class="campo campo-full"><label for="eq-nombre">Nombre del equipo *</label><input type="text" id="eq-nombre" name="nombre" maxlength="150" required placeholder="Ej. Retroexcavadora CAT 320"></div>
            <div class="campo"><label for="eq-tipo">Tipo</label><input type="text" id="eq-tipo" name="tipo" maxlength="80" placeholder="Excavadora, grúa, revolvedora…"></div>
            <div class="campo"><label for="eq-marca">Marca</label><input type="text" id="eq-marca" name="marca" maxlength="80"></div>
            <div class="campo"><label for="eq-modelo">Modelo</label><input type="text" id="eq-modelo" name="modelo" maxlength="80"></div>
            <div class="campo"><label for="eq-serie">Serie / placas</label><input type="text" id="eq-serie" name="serie" maxlength="80"></div>
            <div class="campo"><label for="eq-propietario">Propietario</label><input type="text" id="eq-propietario" name="propietario" maxlength="150" placeholder="Propio o empresa rentadora"></div>
            <div class="campo"><label for="eq-tarifa">Tarifa por hora</label><input type="number" id="eq-tarifa" name="tarifa_hora" min="0" step="0.01" value="0"></div>
            <div class="campo"><label for="eq-estado">Estado</label><select id="eq-estado" name="estado"><?php foreach (\Classes\Equipo::ESTADOS as $k => $et): ?><option value="<?php echo s($k); ?>"><?php echo s($et); ?></option><?php endforeach; ?></select></div>
            <div class="campo campo-full"><label class="campo-check"><input type="checkbox" name="rentado" value="1"> Es rentado</label></div>
            <div class="campo campo-full" id="restr-eq-error" hidden></div>
            <div class="restr-eq-acciones campo-full">
                <button type="button" class="btn btn-ghost" id="restr-eq-cancelar">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Guardar equipo</button>
            </div>
        </form>
    </div>
</div>

<script>
window.RESTRICCION_FORM = <?php echo json_encode([
    'proyecto' => (int)$proyecto->id,
    'claves' => $claves,
    'tipoSel' => $tipoSel,
    'claveSel' => $claveSel,
    'fecha' => $old('fecha') ?: date('Y-m-d'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
</script>
<script>
(() => {
    const CFG = window.RESTRICCION_FORM || {};
    const form = document.getElementById('restr-form');
    const tipo = document.getElementById('tipo_id');
    if (!form || !tipo) return;
    const bloqueClima = document.querySelector('[data-bloque="clima"]');
    const recReq = document.getElementById('restr-rec-requerido');
    const fechaRec = document.getElementById('fecha_recordatorio');

    const claveActual = () => {
        const op = tipo.options[tipo.selectedIndex];
        return op && op.dataset.clave ? op.dataset.clave : 'otro';
    };
    const aplicarTipo = () => {
        const k = claveActual();
        document.querySelectorAll('.restr-tipo-bloque').forEach(b => {
            if (b.dataset.bloque) b.hidden = b.dataset.bloque !== k;
        });
        document.querySelectorAll('[data-mostrar]').forEach(el => {
            const lista = (el.dataset.mostrar || '').split(',');
            el.hidden = !lista.includes(k);
        });
        if (recReq) recReq.textContent = (k === 'contrato' || k === 'acceso') ? '(obligatoria para este tipo)' : '(opcional)';
        if (fechaRec) fechaRec.required = (k === 'contrato' || k === 'acceso');
        if (k === 'clima') detectarClima(false);
    };
    tipo.addEventListener('change', aplicarTipo);
    aplicarTipo();

    // Contrato: al elegir un contrato registrado, llenar el número
    const contratoSel = document.getElementById('contrato_id');
    const contratoNum = document.getElementById('contrato_numero');
    contratoSel?.addEventListener('change', () => {
        const op = contratoSel.options[contratoSel.selectedIndex];
        if (op && op.dataset.numero && contratoNum) contratoNum.value = op.dataset.numero;
    });
    // RFI: al elegir un RFI registrado, sugerir fechas y código
    const rfiSel = document.getElementById('rfi_id');
    if (rfiSel) rfiSel.addEventListener('change', () => {
        const op = rfiSel.options[rfiSel.selectedIndex];
        if (!op || !op.value) return;
        const fEm = document.getElementById('fecha_emision');
        const fRe = document.getElementById('fecha_respuesta_esperada');
        const cod = document.getElementById('codigo');
        if (op.dataset.fecha && fEm && !fEm.value) fEm.value = op.dataset.fecha;
        if (op.dataset.limite && fRe && !fRe.value) fRe.value = op.dataset.limite;
        if (op.dataset.numero && cod && !cod.value) cod.value = op.dataset.numero;
    });

    // Recordatorios manuales: agregar / quitar filas
    const recLista = document.getElementById('restr-rec-lista');
    document.getElementById('restr-rec-agregar')?.addEventListener('click', () => {
        if (!recLista) return;
        const fila = document.createElement('div');
        fila.className = 'restr-rec-fila';
        fila.innerHTML = '<input type="date" name="recordatorio_fecha[]" aria-label="Fecha del recordatorio">' +
            '<input type="text" name="recordatorio_mensaje[]" maxlength="255" placeholder="Mensaje (opcional)" aria-label="Mensaje del recordatorio">' +
            '<button type="button" class="btn btn-xs btn-ghost restr-rec-quitar" title="Quitar recordatorio" aria-label="Quitar recordatorio"><i class="fa-solid fa-xmark"></i></button>';
        recLista.appendChild(fila);
    });
    recLista?.addEventListener('click', (ev) => {
        const b = ev.target.closest('.restr-rec-quitar');
        if (!b) return;
        const fila = b.closest('.restr-rec-fila');
        if (recLista.querySelectorAll('.restr-rec-fila').length <= 1) {
            fila.querySelectorAll('input').forEach(i => i.value = '');
        } else fila.remove();
    });

    // ---------- Clima: geolocalización + vista previa ----------
    const latIn = document.getElementById('clima_lat');
    const lonIn = document.getElementById('clima_lon');
    const lugarIn = document.getElementById('clima_lugar');
    const manualIn = document.getElementById('ubicacion_manual');
    const estadoEl = document.getElementById('clima_ubicacion_estado');
    const previewEl = document.getElementById('clima-preview');
    let climaPedido = false;
    const fechaVal = () => document.getElementById('fecha')?.value || CFG.fecha || new Date().toISOString().slice(0, 10);
    const consultarClima = async (body) => {
        if (previewEl) { previewEl.textContent = 'Consultando clima de las últimas 24 h…'; previewEl.classList.remove('restr-error'); }
        try {
            const r = await fetch('/api/restricciones/clima', {
                method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams({proyecto: CFG.proyecto, fecha: fechaVal(), ...body})
            });
            const d = await r.json();
            if (!d.ok) throw new Error(d.error || 'No se pudo consultar el clima');
            if (latIn) latIn.value = d.lat;
            if (lonIn) lonIn.value = d.lon;
            if (lugarIn) lugarIn.value = d.lugar;
            if (estadoEl) estadoEl.textContent = '📍 ' + d.lugar;
            if (previewEl) { previewEl.textContent = '⛅ ' + d.resumen; previewEl.classList.remove('restr-error'); }
            return d;
        } catch (e) {
            if (previewEl) { previewEl.textContent = e.message; previewEl.classList.add('restr-error'); }
            return null;
        }
    };
    const detectarClima = (forzar) => {
        if (claveActual() !== 'clima') return;
        if (!forzar && latIn && lonIn && latIn.value && lonIn.value) return; // ya tiene coordenadas (guardadas o detectadas)
        if (!navigator.geolocation) {
            if (estadoEl) estadoEl.textContent = 'Este navegador no permite detectar la ubicación. Escríbela manualmente.';
            return;
        }
        if (estadoEl) estadoEl.textContent = 'Solicitando ubicación al navegador…';
        navigator.geolocation.getCurrentPosition(async (pos) => {
            const lat = pos.coords.latitude.toFixed(6), lon = pos.coords.longitude.toFixed(6);
            if (latIn) latIn.value = lat;
            if (lonIn) lonIn.value = lon;
            if (lugarIn) lugarIn.value = 'Ubicación detectada (' + Number(lat).toFixed(4) + ', ' + Number(lon).toFixed(4) + ')';
            await consultarClima({clima_lat: lat, clima_lon: lon, clima_lugar: lugarIn ? lugarIn.value : ''});
        }, () => {
            if (estadoEl) estadoEl.textContent = 'No se dio permiso de ubicación. Escribe el lugar o las coordenadas manualmente.';
            if (!manualIn || !manualIn.value) {
                if (previewEl) previewEl.textContent = 'Sin ubicación: captura un lugar o coordenadas para registrar el clima.';
            }
        }, {enableHighAccuracy: false, timeout: 9000, maximumAge: 600000});
    };
    manualIn?.addEventListener('input', () => {
        if (manualIn.value.trim() !== '') {
            if (latIn) latIn.value = '';
            if (lonIn) lonIn.value = '';
            if (lugarIn) lugarIn.value = '';
        }
    });
    document.getElementById('clima-detectar')?.addEventListener('click', () => {
        if (latIn) { latIn.value = ''; lonIn.value = ''; }
        if (lugarIn) lugarIn.value = '';
        climaPedido = false;
        detectarClima(true);
    });
    document.getElementById('clima-buscar')?.addEventListener('click', async () => {
        const txt = (manualIn?.value || '').trim();
        if (!txt) { if (previewEl) { previewEl.textContent = 'Escribe un lugar o coordenadas «lat,lon».'; previewEl.classList.add('restr-error'); } return; }
        const d = await consultarClima({ubicacion_manual: txt});
        if (d && manualIn && !latIn.value) { /* server resolverá al guardar */ }
    });
    // Si el usuario cambia la fecha, actualizar la vista previa (no bloquea el guardado)
    document.getElementById('fecha')?.addEventListener('change', () => {
        if (claveActual() === 'clima' && ((latIn && latIn.value) || (manualIn && manualIn.value))) {
            if (latIn?.value && lonIn?.value) consultarClima({clima_lat: latIn.value, clima_lon: lonIn.value, clima_lugar: lugarIn?.value || ''});
        }
    });

    // ---------- Equipo: ventana contextual ----------
    const eqModal = document.getElementById('restr-equipo-modal');
    const eqForm = document.getElementById('restr-eq-form');
    const eqSel = document.getElementById('equipo_id');
    const eqError = document.getElementById('restr-eq-error');
    const abrirEq = () => { if (eqModal) { eqModal.hidden = false; eqModal.classList.add('abierto'); eqModal.setAttribute('aria-hidden', 'false'); document.getElementById('eq-nombre')?.focus(); } };
    const cerrarEq = () => { if (eqModal) { eqModal.hidden = true; eqModal.classList.remove('abierto'); eqModal.setAttribute('aria-hidden', 'true'); } };
    document.getElementById('btn-equipo-nuevo')?.addEventListener('click', abrirEq);
    document.getElementById('restr-eq-cerrar')?.addEventListener('click', cerrarEq);
    document.getElementById('restr-eq-cancelar')?.addEventListener('click', cerrarEq);
    eqModal?.addEventListener('click', (ev) => { if (ev.target === eqModal) cerrarEq(); });
    eqForm?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (eqError) { eqError.hidden = true; eqError.textContent = ''; }
        const btn = eqForm.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;
        try {
            const r = await fetch('/equipo/api/guardar', {method: 'POST', body: new FormData(eqForm)});
            const d = await r.json();
            if (!d.success) throw new Error(d.error || 'No se pudo registrar el equipo');
            if (eqSel) {
                const op = document.createElement('option');
                op.value = d.id;
                op.textContent = d.nombre + (d.equipo?.tipo ? ' · ' + d.equipo.tipo : '');
                eqSel.appendChild(op);
                eqSel.value = d.id;
            }
            eqForm.reset();
            cerrarEq();
        } catch (e) {
            if (eqError) { eqError.hidden = false; eqError.className = 'campo campo-full alerta alerta-error'; eqError.textContent = e.message; }
        } finally { if (btn) btn.disabled = false; }
    });
})();
</script>
