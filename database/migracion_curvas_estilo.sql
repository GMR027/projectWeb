-- Estilos visuales de las gráficas de Curvas de productividad.
-- Solo agrega columnas con valor por defecto «clasico» (el diseño original):
--   curvas.estilo_grafica         estilo de cada curva de productividad
--   proyectos.curva_s_estilo      estilo de la Curva S del programa
--   proyectos.curva_maestra_estilo estilo de la Gráfica maestra
-- Es idempotente: se puede ejecutar aunque alguna columna ya exista.

-- 1) curvas.estilo_grafica
SET @sql = (
  SELECT IF(
    (SELECT COUNT(*) FROM information_schema.tables
      WHERE table_schema = DATABASE() AND table_name = 'curvas') = 0,
    'DO 0',
    IF(
      (SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'curvas' AND column_name = 'estilo_grafica') = 0,
      'ALTER TABLE curvas ADD COLUMN estilo_grafica VARCHAR(20) NOT NULL DEFAULT ''clasico'' AFTER tipo_curva',
      'DO 0'
    )
  )
);
PREPARE stmt_curvas_estilo FROM @sql;
EXECUTE stmt_curvas_estilo;
DEALLOCATE PREPARE stmt_curvas_estilo;

-- 2) proyectos.curva_s_estilo
SET @sql = (
  SELECT IF(
    (SELECT COUNT(*) FROM information_schema.tables
      WHERE table_schema = DATABASE() AND table_name = 'proyectos') = 0,
    'DO 0',
    IF(
      (SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'proyectos' AND column_name = 'curva_s_estilo') = 0,
      'ALTER TABLE proyectos ADD COLUMN curva_s_estilo VARCHAR(20) NOT NULL DEFAULT ''clasico'' AFTER ayuda_burbujas',
      'DO 0'
    )
  )
);
PREPARE stmt_proy_cs FROM @sql;
EXECUTE stmt_proy_cs;
DEALLOCATE PREPARE stmt_proy_cs;

-- 3) proyectos.curva_maestra_estilo
SET @sql = (
  SELECT IF(
    (SELECT COUNT(*) FROM information_schema.tables
      WHERE table_schema = DATABASE() AND table_name = 'proyectos') = 0,
    'DO 0',
    IF(
      (SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'proyectos' AND column_name = 'curva_maestra_estilo') = 0,
      'ALTER TABLE proyectos ADD COLUMN curva_maestra_estilo VARCHAR(20) NOT NULL DEFAULT ''clasico'' AFTER curva_s_estilo',
      'DO 0'
    )
  )
);
PREPARE stmt_proy_cm FROM @sql;
EXECUTE stmt_proy_cm;
DEALLOCATE PREPARE stmt_proy_cm;
