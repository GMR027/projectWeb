# ProjectWeb · MSR — Ajustes del reporte

Referencias visuales generadas en Google Stitch (proyecto `10983077689359558577`) con el
sistema **Vanguard CivilTech** y la clave `STITCH_API_KEY` del `.env`.

| Carpeta | Pantalla | Screen ID |
|---|---|---|
| `escritorio/` | Ajustes del MSR · escritorio | `1fcceb3f6b534b16a6eb8051fa864c5b` |
| `movil/` | Ajustes del MSR · móvil (390) | `ec72749d0df44acd9546597d3559b2c8` |
| `columnas/` | Columnas del reporte · tarjeta enfocada | `e24beaa2438a4e16a909d98a0447e75e` |
| `partidas/` | Partidas · tarjeta enfocada (seleccionados vs. disponibles) | `225c0c8b7c6c4002b73dfd15e1651d9c` |

Cada carpeta conserva `code.html` (referencia de Stitch), `screen.png` (captura) y
`stitch.json`. La implementación real vive en `views/msr/formulario.php`,
`src/scss/paginas/_msr.scss` y el JS propio de la vista. No se pega el HTML de Stitch en la
aplicación ni se usan Tailwind/CDN: el diseño se adaptó a los componentes y variables del
tema existentes.

El diseño incluye:

- Cabecera con acciones «Cancelar / Guardar cambios».
- Tarjetas de Datos, Columnas y Partidas.
- Barra de grupos de columnas con controles ↑/↓ para reordenar el grupo completo.
- Tarjeta enfocada de **Columnas del reporte** con buscador, contador de visibles/ocultas,
  filas con nombre genérico, nombre personalizado, grupo, origen, color y ayuda contextual.
- Partidas reordenables con ↑/↓ y arrastre, color, contador de materiales y lista filtrable.
- **Partidas enfocadas** (`partidas/`): cabecera de cada partida clicable con botón visible
  «Editar partida», resumen de materiales seleccionados al estar contraída y acciones
  «Expandir todas / Contraer todas». Dentro, buscador + filtro «Todos · Seleccionados · Sin
  seleccionar», y dos bloques separados: «En esta partida» (tarjetas resaltadas en verde con
  check sólido y acción Quitar) y «Catálogo disponible» (tarjetas apagadas con borde punteado y
  acción + Agregar), además de «Seleccionar todos los visibles» y «Quitar selección».
- Vista previa del reporte con KPIs y barra de partidas.
- Barra de guardado fija, también en móvil.
