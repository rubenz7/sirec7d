<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$u = $k->one("SELECT * FROM accounts WHERE role='superadmin' AND active=1 ORDER BY id LIMIT 1");
$data = (new Concilio\Reports($k))->data($u, 1, ['report' => 'payments']);
$directory = dirname(__DIR__).'/storage/qa';
if (!is_dir($directory)) {
    mkdir($directory, 0700, true);
}
file_put_contents($directory.'/reporte-pagos.pdf', (new Concilio\ReportPdf($data))->bytes());
echo 'PDF de verificación: '.count($data['rows'])." registros.\n";
