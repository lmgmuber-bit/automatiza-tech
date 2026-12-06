<?php
/**
 * Logo del organizador de un evento (AT-CUMPLECLICK-031, anexo del 5-dic-2026).
 *
 * El logo es un archivo por evento, sin columna en la base (como los fondos): `ferias-logos/<id>-<huella8>.png`.
 * Esta prueba cubre la puerta de entrada (solo PNG/JPG/WebP por contenido, tope 3 MB, nada de SVG, reencodado a PNG
 * con transparencia y lado mayor de 1200 px), el reemplazo y el retiro (el archivo anterior se borra), la copia al
 * duplicar el evento y que la respuesta pública lleve `logo`.
 *
 * Nunca toca la carpeta real del repositorio: `CC_FERIA_LOGOS_DIR` apunta a una carpeta temporal.
 */
if (PHP_SAPI !== 'cli') { exit(2); }
$raiz = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/cumpleclick-feria-logo-' . bin2hex(random_bytes(4));
mkdir($tmp . '/logos', 0770, true);
register_shutdown_function(static function () use ($tmp): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname()); }
    @rmdir($tmp);
});
foreach ([
    'CC_STORAGE_MODE' => 'db', 'CC_PDO_DSN' => 'sqlite:' . $tmp . '/test.sqlite', 'CC_APP_HMAC_KEY' => str_repeat('b', 64),
    'CC_PUBLIC_BASE_URL' => 'https://example.test/app', 'CC_PHOTO_DIR' => $tmp . '/photos', 'CC_STATE_DIR' => $tmp . '/state',
    'CC_INVITATION_DIR' => $tmp . '/invitations', 'CUMPLECLICK_CONFIG_FILE' => $tmp . '/no-config.php',
    'CC_AJUSTES_PATH' => $tmp . '/ajustes.json', 'CC_FERIA_LOGOS_DIR' => $tmp . '/logos',
] as $k => $v) { putenv($k . '=' . $v); }
require $raiz . '/public/lib.php';
require $raiz . '/public/lib.ferias.php';
require_once __DIR__ . '/_migraciones.php';
cb_test_migrar_todo(cb_pdo());

$tests = 0;
function l_check(bool $cond, string $msg): void { global $tests; $tests++; if (!$cond) { throw new RuntimeException('FAIL: ' . $msg); } }
function l_archivo(string $nombre, string $bytes): string { global $tmp; $p = $tmp . '/' . $nombre; file_put_contents($p, $bytes); return $p; }
function l_png(int $w, int $h, array $rgb = [200, 30, 30], bool $transparente = true): string
{
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, false); imagesavealpha($im, true);
    imagefilledrectangle($im, 0, 0, $w, $h, imagecolorallocatealpha($im, 255, 255, 255, $transparente ? 127 : 0));
    imagefilledellipse($im, intdiv($w, 2), intdiv($h, 2), intdiv($w, 2), intdiv($h, 2), imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], 0));
    ob_start(); imagepng($im); return (string) ob_get_clean();
}
function l_jpeg(int $w, int $h): string { $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 20, 90, 200)); ob_start(); imagejpeg($im, null, 85); return (string) ob_get_clean(); }
function l_webp(int $w, int $h): string { $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 20, 160, 60)); ob_start(); imagewebp($im, null, 85); return (string) ob_get_clean(); }
function l_preparar(string $nombre, string $bytes): array { $p = l_archivo($nombre, $bytes); return cb_feria_logo_preparar($p, filesize($p)); }
// Solo los PNG de logo: la carpeta también guarda el marcador `<id>.actual` y el bloqueo `.bloqueo-<id>`.
function l_logos(): array { global $tmp; return array_values(array_filter(array_map('basename', glob($tmp . '/logos/*') ?: []), static fn($n) => (bool) preg_match('/\A\d+-[0-9a-f]{8}\.png\z/', $n))); }

// ── La puerta de entrada ────────────────────────────────────────────────────
$png = l_preparar('logo.png', l_png(1600, 800));
l_check($png['ok'] === true, 'acepta un PNG');
$info = getimagesizefromstring($png['png']);
l_check($info !== false && $info[2] === IMAGETYPE_PNG, 'sale como PNG');
l_check($info[0] === 1200 && $info[1] === 600, 'el lado mayor queda en 1200 px y conserva la proporción (sale ' . $info[0] . '×' . $info[1] . ')');
$im = imagecreatefromstring($png['png']);
l_check(((imagecolorat($im, 2, 2) >> 24) & 0x7F) === 127, 'conserva la transparencia del fondo');
l_check(((imagecolorat($im, 600, 300) >> 24) & 0x7F) === 0, 'y el dibujo sigue opaco');
$chico = l_preparar('chico.png', l_png(300, 120));
$infoChico = getimagesizefromstring($chico['png']);
l_check($chico['ok'] && $infoChico[0] === 300 && $infoChico[1] === 120, 'un logo chico no se agranda');

$jpg = l_preparar('logo.jpg', l_jpeg(900, 1400));
l_check($jpg['ok'] && getimagesizefromstring($jpg['png'])[2] === IMAGETYPE_PNG, 'acepta un JPG y lo pasa a PNG');
l_check(getimagesizefromstring($jpg['png'])[1] === 1200, 'el JPG alto también queda en 1200 px de alto');
if (function_exists('imagewebp')) {
    $webp = l_preparar('logo.webp', l_webp(640, 640));
    l_check($webp['ok'] && getimagesizefromstring($webp['png'])[2] === IMAGETYPE_PNG, 'acepta un WebP y lo pasa a PNG');
}

$svg = l_preparar('logo.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>');
l_check($svg['ok'] === false && str_contains($svg['error'], 'PNG, JPG o WebP'), 'rechaza un SVG con un mensaje claro');
$disfrazado = l_preparar('logo-falso.png', "<?php echo 'hola'; ?>\nno es una imagen");
l_check($disfrazado['ok'] === false, 'rechaza un archivo que no es imagen aunque se llame .png');
$gif = l_preparar('logo.gif', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
l_check($gif['ok'] === false, 'rechaza un GIF');
$grande = l_archivo('grande.png', l_png(50, 50) . str_repeat("\0", 3 * 1024 * 1024));
$r = cb_feria_logo_preparar($grande, filesize($grande));
l_check($r['ok'] === false && str_contains($r['error'], '3 MB'), 'rechaza más de 3 MB');
$vacio = l_preparar('vacio.png', '');
l_check($vacio['ok'] === false, 'rechaza un archivo vacío');

// Carga escondida después del final del PNG: el reencodado la descarta.
$conCarga = l_preparar('carga.png', l_png(200, 100) . '<?php system($_GET["c"]); ?>');
l_check($conCarga['ok'] && !str_contains($conCarga['png'], '<?php'), 'el reencodado descarta lo escondido detrás de la imagen');

// Bomba de descompresión: la cabecera dice 30000×30000 y no se llega a decodificar.
$bomba = l_png(8, 8);
$bomba = substr_replace($bomba, pack('NN', 30000, 30000), 16, 8);
$r = l_preparar('bomba.png', $bomba);
l_check($r['ok'] === false && str_contains($r['error'], 'píxeles'), 'rechaza una imagen gigante antes de decodificarla');
// Re-revisión B: el tope es 16 Mpx (un mapa de GD de ~64 MB como máximo). 5000×4000 = 20 Mpx se rechaza; 4000×4000 no.
$sobreTope = substr_replace(l_png(8, 8), pack('NN', 5000, 4000), 16, 8);
l_check(l_preparar('sobre-tope.png', $sobreTope)['ok'] === false, 'una imagen de 20 Mpx se rechaza (tope 16 Mpx)');
l_check(CB_FERIA_LOGO_MAX_PIXELES === 16000000 && 4000 * 4000 <= CB_FERIA_LOGO_MAX_PIXELES, 'una foto de 4000×4000 sigue entrando');

// ── Guardar, reemplazar, quitar ─────────────────────────────────────────────
$hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Santiago')))->format('Y-m-d');
[$datos, $errores] = cb_feria_validar(['nombre' => 'Feria de prueba', 'organizador' => 'Academia Inventada', 'fecha' => $hoy,
    'mundos_infantil' => ['hielo'], 'retencion_dias' => 7, 'max_fotos' => 100, 'activa' => '1']);
l_check($errores === [], 'feria válida');
$feria = cb_feria_guardar($datos, null, 'test');
l_check(cb_feria_logo($feria) === '', 'sin logo, cadena vacía');
l_check((cb_feria_publica($feria)['logo'] ?? null) === '', 'y la respuesta pública trae logo vacío');

$ruta = cb_feria_logo_guardar($feria['id'], $png['png']);
l_check((bool) preg_match('#^ferias-logos/' . $feria['id'] . '-[0-9a-f]{8}\.png$#', $ruta), 'el nombre lleva el id y una huella del contenido: ' . $ruta);
l_check(cb_feria_logo($feria) === $ruta && cb_feria_publica($feria)['logo'] === $ruta, 'la respuesta pública trae la ruta del logo');
l_check(is_file($tmp . '/logos/' . basename($ruta)) && file_get_contents($tmp . '/logos/' . basename($ruta)) === $png['png'], 'el archivo queda en la carpeta');
l_check(cb_feria_logo_guardar($feria['id'], $png['png']) === $ruta && count(l_logos()) === 1, 'guardar el mismo logo no cambia el nombre ni duplica');

$ruta2 = cb_feria_logo_guardar($feria['id'], $jpg['png']);
l_check($ruta2 !== $ruta, 'otro logo, otro nombre (el CDN no sirve el viejo)');
l_check(l_logos() === [basename($ruta2)], 'reemplazar borra el archivo anterior del evento');

// Otro evento con su logo: quitar el de uno no toca el del otro.
$otra = cb_feria_guardar(array_merge($datos, ['nombre' => 'Otra feria']), null, 'test');
$rutaOtra = cb_feria_logo_guardar($otra['id'], $chico['png']);
cb_feria_logo_quitar($feria['id']);
l_check(cb_feria_logo($feria) === '' && l_logos() === [basename($rutaOtra)], 'quitar borra solo el logo de ese evento');
// Un id que es prefijo de otro (1 y 10…) no se confunde.
l_check(cb_feria_logo(['id' => (int) ($otra['id'] . '0')]) === '', 'un id con el mismo prefijo no ve el logo ajeno');

// ── Duplicar se lleva el logo ───────────────────────────────────────────────
$copia = cb_feria_duplicar($otra['id'], 'test');
$rutaCopia = cb_feria_logo($copia);
l_check($rutaCopia !== '' && str_starts_with(basename($rutaCopia), $copia['id'] . '-'), 'la copia tiene su propio archivo de logo');
l_check(file_get_contents($tmp . '/logos/' . basename($rutaCopia)) === $chico['png'], 'con el mismo contenido');
cb_feria_logo_quitar($copia['id']);
l_check(cb_feria_logo($otra) === $rutaOtra, 'quitar el de la copia no toca el del original');

// ── Revisión B de Codex (5-dic): concurrencia, borrados que fallan, aviso al duplicar, EXIF ──────────────
// 1. Dos reemplazos a la vez del logo de la misma feria no pueden dejarla sin logo. Dos procesos de PHP guardan su
//    propio logo 60 veces cada uno; después de cada guardado debe existir un logo, y al final exactamente uno.
//    (Sin el bloqueo, el primer intento de esta prueba vio la feria vacía 30 veces de 120.)
$carrera = cb_feria_guardar(array_merge($datos, ['nombre' => 'Feria carrera']), null, 'test');
$hijo = $tmp . '/hijo.php';
file_put_contents($hijo, '<?php
require ' . var_export($raiz . '/public/lib.php', true) . ';
require ' . var_export($raiz . '/public/lib.ferias.php', true) . ';
$id = (int) $argv[1]; $semilla = (int) $argv[2]; $vacios = 0;
for ($i = 0; $i < 60; $i++) {
    $im = imagecreatetruecolor(40, 20); imagefill($im, 0, 0, imagecolorallocate($im, $semilla, $i, 7));
    ob_start(); imagepng($im); $png = (string) ob_get_clean();
    cb_feria_logo_guardar($id, $png);
    // Se mira con el mismo bloqueo, en un momento quieto: entre dos reemplazos tiene que haber logo.
    $vacio = cb_feria_logo_con_bloqueo($id, static function () use ($id): bool {
        $l = cb_feria_logo(["id" => $id]);
        return $l === "" || !is_file(cb_feria_logos_dir() . "/" . basename($l));
    });
    if ($vacio) { $vacios++; }
}
echo $vacios;
');
$procesos = [];
foreach ([11, 222] as $semilla) {
    $procesos[] = proc_open([PHP_BINARY, '-d', 'xdebug.mode=off', $hijo, (string) $carrera['id'], (string) $semilla],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tub, $raiz, getenv());
    $tuberias[] = $tub;
}
$vacios = 0; $salidas = '';
foreach ($procesos as $i => $p) {
    $out = stream_get_contents($tuberias[$i][1]); $err = stream_get_contents($tuberias[$i][2]); proc_close($p);
    // Un error fatal de PHP sale por stdout en la consola: la salida tiene que ser solo el número.
    if (!preg_match('/\A\d+\z/', trim($out))) { $salidas .= 'salida inesperada: ' . $out; }
    $vacios += (int) trim($out); $salidas .= $err;
}
l_check(trim($salidas) === '', 'los procesos de la carrera no fallan: ' . substr($salidas, 0, 300));
l_check($vacios === 0, 'en ningún momento la feria quedó sin logo durante los reemplazos simultáneos (' . $vacios . ' veces vacía)');
$quedan = array_filter(l_logos(), static fn($n) => str_starts_with($n, $carrera['id'] . '-'));
l_check(count($quedan) === 1 && cb_feria_logo($carrera) === 'ferias-logos/' . reset($quedan), 'al final queda exactamente un logo y es el que se entrega (' . count($quedan) . ')');

// 2. Un borrado que falla se informa, y la API nunca entrega un logo que el admin quitó.
$traba = cb_feria_guardar(array_merge($datos, ['nombre' => 'Feria trabada']), null, 'test');
$viejo = cb_feria_logo_guardar($traba['id'], $png['png']);
$rutaVieja = $tmp . '/logos/' . basename($viejo);
$soltar = null;
if (PHP_OS_FAMILY === 'Windows') {
    // En Windows chmod 0444 pone el atributo de solo lectura y unlink() falla de verdad. (Un archivo abierto no sirve:
    // PHP abre con permiso de borrado compartido y unlink lo borra igual.)
    chmod($rutaVieja, 0444); $soltar = static function () use ($rutaVieja): void { @chmod($rutaVieja, 0666); };
} elseif (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
    chmod($tmp . '/logos', 0555); $soltar = static function () use ($tmp): void { chmod($tmp . '/logos', 0775); };
}
if ($soltar === null) {
    echo "AVISO: no se pudo simular un unlink() fallido en este sistema; se omiten esas comprobaciones.\n";
} else {
    if (PHP_OS_FAMILY === 'Windows') {
        $sinBorrar = 0;
        $nuevo = cb_feria_logo_guardar($traba['id'], $jpg['png'], $sinBorrar);
        l_check($sinBorrar === 1, 'reemplazar informa que el logo anterior no se pudo borrar');
        l_check(cb_feria_logo($traba) === $nuevo, 'y aun así la API entrega el logo nuevo, nunca el viejo');
        $estado = cb_feria_logo_quitar($traba['id']);
        l_check($estado === 'oculto', 'quitar con un archivo que no se deja borrar avisa «oculto» (' . $estado . ')');
        l_check(cb_feria_logo($traba) === '', 'y la API ya no entrega ningún logo');
    }
    $soltar();
    l_check(cb_feria_logo_quitar($traba['id']) === 'ok' && cb_feria_logo($traba) === '', 'liberado el archivo, quitar termina de borrar');
    l_check(!array_filter(l_logos(), static fn($n) => str_starts_with($n, $traba['id'] . '-')), 'y no queda ningún archivo de esa feria');
}
l_check(cb_feria_logo_quitar($traba['id']) === 'ok', 'quitar sin logo es ok');
$nuevaTraba = cb_feria_logo_guardar($traba['id'], $chico['png']);
l_check(cb_feria_logo($traba) === $nuevaTraba, 'después de quitar, se puede volver a poner un logo');

// 3. Si la copia del logo falla al duplicar, la feria se crea igual y queda el aviso para el panel.
$conLogo = cb_feria_guardar(array_merge($datos, ['nombre' => 'Feria con logo']), null, 'test');
cb_feria_logo_guardar($conLogo['id'], $chico['png']);
$siguiente = (int) cb_pdo()->query('SELECT COALESCE(MAX(id), 0) + 1 FROM cc_ferias')->fetchColumn();
mkdir($tmp . '/logos/' . $siguiente . '.actual');   // el marcador de la copia no se puede escribir: la copia falla
$copiaMala = cb_feria_duplicar($conLogo['id'], 'test');
l_check($copiaMala['id'] === $siguiente, 'la copia se creó con el id previsto');
l_check(($copiaMala['logo_no_copiado'] ?? false) === true, 'la copia avisa que el logo no se copió');
// Re-revisión B: si el marcador no se pudo escribir, el PNG que creó esa operación se revierte y la API no lo entrega.
l_check(cb_feria_logo($copiaMala) === '' && !array_filter(l_logos(), static fn($n) => str_starts_with($n, $copiaMala['id'] . '-')),
    'la copia fallida no deja un PNG huérfano que la API entregue');
rmdir($tmp . '/logos/' . $siguiente . '.actual');
$copiaBuena = cb_feria_duplicar($conLogo['id'], 'test');
l_check(empty($copiaBuena['logo_no_copiado']) && cb_feria_logo($copiaBuena) !== '', 'una copia normal no avisa nada y lleva su logo');

// ── Ronda 4 (decisión de Confeti, 5-dic): sin respaldo. Una feria tiene logo SOLO si `<id>.actual` apunta a un PNG
// válido que existe. El logo nunca estuvo en PROD, así que ninguna feria tiene logo sin marcador.
$logosDe = static fn(int $id): array => array_values(array_filter(l_logos(), static fn($n) => str_starts_with($n, $id . '-')));

// (a) Sin marcador → sin logo, aunque haya PNG de esa feria en la carpeta.
$sinMarca = cb_feria_guardar(array_merge($datos, ['nombre' => 'Feria sin marcador']), null, 'test');
file_put_contents($tmp . '/logos/' . $sinMarca['id'] . '-0a0a0a0a.png', $chico['png']);
l_check(!is_file(cb_feria_logo_marcador($sinMarca['id'])) && cb_feria_logo($sinMarca) === '', '(a) sin marcador no hay logo, aunque exista un PNG');

// (b) Marcador que apunta a un archivo inexistente, vacío o con un nombre raro → sin logo.
$sobra = cb_feria_guardar(array_merge($datos, ['nombre' => 'Feria sobrante']), null, 'test');
$viejoSobrante = cb_feria_logo_guardar($sobra['id'], $chico['png']);
cb_feria_logo_marcar($sobra['id'], $sobra['id'] . '-0badc0de.png');
l_check(is_file($tmp . '/logos/' . basename($viejoSobrante)) && cb_feria_logo($sobra) === '', '(b) marcador a un archivo inexistente: sin logo, aunque quede otro PNG');
cb_feria_logo_marcar($sobra['id'], '../../etc/passwd');
l_check(cb_feria_logo($sobra) === '', '(b) marcador con un nombre raro: sin logo');
cb_feria_logo_marcar($sobra['id'], '');
l_check(cb_feria_logo($sobra) === '', '(b) marcador vacío: sin logo');

// (c) El marcador falla después de publicar: la API no entrega el PNG nuevo y el logo anterior queda intacto.
$rev = cb_feria_guardar(array_merge($datos, ['nombre' => 'Feria revertir']), null, 'test');
$anterior = cb_feria_logo_guardar($rev['id'], $chico['png']);
$marcadorRev = cb_feria_logo_marcador($rev['id']);
$trabar = null;
if (PHP_OS_FAMILY === 'Windows') {
    chmod($marcadorRev, 0444);   // en Windows no se puede reemplazar un archivo de solo lectura: el marcador falla de verdad
    $trabar = static function () use ($marcadorRev): void { chmod($marcadorRev, 0666); };
} elseif (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
    chmod($tmp . '/logos', 0555);
    $trabar = static function () use ($tmp): void { chmod($tmp . '/logos', 0775); };
}
if ($trabar === null) {
    echo "AVISO: no se pudo simular un marcador que falla en este sistema; se omite (c).\n";
} else {
    $lanzo = false;
    try { cb_feria_logo_guardar($rev['id'], $png['png']); } catch (RuntimeException $e) { $lanzo = true; }
    $trabar();
    $nombreNuevo = $rev['id'] . '-' . substr(hash('sha256', $png['png']), 0, 8) . '.png';
    l_check($lanzo, '(c) si el marcador no se puede escribir, guardar informa error');
    l_check(cb_feria_logo($rev) === $anterior, '(c) la API sigue entregando el logo anterior');
    l_check($logosDe($rev['id']) === [basename($anterior)] && !in_array($nombreNuevo, l_logos(), true), '(c) el PNG nuevo se revirtió y el anterior quedó intacto');
}
// Mismo contenido que el vigente + marcador que falla: no se borra lo que ya estaba (no lo creó esta operación).
if (PHP_OS_FAMILY === 'Windows') {
    chmod($marcadorRev, 0444);
    try { cb_feria_logo_guardar($rev['id'], $chico['png']); } catch (RuntimeException $e) { /* esperado o no: da igual */ }
    chmod($marcadorRev, 0666);
    l_check(is_file($tmp . '/logos/' . basename($anterior)) && cb_feria_logo($rev) === $anterior, 'un PNG que existía antes de la operación no se revierte');
}

// Reversión con doble falla, probada directamente (sin ganchos globales): si el PNG no se deja borrar, se aparta como
// `.revertido-*`, que no calza con el nombre de un logo; queda anotado en el registro.
if (PHP_OS_FAMILY === 'Windows') {
    $registro = $tmp . '/php-errores.log';
    $registroAntes = ini_set('error_log', $registro);
    $huerfano = $tmp . '/logos/' . $rev['id'] . '-1234abcd.png';
    file_put_contents($huerfano, $chico['png']);
    chmod($huerfano, 0444);   // solo lectura: unlink() falla de verdad
    cb_feria_logo_revertir($rev['id'], $huerfano);
    ini_set('error_log', (string) $registroAntes);
    $apartados = glob($tmp . '/logos/.revertido-*') ?: [];
    l_check(!file_exists($huerfano) && count($apartados) === 1, 'doble falla: el PNG que no se deja borrar queda apartado como .revertido-*');
    l_check(!in_array(basename($huerfano), l_logos(), true) && cb_feria_logo($rev) === $anterior, 'doble falla: nunca se entrega');
    l_check(str_contains((string) @file_get_contents($registro), 'no se pudo revertir'), 'doble falla: queda anotado en el registro');
    foreach ($apartados as $f) { chmod($f, 0666); }
} else {
    echo "AVISO: la doble falla de la reversión solo se simula en Windows; se omite.\n";
}

// Limpieza bajo el bloqueo: guardar o quitar borran los `.revertido-*` y los PNG viejos de ESA feria, no los de otra.
$ajenaLimpieza = $tmp . '/logos/.revertido-ffff-' . $sobra['id'] . '-77777777.png';
file_put_contents($ajenaLimpieza, 'x');
file_put_contents($tmp . '/logos/' . $rev['id'] . '-0f0f0f0f.png', $chico['png']);
$actualRev = cb_feria_logo_guardar($rev['id'], $jpg['png']);
l_check($logosDe($rev['id']) === [basename($actualRev)], 'guardar limpia los PNG viejos de la feria');
l_check(!array_filter(glob($tmp . '/logos/.revertido-*') ?: [], static fn($f) => str_contains(basename($f), '-' . $rev['id'] . '-')), 'guardar limpia los .revertido-* de la feria');
l_check(is_file($ajenaLimpieza), 'y no toca los de otra feria');
file_put_contents($tmp . '/logos/.revertido-eeee-' . $rev['id'] . '-66666666.png', 'x');
l_check(cb_feria_logo_quitar($rev['id']) === 'ok' && $logosDe($rev['id']) === [] && !glob($tmp . '/logos/.revertido-eeee-*'), 'quitar también limpia todo lo de esa feria');
unlink($ajenaLimpieza);

// Ronda 3, punto 2: si ya existe un archivo con el nombre final y OTRO contenido (mismo prefijo de huella o alterado),
// guardar no lo pisa ni lo marca como creado: aborta sin tocarlo.
$ajeno = $tmp . '/logos/' . $rev['id'] . '-' . substr(hash('sha256', $png['png']), 0, 8) . '.png';
file_put_contents($ajeno, 'contenido ajeno');
$lanzo = false;
try { cb_feria_logo_guardar($rev['id'], $png['png']); } catch (RuntimeException $e) { $lanzo = true; }
l_check($lanzo && file_get_contents($ajeno) === 'contenido ajeno', 'un archivo con el mismo nombre y otro contenido no se pisa: se aborta');
unlink($ajeno);

// R1. Duplicar mientras otra petición reemplaza el logo del origen: la copia nunca falla por leer a medias.
$origenCarrera = cb_feria_guardar(array_merge($datos, ['nombre' => 'Feria origen carrera']), null, 'test');
cb_feria_logo_guardar($origenCarrera['id'], $chico['png']);
$destinoCarrera = cb_feria_guardar(array_merge($datos, ['nombre' => 'Feria destino carrera']), null, 'test');
$reemplazador = proc_open([PHP_BINARY, $hijo, (string) $origenCarrera['id'], '77'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubR, $raiz, getenv());
$fallosCopia = 0; $copias = 0;
do {
    try { cb_feria_logo_copiar($origenCarrera['id'], $destinoCarrera['id']); $copias++; } catch (Throwable $e) { $fallosCopia++; }
    $estadoR = proc_get_status($reemplazador);
} while ($estadoR['running'] && $copias + $fallosCopia < 2000);
$outR = stream_get_contents($tubR[1]); stream_get_contents($tubR[2]); proc_close($reemplazador);
l_check(preg_match('/\A\d+\z/', trim($outR)) === 1, 'el proceso que reemplaza termina bien: ' . substr($outR, 0, 200));
l_check($fallosCopia === 0, 'copiar el logo nunca falla mientras el origen se reemplaza (' . $fallosCopia . ' fallas en ' . ($copias + $fallosCopia) . ' copias)');

// R3. Una foto grande de celular (4000×3000, EXIF 6) se reduce ANTES de girarse: un solo mapa grande en memoria.
if (function_exists('exif_read_data')) {
    $grandeExif = (static function (): string {
        $im = imagecreatetruecolor(4000, 3000); imagefill($im, 0, 0, imagecolorallocate($im, 0, 0, 255));
        imagefilledrectangle($im, 0, 0, 999, 2999, imagecolorallocate($im, 255, 0, 0));
        ob_start(); imagejpeg($im, null, 70); $j = (string) ob_get_clean(); imagedestroy($im);
        $tiff = 'MM' . pack('n', 42) . pack('N', 8) . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('nn', 6, 0) . pack('N', 0);
        $app1 = "Exif\0\0" . $tiff;
        return substr($j, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($j, 2);
    })();
    $rutaGrande = l_archivo('grande-exif.jpg', $grandeExif);
    gc_collect_cycles();
    $base = memory_get_usage();
    if (function_exists('memory_reset_peak_usage')) { memory_reset_peak_usage(); }
    $rg = cb_feria_logo_preparar($rutaGrande, filesize($rutaGrande));
    $pico = memory_get_peak_usage() - $base;
    echo "Pico de memoria al preparar 4000×3000 con EXIF 6: " . round($pico / 1048576) . " MB\n";
    $ig = getimagesizefromstring($rg['png']);
    l_check($rg['ok'] && $ig[0] === 900 && $ig[1] === 1200, 'la foto grande sale enderezada y reducida (' . $ig[0] . '×' . $ig[1] . ')');
    // Un mapa de 4000×3000 en GD ocupa ~48 MB; girar antes de reducir sumaba otro igual (~96 MB).
    l_check($pico < 70 * 1024 * 1024, 'el pico de memoria queda acotado a un solo mapa grande (' . round($pico / 1048576) . ' MB)');
} else {
    echo "AVISO: sin exif no se mide el giro de una foto grande.\n";
}

// 4. Un JPG con orientación EXIF (cámara del celular) se endereza antes de reencodar, si PHP tiene exif.
$exifJpg = (static function (): string {
    $im = imagecreatetruecolor(200, 100); imagefill($im, 0, 0, imagecolorallocate($im, 0, 0, 255));
    imagefilledrectangle($im, 0, 0, 49, 99, imagecolorallocate($im, 255, 0, 0));   // franja roja a la izquierda
    ob_start(); imagejpeg($im, null, 95); $j = (string) ob_get_clean();
    // APP1 Exif mínimo: TIFF big-endian, IFD0 con una entrada Orientation (0x0112) = 6 (girar 90° a la derecha).
    $tiff = 'MM' . pack('n', 42) . pack('N', 8) . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('nn', 6, 0) . pack('N', 0);
    $app1 = "Exif\0\0" . $tiff;
    return substr($j, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($j, 2);
})();
if (function_exists('exif_read_data')) {
    $girado = l_preparar('girado.jpg', $exifJpg);
    $gi = getimagesizefromstring($girado['png']);
    l_check($girado['ok'] && $gi[0] === 100 && $gi[1] === 200, 'el JPG con Orientation=6 sale enderezado (' . $gi[0] . '×' . $gi[1] . ')');
    $gim = imagecreatefromstring($girado['png']);
    $arriba = imagecolorsforindex($gim, imagecolorat($gim, 50, 10));
    l_check($arriba['red'] > 200 && $arriba['blue'] < 60, 'la franja que estaba a la izquierda queda arriba');
} else {
    echo "AVISO: esta instalación de PHP no tiene exif; la orientación EXIF no se aplica (limitación anotada).\n";
}

echo "OK: $tests comprobaciones\n";
