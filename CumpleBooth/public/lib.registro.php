<?php
/**
 * lib.registro.php — Registro Civil del Jardín (AT-CUMPLECLICK-027, 2026-11-09).
 *
 * Un simulacro de actividad infantil: un tótem entrega números y una cabina atiende, saca la foto y emite un carnet
 * de juego. Cuelga de una FERIA (lib.ferias.php): el número F-### y el nombre viven en `cc_feria_fotos`, así la galería
 * y la reimpresión 10×15 del admin sirven tal cual. Acá solo está la fila de espera (`cc_registro_turnos`, migración 029).
 *
 * El acceso no usa sesión: el enlace de cada tablet lleva `k`, derivada del slug con HMAC (`cb_registro_clave`).
 * La fila de espera con nombres solo se entrega a la cabina. El tótem recibe el nombre de quien está siendo llamado, para
 * anunciarlo en voz alta, y la lista cerrada de niños cuando alguien va a elegir su nombre (cc_registro_personas, migración 030).
 */
require_once __DIR__ . '/lib.ferias.php';

const CB_REGISTRO_PROPOSITO = 'registro-civil';
const CB_REGISTRO_TRAMITES = ['cedula' => 'A', 'nacimiento' => 'B', 'amistad' => 'C', 'funcionaria' => 'F', 'cine' => 'D'];
/** Trámites que solo pide la cabina y entran directo a atención, sin número del tótem: la credencial y el afiche de cine (13-nov-2026). */
const CB_REGISTRO_DIRECTOS = ['funcionaria', 'cine'];
const CB_REGISTRO_FILA_MAX = 30;
const CB_REGISTRO_TIPOS = ['nino', 'funcionaria'];
const CB_REGISTRO_LISTA_MAX = 60;

/** ¿Existe la tabla de turnos? Antes de la migración 029 no hay registro. */
function cb_registro_listo(): bool
{
    static $listo = null;
    if ($listo !== null) {
        return $listo;
    }
    if (!cb_ferias_listo()) {
        return $listo = false;
    }
    try {
        cb_pdo()->query('SELECT 1 FROM cc_registro_turnos LIMIT 1')->fetchAll();
        cb_pdo()->query('SELECT 1 FROM cc_registro_eventos LIMIT 1')->fetchAll();
        cb_pdo()->query('SELECT 1 FROM cc_registro_personas LIMIT 1')->fetchAll();
        return $listo = true;
    } catch (Throwable $e) {
        return $listo = false;
    }
}

const CB_REGISTRO_ROLES = ['totem', 'cabina'];

/** Clave de una tablet: 32 hex derivados del slug y del rol. Dos roles, dos claves: el tótem no puede actuar como cabina. */
function cb_registro_clave(string $slug, string $rol): string
{
    if (!in_array($rol, CB_REGISTRO_ROLES, true)) {
        throw new InvalidArgumentException('Rol de registro inválido.');
    }
    return substr(cb_hmac($slug, CB_REGISTRO_PROPOSITO . '-' . $rol), 0, 32);
}

/** El rol que corresponde a una clave ('totem' | 'cabina'), o null. Compara contra las dos para no filtrar cuál falló. */
function cb_registro_rol_de_clave(string $slug, string $k): ?string
{
    $rol = null;
    foreach (CB_REGISTRO_ROLES as $candidato) {
        if ($k !== '' && hash_equals(cb_registro_clave($slug, $candidato), $k)) {
            $rol = $candidato;
        }
    }
    return $rol;
}

/** La clave que mandó la tablet, siempre por cabecera (nunca en la URL, que queda en historiales y registros). */
function cb_registro_clave_de_cabecera(): string
{
    return trim((string) ($_SERVER['HTTP_X_REGISTRO_KEY'] ?? ''));
}

/**
 * ¿Esta feria es un evento de Registro Civil? La marca vive en `cc_registro_eventos` y no depende de que haya turnos: así
 * el selector abierto, la subida sin turno y el Álbum quedan cerrados desde que se activa, y siguen cerrados después del
 * borrado. Falla CERRADO: sin la tabla (migración 029 sin aplicar) no hay evento, pero cualquier otro error cuenta como "sí".
 */
function cb_registro_es_evento(int $feriaId): bool
{
    try {
        $st = cb_pdo()->prepare('SELECT 1 FROM cc_registro_eventos WHERE feria_id = ? LIMIT 1');
        $st->execute([$feriaId]);
        return (bool) $st->fetchColumn();
    } catch (PDOException $e) {
        if (preg_match('/no such table|doesn.t exist|base table or view not found/i', $e->getMessage())) {
            return false;
        }
        error_log('CumpleClick registro es_evento: ' . $e->getMessage());
        return true;
    }
}

/** Marca una feria como Registro Civil (idempotente). Lo llama el botón del admin. */
function cb_registro_activar(int $feriaId): bool
{
    if (!cb_registro_listo() || cb_feria_por_id($feriaId) === null) {
        return false;
    }
    if (cb_registro_es_evento($feriaId)) {
        return true;
    }
    try {
        cb_pdo()->prepare('INSERT INTO cc_registro_eventos (feria_id, created_at) VALUES (?, ?)')->execute([$feriaId, gmdate('Y-m-d H:i:s')]);
    } catch (PDOException $e) {
        if ((string) $e->getCode() !== '23000') { throw $e; }   // otra pestaña la activó a la vez
    }
    return true;
}

/** Ventana de operación: desde el día anterior hasta el día siguiente a la feria (fecha de Chile). */
function cb_registro_en_plazo(array $feria, ?DateTimeImmutable $ahora = null): bool
{
    $zona = new DateTimeZone('America/Santiago');
    $hoy = ($ahora ?? new DateTimeImmutable('now', $zona))->setTimezone($zona)->format('Y-m-d');
    $dia = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $feria['fecha'], $zona);
    if ($dia === false) {
        return false;
    }
    return $hoy >= $dia->modify('-1 day')->format('Y-m-d') && $hoy <= $dia->modify('+1 day')->format('Y-m-d');
}

/**
 * Clave del enlace «Carnets para las funcionarias» (AT-CUMPLECLICK-027). Propósito propio y SIN entrar a CB_REGISTRO_ROLES:
 * así `cb_registro_rol_de_clave` jamás la reconoce y no sirve en registro-api.php ni en upload.php.
 */
function cb_registro_carnets_clave(string $slug): string
{
    return substr(cb_hmac($slug, CB_REGISTRO_PROPOSITO . '-carnets'), 0, 32);
}

/** PIN de 6 dígitos (con ceros a la izquierda) que las funcionarias escriben para ver los carnets. Sale del slug, no se guarda. */
function cb_registro_carnets_pin(string $slug): string
{
    $hex = cb_hmac($slug, CB_REGISTRO_PROPOSITO . '-carnets-pin');
    return str_pad((string) (hexdec(substr($hex, 0, 12)) % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Ventana de descarga de carnets: desde el día anterior hasta 7 días después de la feria (fecha de Chile). */
function cb_registro_carnets_en_plazo(array $feria, ?DateTimeImmutable $ahora = null): bool
{
    $zona = new DateTimeZone('America/Santiago');
    $hoy = ($ahora ?? new DateTimeImmutable('now', $zona))->setTimezone($zona)->format('Y-m-d');
    $dia = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $feria['fecha'], $zona);
    if ($dia === false) {
        return false;
    }
    return $hoy >= $dia->modify('-1 day')->format('Y-m-d') && $hoy <= $dia->modify('+7 days')->format('Y-m-d');
}

/**
 * Carnets emitidos de una feria, en orden de número: [{nombre, etiqueta, token}]. Solo turnos en `emitido` cuya foto
 * (el carnet ya compuesto, que la cabina sube a cc_photos) no esté borrada. `token` es el access_token de cc_photos.
 */
function cb_registro_carnets(int $feriaId): array
{
    $st = cb_pdo()->prepare("SELECT t.id, t.tramite, ff.numero, ff.nombre, ph.access_token
        FROM cc_registro_turnos t
        JOIN cc_feria_fotos ff ON ff.id = t.feria_foto_id
        JOIN cc_photos ph ON ph.id = ff.photo_id
        WHERE t.feria_id = ? AND t.estado = 'emitido' AND ph.deleted_at IS NULL
        ORDER BY ff.numero ASC");
    $st->execute([$feriaId]);
    $salida = [];
    foreach ($st->fetchAll() as $row) {
        $salida[] = [
            'nombre' => (string) $row['nombre'],
            'etiqueta' => cb_registro_etiqueta_con_dia((int) $feriaId, (int) $row['id'], (string) $row['tramite']),
            'token' => (string) $row['access_token'],
        ];
    }
    return $salida;
}

/**
 * Borra las voces con nombre de la feria (`n-<slug>-*.mp3`) y su bienvenida (`bienvenida-<slug>.mp3`) de voz-registro/.
 * Devuelve cuántos archivos borró. El slug se valida antes de armar cualquier ruta.
 */
function cb_registro_borrar_voces(string $slug): int
{
    if (!preg_match('/^[a-z0-9-]+$/', $slug)) {
        return 0;
    }
    $dir = __DIR__ . '/voz-registro/';
    // La huella son 16 hex: así el slug `luna` no se lleva las voces de la feria `luna-sur`.
    $archivos = array_filter(glob($dir . 'n-' . $slug . '-*.mp3') ?: [],
        static fn(string $a): bool => (bool) preg_match('/^n-' . preg_quote($slug, '/') . '-[0-9a-f]{16}\.mp3$/', basename($a)));
    $archivos[] = $dir . 'bienvenida-' . $slug . '.mp3';
    $borrados = 0;
    foreach ($archivos as $archivo) {
        if (is_file($archivo) && @unlink($archivo)) {
            $borrados++;
        }
    }
    return $borrados;
}

/**
 * ¿Puede la cabina subir una foto para este turno? Tiene que ser un turno de ESA feria, en atención y con la autorización
 * del apoderado ya guardada. Falla cerrado ante cualquier error.
 */
function cb_registro_turno_listo_para_foto(int $feriaId, $turno): bool
{
    if (!is_int($turno) && !(is_string($turno) && ctype_digit($turno))) {
        return false;
    }
    try {
        $fila = cb_registro_turno($feriaId, (int) $turno);
    } catch (Throwable $e) {
        error_log('CumpleClick registro turno_listo: ' . $e->getMessage());
        return false;
    }
    return $fila !== null && $fila['estado'] === 'atencion' && !empty($fila['autorizado_at']);
}

/** Etiqueta de cada foto de un evento de Registro Civil (A-001…), por id de cc_feria_fotos, para la galería del admin. */
function cb_registro_etiquetas_feria(int $feriaId): array
{
    $st = cb_pdo()->prepare('SELECT t.id, t.feria_foto_id, t.tramite FROM cc_registro_turnos t WHERE t.feria_id = ?');
    $st->execute([$feriaId]);
    $r = [];
    foreach ($st->fetchAll() as $row) {
        $r[(int) $row['feria_foto_id']] = cb_registro_etiqueta_con_dia($feriaId, (int) $row['id'], (string) $row['tramite']);
    }
    return $r;
}

/**
 * Número de cada turno dentro de su trámite y de su día, en hora de Chile: cada día parte en A-001, B-001, C-001, F-001
 * (Luis, 11-nov-2026: la actividad dura dos días). id del turno => [orden, dia 'dd-mm', fecha 'Y-m-d']. Se recalcula si falta un id.
 */
function cb_registro_ordenes(int $feriaId, int $turnoBuscado = 0): array
{
    static $cache = [];
    if (isset($cache[$feriaId]) && ($turnoBuscado === 0 || isset($cache[$feriaId][$turnoBuscado]))) {
        return $cache[$feriaId];
    }
    $st = cb_pdo()->prepare('SELECT id, tramite, created_at FROM cc_registro_turnos WHERE feria_id = ? ORDER BY id');
    $st->execute([$feriaId]);
    $zona = new DateTimeZone('America/Santiago');
    $utc = new DateTimeZone('UTC');
    $cuenta = [];
    $r = [];
    foreach ($st->fetchAll() as $row) {
        $d = (new DateTimeImmutable((string) $row['created_at'], $utc))->setTimezone($zona);
        $clave = $row['tramite'] . '|' . $d->format('Y-m-d');
        $cuenta[$clave] = ($cuenta[$clave] ?? 0) + 1;
        $r[(int) $row['id']] = ['orden' => $cuenta[$clave], 'dia' => $d->format('d-m'), 'fecha' => $d->format('Y-m-d')];
    }
    return $cache[$feriaId] = $r;
}

/** «A-001 · 12-11»: para la galería y los carnets de las funcionarias, donde se juntan los dos días. */
function cb_registro_etiqueta_con_dia(int $feriaId, int $turnoId, string $tramite): string
{
    $o = cb_registro_ordenes($feriaId, $turnoId)[$turnoId] ?? null;
    return $o ? cb_registro_etiqueta($tramite, (int) $o['orden']) . ' · ' . $o['dia'] : cb_registro_etiqueta($tramite, 0);
}

/** La cabina pide que el tótem repita la bienvenida: se anota la hora y el tótem la ve en su sondeo. Sin migración. */
function cb_registro_bienvenida_pedir(array $feria): int
{
    $ruta = cb_state_path('registro-bienvenida.json');
    $datos = is_file($ruta) ? (json_decode((string) file_get_contents($ruta), true) ?: []) : [];
    $ahora = (int) round(microtime(true) * 1000);
    $datos[(string) $feria['id']] = $ahora;
    file_put_contents($ruta, json_encode($datos), LOCK_EX);
    return $ahora;
}

function cb_registro_bienvenida_marca(array $feria): int
{
    try {
        $ruta = cb_state_path('registro-bienvenida.json');
        $datos = is_file($ruta) ? (json_decode((string) file_get_contents($ruta), true) ?: []) : [];
        return (int) ($datos[(string) $feria['id']] ?? 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function cb_registro_etiqueta(string $tramite, int $numero): string
{
    return (CB_REGISTRO_TRAMITES[$tramite] ?? 'A') . '-' . str_pad((string) $numero, 3, '0', STR_PAD_LEFT);
}

/** Fila de la base → turno con la etiqueta; el nombre solo si se pide; el estado solo si `$conEstado`. */
function cb_registro_turno_fila(array $row, bool $conNombre, bool $conEstado = false): array
{
    $o = isset($row['feria_id']) ? (cb_registro_ordenes((int) $row['feria_id'], (int) $row['id'])[(int) $row['id']] ?? null) : null;
    $t = [
        'turno' => (int) $row['id'],
        'etiqueta' => cb_registro_etiqueta((string) $row['tramite'], (int) ($o['orden'] ?? $row['numero'])),
        'tramite' => (string) $row['tramite'],
        'dia' => (string) ($o['dia'] ?? ''),
        'fecha_texto' => isset($o['fecha']) ? cb_feria_fecha_texto($o['fecha']) : '',
    ];
    if ($conEstado) {
        $t['estado'] = (string) $row['estado'];
    }
    if ($conNombre) {
        $t['nombre'] = (string) $row['nombre'];
    }
    return $t;
}

function cb_registro_select(): string
{
    // El número que se muestra sale de cb_registro_ordenes (por trámite y por día); ff.numero sigue ordenando la fila.
    return 'SELECT t.id, t.feria_id, t.tramite, t.estado, t.autorizado_at, t.persona_id, ff.numero, ff.nombre, ff.id AS foto_id
            FROM cc_registro_turnos t JOIN cc_feria_fotos ff ON ff.id = t.feria_foto_id';
}

/** El turno en `llamado` o `atencion` (el de menor número), o null. */
function cb_registro_activo(int $feriaId): ?array
{
    $st = cb_pdo()->prepare(cb_registro_select() . " WHERE t.feria_id = ? AND t.estado IN ('llamado','atencion') ORDER BY ff.numero ASC LIMIT 1");
    $st->execute([$feriaId]);
    $row = $st->fetch();
    return $row ?: null;
}

function cb_registro_turno(int $feriaId, int $turno): ?array
{
    $st = cb_pdo()->prepare(cb_registro_select() . ' WHERE t.feria_id = ? AND t.id = ?');
    $st->execute([$feriaId, $turno]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Texto del admin (un nombre por línea) → [nombres, errores]. Rechaza en vez de cortar: un nombre recortado o repetido
 * saldría mal en el carnet sin que nadie lo notara.
 */
function cb_registro_leer_lista(string $texto): array
{
    $nombres = [];
    $vistos = [];
    $errores = [];
    foreach (preg_split('/\R/u', $texto) ?: [] as $linea) {
        // El guion es válido dentro de un nombre, pero al borde es la viñeta de una lista pegada.
        $nombre = trim(cb_feria_normalizar_nombre($linea), " -'");
        // Una lista copiada desde un Mac trae la tilde como carácter aparte: sin esto, dos «José» iguales pasarían por distintos.
        if (class_exists('Normalizer')) {
            $nombre = Normalizer::normalize($nombre, Normalizer::FORM_C) ?: $nombre;
        }
        if ($nombre === '') {
            continue;
        }
        if (mb_strlen($nombre, 'UTF-8') > CB_FERIA_NOMBRE_MAX) {
            $errores[] = '«' . $nombre . '» pasa de ' . CB_FERIA_NOMBRE_MAX . ' letras: acórtalo.';
            continue;
        }
        $clave = mb_strtolower($nombre, 'UTF-8');
        if (isset($vistos[$clave])) {
            $errores[] = '«' . $nombre . '» está repetido: agrégale la inicial del apellido.';
            continue;
        }
        $vistos[$clave] = true;
        $nombres[] = $nombre;
    }
    if (count($nombres) > CB_REGISTRO_LISTA_MAX) {
        $errores[] = 'La lista admite hasta ' . CB_REGISTRO_LISTA_MAX . ' nombres.';
    }
    return [$nombres, $errores];
}

/**
 * Deja la lista igual a `$nombres`. Quien ya sacó número y se quita de la lista queda marcado como retirado: conserva su
 * turno, pero no vuelve a aparecer ni puede sacar otro trámite. Devuelve cuántos quedaron así.
 */
function cb_registro_guardar_lista(int $feriaId, string $tipo, array $nombres): int
{
    if (!in_array($tipo, CB_REGISTRO_TIPOS, true)) {
        throw new InvalidArgumentException('Tipo de persona inválido.');
    }
    $pdo = cb_pdo();
    $now = gmdate('Y-m-d H:i:s');
    $conservados = 0;
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT p.id, p.nombre, (SELECT COUNT(*) FROM cc_registro_turnos t WHERE t.persona_id = p.id) AS usos
            FROM cc_registro_personas p WHERE p.feria_id = ? AND p.tipo = ?');
        $st->execute([$feriaId, $tipo]);
        $existentes = [];
        foreach ($st->fetchAll() as $fila) {
            $existentes[mb_strtolower((string) $fila['nombre'], 'UTF-8')] = $fila;
        }
        $nuevos = [];
        foreach ($nombres as $nombre) {
            $nuevos[mb_strtolower($nombre, 'UTF-8')] = true;
        }
        $borrar = $pdo->prepare('DELETE FROM cc_registro_personas WHERE id = ?');
        $alFinal = $pdo->prepare('UPDATE cc_registro_personas SET orden = ?, retirado_at = ?, updated_at = ? WHERE id = ?');
        foreach ($existentes as $clave => $fila) {
            if (isset($nuevos[$clave])) {
                continue;
            }
            if ((int) $fila['usos'] > 0) {
                $alFinal->execute([count($nombres) + $conservados, $now, $now, (int) $fila['id']]);
                $conservados++;
            } else {
                $borrar->execute([(int) $fila['id']]);
            }
        }
        $actualizar = $pdo->prepare('UPDATE cc_registro_personas SET nombre = ?, orden = ?, retirado_at = NULL, updated_at = ? WHERE id = ?');
        $insertar = $pdo->prepare('INSERT INTO cc_registro_personas (feria_id, tipo, nombre, orden, created_at, updated_at) VALUES (?,?,?,?,?,?)');
        foreach (array_values($nombres) as $orden => $nombre) {
            $fila = $existentes[mb_strtolower($nombre, 'UTF-8')] ?? null;
            if ($fila) {
                $actualizar->execute([$nombre, $orden, $now, (int) $fila['id']]);
            } else {
                $insertar->execute([$feriaId, $tipo, $nombre, $orden, $now, $now]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    return $conservados;
}

/** Todos los nombres de la lista, en su orden. Solo para el admin. */
function cb_registro_personas(int $feriaId, string $tipo): array
{
    $st = cb_pdo()->prepare('SELECT nombre FROM cc_registro_personas WHERE feria_id = ? AND tipo = ? AND retirado_at IS NULL ORDER BY orden, id');
    $st->execute([$feriaId, $tipo]);
    return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Los que todavía pueden sacar ese trámite: quien ya tiene un turno de ese trámite no aparece. */
function cb_registro_disponibles(int $feriaId, string $tipo, string $tramite): array
{
    $st = cb_pdo()->prepare('SELECT p.id, p.nombre FROM cc_registro_personas p WHERE p.feria_id = ? AND p.tipo = ? AND p.retirado_at IS NULL
        AND NOT EXISTS (SELECT 1 FROM cc_registro_turnos t WHERE t.persona_id = p.id AND t.tramite = ?) ORDER BY p.orden, p.id');
    $st->execute([$feriaId, $tipo, $tramite]);
    return array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'nombre' => (string) $r['nombre']], $st->fetchAll());
}

/**
 * Elimina una foto de la galería de una feria (borrado blando: deja de verse y su enlace da 404; el archivo se va con el
 * borrado de los 7 días). En un evento de Registro Civil libera además el nombre, para poder repetirle la foto.
 */
function cb_registro_eliminar_foto(array $feria, int $feriaFotoId): bool
{
    $pdo = cb_pdo();
    $sel = $pdo->prepare('SELECT photo_id FROM cc_feria_fotos WHERE id = ? AND feria_id = ? AND photo_id IS NOT NULL');
    $sel->execute([$feriaFotoId, $feria['id']]);
    $photoId = (int) $sel->fetchColumn();
    if ($photoId < 1 || !cb_photo_borrar((string) $feria['slug'], $photoId)) {
        return false;
    }
    if (cb_registro_listo()) {
        $pdo->prepare("UPDATE cc_registro_turnos SET estado = 'ausente', persona_id = NULL, updated_at = ? WHERE feria_id = ? AND feria_foto_id = ? AND estado = 'emitido'")
            ->execute([gmdate('Y-m-d H:i:s'), $feria['id'], $feriaFotoId]);
    }
    return true;
}

/** ¿Hoy es el día de la feria? (hora de Chile). Los nombres solo llegan al tótem ese día, no durante todo el plazo. */
function cb_registro_es_el_dia(array $feria, ?DateTimeImmutable $ahora = null): bool
{
    $zona = new DateTimeZone('America/Santiago');
    // La actividad dura dos días (Luis, 11-nov-2026): la lista se muestra el día de la feria y el siguiente.
    $hoy = ($ahora ?? new DateTimeImmutable('now', $zona))->setTimezone($zona)->format('Y-m-d');
    $dia = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $feria['fecha'], $zona);
    return $dia !== false && ($hoy === $dia->format('Y-m-d') || $hoy === $dia->modify('+1 day')->format('Y-m-d'));
}

/**
 * GET: lo que pinta la pantalla. La fila con nombres es solo de la cabina. El tótem recibe el nombre del llamado solo si salió
 * de la lista y es el día de la feria: un texto escrito a mano se anuncia por el número, y nadie puede hacer hablar a la tablet.
 */
function cb_registro_estado(array $feria, bool $cabina): array
{
    $pdo = cb_pdo();
    $activo = cb_registro_activo($feria['id']);
    $nombreAlTotem = $activo !== null && !empty($activo['persona_id']) && cb_registro_es_el_dia($feria);
    $llamando = $activo ? cb_registro_turno_fila($activo, $cabina || $nombreAlTotem, true) : null;
    $st = $pdo->prepare(cb_registro_select() . " WHERE t.feria_id = ? AND t.estado = 'espera' ORDER BY ff.numero ASC LIMIT " . CB_REGISTRO_FILA_MAX);
    $st->execute([$feria['id']]);
    $fila = array_map(static fn(array $r): array => cb_registro_turno_fila($r, $cabina), $st->fetchAll());
    $cuenta = $pdo->prepare('SELECT COUNT(*) FROM cc_registro_turnos WHERE feria_id = ? AND estado = ?');
    $cuenta->execute([$feria['id'], 'espera']);
    $enEspera = (int) $cuenta->fetchColumn();
    $cuenta->execute([$feria['id'], 'emitido']);
    $emitidos = (int) $cuenta->fetchColumn();
    return [
        'ok' => true,
        'evento' => [
            'nombre' => $feria['nombre'],
            'organizador' => $feria['organizador'],
            'fecha_texto' => cb_feria_fecha_texto($feria['fecha']),
        ],
        'llamando' => $llamando,
        'fila' => $fila,
        'en_espera' => $enEspera,
        'emitidos' => $emitidos,
        'bienvenida' => cb_registro_bienvenida_marca($feria),
    ];
}

/** Resultado de error uniforme. */
function cb_registro_falla(int $code, string $error): array
{
    return ['ok' => false, 'error' => $error, 'code' => $code];
}

/**
 * sacar: reserva el número (primer mundo infantil de la feria) y crea el turno en espera. Con `$persona`, el nombre sale de
 * la lista cerrada; tiene que ser de esta feria y del tipo que corresponde al trámite.
 */
function cb_registro_sacar(array $feria, string $tramite, string $nombre, ?int $persona = null): array
{
    if (!isset(CB_REGISTRO_TRAMITES[$tramite])) {
        return cb_registro_falla(400, 'tramite_invalido');
    }
    if ($persona !== null) {
        $st = cb_pdo()->prepare('SELECT nombre FROM cc_registro_personas WHERE id = ? AND feria_id = ? AND tipo = ? AND retirado_at IS NULL');
        $st->execute([$persona, $feria['id'], $tramite === 'funcionaria' ? 'funcionaria' : 'nino']);
        $deLista = $st->fetchColumn();
        if ($deLista === false) {
            return cb_registro_falla(422, 'persona_invalida');
        }
        $usado = cb_pdo()->prepare('SELECT 1 FROM cc_registro_turnos WHERE persona_id = ? AND tramite = ?');
        $usado->execute([$persona, $tramite]);
        if ($usado->fetchColumn()) {
            return cb_registro_falla(409, 'ya_tiene_numero');
        }
        $nombre = (string) $deLista;
    }
    $nombre = cb_feria_limpiar_nombre($nombre);
    if ($nombre === '') {
        return cb_registro_falla(422, 'nombre_requerido');
    }
    $mundos = cb_feria_modos($feria)['infantil'];
    if (!$mundos) {
        return cb_registro_falla(409, 'feria_sin_mundo_infantil');
    }
    $r = cb_feria_reservar_numero($feria, 'infantil', $mundos[0], $nombre);
    if (!$r['ok']) {
        return cb_registro_falla((int) $r['code'], (string) $r['error']);
    }
    $pdo = cb_pdo();
    $foto = $pdo->prepare('SELECT id FROM cc_feria_fotos WHERE reserva = ? AND feria_id = ?');
    $foto->execute([cb_hash_token((string) $r['reserva']), $feria['id']]);
    $fotoId = (int) $foto->fetchColumn();
    $now = gmdate('Y-m-d H:i:s');
    try {
        $pdo->prepare('INSERT INTO cc_registro_turnos (feria_id, feria_foto_id, tramite, estado, autorizado_at, created_at, updated_at, persona_id) VALUES (?,?,?,?,NULL,?,?,?)')
            ->execute([$feria['id'], $fotoId, $tramite, 'espera', $now, $now, $persona]);
    } catch (PDOException $e) {
        // Sin turno, el número reservado no sirve: se devuelve siempre para no gastar el tope de fotos.
        try {
            $pdo->prepare('DELETE FROM cc_feria_fotos WHERE id = ? AND feria_id = ?')->execute([$fotoId, $feria['id']]);
        } catch (Throwable $limpieza) {
            error_log('CumpleClick registro sacar limpieza: ' . $limpieza->getMessage());
        }
        if ($persona !== null && (string) $e->getCode() === '23000') {
            // Dos toques simultáneos sobre el mismo nombre (1062), o el admin lo quitó justo entonces (clave foránea).
            $repetido = (int) ($e->errorInfo[1] ?? 0) === 1062 || stripos($e->getMessage(), 'UNIQUE') !== false;
            return $repetido ? cb_registro_falla(409, 'ya_tiene_numero') : cb_registro_falla(422, 'persona_invalida');
        }
        throw $e;
    }
    $turno = (int) $pdo->lastInsertId();
    $delante = $pdo->prepare("SELECT COUNT(*) FROM cc_registro_turnos t JOIN cc_feria_fotos ff ON ff.id = t.feria_foto_id
        WHERE t.feria_id = ? AND t.estado IN ('espera','llamado','atencion') AND ff.numero < ?");
    $delante->execute([$feria['id'], (int) $r['numero']]);
    $o = cb_registro_ordenes((int) $feria['id'], $turno)[$turno] ?? ['orden' => 0, 'dia' => ''];
    return ['ok' => true, 'turno' => $turno, 'etiqueta' => cb_registro_etiqueta($tramite, (int) $o['orden']), 'dia' => $o['dia'], 'delante' => (int) $delante->fetchColumn()];
}

/**
 * funcionaria: credencial de una adulta del equipo, aparte de la fila de los niños. Solo la cabina puede pedirla y entra
 * directo a atención, siempre que no haya otro turno en curso.
 */
function cb_registro_funcionaria(array $feria, string $nombre, ?int $persona = null): array
{
    return cb_registro_directo($feria, 'funcionaria', $nombre, $persona);
}

/**
 * directo: la credencial de funcionaria o el afiche de cine (Luis, 13-nov-2026, actividad de cine retro del jardín). Solo la
 * cabina; el turno entra directo a atención, siempre que no haya otro en curso. El afiche usa la lista de niños.
 */
function cb_registro_directo(array $feria, string $tramite, string $nombre, ?int $persona = null): array
{
    if (!in_array($tramite, CB_REGISTRO_DIRECTOS, true)) {
        return cb_registro_falla(400, 'tramite_invalido');
    }
    if (cb_registro_activo($feria['id']) !== null) {
        return cb_registro_falla(409, 'estado_invalido');
    }
    $r = cb_registro_sacar($feria, $tramite, $nombre, $persona);
    if (!$r['ok']) {
        return $r;
    }
    $pdo = cb_pdo();
    $id = (int) $r['turno'];
    // Misma escritura condicional que `llamar`: si otra llamada se adelantó, nunca quedan dos turnos activos.
    $entrar = $pdo->prepare("UPDATE cc_registro_turnos SET estado = 'llamado', updated_at = ?
        WHERE id = ? AND feria_id = ? AND estado = 'espera'
        AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM cc_registro_turnos WHERE feria_id = ? AND estado IN ('llamado','atencion')) activo)");
    for ($intento = 0; $intento < 8; $intento++) {
        try {
            $entrar->execute([gmdate('Y-m-d H:i:s'), $id, $feria['id'], $feria['id']]);
            break;
        } catch (PDOException $e) {
            $codigo = (int) ($e->errorInfo[1] ?? 0);
            if ($codigo !== 1213 && $codigo !== 1205) {
                throw $e;
            }
            usleep(20000);
        }
    }
    $row = cb_registro_turno($feria['id'], $id);
    if ($row && (string) $row['estado'] === 'llamado') {
        return ['ok' => true, 'llamando' => cb_registro_turno_fila($row, true, true)];
    }
    $pdo->prepare("UPDATE cc_registro_turnos SET estado = 'ausente', persona_id = NULL, updated_at = ? WHERE id = ? AND estado = 'espera'")
        ->execute([gmdate('Y-m-d H:i:s'), $id]);
    return cb_registro_falla(409, 'estado_invalido');
}

/**
 * llamar: devuelve el turno ya llamado o atendiendo; si no hay, pasa el menor en espera a `llamado`. La escritura es
 * un UPDATE condicional que además exige que nadie esté llamado: dos llamadas simultáneas terminan con el mismo turno.
 */
function cb_registro_llamar(array $feria): array
{
    $pdo = cb_pdo();
    $siguiente = $pdo->prepare("SELECT t.id FROM cc_registro_turnos t JOIN cc_feria_fotos ff ON ff.id = t.feria_foto_id
        WHERE t.feria_id = ? AND t.estado = 'espera' ORDER BY ff.numero ASC LIMIT 1");
    // La subconsulta va envuelta en una tabla derivada: MySQL no deja leer la tabla que se está actualizando (error 1093).
    $llamar = $pdo->prepare("UPDATE cc_registro_turnos SET estado = 'llamado', updated_at = ?
        WHERE id = ? AND feria_id = ? AND estado = 'espera'
        AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM cc_registro_turnos WHERE feria_id = ? AND estado IN ('llamado','atencion')) activo)");
    for ($intento = 0; $intento < 8; $intento++) {
        try {
            $activo = cb_registro_activo($feria['id']);
            if ($activo) {
                return ['ok' => true, 'llamando' => cb_registro_turno_fila($activo, true, true)];
            }
            $siguiente->execute([$feria['id']]);
            $id = (int) $siguiente->fetchColumn();
            if ($id < 1) {
                return ['ok' => true, 'llamando' => null];
            }
            $llamar->execute([gmdate('Y-m-d H:i:s'), $id, $feria['id'], $feria['id']]);
        } catch (PDOException $e) {
            // MySQL: 1213 deadlock, 1205 espera de bloqueo agotada. Dos tablets llamando a la vez se pisan; se reintenta.
            $codigo = (int) ($e->errorInfo[1] ?? 0);
            if ($codigo === 1213 || $codigo === 1205) {
                usleep(20000);
                continue;
            }
            throw $e;
        }
        // Si no se escribió, otra tablet llamó primero: la vuelta siguiente devuelve ese turno.
    }
    return cb_registro_falla(503, 'intenta_de_nuevo');
}

/** validar: nombre corregido y autorización explícita del apoderado. */
function cb_registro_validar(array $feria, int $turno, string $nombre, $autoriza): array
{
    if ($autoriza !== true) {
        return cb_registro_falla(422, 'falta_autorizacion');
    }
    $nombre = cb_feria_limpiar_nombre($nombre);
    if ($nombre === '') {
        return cb_registro_falla(422, 'nombre_requerido');
    }
    $fila = cb_registro_turno($feria['id'], $turno);
    if (!$fila) {
        return cb_registro_falla(404, 'turno_no_existe');
    }
    $pdo = cb_pdo();
    $now = gmdate('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        $upd = $pdo->prepare("UPDATE cc_registro_turnos SET estado = 'atencion', autorizado_at = COALESCE(autorizado_at, ?), updated_at = ?
            WHERE id = ? AND feria_id = ? AND estado IN ('llamado','atencion')");
        $upd->execute([$now, $now, $turno, $feria['id']]);
        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            return cb_registro_falla(409, 'estado_invalido');
        }
        $pdo->prepare('UPDATE cc_feria_fotos SET nombre = ?, updated_at = ? WHERE id = ? AND feria_id = ?')
            ->execute([$nombre, $now, (int) $fila['foto_id'], $feria['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    return ['ok' => true, 'nombre' => $nombre];
}

/** ausente: el niño no se presentó. Su nombre vuelve a la lista, por si tocaron el equivocado o llega después. */
function cb_registro_ausente(array $feria, int $turno): array
{
    if (!cb_registro_turno($feria['id'], $turno)) {
        return cb_registro_falla(404, 'turno_no_existe');
    }
    $upd = cb_pdo()->prepare("UPDATE cc_registro_turnos SET estado = 'ausente', persona_id = NULL, updated_at = ?
        WHERE id = ? AND feria_id = ? AND estado IN ('llamado','atencion')");
    $upd->execute([gmdate('Y-m-d H:i:s'), $turno, $feria['id']]);
    return $upd->rowCount() === 1 ? ['ok' => true] : cb_registro_falla(409, 'estado_invalido');
}

/** emitir: liga la foto subida al número del turno y lo da por emitido. Exige turno en atención y autorizado. */
function cb_registro_emitir(array $feria, int $turno, string $fotoToken): array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $fotoToken)) {
        return cb_registro_falla(422, 'foto_invalida');
    }
    $fila = cb_registro_turno($feria['id'], $turno);
    if (!$fila) {
        return cb_registro_falla(404, 'turno_no_existe');
    }
    if ($fila['estado'] !== 'atencion' || empty($fila['autorizado_at'])) {
        return cb_registro_falla(409, 'estado_invalido');
    }
    $pdo = cb_pdo();
    // La foto tiene que ser de la fiesta de ESTA feria y no estar ya ligada a otro número.
    $foto = $pdo->prepare('SELECT id FROM cc_photos WHERE access_token = ? AND party_id = ? AND deleted_at IS NULL');
    $foto->execute([$fotoToken, $feria['party_id']]);
    $photoId = (int) $foto->fetchColumn();
    if ($photoId < 1) {
        return cb_registro_falla(422, 'foto_invalida');
    }
    $now = gmdate('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try {
        $otro = $pdo->prepare('SELECT 1 FROM cc_feria_fotos WHERE photo_id = ? AND id <> ?');
        $otro->execute([$photoId, (int) $fila['foto_id']]);
        if ($otro->fetchColumn()) {
            $pdo->rollBack();
            return cb_registro_falla(422, 'foto_invalida');
        }
        $lig = $pdo->prepare('UPDATE cc_feria_fotos SET photo_id = ?, updated_at = ? WHERE id = ? AND feria_id = ? AND (photo_id IS NULL OR photo_id = ?)');
        $lig->execute([$photoId, $now, (int) $fila['foto_id'], $feria['id'], $photoId]);
        $emi = $pdo->prepare("UPDATE cc_registro_turnos SET estado = 'emitido', updated_at = ? WHERE id = ? AND feria_id = ? AND estado = 'atencion'");
        $emi->execute([$now, $turno, $feria['id']]);
        if ($emi->rowCount() !== 1) {
            $pdo->rollBack();
            return cb_registro_falla(409, 'estado_invalido');
        }
        // Si el número ya tenía OTRA foto, la liga no cambió nada: no se emite.
        $chk = $pdo->prepare('SELECT photo_id FROM cc_feria_fotos WHERE id = ?');
        $chk->execute([(int) $fila['foto_id']]);
        if ((int) $chk->fetchColumn() !== $photoId) {
            $pdo->rollBack();
            return cb_registro_falla(409, 'estado_invalido');
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    return ['ok' => true];
}
