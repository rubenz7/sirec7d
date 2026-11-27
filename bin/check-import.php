<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
use Concilio\Kernel;

$report = json_decode(file_get_contents(dirname(__DIR__).'/storage/import-report.json'), true);
$id = $report['import_id'];
$result = [];
$ok = true;
$source = new PDO('mysql:host=127.0.0.1;dbname=concilioserver;charset=utf8mb4', 'root', '', [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
foreach ($report['manifest'] as $table => $manifest) {
    Kernel::require((bool)preg_match('/^[a-zA-Z0-9_]+$/', $table), 'Tabla inválida.');
    $original = $source->query("SELECT * FROM `$table`")->fetchAll();
    foreach ($original as &$record) {
        foreach (array_keys($record) as $field) {
            if (preg_match('/pass|password|contras|clave$/i', $field) && $field !== 'claveStaff') {
                unset($record[$field]);
            }
        }
    }
    unset($record);
    $rows = $k->all('SELECT payload,payload_hash FROM legacy_records WHERE import_id=? AND source_table=? ORDER BY CAST(source_id AS UNSIGNED)', [$id,$table]);
    $valid = count($rows) === $manifest['count'];
    foreach ($rows as $i => $r) {
        if (!isset($original[$i]) || json_decode($r['payload'], true) != $original[$i] || !hash_equals($r['payload_hash'], hash('sha256', Kernel::json($original[$i])))) {
            $valid = false;
        }
    }
    $sourceUnchanged = hash_equals($manifest['sha256'], hash('sha256', Kernel::json($original)));
    $valid = $valid && $sourceUnchanged;
    $result[$table] = ['expected' => $manifest['count'],'archived' => count($rows),'values_and_hashes_match' => $valid, 'source_unchanged' => $sourceUnchanged];
    $ok = $ok && $valid;
}
$money = (int)$source->query('SELECT SUM(total1+total2+total3) n FROM pagos')->fetch()['n'] * 100;
$new = (int)$k->one('SELECT COALESCE(SUM(amount_cents),0) n FROM payments WHERE idempotency_key LIKE \'legacy-%\'')['n'];
$result['payment_cents'] = ['source' => $money,'target' => $new,'matches' => $money === $new];
$ok = $ok && $money === $new;
file_put_contents(dirname(__DIR__).'/storage/import-verification.json', Kernel::json(['ok' => $ok,'checks' => $result,'at' => gmdate('c')]));
echo ($ok ? 'PASS' : 'FAIL')." — conteos archivados e importes de migración.\n";
exit($ok ? 0 : 1);
