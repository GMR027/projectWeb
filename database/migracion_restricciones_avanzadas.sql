-- ============================================================
-- Restricciones avanzadas: tipos con comportamiento fijo, campos por tipo,
-- vínculos con material/equipo/RFI/contrato/submittal, adjuntos, clima,
-- recordatorios, línea de tiempo e historial permanente.
-- Idempotente: se puede ejecutar varias veces.
--   mysql -u root project < database/migracion_restricciones_avanzadas.sql
-- ============================================================

DROP PROCEDURE IF EXISTS pw_migrar_restricciones;
DELIMITER //
CREATE PROCEDURE pw_migrar_restricciones()
BEGIN
    -- tipos_restriccion.clave: comportamiento fijo aunque el admin renombre el tipo
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'tipos_restriccion' AND column_name = 'clave') THEN
        ALTER TABLE tipos_restriccion ADD COLUMN clave VARCHAR(30) NOT NULL DEFAULT 'otro' AFTER nombre;
    END IF;
    UPDATE tipos_restriccion SET clave = 'clima' WHERE clave = 'otro' AND LOWER(TRIM(nombre)) = 'clima';
    UPDATE tipos_restriccion SET clave = 'contrato' WHERE clave = 'otro' AND LOWER(TRIM(nombre)) = 'contrato';
    UPDATE tipos_restriccion SET clave = 'ingenieria' WHERE clave = 'otro' AND LOWER(TRIM(nombre)) LIKE 'ingenier%';
    UPDATE tipos_restriccion SET clave = 'rfi' WHERE clave = 'otro' AND LOWER(TRIM(nombre)) = 'rfi';
    UPDATE tipos_restriccion SET clave = 'submittal' WHERE clave = 'otro' AND LOWER(TRIM(nombre)) = 'submittal';
    UPDATE tipos_restriccion SET clave = 'material' WHERE clave = 'otro' AND LOWER(TRIM(nombre)) = 'material';
    UPDATE tipos_restriccion SET clave = 'equipo' WHERE clave = 'otro' AND LOWER(TRIM(nombre)) = 'equipo';
    UPDATE tipos_restriccion SET clave = 'mano_obra' WHERE clave = 'otro' AND LOWER(TRIM(nombre)) IN ('mano de obra', 'mano_obra');
    UPDATE tipos_restriccion SET clave = 'acceso' WHERE clave = 'otro' AND LOWER(TRIM(nombre)) = 'acceso';
    UPDATE tipos_restriccion SET clave = 'otro' WHERE clave = 'otro' AND LOWER(TRIM(nombre)) = 'otro';

    -- Campos nuevos de restricciones (cada uno se agrega solo si falta)
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'responsable_id') THEN
        ALTER TABLE restricciones ADD COLUMN responsable_id INT NULL AFTER descripcion;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'responsable_texto') THEN
        ALTER TABLE restricciones ADD COLUMN responsable_texto VARCHAR(150) NOT NULL DEFAULT '' AFTER responsable_id;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'fecha_limite') THEN
        ALTER TABLE restricciones ADD COLUMN fecha_limite DATE NULL AFTER fecha;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'nota_resolucion') THEN
        ALTER TABLE restricciones ADD COLUMN nota_resolucion TEXT NULL AFTER estado;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'resuelta_en') THEN
        ALTER TABLE restricciones ADD COLUMN resuelta_en DATETIME NULL AFTER nota_resolucion;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'resuelta_por') THEN
        ALTER TABLE restricciones ADD COLUMN resuelta_por VARCHAR(150) NULL AFTER resuelta_en;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'contrato_id') THEN
        ALTER TABLE restricciones ADD COLUMN contrato_id INT NULL AFTER resuelta_por;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'contrato_numero') THEN
        ALTER TABLE restricciones ADD COLUMN contrato_numero VARCHAR(80) NOT NULL DEFAULT '' AFTER contrato_id;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'contrato_motivo') THEN
        ALTER TABLE restricciones ADD COLUMN contrato_motivo VARCHAR(500) NOT NULL DEFAULT '' AFTER contrato_numero;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'depende_de') THEN
        ALTER TABLE restricciones ADD COLUMN depende_de ENUM('usuario','cliente') NULL AFTER contrato_motivo;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'fecha_recordatorio') THEN
        ALTER TABLE restricciones ADD COLUMN fecha_recordatorio DATE NULL AFTER depende_de;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'fecha_aviso') THEN
        ALTER TABLE restricciones ADD COLUMN fecha_aviso DATE NULL AFTER fecha_recordatorio;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'fecha_emision') THEN
        ALTER TABLE restricciones ADD COLUMN fecha_emision DATE NULL AFTER fecha_aviso;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'fecha_respuesta_esperada') THEN
        ALTER TABLE restricciones ADD COLUMN fecha_respuesta_esperada DATE NULL AFTER fecha_emision;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'fecha_resolucion') THEN
        ALTER TABLE restricciones ADD COLUMN fecha_resolucion DATE NULL AFTER fecha_respuesta_esperada;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'material_id') THEN
        ALTER TABLE restricciones ADD COLUMN material_id INT NULL AFTER fecha_resolucion;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'equipo_id') THEN
        ALTER TABLE restricciones ADD COLUMN equipo_id INT NULL AFTER material_id;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'rfi_id') THEN
        ALTER TABLE restricciones ADD COLUMN rfi_id INT NULL AFTER equipo_id;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'submittal_id') THEN
        ALTER TABLE restricciones ADD COLUMN submittal_id INT NULL AFTER rfi_id;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'clima_lugar') THEN
        ALTER TABLE restricciones ADD COLUMN clima_lugar VARCHAR(200) NOT NULL DEFAULT '' AFTER submittal_id;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'clima_lat') THEN
        ALTER TABLE restricciones ADD COLUMN clima_lat DECIMAL(9,6) NULL AFTER clima_lugar;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'clima_lon') THEN
        ALTER TABLE restricciones ADD COLUMN clima_lon DECIMAL(9,6) NULL AFTER clima_lat;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'clima_resumen') THEN
        ALTER TABLE restricciones ADD COLUMN clima_resumen VARCHAR(500) NOT NULL DEFAULT '' AFTER clima_lon;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND column_name = 'actualizado') THEN
        ALTER TABLE restricciones ADD COLUMN actualizado TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER creado;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND index_name = 'idx_restr_material') THEN
        ALTER TABLE restricciones ADD KEY idx_restr_material (material_id);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND index_name = 'idx_restr_equipo') THEN
        ALTER TABLE restricciones ADD KEY idx_restr_equipo (equipo_id);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND index_name = 'idx_restr_responsable') THEN
        ALTER TABLE restricciones ADD KEY idx_restr_responsable (responsable_id);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'restricciones' AND index_name = 'idx_restr_limite') THEN
        ALTER TABLE restricciones ADD KEY idx_restr_limite (fecha_limite);
    END IF;

    -- Recordatorios (una o varias fechas por restricción)
    IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'restriccion_recordatorios') THEN
        CREATE TABLE restriccion_recordatorios (
            id INT AUTO_INCREMENT PRIMARY KEY,
            restriccion_id INT NOT NULL,
            origen ENUM('tipo','manual') NOT NULL DEFAULT 'manual',
            clave VARCHAR(30) NOT NULL DEFAULT '',
            fecha DATE NOT NULL,
            mensaje VARCHAR(255) NOT NULL DEFAULT '',
            plataforma TINYINT(1) NOT NULL DEFAULT 1,
            telegram TINYINT(1) NOT NULL DEFAULT 1,
            enviado TINYINT(1) NOT NULL DEFAULT 0,
            enviado_en DATETIME NULL,
            creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_rr_restriccion (restriccion_id),
            KEY idx_rr_fecha (fecha, enviado),
            FOREIGN KEY (restriccion_id) REFERENCES restricciones(id) ON DELETE CASCADE
        ) ENGINE=InnoDB;
    END IF;

    -- Archivos adjuntos (subidos o enlazados desde Archivo)
    IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'restriccion_archivos') THEN
        CREATE TABLE restriccion_archivos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            restriccion_id INT NOT NULL,
            origen ENUM('subido','archivo') NOT NULL DEFAULT 'subido',
            archivo_id INT NULL,
            nombre VARCHAR(200) NOT NULL DEFAULT '',
            nombre_original VARCHAR(255) NOT NULL DEFAULT '',
            archivo_guardado VARCHAR(255) NOT NULL DEFAULT '',
            mime VARCHAR(120) NOT NULL DEFAULT '',
            tamano INT UNSIGNED NOT NULL DEFAULT 0,
            subido_por VARCHAR(150) NOT NULL DEFAULT '',
            creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_ra_restriccion (restriccion_id),
            KEY idx_ra_archivo (archivo_id),
            FOREIGN KEY (restriccion_id) REFERENCES restricciones(id) ON DELETE CASCADE,
            FOREIGN KEY (archivo_id) REFERENCES archivos(id) ON DELETE SET NULL
        ) ENGINE=InnoDB;
    END IF;

    -- Registro del clima de las 24 h previas / del día (una fila por restricción y fecha)
    IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'restriccion_clima') THEN
        CREATE TABLE restriccion_clima (
            id INT AUTO_INCREMENT PRIMARY KEY,
            restriccion_id INT NOT NULL,
            fecha DATE NOT NULL,
            desde DATETIME NULL,
            hasta DATETIME NULL,
            lugar VARCHAR(200) NOT NULL DEFAULT '',
            lat DECIMAL(9,6) NULL,
            lon DECIMAL(9,6) NULL,
            precip_mm DECIMAL(7,1) NOT NULL DEFAULT 0,
            viento_kmh DECIMAL(6,1) NOT NULL DEFAULT 0,
            tmax DECIMAL(5,1) NULL,
            tmin DECIMAL(5,1) NULL,
            condicion VARCHAR(40) NOT NULL DEFAULT '',
            detalle_json TEXT NULL,
            `manual` TINYINT(1) NOT NULL DEFAULT 0,
            creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_clima_restr_fecha (restriccion_id, fecha),
            FOREIGN KEY (restriccion_id) REFERENCES restricciones(id) ON DELETE CASCADE
        ) ENGINE=InnoDB;
    END IF;

    -- Línea de tiempo de cada restricción
    IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'restriccion_eventos') THEN
        CREATE TABLE restriccion_eventos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            restriccion_id INT NOT NULL,
            proyecto_id INT NOT NULL,
            usuario_id INT NULL,
            usuario_nombre VARCHAR(150) NOT NULL DEFAULT '',
            tipo VARCHAR(30) NOT NULL DEFAULT '',
            descripcion VARCHAR(500) NOT NULL DEFAULT '',
            creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_re_proyecto (proyecto_id, restriccion_id),
            KEY idx_re_restriccion (restriccion_id),
            FOREIGN KEY (restriccion_id) REFERENCES restricciones(id) ON DELETE CASCADE,
            FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE
        ) ENGINE=InnoDB;
    END IF;

    -- Historial permanente de restricciones eliminadas (con datos, eventos y anexos como metadatos)
    IF NOT EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'restricciones_historial') THEN
        CREATE TABLE restricciones_historial (
            id INT AUTO_INCREMENT PRIMARY KEY,
            proyecto_id INT NOT NULL,
            restriccion_id INT NOT NULL,
            actividad_id INT NULL,
            actividad_codigo VARCHAR(50) NOT NULL DEFAULT '',
            actividad_nombre VARCHAR(300) NOT NULL DEFAULT '',
            subactividad_id INT NULL,
            tipo_id INT NULL,
            tipo_nombre VARCHAR(100) NOT NULL DEFAULT '',
            tipo_clave VARCHAR(30) NOT NULL DEFAULT '',
            codigo VARCHAR(50) NOT NULL DEFAULT '',
            descripcion TEXT NULL,
            fecha DATE NULL,
            fecha_limite DATE NULL,
            estado VARCHAR(20) NOT NULL DEFAULT '',
            responsable VARCHAR(150) NOT NULL DEFAULT '',
            resuelta_en DATETIME NULL,
            resuelta_por VARCHAR(150) NULL,
            nota_resolucion TEXT NULL,
            eliminada_en DATETIME NOT NULL,
            eliminada_por VARCHAR(150) NOT NULL DEFAULT '',
            datos_json LONGTEXT NULL,
            eventos_json LONGTEXT NULL,
            archivos_json LONGTEXT NULL,
            recordatorios_json LONGTEXT NULL,
            clima_json LONGTEXT NULL,
            creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_rh_proyecto (proyecto_id, eliminada_en),
            KEY idx_rh_restriccion (restriccion_id),
            FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE CASCADE
        ) ENGINE=InnoDB;
    END IF;

    UPDATE restricciones SET estado = 'activa' WHERE estado IS NULL OR estado = '';
    IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'telegram_destinos') THEN
        UPDATE telegram_destinos SET eventos = CONCAT(eventos, ',restriccion.recordatorio')
        WHERE FIND_IN_SET('restriccion.recordatorio', eventos) = 0;
    END IF;
END//
DELIMITER ;

CALL pw_migrar_restricciones();
DROP PROCEDURE IF EXISTS pw_migrar_restricciones;
