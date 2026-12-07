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

// --- Ajustes de Calibre
$col = static function (string $campo) use ($wpdb, $ts): array { return (array) $wpdb->get_row($wpdb->prepare("SHOW FULL COLUMNS FROM {$ts} WHERE Field = %s", $campo), ARRAY_A); };
ok($col('estado')['Type'] === 'varchar(20)' && $col('periodo')['Type'] === 'varchar(16)', 'M4: estado varchar(20) y periodo varchar(16)');
ok($col('ref_externa')['Collation'] === 'utf8mb4_bin', 'I2: ref_externa es sensible a mayúsculas (utf8mb4_bin)');
$kp = array_values(array_filter($wpdb->get_results("SHOW INDEX FROM {$ts}", ARRAY_A), static fn($i) => $i['Key_name'] === 'proxima_fecha'));
ok(count($kp) === 1, 'M6: sigue el índice proxima_fecha');
$mayus = at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'sub_AbC']);
$minus = at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'sub_abc']);
ok(is_array($mayus) && is_array($minus) && $mayus['estado'] === 'creado' && $minus['estado'] === 'creado' && $mayus['id'] !== $minus['id'], 'I2: «sub_AbC» y «sub_abc» son suscripciones distintas');
ok(is_array(at_fin_suscripcion_guardar(['proveedor' => 'prueba-cal', 'ref_externa' => 'sub_AbC'])) && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$ts} WHERE proveedor = 'PRUEBA-Cal'") === 2, 'el proveedor sigue sin distinguir mayúsculas');
$r120 = at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => str_repeat('r', 120)]);
ok(is_array($r120), 'I1: ref_externa de 120 caracteres se acepta');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => str_repeat('r', 121)])) === 400, 'I1: ref_externa de 121 → 400 (no se recorta)');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-' . str_repeat('p', 114), 'ref_externa' => 'x'])) === 400, 'I1: proveedor de 121 → 400');
ok((int) $wpdb->get_var("SELECT COUNT(*) FROM {$ts} WHERE ref_externa = '" . str_repeat('r', 120) . "'") === 1, 'I1: la de 121 no se juntó con la de 120');
ok(is_array(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'dec-2000', 'decision' => str_repeat('d', 2000)])), 'I3: decision de 2.000 caracteres se acepta');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'dec-2001', 'decision' => str_repeat('d', 2001)])) === 400, 'I3: decision de 2.001 → 400 (no 500)');
// I4/I5: null explícito = ausente; "" borra; el UPDATE solo escribe lo recibido
$a = at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'upd', 'servicio' => 'VPS', 'recurso' => 'uno', 'decision' => 'mantener', 'precio_renovacion' => 5000, 'proxima_fecha' => '2027-01-10', 'estado' => 'en_prueba']);
at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'upd', 'servicio' => null, 'decision' => null, 'precio_renovacion' => null, 'proxima_fecha' => null, 'estado' => null, 'renovacion_auto' => null]);
$f = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ts} WHERE id = %d", $a['id']), ARRAY_A);
ok($f['servicio'] === 'VPS' && $f['decision'] === 'mantener' && (float) $f['precio_renovacion'] === 5000.0 && $f['proxima_fecha'] === '2027-01-10' && $f['estado'] === 'en_prueba', 'I4: null explícito conserva lo que había');
at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'upd', 'decision' => '', 'recurso' => '', 'precio_renovacion' => '', 'proxima_fecha' => '']);
$f = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$ts} WHERE id = %d", $a['id']), ARRAY_A);
ok($f['decision'] === '' && $f['recurso'] === '' && $f['precio_renovacion'] === null && $f['proxima_fecha'] === null && $f['servicio'] === 'VPS', 'I4: «» borra el campo y el resto queda');
// I5: otra petición cambió la fila entre la lectura y el UPDATE; el UPDATE no debe pisar columnas que no envió.
$wpdb->update($ts, ['servicio' => 'Cambiado por otro'], ['id' => $a['id']]);
$consultas = [];
add_filter('query', static function ($q) use (&$consultas, $ts) { if (stripos($q, "UPDATE `{$ts}`") === 0) { $consultas[] = $q; } return $q; });
at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'upd', 'decision' => 'solo esto']);
ok(count($consultas) === 1 && stripos($consultas[0], '`servicio`') === false && stripos($consultas[0], '`decision`') !== false && stripos($consultas[0], '`updated_at`') !== false, 'I5: el UPDATE escribe solo la columna recibida (y updated_at)');
// M1
ok(is_array(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'p-max', 'moneda' => 'USD', 'precio_renovacion' => 9999999999])), 'M1: precio 9.999.999.999 se acepta');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'p-max2', 'moneda' => 'USD', 'precio_renovacion' => 10000000000])) === 400, 'M1: precio 10.000.000.000 → 400');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'p-dec', 'moneda' => 'CLP', 'precio_renovacion' => '1500,5'])) === 400, 'M1: en pesos no hay decimales');
ok(is_array(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'p-usd', 'moneda' => 'USD', 'precio_renovacion' => '12,50'])), 'M1: en dólares sí hay decimales');
// M2
$mas10 = (new DateTimeImmutable(at_fin_hoy()))->modify('+10 years')->format('Y-m-d');
$mas10b = (new DateTimeImmutable(at_fin_hoy()))->modify('+10 years +1 day')->format('Y-m-d');
ok(is_array(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'f-max', 'proxima_fecha' => $mas10])), 'M2: hoy + 10 años se acepta');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'f-max2', 'proxima_fecha' => $mas10b])) === 400, 'M2: hoy + 10 años + 1 día → 400');
ok(is_array(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'f-min', 'proxima_fecha' => at_fin_fecha_minima()])), 'M2: la fecha mínima se acepta');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'f-min2', 'proxima_fecha' => '2019-12-31'])) === 400, 'M2: antes de la fecha mínima → 400');
// M3 y M4: lista blanca antes de recortar; ancho máximo
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'e1', 'estado' => 'vence_pronto_zzz'])) === 400, 'M3: «vence_pronto_zzz» no se recorta a «vence_pronto»');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'e2', 'moneda' => 'USDX'])) === 400, 'M3: «USDX» no se recorta a «USD»');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'e3', 'periodo' => 'mensualxxxxxxxxxxxxx'])) === 400, 'M3: periodo largo no se recorta');
ok(error_de(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'e4', 'estado' => str_repeat('e', 21)])) === 400, 'M4: estado de 21 caracteres → 400');
ok(is_array(at_fin_suscripcion_guardar(['proveedor' => 'PRUEBA-Cal', 'ref_externa' => 'e5', 'estado' => 'vence_pronto'])), 'M4: «vence_pronto» (12) cabe en la columna');
// M7
$mov7 = at_fin_movimientos_desde('2025-01-01');
ok($mov7 === [] || !array_key_exists('notas', $mov7[0]), 'M7: movimientos_desde no trae la columna notas');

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
