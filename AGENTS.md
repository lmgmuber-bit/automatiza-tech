# Agent Instructions

<!-- AI-MEMORY-WORKFLOW:START -->
## Multi-Agent Collaboration Workflow

Antes de trabajar, crea una rama nueva. Usa y manten actualizados `CLAUDE.md`, `AGENTS.md`, `OPENCODE.md`, `docs/AGENTS.md` y `.github/copilot-instructions.md` para que Claude, Codex, OpenCode y GitHub Copilot compartan contexto y ultimos cambios. Existe un job de sincronizacion de documentacion que actualiza/sincroniza archivos de agentes, `CLAUDE.md`, `OPENCODE.md`, `AGENTS.md` y `.github/copilot-instructions.md`; respeta ese flujo y evita duplicar informacion que el job ya mantiene. Revisa tambien `docs/`, `docs/Master`, `doc/`, `documentation/`, `wiki/` o carpetas equivalentes, porque algunos proyectos guardan su documentacion principal en `docs/Master`. Crea archivos de memoria si faltan y son utiles. Actualiza memoria y documentacion cuando cambien arquitectura, comandos, dependencias, flujos, estructura, reglas o decisiones importantes. No guardes secretos. Al terminar, resume cambios, pruebas y estado Git; no hagas merge sin permiso. Espera confirmacion del usuario para cerrar y sugiere crear PR o merge hacia `main`/`master`/`develop`/`dev` segun corresponda.

### Contexto compartido

- Boveda maestra: `C:\Users\luis_\Documents\Codex\AI-Memory-Vault`
- Protocolo global: `C:\Users\luis_\Documents\Codex\AI-Memory-Vault\30-Agent-Protocols\Multi-Agent-Workflow.md`
- Job de documentacion: `ClaudeCodexMemorySync` corre cada 60 minutos en modo seguro (`-NoOverwriteExisting`) sobre `C:\wamp64\www\automatiza-tech` y `C:\Users\luis_\Documents\Codex\AI-Memory-Vault`. Incluye `CLAUDE.md`, `AGENTS.md`, `docs/AGENTS.md`, `OPENCODE.md` y `.github/copilot-instructions.md`; crea faltantes y registra diferencias, pero no sobrescribe memorias divergentes. Cada agente sigue siendo responsable de actualizar la memoria compartida al cerrar tareas importantes.
- OpenCode: usa `AGENTS.md` como reglas principales del proyecto. `OPENCODE.md` contiene contexto especifico del flujo multiagente y queda cargado desde `opencode.json`.
- No guardar secretos, tokens, passwords, credenciales ni datos sensibles.
<!-- AI-MEMORY-WORKFLOW:END -->

<!-- AT-PROFESSIONAL-STANDARD:START -->
## Estándar profesional transversal

Todos los agentes deben aplicar `Docs/ENGINEERING_STANDARDS/PROFESSIONAL_ENGINEERING_STANDARD.md` y el gate proporcional de `Docs/ENGINEERING_STANDARDS/quality-gates.yaml`, además de las reglas específicas del proyecto. El estándar cubre ownership, flujo, arquitectura, código, testing, CI/CD, Git/PR, seguridad, observabilidad, entrega al cliente y cierre con evidencia.
<!-- AT-PROFESSIONAL-STANDARD:END -->

<!-- AT-FTP-HANDOFF:START -->
## Entrega obligatoria para FTP

Al finalizar cualquier tarea que cambie archivos desplegables, incluir siempre una lista exacta para Luis con: ruta local, destino relativo en PROD, clasificación `OBLIGATORIO` u `OPCIONAL`, orden de subida cuando importe y archivos temporales o sensibles que no deben subirse. Distinguir claramente cambios locales de cambios ya desplegados; nunca afirmar que algo está en PROD sin evidencia.
<!-- AT-FTP-HANDOFF:END -->

<!-- AT-ORCHESTRATION:START -->
## Responder con base y fundamentos (regla general, Luis 2026-09-23)

No asumir. Antes de dar una cifra, un precio, un plazo, un estado o una capacidad, verificarla con una fuente (código, base de datos, prueba, documentación o búsqueda web) y decir de dónde sale, con enlace cuando exista. "Yo creía", "creo que" o "debería" no son base. Lo que no se pueda verificar se presenta como **supuesto explícito**, con el motivo y cómo se comprobaría; nunca como hecho. Los precios que se propongan a un cliente llevan referencias de mercado con fuentes y el cálculo aplicado al caso.

## Conexiones y credenciales

Antes de decir "no tengo acceso", "no puedo conectarme a n8n" o "no tengo credenciales", **verifica**. La fuente canónica es `Docs/ORCHESTRATION/CONEXIONES-Y-CREDENCIALES.md`: trae el estado real de cada conexión (n8n, Higgsfield, Apify, Drive, budgetpixel) por agente y el comando exacto de chequeo. Asumir que algo no está disponible ya causó trabajo duplicado y respuestas equivocadas a Luis.

Las credenciales viven **fuera del repo**, en `C:\Users\luis_\OneDrive\Documentos\APIS KEy\APIS KEY.txt`. Léelas solo si las necesitas y **nunca copies un valor al repositorio, a un `.env`, a un config, a documentación ni a un log**. Si hay que armar un archivo de configuración, entrégale la plantilla a Luis y que él pegue los valores; un agente no escribe secretos.

## Orquestacion multiagente AT

- Fuente canonica: `Docs/ORCHESTRATION/README.md`.
- Claude es el orquestador principal por defecto y Codex el suplente; solo uno puede estar activo mediante un lease valido.
- Antes de ejecutar, cada agente registra clase, riesgo, incertidumbre, reversibilidad y perfil/modelo segun `Docs/ORCHESTRATION/model-routing.yaml`.
- Router de modelos (Luis, 2026-10-17): antes de ejecutar o delegar, aplicar la skill `at-router-modelos`. Los cargos at-* traen modelo y esfuerzo fijados (Claude: claude-haiku-5-5/claude-sonnet-5-5/claude-opus-5-5; Codex: gpt-6-luna/gpt-6.1-sol, `--profile profundo` para C3); subir de modelo es explícito. Mapa en `model-routing.yaml` v2; informe en `C:/Users/luis_/Documents/Codex/Shared-Tools/Router-Modelos-2026-10-17.md`. Sin proxies de terceros.
- Codex debe seguir `Docs/ORCHESTRATION/CODEX_ORCHESTRATOR.md` cuando tome el relevo.
- Claude debe seguir `Docs/ORCHESTRATION/CLAUDE_ORCHESTRATOR.md` como orquestador principal.
- Estado actual del relevo: `Docs/ORCHESTRATION/current-handoff.yaml`.
- Continuidad cruzada: `Docs/ORCHESTRATION/TASK_TAKEOVER.md`; cualquier agente puede retomar una tarea bloqueada tras reasignar ownership.
- Los chats externos no se comunican por si solos: usar tickets/ledger compartido o a Luis como puente.
- El tablero consume las fuentes canonicas; no crea una segunda verdad permanente.
- Gastos y créditos (Luis, 2026-10-21): cada vez que un agente gaste créditos o dinero de AT (una generación en Higgsfield, una recarga, una suscripción, Google Cloud, etc.), le avisa a **Balance**, el agente de finanzas (`at-balance-claude` / `at-balance-codex`). El aviso lleva qué fue, cuánto, en qué cuenta, para qué proyecto y la referencia (id de la generación, factura o pedido). Si Balance no está disponible, el agente lo registra él mismo con `C:/Users/luis_/Documents/Codex/Shared-Tools/finanzas/registrar.py`. Nunca se escriben montos reales en el repositorio, que es público. Guía: `Docs/METODO_AT/FINANZAS-BALANCE.md`.
<!-- AT-ORCHESTRATION:END -->

<!-- AT-METHOD:START -->
## Método AT y casos de uso

Para planificar, cotizar, ejecutar, entregar o retomar trabajo con clientes, leer `Docs/METODO_AT/README.md`. Las fuentes canónicas son `Docs/METODO_AT/APLICACION_DEL_METODO_AT.md` y `Docs/METODO_AT/SERVICIOS_Y_CASOS_DE_USO.md`. Para marketing, nichos y contenido de Instagram/Reels, usar `Docs/MARKETING/2026-07-22-AT-ESTUDIO-NICHOS-Y-ESTRATEGIA-REELS-INSTAGRAM.md`. Distinguir siempre capacidades actuales comprobadas de trabajo en curso y roadmap.

Demos de prototipos para prospectos (desde el 2026-09-28, `https://automatizatech.cl/demos/<rubro>/`): método en `Docs/METODO_AT/PROTOTIPOS-Y-DEMOS.md` (404 propio en `.htaccess`, React local con `window.__resources`, arreglo móvil obligatorio, advertencia sanitaria en rubros con alcohol, video de recorrido). Antes de tocar precios o reaprobar una propuesta v3, leer «Precios, reaprobación y enlaces» en `Docs/METODO_AT/PROPUESTAS-FLUJO-V3.md`. Lo propio de cada cliente vive en la bóveda (`10-Projects/<Cliente>/README.md`), nunca en este repo público.

**Propuestas comerciales: una sola plantilla (regla de Luis, 2026-09-23).** Toda propuesta de cliente se arma con la plantilla del `propuesta-renderer` (la misma estructura y controles que la propuesta de referencia; cuál es, en la bóveda privada): no se vuelve a Gamma ni se diseña una presentación nueva. Procedimiento, campos del JSON, fotos alojadas (no el CDN de Higgsfield) y el paso de **Guardar** en el panel para que el chatbot funcione: `Docs/METODO_AT/PROPUESTAS-PLANTILLA-UNICA.md`.
<!-- AT-METHOD:END -->

<!-- AT-VIDEO-RULES:START -->
## AutomatizaTech — Reglas obligatorias para videos/Reels

Estas reglas aplican a cualquier video, Reel Diario, Reel programado, comercial, Story, post audiovisual o prompt generado desde Codex/Claude/n8n para AutomatizaTech.

1. Logo AT obligatorio: usar solo el logo real de referencia de AutomatizaTech, en la esquina superior izquierda. Tamaño y opacidad (decisión de Luis del 2026-10-20, para todos los videos de AutomatizaTech; reemplaza el antiguo «máximo 4 % del ancho, opacidad 35-45 %»): 96 px de ancho en un cuadro de 1080 px (≈9 % del ancho) y 60 % de opacidad, igual que la v6 del Guion 0 aprobada por Luis. Nunca ubicarlo al centro, nunca hacerlo más grande que eso, nunca inventar un logo generico ni variar el diseno. Si la herramienta generativa no respeta el tamano o fidelidad, agregar/corregir el overlay real en post con ffmpeg.
2. Texto visible en espanol de Chile: todo texto en pantalla, interfaces, chats, emails, notificaciones, botones, calendarios, dashboards y celulares debe pedirse en espanol (Chile), nunca en ingles. Si Veo/Flow deforma texto menor, no regenerar solo por eso si la pieza es publicable; pero el prompt siempre debe pedir espanol.
3. Antes de generar o publicar, revisar prompts de video para confirmar que incluyan estas reglas. Si un prompt contradice estas reglas, corregirlo primero.
4. Cierre de los Reels (decisión de Luis del 2026-10-23, reiterada el 2026-11-13 y el 2026-11-21): **ya no se usa el `outro-at-10s.mp4` en ningún Reel ni video de AutomatizaTech.** Cada pieza termina con una escena corta propia, de unos 3 a 11 s, que lleva una pregunta para que comenten, «Escríbenos», el logo AT y dos vías: Mensaje directo y automatizatech.cl. La pregunta, la escena y el fondo cambian en cada pieza. El «Agenda tu diagnóstico gratis en automatizatech.cl» va en el texto del post, no en el video. Detalle y control de entrega en la skill `at-video-studio` (`references/control-de-entrega.md`). 🔴 El worker del Reel Diario (`N8N/reel-diario-media-worker/server.mjs`) todavía agrega ese outro por defecto: hay que quitarlo antes de reactivar el Reel Diario. El banner turquesa anterior sigue prohibido salvo instrucción expresa de Luis.
5. Log de publicaciones Reel Diario: n8n Plan B debe actualizar el CSV existente `IG-AT/Reel-Diario/Reel-Diario-Log-Publicaciones.csv` (`file_id=1NpJf8VVTiqcN5LdGFfLdi0T9qQ9iGCRw`) con update real del mismo archivo. No crear CSVs duplicados. Registrar intentos reales de publicación, fallos y rechazos QA; no registrar skips como `already_published`, `fresh_lock` o `folder_not_found`.
6. Videos de recorrido para un prospecto (no son Reels, regla de Luis del 2026-09-29): logo AT visible arriba a la izquierda y **cierre propio** que dice «Agenda tu llamada de seguimiento para aclarar dudas», nunca el `outro-at-10s.mp4` (trae «diagnóstico» grabado). Método en `Docs/METODO_AT/PROTOTIPOS-Y-DEMOS.md`.

Bloque recomendado para prompts:

```text
MANDATORY: The provided reference image is the ONLY logo for AutomatizaTech. You MUST superimpose the EXACT "AT" logo (navy blue circle, white "AT" letters, teal arrow) from the reference image in the top-left corner of the frame. The logo must be clear and sharp, about 9% of the frame width (96 px on a 1080 px wide frame), at about 60% opacity. Never invent a different logo design or a generic icon.

MANDATORY: All on-screen text, UI elements, app interfaces, phone screens, emails, notifications, and any visible written content in every video or image must be in Spanish (Chile), never in English. This applies to chat bubbles, dashboards, buttons, calendars, and any readable text shown on any screen.
```
<!-- AT-VIDEO-RULES:END -->

<!-- AT-PIPELINE:START -->
## Pirámide de contexto: resumen, detalle y superdetalle (regla de Luis, 2026-12-06)
Para gastar menos tokens, el conocimiento vive en tres niveles. **Resumen:** los `.md` de agentes (CLAUDE.md, AGENTS.md, OPENCODE.md, copilot, MEMORY.md) solo llevan reglas permanentes en 1 a 3 líneas y un índice de una línea por frente que dice dónde está el detalle; nada de fechas, ramas, respaldos ni historial (tope ~16 KB). **Detalle:** la guía del frente en el repo o la memoria del agente. **Superdetalle:** la bóveda (`AI-Memory-Vault`): historia, decisiones, evidencias y datos de clientes. Buscar primero con `graphify query` (repo o bóveda) y leer solo lo que el grafo señala. Al cerrar una tarea, escribir hacia abajo (bóveda y guía) y correr `graphify update .`. Detalle: bóveda `30-Agent-Protocols/Piramide-de-contexto.md`.

## Propuestas comerciales

Skills `at-gamma-proposal` (armar a mano con la plantilla única del `propuesta-renderer`; `at-propuesta` es alias) y `at-proposal-refiner` (validar contra la reunión real). Flujo normal: `Docs/METODO_AT/PROPUESTAS-FLUJO-V3.md`.

## Punteros de proyecto (índice corto)

El detalle de cada frente (fechas, ramas, respaldos, qué no está probado) vive en la bóveda: `C:/Users/luis_/Documents/Codex/AI-Memory-Vault/20-Shared-Memory/AT-Punteros-de-proyecto.md`. **Léelo antes de tocar un frente**; aquí queda solo dónde mirar y las trampas que muerden en silencio.

- **CumpleClick:** PROD es `https://cumpleclick.com/app/`; partir siempre de `main` y leer antes `CumpleBooth/docs/FTP-MANIFEST.md`, `MAPA-PROD-Y-REPOSITORIOS.md` y `PENDIENTES-DE-PRUEBA.md`. Los juegos viven en repos privados de `lmgmuber-bit`. 🔴 La URL `app/juego/?p=<slug>` está impresa en carteles QR: nunca cambiarla. 🔴 Trampas: las fiestas tienen columnas fijas (clave nueva = migración, y la migración va antes que el código); los juegos usan CSP `style-src 'self'` (escribir por CSSOM); el servidor no conoce `.mjs` sin su `.htaccess`; el CDN reencoda PNG para Android (`no-transform`, comparar píxeles, no md5).
- **Propuestas:** `Docs/METODO_AT/PROPUESTAS-FLUJO-V3.md` (flujo v3, panel, cierre de cliente) y `PROPUESTAS-PLANTILLA-UNICA.md`. 🔴 `functions.php` no se toca sin cotejar PROD.
- **Plan de trabajo y estado del proyecto:** `Docs/METODO_AT/PLAN-DE-TRABAJO.md` y `ESTADO-DEL-PROYECTO.md`. **Entregables:** `ENTREGABLES-NOTAS.md`. **Retomar prospectos:** `RETOMAR-PROSPECTOS.md`. **Rastro:** `PROSPECCION-RASTRO.md`.
- **WhatsApp de AT:** `Docs/METODO_AT/WHATSAPP-CITAS-Y-PORTAL.md` y `N8N/PROD/wa-plantillas-2026-09-24/README.md`. 🔴 A quien no escribió en 24 h solo se le manda una plantilla aprobada, nunca `text` ni `interactive`.
- **Instagram:** asistente de directos `Docs/METODO_AT/ASISTENTE-INSTAGRAM.md`; comentarios con palabra clave `Docs/OMNICLIENTE-IG-COMENTARIOS.md`; métricas `Docs/OMNICLIENTE-METRICAS-IG.md`. Reel Diario (Plan B n8n) detenido: 🔴 su worker todavía agrega el `outro-at-10s.mp4`, quitarlo antes de reactivarlo.
- **Portal OmniCliente:** `Docs/MASTER/06_PORTAL_OMNICLIENTE_FRONTEND.md`. 🔴 Subir los helpers `at-*.php` y `lib/at-auth-middleware.php` antes que el resto.
- **SEO técnico:** `Docs/SEO-TECNICO-AUTOMATIZATECH.md`. **Comprobantes de pago** (no son boleta ni factura): `inc/receipts-module.php`; ningún PDF del sistema dice «boleta» ni «factura».
- **Demos de prototipos:** `Docs/METODO_AT/PROTOTIPOS-Y-DEMOS.md`. **GT Baseball:** `N8N/gt-baseball/README.md` y bóveda `10-Projects/GT-Baseball/README.md`; nunca subir a mano su `index.html`. **Vitolio / MG Muebles:** `Docs/BLUEPRINTS/MG-MUEBLES-CONFIGURADOR-3D.md` (moneda CLP). **QuéCubre:** otro repo, privado (`lmgmuber-bit/quecubre`); no se trabaja aquí.
- **Seguridad y diagnóstico:** incidente `Docs/2026-08-26-INCIDENTE-SEGURIDAD-N8N-Y-REEL-DIARIO.md` (leer antes de tocar ARGOS o secretos); radiografía comercial en la bóveda, `10-Projects/2026-09-04-AT-Radiografia-Estudio-Exhaustivo.md`.

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

When the user types `/graphify`, invoke the `skill` tool with `skill: "graphify"` before doing anything else.

Rules:
- For codebase questions, first run `graphify query "<question>"` when graphify-out/graph.json exists. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- Dirty graphify-out/ files are expected after hooks or incremental updates; dirty graph files are not a reason to skip graphify. Only skip graphify if the task is about stale or incorrect graph output, or the user explicitly says not to use it.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).

<!-- AT-RETOMAR-001-LOCAL:START -->
## AT-RETOMAR-001 — referencia local

Rama `claude/retomar-prospectos-final` (PR #94, sin merge), worktree `C:/wamp64/www/automatiza-tech/.worktrees/retomar-eje`. Guía: [Retomar prospectos](Docs/METODO_AT/RETOMAR-PROSPECTOS.md). Fase 1 EN PROD desde el 2026-10-18. Fase 2 (detección automática, redacción con IA, fotos de Higgsfield y correo semanal con aprobación de Luis) **EN PROD desde el 2026-10-19 con el reloj activo**; estado del primer ciclo y pendientes en la sección «Fase 2» de la guía. Nada sale a un prospecto sin la aprobación de Luis (en dos pasos: correo y página de confirmación).
<!-- AT-RETOMAR-001-LOCAL:END -->
