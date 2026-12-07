<?php
/**
 * registro-api.php — Registro Civil del Jardín (AT-CUMPLECLICK-027). Contrato en
 * Docs/superpowers/specs/2026-11-09-cumpleclick-registro-civil-jardin-design.md.
 *   GET  ?f=<slug>                      cabecera X-Registro-Key
 *   POST {accion: sacar|llamar|validar|ausente|emitir|bienvenida, f, ...}   cabecera X-Registro-Key
 * Sin sesión: la clave sale del slug y del rol con HMAC y viaja SOLO en la cabecera. El servidor decide el rol por la clave:
 * la de tótem puede leer la fila sin nombres, el nombre del llamado, la lista de niños y `sacar`; la de cabina, todo. Feria inexistente, cerrada, fuera de plazo, clave mala
 * o acción que el rol no tiene: 404 `no_disponible`.
 */
require __DIR__ . '/lib.registro.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('Vary: X-Registro-Key');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

function cb_registro_api_responder(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function cb_registro_api_error(int $status, string $error, array $extra = []): void
{
    cb_registro_api_responder($status, array_merge(['ok' => false, 'error' => $error], $extra));
}

/** [feria, rol] si la feria está abierta, en plazo y la clave de la cabecera es válida; si no, 404 uniforme. */
function cb_registro_api_cargar(string $slug): array
{
    $rol = null;
    try {
        $feria = cb_registro_listo() ? cb_feria_de_fiesta($slug) : null;
        if ($feria !== null && cb_registro_es_evento($feria['id']) && cb_feria_abierta($feria) && cb_registro_en_plazo($feria)) {
            $rol = cb_registro_rol_de_clave($slug, cb_registro_clave_de_cabecera());
        }
    } catch (Throwable $e) {
        error_log('CumpleClick registro-api: ' . $e->getMessage());
        cb_registro_api_error(503, 'service_unavailable');
    }
    if ($rol === null) {
        // Un intento fallido cuenta aparte: frena a quien prueba claves sin molestar a las tablets.
        try {
            $mal = cb_rate_limit('registro-clave-mala', cb_request_identity(), 30, 600, 600);
        } catch (Throwable $e) {
            error_log('CumpleClick registro-api limite: ' . $e->getMessage());
            $mal = ['allowed' => true];
        }
        if (!$mal['allowed']) {
            header('Retry-After: ' . max(1, (int) $mal['retry_after']));
            cb_registro_api_error(429, 'rate_limited', ['retry_after' => (int) $mal['retry_after']]);
        }
        cb_registro_api_error(404, 'no_disponible');
    }
    // Dos tablets con sondeo cada 2 s hacen unas 600 llamadas por 10 min; el tope deja margen.
    try {
        $limit = cb_rate_limit('registro:' . $feria['slug'], cb_request_identity(), 2400, 600, 60);
    } catch (Throwable $e) {
        error_log('CumpleClick registro-api limite: ' . $e->getMessage());
        cb_registro_api_error(503, 'service_unavailable');
    }
    if (!$limit['allowed']) {
        header('Retry-After: ' . max(1, (int) $limit['retry_after']));
        cb_registro_api_error(429, 'rate_limited', ['retry_after' => (int) $limit['retry_after']]);
    }
    return [$feria, $rol];
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metodo === 'GET') {
    if (isset($_GET['f']) && !is_string($_GET['f'])) {
        cb_registro_api_error(400, 'solicitud_invalida');
    }
    if (isset($_GET['lista']) && !is_string($_GET['lista'])) {
        cb_registro_api_error(400, 'solicitud_invalida');
    }
    [$feria, $rol] = cb_registro_api_cargar((string) ($_GET['f'] ?? ''));
    // ?lista=<trámite>: el rol, y no el parámetro, decide qué lista se entrega. El tótem, niños; la cabina, funcionarias, o
    // niños solo para el afiche de cine (lista=cine, 13-nov-2026).
    if (isset($_GET['lista'])) {
        $tramite = $rol === 'cabina' ? ((string) $_GET['lista'] === 'cine' ? 'cine' : 'funcionaria') : (string) $_GET['lista'];
        if ($rol === 'totem' && (!isset(CB_REGISTRO_TRAMITES[$tramite]) || in_array($tramite, CB_REGISTRO_DIRECTOS, true))) {
            cb_registro_api_error(400, 'tramite_invalido');
        }
        try {
            // La lista de niños solo sale el día de la feria; antes el tótem pide escribir el nombre.
            $personas = $rol === 'cabina' || cb_registro_es_el_dia($feria)
                ? cb_registro_disponibles($feria['id'], $tramite === 'funcionaria' ? 'funcionaria' : 'nino', $tramite)
                : [];
        } catch (Throwable $e) {
            error_log('CumpleClick registro-api lista: ' . $e->getMessage());
            cb_registro_api_error(503, 'service_unavailable');
        }
        cb_registro_api_responder(200, ['ok' => true, 'personas' => $personas]);
    }
    try {
        $r = cb_registro_estado($feria, $rol === 'cabina');
    } catch (Throwable $e) {
        error_log('CumpleClick registro-api estado: ' . $e->getMessage());
        cb_registro_api_error(503, 'service_unavailable');
    }
    cb_registro_api_responder(200, $r);
}

if ($metodo !== 'POST') {
    header('Allow: GET, POST');
    cb_registro_api_error(405, 'method_not_allowed');
}

$raw = file_get_contents('php://input', false, null, 0, 4097);
if (!is_string($raw) || strlen($raw) > 4096) {
    cb_registro_api_error(413, 'too_big');
}
$data = json_decode($raw, true);
if (!is_array($data) || !is_string($data['accion'] ?? null)) {
    cb_registro_api_error(400, 'accion_invalida');
}
// f, nombre y tramite, si vienen, tienen que ser texto: un arreglo (f[]) o un número no se convierte, se rechaza.
foreach (['f', 'nombre', 'tramite'] as $campo) {
    if (array_key_exists($campo, $data) && !is_string($data[$campo])) {
        cb_registro_api_error(400, 'solicitud_invalida');
    }
}
if (isset($_GET['f']) && !is_string($_GET['f'])) {
    cb_registro_api_error(400, 'solicitud_invalida');
}
[$feria, $rol] = cb_registro_api_cargar((string) ($data['f'] ?? $_GET['f'] ?? ''));
// El tótem solo saca números: cualquier otra acción con su clave se trata como si no existiera.
if ($rol === 'totem' && $data['accion'] !== 'sacar') {
    cb_registro_api_error(404, 'no_disponible');
}

$turno = static function () use ($data): int {
    $t = $data['turno'] ?? null;
    if (!is_int($t) && !(is_string($t) && ctype_digit($t))) {
        cb_registro_api_error(400, 'turno_invalido');
    }
    $t = (int) $t;
    if ($t < 1) {
        cb_registro_api_error(400, 'turno_invalido');
    }
    return $t;
};

// `persona`, si viene, es el id de un nombre de la lista cerrada: entero positivo y nada más.
$persona = null;
if (array_key_exists('persona', $data)) {
    $p = $data['persona'];
    if ((!is_int($p) && !(is_string($p) && ctype_digit($p))) || (int) $p < 1) {
        cb_registro_api_error(400, 'solicitud_invalida');
    }
    $persona = (int) $p;
}

try {
    switch ($data['accion']) {
        case 'funcionaria':
            $r = cb_registro_funcionaria($feria, (string) ($data['nombre'] ?? ''), $persona);
            break;
        case 'cine':
            $r = cb_registro_directo($feria, 'cine', (string) ($data['nombre'] ?? ''), $persona);
            break;
        case 'sacar':
            if (in_array($data['tramite'] ?? '', CB_REGISTRO_DIRECTOS, true)) {
                cb_registro_api_error(400, 'tramite_invalido');
            }
            $r = cb_registro_sacar($feria, (string) ($data['tramite'] ?? ''), (string) ($data['nombre'] ?? ''), $persona);
            break;
        case 'llamar':
            $r = cb_registro_llamar($feria);
            break;
        case 'bienvenida':
            $r = ['ok' => true, 'bienvenida' => cb_registro_bienvenida_pedir($feria)];
            break;
        case 'validar':
            $r = cb_registro_validar($feria, $turno(), (string) ($data['nombre'] ?? ''), $data['autoriza'] ?? null);
            break;
        case 'ausente':
            $r = cb_registro_ausente($feria, $turno());
            break;
        case 'emitir':
            $r = cb_registro_emitir($feria, $turno(), (string) ($data['foto'] ?? ''));
            break;
        default:
            cb_registro_api_error(400, 'accion_invalida');
    }
} catch (Throwable $e) {
    // Nunca se filtra el mensaje de PDO.
    error_log('CumpleClick registro-api ' . $data['accion'] . ': ' . $e->getMessage());
    cb_registro_api_error(503, 'service_unavailable');
}
if (!$r['ok']) {
    cb_registro_api_error((int) $r['code'], (string) $r['error']);
}
cb_registro_api_responder(200, $r);
