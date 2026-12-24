-- ============================================================
-- Seguimiento de pendientes (Centro de seguimiento)
-- ============================================================
-- El estado de los pendientes se deriva de cada módulo (actividades atrasadas,
-- restricciones vencidas, materiales con fechas vencidas, submittals, punch,
-- RFI y cambios por aprobar). Aquí solo se guarda el seguimiento humano:
-- responsable, nota, posposición, descarte, cierre automático e historial.
-- Es repetible: solo crea tablas si no existen.

CREATE TABLE IF NOT EXISTS seguimiento_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    clave VARCHAR(120) NOT NULL,                        -- tipo:ref_id estable (ej. actividad:123)
    tipo VARCHAR(40) NOT NULL,
    ref_id INT NOT NULL DEFAULT 0,
    titulo VARCHAR(255) NOT NULL,
    detalle VARCHAR(500) NOT NULL DEFAULT '',
    severidad ENUM('aviso','critico') NOT NULL DEFAULT 'aviso',
    vence DATE NULL,                                    -- fecha que lo hace vencido
    url VARCHAR(255) NOT NULL DEFAULT '',               -- enlace al módulo de origen
    estado ENUM('pendiente','en_atencion','pospuesto','descartado','resuelto') NOT NULL DEFAULT 'pendiente',
    responsable_id INT NULL,                            -- quien lo atiende
    nota TEXT NULL,
    pospuesto_hasta DATE NULL,
    detectado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NULL,
    resuelto_en DATETIME NULL,
    resuelto_auto TINYINT(1) NOT NULL DEFAULT 0,
    resuelto_por INT NULL,
    motivo_cierre VARCHAR(255) NOT NULL DEFAULT '',
    UNIQUE KEY uq_seguimiento_clave (proyecto_id, clave),
    KEY idx_seguimiento_estado (proyecto_id, estado, pospuesto_hasta),
    KEY idx_seguimiento_resp (responsable_id, estado),
    KEY idx_seguimiento_vence (proyecto_id, vence),
    CONSTRAINT fk_seguimiento_proyecto FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE,
    CONSTRAINT fk_seguimiento_resp FOREIGN KEY (responsable_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS seguimiento_eventos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    usuario_id INT NULL,
    accion VARCHAR(30) NOT NULL,
    detalle VARCHAR(500) NOT NULL DEFAULT '',
    creado TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_seguimiento_ev_item (item_id, id),
    CONSTRAINT fk_seguimiento_ev_item FOREIGN KEY (item_id) REFERENCES seguimiento_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
