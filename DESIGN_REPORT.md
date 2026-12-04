# Reporte Final de Diseño, Tokens y Accesibilidad (`DESIGN_REPORT.md`)

**Proyecto:** Gestor Administrativo de Condominio (*Terrazas del Atlántico · Sector C*)  
**Plan de referencia:** `DESIGN_PLAN.md`

---

## 1. Resumen Ejecutivo

Se ejecutó una consolidación integral del sistema visual, arquitectura de tokens CSS, estados de interfaz (`ui-states`), tipografía financiera y accesibilidad WCAG 2.2 AA/AAA manteniendo el **100 % de los componentes propios**, sin añadir dependencias externas en `package.json` ni `composer.json`, sin reescribir `app.css` a utilidades inline de Tailwind, sin alterar la lógica Vue/API ni la compatibilidad de DomPDF.

---

## 2. Cambios por Archivo

| Archivo | Cambios Realizados |
| --- | --- |
| `resources/css/app.css` | Reorganizado en 13 secciones semánticas con **50 tokens hex/escala** en `:root` (superficies, bordes, texto claro/oscuro, marca `#183f36`, acento lima `#e7ec9d` con texto `#183f36`, estados éxito/alerta/peligro/info/neutro, elevación tintada en verde bosque, tipografía y motion). Cero hex hardcodeados fuera de `:root`. Añadidos `.skip-link`, `.skeleton-stack`/`.skeleton-card`/`.skeleton-line`, `.badge.danger`, `.amount-settled`, `.field-error`, `.text-link`, `.search-clear`, `.resident-header`/`.bank-instructions-box`, `.form-dialog[open]` con `@starting-style`, aliases legacy (`--green`, `--green-light`, `--yellow`, `--text-muted`, `--border`), breakpoints (`980px`, `760px`, `400px`) y soporte completo `@media (prefers-reduced-motion: reduce)`. |
| `resources/js/Aplicacion.vue` | Añadidos `.skip-link`, botón de cierre y soporte `Escape` + retorno de foco + bloqueo de scroll del fondo para el drawer móvil (`aria-expanded`, `aria-controls`), `role="tablist"` / `role="tab"` / `aria-selected` + navegación con flechas (`handleTabKeydown`), `role="progressbar"` en barras de flujo, limpieza de búsqueda (`.search-clear`), empty states diferenciados (sin resultados vs primera vez), skeleton en carga de usuarios (`loadingUsers`), saldo `0.00` como `.amount-settled` ("Al día"), `.badge.danger` para correos fallidos, badge amarillo ("Por activar") en usuarios pendientes, badge de solvencia en el modal de estado de cuenta y errores inline por campo (`fieldError` + `aria-invalid`). |
| `resources/js/components/DialogoFormulario.vue` | Generación de IDs únicos con `useId()` (`titleId`, `descId`), `aria-describedby` condicional, guardado y restauración del foco al elemento disparador (`previousFocus`), foco automático al primer control editable (o botón de cierre en `readonly`), cierre al hacer clic en backdrop cuando no está `busy`, scroll automático al inicio del cuerpo cuando aparece un error, `aria-busy` y `AlertCircle` en alertas. |
| `resources/js/components/PortalResidente.vue` | Añadido `.skip-link`, cabecera de marca `.resident-header`, skeleton loader inicial (`refreshing && !data`), botón `Reintentar` ante fallo de carga inicial, badge de solvencia (`Solvente` / `Saldo pendiente`), importes con `.tabular` + `.amount-due`/`.amount-credit`/`.amount-settled`, bloque `.bank-instructions-box`, alineación numérica (`class="numeric"`) en tablas de cargos y abonos, empty states enriquecidos y vista previa `.conversion-preview` en el modal de reporte. |
| `resources/js/components/AccesoCuenta.vue` | Elevado a pantalla dividida `.login-screen.account-access` con paridad visual respecto al login principal (`.login-intro` + `.login-form-panel`), icono y subtítulo contextual por flujo (activación, nueva contraseña o recuperación), alertas con iconos, validación visual en confirmación (`aria-invalid` + `.field-error`), `aria-busy` y enlace `.login-back-link`. |
| `resources/views/documents/layout.blade.php` | Sincronizados únicamente hex estáticos compatibles con DomPDF (`#183f36`, `#1c2b23`, `#536358`, `#e8f0ea`, `#edf1cd`, `#e5e9e1`, `#8f3021`), sin `var(--...)`, `display: flex` ni `display: grid`. |

---

## 3. Tokens Consolidados en `resources/css/app.css` y Contraste Verificado

Auditoría automatizada sobre **34 pares** de `:root` (`0` fallos):

- **Marca y acento**: `--color-brand: #183f36` (texto blanco `11.65:1` AAA), `--color-brand-hover: #235246` (`8.87:1` AAA), `--color-brand-active: #12312a` (`14.01:1` AAA), `--color-accent: #e7ec9d` con `--color-accent-text: #183f36` (**`9.36:1` AAA**), `--color-accent-surface: #edf1cd` con `#183f36` (**`10.02:1` AAA**).
- **Superficies y bordes**: `--color-bg-canvas: #f6f7f2`, `--color-bg-surface: #ffffff`, `--color-bg-subtle: #fafbf7`, `--color-bg-muted: #eef2ea`, `--color-border-subtle: #e5e9e1`, `--color-border-control: #7f8d81` (`3.48:1` en blanco / `3.24:1` en canvas, PASS WCAG 1.4.11).
- **Texto sobre claro**: `--color-text-primary: #1c2b23` (`14.80:1` / `13.74:1` AAA), `--color-text-secondary: #3b4d42` (`9.03:1` / `8.38:1` AAA), `--color-text-muted: #536358` (`6.38:1` / `5.92:1` AA+), `--color-text-placeholder: #637267` (`5.08:1` AA), `--color-text-link: #1c533c` (`8.93:1` AAA).
- **Texto sobre verde bosque (`#183f36`)**: `--color-on-brand: #ffffff` (`11.65:1` AAA), `--color-on-brand-secondary: #d4e2d8` (`8.69:1` AAA), `--color-on-brand-muted: #adc4b5` (`6.29:1` AA).
- **Foco**: `--color-focus-ring: #26604d` (`7.34:1` / `6.81:1` AAA UI), `--color-focus-ring-inverse: #e7ec9d` (`9.36:1` AAA UI).
- **Estados semánticos**: éxito (`#1d5635` / `#e8f3ea`, `7.57:1`), alerta/mora (`#6d5310` / `#f9f3db`, `6.52:1`), peligro/error (`#8f3021` / `#fceee9`, `7.10:1`), deuda (`#8c471b` en blanco, `6.93:1`), info (`#38522e` / `#edf2e6`, `7.64:1`), neutro (`#49564c` / `#ecefe9`, `6.65:1`).

---

## 4. Trazabilidad de Skills Aplicadas

- **`design-system`, `design-how-build-design-system`, `design-how-token-mapping`, `design-token-contrast`**: Eliminación de hex dispersos fuera de `:root`, definición de escala tipográfica/espaciado/elevación y verificación matemática de todos los pares WCAG 2.2 AA/AAA (incluyendo bordes `>= 3:1` y `#183f36` sobre `#e7ec9d`).
- **`anti-ui-slop`, `ui-ux-pro-max`, `high-end-visual-design`, `design-ux`**: Respeto de la identidad sobria verde bosque + lima sin adornos genéricos, elevación tintada en verde bosque, paridad visual de `AccesoCuenta.vue` y claridad de solvencia/estado en `PortalResidente.vue`.
- **`better-typography`**: Eliminación de `font-synthesis: none`, piso mínimo `12px` (`0.75rem`) en captions/badges/tablas, `16px` en inputs móviles (`≤760px`), line-heights sin unidad, `text-wrap: balance`/`pretty` y `tabular-nums` en todas las cifras financieras.
- **`emil-design-eng`, `design-how-make-motion`**: Transiciones por propiedad específica (`< 300ms`, sin `transition: all`), curva `--ease-out` / `--ease-drawer`, feedback táctil `scale(0.97)` en `:active`, apertura del modal desde `scale(0.96) translateY(6px)` con `@starting-style` (sin `scale(0)`) y `@media (prefers-reduced-motion: reduce)`.
- **`ui-states`**: Skeletons de carga (`PortalResidente` y tabla `Usuarios`), distinción entre búsqueda sin coincidencias y lista vacía inicial con CTA de recuperación, botón de reintento ante fallo de carga y diferenciación explícita de saldo deudor / a favor / al día (`0.00`).
- **`ui-a11y`, `better-accessibility`, `wcag-audit-patterns`, `fixing-accessibility`, `ui-review`, `design-how-ui-review`**: `.skip-link`, gestión completa de foco en `<dialog>` (`useId`, `previousFocus`, cierre backdrop, `Escape`), drawer móvil accesible (`aria-expanded`, `aria-controls`, `Escape`, retorno de foco), patrón `tablist`/`tab` con teclado, iconos decorativos con `aria-hidden="true"`, errores inline con `aria-invalid` y compatibilidad intacta de `ReportesDePago.vue`.

---

## 5. Verificación Técnica Ejecutada

| Comprobación | Resultado | Alcance / Nota |
| --- | --- | --- |
| `npm run build` (tras Fase 2 y Fase 3) | **Exitoso** | `vite v8.3.7` compiló `app-SkGAjQrm.css` (99.50 kB) y `app-jnRDRZfo.js` (189.19 kB) en 691 ms, código 0. |
| Auditoría estática Node (`app.css`, DomPDF, 4 `.vue`, `ReportesDePago.vue`) | **Exitoso** | 50 tokens hex parseados, 34 pares de contraste verificados (`0` fallos), `0` hex fuera de `:root`, `dompdfSafe: true`, `missingReportesClasses: []`, todas las banderas A11y/UX `true`. |
| `php artisan test tests/Unit --compact` | **Exitoso** | 5 tests, 12 assertions aprobadas. |
| `php artisan test tests/Feature/WorkspaceTest.php --compact` | **Fallido por entorno DB** | 6 errores `SQLSTATE[HY000] [1045] Access denied for user 'condominio_pruebas'@'localhost'` en la base `gestor_condominio_pruebas`; no se modificaron credenciales ni bases. |
| `git status --short` | **Verificado** | Solo los archivos del alcance modificados (`package.json`, `package-lock.json` y `composer.json` intactos). |
| Inspección visual / lector de pantalla en navegador | **Pendiente (manual)** | No se ejecutó navegador headless ni lector de pantalla en esta sesión. |

---

## 6. Checklist para Revisión Manual en el Navegador

1. **Desktop (`>=1280px`)**: Verificar en `Inicio`, `Comunidad`, `Anticipos`, `Pagos`, `Gastos y bancos`, `Documentos` y `Usuarios` que las cifras financieras estén alineadas en columnas y los estados (`Solvente`, `Al día`, `Por activar`, `Fallido`) se lean con nitidez.
2. **Tablet (`980px`) y Móvil (`760px`, `400px`, `320px`)**: Abrir el menú lateral en móvil, comprobar el bloqueo de scroll del fondo, el botón `X` dentro del drawer, el cierre con `Escape` y que no exista scroll horizontal fuera de `.table-scroll`.
3. **Teclado (`Tab`, `Shift+Tab`, `Flechas`, `Escape`)**:
   - Probar el enlace `Ir al contenido principal` al primer `Tab`.
   - Navegar entre pestañas en `Comunidad`, `Gastos y bancos` y `Documentos` con `ArrowLeft` / `ArrowRight` / `Home` / `End`.
   - Abrir cualquier `DialogoFormulario`, comprobar foco inicial automático, cierre por `Escape`/backdrop y retorno del foco al botón que lo abrió.
4. **Flujos de acceso y residente**: Revisar `/login`, `/acceso`, `/acceso#invitacion=...`, `/acceso#token=...` y el portal de residente (`PortalResidente.vue`) con estados vacío, cargando, error y transferencia reportada.
5. **Preferencia de movimiento y PDFs**: Activar `prefers-reduced-motion: reduce` en DevTools para confirmar ausencia de transiciones/animaciones, y descargar un aviso de cobro y estado de cuenta PDF para confirmar la nueva paleta en DomPDF.
