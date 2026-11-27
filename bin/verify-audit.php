<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$prev = str_repeat('0', 64);
$count = 0;
foreach ($k->all('SELECT * FROM audit_log ORDER BY id') as $a) {
    $payload = $a['payload_bytes'];
    if ($payload === null) {
        exit('Falta la serialización original en #'.$a['id']."\n");
    }$hash = hash_hmac('sha256', implode('|', [$prev,$a['actor_id'] ?? '',$a['action'],$a['entity'],$payload,$a['created_at']]), $k->key());
    if ($a['previous_hash'] !== $prev || !hash_equals($a['entry_hash'], $hash) || json_decode($payload, true) != json_decode($a['payload'], true)) {
        exit('Integridad inválida en #'.$a['id']."\n");
    }$prev = $hash;
    $count++;
}
if ($k->one('SELECT last_hash FROM audit_head WHERE id=1')['last_hash'] !== $prev) {
    exit("Cabecera de auditoría inválida.\n");
}
echo "Verificados $count registros. Cabecera: $prev\n";
