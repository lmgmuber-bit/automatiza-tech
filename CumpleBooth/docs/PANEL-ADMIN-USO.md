# Panel de administración: cómo se usa y cómo se mantiene

Desde la parte A del ticket AT-CUMPLECLICK-029 (30-nov-2026). Diseño completo en
`Docs/superpowers/specs/2026-11-29-cumpleclick-panel-responsivo-eventos-design.md`.
Estado: en la rama `claude/eventos-y-responsivo`; **no desplegado**.

## Para quien usa el panel

### El menú

Todas las páginas tienen el mismo menú, en tres bloques:

| Bloque | Opciones |
|---|---|
| Día a día | Fiestas · Eventos · Agenda · Solicitudes (con el número de solicitudes nuevas) |
| Material | Temáticas · Mensajes · Contenido · Datos de la marca |
| Negocio | Finanzas · Planes · Usuarios · Ajustes |

- **En el celular** el menú está plegado: toca «Menú» arriba a la derecha. Se cierra con «Cerrar», tocando fuera o con Escape.
- **En tablet y computador** el menú queda fijo a la izquierda.
- Al pie del menú están «Mi perfil» y «Salir».
- Un operador ve solo lo que tiene asignado (normalmente «Fiestas» y, según sus módulos, Eventos, Agenda o Mensajes).

«Comprobante» ya no está en el menú: se abre desde el «Más» de cada fiesta.

### La lista de fiestas

- **Filtros:** Todas · Cumpleaños · Baby shower · Adultos · Terminadas. «Terminadas» son las que ya pasaron de fecha; los
  filtros por tipo muestran las que aún no terminan; «Todas» muestra todo.
- **Buscador:** por el nombre de la fiesta o del festejado. No distingue mayúsculas ni tildes.
- **Cada fiesta** muestra su nombre, su temática, si está activa, y una línea con festejado, fecha, invitados y fotos.
- **Botones a la vista:** hasta tres (Editar, Galería, Carteles) y «Más».

### «Más» de una fiesta

| Grupo | Acciones |
|---|---|
| Antes de la fiesta | Invitaciones · Mensajes · Aceptación de términos |
| Durante | Juegos y posiciones · Prender o apagar los juegos 3D · Perfil del protagonista · Agregar un invitado |
| Después | Álbum Recuerdo · Comprobante |
| Ficha | Copiar enlace · Abrir la fiesta · Duplicar · Borrar fotos · Eliminar la fiesta |

Solo aparecen las acciones que tu usuario puede hacer en esa fiesta.

### Lo que todavía no cambió

- La pestaña «Eventos» y el Álbum conservan su encabezado anterior hasta la parte B.
- Los eventos (ferias) siguen apareciendo en «Fiestas» hasta la parte B.
- En tablet y celular, la tabla de **Usuarios** se desliza hacia el lado dentro de su tarjeta para ver las acciones.
- En Agenda y Contenido, el calendario de siete columnas pasa a lista de días bajo 1.100 px de ancho.

## Para quien mantiene el código

### Piezas

| Archivo | Qué hace |
|---|---|
| `public/admin/_iconos.php` | **Generado.** `admin_icono($nombre, $tam = 20, $etiqueta = '')`: SVG de Phosphor 2.1.1. No se edita a mano |
| `scripts/generar-iconos-admin.mjs` | Regenera `_iconos.php` desde `@phosphor-icons/core@2.1.1` (dependencia de desarrollo) |
| `public/admin/_marco.php` | `admin_marco_abrir($activa, $titulo, $op)`, `admin_marco_cerrar()`, `admin_titulo_pestana($pagina)`, `admin_menu($usuario, $solicitudesNuevas)` |
| `public/admin/marco.js` | Abre y cierra el menú del celular y cualquier `<dialog>` con `data-abre="<id>"` / `data-cierra` |
| `public/admin/_fiestas.php` | `admin_fiestas_filtrar()`, `admin_fiesta_acciones()`, `admin_fecha_corta()`: sin sesión, probadas por CLI |
| `public/admin/_style.css.php` | Bloques nuevos al final: «Marco 2026-11», «Reglas de tamaño 2026-11», «Fiestas 2026-11» |

### Agregar una página al panel

1. `session_start()`, cabeceras, y `require __DIR__ . '/_acceso.php';` (el portero) como siempre.
2. `require __DIR__ . '/_iconos.php'; require __DIR__ . '/_marco.php';`
3. `<title><?= h(admin_titulo_pestana('Mi página')) ?></title>`
4. `<?= admin_marco_abrir('<clave del menú>', 'Mi página', ['subtitulo' => …, 'acciones' => '<html ya escapado>']) ?>` … contenido … `<?= admin_marco_cerrar() ?>`
5. Si es una opción nueva del menú, se agrega en `admin_menu()` con su permiso, y un caso en `tests/backend/admin-marco.php`.
6. Agregarla a la lista de `tests/backend/admin-marco-http.php` y a la de `tests/backend/panel-responsivo.cjs`.

`$op['acciones']` es HTML crudo: quien lo arma escapa lo que meta ahí. El título y el subtítulo se pasan como texto y el
marco los escapa.

### Agregar un ícono

Nombre de Phosphor (regular) en la lista de `scripts/generar-iconos-admin.mjs` y en la de `tests/backend/admin-iconos.php`;
después `node scripts/generar-iconos-admin.mjs`. El generador falla si el nombre no existe en 2.1.1.

### Reglas de tamaño

- Dos cortes de ancho: `767px`/`768px` y `1099px`/`1100px`. Menú lateral de 212 px en tablet y 240 px en computador.
- Campos a 16 px, controles de 44 px, ningún texto bajo 12 px. La hoja común los fuerza con `!important` en `font-size` y
  `min-height`; un `<style>` de página no debe pelear contra eso.
- `_style.css.php` se incluye dentro de un `<style>`: no puede llevar una etiqueta de apertura de PHP ni `</style>`.

### Pruebas

Desde `CumpleBooth/`, con PHP 8.2 (con PHP 8.0 falla `event-profiles.php`: su SQLite no soporta `DROP COLUMN`):

```bash
php tests/backend/admin-iconos.php        # íconos
php tests/backend/admin-marco.php         # menú por rol, sin sesión
php tests/backend/admin-fiestas.php       # filtros y acciones de la tarjeta
php tests/backend/admin-marco-http.php    # cada página por rol, permisos y estructura (acepta --solo=a.php,b.php)
CC_QA_PHP=<php> CC_QA_CHROME=<chrome> CC_QA_OUT=<carpeta fuera del repo> \
  node tests/backend/panel-responsivo.cjs --estricto --excluir=ferias.php,album.php
```

La última mide con Chrome 21 pantallas a 360, 390, 768, 1024 y 1280 px: desborde, fin del menú, campos bajo 16 px,
controles bajo 44 px, textos bajo 12 px y alto de la lista de fiestas. Sin `--estricto` solo informa. No abre los
`<dialog>` ni los `<details>`: el cuadro «Más» se revisa con una captura aparte. Si muere con un `AssertionError` de
undici, se vuelve a correr: es intermitente.

### Lo que la medición no ve

Una tabla que cabe «deslizándose» dentro de su tarjeta no cuenta como desborde. Así pasó con Usuarios a 1280 px, donde
la tabla cortaba dos botones y la medición daba cero: se detectó mirando la captura. Mirar las capturas sigue siendo
parte de la revisión.
