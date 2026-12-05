<?php
// Pruebas locales de la pestaña «Proveedores» del panel de Finanzas AT (lista, detalle, escape y cuadre con «Pagos por mes»). Nunca contra producción.
require __DIR__ . '/../retomar/wp-bootstrap.php';
exigir('at_fin_panel_proveedores', 'at_fin_panel_proveedor_detalle', 'at_fin_panel_tabs', 'at_fin_panel_pagos', 'at_fin_panel_pagina', 'at_fin_registrar', 'at_fin_suscripcion_guardar');
global $wpdb;

$GLOBALS['mi_otras'] = 0;
add_filter('pre_http_request', static function ($pre, $args, $url) {
	if (strpos($url, 'https://mindicador.cl/api/dolar/') !== 0) { $GLOBALS['mi_otras']++; return $pre; }
	// Sin dólar publicado: los pagos en dólares quedan pendientes.
	return ['headers' => [], 'body' => wp_json_encode(['version' => '1.7.0', 'codigo' => 'dolar', 'serie' => []]), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
}, PHP_INT_MAX, 3);

$cache_original = get_option('at_fin_tc_cache', null);
$marca = 'prueba-' . strtolower(wp_generate_password(8, false, false));
$tm = at_fin_tabla_movimientos();
$ts = at_fin_tabla_suscripciones();
$users = [];
register_shutdown_function(static function () use ($wpdb, $tm, $ts, $cache_original, &$users) {
	$wpdb->query("DELETE FROM {$ts} WHERE proveedor LIKE 'PRUEBA-%'");
	$wpdb->query("DELETE FROM {$tm} WHERE proveedor LIKE 'PRUEBA-%' OR proveedor LIKE 'prueba-%'");
	delete_transient('at_fin_tc_caida');
	if ($cache_original === null) { delete_option('at_fin_tc_cache'); } else { update_option('at_fin_tc_cache', $cache_original, false); }
	if ($users) { require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ($users as $id) { wp_delete_user($id); } }
});
delete_option('at_fin_tc_cache');
delete_transient('at_fin_tc_caida');
at_fin_migrar();
$admin = wp_insert_user(['user_login' => $marca, 'user_pass' => wp_generate_password(), 'user_email' => $marca . '@example.com', 'role' => 'administrator']);
$users = [$admin];
wp_set_current_user($admin);

// Cualquier aviso o error de PHP al dibujar cuenta como falla.
$GLOBALS['avisos_php'] = [];
set_error_handler(static function (int $n, string $m, string $f, int $l): bool { $GLOBALS['avisos_php'][] = "$m ($l)"; return true; });
function salida(callable $f): string { ob_start(); $f(); return (string) ob_get_clean(); }

$hoy = at_fin_hoy();
$mes = substr($hoy, 0, 7);
$ayer = (new DateTimeImmutable('yesterday', new DateTimeZone('America/Santiago')))->format('Y-m-d');
$en = static fn(int $dias): string => (new DateTimeImmutable($hoy))->modify(($dias >= 0 ? '+' : '') . $dias . ' days')->format('Y-m-d');
$ref = static fn(string $s): string => 'prueba-panel-prov-' . $s . '-' . wp_generate_password(6, false);

// --- Pestaña en la barra
$tabs = salida(static fn() => at_fin_panel_tabs('proveedores'));
ok(strpos($tabs, 'tab=proveedores') !== false && strpos($tabs, '>Proveedores<') !== false, 'la barra enlaza la pestaña «Proveedores»');
ok(preg_match('/nav-tab-active[^>]*>[^<]*Proveedores/u', $tabs) === 1, 'la pestaña activa lleva nav-tab-active');
ok(at_fin_panel_tab_actual('proveedores') === 'proveedores', 'tab=proveedores es válida');
ok(count(at_fin_panel_pestanas()) === 4 && array_keys(at_fin_panel_pestanas()) === ['suscripciones', 'pagos', 'cuentas', 'proveedores'], 'cuatro pestañas; las tres de siempre no cambian de lugar');

// --- Datos de prueba (todo inventado)
at_fin_registrar(['tipo' => 'pago', 'fecha' => $ayer, 'proveedor' => 'PRUEBA-HostiNger', 'categoria' => 'vps', 'proyecto' => 'Marca A', 'descripcion' => '[PRUEBA] pago 1', 'monto' => 20000, 'moneda' => 'CLP', 'referencia' => $ref('1')], 'api');
at_fin_registrar(['tipo' => 'pago', 'fecha' => $ayer, 'proveedor' => 'prueba-hostinger', 'categoria' => 'hosting', 'proyecto' => '', 'descripcion' => '[PRUEBA] pago 2', 'monto' => 5000, 'moneda' => 'CLP', 'referencia' => $ref('2')], 'api');
at_fin_registrar(['tipo' => 'pago', 'fecha' => $ayer, 'proveedor' => 'PRUEBA-SoloUsd', 'categoria' => 'vps', 'proyecto' => 'Marca B', 'descripcion' => '[PRUEBA] pago usd <b>x</b>', 'monto' => 12, 'moneda' => 'USD', 'referencia' => $ref('3')], 'api');
at_fin_registrar(['tipo' => 'pago', 'fecha' => '2021-03-01', 'proveedor' => 'PRUEBA-HostiNger', 'descripcion' => '[PRUEBA] muy antiguo', 'monto' => 999999, 'moneda' => 'CLP', 'referencia' => $ref('4')], 'api');
at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Hostinger', 'ref_externa' => 's1', 'servicio' => 'VPS <i>uno</i>', 'recurso' => 'servidor-uno', 'dueno' => 'Marca A', 'precio_renovacion' => 12000, 'moneda' => 'CLP', 'periodo' => 'anual', 'estado' => 'activa', 'renovacion_auto' => 0, 'proxima_fecha' => $en(3), 'decision' => 'revisar <script>1</script>']);
at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Hostinger', 'ref_externa' => 's2', 'servicio' => 'Dominio', 'dueno' => '', 'precio_renovacion' => 9, 'moneda' => 'USD', 'periodo' => 'mensual', 'estado' => 'en_prueba', 'renovacion_auto' => 1, 'proxima_fecha' => $en(40)]);
at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Hostinger', 'ref_externa' => 's3', 'servicio' => 'Sin fecha', 'estado' => 'activa', 'proxima_fecha' => '']);
at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Hostinger', 'ref_externa' => 's4', 'servicio' => 'Vieja', 'estado' => 'cancelada', 'proxima_fecha' => $en(2)]);
$wpdb->query($wpdb->prepare("UPDATE {$ts} SET proxima_fecha = '0000-00-00' WHERE proveedor = %s AND ref_externa = %s", 'PRUEBA-Hostinger', 's3'));

// --- Lista
$_GET = ['page' => 'at-finanzas', 'tab' => 'proveedores'];
$html = salida('at_fin_panel_proveedores');
ok($GLOBALS['avisos_php'] === [], 'la lista dibuja sin avisos PHP');
ok(preg_match_all('/data-proveedor="prueba-hostinger"/', $html) === 1, 'las variantes «PRUEBA-HostiNger» y «prueba-hostinger» salen en una sola fila');
ok(strpos($html, 'proveedor=prueba-hostinger') !== false, 'la fila enlaza al detalle con la clave del proveedor');
$fila = preg_match('/<tr data-proveedor="prueba-hostinger">.*?<\/tr>/s', $html, $m) ? $m[0] : '';
ok(strpos($fila, '$25.000') !== false && strpos($fila, '$999.999') === false && strpos($fila, '$1.024.999') === false, 'la fila suma 25.000 y no cuenta el pago de hace años');
ok(preg_match('/<tr data-proveedor="prueba-solousd">.*?<\/tr>/s', $html, $m2) === 1 && strpos($m2[0], 'pendiente') !== false && strpos($m2[0], 'US$12,00') !== false, 'proveedor solo en dólares sin tipo de cambio: dice «pendiente» y muestra los US$12,00 originales, no un $0 silencioso');
ok(strpos($fila, 'at-fin-negativo') !== false, 'una suscripción que vence en 3 días sin renovación automática marca la fila en rojo');
ok(strpos($html, '<b>x</b>') === false, 'la lista no deja pasar HTML');

// --- Detalle
$_GET = ['page' => 'at-finanzas', 'tab' => 'proveedores', 'proveedor' => 'prueba-hostinger'];
$GLOBALS['avisos_php'] = [];
$det = salida('at_fin_panel_proveedores');
ok($GLOBALS['avisos_php'] === [], 'el detalle dibuja sin avisos PHP (incluida una suscripción con fecha 0000-00-00 y otra vacía)');
ok(strpos($det, '← Todos los proveedores') !== false && strpos($det, 'tab=proveedores') !== false, 'el detalle enlaza «← Todos los proveedores»');
ok(strpos($det, 'notice-error') !== false && strpos($det, '1 suscripción vence en 7 días o menos') !== false, 'aviso rojo: una suscripción vence en 7 días o menos sin renovación automática');
foreach (['VPS &lt;i&gt;uno&lt;/i&gt;', 'servidor-uno', 'Dominio', 'En prueba', 'Activa', 'Cancelada', 'Vence pronto'] as $texto) {
	ok(strpos($det, $texto) !== false, "detalle: tabla de suscripciones con «{$texto}»");
}
ok(strpos($det, '<script>1</script>') === false && strpos($det, '<i>uno</i>') === false, 'detalle: la decisión y el servicio se escapan');
ok(strpos($det, 'at-fin-chip-en_prueba') !== false && strpos($det, 'at-fin-chip-cancelada') !== false, 'detalle: el estado sale como chip');
ok(strpos($det, 'Sin asignar') !== false && strpos($det, 'Marca A') !== false, 'detalle: gasto por dueño con «Marca A» y «Sin asignar»');
ok(strpos($det, '[PRUEBA] pago 1') !== false && strpos($det, '[PRUEBA] pago 2') !== false && strpos($det, 'muy antiguo') === false, 'detalle: lista los pagos de 12 meses y no el antiguo');
ok(strpos($det, '$12.000 / año') !== false && strpos($det, 'US$9,00 / mes') !== false, 'detalle: precio de renovación con su periodo');
$_GET['proveedor'] = 'prueba-solousd';
$det2 = salida('at_fin_panel_proveedores');
ok(strpos($det2, 'pendiente') !== false && strpos($det2, 'US$12,00') !== false && strpos($det2, '&lt;b&gt;x&lt;/b&gt;') !== false && strpos($det2, '<b>x</b>') === false, 'detalle de un proveedor en dólares: pago «pendiente» con el monto original y la descripción escapada');

// --- Proveedor inexistente / valores raros
foreach (['<script>alert(1)</script>', 'no-existe-' . $marca, '"><img src=x onerror=alert(1)>', str_repeat('ñ', 500), "a\0b"] as $raro) {
	$_GET['proveedor'] = $raro;
	$GLOBALS['avisos_php'] = [];
	$s = salida('at_fin_panel_proveedores');
	ok($GLOBALS['avisos_php'] === [] && strpos($s, 'Sin datos') !== false && strpos($s, '<script>') === false && strpos($s, '<img') === false, 'proveedor raro «' . mb_substr(addslashes($raro), 0, 20) . '»: mensaje vacío, sin avisos y sin HTML activo');
}
$_GET['proveedor'] = ['x'];
$s = salida('at_fin_panel_proveedores');
ok(strpos($s, 'Últimos 12 meses') !== false && $GLOBALS['avisos_php'] === [], '`proveedor` como arreglo: cae a la lista, sin avisos');

// --- La suma de un mes coincide con «Pagos por mes»
$_GET = ['page' => 'at-finanzas', 'tab' => 'pagos', 'mes' => $mes];
$resumen_mes = at_fin_resumen_mes(at_fin_movimientos_mes($mes));
$suma_pagos_por_mes = 0;
foreach ($resumen_mes['por_proveedor'] as $nombre => $total) {
	if (at_fin_prov_clave((string) $nombre) === 'prueba-hostinger') { $suma_pagos_por_mes += $total; }
}
$hoy_datos = at_fin_prov_resumen(at_fin_movimientos_desde(at_fin_prov_ventana($hoy)[0]), $hoy);
$prov = array_column($hoy_datos, null, 'clave')['prueba-hostinger'] ?? [];
// «Este mes» solo cuenta el mes actual: si ayer cayó en el mes anterior (día 1), los dos lados valen cero y se prueba con otro pago de hoy.
if (substr($ayer, 0, 7) !== $mes) {
	at_fin_registrar(['tipo' => 'pago', 'fecha' => $hoy, 'proveedor' => 'prueba-hostinger', 'descripcion' => '[PRUEBA] de hoy', 'monto' => 700, 'moneda' => 'CLP', 'referencia' => $ref('5')], 'api');
	$resumen_mes = at_fin_resumen_mes(at_fin_movimientos_mes($mes));
	$suma_pagos_por_mes = 0;
	foreach ($resumen_mes['por_proveedor'] as $nombre => $total) { if (at_fin_prov_clave((string) $nombre) === 'prueba-hostinger') { $suma_pagos_por_mes += $total; } }
	$hoy_datos = at_fin_prov_resumen(at_fin_movimientos_desde(at_fin_prov_ventana($hoy)[0]), $hoy);
	$prov = array_column($hoy_datos, null, 'clave')['prueba-hostinger'] ?? [];
}
ok($suma_pagos_por_mes > 0 && $prov['mes_clp'] === $suma_pagos_por_mes, 'el total del mes en «Proveedores» (' . ($prov['mes_clp'] ?? '?') . ') es igual a la suma de sus variantes en «Pagos por mes» (' . $suma_pagos_por_mes . ')');
$pagos_html = salida(static fn() => at_fin_panel_pagos($mes));
ok(strpos($pagos_html, at_fin_fmt_clp($suma_pagos_por_mes)) !== false, '«Pagos por mes» muestra ese mismo gasto del mes');

// --- La página completa (despacho por pestaña) y las otras pestañas siguen igual
$_GET = ['page' => 'at-finanzas', 'tab' => 'proveedores'];
$_POST = [];
$pag = salida(static fn() => at_fin_panel_pagina('proveedores'));
ok(strpos($pag, 'Finanzas AT') !== false && strpos($pag, 'Últimos 12 meses') !== false && strpos($pag, 'at-fin-chip') !== false, 'at_fin_panel_pagina despacha la pestaña Proveedores con sus estilos');
$pag_pagos = salida(static fn() => at_fin_panel_pagina('pagos'));
ok(strpos($pag_pagos, 'Comparación con los 6 meses anteriores') !== false, '«Pagos por mes» sigue dibujando');
$pag_cuentas = salida(static fn() => at_fin_panel_pagina('cuentas'));
ok(strpos($pag_cuentas, 'wrap at-fin-panel') !== false, '«Cuentas» sigue dibujando');
$sin_permiso = wp_insert_user(['user_login' => $marca . '-s', 'user_pass' => wp_generate_password(), 'user_email' => $marca . '-s@example.com', 'role' => 'subscriber']);
$users[] = $sin_permiso;
wp_set_current_user($sin_permiso);
$GLOBALS['murio'] = false;
add_filter('wp_die_handler', static function () { return static function () { $GLOBALS['murio'] = true; throw new RuntimeException('die'); }; });
try { salida(static fn() => at_fin_panel_pagina('proveedores')); } catch (RuntimeException $e) { /* esperado */ }
ok($GLOBALS['murio'] === true, 'un usuario sin permisos no ve la pestaña');

restore_error_handler();
ok($GLOBALS['mi_otras'] === 0, 'ninguna otra petición HTTP salió en las pruebas');
fin();
