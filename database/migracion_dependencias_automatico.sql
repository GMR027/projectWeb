-- Modo de dependencias automático por defecto para proyectos nuevos.
-- Es idempotente y no modifica las fechas ni las relaciones de los proyectos existentes.
ALTER TABLE proyectos
    MODIFY COLUMN modo_dependencias ENUM('apagado','informativo','automatico') NOT NULL DEFAULT 'automatico';
