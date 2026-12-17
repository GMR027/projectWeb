-- Proveedor del material (Ajustes de la ficha → Logística y entrega).
-- Se comparte con la columna «Datos del proveedor» (proveedor) de los renglones del MSR.
ALTER TABLE materiales ADD COLUMN proveedor VARCHAR(200) NOT NULL DEFAULT '' AFTER nombre;

-- Conserva lo ya capturado en el MSR: toma el último proveedor no vacío de cada material
UPDATE materiales m
SET m.proveedor = COALESCE((
    SELECT i.proveedor
    FROM msr_items i
    WHERE i.material_id = m.id AND i.proveedor <> ''
    ORDER BY i.id DESC
    LIMIT 1
), '')
WHERE m.proveedor = '';

-- Alinea todos los renglones del MSR del material con su proveedor
UPDATE msr_items i
JOIN materiales m ON m.id = i.material_id
SET i.proveedor = m.proveedor
WHERE m.proveedor <> '' AND i.proveedor <> m.proveedor;
