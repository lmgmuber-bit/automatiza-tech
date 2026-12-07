<?php
// CLI privado, mismo contrato que aplicar-029.php. Migración ANTES de subir el código de la lista de nombres.
// Requiere la migración 029. Idempotente.
if(PHP_SAPI!=='cli'){exit(2);}
require __DIR__.'/../public/lib.php';
$pdo=cb_pdo();$version='030_registro_personas';
$ya=$pdo->prepare('SELECT 1 FROM cc_schema_migrations WHERE version = ?');$ya->execute([$version]);
if($ya->fetchColumn()){echo "skip $version\n";}
else{
    (require __DIR__.'/migrations/030_registro_personas.php')($pdo);
    $pdo->prepare('INSERT INTO cc_schema_migrations (version,applied_at) VALUES (?,?)')->execute([$version,gmdate('Y-m-d H:i:s')]);
    echo "applied $version\n";
}
// Comprobación: la tabla y la columna responden. Solo conteos, nunca nombres.
echo "cc_registro_personas: ",$pdo->query('SELECT COUNT(*) FROM cc_registro_personas')->fetchColumn()," filas\n";
echo "turnos con persona: ",$pdo->query('SELECT COUNT(persona_id) FROM cc_registro_turnos')->fetchColumn(),"\n";
