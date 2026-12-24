-- Notificaciones por proyecto en el inicio: cada usuario puede apagar las notificaciones
-- web de un proyecto (tarjeta, Requiere atención, KPIs, campana y alertas de portafolio).
-- proyectos_notif_off_json guarda la lista de IDs de proyecto silenciados para el usuario.
-- Es repetible: solo agrega la columna si falta.

SET @hay_notif := (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'usuarios' AND column_name = 'proyectos_notif_off_json'
);
SET @sql_notif := IF(@hay_notif = 0,
  'ALTER TABLE usuarios ADD COLUMN proyectos_notif_off_json TEXT NULL AFTER inicio_json',
  'SELECT 1');
PREPARE stmt_notif FROM @sql_notif;
EXECUTE stmt_notif;
DEALLOCATE PREPARE stmt_notif;
