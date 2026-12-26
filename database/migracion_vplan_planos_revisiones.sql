-- Vplan · fase 2 (2026-12-25): varios planos por lámina y revisiones emitidas. Idempotente; no modifica ni borra datos.
-- El plano principal sigue en `vplan_laminas`; aquí van solo los adicionales (bloques de plano con config.plano_id).
CREATE TABLE IF NOT EXISTS vplan_planos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lamina_id INT NOT NULL,
    plano VARCHAR(100) DEFAULT NULL,
    marcas_json LONGTEXT,
    marcas_png VARCHAR(100) DEFAULT NULL,
    marcas_estados_hash VARCHAR(64) DEFAULT NULL,
    version_marcas INT UNSIGNED NOT NULL DEFAULT 1,
    sin_bloque DATETIME NULL,                 -- desde cuándo ningún bloque lo muestra (se borra días después)
    creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_vplan_planos (lamina_id),
    FOREIGN KEY (lamina_id) REFERENCES vplan_laminas(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Revisiones de una lámina: el diseño y el dibujo como estaban, y el PDF que se entregó
CREATE TABLE IF NOT EXISTS vplan_revisiones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    lamina_id INT NOT NULL,
    tipo VARCHAR(10) NOT NULL DEFAULT 'emitida',   -- emitida | respaldo (copia automática antes de restaurar)
    codigo VARCHAR(20) NOT NULL,
    motivo VARCHAR(300) NOT NULL DEFAULT '',
    datos_json LONGTEXT NOT NULL,
    pdf VARCHAR(100) DEFAULT NULL,                 -- storage/archivos/<proyecto>/vplan
    versiones VARCHAR(255) NOT NULL DEFAULT '',    -- versiones de diseño y dibujo al emitir: avisa si hubo cambios después
    autor VARCHAR(150) NOT NULL DEFAULT '',
    autor_id INT DEFAULT NULL,
    creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_vplan_revisiones (lamina_id, tipo, id),
    FOREIGN KEY (lamina_id) REFERENCES vplan_laminas(id) ON DELETE CASCADE
) ENGINE=InnoDB;
