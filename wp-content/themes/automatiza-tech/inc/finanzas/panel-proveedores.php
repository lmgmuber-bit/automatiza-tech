<?php
/** Finanzas AT: pestaña «Proveedores» en wp-admin (resumen por proveedor y detalle). Solo lectura. */

if (!defined('ABSPATH')) exit;

/** Texto legible del estado de una suscripción. */
function at_fin_sus_estado_texto(string $estado): string {
	return ['activa' => 'Activa', 'vence_pronto' => 'Vence pronto', 'en_prueba' => 'En prueba', 'caducada' => 'Caducada', 'cancelada' => 'Cancelada'][$estado] ?? $estado;
}

/** Clave del proveedor pedido en `?proveedor=` ('' si no viene o no es texto); se escapa al dibujar, no aquí. */
function at_fin_panel_proveedor_pedido($valor): string {
	return is_string($valor) ? at_fin_prov_clave(at_fin_texto(wp_unslash($valor), 120)) : '';
}

/** Movimientos de la ventana de 12 meses (los dólares sin valor se reintentan al abrir, como en «Pagos por mes»). */
function at_fin_panel_prov_movimientos(string $hoy): array {
	if (!at_fin_registro_pendiente()) {
		try { at_fin_completar_pendientes(5); } catch (Throwable $e) { /* se ignora a propósito */ }
	}
	return at_fin_movimientos_desde(at_fin_prov_ventana($hoy)[0]);
}

/** Montos originales de un proveedor: «US$12,00 + $5.000». */
function at_fin_panel_por_moneda(array $por_moneda): string {
	$partes = [];
	foreach (['CLP', 'USD'] as $moneda) {
		if (isset($por_moneda[$moneda])) { $partes[] = at_fin_fmt_monto($por_moneda[$moneda], $moneda); }
	}
	return implode(' + ', $partes);
}

/** Pestaña «Proveedores»: lista, o el detalle si viene `?proveedor=`. */
function at_fin_panel_proveedores(): void {
	$pedido = isset($_GET['proveedor']) ? at_fin_panel_proveedor_pedido($_GET['proveedor']) : '';
	if (isset($_GET['proveedor']) && $pedido !== '') {
		at_fin_panel_proveedor_detalle($pedido);
		return;
	}
	$hoy = at_fin_hoy();
	$filas = at_fin_prov_unir(at_fin_prov_resumen(at_fin_panel_prov_movimientos($hoy), $hoy), at_fin_suscripciones(), $hoy);
	$mes = array_sum(array_column($filas, 'mes_clp'));
	$doce = array_sum(array_column($filas, 'doce_clp'));
	?>
	<div class="at-fin-tarjetas">
		<div class="at-fin-tarjeta"><div class="at-fin-etiqueta">Este mes (<?php echo esc_html(at_fin_mes_es(substr($hoy, 0, 7))); ?>)</div><div class="at-fin-cifra"><?php echo esc_html(at_fin_fmt_clp($mes)); ?></div></div>
		<div class="at-fin-tarjeta"><div class="at-fin-etiqueta">Últimos 12 meses</div><div class="at-fin-cifra"><?php echo esc_html(at_fin_fmt_clp($doce)); ?></div></div>
		<div class="at-fin-tarjeta"><div class="at-fin-etiqueta">Proveedores</div><div class="at-fin-cifra"><?php echo esc_html((string) count($filas)); ?></div></div>
	</div>
	<p class="at-fin-nota">Pagos y recargas de los últimos 12 meses (este mes y los 11 anteriores), agrupados por proveedor sin distinguir mayúsculas. Los pagos en dólares sin valor en pesos aparecen como «pendiente» y no suman todavía.</p>
	<?php if ($filas === []): ?>
	<p><strong>Sin datos:</strong> todavía no hay pagos ni suscripciones de proveedores. Se cargan por la API (<code>POST /finanzas/movimiento</code> y <code>POST /finanzas/suscripcion</code>).</p>
	<?php else: ?>
	<div class="at-fin-scroll"><table class="widefat striped at-fin-tabla-ancha">
		<thead><tr><th>Proveedor</th><th class="at-fin-der">Este mes</th><th class="at-fin-der">12 meses</th><th class="at-fin-der">Pagos</th><th class="at-fin-der">Suscripciones vigentes</th><th class="at-fin-der">Vencen pronto</th></tr></thead>
		<tbody>
		<?php foreach ($filas as $f): ?>
			<tr data-proveedor="<?php echo esc_attr($f['clave']); ?>">
				<td><?php if ($f['clave'] !== ''): ?><a href="<?php echo esc_url(at_fin_panel_url('proveedores', ['proveedor' => $f['clave']])); ?>"><strong><?php echo esc_html($f['nombre']); ?></strong></a> <small>Ver detalle</small><?php else: ?><?php echo esc_html('Sin proveedor'); ?><?php endif; ?></td>
				<td class="at-fin-der"><?php echo esc_html(at_fin_fmt_clp($f['mes_clp'])); ?></td>
				<td class="at-fin-der"><?php
					if ($f['doce_clp'] === 0 && $f['pendientes'] > 0) { echo '<span class="at-fin-pendiente">pendiente</span>'; }
					else { echo esc_html(at_fin_fmt_clp($f['doce_clp'])); if ($f['pendientes'] > 0) { echo ' <span class="at-fin-pendiente">+ ' . esc_html((string) $f['pendientes']) . ' pendiente' . ($f['pendientes'] === 1 ? '' : 's') . '</span>'; } }
					$orig = at_fin_panel_por_moneda($f['por_moneda']);
					if ($orig !== '') { echo '<div class="at-fin-nota">' . esc_html($orig) . '</div>'; }
				?></td>
				<td class="at-fin-der"><?php echo esc_html((string) $f['pagos']); ?></td>
				<td class="at-fin-der"><?php echo esc_html((string) $f['vigentes']); ?></td>
				<td class="at-fin-der<?php echo $f['alertas'] > 0 ? ' at-fin-negativo' : ''; ?>"><?php echo esc_html((string) $f['vencen_pronto']); ?><?php echo $f['alertas'] > 0 ? ' ⚠' : ''; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table></div>
	<?php endif;
}

/** Detalle de un proveedor (por su clave): tarjetas, suscripciones, gasto por dueño y pagos de 12 meses. */
function at_fin_panel_proveedor_detalle(string $clave): void {
	$hoy = at_fin_hoy();
	$movs = at_fin_panel_prov_movimientos($hoy);
	$mios = array_values(array_filter($movs, static fn(array $m): bool => at_fin_prov_clave((string) $m['proveedor']) === $clave));
	$suscripciones = at_fin_suscripciones($clave);
	$filas = at_fin_prov_unir(at_fin_prov_resumen($mios, $hoy), $suscripciones, $hoy);
	$volver = '<p><a href="' . esc_url(at_fin_panel_url('proveedores')) . '">← Todos los proveedores</a></p>';
	if ($filas === []) {
		echo $volver; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p><strong>Sin datos:</strong> no hay pagos en los últimos 12 meses ni suscripciones para «' . esc_html($clave) . '».</p>';
		return;
	}
	$f = $filas[0];
	$por_dueno = at_fin_prov_por_dueno($mios, $clave, $hoy);
	$ventana = at_fin_prov_ventana($hoy);
	echo $volver; // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<h2>' . esc_html($f['nombre']) . '</h2>';
	if ($f['alertas'] > 0) {
		echo '<div class="notice notice-error inline"><p>' . esc_html($f['alertas'] === 1 ? '1 suscripción vence en 7 días o menos y no se renueva sola.' : $f['alertas'] . ' suscripciones vencen en 7 días o menos y no se renuevan solas.') . ' Decide si la renuevas.</p></div>';
	}
	?>
	<div class="at-fin-tarjetas">
		<div class="at-fin-tarjeta"><div class="at-fin-etiqueta">Últimos 12 meses</div><div class="at-fin-cifra"><?php echo esc_html(at_fin_fmt_clp($f['doce_clp'])); ?></div><?php if ($f['pendientes'] > 0): ?><div class="at-fin-nota"><span class="at-fin-pendiente">+ <?php echo esc_html((string) $f['pendientes']); ?> pendiente<?php echo $f['pendientes'] === 1 ? '' : 's'; ?></span></div><?php endif; ?></div>
		<div class="at-fin-tarjeta"><div class="at-fin-etiqueta">Este mes</div><div class="at-fin-cifra"><?php echo esc_html(at_fin_fmt_clp($f['mes_clp'])); ?></div></div>
		<div class="at-fin-tarjeta"><div class="at-fin-etiqueta">Suscripciones vigentes</div><div class="at-fin-cifra"><?php echo esc_html((string) $f['vigentes']); ?></div></div>
		<div class="at-fin-tarjeta"><div class="at-fin-etiqueta">Vencen pronto (15 días)</div><div class="at-fin-cifra<?php echo $f['alertas'] > 0 ? ' at-fin-negativo' : ''; ?>"><?php echo esc_html((string) $f['vencen_pronto']); ?></div></div>
	</div>

	<h3>Suscripciones</h3>
	<?php if ($suscripciones === []): ?>
	<p class="at-fin-nota">Este proveedor no tiene suscripciones cargadas (se cargan con <code>POST /finanzas/suscripcion</code>).</p>
	<?php else: ?>
	<div class="at-fin-scroll"><table class="widefat striped at-fin-tabla-ancha">
		<thead><tr><th>Servicio</th><th>Recurso</th><th>Dueño</th><th class="at-fin-der">Renovación</th><th>Estado</th><th>Renueva sola</th><th>Próxima fecha</th><th>Decisión</th></tr></thead>
		<tbody>
		<?php foreach ($suscripciones as $s): $c = at_fin_sus_estado_calc($s, $hoy); $estado = (string) $s['estado']; ?>
			<tr<?php echo $c['alerta'] ? ' class="at-fin-negativo"' : ''; ?>>
				<td><?php echo esc_html((string) $s['servicio']); ?></td>
				<td><?php echo esc_html((string) $s['recurso']); ?></td>
				<td><?php echo esc_html((string) $s['dueno'] !== '' ? (string) $s['dueno'] : 'Sin asignar'); ?></td>
				<td class="at-fin-der"><?php echo $s['precio_renovacion'] === null ? '—' : esc_html(at_fin_fmt_monto($s['precio_renovacion'], (string) $s['moneda']) . ($s['periodo'] === 'desconocido' ? '' : ' / ' . ($s['periodo'] === 'anual' ? 'año' : 'mes'))); ?></td>
				<td><span class="at-fin-chip at-fin-chip-<?php echo esc_attr($estado); ?>"><?php echo esc_html(at_fin_sus_estado_texto($estado)); ?></span><?php echo $c['vence_pronto'] && $estado !== 'vence_pronto' ? ' <span class="at-fin-chip at-fin-chip-vence_pronto">Vence pronto</span>' : ''; ?></td>
				<td><?php echo (int) $s['renovacion_auto'] === 1 ? 'Sí' : 'No'; ?></td>
				<td style="white-space:nowrap"><?php echo $s['proxima_fecha'] && at_fin_fecha_valida((string) $s['proxima_fecha']) ? esc_html(at_fin_fecha_es((string) $s['proxima_fecha'])) : '—'; ?></td>
				<td><?php echo esc_html((string) $s['decision']); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table></div>
	<?php endif; ?>

	<h3>Gasto de 12 meses por dueño</h3>
	<?php if ($por_dueno === []): ?>
	<p class="at-fin-nota">Sin pagos con valor en pesos en los últimos 12 meses.</p>
	<?php else: ?>
	<div class="at-fin-scroll"><table class="widefat striped"><tbody>
		<?php foreach ($por_dueno as $dueno => $total): ?>
		<tr><td><?php echo esc_html((string) $dueno); ?></td><td class="at-fin-der"><?php echo esc_html(at_fin_fmt_clp($total)); ?></td></tr>
		<?php endforeach; ?>
	</tbody></table></div>
	<?php endif; ?>

	<h3>Pagos (<?php echo esc_html(at_fin_fecha_es($ventana[0]) . ' al ' . at_fin_fecha_es($hoy)); ?>)</h3>
	<?php $pagos = array_values(array_filter($mios, static fn(array $m): bool => in_array($m['tipo'], ['pago', 'recarga'], true) && $m['fecha'] >= $ventana[0] && $m['fecha'] <= $ventana[1])); ?>
	<?php if ($pagos === []): ?>
	<p class="at-fin-nota">Sin pagos en los últimos 12 meses.</p>
	<?php else: ?>
	<div class="at-fin-scroll"><table class="widefat striped at-fin-tabla-ancha">
		<thead><tr><th>Fecha</th><th>Descripción</th><th>Dueño</th><th class="at-fin-der">Monto</th><th class="at-fin-der">En pesos</th></tr></thead>
		<tbody>
		<?php foreach ($pagos as $m): ?>
			<tr>
				<td style="white-space:nowrap"><?php echo esc_html(at_fin_fecha_es((string) $m['fecha'])); ?></td>
				<td><?php echo esc_html((string) $m['descripcion']); ?></td>
				<td><?php echo esc_html((string) $m['proyecto'] !== '' ? (string) $m['proyecto'] : 'Sin asignar'); ?></td>
				<td class="at-fin-der"><?php echo esc_html(at_fin_fmt_monto($m['monto'], (string) $m['moneda'])); ?></td>
				<td class="at-fin-der"><?php echo $m['tc_estado'] === 'pendiente' ? '<span class="at-fin-pendiente">pendiente</span>' : esc_html(at_fin_fmt_clp($m['monto_clp'])); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table></div>
	<?php endif;
}
