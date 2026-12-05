<?php
// MAXTECH: texto del contexto (funciones puras). No necesita WordPress ni base de datos.
if (!defined('ABSPATH')) { define('ABSPATH', __DIR__ . '/'); }
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return strip_tags((string) $s); } }
require __DIR__ . '/../../wp-content/themes/automatiza-tech/inc/maxtech/texto.php';
$fallas = 0;
function ok($c, $m) { global $fallas; if ($c) { echo "ok   $m\n"; } else { $fallas++; echo "FALLA $m\n"; } }

echo "-- orden por prioridad\n";
$r = at_mx_texto([['titulo' => 'C', 'texto' => 'tres', 'prioridad' => 3], ['titulo' => 'A', 'texto' => 'uno', 'prioridad' => 1], ['titulo' => 'B', 'texto' => 'dos', 'prioridad' => 2], ['titulo' => 'Vacía', 'texto' => '  ', 'prioridad' => 0]]);
ok(strpos($r['texto'], '## A') < strpos($r['texto'], '## B') && strpos($r['texto'], '## B') < strpos($r['texto'], '## C'), 'salen por prioridad');
ok($r['recortado'] === [] && strpos($r['texto'], 'Vacía') === false, 'sin recorte y sin secciones vacías');
$r = at_mx_texto([['titulo' => 'Z', 'texto' => 'z'], ['titulo' => 'Y', 'texto' => 'y']]);
ok(strpos($r['texto'], '## Z') < strpos($r['texto'], '## Y'), 'sin prioridad cuenta el orden de entrada');

echo "-- recorte con tope\n";
$vigente = str_repeat('Vigente ', 100);
$viejo = str_repeat('ñandú ', 3000);
$r = at_mx_texto([['titulo' => 'Historial', 'texto' => $viejo, 'prioridad' => 9], ['titulo' => 'Vigente', 'texto' => $vigente, 'prioridad' => 1], ['titulo' => 'Otro', 'texto' => str_repeat('o', 5000), 'prioridad' => 10]], 5000);
ok(mb_strlen($r['texto']) <= 5000, 'el texto no pasa el tope (' . mb_strlen($r['texto']) . ')');
ok(strpos($r['texto'], trim(str_repeat('Vigente ', 100))) !== false, 'lo vigente (prioridad 1) entra completo');
ok($r['recortado'] === ['Historial (parcial)', 'Otro (omitida)'], 'lista de recortes: ' . json_encode($r['recortado'], JSON_UNESCAPED_UNICODE));
ok(strpos($r['texto'], 'Aviso: por tamaño se recortó') !== false && strpos($r['texto'], 'Historial (parcial)') !== false, 'el texto avisa qué se recortó');
ok(mb_check_encoding($r['texto'], 'UTF-8') && preg_match('//u', $r['texto']) === 1, 'el recorte no rompe UTF-8');
$justo = at_mx_texto([['titulo' => 'Solo', 'texto' => str_repeat('é', 600)]], 400);
ok(mb_check_encoding($justo['texto'], 'UTF-8') && mb_strlen($justo['texto']) <= 400 && $justo['recortado'] === ['Solo (parcial)'], 'una sola sección enorme: se corta bien y respeta el tope');
$chico = at_mx_texto([['titulo' => 'x', 'texto' => 'hola']], 10);
ok(mb_strlen($chico['texto']) <= 10 + 270, 'tope diminuto: no se cuelga');

echo "-- Cerebro AT\n";
$dir = sys_get_temp_dir() . '/mx-cerebro-' . bin2hex(random_bytes(4));
ok(at_mx_cerebro($dir) === '', 'carpeta ausente: vacío y sin error');
mkdir($dir);
ok(at_mx_cerebro($dir) === '', 'carpeta vacía: vacío');
file_put_contents($dir . '/planes.md', "Plan inventado: \$1\r\nLínea 2\r\n");
ok(at_mx_cerebro($dir) === "Plan inventado: \$1\nLínea 2", 'solo planes.md: lo lee y normaliza saltos');
file_put_contents($dir . '/cerebro-at.md', "Servicios inventados\n");
ok(at_mx_cerebro($dir) === "Servicios inventados\n\nPlan inventado: \$1\nLínea 2", 'los dos archivos, en orden cerebro y planes');
unlink($dir . '/planes.md'); unlink($dir . '/cerebro-at.md'); rmdir($dir);
$real = at_mx_cerebro();
ok($real !== '' && stripos($real, 'AutomatizaTech') !== false, 'las copias del tema existen y hablan de AutomatizaTech (' . mb_strlen($real) . ' caracteres)');
$a = file_get_contents(__DIR__ . '/../../N8N/cerebro-at/cerebro-at.md');
ok(strpos($real, trim(str_replace("\r\n", "\n", $a))) !== false, 'la copia del tema es igual a N8N/cerebro-at/cerebro-at.md');

echo "-- formato del cliente\n";
$datos = ['ficha' => ['nombre' => 'Ana', 'empresa' => 'Panadería Sol', 'rubro' => 'Panes', 'tipo' => 'cliente', 'estado' => 'activo'],
	'planes' => [['proyecto' => 'Sitio', 'estado' => 'enviado', 'fecha_inicio' => '2026-10-01', 'hitos' => [['nombre' => 'Diseño', 'fecha' => '2026-11-01', 'estado' => 'listo']], 'necesitamos' => [['texto' => 'Logo', 'estado' => 'abierto']], 'alcance' => ['fase1' => ['Home'], 'mensual' => []]]],
	'historial' => [['fecha' => '2026-11-02', 'titulo' => 'Reunión']], 'contratos' => [['contract_number' => 'CT-1', 'monthly_amount' => '45000.00', 'currency' => 'CLP']],
	'entregables' => [['titulo' => 'Maqueta', 'estado' => 'revision', 'versiones' => [['numero' => 1, 'fecha' => '2026-11-03', 'mensaje' => 'Primera']], 'notas' => [['autor' => 'cliente', 'fecha' => '2026-11-04', 'texto' => 'Me gusta']]]]];
$sec = at_mx_secciones_cliente($datos);
$txt = at_mx_texto($sec)['texto'];
ok(strpos($txt, 'Nombre: Ana') !== false && strpos($txt, 'Hito: Diseño (2026-11-01) [listo]') !== false && strpos($txt, 'Necesitamos de ti: Logo') !== false && strpos($txt, 'Nota del cliente (2026-11-04): Me gusta') !== false && strpos($txt, 'Contrato: CT-1') !== false, 'las secciones del cliente se leen bien');
ok(strpos($txt, '## SU CUENTA') < strpos($txt, '## SU PLAN DE TRABAJO') && strpos($txt, '## SU PLAN DE TRABAJO') < strpos($txt, '## HISTORIAL RECIENTE'), 'lo vigente va antes que el historial');
ok(strpos($txt, 'SUS PROPUESTAS') === false, 'sin datos no hay sección vacía');

echo $fallas ? "\n$fallas FALLAS\n" : "\nTODO OK\n";
exit($fallas ? 1 : 0);
