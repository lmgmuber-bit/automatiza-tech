<?php
/**
 * index.php — la portada pública de cumpleclick.com.
 *
 * Rediseño del 30-nov-2026 (AT-CUMPLECLICK-030), con las diez decisiones de Luis anotadas en el ticket: titular que
 * dice qué es, bifurcación temprana entre cumpleaños (una temática, precio publicado) y eventos (varios mundos,
 * cotización), secciones que se deslizan de lado en el celular, íconos Phosphor en vez de emojis y movimiento solo
 * con CSS (salieron GSAP, ScrollTrigger, Lenis y el globo 3D).
 *
 * WhatsApp, Instagram y correo salen de `public/data/marca.json` (Admin → Marca) y los precios de
 * `public/data/planes.json` (Admin → Planes); todo eso, con sus respaldos, vive en `inc/comun.php`. Ningún número
 * ni precio se escribe aquí a mano. `tests/frontend/sitioPublico.test.mjs` lo cuida sobre el HTML que sale.
 */
declare(strict_types=1);

define('CC_SITIO_BASE', '');
require __DIR__ . '/inc/comun.php';

$s = cc_sitio();
$planes = $s['planes'];
$faq = cc_faq_portada();
$tematicas = cc_tematicas();
$desde = min(array_map(static function (array $p): int { return (int) $p['precio']; }, $planes['planes']));

$servicio = [
    '@type' => 'Service',
    '@id' => 'https://cumpleclick.com/#servicio',
    'name' => 'Cabina de fotos con personajes para cumpleaños, baby shower y eventos',
    'serviceType' => 'Cabina de fotos para fiestas',
    'provider' => ['@id' => 'https://cumpleclick.com/#organizacion'],
    'areaServed' => ['@type' => 'AdministrativeArea', 'name' => 'Región Metropolitana de Santiago'],
    'url' => 'https://cumpleclick.com/',
    'offers' => array_map(static function (array $p): array {
        return [
            '@type' => 'Offer',
            'name' => $p['nombre'],
            'price' => (string) (int) $p['precio'],
            'priceCurrency' => 'CLP',
            'url' => 'https://cumpleclick.com/#precios',
            'description' => implode('. ', $p['incluye']),
        ];
    }, $planes['planes']),
];

cc_cabeza([
    'titulo' => 'CumpleClick | Cabina de fotos con personajes para cumpleaños y eventos',
    'descripcion' => 'Cabina de fotos con kiosco táctil para cumpleaños, baby shower y eventos en la Región Metropolitana. Cada invitado se lleva su foto con su personaje favorito. Invitación digital y álbum incluidos.',
    'og_titulo' => 'CumpleClick — Cada invitado se lleva su foto con su personaje favorito',
    'canonical' => 'https://cumpleclick.com/',
    'precarga' => 'assets/img/kiosco-en-fiesta.webp',
    'jsonld' => [cc_jsonld_organizacion(), $servicio, cc_jsonld_faq($faq)],
]);
cc_barra('portada');
?>

  <main id="contenido">

    <!-- 1 · PORTADA -->
    <section class="portada" id="inicio">
      <div class="portada__in">
        <div class="portada__texto">
          <h1>Cada invitado se lleva su foto con <em>su personaje favorito</em></h1>
          <p class="portada__bajada">Cabina de fotos con kiosco táctil para cumpleaños, baby shower y eventos en la Región Metropolitana. La invitación digital y el álbum van incluidos.</p>
          <div class="portada__botones" id="botones-portada">
            <a class="btn btn--wa" href="<?= cc_e(cc_wa('Hola CumpleClick, quiero agendar una fecha')) ?>" target="_blank" rel="noopener"><?= cc_icono('whatsapp-logo') ?>Agendar por WhatsApp</a>
            <a class="btn btn--linea" href="#precios"><?= cc_icono('tag') ?>Ver planes y precios</a>
          </div>
        </div>
        <div class="abanico" aria-hidden="true">
          <span class="abanico__lente"></span>
          <img class="abanico__foto abanico__foto--izq" src="assets/img/etapa-invitacion.webp" alt="" width="640" height="1148" decoding="async">
          <img class="abanico__foto abanico__foto--der" src="assets/img/etapa-album.webp" alt="" width="640" height="1148" decoding="async">
          <img class="abanico__foto abanico__foto--centro" src="assets/img/kiosco-en-fiesta.webp" alt="" width="1280" height="2293" fetchpriority="high">
        </div>
      </div>
      <p class="sr">En la imagen: la invitación digital en un celular, el kiosco de CumpleClick bajo un arco de globos y el Álbum Recuerdo.</p>
    </section>

    <!-- 2 · LO QUE SIEMPRE VA INCLUIDO -->
    <section class="hechos" aria-label="Lo que incluye el servicio">
      <ul class="hechos__lista">
        <li><?= cc_icono('qr-code') ?><span><strong>Foto al celular</strong> por QR y al instante</span></li>
        <li><?= cc_icono('truck') ?><span><strong>Montamos y retiramos</strong> todo nosotros</span></li>
        <li><?= cc_icono('envelope-simple') ?><span><strong>Invitación y álbum</strong> en todos los planes</span></li>
        <li><?= cc_icono('lock-key') ?><span><strong>Álbum privado</strong> y fotos guardadas 30 días</span></li>
      </ul>
    </section>

    <!-- 3 · ¿QUÉ VAS A CELEBRAR? -->
    <section class="seccion elegir" id="que-celebras">
      <h2 class="titulo"><?= cc_icono('confetti') ?>¿Qué vas a celebrar?</h2>
      <div class="elegir__grid">
        <a class="camino rev" href="#mundos">
          <img src="assets/img/mundo-hielo-c620.webp" alt="" width="620" height="758" loading="lazy" decoding="async">
          <div class="camino__texto">
            <h3><?= cc_icono('cake') ?>Un cumpleaños o un baby shower</h3>
            <p>Eliges <strong>una temática</strong> y manda en todo: la invitación, la cabina, los juegos y el álbum.</p>
            <span class="camino__dato"><?= cc_icono('tag') ?>Precios publicados, desde <?= cc_e(cc_precio($desde)) ?></span>
            <span class="camino__ir">Ver temáticas<?= cc_icono('arrow-right') ?></span>
          </div>
        </a>
        <a class="camino camino--evento rev" href="eventos/">
          <img src="assets/img/kiosco-en-fiesta.webp" alt="" width="1280" height="2293" loading="lazy" decoding="async">
          <div class="camino__texto">
            <h3><?= cc_icono('buildings') ?>Un colegio, jardín, empresa o feria</h3>
            <p>Llevamos <strong>varios mundos</strong> al mismo evento, para que cada persona elija el suyo.</p>
            <span class="camino__dato"><?= cc_icono('file-text') ?>Cotización a la medida</span>
            <span class="camino__ir">Ver eventos<?= cc_icono('arrow-right') ?></span>
          </div>
        </a>
      </div>
    </section>

    <!-- 4 · CÓMO FUNCIONA -->
    <section class="seccion pasos" id="como-funciona">
      <h2 class="titulo"><?= cc_icono('hand-tap') ?>Cómo es una fiesta con CumpleClick</h2>
      <p class="bajada">Empieza días antes, con la invitación, y termina con el álbum que queda.</p>
      <ol class="pasos__riel" tabindex="0" aria-label="Las cuatro etapas de la fiesta">
        <li class="paso">
          <img src="assets/img/etapa-invitacion.webp" alt="La invitación digital abierta en un celular, rodeada de globos" width="640" height="1148" loading="lazy" decoding="async">
          <span class="paso__cuando"><?= cc_icono('envelope-simple') ?>Días antes</span>
          <h3>La invitación</h3>
          <p>Mandas un enlace por WhatsApp. Se abre como un sobre, con la música y los personajes de la temática y una cuenta regresiva.</p>
        </li>
        <li class="paso">
          <img src="assets/img/kiosco-en-fiesta.webp" alt="El kiosco de CumpleClick bajo un arco de globos en una fiesta" width="1280" height="2293" loading="lazy" decoding="async">
          <span class="paso__cuando"><?= cc_icono('camera') ?>En la fiesta</span>
          <h3>La cabina</h3>
          <p>Cada invitado toca su nombre, la ruleta le asigna un personaje que lo saluda por su nombre y se lleva su foto y su diploma al celular.</p>
        </li>
        <li class="paso">
          <img src="assets/img/etapa-juegos.webp" alt="Manos de un niño jugando en la pantalla del kiosco" width="640" height="1148" loading="lazy" decoding="async">
          <span class="paso__cuando"><?= cc_icono('game-controller') ?>Entre foto y foto</span>
          <h3>Los juegos</h3>
          <p>Cada temática trae los suyos, para que la fila sea parte de la fiesta y no una espera.</p>
        </li>
        <li class="paso">
          <img src="assets/img/etapa-album.webp" alt="El Álbum Recuerdo abierto con las fotos de la fiesta" width="640" height="1148" loading="lazy" decoding="async">
          <span class="paso__cuando"><?= cc_icono('book-open') ?>Después</span>
          <h3>El álbum</h3>
          <p>Las fotos de todos quedan en un álbum que se hojea como una revista y llega a la familia por un enlace privado.</p>
        </li>
      </ol>
    </section>

    <!-- 5 · TEMÁTICAS (cumpleaños: una sola temática; baby shower como variante) -->
    <section class="seccion tematicas" id="mundos">
      <h2 class="titulo"><?= cc_icono('balloon') ?>Cumpleaños: elige la temática</h2>
      <p class="bajada">Cada una tiene sus personajes, su ruleta, sus juegos y su invitación.</p>
      <ul class="riel" tabindex="0" aria-label="Temáticas de cumpleaños">
        <?php foreach ($tematicas as $t): ?>
        <li class="poster"><img src="assets/img/<?= cc_e($t['img']) ?>" alt="<?= cc_e($t['alt']) ?>" width="620" height="758" loading="lazy" decoding="async"><h3><?= cc_e($t['nombre']) ?></h3><?php if (!empty($t['nota'])): ?><p class="poster__nota"><?= cc_icono('whatsapp-logo') ?><?= cc_e($t['nota']) ?></p><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
      <p class="riel__pista"><?= cc_icono('hand-pointing') ?>Desliza para ver las <?= count($tematicas) ?></p>

      <div class="baby rev" id="baby-shower">
        <div class="baby__texto">
          <h3><?= cc_icono('baby') ?>¿Es un baby shower?</h3>
          <p>Mismo kiosco, otra historia: cada invitado <strong>hace su apuesta</strong> (a quién se parecerá, cuánto pesará, cuándo llegará) y se la lleva impresa en su foto. Funciona aunque todavía no sepan el nombre ni el sexo.</p>
          <a class="enlace" href="#precios">Ver el Plan Baby Shower<?= cc_icono('arrow-right') ?></a>
        </div>
        <ul class="baby__fotos">
          <?php foreach (cc_baby() as $b): ?>
          <li><img src="assets/img/<?= cc_e($b['img']) ?>" alt="<?= cc_e($b['alt']) ?>" width="620" height="758" loading="lazy" decoding="async"><span><?= cc_e($b['nombre']) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </section>

    <!-- 6 · DEMOS -->
    <section class="seccion demos" id="demos">
      <h2 class="titulo"><?= cc_icono('play-circle') ?>Pruébalo antes de decidir</h2>
      <p class="bajada">Son demos funcionando de verdad. Ábrelas y recórrelas como lo haría un invitado.</p>
      <div class="demos__grid">
        <ul class="demos__lista">
          <?php foreach (cc_demos() as $d): ?>
          <li class="demo">
            <div class="demo__nombre"><?= cc_icono($d['icono']) ?><div><h3><?= cc_e($d['titulo']) ?></h3><p><?= cc_e($d['texto']) ?></p></div></div>
            <div class="demo__enlaces">
              <a href="<?= cc_e($d['invitacion']) ?>" target="_blank" rel="noopener"><?= cc_icono('envelope-simple') ?>Invitación</a>
              <a href="<?= cc_e($d['kiosco']) ?>" target="_blank" rel="noopener"><?= cc_icono('device-tablet') ?>Kiosco</a>
              <a href="<?= cc_e($d['album']) ?>" target="_blank" rel="noopener"><?= cc_icono('book-open') ?>Álbum</a>
            </div>
          </li>
          <?php endforeach; ?>
        </ul>
        <figure class="video-demo">
          <video controls playsinline preload="none" poster="assets/img/mundo-hielo-c620.webp" width="620" height="758" aria-label="Video de un minuto: la temática Reino de Hielo por dentro">
            <source src="assets/video/frozen-juegos.mp4" type="video/mp4">
          </video>
          <figcaption><?= cc_icono('film-strip') ?>Un minuto por dentro: ruleta, personaje, juegos y foto final.</figcaption>
        </figure>
      </div>
      <p class="nota"><?= cc_icono('info') ?>El kiosco pide permiso de cámara porque en la fiesta saca la foto de verdad. Puedes recorrerlo igual sin darlo.</p>
    </section>

    <!-- 7 · PRECIOS (salen de planes.json) -->
    <section class="seccion precios" id="precios">
      <h2 class="titulo"><?= cc_icono('tag') ?>Planes y precios</h2>
      <p class="bajada">Sin letra chica: llegamos, montamos, animamos y nos llevamos todo al final.</p>
      <?php if ($planes['promo']['activa']): ?>
      <p class="promo"><?= cc_icono('seal-check') ?><span><strong><?= cc_e(rtrim(rtrim(number_format((float) $planes['promo']['porcentaje'], 2, ',', ''), '0'), ',')) ?>% de descuento.</strong> <?= cc_e($planes['promo']['texto']) ?>.</span></p>
      <?php endif; ?>

      <div class="planes">
        <?php foreach ($planes['planes'] as $plan):
            $corto = trim((string) preg_replace('/^Plan\s+/u', '', $plan['nombre']));
            $visibles = array_slice($plan['incluye'], 0, 4);
            $resto = array_slice($plan['incluye'], 4);
            $esBaby = $plan['slug'] === 'baby';
        ?>
        <article class="plan<?= $plan['destacado'] ? ' plan--destacado' : '' ?> rev">
          <?php if ($plan['etiqueta'] !== ''): ?>
          <span class="plan__sello<?= $plan['destacado'] ? '' : ' plan__sello--suave' ?>"><?= $plan['destacado'] ? cc_icono('star') : ($esBaby ? cc_icono('baby') : cc_icono('sparkle')) ?><?= cc_e($plan['etiqueta']) ?></span>
          <?php endif; ?>
          <h3><?= cc_e($plan['nombre']) ?></h3>
          <p class="plan__precio"><?php if ($plan['precio_antes'] !== null): ?><s><span class="sr">Antes </span><?= cc_e(cc_precio($plan['precio_antes'])) ?></s><?php endif; ?><strong><?php if ($plan['precio_antes'] !== null): ?><span class="sr">Ahora </span><?php endif; ?><?= cc_e(cc_precio($plan['precio'])) ?></strong></p>
          <ul class="plan__lista">
            <?php foreach ($visibles as $punto): ?><li><?= cc_icono('check') ?><?= cc_e($punto) ?></li><?php endforeach; ?>
          </ul>
          <?php if ($resto): ?>
          <details class="plan__mas">
            <summary><?= cc_icono('list-checks') ?>Ver todo lo que incluye<?= cc_icono('caret-down', 'plan__flecha') ?></summary>
            <ul class="plan__lista">
              <?php foreach ($resto as $punto): ?><li><?= cc_icono('check') ?><?= cc_e($punto) ?></li><?php endforeach; ?>
            </ul>
          </details>
          <?php endif; ?>
          <a class="btn <?= $plan['destacado'] ? 'btn--wa' : 'btn--linea' ?> btn--ancho" href="<?= cc_e(cc_wa('Hola CumpleClick, me interesa el ' . $plan['nombre'])) ?>" target="_blank" rel="noopener"><?= cc_icono('whatsapp-logo') ?>Agendar el <?= cc_e($corto) ?></a>
        </article>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- 8 · EVENTOS (resumen; la página completa es eventos/) -->
    <section class="eventos" id="eventos">
      <div class="seccion eventos__in">
        <h2 class="titulo"><?= cc_icono('buildings') ?>Eventos: varios mundos en un mismo lugar</h2>
        <p class="bajada">Para jardines, colegios, empresas y ferias. Armamos la propuesta según la cantidad de personas, el lugar y la fecha.</p>

        <div class="eventos__grid">
          <div>
            <table class="comparar">
              <caption class="sr">Diferencias entre un cumpleaños y un evento</caption>
              <thead><tr><td></td><th scope="col"><?= cc_icono('cake') ?>Cumpleaños</th><th scope="col"><?= cc_icono('buildings') ?>Evento</th></tr></thead>
              <tbody>
                <tr><th scope="row">Temática</th><td>Una, que manda en todo</td><td>Varios mundos para elegir</td></tr>
                <tr><th scope="row">Precio</th><td>Publicado, por plan</td><td>Cotización a la medida</td></tr>
                <tr><th scope="row">Cómo se pide</th><td>Por WhatsApp</td><td>Formulario o WhatsApp</td></tr>
              </tbody>
            </table>
            <ul class="tipos" aria-label="Tipos de evento">
              <li><?= cc_icono('graduation-cap') ?>Colegios y jardines</li>
              <li><?= cc_icono('briefcase') ?>Empresas</li>
              <li><?= cc_icono('storefront') ?>Ferias y fechas especiales</li>
              <li><?= cc_icono('tree-evergreen') ?>Navidad</li>
              <li><?= cc_icono('smiley') ?>Día del Niño</li>
            </ul>
            <a class="enlace" href="eventos/">Todo sobre eventos, colegios y empresas<?= cc_icono('arrow-right') ?></a>
          </div>
          <?php cc_formulario_eventos('portada'); ?>
        </div>
      </div>
    </section>

    <!-- 9 · TODO CLARO + INSTAGRAM -->
    <section class="seccion claro" id="condiciones">
      <h2 class="titulo"><?= cc_icono('shield-check') ?>Todo claro antes de reservar</h2>
      <div class="claro__grid">
        <dl class="claro__lista">
          <div><dt><?= cc_icono('map-pin') ?>Dónde y cuándo</dt><dd>Atendemos en la Región Metropolitana. Nos dices fecha y comuna, y te confirmamos si está libre y si hay costo de traslado antes de que decidas.</dd></div>
          <div id="privacidad"><dt><?= cc_icono('lock-key') ?>Privacidad primero</dt><dd>Tus datos se usan solo para responderte y la dirección IP no se guarda como dato legible. Las fotos se conservan 30 días y el enlace del álbum es privado.</dd></div>
          <div><dt><?= cc_icono('hand-heart') ?>Servicio acompañado</dt><dd>Llegamos, montamos, acompañamos a los invitados y retiramos el equipo al terminar.</dd></div>
        </dl>
        <?php $publicaciones = cc_instagram(); ?>
        <aside class="insta" aria-labelledby="insta-titulo">
          <h3 id="insta-titulo"><?= cc_icono('instagram-logo') ?>Fiestas reales, en Instagram</h3>
          <?php if ($publicaciones): ?>
          <ul class="insta__grid">
            <?php foreach ($publicaciones as $pub): ?>
            <li><a href="<?= cc_e($pub['url']) ?>" target="_blank" rel="noopener"><img src="<?= cc_e($pub['imagen']) ?>" alt="<?= cc_e($pub['alt']) ?>" width="320" height="320" loading="lazy" decoding="async"></a></li>
            <?php endforeach; ?>
          </ul>
          <?php else: ?>
          <p>Ahí mostramos las fiestas que hacemos: la cabina, los personajes y los recuerdos que se lleva cada invitado.</p>
          <?php endif; ?>
          <a class="btn btn--linea" href="<?= cc_e($s['ig_url']) ?>" target="_blank" rel="noopener"><?= cc_icono('instagram-logo') ?>Ver <?= cc_e($s['marca']['instagram']) ?></a>
        </aside>
      </div>
    </section>

    <!-- 10 · PREGUNTAS (las mismas del JSON-LD FAQPage) -->
    <section class="seccion faq" id="faq">
      <h2 class="titulo"><?= cc_icono('question') ?>Preguntas frecuentes</h2>
      <div class="faq__lista">
        <?php foreach ($faq as [$pregunta, $respuesta]): ?>
        <details><summary><?= cc_e($pregunta) ?><?= cc_icono('caret-down') ?></summary><p><?= cc_e($respuesta) ?></p></details>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- 11 · CIERRE -->
    <section class="cierre" id="agenda">
      <div class="cierre__in">
        <img src="assets/cumpleclick-mark.svg" alt="" width="72" height="72" loading="lazy">
        <p class="cierre__lema">Su personaje favorito. Su foto. Su recuerdo.</p>
        <h2><?= cc_icono('calendar-check') ?>¿Agendamos la fecha?</h2>
        <p>Escríbenos con el día y la comuna, y te confirmamos si está disponible.</p>
        <a class="btn btn--claro" href="<?= cc_e(cc_wa('Hola CumpleClick, quiero agendar una fecha')) ?>" target="_blank" rel="noopener"><?= cc_icono('whatsapp-logo') ?>Agendar por WhatsApp</a>
      </div>
    </section>
  </main>
<?php cc_pie('portada');
