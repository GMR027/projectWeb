-- Historial de la Línea de tiempo activa.
-- Guarda el estado del monitoreo por proyecto, las capturas (snapshot de todos los nodos),
-- los eventos de cada gesto de arrastre/redimensionado con su motivo y los nodos afectados.
-- Migración idempotente: solo crea tablas nuevas.

CREATE TABLE IF NOT EXISTS lineatiempo_monitoreo (
    proyecto_id INT NOT NULL PRIMARY KEY,
    activo TINYINT(1) NOT NULL DEFAULT 0,
    captura_id INT NULL,
    iniciado_por INT NULL,
    iniciado_en DATETIME NULL,
    detenido_por INT NULL,
    detenido_en DATETIME NULL,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_lt_mon_captura (captura_id),
    CONSTRAINT fk_lt_mon_proyecto FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lineatiempo_capturas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    usuario_id INT NULL,
    evento VARCHAR(20) NOT NULL DEFAULT 'inicio',
    filtros_json LONGTEXT NULL,
    resumen_json LONGTEXT NULL,
    nodos_json LONGTEXT NOT NULL,
    creado TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lt_cap_proyecto (proyecto_id, id),
    CONSTRAINT fk_lt_cap_proyecto FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lineatiempo_eventos (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    proyecto_id INT NOT NULL,
    usuario_id INT NULL,
    captura_id INT NULL,
    origen VARCHAR(20) NOT NULL DEFAULT 'lineatiempo',
    motivo VARCHAR(20) NOT NULL DEFAULT 'sin_motivo',
    nota VARCHAR(500) NULL,
    nodo_tipo VARCHAR(15) NOT NULL,
    nodo_id INT NOT NULL,
    codigo VARCHAR(60) NULL,
    nombre VARCHAR(255) NULL,
    fecha_inicio_antes DATE NULL,
    fecha_fin_antes DATE NULL,
    duracion_antes INT NULL,
    fecha_inicio_despues DATE NULL,
    fecha_fin_despues DATE NULL,
    duracion_despues INT NULL,
    afectados_total INT NOT NULL DEFAULT 0,
    accion_uuid CHAR(36) NULL,
    creado TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lt_ev_proyecto (proyecto_id, id),
    KEY idx_lt_ev_fecha (proyecto_id, creado),
    KEY idx_lt_ev_motivo (proyecto_id, motivo),
    UNIQUE KEY uq_lt_ev_uuid (accion_uuid),
    CONSTRAINT fk_lt_ev_proyecto FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lineatiempo_evento_afectados (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    evento_id BIGINT NOT NULL,
    nodo_tipo VARCHAR(15) NOT NULL,
    nodo_id INT NOT NULL,
    codigo VARCHAR(60) NULL,
    nombre VARCHAR(255) NULL,
    partida_id INT NULL,
    partida VARCHAR(255) NULL,
    rol VARCHAR(20) NOT NULL DEFAULT 'principal',
    fecha_inicio_antes DATE NULL,
    fecha_fin_antes DATE NULL,
    duracion_antes INT NULL,
    fecha_inicio_despues DATE NULL,
    fecha_fin_despues DATE NULL,
    duracion_despues INT NULL,
    desplazamiento_dias INT NULL,
    cambio_duracion_dias INT NULL,
    KEY idx_lt_af_evento (evento_id),
    KEY idx_lt_af_nodo (nodo_tipo, nodo_id),
    CONSTRAINT fk_lt_af_evento FOREIGN KEY (evento_id) REFERENCES lineatiempo_eventos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
