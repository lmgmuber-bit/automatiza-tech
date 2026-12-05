<?php
// Pruebas locales de la API de proveedores de Finanzas AT (POST /finanzas/suscripcion y GET /finanzas/proveedores). Nunca contra producción.
require __DIR__ . '/../retomar/wp-bootstrap.php';
exigir('at_fin_auth', 'at_fin_suscripcion_guardar', 'at_fin_prov_unir', 'at_fin_registrar');
global $wpdb;

if (!defined('AT_REST_SECRET') || AT_REST_SECRET === '') { define('AT_REST_SECRET', 'secreto-de-prueba-' . bin2hex(random_bytes(8))); }
$SECRETO = AT_REST_SECRET;
$GLOBALS['mi_otras'] = 0;
add_filter('pre_http_request', static function ($pre, $args, $url) {
	if (strpos($url, 'https://mindicador.cl/api/dolar/') !== 0) { $GLOBALS['mi_otras']++; return $pre; }
	// Sin dólar publicado: los pagos en dólares quedan pendientes.
	return ['headers' => [], 'body' => wp_json_encode(['version' => '1.7.0', 'codigo' => 'dolar', 'serie' => []]), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
}, PHP_INT_MAX, 3);

$cache_original = get_option('at_fin_tc_cache', null);
$ts = at_fin_tabla_suscripciones();
$tm = at_fin_tabla_movimientos();
register_shutdown_function(static function () use ($wpdb, $ts, $tm, $cache_original) {
	$wpdb->query("DELETE FROM {$ts} WHERE proveedor LIKE 'PRUEBA-%'");
	$wpdb->query("DELETE FROM {$tm} WHERE proveedor LIKE 'PRUEBA-%'");
	delete_transient('at_fin_tc_caida');
	if ($cache_original === null) { delete_option('at_fin_tc_cache'); } else { update_option('at_fin_tc_cache', $cache_original, false); }
});
delete_option('at_fin_tc_cache');
delete_transient('at_fin_tc_caida');
at_fin_migrar();

function api(string $metodo, string $ruta, array $datos = [], $cabecera = null): WP_REST_Response {
	global $SECRETO;
	$r = new WP_REST_Request($metodo, '/automatiza-tech/v1' . $ruta);
	if ($cabecera !== false) { $r->set_header('x-at-secret', $cabecera ?? $SECRETO); }
	if ($metodo === 'GET') {
		foreach ($datos as $k => $v) { $r->set_param($k, $v); }
	} else {
		$r->set_header('content-type', 'application/json');
		$r->set_body(wp_json_encode($datos));
	}
	return rest_do_request($r);
}

$hoy = at_fin_hoy();
$sus = ['proveedor' => 'PRUEBA-Hostinger', 'ref_externa' => 'sub-1', 'servicio' => 'VPS', 'dueno' => 'Marca A', 'precio_renovacion' => 10, 'moneda' => 'USD', 'periodo' => 'anual', 'estado' => 'activa', 'renovacion_auto' => 0, 'proxima_fecha' => (new DateTimeImmutable($hoy))->modify('+3 days')->format('Y-m-d')];

// --- Autenticación
ok(api('POST', '/finanzas/suscripcion', $sus, false)->get_status() === 401, 'suscripción sin cabecera → 401');
ok(api('POST', '/finanzas/suscripcion', $sus, 'clave-mala')->get_status() === 401, 'suscripción con cabecera mala → 401');
ok(api('GET', '/finanzas/proveedores', [], false)->get_status() === 401, 'proveedores sin cabecera → 401');
ok(api('GET', '/finanzas/proveedores', [], 'clave-mala')->get_status() === 401, 'proveedores con cabecera mala → 401');
ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$ts} WHERE proveedor LIKE 'PRUEBA-%'") === 0, 'las peticiones sin clave no escribieron nada');

// --- POST /finanzas/suscripcion
$r1 = api('POST', '/finanzas/suscripcion', $sus);
ok($r1->get_status() === 201 && $r1->get_data()['estado'] === 'creado' && $r1->get_data()['id'] > 0, 'suscripción nueva → 201 creado');
$r2 = api('POST', '/finanzas/suscripcion', ['decision' => 'renovar'] + $sus);
ok($r2->get_status() === 200 && $r2->get_data()['estado'] === 'actualizado' && $r2->get_data()['id'] === $r1->get_data()['id'], 'misma suscripción → 200 actualizado (idempotente)');
$r3 = api('POST', '/finanzas/suscripcion', ['estado' => 'rota', 'moneda' => 'EUR'] + $sus);
ok($r3->get_status() === 400 && ($r3->get_data()['code'] ?? '') === 'validacion' && count($r3->get_data()['errores'] ?? []) === 2, 'datos inválidos → 400 con la lista de errores');
$r4 = api('POST', '/finanzas/suscripcion', ['proveedor' => ''] + $sus);
ok($r4->get_status() === 400, 'sin proveedor → 400');
ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$ts} WHERE proveedor = 'PRUEBA-Hostinger'") === 1, 'una sola fila tras crear, repetir y rechazar');

// --- GET /finanzas/proveedores
api('POST', '/finanzas/suscripcion', ['ref_externa' => 'sub-2', 'proxima_fecha' => (new DateTimeImmutable($hoy))->modify('+12 days')->format('Y-m-d'), 'renovacion_auto' => 1] + $sus);
api('POST', '/finanzas/suscripcion', ['ref_externa' => 'sub-3', 'estado' => 'cancelada'] + $sus);
api('POST', '/finanzas/suscripcion', ['proveedor' => 'PRUEBA-SoloSus', 'ref_externa' => 'a', 'proxima_fecha' => ''] + $sus);
at_fin_registrar(['tipo' => 'pago', 'fecha' => $hoy, 'proveedor' => 'PRUEBA-Hostinger', 'categoria' => 'vps', 'proyecto' => 'Marca A', 'descripcion' => '[PRUEBA] pago 1', 'monto' => 20000, 'moneda' => 'CLP', 'referencia' => 'prueba-api-prov-1-' . wp_generate_password(6, false)], 'api');
at_fin_registrar(['tipo' => 'pago', 'fecha' => $hoy, 'proveedor' => 'prueba-hostinger ', 'categoria' => 'vps', 'proyecto' => 'Marca A', 'descripcion' => '[PRUEBA] pago 2', 'monto' => 5000, 'moneda' => 'CLP', 'referencia' => 'prueba-api-prov-2-' . wp_generate_password(6, false)], 'api');
at_fin_registrar(['tipo' => 'pago', 'fecha' => $hoy, 'proveedor' => 'PRUEBA-SoloUsd', 'categoria' => 'vps', 'descripcion' => '[PRUEBA] pago usd', 'monto' => 12, 'moneda' => 'USD', 'referencia' => 'prueba-api-prov-3-' . wp_generate_password(6, false)], 'api');
$g = api('GET', '/finanzas/proveedores');
$datos = $g->get_data();
$filas = array_column($datos['proveedores'] ?? [], null, 'clave');
ok($g->get_status() === 200 && is_array($datos['proveedores'] ?? null), 'GET proveedores → 200 con la lista');
$h = $filas['prueba-hostinger'] ?? [];
ok(($h['doce_clp'] ?? null) === 25000 && ($h['mes_clp'] ?? null) === 25000 && ($h['pagos'] ?? null) === 2, 'agrupa las variantes de escritura y suma los pagos');
ok(($h['vigentes'] ?? null) === 2 && ($h['vencen_pronto'] ?? null) === 2 && ($h['alertas'] ?? null) === 1, 'vigentes (sin la cancelada), vencen pronto y alertas desde la tabla nueva');
ok(isset($filas['prueba-solosus']) && $filas['prueba-solosus']['doce_clp'] === 0 && $filas['prueba-solosus']['vigentes'] === 1, 'un proveedor solo con suscripciones aparece');
$u = $filas['prueba-solousd'] ?? [];
ok(($u['doce_clp'] ?? null) === 0 && ($u['pendientes'] ?? null) === 1 && abs(((array) ($u['por_moneda'] ?? []))['USD'] - 12.0) < 1e-9, 'pagos en dólares sin tipo de cambio: pesos 0, «pendientes» 1 y el monto original visible');
ok(array_key_exists('mes', $datos) === false && ($datos['hoy'] ?? '') === $hoy, 'informa la fecha de referencia');
$json = wp_json_encode($datos);
ok(strpos($json, '"por_moneda":[]') === false, 'por_moneda siempre sale como objeto JSON');

// --- Rutas
$rutas = rest_get_server()->get_routes('automatiza-tech/v1');
foreach (['/automatiza-tech/v1/finanzas/suscripcion', '/automatiza-tech/v1/finanzas/proveedores'] as $ruta) { ok(isset($rutas[$ruta]), "ruta registrada: {$ruta}"); }
ok($GLOBALS['mi_otras'] === 0, 'ninguna otra petición HTTP salió en las pruebas');
fin();
