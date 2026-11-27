<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$opt=getopt('',['database:']);$db=$opt['database']??'';
if(!preg_match('/^concilioid7_test_[0-9]+$/',$db))throw new RuntimeException('Requiere una base aislada de pruebas.');
$config=require dirname(__DIR__).'/config/local.php';$config['dsn']='mysql:host=127.0.0.1;dbname='.$db.';charset=utf8mb4';$config['db_user']='root';$config['db_password']='';
$k=new Concilio\Kernel($config);$events=new Concilio\Events($k);$checks=0;
function expectCurrent(bool $v,string $message):void{global $checks;if(!$v)throw new RuntimeException($message);echo 'OK '.$message.PHP_EOL;$checks++;}
$inProgress=$k->one('SELECT id FROM editions WHERE title=? ORDER BY id DESC LIMIT 1',['Proyección de prueba']);
$future=$k->one('SELECT id FROM editions WHERE title=? ORDER BY id DESC LIMIT 1',['Concilio futuro']);
$k->db->beginTransaction();
try{
 $k->run("UPDATE editions SET estado_evento='cancelado'");
 expectCurrent($events->current()===null,'Sin edición vigente no se selecciona una edición histórica');
 $k->run("UPDATE editions SET estado_evento='programado',registration_enabled=1,registration_start=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY),registration_end=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY) WHERE id=?",[$future['id']]);
 expectCurrent((int)$events->current()['id']===(int)$future['id'],'La edición con registro abierto permite consultar la inscripción antes del evento');
 $k->run("UPDATE editions SET estado_evento='programado' WHERE id=?",[$inProgress['id']]);
 expectCurrent((int)$events->current()['id']===(int)$inProgress['id'],'El evento en curso tiene prioridad sobre el registro de un evento futuro');
 $k->run("UPDATE editions SET estado_evento='cancelado' WHERE id=?",[$inProgress['id']]);
 expectCurrent((int)$events->current()['id']===(int)$future['id'],'Una edición cancelada no se convierte en la edición personal');
 $k->run('UPDATE editions SET registration_enabled=0 WHERE id=?',[$future['id']]);
 expectCurrent($events->current()===null,'Edición futura sin registro abierto no aparece como actual');
}finally{$k->db->rollBack();}
echo 'PASS '.$checks.' comprobaciones de selección de edición'.PHP_EOL;
