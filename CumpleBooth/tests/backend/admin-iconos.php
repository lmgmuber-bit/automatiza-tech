<?php
/** Íconos Phosphor del panel (admin_icono); sin base de datos ni secretos. */
if (PHP_SAPI !== 'cli') { exit(2); }
$file = dirname(__DIR__, 2) . '/public/admin/_iconos.php';
if (!is_file($file)) { echo "FAIL: falta public/admin/_iconos.php\n"; exit(1); }
require $file;
$checks = 0; $failures = 0;
function chk(bool $ok, string $msg): void { global $checks, $failures; $checks++; if (!$ok) { $failures++; echo "FAIL: $msg\n"; } }
$nombres = ['confetti','tent','calendar-dots','tray','palette','chat-circle-dots','megaphone','seal-check','chart-line-up','tag','users-three','gear-six','user-circle','sign-out','list','x','dots-three','pencil-simple','images','qr-code','game-controller','book-open','envelope-simple','signature','power','star','user-plus','receipt','copy','arrow-square-out','copy-simple','trash','graduation-cap','buildings','plus','check','warning','arrow-left','magnifying-glass','download-simple','lock','link','caret-right','phone','image','video','arrow-clockwise','caret-up','caret-down'];
foreach ($nombres as $n) {
    $s = admin_icono($n);
    chk(strpos($s, '<svg') === 0, "$n empieza por <svg");
    chk(strpos($s, 'viewBox="0 0 256 256"') !== false, "$n trae viewBox");
}
$t = admin_icono('trash');
chk(strpos($t, 'aria-hidden="true"') !== false, 'decorativo con aria-hidden');
chk(strpos($t, 'role=') === false, 'decorativo sin role');
$e = admin_icono('trash', 24, 'Eliminar "x"');
chk(strpos($e, 'role="img"') !== false, 'con etiqueta: role=img');
chk(strpos($e, 'width="24"') !== false, 'con etiqueta: width 24');
chk(strpos($e, 'aria-label="Eliminar &quot;x&quot;"') !== false, 'con etiqueta: aria-label escapada');
chk(strpos($e, 'aria-hidden') === false, 'con etiqueta: sin aria-hidden');
$prev = ini_set('error_log', sys_get_temp_dir() . '/cb-iconos-test.log');
chk(admin_icono('no-existe') === '', 'nombre desconocido devuelve vacío');
@unlink(sys_get_temp_dir() . '/cb-iconos-test.log');
$resto = substr((string)file_get_contents($file), 5);
chk(strpos($resto, '<?') === false, 'sin etiqueta PHP tras la primera línea');
echo $failures ? "FALLÓ: $failures de $checks\n" : "OK $checks/$checks\n";
exit($failures ? 1 : 0);
