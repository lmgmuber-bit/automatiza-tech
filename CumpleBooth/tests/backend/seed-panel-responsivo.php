<?php
// Siembra para la prueba responsiva del panel (AT-CUMPLECLICK-029): 8 fiestas de ejemplo, nombres inventados.
// Se corre solo desde panel-responsivo.cjs, con base SQLite desechable y variables de entorno efímeras.
if (PHP_SAPI !== 'cli') { exit(2); }
$root = getenv('CC_AUDIT_ROOT');
require $root . '/public/lib.php';
require $root . '/tests/backend/_migraciones.php';
cb_test_migrar_todo(cb_pdo());
$pdo = cb_pdo();
$now = gmdate('Y-m-d H:i:s');
$hoy = new DateTimeImmutable('now', new DateTimeZone('America/Santiago'));
$inv = static fn(int $n) => array_map(static fn($i) => ['name' => 'Invitado Ejemplo ' . $i, 'g' => $i % 2 ? 'f' : 'm'], range(1, $n));
$fiesta = static fn(string $nombre, string $tema, int $dias, array $extra = []) => array_merge([
    'nombre' => $nombre, 'tema' => $tema, 'fecha' => $hoy->modify(($dias >= 0 ? '+' : '') . $dias . ' day')->format('Y-m-d'),
    'activa' => true, 'creada' => $now, 'service_plan' => 'full', 'edad' => 6, 'event_type' => 'child_birthday',
    'gallery_enabled' => true, 'galeriaPin' => '9182', 'invitados' => [],
], $extra);
$nombreLargo = 'Celebración de ejemplo con un nombre muy largo para medir el desborde del panel ' . str_repeat('Alfa Beta ', 8);
$nombreLargo = mb_substr($nombreLargo, 0, 160);
$parties = [
    'ej-lucia-hielo'      => $fiesta('Lucía Ejemplo', 'hielo', 6, ['invitados' => $inv(12)]),
    'ej-bruno-spidey'     => $fiesta('Bruno Ejemplo', 'spidey', 13, ['invitados' => $inv(5)]),
    'ej-bebe-nube'        => $fiesta('Bebé de Familia Ejemplo', 'baby-nube', 27, ['event_type' => 'baby_shower', 'edad' => 0]),
    'ej-adulta-pop'       => $fiesta('Cumpleaños Adulto Ejemplo', 'adulto-coqueteria-pop', 34, ['event_type' => 'adult_birthday', 'edad' => 40]),
    'ej-nombre-largo'     => $fiesta($nombreLargo, 'carreras', 41, ['invitados' => $inv(3)]),
    'ej-pasada-dinos'     => $fiesta('Tomás Ejemplo', 'dinos', -10, ['activa' => false, 'invitados' => $inv(8)]),
    'ej-pasada-safari'    => $fiesta('Baby Shower Pasado Ejemplo', 'baby-safari', -30, ['event_type' => 'baby_shower', 'activa' => false, 'edad' => 0]),
    'ej-casa-munecas'     => $fiesta('Isabel Ejemplo', 'casa-munecas', 20, ['invitados' => $inv(10)]),
];
if (!cb_save_parties(['parties' => $parties])) { throw new RuntimeException('No se pudieron crear las fiestas de ejemplo'); }
foreach (['ej-lucia-hielo', 'ej-bruno-spidey', 'ej-casa-munecas'] as $slug) {
    $id = cb_party_db_id($slug);
    cb_save_party_contacts($slug, [['name' => 'Contacto de Ejemplo', 'email' => 'cliente@example.invalid', 'phone' => '+56900000000', 'relationship' => 'familiar']]);
    cb_save_party_billing($slug, ['price_total' => 99990, 'discount_percent' => 50, 'deposit_amount' => 15000, 'payment_note' => 'Registro de ejemplo']);
    cb_create_invitation(['party_id' => $id, 'theme_slug' => $parties[$slug]['tema'], 'admin_label' => 'Invitación de ejemplo', 'birthday_person_name' => $parties[$slug]['nombre'],
        'event_type' => 'child_birthday', 'event_date' => $parties[$slug]['fecha'], 'event_time' => '16:00', 'address' => 'Salón de Ejemplo, Comuna Ejemplo', 'message' => 'Te esperamos en esta celebración de ejemplo.']);
    cb_event_profile_ensure($id);
    cb_album_ensure($id);
}
$hayUsuarios = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='cc_admin_users'")->fetchColumn() > 0;
if ($hayUsuarios) {
    require_once $root . '/public/lib.admin-usuarios.php';
    $s = $pdo->prepare('INSERT INTO cc_admin_users(email,nombre,password_hash,rol,activo,debe_cambiar,modulos,created_at,updated_at) VALUES(?,?,?,?,1,0,?,?,?)');
    $s->execute(['operador@example.invalid', 'Operador de Ejemplo', password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT), 'operador', json_encode(['fotos', 'carteles']), $now, $now]);
    cb_admin_asignar_fiestas((int) $pdo->lastInsertId(), ['ej-lucia-hielo']);
}
for ($i = 1; $i <= 4; $i++) {
    cb_create_lead(['nombre' => 'Solicitud de Ejemplo ' . $i, 'email' => 'consulta' . $i . '@example.invalid', 'telefono' => '+56900000000', 'tipo' => 'Cumpleaños',
        'fecha' => $hoy->modify('+30 day')->format('Y-m-d'), 'comuna' => 'Comuna Ejemplo', 'mensaje' => 'Cotización de ejemplo.', 'consentimiento' => true, 'website' => ''], '127.0.0.1', 'QA');
}
try {
    $pdo->prepare('INSERT INTO cc_finanzas(fecha,tipo,categoria,descripcion,monto,unidades,party_slug,nota,created_at) VALUES(?,?,?,?,?,?,?,?,?)')
        ->execute([$hoy->format('Y-m-d'), 'egreso', 'insumos', 'Material de ejemplo', 10000, 5, 'ej-lucia-hielo', 'Datos sintéticos', $now]);
} catch (Throwable $e) { /* tabla de finanzas ausente: no bloquea la medición */ }
try {
    require_once $root . '/public/lib.acceptance.php';
    cb_create_plan_acceptance($parties['ej-lucia-hielo'] + ['public_slug' => 'ej-lucia-hielo'], ['client_name' => 'Contacto de Ejemplo', 'client_email' => 'cliente@example.invalid',
        'client_phone' => '', 'expires_days' => 14, 'summary' => ['plan_name' => 'Plan Premium', 'price_total' => '49995', 'event_date' => $parties['ej-lucia-hielo']['fecha']]], 'qa');
} catch (Throwable $e) { /* sin aceptación: la pantalla se mide vacía */ }
echo "FIXTURE_READY\n";
