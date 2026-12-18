-- Línea base activa (referencia vigente del proyecto)
-- Es repetible: solo agrega la columna y el índice si faltan.

SET @hay_activa := (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'lineas_base' AND column_name = 'activa'
);
SET @sql_activa := IF(@hay_activa = 0,
  'ALTER TABLE lineas_base ADD COLUMN activa TINYINT(1) NOT NULL DEFAULT 0 AFTER criticas_json',
  'SELECT 1');
PREPARE stmt_activa FROM @sql_activa;
EXECUTE stmt_activa;
DEALLOCATE PREPARE stmt_activa;

SET @hay_idx := (
  SELECT COUNT(*) FROM information_schema.statistics
  WHERE table_schema = DATABASE() AND table_name = 'lineas_base' AND index_name = 'idx_lb_activa'
);
SET @sql_idx := IF(@hay_idx = 0,
  'ALTER TABLE lineas_base ADD KEY idx_lb_activa (proyecto_id, activa)',
  'SELECT 1');
PREPARE stmt_idx FROM @sql_idx;
EXECUTE stmt_idx;
DEALLOCATE PREPARE stmt_idx;
