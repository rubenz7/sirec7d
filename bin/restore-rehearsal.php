<?php

// Rehearsal only: restaura la copia de origen en una base NUEVA y aislada.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$path = 'C:/Users/LAVP/.codex/backups/concilio/concilioserver-locked.sql';
$sql = file_get_contents($path);
if (preg_match('/^\s*(CREATE DATABASE|USE )/im', $sql)) {
    throw new RuntimeException('El archivo contiene selección de base; se detuvo por seguridad.');
}
$pdo = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$name = 'concilioid7_restore_'.date('YmdHis');
$pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");
$pdo->exec("USE `$name`");
$pdo->exec($sql);
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
$checks = [];
foreach ($tables as $t) {
    $restored = (int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    $source = (int)$pdo->query("SELECT COUNT(*) FROM concilioserver.`$t`")->fetchColumn();
    if ($source !== $restored) {
        throw new RuntimeException('Conteo distinto en '.$t);
    }$checks[$t] = $restored;
}
$report = ['database' => $name,'source_backup_sha256' => hash_file('sha256', $path),'tables' => $checks,'passed' => true,'at' => gmdate('c')];
file_put_contents(dirname(__DIR__).'/storage/restore-report.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo 'Restauración aislada verificada: '.count($tables).' tablas en '.$name."\n";
