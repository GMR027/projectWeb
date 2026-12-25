-- Ronda de IA (Classes\RondaIA): una revisión completa pedida por el administrador. Guarda el resumen y qué se aplicó solo, para poder deshacerlo. Idempotente.
CREATE TABLE IF NOT EXISTS ia_rondas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    usuario_id INT NULL,
    usuario VARCHAR(150) NOT NULL DEFAULT '',
    estado ENUM('en_curso','terminada','cancelada') NOT NULL DEFAULT 'en_curso',
    previas_json MEDIUMTEXT NOT NULL,                  -- pendientes al empezar: de ahí salen «nuevas» y «retiradas»
    resumen_json TEXT NULL,                            -- {nuevas, retiradas, automaticas, casos, seguras, avisos}
    automaticas_json TEXT NULL,                        -- ids de auditoria_cambios que aplicó sola
    automaticas_deshechas DATETIME NULL,
    iniciada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    terminada_en DATETIME NULL,
    KEY idx_ia_rondas (proyecto_id, id),
    FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;
