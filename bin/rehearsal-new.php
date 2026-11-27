<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$options = getopt('', ['sql:','files:']);
$sqlPath = $options['sql'] ?? '';
$zipPath = $options['files'] ?? '';
Concilio\Kernel::require(is_file($sqlPath) && is_file($zipPath), 'Indica --sql y --files de un respaldo.');
$sql = file_get_contents($sqlPath);
Concilio\Kernel::require(!preg_match('/^\s*(CREATE DATABASE|USE )/im', $sql), 'El dump selecciona otra base; se detuvo por seguridad.');
$stamp = date('YmdHis');
$name = 'concilioid7_recovery_'.$stamp;
$directory = 'C:/Users/LAVP/.codex/backups/concilio/recovery-'.$stamp;
$pdo = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
$pdo->exec("USE `$name`");
$pdo->exec($sql);
mkdir($directory, 0700, true);
$zip = new ZipArchive();
Concilio\Kernel::require($zip->open($zipPath) === true, 'No se pudo abrir ZIP.');
for ($i = 0;$i < $zip->numFiles;$i++) {
    $entry = $zip->getNameIndex($i);
    $absolute = str_starts_with($entry, '/') || str_starts_with($entry, '\\') || preg_match('/^[A-Za-z]:/', $entry);
    Concilio\Kernel::require(!str_contains($entry, '..') && !$absolute, 'Ruta inválida dentro del ZIP.');
}
Concilio\Kernel::require($zip->extractTo($directory), 'No se pudo extraer el respaldo.');
$zip->close();
$config = require $directory.'/local.php';
$config['dsn'] = 'mysql:host=127.0.0.1;dbname='.$name.';charset=utf8mb4';
$config['db_user'] = 'root';
$config['db_password'] = '';
$restored = new Concilio\Kernel($config);
$files = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory.'/uploads', FilesystemIterator::SKIP_DOTS)) as $f) {
    if (!$f->isFile()) {
        continue;
    }$original = \Concilio\Storage::path($f->getFilename());
    Concilio\Kernel::require(is_file($original) && hash_file('sha256', $original) === hash_file('sha256', $f->getPathname()), 'Archivo restaurado diferente: '.$f->getFilename());
    $files++;
}
$previous = str_repeat('0', 64);
$auditCount = 0;
foreach ($restored->all('SELECT * FROM audit_log ORDER BY id') as $a) {
    $expected = hash_hmac('sha256', implode('|', [$previous,$a['actor_id'] ?? '',$a['action'],$a['entity'],$a['payload_bytes'],$a['created_at']]), $restored->key());
    Concilio\Kernel::require($a['previous_hash'] === $previous && hash_equals($a['entry_hash'], $expected), 'La auditoría restaurada no coincide.');
    $previous = $expected;
    $auditCount++;
}
Concilio\Kernel::require($previous === $restored->one('SELECT last_hash FROM audit_head WHERE id=1')['last_hash'], 'Cabecera restaurada inválida.');
$report = ['database' => $name,'directory' => $directory,'tables' => count($restored->all('SHOW TABLES')),'private_files_verified' => $files,'audit_entries_verified' => $auditCount,'passed' => true,'at' => gmdate('c')];
file_put_contents(dirname(__DIR__).'/storage/recovery-new-report.json', Concilio\Kernel::json($report));
echo 'PASS recuperación de '.$report['tables'].' tablas, '.$files.' archivos privados y '.$auditCount." firmas de auditoría.\n";
