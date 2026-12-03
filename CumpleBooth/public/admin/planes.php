<?php
/**
 * admin/planes.php — los precios de los planes, en un solo lugar.
 *
 * Antes vivían escritos a mano en el HTML del sitio: cambiar uno significaba editar la
 * página y volver a subirla. Acá se editan y el sitio los lee de `data/planes.json`, que es
 * el mismo archivo del que se toma el precio al cargar una fiesta.
 *
 * El precio con promoción no se escribe: se calcula restándole el porcentaje al precio
 * normal. Escribir los dos números es la forma segura de que el sitio diga una cosa y el
 * comprobante otra.
 */
require __DIR__ . '/../lib.php';
require __DIR__ . '/config.php';

$adminSecureCookie = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
session_name('cc_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $adminSecureCookie, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
require __DIR__ . '/_acceso.php';   // el portero: sesión, usuario y permisos (2026-09-13)
require __DIR__ . '/_iconos.php';
require __DIR__ . '/_marco.php';    // menú y encabezado comunes (AT-CUMPLECLICK-029)

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
function admin_csrf_token(): string
{
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['csrf'];
}
function admin_csrf_check(): bool
{
    $t = $_POST['csrf'] ?? '';
    return is_string($t) && $t !== '' && hash_equals($_SESSION['csrf'] ?? '', $t);
}
function admin_csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(admin_csrf_token()) . '">';
}

/** Glifo oficial de WhatsApp (relleno). Va aparte de admin_icono() porque ese dibuja
 *  iconos de Phosphor, y el logo de una marca no se dibuja a mano alzada. */
function icono_whatsapp(int $tam = 18): string
{
    return '<svg viewBox="0 0 24 24" width="' . $tam . '" height="' . $tam . '" fill="currentColor" aria-hidden="true" focusable="false">'
        . '<path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51a12.8 12.8 0 0 0-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/>'
        . '</svg>';
}

// ================== SESIÓN (mismo contrato que index.php y leads.php) ==================
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') {
    if (admin_csrf_check()) {
        $_SESSION = [];
        session_destroy();
        header('Location: planes.php');
        exit;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (!admin_csrf_check()) {
        $loginError = 'Sesión expirada, intenta de nuevo.';
    } else {
        $pass = (string) ($_POST['password'] ?? '');
        $loginLimit = cb_rate_limit('admin-login', cb_request_identity(), 5, 900, 900);
        if (!$loginLimit['allowed']) {
            $loginError = 'Demasiados intentos. Intenta nuevamente más tarde.';
        } elseif (!defined('ADMIN_PASSWORD_HASH') || ADMIN_PASSWORD_HASH === '') {
            $loginError = 'El administrador aún no está configurado. Ejecuta scripts/bootstrap.php.';
        } elseif (password_verify($pass, ADMIN_PASSWORD_HASH)) {
            session_regenerate_id(true);
            $_SESSION['admin_logged'] = true;
            $_SESSION['admin_started'] = time();
            $_SESSION['admin_seen'] = time();
            header('Location: planes.php');
            exit;
        } else {
            $loginError = 'Contraseña incorrecta.';
        }
    }
}

$loggedIn = !empty($_SESSION['admin_logged']);
if ($loggedIn) {
    $idle = (int) cb_config('session_idle_seconds');
    $absolute = (int) cb_config('session_absolute_seconds');
    if (time() - (int) ($_SESSION['admin_seen'] ?? 0) > $idle || time() - (int) ($_SESSION['admin_started'] ?? 0) > $absolute) {
        $_SESSION = [];
        session_destroy();
        $loggedIn = false;
        $loginError = 'La sesión expiró. Ingresa nuevamente.';
    } else {
        $_SESSION['admin_seen'] = time();
    }
}

if (!$loggedIn) {
    ?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CumpleClick Admin · Ingresar</title>
<style><?php require __DIR__ . '/_style.css.php'; ?></style>
</head>
<body class="login-body">
  <form class="login-card" method="post" action="planes.php">
    <h1>CumpleClick</h1>
    <p class="muted">Planes y precios</p>
    <?php if ($loginError !== ''): ?><p class="alert alert-error"><?= h($loginError) ?></p><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= h(admin_csrf_token()) ?>">
    <input type="hidden" name="action" value="login">
    <label for="password">Contraseña</label>
    <input type="password" id="password" name="password" required autofocus autocomplete="current-password">
    <button class="btn btn-primary" type="submit">Ingresar</button>
    <p class="muted small" style="margin-top:12px;text-align:center"><a href="recuperar.php">Olvidé la contraseña</a></p>
  </form>
</body>
</html><?php
    exit;
}


// ================== DATOS ==================
require_once __DIR__ . '/../lib.planes.php';

$aviso = '';
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'guardar') {
    if (!admin_csrf_check()) {
        $errores[] = 'Sesión expirada, vuelve a intentarlo.';
    } else {
        $enviados = [];
        foreach ((array) ($_POST['plan'] ?? []) as $slug => $campos) {
            if (!is_string($slug) || !is_array($campos)) { continue; }
            $enviados[] = [
                'slug' => $slug,
                'nombre' => (string) ($campos['nombre'] ?? ''),
                'precio_normal' => (int) preg_replace('/\D/', '', (string) ($campos['precio_normal'] ?? '0')),
                'destacado' => !empty($campos['destacado']),
                'etiqueta' => (string) ($campos['etiqueta'] ?? ''),
                'incluye' => (string) ($campos['incluye'] ?? ''),
            ];
        }
        $r = cb_guardar_planes([
            'promo' => [
                'activa' => !empty($_POST['promo_activa']),
                'texto' => (string) ($_POST['promo_texto'] ?? ''),
                'porcentaje' => str_replace(',', '.', (string) ($_POST['promo_porcentaje'] ?? '0')),
            ],
            'tematica_a_medida' => (int) preg_replace('/\D/', '', (string) ($_POST['tematica_a_medida'] ?? '0')),
            'planes' => $enviados,
        ]);
        if (!empty($r['ok'])) {
            $aviso = 'Precios guardados. El sitio ya los muestra: recarga cumpleclick.com para verlos.';
        } else {
            $errores = $r['errors'];
        }
    }
}

$catalogo = cb_planes();
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(admin_titulo_pestana('Planes')) ?></title>
<style><?php require __DIR__ . '/_style.css.php'; ?></style>
<style>
  /* Solo lo que no existe en la hoja compartida. */
  .pln-promo { display: grid; grid-template-columns: auto 1fr 1fr; gap: 12px 18px; align-items: end; }
  @media (max-width: 767px) { .pln-promo { grid-template-columns: 1fr; } }
  .pln-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px 20px; }
  @media (max-width: 767px) { .pln-grid { grid-template-columns: 1fr; } }
  .pln-precio {
    display: flex; align-items: baseline; gap: 10px; margin: 10px 0 0;
    font-size: 1.15rem; font-weight: 700;
  }
  .pln-precio s { font-size: .95rem; font-weight: 400; color: #8B85A0; }
  .pln-incluye { width: 100%; min-height: 150px; font: inherit; font-size: .92rem; line-height: 1.5;
    padding: 12px 14px; border: 1.5px solid #DED9E6; border-radius: 12px; resize: vertical; }
</style>
</head>
<body>
<?= admin_marco_abrir('planes', 'Planes y precios', ['subtitulo' => 'Lo que muestra el sitio y lo que se ofrece al cargar una fiesta. Se escribe una vez, acá.']) ?>

  <?php if ($aviso !== ''): ?><p class="alert alert-ok"><?= h($aviso) ?></p><?php endif; ?>
  <?php foreach ($errores as $e): ?><p class="alert alert-error"><?= h($e) ?></p><?php endforeach; ?>

  <form method="post">
    <?= admin_csrf_field() ?>
    <input type="hidden" name="action" value="guardar">

    <section class="card">
      <h2>Promoción</h2>
      <p class="muted">
        El descuento que se aplica a todos los planes y que el sitio anuncia arriba de los precios.
        Los precios con descuento no se escriben: salen de restarle este porcentaje al precio normal.
      </p>
      <div class="pln-promo">
        <label class="checkbox-field">
          <input type="checkbox" name="promo_activa" value="1" <?= $catalogo['promo']['activa'] ? 'checked' : '' ?>>
          Activa
        </label>
        <label class="field">Texto que se muestra
          <input type="text" name="promo_texto" maxlength="60" value="<?= h($catalogo['promo']['texto']) ?>"
                 placeholder="Precios de lanzamiento">
        </label>
        <label class="field">Descuento (%)
          <input type="text" name="promo_porcentaje" inputmode="decimal"
                 value="<?= h(rtrim(rtrim(number_format($catalogo['promo']['porcentaje'], 2, ',', ''), '0'), ',')) ?>"
                 placeholder="50">
        </label>
      </div>
    </section>

    <?php foreach ($catalogo['planes'] as $p): ?>
      <section class="card">
        <h2><?= h($p['nombre']) ?></h2>
        <div class="pln-grid">
          <div>
            <label class="field">Nombre
              <input type="text" name="plan[<?= h($p['slug']) ?>][nombre]" maxlength="60" value="<?= h($p['nombre']) ?>">
            </label>
            <label class="field">Precio normal (pesos, sin puntos)
              <input type="text" name="plan[<?= h($p['slug']) ?>][precio_normal]" inputmode="numeric"
                     value="<?= (int) $p['precio_normal'] ?>">
            </label>
            <p class="pln-precio">
              <?php if ($p['precio_antes'] !== null): ?><s><?= h(cb_format_clp($p['precio_antes'])) ?></s><?php endif; ?>
              <span><?= h(cb_format_clp($p['precio'])) ?></span>
              <span class="muted small" style="font-weight:400">es lo que ve el cliente</span>
            </p>
            <label class="field">Etiqueta de la tarjeta
              <input type="text" name="plan[<?= h($p['slug']) ?>][etiqueta]" maxlength="30" value="<?= h($p['etiqueta']) ?>"
                     placeholder="Más elegido">
            </label>
            <label class="checkbox-field">
              <input type="checkbox" name="plan[<?= h($p['slug']) ?>][destacado]" value="1" <?= $p['destacado'] ? 'checked' : '' ?>>
              Destacar este plan en el sitio
            </label>
          </div>
          <div>
            <label class="field">Qué incluye (una línea por punto)
              <textarea class="pln-incluye" name="plan[<?= h($p['slug']) ?>][incluye]"><?= h(implode("\n", $p['incluye'])) ?></textarea>
            </label>
          </div>
        </div>
      </section>
    <?php endforeach; ?>

    <section class="card">
      <h2>Temática a medida</h2>
      <p class="muted">Lo que se cobra por crear una temática que no está en el catálogo.</p>
      <label class="field">Precio adicional (pesos)
        <input type="text" name="tematica_a_medida" inputmode="numeric" value="<?= (int) $catalogo['tematica_a_medida'] ?>">
      </label>
    </section>

    <div class="party-actions">
      <button class="btn btn-primary" type="submit">Guardar los precios</button>
      <a class="btn btn-ghost" href="https://cumpleclick.com/#precios" target="_blank" rel="noopener">Ver el sitio</a>
    </div>
  </form>
<?= admin_marco_cerrar() ?>
</body>
</html>
