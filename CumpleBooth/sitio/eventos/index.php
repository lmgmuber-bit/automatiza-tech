<?php
/**
 * eventos/index.php — la página para colegios, jardines, empresas y ferias (cumpleclick.com/eventos/).
 *
 * Decisión 7 de Luis (30-nov-2026, AT-CUMPLECLICK-030): página propia para el público de eventos, dentro del mismo
 * trabajo del rediseño. Un evento lleva VARIOS mundos y se cotiza; un cumpleaños lleva UNA temática y tiene precio
 * publicado. Lo que se describe aquí es lo que el modo evento del kiosco ya hace (selector de mundos, modos infantil
 * y adultos, foto con QR); lo que está en plan para colegios (listas de autorizados por curso) no se ofrece todavía.
 */
declare(strict_types=1);

define('CC_SITIO_BASE', '../');
require __DIR__ . '/../inc/comun.php';

$s = cc_sitio();
$faq = [
    ['¿Pueden ir a un colegio o a un jardín?', 'Sí. Llevamos la cabina a celebraciones de curso, aniversarios, Día del Niño y fin de año. Armamos la propuesta según la cantidad de niños, el lugar y la fecha.'],
    ['¿Se pueden elegir varias temáticas?', 'Sí. En un evento cada persona elige su mundo en la pantalla, entre las temáticas que dejamos disponibles para ese día.'],
    ['¿Sirve para adultos?', 'Sí. El kiosco tiene un modo para adultos con temáticas propias, pensado para fiestas de empresa y eventos familiares.'],
    ['¿Dónde atienden?', 'Por ahora, en la Región Metropolitana. Cuéntanos la comuna y te confirmamos la disponibilidad y si hay costo de traslado.'],
    ['¿Cuánto cuesta un evento?', 'Los eventos se cotizan a la medida, según la cantidad de personas, el lugar y la fecha. Déjanos tus datos en el formulario o escríbenos por WhatsApp.'],
    ['¿Qué pasa con los datos que dejo?', 'Los datos del formulario se usan solo para responder tu solicitud de cotización.'],
];

cc_cabeza([
    'titulo' => 'Cabina de fotos para colegios, jardines, empresas y ferias | CumpleClick',
    'descripcion' => 'Cabina de fotos con personajes para eventos en la Región Metropolitana: varios mundos en el mismo lugar, cada persona se lleva su foto al celular por QR y nosotros montamos y retiramos todo. Cotiza tu evento.',
    'canonical' => 'https://cumpleclick.com/eventos/',
    'jsonld' => [
        cc_jsonld_organizacion(),
        [
            '@type' => 'Service',
            '@id' => 'https://cumpleclick.com/eventos/#servicio',
            'name' => 'Cabina de fotos con personajes para eventos de colegios, jardines, empresas y ferias',
            'serviceType' => 'Cabina de fotos para eventos',
            'provider' => ['@id' => 'https://cumpleclick.com/#organizacion'],
            'areaServed' => ['@type' => 'AdministrativeArea', 'name' => 'Región Metropolitana de Santiago'],
            'url' => 'https://cumpleclick.com/eventos/',
        ],
        [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'CumpleClick', 'item' => 'https://cumpleclick.com/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Eventos', 'item' => 'https://cumpleclick.com/eventos/'],
            ],
        ],
        cc_jsonld_faq($faq),
    ],
]);
cc_barra('eventos');
?>

  <main id="contenido">

    <section class="portada portada--eventos" id="inicio">
      <div class="portada__in">
        <div class="portada__texto">
          <nav class="migas" aria-label="Estás en"><a href="<?= cc_e(cc_url('')) ?>">Inicio</a><?= cc_icono('caret-right') ?><span aria-current="page">Eventos</span></nav>
          <h1>Cabina de fotos con personajes para <em>colegios, jardines, empresas y ferias</em></h1>
          <p class="portada__bajada">Llevamos varios mundos al mismo evento: cada persona elige el suyo, se saca la foto con su personaje y se la lleva al celular. En la Región Metropolitana.</p>
          <div class="portada__botones" id="botones-portada">
            <a class="btn btn--wa" href="#cotizar"><?= cc_icono('paper-plane-tilt') ?>Cotizar mi evento</a>
            <a class="btn btn--linea" href="<?= cc_e(cc_wa('Hola CumpleClick, quiero cotizar un evento')) ?>" target="_blank" rel="noopener"><?= cc_icono('whatsapp-logo') ?>Escribir por WhatsApp</a>
          </div>
        </div>
        <div class="abanico" aria-hidden="true">
          <span class="abanico__lente"></span>
          <img class="abanico__foto abanico__foto--izq" src="<?= cc_e(cc_url('assets/img/mundo-hielo-c620.webp')) ?>" alt="" width="620" height="758" decoding="async">
          <img class="abanico__foto abanico__foto--der" src="<?= cc_e(cc_url('assets/img/mundo-carreras-c620.webp')) ?>" alt="" width="620" height="758" decoding="async">
          <img class="abanico__foto abanico__foto--centro" src="<?= cc_e(cc_url('assets/img/kiosco-en-fiesta.webp')) ?>" alt="" width="1280" height="2293" fetchpriority="high">
        </div>
      </div>
      <p class="sr">En la imagen: el kiosco de CumpleClick bajo un arco de globos, rodeado de dos temáticas.</p>
    </section>

    <section class="hechos" aria-label="Lo que incluye un evento">
      <ul class="hechos__lista">
        <li><?= cc_icono('squares-four') ?><span><strong>Varios mundos</strong> en la misma pantalla</span></li>
        <li><?= cc_icono('qr-code') ?><span><strong>Foto al celular</strong> por QR y al instante</span></li>
        <li><?= cc_icono('users-three') ?><span><strong>Modo infantil y adultos</strong> con temáticas propias</span></li>
        <li><?= cc_icono('truck') ?><span><strong>Montamos y retiramos</strong> todo nosotros</span></li>
      </ul>
    </section>

    <section class="seccion" id="para-quien">
      <h2 class="titulo"><?= cc_icono('confetti') ?>¿Para qué evento?</h2>
      <ul class="tarjetas">
        <li class="tarjeta rev">
          <?= cc_icono('graduation-cap', 'tarjeta__ico') ?>
          <h3>Colegios y jardines</h3>
          <p>Celebraciones de curso, aniversarios, Día del Niño y fin de año.</p>
        </li>
        <li class="tarjeta rev">
          <?= cc_icono('briefcase', 'tarjeta__ico') ?>
          <h3>Empresas</h3>
          <p>Fiestas internas, eventos familiares y activaciones.</p>
        </li>
        <li class="tarjeta rev">
          <?= cc_icono('storefront', 'tarjeta__ico') ?>
          <h3>Ferias y fechas especiales</h3>
          <p>Ferias, Fiestas Patrias, Navidad y celebraciones de la comunidad.</p>
        </li>
      </ul>
    </section>

    <section class="seccion pasos" id="como-funciona">
      <h2 class="titulo"><?= cc_icono('hand-tap') ?>Cómo funciona en un evento</h2>
      <p class="bajada">El mismo kiosco de los cumpleaños, preparado para que pase mucha gente y cada persona elija su mundo.</p>
      <ol class="pasos__lista">
        <li><span class="pasos__num" aria-hidden="true">1</span><div><h3><?= cc_icono('squares-four') ?>Elige su mundo</h3><p>En la pantalla aparecen las temáticas del evento y cada persona toca la suya.</p></div></li>
        <li><span class="pasos__num" aria-hidden="true">2</span><div><h3><?= cc_icono('camera') ?>Se saca la foto</h3><p>Con su personaje y el marco de la temática elegida.</p></div></li>
        <li><span class="pasos__num" aria-hidden="true">3</span><div><h3><?= cc_icono('qr-code') ?>Se la lleva</h3><p>Escanea el QR y la foto queda en su celular al instante.</p></div></li>
      </ol>
    </section>

    <section class="seccion tematicas" id="mundos">
      <h2 class="titulo"><?= cc_icono('balloon') ?>Algunos mundos para elegir</h2>
      <p class="bajada">Para niños, estas son algunas de las temáticas. Para eventos de adultos hay temáticas propias.</p>
      <ul class="riel" tabindex="0" aria-label="Temáticas disponibles para eventos">
        <?php foreach (cc_tematicas() as $t): ?>
        <li class="poster"><img src="<?= cc_e(cc_url('assets/img/' . $t['img'])) ?>" alt="<?= cc_e($t['alt']) ?>" width="620" height="758" loading="lazy" decoding="async"><h3><?= cc_e($t['nombre']) ?></h3><?php if (!empty($t['nota'])): ?><p class="poster__nota"><?= cc_icono('whatsapp-logo') ?><?= cc_e($t['nota']) ?></p><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
      <p class="riel__pista"><?= cc_icono('hand-pointing') ?>Desliza para ver más</p>
    </section>

    <section class="eventos" id="cotizar">
      <div class="seccion eventos__in">
        <h2 class="titulo"><?= cc_icono('paper-plane-tilt') ?>Cotiza tu evento</h2>
        <p class="bajada">Déjanos los datos esenciales y te respondemos con la disponibilidad y una propuesta a la medida.</p>
        <div class="eventos__grid">
          <div>
            <table class="comparar">
              <caption class="sr">Diferencias entre un cumpleaños y un evento</caption>
              <thead><tr><td></td><th scope="col"><?= cc_icono('cake') ?>Cumpleaños</th><th scope="col"><?= cc_icono('buildings') ?>Evento</th></tr></thead>
              <tbody>
                <tr><th scope="row">Temática</th><td>Una, que manda en todo</td><td>Varios mundos para elegir</td></tr>
                <tr><th scope="row">Precio</th><td>Publicado, por plan</td><td>Cotización a la medida</td></tr>
                <tr><th scope="row">Cómo se pide</th><td>Por WhatsApp</td><td>Este formulario o WhatsApp</td></tr>
              </tbody>
            </table>
            <p class="nota"><?= cc_icono('cake') ?><span>¿Es un cumpleaños o un baby shower? <a href="<?= cc_e(cc_url('#precios')) ?>">Mira los planes con precio publicado</a>.</span></p>
          </div>
          <?php cc_formulario_eventos('eventos'); ?>
        </div>
      </div>
    </section>

    <section class="seccion faq" id="faq">
      <h2 class="titulo"><?= cc_icono('question') ?>Preguntas sobre eventos</h2>
      <div class="faq__lista">
        <?php foreach ($faq as [$pregunta, $respuesta]): ?>
        <details><summary><?= cc_e($pregunta) ?><?= cc_icono('caret-down') ?></summary><p><?= cc_e($respuesta) ?></p></details>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="cierre" id="agenda">
      <div class="cierre__in">
        <img src="<?= cc_e(cc_url('assets/cumpleclick-mark.svg')) ?>" alt="" width="72" height="72" loading="lazy">
        <h2><?= cc_icono('calendar-check') ?>¿Conversamos tu evento?</h2>
        <p>Escríbenos con la fecha, la comuna y cuántas personas esperan.</p>
        <a class="btn btn--claro" href="<?= cc_e(cc_wa('Hola CumpleClick, quiero cotizar un evento')) ?>" target="_blank" rel="noopener"><?= cc_icono('whatsapp-logo') ?>Escribir por WhatsApp</a>
      </div>
    </section>
  </main>
<?php cc_pie('eventos');
