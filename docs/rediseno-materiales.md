# Rediseño de Materiales — modal rápida y ficha completa

La creación de materiales se separó en dos entradas, con el sistema visual **Vanguard CivilTech**:

- **Modal rápida** desde `+ Nuevo material` del catálogo: captura lo esencial y permite
  crear o continuar en la ficha completa.
- **Ficha completa** en `/materiales/crear` y `/materiales/editar`: documentos,
  especificaciones, normativa y vista previa.

## Referencias de Stitch

Proyecto: `projects/10983077689359558577` (**ProjectWeb · Materiales y compras**).

| Pantalla | Screen ID | Carpeta |
|---|---|---|
| Nuevo material · ficha completa de escritorio | `b99eadc100134f4fa3cc6c5f03650df7` | `design/materiales/ficha/` |
| Nuevo material · modal rápida de escritorio | `529a367eb6c34e0db417bcf07a99dd4c` | `design/materiales/modal/` |
| Nuevo material · ficha móvil | `ec903b51b27247339b43e9a0dff56b55` | `design/materiales/movil/` |

Cada carpeta conserva `code.html` y `screen.png`. El HTML de Stitch es solo referencia; la
implementación usa las vistas PHP y `src/scss/paginas/_materiales.scss`.

## Comportamiento

### Modal rápida

- Se abre desde el catálogo con `data-material-modal-url` y un iframe.
- Campos: nombre base, marca, modelo, valor extra, referencia, especialidad, cantidad,
  unidad, costo, compra, fechas e imagen opcional.
- `Crear material` vuelve al catálogo con `ok=1`.
- `Crear y completar ficha` guarda y abre `/materiales/editar?id=…`.
- La validación ocurre dentro del modal; los errores se pintan en el iframe.
- En móvil se convierte en hoja inferior; el pie queda fijo.

### Ficha completa

- Cabecera con proyecto, chips de estado y acciones.
- Columna principal: Identificación, Documentos y cumplimiento, Inventario y costo,
  Logística y entrega, Normas/certificaciones/especificaciones y Normativa.
- Panel lateral pegajoso: vista previa, checklist de captura y acciones.
- La tabla de especificaciones permite agregar filas y se convierte en tarjetas en móvil.
- La sección de normativa reutiliza `views/normativa/_seccion.php` y los estilos compartidos
  `componentes/_normativa-form.scss`.
- La verificación de Materiales Inteligentes se muestra como tarjeta plegable solo para
  administradores cuando la función está activa.

## Archivos

| Archivo | Cambio |
|---|---|
| `views/materiales/index.php` | Botón de alta rápida, contenedor del iframe y carga de `materiales.js` |
| `views/materiales/crear-modal.php` | Formulario compacto de la modal |
| `views/materiales/formulario.php` | Orquestador de la ficha completa |
| `views/materiales/_form/*.php` | Hero, identificación, documentos, inventario, logística, especificaciones, resumen, pie y verificación |
| `public/vendor/materiales.js` | Modal, vista previa, checklist y filas de especificaciones |
| `controllers/MaterialController.php` | Modo modal y destinos de guardado |
| `src/scss/paginas/_materiales.scss` | Ficha, tarjetas, dropzones, tabla responsive y modal |
| `src/scss/componentes/_normativa-form.scss` | Estilos compartidos de normativa para formularios |

No hay cambios de esquema ni de rutas: la modal reutiliza `/materiales/crear`.

## Pruebas

```bash
npx gulp
php tests/run.php
php bin/idioma_cobertura.php
```

Probar alta rápida con y sin imagen, error de nombre, `Crear y completar ficha`, edición con
imagen/PDF, agregar y quitar especificaciones, normativa manual, 320/360/390/768/1440 px,
tema claro/oscuro y el guardado desde la ficha completa.
