<?php
/**
 * admin/_marco.php — el encabezado y el menú únicos del backoffice (AT-CUMPLECLICK-029).
 *
 * Cada página lo carga después de `_acceso.php`:
 *   echo admin_marco_abrir('fiestas', 'Fiestas', ['subtitulo' => '5 activas', 'acciones' => $html]);
 *   ... contenido ...
 *   echo admin_marco_cerrar();
 *
 * `admin_menu()` no depende de la sesión: recibe el usuario, así se prueba en CLI. Quién ve qué
 * es exactamente lo que decidía `admin_nav()`; el marco no cambia permisos.
 */
require_once __DIR__ . '/_iconos.php';
require_once __DIR__ . '/../lib.admin-usuarios.php';

function admin_marco_h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** El título de la pestaña del navegador. */
function admin_titulo_pestana(string $pagina): string
{
    $pagina = trim($pagina);
    return $pagina === '' ? 'CumpleClick Admin' : 'CumpleClick Admin · ' . $pagina;
}

/**
 * Los bloques del menú ya filtrados por permisos. Un bloque sin opciones no se devuelve.
 * @return array<int, array{titulo: string, opciones: array<int, array{clave: string, texto: string, href: string, icono: string, contador: int}>}>
 */
function admin_menu(array $usuario, int $solicitudesNuevas = 0): array
{
    $super = ($usuario['rol'] ?? '') === 'super';
    $puede = static fn(string $modulo): bool => cb_admin_usuario_puede($usuario, $modulo);
    $op = static fn(string $clave, string $texto, string $href, string $icono, int $contador = 0): array
        => ['clave' => $clave, 'texto' => $texto, 'href' => $href, 'icono' => $icono, 'contador' => $contador];

    $diaADia = [$op('fiestas', 'Fiestas', 'index.php', 'confetti')];
    if ($puede('ferias')) { $diaADia[] = $op('ferias', 'Eventos', 'ferias.php', 'tent'); }
    if ($puede('agenda')) { $diaADia[] = $op('agenda', 'Agenda', 'agenda.php', 'calendar-dots'); }
    if ($super) { $diaADia[] = $op('leads', 'Solicitudes', 'leads.php', 'tray', max(0, $solicitudesNuevas)); }

    $material = [];
    if ($super) {
        $material[] = $op('temas', 'Temáticas', 'index.php?view=temas', 'palette');
        $material[] = $op('mensajes', 'Mensajes', 'mensajes.php', 'chat-circle-dots');
        $material[] = $op('marketing', 'Contenido', 'contenido.php', 'megaphone');
        $material[] = $op('marca', 'Datos de la marca', 'marca.php', 'seal-check');
    } elseif (in_array('mensajes', $usuario['modulos'] ?? [], true) && !empty($usuario['fiestas'])) {
        $material[] = $op('mensajes', 'Mensajes', 'mensajes.php?p=' . rawurlencode((string) $usuario['fiestas'][0]), 'chat-circle-dots');
    }

    $negocio = [];
    if ($super) {
        $negocio[] = $op('finanzas', 'Finanzas', 'finanzas.php', 'chart-line-up');
        $negocio[] = $op('planes', 'Planes', 'planes.php', 'tag');
        $negocio[] = $op('usuarios', 'Usuarios', 'usuarios.php', 'users-three');
        $negocio[] = $op('ajustes', 'Ajustes', 'ajustes.php', 'gear-six');
    }

    $bloques = [];
    foreach ([['Día a día', $diaADia], ['Material', $material], ['Negocio', $negocio]] as [$titulo, $opciones]) {
        if ($opciones) { $bloques[] = ['titulo' => $titulo, 'opciones' => $opciones]; }
    }
    return $bloques;
}

/** Solicitudes nuevas, como las contaba `admin_nav()`: solo el superadministrador y solo con base. */
function admin_marco_solicitudes_nuevas(array $usuario): int
{
    if (($usuario['rol'] ?? '') !== 'super' || cb_storage_mode() !== 'db') {
        return 0;
    }
    try {
        return (int) cb_pdo()->query("SELECT COUNT(*) FROM cc_leads WHERE status = 'new'")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** El campo CSRF de la página, o el mismo campo armado con la sesión si la página no lo define. */
function admin_marco_csrf(): string
{
    if (function_exists('admin_csrf_field')) {
        return admin_csrf_field();
    }
    return '<input type="hidden" name="csrf" value="' . admin_marco_h($_SESSION['csrf'] ?? '') . '">';
}

/**
 * Abre el marco: barra del celular, menú y `<main>`. Devuelve HTML.
 * @param array{subtitulo?: string, acciones?: string} $op `acciones` ya viene escapado.
 */
function admin_marco_abrir(string $activa, string $titulo, array $op = []): string
{
    $usuario = admin_usuario_actual();
    $menu = admin_menu($usuario, admin_marco_solicitudes_nuevas($usuario));

    $h = '<script>document.documentElement.classList.add("js")</script>';
    $h .= '<div class="marco">';
    $h .= '<header class="marco-barra">'
        . '<img class="marco-isotipo" src="../brand/cumpleclick-mark.svg" alt="" width="32" height="32">'
        . '<span class="marco-barra-titulo">' . admin_marco_h($titulo) . '</span>'
        . '<button type="button" class="marco-boton" data-abre="marco-menu" aria-controls="marco-menu" aria-expanded="false">'
        . admin_icono('list') . '<span>Menú</span></button>'
        . '</header>';

    $h .= '<nav id="marco-menu" class="marco-menu" aria-label="Menú del panel">';
    $h .= '<div class="marco-menu-cabeza">'
        . '<span class="marco-marca"><img src="../brand/cumpleclick-mark.svg" alt="" width="32" height="32">CumpleClick</span>'
        . '<button type="button" class="marco-boton marco-cerrar" data-cierra>'
        . admin_icono('x') . '<span>Cerrar</span></button>'
        . '</div>';
    foreach ($menu as $bloque) {
        $h .= '<p class="marco-grupo">' . admin_marco_h($bloque['titulo']) . '</p>';
        foreach ($bloque['opciones'] as $o) {
            $esta = $o['clave'] === $activa;
            $h .= '<a class="marco-item' . ($esta ? ' activa' : '') . '" href="' . admin_marco_h($o['href']) . '"'
                . ($esta ? ' aria-current="page"' : '') . '>'
                . admin_icono($o['icono']) . '<span>' . admin_marco_h($o['texto']) . '</span>'
                . ($o['contador'] > 0 ? '<b class="marco-contador">' . (int) $o['contador'] . '</b>' : '')
                . '</a>';
        }
    }
    $h .= '<div class="marco-pie"><div class="marco-quien">';
    if ((int) $usuario['id'] === 0) {
        $h .= '<span class="marco-nombre">Clave maestra</span>';
    } else {
        $h .= '<span class="marco-nombre">' . admin_marco_h($usuario['nombre']) . '</span>'
            . '<a class="marco-perfil" href="perfil.php">' . admin_icono('user-circle') . 'Mi perfil</a>';
    }
    $h .= '</div><form method="post" action="index.php">'
        . admin_marco_csrf() . '<input type="hidden" name="action" value="logout">'
        . '<button type="submit" class="marco-boton">' . admin_icono('sign-out') . '<span>Salir</span></button>'
        . '</form></div></nav>';

    $h .= '<main class="marco-contenido"><div class="marco-titulo"><div>'
        . '<h1>' . admin_marco_h($titulo) . '</h1>'
        . (!empty($op['subtitulo']) ? '<p class="marco-subtitulo">' . admin_marco_h($op['subtitulo']) . '</p>' : '')
        . '</div>'
        . (!empty($op['acciones']) ? '<div class="marco-acciones">' . $op['acciones'] . '</div>' : '')
        . '</div>';
    return $h;
}

/** Cierra `<main>` y el contenedor, y carga el script del marco. */
function admin_marco_cerrar(): string
{
    $version = (int) @filemtime(__DIR__ . '/marco.js');
    return '</main></div><script src="marco.js?v=' . $version . '" defer></script>';
}
