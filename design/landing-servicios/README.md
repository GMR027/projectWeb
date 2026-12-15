# Referencias de Stitch — Landing de servicios de administración de obra

Pantallas generadas en Google Stitch con la clave `STITCH_API_KEY` de `.env` y el sistema
**Vanguard CivilTech**. La landing vende el **servicio de administración de obra por niveles**
(no planes de software) y muestra todos los precios en MXN + IVA (16%), con facturación incluida.

- Proyecto: `projects/16849126739489043138` (**ProjectWeb · Landing 2026**)
- Sistema de diseño: `assets/8157880286616599207` (Vanguard CivilTech)
- Implementación: `views/landing/index.php`, `views/landing/_nav.php`, `views/layout-landing.php`,
  `src/scss/landing.scss` → `public/build/css/landing.css`, `public/vendor/landing.js` y
  `classes/OfertaServicios.php`. **No se pega el HTML de Stitch** en la aplicación.

| Carpeta | Pantalla | Screen ID | Tamaño |
|---|---|---|---|
| `desktop/` | Landing completa de administración de obra | `78205781404b4f9faf50e956bf5aa3f3` | 2560×11574 |
| `niveles/` | Niveles y cotizador | `24baf41502114c86b9cabd9bf7a1d302` | 2560×3718 |
| `movil/` | Landing móvil | `d54ba0affe32459b9a01876476ba69e1` | 780×12432 |

Cada carpeta conserva `screen.png` (captura), `code.html` (referencia de Stitch) y `stitch.json`.

## Oferta representada

- **Nivel 1 · Control de Programa:** $10,000 MXN/mes + IVA (16%) = $11,600 con IVA.
- **Nivel 2 · Control Operativo:** $17,900 MXN/mes + IVA (16%) = $20,764 con IVA (más elegido).
- **Nivel 3 · Administración Total:** $25,900 MXN/mes + IVA (16%) = $30,044 con IVA.
- **Nivel 4 · Portafolio:** desde $39,900 MXN/mes + IVA (16%) = $46,284 con IVA.
- **Módulos adicionales:** Abasto +$3,500, Campo +$3,500, Documentos +$2,500,
  Costos y cambios +$6,000 y Calidad y cierre +$4,000 (todos mensuales + IVA).
- **Diagnóstico de obra:** $4,900 MXN + IVA (16%) = $5,684 con IVA, acreditable al primer mes.
- Facturación incluida y sin permanencia. La plataforma ProjectWeb va incluida en el servicio.

Los textos y precios reales salen de `Classes\OfertaServicios`; las pantallas de Stitch son
solo referencia visual. Para cambiar un precio se usa `Classes\OfertaServicios` o su variable
`LANDING_*_PRECIO` documentada en `.env.example`.
