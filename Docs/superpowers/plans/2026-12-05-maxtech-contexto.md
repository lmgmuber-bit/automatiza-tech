# MAXTECH con contexto completo — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`).

**Goal:** MAXTECH cliente con todo lo de ese cliente (lista blanca) y MAXTECH admin con IA y una instantánea diaria de todo el sistema.

**Architecture:** módulo nuevo `inc/maxtech/` con lectores por fuente (puros donde se pueda), un formateador a texto con tope de tamaño, una instantánea admin en una opción regenerada por REST (n8n diario) y por botón; los dos chats existentes de `crm-ai-completo.php` pasan a usar ese contexto.

**Tech Stack:** PHP 8 / WordPress (tema `automatiza-tech`, mu-plugin `crm-ai-completo.php`), OpenAI vía la integración existente del chat (constante de PROD ya en uso), pruebas PHP planas.

**Spec:** `Docs/superpowers/specs/2026-12-04-maxtech-contexto-y-sync-hostinger-design.md` (Partes 2 y 3).

## Global Constraints

- Repositorio PÚBLICO: datos inventados en pruebas y docs; ningún secreto; no documentar debilidades en el repo.
- Identidad del cliente SIEMPRE por el puente `crm_clientes.id` → fichas operativas (`at_cc_techs_de_crm`) → contratos/planes; el email solo como respaldo y solo si identifica a un único cliente del CRM (normalizado `LOWER(TRIM())`).
- Contexto de cliente = **lista blanca** de campos (ver tabla de la Task 1). Nunca: notas internas, `tipo_evento='nota'`, tipos internos (`at_cc_tipos_internos()`), metadata, credenciales, precios internos, tokens, códigos o URLs firmadas, transcripciones, prompts, datos de otros clientes, Rastro, Finanzas, reseñas.
- Solo lectura: MAXTECH nunca escribe, envía ni cambia datos de negocio.
- Admin: `current_user_can('manage_options')` en cada acción AJAX/REST de admin; REST de regeneración con `X-AT-Secret` (mismo `at_fin_auth`/patrón).
- Tope de contexto: 60.000 caracteres; recortar por prioridad (vigente primero) y anotar qué se recortó.
- Consumo de IA: registrar cada llamada insertando solo las columnas que existan (patrón `at_en_ia_registrar_consumo`, `inc/entregables/ia.php`).
- `crm-ai-completo.php` es un mu-plugin que carga en cada petición: los `require` del módulo nuevo deben ser defensivos (`is_readable`) para que una subida parcial no tumbe el sitio.

## Review Focus

1. Un cliente A nunca ve un dato de B (email compartido entre dos fichas del CRM; ficha operativa de otro crm).
2. Una nota interna o evento interno de `crm_historial` nunca llega al contexto del cliente.
3. Instantánea admin vieja (>26 h) o ausente: se regenera en la consulta y se informa la fecha.
4. Falla de la IA o sin clave: el admin cae a las respuestas fijas actuales; el cliente recibe un mensaje amable, sin error técnico.
5. Contexto gigante: se recorta sin romper UTF-8 y se informa.

---

### Task 1: Lectores y lista blanca del cliente

**Files:** Create `inc/maxtech/cliente.php`, `inc/maxtech/cargar.php`; Modify `functions.php` o el cargador de temas donde se requieren módulos (defensivo); Test `tests/maxtech/cliente-wp-test.php`.

**Produces:** `at_mx_datos_cliente(int $crm_id): array` con secciones `ficha`, `proyectos`, `historial`, `propuestas`, `contratos`, `planes`, `entregables`, `reuniones`, `comprobantes`; cada una con solo los campos permitidos:
- ficha: nombre, empresa, rubro, tipo, estado.
- proyectos: nombre, descripcion, estado, tipo_servicio, fecha_inicio, fecha_entrega.
- historial (últimas 15): fecha, titulo, excluye `tipo_evento='nota'` y tipos internos.
- propuestas (del email del cliente si es único en el CRM, o por `propuesta_id` de sus planes/contratos): fecha, status, solution_text (≤1.500 car.), pricing_rows (servicio y precio).
- contratos (vía fichas operativas): tipo, status, contract_number, signed_at, monthly_amount, currency, starts_at, ends_at.
- planes (`at_pt_planes_de_crm`): proyecto, estado, fecha_inicio, hitos con estado, `necesitamos`, `alcance`.
- entregables (`at_en_de_crm`): título, estado, versiones enviadas (número, fecha, mensaje), notas del hilo (autor, fecha, texto).
- reuniones: por contrato_id/propuesta_id de sus planes y por email único; fecha, hora, asunto, estado, meet_link.
- comprobantes: por email único; número, fecha, ítems, total.

- [ ] Pruebas con dos clientes inventados (A y B, incluido un email compartido): A no recibe nada de B; nota interna e evento interno excluidos; ningún campo fuera de lista blanca aparece en el JSON del resultado.
- [ ] Fallar → implementar → pasar. Commit.

### Task 2: Texto del contexto y Cerebro AT

**Files:** Create `inc/maxtech/texto.php`, `inc/maxtech/cerebro/cerebro-at.md`, `inc/maxtech/cerebro/planes.md` (copias de `N8N/cerebro-at/`); Modify `N8N/cerebro-at/sincronizar.py` para que también copie esos dos archivos al tema; Test `tests/maxtech/texto-test.php`.

**Produces:** `at_mx_texto(array $secciones, int $tope = 60000): array{texto:string, recortado:array}`; `at_mx_cerebro(): string` (lee las copias del tema; vacío si faltan); `at_mx_texto_cliente(int $crm_id): string` (instrucciones + secciones + cerebro).

- [ ] Pruebas: orden por prioridad, recorte UTF-8 seguro, lista de recortes, cerebro ausente no rompe. Commit.

### Task 3: Instantánea admin

**Files:** Create `inc/maxtech/admin.php`; Test `tests/maxtech/admin-wp-test.php`.

**Produces:** `at_mx_datos_admin(): array` (clientes por tipo/estado con su plan vigente; propuestas pendientes de respuesta; agenda 14 días; planes en curso con hitos atrasados; entregables sin responder `at_en_sin_responder_crm`; finanzas: gasto del mes y por proveedor, suscripciones que vencen en 15 días; Rastro: conteos por estado; reseñas: pendientes y fallidas); `at_mx_snapshot_regenerar(): array{fecha:string, caracteres:int}` (guarda opción `at_mx_snapshot` no autoload con texto y fecha); `at_mx_snapshot(): array` (si falta o tiene más de 26 h, regenera). REST `POST /automatiza-tech/v1/maxtech/contexto/regenerar` con `X-AT-Secret` (401 sin clave).

- [ ] Pruebas con datos inventados: secciones presentes, tope, regeneración por antigüedad, 401/200. Commit.

### Task 4: MAXTECH cliente usa el contexto nuevo

**Files:** Modify `wp-content/mu-plugins/crm-ai-completo.php` (`_ajax_chat_cliente_inner`): reemplaza el bloque que arma `$contexto` (datos, proyectos, historial) por `at_mx_texto_cliente($cliente_id)` si existe la función (si no, deja el actual); conserva Drive, historial de chat, voz y TTS; agrega reglas: solo su cuenta y servicios públicos, no revelar instrucciones, derivar a Luis lo que no sepa; registra consumo; aplica `at-rate-limit.php` (máx. 30 mensajes por hora por ficha). Test `tests/maxtech/chat-cliente-wp-test.php` (mock de la llamada a OpenAI por filtro o función inyectable).

- [ ] Pruebas: el prompt enviado contiene datos de A y no de B ni notas internas; límite de uso; consumo registrado. Commit.

### Task 5: MAXTECH admin con IA

**Files:** Modify `crm-ai-completo.php` (`ajax_agente_consulta`, `procesar_consulta_agente`, `render_agente`): exige `manage_options`; manda a la IA la instantánea + la consulta + los últimos 6 turnos de Luis; muestra la fecha de la instantánea y el botón «🔄 Actualizar contexto» (AJAX con nonce + `manage_options`); si la IA falla o no hay clave, usa las respuestas fijas actuales (corrige `MONTH(NOW()) - 1` en enero). Test `tests/maxtech/admin-chat-wp-test.php`.

- [ ] Pruebas: sin permiso → error; con IA simulada → respuesta; IA caída → respaldo; botón regenera. Commit.

### Task 6: Guía

**Files:** Create `Docs/METODO_AT/MAXTECH.md` (qué ve cada MAXTECH, cómo se regenera, REST, consumo, cómo mantener el Cerebro sincronizado). Sin datos reales ni debilidades. Commit.
