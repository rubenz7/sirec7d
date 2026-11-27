<?php
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__).'/vendor/autoload.php';
$url=Concilio\WebAccess::url([]);
file_put_contents(dirname(__DIR__).'/public/assets/images/qr/acceso-conciliares.png',Concilio\WebAccess::qr($url));
echo $url,PHP_EOL;