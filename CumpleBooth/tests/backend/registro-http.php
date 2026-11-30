<?php
/**
 * Registro Civil del Jardín de punta a punta (AT-CUMPLECLICK-027, 2026-11-09):
 *
 *  - migración 029 repetible;
 *  - clave mala o feria cerrada: 404 sin distinguir; la fila con nombres es solo de la cabina; el tótem recibe el nombre del
 *    llamado y la lista cerrada de niños;
 *  - sacar, llamar (idempotente y seguro ante dos llamadas), validar con autorización, ausente y emitir;
 *  - emitir rechaza una foto de otra feria o ya ligada a otro número;
 *  - scripts/registro-borrar-vencidos.php: dry-run no toca nada; --apply borra solo ferias vencidas que tienen turnos.
 *
 * Nunca toca una base real: la SQLite vive en una carpeta temporal que se borra al final.
 */
if (PHP_SAPI !== 'cli') { exit(2); }
$raiz = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/cumpleclick-registro-http-' . bin2hex(random_bytes(4));
mkdir($tmp . '/state', 0770, true);
mkdir($tmp . '/photos', 0770, true);
$puerto = 19400 + random_int(0, 200);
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

// ── Migración 029 ─────────────────────────────────────────────────────────────
$up029 = require $raiz . '/database/migrations/029_registro_turnos.php';
$up029($pdo); $up029($pdo);
require_once $raiz . '/public/lib.registro.php';
f_check(cb_registro_listo(), 'la tabla de turnos existe y la migración se puede repetir');

$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santiago')))->format('Y-m-d');
f_check(cb_save_parties(['parties' => ['luciano-spidey' => [
    'nombre' => 'Luciano', 'tema' => 'spidey', 'fecha' => $hoy, 'activa' => true,
    'invitados' => [['name' => 'Ana', 'g' => 'f']], 'creada' => gmdate('Y-m-d H:i:s'),
]]]), 'fiesta normal creada');
$base_ficha = [
    'nombre' => 'Registro de prueba', 'organizador' => 'Jardín de prueba', 'organizador_ig' => '', 'lugar' => 'Sala de prueba',
    'fecha' => $hoy, 'hora_inicio' => '10:00', 'mesa' => '', 'mundos_infantil' => ['hielo', 'spidey'], 'mundos_adulto' => ['hielo'],
    'retencion_dias' => 7, 'max_fotos' => 50, 'activa' => '1',
];
[$datos, $errores] = cb_feria_validar($base_ficha);
f_check($errores === [], 'ficha valida: ' . implode(' ', $errores));
$feria = cb_feria_guardar($datos, null, 'test');
$slug = $feria['slug'];
[$datosB] = cb_feria_validar(array_merge($base_ficha, ['nombre' => 'Registro vencido']));
$feriaB = cb_feria_guardar($datosB, null, 'test');
[$datosC] = cb_feria_validar(array_merge($base_ficha, ['nombre' => 'Feria sin registro']));
$feriaC = cb_feria_guardar($datosC, null, 'test');
$kt = cb_registro_clave($slug, 'totem');
$kc = cb_registro_clave($slug, 'cabina');
f_check((bool) preg_match('/^[a-f0-9]{32}$/', $kt) && (bool) preg_match('/^[a-f0-9]{32}$/', $kc) && $kt !== $kc, 'dos claves de 32 hex, distintas por rol');
f_check(!cb_registro_es_evento((int) $feria['id']) && !cb_registro_es_evento((int) $feriaB['id']), 'una feria nueva no está marcada como Registro Civil');
f_check(cb_registro_activar(999999) === false, 'activar una feria que no existe devuelve false');
f_check(cb_registro_activar((int) $feria['id']) && cb_registro_activar((int) $feria['id']) && cb_registro_es_evento((int) $feria['id']), 'activar desde la función del admin marca la feria (y se puede repetir)');
f_check(cb_registro_activar((int) $feriaB['id']) && cb_registro_es_evento((int) $feriaB['id']) && !cb_registro_es_evento((int) $feriaC['id']), 'A y B quedan marcadas; C no');
f_check(cb_registro_rol_de_clave($slug, $kt) === 'totem' && cb_registro_rol_de_clave($slug, $kc) === 'cabina' && cb_registro_rol_de_clave($slug, '') === null, 'el rol sale de la clave');

// ── Servidor ────────────────────────────────────────────────────────────────
$servidor = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $puerto, '-t', $raiz . '/public'],
    [0 => ['pipe', 'r'], 1 => ['file', $tmp . '/servidor.log', 'a'], 2 => ['file', $tmp . '/servidor.log', 'a']], $pipes, $raiz . '/public', $env);
register_shutdown_function(static function () use ($servidor, $tmp): void {
    if (is_resource($servidor)) { proc_terminate($servidor); }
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
    $estado = 0;
    foreach ($http_response_header ?? [] as $linea) {
        if (preg_match('/^HTTP\/\S+ (\d{3})/', $linea, $m)) { $estado = (int) $m[1]; }
    }
    $data = json_decode($texto, true);
    return ['estado' => $estado, 'texto' => $texto, 'json' => is_array($data) ? $data : null];
}

function jpeg(int $semilla): string
{
    $im = imagecreatetruecolor(90, 160);
    imagefilledrectangle($im, 0, 0, 90, 160, imagecolorallocate($im, ($semilla * 37) % 255, 120, 200));
    ob_start(); imagejpeg($im, null, 85); return (string) ob_get_clean();
}

function subir(string $party, int $semilla, ?string $reserva = null, ?string $clave = null, $turno = null): array
{
    $cuerpo = ['party' => $party, 'name' => 'visita', 'image' => 'data:image/jpeg;base64,' . base64_encode(jpeg($semilla))];
    if ($reserva !== null) { $cuerpo['feria_reserva'] = $reserva; }
    if ($turno !== null) { $cuerpo['registro_turno'] = $turno; }
    return pedir('POST', '/upload.php', $cuerpo, $clave !== null ? ['X-Registro-Key: ' . $clave] : []);
}


echo "Registro Civil por HTTP en $base\n";
$q = static fn(?string $f = null): string => '/registro-api.php?f=' . rawurlencode($f ?? $GLOBALS['slug']);
$get = static fn(?string $clave, ?string $f = null, string $extra = ''): array => pedir('GET', $GLOBALS['q']($f) . $extra, null, $clave !== null ? ['X-Registro-Key: ' . $clave] : []);
$post = static fn(array $c, ?string $clave = '__cabina', ?string $f = null): array => pedir('POST', '/registro-api.php', array_merge(['f' => $f ?? $GLOBALS['slug']], $c),
    $clave === null ? [] : ['X-Registro-Key: ' . ($clave === '__cabina' ? $GLOBALS['kc'] : $clave)]);
$tokenDe = static function (array $subida): string { preg_match('/t=([a-f0-9]{32})/', (string) ($subida['json']['url'] ?? ''), $m); return $m[1] ?? ''; };

// ── Acceso ──────────────────────────────────────────────────────────────────
$r = $get('x' . substr($kc, 1));
f_check($r['estado'] === 404 && ($r['json']['error'] ?? '') === 'no_disponible', 'clave mala: 404 no_disponible');
f_check($get(null)['estado'] === 404, 'sin clave: 404');
f_check(pedir('GET', $q() . '&k=' . rawurlencode($kc))['estado'] === 404 && pedir('GET', $q() . '&k=' . rawurlencode($kt))['estado'] === 404, 'la clave por la URL ya no sirve');
f_check($post(['accion' => 'llamar', 'k' => $kc], null)['estado'] === 404, 'ni en el cuerpo');
f_check($get($kc, 'luciano-spidey')['estado'] === 404, 'una fiesta que no es feria: 404');
$kcC = cb_registro_clave($feriaC['slug'], 'cabina');
f_check($get($kcC, $feriaC['slug'])['estado'] === 404 && $get(cb_registro_clave($feriaC['slug'], 'totem'), $feriaC['slug'])['estado'] === 404
    && $post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Zoe'], $kcC, $feriaC['slug'])['estado'] === 404, 'una feria sin marca no tiene API de registro, ni con sus claves válidas');
// Valores que no son texto: 400 limpio, sin warnings.
$arr = pedir('GET', '/registro-api.php?f[]=x', null, ['X-Registro-Key: ' . $kc]);
f_check($arr['estado'] === 400 && is_array($arr['json']) && !str_contains($arr['texto'], 'Warning'), 'f[] por GET: 400 sin warnings');
foreach ([['f', ['x']], ['f', 7], ['nombre', ['Ana']], ['tramite', 5], ['nombre', null]] as [$campo, $valor]) {
    $x = $post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Ana', $campo => $valor]);
    f_check($x['estado'] === 400 && is_array($x['json']) && !str_contains($x['texto'], 'Warning'), "POST con $campo no-texto: 400 sin warnings");
}
f_check($get(cb_registro_clave($feriaC['slug'], 'cabina'))['estado'] === 404, 'la clave de otra feria no sirve');
f_check($post(['accion' => 'llamar'], 'malaclave')['estado'] === 404, 'POST con clave mala: 404');
f_check($get(strtoupper($kc))['estado'] === 404, 'la clave distingue mayúsculas');
$r = $get($kt);
f_check($r['estado'] === 200 && array_key_exists('llamando', $r['json']) && $r['json']['llamando'] === null && $r['json']['fila'] === [] && $r['json']['en_espera'] === 0 && $r['json']['emitidos'] === 0, 'feria vacía: nadie llamando, fila vacía');
f_check(($r['json']['evento']['nombre'] ?? '') === 'Registro de prueba' && ($r['json']['evento']['organizador'] ?? '') === 'Jardín de prueba'
    && ($r['json']['evento']['fecha_texto'] ?? '') === cb_feria_fecha_texto($hoy), 'trae el evento');
f_check(pedir('PUT', $q(), null, ['X-Registro-Key: ' . $kc])['estado'] === 405, 'otro método: 405');

// ── sacar ───────────────────────────────────────────────────────────────────
f_check($post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => ''])['estado'] === 422, 'sin nombre: 422');
f_check($post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => '<<>> 123'])['estado'] === 422, 'un nombre sin letras queda vacío: 422');
f_check($post(['accion' => 'sacar', 'tramite' => 'pasaporte', 'nombre' => 'Sofía'])['estado'] === 400, 'trámite inválido: 400');
f_check($post(['accion' => 'otra'])['estado'] === 400, 'acción desconocida: 400');
$s1 = $post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Sofía']);
$s2 = $post(['accion' => 'sacar', 'tramite' => 'nacimiento', 'nombre' => 'Tomás 😀 <>']);
$s3 = $post(['accion' => 'sacar', 'tramite' => 'amistad', 'nombre' => 'Ana']);
f_check(($s1['json']['etiqueta'] ?? '') === 'A-001' && ($s2['json']['etiqueta'] ?? '') === 'B-001' && ($s3['json']['etiqueta'] ?? '') === 'C-001', 'cada trámite lleva su propio contador');
f_check(($s1['json']['delante'] ?? -1) === 0 && ($s2['json']['delante'] ?? -1) === 1 && ($s3['json']['delante'] ?? -1) === 2, 'cuántos hay delante');
$t1 = (int) $s1['json']['turno']; $t2 = (int) $s2['json']['turno']; $t3 = (int) $s3['json']['turno'];
f_check((string) $pdo->query("SELECT nombre FROM cc_feria_fotos WHERE numero = 2 AND feria_id = {$feria['id']}")->fetchColumn() === 'Tomás', 'el nombre se limpia y vive en cc_feria_fotos');
f_check((string) $pdo->query("SELECT theme_slug FROM cc_feria_fotos WHERE numero = 1 AND feria_id = {$feria['id']}")->fetchColumn() === 'hielo', 'usa el primer mundo infantil');

// ── Pantallas: el tótem no ve nombres ───────────────────────────────────────
$totem = $get($kt);
f_check($totem['json']['en_espera'] === 3 && count($totem['json']['fila']) === 3 && $totem['json']['fila'][0]['etiqueta'] === 'A-001', 'fila en orden de número');
f_check(!str_contains($totem['texto'], 'Sofía') && !str_contains($totem['texto'], 'Tomás') && !str_contains($totem['texto'], '"nombre":"Ana"'), 'el tótem no recibe ningún nombre');
$pidePantalla = $get($kt, null, '&pantalla=cabina');
f_check(!str_contains($pidePantalla['texto'], 'Sofía') && !str_contains($pidePantalla['texto'], 'Tomás'), 'la clave de tótem no recibe nombres aunque pida pantalla=cabina');
f_check(($get($kc, null, '&pantalla=totem')['json']['fila'][0]['nombre'] ?? '') === 'Sofía', 'la clave de cabina ve nombres: manda la clave, no el parámetro');
$cabina = $get($kc);
f_check(($cabina['json']['fila'][0]['nombre'] ?? '') === 'Sofía' && ($cabina['json']['fila'][1]['nombre'] ?? '') === 'Tomás', 'la cabina sí ve los nombres');

// ── La clave de tótem solo saca números ────────────────────────────────────
f_check($post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Bruno'], $kt)['estado'] === 200, 'con clave de tótem se puede sacar número');
$bruno = (int) $pdo->query("SELECT t.id FROM cc_registro_turnos t JOIN cc_feria_fotos ff ON ff.id = t.feria_foto_id WHERE ff.nombre = 'Bruno'")->fetchColumn();
foreach ([['llamar', []], ['validar', ['turno' => $t1, 'nombre' => 'X', 'autoriza' => true]], ['ausente', ['turno' => $t1]], ['emitir', ['turno' => $t1, 'foto' => str_repeat('a', 32)]]] as [$accion, $extra]) {
    $x = $post(array_merge(['accion' => $accion], $extra), $kt);
    f_check($x['estado'] === 404 && ($x['json']['error'] ?? '') === 'no_disponible', "con clave de tótem, $accion: 404 no_disponible");
}
f_check((string) $pdo->query("SELECT estado FROM cc_registro_turnos WHERE id = $t1")->fetchColumn() === 'espera', 'y no cambió nada');
$pdo->prepare('DELETE FROM cc_registro_turnos WHERE id = ?')->execute([$bruno]);   // Bruno fue solo para esta prueba

// ── llamar ──────────────────────────────────────────────────────────────────
// Credencial de funcionaria: solo la cabina, aparte de la fila.
f_check($post(['accion' => 'funcionaria', 'nombre' => 'Berta'], $kt)['estado'] === 404, 'funcionaria con clave de tótem: 404');
f_check($post(['accion' => 'sacar', 'tramite' => 'funcionaria', 'nombre' => 'Berta'])['estado'] === 400, 'sacar no acepta el trámite de funcionaria');
f_check($post(['accion' => 'sacar', 'tramite' => 'funcionaria', 'nombre' => 'Berta'], $kt)['estado'] === 400, 'ni con clave de tótem');
f_check($post(['accion' => 'funcionaria', 'nombre' => ''])['estado'] === 422, 'funcionaria sin nombre: 422');
$fun = $post(['accion' => 'funcionaria', 'nombre' => 'Berta']);
f_check($fun['estado'] === 200 && ($fun['json']['llamando']['tramite'] ?? '') === 'funcionaria' && ($fun['json']['llamando']['estado'] ?? '') === 'llamado'
    && str_starts_with((string) ($fun['json']['llamando']['etiqueta'] ?? ''), 'F-') && ($fun['json']['llamando']['nombre'] ?? '') === 'Berta', 'funcionaria entra directo a atención con letra F');
f_check($post(['accion' => 'funcionaria', 'nombre' => 'Olga'])['estado'] === 409, 'con un turno en curso no se abre otra credencial');
f_check($post(['accion' => 'ausente', 'turno' => (int) $fun['json']['llamando']['turno']])['estado'] === 200, 'la credencial se puede cancelar');

$l1 = $post(['accion' => 'llamar']);
f_check(($l1['json']['llamando']['turno'] ?? 0) === $t1 && ($l1['json']['llamando']['estado'] ?? '') === 'llamado' && ($l1['json']['llamando']['nombre'] ?? '') === 'Sofía', 'llama al menor número');
$l2 = $post(['accion' => 'llamar']);
f_check(($l2['json']['llamando']['turno'] ?? 0) === $t1, 'llamar otra vez devuelve el mismo turno');
f_check((int) $pdo->query("SELECT COUNT(*) FROM cc_registro_turnos WHERE feria_id = {$feria['id']} AND estado IN ('llamado','atencion')")->fetchColumn() === 1, 'solo hay un turno llamado');
// La escritura condicional se niega a llamar a un segundo mientras otro está llamado (lo que protege de dos llamadas simultáneas).
$forzar = $pdo->prepare("UPDATE cc_registro_turnos SET estado = 'llamado' WHERE id = ? AND feria_id = ? AND estado = 'espera'
    AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM cc_registro_turnos WHERE feria_id = ? AND estado IN ('llamado','atencion')) activo)");
$forzar->execute([$t2, $feria['id'], $feria['id']]);
f_check($forzar->rowCount() === 0, 'el UPDATE condicional no llama a un segundo turno');
$tot = $get($kt);
f_check(($tot['json']['llamando']['etiqueta'] ?? '') === 'A-001' && !array_key_exists('nombre', $tot['json']['llamando']) && $tot['json']['en_espera'] === 2, 'un nombre escrito a mano no llega al tótem: se anuncia por el número');
f_check(!array_key_exists('nombre', $tot['json']['fila'][0] ?? ['nombre' => 1]) && !str_contains($tot['texto'], 'Tomás'), 'pero la fila de espera sigue sin nombres en el tótem');

// ── validar ─────────────────────────────────────────────────────────────────
f_check($post(['accion' => 'validar', 'turno' => $t1, 'nombre' => 'Sofía'])['estado'] === 422, 'validar sin autoriza: 422');
$v = $post(['accion' => 'validar', 'turno' => $t1, 'nombre' => 'Sofía', 'autoriza' => false]);
f_check($v['estado'] === 422 && ($v['json']['error'] ?? '') === 'falta_autorizacion', 'autoriza false: falta_autorizacion');
f_check($post(['accion' => 'validar', 'turno' => $t1, 'nombre' => 'Sofía', 'autoriza' => 'true'])['estado'] === 422, 'autoriza como texto no vale: tiene que ser true');
f_check($post(['accion' => 'validar', 'turno' => $t2, 'nombre' => 'Tomás', 'autoriza' => true])['estado'] === 409, 'validar un turno que no fue llamado: 409');
f_check($post(['accion' => 'validar', 'turno' => 999999, 'nombre' => 'X', 'autoriza' => true])['estado'] === 404, 'turno inexistente: 404');
f_check($post(['accion' => 'validar', 'nombre' => 'X', 'autoriza' => true])['estado'] === 400, 'sin turno: 400');
f_check((string) $pdo->query("SELECT autorizado_at FROM cc_registro_turnos WHERE id = $t1")->fetchColumn() === '', 'sin validar no hay autorización guardada');
$v = $post(['accion' => 'validar', 'turno' => $t1, 'nombre' => 'Sofía Paz', 'autoriza' => true]);
f_check($v['estado'] === 200 && ($v['json']['ok'] ?? false) === true && ($v['json']['nombre'] ?? '') === 'Sofía Paz', 'validar con autorización devuelve el nombre guardado');
f_check((string) $pdo->query("SELECT estado FROM cc_registro_turnos WHERE id = $t1")->fetchColumn() === 'atencion'
    && (string) $pdo->query("SELECT autorizado_at FROM cc_registro_turnos WHERE id = $t1")->fetchColumn() !== ''
    && (string) $pdo->query("SELECT nombre FROM cc_feria_fotos WHERE numero = 1 AND feria_id = {$feria['id']}")->fetchColumn() === 'Sofía Paz', 'pasa a atención, guarda la fecha de autorización y el nombre corregido');
f_check(($post(['accion' => 'llamar'])['json']['llamando']['estado'] ?? '') === 'atencion', 'en atención sigue siendo el turno activo');

// ── emitir ──────────────────────────────────────────────────────────────────
$kcB = cb_registro_clave($feriaB['slug'], 'cabina');
$fotoMia = $tokenDe(subir($slug, 1, null, $kc, $t1));
$fotoOtra = $tokenDe(subir($feriaC['slug'], 2));   // foto de otra feria (C no es registro: sube normal)
$fotoMia2 = $tokenDe(subir($slug, 3, null, $kc, $t1));
f_check($fotoMia !== '' && $fotoOtra !== '' && $fotoMia2 !== '', 'las fotos de prueba se suben');
f_check($post(['accion' => 'emitir', 'turno' => $t2, 'foto' => $fotoMia])['estado'] === 409, 'emitir un turno que no está en atención: 409');
f_check($post(['accion' => 'emitir', 'turno' => $t1, 'foto' => $fotoOtra])['estado'] === 422, 'emitir con la foto de OTRA feria: rechazado');
f_check($post(['accion' => 'emitir', 'turno' => $t1, 'foto' => str_repeat('a', 32)])['estado'] === 422, 'emitir con un token que no existe: rechazado');
f_check($post(['accion' => 'emitir', 'turno' => $t1, 'foto' => 'no-es-un-token'])['estado'] === 422, 'emitir con un token mal formado: rechazado');
f_check($post(['accion' => 'emitir', 'turno' => $t1])['estado'] === 422, 'emitir sin foto: rechazado');
f_check((string) $pdo->query("SELECT estado FROM cc_registro_turnos WHERE id = $t1")->fetchColumn() === 'atencion', 'los rechazos no cambian el estado');
$e = $post(['accion' => 'emitir', 'turno' => $t1, 'foto' => $fotoMia]);
f_check($e['estado'] === 200 && ($e['json']['ok'] ?? false) === true, 'emitir con la foto de la feria');
f_check((int) $pdo->query("SELECT photo_id FROM cc_feria_fotos WHERE numero = 1 AND feria_id = {$feria['id']}")->fetchColumn() > 0
    && (string) $pdo->query("SELECT estado FROM cc_registro_turnos WHERE id = $t1")->fetchColumn() === 'emitido', 'la foto queda ligada al F-001 y el turno emitido');
f_check($post(['accion' => 'emitir', 'turno' => $t1, 'foto' => $fotoMia])['estado'] === 409, 'emitir dos veces: 409');
$gal = cb_feria_galeria(cb_feria_por_id((int) $feria['id']));
f_check($gal['total'] === 1 && $gal['fotos'][0]['nombre'] === 'Sofía Paz', 'la galería del admin ve el carnet con su nombre');

// ── ausente y foto ya ligada ────────────────────────────────────────────────
$l = $post(['accion' => 'llamar']);
f_check(($l['json']['llamando']['turno'] ?? 0) === $t2, 'el siguiente llamado es Tomás');
f_check($post(['accion' => 'ausente', 'turno' => $t3])['estado'] === 409, 'ausente de un turno en espera: 409');
f_check($post(['accion' => 'ausente', 'turno' => $t2])['estado'] === 200, 'ausente de un turno llamado');
f_check($post(['accion' => 'ausente', 'turno' => $t2])['estado'] === 409, 'ausente dos veces: 409');
f_check($post(['accion' => 'ausente', 'turno' => 999999])['estado'] === 404, 'ausente de un turno inexistente: 404');
$l = $post(['accion' => 'llamar']);
f_check(($l['json']['llamando']['turno'] ?? 0) === $t3, 'el ausente se salta');
$post(['accion' => 'validar', 'turno' => $t3, 'nombre' => 'Ana', 'autoriza' => true]);
f_check($post(['accion' => 'emitir', 'turno' => $t3, 'foto' => $fotoMia])['estado'] === 422, 'una foto ya ligada a otro número no se reutiliza');
f_check($post(['accion' => 'emitir', 'turno' => $t3, 'foto' => $fotoMia2])['estado'] === 200, 'con su propia foto sí');
$vacio = $post(['accion' => 'llamar']);
f_check($vacio['estado'] === 200 && array_key_exists('llamando', $vacio['json']) && $vacio['json']['llamando'] === null, 'fila vacía: llamando null');
$fin = $get($kc);
f_check($fin['json']['emitidos'] === 2 && $fin['json']['en_espera'] === 0 && $fin['json']['llamando'] === null, 'cuenta los emitidos');

// ── Plazo: el día de la feria y el siguiente (fecha de Chile) ───────────────
$fijarFecha = static function (int $feriaId, string $fecha) use ($pdo): void { $pdo->prepare('UPDATE cc_ferias SET fecha = ? WHERE id = ?')->execute([$fecha, $feriaId]); };
$ayer = (new DateTimeImmutable('now', new DateTimeZone('America/Santiago')))->modify('-1 day')->format('Y-m-d');
$anteayer = (new DateTimeImmutable('now', new DateTimeZone('America/Santiago')))->modify('-2 days')->format('Y-m-d');
$fijarFecha((int) $feria['id'], $ayer);
f_check($get($kc)['estado'] === 200, 'el día siguiente a la feria todavía opera');
$fijarFecha((int) $feria['id'], $anteayer);
f_check($get($kc)['estado'] === 404 && $post(['accion' => 'llamar'])['estado'] === 404 && $get($kt)['estado'] === 404, 'pasada la fecha + 1, la API responde 404 (GET y POST, las dos claves)');
f_check(cb_registro_en_plazo(['fecha' => '2026-11-09'], new DateTimeImmutable('2026-11-10 23:30', new DateTimeZone('America/Santiago')))
    && !cb_registro_en_plazo(['fecha' => '2026-11-09'], new DateTimeImmutable('2026-11-11 00:05', new DateTimeZone('America/Santiago'))), 'el corte es medianoche de Chile');
$fijarFecha((int) $feria['id'], $hoy);

// ── Evento marcado SIN ningún turno (B): todo cerrado desde la activación ───
$nArchivos = static function () use ($tmp): int {
    $n = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp . '/photos', FilesystemIterator::SKIP_DOTS)) as $f) { $n += $f->isFile() ? 1 : 0; }
    return $n;
};
$kcB = cb_registro_clave($feriaB['slug'], 'cabina');
$totalFotos = static fn(): int => (int) $GLOBALS['pdo']->query('SELECT COUNT(*) FROM cc_photos')->fetchColumn();
$f0 = $totalFotos(); $a0 = $nArchivos();
f_check(subir($feriaB['slug'], 30)['estado'] === 403 && subir($feriaB['slug'], 31, null, $kcB)['estado'] === 403 && subir($feriaB['slug'], 32, null, $kcB, 1)['estado'] === 403,
    'evento marcado sin turnos: upload cerrado (sin clave, con clave de cabina sin turno y con un turno inventado)');
f_check($totalFotos() === $f0 && $nArchivos() === $a0, 'y no guardó ni una fila ni un archivo');
f_check(pedir('GET', '/feria-api.php?f=' . rawurlencode($feriaB['slug']))['estado'] === 404, 'evento marcado sin turnos: feria-api cerrado');
require_once $raiz . '/public/lib.album.php';
f_check(cb_album_fiesta_con_registro((int) $feriaB['party_id']), 'evento marcado sin turnos: Álbum cerrado desde la activación');

// ── Plazo de operación: de fecha-1 a fecha+1 ────────────────────────────────
$zona = new DateTimeZone('America/Santiago');
$cuando = static fn(string $t) => new DateTimeImmutable($t, $zona);
f_check(!cb_registro_en_plazo(['fecha' => '2026-11-09'], $cuando('2026-11-07 12:00')) && cb_registro_en_plazo(['fecha' => '2026-11-09'], $cuando('2026-11-08 00:00'))
    && cb_registro_en_plazo(['fecha' => '2026-11-09'], $cuando('2026-11-09 12:00')) && cb_registro_en_plazo(['fecha' => '2026-11-09'], $cuando('2026-11-10 23:59'))
    && !cb_registro_en_plazo(['fecha' => '2026-11-09'], $cuando('2026-11-11 00:00')), 'plazo: fecha-2 no, fecha-1 sí, el día sí, fecha+1 sí, fecha+2 no');
$mas = static fn(int $dias): string => (new DateTimeImmutable('now', $zona))->modify(($dias >= 0 ? '+' : '') . $dias . ' day')->format('Y-m-d');
$fijarFecha((int) $feria['id'], $mas(2));
f_check($get($kc)['estado'] === 404, 'la API todavía no abre dos días antes de la feria');
$fijarFecha((int) $feria['id'], $mas(1));
f_check($get($kc)['estado'] === 200, 'un día antes ya opera (para ensayar)');
$fijarFecha((int) $feria['id'], $hoy);

// ── upload.php en un evento con turnos ──────────────────────────────────────
$atender = static function (array $f, string $nombre) use ($post): int {
    $t = (int) ($post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => $nombre], cb_registro_clave($f['slug'], 'totem'), $f['slug'])['json']['turno'] ?? 0);
    $post(['accion' => 'llamar'], '__cabina', $f['slug']);
    return $t;
};
$tB = (int) ($post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Frida'], cb_registro_clave($feriaB['slug'], 'totem'), $feriaB['slug'])['json']['turno'] ?? 0);
f_check($tB > 0, 'B recibe su primer turno');
$llB = pedir('POST', '/registro-api.php', ['f' => $feriaB['slug'], 'accion' => 'llamar'], ['X-Registro-Key: ' . $kcB]);
$vB = pedir('POST', '/registro-api.php', ['f' => $feriaB['slug'], 'accion' => 'validar', 'turno' => $tB, 'nombre' => 'Frida', 'autoriza' => true], ['X-Registro-Key: ' . $kcB]);
f_check($llB['estado'] === 200 && $vB['estado'] === 200, 'B: turno en atención con autorización');
// Turnos de A para las pruebas: t4 en atención y autorizado; t5 en espera.
$t4 = $atender($feria, 'Extra');
f_check($t4 > 0 && $post(['accion' => 'validar', 'turno' => $t4, 'nombre' => 'Extra', 'autoriza' => true])['estado'] === 200, 'A: un turno nuevo en atención y autorizado');
$t5 = (int) $post(['accion' => 'sacar', 'tramite' => 'amistad', 'nombre' => 'Espera'], $kt)['json']['turno'];
$f0 = $totalFotos(); $a0 = $nArchivos();
$denegadas = [
    'sin clave' => subir($slug, 20, null, null, $t4),
    'con clave de tótem' => subir($slug, 21, null, $kt, $t4),
    'con clave mala' => subir($slug, 22, null, 'x' . substr($kc, 1), $t4),
    'sin registro_turno' => subir($slug, 23, null, $kc),
    'con un turno en espera' => subir($slug, 24, null, $kc, $t5),
    'con un turno de otra feria' => subir($slug, 25, null, $kc, $tB),
    'con un turno inexistente' => subir($slug, 26, null, $kc, 999999),
    'con un turno que no es número' => subir($slug, 27, null, $kc, [$t4]),
];
$pdo->prepare('UPDATE cc_registro_turnos SET autorizado_at = NULL WHERE id = ?')->execute([$t4]);
$denegadas['con un turno sin autorización'] = subir($slug, 28, null, $kc, $t4);
$pdo->prepare('UPDATE cc_registro_turnos SET autorizado_at = ? WHERE id = ?')->execute([gmdate('Y-m-d H:i:s'), $t4]);
$fijarFecha((int) $feria['id'], $mas(-2));
$denegadas['fuera de plazo (fecha+2)'] = subir($slug, 29, null, $kc, $t4);
$fijarFecha((int) $feria['id'], $mas(2));
$denegadas['fuera de plazo (fecha-2)'] = subir($slug, 30, null, $kc, $t4);
$fijarFecha((int) $feria['id'], $hoy);
foreach ($denegadas as $caso => $resp) {
    f_check($resp['estado'] === 403 && ($resp['json']['error'] ?? '') === 'no_disponible', "upload $caso: 403 no_disponible");
}
f_check($totalFotos() === $f0 && $nArchivos() === $a0, 'ninguna de las denegadas guardó una fila ni un archivo');
f_check(subir($slug, 31, null, $kc, $t4)['estado'] === 200 && subir($slug, 32, null, $kc, (string) $t4)['estado'] === 200, 'con cabina, plazo, turno en atención y autorizado: 200');
$fijarFecha((int) $feria['id'], $mas(1));
f_check(subir($slug, 33, null, $kc, $t4)['estado'] === 200, 'un día antes de la feria también se puede subir');
$fijarFecha((int) $feria['id'], $hoy);
f_check(subir('luciano-spidey', 34)['estado'] === 200, 'una fiesta normal sube igual que siempre');
f_check(subir($feriaC['slug'], 35)['estado'] === 200, 'y una feria sin marca también, sin clave ni turno');
f_check(pedir('GET', '/feria-api.php?f=' . rawurlencode($slug))['estado'] === 404
    && pedir('POST', '/feria-api.php', ['accion' => 'numero', 'f' => $slug, 'modo' => 'infantil', 'tema' => 'hielo', 'nombre' => 'X'])['estado'] === 404, 'feria-api responde 404 para un evento marcado (GET y POST)');
f_check(pedir('GET', '/feria-api.php?f=' . rawurlencode($feriaC['slug']))['estado'] === 200, 'y sigue abierta para una feria sin marca');
f_check(str_contains(implode("\n", get_headers($base . '/ver.php?t=' . str_repeat('0', 32)) ?: []), 'X-Robots-Tag: noindex, nofollow'), 'ver.php manda X-Robots-Tag noindex');

// ── Álbum: un carnet nunca llega a un álbum ────────────────────────────────
f_check(cb_album_fiesta_con_registro((int) $feria['party_id']) && !cb_album_fiesta_con_registro((int) $feriaC['party_id']), 'la guarda distingue fiestas con y sin registro');
$albumA = cb_album_ensure((int) $feria['party_id']);
f_check(cb_album_sync_booth_photos((int) $albumA['id'], (int) $feria['party_id']) === 0
    && (int) $pdo->query('SELECT COUNT(*) FROM cc_event_media WHERE album_id = ' . (int) $albumA['id'])->fetchColumn() === 0, 'sync de fotos de cabina: no enlaza nada');
$albumC = cb_album_ensure((int) $feriaC['party_id']);
f_check(cb_album_sync_booth_photos((int) $albumC['id'], (int) $feriaC['party_id']) > 0, 'control: en una feria sin registro el sync sí enlaza');
$tokA = cb_album_issue_token((int) $albumA['id'], 'intake', gmdate('Y-m-d H:i:s', time() + 3600));
f_check(is_string($tokA) && cb_album_resolve_token($tokA, 'intake') === null, 'un token de aportes de una fiesta con registro no abre nada');
$tokC = cb_album_issue_token((int) $albumC['id'], 'intake', gmdate('Y-m-d H:i:s', time() + 3600));
f_check(is_string($tokC) && cb_album_resolve_token($tokC, 'intake') !== null, 'control: el de una feria sin registro sí');

// ── Lista cerrada de nombres ────────────────────────────────────────────────
[$leidos, $errLista] = cb_registro_leer_lista("1. Julieta\r\n- Pedro Soto\n\n   julieta\n" . str_repeat('a', 21) . "\n");
f_check($leidos === ['Julieta', 'Pedro Soto'], 'la lista limpia números y viñetas de cada línea');
f_check(count($errLista) === 2 && str_contains($errLista[0], 'repetido') && str_contains($errLista[1], '20 letras'), 'un nombre repetido o muy largo se rechaza, no se corta: ' . implode(' | ', $errLista));
if (class_exists('Normalizer')) {
    [$nfc, $errNfc] = cb_registro_leer_lista("José\nJose\u{0301}\n");
    f_check($nfc === ['José'] && count($errNfc) === 1, 'dos «José» con distinta codificación de la tilde cuentan como repetidos');
}
f_check(count(cb_registro_leer_lista(implode("\n", array_map(static fn(int $i): string => 'Niño ' . chr(65 + intdiv($i, 26)) . chr(65 + $i % 26), range(0, 60))))[1]) === 1, 'más de 60 nombres se rechaza');
[$datosL] = cb_feria_validar(array_merge($base_ficha, ['nombre' => 'Registro con lista']));
$feriaL = cb_feria_guardar($datosL, null, 'test');
cb_registro_activar((int) $feriaL['id']);
$slugL = $feriaL['slug'];
$ktL = cb_registro_clave($slugL, 'totem');
$kcL = cb_registro_clave($slugL, 'cabina');
f_check(cb_registro_guardar_lista((int) $feriaL['id'], 'nino', ['Julieta', 'Pedro Soto', 'Amparo']) === 0, 'la lista de niños se guarda');
cb_registro_guardar_lista((int) $feriaL['id'], 'funcionaria', ['Tía Rosa', 'Tía Inés']);
f_check(cb_registro_personas((int) $feriaL['id'], 'nino') === ['Julieta', 'Pedro Soto', 'Amparo'], 'y conserva el orden en que se pegó');
$listaGet = static fn(string $clave, string $tramite = 'cedula'): array => pedir('GET', '/registro-api.php?f=' . rawurlencode($slugL) . '&lista=' . rawurlencode($tramite), null, ['X-Registro-Key: ' . $clave]);
f_check(pedir('GET', '/registro-api.php?f=' . rawurlencode($slugL) . '&lista=cedula')['estado'] === 404, 'la lista sin clave: 404');
$lt = $listaGet($ktL);
f_check($lt['estado'] === 200 && array_column($lt['json']['personas'], 'nombre') === ['Julieta', 'Pedro Soto', 'Amparo'], 'el tótem recibe la lista de niños');
f_check(!str_contains($lt['texto'], 'Rosa'), 'y no la de funcionarias');
f_check($listaGet($ktL, 'funcionaria')['estado'] === 400 && $listaGet($ktL, 'nada')['estado'] === 400, 'el tótem no puede pedir la lista de funcionarias por el parámetro');
$lc = $listaGet($kcL, 'cedula');
f_check($lc['estado'] === 200 && array_column($lc['json']['personas'], 'nombre') === ['Tía Rosa', 'Tía Inés'], 'la cabina recibe las funcionarias, manda la clave y no el parámetro');
$idDe = static fn(array $personas, string $nombre): int => (int) (array_values(array_filter($personas, static fn(array $p): bool => $p['nombre'] === $nombre))[0]['id'] ?? 0);
$idJulieta = $idDe($lt['json']['personas'], 'Julieta');
$idRosa = $idDe($lc['json']['personas'], 'Tía Rosa');
foreach ([['x'], 'abc', 0, -1, 1.5] as $mala) {
    f_check($post(['accion' => 'sacar', 'tramite' => 'cedula', 'persona' => $mala], $ktL, $slugL)['estado'] === 400, 'persona mal formada: 400');
}
f_check($post(['accion' => 'sacar', 'tramite' => 'cedula', 'persona' => $idRosa], $ktL, $slugL)['estado'] === 422, 'el tótem no puede sacar número con una funcionaria de la lista');
$sJ = $post(['accion' => 'sacar', 'tramite' => 'cedula', 'persona' => $idJulieta, 'nombre' => 'Otro Texto'], $ktL, $slugL);
f_check($sJ['estado'] === 200, 'sacar con un nombre de la lista');
f_check((string) $pdo->query('SELECT ff.nombre FROM cc_registro_turnos t JOIN cc_feria_fotos ff ON ff.id = t.feria_foto_id WHERE t.id = ' . (int) $sJ['json']['turno'])->fetchColumn() === 'Julieta', 'el nombre sale de la lista, no de lo que mande la tablet');
$fotosAntes = (int) $pdo->query("SELECT COUNT(*) FROM cc_feria_fotos WHERE feria_id = {$feriaL['id']}")->fetchColumn();
$repe = $post(['accion' => 'sacar', 'tramite' => 'cedula', 'persona' => $idJulieta], $ktL, $slugL);
f_check($repe['estado'] === 409 && ($repe['json']['error'] ?? '') === 'ya_tiene_numero', 'el mismo nombre no saca dos veces el mismo trámite');
f_check((int) $pdo->query("SELECT COUNT(*) FROM cc_feria_fotos WHERE feria_id = {$feriaL['id']}")->fetchColumn() === $fotosAntes, 'y el intento no gasta un número');
f_check(array_column($listaGet($ktL)['json']['personas'], 'nombre') === ['Pedro Soto', 'Amparo'], 'quien ya sacó la cédula desaparece de la lista');
f_check(in_array('Julieta', array_column($listaGet($ktL, 'amistad')['json']['personas'], 'nombre'), true), 'pero sigue disponible para otro trámite');
f_check(count($post(['accion' => 'sacar', 'tramite' => 'amistad', 'persona' => $idJulieta], $ktL, $slugL)['json'] ?? []) > 0, 'y puede sacarlo');
f_check($post(['accion' => 'sacar', 'tramite' => 'cedula', 'persona' => $idJulieta], cb_registro_clave($slug, 'totem'), $slug)['estado'] === 422, 'el nombre de una lista no sirve en otra feria');
$lJ = $post(['accion' => 'llamar'], $kcL, $slugL);
f_check(($lJ['json']['llamando']['turno'] ?? 0) === $sJ['json']['turno'], 'la cabina llama a quien eligió su nombre');
f_check(($get($ktL, $slugL)['json']['llamando']['nombre'] ?? '') === 'Julieta', 'y el tótem recibe su nombre para anunciarlo');
$pdo->prepare('UPDATE cc_ferias SET fecha = ? WHERE id = ?')->execute([(new DateTimeImmutable('tomorrow', new DateTimeZone('America/Santiago')))->format('Y-m-d'), $feriaL['id']]);
f_check(!array_key_exists('nombre', $get($ktL, $slugL)['json']['llamando'] ?? []) && $listaGet($ktL)['json']['personas'] === [], 'fuera del día de la feria, dentro del plazo, el tótem no recibe nombres');
f_check(($get($kcL, $slugL)['json']['llamando']['nombre'] ?? '') === 'Julieta' && count($listaGet($kcL)['json']['personas']) === 2, 'la cabina sigue viéndolos');
$pdo->prepare('UPDATE cc_ferias SET fecha = ? WHERE id = ?')->execute([$hoy, $feriaL['id']]);
f_check($post(['accion' => 'ausente', 'turno' => $sJ['json']['turno']], $kcL, $slugL)['estado'] === 200, 'marcar ausente');
f_check(in_array('Julieta', array_column($listaGet($ktL)['json']['personas'], 'nombre'), true), 'ausente: el nombre vuelve a la lista');
$sJ2 = $post(['accion' => 'sacar', 'tramite' => 'cedula', 'persona' => $idJulieta], $ktL, $slugL);
f_check($sJ2['estado'] === 200, 'y puede volver a sacar número');
f_check(cb_registro_guardar_lista((int) $feriaL['id'], 'nino', ['Amparo', 'Pedro Soto', 'Nuevo']) === 1, 'quitar de la lista a quien ya sacó número no suelta su turno');
f_check(cb_registro_personas((int) $feriaL['id'], 'nino') === ['Amparo', 'Pedro Soto', 'Nuevo'], 'guardar deja la lista igual a lo pegado');
f_check((int) $pdo->query('SELECT persona_id FROM cc_registro_turnos WHERE id = ' . (int) $sJ2['json']['turno'])->fetchColumn() === $idJulieta, 'y el turno de quien se retiró sigue ligado a su nombre');
f_check(!in_array('Julieta', array_column($listaGet($ktL, 'nacimiento')['json']['personas'], 'nombre'), true), 'retirado: no aparece para otro trámite');
f_check($post(['accion' => 'sacar', 'tramite' => 'nacimiento', 'persona' => $idJulieta], $ktL, $slugL)['estado'] === 422, 'retirado: no puede sacar otro trámite');
// Termina lo que quedó en curso para dejar libre la credencial.
foreach ($pdo->query("SELECT id FROM cc_registro_turnos WHERE feria_id = {$feriaL['id']} AND estado IN ('espera','llamado','atencion')")->fetchAll(PDO::FETCH_COLUMN) as $tid) {
    $post(['accion' => 'llamar'], $kcL, $slugL);
    $post(['accion' => 'ausente', 'turno' => (int) $tid], $kcL, $slugL);
}
f_check($post(['accion' => 'funcionaria', 'persona' => $idJulieta], $kcL, $slugL)['estado'] === 422, 'una niña de la lista no saca credencial de funcionaria');
$fR = $post(['accion' => 'funcionaria', 'persona' => $idRosa], $kcL, $slugL);
f_check($fR['estado'] === 200 && ($fR['json']['llamando']['nombre'] ?? '') === 'Tía Rosa' && str_starts_with((string) ($fR['json']['llamando']['etiqueta'] ?? ''), 'F-'), 'la funcionaria de la lista entra directo a atención');
f_check(array_column($listaGet($kcL)['json']['personas'], 'nombre') === ['Tía Inés'], 'y sale de la lista de funcionarias');
$post(['accion' => 'ausente', 'turno' => (int) $fR['json']['llamando']['turno']], $kcL, $slugL);
// E: lista cargada, ningún turno y evento que no se hizo.
[$datosE] = cb_feria_validar(array_merge($base_ficha, ['nombre' => 'Registro que no se hizo']));
$feriaE = cb_feria_guardar($datosE, null, 'test');
cb_registro_activar((int) $feriaE['id']);
cb_registro_guardar_lista((int) $feriaE['id'], 'nino', ['Valentina']);

// ── Afiche de cine (13-nov-2026): solo la cabina, directo a atención, con la lista de niños ─────────────────
[$datosC] = cb_feria_validar(array_merge($base_ficha, ['nombre' => 'Cine Retro del Jardín']));
$feriaC = cb_feria_guardar($datosC, null, 'test');
cb_registro_activar((int) $feriaC['id']);
$slugC = $feriaC['slug'];
$ktC = cb_registro_clave($slugC, 'totem');
$kcC = cb_registro_clave($slugC, 'cabina');
cb_registro_guardar_lista((int) $feriaC['id'], 'nino', ['Tomás', 'Elena']);
cb_registro_guardar_lista((int) $feriaC['id'], 'funcionaria', ['Tía Marta']);
$listaC = static fn(string $clave, string $tramite): array => pedir('GET', '/registro-api.php?f=' . rawurlencode($slugC) . '&lista=' . rawurlencode($tramite), null, ['X-Registro-Key: ' . $clave]);
$lcC = $listaC($kcC, 'cine');
f_check($lcC['estado'] === 200 && array_column($lcC['json']['personas'], 'nombre') === ['Tomás', 'Elena'], 'cine: la cabina recibe la lista de niños con lista=cine');
f_check(array_column($listaC($kcC, 'cedula')['json']['personas'], 'nombre') === ['Tía Marta'], 'cine: con otro parámetro la cabina sigue recibiendo las funcionarias');
f_check($listaC($ktC, 'cine')['estado'] === 400, 'cine: el tótem no puede pedir la lista del afiche');
f_check($post(['accion' => 'cine', 'nombre' => 'Tomás'], $ktC, $slugC)['estado'] === 404, 'cine: con clave de tótem, 404');
f_check($post(['accion' => 'sacar', 'tramite' => 'cine', 'nombre' => 'Tomás'], $ktC, $slugC)['estado'] === 400, 'cine: el tótem no saca número de afiche');
f_check($post(['accion' => 'sacar', 'tramite' => 'cine', 'nombre' => 'Tomás'], $kcC, $slugC)['estado'] === 400, 'cine: sacar no lo acepta ni con la cabina');
f_check($post(['accion' => 'cine', 'nombre' => ''], $kcC, $slugC)['estado'] === 422, 'cine: sin nombre, 422');
$idTomas = (int) (array_values(array_filter($lcC['json']['personas'], static fn(array $p): bool => $p['nombre'] === 'Tomás'))[0]['id'] ?? 0);
$idMarta = (int) ($listaC($kcC, 'cedula')['json']['personas'][0]['id'] ?? 0);
f_check($post(['accion' => 'cine', 'persona' => $idMarta], $kcC, $slugC)['estado'] === 422, 'cine: una funcionaria de la lista no sirve para el afiche');
$aC = $post(['accion' => 'cine', 'persona' => $idTomas, 'nombre' => 'Otro'], $kcC, $slugC);
f_check($aC['estado'] === 200 && ($aC['json']['llamando']['tramite'] ?? '') === 'cine' && ($aC['json']['llamando']['estado'] ?? '') === 'llamado'
    && str_starts_with((string) ($aC['json']['llamando']['etiqueta'] ?? ''), 'D-') && ($aC['json']['llamando']['nombre'] ?? '') === 'Tomás', 'cine: entra directo a atención con letra D y el nombre de la lista');
f_check($post(['accion' => 'cine', 'nombre' => 'Elena'], $kcC, $slugC)['estado'] === 409, 'cine: con un turno en curso no se abre otro afiche');
f_check(array_column($listaC($kcC, 'cine')['json']['personas'], 'nombre') === ['Elena'], 'cine: quien ya tiene afiche sale de la lista');
$vC = $post(['accion' => 'validar', 'turno' => $aC['json']['llamando']['turno'], 'nombre' => 'Tomás', 'autoriza' => true], $kcC, $slugC);
f_check($vC['estado'] === 200, 'cine: se valida con la autorización del apoderado, igual que la cédula');

// ── Feria cerrada ───────────────────────────────────────────────────────────
$pdo->prepare('UPDATE cc_ferias SET activa = 0 WHERE id = ?')->execute([$feria['id']]);
f_check($get($kc)['estado'] === 404 && $post(['accion' => 'llamar'])['estado'] === 404, 'feria desactivada: 404');
$pdo->prepare('UPDATE cc_ferias SET activa = 1 WHERE id = ?')->execute([$feria['id']]);
f_check($get($kc)['estado'] === 200, 'reactivada vuelve a abrir');

// ── Borrado de ferias vencidas ──────────────────────────────────────────────
$envejecer = static function (int $feriaId, int $dias) use ($pdo): void {
    $pdo->prepare('UPDATE cc_registro_turnos SET created_at = ? WHERE feria_id = ?')->execute([gmdate('Y-m-d H:i:s', time() - $dias * 86400), $feriaId]);
};
$sacar = static function (array $f, string $nombre) use ($post): int {
    $r = $post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => $nombre], cb_registro_clave($f['slug'], 'totem'), $f['slug']);
    return (int) ($r['json']['turno'] ?? 0);
};
$ruta = static function (string $token) use ($pdo): string {
    $key = (string) $pdo->query("SELECT storage_key FROM cc_photos WHERE access_token = '" . $token . "'")->fetchColumn();
    return (string) cb_photo_absolute_path($key);
};
$cuenta = static fn(int $partyId): int => (int) $GLOBALS['pdo']->query("SELECT COUNT(*) FROM cc_photos WHERE party_id = $partyId AND deleted_at IS NULL")->fetchColumn();
$correr = static function (array $args) use ($raiz, $env): array {
    $proc = proc_open(array_merge([PHP_BINARY, $raiz . '/scripts/registro-borrar-vencidos.php'], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tub, $raiz, $env);
    $salida = stream_get_contents($tub[1]) . stream_get_contents($tub[2]);
    $codigo = proc_close($proc);
    clearstatcache(true);
    return ['codigo' => $codigo, 'salida' => $salida];
};

// B: fecha de hoy, un turno de hace 8 días y otro reciente: vence por el PRIMER turno (MIN), no por el último ni por la fecha.
$fotoB = $tokenDe(subir($feriaB['slug'], 4, null, $kcB, $tB));
f_check($fotoB !== '', 'B sube la foto de su turno en atención');
f_check(($post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Mia'], cb_registro_clave($feriaB['slug'], 'totem'), $feriaB['slug'])['estado'] ?? 0) === 200, 'y B recibe un turno reciente');
$pdo->prepare('UPDATE cc_registro_turnos SET created_at = ? WHERE id = ?')->execute([gmdate('Y-m-d H:i:s', time() - 8 * 86400), $tB]);
$pdo->prepare('UPDATE cc_ferias SET retencion_dias = 30 WHERE id = ?')->execute([$feriaB['id']]);
$rutaB = $ruta($fotoB);
file_put_contents($rutaB . '.thumb.jpg', 'miniatura');
// A: fecha vieja pero turnos de hoy: no vence.
$conteoA = $cuenta((int) $feria['party_id']);
$turnosA = (int) $pdo->query("SELECT COUNT(*) FROM cc_registro_turnos WHERE feria_id = {$feria['id']}")->fetchColumn();
$fijarFecha((int) $feria['id'], gmdate('Y-m-d', time() - 40 * 86400));
// C: sin marca y vencida por fecha: no se toca.
$fijarFecha((int) $feriaC['id'], gmdate('Y-m-d', time() - 40 * 86400));
$conteoC = $cuenta((int) $feriaC['party_id']);
// D: archivo imposible de borrar.
[$datosD] = cb_feria_validar(array_merge($base_ficha, ['nombre' => 'Registro con archivo trabado']));
$feriaD = cb_feria_guardar($datosD, null, 'test');
f_check(cb_registro_activar((int) $feriaD['id']), 'D se activa como Registro Civil');
$kcD = cb_registro_clave($feriaD['slug'], 'cabina');
$tD = (int) ($post(['accion' => 'sacar', 'tramite' => 'cedula', 'nombre' => 'Greta'], cb_registro_clave($feriaD['slug'], 'totem'), $feriaD['slug'])['json']['turno'] ?? 0);
pedir('POST', '/registro-api.php', ['f' => $feriaD['slug'], 'accion' => 'llamar'], ['X-Registro-Key: ' . $kcD]);
pedir('POST', '/registro-api.php', ['f' => $feriaD['slug'], 'accion' => 'validar', 'turno' => $tD, 'nombre' => 'Greta', 'autoriza' => true], ['X-Registro-Key: ' . $kcD]);
$fotoD = $tokenDe(subir($feriaD['slug'], 6, null, $kcD, $tD));
f_check($tD > 0 && $fotoD !== '', 'D recibe un turno y su foto');
$envejecer((int) $feriaD['id'], 9);
$rutaD = $ruta($fotoD);
// Se traba el archivo con permisos: en Windows el atributo de solo lectura impide unlink; en Linux, un directorio sin escritura.
$trabar = static function (string $archivo, bool $trabar): void {
    if (DIRECTORY_SEPARATOR === chr(92)) { @chmod($archivo, $trabar ? 0444 : 0666); } else { @chmod(dirname($archivo), $trabar ? 0555 : 0770); }
};
$sonda = $tmp . '/sonda-dir/sonda.txt'; @mkdir(dirname($sonda), 0770, true); file_put_contents($sonda, 'x');
$trabar($sonda, true);
$sePuedeTrabar = !@unlink($sonda) && is_file($sonda);   // si aun así se borra (root), esta prueba no aplica
$trabar($sonda, false); @unlink($sonda);
$verHttp = static fn(string $token): int => pedir('GET', '/ver.php?t=' . $token)['estado'];
f_check($verHttp($fotoB) === 200 && $verHttp($fotoD) === 200, 'antes del borrado, ver.php sirve las fotos');

// E vence por la fecha (sin turnos); la lista L tiene turnos de hoy y no vence.
$fijarFecha((int) $feriaE['id'], gmdate('Y-m-d', time() - 10 * 86400));
cb_registro_guardar_lista((int) $feriaB['id'], 'nino', ['Rocío']);
$seco = $correr([]);
f_check($seco['codigo'] === 0 && str_contains($seco['salida'], 'DRY-RUN') && str_contains($seco['salida'], 'vencidas: 3'), 'dry-run cuenta B (por su primer turno), D y E (lista sin turnos, por la fecha), no A (turnos nuevos) ni C (sin marca): ' . trim($seco['salida']));
f_check((int) $pdo->query("SELECT COUNT(*) FROM cc_registro_personas WHERE feria_id = {$feriaE['id']}")->fetchColumn() === 1, 'el dry-run no borra la lista');
f_check($cuenta((int) $feriaB['party_id']) === 1 && is_file($rutaB) && is_file($rutaB . '.thumb.jpg')
    && (int) $pdo->query("SELECT COUNT(*) FROM cc_registro_turnos WHERE feria_id = {$feriaB['id']}")->fetchColumn() === 2, 'el dry-run no borra nada');

if ($sePuedeTrabar) { $trabar($rutaD, true); }
$real = $correr(['--apply']);
f_check(!str_contains($real['salida'], 'Frida') && !str_contains($real['salida'], 'Greta') && !str_contains($real['salida'], 'Valentina') && !str_contains($real['salida'], 'Rocío'), 'apply no imprime nombres');
f_check((int) $pdo->query("SELECT COUNT(*) FROM cc_registro_personas WHERE feria_id = {$feriaB['id']}")->fetchColumn() === 0, 'B: la lista se borra');
f_check((int) $pdo->query("SELECT COUNT(*) FROM cc_registro_personas WHERE feria_id = {$feriaE['id']}")->fetchColumn() === 0, 'E: una lista sin turnos también se borra, a los 7 días de la fecha');
f_check((int) $pdo->query("SELECT activa FROM cc_ferias WHERE id = {$feriaE['id']}")->fetchColumn() === 0, 'E: y la feria queda cerrada');
f_check((int) $pdo->query("SELECT COUNT(*) FROM cc_registro_personas WHERE feria_id = {$feriaL['id']}")->fetchColumn() > 0, 'L: la lista de un evento reciente no se toca');
f_check($cuenta((int) $feriaB['party_id']) === 0 && !is_file($rutaB), 'B: las fotos y sus archivos desaparecen');
f_check(!is_file($rutaB . '.thumb.jpg'), 'B: la miniatura también');
f_check((int) $pdo->query("SELECT COUNT(*) FROM cc_photos WHERE original_name <> 'foto.jpg' AND party_id = " . (int) $feriaB['party_id'])->fetchColumn() === 0, 'B: original_name queda genérico');
f_check((string) $pdo->query("SELECT GROUP_CONCAT(nombre, '') FROM cc_feria_fotos WHERE feria_id = {$feriaB['id']}")->fetchColumn() === ''
    && (int) $pdo->query("SELECT COUNT(*) FROM cc_feria_fotos WHERE feria_id = {$feriaB['id']}")->fetchColumn() === 2, 'B: el nombre se vacía y el número queda');
f_check((int) $pdo->query("SELECT COUNT(*) FROM cc_registro_turnos WHERE feria_id = {$feriaB['id']}")->fetchColumn() === 0, 'B: los turnos se eliminan');
f_check((int) $pdo->query("SELECT activa FROM cc_ferias WHERE id = {$feriaB['id']}")->fetchColumn() === 0
    && (int) $pdo->query('SELECT active FROM cc_parties WHERE id = ' . (int) $feriaB['party_id'])->fetchColumn() === 0, 'B: el acceso queda cerrado (feria y fiesta inactivas)');
f_check($get(cb_registro_clave($feriaB['slug'], 'cabina'), $feriaB['slug'])['estado'] === 404, 'B: la API responde 404');
f_check(subir($feriaB['slug'], 7, null, $kcB, $tB)['estado'] === 403, 'B: upload responde 403');
f_check($verHttp($fotoB) === 404, 'B: ver.php ya no sirve la foto');
f_check(cb_registro_es_evento((int) $feriaB['id']) && cb_album_fiesta_con_registro((int) $feriaB['party_id']), 'B: la marca de evento permanece tras el borrado');
f_check($cuenta((int) $feria['party_id']) === $conteoA && (int) $pdo->query("SELECT COUNT(*) FROM cc_registro_turnos WHERE feria_id = {$feria['id']}")->fetchColumn() === $turnosA
    && (int) $pdo->query("SELECT activa FROM cc_ferias WHERE id = {$feria['id']}")->fetchColumn() === 1, 'A: turnos recientes aunque la fecha sea vieja: no se toca');
f_check($cuenta((int) $feriaC['party_id']) === $conteoC && (int) $pdo->query("SELECT activa FROM cc_ferias WHERE id = {$feriaC['id']}")->fetchColumn() === 1, 'C: vencida por fecha pero sin marca: no se toca');

if ($sePuedeTrabar) {
    f_check($real['codigo'] === 1 && is_file($rutaD), 'D: con un archivo imposible de borrar el script avisa (código 1) y el archivo sigue');
    f_check((string) $pdo->query("SELECT GROUP_CONCAT(nombre, '') FROM cc_feria_fotos WHERE feria_id = {$feriaD['id']}")->fetchColumn() === '', 'D: aun así los nombres se vaciaron');
    f_check((string) $pdo->query("SELECT GROUP_CONCAT(original_name, '') FROM cc_photos WHERE party_id = " . (int) $feriaD['party_id'])->fetchColumn() === 'foto.jpg', 'D: y el original_name');
    f_check((int) $pdo->query("SELECT activa FROM cc_ferias WHERE id = {$feriaD['id']}")->fetchColumn() === 0
        && (int) $pdo->query('SELECT active FROM cc_parties WHERE id = ' . (int) $feriaD['party_id'])->fetchColumn() === 0, 'D: y el acceso quedó cerrado');
    f_check((int) $pdo->query("SELECT COUNT(*) FROM cc_registro_turnos WHERE feria_id = {$feriaD['id']}")->fetchColumn() === 1, 'D: el turno queda como marcador de reintento');
    f_check($cuenta((int) $feriaD['party_id']) === 0 && (int) $pdo->query("SELECT COUNT(*) FROM cc_photos WHERE deleted_at IS NOT NULL AND party_id = " . (int) $feriaD['party_id'])->fetchColumn() === 1, 'D: la foto con el archivo en pie ya quedó con deleted_at');
    f_check(is_file($rutaD) && $verHttp($fotoD) === 404, 'D: el archivo sigue ahí pero ver.php ya no lo sirve');
    $trabar($rutaD, false);
    $reintento = $correr(['--apply']);
    f_check($reintento['codigo'] === 0 && !is_file($rutaD) && $cuenta((int) $feriaD['party_id']) === 0
        && (int) $pdo->query("SELECT COUNT(*) FROM cc_registro_turnos WHERE feria_id = {$feriaD['id']}")->fetchColumn() === 0, 'D: liberado el archivo, el reintento termina y borra el turno');
} else {
    echo "NOT_RUN: este sistema borra archivos aunque no tengan permiso; no se pudo probar el archivo imposible de borrar.\n";
}
$otraVez = $correr(['--apply']);
f_check($otraVez['codigo'] === 0 && str_contains($otraVez['salida'], 'vencidas: 0'), 'repetirlo no encuentra nada que hacer');

echo "OK: $tests comprobaciones\n";
