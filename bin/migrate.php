<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$root = new PDO('mysql:host=127.0.0.1;dbname=concilioid7;charset=utf8mb4', getenv('CONCILIO_MIGRATION_USER') ?: 'root', getenv('CONCILIO_MIGRATION_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (glob(dirname(__DIR__).'/database/*.sql') as $f) {
    $v = substr(basename($f), 0, 3);
    $spanish = (bool)$root->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='migraciones'")->fetchColumn();
    $check = $root->prepare('SELECT version FROM '.($spanish ? 'migraciones' : 'schema_migrations').' WHERE version=?');
    $check->execute([$v]);
    if ($check->fetchColumn()) {
        continue;
    }$root->exec(file_get_contents($f));
    echo 'Aplicada '.$v."\n";
}
Concilio\RuntimePrivileges::apply($root);
