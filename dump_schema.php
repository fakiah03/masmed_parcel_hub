<?php
require_once __DIR__ . '/config/db.php';
$pdo = getDB();
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
$schema = [];
foreach ($tables as $table) {
    $schema[$table] = $pdo->query("DESCRIBE `$table`")->fetchAll(PDO::FETCH_ASSOC);
}
file_put_contents('schema_dump.json', json_encode($schema, JSON_PRETTY_PRINT));
echo "Schema dumped successfully.\n";
