# Finanzas AT — pestaña «Proveedores» Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`).

**Goal:** pestaña «Proveedores» en wp-admin › Finanzas AT con resumen por proveedor y detalle (suscripciones + pagos + gasto por dueño), sumando los pagos al gasto existente sin duplicar.

**Architecture:** los pagos son movimientos `pago` de `{prefix}at_fin_movimientos` (sin cambios de esquema). Tabla nueva `{prefix}at_fin_suscripciones` para el estado de las suscripciones de cada proveedor (esquema 1→2). Cálculos en funciones puras; la pestaña solo lee; dos rutas REST nuevas con `X-AT-Secret`.

**Tech Stack:** PHP 8 / WordPress (tema `automatiza-tech`, módulo `inc/finanzas/`), pruebas PHP planas como `tests/finanzas/*.php`.

**Spec:** `Docs/superpowers/specs/2026-12-04-finanzas-proveedores-design.md`

## Global Constraints

- Repositorio PÚBLICO: ni montos reales, ni nombres de clientes, ni secretos en código, pruebas o docs (datos de prueba inventados).
- Seguir el estilo de `inc/finanzas/` (prefijo `at_fin_`, tabs, comentarios en español, `$wpdb->prepare`, `esc_html`/`esc_url`).
- No cambiar el comportamiento de «Suscripciones», «Pagos por mes» ni «Cuentas», ni el catálogo `omnichannel_at_expenses`.
- Totales en pesos desde `monto_clp`; un pago con `tc_estado = pendiente` no suma (igual que «Pagos por mes») y se cuenta como pendiente.
- Proveedor normalizado: `mb_strtolower(trim(preg_replace('/\s+/', ' ', $p)))` para agrupar; se muestra el nombre original más frecuente.
- «Vence pronto»: suscripción vigente (estado no caducada/cancelada) con `proxima_fecha` entre hoy y hoy+15 días. «Alerta roja»: ≤7 días y `renovacion_auto = 0`.
- Hoy = `at_fin_hoy()` (zona de Chile). 12 meses = el mes actual y los 11 anteriores.
- La migración no puede romper el sitio si falla (mismo patrón defensivo de `at_fin_migrar()`); `cargar.php` se carga en cada petición.

## Review Focus

1. Un proveedor con pagos solo en dólares con tipo de cambio pendiente: la fila debe mostrar «pendiente», no $0 silencioso.
2. Mismo proveedor escrito distinto («HostiNger» / «Hostinger»): una sola fila.
3. Suscripción sin `proxima_fecha` o con fecha inválida: no rompe ni cuenta como «vence pronto».
4. Detalle de un proveedor inexistente o con caracteres raros en `?proveedor=`: mensaje vacío, sin error ni XSS.
5. La suma de un mes en «Proveedores» == suma de ese proveedor en «Pagos por mes».

---

### Task 1: Funciones puras de resumen

**Files:** Create `inc/finanzas/proveedores-puras.php`; Modify `inc/finanzas/cargar.php` (require); Test `tests/finanzas/proveedores-puras-test.php`.

**Produces:**
- `at_fin_prov_clave(string $proveedor): string` — normalización de la Global Constraint.
- `at_fin_prov_resumen(array $movs, string $hoy): array` — `$movs` filas de movimientos (tipo, fecha, proveedor, monto, moneda, monto_clp, tc_estado, proyecto, categoria). Solo `pago` y `recarga`. Devuelve lista ordenada por total 12m desc de `['clave','nombre','mes_clp','doce_clp','pagos','pendientes','por_moneda'=>['USD'=>x,'CLP'=>y]]` (12 meses).
- `at_fin_prov_por_dueno(array $movs, string $clave, string $hoy): array` — `[proyecto => clp]` de 12 meses ('' → 'Sin asignar').
- `at_fin_sus_estado_calc(array $sus, string $hoy): array` — agrega `vence_pronto` (bool) y `alerta` (bool) según Global Constraints.

- [ ] Escribir pruebas: normalización; agrupación de variantes; pendiente no suma pero cuenta; fuera de 12 meses no suma; consumo/ajuste no suma; vence_pronto/alerta con bordes (hoy, +15, +16, +7 sin auto, +7 con auto, fecha vacía, caducada).
- [ ] Verlas fallar; implementar; verlas pasar con `php tests/finanzas/proveedores-puras-test.php`.
- [ ] Commit.

### Task 2: Tabla de suscripciones y datos

**Files:** Modify `inc/finanzas/datos.php`; Test `tests/finanzas/proveedores-datos-wp-test.php` (mismo arnés que `datos-wp-test.php`).

**Produces:**
- `at_fin_tabla_suscripciones(): string`.
- Esquema 2 en `at_fin_migrar()`: crea `{prefix}at_fin_suscripciones` (columnas del spec; `UNIQUE KEY prov_ref (proveedor, ref_externa)`, `KEY proxima_fecha`), sin tocar las tablas de esquema 1; idempotente.
- `at_fin_suscripcion_guardar(array $d)` → `array|WP_Error` (upsert por proveedor+ref_externa; valida estado ∈ {activa, vence_pronto, en_prueba, caducada, cancelada}, periodo ∈ {mensual, anual, desconocido}, moneda ∈ {CLP, USD}, fecha válida o vacía, precio ≥ 0; devuelve `['estado'=>'creado'|'actualizado','id'=>n]`).
- `at_fin_suscripciones(?string $clave = null): array` (filtra por `at_fin_prov_clave`).
- `at_fin_movimientos_desde(string $desde_ymd): array` (pagos y recargas desde una fecha, para el resumen).

- [ ] Pruebas: migración 1→2 dos veces sin error; upsert crea y luego actualiza; validaciones rechazan valores fuera de lista; filtro por clave agrupa variantes.
- [ ] Fallar → implementar → pasar. Commit.

### Task 3: API REST

**Files:** Modify `inc/finanzas/api.php`; Test `tests/finanzas/proveedores-api-wp-test.php`.

**Produces:** `POST /finanzas/suscripcion` (→ `at_fin_suscripcion_guardar`, 201 creado / 200 actualizado / 400 validación / 401 sin clave) y `GET /finanzas/proveedores` (→ resumen de Task 1 + por proveedor `vigentes` y `vencen_pronto` de la tabla nueva).

- [ ] Pruebas de los códigos; fallar → implementar → pasar. Commit.

### Task 4: Pestaña «Proveedores» y detalle

**Files:** Modify `inc/finanzas/panel.php` (pestaña en `at_fin_panel_pestanas()`, despacho en `at_fin_panel_pagina()`), Create `inc/finanzas/panel-proveedores.php`; Test `tests/finanzas/proveedores-panel-wp-test.php`.

**Produces:**
- `at_fin_panel_proveedores(): void` — tabla por proveedor (este mes, 12 meses, pagos, pendientes, vigentes, vencen pronto) con enlace `at_fin_panel_url('proveedores', ['proveedor' => $clave])`.
- `at_fin_panel_proveedor_detalle(string $clave): void` — tarjetas (12 meses, este mes, vigentes, vencen pronto) + aviso rojo si hay `alerta`; tabla de suscripciones (servicio, recurso, dueño, renovación, estado como chip, renovación automática, próxima fecha, decisión); gasto 12m por dueño; lista de pagos 12m (fecha, descripción, proyecto, monto original, pesos o «pendiente»). Enlace «← Todos los proveedores».
- Reutilizar estilos de `at_fin_panel_estilos()`; agregar solo los chips.

- [ ] Pruebas: la pestaña aparece en la barra; ambas vistas dibujan sin avisos PHP; `?proveedor=<script>` se escapa y muestra «sin datos»; el total del mes por proveedor coincide con el de «Pagos por mes» (Review Focus 5).
- [ ] Fallar → implementar → pasar. Correr toda la suite `tests/finanzas/`. Commit.

### Task 5: Guía

**Files:** Modify `Docs/METODO_AT/FINANZAS-BALANCE.md` (sección «Proveedores»: qué muestra, cómo se cargan pagos y suscripciones por la API, referencia `<proveedor>-<id de pago>`, normalización de nombres). Sin montos reales.

- [ ] Commit.
