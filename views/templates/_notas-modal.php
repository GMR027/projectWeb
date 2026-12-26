<?php // Modal de crear/editar nota (lo usan Vplan y View360 con public/vendor/notas.js). Variables: $maxLargo; $notaTareas (opcional) agrega estado, responsable, fecha límite y punto en el plano ?>
<div class="modal-overlay" id="vp-nota-modal" aria-hidden="true">
    <form class="modal-card ventana-modal vp-nota-card" id="vp-nota-form" role="dialog" aria-modal="true" aria-labelledby="vp-nota-titulo">
        <header class="ventana-cab">
            <span class="ventana-icono" aria-hidden="true"><i class="fa-solid fa-note-sticky"></i></span>
            <div class="ventana-cab-txt">
                <span class="ventana-eyebrow">Nota de la lámina</span>
                <h3 class="modal-titulo" id="vp-nota-titulo">Crear nota</h3>
                <p>Queda fijada en la lámina para el equipo de obra.</p>
            </div>
        </header>
        <div class="ventana-cuerpo">
            <p class="text-muted text-sm vp-nota-fecha">Fecha: <strong id="vp-nota-fecha"></strong> <span id="vp-nota-auto">(se pone automáticamente)</span></p>
            <div class="campo">
                <label for="vp-nota-descripcion">Descripción *</label>
                <textarea id="vp-nota-descripcion" rows="5" maxlength="<?php echo (int)$maxLargo; ?>" required></textarea>
            </div>
            <?php if (!empty($notaTareas)): ?>
            <div class="vp-nota-seg">
                <div class="campo"><label for="vp-nota-estado">Seguimiento</label><select id="vp-nota-estado"><?php foreach (\Model\VplanNota::ESTADOS as $k => $n): ?><option value="<?php echo $k; ?>"><?php echo s(t($n)); ?></option><?php endforeach; ?></select></div>
                <div class="campo"><label for="vp-nota-limite">Fecha límite</label><input type="date" id="vp-nota-limite"></div>
                <div class="campo"><label for="vp-nota-resp">Responsable</label><input type="text" id="vp-nota-resp" maxlength="150" autocomplete="off"></div>
            </div>
            <div class="vp-nota-punto"><button type="button" class="btn btn-sm btn-ghost" id="vp-nota-punto"><i class="fa-solid fa-location-dot"></i> <span></span></button>
                <button type="button" class="btn btn-sm btn-ghost" id="vp-nota-sin-punto" hidden>Quitar del plano</button></div>
            <?php endif; ?>
            <p class="msr-error-txt text-sm" id="vp-nota-error" role="alert" hidden></p>
        </div>
        <div class="modal-acciones ventana-pie">
            <button type="button" class="btn btn-ghost" id="vp-nota-cancelar"><i class="fa-solid fa-xmark"></i> Cancelar</button>
            <button type="submit" class="btn btn-primary" id="vp-nota-guardar"><i class="fa-solid fa-floppy-disk"></i> Guardar</button>
        </div>
    </form>
</div>
