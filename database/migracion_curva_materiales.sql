-- Curvas de productividad: varios materiales a medir por curva
CREATE TABLE IF NOT EXISTS curva_materiales (
    curva_id INT NOT NULL,
    material_id INT NOT NULL,
    PRIMARY KEY (curva_id, material_id),
    FOREIGN KEY (curva_id) REFERENCES curvas(id) ON DELETE CASCADE,
    FOREIGN KEY (material_id) REFERENCES materiales(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Conserva los vínculos existentes (antes solo había un material_id por curva)
INSERT IGNORE INTO curva_materiales (curva_id, material_id)
SELECT id, material_id FROM curvas WHERE material_id IS NOT NULL;
