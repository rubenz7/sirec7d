<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$user = $k->one("SELECT * FROM accounts WHERE role='superadmin' AND active=1 ORDER BY id LIMIT 1");
$p = $k->one("SELECT pay.id,pay.registration_id FROM payments pay JOIN registrations r ON r.id=pay.registration_id WHERE pay.status='confirmed' AND pay.amount_cents<r.cost_cents ORDER BY pay.id LIMIT 1");
file_put_contents(dirname(__DIR__).'/storage/qa/recibo-pago.pdf', Concilio\PaymentReceipt::download($k, $user, (int)$p['registration_id'], (int)$p['id']));
$r = $k->one("SELECT r.id FROM registrations r JOIN persons p ON p.id=r.person_id WHERE p.tipo_persona='invitado' AND r.cost_cents=0 ORDER BY r.id LIMIT 1");
file_put_contents(dirname(__DIR__).'/storage/qa/recibo-exento.pdf', Concilio\PaymentReceipt::download($k, $user, (int)$r['id'], 0));
echo "Dos muestras privadas de recibo generadas.\n";
