<?php
/**
 * registro-carnets-api.php — carnets emitidos para las funcionarias (AT-CUMPLECLICK-027).
 *   POST {f, pin}   cabecera X-Registro-Key (la clave de CARNETS, distinta de las de tótem y cabina)
 * Feria inexistente, sin marca de evento, inactiva, fuera del plazo de carnets (fecha-1 a fecha+7) o clave mala: 404
 * `no_disponible` uniforme, con el mismo freno de claves malas que registro-api.php. Con la clave buena, el PIN: malo es
 * 403 `pin_incorrecto`; cada intento cuenta (30 por 15 min por identidad) y al pasarse, 429 con `retry_after`.
 * La clave de carnets no entra a CB_REGISTRO_ROLES: no sirve en registro-api.php ni en upload.php.
 */
require __DIR__ . '/lib.registro.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('Vary: X-Registro-Key');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

function cb_carnets_api_responder(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function cb_carnets_api_error(int $status, string $error, array $extra = []): void
{
    cb_carnets_api_responder($status, array_merge(['ok' => false, 'error' => $error], $extra));
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    cb_carnets_api_error(405, 'method_not_allowed');
}

$raw = file_get_contents('php://input', false, null, 0, 1025);
if (!is_string($raw) || strlen($raw) > 1024) {
    cb_carnets_api_error(413, 'too_big');
}
$data = json_decode($raw, true);
if (!is_array($data) || !is_string($data['f'] ?? null) || !is_string($data['pin'] ?? null)) {
    cb_carnets_api_error(400, 'solicitud_invalida');
}
$slug = $data['f'];

$feria = null;
$valida = false;
try {
    $feria = cb_registro_listo() ? cb_feria_de_fiesta($slug) : null;
    if ($feria !== null && cb_registro_es_evento($feria['id']) && cb_feria_abierta($feria) && cb_registro_carnets_en_plazo($feria)) {
        $k = cb_registro_clave_de_cabecera();
        $valida = $k !== '' && hash_equals(cb_registro_carnets_clave($slug), $k);
    }
} catch (Throwable $e) {
    error_log('CumpleClick registro-carnets: ' . $e->getMessage());
    cb_carnets_api_error(503, 'service_unavailable');
}
if (!$valida) {
    // Mismo freno que registro-api.php: quien prueba claves se frena sin molestar a nadie más.
    try {
        $mal = cb_rate_limit('registro-clave-mala', cb_request_identity(), 30, 600, 600);
    } catch (Throwable $e) {
        error_log('CumpleClick registro-carnets limite: ' . $e->getMessage());
        $mal = ['allowed' => true];
    }
    if (!$mal['allowed']) {
        header('Retry-After: ' . max(1, (int) $mal['retry_after']));
        cb_carnets_api_error(429, 'rate_limited', ['retry_after' => (int) $mal['retry_after']]);
    }
    cb_carnets_api_error(404, 'no_disponible');
}

// El PIN: cada intento cuenta ANTES de comparar, así una identidad bloqueada no puede seguir adivinando. Tope 30: «Actualizar» y las tres funcionarias detrás de una misma red también cuentan.
try {
    $limite = cb_rate_limit('registro-carnets-pin:' . $feria['slug'], cb_request_identity(), 30, 900, 900);
} catch (Throwable $e) {
    error_log('CumpleClick registro-carnets pin: ' . $e->getMessage());
    cb_carnets_api_error(503, 'service_unavailable');
}
if (!$limite['allowed']) {
    header('Retry-After: ' . max(1, (int) $limite['retry_after']));
    cb_carnets_api_error(429, 'rate_limited', ['retry_after' => (int) $limite['retry_after']]);
}
if (!hash_equals(cb_registro_carnets_pin($feria['slug']), trim($data['pin']))) {
    cb_carnets_api_error(403, 'pin_incorrecto');
}

try {
    $carnets = cb_registro_carnets($feria['id']);
} catch (Throwable $e) {
    error_log('CumpleClick registro-carnets lista: ' . $e->getMessage());
    cb_carnets_api_error(503, 'service_unavailable');
}
$lista = [];
foreach ($carnets as $c) {
    $lista[] = ['nombre' => $c['nombre'], 'etiqueta' => $c['etiqueta'], 'url' => 'ver.php?t=' . rawurlencode($c['token']) . '&download=1'];
}
cb_carnets_api_responder(200, ['ok' => true, 'feria' => $feria['nombre'], 'institucion' => $feria['organizador'], 'carnets' => $lista]);
