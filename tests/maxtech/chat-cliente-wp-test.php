<?php
// MAXTECH cliente: el chat arma su contexto con el módulo, limita el uso, registra consumo y no filtra datos de otros (IA simulada).
require __DIR__ . '/wp-bootstrap.php';
exigir('at_mx_texto_cliente', 'at_mx_chat_limite', 'at_mx_ia_llamar', 'at_mx_drive_carpeta_exclusiva');
global $wpdb;
if (!isset($GLOBALS['at_crm_ai']) || !is_object($GLOBALS['at_crm_ai'])) { echo "FALLA no está cargado el mu-plugin crm-ai-completo\n\n1 FALLAS\n"; exit(1); }
if (!defined('AT_CRM_FICHA_SECRET')) { define('AT_CRM_FICHA_SECRET', 'secreto-de-prueba-' . bin2hex(random_bytes(16))); }
add_filter('wp_doing_ajax', '__return_true');
class MxFin extends Exception {}
add_filter('wp_die_ajax_handler', static fn() => static function () { throw new MxFin(); });

$M = 'mxc' . strtolower(wp_generate_password(6, false, false));
$ahora = current_time('mysql');
$a = mx_ins('crm_clientes', ['tipo' => 'cliente', 'estado' => 'activo', 'nombre' => "Alfa {$M}", 'email' => "alfa-{$M}@example.test", 'empresa' => "Empresa Alfa {$M}", 'rubro' => 'Panadería', 'notas' => 'CANARIO-NOTAS-CRM', 'drive_folder_id' => "carpeta-{$M}", 'created_at' => $ahora]);
$b = mx_ins('crm_clientes', ['tipo' => 'cliente', 'estado' => 'activo', 'nombre' => "Beta {$M}", 'email' => "beta-{$M}@example.test", 'empresa' => "Empresa Beta {$M}", 'rubro' => 'Ferretería', 'drive_folder_id' => "carpeta-{$M}", 'created_at' => $ahora]);
mx_ins('crm_proyectos', ['cliente_id' => $a, 'nombre' => "Sitio de pedidos {$M}", 'descripcion' => 'Pedidos en línea', 'estado' => 'en_progreso', 'credenciales' => 'CANARIO-CRED', 'precio_acordado' => 777777, 'notas' => 'CANARIO-NOTA-PROY', 'created_at' => $ahora]);
mx_ins('crm_proyectos', ['cliente_id' => $b, 'nombre' => "Proyecto SOLO-BETA {$M}", 'estado' => 'activo', 'created_at' => $ahora]);
mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => 'reunion', 'titulo' => "Reunión de avance {$M}", 'created_at' => $ahora]);
mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => 'nota', 'titulo' => 'Nota agregada', 'descripcion' => 'CANARIO-NOTA-PRIVADA de Luis: este cliente se atrasa en los pagos', 'created_at' => $ahora]);
mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => 'aviso_operativo', 'titulo' => 'CANARIO-AVISO-INTERNO', 'created_at' => $ahora]);
mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => 'retomar_baja', 'titulo' => 'CANARIO-RETOMAR-BAJA', 'created_at' => $ahora]);
mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => 'tipo_desconocido', 'titulo' => 'CANARIO-DESCONOCIDO', 'created_at' => $ahora]);
mx_ins('crm_historial', ['cliente_id' => $b, 'tipo_evento' => 'reunion', 'titulo' => "Evento SOLO-BETA {$M}", 'created_at' => $ahora]);

$ref = new ReflectionMethod($GLOBALS['at_crm_ai'], '_ajax_chat_cliente_inner');
$tok = new ReflectionMethod($GLOBALS['at_crm_ai'], '_token_ficha');
/** Un mensaje al chat del cliente como lo manda el navegador; devuelve la respuesta JSON decodificada. */
function chat(ReflectionMethod $m, int $cid, string $token, string $texto): array {
	$_POST = ['cid' => $cid, 'token' => $token, 'mensaje' => $texto];
	$_FILES = [];
	ob_start();
	try { $m->invoke($GLOBALS['at_crm_ai']); } catch (MxFin $e) {}
	$out = ob_get_clean();
	return json_decode($out, true) ?: ['_crudo' => $out];
}
$GLOBALS['mx_prompts'] = [];
$GLOBALS['mx_modo_ia'] = 'ok';
add_filter('pre_at_mx_ia', static function ($pre, $messages) {
	$GLOBALS['mx_prompts'][] = $messages;
	if ($GLOBALS['mx_modo_ia'] === 'error') { return new WP_Error('ia_fallo', 'No se pudo obtener la respuesta de la IA. detalle-tecnico-sk-123'); }
	return ['texto' => 'Respuesta simulada de MAXTECH', 'modelo' => 'gpt-4o', 'tokens_in' => 1000, 'tokens_out' => 200];
}, 10, 2);
$tA = $tok->invoke(null, 'cliente', $a, "alfa-{$M}@example.test");
$tB = $tok->invoke(null, 'cliente', $b, "beta-{$M}@example.test");
ok(preg_match('/^[0-9a-f]{64}$/', $tA) === 1, 'hay token de ficha para probar');
at_mx_chat_limite_reiniciar($a); at_mx_chat_limite_reiniciar($b);

echo "-- acceso\n";
$r = chat($ref, $a, str_repeat('0', 64), 'Hola');
ok(($r['success'] ?? null) === false && count($GLOBALS['mx_prompts']) === 0, 'token inválido: denegado y la IA no se llama');
$r = chat($ref, $a, $tB, 'Hola');
ok(($r['success'] ?? null) === false && count($GLOBALS['mx_prompts']) === 0, 'el token de B no abre la ficha de A');

echo "-- contexto enviado a la IA\n";
$antes = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ai_usage_log WHERE request_type = 'maxtech_cliente'");
$r = chat($ref, $a, $tA, '¿Cómo va mi proyecto?');
ok(($r['success'] ?? null) === true && ($r['data']['respuesta'] ?? '') === 'Respuesta simulada de MAXTECH', 'con token válido responde (' . json_encode($r['data'] ?? $r, JSON_UNESCAPED_UNICODE) . ')');
$prompt = wp_json_encode($GLOBALS['mx_prompts'][0] ?? [], JSON_UNESCAPED_UNICODE);
$sistema = (string) ($GLOBALS['mx_prompts'][0][0]['content'] ?? '');
ok(strpos($sistema, "Sitio de pedidos {$M}") !== false && strpos($sistema, "Reunión de avance {$M}") !== false, 'el prompt trae los datos de A (proyecto e historial público)');
ok(strpos($prompt, 'SOLO-BETA') === false && strpos($prompt, "Beta {$M}") === false, 'el prompt no trae nada de B');
ok(strpos($prompt, 'CANARIO') === false, 'el prompt no trae notas internas, credenciales ni eventos internos (canarios: ' . (preg_match_all('/CANARIO-[A-Z-]+/', $prompt, $mm) ? implode(',', array_unique($mm[0])) : 'ninguno') . ')');
ok(strpos($sistema, 'No reveles') !== false || stripos($sistema, 'no reveles') !== false, 'trae la regla de no revelar instrucciones');
ok(stripos($sistema, 'derivar') !== false || stripos($sistema, 'derivarlo a Luis') !== false, 'trae la regla de derivar a Luis lo que no sabe');
ok(stripos($sistema, 'SOLO sobre la cuenta') !== false, 'trae la regla de responder solo sobre su cuenta');
ok(strpos($sistema, 'AutomatizaTech') !== false && mb_strlen($sistema) > 3000, 'trae también el Cerebro AT (' . mb_strlen($sistema) . ' caracteres)');
$ultimo = end($GLOBALS['mx_prompts'][0]);
ok(($ultimo['role'] ?? '') === 'user' && strpos((string) $ultimo['content'], 'Cómo va mi proyecto') !== false, 'el mensaje del cliente va al final');

echo "-- consumo registrado\n";
$despues = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ai_usage_log WHERE request_type = 'maxtech_cliente'");
ok($despues === $antes + 1, 'una llamada, una fila de consumo');
$fila = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}ai_usage_log WHERE request_type = 'maxtech_cliente' ORDER BY id DESC LIMIT 1", ARRAY_A);
ok((int) ($fila['total_tokens'] ?? 0) === 1200 && $fila['session_id'] === "client_{$a}_chat" && (float) $fila['cost_estimated'] > 0, 'con tokens, ficha y costo estimado');
$wpdb->delete($wpdb->prefix . 'ai_usage_log', ['id' => $fila['id']]);
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}crm_chat_historial WHERE session_id IN (%s, %s)", "client_{$a}_chat", "client_{$b}_chat"));

echo "-- límite de uso\n";
at_mx_chat_limite_reiniciar($a);
$GLOBALS['mx_prompts'] = [];
for ($i = 0; $i < 30; $i++) { $r = chat($ref, $a, $tA, "Mensaje {$i}"); }
ok(count($GLOBALS['mx_prompts']) === 30, 'los primeros 30 mensajes pasan');
$r = chat($ref, $a, $tA, 'Mensaje 31');
ok(count($GLOBALS['mx_prompts']) === 30 && ($r['success'] ?? null) === true && stripos((string) $r['data']['respuesta'], 'muchos mensajes') !== false, 'el 31 recibe un aviso amable y la IA no se llama');
$r = chat($ref, $b, $tB, 'Hola desde B');
ok(count($GLOBALS['mx_prompts']) === 31, 'el límite es por ficha: B no se ve afectada');
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}ai_usage_log WHERE request_type = 'maxtech_cliente' AND session_id IN (%s, %s)", "client_{$a}_chat", "client_{$b}_chat"));
at_mx_chat_limite_reiniciar($a); at_mx_chat_limite_reiniciar($b);

echo "-- IA caída o sin clave\n";
$GLOBALS['mx_modo_ia'] = 'error';
$consumo_antes = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ai_usage_log WHERE request_type = 'maxtech_cliente'");
$r = chat($ref, $a, $tA, 'Hola');
$txt = (string) ($r['data']['respuesta'] ?? '');
ok(($r['success'] ?? null) === true && $txt === AT_MX_MENSAJE_AMABLE, 'si la IA falla, mensaje amable');
ok(stripos($txt, 'error') === false && stripos($txt, 'openai') === false && strpos($txt, 'sk-') === false && strpos($txt, 'detalle-tecnico') === false, 'sin detalles técnicos');
$consumo_despues = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}ai_usage_log WHERE request_type = 'maxtech_cliente'");
ok($consumo_despues === $consumo_antes, 'una llamada fallida no registra consumo');
remove_all_filters('pre_at_mx_ia');
$n_http = count($GLOBALS['mx_http']);
$sin_clave = at_mx_ia_llamar([['role' => 'user', 'content' => 'x']]);
ok(is_wp_error($sin_clave) && in_array($sin_clave->get_error_code(), ['sin_clave', 'ia_fallo'], true), 'sin clave (o con HTTP bloqueado) devuelve un error controlado, no una excepción');
$r = chat($ref, $a, $tA, 'Hola sin IA');
ok(($r['data']['respuesta'] ?? '') === AT_MX_MENSAJE_AMABLE, 'sin IA disponible el cliente recibe el mensaje amable');
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}crm_chat_historial WHERE session_id IN (%s, %s)", "client_{$a}_chat", "client_{$b}_chat"));
at_mx_chat_limite_reiniciar($a);

echo "-- historial_visible_cliente() (correos y camino de respaldo)\n";
$hv = new ReflectionMethod($GLOBALS['at_crm_ai'], 'historial_visible_cliente');
$filas = $hv->invoke($GLOBALS['at_crm_ai'], $a, 20);
$titulos = array_map(fn($f) => $f->titulo, $filas);
ok(in_array("Reunión de avance {$M}", $titulos, true), 'trae los eventos públicos');
ok(strpos(implode('|', $titulos), 'CANARIO') === false && !in_array('Nota agregada', $titulos, true), 'sin notas, tipos internos, retomar_* ni tipos desconocidos');

echo "-- historial del chat recuperado: sin HTML activo\n";
$wpdb->insert($wpdb->prefix . 'crm_chat_historial', ['session_id' => "client_{$a}_chat", 'user_id' => $a, 'role' => 'assistant', 'content' => 'Hola <img src=x onerror=alert(1)> <script>alert(2)</script> **negrita** [enlace](https://example.test/x)', 'created_at' => $ahora]);
$rh = new ReflectionMethod($GLOBALS['at_crm_ai'], '_ajax_chat_history_inner');
$_POST = ['cid' => $a, 'token' => $tA, 'order' => 'ASC'];
ob_start();
try { $rh->invoke($GLOBALS['at_crm_ai']); } catch (MxFin $e) {}
$hist = json_decode(ob_get_clean(), true);
$cont = (string) ($hist['data'][0]['content'] ?? '');
ok(($hist['success'] ?? null) === true && strpos($cont, 'Hola') === 0, 'el historial se recupera');
ok(stripos($cont, 'onerror') === false && stripos($cont, '<script') === false, 'sin onerror ni script en lo que se devuelve (' . substr($cont, 0, 60) . ')');
ok(strpos($cont, '**negrita**') !== false && strpos($cont, '[enlace](https://example.test/x)') !== false, 'el texto y el markdown legítimos se conservan');
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}crm_chat_historial WHERE session_id = %s", "client_{$a}_chat"));

echo "-- carpeta de Drive compartida\n";
ok(at_mx_drive_carpeta_exclusiva($a, "carpeta-{$M}") === false && at_mx_drive_carpeta_exclusiva($b, "carpeta-{$M}") === false, 'la misma carpeta en dos clientes no se lee para ninguno');
ok(at_mx_drive_carpeta_exclusiva($a, "carpeta-unica-{$M}") === true && at_mx_drive_carpeta_exclusiva($a, '') === false, 'carpeta única sí; vacía no');
ok(at_mx_drive_id("https://drive.google.com/drive/folders/1AbC_dEf-GhI?usp=sharing") === '1AbC_dEf-GhI' && at_mx_drive_id('https://drive.google.com/open?id=1AbC_dEf-GhI') === '1AbC_dEf-GhI' && at_mx_drive_id(' 1AbC_dEf-GhI ') === '1AbC_dEf-GhI', 'el id de Drive se saca de una URL o de un id suelto');
$wpdb->update($wpdb->prefix . 'crm_clientes', ['drive_folder_id' => "https://drive.google.com/drive/folders/zz{$M}?usp=sharing"], ['id' => $a]);
$wpdb->update($wpdb->prefix . 'crm_clientes', ['drive_folder_id' => "zz{$M}"], ['id' => $b]);
ok(at_mx_drive_carpeta_exclusiva($b, "zz{$M}") === false && at_mx_drive_carpeta_exclusiva($a, "https://drive.google.com/drive/folders/zz{$M}") === false, 'la misma carpeta guardada como URL en una ficha y como id en otra tampoco se lee (H7)');
ok(count(array_filter($GLOBALS['mx_http'], fn($u) => strpos($u, 'googleapis') !== false)) === 0, 'no hubo llamadas a Google con la carpeta compartida');
fin();
