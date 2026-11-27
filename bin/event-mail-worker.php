<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
$options=getopt('',['send','limit::']);
if(!isset($options['send'])){echo 'Correos de operación pendientes: '.$k->one("SELECT COUNT(*) n FROM correos_evento WHERE estado IN ('pending','failed') AND intentos<3")['n'].". Usa --send para procesarlos.\n";exit;}
echo json_encode(Concilio\MailQueue::process($k,(int)($options['limit']??25)),JSON_UNESCAPED_UNICODE)."\n";
