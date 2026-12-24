-- Campos personalizados: color del título del campo (fondo del encabezado, elegido con la paleta).
-- También normaliza el tipo a su catálogo original (texto/numero/fecha/lista).
-- Idempotente: se puede ejecutar varias veces.

UPDATE campos_personalizados SET tipo = 'texto' WHERE tipo = 'color';
ALTER TABLE campos_personalizados
    MODIFY COLUMN tipo ENUM('texto','numero','fecha','lista') NOT NULL DEFAULT 'texto';

SET @hay_color := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'campos_personalizados' AND column_name = 'color'
);
SET @sql_color := IF(@hay_color = 0,
    'ALTER TABLE campos_personalizados ADD COLUMN color VARCHAR(7) NOT NULL DEFAULT '''' AFTER opciones',
    'SELECT 1');
PREPARE st FROM @sql_color; EXECUTE st; DEALLOCATE PREPARE st;
