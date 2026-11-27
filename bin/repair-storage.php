<?php

// Migración de la instalación inicial: convierte únicamente la base nueva.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
$pdo = new PDO('mysql:host=127.0.0.1;dbname=concilioid7;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$spanish = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='personas'")->fetchColumn();
foreach ($pdo->query('SHOW TABLE STATUS')->fetchAll() as $t) {
    if ($t['Engine'] !== 'InnoDB') {
        $pdo->exec('ALTER TABLE `'.$t['Name'].'` ENGINE=InnoDB');
    }
}
foreach (glob($root.'/database/*.sql') as $file) {
    preg_match_all('/CREATE TABLE\s+(\w+)\s*\((.*?)\)\s*ENGINE=InnoDB;/s', file_get_contents($file), $tables, PREG_SET_ORDER);
    foreach ($tables as $t) {
        preg_match_all('/FOREIGN KEY\s*\([^)]*\)\s*REFERENCES\s+\w+\([^)]*\)/', $t[2], $fks);
        foreach ($fks[0] as $i => $fk) {
            $name = 'fk_'.$t[1].'_'.$i;
            $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME=?');
            $s->execute([$name]);
            $other = $pdo->prepare('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=?');
            $other->execute([$spanish ? (Concilio\Schema::NAMES[$t[1]] ?? $t[1]) : $t[1]]);
            if ((int)$other->fetchColumn() >= count($fks[0])) {
                break;
            }
            if ($s->fetchColumn() == 0) {
                $sql = 'ALTER TABLE `'.$t[1].'` ADD CONSTRAINT `'.$name.'` '.$fk;
                $pdo->exec($spanish ? Concilio\Schema::sql($sql) : $sql);
            }
        }
    }
}
$sql = "INSERT IGNORE INTO schema_migrations(version) VALUES('006-storage-repair')";
$pdo->exec($spanish ? Concilio\Schema::sql($sql) : $sql);
echo 'Tablas InnoDB; claves foráneas: '.$pdo->query('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()')->fetchColumn()."\n";
