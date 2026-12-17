-- Ajustes → Apariencia del proyecto → «Apariencia de menú superior».
-- Agrega el modo «lateral»: panel lateral fijo con los nombres e iconos de todas
-- las herramientas del proyecto, pensado para quien prefiere ver todo el menú.
ALTER TABLE proyectos MODIFY COLUMN menu_superior ENUM('clasico','panel','pestanas','lateral') NOT NULL DEFAULT 'clasico';
