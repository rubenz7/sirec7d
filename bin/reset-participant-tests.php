<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
use Concilio\{Kernel,ParticipantAccess};
$options=getopt('', ['edition:','actor:','password-env:','output:']);
$edition=(int)($options['edition']??0);$password=getenv($options['password-env']??'SIREC_TEST_PASSWORD')?:'';$output=(string)($options['output']??'');
Kernel::require($edition>0&&strlen($password)>=8&&strlen($password)<=72,'Indica edición y contraseña de pruebas mediante variable de entorno.');
$parent=realpath(dirname($output));$webroot=realpath(dirname(__DIR__,2));
Kernel::require($parent!==false&&!file_exists($output)&&!str_starts_with(strtolower(str_replace('\\','/',$parent)).'/',strtolower(str_replace('\\','/',$webroot)).'/'),'La salida debe ser un archivo nuevo fuera de la raíz web.');
$u=$k->one("SELECT * FROM accounts WHERE id=? AND role='superadmin' AND active=1",[(int)($options['actor']??0)]);Kernel::require($u!==null,'Requiere superadministrador activo.');
$report=$k->tx(function()use($k,$edition,$password,$output,$u){
 Kernel::require($k->one('SELECT id FROM editions WHERE id=? FOR UPDATE',[$edition])!==null,'Edición inexistente.');
 $rows=$k->all("SELECT r.id,p.id person_id,COALESCE(m.com,p.clave_personal) com,p.first_name,p.last_name,a.role FROM registrations r JOIN persons p ON p.id=r.person_id LEFT JOIN members m ON m.person_id=p.id LEFT JOIN accounts a ON a.person_id=p.id WHERE r.edition_id=? AND r.participant_type='conciliar' AND r.status<>'cancelled' AND r.eliminado_definitivo_el IS NULL AND (m.active=1 OR p.tipo_persona='invitado') ORDER BY r.id",[$edition]);
 $csv=fopen('php://temp','w+');fwrite($csv,"\xEF\xBB\xBF");fputcsv($csv,['Inscripción','COM / usuario','Nombre','Contraseña de pruebas','Cambio obligatorio'],',','"','');$count=0;$skipped=0;
 foreach($rows as$r){if($r['role']!==null&&$r['role']!=='user'){$skipped++;continue;}
  $c=(new ParticipantAccess($k))->reset($u,(int)$r['id'],$password);
  fputcsv($csv,[$r['id'],$c['username'],$r['first_name'].' '.$r['last_name'],$password,'Sí'],',','"','');$count++;
 }
 rewind($csv);$contents=stream_get_contents($csv);fclose($csv);$stream=fopen($output,'x');Kernel::require($stream!==false,'No se pudo crear el archivo privado.');
 $k->onRollback(static function()use($output){if(is_file($output))unlink($output);});$written=fwrite($stream,$contents);fclose($stream);Kernel::require($written===strlen($contents),'No se escribió la lista completa.');
 $k->audit((int)$u['id'],'test.participant_passwords','edition:'.$edition,['count'=>$count,'administrative_accounts_skipped'=>$skipped,'must_reset'=>true,'credentials_file'=>$output]);
 return ['updated'=>$count,'administrative_accounts_skipped'=>$skipped,'credentials_file'=>$output];
});echo Kernel::json($report).PHP_EOL;
