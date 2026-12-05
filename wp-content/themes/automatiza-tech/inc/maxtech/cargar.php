<?php
/**
 * MAXTECH con contexto completo. Spec: Docs/superpowers/specs/2026-12-04-maxtech-contexto-y-sync-hostinger-design.md
 * Se carga desde inc/admin-proposals.php (como entregables); functions.php no se toca.
 * Los require son defensivos: una subida parcial no debe tumbar el sitio, y quien llame a MAXTECH
 * comprueba function_exists() antes de usar el módulo.
 */
if (!defined('ABSPATH')) {
	exit;
}
foreach (['cliente.php', 'texto.php', 'admin.php', 'chat.php'] as $at_mx_archivo) {
	if (is_readable(__DIR__ . '/' . $at_mx_archivo)) {
		require_once __DIR__ . '/' . $at_mx_archivo;
	}
}
unset($at_mx_archivo);
