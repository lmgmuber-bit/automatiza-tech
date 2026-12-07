<?php
/** Reversión 029: elimina solo la fila de espera y la marca de evento del Registro Civil del Jardín (las ferias y sus fotos quedan). */
return static function (PDO $pdo): void {
    $pdo->exec('DROP TABLE IF EXISTS cc_registro_turnos');
    $pdo->exec('DROP TABLE IF EXISTS cc_registro_eventos');
    // Sin esto, aplicar-029.php diría "skip" al volver a subir la migración y la tabla no se recrearía.
    try {
        $pdo->prepare('DELETE FROM cc_schema_migrations WHERE version = ?')->execute(['029_registro_turnos']);
    } catch (PDOException $e) {
        // La tabla de versiones no existe (base nueva): no hay nada que borrar.
    }
};
