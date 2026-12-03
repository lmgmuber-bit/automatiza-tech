# CumpleClick: panel responsivo y pestaña «Eventos» — diseño

- **Fecha:** 2026-11-29. **Ticket:** AT-CUMPLECLICK-029. **Rama:** `claude/eventos-y-responsivo` (desde `main` `b861f5d`).
- **Aprobado por Luis (29-nov-2026):** el orden de trabajo de la auditoría, la maqueta, la regla de mundos y el orden de los PR.
- **Diagnóstico:** `CumpleBooth/docs/AUDITORIA-RESPONSIVA-ADMIN-2026-11-29.md` (11 hallazgos medidos en 22 pantallas y cinco anchos).
- **Maqueta aprobada:** https://claude.ai/artifact/AqLE5i77Wz8tN4S9izxkfX (privada de Luis; tres láminas: celular, tablet, computador).

## 1. Para qué

Luis administra CumpleClick casi siempre desde el celular. Hoy el panel le hace perder tiempo: el menú ocupa más de media
pantalla y cambia de una página a otra, cada fiesta es una pila de 16 botones (≈ 1.180 px por fiesta a 360 px) y las ferias
aparecen mezcladas con los cumpleaños. Además el producto ya tiene dos familias que el panel no distingue:

- **Celebración:** un festejado y **una** temática (cumpleaños infantil, cumpleaños de adulto, baby shower). Vive en «Fiestas».
- **Evento:** varios **mundos** entre los que el visitante elige (feria o fecha especial, colegio o jardín, empresa). Vive en «Eventos».

## 2. Metas, lo que no se hace y lo que sería un fracaso

**Metas**

1. Un solo encabezado y un solo menú para todo el panel, con un ícono por opción.
2. Tarjeta de fiesta corta: cuatro botones a la vista y el resto en «Más».
3. «Fiestas» solo con celebraciones; los eventos en la pestaña «Eventos», con tres tipos.
4. Reglas comunes de tamaño: campos a 16 px, controles de 44 px, tres anchos.
5. Arreglar las roturas puntuales y el nombre de la marca (hallazgos 9 y 10).

**No se hace**

- No se cambian permisos, sesiones, CSRF ni el portero (`admin/_acceso.php` decide igual que hoy).
- No se cambia ninguna URL del panel ni ninguna URL pública. `ferias.php` conserva su nombre de archivo.
- No se tocan las superficies públicas (invitación, galería, álbum, kiosco, `feria.html`, `sitio/`): son de la sesión de Navidad.
- No se rediseña el contenido interno de cada página (formularios, tablas); solo su marco, sus tamaños y las roturas medidas.
- No se quita el login viejo que cada página trae como código muerto.

**Sería un fracaso aunque «funcione»**

- Que una acción que hoy existe deje de estar a un toque o dos (todas las de la tarjeta siguen existiendo).
- Que un operador vea una opción que hoy no ve, o pierda una que hoy tiene.
- Que un evento activo pierda un mundo sin que nadie lo decida (ver 6.4).
- Que el panel quede usable solo con JavaScript más frágil que el de hoy.

## 3. Restricciones

- PHP sin framework, servido tal cual desde Hostinger; no hay paso de compilación para `public/admin/`. Nada de Node en PROD.
- Una familia de íconos: **Phosphor 2.1.1**, alojada en el propio sitio. Ícono decorativo con `aria-hidden="true"`; botón que
  solo tiene ícono con `aria-label`.
- Marca del panel (ya en `admin/_style.css.php`): Baloo 2; `--primary #8B5CF6`, `--primary-dark #6d3fd4`, `--primary-soft #EDE4FB`,
  `--cta #D6307F`, `--accent #FBBF24`, `--bg #FFF8EC`, `--text #4C2882`, `--border #E9D8FD`; radios 20 y 12.
- `admin/_style.css.php` se incluye dentro de un `<style>` por cada página: ahí no puede aparecer una etiqueta de apertura de PHP
  ni `</style>`.
- El repositorio es público: ningún nombre real de clientes, niños o jardines en código, pruebas o documentos.
- La base registra las fiestas con una lista fija de columnas; **la migración va antes que el código**.
- Texto visible en español de Chile, sin «CumpleBooth» en ningún título.

## 4. El marco común (menú y encabezado)

### 4.1 Piezas

| Archivo nuevo | Responsabilidad |
|---|---|
| `public/admin/_iconos.php` | `admin_icono(string $nombre, int $tam = 20, string $etiqueta = ''): string`. Devuelve el SVG de Phosphor 2.1.1 (peso regular, `viewBox="0 0 256 256"`, `fill="currentColor"`). Sin etiqueta lleva `aria-hidden="true"`; con etiqueta lleva `role="img"` y `aria-label`. Nombre desconocido: cadena vacía y `error_log`. |
| `public/admin/_marco.php` | `admin_marco_abrir(string $activa, string $titulo, array $op = []): string` y `admin_marco_cerrar(): string`. Dibujan barra superior, menú y el contenedor del contenido. `admin_menu(): array` `admin_menu(array $usuario, int $solicitudesNuevas = 0): array` devuelve los bloques ya filtrados por permisos; recibe el usuario para poder probarse sin sesión. |
| `public/admin/marco.js` | Abrir y cerrar el menú en el celular (`<nav>` con `aria-expanded` en su botón) y las hojas «Más» (`<dialog>`), sin dependencias. Archivo estático: no lleva etiquetas de PHP. |
| `scripts/generar-iconos-admin.mjs` | Genera `_iconos.php` desde `@phosphor-icons/core@2.1.1` (dependencia de desarrollo, versión exacta). El archivo generado se versiona; PROD no necesita Node. |

`admin_icono()` es un nombre **nuevo** a propósito: hoy cada página define su propio `admin_icon()` con dibujos distintos, y
dos definiciones con el mismo nombre no pueden convivir. Cada página pasa al nuevo cuando se migra; al terminar no queda
ningún `function admin_icon(`.

### 4.2 El menú

Tres bloques, en este orden. Un bloque sin opciones visibles no se dibuja.

| Bloque | Opción | Destino | Quién la ve | Ícono Phosphor |
|---|---|---|---|---|
| Día a día | Fiestas | `index.php` | todos | `confetti` |
| | Eventos | `ferias.php` | super, o módulo `ferias` | `tent` |
| | Agenda | `agenda.php` | super, o módulo `agenda` | `calendar-dots` |
| | Solicitudes (con contador de nuevas) | `leads.php` | super | `tray` |
| Material | Temáticas | `index.php?view=temas` | super | `palette` |
| | Mensajes | `mensajes.php` | super; operador con módulo `mensajes` va a `mensajes.php?p=<su primera fiesta>` | `chat-circle-dots` |
| | Contenido | `contenido.php` | super (la página es solo de super hoy, aunque exista el módulo `marketing`) | `megaphone` |
| | Datos de la marca | `marca.php` | super | `seal-check` |
| Negocio | Finanzas | `finanzas.php` | super | `chart-line-up` |
| | Planes | `planes.php` | super | `tag` |
| | Usuarios | `usuarios.php` | super | `users-three` |
| | Ajustes | `ajustes.php` | super | `gear-six` |

Al pie del menú: quién entró, «Mi perfil» (`perfil.php`, ícono `user-circle`; la clave maestra no tiene perfil y muestra
«Clave maestra») y «Salir» (`sign-out`, el mismo POST `action=logout` con CSRF de hoy).

**Decisión de quien diseña:** «Comprobante» sale del menú. Es un documento de una fiesta y se abre desde el «Más» de esa
fiesta; `comprobante.php` sin fiesta sigue respondiendo como hoy para quien tenga el enlace.

La pestaña activa se pide con las mismas claves de hoy (`fiestas`, `ferias`, `agenda`, `leads`, `temas`, `mensajes`,
`marketing`, `marca`, `finanzas`, `planes`, `usuarios`, `ajustes`). Las páginas de una fiesta (Invitaciones, Aceptación,
Comprobante, Álbum, Perfil del protagonista) marcan `fiestas`. `admin_nav()` de `_acceso.php` se borra cuando ninguna
página la llame.

### 4.3 Tres anchos

| Ancho | Menú | Contenido |
|---|---|---|
| Celular: menos de 768 px | Barra superior de 56 px: isotipo, título de la página y botón «Menú» (ícono `list` + texto). El menú se abre como panel sobre el contenido, con «Cerrar» (`x`); se cierra con Escape o tocando fuera y el foco vuelve al botón | Una columna, 16 px de margen |
| Tablet: 768 a 1099 px | Menú fijo a la izquierda, 212 px | Lo que quede |
| Computador: 1100 px o más | Menú fijo a la izquierda, 240 px | Ancho máximo 1.200 px |

Los únicos cortes del panel son **768 px** y **1100 px**. Los siete anchos sueltos que hoy usa `_style.css.php` (480, 520, 640,
720, 760, 820, 900) y los que suman las páginas se llevan a esos dos, salvo que una medición muestre que un componente se
rompe; esa excepción se anota en un comentario junto a la regla.

Las grillas de tarjetas usan `repeat(auto-fill, minmax(320px, 1fr))`: sale una columna en celular y tablet angosta, dos en
1024 y tres en 1280, como en la maqueta.

### 4.4 Sin JavaScript

El menú es un `<nav>` que está siempre en la página (en tablet y computador es la columna fija). El marco agrega la clase
`js` a `html` con una línea de script; solo con esa clase el menú del celular parte plegado. Sin JavaScript se dibuja
desplegado antes del contenido, como una lista normal, y el panel se puede usar igual. Las hojas «Más» sí necesitan
JavaScript, igual que hoy lo necesitan «Copiar» y las confirmaciones.

## 5. La tarjeta de fiesta

### 5.1 Lo que muestra

- Nombre de la fiesta (`admin_label`), temática como pastilla con su color y estado (Activa / Inactiva).
- Una línea: festejado · fecha en texto («13 sep 2026») · N invitados · N/200 fotos.
- Aviso de cuota cuando la galería pasa el 80 %, igual que hoy.
- **Fuera de la vista:** el slug, el campo con la URL y las pastillas del plan (`booth`/`full`), «Galería» y perfil. La URL se
  copia y se abre desde «Más».

### 5.2 Botones a la vista

Hasta **tres** acciones más «Más» (`dots-three`). Se toman, en este orden, las primeras tres que el usuario puede hacer en esa
fiesta: Editar (`pencil-simple`, super) · Galería (`images`, módulo `fotos` y galería con PIN) · Carteles (`qr-code`, módulo
`carteles`) · Mensajes (`chat-circle-dots`) · Juegos (`game-controller`) · Álbum (`book-open`). La que sube a la vista no se
repite en «Más».

### 5.3 «Más»

Un `<dialog>` por fiesta, dibujado en el servidor (los formularios conservan su CSRF). En el celular sale como hoja desde
abajo; en tablet y computador, como cuadro centrado de 420 px. Se cierra con «Cerrar», Escape o tocando fuera.

| Grupo | Acciones (cada una con su permiso de hoy) |
|---|---|
| Antes de la fiesta | Invitaciones (`envelope-simple`) · Mensajes · Aceptación de términos (`signature`) |
| Durante | Juegos y posiciones (`game-controller`) · Prender / Apagar juegos 3D (`power`, con la confirmación de hoy) · Perfil del protagonista (`star`) · Agregar un invitado (`user-plus`, el mismo formulario de hoy) |
| Después | Álbum Recuerdo (`book-open`) · Comprobante (`receipt`) |
| Ficha | Copiar enlace (`copy`) · Abrir la fiesta (`arrow-square-out`) · Duplicar (`copy-simple`) · Borrar fotos (`trash`, en rojo, lleva a `album.php#fotos-kiosco`) · Eliminar la fiesta (`trash`, en rojo, con la confirmación de hoy) |

Una acción que el usuario no puede hacer **no se dibuja** (ni deshabilitada), y un grupo que queda vacío tampoco. Hoy son
solo del superadministrador: Editar, Invitaciones, Aceptación de términos, Comprobante, Duplicar y Eliminar; el resto
depende del módulo del operador en esa fiesta. **Decisión de quien diseña:** la maqueta no dibujó «Abrir la fiesta»,
«Prender / Apagar juegos 3D», «Agregar un invitado» ni «Eliminar la fiesta»; van en estos grupos porque hoy existen y ninguna
acción se pierde.

### 5.4 Filtros y buscador de «Fiestas»

- Filtros en una fila que se desliza: **Todas · Cumpleaños · Baby shower · Adultos · Terminadas**.
  «Cumpleaños» = `child_birthday`, «Baby shower» = `baby_shower`, «Adultos» = `adult_birthday`; «Terminadas» = fecha anterior
  a hoy (`America/Santiago`), de cualquier tipo; una fiesta sin fecha no cuenta como terminada. Los tres filtros por tipo
  muestran las que no han terminado. **Decisión de quien diseña:** «Todas» incluye también las terminadas, en el orden de
  hoy (la más nueva primero), para que nada desaparezca de la vista por defecto.
- Buscador por nombre de la fiesta o del festejado (desde tablet siempre visible; en el celular, bajo los filtros).
- Filtro y búsqueda van por la URL (`?tipo=`, `?q=`), resueltos en el servidor, para que se puedan compartir y funcionen sin
  JavaScript. Valor de `tipo` desconocido: se trata como «Todas».
- El contador del encabezado («fiestas activas») cuenta solo celebraciones.

## 6. Eventos

### 6.1 Nombre

La pestaña pasa de «Ferias» a **«Eventos»**. No cambian el archivo (`ferias.php`), la clave del módulo (`ferias`) ni las tablas
(`cc_ferias`, `cc_feria_fotos`): así no se rompen enlaces ni permisos ya dados. Cambia el texto: en
`CB_ADMIN_MODULOS['ferias']`, nombre «Eventos» y detalle «Galería de sus eventos: buscar, reimprimir y mostrar el QR».

### 6.2 Tres tipos

Columna nueva `cc_ferias.tipo VARCHAR(16) NOT NULL DEFAULT 'feria'`, con su migración y su reverso.

```php
const CB_EVENTO_TIPOS = [
    'feria'   => ['nombre' => 'Feria o fecha especial', 'plural' => 'Ferias',   'icono' => 'tent'],
    'colegio' => ['nombre' => 'Colegio o jardín',       'plural' => 'Colegios', 'icono' => 'graduation-cap'],
    'empresa' => ['nombre' => 'Empresa',                'plural' => 'Empresas', 'icono' => 'buildings'],
];
```

- Número de migración: **031** (`main` llega a la 028; el PR #152 trae la 029 y la 030). Si al empezar esta parte `main` trae
  otra numeración, se toma el siguiente número libre.
- Valor desconocido al leer o al guardar: `feria`. Los eventos que ya existen quedan como `feria`; Luis cambia el tipo a mano
  desde la ficha (la feria del jardín pasa a «Colegio o jardín»).
- El formulario del evento gana un selector «Tipo de evento», primero en la ficha.
- La lista gana filtros **Todos · Ferias · Colegios · Empresas** (`?tipo=`) y cada tarjeta muestra el tipo con su ícono y sus
  mundos como pastillas («Mundos: Reino de Hielo · Fiestas Patrias · …»; desde el quinto, «+N»).
- El tipo solo cambia el nombre, el ícono y el filtro. **No** cambia qué mundos se pueden elegir: los tres tipos usan la
  misma regla de 6.4 y los mismos dos modos (Niños y Adultos).
- En `usuarios.php` la casilla del módulo pasa a decir «Eventos»; es solo el texto, los operadores conservan lo asignado.
- La etiqueta de la fiesta ancla de un evento **nuevo** sigue el tipo: «Feria: …», «Colegio: …», «Empresa: …». Las que ya
  existen no se renombran.

### 6.3 Los eventos salen de «Fiestas»

`cb_feria_slugs_ancla(): array` (en `lib.ferias.php`) devuelve los `public_slug` de las fiestas que sostienen un evento; con las
tablas sin instalar devuelve `[]`. `index.php` las saca de la lista y del contador. Siguen existiendo y siguen apareciendo
donde se asignan fiestas a un operador (`usuarios.php`) y en la Agenda: un operador necesita la fiesta del evento asignada para
ver su galería.

La tarjeta de cada evento ofrece «Ficha técnica» (`index.php?action=editar&slug=…`, solo super) para llegar a esa fiesta ancla
cuando haga falta.

### 6.4 Qué temáticas pueden ser un mundo

Regla aprobada: **todas, menos las de baby shower; las de adultos, solo en el modo Adultos.**

```php
function cb_feria_tema_permitido(array $themeData, string $modo): bool
// false si el modo no existe
// false si $themeData['modalidad'] === 'baby_shower'
// si $themeData['audiencia'] === 'adulto': solo con $modo === 'adulto'
// el resto: true en los dos modos
```

Con el catálogo de hoy (23 temáticas) salen de la lista de mundos las cuatro de baby shower (`baby-nube`, `baby-osito`,
`baby-safari`, `baby-rosas`); las cuatro de adultos siguen solo en Adultos.

**Cuidado:** `cb_feria_modos()` vuelve a pasar los mundos guardados por esta regla cada vez que se lee un evento. Si un evento
de PROD tuviera hoy una temática de baby shower como mundo, la perdería sin aviso al desplegar. Antes del pase a PROD se
consulta la base en modo lectura. Si hay alguno, el pase a PROD de la parte B se detiene y Luis decide qué hacer con ese
evento; la regla no se aplica hacia atrás en silencio.

## 7. Reglas comunes de tamaño

- Campos de texto, selectores y áreas de texto: letra de **16 px** como mínimo (iOS no hace zoom al tocarlos).
- Botones, enlaces con forma de botón, pestañas, filtros, selectores de archivo y casillas: **44 px** de alto mínimo para el
  dedo. Las casillas y botones chicos pueden dibujarse más chicos si su zona de toque llega a 44 px.
- Ningún texto por debajo de **12 px**.
- Foco visible en todo control (anillo de 2 px `--primary` con separación de 2 px).
- `prefers-reduced-motion`: el menú y las hojas aparecen sin animación.
- Tablas anchas dentro de su propio contenedor con `overflow-x: auto`; la página nunca se desliza hacia el lado.

## 8. Arreglos puntuales

- **Temáticas:** el aviso de límites del servidor deja de partirse en cinco columnas en el celular (una columna bajo 768 px).
- **Perfil del protagonista:** el botón fijo «Guardar» deja de tapar la etiqueta «Tipo de evento» (el formulario reserva abajo
  el alto de la barra fija).
- **Marca:** todos los títulos de pestaña del panel usan «CumpleClick Admin · <página>» (hoy Agenda, Contenido, Ferias,
  Álbum y otras usan otro orden). Ningún `<title>` de `public/admin/` conserva «CumpleBooth», tampoco los de los logins
  viejos ni `recuperar.php`.

## 9. Orden de entrega

Dos partes, cada una con su PR y su pase a PROD con el OK de Luis.

**Parte A — marco, tarjeta y reglas** (se puede empezar ya; no toca archivos de otros PR abiertos):
secciones 4, 5, 7 y 8 en todas las páginas del panel **menos** `admin/ferias.php` y `admin/album.php`, que el PR #152 modifica.

**Parte B — Eventos** (empieza cuando `main` tenga el PR #152 y después el #151, en ese orden aprobado por Luis; los dos tocan
`lib.ferias.php`): sección 6, y el marco de la sección 4 en `admin/ferias.php` y `admin/album.php`.

Entre A y B los eventos siguen apareciendo en «Fiestas» como una fiesta más, ya con la tarjeta corta, y el contador de
«fiestas activas» los sigue contando; los dos cambian en la parte B.

## 10. Cómo se comprueba

- La misma medición de la auditoría (22 pantallas, cinco anchos, base SQLite desechable) vuelve a correr y debe dar:
  desborde horizontal 0; menú del celular terminando antes del píxel 60; 0 campos bajo 16 px; 0 controles bajo 44 px; 0 textos
  bajo 12 px; lista de 8 fiestas a 360 px por debajo de 2.400 px (hoy 9.441).
- Pruebas HTTP con sesión de superadministrador y de operador: cada rol ve en el menú exactamente las opciones de la tabla de
  4.2, y cada acción de la tarjeta responde igual que antes (mismo destino, mismo permiso).
- Pruebas de `lib.ferias.php`: la regla de mundos con las 23 temáticas; el tipo de evento (valor por defecto, valor
  desconocido, filtro); los slugs ancla.
- Las pruebas que ya existen (`tests/backend/`, `tests/frontend/`) siguen pasando.
- Revisión en un celular y una tablet reales por Luis antes de cerrar cada parte: lo medido en Chrome no lo reemplaza.

## 11. Cargos (piloto at-agent-company)

| Cargo | Qué hace aquí |
|---|---|
| Lienzo | Marco, menú, tarjeta, «Más», reglas de tamaño y arreglos puntuales |
| Forja | Tipo de evento, migración, regla de mundos, slugs ancla, filtros en el servidor |
| Calibre | Revisa la migración 031 y las consultas nuevas (no implementa) |
| Centinela | Medición de la auditoría y pruebas HTTP por rol |
| Vigía | Que ningún rol gane acceso y que el menú no filtre opciones ni datos |
| Contralor | Trazabilidad del ticket y revisión B (Codex revisa lo que Claude implementa) |

## 12. Revisión del documento

Un revisor independiente lo leyó contra el código el 29-nov-2026 (builder check). Corrigió una contradicción —el menú le
ofrecía «Contenido» al operador con módulo `marketing`, y la página es solo de super— y pidió dejar explícitos los puntos
de 5.3, 5.4, 6.2, 6.4, 8 y 9 marcados arriba. No quedó ninguna pregunta que solo Luis pueda responder.

## 13. Queda a criterio de quien construye

- El dibujo exacto de sombras, separaciones y animaciones, dentro de los colores y radios de la marca.
- Los nombres de las clases CSS nuevas.
- Cómo se reparte el CSS dentro de `_style.css.php` (un bloque nuevo al final para el marco y la tarjeta).
- El orden en que se migran las páginas dentro de la parte A.
