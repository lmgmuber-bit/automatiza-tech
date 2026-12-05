<?php
// PHP sin WordPress. Datos ficticios; no toca base ni red.
$base = __DIR__ . '/../../wp-content/themes/automatiza-tech/inc/finanzas/';
foreach (['puras.php', 'proveedores-puras.php'] as $archivo) { if (is_file($base . $archivo)) { require_once $base . $archivo; } }
$total = 0;
$fallas = 0;
function ok($valor, string $mensaje): void {
	global $total, $fallas;
	$total++;
	if (!$valor) { $fallas++; }
	echo ($valor ? 'ok ' : 'FALLA ') . $mensaje . "\n";
}
foreach (['prov_clave', 'prov_resumen', 'prov_por_dueno', 'sus_estado_calc', 'prov_unir'] as $f) { ok(function_exists('at_fin_' . $f), 'interfaz at_fin_' . $f); }
if ($fallas) { echo "$total pruebas, $fallas fallas\n"; exit(1); }

$hoy = '2026-12-04';
function mov(string $tipo, string $fecha, string $prov, $clp, string $moneda = 'CLP', string $tc = 'ok', string $proyecto = '', float $monto = 0.0): array {
	return ['tipo' => $tipo, 'fecha' => $fecha, 'proveedor' => $prov, 'monto' => $monto ?: (float) $clp, 'moneda' => $moneda, 'monto_clp' => $clp, 'tc_estado' => $tc, 'proyecto' => $proyecto, 'categoria' => 'vps'];
}

// clave
ok(at_fin_prov_clave('Proveedor Uno') === 'proveedor uno', 'clave en minúsculas');
ok(at_fin_prov_clave("  ProVeedor \t  Uno  ") === 'proveedor uno', 'clave sin espacios sobrantes');
ok(at_fin_prov_clave('') === '' && at_fin_prov_clave('   ') === '', 'clave de vacío es vacío');
ok(at_fin_prov_clave('ÁRBOL Ñandú') === 'árbol ñandú', 'clave con tildes y eñes (multibyte)');

// resumen: agrupación de variantes y nombre más frecuente
$movs = [
	mov('pago', '2026-12-01', 'ProvUno', 1000),
	mov('pago', '2026-11-15', 'provuno', 2000),
	mov('pago', '2026-10-15', 'ProvUno ', 3000),
	mov('pago', '2026-12-02', 'Otro', 500),
];
$r = at_fin_prov_resumen($movs, $hoy);
ok(count($r) === 2, 'variantes del mismo proveedor: una sola fila (2 filas en total)');
ok($r[0]['clave'] === 'provuno' && $r[0]['nombre'] === 'ProvUno', 'nombre mostrado: el más frecuente');
ok($r[0]['doce_clp'] === 6000 && $r[0]['mes_clp'] === 1000 && $r[0]['pagos'] === 3, 'totales 12 meses, este mes y cantidad de pagos');
ok($r[1]['clave'] === 'otro' && $r[1]['doce_clp'] === 500, 'orden por total de 12 meses descendente');

// ventana de 12 meses: el mes actual y los 11 anteriores
$r = at_fin_prov_resumen([
	mov('pago', '2026-01-01', 'P', 100),   // primer día de la ventana (ene-2026 = dic-2026 menos 11)
	mov('pago', '2025-12-31', 'P', 900),   // fuera
	mov('pago', '2026-12-31', 'P', 10),    // último día del mes actual
], $hoy);
ok($r[0]['doce_clp'] === 110, 'ventana: incluye 2026-01-01 y fin del mes actual, excluye 2025-12-31');
ok($r[0]['mes_clp'] === 10, 'este mes solo cuenta el mes actual');

// tipos que no suman
$r = at_fin_prov_resumen([
	mov('pago', '2026-12-01', 'P', 100),
	mov('recarga', '2026-12-01', 'P', 200),
	mov('consumo', '2026-12-01', 'P', 5000),
	mov('ajuste', '2026-12-01', 'P', -300),
], $hoy);
ok($r[0]['doce_clp'] === 300 && $r[0]['pagos'] === 2, 'solo pago y recarga suman; consumo y ajuste no');
ok(at_fin_prov_resumen([mov('consumo', '2026-12-01', 'P', 5000)], $hoy) === [], 'un proveedor con solo consumos no aparece');
ok(at_fin_prov_resumen([], $hoy) === [], 'sin movimientos: lista vacía');

// pendientes
$r = at_fin_prov_resumen([
	mov('pago', '2026-12-01', 'P', null, 'USD', 'pendiente', '', 10.0),
	mov('pago', '2026-11-01', 'P', 2000, 'USD', 'ok', '', 2.0),
	mov('pago', '2026-11-02', 'P', 1500, 'CLP'),
], $hoy);
ok($r[0]['doce_clp'] === 3500 && $r[0]['mes_clp'] === 0, 'el pendiente no suma pesos');
ok($r[0]['pendientes'] === 1 && $r[0]['pagos'] === 3, 'el pendiente se cuenta como pendiente y como pago');
ok(abs($r[0]['por_moneda']['USD'] - 12.0) < 1e-9 && abs($r[0]['por_moneda']['CLP'] - 1500.0) < 1e-9, 'por moneda original (el pendiente en dólares sí aparece en USD)');
$r = at_fin_prov_resumen([mov('pago', '2026-12-01', 'Solo USD', null, 'USD', 'pendiente', '', 5.0)], $hoy);
ok($r[0]['doce_clp'] === 0 && $r[0]['pendientes'] === 1, 'proveedor solo con dólares pendientes: pesos 0 pero pendiente visible');

// por dueño
$movs = [
	mov('pago', '2026-12-01', 'P', 100, 'CLP', 'ok', 'Marca A'),
	mov('pago', '2026-11-01', 'p ', 300, 'CLP', 'ok', 'Marca A'),
	mov('pago', '2026-11-02', 'P', 50, 'CLP', 'ok', ''),
	mov('pago', '2026-11-03', 'Otro', 999, 'CLP', 'ok', 'Marca B'),
	mov('pago', '2025-01-01', 'P', 777, 'CLP', 'ok', 'Marca A'),
	mov('pago', '2026-11-04', 'P', null, 'USD', 'pendiente', 'Marca C', 3.0),
	mov('consumo', '2026-11-05', 'P', 888, 'CLP', 'ok', 'Marca A'),
];
$d = at_fin_prov_por_dueno($movs, 'p', $hoy);
ok($d === ['Marca A' => 400, 'Sin asignar' => 50], 'por dueño: filtra por clave, agrupa variantes, sin asignar, ordena desc, excluye antiguos, pendientes y consumos');
ok(at_fin_prov_por_dueno($movs, 'no existe', $hoy) === [], 'por dueño de un proveedor inexistente: vacío');

// suscripciones
function sus(string $fecha, string $estado = 'activa', int $auto = 0): array { return ['estado' => $estado, 'proxima_fecha' => $fecha, 'renovacion_auto' => $auto]; }
$c = at_fin_sus_estado_calc(sus('2026-12-04'), $hoy);
ok($c['vence_pronto'] === true && $c['alerta'] === true, 'hoy mismo sin renovación automática: vence y alerta');
$c = at_fin_sus_estado_calc(sus('2026-12-19'), $hoy);
ok($c['vence_pronto'] === true && $c['alerta'] === false, 'hoy+15: vence pronto, sin alerta');
$c = at_fin_sus_estado_calc(sus('2026-12-20'), $hoy);
ok($c['vence_pronto'] === false && $c['alerta'] === false, 'hoy+16: no vence pronto');
$c = at_fin_sus_estado_calc(sus('2026-12-11'), $hoy);
ok($c['vence_pronto'] === true && $c['alerta'] === true, 'hoy+7 sin renovación automática: alerta roja');
$c = at_fin_sus_estado_calc(sus('2026-12-11', 'activa', 1), $hoy);
ok($c['vence_pronto'] === true && $c['alerta'] === false, 'hoy+7 con renovación automática: sin alerta');
$c = at_fin_sus_estado_calc(sus('2026-12-12'), $hoy);
ok($c['vence_pronto'] === true && $c['alerta'] === false, 'hoy+8 sin renovación automática: aún sin alerta');
$c = at_fin_sus_estado_calc(sus('2026-12-03'), $hoy);
ok($c['vence_pronto'] === false, 'fecha pasada (ayer) no cuenta como vence pronto');
$c = at_fin_sus_estado_calc(sus(''), $hoy);
ok($c['vence_pronto'] === false && $c['alerta'] === false, 'sin próxima fecha: no rompe ni cuenta');
$c = at_fin_sus_estado_calc(['estado' => 'activa'], $hoy);
ok($c['vence_pronto'] === false && $c['alerta'] === false, 'sin la clave de fecha: no rompe');
$c = at_fin_sus_estado_calc(sus('2026-02-30'), $hoy);
ok($c['vence_pronto'] === false, 'fecha inválida: no cuenta');
$c = at_fin_sus_estado_calc(sus('0000-00-00'), $hoy);
ok($c['vence_pronto'] === false, 'fecha cero de MySQL: no cuenta');
$c = at_fin_sus_estado_calc(sus('2026-12-05', 'caducada'), $hoy);
ok($c['vence_pronto'] === false && $c['alerta'] === false, 'caducada no vence pronto');
$c = at_fin_sus_estado_calc(sus('2026-12-05', 'cancelada'), $hoy);
ok($c['vence_pronto'] === false, 'cancelada no vence pronto');
$c = at_fin_sus_estado_calc(sus('2026-12-05', 'en_prueba'), $hoy);
ok($c['vence_pronto'] === true, 'en prueba sí es vigente');
$c = at_fin_sus_estado_calc(['estado' => 'activa', 'proxima_fecha' => '2026-12-05', 'servicio' => 'x', 'renovacion_auto' => '1'], $hoy);
ok($c['servicio'] === 'x' && $c['alerta'] === false, 'conserva los demás campos y acepta renovacion_auto como texto');

// M5: el cambio de hora de Chile no mueve los días (domingo 6-sep-2026 → 13-sep-2026 son 7 días)
$c = at_fin_sus_estado_calc(sus('2026-09-13'), '2026-09-06');
ok($c['vence_pronto'] === true && $c['alerta'] === true, 'cambio de hora: 7 días exactos siguen siendo alerta (sin auto)');
$c = at_fin_sus_estado_calc(sus('2026-09-14'), '2026-09-06');
ok($c['vence_pronto'] === true && $c['alerta'] === false, 'cambio de hora: 8 días ya no es alerta');
$c = at_fin_sus_estado_calc(sus('2026-09-21'), '2026-09-06');
ok($c['vence_pronto'] === true, 'cambio de hora: 15 días vence pronto');
$c = at_fin_sus_estado_calc(sus('2026-09-22'), '2026-09-06');
ok($c['vence_pronto'] === false, 'cambio de hora: 16 días no');
$c = at_fin_sus_estado_calc(sus('2027-04-10'), '2027-04-04');
ok($c['alerta'] === true, 'cambio de hora de abril (2027-04-04): 6 días es alerta');

// unir resumen + suscripciones
$res = at_fin_prov_resumen([mov('pago', '2026-12-01', 'ProvUno', 1000), mov('pago', '2026-12-01', 'Solo Pagos', 5000)], $hoy);
$susc = [
	['proveedor' => 'provuno ', 'estado' => 'activa', 'proxima_fecha' => '2026-12-06', 'renovacion_auto' => 0],
	['proveedor' => 'PROVUNO', 'estado' => 'cancelada', 'proxima_fecha' => '2026-12-06', 'renovacion_auto' => 0],
	['proveedor' => 'ProvUno', 'estado' => 'activa', 'proxima_fecha' => '2027-06-01', 'renovacion_auto' => 1],
	['proveedor' => 'Solo Suscripcion', 'estado' => 'en_prueba', 'proxima_fecha' => '2026-12-10', 'renovacion_auto' => 1],
];
$u = at_fin_prov_unir($res, $susc, $hoy);
$por = array_column($u, null, 'clave');
ok(count($u) === 3, 'unir: proveedores con pagos y proveedores solo con suscripciones');
ok($por['provuno']['vigentes'] === 2 && $por['provuno']['vencen_pronto'] === 1 && $por['provuno']['alertas'] === 1, 'unir: vigentes (sin canceladas), vencen pronto y alertas por proveedor');
ok($por['solo pagos']['vigentes'] === 0 && $por['solo pagos']['vencen_pronto'] === 0 && $por['solo pagos']['doce_clp'] === 5000, 'unir: proveedor sin suscripciones queda en cero');
ok($por['solo suscripcion']['doce_clp'] === 0 && $por['solo suscripcion']['pagos'] === 0 && $por['solo suscripcion']['nombre'] === 'Solo Suscripcion' && $por['solo suscripcion']['vigentes'] === 1, 'unir: proveedor solo con suscripciones aparece con pagos en cero');
ok($u[0]['clave'] === 'solo pagos' && $u[2]['clave'] === 'solo suscripcion', 'unir: orden por gasto de 12 meses descendente');
ok(at_fin_prov_unir([], [], $hoy) === [], 'unir: sin datos, vacío');

echo "$total pruebas, $fallas fallas\n";
exit($fallas ? 1 : 0);
