# MAXTECH con contexto completo

Guía única de los dos asistentes MAXTECH. Spec: `Docs/superpowers/specs/2026-12-04-maxtech-contexto-y-sync-hostinger-design.md` (partes 2 y 3). Plan: `Docs/superpowers/plans/2026-12-05-maxtech-contexto.md`.

## Qué ve cada MAXTECH

| | MAXTECH cliente (ficha del cliente) | MAXTECH admin (wp-admin › CRM › 🤖 MAXTECH) |
|---|---|---|
| Quién | El cliente, con el enlace firmado de su ficha | Solo administradores (`manage_options`) |
| Qué sabe | Solo SU cuenta: ficha, proyectos, historial público, propuestas enviadas, contratos, plan de trabajo ya enviado, entregables y su hilo de notas, reuniones, comprobantes, más el Cerebro AT (servicios, método, planes y precios públicos) | El panorama de todo el sistema: clientes y su plan vigente, propuestas pendientes, agenda de 14 días, hitos atrasados, entregables sin responder, finanzas (gasto del mes, vencimientos), Rastro y reseñas |
| Cómo | Se arma en vivo en cada mensaje | Instantánea guardada, regenerada cada día y a pedido |
| Puede cambiar datos | No | No (solo lectura) |

Código: módulo `wp-content/themes/automatiza-tech/inc/maxtech/` (se carga desde `inc/admin-proposals.php`, con `require` defensivo) y los mu-plugins `crm-ai-completo.php` (chat del cliente y consulta admin) y `aria-agente-core.php` (el chat que usa la página MAXTECH de wp-admin).

| Archivo | Qué hace |
|---|---|
| `cliente.php` | `at_mx_datos_cliente($crm_id)`: lectores por fuente con lista blanca de campos |
| `texto.php` | `at_mx_texto()` (orden por prioridad y tope), `at_mx_cerebro()`, `at_mx_texto_cliente()` |
| `admin.php` | `at_mx_datos_admin()`, instantánea (`at_mx_snapshot*`) y la ruta REST |
| `chat.php` | Llamada a la IA, consumo, límite de uso, instantánea para el chat del admin, botón de actualizar |
| `cerebro/` | Copias de `N8N/cerebro-at/cerebro-at.md` y `planes.md` |

## Cómo se identifica al cliente

Siempre por el puente `crm_clientes.id` → fichas operativas → contratos y planes. El correo solo sirve de respaldo (propuestas, reuniones y comprobantes) y solo si ese correo identifica a **un único** cliente del CRM. Con un correo compartido entre dos fichas, esas fuentes no se muestran a ninguna.

## Lo que nunca llega al cliente

Notas internas y eventos internos del historial, borradores (propuestas, planes y contratos que el cliente aún no recibió), metadata, credenciales, precios internos, tokens, códigos o enlaces firmados, transcripciones, prompts, datos de otros clientes, Rastro, Finanzas y reseñas. Se logra con una **lista blanca**: cada lector pide solo las columnas permitidas. Texto libre: sin etiquetas ni URLs (se reemplazan por «(enlace)») y sin corchetes.

## Tamaño del contexto

Tope de 60.000 caracteres (el chat del cliente reserva 2.000 para sus reglas). Si no cabe, se recorta por prioridad (lo vigente primero), sin partir un carácter UTF-8, y el texto avisa qué se recortó.

## Instantánea del admin

- Se guarda en la opción `at_mx_snapshot` (sin autoload) con su fecha.
- **Regenera:** el flujo n8n diario 06:15 (pendiente de crear) y el botón «🔄 Actualizar contexto» de la página MAXTECH.
- Si falta o tiene más de 26 h, se regenera en la propia consulta y la IA lo dice.
- El chat de wp-admin solo la usa para administradores.

### REST

`POST /wp-json/automatiza-tech/v1/maxtech/contexto/regenerar` con la cabecera `X-AT-Secret` (la misma clave que usa Finanzas: `AT_REST_SECRET`; en n8n, la credencial «AT REST Secret (header)»). Sin clave o con una equivocada responde 401. Con la clave responde `{ok, fecha, caracteres, recortado}`. Nunca se escribe la clave en el repositorio.

## IA y consumo

- Proveedor y modelo: OpenAI (`OPENAI_API_KEY` de PROD), modelo `gpt-4o`, el mismo del chat del cliente.
- Cada llamada del chat del cliente y de la consulta admin se registra en `ai_usage_log` (`request_type` = `maxtech_cliente` o `maxtech_admin`; solo las columnas que existen en esa tabla).
- Si la IA falla o no hay clave: el cliente recibe un mensaje amable sin detalles técnicos; el admin recibe las respuestas fijas de siempre.
- Límite de uso del cliente: 30 mensajes por hora por ficha.

## Cerebro AT

La fuente es `N8N/cerebro-at/` (`cerebro-at.md` y `planes.md`). `N8N/cerebro-at/sincronizar.py` los copia a `inc/maxtech/cerebro/` cada vez que corre, también en modo vista previa. Al cambiar precios, planes o servicios: editar la fuente, correr `sincronizar.py` y subir las dos copias del tema.

## Pruebas

Con un WordPress local de prueba (variable `AT_WP_LOAD` apuntando a su `wp-load.php`) y datos inventados:

```
bash tests/maxtech/correr.sh        # corre todas
php tests/maxtech/texto-test.php    # puras, sin WordPress
```

`cliente-wp-test.php` (aislamiento entre clientes y lista blanca), `texto-test.php`, `admin-wp-test.php` (instantánea y REST), `chat-cliente-wp-test.php` y `admin-chat-wp-test.php`. La llamada a OpenAI se simula siempre con el filtro `pre_at_mx_ia`; ninguna prueba usa la red.

## Cómo volver atrás

El módulo es aditivo: quitar `inc/maxtech/` hace que los mu-plugins vuelvan a su camino anterior (`function_exists`). Restaurar los respaldos de `crm-ai-completo.php` y `aria-agente-core.php` deshace los cambios de los chats.

## Ajustes de la revisión de seguridad (5-dic-2026)

- **Historial del cliente: lista blanca de tipos.** Solo salen los `tipo_evento` de la línea de tiempo pública de la ficha (`at_mx_tipos_historial_cliente()`). Un tipo nuevo no aparece hasta que se agregue a esa lista. Las notas que Luis escribe en la ficha de un cliente (`nota`) las ve ese cliente, solo en su ficha; las «Notas» de una reunión agendada no: `at_mx_sin_notas_reunion()` las quita de la descripción en el chat, los correos y la línea de tiempo pública.
- **Datos hallados solo por correo** (propuestas, reuniones y comprobantes): además de que el correo identifique a un único cliente del CRM, el nombre o la empresa del registro deben calzar (normalizados). Lo vinculado por contrato o plan se muestra siempre.
- **ARIA** (el chat de la página MAXTECH y su widget): todos sus endpoints exigen administrador, cada sesión solo la lee su dueño y el widget no se imprime a otros roles.
- **Instantánea del admin:** el texto de terceros va sin corchetes y el bloque se marca como datos, no como instrucciones.
- **Drive:** la carpeta se compara por su id (también si se guardó como enlace).
- Queda a decisión de Luis: vencimiento o invalidación del enlace de la ficha y validación de las subidas del chat del cliente.
