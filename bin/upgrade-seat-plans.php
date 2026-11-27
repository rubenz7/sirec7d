<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$u = $k->one("SELECT * FROM accounts WHERE role='superadmin' AND active=1 ORDER BY id LIMIT 1");
foreach ($k->all('SELECT id FROM editions') as $e) {
    $seats = $k->all('SELECT table_label FROM seats WHERE edition_id=?', [$e['id']]);
    $legacy = $seats && count(array_filter($seats, static fn ($s) => $s['table_label'] !== 'Legado')) === 0;
    $reserved = $k->one('SELECT COUNT(*) n FROM seat_assignments WHERE edition_id=?', [$e['id']])['n'];
    if (!$legacy && $reserved) {
        echo 'Edición '.$e['id'].": conserva su distribución con reservas.\n";
        continue;
    }
    Concilio\SeatPlan::create($k, $u, (int)$e['id'], []);
    echo 'Edición '.$e['id'].": plano original aplicado; reservas conservadas.\n";
}
