<?php
// Pruebas locales de Finanzas AT, pestaña «Proveedores»: tabla de suscripciones (esquema 2), upsert y consultas. Nunca contra producción.
require __DIR__ . '/../retomar/wp-bootstrap.php';
exigir('at_fin_migrar', 'at_fin_tabla_suscripciones', 'at_fin_suscripcion_guardar', 'at_fin_suscripciones', 'at_fin_movimientos_desde', 'at_fin_registrar', 'at_fin_prov_clave');
global $wpdb;

$esquema_original = get_option('at_fin_schema', null);
$ts = at_fin_tabla_suscripciones();
$tm = at_fin_tabla_movimientos();
register_shutdown_function(static function () use ($wpdb, $ts, $tm, $esquema_original) {
	$wpdb->query("DELETE FROM {$ts} WHERE proveedor LIKE 'PRUEBA-%'");
	$wpdb->query("DELETE FROM {$tm} WHERE proveedor LIKE 'PRUEBA-%'");
	if ($esquema_original !== null) { update_option('at_fin_schema', $esquema_original); }
});

// --- Migración 1 → 2
ok($ts === $wpdb->prefix . 'at_fin_suscripciones', 'nombre de la tabla: prefijo + at_fin_suscripciones');
at_fin_migrar();
ok(get_option('at_fin_schema') === '2', "tras migrar el esquema es string '2'");
// Simula un sitio en esquema 1: tablas viejas con datos y sin la nueva.
$r = at_fin_registrar(['tipo' => 'pago', 'fecha' => at_fin_hoy(), 'proveedor' => 'PRUEBA-Mov', 'descripcion' => '[PRUEBA] previo', 'monto' => 1000, 'moneda' => 'CLP', 'referencia' => 'prueba-prov-previo-' . wp_generate_password(6, false)], 'api');
ok(is_array($r), 'preparación: un movimiento del esquema 1');
$antes = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tm}");
$suprimido = $wpdb->suppress_errors(true);
$wpdb->query("DROP TABLE {$ts}");
$wpdb->suppress_errors($suprimido);
update_option('at_fin_schema', '1');
at_fin_migrar();
ok($wpdb->get_var("SHOW TABLES LIKE '{$ts}'") === $ts, 'migración 1→2: crea la tabla de suscripciones');
ok(get_option('at_fin_schema') === '2', 'migración 1→2: deja el esquema en 2');
ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$tm}") === $antes, 'migración 1→2: no toca los movimientos existentes');
at_fin_migrar();
at_fin_migrar();
ok(get_option('at_fin_schema') === '2' && $wpdb->get_var("SHOW TABLES LIKE '{$ts}'") === $ts, 'migrar varias veces no falla (idempotente)');
$cols = array_column($wpdb->get_results("SHOW COLUMNS FROM {$ts}", ARRAY_A), 'Field');
ok($cols === ['id', 'proveedor', 'ref_externa', 'servicio', 'recurso', 'dueno', 'precio_renovacion', 'moneda', 'periodo', 'estado', 'renovacion_auto', 'proxima_fecha', 'decision', 'actualizado_por', 'created_at', 'updated_at'], 'columnas del diseño en orden');
$idx = $wpdb->get_results("SHOW INDEX FROM {$ts}", ARRAY_A);
$unica = array_values(array_filter($idx, static fn($i) => $i['Key_name'] === 'prov_ref' && (int) $i['Non_unique'] === 0));
ok(count($unica) === 2 && $unica[0]['Column_name'] === 'proveedor' && $unica[1]['Column_name'] === 'ref_externa', 'UNIQUE prov_ref (proveedor, ref_externa)');
ok(in_array('proxima_fecha', array_column($idx, 'Key_name'), true), 'índice por proxima_fecha');

// Si la tabla nueva no se puede crear, no se marca como hecha y las de esquema 1 siguen en pie.
$prefijo_real = $wpdb->prefix;
$wpdb->prefix = str_repeat('x', 70) . '_';
update_option('at_fin_schema', '1');
$suprimido = $wpdb->suppress_errors(true);
at_fin_migrar();
$wpdb->suppress_errors($suprimido);
$sin = get_option('at_fin_schema');
$wpdb->prefix = $prefijo_real;
ok($sin === '1', 'si la tabla nueva no se crea, el esquema no pasa a 2 (se reintenta)');
at_fin_migrar();
ok(get_option('at_fin_schema') === '2', 'y la siguiente petición lo completa');

// --- Guardar suscripción
$base = ['proveedor' => 'PRUEBA-Hostinger', 'ref_externa' => 'sub-001', 'servicio' => 'VPS', 'recurso' => 'servidor-uno', 'dueno' => 'Marca A', 'precio_renovacion' => 12.5, 'moneda' => 'USD', 'periodo' => 'anual', 'estado' => 'activa', 'renovacion_auto' => 1, 'proxima_fecha' => '2027-01-15', 'decision' => 'mantener', 'actualizado_por' => 'prueba'];
$c = at_fin_suscripcion_guardar($base);
ok(is_array($c) && $c['estado'] === 'creado' && $c['id'] > 0, 'crea la suscripción');
$u = at_fin_suscripcion_guardar(['estado' => 'vence_pronto', 'decision' => 'renovar'] + $base);
ok(is_array($u) && $u['estado'] === 'actualizado' && $u['id'] === $c['id'], 'mismo proveedor + ref_externa: actualiza la misma fila');
ok((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ts} WHERE proveedor = %s", 'PRUEBA-Hostinger')) === 1, 'sigue habiendo una sola fila');
$fila = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ts} WHERE id = %d", $c['id']), ARRAY_A);
ok($fila['estado'] === 'vence_pronto' && $fila['decision'] === 'renovar' && $fila['servicio'] === 'VPS' && (int) $fila['renovacion_auto'] === 1 && $fila['proxima_fecha'] === '2027-01-15' && $fila['moneda'] === 'USD', 'la actualización cambia lo enviado y conserva el resto');
ok((float) $fila['precio_renovacion'] === 12.5 && $fila['created_at'] <= $fila['updated_at'], 'precio guardado y fechas de control');
$parcial = at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Hostinger', 'ref_externa' => 'sub-001', 'decision' => 'cancelar']);
$fila = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ts} WHERE id = %d", $c['id']), ARRAY_A);
ok(is_array($parcial) && $parcial['estado'] === 'actualizado' && $fila['decision'] === 'cancelar' && $fila['servicio'] === 'VPS' && $fila['estado'] === 'vence_pronto', 'una actualización parcial no borra los campos que no vienen');
$otra = at_fin_suscripcion_guardar(['ref_externa' => 'sub-002'] + $base);
ok(is_array($otra) && $otra['estado'] === 'creado' && $otra['id'] !== $c['id'], 'otra ref_externa del mismo proveedor: fila nueva');
$sin_fecha = at_fin_suscripcion_guardar(['ref_externa' => 'sub-003', 'proxima_fecha' => ''] + $base);
ok(is_array($sin_fecha), 'fecha vacía es válida');
ok($wpdb->get_var($wpdb->prepare("SELECT proxima_fecha FROM {$ts} WHERE id = %d", $sin_fecha['id'])) === null, 'fecha vacía se guarda como NULL');
$minimo = at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Hostinger', 'ref_externa' => 'sub-004']);
$f4 = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ts} WHERE id = %d", $minimo['id'] ?? 0), ARRAY_A);
ok(is_array($minimo) && $f4['estado'] === 'activa' && $f4['periodo'] === 'desconocido' && $f4['moneda'] === 'CLP' && (int) $f4['renovacion_auto'] === 0, 'valores por defecto: activa, desconocido, CLP, sin renovación automática');

// Validaciones
function error_de($d) { return is_wp_error($d) ? (int) ($d->get_error_data()['status'] ?? 0) : 0; }
ok(error_de(at_fin_suscripcion_guardar(['estado' => 'rota'] + $base)) === 400, 'estado fuera de lista: rechaza (400)');
ok(error_de(at_fin_suscripcion_guardar(['periodo' => 'semanal'] + $base)) === 400, 'periodo fuera de lista: rechaza');
ok(error_de(at_fin_suscripcion_guardar(['moneda' => 'EUR'] + $base)) === 400, 'moneda fuera de lista: rechaza');
ok(error_de(at_fin_suscripcion_guardar(['proxima_fecha' => '2027-02-30'] + $base)) === 400, 'fecha inexistente: rechaza');
ok(error_de(at_fin_suscripcion_guardar(['proxima_fecha' => 'mañana'] + $base)) === 400, 'fecha con texto: rechaza');
ok(error_de(at_fin_suscripcion_guardar(['precio_renovacion' => -1] + $base)) === 400, 'precio negativo: rechaza');
ok(error_de(at_fin_suscripcion_guardar(['precio_renovacion' => 'caro'] + $base)) === 400, 'precio no numérico: rechaza');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => ''] + $base)) === 400, 'sin proveedor: rechaza');
ok(error_de(at_fin_suscripcion_guardar(['ref_externa' => ''] + $base)) === 400, 'sin ref_externa: rechaza');
$e = at_fin_suscripcion_guardar(['estado' => 'rota', 'moneda' => 'EUR'] + $base);
ok(is_wp_error($e) && count((array) ($e->get_error_data()['errores'] ?? [])) === 2, 'devuelve la lista de errores (dos problemas, dos mensajes)');
ok((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ts} WHERE proveedor = %s", 'PRUEBA-Hostinger')) === 4, 'las rechazadas no escribieron nada (4 filas)');
$largo = at_fin_suscripcion_guardar(['ref_externa' => 'sub-largo', 'servicio' => str_repeat('s', 500), 'decision' => '<b>x</b>'] + $base);
$fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ts} WHERE id = %d", $largo['id'] ?? 0), ARRAY_A);
ok(is_array($largo) && mb_strlen($fl['servicio']) === 120, 'los textos largos se recortan al largo de la columna (120)');

// --- Consulta
at_fin_suscripcion_guardar(['proveedor' => 'prueba-hostinger ', 'ref_externa' => 'sub-var'] + $base);
at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Otro', 'ref_externa' => 'x-1'] + $base);
$todas = at_fin_suscripciones();
ok(count(array_filter($todas, static fn($s) => str_starts_with(mb_strtolower($s['proveedor']), 'prueba-'))) >= 7, 'sin filtro devuelve todas');
$h = at_fin_suscripciones(at_fin_prov_clave('PRUEBA-hostinger'));
ok(count($h) >= 6 && count(array_filter($h, static fn($s) => at_fin_prov_clave($s['proveedor']) !== 'prueba-hostinger')) === 0, 'el filtro por clave agrupa las variantes de escritura y excluye a otros');
ok(is_int($h[0]['id']) && is_int($h[0]['renovacion_auto']), 'id y renovación automática salen como enteros');
ok(at_fin_suscripciones('no-existe-xyz') === [], 'clave inexistente: lista vacía');

// --- Movimientos desde una fecha
$hoy = at_fin_hoy();
$ref = 'prueba-prov-' . wp_generate_password(6, false);
foreach ([['pago', $hoy, 'a'], ['recarga', $hoy, 'b'], ['pago', '2021-03-01', 'c']] as [$tipo, $fecha, $suf]) {
	$cuenta = $tipo === 'recarga' ? 'prueba-cta-' . $suf : '';
	if ($cuenta !== '' && at_fin_cuenta($cuenta) === null) { at_fin_cuenta_guardar(['slug' => $cuenta, 'nombre' => '[PRUEBA] cta', 'moneda' => 'CLP']); }
	at_fin_registrar(['tipo' => $tipo, 'fecha' => $fecha, 'cuenta' => $cuenta, 'proveedor' => 'PRUEBA-Desde', 'descripcion' => '[PRUEBA] ' . $suf, 'monto' => 500, 'moneda' => 'CLP', 'referencia' => $ref . $suf], 'api');
}
at_fin_registrar(['tipo' => 'consumo', 'fecha' => $hoy, 'cuenta' => 'prueba-cta-b', 'proveedor' => 'PRUEBA-Desde', 'descripcion' => '[PRUEBA] consumo', 'monto' => 100, 'moneda' => 'CLP', 'referencia' => $ref . 'd'], 'api');
$desde = at_fin_movimientos_desde('2025-01-01');
$mios = array_values(array_filter($desde, static fn($m) => $m['proveedor'] === 'PRUEBA-Desde'));
ok(count($mios) === 2 && !in_array('consumo', array_column($mios, 'tipo'), true), 'movimientos_desde: solo pagos y recargas desde la fecha (sin consumo ni antiguos)');
ok(at_fin_movimientos_desde('basura') === [], 'fecha no válida: lista vacía');
$wpdb->query("DELETE FROM {$tm} WHERE proveedor LIKE 'PRUEBA-%'");
$wpdb->query("DELETE FROM " . at_fin_tabla_cuentas() . " WHERE slug LIKE 'prueba-cta-%'");

fin();
