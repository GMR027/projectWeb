# ProjectWeb · Almacén — pantalla de Stitch

Referencia visual generada en Google Stitch (proyecto `10983077689359558577`) con el
sistema **Vanguard CivilTech** y la clave `STITCH_API_KEY` del `.env`.

- Pantalla: `Almacén - ProjectWeb`
- Screen ID: `32a756cdac8947e29c216a28391a0cd6`
- Archivos: `screen.png`, `code.html`, `stitch.json`

La implementación real vive en `views/almacen/index.php` y
`src/scss/paginas/_almacen.scss`. No se pega el HTML de Stitch en la aplicación ni se usan
Tailwind/CDN: el diseño se adaptó a los componentes y variables del tema existentes.

Incluye:

- Hero con acciones rápidas (Ajuste, Salida, Orden de compra).
- Cuatro KPIs: materiales, bajo mínimo, órdenes abiertas y valor del inventario.
- Aviso de reposición y pestañas Existencias / Órdenes de compra / Movimientos.
- Tabla de existencias con búsqueda, filtro «Solo bajo mínimo», miniaturas, estado,
  costo promedio y valor.
- Panel lateral de reposición sugerida y resumen del almacén.
