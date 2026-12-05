<?php
/**
 * MAXTECH admin: panorama de todo el sistema para Luis, guardado como instantánea diaria.
 * Solo lectura. Nunca entra un secreto (tokens, credenciales, claves): solo datos de negocio.
 * Lo regenera n8n cada día (REST con X-AT-Secret) o el botón «Actualizar contexto»; si la instantánea
 * es vieja (más de 26 h) o no existe, se regenera en la consulta.
 */
if (!defined('ABSPATH')) {
	exit;
}
if (!function_exists('at_mx_seguro') || !function_exists('at_mx_texto') || !function_exists('at_mx_cliente_planes')) {
	return; // falta un archivo del módulo (subida parcial): MAXTECH admin no se activa
}

const AT_MX_SNAPSHOT_OPCION = 'at_mx_snapshot';
const AT_MX_SNAPSHOT_HORAS = 26;

function at_mx_tabla_existe(string $tabla): bool {
	global $wpdb;
	return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($tabla))) === $tabla;
}

function at_mx_hoy(): string {
	return (new DateTimeImmutable('now', new DateTimeZone('America/Santiago')))->format('Y-m-d');
}

/** Planes enviados (vigentes) por cliente del CRM, con hitos y su estado. [crm_id => plan resumido]. */
function at_mx_admin_planes(): array {
	global $wpdb;
	if (!function_exists('at_pt_tabla') || !at_mx_tabla_existe(at_pt_tabla())) {
		return [];
	}
	$filas = (array) $wpdb->get_results(
		"SELECT p.*, COALESCE(t.crm_cliente_id, p.crm_cliente_id) AS crm_efectivo FROM " . at_pt_tabla() . " p
		 LEFT JOIN {$wpdb->prefix}automatiza_tech_clients t ON t.id = p.tech_id WHERE p.estado = 'enviado' ORDER BY p.id DESC LIMIT 100"
	);
	$hoy = at_mx_hoy();
	$salida = [];
	foreach ($filas as $f) {
		$crm = (int) $f->crm_efectivo;
		if ($crm <= 0 || isset($salida[$crm])) {
			continue; // el más nuevo por cliente
		}
		$plan = at_mx_cliente_planes([$f])[0] ?? null;
		if (!$plan) {
			continue;
		}
		$plan['atrasados'] = [];
		foreach ($plan['hitos'] as $h) {
			if ($h['fecha'] !== '' && $h['fecha'] < $hoy && $h['estado'] !== 'listo') {
				$plan['atrasados'][] = $h;
			}
		}
		$salida[$crm] = $plan;
	}
	return $salida;
}

function at_mx_admin_clientes(array $planes): array {
	global $wpdb;
	$t = $wpdb->prefix . 'crm_clientes';
	$por_tipo = (array) $wpdb->get_results("SELECT tipo, estado, COUNT(*) AS n FROM {$t} GROUP BY tipo, estado ORDER BY tipo, estado", ARRAY_A);
	$lista = [];
	foreach ((array) $wpdb->get_results("SELECT id, nombre, empresa, rubro, tipo, estado FROM {$t} WHERE tipo = 'cliente' ORDER BY id DESC LIMIT 80", ARRAY_A) as $c) {
		$p = $planes[(int) $c['id']] ?? null;
		$lista[] = [
			'nombre' => at_mx_limpiar_texto($c['nombre'], 120), 'empresa' => at_mx_limpiar_texto($c['empresa'], 120), 'rubro' => at_mx_limpiar_texto($c['rubro'], 80),
			'estado' => (string) $c['estado'], 'plan' => $p ? $p['proyecto'] . ($p['fecha_inicio'] !== '' ? ' (desde ' . $p['fecha_inicio'] . ')' : '') : '',
		];
	}
	return ['por_tipo_estado' => $por_tipo, 'clientes' => $lista];
}

function at_mx_admin_propuestas(): array {
	global $wpdb;
	$filas = (array) $wpdb->get_results(
		"SELECT client_name, company_name, status, created_at FROM {$wpdb->prefix}automatiza_propuestas WHERE status IN ('sent','evaluando') ORDER BY created_at DESC LIMIT 40",
		ARRAY_A
	);
	$hoy = new DateTimeImmutable(at_mx_hoy());
	foreach ($filas as &$f) {
		$f['cliente'] = at_mx_limpiar_texto(trim($f['client_name'] . ' ' . ($f['company_name'] !== '' ? '(' . $f['company_name'] . ')' : '')), 160);
		$f['fecha'] = substr((string) $f['created_at'], 0, 10);
		$f['dias'] = (int) $hoy->diff(new DateTimeImmutable($f['fecha']))->days;
		unset($f['client_name'], $f['company_name'], $f['created_at']);
	}
	return $filas;
}

function at_mx_admin_agenda(): array {
	global $wpdb;
	$desde = at_mx_hoy();
	$hasta = (new DateTimeImmutable($desde))->modify('+14 days')->format('Y-m-d');
	$filas = (array) $wpdb->get_results($wpdb->prepare(
		"SELECT meeting_date, meeting_time, client_name, company_name, meeting_subject, status FROM {$wpdb->prefix}automatiza_followup_meetings
		 WHERE meeting_date BETWEEN %s AND %s AND status NOT IN ('cancelled','canceled','cancelada') ORDER BY meeting_date, meeting_time LIMIT 60",
		$desde, $hasta
	), ARRAY_A);
	$salida = [];
	foreach ($filas as $f) {
		$salida[] = ['fecha' => $f['meeting_date'], 'hora' => substr((string) $f['meeting_time'], 0, 5), 'con' => at_mx_limpiar_texto(trim($f['client_name'] . ' ' . $f['company_name']), 120), 'asunto' => at_mx_limpiar_texto($f['meeting_subject'], 120), 'estado' => $f['status']];
	}
	return $salida;
}

function at_mx_admin_entregables(): array {
	global $wpdb;
	if (!function_exists('at_en_tablas')) {
		return [];
	}
	$t = at_en_tablas();
	if (!at_mx_tabla_existe($t['n']) || !at_mx_tabla_existe($t['e'])) {
		return [];
	}
	return (array) $wpdb->get_results(
		"SELECT c.nombre AS cliente, COUNT(*) AS notas_sin_responder FROM {$t['n']} n JOIN {$t['e']} e ON e.id = n.entregable_id
		 LEFT JOIN {$wpdb->prefix}crm_clientes c ON c.id = e.crm_id WHERE n.autor = 'cliente' AND n.respondida = 0 GROUP BY e.crm_id, c.nombre ORDER BY notas_sin_responder DESC LIMIT 30",
		ARRAY_A
	);
}

function at_mx_admin_finanzas(): array {
	global $wpdb;
	$salida = ['mes' => '', 'total_clp' => null, 'por_proveedor' => [], 'por_categoria' => [], 'pendientes_tc' => 0, 'vencen' => []];
	if (function_exists('at_fin_movimientos_mes') && function_exists('at_fin_resumen_mes') && at_mx_tabla_existe($wpdb->prefix . 'at_fin_movimientos')) {
		$mes = substr(at_mx_hoy(), 0, 7);
		$r = at_fin_resumen_mes(at_fin_movimientos_mes($mes));
		arsort($r['por_proveedor']);
		arsort($r['por_categoria']);
		$salida = ['mes' => $mes, 'total_clp' => (int) $r['total_clp'], 'por_proveedor' => array_slice($r['por_proveedor'], 0, 15, true), 'por_categoria' => array_slice($r['por_categoria'], 0, 15, true), 'pendientes_tc' => (int) $r['pendientes'], 'vencen' => []];
	}
	if (at_mx_tabla_existe($wpdb->prefix . 'at_fin_suscripciones')) {
		$desde = at_mx_hoy();
		$hasta = (new DateTimeImmutable($desde))->modify('+15 days')->format('Y-m-d');
		$salida['vencen'] = (array) $wpdb->get_results($wpdb->prepare(
			"SELECT proveedor, servicio, recurso, precio_renovacion, moneda, proxima_fecha, renovacion_auto FROM {$wpdb->prefix}at_fin_suscripciones
			 WHERE proxima_fecha BETWEEN %s AND %s AND LOWER(estado) NOT IN ('cancelada','cancelado','cancelled') ORDER BY proxima_fecha LIMIT 30",
			$desde, $hasta
		), ARRAY_A);
	}
	return $salida;
}

function at_mx_admin_rastro(): array {
	global $wpdb;
	if (!at_mx_tabla_existe($wpdb->prefix . 'at_prospectos')) {
		return [];
	}
	return (array) $wpdb->get_results("SELECT estado, COUNT(*) AS n FROM {$wpdb->prefix}at_prospectos GROUP BY estado ORDER BY n DESC", ARRAY_A);
}

function at_mx_admin_resenas(): array {
	global $wpdb;
	$t = $wpdb->prefix . 'at_resenas';
	if (!at_mx_tabla_existe($t)) {
		return [];
	}
	return [
		'abiertas' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE abierto = 1"),
		'con_envio_fallido' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE abierto = 1 AND datos LIKE '%\"estado\":\"fallido\"%'"),
	];
}

/** Todo el sistema, por secciones. Cada una falla por separado (una fuente caída no tumba el panorama). */
function at_mx_datos_admin(): array {
	$planes = at_mx_seguro('at_mx_admin_planes');
	return [
		'clientes'   => at_mx_seguro(static fn() => at_mx_admin_clientes($planes)),
		'propuestas' => at_mx_seguro('at_mx_admin_propuestas'),
		'agenda'     => at_mx_seguro('at_mx_admin_agenda'),
		'planes'     => $planes,
		'entregables' => at_mx_seguro('at_mx_admin_entregables'),
		'finanzas'   => at_mx_seguro('at_mx_admin_finanzas'),
		'rastro'     => at_mx_seguro('at_mx_admin_rastro'),
		'resenas'    => at_mx_seguro('at_mx_admin_resenas'),
	];
}

/** Los datos del admin como secciones de texto con prioridad (lo vigente primero). */
function at_mx_secciones_admin(array $d): array {
	$clientes = [];
	foreach ((array) ($d['clientes']['por_tipo_estado'] ?? []) as $f) {
		$clientes[] = '- ' . $f['tipo'] . ' / ' . $f['estado'] . ': ' . $f['n'];
	}
	$lista = at_mx_lineas((array) ($d['clientes']['clientes'] ?? []), ['nombre' => 'Cliente', 'empresa' => 'empresa', 'rubro' => 'rubro', 'estado' => 'estado', 'plan' => 'plan vigente']);
	$planes = [];
	foreach ((array) ($d['planes'] ?? []) as $crm => $p) {
		if (!$p['atrasados']) { continue; }
		foreach ($p['atrasados'] as $h) {
			$planes[] = '- ' . $p['proyecto'] . ': hito atrasado «' . $h['nombre'] . '» (' . $h['fecha'] . ')';
		}
	}
	$fin = (array) ($d['finanzas'] ?? []);
	$finanzas = [];
	if (($fin['total_clp'] ?? null) !== null) {
		$finanzas[] = 'Gasto de ' . $fin['mes'] . ': $' . number_format((int) $fin['total_clp'], 0, ',', '.') . ' CLP';
		foreach ((array) $fin['por_proveedor'] as $prov => $monto) { $finanzas[] = '- ' . $prov . ': $' . number_format((int) $monto, 0, ',', '.'); }
		if (!empty($fin['pendientes_tc'])) { $finanzas[] = 'Movimientos con tipo de cambio pendiente: ' . $fin['pendientes_tc']; }
	}
	foreach ((array) ($fin['vencen'] ?? []) as $s) {
		$finanzas[] = '- Vence ' . $s['proxima_fecha'] . ': ' . $s['proveedor'] . ' ' . $s['servicio'] . ($s['recurso'] !== '' ? ' (' . $s['recurso'] . ')' : '') . ' ' . $s['precio_renovacion'] . ' ' . $s['moneda'];
	}
	$rastro = [];
	foreach ((array) ($d['rastro'] ?? []) as $f) { $rastro[] = '- ' . $f['estado'] . ': ' . $f['n']; }
	$resenas = [];
	if (!empty($d['resenas'])) { $resenas[] = 'Reseñas abiertas: ' . $d['resenas']['abiertas'] . '; con envío fallido: ' . $d['resenas']['con_envio_fallido']; }
	return [
		['titulo' => 'AGENDA DE LOS PRÓXIMOS 14 DÍAS', 'prioridad' => 1, 'texto' => at_mx_lineas((array) ($d['agenda'] ?? []), ['fecha' => 'Fecha', 'hora' => 'hora', 'con' => 'con', 'asunto' => 'asunto', 'estado' => 'estado'])],
		['titulo' => 'ALERTAS: HITOS ATRASADOS', 'prioridad' => 2, 'texto' => implode("\n", $planes)],
		['titulo' => 'ENTREGABLES CON NOTAS DEL CLIENTE SIN RESPONDER', 'prioridad' => 3, 'texto' => at_mx_lineas((array) ($d['entregables'] ?? []), ['cliente' => 'Cliente', 'notas_sin_responder' => 'notas sin responder'])],
		['titulo' => 'PROPUESTAS PENDIENTES DE RESPUESTA', 'prioridad' => 4, 'texto' => at_mx_lineas((array) ($d['propuestas'] ?? []), ['cliente' => 'Cliente', 'status' => 'estado', 'fecha' => 'enviada', 'dias' => 'días esperando'])],
		['titulo' => 'CLIENTES Y SU PLAN VIGENTE', 'prioridad' => 5, 'texto' => implode("\n", $clientes) . ($lista !== '' ? "\n" . $lista : '')],
		['titulo' => 'FINANZAS DE AUTOMATIZATECH', 'prioridad' => 6, 'texto' => implode("\n", $finanzas)],
		['titulo' => 'RASTRO (PROSPECCIÓN) POR ESTADO', 'prioridad' => 7, 'texto' => implode("\n", $rastro)],
		['titulo' => 'RESEÑAS', 'prioridad' => 8, 'texto' => implode("\n", $resenas)],
	];
}

/** Regenera la instantánea y la guarda (opción sin autoload). ['fecha', 'caracteres', 'recortado']. */
function at_mx_snapshot_regenerar(): array {
	$r = at_mx_texto(at_mx_secciones_admin(at_mx_datos_admin()), AT_MX_TOPE);
	// Corchetes de cualquier texto de terceros fuera: no pueden imitar las marcas de acción de ARIA.
	$r['texto'] = strtr($r['texto'], ['[' => '(', ']' => ')']);
	$snap = ['ts' => time(), 'fecha' => current_time('Y-m-d H:i'), 'texto' => $r['texto'], 'caracteres' => mb_strlen($r['texto']), 'recortado' => $r['recortado']];
	update_option(AT_MX_SNAPSHOT_OPCION, $snap, false);
	return ['fecha' => $snap['fecha'], 'caracteres' => $snap['caracteres'], 'recortado' => $snap['recortado']];
}

/** La instantánea vigente; si falta o tiene más de 26 h la regenera ('regenerada' => true). */
function at_mx_snapshot(): array {
	$s = get_option(AT_MX_SNAPSHOT_OPCION, null);
	$regenerada = false;
	if (!is_array($s) || empty($s['texto']) || (time() - (int) ($s['ts'] ?? 0)) > AT_MX_SNAPSHOT_HORAS * 3600) {
		at_mx_snapshot_regenerar();
		$s = get_option(AT_MX_SNAPSHOT_OPCION, []);
		$regenerada = true;
	}
	return ['fecha' => (string) ($s['fecha'] ?? ''), 'texto' => (string) ($s['texto'] ?? ''), 'caracteres' => (int) ($s['caracteres'] ?? 0), 'recortado' => (array) ($s['recortado'] ?? []), 'regenerada' => $regenerada];
}

/** Clave del servicio (X-AT-Secret). Siempre 401, nunca 403, para quien no la trae. */
function at_mx_rest_auth(WP_REST_Request $r) {
	$cabecera = $r->get_header('x-at-secret');
	if (defined('AT_REST_SECRET') && AT_REST_SECRET !== '' && is_string($cabecera) && hash_equals(AT_REST_SECRET, $cabecera)) {
		return true;
	}
	return new WP_Error('rest_forbidden', 'No autorizado.', ['status' => 401]);
}

function at_mx_rest_regenerar(WP_REST_Request $r): WP_REST_Response {
	$res = at_mx_snapshot_regenerar();
	return new WP_REST_Response(['ok' => true, 'fecha' => $res['fecha'], 'caracteres' => $res['caracteres'], 'recortado' => $res['recortado']], 200);
}

add_action('rest_api_init', static function (): void {
	register_rest_route('automatiza-tech/v1', '/maxtech/contexto/regenerar', ['methods' => 'POST', 'permission_callback' => 'at_mx_rest_auth', 'callback' => 'at_mx_rest_regenerar']);
});
