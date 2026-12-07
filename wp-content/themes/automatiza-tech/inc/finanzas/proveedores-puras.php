<?php
/** Finanzas AT, pestaña «Proveedores»: cálculos sin acceso a WordPress ni efectos externos. Depende de puras.php. */

/** Clave para agrupar un proveedor sin distinguir mayúsculas ni espacios sobrantes. */
function at_fin_prov_clave(string $proveedor): string {
	return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $proveedor)));
}

/** Primer día de la ventana de 12 meses ('Y-m-d') y último día del mes de `$hoy`: [desde, hasta]. */
function at_fin_prov_ventana(string $hoy): array {
	$mes = new DateTimeImmutable(substr($hoy, 0, 7) . '-01', new DateTimeZone('America/Santiago'));
	return [$mes->modify('-11 months')->format('Y-m-d'), $mes->modify('last day of this month')->format('Y-m-d')];
}

/** ¿El movimiento suma al gasto (pago o recarga) y cae en la ventana de 12 meses? */
function at_fin_prov_cuenta(array $m, string $desde, string $hasta): bool {
	$fecha = (string) ($m['fecha'] ?? '');
	return in_array($m['tipo'] ?? '', ['pago', 'recarga'], true) && $fecha >= $desde && $fecha <= $hasta;
}

/**
 * Resumen por proveedor de los últimos 12 meses (el mes de `$hoy` y los 11 anteriores), del mayor al menor gasto.
 * Solo suman pagos y recargas; un movimiento con el dólar pendiente no suma pesos y se cuenta en `pendientes`.
 * Cada fila: clave, nombre (el escrito con más frecuencia), mes_clp, doce_clp, pagos, pendientes y por_moneda (monto original).
 */
function at_fin_prov_resumen(array $movs, string $hoy): array {
	[$desde, $hasta] = at_fin_prov_ventana($hoy);
	$mes_actual = substr($hoy, 0, 7);
	$filas = [];
	foreach ($movs as $m) {
		if (!at_fin_prov_cuenta($m, $desde, $hasta)) { continue; }
		$nombre = trim((string) preg_replace('/\s+/u', ' ', (string) ($m['proveedor'] ?? '')));
		$clave = at_fin_prov_clave($nombre);
		if (!isset($filas[$clave])) {
			$filas[$clave] = ['clave' => $clave, 'nombre' => $nombre, 'mes_clp' => 0, 'doce_clp' => 0, 'pagos' => 0, 'pendientes' => 0, 'por_moneda' => [], '_nombres' => []];
		}
		$f = &$filas[$clave];
		$f['_nombres'][$nombre] = ($f['_nombres'][$nombre] ?? 0) + 1;
		$f['pagos']++;
		$moneda = (string) ($m['moneda'] ?? 'CLP');
		$f['por_moneda'][$moneda] = ($f['por_moneda'][$moneda] ?? 0.0) + (float) (at_fin_monto($m['monto'] ?? null) ?? 0.0);
		if (($m['tc_estado'] ?? '') === 'pendiente') {
			$f['pendientes']++;
		} else {
			$clp = (int) round((float) ($m['monto_clp'] ?? 0));
			$f['doce_clp'] += $clp;
			if (substr((string) $m['fecha'], 0, 7) === $mes_actual) { $f['mes_clp'] += $clp; }
		}
		unset($f);
	}
	foreach ($filas as &$f) {
		arsort($f['_nombres']);
		$f['nombre'] = (string) array_key_first($f['_nombres']);
		unset($f['_nombres']);
	}
	unset($f);
	$lista = array_values($filas);
	usort($lista, static fn(array $a, array $b): int => [$b['doce_clp'], $a['nombre']] <=> [$a['doce_clp'], $b['nombre']]);
	return $lista;
}

/** Gasto en pesos de 12 meses de un proveedor (por su clave) por dueño (`proyecto`; vacío = «Sin asignar»), del mayor al menor. */
function at_fin_prov_por_dueno(array $movs, string $clave, string $hoy): array {
	[$desde, $hasta] = at_fin_prov_ventana($hoy);
	$por_dueno = [];
	foreach ($movs as $m) {
		if (!at_fin_prov_cuenta($m, $desde, $hasta) || at_fin_prov_clave((string) ($m['proveedor'] ?? '')) !== $clave) { continue; }
		if (($m['tc_estado'] ?? '') === 'pendiente') { continue; }
		$dueno = trim((string) ($m['proyecto'] ?? '')) ?: 'Sin asignar';
		$por_dueno[$dueno] = ($por_dueno[$dueno] ?? 0) + (int) round((float) ($m['monto_clp'] ?? 0));
	}
	arsort($por_dueno);
	return $por_dueno;
}

/**
 * Agrega `vence_pronto` y `alerta` a una suscripción. Vence pronto: vigente (ni caducada ni cancelada) con `proxima_fecha`
 * válida entre hoy y hoy+15 días. Alerta: vence pronto en 7 días o menos y sin renovación automática.
 */
function at_fin_sus_estado_calc(array $sus, string $hoy): array {
	$sus['vence_pronto'] = false;
	$sus['alerta'] = false;
	$fecha = (string) ($sus['proxima_fecha'] ?? '');
	if (in_array($sus['estado'] ?? '', ['caducada', 'cancelada'], true) || !at_fin_fecha_valida($fecha) || !at_fin_fecha_valida($hoy)) { return $sus; }
	// En UTC los dos días: el cambio de hora de Chile no debe acortar ni alargar la diferencia.
	$utc = new DateTimeZone('UTC');
	$dias = (int) (new DateTimeImmutable($hoy, $utc))->diff(new DateTimeImmutable($fecha, $utc))->format('%r%a');
	if ($dias < 0 || $dias > 15) { return $sus; }
	$sus['vence_pronto'] = true;
	$sus['alerta'] = $dias <= 7 && (int) ($sus['renovacion_auto'] ?? 0) === 0;
	return $sus;
}

/**
 * Une el resumen de pagos con las suscripciones: a cada proveedor le suma `vigentes` (ni caducadas ni canceladas),
 * `vencen_pronto` y `alertas`. Un proveedor que solo tiene suscripciones aparece con los pagos en cero.
 */
function at_fin_prov_unir(array $resumen, array $suscripciones, string $hoy): array {
	$filas = [];
	foreach ($resumen as $r) { $filas[$r['clave']] = $r + ['vigentes' => 0, 'vencen_pronto' => 0, 'alertas' => 0]; }
	foreach ($suscripciones as $s) {
		$nombre = trim((string) preg_replace('/\s+/u', ' ', (string) ($s['proveedor'] ?? '')));
		$clave = at_fin_prov_clave($nombre);
		if ($clave === '') { continue; }
		if (!isset($filas[$clave])) {
			$filas[$clave] = ['clave' => $clave, 'nombre' => $nombre, 'mes_clp' => 0, 'doce_clp' => 0, 'pagos' => 0, 'pendientes' => 0, 'por_moneda' => [], 'vigentes' => 0, 'vencen_pronto' => 0, 'alertas' => 0];
		}
		if (in_array($s['estado'] ?? '', ['caducada', 'cancelada'], true)) { continue; }
		$c = at_fin_sus_estado_calc($s, $hoy);
		$filas[$clave]['vigentes']++;
		if ($c['vence_pronto']) { $filas[$clave]['vencen_pronto']++; }
		if ($c['alerta']) { $filas[$clave]['alertas']++; }
	}
	$lista = array_values($filas);
	usort($lista, static fn(array $a, array $b): int => [$b['doce_clp'], $a['nombre']] <=> [$a['doce_clp'], $b['nombre']]);
	return $lista;
}
