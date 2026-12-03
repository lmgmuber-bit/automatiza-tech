<?php
/**
 * admin/_fiestas.php — funciones puras de la lista de fiestas (AT-CUMPLECLICK-029, tarea A5).
 * No dependen de la sesión ni de `_acceso.php`: reciben datos y devuelven datos, así se prueban en CLI.
 */

/** Minúsculas y sin tildes, para buscar «Ñandú» escribiendo «nandu». */
function admin_fiestas_normalizar(string $s): string
{
    $s = mb_strtolower($s, 'UTF-8');
    return strtr($s, [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n',
    ]);
}

/**
 * Filtra por tipo y búsqueda; conserva claves y orden.
 * @param string $tipo todas|cumple|baby|adultos|terminadas (otro valor = todas)
 * @param string $hoy  Y-m-d
 */
function admin_fiestas_filtrar(array $parties, string $tipo, string $q, string $hoy): array
{
    $tipos = ['cumple' => 'child_birthday', 'baby' => 'baby_shower', 'adultos' => 'adult_birthday'];
    $aguja = admin_fiestas_normalizar(trim($q));
    $salida = [];
    foreach ($parties as $slug => $p) {
        $fecha = (string) ($p['fecha'] ?? '');
        if ($tipo === 'terminadas') {
            if ($fecha === '' || $fecha >= $hoy) { continue; }
        } elseif (isset($tipos[$tipo])) {
            if (cb_party_event_type($p['event_type'] ?? '') !== $tipos[$tipo]) { continue; }
            if ($fecha !== '' && $fecha < $hoy) { continue; }
        }
        if ($aguja !== '') {
            $pajar = admin_fiestas_normalizar((string) ($p['admin_label'] ?? '') . "\n" . (string) ($p['birthday_person_name'] ?? ''));
            if (!str_contains($pajar, $aguja)) { continue; }
        }
        $salida[$slug] = $p;
    }
    return $salida;
}

/**
 * Qué acciones van a la vista y cuáles dentro de «Más», según lo que el usuario puede hacer.
 * @param array<string,bool> $permisos claves: editar, galeria, carteles, mensajes, juegos, album, invitaciones,
 *        aceptacion, perfil, invitados, comprobante, duplicar, eliminar, borrar_fotos, juegos_interruptor
 * @return array{visibles: string[], grupos: array<string,string[]>}
 */
function admin_fiesta_acciones(array $permisos): array
{
    $puede = static fn(string $k): bool => !empty($permisos[$k]);
    $visibles = [];
    foreach (['editar', 'galeria', 'carteles', 'mensajes', 'juegos', 'album'] as $k) {
        if ($puede($k) && count($visibles) < 3) { $visibles[] = $k; }
    }
    $grupo = static function (array $claves) use ($puede, $visibles): array {
        return array_values(array_filter($claves, static fn($k) => !in_array($k, $visibles, true) && $puede($k)));
    };
    $grupos = [
        'antes' => $grupo(['invitaciones', 'mensajes', 'aceptacion']),
        'durante' => $grupo(['juegos', 'juegos_interruptor', 'perfil', 'invitados']),
        'despues' => $grupo(['album', 'comprobante']),
        'ficha' => array_merge(['copiar', 'abrir'], $grupo(['duplicar', 'borrar_fotos', 'eliminar'])),
    ];
    return ['visibles' => $visibles, 'grupos' => array_filter($grupos, static fn($g) => $g !== [])];
}

/** «13 sep 2026»; vacía o inválida: «Sin fecha». */
function admin_fecha_corta(string $ymd): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return 'Sin fecha';
    }
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    return (int) $m[3] . ' ' . $meses[(int) $m[2] - 1] . ' ' . $m[1];
}
