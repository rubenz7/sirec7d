<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
use Concilio\Schema;

$db = new PDO('mysql:host=127.0.0.1;dbname=concilioid7;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sql = "USE concilioid7;\n";
$checks = $db->query("SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,c.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND t.CONSTRAINT_TYPE='CHECK'")->fetchAll(PDO::FETCH_ASSOC);
foreach ($checks as $check) {
    $sql .= 'ALTER TABLE `'.$check['TABLE_NAME'].'` DROP CHECK `'.$check['CONSTRAINT_NAME']."`;\n";
}
$renames = [];
foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
    if (!isset(Schema::NAMES[$table])) {
        throw new RuntimeException('Tabla sin traducción: '.$table);
    }
    foreach ($db->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $name = $column['Field'];
        if (in_array($name, ['id','com','version'], true)) {
            continue;
        }
        if (!isset(Schema::NAMES[$name])) {
            throw new RuntimeException('Campo sin traducción: '.$table.'.'.$name);
        }
        if (Schema::NAMES[$name] !== $name) {
            $sql .= 'ALTER TABLE `'.$table.'` RENAME COLUMN `'.$name.'` TO `'.Schema::NAMES[$name]."`;\n";
        }
    }
    $renames[] = '`'.$table.'` TO `'.Schema::NAMES[$table].'`';
}
$sql .= 'RENAME TABLE '.implode(",\n", $renames).";\n";
foreach ($checks as $check) {
    $sql .= 'ALTER TABLE `'.Schema::NAMES[$check['TABLE_NAME']].'` ADD CHECK ('.Schema::sql($check['CHECK_CLAUSE']).");\n";
}
$sql .= "INSERT INTO migraciones(version) VALUES('009');\n";
file_put_contents(dirname(__DIR__).'/database/009_espanol.sql', $sql);
echo "Migración 009 generada sin modificar datos.\n";
