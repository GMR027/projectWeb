# Rediseño del selector de materiales de Submittals

La selección de materiales del paquete de submittal dejó de ser una lista larga de casillas
generada con `views/templates/lista-accesos.php`. El rediseño se apoya en la referencia de Google
Stitch del proyecto `10983077689359558577` (**ProjectWeb · Materiales y compras**, sistema
**Vanguard CivilTech** `assets/08e5d71b701d41929b84bb24f111783d`):

- Pantalla: `projects/10983077689359558577/screens/8a577fbfeeed4dcab03f6a77848e7860`
  (`design/submittals/materiales/screen.png` y `code.html`).

## Qué cambió

- **Buscador** grande por nombre, marca, modelo, referencia y especialidad; ignora acentos y
  mayúsculas y exige que coincidan todas las palabras escritas.
- **Filtros por especialidad** en chips con conteo y por **estado**: todos, seleccionados, sin
  seleccionar y no aprobados (solo administrador).
- **Tarjetas de material** en lugar de renglones de casilla: miniatura o icono, nombre legible,
  referencia en Fira Code, marca/modelo y especialidad; las seleccionadas se resaltan con el
  acento del tema y borde izquierdo. Los materiales no aprobados por normativa llevan una
  insignia `NO APROBADO`.
- **Panel de seleccionados** a la derecha (arriba en pantallas angostas): lista con botón para
  quitar cada material y «Quitar todos», contador y aviso de normativa con la casilla de
  confirmación de riesgo solo cuando hay materiales no aprobados seleccionados.
- **Acciones masivas**: «Marcar visibles» y «Quitar visibles» actúan sobre el resultado del filtro
  actual. Estado vacío con «Limpiar filtros».
- Se conserva el mismo campo `materiales[]` y la validación del servidor; no hay cambios de
  esquema ni de rutas.

## Archivos

| Archivo | Cambio |
|---|---|
| `views/submittals/_materiales-paquete.php` | Nuevo selector de materiales del paquete |
| `views/submittals/formulario.php` | Usa el selector en lugar de `lista-accesos.php` y carga el script |
| `public/vendor/submittal-materiales.js` | Búsqueda, filtros, selecciones, acciones masivas y avisos |
| `src/scss/paginas/_documentos.scss` | Estilos `.sp-mat-*` dentro de `body[data-vista^="submittals"]` |
| `views/manual/_secciones.php` | Manual de Submittals actualizado |
| `design/submittals/` | Referencia visual de Stitch |

## Pruebas

```bash
npx gulp
php tests/run.php
```

Probar con y sin materiales, con materiales no aprobados (admin), búsqueda por acento/mayúsculas,
filtros combinados, marcar/quitar visibles, quitar desde el panel, guardar y reabrir el paquete,
tema claro/oscuro y anchos 390/768/1280/1440 px.
