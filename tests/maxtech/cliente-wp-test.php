<?php
// MAXTECH cliente: lista blanca y aislamiento entre clientes (datos inventados, base local).
require __DIR__ . '/wp-bootstrap.php';
exigir('at_mx_datos_cliente');
global $wpdb;
$M = 'mxt' . strtolower(wp_generate_password(6, false, false));
$ahora = current_time('mysql');
$hoy = current_time('Y-m-d');
$compartido = "compartido-{$M}@example.test";

// ---------- Fixtures ----------
$a = mx_ins('crm_clientes', ['tipo' => 'cliente', 'estado' => 'activo', 'nombre' => "Alfa {$M}", 'email' => $compartido, 'empresa' => "Empresa Alfa {$M}", 'rubro' => 'Panadería', 'notas' => 'CANARIO-NOTAS-CRM', 'ai_identifier' => 'CANARIO-AIID', 'drive_folder_id' => 'CANARIO-DRIVE', 'created_at' => $ahora]);
$b = mx_ins('crm_clientes', ['tipo' => 'cliente', 'estado' => 'activo', 'nombre' => "Beta {$M}", 'email' => $compartido, 'empresa' => "Empresa Beta {$M}", 'rubro' => 'Ferretería', 'created_at' => $ahora]);
$c = mx_ins('crm_clientes', ['tipo' => 'cliente', 'estado' => 'activo', 'nombre' => "Gamma {$M}", 'email' => "gamma-{$M}@example.test", 'empresa' => "Empresa Gamma {$M}", 'rubro' => 'Café', 'created_at' => $ahora]);
$d = mx_ins('crm_clientes', ['tipo' => 'cliente', 'estado' => 'activo', 'nombre' => "Delta {$M}", 'email' => "delta-{$M}@example.test", 'empresa' => "Empresa Delta {$M}", 'rubro' => 'Taller', 'created_at' => $ahora]);

$ta = mx_ins('automatiza_tech_clients', ['name' => "Ficha Alfa {$M}", 'email' => $compartido, 'crm_cliente_id' => $a, 'api_credentials' => 'CANARIO-API', 'ftp_access' => 'CANARIO-FTP']);
$tb = mx_ins('automatiza_tech_clients', ['name' => "Ficha Beta {$M}", 'email' => $compartido, 'crm_cliente_id' => $b]);
$tc = mx_ins('automatiza_tech_clients', ['name' => "Ficha Gamma {$M}", 'email' => "gamma-{$M}@example.test", 'crm_cliente_id' => $c]);

// Proyectos
mx_ins('crm_proyectos', ['cliente_id' => $a, 'nombre' => "Sitio web Alfa {$M}", 'descripcion' => 'Sitio de pedidos', 'estado' => 'en_progreso', 'tipo_servicio' => 'web', 'precio_acordado' => 777777, 'credenciales' => 'CANARIO-CRED', 'notas' => 'CANARIO-NOTA-PROY', 'repositorio_url' => 'https://example.test/CANARIO-REPO', 'fecha_inicio' => '2026-10-01', 'fecha_entrega' => '2026-12-20', 'created_at' => $ahora]);
mx_ins('crm_proyectos', ['cliente_id' => $b, 'nombre' => "Proyecto SECRETO de Beta {$M}", 'descripcion' => 'solo Beta', 'estado' => 'activo', 'created_at' => $ahora]);

// Historial: público, nota privada, evento interno y otro cliente
mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => 'reunion', 'titulo' => "Reunión de avance {$M}", 'descripcion' => 'DESC-PUBLICA', 'created_at' => $ahora]);
mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => 'nota', 'titulo' => "Nota agregada {$M}", 'descripcion' => 'CANARIO-NOTA-PRIVADA de Luis', 'created_at' => $ahora]);
mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => 'aviso_operativo', 'titulo' => "Aviso interno {$M}", 'descripcion' => 'CANARIO-INTERNO', 'created_at' => $ahora]);
mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => 'whatsapp_no_entregado', 'titulo' => "No entregado {$M}", 'descripcion' => 'CANARIO-WA', 'metadata' => '{"x":"CANARIO-META"}', 'created_at' => $ahora]);
mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => 'proyecto_creado', 'titulo' => "Proyecto creado {$M}", 'created_at' => $ahora]);
foreach (['retomar_baja', 'retomar_omitido', 'retomar_detectado', 'tipo_nuevo_desconocido', ''] as $i => $tipo_raro) {
	mx_ins('crm_historial', ['cliente_id' => $a, 'tipo_evento' => $tipo_raro, 'titulo' => 'CANARIO-TIPO-' . ($tipo_raro ?: 'VACIO'), 'created_at' => $ahora]);
}
mx_ins('crm_historial', ['cliente_id' => $b, 'tipo_evento' => 'reunion', 'titulo' => "Evento solo de Beta {$M}", 'created_at' => $ahora]);
for ($i = 1; $i <= 20; $i++) { // más de 15 eventos públicos: solo salen los últimos 15
	mx_ins('crm_historial', ['cliente_id' => $c, 'tipo_evento' => 'email', 'titulo' => "Evento {$i} de Gamma {$M}", 'created_at' => date('Y-m-d H:i:s', strtotime($ahora) - (30 - $i) * 60)]);
}

// Propuestas: pa (contrato y plan de A), pb (de B, con email compartido), pc (por email único de Gamma)
$payload = fn(string $sol, array $filas) => wp_json_encode(['solution_text' => $sol, 'pricing_rows' => $filas, 'feedback' => 'CANARIO-PAYLOAD-INTERNO']);
$pa = mx_ins('automatiza_propuestas', ['client_email' => "otro-{$M}@example.test", 'unique_link_id' => 'CANARIO-LINK', 'transcript_text' => 'CANARIO-TRANSCRIPCION', 'system_prompt_text' => 'CANARIO-PROMPT', 'feedback_log' => 'CANARIO-FEEDBACK', 'status_note' => 'CANARIO-STATUS', 'pdf_url' => 'https://example.test/CANARIO-PDF.pdf', 'status' => 'aceptada', 'client_name' => "Alfa {$M}", 'created_at' => $ahora,
	'gamma_prompt_text' => $payload('Propuesta Alfa: ' . str_repeat('x', 1700), [['service' => 'Sitio web', 'price_label' => '$300.000', 'price_usd' => 321]])]);
$pb = mx_ins('automatiza_propuestas', ['unique_link_id' => "lb{$M}", 'client_email' => $compartido, 'status' => 'aceptada', 'client_name' => "Beta {$M}", 'created_at' => $ahora, 'gamma_prompt_text' => $payload("SOLO-BETA {$M}", [['service' => 'Servicio de Beta', 'price_label' => '$1']])]);
$pc = mx_ins('automatiza_propuestas', ['unique_link_id' => "lc{$M}", 'client_email' => "GAMMA-{$M}@Example.test ", 'status' => 'sent', 'client_name' => "Gamma {$M}", 'created_at' => $ahora, 'gamma_prompt_text' => $payload('Propuesta Gamma', [['service' => 'Café', 'price_label' => '$50.000']])]);
$pf = mx_ins('automatiza_propuestas', ['unique_link_id' => "lf{$M}", 'client_email' => "gamma-{$M}@example.test", 'status' => 'sent', 'client_name' => 'Otra Persona Distinta', 'company_name' => 'Otra Empresa SpA', 'created_at' => $ahora, 'gamma_prompt_text' => $payload("PROPUESTA-AJENA-MISMO-CORREO {$M}", [['service' => 'Servicio ajeno', 'price_label' => '$9']])]);
// Misma propuesta de empresa que sí calza por empresa aunque el nombre difiera
$pg = mx_ins('automatiza_propuestas', ['unique_link_id' => "lg{$M}", 'client_email' => "gamma-{$M}@example.test", 'status' => 'sent', 'client_name' => 'Asistente Administrativa', 'company_name' => "empresa  GAMMA {$M}", 'created_at' => $ahora, 'gamma_prompt_text' => $payload('Propuesta por empresa que calza', [['service' => 'Servicio por empresa', 'price_label' => '$7']])]);
$pd = mx_ins('automatiza_propuestas', ['unique_link_id' => "ld{$M}", 'client_email' => "nadie-{$M}@example.test", 'status' => 'sent', 'created_at' => $ahora, 'gamma_prompt_text' => $payload('Propuesta de nadie', [])]);

$pe = mx_ins('automatiza_propuestas', ['unique_link_id' => "le{$M}", 'client_email' => "gamma-{$M}@example.test", 'status' => 'borrador', 'created_at' => $ahora, 'gamma_prompt_text' => $payload('BORRADOR-SIN-ENVIAR de Gamma', [])]);

// Contratos
$ca = mx_ins('automatiza_contracts', ['client_id' => $ta, 'proposal_id' => $pa, 'contract_number' => "CT-A-{$M}", 'type' => 'servicio', 'status' => 'signed', 'sign_token' => 'CANARIO-SIGN', 'at_review_token' => 'CANARIO-REV', 'document_hash' => 'CANARIO-HASH', 'placeholders' => '{"banco":"CANARIO-BANCO"}', 'signer_rut' => 'CANARIO-RUT', 'signer_ip' => '9.9.9.9', 'signed_at' => $ahora, 'monthly_amount' => 45000, 'currency' => 'CLP', 'starts_at' => '2026-10-01', 'ends_at' => '2027-10-01', 'created_at' => $ahora]);
$cb = mx_ins('automatiza_contracts', ['client_id' => $tb, 'proposal_id' => $pb, 'contract_number' => "CT-B-{$M}", 'type' => 'servicio', 'status' => 'signed', 'created_at' => $ahora]);

// Planes: A enviado (visible) y A borrador (no visible); B enviado
$payload_plan = fn(string $nombre) => wp_json_encode(['proyecto' => $nombre, 'fases' => [['clave' => 'f1', 'bloques' => [['nombre' => 'Diseño', 'actividades' => []]]]], 'hitos' => [['nombre' => 'Diseño aprobado', 'despues_de' => 'Diseño', 'fecha' => '2026-11-15']], 'necesitamos_de_ti' => ['Logo en alta']]);
mx_ins('automatiza_planes_trabajo', ['contrato_id' => $ca, 'crm_cliente_id' => $a, 'tech_id' => $ta, 'propuesta_id' => $pa, 'codigo' => 'CANARIO-A1', 'estado' => 'enviado', 'fecha_inicio' => '2026-10-05', 'payload' => $payload_plan("Plan Alfa {$M}"), 'comentarios' => 'CANARIO-COMENTARIOS', 'nota' => 'CANARIO-NOTA-PLAN', 'view_url' => 'https://example.test/CANARIO-VER', 'pdf_url' => 'https://example.test/CANARIO-PDFPLAN', 'created_at' => $ahora]);
mx_ins('automatiza_planes_trabajo', ['contrato_id' => 0, 'crm_cliente_id' => $a, 'tech_id' => $ta, 'codigo' => 'CANARIO-A2', 'estado' => 'borrador', 'payload' => $payload_plan("Plan BORRADOR Alfa {$M}"), 'created_at' => $ahora]);
mx_ins('automatiza_planes_trabajo', ['contrato_id' => $cb, 'crm_cliente_id' => $b, 'tech_id' => $tb, 'propuesta_id' => $pb, 'codigo' => 'CANARIO-B1', 'estado' => 'enviado', 'payload' => $payload_plan("Plan SOLO-BETA {$M}"), 'created_at' => $ahora]);

// Entregables: uno de A con versión enviada, versión sin enviar y notas; uno de B
$det_a = mx_ins('automatiza_clients_details', ['client_id' => $ta, 'detail_type' => 'entregable', 'title' => "Maqueta Alfa {$M}", 'description' => 'CANARIO-DESC-DET', 'status' => 'pending', 'attachment_url' => 'https://example.test/CANARIO-ADJ', 'created_at' => $ahora]);
at_en_migrar_esquema();
$ea = mx_ins('at_entregables', ['detalle_id' => $det_a, 'crm_id' => $a, 'codigo' => 'CANARIO-EN1', 'estado' => 'revision', 'version_vigente' => 2, 'creado_at' => $ahora, 'actualizado_at' => $ahora]);
mx_ins('at_entregable_versiones', ['entregable_id' => $ea, 'numero' => 1, 'url' => 'https://example.test/v1', 'mensaje' => "Primera versión {$M}", 'enviado_correo_at' => $ahora, 'creado_at' => $ahora]);
mx_ins('at_entregable_versiones', ['entregable_id' => $ea, 'numero' => 2, 'url' => 'https://example.test/CANARIO-V2', 'mensaje' => 'CANARIO-VERSION-SIN-ENVIAR', 'creado_at' => $ahora]);
mx_ins('at_entregable_notas', ['entregable_id' => $ea, 'version_numero' => 1, 'autor' => 'cliente', 'nombre' => 'Ana', 'texto' => "Me gusta el color {$M}", 'imagenes' => '["CANARIO-IMG.jpg"]', 'ip_hash' => 'CANARIO-IPHASH', 'respondida' => 0, 'creado_at' => $ahora]);
$det_b = mx_ins('automatiza_clients_details', ['client_id' => $tb, 'detail_type' => 'entregable', 'title' => "Maqueta SOLO-BETA {$M}", 'status' => 'pending', 'created_at' => $ahora]);
$eb = mx_ins('at_entregables', ['detalle_id' => $det_b, 'crm_id' => $b, 'codigo' => 'CANARIO-EN2', 'estado' => 'revision', 'version_vigente' => 1, 'creado_at' => $ahora, 'actualizado_at' => $ahora]);
mx_ins('at_entregable_versiones', ['entregable_id' => $eb, 'numero' => 1, 'url' => 'https://example.test/vb', 'mensaje' => "Versión SOLO-BETA {$M}", 'enviado_correo_at' => $ahora, 'creado_at' => $ahora]);

// Reuniones: por contrato de A, por propuesta de A, por email único de Gamma, y la de Beta (email compartido)
$reu = fn(array $x) => mx_ins('automatiza_followup_meetings', $x + ['client_name' => 'X', 'meeting_date' => date('Y-m-d', strtotime('+3 days')), 'meeting_time' => '10:00:00', 'meeting_subject' => 'Reunión', 'status' => 'scheduled', 'notes' => 'CANARIO-NOTAS-REU', 'google_event_id' => 'CANARIO-GEV', 'invitees_emails' => 'CANARIO-INV@example.test', 'created_at' => $ahora]);
$reu(['client_email' => "ajeno1-{$M}@example.test", 'contrato_id' => $ca, 'meeting_subject' => "Reunión por contrato A {$M}", 'meet_link' => 'https://meet.google.com/abc-defg-hij']);
$reu(['client_email' => "ajeno2-{$M}@example.test", 'propuesta_id' => $pa, 'meeting_subject' => "Reunión por propuesta A {$M}"]);
$reu(['client_email' => "gamma-{$M}@example.test", 'client_name' => "Gamma {$M}", 'meeting_subject' => "Reunión de Gamma {$M}"]);
// Mismo correo único de Gamma pero de OTRA persona/empresa (p. ej. un gmail compartido): no debe mostrarse
$reu(['client_email' => "gamma-{$M}@example.test", 'client_name' => 'Otra Persona Distinta', 'company_name' => 'Otra Empresa SpA', 'meeting_subject' => "Reunión AJENA por correo {$M}"]);
$reu(['client_email' => $compartido, 'meeting_subject' => "Reunión por email compartido {$M}"]);
$reu(['client_email' => "ajeno3-{$M}@example.test", 'contrato_id' => $cb, 'meeting_subject' => "Reunión SOLO-BETA {$M}"]);

// Comprobantes: por email único (Gamma) y por email compartido
mx_ins('automatiza_tech_receipts', ['receipt_number' => "CP-{$M}-AJENO", 'client_name' => 'Otra Persona Distinta', 'client_email' => "gamma-{$M}@example.test", 'items_json' => '[]', 'subtotal' => 1, 'iva' => 0, 'total' => 1, 'status' => 'valid', 'created_at' => $ahora]);
mx_ins('automatiza_tech_receipts', ['receipt_number' => "CP-{$M}-1", 'client_name' => "gamma {$M}", 'client_email' => "gamma-{$M}@example.test", 'client_tax_id' => 'CANARIO-TAXID', 'items_json' => wp_json_encode([['description' => 'Mantención', 'quantity' => 1, 'price' => 50000, 'interno' => 'CANARIO-ITEM']]), 'subtotal' => 50000, 'iva' => 9500, 'total' => 59500, 'pdf_path' => 'CANARIO-PDFPATH', 'download_token' => 'CANARIO-DLTOKEN', 'status' => 'valid', 'created_at' => $ahora]);
mx_ins('automatiza_tech_receipts', ['receipt_number' => "CP-{$M}-2", 'client_name' => 'Compartido', 'client_email' => $compartido, 'items_json' => '[]', 'subtotal' => 1, 'iva' => 0, 'total' => 1, 'status' => 'valid', 'created_at' => $ahora]);

// ---------- Pruebas ----------
$A = at_mx_datos_cliente($a);
$B = at_mx_datos_cliente($b);
$C = at_mx_datos_cliente($c);
$D = at_mx_datos_cliente($d);
$jA = wp_json_encode($A, JSON_UNESCAPED_UNICODE);
$jB = wp_json_encode($B, JSON_UNESCAPED_UNICODE);

echo "-- estructura\n";
foreach (['ficha', 'proyectos', 'historial', 'propuestas', 'contratos', 'planes', 'entregables', 'reuniones', 'comprobantes'] as $k) {
	ok(array_key_exists($k, $A), "A trae la sección {$k}");
}
ok(at_mx_datos_cliente(0) === [] || (at_mx_datos_cliente(0)['ficha'] ?? null) === [], 'cliente 0 no devuelve datos');
ok((at_mx_datos_cliente(999999999)['ficha'] ?? null) === [], 'cliente inexistente: ficha vacía');

echo "-- ficha y proyectos\n";
ok(($A['ficha']['nombre'] ?? '') === "Alfa {$M}" && ($A['ficha']['rubro'] ?? '') === 'Panadería' && ($A['ficha']['estado'] ?? '') === 'activo' && ($A['ficha']['tipo'] ?? '') === 'cliente', 'ficha de A con nombre, rubro, estado y tipo');
ok(count($A['proyectos']) === 1 && $A['proyectos'][0]['nombre'] === "Sitio web Alfa {$M}" && $A['proyectos'][0]['fecha_entrega'] === '2026-12-20', 'A ve su único proyecto con fechas');
ok(strpos($jA, "SECRETO de Beta") === false, 'A no ve el proyecto de B');

echo "-- historial: sin notas ni eventos internos, máximo 15\n";
$tit = array_column($A['historial'], 'titulo');
ok(count($tit) === 2 && in_array("Reunión de avance {$M}", $tit, true) && in_array("Proyecto creado {$M}", $tit, true), 'A solo ve los eventos públicos (lista blanca: sin nota, avisos internos, retomar_* ni tipos desconocidos)');
ok(strpos($jA, 'Nota agregada') === false && strpos($jA, 'Aviso interno') === false && strpos($jA, 'No entregado') === false, 'los títulos de eventos internos no aparecen');
ok(count($C['historial']) === 15 && strpos($C['historial'][0]['titulo'], 'Evento 20 de Gamma') === 0, 'C ve los 15 más recientes, el más nuevo primero');
ok(strpos($jA, 'Evento solo de Beta') === false, 'A no ve el historial de B');

echo "-- contratos y planes\n";
ok(count($A['contratos']) === 1 && $A['contratos'][0]['contract_number'] === "CT-A-{$M}" && (float) $A['contratos'][0]['monthly_amount'] === 45000.0 && $A['contratos'][0]['currency'] === 'CLP', 'A ve su contrato con monto mensual');
ok(strpos($jA, "CT-B-{$M}") === false, 'A no ve el contrato de B');
ok(count($A['planes']) === 1 && $A['planes'][0]['proyecto'] === "Plan Alfa {$M}", 'A solo ve su plan enviado (el borrador no sale)');
ok(strpos($jA, 'BORRADOR') === false && strpos($jA, 'SOLO-BETA') === false, 'ni el borrador ni el plan de B aparecen');
ok(($A['planes'][0]['hitos'][0]['nombre'] ?? '') === 'Diseño aprobado' && isset($A['planes'][0]['hitos'][0]['estado']), 'el plan trae sus hitos con estado');
ok(in_array('Logo en alta', (array) ($A['planes'][0]['necesitamos'] ?? []), true) || in_array('Logo en alta', array_column((array) ($A['planes'][0]['necesitamos'] ?? []), 'texto'), true), 'el plan trae lo que se necesita del cliente');

echo "-- propuestas\n";
ok(count($A['propuestas']) === 1 && $A['propuestas'][0]['status'] === 'aceptada', 'A ve su propuesta (por contrato y plan, sin duplicar)');
ok(mb_strlen((string) $A['propuestas'][0]['solution_text']) <= 1500, 'solution_text recortado a 1.500 caracteres');
ok(($A['propuestas'][0]['pricing_rows'][0]['servicio'] ?? '') === 'Sitio web' && ($A['propuestas'][0]['pricing_rows'][0]['precio'] ?? '') === '$300.000', 'pricing_rows con servicio y precio, sin otras claves');
ok(strpos($jA, 'Servicio de Beta') === false, 'A no ve la propuesta de B aunque compartan email (email ambiguo)');
ok(count($B['propuestas']) === 1 && strpos($jB, 'SOLO-BETA') !== false, 'B ve su propuesta por contrato/plan');
ok(in_array('Café', array_column(array_merge(...array_column($C['propuestas'], 'pricing_rows')), 'servicio'), true), 'C ve su propuesta por email único cuando el nombre calza (normalizado)');
ok(strpos(wp_json_encode($C), 'PROPUESTA-AJENA-MISMO-CORREO') === false && strpos(wp_json_encode($C), 'Servicio ajeno') === false, 'una propuesta con el mismo correo pero otro nombre y empresa no se muestra (H5)');
ok(strpos(wp_json_encode($C), 'Servicio por empresa') !== false, 'si calza la empresa, aunque el nombre difiera, sí se muestra');
ok(count($C['propuestas']) === 2 && strpos(wp_json_encode($C), 'BORRADOR-SIN-ENVIAR') === false, 'una propuesta en borrador no se muestra al cliente');
ok($D['propuestas'] === [], 'D no ve la propuesta de C ni la de nadie');

echo "-- entregables\n";
ok(count($A['entregables']) === 1 && $A['entregables'][0]['titulo'] === "Maqueta Alfa {$M}", 'A ve su entregable');
ok(count($A['entregables'][0]['versiones']) === 1 && $A['entregables'][0]['versiones'][0]['numero'] === 1, 'solo las versiones enviadas');
ok(($A['entregables'][0]['notas'][0]['autor'] ?? '') === 'cliente' && strpos((string) ($A['entregables'][0]['notas'][0]['texto'] ?? ''), 'Me gusta el color') === 0, 'el hilo trae autor y texto');
ok(strpos($jA, "SOLO-BETA") === false, 'A no ve entregables de B');

echo "-- reuniones y comprobantes\n";
$asuntos = array_column($A['reuniones'], 'asunto');
ok(in_array("Reunión por contrato A {$M}", $asuntos, true) && in_array("Reunión por propuesta A {$M}", $asuntos, true), 'A ve reuniones por su contrato y por su propuesta');
ok(!in_array("Reunión por email compartido {$M}", $asuntos, true) && strpos($jA, 'Reunión SOLO-BETA') === false, 'el email compartido no trae reuniones (ni a A ni a B)');
ok(in_array("Reunión de Gamma {$M}", array_column($C['reuniones'], 'asunto'), true), 'C ve su reunión por email único con nombre que calza');
ok(!in_array("Reunión AJENA por correo {$M}", array_column($C['reuniones'], 'asunto'), true), 'la reunión del mismo correo pero de otra persona no se muestra (H5)');
ok($D['reuniones'] === [] && $D['comprobantes'] === [], 'D no ve reuniones ni comprobantes de C');
ok(strpos(wp_json_encode($C), 'CP-' . $M . '-AJENO') === false, 'el comprobante del mismo correo pero de otro nombre no se muestra (H5)');
ok(count($C['comprobantes']) === 1 && $C['comprobantes'][0]['numero'] === "CP-{$M}-1" && (int) $C['comprobantes'][0]['total'] === 59500, 'C ve su comprobante por email único');
ok($A['comprobantes'] === [] && $B['comprobantes'] === [], 'con email compartido, ningún comprobante');
ok(in_array('https://meet.google.com/abc-defg-hij', array_column($A['reuniones'], 'meet_link'), true), 'la reunión trae su enlace de Meet');

echo "-- lista blanca: ninguna marca prohibida en el resultado\n";
$todo = $jA . $jB . wp_json_encode($C, JSON_UNESCAPED_UNICODE) . wp_json_encode($D, JSON_UNESCAPED_UNICODE);
ok(strpos($todo, 'CANARIO') === false, 'ningún campo fuera de lista blanca aparece (canarios: ' . (preg_match_all('/CANARIO-[A-Z0-9-]+/', $todo, $mm) ? implode(',', array_unique($mm[0])) : 'ninguno') . ')');
ok(strpos($jA, 'example.test') === false, 'sin direcciones de correo ni URLs de prueba en el resultado');
ok(stripos($jA, $compartido) === false, 'el correo del cliente no se incluye en el resultado');
ok(count($GLOBALS['mx_http']) === 0, 'no hubo llamadas HTTP');
fin();
