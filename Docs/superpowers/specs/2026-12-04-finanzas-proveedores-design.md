# Finanzas AT — pestaña «Proveedores» con detalle por proveedor (diseño corto)

Fecha: 2026-12-04 · Autor: Eje (orquestador) · Pedido y enfoque A aprobados por Luis el mismo día.
Repositorio público: este documento no lleva montos reales ni nombres de clientes.

## Por qué

Luis quiere ver en el CRM cuánto gasta en cada proveedor de infraestructura (primero Hostinger: VPS,
hosting, dominios, correo y agente IA) y, al abrir un proveedor, el detalle: cada suscripción con su
estado, renovación y decisión, sus pagos y a qué cliente o proyecto corresponde. Ese gasto debe
sumarse al gasto que ya muestra «Finanzas AT», no vivir aparte.

## Objetivos / no objetivos

- Sí: resumen por proveedor; detalle de un proveedor; suscripciones con estado y decisión; los pagos
  del proveedor suman al total de «Pagos por mes» sin duplicarse.
- No: sincronizar sola con la API de Hostinger (etapa B, después); pagar o renovar desde el CRM;
  cambiar el catálogo de «Suscripciones» existente ni su resumen proyectado.
- Anti-objetivo: que un pago quede contado dos veces, o que el CRM muestre una cifra distinta a la de
  «Pagos por mes» para el mismo mes.

## Enfoques considerados

- **A (elegido):** reusar `at_fin_movimientos` para los pagos (tipo `pago`, proveedor, categoría,
  proyecto, referencia única = id de pago del proveedor) y agregar una tabla chica para el estado de
  las suscripciones de cada proveedor. La pestaña nueva solo lee.
- B: sincronización diaria con la API de Hostinger desde n8n. Más automática; exige token de API.
  Queda como etapa siguiente, sobre la misma tabla.
- C: solo enlazar un informe estático. No suma al gasto. Descartado.

## Diseño

**Datos.**
- Pagos: sin tabla nueva. Cada pago del proveedor es un movimiento `pago` con `proveedor` (p. ej.
  «Hostinger»), `categoria` (vps, hosting, dominios, correo, agente-ia), `proyecto` (dueño: AT, una
  marca o un cliente), `descripcion` (servicio y recurso) y `referencia` = `<proveedor>-<id de pago>`.
  La referencia única impide duplicados. El dólar se convierte como cualquier pago (mindicador).
- Suscripciones: tabla nueva `{prefix}at_fin_suscripciones` con `proveedor`, `ref_externa` (id de
  suscripción del proveedor; único junto con proveedor), `servicio`, `recurso`, `dueno`,
  `precio_renovacion`, `moneda`, `periodo` (mensual/anual/desconocido), `estado`
  (activa/vence_pronto/en_prueba/caducada/cancelada), `renovacion_auto`, `proxima_fecha`, `decision`
  (texto libre), `actualizado_por`, `created_at`, `updated_at`. Migración por versión de esquema
  (`at_fin_schema` 1 → 2), con el mismo patrón de `at_fin_migrar()`.

**API** (`automatiza-tech/v1`, cabecera `X-AT-Secret`, igual que el resto de Finanzas):
- `POST /finanzas/suscripcion`: crea o actualiza por (`proveedor`, `ref_externa`). Valida campos y
  fechas como `at_fin_validar()`.
- `GET /finanzas/proveedores?desde=AAAA-MM`: por proveedor, total del mes actual y de los últimos 12
  meses (en pesos, desde `monto_clp`, y en la moneda original), cantidad de pagos, suscripciones
  vigentes y cuántas vencen en 15 días.

**Panel** (wp-admin › Finanzas AT):
- Cuarta pestaña **«Proveedores»**: tabla con un renglón por proveedor (este mes, 12 meses, pagos,
  suscripciones vigentes, vencen pronto) y enlace «Ver detalle».
- Detalle `?tab=proveedores&proveedor=<nombre>`: tarjetas (12 meses, este mes, vigentes, vencen
  pronto con alerta roja si alguna vence en 7 días o menos sin renovación automática), tabla de
  suscripciones con chip de estado y decisión, gasto de 12 meses por dueño, y lista de pagos.
- Los totales salen de los mismos movimientos que «Pagos por mes»: la suma de un mes en
  «Proveedores» nunca puede diferir de la de «Pagos por mes» para ese proveedor.
- Solo lectura; íconos Phosphor no aplican en wp-admin (se usan dashicons como el resto del módulo).

**Carga inicial y mantenimiento** (fuera del repo, en `Shared-Tools/finanzas/`):
- Script de carga que lee los datos de hPanel (suscripciones e historial de pagos) y los manda por la
  API, primero en seco. Antes de cargar, coteja si Balance ya registró pagos de Hostinger para no
  duplicar.
- Cada lunes el Job «Vigilancia semanal» del agente de Hostinger avisa en el buzón; Eje registra los
  pagos y cambios de estado nuevos con el mismo script.

**Nombres de proveedor.** En PROD ya hay pagos con el mismo proveedor escrito distinto (mayúsculas
y minúsculas mezcladas). La pestaña agrupa sin distinguir mayúsculas ni espacios sobrantes y muestra
el nombre más usado; no reescribe los movimientos existentes.

**Pagos ya registrados a mano.** Hay al menos un pago de Hostinger anterior cargado a mano en pesos.
La carga inicial lo coteja por fecha y monto: si corresponde a un pago del historial, no se vuelve a
cargar ese pago (se deja una nota), para no contarlo dos veces.

## Pruebas

Puras (cálculo del resumen por proveedor, estado «vence pronto», agrupación por dueño), de datos
(migración 1→2 idempotente, upsert de suscripción, unicidad), de API (401 sin clave, validaciones,
idempotencia) y de panel (la pestaña dibuja sin errores; totales iguales a «Pagos por mes»).

## Lo que decide el implementador

Nombres internos de funciones, orden de columnas y estilos, siguiendo `inc/finanzas/`.
Revisión de esquema e índices: Calibre.
