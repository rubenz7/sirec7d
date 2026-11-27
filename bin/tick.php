<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/app/bootstrap.php';
(new Concilio\Elections($k))->expire();
echo "Rondas vencidas procesadas.\n";
