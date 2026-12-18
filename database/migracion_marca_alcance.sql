-- Alcance de la marca del cliente: formatos y herramientas elegidos en /marca
-- Idempotente: solo agrega proyectos.marca_alcance_json si falta. NULL = valores históricos por defecto.
SET @hay_marca_alcance := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proyectos' AND COLUMN_NAME = 'marca_alcance_json'
);
SET @sql_marca_alcance := IF(@hay_marca_alcance = 0,
  'ALTER TABLE proyectos ADD COLUMN marca_alcance_json TEXT NULL AFTER marca_color2',
  'SELECT 1');
PREPARE stmt_marca_alcance FROM @sql_marca_alcance;
EXECUTE stmt_marca_alcance;
DEALLOCATE PREPARE stmt_marca_alcance;
