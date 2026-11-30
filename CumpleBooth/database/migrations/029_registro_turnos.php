<?php
/**
 * AT-CUMPLECLICK-027: Registro Civil del Jardín. Dos tablas: `cc_registro_eventos` (la marca persistente de que una feria es
 * un Registro Civil; sobrevive al borrado de los turnos) y `cc_registro_turnos` (la fila de espera de cada feria). El número y el nombre
 * viven en cc_feria_fotos (el mismo F-### de la galería del admin); acá solo el trámite, el estado y la autorización.
 * Compatible MySQL/SQLite, idempotente. Requiere la migración 026.
 */
return static function (PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $id = $mysql ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fk = $mysql ? 'BIGINT UNSIGNED' : 'INTEGER';
    $options = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS cc_registro_eventos (
        feria_id $fk NOT NULL PRIMARY KEY,
        created_at DATETIME NOT NULL,
        CONSTRAINT fk_registro_evento_feria FOREIGN KEY (feria_id) REFERENCES cc_ferias(id) ON DELETE CASCADE
    )$options");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cc_registro_turnos (
        id $id,
        feria_id $fk NOT NULL,
        feria_foto_id $fk NOT NULL UNIQUE,
        tramite VARCHAR(16) NOT NULL,
        estado VARCHAR(16) NOT NULL DEFAULT 'espera',
        autorizado_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        CONSTRAINT fk_registro_feria FOREIGN KEY (feria_id) REFERENCES cc_ferias(id) ON DELETE CASCADE,
        CONSTRAINT fk_registro_feria_foto FOREIGN KEY (feria_foto_id) REFERENCES cc_feria_fotos(id) ON DELETE CASCADE
    )$options");
    try {
        $pdo->exec(sprintf('CREATE INDEX %s idx_registro_feria_estado ON cc_registro_turnos(feria_id, estado)', $mysql ? '' : 'IF NOT EXISTS'));
    } catch (PDOException $e) {
        if (!$mysql || (int) ($e->errorInfo[1] ?? 0) !== 1061) { throw $e; }
    }
};
