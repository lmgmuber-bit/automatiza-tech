<?php
/**
 * inc/comun.php — lo que comparten la portada (`index.php`) y la página de eventos (`eventos/index.php`).
 *
 * Rediseño del 30-nov-2026 (ticket AT-CUMPLECLICK-030). Cada página define `CC_SITIO_BASE` antes de incluir este
 * archivo: '' en la raíz y '../' en `eventos/`. Con eso las rutas a assets, css y api quedan relativas y la misma
 * página funciona montada en la raíz del dominio o en una carpeta de vista previa.
 *
 * OJO: lo que sale de aquí se sirve al público. Los comentarios que se imprimen en el HTML se leen con
 * ver-código-fuente; los de PHP no.
 */
declare(strict_types=1);

if (!defined('CC_SITIO_BASE')) {
    http_response_code(404);
    exit;
}

/** `public/` está al lado de `sitio/` en local y es un enlace dentro de `public_html/` en el servidor. */
function cc_public(string $archivo = ''): string
{
    static $base = null;
    if ($base === null) {
        $base = '';
        foreach ([__DIR__ . '/../public', __DIR__ . '/../../public', __DIR__ . '/../../../public'] as $candidata) {
            if (is_dir($candidata)) { $base = $candidata; break; }
        }
    }
    return $base === '' ? '' : $base . ($archivo !== '' ? '/' . $archivo : '');
}

/**
 * Marca y planes, leídos una vez.
 *
 * WhatsApp, Instagram y correo salen de `public/data/marca.json` (Admin → Marca), la misma fuente del Álbum y del
 * cartel QR. Los precios salen de `public/data/planes.json` (Admin → Planes), la misma del cobro de cada fiesta.
 * Los valores de respaldo NO son de relleno: son los que estaban publicados. Si un JSON falta o queda roto, la
 * página sigue mostrando un teléfono que funciona y precios reales.
 */
function cc_sitio(): array
{
    static $s = null;
    if ($s !== null) { return $s; }

    $marca = [
        'whatsapp' => '+56 9 7494 0070',
        'instagram' => '@Cumple_Click',
        'instagram_url' => 'https://instagram.com/Cumple_Click',
        'correo' => 'contacto@cumpleclick.com',
    ];
    $ccRutaMarca = cc_public('data/marca.json');
    if ($ccRutaMarca !== '' && is_file($ccRutaMarca)) {
        $crudo = json_decode((string) @file_get_contents($ccRutaMarca), true);
        if (is_array($crudo)) {
            foreach (array_keys($marca) as $clave) {
                $valor = isset($crudo[$clave]) ? trim((string) $crudo[$clave]) : '';
                if ($valor !== '') { $marca[$clave] = $valor; }
            }
        }
    }
    $waDigitos = preg_replace('/\D/', '', $marca['whatsapp']);
    if ($waDigitos === '') { $waDigitos = '56974940070'; }
    $igUrl = $marca['instagram_url'] !== ''
        ? $marca['instagram_url']
        : 'https://instagram.com/' . ltrim($marca['instagram'], '@');

    $planes = ['promo' => ['activa' => false, 'texto' => '', 'porcentaje' => 0], 'planes' => []];
    $lib = cc_public('lib.planes.php');
    if ($lib !== '' && is_file($lib)) {
        require_once $lib;
        $planes = cb_planes();
    }
    if (!$planes['planes']) {
        $planes = [
            'promo' => ['activa' => true, 'texto' => 'Precios de lanzamiento válidos hasta el 31/12/2026', 'porcentaje' => 50],
            'planes' => [
                ['slug' => 'magico', 'nombre' => 'Plan Mágico', 'precio' => 34995, 'precio_antes' => 69990,
                 'destacado' => false, 'etiqueta' => '', 'clase' => '', 'emoji' => '🎈',
                 'incluye' => ['1 temática a elección', '3 juegos de la temática elegida', 'Hasta 200 fotos por fiesta',
                               'Diplomas personalizados', 'Invitación digital para compartir por WhatsApp',
                               'Álbum Recuerdo con las fotos de todos', 'Descarga inmediata por QR']],
                ['slug' => 'premium', 'nombre' => 'Plan Premium', 'precio' => 49995, 'precio_antes' => 99990,
                 'destacado' => true, 'etiqueta' => 'Más elegido', 'clase' => 'plan--destacado', 'emoji' => '🎉',
                 'incluye' => ['1 temática a elección', 'Los 4 juegos, incluido El Show 3D', 'Hasta 200 fotos por fiesta',
                               'Diplomas personalizados', 'Invitación automática: se reproduce sola, con videos y narración',
                               'Álbum Recuerdo con las fotos de todos', 'Galería privada para papás', '2 horas de servicio']],
                ['slug' => 'baby', 'nombre' => 'Plan Baby Shower', 'precio' => 29995, 'precio_antes' => 59990,
                 'destacado' => false, 'etiqueta' => 'Baby shower', 'clase' => 'plan--baby', 'emoji' => '🍼',
                 'incluye' => ['1 temática a elección: Nubes, Rosas o Safari', 'Las apuestas de cada invitado, impresas en su foto',
                               'Tablero privado con todas, para abrir después', 'Hasta 200 fotos por evento',
                               'Invitación digital con cuenta regresiva y lista de regalos',
                               'Álbum Recuerdo con las fotos de todos', 'Descarga inmediata por QR']],
            ],
        ];
    }

    return $s = ['marca' => $marca, 'wa' => $waDigitos, 'ig_url' => $igUrl, 'planes' => $planes];
}

function cc_e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function cc_url(string $relativa): string
{
    return CC_SITIO_BASE . $relativa;
}

/** Enlace de WhatsApp con mensaje prellenado. wa.me quiere solo dígitos. */
function cc_wa(string $mensaje = ''): string
{
    return 'https://wa.me/' . cc_sitio()['wa'] . ($mensaje !== '' ? '?text=' . rawurlencode($mensaje) : '');
}

/** Los precios se escriben como se leen en Chile: $34.995, sin decimales. */
function cc_precio($monto): string
{
    return '$' . number_format((int) $monto, 0, ',', '.');
}

/**
 * Un ícono Phosphor 2.1.1 del sprite `inc/iconos.svg`. Siempre decorativo (`aria-hidden`): el texto o el
 * `aria-label` del botón dice lo que hace. Un nombre nuevo hay que agregarlo al sprite con
 * `python scripts/sitio-iconos.py`, que busca justamente las llamadas a esta función.
 */
function cc_icono(string $nombre, string $clase = ''): string
{
    return '<svg class="ico' . ($clase !== '' ? ' ' . cc_e($clase) : '') . '" aria-hidden="true" focusable="false">'
        . '<use href="#i-' . cc_e($nombre) . '"></use></svg>';
}

/** Vista previa: si existe `inc/vista-previa`, la página se marca `noindex` (para publicarla aparte antes del cambio). */
function cc_es_previa(): bool
{
    return is_file(__DIR__ . '/vista-previa');
}

/* ------------------------------------------------------------------------------------------------------------
   Contenido. Los textos salen del sitio anterior, acortados; no se agregan promesas ni cifras nuevas.
   ------------------------------------------------------------------------------------------------------------ */

/** Temáticas de cumpleaños que muestra la portada. Los nombres de franquicia quedan por decisión de Luis (30-nov). */
function cc_tematicas(): array
{
    return [
        ['img' => 'mundo-perruna-c620.webp', 'nombre' => 'Bluey', 'alt' => 'Temática Bluey: la familia de perritos celebrando un cumpleaños'],
        ['img' => 'mundo-hielo-c620.webp', 'nombre' => 'Frozen', 'alt' => 'Temática Frozen: personajes en una fiesta de hielo'],
        ['img' => 'mundo-carreras-c620.webp', 'nombre' => 'Cars', 'alt' => 'Temática Cars: autos de carrera en una fiesta'],
        ['img' => 'mundo-tropical-c620.webp', 'nombre' => 'Lilo & Stitch', 'alt' => 'Temática Lilo y Stitch: una fiesta tropical'],
        ['img' => 'mundo-capitan-c620.webp', 'nombre' => 'Capitán América', 'alt' => 'Temática Capitán América: una fiesta de superhéroes'],
        ['img' => 'mundo-kpop-real-c620.webp', 'nombre' => 'KPop Demon Hunters', 'alt' => 'Temática KPop Demon Hunters: las guerreras en su escenario'],
        // Navidad no tiene precio publicado (decisión de Luis, 30-nov y 3-dic-2026): se cotiza por WhatsApp.
        ['img' => 'mundo-navidad-c620.webp', 'nombre' => 'Navidad del Viejito Pascuero', 'nota' => 'Precio por WhatsApp',
         'alt' => 'Temática Navidad: el Viejito Pascuero, la Señora Pascuera, un reno, un duende, un muñeco de nieve y un pingüino'],
    ];
}

function cc_baby(): array
{
    return [
        ['img' => 'baby-nube-c620.webp', 'nombre' => 'Bebé en las Nubes', 'alt' => 'Baby shower en tonos azules con globos y nubes'],
        ['img' => 'baby-rosas-c620.webp', 'nombre' => 'Bebé entre Rosas', 'alt' => 'Baby shower en rosa polvo con rosas y eucalipto'],
        ['img' => 'baby-safari-c620.webp', 'nombre' => 'Bebé Safari', 'alt' => 'Baby shower con animalitos de safari en tonos tierra'],
    ];
}

/** Demos públicas: funcionan de verdad en PROD (enlaces del sitio anterior). */
function cc_demos(): array
{
    return [
        ['icono' => 'snowflake', 'titulo' => 'Cumpleaños, Plan Premium', 'texto' => 'Frozen, con El Show 3D y la invitación que se reproduce sola.',
         'invitacion' => '/app/invitacion.php?t=87b2e06044fd27b9d4a843bb9f29c64b', 'kiosco' => '/app/?p=demo-frozen-vip',
         'album' => '/app/album.html?t=96789256198e514179437a936fa2b4b0'],
        ['icono' => 'flag-checkered', 'titulo' => 'Cumpleaños, Plan Mágico', 'texto' => 'Cars, con la invitación que se descubre con el dedo.',
         'invitacion' => '/app/invitacion.php?t=f68083b420e9954c3f81755f39b1c84d', 'kiosco' => '/app/?p=demo-carreras',
         'album' => '/app/album.html?t=5d94780468f7cb75692e95862f470752'],
        ['icono' => 'baby', 'titulo' => 'Baby shower', 'texto' => 'Bebé entre Rosas, con la lista de regalos y las apuestas ya hechas.',
         'invitacion' => '/app/invitacion.php?t=995acd5d483ad29ed70e3693c59f3ec8', 'kiosco' => '/app/?p=demo-bs-nina',
         'album' => '/app/album.html?t=f733b4e82c90f90511e0a06956a81717'],
    ];
}

function cc_faq_portada(): array
{
    return [
        ['¿Cuánto dura el servicio?', 'El Plan Premium cubre 2 horas de fiesta. Con el Plan Mágico nos ajustamos a tu programa: cuéntanos cuánto necesitas al agendar.'],
        ['¿Cuántos invitados caben?', 'Cada plan contempla hasta 200 fotos por fiesta. Al agendar coordinamos el flujo según la cantidad de invitados para que todos tengan su turno.'],
        ['¿Se puede personalizar con el nombre del cumpleañero?', 'Sí. Los diplomas llevan su nombre y la temática es la que él o ella elija, sin costo extra.'],
        ['¿Tienen temática de Navidad?', 'Sí: Navidad del Viejito Pascuero, con seis personajes digitales que aparecen en la pantalla. Sirve para cumpleaños de diciembre y para eventos de fin de año. La cotización de Navidad se hace por WhatsApp.'],
        ['¿Dónde atienden?', 'Por ahora, en la Región Metropolitana. Cuéntanos la fecha y la comuna, y te confirmamos si está disponible y si hay costo de traslado antes de que decidas.'],
        ['¿Van a eventos de colegio o de empresa?', 'Sí. Llevamos varios mundos al mismo evento para jardines, colegios, empresas y ferias, y armamos la propuesta según la cantidad de personas, el lugar y la fecha.'],
        ['¿Cómo se cuidan las fotos y los datos?', 'Los datos del formulario se usan solo para responder tu solicitud. Las fotos de la fiesta se conservan 30 días después del evento, en todos los planes, para que alcancen a descargarlas, y el enlace del Álbum Recuerdo es privado.'],
    ];
}

/** Tipos de evento del formulario. Deben existir en `cb_validate_lead_input()` (public/lib.leads.php). */
function cc_tipos_evento(): array
{
    return ['Colegio o jardín', 'Evento de empresa', 'Feria o fecha especial', 'Navidad', 'Día del Niño', 'Otro evento especial'];
}

/**
 * Las últimas publicaciones de Instagram, si hay una copia guardada.
 *
 * Se leen de `public/data/instagram.json` (lista `publicaciones` con `url`, `imagen` y `alt`), que llena un proceso
 * aparte con permiso de solo lectura de la cuenta. Las imágenes viven en este sitio: la visita no carga nada de
 * Meta. Mientras no haya copia, la sección muestra solo el enlace a la cuenta. Nunca se inventa una publicación.
 */
function cc_instagram(int $max = 6): array
{
    $ruta = cc_public('data/instagram.json');
    if ($ruta === '' || !is_file($ruta)) { return []; }
    $datos = json_decode((string) @file_get_contents($ruta), true);
    if (!is_array($datos) || !is_array($datos['publicaciones'] ?? null)) { return []; }
    $salida = [];
    foreach ($datos['publicaciones'] as $p) {
        $url = (string) ($p['url'] ?? '');
        $img = (string) ($p['imagen'] ?? '');
        if (!preg_match('#^https://(www\.)?instagram\.com/#', $url) || !preg_match('#^assets/ig/[a-z0-9_-]+\.(webp|jpe?g)$#i', $img)) {
            continue;
        }
        $salida[] = ['url' => $url, 'imagen' => $img, 'alt' => trim((string) ($p['alt'] ?? '')) ?: 'Publicación de CumpleClick en Instagram'];
        if (count($salida) >= $max) { break; }
    }
    return $salida;
}

/* ------------------------------------------------------------------------------------------------------------
   Datos estructurados (JSON-LD). Solo lo que la página ya muestra: precios publicados, preguntas publicadas y
   la zona de atención. Nada de reseñas ni cifras que no existen.
   ------------------------------------------------------------------------------------------------------------ */

function cc_jsonld(array $datos): string
{
    return '<script type="application/ld+json">'
        . json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)
        . '</script>';
}

function cc_jsonld_organizacion(): array
{
    $s = cc_sitio();
    return [
        '@type' => 'Organization',
        '@id' => 'https://cumpleclick.com/#organizacion',
        'name' => 'CumpleClick',
        'url' => 'https://cumpleclick.com/',
        'logo' => 'https://cumpleclick.com/assets/img/logo-wordmark.webp',
        'email' => $s['marca']['correo'],
        'sameAs' => [$s['ig_url']],
        'contactPoint' => [
            '@type' => 'ContactPoint',
            'telephone' => '+' . $s['wa'],
            'contactType' => 'customer service',
            'areaServed' => 'CL',
            'availableLanguage' => 'es',
        ],
        'areaServed' => ['@type' => 'AdministrativeArea', 'name' => 'Región Metropolitana de Santiago'],
    ];
}

function cc_jsonld_faq(array $faq): array
{
    return [
        '@type' => 'FAQPage',
        'mainEntity' => array_map(static function (array $p): array {
            return ['@type' => 'Question', 'name' => $p[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $p[1]]];
        }, $faq),
    ];
}

/* ------------------------------------------------------------------------------------------------------------
   Piezas de la página
   ------------------------------------------------------------------------------------------------------------ */

/** `<head>` completo y apertura del `<body>`, con el sprite de íconos. */
function cc_cabeza(array $p): void
{
    $previa = cc_es_previa();
    ?><!DOCTYPE html>
<html lang="es-CL">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= cc_e($p['titulo']) ?></title>
  <meta name="description" content="<?= cc_e($p['descripcion']) ?>">
  <?php if ($previa): ?><meta name="robots" content="noindex, nofollow">
  <?php endif; ?><link rel="canonical" href="<?= cc_e($p['canonical']) ?>">
  <meta name="theme-color" content="#FFF8EC">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="es_CL">
  <meta property="og:site_name" content="CumpleClick">
  <meta property="og:title" content="<?= cc_e($p['og_titulo'] ?? $p['titulo']) ?>">
  <meta property="og:description" content="<?= cc_e($p['og_descripcion'] ?? $p['descripcion']) ?>">
  <meta property="og:url" content="<?= cc_e($p['canonical']) ?>">
  <meta property="og:image" content="https://cumpleclick.com/assets/img/og-cumpleclick.jpg">
  <meta property="og:image:type" content="image/jpeg">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="CumpleClick: mucho más que una cabina de fotos. Invitación, cabina, juegos y álbum para tu cumple.">
  <meta name="twitter:card" content="summary_large_image">
  <link rel="icon" type="image/svg+xml" href="<?= cc_e(cc_url('assets/cumpleclick-mark.svg')) ?>">
  <?php if (!empty($p['precarga'])): ?><link rel="preload" href="<?= cc_e(cc_url($p['precarga'])) ?>" as="image" type="image/webp" fetchpriority="high">
  <?php endif; ?><link rel="preload" href="<?= cc_e(cc_url('fonts/baloo-2-latin-800-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <!-- ?v= obliga al navegador a pedir el archivo nuevo: styles.css y sitio.js tienen nombre fijo. Subirlo al tocarlos. -->
  <link rel="stylesheet" href="<?= cc_e(cc_url('css/styles.css?v=20261203a')) ?>">
  <?= cc_jsonld(['@context' => 'https://schema.org', '@graph' => $p['jsonld']]) ?>

</head>
<body data-whatsapp="<?= cc_e(cc_sitio()['wa']) ?>">
<?php readfile(__DIR__ . '/iconos.svg'); ?>
  <a class="saltar" href="#contenido">Saltar al contenido</a>
<?php
}

/** Barra superior con el menú. En la portada los enlaces son anclas; en otras páginas vuelven a la portada. */
function cc_barra(string $pagina): void
{
    $s = cc_sitio();
    $ancla = static function (string $id) use ($pagina): string {
        return $pagina === 'portada' ? '#' . $id : cc_url('#' . $id);
    };
    $enlaces = [
        ['como-funciona', 'hand-tap', 'Cómo funciona'],
        ['mundos', 'balloon', 'Temáticas'],
        ['demos', 'play-circle', 'Demos'],
        ['precios', 'tag', 'Precios'],
    ];
    ?>
  <header class="barra" id="barra">
    <div class="barra__in">
      <a class="marca" href="<?= cc_e($pagina === 'portada' ? '#inicio' : cc_url('')) ?>" aria-label="CumpleClick, ir al inicio">
        <img src="<?= cc_e(cc_url('assets/cumpleclick-mark.svg')) ?>" alt="" width="40" height="40">
        <span class="marca__nombre" aria-hidden="true">Cumple<span>Click</span></span>
      </a>

      <nav class="nav" id="menu-principal" aria-label="Secciones del sitio">
        <ul class="nav__lista">
          <?php foreach ($enlaces as [$id, $ico, $texto]): ?>
          <li><a class="nav__enlace" href="<?= cc_e($ancla($id)) ?>"><?= cc_icono($ico) ?><?= cc_e($texto) ?></a></li>
          <?php endforeach; ?>
          <li><a class="nav__enlace" href="<?= cc_e(cc_url('eventos/')) ?>"<?= $pagina === 'eventos' ? ' aria-current="page"' : '' ?>><?= cc_icono('buildings') ?>Eventos</a></li>
          <li><a class="nav__enlace" href="<?= cc_e($ancla('faq')) ?>"><?= cc_icono('question') ?>Preguntas</a></li>
        </ul>
        <div class="nav__pie">
          <a class="btn btn--wa" href="<?= cc_e(cc_wa('Hola CumpleClick, quiero agendar una fecha')) ?>" target="_blank" rel="noopener"><?= cc_icono('whatsapp-logo') ?>Agendar por WhatsApp</a>
          <a class="nav__red" href="<?= cc_e($s['ig_url']) ?>" target="_blank" rel="noopener"><?= cc_icono('instagram-logo') ?><?= cc_e($s['marca']['instagram']) ?></a>
        </div>
      </nav>

      <a class="btn btn--wa btn--chico barra__cta" href="<?= cc_e(cc_wa('Hola CumpleClick, quiero agendar una fecha')) ?>" target="_blank" rel="noopener"><?= cc_icono('whatsapp-logo') ?>Agendar<span class="barra__cta-largo"> por WhatsApp</span></a>

      <button class="nav__boton" id="menu-boton" type="button" aria-expanded="false" aria-controls="menu-principal" aria-label="Abrir menú">
        <?= cc_icono('list', 'nav__abrir') ?><?= cc_icono('x', 'nav__cerrar') ?>
      </button>
    </div>
  </header>
<?php
}

/**
 * Formulario de cotización de eventos: cinco campos visibles (decisión 10 de Luis, 30-nov-2026).
 *
 * El país del teléfono va en su propio select y NO se adivina del número: sin él, un móvil chileno escrito sin
 * código se guardaba como número de otro país. Las opciones salen de `cb_lead_paises()`, la tabla que usa el
 * servidor, así que no pueden separarse. Los `maxlength` son los mismos topes que aplica `cb_validate_lead_input()`.
 */
function cc_formulario_eventos(string $sufijo): void
{
    $paises = [];
    $libLeads = cc_public('lib.leads.php');
    if ($libLeads !== '' && is_file($libLeads)) {
        require_once $libLeads;
        $paises = cb_lead_paises();
    }
    if (!$paises) { $paises = ['cl' => ['nombre' => 'Chile', 'codigo' => '56']]; }
    $id = static function (string $campo) use ($sufijo): string { return 'f-' . $campo . '-' . $sufijo; };
    ?>
          <form class="cotizar" id="form-contacto" data-whatsapp="<?= cc_e(cc_sitio()['wa']) ?>" novalidate>
            <h3><?= cc_icono('paper-plane-tilt') ?>Cuéntanos tu evento</h3>
            <div class="cotizar__trampa" aria-hidden="true"><label>No completar<input name="website" type="text" tabindex="-1" autocomplete="off"></label></div>
            <div class="campo">
              <label for="<?= $id('nombre') ?>">Tu nombre</label>
              <input id="<?= $id('nombre') ?>" name="nombre" type="text" autocomplete="name" maxlength="100" required>
            </div>
            <div class="campo">
              <label for="<?= $id('tel') ?>">Teléfono o WhatsApp</label>
              <div class="campo__telefono">
                <select name="pais_telefono" aria-label="País del teléfono" required><?php foreach ($paises as $clave => $pais): ?><option value="<?= cc_e($clave) ?>"<?= $clave === 'cl' ? ' selected' : '' ?>><?= cc_e(($pais['codigo'] ?? '') !== '' ? $pais['nombre'] . ' (+' . $pais['codigo'] . ')' : $pais['nombre']) ?></option><?php endforeach; ?></select>
                <input id="<?= $id('tel') ?>" name="telefono" type="tel" autocomplete="tel-national" inputmode="tel" maxlength="30" required aria-describedby="<?= $id('tel-ayuda') ?>">
              </div>
              <small id="<?= $id('tel-ayuda') ?>">Ejemplo: 9 1234 5678. Te respondemos por WhatsApp.</small>
            </div>
            <div class="campo campo--mitad">
              <label for="<?= $id('tipo') ?>">Tipo de evento</label>
              <select id="<?= $id('tipo') ?>" name="tipo" required>
                <option value="">Elige una opción</option>
                <?php foreach (cc_tipos_evento() as $tipo): ?><option><?= cc_e($tipo) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="campo campo--mitad">
              <label for="<?= $id('fecha') ?>">Fecha aproximada <span class="campo__opcional">(opcional)</span></label>
              <input id="<?= $id('fecha') ?>" name="fecha" type="date">
            </div>
            <div class="campo">
              <label for="<?= $id('msj') ?>">Qué necesitas <span class="campo__opcional">(opcional)</span></label>
              <textarea id="<?= $id('msj') ?>" name="mensaje" rows="3" maxlength="2000" aria-describedby="<?= $id('msj-ayuda') ?>"></textarea>
              <small id="<?= $id('msj-ayuda') ?>">Cantidad de personas, comuna y horario aproximado.</small>
            </div>
            <label class="acepto"><input type="checkbox" name="consentimiento" required><span>Acepto que estos datos se usen solo para responder mi cotización.</span></label>
            <button class="btn btn--wa btn--ancho" type="submit"><?= cc_icono('paper-plane-tilt') ?>Cotizar mi evento</button>
            <p class="cotizar__estado" id="contacto-estado" role="status" aria-live="polite"></p>
          </form>
<?php
}

/** Pie con contacto, enlaces y la barra de acción del celular. Cierra el documento. */
function cc_pie(string $pagina): void
{
    $s = cc_sitio();
    $ancla = static function (string $id) use ($pagina): string {
        return $pagina === 'portada' ? '#' . $id : cc_url('#' . $id);
    };
    ?>
  <footer class="pie">
    <div class="pie__in">
      <div class="pie__marca">
        <span class="marca"><img src="<?= cc_e(cc_url('assets/cumpleclick-mark.svg')) ?>" alt="" width="40" height="40" loading="lazy"><span class="marca__nombre">Cumple<span>Click</span></span></span>
        <p>Fotos y recuerdos para tu fiesta, en la Región Metropolitana.</p>
      </div>
      <ul class="pie__contacto" aria-label="Contacto">
        <li><a href="<?= cc_e(cc_wa('Hola CumpleClick, quiero consultar por una fiesta')) ?>" target="_blank" rel="noopener"><?= cc_icono('whatsapp-logo') ?><?= cc_e($s['marca']['whatsapp']) ?></a></li>
        <li><a href="<?= cc_e($s['ig_url']) ?>" target="_blank" rel="noopener"><?= cc_icono('instagram-logo') ?><?= cc_e($s['marca']['instagram']) ?></a></li>
        <li><a href="mailto:<?= cc_e($s['marca']['correo']) ?>"><?= cc_icono('envelope-simple') ?><?= cc_e($s['marca']['correo']) ?></a></li>
      </ul>
      <ul class="pie__enlaces" aria-label="Información del servicio">
        <li><a href="<?= cc_e($ancla('condiciones')) ?>"><?= cc_icono('file-text') ?>Condiciones del servicio</a></li>
        <li><a href="<?= cc_e($ancla('privacidad')) ?>"><?= cc_icono('lock-key') ?>Privacidad</a></li>
        <li><a href="<?= cc_e(cc_url('eventos/')) ?>"><?= cc_icono('buildings') ?>Eventos, colegios y empresas</a></li>
      </ul>
    </div>
    <p class="pie__legal">© <?= date('Y') ?> CumpleClick · by <a href="https://automatizatech.cl" target="_blank" rel="noopener">AutomatizaTech</a></p>
  </footer>

  <!-- Barra de acción del celular: aparece cuando los botones de la portada salen de pantalla. -->
  <div class="accion" id="accion" hidden>
    <a class="btn btn--wa" href="<?= cc_e(cc_wa('Hola CumpleClick, quiero agendar una fecha')) ?>" target="_blank" rel="noopener"><?= cc_icono('whatsapp-logo') ?>Agendar</a>
    <a class="btn btn--linea" href="<?= cc_e($ancla('precios')) ?>"><?= cc_icono('tag') ?>Precios</a>
    <button class="accion__redondo" type="button" data-abrir-chat aria-label="Abrir el chat: ¿dudas? te ayudamos"><?= cc_icono('chat-circle-dots') ?></button>
    <a class="accion__redondo" href="#inicio" aria-label="Volver arriba"><?= cc_icono('arrow-up') ?></a>
  </div>

  <script src="<?= cc_e(cc_url('js/sitio.js?v=20261130a')) ?>" defer></script>
  <script src="<?= cc_e(cc_url('js/chat.js?v=20261130a')) ?>" defer></script>
</body>
</html>
<?php
}
