<?php
/**
 * Carnets para las funcionarias (AT-CUMPLECLICK-027, 2026-11-10): registro-carnets-api.php y sus funciones.
 *
 *  - la clave de carnets no es una clave de tablet, y las de tablet no abren los carnets (404 uniforme);
 *  - PIN malo 403, tope de 30 intentos por 15 min y luego 429 (aunque el PIN sea bueno);
 *  - plazo de fecha-1 a fecha+7, feria inactiva, feria sin marca de evento;
 *  - el listado trae solo carnets emitidos y sin borrar, en orden de número, con la URL de descarga;
 *  - cb_registro_borrar_voces y su llamada desde scripts/registro-borrar-vencidos.php.
 *
 * Nunca toca una base real: la SQLite vive en una carpeta temporal que se borra al final. Solo crea y borra archivos de
 * voz con el slug de prueba dentro de public/voz-registro/.
 */
if (PHP_SAPI !== 'cli') { exit(2); }
$raiz = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/cumpleclick-carnets-http-' . bin2hex(random_bytes(4));
mkdir($tmp . '/state', 0770, true);
mkdir($tmp . '/photos', 0770, true);
$puerto = 19700 + random_int(0, 200);
$base = 'http://127.0.0.1:' . $puerto;

$env = array_merge(getenv(), [
    'CC_STORAGE_MODE' => 'db', 'CC_PDO_DSN' => 'sqlite:' . $tmp . '/test.sqlite',
    'CC_APP_HMAC_KEY' => str_repeat('f', 64), 'CC_PUBLIC_BASE_URL' => $base,
    'CC_PHOTO_DIR' => $tmp . '/photos', 'CC_STATE_DIR' => $tmp . '/state',
    'CC_INVITATION_DIR' => $tmp . '/invitations',
    'CUMPLECLICK_CONFIG_FILE' => $tmp . '/no-config.php', 'CC_AJUSTES_PATH' => $tmp . '/ajustes.json',
    'CC_SMTP_HOST' => '',
    'CC_ADMIN_PASSWORD_HASH' => password_hash('clave-maestra-registro-1234', PASSWORD_DEFAULT),
]);
foreach ($env as $k => $v) { putenv($k . '=' . $v); }
require $raiz . '/public/lib.php';
require $raiz . '/public/lib.ferias.php';
require_once __DIR__ . '/_migraciones.php';
$pdo = cb_pdo();
cb_test_migrar_todo($pdo);

$tests = 0;
function f_check(bool $cond, string $msg): void { global $tests; $tests++; if (!$cond) { throw new RuntimeException('FAIL: ' . $msg); } }

require_once $raiz . '/public/lib.registro.php';
require_once $raiz . '/public/lib.sala.php';
$up029 = require $raiz . '/database/migrations/029_registro_turnos.php';
$up029($pdo);
f_check(cb_registro_listo(), 'las tablas del registro existen');

$zona = new DateTimeZone('America/Santiago');
$mas = static fn(int $dias): string => (new DateTimeImmutable('now', $zona))->modify(($dias >= 0 ? '+' : '') . $dias . ' day')->format('Y-m-d');
$hoy = $mas(0);
$base_ficha = [
    'nombre' => 'Registro de prueba', 'organizador' => 'Jardín de prueba', 'organizador_ig' => '', 'lugar' => 'Sala de prueba',
    'fecha' => $hoy, 'hora_inicio' => '10:00', 'mesa' => '', 'mundos_infantil' => ['hielo', 'spidey'], 'mundos_adulto' => ['hielo'],
    'retencion_dias' => 7, 'max_fotos' => 50, 'activa' => '1',
];
$nueva = static function (string $nombre, bool $evento = true) use ($base_ficha): array {
    [$datos, $errores] = cb_feria_validar(array_merge($base_ficha, ['nombre' => $nombre]));
    f_check($errores === [], "ficha de $nombre: " . implode(' ', $errores));
    $f = cb_feria_guardar($datos, null, 'test');
    if ($evento) { f_check(cb_registro_activar((int) $f['id']), "$nombre queda como evento"); }
    return $f;
};
$feria = $nueva('Carnets principal');
$feriaL = $nueva('Carnets tope de intentos');
$feriaI = $nueva('Carnets inactiva');
$feriaV = $nueva('Carnets plazo');
$feriaN = $nueva('Carnets sin evento', false);
$feriaS = $nueva('Carnets vencida y voces');
$slug = $feria['slug'];

// ── Funciones puras ─────────────────────────────────────────────────────────
$kt = cb_registro_clave($slug, 'totem');
$kc = cb_registro_clave($slug, 'cabina');
$kk = cb_registro_carnets_clave($slug);
f_check((bool) preg_match('/^[a-f0-9]{32}$/', $kk) && $kk !== $kt && $kk !== $kc && $kk === cb_registro_carnets_clave($slug)
    && $kk !== cb_registro_carnets_clave($feriaL['slug']), 'la clave de carnets: 32 hex, estable, distinta de tótem, cabina y de otra feria');
f_check(cb_registro_rol_de_clave($slug, $kk) === null && !in_array('carnets', CB_REGISTRO_ROLES, true), 'la clave de carnets no es un rol de tablet');
$pin = cb_registro_carnets_pin($slug);
f_check((bool) preg_match('/^\d{6}$/', $pin) && $pin === cb_registro_carnets_pin($slug) && $pin !== cb_registro_carnets_pin($feriaL['slug']), 'el PIN: 6 dígitos, estable, distinto por feria');
$ceros = false;
for ($i = 0; $i < 400 && !$ceros; $i++) {
    $p = cb_registro_carnets_pin('prueba-' . $i);
    f_check((bool) preg_match('/^\d{6}$/', $p), 'siempre 6 dígitos');
    $ceros = str_starts_with($p, '0');
}
f_check($ceros, 'el PIN conserva los ceros a la izquierda (hubo uno que empieza en 0 y sigue de 6 dígitos)');
$cuando = static fn(string $t) => new DateTimeImmutable($t, $zona);
f_check(!cb_registro_carnets_en_plazo(['fecha' => '2026-11-09'], $cuando('2026-11-07 23:59')) && cb_registro_carnets_en_plazo(['fecha' => '2026-11-09'], $cuando('2026-11-08 00:00'))
    && cb_registro_carnets_en_plazo(['fecha' => '2026-11-09'], $cuando('2026-11-16 23:59')) && !cb_registro_carnets_en_plazo(['fecha' => '2026-11-09'], $cuando('2026-11-17 00:00')),
    'plazo de carnets: fecha-1 a fecha+7 inclusive, corte a medianoche de Chile');

// ── Servidor ────────────────────────────────────────────────────────────────
$servidor = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $puerto, '-t', $raiz . '/public'],
    [0 => ['pipe', 'r'], 1 => ['file', $tmp . '/servidor.log', 'a'], 2 => ['file', $tmp . '/servidor.log', 'a']], $pipes, $raiz . '/public', $env);
$vozDir = $raiz . '/public/voz-registro/';
$vozCreadas = [];
register_shutdown_function(static function () use ($servidor, $tmp, &$vozCreadas): void {
    if (is_resource($servidor)) { proc_terminate($servidor); }
    foreach ($vozCreadas as $v) { @unlink($v); }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname()); }
    @rmdir($tmp);
});
for ($i = 0; $i < 50; $i++) {
    $s = @fsockopen('127.0.0.1', $puerto, $errno, $errstr, 0.2);
    if ($s) { fclose($s); break; }
    usleep(100000);
}

function pedir(string $metodo, string $ruta, ?array $json = null, array $cabeceras = []): array
{
    global $base;
    $cuerpo = $json !== null ? json_encode($json) : '';
    $ctx = stream_context_create(['http' => ['method' => $metodo, 'ignore_errors' => true, 'timeout' => 20,
        'header' => ($json !== null ? "Content-Type: application/json\r\nContent-Length: " . strlen($cuerpo) : '')
            . ($cabeceras ? ($json !== null ? "\r\n" : '') . implode("\r\n", $cabeceras) : ''),
        'content' => $cuerpo]]);
    $texto = (string) @file_get_contents($base . $ruta, false, $ctx);
    $estado = 0; $cab = [];
    foreach ($http_response_header ?? [] as $linea) {
        if (preg_match('/^HTTP\/\S+ (\d{3})/', $linea, $m)) { $estado = (int) $m[1]; }
        elseif (str_contains($linea, ':')) { [$n, $v] = explode(':', $linea, 2); $cab[strtolower(trim($n))] = trim($v); }
    }
    $data = json_decode($texto, true);
    return ['estado' => $estado, 'texto' => $texto, 'json' => is_array($data) ? $data : null, 'cab' => $cab];
}
function jpeg(int $semilla): string
{
    $im = imagecreatetruecolor(90, 160);
    imagefilledrectangle($im, 0, 0, 90, 160, imagecolorallocate($im, ($semilla * 37) % 255, 120, 200));
    ob_start(); imagejpeg($im, null, 85); return (string) ob_get_clean();
}
$api = static fn(array $c, string $clave, string $f): array => pedir('POST', '/registro-api.php', array_merge(['f' => $f], $c), ['X-Registro-Key: ' . $clave]);
$carnets = static fn($f, $pinEnviado, ?string $clave): array => pedir('POST', '/registro-carnets-api.php', ['f' => $f, 'pin' => $pinEnviado], $clave !== null ? ['X-Registro-Key: ' . $clave] : []);

echo "Carnets del Registro Civil por HTTP en $base\n";

// Un carnet emitido de punta a punta: número, llamar, validar, subir con la clave de cabina y emitir.
$emitir = static function (array $f, string $nombre, string $tramite, int $semilla) use ($api): array {
    $kcF = cb_registro_clave($f['slug'], 'cabina');
    $t = (int) ($api(['accion' => 'sacar', 'tramite' => $tramite, 'nombre' => $nombre], cb_registro_clave($f['slug'], 'totem'), $f['slug'])['json']['turno'] ?? 0);
    $api(['accion' => 'llamar'], $kcF, $f['slug']);
    $api(['accion' => 'validar', 'turno' => $t, 'nombre' => $nombre, 'autoriza' => true], $kcF, $f['slug']);
    $sub = pedir('POST', '/upload.php', ['party' => $f['slug'], 'name' => 'A-000', 'registro_turno' => $t,
        'image' => 'data:image/jpeg;base64,' . base64_encode(jpeg($semilla))], ['X-Registro-Key: ' . $kcF]);
    preg_match('/t=([a-f0-9]{32})/', (string) ($sub['json']['url'] ?? ''), $m);
    $token = $m[1] ?? '';
    $e = $api(['accion' => 'emitir', 'turno' => $t, 'foto' => $token], $kcF, $f['slug']);
    f_check($t > 0 && $token !== '' && $e['estado'] === 200, "carnet de $nombre emitido (turno, foto y emitir)");
    return ['turno' => $t, 'token' => $token];
};
$ana = $emitir($feria, 'Ana Prueba', 'cedula', 1);
$beto = $emitir($feria, 'Beto Prueba', 'nacimiento', 2);
$cami = $emitir($feria, 'Cami Prueba', 'amistad', 3);
$borr = $emitir($feria, 'Borrado Prueba', 'cedula', 4);
$pdo->prepare('UPDATE cc_photos SET deleted_at = ? WHERE access_token = ?')->execute([gmdate('Y-m-d H:i:s'), $borr['token']]);
// Uno en atención (no emitido) y otro en espera: no deben salir.
$api(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Enespera Prueba'], cb_registro_clave($slug, 'totem'), $slug);
$api(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Enatencion Prueba'], cb_registro_clave($slug, 'totem'), $slug);
$api(['accion' => 'llamar'], $kc, $slug);
f_check((int) $pdo->query("SELECT COUNT(*) FROM cc_registro_turnos WHERE feria_id = {$feria['id']} AND estado <> 'emitido'")->fetchColumn() === 2, 'preparación: 2 turnos sin emitir');

// ── La función ──────────────────────────────────────────────────────────────
$lista = cb_registro_carnets((int) $feria['id']);
f_check(count($lista) === 3, 'cb_registro_carnets: solo los 3 emitidos con foto viva (sin el borrado, el de atención ni el que espera): ' . count($lista));
f_check(array_map(static fn($e) => preg_replace('/ · \d{2}-\d{2}$/u', '', $e), array_column($lista, 'etiqueta')) === ['A-001', 'B-001', 'C-001'] && preg_match('/ · \d{2}-\d{2}$/u', array_column($lista, 'etiqueta')[0]) && array_column($lista, 'nombre') === ['Ana Prueba', 'Beto Prueba', 'Cami Prueba'], 'en orden de número, con etiqueta y nombre');
f_check(array_column($lista, 'token') === [$ana['token'], $beto['token'], $cami['token']], 'el token es el de la foto subida');
f_check(cb_registro_carnets((int) $feriaL['id']) === [], 'una feria sin carnets da lista vacía');

// ── La clave de carnets no abre las tablets; las de tablet no abren los carnets ──
f_check($api(['accion' => 'llamar'], $kk, $slug)['estado'] === 404, 'la clave de carnets no sirve en registro-api.php (POST)');
f_check(pedir('GET', '/registro-api.php?f=' . rawurlencode($slug), null, ['X-Registro-Key: ' . $kk])['estado'] === 404, 'ni por GET');
f_check($api(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Intruso'], $kk, $slug)['estado'] === 404, 'ni para sacar número');
$subK = pedir('POST', '/upload.php', ['party' => $slug, 'name' => 'x', 'registro_turno' => $ana['turno'], 'image' => 'data:image/jpeg;base64,' . base64_encode(jpeg(9))], ['X-Registro-Key: ' . $kk]);
f_check($subK['estado'] === 403, 'ni en upload.php: ' . $subK['estado']);
foreach (['tótem' => $kt, 'cabina' => $kc] as $quien => $clave) {
    $r = $carnets($slug, $pin, $clave);
    f_check($r['estado'] === 404 && ($r['json']['error'] ?? '') === 'no_disponible', "la clave de $quien en carnets-api: 404 no_disponible");
}
f_check($carnets($slug, $pin, null)['estado'] === 404 && $carnets($slug, $pin, 'x' . substr($kk, 1))['estado'] === 404, 'sin clave o con clave mala: 404');
f_check($carnets($feriaN['slug'], $pin, cb_registro_carnets_clave($feriaN['slug']))['estado'] === 404, 'una feria sin marca de evento: 404 aunque la clave sea la suya');
f_check($carnets('no-existe-esta-feria', $pin, $kk)['estado'] === 404 && $carnets('', $pin, $kk)['estado'] === 404, 'feria inexistente: 404');
f_check($carnets($feriaL['slug'], $pin, $kk)['estado'] === 404, 'la clave de otra feria no sirve');

// ── Forma de la petición ────────────────────────────────────────────────────
f_check(pedir('GET', '/registro-carnets-api.php?f=' . rawurlencode($slug), null, ['X-Registro-Key: ' . $kk])['estado'] === 405, 'GET: 405');
f_check(pedir('POST', '/registro-carnets-api.php', ['f' => $slug], ['X-Registro-Key: ' . $kk])['estado'] === 400, 'sin pin: 400');
f_check(pedir('POST', '/registro-carnets-api.php', ['f' => $slug, 'pin' => 123456], ['X-Registro-Key: ' . $kk])['estado'] === 400, 'pin numérico (no texto): 400');
f_check(pedir('POST', '/registro-carnets-api.php', ['f' => [$slug], 'pin' => $pin], ['X-Registro-Key: ' . $kk])['estado'] === 400, 'f como arreglo: 400');

// ── PIN y listado (feria principal: 2 intentos contados) ────────────────────
$malo = $carnets($slug, $pin === '000000' ? '000001' : '000000', $kk);
f_check($malo['estado'] === 403 && ($malo['json']['error'] ?? '') === 'pin_incorrecto' && !str_contains($malo['texto'], 'Ana'), 'PIN malo: 403 pin_incorrecto y sin datos');
$ok = $carnets($slug, $pin, $kk);
f_check($ok['estado'] === 200 && ($ok['json']['ok'] ?? false) === true, 'PIN bueno con la clave de carnets: 200');
f_check(($ok['json']['feria'] ?? '') === 'Carnets principal' && ($ok['json']['institucion'] ?? '') === 'Jardín de prueba', 'trae el nombre de la feria y la institución');
$c = $ok['json']['carnets'] ?? [];
f_check(count($c) === 3 && array_map(static fn($e) => preg_replace('/ · \d{2}-\d{2}$/u', '', $e), array_column($c, 'etiqueta')) === ['A-001', 'B-001', 'C-001'] && preg_match('/ · \d{2}-\d{2}$/u', array_column($c, 'etiqueta')[0]) && array_column($c, 'nombre') === ['Ana Prueba', 'Beto Prueba', 'Cami Prueba'], 'lista solo los 3 emitidos y vivos, en orden');
f_check(array_column($c, 'url') === ['ver.php?t=' . $ana['token'] . '&download=1', 'ver.php?t=' . $beto['token'] . '&download=1', 'ver.php?t=' . $cami['token'] . '&download=1'], 'cada url es ver.php?t=<token>&download=1');
f_check(!str_contains($ok['texto'], 'Borrado') && !str_contains($ok['texto'], 'Enespera') && !str_contains($ok['texto'], 'Enatencion') && !str_contains($ok['texto'], $borr['token']), 'sin el carnet borrado ni los turnos sin emitir');
$h = $ok['cab'];
f_check(str_contains($h['cache-control'] ?? '', 'no-store') && ($h['vary'] ?? '') === 'X-Registro-Key' && ($h['x-content-type-options'] ?? '') === 'nosniff'
    && str_contains($h['x-robots-tag'] ?? '', 'noindex') && str_contains($h['content-type'] ?? '', 'application/json'), 'cabeceras: no-store, Vary, nosniff, noindex, JSON');
$dl = pedir('GET', '/' . $c[0]['url']);
f_check($dl['estado'] === 200 && str_contains($dl['cab']['content-disposition'] ?? '', 'attachment') && str_starts_with($dl['texto'], "\xFF\xD8"), 'la url de descarga entrega el JPEG como adjunto');

// ── Plazo y feria inactiva ──────────────────────────────────────────────────
$kV = cb_registro_carnets_clave($feriaV['slug']); $pV = cb_registro_carnets_pin($feriaV['slug']);
$fijar = static function (int $id, string $fecha) use ($pdo): void { $pdo->prepare('UPDATE cc_ferias SET fecha = ? WHERE id = ?')->execute([$fecha, $id]); };
foreach ([[$mas(-7), 200, 'fecha+7 todavía sirve'], [$mas(1), 200, 'un día antes ya sirve'], [$mas(-8), 404, 'fecha+8: vencido'], [$mas(2), 404, 'dos días antes: todavía no']] as [$fecha, $esperado, $que]) {
    $fijar((int) $feriaV['id'], $fecha);
    $r = $carnets($feriaV['slug'], $pV, $kV);
    f_check($r['estado'] === $esperado && ($esperado === 200 || ($r['json']['error'] ?? '') === 'no_disponible'), "plazo de carnets, $que: " . $r['estado']);
}
// La operación de las tablets sigue en fecha±1: a 3 días de la feria los carnets sirven y la cabina no.
$fijar((int) $feriaV['id'], $mas(-3));
f_check($carnets($feriaV['slug'], $pV, $kV)['estado'] === 200 && $api(['accion' => 'llamar'], cb_registro_clave($feriaV['slug'], 'cabina'), $feriaV['slug'])['estado'] === 404, 'a 3 días de la feria: los carnets sirven y las tablets ya no');
$pdo->prepare('UPDATE cc_ferias SET activa = 0 WHERE id = ?')->execute([$feriaI['id']]);
$r = $carnets($feriaI['slug'], cb_registro_carnets_pin($feriaI['slug']), cb_registro_carnets_clave($feriaI['slug']));
f_check($r['estado'] === 404 && ($r['json']['error'] ?? '') === 'no_disponible', 'feria inactiva: 404 aunque la clave y el PIN sean buenos');

// ── Tope de intentos de PIN: 30 por 15 min, y bloqueado no adivina ───────────
$kL = cb_registro_carnets_clave($feriaL['slug']); $pL = cb_registro_carnets_pin($feriaL['slug']);
$maloL = $pL === '000000' ? '000001' : '000000';
$estados = [];
for ($i = 0; $i < 30; $i++) { $estados[] = $carnets($feriaL['slug'], $maloL, $kL)['estado']; }
f_check($estados === array_fill(0, 30, 403), '30 PIN malos: 30 veces 403');
$r9 = $carnets($feriaL['slug'], $maloL, $kL);
f_check($r9['estado'] === 429 && ($r9['json']['error'] ?? '') === 'rate_limited' && (int) ($r9['json']['retry_after'] ?? 0) > 0 && isset($r9['cab']['retry-after']), 'el intento 31: 429 con retry_after');
$r10 = $carnets($feriaL['slug'], $pL, $kL);
f_check($r10['estado'] === 429 && !str_contains($r10['texto'], '"carnets"'), 'bloqueado, ni el PIN bueno pasa');
f_check($carnets($slug, $pin, $kk)['estado'] === 200, 'el bloqueo es por feria: la principal sigue sirviendo');

// ── ver.php: los carnets solo se sirven con la feria abierta y en plazo (interruptor de incidente) ──
$verHtml = static fn(string $t): array => pedir('GET', '/ver.php?t=' . $t);
$verJpg = static fn(string $t): array => pedir('GET', '/ver.php?t=' . $t . '&download=1');
$r = $verJpg($ana['token']); $rh = $verHtml($ana['token']);
f_check($r['estado'] === 200 && $rh['estado'] === 200, 'dentro del plazo y con la feria activa, ver.php sirve el carnet (imagen y página)');
f_check(($r['cab']['cache-control'] ?? '') === 'private, no-store, no-transform' && ($rh['cab']['cache-control'] ?? '') === 'private, no-store, no-transform', 'la foto de Registro Civil va con private, no-store, no-transform (descarga y página)');
$pdo->prepare('UPDATE cc_ferias SET activa = 0 WHERE id = ?')->execute([$feria['id']]);
f_check($verJpg($ana['token'])['estado'] === 404 && $verHtml($ana['token'])['estado'] === 404, 'feria inactiva: ver.php da 404 (imagen y página)');
$pdo->prepare('UPDATE cc_ferias SET activa = 1 WHERE id = ?')->execute([$feria['id']]);
f_check($verJpg($ana['token'])['estado'] === 200, 'al reactivarla vuelve a servir');
$fijar((int) $feria['id'], $mas(-8));
f_check($verJpg($ana['token'])['estado'] === 404 && $verHtml($ana['token'])['estado'] === 404, 'fuera de plazo (fecha+8): 404');
$fijar((int) $feria['id'], $mas(-7));
f_check($verJpg($ana['token'])['estado'] === 200, 'en fecha+7 todavía sirve');
$fijar((int) $feria['id'], $mas(2));
f_check($verJpg($ana['token'])['estado'] === 404, 'dos días antes de la feria: 404');
$fijar((int) $feria['id'], $hoy);
f_check($verJpg($ana['token'])['estado'] === 200, 'restaurada la fecha, sirve');
f_check($verJpg(str_repeat('0', 32))['estado'] === 404, 'un token que no existe sigue dando 404');
// Una fiesta sin marca de Registro Civil no cambia: ni plazo ni feria inactiva la afectan, y conserva su caché de siempre.
$subN = pedir('POST', '/upload.php', ['party' => $feriaN['slug'], 'name' => 'normal', 'image' => 'data:image/jpeg;base64,' . base64_encode(jpeg(7))]);
preg_match('/t=([a-f0-9]{32})/', (string) ($subN['json']['url'] ?? ''), $mN);
$tokN = $mN[1] ?? '';
f_check($tokN !== '', 'foto de una fiesta normal subida');
$fijar((int) $feriaN['id'], $mas(-40));
$pdo->prepare('UPDATE cc_ferias SET activa = 0 WHERE id = ?')->execute([$feriaN['id']]);
$rN = $verJpg($tokN);
f_check($rN['estado'] === 200 && ($rN['cab']['cache-control'] ?? '') === 'private, max-age=3600' && $verHtml($tokN)['estado'] === 200, 'foto normal: 200 y la cabecera de siempre, aunque su feria esté vencida e inactiva');

// ── sala.php no entrega fotos de una feria ───────────────────────────────────
$sala = cb_sala_crear('Anfitriona', '203.0.113.9');
$sf = cb_sala_fotos($sala['codigo'], $sala['anfitrion'], $slug, '1234');
f_check(!$sf['ok'] && $sf['error'] === 'fiesta_no_existe' && $sf['http'] === 404, 'cb_sala_fotos sobre la fiesta de una feria: 404 antes de mirar el PIN');
$sf2 = cb_sala_fotos($sala['codigo'], $sala['anfitrion'], $feriaV['slug'], '0000');
f_check(!$sf2['ok'] && $sf2['http'] === 404 && !isset($sf2['fotos']), 'ni con otro PIN ni en otra feria entrega fotos');

// ── cb_registro_borrar_voces ────────────────────────────────────────────────
$huella = static fn(string $n): string => substr(hash('sha256', $n), 0, 16);
$crear = static function (string $nombre) use ($vozDir, &$vozCreadas): string {
    $r = $vozDir . $nombre; file_put_contents($r, 'x'); $vozCreadas[] = $r; return $r;
};
$sl = $feriaS['slug'];
$v1 = $crear('n-' . $sl . '-' . $huella('Ana') . '.mp3'); $v2 = $crear('n-' . $sl . '-' . $huella('Beto') . '.mp3');
$vb = $crear('bienvenida-' . $sl . '.mp3');
$vOtra = $crear('n-' . $sl . '-sur-' . $huella('Ana') . '.mp3');          // de una feria cuyo slug empieza igual
$vOtraB = $crear('bienvenida-' . $sl . '-sur.mp3');
$vGen = $vozDir . 'bienvenida.mp3';
$genExistia = is_file($vGen);
f_check(cb_registro_borrar_voces('../' . $sl) === 0 && cb_registro_borrar_voces('A*') === 0 && cb_registro_borrar_voces('') === 0 && is_file($v1), 'un slug con caracteres raros no borra nada');
f_check(cb_registro_borrar_voces($sl) === 3 && !is_file($v1) && !is_file($v2) && !is_file($vb), 'borra las voces con nombre y la bienvenida de ESE slug (3)');
f_check(is_file($vOtra) && is_file($vOtraB) && is_file($vGen) === $genExistia, 'no toca las de una feria con slug parecido ni la bienvenida genérica');
f_check(cb_registro_borrar_voces($sl) === 0, 'repetir no borra nada más');

// ── scripts/registro-borrar-vencidos.php borra las voces al aplicar ────────
$tS = (int) ($api(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Vencida Prueba'], cb_registro_clave($sl, 'totem'), $sl)['json']['turno'] ?? 0);
f_check($tS > 0, 'la feria vencida tiene un turno');
$pdo->prepare('UPDATE cc_registro_turnos SET created_at = ? WHERE feria_id = ?')->execute([gmdate('Y-m-d H:i:s', time() - 8 * 86400), $feriaS['id']]);
$w1 = $crear('n-' . $sl . '-' . $huella('Ana') . '.mp3'); $wb = $crear('bienvenida-' . $sl . '.mp3');
$correr = static function (array $args) use ($raiz, $env): array {
    $proc = proc_open(array_merge([PHP_BINARY, $raiz . '/scripts/registro-borrar-vencidos.php'], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tub, $raiz, $env);
    $salida = stream_get_contents($tub[1]) . stream_get_contents($tub[2]);
    $codigo = proc_close($proc);
    clearstatcache(true);
    return ['codigo' => $codigo, 'salida' => $salida];
};
$seco = $correr([]);
f_check($seco['codigo'] === 0 && is_file($w1) && is_file($wb), 'dry-run: las voces siguen');
$real = $correr(['--apply']);
f_check($real['codigo'] === 0 && !is_file($w1) && !is_file($wb) && is_file($vOtra), '--apply: se borran las voces de la feria vencida y no las de otra');
f_check(str_contains($real['salida'], '2 archivos de voz borrados') && !str_contains($real['salida'], 'Vencida') && !str_contains($real['salida'], 'Ana'), 'y la salida da el conteo sin nombres');

echo "OK: $tests comprobaciones\n";
