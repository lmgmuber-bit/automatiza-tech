<?php
// Pruebas locales de MAXTECH. Nunca contra producción: exige AT_WP_LOAD (sitio local de prueba).
$at_mx_wp_load = getenv('AT_WP_LOAD');
if (!$at_mx_wp_load || !is_file($at_mx_wp_load)) {
	fwrite(STDERR, "Falta AT_WP_LOAD: ruta al wp-load.php del sitio local de prueba.\n");
	exit(2);
}
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost:8093';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
$_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
if (!defined('WP_USE_THEMES')) {
	define('WP_USE_THEMES', false);
}
require $at_mx_wp_load;
// Las pruebas nunca salen a la red ni mandan correos reales: toda llamada HTTP queda bloqueada y contada.
$GLOBALS['mx_http'] = [];
add_filter('pre_http_request', static function ($pre, $args, $url) {
	$GLOBALS['mx_http'][] = $url;
	return new WP_Error('prueba_local', 'HTTP externo bloqueado en pruebas.');
}, PHP_INT_MAX, 3);
add_filter('pre_wp_mail', static fn() => true);
$GLOBALS['fallas'] = 0;
function ok($cond, $msg) { if ($cond) { echo "ok   $msg\n"; } else { $GLOBALS['fallas']++; echo "FALLA $msg\n"; } }
function fin() { echo $GLOBALS['fallas'] ? "\n{$GLOBALS['fallas']} FALLAS\n" : "\nTODO OK\n"; exit($GLOBALS['fallas'] ? 1 : 0); }
function exigir(string ...$funciones): void {
	foreach ($funciones as $f) {
		if (!function_exists($f)) {
			echo "FALLA falta la función {$f}()\n\n1 FALLAS\n";
			exit(1);
		}
	}
}
/** Inserta una fila de prueba y la anota para borrarla al final. Devuelve su id. */
function mx_ins(string $tabla_sin_prefijo, array $datos): int {
	global $wpdb;
	static $registrado = false;
	if (!$registrado) {
		$registrado = true;
		register_shutdown_function(static function () {
			global $wpdb;
			foreach (array_reverse($GLOBALS['mx_filas'] ?? []) as [$t, $id]) {
				$wpdb->delete($t, ['id' => $id]);
			}
		});
	}
	$t = $wpdb->prefix . $tabla_sin_prefijo;
	if ($wpdb->insert($t, $datos) === false) {
		echo "FALLA no se pudo insertar en {$t}: " . $wpdb->last_error . "\n";
		$GLOBALS['fallas']++;
		return 0;
	}
	$id = (int) $wpdb->insert_id;
	$GLOBALS['mx_filas'][] = [$t, $id];
	return $id;
}
