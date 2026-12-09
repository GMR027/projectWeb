-- Colores de avance y salud por proyecto (Ajustes → Apariencia → Colores de avance)
-- Idempotente: se puede aplicar sobre una base existente sin perder datos.
-- NULL = usar el tema y, en Vplan, la simbología si existe.

SET @existe := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proyectos' AND COLUMN_NAME = 'tema_estados_json'
);
SET @sql := IF(@existe = 0,
  'ALTER TABLE proyectos ADD COLUMN tema_estados_json TEXT NULL',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
