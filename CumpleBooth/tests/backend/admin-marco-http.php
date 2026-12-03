<?php
/**
 * El marco común del panel en cada página, por HTTP real (AT-CUMPLECLICK-029, tarea A4).
 *
 * Servidor `php -S` efímero, SQLite y claves efímeras (como backoffice-http.php). Con la clave
 * maestra recorre cada página y comprueba: 200; `id="marco-menu"` una sola vez; ni `class="tabs"`,
 * ni «Volver a fiestas», ni «CumpleBooth»; `<title>` que empieza por «CumpleClick Admin»; y que la
 * opción activa del menú sea la esperada (`aria-current="page"`). Con un operador de solo
 * `fotos` comprueba que el menú muestra únicamente «Fiestas» y que `finanzas.php` responde 403.
 *
 *   php tests/backend/admin-marco-http.php                     # todas las páginas
 *   php tests/backend/admin-marco-http.php --solo=index.php    # solo las de esos archivos
 */
if (PHP_SAPI !== 'cli') { exit(2); }
$solo = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--solo=')) {
        $solo = array_filter(array_map('trim', explode(',', substr($arg, 7))));
    }
}

$raiz = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/cumpleclick-admin-marco-http-' . bin2hex(random_bytes(4));
mkdir($tmp . '/state', 0770, true);
mkdir($tmp . '/photos', 0770, true);
mkdir($tmp . '/sessions', 0700, true);
$puerto = 18700 + random_int(0, 200);
$base = 'http://127.0.0.1:' . $puerto;
$claveMaestra = bin2hex(random_bytes(24));
$claveOperador = bin2hex(random_bytes(24));

$env = array_merge(getenv(), [
    'CC_PDO_USER' => '', 'CC_PDO_PASSWORD' => '',
    'CC_ACCEPTANCE_DIR' => $tmp . '/acceptances', 'CC_EVENT_PROFILE_DIR' => $tmp . '/profiles', 'CC_INVITATION_DIR' => $tmp . '/invitations',
    'CC_STORAGE_MODE' => 'db', 'CC_PDO_DSN' => 'sqlite:' . $tmp . '/test.sqlite',
    'CC_APP_HMAC_KEY' => bin2hex(random_bytes(32)), 'CC_PUBLIC_BASE_URL' => $base,
    'CC_PHOTO_DIR' => $tmp . '/photos', 'CC_STATE_DIR' => $tmp . '/state',
    'CUMPLECLICK_CONFIG_FILE' => $tmp . '/no-config.php', 'CC_AJUSTES_PATH' => $tmp . '/ajustes.json',
    'CC_SMTP_HOST' => '', 'CC_SMTP_USER' => '', 'CC_SMTP_PASSWORD' => '', 'CC_NOTIFY_EMAIL' => '', 'CC_LEADS_NOTIFY_EMAIL' => '',
    'CC_ADMIN_PASSWORD_HASH' => password_hash($claveMaestra, PASSWORD_DEFAULT),
]);
foreach ($env as $k => $v) { putenv($k . '=' . $v); }
require $raiz . '/public/lib.php';
require_once $raiz . '/public/lib.admin-usuarios.php';
require_once __DIR__ . '/_migraciones.php';
$pdo = cb_pdo();
cb_test_migrar_todo($pdo);
$ahora = gmdate('Y-m-d H:i:s');
foreach ([['qa-evento', 'Prueba', 'carreras'], ['qa-ajeno', 'Otra prueba', 'carreras']] as [$slug, $nombre, $tema]) {
    $pdo->prepare('INSERT INTO cc_parties(public_slug,admin_label,birthday_person_name,theme_slug,active,created_at,updated_at) VALUES(?,?,?,?,1,?,?)')
        ->execute([$slug, strtoupper($slug), $nombre, $tema, $ahora, $ahora]);
}
// Una fiesta con tema que no existe y nombre largo con HTML y emoji: la tarjeta no puede romperse ni filtrar el nombre sin escapar.
$nombreRaro = '<b>"comillas"</b> 🎉 ' . str_repeat('Nombre larguísimo ', 9);
$nombreRaro = mb_substr($nombreRaro, 0, 160);
$pdo->prepare('INSERT INTO cc_parties(public_slug,admin_label,birthday_person_name,theme_slug,active,created_at,updated_at) VALUES(?,?,?,?,1,?,?)')
    ->execute(['qa-rara', $nombreRaro, 'Rara', 'no-existe', $ahora, $ahora]);
$pdo->prepare("INSERT INTO cc_admin_users (email,nombre,password_hash,rol,activo,debe_cambiar,modulos,created_at,updated_at) VALUES (?,?,?,'operador',1,0,?,?,?)")
    ->execute(['operador@example.invalid', 'Operadora QA', password_hash($claveOperador, PASSWORD_DEFAULT), '["fotos"]', $ahora, $ahora]);
cb_admin_asignar_fiestas((int) $pdo->lastInsertId(), ['qa-evento']);

$servidor = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $tmp . '/sessions', '-S', '127.0.0.1:' . $puerto, '-t', $raiz . '/public'],
    [0 => ['pipe', 'r'], 1 => ['file', (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), 'a'], 2 => ['file', (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), 'a']], $pipes, $raiz . '/public', $env);
register_shutdown_function(static function () use ($servidor, $tmp): void {
    if (is_resource($servidor)) { proc_terminate($servidor); proc_close($servidor); }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $archivo) { $archivo->isDir() ? @rmdir($archivo->getPathname()) : @unlink($archivo->getPathname()); }
    @rmdir($tmp);
});
for ($i = 0; $i < 50; $i++) {
    $s = @fsockopen('127.0.0.1', $puerto, $errno, $errstr, 0.2);
    if ($s) { fclose($s); break; }
    usleep(100000);
}

$pruebas = 0;
$fallos = 0;
function h_check(bool $cond, string $msg): void
{
    global $pruebas, $fallos;
    $pruebas++;
    if (!$cond) { $fallos++; echo 'FAIL: ' . $msg . PHP_EOL; }
}

/** Un navegador mínimo: guarda cookies y no sigue redirecciones. */
final class Navegador
{
    public array $cookies = [];
    public function __construct(private string $base) {}
    public function pedir(string $metodo, string $ruta, ?array $datos = null): array
    {
        $cabeceras = [];
        if ($this->cookies) {
            $pares = [];
            foreach ($this->cookies as $k => $v) { $pares[] = $k . '=' . $v; }
            $cabeceras[] = 'Cookie: ' . implode('; ', $pares);
        }
        $cuerpo = '';
        if ($datos !== null) {
            $cuerpo = http_build_query($datos);
            $cabeceras[] = 'Content-Type: application/x-www-form-urlencoded';
            $cabeceras[] = 'Content-Length: ' . strlen($cuerpo);
        }
        $ctx = stream_context_create(['http' => ['method' => $metodo, 'header' => implode("\r\n", $cabeceras),
            'content' => $cuerpo, 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 15]]);
        $html = (string) @file_get_contents($this->base . $ruta, false, $ctx);
        $estado = 0;
        $ubicacion = '';
        foreach ($http_response_header ?? [] as $linea) {
            if (preg_match('/^HTTP\/\S+ (\d{3})/', $linea, $m)) { $estado = (int) $m[1]; }
            if (stripos($linea, 'Location:') === 0) { $ubicacion = trim(substr($linea, 9)); }
            if (stripos($linea, 'Set-Cookie:') === 0 && preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $linea, $m)) {
                if ($m[2] === 'deleted' || $m[2] === '') { unset($this->cookies[$m[1]]); } else { $this->cookies[$m[1]] = $m[2]; }
            }
        }
        return ['estado' => $estado, 'ubicacion' => $ubicacion, 'html' => $html];
    }
    public function csrf(string $html): string
    {
        return preg_match('/name="csrf" value="([a-f0-9]+)"/', $html, $m) ? $m[1] : '';
    }
}

/** El destino de cada clave activa en el menú. */
const DESTINO_ACTIVA = [
    'fiestas' => 'index.php', 'temas' => 'index.php?view=temas', 'agenda' => 'agenda.php', 'leads' => 'leads.php',
    'mensajes' => 'mensajes.php', 'marketing' => 'contenido.php', 'marca' => 'marca.php', 'finanzas' => 'finanzas.php',
    'planes' => 'planes.php', 'usuarios' => 'usuarios.php', 'ajustes' => 'ajustes.php',
];

/** Lo que se comprueba en el HTML de una página que usa el marco. */
function comprobar_marco(string $etiqueta, array $r, string $activa): void
{
    $html = $r['html'];
    h_check($r['estado'] === 200, $etiqueta . ': responde 200 (fue ' . $r['estado'] . ')');
    h_check(substr_count($html, 'id="marco-menu"') === 1, $etiqueta . ': id="marco-menu" una sola vez (' . substr_count($html, 'id="marco-menu"') . ')');
    h_check(!str_contains($html, 'class="tabs"'), $etiqueta . ': sin la barra de pestañas vieja');
    h_check(!str_contains($html, 'Volver a fiestas'), $etiqueta . ': sin «Volver a fiestas»');
    h_check(!str_contains($html, 'CumpleBooth'), $etiqueta . ': sin «CumpleBooth»');
    h_check(substr_count($html, '<main class="marco-contenido"') === 1, $etiqueta . ': exactamente un <main class="marco-contenido" (' . substr_count($html, '<main class="marco-contenido"') . ')');
    h_check(preg_match_all('/<main[\s>]/', $html) === 1, $etiqueta . ': ningún otro <main (hay ' . preg_match_all('/<main[\s>]/', $html) . ' en total)');
    $titulo = preg_match('/<title>(.*?)<\/title>/s', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : '';
    h_check(str_starts_with($titulo, 'CumpleClick Admin'), $etiqueta . ': <title> empieza por «CumpleClick Admin» («' . $titulo . '»)');
    preg_match_all('/<a class="marco-item[^"]*" href="([^"]*)" aria-current="page"/', $html, $actuales);
    if ($activa === '') {
        h_check(count($actuales[1]) === 0, $etiqueta . ': ninguna opción marcada');
    } else {
        $esperado = DESTINO_ACTIVA[$activa] ?? $activa;
        h_check($actuales[1] === [$esperado], $etiqueta . ': opción activa «' . $esperado . '» (fue «' . implode(',', $actuales[1]) . '»)');
    }
}

// ── Páginas con la clave maestra ────────────────────────────────────────────────────────────────
// [archivo, ruta con parámetros, clave activa]
$paginas = [
    // A4a
    ['index.php', '/admin/index.php', 'fiestas'],
    ['index.php', '/admin/index.php?view=temas', 'temas'],
    ['index.php', '/admin/index.php?view=tema&slug=carreras', 'temas'],
    ['index.php', '/admin/index.php?action=nueva', 'fiestas'],
    ['index.php', '/admin/index.php?action=editar&slug=qa-evento', 'fiestas'],
    // A4b
    ['aceptaciones.php', '/admin/aceptaciones.php?party=qa-evento', 'fiestas'],
    ['agenda.php', '/admin/agenda.php', 'agenda'],
    ['ajustes.php', '/admin/ajustes.php', 'ajustes'],
    ['comprobante.php', '/admin/comprobante.php?p=qa-evento', 'fiestas'],
    ['contenido.php', '/admin/contenido.php', 'marketing'],
    ['finanzas.php', '/admin/finanzas.php', 'finanzas'],
    ['mensajes.php', '/admin/mensajes.php', 'mensajes'],
    ['planes.php', '/admin/planes.php', 'planes'],
    ['usuarios.php', '/admin/usuarios.php', 'usuarios'],
    // A4c
    ['leads.php', '/admin/leads.php', 'leads'],
    ['marca.php', '/admin/marca.php', 'marca'],
    ['invitations.php', '/admin/invitations.php?party=qa-evento', 'fiestas'],
    ['event-profile.php', '/admin/event-profile.php?party=qa-evento', 'fiestas'],
];

$admin = new Navegador($base);
$r = $admin->pedir('GET', '/admin/maestro.php');
$r = $admin->pedir('POST', '/admin/maestro.php', ['csrf' => $admin->csrf($r['html']), 'password' => $claveMaestra]);
h_check($r['estado'] === 302, 'acceso con la clave maestra efímera');

foreach ($paginas as [$archivo, $ruta, $activa]) {
    if ($solo && !in_array($archivo, $solo, true)) { continue; }
    comprobar_marco($ruta, $admin->pedir('GET', $ruta), $activa);
}

// ── Páginas que no son de la clave maestra ──────────────────────────────────────────────────────
$operador = new Navegador($base);
$r = $operador->pedir('GET', '/admin/login.php');
$r = $operador->pedir('POST', '/admin/login.php', ['csrf' => $operador->csrf($r['html']), 'correo' => 'operador@example.invalid', 'password' => $claveOperador]);
h_check($r['estado'] === 302, 'acceso del operador de solo fotos');

// perfil.php: la clave maestra no tiene perfil, así que se prueba con el operador; no marca ninguna opción.
if (!$solo || in_array('perfil.php', $solo, true)) {
    comprobar_marco('/admin/perfil.php (operador)', $operador->pedir('GET', '/admin/perfil.php'), '');
}
// recuperar.php: sin sesión y sin marco; solo el título.
if (!$solo || in_array('recuperar.php', $solo, true)) {
    $anonimo = new Navegador($base);
    $r = $anonimo->pedir('GET', '/admin/recuperar.php');
    $titulo = preg_match('/<title>(.*?)<\/title>/s', $r['html'], $m) ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : '';
    h_check($r['estado'] === 200, 'recuperar.php responde 200 (fue ' . $r['estado'] . ')');
    h_check(str_starts_with($titulo, 'CumpleClick Admin'), 'recuperar.php: <title> empieza por «CumpleClick Admin» («' . $titulo . '»)');
    h_check(!str_contains($r['html'], 'CumpleBooth'), 'recuperar.php: sin «CumpleBooth»');
}

// ── El operador de solo fotos: el menú trae solo «Fiestas»; Finanzas es 403 (esta parte corre siempre) ──
$r = $operador->pedir('GET', '/admin/index.php');
comprobar_marco('/admin/index.php (operador)', $r, 'fiestas');
preg_match_all('/<a class="marco-item[^"]*" href="([^"]*)"/', $r['html'], $opciones);
h_check($opciones[1] === ['index.php'], 'el operador ve solo «Fiestas» en el menú (fue «' . implode(',', $opciones[1]) . '»)');
foreach (['action=editar', 'comprobante.php', 'aceptaciones.php', 'invitations.php', 'value="eliminar"'] as $prohibido) {
    h_check(!str_contains($r['html'], $prohibido), 'la tarjeta del operador no contiene «' . $prohibido . '»');
}
h_check(str_contains($r['html'], 'id="mas-qa-evento"'), 'el operador ve el <dialog> de su fiesta');
h_check(!str_contains($r['html'], 'id="mas-qa-ajeno"'), 'el operador no ve la fiesta ajena');
$r = $operador->pedir('GET', '/admin/finanzas.php');
h_check($r['estado'] === 403, 'finanzas.php responde 403 al operador (fue ' . $r['estado'] . ')');

// ── La tarjeta corta de «Fiestas» y su cuadro «Más» (A5) ───────────────────────────────────────
if (!$solo || in_array('index.php', $solo, true)) {
    $r = $admin->pedir('GET', '/admin/index.php');
    $html = $r['html'];
    h_check($r['estado'] === 200, 'index.php con la lista responde 200');
    foreach (['qa-rara', 'qa-evento'] as $s) {
        h_check(str_contains($html, 'id="mas-' . $s . '"'), 'hay un <dialog> id="mas-' . $s . '"');
    }
    h_check(str_contains($html, '&lt;b&gt;'), 'el nombre raro sale escapado (&lt;b&gt;)');
    h_check(!str_contains($html, '<b>"comillas"'), 'el nombre raro no sale sin escapar');
    h_check(!str_contains($html, 'slug:'), 'la tarjeta ya no muestra «slug:»');
    h_check(!str_contains($html, 'class="party-url"'), 'la tarjeta ya no trae el campo con la URL');
    preg_match_all('/<div class="fiesta-acciones">(.*?)<\/div>/s', $html, $bloques);
    h_check(count($bloques[1]) >= 3, 'una barra de acciones por tarjeta (' . count($bloques[1]) . ')');
    foreach ($bloques[1] as $i => $b) {
        $n = preg_match_all('/<(?:a|button)\b/', $b);
        h_check($n <= 4, 'la tarjeta ' . $i . ' tiene como mucho cuatro botones (tiene ' . $n . ')');
    }
    $r2 = $admin->pedir('GET', '/admin/index.php?tipo[]=x&q=' . str_repeat('a', 500));
    h_check($r2['estado'] === 200, 'tipo[]=x y búsqueda larga responden 200');
    h_check(!preg_match('/Warning|Notice|Deprecated/', $r2['html']), 'tipo[]=x y búsqueda larga sin Warning ni Notice');
    $r3 = $admin->pedir('GET', '/admin/index.php?tipo=terminadas');
    h_check(!str_contains($r3['html'], 'id="mas-qa-evento"'), 'terminadas no lista a qa-evento (sin fecha)');
    $r4 = $admin->pedir('GET', '/admin/index.php?q=zzzz-no-existe');
    h_check(!str_contains($r4['html'], 'id="mas-qa-evento"') && str_contains($r4['html'], 'Ninguna fiesta'), 'búsqueda sin resultados: aviso y sin tarjetas');
}

// ── Permisos del operador por URL directa y por POST (A7, Vigía) ───────────────────────────────
// Solo-super: la lista de _acceso.php + las que se cuidan solas (usuarios, contenido, index con view/action).
if (!$solo || in_array('permisos', $solo, true) || in_array('index.php', $solo, true)) {
    $soloSuper = ['/admin/invitations.php?party=qa-evento', '/admin/comprobante.php?p=qa-evento', '/admin/aceptaciones.php?party=qa-evento',
        '/admin/leads.php', '/admin/planes.php', '/admin/finanzas.php', '/admin/ajustes.php', '/admin/marca.php', '/admin/usuarios.php',
        '/admin/contenido.php', '/admin/index.php?view=temas', '/admin/index.php?action=nueva', '/admin/index.php?action=editar&slug=qa-evento'];
    foreach ($soloSuper as $ruta) {
        $r = $operador->pedir('GET', $ruta);
        h_check($r['estado'] === 403, 'operador, ' . $ruta . ': 403 (fue ' . $r['estado'] . ')');
    }
    // Fiesta ajena: las páginas por fiesta responden 403.
    foreach (['/admin/album.php?party=qa-ajeno', '/admin/mensajes.php?p=qa-ajeno', '/admin/event-profile.php?party=qa-ajeno'] as $ruta) {
        $r = $operador->pedir('GET', $ruta);
        h_check($r['estado'] === 403, 'operador, fiesta ajena, ' . $ruta . ': 403 (fue ' . $r['estado'] . ')');
    }
    // Acciones POST de la tarjeta con un CSRF válido de la sesión del operador: sin efecto.
    $pagOp = $operador->pedir('GET', '/admin/index.php');
    $csrfOp = $operador->csrf($pagOp['html']);
    if ($csrfOp === '') { $csrfOp = $operador->csrf($operador->pedir('GET', '/admin/perfil.php')['html']); }
    h_check($csrfOp !== '', 'el operador obtiene un CSRF válido de su sesión');
    $contar = static fn(): int => (int) cb_pdo()->query('SELECT COUNT(*) FROM cc_parties')->fetchColumn();
    $estadoFiesta = static function (string $slug): array {
        $d = cb_load_parties();
        $f = ($d['parties'] ?? $d)[$slug] ?? null;
        return $f === null ? ['existe' => false] : ['existe' => true, 'invitados' => count($f['invitados'] ?? []), 'juegos3d' => $f['juegos3d'] ?? null];
    };
    $antes = $estadoFiesta('qa-ajeno');
    $total = $contar();
    h_check($antes['existe'], 'qa-ajeno existe antes de las acciones');
    $acciones = [
        'duplicar' => ['action' => 'duplicar', 'slug' => 'qa-ajeno'],
        'eliminar' => ['action' => 'eliminar', 'slug' => 'qa-ajeno'],
        'juegos3d' => ['action' => 'juegos3d', 'slug' => 'qa-ajeno', 'prender' => '1'],
        'invitados_agregar' => ['action' => 'invitados_agregar', 'slug' => 'qa-ajeno', 'nombre' => 'Invitado QA', 'genero' => 'f'],
    ];
    foreach ($acciones as $nombre => $datos) {
        $r = $operador->pedir('POST', '/admin/index.php', $datos + ['csrf' => $csrfOp]);
        h_check($r['estado'] !== 500, 'operador, ' . $nombre . ' sobre fiesta ajena: no revienta (' . $r['estado'] . ')');
        h_check(!str_contains($r['ubicacion'], 'ok=duplicada') && !str_contains($r['ubicacion'], 'ok=eliminada') && !str_contains($r['ubicacion'], 'ok=envio'),
            'operador, ' . $nombre . ' sobre fiesta ajena: no redirige a un aviso de éxito («' . $r['ubicacion'] . '»)');
        h_check($estadoFiesta('qa-ajeno') === $antes, 'operador, ' . $nombre . ' sobre fiesta ajena: la fiesta no cambió en la base');
        h_check($contar() === $total, 'operador, ' . $nombre . ' sobre fiesta ajena: no cambió la cantidad de fiestas (' . $contar() . ' de ' . $total . ')');
    }
    // Sobre su PROPIA fiesta, duplicar y eliminar son solo del super.
    $propia = $estadoFiesta('qa-evento');
    foreach (['duplicar', 'eliminar'] as $nombre) {
        $r = $operador->pedir('POST', '/admin/index.php', ['action' => $nombre, 'slug' => 'qa-evento', 'csrf' => $csrfOp]);
        h_check(!str_contains($r['ubicacion'], 'ok=duplicada') && !str_contains($r['ubicacion'], 'ok=eliminada'),
            'operador, ' . $nombre . ' sobre su fiesta: no redirige a un aviso de éxito («' . $r['ubicacion'] . '»)');
        h_check($estadoFiesta('qa-evento') === $propia, 'operador, ' . $nombre . ' sobre su fiesta: sin efecto en la base');
        h_check($contar() === $total, 'operador, ' . $nombre . ' sobre su fiesta: no cambió la cantidad de fiestas');
    }
    // El HTML del operador no trae la fiesta ajena ni enlaces a páginas solo-super.
    $html = $operador->pedir('GET', '/admin/index.php')['html'];
    h_check(!str_contains($html, 'id="mas-qa-ajeno"'), 'operador: index.php sin id="mas-qa-ajeno"');
    foreach (['usuarios.php', 'finanzas.php', 'ajustes.php', 'planes.php', 'leads.php', 'marca.php', 'contenido.php', 'view=temas'] as $enlace) {
        h_check(!str_contains($html, $enlace), 'operador: index.php sin enlace a «' . $enlace . '»');
    }
}

echo "admin-marco-http: $pruebas comprobaciones, $fallos fallos\n";
exit($fallos ? 1 : 0);
