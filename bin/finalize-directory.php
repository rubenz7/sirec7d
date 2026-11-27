<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$k->tx(function () use ($k) {
    $sequence = $k->one("SELECT numero AS valor FROM consecutivos WHERE nombre='staff' FOR UPDATE");
    $next = (int)$sequence['valor'];
    foreach ($k->all("SELECT p.id,p.clave_personal FROM persons p WHERE EXISTS(SELECT 1 FROM registrations r WHERE r.person_id=p.id AND r.participant_type='staff') AND NOT EXISTS(SELECT 1 FROM members m WHERE m.person_id=p.id) ORDER BY p.id") as $p) {
        $code = $p['clave_personal'];
        if (!$code) {
            $code = 'STAFF'.str_pad((string)++$next, 4, '0', STR_PAD_LEFT);
        }
        $k->run("UPDATE persons SET tipo_persona='personal',clave_personal=? WHERE id=?", [$code,$p['id']]);
    }
    $k->run("UPDATE consecutivos SET numero=? WHERE nombre='staff'", [$next]);
    $k->run("UPDATE persons p SET tipo_persona='invitado' WHERE country<>'MX' AND tipo_persona<>'personal' AND EXISTS(SELECT 1 FROM registrations r WHERE r.person_id=p.id)");
    $max = $k->one("SELECT COALESCE(MAX(CAST(SUBSTRING(com,11) AS UNSIGNED)),0) valor FROM members WHERE com REGEXP '^[A-Z]{4}[0-9]{7,12}$'")['valor'];
    $k->run("UPDATE consecutivos SET numero=GREATEST(numero,?) WHERE nombre='com'", [$max]);
    $k->audit(null, 'directory.finalize', 'system', ['staff_counter' => $next,'com_counter_min' => (int)$max]);
});
echo "Directorio normalizado; se conservaron claves existentes e historial.\n";
