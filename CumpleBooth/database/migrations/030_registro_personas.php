<?php
/**
 * AT-CUMPLECLICK-027: la lista cerrada de un Registro Civil. `cc_registro_personas` guarda los nombres que el admin cargó
 * (niños y funcionarias) y `cc_registro_turnos.persona_id` liga cada turno con quien lo sacó.
 * Un nombre no puede sacar dos veces el mismo trámite: UNIQUE(persona_id, tramite); los turnos escritos a mano quedan con
 * persona_id NULL, que el índice no cuenta. Compatible MySQL/SQLite, idempotente. Requiere la migración 029.
 */
return static function (PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $id = $mysql ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fk = $mysql ? 'BIGINT UNSIGNED' : 'INTEGER';
    $options = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS cc_registro_personas (
        id $id,
        feria_id $fk NOT NULL,
        tipo VARCHAR(16) NOT NULL,
        nombre VARCHAR(40) NOT NULL,
        orden INT NOT NULL DEFAULT 0,
        retirado_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        CONSTRAINT fk_registro_persona_feria FOREIGN KEY (feria_id) REFERENCES cc_ferias(id) ON DELETE CASCADE
    )$options");
    try {
        $pdo->exec(sprintf('CREATE INDEX %s idx_registro_persona_feria ON cc_registro_personas(feria_id, tipo, orden)', $mysql ? '' : 'IF NOT EXISTS'));
    } catch (PDOException $e) {
        if (!$mysql || (int) ($e->errorInfo[1] ?? 0) !== 1061) { throw $e; }
    }

    try {
        $pdo->query('SELECT persona_id FROM cc_registro_turnos LIMIT 1')->fetchAll();
        $tieneColumna = true;
    } catch (PDOException $e) {
        $tieneColumna = false;
    }
    if (!$tieneColumna) {
        $pdo->exec($mysql
            ? 'ALTER TABLE cc_registro_turnos ADD COLUMN persona_id BIGINT UNSIGNED NULL,
               ADD CONSTRAINT fk_registro_turno_persona FOREIGN KEY (persona_id) REFERENCES cc_registro_personas(id) ON DELETE SET NULL'
            : 'ALTER TABLE cc_registro_turnos ADD COLUMN persona_id INTEGER NULL REFERENCES cc_registro_personas(id) ON DELETE SET NULL');
    }
    try {
        $pdo->exec(sprintf('CREATE UNIQUE INDEX %s uq_registro_persona_tramite ON cc_registro_turnos(persona_id, tramite)', $mysql ? '' : 'IF NOT EXISTS'));
    } catch (PDOException $e) {
        if (!$mysql || (int) ($e->errorInfo[1] ?? 0) !== 1061) { throw $e; }
    }
};
