<?php
/** Reversión 030: quita la lista de nombres y el enlace del turno con la persona. Los turnos y sus números quedan. */
return static function (PDO $pdo): void {
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if ($mysql) {
        foreach (['ALTER TABLE cc_registro_turnos DROP FOREIGN KEY fk_registro_turno_persona',
                  'ALTER TABLE cc_registro_turnos DROP INDEX uq_registro_persona_tramite',
                  'ALTER TABLE cc_registro_turnos DROP COLUMN persona_id'] as $sql) {
            try {
                $pdo->exec($sql);
            } catch (PDOException $e) {
                // 1091: la columna, el índice o la clave ya no están (reversión repetida).
                if ((int) ($e->errorInfo[1] ?? 0) !== 1091) { throw $e; }
            }
        }
    } else {
        // SQLite no borra una columna con clave foránea: en las pruebas basta con soltar el índice.
        $pdo->exec('DROP INDEX IF EXISTS uq_registro_persona_tramite');
    }
    $pdo->exec('DROP TABLE IF EXISTS cc_registro_personas');
    // Sin esto, aplicar-030.php diría "skip" al volver a subir la migración y la tabla no se recrearía.
    try {
        $pdo->prepare('DELETE FROM cc_schema_migrations WHERE version = ?')->execute(['030_registro_personas']);
    } catch (PDOException $e) {
        // La tabla de versiones no existe (base nueva): no hay nada que borrar.
    }
};
