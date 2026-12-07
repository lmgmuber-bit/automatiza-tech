<?php
/**
 * Registro Civil del Jardín (AT-CUMPLECLICK-027): borrado a los 7 días de las ferias que tienen turnos.
 *
 * Es propio y NO toca scripts/retention.php (su corte general es de 30 días y anonimizaría todas las fiestas antiguas).
 * Solo actúa sobre ferias con turnos o con una lista cargada. Una feria vence a los 7 días del PRIMER turno creado
 * (MIN(cc_registro_turnos.created_at)), sin mirar `retencion_dias`: ni editar la ficha ni una actividad posterior renuevan el plazo.
 * Una lista que nunca tuvo turnos vence a los 7 días de la `fecha` de la feria: si el evento no se hizo, los nombres igual se van.
 *
 * Por cada feria vencida:
 *   1. REVOCA primero, en UNA transacción: marca deleted_at de TODAS las fotos de su fiesta (aunque luego falle borrar un
 *      archivo), borra la lista de nombres, vacía el nombre de cada número y el original_name de cada foto, y CIERRA el acceso
 *      (cc_ferias.activa = 0 y cc_parties.active = 0). La marca de evento (cc_registro_eventos) permanece;
 *   2. borra los archivos y sus miniaturas (`<archivo>.thumb.jpg`);
 *   3. los turnos se borran solo cuando no queda ningún archivo por borrar. Si alguno falló, los turnos quedan como
 *      marcador de reintento y la próxima corrida lo repite (vuelve a tomar las filas ya marcadas, como retention.php).
 *
 * Dry-run por defecto; --apply ejecuta. Programar a diario en hPanel. Imprime solo conteos, nunca nombres.
 */
require __DIR__ . '/_cli.php';
require_once dirname(__DIR__) . '/public/lib.registro.php';

const REGISTRO_DIAS_RETENCION = 7;

$apply = cc_cli_require_apply();
if (cb_storage_mode() !== 'db' || !cb_registro_listo()) {
    fwrite(STDOUT, "Registro Civil no instalado (falta la migración 029 o la 030): nada que hacer.\n");
    exit(0);
}

$pdo = cb_pdo();
$now = gmdate('Y-m-d H:i:s');
$rows = $pdo->query('SELECT f.id, f.party_id, f.fecha, MIN(t.created_at) AS primero FROM cc_ferias f
    LEFT JOIN cc_registro_turnos t ON t.feria_id = f.id
    WHERE t.id IS NOT NULL OR EXISTS (SELECT 1 FROM cc_registro_personas p WHERE p.feria_id = f.id)
    GROUP BY f.id, f.party_id, f.fecha ORDER BY f.id')->fetchAll();

$fotosDe = $pdo->prepare('SELECT id, storage_key FROM cc_photos WHERE party_id = ?');
$marcar = $pdo->prepare('UPDATE cc_photos SET deleted_at = COALESCE(deleted_at, ?), original_name = ? WHERE id = ?');
$anonimas = $pdo->prepare('UPDATE cc_photos SET original_name = ? WHERE party_id = ?');
$nombres = $pdo->prepare("UPDATE cc_feria_fotos SET nombre = '', updated_at = ? WHERE feria_id = ?");
$cerrarFeria = $pdo->prepare('UPDATE cc_ferias SET activa = 0, updated_at = ? WHERE id = ?');
$cerrarFiesta = $pdo->prepare('UPDATE cc_parties SET active = 0, updated_at = ? WHERE id = ?');
$lista = $pdo->prepare('DELETE FROM cc_registro_personas WHERE feria_id = ?');
$turnos = $pdo->prepare('DELETE FROM cc_registro_turnos WHERE feria_id = ?');
$contarTurnos = $pdo->prepare('SELECT COUNT(*) FROM cc_registro_turnos WHERE feria_id = ?');

$vencidas = 0;
$fallos = 0;
foreach ($rows as $feria) {
    // Sin turnos no hay MIN(created_at): cuenta desde el final del día de la feria.
    $primero = $feria['primero'] !== null
        ? strtotime((string) $feria['primero'] . ' UTC')
        : strtotime((string) $feria['fecha'] . ' 23:59:59 America/Santiago');
    if ($primero === false || time() < $primero + REGISTRO_DIAS_RETENCION * 86400) {
        continue;
    }
    $vencidas++;
    $fotosDe->execute([(int) $feria['party_id']]);
    $fotos = $fotosDe->fetchAll();
    $contarTurnos->execute([(int) $feria['id']]);
    fwrite(STDOUT, 'Feria ' . (int) $feria['id'] . ' vencida: ' . count($fotos) . ' fotos, ' . (int) $contarTurnos->fetchColumn() . " turnos\n");
    if (!$apply) {
        continue;
    }

    // 1. REVOCAR PRIMERO, en una sola transacción: cada foto de la feria queda con deleted_at (así ver.php y las listas dejan de
    //    servirla aunque un archivo no se pueda borrar), sin nombres, y el acceso cerrado. Los turnos NO se tocan todavía.
    $pdo->beginTransaction();
    try {
        $anonimas->execute(['foto.jpg', (int) $feria['party_id']]);
        foreach ($fotos as $foto) { $marcar->execute([$now, 'foto.jpg', (int) $foto['id']]); }
        $lista->execute([(int) $feria['id']]);
        $nombres->execute([$now, (int) $feria['id']]);
        $cerrarFeria->execute([$now, (int) $feria['id']]);
        $cerrarFiesta->execute([$now, (int) $feria['party_id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }

    // 2. Archivos y miniaturas.
    $sinBorrar = 0;
    foreach ($fotos as $foto) {
        $ruta = cb_photo_absolute_path((string) $foto['storage_key']);
        if (!$ruta) { continue; }
        foreach ([$ruta, $ruta . '.thumb.jpg'] as $archivo) {
            if (is_file($archivo) && !@unlink($archivo)) {
                $sinBorrar++;
            }
        }
    }

    // 2b. Las voces con nombres de niños (n-<slug>-*.mp3) y la bienvenida con el nombre del jardín, de voz-registro/.
    $slugFeria = cb_feria_por_id((int) $feria['id'])['slug'] ?? '';
    $voces = $slugFeria !== '' ? cb_registro_borrar_voces($slugFeria) : 0;
    // Si quedó algún archivo de voz de esta feria, cuenta como sin borrar: los turnos quedan de marcador y la próxima corrida reintenta.
    if ($slugFeria !== '' && preg_match('/^[a-z0-9-]+$/', $slugFeria)) {
        $restos = array_filter(glob(__DIR__ . '/../public/voz-registro/n-' . $slugFeria . '-*.mp3') ?: [],
            static fn(string $a): bool => (bool) preg_match('/^n-' . preg_quote($slugFeria, '/') . '-[0-9a-f]{16}\.mp3$/', basename($a)));
        if (is_file(__DIR__ . '/../public/voz-registro/bienvenida-' . $slugFeria . '.mp3')) { $restos[] = 'bienvenida'; }
        $sinBorrar += count($restos);
    }
    fwrite(STDOUT, 'Feria ' . (int) $feria['id'] . ": $voces archivos de voz borrados
");

    // 3. Los turnos se borran solo cuando no queda ningún archivo; si no, siguen de marcador y la próxima corrida reintenta
    //    (las filas ya marcadas se vuelven a tomar, igual que en retention.php).
    if ($sinBorrar === 0) {
        $turnos->execute([(int) $feria['id']]);
    } else {
        fwrite(STDERR, 'Feria ' . (int) $feria['id'] . ": no se pudieron eliminar $sinBorrar archivos; las fotos ya están revocadas y los nombres vaciados, la próxima corrida reintenta.
");
        $fallos++;
    }
}
fwrite(STDOUT, "Ferias con turnos vencidas: $vencidas\n");
if ($fallos > 0) { exit(1); }
fwrite(STDOUT, $apply ? "Borrado aplicado.\n" : "Nada se borró (dry-run).\n");
