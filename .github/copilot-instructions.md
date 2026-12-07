# GitHub Copilot Instructions

<!-- AI-MEMORY-WORKFLOW:START -->
## GitHub Copilot Instructions

Antes de sugerir cambios, usa y manten actualizados `CLAUDE.md`, `AGENTS.md`, `DEEPSEEK.md`, `docs/AGENTS.md` y `.github/copilot-instructions.md` para que Claude, Codex, DeepSeek y GitHub Copilot compartan contexto y ultimos cambios. Existe un job de sincronizacion de documentacion que actualiza/sincroniza archivos de agentes, `CLAUDE.md`, `DEEPSEEK.md` y `.github/copilot-instructions.md`; respeta ese flujo. Revisa tambien `docs/`, `docs/Master`, `doc/`, `documentation/`, `wiki/` o carpetas equivalentes. Algunos proyectos guardan documentacion principal en `docs/Master`. Si cambian arquitectura, comandos, dependencias, flujos, estructura, reglas o decisiones importantes, actualiza la memoria/documentacion correspondiente. No incluyas secretos, tokens, passwords, credenciales ni datos sensibles.

Boveda maestra: `C:\Users\luis_\Documents\Codex\AI-Memory-Vault`
<!-- AI-MEMORY-WORKFLOW:END -->

<!-- AT-PIPELINE:START -->
## Propuestas comerciales

Skills `at-gamma-proposal` (armar a mano con la plantilla única del `propuesta-renderer`; `at-propuesta` es alias) y `at-proposal-refiner` (validar contra la reunión real). Flujo normal: `Docs/METODO_AT/PROPUESTAS-FLUJO-V3.md`.

## Responder con base y fundamentos (regla general, Luis 2026-09-23)

No asumir. Antes de dar una cifra, un precio, un plazo, un estado o una capacidad, verificarla con una fuente (código, base de datos, prueba, documentación o búsqueda web) y decir de dónde sale, con enlace cuando exista. "Yo creía", "creo que" o "debería" no son base. Lo que no se pueda verificar se presenta como **supuesto explícito**, con el motivo y cómo se comprobaría; nunca como hecho. Los precios que se propongan a un cliente llevan referencias de mercado con fuentes y el cálculo aplicado al caso.

## Pirámide de contexto: resumen, detalle y superdetalle (regla de Luis, 2026-12-06)
Para gastar menos tokens, el conocimiento vive en tres niveles. **Resumen:** los `.md` de agentes (CLAUDE.md, AGENTS.md, OPENCODE.md, copilot, MEMORY.md) solo llevan reglas permanentes en 1 a 3 líneas y un índice de una línea por frente que dice dónde está el detalle; nada de fechas, ramas, respaldos ni historial (tope ~16 KB). **Detalle:** la guía del frente en el repo o la memoria del agente. **Superdetalle:** la bóveda (`AI-Memory-Vault`): historia, decisiones, evidencias y datos de clientes. Buscar primero con `graphify query` (repo o bóveda) y leer solo lo que el grafo señala. Al cerrar una tarea, escribir hacia abajo (bóveda y guía) y correr `graphify update .`. Detalle: bóveda `30-Agent-Protocols/Piramide-de-contexto.md`.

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

For any question about this repo's architecture, structure, components, or how to add/modify/find
code, your first action should be `graphify query "<question>"` when `graphify-out/graph.json`
exists. Use `graphify path "<A>" "<B>"` for relationship questions and `graphify explain "<concept>"`
for focused-concept questions. These return a scoped subgraph, usually much smaller than the full
report or raw grep output.

Triggers: "how do I…", "where is…", "what does … do", "add/modify a <component>",
"explain the architecture", or anything that depends on how files or classes relate.

If `graphify-out/wiki/index.md` exists, use it for broad navigation. Read `graphify-out/GRAPH_REPORT.md`
only for broad architecture review or when query/path/explain do not surface enough context. Only read
source files when (a) modifying/debugging specific code, (b) the graph lacks the needed detail, or
(c) the graph is missing or stale.

Type `/graphify` in Copilot Chat to build or update the graph.

<!-- AT-RETOMAR-001-LOCAL:START -->
## AT-RETOMAR-001 — referencia local

Rama `claude/retomar-prospectos-final` (PR #94, sin merge), worktree `C:/wamp64/www/automatiza-tech/.worktrees/retomar-eje`. Guía: [Retomar prospectos](../Docs/METODO_AT/RETOMAR-PROSPECTOS.md). Fase 1 EN PROD desde el 2026-10-18. Fase 2 (detección automática, redacción con IA, fotos de Higgsfield y correo semanal con aprobación de Luis) **EN PROD desde el 2026-10-19 con el reloj activo**; estado del primer ciclo y pendientes en la sección «Fase 2» de la guía. Nada sale a un prospecto sin la aprobación de Luis (en dos pasos: correo y página de confirmación).
<!-- AT-RETOMAR-001-LOCAL:END -->

## Gastos y créditos (Balance)

- Gastos y créditos (Luis, 2026-10-21): cada vez que un agente gaste créditos o dinero de AT (una generación en Higgsfield, una recarga, una suscripción, Google Cloud, etc.), le avisa a **Balance**, el agente de finanzas (`at-balance-claude` / `at-balance-codex`). El aviso lleva qué fue, cuánto, en qué cuenta, para qué proyecto y la referencia (id de la generación, factura o pedido). Si Balance no está disponible, el agente lo registra él mismo con `C:/Users/luis_/Documents/Codex/Shared-Tools/finanzas/registrar.py`. Nunca se escriben montos reales en el repositorio, que es público. Guía: `Docs/METODO_AT/FINANZAS-BALANCE.md`.
