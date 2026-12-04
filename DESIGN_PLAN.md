# Plan Visual, Auditoría WCAG y Sistema de Diseño (`DESIGN_PLAN.md`)

**Proyecto:** Gestor Administrativo de Condominio — *Terrazas del Atlántico · Sector C*  
**Stack:** Laravel 13 + Vite 8 + Vue 3 (`Aplicacion.vue`, `DialogoFormulario.vue`, `PortalResidente.vue`, `AccesoCuenta.vue`, `ReportesDePago.vue`) + CSS semántico (`resources/css/app.css`) + DomPDF (`resources/views/documents/layout.blade.php`).  
**Skills rectoras:** `design-system`, `design-how-build-design-system`, `design-how-token-mapping`, `design-token-contrast`, `anti-ui-slop`, `ui-ux-pro-max`, `better-typography`, `better-interface`, `design-ux`, `emil-design-eng`, `ui-states`, `design-how-make-motion`, `ui-a11y`, `better-accessibility`, `wcag-audit-patterns`, `fixing-accessibility`, `ui-review`, `design-how-ui-review`.

---

## 1. Diagnóstico Actual (Auditoría de Código y Contraste)

### 1.1 Hallazgos de Tokens y Contraste WCAG 2.2
En `resources/css/app.css` solo existen 5 variables CSS en `:root` (`--green`, `--green-light`, `--yellow`, `--text-muted`, `--border`) y **~85 literales hexadecimales dispersos** fuera de `:root`. Al medir los pares actuales contra WCAG 2.2 AA (4.5:1 texto normal, 3.0:1 texto grande y bordes/componentes UI 1.4.11):

1. **Textos secundarios, etiquetas y metadatos que fallan AA 4.5:1**:
   - `--text-muted: #758078` sobre `#f6f7f2` (`3.81:1`) y sobre `#ffffff` (`4.11:1`).
   - `.eyebrow` (`#7b8978`) sobre `#f6f7f2` (`3.43:1`) y `#ffffff` (`3.69:1`).
   - `.stat-top` (`#67785f`) sobre `.stat-card.accent` (`#e9edce`: `3.94:1`).
   - `.stat-card > p` (`#8a9581`) sobre `#ffffff` (`3.14:1`) y sobre `#e9edce` (**`2.61:1` FAIL**).
   - `th` (`#8a9582` sobre `#fafbf7`: `3.02:1`), `.cell-subtext` (`#8b9682` sobre `#fff`: `3.10:1`), `.today` (`#8b9487` sobre `#fafbf7`: `3.02:1`).
   - `.workspace-footer` (`#97a08f` sobre `#f6f7f2`: **`2.52:1` FAIL**).
   - `input::placeholder` (`#a5ad9d` sobre `#fff`: **`2.32:1` FAIL**), `.form-help` (`#8a967f`: `3.11:1`), `.optional` (`#9aa58e`: **`2.58:1` FAIL**).
   - `.tabs button` inactivo (`#87927d` sobre `#f6f7f2`: `3.03:1`).
   - `.login-help` (`#9aa48e` sobre `#f6f7f2`: **`2.42:1` FAIL**) y `.login-footer` (`#739782` sobre `#183f36`: `3.59:1`).
2. **Badges y alertas con contraste insuficiente**:
   - `.badge.green` (`#66865a` sobre `#edf4e9`: `3.65:1`).
   - `.badge.yellow` (`#9b8948` sobre `#f6f2d9`: `3.07:1`).
   - `.badge.neutral` (`#8c9285` sobre `#eff0ec`: **`2.79:1` FAIL**).
   - `.alert.info` (`#647747` sobre `#eff2e5`: `4.33:1`).
   - Ausencia de `.badge.danger` para correos fallidos (`failed`) en `Aplicacion.vue`.
3. **Bordes de controles interactivos por debajo de WCAG 1.4.11 (3:1)**:
   - Inputs/selects/textareas con `#dfe5d8` sobre `#ffffff` (**`1.29:1` FAIL**).
   - Botón secundario con `#dce3d9` sobre `#ffffff` (**`1.31:1` FAIL**).
4. **Regla inviolable de marca sobre lima pálido (`#e7ec9d`)**:
   - El estado activo del sidebar (`.nav-item.active`) y el símbolo de marca (`.brand-symbol`) usan `#e7ec9d`. Se garantiza que TODO texto/icono sobre `#e7ec9d` o `#edf1cd` use verde bosque oscuro (`#183f36` / `#1c2b23`, `9.36:1`–`12.73:1` AAA) y **nunca blanco**.

### 1.2 Hallazgos Tipográficos y de Datos Financieros (`better-typography`)
- **Tamaños sub-legibles**: múltiples elementos usan `0.58rem`–`0.69rem` (~9.3px–11px), por debajo del piso mínimo de `12px` (`0.75rem`) para interfaces de trabajo.
- **`font-synthesis: none` en `:root`**: bloquea la síntesis controlada cuando la fuente del sistema carece de algún peso intermedio.
- **Tracking excesivo**: `-0.055em` / `-0.065em` en `h1` y `.stat-card > strong` comprime dígitos en `Segoe UI`.
- **Alineación numérica incompleta**: en `PortalResidente.vue`, las columnas de `Cuota`, `Pendiente`, `Tasa Bs/USD` y `Abono acreditado` carecen de `class="numeric"`, y varios totales (`.statement-summary strong`, `.bank-balance`, `.fund-card > strong`, `.period-total strong`, `.report-totals strong`) no declaran `tabular-nums`.
- **Balance en cero**: en `Aplicacion.vue` (`filteredProperties`), un inmueble con saldo `0.00` recibe `.amount-credit` (verde) en lugar de una clase neutra (`Al día`), confundiendo solvencia exacta con saldo a favor.

### 1.3 Hallazgos de Estados UI (`ui-states`) y Flujo (`design-ux`)
- **Carga sin skeleton**: `PortalResidente.vue` y la pestaña `Usuarios` de `Aplicacion.vue` muestran texto plano o tabla vacía mientras cargan, causando saltos de layout.
- **Sin diferenciación entre búsqueda vacía y lista vacía inicial**: en `Comunidad` (`Inmuebles`, `Personas`) el usuario ve un mensaje plano sin acción rápida para limpiar el filtro de búsqueda o crear el primer registro.
- **Recuperación ante error de carga**: `PortalResidente.vue` muestra alerta de error inicial sin botón directo de reintento junto al fallo.
- **Paridad visual en `AccesoCuenta.vue`**: solo renderiza un `<form>` minimalista sin el panel editorial de marca (`.login-intro`), sin subtítulo guía, sin iconos de estado ni jerarquía equivalente al login principal.
- **Compatibilidad `ReportesDePago.vue`**: usa `.payment-reports`, `.text-link`, `.badge` y `.button.secondary` dentro de celdas; `.text-link` actualmente no tiene regla CSS explícita en `app.css`.

### 1.4 Hallazgos de Accesibilidad (`ui-a11y`, `better-accessibility`, `fixing-accessibility`)
- **Modal (`DialogoFormulario.vue`)**:
  - Usa `id="dialog-title"` estático (riesgo de colisión), carece de `aria-describedby` cuando hay descripción, no restaura el foco al disparador al cerrarse, no permite cerrar haciendo clic en el backdrop cuando no está `busy`, y no desplaza el cuerpo al inicio cuando aparece un error de validación arriba.
  - `.form-dialog` sin `[open]` debe protegerse explícitamente (`.form-dialog[open]`) para no anular el estado cerrado nativo de `<dialog>`.
- **Navegación y Landmarks (`Aplicacion.vue` y `PortalResidente.vue`)**:
  - Falta enlace `Ir al contenido principal` (`.skip-link`) y `tabindex="-1"` en `<main>`.
  - El menú hamburguesa móvil carece de `aria-expanded`, `aria-controls`, cierre con tecla `Escape`, retorno de foco y bloqueo de scroll del fondo; además falta botón de cierre visible dentro del drawer en móviles.
  - `.nav-dot` usa `aria-label` sobre un `<span>` no interactivo sin rol; debe ser decorativo (`aria-hidden="true"`) acompañado de texto `.sr-only`.
  - Las pestañas (`.tabs`) en `Comunidad`, `Gastos y bancos` y `Documentos` carecen de `role="tablist"`, `role="tab"`, `aria-selected` y navegación con flechas (`ArrowLeft`/`ArrowRight`/`Home`/`End`).
  - Múltiples botones sin `type="button"` e iconos SVG sin `aria-hidden="true"`.
  - Falta asociación explícita de errores por campo (`aria-invalid="true"` + mensaje `.field-error` en línea).

---

## 2. Arquitectura de Tokens y Auditoría de Contraste (Antes → Después)

Todos los pares propuestos han sido verificados matemáticamente contra WCAG 2.2:

| Rol / Token | Valor Anterior | Token Consolidado | Nuevo Valor | Fondo Medido | Ratio Nuevo | Nivel WCAG |
| --- | --- | --- | --- | --- | --- | --- |
| Brand primario | `--green: #183f36` | `--color-brand` | `#183f36` | `#ffffff` (texto blanco) | **11.65:1** | AAA |
| Brand hover | `#285346` | `--color-brand-hover` | `#235246` | `#ffffff` (texto blanco) | **8.87:1** | AAA |
| Brand active | *(inexistente)* | `--color-brand-active` | `#12312a` | `#ffffff` (texto blanco) | **14.01:1** | AAA |
| Lima activo / acento | `--yellow: #e7ec9d` | `--color-accent` | `#e7ec9d` | `#183f36` (`--color-accent-text`) | **9.36:1** | AAA |
| Superficie KPI destacada | `#e9edce` | `--color-accent-surface` | `#edf1cd` | `#183f36` / `#3b4d42` | **10.02:1 / 7.77:1** | AAA |
| Texto principal | `#27382f` | `--color-text-primary` | `#1c2b23` | `#ffffff` / `#f6f7f2` | **14.80:1 / 13.74:1** | AAA |
| Texto secundario | `#46574b` / `#67785f` | `--color-text-secondary` | `#3b4d42` | `#ffffff` / `#f6f7f2` | **9.03:1 / 8.38:1** | AAA |
| Texto atenuado | `--text-muted: #758078` | `--color-text-muted` | `#536358` | `#fff` / `#f6f7f2` / `#edf1cd` | **6.38 / 5.92 / 5.48:1** | AA+ |
| Placeholder | `#a5ad9d` | `--color-text-placeholder` | `#637267` | `#ffffff` | **5.08:1** | AA |
| Enlace textual | `#365f49` | `--color-text-link` | `#1c533c` | `#ffffff` / `#f6f7f2` | **8.93:1 / 8.29:1** | AAA |
| Texto en sidebar (secundario) | `#b9ccbf` / `#a6beae` | `--color-on-brand-secondary` | `#d4e2d8` | `#183f36` | **8.69:1** | AAA |
| Texto en sidebar (nota/footer) | `#8eae9b` / `#739782` | `--color-on-brand-muted` | `#adc4b5` | `#183f36` | **6.29:1** | AA |
| Borde de control (UI 1.4.11) | `#dfe5d8` (1.29:1) | `--color-border-control` | `#7f8d81` | `#ffffff` / `#f6f7f2` | **3.48:1 / 3.24:1** | PASS 1.4.11 |
| Anillo de foco (claro) | `#5d8c69` | `--color-focus-ring` | `#26604d` | `#fff` / `#f6f7f2` / `#edf1cd` | **7.34 / 6.81 / 6.31:1** | AAA (UI) |
| Anillo de foco (oscuro) | `#5d8c69` (3.01:1) | `--color-focus-ring-inverse` | `#e7ec9d` | `#183f36` | **9.36:1** | AAA (UI) |
| Éxito (badge/alerta) | `#66865a` / `#527147` | `--color-success-text` / `-bg` | `#1d5635` / `#e8f3ea` | `#e8f3ea` | **7.57:1** | AAA |
| Alerta / Mora / Borrador | `#9b8948` / `#f6f2d9` | `--color-warning-text` / `-bg` | `#6d5310` / `#f9f3db` | `#f9f3db` | **6.52:1** | AA |
| Error / Rechazado / Fallido | `#995749` / `#fbede9` | `--color-danger-text` / `-bg` | `#8f3021` / `#fceee9` | `#fceee9` | **7.10:1** | AAA |
| Deuda pendiente | `#986d43` | `--color-due-text` | `#8c471b` | `#ffffff` / `#f6f7f2` | **6.93:1 / 6.43:1** | AA |
| Info | `#647747` / `#eff2e5` | `--color-info-text` / `-bg` | `#38522e` / `#edf2e6` | `#edf2e6` | **7.64:1** | AAA |
| Neutro | `#8c9285` / `#eff0ec` | `--color-neutral-text` / `-bg` | `#49564c` / `#ecefe9` | `#ecefe9` | **6.65:1** | AA |

---

## 3. Escalas de Espaciado, Tipografía, Radios, Elevación y Motion

### 3.1 Escala Tipográfica (`better-typography`)
- **Familia**: `'Segoe UI', ui-sans-serif, system-ui, sans-serif` (sin nuevas fuentes externas ni `font-synthesis: none`).
- **Escala con piso legible ($\ge 12\text{px}$)**:
  - `--text-xs: 0.75rem` (12px) — captions, `th`, `.badge`, `.eyebrow`, `.workspace-footer`.
  - `--text-sm: 0.8125rem` (13px) — labels de tabla secundaria, metadatos, botones pequeños, texto de ayuda.
  - `--text-base: 0.875rem` (14px) — cuerpo, celdas, botones, inputs en desktop (`16px` en `≤760px` para evitar auto-zoom de iOS).
  - `--text-md: 1rem` (16px) — `h2` de paneles y subtítulos.
  - `--text-lg: 1.125rem` (18px) — encabezados de diálogo y tarjetas destacadas.
  - `--text-kpi: clamp(1.375rem, 1.9vw, 1.75rem)` — cifras principales en tarjetas KPI, balances bancarios y totales.
  - `--text-display: clamp(1.625rem, 2.5vw, 2.05rem)` — `h1` del espacio de trabajo.
  - `--text-hero: clamp(2.15rem, 3.8vw, 3.6rem)` — titular editorial del login.
- **Ritmo vertical y numérico**: line-heights sin unidad (`1.12` hero, `1.2` h1, `1.35` h2/h3, `1.5` cuerpo/tablas, `1.6` párrafos de ayuda), `font-variant-numeric: tabular-nums` obligatorio en toda cifra financiera, tasa, fecha numérica alineada y conteo.

### 3.2 Escala de Espaciado (Base 4px / 8px)
- `--space-1: 4px`, `--space-2: 8px`, `--space-3: 12px`, `--space-4: 16px`, `--space-5: 20px`, `--space-6: 24px`, `--space-7: 28px`, `--space-8: 32px`, `--space-10: 40px`.

### 3.3 Radios Concéntricos y Elevación Sutil
- Radios: `--radius-xs: 4px`, `--radius-sm: 6px`, `--radius-md: 8px`, `--radius-lg: 12px`, `--radius-xl: 16px`, `--radius-pill: 9999px`.
- En contenedores con radio `--radius-lg` (`12px`) y padding de `12px–24px`, los controles internos usan `--radius-md` (`8px`) o `--radius-sm` (`6px`), evitando protuberancias visuales.
- Sombras tintadas en verde bosque (`rgba(24, 63, 54, ...)`):
  - `--shadow-xs: 0 1px 2px rgba(24, 63, 54, 0.04);`
  - `--shadow-sm: 0 2px 6px rgba(24, 63, 54, 0.06);`
  - `--shadow-md: 0 8px 24px rgba(24, 63, 54, 0.10);`
  - `--shadow-dialog: 0 24px 64px rgba(20, 45, 37, 0.24);`

### 3.4 Motion Sobrio (`emil-design-eng` + `design-how-make-motion`)
- Curvas personalizadas: `--ease-out: cubic-bezier(0.23, 1, 0.32, 1)` y `--ease-drawer: cubic-bezier(0.32, 0.72, 0, 1)`.
- Duraciones: `--duration-fast: 140ms`, `--duration-base: 200ms`, `--duration-dialog: 220ms` (siempre `< 300ms`).
- **Prohibiciones aplicadas**: cero `transition: all`, cero `scale(0)`, cero animaciones en cambios frecuentes de tabla.
- **Microinteracciones**:
  - Botones presionables: `transform: scale(0.97)` en `:active:not(:disabled)`.
  - Modales (`DialogoFormulario`): transición de entrada desde `opacity: 0; transform: scale(0.96) translateY(6px);` mediante `@starting-style`.
  - Sidebar móvil (`≤760px`): deslizamiento con `--ease-drawer` (`240ms`).
  - Reducción de movimiento: `@media (prefers-reduced-motion: reduce)` suprime transiciones, shimmer de skeletons y transformaciones.

---

## 4. Plan de Ejecución (Fases 2–5)
1. **Fase 2**: Consolidar tokens, estados, skeletons, estilos de formularios, modales (`[open]`), responsive (`980px`, `760px`, `400px`) y `prefers-reduced-motion` en `resources/css/app.css`, más sincronización de hex estáticos DomPDF en `resources/views/documents/layout.blade.php`.
2. **Fase 3**: Refinar `DialogoFormulario.vue`, `AccesoCuenta.vue`, `PortalResidente.vue` y `Aplicacion.vue` preservando 100 % de props, emits, endpoints y lógica financiera.
3. **Fase 4**: Ejecutar `npm run build`, auditoría automatizada de contraste/tokens/DomPDF/A11y en disco y pruebas unitarias disponibles.
4. **Fase 5**: Documentar resultados, trazabilidad y checklist manual en `DESIGN_REPORT.md`.
