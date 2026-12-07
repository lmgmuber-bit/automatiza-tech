<?php
/** Texto de WhatsApp manual, bloque del panel y correo visto. Solo muestra y copia; nada se envía.
 * Con AT_WP_LOAD usa las funciones de escape reales de WordPress (SHORTINIT: sin tema, sin plugins, sin escribir en la base).
 * Sin AT_WP_LOAD usa un reemplazo equivalente de esc_*; el resto del código es el del tema. Datos inventados. */
$wp = getenv('AT_WP_LOAD');
$modo = 'reemplazos de esc_*';
if ($wp && is_file($wp)) {
    define('SHORTINIT', true);
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
    require $wp;
    require_once ABSPATH . WPINC . '/kses.php'; // esc_url lo necesita; SHORTINIT no lo carga
    $modo = 'WordPress real (SHORTINIT)';
} else {
    define('ABSPATH', __DIR__ . '/');
    function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
    function esc_attr($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
    function esc_textarea($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
    function esc_url($v) { return preg_match('#^https?://#', (string) $v) ? htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8') : ''; }
    function wp_json_encode($v) { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG); }
    function absint($v) { return abs((int) $v); }
    function add_action(...$a) {}
}
if (!function_exists('home_url')) { function home_url($p = '') { return 'https://automatizatech.cl' . $p; } }
if (!function_exists('get_template_directory_uri')) { function get_template_directory_uri() { return 'https://automatizatech.cl/wp-content/themes/automatiza-tech'; } }
if (!function_exists('add_filter')) { function add_filter(...$a) {} }
if (!function_exists('add_query_arg')) { function add_query_arg(...$a) { return ''; } }
if (!function_exists('get_option')) { function get_option($k, $d = false) { return $d; } }
if (!function_exists('wp_nonce_field')) { function wp_nonce_field(...$a) { return ''; } }
if (!function_exists('admin_url')) { function admin_url($p = '') { return 'https://automatizatech.cl/wp-admin/' . $p; } }
if (!function_exists('checked')) { function checked(...$a) { return ''; } }
if (!function_exists('current_user_can')) { function current_user_can(...$a) { return true; } }
$tema = __DIR__ . '/../../wp-content/themes/automatiza-tech/inc/plan-trabajo/';
require $tema . 'resena-puras.php';
require $tema . 'resena-correo.php';
require $tema . 'avance-panel.php';
$fallas = 0; $n = 0;
function ok($v, $m) { global $fallas, $n; $n++; if (!$v) { $fallas++; echo "FAIL $m\n"; } }
function tiene($h, $a) { return str_contains($h, $a); }

// ---------- 1. Texto puro ----------
$base = ['nombre' => 'Camila', 'proyecto' => 'Tienda Ejemplo', 'modo' => 'real'];
$t = at_rg_whatsapp_manual_texto($base);
ok(str_starts_with($t, 'Hola Camila, gracias por confiar en AutomatizaTech para Tienda Ejemplo. Si quieres, puedes contar tu experiencia en Google con una reseña honesta: nos ayuda a mejorar y les sirve a otros negocios. Si necesitas ayuda con algo, respóndenos aquí.'), 'plantilla aprobada con nombre y proyecto');
ok(str_ends_with($t, "Déjanos tu reseña aquí: https://automatizatech.cl/resena/\n\nSi no quieres recibir más estos mensajes, respóndenos BAJA."), 'cierre con enlace y BAJA');
ok(str_starts_with(at_rg_whatsapp_manual_texto(['proyecto' => 'X']), 'Hola, gracias por confiar'), 'sin nombre: Hola,');
ok(str_starts_with(at_rg_whatsapp_manual_texto(['nombre' => '   ', 'proyecto' => 'X']), 'Hola, gracias'), 'nombre en blanco: Hola,');
ok(str_starts_with(at_rg_whatsapp_manual_texto(['nombre' => 'hola', 'proyecto' => 'X']), 'Hola, gracias'), 'relleno «hola» del motor se trata como sin nombre');
$esp = at_rg_whatsapp_manual_texto(['nombre' => "Ñandú <b>José</b>\r\nBcc: a@b.cl", 'proyecto' => "Café & «Té» <script>x</script>\t  Ltda."]);
ok(!tiene($esp, '<b>') && !tiene($esp, '<script>') && !tiene($esp, "\r") && !tiene($esp, 'Bcc:' . "\n"), 'etiquetas y saltos fuera del nombre/proyecto');
ok(tiene($esp, 'Hola Ñandú José Bcc: a@b.cl,') && tiene($esp, 'para Café & «Té» x Ltda.'), 'tildes y símbolos se conservan; espacios colapsados');
ok(tiene(at_rg_whatsapp_manual_texto(['nombre' => 'Ana']), 'para tu proyecto.'), 'sin proyecto: «tu proyecto»');
ok(mb_strlen(at_rg_whatsapp_manual_texto(['nombre' => str_repeat('ñ', 200), 'proyecto' => str_repeat('p', 500)])) < 700, 'largos acotados');

// ---------- 2. Bloque del panel ----------
function intento(array $o = []): array {
    return array_replace_recursive(['id' => '11111111-2222-3333-4444-555555555555', 'modo' => 'real', 'tipo' => 'invitacion', 'nombre' => 'Camila', 'proyecto' => 'Tienda Ejemplo',
        'destinos' => ['correo' => 'camila@ejemplo.cl', 'whatsapp' => '+56900000000'],
        'correo' => ['estado' => 'aceptado'], 'whatsapp' => ['estado' => 'fallido']], $o);
}
$cli = ['tipo' => 'cliente', 'nombre' => 'Camila', 'email' => 'camila@ejemplo.cl', 'telefono' => '+56 9 0000 0000'];
$permiso = ['autorizado' => true, 'origen' => 'Autorización explícita en formulario', 'fecha' => '2026-11-19', 'telefono' => '+56900000000'];
function datos(array $intentos, array $x = []): array { return array_replace(['intentos' => $intentos, 'resena_recibida' => [], 'excluido' => false, 'permiso' => []], $x); }

foreach (['fallido', 'no_intentado', 'desconocido'] as $est) {
    $h = at_rg_panel_manual(datos([intento(['whatsapp' => ['estado' => $est]])], ['permiso' => $permiso]), $cli, []);
    ok(tiene($h, '📋 WhatsApp manual (el automático no llegó)') && tiene($h, '<textarea') && tiene($h, ' readonly'), "bloque con WhatsApp $est");
}
foreach (['entregado', 'leido', 'aceptado', 'en_curso'] as $est) {
    ok(at_rg_panel_manual(datos([intento(['whatsapp' => ['estado' => $est]])], ['permiso' => $permiso]), $cli, []) === '', "sin bloque con WhatsApp $est");
}
$d = datos([intento()], ['permiso' => $permiso]);
$h = at_rg_panel_manual($d, $cli, []);
ok(tiene($h, '📋 Copiar mensaje') && tiene($h, 'navigator.clipboard.writeText') && tiene($h, 'execCommand("copy")') && tiene($h, 'Copiado'), 'botón copiar, respaldo y aviso');
ok(tiene($h, 'Antes de enviarlo a mano, confirma que el cliente aceptó recibir WhatsApp.'), 'línea de confirmación');
ok(!tiene($h, 'no tiene permiso de WhatsApp'), 'con permiso vigente no hay advertencia de permiso');
ok(tiene($h, 'href="https://wa.me/56900000000?text=Hola%20Camila%2C%20gracias') && tiene($h, 'target="_blank"') && tiene($h, 'noopener'), 'wa.me con número sin + y texto codificado, otra pestaña');
ok(tiene($h, rawurlencode("\n\nSi no quieres recibir más estos mensajes, respóndenos BAJA.")), 'texto codificado completo en el enlace');
ok(tiene($h, '>Hola Camila, gracias por confiar') && tiene($h, 'Déjanos tu reseña aquí'), 'textarea lleva el mensaje');
ok(!tiene($h, '<form'), 'el bloque no es un formulario: no envía nada');
$h2 = at_rg_panel_manual(datos([intento(['whatsapp' => ['estado' => 'fallido']])], ['permiso' => $permiso]), array_merge($cli, ['telefono' => '']), []);
ok(tiene($h2, '<textarea') && !tiene($h2, 'wa.me') && tiene($h2, 'Sin teléfono válido'), 'sin teléfono: texto sí, enlace no');
$h3 = at_rg_panel_manual(datos([intento(['whatsapp' => ['estado' => 'no_intentado']])]), $cli, []);
ok(tiene($h3, 'no tiene permiso de WhatsApp registrado') && tiene($h3, '<textarea'), 'sin permiso: lo dice claro');
ok(at_rg_panel_manual(datos([intento()], ['permiso' => $permiso, 'resena_recibida' => ['fecha' => '2026-11-30']]), $cli, []) === '', 'no aparece con reseña recibida');
ok(at_rg_panel_manual($d, $cli, [['email' => 'camila@ejemplo.cl', 'telefono' => '', 'canal' => 'whatsapp', 'alcance' => 'resenas']]) === '', 'no aparece con baja de WhatsApp');
ok(at_rg_panel_manual($d, $cli, [['email' => '', 'telefono' => '+56900000000', 'canal' => 'todos', 'alcance' => 'todo']]) === '', 'no aparece con baja por teléfono');
ok(at_rg_panel_manual($d, $cli, [['email' => 'otra@ejemplo.cl', 'telefono' => '+56911111111', 'canal' => 'todos', 'alcance' => 'todo']]) !== '', 'baja de otra persona no bloquea');
ok(at_rg_panel_manual($d, $cli, null) === '', 'error al consultar bajas: no se ofrece');
ok(at_rg_panel_manual(datos([intento()], ['permiso' => $permiso, 'excluido' => true]), $cli, []) === '', 'no aparece si el proyecto está excluido');
ok(at_rg_panel_manual(datos([intento(['modo' => 'prueba'])], ['permiso' => $permiso]), $cli, []) === '', 'una prueba no cuenta');
ok(at_rg_panel_manual(datos([intento(['id' => 'aaaaaaaa-2222-3333-4444-555555555555']), intento(['modo' => 'prueba'])], ['permiso' => $permiso]), $cli, []) !== '', 'una prueba posterior no oculta el último intento real');
ok(at_rg_panel_manual(datos([intento(['whatsapp' => ['estado' => 'fallido']]), intento(['id' => 'bbbbbbbb-2222-3333-4444-555555555555', 'whatsapp' => ['estado' => 'entregado']])], ['permiso' => $permiso]), $cli, []) === '', 'solo mira el último intento real');
ok(at_rg_panel_manual(datos([]), $cli, []) === '', 'sin intentos no hay bloque');
$xss = at_rg_panel_manual(datos([intento(['nombre' => '<script>alert(1)</script>', 'proyecto' => '"><img src=x onerror=alert(1)>'])], ['permiso' => $permiso]), array_merge($cli, ['nombre' => '<script>alert(1)</script>']), []);
ok(!tiene($xss, '<script>alert') && !tiene($xss, '<img src=x') && !tiene($xss, 'onerror=alert(1)>'), '<script> y <img> del cliente quedan escapados o eliminados');
ok(substr_count($xss, '<script>') === 1, 'solo el script propio del botón');

// ---------- 3. Correo visto ----------
$v = at_rg_panel_correo_visto(intento(), 7);
ok(tiene($v, '<details') && tiene($v, '👁️ Ver el correo que recibió') && tiene($v, '<iframe sandbox srcdoc="') && tiene($v, 'height:420px') && tiene($v, 'width:100%'), 'iframe con correo aceptado');
ok(!tiene($v, 'allow-scripts') && !preg_match('/sandbox="[^"]*allow/', $v), 'sandbox sin permisos');
ok(tiene($v, '&lt;html') && !tiene($v, '<html') && tiene($v, '[enlace de baja del cliente]') && !tiene($v, 'resena/baja'), 'srcdoc escapado y sin enlace de baja real');
ok(tiene($v, 'ca***@ejemplo.cl') && !tiene($v, 'camila@ejemplo.cl'), 'correo del cliente enmascarado');
foreach (['fallido', 'no_intentado', 'desconocido', 'en_curso'] as $est) { ok(at_rg_panel_correo_visto(intento(['correo' => ['estado' => $est]]), 7) === '', "sin iframe con correo $est"); }
ok(at_rg_panel_correo_visto(intento(['modo' => 'prueba']), 7) === '', 'sin iframe en pruebas');
$i2 = intento(); unset($i2['destinos']);
ok(at_rg_panel_correo_visto($i2, 7) === '', 'intento anonimizado sin destinos: no rompe');
$vx = at_rg_panel_correo_visto(intento(['nombre' => '<script>alert(1)</script>Eva', 'proyecto' => '<img src=x onerror=alert(1)>Taller']), 7);
ok(!tiene($vx, '<script>') && !tiene($vx, '<img src=x') && substr_count($vx, '<iframe') === 1, 'nombre con <script> no sale sin escapar del atributo');

// ---------- 4. Checklist por intento ----------
$q = static fn(string $c, string $e, string $det = '', string $mot = '') => at_rg_canal_checklist($c, ['estado' => $e, 'detalle' => $det], $mot);
$casos = [
    ['correo', 'aceptado', '', '', '✅', 'Enviado (lo aceptó el servidor de correo)'],
    ['correo', 'fallido', 'Rechazado por SMTP', '', '❌', 'No salió: Rechazado por SMTP'],
    ['correo', 'fallido', '', '', '❌', 'No salió'],
    ['correo', 'en_curso', '', '', '⏳', 'Enviando / sin confirmar'],
    ['correo', 'desconocido', 'Sin confirmación durante 30 minutos', '', '⏳', 'Enviando / sin confirmar: Sin confirmación durante 30 minutos'],
    ['correo', 'no_intentado', '', 'sin correo', '➖', 'No se envió: sin correo'],
    ['correo', 'no_intentado', '', 'pidió la baja', '➖', 'No se envió: pidió la baja'],
    ['whatsapp', 'entregado', '', '', '✅', 'Entregado'],
    ['whatsapp', 'leido', '', '', '✅', 'Leído'],
    ['whatsapp', 'aceptado', '', '', '🟡', 'Enviado a Meta, sin confirmación de entrega'],
    ['whatsapp', 'fallido', 'Meta: código 131049', '', '❌', 'No llegó: Meta lo bloqueó por el límite de mensajes de marketing'],
    ['whatsapp', 'fallido', 'Meta: código 131026', '', '❌', 'No llegó: Meta: código 131026'],
    ['whatsapp', 'fallido', '', '', '❌', 'No llegó'],
    ['whatsapp', 'en_curso', '', '', '⏳', 'Enviando'],
    ['whatsapp', 'desconocido', '', '', '⏳', 'Enviando / sin confirmar'],
    ['whatsapp', 'no_intentado', '', 'sin permiso de WhatsApp', '➖', 'No se envió: sin permiso de WhatsApp'],
    ['whatsapp', 'no_intentado', '', 'sin teléfono', '➖', 'No se envió: sin teléfono'],
    ['whatsapp', 'no_intentado', '', 'pidió la baja', '➖', 'No se envió: pidió la baja'],
];
foreach ($casos as [$canal, $est, $det, $mot, $ico, $txt]) {
    $r = $q($canal, $est, $det, $mot);
    ok($r['icono'] === $ico && $r['texto'] === $txt, "checklist $canal/$est" . ($det !== '' ? "/$det" : '') . ($mot !== '' ? "/$mot" : '') . ' => ' . $r['icono'] . ' ' . $r['texto']);
}
ok(at_rg_intento_titulo(['tipo' => 'invitacion', 'modo' => 'real', 'creado_at' => '2026-11-24T13:00:00+00:00']) === 'Invitación del 24-nov-2026 10:00', 'título invitación en hora de Chile (verano UTC-3)');
ok(at_rg_intento_titulo(['tipo' => 'reenvio', 'modo' => 'real', 'creado_at' => '2026-07-03T13:00:00+00:00']) === 'Recordatorio del 3-jul-2026 09:00', 'título recordatorio en invierno (UTC-4)');
ok(str_starts_with(at_rg_intento_titulo(['tipo' => 'invitacion', 'modo' => 'prueba', 'creado_at' => '2026-11-24T13:00:00+00:00']), 'Prueba · Invitación del'), 'marca Prueba');
ok(at_rg_intento_titulo(['tipo' => 'invitacion', 'creado_at' => 'basura']) === 'Invitación', 'fecha ilegible no rompe');

echo "$n comprobaciones ($modo), $fallas fallas\n";
echo $fallas ? "FAIL fallas\n" : "TODO OK\n";
exit($fallas ? 1 : 0);
