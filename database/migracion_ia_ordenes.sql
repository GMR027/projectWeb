-- Órdenes del asistente de escritorio (Classes\OrdenesIA): se preparan, se confirman una sola vez y se pueden deshacer. Idempotente.
CREATE TABLE IF NOT EXISTS ia_ordenes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    usuario_id INT NULL,
    texto VARCHAR(600) NOT NULL,                      -- lo que escribió el usuario
    modelo VARCHAR(150) NOT NULL DEFAULT '',          -- vacío = se entendió sin IA
    estado ENUM('preparada','aplicada','deshecha') NOT NULL DEFAULT 'preparada',
    pasos_json LONGTEXT NOT NULL,                     -- pasos ensayados: valores, avisos y resultado
    cambios_json LONGTEXT NULL,                       -- diferencia completa de filas para «Deshacer» (Classes\FotoDatos)
    aplicados INT NOT NULL DEFAULT 0,
    aplicada_por VARCHAR(150) NOT NULL DEFAULT '',
    creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    aplicada_en DATETIME NULL,
    deshecha_en DATETIME NULL,
    KEY idx_ia_ordenes (proyecto_id, estado, aplicada_en),
    KEY idx_ia_ordenes_creado (creado),
    FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- «Revertir» guarda ahora todas las filas que movió un cambio de fechas (también las sucesoras): 64 KB pueden no bastar.
ALTER TABLE inconsistencias MODIFY COLUMN antes_json MEDIUMTEXT NULL;
ALTER TABLE analisis_materiales_hallazgos MODIFY COLUMN antes_json MEDIUMTEXT NULL;
