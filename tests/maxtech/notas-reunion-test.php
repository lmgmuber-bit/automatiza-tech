<?php
// MAXTECH: notas de reunión fuera de lo que ve el cliente (funciones puras). No necesita WordPress ni base de datos.
if (!defined('ABSPATH')) { define('ABSPATH', __DIR__ . '/'); }
require __DIR__ . '/../../wp-content/themes/automatiza-tech/inc/maxtech/cliente.php';
require __DIR__ . '/../../wp-content/themes/automatiza-tech/inc/cierre-cliente/puras.php';
$fallas = 0;
function ok($c, $m) { global $fallas; if ($c) { echo "ok   $m\n"; } else { $fallas++; echo "FALLA $m\n"; } }

$base = "Se agendó reunión de seguimiento:\n- Fecha: 01/01/2030\n- Hora: 10:00 hrs\n- Asunto: Revisión inventada";

echo "-- at_mx_sin_notas_reunion\n";
ok(at_mx_sin_notas_reunion($base . "\n- Notas: texto interno") === $base, 'quita la línea de notas simple');
ok(at_mx_sin_notas_reunion($base . "\n- Notas: línea uno\nlínea dos\n\nlínea tres") === $base, 'quita notas multilínea hasta el final');
ok(at_mx_sin_notas_reunion(str_replace("\n", "\r\n", $base . "\n- Notas: a\nb")) === str_replace("\n", "\r\n", $base), 'tolera CRLF');
ok(at_mx_sin_notas_reunion($base . "\n  - NOTAS :  secreto\nmás") === $base, 'mayúsculas, espacios iniciales y antes de los dos puntos');
ok(at_mx_sin_notas_reunion($base . "\nnotas: sin guion") === $base, '«Notas:» sin guion');
ok(at_mx_sin_notas_reunion($base) === $base, 'sin notas: la devuelve igual');
ok(at_mx_sin_notas_reunion($base . "\n- Notas: ") === $base, 'notas vacías: también se quita el bloque');
ok(at_mx_sin_notas_reunion("- Notas: solo notas\notra") === '', 'si empieza con el bloque, queda vacía');
ok(at_mx_sin_notas_reunion('') === '', 'vacía sigue vacía');
ok(at_mx_sin_notas_reunion($base . "\n- Asunto: Mis notas: no es un bloque") === $base . "\n- Asunto: Mis notas: no es un bloque", '«notas:» a mitad de línea no corta');
ok(at_mx_sin_notas_reunion($base . "\n- Notas: ñandú con tilde y emoji 📅") === $base, 'UTF-8 sin romperse');

echo "-- lista blanca de tipos del cliente\n";
$tipos = at_mx_tipos_historial_cliente();
ok(in_array('nota', $tipos, true), "'nota' (la del cliente en su ficha) está en la lista");
ok(in_array('reunion', $tipos, true), "'reunion' sigue en la lista (sin sus notas)");
ok(array_intersect(at_cc_tipos_internos(), $tipos) === [], 'ningún tipo interno del cierre está en la lista');
foreach (['retomar_correo', 'retomar_whatsapp', 'tipo_desconocido', 'llamada'] as $t) {
	ok(!in_array($t, $tipos, true), "{$t} sigue fuera");
}

echo $fallas === 0 ? "TODO OK\n" : "$fallas FALLAS\n";
exit($fallas === 0 ? 0 : 1);
