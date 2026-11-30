# Panel CumpleClick responsivo y pestaña «Eventos» — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Un solo menú y encabezado para todo el panel, tarjeta de fiesta corta con «Más», reglas comunes de tamaño, y los eventos en su propia pestaña «Eventos» con tres tipos.

**Architecture:** PHP sin framework servido tal cual. Tres piezas nuevas incluidas por cada página (`_iconos.php`, `_marco.php`, `_fiestas.php`) más un `marco.js` estático; la lógica que decide qué se dibuja vive en funciones puras que reciben el usuario y los datos, para probarse por CLI sin sesión. El CSS nuevo va en un bloque al final de `admin/_style.css.php`. La parte de Eventos agrega una columna a `cc_ferias` y ajusta `lib.ferias.php`.

**Tech Stack:** PHP 8 (PDO MySQL en PROD, SQLite en pruebas), CSS y JavaScript sin dependencias, Phosphor 2.1.1 como SVG en línea generado desde `@phosphor-icons/core@2.1.1`, pruebas PHP por CLI y HTTP (`tests/backend/`), medición con puppeteer-core.

**Spec:** `Docs/superpowers/specs/2026-11-29-cumpleclick-panel-responsivo-eventos-design.md` (leerla entera antes de cualquier tarea). Ticket: `Docs/ORCHESTRATION/AT-CUMPLECLICK-029.yaml`. Diagnóstico: `CumpleBooth/docs/AUDITORIA-RESPONSIVA-ADMIN-2026-11-29.md`.

Todas las rutas son relativas a `CumpleBooth/` salvo que empiecen por `Docs/`. Los comandos se corren desde `CumpleBooth/`.

## Global Constraints

- No cambian permisos, sesiones, CSRF ni `admin/_acceso.php` salvo borrar `admin_nav()` en la Tarea B4, cuando ya ninguna página la llame. Ningún rol gana ni pierde una opción.
- No cambia ninguna URL del panel ni pública. `ferias.php`, la clave de módulo `ferias` y las tablas `cc_ferias` / `cc_feria_fotos` conservan su nombre.
- Fuera de alcance: `invitacion.php`, `galeria.php`, álbum público, `subir.php`, kiosco (`src/`), `feria.html`, `feria-api.php`, `sitio/`.
- Parte A no toca `admin/ferias.php`, `admin/album.php`, `lib.ferias.php`, `lib.php` ni `data/themes.json`.
- Íconos: solo Phosphor 2.1.1 por `admin_icono()`. Decorativo con `aria-hidden="true"`; botón de solo ícono con `aria-label`.
- Cortes de ancho: solo `768px` y `1100px`. Menú fijo de `212px` (tablet) y `240px` (computador); barra del celular de `56px`.
- Campos a `16px` mínimo; controles de `44px` de alto mínimo; ningún texto bajo `12px`; foco visible de `2px` `--primary`.
- Colores y radios: los tokens que ya define `admin/_style.css.php`. Tipografía Baloo 2.
- `admin/_style.css.php` y cualquier `.js` que se incluya con `require` no pueden contener una etiqueta de apertura de PHP ni `</style>`.
- Títulos de pestaña: `CumpleClick Admin · <página>`. La cadena `CumpleBooth` no aparece en ningún `<title>` de `public/admin/`.
- Español de Chile en todo texto visible. Ningún nombre real de clientes, niños o jardines en código, pruebas o documentos.
- Migración antes que código. Nada se despliega ni se mezcla sin el OK de Luis. Sin `git stash`.
- Antes de leer o buscar en el código: `graphify query "<pregunta>"` desde la raíz del worktree. Al terminar cada tarea con código: `graphify update .`.

## Review Focus

1. **Operador sin módulos ni fiestas asignadas:** el menú muestra solo «Fiestas», no dibuja bloques vacíos y la página no emite avisos de PHP. → prueba en Tarea A2.
2. **Fiesta cuya temática ya no existe en `themes.json`:** la tarjeta se dibuja con el slug como nombre y el color por defecto `#7C3AED`, y su «Más» abre. → prueba en Tarea A5.
3. **`?tipo=` y `?q=` hostiles** (`tipo[]=x`, 500 caracteres, `%`, `_`, `<script>`): se tratan como «Todas» o como texto literal, escapados, sin avisos. → prueba en Tareas A5 y B4.
4. **Nombre de fiesta con comillas, HTML, emoji o 160 caracteres:** sale escapado, se parte en líneas sin desbordar a 360 px y el `id` de su `<dialog>` sigue siendo válido (se arma con el slug, nunca con el nombre). → prueba en Tarea A5 y medición en A7.
5. **Evento con `tipo` desconocido en la base, o con una temática de baby shower guardada como mundo:** se lee como `feria`; el mundo no se ofrece; el formulario no falla al guardar. → prueba en Tareas B1 y B2, y verificación en PROD en B5.

---

# Parte A — marco, tarjeta y reglas (PR propio; puede empezar ya)

### Task A1: Íconos Phosphor (`admin_icono`)

**Cargo:** Lienzo.

**Files:**
- Create: `scripts/generar-iconos-admin.mjs`, `public/admin/_iconos.php` (generado), `tests/backend/admin-iconos.php`
- Modify: `package.json`, `package-lock.json` (devDependency `@phosphor-icons/core` en versión exacta `2.1.1`)

**Interfaces:**
- Produces: `const ADMIN_ICONOS` (`nombre => '<path …/>'`, contenido interior del SVG regular de Phosphor) y
  `admin_icono(string $nombre, int $tam = 20, string $etiqueta = ''): string`.
  Salida: `<svg class="ico" viewBox="0 0 256 256" width="$tam" height="$tam" fill="currentColor" …>`; sin etiqueta `aria-hidden="true" focusable="false"`; con etiqueta `role="img" aria-label="…"` escapada. Nombre desconocido: `''` y `error_log`.
- Lista cerrada de nombres (el generador falla si falta alguno en el paquete): `confetti, tent, calendar-dots, tray, palette, chat-circle-dots, megaphone, seal-check, chart-line-up, tag, users-three, gear-six, user-circle, sign-out, list, x, dots-three, pencil-simple, images, qr-code, game-controller, book-open, envelope-simple, signature, power, star, user-plus, receipt, copy, arrow-square-out, copy-simple, trash, graduation-cap, buildings, plus, check, warning, arrow-left, magnifying-glass, download-simple, lock, link, caret-right`.

- [ ] **Step 1: Prueba que falla.** `tests/backend/admin-iconos.php` (CLI, `require public/admin/_iconos.php`): cada nombre de la lista devuelve una cadena que empieza por `<svg` y contiene `viewBox="0 0 256 256"`; `admin_icono('trash')` contiene `aria-hidden="true"` y no `role=`; `admin_icono('trash', 24, 'Eliminar "x"')` contiene `role="img"`, `width="24"` y `aria-label="Eliminar &quot;x&quot;"`; `admin_icono('no-existe') === ''`; el archivo no contiene `<?` después de la primera línea.
- [ ] **Step 2:** `php tests/backend/admin-iconos.php` → falla (archivo inexistente).
- [ ] **Step 3:** `npm install --save-dev --save-exact @phosphor-icons/core@2.1.1`; escribir el generador (lee `node_modules/@phosphor-icons/core/assets/regular/<nombre>.svg`, extrae el interior del `<svg>`, escribe `_iconos.php` con cabecera «GENERADO: no editar a mano» y la función) y correrlo con `node scripts/generar-iconos-admin.mjs`. Si un nombre no existe en 2.1.1, elegir el equivalente más cercano del paquete, cambiarlo en esta lista y en la spec, y anotarlo en el reporte.
- [ ] **Step 4:** `php tests/backend/admin-iconos.php` → pasa. `php -l public/admin/_iconos.php` limpio.
- [ ] **Step 5:** Commit `feat(cumpleclick): íconos Phosphor 2.1.1 para el panel (AT-CUMPLECLICK-029)`.

### Task A2: Marco común (menú y encabezado)

**Cargo:** Lienzo. Vigía revisa el filtrado por rol.

**Files:**
- Create: `public/admin/_marco.php`, `public/admin/marco.js`, `tests/backend/admin-marco.php`
- Modify: `public/admin/_style.css.php` (bloque nuevo al final: `/* ── Marco 2026-11 ── */`)

**Interfaces:**
- Consumes: `admin_icono()` (A1); `cb_admin_usuario_puede(array $usuario, string $modulo, ?string $slug = null): bool` de `lib.admin-usuarios.php`.
- Produces:
  - `admin_menu(array $usuario, int $solicitudesNuevas = 0): array` → lista de bloques `['titulo' => string, 'opciones' => [['clave','texto','href','icono','contador'], …]]`, según la tabla 4.2 de la spec. Bloques sin opciones no se devuelven.
  - `admin_marco_abrir(string $activa, string $titulo, array $op = []): string` — `$op['subtitulo']` (texto) y `$op['acciones']` (HTML ya escapado que va a la derecha del título). Abre `<div class="marco">`, barra, `<nav id="marco-menu">` y `<main class="marco-contenido">`. Lee el usuario de `admin_usuario_actual()` y cuenta las solicitudes nuevas como lo hace hoy `admin_nav()`.
  - `admin_marco_cerrar(): string` — cierra `main` y `div` y agrega `<script src="marco.js?v=<filemtime>" defer>`.
  - `admin_titulo_pestana(string $pagina): string` → `'CumpleClick Admin · ' . $pagina` (`'CumpleClick Admin'` si viene vacío).
  - En `marco.js`: cualquier `[data-abre="<id>"]` abre ese elemento (`<nav>`: alterna clase `abierto` y `aria-expanded`; `<dialog>`: `showModal()`); `[data-cierra]` lo cierra; Escape y clic en el fondo cierran; el foco vuelve al botón que abrió.

- [ ] **Step 1: Prueba que falla.** `tests/backend/admin-marco.php` (CLI, con `_aislamiento-local.php`, sin sesión) arma tres usuarios y compara las claves que devuelve `admin_menu()`:
  - super → `fiestas, ferias, agenda, leads | temas, mensajes, marketing, marca | finanzas, planes, usuarios, ajustes`; con `admin_menu($super, 3)` la opción `leads` trae `contador === 3`.
  - operador con `modulos = ['fotos','agenda','mensajes','marketing']` y `fiestas = ['qa-evento']` → `fiestas, agenda | mensajes`, y el `href` de `mensajes` es `mensajes.php?p=qa-evento`. No aparece `marketing`.
  - operador con `modulos = []` y `fiestas = []` → un solo bloque con solo `fiestas` (Review Focus 1).
  - operador con `modulos = ['ferias']` → `fiestas, ferias`.
  - `admin_titulo_pestana('Agenda') === 'CumpleClick Admin · Agenda'`.
- [ ] **Step 2:** `php tests/backend/admin-marco.php` → falla.
- [ ] **Step 3:** Implementar `_marco.php`, `marco.js` y el CSS del marco según la sección 4 de la spec (tres anchos; menú desplegado sin la clase `js`; `prefers-reduced-motion`; pie del menú con «Mi perfil» y «Salir» por POST `action=logout` a `index.php` con el campo CSRF de la página).
- [ ] **Step 4:** `php tests/backend/admin-marco.php` → pasa. `php -l` limpio en los dos PHP.
- [ ] **Step 5:** Commit `feat(cumpleclick): marco común del panel con menú por bloques`.

### Task A3: Reglas comunes de tamaño

**Cargo:** Lienzo.

**Files:**
- Modify: `public/admin/_style.css.php`

- [ ] **Step 1:** Agregar el bloque `/* ── Reglas de tamaño 2026-11 ── */` con la sección 7 de la spec: `input, select, textarea { font-size: max(16px, 1rem) }`; alto mínimo `44px` para `.btn`, `.tab`, `.filtro`, `input:not([type=checkbox]):not([type=radio])`, `select`, `input[type=file]::file-selector-button`; casillas con zona de toque de 44 px; `:focus-visible` de 2 px; piso de `12px` en `.small`, `.muted.small`, `.badge`, `.chip`.
- [ ] **Step 2:** Reescribir las diez reglas `@media` del archivo a los dos cortes (`max-width: 767px`, `min-width: 768px`, `min-width: 1100px`). Una regla que necesite otro corte se queda con un comentario que diga qué componente se rompe y a qué ancho se midió.
- [ ] **Step 3:** `grep -n "@media" public/admin/_style.css.php` → solo aparecen 767, 768 y 1100, `prefers-reduced-motion` y las excepciones comentadas. `php tests/backend/lint.php` pasa.
- [ ] **Step 4:** Commit `style(cumpleclick): tamaños comunes y dos cortes de ancho en el panel`.

### Task A4: Llevar las páginas al marco

**Cargo:** Lienzo. Tres subtareas independientes entre sí (pueden ir en paralelo; cada una con su commit).

**Files (Modify):**
- **A4a:** `public/admin/index.php` (vistas `fiestas`, `temas`, `tema` y el formulario de nueva/editar).
- **A4b:** `public/admin/aceptaciones.php`, `agenda.php`, `ajustes.php`, `comprobante.php`, `contenido.php`, `finanzas.php`, `mensajes.php`, `perfil.php`, `planes.php`, `usuarios.php`.
- **A4c:** `public/admin/leads.php`, `marca.php`, `invitations.php`, `event-profile.php`, `recuperar.php` (solo título). `admin_nav()` de `_acceso.php` **no** se borra en la parte A: `ferias.php` la sigue llamando hasta B4.
- Create: `tests/backend/admin-marco-http.php`

**Interfaces:**
- Consumes: `admin_marco_abrir()`, `admin_marco_cerrar()`, `admin_titulo_pestana()`, `admin_icono()`.

Por cada página, la misma operación:
1. `require __DIR__ . '/_iconos.php'; require __DIR__ . '/_marco.php';` después de `_acceso.php`.
2. Reemplazar `<div class="wrap…"><header class="topbar">…</header>` + `admin_nav(…)` + `<main>` por `admin_marco_abrir(<clave>, <título>, [...])`, y el cierre por `admin_marco_cerrar()`. Los botones propios del encabezado (por ejemplo «Nueva fiesta», los KPI de Fiestas) pasan a `$op['acciones']` o al inicio del contenido. «Volver a fiestas» desaparece: el menú lo reemplaza.
3. `<title><?= h(admin_titulo_pestana('<página>')) ?></title>` en la vista autenticada; en el login viejo de la misma página, cambiar `CumpleBooth` por `CumpleClick`.
4. Cambiar cada `admin_icon('x')` por `admin_icono('<nombre Phosphor>')` y borrar la `function admin_icon(` de la página. Equivalencias: `party→confetti`, `palette→palette`, `copy→copy`, `chart→chart-line-up`, `external→arrow-square-out`, `logout→sign-out`, `check→check`, `warn→warning`, `lock→lock`, `download→download-simple`, `link→link`, `sign→signature`, `chat→chat-circle-dots`, `edit→pencil-simple`, `gallery→images`, `trash→trash`, `duplicate→copy-simple`, `plus→plus`, `back→arrow-left`. Un nombre viejo que no esté aquí: elegir el Phosphor que diga lo mismo y agregarlo a la lista de A1.
5. Llevar las reglas `@media` propias de la página a los dos cortes, igual que en A3.
6. Claves activas: `aceptaciones`, `comprobante`, `invitations`, `event-profile` → `fiestas`; `leads` → `leads`; `marca` → `marca`; `perfil` → `''`; el resto, la que ya pasan a `admin_nav()`. `perfil.php` con contraseña temporal pendiente no dibuja el menú (hoy tampoco).

- [ ] **Step 1: Prueba que falla.** `tests/backend/admin-marco-http.php`, con el mismo arranque de `backoffice-http.php` (servidor `php -S`, SQLite, clave efímera). Entra con la clave maestra y, para cada página de A4a–A4c (con `?party=qa-evento` o `?p=qa-evento` donde haga falta), comprueba: HTTP 200; el HTML contiene `id="marco-menu"` una sola vez; no contiene `class="tabs"`, `Volver a fiestas` ni `CumpleBooth`; el `<title>` empieza por `CumpleClick Admin`; la opción activa esperada lleva `aria-current="page"`. Luego crea un operador con `modulos = ['fotos']` y la fiesta `qa-evento`, entra con él y comprueba que `index.php` muestra en el menú solo «Fiestas» y que `finanzas.php` responde 403.
- [ ] **Step 2:** `php tests/backend/admin-marco-http.php` → falla.
- [ ] **Step 3:** Migrar A4a, A4b y A4c.
- [ ] **Step 4:** `php tests/backend/admin-marco-http.php` → pasa. `grep -rn "function admin_icon(\|admin_nav(\|CumpleBooth" public/admin/*.php` → solo quedan coincidencias en `ferias.php`, `album.php` y la definición de `admin_nav()` en `_acceso.php` (se resuelven en B4). `php tests/backend/backoffice-http.php`, `agenda-http.php`, `ferias-http.php` y `npm test` siguen pasando.
- [ ] **Step 5:** Un commit por subtarea: `refactor(cumpleclick): <páginas> usan el marco común`.

### Task A5: Tarjeta de fiesta, «Más», filtros y buscador

**Cargo:** Lienzo (pantalla) con Forja (funciones puras).

**Files:**
- Create: `public/admin/_fiestas.php`, `tests/backend/admin-fiestas.php`
- Modify: `public/admin/index.php` (bloque de la lista, hoy líneas 1790–1940, y su `<script>` de `data-copy`/`data-confirm`), `public/admin/_style.css.php`, `tests/backend/admin-marco-http.php`

**Interfaces:**
- Produces (en `_fiestas.php`, sin dependencias de sesión):
  - `admin_fiestas_filtrar(array $parties, string $tipo, string $q, string $hoy): array` — `$tipo` ∈ `todas|cumple|baby|adultos|terminadas` (otro valor = `todas`); `$hoy` en `Y-m-d`; conserva claves y orden. `cumple`/`baby`/`adultos` = `event_type` `child_birthday`/`baby_shower`/`adult_birthday` y fecha vacía o ≥ `$hoy`; `terminadas` = fecha < `$hoy`; `$q` busca sin distinguir mayúsculas ni tildes en `admin_label` y `birthday_person_name`.
  - `admin_fiesta_acciones(array $permisos): array` — `$permisos` es un mapa `clave => bool` con las claves `editar, galeria, carteles, mensajes, juegos, album, invitaciones, aceptacion, perfil, invitados, comprobante, duplicar, eliminar, borrar_fotos, juegos_interruptor`. Devuelve `['visibles' => [hasta 3 claves en el orden editar, galeria, carteles, mensajes, juegos, album], 'grupos' => ['antes' => […], 'durante' => […], 'despues' => […], 'ficha' => […]]]` según la tabla 5.3; `copiar` y `abrir` van siempre en `ficha`; una clave visible no se repite en su grupo; grupos vacíos no se devuelven.
  - `admin_fecha_corta(string $ymd): string` → `'13 sep 2026'`; cadena vacía o inválida → `'Sin fecha'`.
- En `index.php`: `$tipo = is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : 'todas'`; `$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : ''`; `$hoy` con `America/Santiago`. Cada tarjeta dibuja su `<dialog class="hoja" id="mas-<slug>">` con los mismos enlaces y formularios POST de hoy (mismos `action`, campos y `data-confirm`).

- [ ] **Step 1: Prueba que falla.** `tests/backend/admin-fiestas.php` (CLI):
  - `admin_fiesta_acciones` con todo en `true` → `visibles === ['editar','galeria','carteles']`; `grupos['antes'] === ['invitaciones','mensajes','aceptacion']`; `grupos['durante'] === ['juegos','juegos_interruptor','perfil','invitados']`; `grupos['despues'] === ['album','comprobante']`; `grupos['ficha'] === ['copiar','abrir','duplicar','borrar_fotos','eliminar']`.
  - Operador con solo `galeria`, `borrar_fotos`, `mensajes`, `juegos`, `juegos_interruptor` → `visibles === ['galeria','mensajes','juegos']`; `grupos` no trae `antes` ni `despues`; `durante === ['juegos_interruptor']`; `ficha === ['copiar','abrir','borrar_fotos']`.
  - Todo en `false` → `visibles === []` y `grupos === ['ficha' => ['copiar','abrir']]`.
  - `admin_fiestas_filtrar` con seis fiestas de ejemplo (dos `child_birthday` una futura y una pasada, una `baby_shower` futura, una `adult_birthday` sin fecha, una con `event_type` vacío futura, una con nombre «Ñandú Ríos»): `todas` → 6; `cumple` → 2 (la futura y la de tipo vacío); `baby` → 1; `adultos` → 1; `terminadas` → 1; `tipo = 'x'` → 6; `q = 'nandu'` → 1; `q = '%'` → 0; `q = '<script>'` → 0.
  - `admin_fecha_corta('2026-09-13') === '13 sep 2026'`; `admin_fecha_corta('') === 'Sin fecha'`.
- [ ] **Step 2:** `php tests/backend/admin-fiestas.php` → falla.
- [ ] **Step 3:** Implementar `_fiestas.php`.
- [ ] **Step 4:** `php tests/backend/admin-fiestas.php` → pasa.
- [ ] **Step 5: Prueba HTTP que falla.** En `admin-marco-http.php` agregar: una fiesta `qa-rara` con `theme_slug = 'no-existe'` y `admin_label` de 160 caracteres con `<b>"comillas"</b>` y un emoji. Comprobar con la clave maestra: `index.php` responde 200; contiene `id="mas-qa-rara"` y `id="mas-qa-evento"`; el nombre sale escapado (`&lt;b&gt;`); no aparece el texto `slug:`; cada tarjeta tiene como máximo cuatro botones dentro de `.fiesta-acciones`; `index.php?tipo[]=x&q=` + 500 caracteres responde 200 sin `Warning` ni `Notice`; `index.php?tipo=terminadas` no lista `qa-evento` si su fecha es futura. Con el operador de A4: su tarjeta no contiene `action=editar`, `comprobante.php`, `aceptaciones.php`, `invitations.php` ni `value="eliminar"`.
- [ ] **Step 6:** Reemplazar el bloque de la lista en `index.php` por la tarjeta corta, la fila de filtros (enlaces `?tipo=`), el buscador (`<form method="get">` con `q` y `tipo`) y los `<dialog>`; mover el `<script>` de `data-copy`/`data-confirm` para que siga funcionando dentro de los diálogos. CSS de `.fiesta`, `.fiesta-acciones`, `.filtros`, `.hoja` (hoja desde abajo bajo 768 px; cuadro centrado de 420 px desde 768 px) y la grilla `repeat(auto-fill, minmax(320px, 1fr))`.
- [ ] **Step 7:** `php tests/backend/admin-marco-http.php`, `backoffice-http.php` y `backoffice-ui.cjs` (si `CC_QA_CHROME` está definido) → pasan; si una prueba vieja buscaba un botón por su posición en la tarjeta, se ajusta el selector, no el comportamiento.
- [ ] **Step 8:** Commit `feat(cumpleclick): tarjeta de fiesta corta con «Más», filtros y buscador`.

### Task A6: Arreglos puntuales

**Cargo:** Lienzo.

**Files:**
- Modify: `public/admin/index.php` (aviso de límites del servidor en la vista `temas`), `public/admin/event-profile.php` y/o `public/admin/_style.css.php` (`.profile-savebar`)

- [ ] **Step 1:** Temáticas: el aviso de límites del servidor pasa a una sola columna bajo 768 px.
- [ ] **Step 2:** Perfil del protagonista: el formulario reserva abajo el alto de `.profile-savebar` (`padding-bottom` igual a su alto más 16 px) para que «Guardar» no tape la etiqueta «Tipo de evento».
- [ ] **Step 3:** Verificar los dos a 360 px con la medición de A7 (capturas antes y después en la carpeta de evidencias).
- [ ] **Step 4:** Commit `fix(cumpleclick): aviso de límites en Temáticas y barra de guardar del Perfil`.

### Task A7: Medición, documentación y PR de la parte A

**Cargo:** Centinela (medición), Vigía (revisión por rol), Contralor (trazabilidad y revisión B).

**Files:**
- Create: `tests/backend/panel-responsivo.cjs` (a partir del script de la auditoría, que hoy vive fuera del repo), `tests/backend/seed-panel-responsivo.php`
- Modify: `docs/AUDITORIA-RESPONSIVA-ADMIN-2026-11-29.md` (tabla «después»), `docs/FTP-MANIFEST.md`, `Docs/ORCHESTRATION/AT-CUMPLECLICK-029.yaml`, `CLAUDE.md` raíz (un puntero)

- [ ] **Step 1:** `panel-responsivo.cjs` levanta el panel como `backoffice-ui.cjs` (rutas por `CC_QA_PHP`, `CC_QA_CHROME`, `CC_QA_OUT`; clave efímera; SQLite; 8 fiestas de ejemplo con nombres inventados), recorre las pantallas del panel a 360, 390, 768, 1024 y 1280 px y **falla** si: hay desborde horizontal; el menú del celular termina después del píxel 60; hay un campo bajo 16 px, un control visible bajo 44 px o un texto bajo 12 px; la lista de 8 fiestas a 360 px mide 2.400 px o más. Excluye `ferias.php` y `album.php` hasta la parte B (lista de exclusión explícita, con `console.log` de lo que se saltó).
- [ ] **Step 2:** Correrla; corregir lo que marque en las páginas de la parte A hasta que pase. Guardar capturas a 360, 768 y 1280 en `Documents/AT-Informes/CumpleClick/2026-11-29-panel-responsivo-evidencias/` con su `INDICE.md` (sin datos reales).
- [ ] **Step 3:** Vigía: con sesión de operador, pedir por URL directa cada página solo-super y cada acción POST de la tarjeta sobre una fiesta ajena; todas responden 403 como antes. Anotar el resultado en el ticket.
- [ ] **Step 4:** Documentar: tabla «después» en la auditoría; sección nueva en `docs/FTP-MANIFEST.md` con la lista exacta de archivos para PROD (ruta local, destino, OBLIGATORIO/OPCIONAL, orden: primero `_iconos.php`, `_marco.php`, `_fiestas.php`, `marco.js` y `_style.css.php`; después las páginas) y el apartado «No probado»; manual de usuario del panel actualizado si existe para esas pantallas, o «NO APLICA: motivo» en el ticket.
- [ ] **Step 5:** `graphify update .`; checkpoint de Aseo `before-pr`; commit; con el OK de Luis, push y PR en borrador contra `main` titulado `CumpleClick: panel responsivo, parte A (AT-CUMPLECLICK-029)`.
- [ ] **Step 6:** Revisión B: encargo a Codex (at-lienzo-codex / at-centinela-codex) sobre el mismo commit, con checklist A y B del método. Registrar en el ticket quién hizo cada comprobación; lo que no corrió queda NOT_RUN.
- [ ] **Step 7:** Luis prueba en su celular y en una tablet. Pase a PROD y merge solo con su OK explícito.

---

# Parte B — Eventos (PR propio; empieza cuando `main` tenga el PR #152 y después el #151)

### Task B0: Poner la rama al día

- [ ] **Step 1:** Confirmar con `git log origin/main --oneline` que #152 y #151 están en `main`. Si no, detenerse.
- [ ] **Step 2:** Rama nueva `claude/eventos-pestana` desde `main` (o `git merge origin/main` en la rama de la parte A si su PR sigue abierto). Correr todas las pruebas de `tests/backend/` que tocan ferias, registro y panel, y `npm test`; deben pasar antes de cambiar nada.
- [ ] **Step 3:** `ls database/migrations | tail -4` y fijar el número de la migración nueva (031 si el último es 030).

### Task B1: Tipo de evento

**Cargo:** Forja. Calibre revisa la migración antes del commit.

**Files:**
- Create: `database/migrations/031_evento_tipo.php`, `database/migrations/031_evento_tipo.down.php`, `tests/backend/eventos-tipo.php`
- Modify: `public/lib.ferias.php` (`cb_feria_normalizar`, `cb_feria_select`, `cb_feria_validar`, `cb_feria_guardar`, `cb_feria_crear_fiesta`, `cb_feria_duplicar`), `tests/backend/_migraciones.php` si lista migraciones a mano

**Interfaces:**
- Produces:
  - `const CB_EVENTO_TIPOS` (ver 6.2 de la spec, tal cual).
  - `cb_evento_tipo($valor): string` → una clave de `CB_EVENTO_TIPOS`; cualquier otra cosa → `'feria'`.
  - La feria normalizada trae `'tipo' => string`. `cb_feria_validar()` acepta `$in['tipo']` y lo limpia con `cb_evento_tipo()`.
  - `cb_feria_crear_fiesta()` arma `admin_label` como `ucfirst(<clave del tipo>) . ': ' . nombre` → `Feria: …`, `Colegio: …`, `Empresa: …`.
- Migración: `ALTER TABLE cc_ferias ADD COLUMN tipo VARCHAR(16) NOT NULL DEFAULT 'feria'`, idempotente (comprueba si la columna existe) en MySQL y SQLite; el reverso la quita.

- [ ] **Step 1: Prueba que falla.** `tests/backend/eventos-tipo.php` (CLI, `_aislamiento-local.php`, `cb_test_migrar_todo`): `cb_evento_tipo('colegio') === 'colegio'`; `cb_evento_tipo('x') === 'feria'`; `cb_evento_tipo(['a']) === 'feria'`; guardar un evento con `tipo = 'empresa'` y leerlo devuelve `empresa`; guardar sin `tipo` devuelve `feria`; un `UPDATE` directo a `tipo = 'raro'` se lee como `feria` y volver a guardar la ficha no falla (Review Focus 5); la fiesta ancla de un evento nuevo de tipo `colegio` tiene `admin_label` que empieza por `Colegio: `; duplicar conserva el tipo; correr la migración dos veces no falla.
- [ ] **Step 2:** `php tests/backend/eventos-tipo.php` → falla.
- [ ] **Step 3:** Escribir la migración y su reverso; ajustar `lib.ferias.php`.
- [ ] **Step 4:** La prueba pasa; `php tests/backend/ferias-http.php` y las pruebas del Registro Civil y del Cine siguen pasando.
- [ ] **Step 5:** Calibre revisa (tipo y largo de la columna, valor por defecto, idempotencia en MySQL 8 y SQLite, que el formulario, el servidor y la columna admitan lo mismo). Commit `feat(cumpleclick): tipo de evento (feria, colegio, empresa) con migración 031`.

### Task B2: Regla de mundos

**Cargo:** Forja.

**Files:**
- Modify: `public/lib.ferias.php` (`cb_feria_tema_permitido`), `tests/backend/eventos-tipo.php` o prueba nueva `tests/backend/eventos-mundos.php`
- Create: `scripts/eventos-mundos-prod-check.php` (solo lectura)

**Interfaces:**
- Produces: `cb_feria_tema_permitido(array $themeData, string $modo): bool` con la regla de 6.4.
- `scripts/eventos-mundos-prod-check.php`: CLI, solo `SELECT`; imprime por evento su `id`, tipo y los slugs de mundos guardados que la regla nueva ya no admite; nada más (ni nombres ni organizadores). Código de salida 1 si encuentra alguno.

- [ ] **Step 1: Prueba que falla.** Con el `themes.json` real: en modo `infantil` se permiten exactamente las temáticas sin `modalidad = baby_shower` y sin `audiencia = adulto`; en modo `adulto`, todas menos las de `baby_shower`; modo `'x'` → ninguna. Además, con datos de ejemplo: `['modalidad' => 'baby_shower', 'audiencia' => 'adulto']` → `false` en los dos modos; `[]` → `true` en los dos. Un evento guardado con `mundos_infantil = ["hielo","baby-nube"]` se lee con solo `hielo`.
- [ ] **Step 2:** La prueba falla. **Step 3:** Cambiar la función. **Step 4:** La prueba pasa y `ferias-http.php` sigue pasando.
- [ ] **Step 5:** Commit `feat(cumpleclick): los mundos de un evento excluyen las temáticas de baby shower`.

### Task B3: Los eventos salen de «Fiestas»

**Cargo:** Forja.

**Files:**
- Modify: `public/lib.ferias.php`, `public/admin/index.php`, `tests/backend/admin-marco-http.php`

**Interfaces:**
- Produces: `cb_feria_slugs_ancla(): array` → lista de `public_slug` de las fiestas con fila en `cc_ferias`; `[]` si `cb_ferias_listo()` es falso o la consulta falla (con `error_log`).
- En `index.php`: la lista de la vista `fiestas` y el contador «fiestas activas» excluyen esos slugs. Las acciones por slug (`editar`, POST) siguen funcionando para ellos.

- [ ] **Step 1: Prueba que falla.** En `admin-marco-http.php`: crear un evento por `cb_feria_guardar()`; `index.php` ya no contiene `id="mas-<slug ancla>"` y el contador de activas baja en uno; `index.php?action=editar&slug=<ancla>` responde 200; `usuarios.php` sigue listando esa fiesta para asignarla. Con las tablas de feria sin crear (base nueva sin la migración 026), `cb_feria_slugs_ancla() === []`.
- [ ] **Step 2–4:** Falla, implementar, pasa.
- [ ] **Step 5:** Commit `feat(cumpleclick): «Fiestas» muestra solo celebraciones`.

### Task B4: La pestaña «Eventos»

**Cargo:** Lienzo, con Forja para el filtro.

**Files:**
- Modify: `public/admin/ferias.php`, `public/admin/album.php`, `public/lib.admin-usuarios.php` (texto del módulo `ferias`), `public/admin/_acceso.php` (borrar `admin_nav()` si seguía), `public/admin/_style.css.php`, `tests/backend/panel-responsivo.cjs` (quitar la exclusión), `tests/backend/ferias-http.php`

**Interfaces:**
- Consumes: marco e íconos de la parte A; `CB_EVENTO_TIPOS`, `cb_evento_tipo()`, `cb_feria_slugs_ancla()`.
- `ferias.php?tipo=<feria|colegio|empresa>` filtra la lista en el servidor; otro valor = todos.

- [ ] **Step 1: Prueba que falla.** En `ferias-http.php`: el `<title>` es `CumpleClick Admin · Eventos`; la página contiene `id="marco-menu"` y la opción activa es Eventos; el formulario tiene `name="tipo"` con las tres opciones; con tres eventos de ejemplo (uno por tipo) `?tipo=colegio` lista uno y `?tipo[]=x` lista tres sin avisos (Review Focus 3); cada tarjeta muestra el nombre del tipo y sus mundos; el formulario de mundos no ofrece ninguna temática `baby-*`; el superadministrador ve «Ficha técnica» y el operador con módulo `ferias` no. En `usuarios.php` la casilla del módulo dice «Eventos».
- [ ] **Step 2:** Falla.
- [ ] **Step 3:** Migrar `ferias.php` y `album.php` al marco (misma operación de A4), renombrar textos de «Feria(s)» a «Evento(s)» donde nombran la pestaña o el concepto general (un evento de tipo feria se sigue llamando feria), agregar selector de tipo, filtros, tipo e ícono en la tarjeta, pastillas de mundos (cuatro y «+N») y «Ficha técnica». No tocar el Registro Civil, el Cine ni la galería del evento más que en su marco y tamaños.
- [ ] **Step 4:** Pasan `ferias-http.php`, las pruebas del Registro Civil y del Cine, `admin-marco-http.php` y `panel-responsivo.cjs` ya sin exclusiones.
- [ ] **Step 5:** Commit `feat(cumpleclick): pestaña «Eventos» con tipos, filtros y mundos`.

### Task B5: Cierre de la parte B

**Cargo:** Centinela, Vigía, Contralor.

- [ ] **Step 1:** Con el OK de Luis para leer PROD, correr `scripts/eventos-mundos-prod-check.php` contra la base de PROD (solo lectura, por la llave SSH y el módulo común `prod_ssh.py`; sin mostrar usuario ni host). Si devuelve 1, detenerse y mostrarle a Luis la lista (id y slugs) para que decida.
- [ ] **Step 2:** Documentar en `docs/FTP-MANIFEST.md`: migración 031 **antes** que el código; orden de subida; «No probado». Actualizar el manual de uso de ferias (`docs/`) con el nombre «Eventos» y los tres tipos, el diccionario de datos (`cc_ferias.tipo`) y el puntero del `CLAUDE.md` raíz.
- [ ] **Step 3:** `graphify update .`; Aseo `before-pr`; con el OK de Luis, push y PR en borrador `CumpleClick: pestaña Eventos, parte B (AT-CUMPLECLICK-029)`.
- [ ] **Step 4:** Revisión B de Codex (at-forja-codex, at-calibre-codex) sobre el mismo commit. Registrar en el ticket.
- [ ] **Step 5:** Luis revisa en celular y tablet; cambia a mano el tipo del evento del jardín a «Colegio o jardín». Pase a PROD (respaldo de la base y de los archivos que se sobrescriben, migración, archivos, verificación por HTTP desde afuera) y merge solo con su OK explícito; checkpoint de Aseo `after-prod`.
