<?php
/**
 * MAXTECH: lo común de los dos chats (llamada a la IA, consumo, límite de uso).
 * El mu-plugin crm-ai-completo.php los usa si existen; si no, conserva su camino anterior.
 */
if (!defined('ABSPATH')) {
	exit;
}

const AT_MX_MODELO = 'gpt-4o';
const AT_MX_MENSAJE_AMABLE = 'Ahora mismo no puedo responderte. Intenta de nuevo en unos minutos o escríbele directamente a Luis, del equipo de AutomatizaTech.';

function at_mx_ia_clave(): string {
	return (defined('OPENAI_API_KEY') && is_string(OPENAI_API_KEY)) ? trim(OPENAI_API_KEY) : '';
}

/**
 * Llama a chat/completions. ['texto', 'modelo', 'tokens_in', 'tokens_out'] o WP_Error (sin_clave, ia_fallo) con mensaje fijo:
 * nunca la clave, la petición ni la respuesta cruda. El filtro `pre_at_mx_ia` permite simular la respuesta (pruebas).
 */
function at_mx_ia_llamar(array $messages, string $modelo = AT_MX_MODELO, int $max_tokens = 800) {
	$simulada = apply_filters('pre_at_mx_ia', null, $messages, $modelo, $max_tokens);
	if ($simulada !== null) {
		return $simulada;
	}
	$clave = at_mx_ia_clave();
	if ($clave === '') {
		return new WP_Error('sin_clave', 'La IA no está configurada.');
	}
	$fallo = new WP_Error('ia_fallo', 'No se pudo obtener la respuesta de la IA.');
	$r = wp_remote_post('https://api.openai.com/v1/chat/completions', [
		'timeout'   => 45,
		'sslverify' => true,
		'headers'   => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $clave],
		'body'      => wp_json_encode(['model' => $modelo, 'messages' => $messages, 'max_tokens' => $max_tokens]),
	]);
	if (is_wp_error($r)) {
		error_log('at_mx_ia: la llamada a OpenAI falló (' . $r->get_error_code() . ')');
		return $fallo;
	}
	$codigo = (int) wp_remote_retrieve_response_code($r);
	$j = json_decode((string) wp_remote_retrieve_body($r), true);
	$texto = is_array($j) ? trim((string) ($j['choices'][0]['message']['content'] ?? '')) : '';
	if ($codigo !== 200 || $texto === '') {
		error_log('at_mx_ia: OpenAI respondió HTTP ' . $codigo . ($texto === '' ? ' sin texto' : ''));
		return $fallo;
	}
	return ['texto' => $texto, 'modelo' => $modelo, 'tokens_in' => (int) ($j['usage']['prompt_tokens'] ?? 0), 'tokens_out' => (int) ($j['usage']['completion_tokens'] ?? 0)];
}

function at_mx_ia_costo(string $modelo, int $in, int $out): float {
	if (function_exists('at_en_ia_costo')) {
		return at_en_ia_costo($modelo, $in, $out);
	}
	$p = ['gpt-4o-mini' => [0.15, 0.60], 'gpt-4o' => [2.50, 10.00]][$modelo] ?? [0.15, 0.60];
	return round(($in * $p[0] + $out * $p[1]) / 1000000, 6);
}

/** Anota el consumo en ai_usage_log (su esquema cambia según el script que la creó: solo se llenan las columnas que existen). */
function at_mx_ia_registrar_consumo(array $r, string $tipo, string $sesion = '', int $user_id = 0): void {
	global $wpdb;
	$tabla = $wpdb->prefix . 'ai_usage_log';
	if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($tabla))) !== $tabla) {
		return;
	}
	$columnas = array_flip((array) $wpdb->get_col("SHOW COLUMNS FROM {$tabla}", 0));
	$in = (int) ($r['tokens_in'] ?? 0);
	$out = (int) ($r['tokens_out'] ?? 0);
	$modelo = (string) ($r['modelo'] ?? '');
	$costo = at_mx_ia_costo($modelo, $in, $out);
	$fila = [
		'user_id' => $user_id, 'session_id' => $sesion, 'client_identifier' => 'maxtech', 'model_used' => $modelo, 'model' => $modelo,
		'prompt_tokens' => $in, 'completion_tokens' => $out, 'total_tokens' => $in + $out, 'tokens_prompt' => $in, 'tokens_completion' => $out, 'tokens_used' => $in + $out,
		'cost_estimated' => $costo, 'costo_usd' => $costo, 'cost_usd' => $costo,
		'tokens_total' => $in + $out, 'tokens_input' => $in, 'tokens_output' => $out, 'request_endpoint' => 'chat/completions', 'endpoint' => 'chat/completions',
		'request_type' => $tipo, 'tipo_operacion' => $tipo, 'created_at' => current_time('mysql'), 'fecha' => current_time('mysql'),
	];
	$wpdb->insert($tabla, array_intersect_key($fila, $columnas));
}

/** Límite de uso por ficha: true si todavía puede escribir (máximo $max mensajes por ventana). El enlace del cliente no vence, así que esto frena el abuso. */
function at_mx_chat_limite(int $crm_id, int $max = 30, int $ventana = 3600): bool {
	if ($crm_id <= 0) {
		return false;
	}
	$clave = 'at_mx_rl_' . $crm_id;
	$n = (int) get_transient($clave);
	if ($n >= $max) {
		return false;
	}
	set_transient($clave, $n + 1, $ventana);
	return true;
}

/** Quita el cupo de una ficha (pruebas y soporte). */
function at_mx_chat_limite_reiniciar(int $crm_id): void {
	delete_transient('at_mx_rl_' . $crm_id);
}

/** La carpeta de Drive solo se lee si pertenece a UN cliente: con la misma carpeta en dos fichas, entregaría documentos de otro. */
function at_mx_drive_carpeta_exclusiva(int $crm_id, string $carpeta): bool {
	$carpeta = trim($carpeta);
	if ($carpeta === '') {
		return false;
	}
	global $wpdb;
	return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}crm_clientes WHERE drive_folder_id = %s AND id <> %d", $carpeta, $crm_id)) === 0;
}

/**
 * Respuesta del asistente del cliente $crm_id para los mensajes ya armados (sistema + memoria del chat).
 * ['ok' => bool, 'texto' => string]: si la IA falla o no hay clave, un mensaje amable y sin detalles técnicos.
 */
function at_mx_chat_cliente_llamar(array $messages, int $crm_id): array {
	$r = at_mx_ia_llamar($messages, AT_MX_MODELO, 800);
	if (is_wp_error($r)) {
		return ['ok' => false, 'texto' => AT_MX_MENSAJE_AMABLE];
	}
	at_mx_ia_registrar_consumo($r, 'maxtech_cliente', 'client_' . $crm_id . '_chat');
	return ['ok' => true, 'texto' => $r['texto']];
}
