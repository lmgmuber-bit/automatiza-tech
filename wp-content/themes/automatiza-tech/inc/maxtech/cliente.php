<?php
/**
 * MAXTECH cliente: lectores por fuente con LISTA BLANCA de campos.
 * Identidad: siempre por el puente crm_clientes.id -> fichas operativas -> contratos/planes. El correo
 * solo sirve de respaldo y solo si identifica a un único cliente del CRM (normalizado). Solo lectura.
 * Nunca entra: notas internas, eventos internos, metadata, credenciales, precios internos, tokens,
 * códigos o URLs firmadas, transcripciones, prompts, datos de otros clientes, Rastro, Finanzas, reseñas.
 */
if (!defined('ABSPATH')) {
	exit;
}

/** Texto libre apto para el contexto: sin etiquetas, sin enlaces (pueden venir firmados), sin corchetes, en una línea y con tope. */
function at_mx_limpiar_texto($t, int $max = 400): string {
	$t = wp_strip_all_tags((string) $t);
	$t = preg_replace('#https?://\S+#i', '(enlace)', $t);
	// Corchetes fuera: un nombre o asunto escrito por un tercero no puede armar una orden tipo [AGENDAR_SEGUIMIENTO] (H6).
	$t = strtr((string) $t, ['[' => '(', ']' => ')']);
	$t = trim(preg_replace('/\s+/u', ' ', (string) $t));
	return mb_strlen($t) > $max ? rtrim(mb_substr($t, 0, $max - 1)) . '…' : $t;
}

/** Corre un lector; si falla, esa sección queda vacía y las demás siguen. */
function at_mx_seguro(callable $f): array {
	try {
		$r = $f();
		return is_array($r) ? $r : [];
	} catch (\Throwable $e) {
		error_log('at_mx: un lector falló (' . get_class($e) . ')');
		return [];
	}
}

/** Correo del cliente solo si ese correo (normalizado) identifica a UN único cliente del CRM; si no, ''. */
function at_mx_email_unico(int $crm_id): string {
	global $wpdb;
	$email = (string) $wpdb->get_var($wpdb->prepare("SELECT LOWER(TRIM(email)) FROM {$wpdb->prefix}crm_clientes WHERE id = %d", $crm_id));
	if ($email === '' || strpos($email, '@') === false) {
		return '';
	}
	$n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}crm_clientes WHERE LOWER(TRIM(email)) = %s", $email));
	return $n === 1 ? $email : '';
}

/** Texto comparable: sin tildes, minúsculas, solo letras y números separados por un espacio. */
function at_mx_norm_nombre($t): string {
	$t = strtolower(remove_accents(wp_strip_all_tags((string) $t)));
	return trim(preg_replace('/[^a-z0-9]+/', ' ', $t));
}

/** ¿Dos nombres (de persona o de empresa) son el mismo? Igualdad normalizada, o uno contenido en el otro si el corto tiene 6+ letras o 2+ palabras. */
function at_mx_nombre_calza($a, $b): bool {
	$a = at_mx_norm_nombre($a);
	$b = at_mx_norm_nombre($b);
	if ($a === '' || $b === '') {
		return false;
	}
	if ($a === $b) {
		return true;
	}
	[$corto, $largo] = strlen($a) <= strlen($b) ? [$a, $b] : [$b, $a];
	if (strlen($corto) < 6 && substr_count($corto, ' ') < 1) {
		return false;
	}
	return preg_match('/(^| )' . preg_quote($corto, '/') . '( |$)/', $largo) === 1;
}

/** Nombre y empresa del cliente del CRM (sin recortar), para cotejar datos que solo se encuentran por correo (H5). */
function at_mx_identidad(int $crm_id): array {
	global $wpdb;
	$f = $wpdb->get_row($wpdb->prepare("SELECT nombre, empresa FROM {$wpdb->prefix}crm_clientes WHERE id = %d", $crm_id), ARRAY_A);
	return $f ?: ['nombre' => '', 'empresa' => ''];
}

/** Un registro hallado solo por correo cuenta si su nombre o su empresa calzan con el cliente. */
function at_mx_calza_cliente(array $ident, $nombre, $empresa = ''): bool {
	return at_mx_nombre_calza($nombre, $ident['nombre']) || at_mx_nombre_calza($nombre, $ident['empresa']) || ($empresa !== '' && (at_mx_nombre_calza($empresa, $ident['empresa']) || at_mx_nombre_calza($empresa, $ident['nombre'])));
}

/** Ids de las fichas operativas enlazadas a un cliente del CRM. */
function at_mx_fichas_ids(int $crm_id): array {
	if (function_exists('at_cc_techs_de_crm')) {
		$filas = at_cc_techs_de_crm($crm_id);
	} else {
		global $wpdb;
		$filas = (array) $wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}automatiza_tech_clients WHERE crm_cliente_id = %d", $crm_id));
	}
	return array_values(array_filter(array_map(static fn($t) => (int) $t->id, $filas)));
}

/** «%s,%s,%s» para un IN() de textos. */
function at_mx_in_s(array $valores): string {
	return implode(',', array_fill(0, count($valores), '%s'));
}

/** «%d,%d,%d» para un IN() seguro. */
function at_mx_in(array $ids): string {
	return implode(',', array_fill(0, count($ids), '%d'));
}

/** Contratos del cliente (por sus fichas operativas). Interno: incluye id y proposal_id para enlazar; la salida pública los quita. */
function at_mx_contratos_crudos(array $fichas): array {
	if (!$fichas) {
		return [];
	}
	global $wpdb;
	return (array) $wpdb->get_results($wpdb->prepare(
		"SELECT id, proposal_id, type, status, contract_number, signed_at, monthly_amount, currency, starts_at, ends_at
		 FROM {$wpdb->prefix}automatiza_contracts
		 WHERE client_id IN (" . at_mx_in($fichas) . ") AND status NOT IN ('draft','at_pending','at_signed') ORDER BY id DESC",
		...$fichas
	), ARRAY_A);
}

/** Planes de trabajo ya ENVIADOS al cliente (los borradores son trabajo interno de AT). */
function at_mx_planes_crudos(int $crm_id): array {
	if (!function_exists('at_pt_planes_de_crm')) {
		return [];
	}
	return array_values(array_filter(at_pt_planes_de_crm($crm_id), static fn($p) => (string) $p->estado === 'enviado'));
}

function at_mx_cliente_ficha(int $crm_id): array {
	global $wpdb;
	$f = $wpdb->get_row($wpdb->prepare("SELECT nombre, empresa, rubro, tipo, estado FROM {$wpdb->prefix}crm_clientes WHERE id = %d", $crm_id), ARRAY_A);
	return $f ? array_map(static fn($v) => at_mx_limpiar_texto($v, 200), $f) : [];
}

function at_mx_cliente_proyectos(int $crm_id): array {
	global $wpdb;
	$filas = (array) $wpdb->get_results($wpdb->prepare(
		"SELECT nombre, descripcion, estado, tipo_servicio, fecha_inicio, fecha_entrega FROM {$wpdb->prefix}crm_proyectos WHERE cliente_id = %d ORDER BY created_at DESC LIMIT 20",
		$crm_id
	), ARRAY_A);
	foreach ($filas as &$f) {
		$f['nombre'] = at_mx_limpiar_texto($f['nombre'], 200);
		$f['descripcion'] = at_mx_limpiar_texto($f['descripcion'], 500);
	}
	return $filas;
}

/**
 * LISTA BLANCA de tipo_evento que el cliente puede ver en su historial (los mismos que muestra la línea de tiempo pública
 * de su ficha). Las notas que Luis escribe en la ficha ('nota') son para ese cliente y SÍ salen (cada una solo en su propia
 * ficha). Todo lo demás —tipos internos del cierre, retomar_*, tipos nuevos o desconocidos— queda fuera.
 */
function at_mx_tipos_historial_cliente(): array {
	return ['nota', 'conversion', 'proyecto_creado', 'proyecto_update', 'reunion', 'email_bienvenida', 'entregable_version', 'entregable_respuesta', 'entregable_nota', 'email', 'whatsapp', 'hito_cierre_publicado', 'hito_cierre_correo', 'hito_cierre_whatsapp'];
}

/**
 * Quita de la descripción de una reunión agendada el bloque «- Notas:» y todo lo que sigue (son internas: el formulario
 * de agendar dice «solo visible internamente»). Sin ese bloque, devuelve la descripción igual (con espacios finales recortados).
 */
function at_mx_sin_notas_reunion(string $descripcion): string {
	$limpia = preg_replace('/^[ 	]*(?:-[ 	]*)?Notas[ 	]*:.*\z/imsu', '', $descripcion);
	return rtrim($limpia === null ? $descripcion : $limpia);
}

function at_mx_cliente_historial(int $crm_id): array {
	global $wpdb;
	$publicos = at_mx_tipos_historial_cliente();
	$filas = (array) $wpdb->get_results($wpdb->prepare(
		"SELECT tipo_evento, titulo, created_at FROM {$wpdb->prefix}crm_historial WHERE cliente_id = %d AND tipo_evento IN (" . at_mx_in_s($publicos) . ') ORDER BY created_at DESC, id DESC LIMIT 15',
		$crm_id, ...$publicos
	), ARRAY_A);
	$salida = [];
	foreach ($filas as $f) {
		$salida[] = ['fecha' => (string) $f['created_at'], 'titulo' => at_mx_limpiar_texto($f['titulo'], 200)];
	}
	return $salida;
}

function at_mx_cliente_propuestas(int $crm_id, array $contratos, array $planes): array {
	global $wpdb;
	$ids = [];
	foreach ($contratos as $c) {
		if ((int) ($c['proposal_id'] ?? 0) > 0) { $ids[] = (int) $c['proposal_id']; }
	}
	foreach ($planes as $p) {
		if ((int) ($p->propuesta_id ?? 0) > 0) { $ids[] = (int) $p->propuesta_id; }
	}
	$ids = array_values(array_unique($ids));
	$email = at_mx_email_unico($crm_id);
	$donde = [];
	$args = [];
	if ($ids) { $donde[] = 'id IN (' . at_mx_in($ids) . ')'; array_push($args, ...$ids); }
	if ($email !== '') { $donde[] = 'LOWER(TRIM(client_email)) = %s'; $args[] = $email; }
	if (!$donde) {
		return [];
	}
	// Solo lo que el cliente ya tiene en sus manos: ni borradores ni propuestas en preparación.
	$filas = (array) $wpdb->get_results($wpdb->prepare(
		"SELECT id, created_at, status, gamma_prompt_text, client_name, company_name FROM {$wpdb->prefix}automatiza_propuestas
		 WHERE (" . implode(' OR ', $donde) . ") AND status IN ('sent','evaluando','aceptada','rechazada','contracted') ORDER BY id DESC LIMIT 40",
		...$args
	), ARRAY_A);
	$salida = [];
	$ident = at_mx_identidad($crm_id);
	foreach ($filas as $f) {
		// Las vinculadas por contrato o plan se muestran siempre; las halladas solo por correo, solo si nombre o empresa calzan.
		if (!in_array((int) $f['id'], $ids, true) && !at_mx_calza_cliente($ident, $f['client_name'], (string) $f['company_name'])) {
			continue;
		}
		$d = function_exists('at_cc_json_de_payload') ? at_cc_json_de_payload((string) $f['gamma_prompt_text']) : json_decode((string) $f['gamma_prompt_text'], true);
		$d = is_array($d) ? $d : [];
		$precios = [];
		foreach ((array) ($d['pricing_rows'] ?? []) as $r) {
			if (is_array($r) && trim((string) ($r['service'] ?? '')) !== '') {
				$precios[] = ['servicio' => at_mx_limpiar_texto($r['service'], 160), 'precio' => at_mx_limpiar_texto($r['price_label'] ?? '', 60)];
			}
		}
		$salida[] = [
			'fecha'         => substr((string) $f['created_at'], 0, 10),
			'status'        => (string) $f['status'],
			'solution_text' => at_mx_limpiar_texto($d['solution_text'] ?? '', 1500),
			'pricing_rows'  => array_slice($precios, 0, 15),
		];
	}
	return array_slice($salida, 0, 10);
}

function at_mx_cliente_contratos(array $contratos): array {
	$salida = [];
	foreach ($contratos as $c) {
		$salida[] = array_intersect_key($c, array_flip(['type', 'status', 'contract_number', 'signed_at', 'monthly_amount', 'currency', 'starts_at', 'ends_at']));
	}
	return $salida;
}

function at_mx_cliente_planes(array $planes): array {
	$salida = [];
	foreach (array_slice($planes, 0, 3) as $fila) {
		$plan = function_exists('at_pt_payload') ? at_pt_payload($fila) : (array) json_decode((string) $fila->payload, true);
		$avance = function_exists('at_av_leer') ? at_av_leer($fila) : [];
		$estados = [];
		if (function_exists('at_av_estado_bloques') && $avance) {
			foreach (at_av_estado_bloques($plan, $avance) as $b) {
				$estados[(string) $b['nombre']] = (string) $b['estado'];
			}
		}
		$bloques_plan = function_exists('at_av_bloques_plan') ? at_av_bloques_plan($plan) : [];
		$hitos = [];
		foreach ((array) ($plan['hitos'] ?? []) as $h) {
			if (!is_array($h)) { continue; }
			$bloque = function_exists('at_av_bloque_del_plan') ? at_av_bloque_del_plan($bloques_plan, $h['despues_de'] ?? '') : '';
			$hitos[] = ['nombre' => at_mx_limpiar_texto($h['nombre'] ?? '', 160), 'fecha' => (string) ($h['fecha'] ?? ''), 'estado' => $estados[$bloque] ?? 'por_venir'];
		}
		$necesitamos = [];
		foreach ((array) ($avance['necesitamos'] ?? []) as $n) {
			if (is_array($n) && trim((string) ($n['texto'] ?? '')) !== '') {
				$necesitamos[] = ['texto' => at_mx_limpiar_texto($n['texto'], 200), 'estado' => ($n['estado'] ?? '') === 'resuelto' ? 'resuelto' : 'abierto'];
			}
		}
		if (!$necesitamos) {
			foreach ((array) ($plan['necesitamos_de_ti'] ?? []) as $t) {
				if (is_string($t) && trim($t) !== '') {
					$necesitamos[] = ['texto' => at_mx_limpiar_texto($t, 200), 'estado' => 'abierto'];
				}
			}
		}
		$alcance = ['fase1' => [], 'mensual' => []];
		foreach (['fase1', 'mensual'] as $k) {
			foreach ((array) ($avance['alcance'][$k] ?? []) as $t) {
				if (is_string($t)) { $alcance[$k][] = at_mx_limpiar_texto($t, 200); }
			}
		}
		$salida[] = [
			'proyecto'     => at_mx_limpiar_texto($plan['proyecto'] ?? '', 160),
			'estado'       => (string) $fila->estado,
			'fecha_inicio' => (string) ($fila->fecha_inicio ?? ''),
			'hitos'        => array_slice($hitos, 0, 12),
			'necesitamos'  => array_slice($necesitamos, 0, 12),
			'alcance'      => $alcance,
		];
	}
	return $salida;
}

function at_mx_cliente_entregables(int $crm_id): array {
	if (!function_exists('at_en_de_crm')) {
		return [];
	}
	$salida = [];
	foreach (array_slice(at_en_de_crm($crm_id), 0, 10) as $e) {
		if ((int) ($e->en_id ?? 0) <= 0) {
			continue; // la ficha del entregable existe pero el módulo de versiones no está activado
		}
		$versiones = [];
		foreach (at_en_versiones_enviadas((int) $e->en_id) as $v) {
			$versiones[] = ['numero' => (int) $v->numero, 'fecha' => (string) ($v->enviado_correo_at ?: $v->enviado_whatsapp_at), 'mensaje' => at_mx_limpiar_texto($v->mensaje, 400)];
		}
		$notas = [];
		foreach (array_slice(at_en_notas((int) $e->en_id), -15) as $n) {
			$notas[] = ['autor' => $n->autor === 'at' ? 'at' : 'cliente', 'fecha' => (string) $n->creado_at, 'texto' => at_mx_limpiar_texto($n->texto, 500)];
		}
		$salida[] = ['titulo' => at_mx_limpiar_texto($e->title, 200), 'estado' => (string) $e->en_estado, 'versiones' => $versiones, 'notas' => $notas];
	}
	return $salida;
}

function at_mx_cliente_reuniones(int $crm_id, array $contratos, array $propuestas_ids): array {
	global $wpdb;
	$donde = [];
	$args = [];
	$cids = array_values(array_filter(array_map(static fn($c) => (int) $c['id'], $contratos)));
	if ($cids) { $donde[] = 'contrato_id IN (' . at_mx_in($cids) . ')'; array_push($args, ...$cids); }
	if ($propuestas_ids) { $donde[] = 'propuesta_id IN (' . at_mx_in($propuestas_ids) . ')'; array_push($args, ...$propuestas_ids); }
	$email = at_mx_email_unico($crm_id);
	if ($email !== '') { $donde[] = 'LOWER(TRIM(client_email)) = %s'; $args[] = $email; }
	if (!$donde) {
		return [];
	}
	$filas = (array) $wpdb->get_results($wpdb->prepare(
		"SELECT meeting_date, meeting_time, meeting_subject, status, meet_link, contrato_id, propuesta_id, client_name, company_name FROM {$wpdb->prefix}automatiza_followup_meetings
		 WHERE " . implode(' OR ', $donde) . ' ORDER BY meeting_date DESC, meeting_time DESC LIMIT 60',
		...$args
	), ARRAY_A);
	$salida = [];
	$ident = at_mx_identidad($crm_id);
	foreach ($filas as $f) {
		$vinculada = in_array((int) $f['contrato_id'], $cids, true) || in_array((int) $f['propuesta_id'], $propuestas_ids, true);
		if (!$vinculada && !at_mx_calza_cliente($ident, $f['client_name'], (string) $f['company_name'])) {
			continue; // solo por correo y sin nombre ni empresa que calcen
		}
		$meet = (string) $f['meet_link'];
		$salida[] = [
			'fecha' => (string) $f['meeting_date'], 'hora' => substr((string) $f['meeting_time'], 0, 5), 'asunto' => at_mx_limpiar_texto($f['meeting_subject'], 160),
			'estado' => (string) $f['status'], 'meet_link' => preg_match('#^https://meet\.google\.com/[a-z0-9-]+\z#i', $meet) ? $meet : '',
		];
	}
	return array_slice($salida, 0, 15);
}

function at_mx_cliente_comprobantes(int $crm_id): array {
	$email = at_mx_email_unico($crm_id);
	if ($email === '') {
		return [];
	}
	global $wpdb;
	$filas = (array) $wpdb->get_results($wpdb->prepare(
		"SELECT receipt_number, created_at, items_json, total, client_name FROM {$wpdb->prefix}automatiza_tech_receipts WHERE LOWER(TRIM(client_email)) = %s ORDER BY id DESC LIMIT 40",
		$email
	), ARRAY_A);
	$permitidas = ['description', 'descripcion', 'name', 'nombre', 'quantity', 'cantidad', 'price', 'precio', 'unit_price', 'amount', 'total'];
	$salida = [];
	$ident = at_mx_identidad($crm_id);
	foreach ($filas as $f) {
		if (!at_mx_calza_cliente($ident, $f['client_name'])) {
			continue; // mismo correo, otra persona o empresa
		}
		$items = [];
		foreach ((array) json_decode((string) $f['items_json'], true) as $it) {
			if (!is_array($it)) { continue; }
			$limpio = [];
			foreach (array_intersect_key($it, array_flip($permitidas)) as $k => $v) {
				$limpio[$k] = is_scalar($v) ? at_mx_limpiar_texto($v, 160) : '';
			}
			$items[] = $limpio;
		}
		$salida[] = ['numero' => (string) $f['receipt_number'], 'fecha' => substr((string) $f['created_at'], 0, 10), 'items' => array_slice($items, 0, 15), 'total' => $f['total']];
	}
	return array_slice($salida, 0, 12);
}

/**
 * Todo lo del cliente $crm_id (crm_clientes.id) y nada más. Cada sección trae solo campos de la lista blanca.
 * Devuelve las nueve secciones siempre (vacías si no hay datos o si una fuente falla).
 */
function at_mx_datos_cliente(int $crm_id): array {
	$vacio = ['ficha' => [], 'proyectos' => [], 'historial' => [], 'propuestas' => [], 'contratos' => [], 'planes' => [], 'entregables' => [], 'reuniones' => [], 'comprobantes' => []];
	if ($crm_id <= 0) {
		return $vacio;
	}
	$ficha = at_mx_seguro(static fn() => at_mx_cliente_ficha($crm_id));
	if (!$ficha) {
		return $vacio; // el cliente no existe: nada que mostrar
	}
	$fichas = at_mx_seguro(static fn() => at_mx_fichas_ids($crm_id));
	$contratos = at_mx_seguro(static fn() => at_mx_contratos_crudos($fichas));
	$planes = at_mx_seguro(static fn() => at_mx_planes_crudos($crm_id));
	$propuestas = at_mx_seguro(static fn() => at_mx_cliente_propuestas($crm_id, $contratos, $planes));
	$prop_ids = [];
	foreach ($contratos as $c) { if ((int) ($c['proposal_id'] ?? 0) > 0) { $prop_ids[] = (int) $c['proposal_id']; } }
	foreach ($planes as $p) { if ((int) ($p->propuesta_id ?? 0) > 0) { $prop_ids[] = (int) $p->propuesta_id; } }
	return [
		'ficha'        => $ficha,
		'proyectos'    => at_mx_seguro(static fn() => at_mx_cliente_proyectos($crm_id)),
		'historial'    => at_mx_seguro(static fn() => at_mx_cliente_historial($crm_id)),
		'propuestas'   => $propuestas,
		'contratos'    => at_mx_seguro(static fn() => at_mx_cliente_contratos($contratos)),
		'planes'       => at_mx_seguro(static fn() => at_mx_cliente_planes($planes)),
		'entregables'  => at_mx_seguro(static fn() => at_mx_cliente_entregables($crm_id)),
		'reuniones'    => at_mx_seguro(static fn() => at_mx_cliente_reuniones($crm_id, $contratos, array_values(array_unique($prop_ids)))),
		'comprobantes' => at_mx_seguro(static fn() => at_mx_cliente_comprobantes($crm_id)),
	];
}
