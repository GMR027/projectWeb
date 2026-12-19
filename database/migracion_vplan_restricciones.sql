-- Vplan: tabla de restricciones generada por el sistema (se crea/retira sola según las restricciones activas)
-- y rombos vinculados como capa dinámica. Idempotente: se puede ejecutar aunque la columna ya exista.
SET @sql = (
  SELECT IF(
    (SELECT COUNT(*) FROM information_schema.columns
      WHERE table_schema = DATABASE() AND table_name = 'vplan_tablas' AND column_name = 'auto_generada') = 0,
    'ALTER TABLE vplan_tablas ADD COLUMN auto_generada TINYINT(1) NOT NULL DEFAULT 0 AFTER punch_config',
    'DO 0'
  )
);
PREPARE stmt_vplan_tabla_auto FROM @sql;
EXECUTE stmt_vplan_tabla_auto;
DEALLOCATE PREPARE stmt_vplan_tabla_auto;

-- Las tablas que el sistema creó antes con `asegurarRestricciones()` quedan reconocidas como automáticas.
UPDATE vplan_tablas t
JOIN vplan_lamina_tablas lt ON lt.tabla_id = t.id
JOIN vplan_laminas l ON l.id = lt.lamina_id
SET t.auto_generada = 1
WHERE t.auto_generada = 0
  AND t.tipo = 'restricciones'
  AND t.titulo = 'RESTRICCIONES'
  AND t.nombre_interno = CONCAT('Restricciones · ', l.titulo)
  AND l.restr_auto = 1;
