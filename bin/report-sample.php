<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
$user = $k->one("SELECT * FROM accounts WHERE role='superadmin' AND active=1 ORDER BY id LIMIT 1");
$report = (new Concilio\Reports($k))->data($user, 1, ['report' => 'attendance','period' => 'range','date' => '','date_from' => '2025-07-31','date_to' => '2025-08-01']);
$directory = dirname(__DIR__).'/storage/qa';
if (!is_dir($directory)) {
    mkdir($directory, 0700, true);
}
file_put_contents($directory.'/asistencia-periodo.pdf', (new Concilio\ReportPdf($report))->bytes());
echo 'Muestra privada generada: '.count($report['rows'])." filas.\n";
