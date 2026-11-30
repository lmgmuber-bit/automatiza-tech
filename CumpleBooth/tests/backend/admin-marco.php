<?php
/** Marco común del panel: menú por bloques filtrado por rol (admin_menu), sin sesión ni base. */
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__ . '/_aislamiento-local.php';
$file = dirname(__DIR__, 2) . '/public/admin/_marco.php';
if (!is_file($file)) { echo "FAIL: falta public/admin/_marco.php\n"; exit(1); }
require $file;
$checks = 0; $failures = 0;
function chk(bool $ok, string $msg): void { global $checks, $failures; $checks++; if (!$ok) { $failures++; echo "FAIL: $msg\n"; } }
function claves(array $bloques): string
{
    return implode(' | ', array_map(static fn(array $b): string => implode(', ', array_column($b['opciones'], 'clave')), $bloques));
}
function opcion(array $bloques, string $clave): ?array
{
    foreach ($bloques as $b) { foreach ($b['opciones'] as $o) { if ($o['clave'] === $clave) { return $o; } } }
    return null;
}

$super = cb_admin_usuario_maestro();
$m = admin_menu($super);
chk(claves($m) === 'fiestas, ferias, agenda, leads | temas, mensajes, marketing, marca | finanzas, planes, usuarios, ajustes', 'super: ' . claves($m));
chk(count($m) === 3, 'super: tres bloques');
chk(opcion($m, 'leads')['contador'] === 0, 'super sin solicitudes: contador 0');
chk(opcion(admin_menu($super, 3), 'leads')['contador'] === 3, 'super con 3 nuevas: contador 3');
chk(opcion($m, 'ferias')['href'] === 'ferias.php' && opcion($m, 'temas')['href'] === 'index.php?view=temas', 'destinos de Eventos y Temáticas');
chk(opcion($m, 'marketing')['href'] === 'contenido.php', 'Contenido va a contenido.php');
foreach ($m as $b) { foreach ($b['opciones'] as $o) {
    chk(array_keys($o) === ['clave', 'texto', 'href', 'icono', 'contador'], 'forma de ' . $o['clave']);
    chk($o['texto'] !== '' && $o['icono'] !== '' && admin_icono($o['icono']) !== '', 'texto e ícono válido de ' . $o['clave']);
} }

$op = ['id' => 7, 'nombre' => 'Op', 'rol' => 'operador', 'activo' => true, 'debe_cambiar' => false,
    'modulos' => ['fotos', 'agenda', 'mensajes', 'marketing'], 'fiestas' => ['qa-evento']];
$m = admin_menu($op, 5);
chk(claves($m) === 'fiestas, agenda | mensajes', 'operador con módulos: ' . claves($m));
chk(opcion($m, 'mensajes')['href'] === 'mensajes.php?p=qa-evento', 'mensajes del operador lleva su fiesta');
chk(opcion($m, 'marketing') === null, 'operador no ve marketing');
chk(opcion($m, 'leads') === null, 'operador no ve solicitudes aunque haya nuevas');

$m = admin_menu(['modulos' => [], 'fiestas' => []] + $op);
chk(claves($m) === 'fiestas' && count($m) === 1, 'operador sin módulos ni fiestas: ' . claves($m));
$m = admin_menu(['modulos' => ['mensajes'], 'fiestas' => []] + $op);
chk(claves($m) === 'fiestas', 'mensajes sin fiesta no se ofrece: ' . claves($m));
$m = admin_menu(['modulos' => ['ferias'], 'fiestas' => []] + $op);
chk(claves($m) === 'fiestas, ferias', 'operador con ferias: ' . claves($m));

// Dibujo del marco (con un usuario fijo en lugar de la sesión).
$GLOBALS['ccPruebaUsuario'] = $super;
function admin_usuario_actual(): array { return $GLOBALS['ccPruebaUsuario']; }
$_SESSION['csrf'] = 'tok-prueba';
$html = admin_marco_abrir('agenda', 'Agenda <b>', ['subtitulo' => 'Tres citas', 'acciones' => '<a class="x">Nueva</a>']);
chk(strpos($html, 'classList.add("js")') !== false, 'agrega la clase js');
chk(strpos($html, '<nav id="marco-menu"') !== false && strpos($html, 'data-abre="marco-menu"') !== false, 'nav y botón de apertura');
chk(substr_count($html, 'aria-current="page"') === 1 && preg_match('/class="marco-item activa" href="agenda.php" aria-current="page"/', $html) === 1, 'solo la activa lleva aria-current y clase activa');
chk(strpos($html, 'Agenda &lt;b&gt;') !== false && strpos($html, 'Agenda <b>') === false, 'título escapado');
chk(strpos($html, '<a class="x">Nueva</a>') !== false, 'acciones sin escapar de nuevo');
chk(strpos($html, 'name="action" value="logout"') !== false && strpos($html, 'name="csrf" value="tok-prueba"') !== false, 'Salir por POST con CSRF');
chk(strpos($html, 'Clave maestra') !== false && strpos($html, 'perfil.php') === false, 'clave maestra sin enlace a perfil');
$GLOBALS['ccPruebaUsuario'] = $op;
$html = admin_marco_abrir('fiestas', 'Fiestas');
chk(strpos($html, 'href="perfil.php"') !== false && strpos($html, '>Op<') !== false, 'operador con Mi perfil');
chk(strpos($html, 'leads.php') === false && strpos($html, 'usuarios.php') === false, 'operador sin opciones de super');
$cierre = admin_marco_cerrar();
chk(preg_match('#</main></div><script src="marco\.js\?v=\d+" defer></script>#', $cierre) === 1, 'cierre con marco.js versionado');

chk(admin_titulo_pestana('Agenda') === 'CumpleClick Admin · Agenda', 'título de pestaña');
chk(admin_titulo_pestana('') === 'CumpleClick Admin', 'título de pestaña vacío');

$js = (string) file_get_contents(dirname(__DIR__, 2) . '/public/admin/marco.js');
chk($js !== '' && strpos($js, '<?') === false, 'marco.js existe y sin etiqueta PHP');
$css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/admin/_style.css.php');
chk(strpos($css, '/* ── Marco 2026-11 ── */') !== false, 'bloque CSS del marco presente');
chk(strpos($css, "<?") === false && stripos($css, '</style>') === false, 'CSS sin etiqueta PHP ni </style>');
$marco = (string) file_get_contents($file);
chk(stripos($marco, 'CumpleBooth') === false, 'sin «CumpleBooth» en el marco');
echo $failures ? "FALLÓ: $failures de $checks\n" : "OK $checks/$checks\n";
exit($failures ? 1 : 0);
