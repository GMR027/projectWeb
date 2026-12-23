<?php
$fechasSugeridas = $fechasSugeridas ?? ['inicio' => null, 'fin' => null];
$partidaSel = $partidaIdSeleccionada ?? ($actividad->partida_id ?? null);
if (!is_scalar($partidaSel)) $partidaSel = $actividad->partida_id ?? null;
$hito = $actividad->esHito();
$progreso = (int)($actividad->progreso ?? 0);
$sugIni = $esEdicion && empty($actividad->fecha_inicio_real) ? ($fechasSugeridas['inicio'] ?? '') : '';
$sugFin = $esEdicion && empty($actividad->fecha_fin_real) ? ($fechasSugeridas['fin'] ?? '') : '';
$valIni = $actividad->fecha_inicio_real ?: $sugIni;
$valFin = $actividad->fecha_fin_real ?: $sugFin;
$restriccionTipo = $actividad->restriccion_tipo ?? 'ninguna';
$finAyuda = $tieneSubactividades
    ? t('Calculado de sus subactividades.')
    : ($esEdicion ? t('Fecha fin actual; se recalcula al guardar.') : t('Se calcula con el calendario al guardar.'));
$tiposLimite = [
    'ninguna' => 'Ninguno',
    'no_antes' => 'No iniciar antes de',
    'no_despues' => 'No terminar después de',
    'terminar_antes' => 'Terminar antes de',
];
?>
<?php if (!empty($volverSolicitado)): ?><input type="hidden" name="volver" value="<?php echo s($volverSolicitado); ?>"><?php endif; ?>
<section class="act-seccion" id="identificacion" data-act-seccion="identificacion">
    <div class="act-seccion-cab">
        <span class="act-seccion-icono" aria-hidden="true"><i class="fa-solid fa-clipboard-list"></i></span>
        <div class="act-seccion-txt">
            <h2><?php echo s(t('Identificación')); ?></h2>
            <p><?php echo s(t('Datos generales de la actividad')); ?></p>
        </div>
    </div>
    <div class="act-seccion-cuerpo">
        <div class="act-campos">
            <div class="campo act-col-5">
                <label for="partida_id"><?php echo s(t('Partida')); ?> *</label>
                <select id="partida_id" name="partida_id" required>
                    <option value=""><?php echo s(t('— Selecciona una partida —')); ?></option>
                    <?php foreach ($partidas as $p): ?>
                        <option value="<?php echo (int)$p->id; ?>"<?php echo ((string)$partidaSel === (string)$p->id) ? ' selected' : ''; ?>>
                            <?php echo s($p->codigo . ' — ' . $p->nombre); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small><?php echo s(t('Capítulo WBS al que pertenece la actividad.')); ?></small>
            </div>
            <div class="campo act-col-3">
                <label for="codigo"><?php echo s(t('Código')); ?> *</label>
                <input type="text" id="codigo" name="codigo" value="<?php echo s($actividad->codigo); ?>" placeholder="ACT-01.1" required>
                <small><?php echo s(t('Identificador único dentro del programa.')); ?></small>
            </div>
            <div class="campo act-col-4">
                <label for="nombre"><?php echo s(t('Nombre de la actividad')); ?> *</label>
                <input type="text" id="nombre" name="nombre" value="<?php echo s($actividad->nombre); ?>" required>
                <small><?php echo s(t('Título visible en Gantt y reportes.')); ?></small>
            </div>
            <div class="campo act-col-12">
                <label for="descripcion"><?php echo s(t('Descripción')); ?></label>
                <textarea id="descripcion" name="descripcion" rows="3" placeholder="<?php echo s(t('Alcance, especificaciones o tolerancias de la actividad.')); ?>"><?php echo s($actividad->descripcion); ?></textarea>
            </div>
        </div>
        <?php if (!empty($camposCp)): ?>
        <div class="act-subbloque">
            <h3 class="act-subtitulo"><i class="fa-solid fa-tags" aria-hidden="true"></i> <?php echo s(t('Datos del proyecto')); ?></h3>
            <div class="act-campos">
                <?php $cpCampos = $camposCp; $cpValores = $valoresCp; $cpPrefijo = 'cp'; $cpModo = 'campo'; $cpClaseCampo = 'campo act-col-3'; include __DIR__ . '/../../templates/campos-form.php'; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</section>

<section class="act-seccion" id="programacion" data-act-seccion="programacion">
    <div class="act-seccion-cab">
        <span class="act-seccion-icono" aria-hidden="true"><i class="fa-regular fa-calendar-days"></i></span>
        <div class="act-seccion-txt">
            <h2><?php echo s(t('Programación y avance')); ?></h2>
            <p><?php echo s(t('Fechas, calendario y avance físico')); ?></p>
        </div>
    </div>
    <div class="act-seccion-cuerpo">
        <div class="act-subbloque">
            <h3 class="act-subtitulo"><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?php echo s(t('Fechas')); ?></h3>
            <div class="act-campos">
                <div class="campo act-col-3">
                    <label for="fecha_inicio"><?php echo s(t('Fecha de inicio')); ?> *</label>
                    <input type="date" id="fecha_inicio" name="fecha_inicio" value="<?php echo s($actividad->fecha_inicio); ?>" required>
                    <?php if (!$esEdicion): ?><small><?php echo s(t('Sugerida: día hábil siguiente a la última actividad. Puedes cambiarla.')); ?></small><?php endif; ?>
                </div>
                <div class="campo act-col-3">
                    <label for="duracion_dias"><?php echo s(t('Duración')); ?> *</label>
                    <input type="number" id="duracion_dias" name="duracion_dias" value="<?php echo s($actividad->duracion_dias); ?>" min="1" required data-min="1" data-act-bloqueada="<?php echo $tieneSubactividades ? '1' : '0'; ?>"<?php echo $tieneSubactividades ? ' disabled' : ''; ?>>
                    <small><?php echo $tieneSubactividades ? s(t('Se calcula del máximo de sus subactividades.')) : s(t('Días hábiles; el fin se calcula al guardar.')); ?></small>
                </div>
                <div class="campo act-col-3">
                    <span class="act-campo-label"><?php echo s(t('Fin calculado')); ?></span>
                    <output class="act-fin" id="act-fin" aria-live="polite" data-inicial="<?php echo s($finTexto); ?>">
                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        <span data-act-fin-texto><?php echo s($finTexto); ?></span>
                    </output>
                    <small><?php echo s($finAyuda); ?></small>
                </div>
                <div class="campo act-col-3">
                    <span class="act-campo-label"><?php echo s(t('Es un hito')); ?></span>
                    <label class="act-switch" for="hito">
                        <input type="checkbox" id="hito" name="hito" value="1" aria-label="<?php echo s(t('Es un hito')); ?>"<?php echo $hito ? ' checked' : ''; ?>>
                        <span class="act-switch-pista" aria-hidden="true"></span>
                        <span class="act-switch-texto" id="act-hito-texto" data-si="<?php echo s(t('Sí')); ?>" data-no="<?php echo s(t('No')); ?>"><?php echo $hito ? s(t('Sí')) : s(t('No')); ?></span>
                    </label>
                    <small><?php echo s(t('Duración 0: empieza y termina el mismo día.')); ?></small>
                </div>
                <div class="campo act-col-6">
                    <label for="calendario_id"><?php echo s(t('Calendario')); ?></label>
                    <select id="calendario_id" name="calendario_id">
                        <option value=""><?php echo s(t('General del proyecto')); ?></option>
                        <?php foreach ($calendarios as $cal): ?>
                            <option value="<?php echo (int)$cal['id']; ?>"<?php echo (int)($actividad->calendario_id ?? 0) === (int)$cal['id'] ? ' selected' : ''; ?>><?php echo s($cal['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small><?php echo s(t('Si no eliges uno, se usa el calendario general del proyecto.')); ?></small>
                </div>
                <div class="campo act-col-6">
                    <label for="frente_id"><?php echo s(t('Frente de trabajo')); ?></label>
                    <select id="frente_id" name="frente_id">
                        <option value=""><?php echo s(t('— Sin frente —')); ?></option>
                        <?php foreach ($frentes as $fr): ?>
                            <option value="<?php echo (int)$fr['id']; ?>"<?php echo (int)($actividad->frente_id ?? 0) === (int)$fr['id'] ? ' selected' : ''; ?>><?php echo s($fr['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small><?php echo s(t('Frente de la línea de balance, si aplica.')); ?></small>
                </div>
                <div class="campo act-col-12">
                    <span class="act-campo-label" id="act-recorrido-etiqueta"><?php echo s(t('Recorrido automático')); ?></span>
                    <label class="act-switch" for="recorrido_automatico" aria-describedby="act-recorrido-ayuda">
                        <input type="checkbox" id="recorrido_automatico" name="recorrido_automatico" value="1" aria-labelledby="act-recorrido-etiqueta"<?php echo (int)($actividad->recorrido_automatico ?? 0) === 1 ? ' checked' : ''; ?>>
                        <span class="act-switch-pista" aria-hidden="true"></span>
                        <span class="act-switch-texto"><?php echo s(t('Recorrer si vence su inicio sin iniciar')); ?></span>
                    </label>
                    <small id="act-recorrido-ayuda"><?php echo s(t('Si la fecha de inicio ya pasó y no ha empezado, se mueve al primer día hábil desde hoy conservando su duración; en actividades con subactividades se recorren solo las que siguen sin iniciar. En dependencias Automático las sucesoras se mueven por dependencia. Lo que ya inició o tiene fecha fija no se mueve.')); ?></small>
                </div>
            </div>
        </div>

        <div class="act-subbloque">
            <h3 class="act-subtitulo"><i class="fa-solid fa-chart-line" aria-hidden="true"></i> <?php echo s(t('Avance')); ?></h3>
            <?php if ($tieneSubactividades): ?>
                <div class="act-aviso">
                    <i class="fa-solid fa-diagram-project" aria-hidden="true"></i>
                    <span>
                        <?php echo s(t('Esta actividad tiene subactividades: su avance y sus fechas se calculan de ellas.')); ?>
                        <?php if ($esModal): ?>
                            <a href="/programa/actividades/editar?id=<?php echo (int)$actividad->id; ?>#subactividades" target="_blank" rel="noopener"><?php echo s(t('Ver subactividades')); ?></a>
                        <?php else: ?>
                            <a href="#subactividades" data-act-nav-link data-act-seccion="subactividades"><?php echo s(t('Ver subactividades')); ?></a>
                        <?php endif; ?>
                    </span>
                </div>
            <?php endif; ?>
            <div class="act-campos">
                <div class="campo act-col-6">
                    <label for="progreso"><?php echo s(t('Progreso')); ?> (%) *</label>
                    <div class="act-progreso">
                        <input type="range" id="progreso-rango" min="0" max="100" step="1" value="<?php echo $progreso; ?>" aria-label="<?php echo s(t('Progreso')); ?>"<?php echo $tieneSubactividades ? ' disabled' : ''; ?>>
                        <input type="number" id="progreso" name="progreso" value="<?php echo $progreso; ?>" min="0" max="100" required<?php echo $tieneSubactividades ? ' readonly' : ''; ?>>
                        <span class="act-progreso-sufijo" aria-hidden="true">%</span>
                    </div>
                    <small><?php echo $tieneSubactividades ? s(t('Se calcula como promedio de las subactividades.')) : s(t('Sin subactividades, este es el avance de la actividad.')); ?></small>
                </div>
                <div class="campo act-col-3">
                    <label for="prioridad"><?php echo s(t('Prioridad')); ?></label>
                    <select id="prioridad" name="prioridad">
                        <?php foreach (\Model\Actividad::PRIORIDADES as $k => $v): ?>
                            <option value="<?php echo s($k); ?>"<?php echo ($actividad->prioridad ?? 'media') === $k ? ' selected' : ''; ?>><?php echo s(t($v)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo act-col-3">
                    <label for="duracion_restante"><?php echo s(t('Duración restante')); ?></label>
                    <input type="number" id="duracion_restante" name="duracion_restante" min="0" step="0.5" value="<?php echo s($actividad->duracion_restante ?? ''); ?>">
                    <small><?php echo s(t('Opcional, para seguimiento en días hábiles.')); ?></small>
                </div>
                <div class="campo act-col-6">
                    <label for="fecha_inicio_real"><?php echo s(t('Inicio real')); ?></label>
                    <input type="date" id="fecha_inicio_real" name="fecha_inicio_real" value="<?php echo s($valIni); ?>">
                    <?php if ($sugIni): ?><small><?php echo s(t('Sugerido por el parte diario.')); ?></small><?php endif; ?>
                </div>
                <div class="campo act-col-6">
                    <label for="fecha_fin_real"><?php echo s(t('Fin real')); ?></label>
                    <input type="date" id="fecha_fin_real" name="fecha_fin_real" value="<?php echo s($valFin); ?>">
                    <?php if ($sugFin): ?><small><?php echo s(t('Sugerido por el parte diario.')); ?></small><?php endif; ?>
                </div>
            </div>
        </div>

        <details class="act-avanzado" data-act-avanzado<?php echo $abrirAvanzado ? ' open' : ''; ?>>
            <summary>
                <span class="act-avanzado-titulo"><i class="fa-solid fa-sliders" aria-hidden="true"></i> <?php echo s(t('Opciones avanzadas')); ?></span>
                <span class="act-avanzado-ayuda"><?php echo s(t('Límite de fechas, orden e icono')); ?></span>
                <i class="fa-solid fa-chevron-right act-chevron" aria-hidden="true"></i>
            </summary>
            <div class="act-campos">
                <div class="campo act-col-4">
                    <label for="restriccion_tipo"><?php echo s(t('Límite de fechas')); ?></label>
                    <select id="restriccion_tipo" name="restriccion_tipo">
                        <?php foreach ($tiposLimite as $k => $v): ?>
                            <option value="<?php echo s($k); ?>"<?php echo $restriccionTipo === $k ? ' selected' : ''; ?>><?php echo s($v); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small><?php echo s(t('No es una restricción de obra; limita las fechas de esta actividad.')); ?></small>
                </div>
                <div class="campo act-col-4">
                    <label for="restriccion_fecha"><?php echo s(t('Fecha del límite')); ?></label>
                    <input type="date" id="restriccion_fecha" name="restriccion_fecha" value="<?php echo s($actividad->restriccion_fecha ?? ''); ?>">
                </div>
                <div class="campo act-col-4">
                    <label for="restriccion_motivo"><?php echo s(t('Motivo del límite')); ?></label>
                    <input type="text" id="restriccion_motivo" name="restriccion_motivo" maxlength="500" value="<?php echo s($actividad->restriccion_motivo ?? ''); ?>">
                </div>
                <div class="campo act-col-3">
                    <label for="orden"><?php echo s(t('Orden')); ?></label>
                    <input type="number" id="orden" name="orden" value="<?php echo s($actividad->orden ?? 0); ?>" min="0">
                    <small><?php echo s(t('Posición dentro de la partida.')); ?></small>
                </div>
                <div class="campo act-col-9">
                    <?php
                    $entidadIcono = $actividad;
                    $iconoEtiqueta = t('Icono de la actividad');
                    $iconoAyuda = t('Opcional: imagen circular sobre la barra en la Línea de tiempo.');
                    $iconoDlgDescripcion = t('La foto del material se usará como icono de la actividad.');
                    include __DIR__ . '/icono.php';
                    ?>
                </div>
            </div>
        </details>
    </div>
</section>
