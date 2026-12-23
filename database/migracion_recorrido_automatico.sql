-- Recorrido automático de actividades vencidas sin iniciar.
-- El interruptor vive en cada actividad y también gobierna a sus subactividades.
-- `recorrido_ultimo` evita repetir la comprobación diaria del proyecto.

SET @c := (SELECT COUNT(*) FROM information_schema.columns
           WHERE table_schema = DATABASE() AND table_name = 'actividades' AND column_name = 'recorrido_automatico');
SET @s := IF(@c = 0,
    'ALTER TABLE actividades ADD COLUMN recorrido_automatico TINYINT(1) NOT NULL DEFAULT 0 AFTER fecha_fija',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.columns
           WHERE table_schema = DATABASE() AND table_name = 'proyectos' AND column_name = 'recorrido_ultimo');
SET @s := IF(@c = 0,
    'ALTER TABLE proyectos ADD COLUMN recorrido_ultimo DATE NULL AFTER modo_dependencias_materiales',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS recorridos_automaticos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    fecha DATE NOT NULL,
    origen VARCHAR(20) NOT NULL DEFAULT 'web',
    cambios_json LONGTEXT NOT NULL,
    avisos_json LONGTEXT NULL,
    deshecho_en DATETIME NULL,
    deshecho_por INT NULL,
    creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_recorrido_proyecto (proyecto_id, id),
    FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE
) ENGINE=InnoDB;
