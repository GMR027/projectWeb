-- Vplan · fase 4 (2026-12-26): plantillas de lámina y seguimiento de las notas. Idempotente; no modifica ni borra datos.
CREATE TABLE IF NOT EXISTS vplan_plantillas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    datos_json LONGTEXT NOT NULL,                  -- hoja, bloques y tablas (Classes\VplanPlantillas::foto)
    autor VARCHAR(150) NOT NULL DEFAULT '',
    creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_vplan_plantillas (proyecto_id, nombre),
    FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE
) ENGINE=InnoDB;

DROP PROCEDURE IF EXISTS vplan_col;
DELIMITER //
CREATE PROCEDURE vplan_col(IN t VARCHAR(64), IN c VARCHAR(64), IN def VARCHAR(255))
BEGIN
  IF (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = t AND column_name = c) = 0 THEN
    SET @s = CONCAT('ALTER TABLE ', t, ' ADD COLUMN ', c, ' ', def);
    PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
  END IF;
END//
DELIMITER ;

-- Las notas que ya existen quedan como «nota»: no piden seguimiento
CALL vplan_col('vplan_notas', 'estado', 'VARCHAR(10) NOT NULL DEFAULT ''nota''');       -- nota | pendiente | resuelta
CALL vplan_col('vplan_notas', 'responsable', 'VARCHAR(150) NOT NULL DEFAULT ''''');
CALL vplan_col('vplan_notas', 'fecha_limite', 'DATE NULL');
CALL vplan_col('vplan_notas', 'autor', 'VARCHAR(150) NOT NULL DEFAULT ''''');
CALL vplan_col('vplan_notas', 'resuelta_en', 'DATETIME NULL');
CALL vplan_col('vplan_notas', 'plano_id', 'INT NULL');                                  -- 0 = plano principal; NULL = sin punto
CALL vplan_col('vplan_notas', 'punto_x', 'DECIMAL(7,5) NULL');                          -- fracción del plano (0 a 1)
CALL vplan_col('vplan_notas', 'punto_y', 'DECIMAL(7,5) NULL');
DROP PROCEDURE IF EXISTS vplan_col;
