<?php
// MAXTECH admin: solo administradores, IA con la instantánea (simulada), respaldo si la IA cae y botón de actualizar contexto.
require __DIR__ . '/wp-bootstrap.php';
exigir('at_mx_admin_responder', 'at_mx_snapshot_regenerar', 'at_mx_snapshot_estado', 'at_mx_barra_contexto_html');
global $wpdb;
if (!isset($GLOBALS['at_crm_ai']) || !is_object($GLOBALS['at_crm_ai'])) { echo "FALLA no está cargado el mu-plugin crm-ai-completo\n\n1 FALLAS\n"; exit(1); }
add_filter('wp_doing_ajax', '__return_true');
class MxFin extends Exception {}
add_filter('wp_die_ajax_handler', static fn() => static function () { throw new MxFin(); });
$opcion_original = get_option('at_mx_snapshot', null);
register_shutdown_function(static function () use ($opcion_original) {
	if ($opcion_original === null) { delete_option('at_mx_snapshot'); } else { update_option('at_mx_snapshot', $opcion_original, false); }
});

// Usuarios de prueba: un administrador y un suscriptor.
require_once ABSPATH . 'wp-admin/includes/user.php';
$M = 'mxd' . strtolower(wp_generate_password(6, false, false));
$admin_id = wp_insert_user(['user_login' => "adm{$M}", 'user_pass' => wp_generate_password(20), 'user_email' => "adm{$M}@example.test", 'role' => 'administrator']);
$sub_id = wp_insert_user(['user_login' => "sub{$M}", 'user_pass' => wp_generate_password(20), 'user_email' => "sub{$M}@example.test", 'role' => 'subscriber']);
register_shutdown_function(static function () use ($admin_id, $sub_id) { foreach ([$admin_id, $sub_id] as $u) { if (is_int($u)) { wp_delete_user($u); } } });
ok(is_int($admin_id) && is_int($sub_id), 'usuarios de prueba creados');
register_shutdown_function(static function () use ($wpdb, $admin_id) { $wpdb->delete($wpdb->prefix . 'ai_usage_log', ['session_id' => "admin_{$admin_id}"]); delete_transient("at_mx_admin_turnos_{$admin_id}"); });

// Datos mínimos para que la instantánea tenga una marca propia.
mx_ins('crm_clientes', ['tipo' => 'cliente', 'estado' => 'activo', 'nombre' => "Cliente Panorama {$M}", 'email' => "pan{$M}@example.test", 'created_at' => current_time('mysql')]);
at_mx_snapshot_regenerar();

$GLOBALS['mx_prompts'] = [];
$GLOBALS['mx_modo_ia'] = 'ok';
add_filter('pre_at_mx_ia', static function ($pre, $messages) {
	$GLOBALS['mx_prompts'][] = $messages;
	if ($GLOBALS['mx_modo_ia'] === 'error') { return new WP_Error('ia_fallo', 'caída simulada'); }
	return ['texto' => 'Respuesta <b>simulada</b> del panorama', 'modelo' => 'gpt-4o', 'tokens_in' => 5000, 'tokens_out' => 300];
}, 10, 2);

/** Llama al endpoint viejo/nuevo de MAXTECH admin como lo haría el navegador. Devuelve el JSON decodificado. */
function consulta(int $user_id, string $texto, ?string $nonce = null): array {
	wp_set_current_user($user_id);
	$_POST = ['consulta' => $texto, 'nonce' => $nonce ?? wp_create_nonce('crm_nonce')];
	$_REQUEST = $_POST;
	ob_start();
	try { $GLOBALS['at_crm_ai']->ajax_agente_consulta(); } catch (MxFin $e) {}
	$out = ob_get_clean();
	return json_decode($out, true) ?: ['_crudo' => $out];
}

echo "-- permisos\n";
$r = consulta($sub_id, 'Dame el resumen');
ok(($r['success'] ?? null) === false && count($GLOBALS['mx_prompts']) === 0, 'un suscriptor no consulta y la IA no se llama');
$r = consulta(0, 'Dame el resumen');
ok(($r['success'] ?? null) === false && count($GLOBALS['mx_prompts']) === 0, 'sin sesión tampoco');
$r = consulta($admin_id, 'Dame el resumen', 'nonce-falso');
ok(($r['success'] ?? null) !== true && count($GLOBALS['mx_prompts']) === 0, 'un administrador con nonce falso no pasa');

echo "-- con IA\n";
$r = consulta($admin_id, '¿Qué clientes tengo?');
ok(($r['success'] ?? null) === true && strpos((string) $r['data'], 'Respuesta &lt;b&gt;simulada&lt;/b&gt; del panorama') !== false, 'el administrador recibe la respuesta de la IA, con el HTML escapado');
$estado = at_mx_snapshot_estado();
ok(strpos((string) $r['data'], 'Contexto del sistema al ' . $estado['fecha']) !== false && $estado['fecha'] !== '', 'la respuesta muestra la fecha de la instantánea');
$sis = (string) ($GLOBALS['mx_prompts'][0][0]['content'] ?? '');
ok(strpos($sis, "Cliente Panorama {$M}") !== false && strpos($sis, 'PANORAMA DE TODO EL SISTEMA') !== false, 'el prompt lleva la instantánea');
ok(($GLOBALS['mx_prompts'][0][array_key_last($GLOBALS['mx_prompts'][0])]['content'] ?? '') === '¿Qué clientes tengo?', 'y la consulta al final');
for ($i = 2; $i <= 5; $i++) { consulta($admin_id, "Pregunta {$i}"); }
$ult = end($GLOBALS['mx_prompts']);
$roles = array_column($ult, 'role');
ok(count($ult) === 1 + 6 + 1 && $roles[0] === 'system', 'del sistema, los últimos 6 mensajes de la conversación y la consulta (' . count($ult) . ' mensajes)');
ok(strpos(wp_json_encode($ult), 'Pregunta 4') !== false && strpos(wp_json_encode($ult), '¿Qué clientes tengo?') === false, 'los turnos viejos salen de la ventana');
ok(strpos($sis, 'No puedes enviar mensajes') !== false, 'las reglas dicen que es solo lectura');
$fila = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}ai_usage_log WHERE request_type = 'maxtech_admin' ORDER BY id DESC LIMIT 1", ARRAY_A);
ok($fila && (int) $fila['total_tokens'] === 5300, 'se registra el consumo de cada consulta');
$wpdb->query("DELETE FROM {$wpdb->prefix}ai_usage_log WHERE request_type = 'maxtech_admin'");
delete_transient("at_mx_admin_turnos_{$admin_id}");

echo "-- instantánea vieja\n";
$op = get_option('at_mx_snapshot'); $op['ts'] = time() - 30 * 3600; $op['fecha'] = '2020-01-01 00:00'; update_option('at_mx_snapshot', $op, false);
ok(at_mx_snapshot_estado()['vencida'] === true, 'el estado la marca vencida sin regenerarla');
$GLOBALS['mx_prompts'] = [];
consulta($admin_id, 'Hola');
ok(strpos((string) $GLOBALS['mx_prompts'][0][0]['content'], 'se actualizó ahora mismo') !== false, 'se regenera en la consulta y la IA recibe la orden de decirlo');
ok(at_mx_snapshot_estado()['vencida'] === false && at_mx_snapshot_estado()['fecha'] !== '2020-01-01 00:00', 'queda una instantánea nueva');
delete_transient("at_mx_admin_turnos_{$admin_id}");

echo "-- IA caída: respuestas fijas de siempre\n";
$GLOBALS['mx_modo_ia'] = 'error';
$r = consulta($admin_id, '¿Cuánto debo facturar este mes?');
ok(($r['success'] ?? null) === true && strpos((string) $r['data'], 'Facturación del mes actual') !== false, 'con la IA caída responde la respuesta fija de facturación');
$r = consulta($admin_id, 'Una pregunta cualquiera sin palabras clave');
ok(($r['success'] ?? null) === true && strpos((string) $r['data'], 'No entendí completamente') !== false, 'y lo desconocido cae al menú de ayuda');
remove_all_filters('pre_at_mx_ia');
$r = consulta($admin_id, '¿Cuánto debo facturar este mes?');
ok(($r['success'] ?? null) === true && strpos((string) $r['data'], 'Facturación del mes actual') !== false, 'sin clave de IA también cae a la respuesta fija');

echo "-- comparar meses en enero\n";
exigir('at_mx_snapshot');
ok(AutomatizaTech_CRM_AI::rango_mes_anterior('2027-01-15') === ['2026-12-01', '2027-01-01'], 'en enero el mes anterior es diciembre del año pasado');
ok(AutomatizaTech_CRM_AI::rango_mes_anterior('2026-03-31') === ['2026-02-01', '2026-03-01'], 'el 31 de marzo el mes anterior es febrero');
ok(AutomatizaTech_CRM_AI::rango_mes_anterior('2026-12-05') === ['2026-11-01', '2026-12-01'], 'diciembre mira noviembre');
$r = consulta($admin_id, 'Comparar este mes con el anterior');
ok(($r['success'] ?? null) === true && strpos((string) $r['data'], 'Comparación mensual') !== false, 'la comparación fija sigue funcionando');

echo "-- botón Actualizar contexto\n";
function boton(int $user_id, ?string $nonce = null): array {
	wp_set_current_user($user_id);
	$_POST = ['action' => 'at_mx_actualizar_contexto', 'nonce' => $nonce ?? wp_create_nonce('at_mx_nonce')];
	$_REQUEST = $_POST;
	ob_start();
	try { at_mx_ajax_actualizar_contexto(); } catch (MxFin $e) {}
	return json_decode(ob_get_clean(), true) ?: [];
}
$op = get_option('at_mx_snapshot'); $op['fecha'] = '2020-01-01 00:00'; update_option('at_mx_snapshot', $op, false);
$r = boton($sub_id);
ok(($r['success'] ?? null) === false && get_option('at_mx_snapshot')['fecha'] === '2020-01-01 00:00', 'un suscriptor no puede regenerar');
$r = boton($admin_id, 'nonce-falso');
ok(($r['success'] ?? null) !== true && get_option('at_mx_snapshot')['fecha'] === '2020-01-01 00:00', 'con nonce falso no regenera');
$r = boton($admin_id);
ok(($r['success'] ?? null) === true && get_option('at_mx_snapshot')['fecha'] !== '2020-01-01 00:00' && ($r['data']['caracteres'] ?? 0) > 0, 'el administrador regenera y recibe fecha y tamaño');
wp_set_current_user($admin_id);
$barra = at_mx_barra_contexto_html();
ok(strpos($barra, 'Actualizar contexto') !== false && strpos($barra, 'Contexto del sistema al') !== false, 'la barra de la página muestra la fecha y el botón');
wp_set_current_user($sub_id);
ok(at_mx_barra_contexto_html() === '', 'un suscriptor no ve la barra');
fin();
