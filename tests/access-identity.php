<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Concilio\AccessIdentity;
$base=['No_Pastor'=>' abcd123 ','Nombre_Pastor'=>'José','Apellidos_Pastor'=>'Pérez'];
$known=['com'=>'ABCD123','nombres'=>'Jose','apellidos'=>'Perez'];
$tests=[
 [AccessIdentity::classify($base,$known),'coincidencia'],
 [AccessIdentity::classify($base,array_replace($known,['nombres'=>'Juan'])),'nombre_revisar'],
 [AccessIdentity::classify(array_replace($base,['Nombre_Pastor'=>'']),array_replace($known,['nombres'=>'','apellidos'=>''])),'nombre_revisar'],
 [AccessIdentity::classify(array_replace($base,['No_Pastor'=>'']),$known),'sin_com'],
 [AccessIdentity::classify($base,null),'nuevo'],
 [AccessIdentity::classify($base,array_replace($known,['com'=>'OTRA'])),'clave_distinta'],
 [AccessIdentity::nonempty('  ','SIREC'),'SIREC'],
 [AccessIdentity::nonempty('Access','SIREC'),'Access'],
 [AccessIdentity::nonempty(0,1),0],
];
foreach($tests as $i=>[$actual,$expected])if($actual!==$expected)throw new RuntimeException('Falló escenario '.($i+1));
echo 'PASS '.count($tests)." escenarios de identidad\n";
