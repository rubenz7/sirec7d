<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$count = 0;
$k->tx(function () use ($k) {
    $k->one("SELECT numero AS valor FROM consecutivos WHERE nombre='staff' FOR UPDATE");
    foreach ($k->all("SELECT p.* FROM persons p LEFT JOIN members m ON m.person_id=p.id WHERE p.tipo_persona='invitado' AND p.clave_personal IS NULL AND m.id IS NULL") as $p) {
        $key = Concilio\Badges::guest($k, $p);
        $k->run('UPDATE persons SET clave_personal=? WHERE id=?', [$key,$p['id']]);
    }
    foreach ($k->all("SELECT p.* FROM persons p LEFT JOIN members m ON m.person_id=p.id WHERE p.tipo_persona='invitado' AND m.id IS NULL AND p.clave_personal REGEXP '^[A-Z]{3}0101XX[0-9]{3}$'") as $p) {
        $key = Concilio\Badges::guest($k, $p);
        $k->run('UPDATE persons SET clave_personal=? WHERE id=?', [$key,$p['id']]);
        $k->audit(null, 'guest.key.format', 'person:'.$p['id'], ['previous' => $p['clave_personal'],'current' => $key]);
    }
});
foreach ($k->all('SELECT DISTINCT COALESCE(m.com,p.clave_personal) badge_key FROM persons p LEFT JOIN members m ON m.person_id=p.id WHERE m.com IS NOT NULL OR p.clave_personal IS NOT NULL') as $row) {
    Concilio\Badges::ensure($row['badge_key']);
    $count++;
}
echo $count." PNG de acreditación comprobados.\n";
