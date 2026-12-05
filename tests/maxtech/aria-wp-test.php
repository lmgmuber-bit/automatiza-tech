<?php
// ARIA (el chat de MAXTECH admin): solo administradores en todos sus endpoints, sesiones propias y widget solo para admin.
require __DIR__ . '/wp-bootstrap.php';
global $wpdb, $wp_filter;
add_filter('wp_doing_ajax', '__return_true');
class MxFin extends Exception {}
add_filter('wp_die_ajax_handler', static fn() => static function () { throw new MxFin(); });

// La instancia de ARIA, tomada de sus propios ganchos; sin clave de OpenAI para que ninguna llamada salga.
$aria = null;
foreach ($wp_filter['wp_ajax_aria_historial']->callbacks as $cbs) { foreach ($cbs as $cb) { if (is_array($cb['function']) && $cb['function'][1] === 'obtener_historial') { $aria = $cb['function'][0]; } } }
if (!$aria) { echo "FALLA no se encontró ARIA_Agente\n\n1 FALLAS\n"; exit(1); }
$rp = new ReflectionProperty($aria, 'api_key');
$rp->setValue($aria, '');

require_once ABSPATH . 'wp-admin/includes/user.php';
if (!get_role('at_colaborador')) { add_role('at_colaborador', 'Colaborador AT (prueba)', ['read' => true]); $rol_creado = true; }
$M = 'mxr' . strtolower(wp_generate_password(6, false, false));
$mk = fn(string $rol, string $n) => wp_insert_user(['user_login' => "{$n}{$M}", 'user_pass' => wp_generate_password(20), 'user_email' => "{$n}{$M}@example.test", 'role' => $rol]);
$admin1 = $mk('administrator', 'adma'); $admin2 = $mk('administrator', 'admb'); $colab = $mk('at_colaborador', 'col');
register_shutdown_function(static function () use ($admin1, $admin2, $colab, $wpdb) {
	foreach ([$admin1, $admin2, $colab] as $u) { if (is_int($u)) { $wpdb->delete($wpdb->prefix . 'crm_chat_historial', ['user_id' => $u]); wp_delete_user($u); } }
	if (!empty($GLOBALS['rol_creado'])) { remove_role('at_colaborador'); }
});
ok(is_int($admin1) && is_int($admin2) && is_int($colab), 'usuarios de prueba (2 administradores y 1 colaborador)');
ok(user_can($colab, 'read') && !user_can($colab, 'manage_options'), 'el colaborador entra a wp-admin pero no es administrador');

function llamar($obj, string $metodo, int $uid, array $post = []): array {
	wp_set_current_user($uid);
	$_POST = $post + ['nonce' => wp_create_nonce('aria_nonce')];
	$_REQUEST = $_POST;
	ob_start();
	try { $obj->$metodo(); } catch (MxFin $e) {}
	$out = ob_get_clean();
	return json_decode($out, true) ?: ['_crudo' => substr($out, 0, 200)];
}

echo "-- el colaborador es rechazado en los 9 endpoints\n";
$post = ['mensaje' => 'Dame los clientes', 'session_id' => "aria_{$colab}_1", 'busqueda' => 'a', 'fecha' => '2027-01-05', 'texto' => 'hola'];
foreach (['procesar_chat', 'procesar_upload', 'generar_audio', 'obtener_historial', 'cargar_sesion', 'nueva_sesion', 'buscar_cliente', 'obtener_disponibilidad', 'agendar_seguimiento'] as $m) {
	$r = llamar($aria, $m, $colab, $post);
	ok(($r['success'] ?? null) === false && stripos((string) ($r['data'] ?? ''), 'permisos') !== false, "{$m}: 403 «No tienes permisos» para el colaborador");
}
$n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}crm_chat_historial WHERE user_id = %d", $colab));
ok($n === 0, 'el rechazo ocurre antes de guardar nada en el historial');

echo "-- el administrador sigue pudiendo\n";
$r = llamar($aria, 'nueva_sesion', $admin1);
ok(($r['success'] ?? null) === true && strpos($r['data']['session_id'], "aria_{$admin1}_") === 0, 'nueva_sesion del administrador funciona');
$r = llamar($aria, 'obtener_historial', $admin1);
ok(($r['success'] ?? null) === true && is_array($r['data']), 'obtener_historial del administrador funciona');

echo "-- sesiones propias\n";
$sid = "aria_{$admin1}_" . time();
$wpdb->insert($wpdb->prefix . 'crm_chat_historial', ['session_id' => $sid, 'user_id' => $admin1, 'role' => 'user', 'content' => 'consulta privada del admin 1']);
$wpdb->insert($wpdb->prefix . 'crm_chat_historial', ['session_id' => $sid, 'user_id' => $admin1, 'role' => 'assistant', 'content' => 'respuesta con cifras del panorama']);
$leer = new ReflectionMethod($aria, 'obtener_historial_sesion');
wp_set_current_user($admin1);
ok(count($leer->invoke($aria, $sid)) === 2, 'el dueño de la sesión recupera sus mensajes');
wp_set_current_user($admin2);
ok($leer->invoke($aria, $sid) === [], 'otro usuario con el mismo session_id no recupera nada');
wp_set_current_user($colab);
ok($leer->invoke($aria, $sid) === [], 'tampoco el colaborador');

echo "-- widget\n";
$w = null;
foreach ($wp_filter['admin_footer']->callbacks as $cbs) { foreach ($cbs as $cb) { if (is_array($cb['function']) && $cb['function'][1] === 'render_widget') { $w = $cb['function'][0]; } } }
ok($w !== null, 'se encontró el widget flotante');
wp_set_current_user($colab);
ob_start(); $w->render_widget(); $html = ob_get_clean();
ok($html === '', 'el colaborador no recibe widget ni nonce (' . strlen($html) . ' bytes)');
wp_set_current_user($admin1);
ob_start(); $w->render_widget(); $html = ob_get_clean();
ok(strpos($html, 'ariaNonce') !== false, 'el administrador sí recibe el widget con su nonce');
fin();
