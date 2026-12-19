-- Títulos personalizados de las cadenas (componentes conectados) de dependencias de materiales.
-- La clave es sha1 de los ids de materiales ordenados: si la composición de la cadena cambia,
-- el título deja de aplicar y el mapa vuelve a mostrar el resumen automático.
CREATE TABLE IF NOT EXISTS material_dependencia_cadenas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    clave CHAR(40) NOT NULL,
    titulo VARCHAR(160) NOT NULL DEFAULT '',
    actualizado TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_matdep_cadena (proyecto_id, clave),
    KEY idx_matdep_cadena_proyecto (proyecto_id),
    FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE
) ENGINE=InnoDB;
