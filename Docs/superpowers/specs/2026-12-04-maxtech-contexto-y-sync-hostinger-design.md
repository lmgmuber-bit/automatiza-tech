# MAXTECH con contexto completo + sincronización de proveedores (diseño)

Fecha: 2026-12-04 · Autor: Eje · Pedido de Luis el mismo día. Repositorio público: sin montos reales,
nombres de clientes ni secretos.

## Por qué

1. Luis quiere que el gasto en Hostinger se mantenga al día **sin iniciar sesión**, con una tarea
   automática y un respaldo manual si algo falla.
2. Hay dos asistentes MAXTECH y ninguno tiene el contexto que Luis espera:
   - **MAXTECH cliente** (portal/ficha del cliente, `crm-ai-completo.php`, `_ajax_chat_cliente_inner`):
     IA real (OpenAI), pero solo ve datos básicos de la ficha, proyectos de la tabla antigua, las 10
     últimas interacciones y archivos de Drive. No ve propuestas, contrato, plan de trabajo, avance,
     entregables, reuniones ni pagos, ni el Cerebro AT.
   - **MAXTECH admin** (wp-admin › CRM › 🤖 MAXTECH, `procesar_consulta_agente`): no es una IA;
     responde 5 preguntas por palabras clave sobre el consumo de IA de los bots.
   Luis: «el de la ficha debe tener toda la información de ese cliente» y «uno general para mí,
   como administrador, que responda con todo el contexto actualizado».

## Objetivos / no objetivos / anti-objetivos

- Sí: MAXTECH cliente con todo lo de **ese** cliente; MAXTECH admin con IA y contexto de todo el
  sistema; contexto regenerado a diario por n8n y a pedido; suscripciones de Hostinger sincronizadas
  a diario por API y pagos registrados solos desde el buzón del agente.
- No: que MAXTECH cambie datos, envíe mensajes o pague (solo lectura); un buscador semántico (RAG)
  nuevo en esta etapa.
- Anti-objetivos: que el MAXTECH de un cliente vea datos de otro cliente o internos de AT
  (costos, márgenes, otros clientes, notas internas); que un secreto entre a un contexto; que el
  contexto quede viejo sin que nadie lo note.

## Diseño

### Parte 1 — Sincronización de proveedores (Hostinger)

- **Suscripciones, diario (n8n):** flujo «Finanzas · Sync Hostinger» con Schedule diario 06:00 (Chile):
  `GET https://developers.hostinger.com/api/billing/v1/subscriptions` con credencial Bearer de n8n
  creada por Luis → mapeo → `POST /finanzas/suscripcion` (idempotente por `ref_externa` = id de
  suscripción de Hostinger) con la credencial `AT REST Secret (header)`.
- **Pagos, semanal:** la API de Hostinger no expone historial de pagos. El Job «Vigilancia semanal»
  del agente de Hostinger agrega al buzón un mensaje con asunto `PAGOS_HOSTINGER` y el cuerpo en
  JSON `[{"id":"H_…","servicio":"…","recurso":"…","fecha":"AAAA-MM-DD","monto":0.00}]` con los pagos
  de los últimos 14 días. Un flujo n8n «Finanzas · Pagos desde el buzón» (cada lunes 09:30) toma
  esos mensajes `nuevo`, registra cada pago con `POST /finanzas/movimiento` (referencia
  `hostinger-<id>`, idempotente) y marca el mensaje `leido`.
- **Respaldo:** si el lunes no hay mensaje `PAGOS_HOSTINGER` o un registro falla, el flujo avisa
  por correo a la casilla de avisos; Eje carga a mano con `Shared-Tools/finanzas/cargar_hostinger.py`.
- Depende de la pestaña «Proveedores» (`POST /finanzas/suscripcion`), en construcción.

### Parte 2 — Contexto de MAXTECH (módulo nuevo `inc/maxtech/`)

Un solo módulo arma los contextos en texto, a partir de las tablas reales (el implementador las
ubica en el código; lista orientativa): ficha CRM, propuestas, cierre de cliente y contratos, plan
de trabajo y estado del proyecto, entregables y notas, reuniones/agenda y seguimiento, comprobantes
de pago, historial de interacciones, Rastro (prospección), reseñas, Finanzas AT (gasto del mes,
proveedores, vencimientos) y el Cerebro AT (servicios, planes y precios públicos).

- `at_mx_contexto_cliente(int $cliente_id): string` — **solo datos de ese cliente** más el Cerebro AT.
  Lista blanca de campos: nada de costos internos, márgenes, notas privadas de AT, otros clientes,
  tokens ni enlaces firmados de terceros. Se arma en vivo en cada consulta (consultas acotadas).
- `at_mx_contexto_admin(): string` — panorama completo para Luis: clientes y su estado, pipeline
  (prospectos y propuestas pendientes), agenda de los próximos 14 días, contratos y planes en curso
  con hitos atrasados, entregables sin responder, finanzas (gasto del mes, por proveedor,
  vencimientos y alertas), Rastro y reseñas pendientes.
- **Instantánea diaria:** el contexto admin se guarda en una opción (`at_mx_snapshot`) con su fecha.
  Lo regenera (a) un flujo n8n diario 06:15 con `POST /maxtech/contexto/regenerar` (`X-AT-Secret`),
  y (b) el botón «Actualizar contexto» en MAXTECH admin. Si la instantánea tiene más de 26 h,
  MAXTECH lo dice en su respuesta y se regenera en esa misma consulta.
- Límite de tamaño: si el texto pasa el tope del modelo, se resume por secciones (primero lo
  vigente: clientes activos, agenda, alertas) y se avisa qué se recortó.

### Parte 3 — Los dos asistentes

- **MAXTECH cliente:** `_ajax_chat_cliente_inner` reemplaza su contexto actual por
  `at_mx_contexto_cliente()` (conserva Drive, historial de chat, voz y TTS). Regla en el prompt:
  responder solo sobre su cuenta y los servicios públicos; derivar a Luis lo que no sepa.
- **MAXTECH admin:** `procesar_consulta_agente` pasa a IA con el contexto admin + la consulta + los
  últimos turnos de la conversación de Luis. Solo `manage_options`. Las 5 respuestas fijas actuales
  quedan como respaldo si la IA falla. Muestra la fecha de la instantánea.
- Modelo y proveedor: el mismo que ya usa MAXTECH cliente (OpenAI, `OPENAI_API_KEY` de PROD), salvo
  que la verificación muestre que no tiene saldo; en ese caso se decide con Luis. Costo por consulta
  y por regeneración se registra en la tabla de consumo de IA existente.

## Seguridad y privacidad

- Revisión de Vigía: que ningún camino deje a un cliente leer el contexto de otro ni el admin;
  que el endpoint de regeneración exija `X-AT-Secret` y responda 401 sin clave; que ningún secreto
  entre a un contexto. Toga: el envío de datos de clientes al proveedor de IA (ya ocurre hoy en
  MAXTECH cliente) se documenta en la política de privacidad cuando se publique.

## Pruebas

Contexto cliente: un cliente no ve datos de otro (prueba con dos clientes inventados); lista blanca
respetada. Contexto admin: secciones presentes con datos inventados; tope de tamaño. Endpoint:
401/200. Flujos n8n: ejecución de prueba con datos de prueba, sin tocar pagos reales.

## Orden de entrega

1. Pestaña «Proveedores» (en curso). 2. Parte 1 (sync). 3. Parte 2 + 3 (MAXTECH), con su propio plan.
