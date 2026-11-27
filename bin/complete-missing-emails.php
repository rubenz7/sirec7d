<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
use Concilio\Kernel;
$options=getopt('', ['password-env:','output:']);$password=getenv($options['password-env']??'SIREC_NEW_PASSWORD')?:'';$output=$options['output']??'';
Kernel::require(strlen($password)>=12&&strlen($password)<=72,'Indica una contraseña de pruebas mediante variable de entorno.');
$parent=realpath(dirname($output));$webroot=realpath(dirname(__DIR__,2));
Kernel::require($parent!==false&&!file_exists($output)&&!str_starts_with(strtolower(str_replace('\\','/',$parent)).'/',strtolower(str_replace('\\','/',$webroot)).'/'),'La lista de nuevos accesos debe quedar fuera de la raíz web.');
Kernel::require((bool)$k->one("SELECT GET_LOCK(CONCAT(DATABASE(),':missing_emails'),0) acquired")['acquired'],'Ya hay otro proceso de correos.');
try{
 $rows=$k->all("SELECT p.id,p.tipo_persona,COALESCE(m.com,p.clave_personal) login_key,COALESCE(m.active,1) member_active,a.id existing_account FROM persons p LEFT JOIN members m ON m.person_id=p.id LEFT JOIN accounts a ON a.person_id=p.id WHERE (m.id IS NOT NULL OR EXISTS(SELECT 1 FROM registrations r WHERE r.person_id=p.id AND r.participant_type='conciliar')) AND (p.email IS NULL OR TRIM(p.email)='') ORDER BY p.id");
 $file=fopen($output,'x');Kernel::require($file!==false,'No se pudo crear la lista privada.');fwrite($file,"\xEF\xBB\xBF");fputcsv($file,['Persona','Usuario','Correo provisional','Contraseña de cuenta nueva','Cuenta activa'],',','"','');
 $counts=['emails'=>0,'new_accounts'=>0,'existing_passwords_preserved'=>0,'missing_keys'=>0];
 foreach(array_chunk($rows,25)as$batch){
  // Expensive password hashing happens before taking database locks.
  $hashes=[];foreach($batch as$p)if(!$p['existing_account'])$hashes[$p['id']]=password_hash($password,PASSWORD_DEFAULT);
  $newRows=$k->tx(function()use($k,$batch,$hashes,$password,&$counts){
   $counter=$k->one("SELECT numero AS valor FROM consecutivos WHERE nombre='correo_generico' FOR UPDATE");$next=(int)$counter['valor'];$issued=[];
   foreach($batch as$target){
    $p=$k->one('SELECT * FROM persons WHERE id=? FOR UPDATE',[$target['id']]);if(!$p||trim((string)$p['email'])!=='')continue;
    do{$email='correo'.str_pad((string)++$next,5,'0',STR_PAD_LEFT).'@ejemplo.com';}while($k->one('SELECT id FROM persons WHERE LOWER(email)=LOWER(?)',[$email]));
    $k->run('UPDATE persons SET email=?,correo_provisional=1 WHERE id=?',[$email,$p['id']]);$counts['emails']++;
    $a=$k->one('SELECT * FROM accounts WHERE person_id=? FOR UPDATE',[$p['id']]);
    if($a){$before=$a['password_hash'];if($a['role']==='user'&&trim((string)$a['email'])==='')$k->run('UPDATE accounts SET email=? WHERE id=?',[$email,$a['id']]);Kernel::require($before===$k->one('SELECT password_hash FROM accounts WHERE id=?',[$a['id']])['password_hash'],'Una contraseña existente cambió inesperadamente.');$counts['existing_passwords_preserved']++;}
    elseif(!empty($target['login_key'])){
     Kernel::require(!$k->one('SELECT id FROM accounts WHERE username=?',[$target['login_key']]),'La clave ya pertenece a otra cuenta; requiere revisión.');
     $active=(int)(bool)$target['member_active'];$k->run("INSERT INTO accounts(person_id,username,password_hash,role,capabilities,active,must_reset,email) VALUES(?,?,?,'user','[]',?,1,?)",[$p['id'],$target['login_key'],$hashes[$p['id']],$active,$email]);
     $issued[]=[$p['id'],$target['login_key'],$email,$password,$active?'Sí':'No'];$counts['new_accounts']++;
    }else{$counts['missing_keys']++;}
   }
   $k->run("UPDATE consecutivos SET numero=? WHERE nombre='correo_generico'",[$next]);$k->audit(null,'directory.generic_emails','system',['processed'=>array_column($batch,'id'),'counts'=>$counts,'existing_passwords_preserved'=>true]);return$issued;
  });
  foreach($newRows as$row)fputcsv($file,$row,',','"','');fflush($file);echo Kernel::json($counts).PHP_EOL;
 }
 fclose($file);echo 'PASS '.Kernel::json($counts+['private_credentials'=>$output]).PHP_EOL;
}finally{$k->one("SELECT RELEASE_LOCK(CONCAT(DATABASE(),':missing_emails'))");}
