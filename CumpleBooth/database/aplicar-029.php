<?php
// CLI privado, mismo contrato que aplicar-028.php. Migración ANTES de subir el código del Registro Civil del Jardín.
// Requiere la migración 026 (ferias). Idempotente.
if(PHP_SAPI!=='cli'){exit(2);}
require __DIR__.'/../public/lib.php';
$pdo=cb_pdo();$version='029_registro_turnos';
$ya=$pdo->prepare('SELECT 1 FROM cc_schema_migrations WHERE version = ?');$ya->execute([$version]);
if($ya->fetchColumn()){echo "skip $version\n";}
else{
    (require __DIR__.'/migrations/029_registro_turnos.php')($pdo);
    $pdo->prepare('INSERT INTO cc_schema_migrations (version,applied_at) VALUES (?,?)')->execute([$version,gmdate('Y-m-d H:i:s')]);
    echo "applied $version\n";
}
// Comprobación: la tabla responde y todavía no hay turnos.
echo "cc_registro_eventos: ",$pdo->query('SELECT COUNT(*) FROM cc_registro_eventos')->fetchColumn()," filas\n";
echo "cc_registro_turnos: ",$pdo->query('SELECT COUNT(*) FROM cc_registro_turnos')->fetchColumn()," filas\n";
