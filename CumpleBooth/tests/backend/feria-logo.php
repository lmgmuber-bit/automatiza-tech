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
function l_logos(): array { global $tmp; return array_values(array_map('basename', glob($tmp . '/logos/*') ?: [])); }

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

echo "OK: $tests comprobaciones\n";
