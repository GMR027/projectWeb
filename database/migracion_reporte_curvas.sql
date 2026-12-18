-- Curvas de productividad: cantidad instalada capturada en el parte diario
CREATE TABLE IF NOT EXISTS reporte_curvas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reporte_id INT NOT NULL,
    curva_id INT NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_reporte_curva (reporte_id, curva_id),
    KEY idx_rc_curva (curva_id),
    FOREIGN KEY (reporte_id) REFERENCES reportes_diarios(id) ON DELETE CASCADE,
    FOREIGN KEY (curva_id) REFERENCES curvas(id) ON DELETE CASCADE
) ENGINE=InnoDB;
