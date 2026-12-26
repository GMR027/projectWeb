-- Vplan · fase 1 (2026-12-25): control de versiones al guardar, papelera y limpieza diferida de imágenes.
-- Idempotente: se puede ejecutar aunque las columnas o la tabla ya existan. No modifica ni borra datos.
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

CALL vplan_col('vplan_laminas', 'version_marcas', 'INT UNSIGNED NOT NULL DEFAULT 1');   -- sube cada vez que alguien guarda el dibujo
CALL vplan_col('vplan_laminas', 'version_diseno', 'INT UNSIGNED NOT NULL DEFAULT 1');   -- sube cada vez que alguien guarda los bloques
CALL vplan_col('vplan_laminas', 'eliminada_en', 'DATETIME NULL');                       -- con fecha = está en la papelera
CALL vplan_col('vplan_laminas', 'eliminada_por', 'VARCHAR(150) NULL');
CALL vplan_col('vplan_paquetes', 'eliminada_en', 'DATETIME NULL');
CALL vplan_col('vplan_paquetes', 'eliminada_por', 'VARCHAR(150) NULL');
DROP PROCEDURE IF EXISTS vplan_col;

-- Imágenes que dejó de usar una lámina: se borran del disco días después (así «Deshacer» no las pierde)
CREATE TABLE IF NOT EXISTS vplan_archivos_sueltos (
    archivo VARCHAR(100) NOT NULL PRIMARY KEY,
    proyecto_id INT NOT NULL,
    desde TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_vplan_sueltos (proyecto_id, desde),
    FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE
) ENGINE=InnoDB;
