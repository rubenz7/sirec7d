<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
if(!$k->one("SELECT GET_LOCK(CONCAT(DATABASE(),':trash_cleanup'),0) acquired")['acquired'])exit("Otra limpieza está en curso.\n");
try{$total=0;do{$count=(new Concilio\TrashBin($k))->expire(1000);$total+=$count;}while($count>0);echo "Papelera: $total registros vencidos resueltos; historial conservado.\n";}finally{$k->one("SELECT RELEASE_LOCK(CONCAT(DATABASE(),':trash_cleanup'))");}
