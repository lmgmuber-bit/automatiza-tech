<?php
/** Funciones puras de la lista de fiestas del panel (AT-CUMPLECLICK-029, tarea A5): sin base ni sesión. */
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__, 2) . '/public/lib.php';
require dirname(__DIR__, 2) . '/public/admin/_fiestas.php';

$checks = 0; $failures = 0;
function chk(bool $ok, string $msg): void { global $checks, $failures; $checks++; if (!$ok) { $failures++; echo "FAIL: $msg\n"; } }
function mostrar($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE); }

// ── admin_fiesta_acciones ───────────────────────────────────────────────────────────────────
$claves = ['editar','galeria','carteles','mensajes','juegos','album','invitaciones','aceptacion','perfil','invitados','comprobante','duplicar','eliminar','borrar_fotos','juegos_interruptor'];
$todo = array_fill_keys($claves, true);
$a = admin_fiesta_acciones($todo);
chk($a['visibles'] === ['editar','galeria','carteles'], 'todo: visibles ' . mostrar($a['visibles']));
chk(($a['grupos']['antes'] ?? null) === ['invitaciones','mensajes','aceptacion'], 'todo: antes ' . mostrar($a['grupos']['antes'] ?? null));
chk(($a['grupos']['durante'] ?? null) === ['juegos','juegos_interruptor','perfil','invitados'], 'todo: durante ' . mostrar($a['grupos']['durante'] ?? null));
chk(($a['grupos']['despues'] ?? null) === ['album','comprobante'], 'todo: despues ' . mostrar($a['grupos']['despues'] ?? null));
chk(($a['grupos']['ficha'] ?? null) === ['copiar','abrir','duplicar','borrar_fotos','eliminar'], 'todo: ficha ' . mostrar($a['grupos']['ficha'] ?? null));

$op = admin_fiesta_acciones(['galeria' => true, 'borrar_fotos' => true, 'mensajes' => true, 'juegos' => true, 'juegos_interruptor' => true]);
chk($op['visibles'] === ['galeria','mensajes','juegos'], 'operador: visibles ' . mostrar($op['visibles']));
chk(!isset($op['grupos']['antes']) && !isset($op['grupos']['despues']), 'operador: sin antes ni despues ' . mostrar(array_keys($op['grupos'])));
chk(($op['grupos']['durante'] ?? null) === ['juegos_interruptor'], 'operador: durante ' . mostrar($op['grupos']['durante'] ?? null));
chk(($op['grupos']['ficha'] ?? null) === ['copiar','abrir','borrar_fotos'], 'operador: ficha ' . mostrar($op['grupos']['ficha'] ?? null));

$nada = admin_fiesta_acciones(array_fill_keys($claves, false));
chk($nada['visibles'] === [], 'nada: visibles vacío');
chk($nada['grupos'] === ['ficha' => ['copiar','abrir']], 'nada: grupos ' . mostrar($nada['grupos']));
$vacio = admin_fiesta_acciones([]);
chk($vacio['grupos'] === ['ficha' => ['copiar','abrir']], 'sin mapa: igual que todo en false');

// ── admin_fiestas_filtrar ───────────────────────────────────────────────────────────────────
$hoy = '2026-11-30';
$fiestas = [
    'cumple-futura' => ['event_type' => 'child_birthday', 'fecha' => '2026-12-20', 'admin_label' => 'Cumple futuro', 'birthday_person_name' => 'Ana'],
    'cumple-pasada' => ['event_type' => 'child_birthday', 'fecha' => '2026-09-13', 'admin_label' => 'Cumple pasado', 'birthday_person_name' => 'Luis'],
    'baby-futura'   => ['event_type' => 'baby_shower', 'fecha' => '2027-01-10', 'admin_label' => 'Baby de prueba', 'birthday_person_name' => 'Bebé'],
    'adulto-sin'    => ['event_type' => 'adult_birthday', 'fecha' => '', 'admin_label' => 'Adulto sin fecha', 'birthday_person_name' => 'Marta'],
    'tipo-vacio'    => ['event_type' => '', 'fecha' => '2026-12-01', 'admin_label' => 'Sin tipo', 'birthday_person_name' => 'Pía'],
    'adulto-pasado' => ['event_type' => 'adult_birthday', 'fecha' => '2026-08-01', 'admin_label' => 'Gala vieja', 'birthday_person_name' => 'Ñandú Ríos'],
];
$claves_de = static fn(array $r): array => array_keys($r);
chk(count(admin_fiestas_filtrar($fiestas, 'todas', '', $hoy)) === 6, 'todas → 6');
chk($claves_de(admin_fiestas_filtrar($fiestas, 'todas', '', $hoy)) === array_keys($fiestas), 'todas conserva claves y orden');
chk($claves_de(admin_fiestas_filtrar($fiestas, 'cumple', '', $hoy)) === ['cumple-futura', 'tipo-vacio'], 'cumple → futura y tipo vacío');
chk($claves_de(admin_fiestas_filtrar($fiestas, 'baby', '', $hoy)) === ['baby-futura'], 'baby → 1');
chk($claves_de(admin_fiestas_filtrar($fiestas, 'adultos', '', $hoy)) === ['adulto-sin'], 'adultos → la sin fecha');
chk($claves_de(admin_fiestas_filtrar($fiestas, 'terminadas', '', $hoy)) === ['cumple-pasada', 'adulto-pasado'], 'terminadas → 2');
chk(count(admin_fiestas_filtrar($fiestas, 'x', '', $hoy)) === 6, "tipo 'x' → 6");
chk($claves_de(admin_fiestas_filtrar($fiestas, 'todas', 'nandu', $hoy)) === ['adulto-pasado'], "q 'nandu' → Ñandú");
chk($claves_de(admin_fiestas_filtrar($fiestas, 'todas', 'ÑANDÚ', $hoy)) === ['adulto-pasado'], 'q con mayúsculas y tildes');
chk($claves_de(admin_fiestas_filtrar($fiestas, 'todas', 'gala', $hoy)) === ['adulto-pasado'], 'q busca en el nombre de la fiesta');
chk(count(admin_fiestas_filtrar($fiestas, 'todas', '%', $hoy)) === 0, "q '%' → 0");
chk(count(admin_fiestas_filtrar($fiestas, 'todas', '<script>', $hoy)) === 0, "q '<script>' → 0");
chk($claves_de(admin_fiestas_filtrar($fiestas, 'adultos', 'marta', $hoy)) === ['adulto-sin'], 'tipo y búsqueda juntos');
chk(admin_fiestas_filtrar([], 'cumple', 'x', $hoy) === [], 'lista vacía');

// ── admin_fecha_corta ───────────────────────────────────────────────────────────────────────
chk(admin_fecha_corta('2026-09-13') === '13 sep 2026', 'fecha corta ' . admin_fecha_corta('2026-09-13'));
chk(admin_fecha_corta('2027-01-05') === '5 ene 2027', 'día sin cero: ' . admin_fecha_corta('2027-01-05'));
chk(admin_fecha_corta('') === 'Sin fecha', 'vacía');
chk(admin_fecha_corta('basura') === 'Sin fecha', 'inválida');
chk(admin_fecha_corta('2026-13-45') === 'Sin fecha', 'imposible');

echo $failures ? "FALLÓ: $failures de $checks\n" : "OK $checks/$checks\n";
exit($failures ? 1 : 0);
